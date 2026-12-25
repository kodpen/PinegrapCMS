<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the abandoned-order mail's reading of a cart: the general job
 * makes the mail, and the e-mail campaign job cancels it at send time, only
 * for a cart holding an active line (not saved for later) of an enabled
 * product (pg_abandoned_order_lines_sql() in includes/fn/cart_recovery.php).
 * Also the dashboard's two readings of left carts: the Orders card's cart
 * total and the Carts box's link to the Orders list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery.php');

// A cart whose lines were all saved for later holds nothing to come back
// for: the mail would restore an empty cart.
function test_abandoned_order_lines_sql_leaves_saved_lines_out()
{
	$sql = pg_abandoned_order_lines_sql(' AND (order_items.saved_for_later = 0)');

	pg_assert_contains('EXISTS (', $sql, 'an EXISTS condition over the order\'s lines');
	pg_assert_contains('(order_items.order_id = orders.id)', $sql, 'the lines of the order read');
	pg_assert_contains("(products.enabled = '1')", $sql, 'an enabled product');
	pg_assert_contains('AND (order_items.saved_for_later = 0)', $sql, 'a line saved for later does not count');
	pg_assert_same(false, strpos($sql, 'NOT EXISTS'), 'the condition is not negated by the helper');

	$before = pg_abandoned_order_lines_sql('');
	pg_assert_same(false, strpos($before, 'saved_for_later'), 'before the column exists, no filter');
}

// An unfinished counter sale (orders.type = 'local') is the till's cart and
// carries the operator's own contact: it gets no abandoned-order mail, and a
// mail already due for it is cancelled at send time.
function test_abandoned_order_lines_sql_leaves_counter_carts_out()
{
	pg_assert_contains("(orders.type <> 'local')", pg_abandoned_order_lines_sql('', true), 'a counter cart is no left cart');
	pg_assert_same(false, strpos(pg_abandoned_order_lines_sql('', false), 'orders.type'), 'before the type column, no type test');
}

// A cart whose only product sold out meanwhile holds nothing the mail's link
// would bring back: the cart takes the line out as it opens. A product that
// tracks no stock or takes back orders still counts.
function test_abandoned_order_lines_sql_leaves_sold_out_lines_out()
{
	$sql = preg_replace('/\s+/', ' ', pg_abandoned_order_lines_sql('', false));

	pg_assert_contains("AND ((products.inventory <> '1') OR (products.backorder = '1') OR (products.inventory_quantity >= GREATEST(1, products.minimum_quantity)))", $sql, 'a line counts only while its product can be ordered');
}

// Both jobs read the cart through the helper with the active-line filter.
function test_abandoned_order_jobs_read_active_lines()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_same(1, substr_count($job, 'pg_abandoned_order_lines_sql(pg_order_item_active_sql())'), 'the general job makes the mail only for a cart with an active line');

	$send = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	pg_assert_same(1, preg_match('/NOT\s+"\s*\.\s*pg_abandoned_order_lines_sql\(pg_order_item_active_sql\(\)\)/', $send), 'the send-time cancel drops the mail of a cart with no active line');
}

// The dashboard's Orders card prints each open cart's total as the Orders
// list does: one read of the page's carts, a line saved for later left out.
function test_dashboard_orders_card_cart_total_as_the_orders_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_8.php');
	pg_assert_contains('pg_order_list_cart_totals($carts)', $source, 'the card reads the cart totals the Orders list reads');
	pg_assert_same(false, strpos($source, 'SUM(order_items.price * order_items.quantity)'), 'no per-cart sum that counts a saved line');
}

// The greeting's "N baskets left this week" opens the Orders list on that
// week's carts, not the list's default month.
function test_dashboard_greeting_baskets_link_holds_the_week()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
	pg_assert_same(false, strpos($source, "'view_orders.php?reset=true&status=incomplete'"), 'no link without the week');
	pg_assert_same(1, preg_match("/greeting_carts_link = \\\$greeting_link\\(pg_dashboard_list_url\\('view_orders\\.php', array\\(\\s*'reset'\\s*=> 'true',\\s*'status' => 'incomplete',\\s*'type'\\s*=> 'any'\\), \\\$greeting_week_start, \\\$greeting_now\\)/", $source), 'the link carries the week counted');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');

// A left cart has no billing name until the checkout's billing step, but
// it often holds a contact (a signed-in shopper, the address the reminder
// goes to): the Orders list names that contact instead of an empty cell.
function test_order_list_customer_falls_back_to_the_contact()
{
	pg_assert_same('Ece Demir', pg_order_list_customer_text('', '', '', 'Ece', 'Demir'), 'a cart with no billing name: the contact');
	pg_assert_same('Elif Kara', pg_order_list_customer_text('Elif', 'Kara', '', 'Ece', 'Demir'), 'a billing name wins');
	pg_assert_same('Kodpen Ltd.', pg_order_list_customer_text('', '', 'Kodpen Ltd.', 'Ece', 'Demir'), 'a billing company wins');
	pg_assert_same('', pg_order_list_customer_text('', '', '', null, null), 'nothing known: empty');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	pg_assert_contains("contacts.first_name AS contact_first_name", $list, 'the list reads the contact\'s name');
	pg_assert_contains("pg_order_list_customer_text(\$row['billing_first_name'], \$row['billing_last_name'], \$row['billing_company'], \$row['contact_first_name'], \$row['contact_last_name'], \$row['billing_country'] ?? '')", $list, 'the Customer cell falls back to it');
}

// The order screen of a cart lists and counts only the lines in the cart: a
// line saved for later was listed as bought and counted in "2 items, 3 units".
function test_order_screen_lists_a_carts_active_lines()
{
	$source = preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'));
	pg_assert_contains('WHERE order_items.order_id = ?" . pg_order_item_active_sql() . " ORDER BY ship_to_id', $source, 'a recipient holding only saved lines is not listed');
	pg_assert_contains('WHERE order_id = ? AND ship_to_id = ?" . pg_order_item_active_sql();', $source, 'a recipient\'s lines leave a saved line out');
	pg_assert_contains('WHERE order_id = ?" . pg_order_item_active_sql(); $result = db_q($query, array((string) $id))', $source, 'the lines of an order without recipients leave a saved line out');
}
