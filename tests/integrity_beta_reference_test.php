<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tag the file integrity check takes as its reference when no
 * build file names one (pg_integrity_github_reference(),
 * includes/fn/system_status.php): the stable tag when the files on disk are
 * its, else the beta build of the version they match best, as a site the old
 * updater moved to a beta has no data/update_build.json.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _integrity_beta_blob($content)
{
	return sha1('blob ' . strlen($content) . "\0" . $content);
}

// A software folder holding $files (relative path => content).
function _integrity_beta_folder($files)
{
	$folder = sys_get_temp_dir() . '/pg_integrity_beta_' . bin2hex(random_bytes(6));
	mkdir($folder . '/includes', 0777, true);

	foreach ($files as $path => $content) {
		file_put_contents($folder . '/' . $path, $content);
	}

	return $folder;
}

function _integrity_beta_remove($folder)
{
	foreach (glob($folder . '/includes/*') as $path) {
		@unlink($path);
	}

	foreach (glob($folder . '/*.php') as $path) {
		@unlink($path);
	}

	@rmdir($folder . '/includes');
	@rmdir($folder);
}

// A GitHub that answers from $tags (tag => relative path => content) and
// lists $tags' beta tags; records what was asked in $asked.
function _integrity_beta_github($tags, &$asked, $refs_status = 200)
{
	return function ($url) use ($tags, &$asked, $refs_status) {
		$asked[] = $url;

		if (preg_match('#/git/matching-refs/tags/(.+)$#', $url, $m)) {
			$prefix = rawurldecode($m[1]);
			$refs = array();

			foreach (array_keys($tags) as $tag) {
				if (strpos($tag, $prefix) === 0) {
					$refs[] = array('ref' => 'refs/tags/' . $tag);
				}
			}

			return array('status' => $refs_status, 'body' => json_encode($refs));
		}

		// The software's folder of a tag is asked for: "<tag>:pinegrap".
		if (preg_match('#/git/trees/([^?]+)%3Apinegrap\?#', $url, $m) && isset($tags[rawurldecode($m[1])])) {
			$tree = array();

			foreach ($tags[rawurldecode($m[1])] as $path => $content) {
				$tree[] = array('path' => $path, 'mode' => '100644', 'type' => 'blob', 'sha' => _integrity_beta_blob($content));
			}

			return array('status' => 200, 'body' => json_encode(array('sha' => 'abc', 'tree' => $tree)));
		}

		return array('status' => 404, 'body' => '{}');
	};
}

function test_integrity_beta_reference_without_build_file_takes_the_matching_beta()
{
	$old_beta = array('index.php' => 'one', 'includes/a.php' => 'a1');
	$new_beta = array('index.php' => 'two', 'includes/a.php' => 'a2');
	$folder = _integrity_beta_folder($old_beta);
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0-beta.202612010900' => $old_beta,
		'v2026.11.0-beta.202612031200' => $new_beta,
	), $asked);

	$reference = pg_integrity_github_reference('2026.11.0', array(), '', $folder, $get);

	pg_assert_same('v2026.11.0-beta.202612010900', $reference['tag'], 'the build the files are');
	pg_assert_same('2026.11.0', $reference['key'], 'kept under the version');
	pg_assert_same(0, pg_integrity_tree_mismatches($reference['files'], $folder, array()), 'every file matches');
	pg_assert_contains('/git/trees/v2026.11.0%3Apinegrap?', $asked[0], 'the stable tag asked first');
	pg_assert_contains('v2026.11.0-beta.202612031200', $asked[2], 'the newest beta next');

	_integrity_beta_remove($folder);
}

