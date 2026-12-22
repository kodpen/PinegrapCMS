<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Workspace call's failures and a phone's comforts
 * (assets/js/workspace_calls.js, includes/workspace/calls.php,
 * includes/workspace/calls_settings.php): which sentence each failure of
 * the devices gives, a video call joined with the voice, the microphone's
 * dialog with Try again, a connection that could not be made and the
 * relay's line, a microphone unplugged, the screen kept awake, "Tap to
 * hear" and the Calls card's line while no relay is entered. The browser's
 * pure parts run under node.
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
function workspace_calls_failures_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsfail');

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

function test_workspace_calls_failures_which_sentence_a_device_gives()
{
	$result = workspace_calls_failures_test_run(<<<'JS'
var o = C.deviceOutcome;
console.log(JSON.stringify({
	videoDenied: o('video', 'call_denied', '', false),
	videoNoCamera: o('video', 'call_no_device', 'call_no_camera', false),
	videoNoMic: o('video', 'call_no_device', 'call_no_microphone', false),
	videoNeither: o('video', 'call_no_device', 'call_no_device', false),
	videoBusy: o('video', 'call_device_busy', '', false),
	voiceAfterDenied: o('video', 'call_denied', '', true),
	voiceAfterMissing: o('video', 'call_no_device', 'call_no_microphone', true),
	voiceDenied: o('voice', 'call_denied', '', false),
	voiceMissing: o('voice', 'call_no_device', 'call_no_microphone', false),
	voiceUnlisted: o('voice', 'call_no_device', '', false),
	voiceFailed: o('voice', 'call_device_failed', '', false),
	wordsDenied: C.micAskWords('denied'),
	wordsMissing: C.micAskWords('missing')
}));
JS
	);

	if ($result === false) {
		pg_assert_true(true, 'node is not installed: the browser parts are not run');
		return;
	}

	pg_assert_true(is_array($result), 'workspace_calls.js runs under node');
	pg_assert_same(array('action' => 'voice', 'key' => 'call_voice_camera_denied'), $result['videoDenied'], 'a video call refused joins with the voice: "The camera is not allowed, so you joined with your voice."');
	pg_assert_same(array('action' => 'voice', 'key' => 'call_voice_no_camera'), $result['videoNoCamera'], 'a video call on a device with no camera joins with the voice');
	pg_assert_same(array('action' => 'ask', 'key' => 'missing'), $result['videoNoMic'], 'a video call with no microphone does not join: the dialog');
	pg_assert_same(array('action' => 'toast', 'key' => 'call_no_device'), $result['videoNeither'], 'both listed (a chosen one gone): the general sentence');
	pg_assert_same(array('action' => 'toast', 'key' => 'call_device_busy'), $result['videoBusy'], 'a device busy in another program keeps its sentence');
	pg_assert_same(array('action' => 'ask', 'key' => 'denied'), $result['voiceAfterDenied'], 'the voice refused too: the microphone is not allowed');
	pg_assert_same(array('action' => 'ask', 'key' => 'missing'), $result['voiceAfterMissing'], 'the voice found no microphone');
	pg_assert_same(array('action' => 'ask', 'key' => 'denied'), $result['voiceDenied'], 'a voice call refused: the dialog');
	pg_assert_same(array('action' => 'ask', 'key' => 'missing'), $result['voiceMissing'], 'a voice call with no microphone: the dialog');
	pg_assert_same(array('action' => 'toast', 'key' => 'call_no_device'), $result['voiceUnlisted'], 'the devices could not be listed: the general sentence');
	pg_assert_same(array('action' => 'toast', 'key' => 'call_device_failed'), $result['voiceFailed'], 'anything else stays the Workspace\'s own sentence');
	pg_assert_same(array('title' => 'call_mic_denied', 'text' => 'call_mic_denied_how'), $result['wordsDenied'], 'refused: where the browser allows it');
	pg_assert_same(array('title' => 'call_no_microphone', 'text' => 'call_mic_missing_how'), $result['wordsMissing'], 'missing: plug one in');
}

