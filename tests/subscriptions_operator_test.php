<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the operator's Subscriptions screen
 * (includes/fn/subscriptions_operator.php, view_subscriptions.php): the
 * list's filters, the screen's gate and form token, which moves an operator
 * may make, each allowed move written as an event naming the operator, each
 * refused move with its reason, and no path that cancels at once or ends a
 * row.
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

function subscriptions_operator_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'iyzico', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => '', 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// Stand-ins for the database and the payment service, as in
// subscriptions_account_test.php: set_status follows the real rules and
// records the status_<to> event with its detail.
function subscriptions_operator_test_io(array &$store, array &$calls, $shared = false)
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
		'call' => function ($driver, $operation, $driver_row) use (&$calls) {
			$calls[] = array('call', $driver, $operation);
			return array('success' => true);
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

function subscriptions_operator_test_user()
{
	return array('id' => 3, 'username' => 'ayse', 'email_address' => 'ayse@shop.example', 'role' => 2);
}

function test_subscription_operator_actions_by_status()
{
	pg_assert_same(array('pause', 'cancel'), pg_subscription_operator_actions(subscriptions_operator_test_row()));
	pg_assert_same(array('cancel'), pg_subscription_operator_actions(subscriptions_operator_test_row(array('status' => 'past_due'))), 'a past_due row is not paused: the retries go on');
	pg_assert_same(array('resume', 'cancel'), pg_subscription_operator_actions(subscriptions_operator_test_row(array('status' => 'paused'))));
	pg_assert_same(array(), pg_subscription_operator_actions(subscriptions_operator_test_row(array('status' => 'cancelled'))));
	pg_assert_same(array(), pg_subscription_operator_actions(subscriptions_operator_test_row(array('status' => 'ended'))));
}

function test_subscription_operator_detail_names_the_operator()
{
	pg_assert_same('operator: ayse (#3)', pg_subscription_operator_detail(subscriptions_operator_test_user()));
	pg_assert_same('operator: ayse@shop.example (#4)', pg_subscription_operator_detail(array('id' => 4, 'username' => '', 'email_address' => 'ayse@shop.example')));
	pg_assert_same(255, mb_strlen(pg_subscription_operator_detail(array('id' => 5, 'username' => str_repeat('ş', 400)))), 'cut to the column');
}

function test_subscription_operator_pause_resume_cancel_write_events_with_the_operator()
{
	$store = subscriptions_operator_test_row();
	$calls = array();
	$io = subscriptions_operator_test_io($store, $calls);
	$user = subscriptions_operator_test_user();

	pg_assert_same('done', pg_subscription_operator_action($user, 7, 'pause', $io)['result']);
	pg_assert_same('paused', $store['status']);
	pg_assert_same(array(array('event', 'status_paused', 'operator: ayse (#3)')), $calls);

	$calls = array();
	pg_assert_same('done', pg_subscription_operator_action($user, 7, 'resume', $io)['result']);
	pg_assert_same('active', $store['status']);
	pg_assert_same(array(array('event', 'status_active', 'operator: ayse (#3)')), $calls);

	$calls = array();
	$next = $store['next_charge_at'];
	pg_assert_same('done', pg_subscription_operator_action($user, 7, 'cancel', $io)['result']);
	pg_assert_same('cancelled', $store['status']);
	pg_assert_same($next, $store['next_charge_at'], 'runs until the end of the paid period');
	pg_assert_same(array(array('event', 'status_cancelled', 'operator: ayse (#3)'), array('call', 'iyzico', 'subscription_cancel')), $calls,
		'the stored card is forgotten as on the customer\'s cancel');
}

function test_subscription_operator_cancel_keeps_a_shared_card()
{
	$store = subscriptions_operator_test_row();
	$calls = array();

	pg_assert_same('done', pg_subscription_operator_action(subscriptions_operator_test_user(), 7, 'cancel', subscriptions_operator_test_io($store, $calls, true))['result']);
	pg_assert_same(array(array('event', 'status_cancelled', 'operator: ayse (#3)')), $calls);
}

function test_subscription_operator_refused_moves_say_why()
{
	$user = subscriptions_operator_test_user();
	$cases = array(
		array('past_due', 'pause'),
		array('active', 'resume'),
		array('paused', 'pause'),
		array('cancelled', 'cancel'),
		array('ended', 'resume'),
		array('active', 'end'),
		array('active', 'cancel_now'),
		array('active', 'update_card'),
	);

	foreach ($cases as $case) {
		$store = subscriptions_operator_test_row(array('status' => $case[0]));
		$calls = array();
		$result = pg_subscription_operator_action($user, 7, $case[1], subscriptions_operator_test_io($store, $calls));

		pg_assert_same('refused', $result['result'], $case[0] . ' ' . $case[1]);
		pg_assert_true($result['reason'] !== '', 'a reason for ' . $case[0] . ' ' . $case[1]);
		pg_assert_same($case[0], $store['status'], 'the row stays');
		pg_assert_same(array(), $calls, 'nothing written, no service called');
	}

	// A row held for a renewal's outcome is not paused, and says so.
	$store = subscriptions_operator_test_row(array('next_charge_at' => '0'));
	$calls = array();
	$result = pg_subscription_operator_action($user, 7, 'pause', subscriptions_operator_test_io($store, $calls));
	pg_assert_same('refused', $result['result']);
	pg_assert_same('A subscription whose renewal payment is still being settled cannot be paused.', $result['reason']);
	pg_assert_same('active', $store['status']);
	pg_assert_same(array(), $calls);

	$store = subscriptions_operator_test_row();
	$calls = array();
	$result = pg_subscription_operator_action($user, 8, 'pause', subscriptions_operator_test_io($store, $calls));
	pg_assert_same('not_found', $result['result']);
	pg_assert_true($result['reason'] !== '');
}

function test_subscription_operator_move_lost_to_a_concurrent_one()
{
	$store = subscriptions_operator_test_row();
	$calls = array();
	$io = subscriptions_operator_test_io($store, $calls);
	$io['set_status'] = function () {
		return false;
	};

	$result = pg_subscription_operator_action(subscriptions_operator_test_user(), 7, 'cancel', $io);
	pg_assert_same('refused', $result['result']);
	pg_assert_true($result['reason'] !== '');
	pg_assert_same(array(), $calls, 'no card forgotten for a cancel that was not written');
}

function test_subscription_operator_has_no_cancel_now_path()
{
	foreach (array('active', 'past_due', 'paused', 'cancelled') as $status) {
		$actions = pg_subscription_operator_actions(subscriptions_operator_test_row(array('status' => $status)));
		pg_assert_same(false, in_array('end', $actions, true), $status);
		pg_assert_same(false, in_array('update_card', $actions, true), $status);
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_same(false, strpos($screen, "'ended'") !== false && strpos($screen, 'pg_subscription_set_status') !== false, 'the screen moves no row itself');
	pg_assert_same(false, strpos($screen, 'pg_subscription_set_status') !== false, 'moves go through pg_subscription_operator_action()');
	pg_assert_same(false, strpos($screen, 'refund') !== false, 'no refund on this screen');
}

function test_subscription_operator_screen_gate_and_token()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');

	pg_assert_true(preg_match('/\$user = validate_user\(\);\s*validate_ecommerce_access\(\$user\);/', $screen) === 1, 'gated like view_orders.php');
	pg_assert_true(strpos($screen, 'validate_token_field()') !== false, 'every POST checks the form token');
	pg_assert_true(strpos($screen, 'get_token_field()') !== false, 'the forms carry it');
	pg_assert_true(strpos($screen, 'pg_subscription_operator_action(') !== false);

	$menu = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_true(strpos($menu, "/view_subscriptions.php\\'") !== false, 'an entry in the orders menu');
	pg_assert_true(strpos($menu, "case 'view_subscriptions.php':") !== false, 'the orders row lights');
}

function test_subscription_operator_filter_reads_the_request()
{
	pg_assert_same(array('status' => '', 'next_from' => '', 'next_to' => '', 'q' => '', 'renews' => array()), pg_subscription_operator_filter(array()));
	pg_assert_same(array('status' => 'past_due', 'next_from' => '2027-03-01', 'next_to' => '2027-03-31', 'q' => 'Ayşe', 'renews' => array()),
		pg_subscription_operator_filter(array('status' => 'past_due', 'next_from' => '2027-03-01', 'next_to' => '2027-03-31', 'q' => '  Ayşe ')));
	pg_assert_same(array('status' => '', 'next_from' => '', 'next_to' => '', 'q' => '', 'renews' => array()),
		pg_subscription_operator_filter(array('status' => 'deleted', 'next_from' => '2027-02-30', 'next_to' => 'x', 'q' => array('a'))), 'unknown values are dropped');
	pg_assert_same(100, mb_strlen(pg_subscription_operator_filter(array('q' => str_repeat('a', 300)))['q']));
}

// e() asks the connection class; without a database it falls back to
// addslashes() once the class exists.
function subscriptions_operator_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

function test_subscription_operator_where()
{
	subscriptions_operator_test_db_stub();
	pg_assert_same('1 = 1', pg_subscription_operator_where(pg_subscription_operator_filter(array())));

	$where = pg_subscription_operator_where(pg_subscription_operator_filter(array('status' => 'paused')));
	pg_assert_same("(s.status = 'paused')", $where);

	$from = mktime(0, 0, 0, 3, 1, 2027);
	$to = mktime(0, 0, 0, 4, 1, 2027);
	$paused = " AND ((s.status <> 'paused') OR (s.next_charge_at >= '" . mktime(0, 0, 0) . "'))";
	$where = pg_subscription_operator_where(pg_subscription_operator_filter(array('next_from' => '2027-03-01', 'next_to' => '2027-03-31')));
	pg_assert_same("(s.status IN ('active', 'past_due', 'paused')) AND (s.next_charge_at > 0)" . $paused . " AND (s.next_charge_at >= '" . $from . "') AND (s.next_charge_at < '" . $to . "')", $where, 'the last day is whole; only running rows have a next charge');

	$where = pg_subscription_operator_where(pg_subscription_operator_filter(array('next_to' => '2027-03-31')));
	pg_assert_same("(s.status IN ('active', 'past_due', 'paused')) AND (s.next_charge_at > 0)" . $paused . " AND (s.next_charge_at < '" . $to . "')", $where, 'an open range is running rows only too; a row held for a renewal outcome (next_charge_at 0) has no next charge and is not in a range');

	$where = pg_subscription_operator_where(pg_subscription_operator_filter(array('q' => "o'Neil_5%")));
	pg_assert_true(strpos($where, "LIKE '%o\\'Neil\\\\_5\\\\%%'") !== false, 'quoted and LIKE-escaped: ' . $where);
	pg_assert_true(strpos($where, 'o.billing_email_address LIKE') !== false);
	pg_assert_true(strpos($where, 'u.user_username LIKE') !== false);

	// A backslash is LIKE's escape character: typed into the search it is a
	// plain character, never an escape of the next one ("C:\temp" is not
	// "C:temp"). In the SQL literal it reads as four backslashes.
	$where = pg_subscription_operator_where(pg_subscription_operator_filter(array('q' => 'C:\\temp')));
	pg_assert_true(strpos($where, "LIKE '%C:\\\\\\\\temp%'") !== false, 'the backslash escaped for LIKE: ' . $where);
}

function test_subscription_operator_order_puts_running_rows_first()
{
	$order = pg_subscription_operator_order_sql();
	pg_assert_same("(s.status IN ('active', 'past_due', 'paused') AND s.next_charge_at > 0) DESC, "
		. "CASE WHEN s.status IN ('active', 'past_due', 'paused') AND s.next_charge_at > 0 THEN s.next_charge_at ELSE 0 END ASC, s.id DESC", $order);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_operator.php');
	pg_assert_true(strpos($source, 'ORDER BY " . pg_subscription_operator_order_sql()') !== false, 'the list orders through the helper');
	pg_assert_same(false, strpos($source, 'ORDER BY (s.next_charge_at = 0)'), 'no order by the stored date of every status');
}

function test_subscription_operator_next_charge_shown_on_the_row_page()
{
	$at = 4000000000;

	foreach (array('active', 'past_due', 'paused') as $status) {
		pg_assert_same($at, pg_subscription_operator_next_charge(array('status' => $status, 'next_charge_at' => $at, 'retry_count' => 0)), $status);
	}

	pg_assert_same($at, pg_subscription_operator_next_charge(array('status' => 'cancelled', 'next_charge_at' => $at, 'retry_count' => 0)), 'runs until the paid period ends');
	pg_assert_same(0, pg_subscription_operator_next_charge(array('status' => 'cancelled', 'next_charge_at' => $at, 'retry_count' => 2)), 'cancelled while past due: never charged again');
	pg_assert_same(0, pg_subscription_operator_next_charge(array('status' => 'ended', 'next_charge_at' => $at, 'retry_count' => 0)), 'ended');

	// Paused in March, looked at in May: the day in April has passed.
	$april = mktime(15, 0, 0, 4, 10, 2027);
	$may = mktime(12, 0, 0, 5, 15, 2027);

	foreach (array('paused', 'cancelled') as $status) {
		$row = array('status' => $status, 'next_charge_at' => $april, 'retry_count' => 0);
		pg_assert_same($april, pg_subscription_operator_next_charge($row, mktime(14, 0, 0, 4, 10, 2027)), $status . ': the day itself, its hour ahead');
		pg_assert_same(0, pg_subscription_operator_next_charge($row, $may), $status . ': a day gone by is no next charge');
	}

	// Resumed in the evening of that day the row is charged a period later
	// (pg_subscription_transition_fields()), so no "Next charge if resumed:
	// today" stands there; a line that started later is due at midnight.
	$evening = mktime(20, 0, 0, 4, 10, 2027);
	$paused = array('status' => 'paused', 'next_charge_at' => $april, 'retry_count' => 0, 'period' => 'monthly', 'created_at' => mktime(15, 0, 0, 3, 10, 2027));
	pg_assert_same(mktime(15, 0, 0, 5, 10, 2027), pg_subscription_transition_fields($paused, 'active', $evening)['next_charge_at'], 'what a resume does');
	pg_assert_same(0, pg_subscription_operator_next_charge($paused, $evening), 'paused: its hour has passed');
	pg_assert_same($april, pg_subscription_operator_next_charge(array('status' => 'cancelled') + $paused, $evening), 'cancelled: ran until today');

	pg_assert_same($april, pg_subscription_operator_next_charge(array('status' => 'active', 'next_charge_at' => $april, 'retry_count' => 0), $may), 'an active row waits for the job: still due');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, '$output_date(pg_subscription_operator_next_charge($row))') !== false, 'the row page prints the helper');
}

