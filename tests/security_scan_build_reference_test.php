<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Security Scan's release reference after an update to another
 * build of the same version: the one test of "this cache is of the build
 * installed" (pg_integrity_reference_current()), the reference the file scan
 * judges by (pg_security_files_reference_pick()), the guard where a file is
 * moved to quarantine (pg_security_quarantine_refusal()), the findings a new
 * build's reference clears (pg_security_files_cleared_ids(),
 * pg_security_files_begin()) and what Fix the selected says of such a move.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');

function _build_reference_cache($version, $git_ref, array $files, $with_key = true)
{
	$cache = array('version' => $version, 'files' => $files, 'fetched' => 1000);

	if ($with_key) {
		$cache['key'] = pg_integrity_reference_key($version, $git_ref);
	}

	return $cache;
}

function test_build_reference_cache_of_another_build_is_refused()
{
	$old = _build_reference_cache('2026.11.0', 'v2026.11.0-beta.202612010900', array('index.php' => 'a'));

	pg_assert_true(pg_integrity_reference_current($old, '2026.11.0', 'v2026.11.0-beta.202612010900'), 'the same build');
	pg_assert_false(pg_integrity_reference_current($old, '2026.11.0', 'v2026.11.0-beta.202612150900'), 'same version, another git_ref');
	pg_assert_false(pg_integrity_reference_current($old, '2026.11.0', ''), 'a beta cache is not the stable release');
	pg_assert_false(pg_integrity_reference_current($old, '2026.12.0', 'v2026.11.0-beta.202612010900'), 'another version');
	pg_assert_false(pg_integrity_reference_current(null, '2026.11.0', ''), 'no cache');
	pg_assert_false(pg_integrity_reference_current(array('version' => '2026.11.0', 'key' => '2026.11.0', 'files' => array()), '2026.11.0', ''), 'an empty tree');
}

function test_build_reference_cache_without_key_counts_as_its_version()
{
	$old = _build_reference_cache('2026.11.0', '', array('index.php' => 'a'), false);

	pg_assert_true(pg_integrity_reference_current($old, '2026.11.0', ''), 'the version alone');
	pg_assert_false(pg_integrity_reference_current($old, '2026.11.0', 'v2026.11.0-beta.202612150900'), 'a build ref asks for its own tree');
}

function test_build_reference_scan_judges_only_by_this_build()
{
	$files = array('index.php' => 'a', 'includes/fn/old.php' => 'b');
	$old = _build_reference_cache('2026.11.0', 'v2026.11.0-beta.202612010900', $files);

	$picked = pg_security_files_reference_pick(null, $old, '2026.11.0', 'example.com', 'v2026.11.0-beta.202612150900');
	pg_assert_same('', $picked['source'], 'the previous build is no reference');
	pg_assert_same(array(), $picked['places']);

	$picked = pg_security_files_reference_pick(null, $old, '2026.11.0', 'example.com', 'v2026.11.0-beta.202612010900');
	pg_assert_same('github', $picked['source']);
	pg_assert_same('2026.11.0@v2026.11.0-beta.202612010900', $picked['key']);
	pg_assert_true(isset($picked['places']['includes/fn/old.php']));

	$picked = pg_security_files_reference_pick(null, _build_reference_cache('2026.11.0', '', $files, false), '2026.11.0', 'example.com', '');
	pg_assert_same('github', $picked['source'], 'an old cache without a key, stable site');
	pg_assert_same('2026.11.0', $picked['key']);
}

function test_build_reference_dev_reference_is_untouched()
{
	$local = array(
		'_generated' => array('version' => '2026.11.0', 'host' => 'Example.com'),
		'index.php' => str_repeat('a', 64),
	);
	$old = _build_reference_cache('2026.11.0', 'v2026.11.0-beta.202612010900', array('index.php' => 'a'));

	$picked = pg_security_files_reference_pick($local, $old, '2026.11.0', 'example.com', 'v2026.11.0-beta.202612150900');
	pg_assert_same('local', $picked['source'], 'the dev reference stamped for this host');
	pg_assert_true(isset($picked['places']['index.php']));

	$picked = pg_security_files_reference_pick($local, null, '2026.11.0', 'other.example', '');
	pg_assert_same('', $picked['source'], 'stamped for another host');
}

