<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the date a record carries to Fediverse followers when it comes
 * on the site later than it was sent (includes/fn/activitypub_outbox.php):
 * the moment it came on for one that opened by itself, its own date for a
 * planned, a back-dated and an imported one, and today's dates for what a
 * setting of the site brings on. The sweep runs here over a log, a settings
 * store and a record table kept in arrays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

define('AP_LATE_TEST_NOW', 1800000000);
define('AP_LATE_TEST_DAY', 86400);

/**
 * The sweep and the Article's reader in a namespace of their own, over
 * arrays in place of the tables.
 */
function ap_late_test_setup()
{
	if (!class_exists('PgTestApLate\Site', false)) {
		eval('namespace PgTestApLate;
			class Site { public static $records, $log, $text, $pages; }
			function pg_ap_site() { return array("base" => "https://blog.example/", "host" => "blog.example", "handle" => "news", "software_directory" => "pinegrap"); }
			function pg_ap_settings() { return array(); }
			function pg_ap_published($site, $settings, $only = array(), &$record_pages = array()) {
				$record_pages = Site::$pages;
				$out = array();
				foreach (Site::$records as $id => $r) {
					if ($r["open"] && isset(Site::$pages[$r["form"]])) {
						$out[\pg_ap_object_id($site, "r", $id)] = array("kind" => "r", "row" => array("id" => $id) + $r, "stamp" => $r["changed"], "record_page" => Site::$pages[$r["form"]]);
					}
				}
				return $out;
			}
			function pg_ap_record_fields($row, $record_page) {
				return array("id" => $row["id"], "url" => "https://blog.example/" . $row["id"], "title" => $row["title"] ?? "T", "description" => $row["description"] ?? "", "images" => array(),
					"published" => $row["own"] ?: $row["sent"], "dated" => (bool) $row["own"], "updated" => $row["changed"]);
			}
			function pg_ap_record_imported($id) { return !empty(Site::$records[$id]["imported"]); }
			function pg_ap_last_record_id() { return Site::$records ? max(array_keys(Site::$records)) : 0; }
			function pg_ap_first_create($object_id) {
				foreach (Site::$log as $row) {
					if (strpos($row["activity_id"], $object_id . "#create-") === 0) {
						return array("time" => $row["time"], "published" => $row["body"] ? strtotime($row["body"]["object"]["published"]) : null);
					}
				}
				return null;
			}
			function pg_config_text($name) { return Site::$text[$name] ?? ""; }
			function pg_config_text_save($name, $value) { Site::$text[$name] = $value; return true; }
			function db_items($sql) { return (strpos($sql, "ap_followers") !== false) ? array() : Site::$log; }
			function db_q($sql, $params) { Site::$log[] = array("activity_id" => $params[0], "body" => null, "time" => $params[1]); return true; }
			function pg_ap_queue($activity, $inboxes, $now, $logged) { Site::$log[] = array("activity_id" => $activity["id"], "body" => $activity, "time" => $now); return true; }
			' . pg_test_function_source('pg_ap_published_article')
			. pg_test_function_source('pg_ap_outbox_sweep'));
	}

	\PgTestApLate\Site::$records = array();
	\PgTestApLate\Site::$log = array();
	\PgTestApLate\Site::$text = array();
	\PgTestApLate\Site::$pages = array(5 => ap_late_test_page(5));
}

function ap_late_test_page($form, $filters = array())
{
	return array('page_id' => 90 + $form, 'page_name' => 'post', 'form_page_id' => $form, 'cfg' => array('filters' => $filters));
}

function ap_late_test_record($id, $sent, $open = true, $more = array())
{
	\PgTestApLate\Site::$records[$id] = $more + array('form' => 5, 'sent' => $sent, 'changed' => $sent, 'open' => $open, 'own' => 0);
}

function ap_late_test_open($id, $now)
{
	\PgTestApLate\Site::$records[$id]['open'] = true;
	\PgTestApLate\Site::$records[$id]['changed'] = $now;
}

/**
 * One sweep; what it sent as "type id" => published time (null for a Delete).
 */
function ap_late_test_sweep($now)
{
	$before = count(\PgTestApLate\Site::$log);
	\PgTestApLate\pg_ap_outbox_sweep($now);
	$out = array();

	foreach (array_slice(\PgTestApLate\Site::$log, $before) as $row) {
		if ($row['body']) {
			$object = $row['body']['object'];
			$out[$row['body']['type'] . ' ' . substr($object['id'], strpos($object['id'], '/r/') + 3)] = isset($object['published']) ? strtotime($object['published']) : null;
		}
	}

	return $out;
}

