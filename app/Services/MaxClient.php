<?php

namespace App\Services;

class MaxClient
{
    private string $baseUrl;
    private string $token;
    private bool $dryRun;
    private float $lastRequestTime = 0.0;
    private int $minRequestIntervalUs = 35000;

    public function __construct(?string $token = null, ?string $baseUrl = null, ?bool $dryRun = null)
    {
        $this->token = $token ?? (string)config('bot.token', '');
        $this->baseUrl = rtrim($baseUrl ?? (string)config('bot.api_base_url', 'https://platform-api2.max.ru'), '/');
        $this->dryRun = $dryRun ?? (bool)config('bot.dry_run', false);
    }

    public function hasToken(): bool
    {
        return $this->token !== '';
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function getMe(): array
    {
        if (!$this->hasToken()) {
            return [
                'success' => false,
                'error' => 'MAX_BOT_TOKEN is not configured',
                'http_code' => 0
            ];
        }

        return $this->request('GET', '/me');
    }

    public function sendMessage(
        int|string $chatId,
        string $text,
        ?array $keyboard = null,
        string $format = 'markdown'
    ): array {
        if ($this->dryRun) {
            return [
                'success' => true,
                'dry_run' => true,
                'message_id' => 'dry_run_mid_' . bin2hex(random_bytes(6)),
                'http_code' => 200,
                'error' => null,
                'is_blocked' => false
            ];
        }

        if (!$this->hasToken()) {
            return [
                'success' => false,
                'dry_run' => false,
                'message_id' => null,
                'http_code' => 0,
                'error' => 'MAX_BOT_TOKEN is not configured',
                'is_blocked' => false
            ];
        }

        $body = [
            'text' => $text,
            'format' => $format,
        ];

        if ($keyboard !== null) {
            $body['attachments'] = [$keyboard];
        }

        $endpoint = '/messages?chat_id=' . urlencode((string)$chatId);
        $res = $this->request('POST', $endpoint, $body);

        $isBlocked = false;
        if (!$res['success']) {
            if ($res['http_code'] === 403 || $res['http_code'] === 404) {
                $isBlocked = true;
            } elseif (isset($res['data']['code']) && in_array($res['data']['code'], ['chat.denied', 'user.blocked', 'chat.not_found'], true)) {
                $isBlocked = true;
            }
        }

        return [
            'success' => $res['success'],
            'dry_run' => false,
            'message_id' => $res['data']['message']['body']['mid'] ?? ($res['data']['mid'] ?? null),
            'http_code' => $res['http_code'],
            'error' => $res['error'],
            'is_blocked' => $isBlocked,
            'raw_data' => $res['data'] ?? null
        ];
    }

    public function answerCallback(
        string $callbackId,
        ?string $notification = null,
        ?string $newText = null,
        ?array $newKeyboard = null,
        string $format = 'markdown'
    ): array {
        if ($this->dryRun) {
            return [
                'success' => true,
                'dry_run' => true,
                'http_code' => 200,
                'error' => null
            ];
        }

        if (!$this->hasToken()) {
            return [
                'success' => false,
                'dry_run' => false,
                'http_code' => 0,
                'error' => 'MAX_BOT_TOKEN is not configured'
            ];
        }

        $payload = [];
        if ($notification !== null && $notification !== '') {
            $payload['notification'] = $notification;
        }

        if ($newText !== null && $newText !== '') {
            $msgBody = [
                'text' => $newText,
                'format' => $format
            ];
            if ($newKeyboard !== null) {
                $msgBody['attachments'] = [$newKeyboard];
            }
            $payload['message'] = $msgBody;
        }

        $endpoint = '/answers?callback_id=' . urlencode($callbackId);
        return $this->request('POST', $endpoint, $payload);
    }

    public function subscribeWebhook(
        string $url,
        string $secret,
        array $updateTypes = ['message_created', 'message_callback', 'bot_started', 'bot_stopped']
    ): array {
        if (!$this->hasToken()) {
            return [
                'success' => false,
                'error' => 'MAX_BOT_TOKEN is not configured',
                'http_code' => 0
            ];
        }

        $body = [
            'url' => $url,
            'secret' => $secret,
            'update_types' => $updateTypes
        ];

        return $this->request('POST', '/subscriptions', $body);
    }

    public function getSubscriptions(): array
    {
        if (!$this->hasToken()) {
            return [
                'success' => false,
                'error' => 'MAX_BOT_TOKEN is not configured',
                'http_code' => 0
            ];
        }

        return $this->request('GET', '/subscriptions');
    }

    public function deleteSubscription(string $url): array
    {
        if (!$this->hasToken()) {
            return [
                'success' => false,
                'error' => 'MAX_BOT_TOKEN is not configured',
                'http_code' => 0
            ];
        }

        return $this->request('DELETE', '/subscriptions?url=' . urlencode($url));
    }

    private function request(string $method, string $endpoint, ?array $payload = null): array
    {
        $this->throttle();

        $url = $this->baseUrl . $endpoint;
        $headers = [
            'Authorization: ' . $this->token,
            'Accept: application/json'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($payload !== null) {
                $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
                $headers[] = 'Content-Type: application/json';
            }
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        } elseif ($method === 'PATCH') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            if ($payload !== null) {
                $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
                $headers[] = 'Content-Type: application/json';
            }
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'error' => $curlError ?: 'Connection error',
                'data' => null
            ];
        }

        $decoded = json_decode($response, true);
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'success' => true,
                'http_code' => $httpCode,
                'error' => null,
                'data' => $decoded
            ];
        }

        $errMsg = $decoded['message'] ?? ($decoded['error'] ?? "HTTP error {$httpCode}");
        return [
            'success' => false,
            'http_code' => $httpCode,
            'error' => $errMsg,
            'data' => $decoded
        ];
    }

    private function throttle(): void
    {
        $now = microtime(true);
        $elapsedUs = (int)(($now - $this->lastRequestTime) * 1000000);
        if ($this->lastRequestTime > 0 && $elapsedUs < $this->minRequestIntervalUs) {
            usleep($this->minRequestIntervalUs - $elapsedUs);
        }
        $this->lastRequestTime = microtime(true);
    }
}