function test_workspace_calls_failures_a_pair_that_cannot_connect()
{
	$result = workspace_calls_failures_test_run(<<<'JS'
var s = C.pairState;
console.log(JSON.stringify({
	young: s(0, 0, 0, 30000),
	unmade: s(0, 0, 0, 30001),
	unmadeBroken: s(0, 0, 5000, 31000),
	made: s(0, 1000, 0, 90000),
	brokenNow: s(0, 1000, 60000, 80000),
	lost: s(0, 1000, 60000, 90001),
	none: C.pairsOutcome([]),
	allUnmade: C.pairsOutcome(['unmade']),
	allLost: C.pairsOutcome(['lost', 'lost']),
	mixed: C.pairsOutcome(['lost', 'unmade']),
	oneHolds: C.pairsOutcome(['unmade', '']),
	hintUnmade: C.hintKey({ unmade: true, ringing: true, away: true, calledUntil: 0, now: 10 }),
	hintMic: C.hintKey({ unmade: true, micLostUntil: Infinity, calledUntil: 0, now: 10 }),
	hintMicOver: C.hintKey({ micLostUntil: 5, calledUntil: 0, now: 10 }),
	hintCalled: C.hintKey({ micLostUntil: 50, calledUntil: 20, now: 10 }),
	silentNew: C.pairSilent(true, 1000, 0, 11000),
	silent: C.pairSilent(true, 1000, 0, 11001),
	flowing: C.pairSilent(true, 1000, 15000, 20000),
	stopped: C.pairSilent(true, 1000, 15000, 25001),
	backUp: C.pairSilent(true, 30000, 15000, 35000),
	notConnected: C.pairSilent(false, 1000, 0, 90000),
	neverUp: C.pairSilent(true, 0, 0, 90000),
	hintSilent: C.hintKey({ silent: true, ringing: true, away: true, calledUntil: 0, now: 10 }),
	hintUnmadeFirst: C.hintKey({ unmade: true, silent: true, calledUntil: 0, now: 10 }),
	heldBack: C.soundHeldBack({ name: 'NotAllowedError' }),
	aborted: C.soundHeldBack({ name: 'AbortError' }),
	nothing: C.soundHeldBack(null),
	otherGaveUp: C.unmadeKey('call_ended', false, 28000),
	hungUpEarly: C.unmadeKey('call_ended', false, 10000),
	talked: C.unmadeKey('call_ended', true, 60000),
	declined: C.unmadeKey('call_declined', false, 60000)
}));
JS
	);

	if ($result === false) {
		pg_assert_true(true, 'node is not installed: the browser parts are not run');
		return;
	}

	pg_assert_same('', $result['young'], 'a connection 30 s old may still come');
	pg_assert_same('unmade', $result['unmade'], 'past 30 s never made: unmade');
	pg_assert_same('unmade', $result['unmadeBroken'], 'a connection that failed before it was ever made is unmade, not lost');
	pg_assert_same('', $result['made'], 'a made connection holds');
	pg_assert_same('', $result['brokenNow'], 'broken a moment: not yet lost');
	pg_assert_same('lost', $result['lost'], 'broken past 30 s after it was made: lost');
	pg_assert_same('', $result['none'], 'nobody else yet: the call goes on');
	pg_assert_same('call_unmade', $result['allUnmade'], 'a call of two whose pair never connected ends with the blocked network\'s sentence');
	pg_assert_same('call_lost', $result['allLost'], 'every connection lost: "The connection was lost."');
	pg_assert_same('call_unmade', $result['mixed'], 'one of them never made: the blocked network\'s sentence');
	pg_assert_same('', $result['oneHolds'], 'a group goes on while one connection holds');
	pg_assert_same('call_unmade', $result['hintUnmade'], 'the group\'s window says it under its head');
	pg_assert_same('call_mic_lost', $result['hintMic'], 'an unplugged microphone is said first, till another one is taken');
	pg_assert_same('', $result['hintMicOver'], 'and goes after a while');
	pg_assert_same('call_called_you', $result['hintCalled'], 'a call missed while busy keeps the first place');
	pg_assert_same(false, $result['silentNew'], 'connected 10 s with nothing yet: not said yet');
	pg_assert_same(true, $result['silent'], 'connected past 10 s and no packet arrived: nothing comes through');
	pg_assert_same(false, $result['flowing'], 'packets arriving: it holds');
	pg_assert_same(true, $result['stopped'], 'packets stopped 10 s ago: said again');
	pg_assert_same(false, $result['backUp'], 'connected again a moment ago: counted from then');
	pg_assert_same(false, $result['notConnected'], 'a pair not connected is the unmade or lost rule\'s');
	pg_assert_same(false, $result['neverUp'], 'never connected: not this rule');
	pg_assert_same('call_no_media', $result['hintSilent'], 'the window\'s line says no sound or picture comes through');
	pg_assert_same('call_unmade', $result['hintUnmadeFirst'], 'a pair never made is said first');
	pg_assert_true($result['heldBack'] === true, 'a sound the browser holds back shows "Tap to hear"');
	pg_assert_false($result['aborted'], 'a play cut short by a new picture does not');
	pg_assert_false($result['nothing'], 'nor no error');
	pg_assert_same('call_unmade', $result['otherGaveUp'], 'the other side gave up on the same blocked pair a moment earlier: the same sentence here');
	pg_assert_same('call_ended', $result['hungUpEarly'], 'hung up while still connecting: the call ended');
	pg_assert_same('call_ended', $result['talked'], 'a call that connected ended as ever');
	pg_assert_same('call_declined', $result['declined'], 'other endings keep their words');
}

