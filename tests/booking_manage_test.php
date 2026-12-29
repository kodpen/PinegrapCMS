<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a customer may do with their own booking
 * (includes/fn/booking_manage.php): the cancel and move window of the
 * policy, the account's upcoming and past lists, and the months the move
 * calendar may show.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_booking_manage_rights_window()
{
	$now = 1800000000;
	$policy = array('cancel_hours' => 24, 'reschedule' => true);
	$booking = array('status' => 'confirmed', 'start_at' => $now + (25 * 3600));

	$rights = pg_booking_manage_rights($booking, $policy, $now);
	pg_assert_same(true, $rights['cancel']);
	pg_assert_same(true, $rights['reschedule']);
	pg_assert_same($now + 3600, $rights['until']);

	pg_assert_same(true, pg_booking_manage_rights($booking, $policy, $now + 3600)['cancel'], 'the last moment still counts');
	pg_assert_same(false, pg_booking_manage_rights($booking, $policy, $now + 3601)['cancel'], 'inside the window: no cancel');
	pg_assert_same(false, pg_booking_manage_rights($booking, $policy, $now + 3601)['reschedule'], 'inside the window: no move');
}

function test_booking_manage_rights_policy_and_status()
{
	$now = 1800000000;
	$booking = array('status' => 'requested', 'start_at' => $now + 7200);

	$rights = pg_booking_manage_rights($booking, array('cancel_hours' => 0, 'reschedule' => false), $now);
	pg_assert_same(true, $rights['cancel'], 'no window: until the start');
	pg_assert_same(false, $rights['reschedule'], 'moves switched off');

	pg_assert_same(false, pg_booking_manage_rights($booking, array('cancel_hours' => 0, 'reschedule' => true), $now + 7200)['cancel'], 'a started booking');

	foreach (array('held', 'cancelled', 'no_show', 'done') as $status) {
		$rights = pg_booking_manage_rights(array('status' => $status, 'start_at' => $now + 86400 * 5), array('cancel_hours' => 1, 'reschedule' => true), $now);
		pg_assert_same(false, $rights['cancel'], $status . ' cannot be cancelled');
		pg_assert_same(false, $rights['reschedule'], $status . ' cannot be moved');
	}
}

function test_booking_customer_split()
{
	$now = 1800000000;
	$rows = array(
		array('id' => 1, 'status' => 'confirmed', 'start_at' => $now + 7200, 'end_at' => $now + 9000),
		array('id' => 2, 'status' => 'requested', 'start_at' => $now + 3600, 'end_at' => $now + 5400),
		array('id' => 3, 'status' => 'confirmed', 'start_at' => $now - 600, 'end_at' => $now + 600),
		array('id' => 4, 'status' => 'done', 'start_at' => $now - 86400, 'end_at' => $now - 84600),
		array('id' => 5, 'status' => 'cancelled', 'start_at' => $now + 86400, 'end_at' => $now + 88200),
		array('id' => 6, 'status' => 'held', 'start_at' => $now + 600, 'end_at' => $now + 2400),
		array('id' => 7, 'status' => 'confirmed', 'start_at' => $now - 7200, 'end_at' => $now - 5400),
	);

	$split = pg_booking_customer_split($rows, $now);
	$ids = function ($list) {
		return array_map(function ($row) {
			return $row['id'];
		}, $list);
	};

	pg_assert_same(array(3, 2, 1), $ids($split['upcoming']), 'soonest first; one under way is still upcoming');
	pg_assert_same(array(5, 7, 4), $ids($split['past']), 'latest first; cancelled ones are past; holds are left out');
}

// A hold given back is cancelled with its hold_until kept (Back at the
// deposit's payment, or a hold that ran out and was taken): it never was a
// booking of the member's, so My bookings leaves it out, as the reader does.
function test_booking_customer_split_leaves_out_given_back_holds()
{
	$now = 1800000000;
	$rows = array(
		array('id' => 1, 'status' => 'cancelled', 'hold_until' => $now - 60, 'start_at' => $now + 7200, 'end_at' => $now + 9000),
		array('id' => 2, 'status' => 'cancelled', 'hold_until' => 0, 'start_at' => $now + 3600, 'end_at' => $now + 5400),
		array('id' => 3, 'status' => 'cancelled', 'hold_until' => '1799999000', 'start_at' => $now - 86400, 'end_at' => $now - 84600),
	);

	$split = pg_booking_customer_split($rows, $now);
	pg_assert_same(array(), $split['upcoming']);
	pg_assert_same(array(2), array_column($split['past'], 'id'), 'a booking cancelled by someone stays; given-back holds are left out');

	foreach (array('upcoming', 'past') as $part) {
		pg_assert_contains('bookings.hold_until = 0', pg_booking_customer_part_sql(7, $part, $now), $part . ': read without the given-back holds');
	}
}

