<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place of the panel's Assistant column and for the lines
 * another window of the page wrote into its talk (#21819, #21821): the
 * column goes into a window and back with every scrolled box and the
 * field's caret where they stood; catchUp() reads once what came after the
 * last line and goes on only while a request runs. The scripts run under
 * Node on a small document (tests/helpers/small_dom.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function assistant_column_place_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

/**
 * Runs the talk's and the column's scripts with a column of twelve lines in
 * the page, then $script, which puts its findings into `out`.
 *
 * @param string $script
 * @param int $width the page's width in px, 0 for a browser without media
 *     queries; the script turns it with turned(px)
 * @param string $first what stands before the panel's scripts are read
 * @return array|null null without node
 */
function assistant_column_place_run($script, $width = 0, $first = '')
{
	@exec('node --version 2>&1', $version, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(__DIR__ . '/helpers/small_dom.js') . "\nvar pageWidth = " . (int) $width . ";\n" . <<<'JS'

var queries = [];
if (pageWidth) {
    window.matchMedia = function (query) {
        var most = /max-width: ([0-9.]+)px/.exec(query);
        var one = {get matches() { return !!most && pageWidth <= Number(most[1]); }, addEventListener: function (type, run) { one.run = run; }};
        queries.push(one);
        return one;
    };
}
function turned(width) {
    var before = queries.map(function (one) { return one.matches; });
    pageWidth = width;
    queries.forEach(function (one, index) { if (one.run && one.matches !== before[index]) { one.run({matches: one.matches}); } });
}

window.pgAssistantCards = {
    steps: function () { return null; }, picker: function () { return new Node_('button'); }, told: function () {},
    cardsOf: function (list) { return [].concat.apply([], list.map(function (one) { return one.cards || []; })); },
    under: function () { return new Node_('span'); }, marks: function () {}
};
var pgAssistantCards = window.pgAssistantCards;
var $ = {extend: Object.assign, ajax: function (options) { return request(JSON.parse(options.data)); }};
function line(id, mine) { return {id: id, mine: !!mine, html: 'Line ' + id, day: 'd', day_label: 'Today'}; }
function talkData(count) {
    var lines = [];
    for (var i = 1; i <= count; i++) { lines.push(line(i, i % 2)); }
    return {assistants: [{key: 'claude', name: 'Claude'}], assistant: 'claude', lines: lines, running: false, words: {}};
}
var toggle = element('button', '', [], {'data-pg-assistant-toggle': ''});
var column = element('aside', 'pg-assistant', [
    element('button', 'pg-assistant-back'), element('button', 'pg-assistant-close'), element('div', 'pg-assistant-context'),
    element('div', 'pg-assistant-about'), element('div', 'pg-assistant-talk'), element('div', 'pg-assistant-foot')
], {id: 'assistant_panel'});
var content = element('div', 'software-content');
var home = element('div', 'software-container', [content, column]);
var dialog = element('dialog', 'dialog');
[toggle, home, dialog].forEach(function (one) { document.body.appendChild(one); });
var talk = column.querySelector('.pg-assistant-talk');
var out = {};
function asked(action) { return requests.filter(function (one) { return one.fields.action === action; }); }
function syncs() { return asked('assistant_talk_sync'); }
function drawn() { return talk.querySelectorAll('.pg-assistant-line').map(function (one) { return Number(one.getAttribute('data-line')); }); }
function windowOpens() { dialog.setAttribute('open', ''); document.dispatchEvent({type: 'shown.bs.dialog', target: dialog}); }
function windowCloses() {
    dialog.classList.add('hiding');
    document.dispatchEvent({type: 'hide.bs.dialog', target: dialog});
    runTimers();
    dialog.removeAttribute('open');
    dialog.classList.remove('hiding');
    document.dispatchEvent({type: 'close', target: dialog});
}

JS
		. $first
		. assistant_column_place_source('pg_assistant_talk.js')
		. "\nvar pgAssistantTalk = window.pgAssistantTalk;\n"
		. assistant_column_place_source('pg_assistant_watch_switch.js')
		. "\nvar pgAssistantWatch = {picture: {on: function () { return false; }, can: function () { return false; }, stop: function () {}}};\nvar pgAssistantWatchSwitch = window.pgAssistantWatchSwitch;\n"
		. assistant_column_place_source('pg_assistant_panel.js')
		. "\nasked('assistant_talk_open')[0].answer(talkData(12));\n"
		. $script
		. "\nconsole.log(JSON.stringify(out));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgcolumn');
	file_put_contents($file, $source);
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);

	$got = json_decode((string) end($lines), true);
	pg_assert_true(is_array($got), 'the scripts run: ' . implode("\n", array_slice($lines, 0, 12)));

	return (array) $got;
}

function test_assistant_column_stays_at_its_end_through_a_window()
{
	$got = assistant_column_place_run(<<<'JS'
out.before = talk.scrollTop;
windowOpens();
out.hosted = column.parentNode === dialog;
out.open = talk.scrollTop;
window.pgAssistantPanel.catchUp('claude');
syncs()[0].answer({lines: [line(13)], running: false});
out.longer = talk.scrollTop;
windowCloses();
out.home = column.parentNode === home;
out.closed = talk.scrollTop;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(1000, $got['before'], 'the talk opens at its last line');
	pg_assert_true($got['hosted'] && $got['home'], 'the column goes into the window and back');
	pg_assert_same(1000, $got['open'], 'at its end with the window open');
	pg_assert_same(1100, $got['longer'], 'a line that arrives meanwhile is in sight');
	pg_assert_same(1100, $got['closed'], 'and at its end once the window has closed');
}

function test_assistant_column_keeps_every_scrolled_box_and_the_caret()
{
	$got = assistant_column_place_run(<<<'JS'
var field = column.querySelector('.pg-assistant-field');
var code = new Node_('pre');
talk.querySelectorAll('.pg-assistant-line')[3].appendChild(code);
code.tall = 9;
field.tall = 9;
field.value = 'words of the person';
function places() { return [talk.scrollTop, code.scrollTop, code.scrollLeft, field.scrollTop, field.selectionStart, field.selectionEnd]; }
talk.scrollTop = 300;
code.scrollTop = 40;
code.scrollLeft = 70;
field.scrollTop = 33;
field.setSelectionRange(4, 8);
document.activeElement = document.body;
out.before = places();
windowOpens();
out.open = places();
out.focus = column.contains(document.activeElement);
// The page is still inert as the column comes back: the focus the window
// gives back puts the caret before the first letter.
dialog.classList.add('hiding');
document.dispatchEvent({type: 'hide.bs.dialog', target: dialog});
runTimers();
field.setSelectionRange(0, 0);
dialog.removeAttribute('open');
dialog.classList.remove('hiding');
document.dispatchEvent({type: 'close', target: dialog});
out.closed = places();
column.querySelector('.pg-assistant-close').click();
windowOpens();
windowCloses();
window.pgAssistantPanel.open();
out.shut = places();
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array(300, 40, 70, 33, 4, 8), $got['before'], 'the person scrolled the talk, a code block and the field');
	pg_assert_same($got['before'], $got['open'], 'all of it stands there in the window');
	pg_assert_false($got['focus'], 'the focus is not taken from the window');
	pg_assert_same($got['before'], $got['closed'], 'and back on the page, the caret too');
	pg_assert_same($got['before'], $got['shut'], 'shut while a window came and went, it opens where it was');
}

function test_assistant_column_reads_once_what_another_window_wrote()
{
	$got = assistant_column_place_run(<<<'JS'
talk.scrollTop = 300;
runTimers();
out.quiet = syncs().length;
window.pgAssistantPanel.catchUp('ai');
out.other = syncs().length;
window.pgAssistantPanel.catchUp('claude');
out.after = syncs()[0].fields.after_id;
syncs()[0].answer({lines: [line(13, true), line(14)], running: true});
out.lines = drawn();
out.place = talk.scrollTop;
runTimers();
out.goes_on = syncs().length;
syncs()[1].answer({lines: [line(14), line(15)], running: false});
out.last = drawn();
out.stays = talk.scrollTop;
// The answer's own look at the cards before it, then nothing more.
syncs().slice(2).forEach(function (one) { one.answer({lines: [], running: false}); });
var count = syncs().length;
runTimers();
runTimers();
out.ends = syncs().length === count;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(0, $got['quiet'], 'nothing is asked while nothing runs');
	pg_assert_same(0, $got['other'], 'nor for another assistant\'s talk');
	pg_assert_same(12, $got['after'], 'what came after the last line drawn');
	pg_assert_same(range(1, 14), $got['lines'], 'the lines are there, each once');
	pg_assert_same(300, $got['place'], 'the talk stays where the person scrolled it');
	pg_assert_same(2, $got['goes_on'], 'read on while the answer says a request runs');
	pg_assert_same(range(1, 15), $got['last'], 'the answer that came after, none twice');
	pg_assert_same(300, $got['stays'], 'also as the answer comes in');
	pg_assert_true($got['ends'], 'and then nothing is asked any more');
}

function test_assistant_column_loses_no_line_of_another_window()
{
	$got = assistant_column_place_run(<<<'JS'
// Shut: nothing is asked until it is opened.
column.querySelector('.pg-assistant-close').click();
window.pgAssistantPanel.catchUp('claude');
runTimers();
out.shut = syncs().length;
window.pgAssistantPanel.open();
out.opened = syncs().length;
syncs()[0].answer({lines: [line(13)], running: false});
out.there = drawn().slice(-1)[0];
// A second window closes while the first reading is under way.
window.pgAssistantPanel.catchUp('claude');
window.pgAssistantPanel.catchUp('claude');
var from = syncs().length;
syncs()[from - 1].answer({lines: [], running: false});
out.again = syncs().length - from;
syncs()[from].answer({lines: [line(14)], running: false});
out.late = drawn().slice(-1)[0];
// A reading that failed is made good with the next look.
window.pgAssistantPanel.catchUp('claude');
syncs()[syncs().length - 1].breaks();
from = syncs().length;
document.dispatchEvent({type: 'visibilitychange'});
out.retried = syncs().length - from;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(0, $got['shut'], 'a shut column asks nothing');
	pg_assert_same(1, $got['opened'], 'opened, it reads once');
	pg_assert_same(13, $got['there'], 'and has the line');
	pg_assert_same(1, $got['again'], 'a reading under way is followed by another');
	pg_assert_same(14, $got['late'], 'so the later line is there');
	pg_assert_same(1, $got['retried'], 'a reading that failed is made again');
}

function test_assistant_column_follows_a_new_conversation_of_another_window()
{
	$got = assistant_column_place_run(<<<'JS'
window.pgAssistantPanel.catchUp('claude');
syncs()[0].answer({lines: [line(14)], running: false, floor: 12});
var opened = asked('assistant_talk_open');
out.opened = opened.length;
var fresh = talkData(0);
fresh.lines = [line(14)];
fresh.floor = 12;
opened[opened.length - 1].answer(fresh);
out.lines = drawn();
var count = requests.length;
document.dispatchEvent({type: 'visibilitychange'});
out.settled = requests.length === count;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(2, $got['opened'], 'a talk that begins anew is read anew');
	pg_assert_same(array(14), $got['lines'], 'with the lines of the new conversation alone');
	pg_assert_true($got['settled'], 'and the column is behind no more');
}

/**
 * The other tabs of the browser: `told` collects what this page says over
 * BroadcastChannel, tells(message) lets every talk of this page hear one;
 * leaves() and enters() put the tab out of sight and back, as a browser
 * does (visibilitychange, then the window's focus).
 *
 * @return string script
 */
function assistant_column_place_tabs()
{
	return <<<'JS'
var told = [];
var ears = [];
var focused = [];
window.BroadcastChannel = function () { ears.push(this); };
var BroadcastChannel = window.BroadcastChannel;
BroadcastChannel.prototype = {postMessage: function (message) { told.push(message); }, close: function () {}};
window.addEventListener = function (name, run) { if (name === 'focus') { focused.push(run); } };
function tells(message) { ears.forEach(function (one) { if (one.onmessage) { one.onmessage({data: message}); } }); }
function leaves() { document.hidden = true; document.dispatchEvent({type: 'visibilitychange'}); }
function focuses() { focused.forEach(function (run) { run({type: 'focus'}); }); }
function enters() { document.hidden = false; document.dispatchEvent({type: 'visibilitychange'}); focuses(); }

JS;
}

function test_assistant_tab_entered_again_reads_once_and_follows()
{
	$got = assistant_column_place_run(<<<'JS'
var field = column.querySelector('.pg-assistant-field');
field.value = 'half a sentence';
field.setSelectionRange(4, 8);
talk.scrollTop = 300;
focuses();
runTimers();
out.in_sight = syncs().length;
leaves();
runTimers();
out.away = syncs().length;
enters();
out.entered = syncs().length;
syncs()[0].answer({lines: [line(13, true)], running: true});
out.stop = !column.querySelector('.is-stop').hidden;
out.lines = drawn();
out.kept = [field.value, field.selectionStart, field.selectionEnd, talk.scrollTop];
out.once = syncs().length;
runTimers();
out.follows = syncs().length;
syncs()[1].answer({lines: [line(14)], running: false});
syncs().slice(2).forEach(function (one) { one.answer({lines: [], running: false}); });
var count = syncs().length;
runTimers();
focuses();
out.ends = syncs().length - count;
// Entered with nothing new: one reading, and the drawn lines stay.
var row = talk.querySelectorAll('.pg-assistant-line')[0];
leaves();
enters();
out.idle = syncs().length - count;
syncs()[count].answer({lines: [], running: false});
runTimers();
out.idle_after = syncs().length - count;
out.same = row === talk.querySelectorAll('.pg-assistant-line')[0];
JS
	, 0, assistant_column_place_tabs());

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(0, $got['in_sight'], 'a tab that stays in sight asks nothing');
	pg_assert_same(0, $got['away'], 'nor does one out of sight');
	pg_assert_same(1, $got['entered'], 'entered again it reads once, its focus asks nothing more');
	pg_assert_true($got['stop'], 'Stop stands there while the request runs');
	pg_assert_same(range(1, 13), $got['lines'], 'the question of the other tab is there');
	pg_assert_same(array('half a sentence', 4, 8, 300), $got['kept'], 'the words, the caret and the place stay');
	pg_assert_same(1, $got['once'], 'one reading brought it');
	pg_assert_same(2, $got['follows'], 'and the running request is followed');
	pg_assert_same(0, $got['ends'], 'until it is done');
	pg_assert_same(1, $got['idle'], 'an idle talk entered again is read once');
	pg_assert_same(1, $got['idle_after'], 'and no more');
	pg_assert_true($got['same'], 'with nothing new nothing is drawn again');
}

function test_assistant_column_opened_again_reads_once()
{
	$got = assistant_column_place_run(<<<'JS'
column.querySelector('.pg-assistant-close').click();
leaves();
enters();
tells({wrote: 'claude', page: 'other'});
runTimers();
out.shut = syncs().length;
window.pgAssistantPanel.open();
out.opened = syncs().length;
syncs()[0].answer({lines: [line(13, true)], running: true});
out.line = drawn().slice(-1)[0];
out.stop = !column.querySelector('.is-stop').hidden;
JS
	, 0, assistant_column_place_tabs());

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(0, $got['shut'], 'a shut column asks nothing');
	pg_assert_same(1, $got['opened'], 'opened again it reads once');
	pg_assert_same(13, $got['line'], 'and has the question');
	pg_assert_true($got['stop'], 'with Stop beside it');
}

function test_assistant_tabs_tell_each_other_of_a_line()
{
	$got = assistant_column_place_run(<<<'JS'
tells({wrote: 'ai', page: 'other'});
out.other = syncs().length;
leaves();
tells({wrote: 'claude', page: 'other'});
out.hidden = syncs().length;
enters();
out.entered = syncs().length;
syncs()[0].answer({lines: [], running: false});
tells({wrote: 'claude', page: 'other'});
out.told = syncs().length;
syncs()[1].answer({lines: [line(13, true)], running: false});
var field = column.querySelector('.pg-assistant-field');
field.value = 'One line';
column.querySelector('form').dispatchEvent({type: 'submit'});
out.before = told.length;
asked('assistant_talk_send')[0].answer({message_id: 14});
out.says = told.map(function (one) { return one.wrote; });
var count = syncs().length;
syncs()[count - 1].answer({lines: [line(14, true)], running: false});
count = syncs().length;
// Another window of this very page tells its column as it closes.
tells(told[0]);
out.own_page = syncs().length - count;
JS
	, 0, assistant_column_place_tabs());

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(0, $got['other'], 'another assistant\'s talk is left alone');
	pg_assert_same(0, $got['hidden'], 'a tab out of sight asks nothing');
	pg_assert_same(1, $got['entered'], 'and reads once as it is entered');
	pg_assert_same(2, $got['told'], 'a tab in sight reads at once');
	pg_assert_same(0, $got['before'], 'nothing is said before the line is stored');
	pg_assert_same(array('claude'), $got['says'], 'then the others are told once');
	pg_assert_same(0, $got['own_page'], 'a line of this page is not read twice');
}

function test_assistant_window_that_closes_tells_the_column()
{
	$got = assistant_column_place_run(<<<'JS'
var other = element('div', '', [element('div', 'pg-assistant-context'), element('div', 'pg-assistant-about'), element('div', 'pg-assistant-talk'), element('div', 'pg-assistant-foot')]);
document.body.appendChild(other);
var handle = window.pgAssistantTalk.mount(other, talkData(12), {id: 'other', here: 'canvas'});
var field = other.querySelector('.pg-assistant-field');
field.value = 'Sent as the window closes';
other.querySelector('form').dispatchEvent({type: 'submit'});
handle.leave();
out.told = syncs().length;
syncs()[0].answer({lines: [], running: false});
asked('assistant_talk_send')[0].answer({message_id: 13});
out.once_sent = syncs().length;
syncs()[1].answer({lines: [line(13, true)], running: true});
out.line = drawn().slice(-1)[0];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(1, $got['told'], 'the column reads as the window closes');
	pg_assert_same(2, $got['once_sent'], 'and again once a line on its way was taken');
	pg_assert_same(13, $got['line'], 'so that line is there too');
}

function test_assistant_column_is_told_by_every_other_writer()
{
	$canvas = assistant_column_place_source('pg_image_editor_assistant.js');

	pg_assert_same(2, substr_count($canvas, 'self.assistTalk.leave();') + substr_count($canvas, 'this.assistTalk.leave();'), 'the canvas closed, and its picker on another assistant');
	pg_assert_contains('if (this.finished && this.assistTalk) {', $canvas, 'a canvas the browser closed and that is shown again goes on reading');
	pg_assert_false(strpos($canvas, 'assistTalk.pause()') !== false, 'it never stops without telling');
	pg_assert_contains('window.pgAssistantPanel.catchUp(request.agent);', assistant_column_place_source('workspace.js'), 'a note\'s answer, whose cards stand in the talk');
	pg_assert_contains('panel.open(from, fresh, assistant);', assistant_column_place_source('pg_dash_cards_assistant.js'), 'the dashboard\'s card reads the talk again');
}

/**
 * The windows of a page under and over each other: a wide one of the page
 * (Site Settings) and a question, opened in that order.
 *
 * @return string script
 */
function assistant_column_place_windows()
{
	return <<<'JS'
var question = element('dialog', 'dialog', [], {'data-pg-question': ''});
document.body.appendChild(question);
function asks() { question.setAttribute('open', ''); document.dispatchEvent({type: 'shown.bs.dialog', target: question}); }
function answered() {
    question.removeAttribute('open');
    document.dispatchEvent({type: 'close', target: question});
    runTimers();
}
function where() { return column.parentNode === home ? 'page' : (column.parentNode === dialog ? 'window' : (column.parentNode === question ? 'question' : '?')); }

JS;
}

function test_assistant_column_waits_behind_a_question()
{
	foreach (array(390 => 'page', 800 => 'page', 1199 => 'page', 1200 => 'question', 1440 => 'question') as $width => $place) {
		$got = assistant_column_place_run(assistant_column_place_windows() . <<<'JS'
asks();
out.asked = where();
answered();
out.after = where();
windowOpens();
out.window = where();
JS
		, $width);

		if ($got === null) {
			pg_assert_true(true, 'node is not available');
			return;
		}

		pg_assert_same($place, $got['asked'], 'the column\'s place under a question at ' . $width . ' px');
		pg_assert_same('page', $got['after'], 'where it was after the answer at ' . $width . ' px');
		pg_assert_same('window', $got['window'], 'a window that asks nothing takes it in at ' . $width . ' px');
	}
}

function test_assistant_column_stays_in_the_window_under_a_question()
{
	$got = assistant_column_place_run(assistant_column_place_windows() . <<<'JS'
windowOpens();
asks();
out.asked = where();
answered();
out.after = where();
question.removeAttribute('data-pg-question');
question.setAttribute('data-pg-assistant-own', '');
asks();
out.own = where();
JS
	, 1035);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same('window', $got['asked'], 'a question over Site Settings leaves the column in Site Settings');
	pg_assert_same('window', $got['after'], 'and there after the answer');
	pg_assert_same('window', $got['own'], 'so does a window the column\'s own card opened');
}

function test_assistant_column_moves_when_a_tablet_turns_under_a_question()
{
	$got = assistant_column_place_run(assistant_column_place_windows() . <<<'JS'
asks();
out.wide = where();
turned(820);
out.narrow = where();
turned(1200);
out.back = where();
JS
	, 1200);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('wide' => 'question', 'narrow' => 'page', 'back' => 'question'), $got, 'the column follows the page\'s width');
}

function test_assistant_column_shuts_the_page_off_when_it_turns_to_a_phones_width()
{
	$got = assistant_column_place_run(<<<'JS'
window.pgAssistantPanel.open();
out.wide = content.hasAttribute('inert');
turned(390);
out.phone = content.hasAttribute('inert');
turned(1035);
out.back = content.hasAttribute('inert');
JS
	, 1035);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('wide' => false, 'phone' => true, 'back' => false), $got, 'the page behind the column is inert only while the column covers it');
}