function test_ap_late_a_record_completed_weeks_later_is_dated_when_it_came_on()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	$sent = $now - 20 * AP_LATE_TEST_DAY;
	ap_late_test_record(1, $sent, false);
	pg_assert_same(array(), ap_late_test_sweep($now - 900), 'the first sweep');

	ap_late_test_open(1, $now - 60);
	pg_assert_same(array('Create 1' => $now), ap_late_test_sweep($now));

	// Changed a day later: the date of the first Create stays.
	\PgTestApLate\Site::$records[1]['changed'] = $now + AP_LATE_TEST_DAY;
	pg_assert_same(array('Update 1' => $now), ap_late_test_sweep($now + AP_LATE_TEST_DAY + 60));

	// The article's own address, and the list a server reads.
	$site = \PgTestApLate\pg_ap_site();
	$entry = \PgTestApLate\pg_ap_published($site, array())['https://blog.example/@news/r/1'];
	pg_assert_same(pg_ap_time($now), \PgTestApLate\pg_ap_published_article($site, 'https://blog.example/@news/r/1', $entry)['published']);
}

function test_ap_late_a_record_open_from_the_start_keeps_the_day_it_was_sent()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	ap_late_test_record(1, $now - AP_LATE_TEST_DAY);
	ap_late_test_sweep($now);
	ap_late_test_record(2, $now + 100);
	pg_assert_same(array('Create 2' => $now + 100), ap_late_test_sweep($now + 900));

	// The job stood still for two days: the row is new since the last look.
	ap_late_test_record(3, $now + 1000);
	pg_assert_same(array('Create 3' => $now + 1000), ap_late_test_sweep($now + 2 * AP_LATE_TEST_DAY));
}

function test_ap_late_a_row_made_now_with_an_old_date_keeps_it()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	ap_late_test_record(1, $now);
	ap_late_test_sweep($now);
	$old = $now - 900 * AP_LATE_TEST_DAY;

	for ($id = 2; $id <= 50; $id++) {
		ap_late_test_record($id, $old + $id, true, array('imported' => true));
	}

	// Twenty a sweep: those that wait keep their date too.
	$sent = array();

	for ($sweep = 1; $sweep <= 4; $sweep++) {
		$sent += ap_late_test_sweep($now + $sweep * 900);
	}

	pg_assert_same(49, count($sent));

	foreach ($sent as $name => $published) {
		pg_assert_same($old + (int) substr($name, 7), $published, $name);
	}

	// Imported, and let through by its page only later.
	ap_late_test_record(60, $old, false, array('imported' => true));
	ap_late_test_sweep($now + 5000);
	ap_late_test_open(60, $now + 6000);
	pg_assert_same(array('Create 60' => $old), ap_late_test_sweep($now + 6000));
}

function test_ap_late_a_date_of_its_own_is_kept()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	$own = $now - 3 * AP_LATE_TEST_DAY;
	ap_late_test_record(1, $now - 20 * AP_LATE_TEST_DAY, false, array('own' => $own));
	ap_late_test_sweep($now - 900);
	ap_late_test_open(1, $now);
	pg_assert_same(array('Create 1' => $own), ap_late_test_sweep($now));
}

function test_ap_late_a_chosen_form_does_not_come_out_as_written_today()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	$old = $now - 300 * AP_LATE_TEST_DAY;
	ap_late_test_record(1, $old);

	for ($id = 101; $id <= 130; $id++) {
		ap_late_test_record($id, $old + $id, true, array('form' => 6));
	}

	ap_late_test_record(131, $old, false, array('form' => 6));
	ap_late_test_sweep($now);

	// Chosen: twenty, then ten, each dated the day it was sent. One that
	// is completed while they wait is dated when it came on.
	\PgTestApLate\Site::$pages[6] = ap_late_test_page(6);
	$first = ap_late_test_sweep($now + 900);
	ap_late_test_open(131, $now + 1000);
	$second = ap_late_test_sweep($now + 1800);
	pg_assert_same(20, count($first));
	pg_assert_same(11, count($second));
	pg_assert_same($now + 1800, $second['Create 131']);
	unset($second['Create 131']);

	foreach ($first + $second as $name => $published) {
		pg_assert_same($old + (int) substr($name, 7), $published, $name);
	}

	// Taken off and chosen again: new addresses, the same dates.
	unset(\PgTestApLate\Site::$pages[6]);
	ap_late_test_sweep($now + 2700);
	ap_late_test_sweep($now + 3600);
	\PgTestApLate\Site::$pages[6] = ap_late_test_page(6);
	$again = ap_late_test_sweep($now + 4500) + ap_late_test_sweep($now + 5400);
	pg_assert_same(31, count($again));
	pg_assert_same($old + 101, $again['Create 101/2']);
	pg_assert_same($old + 130, $again['Create 130/2']);

	// One of them taken off and put back alone: the moment it was put back.
	\PgTestApLate\Site::$records[101]['open'] = false;
	ap_late_test_sweep($now + 6300);
	ap_late_test_open(101, $now + 7000);
	pg_assert_same(array('Create 101/3' => $now + 7200), ap_late_test_sweep($now + 7200));
}

