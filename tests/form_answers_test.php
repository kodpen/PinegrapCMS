<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question before a save deletes a form field that has answers
 * (includes/fn/form_answers.php), for the writer that keeps such a field
 * without a word for it, and for the form widget of its own a copied page
 * gets (includes/fn/page_copy_parts.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');

// The real writer over a form with an answered field (1), one nobody
// answered (2) and an information row (3), none of them drawn any more.
function form_answers_test_sync($word = null)
{
	$row = function ($id, $name, $type) {
		return array('id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => $type, 'wysiwyg' => 0, 'rss_field' => '');
	};
	$input = array('rows' => array($row(1, 'age', 'text box'), $row(2, 'unused', 'text box'), $row(3, 'note', 'information')),
		'answers' => array('1' => 501), 'fields' => array());

	if ($word !== null) {
		$input['word'] = $word;
	}

	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_answers_run.php') . ' ' . escapeshellarg(json_encode($input)));
	$ran = json_decode($out, true);
	pg_assert_true(is_array($ran), 'the writer ran: ' . substr($out, 0, 300));

	return is_array($ran) ? $ran : array('result' => array(), 'writes' => array());
}

function form_answers_test_loss($field, $page, $label, $answers)
{
	return array('page_id' => $page, 'page_name' => 'survey-' . $page, 'field_id' => $field, 'label' => $label, 'answers' => $answers);
}

// The next save of last year's page deleted the question its copy no longer
// had, and 501 answers with it, unasked.
function test_form_sync_keeps_answers_nobody_let_go()
{
	foreach (array(null, array(), array(2, 9)) as $word) {
		$ran = form_answers_test_sync($word);
		$writes = implode("\n", $ran['writes']);

		pg_assert_same(false, strpos($writes, "DELETE FROM form_data WHERE form_field_id = '1'"), 'the answers stay');
		pg_assert_same(false, strpos($writes, "DELETE FROM form_fields WHERE id = '1'"), 'the field stays');
		pg_assert_contains('UPDATE form_fields SET required = 0', $writes, 'a question no visitor sees refuses no submission');
		pg_assert_contains("DELETE FROM form_fields WHERE id = '2'", $writes, 'a field nobody answered goes as before');
		pg_assert_same(array(1), $ran['result']['kept'] ?? null, 'the caller learns which field was kept');
		pg_assert_same(1, $ran['result']['deleted'] ?? null, 'one field deleted');
		pg_assert_same(0, $ran['result']['lost_values'] ?? null, 'no answer deleted');
	}
}

function test_form_sync_deletes_what_the_word_names()
{
	$ran = form_answers_test_sync(array(1));
	$writes = implode("\n", $ran['writes']);

	pg_assert_contains("DELETE FROM form_data WHERE form_field_id = '1'", $writes, 'the answers go');
	pg_assert_contains("DELETE FROM form_fields WHERE id = '1'", $writes, 'with the field');
	pg_assert_same(501, $ran['result']['lost_values'] ?? null, 'and are counted');
	pg_assert_same(false, strpos($writes, "WHERE id = '3'"), 'an information row is never deleted');
}

function test_form_answers_word_reads_ids_only()
{
	pg_assert_same(array(4, 7), pg_form_answers_word('[4,"7",4]'), 'JSON text');
	pg_assert_same(array(4), pg_form_answers_word(array(4)), 'a list');

	foreach (array(null, '', 'yes', '1', true, 1, array(true, -1, 0, '1 OR 1', array(3))) as $word) {
		pg_assert_same(array(), pg_form_answers_word($word), 'no word: ' . json_encode($word));
	}
}

function test_form_answers_refusal_names_page_and_number()
{
	$losses = array(form_answers_test_loss(1, 7, 'Age', 501), form_answers_test_loss(2, 7, 'City', 1), form_answers_test_loss(3, 8, 'Age', 12));
	$refusal = pg_form_answers_refusal($losses, null);

	pg_assert_same('error', $refusal['status']);
	pg_assert_same('form_answers', $refusal['code']);
	pg_assert_same(array(1, 2, 3), $refusal['form_answers'], 'the ids that say yes');
	pg_assert_same(array(7, 8), $refusal['page_ids'], 'the pages');

	foreach (array('survey-7', 'survey-8', 'Age', '501', 'City', '12') as $part) {
		pg_assert_contains($part, $refusal['message'], 'the sentence says ' . $part);
	}

	// A yes to one field is no yes to another.
	$rest = pg_form_answers_refusal($losses, '[1,2]');
	pg_assert_same(array(3), $rest['form_answers'], 'only what is still open is asked');
	pg_assert_same(false, strpos($rest['message'], 'survey-7'), 'and only that is named');
	pg_assert_same(null, pg_form_answers_refusal($losses, array(1, 2, 3)), 'every field named');
	pg_assert_same(null, pg_form_answers_refusal(array(), null), 'nothing to lose, nothing asked');
}

function form_answers_test_control($name, $ids)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
		array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name)), '_cf' => array('ids' => $ids)), 'children' => array());
}

