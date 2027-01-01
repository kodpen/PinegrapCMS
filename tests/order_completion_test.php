<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order completion function (includes/fn/order_completion.php):
 * the UPDATE that makes a cart an order only while it is still incomplete
 * (the once-only lock), its columns and values, and the writes that follow
 * it. The tail of submit_order() is pinned as one sequence of writes, read
 * from the source with pg_order_complete()'s body spliced in where it is
 * called, so moving a write into the function keeps its place.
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

// The body of a named function in a file, from its signature to the closing
// brace at the start of a line; '' when it is not there.
function order_completion_test_function_text($path, $name)
{
	if (!is_file($path)) {
		return '';
	}

	$source = pg_test_read_source($path);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false ? strlen($source) : $end + 3) - $start);
}

// submit_order() from the payment driver branch to the end of the file, with
// the body of each completion function put where submit_order() calls it.
function order_completion_test_tail()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$tail = substr($source, (int) strpos($source, 'pg_payment_checkout_driver('));
	$module = PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php';

	foreach (array('pg_order_complete', 'pg_order_complete_lines', 'pg_order_complete_receipt', 'pg_order_complete_preorder_days', 'pg_order_complete_ship_dates', 'pg_order_complete_line_stock', 'pg_order_complete_line_reservation', 'pg_order_complete_line_membership', 'pg_order_complete_line_membership_in_turn', 'pg_order_complete_line_folder_access', 'pg_order_complete_line_folder_access_in_turn', 'pg_order_complete_line_gift_cards', 'pg_order_line_product_form_fields', 'pg_order_complete_line_form_update', 'pg_order_line_watcher', 'pg_order_complete_line_form_create', 'pg_order_form_insert_query', 'pg_order_complete_line_watcher', 'pg_order_complete_campaigns', 'pg_order_complete_line_comments', 'pg_order_complete_line_email_page', 'pg_order_complete_line_campaigns', 'pg_order_complete_private_access', 'pg_order_complete_rewards', 'pg_order_complete_contact_groups', 'pg_order_complete_abandoned_campaigns', 'pg_order_complete_visitor', 'pg_order_complete_announce', 'pg_order_complete_key_code', 'pg_order_complete_gift_cards', 'pg_order_complete_commission') as $name) {
		$call = strpos($tail, $name . '(');

		if ($call !== false) {
			$tail = substr($tail, 0, $call) . order_completion_test_function_text($module, $name) . substr($tail, $call);
		}
	}

	return $tail;
}

// pg_order_complete() and the product loop it runs, as one text.
function order_completion_test_completion_text()
{
	$module = PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php';

	return order_completion_test_function_text($module, 'pg_order_complete') . order_completion_test_function_text($module, 'pg_order_complete_lines');
}

// A stage function is called once by the completion and never by
// submit_order() itself, so one call completes the whole order.
function order_completion_test_assert_staged($name, $label = '')
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$label = ($label === '') ? $name : $label;

	pg_assert_same(0, substr_count($source, $name . '('), $label . ': not called by submit_order()');
	pg_assert_same(1, substr_count(order_completion_test_completion_text(), $name . '('), $label . ': called once by the completion');
}

function order_completion_test_bind($query)
{
	return ($query === null) ? null : pg_db_bind($query['sql'], $query['params'], 'addslashes');
}

function test_order_completion_tail_writes_in_order()
{
	$tail = order_completion_test_tail();

	// Each step: one or more texts, the first found after the previous step
	// counts. The completing UPDATE is written inline today and built by
	// pg_order_complete_query() once it moved.
	$steps = array(
		'order completed' => array("status = 'complete'", 'pg_order_complete_query('),
		'saved lines dropped' => array('pg_order_drop_saved_lines('),
		'order number locked' => array('LOCK TABLES next_order_number WRITE'),
		'order number advanced' => array('UPDATE next_order_number SET next_order_number = next_order_number + 1'),
		'order number unlocked' => array('UNLOCK TABLES'),
		'order number written' => array('SET order_number = ?'),
		'legal documents kept' => array('pg_legal_documents_store('),
		'order.created queued' => array("pg_announce('order.created'"),
		'order SMS queued' => array('pg_sms_order_received('),
		'key code use' => array('"UPDATE key_codes'),
		'gift card redemption' => array('"UPDATE gift_cards'),
		'gift card error mail' => array("'subject' => pg_log_lang(array('string' => 'Gift card error'))"),
		'affiliate commission' => array('"INSERT INTO commissions ('),
		'recurring commission profiles' => array('"INSERT INTO recurring_commission_profiles ('),
		'receipt e-mail' => array('pg_legal_documents_attachments('),
		'order campaigns' => array("'action' => 'order_completed'"),
		'stock' => array('pg_stock_order_take('),
		'stock announced' => array('pg_product_stock_changed('),
		'reservation spots' => array("pg_reservation_spots_write(\$calendar_event_id"),
		'membership extended' => array('UPDATE contacts SET expiration_date = ? WHERE member_id = ?'),
		'folder access' => array('pg_folder_right_write('),
		'gift cards issued' => array('"INSERT INTO gift_cards ('),
		'product form read' => array('FROM form_data'),
		'submitted form updated' => array('"UPDATE forms'),
		'submitted form created' => array('"INSERT INTO forms ('),
		'submitted form e-mails' => array("'action' => 'custom_form_submitted'"),
		'watcher added' => array('"INSERT INTO watchers ('),
		'comment added' => array('"INSERT INTO comments ('),
		'comment e-mails' => array('send_comment_email_to_administrators('),
		'page e-mailed' => array("'Product Information'"),
		'product campaigns' => array("'action' => 'product_ordered'"),
		'address book' => array('"INSERT INTO address_book ('),
		'ship and delivery dates' => array("delivery_date = '", 'delivery_date = ?'),
		'private access' => array('ECOMMERCE_PRIVATE_FOLDER_ID'),
		'reward points' => array('UPDATE user SET user_reward_points = LAST_INSERT_ID(user_reward_points + ?)'),
		'reward membership' => array('UPDATE contacts SET expiration_date = ? WHERE id = ?'),
		'reward e-mail' => array('ECOMMERCE_REWARD_PROGRAM_EMAIL_SUBJECT'),
		'contact groups' => array('pg_audience_door_join($contact_id, (int) $contact_group_id);'),
		'abandoned campaigns cancelled' => array('"UPDATE email_campaigns'),
		'visitor record' => array('UPDATE visitors'),
		'activity log' => array("pg_log_lang(array('string' => 'Order was completed'))"),
		'new_order notification' => array("'action' => 'new_order'"),
		'receipt order id kept' => array("\$_SESSION['ecommerce']['completed_order_id'] = (\$_SESSION"),
		'post-save hook' => array('eval(prepare_for_eval($post_save_hook_code))'),
		'ERP invoice' => array('pg_erp_auto_invoice('),
		'cart emptied' => array("unset(\$_SESSION['ecommerce']['order_id']);"),
	);

	$at = 0;

	foreach ($steps as $label => $texts) {
		$found = false;

		foreach ($texts as $text) {
			$position = strpos($tail, $text, $at);

			if (($position !== false) && (($found === false) || ($position < $found))) {
				$found = $position;
			}
		}

		pg_assert_true($found !== false, $label . ' after the previous step');

		if ($found !== false) {
			$at = $found + 1;
		}
	}
}

function test_order_completion_number_written_once()
{
	$tail = order_completion_test_tail();

	pg_assert_same(1, substr_count($tail, 'LOCK TABLES next_order_number WRITE'), 'one order number per completion');
	pg_assert_same(1, substr_count($tail, "pg_announce('order.created'"), 'one order.created');
	pg_assert_same(1, substr_count($tail, 'pg_sms_order_received('), 'one order SMS');
}

function test_order_completion_submit_order_calls_the_function()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_same(1, substr_count($source, 'pg_order_complete('), 'submit_order() completes through the function');
	pg_assert_same(0, substr_count($source, "status = 'complete',"), 'no completing UPDATE of its own');
	pg_assert_same(0, substr_count($source, 'next_order_number'), 'no order number of its own');
	pg_assert_true(function_exists('pg_order_complete'), 'the function is loaded with functions.php');
}

function test_order_completion_function_reads_no_session_or_form()
{
	$text = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$code = '';

	foreach (token_get_all((string) $text) as $token) {
		if (!is_array($token) || !in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
			$code .= is_array($token) ? $token[1] : $token;
		}
	}

	foreach (array('$_SESSION', '$_POST', '$_GET', '$_REQUEST', '$liveform') as $source) {
		pg_assert_same(false, strpos($code, $source), 'no ' . $source);
	}
}

function test_order_completion_query_locks_on_incomplete()
{
	$sql = order_completion_test_bind(pg_order_complete_query(42, array(
		'payment_method' => 'Credit/Debit Card',
		'total' => 12345,
		'transaction_id' => "pi_3a'b",
		'ip_address' => '203.0.113.9',
	)));

	pg_assert_same(
		"UPDATE orders SET payment_method = 'Credit/Debit Card', total = '12345', transaction_id = 'pi_3a\\'b', ip_address = IFNULL(INET_ATON('203.0.113.9'), 0), status = 'complete' WHERE id = 42 AND status = 'incomplete'",
		$sql,
		'the columns in the given order, then the status, only while incomplete'
	);
}

function test_order_completion_query_quotes_values_as_before()
{
	// The inline UPDATE quoted every value; a figure is written the same way.
	$sql = order_completion_test_bind(pg_order_complete_query(7, array('subtotal' => 1999, 'discount' => 0, 'commission' => 12.5)));

	pg_assert_contains("subtotal = '1999', discount = '0', commission = '12.5'", (string) $sql, 'figures as quoted text');
}

