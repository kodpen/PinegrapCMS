<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an account's statement as a PDF (includes/erp/statement_pdf.php):
 * its period, the number and the words of a movement, an account kept in
 * another currency, the rows folded into the opening balance, a deposit that
 * is to be given back apart from what is owed, the door and the button.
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

	$held = array('held_deposit' => '1');
	pg_assert_same(array('#12', lang('Receipt') . ' (deposit)'), $words('collection', lang('Receipt') . ' #12 (deposit)', $held), 'nor beside a deposit');
	pg_assert_same(array('REC7', 'Keys (deposit)'), $words('collection', 'REC7 · Keys (deposit)', $held + array('full_number' => 'REC7')));
	pg_assert_same(array('#12', lang('Receipt') . ' #12 (typed)'), $words('collection', lang('Receipt') . ' #12 (typed)'), 'other words are the reader\'s');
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

// The rows a sheet has room for: the total owed and the deposits' line stay,
// whatever is left out on either side of them.
function test_erp_statement_pdf_fold()
{
	$rows = function ($before, $deposits, $headings = 1) {
		$rows = array();
		foreach (array_merge($before ? range(1, $before) : array(), array_fill(0, $headings, 'h'), $deposits ? range(101, 100 + $deposits) : array()) as $n) {
			$rows[] = ($n === 'h') ? erp_statement_pdf_heading('h', 50) : array('running' => $n);
		}
		return $rows;
	};
	$fold = function (array $rows, $max) {
		$fold = erp_statement_pdf_fold($rows, $max, 'running');
		return array(implode(' ', array_map(function ($row) { return (!empty($row['heading']) ? 'h' : '') . $row['running']; }, $fold['rows'])), $fold['folded'], $fold['folded_deposits'], $fold['opening']);
	};

	pg_assert_same(array('1 2 3', 0, 0, null), $fold($rows(3, 0, 0), 3), 'no deposit: every row that fits');
	pg_assert_same(array('3 4 5', 2, 0, 2), $fold($rows(5, 0, 0), 3), 'no deposit: the latest rows');
	pg_assert_same(array('1 2 h50 101 102', 0, 0, null), $fold($rows(2, 2), 4), 'the heading takes no movement\'s place');
	pg_assert_same(array('7 8 9 h50 101', 6, 0, 6), $fold($rows(9, 1), 4), 'the deposits stay while there is room');
	pg_assert_same(array('8 9 h50 h107 108 109', 7, 7, 7), $fold($rows(9, 9), 4), 'both parts are cut, each with a line that carries its balance');
	pg_assert_same(array('1 h50 h106 107 108 109', 0, 6, null), $fold($rows(1, 9), 4), 'the room the others leave');
	pg_assert_same(array('h50 h101 102 103', 0, 1, null), $fold($rows(0, 3, 2), 2), 'the line of the deposits held before is replaced, not doubled');
	pg_assert_same(array('h50 101', 0, 0, null), $fold($rows(0, 1), 4), 'a deposit alone');
	pg_assert_same(array('', 0, 0, null), $fold(array(), 4));
}

