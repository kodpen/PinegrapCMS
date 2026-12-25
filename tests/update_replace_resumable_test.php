<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the replacement of the software files in short calls
 * (pg_extract_archive() with 'seconds', includes/fn/update.php): a call that
 * was cut goes on where it stopped, nothing live changes before the last one,
 * a state that is not this run's is refused, a live file that changed on the
 * way is compared again, and a run given up is written down and cleared.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A web root with ten files, half of them the package's, and a package that
// brings two more in folders of their own.
function pg_test_resumable_site()
{
	$base = sys_get_temp_dir() . '/pg_resumable_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap/includes', 0755, true);
	mkdir($base . '/stage', 0755, true);
	$files = array('pinegrap/init.php' => 'new init', 'pinegrap/includes/fn/deep/added.php' => 'added', 'pinegrap/includes/other/added.php' => 'added too');

	for ($i = 0; $i < 10; $i++) {
		$files['pinegrap/includes/f' . $i . '.php'] = 'file ' . $i;
		file_put_contents($base . '/root/pinegrap/includes/f' . $i . '.php', ($i % 2) ? 'file ' . $i : 'old ' . $i);
	}

	file_put_contents($base . '/root/pinegrap/init.php', 'old init');
	pg_test_resumable_age($base . '/root');

	$zip = new ZipArchive();
	$zip->open($base . '/stage/vendor_update_0123456789abcdef.zip', ZipArchive::CREATE);

	foreach ($files as $name => $content) {
		$zip->addFromString($name, $content);
	}

	$zip->close();

	return array('base' => $base, 'archive' => $base . '/stage/vendor_update_0123456789abcdef.zip', 'root' => $base . '/root', 'stage' => $base . '/stage', 'files' => $files, 'log' => new ArrayObject());
}

// Older than anything a test writes later; 'now' below sets the change times
// in the past too.
function pg_test_resumable_age($folder)
{
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
		touch($file->getPathname(), time() - 3600);
	}
}

// One call; the time is so short that it does one unit.
function pg_test_resumable_call(array $site, $run = '', array $options = array())
{
	return pg_extract_archive($site['archive'], $site['root'], $options + array(
		'staging' => $site['stage'],
		'seconds' => 0.000001,
		'run'     => $run,
		'key'     => 'the person',
		'now'     => time() + 10,
		'log'     => function ($text) use ($site) { $site['log']->append($text); },
	));
}

function pg_test_resumable_state(array $site, $run)
{
	return $site['stage'] . '/update_stage_' . $run . '/' . PG_UPDATE_STATE_FILE;
}

function pg_test_resumable_phase(array $site, $run)
{
	$state = pg_update_state_read(pg_test_resumable_state($site, $run), 'the person');

	return is_array($state) ? $state['phase'] : '';
}

// Every file of the web root by name.
function pg_test_resumable_tree($folder)
{
	$tree = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
		$tree[substr($file->getPathname(), strlen($folder) + 1)] = file_get_contents($file->getPathname());
	}

	ksort($tree);

	return $tree;
}

// Calls until $until($answer) is true or the run is over.
function pg_test_resumable_until(array $site, $run, $until, array $options = array())
{
	for ($i = 0; $i < 400; $i++) {
		$answer = pg_test_resumable_call($site, $run, $options);

		if (!$answer['ok'] || $answer['done'] || $until($answer)) {
			return $answer;
		}

		$run = $answer['run'];
	}

	pg_assert_true(false, 'the run never ended');

	return $answer;
}

function pg_test_resumable_whole(array $site, array $answer, $what = '')
{
	$expected = $site['files'];
	ksort($expected);
	pg_assert_true($answer['ok'] && $answer['done'], $what . ' ' . $answer['message']);
	pg_assert_same($expected, pg_test_resumable_tree($site['root']), $what . ' the package is in place, nothing beside it');
	pg_assert_same(array(), glob($site['stage'] . '/update_stage_*'), $what . ' no working folder');
}

