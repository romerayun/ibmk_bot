<?php

namespace Tests\Feature;

use Tests\TestCase;
use DateTime;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use App\Services\ScheduleParser;
use App\Services\MessageFormatter;
use App\Services\DialogManager;
use App\Services\WebhookHandler;
use App\Services\SchedulerService;
use App\Services\MaxClient;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\CatalogItem;
use App\Models\MailingDelivery;

class BotTest extends TestCase
{
    private ScheduleParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new ScheduleParser();
    }

    public function test_parses_group_schedule(): void
    {
        $html = file_get_contents(base_path('tests/fixtures/group_ad24_01.html'));
        $res = $this->parser->parseSchedulePage($html, 'student');

        $this->assertTrue($res['success']);
        $this->assertEquals('Группа: АД-24/01', $res['raw_title']);
        $this->assertEquals('28.09.2026 в 21:15', $res['source_updated_at']);
        $this->assertCount(14, $res['days']);
    }

    public function test_parses_subgroups_and_parallel_classes(): void
    {
        $html = file_get_contents(base_path('tests/fixtures/group_ad24_01.html'));
        $res = $this->parser->parseSchedulePage($html, 'student');
        $day = $this->parser->getDateSchedule($res, '2026-10-10');

        $this->assertEquals(ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS, $day['status']);
        $this->assertCount(6, $day['lessons']);

        $subgroups = array_unique(array_filter(array_column($day['lessons'], 'subgroup')));
        sort($subgroups);
        $this->assertEquals(['1', '2'], $subgroups);

        $pair1 = array_filter($day['lessons'], fn($l) => (int)$l['pair'] === 1);
        $this->assertCount(1, $pair1);
        $p1 = array_values($pair1)[0];
        $this->assertEquals('2', $p1['subgroup']);
        $this->assertEquals('Викторова Е. Ю.', $p1['teacher']);
        $this->assertEquals('ГИМДКБ', $p1['room']);

        $pair4 = array_filter($day['lessons'], fn($l) => (int)$l['pair'] === 4);
        $this->assertCount(1, $pair4);
        $p4 = array_values($pair4)[0];
        $this->assertEquals('1', $p4['subgroup']);
        $this->assertEquals('Паскевская В. А.', $p4['teacher']);
        $this->assertEquals('ИГП 6', $p4['room']);
    }

    public function test_parses_published_empty_day(): void
    {
        $html = file_get_contents(base_path('tests/fixtures/group_ad24_01.html'));
        $res = $this->parser->parseSchedulePage($html, 'student');
        $day = $this->parser->getDateSchedule($res, '2026-10-11');

        $this->assertEquals(ScheduleParser::STATUS_PUBLISHED_EMPTY, $day['status']);
        $this->assertEmpty($day['lessons']);
    }

    public function test_identifies_unreleased_future_date(): void
    {
        $html = file_get_contents(base_path('tests/fixtures/group_ad24_01.html'));
        $res = $this->parser->parseSchedulePage($html, 'student');
        $day = $this->parser->getDateSchedule($res, '2026-12-31');

        $this->assertEquals(ScheduleParser::STATUS_NOT_YET_PUBLISHED, $day['status']);
        $this->assertEmpty($day['lessons']);
    }

    public function test_parses_teacher_schedule_with_combined_groups(): void
    {
        $html = file_get_contents(base_path('tests/fixtures/teacher_abashov.html'));
        $res = $this->parser->parseSchedulePage($html, 'teacher');

        $this->assertTrue($res['success']);
        $this->assertEquals('Преподаватель: Абашов А. Т.', $res['raw_title']);

        $day = $this->parser->getDateSchedule($res, '2026-10-07');
        $this->assertEquals(ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS, $day['status']);

        $combinedPairs = array_filter($day['lessons'], fn($l) => str_contains($l['group'], 'Ф-25/01') && str_contains($l['group'], 'Ф-25/02'));
        $this->assertNotEmpty($combinedPairs);
    }

    public function test_handles_malformed_html(): void
    {
        $html = file_get_contents(base_path('tests/fixtures/malformed.html'));
        $res = $this->parser->parseSchedulePage($html, 'student');

        $this->assertFalse($res['success']);
        $this->assertNotEmpty($res['error']);
    }

    public function test_calculates_stable_content_hash(): void
    {
        $l1 = [
            ['pair' => 1, 'subject' => 'Математика', 'type' => 'Лек', 'room' => '101', 'teacher' => 'Иванов И.И.', 'group' => null, 'subgroup' => null],
            ['pair' => 2, 'subject' => 'Физика', 'type' => 'Пр', 'room' => '102', 'teacher' => 'Петров П.П.', 'group' => null, 'subgroup' => '1'],
        ];
        $l2 = [
            ['pair' => 2, 'subject' => 'Физика', 'type' => 'Пр', 'room' => '102', 'teacher' => 'Петров П.П.', 'group' => null, 'subgroup' => '1'],
            ['pair' => 1, 'subject' => 'Математика', 'type' => 'Лек', 'room' => '101', 'teacher' => 'Иванов И.И.', 'group' => null, 'subgroup' => null],
        ];

        $this->assertEquals($this->parser->calculateLessonsHash($l1), $this->parser->calculateLessonsHash($l2));
    }

    public function test_calculates_irkutsk_date_independent_of_server_timezone(): void
    {
        $origTz = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        $dm = new DialogManager();
        $today = $dm->getTodayIsoDate();
        $tomorrow = $dm->getTomorrowIsoDate();

        $expectedToday = (new DateTime('now', new DateTimeZone('Asia/Irkutsk')))->format('Y-m-d');
        $expectedTomorrow = (new DateTime('now', new DateTimeZone('Asia/Irkutsk')))->modify('+1 day')->format('Y-m-d');

        date_default_timezone_set($origTz);

        $this->assertEquals($expectedToday, $today);
        $this->assertEquals($expectedTomorrow, $tomorrow);
    }

    public function test_persists_user_profile_and_selection(): void
    {
        $dm = new DialogManager();
        $testUserId = 888777666;
        $testChatId = 111222333;

        $dm->upsertUser($testUserId, $testChatId, 'Петр', 'Петров', 'petrov');
        $profile = $dm->getUserProfile($testUserId);
        $this->assertNotNull($profile);
        $this->assertEquals($testChatId, $profile['chat_id']);

        $item = CatalogItem::firstOrCreate(
            ['type' => 'student', 'url_path' => 'cg28.htm'],
            ['name' => 'ЛД-24/01', 'is_active' => true]
        );

        $updated = $dm->selectEntity($testUserId, $item->id);
        $this->assertEquals('student', $updated['role']);
        $this->assertEquals('ЛД-24/01', $updated['selected_name']);
        $this->assertEquals('cg28.htm', $updated['selected_url']);

        $dm->upsertUser($testUserId, $testChatId, 'Петр', 'Петров', 'petrov');
        $reloaded = $dm->getUserProfile($testUserId);
        $this->assertEquals('ЛД-24/01', $reloaded['selected_name']);
    }

    public function test_toggles_subscription(): void
    {
        $dm = new DialogManager();
        $testUserId = 888777666;

        $res1 = $dm->toggleSubscription($testUserId, true);
        $this->assertTrue($res1);
        $this->assertTrue((bool)$dm->getUserProfile($testUserId)['subscription_enabled']);

        $res2 = $dm->toggleSubscription($testUserId, false);
        $this->assertFalse($res2);
        $this->assertFalse((bool)$dm->getUserProfile($testUserId)['subscription_enabled']);
    }

    public function test_validates_webhook_secret_header(): void
    {
        config(['bot.webhook_secret' => 'laravel_secret_999']);

        $wh = new WebhookHandler(new MaxClient(null, null, true), new DialogManager(), new MessageFormatter());

        $badRes = $wh->handleRequest('{"update_type":"bot_started"}', ['X-Max-Bot-Api-Secret' => 'wrong_secret']);
        $this->assertEquals(401, $badRes['status_code']);

        $goodRes = $wh->handleRequest('{"update_type":"bot_started","chat_id":999,"user":{"user_id":999}}', ['X-Max-Bot-Api-Secret' => 'laravel_secret_999']);
        $this->assertEquals(200, $goodRes['status_code']);
    }

    public function test_deduplicates_repeated_webhook_delivery(): void
    {
        config(['bot.webhook_secret' => '']);

        $wh = new WebhookHandler(new MaxClient(null, null, true), new DialogManager(), new MessageFormatter());

        $msgPayload = [
            'update_type' => 'message_created',
            'message' => [
                'body' => ['mid' => 'laravel_mid_' . time() . '_' . rand(100, 999), 'text' => '/help'],
                'sender' => ['user_id' => 888777666],
                'recipient' => ['chat_id' => 111222333],
                'timestamp' => time()
            ]
        ];
        $json = json_encode($msgPayload);

        $res1 = $wh->handleRequest($json, []);
        $this->assertEquals(200, $res1['status_code']);
        $this->assertTrue($res1['body']['ok']);

        $res2 = $wh->handleRequest($json, []);
        $this->assertEquals(200, $res2['status_code']);
        $this->assertTrue(!empty($res2['body']['deduplicated']));
    }

    public function test_blocks_concurrent_cron_execution_via_named_lock(): void
    {
        $dbHost = config('database.connections.mysql.host', '127.0.0.1');
        $dbPort = config('database.connections.mysql.port', 3306);
        $dbName = config('database.connections.mysql.database', 'bot_ibmk');
        $dbUser = config('database.connections.mysql.username', 'root');
        $dbPass = config('database.connections.mysql.password', '');

        $externalPdo = new \PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass);
        $stmt = $externalPdo->query("SELECT GET_LOCK('ibmk_schedule_cron_lock', 0) AS lk");
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $this->assertEquals(1, (int)$row['lk']);

        $scheduler = new SchedulerService(new MaxClient(null, null, true));
        $cronRes = $scheduler->runCron(true);

        $this->assertFalse($cronRes['success']);
        $this->assertTrue(!empty($cronRes['locked']));

        $externalPdo->query("SELECT RELEASE_LOCK('ibmk_schedule_cron_lock')");

        $cronRes2 = $scheduler->runCron(true);
        $this->assertTrue($cronRes2['success']);
    }

    public function test_tracks_schedule_changes_after_dispatch(): void
    {
        $testUserId = 888777666;
        $tomorrowIso = (new DateTime('now', new DateTimeZone('Asia/Irkutsk')))->modify('+1 day')->format('Y-m-d');

        MailingDelivery::where('user_id', $testUserId)->where('schedule_date', $tomorrowIso)->delete();

        $delivery = MailingDelivery::create([
            'user_id' => $testUserId,
            'schedule_date' => $tomorrowIso,
            'target_url' => 'cg28.htm',
            'content_hash' => 'initial_hash_val',
            'status' => 'sent',
            'retry_count' => 0,
            'sent_at' => now(),
        ]);

        $this->assertEquals('initial_hash_val', $delivery->content_hash);

        $delivery->update(['content_hash' => 'updated_hash_val']);
        $reloaded = MailingDelivery::find($delivery->id);
        $this->assertEquals('updated_hash_val', $reloaded->content_hash);
    }

    public function test_health_endpoint(): void
    {
        $response = $this->get('/health');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'service',
            'status',
            'database_connected',
            'irkutsk_time',
            'timezone',
            'mailing_time',
        ]);
    }

    public function test_webhook_http_endpoint(): void
    {
        config(['bot.webhook_secret' => 'test_secret_abc']);

        $response = $this->postJson('/api/webhook', [
            'update_type' => 'bot_started',
            'chat_id' => 777666,
            'user' => ['user_id' => 777666, 'first_name' => 'Алексей']
        ], [
            'X-Max-Bot-Api-Secret' => 'test_secret_abc'
        ]);

        $response->assertStatus(200);
        $response->assertJson(['ok' => true]);
    }
}
