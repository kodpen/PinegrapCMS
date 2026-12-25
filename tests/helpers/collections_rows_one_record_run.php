<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the checks a staff save makes on a rows field (the text box of codes
 * and the rows editor of Add and Edit Submitted Form), the shared check of
 * the API and the fields a content import may fill, against small SQLite
 * tables: two records that both list one row, each a row of its own, and a
 * row no record lists. Prints JSON: each case's refusals, and the queries a
 * check takes. A process of its own, because the test runner has the real
 * db_items().
 * Usage: php collections_rows_one_record_run.php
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

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$run_count = 0;
$run_db = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$run_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$run_find = function ($code, $list) {
	$place = array_search((string) $code, explode(',', (string) $list), true);

	return ($place === false) ? 0 : $place + 1;
};
($run_db instanceof \Pdo\Sqlite) ? $run_db->createFunction('FIND_IN_SET', $run_find, 2) : $run_db->sqliteCreateFunction('FIND_IN_SET', $run_find, 2);

function db_items($sql)
{
	global $run_db, $run_count;

	$run_count++;

	return $run_db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_q($sql, $params = array())
{
	global $run_db;

	return $run_db->prepare($sql)->execute($params);
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function pg_schema_has($table, $column) { return true; }
function pg_cf_video_error($field, $value) { return null; }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

class run_liveform
{
	public $values = array();
	public $errors = array();
	public function get_field_value($name) { return $this->values[$name] ?? ''; }
	public function assign_field_value($name, $value) { $this->values[$name] = $value; }
	public function check_field_error($name) { return isset($this->errors[$name]); }
	public function unmark_error($name) { unset($this->errors[$name]); }
	public function mark_error($name, $message = '') { $this->errors[$name] = $message; }
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

$run_db->exec('CREATE TABLE custom_form_pages (page_id INT, collection INT, pretty_urls INT)');
$run_db->exec('CREATE TABLE form_fields (id INT, page_id INT, name TEXT, label TEXT, type TEXT, sort_order INT, required INT, office_use_only INT, wysiwyg INT, multiple INT, maxlength INT, validation_regex TEXT, validation_message TEXT, collection_kind TEXT, reference_page_id INT)');
$run_db->exec('CREATE TABLE form_field_options (id INT, form_field_id INT, label TEXT, value TEXT, sort_order INT)');
$run_db->exec('CREATE TABLE forms (id INT, page_id INT, reference_code TEXT, complete INT)');
$run_db->exec('CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, file_id INT, data TEXT, name TEXT, type TEXT)');
$run_db->exec("INSERT INTO custom_form_pages VALUES (30, 1, 0), (40, 1, 0)");
$run_db->exec("INSERT INTO form_fields VALUES
	(41, 40, 'step', 'Step', 'text box', 1, 1, 0, 0, 0, 0, '', '', '', 0),
	(31, 30, 'title', 'Title', 'text box', 1, 1, 0, 0, 0, 0, '', '', '', 0),
	(32, 30, 'steps', 'Steps & more', 'text box', 2, 0, 0, 0, 0, 0, '', '', 'rows', 40)");
$run_db->exec("INSERT INTO forms VALUES (1, 40, 'OWN1', 1), (2, 40, 'OWN2', 1), (3, 40, 'SHARED', 1), (4, 40, 'FREE', 1), (11, 30, 'FIRST', 1), (12, 30, 'SECOND', 1), (13, 30, 'THIRD', 1)");
$run_db->exec("INSERT INTO form_data (form_id, form_field_id, file_id, data, name, type) VALUES
	(1, 41, 0, 'Chop', 'step', ''), (2, 41, 0, 'Boil', 'step', ''), (3, 41, 0, 'Mix', 'step', ''), (4, 41, 0, 'Rest', 'step', ''),
	(11, 32, 0, 'OWN1, SHARED', 'steps', ''), (12, 32, 0, 'OWN2, SHARED', 'steps', ''), (13, 32, 0, 'GONE', 'steps', '')");

// What a save of record $form_id ('' for a new one) refuses: the field's own
// check, then the screen's, as Add and Edit Submitted Form run them.
function run_save($form_id, $values, $visitor = false)
{
	$liveform = new run_liveform();
	$liveform->values = $values;

	if (isset($values[32])) {
		pg_submitted_form_check_field($liveform, array('id' => 32, 'name' => 'steps', 'label' => 'Steps & more', 'type' => 'text box', 'rss_field' => ''), 30, false, $form_id);
	}

	pg_coll_rows_screen_check($liveform, 30, $form_id, true, true, $visitor);

	return $liveform->errors;
}

function run_rows($codes)
{
	$rows = array();

	foreach ($codes as $code) {
		$rows[] = array('code' => $code, 'values' => array('41' => 'Text'));
	}

	return array('rows_32' => json_encode($rows));
}

$run_out = array(
	'text'   => array(),
	'editor' => array(),
	'shared' => array(),
);

$run_out['text']['edit takes a row'] = run_save('11', array(32 => 'OWN1, SHARED, OWN2'));
$run_out['text']['add takes a row'] = run_save('', array(32 => 'OWN2'));
$run_out['text']['no record'] = run_save('11', array(32 => 'OWN1, SHARED, NOBODY'));
$run_out['text']['edit free'] = run_save('11', array(32 => 'OWN1, SHARED, FREE'));
$run_out['text']['add free'] = run_save('', array(32 => 'FREE'));
$run_out['text']['own'] = run_save('11', array(32 => 'OWN1'));
$run_out['text']['empty'] = run_save('11', array(32 => ''));
$run_out['text']['stored row gone'] = run_save('13', array(32 => 'GONE, FREE'));

$run_out['editor']['edit takes a row'] = run_save('11', run_rows(array('OWN1', 'SHARED', 'OWN2')));
$run_out['editor']['add takes a row'] = run_save('', run_rows(array('OWN2')));
$run_out['editor']['visitor takes a row'] = run_save('11', run_rows(array('OWN1', 'SHARED', 'OWN2')), true);
$run_out['editor']['no record'] = run_save('11', run_rows(array('OWN1', 'SHARED', 'NOBODY')));
$run_out['editor']['own'] = run_save('11', run_rows(array('SHARED', 'OWN1')));
$run_out['editor']['new row'] = run_save('11', run_rows(array('OWN1', 'SHARED', '')));

foreach (array('11' => 'OWN1', '12' => 'OWN2') as $run_form => $run_own) {
	$run_out['shared'][$run_form . ' text box unchanged'] = run_save((string) $run_form, array(32 => $run_own . ', SHARED'));
	$run_out['shared'][$run_form . ' text box free row'] = run_save((string) $run_form, array(32 => $run_own . ', SHARED, FREE'));
	$run_out['shared'][$run_form . ' text box shared off'] = run_save((string) $run_form, array(32 => $run_own));
	$run_out['shared'][$run_form . ' editor unchanged'] = run_save((string) $run_form, run_rows(array($run_own, 'SHARED')));
	$run_out['shared'][$run_form . ' editor new row'] = run_save((string) $run_form, run_rows(array($run_own, 'SHARED', '')));
	$run_out['shared'][$run_form . ' editor shared off'] = run_save((string) $run_form, run_rows(array($run_own)));
	$run_out['shared'][$run_form . ' other field'] = run_save((string) $run_form, array(31 => 'New title'));
}

// The screen's own required mark, on a text box it did not draw, is lifted.
$run_form = new run_liveform();
$run_form->mark_error(32, 'Steps is required.');
pg_coll_rows_screen_check($run_form, 30, '11', true, true);
$run_out['required mark'] = $run_form->errors;

// The API's check, its own words for the same row.
$run_out['api'] = pg_coll_rows_outside_refusal('OWN2', 40, 11, 32, 'Steps & more');

// A list of a hundred rows is asked in as many queries as a list of one.
$run_out['queries'] = array();

foreach (array(1, 99) as $run_many) {
	$run_codes = array();

	for ($run_at = 1; $run_at <= $run_many; $run_at++) {
		$run_codes[] = 'M' . $run_many . 'N' . $run_at;
		$run_db->exec("INSERT INTO forms VALUES (" . (1000 * $run_many + $run_at) . ", 40, 'M" . $run_many . 'N' . $run_at . "', 1)");
	}

	$run_count = 0;
	$run_refusal = pg_coll_rows_outside_refusal('OWN1, ' . implode(', ', $run_codes), 40, 11, 32, 'Steps');
	$run_out['queries'][] = array($run_refusal, $run_count);
}

$run_out['import fields'] = array_map('intval', array_keys(pg_import_record_form_fields(30)));

// The rows a written list drops, as the real writer deletes them: a log
// stands in for the record's delete.
function run_write($form_id, $codes, $visitor = false)
{
	global $run_db, $run_count;

	$run_db->beginTransaction();

	$fields = pg_coll_rows_fields(30);
	$gone = array();
	$ops = pg_coll_rows_db_ops($fields[32]['spec'], $form_id, $fields[32]['field'], 0);
	$ops['delete'] = function ($code) use (&$gone) { $gone[] = $code; return true; };
	$ops['update'] = function ($code, $values) { return true; };
	$posted = array();

	foreach ($codes as $code) {
		$posted[] = array('code' => $code, 'values' => array('41' => 'Text'));
	}

	$run_count = 0;
	$result = pg_coll_rows_write($fields[32]['spec'], pg_coll_rows_stored($form_id, 32), $posted, true, $ops);
	$out = array($result['ok'], pg_coll_rows_stored($form_id, 32), $gone, $result['left'] ?? null, $run_count);
	$run_db->rollBack();

	return $out;
}

$run_out['write'] = array(
	'11 all off'    => run_write(11, array()),
	'12 all off'    => run_write(12, array()),
	'11 shared off' => run_write(11, array('OWN1')),
	'11 own off'    => run_write(11, array('SHARED')),
	'nothing off'   => run_write(11, array('SHARED', 'OWN1')),
);

// The rows that go with a deleted record, then with the pair together, then
// with the second once the first is gone.
$run_out['delete'] = array(
	'11'   => pg_coll_rows_held_ids(array(11), true),
	'12'   => pg_coll_rows_held_ids(array(12), true),
	'both' => pg_coll_rows_held_ids(array(11, 12), true),
	'all'  => pg_coll_rows_held_ids(array(11)),
);
$run_db->exec('DELETE FROM form_data WHERE form_id = 11');
$run_out['delete']['12 last'] = pg_coll_rows_held_ids(array(12), true);
$run_out['write']['12 last'] = run_write(12, array());

echo json_encode($run_out);
