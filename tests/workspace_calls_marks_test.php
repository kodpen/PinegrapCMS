<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the muted and camera marks on every tile of a Workspace call and
 * the camera turned on in a voice call (includes/workspace/calls.php and
 * assets/js/workspace_calls.js): the mute, unmute, camoff and camon signal
 * kinds, which members the call part names, the keep-alive that renews
 * them, the tile's state and the camera's line.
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

function test_workspace_calls_marks_kinds_go_to_nobody()
{
	$from = array('id' => 10, 'call_id' => 1, 'left_at' => 0);

	foreach (array('mute', 'unmute', 'camoff', 'camon') as $kind) {
		pg_assert_true(in_array($kind, ws_call_signal_kinds(), true), $kind . ' is a signal kind');
		pg_assert_same('', ws_call_signal_check($from, null, $kind, ''), $kind . ' needs no addressee');
		pg_assert_true(ws_call_signal_to_nobody($kind), $kind . ' goes to nobody');
		pg_assert_true(strlen($kind) <= 16, $kind . ' fits ws_call_signals.kind (VARCHAR 16): no schema change');
	}

	pg_assert_true(WS_CALL_MARK_LIFE > 2 * 30, 'the browser renews its marks every 30 seconds: two renewals may be late before one lapses');
}

function test_workspace_calls_marks_whose_marks_hold()
{
	$now = 1700000000;
	$live = array(10, 11, 12);
	$mark = function ($member, $kind, $ago) use ($now) {
		return array('from_member_id' => $member, 'kind' => $kind, 'created_at' => $now - $ago);
	};
	$states = function ($marks) use ($live, $now) {
		return ws_call_states_from($marks, $live, $now);
	};

	pg_assert_same(array('hands' => array(), 'muted' => array(), 'cameras_off' => array(), 'cameras_on' => array()), $states(array()), 'no mark: nothing held');
	pg_assert_same(array(11), $states(array($mark(11, 'mute', 5)))['muted'], 'a member is muted');
	pg_assert_same(array(), $states(array($mark(11, 'unmute', 2), $mark(11, 'mute', 5)))['muted'], 'its newest mark decides: unmuted');
	pg_assert_same(array(10, 12), $states(array($mark(12, 'mute', 1), $mark(11, 'unmute', 2), $mark(10, 'mute', 4)))['muted'], 'each member\'s mark is its own, in member order');
	pg_assert_same(array(), $states(array($mark(13, 'mute', 1)))['muted'], 'one no longer in the call is not named');
	pg_assert_same(array(), $states(array($mark(11, 'mute', WS_CALL_MARK_LIFE)))['muted'], 'a mark not renewed in time lapses (a closed tab)');

	$cameras = $states(array($mark(10, 'camon', 1), $mark(11, 'camoff', 2), $mark(10, 'camoff', 3), $mark(12, 'camoff', 4), $mark(12, 'camon', 9)));

	pg_assert_same(array(11, 12), $cameras['cameras_off'], 'camoff and camon are one mark: each member\'s newest decides');
	pg_assert_same(array(10), $cameras['cameras_on'], 'a camera turned on again');

	$mixed = $states(array($mark(10, 'mute', 1), $mark(10, 'hand', 2), $mark(10, 'camoff', 3)));

	pg_assert_same(array(10), $mixed['hands'], 'a hand beside other marks still counts');
	pg_assert_same(array(10), $mixed['muted'], 'a mute beside a newer hand still counts');
	pg_assert_same(array(10), $mixed['cameras_off'], 'a camera mark beside a newer mute still counts');
	pg_assert_same(array(11), ws_call_hands_from(array($mark(11, 'hand', 5)), $live, $now), 'the hands keep their reader');
}

