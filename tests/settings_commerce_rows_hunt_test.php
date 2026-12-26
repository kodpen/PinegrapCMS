<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Ecommerce folded rows: what each row says closed is the
 * state the checkout acts on. A payment method switched on whose keys were
 * removed on its page of Connections asks to be connected, whichever method
 * it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');

function settings_commerce_rows_hunt_test_pane()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
}

function test_settings_commerce_rows_first_unconnected_method()
{
	pg_assert_same('', pg_commerce_fold_unconnected(array()), 'no method on');
	pg_assert_same('', pg_commerce_fold_unconnected(array(array('Stripe', true), array('PayTR', true))), 'every method connected');
	pg_assert_same('PayTR', pg_commerce_fold_unconnected(array(array('Stripe', true), array('PayTR', false))), 'a redirect method whose keys are gone');
	pg_assert_same('Stripe', pg_commerce_fold_unconnected(array(array('Stripe', false), array('PayTR', false))), 'the first in the checkout\'s order');
}

function test_settings_commerce_rows_payments_line_reads_every_method_keys()
{
	$pane = settings_commerce_rows_hunt_test_pane();
	$start = strpos($pane, '// ── Payment Methods ──');
	$end = strpos($pane, "\$commerce_parts['payments']", (int) $start);
	$part = substr($pane, (int) $start, (int) $end - (int) $start);

	// PayPal Express Checkout keeps its keys in config columns typed on
	// PayPal's page; a redirect driver with a page keeps them in connect_apps.
	pg_assert_contains('pg_payment_method_connections()', $part, 'PayPal Express Checkout\'s keys are read');
	pg_assert_contains('pg_payment_gateway_connected(', $part, 'through the gateways\' reader');
	pg_assert_contains('pg_payment_driver_keys_complete(pg_payment_fields($commerce_driver_key)', $part, 'a redirect driver\'s keys are read');
	pg_assert_contains("\$commerce_iyzico_definitions['iyzico']", $part, 'Pay with iyzico reads iyzico\'s keys');
	pg_assert_contains('pg_commerce_fold_unconnected($commerce_methods)', $pane, 'the line names the first method to connect');
}

function test_settings_commerce_rows_group_filter_turkish_letters()
{
	// The filter over Product feeds' groups finds a Turkish name whatever
	// way I, İ, ı and i are typed: the list's own text goes to the panel's
	// Turkish matcher (pgListTurkishMatch()), never a lower-cased copy, in
	// which "İçecekler" became "i̇çecekler" and "içecek" found nothing.
	$groups = array();

	for ($id = 1; $id <= 9; $id++) {
		$groups[$id] = 'Grup ' . $id;
	}

	$groups[10] = 'İçecekler';
	$groups[11] = 'IŞIK';
	$html = pg_commerce_settings_group_ticks('product_feed_excluded_groups', 'Leave out', $groups, array(), '', 'Filter groups');

	pg_assert_contains('data-pg-filter-text="İçecekler"', $html, 'a name kept as written');
	pg_assert_contains('data-pg-filter-text="IŞIK"', $html, 'capitals kept');

	$script = pg_commerce_settings_reveal_script();
	pg_assert_contains('window.pgListTurkishMatch', $script, 'the panel\'s Turkish matcher');
}

function test_settings_commerce_rows_gateway_rows_drawn_while_store_off()
{
	// The rows' settings are kept and edited while the store is off: the
	// chosen gateway's rows (Transaction type, Mode, Installment, 3D Secure)
	// and Surcharge follow the Cards switch and the gateway alone. Before,
	// prep.php drew them all hidden with the store off, and only a click on
	// Cards showed them.
	$prep = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/prep.php');
	$start = strpos($prep, "\$ecommerce_surcharge_percentage_row_style = 'display: none';");
	$end = strpos($prep, 'if ($forms == 1)', (int) $start);
	$block = substr($prep, (int) $start, (int) $end - (int) $start);

	pg_assert_true($block !== '', 'the gateway rows\' block is found');
	pg_assert_false(strpos($block, '$ecommerce_on_or_off') !== false, 'the store\'s switch hides none of them');
	pg_assert_contains('if ($ecommerce_credit_debit_card == 1)', $block, 'the Cards switch decides');

	// The script shows Surcharge with Cards as prep.php draws it.
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($js, 'function show_or_hide_ecommerce_payment_gateway()');
	$function = substr($js, (int) $start, (int) strpos($js, "\n}\n", (int) $start) - (int) $start);
	pg_assert_contains("getElementById('ecommerce_surcharge_percentage_row')", $function, 'Surcharge follows the Cards switch');
}

