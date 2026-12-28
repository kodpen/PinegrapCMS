<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the backup an update takes before it replaces the files, and the
 * rollback to it (includes/fn/update.php): the archive names that may be
 * read, pruned and rolled back to, the entry names that may be written under
 * the web root, and the bytecode cache helper the replace step and the
 * rollback share.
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

// The name carries the installed version and the second it was taken, and
// is a name the gate accepts.
function test_update_backup_name_round_trip()
{
	$time = mktime(9, 30, 5, 10, 19, 2026);

	pg_assert_same('pre-update-2026.11.0-20261019093005.zip', pg_update_backup_name('2026.11.0', $time));
	pg_assert_true(pg_update_backup_is_name(pg_update_backup_name('2026.11.0', $time)));
	pg_assert_true(pg_update_backup_is_name(pg_update_backup_name('2026', $time)));
	pg_assert_same('pre-update-2026.4.10-20261019093005.zip', pg_update_backup_name('2026.4.10<script>', $time));
}

// Only the names pg_update_backup_name() writes pass the gate in front of
// every read, delete and rollback.
function test_update_backup_is_name_rejects_the_rest()
{
	foreach (array(
		'pre-update-2026.11.0-2026101909300.zip',
		'pre-update-2026.11.0-20261019093005.zip.php',
		'../pre-update-2026.11.0-20261019093005.zip',
		'pre-update-2026.11.0-20261019093005',
		'pre-update--20261019093005.zip',
		'auto_backup_2026-10-43.zip',
		'pre-update-2026.11.0-20261019093005.ZIP',
		'',
	) as $name) {
		pg_assert_false(pg_update_backup_is_name($name), $name);
	}

	pg_assert_false(pg_update_backup_is_name(null));
	pg_assert_false(pg_update_backup_is_name(array('pre-update-2026.11.0-20261019093005.zip')));
}

// A package entry is written under the web root only as a plain relative file
// name; backslashes are read as separators.
function test_update_backup_safe_entry()
{
	pg_assert_same('pinegrap/init.php', pg_update_safe_entry('pinegrap/init.php'));
	pg_assert_same('pinegrap/includes/fn/core.php', pg_update_safe_entry('pinegrap\\includes\\fn\\core.php'));
	pg_assert_same('index.php', pg_update_safe_entry('index.php'));

	foreach (array(
		'',
		'pinegrap/',
		'/etc/passwd',
		'C:/Windows/win.ini',
		'c:evil.php',
		'pinegrap/../../outside.php',
		'../outside.php',
		'pinegrap/./init.php',
		'pinegrap//init.php',
		"pinegrap/in\0it.php",
	) as $name) {
		pg_assert_same('', pg_update_safe_entry($name), $name);
	}
}

// The bytecode cache helper answers in one shape whatever the server has.
function test_update_clear_opcache_shape()
{
	$answer = pg_update_clear_opcache(array('/nowhere/file.php'));

	pg_assert_same(array('running', 'cleared'), array_keys($answer));
	pg_assert_true(is_bool($answer['cleared']));
	pg_assert_true(($answer['running'] === null) || is_bool($answer['running']));
}

// The update's step list and the replace step keep the backup between the
// download and the files being written.
function test_update_backup_step_is_before_replace()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php');

	pg_assert_true(strpos($source, "array('check', 'download', 'backup', 'replace')") !== false);
	pg_assert_true(strpos($source, "case 'backup':") < strpos($source, "case 'replace':"));

	foreach (array('software_update.php', 'software_repair.php') as $screen) {
		$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		$backup = strpos($script, 'step: "backup"');
		$replace = strpos($script, 'step: "replace"');
		pg_assert_true(($backup !== false) && ($replace !== false) && ($backup < $replace), $screen);
	}
}

