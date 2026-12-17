<?php

namespace Tests\Feature\Custom;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Labels\Label;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Behaviour of the fork's own additions, exercised through the same
 * pages and forms people use. Kept deliberately small: each test is one
 * feature that must still work after a merge from upstream.
 */
class CustomFeaturesTest extends TestCase
{
    private ?string $tilesFile = null;

    protected function tearDown(): void
    {
        if ($this->tilesFile && is_file($this->tilesFile)) {
            @unlink($this->tilesFile);
        }

        parent::tearDown();
    }

    public function test_main_layout_loads_the_theme_and_scripts(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('css/custom-theme.css', false)
            ->assertSee('js/custom-ui.js', false)
            ->assertSee('js/custom-status-chart.js', false);
    }

    public function test_sign_in_page_loads_the_theme_and_its_script(): void
    {
        // with no users at all, Snipe-IT sends /login to the setup wizard
        User::factory()->create();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('css/custom-theme.css', false)
            ->assertSee('js/custom-login.js', false);
    }

    public function test_dashboard_shows_configured_tiles_instead_of_the_stock_row(): void
    {
        $asset = Asset::factory()->create();
        $categoryId = $asset->model->category_id;

        $this->tilesFile = tempnam(sys_get_temp_dir(), 'tiles');
        file_put_contents($this->tilesFile, json_encode(['tiles' => [
            ['type' => 'category', 'id' => $categoryId, 'label' => 'Guard Tile Label', 'color' => 'teal', 'icon' => 'fa-solid fa-laptop'],
            ['type' => 'accessories', 'color' => 'orange'],
            ['type' => 'components', 'color' => 'yellow'],
        ]]));
        config(['custom.dashboard_tiles_file' => $this->tilesFile]);
        Cache::flush();

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('custom-tiles', false)
            ->assertSee('Guard Tile Label')
            ->assertSee('category_id='.$categoryId, false);
    }

    public function test_dashboard_keeps_the_stock_row_without_a_tiles_file(): void
    {
        config(['custom.dashboard_tiles_file' => sys_get_temp_dir().'/no-such-tiles-file.json']);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('custom-tiles', false);
    }

    public function test_asset_list_accepts_the_category_filter_used_by_tiles_and_the_tree(): void
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->superuser()->create();

        $this->actingAs($user)
            ->get(route('hardware.index', ['category_id' => $asset->model->category_id]))
            ->assertOk();

        // anything that is not digits and commas is ignored, not an error
        $this->actingAs($user)
            ->get(route('hardware.index', ['category_id' => 'abc']))
            ->assertOk();
    }

    public function test_asset_tree_editor_is_for_superusers_only(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('custom.asset-tree.edit'))
            ->assertOk();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('custom.asset-tree.edit'))->assertForbidden();
        $this->actingAs($admin)->post(route('custom.asset-tree.save'), [])->assertForbidden();
        $this->actingAs($admin)->post(route('custom.asset-tree.reset'))->assertForbidden();
    }

    public function test_label_preview_is_for_superusers_only(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('custom.label-preview'))
            ->assertForbidden();
    }

    public function test_low_stock_page_is_for_admins_only(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('custom.low-stock'))
            ->assertOk()
            ->assertViewIs('custom.low-stock');

        $this->actingAs(User::factory()->create())
            ->get(route('custom.low-stock'))
            ->assertForbidden();
    }

    public function test_edit_forms_show_the_purchase_records_editor(): void
    {
        $user = User::factory()->superuser()->create();

        $this->actingAs($user)->get(route('components.edit', Component::factory()->create()))
            ->assertOk()->assertSee('custom-ol', false);
        $this->actingAs($user)->get(route('consumables.edit', Consumable::factory()->create()))
            ->assertOk()->assertSee('custom-ol', false);
        $this->actingAs($user)->get(route('accessories.edit', Accessory::factory()->create()))
            ->assertOk()->assertSee('custom-ol', false);
    }

    public function test_component_edit_form_can_change_a_purchase_price(): void
    {
        $component = Component::factory()->create();
        $order = Order::create(['order_number' => 'PO-GUARD-1']);
        $line = OrderItem::create([
            'order_id' => $order->id,
            'item_type' => Component::class,
            'item_id' => $component->id,
            'qty' => 2,
            'price' => 10,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->put(route('components.update', $component), $this->componentPayload($component) + [
                'custom_lines' => [$line->id => ['price' => '250']],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(250.0, (float) $line->fresh()->price, 0.0001);
    }

    public function test_component_edit_form_rejects_another_items_purchase_record(): void
    {
        $component = Component::factory()->create();
        $other = Component::factory()->create();
        $order = Order::create(['order_number' => 'PO-GUARD-2']);
        $foreignLine = OrderItem::create([
            'order_id' => $order->id,
            'item_type' => Component::class,
            'item_id' => $other->id,
            'qty' => 1,
            'price' => 10,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->put(route('components.update', $component), $this->componentPayload($component) + [
                'custom_lines' => [$foreignLine->id => ['price' => '999']],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertEqualsWithDelta(10.0, (float) $foreignLine->fresh()->price, 0.0001);
    }

    public function test_the_zt411_label_template_is_available(): void
    {
        $this->assertNotNull(Label::find('Tapes\Custom\ZT411_60x30mm_300dpi'));
    }

    private function componentPayload(Component $component): array
    {
        return [
            'company_id' => Company::factory()->create()->id,
            'location_id' => Location::factory()->create()->id,
            'name' => $component->name,
            'category_id' => Category::factory()->forComponents()->create()->id,
            'qty' => $component->qty,
            'serial' => 'C-'.uniqid(),
        ];
    }
}
