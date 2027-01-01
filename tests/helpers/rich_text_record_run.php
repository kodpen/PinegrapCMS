<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/rich_text_record.php on a database in memory for
 * tests/rich_text_record_test.php, in a process of its own: which filter each
 * record is printed through, how many questions a list asks, and what a
 * record holds after it was given to an account.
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
define('PG_TEST_RUNNER', true);
define('HOSTNAME_SETTING', 'www.example.org');

class S
{
	public static $pdo;
	public static $asked = 0;
	public static $fails = '';
}

require_once __DIR__ . '/source_reader.php';
require_once __DIR__ . '/function_text.php';
require_once __DIR__ . '/sqlite.php';
S::$pdo = pg_test_sqlite();

function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_schema_has($table, $column = null) { return true; }
// The folder 5 is the one t-folder may edit.
function pg_page_person_edit_access($page_id, $page_folder, $user_id, $role) { S::$asked++; return ((int) $page_folder === 5) && ((int) $user_id === 3); }
function db_items($sql) { S::$asked++; return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function test_fetch($result) { return $result->fetch(PDO::FETCH_ASSOC); }
function db_q($sql, $values = array())
{
	if ((S::$fails !== '') && (strpos($sql, S::$fails) === 0)) {
		return false;
	}

	$done = S::$pdo->prepare(($sql === 'START TRANSACTION') ? 'BEGIN' : $sql);

	return $done->execute($values) ? $done : false;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/editor.php';

eval(pg_test_function_text('includes/fn/core.php', 'pg_dom_html') . "\n?>"
	. str_replace('mysqli_fetch_assoc(', 'test_fetch(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php')));

$body = '<p class="lead">T <a href="/a">in</a> <a href="https://out.example/">out</a></p>';

foreach (array(
	'CREATE TABLE page (page_id INT, page_folder INT)',
	'CREATE TABLE user (user_id INT, user_role INT, user_manage_forms TEXT)',
	'CREATE TABLE forms (id INT, page_id INT, user_id INT, last_modified_user_id INT, submitted_timestamp INT)',
	'CREATE TABLE form_fields (id INT, type TEXT, wysiwyg INT, office_use_only INT)',
	'CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT, type TEXT)',
	'CREATE TABLE imports (id INT, finished_at INT)',
	'CREATE TABLE import_items (import_id INT, kind TEXT, item_id INT)',
	'INSERT INTO page VALUES (50, 5), (60, 6)',
	// 1 a manager, 2 a member, 3 the forms right and the folder 5, 4 the forms
	// right alone, 5 the folder's rights are not asked without the forms right.
	"INSERT INTO user VALUES (1, 2, 'no'), (2, 3, 'no'), (3, 3, 'yes'), (4, 3, 'yes')",
	"INSERT INTO form_fields VALUES (1, 'text area', 1, 0), (2, 'text area', 0, 0), (3, 'text area', 1, 1)",
	'INSERT INTO imports VALUES (1, 1000)',
	"INSERT INTO import_items VALUES (1, 'record', 20), (1, 'record', 21), (1, 'record', 22), (1, 'comment', 23), (1, 'record', 24), (1, 'record', 25)",
) as $sql) {
	S::$pdo->exec($sql);
}

// id => page, sender, last writer, sent at
$records = array(
	1  => array(50, 1, 1, 10),
	2  => array(50, 0, 0, 10),
	3  => array(50, 2, 2, 10),
	4  => array(50, 0, 1, 10),
	5  => array(50, 2, 1, 10),
	6  => array(50, 1, 2, 10),
	7  => array(50, 3, 1, 10),
	8  => array(60, 3, 1, 10),
	9  => array(50, 4, 4, 10),
	10 => array(50, 99, 1, 10),
	11 => array(50, 1, 99, 10),
	12 => array(50, 1, 0, 10),
	20 => array(50, 0, 1, 10),
	21 => array(50, 2, 1, 10),
	22 => array(50, 0, 2, 10),
	23 => array(50, 0, 1, 10),
	24 => array(50, 0, 1, 5000),
	25 => array(50, 0, 0, 10),
);

foreach ($records as $id => $record) {
	S::$pdo->exec('INSERT INTO forms VALUES (' . $id . ', ' . implode(', ', $record) . ')');
}

$out = array('profiles' => pg_record_rich_text_profiles(array_merge(array_keys($records), array(777))));

// A hundred records of people met before, and of people not met.
for ($i = 100; $i < 200; $i++) {
	S::$pdo->exec('INSERT INTO forms VALUES (' . $i . ', 50, ' . (($i % 2) ? 1 : 3) . ', 3, 10)');
}

S::$asked = 0;
pg_record_rich_text_profiles(range(100, 199));
$out['asked'] = S::$asked;

S::$asked = 0;
$plain = array(array('form_id' => 1, 'field_type' => 'text area', 'field_wysiwyg' => 0, 'data' => 'x'));
$out['plain'] = (pg_record_rich_text_rows($plain) === $plain) ? S::$asked : -1;

$rows = pg_record_rich_text_rows(array(
	array('form_id' => 1, 'field_type' => 'text area', 'field_wysiwyg' => 1, 'data' => $body),
	array('form_id' => 2, 'field_type' => 'text area', 'field_wysiwyg' => 1, 'data' => $body),
));
$out['rows'] = array_column($rows, 'rich_profile');

// The record 2, sent without an account, is given to the manager.
foreach (array(array(1, $body, 'html'), array(2, $body, 'standard'), array(3, $body, 'html')) as $answer) {
	db_q('INSERT INTO form_data (form_id, form_field_id, data, type) VALUES (2, ?, ?, ?)', $answer);
}

$claim = function () { return db_q('UPDATE forms SET user_id = 1 WHERE id = 2') !== false; };
$stored = function () { return array_column(db_items('SELECT data FROM form_data WHERE form_id = 2 ORDER BY form_field_id'), 'data'); };
$sender = function () { return (int) db_items('SELECT user_id FROM forms WHERE id = 2')[0]['user_id']; };

$out['lost'] = array(pg_record_give_claimed(2, function () { return false; }), $sender(), $stored() === array($body, $body, $body));
S::$fails = 'UPDATE form_data';
$out['broken'] = array(pg_record_give_claimed(2, $claim), $sender(), $stored() === array($body, $body, $body));
S::$fails = '';
$out['given'] = array(pg_record_give_claimed(2, $claim), $sender(), $stored());
$out['given_profile'] = pg_record_rich_text_profile(2);

// The team changes its status.
db_q('UPDATE forms SET last_modified_user_id = 1 WHERE id = 2');
$out['printed'] = pg_sanitize_rich_text($stored()[0], pg_record_rich_text_profile(2));
$out['body'] = $body;

echo json_encode($out);
