<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\User;
use App\Models\UserProfile;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::with('profile');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('user_id', 'like', "%{$search}%")
                  ->orWhere('chat_id', 'like', "%{$search}%")
                  ->orWhere('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhereHas('profile', fn($pq) => $pq->where('selected_name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('role')) {
            $role = $request->input('role');
            if (in_array($role, ['student', 'teacher'], true)) {
                $query->whereHas('profile', fn($q) => $q->where('role', $role));
            }
        }

        if ($request->filled('subscription')) {
            $sub = $request->input('subscription') === '1';
            $query->whereHas('profile', fn($q) => $q->where('subscription_enabled', $sub));
        }

        if ($request->filled('status')) {
            $blocked = $request->input('status') === 'blocked';
            $query->where('is_blocked', $blocked);
        }

        $users = $query->orderBy('updated_at', 'desc')->paginate(15)->withQueryString();

        return view('admin.users', compact('users'));
    }

    public function toggleSubscription(int|string $userId): RedirectResponse
    {
        $profile = UserProfile::where('user_id', $userId)->firstOrFail();
        $profile->update(['subscription_enabled' => !$profile->subscription_enabled]);

        return redirect()->back()->with('success', 'Статус подписки пользователя обновлён');
    }

    public function toggleBlock(int|string $userId): RedirectResponse
    {
        $user = User::where('user_id', $userId)->firstOrFail();
        $newBlocked = !$user->is_blocked;
        $user->update(['is_blocked' => $newBlocked]);

        if ($newBlocked) {
            UserProfile::where('user_id', $userId)->update(['subscription_enabled' => false]);
        }

        return redirect()->back()->with('success', 'Статус блокировки пользователя обновлён');
    }
}
