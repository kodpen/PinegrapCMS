<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The switch "Prices include tax" of Site Settings > Commerce
 * (includes/fn/prices_with_tax_setting.php): the question before it is turned,
 * what a save writes, where a new installation starts with it, and the amount
 * of an order's invoice at Paraşüt as the API names it.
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
require_once(__DIR__ . '/helpers/checkout_source.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prices_with_tax_setting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

function prices_with_tax_setting_test_product($more = array())
{
	return $more + array('name' => 'SKU1', 'short_description' => 'Linen shirt', 'price' => '12900', 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'selection_type' => 'quantity');
}

function prices_with_tax_setting_test_money($amount)
{
	return number_format($amount / 100, 2, '.', '');
}

// The product the question names, in shops of six countries.
function test_prices_with_tax_setting_example()
{
	foreach (array(
		'Türkiye, 20 %'            => array(20, array(), 15480),
		'Germany, 19 %'            => array(19, array(), 15351),
		'Japan, 10 %'              => array(10, array(), 14190),
		'Switzerland, 8.1 %'       => array(8.1, array(), 13945),
		'India, own 5 % over 18 %' => array(18, array('tax_rate' => '5.000'), 13545),
		'no zone'                  => array(false, array(), null),
		'a zone of 0'              => array(0, array(), null),
		'an untaxed product'       => array(20, array('taxable' => 0), null),
		'a donation'               => array(20, array('selection_type' => 'donation'), null),
	) as $name => $case) {
		$own = pg_shop_own_tax_state_for($case[0], 'XX', false, '2026-12-25');
		$example = pg_prices_with_tax_example(array(prices_with_tax_setting_test_product($case[1])), true, $own);
		pg_assert_same(($case[2] === null) ? null : array('name' => 'Linen shirt', 'price' => 12900, 'added' => $case[2]), $example, $name);
	}

	$own = pg_shop_own_tax_state_for(20, 'TR', false, '2026-12-25');
	pg_assert_same(null, pg_prices_with_tax_example(array(prices_with_tax_setting_test_product()), false, $own), 'Tax off');
	pg_assert_same(null, pg_prices_with_tax_example(array(), true, $own), 'nothing on sale');

	$example = pg_prices_with_tax_example(array(prices_with_tax_setting_test_product(array('tax_rate' => '0.000')), prices_with_tax_setting_test_product(array('short_description' => ' '))), true, $own);
	pg_assert_same('SKU1', $example['name'], 'the first that holds a tax, by its code where it has no name');
}

// Both ways the question says that no price is rewritten and what is paid.
function test_prices_with_tax_setting_question()
{
	$example = array('name' => 'Linen shirt', 'price' => 12900, 'added' => 15480);
	$money = 'prices_with_tax_setting_test_money';

	$on = pg_prices_with_tax_question(true, $example, false, $money);
	pg_assert_contains('No price is rewritten', $on['text']);
	pg_assert_contains('Linen shirt at 129.00: the buyer pays 129.00, until now 154.80.', $on['text']);
	pg_assert_contains('Placed orders and running subscriptions keep their rule', $on['text']);
	pg_assert_false(strpos($on['text'], 'marketplaces') !== false, 'a shop that sells on none');

	$off = pg_prices_with_tax_question(false, $example, true, $money);
	pg_assert_contains('No price is rewritten', $off['text']);
	pg_assert_contains('Linen shirt at 129.00: the buyer pays 154.80, until now 129.00.', $off['text']);
	pg_assert_contains('marketplaces', $off['text']);

	pg_assert_contains('A price of 100 that was 100 plus tax is then 100 with the tax in it.', pg_prices_with_tax_question(true, null, false, $money)['text']);
	pg_assert_contains('A price of 100 that held its tax is then 100 plus tax.', pg_prices_with_tax_question(false, null, false, $money)['text']);

	pg_assert_false(strpos($on['text'], 'supplier feed') !== false, 'a shop without a feed that writes prices');
	pg_assert_contains('its next pull puts the tax in them', pg_prices_with_tax_question(true, $example, false, $money, true)['text']);
	pg_assert_contains('its next pull takes the tax out of them', pg_prices_with_tax_question(false, $example, false, $money, true)['text']);
}

// A save writes only what was turned on the screen it came from.
function test_prices_with_tax_setting_turned()
{
	foreach (array(
		'turned on'                                 => array('0', true, false, true),
		'turned off'                                => array('1', false, true, false),
		'left off'                                  => array('0', false, false, null),
		'left on'                                   => array('1', true, true, null),
		'turned on by somebody else meanwhile'      => array('0', false, true, null),
		'turned off by somebody else meanwhile'     => array('1', true, false, null),
		'turned the same way by two'                => array('0', true, true, null),
		'a screen that did not draw it'             => array(null, false, true, null),
		'a value the screen never writes'           => array('', true, false, null),
	) as $name => $case) {
		pg_assert_same($case[3], pg_prices_with_tax_turned($case[0], $case[1], $case[2]), $name);
	}
}

// The row stands under Tax, and the question is asked only on the way from
// what is stored.
function test_prices_with_tax_setting_row_and_save()
{
	$pane = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
	$tax = strpos($pane, "pg_commerce_settings_switch('ecommerce_tax',");
	$row = strpos($pane, '. $prices_with_tax_row');
	pg_assert_true(($tax !== false) && ($row > $tax) && ($row < strpos($pane, '. $tax_by_country_row')), 'under Tax');

	$script = pg_commerce_settings_reveal_script();
	pg_assert_contains('data-pg-commerce-asks', $script);
	pg_assert_contains('field.checked === field.defaultChecked', $script);

	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');
	pg_assert_true(strpos($save, 'pg_prices_with_tax_save(') > strpos($save, 'if ($liveform->check_form_errors()) {'), 'after the refusals');
}

// Only a manager opens the settings screens and their save.
function test_prices_with_tax_setting_doors_are_the_tax_settings_doors()
{
	foreach (array('settings_pane.php', 'includes/settings/screen.php') as $file) {
		$source = pg_test_checkout_source($file);
		$gate = strpos($source, "validate_area_access(\$user, 'manager')");
		pg_assert_true($gate !== false, $file);
	}

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents($file), 'ecommerce_prices_include_tax') !== false, basename($file) . ' offers no way to turn it');
	}
}

