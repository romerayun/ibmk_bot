<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Models\MailingDelivery;

class MailingController extends Controller
{
    public function index(Request $request): View
    {
        $query = MailingDelivery::with('user.profile');

        if ($request->filled('date')) {
            $query->where('schedule_date', $request->input('date'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('user_id', 'like', "%{$search}%")
                  ->orWhere('target_url', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('chat_id', 'like', "%{$search}%");
                  });
            });
        }

        $deliveries = $query->orderBy('updated_at', 'desc')->paginate(20)->withQueryString();

        $stats = [
            'total' => MailingDelivery::count(),
            'sent' => MailingDelivery::where('status', 'sent')->count(),
            'failed' => MailingDelivery::where('status', 'failed')->count(),
            'today' => MailingDelivery::whereDate('created_at', today())->count(),
        ];

        $uniqueDates = MailingDelivery::select('schedule_date')->distinct()->orderBy('schedule_date', 'desc')->pluck('schedule_date');

        return view('admin.mailings', compact('deliveries', 'stats', 'uniqueDates'));
    }
}
