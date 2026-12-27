<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic shop pages and their endpoints while the shop is
 * switched off (Site Settings > Features): the pages draw nothing and the
 * endpoints refuse before they write an order, a line or a session value
 * (includes/fn/shop_switch.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_shop_off_reads_the_switch()
{
	pg_assert_true(pg_shop_off(false), 'switched off');
	pg_assert_false(pg_shop_off(true), 'switched on');
	pg_assert_same(!(defined('ECOMMERCE') && (ECOMMERCE === true)), pg_shop_off(), 'the site\'s own switch');
}

// Every classic shop page returns nothing before it reads its settings,
// writes the session or prints a price.
function test_shop_off_classic_pages_draw_nothing()
{
	$pages = array('get_order_form', 'get_catalog', 'get_catalog_detail',
		'get_shipping_address_and_arrival', 'get_shipping_method', 'get_billing_information');

	foreach ($pages as $page) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $page . '.php');
		$found = preg_match('/^function ' . $page . '\(\$properties\)\s*\{\s*(?:\/\/[^\n]*\s*)*if \(pg_shop_off\(\)\) \{\s*return \'\';/m', $source);
		pg_assert_same(1, $found, $page . '() does not start with the shop check');
	}
}

// The cart, express order and order preview pages still name the order the visitor has
// just placed, and nothing else.
function test_shop_off_cart_pages_draw_only_the_placed_order()
{
	foreach (array('get_express_order', 'get_shopping_cart', 'get_order_preview') as $page) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $page . '.php');
		$found = preg_match('/^function ' . $page . '\(\$properties\)\s*\{\s*(?:\/\/[^\n]*\s*)*require_once\([^\n]*completed_order_line\.php\'\);\s*\$completed_order_line = [^\n]*pg_completed_order_line\(\)[^\n]*;\s*(?:\/\/[^\n]*\s*)*if \(pg_shop_off\(\)\) \{\s*return \$completed_order_line;/m', $source);
		pg_assert_same(1, $found, $page . '() does not start with the placed order and the shop check');
	}
}

// The endpoints refuse as the first thing after init.php.
function test_shop_off_endpoints_refuse_first()
{
	$endpoints = array('order_form', 'shopping_cart', 'cart_action', 'catalog_detail', 'shipping_address_and_arrival',
		'shipping_method', 'billing_information', 'order_history_reorder', 'order_history_retrieve_order',
		'remove_item_from_cart');

	foreach ($endpoints as $endpoint) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $endpoint . '.php');
		$found = preg_match('/^include\(\'init\.php\'\);\s*(?:require_once\([^\n]*\s*)*(?:\/\/[^\n]*\s*)*pg_shop_off_refuse\(\);/m', $source);
		pg_assert_same(1, $found, $endpoint . '.php does not start with the shop check');
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/add_to_cart.php');
	$check = strpos($source, 'if (pg_shop_off()) {');
	pg_assert_true($check !== false, 'add_to_cart() does not check the shop');
	pg_assert_true($check < strpos($source, 'initialize_order()'), 'add_to_cart() checks after the order is opened');
}

// The two checkout endpoints a payment service sends the visitor back to:
// a submit is refused at once, a return only when there is no order to finish.
function test_shop_off_checkout_endpoints_keep_the_payment_return()
{
	foreach (array('express_order', 'order_preview') as $endpoint) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $endpoint . '.php');
		$refuse = strpos($source, "    pg_shop_off_refuse();\n");
		$return = strpos($source, "pg_shop_off_refuse_return('" . $endpoint . "', \$_GET['mode'] ?? '');");

		pg_assert_true($refuse !== false, $endpoint . '.php: a submit is not refused');
		pg_assert_true($refuse < strpos($source, 'validate_token_field();'), $endpoint . '.php: refused after the token');
		pg_assert_true($return !== false, $endpoint . '.php: a return is not checked');
		pg_assert_true($return < strpos($source, "\ninitialize_order();"), $endpoint . '.php: a return is checked after an order is opened');
	}
}

function test_shop_off_return_goes_on_only_with_an_unfinished_order()
{
	pg_assert_true(pg_shop_off_return_goes_on(12, 'incomplete'), 'an order waiting for its payment');
	pg_assert_false(pg_shop_off_return_goes_on(12, 'complete'), 'completed by the service\'s message');
	pg_assert_false(pg_shop_off_return_goes_on(12, ''), 'a deleted order');
	pg_assert_false(pg_shop_off_return_goes_on(0, ''), 'no order in the session');
}

// An event's reservation puts its product in a cart, so it stops there, and
// its waiting list with it. An event without a product is not refused for
// the shop.
function test_shop_off_event_reservation_is_refused()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');
	$found = preg_match('/if \(\(\(string\) \$calendar_event\[\'product_id\'\] !== \'\'\) && pg_shop_off\(\)\) \{\s*log_activity\([^\n]*\n\s*pg_shop_off_refuse\(\);/', $source, $match, PREG_OFFSET_CAPTURE);

	pg_assert_same(1, $found, 'reserve_calendar_event.php does not check the shop');
	pg_assert_true($match[0][1] < strpos($source, "get_field_value('waiting_list')"), 'checked after the waiting list is written');
	pg_assert_true($match[0][1] < strpos($source, "\ninitialize_order();"), 'checked after the order is opened');
}

