<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order discount beside a donation
 * (includes/fn/order_discount_donation.php): what the discount is worked out
 * from, which lines share it for the tax, and which orders keep the earlier
 * sharing. The moment the rule began is read in a PHP process of its own on a
 * fake settings table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 100.00 at 20% and a donation of 200.00, as the checkout reads its lines.
function order_discount_donation_lines($spared)
{
	return array(
		11 => array('amount' => 10000, 'rate' => '20.000', 'tax' => 2000, 'gift_card' => false, 'donation' => false),
		12 => array('amount' => 20000, 'rate' => '0.000', 'tax' => 0, 'gift_card' => false, 'donation' => $spared),
	);
}

// The same two as cart rows joined with their product.
function order_discount_donation_rows()
{
	$row = array('quantity' => 1, 'recurring' => 0, 'recurring_start_date' => '0000-00-00', 'recurring_start_days' => 0, 'gift_card' => 0);

	return array(
		$row + array('price' => 10000, 'tax_total' => 2000, 'line_tax_rate' => '20.000', 'selection_type' => 'quantity'),
		$row + array('price' => 20000, 'tax_total' => 0, 'line_tax_rate' => '0.000', 'selection_type' => 'donation'),
	);
}

function test_order_discount_donation_is_worked_out_without_it()
{
	$ten = array(array('offer_id' => 7, 'amount' => 0, 'percentage' => 10, 'tiers' => array()));
	$fixed = array(array('offer_id' => 8, 'amount' => 15000, 'percentage' => 0, 'tiers' => array()));

	pg_assert_same(array(0, 0), pg_order_discount_pick($ten, 20000, 0), 'a donation of 200.00 alone stays 200.00');
	pg_assert_same(array(7, 1000), pg_order_discount_pick($ten, 30000, 10000), '10% of the product, not of 300.00');
	pg_assert_same(array(8, 10000), pg_order_discount_pick($fixed, 30000, 10000), 'an amount is at most the product');
	pg_assert_same(array(0, 0), pg_order_discount_pick($fixed, 20000, 0), 'nor does an amount come off a donation');
	pg_assert_same(array(7, 3000), pg_order_discount_pick($ten, 30000, 30000), 'no donation: as before');
	pg_assert_same(array(0, 0), pg_order_discount_pick(array(), 30000, 10000), 'no candidates');
}

// The step of a stepped discount counts the donation; its percentage is of
// the other lines.
function test_order_discount_donation_counts_toward_a_step()
{
	$tiers = array(array('min' => 25000, 'percent' => 20), array('min' => 10000, 'percent' => 5));
	$stepped = array(array('offer_id' => 9, 'amount' => 0, 'percentage' => 5, 'tiers' => $tiers));

	pg_assert_same(array(9, 2000), pg_order_discount_pick($stepped, 30000, 10000), 'the step of 300.00, 20% of 100.00');
	pg_assert_same(array(9, 500), pg_order_discount_pick($stepped, 10000, 10000), 'the first step without the donation');
	pg_assert_same(array(0, 0), pg_order_discount_pick($stepped, 9000, 5000), 'below the first step');
}

function test_order_discount_donation_takes_no_share()
{
	$spared = order_discount_donation_lines(true);
	$earlier = order_discount_donation_lines(false);

	pg_assert_same(array(11 => 1000, 12 => 0), pg_order_discount_shares(1000, $spared), 'all of it on the product');
	pg_assert_same(array(11 => 1000, 12 => 2000), pg_order_discount_shares(3000, $earlier), 'the earlier sharing of 30.00');
	pg_assert_same(array(11 => 10000, 12 => 0), pg_order_discount_shares(12000, $spared), 'at most the product');
	pg_assert_same(array(12 => 0), pg_order_discount_shares(1000, array(12 => $spared[12])), 'a donation alone');
	pg_assert_same(array(), pg_order_discount_shares(1000, array()), 'no lines');
}