function test_order_completion_query_refuses_unknown_column()
{
	pg_assert_same(null, pg_order_complete_query(7, array('status' => 'exported')), 'the status is the function\'s own');
	pg_assert_same(null, pg_order_complete_query(7, array('total; DROP' => 1)), 'not a column');
	pg_assert_same(null, pg_order_complete_query(0, array('total' => 1)), 'no order');
	pg_assert_same(null, pg_order_complete_query(7, array('total' => array(1))), 'one value per column');
}

function test_order_completion_query_without_values()
{
	pg_assert_same(
		"UPDATE orders SET status = 'complete' WHERE id = 9 AND status = 'incomplete'",
		order_completion_test_bind(pg_order_complete_query(9, array())),
		'an order the payment completes keeps its figures'
	);
}

function test_order_completion_columns_cover_the_checkout()
{
	// Every column the checkout's completing UPDATE wrote.
	$checkout = array(
		'payment_method', 'erp_on_account', 'erp_account_id',
		'card_type', 'card_number', 'expiration_month', 'expiration_year', 'cardholder', 'card_verification_number',
		'subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'total',
		'payment_installment', 'installment_charges', 'commission', 'order_date', 'user_id', 'special_offer_code',
		'last_modified_timestamp', 'transaction_id', 'paid_at', 'authorization_code', 'tracking_code',
		'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'affiliate_code', 'ip_address',
	);

	pg_assert_same(array(), array_values(array_diff($checkout, pg_order_complete_columns())), 'none missing');
	pg_assert_false(in_array('status', pg_order_complete_columns(), true), 'not the status');
	pg_assert_false(in_array('order_number', pg_order_complete_columns(), true), 'not the number');
}

function test_order_completion_submit_order_calls_the_stage_functions()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	order_completion_test_assert_staged('pg_order_complete_receipt', 'the receipt e-mail');
	order_completion_test_assert_staged('pg_order_complete_ship_dates', 'the ship dates');
	pg_assert_same(0, substr_count($source, 'INSERT INTO address_book'), 'no address book write of its own');
	pg_assert_same(0, substr_count($source, 'get_order_receipt_in_plain_text('), 'no receipt of its own');
}

function test_order_completion_receipt_bcc_list()
{
	pg_assert_same(
		array('shop@example.com', 'maker@example.com', 'other@example.com'),
		pg_order_receipt_bcc_list('shop@example.com', array('maker@example.com', '', 'shop@example.com', 'not an address', 'maker@example.com', 'other@example.com')),
		'the store first, then each valid product address once, in line order'
	);
	pg_assert_same(array('maker@example.com'), pg_order_receipt_bcc_list('', array('maker@example.com')), 'no store address');
	pg_assert_same(array(), pg_order_receipt_bcc_list('', array()), 'nobody');
}

function test_order_completion_receipt_bcc_list_one_copy_per_mailbox()
{
	// An address typed in other capitals is the same mailbox: it gets one copy.
	pg_assert_same(
		array('Shop@Example.com', 'maker@example.com'),
		pg_order_receipt_bcc_list('Shop@Example.com', array('shop@example.com', 'maker@example.com', 'MAKER@example.com')),
		'one copy per address whatever its capitals'
	);
}

function test_order_completion_transit_date_backwards_from_arrival()
{
	// Arrival Thursday 2026-12-24, 2 transit days, no weekend transit: the
	// arrival day counts, then each counted day before it.
	pg_assert_same('2026-12-22', pg_order_transit_date('2026-12-24', 2, -1, false, false, array()), 'Thu, Wed, Tue');
	// Arrival Monday: the weekend is skipped.
	pg_assert_same('2026-12-03', pg_order_transit_date('2026-12-07', 2, -1, false, false, array()), 'Mon, Fri, Thu');
	pg_assert_same('2026-12-05', pg_order_transit_date('2026-12-07', 2, -1, true, true, array()), 'Mon, Sun, Sat');
	pg_assert_same('2026-12-02', pg_order_transit_date('2026-12-07', 2, -1, false, false, array('2026-12-04')), 'an excluded date is skipped');
}

function test_order_completion_transit_date_forwards_from_ship_date()
{
	pg_assert_same('2026-12-08', pg_order_transit_date('2026-12-04', 2, 1, false, false, array()), 'Fri, Mon, Tue');
	pg_assert_same('2026-12-04', pg_order_transit_date('2026-12-04', 0, 1, false, false, array()), 'no transit days');
	pg_assert_same('2026-12-09', pg_order_transit_date('2026-12-04', 2, 1, false, false, array('2026-12-08')), 'an excluded date is skipped');
}

function test_order_completion_ship_date_adjustment()
{
	pg_assert_same('2026-12-01', pg_order_ship_date_adjusted('2026-12-03', -2, '2026-11-20'), 'earlier');
	pg_assert_same('2026-12-05', pg_order_ship_date_adjusted('2026-12-03', 2, '2026-11-20'), 'later');
	pg_assert_same('2026-11-20', pg_order_ship_date_adjusted('2026-11-21', -3, '2026-11-20'), 'never before the order date');
	pg_assert_same('2026-12-03', pg_order_ship_date_adjusted('2026-12-03', 0, '2026-11-20'), 'no adjustment');
}

function test_order_completion_submit_order_calls_the_line_functions()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	foreach (array('pg_order_complete_line_stock', 'pg_order_complete_line_reservation', 'pg_order_complete_line_membership', 'pg_order_complete_line_folder_access') as $name) {
		order_completion_test_assert_staged($name);
	}

	pg_assert_same(0, substr_count($source, 'remaining_reservation_spots'), 'no reservation write of its own');
	pg_assert_same(0, substr_count($source, 'UPDATE products SET inventory_quantity'), 'no stock write of its own');
}

function test_order_completion_extended_until()
{
	pg_assert_same('2027-01-30', pg_order_extended_until('2026-12-01', 30, 2, '2026-11-10'), 'a future end moves on by days x quantity');
	pg_assert_same('2026-11-20', pg_order_extended_until('2026-11-01', 10, 1, '2026-11-10'), 'a past end starts from today');
	pg_assert_same('2026-11-20', pg_order_extended_until('2026-11-10', 10, 1, '2026-11-10'), 'ending today starts from today');
	pg_assert_same('2026-11-20', pg_order_extended_until('', 10, 1, '2026-11-10'), 'no end yet starts from today');
}

function test_order_completion_extended_until_over_a_clock_change()
{
	// A day the clocks go back has 25 hours: counting days as 86400 seconds
	// from midnight ends an hour short, on the day before.
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	try {
		pg_assert_same('2026-11-09', pg_order_extended_until('', 30, 1, '2026-10-10'), 'thirty days over the autumn clock change');
		pg_assert_same('2026-10-25', pg_order_extended_until('', 1, 1, '2026-10-24'), 'one day bought the day before the clock change');
		pg_assert_same('2026-11-09', pg_order_recurring_commission_start('Monthly', '2026-10-10', strtotime('2026-10-10 00:30:00')), 'a monthly start over the clock change');
	} finally {
		date_default_timezone_set($zone);
	}
}

function test_order_completion_folder_access_extends()
{
	pg_assert_true(pg_order_folder_access_extends('', ''), 'no access yet');
	pg_assert_true(pg_order_folder_access_extends('1', '2026-12-01'), 'access that ends');
	pg_assert_false(pg_order_folder_access_extends('1', '0000-00-00'), 'access for ever stays');
	pg_assert_false(pg_order_folder_access_extends('2', '2026-12-01'), 'edit rights stay');
}

function test_order_completion_submit_order_issues_gift_cards_through_the_function()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	order_completion_test_assert_staged('pg_order_complete_line_gift_cards', 'one call in the product loop');
	pg_assert_same(0, substr_count($source, 'INSERT INTO gift_cards'), 'no gift card write of its own');
	pg_assert_same(0, substr_count($source, "'gift_card_ordered'"), 'no gift card e-mail of its own');
}

function test_order_completion_gift_card_count()
{
	pg_assert_same(3, pg_order_gift_card_count(3), 'one card per unit');
	pg_assert_same(100, pg_order_gift_card_count(100), 'up to 100');
	pg_assert_same(100, pg_order_gift_card_count(250), 'never more than 100');
	pg_assert_same(0, pg_order_gift_card_count(0), 'none');
}

function test_order_completion_gift_card_expiration()
{
	$today = mktime(10, 0, 0, 11, 10, 2026);

	pg_assert_same('', pg_order_gift_card_expiration('0000-00-00', 0, $today), 'no validity days: no end');
	pg_assert_same('', pg_order_gift_card_expiration('2026-12-01', 0, $today), 'no validity days, a delivery date: no end');
	pg_assert_same('2026-12-10', pg_order_gift_card_expiration('0000-00-00', 30, $today), 'sent now: from today');
	pg_assert_same('2026-12-31', pg_order_gift_card_expiration('2026-12-01', 30, $today), 'sent later: from the delivery date');

	// No recipient row (NULL), an empty or a broken date: counted from
	// today, never from 1970 (a card that was expired the day it was issued).
	pg_assert_same('2027-11-10', pg_order_gift_card_expiration(null, 365, $today), 'no recipient row: from today');
	pg_assert_same('2027-11-10', pg_order_gift_card_expiration('', 365, $today), 'empty date: from today');
	pg_assert_same('2027-11-10', pg_order_gift_card_expiration('2026-02-30', 365, $today), 'not a real date: from today');
	pg_assert_same('2026-11-11', pg_order_gift_card_expiration('0000-00-00', '1', $today), 'days as the setting string');

	// Calendar days: a DST change inside the window moves no day.
	$previous = date_default_timezone_get();
	date_default_timezone_set('America/New_York');
	pg_assert_same('2026-11-02', pg_order_gift_card_expiration('0000-00-00', 1, mktime(0, 30, 0, 11, 1, 2026)), 'over the clock change: the next day');
	pg_assert_same('2026-03-09', pg_order_gift_card_expiration('2026-03-07', 2, $today), 'delivery date over the spring change');
	date_default_timezone_set($previous);
}