// Retention removes recorded archives only, by the recorded time - never by
// a name somebody uploaded - and keeps the archive just written and the
// newest archive of every version.
function test_update_backup_prune_list()
{
	$record = function ($version, $created) {
		return array('sha256' => str_repeat('a', 64), 'version' => $version, 'created' => $created, 'files' => 1, 'added' => 0, 'package' => '');
	};

	$records = array(
		'pre-update-2026.11.0-20261019090000.zip' => $record('2026.11.0', 1000),
		'pre-update-2026.12.0-20261020090000.zip' => $record('2026.12.0', 2000),
		'pre-update-2026.12.0-20261021090000.zip' => $record('2026.12.0', 3000),
		'pre-update-2026.12.0-20261022090000.zip' => $record('2026.12.0', 4000),
		'pre-update-2026.12.0-20261023090000.zip' => $record('2026.12.0', 5000),
	);

	// The old version's only archive stays although four newer ones exist.
	pg_assert_same(array('pre-update-2026.12.0-20261020090000.zip'), pg_update_backup_prune_list($records, 3));

	// A name dated far ahead does not move an archive up: the record's time counts.
	$records['pre-update-2026.12.0-29990101000000.zip'] = $record('2026.12.0', 1500);
	pg_assert_same(array('pre-update-2026.12.0-20261020090000.zip', 'pre-update-2026.12.0-29990101000000.zip'), pg_update_backup_prune_list($records, 3));

	// The archive just written is never removed.
	pg_assert_same(array('pre-update-2026.12.0-20261020090000.zip'), pg_update_backup_prune_list($records, 3, 'pre-update-2026.12.0-29990101000000.zip'));
}

// A run with a package backed up before today reuses that archive only while
// its replace never finished: a retry after a replace that failed part-way.
// Once the package's files were in place, a second repair or a repair after
// a beta build takes its own backup; the old archive holds the files from
// before the first run, and undoing the second run with it would put back
// another state than the one it replaced.
function test_update_backup_reuse_only_before_the_replace_finished()
{
	if (!function_exists('pg_update_backup_reusable')) {
		pg_assert_true(false, 'pg_update_backup_reusable() exists');
		return;
	}

	$package = str_repeat('b', 64);
	$now = 1800000000;
	$record = function ($version, $created, $package, $replaced) {
		return array('sha256' => str_repeat('a', 64), 'version' => $version, 'created' => $created, 'files' => 1, 'added' => 0, 'package' => $package, 'replaced' => $replaced);
	};

	$name = 'pre-update-2026.11.0-20270115080000.zip';

	pg_assert_same($name, pg_update_backup_reusable(array($name => $record('2026.11.0', $now - 600, $package, 0)), '2026.11.0', $package, $now), 'failed replace: reused');
	pg_assert_same('', pg_update_backup_reusable(array($name => $record('2026.11.0', $now - 600, $package, $now - 300)), '2026.11.0', $package, $now), 'replace finished');
	pg_assert_same('', pg_update_backup_reusable(array($name => $record('2026.4.10', $now - 600, $package, 0)), '2026.11.0', $package, $now), 'another version');
	pg_assert_same('', pg_update_backup_reusable(array($name => $record('2026.11.0', $now - 600, str_repeat('c', 64), 0)), '2026.11.0', $package, $now), 'another package');
	pg_assert_same('', pg_update_backup_reusable(array($name => $record('2026.11.0', $now - 90000, $package, 0)), '2026.11.0', $package, $now), 'a day old');
	pg_assert_same('', pg_update_backup_reusable(array($name => $record('2026.11.0', $now - 600, '', 0)), '2026.11.0', '', $now), 'no package hash');

	// The mark the replace step writes is kept by the record.
	pg_assert_same(array('replaced' => $now), array_intersect_key(pg_update_backup_record_mark(array($name => $record('2026.11.0', $now - 600, $package, 0)), $package, $now)[$name], array('replaced' => 0)));
	pg_assert_same(0, pg_update_backup_record_mark(array($name => $record('2026.11.0', $now - 600, $package, 0)), str_repeat('c', 64), $now)[$name]['replaced'], 'another package is not marked');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php');
	$replace = substr($source, strpos($source, "case 'replace':"));
	$mark = strpos($replace, 'pg_update_backup_mark_replaced(');
	pg_assert_true($mark !== false, 'the replace step marks the archive');
	pg_assert_true(($mark > strpos($replace, "if (!\$extract['ok'])")) && ($mark < strpos($replace, 'pg_vendor_update_record_build(')), 'marked once the files are in place');
}

