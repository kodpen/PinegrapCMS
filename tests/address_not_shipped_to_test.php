<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a buyer whose address the shop does not ship to: a saved line
 * brought back to a recipient whose shipping is already chosen
 * (includes/fn/cart_restored_shipping.php), the recipient asked next
 * (includes/fn/checkout_next_recipient.php), and the address step's date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Brings a line back in a PHP process of its own, on a fake db and shipping
// layer. $goes: the product may go to the address; $method: the answer of
// check_shipping_method(). Null when PHP cannot be started again.
function address_not_shipped_test_restore($complete, $goes, $method, $call = 'pg_cart_restored_shipping_check(8, 41, \'A & B\')')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$dir = @tempnam(sys_get_temp_dir(), 'pgnoship');

	if ($dir === false) {
		return null;
	}

	unlink($dir);
	mkdir($dir);

	file_put_contents($dir . '/shipping.php', <<<'PHP'
<?php
function check_shipping_method($properties) { $GLOBALS['asked'] = $properties; return array('status' => $GLOBALS['argv'][5], 'zone' => array('id' => 4)); }
function update_shipping_cost_for_ship_to($id) { $GLOBALS['priced'] = $id; }
PHP
	);

	file_put_contents($dir . '/run.php', <<<'PHP'
<?php
define('PG_FUNCTIONS_DIR', $argv[1]);
$asked = null; $priced = null; $wrote = array();
function h($text) { return htmlspecialchars($text); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function db($sql) { $GLOBALS['wrote'][] = $sql; }
function db_item($sql) { return array('id' => 8, 'address_1' => 'A 1', 'state' => '', 'zip_code' => '34000', 'country' => 'TR', 'arrival_date' => '0000-00-00', 'arrival_date_id' => 0, 'ship_to_name' => 'myself', 'shipping_method_id' => 5, 'complete' => $GLOBALS['argv'][3]); }
function validate_product_for_destination($id, $country, $state) { return $GLOBALS['argv'][4] === '1'; }
require $argv[2];
function db_items($sql) { return array(db_item($sql)); }
function db_values($sql) { return array('41', '70'); }
function db_value($sql) { return '1'; }
function pg_ship_to_active_sql() { return ''; }
function pg_order_item_active_sql() { return ''; }
$text = eval('return ' . $argv[6] . ';');
echo json_encode(array('text' => $text, 'asked' => $asked, 'priced' => $priced, 'wrote' => $wrote));
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(
		PHP_BINARY, $dir . '/run.php', $dir, PG_FUNCTIONS_DIR . '/includes/fn/cart_restored_shipping.php',
		$complete ? '1' : '0', $goes ? '1' : '0', $method, $call))) . ' 2>&1', $output);
	unlink($dir . '/run.php');
	unlink($dir . '/shipping.php');
	rmdir($dir);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('text' => implode("\n", $output), 'asked' => null, 'priced' => null, 'wrote' => null);
}

// The order was placed with a product the shop does not ship to the address:
// only the cost was worked out again when the line came back.
function test_address_not_shipped_restored_line_stops_the_order()
{
	$result = address_not_shipped_test_restore(true, false, 'success');

	if ($result === null) {
		return;
	}

	pg_assert_contains('A &amp; B cannot be delivered to its shipping address', $result['text'], 'the product is named, escaped');
	pg_assert_contains('SET complete = 0 WHERE id = \'8\'', (string) ($result['wrote'][0] ?? ''), 'the recipient is asked again');
	pg_assert_same(null, $result['priced'], 'nothing is priced');
}

function test_address_not_shipped_restored_line_the_method_does_not_carry()
{
	$result = address_not_shipped_test_restore(true, true, 'error');

	if ($result === null) {
		return;
	}

	pg_assert_contains('cannot be used with A &amp; B', $result['text']);
	pg_assert_contains('SET complete = 0', (string) ($result['wrote'][0] ?? ''));
	pg_assert_same(5, $result['asked']['shipping_method_id'] ?? null, 'the method the shopper chose is checked');
}

function test_address_not_shipped_restored_line_that_ships_is_priced()
{
	$result = address_not_shipped_test_restore(true, true, 'success');

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['text']);
	pg_assert_false(strpos(implode('', $result['wrote']), 'complete') !== false, 'the recipient stays complete');
	pg_assert_same(8, $result['priced']);

	$result = address_not_shipped_test_restore(false, false, 'error');
	pg_assert_same('', $result['text'], 'a recipient still to be asked is left alone');
	pg_assert_same(array(), $result['wrote']);
}

function test_address_not_shipped_cart_action_checks_a_restored_line()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');

	pg_assert_contains('pg_cart_restored_shipping_check($_save_line[\'ship_to_id\']', $source);
}