function test_order_completion_gift_card_send_time()
{
	pg_assert_same('', pg_order_gift_card_send_time('0000-00-00'), 'no delivery date: sent at once');
	pg_assert_same('2026-12-01 12:00:00', pg_order_gift_card_send_time('2026-12-01'), 'noon of the delivery date');
}

function test_order_completion_submit_order_prepares_line_fields_through_the_functions()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	foreach (array('pg_order_line_variable_fields', 'pg_order_line_product_form_fields', 'pg_order_complete_line_form_update') as $name) {
		order_completion_test_assert_staged($name);
	}

	pg_assert_same(0, substr_count($source, "'name' => 'billing_salutation'"), 'no variable fields of its own');
	pg_assert_same(0, substr_count($source, "(product_submit_form_fields.action = 'update')"), 'no form update of its own');
}

function test_order_completion_line_variable_fields()
{
	$order = array(
		'billing_salutation' => 'Ms.', 'billing_first_name' => 'Ada', 'billing_last_name' => 'Lovelace',
		'billing_company' => 'Engines', 'billing_address_1' => '1 Road', 'billing_address_2' => 'Flat 2',
		'billing_city' => 'London', 'billing_state' => 'LDN', 'billing_zip_code' => 'N1',
		'billing_country' => 'GB', 'billing_phone_number' => '123', 'billing_fax_number' => '456',
		'billing_email_address' => 'ada@example.com', 'custom_field_1' => 'c1', 'custom_field_2' => 'c2',
		'po_number' => 'PO-7', 'total' => 123456, 'order_number' => 1001, 'order_date' => mktime(14, 5, 6, 11, 10, 2026),
	);

	$fields = pg_order_line_variable_fields($order, 3);
	$by_name = array();

	foreach ($fields as $field) {
		$by_name[$field['name']] = $field;
	}

	pg_assert_same(
		array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number', 'total', 'order_number', 'order_date_and_time', 'quantity', 'quantity_plural_suffix', 'quantity_plural_suffix_es'),
		array_column($fields, 'name'),
		'the names in the order the checkout gave them'
	);
	pg_assert_same('Ada', $by_name['billing_first_name']['data'], 'from the order row');
	pg_assert_same('1234.56', $by_name['total']['data'], 'the total in major units, two decimals');
	pg_assert_same(array('name' => 'order_date_and_time', 'data' => '2026-11-10 14:05:06', 'type' => 'date and time'), $by_name['order_date_and_time'], 'the order date');
	pg_assert_same(3, $by_name['quantity']['data'], 'the quantity');
	pg_assert_same('s', $by_name['quantity_plural_suffix']['data'], 'plural');
	pg_assert_same('es', $by_name['quantity_plural_suffix_es']['data'], 'plural es');

	$one = pg_order_line_variable_fields($order, 1);
	pg_assert_same('', $one[20]['data'], 'one: no suffix');
	pg_assert_same('', $one[21]['data'], 'one: no es suffix');
}

function test_order_completion_product_form_fields()
{
	$items = array(
		array('quantity_number' => '1', 'form_field_id' => '5', 'data' => 'Red', 'name' => 'colour', 'type' => 'check box'),
		array('quantity_number' => '1', 'form_field_id' => '5', 'data' => 'Blue', 'name' => 'colour', 'type' => 'check box'),
		array('quantity_number' => '1', 'form_field_id' => '6', 'data' => 'Ada', 'name' => 'name', 'type' => 'text box'),
		array('quantity_number' => '2', 'form_field_id' => '6', 'data' => 'Bob', 'name' => 'name', 'type' => 'text box'),
	);

	pg_assert_same(
		array(
			1 => array(
				array('name' => 'colour', 'data' => 'Red, Blue', 'type' => 'check box', 'values' => array('Red', 'Blue')),
				array('name' => 'name', 'data' => 'Ada', 'type' => 'text box'),
			),
			2 => array(
				array('name' => 'name', 'data' => 'Bob', 'type' => 'text box'),
			),
		),
		pg_order_product_form_fields($items),
		'one list per unit, the values of a field joined by commas and kept one by one'
	);
	pg_assert_same(array(), pg_order_product_form_fields(array()), 'no product form');
}

function test_order_completion_form_field_keeps_each_choice()
{
	$form = array(
		array('name' => 'diet', 'data' => 'Vegan, Nuts, sesame', 'type' => 'standard', 'values' => array('Vegan', 'Nuts, sesame')),
		array('name' => 'size', 'data' => 'M', 'type' => 'standard'),
	);
	$check_box = array('type' => 'check box', 'multiple' => '0', 'wysiwyg' => '0');

	pg_assert_same(array('Vegan', 'Nuts, sesame'), pg_order_line_fill_field_values('^^diet^^', array(), $form, $check_box), 'a check box group: a row a choice');
	pg_assert_same(array('Vegan', 'Nuts, sesame'), pg_order_line_fill_field_values(' ^^Diet^^ ', array(), $form, array('type' => 'pick list', 'multiple' => '1') + $check_box), 'a multiple pick list, the name in other capitals');
	pg_assert_same(array('Vegan, Nuts, sesame'), pg_order_line_fill_field_values('^^diet^^', array(), $form, array('type' => 'text box') + $check_box), 'a text field keeps them in one text');
	pg_assert_same(array('Vegan, Nuts, sesame'), pg_order_line_fill_field_values('^^diet^^', array(), $form, array('type' => 'pick list') + $check_box), 'a pick list of one choice');
	pg_assert_same(array('M'), pg_order_line_fill_field_values('^^size^^', array(), $form, $check_box), 'one answer');
	pg_assert_same(array('Registered'), pg_order_line_fill_field_values('Registered', array(), $form, $check_box), 'a fixed text');
	pg_assert_same(array('Registered'), pg_order_line_fill_field_values('Registered', array(), null, $check_box), 'no product form');
}

function test_order_completion_product_form_number()
{
	$forms = array(1 => array(), 2 => array());

	pg_assert_same(1, pg_order_product_form_number(1, $forms), 'the first unit');
	pg_assert_same(2, pg_order_product_form_number(2, $forms), 'a unit with its own form');
	pg_assert_same(1, pg_order_product_form_number(3, $forms), 'a unit without one uses the first');
	pg_assert_same(0, pg_order_product_form_number(1, array()), 'no product form');
	pg_assert_same(2, pg_order_product_form_number(2, array(2 => array())), 'a later unit with its own form, the first without');
	pg_assert_same(0, pg_order_product_form_number(1, array(2 => array())), 'the first unit without a form');
}

function test_order_completion_submit_order_creates_forms_through_the_function()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	foreach (array('pg_order_line_watcher', 'pg_order_complete_line_form_create', 'pg_order_complete_line_watcher') as $name) {
		order_completion_test_assert_staged($name);
	}

	pg_assert_same(0, substr_count($source, 'INSERT INTO forms'), 'no form creation of its own');
	pg_assert_same(0, substr_count($source, 'INSERT INTO watchers'), 'no watcher write of its own');
	pg_assert_same(0, substr_count($source, "'custom_form_submitted'"), 'no form campaigns of its own');
}

function test_order_completion_form_insert_query_reads_the_order_row()
{
	$query = pg_order_form_insert_query(12, '7', '31', 'ABC123', array(
		'tracking_code' => 'spring',
		'affiliate_code' => "aff'1",
		'http_referer' => 'https://example.com/a?b=1',
		'ip_address' => '3405803785',
	));

	pg_assert_same(
		"INSERT INTO forms (page_id, complete, user_id, contact_id, reference_code, tracking_code, affiliate_code, http_referer, ip_address, submitted_timestamp, last_modified_user_id, last_modified_timestamp) VALUES ('12', '1', '7', '31', 'ABC123', 'spring', 'aff\\'1', 'https://example.com/a?b=1', '3405803785', UNIX_TIMESTAMP(), '7', UNIX_TIMESTAMP())",
		str_replace('( ', '(', preg_replace('/\s+/', ' ', pg_db_bind($query['sql'], $query['params'], 'addslashes'))),
		'the origin from the order row, the IP as the number the order keeps'
	);

	$query = pg_order_form_insert_query(12, '', '31', 'ABC123', array());

	pg_assert_same(array('12', '', '31', 'ABC123', '', '', '', '0', ''), $query['params'], 'no order row: empty origin, IP 0');
}

function test_order_completion_form_submitter_addresses()
{
	pg_assert_same(array('buyer@example.com', 'watch@example.com'), pg_order_form_submitter_addresses('buyer@example.com', array('id' => '5', 'email_address' => 'watch@example.com')), 'the buyer, then the watcher');
	pg_assert_same(array('buyer@example.com'), pg_order_form_submitter_addresses('buyer@example.com', array()), 'no watcher');
	pg_assert_same(array('buyer@example.com'), pg_order_form_submitter_addresses('buyer@example.com', array('id' => '', 'email_address' => 'x@example.com')), 'a watcher not found');

	// An order may hold no billing e-mail address: nobody is written to for it.
	pg_assert_same(array(), pg_order_form_submitter_addresses('', array()), 'no address: no e-mail');
	pg_assert_same(array(), pg_order_form_submitter_addresses(' ', array()), 'a blank address: no e-mail');
	pg_assert_same(array('watch@example.com'), pg_order_form_submitter_addresses('', array('id' => '5', 'email_address' => 'watch@example.com')), 'no address: the watcher\'s copy alone');
	pg_assert_same(array('buyer@example.com'), pg_order_form_submitter_addresses('buyer@example.com', array('id' => '5', 'email_address' => '')), 'a watcher without an address');
}

