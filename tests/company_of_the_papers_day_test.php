<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A paper of a past day printed again names the company of that day
 * (includes/fn/company_renamed.php): the order's sheets, the packing slip of
 * an address already sent and the accountant's package. Run in a PHP process
 * of its own with a fake db layer; the shop is in Germany.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// $body fills $out; $asked counts the queries. The company was Alt GmbH in
// Hamburg until noon on 10 June 2026. Null when PHP cannot be started.
function company_papers_day_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpapersday');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Berlin');
define('PG_FUNCTIONS_DIR', $argv[1]);
foreach (array('ORGANIZATION_NAME' => 'Neu GmbH', 'ORGANIZATION_ADDRESS_1' => 'Neue Str. 5', 'ORGANIZATION_ADDRESS_2' => 'Hof 2', 'ORGANIZATION_CITY' => 'Berlin',
	'ORGANIZATION_STATE' => '', 'ORGANIZATION_ZIP_CODE' => '10115', 'ORGANIZATION_COUNTRY' => 'DE', 'ORGANIZATION_LOGO' => 'neu.png',
	'ERP_SELLER_VKN' => 'DE222222222', 'ERP_SELLER_TAX_OFFICE' => 'Berlin Mitte') as $name => $value) {
	define($name, $value);
}

$parcels = array();
$recipient = array('id' => '7', 'ship_date' => '2026-06-05', 'shipping_method_id' => '0', 'name' => '', 'carrier_title' => '', 'carrier_vkn' => '', 'order_type' => 'online');
$asked = 0;

function lang($text) { return is_array($text) ? (string) ($text['string'] ?? 'en') : (string) $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'delivered', 'returned'); }
function waf_table_has_column() { return true; }
function pg_config_text($name) { return ($name === 'company_history') ? $GLOBALS['history'] : ''; }
function db_items($sql)
{
	$GLOBALS['asked']++;
	if (strpos($sql, 'FROM shipping_tracking_numbers') !== false) { return $GLOBALS['parcels']; }
	return (strpos($sql, 'INNER JOIN orders ON orders.id = ship_tos.order_id') !== false) ? array($GLOBALS['recipient']) : array();
}
function db_item($sql) { $GLOBALS['asked']++; return null; }
function db_value($sql) { $GLOBALS['asked']++; return ''; }

require PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_list.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_view.php';
$history = pg_company_history_add('', array('organization_name' => 'Alt GmbH', 'organization_address_1' => 'Alte Str. 1', 'organization_city' => 'Hamburg',
	'organization_zip_code' => '20095', 'organization_country' => 'DE', 'erp_seller_vkn' => 'DE111111111'), strtotime('2026-06-10 12:00:00'));
$before = strtotime('2026-06-10 11:59:59');
$after = strtotime('2026-06-10 12:00:00');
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

function test_company_papers_day_company_in_force()
{
	$run = company_papers_day_run('$out = array(pg_company_at($before), pg_company_at($after), pg_company_at(0), pg_company_kept_at($after));'
		. ' $history = ""; $out[] = pg_company_at($before); $out[] = $asked;');

	if ($run === null) {
		return;
	}

	$old = array('name' => 'Alt GmbH', 'address_1' => 'Alte Str. 1', 'address_2' => '', 'city' => 'Hamburg', 'state' => '', 'zip_code' => '20095',
		'country' => 'DE', 'phone' => '', 'tax_number' => 'DE111111111', 'tax_office' => '', 'logo' => '');
	$new = array('name' => 'Neu GmbH', 'address_1' => 'Neue Str. 5', 'address_2' => 'Hof 2', 'city' => 'Berlin', 'state' => '', 'zip_code' => '10115',
		'country' => 'DE', 'phone' => '', 'tax_number' => 'DE222222222', 'tax_office' => 'Berlin Mitte', 'logo' => 'neu.png');

	pg_assert_same($old, $run[0], 'before the change: what it did not have stays empty');
	pg_assert_same($new, $run[1], 'from the change on');
	pg_assert_same($new, $run[2], 'no known moment');
	pg_assert_same(null, $run[3], 'nothing older is in force');
	pg_assert_same($new, $run[4], 'a site whose company never changed');
	pg_assert_same(0, $run[5], 'and no query for it');
}