function test_settings_commerce_rows_address_switched_on_unconnected()
{
	// Address autocomplete switched on with its provider's key gone from
	// Connections gives no suggestions; the card says so, and the closed
	// row asks for it as Payment methods does, not a plain Off.
	$row = pg_commerce_fold_address(true, '', 'Google Places');

	pg_assert_same(lang(array('string' => 'Connect {var:1} in Connections', 'vars' => array('Google Places'))), $row['line'], 'the provider to connect');
	pg_assert_same(array(lang('Not connected'), 'pg-tone-amber'), $row['pill'], 'amber Not connected');
	pg_assert_true($row['attention'], 'asks for attention');

	$off = pg_commerce_fold_address(false, '', 'Google Places');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $off['pill'], 'store off: Off');
	pg_assert_false($off['attention'], 'store off: no attention');

	pg_assert_same(lang('Off'), pg_commerce_fold_address(true, '', '')['line'], 'switched off stays Off');
	pg_assert_false(pg_commerce_fold_address(true, '', '')['attention'], 'switched off asks nothing');

	$pane = settings_commerce_rows_hunt_test_pane();
	pg_assert_contains('pg_commerce_fold_address($commerce_on, $commerce_addr_provider, $commerce_addr_unconnected)', $pane, 'the pane passes the unconnected provider');
}

function test_settings_commerce_rows_feed_build_failed()
{
	// A feed switched on whose last build failed still serves the file
	// built before; the card says the build failed in red, and the closed
	// row says it too instead of the old file's build time.
	$now = mktime(12, 0, 0, 6, 15, 2026);
	$row = pg_commerce_fold_feeds(true, true, 1, $now - 3600, 412, $now, 'H:i', 'j/n', 'Google Shopping');

	pg_assert_same(lang(array('string' => '{var:1}: the last build failed', 'vars' => array('Google Shopping'))), $row['line'], 'names the feed');
	pg_assert_same(array(lang('Failed'), 'pg-tone-amber'), $row['pill'], 'amber Failed');
	pg_assert_true($row['attention'], 'asks for attention');

	pg_assert_same(lang('The store is off: no feed is built'), pg_commerce_fold_feeds(false, true, 1, 0, 0, $now, 'H:i', 'j/n', 'Google Shopping')['line'], 'store off wins');
	pg_assert_false(pg_commerce_fold_feeds(true, true, 1, $now - 3600, 412, $now)['attention'], 'a good build asks nothing');

	$pane = settings_commerce_rows_hunt_test_pane();
	pg_assert_contains('$commerce_feeds_failed', $pane, 'the pane passes the failed feed');
}

function test_settings_commerce_rows_shipping_carrier_unconnected()
{
	// A carrier or label service switched on whose keys were removed on
	// Connections drops its real-time rated methods from checkout (USPS:
	// skips address verification) with only a log line; the closed row
	// asks for it as Payment methods does.
	$row = pg_commerce_fold_shipping(true, true, false, array('Geliver'), 'UPS');

	pg_assert_same(lang(array('string' => 'Connect {var:1} in Connections', 'vars' => array('UPS'))), $row['line'], 'the carrier to connect');
	pg_assert_same(array(lang('Not connected'), 'pg-tone-amber'), $row['pill'], 'amber Not connected');
	pg_assert_true($row['attention'], 'asks for attention');

	$store_off = pg_commerce_fold_shipping(false, true, false, array(), 'UPS');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $store_off['pill'], 'store off: Off');
	pg_assert_false($store_off['attention'], 'store off: no attention');

	$shipping_off = pg_commerce_fold_shipping(true, false, false, array(), 'UPS');
	pg_assert_same(lang('Off'), $shipping_off['line'], 'Shipping off stays Off');
	pg_assert_false($shipping_off['attention'], 'Shipping off asks nothing');

	pg_assert_false(pg_commerce_fold_shipping(true, true, false, array('UPS'), '')['attention'], 'every part connected asks nothing');

	// The first in the card's order: USPS, UPS, FedEx, then label services.
	pg_assert_same('FedEx', pg_commerce_fold_unconnected(array(array('USPS', true), array('UPS', true), array('FedEx', false), array('Geliver', false))), 'the first unconnected part');

	$pane = settings_commerce_rows_hunt_test_pane();
	pg_assert_contains('pg_carrier_api_switched_on($commerce_carrier)', $pane, 'a carrier is read by its card switch');
	pg_assert_contains('pg_carrier_api_ready($commerce_carrier)', $pane, 'and by its keys');
	pg_assert_contains('$commerce_carriers, $commerce_shipping_unconnected, $commerce_method_set, $commerce_method_protected)', $pane, 'the pane passes the unconnected part');
}
