<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for until when a customer may cancel their own order
 * (includes/fn/customer_order_cancel.php): while nothing of it has been
 * handed over, used or begun, the words of each refusal, and that the
 * cancellation itself refuses what the order page does not offer.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');

// The answer for lines, each an array of what pg_customer_order_cancel_facts() gives.
function _coc_answer(array $lines, array $order = array())
{
	foreach ($lines as &$line) {
		$line += array('name' => 'Shirt', 'used' => false, 'begins' => null, 'given_when_paid' => false, 'shipped' => false, 'handed_over' => false, 'unread' => false);
	}
	unset($line);

	return pg_customer_order_cancel_decide($order + array('booking' => null, 'form_fee' => false, 'unread' => false, 'paid' => true, 'parcel' => false, 'goods_close' => true, 'lines' => $lines), 1000);
}

function _coc_reason(array $lines, array $order = array())
{
	$answer = _coc_answer($lines, $order);
	pg_assert_same($answer['can'], $answer['reason'] === '', 'a refusal always has a reason, a yes never');

	return $answer['reason'];
}

function test_customer_order_cancel_open_while_nothing_was_given()
{
	pg_assert_same('', _coc_reason(array(array())), 'paid goods still in the shop');
	pg_assert_same('', _coc_reason(array(array()), array('paid' => false)), 'unpaid goods');
	pg_assert_same('', _coc_reason(array(array('begins' => 1001))), 'an event still to come');
	pg_assert_same('', _coc_reason(array(array('given_when_paid' => true)), array('paid' => false)), 'a file or a gift card not paid for');
}

function test_customer_order_cancel_booking_deposit_never()
{
	foreach (array(true, false) as $paid) {
		$answer = _coc_answer(array(array()), array('paid' => $paid, 'booking' => 'https://shop.example/b'));
		pg_assert_same('booking', $answer['reason'], 'paid or not');
		pg_assert_same('https://shop.example/b', $answer['url'], 'the booking\'s own page');
	}
	pg_assert_same('booking', _coc_reason(array(array()), array('booking' => '')), 'a booking without a link is a booking still');
}

function test_customer_order_cancel_form_fee_never()
{
	pg_assert_same('form_fee', _coc_reason(array(array()), array('form_fee' => true)), 'paid');
	pg_assert_same('form_fee', _coc_reason(array(array()), array('form_fee' => true, 'paid' => false)), 'unpaid');
}

function test_customer_order_cancel_closes_at_the_first_beginning_or_use()
{
	pg_assert_same('begun', _coc_reason(array(array('begins' => 1000))), 'at its first second');
	pg_assert_same('begun', _coc_reason(array(array('begins' => 500)), array('paid' => false)), 'unpaid too');
	pg_assert_same('begun', _coc_reason(array(array('begins' => 9000), array('begins' => 999))), 'the first of two');
	pg_assert_same('used', _coc_reason(array(array('begins' => 9000, 'used' => true))), 'used before it began');
}

function test_customer_order_cancel_goods()
{
	pg_assert_same('delivered', _coc_reason(array(array('given_when_paid' => true))), 'delivered at the payment');
	pg_assert_same('shipped', _coc_reason(array(array('shipped' => true)), array('parcel' => true)), 'a tracking number');
	pg_assert_same('shipped', _coc_reason(array(array()), array('parcel' => true)), 'a parcel no line names');
	pg_assert_same('handed_over', _coc_reason(array(array('handed_over' => true))), 'left without a parcel');

	$lifted = array('goods_close' => false, 'parcel' => true);
	pg_assert_same('', _coc_reason(array(array('shipped' => true, 'handed_over' => true)), $lifted), 'the site lets shipped goods be cancelled');
	pg_assert_same('begun', _coc_reason(array(array('shipped' => true, 'begins' => 1)), $lifted), 'but nothing else');
	pg_assert_same('delivered', _coc_reason(array(array('given_when_paid' => true)), $lifted), 'nor what was delivered');
}

// The strictest line decides, and the words name it.
function test_customer_order_cancel_mixed_order()
{
	$answer = _coc_answer(array(
		array('name' => 'Shirt', 'shipped' => true),
		array('name' => 'Gift card', 'given_when_paid' => true),
		array('name' => 'Summer course', 'begins' => 5000),
		array('name' => 'Spring course', 'begins' => 10),
	), array('parcel' => true));
	pg_assert_same('begun', $answer['reason']);
	pg_assert_same('Spring course', $answer['line']);
	pg_assert_contains('Spring course', pg_customer_order_cancel_text($answer));

	$answer = _coc_answer(array(array('name' => 'Shirt'), array('name' => 'Gift card', 'given_when_paid' => true)));
	pg_assert_same('Gift card', $answer['line'], 'one line closes the whole order');

	$answer = _coc_answer(array(array('name' => 'Shirt', 'shipped' => true), array('name' => 'Mug')), array('parcel' => true));
	pg_assert_same('Shirt', $answer['line'], 'the address that was sent');
	$answer = _coc_answer(array(array('name' => 'Shirt', 'shipped' => true)), array('parcel' => true));
	pg_assert_same('', $answer['line'], 'an order of one line is named by itself');
}

