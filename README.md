# Alt Commerce

> Sell products from a Statamic site: baskets, coupons, tax, stock, orders and Stripe payments.

Alt Commerce adds products and orders to the control panel, and gives your own templates and controllers what they need for a basket and checkout. It is for developers building their own shop front: there are no ready-made shop, basket or checkout pages.

## Features

- Products with prices in more than one currency, tax rates and coupons
- Counted stock with a history, backorders and lead times
- Orders you can create and edit in the control panel, with notes and logs
- Card payments with Stripe, authorised first and charged once the order exists
- Order pipelines for the work that follows a sale
- A CSV export of the items sold

## What it does not do

- **Shop pages.** You build the product, basket and checkout pages. There is [an example to copy](#building-a-checkout).
- **Delivery rates.** There are no delivery settings in the control panel. An order has a delivery address and a delivery charge, and [a few lines of code](#delivery-charges) add your charge to the basket.
- **Refunds.** Marking an order as refunded changes its status only. Make the refund in Stripe.
- **Other gateways.** Stripe is the only gateway it is set up for.
- **Emails.** None are sent. Add your own to the [order pipeline](#order-pipeline).

## Requirements

- Statamic 6.35 or later
- PHP 8.3 or later with the `intl`, `curl`, `json` and `mbstring` extensions
- A database, for stock
- A Stripe account, to take card payments

Customers can be Statamic users or Eloquent users. Statamic's free edition allows one user, so customers as Statamic users need Statamic Pro.

## How to Install

Run the following commands from your project root:

``` bash
composer require alt-design/alt-commerce-statamic
php artisan migrate
```

This adds the products, orders and coupon collections. Any your site already has are left alone.

## Basic usage

1. Go to **Alt Commerce > Settings**, choose your supported and default currency and your country, and add a tax rule if you charge tax.
2. Go to **Collections > Products** and add a product with a price. Prices do not include tax, so choose its **Tax Rate** if it is taxed.
3. Go to **Collections > Orders** and create an order to try it out.

### Take card payments

Add your Stripe keys to `.env`:

``` env
STRIPE_KEY=
STRIPE_SECRET=
```

Then follow [Building a checkout](#building-a-checkout), which has the product page, basket, payment form and order history to copy into your site.

If your queue connection is not `sync`, you also need [a queue worker](#order-pipeline).

## Settings

Go to **Alt Commerce > Settings**. They are saved in `content/alt-commerce/settings.yaml`.

| Setting | Default | What it is for |
| --- | --- | --- |
| Trading Name | `Alt Commerce` | The name of your shop. Not used with Stripe |
| Supported Currencies | `GBP` | The currencies a product can have a price in |
| Default Currency | `GBP` | The currency a new basket starts in |
| Default Country | United Kingdom | The country a new basket starts in, which decides its tax |
| Tax Rules | none | The rates you can choose on a product |
| Start sequence | `00001` | The first order number |
| Prefix | `alt`, once you save the settings | Goes before each order number, such as `alt-00001` |

## Products, prices and tax

- Prices are entered in pounds, or the main unit of the currency, and do not include tax.
- Choose a **Tax Rate** on each product that is taxed. A product with none has no tax added.
- Give each tax rule one rate. Its country filter is the list of countries it applies to. Leave it empty for all countries.
- Tax follows the basket's country, not the billing address.
- In PHP and Antlers, amounts in a basket or an order are in hundredths, so 1000 is £10.00.

## Stock

Choose a **Stock Policy** on the product's Stock tab:

| Policy | What happens at zero |
| --- | --- |
| Untracked | Stock is not counted |
| Tracked | It stops selling |
| Backorder | It keeps selling and shows a lead time |

Adjust the level on the same tab, or from the command line with the product's slug or ID:

``` bash
php artisan alt-commerce:stock my-product 50
php artisan alt-commerce:stock my-product 50 --set --reason="Stock take"
```

The first adds 50. The second sets the level to 50.

## Dashboard widgets

| Widget | Shows |
| --- | --- |
| `recent_orders` | The latest orders, without drafts. Only for users with the Manage Alt Commerce permission |
| `low_stock` | Tracked products with 5 or fewer left |

Add them to `widgets` in `config/statamic/cp.php`:

``` php
'widgets' => [
    ['type' => 'recent_orders', 'width' => 50, 'limit' => 5],
    ['type' => 'low_stock', 'width' => 50],
],
```

## Building a checkout

This example takes an order from a logged in customer. Add your Stripe keys to `.env` first, as in [Take card payments](#take-card-payments).

### 1. Product page

Give the `products` collection a route and a template, in `content/collections/products.yaml`:

``` yaml
route: '/products/{slug}'
template: products/show
```

In `resources/views/products/show.antlers.html`:

``` antlers
<h1>{{ title }}</h1>

{{ stock }}
    {{ if purchasable }}
        <form method="POST" action="/basket">
            {{ csrf_field }}
            <input type="hidden" name="product" value="{{ id }}">
            <label for="quantity">Quantity</label>
            <input id="quantity" type="number" name="quantity" value="1" min="1">
            <button>Add to basket</button>
        </form>
    {{ else }}
        <p>Out of stock</p>
    {{ /if }}
{{ /stock }}
```

### 2. Routes

``` php
use App\Http\Controllers\CheckoutController;
use Illuminate\Support\Facades\Route;

Route::post('/basket', [CheckoutController::class, 'add']);

Route::middleware('auth')->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'show']);
    Route::post('/checkout', [CheckoutController::class, 'pay']);
    Route::statamic('/account', 'account');
});
```

The `auth` middleware sends visitors who are not logged in to a route named `login`. A new Statamic site does not have one, so add your login page.

### 3. Basket and checkout

``` php
namespace App\Http\Controllers;

use AltDesign\AltCommerce\Commerce\Basket\LineItem;
use AltDesign\AltCommerce\Commerce\Customer\Address;
use AltDesign\AltCommerce\Contracts\CustomerRepository;
use AltDesign\AltCommerce\Exceptions\OrderAlreadyPlacedException;
use AltDesign\AltCommerce\Exceptions\PaymentOutcomeUnknownException;
use AltDesign\AltCommerceStatamic\Facades\Basket;
use AltDesign\AltCommerceStatamic\Facades\Payment;
use AltDesign\AltCommerceStatamic\OrderProcessor\OrderProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Statamic\View\View;

class CheckoutController
{
    public function add(Request $request): RedirectResponse
    {
        $request->validate([
            'product' => ['required', 'string'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        Basket::context('default')->addToBasket($request->input('product'), $request->integer('quantity'));

        return redirect('/checkout');
    }

    public function show(): View|RedirectResponse
    {
        if (Basket::isEmpty()) {
            return redirect('/');
        }

        $payment = Payment::currency(Basket::currency())->authToken();

        return (new View)->template('checkout')->layout('layout')->with([
            'lines' => collect(Basket::lineItems())
                ->map(fn (LineItem $line) => ['name' => $line->productName, 'quantity' => $line->quantity])
                ->all(),
            'total' => number_format(Basket::total() / 100, 2),
            'payment' => $payment->id,
            'client_secret' => $payment->client_secret,
            'stripe_key' => config('alt-commerce.payment_gateways.available.stripe.public_key'),
        ]);
    }

    public function pay(Request $request, CustomerRepository $customers, OrderProcessor $processor): RedirectResponse
    {
        $request->validate([
            'payment' => ['required', 'string'],
            'name' => ['required', 'string'],
            'postcode' => ['required', 'string'],
        ]);

        if (Basket::isEmpty()) {
            return redirect('/account');
        }

        try {
            $order = Basket::context('default')->createOrder(
                customer: $customers->find(auth()->id()),
                billingAddress: new Address(
                    fullName: $request->input('name'),
                    countryCode: 'GB',
                    postalCode: $request->input('postcode'),
                ),
                additional: ['payment_method' => 'card'],
            );

            Basket::context('default')->attemptPayment($order, $request->input('payment'));
        } catch (PaymentOutcomeUnknownException|OrderAlreadyPlacedException $exception) {
            report($exception);

            return redirect('/account')->with('error', 'Please contact us before trying again.');
        } catch (\Throwable $exception) {
            report($exception);

            return redirect('/checkout')->with('error', 'Your payment was not taken. Please try again.');
        }

        Basket::context('default')->emptyBasket();
        $processor->process($order);

        return redirect('/account');
    }
}
```

The basket is empty once an order is placed, so a form sent again after that goes to the customer's orders. Without the `isEmpty()` check it would start a new order with nothing in it.

`PaymentOutcomeUnknownException` means it is not known whether the payment was taken. `OrderAlreadyPlacedException` means the order has been placed, paid or is being checked. Do not offer another payment for either. Check the payment in Stripe first.

The payment ID comes back from the browser, so the amount and currency are checked against the order before the card is charged.

A card that was authorised but not charged is released when Stripe's authorisation expires. Cancel the payment intent to release it sooner.

### 4. Payment form

Stripe confirms the card in the browser, then the form is sent. In `resources/views/checkout.antlers.html`:

``` antlers
<h1>Checkout</h1>

<p role="alert">{{ session:error }}</p>

<ul>
    {{ lines }}
        <li>{{ quantity }} x {{ name }}</li>
    {{ /lines }}
</ul>

<p>Total: £{{ total }}</p>

<form id="checkout" method="POST" action="/checkout">
    {{ csrf_field }}
    <input type="hidden" name="payment" value="{{ payment }}">
    <label for="name">Name</label>
    <input id="name" name="name" autocomplete="name" required>
    <label for="postcode">Postcode</label>
    <input id="postcode" name="postcode" autocomplete="postal-code" required>
    <div id="card"></div>
    <p id="card-error" role="alert"></p>
    <button id="pay">Pay</button>
</form>

<script src="https://js.stripe.com/v3/"></script>
<script>
    const stripe = Stripe('{{ stripe_key }}');
    const card = stripe.elements().create('card', { hidePostalCode: true });
    const form = document.getElementById('checkout');
    const pay = document.getElementById('pay');

    card.mount('#card');

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        pay.disabled = true;

        const { error } = await stripe.confirmCardPayment('{{ client_secret }}', { payment_method: { card } });

        if (error) {
            document.getElementById('card-error').textContent = error.message;
            pay.disabled = false;
            return;
        }

        form.submit();
    });
</script>
```

### 5. Customer's orders

In `resources/views/account.antlers.html`:

``` antlers
<p role="alert">{{ session:error }}</p>

{{ order:all }}
    <p>{{ order_number }}: {{ order_status }}, {{ price:format :currency="currency" :amount="total" }}</p>
{{ /order:all }}
```

The tag returns the whole order, including staff notes and payment details, so print only the fields a customer should see.

### 6. Coupons

Create a coupon in **Collections > Coupon Codes**, then apply it to the basket:

``` php
use AltDesign\AltCommerce\Exceptions\CouponNotValidException;

try {
    Basket::context('default')->applyCoupon($request->input('coupon'));
} catch (CouponNotValidException) {
    return redirect('/checkout')->with('error', 'That coupon cannot be used.');
}
```

## Delivery charges

There are no delivery rates in the control panel. To charge for delivery, add a step to the basket calculation. This one charges £5.00 an order, taxed like the first product in the basket:

``` php
namespace App\Commerce;

use AltDesign\AltCommerce\Commerce\Basket\Basket;
use AltDesign\AltCommerce\Commerce\Basket\DeliveryItem;

class AddDeliveryCharge
{
    public function handle(Basket $basket): void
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
}
```

Register it in the `boot` method of `app/Providers/AppServiceProvider.php`:

``` php
use AltDesign\AltCommerce\Commerce\Pipeline\RecalculateBasketPipeline;
use App\Commerce\AddDeliveryCharge;

RecalculateBasketPipeline::register(new AddDeliveryCharge);
```

- The step runs every time the basket changes, so clear `deliveryItems` first, as above.
- It runs before line totals are worked out. To base the charge on what is being spent, add up each item's `amount` times its `quantity`.
- `amount` does not include tax. Leave `taxRules` out for delivery with no tax.
- `Basket::deliveryTotal()` gives the charge, and it is included in `Basket::total()` and in the payment.
- It also runs for orders saved in the control panel, where there is no visitor's session to read a choice from.

To save a delivery address with the order, pass `shippingAddress` to `createOrder()`, in the same way as `billingAddress`.

## Customers

With Statamic users there is nothing to set up. With Eloquent users, set `auth.providers.users.model`, then add the contract and the trait to your model:

``` php
use AltDesign\AltCommerce\Contracts\Customer;
use AltDesign\AltCommerceStatamic\Concerns\EloquentCustomer;

class User extends Authenticatable implements Customer
{
    use EloquentCustomer;
}
```

To keep customers anywhere else, bind your own `AltDesign\AltCommerce\Contracts\CustomerRepository`.

## Tags

| Tag | What it does |
| --- | --- |
| `{{ order:all }}` | Lists the logged in customer's orders, newest first. Takes `status`, `order_number` and `limit`. Lists nothing when nobody is logged in |
| `{{ stock }}` | Gives `purchasable`, `available`, `level`, `tracked` and `show_lead_time` for the product on the page |
| `{{ price:format }}` | Formats an `amount`. Pass a `currency` select field, such as the one on an order, not a plain code |

## Configuration

Publish the config file to change the payment gateway, where baskets are kept or the order pipeline:

``` bash
php artisan vendor:publish --tag=alt-commerce-config
```

Stripe takes payments in GBP. For other currencies, add them to `payment_gateways.available.stripe.currency`, and to Supported Currencies in the settings.

## Order pipeline

`OrderProcessor::process()` runs the stages in `order-pipelines`. The first runs straight away. The next two use your default queue connection, on the queues `process-order` and `complete-order`. If that connection is not `sync`, run a worker for them:

``` bash
php artisan queue:work --queue=process-order,complete-order,default
```

Add your own tasks, such as emails, to a stage in the published configuration.

## Permissions

Users need **Manage Alt Commerce** to open and change the settings, orders, stock and reports. Super users have it already. The collections also follow Statamic's own collection permissions.

## How payments are checked

Alt Commerce does not use webhooks. It asks Stripe about the payment directly, from your server, so nothing sent by the browser decides whether an order is paid.

1. The payment is created with the basket's total and currency. The customer's card is authorised, not charged.
2. When the order is placed, the payment is fetched from Stripe. It is refused if its amount or currency does not match the order, or if it has already been charged.
3. The attempt is saved on the order, then Stripe is asked to charge the card.
4. The order records what Stripe answers.

| If | Then |
| --- | --- |
| The card is declined | Nothing is charged and the customer can try again |
| The form is sent again while the first is being dealt with | It is refused with `OrderAlreadyPlacedException`, and the card is not charged again |
| The form is sent again after the order is placed | The basket is empty, so there is nothing to pay for |
| Stripe does not answer | The payment is fetched again to see whether it was charged. If that fails too, `PaymentOutcomeUnknownException` is thrown and the order cannot be paid again. Check the payment in Stripe |

Changes made later in Stripe, such as a refund or a dispute, do not update the order. Deal with those in Stripe, then change the order's status.

## Where data is kept

| Data | Where |
| --- | --- |
| Orders, with the customer's ID, name, email address, phone numbers and addresses, staff notes and logs, and the Stripe payment | Entries in the `orders` collection |
| Coupon redemptions, with the customer's ID and email address, and the order's ID | Entries in the `coupon_redemptions` collection |
| Stock levels | The `stock_levels` table |
| Stock history, with the order's ID, any note, and the ID of whoever was logged in, a customer or a member of staff | The `stock_movements` table |
| Settings | `content/alt-commerce/settings.yaml` |
| The last order number | `alt-commerce/cache.json` on your default disk |
| Baskets | The visitor's session |

Any other details your checkout passes when it creates an order are saved with it.

Orders and redemptions are files in `content` unless you use the Eloquent driver. If you commit `content` to git, keep the `orders` and `coupon_redemptions` folders out of it.

## External services

Nothing is sent to Alt Design.

| Service | When | What is sent |
| --- | --- | --- |
| Stripe | A payment is created, checked or taken | The basket's total and currency. If your checkout passes them, a description and the customer's email address, name, phone number and delivery address |
| Stripe.js | Your checkout page loads it, as the example above does | What Stripe collects from the visitor's browser. See [Stripe's privacy policy](https://stripe.com/privacy) |

## Versions

Alt Commerce is used on live shops, and is not at 1.0 yet. Until then a minor version, such as 0.5, can include breaking changes. Composer's `^0.4` stays on 0.4, and the changelog has upgrade notes for each version that needs them. Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## Testing

``` bash
composer install
./vendor/bin/phpunit
```

## Questions etc

Drop us a big shout-out if you have any questions, comments, or concerns. We're always looking to improve our addons, so if you have any feature requests, we'd love to hear them.

Bug reports and support requests go to [GitHub issues](https://github.com/alt-design/alt-commerce-statamic/issues), or email support@alt-design.net.

### Starter Kits
- [Alt Starter Kit](https://statamic.com/starter-kits/alt-design/alt-starter-kit)

### Addons
- [Alt Admin Bar Addon](https://github.com/alt-design/Alt-Admin-Bar-Addon)
- [Alt AI Addon](https://github.com/alt-design/Alt-AI-Addon)
- [Alt Akismet Addon](https://github.com/alt-design/Alt-Akismet-Addon)
- [Alt Commerce Addon](https://github.com/alt-design/alt-commerce-statamic)
- [Alt Cookies Addon](https://github.com/alt-design/Alt-Cookies-Addon)
- [Alt Google 2FA Addon](https://github.com/alt-design/Alt-Google-2fa-Addon)
- [Alt Google Maps Addon](https://github.com/alt-design/Alt-google-maps-addon)
- [Alt Inbound Addon](https://github.com/alt-design/Alt-Inbound-Addon)
- [Alt Live Editor Addon](https://github.com/alt-design/Alt-Live-Editor-Addon)
- [Alt Password Protect Addon](https://github.com/alt-design/Alt-Password-Protect-Addon)
- [Alt Redirect Addon](https://github.com/alt-design/Alt-Redirect-Addon)
- [Alt SEO Addon](https://github.com/alt-design/Alt-SEO-Addon)
- [Alt Sitemap Addon](https://github.com/alt-design/Alt-Sitemap-Addon)
- [Alt Tabs Addon](https://github.com/alt-design/Alt-Tabs-Addon)
- [RiffRaff Addon](https://github.com/alt-design/Alt-RiffRaff-Addon)

## Licence

MIT, copyright Alt Design Ltd. See [LICENSE](LICENSE).

## Postcardware

Send us a postcard from your hometown if you like this addon. We love getting mail from other cool peeps!

Alt Design  
St Helens House  
Derby  
DE1 3EE  
UK
