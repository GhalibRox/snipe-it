<?php

namespace App\Services\Custom;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Custom configurable asset tree (Category -> status / state branches).
 *
 * Stored as JSON in storage/app/custom/asset-tree.json so no database
 * migration is needed. Counts come from one grouped query, cached 60s.
 */
class AssetTree
{
    public const STATES = [
        'Deployed' => 'Deployed',
        'RTD' => 'Ready to deploy',
        'Pending' => 'Pending',
        'Undeployable' => 'Undeployable',
        'Archived' => 'Archived',
    ];

    private const CACHE_KEY = 'custom_asset_tree_counts';

    public static function path(): string
    {
        return storage_path('app/custom/asset-tree.json');
    }

    /* ------------------------------------------------------------------ */
    /* Config                                                              */
    /* ------------------------------------------------------------------ */

    public static function load(): array
    {
        $file = self::path();
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['groups'])) {
                return self::sanitize($data);
            }
        }

        return self::generateDefault();
    }

    public static function isCustomised(): bool
    {
        return is_file(self::path());
    }

    public static function save(array $data): array
    {
        $clean = self::sanitize($data);
        $dir = dirname(self::path());
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        // keep the previous version as a one-step undo
        if (is_file(self::path())) {
            @copy(self::path(), self::path().'.prev');
        }
        $tmp = self::path().'.tmp';
        file_put_contents($tmp, json_encode($clean, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($tmp, self::path());
        Cache::forget(self::CACHE_KEY);

        return $clean;
    }

    public static function reset(): void
    {
        if (is_file(self::path())) {
            @copy(self::path(), self::path().'.prev');
            @unlink(self::path());
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** Validate and normalise anything that came from the editor or disk. */
    public static function sanitize(array $data): array
    {
        $str = function ($v, $max = 60) {
            $v = trim(strip_tags((string) $v));

            return mb_substr($v, 0, $max);
        };
        $color = fn ($v) => (is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v)) ? strtolower($v) : null;
        $icon = fn ($v) => (is_string($v) && preg_match('/^[a-z0-9\- ]{3,60}$/', $v)) ? $v : 'fas fa-box';
        $id = fn ($v) => (is_string($v) && preg_match('/^[a-zA-Z0-9_-]{1,40}$/', $v)) ? $v : Str::random(10);

        $out = [
            'version' => 1,
            'options' => [
                'hide_empty' => (bool) ($data['options']['hide_empty'] ?? true),
                'show_counts' => (bool) ($data['options']['show_counts'] ?? true),
                'show_legacy_statuses' => (bool) ($data['options']['show_legacy_statuses'] ?? false),
            ],
            'groups' => [],
        ];

        foreach (array_slice((array) ($data['groups'] ?? []), 0, 200) as $g) {
            if (! is_array($g)) {
                continue;
            }
            $cats = array_values(array_unique(array_filter(array_map('intval', (array) ($g['categories'] ?? [])))));
            $group = [
                'id' => $id($g['id'] ?? null),
                'label' => $str($g['label'] ?? 'Group') ?: 'Group',
                'icon' => $icon($g['icon'] ?? null),
                'color' => $color($g['color'] ?? null),
                'categories' => array_slice($cats, 0, 50),
                'hidden' => (bool) ($g['hidden'] ?? false),
                'show_all_link' => (bool) ($g['show_all_link'] ?? true),
                'children' => [],
            ];
            foreach (array_slice((array) ($g['children'] ?? []), 0, 60) as $c) {
                if (! is_array($c)) {
                    continue;
                }
                $type = in_array($c['type'] ?? '', ['status', 'state'], true) ? $c['type'] : 'status';
                $value = $type === 'state'
                    ? (array_key_exists((string) ($c['value'] ?? ''), self::STATES) ? (string) $c['value'] : 'Deployed')
                    : (int) ($c['value'] ?? 0);
                if ($type === 'status' && $value <= 0) {
                    continue;
                }
                $group['children'][] = [
                    'id' => $id($c['id'] ?? null),
                    'label' => $str($c['label'] ?? '') ?: 'Branch',
                    'type' => $type,
                    'value' => $value,
                    'color' => $color($c['color'] ?? null),
                    'hidden' => (bool) ($c['hidden'] ?? false),
                ];
            }
            $out['groups'][] = $group;
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Reference data for the editor                                       */
    /* ------------------------------------------------------------------ */

    public static function categories(): array
    {
        return DB::table('categories')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(category_type) = ?', ['asset'])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => html_entity_decode((string) $c->name, ENT_QUOTES)])
            ->all();
    }

    public static function statuses(): array
    {
        return DB::table('status_labels')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'color', 'deployable', 'pending', 'archived'])
            ->map(fn ($s) => [
                'id' => (int) $s->id,
                'name' => html_entity_decode((string) $s->name, ENT_QUOTES),
                'color' => $s->color ?: null,
            ])->all();
    }

    /* ------------------------------------------------------------------ */
    /* Counts                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * ['cat' => [catId => ['total'=>n, 'status'=>[statusId=>n], 'state'=>[STATE=>n]]]]
     */
    public static function counts(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, function () {
            $p = DB::getTablePrefix();
            $a = $p.'assets';
            $s = $p.'status_labels';
            $m = $p.'models';

            $rows = DB::table('assets')
                ->join('models', 'assets.model_id', '=', 'models.id')
                ->leftJoin('status_labels', 'assets.status_id', '=', 'status_labels.id')
                ->whereNull('assets.deleted_at')
                ->groupBy('models.category_id', 'assets.status_id')
                ->selectRaw("$m.category_id as cat, $a.status_id as st, COUNT(*) as n,
                    SUM(CASE WHEN $a.assigned_to IS NOT NULL THEN 1 ELSE 0 END) as deployed,
                    SUM(CASE WHEN $a.assigned_to IS NULL AND $s.deployable = 1 AND $s.pending = 0 AND $s.archived = 0 THEN 1 ELSE 0 END) as rtd,
                    SUM(CASE WHEN $s.pending = 1 AND $s.archived = 0 THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN $s.deployable = 0 AND $s.pending = 0 AND $s.archived = 0 THEN 1 ELSE 0 END) as undeployable,
                    SUM(CASE WHEN $s.archived = 1 THEN 1 ELSE 0 END) as archived")
                ->get();

            $out = [];
            foreach ($rows as $r) {
                $c = (int) $r->cat;
                $out[$c] ??= ['total' => 0, 'status' => [], 'state' => array_fill_keys(array_keys(self::STATES), 0)];
                $out[$c]['total'] += (int) $r->n;
                $out[$c]['status'][(int) $r->st] = ($out[$c]['status'][(int) $r->st] ?? 0) + (int) $r->n;
                $out[$c]['state']['Deployed'] += (int) $r->deployed;
                $out[$c]['state']['RTD'] += (int) $r->rtd;
                $out[$c]['state']['Pending'] += (int) $r->pending;
                $out[$c]['state']['Undeployable'] += (int) $r->undeployable;
                $out[$c]['state']['Archived'] += (int) $r->archived;
            }

            return $out;
        });
    }

    private static function countFor(array $counts, array $cats, ?string $type = null, $value = null): int
    {
        $n = 0;
        foreach ($cats as $c) {
            if (! isset($counts[$c])) {
                continue;
            }
            if ($type === null) {
                $n += $counts[$c]['total'];
            } elseif ($type === 'state') {
                $n += $counts[$c]['state'][$value] ?? 0;
            } else {
                $n += $counts[$c]['status'][(int) $value] ?? 0;
            }
        }

        return $n;
    }

    /* ------------------------------------------------------------------ */
    /* Sidebar view model                                                  */
    /* ------------------------------------------------------------------ */

    public static function nav(): array
    {
        $tree = self::load();
        $counts = self::counts();
        $hideEmpty = $tree['options']['hide_empty'];

        $reqCats = (string) request()->query('category_id', '');
        $reqStatus = (string) request()->query('status_id', '');
        $reqState = (string) request()->query('status_type', '');
        $onList = request()->is('hardware');

        $groups = [];
        foreach ($tree['groups'] as $g) {
            if ($g['hidden'] || empty($g['categories'])) {
                continue;
            }
            $catParam = implode(',', $g['categories']);
            $total = self::countFor($counts, $g['categories']);
            if ($hideEmpty && $total === 0) {
                continue;
            }
            $groupActive = $onList && $reqCats === $catParam;
            $children = [];
            foreach ($g['children'] as $c) {
                if ($c['hidden']) {
                    continue;
                }
                $n = self::countFor($counts, $g['categories'], $c['type'], $c['value']);
                if ($hideEmpty && $n === 0) {
                    continue;
                }
                $params = ['category_id' => $catParam];
                $params[$c['type'] === 'state' ? 'status_type' : 'status_id'] = $c['value'];
                $children[] = [
                    'label' => $c['label'],
                    'color' => $c['color'],
                    'count' => $n,
                    'url' => url('hardware').'?'.http_build_query($params),
                    'active' => $groupActive && (
                        ($c['type'] === 'state' && $reqState === (string) $c['value']) ||
                        ($c['type'] === 'status' && $reqStatus === (string) $c['value'])
                    ),
                ];
            }
            $groups[] = [
                'label' => $g['label'],
                'icon' => $g['icon'],
                'color' => $g['color'],
                'count' => $total,
                'url' => url('hardware').'?'.http_build_query(['category_id' => $catParam]),
                'show_all_link' => $g['show_all_link'],
                'active' => $groupActive,
                'all_active' => $groupActive && $reqStatus === '' && $reqState === '',
                'children' => $children,
            ];
        }

        return ['options' => $tree['options'], 'groups' => $groups];
    }

    /** Label shown above the asset list when it is filtered by the tree. */
    public static function filterTitle(): ?array
    {
        $reqCats = trim((string) request()->query('category_id', ''));
        if ($reqCats === '' || ! preg_match('/^[0-9,]+$/', $reqCats)) {
            return null;
        }
        $ids = array_filter(array_map('intval', explode(',', $reqCats)));
        $tree = self::load();
        $parts = [];
        foreach ($tree['groups'] as $g) {
            if (implode(',', $g['categories']) === implode(',', $ids)) {
                $parts[] = $g['label'];
                $st = (string) request()->query('status_id', '');
                $state = (string) request()->query('status_type', '');
                foreach ($g['children'] as $c) {
                    if (($c['type'] === 'status' && $st !== '' && (string) $c['value'] === $st) ||
                        ($c['type'] === 'state' && $state !== '' && (string) $c['value'] === $state)) {
                        $parts[] = $c['label'];
                        break;
                    }
                }
                break;
            }
        }
        if (! $parts) {
            $names = DB::table('categories')->whereIn('id', $ids)->pluck('name')->all();
            $parts[] = html_entity_decode(implode(', ', $names), ENT_QUOTES);
        }

        return $parts;
    }

    /* ------------------------------------------------------------------ */
    /* Default tree from real data                                         */
    /* ------------------------------------------------------------------ */

    public static function generateDefault(): array
    {
        $counts = self::counts();
        $cats = collect(self::categories())->keyBy('id');
        $statuses = collect(self::statuses())->keyBy('id');
        $palette = ['#60a5fa', '#34d399', '#f472b6', '#fb923c', '#2dd4bf', '#facc15', '#22d3ee', '#f87171', '#4ade80', '#a3e635'];

        // tech first (Laptops, Monitors, Mobile Devices, ...), then by size within each tier
        $order = collect($counts)->keys()
            ->filter(fn ($id) => $cats->has($id))
            ->sort(function ($x, $y) use ($cats, $counts) {
                $rx = self::rank($cats[$x]['name']);
                $ry = self::rank($cats[$y]['name']);

                return $rx <=> $ry ?: ($counts[$y]['total'] <=> $counts[$x]['total']);
            })
            ->mapWithKeys(fn ($id) => [$id => $counts[$id]['total']]);
        $groups = [];
        $i = 0;
        foreach ($order as $catId => $total) {
            if (! $cats->has($catId) || $total === 0) {
                continue;
            }
            $name = $cats[$catId]['name'];
            $children = [];
            $byStatus = $counts[$catId]['status'];
            arsort($byStatus);
            foreach ($byStatus as $stId => $n) {
                if (! $statuses->has($stId) || $n === 0) {
                    continue;
                }
                $children[] = [
                    'id' => 'c'.$catId.'_'.$stId,
                    'label' => self::shortStatusName($statuses[$stId]['name'], $name),
                    'type' => 'status',
                    'value' => (int) $stId,
                    'color' => $statuses[$stId]['color'] ?: null,
                    'hidden' => false,
                ];
            }
            $groups[] = [
                'id' => 'g'.$catId,
                'label' => (strtoupper($name) === $name) ? $name : Str::plural($name),
                'icon' => self::guessIcon($name),
                'color' => $palette[$i++ % count($palette)],
                'categories' => [(int) $catId],
                'hidden' => false,
                'show_all_link' => true,
                'children' => $children,
            ];
        }

        return self::sanitize([
            'options' => ['hide_empty' => true, 'show_counts' => true, 'show_legacy_statuses' => false],
            'groups' => $groups,
        ]);
    }

    /** e.g. status "Spare Printer" under category "Printer" -> "Spare". */
    public static function shortStatusName(string $status, string $category): string
    {
        $words = array_filter(preg_split('/\s+/', strtolower($category)));
        $short = $status;
        foreach ([$category, Str::plural($category)] as $needle) {
            $short = preg_replace('/\s*\b'.preg_quote($needle, '/').'\b\s*/i', ' ', $short);
        }
        $short = trim(preg_replace('/\s+/', ' ', $short));

        return ($short === '' || count($words) === 0) ? $status : $short;
    }

    /** Sidebar tier: 0 laptops, 1 monitors, 2 mobiles ... 8 furniture, 9 everything else. */
    public static function rank(string $name): int
    {
        $n = strtolower($name);
        $tiers = [
            0 => ['laptop', 'notebook'],
            1 => ['monitor', 'display'],
            2 => ['mobile', 'phone'],
            3 => ['desktop', 'workstation', 'cpu'],
            4 => ['tablet', 'tab'],
            5 => ['webcam', 'speaker', 'headset', 'headphone', 'printer', 'scanner', 'projector', 'hard disk', 'hdd', 'ssd', 'television', 'tv', 'camera'],
            6 => ['switch', 'router', 'access point', 'firewall', 'server', 'nvr', 'cctv', 'access control', 'rack'],
            7 => ['air conditioner', 'fan', 'oven', 'microwave', 'refrigerator', 'shredder', 'electric'],
            8 => ['chair', 'desk', 'table', 'furniture', 'sofa', 'drawer', 'cabinet'],
        ];
        foreach ($tiers as $tier => $words) {
            foreach ($words as $w) {
                // "table" must not count as "tab", "tv stand" belongs with furniture
                if ($w === 'tab' && str_contains($n, 'table')) {
                    continue;
                }
                if (preg_match('/\b'.preg_quote($w, '/').'/', $n)) {
                    return $tier;
                }
            }
        }

        return 9;
    }

    public static function guessIcon(string $name): string
    {
        $n = strtolower($name);
        $map = [
            'laptop' => 'fas fa-laptop', 'notebook' => 'fas fa-laptop', 'desktop' => 'fas fa-computer',
            'workstation' => 'fas fa-computer', 'cpu' => 'fas fa-microchip', 'server' => 'fas fa-server',
            'monitor' => 'fas fa-desktop', 'display' => 'fas fa-desktop', 'television' => 'fas fa-tv', 'tv' => 'fas fa-tv',
            'table' => 'fas fa-table-cells-large', 'desk' => 'fas fa-table-cells-large',
            'drawer' => 'fas fa-box-archive', 'cabinet' => 'fas fa-box-archive',
            'mobile' => 'fas fa-mobile-screen', 'phone' => 'fas fa-phone', 'tablet' => 'fas fa-tablet-screen-button', 'tab' => 'fas fa-tablet-screen-button',
            'chair' => 'fas fa-chair', 'sofa' => 'fas fa-couch', 'furniture' => 'fas fa-couch',
            'cctv' => 'fas fa-video', 'webcam' => 'fas fa-camera', 'camera' => 'fas fa-camera-retro', 'nvr' => 'fas fa-server',
            'switch' => 'fas fa-network-wired', 'router' => 'fas fa-wifi', 'access point' => 'fas fa-tower-broadcast',
            'firewall' => 'fas fa-shield-halved', 'rack' => 'fas fa-server', 'access control' => 'fas fa-fingerprint',
            'printer' => 'fas fa-print', 'scanner' => 'fas fa-barcode', 'projector' => 'fas fa-film',
            'hard disk' => 'fas fa-hard-drive', 'hdd' => 'fas fa-hard-drive', 'ssd' => 'fas fa-hard-drive',
            'headset' => 'fas fa-headset', 'headphone' => 'fas fa-headphones', 'speaker' => 'fas fa-volume-high',
            'air conditioner' => 'fas fa-snowflake', 'fan' => 'fas fa-fan', 'oven' => 'fas fa-fire-burner',
            'microwave' => 'fas fa-fire-burner', 'refrigerator' => 'fas fa-temperature-low', 'shredder' => 'fas fa-scissors',
            'electric' => 'fas fa-plug', 'box' => 'fas fa-box',
        ];
        foreach ($map as $k => $icon) {
            if (str_contains($n, $k)) {
                return $icon;
            }
        }

        return 'fas fa-box';
    }
}