// The sheet of an account whose ledger is given: rows of currency, direction,
// amount, base amount, day, text and, for a deposit, its mark. held and
// held_fc are the deposits' position before the period, set what went against
// invoices, left the deposits still held: currency, amount, payment or
// collection.
function erp_statement_pdf_test_data($case)
{
	return pg_test_php_run('$case = ' . var_export($case + array('currency' => 'USD', 'from' => '', 'to' => '', 'opening' => 0, 'before_fc' => 0, 'end' => null, 'max' => 400, 'held' => 0, 'held_fc' => 0, 'set' => array(), 'left' => array(), 'has_deposit' => 0), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('ERP_STATEMENT_PDF_MAX_ROWS', $case['max']);
function lang($text) {
	if (!is_array($text)) { return (string) $text; }
	$out = (string) ($text['string'] ?? 'en');
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $var) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $var, $out); }
	return $out;
}
$asked = array();
function db_item($sql) { $GLOBALS['asked'][] = $sql; return (strpos($sql, "erp_accounts.id = '7'") !== false) ? array('id' => 7, 'has_deposit' => (string) $GLOBALS['case']['has_deposit'], 'title' => 'A', 'currency' => $GLOBALS['case']['currency'], 'tax_number' => '', 'tax_office' => '', 'address' => '', 'district' => '', 'city' => '', 'country_code' => 'US', 'postcode' => '') : null; }
function db_value($sql) { $GLOBALS['asked'][] = $sql; return (strpos($sql, 'SELECT 1 ') === 0) ? '' : (string) $GLOBALS['case'][(strpos($sql, 'hp.currency = ') !== false) ? 'held_fc' : 'held']; }
function db_items($sql) {
	$GLOBALS['asked'][] = $sql;
	// The deposits read for their position: one row that comes to the case's figure.
	if (strpos($sql, 'AS gives_back') !== false) {
		$position = $GLOBALS['case']['held'];
		return ($position === 0) ? array() : array(array('id' => 1, 'account_id' => 7, 'doc_id' => 1, 'held_deposit' => 1, 'side' => ($position < 0) ? -1 : 1, 'currency' => 'USD',
			'amount' => abs($position), 'amount_base' => abs($position), 'doc_date' => '2025-12-01', 'gives_back' => 0, 'cancelled_on' => null));
	}
	if ((strpos($sql, 'SELECT s.account_txn_id, s.doc_date') === 0) || (strpos($sql, 'AS undone_on') !== false)) { return array(); }
	if (strpos($sql, 'held_left') === false) { return $GLOBALS['case']['set']; }
	$rows = array();
	foreach ($GLOBALS['case']['left'] as $l) { if (strpos($sql, "t.doc_type = '" . $l[2] . "'") !== false) { $rows[] = array('account_id' => 7, 'cash_id' => 1, 'doc_date' => '2026-01-01', 'currency' => $l[0], 'amount' => $l[1], 'amount_base' => $l[1], 'held_left' => $l[1]); } }
	return $rows;
}
function escape($x) { return $x; }
function erp_overdue_column_exists($t, $c) { return true; }
function pg_currency_minor_step($c) { return 1; }
function erp_cheques_ready() { return false; }
function erp_aging_as_of($d) { return $d; }
function erp_fx_money_currency($row) { return $row['currency']; }
function erp_account_statement($id, $from, $to) {
	$running = $GLOBALS['case']['opening'];
	$rows = array();
	foreach ($GLOBALS['case']['rows'] as $i => $r) {
		$running += ($r[1] === 'debit') ? $r[3] : -$r[3];
		$rows[] = array('currency' => $r[0], 'direction' => $r[1], 'amount' => $r[2], 'amount_base' => $r[3], 'doc_date' => $r[4], 'description' => $r[5], 'kind' => 'adjustment', 'doc_type' => 'other', 'doc_id' => $i, 'running_balance' => $running, 'held_deposit' => $r[6] ?? 0);
	}
	return array('rows' => $rows, 'opening' => $GLOBALS['case']['opening'], 'closing' => $running);
}
function erp_reconciliation_balance($id, $day) {
	return ($GLOBALS['case']['from'] !== '' && $day < $GLOBALS['case']['from']) ? array('fc' => $GLOBALS['case']['before_fc']) : $GLOBALS['case']['end'];
}
function erp_reconciliation_fc_sentence($fc, $base, $code, $other) { return 'OWN ' . $fc . ' ' . $code; }
function erp_outsider_statement_rows($rows) { foreach ($rows as $i => $r) { $rows[$i]['description'] = !empty($r['heading']) ? $r['description'] : 'told ' . $r['doc_id']; } return $rows; }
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
require $pg_dir . '/includes/erp/held_deposit.php';
require $pg_dir . '/includes/erp/statement_pdf.php';
$data = erp_statement_pdf_data($case['id'] ?? 7, $case['from'], $case['to']);
echo json_encode($data ? array('statement' => $data['statement'], 'opening_label' => $data['label']['opening_balance'], 'asked' => count($asked), 'rows' => array_map(function ($m) { return implode('|', array($m['description'], $m['debit'], $m['credit'], $m['balance'])); }, $data['movements'])) : $data);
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
	pg_assert_same(array(1, 'Opening Balance'), array($run['asked'], $run['opening_label']), 'an account without a deposit is read once and asked nothing more');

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

