<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Orders list says about the orders its Type and Status
 * filters hide (includes/fn/order_list.php): the state and the links picked
 * from the counts, the count's SQL and the Type the list opens on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_list_default_type_is_every_type()
{
	pg_assert_same('any', pg_order_list_default_type(), 'the list opens on every type');
}

function test_order_list_hidden_note_nothing_hidden()
{
	$note = pg_order_list_hidden_note(5, 5, 5, 5);

	pg_assert_same('', $note['state'], 'rows shown and none hidden: nothing is said');
	pg_assert_same(0, $note['hidden'], 'no order is hidden');
	pg_assert_same('', pg_order_list_hidden_html($note, true), 'no markup');
}

function test_order_list_hidden_note_no_order_in_dates()
{
	$note = pg_order_list_hidden_note(0, 0, 0, 0);

	pg_assert_same('none', $note['state'], 'no order at all: the empty state');
	pg_assert_contains('href="add_order.php"', pg_order_list_hidden_html($note, true), 'Add order for whoever may open the counter');
	pg_assert_same(false, strpos(pg_order_list_hidden_html($note, false), 'add_order.php'), 'no Add order for anyone else');
	pg_assert_same(false, strpos(pg_order_list_hidden_html($note, true, true), 'add_order.php'), 'a narrowed list names its filters, not the counter');
}

function test_order_list_hidden_note_type_hides_rows()
{
	$note = pg_order_list_hidden_note(3, 5, 3, 5);

	pg_assert_same('note', $note['state'], 'rows shown and more hidden: a quiet line');
	pg_assert_same(2, $note['hidden'], 'two orders hidden');
	pg_assert_same(true, $note['all_types'], 'Show all types adds rows');
	pg_assert_same(false, $note['every_status'], 'Show every status would add nothing');
	pg_assert_same(false, $note['all'], 'no combined link');

	$html = pg_order_list_hidden_html($note, true);
	pg_assert_contains('view_orders.php?type=any', $html, 'the type link');
	pg_assert_same(false, strpos($html, 'status=any'), 'no status link');
	pg_assert_contains(h(lang(array('string' => '{var:1} orders of these dates are hidden by the filters.', 'vars' => array(pg_format_number(2, 0))))), $html, 'the line names the count');
}

function test_order_list_hidden_note_empty_list_both_links()
{
	$note = pg_order_list_hidden_note(0, 2, 1, 4);

	pg_assert_same('empty', $note['state'], 'every order hidden: the line stands in the empty state');
	pg_assert_same(4, $note['hidden'], 'four hidden');
	pg_assert_same(true, $note['all_types'], 'types link');
	pg_assert_same(true, $note['every_status'], 'status link');

	$html = pg_order_list_hidden_html($note, true);
	pg_assert_contains('ws-empty-screen', $html, 'the look\'s empty screen');
	pg_assert_contains(h(lang('One order of these dates is hidden by the filters.')), pg_order_list_hidden_html(pg_order_list_hidden_note(0, 1, 0, 1), true), 'one order: the singular line');
}

function test_order_list_hidden_note_only_both_together()
{
	$note = pg_order_list_hidden_note(2, 2, 2, 3);

	pg_assert_same(false, $note['all_types'], 'type alone adds nothing');
	pg_assert_same(false, $note['every_status'], 'status alone adds nothing');
	pg_assert_same(true, $note['all'], 'the combined link is offered');
	pg_assert_contains('type=any&amp;status=any', pg_order_list_hidden_html($note, true), 'the combined link');
}

function test_order_list_hidden_counts_sql()
{
	$sql = pg_order_list_hidden_counts_sql('FROM orders WHERE (orders.order_date >= 1)', "AND (orders.status = 'complete')", "AND (orders.type IN ('online', 'marketplace'))", 'AND (1 = 1)');

	pg_assert_contains("COUNT(DISTINCT IF(((orders.status = 'complete')), orders.id, NULL)) AS without_type", $sql, 'without type keeps status');
	pg_assert_contains("COUNT(DISTINCT IF(((orders.type IN ('online', 'marketplace'))), orders.id, NULL)) AS without_status", $sql, 'without status keeps type');
	pg_assert_contains('COUNT(DISTINCT orders.id) AS without_both', $sql, 'both off');
	pg_assert_same('1 = 1', pg_order_list_condition_sql(''), 'no filter is no condition');
}