// Every country but two starts with it on; the row is written once, whatever
// language the site is in.
function test_prices_with_tax_setting_new_installation()
{
	$off = array();

	foreach (array_keys(pg_install_countries_data()['countries']) as $country) {
		if (!pg_install_prices_include_tax($country)) {
			$off[] = $country;
		}
	}

	sort($off);
	pg_assert_same(array('CA', 'US'), $off);

	foreach (array('TR' => 1, 'DE' => 1, 'JP' => 1, 'AU' => 1, 'BR' => 1, 'US' => 0, 'CA' => 0) as $country => $rows) {
		foreach (array('en', 'tr') as $language) {
			$sql = implode("\n", pg_install_region_statements(pg_install_region_for_country($country), $language));
			pg_assert_same($rows, substr_count($sql, "('ecommerce_prices_include_tax', '1')"), $country . ' in ' . $language);
		}
	}

	// An update never turns it on, nor does the baseline every new site loads.
	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php'), array(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql')) as $file) {
		pg_assert_false(strpos((string) file_get_contents($file), 'ecommerce_prices_include_tax') !== false, basename($file));
	}
}

// 57.93 at 20 % goes to Paraşüt as 57.92: named once an invoice is there, on
// that order alone.
function test_prices_with_tax_setting_api_names_the_amount_at_parasut()
{
	$orders = array();
	$items = array();

	foreach (array(
		1 => array('total' => 5793, 'parasut_invoice_id' => '9001'),
		2 => array('total' => 5793),
		3 => array('total' => 5792, 'parasut_invoice_id' => '9002'),
		4 => array('total' => 5793, 'parasut_invoice_id' => '?1798200000'),
		5 => array('total' => 5793, 'parasut_invoice_id' => '9003', 'prices_include_tax' => 0),
		6 => array('total' => 5793),
		7 => array('total' => 5293, 'gift_card_discount' => 500, 'parasut_invoice_id' => '9004'),
	) as $id => $order) {
		$goods = $order['total'] + ($order['gift_card_discount'] ?? 0);
		$include = $order['prices_include_tax'] ?? 1;
		$tax = $include ? $goods - (int) round($goods * 100 / 120) : 966;
		$price = $include ? $goods : $goods - $tax;
		$orders[] = $order + array('id' => $id, 'subtotal' => $price, 'tax' => $tax, 'prices_include_tax' => $include);
		$items[] = array('id' => $id, 'order_id' => $id, 'product_id' => 0, 'price' => $price, 'tax_total' => $tax, 'tax_rate' => '20.000');
	}

	$shop = array('orders' => $orders, 'order_items' => $items, 'erp_invoices' => array(array('id' => 1, 'order_id' => 6, 'edoc_provider' => 'parasut', 'edoc_external_id' => '9005')));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/parasut_invoice_total_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1');
	$answer = json_decode($output, true);
	pg_assert_true(is_array($answer), $output);

	pg_assert_same(5792, $answer['totals'][1], 'sent from the order screen');
	pg_assert_same(null, $answer['totals'][2], 'not sent');
	pg_assert_same(null, $answer['totals'][3], 'the two agree');
	pg_assert_same(null, $answer['totals'][4], 'a send without an answer');
	pg_assert_same(null, $answer['totals'][5], 'an order with the tax on top');
	pg_assert_same(5792, $answer['totals'][6], 'sent through the ERP');
	pg_assert_same(5792, $answer['totals'][7], 'the gift card added back');
	pg_assert_contains('empty($order[\'prices_include_tax\']) ? null : api_order_parasut_invoice_total(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php'), 'nothing is read for an order with the tax on top');

	// The buyer's own address of the API never carries it.
	pg_assert_false(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php'), 'parasut') !== false);
}

// A checkout page left open while the switch was turned: its order is held
// once and the buyer sees the new total, a lower one too, which the check of
// the total lets pass. A payment's return is never held.
function test_prices_with_tax_setting_an_open_checkout_page_is_shown_the_new_total()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_tax_inside.php');

	$session = $_SESSION ?? null;

	foreach (array(1 => 'now include tax', 0 => 'now added to our prices') as $to => $words) {
		$_SESSION['ecommerce'] = array('tax_rule_changed' => array(7 => $to));
		$notices = pg_cart_tax_rule_notices(7);
		pg_assert_same(1, count($notices));
		pg_assert_contains($words, $notices[0]);
		pg_assert_same(array(), pg_cart_tax_rule_notices(7), 'once');
	}

	$_SESSION = $session;

	$source = pg_test_checkout_source('submit_order.php');
	$held = strpos($source, 'foreach ($payment_returned ? array() : pg_cart_tax_rule_notices(');
	pg_assert_true($held !== false);
	pg_assert_true($held > strpos($source, 'update_order_item_taxes();'), 'once the cart follows the rule');
	pg_assert_true($held < strpos($source, 'if (($liveform->check_form_errors() == TRUE) || ($liveform->check_form_notices() == TRUE)) {'), 'before the order is sent back');
}
