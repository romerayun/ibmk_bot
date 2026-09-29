<?php

namespace App\Services;

use App\Models\WebhookEvent;

class WebhookHandler
{
    private MaxClient $client;
    private DialogManager $dialog;
    private MessageFormatter $formatter;

    public function __construct(
        ?MaxClient $client = null,
        ?DialogManager $dialog = null,
        ?MessageFormatter $formatter = null
    ) {
        $this->client = $client ?? new MaxClient();
        $this->dialog = $dialog ?? new DialogManager();
        $this->formatter = $formatter ?? new MessageFormatter();
    }

    public function handleRequest(string $rawBody, array $headers): array
    {
        $expectedSecret = (string)config('bot.webhook_secret', '');
        if ($expectedSecret !== '') {
            $receivedSecret = $this->extractHeaderSecret($headers);
            if ($receivedSecret !== $expectedSecret) {
                return [
                    'status_code' => 401,
                    'body' => ['error' => 'Unauthorized: secret mismatch']
                ];
            }
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return [
                'status_code' => 400,
                'body' => ['error' => 'Invalid JSON payload']
            ];
        }

        $eventId = $this->computeEventId($payload);
        if ($this->isEventAlreadyProcessed($eventId)) {
            return [
                'status_code' => 200,
                'body' => ['ok' => true, 'deduplicated' => true]
            ];
        }

        $this->recordEvent($eventId, $payload['update_type'] ?? 'unknown', $rawBody);

        try {
            $this->processUpdate($payload);
            $this->markEventProcessed($eventId, 'processed');
        } catch (\Throwable $e) {
            $this->markEventProcessed($eventId, 'error');
            return [
                'status_code' => 200,
                'body' => ['ok' => false, 'error' => $e->getMessage()]
            ];
        }

        return [
            'status_code' => 200,
            'body' => ['ok' => true]
        ];
    }

    public function processUpdate(array $update): void
    {
        $type = $update['update_type'] ?? '';

        switch ($type) {
            case 'bot_started':
                $this->handleBotStarted($update);
                break;

            case 'bot_stopped':
                $this->handleBotStopped($update);
                break;

            case 'message_callback':
                $this->handleMessageCallback($update);
                break;

            case 'message_created':
                $this->handleMessageCreated($update);
                break;
        }
    }

    private function handleBotStarted(array $update): void
    {
        $chatId = $update['chat_id'] ?? null;
        $user = $update['user'] ?? [];
        $userId = $user['user_id'] ?? null;

        if (!$userId || !$chatId) {
            return;
        }

        $this->dialog->upsertUser(
            $userId,
            $chatId,
            $user['first_name'] ?? null,
            $user['last_name'] ?? null,
            $user['username'] ?? null
        );

        $profile = $this->dialog->getUserProfile($userId);
        if (!empty($profile['role']) && !empty($profile['selected_id'])) {
            $text = "С возвращением! Ваш текущий профиль: *" . $profile['selected_name'] . "*\nВыберите действие:";
            $kb = $this->formatter->buildMainMenuKeyboard((bool)$profile['subscription_enabled']);
            $this->client->sendMessage($chatId, $text, $kb);
        } else {
            $text = $this->formatter->formatWelcomeMessage();
            $kb = $this->formatter->buildRoleKeyboard();
            $this->client->sendMessage($chatId, $text, $kb);
        }
    }

    private function handleBotStopped(array $update): void
    {
        $user = $update['user'] ?? [];
        $userId = $user['user_id'] ?? null;
        if ($userId) {
            $this->dialog->markUserBlocked($userId, true);
        }
    }

