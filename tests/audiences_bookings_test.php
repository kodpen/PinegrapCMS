<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact group rules about bookings (includes/fn/audiences.php,
 * family "bookings"): which bookings are a visit, whose contact a booking is,
 * who "not in the last days" and "no" take, when such a rule rests, and the
 * rule editor's service picker (assets/js/pg_audience_editor.js).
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

define('AUDIENCES_BOOKINGS_TEST_NOW', 1800000000);

// Contacts: 1 came 200 days ago for service 1; 2 is a second contact with the
// same address; 3 came 10 days ago for service 2 and has a booking ahead;
// 4 only cancelled, held, requested and missed; 5 has no address and booked
// from an account; 6 never booked; 7 is the contact of an account that booked
// for contact 6's address; 8 sits in the chair now.
function _audiences_bookings_rows()
{
	$day = 86400;
	$now = AUDIENCES_BOOKINGS_TEST_NOW;

	return array(
		// service, user, email, start, end, status
		array(1, 0, 'Ayse@Firma.test', $now - 200 * $day, $now - 200 * $day + 1800, 'done'),
		array(2, 0, 'can@firma.test', $now - 10 * $day, $now - 10 * $day + 1800, 'confirmed'),
		array(1, 0, 'can@firma.test', $now + 5 * $day, $now + 5 * $day + 1800, 'requested'),
		array(1, 0, 'deniz@firma.test', $now - 20 * $day, $now - 20 * $day + 1800, 'no_show'),
		array(1, 0, 'deniz@firma.test', $now - 21 * $day, $now - 21 * $day + 1800, 'cancelled'),
		array(1, 0, 'deniz@firma.test', $now - 22 * $day, $now - 22 * $day + 1800, 'held'),
		array(1, 0, 'deniz@firma.test', $now - 23 * $day, $now - 23 * $day + 1800, 'requested'),
		array(1, 0, 'deniz@firma.test', $now + 3 * $day, $now + 3 * $day + 1800, 'held'),
		array(1, 0, 'deniz@firma.test', $now + 4 * $day, $now + 4 * $day + 1800, 'cancelled'),
		array(1, 50, '', $now - 30 * $day, $now - 30 * $day + 1800, 'done'),
		array(3, 70, 'elif@firma.test', $now - 400 * $day, $now - 400 * $day + 1800, 'done'),
		array(1, 0, 'chair@firma.test', $now - 600, $now + 1200, 'confirmed'),
		// Without an address and an account: taken by phone, see the last test.
		array(1, 0, '', $now - 5 * $day, $now - 5 * $day + 1800, 'done'),
	);
}

function _audiences_bookings_ids(array $conditions, $enabled = 1, $match = 'all', $rows = null)
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT COLLATE NOCASE, business_country TEXT, home_country TEXT)');
	$db->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_contact INT)');
	$db->exec('CREATE TABLE booking_services (id INTEGER PRIMARY KEY, enabled INT)');
	$db->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, service_id INT, user_id INT, email TEXT COLLATE NOCASE, start_at INT, end_at INT, status TEXT)');
	$db->exec("INSERT INTO contacts (id, email_address, business_country) VALUES (1, 'ayse@firma.test', ''), (2, 'ayse@firma.test', ''), (3, 'can@firma.test', ''), (4, 'deniz@firma.test', ''), (5, NULL, 'DE'), (6, 'elif@firma.test', ''), (7, 'anne@firma.test', ''), (8, 'chair@firma.test', ''), (9, '', 'DE')");
	$db->exec('INSERT INTO user VALUES (50, 5), (70, 7), (80, NULL)');
	$db->exec('INSERT INTO booking_services VALUES (1, ' . (int) $enabled . '), (2, 0), (3, 0)');
	$insert = $db->prepare('INSERT INTO bookings (service_id, user_id, email, start_at, end_at, status) VALUES (?, ?, ?, ?, ?, ?)');

	foreach (($rows === null) ? _audiences_bookings_rows() : $rows as $row) {
		$insert->execute($row);
	}

	$query = pg_audience_sql(array('match' => $match, 'conditions' => $conditions), AUDIENCES_BOOKINGS_TEST_NOW);
	$result = $db->query(str_replace('AS BINARY)', 'AS BLOB)', pg_db_bind($query['sql'], $query['params'], 'addslashes')) . ' ORDER BY contacts.id');
	pg_assert_true($result !== false, 'runs: ' . $query['sql']);

	return $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : array();
}

