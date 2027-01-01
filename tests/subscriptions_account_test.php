<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer's subscriptions in My Account
 * (includes/fn/subscriptions_account.php): which actions a row offers,
 * another customer's row refused, each move through the status rules with
 * its event, the card update page, the card forgotten on cancel only when no
 * other line of the order uses it, a cancel that ends at the paid date, the
 * confirmation link and the section's forms.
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

function subscriptions_account_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => '', 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// Stand-ins for the database and the payment service: one stored row, the
// calls in the order they were made. set_status follows the real rules
// (pg_subscription_transition_fields()) and writes the status_<to> event.
function subscriptions_account_test_io(array &$store, array &$calls, $answer = null, $shared = false)
{
	return array(
		'read' => function ($id) use (&$store) {
			return ((int) $id === (int) $store['id']) ? $store : null;
		},
		'set_status' => function ($id, $to, $detail, $from = '') use (&$store, &$calls) {
			if (((string) $from !== '') && ((string) $store['status'] !== (string) $from)) {
				return false;
			}
			$fields = pg_subscription_transition_fields($store, $to, 1000);
			if ($fields === null) {
				return false;
			}
			$store = array_merge($store, $fields);
			$calls[] = array('event', 'status_' . $to, $detail);
			return true;
		},
		'event' => function ($id, $kind, $detail) use (&$calls) {
			$calls[] = array('event', $kind, $detail);
			return 1;
		},
		'first_order' => function ($row) {
			return array('order' => array('id' => (int) $row['order_id'], 'billing_email_address' => 'buyer@example.com'), 'item' => array());
		},
		'call' => function ($driver, $operation, $driver_row) use (&$calls, $answer) {
			$calls[] = array('call', $driver, $operation, $driver_row['return_url'] ?? '', $driver_row['order']['billing_email_address'] ?? '');
			return ($answer !== null) ? $answer : array('success' => true);
		},
		'card_shared' => function ($row) use ($shared) {
			return $shared;
		},
		'log' => function ($message) use (&$calls) {
			$calls[] = array('log');
		},
		'lock' => function ($id, $wait = 0) {
			return true;
		},
		'unlock' => function ($id) {
		},
	);
}

