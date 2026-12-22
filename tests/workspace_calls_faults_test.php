<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults of issue #15822 in Workspace calls: the ring's tone
 * resumed after a gesture, a device's failure told in the Workspace's own
 * words and naming the device not found, who may start a call against who
 * may join it (the person who may not write in the conversation joins
 * only), a ring no longer offered once calls are turned off, and the
 * caller's ring counted from the start's answer, not from before the
 * browser's permission prompt. The browser's pure parts run under node.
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
function workspace_calls_faults_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwscall');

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

function workspace_calls_faults_test_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	if (!preg_match('/\n(?:    )?function ' . preg_quote($name, '/') . '\([^)]*\) ?\n?(?:    )?\{\n(.*?)\n(?:    )?\}\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_calls_faults_a_device_error_in_the_workspace_words()
{
	$result = workspace_calls_faults_test_run(<<<'JS'
var names = ['NotAllowedError', 'SecurityError', 'NotFoundError', 'OverconstrainedError', 'NotReadableError', 'AbortError', 'TypeError', 'SomethingNew'];
var keys = {};
names.forEach(function (name) { keys[name] = C.deviceErrorKey({ name: name, message: 'Could not start video source' }); });
keys.none = C.deviceErrorKey(null);
console.log(JSON.stringify({
	keys: keys,
	noMic: C.missingDevice('voice', [{ kind: 'audiooutput' }]),
	noMicVideo: C.missingDevice('video', [{ kind: 'videoinput' }]),
	noCamera: C.missingDevice('video', [{ kind: 'audioinput' }, { kind: 'audiooutput' }]),
	neither: C.missingDevice('video', []),
	both: C.missingDevice('video', [{ kind: 'audioinput' }, { kind: 'videoinput' }]),
	voiceHasMic: C.missingDevice('voice', [{ kind: 'audioinput' }]),
	unknown: C.missingDevice('video', null)
}));
JS
	);

	if ($result === false) {
		pg_assert_true(true, 'node is not installed: the browser parts are not run');
		return;
	}

	pg_assert_true(is_array($result), 'workspace_calls.js runs under node');
	pg_assert_same('call_denied', $result['keys']['NotAllowedError'], 'a refusal reads as a refused permission');
	pg_assert_same('call_denied', $result['keys']['SecurityError'], 'so does a page the browser keeps from the devices');
	pg_assert_same('call_no_device', $result['keys']['NotFoundError'], 'a device not found is not a refused permission');
	pg_assert_same('call_no_device', $result['keys']['OverconstrainedError'], 'nor a device that cannot give what is asked');
	pg_assert_same('call_device_busy', $result['keys']['NotReadableError'], 'a device busy in another program has its own sentence');
	pg_assert_same('call_device_busy', $result['keys']['AbortError'], 'so does one the system would not start');
	pg_assert_same('call_device_failed', $result['keys']['TypeError'], 'anything else is the Workspace\'s own sentence too');
	pg_assert_same('call_device_failed', $result['keys']['SomethingNew'], 'never the browser\'s text');
	pg_assert_same('call_device_failed', $result['keys']['none'], 'and without an error');

	pg_assert_same('call_no_microphone', $result['noMic'], 'no microphone on a voice call');
	pg_assert_same('call_no_microphone', $result['noMicVideo'], 'no microphone on a video call with a camera');
	pg_assert_same('call_no_camera', $result['noCamera'], 'no camera on a video call');
	pg_assert_same('call_no_microphone', $result['neither'], 'neither: the microphone is named first');
	pg_assert_same('call_no_device', $result['both'], 'both seen (a chosen one gone): the general sentence');
	pg_assert_same('call_no_device', $result['voiceHasMic'], 'a voice call with a microphone seen');
	pg_assert_same('call_no_device', $result['unknown'], 'the devices could not be listed');

	$strings = ws_call_js_strings();

	foreach (array('call_no_device', 'call_no_microphone', 'call_no_camera', 'call_device_busy', 'call_device_failed') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), 'the text ' . $key . ' is given to the screen');
	}

	pg_assert_true(strpos($strings['call_no_camera'], 'permission') === false, 'a missing camera does not read as a refused permission');

	$begin = workspace_calls_faults_test_function('assets/js/workspace_calls.js', 'begin');
	pg_assert_true($begin !== '', 'begin() is found');
	pg_assert_false(strpos($begin, '(error && error.message) || t(') !== false, 'begin() no longer shows the browser\'s own message');
	pg_assert_true(strpos($begin, 'deviceErrorKey(') !== false, 'a device\'s failure goes through deviceErrorKey()');
}