// The rollback hashes and reads one private copy of the archive, never the
// file in the backup folder twice.
function test_update_backup_rollback_reads_its_copy()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
	$start = strpos($source, 'function pg_update_rollback(');
	$body = substr($source, $start);

	$copy = strpos($body, 'pg_update_rollback_copy_part($path, $archive,');
	$hash = strpos($body, "hash_file('sha256', \$archive)");
	$open = strpos($body, '$zip->open($archive)');

	pg_assert_true(($copy !== false) && ($hash !== false) && ($open !== false) && ($copy < $hash) && ($hash < $open));
	pg_assert_false(strpos($body, "hash_file('sha256', \$path)") !== false);
	pg_assert_false(strpos($body, '$zip->open($path)') !== false);
}

// Backup and rollback: the backup's manifest names the build, the rollback
// puts the file back or deletes it.
function test_update_backup_build_in_manifest_and_rollback()
{
	$manifest = pg_update_backup_manifest('2026.11.0', 1793000000, 'p.zip', 2, array('a.php'), array('version' => '2026.11.0', 'build' => 'bbbbbbb.202611051500', 'git_ref' => 'v2026.11.0-beta.202611051500'));

	pg_assert_same('bbbbbbb.202611051500', $manifest['build']);
	pg_assert_same('v2026.11.0-beta.202611051500', $manifest['git_ref']);
	pg_assert_same(array('a.php'), $manifest['added']);
	pg_assert_same('', pg_update_backup_manifest('2026.11.0', 1, 'p.zip', 0, array(), array('version' => '', 'build' => '', 'git_ref' => ''))['build'], 'no build');

	$folder = sys_get_temp_dir() . '/pg_update_backup_build_' . bin2hex(random_bytes(6));
	mkdir($folder);
	$path = $folder . '/update_build.json';

	pg_assert_true(pg_update_build_write('2026.11.0', 'ccccccc.202611061200', '', $path));
	pg_assert_true(pg_update_build_restore($manifest, $path));
	pg_assert_same('bbbbbbb.202611051500', pg_update_build_read($path, '2026.11.0')['build'], 'restored');
	pg_assert_same('v2026.11.0-beta.202611051500', pg_update_build_read($path, '2026.11.0')['git_ref']);

	pg_assert_true(pg_update_build_restore(array('version' => '2026.4.10', 'build' => ''), $path));
	pg_assert_false(is_file($path), 'deleted when the backup has none');

	pg_assert_true(pg_update_build_restore(array('version' => '2026.4.10'), $path), 'an archive made before the field');
	pg_assert_false(is_file($path));

	@rmdir($folder);
}

// The update turned the update notice off; a rollback asks the update server
// anew, or the tile would call the old version up to date for days.
function test_update_rollback_asks_for_the_update_again()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
	$body = substr($source, strpos($source, 'function pg_update_rollback('));

	$failed = strpos($body, "if (!\$extract['ok'])");
	$reset = strpos($body, 'UPDATE config SET last_software_update_check_timestamp = 0');

	pg_assert_true(($failed !== false) && ($reset !== false) && ($reset > $failed));
}

// Files of the running version the package no longer carries: Clean Up deletes
// them after the update, and the old files a rollback puts back require them.
function test_update_backup_saves_the_files_the_new_version_retired()
{
	$entries = array('pinegrap/init.php', 'pinegrap/includes/fn/a.php');
	$reference = array('init.php' => 'x', 'includes/fn/a.php' => 'x', 'includes/fn/retired.php' => 'x', 'settings.php' => 'x', '../outside.php' => 'x', 'includes/' => 'x');

	pg_assert_same(array('pinegrap/includes/fn/retired.php', 'pinegrap/settings.php'), pg_update_backup_retired($entries, $reference));
	pg_assert_same(array(), pg_update_backup_retired($entries, array()));
	pg_assert_same(array(), pg_update_backup_retired($entries, array('init.php' => 'x')));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
	$start = strpos($source, 'function pg_update_backup_begin(');
	pg_assert_true(strpos(substr($source, $start, 6000), 'pg_update_backup_retired(') !== false);
}

