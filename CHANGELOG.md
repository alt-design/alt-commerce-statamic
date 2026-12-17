# Changelog

All notable changes to this project are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project follows [Semantic Versioning](https://semver.org/). Before 1.0, a minor version can include breaking changes.

## [0.4.0] - 2026-12-17

### Added

- A `recent_orders` dashboard widget.
- The stock history shows the date of each movement. Users with the Manage Alt Commerce permission also see which order it came from.

### Changed

- Orders, products, coupons, reports and settings are together under Alt Commerce in the control panel menu. Settings was under Settings > Alt Commerce. If you have customised the menu, check it after updating.
- The order screen shows the order status as a coloured badge, as the orders list does.
- Totals in the orders list show their currency.
- "Set to Refunded" is now "Mark as refunded", and says that it does not send any money back.
- The low stock widget uses the standard Statamic widget style.

## [0.3.1] - 2026-12-17

### Changed

- A reorganised README, which now also covers settings, tax, coupons, delivery charges, how payments are checked and all the customer data that is stored.
- The README says what Alt Commerce does not do, and what to expect from versions before 1.0.
- On new installs the orders list shows the order status, customer, date and total. An existing site keeps its own orders blueprint: set `listable: true` on those fields to match.
- The order, settings and reports screens use the standard Statamic page heading.

### Removed

- Unfinished order, customer and product pages at `alt-commerce/orders`, `alt-commerce/customers` and `alt-commerce/products` in the control panel. Nothing linked to them. Use the collections.

### Fixed

- The documentation said amounts are in the smallest unit of the currency. They are in hundredths.
- The example checkout told a customer who sent the form again after paying that their payment was not taken, and left an empty draft order. If you copied it, add the `Basket::isEmpty()` check to `pay()`.
- The order screen left the delivery charge unchanged when the items were edited, although the total included it.
- Creating an order in the control panel went to a page that does not exist when the control panel is not at `/cp`.
- The report dates and the stock adjustment fields had no name for screen readers.
- The order screen showed an empty Actions menu on a new order.

## [0.3.0] - 2026-11-25

### Added

- The `orders` and `products` collections and their blueprints, added on install when a site has none.
- Customers can be Statamic users, as well as Eloquent users.
- MIT licence, documentation and this changelog.

### Changed

- Stripe is the gateway in the default configuration, in place of Braintree.
- The permission is now labelled Manage Alt Commerce. Its handle, `view alt-commerce`, is the same.
- The customer lookup in the control panel returns the ID, name and email address only.
- Statamic 6.35 or later is required.

### Fixed

- Saving an order in the control panel no longer clears the billing name and postcode.
- Order numbers can be made before the settings are saved.
- A product with no price no longer causes an error when it is saved.
- The Default Country setting is used for new baskets. It was saved but not read, so baskets started in GB.
- The first order takes the start sequence. It was one higher.
- An order number already in use is skipped, so an earlier order is not saved over when the counter is lost.
- The link to a live Braintree payment uses https.

### Upgrading

- Check Default Country in the settings. If it is not the United Kingdom, new baskets now start in the country you chose, which can change the tax on them.
- If you use Braintree and have not published `config/alt-commerce.php`, publish it and add your Braintree settings before you update.
- If `ALT_COMMERCE_ENABLED_PAYMENT_GATEWAYS` is not set, `stripe` is now enabled, and `STRIPE_KEY` and `STRIPE_SECRET` are needed to take a payment.

## [0.2.1] - 2026-11-24

### Changed

- The order page shows notes and logs in one list, newest first.

### Fixed

- The Delete button on notes, which did nothing in 0.2.0.

### Upgrading

- The control panel assets have changed. Commit them if your site keeps `public/vendor/alt-commerce-statamic` in git.

## [0.2.0] - 2026-11-24

### Changed

- Requires `alt-design/alt-commerce` 0.2.
- Order data and the control panel screens need the `view alt-commerce` permission.
- `{{ order:all }}` lists the logged in customer's own orders, and nothing when nobody is logged in.
- The order pipeline uses the site's default queue connection, on the queues `process-order` and `complete-order`.
- Notes and logs are shown as text.

### Upgrading

- Your checkout needs to handle two new exceptions. See the [core 0.2.0 notes](https://github.com/alt-design/alt-commerce/releases/tag/v0.2.0).
- Make sure a worker handles both queues.

## [0.1.0-alpha] to [0.1.6-alpha] - 2026-08-07 to 2026-10-05

### Added

- Statamic 6 support and stock management.
- Minimum spend, excluded products and optional included products on coupons.
- Order status in the export.
- A warning before leaving the editor with an unapplied stock adjustment.

### Changed

- Pending orders are shown as "Pending payment".
- The coupon files are published only when a site has none.

### Fixed

- Prices are rounded to the nearest penny.
