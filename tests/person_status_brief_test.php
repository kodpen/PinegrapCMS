<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's own status told to agents
 * (includes/workspace/person_status_brief.php): the "People" block's lines,
 * who it tells, the lines the agent instructions gain, the line under an
 * open agent question, and status on the API's person card and member
 * objects.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function person_status_brief_test_at($local, $zone)
{
	$date = new DateTime($local, new DateTimeZone($zone));

	return $date->getTimestamp();
}

function person_status_brief_test_person($over = array())
{
	return $over + array(
		'id'         => 7,
		'name'       => 'Erdal Güral',
		'username'   => 'erdal',
		'asker'      => false,
		'status'     => null,
		'zone'       => 'Europe/Istanbul',
		'quiet_left' => 0,
		'away'       => array(),
		'presence'   => 'online',
	);
}

function test_person_status_brief_line_with_status_note_and_quiet_hours()
{
	$zone = 'Europe/Istanbul';
	$now = person_status_brief_test_at('2026-11-28 23:10', $zone);
	$status = array('kind' => 'sleeping', 'note' => "reading #ops\nonly", 'until' => person_status_brief_test_at('2026-11-29 08:00', $zone));
	$lines = ws_brief_people_lines(array(person_status_brief_test_person(array('asker' => true, 'status' => $status, 'quiet_left' => 8 * 3600 + 50 * 60, 'away' => array('Annual leave'), 'presence' => 'offline'))), $now);

	pg_assert_same(array('- Erdal Güral (@erdal), who asked: status Sleeping until tomorrow 08:00, note "reading #ops only"; local time 23:10 Europe/Istanbul; in quiet hours for 8 h 50 min more, until tomorrow 08:00; away today (Annual leave); presence offline.'), $lines);
}

function test_person_status_brief_line_without_status_and_ended_status()
{
	$zone = 'UTC';
	$now = person_status_brief_test_at('2026-11-28 14:00', $zone);
	$plain = person_status_brief_test_person(array('zone' => $zone));
	$ended = person_status_brief_test_person(array('zone' => $zone, 'status' => array('kind' => 'busy', 'note' => '', 'until' => $now - 1)));
	$open = person_status_brief_test_person(array('zone' => $zone, 'status' => array('kind' => 'leave', 'note' => '', 'until' => 0)));
	$week = person_status_brief_test_person(array('zone' => $zone, 'status' => array('kind' => 'out', 'note' => '', 'until' => person_status_brief_test_at('2026-12-02 18:00', $zone))));
	$lines = ws_brief_people_lines(array($plain, $ended, $open, $week), $now);

	pg_assert_same('- Erdal Güral (@erdal): no status; local time 14:00 UTC; presence online.', $lines[0]);
	pg_assert_same($lines[0], $lines[1], 'an ended status reads as none');
	pg_assert_contains('status On leave, no end set;', $lines[2]);
	pg_assert_contains('status Out of office until Wednesday 18:00;', $lines[3]);
}

function test_person_status_brief_at_most_six_people()
{
	$people = array();

	for ($i = 1; $i <= 9; $i++) {
		$people[] = person_status_brief_test_person(array('id' => $i));
	}

	pg_assert_same(WS_BRIEF_PEOPLE_MAX, count(ws_brief_people_lines($people, time())));
	pg_assert_same(6, WS_BRIEF_PEOPLE_MAX);
}

function test_person_status_brief_ids_asker_first_then_named_people()
{
	$tokens = array(
		array('sigil' => '@', 'type' => 'user', 'id' => 4),
		array('sigil' => '@', 'type' => 'agent', 'id' => 9),
		array('sigil' => '#', 'type' => 'channel', 'id' => 3),
		array('sigil' => '@', 'type' => 'user', 'id' => 2),
		array('sigil' => '@', 'type' => 'user', 'id' => 4),
	);

	pg_assert_same(array(2, 4), ws_brief_people_ids(2, $tokens), 'the asker once, first');
	pg_assert_same(array(4, 2), ws_brief_people_ids(0, $tokens), 'a wake or an application tells only the named');

	$many = array();

	for ($i = 10; $i < 20; $i++) {
		$many[] = array('sigil' => '@', 'type' => 'user', 'id' => $i);
	}

	pg_assert_same(6, count(ws_brief_people_ids(1, $many)));
}

