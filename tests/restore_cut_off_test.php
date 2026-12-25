<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a restore whose dump lost its end (includes/fn/backup_restore.php):
 * a dump that was surely cut is refused, a whole one is never asked about, and
 * one whose end cannot be known says what the backup lacks before anything of
 * the site is dropped.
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

// One part of a dump as mysqldump.php writes it.
function pg_test_cut_part($tables)
{
	$sql = "-- mysqldump-php https://github.com/ifsnop/mysqldump-php\n--\n-- Host: localhost\tDatabase: site\n\n/*!40101 SET NAMES utf8 */;\n";

	foreach ($tables as $table) {
		$sql .= "--\n-- Table structure for table `$table`\n--\n\nCREATE TABLE `$table` (\n  `id` int(10)\n);\nINSERT INTO `$table` VALUES (1,'a; b');\n";
	}

	return $sql . "/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;\n\n-- Dump completed on: Fri, 25 Dec 2026 10:00:00 +0000\n";
}

// Reads a dump line by line as pg_restore_step() does, without a database.
function pg_test_cut_end($sql)
{
	$state = array();
	$query = '';

	foreach (preg_split('/(?<=\n)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $line) {

		$trimmed = trim($line);

		if (($trimmed === '') || (substr($trimmed, 0, 2) === '--')) {
			if ($query === '') {
				$state = pg_restore_dump_line($state, $trimmed === '' ? '--' : $trimmed);
			}
			continue;
		}

		$query .= $line;

		if (!preg_match('/;\s*$/', $line)) {
			continue;
		}

		if (preg_match('/^CREATE TABLE/', $query)) {
			$state['dump_part_tables'] = (isset($state['dump_part_tables']) ? $state['dump_part_tables'] : 0) + 1;
		}

		$state = pg_restore_dump_line($state, '');
		$query = '';
	}

	return pg_restore_dump_end($state, $query);
}

function pg_test_cut_file($sql)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_cut_');
	file_put_contents($path, $sql);
	$cut = pg_restore_dump_cut($path);
	unlink($path);

	return $cut;
}

function test_restore_cut_off_own_dump_is_refused_at_every_cut()
{
	$whole = pg_test_cut_part(array('config', 'orders', 'user'));

	pg_assert_same('whole', pg_test_cut_end($whole), 'whole');
	pg_assert_same(false, pg_test_cut_file($whole), 'whole, by its two ends');

	$cuts = array(
		'inside config' => strpos($whole, '`id`') + 2,
		'right after config' => strpos($whole, "--\n-- Table structure for table `orders`"),
		'inside an INSERT' => strpos($whole, 'INSERT INTO `orders`') + 24,
		'between two statements' => strpos($whole, 'INSERT INTO `user`'),
		'before the last line only' => strpos($whole, '-- Dump completed'),
	);

	foreach ($cuts as $name => $length) {
		$part = substr($whole, 0, $length);
		pg_assert_same('cut', pg_test_cut_end($part), $name);
		pg_assert_same(true, pg_test_cut_file($part), $name . ', by its two ends');
	}
}

function test_restore_cut_off_other_programs()
{
	$plain = "CREATE TABLE `config` (\n  `id` int(10)\n);\nINSERT INTO `config` VALUES (1);\n";

	pg_assert_same('unknown', pg_test_cut_end($plain), 'no last line, nothing open');
	pg_assert_same('cut', pg_test_cut_end($plain . "INSERT INTO `page` VALUES (1,'ab"), 'open statement');
	pg_assert_same('unknown', pg_test_cut_end($plain . "/* the end */\n"), 'a comment is not a statement');
	pg_assert_same('whole', pg_test_cut_end("-- MySQL dump 10.13\n" . $plain . "-- Dump completed on 2026-12-25\n"), 'mysqldump');
	pg_assert_same('unknown', pg_test_cut_end("-- MySQL dump 10.13\n" . $plain), 'mysqldump without its last line');
	pg_assert_same(false, pg_test_cut_file($plain), 'left to the question');
}

// The backup of an update: a dump a table, then one without tables.
function test_restore_cut_off_joined_dump_of_an_update()
{
	$note = "-- Pinegrap database backup\n--\n";
	$tables = $note . pg_test_cut_part(array('config')) . pg_test_cut_part(array('user'));

	pg_assert_same('whole', pg_test_cut_end($tables . pg_test_cut_part(array())), 'whole');
	pg_assert_same('unknown', pg_test_cut_end($tables), 'cut between two parts');
	pg_assert_same('cut', pg_test_cut_end($tables . "-- mysqldump-php https://github.com/ifsnop/mysqldump-php\n"), 'cut in a part');
}

// The two lines the refusal rests on are written by the library itself.
function test_restore_cut_off_library_still_writes_both_lines()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/mysqldump.php');

	pg_assert_contains('"-- mysqldump-php https', $source, 'heading');
	pg_assert_contains("'-- Dump completed'", $source, 'last line');
	pg_assert_same(false, array_key_exists('skip-comments', pg_backup_dump_settings('utf8mb4')), 'comments stay on');
}