function test_shop_off_event_page_has_no_reserve_button()
{
	$reserve = function ($shop_on) {
		return pg_sw_calendar_reserve_form_html('/pinegrap/reserve_calendar_event.php', '', '/event?id=4', 12, 4, 0, 'Reserve', $shop_on);
	};

	pg_assert_same('', $reserve(false), 'the event widget, switched off');
	pg_assert_contains('>Reserve</button>', $reserve(true), 'the event widget, switched on');

	$legacy = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');
	pg_assert_contains("&& (\$calendar_event['product_enabled'] == 1)\n            && !pg_shop_off()", $legacy, 'the classic event page');
	pg_assert_contains('if (pg_shop_off()', pg_test_function_source('pg_stock_notify_event_line'), 'the waiting list of a full date');

	$calendar = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	pg_assert_contains('return $open && !pg_shop_off();', pg_test_function_source('pg_calendar_occurrence_open'), 'the calendar\'s dot reads as closed');
	// The month and week, the upcoming list and the panel's month ask it.
	pg_assert_same(3, substr_count($calendar, 'pg_calendar_occurrence_availability($event, $calendar_event, $user)'), 'every list asks the one rule');
	pg_assert_contains("'open'         => pg_calendar_occurrence_open(\$event, \$detail, \$user)", $calendar, 'the panel\'s month too');
	pg_assert_contains('pg_calendar_occurrence_states($event, pg_calendar_occurrence_open($event, $calendar_event, $user))', $calendar, 'and the panel\'s week');
	pg_assert_false(strpos($calendar, 'pg_calendar_availability_icon(true, $user)') !== false, 'no dot is open whatever the shop is');
}

// While the shop is off My Account and the View Order page still show an order
// already placed, without Reorder and Retrieve, and no cart to open again.
function test_shop_off_view_order_has_no_reorder_or_retrieve()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_same(1, preg_match('/if \(\$status != \'incomplete\'\) \{\s*if \(!pg_shop_off\(\)\) \{\s*\$output_primary_button = [^\n]*order_history_reorder\.php/', $screen), 'Reorder');
	pg_assert_same(1, preg_match('/!pg_shop_off\(\)\) \{\s*\$output_primary_button = [^\n]*order_history_retrieve_order\.php/', $screen), 'Retrieve');

	$template = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/view_order.php');
	pg_assert_same(1, preg_match('/<\?php else:\?>\s*<\?php if \(!pg_shop_off\(\)\):\?>\s*<a href="[^\n]*order_history_reorder\.php/', $template), 'Reorder of the layout');
	pg_assert_same(1, preg_match('/!pg_shop_off\(\)\):\?>\s*<a href="[^\n]*order_history_retrieve_order\.php/', $template), 'Retrieve of the layout');

	$account = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_my_account.php');
	$orders = strpos($account, "\n    if (pg_shop_part_open('orders')) {");
	pg_assert_true(($orders !== false) && ($orders < strpos($account, "\$complete_orders = db_items(")), 'My Account asks for the orders\' part');
	pg_assert_contains("\$incomplete_orders = pg_shop_off() ? array() : db_items(", $account, 'no cart');

	foreach (array('my_account', 'my_account_system') as $name) {
		$template = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/' . $name . '.php');
		pg_assert_same(1, preg_match('/<\?php if \(!pg_shop_off\(\)\): \?>\s*<a href="<\?=h\(\$order\[\'reorder_url\'\]\)\?>"/', $template), 'Reorder of ' . $name);
	}
}

// The designer's order view while the shop is off: the order this session has
// just completed, any other as long as the shop holds placed orders, and no
// cancel form, whose endpoint refuses.
function test_shop_off_designed_receipt_draws_the_order_just_placed()
{
	pg_assert_true(pg_shop_off_order_drawn(812, 812, false), 'the order just placed');
	pg_assert_true(pg_shop_off_order_drawn('812', '812', false), 'the ids as text');
	pg_assert_false(pg_shop_off_order_drawn(813, 812, false, false), 'another order');
	pg_assert_false(pg_shop_off_order_drawn(812, 0, false, false), 'a session that completed none');
	pg_assert_true(pg_shop_off_order_drawn(813, 812, false, true), 'a shop that holds orders: the widget\'s own access rule decides');
	pg_assert_false(pg_shop_off_order_drawn(0, 0, false, true), 'no order asked for');
	pg_assert_true(pg_shop_off_order_drawn(813, 0, true), 'the shop on: the widget\'s own access rule decides');

	$view = pg_test_function_source('_render_system_widget_order_view');
	$check = strpos($view, "if (!pg_shop_off_order_drawn(\$order_id, (\$email_order_id > 0) ? \$email_order_id : (\$_SESSION['ecommerce']['completed_order_id'] ?? 0))) return '';");
	pg_assert_true($check !== false, 'the widget asks, for the receipt e-mail with the order it is sent for: it goes out before the session names the order');
	pg_assert_true($check > strpos($view, "\$order_id = (int)\$_GET['id'];"), 'once the order is known');
	pg_assert_true($check < strpos($view, 'FROM orders'), 'before the order is read');
	pg_assert_false(strpos($view, 'ECOMMERCE !== true') !== false, 'no earlier way out');
	pg_assert_contains('if (!$is_owner && !$just_completed && !$is_receipt_mail) {', $view, 'the access rule');
	pg_assert_contains('$can_print_invoice = ($shop_orders && ', $view, 'the printed order as its endpoint');
	pg_assert_contains('$_ov_cancel_allowed = !$shop_off && ', $view, 'no cancel form');
	pg_assert_contains('$_ov_returns      = ($shop_orders && ', $view, 'the return form as its endpoint');
}
