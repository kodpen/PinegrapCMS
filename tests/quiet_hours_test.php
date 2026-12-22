<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's quiet hours (includes/fn/quiet_hours.php): a range
 * over midnight, the days the clock changes, a start equal to the end, the
 * days off, and a value that is no setting.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/quiet_hours.php');

// A local moment in a zone, as a timestamp.
function quiet_hours_test_at($local, $zone)
{
	$date = new DateTime($local, new DateTimeZone($zone));

	return $date->getTimestamp();
}

function test_quiet_hours_range_over_midnight()
{
	$setting = '{"start":"22:00","end":"07:00","off_days":0}';
	$zone = 'Europe/Istanbul';

	pg_assert_same(8 * 3600, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-11-11 23:00', $zone)), 'Wednesday 23:00 waits until 07:00');
	pg_assert_same(1800, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-11-12 06:30', $zone)));
	pg_assert_same(0, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-11-12 07:00', $zone)), 'the end is no longer quiet');
	pg_assert_same(0, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-11-12 12:00', $zone)));
	pg_assert_same(9 * 3600, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-11-12 22:00', $zone)), 'the start is quiet');
}

function test_quiet_hours_range_within_a_day()
{
	$setting = array('start' => '12:00', 'end' => '13:30');

	pg_assert_same(3600, pg_quiet_hours_left($setting, 'UTC', 31, quiet_hours_test_at('2026-11-12 12:30', 'UTC')));
	pg_assert_same(0, pg_quiet_hours_left($setting, 'UTC', 31, quiet_hours_test_at('2026-11-12 14:00', 'UTC')));
}

function test_quiet_hours_keep_their_clock_times_when_the_clock_changes()
{
	$setting = '{"start":"22:00","end":"07:00"}';
	$zone = 'Europe/Berlin';

	// 29 March 2026: the clocks go forward an hour, so the night is 7 hours.
	pg_assert_same(7 * 3600, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-03-28 23:00', $zone)));
	// 25 October 2026: the clocks go back an hour, so the night is 9 hours.
	pg_assert_same(9 * 3600, pg_quiet_hours_left($setting, $zone, 31, quiet_hours_test_at('2026-10-24 23:00', $zone)));
}

// A range whose end falls in the hour the clock skips ends when the clock
// jumps past it, not an hour after the end.
function test_quiet_hours_end_in_the_skipped_hour()
{
	$zone = 'Europe/Berlin';

	// 29 March 2026: 02:00 becomes 03:00, so 02:30 never comes and the
	// range is over at 03:00 local, two hours after 01:00.
	pg_assert_same(3600, pg_quiet_hours_left('{"start":"00:00","end":"02:30"}', $zone, 31, quiet_hours_test_at('2026-03-29 01:00', $zone)));
	// The same with the range over midnight.
	pg_assert_same(3600, pg_quiet_hours_left('{"start":"23:00","end":"02:15"}', $zone, 31, quiet_hours_test_at('2026-03-29 01:00', $zone)));
	// Havana skips midnight itself: 00:00 becomes 01:00 on 8 March 2026.
	pg_assert_same(3600, pg_quiet_hours_left('{"start":"22:00","end":"00:00"}', 'America/Havana', 31, quiet_hours_test_at('2026-03-07 23:00', 'America/Havana')));
}

function test_quiet_hours_equal_start_and_end_are_off()
{
	pg_assert_same(null, pg_quiet_hours_decode('{"start":"09:00","end":"09:00","off_days":1}'));
	pg_assert_same(0, pg_quiet_hours_left('{"start":"09:00","end":"09:00","off_days":1}', 'UTC', 31, quiet_hours_test_at('2026-11-14 09:00', 'UTC')), 'not even a day off is quiet');
}

function test_quiet_hours_days_off()
{
	$zone = 'Europe/Istanbul';
	$off = '{"start":"22:00","end":"07:00","off_days":1}';

	// 14 November 2026 is a Saturday; Monday to Friday are the working days.
	pg_assert_same(43 * 3600, pg_quiet_hours_left($off, $zone, 31, quiet_hours_test_at('2026-11-14 12:00', $zone)), 'Saturday noon waits until Monday 07:00');
	pg_assert_same(56 * 3600, pg_quiet_hours_left($off, $zone, 31, quiet_hours_test_at('2026-11-13 23:00', $zone)), 'Friday night runs into the weekend');
	pg_assert_same(0, pg_quiet_hours_left('{"start":"22:00","end":"07:00","off_days":0}', $zone, 31, quiet_hours_test_at('2026-11-14 12:00', $zone)), 'without off_days a Saturday noon is not quiet');
	pg_assert_same(0, pg_quiet_hours_left($off, $zone, 127, quiet_hours_test_at('2026-11-14 12:00', $zone)), 'a person who works every day has no day off');
	pg_assert_same(0, pg_quiet_hours_left($off, $zone, 0, quiet_hours_test_at('2026-11-14 12:00', $zone)), 'no working day known: none is off');
}

function test_quiet_hours_a_value_that_is_no_setting()
{
	foreach (array(null, '', 'nope', '{"start":"25:00","end":"07:00"}', '{"start":"22:00"}', '{"start":"7:00","end":"08:00"}') as $value) {
		pg_assert_same(null, pg_quiet_hours_decode($value), var_export($value, true));
		pg_assert_same(0, pg_quiet_hours_left($value, 'UTC', 31, 1763200000), var_export($value, true));
	}

	pg_assert_same(array('start' => '22:00', 'end' => '07:00', 'off_days' => 1), pg_quiet_hours_decode('{"start":"22:00","end":"07:00","off_days":"1"}'));
	pg_assert_same(8 * 3600, pg_quiet_hours_left('{"start":"22:00","end":"07:00"}', 'Not/AZone', 31, quiet_hours_test_at('2026-11-11 23:00', 'UTC')), 'an unknown zone counts as UTC');
}

function test_quiet_hours_input_reads_the_two_times_and_the_switch()
{
	$input = pg_quiet_hours_input('22:00', '07:30', '1');

	pg_assert_true($input['ok']);
	pg_assert_same(array('start' => '22:00', 'end' => '07:30', 'off_days' => 1), $input['value']);
	pg_assert_same(0, pg_quiet_hours_input(' 12:00 ', '13:00', 0)['value']['off_days']);
	pg_assert_same('12:00', pg_quiet_hours_input(' 12:00 ', '13:00', 0)['value']['start'], 'spaces around a time are dropped');
}

function test_quiet_hours_input_clears_with_no_range()
{
	pg_assert_same(array('ok' => true, 'value' => null, 'error' => '', 'field' => ''), pg_quiet_hours_input('', '', 1), 'both empty clears');
	pg_assert_true(pg_quiet_hours_input('09:00', '09:00', 1)['ok'], 'equal times are accepted');
	pg_assert_same(null, pg_quiet_hours_input('09:00', '09:00', 1)['value'], 'equal times are no quiet range');
}

function test_quiet_hours_input_refuses_a_bad_time()
{
	foreach (array(array('24:00', '07:00', 'start'), array('7:00', '08:00', 'start'), array('22:00', '', 'end'), array('', '07:00', 'start'), array('22:00', '07:60', 'end'), array(array('22:00'), '07:00', 'start')) as $case) {
		$input = pg_quiet_hours_input($case[0], $case[1], 0);

		pg_assert_false($input['ok'], json_encode($case));
		pg_assert_same($case[2], $input['field'], json_encode($case));
		pg_assert_same(null, $input['value']);
	}
}

function test_quiet_hours_save_check_is_the_persons_own()
{
	$me = array('id' => 7, 'member' => true);
	$request = array('start' => '22:00', 'end' => '07:00', 'off_days' => 1);

	$check = pg_quiet_hours_save_check($me, $request);
	pg_assert_true($check['ok']);
	pg_assert_same(7, $check['user_id']);

	pg_assert_true(pg_quiet_hours_save_check($me, $request + array('user_id' => 7))['ok'], 'naming oneself is fine');

	$other = pg_quiet_hours_save_check($me, $request + array('user_id' => 8));
	pg_assert_false($other['ok'], "someone else's profile is refused");
	pg_assert_same(0, $other['user_id']);

	pg_assert_false(pg_quiet_hours_save_check(array('id' => 7, 'member' => false), $request)['ok'], 'a guest or site member is refused');
	pg_assert_false(pg_quiet_hours_save_check(array('id' => 0, 'member' => true), $request)['ok'], 'no signed-in person');

	$bad = pg_quiet_hours_save_check($me, array('start' => '25:00', 'end' => '07:00'));
	pg_assert_false($bad['ok'], 'a bad time is refused');
	pg_assert_same('start', $bad['field']);
	pg_assert_same(0, $bad['user_id']);
}

// The panel action, the team devices route and a card the person applies in
// their own talk with an assistant are the only writers; the route is no MCP tool and refuses a key and an OAuth connection before it
// rehearses or writes.
function test_quiet_hours_save_is_the_panel_action_and_the_device_route_only()
{
	$actions = pg_panel_actions();

	pg_assert_true(isset($actions['ws_quiet_hours_save']), 'the panel action is there');

	$callers = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/{api,mcp,workspace}/*.php', GLOB_BRACE) as $file) {
		if (!in_array(basename($file), array('actions.php', 'notify.php'), true) && (strpos(pg_test_read_source($file), 'ws_quiet_hours_save(') !== false)) {
			$callers[] = basename($file);
		}
	}

	pg_assert_same(array('ai_plan_kinds.php', 'api_quiet_hours.php'), $callers, 'only the quiet hours route writes quiet hours over the API, and the card of the own talk');

	$card = new ReflectionFunction('ws_change_write_own_quiet_hours');
	$written = implode('', array_slice(pg_test_read_source_lines($card->getFileName()), $card->getStartLine() - 1, $card->getEndLine() - $card->getStartLine() + 1));
	$talk = strpos($written, 'ws_ai_pk_applied_in_talk(');
	pg_assert_true(($talk !== false) && ($talk < strpos($written, 'ws_quiet_hours_save(')), 'the card is of the person\'s own talk before anything is written');

	quiet_hours_test_load_api();

	$route = null;

	foreach (ws_api_routes() as $row) {
		if ($row['id'] === 'workspace.quiet_hours.set') {
			$route = $row;
		}
	}

	pg_assert_true(is_array($route), 'the route is declared');
	pg_assert_same('POST', $route['method']);
	pg_assert_same('/workspace/quiet-hours', $route['path']);
	pg_assert_same('workspace:write', $route['scope']);
	pg_assert_false($route['mcp'], 'no MCP tool');
	pg_assert_true($route['dry_run'], 'takes X-Dry-Run');

	$reflection = new ReflectionFunction('ws_api_quiet_hours_set');
	$lines = pg_test_read_source_lines($reflection->getFileName());
	$source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	$gate = strpos($source, 'ws_api_own_words_only(');
	$check = strpos($source, 'pg_quiet_hours_save_check(');
	$stop = strpos($source, 'api_dry_run_stop(');
	$save = strpos($source, 'ws_quiet_hours_save(');

	pg_assert_true(($gate !== false) && ($gate < $check), 'the team devices session is asked for first');
	pg_assert_true(($check !== false) && ($check < $stop), 'a dry run meets the same refusals');
	pg_assert_true(($stop !== false) && ($stop < $save), 'a dry run stops before the write');
}

function test_quiet_hours_api_present()
{
	quiet_hours_test_load_api();

	pg_assert_same(null, ws_api_quiet_hours_present(null), 'no range is null');
	pg_assert_same(array('start' => '22:00', 'end' => '07:00', 'off_days' => 1), ws_api_quiet_hours_present(array('start' => '22:00', 'end' => '07:00', 'off_days' => true)));
	pg_assert_same(array('start' => '13:00', 'end' => '14:00', 'off_days' => 0), ws_api_quiet_hours_present(pg_quiet_hours_decode('{"start":"13:00","end":"14:00","off_days":0}')));
}

// The external API's Workspace routes, loaded as the panel loads them.
function quiet_hours_test_load_api()
{
	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
}

// A refused time puts the focus in the box drawn after the hidden time input
// (pg_fields.js), where the person types: focus() on the hidden store does
// nothing.
function test_quiet_hours_part_focuses_the_drawn_box()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($js, 'function quietHoursPart()');

	pg_assert_true($start !== false, 'quietHoursPart() is in workspace.js');

	$part = substr($js, $start, strpos($js, "\n    }\n", $start) - $start);

	pg_assert_contains('window.pgFields.focus(field);', $part, 'the drawn box of the refused time takes the focus');
}

// When a person saves their quiet hours the pushes already waiting are timed
// again: cleared or ended, a push held for the old range goes within the
// chat delay; a range that is quiet now holds what was about to go.
function test_quiet_hours_send_after_on_save()
{
	$now = 1000000;

	pg_assert_same($now + 60, pg_quiet_hours_send_after($now + 30000, $now, 0, 60), 'cleared: a push held for the old end goes within the chat delay');
	pg_assert_same($now + 20, pg_quiet_hours_send_after($now + 20, $now, 0, 60), 'cleared: a push waiting for the chat delay keeps its time');
	pg_assert_same($now + 3600, pg_quiet_hours_send_after($now + 30000, $now, 3600, 60), 'a shorter range: the push goes at its end');
	pg_assert_same($now + 3600, pg_quiet_hours_send_after($now + 20, $now, 3600, 60), 'quiet now: a push about to go waits for the end');
	pg_assert_same($now - 5, pg_quiet_hours_send_after($now - 5, $now, 3600, 60), 'a push already due is left to the queue');
}

// The person's own zone counts whenever PHP knows its name, as on their
// card: the pick list's Dublin is Etc/Greenwich, which listIdentifiers()
// leaves out, and quiet hours were counted in the site's zone for it.
function test_quiet_hours_zone_is_any_name_php_knows()
{
	pg_assert_same('Etc/Greenwich', pg_timezone_person('Etc/Greenwich', 'Europe/Istanbul'), 'the pick list\'s Dublin');
	pg_assert_same('Etc/GMT+3', pg_timezone_person('Etc/GMT+3', 'Europe/Istanbul'));
	pg_assert_same('Europe/Kyiv', pg_timezone_person('Europe/Kyiv', 'UTC'));
	pg_assert_same('Europe/Istanbul', pg_timezone_person('', 'Europe/Istanbul'), 'none set: the site\'s');
	pg_assert_same('Europe/Istanbul', pg_timezone_person('Mars/Olympus', 'Europe/Istanbul'), 'unknown: the site\'s');
	pg_assert_same('UTC', pg_timezone_person("Europe/Ber\0lin", ''), 'a NUL byte and no site zone: UTC');

	$notify = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');
	$frame = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

	pg_assert_contains('pg_timezone_person($zone, (string) date_default_timezone_get())', $notify, 'quiet hours read the person\'s zone through it');
	pg_assert_contains('pg_timezone_person($name, (string) date_default_timezone_get())', $frame, 'a status\'s ends read the same zone');
	pg_assert_true(strpos($notify . $frame, 'DateTimeZone::listIdentifiers()') === false, 'no list that leaves out zones PHP knows');
}

// An unknown or broken zone name counts as UTC, never an error.
function test_quiet_hours_left_survives_a_broken_zone_name()
{
	$setting = array('start' => '22:00', 'end' => '07:00');

	pg_assert_same(3600, pg_quiet_hours_left($setting, "Europe/Ber\0lin", 31, quiet_hours_test_at('2026-11-12 06:00', 'UTC')));
}

// A Workspace push that comes due inside the range (queued just before it,
// a late run of the queue, a retry) waits for its end; other sources go.
function test_quiet_hours_push_held_at_send_time()
{
	pg_assert_true(pg_quiet_hours_push_held('ws', 600), 'a Workspace row inside the range');
	pg_assert_false(pg_quiet_hours_push_held('ws', 0), 'outside the range');
	pg_assert_false(pg_quiet_hours_push_held('notification', 600), 'a panel row');
	pg_assert_false(pg_quiet_hours_push_held('chat', 600), 'panel chat');

	$push = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/push.php');

	pg_assert_contains('ws_quiet_hours_delay($user_id, $now)', $push, 'the queue asks the range once per person');
	pg_assert_contains('pg_quiet_hours_push_held($row[\'source\'], $quiet)', $push, 'and holds the Workspace rows');
}

// The clock changes are looked up from the local midnight through ten days
// later, two days past the last day's range end, so a change on that end
// second is never the moment quiet ends: the window's end leaves nothing out.
// Havana moves its clocks forward on 2026-03-08 at 00:00 local (05:00 UTC),
// exactly ten days after the midnight of 26 February.
function test_quiet_hours_change_on_the_lookup_windows_last_second()
{
	$zone = 'America/Havana';
	$now = quiet_hours_test_at('2026-02-26 23:00', $zone);

	pg_assert_same(quiet_hours_test_at('2026-02-26 00:00', $zone) + 10 * 86400, gmmktime(5, 0, 0, 3, 8, 2026), 'the window ends on the change');
	pg_assert_same(8 * 3600, pg_quiet_hours_left('{"start":"22:00","end":"07:00"}', $zone, 31, $now), 'the range ends at 07:00');
	pg_assert_same(56 * 3600, pg_quiet_hours_left('{"start":"22:00","end":"07:00","off_days":1}', $zone, 31, quiet_hours_test_at('2026-02-27 23:00', $zone)), 'Friday night waits until Monday 07:00');
}