// The estimate checkout wrote proves nothing; the day is the ERP's own.
function test_company_papers_day_of_a_sent_address()
{
	$run = company_papers_day_run('$name = function () { return pg_company_at(pg_company_shipped_moment(3, 7))["name"]; };'
		. ' $parcel = function ($day, $more = array()) { return $more + array("ship_to_id" => "7", "number" => "1Z", "source" => "manual", "status" => "in_transit", "shipped_at" => (string) strtotime($day . " 09:00:00"), "delivered_at" => "0"); };'
		. ' $out[] = $name(); $parcels = array($parcel("2026-06-09")); $out[] = $name(); $parcels = array($parcel("2026-06-11")); $out[] = $name();'
		. ' $parcels = array($parcel("2026-06-09", array("source" => "carrier", "status" => "created"))); $out[] = $name();'
		. ' $recipient["order_type"] = "local"; $parcels = array(); $out[] = $name(); $asked = 0; $history = ""; $out[] = $name(); $out[] = $asked;');

	if ($run === null) {
		return;
	}

	pg_assert_same('Neu GmbH', $run[0], 'an estimate alone is no day');
	pg_assert_same('Alt GmbH', $run[1], 'left before the change');
	pg_assert_same('Neu GmbH', $run[2], 'left after it');
	pg_assert_same('Neu GmbH', $run[3], 'a label nothing has moved on');
	pg_assert_same('Alt GmbH', $run[4], 'handed over at the counter that day');
	pg_assert_same('Neu GmbH', $run[5], 'nothing kept');
	pg_assert_same(0, $run[6], 'and the day is not asked for');
}

function test_company_papers_day_accountant_line()
{
	$run = company_papers_day_run('define("PG_ERP_ENTRY", true); function erp_tax_id_label() { return "VAT number"; } require PG_FUNCTIONS_DIR . "/includes/erp/accountant.php";'
		. ' $out = array(erp_accountant_business_then("2026-05-31"), erp_accountant_business_then("2026-06-30"));'
		. ' $history = str_replace(array("Alt GmbH", "DE111111111"), array("Neu GmbH", ""), $history); $out[] = erp_accountant_business_then("2026-05-31");'
		. ' $history = str_replace(\'"erp_seller_vkn":""\', \'"erp_seller_vkn":"DE222222222"\', $history); $out[] = erp_accountant_business_then("2026-05-31");');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('Business at the end of the period', 'Alt GmbH (VAT number: DE111111111)')), $run[0], 'a period before the change');
	pg_assert_same(array(), $run[1], 'the period it changed in ends with today\'s');
	pg_assert_same(array(array('Business at the end of the period', 'Neu GmbH')), $run[2], 'without a tax number then');
	pg_assert_same(array(), $run[3], 'only the address changed');
}

// A company that moved from Australia to Germany: the old address keeps the
// order of the country it stood in, not that of today's.
function test_company_papers_day_address_moved_to_another_country()
{
	$run = company_papers_day_run('function pg_transliterate_to_ascii($text) { return (string) $text; } function pg_geo_country_name($code) { return $code; }'
		. ' foreach (array("list_paging", "address_order", "organization_address", "order_summary_sheet") as $module) { require_once PG_FUNCTIONS_DIR . "/includes/fn/" . $module . ".php"; }'
		. ' $old = array("address_1" => "5 Pitt St", "city" => "Sydney", "state" => "NSW", "zip_code" => "2000", "country" => "AU") + pg_company_at($before);'
		. ' $out = array(pg_organization_address_lines($old, "Australia", "receipt"), pg_order_summary_seller_lines($old), pg_organization_address_lines(pg_company_at(0), "Germany", "receipt"));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('5 Pitt St', 'Sydney NSW 2000', 'Australia'), $run[0], 'in the order of its own country, without the name');
	pg_assert_same('Sydney NSW 2000', $run[1][1], 'the order\'s sheet writes it the same way');
	pg_assert_same(array('Neue Str. 5', 'Hof 2', 'Berlin 10115', 'Germany'), $run[2], 'today\'s in that of today\'s');
}

// The sheets ask the helper and no longer print the constants themselves.
function test_company_papers_day_sheets_ask_for_their_day()
{
	$asks = array(
		'order_invoice_print.php' => "pg_company_at((int)\$order['order_date'])",
		'print_order.php' => "pg_company_at((int) \$row['order_date'])",
		'print_packing_slip.php' => "\$slip_units['sent_off']) ? pg_company_shipped_moment(",
	);

	foreach ($asks as $file => $ask) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($ask, $source, $file . ' asks for its day');
		pg_assert_same(false, strpos($source, 'ORGANIZATION_'), $file . ' prints no company of today beside it');
	}

	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_order.php');
	pg_assert_true(strpos($order, 'pg_company_at(') < strpos($order, 'while ($row = '), 'read before $row holds another record');
}
