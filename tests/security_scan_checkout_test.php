<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Security Scan on a git checkout ahead of the release tag it
 * is judged by: the paths git's index tracks (pg_security_checkout_index_places())
 * join the reference (pg_security_files_reference_pick()), so a product file
 * added after the tag is neither listed as an unknown PHP file nor moved to
 * quarantine, while a file git does not track still is.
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

/**
 * A git index file holding these paths, in the given format version.
 */
function _checkout_index(array $paths, $version = 2, $hash_size = 20)
{
	sort($paths, SORT_STRING);
	$out = 'DIRC' . pack('N', $version) . pack('N', count($paths));
	$previous = '';

	foreach ($paths as $path) {
		// ctime, mtime, dev, ino, mode, uid, gid, size, hash, flags
		$entry = str_repeat("\0", 24) . pack('N', 0100644) . str_repeat("\0", 12) . str_repeat("\x11", $hash_size);
		$entry .= pack('n', min(strlen($path), 0xFFF));

		if ($version === 4) {
			$common = 0;

			while (($common < strlen($previous)) && ($common < strlen($path)) && ($previous[$common] === $path[$common])) {
				$common++;
			}

			$entry .= _checkout_varint(strlen($previous) - $common) . substr($path, $common) . "\0";
			$previous = $path;
		} else {
			$entry .= $path;
			$entry .= str_repeat("\0", 8 - (strlen($entry) % 8));
		}

		$out .= $entry;
	}

	return $out . str_repeat("\0", $hash_size);
}

// git's offset varint (varint.c), as index version 4 writes it.
function _checkout_varint($value)
{
	$bytes = chr($value & 127);

	while ($value >>= 7) {
		$value--;
		$bytes = chr(128 | ($value & 127)) . $bytes;
	}

	return $bytes;
}

function _checkout_paths()
{
	return array(
		'README.md',
		'pinegrap/index.php',
		'pinegrap/includes/fn/notification_records.php',
		'pinegrap/includes/fn/record_files.php',
		'pinegrap/includes/api/resources/comments.php',
		'tools/test.php',
	);
}

function test_checkout_index_lists_the_tracked_files_of_the_software()
{
	foreach (array(2, 3, 4) as $version) {
		$places = pg_security_checkout_index_places(_checkout_index(_checkout_paths(), $version), 'pinegrap/');

		pg_assert_true(is_array($places), 'version ' . $version . ' is read');
		pg_assert_true(isset($places['includes/fn/notification_records.php']), 'a module, version ' . $version);
		pg_assert_true(isset($places['index.php']), 'a root file, version ' . $version);
		pg_assert_false(isset($places['tools/test.php']), 'outside the software folder, version ' . $version);
		pg_assert_false(isset($places['README.md']), 'the repository root, version ' . $version);
		pg_assert_same(4, count($places), 'four files under the folder, version ' . $version);
	}

	$whole = pg_security_checkout_index_places(_checkout_index(_checkout_paths()), '');
	pg_assert_true(isset($whole['pinegrap/index.php']) && isset($whole['README.md']), 'no prefix: every path');

	$sha256 = pg_security_checkout_index_places(_checkout_index(_checkout_paths(), 2, 32), 'pinegrap/', 32);
	pg_assert_true(isset($sha256['includes/fn/record_files.php']), 'a SHA-256 repository');
}

function test_checkout_index_unreadable_is_null()
{
	$good = _checkout_index(_checkout_paths());

	pg_assert_same(null, pg_security_checkout_index_places('', 'pinegrap/'), 'empty');
	pg_assert_same(null, pg_security_checkout_index_places('XXXX' . substr($good, 4), 'pinegrap/'), 'no DIRC signature');
	pg_assert_same(null, pg_security_checkout_index_places(substr($good, 0, 4) . pack('N', 9) . substr($good, 8), 'pinegrap/'), 'an unknown version');
	pg_assert_same(null, pg_security_checkout_index_places(substr($good, 0, 100), 'pinegrap/'), 'cut short');
	pg_assert_same(null, pg_security_checkout_index_places(substr($good, 0, 8) . pack('N', 99) . substr($good, 12), 'pinegrap/'), 'more entries than the file holds');
}