// The installation screen offers only recorded archives of a version the
// database has reached, newest first: their files match the database again.
function test_update_rollback_offers()
{
	$list = array(
		array('name' => 'pre-update-2026.11.0-20261201090000.zip', 'version' => '2026.11.0', 'recorded' => true),
		array('name' => 'pre-update-2026.10.2-20261130090000.zip', 'version' => '2026.10.2', 'recorded' => false),
		array('name' => 'pre-update-2026.10.2-20261129090000.zip', 'version' => '2026.10.2', 'recorded' => true),
		array('name' => 'pre-update-2026.9.0-20261001090000.zip', 'version' => '2026.9.0', 'recorded' => true),
	);

	$names = function ($rows) {
		return array_map(function ($row) {
			return $row['name'];
		}, $rows);
	};

	pg_assert_same(
		array('pre-update-2026.10.2-20261129090000.zip', 'pre-update-2026.9.0-20261001090000.zip'),
		$names(pg_update_rollback_offers($list, '2026.10.2')),
		'unrecorded and newer than the database left out');
	pg_assert_same(3, count(pg_update_rollback_offers($list, '2026.11.0')), 'the same version is offered');
	pg_assert_same(array(), pg_update_rollback_offers($list, ''), 'no database version');
	pg_assert_same(array(), pg_update_rollback_offers(array(array('name' => 'x', 'recorded' => true)), '2026.11.0'), 'a row without a version');
}

// A rollback sets config.version back to the version of the files it put
// back when the database is ahead of them: an upgrade that stopped half way
// left the database at a version between the two. The installer, where
// that rollback is offered, defines VERSION as true, so the database's own
// value is what is compared, never the constant.
function test_update_rollback_sets_the_database_back()
{
	pg_assert_true(pg_update_rollback_version_reset('2026.4.10', '2026.4.9'), 'the database ran a version past the files');
	pg_assert_true(pg_update_rollback_version_reset('2026.11.0', '2026.4.10'));
	pg_assert_false(pg_update_rollback_version_reset('2026.4.9', '2026.4.9'), 'the same version');
	pg_assert_false(pg_update_rollback_version_reset('2026.4.9', '2026.4.10'), 'the database is behind the files');
	pg_assert_false(pg_update_rollback_version_reset('1', '2026.4.9'), 'VERSION as the installer defines it');
	pg_assert_false(pg_update_rollback_version_reset('', '2026.4.9'), 'no database version');
	pg_assert_false(pg_update_rollback_version_reset(true, '2026.4.9'), 'not a string');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
	$start = strpos($source, 'function pg_update_rollback($name,');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, 'pg_update_rollback_version_reset(') !== false, 'the rollback asks the helper');
	pg_assert_true(strpos($body, "version_compare((string) VERSION") === false, 'the rollback does not compare the VERSION constant');
}

