<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address an ERP account is opened with
 * (includes/erp/accounts.php): both address lines of the contact, as of an
 * order's billing block, and an address longer than an account holds
 * refused with its reason, never cut. Run in a PHP process of its own with a
 * fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// $contact is contact 5; $body fills $out. $GLOBALS['written'] holds every
// statement that writes. Null when PHP cannot be started.
function erp_account_whole_address_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpaddress');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_ERP_ENTRY', true);
define('ERP_ENABLED', true);

$contact = array('id' => '5', 'first_name' => 'Ada', 'last_name' => 'Byron', 'company' => 'Engine Ltd', 'email_address' => 'ada@example.test', 'business_phone' => '1',
	'mobile_phone' => '', 'business_address_1' => ' Pier 4 ', 'business_address_2' => ' Floor 3 No 12 ', 'business_city' => 'Hamburg', 'business_state' => '',
	'business_zip_code' => '20095', 'business_country' => 'DE', 'tax_number' => '', 'tax_office' => '');
$order = array('id' => '9', 'contact_id' => '5', 'billing_address_1' => str_repeat('a', 200), 'billing_address_2' => str_repeat('b', 200), 'billing_city' => 'Hamburg');
$GLOBALS['written'] = array();

function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $text['vars'], 2, ''), $text['string']) : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function log_activity($text, $user = '') {}
function erp_db_error() { return 'db error'; }
function erp_query($sql) { $GLOBALS['written'][] = $sql; return true; }
function erp_insert_id() { return 80; }
function pg_schema_has($table, $column) { return true; }
function db_items($sql) { return (strpos($sql, 'DISTINCT orders.contact_id') !== false) ? array(array('contact_id' => '5'), array('contact_id' => '6')) : array(); }
function db_item($sql) { return (strpos($sql, "FROM contacts WHERE id = '5'") !== false) ? $GLOBALS['contact'] : null; }
function db_value($sql)
{
	if (strpos($sql, 'COUNT(*) FROM countries') !== false) { return 1; }
	if (strpos($sql, 'FROM countries') !== false) { return 'DE'; }
	return '';
}

$GLOBALS['contact_accounts'] = array();
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_since_none.php';
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/erp/accounts.php';
$out = null;
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho json_encode(\$out);");
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the run answers: ' . substr(implode("\n", $output), 0, 400));

	return is_array($result) ? $result : null;
}

function test_erp_account_takes_both_address_lines_of_a_contact()
{
	$run = erp_account_whole_address_run('$ask = function () { return erp_account_data_from_contact(5)["address"]; };'
		. ' $out[] = $ask(); $contact["business_address_2"] = ""; $out[] = $ask();'
		. ' $contact["business_address_1"] = ""; $contact["business_address_2"] = "Floor 3"; $out[] = $ask(); $contact["business_address_2"] = null; $out[] = $ask();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Pier 4 Floor 3 No 12', 'Pier 4', 'Floor 3', ''), $run, 'the two lines are one address');
}

function test_erp_account_save_refuses_an_address_it_cannot_hold()
{
	$run = erp_account_whole_address_run('$long = erp_account_save(array("title" => "Engine Ltd", "address" => str_repeat("ş", 256)));'
		. ' $out = array($long, count($GLOBALS["written"]), erp_account_address_too_long(" " . str_repeat("ş", 255) . " "), erp_account_address_too_long(str_repeat("ş", 256)));');

	if ($run === null) {
		return;
	}

	pg_assert_same(false, $run[0]['success']);
	pg_assert_contains('Engine Ltd', $run[0]['error'], 'the account is named');
	pg_assert_contains('255', $run[0]['error'], 'and the limit');
	pg_assert_same(0, $run[1], 'nothing is written');
	pg_assert_same(array(false, true), array($run[2], $run[3]), 'characters are counted, not bytes');
}

// The caller tells a long address from a contact that is gone.
function test_erp_account_for_contact_says_the_address_is_too_long()
{
	$run = erp_account_whole_address_run('$contact["business_address_1"] = str_repeat("a", 200); $contact["business_address_2"] = str_repeat("b", 200);'
		. ' $out[] = array(erp_account_for_contact(5, 0, null, $said), $said); $out[] = array(erp_account_for_contact(6, 0, null, $said), $said);'
		. ' $contact["business_address_1"] = $contact["business_address_2"] = ""; $out[] = array(erp_account_for_contact(5, 0, $order, $said), $said);'
		. ' $out[] = count($GLOBALS["written"]);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 'Engine Ltd'), $run[0], 'the contact\'s own lines');
	pg_assert_same(array(0, ''), $run[1], 'a contact that is gone');
	pg_assert_same(array(0, 'Engine Ltd'), $run[2], 'the order\'s billing lines');
	pg_assert_same(0, $run[3], 'nothing is written');
}