// The visit keeps the place it had when the order holds none.
function test_order_completion_visit_place()
{
	$none = array('city' => '', 'state' => '', 'zip_code' => '', 'country' => '');

	pg_assert_same(array(), pg_order_visit_place($none), 'no billing address: nothing to write');
	pg_assert_same(array(), pg_order_visit_place(array('city' => ' ', 'state' => null) + $none), 'blank values are no address');
	pg_assert_same(array('city' => 'Bursa', 'state' => '16', 'zip_code' => '16010', 'country' => 'TR'), pg_order_visit_place(array('city' => 'Bursa', 'state' => '16', 'zip_code' => '16010', 'country' => 'TR')), 'the billing address');
	pg_assert_same(array('city' => 'Doha', 'state' => '', 'zip_code' => '', 'country' => 'QA'), pg_order_visit_place(array('city' => 'Doha', 'country' => 'QA') + $none), 'an address without a state and a zip code is written whole: no part of the old place stays beside it');
}

// The buyer in the log line and the notification: only what the order holds.
function test_order_completion_customer_text()
{
	pg_assert_same('Ada Byron, ada@example.com', pg_order_complete_customer_text('Ada', 'Byron', 'ada@example.com'), 'name and address');
	pg_assert_same('Byron, ada@example.com', pg_order_complete_customer_text('', 'Byron', 'ada@example.com'), 'no first name');
	pg_assert_same('Ada Byron', pg_order_complete_customer_text('Ada', 'Byron', ''), 'no address');
	pg_assert_same('ada@example.com', pg_order_complete_customer_text('', '', 'ada@example.com'), 'no name');
	pg_assert_same('', pg_order_complete_customer_text('', '', ''), 'nobody named');
}

function test_order_completion_form_admin_addresses()
{
	pg_assert_same(array('a@example.com', 'b@example.com', 'to@example.com'), pg_order_form_admin_addresses(array('a@example.com', 'b@example.com', 'a@example.com'), 'to@example.com'), 'each option address once, then the to address');
	pg_assert_same(array('to@example.com'), pg_order_form_admin_addresses(array('to@example.com'), 'to@example.com'), 'the to address once');
	pg_assert_same(array(), pg_order_form_admin_addresses(array(), ''), 'nobody');
}

function test_order_completion_submit_order_adds_comments_and_pages_through_the_functions()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	foreach (array('pg_order_complete_campaigns', 'pg_order_complete_line_comments', 'pg_order_complete_line_email_page', 'pg_order_complete_line_campaigns') as $name) {
		order_completion_test_assert_staged($name);
	}

	pg_assert_same(0, substr_count($source, 'INSERT INTO comments'), 'no comment write of its own');
	pg_assert_same(0, substr_count($source, 'send_comment_email_to_'), 'no comment e-mails of its own');
	pg_assert_same(0, substr_count($source, "'Product Information'"), 'no e-mailed page of its own');
	pg_assert_same(0, substr_count($source, "'order_completed'"), 'no order campaigns of its own');
	pg_assert_same(0, substr_count($source, "'product_ordered'"), 'no line campaigns of its own');
}

function test_order_completion_line_unit_count()
{
	pg_assert_same(3, pg_order_line_unit_count('One Form per Quantity', 3), 'one per unit');
	pg_assert_same(1, pg_order_line_unit_count('One Form per Product', 3), 'one per line');
	pg_assert_same(1, pg_order_line_unit_count('', 5), 'one per line by default');
}

function test_order_completion_line_unit_form()
{
	$forms = array(1 => array('id' => 7, 'type' => 'created'), 3 => array('id' => 9, 'type' => 'updated'));

	pg_assert_same(7, pg_order_line_unit_form(1, $forms), 'the first unit\'s own');
	pg_assert_same(7, pg_order_line_unit_form(2, $forms), 'else the first unit\'s');
	pg_assert_same(9, pg_order_line_unit_form(3, $forms), 'the unit\'s own');
	pg_assert_same(0, pg_order_line_unit_form(2, array(3 => array('id' => 9, 'type' => 'updated'))), 'none');
}

function test_order_completion_line_comment_target()
{
	pg_assert_same(
		array('item_id' => 9, 'item_type' => 'submitted_form', 'updated' => true),
		pg_order_line_comment_target('form item view', array('id' => 9, 'type' => 'updated'), true),
		'an updated form on a form item view');
	pg_assert_same(null, pg_order_line_comment_target('form item view', array('id' => 7, 'type' => 'created'), true), 'only for an update: a created form adds none');
	pg_assert_same(null, pg_order_line_comment_target('form item view', null, true), 'only for an update: no form adds none');
	pg_assert_same(
		array('item_id' => 7, 'item_type' => 'submitted_form', 'updated' => false),
		pg_order_line_comment_target('form item view', array('id' => 7, 'type' => 'created'), false),
		'a created form');
	pg_assert_same(
		array('item_id' => 0, 'item_type' => '', 'updated' => true),
		pg_order_line_comment_target('standard', array('id' => 9, 'type' => 'updated'), false),
		'another page type names no item');
	pg_assert_same(
		array('item_id' => 0, 'item_type' => '', 'updated' => false),
		pg_order_line_comment_target('form item view', null, false),
		'no form names no item');
}

function test_order_completion_email_page_bcc()
{
	pg_assert_same('a@example.com', pg_order_email_page_bcc('a@example.com', 'shop@example.com'), 'the product\'s');
	pg_assert_same('shop@example.com', pg_order_email_page_bcc('', 'shop@example.com'), 'else the store\'s');
}

function test_order_completion_submit_order_finishes_through_the_stage_functions()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	foreach (array('pg_order_line_reward_points', 'pg_order_complete_private_access', 'pg_order_complete_rewards', 'pg_order_complete_contact_groups', 'pg_order_complete_abandoned_campaigns', 'pg_order_complete_visitor', 'pg_order_complete_announce', 'pg_order_complete_key_code', 'pg_order_complete_gift_cards', 'pg_order_complete_commission') as $name) {
		order_completion_test_assert_staged($name);
	}

	pg_assert_same(0, substr_count($source, 'aclfolder'), 'no folder access write of its own');
	pg_assert_same(0, substr_count($source, 'user_reward_points'), 'no reward points of its own');
	pg_assert_same(0, substr_count($source, 'UPDATE email_campaigns'), 'no campaign cancel of its own');
	pg_assert_same(0, substr_count($source, 'UPDATE visitors'), 'no visitor write of its own');
	pg_assert_same(0, substr_count($source, "'new_order'"), 'no notification of its own');
}

function test_order_completion_reward_membership_until()
{
	pg_assert_same('0000-00-00', pg_order_reward_membership_until('2026-12-01', 0, '2026-11-10'), 'no days: lifetime');
	pg_assert_same('2026-12-31', pg_order_reward_membership_until('2026-12-01', 30, '2026-11-10', 'M100'), 'a future end moves on');
	pg_assert_same('2026-12-10', pg_order_reward_membership_until('2026-11-01', 30, '2026-11-10'), 'a past end starts from today');
	pg_assert_same('2026-12-10', pg_order_reward_membership_until('', 30, '2026-11-10'), 'no end yet starts from today');
	pg_assert_same('2026-12-10', pg_order_reward_membership_until('0000-00-00', 30, '2026-11-10'), 'a contact without a member id gets the days from today');
	pg_assert_same('0000-00-00', pg_order_reward_membership_until('0000-00-00', 30, '2026-11-10', 'M100'), 'a lifetime member stays lifetime');
	pg_assert_same('0000-00-00', pg_order_reward_membership_until('', 30, '2026-11-10', 'M100'), 'a member with no end date stays lifetime');
	pg_assert_same('2026-12-10', pg_order_reward_membership_until('2026-12-01', 30, '2026-11-10', ''), 'a future end left without a member id counts for nothing');
	pg_assert_same('2026-12-10', pg_order_reward_membership_until('2026-12-01', 30, '2026-11-10', null), 'no member id at all');
}

// A lifetime member (a member id and no end date) who buys a membership
// renewal keeps the lifetime membership; anybody else gets days x quantity.
function test_order_completion_membership_renewal_until()
{
	pg_assert_same('0000-00-00', pg_order_membership_renewal_until('M100', '0000-00-00', 30, 2, '2026-11-10'), 'a lifetime member stays lifetime');
	pg_assert_same('0000-00-00', pg_order_membership_renewal_until('M100', '', 30, 1, '2026-11-10'), 'an empty end date is lifetime');
	pg_assert_same('0000-00-00', pg_order_membership_renewal_until('M100', null, 30, 1, '2026-11-10'), 'a NULL end date is lifetime');
	pg_assert_same('2027-01-30', pg_order_membership_renewal_until('M100', '2026-12-01', 30, 2, '2026-11-10'), 'a timed member moves on by days x quantity');
	pg_assert_same('2026-11-20', pg_order_membership_renewal_until('M100', '2026-11-01', 10, 1, '2026-11-10'), 'an expired member starts from today');
	pg_assert_same('2026-12-10', pg_order_membership_renewal_until('', '0000-00-00', 30, 1, '2026-11-10'), 'a first membership starts from today');
}

