<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->get('admin_authenticated')) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $expectedUser = (string)config('bot.admin_username', 'admin');
        $expectedPass = (string)config('bot.admin_password', 'admin123');

        $username = $request->input('username');
        $password = $request->input('password');

        if (hash_equals($expectedUser, $username) && hash_equals($expectedPass, $password)) {
            $request->session()->put('admin_authenticated', true);
            $request->session()->put('admin_user', $username);
            return redirect()->route('admin.dashboard')->with('success', 'Успешная авторизация');
        }

        return redirect()->route('admin.login')->withErrors(['login' => 'Неверное имя пользователя или пароль'])->withInput();
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['admin_authenticated', 'admin_user']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'Вы вышли из системы');
    }
}