// The sandbox that reported #16601: the reference is the last beta tag's
// tree, the checkout is ahead of it with two modules the tag lacks.
function test_checkout_files_join_the_reference_of_an_older_tag()
{
	$git_ref = 'v2026.11.0-beta.202612181245';
	$cache = array('version' => '2026.11.0', 'key' => pg_integrity_reference_key('2026.11.0', $git_ref), 'files' => array('index.php' => 'a', 'includes/api/resources/comments.php' => 'b'));
	$checkout = pg_security_checkout_index_places(_checkout_index(_checkout_paths()), 'pinegrap/');

	$plain = pg_security_files_reference_pick(null, $cache, '2026.11.0', 'example.com', $git_ref);
	pg_assert_false(isset($plain['places']['includes/fn/notification_records.php']), 'the tag alone lacks it (red before the fix)');

	$picked = pg_security_files_reference_pick(null, $cache, '2026.11.0', 'example.com', $git_ref, $checkout);
	pg_assert_same('github', $picked['source'], 'still the tag tree');
	pg_assert_true(isset($picked['places']['includes/fn/notification_records.php']), 'a module added after the tag');
	pg_assert_true(isset($picked['places']['index.php']), 'the tag tree kept');
	pg_assert_true($picked['key'] !== $plain['key'], 'another key, so the findings it lists are cleared');

	$row = array('kind' => 'file_php_unknown', 'place' => 'includes/fn/notification_records.php', 'severity' => 'high');
	pg_assert_same('in_reference', pg_security_quarantine_refusal($row, $picked, false), 'never moved by a fix');
	pg_assert_same(array(), pg_security_file_sightings('includes/fn/notification_records.php', isset($picked['places']['includes/fn/notification_records.php']), array()), 'not listed as unknown');

	$planted = array('kind' => 'file_php_unknown', 'place' => 'includes/fn/planted.php', 'severity' => 'high');
	pg_assert_same('', pg_security_quarantine_refusal($planted, $picked, false), 'a file git does not track is still moved');
	pg_assert_same('file_php_unknown', pg_security_file_sightings('includes/fn/planted.php', isset($picked['places']['includes/fn/planted.php']), array())[0]['kind'], 'and still listed');

	$ids = pg_security_files_cleared_ids(array(array('id' => 7, 'kind' => 'file_php_unknown', 'place' => 'includes/fn/notification_records.php')), $picked['places']);
	pg_assert_same(array(7), $ids, 'the stale finding is cleared');
}

function test_checkout_unreadable_index_gives_no_reference()
{
	$git_ref = 'v2026.11.0-beta.202612181245';
	$cache = array('version' => '2026.11.0', 'key' => pg_integrity_reference_key('2026.11.0', $git_ref), 'files' => array('index.php' => 'a'));
	$picked = pg_security_files_reference_pick(null, $cache, '2026.11.0', 'example.com', $git_ref, false);

	pg_assert_same('', $picked['source'], 'a checkout whose files cannot be listed is not judged by the tag');

	$row = array('kind' => 'file_php_unknown', 'place' => 'includes/fn/notification_records.php');
	pg_assert_same('no_reference', pg_security_quarantine_refusal($row, $picked, false), 'and nothing at the root or under includes/ is moved');
}

function test_checkout_the_running_repository_is_read()
{
	$found = pg_security_checkout_find(dirname(PG_FUNCTIONS_DIR) . '/no_such_folder/pinegrap');
	pg_assert_same(null, $found, 'no checkout: none');

	if (!is_file(dirname(PG_FUNCTIONS_DIR) . '/.git/index')) {
		return;
	}

	$found = pg_security_checkout_find(PG_FUNCTIONS_DIR);
	pg_assert_true(is_array($found), 'this repository is a checkout');
	pg_assert_same('pinegrap/', $found['prefix'], 'the software folder inside it');

	$places = pg_security_checkout_index_places((string) file_get_contents($found['index']), $found['prefix'], $found['hash_size']);
	pg_assert_true(is_array($places) && isset($places['includes/fn/security_scan_files.php']), 'its own index is read');
}