function test_subscription_customer_actions_by_status()
{
	pg_assert_same(array('pause', 'cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row()));
	pg_assert_same(array('cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row(array('status' => 'past_due'))), 'a past_due row is not paused: the retries go on');
	pg_assert_same(array('resume', 'cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row(array('status' => 'paused'))));
	pg_assert_same(array(), pg_subscription_customer_actions(subscriptions_account_test_row(array('status' => 'cancelled'))));
	pg_assert_same(array(), pg_subscription_customer_actions(subscriptions_account_test_row(array('status' => 'ended'))));
	pg_assert_same(array(), pg_subscription_customer_actions(array()));

	pg_assert_same('paused', pg_subscription_customer_action_status('pause'));
	pg_assert_same('active', pg_subscription_customer_action_status('resume'));
	pg_assert_same('cancelled', pg_subscription_customer_action_status('cancel'));
	pg_assert_same('', pg_subscription_customer_action_status('update_card'));
	pg_assert_same(null, pg_subscription_customer_action_status('end'));
}

// A row held for a renewal's outcome (next_charge_at 0: pending, unclear or
// awaiting confirmation) is not paused: the service's later paid report
// only settles a running row, and a resumed held row would never be due.
function test_subscription_customer_actions_held_row_offers_no_pause()
{
	pg_assert_same(array('cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row(array('next_charge_at' => '0'))));
	pg_assert_same(array('cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row(array('status' => 'past_due', 'next_charge_at' => '0'))));
	pg_assert_same(array('pause', 'cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row(array('next_charge_at' => (string) mktime(0, 0, 0, 1, 1, 2020)))), 'a row past its date but not held is paused');
	pg_assert_same(array('resume', 'cancel', 'update_card'), pg_subscription_customer_actions(subscriptions_account_test_row(array('status' => 'paused', 'next_charge_at' => '0'))));
	pg_assert_same(array('pause', 'cancel', 'update_card'), pg_subscription_customer_actions(array('status' => 'active')), 'a row read without the column keeps its moves');

	$store = subscriptions_account_test_row(array('next_charge_at' => '0'));
	$calls = array();
	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'pause', '', subscriptions_account_test_io($store, $calls))['result']);
	pg_assert_same('active', $store['status']);
}

function test_subscription_customer_action_check()
{
	$row = subscriptions_account_test_row();

	pg_assert_same('', pg_subscription_customer_action_check($row, 17, 'pause'));
	pg_assert_same('not_found', pg_subscription_customer_action_check($row, 18, 'pause'), 'another customer\'s row');
	pg_assert_same('not_found', pg_subscription_customer_action_check($row, 0, 'pause'), 'signed out');
	pg_assert_same('not_found', pg_subscription_customer_action_check(null, 17, 'pause'));
	pg_assert_same('refused', pg_subscription_customer_action_check($row, 17, 'resume'), 'an active row is not resumed');
	pg_assert_same('refused', pg_subscription_customer_action_check($row, 17, 'end'));
	pg_assert_same('refused', pg_subscription_customer_action_check(subscriptions_account_test_row(array('status' => 'cancelled')), 17, 'cancel'));
	pg_assert_same('refused', pg_subscription_customer_action_check(subscriptions_account_test_row(array('status' => 'ended')), 17, 'update_card'));
}

function test_subscription_customer_action_refuses_another_customer()
{
	$store = subscriptions_account_test_row();
	$calls = array();

	$result = pg_subscription_customer_action(18, 7, 'cancel', 'https://shop.example/account', subscriptions_account_test_io($store, $calls));

	pg_assert_same('not_found', $result['result']);
	pg_assert_same('active', $store['status'], 'the row stays');
	pg_assert_same(array(), $calls, 'nothing written, no service called');
}

function test_subscription_customer_pause_and_resume()
{
	$store = subscriptions_account_test_row(array('retry_count' => '0'));
	$calls = array();
	$io = subscriptions_account_test_io($store, $calls);

	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'pause', '', $io)['result']);
	pg_assert_same('paused', $store['status']);
	pg_assert_same(array(array('event', 'status_paused', 'customer')), $calls);

	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'pause', '', $io)['result'], 'paused twice');

	$calls = array();
	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'resume', '', $io)['result']);
	pg_assert_same('active', $store['status']);
	pg_assert_same(array(array('event', 'status_active', 'customer')), $calls);
}

function test_subscription_customer_move_lost_to_a_concurrent_one()
{
	$store = subscriptions_account_test_row();
	$calls = array();
	$io = subscriptions_account_test_io($store, $calls);
	$io['set_status'] = function () {
		return false;
	};

	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'cancel', '', $io)['result']);
	pg_assert_same(array(), $calls, 'no card forgotten for a cancel that was not written');
}

// A move waits for the renewal's row lock: a charge in flight while the row
// is paused or cancelled would leave its paid period unrecorded, so a
// resumed row would be charged for it again.
function test_subscription_customer_move_holds_the_renewal_lock()
{
	$store = subscriptions_account_test_row();
	$calls = array();
	$io = subscriptions_account_test_io($store, $calls);
	$io['lock'] = function ($id, $wait = 0) use (&$calls) {
		$calls[] = array('lock', (int) $id, $wait > 0);
		return true;
	};
	$io['unlock'] = function ($id) use (&$calls) {
		$calls[] = array('unlock', (int) $id);
	};

	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'cancel', '', $io)['result']);
	pg_assert_same(array(
		array('lock', 7, true),
		array('event', 'status_cancelled', 'customer'),
		array('call', 'stripe', 'subscription_cancel', '', ''),
		array('unlock', 7),
	), $calls, 'status and card forgetting inside the lock');
}

