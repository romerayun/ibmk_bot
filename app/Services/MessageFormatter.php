<?php

namespace App\Services;

class MessageFormatter
{
    private string $collegeBaseUrl;

    public function __construct(?string $collegeBaseUrl = null)
    {
        $this->collegeBaseUrl = rtrim($collegeBaseUrl ?? (string)config('bot.college_base_url', 'http://rasp.irkbmk.ru'), '/');
    }

    public function formatScheduleMessage(
        string $targetName,
        string $role,
        string $isoDate,
        string $rawDate,
        string $dayOfWeek,
        array $lessons,
        string $status,
        ?string $urlPath = null,
        ?string $sourceUpdatedAt = null,
        bool $isChanged = false,
        ?string $cachedAt = null
    ): array {
        $sourceUrl = $urlPath ? ($this->collegeBaseUrl . '/' . ltrim($urlPath, '/')) : '';
        $roleTitle = $role === 'teacher' ? 'Преподаватель' : 'Группа';
        $cleanedName = preg_replace('/^(?:Группа|Преподаватель)\s*:\s*/ui', '', $targetName);

        $lines = [];

        if ($isChanged) {
            $lines[] = "⚠️ *Внимание! Расписание изменилось!*";
            $lines[] = "";
        }

        if ($cachedAt !== null) {
            $lines[] = "ℹ️ *Показано сохранённое расписание*";
            $lines[] = "(Свежие данные с сайта получить не удалось. Сохранено: $cachedAt)";
            $lines[] = "";
        }

        $lines[] = "📅 *{$rawDate}* ({$dayOfWeek})";
        $lines[] = "👤 *{$roleTitle}:* {$cleanedName}";
        $lines[] = "───────────────────";

        if ($status === ScheduleParser::STATUS_NOT_YET_PUBLISHED) {
            $lines[] = "⏳ *Расписание на эту дату ещё не опубликовано.*";
        } elseif ($status === ScheduleParser::STATUS_PUBLISHED_EMPTY || empty($lessons)) {
            $lines[] = "🎉 *На этот день занятий нет.*";
        } else {
            $lessonsByPair = [];
            foreach ($lessons as $lesson) {
                $p = (int)$lesson['pair'];
                $lessonsByPair[$p][] = $lesson;
            }
            ksort($lessonsByPair);

            foreach ($lessonsByPair as $pairNum => $pairLessons) {
                $lines[] = "🔹 *Пара {$pairNum}*";
                foreach ($pairLessons as $l) {
                    $itemParts = [];
                    if (!empty($l['subgroup'])) {
                        $itemParts[] = "[п/г {$l['subgroup']}]";
                    }
                    $subj = $l['subject'];
                    if (!empty($l['type'])) {
                        $subj .= " ({$l['type']})";
                    }
                    $itemParts[] = $subj;

                    $lines[] = "  • " . implode(' ', $itemParts);

                    $meta = [];
                    if (!empty($l['room'])) {
                        $meta[] = "Ауд: " . $l['room'];
                    }
                    if ($role === 'student' && !empty($l['teacher'])) {
                        $meta[] = "Преп: " . $l['teacher'];
                    }
                    if ($role === 'teacher' && !empty($l['group'])) {
                        $meta[] = "Гр: " . $l['group'];
                    }

                    if (!empty($meta)) {
                        $lines[] = "    " . implode(' | ', $meta);
                    }
                }
                $lines[] = "";
            }
        }

        $lines[] = "───────────────────";
        if ($sourceUpdatedAt) {
            $lines[] = "🕒 Обновлено на сайте: {$sourceUpdatedAt}";
        }
        if ($sourceUrl !== '') {
            $lines[] = "🔗 Источник: {$sourceUrl}";
        }

        $text = implode("\n", $lines);
        return $this->chunkText($text, 3900);
    }

    public function formatLoadErrorMessage(string $targetName, string $error, ?string $cachedAt = null): string
    {
        $lines = [
            "⚠️ *Не удалось загрузить расписание для {$targetName}*",
            "",
            "Сайт колледжа в данный момент недоступен или произошла ошибка связи: {$error}",
            ""
        ];
        if ($cachedAt !== null) {
            $lines[] = "Ранее сохранённых данных за эту дату не найдено.";
        }
        $lines[] = "Пожалуйста, попробуйте повторить запрос через несколько минут.";
        return implode("\n", $lines);
    }

    public function formatWelcomeMessage(): string
    {
        return "👋 *Добро пожаловать в бот расписания ИБМК!*\n\nПожалуйста, выберите вашу роль:";
    }

    public function formatProfileSavedMessage(string $role, string $targetName, bool $subEnabled): string
    {
        $roleName = $role === 'teacher' ? 'Преподаватель' : 'Студент';
        $subStatus = $subEnabled ? 'включена (19:00)' : 'отключена';

        return "✅ *Профиль успешно сохранён!*\n\n" .
            "Роль: *{$roleName}*\n" .
            "Выбрано: *{$targetName}*\n" .
            "Ежедневная рассылка на завтра: *{$subStatus}*\n\n" .
            "Выберите действие в меню:";
    }