function test_restore_cut_off_core_tables()
{
	pg_assert_same('', pg_restore_core_error(array('page', 'config', 'user')), 'a site');

	foreach (array('config', 'user', 'page') as $table) {
		pg_assert_contains($table, pg_restore_core_error(array_diff(array('config', 'user', 'page'), array($table))), $table);
	}
}

// A backup of an older version rightly lacks the tables of the later ones.
function test_restore_cut_off_newer_tables_are_not_lost_ones()
{
	$live = array('config', 'orders', 'chat_messages', 'oauth_codes', 'own_table');
	$system = array('config', 'orders', 'chat_messages', 'oauth_codes');

	pg_assert_same(array('lost' => array('orders'), 'newer' => array('chat_messages', 'oauth_codes')), pg_restore_missing_tables($live, array('config'), $system, '2026.4.1'), '2026.4.1');
	pg_assert_same(array('lost' => array('orders', 'chat_messages'), 'newer' => array('oauth_codes')), pg_restore_missing_tables($live, array('config'), $system, '2026.4.9'), '2026.4.9');
	pg_assert_same(array('lost' => array(), 'newer' => array()), pg_restore_missing_tables($live, $system, $system, '2026.4.9'), 'none missing');
	pg_assert_true(in_array('dashboard', pg_restore_newer_tables('2017.2'), true), 'the one file of the old versions is read');
	pg_assert_true(in_array('erp_edoc_log', pg_restore_newer_tables('2026.4.3'), true), 'a table a version renamed');
}

function test_restore_cut_off_half_copied_folder()
{
	$root = sys_get_temp_dir() . '/pg_cut_' . bin2hex(random_bytes(4));
	mkdir($root . '/backup', 0755, true);
	mkdir($root . '/site');
	file_put_contents($root . '/site/a.jpg', 'a');
	file_put_contents($root . '/site/b.jpg', 'b');
	file_put_contents($root . '/site/new.jpg', 'n');
	file_put_contents($root . '/backup/a.jpg', 'a');

	$missing = pg_restore_files_missing(array('a.jpg', 'b.jpg', 'gone.jpg', '', '../site/a.jpg'), $root . '/backup', $root . '/site');
	$none = pg_restore_files_missing(array('a.jpg'), $root . '/nowhere', $root . '/site');

	pg_backup_delete_tree($root);

	pg_assert_same(array('b.jpg'), $missing, 'only what the backup names, lacks and the site has');
	pg_assert_same(array(), $none, 'no folder: the files of the site are kept');
}

function test_restore_cut_off_owner_proof()
{
	pg_assert_same(true, pg_restore_owner_proved('u', 'p', 'u', 'p'), 'both right');
	pg_assert_same(false, pg_restore_owner_proved('u', 'x', 'u', 'p'), 'wrong password');
	pg_assert_same(false, pg_restore_owner_proved('x', 'p', 'u', 'p'), 'wrong user');
	pg_assert_same(false, pg_restore_owner_proved('u', '', 'u', ''), 'an empty password proves nothing');
	pg_assert_same(false, pg_restore_owner_proved(array('u'), array('p'), 'u', 'p'), 'not text');
}

// The database's password opens the lock only while there is no table of users.
function test_restore_cut_off_owner_unlock_needs_the_users_gone()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$start = strpos($source, 'function install_unlock_by_owner(');
	$block = substr($source, (int) $start, strpos($source, 'function output_install_lock_screen(', (int) $start) - (int) $start);
	$check = strpos($block, "(pg_restore_table_missing('user') == false) || (pg_restore_owner_proved(");

	pg_assert_true($check !== false, 'both are asked');
	pg_assert_true($check < strpos($block, 'set_install_unlocked('), 'before the screen is unlocked');
}

function test_restore_cut_off_question_stops_by_default()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/install/states.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/install/run.php');

	$html = pg_install_ui_restore_question(array('folder' => '<b>x', 'bytes' => 1234567, 'whole' => false, 'version' => '2026.4.9', 'lost' => array('orders' => 12, 'tags' => 0), 'newer' => array('oauth_codes' => 3), 'last' => array('table' => 'page', 'rows' => 1, 'site' => 2), 'files' => array()), '0123456789abcdef');

	pg_assert_contains('1 234 567', $html, 'the size');
	pg_assert_contains('>orders<', $html, 'a table with rows is named');
	pg_assert_same(false, strpos($html, '>tags<'), 'an empty one is only counted');
	pg_assert_contains('oauth_codes', $html, 'the rows of a later version');
	pg_assert_same(false, strpos($html, '<b>x'), 'the name is escaped');
	pg_assert_true(strpos($html, 'value="restore_discard"') < strpos($html, 'restore_accept'), 'stopping comes first');
}

// The question stands before anything is dropped or renamed.
function test_restore_cut_off_asked_before_the_swap()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$ask = strpos($source, 'pg_restore_report($install_restore, get_tables()');

	pg_assert_true($ask !== false, 'asked');
	pg_assert_true($ask < strpos($source, 'pg_restore_swap($install_restore, get_tables())'), 'before the swap');
}