function test_workspace_calls_failures_texts()
{
	$strings = ws_call_js_strings();
	$texts = array(
		'call_voice_no_camera'     => 'No camera was found, so you joined with your voice.',
		'call_voice_camera_denied' => 'The camera is not allowed, so you joined with your voice.',
		'call_mic_denied'          => 'The microphone is not allowed.',
		'call_ask_again'           => 'Try again',
		'call_ask_cancel'          => 'Cancel',
		'call_mic_lost'            => 'Your microphone was disconnected.',
		'call_tap_to_hear'         => 'Tap to hear',
		'call_unmade'              => 'The connection could not be made. One of the two networks blocks a direct connection.',
		'call_relay'               => 'A relay (TURN) in Site Settings › Channels › Calls lets such calls through.',
	);

	foreach ($texts as $key => $english) {
		pg_assert_same(lang($english), $strings[$key] ?? null, $key . ' is given to the screen through lang()');
	}

	foreach (array('call_camera_none', 'call_mic_denied_how', 'call_mic_missing_how', 'call_ask_close', 'call_unmade_title', 'call_unmade_why', 'call_relay_link', 'call_no_microphone') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), $key . ' is given to the screen');
	}

	pg_assert_same(lang('Allow the microphone with the icon at the left of the browser\'s address bar, then try again.'), $strings['call_mic_denied_how'], 'the refused microphone\'s dialog says where to allow it');
}

function test_workspace_calls_failures_the_relay_link_only_for_the_card_s_people()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	pg_assert_true(strpos($source, "'relay' => ws_calls_settings_allowed(\$viewer) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('workspace_channels', 'pgset-ws-calls') : ''") !== false, 'the screen\'s config names the Calls card only to who may open it');
	pg_assert_true(ws_calls_settings_allowed(array('member' => 1, 'settings' => 1)), 'a member with the settings right reads the link');
	pg_assert_false(ws_calls_settings_allowed(array('member' => 1, 'settings' => 0)), 'a member without it does not');

	$guest = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	pg_assert_true(strpos($guest, 'relay') === false, 'the guest page never gives the call a link to the Calls card');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_true(strpos($js, "relay: (CFG.calls && CFG.calls.relay) || ''") !== false, 'the Workspace hands the link to the call');
}

