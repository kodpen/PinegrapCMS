<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words a customer or a supplier reads for a movement of
 * their account (includes/erp/movement_words.php): a cancelled receipt or
 * payment and a bounced or passed-on cheque are named by their document, in
 * the letter, its mail and the printed statement, while the account's screen
 * and the API keep the description as it was stored.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cheques.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/movement_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_print.php');

// One ledger row; the typed words are "typed by staff" throughout.
function erp_movement_words_test_row($id, $doc_type, $doc_id, $description, $direction = 'debit', $kind = 'adjustment')
{
	return array('id' => (string) $id, 'account_id' => '7', 'kind' => $kind, 'direction' => $direction, 'doc_type' => $doc_type, 'doc_id' => (string) $doc_id, 'description' => $description);
}

function erp_movement_words_test_facts()
{
	return array(
		'reversals' => array(
			12 => array(array('account_id' => '7', 'direction' => 'out', 'description' => 'Old words: typed by staff', 'receipt_id' => '12', 'receipt_direction' => 'in', 'receipt_date' => '2026-03-04')),
			13 => array(array('account_id' => '7', 'direction' => 'in', 'description' => 'typed by staff 13', 'receipt_id' => '13', 'receipt_number' => '', 'receipt_direction' => 'out', 'receipt_date' => '2026-03-05')),
			14 => array(array('account_id' => '7', 'direction' => 'out', 'description' => 'typed by staff 14', 'receipt_id' => null, 'receipt_direction' => null, 'receipt_date' => null)),
		),
		'invoices' => array(12 => 7, 30 => 7, 31 => 8),
		'cheques' => array(
			20 => array('kind' => 'cheque', 'serial_no' => 'A-1', 'status' => 'bounced'),
			21 => array('kind' => 'note', 'serial_no' => 'N-2', 'status' => 'endorsed'),
		),
	);
}

function test_erp_movement_words_name_a_cancelled_receipt_and_payment()
{
	$facts = erp_movement_words_test_facts();

	pg_assert_same(
		lang(array('string' => 'Cancellation of receipt {var:1} dated {var:2}', 'vars' => array('#12', erp_document_date('2026-03-04')))),
		erp_outsider_movement_text(erp_movement_words_test_row(1, 'cancel', 12, 'Old words: typed by staff'), $facts),
		'whatever words an old row was stored with'
	);
	pg_assert_same(
		lang(array('string' => 'Cancellation of payment {var:1} dated {var:2}', 'vars' => array('#13', erp_document_date('2026-03-05')))),
		erp_outsider_movement_text(erp_movement_words_test_row(2, 'cancel', 13, 'typed by staff 13', 'credit'), $facts)
	);
}

// A receipt with a number is named by it: the paper its customer holds shows it.
function test_erp_movement_words_name_a_numbered_receipt_by_its_number()
{
	$facts = erp_movement_words_test_facts();
	$facts['reversals'][12][0]['receipt_number'] = 'PGFR2026000000007';

	$text = erp_outsider_movement_text(erp_movement_words_test_row(1, 'cancel', 12, 'Old words: typed by staff'), $facts);
	pg_assert_contains('PGFR2026000000007', $text);
	pg_assert_same(false, strpos($text, '#12'), 'and not by its id');

	$passed_on = erp_movement_words_test_row(2, 'payment', 21, 'typed by staff', 'debit', 'payment') + array('full_number' => 'PGFG2026000000003');
	pg_assert_contains('PGFG2026000000003 · ', erp_outsider_movement_text($passed_on, $facts), 'a note passed on keeps its payment\'s number');
}

function test_erp_movement_words_without_the_document_are_plain()
{
	$facts = erp_movement_words_test_facts();

	pg_assert_same(lang('Cancellation of a receipt'), erp_outsider_movement_text(erp_movement_words_test_row(3, 'cancel', 14, 'typed by staff 14'), $facts), 'the receipt is gone, its reversal is not');
	pg_assert_same(lang('Cancellation of an earlier movement'), erp_outsider_movement_text(erp_movement_words_test_row(4, 'cancel', 99, 'typed by staff'), $facts), 'nothing is left to read');
	pg_assert_same(lang('Cancellation of an earlier movement'), erp_outsider_movement_text(erp_movement_words_test_row(5, 'cancel', 31, 'typed by staff'), $facts), 'the invoice of that number is another account\'s');
}

