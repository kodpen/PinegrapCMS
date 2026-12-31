<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One invoice for the selected orders, from Orders without an Invoice
 * (includes/fn/erp_orders_one_invoice.php): what its window shows before
 * anything is written, the orders its confirm posts, and what the list says
 * after. The review runs in a PHP process of its own against stand-ins for
 * the ERP readers. The orders are invented.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_orders_one_invoice.php');
require_once(__DIR__ . '/helpers/php_run.php');

function erp_orders_one_invoice_test_refused($number, $error)
{
	return array('order_id' => $number + 7000, 'order_number' => $number, 'error_key' => 'k', 'error' => $error);
}

function erp_orders_one_invoice_test_review($more = array())
{
	return $more + array(
		'error' => '',
		'rows' => array(
			array('order_id' => 8001, 'number' => 1001, 'day' => '2026-11-02', 'total' => 16650),
			array('order_id' => 8002, 'number' => 1002, 'day' => '2026-11-09', 'total' => 15950),
		),
		'sum' => 32600,
		'currency' => 'USD',
		'account' => 'Corner <Cafe>',
		'opened' => '',
		'refused' => array(),
	);
}

function test_erp_orders_one_invoice_names_every_refused_order()
{
	$refused = array(erp_orders_one_invoice_test_refused(1005, 'Paid.'), erp_orders_one_invoice_test_refused(1006, 'Another account.'), erp_orders_one_invoice_test_refused(1007, 'Paid.'));

	pg_assert_same(array('#1005, #1007: Paid.', '#1006: Another account.'), pg_erp_one_invoice_refused_texts($refused));
	pg_assert_same(array(), pg_erp_one_invoice_refused_texts(array()));
	pg_assert_same(array('No such order.'), pg_erp_one_invoice_refused_texts(array(erp_orders_one_invoice_test_refused(0, 'No such order.'))), 'an order without a number');

	$many = array();

	for ($number = 1; $number <= 50; $number++) {
		$many[] = erp_orders_one_invoice_test_refused($number, 'Paid.');
	}

	$text = implode(' ', pg_erp_one_invoice_refused_texts($many));
	pg_assert_contains('#1, ', $text);
	pg_assert_contains('#50: Paid.', $text, 'none is cut');
}

function test_erp_orders_one_invoice_refuses_posted_orders_it_cannot_read()
{
	pg_assert_same(array(8001, 8002), pg_erp_one_invoice_posted_ids('8001,8002'));

	foreach (array(null, '', array('8001'), '0,1', '8001,', '8001, 8002', "8001\n", '8001;8002', '-1,2') as $posted) {
		pg_assert_same(null, pg_erp_one_invoice_posted_ids($posted), json_encode($posted));
	}
}

// The window's bodies, drawn with stand-ins for what needs a database.
function erp_orders_one_invoice_test_bodies(array $reviews)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function lang($text) { return is_array($text) ? str_replace("{var:1}", $text["vars"][0], $text["string"]) : $text; }
function pg_format_number($number, $decimals = 2) { return number_format($number, $decimals); }
function prepare_form_data_for_output($value, $type, $html = true) { return "day " . $value; }
function erp_money_out_currency($amount, $currency) { return $currency . " " . number_format($amount / 100, 2, ".", ""); }
require $pg_dir . "/includes/fn/erp_orders_one_invoice.php";
echo json_encode(array_map(function ($review) { return pg_erp_one_invoice_dialog_body($review, "2026-12-31", "PGF"); }, ' . var_export($reviews, true) . '));');
}

function test_erp_orders_one_invoice_window_shows_what_will_be_written()
{
	$paid = array(erp_orders_one_invoice_test_refused(1005, 'Paid <b>.'));
	$bodies = erp_orders_one_invoice_test_bodies(array(
		erp_orders_one_invoice_test_review(array('refused' => $paid)),
		erp_orders_one_invoice_test_review(array('opened' => '2026-12-02')),
		erp_orders_one_invoice_test_review(array('error' => 'Fewer than two.', 'refused' => $paid)),
	));

	if ($bodies === null) {
		return;
	}

	foreach (array('data-one-invoice="2"', 'name="orders" value="8001,8002"', '#1001', 'day 2026-11-02', 'USD 166.50', 'USD 326.00', 'Corner &lt;Cafe&gt;', 'day 2026-12-31', 'PGF', '#1005: Paid &lt;b&gt;.') as $text) {
		pg_assert_contains($text, $bodies[0]);
	}

	pg_assert_same(false, strpos($bodies[0], 'theme-warning'), 'no opening balance, no warning');
	pg_assert_contains('theme-warning', $bodies[1]);
	pg_assert_contains('day 2026-12-02', $bodies[1]);
	pg_assert_contains('data-one-invoice="0"', $bodies[2], 'the confirm stays closed');
	pg_assert_contains('Fewer than two.', $bodies[2]);
	pg_assert_contains('#1005: Paid &lt;b&gt;.', $bodies[2]);
	pg_assert_same(false, strpos($bodies[2], 'name="orders"'));
}