function test_integrity_beta_reference_stable_files_keep_the_stable_tag()
{
	$stable = array('index.php' => 's', 'includes/a.php' => 'sa');
	$folder = _integrity_beta_folder($stable);
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0' => $stable,
		'v2026.11.0-beta.202612010900' => array('index.php' => 'one', 'includes/a.php' => 'a1'),
	), $asked);

	$reference = pg_integrity_github_reference('2026.11.0', array(), '', $folder, $get);

	pg_assert_same('v2026.11.0', $reference['tag'], 'the stable tag');
	pg_assert_same(array(), $reference['other_builds'], 'the beta lists no other file');

	_integrity_beta_remove($folder);
}

function test_integrity_beta_reference_a_beta_after_the_stable_release()
{
	$beta = array('index.php' => 'one', 'includes/a.php' => 'a1');
	$folder = _integrity_beta_folder($beta);
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0' => array('index.php' => 's', 'includes/a.php' => 'sa'),
		'v2026.11.0-beta.202612010900' => $beta,
	), $asked);

	pg_assert_same('v2026.11.0-beta.202612010900', pg_integrity_github_reference('2026.11.0', array(), '', $folder, $get)['tag'], 'the beta the files are');

	// A changed file: the reference with the fewest differences, the stable
	// one on a tie, so the change is still reported.
	file_put_contents($folder . '/index.php', 'changed');
	file_put_contents($folder . '/includes/a.php', 'changed too');
	pg_assert_same('v2026.11.0', pg_integrity_github_reference('2026.11.0', array(), '', $folder, $get)['tag'], 'a tie keeps the stable tag');

	_integrity_beta_remove($folder);
}

function test_integrity_beta_reference_nothing_tagged_or_no_answer()
{
	$folder = _integrity_beta_folder(array('index.php' => 'x', 'includes/a.php' => 'y'));
	$asked = array();

	pg_assert_same('not_released', pg_integrity_github_reference('2026.11.0', array(), '', $folder, _integrity_beta_github(array(), $asked)), 'no tag at all');
	pg_assert_same(false, pg_integrity_github_reference('2026.11.0', array(), '', $folder, _integrity_beta_github(array(), $asked, 403)), 'the tag list not answered');

	_integrity_beta_remove($folder);
}

function test_integrity_beta_reference_build_file_names_the_build_its_files_are()
{
	$folder = _integrity_beta_folder(array('index.php' => 'two', 'includes/a.php' => 'a2'));
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0-beta.202612010900' => array('index.php' => 'one', 'includes/a.php' => 'a1'),
		'v2026.11.0-beta.202612031200' => array('index.php' => 'two', 'includes/a.php' => 'a2'),
	), $asked);

	$reference = pg_integrity_github_reference('2026.11.0', array(), 'v2026.11.0-beta.202612031200', $folder, $get);
	pg_assert_same('v2026.11.0-beta.202612031200', $reference['tag'], 'the build file names the build');
	pg_assert_same('2026.11.0@v2026.11.0-beta.202612031200', $reference['key'], 'kept under the build');

	$asked = array();
	pg_assert_same('not_released', pg_integrity_github_reference('2026.11.0', array(), '', null, $get), 'without the folder only the stable tag');
	pg_assert_same(1, count($asked), 'one question');

	_integrity_beta_remove($folder);
}

// The files of a newer build put in place by hand: the build file still
// names the build before them.
function test_integrity_beta_reference_stale_build_file_takes_the_build_on_disk()
{
	$old = array('index.php' => 'one', 'includes/a.php' => 'a1');
	$new = array('index.php' => 'two', 'includes/a.php' => 'a2', 'includes/added.php' => 'n');
	$folder = _integrity_beta_folder($new);
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0-beta.202612130434' => $old,
		'v2026.11.0-beta.202612162344' => $new,
	), $asked);

	$reference = pg_integrity_github_reference('2026.11.0', array(), 'v2026.11.0-beta.202612130434', $folder, $get);

	pg_assert_same('v2026.11.0-beta.202612162344', $reference['tag'], 'the build the files are');
	pg_assert_same('2026.11.0@v2026.11.0-beta.202612130434', $reference['key'], 'kept under the key the record asks for');
	pg_assert_true(pg_integrity_reference_current($reference, '2026.11.0', 'v2026.11.0-beta.202612130434'), 'the integrity check and the scan take it');
	pg_assert_same(0, pg_integrity_tree_mismatches($reference['files'], $folder, array()), 'every file matches');
	pg_assert_true(isset($reference['files']['includes/added.php']), 'the added file is listed');

	_integrity_beta_remove($folder);
}

