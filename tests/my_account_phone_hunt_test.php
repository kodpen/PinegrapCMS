<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer's own pages on a phone: the rows of the designed
 * address book and order view that wrap, a long subscription name, and the
 * lines and totals of the classic View Order page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_maph_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function _test_maph_node($class, $children = array(), $bindings = array())
{
	return array('type' => 'semantic', 'props' => array('cssClass' => $class, '_bindings' => $bindings), 'children' => $children);
}

// The buttons of a saved address stood outside the card, and outside the
// page, beside an address wider than a phone.
function test_my_account_phone_address_row_wraps()
{
	$tree = _test_maph_node('list-group', array(_test_maph_node('list-group-item d-flex justify-content-between align-items-start gap-3', array(
		_test_maph_node('', array(_test_maph_node('small', array(), array('text' => '__recipient_address')))),
		_test_maph_node('d-flex gap-2 flex-shrink-0', array(_test_maph_node('btn', array(), array('href' => '__recipient_edit_url')))),
	))));
	pg_sw_fit_rows($tree, array('__recipient_edit_url', '__recipient_remove_url'));
	$row = $tree['children'][0];
	pg_assert_same('list-group-item d-flex justify-content-between align-items-start gap-3 flex-wrap', $row['props']['cssClass']);
	pg_assert_same('text-break', $row['children'][0]['props']['cssClass']);
	pg_assert_same('d-flex gap-2 flex-shrink-0 ms-auto', $row['children'][1]['props']['cssClass']);
	pg_assert_contains("pg_sw_fit_rows(\$tree, array('__recipient_edit_url', '__recipient_remove_url'))", _test_maph_source('includes/fn/widgets_account.php'));
}

// What a designer said about a row's wrapping stays.
function test_my_account_phone_designers_row_stays()
{
	foreach (array('d-flex justify-content-between flex-nowrap', 'd-flex justify-content-between flex-column flex-md-row', 'row') as $class) {
		$tree = _test_maph_node($class, array(_test_maph_node('a'), _test_maph_node('b', array(), array('text' => '__order_total'))));
		$before = $tree;
		pg_sw_fit_rows($tree, array('__order_total'));
		pg_assert_same($before, $tree, $class);
	}
}

// Bootstrap's right to left sheet has no .text-break: the word that is too
// long breaks by the software's own sheet there.
function test_my_account_phone_long_word_breaks_right_to_left()
{
	pg_assert_same(1, preg_match('/^\.text-break \{\s*overflow-wrap: anywhere;/m', _test_maph_source('assets/css/pg_rtl.css')));
}

// A subscription's product name without a space pushed the page to twice a
// phone's width.
function test_my_account_phone_subscription_name_breaks()
{
	$view = array(array('product' => 'X', 'amount' => '1', 'tone' => 'success', 'status_label' => 'Active', 'next' => '', 'price' => '',
		'card' => '', 'event' => '', 'address' => '', 'address_note' => '', 'confirm_url' => '', 'actions_html' => ''));
	pg_assert_contains('<span class="fw-semibold text-break">X</span>', pg_subscription_customer_view_html($view));
	pg_assert_contains('"fw-semibold text-break"', json_encode(pg_acct_part('subscriptions')));
}

// An event's name did the same on the page of an order's tickets.
function test_my_account_phone_ticket_title_breaks()
{
	pg_assert_contains('<div class="flex-grow-1 text-break">', _test_maph_source('includes/fn/event_tickets_page.php'));
}

// The order view's Totals card: a sum of five digits beside "Gesamtsumme"
// ran into the word and out of the card on a tablet.
function test_my_account_phone_order_totals_wrap()
{
	$tree = _test_maph_node('card-body', array(
		_test_maph_node('d-flex justify-content-between mb-1', array(_test_maph_node('mb-0'), _test_maph_node('mb-0 small', array(), array('text' => '__order_subtotal')))),
		_test_maph_node('d-flex justify-content-between', array(_test_maph_node('mb-0 fw-bold'), _test_maph_node('mb-0 fw-bold fs-5', array(), array('text' => '__order_total')))),
	));
	pg_sw_fit_order_totals($tree);
	pg_assert_same('d-flex justify-content-between mb-1 flex-wrap column-gap-2', $tree['children'][0]['props']['cssClass']);
	pg_assert_same('mb-0 fw-bold fs-5 ms-auto', $tree['children'][1]['children'][1]['props']['cssClass']);
	pg_assert_contains('pg_sw_fit_order_totals($tree_decoded);', _test_maph_source('includes/fn/widgets.php'));
}

