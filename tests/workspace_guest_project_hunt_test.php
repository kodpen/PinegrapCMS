<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults a customer meets as the guest of one Workspace channel
 * over a project's weeks (workspace_guest.js, includes/workspace/guests.php):
 * a first request lost on a weak line, a video on an iPhone, words being
 * written while the page draws itself again, an answer to a line far back.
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

/**
 * Runs functions taken from workspace_guest.js between a script's own lines
 * and answers what it printed as JSON, or null where Node is not installed.
 */
function workspace_guest_project_hunt_test_run($names, $before, $after)
{
	@exec('node --version 2>&1', $version, $code);

	if ($code !== 0) {
		return null;
	}

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	$script = $before;

	foreach ($names as $name) {
		$found = preg_match('/\n    function ' . $name . '\([^\n]*\) \{\n.*?\n    \}\n/s', $js, $m);
		pg_assert_same(1, $found, $name . '() is found');
		$script .= $found ? $m[0] : '';
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_guest_project_') . '.js';
	file_put_contents($file, $script . $after);
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true($answer !== null, implode("\n", $out));

	return $answer;
}

// The first request: a lost answer or a refusal that passes keeps the link
// and offers to try again; a taken link opens the room.
function test_a_guests_lost_first_request_can_be_tried_again()
{
	$answer = workspace_guest_project_hunt_test_run(array('enter'), <<<'JS'
var log = {}, out = [], again = null, answers = [];
var text = { focus: function () {} };
function t(key) { return key; }
function touchScreen() { return true; }
function apply(data) { out.push(['applied', data.status]); }
function schedule() { out.push(['polling']); }
function close(words) { out.push(['closed', words]); }
function askAgain(words, press) { out.push(['again', words]); again = press; }
function ask() { var next = answers.shift(); out.push(['asked']); return next ? Promise.resolve(next) : Promise.reject(new Error('lost')); }
JS
		, <<<'JS'
answers = [null, { status: 'error', message: 'Too many attempts.' }, { status: 'ok' }];
enter(ask);
setTimeout(function () { again(); setTimeout(function () { again(); setTimeout(function () { console.log(JSON.stringify(out)); }, 5); }, 5); }, 5);
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('asked'), array('again', 'error'),
		array('asked'), array('again', 'Too many attempts.'),
		array('asked'), array('applied', 'ok'), array('polling'),
	), $answer);
}

function test_pg_http_file_answer_sends_the_part_a_player_asks_for()
{
	// Safari asks for two bytes first and plays nothing that is not a 206.
	pg_assert_same(array('status' => 206, 'headers' => array('Accept-Ranges: bytes', 'Content-Range: bytes 0-1/1000', 'Content-Length: 2'), 'first' => 0, 'length' => 2),
		pg_http_file_answer('bytes=0-1', '', array(), 1000));
	pg_assert_same(array('status' => 200, 'headers' => array('Accept-Ranges: bytes', 'Content-Length: 1000'), 'first' => 0, 'length' => 1000),
		pg_http_file_answer('', '', array(), 1000));
	pg_assert_same(array('status' => 416, 'headers' => array('Accept-Ranges: bytes', 'Content-Range: bytes */1000', 'Content-Length: 0'), 'first' => 0, 'length' => 0),
		pg_http_file_answer('bytes=1000-', '', array(), 1000));
}

function test_the_guests_files_answer_a_range()
{
	$body = pg_test_function_source('ws_guest_file_send');

	pg_assert_contains('pg_http_file_answer(', $body);
	pg_assert_contains('pg_http_send_file_part(', $body);
	pg_assert_true(strpos($body, 'readfile(') === false);
}

// A row the guest is in the middle of is left standing by a redraw.
function test_a_row_in_use_is_not_drawn_again()
{
	$answer = workspace_guest_project_hunt_test_run(array('rowInUse'), <<<'JS'
var answering = {}, state = { readOnly: false, picker: null };
function row(parts) { return { contains: function (node) { return parts.indexOf(node) > -1; },
    querySelectorAll: function () { return parts.filter(function (part) { return part.media; }); } }; }
JS
		, <<<'JS'
var picker = { name: 'picker' }, out = {};
var poll = { id: 1, poll: { id: 9, closed: false, withdrawn: false } };
out.idle = rowInUse(row([]), poll);
answering[9] = true;
out.words = rowInUse(row([]), poll);
out.closed = rowInUse(row([]), { id: 1, poll: { id: 9, closed: true, withdrawn: false } });
out.withdrawn = rowInUse(row([]), { id: 1, poll: { id: 9, closed: false, withdrawn: true } });
out.deleted = rowInUse(row([picker]), { id: 1, deleted: true });
state.readOnly = true;
out.readOnly = rowInUse(row([picker]), poll);
state.readOnly = false;
state.picker = picker;
out.picker = rowInUse(row([picker]), { id: 2 });
out.otherPicker = rowInUse(row([]), { id: 2 });
out.playing = rowInUse(row([{ media: 1, paused: false, ended: false }]), { id: 3, file: {} });
out.stopped = rowInUse(row([{ media: 1, paused: true, ended: false }]), { id: 3, file: {} });
console.log(JSON.stringify(out));
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('idle' => false, 'words' => true, 'closed' => false, 'withdrawn' => false, 'deleted' => false, 'readOnly' => false,
		'picker' => true, 'otherPicker' => false, 'playing' => true, 'stopped' => false), $answer);
}

