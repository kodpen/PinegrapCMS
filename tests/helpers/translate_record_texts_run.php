<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the translation API's handlers about a small site in SQLite and prints
 * their answers as JSON. A process of its own, because the test runner has the
 * real db_items() and api_ok().
 * Usage: php translate_record_texts_run.php ["files"] <STDIN: JSON object, a name =>
 *        {call (a handler), params, scopes, role, dry}; "@" as call answers
 *        pg_tr_reach_withheld() of the texts in params>
 *
 * The site: page 1 draws "Welcome" (text 1) and "Shared words" (2); the
 * records of form 7 use texts 2, 3 and 4, those of form 8 text 5; nothing
 * uses text 6. With "files" the site has pictures with texts too, named at
 * their rows below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(function ($level, $message, $file, $line) {
	if (!(error_reporting() & $level)) {
		return false;
	}

	throw new ErrorException($message, 0, $level, $file, $line);
});

$pg_reach_asked = json_decode((string) stream_get_contents(STDIN), true);

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_ENTRY', true);
define('PATH', '/');
define('TRANSLATION_READY', true);
define('TRANSLATION_SOURCE_LANGUAGE', 'en');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'example.com');
// A stored key, so the engine counts as ready; nothing is sent to it.
define('TRANSLATION_GOOGLE_KEY_ENC', 'made:up');

