<?php

namespace App\Services;

use DateTime;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use App\Models\UserProfile;
use App\Models\User;
use App\Models\MailingDelivery;

class SchedulerService
{
    private MaxClient $client;
    private DialogManager $dialog;
    private ScheduleParser $parser;
    private PageLoader $loader;
    private MessageFormatter $formatter;
    private string $lockName = 'ibmk_schedule_cron_lock';

    public function __construct(
        ?MaxClient $client = null,
        ?DialogManager $dialog = null,
        ?ScheduleParser $parser = null,
        ?PageLoader $loader = null,
        ?MessageFormatter $formatter = null
    ) {
        $this->client = $client ?? new MaxClient();
        $this->loader = $loader ?? new PageLoader();
        $this->parser = $parser ?? new ScheduleParser();
        $this->dialog = $dialog ?? new DialogManager($this->loader, $this->parser);
        $this->formatter = $formatter ?? new MessageFormatter();
    }

    public function runCron(bool $forceRunTime = false): array
    {
        $lockRow = DB::selectOne("SELECT GET_LOCK(?, 0) AS lk", [$this->lockName]);
        $lockAcquired = isset($lockRow->lk) && (int)$lockRow->lk === 1;

        if (!$lockAcquired) {
            return [
                'success' => false,
                'locked' => true,
                'message' => 'Another scheduler job is currently running'
            ];
        }

        try {
            $result = $this->executeCycle($forceRunTime);
            return $result;
        } finally {
            DB::selectOne("SELECT RELEASE_LOCK(?) AS lk", [$this->lockName]);
        }
    }

    private function executeCycle(bool $forceRunTime): array
    {
        $this->loader->clearCycleCache();

        $tz = new DateTimeZone((string)config('bot.timezone', 'Asia/Irkutsk'));
        $nowDt = new DateTime('now', $tz);
        $currentTime = $nowDt->format('H:i');
        $configuredMailingTime = (string)config('bot.mailing_time', '19:00');

        if (!$forceRunTime && $currentTime < $configuredMailingTime) {
            return [
                'success' => true,
                'status' => 'waiting_time',
                'current_time' => $currentTime,
                'configured_time' => $configuredMailingTime,
                'processed' => 0
            ];
        }

        $tomorrowIso = (clone $nowDt)->modify('+1 day')->format('Y-m-d');
        $tomorrowRaw = (clone $nowDt)->modify('+1 day')->format('d.m.Y');

        $subscribers = UserProfile::where('subscription_enabled', true)
            ->whereNotNull('selected_id')
            ->whereNotNull('selected_url')
            ->whereHas('user', fn($q) => $q->where('is_blocked', false))
            ->with('user')
            ->get();

        if ($subscribers->isEmpty()) {
            return [
                'success' => true,
                'status' => 'no_subscribers',
                'processed' => 0,
                'sent' => 0
            ];
        }

        $sentCount = 0;
        $checkedCount = 0;
        $changedCount = 0;
        $nowStr = now();

        foreach ($subscribers as $subProfile) {
            $checkedCount++;
            $userId = $subProfile->user_id;
            $chatId = $subProfile->user->chat_id;

            $delivery = MailingDelivery::where('user_id', $userId)
                ->where('schedule_date', $tomorrowIso)
                ->first();

            $subArray = $subProfile->toArray();
            $subArray['chat_id'] = $chatId;

            $sched = $this->dialog->fetchScheduleForDate($subArray, $tomorrowIso);
            $status = $sched['status'];
            $currentHash = $sched['content_hash'] ?? '';

            if ($delivery === null) {
                if ($status === ScheduleParser::STATUS_NOT_YET_PUBLISHED) {
                    $notifText = "⏳ *Расписание на завтра ({$tomorrowRaw}) ещё не опубликовано.*\nБот продолжит автоматическую проверку и отправит его сразу при появлении на сайте.";
                    $this->client->sendMessage($chatId, $notifText);

                    MailingDelivery::create([
                        'user_id' => $userId,
                        'schedule_date' => $tomorrowIso,
                        'target_url' => $subProfile->selected_url,
                        'content_hash' => '',
                        'status' => 'not_published_notified',
                        'retry_count' => 0,
                    ]);
                    $sentCount++;
                } elseif ($status === ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS || $status === ScheduleParser::STATUS_PUBLISHED_EMPTY) {
                    $isSent = $this->sendScheduleNotification($chatId, $sched, false);
                    if ($isSent) {
                        MailingDelivery::create([
                            'user_id' => $userId,
                            'schedule_date' => $tomorrowIso,
                            'target_url' => $sched['url_path'],
                            'content_hash' => $currentHash,
                            'status' => 'sent',
                            'retry_count' => 0,
                            'sent_at' => $nowStr,
                        ]);
                        $sentCount++;
                    }
                }
            } else {
                $prevStatus = $delivery->status;
                $prevHash = $delivery->content_hash;

                if ($prevStatus === 'not_published_notified') {
                    if ($status === ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS || $status === ScheduleParser::STATUS_PUBLISHED_EMPTY) {
                        $isSent = $this->sendScheduleNotification($chatId, $sched, false);
                        if ($isSent) {
                            $delivery->update([
                                'target_url' => $sched['url_path'],
                                'content_hash' => $currentHash,
                                'status' => 'sent',
                                'sent_at' => $nowStr,
                            ]);
                            $sentCount++;
                        }
                    }
                } elseif ($prevStatus === 'sent') {
                    if (($status === ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS || $status === ScheduleParser::STATUS_PUBLISHED_EMPTY)
                        && $prevHash !== '' && $currentHash !== '' && $prevHash !== $currentHash) {
                        $isSent = $this->sendScheduleNotification($chatId, $sched, true);
                        if ($isSent) {
                            $delivery->update([
                                'content_hash' => $currentHash,
                                'sent_at' => $nowStr,
                            ]);
                            $sentCount++;
                            $changedCount++;
                        }
                    }
                }
            }
        }

        return [
            'success' => true,
            'status' => 'completed',
            'subscribers_checked' => $checkedCount,
            'messages_sent' => $sentCount,
            'changes_sent' => $changedCount
        ];
    }

    private function sendScheduleNotification(int|string $chatId, array $sched, bool $isChanged): bool
    {
        $messages = $this->formatter->formatScheduleMessage(
            $sched['target_name'],
            $sched['role'],
            $sched['iso_date'],
            $sched['raw_date'],
            $sched['day_of_week'],
            $sched['lessons'],
            $sched['status'],
            $sched['url_path'],
            $sched['source_updated_at'],
            $isChanged,
            $sched['cached_at']
        );

        $kb = $this->formatter->buildMainMenuKeyboard(true);
        $total = count($messages);
        $allSuccess = true;

        foreach ($messages as $idx => $mText) {
            $msgKb = ($idx === $total - 1) ? $kb : null;
            $res = $this->client->sendMessage($chatId, $mText, $msgKb);
            if (!$res['success'] && empty($res['dry_run'])) {
                $allSuccess = false;
                if (!empty($res['is_blocked'])) {
                    User::where('chat_id', $chatId)->update(['is_blocked' => true]);
                    UserProfile::whereHas('user', fn($q) => $q->where('chat_id', $chatId))
                        ->update(['subscription_enabled' => false]);
                }
            }
        }

        return $allSuccess;
    }
}
