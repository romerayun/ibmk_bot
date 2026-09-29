<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use DOMElement;

class ScheduleParser
{
    public const STATUS_PUBLISHED_WITH_LESSONS = 'published_with_lessons';
    public const STATUS_PUBLISHED_EMPTY = 'published_empty';
    public const STATUS_NOT_YET_PUBLISHED = 'not_yet_published';

    public function parseCatalog(string $html, string $type): array
    {
        $dom = $this->createDom($html);
        $xpath = new DOMXPath($dom);

        $nodes = $xpath->query('//table[contains(@class,"inf")]//a[@href]');
        $items = [];
        $seen = [];

        foreach ($nodes as $node) {
            $href = trim($node->getAttribute('href'));
            $name = trim($node->textContent);

            if ($name === '' || $href === '' || str_starts_with($href, 'index') || str_starts_with($href, 'http')) {
                continue;
            }

            if ($type === 'student') {
                if (!preg_match('/^cg\d+\.htm$/i', $href)) {
                    continue;
                }
            } else {
                if (!preg_match('/^cp\d+\.htm$/i', $href)) {
                    continue;
                }
            }

            $key = $type . ':' . $href;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $items[] = [
                    'name' => $name,
                    'url_path' => $href,
                    'type' => $type
                ];
            }
        }

