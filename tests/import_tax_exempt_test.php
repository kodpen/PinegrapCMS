<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customers a Shopify file marks tax exempt: the import makes
 * nobody exempt and names them in its report, as their contacts read when the
 * report is opened (includes/import/shopify.php, write_contact.php,
 * includes/fn/importers.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The helper's answers, run once; null when PHP cannot be started again.
function pg_test_import_tax_exempt()
{
	static $answer = false;

	if ($answer === false) {
		$answer = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_sms_consent_run.php') . ' US tax_exempt 2>&1', $lines);
			$answer = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
		}
	}

	return is_array($answer) ? $answer : null;
}

function test_import_tax_exempt_customers_are_named()
{
	if (($a = pg_test_import_tax_exempt()) === null) {
		return;
	}

	$names = array('Yes Lower', 'TRUE Upper', 'On File', '+15550000001', 'Only Name', 'Reseller Ltd');
	pg_assert_same(array('names' => $names, 'total' => 6, 'gone' => 0, 'no_contact' => 1), $a['first'], 'made, on file, by phone, by name, by company; an address twice is one');
	pg_assert_same(array('Yes Lower', 'TRUE Upper'), $a['first_two']['names'], 'the first of them');
	pg_assert_same(6, $a['first_two']['total'], 'with the number of all');
	pg_assert_contains('The file marks this customer tax exempt.', json_encode($a['lines']), 'a row that made no contact says so');
	pg_assert_contains('Springfield School', json_encode($a['lines']), 'by its company');
	pg_assert_same(0, preg_match('/[a-z@]/i', $a['kept']), 'the report keeps ids, no name an erasure would have to find');
	pg_assert_same(array(), preg_grep('/exempt/', $a['contact_columns']), 'nothing of it on the contact');
}

function test_import_tax_exempt_dry_run_tells_it()
{
	if (($a = pg_test_import_tax_exempt()) === null) {
		return;
	}

	pg_assert_same(8, $a['dry']['count']);
	pg_assert_same(array('a@x.test · Tax exempt', 'b@x.test', 'Tax exempt'), $a['dry']['details']);
	pg_assert_same('+15550000001', $a['dry']['title'], 'a customer with a number alone is named by it');
}

function test_import_tax_exempt_again_and_cut_off()
{
	if (($a = pg_test_import_tax_exempt()) === null) {
		return;
	}

	pg_assert_same($a['first'], $a['again'], 'a second upload names the same');
	pg_assert_same(array('names' => array('Cut One', 'Cut Two', 'Cut Three'), 'total' => 3, 'gone' => 0, 'no_contact' => 0), $a['cut'], 'gone on with: nobody twice, nobody lost');
	pg_assert_same(array('names' => array(), 'total' => 0, 'gone' => 0, 'no_contact' => 1), $a['other_line'], 'a row known by its line is not another file\'s customer');
}

function test_import_tax_exempt_contact_gone_since()
{
	if (($a = pg_test_import_tax_exempt()) === null) {
		return;
	}

	pg_assert_same(array('Yes Lower', 'On File', '+15550000001', 'Only Name', 'Stays After'), $a['later']['names'], 'a merged one is named by the contact that stayed');
	pg_assert_same(1, $a['later']['gone'], 'a deleted one is counted');
}

function test_import_tax_exempt_cells()
{
	if (($a = pg_test_import_tax_exempt()) === null) {
		return;
	}

	foreach ($a['cells'] as $index => $cell) {
		pg_assert_same($index < 8, $cell[1], 'the cell "' . $cell[0] . '"');
	}

	pg_assert_same(false, $a['no_column'], 'a file without the column');
}

function test_import_tax_exempt_four_thousand()
{
	if (($a = pg_test_import_tax_exempt()) === null) {
		return;
	}

	pg_assert_same(4000, $a['many']['total']);
	pg_assert_same(50, count($a['many']['names']));
	pg_assert_same(4000, $a['many_all'], 'all of them for the download');
}
