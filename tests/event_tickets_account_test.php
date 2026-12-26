<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the my account widget's tickets section
 * (includes/fn/widgets_event_tickets.php): the words of each order's row
 * and the names its query falls back on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_event_tickets.php');

function event_tickets_account_test_view($tickets, $valid)
{
	return pg_event_tickets_account_view(array(
		array('id' => 41, 'order_number' => '12340', 'order_date' => 1763460000, 'tickets' => $tickets, 'valid' => $valid, 'titles' => 'Jazz night'),
	), str_repeat('ab', 32), '/tickets.php', 'j/n/Y');
}

// An order of one ticket said "1 tickets" in the section and the list.
function test_event_tickets_account_one_ticket_is_singular()
{
	$one = event_tickets_account_test_view(1, 1);
	pg_assert_same('1 ticket', $one[0]['count_label'], 'one ticket');
	pg_assert_contains('1 ticket<', pg_event_tickets_account_html($one), 'the section says one ticket');
	pg_assert_same('1 ticket', pg_sw_list_account_ticket_rows(7, $one)['account.tickets'][7][0]['__tickets_count_label'], 'and the list');

	$two = event_tickets_account_test_view(2, 0);
	pg_assert_same('2 tickets', $two[0]['count_label'], 'two tickets');
}

// A ticket whose event and product were both deleted gave its order a row
// with no name: the tickets page names it by the order line, so does the
// section.
function test_event_tickets_account_names_fall_back_on_the_order_line()
{
	$fn = new ReflectionFunction('pg_event_tickets_account_rows');
	$lines = file($fn->getFileName());
	$source = implode('', array_slice($lines, $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));

	pg_assert_contains('LEFT JOIN order_items ON order_items.id = event_tickets.order_item_id', $source, 'the order line is read');
	pg_assert_contains("NULLIF(order_items.product_name, '')", $source, 'and named when the product is gone');
}

// The section counted the ticket of a deleted event, or of a date taken off
// the calendar, among the valid ones.
function test_event_tickets_account_leaves_out_dates_off_the_calendar()
{
	$rows = array(
		array('id' => 41, 'tickets' => 3, 'valid' => 3),
		array('id' => 42, 'tickets' => 1, 'valid' => 1),
	);
	$groups = array(
		array('order_id' => 41, 'calendar_event_id' => 12, 'recurrence_number' => 0, 'n' => 1),
		array('order_id' => 41, 'calendar_event_id' => 12, 'recurrence_number' => 2, 'n' => 2),
		array('order_id' => 42, 'calendar_event_id' => 12, 'recurrence_number' => 2, 'n' => 1),
	);
	$asked = 0;
	$left = pg_event_tickets_account_without_gone($rows, $groups, function ($event_id, $number) use (&$asked) {
		$asked++;

		return ($event_id === 12) && ($number === 2);
	});

	pg_assert_same(array(1, 0), array_column($left, 'valid'), 'only the dates that take place count');
	pg_assert_same(array(3, 1), array_column($left, 'tickets'), 'the tickets are all still there');
	pg_assert_same(2, $asked, 'each date is asked about once');
}

// Tickets sold at the counter stood in the cashier's My Account, with the
// link that opens them, and not in the buyer's.
function test_event_tickets_account_counter_sale_is_the_buyers()
{
	$function = new ReflectionFunction('pg_event_tickets_account_rows');
	$lines = file($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	pg_assert_contains('WHERE " . $own_orders_sql . "', $source, 'by one condition');
	pg_assert_contains('$own_orders_sql = pg_order_rights_orders_sql((int) $user_id);', $source, 'the account\'s site orders and the counter sales made to it');
	pg_assert_false(strpos($source, 'orders.user_id =') !== false, 'never by user_id alone');
}
