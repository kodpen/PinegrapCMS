<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the caller's side of a Workspace call of two (calls.php,
 * assets/js/workspace_calls.js, assets/js/pg_call_ring.js): who is rung and
 * who is busy in another call, the busy start's answer and its mark to the
 * busy person, the ring held inside quiet hours, the sentence of each
 * ending, "Calling {name}…", the line of a person away and the ringback
 * tone. The browser's pure parts run under node.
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

// Runs the script after workspace_calls.js under node and returns what it
// printed as JSON; false when node is missing.
function workspace_call_caller_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwscaller');

	if ($file === false) {
		return false;
	}

	$stub = "var window = { addEventListener: function () {} }; var navigator = {}; var document = {};\n";
	file_put_contents($file, $stub . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js') . "\nvar C = window.PGWsCalls;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_call_caller_who_is_rung()
{
	pg_assert_same(4, ws_call_rung_person(array(3, 4), 3), 'a conversation of two rings the other person');
	pg_assert_same(4, ws_call_rung_person(array('4', '3', 3), 3), 'ids are read as numbers and counted once');
	pg_assert_same(0, ws_call_rung_person(array(3, 4, 5), 3), 'a group rings nobody');
	pg_assert_same(0, ws_call_rung_person(array(3), 3), 'a conversation with oneself rings nobody');
	pg_assert_same(0, ws_call_rung_person(array(4, 5), 3), 'a starter outside the two rings nobody');
}

function test_workspace_call_caller_who_is_busy()
{
	$places = array(
		array('id' => 21, 'call_id' => 8, 'channel_id' => 7),
		array('id' => 22, 'call_id' => 9, 'channel_id' => 12),
	);

	pg_assert_same(22, (int) ws_call_busy_place($places, 7)['id'], 'a live place in a call of another channel makes the person busy');
	pg_assert_same(21, (int) ws_call_busy_place($places, 5)['id'], 'the first such place is the one told');
	pg_assert_same(null, ws_call_busy_place(array(array('id' => 21, 'call_id' => 8, 'channel_id' => 7)), 7), 'a place in this very channel is not another call');
	pg_assert_same(null, ws_call_busy_place(array(), 7), 'nobody in a call is not busy');
	pg_assert_same(null, ws_call_busy_place(null, 7), 'nothing read is not busy');
}

function test_workspace_call_caller_server_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/calls.php');

	pg_assert_true(strpos($source, "'code' => 'busy'") !== false, 'a busy start answers with the busy code');
	pg_assert_true(strpos($source, "'{var:1} is in another call.'") !== false, 'and the sentence naming the person');
	pg_assert_true(strpos($source, "'called'") !== false, 'the busy person\'s window is told with a called mark');
	pg_assert_false(in_array('called', ws_call_signal_kinds(), true), 'a browser cannot send the called mark itself');
	pg_assert_true(strpos($source, 'ws_quiet_hours_delay(') !== false, 'the ring is held inside the person\'s quiet hours');
	pg_assert_true(strpos($source, "'away'") !== false, 'the start says whether the person was seen at the Workspace lately');
	pg_assert_true(strpos($source, 'ws_seen_recently(') !== false, 'read from the person\'s last time seen');

	$busy = (string) substr($source, (int) strpos($source, 'function ws_call_start_busy('));
	$busy = (string) substr($busy, 0, (int) strpos($busy, "\n}\n"));

	pg_assert_true(strpos($busy, 'ws_call_end_row(') !== false, 'a busy call ends at once, writing the missed line');
	pg_assert_true(strpos($busy, 'ws_call_notice_send_to(') !== false, 'and the person gets the missed call\'s notice');
	pg_assert_true(strpos($busy, 'ws_call_end_row(') < strpos($busy, 'ws_call_notice_send_to('), 'ended first, so the notice reads missed when it is sent');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_true(strpos($actions, "'away' =>") !== false, 'the start\'s answer carries away');

	$strings = ws_call_js_strings();

	foreach (array('call_calling_to', 'call_away', 'call_declined', 'call_no_answer', 'call_called_you') as $key) {
		pg_assert_true(isset($strings[$key]) && (strpos($strings[$key], '{1}') !== false), 'the text ' . $key . ' names the person');
	}
}

