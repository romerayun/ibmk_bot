@extends('admin.layout')

@section('title', 'Дашборд')
@section('page_title', 'Обзор системы')

@section('content')
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <p>Всего пользователей</p>
            <h2>{{ number_format($stats['total_users']) }}</h2>
        </div>
        <div class="stat-icon">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Активные подписки</p>
            <h2>{{ number_format($stats['active_subscribers']) }}</h2>
        </div>
        <div class="stat-icon green">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Заблокировано</p>
            <h2>{{ number_format($stats['blocked_users']) }}</h2>
        </div>
        <div class="stat-icon red">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Групп в каталоге</p>
            <h2>{{ number_format($stats['catalog_groups']) }}</h2>
        </div>
        <div class="stat-icon purple">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Преподавателей</p>
            <h2>{{ number_format($stats['catalog_teachers']) }}</h2>
        </div>
        <div class="stat-icon amber">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Кеш расписаний</p>
            <h2>{{ number_format($stats['cached_schedules']) }}</h2>
        </div>
        <div class="stat-icon">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Отправок сегодня</p>
            <h2>{{ number_format($stats['deliveries_today']) }}</h2>
        </div>
        <div class="stat-icon green">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Событий вебхука</p>
            <h2>{{ number_format($stats['events_total']) }}</h2>
        </div>
        <div class="stat-icon purple">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div class="card-title">
            <svg style="width: 20px; height: 20px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            Статус интеграции с MAX Messenger
        </div>
        <div>
            @if(config('bot.dry_run'))
                <span class="badge badge-warning">DRY-RUN активен (эмуляция)</span>
            @elseif(config('bot.token'))
                <span class="badge badge-success">API Подключен</span>
            @else
                <span class="badge badge-danger">Токен не указан</span>
            @endif
        </div>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; font-size: 0.875rem;">
        <div style="background: rgba(11, 15, 25, 0.4); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color);">
            <div style="color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; margin-bottom: 4px;">Бот MAX</div>
            <div style="font-weight: 600; color: #fff; font-size: 1rem;">
                {{ $botInfo['name'] ?? ($botInfo['username'] ?? (config('bot.token') ? 'Авторизован' : 'Режим эмуляции без токена')) }}
            </div>
            <div style="color: #60a5fa; font-size: 0.8rem; margin-top: 4px;">
                Базовый URL: {{ config('bot.api_url') }}
            </div>
        </div>

        <div style="background: rgba(11, 15, 25, 0.4); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color);">
            <div style="color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; margin-bottom: 4px;">URL Вебхука бота</div>
            <div style="font-weight: 600; color: #fff; font-size: 0.9rem; word-break: break-all;">
                {{ config('bot.webhook_url') ?: url('/webhook') }}
            </div>
            <div style="color: var(--text-muted); font-size: 0.8rem; margin-top: 4px;">
                Секретный токен: {{ config('bot.webhook_secret') ? 'Установлен (защищен)' : 'Не задан' }}
            </div>
        </div>

        <div style="background: rgba(11, 15, 25, 0.4); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color);">
            <div style="color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase; margin-bottom: 4px;">Сайт колледжа IBMK</div>
            <div style="font-weight: 600; color: #fff; font-size: 0.9rem;">
                <a href="{{ config('bot.college_base_url') }}" target="_blank" style="color: #60a5fa; text-decoration: none;">
                    {{ config('bot.college_base_url') }} ↗
                </a>
            </div>
            <div style="color: var(--text-muted); font-size: 0.8rem; margin-top: 4px;">
                Текущая дата сервера: {{ $todayIso }}
            </div>
        </div>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px; margin-bottom: 28px;">
    <div class="card" style="margin-bottom: 0;">
        <div class="card-header">
            <div class="card-title">
                <svg style="width: 20px; height: 20px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                Быстрые действия
            </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 16px;">
            <form action="{{ route('admin.cron.trigger') }}" method="POST" style="background: rgba(11, 15, 25, 0.4); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color);">
                @csrf
                <div style="font-weight: 600; color: #fff; margin-bottom: 6px;">Рассылка расписания (Cron)</div>
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 12px;">Запускает процесс проверки и отправки расписания всем активным подписчикам с защитой от дублей.</p>
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; cursor: pointer;">
                        <input type="checkbox" name="dry_run" value="1">
                        <span>Режим Dry-Run (без отправки)</span>
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Запустить сейчас</button>
                </div>
            </form>

            <div style="display: flex; gap: 12px;">
                <form action="{{ route('admin.catalog.sync') }}" method="POST" style="flex: 1;">
                    @csrf
                    <button type="submit" class="btn btn-secondary" style="width: 100%;">
                        <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Обновить справочники
                    </button>
                </form>

                <form action="{{ route('admin.cache.clear') }}" method="POST" onsubmit="return confirm('Вы уверены, что хотите очистить кеш расписаний?');">
                    @csrf
                    <button type="submit" class="btn btn-secondary" style="color: #f87171;">
                        <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Очистить кеш
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom: 0;">
        <div class="card-header">
            <div class="card-title">
                <svg style="width: 20px; height: 20px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                Тестовое сообщение
            </div>
        </div>

        <form action="{{ route('admin.message.test') }}" method="POST">
            @csrf
            <div style="margin-bottom: 12px;">
                <label class="form-label" for="chat_id">Chat ID пользователя</label>
                <input type="text" name="chat_id" id="chat_id" class="form-control" placeholder="Например: 12345678" required>
            </div>
            <div style="margin-bottom: 16px;">
                <label class="form-label" for="text">Текст сообщения</label>
                <textarea name="text" id="text" class="form-control" rows="3" placeholder="Привет из панели администратора!" required></textarea>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%;">Отправить тестовое сообщение</button>
        </form>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 24px;">
    <div class="card" style="margin-bottom: 0;">
        <div class="card-header">
            <div class="card-title">
                <svg style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                Недавние пользователи
            </div>
            <a href="{{ route('admin.users') }}" class="btn btn-secondary btn-sm">Все пользователи →</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Пользователь</th>
                        <th>Роль / Выбор</th>
                        <th>Подписка</th>
                        <th>Дата</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentUsers as $u)
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: #fff;">{{ $u->first_name }} {{ $u->last_name }}</div>
                                <div style="font-size: 0.75rem; color: var(--text-muted);">ID: {{ $u->user_id }}</div>
                            </td>
                            <td>
                                @if($u->profile && $u->profile->selected_name)
                                    <span class="badge {{ $u->profile->role === 'student' ? 'badge-info' : 'badge-warning' }}">
                                        {{ $u->profile->selected_name }}
                                    </span>
                                @else
                                    <span style="color: #64748b; font-size: 0.8rem;">Не выбрано</span>
                                @endif
                            </td>
                            <td>
                                @if($u->profile && $u->profile->subscription_enabled)
                                    <span class="badge badge-success">Вкл</span>
                                @else
                                    <span class="badge badge-danger">Выкл</span>
                                @endif
                            </td>
                            <td style="font-size: 0.8rem; color: var(--text-muted);">
                                {{ $u->created_at ? $u->created_at->format('d.m.Y H:i') : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 24px;">Пользователей пока нет</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-bottom: 0;">
        <div class="card-header">
            <div class="card-title">
                <svg style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                Последние отправки расписаний
            </div>
            <a href="{{ route('admin.mailings') }}" class="btn btn-secondary btn-sm">История рассылок →</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Группа / Преп.</th>
                        <th>Статус</th>
                        <th>Время</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentDeliveries as $d)
                        <tr>
                            <td style="font-weight: 600; color: #fff;">{{ $d->schedule_date }}</td>
                            <td>
                                <span class="badge badge-info">{{ $d->user && $d->user->profile ? $d->user->profile->selected_name : $d->target_url }}</span>
                            </td>
                            <td>
                                @if($d->status === 'sent')
                                    <span class="badge badge-success">Отправлено</span>
                                @elseif($d->status === 'failed')
                                    <span class="badge badge-danger">Ошибка</span>
                                @else
                                    <span class="badge badge-warning">{{ $d->status }}</span>
                                @endif
                            </td>
                            <td style="font-size: 0.8rem; color: var(--text-muted);">
                                {{ $d->updated_at ? $d->updated_at->format('H:i:s d.m') : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 24px;">Отправок пока не было</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
