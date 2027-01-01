<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer a delivery note names (includes/erp/waybills.php):
 * the note keeps the account's name, tax details and address as they were
 * when it was saved, and one saved before the copy existed reads the account
 * as it is today. The document part runs in a PHP process of its own with a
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

// $body fills $out. $save() writes a note for the account $account and
// returns the row its INSERT holds; $draw($row) returns the customer that
// note's document prints. Null when PHP cannot be started.
function erp_waybill_customer_kept_run($body)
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
define('ERP_WAYBILL_SERIES', 'DN');
define('ORGANIZATION_NAME', 'Hafen GmbH');
define('ORGANIZATION_COUNTRY', 'Germany');
define('FILE_DIRECTORY_PATH', sys_get_temp_dir());

$account = array('id' => '4', 'title' => 'Alpen Handel GmbH', 'tax_number' => 'ATU12345678', 'tax_office' => '', 'address' => ' Ringstraße 7 ',
	'district' => '', 'city' => 'Wien', 'state' => '', 'country_code' => 'AT', 'postcode' => '1010', 'email' => 'office@example.test');
$moved = array('title' => 'Donau Handel AG', 'tax_number' => 'ATU99999999', 'tax_office' => 'Linz', 'address' => 'Hauptplatz 1', 'district' => 'Mitte',
	'city' => 'Linz', 'state' => 'Upper Austria', 'country_code' => 'DE', 'postcode' => '4020') + $account;
$has_copy = true;
$note = null;
$insert = '';

