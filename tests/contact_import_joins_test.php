<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the joins a contact import announces: Import Contacts and
 * Import Users gather the groups each new contact was put into
 * (pg_contact_import_joins_add()) and announce them once per group after
 * the file (pg_contact_import_announce_joins()), so "joined a group"
 * campaign profiles and contact_group.joined flows start for them. The
 * platform importers' contact writer (includes/import/write_contact.php)
 * holds its joins and the import run announces them at the end of each of
 * its slices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');

function test_contact_import_joins_gathered_per_group()
{
	$joins = array();
	$joins = pg_contact_import_joins_add($joins, 11, array(3, '5'));
	$joins = pg_contact_import_joins_add($joins, 12, array(array('id' => '3')));
	$joins = pg_contact_import_joins_add($joins, 13, array());

	pg_assert_same(array(3 => array(11, 12), 5 => array(11)), $joins, 'one list a group, in file order');
}

function test_contact_import_joins_skip_bad_values()
{
	$joins = pg_contact_import_joins_add(array(), 0, array(3));
	pg_assert_same(array(), $joins, 'no contact, no join');

	$joins = pg_contact_import_joins_add(array(), 7, array(0, '', -2, 4, 4));
	pg_assert_same(array(4 => array(7)), $joins, 'no group id, and a group named twice, once');

	$joins = pg_contact_import_joins_add($joins, 7, array(4));
	pg_assert_same(array(4 => array(7)), $joins, 'a contact once a group');
}

// Both importers gather each written join and announce after the file,
// through the one seam (pg_announce_contact_group_members()).
function test_contact_import_joins_importers_announce()
{
	foreach (array('import_contacts.php', 'import_users.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		$gather = strpos($source, 'pg_contact_import_joins_add(');
		$insert = strpos($source, 'INSERT INTO contacts_contact_groups_xref');
		$announce = strpos($source, 'pg_contact_import_announce_joins(');

		pg_assert_true($insert !== false, $file . ' writes the joins');
		pg_assert_true(($gather !== false) && ($gather > $insert), $file . ' gathers the joins it wrote');
		pg_assert_true(($announce !== false) && ($announce > $gather), $file . ' announces them after the rows');
		pg_assert_same(1, substr_count($source, 'pg_contact_import_announce_joins('), $file . ' announces once');
		pg_assert_contains("lang('The contacts put into a group start the campaign profiles and Workspace flows that follow joining it.')", $source, $file . ' says so on the screen');
	}

	$events = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
	preg_match('/^function pg_contact_import_announce_joins\(.*?^\}/ms', $events, $match);
	pg_assert_contains('pg_announce_contact_group_members(', $match[0] ?? '', 'through the seam');
}

// The contact writer holds the joins of a slice; taking them empties the hold.
function test_contact_import_joins_platform_writer_holds()
{
	pg_import_contact_joins_take();
	pg_import_contact_joins_hold(11, array(3, 5));
	pg_import_contact_joins_hold(12, array(3));
	pg_import_contact_joins_hold(0, array(3));

	pg_assert_same(array(3 => array(11, 12), 5 => array(11)), pg_import_contact_joins_take(), 'held a group at a time');
	pg_assert_same(array(), pg_import_contact_joins_take(), 'taken once');
}

// The writer holds only the rows it wrote (not a group filled by rules), and
// the run announces once, after its loop, through the one helper.
function test_contact_import_joins_platform_run_announces()
{
	$writer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');
	preg_match('/^function pg_import_write_contact\(.*?^\}/ms', $writer, $match);
	$write = $match[0] ?? '';
	$dynamic = strpos($write, 'pg_audience_group_is_dynamic(');
	$insert = strpos($write, 'INSERT IGNORE INTO contacts_contact_groups_xref');
	$hold = strpos($write, 'pg_import_contact_joins_hold(');

	pg_assert_true(($dynamic !== false) && ($insert > $dynamic), 'the writer skips a group filled by rules');
	pg_assert_true(($hold !== false) && ($hold > $insert), 'the writer holds the joins it wrote');

	preg_match('/^function pg_import_contact_joins_announce\(.*?^\}/ms', $writer, $match);
	pg_assert_contains('pg_contact_import_announce_joins(pg_import_contact_joins_take())', $match[0] ?? '', 'announced through the import helper');

	$framework = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
	preg_match('/^function pg_import_run\(.*?^\}/ms', $framework, $match);
	$run = $match[0] ?? '';
	$loop = strpos($run, 'while (microtime(true) < $stop)');
	$announce = strpos($run, 'pg_import_contact_joins_announce()');
	$release = strrpos($run, 'RELEASE_LOCK');

	pg_assert_same(1, substr_count($run, 'pg_import_contact_joins_announce()'), 'the run announces once');
	pg_assert_true(($announce !== false) && ($announce > $loop) && ($announce < $release), 'after the loop, before the lock is let go');
}
