@extends('admin.layout')

@section('title', 'Логи вебхука')
@section('page_title', 'Аудит и журнал входящих вебхуков MAX')

@section('topbar_actions')
<form action="{{ route('admin.webhook_logs.clear') }}" method="POST" onsubmit="return confirm('Очистить весь журнал вебхуков?');">
    @csrf
    <button type="submit" class="btn btn-secondary" style="color: #f87171;">
        <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        Очистить журнал
    </button>
</form>
@endsection

@section('content')
<div class="card">
    <form method="GET" action="{{ route('admin.webhook_logs') }}" class="filter-bar">
        <div style="flex: 2; min-width: 200px;">
            <input type="text" name="search" class="form-control" placeholder="Поиск по Event ID или хешу..." value="{{ request('search') }}">
        </div>

        <div style="flex: 1; min-width: 160px;">
            <select name="type" class="form-control" onchange="this.form.submit()">
                <option value="">Все типы событий</option>
                @foreach($eventTypes as $t)
                    <option value="{{ $t }}" {{ request('type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="btn btn-primary">Поиск</button>
        @if(request()->anyFilled(['search', 'type']))
            <a href="{{ route('admin.webhook_logs') }}" class="btn btn-secondary">Сброс</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Event ID</th>
                    <th>Тип обновления</th>
                    <th>Статус обработки</th>
                    <th>Хеш полезной нагрузки (SHA256)</th>
                    <th>Время получения</th>
                </tr>
            </thead>
            <tbody>
                @forelse($events as $item)
                    <tr>
                        <td style="font-family: monospace; color: #60a5fa; font-size: 0.85rem;">
                            {{ $item->event_id }}
                        </td>
                        <td>
                            @if(str_contains($item->update_type, 'message'))
                                <span class="badge badge-info">{{ $item->update_type }}</span>
                            @elseif(str_contains($item->update_type, 'callback'))
                                <span class="badge badge-purple">{{ $item->update_type }}</span>
                            @elseif(str_contains($item->update_type, 'started'))
                                <span class="badge badge-success">{{ $item->update_type }}</span>
                            @else
                                <span class="badge badge-warning">{{ $item->update_type }}</span>
                            @endif
                        </td>
                        <td>
                            @if($item->status === 'processed')
                                <span class="badge badge-success">Обработано</span>
                            @elseif($item->status === 'received')
                                <span class="badge badge-info">Получено</span>
                            @else
                                <span class="badge badge-danger">{{ $item->status }}</span>
                            @endif
                        </td>
                        <td>
                            <code style="font-size: 0.75rem; background: rgba(0,0,0,0.3); padding: 4px 8px; border-radius: 4px; color: #a78bfa; font-family: monospace;">
                                {{ $item->payload_hash }}
                            </code>
                        </td>
                        <td style="font-size: 0.8rem; color: var(--text-muted); white-space: nowrap;">
                            {{ $item->created_at ? $item->created_at->format('d.m.Y H:i:s') : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 32px;">
                            Журнал вебхуков пуст
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($events->hasPages())
        <div class="pagination-bar">
            {{ $events->links() }}
        </div>
    @endif
</div>
@endsection
