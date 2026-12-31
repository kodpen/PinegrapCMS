<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The updates ("Translate on save", "Update translations") that carry the
 * texts of form records: one whose text left the store with its record still
 * ends. The functions of jobs.php and store.php are read into a namespace of
 * this test and run against a database in memory.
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
require_once(__DIR__ . '/helpers/sqlite.php');

/** The tables of the store with an empty update 1, null without SQLite. */
function translation_record_updates_test_store()
{
	static $loaded = false;

	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	if (!$loaded) {
		$loaded = true;
		$code = 'namespace pg_test_tr_updates;' . "\n" . <<<'PHP'
class db { public static $con, $pdo, $changed = 0; }
class calls { public static $extracted = array(), $announced = 0; }
const PG_FUNCTIONS_DIR = __DIR__ . '/none';
function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) {
	// Statements that join in an UPDATE are MySQL's alone; the store has no
	// translation for them to find here.
	if (preg_match('/^\s*UPDATE \w+ \w+\s+INNER JOIN/', $sql)) { db::$changed = 0; return true; }
	$sql = preg_replace('/ON DUPLICATE KEY UPDATE.*$/s', 'ON CONFLICT (string_id, language) DO UPDATE SET text = excluded.text', $sql);
	db::$changed = db::$pdo->exec($sql);
	return true;
}
function db_values($sql) { return db::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_items($sql) { return db::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) {
	if (strpos($sql, '_LOCK(') !== false) { return '1'; }
	$rows = db_values($sql);
	return $rows ? $rows[0] : '';
}
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return db::$pdo->lastInsertId(); }
function pg_tr_job_announce_finished($id, $fallback) { calls::$announced++; }
function pg_tr_scope_extract($scope) { calls::$extracted[] = $scope; }
function pg_tr_scope_owners($scope) { return array(); }
function pg_tr_engine($key) { return array('kind' => 'server', 'ready' => true); }
function pg_tr_pending_string_ids($language, $owners) { return array_map('intval', db_values("SELECT id FROM translation_strings WHERE id NOT IN (SELECT string_id FROM translations) ORDER BY id")); }
function pg_tr_reviewed_kept() { return false; }
function pg_picture_tr_translation_written() { }
function pg_tr_invalidate_pages() { }
function pg_tr_write_keeps_verdicts() { return true; }
PHP;

		foreach (array(
			'jobs.php'  => array('pg_tr_job_create', 'pg_tr_job_get', 'pg_tr_job_waiting', 'pg_tr_job_skip_translated', 'pg_tr_job_close_if_complete', 'pg_tr_auto_update'),
			'store.php' => array('pg_tr_save_translation'),
		) as $file => $names) {
			$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/' . $file);

			foreach ($names as $name) {
				preg_match('/^function ' . $name . '\(.*?\n\}\n/ms', $source, $match);
				$code .= "\n" . preg_replace('/^\s*require_once.*$/m', '', $match[0]);
			}
		}

		eval($code);
	}

	$pdo = pg_test_sqlite();
	$pdo->exec('CREATE TABLE translation_strings (id INTEGER PRIMARY KEY, source_text)');
	$pdo->exec('CREATE TABLE translations (string_id INTEGER, language, text, engine, status, suspicious, updated_by, created_at, updated_at, UNIQUE (string_id, language))');
	$pdo->exec("CREATE TABLE translation_jobs (id INTEGER PRIMARY KEY, language, engine, scope, status, total, done_count INTEGER DEFAULT 0, failed_count INTEGER DEFAULT 0, created_by, created_at, finished_at)");
	$pdo->exec("CREATE TABLE translation_job_items (job_id INTEGER, string_id INTEGER, status DEFAULT 'waiting')");
	$pdo->exec("INSERT INTO translation_strings VALUES (1, 'Of a deleted record'), (2, 'Of another record')");
	\pg_test_tr_updates\db::$pdo = $pdo;

	return $pdo;
}