function _build_reference_row($kind, $place)
{
	return array('id' => 7, 'kind' => $kind, 'place' => $place, 'state' => PG_SECURITY_STATE_OPEN);
}

function test_build_reference_quarantine_guard()
{
	$reference = array('source' => 'github', 'key' => '2026.11.0@b', 'places' => array('comment_like.php' => true, 'includes/fn/slh_dsa.php' => true));
	$none = array('source' => '', 'key' => '', 'places' => array());

	pg_assert_same('in_reference', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'includes/fn/slh_dsa.php'), $reference, false), 'a file the reference lists');
	pg_assert_same('in_reference', pg_security_quarantine_refusal(_build_reference_row('file_shell_mark', 'comment_like.php'), $reference, false), 'a shell mark on a listed root file');
	pg_assert_same('no_reference', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'includes/fn/slh_dsa.php'), $none, false), 'no reference of this build');
	pg_assert_same('loaded', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'includes/fn/planted.php'), $reference, true), 'the running request loaded it');
	pg_assert_same('', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'includes/fn/planted.php'), $reference, false), 'a true unknown file under includes/ is moved');
	pg_assert_same('', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'shell.php'), $reference, false), 'a true unknown root file is moved');
	pg_assert_same('', pg_security_quarantine_refusal(_build_reference_row('file_upload_executable', 'data/files/a.php'), $none, false), 'an upload is judged without the reference');
	pg_assert_same('', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'data/files/x/a.php'), $none, false), 'outside the reference scope');

	foreach (array('in_reference', 'no_reference', 'loaded') as $code) {
		pg_assert_true(pg_security_quarantine_refusal_text($code) !== '', 'a sentence for ' . $code);
	}
}

// A product file of any build of the version is never moved, whichever
// build the record names.
function test_build_reference_quarantine_guard_any_build_of_the_version()
{
	$cache = _build_reference_cache('2026.11.0', 'v2026.11.0-beta.202612130434', array('index.php' => 'a'));
	$cache['other_builds'] = array('includes/fn/slh_dsa.php', 'comment_like.php');
	$reference = pg_security_files_reference_pick(null, $cache, '2026.11.0', 'example.com', 'v2026.11.0-beta.202612130434');

	pg_assert_same('in_reference', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'includes/fn/slh_dsa.php'), $reference, false), 'a file of another build');
	pg_assert_same('in_reference', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'comment_like.php'), $reference, false), 'a root file of another build');
	pg_assert_same('', pg_security_quarantine_refusal(_build_reference_row('file_php_unknown', 'includes/fn/planted.php'), $reference, false), 'a file of no build is moved');
	pg_assert_false(isset($reference['places']['comment_like.php']), 'the scan still judges by the build chosen');
}

function test_build_reference_quarantine_guard_sees_this_request_files()
{
	pg_assert_true(pg_security_path_loaded(PG_FUNCTIONS_DIR . '/includes/fn/security_scan_section.php'), 'a module this request loaded');
	pg_assert_false(pg_security_path_loaded(PG_FUNCTIONS_DIR . '/includes/fn/no_such_module.php'), 'a file nothing loaded');
	pg_assert_false(pg_security_path_loaded(''), 'no path');
}

