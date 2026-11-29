# Seekvane

- **Plugin page:** https://plogins.com/seekvane/
- **Documentation:** https://plogins.com/seekvane/docs/

WooCommerce admin order search by product SKU, phone number in any format and exact order total.
No settings, no stored data.

- Posts screen: `woocommerce_shop_order_search_results` merges our order ids into core's.
- HPOS screen: core's "All" filter runs a fixed list of core keys and never calls custom search filters, so
  `woocommerce_orders_table_query_clauses` splices `OR id IN (...)` into core's own search group, found by exact
  string match. If core changes that SQL the splice is skipped and core's search runs unchanged.
  Only the order list query is touched (`woocommerce_order_list_table_prepare_items_query_args` marks it).
- Lookups (`src/Search.php::orderIds`): SKU via `wc_get_product_id_by_sku` then line item meta; phone digits
  (last 9) against `wc_order_addresses.phone` or `_billing_phone`/`_shipping_phone`; total against
  `wc_orders.total_amount` or `_order_total`. Each is gated on the term's shape and capped at 200 rows.

## Develop

```
composer install
composer cs        # PHPCS
composer analyse   # PHPStan
composer test      # php tests/matcher-check.php, term parsing
```

Search check inside wp-env (run with HPOS on and off):
`npx @wordpress/env run cli wp eval-file wp-content/plugins/seekvane/tests/integration/search-check.php`
