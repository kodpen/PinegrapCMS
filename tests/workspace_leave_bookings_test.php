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

function test_workspace_leave_bookings_only_after_a_save()
{
	$refused = array('status' => 'error', 'message' => 'x', 'field' => '');

	pg_assert_same($refused, ws_leave_bookings_answer($refused, array('id' => 1, 'role' => 0)));
	pg_assert_contains("if (\$action === 'ws_event_save') {", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/workspace.php'));
}

function test_workspace_leave_bookings_drawn()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	pg_assert_same(3, preg_match_all('/api\(\'ws_event_save\', \{[^}]*\}\)\.then\(function \(answer\) \{[^}]*planItemSaved\(answer\);/', $source), 'the drawer and both leave rows of the day menus');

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
