<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP list screens of expenses, bank statements, purchase
 * orders and quotes: a list that stops at its row limit says so, and the
 * figures beside it count every row, not only the rows drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_money_screens_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_erp_bank_statements_summary_counts_every_statement()
{
	$source = erp_money_screens_source('erp_bank_statements.php');

	// The list stops at the latest 200 statements; the summary summed the
	// drawn rows, so the lines still to do of older statements were lost.
	pg_assert_false(strpos($source, '$summary_open += ') !== false, 'the summary is not summed from the drawn rows');
	pg_assert_contains('FROM erp_bank_statement_lines l', $source, 'the lines still to do are counted over every statement');
	pg_assert_contains('COUNT(*) AS statements', $source, 'the statements are counted over every statement');
	pg_assert_contains("'The latest {var:1} statements are shown.'", $source, 'a full list says it stops');
	pg_assert_contains('$statements_shown = 200;', $source, 'the screen knows the list limit');
}

function test_erp_expenses_list_says_when_it_stops()
{
	$source = erp_money_screens_source('erp_expenses.php');

	// The list drew the newest 1000 expenses with no word, while the figure
	// cards and By category count every expense of the period.
	pg_assert_contains("'limit' => \$list_limit + 1", $source, 'one more row than shown is asked for, to know the list is cut');
	pg_assert_contains('array_slice($expenses, 0, $list_limit)', $source, 'only the limit is drawn');
	pg_assert_contains("'The latest {var:1} expenses of the period are shown; the figures count them all. Narrow the period or search to see the others.'", $source, 'a cut list says so');
}

function test_erp_purchase_order_and_quote_filter_note_counts_are_not_capped_silently()
{
	foreach (array('erp_purchase_orders.php', 'erp_quotes.php') as $file) {
		$source = erp_money_screens_source($file);

		// The note above one account's list showed "(300)" for an account
		// with more, as if that were all of them.
		pg_assert_false(strpos($source, "'(' . count(\$rows) . ')'") !== false, $file . ': the note does not print the capped row count as the total');
		pg_assert_contains("(count(\$rows) >= 300) ? '300+'", $source, $file . ': a full list reads as 300+');
	}
}
