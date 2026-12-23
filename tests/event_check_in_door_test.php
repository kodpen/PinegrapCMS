<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the door's script (assets/js/event_check_in.js) as two helpers
 * with telephones meet it: run under Node with a page, a clock, a camera
 * and a server of the test's own (tests/helpers/event_door.js). Skipped on
 * a machine without Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a scenario (the body of an async function given `door`) and reads
// what it returns; null without Node.
function event_door_test_run($scenario)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdoor');
	file_put_contents($file, $scenario);
	$out = array();
	exec('node ' . escapeshellarg(__DIR__ . '/helpers/event_door.js') . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/event_check_in.js')
		. ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the scenario runs: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// While a scan had no answer the last guest's "Valid ticket" stayed on the
// screen, and with no limit on the wait the next guests' tickets were not
// sent: they walked in on somebody else's answer.
function test_event_door_lost_connection_never_shows_the_last_guests_answer()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.code === 'AAAA-AAAA-AAAA') ? door.valid(1) : (v.request === 'scan' ? null : { ok: true }); });
await door.camera();
door.see(['AAAA-AAAA-AAAA']);
await door.wait(500);
const first = door.says();
door.see(['BBBB-BBBB-BBBB']);
await door.wait(600);
const waiting = [door.says(), door.el('undo').classList.contains('d-none')];
await door.wait(12000);
const gone = door.says();
door.see(['CCCC-CCCC-CCCC']);
await door.wait(1000);
return { first: first, waiting: waiting, gone: gone, third: door.sent.some(function (v) { return v.code === 'CCCC-CCCC-CCCC'; }) || door.says() };
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Valid ticket', $run['first'], 'the first guest');
	pg_assert_same(array('checking', true), $run['waiting'], 'the second guest\'s ticket is being checked: no answer of the first is left');
	pg_assert_true(in_array($run['gone'], array('failed', 'checking'), true), 'no answer comes: said so');
	pg_assert_true($run['gone'] !== 'Valid ticket', 'never valid');

	$lost = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'scan') ? null : { ok: true }; });
door.el('code').value = 'BBBB-BBBB-BBBB';
door.el('code_form').fire('submit');
await door.wait(9000);
const before = door.says();
await door.wait(2000);
const after = door.says();
door.server(function () { return door.valid(3); });
door.el('code').value = 'CCCC-CCCC-CCCC';
door.el('code_form').fire('submit');
await door.wait(100);
return [before, after, door.says()];
JS
	);

	pg_assert_same(array('checking', 'failed', 'Valid ticket'), $lost, 'the wait ends after ten seconds and the next ticket is sent');
}