function test_update_replace_runs_in_many_calls()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$before = pg_test_resumable_tree($site['root']);
	$answer = pg_test_resumable_call($site);
	pg_assert_true($answer['ok'] && !$answer['done'] && (preg_match('/^[0-9a-f]{12}$/', $answer['run']) === 1), 'the first call answers the id');
	pg_assert_same('unpack', pg_test_resumable_phase($site, $answer['run']));

	$calls = 0;
	$phases = array();
	$parts = array(0);
	$live = true;

	while ($answer['ok'] && !$answer['done'] && ($calls < 400)) {
		$phases[pg_test_resumable_phase($site, $answer['run'])] = true;
		$tree = pg_test_resumable_tree($site['root']);
		$live = $live && (array_intersect_key($tree, $before) === $before) && !isset($tree['pinegrap/includes/other/added.php']);
		pg_assert_true($answer['progress'] !== '', 'a line for the screen');
		$parts[] = $answer['part'];
		$answer = pg_test_resumable_call($site, $answer['run']);
		$calls++;
	}

	pg_test_resumable_whole($site, $answer);
	pg_assert_true($live, 'no live file changes before the last call');
	pg_assert_true($calls > 20, 'one unit a call: ' . $calls);
	pg_assert_same(array('unpack', 'check', 'beside', 'ready'), array_values(array_diff(array_keys($phases), array('take'))));
	$sorted = $parts;
	sort($sorted);
	pg_assert_same($sorted, $parts, 'the bar only goes on');
	pg_assert_same($site['root'] . '/pinegrap/init.php', end($answer['files']), 'entry points last');
	pg_assert_same(5, $answer['unchanged']);
	pg_assert_same(0, count($site['log']), 'a finished run is no line');

	pg_test_replace_cleanup($site['base']);
}

// A call killed at any moment saved nothing since its last save: the state is
// older than the disk. The next call does that part again.
function test_update_replace_goes_on_after_a_call_cut_anywhere()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	for ($back = 1; $back <= 3; $back++) {
		$site = pg_test_resumable_site();
		$answer = pg_test_resumable_call($site);
		$run = $answer['run'];
		$states = array();

		for ($i = 0; ($i < 400) && $answer['ok'] && !$answer['done']; $i++) {
			$states[] = file_get_contents(pg_test_resumable_state($site, $run));

			if (($i % 4) === 3) {
				file_put_contents(pg_test_resumable_state($site, $run), $states[max(0, count($states) - 1 - $back)]);
			}

			$answer = pg_test_resumable_call($site, $run);
		}

		pg_test_resumable_whole($site, $answer, $back . ' units lost:');
		pg_test_replace_cleanup($site['base']);
	}
}

// The server killed the call that places the files: some are renamed, the
// rest still waits. The next call places those and proves them all.
function test_update_replace_goes_on_after_a_call_killed_while_placing()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	foreach (array(0, 1, 4, 8) as $placed) {
		$site = pg_test_resumable_site();
		$answer = pg_test_resumable_until($site, '', function ($answer) use ($site) { return pg_test_resumable_phase($site, $answer['run']) === 'ready'; });
		$path = pg_test_resumable_state($site, $answer['run']);
		$state = pg_update_state_read($path, 'the person');
		$state['phase'] = 'place';
		pg_update_state_write($path, $state, 'the person');
		$waiting = array_filter(array_keys(pg_test_resumable_tree($site['root'])), function ($name) { return substr($name, -7) === '.pg-new'; });
		pg_assert_same(8, count($waiting));

		foreach (array_slice($waiting, 0, $placed) as $name) {
			rename($site['root'] . '/' . $name, $site['root'] . '/' . substr($name, 0, -7));
		}

		pg_test_resumable_whole($site, pg_test_resumable_call($site, $answer['run']), $placed . ' placed before:');
		pg_test_replace_cleanup($site['base']);
	}
}

// With 'keep' the caller records the build after the files are in place; a
// call killed in between goes on and gives the same answer again.
function test_update_replace_kept_until_the_caller_recorded_it()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$answer = pg_test_resumable_until($site, '', function () { return false; }, array('keep' => true));
	pg_assert_true($answer['done']);
	pg_assert_same('busy', !empty(pg_test_resumable_call($site, '', array('key' => 'another'))['busy']) ? 'busy' : 'free', 'the lock is held meanwhile');
	pg_assert_true(pg_test_resumable_call($site, $answer['run'])['wait'] > 0, 'the same run is told to wait');

	fclose($answer['held']['lock']);
	$again = pg_test_resumable_call($site, $answer['run'], array('keep' => true));
	pg_assert_true($again['ok'] && $again['done'], $again['message']);
	pg_assert_same($answer['files'], $again['files']);
	pg_assert_same(null, pg_extract_archive_finished($answer['run'], 'the person', $site['stage']), 'not finished yet');

	pg_extract_archive_end($again, 'Done.');
	pg_test_resumable_whole($site, $again);
	pg_assert_same('Done.', pg_extract_archive_finished($answer['run'], 'the person', $site['stage']), 'the screen that lost the answer gets it');
	pg_assert_same(null, pg_extract_archive_finished($answer['run'], 'another', $site['stage']));
	pg_assert_same(null, pg_extract_archive_finished('', 'the person', $site['stage']));
	pg_assert_same(null, pg_extract_archive_finished('ffffffffffff', 'the person', $site['stage']));

	pg_test_replace_cleanup($site['base']);
}

