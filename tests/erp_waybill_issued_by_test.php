<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a delivery note drawn again (includes/erp/waybills.php): it names
 * the company it was issued by, and one refused because the customer's
 * address is longer than an account holds says so. Run in a PHP process of
 * its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// $body fills $out. $GLOBALS['written'] holds every statement that writes.
// Null when PHP cannot be started.
function erp_waybill_issued_by_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpwaybill');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_ERP_ENTRY', true);
define('ERP_ENABLED', true);
define('ORGANIZATION_NAME', 'New Ltd');
define('ORGANIZATION_ADDRESS_1', '5 New Road');
define('ERP_SELLER_VKN', '2222222222');
define('ERP_WEB_ADDRESS', 'https://new.example.test');
define('FILE_DIRECTORY_PATH', sys_get_temp_dir());

require PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php';
$old = array('organization_name' => 'Old Ltd', 'organization_address_1' => '1 Old Street', 'erp_seller_vkn' => '1111111111', 'erp_seller_tax_office' => 'Old Office');
$history = pg_company_history_add('', $old, 2000);
$waybill = array('id' => '3', 'account_id' => '4', 'account_title' => 'Ada', 'order_id' => '0', 'order_number' => null, 'invoice_id' => '0', 'invoice_number' => null,
	'invoice_status' => null, 'full_number' => 'PGFS2026000000001', 'issue_date' => '2030-01-01', 'ship_date' => '2030-01-01', 'ship_time' => '00:00:00', 'carrier_title' => '',
	'carrier_vkn' => '', 'plate' => '', 'driver_name' => '', 'driver_tckn' => '', 'notes' => '', 'status' => 'cancelled', 'ship_to_title' => 'Ada', 'ship_to_address' => 'Pier 4',
	'ship_to_district' => '', 'ship_to_city' => '', 'ship_to_state' => '', 'ship_to_country' => 'DE', 'created_at' => '1000', 'updated_at' => '3000');
$order = array('id' => '9', 'contact_id' => '5', 'status' => 'complete', 'erp_account_id' => '0', 'billing_address_1' => str_repeat('a', 200), 'billing_address_2' => str_repeat('b', 200), 'billing_city' => 'Hamburg');
$contact = array('id' => '5', 'first_name' => 'Ada', 'last_name' => 'Byron', 'company' => 'Engine Ltd', 'email_address' => 'ada@example.test', 'business_phone' => '1',
	'mobile_phone' => '', 'business_address_1' => '', 'business_address_2' => '', 'business_city' => '', 'business_state' => '',
	'business_zip_code' => '', 'business_country' => 'DE', 'tax_number' => '', 'tax_office' => '');
$GLOBALS['written'] = array();

function pg_tr_held_language() { return ''; }
function lang($text) { return isset($text['info']) ? 'en' : (is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) ($text['vars'] ?? array()), 2, ''), $text['string']) : (string) $text); }
function escape($value) { return addslashes((string) $value); }
function log_activity($text, $user = '') {}
function prepare_form_data_for_output($value) { return $value; }
function waf_table_has_column() { return true; }
function pg_schema_has($table) { return $table !== 'order_item_proofs'; }
function pg_config_text($name) { return ($name === 'company_history') ? $GLOBALS['history'] : ''; }
function erp_db_error() { return 'db error'; }
function erp_query($sql) { $GLOBALS['written'][] = $sql; return true; }
function erp_insert_id() { return 80; }
function db_items($sql) { return (strpos($sql, 'FROM order_items') !== false) ? array(array('product_id' => '1', 'product_name' => 'Mug', 'quantity' => '1', 'ship_to_id' => '0', 'short_description' => '')) : array(); }
function db_values($sql) { return array(); }
function db_item($sql)
{
	if (strpos($sql, 'FROM erp_waybills') !== false) { return $GLOBALS['waybill']; }
	if (strpos($sql, 'FROM orders') !== false) { return $GLOBALS['order']; }
	return (strpos($sql, "FROM contacts WHERE id = '5'") !== false) ? $GLOBALS['contact'] : null;
}
function db_value($sql)
{
	if (strpos($sql, 'COUNT(*) FROM countries') !== false) { return 1; }
	if (strpos($sql, 'FROM countries') !== false) { return 'DE'; }
	return '';
}


require PG_FUNCTIONS_DIR . "/includes/erp/document.php";
require PG_FUNCTIONS_DIR . '/includes/erp/accounts.php';
require PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/erp/waybills.php';
$out = null;
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho json_encode(\$out);");
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the run answers: ' . substr(implode("\n", $output), 0, 600));

	return is_array($result) ? $result : null;
}

// The note was saved at 1000, the company changed at 2000. The date typed on
// the note is later than both and does not move the moment.
function test_erp_waybill_names_the_company_it_was_issued_by()
{
	$run = erp_waybill_issued_by_run('$ask = function () { return erp_waybill_document_data(3)["seller"]; };'
		. ' $out[] = $ask(); $waybill["created_at"] = "2000"; $out[] = $ask(); $waybill["created_at"] = "1000"; $history = ""; $out[] = $ask();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Old Ltd', '1 Old Street', '1111111111', 'Old Office'),
		array($run[0]['title'], $run[0]['address_1'], $run[0]['vkn'], $run[0]['tax_office']), 'the company as it was');
	pg_assert_same('', $run[0]['logo_url'], 'with the logo it had: none');
	pg_assert_same('https://new.example.test', $run[0]['web_address'], 'the web address is a contact detail');
	pg_assert_same('New Ltd', $run[1]['title'], 'a note saved after the change');
	pg_assert_same('New Ltd', $run[2]['title'], 'nothing kept');
}

// Saved and rehearsed (the API's dry run) alike.
function test_erp_waybill_of_an_order_says_the_address_is_too_long()
{
	$run = erp_waybill_issued_by_run('foreach (array(true, false) as $open) { $out[] = erp_waybill_data_from_order(9, 1, $open)["error"]; }'
		. ' $out[] = count($GLOBALS["written"]); $order["billing_address_2"] = ""; $out[] = erp_waybill_data_from_order(9, 1, false)["error"];'
		. ' $contact = null; foreach (array(true, false) as $open) { $out[] = erp_waybill_data_from_order(9, 1, $open)["error"]; }');

	if ($run === null) {
		return;
	}

	foreach (array('saved' => $run[0], 'rehearsed' => $run[1]) as $what => $error) {
		pg_assert_contains('the address is longer than 255 characters', $error, $what);
	}

	pg_assert_same(0, $run[2], 'nothing is written');
	pg_assert_same('', $run[3], 'an address that fits');
	pg_assert_contains('no longer exists', $run[4], 'a contact that is gone');
	pg_assert_contains('no longer exists', $run[5], 'rehearsed too');
}