function test_audiences_bookings_last_visit()
{
	$last = function ($op, $days, $service = null) {
		return _audiences_bookings_ids(array(array('key' => 'booking_visited', 'op' => $op, 'value' => $days) + (($service === null) ? array() : array('service' => $service))));
	};

	pg_assert_same(array(3, 5), $last('within', 180), 'a confirmed or done booking that is over; by address, or by the account when there is none');
	pg_assert_same(array(1, 2, 4, 6, 7, 8, 9), $last('not_within', 180), 'the rest, those who never came included, as "Last order"');
	pg_assert_same(array(1, 2, 3, 5), $last('within', 201), 'each contact of the address came');
	pg_assert_same(array(5), $last('within', 180, 1), 'for one service');
	pg_assert_same(array(1, 2, 3, 4, 6, 7, 8, 9), $last('not_within', 180, 1), 'came for another service only');
	pg_assert_same(array(1, 2, 3, 5, 6), $last('within', 500), 'a booking whose address has a contact is that contact\'s, not the account\'s');
}

function test_audiences_bookings_days_count_from_the_end()
{
	$now = AUDIENCES_BOOKINGS_TEST_NOW;
	$rows = array(array(1, 0, 'can@firma.test', $now - 30 * 86400 - 1800, $now - 30 * 86400, 'done'));
	$within = function ($rows) {
		return _audiences_bookings_ids(array(array('key' => 'booking_visited', 'op' => 'within', 'value' => 30)), 1, 'all', $rows);
	};

	pg_assert_same(array(3), $within($rows), 'began earlier, ended just inside the days');
	$rows[0][4] -= 1;
	pg_assert_same(array(), $within($rows), 'ended a second earlier');
}

function test_audiences_bookings_service_ahead_and_missed()
{
	$ids = function ($key, $op, $value = null) {
		return _audiences_bookings_ids(array(array('key' => $key, 'op' => $op) + (($value === null) ? array() : array('value' => $value))));
	};

	pg_assert_same(array(1, 2, 5), $ids('booking_service', 'yes', 1), 'came for the service, whenever; the one in the chair is not done');
	pg_assert_same(array(3, 4, 6, 7, 8, 9), $ids('booking_service', 'no', 1));
	pg_assert_same(array(3), $ids('booking_service', 'yes', 2), 'a service that is switched off keeps its past');
	pg_assert_same(array(), $ids('booking_service', 'yes', 99), 'a service nobody came for');

	pg_assert_same(array(3, 8), $ids('booking_ahead', 'yes'), 'requested or confirmed and not over; no hold, nothing cancelled');
	pg_assert_same(array(1, 2, 4, 5, 6, 7, 9), $ids('booking_ahead', 'no'));

	pg_assert_same(array(4), $ids('booking_missed', 'within', 30));
	pg_assert_same(array(1, 2, 3, 5, 6, 7, 8, 9), $ids('booking_missed', 'not_within', 30));
	pg_assert_same(array(), $ids('booking_missed', 'within', 10), 'missed longer ago');
}

function test_audiences_bookings_recall_group()
{
	$recall = array(
		array('key' => 'booking_service', 'op' => 'yes', 'value' => 1),
		array('key' => 'booking_visited', 'op' => 'not_within', 'value' => 180, 'service' => 1),
		array('key' => 'booking_ahead', 'op' => 'no'),
	);

	pg_assert_same(array(1, 2), _audiences_bookings_ids($recall), 'came for the check-up more than 180 days ago, nothing booked since');

	$now = AUDIENCES_BOOKINGS_TEST_NOW;
	$again = array_merge(_audiences_bookings_rows(), array(array(2, 0, 'ayse@firma.test', $now - 60, $now + 600, 'done')));
	pg_assert_same(array(), _audiences_bookings_ids($recall, 1, 'all', $again), 'marked done before its end: not asked back while leaving');
}

function test_audiences_bookings_none_yet()
{
	$ids = function ($key, $op, $value = null) {
		return _audiences_bookings_ids(array(array('key' => $key, 'op' => $op) + (($value === null) ? array() : array('value' => $value))), 1, 'all', array());
	};
	$all = array(1, 2, 3, 4, 5, 6, 7, 8, 9);

	pg_assert_same(array(), $ids('booking_visited', 'within', 30));
	pg_assert_same($all, $ids('booking_visited', 'not_within', 30));
	pg_assert_same(array(), $ids('booking_service', 'yes', 1));
	pg_assert_same($all, $ids('booking_service', 'no', 1));
	pg_assert_same($all, $ids('booking_ahead', 'no'));
	pg_assert_same($all, $ids('booking_missed', 'not_within', 30));
}