// Only this run's own whole state over the same package is followed.
function test_update_replace_refuses_a_state_that_is_not_its_own()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$before = pg_test_resumable_tree($site['root']);
	$run = pg_test_resumable_call($site)['run'];
	$path = pg_test_resumable_state($site, $run);
	$good = file_get_contents($path);
	$refused = function ($what, $answer) use ($site, $before) {
		pg_assert_false($answer['ok'], $what . ' is refused');
		pg_assert_true($answer['message'] !== '', $what);
		pg_assert_same($before, pg_test_resumable_tree($site['root']), $what . ' changes nothing');
	};

	$refused('another person', pg_test_resumable_call($site, $run, array('key' => 'another')));
	$refused('another order', pg_test_resumable_call($site, $run, array('reverse' => true)));
	$refused('another package', pg_test_resumable_call($site, $run, array('sha256' => str_repeat('a', 64))));

	foreach (array('../../x', 'ffffffffffff', $run . "\n", 5, array($run)) as $value) {
		$refused('the id ' . var_export($value, true), pg_test_resumable_call($site, $value));
	}

	foreach (array('empty' => '', 'cut' => substr($good, 0, -20), 'edited' => str_replace('added.php', 'addxd.php', $good), 'unsigned' => substr($good, 65)) as $what => $content) {
		file_put_contents($path, $content);
		$refused('a state ' . $what, pg_test_resumable_call($site, $run));
	}

	// Another run's state, whole and signed by the same person.
	$other = json_decode(explode("\n", $good, 2)[1], true);
	$other['run'] = 'ffffffffffff';
	pg_update_state_write($path, $other, 'the person');
	$refused('the state of another run', pg_test_resumable_call($site, $run));

	file_put_contents($path, $good);
	pg_test_resumable_whole($site, pg_test_resumable_until($site, $run, function () { return false; }), 'the run itself still goes on:');
	pg_test_replace_cleanup($site['base']);
}

// A git pull, or a file saved by hand, between two calls.
function test_update_replace_compares_again_what_changed_on_the_way()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$answer = pg_test_resumable_until($site, '', function ($answer) use ($site) { return pg_test_resumable_phase($site, $answer['run']) === 'ready'; });
	$includes = $site['root'] . '/pinegrap/includes';
	file_put_contents($includes . '/f1.php', 'FILE 1');
	unlink($includes . '/f3.php');
	file_put_contents($includes . '/f2.php', 'file 2');
	unlink($includes . '/f4.php');
	file_put_contents($includes . '/f6.php', 'by hand');

	$end = pg_test_resumable_until($site, $answer['run'], function () { return false; });
	pg_test_resumable_whole($site, $end);
	pg_assert_true(in_array($site['root'] . '/pinegrap/includes/f1.php', $end['files'], true), 'one that was the package\'s is written again');
	pg_test_replace_cleanup($site['base']);
}

