<?php

namespace AltDesign\AltCommerceStatamic\Tests\Feature;

use AltDesign\AltCommerce\Commerce\Basket\Basket as BasketData;
use AltDesign\AltCommerce\Commerce\Basket\DeliveryItem;
use AltDesign\AltCommerce\Commerce\Pipeline\RecalculateBasketPipeline;
use AltDesign\AltCommerce\Contracts\CustomerRepository;
use AltDesign\AltCommerceStatamic\Facades\Basket;
use AltDesign\AltCommerceStatamic\ServiceProvider;
use Illuminate\Support\Facades\Storage;
use ReflectionProperty;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

class DeliveryChargeTest extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('auth.providers.users', ['driver' => 'statamic']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        $this->artisan('migrate');
        Collection::make('orders')->save();
        Collection::make('products')->save();
        Entry::make()->collection('products')->id('product-1')->slug('widget')->data([
            'title' => 'Widget',
            'pricing' => [['currency' => 'GBP', 'amount' => 10]],
        ])->save();

        $this->forgetBasketStages();
        RecalculateBasketPipeline::register(new class
        {
            public function handle(BasketData $basket): void
            {
                $basket->deliveryItems = [];

                if ($basket->lineItems === []) {
                    return;
                }

                $basket->deliveryItems[] = new DeliveryItem(
                    name: 'Delivery',
                    amount: 500,
                    taxRules: collect($basket->lineItems)->first()->taxRules,
                );
            }
        });
    }

    protected function tearDown(): void
    {
        $this->forgetBasketStages();

        parent::tearDown();
    }

    public function test_a_delivery_charge_is_added_once_to_the_basket_and_the_order(): void
    {
        $customer = tap(User::make()->email('sam@example.com')->data(['name' => 'Sam Example']))->save();

        Basket::addToBasket('product-1', 1);
        Basket::updateBasketQuantity('product-1', 2);

        $this->assertSame(500, Basket::deliveryTotal());
        $this->assertSame(2500, Basket::total());

        $order = Basket::context('default')->createOrder(
            customer: app(CustomerRepository::class)->find($customer->id()),
        );

        $entry = Entry::find($order->id);
        $this->assertSame(500, $entry->get('delivery_total'));
        $this->assertSame(2500, $entry->get('total'));
    }

    public function test_an_empty_basket_has_no_delivery_charge(): void
    {
        Basket::addToBasket('product-1', 1);
        Basket::removeFromBasket(collect(Basket::lineItems())->first()->id);

        $this->assertSame(0, Basket::deliveryTotal());
        $this->assertSame(0, Basket::total());
    }

    public function test_the_order_screen_is_given_the_delivery_charge(): void
    {
        $this->actingAs(tap(User::make()->email('admin@example.com')->makeSuper())->save());

        $this->getJson('/cp/alt-commerce/basket-lookup?'.http_build_query([
            'currency' => 'GBP',
            'items' => [['type' => 'line_item', 'product' => ['product-1'], 'quantity' => 1, 'price' => '10.00', 'tax_auto' => true]],
        ]))
            ->assertOk()
            ->assertJsonPath('deliveryTotal', '5.00')
            ->assertJsonPath('total', '15.00');
    }

    protected function forgetBasketStages(): void
    {
        (new ReflectionProperty(RecalculateBasketPipeline::class, 'stages'))->setValue(null, []);
    }
}