// A company that books its cars' washes for the weeks ahead has more than
// fifty bookings to come: the nearest ones, which it may still change or
// cancel, were the ones the newest fifty by start left out.
function test_booking_manage_lists_every_booking_ahead()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$now = 1800000000;
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, user_id INT, status TEXT, hold_until INT, start_at INT, end_at INT)');
	$add = $db->prepare('INSERT INTO bookings (user_id, status, hold_until, start_at, end_at) VALUES (?, ?, ?, ?, ?)');

	// 1-70 ahead; 71-130 washed; then one under way, a cancelled one far
	// ahead, a hold, a hold given back and another customer's.
	for ($i = 1; $i <= 70; $i++) {
		$add->execute(array(7, ($i % 2) ? 'confirmed' : 'requested', 0, $now + $i * 86400, $now + $i * 86400 + 1800));
	}

	for ($i = 1; $i <= 60; $i++) {
		$add->execute(array(7, ($i % 2) ? 'done' : 'confirmed', 0, $now - $i * 86400, $now - $i * 86400 + 1800));
	}

	$add->execute(array(7, 'confirmed', 0, $now - 600, $now + 600));
	$add->execute(array(7, 'cancelled', 0, $now + 99 * 86400, $now + 99 * 86400 + 1800));
	$add->execute(array(7, 'held', $now + 600, $now + 98 * 86400, $now + 98 * 86400 + 1800));
	$add->execute(array(7, 'cancelled', $now - 60, $now + 97 * 86400, $now + 97 * 86400 + 1800));
	$add->execute(array(8, 'confirmed', 0, $now + 86400, $now + 88200));

	$rows = array();

	foreach (array('upcoming', 'past') as $part) {
		$rows[$part] = $db->query('SELECT bookings.* FROM bookings ' . pg_booking_customer_part_sql(7, $part, $now))->fetchAll(PDO::FETCH_ASSOC);
	}

	$ids = array_map('intval', array_column($rows['upcoming'], 'id'));
	sort($ids);
	pg_assert_same(array_merge(range(1, 70), array(131)), $ids, 'every booking to come, and the one under way');
	pg_assert_same(array_merge(array(132), range(71, 119)), array_map('intval', array_column($rows['past'], 'id')), 'of the others the newest fifty');

	$split = pg_booking_customer_split(array_merge($rows['upcoming'], $rows['past']), $now);
	pg_assert_same(array(71, 50), array(count($split['upcoming']), count($split['past'])), 'the two reads and the split agree');
}

function test_booking_manage_months()
{
	// 2026-11-20 12:00 in Istanbul (UTC+3).
	$now = (new DateTime('2026-11-20 12:00:00', new DateTimeZone('Europe/Istanbul')))->getTimestamp();

	pg_assert_same(array('2026-11', '2026-12', '2027-01'), pg_booking_manage_months($now, 60, 'Europe/Istanbul'));
	pg_assert_same(array('2026-11'), pg_booking_manage_months($now, 5, 'Europe/Istanbul'));
	$end = (new DateTime('2026-11-30 12:00:00', new DateTimeZone('Europe/Istanbul')))->getTimestamp();
	pg_assert_same(array('2026-11', '2026-12'), pg_booking_manage_months($end, 1, 'Europe/Istanbul'), 'a horizon over the month end');
	pg_assert_same(25, count(pg_booking_manage_months($now, 730, 'Europe/Istanbul')), 'two years: 25 months at most');
}

// "Move to another time" opens at the month the booking is in: opened in
// December, the link of a January booking said "No free times this month."
function test_booking_manage_opens_at_the_bookings_month()
{
	$at = function ($time) {
		return (new DateTime($time, new DateTimeZone('Europe/Istanbul')))->getTimestamp();
	};
	$months = array('2026-12', '2027-01', '2027-02');

	pg_assert_same('2027-01', pg_booking_manage_month(null, $months, $at('2027-01-05 10:00:00'), 'Europe/Istanbul'), 'the booking\'s month');
	pg_assert_same('2026-12', pg_booking_manage_month(null, $months, $at('2026-12-31 23:30:00'), 'Europe/Istanbul'), 'this month\'s booking');
	pg_assert_same('2027-01', pg_booking_manage_month(null, $months, $at('2027-01-01 00:30:00'), 'Europe/Istanbul'), 'the month in the site\'s zone, December still in UTC');
	pg_assert_same('2027-02', pg_booking_manage_month('2027-02', $months, $at('2027-01-05 10:00:00'), 'Europe/Istanbul'), 'the month the customer chose');
	pg_assert_same('2027-01', pg_booking_manage_month('2027-09', $months, $at('2027-01-05 10:00:00'), 'Europe/Istanbul'), 'a month the calendar does not show');
	pg_assert_same('2027-01', pg_booking_manage_month(array('2027-02'), $months, $at('2027-01-05 10:00:00'), 'Europe/Istanbul'), 'no text');
	pg_assert_same('2026-12', pg_booking_manage_month(null, $months, $at('2027-06-05 10:00:00'), 'Europe/Istanbul'), 'a booking past the horizon');

	pg_assert_contains("pg_booking_manage_month(\$_GET['m'] ?? null, \$bm_months, (int) \$bm_row['start_at'], \$bm_policy['zone'])",
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php'), 'the page asks it');
}

// Times are shown in the site's zone with the zone named (bookings
// decisions): the booking's facts and the move's times say which zone.
function test_booking_manage_page_names_the_zone()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("lang('Time zone') => \$bm_times['zone']", $page, 'the facts name the zone');
	pg_assert_contains("str_replace('{zone}', \$bm_times['zone'], lang('Times are in {zone}.'))", $page, 'the move times name the zone');
}