    public function formatHelpMessage(): string
    {
        return "ℹ️ *Справка по боту расписания ИБМК*\n\n" .
            "• *Сегодня* — расписание на текущий день\n" .
            "• *Завтра* — расписание на следующий день\n" .
            "• *Выбрать дату* — просмотр расписания на выбранную дату\n" .
            "• *Изменить профиль* — сменить группу или преподавателя\n" .
            "• *Рассылка* — включить или отключить авто-рассылку на завтра в 19:00\n" .
            "• *Поиск* — введите текст (номер группы или фамилию преподавателя) в чат для быстрого поиска";
    }

    public function buildRoleKeyboard(): array
    {
        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => [
                    [
                        ['type' => 'callback', 'text' => '👨‍🎓 Студент', 'payload' => 'role:student'],
                        ['type' => 'callback', 'text' => '👩‍🏫 Преподаватель', 'payload' => 'role:teacher']
                    ]
                ]
            ]
        ];
    }

    public function buildMainMenuKeyboard(bool $subEnabled): array
    {
        $subText = $subEnabled ? '🔔 Рассылка: Вкл' : '🔕 Рассылка: Выкл';

        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => [
                    [
                        ['type' => 'callback', 'text' => '📅 Сегодня', 'payload' => 'menu:today'],
                        ['type' => 'callback', 'text' => '📆 Завтра', 'payload' => 'menu:tomorrow']
                    ],
                    [
                        ['type' => 'callback', 'text' => '🗓 Выбрать дату', 'payload' => 'menu:pick_date'],
                        ['type' => 'callback', 'text' => '⚙️ Изменить профиль', 'payload' => 'menu:profile']
                    ],
                    [
                        ['type' => 'callback', 'text' => $subText, 'payload' => 'menu:sub_toggle'],
                        ['type' => 'callback', 'text' => '❓ Помощь', 'payload' => 'menu:help']
                    ]
                ]
            ]
        ];
    }

    public function buildOfferSubscriptionKeyboard(): array
    {
        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => [
                    [
                        ['type' => 'callback', 'text' => '🔔 Включить рассылку', 'payload' => 'sub:enable'],
                        ['type' => 'callback', 'text' => 'В главное меню ➡️', 'payload' => 'menu:main']
                    ]
                ]
            ]
        ];
    }

    public function buildDatesKeyboard(array $isoDates): array
    {
        $rows = [];
        $currentRow = [];

        foreach ($isoDates as $iso) {
            $parts = explode('-', $iso);
            $label = $parts[2] . '.' . $parts[1];
            $currentRow[] = [
                'type' => 'callback',
                'text' => $label,
                'payload' => 'date:' . $iso
            ];
            if (count($currentRow) === 3) {
                $rows[] = $currentRow;
                $currentRow = [];
            }
        }
        if (!empty($currentRow)) {
            $rows[] = $currentRow;
        }

        $rows[] = [
            ['type' => 'callback', 'text' => '⬅️ Назад в меню', 'payload' => 'menu:main']
        ];

        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => $rows
            ]
        ];
    }

    public function buildCatalogKeyboard(string $role, array $items, int $page = 1, int $perPage = 8, ?string $searchQuery = null): array
    {
        $totalItems = count($items);
        $totalPages = max(1, (int)ceil($totalItems / $perPage));
        $page = max(1, min($page, $totalPages));

        $offset = ($page - 1) * $perPage;
        $pageItems = array_slice($items, $offset, $perPage);

        $rows = [];
        $row = [];
        foreach ($pageItems as $item) {
            $row[] = [
                'type' => 'callback',
                'text' => $item['name'],
                'payload' => 'sel:' . $role . ':' . $item['id']
            ];
            if (count($row) === 2) {
                $rows[] = $row;
                $row = [];
            }
        }
        if (!empty($row)) {
            $rows[] = $row;
        }

        $navRow = [];
        if ($page > 1) {
            $prevPayload = 'p:' . $role . ':' . ($page - 1) . ($searchQuery ? ':' . urlencode($searchQuery) : '');
            $navRow[] = ['type' => 'callback', 'text' => '⬅️ Назад', 'payload' => $prevPayload];
        }
        $navRow[] = ['type' => 'callback', 'text' => "Стр. {$page}/{$totalPages}", 'payload' => 'noop'];
        if ($page < $totalPages) {
            $nextPayload = 'p:' . $role . ':' . ($page + 1) . ($searchQuery ? ':' . urlencode($searchQuery) : '');
            $navRow[] = ['type' => 'callback', 'text' => 'Вперёд ➡️', 'payload' => $nextPayload];
        }
        $rows[] = $navRow;

        $rows[] = [
            ['type' => 'callback', 'text' => '🔄 Сменить роль', 'payload' => 'menu:profile'],
            ['type' => 'callback', 'text' => 'В главное меню', 'payload' => 'menu:main']
        ];

        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => $rows
            ]
        ];
    }

    private function chunkText(string $text, int $maxLen = 3900): array
    {
        if (mb_strlen($text, 'UTF-8') <= $maxLen) {
            return [$text];
        }

        $chunks = [];
        $lines = explode("\n", $text);
        $currentChunk = '';

        foreach ($lines as $line) {
            $candidate = $currentChunk === '' ? $line : $currentChunk . "\n" . $line;
            if (mb_strlen($candidate, 'UTF-8') > $maxLen) {
                if ($currentChunk !== '') {
                    $chunks[] = $currentChunk;
                }
                $currentChunk = $line;
            } else {
                $currentChunk = $candidate;
            }
        }

        if ($currentChunk !== '') {
            $chunks[] = $currentChunk;
        }

        return $chunks;
    }
}
