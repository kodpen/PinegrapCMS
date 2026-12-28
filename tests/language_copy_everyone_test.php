<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture's copy in a language of the site where a file's
 * address is published to everyone (pg_record_file_anonymous_access(),
 * includes/record_files.php): the copy is answered as its source is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

// Folder 5 is public and 6 is not. 20 is a form's upload no page shows, 21
// lies in folder 6, 23 in folder 5; 30, 31 and 33 are their copies, 32 is one
// of a file that is gone, 34 and 35 name each other. Every copy lies in 5.
function test_language_copy_is_as_open_as_its_source()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pglc');
	file_put_contents($file, '<?php
		error_reporting(E_ALL);
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		define("PG_GET_FILE", true);
		$code = file_get_contents(PG_FUNCTIONS_DIR . "/includes/record_files.php");
		$code = str_replace(array("function pg_record_file_rows(", "function pg_record_file_folder_public("), array("function real_rows(", "function real_public("), $code);
		eval("?>" . $code);
		function pg_record_file_folder_public($folder) { return (int) $folder === 5; }
		function pg_record_file_rows($query) {
			$source = array(30 => 20, 31 => 21, 32 => null, 33 => 23, 34 => 35, 35 => 34);
			if (preg_match("/picture_file_id = .(\\d+)/", $query, $m)) {
				return array_key_exists((int) $m[1], $source) ? array(array("source_id" => $source[(int) $m[1]])) : array();
			}
			if (preg_match("/FROM files WHERE id = .(\\d+)/", $query, $m)) {
				return array(array("folder" => ((int) $m[1] === 21) ? "6" : "5", "attachment" => ((int) $m[1] === 20) ? "1" : "0"));
			}
			return array();
		}
		$out = array();
		foreach (array(20, 21, 23, 30, 31, 32, 33, 34, 40) as $id) { $out[$id] = pg_record_file_anonymous_access($id); }
		print json_encode($out);');
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	pg_assert_same(array(20 => false, 21 => false, 23 => true, 30 => false, 31 => false, 32 => false, 33 => true, 34 => false, 40 => true),
		json_decode(implode("\n", $out), true), implode("\n", $out));
}

// The lists of public files (the API's among them) name a copy only where
// its source is public by the same condition; a source that is gone is not.
function test_language_copy_in_the_public_files()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE files (id INT, folder INT, attachment INT)');
	$pdo->exec('CREATE TABLE file_translation (file_id INT, picture_file_id INT)');

	foreach (array(20 => array(5, 1), 21 => array(6, 0), 23 => array(5, 0), 30 => array(5, 0), 31 => array(5, 0), 32 => array(5, 0), 33 => array(5, 0), 40 => array(5, 0)) as $id => $file) {
		$pdo->exec('INSERT INTO files VALUES (' . $id . ', ' . $file[0] . ', ' . $file[1] . ')');
	}

	foreach (array(30 => 20, 31 => 21, 32 => 22, 33 => 23) as $copy => $source) {
		$pdo->exec('INSERT INTO file_translation VALUES (' . $source . ', ' . $copy . ')');
	}

	$found = $pdo->query('SELECT id FROM files WHERE ' . pg_files_public_sql_for(array(5)) . pg_files_open_source_sql(array(5)) . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same(array(23, 33, 40), array_map('intval', $found));
	pg_assert_contains('pg_files_open_source_sql(', (string) pg_test_function_source('pg_files_public_sql'));
}

// get_file.php reads with the file itself whether it is a copy, so a file
// that is none costs no query more.
function test_language_copy_costs_no_query_for_other_files()
{
	pg_assert_contains('ft.picture_file_id = files.id) AS copy', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php'));
	$ask = new stdClass();
	$ask->facts = array();
	$ask->files = array(array('id' => 40, 'name' => 'a.png', 'folder_id' => 5, 'attachment' => 0, 'copy' => 0));
	pg_assert_same(array(), pg_file_open_facts($ask, 'sources'), 'no database is there to be asked');
}
