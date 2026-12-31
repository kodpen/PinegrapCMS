<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one road that takes records out of the translation store against a
 * database in memory: the road's own code and the store's, with every other
 * function it calls answering nothing. A process of its own, because the test
 * runner has the real db(). Prints what the store holds before and after.
 * Usage: php translation_record_texts_run.php <road>
 *
 * The data is made up: form page 7 with the fields 1 (text box) and 2 (rich
 * text area), in the translation, and 3 (text area), taken out earlier. The
 * records are 11, 12 and 13; the title of 11 is also on a page, and 12 and 13
 * share a title. The pictures are named at their rows below.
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
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require __DIR__ . '/sqlite.php';

class db { public static $con = true; }

$pg_rt_db = pg_test_sqlite(array(
	'SUBSTRING_INDEX' => function ($text, $mark, $count) {
		$parts = explode($mark, (string) $text);

		return implode($mark, ($count > 0) ? array_slice($parts, 0, $count) : array_slice($parts, $count));
	},
));
$pg_rt_queries = array();

/** Runs a query; one that names a table or a word SQLite has not answers nothing. */
function pg_rt_query($sql)
{
	global $pg_rt_db, $pg_rt_queries;

	// The store's question for a column (pg_tr_has_column()): it is there.
	if (strpos($sql, 'information_schema.COLUMNS') !== false) {
		return $pg_rt_db->query('SELECT 1');
	}

	$pg_rt_queries[] = trim(preg_replace('/\s+/', ' ', $sql));

	// The two forms of MySQL the store writes with, in SQLite's words.
	$sql = str_replace(
		array('ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)', 'LEFT(field, '),
		array('ON CONFLICT (hash) DO UPDATE SET last_seen = excluded.last_seen', 'SUBSTR(field, 1, '),
		$sql);

	try {
		return $pg_rt_db->query($sql);
	} catch (PDOException $problem) {
		// The store's own queries have to run.
		if (preg_match('/translation|form_data|FROM forms\b/', $sql)) {
			fwrite(STDERR, $problem->getMessage() . ' in ' . $sql);
			exit(1);
		}

		return false;
	}
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { return (bool) pg_rt_query($sql); }
function db_items($sql) { $result = pg_rt_query($sql); return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array(); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }

function db_q($sql, $values = array())
{
	foreach ($values as $value) {
		$sql = preg_replace('/\?/', "'" . e($value) . "'", $sql, 1);
	}

	return db_items($sql) ?: true;
}

function pg_schema_has($table, $column = '') { return (strpos($table, 'translat') === 0) || in_array($column, array('translate_values', 'collection'), true); }
function pg_time_limit($seconds) { }
function pg_coll_rows_held_ids($ids, $many = false) { return array(); }
function pg_picture_tr_store_ready() { return true; }
function pg_picture_tr_ready() { return false; }

/**
 * Loads functions of a product file, their calls to functions that are not
 * here answered with an empty array.
 */
function pg_rt_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (function_exists($name) || !preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			continue;
		}

		// Only the store's own part is read from the disk.
		$body = preg_replace("/^\s*require_once\((?!PG_FUNCTIONS_DIR \. '\/includes\/translate\/record_texts\.php').*$/m", '', $match[0]);
		$body = str_replace('mysqli_fetch_assoc($result)', 'false', $body);
		eval($body);
		$tokens = token_get_all('<?php ' . $body);

		foreach ($tokens as $i => $token) {
			// A name before a bracket, not one declared or of an object.
			if (($token[0] !== T_STRING) || (($tokens[$i + 1] ?? '') !== '(')
				|| in_array($tokens[$i - 1][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON), true)
				|| (($tokens[$i - 2][0] ?? 0) === T_FUNCTION)
				|| in_array($token[1], $names, true) || (strpos($token[1], 'pg_tr_') === 0) || function_exists($token[1])) {
				continue;
			}

			eval('function ' . $token[1] . '(...$all) { return array(); }');
		}
	}
}