// A reinstall of the running version (a repair, another beta build, the
// stable release over a beta) sets config.version back one entry so the
// version's steps run again. When that rerun fails, the archive taken
// before the reinstall is offered: its version is the code's, the database
// stands at the entry before it. The same after a later version over a beta
// build, which sets the database back to the entry before the beta's version.
// In no other case is an archive newer than the database offered.
function test_update_rollback_offers_a_same_version_reinstall()
{
	$versions = array('2026.4.9', '2026.4.10', '2026.11.0');
	$list = array(
		array('name' => 'pre-update-2026.11.0-20261201090000.zip', 'version' => '2026.11.0', 'recorded' => true),
		array('name' => 'pre-update-2026.4.10-20261129090000.zip', 'version' => '2026.4.10', 'recorded' => true),
		array('name' => 'pre-update-2026.11.0-20261130090000.zip', 'version' => '2026.11.0', 'recorded' => false),
	);

	$names = function ($rows) {
		return array_map(function ($row) {
			return $row['name'];
		}, $rows);
	};

	pg_assert_same(
		array('pre-update-2026.11.0-20261201090000.zip', 'pre-update-2026.4.10-20261129090000.zip'),
		$names(pg_update_rollback_offers($list, '2026.4.10', '2026.11.0', $versions)),
		'the reinstall archive and the older one; unrecorded still left out');
	pg_assert_same(
		array('pre-update-2026.4.10-20261129090000.zip'),
		$names(pg_update_rollback_offers($list, '2026.4.10', '2026.12.0', array_merge($versions, array('2026.12.0')))),
		'the code is another version and the archive no beta build');

	$list[0]['build'] = 'bbbbbbb.202611051500';

	pg_assert_same(
		array('pre-update-2026.11.0-20261201090000.zip', 'pre-update-2026.4.10-20261129090000.zip'),
		$names(pg_update_rollback_offers($list, '2026.4.10', '2026.12.0', array_merge($versions, array('2026.12.0')))),
		'a later version over a beta build of 2026.11.0 set the database back too');
	pg_assert_same(
		array('pre-update-2026.4.10-20261129090000.zip'),
		$names(pg_update_rollback_offers($list, '2026.4.10', '2026.4.10', $versions)),
		'an archive newer than the code is not offered');
	pg_assert_same(
		array(),
		$names(pg_update_rollback_offers($list, '2026.4.9', '2026.11.0', $versions)),
		'the database two entries behind is an update that stopped, not a reinstall');
	pg_assert_same(
		array('pre-update-2026.4.10-20261129090000.zip'),
		$names(pg_update_rollback_offers($list, '2026.4.10', '', $versions)),
		'no code version');

	// After the rollback the database names the archive's version again.
	pg_assert_true(pg_update_rollback_version_reset('2026.4.10', '2026.11.0', '2026.11.0', $versions), 'a same-version reinstall');
	pg_assert_false(pg_update_rollback_version_reset('2026.4.9', '2026.11.0', '2026.11.0', $versions), 'two entries behind');
	pg_assert_true(pg_update_rollback_version_reset('2026.4.10', '2026.11.0', '2026.12.0', array_merge($versions, array('2026.12.0')), 'bbbbbbb.202611051500'), 'an update over a beta build');
	pg_assert_false(pg_update_rollback_version_reset('2026.4.10', '2026.11.0', '2026.12.0', array_merge($versions, array('2026.12.0'))), 'files of another version than the code');
	pg_assert_false(pg_update_rollback_version_reset('2026.4.10', '2026.11.0', '2026.4.10', $versions, 'bbbbbbb.202611051500'), 'files newer than the code');
	pg_assert_false(pg_update_rollback_version_reset('2026.11.0', '2026.11.0', '2026.11.0', $versions), 'already there');
}

// A backup runs a unit at a time: each table, then the views and triggers,
// then the files in batches, then the archive; the state after each unit is
// what the next call goes on from.
function test_update_backup_state_walks_every_unit_in_order()
{
	$state = pg_update_backup_state_start('2026.11.0', mktime(9, 30, 5, 10, 19, 2026), 'vendor_update_x.zip', str_repeat('a', 64), array('config', 'page'), array('a.php', 'b.php', 'c.php', 'd.php', 'e.php'), array('new.php'));

	pg_assert_same('pre-update-2026.11.0-20261019093005.zip', $state['name']);

	$units = array();

	for ($i = 0; $i < 20; $i++) {
		$unit = pg_update_backup_state_next($state, 2);
		$units[] = $unit;

		if ($unit['kind'] === 'done') {
			break;
		}

		$state = pg_update_backup_state_advance($state, $unit);
	}

	pg_assert_same(array(
		array('kind' => 'table', 'index' => 0, 'table' => 'config'),
		array('kind' => 'table', 'index' => 1, 'table' => 'page'),
		array('kind' => 'objects'),
		array('kind' => 'files', 'from' => 0, 'to' => 2),
		array('kind' => 'files', 'from' => 2, 'to' => 4),
		array('kind' => 'files', 'from' => 4, 'to' => 5),
		array('kind' => 'pack'),
		array('kind' => 'done'),
	), $units);
}

