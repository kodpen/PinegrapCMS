<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the writer of a designed form (pg_cf_sync_page_form(),
 * includes/fn/custom_form.php) with the database replaced by a stand-in, and
 * prints its result and the writes it made. A process of its own, because
 * the test runner has the real db().
 * Usage: php form_answers_run.php <json: rows (id, name, label, type),
 * answers (field id => count), fields, word, keep, bodies (the stored e-mail bodies),
 * columns (more columns the database has)>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_fa_input = json_decode((string) $argv[1], true);
$pg_fa_writes = array();

class db { public static $con = true; }

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($message, $user = '') { }
function pg_schema_has($table, $column = '') { return in_array($column, array_merge(array('', 'rules'), $GLOBALS['pg_fa_input']['columns'] ?? array()), true) && ($table !== 'translation_uses'); }
function get_standard_fields_for_view() { return array(); }
function pg_coll_ready() { return false; }
function check_if_pretty_urls_are_enabled($page_id) { return false; }
function pg_record_files_owned($ids, $where) { return array(); }
function pg_record_files_delete($files) { return array(); }
function pg_record_old_file_delete($column, $id) { }

function db($sql)
{
	global $pg_fa_writes;
	$pg_fa_writes[] = trim(preg_replace('/\s+/', ' ', $sql));
	return true;
}

function db_q($sql, $values = array()) { return (strpos(ltrim($sql), 'SHOW') === 0) ? false : db($sql); }
function test_insert_id() { return 1; }
function db_values($sql) { return array(); }
function db_item($sql) { return $GLOBALS['pg_fa_input']['bodies'] ?? array('administrator_email_body' => '', 'submitter_email_body' => ''); }

function db_value($sql)
{
	global $pg_fa_input;

	// The old code counted a field's rows one field at a time.
	if (preg_match("/FROM form_data WHERE form_field_id = '(\d+)'/", $sql, $found)) {
		return $pg_fa_input['answers'][$found[1]] ?? 0;
	}

	return (strpos($sql, 'custom_form_pages') !== false) ? '1' : '';
}

function db_items($sql)
{
	global $pg_fa_input;

	if (strpos($sql, 'FROM form_data') !== false) {
		$rows = array();

		foreach ($pg_fa_input['answers'] as $id => $count) {
			if (preg_match('/\b' . (int) $id . '\b/', $sql)) {
				$rows[] = array('form_field_id' => $id, 'answers' => $count);
			}
		}

		return $rows;
	}

	return preg_match('/ rss_field(?:, \w+)* FROM form_fields/', $sql) ? $pg_fa_input['rows'] : array();
}

require PG_FUNCTIONS_DIR . '/includes/fn/form_list_filters.php';
require __DIR__ . '/list_rows_load.php';
eval('?>' . test_list_rows_source('includes/fn/custom_form.php'));
require PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php';
require PG_FUNCTIONS_DIR . '/includes/fn/form_option_names.php';

$pg_fa_settings = isset($pg_fa_input['word']) ? array('__delete_answers' => $pg_fa_input['word']) : array();

if (isset($pg_fa_input['keep'])) {
	$pg_fa_settings['__keep_answers'] = $pg_fa_input['keep'];
}

$pg_fa_result = pg_cf_sync_page_form(7, $pg_fa_input['fields'], 'Survey', 1, $pg_fa_settings);

echo json_encode(array('result' => $pg_fa_result, 'writes' => $pg_fa_writes));
