<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the link of a booking (includes/fn/bookings.php): the one the
 * customer got first opens the booking after every way of moving it, until
 * its end as it stands now, and none once it went to another customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs steps on one booking kept in memory: db_q() applies the UPDATE it is
// given to the row, so what a write leaves of the link is what is tried.
// opens() is what the manage page asks, link() what a message sends now.
function booking_link_lasts_test_run($steps)
{
	$source = '';

	foreach (array('pg_booking_confirm', 'pg_booking_manage_move', 'pg_booking_move_write', 'pg_booking_agenda_status_write', 'pg_booking_agenda_write_errno', 'pg_booking_manage_find', 'pg_booking_manage_ended') as $name) {
		$source .= str_replace('mysqli_affected_rows(db::$con)', '1', str_replace('mysqli_errno(db::$con)', '0', pg_test_function_source($name))) . "\n";
	}

	foreach (array('pg_booking_manage_origin', 'pg_booking_manage_stored', 'pg_booking_manage_token', 'pg_booking_manage_token_valid', 'pg_booking_manage_token_ended',
		'pg_booking_manage_give', 'pg_booking_staff_lock', 'pg_booking_staff_unlock', 'pg_booking_customer_replaced', 'pg_booking_customer', 'pg_booking_insert_answer', 'pg_booking_move_lock_order',
		'pg_booking_names_differ', 'pg_booking_manage_url', 'pg_booking_end_at', 'pg_booking_agenda_status_sets', 'pg_booking_rest_can_be_freed', 'pg_phone_search_national', 'pg_phone_search_digits', 'pg_sms_number_separators', 'pg_sms_utf8_char', 'pg_email_one_spelling') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		class db { public static $con; }
		function pg_schema_has() { return false; }
		function pg_booking_ready() { return true; }
		function pg_booking_takes_resources() { return false; }
		$GLOBALS["key"] = "the site key";
		$GLOBALS["row"] = array("id" => 5, "service_id" => 1, "staff_id" => 3, "user_id" => 9, "name" => "Ann Lee", "email" => "ann@example.com", "phone" => "",
			"notes" => "", "start_at" => 1800000000, "end_at" => 1800003600, "status" => "held", "hold_until" => 1799990600, "manage_token" => "", "created_at" => 1799990000, "updated_at" => 0);
		$GLOBALS["withdrawn"] = array();
		function pg_encryption_key_own() { return $GLOBALS["key"]; }
		function pg_booking_key() { return $GLOBALS["key"]; }
		function pg_booking_message_row($id) { return $GLOBALS["row"]; }
		function pg_booking_lock_name($id) { return "l" . $id; }
		function pg_booking_clear_expired_hold($staff, $start, $now) {}
		function pg_booking_rows_near() { return array(); }
		function pg_booking_busy_from_rows($rows, $now) { return array(); }
		function pg_booking_overlaps($start, $service, $busy) { return false; }
		function pg_booking_changed($id, $event) { return true; }
		function pg_booking_staff_bell($id, $event) {}
		function pg_booking_messages_withdraw($id, $event) { $GLOBALS["withdrawn"][] = $event; }
		function pg_transliterate_to_ascii($text) { return $text; }
		function pg_tr_script_url($url) { return $url; }
		function e($text) { return addslashes($text); }
		function db_value($sql) { return (strpos($sql, "_LOCK(") !== false) ? 1 : $GLOBALS["row"]["end_at"]; }
		function db_item($sql) { return $GLOBALS["row"]; }
		function db_q($sql, $values) {
			preg_match("/SET(.*?)WHERE/s", $sql, $sets);
			foreach (explode(",", $sets[1]) as $set) {
				list($column, $value) = array_map("trim", explode("=", $set));
				$GLOBALS["row"][$column] = ($value === "?") ? array_shift($values) : trim($value, "\x27");
			}
			return true;
		}
		require PG_FUNCTIONS_DIR . "/includes/fn/contact_of_person.php";
		' . $source . '
		function opens($token, $now = 1799991000) { return pg_booking_manage_find(5, $token, $now) !== null; }
		function link_now() { return substr(strrchr(pg_booking_manage_url(5, $GLOBALS["row"]["manage_token"]), "="), 1); }
		function edit($changes) { return pg_booking_agenda_status_write($GLOBALS["row"], "confirmed", pg_booking_customer($changes + $GLOBALS["row"]), 1799991000); }
		$service = array("id" => 1, "length_minutes" => 60);
		$first = pg_booking_confirm(pg_booking_customer($GLOBALS["row"]) + array("id" => 5), "confirmed", 1799990100)["token"];
		$out = array(opens($first), $first === link_now());
		' . $steps . '
		echo json_encode($out);');
}

function test_booking_link_outlives_a_move_by_the_customer()
{
	$out = booking_link_lasts_test_run('
		$out[] = pg_booking_manage_move($GLOBALS["row"], $service, 1800090000, 1799991000);
		$out[] = array($GLOBALS["row"]["start_at"], $GLOBALS["row"]["end_at"]);
		$out[] = opens($first);
		$out[] = link_now() === $first;
		$out[] = array(opens($first, 1800003601), opens($first, 1800093600), opens($first, 1800093601), pg_booking_manage_ended(5, $first, 1800093601));');

	pg_assert_same(array(true, true, 'ok', array(1800090000, 1800093600), true, true, array(true, true, false, true)), $out,
		'the first link opens the moved booking until its end as it stands now, and every later message carries the same one');
}

// Edit Booking, the Site API, the assistants and the Workspace all move
// through pg_booking_move(), whose write this is.
function test_booking_link_outlives_a_move_by_the_shop()
{
	$out = booking_link_lasts_test_run('
		$out[] = pg_booking_move_write($GLOBALS["row"], $service, 4, 1800090000, 1799991000);
		$out[] = array($GLOBALS["row"]["staff_id"], $GLOBALS["row"]["start_at"], opens($first), link_now() === $first);
		pg_booking_move_write($GLOBALS["row"], $service, 3, 1799995000, 1799991000);
		$out[] = array($GLOBALS["row"]["end_at"], opens($first, 1799998600), opens($first, 1799998601));');

	pg_assert_same(array(true, true, 'ok', array(4, 1800090000, true, true), array(1799998600, true, false)), $out, 'another member and day, then an earlier time');

	foreach (array('includes/api/resources/bookings.php', 'includes/workspace/change_booking_move.php', 'edit_booking.php') as $file) {
		if (is_file(PG_FUNCTIONS_DIR . '/' . $file)) {
			pg_assert_contains('pg_booking_move(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
		}
	}

	foreach (array('pg_booking_manage_move', 'pg_booking_move_write') as $name) {
		pg_assert_false(strpos(pg_test_function_source($name), 'manage_token') !== false, $name . ' leaves the link alone');
	}
}

// The links of the mails sent before: their token's sha256 is what is stored.
function test_booking_link_of_an_older_mail_goes_on()
{
	$out = booking_link_lasts_test_run('
		$old = hash_hmac("sha256", "booking-manage:5:1800003600", "the site key");
		$GLOBALS["row"]["manage_token"] = hash("sha256", $old);
		$out[] = array(opens($old), opens($first));
		pg_booking_move_write($GLOBALS["row"], $service, 3, 1800090000, 1799991000);
		$out[] = array(opens($old), opens(link_now()), link_now() !== $old);');

	pg_assert_same(array(true, true, array(true, false), array(true, true, true)), $out, 'beside the link the next mail carries');
}

function test_booking_link_changes_with_the_customer()
{
	$out = booking_link_lasts_test_run('
		edit(array("notes" => "x"));
		edit(array("name" => "Ann Mary Lee"));
		$out[] = array(opens($first), $GLOBALS["row"]["user_id"], $GLOBALS["withdrawn"]);
		edit(array("name" => "Ann Lee", "email" => "ann@new.example.com"));
		$out[] = array(opens($first), link_now() === $first, $GLOBALS["row"]["user_id"]);
		edit(array("name" => "Bob Stone", "email" => "bob@example.com"));
		$out[] = array(opens($first), pg_booking_manage_ended(5, $first, 1800003601), opens(link_now()), (int) $GLOBALS["row"]["user_id"], $GLOBALS["withdrawn"]);
		$GLOBALS["row"]["manage_token"] = "";
		$out[] = array(opens($first), pg_booking_manage_url(5, ""));');

	pg_assert_same(array(true, true,
		array(true, 9, array()),
		array(true, true, 9),
		array(false, false, true, 0, array('cancelled')),
		array(false, ''),
	), $out, 'one person written otherwise or with a new address keeps it; another one has a link of their own; no hash, no link');
}

function test_booking_customer_replaced()
{
	$ann = array('name' => 'Ann Lee', 'email' => 'ann@example.com', 'phone' => '+44 20 7946 0000');
	$cases = array(
		array(false, $ann, $ann, 'nothing changed'),
		array(false, $ann, array('email' => 'ANN@example.com', 'name' => 'Tom Lee') + $ann, 'the mailbox that has the link is kept'),
		array(false, $ann, array('email' => 'a.lee@example.org', 'phone' => '') + $ann, 'the same person elsewhere'),
		array(true, $ann, array('name' => 'Tom Fox', 'email' => 'tom@example.com') + $ann, 'another person, a shared number'),
		array(true, $ann, array('name' => 'Tom Fox', 'email' => '') + $ann, 'another person without an address'),
		array(false, array('email' => '') + $ann, array('name' => 'Tom Fox', 'email' => '') + $ann, 'a link sent by text to a number that is kept'),
		array(true, array('email' => '') + $ann, array('name' => 'Tom Fox', 'email' => '', 'phone' => '+1 415 555 0100'), 'another person and number'),
		array(true, array('name' => '') + $ann, array('name' => '', 'email' => 'tom@example.com', 'phone' => ''), 'no name to go by'),
		array(false, array('name' => '', 'email' => '', 'phone' => ''), $ann, 'details filled in for the first time'),
	);

	// An address kept from before there was one spelling is the same address.
	if (pg_email_idn_ready()) {
		$cases[] = array(false, array('email' => 'ann@例え.jp') + $ann, array('name' => 'Tom Fox', 'email' => 'ann@xn--r8jz45g.jp', 'phone' => ''), 'the same mailbox in its other spelling');
	}

	foreach ($cases as $case) {
		pg_assert_same($case[0], pg_booking_customer_replaced($case[1], $case[2]), $case[3]);
	}
}

// The link lives through a move, so a page opened before one must not act on
// the time it never showed.
function test_booking_page_of_an_earlier_time_changes_nothing()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_manage.php');
	$seen = strpos($page, "isset(\$_POST['at'])");

	pg_assert_true(($seen !== false) && ($seen < strpos($page, 'pg_booking_manage_cancel(')), 'asked before the cancel and the move');
	pg_assert_contains('name="at" value="\' . (int) $bm_row[\'start_at\']', $page);
	pg_assert_false(strpos($page, 'the booking was moved and a newer') !== false, 'a move is no reason for a dead link');
}