function test_workspace_calls_marks_the_server_reads_them()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/calls.php');

	pg_assert_true(preg_match('/\nfunction ws_call_states\(\$call_id, \$members\)\n\{\n(.*?)\n\}\n/s', $source, $match) === 1, 'ws_call_states() is there');
	pg_assert_same(1, substr_count($match[1], 'db_items('), 'the hands and the marks come in one query: a read in a call costs no more queries');
	pg_assert_true(strpos($match[1], 'body') === false, 'the marks are read from their kinds, never from a body');

	$call = array('id' => 5, 'channel_id' => 7, 'kind' => 'voice', 'started_by' => 3, 'started_at' => 1700000000, 'state' => 'live');
	$members = array(array('id' => 10, 'user_id' => 3, 'guest_id' => 0, 'joined_at' => 1700000000));
	$present = ws_call_present($call, $members, array(), array(), array(), array('muted' => array('10'), 'cameras_off' => array(), 'cameras_on' => array(10)));

	pg_assert_same(array(10), $present['muted'], 'the call part names the muted');
	pg_assert_same(array(), $present['cameras_off'], 'and the cameras turned off');
	pg_assert_same(array(10), $present['cameras_on'], 'and a voice call\'s cameras turned on');
	pg_assert_same(array(), ws_call_present($call, $members, array())['muted'], 'none: an empty list');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_calls.php');
	pg_assert_false(isset(ws_api_call_present($present)['call']['muted']), 'the API\'s call route does not name the marks');
}

function test_workspace_calls_marks_texts()
{
	$strings = ws_call_js_strings();

	pg_assert_same(lang(array('string' => '{var:1} is muted', 'vars' => '{1}')), $strings['call_muted_of'] ?? null, 'the muted mark names its member');
	pg_assert_same(lang(array('string' => '{var:1}\'s camera is off', 'vars' => '{1}')), $strings['call_camera_off_of'] ?? null, 'the camera mark names its member');
	pg_assert_same(lang('Your camera is off'), $strings['call_camera_off_self'] ?? null, 'one\'s own camera mark');
}

// Runs one script under node with the browser part loaded; '' without node.
function workspace_calls_marks_test_node($script)
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return '';
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmarks');
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	file_put_contents($file, "var window = { addEventListener: function () {} };\nvar navigator = {};\n" . $source . "\nvar C = window.PGWsCalls;\n" . $script);
	$out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	@unlink($file);

	return trim($out);
}

function test_workspace_calls_marks_browser_parts()
{
	$out = workspace_calls_marks_test_node(implode("\n", array(
		"var states = { muted: [11], cameras_off: [11], cameras_on: [12] };",
		"console.log(JSON.stringify([",
		"  C.keepAlive(false, false, false, ''), C.keepAlive(false, false, true, ''), C.keepAlive(true, true, true, 'camoff'), C.keepAlive(false, false, false, 'camon'),",
		"  C.cameraRenew('video', false), C.cameraRenew('video', true), C.cameraRenew('voice', true), C.cameraRenew('voice', false),",
		"  C.tileState('video', 11, states), C.tileState('video', '12', states), C.tileState('voice', 11, states), C.tileState('voice', 12, states), C.tileState('voice', 12, null),",
		"  C.cameraSlot(['2', '1', '0']), C.cameraSlot([]), C.screenSlot(['2', '1', '0'])",
		"]));",
	)));

	if ($out === '') {
		pg_assert_true(true, 'node is not installed: the browser parts are checked in CI');
		return;
	}

	pg_assert_same(
		'[["ping"],["mute"],["share","hand","mute","camoff"],["camon"],"","camoff","","camon",'
		. '{"muted":true,"cameraOff":true,"picture":false},{"muted":false,"cameraOff":false,"picture":true},'
		. '{"muted":true,"cameraOff":false,"picture":false},{"muted":false,"cameraOff":false,"picture":true},{"muted":false,"cameraOff":false,"picture":false},'
		. '0,-1,1]',
		$out,
		'the keep-alive renews a muted microphone and the camera\'s state that is not the call\'s own; a video call\'s tile shows the struck camera, a voice call\'s the picture once its camera is on; the camera rides the first video line, the screen the second'
	);
}