// The day and hour an event line begins: its own date, on the event's clock.
function test_customer_order_cancel_event_begins()
{
	$event = array('start_time' => '2026-05-04 18:30:00', 'all_day' => 0, 'recurrence' => 0, 'recurrence_type' => '', 'recurrence_number' => 0, 'separate_reservations' => 0, 'recurrence_month_type' => '');
	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$event['recurrence_day_' . $day] = 1;
	}
	$begins = function ($number, array $change = array(), array $removed = array()) use ($event) {
		$at = pg_customer_order_cancel_event_begins($change + $event, $number, $removed);

		return ($at === null) ? null : date('Y-m-d H:i', $at);
	};
	pg_assert_same('2026-05-04 18:30', $begins(0));
	pg_assert_same('2026-05-04 00:00', $begins(0, array('all_day' => 1)), 'an all-day event: its day\'s start');

	$repeats = array('recurrence' => 1, 'recurrence_type' => 'week', 'recurrence_number' => 5);
	pg_assert_same('2026-05-18 18:30', $begins(2, $repeats + array('separate_reservations' => 1)), 'a date of its own');
	pg_assert_same('2026-05-04 18:30', $begins(0, $repeats), 'a course begins with its first date');
	pg_assert_same('2026-05-11 18:30', $begins(0, $repeats, array(0)), 'which is the first one not removed');
	pg_assert_same('2026-05-04 18:30', $begins(0, $repeats + array('separate_reservations' => 1), array(0)), 'the hour a removed date sold alone had');
	pg_assert_same(null, $begins(0, array('start_time' => '0000-00-00 00:00:00')), 'no day, no beginning');
	pg_assert_same(null, pg_customer_order_cancel_event_begins(array(), 0, array()), 'an event that is gone');
}

// A date removed from the calendar: by when it was removed.
function test_customer_order_cancel_date_removed()
{
	$answer = function ($begins, $removed_at, array $change = array()) {
		$line = pg_customer_order_cancel_event_removed($begins, $removed_at, 1000) + $change + array('product_name' => 'TRIP', 'short_description' => 'Morning trip',
			'product_row' => 5, 'grant_private_access' => 0, 'private_folder' => 0, 'send_to_page' => 0, 'calendar_event_id' => 4, 'event_name' => 'Morning trip');
		$facts = pg_customer_order_cancel_facts(array('type' => 'online', 'paid' => 1), array($line), array(), true);
		$answer = pg_customer_order_cancel_decide($facts + array('booking' => null, 'form_fee' => false, 'unread' => false), 1000);

		return array($answer['reason'], $answer['unread']);
	};

	pg_assert_same(array('', false), $answer(900, 899), 'removed before its hour, which has passed: cancelled and refunded as any other');
	pg_assert_same(array('', false), $answer(5000, 900), 'its hour still to come');
	pg_assert_same(array('begun', false), $answer(900, 900), 'removed at its hour: it took place');
	pg_assert_same(array('begun', false), $answer(900, 950), 'removed afterwards');
	pg_assert_same(array('', true), $answer(900, null), 'nobody kept when: the refund is the staff\'s');
	pg_assert_same(array('', false), $answer(5000, null), 'but a removal before now is before an hour to come');
	pg_assert_same(array('', true), $answer(null, 900), 'a date without a readable day');
	pg_assert_same(array('used', false), $answer(900, 899, array('used' => true)), 'a used ticket closes it');
}

// The hour of a removal comes from the row that keeps who held the date.
function test_customer_order_cancel_date_removed_time_kept()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');
	pg_assert_same(900, pg_calendar_event_back_parse_time('{"at":900,"lines":[7]}'));

	foreach (array('', 'x', '7', '{"lines":[7]}', '{"at":0,"lines":[7]}', '{"at":[1],"lines":[7]}') as $text) {
		pg_assert_same(null, pg_calendar_event_back_parse_time($text), $text);
	}
}

