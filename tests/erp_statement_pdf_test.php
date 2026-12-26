<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an account's statement as a PDF (includes/erp/statement_pdf.php):
 * its period, the number and the words of a movement, an account kept in
 * another currency, the rows folded into the opening balance, the door and
 * the button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_pdf.php');

function test_erp_statement_pdf_period()
{
	$open = array('from' => '', 'to' => '');

	pg_assert_same($open, erp_statement_pdf_period('', null), 'empty is everything');
	pg_assert_same($open, erp_statement_pdf_period(array('2026-01-01'), '2026-02-31'), 'a list and a day no month has');
	pg_assert_same($open, erp_statement_pdf_period("2026-01-01\n' OR 1", '01/02/2026'));
	pg_assert_same(array('from' => '2026-01-01', 'to' => ''), erp_statement_pdf_period(' 2026-01-01 ', ''));
	pg_assert_same(array('from' => '2026-01-01', 'to' => '2026-03-01'), erp_statement_pdf_period('2026-03-01', '2026-01-01'), 'the wrong way round');
	pg_assert_same('statement-7', erp_statement_pdf_file_name(7, $open));
	pg_assert_same('statement-7_2026-01-01_2026-03-01', erp_statement_pdf_file_name(7, array('from' => '2026-01-01', 'to' => '2026-03-01')));
}

function test_erp_statement_pdf_words()
{
	$words = function ($type, $text, $extra = array()) {
		return array_values(erp_statement_pdf_words($extra + array('kind' => 'x', 'doc_type' => $type, 'doc_id' => '12', 'description' => $text)));
	};

	pg_assert_same(array('ABC1 (S-9)', lang('Invoice')), $words('invoice', 'ABC1 (S-9)'));
	pg_assert_same(array('ABC2', lang('Return')), $words('return', 'ABC2'));
	pg_assert_same(array('', lang('Opening balance')), $words('opening', 'Açılış', array('kind' => 'opening')), 'in the reader\'s language');
	pg_assert_same(array('#12', lang('Receipt')), $words('collection', lang('Receipt') . ' #12'), 'the number is not said twice');
	pg_assert_same(array('#12', lang('Payment')), $words('payment', ''));
	pg_assert_same(array('#12', 'Bank #12 transfer'), $words('collection', 'Bank #12 transfer'), 'the payer\'s own words stay');
	pg_assert_same(array('REC7', 'Bank transfer'), $words('collection', 'REC7 · Bank transfer', array('full_number' => 'REC7')));
	pg_assert_same(array('REC7', lang('Receipt')), $words('collection', lang('Receipt') . ' REC7', array('full_number' => 'REC7')));
	pg_assert_same(array('', 'ABC1 cancelled'), $words('cancel', 'ABC1 cancelled'));
}

function test_erp_statement_pdf_own_currency_rows()
{
	$row = function ($currency, $direction, $amount) {
		return array('currency' => $currency, 'direction' => $direction, 'amount' => (string) $amount);
	};
	$rows = erp_statement_pdf_own_rows(array($row('EUR', 'debit', 500), $row('USD', 'credit', 90), $row('eur', 'credit', 700)), 100, 'EUR');

	pg_assert_same(array(600, 600, -100), array_column($rows, 'running'), 'dollars are listed and not added');
	pg_assert_same(array(true, false, true), array_column($rows, 'counted'));
	pg_assert_same(array('EUR', 'USD', 'EUR'), array_column($rows, 'figure_currency'));
}

// The sheet of an account whose ledger is given: rows of
// currency, direction, amount, base amount, day, text.
function erp_statement_pdf_test_data($case)
{
	return pg_test_php_run('$case = ' . var_export($case + array('currency' => 'USD', 'from' => '', 'to' => '', 'opening' => 0, 'before_fc' => 0, 'end' => null, 'max' => 400), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('ERP_STATEMENT_PDF_MAX_ROWS', $case['max']);
function lang($text) {
	if (!is_array($text)) { return (string) $text; }
	$out = (string) ($text['string'] ?? 'en');
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $var) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out); }
	return $out;
}
function erp_account($id) { return ($id === 7) ? array('id' => 7, 'title' => 'A', 'currency' => $GLOBALS['case']['currency'], 'tax_number' => '', 'tax_office' => '', 'address' => '', 'district' => '', 'city' => '', 'country_code' => 'US', 'postcode' => '') : null; }
function erp_account_statement($id, $from, $to) {
	$running = $GLOBALS['case']['opening'];
	$rows = array();
	foreach ($GLOBALS['case']['rows'] as $i => $r) {
		$running += ($r[1] === 'debit') ? $r[3] : -$r[3];
		$rows[] = array('currency' => $r[0], 'direction' => $r[1], 'amount' => $r[2], 'amount_base' => $r[3], 'doc_date' => $r[4], 'description' => $r[5], 'kind' => 'adjustment', 'doc_type' => 'other', 'doc_id' => $i, 'running_balance' => $running);
	}
	return array('rows' => $rows, 'opening' => $GLOBALS['case']['opening'], 'closing' => $running);
}
function erp_reconciliation_balance($id, $day) {
	return ($GLOBALS['case']['from'] !== '' && $day < $GLOBALS['case']['from']) ? array('fc' => $GLOBALS['case']['before_fc']) : $GLOBALS['case']['end'];
}
function erp_reconciliation_fc_sentence($fc, $base, $code, $other) { return 'OWN ' . $fc . ' ' . $code; }
function erp_outsider_statement_rows($rows) { foreach ($rows as $i => $r) { $rows[$i]['description'] = 'told ' . $r['doc_id']; } return $rows; }
function erp_base_currency() { return 'USD'; }
function erp_fx_enabled() { return true; }
function erp_money_out_currency($a, $c, $sign = true) { return ($sign ? $a : abs($a)) . ' ' . $c; }
function erp_money_out($a, $sign = true) { return erp_money_out_currency($a, 'USD', $sign); }
function erp_document_date($d, $form = '') { return $d; }
function erp_document_logo() { return array('data_uri' => ''); }
function erp_template_text_rows($x) { return $x; }
function erp_seller_lines($x) { return array(); }
function erp_address_lines($x, $c) { return array(); }
function erp_tax_id_label($c = '') { return 'Tax'; }
function erp_paper_size() { return 'a4'; }
require $pg_dir . '/includes/erp/statement_pdf.php';
$data = erp_statement_pdf_data($case['id'] ?? 7, $case['from'], $case['to']);
echo json_encode($data ? array('statement' => $data['statement'], 'rows' => array_map(function ($m) { return implode('|', array($m['description'], $m['debit'], $m['credit'], $m['balance'])); }, $data['movements'])) : $data);
PHP
	);
}

