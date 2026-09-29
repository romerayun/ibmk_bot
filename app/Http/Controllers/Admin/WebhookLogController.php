<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\WebhookEvent;

class WebhookLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = WebhookEvent::query();

        if ($request->filled('type')) {
            $query->where('update_type', $request->input('type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('event_id', 'like', "%{$search}%")
                  ->orWhere('update_type', 'like', "%{$search}%")
                  ->orWhere('payload_hash', 'like', "%{$search}%");
            });
        }

        $events = $query->orderBy('created_at', 'desc')->paginate(25)->withQueryString();
        $eventTypes = WebhookEvent::select('update_type')->distinct()->pluck('update_type');

        return view('admin.webhook_logs', compact('events', 'eventTypes'));
    }

    public function clear(): RedirectResponse
    {
        WebhookEvent::truncate();
        return redirect()->route('admin.webhook_logs')->with('success', 'Журнал вебхуков успешно очищен');
    }
}
