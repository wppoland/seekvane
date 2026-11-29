<?php
/**
 * Integration check for the order search. Creates its own products, coupon and orders in the active order
 * datastore, runs the search the way the admin order list does, prints PASS/FAIL per term, exits 1 on a failure.
 *
 * Run in a throwaway wp-env, once with HPOS on and once with it off:
 *   npx @wordpress/env run cli wp eval-file wp-content/plugins/seekvane/tests/integration/search-check.php
 * With the plugin inactive it prints what WooCommerce core finds on its own (no exit code).
 *
 * existing-checked: plogins-plugins/coverwick/tests/integration/cart-check.php - same shape, other plugin.
 *
 * @package Seekvane
 */

use Automattic\WooCommerce\Utilities\OrderUtil;

defined('ABSPATH') || exit;

$seekvane_hpos   = OrderUtil::custom_orders_table_usage_is_enabled();
$seekvane_active = class_exists('Seekvane\\Search');
if ($seekvane_active && ! has_filter('woocommerce_shop_order_search_results', ['Seekvane\\Search', 'legacyResults'])) {
    Seekvane\Search::register('seekvane/seekvane.php'); // The plugin boots in wp-admin only; WP-CLI is not.
}

$seekvane_product = static function (string $sku, string $name): WC_Product_Simple {
    $id = wc_get_product_id_by_sku($sku);
    if ($id > 0) {
        return wc_get_product($id);
    }
    $p = new WC_Product_Simple();
    $p->set_name($name);
    $p->set_sku($sku);
    $p->set_regular_price('41.15');
    $p->save();
    return $p;
};

$red = $seekvane_product('SV-RED-01', 'Seekvane red mug');

$tee_id = wc_get_product_id_by_sku('SV-TEE');
if ($tee_id > 0) {
    $tee = wc_get_product($tee_id);
} else {
    $attr = new WC_Product_Attribute();
    $attr->set_name('Size');
    $attr->set_options(['M', 'L']);
    $attr->set_visible(true);
    $attr->set_variation(true);
    $tee = new WC_Product_Variable();
    $tee->set_name('Seekvane tee');
    $tee->set_sku('SV-TEE');
    $tee->set_attributes([$attr]);
    $tee->save();
    $v = new WC_Product_Variation();
    $v->set_parent_id($tee->get_id());
    $v->set_attributes(['size' => 'L']);
    $v->set_sku('SV-TEE-L');
    $v->set_regular_price('25.00');
    $v->save();
}
$tee_l = wc_get_product(wc_get_product_id_by_sku('SV-TEE-L'));

if (! wc_get_coupon_id_by_code('svwinter')) {
    $c = new WC_Coupon();
    $c->set_code('svwinter');
    $c->set_amount(5);
    $c->set_discount_type('fixed_cart');
    $c->save();
}

$seekvane_order = static function (array $address, WC_Product $product, ?string $coupon = null): WC_Order {
    $o = wc_create_order();
    $o->add_product($product, 1);
    $o->set_address($address, 'billing');
    if (isset($address['shipping_phone'])) {
        $o->set_shipping_phone($address['shipping_phone']);
    }
    if ($coupon !== null) {
        $o->apply_coupon($coupon);
    }
    $o->calculate_totals();
    $o->set_status('processing');
    $o->save();
    return $o;
};

$o1 = $seekvane_order(['first_name' => 'Ola', 'last_name' => 'Nowak', 'email' => 'ola@example.com', 'phone' => '+48 600 100 200'], $red, 'svwinter');
$o2 = $seekvane_order(['first_name' => 'Jan', 'last_name' => 'Kowal', 'email' => 'jan@example.com', 'phone' => '501-202-303'], $tee_l);
$o3 = $seekvane_order(['first_name' => 'Ewa', 'last_name' => 'Lis', 'email' => 'ewa@example.com', 'phone' => '', 'shipping_phone' => '(0048) 601 300 400'], $red);
$o3->set_total('123.45');
$o3->save();

$search = static function (string $term) use ($seekvane_hpos): array {
    if (! $seekvane_hpos) {
        return wc_order_search($term); // What the posts screen calls.
    }
    // What ListTable::prepare_items() does on the wc-orders screen.
    $args = (array) apply_filters(
        'woocommerce_order_list_table_prepare_items_query_args',
        ['limit' => -1, 'type' => 'shop_order', 's' => $term, 'search_filter' => 'all', 'return' => 'ids']
    );
    return array_map('intval', wc_get_orders($args));
};

// term => [order that must be found, order that must not be found or 0].
$cases = [
    'SV-RED-01 (simple SKU)'          => ['SV-RED-01', $o1->get_id(), $o2->get_id()],
    'SV-TEE-L (variation SKU)'        => ['SV-TEE-L', $o2->get_id(), $o1->get_id()],
    '600100200 vs +48 600 100 200'    => ['600100200', $o1->get_id(), $o2->get_id()],
    '+48 501 202 303 vs 501-202-303'  => ['+48 501 202 303', $o2->get_id(), $o1->get_id()],
    '0048601300400 vs shipping phone' => ['0048601300400', $o3->get_id(), $o1->get_id()],
    '123.45 (total)'                  => ['123.45', $o3->get_id(), $o1->get_id()],
    '123,45 (total, comma)'           => ['123,45', $o3->get_id(), 0],
    '123.4 (other total)'             => ['123.4', 0, $o3->get_id()],
    'svwinter (coupon, core)'         => ['svwinter', $o1->get_id(), $o2->get_id()],
    'Kowal (name, core)'              => ['Kowal', $o2->get_id(), $o1->get_id()],
    'order id (core)'                 => [(string) $o2->get_id(), $o2->get_id(), $o1->get_id()],
];

printf("Mode: %s, plugin %s\n", $seekvane_hpos ? 'HPOS' : 'posts', $seekvane_active ? 'active' : 'inactive');
$failed = 0;
foreach ($cases as $label => [$term, $must, $mustNot]) {
    $ids = $search($term);
    $ok  = ($must === 0 || in_array($must, $ids, true)) && ($mustNot === 0 || ! in_array($mustNot, $ids, true));
    if (! $ok) {
        ++$failed;
    }
    printf("%s  %-34s found %d order(s)\n", $ok ? 'PASS' : 'FAIL', $label, count($ids));
}

if ($seekvane_active && $failed > 0) {
    exit(1);
}
