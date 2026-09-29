<?php

namespace App\Services;

class PageLoader
{
    private array $cycleCache = [];
    private float $lastRequestTime = 0.0;
    private int $rateLimitDelayMs;
    private int $timeoutSeconds;
    private int $maxRetries;

    public function __construct(
        ?int $rateLimitDelayMs = null,
        int $timeoutSeconds = 10,
        int $maxRetries = 2
    ) {
        $this->rateLimitDelayMs = $rateLimitDelayMs ?? (int)config('bot.rate_limit_delay_ms', 100);
        $this->timeoutSeconds = $timeoutSeconds;
        $this->maxRetries = $maxRetries;
    }

    public function clearCycleCache(): void
    {
        $this->cycleCache = [];
    }

    public function loadUrl(string $url): array
    {
        if (isset($this->cycleCache[$url])) {
            return [
                'success' => true,
                'html' => $this->cycleCache[$url]['html'],
                'http_code' => $this->cycleCache[$url]['http_code'],
                'error' => null,
                'from_cache' => true
            ];
        }

        $attempts = 0;
        $lastError = null;
        $httpCode = 0;

        while ($attempts <= $this->maxRetries) {
            $attempts++;
            $this->applyRateLimit();

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => $this->timeoutSeconds,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; IBMKMaxScheduleBot/1.0)',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            $response = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
                $this->cycleCache[$url] = [
                    'html' => $response,
                    'http_code' => $httpCode
                ];
                return [
                    'success' => true,
                    'html' => $response,
                    'http_code' => $httpCode,
                    'error' => null,
                    'from_cache' => false
                ];
            }

            $lastError = $curlErr !== '' ? $curlErr : "HTTP code $httpCode";
            if ($attempts <= $this->maxRetries) {
                usleep(250000);
            }
        }

        return [
            'success' => false,
            'html' => null,
            'http_code' => $httpCode,
            'error' => $lastError,
            'from_cache' => false
        ];
    }

    private function applyRateLimit(): void
    {
        if ($this->rateLimitDelayMs <= 0) {
            return;
        }

        $now = microtime(true);
        $elapsedMs = ($now - $this->lastRequestTime) * 1000.0;
        if ($this->lastRequestTime > 0 && $elapsedMs < $this->rateLimitDelayMs) {
            $sleepUs = (int)(($this->rateLimitDelayMs - $elapsedMs) * 1000);
            if ($sleepUs > 0) {
                usleep($sleepUs);
            }
        }
        $this->lastRequestTime = microtime(true);
    }
}