function test_update_replace_refuses_files_that_keep_changing()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$run = pg_test_resumable_call($site)['run'];
	$answer = array('ok' => true, 'done' => false);

	for ($i = 0; ($i < 400) && $answer['ok'] && !$answer['done']; $i++) {
		if (pg_test_resumable_phase($site, $run) === 'ready') {
			// The one file that is the package's at this moment.
			file_put_contents($site['root'] . '/pinegrap/includes/f' . (1 + 2 * ($i % 5)) . '.php', 'x' . str_repeat('y', $i));
			$state = pg_update_state_read(pg_test_resumable_state($site, $run), 'the person');

			foreach (array(1, 3, 5, 7, 9) as $n) {
				$state['entries']['pinegrap/includes/f' . $n . '.php']['kind'] = 'same';
			}

			pg_update_state_write(pg_test_resumable_state($site, $run), $state, 'the person');
		}

		$answer = pg_test_resumable_call($site, $run);
	}

	pg_assert_false($answer['ok'], 'refused');
	$tree = pg_test_resumable_tree($site['root']);
	pg_assert_same('old init', $tree['pinegrap/init.php'], 'nothing placed');
	pg_assert_same(11, count($tree), 'and nothing left beside');
	pg_assert_false(is_dir($site['root'] . '/pinegrap/includes/other'), 'its folders are gone');
	pg_test_replace_cleanup($site['base']);
}

// A file that cannot be brought takes back the ones brought by earlier calls.
function test_update_replace_all_or_none_across_calls()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$before = pg_test_resumable_tree($site['root']);
	$answer = pg_test_resumable_until($site, '', function ($answer) use ($site) { return count(glob($site['root'] . '/pinegrap/includes/fn/deep/*.pg-new')) === 1; });
	pg_assert_same('beside', pg_test_resumable_phase($site, $answer['run']));
	file_put_contents($site['root'] . '/pinegrap/includes/other', 'a file where the folder goes');

	$answer = pg_test_resumable_until($site, $answer['run'], function () { return false; });
	pg_assert_false($answer['ok']);
	unlink($site['root'] . '/pinegrap/includes/other');
	pg_assert_same($before, pg_test_resumable_tree($site['root']));
	pg_assert_false(is_dir($site['root'] . '/pinegrap/includes/fn'));
	pg_assert_same(array('update_files.lock', 'vendor_update_0123456789abcdef.zip'), array_values(array_diff(scandir($site['stage']), array('.', '..'))));

	// A waiting file somebody deleted is found before a file is placed.
	$answer = pg_test_resumable_until($site, '', function ($answer) use ($site) { return pg_test_resumable_phase($site, $answer['run']) === 'ready'; });
	unlink($site['root'] . '/pinegrap/init.php.pg-new');
	$answer = pg_test_resumable_until($site, $answer['run'], function () { return false; });
	pg_assert_false($answer['ok']);
	pg_assert_same($before, pg_test_resumable_tree($site['root']));
	pg_test_replace_cleanup($site['base']);
}

// Between two calls nobody holds the lock; the claim keeps another person
// out, until the run is silent long enough to be given up. What it left goes
// and a Site Log line says that it never finished.
function test_update_replace_claim_between_calls_and_a_run_given_up()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$first = pg_test_resumable_until($site, '', function ($answer) use ($site) { return count(glob($site['root'] . '/pinegrap/includes/*.pg-new')) >= 3; });
	mkdir($site['stage'] . '/rollback_20260101000000_01234567');

	$second = pg_test_resumable_call($site, '', array('key' => 'another'));
	pg_assert_true(!$second['ok'] && !empty($second['busy']), 'another person waits');
	pg_assert_true(is_dir($site['stage'] . '/update_stage_' . $first['run']), 'the first run keeps its files');
	pg_assert_same(0, count($site['log']));

	$claim = json_decode(file_get_contents($site['stage'] . '/' . PG_UPDATE_CLAIM_FILE), true);
	pg_assert_same('beside', $claim['phase']);
	pg_assert_false(strpos(json_encode($claim), 'the person') !== false, 'the claim does not hold the secret');
	$claim['beat'] = time() - PG_UPDATE_RUN_IDLE;
	$claim['work'] = 'rollback_20260101000000_01234567';
	file_put_contents($site['stage'] . '/' . PG_UPDATE_CLAIM_FILE, json_encode($claim));

	// The next run brings another package; the dead one's is deleted.
	copy($site['archive'], $site['stage'] . '/vendor_update_ffffffffffffffff.zip');
	$next = array('archive' => $site['stage'] . '/vendor_update_ffffffffffffffff.zip') + $site;
	$second = pg_test_resumable_call($next, '', array('key' => 'another'));
	pg_assert_true($second['ok'], $second['message']);
	pg_assert_same(1, count($site['log']), 'one Site Log line');
	pg_assert_same(array($site['stage'] . '/update_stage_' . $second['run']), glob($site['stage'] . '/update_stage_*'));
	pg_assert_false(is_file($site['archive']), 'its package is gone');
	pg_assert_false(is_dir($site['stage'] . '/rollback_20260101000000_01234567'));
	pg_assert_same(11, count(pg_test_resumable_tree($site['root'])), 'no .pg-new is left');
	pg_assert_false(is_dir($site['root'] . '/pinegrap/includes/fn'), 'nor a folder made for one');
	pg_assert_false(pg_test_resumable_call($next, $first['run'])['ok'], 'the run given up cannot go on');

	// The same person starting again gives up their own run at once.
	$third = pg_test_resumable_call($next, '', array('key' => 'another'));
	pg_assert_true($third['ok'], $third['message']);
	pg_assert_same(2, count($site['log']));
	pg_test_resumable_whole($site, pg_test_resumable_until($next, $third['run'], function () { return false; }, array('key' => 'another')));
	pg_test_replace_cleanup($site['base']);
}