pg_rt_load('includes/fn/core.php', array('pg_dom_html'));
require_once PG_FUNCTIONS_DIR . '/includes/fn/translate.php';
require_once PG_FUNCTIONS_DIR . '/includes/translate/store.php';
require_once PG_FUNCTIONS_DIR . '/includes/translate/extract.php';
require_once PG_FUNCTIONS_DIR . '/includes/translate/content.php';

foreach (array(
	'translation_strings (id INTEGER PRIMARY KEY, hash TEXT UNIQUE, source_text, format, kind, chars, first_seen, last_seen)',
	'translation_uses (id INTEGER PRIMARY KEY, string_id INTEGER, owner_type, owner_id INTEGER, node_id, field, position INTEGER DEFAULT 0, prev_string_id INTEGER DEFAULT 0, seen_at)',
	'translations (id INTEGER PRIMARY KEY, string_id INTEGER, language, text)',
	'forms (id INTEGER PRIMARY KEY, page_id INTEGER, reference_code, address_name, complete)',
	'form_data (id INTEGER PRIMARY KEY, form_id INTEGER, form_field_id INTEGER, data, file_id INTEGER DEFAULT 0)',
	'form_fields (id INTEGER PRIMARY KEY, page_id INTEGER, type, wysiwyg, sort_order, translate_values INTEGER, office_use_only INTEGER DEFAULT 0)',
	'custom_form_pages (page_id INTEGER, collection INTEGER)',
	'shared_components (id INTEGER PRIMARY KEY, system_region_config)',
	'files (id INTEGER PRIMARY KEY, name, attachment)',
) as $table) {
	$pg_rt_db->exec('CREATE TABLE ' . $table);
}

$pg_rt_answers = array(
	11 => array(1 => 'Red kite', 2 => '<p>First of eleven</p><p>Second of eleven</p>', 3 => 'Note of eleven'),
	12 => array(1 => 'Blue kite', 2 => '<p>First of twelve</p><p>Second of twelve</p>', 3 => 'Note of twelve'),
	13 => array(1 => 'Blue kite', 2 => '<p>First of thirteen</p><p>Second of thirteen</p>', 3 => 'Note of thirteen'),
);

$pg_rt_db->exec("INSERT INTO form_fields (id, page_id, type, wysiwyg, sort_order, translate_values) VALUES (1, 7, 'text box', 0, 1, 1), (2, 7, 'text area', 1, 2, 1), (3, 7, 'text area', 0, 3, 1)");

foreach ($pg_rt_answers as $id => $answers) {
	$pg_rt_db->exec("INSERT INTO forms VALUES ($id, 7, 'REF$id', '', '1')");

	foreach ($answers as $field => $data) {
		$pg_rt_db->exec("INSERT INTO form_data (form_id, form_field_id, data) VALUES ($id, $field, " . $pg_rt_db->quote($data) . ')');
	}
}

/** Keeps a text with its translation and returns its id. */
function pg_rt_string($text, $format = 'text', $kind = 'content')
{
	$hash = pg_tr_hash($text, $format);
	db("INSERT OR IGNORE INTO translation_strings (hash, source_text, format, kind) VALUES ('$hash', '" . e($text) . "', '$format', '$kind')");
	$id = (int) db_value("SELECT id FROM translation_strings WHERE hash = '$hash'");

	if (!db_value("SELECT id FROM translations WHERE string_id = $id")) {
		db("INSERT INTO translations (string_id, language, text) VALUES ($id, 'tr', 'translated')");
	}

	return $id;
}

// As the extraction keeps them; field 3 left the translation afterwards, so
// its texts have no use.
foreach (pg_tr_form_record_segments(7) as $segment) {
	$string_id = pg_rt_string($segment['text'], $segment['format']);

	if (substr($segment['field'], -2) !== ':3') {
		db("INSERT INTO translation_uses (string_id, owner_type, owner_id, node_id, field) VALUES ($string_id, 'form_records', 7, '" . $segment['node_id'] . "', '" . $segment['field'] . "')");
	}
}