function test_build_reference_new_build_clears_stale_findings()
{
	$rows = array(
		array('id' => 1, 'kind' => 'file_php_unknown', 'place' => 'includes/fn/maintenance_scan.php'),
		array('id' => 2, 'kind' => 'file_php_unknown', 'place' => 'comment_like.php'),
		array('id' => 3, 'kind' => 'file_php_unknown', 'place' => 'includes/fn/planted.php'),
		array('id' => 4, 'kind' => 'file_shell_mark', 'place' => 'includes/workspace/assistant_talk.php'),
		array('id' => 5, 'kind' => 'file_php_retired', 'place' => 'old_page.php'),
		array('id' => 6, 'kind' => 'file_upload_executable', 'place' => 'data/files/comment_like.php'),
		array('id' => 8, 'kind' => 'file_php_unknown', 'place' => 'data/x.php'),
	);
	$places = array_fill_keys(array('includes/fn/maintenance_scan.php', 'comment_like.php', 'includes/workspace/assistant_talk.php', 'old_page.php', 'data/x.php'), true);

	pg_assert_same(array(1, 2, 4, 5), pg_security_files_cleared_ids($rows, $places));
	pg_assert_same(array(), pg_security_files_cleared_ids($rows, array()), 'no reference clears nothing');
}

function test_build_reference_run_after_build_change_clears()
{
	$state = pg_security_files_state(array('last_finished' => 900, 'last_reference' => 'github', 'last_reference_key' => '2026.11.0@a'));
	$new = array('source' => 'github', 'key' => '2026.11.0@b', 'places' => array('index.php' => true));
	$same = array('source' => 'github', 'key' => '2026.11.0@a', 'places' => array('index.php' => true));
	$none = array('source' => '', 'key' => '', 'places' => array());

	$begin = pg_security_files_begin($state, $new, 1000);
	pg_assert_true($begin['clear'], 'a new pass judged by another build');
	pg_assert_same(1000, $begin['state']['started']);
	pg_assert_same('2026.11.0@b', $begin['state']['reference_key']);

	pg_assert_false(pg_security_files_begin($state, $same, 1000)['clear'], 'the same build');
	pg_assert_false(pg_security_files_begin($state, $none, 1000)['clear'], 'no reference clears nothing');

	// A pass that started under the old build and finds the new one on the
	// way starts again, so it never finishes judged by two lists.
	$running = $begin['state'];
	$running['reference_key'] = '2026.11.0@a';
	$running['cursor'] = 'includes/fn/m.php';
	$running['root'] = 0;
	$running['files'] = 300;
	$again = pg_security_files_begin($running, $new, 1100);
	pg_assert_true($again['clear']);
	pg_assert_same(1100, $again['state']['started']);
	pg_assert_same('', $again['state']['cursor']);
	pg_assert_same(0, $again['state']['files']);

	$going = pg_security_files_begin($begin['state'], $new, 1100);
	pg_assert_false($going['clear'], 'a running pass of the same build goes on');
	pg_assert_same(1000, $going['state']['started']);
}

function test_build_reference_fix_never_quarantines_unasked()
{
	$map = pg_maintenance_scan_fix_map();

	pg_assert_same('asks', $map['security']['file_php_unknown']['kind'], 'an unknown PHP file asks');
	pg_assert_same('asks', $map['security']['file_shell_mark']['kind'], 'a shell mark asks');

	$line = array('fix' => array('action' => 'quarantine'), 'place' => 'includes/fn/slh_dsa.php');
	$effects = pg_maintenance_scan_fix_effects($line);
	pg_assert_same('go', $effects[0]['kind']);
	pg_assert_contains('software', $effects[0]['text'], 'the confirm says it is in the software folder');

	$line = array('fix' => array('action' => 'quarantine'), 'place' => 'data/files/a.php');
	pg_assert_false(strpos(pg_maintenance_scan_fix_effects($line)[0]['text'], 'software') !== false, 'an upload reads as before');
}