// Staff clear a leaver's member id and the end date stays on the contact:
// the days left are not added to a membership bought again.
function test_order_completion_membership_renewal_after_a_cleared_member_id()
{
	foreach (array('', null, ' ') as $member_id) {
		pg_assert_same('2027-12-24', pg_order_membership_renewal_until($member_id, '2027-10-24', 365, 1, '2026-12-24'), 'ten months left: from today');
		pg_assert_same('2027-12-24', pg_order_membership_renewal_until($member_id, '2026-12-24', 365, 1, '2026-12-24'), 'an end that is today');
		pg_assert_same('2027-12-24', pg_order_membership_renewal_until($member_id, '2026-01-31', 365, 1, '2026-12-24'), 'a past end');
		pg_assert_same('2027-12-24', pg_order_membership_renewal_until($member_id, '0000-00-00', 365, 1, '2026-12-24'), 'a lifetime member whose id was cleared');
		pg_assert_same('2028-12-23', pg_order_membership_renewal_until($member_id, '2027-10-24', 365, 2, '2026-12-24'), 'two units');
	}

	pg_assert_same('2028-10-23', pg_order_membership_renewal_until('M100', '2027-10-24', 365, 1, '2026-12-24'), 'with the member id the old end counts');
}

function test_order_completion_membership_lifetime()
{
	pg_assert_true(pg_order_membership_lifetime('M100', '0000-00-00'), 'member id and no end');
	pg_assert_true(pg_order_membership_lifetime('M100', ''), 'member id and an empty end');
	pg_assert_false(pg_order_membership_lifetime('', '0000-00-00'), 'no member id is no membership');
	pg_assert_false(pg_order_membership_lifetime(null, null), 'nothing at all');
	pg_assert_false(pg_order_membership_lifetime('M100', '2026-12-01'), 'a timed membership');
}

function test_order_completion_line_reward_points()
{
	pg_assert_same(15, pg_order_line_reward_points(array('reward_points' => '5', 'quantity' => '3'), true), 'points times quantity');
	pg_assert_same(0, pg_order_line_reward_points(array('reward_points' => '5', 'quantity' => '3'), false), 'the program is off');
	pg_assert_same(0, pg_order_line_reward_points(array('reward_points' => '0', 'quantity' => '3'), true), 'a product without points');
}

function test_order_completion_writes_before_the_lock_moved_behind_it()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$lock = strpos($source, 'pg_order_complete(');

	$completion = order_completion_test_completion_text();

	foreach (array('pg_order_complete_key_code', 'pg_order_complete_gift_cards', 'pg_order_complete_commission') as $name) {
		order_completion_test_assert_staged($name);
		pg_assert_true(strpos($completion, $name . '(') > strpos($completion, 'mysqli_affected_rows('), $name . ' after the lock');
	}

	foreach (array('pg_order_key_code', 'pg_order_affiliate_rate', 'pg_order_commission') as $name) {
		pg_assert_true(strpos($source, $name . '(') < $lock, $name . ' settles a value before the lock');
	}

	pg_assert_same(0, substr_count($source, 'UPDATE key_codes'), 'no key code write of its own');
	pg_assert_same(0, substr_count($source, 'UPDATE gift_cards'), 'no redemption of its own');
	pg_assert_same(0, substr_count($source, "send_givex_request('redemption'"), 'no Givex redemption of its own');
	pg_assert_same(0, substr_count($source, "'Gift card error'"), 'no gift card error mail of its own');
	pg_assert_same(0, substr_count($source, 'INSERT INTO commissions'), 'no commission of its own');
	pg_assert_same(0, substr_count($source, 'INSERT INTO recurring_commission_profiles'), 'no recurring commission of its own');

	// Auto-registration stays with the visitor's request: it signs the
	// visitor in and its user id is a value of the completing UPDATE.
	pg_assert_true(strpos($source, 'create_member_user(') < $lock, 'auto-registration before the lock');
}

function test_order_completion_commission_rate()
{
	pg_assert_same(5, pg_order_commission_rate(array('commission_rate_limit' => 5), 10), 'a lower limit');
	pg_assert_same(10, pg_order_commission_rate(array('commission_rate_limit' => 15), 10), 'a higher limit: the affiliate\'s');
	pg_assert_same(10, pg_order_commission_rate(array('commission_rate_limit' => 0), 10), 'no limit');
}

function test_order_completion_commission()
{
	$lines = array(
		array('commissionable' => '1', 'commission_rate_limit' => '0', 'quantity' => '2', 'price' => '1000'),
		array('commissionable' => '1', 'commission_rate_limit' => '5', 'quantity' => '1', 'price' => '3000'),
		array('commissionable' => '0', 'commission_rate_limit' => '0', 'quantity' => '1', 'price' => '9999'),
	);

	// 2 x 1000 x 10% + 3000 x 5% = 200 + 150.
	pg_assert_same(350.0, pg_order_commission($lines, 10, 0, 14999, 0, 14999), 'per line rate, a line not commissionable left out');
	// A 10% order discount: 315.
	pg_assert_same(315.0, pg_order_commission($lines, 10, 1500, 15000, 0, 13500), 'less the discount\'s share');
	// A gift card paying a quarter: 350 x 0.75 = 262.5, rounded.
	pg_assert_same(263.0, pg_order_commission($lines, 10, 0, 14999, 3750, 11250), 'less the gift cards\' share, rounded');
	pg_assert_same(0.0, pg_order_commission(array(), 10, 0, 0, 0, 0), 'no lines');
	// 100.00 and a donation of 200.00, 10.00 off the first: 10% of 90.00 and of 200.00.
	$lines = array(
		array('commissionable' => '1', 'commission_rate_limit' => '0', 'quantity' => '1', 'price' => '10000'),
		array('commissionable' => '1', 'commission_rate_limit' => '0', 'quantity' => '1', 'price' => '20000', 'donation' => true),
	);
	pg_assert_same(2900.0, pg_order_commission($lines, 10, 1000, 30000, 0, 29000), 'a donation keeps its whole commission');
	pg_assert_same(1450.0, pg_order_commission($lines, 10, 1000, 30000, 14500, 14500), 'a gift card pays for a donation too');
	pg_assert_same(2000.0, pg_order_commission(array($lines[1]), 10, 0, 20000, 0, 20000), 'a donation alone');
}

function test_order_completion_recurring_commission_start()
{
	$now = mktime(10, 0, 0, 11, 10, 2026);

	pg_assert_same('2026-12-10', pg_order_recurring_commission_start('Monthly', '2026-11-10', $now), 'paid with the order: in 30 days');
	pg_assert_same('2027-11-10', pg_order_recurring_commission_start('Yearly', '2026-01-01', $now), 'paid with the order: in 365 days');
	pg_assert_same('2026-12-01', pg_order_recurring_commission_start('Monthly', '2026-12-01', $now), 'a later start: its own');
}

function test_order_completion_gift_card_error_message()
{
	$message = pg_order_gift_card_error_message('1001', 5000, 2000, array(
		array('gift_card_code' => 'ABCDEFGHIJKL', 'amount' => 3000, 'error_message' => 'Gift card was deleted or balance of card changed right when order was submitted.', 'givex' => false),
		array('gift_card_code' => '603628123456789012', 'amount' => 1000, 'curl_errno' => 7, 'curl_error' => 'refused', 'givex' => true),
		array('gift_card_code' => '603628123456789013', 'amount' => 1000, 'error_message' => 'Card expired', 'givex' => true),
	));

	pg_assert_contains('Order (1001) was accepted, but', $message, 'names the order');
	pg_assert_contains('Gift card: ' . protect_gift_card_code('ABCDEFGHIJKL') . '. Attempted redemption amount: ', $message, 'a card of the store, masked');
	pg_assert_contains(' Gift card was deleted or balance of card changed right when order was submitted.', $message, 'its error');
	pg_assert_contains('Gift card: ' . protect_givex_gift_card_code('603628123456789012') . '.', $message, 'a Givex card, masked');
	pg_assert_contains(' cURL Error Number: 7. cURL Error Message: refused.', $message, 'a connection error');
	pg_assert_contains(' Givex error: Card expired.', $message, 'a Givex error');
	pg_assert_same(false, strpos($message, 'ABCDEFGHIJKL'), 'never the whole code');
}

// An order kept in another currency: the shortfall's amounts (asked of the
// cards, redeemed, tried per card) are in the order's currency and are
// written with its symbol, never the base one.
function test_order_completion_gift_card_error_message_order_currency()
{
	$money = array('symbol' => 'EUR-SIGN ', 'suffix' => '');
	$message = pg_order_gift_card_error_message('1001', 5000, 2000, array(
		array('gift_card_code' => 'ABCDEFGHIJKL', 'amount' => 3000, 'error_message' => 'Card spent.', 'givex' => false),
	), $money);

	pg_assert_contains('Total to redeem: ' . pg_money_text(50, 'EUR-SIGN ') . '.', $message, 'asked of the cards, in the order currency');
	pg_assert_contains('Total redeemed: ' . pg_money_text(20, 'EUR-SIGN ') . '.', $message, 'redeemed, in the order currency');
	pg_assert_contains('Attempted redemption amount: ' . pg_money_text(30, 'EUR-SIGN ') . '.', $message, 'tried, in the order currency');

	$base = pg_order_gift_card_error_message('1001', 5000, 2000, array());
	pg_assert_contains('Total to redeem: ' . pg_money_text(50, BASE_CURRENCY_SYMBOL) . '.', $base, 'no money given: the base symbol');

	$source = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_gift_cards');
	pg_assert_contains('pg_order_money_symbol(', $source, 'the completion passes the order currency');
}

function test_order_completion_checkout_page_id()
{
	pg_assert_same(17, pg_order_checkout_page_id('17'), 'a page id');
	pg_assert_same(17, pg_order_checkout_page_id(17), 'an integer');
	pg_assert_same(0, pg_order_checkout_page_id(''), 'none');
	pg_assert_same(0, pg_order_checkout_page_id('0'), 'zero');
	pg_assert_same(0, pg_order_checkout_page_id('17abc'), 'not digits only');
	pg_assert_same(0, pg_order_checkout_page_id(array('17')), 'not a scalar');
	pg_assert_same(0, pg_order_checkout_page_id('4294967296'), 'above INT UNSIGNED');
}