function test_order_discount_donation_tax()
{
	$spared = order_discount_donation_lines(true);
	$earlier = order_discount_donation_lines(false);

	pg_assert_same(1800, pg_order_charged_tax($spared, 1000), '20% of 90.00');
	pg_assert_same(array(11 => 1800, 12 => 0), pg_order_line_charged_taxes($spared, 1000, 1800), 'line by line');
	pg_assert_same(1800, pg_order_charged_tax($earlier, 3000), 'the earlier order keeps its tax');
	pg_assert_same(array(11 => 1800, 12 => 0), pg_order_line_charged_taxes($earlier, 3000, 1800), 'and its lines');

	// A line without a kept rate: the tax is lowered by the discount's share
	// of the lines that carry it.
	$unrated = $spared;
	$unrated[11]['rate'] = null;
	pg_assert_same(1800, pg_order_charged_tax($unrated, 1000), 'no rate kept');
	pg_assert_same(array(11 => 1800, 12 => 0), pg_order_line_charged_taxes($unrated, 1000), 'no rate kept, line by line');

	// A taxed donation keeps its whole tax.
	$taxed = $spared;
	$taxed[12]['rate'] = '20.000';
	$taxed[12]['tax'] = 4000;
	pg_assert_same(5800, pg_order_charged_tax($taxed, 1000), 'a taxed donation');
	$taxed[11]['rate'] = null;
	pg_assert_same(5800, pg_order_charged_tax($taxed, 1000), 'a taxed donation, no rate kept');
	pg_assert_same(array(11 => 1800, 12 => 4000), pg_order_line_charged_taxes($taxed, 1000), 'and line by line');
}

// An order placed before the moment keeps the earlier sharing; one placed
// after it takes the new one, and so does every cart: a cart carries the date
// it was started in order_date.
function test_order_discount_donation_by_the_moment()
{
	pg_assert_true(pg_order_discount_spares_donations('incomplete', 999, 1000), 'a cart started before it');
	pg_assert_true(pg_order_discount_spares_donations('incomplete', 0, 0), 'a cart, the moment not known');
	pg_assert_true(pg_order_discount_spares_donations('complete', 1001, 1000), 'placed after it');
	pg_assert_false(pg_order_discount_spares_donations('complete', 1000, 1000), 'placed at it');
	pg_assert_false(pg_order_discount_spares_donations('complete', 999, 1000), 'placed before it');
	pg_assert_false(pg_order_discount_spares_donations('exported', 999, 0), 'the moment not known: the earlier sharing');
}

function test_order_discount_donation_checkout_totals()
{
	$lines = pg_express_order_total_lines(order_discount_donation_rows());
	$today = pg_order_charged_today_totals($lines, 1000, '2026-12-23', false);

	pg_assert_same(array(30000, 1000, 1800), array($today['subtotal'], $today['discount'], $today['tax']), 'the express page');
	pg_assert_same(30800, pg_express_order_charged_totals($lines, 1000, 0, 0, 0, '2026-12-23', false)['total'], 'its total');
	pg_assert_same(20000, pg_express_order_charged_totals(array($lines[1]), 1000, 0, 0, 0, '2026-12-23', false)['total'], 'a donation alone, a discount left in the session');

	$cart = array();
	foreach (order_discount_donation_rows() as $row) {
		$cart[] = $row + array('taxable' => ($row['tax_total'] > 0) ? 1 : 0, 'tax_rate' => null, 'charged_rate' => $row['line_tax_rate'], 'start_days' => 0);
	}
	pg_assert_same(1800, pg_cart_estimate_tax($cart, 20.0, 1000, '2026-12-23'), 'the cart');

	// The product starts later: nothing charged today earns the discount.
	$later = $lines;
	$later[0]['recurring'] = 1;
	$later[0]['recurring_start_date'] = '2027-01-23';
	$today = pg_order_charged_today_totals($later, 1000, '2026-12-23', false);
	pg_assert_same(array(20000, 0), array($today['subtotal'], $today['discount']), 'only the donation is charged today');
}