// A deposit stands under the total owed without it, and the closing sentence
// names the two sums apart.
function test_erp_statement_pdf_names_a_held_deposit_apart()
{
	$case = array('has_deposit' => 1, 'to' => '2026-03-31');
	$rent = array('USD', 'debit', 1000, 1000, '2026-01-05', '');
	$held = array('USD', 'credit', 600, 600, '2026-01-10', '', 1);
	$back = array('USD', 'debit', 200, 200, '2026-02-10', '', 2);
	$favour = 'As of 2026-03-31, your account in our records shows a debit balance of 1000 USD in our favour.';
	$run = erp_statement_pdf_test_data($case + array('rows' => array($rent, $held), 'left' => array(array('USD', 600, 'collection'))));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('told 0|1000 USD||1000 USD', 'Total owed, without the deposits|||1000 USD', 'told 1||600 USD|400 USD'), $run['rows']);
	pg_assert_same(array('Opening balance, without the deposits', '0 USD', '400 USD'), array($run['opening_label'], $run['statement']['opening_balance'], $run['statement']['closing_balance']));
	pg_assert_same('Without the deposits: ' . $favour . ' We hold a deposit of 600 USD from you. It is to be given back and is not set against your invoices.'
		. ' The closing balance of 400 USD is what is left when the deposits are counted too.', $run['statement']['sentence']);

	// Set in part against the invoice.
	$run = erp_statement_pdf_test_data($case + array('rows' => array($rent, $held), 'left' => array(array('USD', 350, 'collection')),
		'set' => array(array('id' => 1, 'doc_date' => '2026-03-01', 'amount' => 250, 'amount_base' => 250, 'currency' => 'USD', 'direction' => 'credit', 'doc_type' => 'collection', 'doc_id' => 9, 'full_number' => 'INV-1'))));
	pg_assert_same(array('told 0|1000 USD||1000 USD', 'told 9||250 USD|750 USD', 'Total owed, without the deposits|||750 USD', 'told 1||600 USD|150 USD', 'told 9|250 USD||400 USD'), $run['rows']);
	pg_assert_contains('debit balance of 750 USD', $run['statement']['sentence']);
	pg_assert_contains('a deposit of 350 USD', $run['statement']['sentence']);

	// Taken before the period and given back in it, in two parts.
	$run = erp_statement_pdf_test_data($case + array('from' => '2026-02-01', 'opening' => 400, 'held' => -600, 'rows' => array($back, array('USD', 'debit', 400, 400, '2026-03-10', '', 2))));
	pg_assert_same(array('Total owed, without the deposits|||1000 USD', 'Deposits held before this period|||400 USD', 'told 0|200 USD||600 USD', 'told 1|400 USD||1000 USD'), $run['rows']);
	pg_assert_same(array('Opening balance, without the deposits', '1000 USD', $favour), array($run['opening_label'], $run['statement']['opening_balance'], $run['statement']['sentence']), 'nothing is held any more');

	// Nothing owed, nothing moved in the period.
	$run = erp_statement_pdf_test_data($case + array('from' => '2026-02-01', 'opening' => -600, 'held' => -600, 'rows' => array(), 'left' => array(array('USD', 600, 'collection'))));
	pg_assert_same(array(false, 2, '-600 USD'), array($run['statement']['has_movements'], count($run['rows']), $run['statement']['closing_balance']));
	pg_assert_contains('shows a zero balance. We hold a deposit of 600 USD from you.', $run['statement']['sentence']);

	// The store's own money, held by a supplier.
	$run = erp_statement_pdf_test_data($case + array('rows' => array(array('USD', 'credit', 800, 800, '2026-01-05', ''), array('USD', 'debit', 300, 300, '2026-01-10', '', 1)), 'left' => array(array('USD', 300, 'payment'))));
	pg_assert_same('Balance without the deposits|||-800 USD', $run['rows'][1]);
	pg_assert_contains('credit balance of 800 USD in your favour. You hold a deposit of 300 USD from us.', $run['statement']['sentence']);

	// More movements than the sheet lists.
	$run = erp_statement_pdf_test_data($case + array('max' => 2, 'rows' => array($rent, $rent, $rent, $held, $back, $back), 'left' => array(array('USD', 200, 'collection'))));
	pg_assert_same(array('told 2|1000 USD||3000 USD', 'Total owed, without the deposits|||3000 USD', 'Deposits held before the movements below|||2600 USD', 'told 5|200 USD||2800 USD'), $run['rows']);
	pg_assert_same('2000 USD', $run['statement']['opening_balance']);
	pg_assert_contains('includes 2 earlier movement(s) in this period that are not listed. The line of the deposits includes 2 earlier', $run['statement']['folded_sentence']);
}

