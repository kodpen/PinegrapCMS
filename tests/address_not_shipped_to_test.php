<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a buyer whose address the shop does not ship to: a saved line
 * brought back to a recipient whose shipping is already chosen
 * (includes/fn/cart_restored_shipping.php).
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
function address_not_shipped_test_restore($complete, $goes, $method)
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
function check_shipping_method($properties) { $GLOBALS['asked'] = $properties; return array('status' => $GLOBALS['argv'][5]); }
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
function db_item($sql) { return array('id' => 8, 'address_1' => 'A 1', 'state' => '', 'zip_code' => '34000', 'country' => 'TR', 'arrival_date' => '0000-00-00', 'shipping_method_id' => 5, 'complete' => $GLOBALS['argv'][3]); }
function validate_product_for_destination($id, $country, $state) { return $GLOBALS['argv'][4] === '1'; }
require $argv[2];
$text = pg_cart_restored_shipping_check(8, 41, 'A & B');
echo json_encode(array('text' => $text, 'asked' => $asked, 'priced' => $priced, 'wrote' => $wrote));
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(
		PHP_BINARY, $dir . '/run.php', $dir, PG_FUNCTIONS_DIR . '/includes/fn/cart_restored_shipping.php',
		$complete ? '1' : '0', $goes ? '1' : '0', $method))) . ' 2>&1', $output);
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
	pg_assert_same(array(), $result['wrote'], 'the recipient stays complete');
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