function test_customer_order_cancel_facts()
{
	$line = array('id' => 7, 'product_name' => 'SHIRT-1', 'short_description' => 'Linen shirt', 'gift_card' => 0, 'membership_renewal' => 0,
		'grant_private_access' => 0, 'private_folder' => 0, 'send_to_page' => 0, 'email_page' => 0, 'product_row' => 5, 'ship_to_id' => 3, 'shipped_quantity' => 0, 'preorder_waits' => 0,
		'used' => 0, 'calendar_event_id' => 0, 'event_name' => '', 'begins' => null);
	$read = function (array $change, array $order = array()) use ($line) {
		$facts = pg_customer_order_cancel_facts($order + array('type' => 'online', 'paid' => 1), array($change + $line), array(), true);

		return $facts['lines'][0];
	};

	pg_assert_same('Linen shirt', $read(array())['name'], 'the name the customer reads');
	pg_assert_same('Spring course', $read(array('calendar_event_id' => 4, 'event_name' => 'Spring course'))['name'], 'an event by its own name');
	pg_assert_same(false, $read(array())['given_when_paid']);
	pg_assert_same(true, $read(array('gift_card' => 1))['given_when_paid'], 'a gift card');
	pg_assert_same(true, $read(array('membership_renewal' => 365))['given_when_paid'], 'a membership');
	$file = array('grant_private_access' => 1, 'private_folder' => 9);
	pg_assert_same(true, $read($file)['given_when_paid'], 'a file');
	pg_assert_same(false, $read(array('preorder_waits' => 1) + $file)['given_when_paid'], 'a file whose pre-order day has not come');
	pg_assert_same(true, $read(array('preorder_waits' => 1, 'membership_renewal' => 30) + $file)['given_when_paid'], 'membership days do not wait for it');
	pg_assert_same(true, $read(array('email_page' => 12))['given_when_paid'], 'a page mailed when the order completed');
	pg_assert_same(true, $read(array('preorder_waits' => 1, 'email_page' => 12))['given_when_paid'], 'it is mailed without waiting for the pre-order day');
	pg_assert_same(true, $read(array('email_page' => 12), array('type' => 'local'))['handed_over'], 'goods sold at the counter are handed over with or without a page');
	pg_assert_same(true, $read(array('shipped_quantity' => 1))['handed_over'], 'marked as shipped without a parcel');
	pg_assert_same(true, $read(array(), array('type' => 'local'))['handed_over'], 'a counter sale');
	pg_assert_same(false, $read(array('calendar_event_id' => 4), array('type' => 'local'))['handed_over'], 'an event sold at the counter is still to come');
	pg_assert_same(false, $read(array('gift_card' => 1), array('type' => 'local'))['handed_over'], 'a card waits for its payment there too');

	$facts = pg_customer_order_cancel_facts(array('type' => 'online', 'paid' => 1), array($line, array('id' => 8, 'ship_to_id' => 4) + $line), array(4), true);
	pg_assert_same(array(false, true), array_column($facts['lines'], 'shipped'), 'the address with a parcel');
	pg_assert_same(true, $facts['parcel']);
	$facts = pg_customer_order_cancel_facts(array('type' => 'online', 'paid' => 1), array($line), array(0), true);
	pg_assert_same(true, $facts['lines'][0]['shipped'], 'a parcel of the whole order');
}

// An Email Page is the delivery of a paid order alone.
function test_customer_order_cancel_email_page_paid_and_unpaid()
{
	$reason = function ($paid) {
		$facts = pg_customer_order_cancel_facts(array('type' => 'online', 'paid' => $paid), array(array('product_name' => 'GUIDE', 'short_description' => 'City guide', 'email_page' => 12, 'product_row' => 5,
			'grant_private_access' => 0, 'private_folder' => 0, 'send_to_page' => 0, 'calendar_event_id' => 0, 'event_name' => '', 'begins' => null)), array(), true);

		return pg_customer_order_cancel_decide($facts + array('booking' => null, 'form_fee' => false, 'unread' => false), 1000);
	};
	pg_assert_same('delivered', $reason(1)['reason'], 'paid');
	pg_assert_same('City guide', $reason(1)['line']);
	pg_assert_same(true, $reason(0)['can'], 'unpaid');
	pg_assert_same(false, $reason(0)['unread']);
}

// What is gone is told beside a yes, and never opens what another line closes.
function test_customer_order_cancel_unread()
{
	$line = array('product_name' => 'COURSE', 'short_description' => 'Course', 'email_page' => 0, 'product_row' => 5,
		'grant_private_access' => 0, 'private_folder' => 0, 'send_to_page' => 0, 'calendar_event_id' => 4, 'event_name' => '', 'begins' => null);
	$answer = function (array $change, $paid = 1, array $more = array()) use ($line) {
		$facts = pg_customer_order_cancel_facts(array('type' => 'online', 'paid' => $paid), array($change + $line), array(), true);

		return pg_customer_order_cancel_decide($more + $facts + array('booking' => null, 'form_fee' => false, 'unread' => false), 1000);
	};

	foreach (array(1, 0) as $paid) {
		pg_assert_same(true, $answer(array(), $paid)['can'], 'a deleted event does not close the order');
		pg_assert_same(true, $answer(array(), $paid)['unread'], 'but nobody can say whether it began');
	}
	pg_assert_same(false, $answer(array('begins' => 5000))['unread'], 'an event still to come was read');
	pg_assert_same('used', $answer(array('used' => true))['reason'], 'a used ticket closes it, event or no event');
	pg_assert_same('used', $answer(array('used' => true), 0)['reason'], 'unpaid too');

	$plain = array('calendar_event_id' => 0);
	pg_assert_same(false, $answer($plain)['unread'], 'an ordinary product');
	pg_assert_same(true, $answer(array('product_row' => null) + $plain)['unread'], 'a deleted product: it may have given a file');
	pg_assert_same(true, $answer(array('product_row' => null) + $plain)['can']);
	pg_assert_same(false, $answer(array('product_row' => null) + $plain, 0)['unread'], 'which gives nothing before the payment');
	pg_assert_same(true, $answer($plain, 1, array('unread' => true))['unread'], 'the order as a whole');
	pg_assert_same(false, $answer(array('used' => true))['unread'], 'a refusal rests on what was read');

	$facts = pg_customer_order_cancel_facts(array('type' => 'online', 'paid' => 1), array(), array(), true);
	pg_assert_same(true, pg_customer_order_cancel_decide($facts + array('booking' => null, 'form_fee' => false), 1000)['unread'], 'an order without lines');
}