function lang($text) { return is_array($text) ? (string) ($text['string'] ?? '') : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function log_activity($text, $user = '') {}
function prepare_form_data_for_output($value) { return $value; }
function waf_table_has_column($table, $column) { return $GLOBALS['has_copy'] || (strpos($column, 'account_') !== 0); }
function pg_config_text($name) { return ''; }
function pg_tr_held_language() { return ''; }
function pg_request_row_values($row) { return is_array($row) ? array_filter($row, 'is_scalar') : array(); }
function pg_geo_country_label_site($code) { return ($code === 'AT') ? 'Austria' : (string) $code; }
function erp_db_error() { return 'stopped'; }
function erp_tx_begin() { return true; }
function erp_tx_rollback() {}
function erp_next_number() { return array('success' => true, 'number' => 1, 'year' => 2030, 'full' => 'DN2030000000001', 'error' => ''); }
// The note's INSERT is kept and refused, so nothing after it needs a database.
function erp_query($sql) { $GLOBALS['insert'] = $sql; return false; }
function db_items($sql) { return array(); }
function db_item($sql)
{
	if (strpos($sql, 'FROM erp_accounts') !== false) { return $GLOBALS['account']; }
	if (strpos($sql, 'FROM erp_waybills') === false) { return null; }

	// As MySQL and PHP answer: the note's columns, then the named ones, the
	// last of a name winning.
	$row = $GLOBALS['note'];
	preg_match('/a\.title AS (\w+)/', $sql, $alias);
	$row[$alias[1]] = $GLOBALS['account']['title'] ?? null;
	return $row;
}
function db_value($sql) { return (strpos($sql, 'COUNT(*) FROM countries') !== false) ? 1 : ((strpos($sql, 'FROM countries') !== false) ? 'DE' : ''); }

require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/erp/document.php';
require PG_FUNCTIONS_DIR . '/includes/erp/accounts.php';
require PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require PG_FUNCTIONS_DIR . '/includes/erp/waybills.php';

$save = function () {
	$GLOBALS['insert'] = '';
	$made = erp_waybill_create(array('account_id' => 4, 'issue_date' => '2030-01-01', 'ship_date' => '2030-01-01', 'ship_to_title' => 'Pier 4', 'ship_to_address' => 'Kai 4',
		'ship_to_city' => 'Hamburg', 'ship_to_country' => 'DE', 'lines' => array(array('description' => 'Mug', 'quantity' => '1', 'unit_code' => 'C62'))));

	if ($GLOBALS['insert'] === '') { echo 'not saved: ' . $made['error']; }

	preg_match_all("/(\w+) = '((?:[^'\\\\]|\\\\.)*)'/", $GLOBALS['insert'], $pairs);
	return array_map('stripslashes', array_combine($pairs[1], $pairs[2]));
};
$draw = function ($row) {
	$GLOBALS['note'] = $row + array('id' => '3', 'order_number' => null, 'order_exists' => null, 'invoice_number' => null, 'invoice_status' => null);
	return erp_waybill_document_data(3)['account'];
};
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

// A German store's note to an Austrian firm: a postcode, no province.
function test_erp_waybill_keeps_the_customer_it_was_written_for()
{
	$run = erp_waybill_customer_kept_run('$row = $save(); $out["row"] = $row; $out["before"] = $draw($row); $account = $moved; $out["after"] = $draw($row);'
		. ' $out["next"] = $draw($save()); $account = null; $out["gone"] = $draw($row);');

	if ($run === null) {
		return;
	}

	pg_assert_same('Ringstraße 7', $run['row']['account_address'] ?? null, 'the copy is in the INSERT, trimmed');
	pg_assert_same('Alpen Handel GmbH', $run['after']['title'], 'the name it was written for');
	pg_assert_same('ATU12345678', $run['after']['tax_number']);
	pg_assert_same('', $run['after']['tax_office'], 'a tax office given later is not the note\'s');
	pg_assert_same('', $run['after']['state'], 'nor a state');
	pg_assert_contains('1010', $run['after']['locality']);
	pg_assert_contains('Austria', $run['after']['locality']);
	pg_assert_same($run['before'], $run['after'], 'the whole customer stands');
	pg_assert_same('Donau Handel AG', $run['next']['title'], 'a note saved after the change');
	pg_assert_same($run['before'], $run['gone'], 'and with the account gone');
}

function test_erp_waybill_keeps_a_customer_with_a_state()
{
	$run = erp_waybill_customer_kept_run('$account = array("title" => "O\'Neil & Sons, Inc.", "tax_number" => "12-3456789", "address" => "500 Congress Ave", "city" => "Austin", "state" => "TX", "country_code" => "US", "postcode" => "78701") + $account;'
		. ' $row = $save(); $account = $moved; $out = $draw($row);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array("O'Neil & Sons, Inc.", '500 Congress Ave', 'Austin', 'TX', 'US', '78701'),
		array($run['title'], $run['address'], $run['city'], $run['state'], $run['country'], $run['postcode']));
	pg_assert_contains('TX', $run['locality']);
}

// Saved before the copy existed, and saved by code that is ahead of the
// site's upgrade.
function test_erp_waybill_without_a_copy_reads_the_account_as_it_is()
{
	$run = erp_waybill_customer_kept_run('$row = $save(); foreach ($row as $name => $value) { if (strpos($name, "account_") === 0 && $name !== "account_id") { $row[$name] = ""; } }'
		. ' $has_copy = false; $bare = $save(); $out["names"] = array_keys($bare); $account = $moved; $out["old"] = $draw($row); $out["bare"] = $draw($bare);');

	if ($run === null) {
		return;
	}

	pg_assert_true(in_array('account_id', $run['names'], true) && !in_array('account_title', $run['names'], true), 'no column is named that is not there');
	pg_assert_same('Donau Handel AG', $run['old']['title'], 'an older note');
	pg_assert_same(array('Hauptplatz 1', 'Mitte', 'Linz', 'Upper Austria', '4020', 'Linz'),
		array($run['old']['address'], $run['old']['district'], $run['old']['city'], $run['old']['state'], $run['old']['postcode'], $run['old']['tax_office']), 'with today\'s address');
	pg_assert_same($run['old'], $run['bare'], 'a note of a site not upgraded yet');
}

// The screens, the drawer, the files and the API show one name.
function test_erp_waybill_account_title_is_the_copy_or_the_live_one()
{
	$run = erp_waybill_customer_kept_run('foreach (array(array("account_title" => "Old", "live_account_title" => "New"), array("account_title" => " ", "live_account_title" => "New"),'
		. ' array("live_account_title" => "New"), array("live_account_title" => null)) as $row) { $out[] = erp_waybill_account_title($row); }');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Old', 'New', 'New', ''), $run);
}

// A read of w.* that calls the live name account_title hides the copy.
function test_erp_waybill_reads_do_not_hide_the_copy()
{
	foreach (array('includes/erp/waybills.php', 'includes/erp/api_resources.php', 'includes/erp/files.php', 'includes/fn/erp_waybill_list.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true(preg_match('/SELECT w\.\*[^;]*a\.title AS account_title/', $source) === 0, $file);
		pg_assert_contains('a.title AS live_account_title', $source, $file);
	}

	foreach (array('includes/erp/api_resources.php', 'includes/erp/files.php', 'includes/erp/drawer.php', 'includes/fn/erp_waybill_list.php', 'edit_erp_waybill.php') as $file) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'erp_waybill_account_title($') !== false, $file);
	}
}