// A move offers other times only: the booking's own start, free once its own
// range is taken out of the busy ones, moved nothing yet sent the
// "rescheduled" mail, text and event.
function test_booking_manage_move_leaves_out_the_own_start()
{
	pg_assert_same(array(100, 300), pg_booking_manage_other_starts(array(100, 200, 300), 200));
	pg_assert_same(array(100, 300), pg_booking_manage_other_starts(array(100, 300), '200'), 'not among them: unchanged');
	pg_assert_same(array(), pg_booking_manage_other_starts(array(200), 200), 'only the own start: none');

	$reflection = new ReflectionFunction('pg_booking_manage_times');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains('pg_booking_manage_other_starts(', $source, 'the offered and the accepted times leave it out');
}

function test_booking_without_range()
{
	$ranges = array(array(100, 200), array(300, 400), array(300, 400));

	pg_assert_same(array(array(100, 200), array(300, 400)), pg_booking_without_range($ranges, 300, 400), 'only the first equal range goes');
	pg_assert_same($ranges, pg_booking_without_range($ranges, 300, 401), 'nothing equal: unchanged');
	pg_assert_same(array(), pg_booking_without_range(array(), 1, 2));
}

// A request whose deposit awaits a refund (paid after its hold ran out, the
// time taken meanwhile) is not cancelled by the customer: the cancel would
// turn the badge into "Deposit paid" and the owed refund would leave the
// agenda. A move keeps the request and its paid deposit, so it stays.
function test_booking_manage_rights_refund_owed_no_cancel()
{
	$now = 1800000000;
	$policy = array('cancel_hours' => 1, 'reschedule' => true);
	$booking = array('status' => 'requested', 'start_at' => $now + 86400, 'order_id' => 42, 'paid_at' => $now - 600);

	$rights = pg_booking_manage_rights($booking, $policy, $now);
	pg_assert_same(false, $rights['cancel'], 'no cancel while the refund is owed');
	pg_assert_same(true, $rights['refund']);
	pg_assert_same(true, $rights['reschedule'], 'the move books a time and keeps the request');

	$unpaid = pg_booking_manage_rights(array('paid_at' => 0) + $booking, $policy, $now);
	pg_assert_same(true, $unpaid['cancel'], 'an unpaid deposit: cancel as before');
	pg_assert_same(false, $unpaid['refund']);

	$confirmed = pg_booking_manage_rights(array('status' => 'confirmed') + $booking, $policy, $now);
	pg_assert_same(true, $confirmed['cancel'], 'a confirmed booking with its deposit paid: cancel as before');
	pg_assert_same(false, $confirmed['refund']);

	pg_assert_same(false, pg_booking_manage_rights(array('status' => 'requested', 'start_at' => $now + 86400), $policy, $now)['refund'], 'no deposit order');
	pg_assert_same('Our team will get in touch with you about your deposit.', pg_booking_manage_refund_text());
}

// A cancel posted anyway is refused with the same sentence, and the UPDATE
// itself leaves a refund-owed request alone.
function test_booking_manage_posted_cancel_refused_while_refund_owed()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');
	$refused = strpos($page, "if ((\$bm_action === 'cancel') && \$bm_rights['refund'])");
	$cancel = strpos($page, "pg_booking_manage_cancel(\$bm_row, \$bm_now)");
	pg_assert_same(true, ($refused !== false) && ($cancel !== false) && ($refused < $cancel), 'the refusal comes before the cancel');
	pg_assert_contains("\$bm_error = pg_booking_manage_refund_text();", $page);

	$reflection = new ReflectionFunction('pg_booking_manage_cancel');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains("AND NOT (status = 'requested' AND order_id > 0 AND paid_at > 0)", $source, 'the write refuses it too');
}