// A label bought for a parcel still in the shop: closed, and not as shipped.
function test_customer_order_cancel_bought_label()
{
	$label = array('label' => true);

	pg_assert_same('label_ready', _coc_reason(array(array(), array()), $label));
	pg_assert_same('', _coc_answer(array(array(), array()), $label)['line'], 'the label is the order\'s: no line is named');
	pg_assert_same('label_ready', _coc_reason(array(), $label), 'an order without lines');
	pg_assert_same('delivered', _coc_reason(array(array('given_when_paid' => true)), $label), 'behind what was given with the payment');
	pg_assert_same('label_ready', _coc_reason(array(array('shipped' => true)), $label + array('parcel' => true)), 'before another parcel that left');
	pg_assert_same('', _coc_reason(array(array()), $label + array('goods_close' => false)), 'lifted with shipped');
	pg_assert_same('The shipping label of this order is ready, so it can no longer be cancelled here. Please contact the shop.',
		pg_customer_order_cancel_text(array('can' => false, 'reason' => 'label_ready', 'line' => '', 'url' => '')));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');
	pg_assert_contains('pg_order_parcels_left($order_id)', $source, 'the one rule is asked');
	pg_assert_false(strpos($source, 'FROM shipping_tracking_numbers') !== false, 'and no second one');
}

// A parcel closed for the buyer to fetch closes the order as a bought label does.
function test_customer_order_cancel_parcel_closed_for_pickup()
{
	$closed = array('pickup_closed' => true);

	pg_assert_same('parcel_ready', _coc_reason(array(array(), array()), $closed));
	pg_assert_same('', _coc_answer(array(array(), array()), $closed)['line'], 'no line is named');
	pg_assert_same('parcel_ready', _coc_reason(array(array()), $closed + array('paid' => false)), 'paid or not');
	pg_assert_same('handed_over', _coc_reason(array(array('handed_over' => true), array()), $closed), 'behind what is told as fetched');
	pg_assert_same('label_ready', _coc_reason(array(array()), $closed + array('label' => true)), 'and behind a label');
	pg_assert_same('parcel_ready', _coc_reason(array(array()), $closed + array('approved' => 'Cup')), 'before a proof');
	pg_assert_same('', _coc_reason(array(array()), $closed + array('goods_close' => false)), 'lifted with shipped');
	pg_assert_same('', _coc_reason(array(array()), array('pickup_closed' => false)));
	pg_assert_contains('$goods_close && pg_pack_order_pickup_closed($order_id)', pg_test_function_source('pg_customer_order_cancel_answer'));
}

// Every reason has its own words, said alike wherever they stand.
function test_customer_order_cancel_words()
{
	$seen = array();
	foreach (array('booking', 'form_fee', 'used', 'begun', 'delivered', 'label_ready', 'handed_over', 'parcel_ready', 'shipped', 'proof_approved') as $reason) {
		$text = pg_customer_order_cancel_text(array('can' => false, 'reason' => $reason, 'line' => 'A <b> & C', 'url' => ''));
		pg_assert_true($text !== '' && !isset($seen[$text]), $reason . ' has its own sentence');
		$seen[$text] = true;
		$html = pg_customer_order_cancel_html(array('can' => false, 'reason' => $reason, 'line' => 'A <b> & C', 'url' => ''));
		pg_assert_true(strpos($html, '<b>') === false, $reason . ': the name is escaped');
		pg_assert_same($text, html_entity_decode($html, ENT_QUOTES, 'UTF-8'), $reason . ': the same words on the page');
	}
	pg_assert_same('', pg_customer_order_cancel_text(array('can' => true, 'reason' => '', 'line' => '', 'url' => '')), 'nothing is said of an order that may be cancelled');
	pg_assert_same('This order can no longer be cancelled — it has already shipped.', pg_customer_order_cancel_text(array('can' => false, 'reason' => 'shipped', 'line' => '', 'url' => '')));

	$html = pg_customer_order_cancel_html(array('can' => false, 'reason' => 'booking', 'line' => '', 'url' => 'https://shop.example/b?b=1&t=2'));
	pg_assert_contains('href="https://shop.example/b?b=1&amp;t=2"', $html, 'the deposit leads to its booking');
}

