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

// A concert's guests come a page at a time: a page that starts after a
// ticket already drawn (it was read again, or its order was deleted) draws
// nobody twice.
function test_event_door_list_has_pages()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) {
    if (v.request !== 'list') { return { ok: true }; }
    return (v.after === '0')
        ? { ok: true, more: true, next: 6, rows: [door.row(5, 'Ali', 'valid'), door.row(6, 'Ece', 'valid')], notes: ['2 waiting'] }
        : { ok: true, more: false, next: 7, rows: [door.row(6, 'Ece', 'valid'), door.row(7, 'Zoe', 'valid')], notes: [] };
});
door.el('reload').fire('click');
await door.wait(100);
const first = [door.rows().length, door.el('more').classList.contains('d-none')];
door.el('more').fire('click');
await door.wait(100);
return [first, door.rows().map(function (row) { return row.split(' ')[0]; }), door.el('more').classList.contains('d-none'),
    door.asked('list').map(function (v) { return v.after; }).slice(-1), door.el('notes').textContent.trim()];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(array(2, false), array('Ali', 'Ece', 'Zoe'), true, array('6'), '2 waiting'), $run, 'the page after the last ticket is added, nobody twice, the notes kept');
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

// The front desk had no list of who reserved: a guest is checked in from
// their row, which says so where it stands, in every filter, and is taken
// back there. The second tap of a double tap does not undo the first.
function test_event_door_row_checks_in_and_undoes_where_it_stands()
{
	$scenario = <<<'JS'
const row = function (id, state, came) { return door.row(id, id === 5 ? 'Ali Kaya' : 'Ece Kaya', state, { line: 9, came: came + ' of 2' }); };
door.server(function (v) {
    if (v.request === 'list') { return { ok: true, more: false, next: 6, rows: [row(5, 'valid', 0), row(6, 'valid', 0)] }; }
    if (v.request === 'check_in') { return { ok: true, answer: 'valid', text: { title: 'Valid' }, ticket: { id: 5, state: 'used' }, row: row(5, 'used', 1), counts: { text: '1 of 2' } }; }
    if (v.request === 'undo') { return { ok: true, undone: true, message: 'undone now', row: row(5, 'valid', 0), counts: { text: '0 of 2' } }; }
    return { ok: true };
});
door.el('show_not_in').fire('click');
await door.wait(100);
door.button(0).fire('click');
await door.wait(50);
if (door.button(0)) { door.button(0).fire('click'); }
await door.wait(50);
const came = [door.rows(), door.says(), door.el('counts').textContent, door.asked('undo').length, door.asked('list').slice(-1)[0].show];
await door.wait(2000);
if (door.button(0)) { door.button(0).fire('click'); }
await door.wait(50);
return came.concat([door.asked('undo').map(function (v) { return v.ticket_id; }), door.rows()]);
JS;
	$run = event_door_test_run($scenario);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		array('Ali Kaya In ticket 1 of 1 1 of 2 undo', 'Ece Kaya ticket 1 of 1 1 of 2 check_in'), '', '1 of 2', 0, 'not_in',
		array('5'),
		array('Ali Kaya ticket 1 of 1 0 of 2 check_in', 'Ece Kaya ticket 1 of 1 0 of 2 check_in'),
	), $run, 'the row, its reservation\'s other row, the counts, and back');

	$staff = event_door_test_run('door.noUndo();' . $scenario);
	pg_assert_same(array('Ali Kaya In ticket 1 of 1 1 of 2', 'Ece Kaya ticket 1 of 1 1 of 2 check_in'), $staff[0], 'no undo in the row for a user who may not undo');
	pg_assert_same(array(), $staff[5], 'and none sent');
}

// "Move to another date" goes from every row of the reservation once one of
// its guests is in, and comes back with the undo.
function test_event_door_offers_the_move_while_nobody_came()
{
	$run = event_door_test_run(<<<'JS'
const row = function (id, state, came) { return door.row(id, 'Ali', state, { line: 9, came: came + ' of 2', move: (came === 0) && (state === 'valid') }); };
door.server(function (v) {
    if (v.request === 'list') { return { ok: true, more: false, next: 6, rows: [row(5, 'valid', 0), row(6, 'valid', 0)] }; }
    if (v.request === 'check_in') { return { ok: true, answer: 'valid', text: { title: 'Valid' }, ticket: { id: 5, state: 'used' }, row: row(5, 'used', 1) }; }
    if (v.request === 'undo') { return { ok: true, undone: true, message: 'undone now', row: row(5, 'valid', 0) }; }
    return { ok: true };
});
door.el('show_all').fire('click');
await door.wait(100);
const before = door.rows();
door.button(0).fire('click');
await door.wait(1500);
const came = door.rows();
door.button(0).fire('click');
await door.wait(100);
return [before, came, door.rows()].map(function (rows) { return rows.map(function (text) { return text.indexOf('move') !== -1; }); });
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(true, true), array(false, false), array(true, true)), $run, 'before, with one in, and after the undo');
}