// The newer build only added files: the older tree matches every file it
// lists, the newer one lists more.
function test_integrity_beta_reference_stale_build_file_newer_build_only_added_files()
{
	$old = array('index.php' => 'one', 'includes/a.php' => 'a1');
	$new = array('index.php' => 'one', 'includes/a.php' => 'a1', 'includes/added.php' => 'n');
	$folder = _integrity_beta_folder($new);
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0-beta.202612130434' => $old,
		'v2026.11.0-beta.202612162344' => $new,
	), $asked);

	pg_assert_same('v2026.11.0-beta.202612162344', pg_integrity_github_reference('2026.11.0', array(), 'v2026.11.0-beta.202612130434', $folder, $get)['tag'], 'the build that lists the added files');

	_integrity_beta_remove($folder);
}

function test_integrity_beta_reference_changed_file_is_still_reported()
{
	$old = array('index.php' => 'one', 'includes/a.php' => 'a1');
	$new = array('index.php' => 'two', 'includes/a.php' => 'a2');
	$folder = _integrity_beta_folder($old);
	file_put_contents($folder . '/includes/a.php', 'tampered');
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0-beta.202612130434' => $old,
		'v2026.11.0-beta.202612162344' => $new,
	), $asked);

	foreach (array('v2026.11.0-beta.202612130434', '') as $git_ref) {
		$reference = pg_integrity_github_reference('2026.11.0', array(), $git_ref, $folder, $get);

		pg_assert_same('v2026.11.0-beta.202612130434', $reference['tag'], 'the build closest to the files (' . $git_ref . ')');
		pg_assert_same(1, pg_integrity_tree_mismatches($reference['files'], $folder, array()), 'the changed file is reported (' . $git_ref . ')');
	}

	_integrity_beta_remove($folder);
}

// Every build of the version is known to the reference, so a file of an
// earlier build left on disk is never taken for a stranger's.
function test_integrity_beta_reference_keeps_the_files_of_the_other_builds()
{
	$old = array('index.php' => 'one', 'includes/a.php' => 'a1', 'includes/retired.php' => 'r');
	$new = array('index.php' => 'two', 'includes/a.php' => 'a2');
	$folder = _integrity_beta_folder($new);
	$asked = array();
	$get = _integrity_beta_github(array(
		'v2026.11.0-beta.202612130434' => $old,
		'v2026.11.0-beta.202612162344' => $new,
	), $asked);

	$reference = pg_integrity_github_reference('2026.11.0', array(), 'v2026.11.0-beta.202612162344', $folder, $get);

	pg_assert_same('v2026.11.0-beta.202612162344', $reference['tag'], 'the build on record, its files on disk');
	pg_assert_same(array('includes/retired.php'), $reference['other_builds'], 'what only another build lists');

	_integrity_beta_remove($folder);
}

// The integrity check asks again, inside the hourly limit, when a cache
// it took no longer matches the files.
function test_integrity_beta_reference_refetch_when_disk_moved_on()
{
	pg_assert_true(pg_integrity_reference_refetch(3, true, false), 'differences, may ask, not just fetched');
	pg_assert_false(pg_integrity_reference_refetch(0, true, false), 'nothing differs');
	pg_assert_false(pg_integrity_reference_refetch(3, false, false), 'asked within the hour');
	pg_assert_false(pg_integrity_reference_refetch(3, true, true), 'fetched in this request');
}

