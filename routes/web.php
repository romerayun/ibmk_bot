<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\MailingController;
use App\Http\Controllers\Admin\WebhookLogController;

Route::get('/public/lavita/{path?}', function (?string $path = null) {
    $base = realpath(public_path('lavita'));
    abort_unless($base, 404);

    $relative = ltrim(str_replace('\\', '/', (string) $path), '/');
    abort_if(str_contains($relative, '..'), 404);

    $target = $relative === '' ? $base : realpath($base.DIRECTORY_SEPARATOR.$relative);
    abort_if(
        $target === false
        || ($target !== $base && !str_starts_with($target, $base.DIRECTORY_SEPARATOR)),
        404
    );

    if (is_dir($target)) {
        $prefix = '/public/lavita'.($relative === '' ? '' : '/'.$relative);
        if (!str_ends_with(request()->getPathInfo(), '/')) {
            return redirect($prefix.'/');
        }

        $index = $target.DIRECTORY_SEPARATOR.'index.html';
        abort_unless(is_file($index), 404);

        return response()->file($index);
    }

    return response()->file($target);
})->where('path', '.*');

Route::get('/', [AuthController::class, 'showLogin'])->name('admin.login');
Route::post('/', [AuthController::class, 'login'])->name('admin.login.submit');

Route::get('/login', fn() => redirect()->route('admin.login'));
Route::get('/admin/login', fn() => redirect()->route('admin.login'));
Route::post('/admin/login', [AuthController::class, 'login']);

Route::get('/health', [HealthController::class, 'status']);
Route::post('/webhook', [WebhookController::class, 'handle']);
Route::post('/webhook.php', [WebhookController::class, 'handle']);

Route::prefix('admin')->name('admin.')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::middleware(['web', 'admin.auth'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::post('/cron/trigger', [DashboardController::class, 'triggerCron'])->name('cron.trigger');
        Route::post('/catalog/sync', [DashboardController::class, 'syncCatalog'])->name('catalog.sync');
        Route::post('/cache/clear', [DashboardController::class, 'clearCache'])->name('cache.clear');
        Route::post('/webhook/register', [DashboardController::class, 'registerWebhook'])->name('webhook.register');
        Route::post('/message/test', [DashboardController::class, 'sendTestMessage'])->name('message.test');

        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::post('/users/{userId}/toggle-sub', [UserController::class, 'toggleSubscription'])->name('users.toggle-sub');
        Route::post('/users/{userId}/toggle-block', [UserController::class, 'toggleBlock'])->name('users.toggle-block');

        Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog');
        Route::post('/catalog/sync-all', [CatalogController::class, 'sync'])->name('catalog.sync-all');

        Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules');
        Route::post('/schedules/refresh', [ScheduleController::class, 'refresh'])->name('schedules.refresh');
        Route::post('/schedules/clear', [ScheduleController::class, 'clear'])->name('schedules.clear');

        Route::get('/mailings', [MailingController::class, 'index'])->name('mailings');

        Route::get('/webhook-logs', [WebhookLogController::class, 'index'])->name('webhook_logs');
        Route::post('/webhook-logs/clear', [WebhookLogController::class, 'clear'])->name('webhook_logs.clear');
    });
});
