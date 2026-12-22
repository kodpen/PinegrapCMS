<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "In a call" told to colleagues: the pure rule of who is live in
 * a call (includes/fn/person_status.php), the brief's in_call, the agents'
 * "People" line, the API's person card and members, and under Node the
 * script's pure parts (assets/js/workspace.js): to whom it is shown and the
 * words under a direct message's name.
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

function person_in_call_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// One "function name(" of workspace.js up to the closing brace at its own
// indent, or ''.
function person_in_call_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', person_in_call_test_source('assets/js/workspace.js'), $match) ? $match[0] : '';
}

// A person live in a live call; never a guest, one who left, or an ended
// call.
function test_person_in_call_ids()
{
	pg_assert_same(array(4 => true, 9 => true), pg_person_in_call_ids(array(
		array('user_id' => 4, 'left_at' => 0, 'state' => 'live'),
		array('user_id' => 9, 'left_at' => '0', 'state' => 'live'),
		array('user_id' => 4, 'left_at' => 0, 'state' => 'live'),
		array('user_id' => 5, 'left_at' => 1700000000, 'state' => 'live'),
		array('user_id' => 6, 'left_at' => 0, 'state' => 'ended'),
		array('user_id' => 0, 'left_at' => 0, 'state' => 'live'),
	)), 'only people still in a live call, each once');
	pg_assert_same(array(), pg_person_in_call_ids(array()), 'nobody in a call');
	pg_assert_same(array(), pg_person_in_call_ids(null), 'nothing read');
}

// Every brief carries in_call, read once a request and only while the stamp
// says a call is live; never whom with.
function test_person_in_call_brief()
{
	$people = person_in_call_test_source('includes/workspace/people.php');

	pg_assert_contains("'in_call'  => isset(ws_people_in_call()[(int) \$row['id']])", $people, 'the brief says it');
	pg_assert_contains('!ws_calls_live_somewhere()', $people, 'nothing asked while no call is live');
}

// The agents' "People" line: in a call first, then the status.
function test_person_in_call_brief_line()
{
	$now = 1764338400;
	$person = array('id' => 7, 'name' => 'Erdal Güral', 'username' => 'erdal', 'asker' => false, 'in_call' => true,
		'status' => array('kind' => 'busy', 'note' => '', 'until' => 0), 'zone' => 'UTC', 'quiet_left' => 0, 'away' => array(), 'presence' => 'online');
	$lines = ws_brief_people_lines(array($person), $now);

	pg_assert_contains('- Erdal Güral (@erdal): in a call now; status Busy, no end set;', $lines[0], 'in a call before the status');

	$person['in_call'] = false;
	pg_assert_true(strpos(ws_brief_people_lines(array($person), $now)[0], 'in a call') === false, 'nothing said when not');
}

// The API's person card and channel members say it as a boolean.
function test_person_in_call_api()
{
	pg_assert_same('boolean', ws_api_person_card_schema()['in_call'] ?? '', 'the person card');
	pg_assert_same('boolean', ws_api_channel_member_schema()['in_call'] ?? '', 'a channel member');
	pg_assert_same(true, ws_api_channel_member_present(array('user_id' => 3, 'role' => 'member', 'joined_at' => 0), array(3 => array('name' => 'A', 'username' => 'a', 'in_call' => true)))['in_call'], 'told');
	pg_assert_same(false, ws_api_channel_member_present(array('user_id' => 3, 'role' => 'member', 'joined_at' => 0), array())['in_call'], 'false for a former member');
}

// The script's wiring: the marks beside a name start with "In a call", the
// card's line, the direct message's head and its row in the list.
function test_person_in_call_wiring()
{
	$mark = person_in_call_test_function('personStatusMark');
	$card = person_in_call_test_function('personStatusCardLine');
	$side = person_in_call_test_source('assets/js/workspace_side.js');

	pg_assert_true(strpos($mark, "t('ps_in_call')") < strpos($mark, 'personStatusWords(status, false)'), 'In a call comes first beside a name');
	pg_assert_contains("t('ps_in_call')", $card, 'the card says it');
	pg_assert_contains('directSeenWords(person,', person_in_call_test_source('assets/js/workspace.js'), 'the direct message\'s head says it');
	pg_assert_contains("t('side_in_call')", $side, 'the direct message\'s row marks it');
	pg_assert_same(lang('In a call'), ws_person_status_js_strings()['ps_in_call'] ?? '', 'the screen\'s words');
	pg_assert_same(lang('In a call'), ws_side_js_strings()['side_in_call'] ?? '', 'the list\'s words');
}

// The pure parts, run under Node.
function test_person_in_call_pure_js()
{
	$code = '';

	foreach (array('personInCallShown', 'directSeenWords') as $name) {
		$part = person_in_call_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace.js');
		$code .= $part;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgincall');
	file_put_contents($file, $code . '
var them = { id: 4, in_call: true };
console.log(JSON.stringify([
	personInCallShown(them, 2), personInCallShown(them, 4), personInCallShown({ id: 4, in_call: false }, 2), personInCallShown(null, 2),
	directSeenWords(them, 2, "In a call", "Online"), directSeenWords({ id: 4 }, 2, "In a call", "Online"), directSeenWords(them, 2, "In a call", "")
]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $status, $printed);
	pg_assert_same(array(
		true, false, false, false,
		'In a call · Online', 'Online', 'In a call',
	), json_decode($printed, true));
}

// An open direct message's head follows the list's row of the sync: the
// row's in_call, presence and status over the person drawn when it opened.
function test_person_in_call_direct_head_follows_sync()
{
	$part = person_in_call_test_function('directHeadPerson');
	pg_assert_true($part !== '', 'directHeadPerson() is in workspace.js');

	$source = person_in_call_test_source('assets/js/workspace.js');
	pg_assert_contains('self.refreshDirectHead();', $source, 'the sync tick refreshes the head');

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0 || $part === '') {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdirecthead');
	file_put_contents($file, $part . '
var drawn = { id: 4, name: "Ada", in_call: true, presence: "online", last_seen: "5 min", status: null };
var rows = { rows: [
	{ id: 7, person: { id: 9, in_call: true } },
	{ id: 12, person: { id: 4, name: "Ada", in_call: false, presence: "away", status: { text: "Lunch" } } }
] };
var left = directHeadPerson(drawn, rows, 12);
console.log(JSON.stringify([
	left.in_call, left.presence, left.status, left.last_seen, drawn.in_call,
	directHeadPerson(drawn, rows, 99) === drawn,
	directHeadPerson(drawn, null, 12) === drawn,
	directHeadPerson(drawn, { rows: [{ id: 12, person: { id: 5, in_call: false } }] }, 12) === drawn
]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $status, $printed);
	pg_assert_same(array(false, 'away', array('text' => 'Lunch'), '5 min', true, true, true, true), json_decode($printed, true));
}
