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

// A staff-only field left the translation without a save. Its uses go, and
// its texts nobody else uses: "Red kite" stays, a page has it. The texts that
// had no use before stay too.
function test_translation_record_texts_staff_only_field()
{
	foreach (array('staff_read', 'staff_collection_off') as $road) {
		translation_record_texts_test_gone($road, translation_record_texts_test_uses(array(11, 12, 13), array(1)), array('Blue kite', 'Old blue kite'));
	}

	translation_record_texts_test_gone('staff_read_collection', array(), array());
	translation_record_texts_test_gone('staff_read_opened', array(), array());
}

// The last widget that included the records; one of two leaves them.
function test_translation_record_texts_widget_saved()
{
	translation_record_texts_test_gone('widget_switched', translation_record_texts_test_uses(array(11, 12, 13)),
		array('First of eleven', 'Second of eleven', 'First of twelve', 'Second of twelve', 'First of thirteen', 'Second of thirteen', 'Blue kite', 'Old blue kite'));
	translation_record_texts_test_gone('widget_other', array(), array());
}

/** An answer was edited: which texts are gone, and that each text left has its translation. */
function translation_record_texts_test_reworded($road, array $gone, array $left = array())
{
	$run = translation_record_texts_test_run($road);

	if ($run === null) {
		return null;
	}

	sort($gone);
	$strings = $run['strings_gone'];
	sort($strings);
	pg_assert_same($gone, $strings, $road . ': texts');
	pg_assert_same(array(0, 0), array($run['orphans'], $run['missing']), $road . ': translations go with their texts, the others stay');

	foreach ($left as $text => $stays) {
		pg_assert_same($stays, in_array($text, $run['strings_left'], true), $road . ': ' . $text);
	}

	return $run;
}

// The present wording and the one before it stay, what was before that goes.
function test_translation_record_texts_answer_edited_twice()
{
	translation_record_texts_test_reworded('reworded_once', array(), array('First, new' => true));
	translation_record_texts_test_reworded('reworded_twice', array('First of twelve'), array('First, new' => true, 'First, newer' => true, 'Second of twelve' => true));
	translation_record_texts_test_reworded('reworded_untranslated', array(), array('First, new' => false, 'First, newer' => true));
	translation_record_texts_test_reworded('reworded_back', array(), array('First, new' => true));
}

// The same area as plain text: whole, line breaks included. Its rich texts
// are nobody's from the first plain wording on.
function test_translation_record_texts_plain_area_edited()
{
	$run = translation_record_texts_test_reworded('reworded_plain', array('First of twelve', 'Second of twelve'),
		array("One line\nand a second" => false, 'Another line' => true, 'A third line' => true));

	if ($run !== null) {
		pg_assert_same(array('First of twelve', 'Second of twelve'), $run['between'], 'the rich texts');
	}
}

// On a page, another record's answer, another record's earlier wording: they stay.
function test_translation_record_texts_edited_away_from_a_shared_text()
{
	translation_record_texts_test_reworded('reworded_shared', array('Old blue kite'),
		array('One kite' => false, 'Two kite' => true, 'One bird' => false, 'Two bird' => true, 'One fish' => false, 'Two fish' => true));
	translation_record_texts_test_reworded('reworded_other_kind', array(), array('First of twelve' => true));
}

function test_translation_record_texts_answer_emptied()
{
	translation_record_texts_test_reworded('reworded_emptied', array('First of twelve', 'Second of twelve'), array('First, new' => false));
	$run = translation_record_texts_test_reworded('reworded_emptied_plain', array('Blue kite', 'Old blue kite'));

	if ($run !== null) {
		pg_assert_same(array('Old blue kite'), $run['between'], 'the other record holds the title');
	}
}

// Set back to Incomplete: its answers are there, so their texts wait for it.
function test_translation_record_texts_record_incomplete()
{
	$run = translation_record_texts_test_reworded('reworded_incomplete', array('First of twelve', 'Second of twelve', 'Note of twelve', 'Old blue kite'));

	if ($run !== null) {
		pg_assert_same(array('Old blue kite'), $run['between'], 'only the earlier wording');
	}
}

// Both passes change the first line and only one the second.
// prev_string_id has no index: one question a pass, none when nothing changed.
function test_translation_record_texts_one_question_a_pass()
{
	$run = translation_record_texts_test_reworded('reworded_whole_form', array('First of eleven', 'First of twelve', 'First of thirteen'), array('11 new' => true, 'Second of eleven' => true));
	$asked = '/WHERE prev_string_id IN/';

	if ($run !== null) {
		pg_assert_same(1, count(preg_grep($asked, $run['store'])), 'one for all records');
		$run = translation_record_texts_test_run('reworded_nothing');
		pg_assert_same(0, count(preg_grep($asked, $run['store'])), 'nothing changed');
	}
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
		// The hand-over of a moved address reads the old wording's translation.
		'includes/translate/content.php' => array('$changed = pg_tr_uses_rewrite(', 'pg_tr_addresses_hand_over($strings, $ids)', 'pg_tr_records_reworded($changed)'),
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

// The second record saved in one request is read as the first one is.
function test_translation_record_texts_saved_one_after_the_other()
{
	$run = translation_record_texts_test_run('saved_twice');

	if ($run !== null) {
		pg_assert_same(array(), array_values(array_diff(array('Title of 12', 'Title of 13'), $run['strings_left'])), 'both titles are in the store');
	}
}

// A list deleted, not switched off: the first reading that finds the form in
// no list lets its records' texts go as the switch does.
function test_translation_record_texts_last_list_deleted()
{
	$gone = translation_record_texts_test_run('widget_switched');

	foreach (array('widget_deleted', 'widget_off_read') as $road) {
		$run = translation_record_texts_test_run($road);

		if ($run !== null) {
			pg_assert_same($gone['uses_gone'], $run['uses_gone'], $road . ': uses');
			pg_assert_same($gone['strings_gone'], $run['strings_gone'], $road . ': texts');
			pg_assert_same(0, $run['orphans'], $road . ': translations');
		}
	}

	translation_record_texts_test_gone('widget_deleted_other', array(), array());
	$forms = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	pg_assert_true(preg_match('/^function pg_tr_extract_forms\(.*?\n\}\n/ms', (string) $forms, $match) === 1, 'the reading of the forms');
	pg_assert_contains('pg_tr_forms_records_left($record_forms)', $match[0], 'asked by it');
}

// The share card's picture says the record's title when it has no text of its
// own: on a translated page in the page's language, as the card's title does.
function test_translation_record_texts_share_card_picture()
{
	pg_tr_load();

	$lookup = function ($text) {
		return ($text === 'Red kite') ? array('Uçurtma "kırmızı"', 'text') : null;
	};
	$html = '<head><meta property="og:title" content="Red kite"><meta property="og:image" content="/a.jpg"><meta property="og:image:alt" content="Red kite"><meta property="og:image:alt" content="A lake"></head>';

	pg_assert_same(str_replace('"Red kite"', '"Uçurtma &quot;kırmızı&quot;"', $html), pg_tr_render_db_words($html, $lookup), 'the title twice, another text as it is');
}
