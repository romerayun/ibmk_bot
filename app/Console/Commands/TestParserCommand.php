<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ScheduleParser;
use App\Services\PageLoader;
use App\Services\MessageFormatter;
use App\Services\DialogManager;

class TestParserCommand extends Command
{
    protected $signature = 'bot:test-parser {--url= : URL of schedule page} {--role=student : Role (student or teacher)} {--date= : Target ISO date (YYYY-MM-DD)} {--fixture= : Local fixture file name}';
    protected $description = 'Test HTML schedule parsing and message formatting without MAX token';

    public function handle(
        ScheduleParser $parser,
        PageLoader $loader,
        MessageFormatter $formatter,
        DialogManager $dialog
    ): int {
        $role = (string)$this->option('role');
        $date = (string)($this->option('date') ?: $dialog->getTomorrowIsoDate());

        $html = null;
        $sourceLabel = '';

        if ($this->option('fixture')) {
            $fixtureName = basename((string)$this->option('fixture'));
            $fixturePath = base_path('tests/fixtures/' . $fixtureName . '.html');
            if (!file_exists($fixturePath)) {
                $this->error("Файл фикстуры не найден: {$fixturePath}");
                return Command::FAILURE;
            }
            $html = file_get_contents($fixturePath);
            $sourceLabel = "Локальная фикстура: " . basename($fixturePath);
        } else {
            $targetUrl = (string)($this->option('url') ?: ($role === 'teacher'
                ? 'http://rasp.irkbmk.ru/cp1.htm'
                : 'http://rasp.irkbmk.ru/cg11.htm'));

            $this->info("Загрузка реальной страницы: {$targetUrl}...");
            $res = $loader->loadUrl($targetUrl);
            if (!$res['success']) {
                $this->error("Ошибка загрузки страницы: {$res['error']}");
                return Command::FAILURE;
            }
            $html = $res['html'];
            $sourceLabel = "Сайт колледжа: {$targetUrl}";
        }

        $this->info("Разбор HTML страницы ({$sourceLabel})...");
        $parsed = $parser->parseSchedulePage($html, $role);

        if (!$parsed['success']) {
            $this->error("Ошибка парсинга: {$parsed['error']}");
            return Command::FAILURE;
        }

        $this->line("==========================================");
        $this->line("Заголовок страницы: " . ($parsed['raw_title'] ?? 'не указан'));
        $this->line("Дата обновления:    " . ($parsed['source_updated_at'] ?? 'не указана'));
        $this->line("Опубликовано дней:  " . count($parsed['days']));
        $this->line("Список дат в расписании:");
        foreach ($parsed['days'] as $iso => $dayInfo) {
            $cnt = count($dayInfo['lessons']);
            $flag = $dayInfo['is_empty_day'] ? ' [ЗАНЯТИЙ НЕТ]' : " ({$cnt} занятий)";
            $this->line("  • {$dayInfo['raw_date']} ({$dayInfo['day_of_week']}) -> {$iso}{$flag}");
        }
        $this->line("==========================================");

        $this->info("Проверка даты: {$date}");
        $dateSchedule = $parser->getDateSchedule($parsed, $date);

        $this->line("Статус даты: {$dateSchedule['status']}");
        if (isset($dateSchedule['content_hash'])) {
            $this->line("Хэш контента: " . $dateSchedule['content_hash']);
        }

        $rawDate = $dateSchedule['raw_date'] ?? $date;
        $dow = $dateSchedule['day_of_week'] ?? '';
        $lessons = $dateSchedule['lessons'] ?? [];
        $targetName = $parsed['raw_title'] ?? 'Неизвестно';

        $messages = $formatter->formatScheduleMessage(
            $targetName,
            $role,
            $date,
            $rawDate,
            $dow,
            $lessons,
            $dateSchedule['status'],
            (string)$this->option('url'),
            $parsed['source_updated_at']
        );

        $this->line(PHP_EOL . "--- Текст формируемого сообщения для мессенджера MAX ---");
        foreach ($messages as $idx => $m) {
            if (count($messages) > 1) {
                $this->line("[Часть " . ($idx + 1) . "/" . count($messages) . "]");
            }
            $this->line($m . PHP_EOL);
        }
        $this->line("--------------------------------------------------------");
        $this->info("✅ Проверка парсера завершена успешно без токена MAX.");

        return Command::SUCCESS;
    }
}