function test_erp_movement_words_keep_what_the_software_wrote()
{
	$facts = erp_movement_words_test_facts();

	// An invoice's cancellation carries the invoice's id, which may be a
	// cancelled receipt's number too.
	pg_assert_same('F-30 cancelled', erp_outsider_movement_text(erp_movement_words_test_row(6, 'cancel', 30, 'F-30 cancelled', 'credit'), $facts));
	pg_assert_same('F-12 cancelled', erp_outsider_movement_text(erp_movement_words_test_row(7, 'cancel', 12, 'F-12 cancelled', 'credit'), $facts), 'invoice 12, not receipt 12');
	pg_assert_same('Difference cancelled', erp_outsider_movement_text(erp_movement_words_test_row(8, 'cancel', 12, 'Difference cancelled', 'debit', 'fx_diff'), $facts));
	pg_assert_same('Paid in cash at the door', erp_outsider_movement_text(erp_movement_words_test_row(9, 'collection', 12, 'Paid in cash at the door', 'credit', 'collection'), $facts), 'a receipt\'s own description is the customer\'s to read');
	pg_assert_same('Total', erp_outsider_movement_text(array('heading' => true, 'description' => 'Total'), $facts), 'a line that is no movement');
}

// The words the software makes are stored in the bookkeeper's language; the
// customer reads the paper's.
function test_erp_movement_words_word_again_what_the_software_wrote()
{
	$facts = erp_movement_words_test_facts() + array(
		'numbers' => array(1 => 'F-1', 30 => 'F-30'),
		'orders' => array(5 => '1042'),
		'rounded' => array(12 => array('doc_type' => 'collection', 'first_id' => '40'), 13 => array('doc_type' => 'payment', 'first_id' => '42')),
		'movements' => array(
			50 => array('id' => '50', 'kind' => 'fx_diff', 'doc_type' => 'fx_diff', 'doc_id' => '1', 'currency' => 'TRY', 'amount_base' => '900', 'description' => 'F-1 kur farkı'),
			51 => array('id' => '51', 'currency' => 'EUR'),
			52 => array('id' => '52', 'kind' => 'fx_diff', 'doc_type' => 'fx_square', 'doc_id' => '51', 'currency' => 'TRY', 'amount_base' => '80008', 'description' => 'Kur farkı'),
		),
	);
	$read = function ($id, $doc_type, $doc_id, $kind, $direction = 'debit', $stored = 'defter dilinde') use ($facts) {
		return erp_outsider_movement_text(array('amount_base' => '80008') + erp_movement_words_test_row($id, $doc_type, $doc_id, $stored, $direction, $kind), $facts);
	};

	pg_assert_same('Exchange difference on F-1', $read(1, 'fx_diff', 1, 'fx_diff'));
	pg_assert_same('Exchange difference, the balance in EUR is zero', $read(2, 'fx_square', 51, 'fx_diff'));
	pg_assert_same('Exchange difference on F-1 cancelled', $read(3, 'cancel', 50, 'fx_diff'));
	pg_assert_same('Exchange difference, the balance in EUR is zero cancelled', $read(4, 'cancel', 52, 'fx_diff'));
	pg_assert_same('Remainder of F-1 closed', $read(5, 'remainder', 1, 'writeoff'));
	pg_assert_same('Remainder of F-1 open again', $read(6, 'cancel', 1, 'writeoff'));
	pg_assert_same('Cash rounding of receipt #12', $read(40, 'cash_rounding', 12, 'writeoff'));
	pg_assert_same('Cash rounding of #12 taken back', $read(41, 'cash_rounding', 12, 'writeoff'));
	pg_assert_same('Cash rounding of payment #13', $read(42, 'cash_rounding', 13, 'writeoff'));
	pg_assert_same('F-1 - Gift Card', $read(43, 'gift_card', 1, 'collection', 'credit'));
	pg_assert_same('F-1 - Store credit', $read(44, 'gift_card', 1, 'adjustment'));
	pg_assert_same('F-1 - Store credit', $read(45, 'store_credit', 1, 'adjustment'));
	pg_assert_same('Order #1042 - Store credit', $read(46, 'store_credit_order', 5, 'adjustment'));
	pg_assert_same('Exchange difference on Order #1042', $read(47, 'store_credit_order', 5, 'fx_diff'));
	pg_assert_same('F-30 cancelled', $read(48, 'cancel', 30, 'adjustment', 'credit', 'F-30 iptal edildi'));
	pg_assert_same('F-30 - Gift Card cancelled', $read(49, 'cancel', 30, 'adjustment', 'debit', 'F-30 - Hediye Kartı iptal edildi'));

	pg_assert_same('defter dilinde', $read(50, 'fx_diff', 77, 'fx_diff'), 'an invoice that cannot be read leaves the stored words');
}