function test_integrity_beta_tags_newest_first()
{
	$asked = array();
	$tags = array();

	foreach (array('202611300800', '202612031200', '202612010900', '202612021000') as $stamp) {
		$tags['v2026.11.0-beta.' . $stamp] = array();
	}

	$tags['v2026.11.0-beta.x'] = array();
	$tags['v2026.11.1-beta.202612031200'] = array();

	pg_assert_same(array('v2026.11.0-beta.202612031200', 'v2026.11.0-beta.202612021000', 'v2026.11.0-beta.202612010900'),
		pg_integrity_beta_tags('2026.11.0', _integrity_beta_github($tags, $asked)), 'three, newest first, this version only');
}

// A site with no build file stays on its build while newer betas are
// tagged: past the newest three, older builds are asked until one matches.
function test_integrity_beta_reference_an_older_build_than_the_newest_three()
{
	$stamps = array('202612031440', '202612092158', '202612101241', '202612130434', '202612162216', '202612162344', '202612181245');
	$tags = array();

	foreach ($stamps as $index => $stamp) {
		$tags['v2026.11.0-beta.' . $stamp] = array('index.php' => 'build' . $index, 'includes/a.php' => 'a' . $index);
	}

	$folder = _integrity_beta_folder($tags['v2026.11.0-beta.202612130434']);
	$asked = array();

	$reference = pg_integrity_github_reference('2026.11.0', array(), '', $folder, _integrity_beta_github($tags, $asked));

	pg_assert_same('v2026.11.0-beta.202612130434', $reference['tag'], 'the fourth newest, the build on disk');
	pg_assert_same(0, pg_integrity_tree_mismatches($reference['files'], $folder, array()), 'every file matches');
	pg_assert_false((bool) preg_grep('#202612101241#', $asked), 'no older build asked once one matched');

	_integrity_beta_remove($folder);
}

// The newest three are asked every time (their files protect a retired
// build's files from Quarantine); an older one only when none matched.
function test_integrity_beta_reference_older_builds_not_asked_after_a_match()
{
	$tags = array();

	foreach (array('202612101241', '202612130434', '202612162216', '202612162344', '202612181245') as $index => $stamp) {
		$tags['v2026.11.0-beta.' . $stamp] = array('index.php' => 'build' . $index);
	}

	$folder = _integrity_beta_folder($tags['v2026.11.0-beta.202612181245']);
	$asked = array();

	$reference = pg_integrity_github_reference('2026.11.0', array(), '', $folder, _integrity_beta_github($tags, $asked));

	pg_assert_same('v2026.11.0-beta.202612181245', $reference['tag'], 'the newest');
	pg_assert_true((bool) preg_grep('#trees/v2026\.11\.0-beta\.202612162216#', $asked), 'the third newest still asked');
	pg_assert_false((bool) preg_grep('#trees/v2026\.11\.0-beta\.202612130434#', $asked), 'the fourth newest not');

	_integrity_beta_remove($folder);
}

// Tampered files match no build: every beta up to the limit is asked, and
// the files are still reported.
function test_integrity_beta_reference_tampered_files_ask_up_to_the_limit()
{
	$tags = array();

	for ($index = 0; $index < PG_INTEGRITY_BETA_TAGS_MAX + 3; $index++) {
		$tags['v2026.11.0-beta.2026120' . sprintf('%05d', 10000 + $index)] = array('index.php' => 'build' . $index);
	}

	$folder = _integrity_beta_folder(array('index.php' => 'changed'));
	$asked = array();

	$reference = pg_integrity_github_reference('2026.11.0', array(), '', $folder, _integrity_beta_github($tags, $asked));

	pg_assert_same(1, pg_integrity_tree_mismatches($reference['files'], $folder, array()), 'still reported');
	pg_assert_same(PG_INTEGRITY_BETA_TAGS_MAX, count(preg_grep('#/git/trees/v2026\.11\.0-beta\.#', $asked)), 'at most the limit');

	_integrity_beta_remove($folder);
}
