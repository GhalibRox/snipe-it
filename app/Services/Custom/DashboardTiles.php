<?php

namespace App\Services\Custom;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Component;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Optional dashboard count tiles chosen per site: asset categories (for example
 * laptops or monitors) plus accessories / components, in place of the stock
 * Assets / Licenses / Accessories / Consumables / Components / People row.
 *
 * Configure with storage/app/custom-dashboard-tiles.json. Without that file (or
 * with an empty "tiles" list) the stock tiles are shown. Example:
 *
 *   { "tiles": [
 *       { "type": "category", "id": 2, "label": "Laptops", "icon": "fa-solid fa-laptop", "color": "teal" },
 *       { "type": "category", "id": 4, "icon": "fa-solid fa-display", "color": "light-blue" },
 *       { "type": "accessories", "color": "orange" },
 *       { "type": "components", "color": "yellow" }
 *   ] }
 *
 * "label" defaults to the plural of the category name. Colours: teal, maroon,
 * orange, purple, yellow, light-blue, green, red. Category counts use the same
 * scope as the asset list the tile links to.
 */
class DashboardTiles
{
    private const FILE = 'custom-dashboard-tiles.json';
    private const COLORS = ['teal', 'maroon', 'orange', 'purple', 'yellow', 'light-blue', 'green', 'red'];

    public static function config(): array
    {
        // overridable so the parallel test suite never shares one file on disk
        $path = (string) config('custom.dashboard_tiles_file', storage_path('app/'.self::FILE));
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data['tiles'] ?? null) ? $data['tiles'] : [];
    }

    public static function enabled(): bool
    {
        return count(self::config()) > 0;
    }

    public static function tiles(array $counts = []): array
    {
        $config = self::config();
        $key = 'custom:dash-tiles:'.auth()->id().':'.md5(json_encode($config));

        return Cache::remember($key, 60, function () use ($config, $counts) {
            $tiles = [];
            foreach ($config as $t) {
                $type = $t['type'] ?? 'category';
                $color = in_array($t['color'] ?? '', self::COLORS, true) ? $t['color'] : 'teal';
                $icon = preg_match('/^[a-z0-9 -]+$/', (string) ($t['icon'] ?? '')) ? $t['icon'] : null;
                if ($type === 'category' && ctype_digit((string) ($t['id'] ?? ''))) {
                    $id = (int) $t['id'];
                    $tiles[] = [
                        'label' => (string) ($t['label'] ?? Str::plural((string) (Category::find($id)->name ?? trans('general.assets')))),
                        'count' => Asset::assetsForShow()->inCategory((string) $id)->count(),
                        'url' => route('hardware.index', ['category_id' => $id]),
                        'icon' => $icon ?: 'fa-solid fa-barcode', 'xicon' => null, 'color' => $color,
                    ];
                } elseif ($type === 'accessories') {
                    $tiles[] = [
                        'label' => trans('general.accessories'),
                        'count' => $counts['accessory'] ?? Accessory::count(),
                        'url' => route('accessories.index'),
                        'icon' => null, 'xicon' => 'accessories', 'color' => $color,
                    ];
                } elseif ($type === 'components') {
                    $tiles[] = [
                        'label' => trans('general.components'),
                        'count' => $counts['component'] ?? Component::count(),
                        'url' => route('components.index'),
                        'icon' => null, 'xicon' => 'components', 'color' => $color,
                    ];
                }
            }

            return $tiles;
        });
    }
}
