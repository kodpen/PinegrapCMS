<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Account and Edit Till on paper: the movements alone under a head that
 * names the account (includes/erp/statement_print.php) and the print rules
 * that leave the form out (backend.src.css, "An ERP statement on paper").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/erp/statement_print.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_print.php');
}

function erp_statement_print_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The print block, its comments taken out and its white space collapsed.
function erp_statement_print_test_block()
{
	$css = erp_statement_print_test_source('assets/css/backend.src.css');
	$start = strpos($css, '/* An ERP statement on paper');
	$end = ($start === false) ? false : strpos($css, '/* End of an ERP statement on paper', $start);

	if ($end === false) {
		return '';
	}

	return preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', substr($css, $start, $end - $start)));
}

function test_erp_statement_print_period()
{
	pg_assert_same('', erp_statement_print_period(array()), 'no movement, no period');

	$text = erp_statement_print_period(array(
		array('doc_date' => '2026-01-05'),
		array('doc_date' => '2026-02-10'),
		array('doc_date' => '2026-03-20'),
	));

	pg_assert_same(lang(array('string' => '{var:1} movement(s) between {var:2} and {var:3}', 'vars' => array(
		3,
		prepare_form_data_for_output('2026-01-05', 'date', false),
		prepare_form_data_for_output('2026-03-20', 'date', false),
	))), $text, 'the first and the last day of the list');
}

// The deposits stand under the payments, after a total that is no movement and
// has no day: the period counts the movements and takes its days from all.
function test_erp_statement_print_period_with_deposits()
{
	$text = erp_statement_print_period(array(
		array('doc_date' => '2026-04-02'),
		array('doc_date' => '2026-05-10'),
		array('heading' => true, 'doc_date' => ''),
		array('doc_date' => '2026-03-01'),
	));

	pg_assert_same(lang(array('string' => '{var:1} movement(s) between {var:2} and {var:3}', 'vars' => array(
		3,
		prepare_form_data_for_output('2026-03-01', 'date', false),
		prepare_form_data_for_output('2026-05-10', 'date', false),
	))), $text, 'three movements, the earliest of them a deposit');
	pg_assert_same('', erp_statement_print_period(array(array('heading' => true, 'doc_date' => ''))), 'a total alone is no movement');
}

function test_erp_statement_print_head()
{
	$html = erp_statement_print_head('Statement', 'Ayşe & "Co" <b>', array(
		'Tax number' => '123<4',
		'Tax Office' => ' ',
		'Balance' => '10,00',
	), '22.12.2026 10:00');

	pg_assert_contains('class="erp-paper-head d-none"', $html, 'hidden on the screen');
	pg_assert_contains('Ayşe &amp; &quot;Co&quot; &lt;b&gt;', $html, 'the name is escaped');
	pg_assert_contains('<dt>Tax number</dt><dd>123&lt;4</dd>', $html);
	pg_assert_contains('<dt>Balance</dt><dd>10,00</dd>', $html);
	pg_assert_true(strpos($html, 'Tax Office') === false, 'an empty fact is left out');
	pg_assert_contains('22.12.2026 10:00', $html);
}

function test_erp_statement_print_screens()
{
	foreach (array('edit_erp_account.php' => 'erp_accounts', 'edit_erp_till.php' => 'erp_cash') as $file => $class) {
		$source = erp_statement_print_test_source($file);
		$paper = strpos($source, '<div class="row erp-paper">');

		pg_assert_contains("'extra classes' => 'erp " . $class . " pg-measure-edit erp-paper-screen'", $source, $file);
		pg_assert_true($paper !== false, $file . ': the printed part is marked');
		// A form of the list itself (the period of the PDF) lies in the row
		// and is marked as not printed; the record's own form is outside.
		$inside = substr($source, (int) $paper, (int) strpos($source, 'data-pg-sort>') - (int) $paper);
		pg_assert_same(substr_count($inside, '</form>'), preg_match_all('/<form [^>]*\berp-paper-off\b/', $inside), $file . ': the form is outside it');
		pg_assert_true(strpos($source, '<div class="col-12">\' . $output_paper_head . \'', (int) $paper) !== false, $file . ': its head is inside it');
	}
}

function test_erp_statement_print_rules()
{
	$block = erp_statement_print_test_block();

	pg_assert_contains('@media print {', $block);
	pg_assert_contains('.erp-paper-screen #content > :not(.erp-paper) { display: none !important; }', $block, 'the form stays on the screen');
	pg_assert_contains('.erp-paper-screen .software-navbar', $block, 'no menu');
	pg_assert_contains('body.erp-paper-screen > :not(.software-container),', $block, 'no tour or dialog over the sheet');
	pg_assert_contains('.erp-paper-head { display: block !important; }', $block);
	pg_assert_contains('.erp-paper thead { display: table-header-group; }', $block, 'the heading on every sheet');
	pg_assert_contains('.erp-paper tfoot { display: table-row-group; }', $block, 'the closing balance once, at the end');
	pg_assert_contains('.erp-paper tr { break-inside: avoid;', $block, 'a row stays whole');
	pg_assert_true((bool) preg_match('/\.erp-paper :is\(th, td\)\.text-end[^{}]*\{[^{}]*white-space: nowrap/', $block), 'an amount stays on one line');
	pg_assert_true((bool) preg_match('/@page erp-paper \{ size: portrait;/', $block), 'an upright sheet');
	pg_assert_contains('color-scheme: light', $block, 'light from a dark panel');
	pg_assert_contains('--erp-paper-ink: #000;', $block);
	pg_assert_contains('.erp-paper * { color: var(--erp-paper-ink) !important; }', $block);
}