db("UPDATE form_fields SET translate_values = 0 WHERE id = 3");
db("INSERT INTO translation_uses (string_id, owner_type, owner_id, field) VALUES (" . pg_rt_string('Red kite') . ", 'page', 3, 'text')");
// An earlier wording of 12's title, a text no record holds, and the panel's
// own word that reads like an answer.
db("UPDATE translation_uses SET prev_string_id = " . pg_rt_string('Old blue kite') . " WHERE field = 'r12:1'");
pg_rt_string('Of a page once');

if ($argv[1] === 'other_kind') {
	db("UPDATE translation_strings SET kind = 'ui' WHERE id = " . pg_rt_string('Note of eleven'));
}

// Two texts of a page in the recycle bin; 11's answer reads like the first.
if ($argv[1] === 'binned_page_text') {
	pg_rt_string('Second line of a page once');
	db("UPDATE form_data SET data = 'Of a page once' WHERE form_id = 11 AND form_field_id = 3");
}

$pg_rt_widget = json_encode(array('regionType' => 'form_list_view', 'custom_form_page_id' => 7, 'translate_records' => 1));
$pg_rt_off = json_encode(array('regionType' => 'form_list_view', 'custom_form_page_id' => 7, 'translate_records' => 0));

// file => the record that holds it (null: none, 0: an answer of a product's
// form) and its texts. 21 has an earlier wording; "Red kite" is on a page and
// "Same words" on two uploads and a picture of the site.
foreach (array(
	20 => array(null, array('Site picture words', 'Same words')),
	21 => array(11, array('Upload of eleven', 'Red kite', 'Same words')),
	22 => array(0, array('Upload of an order', 'Same words')),
) as $pg_rt_file => $pg_rt_held) {
	db("INSERT INTO files VALUES ($pg_rt_file, '', " . (($pg_rt_held[0] === null) ? 0 : 1) . ')');

	if ($pg_rt_held[0] !== null) {
		db("INSERT INTO form_data (form_id, form_field_id, data, file_id) VALUES ($pg_rt_held[0], 4, '', $pg_rt_file)");
	}

	foreach ($pg_rt_held[1] as $pg_rt_at => $pg_rt_text) {
		db('INSERT INTO translation_uses (string_id, owner_type, owner_id, field) VALUES (' . pg_rt_string($pg_rt_text) . ", 'file', $pg_rt_file, 'f$pg_rt_file:$pg_rt_at')");
	}
}

db('UPDATE translation_uses SET prev_string_id = ' . pg_rt_string('Old upload of eleven') . " WHERE field = 'f21:0'");

function pg_rt_store()
{
	return array(
		'uses'         => db_values("SELECT owner_type || ' ' || field FROM translation_uses ORDER BY id"),
		'strings'      => db_values("SELECT source_text FROM translation_strings ORDER BY id"),
		'translations' => (int) db_value("SELECT COUNT(*) FROM translations"),
		'previous'     => (int) db_value("SELECT COUNT(*) FROM translation_uses WHERE prev_string_id > 0 AND owner_type <> 'file'"),
		'of_files'     => (int) db_value("SELECT COUNT(*) FROM translation_uses WHERE prev_string_id > 0 AND owner_type = 'file'"),
	);
}

/** Saves an answer of a record and reads the record's texts again; a new text gets its translation. */
function pg_rt_reword($record, $field, $data)
{
	db("UPDATE form_data SET data = '" . e($data) . "' WHERE form_id = $record AND form_field_id = $field");
	pg_rt_read($record);
}

function pg_rt_read($record)
{
	pg_tr_extract_form_record(7, $record);
	db("INSERT INTO translations (string_id, language, text) SELECT id, 'tr', 'translated' FROM translation_strings WHERE id NOT IN (SELECT string_id FROM translations)");
}