function test_ap_late_a_changed_record_page_brings_its_records_on_with_their_dates()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	$old = $now - 300 * AP_LATE_TEST_DAY;
	\PgTestApLate\Site::$pages[5] = ap_late_test_page(5, array(array('field' => 'status', 'value' => 'Approved')));
	ap_late_test_record(1, $old, false);
	ap_late_test_sweep($now);

	\PgTestApLate\Site::$pages[5] = ap_late_test_page(5, array());
	\PgTestApLate\Site::$records[1]['open'] = true;
	pg_assert_same(array('Create 1' => $old), ap_late_test_sweep($now + 900));
}

// A site whose first sweep ran before anything was remembered.
function test_ap_late_nothing_remembered_yet_keeps_the_dates()
{
	ap_late_test_setup();
	$now = AP_LATE_TEST_NOW;
	ap_late_test_record(1, $now - 50 * AP_LATE_TEST_DAY);
	ap_late_test_record(2, $now - 50 * AP_LATE_TEST_DAY, false);
	\PgTestApLate\Site::$text['ap_outbox_since'] = '1700000000';
	pg_assert_same(array('Create 1' => $now - 50 * AP_LATE_TEST_DAY), ap_late_test_sweep($now));
	ap_late_test_open(2, $now + 900);
	pg_assert_same(array('Create 2' => $now + 900), ap_late_test_sweep($now + 900));
}

function test_ap_late_the_date_is_decided_in_one_place()
{
	pg_assert_same(100, pg_ap_record_date(100, false, null, false, false, 900), 'open from the start');
	pg_assert_same(900, pg_ap_record_date(100, false, null, true, false, 900), 'opened later');
	pg_assert_same(100, pg_ap_record_date(100, true, null, true, false, 900), 'a date of its own');
	pg_assert_same(900, pg_ap_record_date(100, true, null, true, true, 900), 'put back alone');
	pg_assert_same(100, pg_ap_record_date(100, false, null, false, true, 900), 'put back with its form');
	pg_assert_same(500, pg_ap_record_date(100, true, 500, false, true, 900), 'sent before: its first Create');
}

function test_ap_late_a_date_field_says_whether_the_date_is_its_own()
{
	$live = array('field' => 'publish_date', 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date and time');
	$zone = date_default_timezone_get();

	foreach (array('Europe/London', 'America/Los_Angeles', 'Asia/Tokyo') as $name) {
		date_default_timezone_set($name);
		$sent = strtotime('2026-12-10 15:00:00');

		foreach (array(
			'2026-12-20 09:00' => strtotime('2026-12-20 09:00:00'),
			'2026-12-10 18:00' => strtotime('2026-12-10 18:00:00'),
			'2026-12-10'       => null,
			'2026-12-09'       => null,
			'2026-12-08'       => strtotime('2026-12-08'),
			'2019-05-01'       => strtotime('2019-05-01'),
			'1965-05-01'       => strtotime('1965-05-01'),
			'0000-00-00'       => null,
			''                 => null,
			'soon'             => null,
		) as $value => $own) {
			pg_assert_same($own, pg_ap_record_own_date($sent, $value, array($live)), $name . ' ' . $value);
			pg_assert_same(($own === null) ? $sent : max($sent, $own), pg_ap_record_published($sent, $value, array($live)), $name . ' ' . $value);
		}

		pg_assert_same(null, pg_ap_record_own_date($sent, '2019-05-01', array()), 'no field its page holds back by');
	}

	date_default_timezone_set($zone);
}

function test_ap_late_a_long_queue_is_remembered_within_its_row()
{
	$text = pg_ap_openings_text(90000, array(5 => 'abc'), range(1, 300));
	pg_assert_same(array('row' => 90000, 'forms' => array(5 => 'abc'), 'wait' => range(1, 300)), pg_ap_openings_read($text));

	$long = pg_ap_openings_text(90000, array(5 => 'abc'), range(10000, 40000));
	pg_assert_true(strlen($long) < 65535);
	pg_assert_same(true, pg_ap_openings_read($long)['wait'], 'every unsent record keeps its date');
	pg_assert_same(array(), pg_ap_opened_records(array(7 => 5), pg_ap_openings_read($long), array(5 => 'abc')));

	foreach (array('', 'x', '[]', '{"row":5}') as $broken) {
		pg_assert_same(null, pg_ap_openings_read($broken), $broken);
	}
}