function test_words_written_while_a_message_is_on_its_way_stay()
{
	$answer = workspace_guest_project_hunt_test_run(array('wordsLeft'), '', <<<'JS'
console.log(JSON.stringify([
    wordsLeft('Hello', 'Hello'), wordsLeft('Hello \n', 'Hello'), wordsLeft('Hello and one more thing', 'Hello'),
    wordsLeft('Something else', 'Hello'), wordsLeft('', 'Hello'), wordsLeft('  Hello\nnext', '  Hello')
]));
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('', '', 'and one more thing', 'Something else', '', 'next'), $answer);
}

// Pressing an answered line that is not on the page brings the earlier
// pages until it is, and stops where there are none.
function test_an_answered_line_far_back_is_brought()
{
	$answer = workspace_guest_project_hunt_test_run(array('goToLine'), <<<'JS'
var EARLIER_PAGES_MAX = 10, state = { more: true, first: 300 }, seen = [], reads = 0, shown = {};
var log = { scrollTop: 5, querySelector: function (q) { var id = +/\d+/.exec(q)[0]; return shown[id] ? { id: id } : null; } };
function flashLine(row) { seen.push(row.id); }
function readEarlier() { reads++; state.first -= 80; state.more = state.first > 0; if (state.first <= 100) { shown[100] = 1; } return Promise.resolve(true); }
JS
		, <<<'JS'
goToLine(100);
setTimeout(function () {
    var out = [seen.slice(), reads];
    goToLine(100); out.push(seen.length, reads);
    state.more = false; goToLine(7); out.push(seen.length, reads);
    state.more = true; state.first = 5000; reads = 0; goToLine(8);
    setTimeout(function () { out.push(seen.length, reads, log.scrollTop); console.log(JSON.stringify(out)); }, 10);
}, 10);
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(100), 3, 2, 3, 2, 3, 2, 10, 0), $answer);
}

// A file dropped on the page opened in its place and took the conversation
// away; a pasted picture did nothing. Pasted words go on as before.
function test_a_dropped_or_pasted_file_is_answered_with_a_line()
{
	$answer = workspace_guest_project_hunt_test_run(array('carriesFiles', 'refuseFiles'), <<<'JS'
var said = [], stopped = 0;
function t(key) { return key; }
function toast(words) { said.push(words); }
function event(type, types) { var data = types ? { types: types } : null;
    return { type: type, dataTransfer: type === 'paste' ? undefined : data, clipboardData: type === 'paste' ? data : undefined, preventDefault: function () { stopped++; } }; }
JS
		, <<<'JS'
var out = [];
[event('dragover', ['Files']), event('drop', ['Files']), event('paste', ['Files']), event('paste', ['text/plain', 'Files']),
    event('drop', ['text/plain']), event('paste', ['text/plain']), event('paste', null)].forEach(function (one) {
    stopped = 0; said = []; refuseFiles(one); out.push([stopped, said.length]);
});
console.log(JSON.stringify(out));
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(1, 0), array(1, 1), array(1, 1), array(0, 0), array(0, 0), array(0, 0), array(0, 0)), $answer);
}

function test_a_guest_who_only_reads_is_not_asked_to_write()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	$strings = ws_guest_page_strings();

	pg_assert_contains("t(state.readOnly ? 'empty_read' : 'empty')", $js);
	pg_assert_same(lang('No messages yet.'), $strings['empty_read'] ?? '');
}

// A lost phone, or a colleague who takes over: the channel was shared
// already, so the line says a new link was given, not that it is shared.
function test_ws_guest_link_line_says_shared_once()
{
	$guest = array('name' => 'Mehmet', 'access' => 'write');
	$who = array('<@user:7>', 'Mehmet');
	$how = lang('to read and write');

	pg_assert_same(lang(array('string' => '{var:1} shared this channel with {var:2} ({var:3}), with a one-time link', 'vars' => array($who[0], $who[1], $how))),
		ws_guest_link_line(7, $guest, true, false, 0));
	pg_assert_same(lang(array('string' => '{var:1} gave {var:2} a new one-time link', 'vars' => $who)), ws_guest_link_line(7, $guest, true, true, 0));
	pg_assert_same(lang(array('string' => '{var:1} gave {var:2} a new link, valid until {var:3}', 'vars' => array($who[0], $who[1], pg_short_time_text(1900000000)))),
		ws_guest_link_line(7, $guest, true, true, 1900000000));
	pg_assert_same(lang(array('string' => '{var:1} gave {var:2} a new one-time link', 'vars' => $who)), ws_guest_link_line(7, $guest, false, false, 0));
	// A share that was stopped is shared again.
	pg_assert_contains("(int) \$guest['ended_at'] === 0)", pg_test_function_source('ws_channel_share_change'));
}
