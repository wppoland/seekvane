<?php
/**
 * Runnable check for the term parsing: php tests/matcher-check.php (exit 1 on a failure).
 *
 * existing-checked: plogins-plugins/coverwick/tests/unit - PHPUnit there; a plain assert script needs no vendor/.
 *
 * @package Seekvane
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/src/Matcher.php';

use Seekvane\Matcher;

$cases = [
    ['phone', '+48 600 100 200', '600100200'],
    ['phone', '600100200', '600100200'],
    ['phone', '0048 600-100-200', '600100200'],
    ['phone', '(0048) 601 300 400', '601300400'],
    ['phone', '+1 (212) 555-0100', '125550100'],
    ['phone', '1234', null],
    ['phone', 'SV-RED-01', null],
    ['phone', 'Kowal', null],
    ['amount', '123.45', '123.45'],
    ['amount', '123,45', '123.45'],
    ['amount', '120', '120.00'],
    ['amount', '120.5', '120.50'],
    ['amount', '1 200,00', null],
    ['amount', '12.345', null],
    ['amount', 'SV-1', null],
];

$failed = 0;
foreach ($cases as [$kind, $term, $want]) {
    $got = $kind === 'phone' ? Matcher::phoneNeedle($term) : Matcher::amount($term);
    $ok  = $got === $want;
    $failed += $ok ? 0 : 1;
    printf("%s  %-6s %-20s %s\n", $ok ? 'PASS' : 'FAIL', $kind, $term, var_export($got, true));
}
exit($failed > 0 ? 1 : 0);
