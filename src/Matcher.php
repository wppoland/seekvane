<?php
/**
 * Pure parsing of a search term: what it can mean besides what WooCommerce already searches.
 *
 * existing-checked: woocommerce OrdersTableSearchQuery / WC_Order_Data_Store_CPT::search_orders - core has no
 * phone normalisation or amount parsing to reuse.
 *
 * @package Seekvane
 */

declare(strict_types=1);

namespace Seekvane;

defined('ABSPATH') || exit;

final class Matcher
{
    /**
     * The last nine digits of a phone-shaped term, or null.
     *
     * Nine digits drop any country code or trunk prefix ("+48", "0048", "0") in most numbering plans, so
     * "+48 600 100 200" and "600100200" give the same needle and match each other as a substring.
     */
    public static function phoneNeedle(string $term): ?string
    {
        if (preg_match('/^[\d\s()+\-.\/]+$/', $term) !== 1) {
            return null;
        }
        $digits = (string) preg_replace('/\D+/', '', $term);
        return strlen($digits) >= 7 ? substr($digits, -9) : null;
    }

    /**
     * An order total typed as "120", "120.5", "120,50", normalised to "120.50", or null.
     */
    public static function amount(string $term): ?string
    {
        if (preg_match('/^\d{1,13}(?:[.,]\d{1,2})?$/', $term) !== 1) {
            return null;
        }
        return number_format((float) str_replace(',', '.', $term), 2, '.', '');
    }
}