function test_subscription_customer_move_refused_while_a_renewal_runs()
{
	$store = subscriptions_account_test_row();
	$calls = array();
	$io = subscriptions_account_test_io($store, $calls);
	$io['lock'] = function ($id, $wait = 0) {
		return false;
	};
	$io['unlock'] = function ($id) use (&$calls) {
		$calls[] = array('unlock');
	};

	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'pause', '', $io)['result']);
	pg_assert_same('active', $store['status'], 'not paused under a running charge');
	pg_assert_same(array(), $calls, 'nothing written, no lock released');
}

// A renewal that failed between the action's read and its write moved the
// row to past_due: the pause checked against "active" is not written, so the
// retries of a past_due row are never stopped by a customer's pause.
function test_subscription_customer_pause_refused_after_a_concurrent_renewal_failure()
{
	$store = subscriptions_account_test_row();
	$calls = array();
	$io = subscriptions_account_test_io($store, $calls);
	$read = $io['read'];
	$io['read'] = function ($id) use ($read, &$store) {
		$row = $read($id);
		$store['status'] = 'past_due';
		$store['retry_count'] = '1';
		return $row;
	};

	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'pause', '', $io)['result']);
	pg_assert_same('past_due', $store['status'], 'the retries go on');
	pg_assert_same(array(), $calls, 'no event written');
}

// A renewal can end while the move waits for its lock, with the status as it
// was: it charged a replaced card and dropped the old one, or it left the row
// held. The move works on the row as it stands inside the lock.
function test_subscription_customer_cancel_forgets_the_card_the_renewal_left()
{
	$store = subscriptions_account_test_row(array('card_ref' => 'old card'));
	$calls = array();
	$forgotten = array();
	$asked = array();
	$io = subscriptions_account_test_io($store, $calls);
	$io['lock'] = function ($id, $wait = 0) use (&$store) {
		$store['card_ref'] = 'new card';
		$store['driver'] = 'iyzico';
		return true;
	};
	$io['card_shared'] = function ($row) use (&$asked) {
		$asked[] = $row['card_ref'];
		return false;
	};
	$io['call'] = function ($driver, $operation, $driver_row) use (&$forgotten) {
		$forgotten[] = array($driver, $operation);
		return array('success' => true);
	};

	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'cancel', '', $io)['result']);
	pg_assert_same(array('new card'), $asked);
	pg_assert_same(array(array('iyzico', 'subscription_cancel')), $forgotten, 'at the service that keeps the card now');
}

function test_subscription_customer_pause_refused_when_the_renewal_left_the_row_held()
{
	$store = subscriptions_account_test_row();
	$calls = array();
	$released = 0;
	$io = subscriptions_account_test_io($store, $calls);
	$io['lock'] = function ($id, $wait = 0) use (&$store) {
		$store['next_charge_at'] = '0';
		return true;
	};
	$io['unlock'] = function ($id) use (&$released) {
		$released++;
	};

	pg_assert_same('refused', pg_subscription_customer_action(17, 7, 'pause', '', $io)['result']);
	pg_assert_same('active', $store['status'], 'the paid report settles a running row only');
	pg_assert_same(array(), $calls);
	pg_assert_same(1, $released);
}

function test_subscription_customer_cancel_keeps_the_paid_period()
{
	$next = mktime(10, 0, 0, 3, 31, 2027);
	$store = subscriptions_account_test_row(array('next_charge_at' => (string) $next));
	$calls = array();

	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'cancel', '', subscriptions_account_test_io($store, $calls))['result']);
	pg_assert_same('cancelled', $store['status']);
	pg_assert_same((string) $next, (string) $store['next_charge_at'], 'runs until the date already paid');
	pg_assert_same(1000, $store['cancelled_at']);
	pg_assert_same(array(array('event', 'status_cancelled', 'customer'), array('call', 'stripe', 'subscription_cancel', '', '')), $calls,
		'the card is forgotten after the move');

	// Never charged again: a cancelled row is not due.
	pg_assert_false(pg_subscription_renewal_is_due($store, $next + 60));

	// Ended by the job on the paid date, not before.
	pg_assert_false(pg_subscription_cancelled_is_over($store, $next - 1));
	pg_assert_true(pg_subscription_cancelled_is_over($store, $next));
	pg_assert_true(pg_subscription_transition_allowed('cancelled', 'ended'));
	pg_assert_same('', pg_subscription_mail_action('status_ended', 'cancelled', 'ended'), 'the cancel was mailed already');
}