function test_workspace_call_caller_endings_and_ringback()
{
	$result = workspace_call_caller_test_run(implode("\n", array(
		'console.log(JSON.stringify({',
		"  declined: C.endKey('call_unanswered', true, false, false, false),",
		"  noAnswer: C.endKey('call_unanswered', true, false, false, true),",
		"  joiner: C.endKey('call_unanswered', false, false, false, false),",
		"  group: C.endKey('call_unanswered', true, true, false, true),",
		"  ended: C.endKey('call_ended', true, false, true, false),",
		"  lost: C.endKey('call_lost', true, false, false, false),",
		"  hangUp: C.endKey('', true, false, false, false),",
		'  back: C.ringbackOn({ id: 5, outgoing: true, group: false, ever: false, peers: 0 }),',
		'  backBefore: C.ringbackOn({ id: 0, outgoing: true, group: false, ever: false, peers: 0 }),',
		'  backPeer: C.ringbackOn({ id: 5, outgoing: true, group: false, ever: false, peers: 1 }),',
		'  backEver: C.ringbackOn({ id: 5, outgoing: true, group: false, ever: true, peers: 0 }),',
		'  backGroup: C.ringbackOn({ id: 5, outgoing: true, group: true, ever: false, peers: 0 }),',
		'  backJoin: C.ringbackOn({ id: 5, outgoing: false, group: false, ever: false, peers: 0 }),',
		"  hintAway: C.hintKey({ ringing: true, away: true, calledUntil: 0, now: 10 }),",
		"  hintCalled: C.hintKey({ ringing: false, away: false, calledUntil: 20, now: 10 }),",
		"  hintCalledOver: C.hintKey({ ringing: false, away: false, calledUntil: 20, now: 30 }),",
		"  hintAnswered: C.hintKey({ ringing: false, away: true, calledUntil: 0, now: 10 }),",
		"  hintNone: C.hintKey({ ringing: true, away: false, calledUntil: 0, now: 10 })",
		'}));',
	)));

	if ($result === false) {
		pg_assert_true(true, 'node is not installed: the browser parts are not run');
		return;
	}

	pg_assert_true(is_array($result), 'workspace_calls.js runs under node');
	pg_assert_same('call_declined', $result['declined'], 'a call of two ended on the other side while it rang was declined');
	pg_assert_same('call_no_answer', $result['noAnswer'], 'one that rang out was not answered');
	pg_assert_same('call_unanswered', $result['joiner'], 'a joiner keeps its words');
	pg_assert_same('call_unanswered', $result['group'], 'a group keeps its words');
	pg_assert_same('call_ended', $result['ended'], 'a call that took place ended');
	pg_assert_same('call_lost', $result['lost'], 'a lost connection says so');
	pg_assert_same('', $result['hangUp'], 'one\'s own Hang up says nothing');
	pg_assert_true($result['back'], 'the ringback plays while a call of two rings');
	pg_assert_false($result['backBefore'], 'not before the start answered');
	pg_assert_false($result['backPeer'], 'nor once the other one is there');
	pg_assert_false($result['backEver'], 'nor after they came');
	pg_assert_false($result['backGroup'], 'a group\'s call rings nobody, so it has no ringback');
	pg_assert_false($result['backJoin'], 'the one who answers hears none');
	pg_assert_same('call_away', $result['hintAway'], 'a person away is said under Calling');
	pg_assert_same('call_called_you', $result['hintCalled'], 'a call missed while busy is said in the window');
	pg_assert_same('', $result['hintCalledOver'], 'for a while');
	pg_assert_same('', $result['hintAnswered'], 'away is said only while it rings');
	pg_assert_same('', $result['hintNone'], 'a person at the Workspace gets no line');
}

function test_workspace_call_caller_browser_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_true(strpos($source, "signal.kind === 'called'") !== false, 'the window hears the called mark');
	pg_assert_true(strpos($source, "error.code === 'busy'") !== false, 'a busy answer is read by its code');
	pg_assert_true(strpos($source, 'PGCallRing.ringback(') !== false, 'the ringback is played by the ring\'s script');

	$ring = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_call_ring.js');

	pg_assert_true(strpos($ring, 'ringback: ringback') !== false, 'the ring\'s script gives the ringback');
	pg_assert_true(preg_match('/function ringback\(on\) \{.*?soundOn\(\)/s', $ring) === 1, 'under the same sound switch as the ring');
	pg_assert_true(strpos($ring, 'toneContext()') !== false, 'made in the browser, as the ring\'s tones are');
}