function test_erp_accounts_sync_names_the_long_addresses()
{
	$run = erp_account_whole_address_run('$contact["business_address_1"] = str_repeat("a", 200); $contact["business_address_2"] = str_repeat("b", 200); $out = erp_accounts_sync_contacts();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('created' => 0, 'skipped' => 1, 'long_address' => array('Engine Ltd')), $run);
}

// A form filled on save: the long address stays out as a whole and the
// screen says so, beside what it says of the tax number.
function test_erp_account_filled_from_contact_leaves_a_long_address_out()
{
	$run = erp_account_whole_address_run('$ask = function ($data) { $data = erp_account_data_filled_from_contact($data + array("title" => "T", "country_code" => "DE"), 5, $said); return array($data["address"] ?? "", $data["city"] ?? "", $said); };'
		. ' $out[] = $ask(array()); $contact["business_address_1"] = str_repeat("a", 250); $out[] = $ask(array()); $out[] = $ask(array("address" => "Typed"));'
		. ' $contact["tax_number"] = "?"; $out[] = $ask(array());');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Pier 4 Floor 3 No 12', 'Hamburg', ''), $run[0]);
	pg_assert_same(array('', ''), array($run[1][0], $run[1][1]), 'the address moves as a whole');
	pg_assert_contains('255', $run[1][2]);
	pg_assert_same(array('Typed', '', ''), $run[2], 'a typed address stays, with nothing to say');
	pg_assert_contains('address was not filled in', $run[3][2]);
	pg_assert_contains('tax number was not filled in', $run[3][2], 'both are said');
}

// The order's invoice and its rehearsal through the API give the reason.
function test_erp_order_invoice_says_the_address_is_too_long()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

	pg_assert_contains('255', erp_notice_text(erp_notice_key('account_address_long', array(255))));

	foreach (array('order_bridge', 'api_documents') as $file) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php'), "'account_address_long', array(erp_account_address_max())") !== false, $file);
	}
}

// A household's address stands under Home on its card. A firm's account and a
// card with any part of a business address take nothing from there, and an
// order's billing address goes before it, as before an empty card.
function test_erp_account_of_a_person_takes_the_home_address()
{
	$run = erp_account_whole_address_run('foreach (array("address_1", "address_2", "city", "state", "zip_code", "country") as $part) { $contact["business_" . $part] = ""; }'
		. ' $contact = array("company" => "", "business_phone" => "", "home_address_1" => "Oak Street 11", "home_address_2" => "Flat 2", "home_city" => "Bremen", "home_state" => "", "home_zip_code" => "28195", "home_country" => "at", "home_phone" => "7") + $contact;'
		. ' $ask = function ($order = null) { $data = erp_account_data_for_contact(5, $order); return array($data["address"], $data["city"], $data["postcode"], $data["country_code"], $data["phone"]); };'
		. ' $out[] = $ask(); $out[] = $ask(array("billing_address_1" => "Pier 9", "billing_city" => "Hamburg", "billing_zip_code" => "20095", "billing_country" => "DE")); $out[] = $ask(array("billing_city" => "Hamburg"));'
		. ' $contact["business_country"] = "DE"; $out[] = $ask()[0]; $contact["business_city"] = "Hamburg"; $out[] = $ask()[0];'
		. ' $contact["business_city"] = ""; $contact["company"] = "Engine Ltd"; $out[] = $ask()[0];');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Oak Street 11 Flat 2', 'Bremen', '28195', 'AT', '7'), $run[0], 'the home address and phone');
	pg_assert_same(array('Pier 9', 'Hamburg', '20095', 'DE', '7'), $run[1], 'the billing address goes first');
	pg_assert_same('Oak Street 11 Flat 2', $run[2][0], 'an order without a street');
	pg_assert_same('Oak Street 11 Flat 2', $run[3], 'a country alone is no address');
	pg_assert_same('', $run[4], 'a business address in part');
	pg_assert_same('', $run[5], 'a firm');
}