// A call the server stopped saved nothing for the unit it was in: the state
// read back from state.json gives that unit again, and nothing before it.
function test_update_backup_state_resumes_after_a_stopped_call()
{
	$state = pg_update_backup_state_start('2026.11.0', 0, 'p.zip', '', array('config'), array('a.php', 'b.php', 'c.php'), array());

	foreach (array(array('kind' => 'table', 'index' => 0, 'table' => 'config'), array('kind' => 'objects'), array('kind' => 'files', 'from' => 0, 'to' => 2)) as $unit) {
		$state = pg_update_backup_state_advance($state, $unit);
	}

	$saved = json_decode(json_encode($state), true);

	pg_assert_same(array('kind' => 'files', 'from' => 2, 'to' => 3), pg_update_backup_state_next($saved, 2));
	pg_assert_same(array('kind' => 'files', 'from' => 2, 'to' => 3), pg_update_backup_state_next($saved, 2), 'asking again does not move on');

	$saved = pg_update_backup_state_advance($saved, array('kind' => 'files', 'from' => 2, 'to' => 3));

	pg_assert_same(array('kind' => 'pack'), pg_update_backup_state_next($saved, 2));
	pg_assert_same(array('kind' => 'done'), pg_update_backup_state_next(pg_update_backup_state_advance($saved, array('kind' => 'pack')), 2));
}

// No files to save and no tables still pack; a batch below one is one.
function test_update_backup_state_edges()
{
	$state = pg_update_backup_state_start('2026.11.0', 0, 'p.zip', '', array(), array('a.php'), array());

	pg_assert_same(array('kind' => 'objects'), pg_update_backup_state_next($state, 0));

	$state = pg_update_backup_state_advance($state, array('kind' => 'objects'));

	pg_assert_same(array('kind' => 'files', 'from' => 0, 'to' => 1), pg_update_backup_state_next($state, 0));
	pg_assert_true(pg_update_backup_step_seconds() < 60, 'one call stays well under a proxy\'s limit');
}

// The run id names a folder under data/temp: nothing else passes.
function test_update_backup_run_id()
{
	pg_assert_same('20261218124500_0123abcd', pg_update_backup_run_id('20261218124500_0123abcd'));

	foreach (array('', '../x', '20261218124500_0123ABCD', '20261218124500_0123abcd/..', '2026121812450_0123abcd', null, array('20261218124500_0123abcd'), 5) as $value) {
		pg_assert_same('', pg_update_backup_run_id($value), var_export($value, true));
	}
}

// A step whose request got no JSON answer names the HTTP status and the
// first line of what came back: a proxy page by its title, a PHP fatal by
// its first line, a closed connection by itself.
function test_update_backup_failure_text()
{
	$script = pg_update_steps_script();

	pg_assert_contains('window.pgUpdateFailureText', $script);

	$node = function_exists('exec') ? 0 : 1;
	$version = array();

	if ($node === 0) {
		@exec('node --version 2>&1', $version, $node);
	}

	if ($node !== 0) {
		return;
	}

	$start = strpos($script, '<script>') + strlen('<script>');
	$code = 'var window = {};' . "\n" . substr($script, $start, strrpos($script, '</script>') - $start) . "\n"
		. 'var f = window.pgUpdateFailureText;' . "\n"
		. 'console.log(JSON.stringify([' . "\n"
		. '  f({status: 524, responseText: "<!DOCTYPE html>\n<html><head><title>example.com | 524: A timeout occurred</title><style>p{}</style></head><body>x</body></html>"}, "Failed."),' . "\n"
		. '  f({status: 500, responseText: "\n\n<br />\n<b>Fatal error</b>:  Allowed memory size exhausted in x.php on line 9<br />\nmore"}, "Failed."),' . "\n"
		. '  f({status: 503, responseText: ""}, "Failed."),' . "\n"
		. '  f({status: 0, responseText: ""}, "Failed."),' . "\n"
		. '  f({status: 200, responseText: "' . str_repeat('x', 210) . '"}, "Failed.")' . "\n"
		. ']));';

	$file = @tempnam(sys_get_temp_dir(), 'pgupdfail');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $code);
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(
		'Failed. The server answered with HTTP 524: example.com | 524: A timeout occurred',
		'Failed. The server answered with HTTP 500: Fatal error: Allowed memory size exhausted in x.php on line 9',
		'Failed. The server answered with HTTP 503.',
		'Failed. The connection closed before the server answered.',
		'Failed. The server answered with HTTP 200: ' . str_repeat('x', 200) . '…',
	), json_decode(implode("\n", $out), true));
}
