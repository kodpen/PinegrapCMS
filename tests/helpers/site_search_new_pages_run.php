<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the notes of new pages (includes/fn/site_search_new_pages.php) over a
 * small site in SQLite and prints what each step answered as JSON. A process
 * of its own, because the test runner has the real db_values().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_new_db = new PDO('sqlite::memory:');
$pg_new_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_new_db->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_search INT, page_folder INT)');
$pg_new_db->exec('CREATE TABLE search_items (page_id INT, url TEXT)');
$pg_new_db->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');
// 1 and 2 are new, 3 is off the site search, 4 has a line, 5 shows a record
// with one, 6 is a draft.
$pg_new_db->exec('INSERT INTO page VALUES (1, 1, 10), (2, 1, 10), (3, 0, 10), (4, 1, 10), (5, 1, 10), (6, 1, 99)');
$pg_new_db->exec("INSERT INTO search_items VALUES (4, 'about'), (5, 'article?r=A1')");

function pg_schema_has($table)
{
	return true;
}

function pg_page_draft_folder_id()
{
	return 99;
}

function db_values($sql)
{
	global $pg_new_db;

	return $pg_new_db->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
	global $pg_new_db;

	return $pg_new_db->query($sql)->fetchColumn();
}

function db_q($sql, $params)
{
	global $pg_new_db;

	$sql = str_replace(
		'ON DUPLICATE KEY UPDATE value = IF(LENGTH(value) > 60000, value, CONCAT(value, \',\', VALUES(value)))',
		'ON CONFLICT(name) DO UPDATE SET value = CASE WHEN LENGTH(value) > 60000 THEN value ELSE value || \',\' || excluded.value END', $sql);

	return $pg_new_db->prepare($sql)->execute($params);
}

function pg_cron_due_again($name, $seconds)
{
	global $pg_new_due;

	$pg_new_due = array($name, $seconds);
}

// The lists of the site: page 2 shows the records of one, page 4 of another.
function pg_search_open_lists()
{
	return array(array('page_id' => 2, 'codes' => array('B1' => true, 'B2' => true)), array('page_id' => 4, 'codes' => array('C1' => true)));
}

function pg_search_index_delta_new_of_list(array $open)
{
	return $open['codes'];
}

// The functions above stand in for this file's.
$pg_new_source = str_replace(
	"require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');", '',
	(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_search_new_pages.php'));
eval('?>' . $pg_new_source);

$pg_new_out = array(
	'none'   => pg_search_new_pages_note(array(3, 4, 5, 6, 0, 'x')),
	'empty'  => pg_search_new_pages_take(),
	'noted'  => pg_search_new_pages_note(array(1, 3, 4, 5, 6)),
	'second' => pg_search_new_pages_note(array(2, 1)),
);
$pg_new_out['taken'] = pg_search_new_pages_take();
$pg_new_out['again'] = pg_search_new_pages_take();
$pg_new_out['targets'] = pg_search_new_pages_targets($pg_new_out['taken']);
$pg_new_out['no_targets'] = pg_search_new_pages_targets(array());
pg_search_new_pages_leave(array(2, 4, 5));
$pg_new_out['due'] = $pg_new_due;
$pg_new_out['left'] = pg_search_new_pages_take();

echo json_encode($pg_new_out);
