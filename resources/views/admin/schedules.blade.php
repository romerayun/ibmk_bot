@extends('admin.layout')

@section('title', 'Кеш расписания')
@section('page_title', 'Кеш и парсинг расписаний')

@section('topbar_actions')
<form action="{{ route('admin.schedules.clear') }}" method="POST" onsubmit="return confirm('Очистить весь кеш расписаний?');">
    @csrf
    <button type="submit" class="btn btn-secondary" style="color: #f87171;">
        <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        Очистить весь кеш
    </button>
</form>
@endsection

@section('content')
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <svg style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            Принудительный парсинг и обновление расписания
        </div>
    </div>

    <form action="{{ route('admin.schedules.refresh') }}" method="POST" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
        @csrf
        <div style="flex: 1; min-width: 160px;">
            <label class="form-label">Тип</label>
            <select name="role" class="form-control" required>
                <option value="student">Студент / Группа</option>
                <option value="teacher">Преподаватель</option>
            </select>
        </div>

        <div style="flex: 2; min-width: 220px;">
            <label class="form-label">Группа или преподаватель</label>
            <input type="text" name="target_name" list="catalog_targets" class="form-control" placeholder="Например: АД-24/01 или Иванова" required>
            <datalist id="catalog_targets">
                @foreach($catalogItems as $c)
                    <option value="{{ $c->name }}">{{ $c->type === 'student' ? 'Группа' : 'Преподаватель' }} ({{ $c->raw_title }})</option>
                @endforeach
            </datalist>
        </div>

        <div style="flex: 1; min-width: 160px;">
            <label class="form-label">Дата (ГГГГ-ММ-ДД)</label>
            <input type="date" name="date" class="form-control" value="{{ date('Y-m-d', strtotime('+1 day')) }}" required>
        </div>

        <div>
            <button type="submit" class="btn btn-primary">Спарсить и сохранить</button>
        </div>
    </form>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.schedules') }}" class="filter-bar">
        <div style="flex: 2; min-width: 200px;">
            <input type="text" name="target" class="form-control" placeholder="Поиск по названию или пути..." value="{{ request('target') }}">
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="date" class="form-control" onchange="this.form.submit()">
                <option value="">Все даты</option>
                @foreach($uniqueDates as $d)
                    <option value="{{ $d }}" {{ request('date') === $d ? 'selected' : '' }}>{{ $d }}</option>
                @endforeach
            </select>
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="role" class="form-control" onchange="this.form.submit()">
                <option value="">Все роли</option>
                <option value="student" {{ request('role') === 'student' ? 'selected' : '' }}>Студенты</option>
                <option value="teacher" {{ request('role') === 'teacher' ? 'selected' : '' }}>Преподаватели</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary">Фильтр</button>
        @if(request()->anyFilled(['target', 'date', 'role']))
            <a href="{{ route('admin.schedules') }}" class="btn btn-secondary">Сброс</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Дата</th>
                    <th>Объект (Группа / Преп.)</th>
                    <th>Роль</th>
                    <th>Уроков</th>
                    <th>Обновлено на сайте</th>
                    <th>Хеш контента</th>
                    <th>Кешировано</th>
                    <th style="text-align: right;">Действия</th>
                </tr>
            </thead>
            <tbody>
                @forelse($schedules as $item)
                    <tr>
                        <td style="font-weight: 700; color: #fff;">
                            {{ $item->schedule_date }}
                        </td>
                        <td>
                            <div style="font-weight: 600; color: #60a5fa;">{{ $item->raw_title ?: $item->url_path }}</div>
                            <div style="font-size: 0.75rem; color: var(--text-muted);">{{ $item->url_path }}</div>
                        </td>
                        <td>
                            @if($item->target_type === 'student')
                                <span class="badge badge-info">Студент</span>
                            @else
                                <span class="badge badge-warning">Преподаватель</span>
                            @endif
                        </td>
                        <td>
                            @php
                                $lessons = json_decode($item->lessons_json, true) ?: [];
                            @endphp
                            <span class="badge {{ count($lessons) > 0 ? 'badge-success' : 'badge-warning' }}">
                                {{ count($lessons) }} пар
                            </span>
                        </td>
                        <td>
                            @if($item->source_updated_at)
                                <span style="font-size: 0.8rem; color: #34d399; font-weight: 500;">
                                    {{ $item->source_updated_at }}
                                </span>
                            @else
                                <span style="font-size: 0.8rem; color: var(--text-muted);">—</span>
                            @endif
                        </td>
                        <td>
                            <code style="font-size: 0.75rem; background: rgba(0,0,0,0.3); padding: 2px 6px; border-radius: 4px; color: #a78bfa;">
                                {{ substr($item->content_hash, 0, 10) }}...
                            </code>
                        </td>
                        <td style="font-size: 0.8rem; color: var(--text-muted);">
                            {{ $item->fetched_at ? $item->fetched_at->format('d.m.Y H:i:s') : '—' }}
                        </td>
                        <td style="text-align: right;">
                            <form action="{{ route('admin.schedules.clear') }}" method="POST" style="display: inline-block;">
                                @csrf
                                <input type="hidden" name="id" value="{{ $item->id }}">
                                <button type="submit" class="btn btn-secondary btn-sm" style="color: #f87171;" title="Удалить из кеша">
                                    <svg style="width: 14px; height: 14px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 32px;">
                            Кеш расписаний пуст
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($schedules->hasPages())
        <div class="pagination-bar">
            {{ $schedules->links() }}
        </div>
    @endif
</div>
@endsection