function test_workspace_calls_faults_who_may_not_write_joins_only()
{
	$channel = array('id' => 7, 'kind' => 'private', 'archived_at' => 0);
	$writer = array('kind' => 'user', 'id' => 3, 'member' => true, 'may_post' => true);
	$reader = array('kind' => 'user', 'id' => 4, 'member' => true, 'may_post' => false);

	pg_assert_same('', ws_call_party_check($writer, $channel, true), 'a member who may write starts a call');
	pg_assert_true(ws_call_party_check($reader, $channel, true) !== '', 'a member who may not write does not start one');
	pg_assert_same('', ws_call_party_check($reader, $channel, false), 'but joins one already on');
	pg_assert_false(ws_call_party_barred($reader, $channel), 'and is not taken out of it');
	pg_assert_true(ws_call_party_check(array('kind' => 'user', 'id' => 4, 'member' => true), $channel, true) !== '', 'a party with no word on writing does not start one');

	$person = workspace_calls_faults_test_function('includes/workspace/calls.php', 'ws_call_party_person');
	pg_assert_true(strpos($person, 'ws_can_post_channel($viewer, $channel)') !== false, 'a person\'s party for a start carries whether they may write there');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), 'ws_call_party_person($viewer, $channel, $action === \'ws_call_start\')') !== false, 'the start action asks it');

	$result = workspace_calls_faults_test_run(<<<'JS'
var channel = { id: 7, kind: 'direct', joined: true, archived: false, members: [{ id: 3 }, { id: 4 }] };
console.log(JSON.stringify({
	writer: C.startsCalls(channel, { calls: true, post: true }),
	reader: C.startsCalls(channel, { calls: true, post: false }),
	readerCallable: C.callable(channel, { calls: true, post: false }),
	off: C.startsCalls(channel, { calls: false, post: true })
}));
JS
	);

	if ($result === false) {
		pg_assert_true(true, 'node is not installed: the browser parts are not run');
		return;
	}

	pg_assert_true($result['writer'], 'the head offers Voice call and Video call to who may write');
	pg_assert_false($result['reader'], 'not to who may not write');
	pg_assert_true($result['readerCallable'], 'who may not write still gets the head\'s Join');
	pg_assert_false($result['off'], 'calls off: nothing');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	preg_match_all('/PGWsCalls\.headButtons\(channel, \{([^}]*)\}/', $screen, $heads);

	pg_assert_same(2, count($heads[1]), 'the channel head and the direct message head draw the call buttons');

	foreach ($heads[1] as $view) {
		pg_assert_true(strpos($view, 'calls: !!CFG.calls,') !== false, 'both pass calls alone: ' . trim($view));
		pg_assert_true(strpos($view, 'post: !!channel.can_post') !== false, 'both pass whether the person may write: ' . trim($view));
	}
}

function test_workspace_calls_faults_no_ring_once_calls_are_off()
{
	$body = workspace_calls_faults_test_function('includes/workspace/calls.php', 'ws_call_rings_for');

	pg_assert_true($body !== '', 'ws_call_rings_for() is found');
	pg_assert_same(0, strpos(trim($body), 'if (!ws_calls_live_somewhere() || !ws_calls_ready() || !ws_calls_on()) {'), 'turned off, no ring is offered, the file check still first');
}

function test_workspace_calls_faults_the_ring_tone_resumes()
{
	// The card and its tone are the panel's, on every screen (CRE2).
	$start = workspace_calls_faults_test_function('assets/js/pg_call_ring.js', 'toneStart');
	$context = workspace_calls_faults_test_function('assets/js/pg_call_ring.js', 'toneContext');

	pg_assert_true(strpos($start, 'toneContext()') !== false, 'each ring takes its context through toneContext()');
	pg_assert_true(strpos($context, '.resume()') !== false, 'which resumes a suspended context');
	pg_assert_true(strpos($context, "addEventListener('pointerdown'") !== false && strpos($context, "addEventListener('keydown'") !== false, 'and again on the page\'s next click or key');
}

function test_workspace_calls_faults_the_ring_counts_from_the_answer()
{
	$begin = workspace_calls_faults_test_function('assets/js/workspace_calls.js', 'begin');
	$answer = strpos($begin, 'mine.id = result.call_id;');

	pg_assert_true($answer !== false, 'the start\'s answer is read');
	pg_assert_true(strpos($begin, 'mine.since = Date.now();', $answer) !== false, 'the caller\'s 45 seconds start once the start answers, after the permission prompt');
}