// What applied cards cannot pay: the gift card line less its own share.
function test_order_discount_donation_gift_card_part()
{
	$lines = order_discount_donation_lines(true);
	$lines[11]['gift_card'] = true;
	pg_assert_same(10800, pg_gift_card_lines_part($lines, 1000), '90.00 and its tax');
}

// Runs $body in a PHP process of its own over a settings table that holds
// $value (null: no row). $race is what another request writes first.
function order_discount_donation_since_run($value, $race)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdonation');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["row"] = ' . var_export($value, true) . '; $GLOBALS["race"] = ' . var_export($race, true) . ';' . "\n"
		. 'function e($v) { return addslashes((string) $v); }' . "\n"
		. 'function pg_schema_has($t, $c = null) { return true; }' . "\n"
		. 'function pg_config_text($name) { return (string) $GLOBALS["row"]; }' . "\n"
		. 'function db_value($sql) { return $GLOBALS["row"]; }' . "\n"
		. 'function pg_config_text_claim($name, $expected, $value) {' . "\n"
		. '	if ($GLOBALS["race"] !== null) { $GLOBALS["row"] = $GLOBALS["race"]; return false; }' . "\n"
		. '	$GLOBALS["row"] = $value; return true; }' . "\n"
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/order_discount_donation.php";' . "\n"
		. '$first = pg_order_discount_donation_since();' . "\n"
		. 'echo json_encode(array($first, (int) $GLOBALS["row"], time()));');

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_order_discount_donation_moment_is_written_once()
{
	$kept = order_discount_donation_since_run('1700000000', null);

	if ($kept === null) {
		return;
	}

	pg_assert_same(array(1700000000, 1700000000), array_slice($kept, 0, 2), 'the moment kept');

	$new = order_discount_donation_since_run(null, null);
	pg_assert_true(($new[0] === $new[1]) && ($new[0] < $new[2]) && ($new[0] >= $new[2] - 5), 'written when missing, before the order being placed');

	$lost = order_discount_donation_since_run(null, '1700000500');
	pg_assert_same(1700000500, $lost[0], 'another request wrote it first');
}

// The return estimate, the contract at the checkout, the One-Stop Shop Report
// and the Paraşüt file share the discount as the order did.
function test_order_discount_donation_in_a_return_estimate()
{
	$lines = array(
		11 => array('price' => 10000, 'quantity' => 1, 'tax_total' => 2000, 'donation' => true),
		12 => array('price' => 20000, 'quantity' => 2, 'tax_total' => 0, 'donation' => true),
	);
	$lines[11]['donation'] = false;

	pg_assert_same(10800, pg_return_refund_estimate($lines, array(11 => 1), 1000), 'the product: 90.00 and its tax');
	pg_assert_same(20000, pg_return_refund_estimate($lines, array(12 => 1), 1000), 'a donation gives back what it cost');
	pg_assert_same(50800, pg_return_refund_estimate($lines, array(11 => 1, 12 => 2), 1000), 'all of it: the order total');

	$lines[12] = array('price' => 20000, 'quantity' => 1, 'tax_total' => 0, 'donation' => false);
	pg_assert_same(18000, pg_return_refund_estimate($lines, array(12 => 1), 3000), 'an earlier order: with its share taken off');
}

function test_order_discount_donation_in_the_contract_at_the_checkout()
{
	$lines = array(
		array('line_total' => 10000, 'tax' => 2000, 'rate' => '20.000', 'charged' => true, 'donation' => false),
		array('line_total' => 20000, 'tax' => 0, 'rate' => '0.000', 'charged' => true, 'donation' => true),
	);
	$order = pg_legal_document_cart_order(array(), $lines, array(), array('total' => 30800, 'order_discount' => 1000));

	pg_assert_same(array(30000, 1000, 1800, 0, 30800), array($order['subtotal'], $order['discount'], $order['tax'], $order['shipping'], $order['total']));
}

