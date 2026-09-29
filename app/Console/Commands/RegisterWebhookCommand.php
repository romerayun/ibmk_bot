<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\MaxClient;

class RegisterWebhookCommand extends Command
{
    protected $signature = 'bot:register-webhook {--list : List active subscriptions} {--delete : Delete webhook subscription} {--url= : Webhook URL} {--secret= : Webhook secret}';
    protected $description = 'Register or manage MAX bot webhook subscriptions';

    public function handle(MaxClient $client): int
    {
        if (!$client->hasToken()) {
            $this->error('Ошибка: Переменная окружения MAX_BOT_TOKEN не задана в .env.');
            return Command::FAILURE;
        }

        if ($this->option('list')) {
            $this->info('Запрос списка активных вебхук-подписок в MAX...');
            $res = $client->getSubscriptions();
            $this->line(json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return Command::SUCCESS;
        }

        $url = (string)($this->option('url') ?: config('bot.webhook_url', ''));
        $secret = (string)($this->option('secret') ?: config('bot.webhook_secret', ''));

        if ($this->option('delete')) {
            if ($url === '') {
                $this->error('Ошибка: Укажите URL для удаления (--url=https://... или MAX_WEBHOOK_URL).');
                return Command::FAILURE;
            }
            $this->info("Удаление вебхук-подписки для URL: {$url}...");
            $res = $client->deleteSubscription($url);
            $this->line(json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return Command::SUCCESS;
        }

        if ($url === '' || !str_starts_with($url, 'https://')) {
            $this->error("Ошибка: MAX_WEBHOOK_URL должен начинаться с https:// (текущее значение: \"{$url}\").");
            return Command::FAILURE;
        }

        if ($secret !== '' && !preg_match('/^[\w-]+$/', $secret)) {
            $this->error('Ошибка: Секрет MAX_WEBHOOK_SECRET может содержать только символы A-Z, a-z, 0-9, _ и -.');
            return Command::FAILURE;
        }

        $this->info("Регистрация Webhook в MAX...");
        $this->line("URL: {$url}");
        $this->line("Secret: " . ($secret !== '' ? str_repeat('*', strlen($secret)) : '(не задан)'));

        $res = $client->subscribeWebhook($url, $secret);
        $this->line("Ответ API MAX:");
        $this->line(json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        if (!empty($res['success'])) {
            $this->info('✅ Вебхук успешно зарегистрирован!');
            return Command::SUCCESS;
        }

        $this->error('❌ Ошибка регистрации вебхука.');
        return Command::FAILURE;
    }
}