function test_subscription_operator_order_cell_names_the_order_number()
{
	pg_assert_same('<a href="view_order.php?id=12">1005</a>', pg_subscription_operator_order_cell(12, '1005', true), 'linked by its number');
	pg_assert_same('<a href="view_order.php?id=12">#12</a>', pg_subscription_operator_order_cell(12, '', true), 'the id only without a number');
	pg_assert_same('1005', pg_subscription_operator_order_cell(12, '1005', false), 'plain text when the order row is gone');
	pg_assert_same('#12', pg_subscription_operator_order_cell(12, '', false), 'plain id when the order row is gone');
	pg_assert_same('', pg_subscription_operator_order_cell(0, '', false), 'no order');
	pg_assert_same('<a href="view_order.php?id=3">&lt;b&gt;</a>', pg_subscription_operator_order_cell(3, '<b>', true), 'escaped');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_operator.php');
	pg_assert_true(strpos($source, "COALESCE(o.order_number, '') AS order_number, COALESCE(o.id, 0) AS order_row") !== false, 'the history reads the order number');
	pg_assert_true(strpos($source, 'LEFT JOIN orders AS o ON o.id = se.order_id') !== false, 'the history joins its order');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, "pg_subscription_operator_order_cell(\$event['order_id'], \$event['order_number'], (int) \$event['order_row'] > 0)") !== false, 'the history prints the helper');
	pg_assert_same(false, strpos($screen, "'\">#' . (int) \$event['order_id']"), 'no internal id as the label');

	// The first order fact: plain text once the order is gone, as in the
	// history, never a link to a View Order page that answers not found.
	pg_assert_true(strpos($source, "COALESCE(o.order_number, '') AS order_number,\n            COALESCE(o.id, 0) AS order_row,") !== false, 'the row reads whether its first order exists');
	pg_assert_true(strpos($screen, "pg_subscription_operator_order_cell(\$row['order_id'], \$row['order_number'], (int) \$row['order_row'] > 0)") !== false, 'the first order prints the helper');
}

