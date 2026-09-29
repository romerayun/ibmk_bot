<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\CatalogItem;
use App\Models\ScheduleCache;
use App\Models\WebhookEvent;

class AdminTest extends TestCase
{
    public function test_unauthenticated_user_redirected_to_root_login(): void
    {
        $response = $this->get('/admin');
        $response->assertRedirect('/');
    }

    public function test_root_renders_login_page_for_guest(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('IBMK MAX Schedule Bot');
        $response->assertSee('Вход в систему');
    }

    public function test_root_redirects_to_dashboard_for_authenticated_admin(): void
    {
        $response = $this->withSession(['admin_authenticated' => true, 'admin_user' => 'admin'])
            ->get('/');

        $response->assertRedirect('/admin');
    }

    public function test_login_with_invalid_credentials_fails(): void
    {
        $response = $this->post('/', [
            'username' => 'wrong',
            'password' => 'wrong',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHasErrors(['login']);
    }

    public function test_login_with_valid_credentials_succeeds(): void
    {
        $response = $this->post('/', [
            'username' => 'admin',
            'password' => 'admin123',
        ]);

        $response->assertRedirect('/admin');
        $response->assertSessionHas('admin_authenticated', true);
    }

    public function test_authenticated_admin_can_access_dashboard(): void
    {
        $response = $this->withSession(['admin_authenticated' => true, 'admin_user' => 'admin'])
            ->get('/admin');

        $response->assertStatus(200);
        $response->assertSee('Обзор системы');
        $response->assertSee('Всего пользователей');
    }

    public function test_authenticated_admin_can_access_users_page(): void
    {
        User::firstOrCreate(
            ['user_id' => 999991],
            ['chat_id' => 999991, 'first_name' => 'TestAdminUser', 'last_name' => '', 'username' => 'admintest', 'is_blocked' => false]
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->get('/admin/users');

        $response->assertStatus(200);
        $response->assertSee('Управление пользователями');
        $response->assertSee('TestAdminUser');
    }

    public function test_authenticated_admin_can_toggle_user_block(): void
    {
        $user = User::firstOrCreate(
            ['user_id' => 999992],
            ['chat_id' => 999992, 'first_name' => 'BlockMe', 'last_name' => '', 'username' => 'blockme', 'is_blocked' => false]
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->post('/admin/users/' . $user->user_id . '/toggle-block');

        $response->assertRedirect();
        $this->assertTrue((bool)$user->fresh()->is_blocked);

        $this->withSession(['admin_authenticated' => true])
            ->post('/admin/users/' . $user->user_id . '/toggle-block');

        $this->assertFalse((bool)$user->fresh()->is_blocked);
    }

    public function test_authenticated_admin_can_access_catalog_page(): void
    {
        CatalogItem::firstOrCreate(
            ['type' => 'student', 'url_path' => 'group-test-alpha'],
            ['name' => 'AlphaTestGroup', 'raw_title' => 'AlphaTestGroup', 'is_active' => true]
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->get('/admin/catalog?search=AlphaTestGroup');

        $response->assertStatus(200);
        $response->assertSee('Справочники групп и преподавателей');
        $response->assertSee('AlphaTestGroup');
    }

    public function test_authenticated_admin_can_access_schedules_page(): void
    {
        $response = $this->withSession(['admin_authenticated' => true])
            ->get('/admin/schedules');

        $response->assertStatus(200);
        $response->assertSee('Кеш и парсинг расписаний');
    }

    public function test_authenticated_admin_can_refresh_schedule_cache(): void
    {
        CatalogItem::firstOrCreate(
            ['type' => 'student', 'url_path' => 'cg11.htm'],
            ['name' => 'АД-24/01', 'raw_title' => 'Группа: АД-24/01', 'is_active' => true]
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->post('/admin/schedules/refresh', [
                'target_name' => 'АД-24/01',
                'role' => 'student',
                'date' => '2026-10-10',
            ]);

        $response->assertRedirect();
        $cached = ScheduleCache::where('target_type', 'student')
            ->where('schedule_date', '2026-10-10')
            ->first();

        $this->assertNotNull($cached);
        $this->assertNotNull($cached->source_updated_at);
    }

    public function test_authenticated_admin_can_access_mailings_page(): void
    {
        $response = $this->withSession(['admin_authenticated' => true])
            ->get('/admin/mailings');

        $response->assertStatus(200);
        $response->assertSee('История автоматических рассылок');
    }

    public function test_authenticated_admin_can_access_webhook_logs(): void
    {
        WebhookEvent::firstOrCreate(
            ['event_id' => 'evt_test_12345'],
            [
                'update_type' => 'message_new',
                'payload_hash' => hash('sha256', '{"test":true}'),
                'status' => 'received',
                'created_at' => now(),
            ]
        );

        $response = $this->withSession(['admin_authenticated' => true])
            ->get('/admin/webhook-logs');

        $response->assertStatus(200);
        $response->assertSee('Аудит и журнал входящих вебхуков MAX');
        $response->assertSee('message_new');
    }

    public function test_admin_logout(): void
    {
        $response = $this->withSession(['admin_authenticated' => true, 'admin_user' => 'admin'])
            ->post('/admin/logout');

        $response->assertRedirect('/');
        $response->assertSessionMissing('admin_authenticated');
    }

    public function test_pagination_renders_custom_view(): void
    {
        $response = $this->withSession(['admin_authenticated' => true])
            ->get('/admin/catalog');

        $response->assertStatus(200);
        $response->assertSee('pagination-wrapper');
        $response->assertSee('pagination-links');
        $response->assertSee('Показано с');
    }
}
