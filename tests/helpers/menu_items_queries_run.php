<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the rows of the menu items screen (view_menu_items.php) and the
 * parent pick list of the menu item form (get_menu_item_options()) over a
 * menu in an in-memory SQLite database, and prints both with the statements
 * each ran as JSON. The code is the product's own, read from its files; only
 * mysqli_*() is replaced. A process of its own, because the test runner has
 * the real db_*().
 *
 * Usage: php menu_items_queries_run.php <items> <drafts folder id>
 *
 * Not a test file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class db { public static $con = true; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function menu_run_query($connection, $sql)
{
	global $pdo, $ran;

	$ran[] = (string) preg_replace('/\s+/', ' ', trim($sql));

	// The probes of the drafts schema: it is there.
	if (strpos($sql, 'SHOW COLUMNS') === 0) {
		return new ArrayIterator(array(array('Field' => 'x')));
	}

	return new ArrayIterator(array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)));
}

function menu_run_assoc($rows)
{
	$row = $rows->current();
	$rows->next();

	return $row;
}

function menu_run_row($rows)
{
	$row = menu_run_assoc($rows);

	return is_array($row) ? array_values($row) : $row;
}

function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function get_relative_time($options) { return ''; }
function pg_row_own_name($name, $id) { return $name; }
function pg_recycle_bin_folder_ids() { return array(8, 9); }
// Folder 9 lies in the bin (8).
function pg_folder_access_tree()
{
	return array('bin' => 8, 'rows' => array(
		1 => array('folder_parent' => 0), 7 => array('folder_parent' => 1), 8 => array('folder_parent' => 1), 9 => array('folder_parent' => 8),
	));
}

function menu_run_code($code)
{
	return str_replace(array('mysqli_query(', 'mysqli_fetch_assoc(', 'mysqli_fetch_row(', 'mysqli_num_rows('),
		array('menu_run_query(', 'menu_run_assoc(', 'menu_run_row(', 'count('), $code);
}

function menu_run_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The functions $names of a file, from its own text.
function menu_run_load($file, array $names)
{
	$source = menu_run_source($file);
	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		$code .= $found[0] . "\n";
	}

	eval(menu_run_code($code));
}

menu_run_load('includes/fn/core.php', array('pg_db_counters', 'pg_db_run', 'pg_db_bind', 'db_q', 'pg_db_kept', 'pg_db_keepable', 'pg_db_written_words',
	'pg_db_kept_drop', 'pg_db_keep', 'pg_db_kept_answer', 'db_value', 'db_items'));
menu_run_load('includes/authentication.php', array('pg_folder_in_bin_chain', 'pg_folder_binned'));
menu_run_load('includes/fn/designer.php', array('pg_page_draft_ready', 'pg_page_draft_folder_id', 'pg_page_is_draft'));
menu_run_load('includes/fn/content.php', array('pg_menu_tree', 'pg_menu_tree_from_rows', 'pg_menu_tree_flatten', 'pg_menu_item_link_note',
	'pg_menu_page_offline', 'get_menu_item_options', 'pg_menu_item_options_from_tree'));

foreach (array(
	'CREATE TABLE config (draft_folder_id INTEGER)',
	'INSERT INTO config VALUES (' . (int) $argv[2] . ')',
	'CREATE TABLE folder (folder_id INTEGER)',
	'INSERT INTO folder VALUES (1), (7), (8), (9)',
	'CREATE TABLE user (user_id INTEGER, user_username)',
	'CREATE TABLE page (page_id INTEGER, page_name, page_folder INTEGER)',
	"INSERT INTO page VALUES (1, 'about', 1), (2, 'draft', 7), (3, 'binned', 9)",
	'CREATE TABLE menu_items (id INTEGER, menu_id INTEGER, parent_id INTEGER, name, sort_order INTEGER, link_page_id INTEGER DEFAULT 0, link_url DEFAULT \'\','
		. ' link_target DEFAULT \'\', security INTEGER DEFAULT 0, class DEFAULT \'\', created_user_id INTEGER DEFAULT 0, created_timestamp INTEGER DEFAULT 0,'
		. ' last_modified_user_id INTEGER DEFAULT 0, last_modified_timestamp INTEGER DEFAULT 0)',
	// Item 1 has two levels under it, siblings of one place, and a child kept
	// in another menu; 8 and 9 are each other's parent, 10 has none.
	"INSERT INTO menu_items (id, menu_id, parent_id, name, sort_order, link_page_id, link_url) VALUES
		(1, 5, 0, 'One & only', 2, 1, ''), (2, 5, 0, 'First', 1, 2, ''), (3, 5, 1, 'Under one', 1, 3, ''), (4, 5, 1, 'Same place', 1, 77, ''),
		(5, 5, 3, 'Deep', 1, 0, '/x'), (6, 6, 1, 'Other menu', 1, 1, ''), (7, 5, 6, 'Under the other menu', 1, 1, ''),
		(8, 5, 9, 'Loop', 1, 1, ''), (9, 5, 8, 'Loop', 1, 1, ''), (10, 5, 99, 'Orphan', 1, 1, '')",
) as $sql) {
	$pdo->exec($sql);
}

for ($i = 1; $i <= (int) $argv[1]; $i++) {
	$pdo->exec('INSERT INTO menu_items (id, menu_id, parent_id, name, sort_order, link_page_id) VALUES (' . (100 + $i) . ', 5, ' . (($i % 2) ? 0 : 99 + $i) . ", 'More', 9, 1)");
}

// The part of the screen between its item query and its form object.
$screen = menu_run_source('view_menu_items.php');
$from = strpos($screen, "\nfunction get_menu_items(");
$to = strpos($screen, "\ninclude_once('liveform.class.php');");

if (($from === false) || ($to === false)) {
	throw new RuntimeException('the rows of the screen are not found');
}

if (strpos(substr($screen, $from, $to - $from), 'get_page_name(') !== false) {
	menu_run_load('includes/fn/ecommerce.php', array('get_page_name'));
	function db($sql) { return db_value($sql); }
}

$_GET = array('id' => '5');
$number_of_results = 0;
$output_rows = '';
eval(menu_run_code(substr($screen, $from, $to - $from)));

preg_match_all('~<a href="[^"]*">(.*?)</a></td>\s*<td class="align-middle text-break">(.*?)</td>~s', $output_rows, $cells, PREG_SET_ORDER);
$answer = array('rows' => array_map(function ($cell) { return array($cell[1], trim(strip_tags($cell[2]))); }, $cells), 'rows_ran' => $ran);

$ran = array();
$answer['options'] = get_menu_item_options(5, 3, 0, 1, 4);
$answer['options_ran'] = $ran;
$answer['options_new'] = get_menu_item_options('5', 0, 0, 1, 0);

echo json_encode($answer);