// The status block: the standing reason, in place of a notice that repeats it.
function test_customer_order_cancel_status_block()
{
	$closed = '<div class="alert">why</div>';
	foreach (array('', 'shipped', 'closed', 'err') as $flag) {
		pg_assert_same($closed, _eo_render_cancel_status_alert($flag, $closed), 'the reason alone after "' . $flag . '"');
	}
	pg_assert_contains('could not be cancelled', _eo_render_cancel_status_alert('closed'), 'a refusal is never silent');
	pg_assert_contains('has been cancelled', _eo_render_cancel_status_alert('1', $closed));
}

// A layout that places the form with no condition around it offers none either.
function test_customer_order_cancel_form_is_taken_out()
{
	$tree = array('type' => 'root', 'children' => array(array('type' => 'semantic', 'children' => array_merge(pg_sw_part_order_cancel_form(), array(array('type' => 'text'))))));
	pg_sw_order_cancel_drop($tree);
	pg_assert_same(array(array('type' => 'text')), $tree['children'][0]['children']);
	pg_assert_contains('if (!$_ov_can_cancel) pg_sw_order_cancel_drop($tree_decoded);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'));
}

/**
 * Runs the cancellation of a placed order with every function after the
 * customer's question left undefined: what goes past it stops with an Error.
 *
 * @return array what the refusal returned, or 'went on'
 */
function _coc_run($is_admin, $ask, $reason)
{
	$dir = sys_get_temp_dir() . '/pgcoc' . getmypid();
	@mkdir($dir . '/includes/fn', 0777, true);
	// The module itself is stood in for below.
	file_put_contents($dir . '/includes/fn/customer_order_cancel.php', '');
	file_put_contents($dir . '/includes/fn/refund_money_elsewhere.php', '');
	$code = "define('PG_FUNCTIONS_DIR', " . var_export($dir, true) . ");\n"
		. "function lang(\$t) { return is_array(\$t) ? \$t['string'] : \$t; }\nfunction e(\$t) { return \$t; }\nfunction pg_staff_lang(\$f) { return \$f(); }\n"
		. "function pg_order_cancel_reason_text(\$r) { return \$r; }\nfunction pg_schema_has() { return true; }\nfunction pg_order_cancel_received() { return null; }\nfunction pg_payment_provider_select() { return ''; }\n"
		. "function pg_order_status_move() { return 'move'; }\nfunction db_item() { return array('id' => 5, 'status' => 'complete', 'total' => 100, 'paid_at' => 0, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'T'); }\n"
		. "function pg_customer_order_cancel_answer() { return array('can' => " . (($reason === '') ? 'true' : 'false') . ", 'reason' => " . var_export($reason, true) . ", 'line' => 'X', 'url' => '', 'unread' => false); }\n"
		. "function pg_customer_order_cancel_text(\$a) { return 'why ' . \$a['reason']; }\n"
		. pg_test_function_source('pg_order_cancel_row') . "\n"
		. pg_test_function_source('process_order_cancellation_locked')
		. "\ntry { \$r = process_order_cancellation_locked(5, '', " . var_export($is_admin, true) . ", 1, true, null, null, null, null, " . var_export($ask, true) . "); }\n"
		. "catch (\\Error \$x) { \$r = array('status' => 'went on', 'at' => \$x->getMessage()); }\necho json_encode(\$r);";
	$file = tempnam(sys_get_temp_dir(), 'pgcoc');
	file_put_contents($file, "<?php\n" . $code);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	unlink($dir . '/includes/fn/customer_order_cancel.php');
	unlink($dir . '/includes/fn/refund_money_elsewhere.php');
	rmdir($dir . '/includes/fn');
	rmdir($dir . '/includes');
	rmdir($dir);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the run answered: ' . implode("\n", $out));

	return $result;
}

// A post for an order the page offers no cancel for gets the same answer,
// before the order is written or the payment service is asked.
function test_customer_order_cancel_refused_before_anything_is_done()
{
	if (!function_exists('exec')) {
		return;
	}

	foreach (array('booking', 'form_fee', 'used', 'begun', 'delivered', 'label_ready', 'handed_over', 'parcel_ready', 'shipped') as $reason) {
		$result = _coc_run(false, null, $reason);
		pg_assert_same(($reason === 'shipped') ? 'shipped' : 'closed', $result['status'], $reason);
		pg_assert_same('why ' . $reason, $result['message'], $reason . ': said in the page\'s words');
		pg_assert_same('', $result['refund_status'], $reason . ': no refund');
	}

	pg_assert_same('went on', _coc_run(false, null, '')['status'], 'an open order goes on');
	pg_assert_same('went on', _coc_run(true, null, 'begun')['status'], 'staff are not asked');
	pg_assert_same('went on', _coc_run(false, array('unpaid_only' => true, 'fee_record_deleted' => true), 'form_fee')['status'], 'an unpaid fee ends with its form record');
	pg_assert_same('closed', _coc_run(false, array('fee_record_deleted' => true), 'form_fee')['status'], 'and never a paid one');
	pg_assert_same('closed', _coc_run(false, array('unpaid_only' => true), 'form_fee')['status'], 'nor for another caller');
}

