@extends('admin.layout')

@section('title', 'Рассылки')
@section('page_title', 'История автоматических рассылок (Cron)')

@section('topbar_actions')
<form action="{{ route('admin.cron.trigger') }}" method="POST">
    @csrf
    <button type="submit" class="btn btn-primary">
        <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
        Запустить рассылку сейчас
    </button>
</form>
@endsection

@section('content')
<div class="stats-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom: 24px;">
    <div class="stat-card">
        <div class="stat-info">
            <p>Всего доставок</p>
            <h2>{{ number_format($stats['total']) }}</h2>
        </div>
        <div class="stat-icon">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Успешно доставлено</p>
            <h2>{{ number_format($stats['sent']) }}</h2>
        </div>
        <div class="stat-icon green">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Ошибок доставки</p>
            <h2>{{ number_format($stats['failed']) }}</h2>
        </div>
        <div class="stat-icon red">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Отправок сегодня</p>
            <h2>{{ number_format($stats['today']) }}</h2>
        </div>
        <div class="stat-icon purple">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        </div>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.mailings') }}" class="filter-bar">
        <div style="flex: 2; min-width: 200px;">
            <input type="text" name="search" class="form-control" placeholder="Поиск по URL цели, Chat ID, имени..." value="{{ request('search') }}">
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="date" class="form-control" onchange="this.form.submit()">
                <option value="">Все даты расписания</option>
                @foreach($uniqueDates as $d)
                    <option value="{{ $d }}" {{ request('date') === $d ? 'selected' : '' }}>{{ $d }}</option>
                @endforeach
            </select>
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">Все статусы</option>
                <option value="sent" {{ request('status') === 'sent' ? 'selected' : '' }}>Отправлено (sent)</option>
                <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Ошибка (failed)</option>
                <option value="skipped" {{ request('status') === 'skipped' ? 'selected' : '' }}>Пропущено (skipped)</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>В ожидании (pending)</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary">Фильтр</button>
        @if(request()->anyFilled(['search', 'date', 'status']))
            <a href="{{ route('admin.mailings') }}" class="btn btn-secondary">Сброс</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Дата расписания</th>
                    <th>Целевой URL / Группа</th>
                    <th>Получатель</th>
                    <th>User ID / Chat ID</th>
                    <th>Статус</th>
                    <th>Хеш версии</th>
                    <th>Время отправки</th>
                </tr>
            </thead>
            <tbody>
                @forelse($deliveries as $item)
                    <tr>
                        <td style="font-weight: 700; color: #fff;">
                            {{ $item->schedule_date }}
                        </td>
                        <td>
                            <div style="font-weight: 600; color: #60a5fa;">{{ $item->user && $item->user->profile ? $item->user->profile->selected_name : $item->target_url }}</div>
                            <div style="font-size: 0.75rem; color: var(--text-muted);">{{ $item->target_url }}</div>
                        </td>
                        <td>
                            @if($item->user)
                                <div style="font-weight: 600; color: #fff;">{{ $item->user->first_name }} {{ $item->user->last_name }}</div>
                                @if($item->user->username)
                                    <div style="font-size: 0.75rem; color: #60a5fa;">{{ '@' . $item->user->username }}</div>
                                @endif
                            @else
                                <span style="color: var(--text-muted); font-size: 0.8rem;">Пользователь удален</span>
                            @endif
                        </td>
                        <td>
                            <div style="font-family: monospace; font-size: 0.8rem; color: #cbd5e1;">UID: {{ $item->user_id }}</div>
                            @if($item->user)
                                <div style="font-family: monospace; font-size: 0.75rem; color: var(--text-muted);">CID: {{ $item->user->chat_id }}</div>
                            @endif
                        </td>
                        <td>
                            @if($item->status === 'sent')
                                <span class="badge badge-success">Доставлено</span>
                            @elseif($item->status === 'failed')
                                <span class="badge badge-danger" title="{{ $item->last_error }}">Ошибка</span>
                            @else
                                <span class="badge badge-warning">{{ $item->status }}</span>
                            @endif

                            @if($item->last_error)
                                <div style="font-size: 0.75rem; color: #f87171; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $item->last_error }}">
                                    {{ $item->last_error }}
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($item->content_hash)
                                <code style="font-size: 0.75rem; background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px; color: #a78bfa;">
                                    {{ substr($item->content_hash, 0, 10) }}...
                                </code>
                            @else
                                <span style="color: var(--text-muted); font-size: 0.8rem;">—</span>
                            @endif
                        </td>
                        <td style="font-size: 0.8rem; color: var(--text-muted);">
                            {{ $item->sent_at ? $item->sent_at->format('d.m.Y H:i:s') : ($item->updated_at ? $item->updated_at->format('d.m.Y H:i:s') : '—') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 32px;">
                            Записи о рассылках не найдены
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($deliveries->hasPages())
        <div class="pagination-bar">
            {{ $deliveries->links() }}
        </div>
    @endif
</div>
@endsection