// The method step and the Remove link went on to billing past a recipient
// before the current one that was still without shipping, and the payment
// was then refused.
function test_address_not_shipped_next_recipient()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_recipient.php');

	pg_assert_same(9, pg_checkout_next_recipient_pick(array('4', '9', '12'), 7), 'the one after');
	pg_assert_same(4, pg_checkout_next_recipient_pick(array('4', '6'), 7), 'the first passed over');
	pg_assert_same(0, pg_checkout_next_recipient_pick(array('7'), 7), 'not the one just left');
	pg_assert_same(0, pg_checkout_next_recipient_pick(array(), 7), 'none waits');

	foreach (array('remove_item_from_cart.php', 'shipping_method.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_checkout_next_recipient($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0', $source, $file);
		pg_assert_false(strpos($source, '(complete = 0) AND (id > ?)') !== false, $file . ' keeps no list of its own');
	}

	pg_assert_contains(
		'pg_ship_to_active_sql()',
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_recipient.php'),
		'a recipient holding only saved lines is not asked');
}

// With a requested arrival date, an address no method serves was refused
// with "select a different Requested Arrival Date", which cannot help.
function test_address_not_shipped_date_is_not_blamed()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping_address_and_arrival.php');

	pg_assert_contains('if ($address_served && ($valid_shipping_methods_exist == false)) {', $source);
	pg_assert_same(2, substr_count($source, '$address_served = false;'), 'a product that cannot go there, no method to offer');
}

// A line added to a finished recipient, or its method switched off since, was
// not looked at when the designer cart went on to the checkout, as the
// classic cart does.
function test_address_not_shipped_checkout_checks_every_finished_recipient()
{
	$result = address_not_shipped_test_restore(true, true, 'success', 'pg_cart_checkout_shipping_check(3)');

	if ($result === null) {
		return;
	}

	pg_assert_same(8, $result['priced'], 'shipping that holds is priced again');
	pg_assert_same(1, count($result['wrote']), 'the zone only');
	pg_assert_contains('SET zone_id = \'4\'', (string) ($result['wrote'][0] ?? ''), 'by the zone the method serves now');

	$result = address_not_shipped_test_restore(true, true, 'error', 'pg_cart_checkout_shipping_check(3)');
	pg_assert_contains('SET complete = 0', (string) ($result['wrote'][0] ?? ''), 'the method no longer serves it');

	$result = address_not_shipped_test_restore(true, false, 'success', 'pg_cart_checkout_shipping_check(3)');
	pg_assert_contains('SET complete = 0', (string) ($result['wrote'][0] ?? ''), 'a product that cannot go there');

	pg_assert_contains('pg_cart_checkout_shipping_check($oid);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php'));
}

// The designer cart opened the address step naming no recipient, and that
// page answered "delivery information can only be taken at checkout".
function test_address_not_shipped_cart_names_the_recipient()
{
	$file = PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_recipient.php';

	$run = function ($waiting, $billing_complete, $express, $to) use ($file) {
		$code = 'define("PG_FUNCTIONS_DIR", "x"); define("PATH", "/");'
			. '$_SESSION = array("ecommerce" => array("shipping_address_and_arrival_page_id" => 1, "billing_information_page_id" => 2, "order_preview_page_id" => 3));'
			. 'function get_page_name($id) { return array(1 => "address", 2 => "billing", 3 => "preview")[$id]; }'
			. 'function pg_live_page_name($id) { return get_page_name($id); }'
			. 'function encode_url_path($name) { return $name; }'
			. 'function pg_checkout_page_is_express($id) { return ' . var_export($express, true) . '; }'
			. 'function pg_checkout_next_page_id($step, $page, $next) { return $next; }'
			. 'function pg_ship_to_active_sql() { return ""; }'
			. 'function db_values($sql) { return ' . var_export($waiting, true) . '; }'
			. 'function db_value($sql) { return ' . var_export($billing_complete, true) . '; }'
			. 'require ' . var_export($file, true) . ';'
			. 'echo pg_cart_checkout_url(5, ' . var_export($to, true) . ', 9);';

		return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
	};

	if (!function_exists('shell_exec') || (PHP_BINARY === '')) {
		return;
	}

	pg_assert_same('/address?ship_to_id=7', $run(array('7', '9'), '0', false, '/address'), 'the first without shipping');
	pg_assert_same('/billing', $run(array(), '0', false, '/address'), 'every recipient has its shipping');
	pg_assert_same('/preview', $run(array(), '1', false, '/address'), 'the billing information is there too');
	pg_assert_same('/address', $run(array('7'), '0', true, '/address'), 'an express order page takes every recipient');
	pg_assert_same('/other', $run(array('7'), '0', false, '/other'), 'any other page is left');

	pg_assert_contains('$send_to = pg_cart_checkout_url($oid, $checkout_to', (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php'));
}