/**
 * Who gives the money back, asked twice in one run: by the cancellation
 * (pg_order_cancel_settle()) and by the order page
 * (pg_order_cancel_leaves_refund()), of the same orders row.
 *
 * @return array action (void: the payment service is asked; manual: staff),
 *               asked (whether the money's other invoices were looked at),
 *               told (the reason staff read), asks (somebody may confirm),
 *               page (whether the page speaks of a refund by hand); with
 *               $sent, what a till paid back already, also left and back
 */
function _coc_refund($switch, $unread, $attempt = null, array $order = array(), $elsewhere = 0, $driver = 'stripe', $confirmed = null, $sent = 0)
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php';
	$dir = sys_get_temp_dir() . '/pgcocr' . getmypid();
	@mkdir($dir . '/includes/fn', 0777, true);
	file_put_contents($dir . '/includes/fn/refund_money_elsewhere.php', '');
	// An order that no return paid and no exchange took from.
	file_put_contents($dir . '/includes/fn/order_return_paid.php', '<?php function pg_order_exchanged_away() { return 0; } function pg_order_money_asked($o) { return (int) $o["total"]; } function pg_order_cancel_plan_kept($plan) { return $plan; }');
	file_put_contents($dir . '/includes/fn/order_refund_attempts.php', '<?php function pg_refund_attempt_open() { return null; }');
	copy(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php', $dir . '/includes/fn/order_cancel_paid_back.php');
	$order += array('id' => 5, 'total' => 5000, 'refunded_amount' => 0, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'T', 'paid_at' => 900, 'uncharged' => false);
	$file = $dir . '/run.php';
	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export($dir, true) . ");\ndefine('ECOMMERCE_ORDER_CANCEL_AUTO_REFUND', " . var_export($switch, true) . ");\n"
		. "\$asked = false;\n\$order = " . var_export($order, true) . ";\n"
		. "function pg_payment_cancel_driver() { return " . var_export($driver, true) . "; }\nfunction pg_order_card_uncharged(\$o) { return \$o['uncharged']; }\n"
		. "function pg_order_payment_may_pend(\$m) { return \$m === 'PayPal Checkout'; }\nfunction pg_refund_elsewhere() { global \$asked; \$asked = true; return array('amount' => " . (int) $elsewhere . "); }\n"
		. "function pg_schema_has() { return true; }\nfunction pg_order_cancel_received() { return null; }\nfunction pg_payment_provider_select() { return ''; }\nfunction db_item() { global \$order; return \$order; }\n"
		. "function pg_credit_refund_cancel_owed(\$o, \$owed) { \$sent = min(" . (int) $sent . ", \$owed['payment']); return array('payment' => \$owed['payment'] - \$sent, 'gift_card' => 0, 'total' => \$owed['total'] - \$sent, 'sent' => \$sent); }\n"
		. pg_test_function_source('pg_refund_elsewhere_asks')
		. "\n" . pg_test_function_source('pg_order_cancel_payment_plan')
		. "\n" . pg_test_function_source('pg_order_cancel_row')
		. "\n" . pg_test_function_source('pg_order_cancel_settle')
		. "\n" . pg_test_function_source('pg_order_cancel_leaves_refund')
		. "\n\$plan = pg_order_cancel_settle(\$order, " . var_export($unread, true) . ", " . var_export($attempt, true) . ", " . var_export($confirmed, true) . ");\n"
		. "\$looked = \$asked;\necho json_encode(array('action' => \$plan['action'], 'asked' => \$looked, 'told' => \$plan['unread'], 'asks' => \$plan['asks'], 'page' => pg_order_cancel_leaves_refund(5, " . var_export($unread, true) . "))" . (($sent > 0) ? " + array('left' => \$plan['remaining'], 'back' => \$plan['refunded'])" : '') . ");");
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	unlink($dir . '/includes/fn/refund_money_elsewhere.php');
	unlink($dir . '/includes/fn/order_return_paid.php');
	unlink($dir . '/includes/fn/order_refund_attempts.php');
	unlink($dir . '/includes/fn/order_cancel_paid_back.php');
	rmdir($dir . '/includes/fn');
	rmdir($dir . '/includes');
	rmdir($dir);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the run answered: ' . implode("\n", $out));

	return $result;
}

