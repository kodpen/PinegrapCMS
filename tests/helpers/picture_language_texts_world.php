<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site for tests/picture_language_texts_test.php: a picture (file 7) with
 * the texts "Summer sale" and "Only today", another one (file 8) with "Autumn
 * menu", the languages German, French and Arabic beside English, in an SQLite
 * database. The translation store and the picture's hooks are the product's
 * own; the file's edit right and its live document are given by the test
 * ($test_refusal, $test_live). The including script has $pg_dir; it prints
 * null without SQLite.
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
	echo 'null';
	exit;
}

ini_set('error_log', (DIRECTORY_SEPARATOR === '\\') ? 'NUL' : '/dev/null');

require_once __DIR__ . '/sqlite.php';

define('PG_FUNCTIONS_DIR', $pg_dir);
define('DB_DATABASE', 'picture_language_texts_' . getmypid() . '_' . bin2hex(random_bytes(4)));
define('PATH', '/');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$pdo = pg_test_sqlite(array('CHAR_LENGTH' => function ($text) { return mb_strlen((string) $text); }));
$test_sql = array();
$test_refusal = null;
$test_live = array('doc' => array('v' => 1, 'layers' => array()), 'hash' => str_repeat('a', 40), 'kind' => 'canvas', 'base' => null, 'save' => null);

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function pg_schema_has($table, $column = '') { return true; }
function encode_url_path($path) { return rawurlencode($path); }
function pg_tr_load() {}
function pg_image_edit_correction_code($code) { return true; }
function pg_dir_writable($path) { return is_writable($path); }
function pg_tr_ready() { return true; }
function pg_tr_source_language() { return 'en'; }
function pg_tr_language_row($code) { $rows = pg_tr_languages(); return isset($rows[$code]) ? $rows[$code] : null; }
function pg_tr_languages() { return array('en' => array('code' => 'en', 'label' => 'English'), 'de' => array('code' => 'de', 'label' => 'German'), 'fr' => array('code' => 'fr', 'label' => 'French'), 'ar' => array('code' => 'ar', 'label' => 'Arabic')); }
function pg_image_editor_refusal($message, $status = 200) { return array(array('status' => 'error', 'message' => $message), $status); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ($text['vars'] as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']);
	}

	return $text['string'];
}

function db($sql)
{
	global $pdo, $test_sql;

	if (preg_match('/^\s*(INSERT|UPDATE|DELETE)/', $sql)) {
		$test_sql[] = $sql;
	}

	// MySQL's upsert and its UPDATE over a join, as SQLite writes them.
	if (strpos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
		$sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(string_id, language) DO UPDATE SET', $sql);
		$sql = preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $sql);
	}

	if (preg_match('/^\s*UPDATE file_translation ft(.*)SET ft\.state = 2\s+WHERE(.*)$/s', $sql, $join)) {
		$sql = 'UPDATE file_translation SET state = 2 WHERE rowid IN (SELECT ft.rowid FROM file_translation ft' . $join[1] . 'WHERE' . str_replace('BINARY ', '', $join[2]) . ')';
	}

	return $pdo->query($sql);
}

function db_items($sql, $key = '') { $rows = db($sql)->fetchAll(PDO::FETCH_ASSOC); return ($key === '') ? $rows : array_column($rows, null, $key); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : null; }

// A product file without the functions this site answers itself.
function test_load($file, $without)
{
	$code = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . $file));

	foreach ($without as $name) {
		$code = preg_replace('/^function ' . $name . '\(.*?^}\n/ms', '', $code, 1, $count);

		if ($count !== 1) {
			throw new RuntimeException($name . ' is not in ' . $file);
		}
	}

	$code = preg_replace("~^\s*require_once\(PG_FUNCTIONS_DIR \. '/includes/fn/picture_translation\.php'\);~m", '', $code);
	eval('?>' . $code);
}

function pg_tr_invalidate_pages($language = '', $page_id = 0, $verdicts = true) { return 0; }
function pg_picture_tr_source_file($file_id, $user) { global $test_refusal; return array('refusal' => $test_refusal, 'row' => array('id' => (int) $file_id, 'name' => 'banner.png')); }
function pg_picture_tr_live_doc($file_id, $name) { global $test_live; return $test_live; }

test_load('/includes/translate/store.php', array('pg_tr_invalidate_pages'));
test_load('/includes/fn/picture_translation.php', array('pg_picture_tr_source_file', 'pg_picture_tr_live_doc'));
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/seo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');
test_load('/includes/translate/hand_save.php', array());

$pdo->exec('CREATE TABLE translation_glossary (id INTEGER PRIMARY KEY, language, term, translation, keep, note, case_sensitive)');
$pdo->exec('CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, hash, source_text, format)');
$pdo->exec('CREATE TABLE translation_uses (id INTEGER PRIMARY KEY, string_id INT, owner_type TEXT, owner_id INT, node_id, field, position)');
$pdo->exec('CREATE TABLE translations (id INTEGER PRIMARY KEY, string_id INT, language TEXT, text, engine, status, suspicious INT, updated_by INT, created_at, updated_at, UNIQUE (string_id, language))');
$pdo->exec('CREATE TABLE file_translation (file_id INT, language TEXT, state INT, fit INT, picture_file_id INT, drawn_at INT)');
$pdo->exec('CREATE TABLE files (id INTEGER PRIMARY KEY, name, folder)');

$pdo->exec("INSERT INTO translation_strings VALUES (1, 'h1', 'Summer sale', 'text'), (2, 'h2', 'Only today', 'text'), (3, 'h3', 'Autumn menu', 'text')");
$pdo->exec("INSERT INTO translation_uses (string_id, owner_type, owner_id, node_id, field, position) VALUES (1, 'file', 7, 'a', 'text', 0), (2, 'file', 7, 'b', 'text', 1), (3, 'file', 8, 'a', 'text', 0)");
$pdo->exec("INSERT INTO translations (string_id, language, text, engine, status, suspicious) VALUES (1, 'de', 'Sommer Verkauf', 'google', 'machine', 0), (3, 'de', 'Herbstkarte', 'manual', 'reviewed', 0)");
$pdo->exec("INSERT INTO files VALUES (7, 'banner.png', 1), (70, 'banner-de.png', 1)");
$pdo->exec("INSERT INTO file_translation VALUES (7, 'de', 1, 0, 70, 5)");

// The waiting mark this site's own name gives is taken away again.
register_shutdown_function(function () { @unlink(pg_picture_tr_mark_path()); });

/**
 * One request of the action: its HTTP status, message, each text's result,
 * how many rows were written and the German rows afterwards.
 */
function test_ask($texts, $user = array('id' => 5, 'role' => 2), $more = array())
{
	global $test_sql;

	$test_sql = array();
	list($payload, $status) = pg_picture_tr_texts_answer($more + array('file_id' => 7, 'language' => 'de', 'texts' => $texts), $user);

	return array(
		'http'     => $status,
		'message'  => isset($payload['message']) ? $payload['message'] : '',
		'results'  => isset($payload['results']) ? $payload['results'] : null,
		'language' => isset($payload['language']) ? $payload['language'] : null,
		'writes'   => count($test_sql),
		'rows'     => array_column(db_items("SELECT string_id, text, engine, status, updated_by FROM translations WHERE language = 'de' ORDER BY string_id"), null, 'string_id'),
	);
}