function test_subscription_customer_cancel_past_due_ends_at_once()
{
	$store = subscriptions_account_test_row(array('status' => 'past_due', 'retry_count' => '1'));
	$calls = array();

	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'cancel', '', subscriptions_account_test_io($store, $calls))['result']);
	pg_assert_true(pg_subscription_cancelled_is_over($store, (int) $store['next_charge_at'] - 86400), 'no paid period left');
	pg_assert_true(pg_subscription_cancelled_is_over(subscriptions_account_test_row(array('status' => 'cancelled', 'next_charge_at' => '0')), 1), 'held');
	pg_assert_false(pg_subscription_cancelled_is_over(subscriptions_account_test_row(), PHP_INT_MAX), 'only a cancelled row');
}

function test_subscription_customer_cancel_keeps_a_shared_card()
{
	$store = subscriptions_account_test_row();
	$calls = array();

	pg_subscription_customer_action(17, 7, 'cancel', '', subscriptions_account_test_io($store, $calls, null, true));

	pg_assert_same(array(array('event', 'status_cancelled', 'customer')), $calls, 'another line of the order still runs on the card');

	$store = subscriptions_account_test_row();
	$calls = array();

	pg_assert_same('done', pg_subscription_customer_action(17, 7, 'cancel', '', subscriptions_account_test_io($store, $calls, array('success' => false)))['result'],
		'the cancel stands when the service did not forget the card');
	pg_assert_same(array('log'), end($calls));
}

// A cancel leaves the card at the service while any live subscription is
// charged to it, from whichever order.
function test_subscription_card_is_shared()
{
	$other = function ($order_id, $card_ref) {
		return array(array('id' => 8, 'order_id' => $order_id, 'card_ref' => $card_ref));
	};

	pg_assert_false(pg_subscription_card_is_shared('iyzico', 501, 'u|a', array()));
	pg_assert_true(pg_subscription_card_is_shared('iyzico', 501, 'u|a', $other(501, 'u|a')), 'a line of the same order');
	pg_assert_true(pg_subscription_card_is_shared('iyzico', 501, 'u|a', $other(777, 'u|a')), 'another order on the same card');
	pg_assert_false(pg_subscription_card_is_shared('iyzico', 501, 'u|a', $other(777, 'u|b')), 'another card of the wallet');
	pg_assert_false(pg_subscription_card_is_shared('iyzico', 501, 'u|a', $other(501, 'u|b')), 'the same order, moved to another card');
	pg_assert_true(pg_subscription_card_is_shared('iyzico', 501, 'u|a', $other(777, '')), 'a card that cannot be read may be this one');

	// Stripe lets go of every card of the Customer.
	pg_assert_true(pg_subscription_card_is_shared('stripe', 501, 'cus_1|pm_a', $other(777, 'cus_1|pm_b')));
	pg_assert_true(pg_subscription_card_is_shared('stripe', 501, 'cus_1|pm_a', $other(501, 'cus_2|pm_b')));
	pg_assert_false(pg_subscription_card_is_shared('stripe', 501, 'cus_1|pm_a', $other(777, 'cus_2|pm_b')));

	// Only live rows of the same driver, by the account or, for a guest, the order.
	$sql = pg_subscription_cards_elsewhere_sql(array('id' => '7', 'user_id' => '17', 'order_id' => '501', 'driver' => 'iyzico'));
	pg_assert_contains("(order_id = '501') OR (user_id = '17')", $sql);
	pg_assert_contains("status IN ('active', 'past_due', 'paused')", $sql);
	pg_assert_contains("id <> '7'", $sql);
	pg_assert_false(strpos(pg_subscription_cards_elsewhere_sql(array('id' => '7', 'user_id' => '0', 'order_id' => '501', 'driver' => 'iyzico')), 'user_id') !== false, 'guests are not one customer');
}