// The switch gives back only what could be read; the rest is staff's.
function test_customer_order_cancel_unread_never_refunds_by_itself()
{
	if (!function_exists('exec')) {
		return;
	}

	pg_assert_same(array('action' => 'void', 'asked' => true, 'told' => false, 'asks' => false, 'page' => false), _coc_refund(true, false), 'an ordinary order, the switch on: refunded by itself');
	pg_assert_same(array('action' => 'manual', 'asked' => false, 'told' => true, 'asks' => false, 'page' => true), _coc_refund(true, true), 'the event gone, the switch on: no call, staff refund it');
	pg_assert_same('manual', _coc_refund(true, true, true)['action'], 'whatever the caller asked for');
	pg_assert_same(array('action' => 'manual', 'asked' => false, 'told' => false, 'asks' => false, 'page' => true), _coc_refund(false, true), 'the switch off: staff refund it as ever');
	pg_assert_same('manual', _coc_refund(false, false)['action']);
	pg_assert_same('manual', _coc_refund(true, true, null, array('paid_at' => 0, 'uncharged' => true))['action'], 'a card held and not charged yet is not dropped silently');
	pg_assert_same('none', _coc_refund(true, true, null, array('total' => 0))['action'], 'nothing paid, nothing to give back');

	$source = pg_test_function_source('process_order_cancellation_locked');
	pg_assert_contains("\$refund_unread = \$answer['unread'];", $source, 'the customer\'s answer alone sets it');
	pg_assert_same(1, substr_count($source, "\$answer['unread']"));
	pg_assert_contains('if ($refund_unread) {', $source, 'staff read why');
}

// Money of the payment on another invoice: a yes to that amount voids it,
// anything else leaves it to staff.
function test_customer_order_cancel_money_on_another_invoice()
{
	if (!function_exists('exec')) {
		return;
	}

	$left = _coc_refund(true, false, null, array(), 700);
	pg_assert_same(array('manual', true, true), array($left['action'], $left['asks'], $left['page']), 'nobody to ask: staff refund it, and the page says so');
	pg_assert_same(array('void', false), array_values(array_intersect_key(_coc_refund(true, false, null, array(), 700, 'stripe', 700), array('action' => 1, 'asks' => 1))), 'confirmed');
	pg_assert_same(true, _coc_refund(true, false, null, array(), 700, 'stripe', 600)['asks'], 'another amount asks again');
}

// What a till paid back already counts as a refund of a part: no void, which
// would give the whole payment back, and nothing once all of it went back.
function test_customer_order_cancel_money_a_till_paid_back()
{
	if (!function_exists('exec')) {
		return;
	}

	$said = function ($run) {
		return array($run['action'], $run['left'], $run['back'], $run['page'], $run['asked']);
	};
	$transfer = array('payment_method' => 'Offline Payment', 'transaction_id' => '');

	pg_assert_same(array('manual', 3000, 2000, true, false), $said(_coc_refund(true, false, null, array(), 0, 'stripe', null, 2000)), 'a part: the rest is staff\'s, no service is asked');
	pg_assert_same(array('manual', 3000, 2000, true, false), $said(_coc_refund(true, false, true, array(), 700, 'stripe', 700, 2000)), 'whoever asks for the void or confirms');
	pg_assert_same(array('none', 0, 5000, false, false), $said(_coc_refund(true, false, null, array(), 0, 'stripe', null, 5000)), 'all of it: nothing is voided or asked for');
	pg_assert_same(array('none', 0, 5000, false, false), $said(_coc_refund(false, true, null, $transfer, 0, '', null, 5000)), 'a transfer sent back whole');
	pg_assert_same(array('manual', 4000, 1000, true, false), $said(_coc_refund(true, false, null, $transfer, 0, '', null, 1000)), 'a transfer sent back in part');
	pg_assert_same(array('manual', 2000, 3000, true, false), $said(_coc_refund(true, false, null, array('refunded_amount' => 1000), 0, 'stripe', null, 2000)), 'after a refund of a part by the service');
	pg_assert_same('none', _coc_refund(true, false, null, array('paid_at' => 0) + $transfer, 0, '', null, 2000)['action'], 'a transfer that never arrived stays none');
}