function test_subscription_operator_order_status_in_the_panel_language()
{
	pg_assert_same(lang('Complete'), pg_subscription_operator_order_status_label('complete'));
	pg_assert_same(lang('Incomplete'), pg_subscription_operator_order_status_label('incomplete'));
	pg_assert_same(lang('Exported'), pg_subscription_operator_order_status_label('exported'));
	pg_assert_same(lang('Cancelled'), pg_subscription_operator_order_status_label('cancelled'));
	pg_assert_same('odd', pg_subscription_operator_order_status_label('odd'), 'an unknown code falls back to itself');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, "h(pg_subscription_operator_order_status_label((string) \$order['status']))") !== false, 'the renewal orders print the label');
}

function test_subscription_operator_event_detail_in_the_panel_language()
{
	$date = function ($timestamp) {
		return 'D' . date('d.m.Y', $timestamp);
	};

	pg_assert_same(lang(array('string' => 'Staff: {var:1}', 'vars' => array('admin'))), pg_subscription_operator_event_detail('status_paused', 'operator: admin (#118)', $date), 'the operator by name');
	pg_assert_same(lang(array('string' => 'Staff: {var:1}', 'vars' => array('a (b) c'))), pg_subscription_operator_event_detail('status_paused', 'operator: a (b) c (#5)', $date), 'a name with brackets');
	pg_assert_same(lang('Customer'), pg_subscription_operator_event_detail('status_cancelled', 'customer', $date), 'the customer');

	$application = lang(array('string' => 'Application: {var:1}', 'vars' => array('Shop; app (b)')));
	pg_assert_same($application, pg_subscription_operator_event_detail('status_paused', 'api: Shop; app (b) (#5)', $date), 'an application by name, as staff are');
	pg_assert_same('D20.01.2027. ' . $application, pg_subscription_operator_event_detail('skipped', '2027-01-20 api: Shop; app (b) (#5)', $date), 'behind the day of a skip');
	pg_assert_same(lang(array('string' => 'Application: {var:1}', 'vars' => array('Shop'))) . '. ' . lang('The form answers were changed.'), pg_subscription_operator_event_detail('changed', '2026-12-31; api: Shop (#5)', $date), 'in a change');
	pg_assert_same(lang(array('string' => 'Application: {var:1}', 'vars' => array('Long name'))), pg_subscription_operator_event_detail('', 'api: Long name', $date), 'a name cut before its number');
	pg_assert_same('D' . date('d.m.Y', mktime(0, 0, 0, 12, 1, 2026)), pg_subscription_operator_event_detail('price_notice', '2026-12-01', $date), 'the notice date in the panel format');
	pg_assert_same('2026-13-45', pg_subscription_operator_event_detail('price_notice', '2026-13-45', $date), 'not a date stays');
	pg_assert_same('2026-12-01', pg_subscription_operator_event_detail('charge_failed', '2026-12-01', $date), 'a date only for a price notice');
	pg_assert_same('Card declined', pg_subscription_operator_event_detail('charge_failed', 'Card declined', $date), 'free text stays');
	pg_assert_same('', pg_subscription_operator_event_detail('status_paused', '', $date));

	// The stored value is what the move writes: unchanged.
	pg_assert_same('operator: admin (#118)', pg_subscription_operator_detail(array('id' => 118, 'username' => 'admin')));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, "h(pg_subscription_operator_event_detail((string) \$event['kind'], (string) \$event['detail']))") !== false, 'the history prints the label');
}