// Renamed is not deleted, and a new question under the renamed one's old
// name must not take its row: the answers would stand under another question.
function test_form_fields_matched_by_row_before_name()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		form_answers_test_control('age', array()), form_answers_test_control('years', array('7' => 1))));
	$wanted = _pg_cf_wanted_fields(array(array('tree' => $tree)), 7, array(array('id' => 1, 'name' => 'age'), array('id' => 2, 'name' => 'city')));

	pg_assert_same(array('age', 'years'), array_keys($wanted), 'both controls are fields');
	pg_assert_same(1, $wanted['years']['id'], 'the renamed field keeps its row');
	pg_assert_same(0, $wanted['age']['id'], 'the new one gets a row of its own');

	$wanted = _pg_cf_wanted_fields(array(array('tree' => $tree)), 8, array(array('id' => 5, 'name' => 'Age')));
	pg_assert_same(5, $wanted['age']['id'], 'a control without a row on this page takes the row of its name');
	pg_assert_same(0, $wanted['years']['id'], 'another page\'s row id says nothing here');
}

function test_page_copy_form_widget_is_the_page_s_own()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		form_answers_test_control('age', array('7' => 1)),
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_cf' => array('ids' => array('7' => 2), 'label' => 'City')), 'children' => array())));
	$row = pg_page_copy_form_widget_row(array('tree' => $tree,
		'config' => array('regionType' => 'custom_form', 'form_source' => 'page', 'form_name' => 'Survey', 'submit_label' => 'Gönder')), 'Yıl Sonu Anketi[1]');
	$copy = json_decode($row['tree_json'], true);
	$config = json_decode($row['system_region_config'], true);

	pg_assert_same('yil-sonu-anketi-1-form-widget', $row['name'], 'named after the copy\'s page');
	pg_assert_same(false, strpos($row['tree_json'], '"ids"'), 'no row of the original\'s page');
	pg_assert_true(!isset($copy['children'][0]['props']['_cf']), 'no empty record is left');
	pg_assert_same('City', $copy['children'][1]['props']['_cf']['label'], 'the other settings of a field stay');
	pg_assert_same('Gönder', $config['submit_label'], 'the widget\'s settings stay');
	pg_assert_true(!isset($config['form_name']), 'the name shared by the original\'s pages does not');
}

// The widget's write asks before anything is stored.
function test_form_answers_are_asked_before_the_write()
{
	$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	$from = (int) strpos($widget, "case 'update':");
	$update = substr($widget, $from, (int) strpos($widget, "case 'content_update':") - $from);
	$asked = strpos($update, 'pg_form_answers_refusal(');
	pg_assert_true(($asked !== false) && ($asked < strpos($update, 'UPDATE shared_components')), 'the widget');
}

// A new caller of the writer has to decide what it does about answers.
function test_form_writer_callers_are_known()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() === 'php') && (strpos(str_replace('\\', '/', $file->getPathname()), '/data/') === false)
			&& preg_match('/(?<!function )\bpg_cf_(?:reconcile|sync)_page_form\(\$/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $file->getFilename();
		}
	}

	sort($found);
	// All but designer_screen.php write a page they have just made, or
	// (page_copy_parts.php) give every field the page has.
	pg_assert_same(array('assist_form_new.php', 'collection_pages.php', 'custom_form.php', 'designer.php', 'designer_screen.php', 'page_copy_parts.php'), $found, 'callers');
}