    private function handleMessageCallback(array $update): void
    {
        $cb = $update['callback'] ?? [];
        $callbackId = (string)($cb['callback_id'] ?? '');
        $payload = (string)($cb['payload'] ?? '');
        $user = $cb['user'] ?? [];
        $userId = $user['user_id'] ?? null;

        $msg = $update['message'] ?? [];
        $chatId = $msg['recipient']['chat_id'] ?? null;

        if (!$userId) {
            $this->client->answerCallback($callbackId, 'Ошибка идентификации пользователя');
            return;
        }

        if ($chatId) {
            $this->dialog->upsertUser(
                $userId,
                $chatId,
                $user['first_name'] ?? null,
                $user['last_name'] ?? null,
                $user['username'] ?? null
            );
        }

        $profile = $this->dialog->getUserProfile($userId);
        if ($profile && $chatId === null) {
            $chatId = $profile['chat_id'];
        }

        if ($payload === 'noop') {
            $this->client->answerCallback($callbackId);
            return;
        }

        $parts = explode(':', $payload);
        $action = $parts[0] ?? '';

        if ($action === 'role') {
            $role = $parts[1] ?? 'student';
            $this->dialog->setRole($userId, $role);
            $items = $this->dialog->getCatalogItems($role);
            $kb = $this->formatter->buildCatalogKeyboard($role, $items, 1);
            $roleText = $role === 'teacher' ? 'преподавателя' : 'группу';
            $msgText = "Выберите {$roleText} из списка или напишите название/фамилию в чат для поиска:";
            $this->client->answerCallback($callbackId);
            $this->client->sendMessage($chatId, $msgText, $kb);
            return;
        }

        if ($action === 'p') {
            $role = $parts[1] ?? ($profile['role'] ?? 'student');
            $page = (int)($parts[2] ?? 1);
            $query = isset($parts[3]) ? urldecode($parts[3]) : null;
            $items = $this->dialog->getCatalogItems($role, $query);
            $kb = $this->formatter->buildCatalogKeyboard($role, $items, $page, 8, $query);
            $roleText = $role === 'teacher' ? 'преподавателя' : 'группу';
            $searchSuffix = $query ? " (поиск: \"{$query}\")" : '';
            $msgText = "Выберите {$roleText}{$searchSuffix}:";
            $this->client->answerCallback($callbackId);
            $this->client->sendMessage($chatId, $msgText, $kb);
            return;
        }

        if ($action === 'sel') {
            $catalogId = (int)($parts[2] ?? 0);
            $updatedProfile = $this->dialog->selectEntity($userId, $catalogId);
            if ($updatedProfile === null) {
                $this->client->answerCallback($callbackId, 'Выбранная запись не найдена');
                return;
            }

            $this->client->answerCallback($callbackId, 'Выбор сохранён');

            $tomorrowIso = $this->dialog->getTomorrowIsoDate();
            $schedRes = $this->dialog->fetchScheduleForDate($updatedProfile, $tomorrowIso);

            $messages = $this->formatter->formatScheduleMessage(
                $schedRes['target_name'],
                $schedRes['role'],
                $tomorrowIso,
                $schedRes['raw_date'],
                $schedRes['day_of_week'],
                $schedRes['lessons'],
                $schedRes['status'],
                $schedRes['url_path'],
                $schedRes['source_updated_at'],
                false,
                $schedRes['cached_at']
            );

            foreach ($messages as $idx => $mText) {
                if ($idx === count($messages) - 1) {
                    $offerKb = $this->formatter->buildOfferSubscriptionKeyboard();
                    $this->client->sendMessage($chatId, $mText, $offerKb);
                } else {
                    $this->client->sendMessage($chatId, $mText);
                }
            }
            return;
        }

        if ($action === 'sub') {
            $subVal = ($parts[1] ?? '') === 'enable';
            $this->dialog->toggleSubscription($userId, $subVal);
            $this->client->answerCallback($callbackId, $subVal ? 'Рассылка включена' : 'Рассылка отключена');
            $profile = $this->dialog->getUserProfile($userId);
            $savedMsg = $this->formatter->formatProfileSavedMessage($profile['role'], $profile['selected_name'], (bool)$profile['subscription_enabled']);
            $mainKb = $this->formatter->buildMainMenuKeyboard((bool)$profile['subscription_enabled']);
            $this->client->sendMessage($chatId, $savedMsg, $mainKb);
            return;
        }

        if ($action === 'menu') {
            $subAction = $parts[1] ?? 'main';

            if ($subAction === 'today' || $subAction === 'tomorrow') {
                $targetIso = $subAction === 'today'
                    ? $this->dialog->getTodayIsoDate()
                    : $this->dialog->getTomorrowIsoDate();

                if (empty($profile['selected_id'])) {
                    $this->client->answerCallback($callbackId, 'Сначала выберите профиль');
                    $this->client->sendMessage($chatId, $this->formatter->formatWelcomeMessage(), $this->formatter->buildRoleKeyboard());
                    return;
                }

                $this->client->answerCallback($callbackId);
                $this->sendScheduleToUser($chatId, $profile, $targetIso);
                return;
            }

            if ($subAction === 'pick_date') {
                $this->client->answerCallback($callbackId);
                $cachedDates = $this->dialog->getCachedDates($profile['role'] ?? 'student', $profile['selected_url'] ?? '');
                if (empty($cachedDates)) {
                    $today = $this->dialog->getIrkutskDateTime();
                    for ($d = 0; $d < 7; $d++) {
                        $cachedDates[] = (clone $today)->modify("+{$d} days")->format('Y-m-d');
                    }
                }
                $kb = $this->formatter->buildDatesKeyboard($cachedDates);
                $this->client->sendMessage($chatId, 'Выберите интересующую дату:', $kb);
                return;
            }

            if ($subAction === 'profile') {
                $this->client->answerCallback($callbackId);
                $this->client->sendMessage($chatId, 'Выберите новую роль:', $this->formatter->buildRoleKeyboard());
                return;
            }

            if ($subAction === 'sub_toggle') {
                $newStatus = $this->dialog->toggleSubscription($userId);
                $statusText = $newStatus ? 'Рассылка включена (19:00)' : 'Рассылка отключена';
                $this->client->answerCallback($callbackId, $statusText);
                $kb = $this->formatter->buildMainMenuKeyboard($newStatus);
                $this->client->sendMessage($chatId, "Статус ежедневной рассылки обновлён: *{$statusText}*", $kb);
                return;
            }

            if ($subAction === 'help') {
                $this->client->answerCallback($callbackId);
                $kb = $this->formatter->buildMainMenuKeyboard((bool)($profile['subscription_enabled'] ?? false));
                $this->client->sendMessage($chatId, $this->formatter->formatHelpMessage(), $kb);
                return;
            }

            $this->client->answerCallback($callbackId);
            $kb = $this->formatter->buildMainMenuKeyboard((bool)($profile['subscription_enabled'] ?? false));
            $this->client->sendMessage($chatId, 'Главное меню:', $kb);
            return;
        }

        if ($action === 'date') {
            $isoDate = $parts[1] ?? '';
            $this->client->answerCallback($callbackId);
            if (!empty($profile['selected_id']) && $isoDate !== '') {
                $this->sendScheduleToUser($chatId, $profile, $isoDate);
            }
            return;
        }

        $this->client->answerCallback($callbackId);
    }