function test_audiences_bookings_services_off_change_no_group()
{
	$conditions = array(
		array('key' => 'booking_visited', 'op' => 'within', 'value' => 180),
		array('key' => 'booking_visited', 'op' => 'not_within', 'value' => 180),
		array('key' => 'booking_service', 'op' => 'yes', 'value' => 1),
		array('key' => 'booking_service', 'op' => 'no', 'value' => 1),
		array('key' => 'booking_ahead', 'op' => 'yes'),
		array('key' => 'booking_ahead', 'op' => 'no'),
		array('key' => 'booking_missed', 'op' => 'within', 'value' => 30),
		array('key' => 'booking_missed', 'op' => 'not_within', 'value' => 30),
	);

	foreach ($conditions as $condition) {
		$on = _audiences_bookings_ids(array($condition), 1);
		pg_assert_true($on !== array(), 'has members: ' . $condition['key'] . ' ' . $condition['op']);
		pg_assert_same($on, _audiences_bookings_ids(array($condition), 0), 'every service off: ' . $condition['key'] . ' ' . $condition['op']);
	}

	$now = AUDIENCES_BOOKINGS_TEST_NOW;
	$cancelled = array(array(1, 0, 'can@firma.test', $now - 86400, $now - 84600, 'cancelled'));
	$ahead = array(array('key' => 'booking_ahead', 'op' => 'no'));
	pg_assert_same(array(1, 2, 3, 4, 5, 6, 7, 8, 9), _audiences_bookings_ids($ahead, 0, 'all', $cancelled), 'a cancelled booking is a booking');
}

function test_audiences_bookings_rest_without_booking_and_service()
{
	$ids = function (array $condition) {
		return _audiences_bookings_ids(array($condition), 0, 'all', array());
	};

	foreach (array('within', 'not_within') as $op) {
		pg_assert_same(array(), $ids(array('key' => 'booking_visited', 'op' => $op, 'value' => 500)), 'visited ' . $op);
		pg_assert_same(array(), $ids(array('key' => 'booking_missed', 'op' => $op, 'value' => 500)), 'missed ' . $op);
	}

	foreach (array('yes', 'no') as $op) {
		pg_assert_same(array(), $ids(array('key' => 'booking_service', 'op' => $op, 'value' => 1)), 'service ' . $op);
		pg_assert_same(array(), $ids(array('key' => 'booking_ahead', 'op' => $op)), 'ahead ' . $op);
	}

	$germany = array('key' => 'country', 'op' => 'eq', 'value' => 'DE');
	pg_assert_same(array(5, 9), _audiences_bookings_ids(array($germany, array('key' => 'booking_ahead', 'op' => 'no')), 0, 'any', array()), 'another condition of an "any" group still counts');
}

function test_audiences_bookings_clean_keeps_the_service()
{
	$clean = function (array $condition) {
		return pg_audience_condition_clean(array('key' => 'booking_visited', 'op' => 'within', 'value' => 30) + $condition);
	};
	$any = array('key' => 'booking_visited', 'op' => 'within', 'value' => 30);

	pg_assert_same($any, $clean(array()), 'any service');
	pg_assert_same($any, $clean(array('service' => '')), 'an emptied box');
	pg_assert_same($any, $clean(array('service' => null)));
	pg_assert_same($any + array('service' => 4), $clean(array('service' => '4')));
	pg_assert_same(null, $clean(array('service' => 'haircut')), 'an unreadable service never becomes any service');
	pg_assert_same(null, $clean(array('service' => 0)));
	pg_assert_same('conditions[0]', pg_audience_rules_lost(array('conditions' => array($any + array('service' => 'haircut')))), 'the API names it');

	pg_assert_same('conditions[0]', pg_audience_rules_lost(array('conditions' => array(array('key' => 'booking_missed', 'op' => 'within', 'value' => 30, 'service' => 4)))), 'a service on a rule that takes none');
	pg_assert_same('', pg_audience_rules_lost(array('conditions' => array($any + array('service' => 4), $any))), 'a readable one is kept');

	$rules = array('conditions' => array($any + array('service' => 4), array('key' => 'booking_service', 'op' => 'no', 'value' => 7), $any));
	pg_assert_same(array(4, 7), pg_audience_rules_refs($rules)['booking_service'], 'both places name a service');
}

