<?php

namespace AltDesign\AltCommerceStatamic;

use AltDesign\AltCommerce\Commerce\Basket\BasketBroker;
use AltDesign\AltCommerce\Commerce\Basket\BasketManager;
use AltDesign\AltCommerce\Commerce\Payment\GatewayBroker;
use AltDesign\AltCommerce\Commerce\Pipeline\ValidateCouponPipeline;
use AltDesign\AltCommerce\Contracts\CouponRepository;
use AltDesign\AltCommerce\Contracts\CustomerRepository;
use AltDesign\AltCommerce\Contracts\OrderFactory;
use AltDesign\AltCommerce\Contracts\OrderRepository;
use AltDesign\AltCommerce\Contracts\ProductRepository;
use AltDesign\AltCommerce\Contracts\Resolver;
use AltDesign\AltCommerce\Contracts\Settings;
use AltDesign\AltCommerce\Contracts\StockRepository;
use AltDesign\AltCommerce\Contracts\VisitorLocator;
use AltDesign\AltCommerce\Enum\StockPolicy;
use AltDesign\AltCommerce\Services\PriceCalculatorService\Service as PriceCalculatorService;
use AltDesign\AltCommerceStatamic\Commerce\Coupon\StatamicCouponRepository;
use AltDesign\AltCommerceStatamic\Commerce\Coupon\ValidateCustomerRedemptionLimit;
use AltDesign\AltCommerceStatamic\Commerce\Coupon\ValidateRedemptionLimit;
use AltDesign\AltCommerceStatamic\Commerce\Customer\StatamicCustomerRepository;
use AltDesign\AltCommerceStatamic\Commerce\Order\StatamicOrderFactory;
use AltDesign\AltCommerceStatamic\Commerce\Order\StatamicOrderRepository;
use AltDesign\AltCommerceStatamic\Commerce\Product\ProductFactory;
use AltDesign\AltCommerceStatamic\Commerce\Product\ProductQueryBuilder;
use AltDesign\AltCommerceStatamic\Commerce\Product\StatamicProductRepository;
use AltDesign\AltCommerceStatamic\Commerce\Stock\StatamicStockRepository;
use AltDesign\AltCommerceStatamic\Console\AdjustStock;
use AltDesign\AltCommerceStatamic\Contracts\CurrencyConvertor;
use AltDesign\AltCommerceStatamic\Contracts\OrderTransformer;
use AltDesign\AltCommerceStatamic\CP\Actions\AddOrderNote;
use AltDesign\AltCommerceStatamic\CP\Actions\AdjustStock as AdjustStockAction;
use AltDesign\AltCommerceStatamic\CP\Actions\DeleteOrderNote;
use AltDesign\AltCommerceStatamic\CP\Actions\UpdateOrderStatus;
use AltDesign\AltCommerceStatamic\CP\Actions\UpdateOrderStatusToRefunded;
use AltDesign\AltCommerceStatamic\Fieldtypes\MultiCurrencyPricing;
use AltDesign\AltCommerceStatamic\Fieldtypes\OrderStatus as OrderStatusFieldtype;
use AltDesign\AltCommerceStatamic\Fieldtypes\Stock as StockFieldtype;
use AltDesign\AltCommerceStatamic\Fieldtypes\TaxRateSelector;
use AltDesign\AltCommerceStatamic\Tags\Order;
use AltDesign\AltCommerceStatamic\Tags\Price;
use AltDesign\AltCommerceStatamic\Tags\Stock;
use AltDesign\AltCommerceStatamic\Transformers\BaseOrderTransformer;
use AltDesign\AltCommerceStatamic\Widgets\LowStock;
use AltDesign\AltCommerceStatamic\Widgets\RecentOrders;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\CP\Navigation\Nav as Navigation;
use Statamic\Facades\Collection;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Permission;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Stache\Stache;
use Statamic\Statamic;

class ServiceProvider extends AddonServiceProvider
{
    protected $viewNamespace = 'alt-commerce';

    protected $routes = [
        'cp' => __DIR__.'/../routes/cp.php',
    ];

    protected $tags = [
        Price::class,
        Order::class,
        Stock::class,
    ];

    protected $fieldtypes = [
        MultiCurrencyPricing::class,
        TaxRateSelector::class,
        StockFieldtype::class,
        OrderStatusFieldtype::class,
    ];

    protected $widgets = [
        LowStock::class,
        RecentOrders::class,
    ];