// The record was deleted while its text waited: nobody could answer the item,
// so the update stayed open and no later save of the form opened another.
function test_translation_record_updates_end_without_a_text_that_is_gone()
{
	$pdo = translation_record_updates_test_store();

	if ($pdo === null) {
		return;
	}

	$job = \pg_test_tr_updates\pg_tr_job_create('en', 'google', 'records:7', array(1, 2));
	$pdo->exec('DELETE FROM translation_strings WHERE id = 1');

	pg_assert_same(array(2), array_map('intval', array_column(\pg_test_tr_updates\pg_tr_job_waiting($job), 'id')), 'the other text is asked for');
	pg_assert_same('queued', \pg_test_tr_updates\pg_tr_job_get($job)['status'], 'open while it waits');

	$pdo->exec('DELETE FROM translation_strings WHERE id = 2');
	pg_assert_same(array(), \pg_test_tr_updates\pg_tr_job_waiting($job), 'nothing left to ask for');

	$row = \pg_test_tr_updates\pg_tr_job_get($job);
	pg_assert_same(array('done', 2, 0), array($row['status'], (int) $row['done_count'], (int) $row['failed_count']), 'the update has ended');
}

// Records are saved one after the other under their form's one scope: the
// second one's text goes out while the first one's update is open, and the
// first one's is not sent twice.
function test_translation_record_updates_a_later_save_while_one_is_open()
{
	$pdo = translation_record_updates_test_store();

	if ($pdo === null) {
		return;
	}

	$save = function ($scope) {
		return \pg_test_tr_updates\pg_tr_auto_update(array('en' => array('engine' => 'google')), $scope, 1);
	};
	$carried = function ($job) use ($pdo) {
		return array_map('intval', $pdo->query("SELECT string_id FROM translation_job_items WHERE job_id = $job ORDER BY string_id")->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(1, $save('records:7'), 'the first save');
	pg_assert_same(0, $save('records:7'), 'saved again with nothing new');
	$pdo->exec("INSERT INTO translation_strings VALUES (3, 'Of the next record')");
	pg_assert_same(1, $save('records:7'), 'the next record');
	pg_assert_same(array(array(1, 2), array(3)), array($carried(1), $carried(2)), 'each text once');

	pg_assert_same(1, $save('page:4'), 'a page');
	$pdo->exec("INSERT INTO translation_strings VALUES (4, 'Of the page')");
	pg_assert_same(0, $save('page:4'), 'a page waits for its next save, as before');
}

// The rows of a Record rows field are records of a form of their own, saved
// with the record that lists them: their texts go out with that save.
function test_translation_record_updates_rows_are_saved_with_their_record()
{
	pg_assert_same(array(9, 12), pg_tr_rows_forms_of(7, array(
		1 => array('kind' => 'rows', 'reference_page_id' => 9),
		2 => array('kind' => 'reference', 'reference_page_id' => 8),
		3 => array('kind' => 'rows', 'reference_page_id' => 12),
		4 => array('kind' => 'rows', 'reference_page_id' => 9),
		5 => array('kind' => 'rows', 'reference_page_id' => 7),
		6 => array('kind' => 'rows', 'reference_page_id' => 0),
	)), 'each form of rows once, never the record\'s own');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
	pg_assert_true(preg_match('/^function pg_tr_records_saved\(.*?\n\}\n/ms', $source, $match) === 1, 'the save is found');
	pg_assert_contains('pg_tr_rows_forms_of($form_page_id, pg_coll_field_kinds($form_page_id))', $match[0], 'asked at a record\'s save');
}

// The engine answers for a minute; a record deleted or erased meanwhile is
// not kept as its translation, which nothing would ever remove.
function test_translation_record_updates_an_answer_for_a_text_that_is_gone()
{
	$pdo = translation_record_updates_test_store();

	if ($pdo === null) {
		return;
	}

	$pdo->exec('DELETE FROM translation_strings WHERE id = 1');
	pg_assert_same(false, \pg_test_tr_updates\pg_tr_save_translation(1, 'en', 'Personal words', 'google'), 'not written');
	pg_assert_same(true, \pg_test_tr_updates\pg_tr_save_translation(2, 'en', 'Its words', 'google'), 'the other is');
	pg_assert_same(true, \pg_test_tr_updates\pg_tr_save_translation(2, 'en', 'Its new words', 'google'), 'and again');
	pg_assert_same(array(array('string_id' => 2, 'text' => 'Its new words')), array_map(function ($row) {
		return array('string_id' => (int) $row['string_id'], 'text' => $row['text']);
	}, $pdo->query('SELECT string_id, text FROM translations')->fetchAll(PDO::FETCH_ASSOC)), 'what the store holds');

	// The text goes first, so no answer comes in between.
	$drop = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
	pg_assert_true(strpos($drop, 'DELETE FROM translation_strings WHERE id IN') < strpos($drop, 'DELETE FROM translations WHERE string_id IN'), 'the order of the two');
}
