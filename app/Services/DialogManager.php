<?php

namespace App\Services;

use DateTime;
use DateTimeZone;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\CatalogItem;
use App\Models\ScheduleCache;

class DialogManager
{
    private PageLoader $loader;
    private ScheduleParser $parser;
    private string $timezone;
    private string $collegeBaseUrl;

    public function __construct(
        ?PageLoader $loader = null,
        ?ScheduleParser $parser = null,
        ?string $timezone = null,
        ?string $collegeBaseUrl = null
    ) {
        $this->loader = $loader ?? new PageLoader();
        $this->parser = $parser ?? new ScheduleParser();
        $this->timezone = $timezone ?? (string)config('bot.timezone', 'Asia/Irkutsk');
        $this->collegeBaseUrl = rtrim($collegeBaseUrl ?? (string)config('bot.college_base_url', 'http://rasp.irkbmk.ru'), '/');
    }

    public function getIrkutskDateTime(?string $modifier = null): DateTime
    {
        $tz = new DateTimeZone($this->timezone);
        $dt = new DateTime('now', $tz);
        if ($modifier !== null) {
            $dt->modify($modifier);
        }
        return $dt;
    }

    public function getTodayIsoDate(): string
    {
        return $this->getIrkutskDateTime()->format('Y-m-d');
    }

    public function getTomorrowIsoDate(): string
    {
        return $this->getIrkutskDateTime('+1 day')->format('Y-m-d');
    }

    public function upsertUser(
        int|string $userId,
        int|string $chatId,
        ?string $firstName = null,
        ?string $lastName = null,
        ?string $username = null
    ): void {
        User::updateOrCreate(
            ['user_id' => $userId],
            [
                'chat_id' => $chatId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $username,
                'is_blocked' => false,
            ]
        );

        UserProfile::firstOrCreate(
            ['user_id' => $userId],
            [
                'state' => 'initial',
                'subscription_enabled' => false,
            ]
        );
    }

    public function markUserBlocked(int|string $userId, bool $blocked = true): void
    {
        User::where('user_id', $userId)->update(['is_blocked' => $blocked]);
        if ($blocked) {
            UserProfile::where('user_id', $userId)->update(['subscription_enabled' => false]);
        }
    }

    public function getUserProfile(int|string $userId): ?array
    {
        $profile = UserProfile::where('user_id', $userId)->with('user')->first();
        if (!$profile) {
            return null;
        }

        $arr = $profile->toArray();
        if ($profile->user) {
            $arr['chat_id'] = $profile->user->chat_id;
            $arr['first_name'] = $profile->user->first_name;
            $arr['last_name'] = $profile->user->last_name;
            $arr['username'] = $profile->user->username;
            $arr['is_blocked'] = $profile->user->is_blocked;
        }
        return $arr;
    }

    public function setRole(int|string $userId, string $role): void
    {
        UserProfile::where('user_id', $userId)->update([
            'role' => $role,
            'selected_id' => null,
            'selected_name' => null,
            'selected_url' => null,
            'state' => 'selecting_entity',
        ]);
    }