function test_workspace_calls_marks_browser_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_true(strpos($js, "send(0, on ? 'mute' : 'unmute', '');") !== false, 'mute and unmute go as marks to nobody');
	pg_assert_true(strpos($js, "send(0, off ? 'camoff' : 'camon', '');") !== false, 'the camera goes as a mark too');
	pg_assert_true(strpos($js, "mine.states = { muted: part.call.muted || [], cameras_off: part.call.cameras_off || [], cameras_on: part.call.cameras_on || [] };") !== false, 'the others\' marks come from the call part');
	pg_assert_true(strpos($js, "mark('bi-mic-mute-fill', '')") !== false && strpos($js, "mark('bi-camera-video-off-fill', '')") !== false, 'each tile carries the muted and camera marks');
	pg_assert_true(strpos($js, "markLabel(held.tile.mutedMark, t('call_muted_of', name));") !== false && strpos($js, "markLabel(held.tile.cameraMark, t('call_camera_off_of', name));") !== false, 'the marks\' labels name their member');
	pg_assert_true(strpos($js, "held.cam = pc.addTransceiver('video', { direction: 'sendrecv', streams: [mine.stream] });") !== false, 'a voice call\'s offer keeps a camera line, so a camera turned on needs no new offer');
	pg_assert_true(strpos($js, "cam.direction = 'sendrecv';") !== false, 'the answerer sends on the camera line too');
	pg_assert_true(strpos($js, "mine.cameraButton = makeButton('pg-icon-button', '', 'bi-camera-video-off', t('call_camera_on'));") !== false, 'a voice call\'s window has the camera button, off at first');
	pg_assert_true(strpos($js, 'track.stop();') !== false && strpos($js, 'function voiceCamera(mine, on)') !== false, 'a voice call\'s camera is let go when turned off');

	foreach (array('backend.min.css', 'workspace_guest.css') as $sheet) {
		$css = isset(pg_css_bundles()['assets/css/' . $sheet]) ? pg_test_css_bundle_text('assets/css/' . $sheet) : (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/' . $sheet);

		pg_assert_true(strpos($css, '.ws-call-tile-mark.is-quiet {') !== false, $sheet . ' draws the muted and camera marks');
		pg_assert_true(strpos($css, '.ws-call[data-kind="voice"] .ws-call-tile.is-camera-on .ws-call-video {') !== false, $sheet . ' shows a voice call\'s camera picture');
	}
}

function test_workspace_calls_marks_a_track_plays_in_its_own_element()
{
	$out = workspace_calls_marks_test_node(implode("\n", array(
		"console.log(JSON.stringify([",
		"  C.trackPlace('audio', '', true), C.trackPlace('audio', '', false),",
		"  C.trackPlace('video', '', true), C.trackPlace('video', 'camera', true), C.trackPlace('video', 'camera', false),",
		"  C.trackPlace('video', 'screen', false), C.trackPlace('video', 'screen', true), C.trackPlace('video', '', false)",
		"]));",
	)));

	if ($out === '') {
		pg_assert_true(true, 'node is not installed: the browser parts are checked in CI');
		return;
	}

	pg_assert_same(
		'["sound","sound","picture","picture","picture","screen","screen","screen"]',
		$out,
		'a member\'s sound never shares an element with a picture: the camera\'s line alone feeds the picture, any other video line without a stream is the screen'
	);
}

function test_workspace_calls_marks_the_sound_waits_for_no_picture()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_true(strpos($js, "var sound = id ? el('audio', 'ws-call-sound') : null;") !== false, 'each other member\'s tile has an element for the sound alone');
	pg_assert_true(strpos($js, 'video.muted = true;' . "\n" . '        node.appendChild(video);') !== false, 'the picture\'s element is silent, so the browser never holds it back and no sound plays twice');
	pg_assert_true(strpos($js, 'soundPlay(mine, held.tile.sound);') !== false, 'the sound\'s own element is started');
	pg_assert_true(strpos($js, 'soundPlay(mine, held.tile.video)') === false, 'the picture\'s element never carries the sound');
	pg_assert_true(strpos($js, 'sinkSet(sound, mine.speaker);') !== false && strpos($js, 'sinkSet(mine.peers[id].tile.sound, deviceId);') !== false, 'the chosen speaker plays the sound\'s element');
	pg_assert_true(strpos($js, "mine.node.querySelectorAll('audio, video')") !== false, 'the sound plays on where the window moves');
}