function test_erp_statement_pdf_sheet()
{
	$rows = array(
		array('USD', 'debit', 500, 500, '2026-01-05', 'typed by staff'),
		array('EUR', 'debit', 100, 110, '2026-02-05', 'typed by staff'),
		array('USD', 'credit', 900, 900, '2026-03-05', 'typed by staff'),
	);
	$run = erp_statement_pdf_test_data(array('rows' => $rows, 'opening' => 40, 'from' => '2026-01-01', 'to' => '2026-03-31'));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('told 0|500 USD||540 USD', 'told 1|110 USD (100 EUR)||650 USD', 'told 2||900 USD|-250 USD'), $run['rows'], 'the ledger\'s running balance, the outsider\'s words');
	pg_assert_same(array('40 USD', '-250 USD', '2026-01-01 – 2026-03-31'), array($run['statement']['opening_balance'], $run['statement']['closing_balance'], $run['statement']['period']));
	pg_assert_same('As of 2026-03-31, your account in our records shows a credit balance of 250 USD in your favour.', $run['statement']['sentence']);

	$run = erp_statement_pdf_test_data(array('rows' => $rows, 'opening' => 40, 'from' => '2026-01-01', 'to' => '2026-03-31', 'max' => 1));
	pg_assert_same(array('told 2||900 USD|-250 USD'), $run['rows'], 'the latest are kept');
	pg_assert_same('650 USD', $run['statement']['opening_balance'], 'the earlier ones are in the opening');
	pg_assert_contains('includes 2 earlier movement(s)', $run['statement']['folded_sentence']);

	$run = erp_statement_pdf_test_data(array('rows' => array(), 'opening' => 40, 'from' => '2026-05-01', 'to' => '2026-05-31'));
	pg_assert_same(array(false, '40 USD', '40 USD'), array($run['statement']['has_movements'], $run['statement']['opening_balance'], $run['statement']['closing_balance']));

	pg_assert_same(false, erp_statement_pdf_test_data(array('id' => 8, 'rows' => array())), 'no such account');
}

function test_erp_statement_pdf_sheet_in_the_accounts_currency()
{
	$rows = array(
		array('EUR', 'debit', 500, 550, '2026-01-05', ''),
		array('USD', 'credit', 90, 90, '2026-02-05', ''),
	);
	$case = array('currency' => 'EUR', 'rows' => $rows, 'opening' => 110, 'before_fc' => 100, 'from' => '2026-01-01', 'to' => '2026-03-31');
	$run = erp_statement_pdf_test_data($case + array('end' => array('fc' => 600, 'base' => 570, 'other' => -90)));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('told 0|500 EUR||600 EUR', 'told 1||(90 USD)|600 EUR'), $run['rows']);
	pg_assert_same(array('100 EUR', '600 EUR'), array($run['statement']['opening_balance'], $run['statement']['closing_balance']));
	pg_assert_true($run['statement']['others_sentence'] !== '', 'the bracket is explained');
	pg_assert_contains('debit balance of 570 USD', $run['statement']['sentence'], 'the whole is told in the store\'s currency');
	pg_assert_contains('OWN 600 EUR', $run['statement']['sentence']);

	$run = erp_statement_pdf_test_data(array('rows' => array($rows[0])) + $case + array('end' => array('fc' => 600, 'base' => 660, 'other' => 0)));
	pg_assert_same('', $run['statement']['others_sentence']);
	pg_assert_same('As of 2026-03-31, your account in our records shows a debit balance of 600 EUR in our favour.', $run['statement']['sentence']);
}

function test_erp_statement_pdf_door_and_button()
{
	$door = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_erp_statement_pdf.php');
	$gate = strpos($door, 'if (!validate_erp_access($user)) {');

	pg_assert_true(($gate !== false) && ($gate < strpos($door, '$_REQUEST[')), 'the right is asked before the request is read');
	pg_assert_contains('validate_token_field();', $door);
	pg_assert_contains("lang('The PDF library is not installed.')", $door);
	pg_assert_contains('X-Robots-Tag: noindex', $door);

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_account.php');
	pg_assert_contains('action="get_erp_statement_pdf.php"', $screen);
	pg_assert_true(strpos($screen, 'statement_pdf.php\')') === false, 'the screen does not load the sheet');

	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/statement_default.html');
	pg_assert_contains('.lines tr { page-break-inside: avoid; }', $template);
	pg_assert_contains('<thead>', $template);
	pg_assert_contains('counter(page)', $template);
}

function test_erp_statement_pdf_address_in_the_reading()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');

	pg_assert_true((bool) preg_match('/get_erp_statement_pdf\.php\?id=7\z/', erp_api_account_statement_url('7')));
	pg_assert_same('string', erp_api_account_schema()['statement_url'] ?? '');
}