// Two doors: the guest let in at the other one is said to be in, by whom
// and when; a press that got no answer says so in the row and can be made
// again.
function test_event_door_row_says_who_let_the_guest_in()
{
	$run = event_door_test_run(<<<'JS'
let line = false;
door.server(function (v) {
    if (v.request === 'list') { return { ok: true, more: false, next: 5, rows: [door.row(5, 'Ali', 'valid')] }; }
    if (v.request === 'check_in') { return line ? { ok: true, answer: 'used', text: { title: 'Used' }, ticket: { id: 5, state: 'used' }, row: door.row(5, 'Ali', 'used', { pill: 'Already', tone: 'amber', note: 'checked in 19:02 by Dana' }) } : null; }
    return { ok: true };
});
door.el('reload').fire('click');
await door.wait(100);
door.button(0).fire('click');
await door.wait(11000);
const lost = [door.rows()[0], door.el('said').textContent];
await door.wait(2000);
line = true;
door.button(0).fire('click');
await door.wait(100);
return [lost, door.rows()[0], door.el('said').textContent];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(array('Ali ! ticket 1 of 1 failed check_in', 'Ali, failed'), 'Ali Already ticket 1 of 1 checked in 19:02 by Dana undo', 'Ali, Already, checked in 19:02 by Dana'), $run, 'said in the row');
	}
}

// A scan, and the undo in its answer card, move the ticket's row too.
function test_event_door_row_follows_a_scan_and_its_undo()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) {
    if (v.request === 'list') { return { ok: true, more: false, next: 5, rows: [door.row(5, 'Ali', 'valid')] }; }
    if (v.request === 'scan') { return Object.assign(door.valid(5), { row: door.row(5, 'Ali', 'used') }); }
    if (v.request === 'undo') { return { ok: true, undone: true, message: 'undone now', row: door.row(5, 'Ali', 'valid') }; }
    return { ok: true };
});
door.el('reload').fire('click');
await door.wait(100);
door.el('code').value = 'AAAA-AAAA-AAAA';
door.el('code_form').fire('submit');
await door.wait(100);
const scanned = door.rows()[0];
door.el('undo').fire('click');
await door.wait(100);
return [scanned, door.rows()[0], door.says()];
JS
	);

	if ($run !== null) {
		pg_assert_same(array('Ali In ticket 1 of 1 undo', 'Ali ticket 1 of 1 check_in', 'undone now'), $run, 'without reading the list again');
	}
}

// An order that awaits its payment is marked on the row, which keeps its
// button, and on the card; the next guest's card does not carry the mark on.
function test_event_door_marks_an_order_that_awaits_its_payment()
{
	$run = event_door_test_run(<<<'JS'
const mark = function () { const pill = door.el('answer_awaiting'); return pill.classList.contains('d-none') ? '' : pill.textContent; };
const owes = { awaiting: 'Awaits' };
door.server(function (v) {
    if (v.request === 'list') { return { ok: true, more: false, next: 5, rows: [door.row(5, 'Ali', 'valid', owes), door.row(6, 'Zoe', 'valid', { awaiting: '' })] }; }
    if (v.request === 'scan' && v.code === 'AAAA-AAAA-AAAA') {
        const given = Object.assign(door.valid(5), { row: door.row(5, 'Ali', 'used', owes) });
        given.text.awaiting = 'Awaits';
        return given;
    }
    if (v.request === 'scan') { return door.valid(6); }
    return { ok: true };
});
door.el('reload').fire('click');
await door.wait(100);
const listed = door.rows();
door.el('code').value = 'AAAA-AAAA-AAAA';
door.el('code_form').fire('submit');
await door.wait(100);
const first = [door.says(), mark(), door.rows()[0]];
door.el('code').value = 'BBBB-BBBB-BBBB';
door.el('code_form').fire('submit');
await door.wait(100);
return [listed, first, [door.says(), mark()]];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(
			array('Ali Awaits ticket 1 of 1 check_in', 'Zoe ticket 1 of 1 check_in'),
			array('Valid ticket', 'Awaits', 'Ali In Awaits ticket 1 of 1 undo'),
			array('Valid ticket', ''),
		), $run, 'the mark follows the guest');
	}
}