        return $items;
    }

    public function parseSchedulePage(string $html, string $expectedType): array
    {
        $dom = $this->createDom($html);
        $xpath = new DOMXPath($dom);

        $titleNode = $xpath->query('//div[contains(@class,"lrg2")]/h1')->item(0);
        $rawTitle = $titleNode ? trim($titleNode->textContent) : null;

        $refNode = $xpath->query('//div[contains(@class,"ref")]')->item(0);
        $sourceUpdatedAt = null;
        if ($refNode) {
            $refText = trim($refNode->textContent);
            if (preg_match('/Обновлено:\s*(.+?)(?:\.\s*$|$)/u', $refText, $m)) {
                $sourceUpdatedAt = trim($m[1]);
            } else {
                $sourceUpdatedAt = $refText;
            }
        }

        $table = $xpath->query('//table[contains(@class,"inf")]')->item(0);
        if (!$table) {
            return [
                'success' => false,
                'error' => 'Schedule table not found on page',
                'raw_title' => $rawTitle,
                'source_updated_at' => $sourceUpdatedAt,
                'days' => []
            ];
        }

        $subgroupHeaders = [];
        $headerTr = $xpath->query('.//tr', $table)->item(0);
        if ($headerTr) {
            $headerTds = $headerTr->getElementsByTagName('td');
            for ($i = 2; $i < $headerTds->length; $i++) {
                $t = trim($headerTds->item($i)->textContent);
                if ($t !== '' && $t !== "\xc2\xa0" && $t !== '&nbsp;') {
                    $subgroupHeaders[$i] = $t;
                }
            }
        }

        $rows = $xpath->query('.//tr', $table);
        $days = [];
        $currentDateKey = null;
        $currentRawDate = null;
        $currentDayOfWeek = null;
        $dayRowsRemaining = 0;

        foreach ($rows as $row) {
            $cells = $row->getElementsByTagName('td');
            if ($cells->length === 0) {
                continue;
            }

            $firstCell = $cells->item(0);
            $rowspan = (int)$firstCell->getAttribute('rowspan');

            if ($rowspan > 1) {
                $dateText = trim($firstCell->textContent);
                $dayRowsRemaining = $rowspan;

                $parsedDate = $this->extractDateAndDay($dateText);
                if ($parsedDate) {
                    $currentDateKey = $parsedDate['iso_date'];
                    $currentRawDate = $parsedDate['raw_date'];
                    $currentDayOfWeek = $parsedDate['day_of_week'];

                    if (!isset($days[$currentDateKey])) {
                        $days[$currentDateKey] = [
                            'iso_date' => $currentDateKey,
                            'raw_date' => $currentRawDate,
                            'day_of_week' => $currentDayOfWeek,
                            'lessons' => [],
                            'is_empty_day' => true
                        ];
                    }
                }
                $startCellIdx = 1;
            } else {
                $startCellIdx = 0;
            }

            if ($currentDateKey === null || !isset($days[$currentDateKey])) {
                continue;
            }

            $pairCell = $cells->item($startCellIdx);
            $pairNum = $pairCell ? trim($pairCell->textContent) : '';
            if (!is_numeric($pairNum)) {
                if ($dayRowsRemaining > 0) {
                    $dayRowsRemaining--;
                }
                continue;
            }
            $pairNumInt = (int)$pairNum;

            $currentColIdx = 2;
            for ($c = $startCellIdx + 1; $c < $cells->length; $c++) {
                $cell = $cells->item($c);
                $cls = (string)$cell->getAttribute('class');
                $colspan = (int)$cell->getAttribute('colspan') ?: 1;

                if (str_contains($cls, 'ur')) {
                    $days[$currentDateKey]['is_empty_day'] = false;
                    $extractedLessons = $this->parseLessonCell($cell, $xpath, $expectedType, $pairNumInt, $subgroupHeaders, $currentColIdx, $colspan);
                    foreach ($extractedLessons as $el) {
                        $days[$currentDateKey]['lessons'][] = $el;
                    }
                }

                $currentColIdx += $colspan;
            }

            if ($dayRowsRemaining > 0) {
                $dayRowsRemaining--;
                if ($dayRowsRemaining === 0) {
                    $currentDateKey = null;
                }
            }
        }

        foreach ($days as &$d) {
            $d['content_hash'] = $this->calculateLessonsHash($d['lessons']);
        }
        unset($d);

        return [
            'success' => true,
            'error' => null,
            'raw_title' => $rawTitle,
            'source_updated_at' => $sourceUpdatedAt,
            'days' => $days
        ];
    }

    public function getDateSchedule(array $parsedPage, string $targetIsoDate): array
    {
        if (empty($parsedPage['success'])) {
            return [
                'status' => 'error',
                'error' => $parsedPage['error'] ?? 'Parsing error',
                'lessons' => [],
                'raw_title' => $parsedPage['raw_title'] ?? null,
                'source_updated_at' => $parsedPage['source_updated_at'] ?? null,
            ];
        }

        $days = $parsedPage['days'] ?? [];
        if (!isset($days[$targetIsoDate])) {
            return [
                'status' => self::STATUS_NOT_YET_PUBLISHED,
                'target_date' => $targetIsoDate,
                'lessons' => [],
                'raw_title' => $parsedPage['raw_title'],
                'source_updated_at' => $parsedPage['source_updated_at'],
            ];
        }

        $day = $days[$targetIsoDate];
        if ($day['is_empty_day'] || empty($day['lessons'])) {
            return [
                'status' => self::STATUS_PUBLISHED_EMPTY,
                'target_date' => $targetIsoDate,
                'raw_date' => $day['raw_date'],
                'day_of_week' => $day['day_of_week'],
                'lessons' => [],
                'content_hash' => $day['content_hash'],
                'raw_title' => $parsedPage['raw_title'],
                'source_updated_at' => $parsedPage['source_updated_at'],
            ];
        }

        return [
            'status' => self::STATUS_PUBLISHED_WITH_LESSONS,
            'target_date' => $targetIsoDate,
            'raw_date' => $day['raw_date'],
            'day_of_week' => $day['day_of_week'],
            'lessons' => $day['lessons'],
            'content_hash' => $day['content_hash'],
            'raw_title' => $parsedPage['raw_title'],
            'source_updated_at' => $parsedPage['source_updated_at'],
        ];
    }

    public function calculateLessonsHash(array $lessons): string
    {
        $normalized = [];
        foreach ($lessons as $l) {
            $normalized[] = [
                'pair' => (int)($l['pair'] ?? 0),
                'subject' => trim((string)($l['subject'] ?? '')),
                'type' => trim((string)($l['type'] ?? '')),
                'room' => trim((string)($l['room'] ?? '')),
                'teacher' => trim((string)($l['teacher'] ?? '')),
                'group' => trim((string)($l['group'] ?? '')),
                'subgroup' => trim((string)($l['subgroup'] ?? '')),
            ];
        }

        usort($normalized, function ($a, $b) {
            if ($a['pair'] !== $b['pair']) {
                return $a['pair'] <=> $b['pair'];
            }
            if ($a['subgroup'] !== $b['subgroup']) {
                return $a['subgroup'] <=> $b['subgroup'];
            }
            return strcmp($a['subject'], $b['subject']);
        });

        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    private function parseLessonCell(
        DOMElement $cell,
        DOMXPath $xpath,
        string $expectedType,
        int $pairNum,
        array $subgroupHeaders,
        int $colIdx,
        int $colspan
    ): array {
        $subgroup = null;
        if ($expectedType === 'student') {
            if ($colspan === 1 && isset($subgroupHeaders[$colIdx])) {
                $subgroup = $subgroupHeaders[$colIdx];
            }
        }

        $z1Nodes = $xpath->query('.//a[contains(@class,"z1")]', $cell);
        $z2Nodes = $xpath->query('.//a[contains(@class,"z2")]', $cell);
        $z3Nodes = $xpath->query('.//a[contains(@class,"z3")]', $cell);

        $rooms = [];
        foreach ($z2Nodes as $n) {
            $rooms[] = trim($n->textContent);
        }
        $roomText = implode(', ', array_filter($rooms));

        $lessons = [];

        if ($expectedType === 'student') {
            $teachers = [];
            foreach ($z3Nodes as $n) {
                $teachers[] = trim($n->textContent);
            }
            $teacherText = implode(', ', array_filter($teachers));

            if ($z1Nodes->length > 0) {
                foreach ($z1Nodes as $z1) {
                    $rawSubj = trim($z1->textContent);
                    $parsedSubj = $this->splitSubjectAndType($rawSubj);
                    $lessons[] = [
                        'pair' => $pairNum,
                        'subject' => $parsedSubj['subject'],
                        'type' => $parsedSubj['type'],
                        'room' => $roomText,
                        'teacher' => $teacherText,
                        'group' => null,
                        'subgroup' => $subgroup,
                        'raw_text' => trim($cell->textContent)
                    ];
                }
            } else {
                $lessons[] = [
                    'pair' => $pairNum,
                    'subject' => trim($cell->textContent),
                    'type' => '',
                    'room' => $roomText,
                    'teacher' => $teacherText,
                    'group' => null,
                    'subgroup' => $subgroup,
                    'raw_text' => trim($cell->textContent)
                ];
            }
        } else {
            $groups = [];
            foreach ($z1Nodes as $n) {
                $groups[] = trim($n->textContent);
            }
            $groupText = implode(', ', array_filter($groups));

            $subjects = [];
            foreach ($z3Nodes as $n) {
                $subjects[] = trim($n->textContent);
            }

            if (!empty($subjects)) {
                foreach ($subjects as $rawSubj) {
                    $parsedSubj = $this->splitSubjectAndType($rawSubj);
                    $lessons[] = [
                        'pair' => $pairNum,
                        'subject' => $parsedSubj['subject'],
                        'type' => $parsedSubj['type'],
                        'room' => $roomText,
                        'teacher' => null,
                        'group' => $groupText,
                        'subgroup' => $subgroup,
                        'raw_text' => trim($cell->textContent)
                    ];
                }
            } else {
                $lessons[] = [
                    'pair' => $pairNum,
                    'subject' => trim($cell->textContent),
                    'type' => '',
                    'room' => $roomText,
                    'teacher' => null,
                    'group' => $groupText,
                    'subgroup' => $subgroup,
                    'raw_text' => trim($cell->textContent)
                ];
            }
        }

        return $lessons;
    }

    private function splitSubjectAndType(string $text): array
    {
        if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $text, $m)) {
            return [
                'subject' => trim($m[1]),
                'type' => trim($m[2])
            ];
        }
        return [
            'subject' => $text,
            'type' => ''
        ];
    }

    private function extractDateAndDay(string $text): ?array
    {
        $text = str_replace(["\r", "\n", "\xc2\xa0"], ' ', $text);
        if (preg_match('/(\d{2})\.(\d{2})\.(\d{4})(?:\s*([А-Яа-яA-Za-z0-9\-]+))?/u', $text, $m)) {
            $day = $m[1];
            $month = $m[2];
            $year = $m[3];
            $dow = isset($m[4]) ? trim($m[4]) : '';
            return [
                'iso_date' => "$year-$month-$day",
                'raw_date' => "$day.$month.$year",
                'day_of_week' => $dow
            ];
        }
        return null;
    }

    private function createDom(string $html): DOMDocument
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        return $dom;
    }
}