function test_erp_statement_pdf_held_deposit_in_the_accounts_currency()
{
	$case = array('has_deposit' => 1, 'currency' => 'EUR', 'from' => '2026-01-01', 'to' => '2026-03-31');
	$rent = array('EUR', 'debit', 200, 220, '2026-01-05', '');
	$back = array('EUR', 'debit', 100, 130, '2026-02-05', '', 2);
	$run = erp_statement_pdf_test_data($case + array('opening' => 575, 'before_fc' => 500, 'held' => -525, 'held_fc' => -500, 'rows' => array($rent, $back),
		'end' => array('fc' => 800, 'base' => 925, 'other' => 0), 'left' => array(array('EUR', 400, 'collection'))));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('told 0|200 EUR||1200 EUR', 'Total owed, without the deposits|||1200 EUR', 'Deposits held before this period|||700 EUR', 'told 1|100 EUR||800 EUR'), $run['rows']);
	pg_assert_same(array('1000 EUR', '800 EUR'), array($run['statement']['opening_balance'], $run['statement']['closing_balance']));
	pg_assert_contains('debit balance of 1200 EUR in our favour. We hold a deposit of 400 EUR from you.', $run['statement']['sentence']);
	pg_assert_contains('The closing balance of 800 EUR is', $run['statement']['sentence']);

	// A deposit in dollars is in none of the euro figures: its line would add
	// nothing, and the closing balance is what is owed.
	$run = erp_statement_pdf_test_data($case + array('opening' => 300, 'before_fc' => 500, 'held' => -250, 'held_fc' => 0, 'rows' => array($rent),
		'end' => array('fc' => 700, 'base' => 520, 'other' => -250), 'left' => array(array('USD', 250, 'collection'))));
	pg_assert_same(array('told 0|200 EUR||700 EUR', 'Total owed, without the deposits|||700 EUR'), $run['rows']);
	pg_assert_same('Without the deposits: As of 2026-03-31, your account in our records shows a debit balance of 770 USD in our favour. OWN 700 EUR We hold a deposit of 250 USD from you. It is to be given back and is not set against your invoices.', $run['statement']['sentence']);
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
	pg_assert_contains('{{#heading}}' . "\n" . '        <tr class="sum" style="page-break-after: avoid">', $template, 'the total owed is not left alone at a page\'s foot');
}

function test_erp_statement_pdf_address_in_the_reading()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');

	pg_assert_true((bool) preg_match('/get_erp_statement_pdf\.php\?id=7\z/', erp_api_account_statement_url('7')));
	pg_assert_same('string', erp_api_account_schema()['statement_url'] ?? '');

	$marks = function ($held) {
		$row = erp_api_account_transaction_present(array_fill_keys(array('id', 'account_id', 'kind', 'direction', 'amount', 'currency', 'exchange_rate', 'amount_base', 'doc_type', 'doc_id', 'description', 'created_at'), 0) + array('doc_date' => '2026-01-01', 'held_deposit' => $held));
		return array($row['held_deposit'], $row['closes_deposit']);
	};
	pg_assert_same(array(array(false, false), array(true, false), array(false, true)), array($marks('0'), $marks('1'), $marks('2')), 'a ledger row says which part of the statement it is of');
	pg_assert_same('boolean', erp_api_account_transaction_schema()['closes_deposit'] ?? '');
}