// The page speaks of a refund by hand where the cancel leaves staff one.
function test_customer_order_cancel_page_says_what_the_cancel_does()
{
	if (!function_exists('exec')) {
		return;
	}

	$transfer = array('payment_method' => 'Offline Payment', 'transaction_id' => '');
	$pending = array('payment_method' => 'PayPal Checkout', 'paid_at' => 0);

	foreach (array(
		'no driver can cancel'                    => array(true, _coc_refund(true, false, null, array(), 0, '')),
		'a transfer that arrived'                 => array(true, _coc_refund(true, false, null, $transfer, 0, '')),
		'a transfer that did not'                 => array(false, _coc_refund(true, false, null, array('paid_at' => 0) + $transfer, 0, '')),
		'a pending payment, the switch off'       => array(false, _coc_refund(false, false, null, $pending)),
		'a pending payment the service voids'     => array(false, _coc_refund(true, false, null, $pending)),
		'a card nobody charged'                   => array(false, _coc_refund(true, false, null, array('transaction_id' => '', 'paid_at' => 0, 'uncharged' => true))),
		'partly refunded'                         => array(true, _coc_refund(true, false, null, array('refunded_amount' => 2000))),
		'refunded in full'                        => array(false, _coc_refund(false, false, null, array('refunded_amount' => 5000))),
		'a free order, or gift cards paid it all' => array(false, _coc_refund(false, false, null, array('total' => 0, 'payment_method' => '', 'transaction_id' => ''))),
		'paid_at not known'                       => array(true, _coc_refund(false, false, null, array('paid_at' => null) + $transfer, 0, '')),
	) as $case => $c) {
		pg_assert_same($c[0], $c[1]['page'], $case);
		pg_assert_same($c[0], $c[1]['action'] === 'manual', $case . ': as the cancel');
	}

	$cancel = pg_test_function_source('process_order_cancellation_locked');
	pg_assert_contains('pg_order_cancel_settle($order, $refund_unread, $attempt_refund, $money_elsewhere)', $cancel, 'the cancel asks it');
	pg_assert_true(strpos($cancel, 'pg_order_cancel_payment_plan(') === false, 'and keeps no plan of its own');
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("pg_order_cancel_leaves_refund(\$order_id, \$_ov_cancel_answer['unread'])", $widgets, 'the page asks it');
	pg_assert_same(1, preg_match("/'cancel_needs_refund'\s+=> \\\$_ov_cancel_refund,/", $widgets), 'the designed form');
	pg_assert_same(1, preg_match("/_eo_render_cancel_order_form\(\s*\(int\)\\\$order\['id'\],\s*\\\$_ov_cancel_refund,\s*\\\$_ov_cancel_cards\s*\)/", $widgets), 'the older form');
	pg_assert_contains('$_ov_cancel_cards = pg_order_cancel_cards_text(pg_order_cancel_parts_of($order));', $widgets, 'the card money too');
	$say = strpos($widgets, 'pg_sw_order_cancel_cards_say($tree_decoded, $_ov_cancel_cards);');
	pg_assert_true(($say !== false) && ($say < strpos($widgets, '_eo_apply_visibility_bindings($tree_decoded, $_ov_vis_ctx);')), 'said before the warning may be dropped');
}

function test_customer_order_cancel_who_asks()
{
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains('pg_customer_order_cancel_answer($order_id)', $widgets, 'the order page');
	pg_assert_true(strpos($widgets, '_order_has_shipped(') === false, 'which has no rule of its own');

	$named = 0;
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), "'fee_record_deleted' => true") !== false)) {
			$named++;
		}
	}
	pg_assert_same(1, $named, 'one caller is the exception');
	pg_assert_contains("'fee_record_deleted' => true", pg_test_function_source('pg_form_fee_delete_cancel'), 'the delete of a form record');
	pg_assert_contains("case 'closed':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/cancel_order.php'), 'the refusal comes back to the order page');
}

// The buyer approved the drawing of a piece made for them: it is being made.
function test_customer_order_cancel_proof_approved()
{
	pg_assert_same('', _coc_reason(array(array()), array('approved' => null)), 'no proof, or one that still waits');

	$answer = _coc_answer(array(array(), array('name' => 'Mug')), array('approved' => 'Shirt', 'paid' => false));
	pg_assert_same(array(false, 'proof_approved', 'Shirt'), array($answer['can'], $answer['reason'], $answer['line']), 'one line of several, paid or not');

	pg_assert_same('', _coc_reason(array(array()), array('approved' => 'Shirt', 'goods_close' => false)), 'the constant lifts it');
	pg_assert_same('shipped', _coc_reason(array(array()), array('approved' => 'Shirt', 'parcel' => true)), 'a parcel says more');
	pg_assert_same('used', _coc_reason(array(array('used' => true)), array('approved' => 'Shirt')));

	$body = pg_test_function_source('pg_customer_order_cancel_approved');
	pg_assert_contains("proof_approved.status = 'approved'", $body);
	pg_assert_contains('pg_order_proofs_ready()', $body);
	pg_assert_contains('pg_order_proof_line_given_back_sql(', $body);
	pg_assert_contains('pg_order_item_active_sql(', $body);
	pg_assert_contains('pg_customer_order_cancel_approved(', pg_test_function_source('pg_customer_order_cancel_answer'));
}

// Goods sold at the counter left with the sale, but for a pre-order that
// waits for its hand-over.
function test_customer_order_cancel_counter_preorder()
{
	$line = array('product_name' => 'NOVEL', 'short_description' => 'Novel', 'product_row' => 5, 'grant_private_access' => 0, 'private_folder' => 0, 'send_to_page' => 0);
	$handed = function (array $change) use ($line) {
		return pg_customer_order_cancel_facts(array('type' => 'local', 'paid' => 1), array($change + $line), array(), true)['lines'][0]['handed_over'];
	};

	pg_assert_same(true, $handed(array()));
	pg_assert_same(false, $handed(array('counter_waits' => '1')));
	pg_assert_same(true, $handed(array('counter_waits' => '1', 'shipped_quantity' => 1)), 'a part of it was given');
}
