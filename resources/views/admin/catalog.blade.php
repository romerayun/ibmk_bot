@extends('admin.layout')

@section('title', 'Справочники')
@section('page_title', 'Справочники групп и преподавателей')

@section('topbar_actions')
<form action="{{ route('admin.catalog.sync-all') }}" method="POST">
    @csrf
    <button type="submit" class="btn btn-primary">
        <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
        Синхронизировать с сайтом
    </button>
</form>
@endsection

@section('content')
<div class="stats-grid" style="grid-template-columns: repeat(3, 1fr); margin-bottom: 24px;">
    <div class="stat-card">
        <div class="stat-info">
            <p>Учебных групп</p>
            <h2>{{ number_format($groupCount) }}</h2>
        </div>
        <div class="stat-icon purple">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Преподавателей</p>
            <h2>{{ number_format($teacherCount) }}</h2>
        </div>
        <div class="stat-icon amber">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <p>Последняя синхронизация</p>
            <h2 style="font-size: 1.15rem; margin-top: 4px;">{{ $lastSynced ? \Carbon\Carbon::parse($lastSynced)->format('d.m.Y H:i') : 'Никогда' }}</h2>
        </div>
        <div class="stat-icon green">
            <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        </div>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.catalog') }}" class="filter-bar">
        <div style="flex: 2; min-width: 200px;">
            <input type="text" name="search" class="form-control" placeholder="Поиск по названию группы или ФИО..." value="{{ request('search') }}">
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="type" class="form-control" onchange="this.form.submit()">
                <option value="">Все типы</option>
                <option value="student" {{ request('type') === 'student' ? 'selected' : '' }}>Группы (студенты)</option>
                <option value="teacher" {{ request('type') === 'teacher' ? 'selected' : '' }}>Преподаватели</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary">Поиск</button>
        @if(request()->anyFilled(['search', 'type']))
            <a href="{{ route('admin.catalog') }}" class="btn btn-secondary">Сброс</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Название / ФИО</th>
                    <th>Тип</th>
                    <th>Относительный путь URL</th>
                    <th>Статус</th>
                    <th>Дата обновления</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td style="font-weight: 600; color: #fff;">
                            <div>{{ $item->name }}</div>
                            @if($item->raw_title && $item->raw_title !== $item->name)
                                <div style="font-size: 0.75rem; color: var(--text-muted);">{{ $item->raw_title }}</div>
                            @endif
                        </td>
                        <td>
                            @if($item->type === 'student')
                                <span class="badge badge-info">Группа</span>
                            @else
                                <span class="badge badge-warning">Преподаватель</span>
                            @endif
                        </td>
                        <td>
                            @if($item->url_path)
                                <a href="{{ config('bot.college_base_url') }}/{{ ltrim($item->url_path, '/') }}" target="_blank" style="color: #60a5fa; text-decoration: none; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 4px;">
                                    <span>{{ \Illuminate\Support\Str::limit($item->url_path, 45) }}</span>
                                    <svg style="width: 14px; height: 14px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                            @else
                                <span style="color: var(--text-muted); font-size: 0.8rem;">—</span>
                            @endif
                        </td>
                        <td>
                            @if($item->is_active)
                                <span class="badge badge-success">Активен</span>
                            @else
                                <span class="badge badge-danger">Неактивен</span>
                            @endif
                        </td>
                        <td style="font-size: 0.8rem; color: var(--text-muted);">
                            {{ $item->updated_at ? $item->updated_at->format('d.m.Y H:i') : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 32px;">
                            Справочные данные не найдены
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($items->hasPages())
        <div class="pagination-bar">
            {{ $items->links() }}
        </div>
    @endif
</div>
@endsection
