<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Call back and calling from a person (call_lines.php,
 * call_notice.php, workspace_calls.js): who is offered Call back or Call
 * again on a missed or declined call's line, the bell's and the inbox's
 * Call back address, the address that starts a call once its conversation
 * opens, and who a person's card, People and the Direct messages list offer
 * Voice call and Video call for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Runs the script after workspace_calls.js under node and returns what it
// printed as JSON; false when node is missing.
function workspace_call_back_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwscb');

	if ($file === false) {
		return false;
	}

	$stub = "var window = { addEventListener: function () {} }; var navigator = {}; var document = {};\n";
	file_put_contents($file, $stub . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js') . "\nvar C = window.PGWsCalls;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_call_back_line_offer()
{
	$call = array('id' => 11, 'channel_id' => 7, 'started_by' => 3, 'kind' => 'voice');

	pg_assert_same(array('kind' => 'voice', 'again' => false), ws_call_back_offer($call, 4, true, true), 'the person called reads Call back, a voice call');
	pg_assert_same(array('kind' => 'voice', 'again' => true), ws_call_back_offer($call, 3, true, true), 'the caller reads Call again');
	pg_assert_same('video', ws_call_back_offer(array('kind' => 'video') + $call, 4, true, true)['kind'], 'a video call is called back with video');
	pg_assert_same(null, ws_call_back_offer($call, 4, false, true), 'nothing while calls are off');
	pg_assert_same(null, ws_call_back_offer($call, 4, true, false), 'nothing for a reader who may not write there');
	pg_assert_same(null, ws_call_back_offer(null, 4, true, true), 'nothing for a line whose call is gone');
	pg_assert_same(null, ws_call_back_offer($call, 0, true, true), 'nothing for nobody');
}

function test_workspace_call_back_line_tied_to_its_call()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/call_lines.php');

	pg_assert_same('call_line', WS_CALL_LINE_REF, 'a line is tied to its call by a ws_refs row of its own type');
	pg_assert_true(strpos($source, "if ((\$line !== 'ended') && (\$line_id > 0))") !== false, 'only a missed or declined line is tied');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php'), "'call_back'   => (\$deleted || !\$can_post) ? null") !== false, 'a message carries the offer for a reader who may write, never on a deleted line');
}

function test_workspace_call_back_notice_address()
{
	pg_assert_same('/p/workspace.php?channel=7&call=voice', ws_call_notice_back_url('missed', 'voice', 7, '/p/'), 'a missed call is called back in its conversation');
	pg_assert_same('/p/workspace.php?channel=7&call=video', ws_call_notice_back_url('missed', 'video', 7, '/p/'), 'with its kind');
	pg_assert_same('', ws_call_notice_back_url('ringing', 'voice', 7, '/p/'), 'not while it rings');
	pg_assert_same('', ws_call_notice_back_url('answered', 'voice', 7, '/p/'), 'not once answered');
	pg_assert_same('', ws_call_notice_back_url('ended', 'voice', 7, '/p/'), 'not a group\'s call');
	pg_assert_same('', ws_call_notice_back_url('missed', 'voice', 0, '/p/'), 'not without its conversation');
}

function test_workspace_call_back_address_kind()
{
	pg_assert_same('voice', ws_call_address_kind(array('channel' => '7', 'call' => 'voice')), 'a voice call asked by address');
	pg_assert_same('video', ws_call_address_kind(array('direct' => '4', 'call' => 'video')), 'a video call asked by address');
	pg_assert_same('', ws_call_address_kind(array('call' => 'screen')), 'another word asks nothing');
	pg_assert_same('', ws_call_address_kind(array('channel' => '7')), 'nor does no word');
	pg_assert_same('', ws_call_address_kind(array('call' => array('voice'))), 'nor a list');
}

function test_workspace_call_back_wiring()
{
	$workspace = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace.php');
	$strings = ws_call_js_strings();

	pg_assert_true(strpos($workspace, "ws_call_address_kind(\$_GET)") !== false, '?direct=N keeps the call asked when it leads to the conversation');
	pg_assert_true(isset($strings['call_back'], $strings['call_again']), 'the screen has the buttons\' words');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php'), "'call_back' => \$display['call_back']") !== false, 'the bell\'s row carries the address');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'), "call_back: lang('Call back')") !== false, 'the bell draws Call back');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php'), "'Call back' => lang('Call back')") !== false, 'and has its word in the reader\'s language (pgLang())');
}

function test_workspace_call_back_browser_parts()
{
	$got = workspace_call_back_test_run(<<<'JS'
var person = { id: 4, name: 'Ben' };
function copy(o, change) { var c = {}; Object.keys(o).forEach(function (k) { c[k] = o[k]; }); Object.keys(change).forEach(function (k) { c[k] = change[k]; }); return c; }
console.log(JSON.stringify({
	person: C.personCalls(person, 3, true),
	me: C.personCalls(person, 4, true),
	off: C.personCalls(person, 3, false),
	guest: C.personCalls(copy(person, { guest: true }), 3, true),
	gone: C.personCalls(copy(person, { gone: true }), 3, true),
	agent: C.personCalls(copy(person, { agent: true }), 3, true),
	app: C.personCalls(copy(person, { app: true }), 3, true),
	read_only: C.personCalls(copy(person, { read_only: true }), 3, true),
	none: C.personCalls(null, 3, true),
	no_id: C.personCalls({ name: 'X' }, 3, true),
	pending_here: C.pendingFor({ channelId: 7, kind: 'voice', until: 2000 }, 7, 1500),
	pending_other: C.pendingFor({ channelId: 7, kind: 'voice', until: 2000 }, 8, 1500),
	pending_late: C.pendingFor({ channelId: 7, kind: 'voice', until: 2000 }, 7, 2001),
	pending_none: C.pendingFor(null, 7, 1500)
}));
JS
	);

	if ($got === false) {
		pg_assert_true(true, 'node is not installed: the browser parts are checked in CI');
		return;
	}

	pg_assert_true(is_array($got), 'workspace_calls.js runs under node');
	pg_assert_true($got['person'], 'a colleague is offered Voice call and Video call');
	pg_assert_false($got['me'], 'never oneself');
	pg_assert_false($got['off'], 'nobody while calls are off');
	pg_assert_false($got['guest'], 'not a guest');
	pg_assert_false($got['gone'], 'not somebody who left the team');
	pg_assert_false($got['agent'], 'not an agent');
	pg_assert_false($got['app'], 'not an application');
	pg_assert_false($got['read_only'], 'not in a direct message the reader may no longer write in');
	pg_assert_false($got['none'], 'nobody without a person');
	pg_assert_false($got['no_id'], 'nor without an id');
	pg_assert_true($got['pending_here'], 'a call asked starts in its conversation');
	pg_assert_false($got['pending_other'], 'not in another');
	pg_assert_false($got['pending_late'], 'not once its time is over');
	pg_assert_false($got['pending_none'], 'nothing asked, nothing started');
}