// A line of the classic order pages on a phone, where its cells stand in one
// row: "1 -$499.95" read as a negative price (the dash says nothing was
// shipped), "2 (2)$299.95" and "Monthly1" ran together, and a recurring
// line gave its amount before its price.
function test_my_account_phone_classic_line_reads_in_order()
{
	$view = _test_maph_source('get_view_order_screen_content.php');
	pg_assert_contains('<td class="mobile_hide" style="vertical-align: top; text-align: center; white-space: nowrap;">-</td>', $view);
	pg_assert_contains('white-space: nowrap; margin-inline-end: .5em">(\' . pg_format_number($shipped_quantity, 0) . \')</td>', $view);

	foreach (array('get_view_order_screen_content.php', 'get_order_receipt.php', 'get_order_preview.php') as $file) {
		$source = _test_maph_source($file);
		$line = substr($source, (int) strpos($source, '$output_recurring_products .='), 1800);
		pg_assert_contains('<td class="mobile_left" style="vertical-align: top; margin-inline-end: .5em">\' . h(lang($recurring_payment_period)) . \'</td>', $line, $file);
		pg_assert_contains('<td class="mobile_left" style="vertical-align: top; text-align: center; margin-inline-end: .5em">\' . $output_quantity', $line, $file);
		pg_assert_contains('<td class="mobile_left" style="vertical-align: top; text-align: right; white-space: nowrap">\' . $output_product_price', $line, $file);
	}
}

// The Payment Schedule of a recurring line said "Monthly" and "[no limit]"
// in every language.
function test_my_account_phone_payment_schedule_is_translated()
{
	foreach (array('get_view_order_screen_content.php', 'get_order_receipt.php', 'get_order_preview.php') as $file) {
		$source = _test_maph_source($file);
		pg_assert_same(false, strpos($source, "= '[no limit]'"), $file);
		pg_assert_contains("'[' . h(lang('no limit')) . ']'", $source, $file);
		pg_assert_contains("<td>' . h(lang(\$recurring_payment_period)) . '</td>", $source, $file);
	}
}

// The Recurring Charges table has no cell for a shipped quantity: with its
// heading there the price stood under "Shipped" and the amount under "Price".
function test_my_account_phone_recurring_headings_match_cells()
{
	$source = _test_maph_source('get_view_order_screen_content.php');
	$from = (int) strpos($source, '<th class="heading_frequency"');
	$heading = substr($source, $from, (int) strpos($source, '</tr>', $from) - $from);
	pg_assert_same(4, substr_count($heading, '<th '));
	pg_assert_same(false, strpos($heading, 'shipped_quantity'));
}

// The hairlines of the totals rows stood under the word and under the amount,
// with nothing between them.
function test_my_account_phone_totals_line_crosses_the_row()
{
	$css = (string) preg_replace('/\s+/', '', _test_maph_source('livesite.src.css'));

	foreach (array('order_view', 'order_receipt', 'order_preview') as $page) {
		pg_assert_contains('.software_' . $page . 'tr.order_totals.data', $css, $page);
	}

	pg_assert_contains('tr.order_totals.data{display:flex;}', $css);
	pg_assert_contains('tr.order_totals.data>td:first-child{flex:11auto;text-align:start!important;}', $css);
}

// A page read from right to left kept the classic order pages' cells in left
// to right order.
function test_my_account_phone_classic_lines_right_to_left()
{
	$css = (string) preg_replace('/\s+/', '', _test_maph_source('assets/css/pg_rtl.css'));
	pg_assert_contains('.software_order_view.mobile_left', $css);
	pg_assert_contains('.software_order_preview.mobile_left{float:right!important;}', $css);
	pg_assert_contains('.software_order_preview.mobile_right{float:left!important;}', $css);
}

// The built-in My Account screen cut its wide tables at the page's edge, with
// the buttons of an address and of an order behind it: each table scrolls in
// a box of its own. The cancelled orders' table comes from
// pg_my_account_cancelled_block().
function test_my_account_phone_built_in_tables_scroll()
{
	$source = _test_maph_source('includes/templates/my_account_system.php')
		. _test_maph_source('includes/fn/my_account_orders.php');
	$wide = 0;
	preg_match_all('/<div[^>]*>\s*<table[^>]*style="width: 100%"[^>]*>/', $source, $boxes);

	foreach ($boxes[0] as $box) {
		pg_assert_contains('overflow-x: auto', $box);
		$wide++;
	}

	pg_assert_same(substr_count($source, 'style="width: 100%">'), $wide);
	pg_assert_same(6, $wide);
}