function test_workspace_calls_failures_browser_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_true(strpos($js, "return asked('voice', true).then(function (got) {") !== false, 'a video call without its camera asks again for the voice alone');
	pg_assert_true(strpos($js, "held.cam = pc.addTransceiver('video', { direction: 'recvonly' });") !== false, 'joined with the voice, its offer keeps the camera\'s line, so the screen\'s stays second');
	pg_assert_true(strpos($js, "if ((chosen.cameraOff || mine.voiceOnly || mine.effectDown) && (mine.kind === 'video')) {") !== false, 'joined with the voice, the others see the camera\'s mark');
	pg_assert_true(strpos($js, "begin(channelId, kind, callId, name, group, again);") !== false, 'Try again asks the browser again');
	pg_assert_true(strpos($js, "box.setAttribute('role', 'alertdialog');") !== false && strpos($js, "event.key === 'Escape'") !== false, 'the dialog is named for the screen reader and Esc closes it');
	pg_assert_true(strpos($js, "track.addEventListener('ended', function () {") !== false && strpos($js, "useDevice('audio', '', true);") !== false, 'an unplugged microphone moves to the default one');
	pg_assert_true(strpos($js, "navigator.wakeLock.request('screen')") !== false && strpos($js, "document.addEventListener('visibilitychange', ask);") !== false, 'the screen is kept awake, asked again when the page comes back to sight');
	pg_assert_true(strpos($js, 'mine.wake.release()') !== false, 'and let go when the call ends');
	pg_assert_true(strpos($js, "if (!navigator.wakeLock || !navigator.wakeLock.request) {\n            return;\n        }") !== false, 'where the browser has none, nothing is said');
	pg_assert_true(strpos($js, "soundPlay(mine, held.tile.sound);") !== false && strpos($js, "makeButton('pg-button pg-button-fill ws-call-hear', t('call_tap_to_hear'), 'bi-volume-up')") !== false, 'a held-back sound shows a filled "Tap to hear"');
	pg_assert_true(strpos($js, "soundHeld(mine, false);\n        Object.keys(mine.peers)") !== false, 'the tap hides "Tap to hear" at once: play() may stay pending');
	pg_assert_true(strpos($js, "askDraw({ title: t('call_unmade_title'), text: t('call_unmade_why'), relay: true });") !== false, 'a call that could not connect says why, with the relay\'s line for who may open the card');

	foreach (array('backend.min.css', 'workspace_guest.css') as $sheet) {
		$css = isset(pg_css_bundles()['assets/css/' . $sheet]) ? pg_test_css_bundle_text('assets/css/' . $sheet) : (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/' . $sheet);

		pg_assert_true(strpos($css, '.ws-call-hear {') !== false, $sheet . ' places "Tap to hear" over the tiles');
		pg_assert_true(strpos($css, '.ws-call-ask-wrap {') !== false, $sheet . ' draws the call\'s dialog');
	}
}

function test_workspace_calls_failures_the_calls_card_line()
{
	$settings = array('on' => true, 'stun' => array(), 'turn_url' => array(), 'turn_user' => '', 'secret_set' => false, 'background' => false, 'background_ready' => false);
	$line = lang('No relay is entered. About one pair of people in ten cannot connect directly, as one of the two networks blocks it: their calls need a relay.');

	$html = ws_calls_settings_card_html($settings, true, '/api');
	pg_assert_true(strpos($html, '<div class="pg-field-help mb-5" data-ws-calls-no-relay>' . h($line) . '</div>') !== false, 'no relay entered: the card says about one pair in ten needs it');

	$settings['turn_url'] = array('turn:turn.example.com:3478');
	$html = ws_calls_settings_card_html($settings, true, '/api');
	pg_assert_true(strpos($html, 'data-ws-calls-no-relay hidden>') !== false, 'a relay entered: the line is hidden');
	pg_assert_true(strpos($html, "box.name === \\'ws_calls_turn_url\\'") !== false || strpos($html, "box.name === 'ws_calls_turn_url'") !== false, 'it follows the relay box as it is typed');
}