function test_update_replace_unfinished_run_is_noted_once()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$site = pg_test_resumable_site();
	$log = function ($text) use ($site) { $site['log']->append($text); };
	$run = pg_test_resumable_call($site)['run'];
	$path = $site['stage'] . '/' . PG_UPDATE_CLAIM_FILE;

	pg_extract_archive_unfinished('the person', false, $site['stage'], $log);
	pg_extract_archive_unfinished('another', true, $site['stage'], $log);
	pg_assert_same(0, count($site['log']), 'a run going on');

	$claim = json_decode(file_get_contents($path), true);
	$claim['beat'] = time() - PG_UPDATE_RUN_IDLE;
	file_put_contents($path, json_encode($claim));
	pg_extract_archive_unfinished('another', false, $site['stage'], $log);
	pg_extract_archive_unfinished('another', false, $site['stage'], $log);
	pg_assert_same(1, count($site['log']), 'once');
	pg_assert_true(is_dir($site['stage'] . '/update_stage_' . $run), 'opening a screen deletes nothing');

	// It stopped while placing: a check that finds no update must not take
	// the waiting files away.
	$claim['phase'] = 'place';
	file_put_contents($path, json_encode($claim));
	pg_extract_archive_unfinished('another', true, $site['stage'], $log);
	pg_assert_same(2, count($site['log']));
	pg_assert_true($site['log'][0] !== $site['log'][1], 'and says that files may be mixed');
	pg_assert_true(is_dir($site['stage'] . '/update_stage_' . $run));

	$claim['phase'] = 'beside';
	file_put_contents($path, json_encode($claim));
	pg_extract_archive_unfinished('another', true, $site['stage'], $log);
	pg_assert_same(3, count($site['log']));
	pg_assert_false(is_dir($site['stage'] . '/update_stage_' . $run), 'an update that starts clears it');
	pg_assert_false(is_file($path));
	pg_test_replace_cleanup($site['base']);
}

function test_update_replace_rollback_copies_in_parts()
{
	$base = sys_get_temp_dir() . '/pg_resumable_' . bin2hex(random_bytes(6));
	mkdir($base);
	file_put_contents($base . '/a', 'abcdefghij');

	pg_assert_same(4, pg_update_rollback_copy_part($base . '/a', $base . '/b', 0, 4));
	// A killed call wrote more than it said.
	file_put_contents($base . '/b', 'abcdXXXXXXXXXXXX');
	pg_assert_same(8, pg_update_rollback_copy_part($base . '/a', $base . '/b', 4, 4));
	pg_assert_same(10, pg_update_rollback_copy_part($base . '/a', $base . '/b', 8, 4));
	pg_assert_same(10, pg_update_rollback_copy_part($base . '/a', $base . '/b', 10, 4));
	pg_assert_same('abcdefghij', file_get_contents($base . '/b'));
	pg_assert_same(false, pg_update_rollback_copy_part($base . '/none', $base . '/c', 0, 4));
	pg_test_replace_cleanup($base);
}