function test_build_reference_working_copy_has_no_release_reference()
{
	$tree = _build_reference_cache('2026.11.0', 'v2026.11.0-beta.202612181245', array('index.php' => 'a'));
	$picked = pg_security_files_reference_pick(null, $tree, '2026.11.0', 'example.com', 'v2026.11.0-beta.202612181245');
	pg_assert_same('github', $picked['source'], 'the tag tree is current');

	$asked = 0;
	$count = function () use (&$asked) {
		$asked++;

		return 0;
	};

	$judged = pg_security_files_reference_counts($picked, true, $count);
	pg_assert_same('', $judged['source'], 'a working copy is not the tagged build');
	pg_assert_same(array(), $judged['places']);
	pg_assert_same('working_copy', $judged['refused']);
	pg_assert_same(0, $asked, 'no file is hashed for a working copy');

	$local = array(
		'_generated' => array('version' => '2026.11.0', 'host' => 'example.com'),
		'index.php' => str_repeat('a', 64),
	);
	$own = pg_security_files_reference_pick($local, $tree, '2026.11.0', 'example.com', '');
	pg_assert_same('local', pg_security_files_reference_counts($own, true, $count)['source'], 'a reference stamped for this machine counts');
	pg_assert_same(0, $asked, 'nor for the stamped reference');
}

function test_build_reference_tree_that_does_not_match_the_disk_is_none()
{
	$tree = _build_reference_cache('2026.11.0', '', array('index.php' => 'a'));
	$picked = pg_security_files_reference_pick(null, $tree, '2026.11.0', 'example.com', '');

	$above = pg_security_files_reference_counts($picked, false, function () {
		return PG_SECURITY_REFERENCE_MISMATCH_MAX + 1;
	});
	pg_assert_same('', $above['source'], 'another build on disk');
	pg_assert_same('', $above['key']);
	pg_assert_same('mismatch', $above['refused']);

	$below = pg_security_files_reference_counts($picked, false, function () {
		return PG_SECURITY_REFERENCE_MISMATCH_MAX;
	});
	pg_assert_same('github', $below['source'], 'a few hand fixes keep the reference');
	pg_assert_same($picked, $below);

	$none = pg_security_files_reference_pick(null, null, '2026.11.0', 'example.com', '');
	pg_assert_same($none, pg_security_files_reference_counts($none, true, function () {
		return 99;
	}), 'no reference stays none');
}

function test_build_reference_working_copy_found_above_the_software()
{
	$base = sys_get_temp_dir() . '/pgwc' . getmypid() . mt_rand();
	@mkdir($base . '/site/pinegrap/includes', 0777, true);

	pg_assert_false(pg_security_working_copy($base . '/site/pinegrap'), 'no .git');

	@mkdir($base . '/site/.git');
	pg_assert_true(pg_security_working_copy($base . '/site/pinegrap'), '.git folder above');
	@rmdir($base . '/site/.git');

	@file_put_contents($base . '/site/pinegrap/.git', "gitdir: /x/worktrees/a\n");
	pg_assert_true(pg_security_working_copy($base . '/site/pinegrap'), '.git file of a worktree at the folder');
	@unlink($base . '/site/pinegrap/.git');

	@rmdir($base . '/site/pinegrap/includes');
	@rmdir($base . '/site/pinegrap');
	@rmdir($base . '/site');
	@rmdir($base);
}

function test_build_reference_refused_reference_clears_open_rows()
{
	$rows = array(
		array('id' => 1, 'kind' => 'file_php_unknown', 'place' => 'includes/fn/notification_records.php'),
		array('id' => 2, 'kind' => 'file_php_retired', 'place' => 'old.php'),
		array('id' => 3, 'kind' => 'file_shell_mark', 'place' => 'includes/x.php'),
		array('id' => 4, 'kind' => 'file_php_unknown', 'place' => 'data/files/a.php'),
		array('id' => 5, 'kind' => 'file_upload_executable', 'place' => 'data/files/b.php'),
	);

	pg_assert_same(array(1, 2, 3), pg_security_files_unjudgeable_ids($rows), 'root and includes/ only, the three kinds');
}