function test_erp_orders_one_invoice_says_what_came_of_it()
{
	$written = pg_erp_one_invoice_result(array('success' => true, 'invoice_id' => 4, 'full_number' => 'PGF<1>', 'order_ids' => array(8001, 8002), 'refused' => array(erp_orders_one_invoice_test_refused(1009, 'Paid.')), 'error' => ''));

	pg_assert_same(array('notice', 'warning'), array_column($written, 'type'));
	pg_assert_contains('edit_erp_invoice.php?id=4">PGF&lt;1&gt;</a>', $written[0]['html']);
	pg_assert_same('#1009: Paid.', $written[1]['html']);

	$failed = pg_erp_one_invoice_result(array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'order_ids' => array(), 'refused' => array(erp_orders_one_invoice_test_refused(1009, 'Paid.')), 'error' => 'Fewer <than> two.'));

	pg_assert_same(array('error', 'error'), array_column($failed, 'type'));
	pg_assert_contains('Fewer &lt;than&gt; two.', $failed[0]['html']);
}

// The review reads no order when the count alone refuses, and refuses what
// the writer would refuse.
function test_erp_orders_one_invoice_review_asks_what_the_writer_asks()
{
	$seen = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
define("ERP_INVOICE_ORDERS_MAX", 50);
$read = 0; $ready = true; $left = array(1, 2, 3); $wrong = 0;
function erp_notice_key($key, $vars = array()) { return $key . ($vars ? ":" . implode(",", $vars) : ""); }
function erp_notice_text($key) { return $key; }
function erp_invoice_order_ids($ids) { return array_values(array_unique($ids)); }
function erp_invoice_order_count_refusal($count) { return ($count < 2) ? "too_few" : (($count > 50) ? "too_many" : ""); }
function erp_invoice_line_orders_ready() { return $GLOBALS["ready"]; }
function erp_invoice_orders_review($ids) {
	$GLOBALS["read"]++; $orders = array(); $items = array();
	foreach ($GLOBALS["left"] as $id) { $orders[$id] = array("order_number" => 900 + $id, "order_date" => mktime(12, 0, 0, 11, $id, 2026)); $items[$id] = array(); }
	return array("order_ids" => $GLOBALS["left"], "orders" => $orders, "items" => $items, "account_id" => 7, "currency" => "USD", "refused" => array("r"));
}
function erp_order_invoice_build($order, $items) { return array("totals" => array("grand_total" => 1000), "expected" => ($order["order_number"] === $GLOBALS["wrong"]) ? 999 : 1000); }
function db_value($sql) { return "Cafe"; }
' . "
\$source = (string) file_get_contents(\$pg_dir . '/includes/fn/erp_orders_one_invoice.php');
\$start = strpos(\$source, 'function pg_erp_one_invoice_review(');
\$part = substr(\$source, \$start, strpos(\$source, \"\\n}\\n\", \$start) + 3 - \$start);
" . '
function erp_openings_dates($id) { return array(); }
function erp_opening_covers_day($id, $day, $openings) { return ($day <= "2026-11-02") ? "2026-11-02" : ""; }
eval(str_replace("require_once(PG_FUNCTIONS_DIR . \'/includes/fn/erp_openings.php\');", "", $part));
$out = array("over" => array(pg_erp_one_invoice_review(null)["error"], pg_erp_one_invoice_review(range(1, 51))["error"], pg_erp_one_invoice_review(array(5, 5))["error"], $read));
$ready = false; $out["old"] = array(pg_erp_one_invoice_review(array(1, 2))["error"], $read);
$ready = true; $all = pg_erp_one_invoice_review(array(1, 2, 3));
$out["all"] = array($all["error"], array_column($all["rows"], "number"), $all["sum"], $all["account"], $all["opened"], $all["refused"]);
$wrong = 902; $out["wrong"] = pg_erp_one_invoice_review(array(1, 2, 3))["error"];
$left = array(1); $few = pg_erp_one_invoice_review(array(1, 2, 3)); $out["few"] = array($few["error"], $few["rows"], $few["refused"]);
echo json_encode($out);');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(
		'over' => array('too_many', 'too_many', 'too_few', 0),
		'old' => array('orders_need_update', 0),
		'all' => array('', array(901, 902, 903), 3000, 'Cafe', '2026-11-02', array('r')),
		'wrong' => 'orders_total_mismatch:902',
		'few' => array('orders_too_few', array(), array('r')),
	), $seen);
}

// The screen and its window write through the one function, and only for who
// may write in the ERP.
function test_erp_orders_one_invoice_writes_through_one_function()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_orders_to_invoice.php');
	$window = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_orders_one_invoice.php');

	pg_assert_same(1, substr_count($screen, 'erp_invoice_from_orders('));
	pg_assert_same(0, preg_match('/\b(?:INSERT INTO|UPDATE|DELETE FROM)\b/', $screen . $window));

	$action = strpos($screen, "if (\$action === 'one_invoice')");
	pg_assert_same(true, ($action !== false) && (strpos($screen, "validate_erp_access(\$user, 'write')") < $action) && (strpos($screen, 'validate_token_field()') < $action));
}
