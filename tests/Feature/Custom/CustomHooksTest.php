<?php

namespace Tests\Feature\Custom;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The fork's additions hang on a small number of lines inside upstream
 * files. A merge from upstream can drop one of those lines without any
 * conflict. This test names every such line, so a merge that loses one
 * fails here instead of in production.
 */
class CustomHooksTest extends TestCase
{
    private const HOOKS = [
        'routes/web.php' => ["require __DIR__.'/custom.php'"],
        'resources/views/layouts/default.blade.php' => ['css/custom-theme.css', 'js/custom-ui.js', "@include('custom.asset-tree-nav')"],
        'resources/views/layouts/basic.blade.php' => ['css/custom-theme.css', 'js/custom-login.js'],
        'resources/views/blade/dashboard/top-boxes.blade.php' => ["@include('custom.dashboard-tiles'"],
        'resources/views/dashboard.blade.php' => ['js/custom-status-chart.js'],
        'resources/views/hardware/index.blade.php' => ["@includeIf('custom.asset-filter-chip')", "'category_id' =>"],
        // Not a fork line: the theme finds the detail photo by its inline 300px cap.
        'resources/views/blade/info-panel/index.blade.php' => ['class="img-responsive img-thumbnail"', '300px; margin-bottom'],
        'resources/views/livewire/alert-menu.blade.php' => ["@include('custom.alert-menu-items')"],
        'resources/views/accessories/edit.blade.php' => ["@include('custom.order-lines-editor')"],
        'resources/views/components/edit.blade.php' => ["@include('custom.order-lines-editor')"],
        'resources/views/consumables/edit.blade.php' => ["@include('custom.order-lines-editor')"],
        'resources/views/partials/bootstrap-table.blade.php' => ['loading="lazy" decoding="async"', 'Mirror only from the scrollbar'],
        'app/Http/Controllers/Accessories/AccessoriesController.php' => ['OrderLineEditor::validate(', 'OrderLineEditor::apply('],
        'app/Http/Controllers/Components/ComponentsController.php' => ['OrderLineEditor::validate(', 'OrderLineEditor::apply('],
        'app/Http/Controllers/Consumables/ConsumablesController.php' => ['OrderLineEditor::validate(', 'OrderLineEditor::apply('],
        'app/Http/Controllers/Components/ComponentCheckoutController.php' => ["'requested' => 1"],
        'app/Http/Controllers/DashboardController.php' => ['custom:dash-counts:'],
        'app/Http/Requests/AdjustQuantityRequest.php' => ['function prepareForValidation'],
        'app/Http/Traits/HandlesAdjustQuantity.php' => ['function parseMoneyInput', '$this->parseMoneyInput('],
        'app/Http/Transformers/AssetsTransformer.php' => ['$statusType', '$imageUrl'],
        'app/Livewire/AlertMenu.php' => ['custom_low_inventory'],
        'app/View/Composers/SidebarComposer.php' => ['custom:sidebar-counts:'],
    ];

    private const FILES = [
        'routes/custom.php',
        'public/css/custom-theme.css',
        'public/js/custom-ui.js',
        'public/js/custom-login.js',
        'public/js/custom-status-chart.js',
        'public/js/custom-asset-tree-editor.js',
        'app/Services/Custom/AssetTree.php',
        'app/Services/Custom/DashboardTiles.php',
        'app/Services/Custom/OrderLineEditor.php',
        'app/Http/Controllers/Custom/AssetTreeController.php',
        'app/Http/Controllers/Custom/LowStockController.php',
        'app/Models/Labels/Tapes/Custom/ZT411_60x30mm_300dpi.php',
    ];

    private const VIEWS = [
        'custom.alert-menu-items',
        'custom.asset-filter-chip',
        'custom.asset-tree-edit',
        'custom.asset-tree-nav',
        'custom.dashboard-tiles',
        'custom.low-stock',
        'custom.order-lines-editor',
    ];

    public function test_every_hook_line_is_still_in_its_upstream_file(): void
    {
        $missing = [];
        foreach (self::HOOKS as $file => $needles) {
            $path = base_path($file);
            if (! is_file($path)) {
                $missing[] = $file.' (file is gone)';

                continue;
            }
            $source = (string) file_get_contents($path);
            foreach ($needles as $needle) {
                if (! str_contains($source, $needle)) {
                    $missing[] = $file.' no longer contains: '.$needle;
                }
            }
        }

        $this->assertSame([], $missing, "Custom hooks lost from upstream files:\n".implode("\n", $missing));
    }

    public function test_every_custom_file_and_view_exists(): void
    {
        foreach (self::FILES as $file) {
            $this->assertFileExists(base_path($file));
        }
        foreach (self::VIEWS as $view) {
            $this->assertTrue(view()->exists($view), 'Missing view: '.$view);
        }
    }

    /**
     * Same check `artisan view:cache` plus `php -l` gives on a server: every
     * Blade file must compile to PHP that parses. Three upstream Kits views
     * once compiled to invalid PHP and only failed when someone opened them.
     */
    public function test_every_blade_view_compiles_to_valid_php(): void
    {
        $compiler = Blade::getFacadeRoot();
        $broken = [];
        $count = 0;

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $count++;
            try {
                token_get_all($compiler->compileString($file->getContents()), TOKEN_PARSE);
            } catch (\Throwable $e) {
                $broken[] = $file->getRelativePathname().': '.$e->getMessage();
            }
        }

        $this->assertGreaterThan(300, $count, 'Expected to find the Blade views.');
        $this->assertSame([], $broken, "Blade views that do not compile to valid PHP:\n".implode("\n", $broken));
    }
}
