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
