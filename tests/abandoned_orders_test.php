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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Asks pg_abandoned_order_places_lapsed() about carts of a boat firm: event 3
 * sails on four dates kept apart (0 has ended, 1 was called off, 2 sails), 4
 * is one date of its own. Product 6 takes one place, 7 takes none.
 *
 * @param array $carts     lists of array(event id, date number, product id)
 * @param array $change    fields of both events
 * @param bool  $calendars whether calendars are on
 * @return array|null
 */
function abandoned_orders_test_lapsed(array $carts, array $change = array(), $calendars = true)
{
	return pg_test_php_run("define('PG_FUNCTIONS_DIR', \$pg_dir);\ndefine('CALENDARS', " . var_export($calendars, true) . ");\n"
		. "\$carts = " . var_export($carts, true) . ";\n\$change = " . var_export($change, true) . ";\n" . <<<'PHP'
function e($text) { return addslashes((string) $text); }
function pg_order_item_active_sql() { return ''; }
function pg_schema_has($table, $column = '') { return true; }
function pg_stock_web_sql($table, $kind) { return 'products.inventory_quantity'; }
function db_value($sql) { return (strpos($sql, 'FROM calendar_event_products LIMIT 1') !== false) ? '1' : ''; }
function db_items($sql) {
	if (strpos($sql, 'FROM calendar_event_exceptions') !== false) {
		return (strpos($sql, "= '3'") !== false) ? array(array('recurrence_number' => '1')) : array();
	}
	if (strpos($sql, 'FROM order_items') !== false && strpos($sql, 'INNER JOIN products') !== false) {
		return $GLOBALS['lines'];
	}
	if (strpos($sql, 'calendar_event_products') !== false) {
		$rows = array();
		foreach (array(3, 4) as $event) {
			$rows[] = array('calendar_event_id' => $event, 'product_id' => 6, 'places' => 1, 'max_per_date' => 0, 'sold' => 1);
			$rows[] = array('calendar_event_id' => $event, 'product_id' => 7, 'places' => 0, 'max_per_date' => 0, 'sold' => 1);
		}
		return $rows;
	}
	return array();
}
function check_for_recurring_instance_in_the_future($id) { return false; }
function get_calendar_event($id, $number) {
	if (!in_array($id, array(3, 4), true)) {
		return false;
	}
	$day = ($number === 0 && $id === 3) ? '-1 day' : '+' . (2 + $number) . ' days';
	return $GLOBALS['change'] + array('id' => $id, 'published' => 1, 'reservations' => 1, 'limit_reservations' => 1, 'number_of_remaining_spots' => 40,
		'recurrence' => ($id === 3) ? 1 : 0, 'total_recurrence_number' => ($id === 3) ? 3 : 0, 'separate_reservations' => ($id === 3) ? 1 : 0, 'reservations_close_minutes' => 0,
		'start_date_and_time' => date('Y-m-d 10:00:00', strtotime($day)), 'end_date_and_time' => date('Y-m-d 13:00:00', strtotime($day)));
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery.php');
$out = array();
foreach ($carts as $cart) {
	$lines = array();
	foreach ($cart as $at => $line) {
		$lines[] = array('id' => $at + 1, 'calendar_event_id' => $line[0], 'recurrence_number' => $line[1], 'product_id' => $line[2], 'quantity' => 2);
	}
	$out[] = pg_abandoned_order_places_lapsed(1);
}
echo json_encode($out);
PHP
	);
}

// The evening before, the trip in the cart is called off: the reminder's
// link opened a cart that had just taken its only line out.
function test_abandoned_order_places_lapsed()
{
	$carts = array(
		array(array(3, 1, 6)),
		array(array(3, 0, 6)),
		array(array(5, 0, 6)),
		array(array(3, 1, 6), array(3, 0, 6)),
		array(array(3, 2, 6)),
		array(array(4, 0, 6)),
		array(array(3, 1, 6), array(3, 2, 6)),
		array(array(3, 1, 6), array(0, 0, 9)),
		array(),
		array(array(3, 1, 6), array(3, 2, 7)),
		array(array(3, 2, 6), array(3, 2, 7)),
	);
	$run = abandoned_orders_test_lapsed($carts);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, false, false, false, false, false, true, false), $run,
		'called off, ended, deleted, two gone; still to sail, a single event, one of two, beside goods, an empty cart, an infant alone, an infant with an adult');

	$sails = array(array(array(3, 2, 6)));
	pg_assert_same(array(true), abandoned_orders_test_lapsed($sails, array('number_of_remaining_spots' => 0)), 'the date is full');
	pg_assert_same(array(false), abandoned_orders_test_lapsed($sails, array('limit_reservations' => 0, 'number_of_remaining_spots' => 0)), 'no limit of places');
	pg_assert_same(array(true), abandoned_orders_test_lapsed($sails, array('published' => 0)), 'no longer published');
	pg_assert_same(array(true), abandoned_orders_test_lapsed($sails, array('reservations' => 0)), 'no longer reserved');
	pg_assert_same(array(true), abandoned_orders_test_lapsed($sails, array('reservations_close_minutes' => 14400)), 'its sale has closed');
	pg_assert_same(array(false), abandoned_orders_test_lapsed(array(array(array(3, 1, 6))), array(), false), 'with calendars off the cart checks no place');
}

// Both jobs ask it, before the mail is made and before a due one is sent.
function test_abandoned_order_jobs_ask_for_the_places()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$made = strpos($job, "'action' => 'order_abandoned',");
	$asked = strpos($job, "pg_abandoned_order_places_lapsed((int) \$order['id'])");
	pg_assert_true(($asked !== false) && ($asked < $made), 'the general job asks before the mail is made');

	$send = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	pg_assert_same(1, substr_count($send, 'pg_abandoned_order_mails_close_lapsed();'), 'the campaign job closes a due mail');
}
