<?php
/**
 * Adds SKU, normalised phone and exact total matches to the admin order search, on HPOS and on the posts screen.
 *
 * existing-checked: woocommerce OrdersTableSearchQuery - its "All" filter is a fixed list of core keys, so custom
 * search filters never run there; the OR has to be spliced into core's own search group.
 *
 * @package Seekvane
 */

declare(strict_types=1);

namespace Seekvane;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableQuery;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableSearchQuery;
use Automattic\WooCommerce\Utilities\OrderUtil;

defined('ABSPATH') || exit;

final class Search
{
    /** Each lookup returns at most this many orders. */
    private const LIMIT = 200;

    /** The term of the admin list search in this request, set only when the filter is "All". */
    private static string $listTerm = '';

    public static function register(string $basename): void
    {
        add_filter('woocommerce_shop_order_search_results', [self::class, 'legacyResults'], 10, 2);
        add_filter('woocommerce_order_list_table_prepare_items_query_args', [self::class, 'markListSearch']);
        add_filter('woocommerce_orders_table_query_clauses', [self::class, 'hposClauses'], 10, 2);
        add_filter('plugin_action_links_' . $basename, [self::class, 'actionLinks']);
        add_action('admin_init', [self::class, 'addPrivacyPolicyContent']);
    }

    /**
     * Posts screen: core returns the ids it found, we add ours.
     *
     * @param mixed $ids  Order ids core found.
     * @param mixed $term The search term.
     * @return array<int>
     */
    public static function legacyResults(mixed $ids, mixed $term): array
    {
        $ids = array_map('absint', (array) $ids);
        return array_values(array_unique(array_merge($ids, self::orderIds(wc_clean((string) $term)))));
    }

    /**
     * HPOS screen: remember the term so only the order list query is extended.
     *
     * @param array<string, mixed> $args Order query args of the list table.
     * @return array<string, mixed>
     */
    public static function markListSearch(array $args): array
    {
        $filter         = (string) ($args['search_filter'] ?? 'all');
        self::$listTerm = isset($args['s']) && in_array($filter, ['all', ''], true) ? (string) $args['s'] : '';
        return $args;
    }

    /**
     * HPOS screen: turn core's "( a OR b )" search group into "( a OR b OR id IN (ours) )".
     *
     * @param array<string, string> $clauses Query clauses.
     * @param mixed                 $query   The order query.
     * @return array<string, string>
     */
    public static function hposClauses(array $clauses, mixed $query): array
    {
        if (self::$listTerm === '' || ! $query instanceof OrdersTableQuery || (string) $query->get('s') !== self::$listTerm) {
            return $clauses;
        }
        $ids = self::orderIds(self::$listTerm);
        if ($ids === [] || ! class_exists(OrdersTableSearchQuery::class)) {
            return $clauses;
        }

        $search = (string) ((new OrdersTableSearchQuery($query))->get_sql_clauses()['where'][0] ?? '');
        $where  = (string) ($clauses['where'] ?? '');
        $at     = $search === '' ? false : strpos($where, $search);
        if ($at === false) {
            // Core built its search differently from what we expect: leave its search untouched.
            return $clauses;
        }

        $inner             = trim($search);
        $orders            = $query->get_table_name('orders');
        $extended          = ' ( ' . substr($inner, 1, -1) . " OR `{$orders}`.id IN (" . implode(',', $ids) . ') ) ';
        $clauses['where'] = substr_replace($where, $extended, $at, strlen($search));
        return $clauses;
    }

    /**
     * Order ids matching the term as a SKU, a phone number or an exact order total.
     *
     * @return array<int>
     */
    public static function orderIds(string $term): array
    {
        global $wpdb;

        $term = trim($term);
        if ($term === '' || strlen($term) > 100) {
            return [];
        }
        $hpos  = OrderUtil::custom_orders_table_usage_is_enabled();
        $found = [];

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live search, results must not be cached.
        $product = (int) wc_get_product_id_by_sku($term);
        if ($product > 0) {
            // Line items keep the product and variation id in item meta; meta_key is indexed and LIMIT bounds it.
            $found[] = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT items.order_id FROM %i AS items INNER JOIN %i AS meta ON meta.order_item_id = items.order_item_id
                    WHERE items.order_item_type = 'line_item' AND meta.meta_key IN ('_product_id', '_variation_id') AND meta.meta_value = %s
                    ORDER BY items.order_id DESC LIMIT %d",
                    $wpdb->prefix . 'woocommerce_order_items',
                    $wpdb->prefix . 'woocommerce_order_itemmeta',
                    (string) $product,
                    self::LIMIT
                )
            );
        }

        $needle = Matcher::phoneNeedle($term);
        if ($needle !== null) {
            $like    = '%' . $wpdb->esc_like($needle) . '%';
            $found[] = $hpos
                ? $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT DISTINCT order_id FROM %i
                        WHERE phone <> '' AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', ''), '/', '') LIKE %s
                        ORDER BY order_id DESC LIMIT %d",
                        $wpdb->prefix . 'wc_order_addresses',
                        $like,
                        self::LIMIT
                    )
                )
                : $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT DISTINCT post_id FROM %i
                        WHERE meta_key IN ('_billing_phone', '_shipping_phone') AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(meta_value, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', ''), '/', '') LIKE %s
                        ORDER BY post_id DESC LIMIT %d",
                        $wpdb->postmeta,
                        $like,
                        self::LIMIT
                    )
                );
        }

        $amount = Matcher::amount($term);
        if ($amount !== null) {
            $found[] = $hpos
                ? $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT id FROM %i WHERE type = 'shop_order' AND total_amount = %s ORDER BY id DESC LIMIT %d",
                        $wpdb->prefix . 'wc_orders',
                        $amount,
                        self::LIMIT
                    )
                )
                : $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT post_id FROM %i WHERE meta_key = '_order_total' AND CAST(meta_value AS DECIMAL(26,8)) = %s ORDER BY post_id DESC LIMIT %d",
                        $wpdb->postmeta,
                        $amount,
                        self::LIMIT
                    )
                );
        }
        // phpcs:enable

        /**
         * Filters the order ids the term matches, before they join core's results on both order screens.
         *
         * @since 0.1.1
         *
         * @param array<int> $ids  Order ids matched by SKU, phone or exact total.
         * @param string     $term The trimmed search term.
         */
        $ids = (array) apply_filters('seekvane/order_ids', array_merge([], ...$found), $term);

        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }

    /**
     * Shortcut to the orders screen on the Plugins list.
     *
     * @param array<string> $links Action links.
     * @return array<string>
     */
    public static function actionLinks(array $links): array
    {
        $url = OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order';
        array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(admin_url($url)), esc_html__('Search orders', 'seekvane')));
        return $links;
    }

    /**
     * Adds a pointer to the plugin's privacy notice to the Privacy Policy guide.
     */
    public static function addPrivacyPolicyContent(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            'Seekvane - Order Search by SKU and Phone for WooCommerce',
            wp_kses_post(wpautop(sprintf(
                /* translators: %s: link to the privacy notice */
                __('What this plugin stores and sends is described at %s.', 'seekvane'),
                '<a href="https://plogins.com/seekvane/privacy/">plogins.com/seekvane/privacy/</a>',
            ))),
        );
    }
}
