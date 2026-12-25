<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Bank statements: an amount followed by a currency abbreviation with dots
 * (T.L.) keeps its decimals, the account a line names is the only one whose
 * tax number or name it holds, a name inside a longer one aside, a failed line
 * insert stops the build, and a build holds its bank account while it
 * matches.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

function erp_bank_statements_hunt_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

// A dot or comma outside the number (T.L., TL.) is no decimal separator: the
// amount read a hundred times too large.
function test_erp_bank_amount_currency_dots_outside_number()
{
	pg_assert_same(123456, erp_bank_amount('1.234,56 T.L.'), 'T.L. after');
	pg_assert_same(123456, erp_bank_amount('1.234,56 TL.'), 'TL. after');
	pg_assert_same(-123456, erp_bank_amount('-1.234,56 T.L.'), 'negative with T.L.');
	pg_assert_same(123456, erp_bank_amount('T.L. 1.234,56'), 'T.L. before');
	pg_assert_same(-123456, erp_bank_amount('1.234,56 T.L.-'), 'trailing minus behind T.L.');
	// Unchanged readings.
	pg_assert_same(50, erp_bank_amount('.50'), 'leading decimal separator');
	pg_assert_same(-50, erp_bank_amount('-,50'), 'negative leading decimal separator');
	pg_assert_same(1234500, erp_bank_amount('12.345'), 'thousands only');
	pg_assert_same(-123456, erp_bank_amount('(1.234,56)'), 'parentheses');
	pg_assert_same(null, erp_bank_amount('T.L.'), 'no digit');
}

function erp_bank_statements_hunt_accounts()
{
	return array(
		array('id' => 1, 'title' => 'Yılmaz İnşaat', 'tax_number' => '1234567890'),
		array('id' => 2, 'title' => 'Yılmaz İnşaat Ticaret', 'tax_number' => '11234567890'),
		array('id' => 3, 'title' => 'Deniz Gıda', 'tax_number' => ''),
		array('id' => 4, 'title' => 'Deniz Gıda', 'tax_number' => ''),
		array('id' => 5, 'title' => 'Kuzey Lojistik', 'tax_number' => '9876543210'),
		array('id' => 6, 'title' => 'Kuzey Depo', 'tax_number' => '9876543210'),
	);
}

// A name inside a longer one gives way to it: "Yılmaz İnşaat" sits inside
// "Yılmaz İnşaat Ticaret", and the first account in the list took the line.
function test_erp_bank_line_account_longest_name()
{
	$pick = erp_bank_line_account('EFT YILMAZ INSAAT TICARET LTD', erp_bank_statements_hunt_accounts());
	pg_assert_same(2, $pick['account_id'], 'longer name');
	pg_assert_same('name', $pick['by'], 'by name');

	$pick = erp_bank_line_account('EFT YILMAZ INSAAT', erp_bank_statements_hunt_accounts());
	pg_assert_same(1, $pick['account_id'], 'shorter name alone');
}

// Accounts of different names in one line: which are named, and which one is
// the answer (0 for none).
function test_erp_bank_line_account_different_names()
{
	$accounts = array(
		array('id' => 1, 'title' => 'Ayşe Demir', 'tax_number' => '', 'status' => 'active'),
		array('id' => 2, 'title' => 'Kaya Mobilya', 'tax_number' => '1234567890', 'status' => 'active'),
		array('id' => 3, 'title' => 'Yılmaz İnşaat', 'tax_number' => '', 'status' => 'active'),
		array('id' => 4, 'title' => 'Yılmaz İnşaat Ticaret', 'tax_number' => '', 'status' => 'active'),
		array('id' => 5, 'title' => 'Işık Çiçekçilik', 'tax_number' => '', 'status' => 'passive'),
		array('id' => 6, 'title' => 'Demir Kaya', 'tax_number' => '', 'status' => 'active'),
		array('id' => 7, 'title' => 'Yılmaz İnşaat Ticaret', 'tax_number' => '', 'status' => 'active'),
	);
	$one_ticaret = array_slice($accounts, 0, 6);
	$cases = array(
		'two names' => array('Ayşe Demir / Kaya Mobilya', $one_ticaret, 0, array(1, 2)),
		'the other way round' => array('KAYA MOBILYA AYSE DEMIR', $one_ticaret, 0, array(1, 2)),
		'one inside the other' => array('EFT YILMAZ INSAAT TICARET LTD', $one_ticaret, 4, array(4)),
		'the inner one again after it' => array('YILMAZ INSAAT TICARET / YILMAZ INSAAT', $one_ticaret, 0, array(3, 4)),
		'the inner one again before it' => array('YILMAZ INSAAT YILMAZ INSAAT TICARET', $one_ticaret, 0, array(3, 4)),
		'the longer one twice' => array('YILMAZ INSAAT TICARET YILMAZ INSAAT TICARET', $one_ticaret, 4, array(4)),
		'the inner one twice' => array('YILMAZ INSAAT YILMAZ INSAAT', $one_ticaret, 3, array(3)),
		'one inside another, beside a third' => array('YILMAZ INSAAT TICARET AYSE DEMIR', $one_ticaret, 0, array(1, 4)),
		'one inside two of one longer name' => array('YILMAZ INSAAT TICARET', $accounts, 0, array(4, 7)),
		'three names' => array('AYSE DEMIR, KAYA MOBILYA, YILMAZ INSAAT', $one_ticaret, 0, array(1, 2, 3)),
		'two names that share a word' => array('DEMIR KAYA MOBILYA', $one_ticaret, 0, array(2, 6)),
		'one of them passive' => array('AYSE DEMIR ISIK CICEKCILIK', $one_ticaret, 0, array(1, 5)),
		'capitals with their dots' => array('AYŞE DEMİR / IŞIK ÇİÇEKÇİLİK / KAYA MOBİLYA', $one_ticaret, 0, array(1, 2, 5)),
		'the tax number of one, the name of another' => array('AYSE DEMIR VKN 1234567890', $one_ticaret, 2, array(2)),
	);

	foreach ($cases as $label => $case) {
		$pick = erp_bank_line_account($case[0], $case[1]);
		$named = array_keys($pick['accounts']);
		sort($named);
		pg_assert_same($case[2], $pick['account_id'], $label);
		pg_assert_same($case[3], $named, $label . ': the accounts named');
	}

	$pick = erp_bank_line_account('AYSE DEMIR ISIK CICEKCILIK', $one_ticaret);
	pg_assert_same(false, $pick['accounts'][5] ?? null, 'the passive one is told apart');
}