function test_subscription_operator_event_label_speaks_to_staff()
{
	pg_assert_same(lang('Payment awaits the customer\'s confirmation'), pg_subscription_operator_event_label('confirm_needed'), 'a 3D Secure renewal names the customer');
	pg_assert_true(pg_subscription_operator_event_label('confirm_needed') !== pg_subscription_customer_event_label('confirm_needed'), 'not the words written to the customer');
	pg_assert_same(pg_subscription_customer_event_label('renewed'), pg_subscription_operator_event_label('renewed'), 'other kinds as the customer reads them');
	pg_assert_same('', pg_subscription_operator_event_label('no_such_kind'));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, "pg_subscription_operator_event_label((string) \$event['kind'], (string) \$event['detail'])") !== false, 'the history uses the staff words');
	pg_assert_true(strpos($screen, "lang('Event type')") !== false, 'the history column has its own key, not the calendar\'s Event');
}

function test_subscription_operator_missing_row_answers_404_and_shows_its_error_at_once()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, "lang('All subscriptions')) . '</a>', 404);") !== false, 'a missing row answers 404');
	pg_assert_true((bool) preg_match("/if \\(\\\$result\\['result'\\] === 'not_found'\\) \\{\\s*\\\$subscription_id = 0;/", $screen), 'a move on a missing row goes back to the list, which shows and clears the error');
}