function test_audiences_bookings_offered_and_refused_while_resting()
{
	$keys = array('booking_visited', 'booking_service', 'booking_ahead', 'booking_missed');
	$marked = function ($on) {
		$out = array();

		foreach (pg_audience_editor_data(true, $on)['conditions'] as $condition) {
			if ($condition['bookings']) {
				$out[] = $condition['key'];
			}
		}

		return $out;
	};

	pg_assert_same($keys, $marked(false), 'no booking and no service');
	pg_assert_same(array(), $marked(true), 'a booking or a service');

	$posted = function (array $conditions) {
		return pg_audience_editor_posted(array('kind' => 'dynamic', 'rules' => json_encode(array('conditions' => $conditions))));
	};
	$ahead = array('key' => 'booking_ahead', 'op' => 'no');
	$stored = json_encode(array('conditions' => array($ahead)));

	pg_assert_same(1, count(pg_audience_save_refusals(4, $posted(array($ahead)), '', array(), true, false)), 'a new one');
	pg_assert_same(array(), pg_audience_save_refusals(4, $posted(array(array('op' => 'yes') + $ahead)), $stored, array(), true, false), 'a stored one may stay and change');
	pg_assert_same(array(), pg_audience_save_refusals(4, $posted(array($ahead)), '', array(), true, true), 'a booking or a service');

	pg_assert_true(pg_audience_bookings_idle($stored, false), 'the card says why nobody matches');
	pg_assert_false(pg_audience_bookings_idle($stored, true));
	pg_assert_false(pg_audience_bookings_idle('{"conditions":[{"key":"customer","op":"yes"}]}', false), 'no rule about bookings');

	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');
	pg_assert_true(strpos($card, 'pg_audience_bookings_idle(') !== false, 'the card asks');
}

// The editor in Node (audiences_shop_off_test_run()): a stored rule is posted
// back as it is, and a service picked or emptied goes in and out of it.
function test_audiences_bookings_editor_reads_the_service()
{
	require_once(__DIR__ . '/audiences_shop_off_test.php');

	$rules = array('match' => 'all', 'conditions' => array(
		array('key' => 'booking_visited', 'op' => 'not_within', 'value' => 180, 'service' => 4),
		array('key' => 'booking_service', 'op' => 'yes', 'value' => 7),
		array('key' => 'booking_ahead', 'op' => 'no'),
	));
	$log = audiences_shop_off_test_run($rules, true, '
log.push(JSON.parse(store.value));
choose(part(rows()[0], "op"), "within");
log.push(JSON.parse(store.value).conditions[0]);
choose(part(rows()[0], "service"), "");
log.push(JSON.parse(store.value).conditions[0]);
choose(part(rows()[0], "key"), "booking_missed");
log.push(part(rows()[0], "service") === undefined);
');

	if ($log === null) {
		return;
	}

	pg_assert_same($rules, $log[0], 'opened and not changed');
	pg_assert_same(array('key' => 'booking_visited', 'op' => 'within', 'value' => 180, 'service' => 4), $log[1], 'another operator keeps the service');
	pg_assert_same(array('key' => 'booking_visited', 'op' => 'within', 'value' => 180), $log[2], 'emptied: any service');
	pg_assert_true($log[3], 'a no-show is asked for no service');
}

// The rules against bookings taken by phone, with $others more customers of
// that kind; null when the helper cannot run here.
function _audiences_bookings_phone($others)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg(__DIR__ . '/helpers/audiences_bookings_phone_run.php') . ' ' . (int) $others . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the helper answers: ' . substr(implode("\n", $lines), 0, 600));

	return (is_array($answer) && !isset($answer['skipped'])) ? $answer : null;
}

function test_audiences_bookings_taken_by_phone_are_the_cards()
{
	$few = _audiences_bookings_phone(0);
	$many = _audiences_bookings_phone(40);

	if (($few === null) || ($many === null)) {
		pg_assert_true(true, 'SQLite is not here');

		return;
	}

	pg_assert_same(array(1), $few['rules']['visited']['yes'], 'the number and the whole name; not who shares one of them');
	pg_assert_same(array(1, 4), $few['rules']['service']['yes']);
	pg_assert_same(array(4), $few['rules']['ahead']['yes']);
	pg_assert_same(array(6), $few['rules']['missed']['yes']);

	foreach (array($few, $many) as $run) {
		foreach ($run['rules'] as $key => $rule) {
			pg_assert_same($rule['card'], $rule['yes'], $key . ': the contacts whose Bookings card shows one');
			pg_assert_same(array_values(array_diff($run['everybody'], $rule['card'])), $rule['no'], $key . ', the other side: the rest');
		}
	}

	pg_assert_same(1, $many['rules']['visited']['reads'], 'many numbers take one read of the contacts');
}