// A transfer line names the sender and the receiver: an account that carries
// the site's own name does not hold the other one's money back.
function test_erp_bank_line_account_own_name()
{
	$accounts = array(
		array('id' => 1, 'title' => 'Ayşe Demir', 'tax_number' => '', 'status' => 'active'),
		array('id' => 2, 'title' => 'Kıyı Mobilya Ltd', 'tax_number' => '1234567890', 'status' => 'active'),
		array('id' => 3, 'title' => 'Kıyı Mobilya', 'tax_number' => '', 'status' => 'active'),
		array('id' => 4, 'title' => 'Hof Winkler', 'tax_number' => 'ATU87654321', 'status' => 'active'),
	);
	$own = array('name' => 'KIYI MOBİLYA LTD', 'tax_number' => '');
	pg_assert_same(1, erp_bank_line_account('GONDEREN AYSE DEMIR ALICI KIYI MOBILYA LTD', $accounts, $own)['account_id'], 'sender and receiver');
	pg_assert_same(array(1 => true), erp_bank_line_account('GONDEREN AYSE DEMIR ALICI KIYI MOBILYA LTD', $accounts, $own)['accounts'], 'only the other one is named');
	pg_assert_same(2, erp_bank_line_account('VIRMAN KIYI MOBILYA LTD', $accounts, $own)['account_id'], 'the own name alone');
	pg_assert_same(0, erp_bank_line_account('AYSE DEMIR HOF WINKLER KIYI MOBILYA LTD', $accounts, $own)['account_id'], 'two others');
	pg_assert_same(0, erp_bank_line_account('GONDEREN AYSE DEMIR ALICI KIYI MOBILYA LTD', $accounts)['account_id'], 'a site without a name');

	// The seller's tax number, in the settings with a space.
	$taxed = array('name' => 'Another Spelling', 'tax_number' => '123 456 7890');
	pg_assert_same(1, erp_bank_line_account('AYSE DEMIR ALICI VKN 1234567890', $accounts, $taxed)['account_id'], 'the own tax number beside a name');
	pg_assert_same(1, erp_bank_line_account('AYSE DEMIR ALICI KIYI MOBILYA LTD', $accounts, $taxed)['account_id'], 'the own account under another spelling');
	pg_assert_same(4, erp_bank_line_account('ATU87654321 ALICI VKN 1234567890', $accounts, $taxed)['account_id'], 'two tax numbers, one of them the own');
	pg_assert_same(0, erp_bank_line_account('AYSE DEMIR HOF WINKLER VKN 1234567890', $accounts, $taxed)['account_id'], 'the own tax number beside two names');
	$pick = erp_bank_line_account('VIRMAN KIYI MOBILYA LTD VKN 1234567890', $accounts, $taxed);
	pg_assert_same(2, $pick['account_id'], 'the own tax number alone');
	pg_assert_same('tax', $pick['by'], 'by tax number');
	$accounts[1]['status'] = 'passive';
	pg_assert_same(1, erp_bank_line_account('GONDEREN AYSE DEMIR ALICI KIYI MOBILYA LTD', $accounts, $own)['account_id'], 'the own account is passive');
}