// "With" is the flow box's second value in Turkish: the page names the
// staff member by the label the mails and the link page use.
function test_booking_manage_page_labels_the_staff_member()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("lang('Staff member') => (string) \$bm_row['staff_name']", $page);
	pg_assert_false(strpos($page, "lang('With')") !== false);
}

// Choosing a Saturday needs the weekday beside the date, on the booking and
// on each free day of a move.
function test_booking_manage_page_names_the_weekday()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("lang(\$bm_free->format('D')) . ' ' . \$bm_free->format(\$bm_context['date_code'])", $page, 'a free day');
	pg_assert_contains("->format('l')) . ' ' . \$bm_times['date']", $page, 'the booking itself');
}

// A customer who paid a deposit reads that a cancel does not give it back,
// in the question and after it.
function test_booking_manage_cancel_speaks_of_the_paid_deposit()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("(pg_booking_deposit_view(\$bm_row)['state'] === 'paid')", $page, 'only for a paid deposit');
	pg_assert_contains("lang('The time will be given to someone else.')) . '</p>' . \$bm_money", $page, 'the question');
	pg_assert_contains("(int) \$bm_row['updated_at']))) . '</div>' . \$bm_money", $page, 'the answer');
	pg_assert_contains("\$bm_money = \$bm_paid_deposit . \$bm_order_text . (((\$bm_paid_deposit !== '') || \$bm_order_stays) ? \$bm_reach : '');", $page, 'the paid deposit, the order and whom to ask');
}

// On paper the page is the booking: the calendar button, the move and the
// cancel leave with their headings and their room, not their buttons alone.
function test_booking_manage_prints_the_booking_alone()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("'<p class=\"mb-12 pg-print-none\"><a class=\"btn", $page, 'Add to calendar');
	pg_assert_contains("'<section class=\"pg-print-none\"><h2 class=\"h6 mb-5\">' . h(lang('Move to another time'))", $page, 'the move, its month and its days');
	pg_assert_contains("'<details class=\"pg-print-none\">", $page, 'the cancel');
	pg_assert_contains("'<dl class=\"mb-12\">'", $page, 'the facts are printed');

	$move = strpos($page, 'if ($bm_engine !== null) {');
	pg_assert_true(strpos($page, "\$bm_content .= '</section>';", (int) $move) < strpos($page, "if (\$bm_rights['cancel']) {", (int) $move), 'closed before the cancel');
}

// The shop hands a booking over while its customer sends a move: the row the
// customer's page read names the member before, whose free times were checked.
function test_booking_manage_move_after_a_hand_over_is_refused()
{
	$source = str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_errno(db::$con)'), array('$GLOBALS["affected"]', '0'), pg_test_function_source('pg_booking_manage_move'))
		. "\n" . pg_test_function_source('pg_booking_insert_answer') . "\n" . pg_test_function_source('pg_booking_end_at');

	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		class db { public static $con; }
		$GLOBALS["stored"] = array("id" => 5, "staff_id" => 3, "status" => "confirmed", "start_at" => 1800000000);
		$GLOBALS["told"] = 0;
		function pg_booking_staff_lock($id) { return true; }
		function pg_booking_staff_unlock($id) {}
		function pg_booking_clear_expired_hold() {}
		function pg_booking_rows_near() { return array(); }
		function pg_booking_busy_from_rows() { return array(); }
		function pg_booking_overlaps() { return false; }
		function pg_booking_takes_resources() { return false; }
		function pg_booking_ready() { return false; }
		function pg_schema_has() { return false; }
		function pg_booking_changed() { $GLOBALS["told"]++; }
		function pg_booking_staff_bell() {}
		function db_q($sql, $values) {
			list($set, $where) = explode("WHERE", $sql);
			preg_match_all("/(\\w+) = \\?/", $where, $asked);
			$given = array_combine($asked[1], array_slice($values, substr_count($set, "?")));
			$GLOBALS["affected"] = 1;
			foreach ($given as $column => $value) {
				if ((string) $GLOBALS["stored"][$column] !== (string) $value) {
					$GLOBALS["affected"] = 0;
				}
			}
			return true;
		}
		' . $source . '
		$row = array("service_id" => 1) + $GLOBALS["stored"];
		$out = array(pg_booking_manage_move($row, array("length_minutes" => 60), 1800090000, 1799991000), $GLOBALS["told"]);
		$GLOBALS["stored"]["staff_id"] = 4;
		$out[] = pg_booking_manage_move($row, array("length_minutes" => 60), 1800090000, 1799991000);
		$out[] = $GLOBALS["told"];
		echo json_encode($out);');

	pg_assert_same(array('ok', 1, 'changed', 1), $out, 'the member it was handed to was never asked');
}