function test_subscription_operator_moves_fit_a_phone_toolbar()
{
	// On a phone the bar's head row never wraps and holds one action; two
	// moves there pushed the second past the screen's edge over the first.
	// The first move is the primary action, the others go to the tools row,
	// which scrolls sideways, drawn with the look's buttons.
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_true(strpos($screen, "pg_screen_toolbar(array('primary' => \$output_primary, 'secondary' => \$output_secondary))") !== false, 'the moves are split over the primary and secondary slots');
	pg_assert_same(false, strpos($screen, 'btn btn-sm btn-outline'), 'no Bootstrap outline button for a move');
	pg_assert_true(strpos($screen, "'class' => 'pg-button-danger'") !== false, 'cancel is the danger recipe');
}

// The name a subscription is shown by, read from the rows of a small
// database: products and the first order's line as the shop writes them.
function subscriptions_operator_test_names()
{
	if (!class_exists('SQLite3')) {
		return null;
	}

	$db = new SQLite3(':memory:');
	$db->exec("CREATE TABLE subscriptions (id INTEGER, product_id INTEGER, order_item_id INTEGER)");
	$db->exec("CREATE TABLE order_items (id INTEGER, product_id INTEGER, product_name TEXT)");
	$db->exec("CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT)");
	// 10 is described, 11 is not, 12 and 13 are two variants of one set; 14 is gone.
	$db->exec("INSERT INTO products VALUES (10, 'D10', 'Recurring Donation'), (11, 'BOX', ''), (12, 'COF-250', 'Coffee, 250 g'), (13, 'COF-1000', 'Coffee, 1 kg')");
	$db->exec("INSERT INTO order_items VALUES (1, 10, 'D10-OLD'), (2, 11, 'BOX-OLD'), (3, 14, 'GONE'), (4, 13, 'COF-1000'), (6, 11, '')");
	$db->exec("INSERT INTO subscriptions VALUES (1, 10, 1), (2, 11, 2), (3, 14, 3), (4, 13, 4), (5, 11, 99), (6, 11, 6), (7, 14, 99)");

	$result = $db->query('SELECT s.id, ' . pg_subscription_product_name_sql() . ' AS product_name
		FROM subscriptions AS s
		LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
		LEFT JOIN products AS p ON p.id = s.product_id');
	$names = array();

	while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
		$names[(int) $row['id']] = $row['product_name'];
	}

	return $names;
}

