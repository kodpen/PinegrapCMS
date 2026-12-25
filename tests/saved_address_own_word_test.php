<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The customer's own address book entry under the word of another language
 * ("kendime" on a site that is English now) is still their own: the shipping
 * forms start with it, the steps update it instead of adding a second one,
 * and the recipient lists do not offer it as another person
 * (pg_account_saved_address(), initialize_recipients(), add_recipient()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

function _saved_own_row($id, $name)
{
	return array('id' => $id, 'ship_to_name' => $name, 'address_1' => 'Street ' . $id);
}

function test_saved_address_own_entry_of_another_language()
{
	$rows = array(_saved_own_row(9, 'Ayşe'), _saved_own_row(7, 'kendime'), _saved_own_row(4, 'mich selbst'));

	$found = pg_own_saved_address_pick($rows, 'myself');
	pg_assert_same(7, $found['id'] ?? 0, 'the first own entry, the newest');
	pg_assert_same(null, pg_own_saved_address_pick($rows, 'Mum'), 'a person has only the entry of that name');
	pg_assert_same(null, pg_own_saved_address_pick(array($rows[0]), 'myself'), 'another person is not the customer');
	pg_assert_same(null, pg_own_saved_address_pick(array(), 'myself'), 'no entry');
}

// The recipient list of the session after the function at $call ran, for an
// account whose address book holds $names.
function _saved_own_recipients($names, $call)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php'));
	$functions = '';

	foreach (array('initialize_recipients', 'add_recipient') as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		$functions .= substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
	}

	$code = 'define("PG_FUNCTIONS_DIR", $argv[1]); define("USER_LOGGED_IN", true); define("ECOMMERCE_SHIPPING", true); define("ECOMMERCE_RECIPIENT_MODE", "multi-recipient");'
		. '$GLOBALS["rows"] = json_decode($argv[2], true);'
		. 'function lang($t) { if (!is_array($t)) return $t; return (($t["language"] ?? "") === "tr") ? "kendime" : $t["string"]; }'
		. 'function pg_software_languages() { return array("en" => 1, "tr" => 1); }'
		. 'function db_q($sql, $values = array()) { return strpos($sql, "FROM user") !== false ? "user" : "book"; }'
		. 'function pg_test_fetch($r) { if ($r === "user") return array("user_id" => 1); $n = array_shift($GLOBALS["rows"]); return ($n === null) ? null : array("ship_to_name" => $n); }'
		. 'function pg_email_address_sql($column, $address) { return $column . " = \'" . $address . "\'"; }'
		. '$_SESSION = array("sessionusername" => "ada", "ecommerce" => array("recipients" => array()));'
		. str_replace('mysqli_fetch_assoc(', 'pg_test_fetch(', $functions)
		. $call . ' echo json_encode($_SESSION["ecommerce"]["recipients"]);';
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg(json_encode($names)) . ' 2>&1', $out);

	return implode("\n", $out);
}

function test_saved_address_own_entry_is_no_other_recipient()
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return;
	}

	pg_assert_same('["Mum"]', _saved_own_recipients(array('kendime', 'Mum', 'myself'), 'initialize_recipients();'), 'from the address book');
	pg_assert_same('["Mum"]', _saved_own_recipients(array(), 'add_recipient("kendime"); add_recipient("Myself"); add_recipient("Mum");'), 'from the cart');
}

function test_saved_address_steps_look_it_up_the_same_way()
{
	pg_assert_contains('$row = pg_account_saved_address((int) USER_ID, (string) $ship_to_name);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping_address_and_arrival.php'), 'the shipping step updates that entry');
	pg_assert_contains("!pg_account_saved_address((int) \$user_id, (string) \$ship_to['ship_to_name'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php'), 'the completion adds no second one');
}