function test_person_status_brief_instructions_gain_the_lines()
{
	$lines = ws_agent_instructions_people_lines();
	$text = implode("\n", $lines);

	pg_assert_contains('read their line under "People"', $text);
	pg_assert_contains('is asked once: say when an answer can be expected and do not ask again before then', $text);
	pg_assert_contains('note says where they read (a channel), ask there', $text);
	pg_assert_contains('say why from the person\'s status, and go on with work that does not hang on it', $text);
	pg_assert_same(4, count($lines));
}

function test_person_status_brief_question_line()
{
	$zone = 'Europe/Istanbul';
	$now = person_status_brief_test_at('2026-11-28 23:10', $zone);
	$sleeping = array('name' => 'Erdal Güral', 'status' => array('kind' => 'sleeping', 'until' => person_status_brief_test_at('2026-11-29 08:00', $zone)), 'quiet_left' => 0);
	$out = array('name' => 'Ayşe Kaya', 'status' => array('kind' => 'out', 'until' => 0), 'quiet_left' => 0);
	$quiet = array('name' => 'Can Er', 'status' => null, 'quiet_left' => 1800);
	$free = array('name' => 'Deniz', 'status' => array('kind' => 'available', 'until' => 0), 'quiet_left' => 0);
	$ended = array('name' => 'Ece', 'status' => array('kind' => 'busy', 'until' => $now - 5), 'quiet_left' => 0);

	pg_assert_same('Erdal Güral is sleeping; an answer is expected after tomorrow 08:00.', ws_agent_question_away_line(array($sleeping), $now, $zone));
	pg_assert_same('Ayşe Kaya is out.', ws_agent_question_away_line(array($out), $now, $zone), 'no known end');
	pg_assert_same('Can Er is in quiet hours; an answer is expected after 23:40.', ws_agent_question_away_line(array($quiet), $now, $zone));
	pg_assert_same('', ws_agent_question_away_line(array($sleeping, $free), $now, $zone), 'one of them can answer');
	pg_assert_same('', ws_agent_question_away_line(array($ended), $now, $zone), 'an ended status is back');
	pg_assert_same('', ws_agent_question_away_line(array(), $now, $zone));
	pg_assert_contains('and 1 more', ws_agent_question_away_line(array($sleeping, $out, $quiet), $now, $zone));
}

function test_person_status_brief_api_objects_carry_status()
{
	$present = array('kind' => 'busy', 'label' => 'Busy', 'note' => 'x', 'until' => 5, 'until_words' => 'until 18:00 today', 'at' => 1);

	pg_assert_same(array_keys(ws_api_person_status_value_schema()), array_keys(ws_api_person_status_value($present)));
	pg_assert_same(null, ws_api_person_status_value(null));
	pg_assert_same('WorkspacePersonStatusValue?', ws_api_channel_member_schema()['status']);
	pg_assert_same('WorkspacePersonStatusValue?', ws_api_person_card_schema()['status']);

	$member = ws_api_channel_member_present(array('user_id' => 7, 'role' => 'owner', 'joined_at' => 0), array(7 => array('name' => 'E', 'username' => 'e', 'status' => $present)));

	pg_assert_same('busy', $member['status']['kind']);
	pg_assert_same(array_keys(ws_api_channel_member_schema()), array_keys($member));
}

// The line under an agent question says its times in the reader's own zone
// (user.timezone), not the site's.
function test_person_status_brief_question_line_in_the_reader_zone()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/person_status_brief.php');
	$start = strpos($source, 'function ws_agent_question_away_for(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('SELECT timezone FROM user WHERE user_id', $body, 'the reader\'s own zone is read');
	pg_assert_contains('ws_person_status_zone_name(', $body);
	pg_assert_true(strpos($body, 'date_default_timezone_get') === false, 'the site\'s zone is not the reader\'s');
}