function test_subscription_product_name_reads_the_name_the_buyer_knows()
{
	pg_assert_same("COALESCE(NULLIF(p.short_description, ''), NULLIF(oi.product_name, ''), p.name, '')", pg_subscription_product_name_sql());

	$names = subscriptions_operator_test_names();

	if ($names === null) {
		return;
	}

	pg_assert_same('Recurring Donation', $names[1], 'the short description, not the code');
	pg_assert_same('BOX-OLD', $names[2], 'no short description: the name on the order');
	pg_assert_same('GONE', $names[3], 'a deleted product: the name on the order');
	pg_assert_same('Coffee, 1 kg', $names[4], 'a variant of a set: its own name');
	pg_assert_same('BOX', $names[5], 'the order line is gone: the product\'s name');
	pg_assert_same('BOX', $names[6], 'a line without a name: the product\'s name');
	pg_assert_same('', $names[7], 'nothing left to read, never NULL');
}

function test_subscription_operator_customer_always_has_a_name()
{
	$row = array('user_id' => '12', 'customer_name' => 'Ada Brown', 'billing_first_name' => 'Ada', 'billing_last_name' => 'Brown', 'billing_country' => 'US',
		'customer_username' => 'ada', 'customer_email' => 'ada@example.test');
	pg_assert_same('Ada Brown', pg_subscription_operator_customer_text($row));
	$row = array('customer_name' => '', 'billing_first_name' => '', 'billing_last_name' => '') + $row;
	pg_assert_same('ada', pg_subscription_operator_customer_text($row), 'the account');
	pg_assert_same('ada@example.test', pg_subscription_operator_customer_text(array('customer_username' => '') + $row));
	pg_assert_same(lang('Erased'), pg_subscription_operator_customer_text(array('customer_username' => '', 'customer_email' => str_repeat('ab12', 16)) + $row), 'never the token of an erased person');
	pg_assert_same('#12', pg_subscription_operator_customer_text(array('customer_username' => '', 'customer_email' => '') + $row));

	foreach (array('edit_subscription.php', 'edit_subscriptions.php') as $screen) {
		pg_assert_contains('pg_subscription_operator_customer_text(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

function test_subscription_operator_list_shows_the_name_and_keeps_the_code()
{
	$sql = pg_subscription_operator_select_sql();
	pg_assert_contains(pg_subscription_product_name_sql() . ' AS product_name', $sql, 'the shared reading');
	pg_assert_contains("COALESCE(NULLIF(oi.product_name, ''), p.name, '') AS product_code", $sql, 'the code beside it');

	pg_assert_same('Recurring Donation<div class="small fg-secondary">D10</div>',
		pg_subscription_operator_product_html(array('product_name' => 'Recurring Donation', 'product_code' => 'D10')), 'the name first: the list sorts by it, its search box reads both');
	pg_assert_same('BOX', pg_subscription_operator_product_html(array('product_name' => 'BOX', 'product_code' => 'BOX')), 'the same text once');
	pg_assert_same('A &lt;b&gt;<div class="small fg-secondary">&quot;c&quot;</div>',
		pg_subscription_operator_product_html(array('product_name' => 'A <b>', 'product_code' => '"c"')), 'escaped');
	pg_assert_same('', pg_subscription_operator_product_html(array('product_name' => '', 'product_code' => '')), 'nothing to show');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_same(2, substr_count($screen, 'pg_subscription_operator_product_html($row)'), 'the list and the row page print the helper');
}