    public function setState(int|string $userId, string $state, ?array $stateData = null): void
    {
        UserProfile::where('user_id', $userId)->update([
            'state' => $state,
            'state_data' => $stateData !== null ? json_encode($stateData, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    public function selectEntity(int|string $userId, int $catalogId): ?array
    {
        $item = $this->getCatalogItemById($catalogId);
        if ($item === null) {
            return null;
        }

        UserProfile::where('user_id', $userId)->update([
            'role' => $item['type'],
            'selected_id' => $item['id'],
            'selected_name' => $item['name'],
            'selected_url' => $item['url_path'],
            'state' => 'main_menu',
        ]);

        return $this->getUserProfile($userId);
    }

    public function toggleSubscription(int|string $userId, ?bool $explicitState = null): bool
    {
        $profile = $this->getUserProfile($userId);
        if ($profile === null) {
            return false;
        }

        $newState = $explicitState !== null ? (bool)$explicitState : !((bool)$profile['subscription_enabled']);
        UserProfile::where('user_id', $userId)->update(['subscription_enabled' => $newState]);

        return $newState;
    }

    public function getCatalogItemById(int $id): ?array
    {
        $item = CatalogItem::find($id);
        return $item ? $item->toArray() : null;
    }

    public function getCatalogItems(string $role, ?string $search = null): array
    {
        $this->ensureCatalogLoaded($role);

        $query = CatalogItem::where('type', $role)->where('is_active', true);
        if ($search !== null && trim($search) !== '') {
            $query->where('name', 'like', '%' . trim($search) . '%');
        }

        return $query->orderBy('name', 'asc')->get()->toArray();
    }

    public function ensureCatalogLoaded(string $role, bool $force = false): void
    {
        $count = CatalogItem::where('type', $role)->count();
        $lastSync = CatalogItem::where('type', $role)->max('last_verified_at');
        $needsSync = $force || $count === 0;

        if (!$needsSync && $lastSync !== null) {
            $diffSeconds = time() - strtotime($lastSync);
            if ($diffSeconds > 86400) {
                $needsSync = true;
            }
        }

        if ($needsSync) {
            $catalogUrl = $role === 'student'
                ? ($this->collegeBaseUrl . '/cg.htm')
                : ($this->collegeBaseUrl . '/cp.htm');

            $loadRes = $this->loader->loadUrl($catalogUrl);
            if ($loadRes['success'] && !empty($loadRes['html'])) {
                $items = $this->parser->parseCatalog($loadRes['html'], $role);
                $this->syncCatalog($role, $items);
            }
        }
    }

    public function syncCatalog(string $role, array $items): void
    {
        $now = now();
        $existing = CatalogItem::where('type', $role)->get()->keyBy('url_path');
        $activeUrls = [];

        foreach ($items as $item) {
            $url = $item['url_path'];
            $name = $item['name'];
            $activeUrls[] = $url;

            if (isset($existing[$url])) {
                $existing[$url]->update([
                    'name' => $name,
                    'is_active' => true,
                    'last_verified_at' => $now,
                ]);
            } else {
                CatalogItem::create([
                    'type' => $role,
                    'name' => $name,
                    'url_path' => $url,
                    'is_active' => true,
                    'last_verified_at' => $now,
                ]);
            }
        }

        if (!empty($activeUrls)) {
            CatalogItem::where('type', $role)
                ->whereNotIn('url_path', $activeUrls)
                ->update(['is_active' => false]);
        }
    }

    public function verifyAndRefreshTargetUrl(array $profile): array
    {
        $role = $profile['role'];
        $currentUrl = $profile['selected_url'];
        $expectedName = $profile['selected_name'];

        if (!$currentUrl || !$expectedName) {
            return [
                'status' => 'missing_profile',
                'url_path' => null,
                'name' => null
            ];
        }

        $fullUrl = $this->collegeBaseUrl . '/' . ltrim($currentUrl, '/');
        $loadRes = $this->loader->loadUrl($fullUrl);

        if (!$loadRes['success']) {
            return [
                'status' => 'network_error',
                'error' => $loadRes['error'],
                'url_path' => $currentUrl,
                'name' => $expectedName
            ];
        }

        $parsed = $this->parser->parseSchedulePage($loadRes['html'], $role);
        $pageTitle = $parsed['raw_title'] ?? '';

        $titlePrefix = $role === 'teacher' ? 'Преподаватель:' : 'Группа:';
        $cleanedTitle = trim(str_replace($titlePrefix, '', $pageTitle));

        if ($cleanedTitle === $expectedName) {
            return [
                'status' => 'ok',
                'url_path' => $currentUrl,
                'name' => $expectedName,
                'parsed_page' => $parsed
            ];
        }

        $this->ensureCatalogLoaded($role, true);
        $matches = CatalogItem::where('type', $role)
            ->where('name', $expectedName)
            ->where('is_active', true)
            ->get();

        if ($matches->count() === 1) {
            $newUrl = $matches[0]->url_path;
            $newId = $matches[0]->id;

            UserProfile::where('user_id', $profile['user_id'])->update([
                'selected_id' => $newId,
                'selected_url' => $newUrl,
            ]);

            $reloadRes = $this->loader->loadUrl($this->collegeBaseUrl . '/' . ltrim($newUrl, '/'));
            $reparsed = $reloadRes['success']
                ? $this->parser->parseSchedulePage($reloadRes['html'], $role)
                : null;

            return [
                'status' => 'rebound',
                'url_path' => $newUrl,
                'name' => $expectedName,
                'parsed_page' => $reparsed
            ];
        }

        return [
            'status' => 'ambiguous',
            'matches_count' => $matches->count(),
            'url_path' => $currentUrl,
            'name' => $expectedName,
            'parsed_page' => null
        ];
    }

    public function fetchScheduleForDate(array $profile, string $targetIsoDate): array
    {
        $verification = $this->verifyAndRefreshTargetUrl($profile);
        $role = $profile['role'];
        $targetName = $profile['selected_name'];
        $urlPath = $profile['selected_url'];

        if ($verification['status'] === 'ambiguous') {
            return [
                'status' => 'ambiguous',
                'target_name' => $targetName,
                'role' => $role,
                'iso_date' => $targetIsoDate,
                'lessons' => [],
                'url_path' => $urlPath,
                'error' => 'Запись в расписании изменила свой адрес или содержит несколько совпадений. Пожалуйста, выберите профиль заново.'
            ];
        }

        if (!empty($verification['parsed_page']) && !empty($verification['parsed_page']['success'])) {
            $parsedPage = $verification['parsed_page'];
            $urlPath = $verification['url_path'];

            $this->saveScheduleCacheBatch($role, $urlPath, $parsedPage);

            $dateSched = $this->parser->getDateSchedule($parsedPage, $targetIsoDate);

            return [
                'status' => $dateSched['status'],
                'target_name' => $targetName,
                'role' => $role,
                'iso_date' => $targetIsoDate,
                'raw_date' => $dateSched['raw_date'] ?? $this->formatIsoToRaw($targetIsoDate),
                'day_of_week' => $dateSched['day_of_week'] ?? '',
                'lessons' => $dateSched['lessons'] ?? [],
                'content_hash' => $dateSched['content_hash'] ?? '',
                'url_path' => $urlPath,
                'source_updated_at' => $parsedPage['source_updated_at'],
                'cached_at' => null,
                'is_changed' => false
            ];
        }

        $cached = ScheduleCache::where('target_type', $role)
            ->where('url_path', $urlPath)
            ->where('schedule_date', $targetIsoDate)
            ->first();

        if ($cached !== null) {
            $lessons = json_decode($cached->lessons_json, true) ?: [];
            $status = $cached->is_empty_day
                ? ScheduleParser::STATUS_PUBLISHED_EMPTY
                : ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS;

            return [
                'status' => $status,
                'target_name' => $targetName,
                'role' => $role,
                'iso_date' => $targetIsoDate,
                'raw_date' => $this->formatIsoToRaw($targetIsoDate),
                'day_of_week' => '',
                'lessons' => $lessons,
                'content_hash' => $cached->content_hash,
                'url_path' => $urlPath,
                'source_updated_at' => $cached->source_updated_at,
                'cached_at' => $cached->fetched_at ? $cached->fetched_at->format('Y-m-d H:i:s') : null,
                'is_changed' => false
            ];
        }

        return [
            'status' => 'network_error',
            'target_name' => $targetName,
            'role' => $role,
            'iso_date' => $targetIsoDate,
            'raw_date' => $this->formatIsoToRaw($targetIsoDate),
            'day_of_week' => '',
            'lessons' => [],
            'url_path' => $urlPath,
            'source_updated_at' => null,
            'cached_at' => null,
            'error' => $verification['error'] ?? 'Не удалось загрузить данные с сайта'
        ];
    }

    public function saveScheduleCacheBatch(string $role, string $urlPath, array $parsedPage): void
    {
        $now = now();
        $rawTitle = $parsedPage['raw_title'] ?? null;
        $updatedAt = $parsedPage['source_updated_at'] ?? null;

        foreach ($parsedPage['days'] as $isoDate => $dayData) {
            $lessonsJson = json_encode($dayData['lessons'], JSON_UNESCAPED_UNICODE);
            $hash = $dayData['content_hash'];
            $isEmpty = $dayData['is_empty_day'];

            ScheduleCache::updateOrCreate(
                [
                    'target_type' => $role,
                    'url_path' => $urlPath,
                    'schedule_date' => $isoDate,
                ],
                [
                    'raw_title' => $rawTitle,
                    'source_updated_at' => $updatedAt,
                    'lessons_json' => $lessonsJson,
                    'content_hash' => $hash,
                    'is_empty_day' => $isEmpty,
                    'fetched_at' => $now,
                ]
            );
        }
    }

    public function getCachedDates(string $role, string $urlPath): array
    {
        return ScheduleCache::where('target_type', $role)
            ->where('url_path', $urlPath)
            ->where('schedule_date', '>=', now()->toDateString())
            ->orderBy('schedule_date', 'asc')
            ->limit(14)
            ->pluck('schedule_date')
            ->map(fn($d) => is_object($d) ? $d->format('Y-m-d') : $d)
            ->toArray();
    }

    private function formatIsoToRaw(string $isoDate): string
    {
        $p = explode('-', $isoDate);
        if (count($p) === 3) {
            return "{$p[2]}.{$p[1]}.{$p[0]}";
        }
        return $isoDate;
    }
}
