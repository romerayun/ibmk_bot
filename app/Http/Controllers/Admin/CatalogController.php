<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\CatalogItem;
use App\Services\DialogManager;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $query = CatalogItem::query();

        if ($request->filled('type') && in_array($request->input('type'), ['student', 'teacher'], true)) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('raw_title', 'like', "%{$search}%")
                  ->orWhere('url_path', 'like', "%{$search}%");
            });
        }

        $items = $query->orderBy('type')->orderBy('name')->paginate(20)->withQueryString();

        $groupCount = CatalogItem::where('type', 'student')->count();
        $teacherCount = CatalogItem::where('type', 'teacher')->count();
        $lastSynced = CatalogItem::max('updated_at');

        return view('admin.catalog', compact('items', 'groupCount', 'teacherCount', 'lastSynced'));
    }

    public function sync(DialogManager $dialog): RedirectResponse
    {
        $dialog->ensureCatalogLoaded('student', true);
        $dialog->ensureCatalogLoaded('teacher', true);

        return redirect()->route('admin.catalog')->with('success', 'Справочник успешно синхронизирован с сайтом колледжа');
    }
}