if ((strpos($argv[1], 'reworded') === 0) || (strpos($argv[1], 'saved') === 0)) {
	db("INSERT INTO shared_components VALUES (1, '" . e($pg_rt_widget) . "')");
}

$pg_rt_before = pg_rt_store();
$pg_rt_queries = array();

// The code before the store followed its records has not this file.
if (is_file(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php';
}

pg_rt_load('includes/fn/record_files.php', array('pg_record_files_delete'));
pg_rt_load('includes/fn/collection_rows.php', array('pg_coll_rows_delete_rows'));
pg_rt_load('includes/fn/submitted_form_writes.php', array('pg_submitted_form_delete'));

pg_rt_load('includes/fn/picture_translation.php', array('pg_picture_tr_forget'));
pg_rt_load('includes/fn/product_form_uploads.php', array('pg_pfu_remove_files_where', 'pg_pfu_files_to_remove', 'pg_pfu_unlink_files'));
pg_rt_load('includes/fn/privacy.php', array('_pg_privacy_erase_apply_files', '_pg_privacy_erase_write'));

switch ($argv[1]) {
	// As the File Manager and the Recycle Bin delete one: its row, then what
	// was kept of it.
	case 'file_alone':
		db('DELETE FROM files WHERE id = 21');
		pg_picture_tr_forget(21);
		break;

	case 'site_picture_alone':
		db('DELETE FROM files WHERE id = 20');
		pg_picture_tr_forget(20);
		break;

	// Rotated, or saved without its layers: the file is there.
	case 'file_flattened':
		pg_picture_tr_forget(21);
		break;

	case 'file_binned':
		pg_picture_tr_forget(21, true);
		break;

	case 'files_of_record':
		pg_record_files_delete(array(array('id' => 21, 'name' => ''), array('id' => 22, 'name' => '')));
		break;

	case 'product_form_files':
		pg_pfu_remove_files_where('form_data.file_id = 22');
		break;

	case 'erase_files':
		// The answers went first; a picture of the site was once worded so.
		db('DELETE FROM form_data WHERE file_id = 21');
		db('UPDATE translation_uses SET prev_string_id = ' . pg_rt_string('Upload of eleven') . " WHERE field = 'f20:0'");
		$pg_rt_before = pg_rt_store();
		_pg_privacy_erase_apply_files('`id` IN (21)', array(), array(), 'Erased');
		break;

	case 'other_kind':
	case 'binned_page_text':
	case 'delete_one':
		pg_submitted_form_delete(11);
		break;

	case 'delete_several':
		pg_coll_rows_delete_rows(array(11, 12), 'pg_submitted_form_delete');
		break;

	case 'delete_last_holder':
		pg_submitted_form_delete(12);
		$pg_rt_between = pg_rt_store();
		pg_submitted_form_delete(13);
		break;

	case 'import_undone':
		pg_rt_load('includes/import/write_record.php', array('pg_import_unwrite_record'));
		pg_import_unwrite_record(12);
		break;

	case 'erase':
		// Another record's story was worded like the erased one's.
		db("UPDATE translation_uses SET prev_string_id = " . pg_rt_string('First of twelve') . " WHERE field = 'r13:2#0'");
		$pg_rt_before = pg_rt_store();
		pg_rt_load('includes/fn/privacy_export.php', array('_pg_privacy_export_ids', '_pg_privacy_export_in'));
		pg_rt_load('includes/fn/privacy_kept_threads.php', array('pg_privacy_forget_translations', 'pg_privacy_forget_copies'));
		pg_privacy_forget_copies(array(12), false);
		break;

	case 'field_deleted':
		pg_rt_load('includes/fn/form_answers.php', array('pg_form_answers_delete_field'));
		pg_form_answers_delete_field(2);
		break;

	case 'field_switched':
		db("UPDATE form_fields SET translate_values = 0 WHERE id = 1");
		pg_tr_form_fields_saved(7);
		break;

	case 'field_retyped':
		db("UPDATE form_fields SET type = 'pick list' WHERE id = 2");
		pg_tr_form_fields_saved(7);
		break;

	case 'field_saved':
		pg_tr_form_fields_saved(7);
		break;

	// The field is one only staff see and nobody saved its form: the next
	// reading of the records, in a form and in a collection, the switch opened.
	case 'staff_read':
	case 'staff_read_collection':
	case 'staff_read_opened':
		db('UPDATE form_fields SET office_use_only = 1' . (($argv[1] === 'staff_read_opened') ? ', translate_values = 2' : '') . ' WHERE id = 1');
		db('INSERT INTO custom_form_pages VALUES (7, ' . (($argv[1] === 'staff_read_collection') ? 1 : 0) . ')');
		pg_tr_extract_form_records(7);
		break;

	// The form stops being a collection.
	case 'staff_collection_off':
		db('UPDATE form_fields SET office_use_only = 1 WHERE id = 1');
		db('INSERT INTO custom_form_pages VALUES (7, 0)');
		pg_tr_form_fields_saved(7);
		break;

	case 'widget_switched':
		db("INSERT INTO shared_components VALUES (1, '" . e($pg_rt_off) . "')");
		pg_tr_widget_records_saved($pg_rt_widget);
		break;

	case 'widget_other':
		db("INSERT INTO shared_components VALUES (1, '" . e($pg_rt_off) . "'), (2, '" . e($pg_rt_widget) . "')");
		pg_tr_widget_records_saved($pg_rt_widget);
		break;

	// The last list of the form is deleted: the next reading of the forms, or
	// of a page with a list that does not include the records.
	case 'widget_deleted':
		pg_tr_forms_records_left(pg_tr_record_forms());
		break;

	case 'widget_deleted_other':
		db("INSERT INTO shared_components VALUES (2, '" . e($pg_rt_widget) . "')");
		pg_tr_forms_records_left(pg_tr_record_forms());
		break;

	case 'widget_off_read':
		db("INSERT INTO shared_components VALUES (1, '" . e($pg_rt_off) . "')");
		pg_tr_extract_widget_records($pg_rt_off);
		break;

	case 'reworded_once':
		pg_rt_reword(12, 2, '<p>First, new</p><p>Second of twelve</p>');
		break;

	case 'reworded_twice':
		pg_rt_reword(12, 2, '<p>First, new</p><p>Second of twelve</p>');
		pg_rt_reword(12, 2, '<p>First, newer</p><p>Second of twelve</p>');
		break;

	// A wording replaced before anybody translated it gives way to the one before it.
	case 'reworded_untranslated':
		pg_rt_reword(12, 2, '<p>First, new</p><p>Second of twelve</p>');
		db("DELETE FROM translations WHERE string_id = (SELECT id FROM translation_strings WHERE source_text = 'First, new')");
		pg_rt_reword(12, 2, '<p>First, newer</p><p>Second of twelve</p>');
		break;

	case 'reworded_back':
		pg_rt_reword(12, 2, '<p>First, new</p><p>Second of twelve</p>');
		pg_rt_reword(12, 2, '<p>First of twelve</p><p>Second of twelve</p>');
		break;

	case 'reworded_plain':
		db("UPDATE form_fields SET wysiwyg = 0 WHERE id = 2");
		$pg_rt_text = "One line\nand a second";
		pg_rt_reword(12, 2, $pg_rt_text);
		pg_rt_reword(12, 2, 'Another line');
		$pg_rt_between = pg_rt_store();
		pg_rt_reword(12, 2, 'A third line');
		break;

	// 11's title is on a page and 12's is 13's too; 13 names another as its earlier one.
	case 'reworded_shared':
		db("UPDATE translation_uses SET prev_string_id = " . pg_rt_string('First of twelve') . " WHERE field = 'r13:2#0'");

		foreach (array('One', 'Two', 'Three') as $pg_rt_text) {
			pg_rt_reword(11, 1, $pg_rt_text . ' kite');
			pg_rt_reword(12, 1, $pg_rt_text . ' bird');
			pg_rt_reword(12, 2, '<p>' . $pg_rt_text . ' fish</p><p>Second of twelve</p>');
		}
		break;

	case 'reworded_other_kind':
		db("UPDATE translation_strings SET kind = 'ui' WHERE source_text = 'First of twelve'");
		pg_rt_reword(12, 2, '<p>First, new</p><p>Second of twelve</p>');
		pg_rt_reword(12, 2, '<p>First, newer</p><p>Second of twelve</p>');
		break;

	case 'reworded_emptied':
		pg_rt_reword(12, 2, '<p>First, new</p><p>Second of twelve</p>');
		pg_rt_reword(12, 2, '');
		break;

	case 'reworded_emptied_plain':
		pg_rt_reword(12, 1, '');
		$pg_rt_between = pg_rt_store();
		pg_rt_reword(13, 1, '');
		break;

	// Its answers are still there; only its earlier wordings are nobody's.
	case 'reworded_incomplete':
		db("UPDATE forms SET complete = '0' WHERE id = 12");
		pg_rt_read(12);
		$pg_rt_between = pg_rt_store();
		pg_submitted_form_delete(12);
		break;

	// Every record of the form changes twice, read as a whole form is.
	case 'reworded_whole_form':
		foreach (array('new', 'newer') as $pg_rt_text) {
			$pg_rt_queries = array();
			db("UPDATE form_data SET data = '<p>' || form_id || ' $pg_rt_text</p><p>Second</p>' WHERE form_field_id = 2");
			pg_tr_store_owner_segments('form_records', 7, pg_tr_form_record_segments(7));
			db("INSERT INTO translations (string_id, language, text) SELECT id, 'tr', 'translated' FROM translation_strings WHERE id NOT IN (SELECT string_id FROM translations)");
		}
		break;

	// Two records saved in one request, as an import and a job do.
	case 'saved_twice':
		require_once PG_FUNCTIONS_DIR . '/includes/translate/jobs.php';

		foreach (array(12, 13) as $pg_rt_id) {
			db("UPDATE form_data SET data = 'Title of $pg_rt_id' WHERE form_id = $pg_rt_id AND form_field_id = 1");
			pg_tr_scope_extract('records:7');
		}
		break;

	case 'reworded_nothing':
		pg_rt_read(12);
		break;

	case 'untranslated_site':
		$pg_rt_db->exec('DELETE FROM translation_uses');
		$pg_rt_db->exec('DELETE FROM translation_strings');
		pg_submitted_form_delete(11);
		break;
}

$pg_rt_asked = array_values(preg_grep('/translation/', $pg_rt_queries));
$pg_rt_after = pg_rt_store();

echo json_encode(array(
	'uses_gone'    => array_values(array_diff($pg_rt_before['uses'], $pg_rt_after['uses'])),
	'strings_gone' => array_values(array_diff($pg_rt_before['strings'], $pg_rt_after['strings'])),
	'between'      => isset($pg_rt_between) ? array_values(array_diff($pg_rt_before['strings'], $pg_rt_between['strings'])) : array(),
	'orphans'      => (int) db_value("SELECT COUNT(*) FROM translations WHERE string_id NOT IN (SELECT id FROM translation_strings)"),
	'missing'      => count($pg_rt_after['strings']) - $pg_rt_after['translations'],
	'previous'     => $pg_rt_after['previous'],
	'of_files'     => $pg_rt_after['of_files'],
	'files_left'   => array_map('intval', db_values('SELECT id FROM files ORDER BY id')),
	'strings_left' => $pg_rt_after['strings'],
	'store'        => $pg_rt_asked,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
