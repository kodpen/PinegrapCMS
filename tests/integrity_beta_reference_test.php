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
	foreach (array('includes/a.php', 'index.php') as $path) {
		@unlink($folder . '/' . $path);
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

		if (preg_match('#/git/trees/([^?]+)\?#', $url, $m) && isset($tags[rawurldecode($m[1])])) {
			$tree = array();

			foreach ($tags[rawurldecode($m[1])] as $path => $content) {
				$tree[] = array('path' => 'pinegrap/' . $path, 'mode' => '100644', 'type' => 'blob', 'sha' => _integrity_beta_blob($content));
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
	pg_assert_contains('/git/trees/v2026.11.0?', $asked[0], 'the stable tag asked first');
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
	pg_assert_same(1, count($asked), 'no beta asked when the files are the release');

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

function test_integrity_beta_reference_build_file_or_no_folder_asks_as_before()
{
	$folder = _integrity_beta_folder(array('index.php' => 'one', 'includes/a.php' => 'a1'));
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
