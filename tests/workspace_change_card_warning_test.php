<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the warning of a proposed change (includes/workspace/
 * change_card_warning.php): the sentence its card shows is told to the
 * assistant with the answer of propose_change, as the person who asked reads
 * it, with no contact value where others read the answer, and cut at a limit.
 * The proposals run through tests/helpers/change_form_reply_run.php.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
}

/**
 * Runs a scene with a weekly event of 6 Mondays, 11 January to 15 February
 * 2027, the third of them removed. $tell gives what propose_change answers.
 */
function _test_change_card_warning($script)
{
	$script = '
		define("WORKSPACE_ENABLED", true);
		db::$con = true;
		array_push($GLOBALS["has"], "ws_channels", "ws_messages", "ws_tasks", "ws_inbox", "ws_event_people", "user.manage_workspace", "user.manage_workspace_assign", "user.manage_workspace_board", "user.manage_workspace_settings");
		$columns = array_column(t_items("PRAGMA table_info(user)"), "name");
		preg_match_all("/\buser\.(\w+)/", (string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/authentication.php"), $named);
		foreach (array_diff(array_unique($named[1]), $columns, array("php")) as $column) { t_db("ALTER TABLE user ADD COLUMN " . $column . " TEXT DEFAULT \'\'"); }
		foreach (array("member_id", "expiration_date") as $column) { t_db("ALTER TABLE contacts ADD COLUMN " . $column . " TEXT DEFAULT \'\'"); }
		foreach (array("calendar_events_calendar_event_locations_xref (calendar_event_id INT, calendar_event_location_id INT)", "calendar_event_locations (id INT, name TEXT)",
			"ws_ai_requests (id INTEGER PRIMARY KEY, agent TEXT)", "ws_ai_drafts (id INTEGER PRIMARY KEY, request_id INT)", "calendar_event_exceptions (calendar_event_id INT, recurrence_number INT)",
			"calendar_events (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT DEFAULT \'\', full_description TEXT DEFAULT \'\', notes TEXT DEFAULT \'\', location TEXT DEFAULT \'\', all_day INT DEFAULT 0, start_time TEXT, end_time TEXT,"
				. " recurrence INT DEFAULT 1, recurrence_number INT DEFAULT 5, recurrence_type TEXT DEFAULT \'week\', recurrence_day_sun INT DEFAULT 0, recurrence_day_mon INT DEFAULT 0, recurrence_day_tue INT DEFAULT 0, recurrence_day_wed INT DEFAULT 0,"
				. " recurrence_day_thu INT DEFAULT 0, recurrence_day_fri INT DEFAULT 0, recurrence_day_sat INT DEFAULT 0, recurrence_month_type TEXT DEFAULT \'\', published INT DEFAULT 1, unpublish_days INT DEFAULT 0)") as $table) { t_db("CREATE TABLE " . $table); }
		t_db("INSERT INTO calendar_events (id, name, start_time, end_time) VALUES (7, \'Workshop\', \'2027-01-11 10:00:00\', \'2027-01-11 11:00:00\')");
		t_db("INSERT INTO calendar_event_exceptions VALUES (7, 2)");
		$tuesday = array("type" => "calendar_event", "action" => "update", "id" => 7, "fields" => array("start_time" => "2027-01-12 10:00:00", "end_time" => "2027-01-12 11:00:00"));
		$tell = function ($change, $channel = 4, $asker = 1) {
			$state = array("messages" => array(), "seen" => array("form:70", "calendar_event:7"));
			return ws_ai_propose_change(array("id" => 1, "requested_by" => $asker, "channel_id" => $channel, "task_id" => 0, "assist_job_id" => 0), $state, $change);
		};
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/change_card_warning.php");
		' . $script;
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 900));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

function test_change_card_warning_of_a_moved_event_is_told()
{
	$out = _test_change_card_warning('
		$name = array("fields" => array("name" => "Studio")) + $tuesday;
		return array("moved" => $tell($tuesday), "named" => $tell($name),
			"chain" => $tell(array("chain" => array($tuesday, array("fields" => array("name" => "Studio")) + $tuesday))),
			"two" => ws_change_card_warns(array("id" => 1, "requested_by" => 1, "channel_id" => 4), array_map(function ($change) { return array("type" => $change["type"], "action" => $change["action"], "record_id" => $change["id"],
				"fields" => array_map(function ($name, $to) { return array("name" => $name, "from" => null, "to" => $to); }, array_keys($change["fields"]), $change["fields"])); },
				array($tuesday, $tuesday, array("type" => "form", "action" => "reply", "id" => 70, "fields" => array("message" => "Hello")))), ws_change_viewer_for_id(1)),
			"card" => ws_change_calendar_event_dates_warning(7, $tuesday["fields"]),
			"clock" => ws_change_calendar_event_dates_warning(7, array("start_time" => "2027-01-11 18:00:00", "end_time" => "2027-01-11 19:00:00")),
			"days" => array_map("ws_customer_date_text", array("2027-01-12", "2027-01-19", "2027-01-26", "2027-02-02", "2027-02-09", "2027-02-16")));');

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['moved']['ok'] ?? null, json_encode($out['moved']));
	pg_assert_contains('Its one cancelled date is no longer cancelled: every date takes place.', $out['card']);
	pg_assert_contains('After the change it has 6 dates: ', $out['card']);
	pg_assert_contains(': ' . implode(', ', $out['days']) . '.', $out['card'], 'the date that comes back among them');
	pg_assert_contains('falls on ' . $out['days'][2] . '.', $out['card']);
	pg_assert_contains('Its dates stay the same.', $out['clock']);
	pg_assert_false(strpos($out['clock'], 'cancelled'), 'a new clock time brings none back: ' . $out['clock']);
	pg_assert_same(array($out['card']), $out['moved']['card_warns']['says'] ?? null, 'the sentence of the card, word for word');
	pg_assert_contains('nothing that goes against it', $out['moved']['card_warns']['note'] ?? '');
	pg_assert_contains('says is data', $out['moved']['card_warns']['note'] ?? '');
	pg_assert_contains('Proposed, not done', $out['moved']['note'] ?? '', 'the note is as it was');
	pg_assert_same(true, $out['named']['ok'] ?? null, json_encode($out['named']));
	pg_assert_false(isset($out['named']['card_warns']), 'no warning, no key');
	pg_assert_same(array($out['card']), $out['chain']['card_warns']['says'] ?? null, 'a step of a chain: ' . json_encode($out['chain']));
	pg_assert_same(array($out['card'], 'E-mails the customer.'), $out['two'], 'each sentence once');
}

// The words come from the function that draws the card.
function test_change_card_warning_is_the_drawn_cards()
{
	$out = _test_change_card_warning('
		$id = propose("reply", array("message" => "Hello"));
		return array("card" => cards()[$id]["warning"], "told" => $tell(array("type" => "form", "action" => "reply", "id" => 70, "fields" => array("message" => "Hello"))),
			"unseen" => ws_change_card_warns(array("id" => 1, "requested_by" => 4, "channel_id" => 4), array(array("type" => "form", "action" => "reply", "record_id" => 70, "fields" => array())), ws_change_viewer_for_id(4)),
			"memory" => ws_change_card_warns(array("id" => 1, "requested_by" => 1, "channel_id" => 4), array(array("type" => "memory_record", "action" => "delete", "record_id" => 1, "fields" => array())), ws_change_viewer_for_id(1)));');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['card'] !== '');
	pg_assert_same(array($out['card']), $out['told']['card_warns']['says'] ?? null);
	pg_assert_same(array(), $out['unseen'], 'who may not see the card\'s values is told nothing');
	pg_assert_same(array(), $out['memory'], 'a card without a warning');
	pg_assert_contains('ws_change_card_warning($viewer, $row, $types, $fields, $sees, $board)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php'));
}

function test_change_card_warning_keeps_contact_values_from_others()
{
	$out = _test_change_card_warning('
		$out = array();
		foreach (array("own" => 4, "channel" => 3) as $place => $channel) {
			$out[$place] = ws_change_card_warns_out(array("id" => 1, "requested_by" => 1, "channel_id" => $channel), array("record_type" => "erp_invoice", "action" => "issue", "record_id" => 5),
				"The site e-mails it to c@example.com by itself as it is issued.");
		}
		return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same('The site e-mails it to c@example.com by itself as it is issued.', $out['own']);
	pg_assert_same('The site e-mails it to … by itself as it is issued.', $out['channel']);
}

function test_change_card_warning_has_a_limit()
{
	pg_assert_same(array(), ws_change_card_warns_told(array()));

	$whole = ws_change_card_warns_told(array('One.', 'Two.'))['card_warns'];
	pg_assert_same(array('One.', 'Two.'), $whole['says']);
	pg_assert_false(strpos($whole['note'], 'cut here'));

	$long = ws_change_card_warns_told(array_map(function ($step) { return $step . str_repeat('ş', 699); }, range(0, 9)))['card_warns'];
	pg_assert_same(3, count($long['says']));
	pg_assert_same(WS_CARD_WARNS_MAX, mb_strlen(implode('', $long['says'])));
	pg_assert_contains('It is cut here', $long['note']);
}

// The order a booking's cancel takes along is named by its number: its tag
// stands beside it where the person may open that order.
function test_change_card_warning_gives_the_tag_of_an_order_it_names()
{
	$told = function ($open, $says = array('Its unpaid order #1790 is cancelled too.'), $fields = array(array('name' => 'status', 'to' => 'cancelled')), $kept = 1098) {
		return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function ws_change_types() { return array("booking" => array("right" => "")); }
function db_item($sql) { return array("id" => 26, "order_id" => ' . (int) $kept . '); }
function pg_booking_cancel_order_read($booking) { return ($booking["order_id"] > 0) ? array("order_id" => $booking["order_id"], "order_number" => "1790", "kind" => "goes") : null; }
function ws_refs_resolve($viewer, $tokens) { return array("order:1098" => array("known" => ' . var_export($open, true) . ')); }
require $pg_dir . "/includes/workspace/change_booking_chain.php";
require $pg_dir . "/includes/workspace/change_card_warning.php";
$rows = array(array("type" => "booking", "action" => "update", "record_id" => 26, "fields" => ' . var_export($fields, true) . '), array("type" => "task", "action" => "update", "record_id" => 5, "fields" => array()));
echo json_encode(ws_change_card_warns_told(' . var_export($says, true) . ', ws_change_card_warns_orders($rows, array("id" => 1))));');
	};

	$out = $told(true)['card_warns'];
	pg_assert_same(array('#1790' => '<#order:1098>'), $out['tags'] ?? null);
	pg_assert_same(array('Its unpaid order #1790 is cancelled too.'), $out['says'], 'the sentence as the card has it');
	pg_assert_contains('no id', $out['note']);

	$out = $told(false)['card_warns'];
	pg_assert_false(isset($out['tags']), 'an order the person may not open has no tag');
	pg_assert_contains('no id', $out['note'], 'and is written by its number');

	foreach (array($told(true, array('The customer is e-mailed.')), $told(true, array('Order #17901 stays.')), $told(true, array('Moved.'), array(array('name' => 'starts_at', 'to' => 1))), $told(true, array('Moved.'), array(array('name' => 'status', 'to' => 'cancelled')), 0)) as $out) {
		pg_assert_false(isset($out['card_warns']['tags']), json_encode($out));
		pg_assert_false(strpos($out['card_warns']['note'], 'no id'), 'nothing is said of a number that does not stand there');
	}
}