function test_subscription_customer_update_card()
{
	$store = subscriptions_account_test_row(array('status' => 'past_due'));
	$calls = array();
	$io = subscriptions_account_test_io($store, $calls, array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://checkout.stripe.com/c/pay/cs_1'));

	$result = pg_subscription_customer_action(17, 7, 'update_card', 'https://shop.example/account', $io);

	pg_assert_same(array('result' => 'redirect', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'), $result);
	pg_assert_same('past_due', $store['status'], 'no move');
	pg_assert_same(array(array('call', 'stripe', 'update_card', 'https://shop.example/account', 'buyer@example.com'), array('event', 'card_update_opened', 'customer')), $calls);

	foreach (array(array('success' => false), array('success' => true, 'redirect_url' => 'http://plain.example/'), array('success' => true, 'redirect_url' => 'javascript:x')) as $answer) {
		$calls = array();
		$result = pg_subscription_customer_action(17, 7, 'update_card', '', subscriptions_account_test_io($store, $calls, $answer));
		pg_assert_same('failed', $result['result']);
		pg_assert_same(1, count($calls), 'no event for a page that did not open');
	}
}

function test_subscription_customer_confirm_url()
{
	$row = subscriptions_account_test_row(array('status' => 'past_due'));
	$event = array('kind' => 'confirm_needed', 'detail' => 'https://hooks.stripe.com/redirect/authenticate/src_1');

	pg_assert_same('https://hooks.stripe.com/redirect/authenticate/src_1', pg_subscription_customer_confirm_url($row, $event));
	pg_assert_same('', pg_subscription_customer_confirm_url(subscriptions_account_test_row(), $event), 'only while past_due');
	pg_assert_same('', pg_subscription_customer_confirm_url($row, array('kind' => 'renewed', 'detail' => '')), 'paid since');
	pg_assert_same('', pg_subscription_customer_confirm_url($row, array('kind' => 'confirm_needed', 'detail' => '')), 'a link too long to keep');
	pg_assert_same('', pg_subscription_customer_confirm_url($row, array('kind' => 'confirm_needed', 'detail' => 'javascript:alert(1)')));
	pg_assert_same('', pg_subscription_customer_confirm_url($row, null));
}

function test_subscription_customer_section_html()
{
	pg_assert_same('', pg_subscription_customer_section_html(array(), '/s/subscription_action.php', '/account', 'tok'));

	$row = subscriptions_account_test_row(array('status' => 'past_due', 'retry_count' => '1', 'product_name' => 'Coffee <box>',
		'last_kind' => 'confirm_needed', 'last_at' => 0, 'renewal_kind' => 'confirm_needed', 'renewal_detail' => 'https://hooks.stripe.com/a'));
	$html = pg_subscription_customer_section_html(array($row), '/s/subscription_action.php', '/account', 'tok"x');

	pg_assert_contains('Coffee &lt;box&gt;', $html, 'escaped');
	pg_assert_contains('href="https://hooks.stripe.com/a"', $html);
	pg_assert_contains('name="token" value="tok&quot;x"', $html);
	pg_assert_contains('name="action" value="cancel"', $html);
	pg_assert_contains('name="action" value="update_card"', $html);
	pg_assert_false(strpos($html, 'value="pause"') !== false, 'not offered while past_due');
	pg_assert_same(2, substr_count($html, 'method="post" action="/s/subscription_action.php"'));
}

// My Account names the product as the orders list and the receipt do. The name
// stands alone in its element, so a page served in another language finds the
// translation of the product's short description for it.
function test_subscription_customer_rows_name_the_product()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_account.php');
	pg_assert_contains('" . pg_subscription_product_name_sql() . " AS product_name', $source, 'the shared reading');
	pg_assert_same(false, strpos($source, 'COALESCE(oi.product_name'), 'no reading of its own');

	$row = subscriptions_account_test_row(array('product_name' => 'Recurring Donation',
		'last_kind' => '', 'last_at' => 0, 'renewal_kind' => '', 'renewal_detail' => ''));
	$html = pg_subscription_customer_section_html(array($row), '/s/subscription_action.php', '/account', 'tok');
	pg_assert_contains('<span class="fw-semibold text-break">Recurring Donation</span>', $html);
}

// A paused row was paid up to its next charge date and a cancel keeps that
// date ("Runs until"), so its cancel form says so; only a past_due row,
// whose period was never paid, ends at once.
function test_subscription_customer_cancel_words_follow_the_paid_period()
{
	$runs = 'The subscription runs until the end of the period already paid.';
	$ends = 'No further charges will be made and the subscription ends.';

	foreach (array('active', 'paused') as $status) {
		$html = pg_subscription_customer_actions_html(subscriptions_account_test_row(array('status' => $status, 'next_charge_at' => (string) (time() + 86400 * 20))), '/s', '/account', 'tok');
		pg_assert_contains($runs, $html, $status . ': runs until the paid date');
		pg_assert_false(strpos($html, $ends) !== false, $status . ': does not say it ends');
	}

	$html = pg_subscription_customer_actions_html(subscriptions_account_test_row(array('status' => 'past_due', 'retry_count' => '1')), '/s', '/account', 'tok');
	pg_assert_contains($ends, $html, 'past due: ends at the next run');

	$html = pg_subscription_customer_actions_html(subscriptions_account_test_row(array('status' => 'paused', 'next_charge_at' => (string) (time() - 86400 * 20))), '/s', '/account', 'tok');
	pg_assert_contains($ends, $html, 'paused past its paid period: nothing paid is left');
	pg_assert_false(strpos($html, $runs) !== false);

	$html = pg_subscription_customer_actions_html(subscriptions_account_test_row(array('status' => 'active', 'next_charge_at' => '0')), '/s', '/account', 'tok');
	pg_assert_contains($ends, $html, 'a charge still being settled: the job ends it');

	$paused = subscriptions_account_test_row(array('status' => 'cancelled', 'next_charge_at' => (string) (time() + 86400 * 20), 'retry_count' => '0'));
	pg_assert_false(pg_subscription_cancelled_is_over($paused, time()), 'a row cancelled while paused runs until its date');
}

// Nothing is charged while a subscription is paused, so My Account names the
// day only as the one a resume would keep, and none once it has passed.
function test_subscription_customer_paused_row_names_no_charge()
{
	$next = function ($over) {
		$row = subscriptions_account_test_row($over + array('product_name' => 'Coffee', 'last_kind' => '', 'last_at' => 0, 'renewal_kind' => '', 'renewal_detail' => ''));

		return pg_subscription_customer_view_rows(array($row), '/s', '/account', 'tok')[0]['next'];
	};
	$ahead = (string) (time() + 86400 * 20);
	$passed = (string) (time() - 86400 * 20);

	pg_assert_same(0, strpos($next(array('next_charge_at' => $ahead)), 'Next charge: '), 'active');
	pg_assert_same(0, strpos($next(array('status' => 'paused', 'next_charge_at' => $ahead)), 'Next charge if resumed: '), 'paused in a paid period');
	pg_assert_same('', $next(array('status' => 'paused', 'next_charge_at' => $passed)), 'paused past its day');
	pg_assert_same(0, strpos($next(array('status' => 'cancelled', 'next_charge_at' => $ahead)), 'Runs until: '), 'cancelled');
	pg_assert_same('', $next(array('status' => 'cancelled', 'next_charge_at' => $passed)), 'cancelled after its day passed in a pause');
}
