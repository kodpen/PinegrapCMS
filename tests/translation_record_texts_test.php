<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's texts leave the translation store with the record, with a field
 * or a widget that takes them out of the translation and with an erasure
 * (includes/translate/record_texts.php); a text anything else uses stays.
 * Each road's own code runs against a database in memory
 * (tests/helpers/translation_record_texts_run.php, which names the data).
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

/** What a road took out of the store; null where PHP cannot be started again. */
function translation_record_texts_test_run($road)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg(__DIR__ . '/helpers/translation_record_texts_run.php') . ' ' . escapeshellarg($road) . ' 2>&1', $lines);
	$result = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($result), $road . ': ' . (is_array($result) ? 'ran' : implode("\n", $lines)));

	return is_array($result) ? $result : null;
}

/** A road takes these uses and texts, each text with its translations, and nothing else. */
function translation_record_texts_test_gone($road, array $uses, array $strings)
{
	$run = translation_record_texts_test_run($road);

	if ($run === null) {
		return null;
	}

	pg_assert_same($uses, $run['uses_gone'], $road . ': uses');
	sort($strings);
	$gone = $run['strings_gone'];
	sort($gone);
	pg_assert_same($strings, $gone, $road . ': texts');
	pg_assert_same(array(0, 0), array($run['orphans'], $run['missing']), $road . ': translations go with their texts, the others stay');

	return $run;
}

/** The uses of records in the fields of the translation. */
function translation_record_texts_test_uses(array $records, array $fields = array(1, 2))
{
	$uses = array();

	foreach ($records as $record) {
		foreach ($fields as $field) {
			foreach (($field === 2) ? array('2#0', '2#1') : array($field) as $name) {
				$uses[] = 'form_records r' . $record . ':' . $name;
			}
		}
	}

	return $uses;
}

// The title is on a page too, so it stays with its translation; the answer of
// a field that left the translation earlier goes.
function test_translation_record_texts_record_deleted()
{
	translation_record_texts_test_gone('delete_one', translation_record_texts_test_uses(array(11)), array('First of eleven', 'Second of eleven', 'Note of eleven'));
}

// A word of the panel or an SEO text that reads like an answer is not the record's.
function test_translation_record_texts_other_kind_stays()
{
	translation_record_texts_test_gone('other_kind', translation_record_texts_test_uses(array(11)), array('First of eleven', 'Second of eleven'));
}

// A text without a use that is the same as an answer goes with the record, also
// one a page in the recycle bin left; the page's other texts stay.
function test_translation_record_texts_same_as_a_binned_page_text()
{
	translation_record_texts_test_gone('binned_page_text', translation_record_texts_test_uses(array(11)), array('First of eleven', 'Second of eleven', 'Of a page once'));
}

// Several at once: the form's uses are read once, not for each record.
function test_translation_record_texts_several_deleted()
{
	$run = translation_record_texts_test_gone('delete_several', translation_record_texts_test_uses(array(11, 12)),
		array('First of eleven', 'Second of eleven', 'Note of eleven', 'First of twelve', 'Second of twelve', 'Note of twelve', 'Old blue kite'));

	if ($run !== null) {
		pg_assert_same(1, count(preg_grep('/FROM translation_uses WHERE owner_type/', $run['store'])), 'one read of the uses');
	}
}

// A text two records hold goes with the second.
function test_translation_record_texts_shared_by_records()
{
	$run = translation_record_texts_test_run('delete_last_holder');

	if ($run !== null) {
		pg_assert_false(in_array('Blue kite', $run['between'], true), 'the other record uses it');
		pg_assert_true(in_array('First of twelve', $run['between'], true), 'its own text goes');
		pg_assert_true(in_array('Blue kite', $run['strings_gone'], true), 'the last use is gone');
		pg_assert_false(in_array('Red kite', $run['strings_gone'], true), 'on a page');
		pg_assert_false(in_array('Of a page once', $run['strings_gone'], true), 'not a text of the records');
	}
}

function test_translation_record_texts_import_undone()
{
	translation_record_texts_test_gone('import_undone', translation_record_texts_test_uses(array(12)), array('First of twelve', 'Second of twelve', 'Note of twelve', 'Old blue kite'));
}

// The erasure clears the texts where another use names them as its earlier wording as well.
function test_translation_record_texts_erased()
{
	$run = translation_record_texts_test_gone('erase', translation_record_texts_test_uses(array(12)), array('First of twelve', 'Second of twelve', 'Note of twelve', 'Old blue kite'));

	if ($run !== null) {
		pg_assert_same(0, $run['previous'], 'earlier wording');
	}
}

function test_translation_record_texts_field_deleted()
{
	translation_record_texts_test_gone('field_deleted', translation_record_texts_test_uses(array(11, 12, 13), array(2)),
		array('First of eleven', 'Second of eleven', 'First of twelve', 'Second of twelve', 'First of thirteen', 'Second of thirteen'));
}

