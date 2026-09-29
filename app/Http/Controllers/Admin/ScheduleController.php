<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\ScheduleCache;
use App\Models\CatalogItem;
use App\Services\DialogManager;
use App\Services\ScheduleParser;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $query = ScheduleCache::query();

        if ($request->filled('date')) {
            $query->where('schedule_date', $request->input('date'));
        }

        if ($request->filled('target')) {
            $search = trim($request->input('target'));
            $query->where(function ($q) use ($search) {
                $q->where('raw_title', 'like', "%{$search}%")
                  ->orWhere('url_path', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role') && in_array($request->input('role'), ['student', 'teacher'], true)) {
            $query->where('target_type', $request->input('role'));
        }

        $schedules = $query->orderBy('schedule_date', 'desc')->orderBy('raw_title')->paginate(15)->withQueryString();
        $uniqueDates = ScheduleCache::select('schedule_date')->distinct()->orderBy('schedule_date', 'desc')->pluck('schedule_date');
        $catalogItems = CatalogItem::where('is_active', true)->orderBy('name')->get();

        return view('admin.schedules', compact('schedules', 'uniqueDates', 'catalogItems'));
    }

    public function refresh(Request $request, DialogManager $dialog): RedirectResponse
    {
        $request->validate([
            'target_name' => 'required|string',
            'role' => 'required|in:student,teacher',
            'date' => 'required|date_format:Y-m-d',
        ]);

        $targetName = $request->input('target_name');
        $role = $request->input('role');
        $date = $request->input('date');

        $catalogItem = CatalogItem::where('type', $role)
            ->where(function ($q) use ($targetName) {
                $q->where('name', $targetName)
                  ->orWhere('raw_title', $targetName)
                  ->orWhere('url_path', $targetName);
            })->first();

        $path = $catalogItem ? $catalogItem->url_path : $targetName;
        $actualName = $catalogItem ? $catalogItem->name : $targetName;

        $profile = [
            'role' => $role,
            'selected_name' => $actualName,
            'selected_url' => $path,
            'user_id' => 0,
        ];

        $result = $dialog->fetchScheduleForDate($profile, $date);

        if ($result['status'] === ScheduleParser::STATUS_PUBLISHED_WITH_LESSONS) {
            $count = count($result['lessons']);
            $upd = $result['source_updated_at'] ?? 'не указано';
            return redirect()->back()->with('success', "Расписание для {$actualName} на {$date} успешно получено и обновлено в кеше (пар: {$count}, на сайте обновлено: {$upd})");
        }

        if ($result['status'] === ScheduleParser::STATUS_PUBLISHED_EMPTY) {
            $upd = $result['source_updated_at'] ?? 'не указано';
            return redirect()->back()->with('success', "Расписание для {$actualName} на {$date} сохранено: выходной день (на сайте обновлено: {$upd})");
        }

        if ($result['status'] === ScheduleParser::STATUS_NOT_YET_PUBLISHED) {
            return redirect()->back()->with('error', "Расписание для {$actualName} на {$date} ещё не опубликовано на сайте колледжа");
        }

        return redirect()->back()->with('error', "Не удалось получить расписание для {$actualName}: " . ($result['error'] ?? 'Ошибка сети или структуры страницы'));
    }

    public function clear(Request $request): RedirectResponse
    {
        if ($request->filled('id')) {
            ScheduleCache::where('id', $request->input('id'))->delete();
            return redirect()->back()->with('success', 'Запись расписания удалена из кеша');
        }

        ScheduleCache::truncate();
        return redirect()->back()->with('success', 'Весь кеш расписаний очищен');
    }
}
