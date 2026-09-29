@extends('admin.layout')

@section('title', 'Пользователи')
@section('page_title', 'Управление пользователями')

@section('content')
<div class="card">
    <form method="GET" action="{{ route('admin.users') }}" class="filter-bar">
        <div style="flex: 2; min-width: 200px;">
            <input type="text" name="search" class="form-control" placeholder="Поиск по имени, username, ID, группе..." value="{{ request('search') }}">
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="role" class="form-control" onchange="this.form.submit()">
                <option value="">Все роли</option>
                <option value="student" {{ request('role') === 'student' ? 'selected' : '' }}>Студенты</option>
                <option value="teacher" {{ request('role') === 'teacher' ? 'selected' : '' }}>Преподаватели</option>
            </select>
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="subscription" class="form-control" onchange="this.form.submit()">
                <option value="">Все подписки</option>
                <option value="1" {{ request('subscription') === '1' ? 'selected' : '' }}>Подписаны</option>
                <option value="0" {{ request('subscription') === '0' ? 'selected' : '' }}>Не подписаны</option>
            </select>
        </div>

        <div style="flex: 1; min-width: 140px;">
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">Все статусы</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Активные</option>
                <option value="blocked" {{ request('status') === 'blocked' ? 'selected' : '' }}>Заблокированные</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary">Найти</button>
        @if(request()->anyFilled(['search', 'role', 'subscription', 'status']))
            <a href="{{ route('admin.users') }}" class="btn btn-secondary">Сброс</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Пользователь</th>
                    <th>ID / Chat ID</th>
                    <th>Выбранный профиль</th>
                    <th>Подписка на 18:00</th>
                    <th>Статус</th>
                    <th>Создан / Обновлен</th>
                    <th style="text-align: right;">Действия</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="width: 34px; height: 34px; border-radius: 50%; background: #1e293b; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; font-weight: 700; color: #60a5fa; font-size: 0.85rem;">
                                    {{ strtoupper(substr($user->first_name ?: ($user->username ?: 'U'), 0, 1)) }}
                                </div>
                                <div>
                                    <div style="font-weight: 600; color: #fff;">
                                        {{ $user->first_name }} {{ $user->last_name }}
                                    </div>
                                    @if($user->username)
                                        <div style="font-size: 0.75rem; color: #60a5fa;">{{ '@' . $user->username }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td>
                            <div style="font-family: monospace; font-size: 0.8rem; color: #cbd5e1;">UID: {{ $user->user_id }}</div>
                            <div style="font-family: monospace; font-size: 0.75rem; color: var(--text-muted);">CID: {{ $user->chat_id }}</div>
                        </td>
                        <td>
                            @if($user->profile && $user->profile->selected_name)
                                <div style="display: flex; flex-direction: column; gap: 2px;">
                                    <span class="badge {{ $user->profile->role === 'student' ? 'badge-info' : 'badge-warning' }}">
                                        {{ $user->profile->role === 'student' ? 'Студент' : 'Преподаватель' }}: {{ $user->profile->selected_name }}
                                    </span>
                                    <span style="font-size: 0.7rem; color: var(--text-muted);">Состояние: {{ $user->profile->state }}</span>
                                </div>
                            @else
                                <span style="color: #64748b; font-size: 0.8rem;">Профиль не настроен</span>
                            @endif
                        </td>
                        <td>
                            @if($user->profile && $user->profile->subscription_enabled)
                                <span class="badge badge-success">Включена</span>
                            @else
                                <span class="badge badge-danger">Отключена</span>
                            @endif
                        </td>
                        <td>
                            @if($user->is_blocked)
                                <span class="badge badge-danger">Заблокирован</span>
                            @else
                                <span class="badge badge-success">Активен</span>
                            @endif
                        </td>
                        <td style="font-size: 0.75rem; color: var(--text-muted);">
                            <div>Рег: {{ $user->created_at ? $user->created_at->format('d.m.Y H:i') : '—' }}</div>
                            <div>Акт: {{ $user->updated_at ? $user->updated_at->diffForHumans() : '—' }}</div>
                        </td>
                        <td style="text-align: right;">
                            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                                @if($user->profile)
                                    <form action="{{ route('admin.users.toggle-sub', $user->user_id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm" title="Переключить подписку">
                                            {{ $user->profile->subscription_enabled ? 'Отключить подписку' : 'Включить подписку' }}
                                        </button>
                                    </form>
                                @endif

                                <form action="{{ route('admin.users.toggle-block', $user->user_id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn {{ $user->is_blocked ? 'btn-secondary' : 'btn-danger' }} btn-sm">
                                        {{ $user->is_blocked ? 'Разблокировать' : 'Заблокировать' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 32px;">
                            Пользователи по заданным критериям не найдены
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($users->hasPages())
        <div class="pagination-bar">
            {{ $users->links() }}
        </div>
    @endif
</div>
@endsection