function test_order_completion_payment_started_query()
{
	$settled = array(
		'payment_method' => 'Credit/Debit Card',
		'subtotal' => 10000, 'discount' => 500, 'tax' => 1710, 'shipping' => 990,
		'gift_card_discount' => 0, 'surcharge' => 12.6, 'checkout_page_id' => '31',
	);
	$query = pg_order_payment_started_query(42, array('transaction_id' => 'pi_3abc', 'total' => 12213), $settled, array('checkout_page_id'));

	pg_assert_same(
		"UPDATE orders SET transaction_id = ?, total = ?, payment_method = ?, subtotal = ?, discount = ?, tax = ?, shipping = ?, gift_card_discount = ?, surcharge = ?, checkout_page_id = ? WHERE id = ? AND status = 'incomplete'",
		$query['sql'], 'the payment, the figures and the page, only on an incomplete order');
	pg_assert_same(array('pi_3abc', '12213', 'Credit/Debit Card', '10000', '500', '1710', '990', '0', '13', '31', '42'), $query['params'], 'minor units rounded, never cut');

	$without = pg_order_payment_started_query(42, array('transaction_id' => 'pi_3abc', 'total' => 12213), $settled, array());
	pg_assert_false(strpos($without['sql'], 'checkout_page_id') !== false, 'no page before step 11.0.120');
	pg_assert_same(10, count($without['params']), 'one parameter fewer');

	pg_assert_same(null, pg_order_payment_started_query(0, array('transaction_id' => 'pi_3abc', 'total' => 1), $settled, array()), 'no order');
	pg_assert_same(null, pg_order_payment_started_query(42, array('transaction_id' => '', 'total' => 1), $settled, array()), 'no payment id');

	$legal = pg_order_payment_started_query(42, array('transaction_id' => 'pi_3abc', 'total' => 1), array('legal_acceptance' => '{"types":[]}') + $settled, array('checkout_page_id', 'legal_acceptance'));
	pg_assert_contains('checkout_page_id = ?, legal_acceptance = ? WHERE', $legal['sql'], 'the acceptance after the page, once step 11.0.121 has run');
	pg_assert_same('{"types":[]}', $legal['params'][10], 'as the JSON given');

	$off = pg_order_payment_started_query(42, array('transaction_id' => 'pi_3abc', 'total' => 1), array('legal_acceptance' => null) + $settled, array('legal_acceptance'));
	pg_assert_contains('legal_acceptance = NULL WHERE', $off['sql'], 'documents off: NULL, not an empty text');
	pg_assert_same(10, count($off['params']), 'no parameter for NULL');
}

function test_order_completion_checkout_page_column_guarded()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_same(1, substr_count($source, "pg_schema_has('orders', 'checkout_page_id')"), 'the completing UPDATE asks by exact name');
	pg_assert_contains("array_filter(array('checkout_page_id', 'legal_acceptance', 'payment_driver'), function (\$column) {\n                    return pg_schema_has('orders', \$column);", $source, 'the redirect asks for each column by exact name');
	pg_assert_contains("array('checkout_page_id' => pg_order_checkout_page_id(\$settings_page_id))", $source, 'the completing UPDATE writes the page');
	pg_assert_true(in_array('checkout_page_id', pg_order_complete_columns(), true), 'a column the completion may write');

	$migration = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains("upgrade_2026_11_0_order_checkout_page();    // 11.0.120", $migration, 'called in the open version, label 11.0.120');
	pg_assert_contains("install_add_column('orders', 'checkout_page_id', \"INT UNSIGNED NOT NULL DEFAULT 0\");", $migration, 'through the idempotent helper');
	pg_assert_contains("upgrade_2026_11_0_order_legal_acceptance(); // 11.0.121", $migration, 'the legal acceptance, label 11.0.121');
	pg_assert_contains("install_add_column('orders', 'legal_acceptance', \"TEXT NULL\");", $migration, 'through the idempotent helper');
	pg_assert_false(preg_match('/db\(\s*"ALTER TABLE orders/i', $migration) === 1, 'never a direct ALTER');

	$completion = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');
	pg_assert_contains("\$page_column = pg_schema_has('orders', 'checkout_page_id');", $completion, 'the completion asks for the page column by exact name');
	pg_assert_contains("\$legal_column = pg_schema_has('orders', 'legal_acceptance');", $completion, 'and for the acceptance column');
	pg_assert_contains("(\$page_column ? ', checkout_page_id' : '')", $completion, 'reads the page only when it exists');
	pg_assert_contains("(\$legal_column ? ', legal_acceptance' : '')", $completion, 'reads the acceptance only when it exists');
}

function test_order_completion_payment_page_settings_from_the_recorded_page()
{
	$row = array(
		'auto_registration' => '1',
		'order_receipt_email' => '1',
		'order_receipt_email_subject' => 'Your order #',
		'order_receipt_email_format' => 'html',
		'order_receipt_email_header' => 'Hello',
		'order_receipt_email_footer' => 'Bye',
		'order_receipt_email_page_id' => '77',
	);
	$settings = pg_order_payment_page_settings($row);

	pg_assert_same(array('email' => '1', 'subject' => 'Your order #', 'format' => 'html', 'header' => 'Hello', 'footer' => 'Bye', 'page_id' => '77'), $settings['receipt'], 'the page\'s receipt settings');
	pg_assert_true($settings['auto_registration'], 'the page\'s switch');

	$off = pg_order_payment_page_settings(array('auto_registration' => '0', 'order_receipt_email' => '0') + $row);
	pg_assert_false($off['auto_registration'], 'switch off');
	pg_assert_same('0', $off['receipt']['email'], 'a page that sends no receipt sends none');

	foreach (array('no page' => null, 'gone' => array()) as $label => $none) {
		$fallback = pg_order_payment_page_settings($none);

		pg_assert_same(1, $fallback['receipt']['email'], $label . ': always sent');
		pg_assert_same('plain_text', $fallback['receipt']['format'], $label . ': plain text');
		pg_assert_same(lang('Order Receipt #'), $fallback['receipt']['subject'], $label . ': the fixed subject the number follows');
		pg_assert_same('', $fallback['receipt']['header'] . $fallback['receipt']['footer'], $label . ': no header or footer');
		pg_assert_false($fallback['auto_registration'], $label . ': no account');
	}
}

