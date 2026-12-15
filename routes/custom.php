<?php

/*
 * Custom customisations. Loaded from the end of routes/web.php by one
 * guarded require line, so a missing file never breaks Snipe-IT.
 */

use App\Http\Controllers\Custom\AssetTreeController;
use App\Http\Controllers\Custom\LowStockController;
use Illuminate\Support\Facades\Route;
use Tabuna\Breadcrumbs\Trail;

Route::group(['prefix' => 'admin/asset-tree', 'middleware' => ['auth', 'authorize:superuser']], function () {
    Route::get('/', [AssetTreeController::class, 'edit'])
        ->name('custom.asset-tree.edit')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('settings.index')
            ->push('Asset tree', route('custom.asset-tree.edit')));
    Route::post('/', [AssetTreeController::class, 'save'])->name('custom.asset-tree.save');
    Route::post('/reset', [AssetTreeController::class, 'reset'])->name('custom.asset-tree.reset');
});

// Label preview: render any label template for given asset tags WITHOUT changing settings
//   /admin/label-preview?template=Tapes\Custom\ZT411_60x30mm_300dpi&tags=ASSET-TAG-1,ASSET-TAG-2
Route::middleware(['auth', 'authorize:superuser'])->get('admin/label-preview', function (\Illuminate\Http\Request $request) {
    $settings = \App\Models\Setting::getSettings();
    $template = (string) $request->query('template', $settings->label2_template);
    abort_unless(\App\Models\Labels\Label::find($template), 404, 'Unknown label template');
    $tags = array_slice(array_filter(array_map('trim', explode(',', (string) $request->query('tags', '')))), 0, 50);
    $assets = \App\Models\Asset::whereIn('asset_tag', $tags)->get();
    abort_if($assets->isEmpty(), 404, 'No assets found for those tags');
    $settings->label2_template = $template;      // in memory for this request only
    (new \App\View\Label)->with('assets', $assets)->with('settings', $settings)
        ->with('bulkedit', false)->with('count', 0)->render();
    exit;
})->name('custom.label-preview');

// Full list behind the "items below minimum quantity" bell (admins)
Route::middleware(['auth'])->get('low-stock', [LowStockController::class, 'index'])
    ->name('custom.low-stock')
    ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')->push('Low stock', route('custom.low-stock')));
