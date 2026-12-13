<?php

namespace App\Http\Controllers\Custom;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Transformers\LowStockTransformer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** Full list behind the "items below minimum quantity" notification. */
class LowStockController extends Controller
{
    public function index(): View
    {
        abort_unless(Gate::allows('admin'), 403);

        // same cached scan as the alert menu, then the same per-viewer permission filter
        $rows = LowStockTransformer::viewableByCaller(
            Cache::remember('custom_low_inventory', 120, fn () => Helper::checkLowInventory()),
            auth()->user(),
        );

        $items = collect($rows)
            ->map(function ($i) {
                $i['remaining'] = (int) $i['remaining'];
                $i['percent'] = (float) $i['percent'];
                $i['url'] = Route::has($i['type'].'.show') ? route($i['type'].'.show', $i['id']) : null;

                return $i;
            })
            ->sortBy([fn ($a, $b) => ($a['remaining'] <=> $b['remaining']) ?: ($a['percent'] <=> $b['percent'])])
            ->values();

        return view('custom.low-stock', [
            'items' => $items,
            'byType' => $items->countBy('type')->sortDesc(),
        ]);
    }
}