// PDO's own method for this is deprecated since PHP 8.5.
$pg_reach_class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pg_reach_function = ($pg_reach_class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pg_reach_db = new $pg_reach_class('sqlite::memory:');
$pg_reach_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_reach_db->$pg_reach_function('FIELD', function ($value) {
	return (int) array_search($value, array_slice(func_get_args(), 1), true) + 1;
});
$pg_reach_db->$pg_reach_function('LEFT', function ($text, $length) {
	return mb_substr((string) $text, 0, (int) $length);
});
$pg_reach_db->$pg_reach_function('SUBSTRING', function ($text, $from) {
	return mb_substr((string) $text, (int) $from - 1);
});
$pg_reach_db->$pg_reach_function('SUBSTRING_INDEX', function ($text, $mark) {
	return explode($mark, (string) $text)[0];
});
$pg_reach_db->$pg_reach_function('CHAR_LENGTH', function ($text) {
	return mb_strlen((string) $text);
});
$pg_reach_db->$pg_reach_function('IF', function ($asked, $then, $else) {
	return $asked ? $then : $else;
});
$pg_reach_db->exec("CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, hash TEXT, source_text TEXT, format TEXT DEFAULT 'plain', kind TEXT DEFAULT 'text')");
$pg_reach_db->exec("CREATE TABLE translation_uses (id INTEGER PRIMARY KEY, string_id INT, owner_type TEXT, owner_id INT, node_id TEXT DEFAULT '', field TEXT DEFAULT '', position INT DEFAULT 0, prev_string_id INT DEFAULT 0, seen_at INT DEFAULT 0)");
$pg_reach_db->exec("CREATE TABLE translations (id INTEGER PRIMARY KEY, string_id INT, language TEXT, text TEXT, engine TEXT DEFAULT 'google', status TEXT DEFAULT 'machine', suspicious INT DEFAULT 0, updated_by INT DEFAULT 0, updated_at INT DEFAULT 0)");
$pg_reach_db->exec("CREATE TABLE translation_jobs (id INTEGER PRIMARY KEY, language TEXT, engine TEXT DEFAULT 'google', scope TEXT DEFAULT 'all', status TEXT DEFAULT 'done', total INT, done_count INT, failed_count INT, error TEXT DEFAULT '', created_by INT DEFAULT 1, created_at INT DEFAULT 100, claimed_at INT DEFAULT 0, finished_at INT DEFAULT 200)");
$pg_reach_db->exec("CREATE TABLE translation_job_items (id INTEGER PRIMARY KEY, job_id INT, string_id INT, status TEXT, error TEXT DEFAULT '')");
$pg_reach_db->exec("CREATE TABLE site_languages (code TEXT, label TEXT, prefix TEXT DEFAULT '', enabled INT DEFAULT 1, engine TEXT DEFAULT 'google', index_policy TEXT DEFAULT 'all', sort_order INT DEFAULT 0)");
$pg_reach_db->exec("INSERT INTO site_languages (code, label) VALUES ('en', 'English'), ('de', 'Deutsch'), ('fr', 'French')");
$pg_reach_db->exec('CREATE TABLE translation_glossary (id INTEGER PRIMARY KEY, term TEXT, translation TEXT, language TEXT, keep INT, case_sensitive INT, note TEXT)');
$pg_reach_db->exec('CREATE TABLE file_translation (file_id INT)');
$pg_reach_db->exec("CREATE TABLE page (page_id INT, page_name TEXT, page_title TEXT, page_folder INT, page_draft_target_folder INT DEFAULT 0)");
$pg_reach_db->exec('CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)');
$pg_reach_db->exec("INSERT INTO page (page_id, page_name, page_title, page_folder) VALUES (1, 'home', 'Home', 1), (7, 'form-a', 'Form A', 2), (8, 'form-b', 'Form B', 3)");
$pg_reach_db->exec('CREATE TABLE forms (id INT, page_id INT)');
$pg_reach_db->exec('INSERT INTO forms VALUES (1, 7), (2, 7), (3, 8)');
$pg_reach_db->exec("INSERT INTO custom_form_pages VALUES (7, 'Form A'), (8, 'Form B')");

foreach (array(1 => 'Welcome', 2 => 'Shared words', 3 => 'Answer one', 4 => 'Answer two', 5 => 'Answer three', 6 => 'Old words', 7 => 'Page words', 8 => 'Record words') as $id => $text) {
	$pg_reach_db->exec("INSERT INTO translation_strings (id, hash, source_text) VALUES ($id, '" . str_repeat((string) $id, 40) . "', '$text')");
}

$pg_reach_db->exec("INSERT INTO translation_uses (string_id, owner_type, owner_id, field, position) VALUES
	(1, 'page', 1, 'text', 1), (2, 'page', 1, 'text', 2),
	(2, 'form_records', 7, 'r1:1', 1), (3, 'form_records', 7, 'r1:2', 2), (4, 'form_records', 7, 'r2:1', 3), (5, 'form_records', 8, 'r3:9', 1),
	(7, 'page', 99, 'text', 1), (8, 'form_records', 7, 'r99:1', 4)");
$pg_reach_db->exec("INSERT INTO translations (string_id, language, text) VALUES (1, 'de', 'T1'), (3, 'de', 'T3'), (5, 'de', 'T5')");
// 1: page and records; 2: records alone; 3: opened for records; 4: the
// failed text is a record's; 5: also texts nothing on the site uses.
$pg_reach_db->exec("INSERT INTO translation_jobs (id, language, scope, total, done_count, failed_count) VALUES (1, 'de', 'all', 4, 2, 2), (2, 'de', 'all', 1, 1, 0), (3, 'de', 'records:7', 1, 1, 0), (4, 'de', 'all', 2, 1, 1), (5, 'fr', 'all', 5, 0, 5)");
$pg_reach_db->exec("INSERT INTO translation_job_items (job_id, string_id, status, error) VALUES (1, 1, 'done', ''), (1, 2, 'failed', 'no'), (1, 4, 'failed', 'no'), (1, 3, 'skipped', ''),
	(2, 3, 'done', ''), (3, 2, 'done', ''), (4, 1, 'done', ''), (4, 5, 'failed', 'no'),
	(5, 1, 'failed', 'no'), (5, 3, 'failed', 'no'), (5, 6, 'failed', 'no'), (5, 7, 'failed', 'no'), (5, 8, 'failed', 'no')");

$pg_reach_db->exec('CREATE TABLE files (id INT, name TEXT, folder INT DEFAULT 1, attachment INT DEFAULT 0)');
$pg_reach_db->exec('CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, file_id INT DEFAULT 0)');
$pg_reach_db->exec("CREATE TABLE comments (id INTEGER PRIMARY KEY, file_id INT DEFAULT 0, item_type TEXT DEFAULT '')");
// The files pg_files_refusals() closes: to everybody, and to role 3 as well.
$pg_reach_closed = array(1 => array(26), 3 => array(26, 22, 23));
$pg_reach_file_asks = 0;

if (($argv[1] ?? '') === 'files') {
	// file => its text, attachment, form_data.form_id (-1: no answer names it)
	foreach (array(
		20 => array('Site picture', 0, -1),
		21 => array('Upload words', 1, 1),
		22 => array('Closed upload', 1, 1),
		23 => array('Chosen picture', 0, 2),
		24 => array('Gone picture', null, -1),
		25 => array('Comment picture', 1, -1),
		26 => array('Replaced upload', 1, -1),
		27 => array('Order upload', 1, 0),
		28 => array('Reply upload', 1, -1),
	) as $file => $about) {
		$id = $file - 11;
		$pg_reach_db->exec("INSERT INTO translation_strings (id, hash, source_text) VALUES ($id, '" . str_repeat(chr(88 + $id), 40) . "', '$about[0]')");
		$pg_reach_db->exec("INSERT INTO translation_uses (string_id, owner_type, owner_id, node_id, field) VALUES ($id, 'file', $file, 'l1', 'text')");
		// A page in another language has shown it.
		$pg_reach_db->exec("INSERT INTO file_translation VALUES ($file)");
		$pg_reach_db->exec("INSERT INTO translations (string_id, language, text) VALUES ($id, 'de', 'T$id')");

		if ($about[1] !== null) {
			$pg_reach_db->exec("INSERT INTO files (id, name, attachment) VALUES ($file, 'f$file.png', $about[1])");
		}

		if ($about[2] >= 0) {
			$pg_reach_db->exec("INSERT INTO form_data (form_id, file_id) VALUES ($about[2], $file)");
		}
	}

	$pg_reach_db->exec('INSERT INTO comments (file_id, item_type) VALUES (25, \'\'), (28, \'submitted_form\')');
	// A page draws a text of a closed upload too.
	$pg_reach_db->exec("INSERT INTO translation_uses (string_id, owner_type, owner_id, field) VALUES (1, 'file', 22, 'text')");
	$pg_reach_db->exec("INSERT INTO translation_jobs (id, language, scope, total, done_count, failed_count) VALUES (6, 'de', 'file:22', 1, 1, 0), (7, 'de', 'file:20', 1, 1, 0)");
	$pg_reach_db->exec("INSERT INTO translation_job_items (job_id, string_id, status) VALUES (6, 1, 'done'), (7, 9, 'done')");
}

class pg_reach_answer extends Exception
{
	public $answer;

	public function __construct($answer)
	{
		parent::__construct('');
		$this->answer = $answer;
	}
}

function pg_reach_rows($sql) { global $pg_reach_db; return $pg_reach_db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { throw new Exception('A read wrote: ' . $sql); }
function db_items($sql) { return pg_reach_rows($sql); }
function db_item($sql) { return pg_reach_rows($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? array_values($row)[0] : null; }
function db_values($sql) { return array_map(function ($row) { return array_values($row)[0]; }, pg_reach_rows($sql)); }
function pg_schema_has($table, $column = '') { return true; }
function pg_api_panel_require($name) { require_once(PG_FUNCTIONS_DIR . '/includes/api/' . $name . '.php'); return true; }
function pg_software_language_spoken() { return 'en'; }
function get_folders_that_user_has_access_to($user_id) { return array(2); }
function pg_page_judged_folder_sql($folder_ids) { return 'page_folder IN (' . implode(',', array_map('intval', (array) $folder_ids)) . ')'; }
function pg_files_refusals($ids, $person = null)
{
	global $pg_reach_db, $pg_reach_closed, $pg_reach_file_asks;

	$pg_reach_file_asks++;
	$there = db_values('SELECT id FROM files');
	$refused = array();

	foreach ($ids as $id) {
		if (!in_array((int) $id, array_map('intval', $there), true)) {
			$refused[(int) $id] = 'missing';
		} elseif (empty($person['id']) || in_array((int) $id, $pg_reach_closed[$GLOBALS['pg_reach_as']['role']], true)) {
			$refused[(int) $id] = 'attachment';
		}
	}

	return $refused;
}
function decode_ssl_keys($cipher, $iv) { return 'made-up'; }
function api_current_scopes() { return $GLOBALS['pg_reach_as']['scopes']; }
function api_current_app() { return array('id' => 1, 'name' => 'App', 'owner' => array('id' => 5, 'role' => $GLOBALS['pg_reach_as']['role'])); }
function api_time($time) { return (string) $time; }
function api_ok($data) { throw new pg_reach_answer($data); }
function escape_like($text) { return $text; }
function api_ok_list($data, $limit, $next = null) { throw new pg_reach_answer(array('data' => $data, 'next' => $next)); }
function api_fail($status, $code, $message, $field = '') { throw new pg_reach_answer(array('status' => $status, 'code' => $code)); }
function api_cursor_encode($sort, $id) { return (string) $id; }
function api_cursor_decode($cursor) { return array('s' => $cursor, 'i' => $cursor); }
function api_dry_run_requested() { return !empty($GLOBALS['pg_reach_as']['dry']); }
function api_dry_run_stop($would, $object, $detail = array()) { if (api_dry_run_requested()) { throw new pg_reach_answer($detail); } }

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');

pg_tr_load();
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');

$pg_reach_out = array();

foreach ($pg_reach_asked as $name => $asked) {
	$GLOBALS['pg_reach_as'] = $asked + array('scopes' => array('translations:read', 'translations:write'), 'role' => 1, 'dry' => false);

	try {
		if ($asked['call'] === '@waiting') {
			$waiting = pg_tr_reach_item_where(translate_api_reach());
			$pg_reach_out[$name] = db_values("SELECT s.source_text FROM translation_job_items i INNER JOIN translation_strings s ON s.id = i.string_id WHERE i.job_id = 5 AND $waiting ORDER BY s.id");
		} elseif ($asked['call'] === '@asks') {
			$pg_reach_file_asks = 0;
			translate_api_reach();
			$pg_reach_out[$name] = $pg_reach_file_asks;
		} elseif ($asked['call'] === '@nobody') {
			$pg_reach_out[$name] = db_values('SELECT DISTINCT s.source_text FROM translation_uses u INNER JOIN translation_strings s ON s.id = u.string_id WHERE ' . pg_tr_reach_where(true, null) . ' ORDER BY s.id');
		} elseif ($asked['call'] === '@') {
			$owner = array('id' => 5, 'role' => $GLOBALS['pg_reach_as']['role']);
			$reach = pg_tr_reach_where(in_array('forms:read', $GLOBALS['pg_reach_as']['scopes'], true), $owner);
			$pg_reach_out[$name] = array_map(function ($id) use ($reach) { return pg_tr_reach_withheld($id, $reach); }, $asked['params']);
		} else {
			call_user_func($asked['call'], $asked['params'] ?? array());
		}
	} catch (pg_reach_answer $answer) {
		$pg_reach_out[$name] = $answer->answer;
	} catch (Throwable $failure) {
		$pg_reach_out[$name] = array('threw' => $failure->getMessage() . ' ' . basename($failure->getFile()) . ':' . $failure->getLine());
	}
}

echo json_encode($pg_reach_out);