    private function handleMessageCreated(array $update): void
    {
        $message = $update['message'] ?? [];
        $sender = $message['sender'] ?? [];
        $userId = $sender['user_id'] ?? null;
        $chatId = $message['recipient']['chat_id'] ?? null;
        $body = $message['body'] ?? [];
        $text = trim((string)($body['text'] ?? ''));

        if (!$userId || !$chatId) {
            return;
        }

        $this->dialog->upsertUser(
            $userId,
            $chatId,
            $sender['first_name'] ?? null,
            $sender['last_name'] ?? null,
            $sender['username'] ?? null
        );

        $profile = $this->dialog->getUserProfile($userId);

        if ($text === '/start') {
            if (!empty($profile['role']) && !empty($profile['selected_id'])) {
                $kb = $this->formatter->buildMainMenuKeyboard((bool)$profile['subscription_enabled']);
                $this->client->sendMessage($chatId, "Добро пожаловать обратно! Выбран профиль: *{$profile['selected_name']}*", $kb);
            } else {
                $this->client->sendMessage($chatId, $this->formatter->formatWelcomeMessage(), $this->formatter->buildRoleKeyboard());
            }
            return;
        }

        if ($text === '/help') {
            $kb = $this->formatter->buildMainMenuKeyboard((bool)($profile['subscription_enabled'] ?? false));
            $this->client->sendMessage($chatId, $this->formatter->formatHelpMessage(), $kb);
            return;
        }

        if ($text === '/today' && !empty($profile['selected_id'])) {
            $this->sendScheduleToUser($chatId, $profile, $this->dialog->getTodayIsoDate());
            return;
        }

        if ($text === '/tomorrow' && !empty($profile['selected_id'])) {
            $this->sendScheduleToUser($chatId, $profile, $this->dialog->getTomorrowIsoDate());
            return;
        }

        $role = $profile['role'] ?? 'student';
        $items = $this->dialog->getCatalogItems($role, $text);

        if (empty($items)) {
            $allItems = $this->dialog->getCatalogItems($role);
            $kb = $this->formatter->buildCatalogKeyboard($role, $allItems, 1);
            $this->client->sendMessage($chatId, "По запросу \"{$text}\" ничего не найдено. Выберите из списка:", $kb);
        } else {
            $kb = $this->formatter->buildCatalogKeyboard($role, $items, 1, 8, $text);
            $this->client->sendMessage($chatId, "Результаты поиска по запросу \"{$text}\":", $kb);
        }
    }

