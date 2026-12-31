<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the side drawer of the ERP account and invoice lists
 * (includes/erp/drawer.php). An invoice with VAT withholding showed the whole
 * VAT beside the amount payable, with the withheld part nowhere, so its
 * figures did not add up and read as if the buyer owed the whole VAT. An
 * account kept in another currency showed only its base-currency balance,
 * where the list and the account screen also show its own-currency
 * position. Run in a PHP process of its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Builds one drawer ('invoice' or 'account') and returns its answer; null
// when PHP cannot be started.
function erp_drawer_hunt_test_run($type)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpdrawer');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function pg_privacy_is_person_token($token) { return false; }
function pg_privacy_shown_address($email, $as = '') { return (string) $email; }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function escape($value) { return addslashes((string) $value); }
function prepare_form_data_for_output($value, $type) { return (string) $value; }
function erp_base_currency() { return 'TRY'; }
function erp_fx_enabled() { return true; }
function erp_held_deposit_beside(array $balances) { return array_map(function ($balance) { return 'beside ' . $balance; }, $balances); }
function erp_money_out($amount, $symbol = true) { return number_format($amount / 100, 2, '.', ','); }
function erp_money_out_currency($amount, $currency, $symbol = true) { return number_format($amount / 100, 2, '.', ',') . ' ' . $currency; }
// Carries the signed figures it was handed, so a test sees which ones the
// drawer passed; erp_balance_fc_text() itself is tested on its own.
function erp_balance_fc_text($fc, $base, $currency) { return number_format(abs($fc) / 100, 2, '.', ',') . ' ' . $currency . ' [' . (int) $fc . '/' . (int) $base . ']'; }
function erp_invoice_open_amount($invoice) { return (int) $invoice['grand_total'] - (int) $invoice['paid_total']; }
function erp_invoice_order_links_html($invoice, $class) { return array(); }
function erp_tax_label($kind) { return 'VAT'; }
function erp_tax2_name() { return ''; }
function erp_invoice_lines_have_tax2() { return false; }
// A site whose documents keep no names of their taxes.
function pg_schema_has($table, $column = null) { return false; }
function erp_quantity_text($quantity) { return (string) $quantity; }
function erp_quantity_unit_html($quantity, $unit_code) { return (string) $quantity . ' ' . $unit_code; }
function erp_percent_text($rate) { return '%' . (float) $rate; }
function erp_line_tax_label($kind, $both) { return 'VAT'; }
function erp_edoc_installed() { return false; }
function erp_can_record_receipt() { return false; }
function erp_archive_keeps_rendering($direction) { return true; }
function erp_address_lines($row, $country) { return array(''); }
function erp_pdf_letters_of($type, $id) { return array(); }
function erp_pdf_letters_notice($found, $name, $url, $class = '') { return ''; }
function erp_connected_records($account_id, $contact_id) { return null; }
function erp_connected_records_html($found) { return ''; }
function erp_tax_id_label($country) { return 'Tax number'; }
function erp_receipt_link_html($id, $text, $class) { return h($text); }

function db_item($sql)
{
	if (strpos($sql, 'FROM erp_invoices i') !== false) {
		// 1,000.00 + 20% VAT 200.00, 5/10 of it withheld: 1,100.00 payable.
		return array('id' => 5, 'status' => 'issued', 'doc_type' => 'invoice', 'direction' => 'sales',
			'currency' => 'TRY', 'full_number' => 'A-5', 'account_id' => 0, 'account_title' => 'Buyer',
			'live_account_title' => 'Buyer', 'issue_date' => '2026-12-01', 'due_date' => '', 'order_id' => 0,
			'order_number' => null, 'order_exists' => null, 'subtotal' => 100000, 'discount_total' => 0,
			'tax_total' => 20000, 'tax2_total' => 0, 'withholding_total' => 10000, 'grand_total' => 110000,
			'paid_total' => 0, 'edoc_status' => 'none');
	}
	if (strpos($sql, 'FROM erp_accounts') !== false) {
		return array('id' => 3, 'title' => 'Euro buyer', 'kind' => 'customer', 'currency' => 'EUR',
			'status' => 'active', 'address' => '', 'country_code' => 'DE', 'contact_id' => 0, 'tax_number' => '',
			'einvoice_user' => 0, 'tax_office' => '', 'email' => '', 'phone' => '',
			'balance' => 0, 'balance_fc' => 0);
	}
	throw new Exception('unexpected db_item: ' . $sql);
}