function test_order_discount_donation_in_the_oss_report()
{
	$line = array('quantity' => 1, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true);
	$lines = array(
		11 => $line + array('amount' => 10000, 'rate' => '20.000', 'tax' => 2000, 'donation' => false),
		12 => $line + array('amount' => 20000, 'rate' => '0.000', 'tax' => 0, 'donation' => true),
	);
	$groups = pg_oss_report_add(pg_oss_report_empty(), array('id' => 5, 'discount' => 1000, 'tax' => 1800, 'day' => '2026-12-20'), $lines);
	$groups = array_map(function ($group) { return array($group['taxable'], $group['tax']); }, $groups['stored']);

	pg_assert_same(array('DE|goods|20.000' => array(9000, 1800), 'DE|goods|0.000' => array(20000, 0)), $groups);
}

// The order's invoice adds up to the order; an order placed before the moment
// keeps the sharing it was charged by. Run apart: the lines ask the order.
function order_discount_donation_invoice_run($order_date)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdonation');

	if ($file === false) {
		return null;
	}

	$item = array('product_id' => 7, 'product_name' => 'Item', 'short_description' => '', 'quantity' => 1);
	$items = array(
		$item + array('id' => 11, 'price' => 10000, 'tax_total' => 2000, 'tax_rate' => '20.000', 'product_selection_type' => 'quantity'),
		$item + array('id' => 12, 'price' => 20000, 'tax_total' => 0, 'tax_rate' => '0.000', 'product_selection_type' => 'donation'),
	);

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. 'define("PG_ERP_ENTRY", true);' . "\n"
		. 'function lang($t) { return $t; }' . "\n"
		. 'function pg_config_text($name) { return "1700000000"; }' . "\n"
		. 'function pg_schema_has($table) { return false; }' . "\n"
		. 'function db_item($sql) { return array("status" => "complete", "order_date" => ' . (int) $order_date . '); }' . "\n"
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/order_discount_donation.php";' . "\n"
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/order_currency.php";' . "\n"
		. 'require PG_FUNCTIONS_DIR . "/includes/erp/money.php";' . "\n"
		. 'require PG_FUNCTIONS_DIR . "/includes/erp/order_bridge.php";' . "\n"
		. '$built = erp_order_lines(array("id" => 5, "discount" => 1000, "tax" => 1800), ' . var_export($items, true) . ', false);' . "\n"
		. 'echo json_encode(array(array_column($built["lines"], "discount_amount"), array_column($built["lines"], "tax_total"), $built["totals"]["grand_total"]));');

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$built = json_decode(implode("\n", $out), true);

	return (($code === 0) && is_array($built)) ? $built : array('error' => $code . ': ' . implode("\n", $out));
}

function test_order_discount_donation_in_the_invoice()
{
	$built = order_discount_donation_invoice_run(1700000500);

	if ($built === null) {
		return;
	}

	pg_assert_same(array(array(1000, 0), array(1800, 0), 30800), $built, 'the order total');

	$earlier = order_discount_donation_invoice_run(1600000000);
	pg_assert_same(array(333, 667), $earlier[0] ?? $earlier, 'an earlier order: shared over both lines');
}

// Every query whose rows reach erp_order_lines() names the donation lines.
function test_order_discount_donation_is_read_by_the_invoice_queries()
{
	$files = array(
		'includes/erp/order_bridge.php',
		'includes/fn/order_refund_lines.php',
		'includes/erp/profit.php',
		'includes/erp/api_documents.php',
		'includes/fn/accounting_sync_xero.php',
		'includes/fn/parasut.php',
	);

	foreach ($files as $file) {
		pg_assert_contains('products.selection_type AS product_selection_type', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