    private function sendScheduleToUser(int|string $chatId, array $profile, string $isoDate): void
    {
        $sched = $this->dialog->fetchScheduleForDate($profile, $isoDate);

        if ($sched['status'] === 'network_error') {
            $errMsg = $this->formatter->formatLoadErrorMessage($profile['selected_name'], $sched['error']);
            $kb = $this->formatter->buildMainMenuKeyboard((bool)$profile['subscription_enabled']);
            $this->client->sendMessage($chatId, $errMsg, $kb);
            return;
        }

        if ($sched['status'] === 'ambiguous') {
            $kb = $this->formatter->buildRoleKeyboard();
            $this->client->sendMessage($chatId, "⚠️ " . $sched['error'], $kb);
            return;
        }

        $messages = $this->formatter->formatScheduleMessage(
            $sched['target_name'],
            $sched['role'],
            $isoDate,
            $sched['raw_date'],
            $sched['day_of_week'],
            $sched['lessons'],
            $sched['status'],
            $sched['url_path'],
            $sched['source_updated_at'],
            false,
            $sched['cached_at']
        );

        $mainKb = $this->formatter->buildMainMenuKeyboard((bool)$profile['subscription_enabled']);
        foreach ($messages as $idx => $mText) {
            if ($idx === count($messages) - 1) {
                $this->client->sendMessage($chatId, $mText, $mainKb);
            } else {
                $this->client->sendMessage($chatId, $mText);
            }
        }
    }

    private function computeEventId(array $payload): string
    {
        if (isset($payload['message']['body']['mid'])) {
            return 'mid_' . $payload['message']['body']['mid'];
        }
        if (isset($payload['callback']['callback_id'])) {
            return 'cb_' . $payload['callback']['callback_id'];
        }
        $raw = json_encode($payload);
        return 'upd_' . hash('sha256', $raw);
    }

    private function isEventAlreadyProcessed(string $eventId): bool
    {
        $event = WebhookEvent::find($eventId);
        return $event !== null && $event->status === 'processed';
    }

    private function recordEvent(string $eventId, string $type, string $raw): void
    {
        $hash = hash('sha256', $raw);
        WebhookEvent::updateOrCreate(
            ['event_id' => $eventId],
            [
                'update_type' => $type,
                'payload_hash' => $hash,
                'status' => 'received',
                'created_at' => now(),
            ]
        );
    }

    private function markEventProcessed(string $eventId, string $status): void
    {
        WebhookEvent::where('event_id', $eventId)->update(['status' => $status]);
    }

    private function extractHeaderSecret(array $headers): string
    {
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'X-Max-Bot-Api-Secret') === 0 || strcasecmp($k, 'HTTP_X_MAX_BOT_API_SECRET') === 0) {
                return is_array($v) ? (string)($v[0] ?? '') : (string)$v;
            }
        }
        return '';
    }
}
