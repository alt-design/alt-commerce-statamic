<?php

namespace AltDesign\AltCommerceStatamic\Tests\Feature;

use AltDesign\AltCommerce\Contracts\StockRepository;
use AltDesign\AltCommerceStatamic\CP\Actions\UpdateOrderStatusToRefunded;
use AltDesign\AltCommerceStatamic\Models\StockMovement;
use AltDesign\AltCommerceStatamic\ServiceProvider;
use AltDesign\AltCommerceStatamic\Widgets\RecentOrders;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\CP\Navigation\Nav as Navigation;
use Statamic\Facades\Collection;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Entry;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

class ControlPanelTest extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $fixtures = __DIR__.'/../__fixtures__/dev-null';

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('auth.providers.users.driver', 'statamic');
        $app['config']->set('statamic.users.repositories.file.paths.roles', $fixtures.'/roles.yaml');
        $app['config']->set('statamic.users.repositories.file.paths.groups', $fixtures.'/groups.yaml');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');

        foreach (['orders', 'products', 'coupon_codes'] as $handle) {
            Collection::make($handle)->title($handle)->save();
        }
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function actingWithPermissions(array $permissions): UserContract
    {
        $role = Role::make('test-role')->title('Test role')->permissions(['access cp', ...$permissions]);
        $role->save();

        $user = tap(User::make()->email('editor@example.com')->assignRole($role))->save();
        $this->actingAs($user);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function order(string $number, array $data = []): EntryContract
    {
        return tap(Entry::make()->collection('orders')->id("order-{$number}")->data([
            'order_number' => $number,
            'order_status' => 'complete',
            'order_date' => '2026-12-01 10:00:00',
            'currency' => 'GBP',
            'total' => 13920,
            ...$data,
        ]))->save();
    }

    /**
     * @return array<int, string>
     */
    protected function menuItems(): array
    {
        Nav::swap(new Navigation);
        Nav::extend($this->app->getProvider(ServiceProvider::class)->addToMenu(...));

        $section = Nav::build()->first(fn (array $section) => $section['display'] === 'Alt Commerce');

        return collect($section['items'] ?? [])->map->display()->values()->all();
    }

    protected function listedTotal(EntryContract $order): string
    {
        return (new Field('total', ['type' => 'money']))
            ->setParent($order)
            ->setValue($order->get('total'))
            ->preProcessIndex()
            ->value();
    }

    protected function moveStock(EntryContract $order): void
    {
        app(StockRepository::class)->adjust('product-1', -2, 'order', $order->id());
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    protected function widgetOrders(array $config): array
    {
        $widget = app(RecentOrders::class);
        $widget->setConfig($config);

        return $widget->component()->toArray()['props']['orders'];
    }

    public function test_the_menu_groups_the_shop_under_one_heading(): void
    {
        $this->actingWithPermissions([
            'view alt-commerce',
            'view orders entries',
            'view products entries',
            'view coupon_codes entries',
        ]);

        $this->assertSame(['Orders', 'Products', 'Coupons', 'Reports', 'Settings'], $this->menuItems());
    }

    public function test_the_menu_leaves_out_what_the_user_cannot_view(): void
    {
        $this->actingWithPermissions(['view products entries']);

        $this->assertSame(['Products'], $this->menuItems());
    }

    public function test_the_menu_leaves_out_a_collection_the_site_does_not_have(): void
    {
        Collection::findByHandle('coupon_codes')->delete();
        $this->actingWithPermissions(['view alt-commerce', 'view orders entries', 'view products entries']);

        $this->assertSame(['Orders', 'Products', 'Reports', 'Settings'], $this->menuItems());
    }

    public function test_a_listed_total_shows_the_currency_of_its_order(): void
    {
        $this->assertSame('£139.20', $this->listedTotal($this->order('1')));
        $this->assertSame('€139.20', $this->listedTotal($this->order('2', ['currency' => 'EUR'])));
    }

    public function test_a_listed_total_without_a_currency_shows_the_number(): void
    {
        $this->assertSame('139.20', $this->listedTotal($this->order('1', ['currency' => null])));
    }

    public function test_stock_history_names_the_order_for_a_user_who_can_see_orders(): void
    {
        $this->actingWithPermissions(['view alt-commerce']);
        $order = $this->order('EX-1');
        $this->moveStock($order);

        $movement = StockMovement::recentFor('product-1')[0];

        $this->assertSame('EX-1', $movement['order_number']);
        $this->assertSame($order->editUrl(), $movement['order_url']);
        $this->assertNotNull($movement['created_at']);
    }

    public function test_stock_history_does_not_name_the_order_for_anyone_else(): void
    {
        $this->actingWithPermissions(['edit products entries']);
        $this->moveStock($this->order('EX-1'));

        $movement = StockMovement::recentFor('product-1')[0];

        $this->assertNull($movement['order_number']);
        $this->assertNull($movement['order_url']);
    }

    public function test_stock_history_starts_with_the_latest_movement(): void
    {
        $this->actingWithPermissions(['view alt-commerce']);
        $this->freezeTime();

        $stock = app(StockRepository::class);
        $stock->adjust('product-1', 60, 'restock');
        $stock->adjust('product-1', -4, 'damage');

        $this->assertSame([-4, 60], array_column(StockMovement::recentFor('product-1'), 'quantity'));
    }

    public function test_the_recent_orders_widget_lists_placed_orders_newest_first(): void
    {
        $this->actingWithPermissions(['view alt-commerce']);
        $this->order('EX-1', ['order_date' => '2026-12-01 10:00:00']);
        $this->order('EX-2', ['order_date' => '2026-12-03 10:00:00']);
        $this->order('EX-3', ['order_date' => '2026-12-02 10:00:00']);
        $this->order('EX-4', ['order_date' => '2026-12-04 10:00:00', 'order_status' => 'draft']);

        $this->assertSame(['EX-2', 'EX-3'], array_column($this->widgetOrders(['limit' => 2]), 'number'));
    }

    public function test_the_recent_orders_widget_is_hidden_from_a_user_who_cannot_see_orders(): void
    {
        $this->actingWithPermissions([]);
        $this->order('EX-1');

        $this->assertNull(app(RecentOrders::class)->component());
    }

    public function test_the_recent_orders_widget_links_to_the_listing_only_for_a_user_who_can_view_it(): void
    {
        $this->actingWithPermissions(['view alt-commerce']);
        $this->assertNull(app(RecentOrders::class)->component()->toArray()['props']['listingUrl']);

        $this->actingWithPermissions(['view alt-commerce', 'view orders entries']);
        $this->assertNotNull(app(RecentOrders::class)->component()->toArray()['props']['listingUrl']);
    }

    public function test_marking_an_order_as_refunded_says_no_money_is_sent(): void
    {
        $this->assertSame('Mark as refunded', UpdateOrderStatusToRefunded::title());
        $this->assertStringContainsString('does not send any money back', app(UpdateOrderStatusToRefunded::class)->warningText());
    }
}
