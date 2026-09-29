<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\CatalogItem;
use App\Models\ScheduleCache;
use App\Models\MailingDelivery;
use App\Models\WebhookEvent;
use App\Services\SchedulerService;
use App\Services\DialogManager;
use App\Services\MaxClient;

class DashboardController extends Controller
{
    public function index(MaxClient $client, DialogManager $dialog): View
    {
        $todayIso = $dialog->getTodayIsoDate();

        $stats = [
            'total_users' => User::count(),
            'active_subscribers' => UserProfile::where('subscription_enabled', true)->count(),
            'blocked_users' => User::where('is_blocked', true)->count(),
            'catalog_groups' => CatalogItem::where('type', 'student')->where('is_active', true)->count(),
            'catalog_teachers' => CatalogItem::where('type', 'teacher')->where('is_active', true)->count(),
            'cached_schedules' => ScheduleCache::count(),
            'deliveries_today' => MailingDelivery::where('schedule_date', $todayIso)->where('status', 'sent')->count(),
            'events_total' => WebhookEvent::count(),
        ];

        $recentUsers = User::with('profile')->orderBy('created_at', 'desc')->limit(6)->get();
        $recentDeliveries = MailingDelivery::with('user')->orderBy('updated_at', 'desc')->limit(6)->get();
        $recentEvents = WebhookEvent::orderBy('created_at', 'desc')->limit(6)->get();

        $botInfo = $client->hasToken() ? $client->getMe() : null;
        $subscriptions = $client->hasToken() ? $client->getSubscriptions() : null;

        return view('admin.dashboard', compact(
            'stats',
            'recentUsers',
            'recentDeliveries',
            'recentEvents',
            'botInfo',
            'subscriptions',
            'todayIso'
        ));
    }

    public function triggerCron(Request $request, SchedulerService $scheduler): RedirectResponse
    {
        $dryRun = (bool)$request->input('dry_run', false);
        if ($dryRun) {
            config(['bot.dry_run' => true]);
        }

        $res = $scheduler->runCron(true);

        if (!empty($res['success'])) {
            $msg = "Рассылка выполнена. Проверено: {$res['subscribers_checked']}, Отправлено: {$res['messages_sent']}, Изменений: {$res['changes_sent']}";
            return redirect()->route('admin.dashboard')->with('success', $msg);
        }

        return redirect()->route('admin.dashboard')->with('error', 'Ошибка выполнения рассылки: ' . ($res['message'] ?? 'Заблокировано другим процессом'));
    }

    public function syncCatalog(DialogManager $dialog): RedirectResponse
    {
        $dialog->ensureCatalogLoaded('student', true);
        $dialog->ensureCatalogLoaded('teacher', true);

        return redirect()->route('admin.dashboard')->with('success', 'Справочники групп и преподавателей успешно синхронизированы с сайтом колледжа');
    }

    public function clearCache(): RedirectResponse
    {
        ScheduleCache::truncate();
        return redirect()->route('admin.dashboard')->with('success', 'Кеш расписания полностью очищен');
    }

    public function registerWebhook(Request $request, MaxClient $client): RedirectResponse
    {
        $url = (string)($request->input('url') ?: config('bot.webhook_url'));
        $secret = (string)($request->input('secret') ?: config('bot.webhook_secret'));

        if ($url === '' || !str_starts_with($url, 'https://')) {
            return redirect()->route('admin.dashboard')->with('error', 'URL вебхука должен начинаться с https://');
        }

        $res = $client->subscribeWebhook($url, $secret);
        if (!empty($res['success'])) {
            return redirect()->route('admin.dashboard')->with('success', 'Вебхук успешно зарегистрирован в MAX!');
        }

        return redirect()->route('admin.dashboard')->with('error', 'Ошибка регистрации вебхука: ' . ($res['error'] ?? 'Неизвестная ошибка'));
    }

    public function sendTestMessage(Request $request, MaxClient $client): RedirectResponse
    {
        $request->validate([
            'chat_id' => 'required',
            'text' => 'required|string',
        ]);

        $res = $client->sendMessage($request->input('chat_id'), $request->input('text'));
        if (!empty($res['success'])) {
            return redirect()->route('admin.dashboard')->with('success', 'Тестовое сообщение успешно отправлено! MID: ' . ($res['message_id'] ?? 'dry-run'));
        }

        return redirect()->route('admin.dashboard')->with('error', 'Ошибка отправки сообщения: ' . ($res['error'] ?? 'Неизвестная ошибка'));
    }
}