function test_order_completion_checkout_type_value_and_page_sql()
{
	pg_assert_same('order_preview', pg_order_checkout_type_value('order preview'));
	pg_assert_same('express_order', pg_order_checkout_type_value('express order'));
	pg_assert_same('', pg_order_checkout_type_value('catalog'));
	pg_assert_same(null, pg_order_checkout_page_sql(''), 'another type: no query');
	pg_assert_contains('FROM express_order_pages', pg_order_checkout_page_sql('express_order'));
	pg_assert_contains('order_preview_pages.auto_registration,', pg_order_checkout_page_sql('order_preview'));
	pg_assert_contains('order_preview_pages.order_receipt_email_page_id,', pg_order_checkout_page_sql('order_preview'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_contains('$query = pg_order_checkout_page_sql($type_value);', $source, 'submit_order() reads its page with the same query');

	$completion = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');
	pg_assert_contains("pg_order_payment_page_settings(pg_order_checkout_page_row(\$page_column ? \$order['checkout_page_id'] : 0))", $completion, 'the receipt comes from the page the order names');
	pg_assert_contains("'receipt' => \$settings['receipt'],", $completion);
	pg_assert_contains("'new_account' => \$registration['account'],", $completion, 'the account it opened, for the receipt');
}

function test_order_completion_checkout_type_pick()
{
	$both = array('express_order', 'order_preview');

	pg_assert_same('express_order', pg_order_checkout_type_pick('express order', array('express_order'), array()), 'a classic express order page');
	pg_assert_same('order_preview', pg_order_checkout_type_pick('order preview', $both, array()), 'a classic page keeps its own table beside a row left from another type');
	pg_assert_same('express_order', pg_order_checkout_type_pick('standard', array('express_order'), array()), 'a designed page with the express order widget\'s row');
	pg_assert_same('order_preview', pg_order_checkout_type_pick('standard', array('order_preview'), array()), 'a designed page with the order preview widget\'s row');
	pg_assert_same('order_preview', pg_order_checkout_type_pick('standard', $both, array('cart', 'order_preview')), 'two rows: the widget the page carries now');
	pg_assert_same('express_order', pg_order_checkout_type_pick('standard', $both, array('express_order')), 'two rows: the express order widget');
	pg_assert_same('express_order', pg_order_checkout_type_pick('standard', $both, array()), 'two rows and no checkout widget: express order');
	pg_assert_same('', pg_order_checkout_type_pick('standard', array(), array('express_order')), 'no row: no settings');
	pg_assert_same('', pg_order_checkout_type_pick('express order', array(), array()), 'a classic page without its row');
}

function test_order_completion_checkout_page_row_asks_both_tables()
{
	$row = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_checkout_page_row');

	pg_assert_contains('LEFT JOIN express_order_pages ON express_order_pages.page_id = page.page_id', $row);
	pg_assert_contains('LEFT JOIN order_preview_pages ON order_preview_pages.page_id = page.page_id', $row);
	pg_assert_contains('pg_order_checkout_page_sql(pg_order_checkout_type_pick(', $row, 'the table is picked by the rows, not by the page type alone');
}

function test_order_completion_payment_links_or_opens_an_account()
{
	$completion = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');

	pg_assert_contains("if ((\$user_id <= 0) && pg_order_access_opens_account(\$settings['auto_registration'], \$lines)) {", $completion, 'a guest\'s order, with the page\'s switch on or a folder sold');
	pg_assert_contains("\$registration = pg_order_auto_register(\$order['billing_email_address'], (int) \$order['contact_id']);", $completion, 'the shared auto-registration');
	pg_assert_contains("'auto_registration' => \$registration['type'],", $completion, 'the address book of the account');
	pg_assert_false(strpos($completion, 'pg_session_sign_in(') !== false, 'never signs anyone in');
	pg_assert_false(strpos($completion, 'pg_login_set_device_cookie(') !== false, 'sets no device cookie');
	pg_assert_contains("pg_erp_auto_invoice(\$order_id, 'order_paid', true);", $completion, 'the paid order\'s invoice');
	pg_assert_true(strpos($completion, 'pg_erp_auto_invoice(') > strpos($completion, 'if ($order_number === null) {'), 'only after this request completed it');
}

function test_order_completion_lines_charged()
{
	$lines = array(
		array('price' => '1000', 'quantity' => '2', 'recurring' => '0', 'recurring_start_date' => ''),
		array('price' => '500', 'quantity' => '1', 'recurring' => '1', 'recurring_start_date' => '2026-11-01'),
		array('price' => '300', 'quantity' => '1', 'recurring' => '1', 'recurring_start_date' => '2026-12-01'),
	);
	$split = pg_order_lines_charged($lines, '2026-11-10', false);

	pg_assert_same(2500, $split['subtotal'], 'the lines charged today');
	pg_assert_same(2, count($split['nonrecurring']));
	pg_assert_same(2, count($split['recurring']), 'every recurring line');

	pg_assert_same(2000, pg_order_lines_charged($lines, '2026-11-10', true)['subtotal'], 'ClearCommerce charges recurring lines itself');
}

function test_order_completion_payment_completion_values()
{
	$order = array(
		'payment_method' => 'Credit/Debit Card', 'subtotal' => '10000', 'discount' => '500', 'tax' => '1710',
		'shipping' => '990', 'gift_card_discount' => '0', 'surcharge' => '13', 'total' => '12213',
		'transaction_id' => 'pi_3abc', 'affiliate_code' => 'AFF', 'checkout_page_id' => '31',
	);
	$values = pg_order_payment_completion_values($order, 'paid', 1760950000, 7, 120.0, array('report' => 'offer_code', 'offer_code' => 'SALE'), true);

	pg_assert_same(12213, $values['total'], 'the kept total');
	pg_assert_same(10000, $values['subtotal']);
	pg_assert_same('Credit/Debit Card', $values['payment_method']);
	pg_assert_same(1760950000, $values['order_date']);
	pg_assert_same(1760950000, $values['paid_at'], 'a taken payment is paid when completed');
	pg_assert_same('SALE', $values['special_offer_code'], 'the offer code a key code stands for');
	pg_assert_same(31, $values['checkout_page_id']);
	pg_assert_same(7, $values['user_id']);
	pg_assert_same(array(), array_values(array_diff(array_keys($values), pg_order_complete_columns())), 'only columns the completion may write');
	pg_assert_true(pg_order_complete_query(42, $values) !== null, 'a query it can write');

	$plain = pg_order_payment_completion_values($order, 'authorized', 1760950000, '', '', null, false);
	pg_assert_false(array_key_exists('checkout_page_id', $plain), 'no page before step 11.0.120');
	pg_assert_false(array_key_exists('special_offer_code', $plain), 'no key code');
	pg_assert_false(array_key_exists('ip_address', $plain), 'the visitor\'s address stays as the order kept it');
}

function test_order_completion_legal_acceptance()
{
	$json = pg_order_legal_acceptance_json(array('contract', 'preinfo', 'kvkk', 'other'), '2001:db8::1', 'Mozilla/5.0', 1760900000);

	pg_assert_same(
		array('types' => array('preinfo', 'contract', 'kvkk'), 'ip' => '2001:db8::1', 'user_agent' => 'Mozilla/5.0', 'at' => 1760900000, 'language' => '', 'shown' => true, 'source' => 'checkout'),
		pg_order_legal_acceptance_read($json, '10.0.0.1', 1760950000),
		'what the visitor accepted, with their address (IPv6 too), browser and time');

	pg_assert_same(
		array('types' => array('preinfo', 'contract'), 'ip' => '10.0.0.1', 'user_agent' => '', 'at' => 1760950000, 'language' => '', 'shown' => true, 'source' => 'checkout'),
		pg_order_legal_acceptance_read(null, '10.0.0.1', 1760950000),
		'NULL: the two required documents, no KVKK consent, the order\'s IPv4, no browser, now');
	pg_assert_same(array('preinfo', 'contract'), pg_order_legal_acceptance_read('not json', '', 1)['types'], 'unreadable: the same fallback');
	pg_assert_same(array(), pg_order_legal_acceptance_read('{"types":[]}', '', 1)['types'], 'an empty list stays empty');

	$completion = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');
	pg_assert_contains("\$legal['types'],", $completion, 'the accepted types are the documents passed');
	pg_assert_contains("'legal_acceptance' => array('ip' => \$legal['ip'], 'user_agent' => \$legal['user_agent'], 'at' => \$legal['at'], 'language' => \$legal['language'], 'shown' => \$legal['shown'], 'source' => \$legal['source']),", $completion);

	$complete = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete');
	pg_assert_contains("\$legal['ip'] ?? null,", $complete, 'the visitor\'s path leaves them to the store');

	$store = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
	pg_assert_contains('function pg_legal_documents_store($order_id, array $accepted_types, $ip = null, $agent = null, $at = null, $source = \'checkout\')', $store);
}

// A payment's amount against the order's total: the total itself, the total
// plus the installment difference of a payment in two or more installments,
// or not the order's payment (below the total, or above it in one payment).
function test_order_completion_paid_totals()
{
	pg_assert_same(array('total' => 12350, 'installment_charges' => 0, 'payment_installment' => 1), pg_payment_paid_totals(12350, 0, '12350'), 'the total, one payment');
	pg_assert_same(array('total' => 12350, 'installment_charges' => 0, 'payment_installment' => 6), pg_payment_paid_totals(12350, 6, '12350'), 'the store paid the difference: the count only');
	pg_assert_same(array('total' => 13105, 'installment_charges' => 755, 'payment_installment' => 6), pg_payment_paid_totals(13105, 6, '12350'), 'the customer paid the difference');

	pg_assert_same(null, pg_payment_paid_totals(12000, 6, '12350'), 'below the total');
	pg_assert_same(null, pg_payment_paid_totals(13105, 1, '12350'), 'above it in one payment');
	pg_assert_same(null, pg_payment_paid_totals(13105, 0, '12350'), 'above it, installments not known');
	pg_assert_same(null, pg_payment_paid_totals(null, 6, '12350'), 'no amount');
	pg_assert_same(null, pg_payment_paid_totals('13105', 6, '12350'), 'an amount not in integer hundredths');
}

// The completion checks the amount against the total the order holds when
// it completes it and writes the paid figures over the kept ones; the
// commission stays on the total without the difference.
function test_order_completion_payment_records_the_installment_difference()
{
	$completion = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');

	pg_assert_contains("function pg_order_complete_from_payment(\$order_id, \$status, array \$paid = array(), \$driver = null)", $completion);
	pg_assert_contains("\$paid_totals = pg_payment_paid_totals(\$paid['amount'] ?? null, \$paid['installments'] ?? 0, \$order['total']);", $completion, 'against the total read under this request');
	pg_assert_contains("'reason' => pg_log_lang(array('string' => 'the amount paid is not the order\\'s total'))", $completion);
	pg_assert_contains("array_merge(pg_order_payment_completion_values(", $completion);
	pg_assert_contains(", \$paid_totals, pg_order_payment_card_type(", $completion, 'the paid figures win over the kept ones');
	pg_assert_contains("(int) \$order['total'] - (int) \$order['surcharge']", $completion, 'the commission base is the kept total');
	pg_assert_true(strpos($completion, '$paid_totals = pg_payment_paid_totals(') < strpos($completion, 'pg_order_commission('), 'checked before anything is worked out');

	$values = array_merge(
		pg_order_payment_completion_values(array('payment_method' => 'PayTR', 'total' => '12350', 'surcharge' => '0', 'transaction_id' => 'PG42T1'), 'paid', 1761730000, '', '', null, false),
		pg_payment_paid_totals(13105, 6, '12350'));
	pg_assert_same(array(13105, 755, 6, 0), array($values['total'], $values['installment_charges'], $values['payment_installment'], $values['surcharge']), 'the written figures');

	foreach (array('total', 'installment_charges', 'payment_installment') as $column) {
		pg_assert_true(in_array($column, pg_order_complete_columns(), true), $column . ' is a completion column');
	}
}

// Two orders redeeming one gift card at the same moment both read a balance
// that covers them; the decrement itself must refuse the second one, or the
// unsigned balance stops at 0 and the card pays twice.
function test_order_completion_gift_card_redemption_guards_the_balance()
{
	$body = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_gift_cards');
	$update = substr($body, (int) strpos($body, '"UPDATE gift_cards'));
	$update = substr($update, 0, (int) strpos($update, 'output_error'));

	pg_assert_true(strpos($update, 'AND (balance = ?)') !== false, 'the decrement is written only over the balance read');
	pg_assert_true(preg_match('/UPDATE gift_cards.*?mysqli_affected_rows\(db::\$con\) === 1/s', $body) === 1, 'only a decrement that changed the row redeems');
	pg_assert_true(strpos($body, 'pg_order_gift_card_redeem_take(') !== false, 'the amount is at most what the card holds');
}

// The recipient that gives up the shipping's minor units is lowered by a
// compare-and-set read from one snapshot, so two payment callbacks of the
// same order cannot both lower it.
function test_order_completion_shipping_less_step()
{
	$rows = array(
		array('id' => '4', 'shipping_cost' => '500'),
		array('id' => '9', 'shipping_cost' => '550'),
		array('id' => '7', 'shipping_cost' => '20'),
	);

	pg_assert_same(array('id' => 9, 'from' => 550, 'to' => 500), pg_order_shipping_less_step($rows, 1020), 'the newest recipient that covers the difference');
	pg_assert_same(array('id' => 4, 'from' => 500, 'to' => 470), pg_order_shipping_less_step(array($rows[0], $rows[2]), 490), 'a recipient that cannot cover it is skipped');
	pg_assert_same(null, pg_order_shipping_less_step($rows, 1070), 'the sum is the order\'s shipping: nothing to lower');
	pg_assert_same(null, pg_order_shipping_less_step($rows, 2000), 'the order holds more: nothing to lower');
	pg_assert_same(null, pg_order_shipping_less_step(array(), 0));

	$body = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');
	pg_assert_true(strpos($body, 'shipping_cost = shipping_cost -') === false, 'no relative decrement a second callback would repeat');
	pg_assert_contains('pg_order_shipping_costs_store($order_id, $shipping_costs);', $body);

	$store = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/charges_untaxed.php', 'pg_order_shipping_costs_store');
	pg_assert_true(preg_match('/UPDATE ship_tos SET shipping_cost = \?, original_shipping_cost = \?\s+WHERE id = \? AND order_id = \? AND shipping_cost = \?\s+AND EXISTS \(.*incomplete/', $store) === 1, 'the write only lands on an open order while the row still holds the value read');
}

// The checkout's own request lowers the same recipient by a compare-and-set
// too: the visitor's return and the payment service's message can run at
// the same moment, and a relative decrement after the message's write lowered
// the recipient twice.
function test_order_completion_shipping_less_checkout()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_true(strpos($source, 'shipping_cost = shipping_cost -') === false, 'no relative decrement in the checkout');
	pg_assert_contains('pg_order_shipping_costs_store((int) ($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0), $shipping_costs);', $source, 'the checkout writes only while the row still holds the cost it read');
}

function test_order_completion_keeps_legal_documents()
{
	pg_assert_true(pg_order_complete_keeps_legal_documents(array()), 'a checkout keeps the documents');
	pg_assert_true(pg_order_complete_keeps_legal_documents(array('legal_acceptance' => array('ip' => '10.0.0.1'))), 'a payment message keeps them');
	pg_assert_true(pg_order_complete_keeps_legal_documents(array('renewal' => false)), 'not a renewal');
	pg_assert_false(pg_order_complete_keeps_legal_documents(array('renewal' => true)), 'a renewal showed no documents: none kept');

	$completion = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete');
	pg_assert_contains('if (pg_order_complete_keeps_legal_documents($context)) {', $completion, 'the store is skipped by the rule');

	$renewal = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php', 'pg_subscription_renewal_order_write');
	pg_assert_contains("'renewal'        => true,", $renewal, 'the renewal tells the completion');
}

// A card another order spent part of between the checkout and the
// redemption gives what it still holds instead of nothing.
function test_order_completion_gift_card_redeem_take()
{
	pg_assert_same(3000, pg_order_gift_card_redeem_take(3000, 5000), 'the balance covers the amount');
	pg_assert_same(3000, pg_order_gift_card_redeem_take(3000, 3000), 'exactly the balance');
	pg_assert_same(2500, pg_order_gift_card_redeem_take(3000, 2500), 'what is left of a card spent meanwhile');
	pg_assert_same(0, pg_order_gift_card_redeem_take(3000, 0), 'a spent card gives nothing');
	pg_assert_same(0, pg_order_gift_card_redeem_take(3000, -5), 'never below zero');
	pg_assert_same(0, pg_order_gift_card_redeem_take(0, 5000), 'nothing to take');
	pg_assert_same(1235, pg_order_gift_card_redeem_take('1234.6', '9000'), 'minor units rounded, never truncated');
}

// The order preview's gift card door counts only the lines charged now, as
// submit_order() does: a cart holding a gift card and a line saved for later
// took the card, which the submit then removed.
function test_order_preview_gift_card_door_skips_saved_lines()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/order_preview.php');
	$door = substr($source, strpos($source, "if (\$liveform->get_field_value('gift_card_code') != '')"), 900);

	pg_assert_contains('pg_order_item_active_sql()', $door, 'the saved-for-later lines are left out');
}