// A slow answer to the last filter or search does not fill the list of the
// new one, and the files' addresses ask for what is on the screen.
function test_event_door_late_list_is_dropped()
{
	$run = event_door_test_run(<<<'JS'
let give;
const slow = new Promise(function (resolve) { give = resolve; });
door.server(function (v) {
    if (v.request !== 'list') { return { ok: true }; }
    if (v.show === 'in') { return slow; }
    return { ok: true, more: false, next: 5, rows: v.q ? [] : [door.row(5, 'Ali', 'valid')], empty: 'nobody' };
});
door.el('show_in').fire('click');
door.el('show_not_in').fire('click');
await door.wait(100);
give({ ok: true, more: true, next: 9, rows: [door.row(9, 'Late', 'used')] });
await door.wait(100);
const drawn = door.rows();
door.el('search').value = 'Zoë & co';
door.el('search').fire('input');
await door.wait(500);
return [drawn, door.rows(), door.el('list_note').textContent, door.el('csv').getAttribute('href'), door.el('show_in').getAttribute('aria-pressed'), door.el('show_not_in').getAttribute('aria-pressed')];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(array('Ali ticket 1 of 1 check_in'), array(), 'nobody',
			'/event_check_in.php?pick=e-12-4&show=not_in&q=Zo%C3%AB%20%26%20co&csv=1', 'false', 'true'), $run, 'the last question\'s answer only');
	}
}

// A date taken off the calendar shows who had reserved it, and nothing to
// press but taking a check-in back.
function test_event_door_closed_date_has_no_check_in()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'list') ? { ok: true, closed: true, more: false, next: 6, rows: [door.row(5, 'Ali', 'valid'), door.row(6, 'Ece', 'used'), door.row(7, 'Void', 'void')] } : { ok: true }; });
door.el('reload').fire('click');
await door.wait(100);
return [0, 1, 2].map(function (index) { const button = door.button(index); return button ? button.textContent : ''; });
JS
	);

	if ($run !== null) {
		pg_assert_same(array('', 'undo', ''), $run, 'no check-in');
	}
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

// A refused or missing camera, or one another app holds, said the same
// sentence for each; the code is typed on, and the next press tries again.
function test_event_door_without_a_camera_the_code_is_typed()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'scan') ? door.valid(1) : { ok: true }; });
door.noCamera('NotAllowedError');
await door.camera();
const refused = [door.el('hint').textContent, door.el('camera').querySelector('.pg-btn-label').textContent, door.el('video').classList.contains('d-none'), door.el('code').focused || 0];
door.noCamera('NotReadableError');
await door.camera();
const taken = door.el('hint').textContent;
door.el('code').value = 'https://tickets.example.ca/?t=AAAA-AAAA-AAAA';
door.el('code_form').fire('submit');
await door.wait(200);
return [refused, taken, door.sent.map(function (v) { return v.code; }), door.says()];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(array('refused', 'scan', true, 1), 'taken', array('AAAA-AAAA-AAAA'), 'Valid ticket'), $run, 'the reason, the button given back, the typed code checked');
	}
}

// The phone is locked between two guests: the camera came back only by the
// button. The guest just let in is not read again by the way.
function test_event_door_camera_comes_back_after_the_phone_was_locked()
{
	$run = event_door_test_run(<<<'JS'
door.server(function (v) { return (v.request === 'scan') ? door.valid(1) : { ok: true }; });
await door.camera();
door.see(['AAAA-AAAA-AAAA']);
await door.wait(500);
door.see([]);
door.hide(true);
const off = door.el('video').classList.contains('d-none');
await door.wait(60000);
door.see(['BBBB-BBBB-BBBB']);
await door.wait(1000);
const locked = door.sent.length;
door.hide(false);
await door.wait(500);
return [off, locked, door.el('video').classList.contains('d-none'), door.sent.map(function (v) { return v.code; })];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(true, 1, false, array('AAAA-AAAA-AAAA', 'BBBB-BBBB-BBBB')), $run, 'let go, nothing read meanwhile, and back');
	}
}
