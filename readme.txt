=== Seekvane - Order Search by SKU and Phone for WooCommerce ===
Contributors: motylanogha
Tags: woocommerce, orders, order search, sku, phone
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find orders in the admin order list by product SKU, phone number in any format and exact order total.

== Description ==

Seekvane adds three ways to find an order to the search box on the WooCommerce orders screen. There is nothing to set up: type in the usual search box and press Search orders.

= What it adds =

* **Product SKU.** Type a SKU and get the orders that contain that product. A variation SKU finds the orders with that variation; the parent SKU finds every order with the product. The SKU must match exactly (letter case does not matter).
* **Phone number in any format.** "+48 600 100 200", "0048 600-100-200" and "600100200" all find the same orders. Spaces, dashes, dots, slashes, brackets and the plus sign are ignored, and the last nine digits are compared, so a country code on one side only still matches. Billing and shipping phone are both searched. At least seven digits are needed.
* **Exact order total.** "123.45" or "123,45" finds the orders whose total is exactly 123.45. A whole number such as "120" also matches a total of 120.00.

= What WooCommerce already searches (checked in WooCommerce 11.3.1) =

Seekvane does not repeat these, the results are added to what WooCommerce finds itself:

* order number (order ID),
* customer name, company, address, city, postcode, country and email,
* phone number, but only when typed exactly as it was saved, with the same spaces and prefix,
* product names in the order,
* coupon codes, shipping and fee names, because WooCommerce searches the names of every line in an order, coupon lines included,
* on the HPOS orders screen also the payment transaction ID.

= Where it works =

* The HPOS orders screen (WooCommerce, Orders, with High-Performance Order Storage on), when the filter next to the search box is "All". Picking a single filter such as "Customers" or "Products" keeps the WooCommerce behaviour of searching only that field.
* The classic orders screen (orders stored as posts), which has no filter.

= Performance =

Each of the three lookups returns at most 200 orders, newest first, and runs only when the term can be one: a phone lookup only for a term of digits and phone punctuation, a total lookup only for an amount. The SKU is resolved to one product through the WooCommerce product lookup table first, so an unknown SKU costs one indexed query.

Reporting a security issue: email security@wppoland.com, and under our [coordinated disclosure policy](https://plogins.com/security/) we acknowledge reports within 72 hours, assess within 5 working days, and aim to patch or withdraw a confirmed critical issue within 7 days. Security updates are provided for 5 years from the release of each major version.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/seekvane`, or install it from Plugins, Add New.
2. Activate it. WooCommerce must be active.
3. Go to WooCommerce, Orders, and search by SKU, phone or total.

== Frequently Asked Questions ==

= Does it require WooCommerce? =

Yes, 8.9 or newer.

= Does it find orders of a deleted product by SKU? =

No. The SKU is looked up on existing products, so orders of a product that no longer exists are found by the product name instead, which WooCommerce searches already.

= Can I search by part of a SKU? =

No, the SKU must match exactly. Searching by part of a product name works through WooCommerce itself.

= Why does a short number find no phone? =

A phone search needs at least seven digits, so order numbers and small amounts do not trigger it.

= Is there a settings page? =

No. The Plugins screen has a "Search orders" link to the orders screen.

== Screenshots ==

1. The orders screen finds an order saved as "+48 600 100 200" and one saved as "600100200" when you search for 600100200.
2. Searching a product SKU lists every order that contains that product.
3. Searching "54,00" finds the order with exactly that total.

== Privacy ==

Seekvane stores nothing, sets no cookies and sends nothing off-site; it only adds matches to the admin order search by reading existing order data.

Full details: [plogins.com/seekvane/privacy/](https://plogins.com/seekvane/privacy/)

== Changelog ==

= 0.1.2 =
* Packaging: local session notes and agent config are excluded from the plugin zip.

= 0.1.1 =
* Developer: filter `seekvane/order_ids` (ids found for a term, and the term) so another plugin can add matches to the same search.

= 0.1.0 =
* Order search by product SKU, phone number in any format and exact order total, on the HPOS and the classic orders screen.
