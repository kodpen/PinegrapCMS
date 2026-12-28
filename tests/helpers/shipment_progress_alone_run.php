<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads a recipient's days as the storefront API's order does, with what the
 * general load holds and nothing more: no caller has loaded
 * includes/fn/shipment_returned.php before. Prints one JSON object for
 * tests/shipment_progress_alone_test.php: for each address of the first
 * argument (JSON) the days shown, and whether that file was there at the
 * start. A process of its own, because another test may have loaded it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_INIT_LOADED', true);

require_once(PG_FUNCTIONS_DIR . '/functions.php');

pg_widget_load('order_lists');

$answer = array('loaded_before' => function_exists('pg_shipment_estimate_passed'), 'days' => array());

foreach ((array) json_decode((string) $argv[1], true) as $name => $address) {
	$answer['days'][$name] = pg_sw_order_recipient_days(array('arrival_date' => '2026-03-09', 'delivery_date' => '2026-03-09'), $address);
}

echo '@@RESULT@@' . json_encode($answer);