// A ticket held in front of the camera for more than four seconds was read
// again and its guest, just let in, was told "Already checked in". Undone
// with the ticket still in view, it was checked in again at once.
function test_event_door_ticket_held_in_view_is_read_once()
{
	$run = event_door_test_run(<<<'JS'
const read = [];
door.server(function (v) { if (v.request === 'undo') { return { ok: true, undone: true, message: 'undone now' }; } return (v.request === 'scan') ? door.valid(1) : { ok: true }; });
const scans = function () { return door.sent.filter(function (v) { return v.request === 'scan'; }).length; };
await door.camera();
door.see(['AAAA-AAAA-AAAA']);
await door.wait(9000);
read.push(scans());
door.see([]);
await door.wait(500);
door.see(['AAAA-AAAA-AAAA']);
await door.wait(2000);
read.push(scans());
door.el('undo').fire('click');
await door.wait(5000);
read.push(scans(), door.says(), door.el('answer_pill').textContent, door.el('answer_pill').className);
door.see([]);
await door.wait(2500);
door.see(['AAAA-AAAA-AAAA']);
await door.wait(500);
read.push(scans());
return read;
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(1, $run[0], 'nine seconds in view: read once');
	pg_assert_same(1, $run[1], 'a frame or two without it is still the same showing');
	pg_assert_same(array(1, 'undone now'), array($run[2], $run[3]), 'an undo holds while the ticket is in view');
	// After Undo the pill still said "Checked in" over "Check-in undone.".
	pg_assert_same(array('undone', 'pg-pill pg-tone-gray'), array($run[4], $run[5]), 'the pill turns gray and says so');
	pg_assert_same(2, $run[6], 'taken away and shown again: read again, so a second guest with the same ticket is refused');

	$again = event_door_test_run(<<<'JS'
let n = 0;
door.server(function (v) { if (v.request !== 'scan') { return { ok: true }; } n++; return (n === 1) ? { ok: false, message: 'failed' } : door.valid(1); });
await door.camera();
door.see(['AAAA-AAAA-AAAA']);
await door.wait(400);
const first = [n, door.says()];
await door.wait(1500);
return [first, [n, door.says()]];
JS
	);

	pg_assert_same(array(array(1, 'failed'), array(2, 'Valid ticket')), $again, 'after no answer it is read again while still in view');
}

// The tickets page shows every code of the order: a guest showing it had
// whichever codes the camera met checked in, and the friend who came later
// with one of them was refused.
function test_event_door_several_codes_in_view_are_not_read()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'scan') ? door.valid(1) : { ok: true }; });
await door.camera();
door.see(['AAAA-AAAA-AAAA', 'BBBB-BBBB-BBBB']);
await door.wait(400);
door.see(['BBBB-BBBB-BBBB', 'AAAA-AAAA-AAAA']);
await door.wait(400);
const both = [door.sent.length, door.says(), door.el('answer_detail').textContent];
door.see(['AAAA-AAAA-AAAA', 'AAAA-AAAA-AAAA']);
await door.wait(400);
const one = [door.sent.length, door.says()];
door.see(['AAAA-AAAA-AAAA', 'BBBB-BBBB-BBBB']);
await door.wait(400);
return { both: both, one: one, beside: [door.sent.length, door.says(), door.el('hint').textContent] };
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 'several', 'several_help'), $run['both'], 'two tickets in view: neither is checked in');
	pg_assert_same(array(1, 'Valid ticket'), $run['one'], 'one ticket alone is read');
	pg_assert_same(array(1, 'Valid ticket', 'several'), $run['beside'], 'the next code beside the one just read leaves its answer and says so under the camera');

	$edge = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'scan') ? door.valid(1) : { ok: true }; });
door.el('video').videoWidth = 1280;
door.el('video').videoHeight = 720;
await door.camera();
door.see([{ rawValue: 'AAAA-AAAA-AAAA', boundingBox: { x: 40, y: 300, width: 100, height: 100 } }, { rawValue: 'BBBB-BBBB-BBBB', boundingBox: { x: 600, y: 300, width: 100, height: 100 } }]);
await door.wait(400);
return door.sent.map(function (v) { return v.code; });
JS
	);

	pg_assert_same(array('BBBB-BBBB-BBBB'), $edge, 'a code outside the square the helper sees is left alone');
}

// A family name many guests share stopped at thirty rows without a word, as
// if the guest looked for had no ticket.
function test_event_door_search_says_when_there_are_more()
{
	$run = event_door_test_run(<<<'JS'
let more = true;
door.server(function (v) { return (v.request === 'search') ? { ok: true, more: more, results: [{ id: 5, name: 'Ali', of: '1 of 1', order: '#1', state: 'valid' }] } : { ok: true }; });
door.el('search').value = 'Yılmaz';
door.el('search').fire('input');
await door.wait(500);
const first = door.el('results').textContent;
more = false;
door.el('search').fire('input');
await door.wait(500);
return [first.slice(-4), door.el('results').textContent.indexOf('more')];
JS
	);

	if ($run !== null) {
		pg_assert_same(array('more', -1), $run, 'said under the rows, and only then');
	}
}

// On a telephone the answer was drawn under the camera's picture, below the
// edge of the screen: the helper saw the picture and not "Already checked
// in". It stands above the camera and is brought into view, and the screen
// keyboard is not opened over it.
function test_event_door_answer_stands_above_the_camera()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/event_check_in.php');

	pg_assert_true(strpos($screen, 'id="check_in_answer"') < strpos($screen, 'id="check_in_video"'), 'drawn above the camera');

	$run = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'scan') ? door.valid(1) : { ok: true }; });