    protected $vite = [
        'input' => [
            'resources/js/addon.js',
            'resources/css/addon.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Each collection handle, and the handle of the blueprint that comes with it.
     *
     * @var array<string, string>
     */
    protected array $collectionsToPublish = [
        'coupon_codes' => 'coupon_code',
        'coupon_redemptions' => 'coupon_redemption',
        'orders' => 'order',
        'products' => 'product',
    ];

    public function register(): void
    {
        $this->app->singleton(Settings::class, Support\Settings::class);
        $this->app->bind(CustomerRepository::class, StatamicCustomerRepository::class);
        $this->app->bind(CouponRepository::class, StatamicCouponRepository::class);
        $this->app->bind(ProductRepository::class, StatamicProductRepository::class);
        $this->app->bind(StockRepository::class, StatamicStockRepository::class);
        $this->app->bind(OrderRepository::class, StatamicOrderRepository::class);
        $this->app->bind(OrderFactory::class, StatamicOrderFactory::class);
        $this->app->bind(OrderTransformer::class, BaseOrderTransformer::class);
        $this->app->bind(CurrencyConvertor::class, Support\CurrencyConvertor::class);
        $this->app->bind(VisitorLocator::class, Support\VisitorLocator::class);

        $this->app->singleton(BasketManager::class);
        $this->app->singleton(PriceCalculatorService::class, fn ($app) => new PriceCalculatorService(
            $app->make(Settings::class)->defaultTaxRate()
        )
        );

        $this->app->bind(Resolver::class, fn () => new class implements Resolver
        {
            public function resolve(string $abstract, array $with = []): mixed
            {
                return app()->makeWith($abstract, $with);
            }
        });

        $this->app->singleton(GatewayBroker::class, function () {
            return new GatewayBroker(app(Resolver::class), config('alt-commerce.payment_gateways'));
        });

        $this->app->singleton(BasketBroker::class, function () {
            return new BasketBroker(app(Resolver::class), config('alt-commerce.baskets'));
        });

        $this->app->bind(ProductQueryBuilder::class, fn ($app) => new ProductQueryBuilder(
            store: $this->app->make(Stache::class)->store('entries'),
            factory: $app->make(ProductFactory::class)
        )
        );

        ValidateCouponPipeline::register(
            new ValidateRedemptionLimit,
            new ValidateCustomerRedemptionLimit,
        );
    }

    public function bootAddon(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->commands([
            AdjustStock::class,
        ]);

        // Fills the "Stock" column on the products listing with the live level.
        Collection::computed('products', 'stock_level', function ($entry) {
            $policy = StockPolicy::tryFrom((string) $entry->value('stock_policy'));

            if (! $policy || $policy === StockPolicy::UNTRACKED) {
                return '—';
            }

            return app(StockRepository::class)->available($entry->id()) ?? 0;
        });

        // Lead time is a number + unit group; this computed value renders the
        // display phrase (e.g. "7 days", "1 week"). It must NOT reuse the
        // `lead_time` handle — the Group fieldtype would try to augment the
        // computed string and fatal.
        Collection::computed('products', 'lead_time_label', function ($entry) {
            $lead = $entry->get('lead_time');
            $amount = (int) ($lead['value'] ?? 0);

            if ($amount < 1) {
                return null;
            }

            $unit = (string) ($lead['unit'] ?? 'days');

            return $amount.' '.($amount === 1 ? Str::singular($unit) : $unit);
        });

        // Statamic 6 drops nav items gated on unregistered permissions,
        // even for super users, so the permission must be registered.
        Permission::extend(function () {
            Permission::register('view alt-commerce')->label('Manage Alt Commerce');
        });

        Nav::extend($this->addToMenu(...));

        AddOrderNote::register();
        DeleteOrderNote::register();
        UpdateOrderStatusToRefunded::register();
        UpdateOrderStatus::register();
        AdjustStockAction::register();

        Statamic::afterInstalled(fn () => $this->publishCollections());
    }

    public function addToMenu(Navigation $nav): void
    {
        $this->addCollectionToMenu($nav, 'Orders', 'orders', 'shopping-cart');
        $this->addCollectionToMenu($nav, 'Products', 'products', 'package-box-crate');
        $this->addCollectionToMenu($nav, 'Coupons', 'coupon_codes', 'shopping-store-discount-percent');

        $nav->create('Reports')
            ->section('Alt Commerce')
            ->route('alt-commerce::reports.index')
            ->can('view alt-commerce')
            ->icon('money-graph-bar-increase');

        $nav->create('Settings')
            ->section('Alt Commerce')
            ->route('alt-commerce.settings.index')
            ->can('view alt-commerce')
            ->icon('cog');
    }

    protected function addCollectionToMenu(Navigation $nav, string $title, string $handle, string $icon): void
    {
        $collection = Collection::findByHandle($handle);

        if (! $collection) {
            return;
        }

        $nav->create($title)
            ->section('Alt Commerce')
            ->url($collection->showUrl())
            ->can('view', $collection)
            ->icon($icon);
    }

    /**
     * Gives a site the collections it does not have yet. A collection that already
     * has its own file or blueprints is left as it is.
     */
    public function publishCollections(): void
    {
        $resources = __DIR__.'/../resources';

        foreach ($this->collectionsToPublish as $collection => $blueprint) {
            $collectionFile = base_path("content/collections/{$collection}.yaml");
            $blueprints = base_path("resources/blueprints/collections/{$collection}");

            if (File::exists($collectionFile) || File::isDirectory($blueprints)) {
                continue;
            }

            File::ensureDirectoryExists(dirname($collectionFile));
            File::ensureDirectoryExists($blueprints);
            File::copy("{$resources}/collections/{$collection}.yaml", $collectionFile);
            File::copy("{$resources}/blueprints/{$blueprint}.yaml", "{$blueprints}/{$blueprint}.yaml");
        }
    }
}