// The placing goes on when the proxy hangs up, and the run is ended only
// after the build record and the notice.
function test_update_replace_records_before_the_run_ends()
{
	$update = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
	$start = strpos($update, 'function pg_extract_archive(');
	$abort = strpos($update, 'ignore_user_abort(true)', $start);
	pg_assert_true(($abort !== false) && ($abort < strpos($update, 'pg_extract_archive_place($destination', $start)));

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php');
	$record = strpos($panel, 'pg_vendor_update_record_build(');
	$finish = strpos($panel, 'pg_vendor_update_finish($pin');
	$end = strpos($panel, 'pg_extract_archive_end($extract, $replace_answer)');
	pg_assert_true(($record !== false) && ($record < $finish) && ($finish < $end));
	pg_assert_true(pg_update_replace_step_seconds() < 60, 'one call stays well under a proxy\'s limit');
}

// The screen's loop: a cut call is tried again with its id, an answer of the
// new code ends the step, and after the last try the person can go on.
function test_update_replace_screen_goes_on()
{
	$version = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $status);
	}

	if ($status !== 0) {
		return;
	}

	$script = pg_update_steps_script();
	$start = strpos($script, '<script>') + strlen('<script>');
	$code = 'var window = { setTimeout: function(f, ms) { waits.push(ms); f(); } }, waits = [];' . "\n"
		. substr($script, $start, strrpos($script, '</script>') - $start) . "\n"
		. 'function play(answers, run_id, upgrade) {' . "\n"
		. '  var seen = []; waits = [];' . "\n"
		. '  window.pgUpdateGoOn({ run_id: run_id || "", retry: true, base: "B.",' . "\n"
		. '    send: function(run, ok, bad) { var a = answers.shift(); seen.push("call " + run); if (a.status === "success" || a.status === "error") { ok(a); } else { bad(a); } },' . "\n"
		. '    progress: function(r) { if (r.done === false) { seen.push("line " + r.message); } }, done: function(r) { seen.push("done " + r.message); },' . "\n"
		. '    fail: function(m, run) { seen.push("fail " + (run || "-") + " " + m.split(".")[0]); }, upgrade: upgrade ? function() { seen.push("upgrade"); } : null });' . "\n"
		. '  return seen.concat(waits); }' . "\n"
		. 'var part = { status: "success", done: false, run: "r1", message: "m" }, cut = { status: 524, responseText: "" };' . "\n"
		. 'console.log(JSON.stringify([' . "\n"
		. '  play([part, part, { status: "success", message: "ok" }]),' . "\n"
		. '  play([part, cut, cut, part, cut, { status: "success", message: "ok" }]),' . "\n"
		. '  play([part, cut, cut, cut, cut]),' . "\n"
		. '  play([cut]),' . "\n"
		. '  play([part, { status: 503, responseText: "Open install/index.php to run the upgrade." }], "", true),' . "\n"
		. '  play([{ status: "success", done: false, run: "r1", message: "w", wait: 3 }, { status: "error", message: "no." }], "r1")' . "\n"
		. ']));';
	$file = @tempnam(sys_get_temp_dir(), 'pgupdgoon');
	file_put_contents($file, $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(array(
		array('call ', 'line m', 'call r1', 'line m', 'call r1', 'done ok'),
		array('call ', 'line m', 'call r1', 'call r1', 'call r1', 'line m', 'call r1', 'call r1', 'done ok', 5000, 15000, 5000),
		array('call ', 'line m', 'call r1', 'call r1', 'call r1', 'call r1', 'fail r1 B', 5000, 15000, 30000),
		array('call ', 'fail - B'),
		array('call ', 'line m', 'call r1', 'upgrade'),
		array('call r1', 'line w', 'call r1', 'fail - no', 3000),
	), json_decode(implode("\n", $out), true), implode("\n", array_slice($out, 0, 8)));
}

// The installer's page of a rollback that is on works without its script too.
function test_update_replace_installer_rollback_page()
{
	require_once PG_FUNCTIONS_DIR . '/includes/install/states.php';

	$page = pg_install_ui_rollback_run(array('token' => 't"1', 'name' => 'pre-update-2026.4.10-20261129090000.zip', 'run' => '20261218124500_0123abcd', 'progress' => 'Reading...', 'url' => '/x/install/'));

	pg_assert_contains('name="token" value="t&quot;1"', $page);
	pg_assert_contains('name="install_action" value="update_rollback"', $page);
	pg_assert_contains('name="update_rollback_run" value="20261218124500_0123abcd"', $page);
	pg_assert_contains('type="submit"', $page);
	pg_assert_contains('role="status"', $page);
	pg_assert_contains('window.pgUpdateGoOn = function', $page, 'the shared loop is on the page');
}