door.el('code').value = 'AAAA-AAAA-AAAA';
door.el('code_form').fire('submit');
await door.wait(200);
const keyboard = door.el('code').focused || 0;
door.touch = true;
door.el('code').value = 'BBBB-BBBB-BBBB';
door.el('code_form').fire('submit');
await door.wait(200);
return [door.el('answer').scrolled > 0, keyboard, door.el('code').focused || 0, door.el('answer').className.indexOf('pg-tone-teal') !== -1];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(true, 1, 1, true), $run, 'in view, the field focused only without a touch screen, the card in the answer\'s tone');
	}
}

// A wrong check-in could be undone only while its answer was the last one:
// after the next guest its row in the search said "Checked in" with no way
// back, and the right guest was refused.
function test_event_door_wrong_check_in_is_undone_from_the_search()
{
	$scenario = <<<'JS'
let state = 'used';
door.server(function (v) {
    if (v.request === 'search') { return { ok: true, results: [{ id: 5, name: 'Ali Kaya', of: '1 of 2', order: '#1', state: state }] }; }
    if (v.request === 'undo') { state = 'valid'; return { ok: true, undone: true, message: 'undone now' }; }
    return (v.request === 'scan') ? door.valid(1) : { ok: true };
});
door.el('code').value = 'AAAA-AAAA-AAAA';
door.el('code_form').fire('submit');
await door.wait(100);
door.el('search').value = 'Ali';
door.el('search').fire('input');
await door.wait(500);
const find = function (el) { return (el.tag === 'button') ? el : el.children.map(find).filter(Boolean)[0]; };
const button = find(door.el('results'));
const label = button && button.textContent;
if (button) { button.fire('click'); }
await door.wait(200);
const undone = door.sent.filter(function (v) { return v.request === 'undo'; }).map(function (v) { return v.ticket_id; });
return [label, undone, door.says(), door.el('answer_detail').textContent, find(door.el('results')).textContent];
JS;
	$run = event_door_test_run($scenario);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('undo', array('5'), 'undone now', 'Ali Kaya · 1 of 2', 'check_in'), $run, 'the row\'s own ticket is undone, named, and can be checked in again');

	$staff = event_door_test_run('door.noUndo();' . substr($scenario, 0, strpos($scenario, 'if (button)')) . 'return button === undefined;');
	pg_assert_same(true, $staff, 'no undo in the row for a user who may not undo');
}

// "N of M checked in" moved only with the telephone's own scans: the helper
// at the other door read a number that was an hour old.
function test_event_door_counts_follow_the_other_telephone()
{
	$run = event_door_test_run(<<<'JS'
let text = '10 of 400';
let asked = 0;
let hold = null;
door.server(function (v) { if (v.request === 'counts') { asked++; return hold || { ok: true, counts: { text: text } }; } return door.valid(1); });
await door.wait(16000);
const seen = [door.el('counts').textContent];
text = '60 of 400';
await door.wait(15000);
seen.push(door.el('counts').textContent);
const before = asked;
door.hide(true);
await door.wait(60000);
seen.push(asked - before);
text = '90 of 400';
door.hide(false);
await door.wait(100);
seen.push(door.el('counts').textContent);
let give;
hold = new Promise(function (resolve) { give = resolve; });
await door.wait(16000);
door.el('code').value = 'AAAA-AAAA-AAAA';
door.el('code_form').fire('submit');
await door.wait(100);
give({ ok: true, counts: { text: 'old' } });
await door.wait(100);
seen.push(door.el('counts').textContent);
return seen;
JS
	);

	if ($run !== null) {
		pg_assert_same(array('10 of 400', '60 of 400', 0, '90 of 400', '1 of 2'), $run,
			'read every fifteen seconds, not while the screen is off, at once when it is back, and never over the number of a later scan');
	}
}
