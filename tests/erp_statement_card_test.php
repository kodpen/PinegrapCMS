<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the statement on an account's card
 * (includes/erp/statement_card.php): how many movements it opens with, the
 * balance carried forward, and that an account of few movements is shown as
 * it always was. The balances against the whole statement of an account in a
 * database are in tests/erp_held_deposit_test.php, beside the deposits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('PG_ERP_ENTRY' => true, 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$') as $erp_statement_card_name => $erp_statement_card_value) {
	if (!defined($erp_statement_card_name)) {
		define($erp_statement_card_name, $erp_statement_card_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_card.php');

/** A statement of that many rows of 100, the first after $opening. */
function erp_statement_card_test_statement($count, $opening = 0)
{
	$rows = array();

	for ($i = 1; $i <= $count; $i++) {
		$rows[] = array('id' => $i, 'running_balance' => $opening + ($i * 100));
	}

	return array('opening' => $opening, 'rows' => $rows, 'closing' => $opening + ($count * 100));
}

function test_erp_statement_card_opens_whole_with_few_movements()
{
	foreach (array(0, 1, 199, 200) as $count) {
		pg_assert_same(0, erp_statement_card_shown(null, $count), $count . ' movements are all shown');
	}

	pg_assert_same(200, erp_statement_card_shown(null, 201));
	pg_assert_same(200, erp_statement_card_shown('', 30000));
	pg_assert_same(1000, erp_statement_card_shown('1000', 30000));
	pg_assert_same(0, erp_statement_card_shown('1000', 1000));
	pg_assert_same(0, erp_statement_card_shown('all', 30000));

	foreach (array('5', '-7', '1 OR 1', array('all'), '99999999999', '1.5') as $asked) {
		pg_assert_same(200, erp_statement_card_shown($asked, 30000), 'not a number of movements: ' . json_encode($asked));
	}
}

function test_erp_statement_card_adds_nothing_to_a_whole_statement()
{
	pg_assert_same('', erp_statement_card_carried_html(erp_statement_card_test_statement(3) + array('carried' => null)));
	pg_assert_same('', erp_statement_card_tools_html(200, 0, 'edit_erp_account.php?id=7'));
}

function test_erp_statement_card_cut_carries_the_balance_before_its_first_row()
{
	$cut = erp_statement_card_cut(erp_statement_card_test_statement(10, 5000), 4);
	pg_assert_same(array(7, 8, 9, 10), array_column($cut['rows'], 'id'));
	pg_assert_same(5600, $cut['carried'], 'the balance after the sixth');
	pg_assert_same(5700, $cut['rows'][0]['running_balance'], 'no row has another balance than before');
	pg_assert_same(6000, $cut['closing']);

	$cut = erp_statement_card_cut(erp_statement_card_test_statement(3, -5000), 4);
	pg_assert_same(3, count($cut['rows']));
	pg_assert_same(-5000, $cut['carried'], 'nothing cut: what the period began with');
}

// The deposits stand after the total owed and are not counted.
function test_erp_statement_card_cut_keeps_the_deposits()
{
	$statement = erp_statement_card_test_statement(5);
	$statement['rows'][] = array('id' => 'owed', 'heading' => true, 'running_balance' => 500);
	$statement['rows'][] = array('id' => 'deposit', 'running_balance' => 400);
	$cut = erp_statement_card_cut($statement, 2);

	pg_assert_same(array(4, 5, 'owed', 'deposit'), array_column($cut['rows'], 'id'));
	pg_assert_same(300, $cut['carried']);
}

function test_erp_statement_card_tools()
{
	$html = erp_statement_card_tools_html(30000, 200, 'edit_erp_account.php?id=7&send_to=a');

	pg_assert_contains('href="edit_erp_account.php?id=7&amp;send_to=a&amp;movements=1000#erp_statement_older" data-erp-statement-more="1000"', $html);
	pg_assert_contains('data-erp-statement-more="all"', $html);
	pg_assert_contains('class="erp-paper-off ', $html, 'not on the sheet');
	pg_assert_same(1, substr_count(erp_statement_card_tools_html(900, 200, 'x?id=7'), '<a '), 'the next step would be all of them');
	pg_assert_contains('data-pg-sort-fixed="top"', erp_statement_card_carried_html(array('carried' => -1250)), 'first in any sort');
}

// The sheet is handed to a customer: the script fetches the rest first.
function test_erp_statement_card_is_printed_whole()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_account_statement.js');
	$print = (string) strstr($script, "addEventListener('beforeprint'");

	pg_assert_contains('a[data-erp-statement-more="all"]', $print);
	pg_assert_contains("request.open('GET', all.href, false);", $print, 'waited for: the sheet is made when the event returns');
}

function test_erp_statement_card_is_the_one_the_account_shows()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_account.php');

	pg_assert_contains("erp_statement_card_shown(\$_GET['movements'] ?? null, \$movement_count)", $source);
	pg_assert_contains('$statement = erp_statement_card($account_id, $statement_shown);', $source);
	pg_assert_contains('$output_statement_rows = erp_statement_card_carried_html($statement);', $source, 'the carried balance is the first row');
	pg_assert_false(strpos($source, 'erp_account_statement($account_id)') !== false, 'the card reads no whole statement of its own');
}
