<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notice of a leave saved on the Workspace calendar over
 * bookings already made (includes/workspace/leave_bookings.php): whose
 * bookings are counted, who is told, the sentence and its link, and the
 * notice drawn by planItemSaved() in assets/js/workspace.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/leave_bookings.php');

function test_workspace_leave_bookings_staff()
{
	$staff = array(7 => array('id' => '1'), 8 => array('id' => '2'), 9 => array('id' => '3'));
	$ids = function ($item, $people, $scope) use ($staff) {
		return array_keys(ws_leave_bookings_staff($staff, $item, $people, $scope));
	};

	pg_assert_same(array(8), $ids('people', array('8', '20'), null), 'only those the leave names');
	pg_assert_same(array(7, 9), $ids('department', array(7, 9), null));
	pg_assert_same(array(7, 8, 9), $ids('company', array(), null));
	pg_assert_same(array(), $ids('people', array(), null), 'a leave that names nobody covers nobody');

	// A staff member without a wider right sees their own bookings alone.
	pg_assert_same(array(8), $ids('company', array(), 2));
	pg_assert_same(array(), $ids('people', array(7), 2), 'a colleague\'s bookings are not told');
	pg_assert_same(array(), $ids('company', array(), false), 'no right to Bookings, nothing');
}

function test_workspace_leave_bookings_notice()
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$at = function ($time) use ($zone) {
		return (new DateTime($time, $zone))->getTimestamp();
	};
	$one = array('staff_id' => 4, 'person' => 'Deniz Kaya', 'count' => 3, 'first' => $at('2027-01-04 00:30'));

	pg_assert_same(null, ws_leave_bookings_notice(array(), $zone));

	$notice = ws_leave_bookings_notice(array($one), $zone);
	pg_assert_contains('Deniz Kaya fall on these days: 3.', $notice['text']);
	pg_assert_same('view_bookings.php?view=list&date=2027-01-04&staff=4', $notice['url'], 'the member and the first booking\'s day');

	$notice = ws_leave_bookings_notice(array($one, array('staff_id' => 5, 'person' => 'Ada', 'count' => 2, 'first' => $at('2027-01-03 10:00'))), $zone);
	pg_assert_contains('bookings already made fall on these days: 5.', $notice['text']);
	pg_assert_same('view_bookings.php?view=list&date=2027-01-03', $notice['url'], 'several members, no staff filter');
}

// Asked before the database is: another kind of item, and a key that may not
// read bookings, are told nothing.
function test_workspace_leave_bookings_of_an_item_and_a_key()
{
	$leave = array('kind' => 'leave', 'scope' => 'company', 'people' => array(), 'starts_at' => 1, 'ends_at' => 2);
	$user = array('id' => 1, 'role' => 0);

	pg_assert_same(null, ws_leave_bookings_of(array('kind' => 'meeting') + $leave, $user));
	pg_assert_same(null, ws_leave_bookings_of($leave, $user, array('tasks:write')), 'no bookings:read');
}

function test_workspace_leave_bookings_html()
{
	pg_assert_same('', ws_leave_bookings_html(null));
	pg_assert_same('A &lt;b&gt; <a href="/x?a=1&amp;b=2">Go</a>', ws_leave_bookings_html(array('text' => 'A <b>', 'label' => 'Go', 'url' => '/x?a=1&b=2')));
}

// Every way that enters a leave beside the calendar says it to its caller; a
// change's writer keeps it out of the notice the channel's decision repeats.
function test_workspace_leave_bookings_said_by_every_way()
{
	$source = function ($file) {
		return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	};
	$body = function ($text, $name) {
		$start = strpos($text, 'function ' . $name . '(');
		pg_assert_true($start !== false, $name);

		return substr($text, $start, strpos($text, "\n}\n", $start) - $start);
	};

	pg_assert_contains('ws_leave_bookings_saved(', $body($source('includes/workspace/commands.php'), 'ws_command_away'));
	pg_assert_contains('$liveform->add_warning(h($bookings[\'text\']))', $body($source('includes/workspace/workdays.php'), 'ws_holidays_settings_post'));

	foreach (array('ws_api_plan_items_create', 'ws_api_plan_items_update') as $name) {
		$route = $body($source('includes/workspace/api_day.php'), $name);
		$noted = strpos($route, 'ws_api_plan_item_bookings_note(');
		pg_assert_true(($noted !== false) && ($noted < strpos($route, 'api_dry_run_stop(')), $name . ' tells a rehearsal too');
	}

	pg_assert_contains("'bookings' => ws_ai_pk_plan_bookings(", $body($source('includes/workspace/ai_ws_kinds.php'), 'ws_change_write_plan_item'));
	pg_assert_contains('ws_ai_pk_plan_bookings(', $body($source('includes/workspace/ai_plan_kinds.php'), 'ws_ai_pk_plan_write'));

	$apply = $body($source('includes/workspace/changes.php'), 'ws_change_apply');
	pg_assert_contains("\$warnings[] = \$bookings['text'];", $apply);
	pg_assert_same(2, substr_count($apply, "'bookings' => \$bookings"), 'with and without a channel');
	pg_assert_same(0, preg_match('/\$body \.?=[^;]*\$bookings/', $apply), 'not in the decision');
}

function test_workspace_leave_bookings_only_after_a_save()
{
	$refused = array('status' => 'error', 'message' => 'x', 'field' => '');

	pg_assert_same($refused, ws_leave_bookings_answer($refused, array('id' => 1, 'role' => 0)));
	pg_assert_contains("if (\$action === 'ws_event_save') {", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/workspace.php'));
}

function test_workspace_leave_bookings_drawn()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	pg_assert_same(3, preg_match_all('/api\(\'ws_event_save\', (?:sent|\{[^}]*\})\)\.then\(function \(answer\) \{[^}]*planItemSaved\(answer\);/', $source), 'the drawer and both leave rows of the day menus');

	if (!function_exists('exec')) {
		return;
	}

	$start = strpos($source, "\n    function planItemSaved(");
	pg_assert_true($start !== false);
	$script = 'var told = []; function t(k) { return k; } function toast() { told.push([].slice.call(arguments)); }'
		. substr($source, $start, strpos($source, "\n    }\n", $start) - $start + 7)
		. 'planItemSaved({ event_id: 3 }); planItemSaved({ event_id: 3, bookings: { text: "T", label: "L", url: "/u" } }); console.log(JSON.stringify(told));';
	$file = tempnam(sys_get_temp_dir(), 'pgt');
	file_put_contents($file, $script);
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	if ($code === 127) {
		return;
	}

	pg_assert_same('[["plan_saved","success"],["T","warning",{"href":"/u","label":"L","delay":20000}]]', implode("\n", $lines));
}