// Switched out of the translation, or made a choice; a field still in it keeps its texts.
function test_translation_record_texts_field_saved()
{
	translation_record_texts_test_gone('field_switched', translation_record_texts_test_uses(array(11, 12, 13), array(1)), array('Blue kite', 'Old blue kite'));
	translation_record_texts_test_gone('field_retyped', translation_record_texts_test_uses(array(11, 12, 13), array(2)),
		array('First of eleven', 'Second of eleven', 'First of twelve', 'Second of twelve', 'First of thirteen', 'Second of thirteen'));
	translation_record_texts_test_gone('field_saved', array(), array());
}

// The last widget that included the records; one of two leaves them.
function test_translation_record_texts_widget_saved()
{
	translation_record_texts_test_gone('widget_switched', translation_record_texts_test_uses(array(11, 12, 13)),
		array('First of eleven', 'Second of eleven', 'First of twelve', 'Second of twelve', 'First of thirteen', 'Second of thirteen', 'Blue kite', 'Old blue kite'));
	translation_record_texts_test_gone('widget_other', array(), array());
}

// A site that was never translated asks one question a delete.
function test_translation_record_texts_untranslated_site()
{
	$run = translation_record_texts_test_run('untranslated_site');

	if ($run !== null) {
		pg_assert_same(1, count($run['store']));
	}
}

// The texts of a file that came with a submission leave with the file: deleted
// alone, by a road that deletes files of records, or by an erasure. What a
// page or another file uses stays.
function test_translation_record_texts_file_deleted()
{
	$uses = array('file f21:0', 'file f21:1', 'file f21:2');
	$texts = array('Upload of eleven', 'Old upload of eleven');

	translation_record_texts_test_gone('file_alone', $uses, $texts);
	$run = translation_record_texts_test_gone('files_of_record', array_merge($uses, array('file f22:0', 'file f22:1')), array_merge($texts, array('Upload of an order')));

	if ($run !== null) {
		pg_assert_same(array(20), $run['files_left']);
		pg_assert_same(1, count(preg_grep('/^SELECT id, string_id/', $run['store'])), 'one read of the uses');
	}

	translation_record_texts_test_gone('product_form_files', array('file f22:0', 'file f22:1'), array('Upload of an order'));
}

// The answers are gone by then; the erasure clears an earlier wording as well.
function test_translation_record_texts_file_erased()
{
	$run = translation_record_texts_test_gone('erase_files', array('file f21:0', 'file f21:1', 'file f21:2'), array('Upload of eleven', 'Old upload of eleven'));

	if ($run !== null) {
		pg_assert_same(0, $run['of_files'], 'earlier wording');
	}
}

// A picture no submission holds leaves its texts, as a page does; a file that
// is still there keeps them, and one in the Recycle Bin its uses too.
function test_translation_record_texts_other_pictures()
{
	translation_record_texts_test_gone('site_picture_alone', array('file f20:0', 'file f20:1'), array());
	translation_record_texts_test_gone('file_flattened', array('file f21:0', 'file f21:1', 'file f21:2'), array());
	translation_record_texts_test_gone('file_binned', array(), array());
}

// The screens: read while the rows are there, dropped once they are gone.
function test_translation_record_texts_screens()
{
	foreach (array(
		'edit_field.php' => array('pg_tr_field_texts($id)', 'DELETE FROM form_fields WHERE id = ?', 'DELETE FROM form_data WHERE form_field_id', 'pg_tr_texts_drop($field_texts)', "translate_values = '", 'pg_tr_form_fields_saved($page_id)'),
		'delete_fields.php' => array('pg_tr_field_texts($field_id)', 'DELETE FROM form_fields WHERE id = ?', 'DELETE FROM form_data WHERE form_field_id', 'pg_tr_texts_drop($field_texts)'),
		'includes/fn/custom_form.php' => array('pg_form_answers_delete_field((int)$id)', 'pg_tr_form_fields_saved($page_id)'),
		'delete_submitted_forms.php' => array('pg_tr_records_ahead($form_ids)', 'pg_submitted_form_delete($form_id'),
		'view_submitted_forms.php' => array("pg_tr_records_ahead(array_column(\$forms, 'id'))", "pg_submitted_form_delete(\$form['id']"),
		'includes/fn/importers.php' => array('pg_tr_records_ahead(', 'call_user_func($unwrite'),
	) as $file => $marks) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$at = -1;

		foreach ($marks as $mark) {
			$next = strpos($source, $mark, $at + 1);
			pg_assert_true($next !== false, $file . ': ' . $mark . ' in its place');
			$at = ($next === false) ? $at : $next;
		}
	}

	// Both saves of a widget's settings.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_same(2, substr_count($source, 'pg_tr_widget_records_saved($sc_cfg_before)'));
	pg_assert_same(2, preg_match_all('/\$sc_cfg_before = db_value.*?UPDATE shared_components.*?pg_tr_widget_records_saved\(\$sc_cfg_before\)/s', $source));
}
