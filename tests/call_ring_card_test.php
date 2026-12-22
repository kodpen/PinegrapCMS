<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card of a Workspace call on every panel screen
 * (assets/js/pg_call_ring.js): its pure parts under node (the rings shown
 * and gone, which look is heard, the 5 s look while a call is live, the
 * mark Accept leaves for the Workspace's tab), the look's answer (the
 * card's words, the sound switch's key) and the wiring of the bell's look,
 * the panel's worker, the bundle and the Workspace.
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
require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

// Runs the script after pg_call_ring.js under node and returns what it
// printed as JSON; false when node is missing.
function call_ring_card_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgring');

	if ($file === false) {
		return false;
	}

	$stub = "var window = { addEventListener: function () {} }; var navigator = {}; var document = {};\n";
	file_put_contents($file, $stub . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_call_ring.js') . "\nvar R = window.PGCallRing;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_call_ring_card_browser_parts()
{
	$got = call_ring_card_test_run(<<<'JS'
var ring = { call_id: 7, channel_id: 4, kind: 'video', caller: 'Ayşe' };
var mark = R.markWrite(ring, 100000);
console.log(JSON.stringify({
	show: R.toShow([{ call_id: 1 }, { call_id: 2 }, { call_id: 3 }, { call_id: 4 }], { 1: {} }, { 2: true }, 3),
	gone: R.gone([{ call_id: 2 }], { 1: {}, 2: {} }),
	channel: R.heeds('channel', 99000, 100000),
	frame_held: R.heeds('frame', 95000, 100000),
	frame_free: R.heeds('frame', 85000, 100000),
	frame_never: R.heeds('frame', 0, 100000),
	live: R.nextLook(true),
	idle: R.nextLook(false),
	read: R.markRead(mark, 130000),
	old: R.markRead(mark, 160001),
	future: R.markRead(mark, 99000),
	junk: R.markRead('{', 100000),
	empty: R.markRead(null, 100000),
	no_call: R.markRead(JSON.stringify({ call_id: 0, channel_id: 4, at: 100000 }), 100000),
	voice: R.markRead(JSON.stringify({ call_id: 5, channel_id: 4, kind: 'other', at: 100000 }), 100000).kind,
	url: R.workspaceUrl('12x'),
	ends: [R.ringLasts({ ends_in: 30 }), R.ringLasts({ ends_in: 0 }), R.ringLasts({ ends_in: -5 }), R.ringLasts({ ends_in: 999 }), R.ringLasts({})]
}));
JS
	);

	if ($got === false) {
		pg_assert_true(true, 'node is not installed: the card\'s parts are checked in CI');
		return;
	}

	pg_assert_true(is_array($got), 'pg_call_ring.js runs under node');
	pg_assert_same(array(array('call_id' => 4)), $got['show'], 'a ring shows once, never after an answer here, never for the call this screen is in');
	pg_assert_same(array(1), $got['gone'], 'a ring no longer in the look goes');
	pg_assert_true($got['channel'], 'the channel screen\'s look is always heard');
	pg_assert_false($got['frame_held'], 'the bell\'s look is not heard while the channel screen\'s spoke in the last 10 s');
	pg_assert_true($got['frame_free'], 'it is once the channel screen\'s look stopped');
	pg_assert_true($got['frame_never'], 'and on a screen with no channel open');
	pg_assert_same(5000, $got['live'], 'the page looks every 5 s while a call is live');
	pg_assert_same(0, $got['idle'], 'and has no look of its own otherwise');
	pg_assert_same(array('call_id' => 7, 'channel_id' => 4, 'kind' => 'video', 'caller' => 'Ayşe', 'group' => false, 'channel' => ''), $got['read'], 'the mark hands the ring over within a minute');
	pg_assert_same(null, $got['old'], 'a mark older than a minute is nothing');
	pg_assert_same(null, $got['future'], 'nor one from the future');
	pg_assert_same(null, $got['junk'], 'nor an unreadable one');
	pg_assert_same(null, $got['empty'], 'nor none');
	pg_assert_same(null, $got['no_call'], 'nor one of no call');
	pg_assert_same('voice', $got['voice'], 'a kind not known reads as a voice call');
	pg_assert_same('workspace.php?channel=12', $got['url'], 'Accept opens the conversation, never a join by address');
	pg_assert_same(array(30000, 0, 0, 45000, 45000), $got['ends'], 'a card goes when its ring ends, even with no look running (a hidden tab), never later than the 45 s ring');
}

// The rings carry the card's words, the notification's while it rings.
function test_call_ring_card_words()
{
	$words = ws_call_notice_words('ringing', 'video', 'Ayşe');

	pg_assert_same(lang(array('string' => '{var:1} is calling you', 'vars' => 'Ayşe')), $words['title']);
	pg_assert_same(lang('Video call'), $words['body']);

	$source = pg_test_function_source('ws_call_rings_for');

	pg_assert_contains("ws_call_notice_words('ringing'", $source, 'the rings are worded as the notification');
	pg_assert_contains("'title'", $source);
	pg_assert_contains("'body'", $source);
	pg_assert_contains("'ends_in'", $source, 'each ring says when it ends');
}

// The tones outside the Workspace follow the Workspace's own sound switch.
function test_call_ring_card_sound_key()
{
	pg_assert_same('ws-sound:/pg/api.php:5', ws_call_sound_key('/pg/api.php', 5));

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("var SOUND_KEY = 'ws-sound';", $script, 'the Workspace keeps the switch under the same name');
	pg_assert_contains("return SOUND_KEY + ':' + String(site || '') + ':' + String(viewer || 0);", $script, 'and composes its key the same way');
}

// The look's answer: nothing while no call is live, the Workspace's code
// not loaded for it; the team's people only.
function test_call_ring_card_look()
{
	$panel = pg_test_function_source('pg_panel_call_look');

	pg_assert_true(strpos($panel, 'is_file($stamp)') < strpos($panel, 'bootstrap.php'), 'the stamp is looked at before the Workspace is loaded');
	pg_assert_contains("'/data/temp/ws_calls_live'", $panel, 'the stamp of calls.php');
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/ws_calls_live', ws_calls_stamp_path(), 'the same file');

	$look = pg_test_function_source('ws_call_frame_look');

	pg_assert_true(strpos($look, 'ws_calls_live_somewhere()') < strpos($look, 'db_value('), 'no query while no call is live');
	pg_assert_contains("empty(\$viewer['member'])", $look, 'a site member is never told');
	pg_assert_contains('ws_calls_on()', $look, 'nothing with calls switched off');

	$handler = pg_test_function_source('pg_panel_check_unread_notifications');

	pg_assert_contains("\$response['calls'] = \$calls;", $handler, 'the bell\'s look carries the calls part');
}

// The wiring: one script on every panel screen, fed by the bell's look and
// the worker; the Workspace hands its rings to it.
function test_call_ring_card_wiring()
{
	pg_assert_contains('assets/js/pg_call_ring.js', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/backend.txt'), 'served in backend.min.js on every panel screen');

	$backend = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains('window.PGCallRing.frame(response.calls || null);', $backend, 'the bell\'s look hands its calls part over');

	$worker = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/sw.js');

	pg_assert_contains('tellCallRings(items);', $worker, 'the worker tells the pages of a call');
	pg_assert_contains("client.postMessage({ pg: 'call-ring' });", $worker);

	$ring = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_call_ring.js');

	pg_assert_contains("event.data.pg === 'call-ring'", $ring, 'the pages look at once');
	pg_assert_contains("window.pgUI.hostLayer(stack);", $ring, 'the card sits above an open dialog or drawer');
	pg_assert_contains("window.open(workspaceUrl(ring.channel_id), '_blank', 'noopener');", $ring, 'Accept elsewhere opens a new tab');
	pg_assert_false(strpos($ring, '.focus(') !== false, 'the card takes no focus');
	pg_assert_false(strpos($ring, "'Escape'") !== false, 'Escape does not decline');

	foreach (array('Decline', 'Accept') as $key) {
		pg_assert_contains("'" . $key . "' => lang('" . $key . "')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php'), 'the button ' . $key . ' is translated for the panel');
	}

	$calls = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_contains("window.PGCallRing.take(supported() ? list : [], 'channel');", $calls, 'the channel screen\'s rings go to the one card');
	pg_assert_contains('window.PGCallRing.claim();', $calls, 'the Workspace joins the call accepted on another screen');
	pg_assert_false(strpos($calls, 'ws-call-ring') !== false, 'the Workspace draws no card of its own');

	$workspace = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('window.PGWsCalls.ringReady(callHooks());', $workspace, 'every Workspace screen takes the card');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains('.pg-call-rings {', $css);
	pg_assert_false(strpos($css, '.ws-call-ring') !== false, 'the old card\'s rules are gone');
}

// A group's card: shown once a call in this browser, silent, with Join and
// a close cross; its Join hands the channel's name over as Accept does.
function test_call_ring_card_group_parts()
{
	$got = call_ring_card_test_run(<<<'JS'
var one = R.seenWrite(null, 7, 100000);
var two = R.seenWrite(one, 8, 200000);
var again = R.seenWrite(two, 7, 300000);
var many = null;
for (var i = 1; i <= 25; i++) { many = R.seenWrite(many, i, 100000 + i); }
console.log(JSON.stringify({
	one: R.seenRead(one, 100000),
	two: R.seenRead(two, 200000),
	later: R.seenRead(two, 100000 + 600001),
	again: JSON.parse(again).length,
	many: JSON.parse(many).length,
	junk: R.seenRead('{', 100000),
	not_list: R.seenRead('{"id":7}', 100000),
	mark: R.markRead(R.markWrite({ call_id: 9, channel_id: 4, kind: 'voice', caller: 'Ada', group: true, channel: '#team' }, 100000), 100000)
}));
JS
	);

	if ($got === false) {
		pg_assert_true(true, 'node is not installed: the card\'s parts are checked in CI');
		return;
	}

	pg_assert_same(array(7 => true), $got['one'], 'a shown group call is remembered');
	pg_assert_same(array(7 => true, 8 => true), $got['two']);
	pg_assert_same(array(8 => true), $got['later'], 'for ten minutes');
	pg_assert_same(2, $got['again'], 'one entry a call');
	pg_assert_same(20, $got['many'], 'twenty at most');
	pg_assert_same(array(), $got['junk'], 'an unreadable list is none');
	pg_assert_same(array(), $got['not_list']);
	pg_assert_same(array('call_id' => 9, 'channel_id' => 4, 'kind' => 'voice', 'caller' => 'Ada', 'group' => true, 'channel' => '#team'), $got['mark'], 'Join elsewhere hands the group call over');

	$ring = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_call_ring.js');
	$group = substr($ring, strpos($ring, 'function groupCard('), 2000);

	pg_assert_contains("lang('Join')", $group, 'the card joins');
	pg_assert_contains("lang('Close')", $group, 'and closes');
	pg_assert_false(strpos($group, "lang('Decline')") !== false, 'no Decline');
	pg_assert_contains("if (!ring.group) {\n                toneStart();", $ring, 'no tones for a group');
	pg_assert_contains('host.showing(ring.channel_id)', $ring, 'not on the channel screen of its channel');

	$calls = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_contains('!!ring.group);', $calls, 'Join opens a group\'s window');
	pg_assert_contains('showing: function (channelId) {', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	pg_assert_contains(".pg-call-ring-close {", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css'));
}