function test_erp_movement_words_name_a_cheque_by_its_step()
{
	$facts = erp_movement_words_test_facts();

	pg_assert_same(
		lang(array('string' => '{var:1} bounced', 'vars' => lang('Cheque') . ' A-1')),
		erp_outsider_movement_text(erp_movement_words_test_row(10, 'payment', 20, 'Cheque A-1 bounced: typed by staff', 'debit', 'payment'), $facts)
	);
	pg_assert_same(
		lang(array('string' => '{var:1} passed on', 'vars' => lang('Promissory note') . ' N-2')),
		erp_outsider_movement_text(erp_movement_words_test_row(11, 'payment', 21, 'Note N-2 passed on: typed by staff', 'debit', 'payment'), $facts)
	);
	pg_assert_same('Rent', erp_outsider_movement_text(erp_movement_words_test_row(12, 'payment', 22, 'Rent', 'debit', 'payment'), $facts), 'a payment of no cheque');
}

function test_erp_movement_words_change_nothing_but_the_description()
{
	$rows = array(
		erp_movement_words_test_row(1, 'cancel', 12, 'Old words: typed by staff'),
		erp_movement_words_test_row(9, 'collection', 12, 'Own words', 'credit', 'collection'),
	);
	$read = erp_outsider_statement_rows($rows, erp_movement_words_test_facts());

	pg_assert_true(strpos(json_encode($read), 'typed by staff') === false, 'the reason is not among the rows');
	pg_assert_same('Own words', $read[1]['description']);
	unset($rows[0]['description'], $read[0]['description']);
	pg_assert_same($rows[0], $read[0]);
}

// The letter's preview, its PDF, the mail, a template of the shop's own and
// My Invoices all read erp_reconciliation_data().
function test_erp_movement_words_are_read_by_every_paper()
{
	$letter = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');
	$words = strpos($letter, '$rows = erp_outsider_statement_rows($rows);');

	pg_assert_true($words !== false, 'the letter');
	pg_assert_true($words < strpos($letter, "'description' => (string) \$row['description']"), 'before its lines are made');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_account.php');
	pg_assert_contains('erp_statement_print_words(', $screen, 'the statement printed from the account\'s screen');
}

function test_erp_movement_words_on_the_sheet_and_on_the_screen()
{
	$html = erp_statement_print_words('<a href="#">Cheque A-1 bounced: typed</a>', 'Cheque A-1 bounced: typed', 'Cheque A-1 bounced <b>');

	pg_assert_contains('<span class="erp-paper-off"><a href="#">Cheque A-1 bounced: typed</a></span>', $html, 'the screen keeps the reason');
	pg_assert_contains('Cheque A-1 bounced &lt;b&gt;</span>', $html, 'the sheet has the paper\'s words');
	pg_assert_same('<a>Same</a>', erp_statement_print_words('<a>Same</a>', 'Same', 'Same'), 'one text is written once');
}

function test_erp_movement_words_leave_the_books_alone()
{
	// The ledger's own reader, which the account's screen starts from, and
	// the API keep the stored description.
	foreach (array('ledger.php', 'api_resources.php', 'accountant.php', 'export.php') as $file) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file), 'erp_outsider_') === false, $file . ' reads the stored words');
	}

	$cash = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
	pg_assert_contains("'Cancellation of receipt {var:1} dated {var:2}: {var:3}'", $cash, 'the reason is stored with the reversal');
}

function test_erp_movement_words_are_told_where_they_are_typed()
{
	$hidden = "lang('The reason is for the books and is not shown to the customer or supplier.')";

	pg_assert_contains($hidden, (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_receipt.php'));
	pg_assert_contains($hidden, (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_cheque.php'));
	pg_assert_contains("lang('The customer or supplier reads this on their statement.')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_receipt.php'));
}