// Two accounts of one name, or of one tax number, are no suggestion: the
// bulk step would record the money on whichever came first.
function test_erp_bank_line_account_alike_accounts_give_none()
{
	pg_assert_same(0, erp_bank_line_account('HAVALE DENIZ GIDA', erp_bank_statements_hunt_accounts())['account_id'], 'one name, two accounts');
	pg_assert_same(0, erp_bank_line_account('VKN 9876543210 ODEME', erp_bank_statements_hunt_accounts())['account_id'], 'one tax number, two accounts');
}

// A tax number counts only as a whole run of digits: it was looked for in
// all the line's digits joined, so a ten-digit number matched inside an
// eleven-digit one or across an IBAN's groups.
function test_erp_bank_line_account_tax_number_whole()
{
	$pick = erp_bank_line_account('TCKN 11234567890 KIRA', erp_bank_statements_hunt_accounts());
	pg_assert_same(2, $pick['account_id'], 'eleven digits are not the ten inside them');
	pg_assert_same('tax', $pick['by'], 'by tax number');

	$pick = erp_bank_line_account('VKN:1234567890', erp_bank_statements_hunt_accounts());
	pg_assert_same(1, $pick['account_id'], 'ten digits after a colon');

	pg_assert_same(0, erp_bank_line_account('IBAN TR12 3456 7890 0000 1111 22', array(array('id' => 9, 'title' => 'Ab', 'tax_number' => '1234567890')))['account_id'], 'not across IBAN groups');
	pg_assert_same(0, erp_bank_line_account('', erp_bank_statements_hunt_accounts())['account_id'], 'no words');
}

function test_erp_bank_line_suggestion_uses_account_pick()
{
	$import = erp_bank_statements_hunt_source('includes/erp/bank_import.php');
	$suggest = substr($import, strpos($import, 'function erp_bank_line_suggestion('), 2500);
	pg_assert_contains('erp_bank_line_account($words, $accounts, ', $suggest, 'suggestion asks the pick');
}

// A line insert that failed counted as "taken in before" and the build
// committed the statement without it.
function test_erp_bank_statement_build_stops_on_failed_insert()
{
	$import = erp_bank_statements_hunt_source('includes/erp/bank_import.php');
	$build = substr($import, strpos($import, 'function erp_bank_statement_build('), 6000);
	pg_assert_contains("if (\$ok === false) {\n            \$error = erp_db_error();\n            erp_tx_rollback();", $build, 'failed insert rolls back');
}

// Two statements of one bank account built at once both saw a movement as
// free and matched it to a line each.
function test_erp_bank_statement_build_holds_till_while_matching()
{
	$import = erp_bank_statements_hunt_source('includes/erp/bank_import.php');
	$build = substr($import, strpos($import, 'function erp_bank_statement_build('), 6000);
	$lock = strpos($build, "SELECT id FROM erp_cash_accounts WHERE id = '\" . \$till_id . \"' LIMIT 1 FOR UPDATE");
	pg_assert_true($lock !== false, 'till row locked');
	pg_assert_true(($lock !== false) && ($lock < strpos($build, 'erp_bank_statement_rows(')), 'before any line is read or matched');
}

// An account that left keeps its name: its money went to the one still active
// under the same name, even with the tax number of the one who left beside it.
function test_erp_bank_line_account_passive_namesake()
{
	$accounts = array(
		array('id' => 1, 'title' => 'Johann Huber', 'tax_number' => 'ATU12345675', 'status' => 'passive'),
		array('id' => 2, 'title' => 'Johann Huber', 'tax_number' => '', 'status' => 'active'),
		array('id' => 3, 'title' => 'Hof Winkler', 'tax_number' => 'ATU87654321', 'status' => 'active'),
		array('id' => 4, 'title' => 'Alte Mühle', 'tax_number' => '', 'status' => 'passive'),
	);
	pg_assert_same(0, erp_bank_line_account('SEPA JOHANN HUBER NOVEMBER', $accounts)['account_id'], 'one of the two left');
	pg_assert_same(0, erp_bank_line_account('JOHANN HUBER ATU12345675', $accounts)['account_id'], 'the number is that of the one who left');
	pg_assert_same(0, erp_bank_line_account('ALTE MUHLE', $accounts)['account_id'], 'an account that left is not suggested itself');
	pg_assert_same(3, erp_bank_line_account('HOF WINKLER', $accounts)['account_id'], 'a name of its own');

	$pick = erp_bank_line_account('Abrechnung UID:atu87654321/11', $accounts);
	pg_assert_same(3, $pick['account_id'], 'a tax number with letters, whole');
	pg_assert_same('tax', $pick['by']);
	pg_assert_same(0, erp_bank_line_account('REF XATU876543219', $accounts)['account_id'], 'not inside a longer run');

	$import = erp_bank_statements_hunt_source('includes/erp/bank_import.php');
	pg_assert_contains('db_items("SELECT id, title, tax_number, status FROM erp_accounts")', $import, 'the accounts that left are read too');
}