function db_items($sql)
{
	if (strpos($sql, 'FROM erp_invoice_items') !== false) {
		return array(array('product_id' => 7, 'description' => 'Cleaning', 'quantity' => 1, 'unit_code' => 'HUR', 'unit_price' => 100000, 'tax_rate' => 20,
			'line_total' => 100000, 'tax_total' => 20000));
	}
	if (strpos($sql, 'FROM products') !== false) {
		return array(array('id' => 7, 'name' => 'CL-1200/3'));
	}
	if (strpos($sql, 'FROM erp_account_transactions') !== false) {
		// A 250.00 EUR invoice at 40, then a 100.00 EUR receipt at 41.
		$rows = array(
			array('id' => 1, 'doc_date' => '2026-12-01', 'direction' => 'debit', 'amount' => 25000, 'currency' => 'EUR',
				'amount_base' => 1000000, 'doc_type' => '', 'doc_id' => 0, 'description' => 'Invoice'),
			array('id' => 2, 'doc_date' => '2026-12-02', 'direction' => 'credit', 'amount' => 10000, 'currency' => 'EUR',
				'amount_base' => 410000, 'doc_type' => '', 'doc_id' => 0, 'description' => 'Receipt'),
		);
		if ($GLOBALS['type'] === 'account_against') {
			// Then 8,000.00 paid in lira: the base balance turns over to the
			// shop's debt while the euro position still runs the other way.
			$rows[] = array('id' => 3, 'doc_date' => '2026-12-03', 'direction' => 'credit', 'amount' => 800000, 'currency' => 'TRY',
				'amount_base' => 800000, 'doc_type' => '', 'doc_id' => 0, 'description' => 'Lira receipt');
		}
		return $rows;
	}
	if (strpos($sql, 'FROM erp_invoices') !== false) {
		return array();
	}
	throw new Exception('unexpected db_items: ' . $sql);
}

function db_value($sql) { throw new Exception('unexpected db_value: ' . $sql); }

require $pg_dir . '/includes/fn/unspaced_text.php';
require $pg_dir . '/includes/fn/pasted_address.php';
require $pg_dir . '/includes/erp/ledger.php';
require $pg_dir . '/includes/erp/withholding.php';
require $pg_dir . '/includes/erp/document.php';
require dirname($pg_dir) . '/tests/helpers/contact_account_plain.php';
require $pg_dir . '/includes/erp/drawer.php';

$drawer = ($type === 'invoice') ? erp_drawer_invoice(5) : erp_drawer_account(3);

echo json_encode(array('drawer' => $drawer));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$type = ' . var_export((string) $type, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['drawer']['html'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

// The drawer of an invoice with withholding names the withheld part, so the
// whole VAT and the amount payable beside it add up.
function test_erp_drawer_hunt_invoice_shows_the_withholding()
{
	$run = erp_drawer_hunt_test_run('invoice');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');

	$html = (string) $run['drawer']['html'];

	pg_assert_contains('200.00 TRY', $html, 'the whole VAT is shown');
	pg_assert_contains('<span dir="ltr">CL-1200/3</span>', $html, 'the product\'s code stands under the line\'s name');
	pg_assert_contains('VAT withholding', $html, 'the withholding has its line');
	pg_assert_contains('&minus;100.00 TRY', $html, 'the withheld part is taken off');
	pg_assert_contains('1,100.00 TRY', $html, 'the amount payable stays the big figure');
}

// The drawer of an account kept in another currency shows the position in
// that currency too, worked out from the ledger like the base figure.
function test_erp_drawer_hunt_account_shows_its_own_currency()
{
	$run = erp_drawer_hunt_test_run('account');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');

	$html = (string) $run['drawer']['html'];

	pg_assert_contains('5,900.00', $html, 'the base balance from the ledger');
	pg_assert_contains('150.00 EUR', $html, 'the euro position from the euro movements');
	pg_assert_contains('<p class="small mb-5">beside 590000</p>', $html, 'the deposit in it stands under the balance');
}

// A euro position running the other way from the base balance reaches the
// own-currency text with both signs, so it can name its own side.
function test_erp_drawer_hunt_account_position_against_the_base_keeps_its_sign()
{
	$run = erp_drawer_hunt_test_run('account_against');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');

	$html = (string) $run['drawer']['html'];

	pg_assert_contains('2,100.00', $html, 'the base balance after the lira receipt');
	pg_assert_contains('150.00 EUR [15000/-210000]', $html, 'the euro position and the base balance, both signed');
}