function test_order_completion_card_type_from_payment()
{
	pg_assert_same(array('card_type' => 'BLIK'), pg_order_payment_card_type('Credit/Debit Card', '', 'BLIK'), 'an empty card order gets the method');
	pg_assert_same(array(), pg_order_payment_card_type('Credit/Debit Card', 'Visa', 'BLIK'), 'a kept brand stays');
	pg_assert_same(array(), pg_order_payment_card_type('Credit/Debit Card', '', ''), 'nothing named: nothing written');
	pg_assert_same(array(), pg_order_payment_card_type('Offline Payment', '', 'BLIK'), 'not a card order');
	pg_assert_same(array('card_type' => str_repeat('x', 50)), pg_order_payment_card_type('Credit/Debit Card', null, str_repeat('x', 60)), 'kept to the column');
}

// The digits and the expiry a payment service's message names, as the
// visitor's return keeps them.
function test_order_completion_card_digits_from_payment()
{
	$paid = array('card_last4' => '4242', 'card_exp_month' => '12', 'card_exp_year' => '2030');

	pg_assert_same(array('card_number' => '************4242', 'expiration_month' => '12', 'expiration_year' => '2030'), pg_order_payment_card_digits('Credit/Debit Card', '', $paid));
	pg_assert_same(array(), pg_order_payment_card_digits('Credit/Debit Card', '************1111', $paid), 'a card the order keeps stays');
	pg_assert_same(array(), pg_order_payment_card_digits('Offline Payment', '', $paid), 'not a card order');

	foreach (array('', '42', '4242424242424242') as $last4) {
		pg_assert_same(array(), pg_order_payment_card_digits('Credit/Debit Card', null, array('card_last4' => $last4) + $paid), 'not four digits: ' . $last4);
	}

	pg_assert_same(array(), pg_order_payment_card_digits('Credit/Debit Card', '', array()), 'a message without a card');

	foreach (array('card_number', 'expiration_month', 'expiration_year') as $column) {
		pg_assert_true(in_array($column, pg_order_complete_columns(), true), $column . ' is a completion column');
	}

	$text = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');
	pg_assert_contains("pg_order_payment_card_digits(\$order['payment_method'], \$order['card_number'], \$paid)", $text);
	pg_assert_contains("'card_last4' => (string) (\$paid['card_last4'] ?? ''),", $text, 'the receipt names the digits');
}

function test_order_completion_from_payment_writes_the_card_type()
{
	$text = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_from_payment');

	pg_assert_contains('payment_method, card_type,', $text, 'reads the kept card type');
	pg_assert_contains("pg_order_payment_card_type(\$order['payment_method'], \$order['card_type'], \$paid['card_brand'] ?? '')", $text);
}

// A reservation that takes more places than are left (the date sold out
// while the order waited for its payment) stops the count at 0: the column
// is unsigned, and "number_of_remaining_spots - 3" on a row holding 1 is
// MySQL error 1690, which ended the completion with "Query failed.".
function test_order_completion_reservation_spots_never_below_zero()
{
	$text = order_completion_test_function_text(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php', 'pg_order_complete_line_reservation');

	pg_assert_true($text !== '', 'the reservation stage is there');
	pg_assert_same(0, substr_count($text, 'remaining_reservation_spots'), 'no write of its own');
	pg_assert_contains('pg_reservation_spots_write($calendar_event_id, $recurrence_number, \'take\'', $text, 'the places are taken through the locked write');
	pg_assert_contains('IF(number_of_remaining_spots > 3, number_of_remaining_spots - 3, 0)', pg_reservation_spots_plan(7, 0, array(1), 'take', 3, 10, null)['sql'][0], 'the take stops at 0');
	pg_assert_contains("VALUES ('7', '0', '0')", pg_reservation_spots_plan(7, 0, array(), 'take', 3, 1, null)['sql'][0], 'a first reservation never stores below 0');
}

function test_order_completion_unanswered_product_questions_are_empty()
{
	$names = array('first_name', 'size');
	$blank = pg_order_product_forms_unanswered(array(), $names);

	pg_assert_same('', pg_order_line_fill('^^first_name^^', array(), $blank[pg_order_product_form_number(1, $blank)]), 'a counter sale asks no product form: empty, never the token');
	pg_assert_same('', pg_order_line_fill('^^size^^', array(), $blank[pg_order_product_form_number(3, $blank)]), 'each unit of the line');
	pg_assert_same(array(''), pg_order_line_fill_field_values('^^size^^', array(), $blank[1], array('type' => 'check box', 'multiple' => '0')), 'a choice field');

	$answered = array(1 => array(array('name' => 'first_name', 'data' => 'Ada', 'type' => 'text box')));
	$forms = pg_order_product_forms_unanswered($answered, $names);

	pg_assert_same('Ada, ', pg_order_line_fill('^^first_name^^, ^^size^^', array(), $forms[1]), 'an answer stays, a question without one is empty');
	pg_assert_same($answered, pg_order_product_forms_unanswered($answered, array()), 'a product without a form');
	pg_assert_same('^^other^^', pg_order_line_fill('^^other^^', array(), $forms[1]), 'a name no field has is left to be seen');
}
