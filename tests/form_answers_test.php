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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');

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

// Without its kind a kept scale would be read as plain text in Excel, and
// each text typed beside "Other" as a bar of its own.
function test_form_sync_kept_question_keeps_what_it_is()
{
	$row = array('id' => 1, 'name' => 'heard', 'label' => 'Heard', 'type' => 'radio button', 'wysiwyg' => 0, 'rss_field' => '');
	$shown = array('shown_when' => array('field' => 'age', 'answers' => array('Yes')));

	foreach (array('{"other":{"label":"Something else","earlier":["Other"]}}', '{"kind":{"is":"scale","from":0,"to":10}}', null) as $kept) {
		$rules = json_encode($shown + (array) json_decode((string) $kept, true));
		$input = array('rows' => array(array('rules' => $rules) + $row), 'answers' => array('1' => 5), 'fields' => array());
		$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_answers_run.php') . ' ' . escapeshellarg(json_encode($input))), true);
		$write = implode("\n", preg_grep('/SET required = 0/', $out['writes'] ?? array()));

		pg_assert_same(false, strpos($write, 'shown_when'), 'the visitor rules go');

		foreach (($kept === null) ? array('rules = NULL') : array_keys((array) json_decode($kept, true)) as $part) {
			pg_assert_contains($part, $write);
		}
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

// The writer over the answered field "heard" (1), with its stored rules.
function form_answers_test_keep($rules, $keep, $word = null, $fields = array())
{
	$input = array('rows' => array(array('id' => 1, 'name' => 'heard', 'label' => 'Heard', 'type' => 'text box', 'wysiwyg' => 0, 'rss_field' => '', 'rules' => $rules)),
		'answers' => array('1' => 800), 'fields' => $fields, 'keep' => $keep) + (($word === null) ? array() : array('word' => $word));
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_answers_run.php') . ' ' . escapeshellarg(json_encode($input)));
	$ran = json_decode($out, true);
	pg_assert_true(is_array($ran), 'the writer ran: ' . substr($out, 0, 300));

	return array(is_array($ran) ? $ran['result'] : array(), is_array($ran) ? stripslashes(implode("\n", $ran['writes'])) : '');
}

// "Take it off the page, keep the answers" is remembered with the row, so a
// later save neither asks nor says anything about it.
function test_form_sync_remembers_a_question_taken_off_with_its_answers()
{
	list($result, $writes) = form_answers_test_keep('{"required_when":{"field":"age","answers":["Yes"]}}', array(1));
	pg_assert_contains('SET required = 0, rules = \'{"retired":true}\' WHERE id = \'1\'', $writes, 'remembered, without its visitor rules');
	pg_assert_same(false, strpos($writes, 'DELETE FROM form_data'), 'the answers stay');
	pg_assert_same(array(), $result['kept'] ?? null, 'a choice made is no warning');

	list($result, $writes) = form_answers_test_keep('{"retired":true}', null);
	pg_assert_same(false, strpos($writes, 'form_data'), 'the next save leaves it');
	pg_assert_same(array(), $result['kept'] ?? null, 'and says nothing');

	list($result, $writes) = form_answers_test_keep(null, array(1), array(1));
	pg_assert_same(false, strpos($writes, 'DELETE FROM form_data'), 'named by both words: nothing is deleted');

	list($result, $writes) = form_answers_test_keep('{"retired":true}', null, null, array(array('id' => 1, 'name' => 'heard', 'type' => 'text box', 'rules' => array('retired' => true))));
	pg_assert_same(false, strpos($writes, 'retired'), 'drawn again: asked again, whatever the design says');

	list($result, $writes) = form_answers_test_keep('{"retired":true}', null, null, array(array('id' => 1, 'name' => 'heard', 'type' => 'text box', 'retired' => true)));
	pg_assert_contains('"retired":true', $writes, 'a draft written onto the page hands the row back as it was');
}

// The mark counts only while no control draws the question: the form widget
// may be put back on another page's save, or with an older version.
function test_form_answers_retired_only_while_undrawn()
{
	$rows = array(array('id' => 1, 'name' => 'heard', 'rules' => '{"retired":true}'), array('id' => 2, 'name' => 'age', 'rules' => '{"earlier":{"\\"retired\\":true":"x"}}'), array('id' => 3, 'name' => 'city', 'rules' => null));
	$widgets = function ($controls) {
		return array(array('tree' => array('type' => 'root', 'props' => array(), 'children' => $controls)));
	};

	pg_assert_same(array(1 => true), pg_form_answers_retired($rows, 7, $widgets(array(form_answers_test_control('age', array())))), 'undrawn');
	pg_assert_same(array(), pg_form_answers_retired($rows, 7, $widgets(array(form_answers_test_control('Heard', array())))), 'drawn under its name');
	pg_assert_same(array(), pg_form_answers_retired($rows, 7, $widgets(array(form_answers_test_control('found_us', array('7' => 1))))), 'drawn under a new name');
	pg_assert_same(array(2, 3), array_column(pg_form_answers_asked($rows, 7, $widgets(array())), 'id'), 'the fields a visitor is asked');
}

// A copy or a rule must not carry the mark: only the row says it.
function test_form_answers_mark_is_no_visitor_rule()
{
	pg_assert_same(array('retired' => true), pg_cf_rules_clean('{"retired":true}', 'date'), 'read');
	pg_assert_same(array(), pg_cf_rules_clean('{"retired":"yes"}', ''), 'only as it is written');
	pg_assert_same(array(), pg_cf_visitor_rules('{"retired":true}', 'date'), 'no visitor rule');
	pg_assert_same(array(), pg_cf_other_keep_earlier(array('retired' => true), 'text box', array('type' => 'text box', 'rules' => '{"retired":true}')), 'not from the design, not from the row');
}

function test_form_answers_refusal_takes_either_word()
{
	$losses = array(form_answers_test_loss(1, 7, 'Heard', 800), form_answers_test_loss(2, 7, 'City', 1));
	$refusal = pg_form_answers_refusal($losses, array(1), array(), true);
	pg_assert_same(true, $refusal['keep'], 'the answers can stay');
	pg_assert_same(array(2), array_column($refusal['questions'], 'id'), 'a line for each question still open');
	pg_assert_contains('City', $refusal['questions'][0]['text']);
	pg_assert_same(null, pg_form_answers_refusal($losses, array(1), '[2]', true), 'one deleted, one kept');
	pg_assert_same(false, pg_form_answers_refusal($losses, null)['keep'], 'without the column they cannot be kept');
}

// Every place a visitor is asked reads the form without such a question, or a
// condition on it would hide other questions for good.
function test_form_question_taken_off_is_asked_nowhere()
{
	foreach (array('custom_form.php' => 1, 'includes/fn/custom_form.php' => 4, 'includes/fn/content.php' => 1, 'get_custom_form_screen_content.php' => 1, 'includes/forms/submitted_form_form.php' => 1) as $file => $times) {
		pg_assert_true(substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_cf_asked_fields(') >= $times, $file);
	}
}

// Filters, columns and the summary say which question is no longer asked; a
// form name's other page may still ask it.
function test_form_question_taken_off_is_marked_in_lists()
{
	$row = function ($id, $page, $retired) {
		return array('id' => (string) $id, 'page_id' => (string) $page, 'name' => 'heard', 'label' => 'Heard', 'type' => 'text box', 'rules' => '', 'form_name' => 'Survey') + ($retired ? array('retired' => true) : array());
	};

	foreach (array(array(true, true, true), array(true, false, false), array(false, true, false)) as $case) {
		$rows = array($row(1, 7, $case[0]), $row(2, 8, $case[1]));
		$name = json_encode($case);
		pg_assert_same($case[2], !empty(pg_submitted_form_list_field_boxes(array('7', '8'), $rows)[0]['retired']), 'filter ' . $name);
		pg_assert_same($case[2], !empty(pg_submitted_form_export_merge(array('7', '8'), $rows)[0]['retired']), 'column ' . $name);
		pg_assert_same($case[2], !empty(pg_form_summary_merge(array(7, 8), $rows)[0]['retired']), 'summary ' . $name);
	}

	$fields = array('answer_1' => array('id' => '1', 'name' => 'heard', 'label' => 'Heard', 'type' => 'text box', 'retired' => true));
	$columns = pg_submitted_form_answer_columns(array('action' => array('heading' => 'Action')), $fields);
	pg_assert_same(pg_form_answers_label('Heard', true), $columns['answer_1']['heading'], 'the column\'s heading');
	pg_assert_true(pg_form_answers_label('Heard', true) !== 'Heard');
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

// A new version and an experiment's variant are written back onto the page
// they were copied from: with a form of their own they would bring that
// page a form that is not the one its answers belong to.
function test_page_copy_written_back_keeps_the_form()
{
	foreach (array('page_bundles.php', 'experiments_sheet.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_same(1, preg_match_all('/\bduplicate_page\(array\(/', $source, $calls), $file . ': one copy');
		pg_assert_contains("'write_back' => true", $source, $file);
	}

	pg_assert_contains("empty(\$request['write_back'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/duplicate_page_f.php'), 'every other copy gets its own');

	foreach (array('duplicate_page_f.php', 'duplicate_style.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$own = strpos($source, 'pg_page_copy_own_form_widgets(');
		pg_assert_true(($own !== false) && ($own < strpos($source, 'pg_page_copy_designed_form(')), $file . ': the widget first, then its fields');
	}
}

// Both writes of the editor ask before anything is stored.
function test_form_answers_are_asked_before_the_write()
{
	$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	$from = (int) strpos($widget, "case 'update':");
	$update = substr($widget, $from, (int) strpos($widget, "case 'content_update':") - $from);
	$asked = strpos($update, "respond(\$sc_form['refusal'])");
	pg_assert_true(($asked !== false) && ($asked < strpos($update, 'UPDATE shared_components')), 'the widget');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$asked = strpos($screen, 'pg_form_answers_refusal(');
	pg_assert_true(($asked !== false) && ($asked < strpos($screen, 'save_system_style($style_data)')), 'the page');
	pg_assert_same(substr_count($screen, 'pg_cf_reconcile_page_form($cf_page_id'), substr_count($screen, "\$cf_set['__delete_answers'] = \$form_answers;"), 'the word is the checked one, never the posted settings\'');
	pg_assert_same(2, substr_count($screen, "\$cf_set['__keep_answers'] = \$form_answers_keep;"), 'and so is the one that keeps them');
}

// The editor's half: a refused widget is asked about, sent again with the
// ids after a yes, and stops the page's save after a no.
function test_designer_asks_before_it_sends_the_word()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = (int) strpos($source, '    var _sdFormAnswersWord = [];');
	$flush = (int) strpos($source, "\n    function _flushDirtyShared() {");
	$code_js = substr($source, $from, (int) strpos($source, "\n    }\n", $flush) + 7 - $from);
	$script = tempnam(sys_get_temp_dir(), 'pgfa');
	file_put_contents($script, 'const sent = [], asked = [], offered = []; let answer;
		const esc = String, _sdT = String, sdToast = () => {}, _sdCoVarFinish = () => {}, _sdIsContentLevel = () => false, _sdEditableInvalidate = () => {}, _collabKey = () => "k", render = () => {};
		const _sdSharedTreeJSON = JSON.stringify, _sharedSnapshots = {}, _sharedBase = {}, _pgActivePage = () => ({ page_id: 8 });
		let _sharedDirty, _sharedCache = { 5: { tree: { type: "root" } } }, questions = [{ id: 31, text: "Age (501)" }];
		const document = { querySelectorAll: () => [{ value: "keep", dataset: { field: "31" } }, { value: "delete", dataset: { field: "32" } }] };
		const sdChoose = o => { asked.push(o.html); offered.push(o.choices.map(c => c.value).join()); return Promise.resolve(answer); };
		const fetch = (u, r) => { const b = JSON.parse(r.body); sent.push(b.form_answers.concat(b.form_answers_keep.map(id => -id)));
			return Promise.resolve({ json: () => Promise.resolve(questions.every(q => b.form_answers.concat(b.form_answers_keep).includes(q.id)) ? { status: "success" } : { status: "error", code: "form_answers", message: "501", form_answers: questions.map(q => q.id), page_ids: [7], keep: true, questions }) }); };
		' . $code_js . '
		(async () => {
			const out = {};
			for (const a of ["cancel", null, "delete", "keep", "save"]) {
				if (a === "save") questions.push({ id: 32, text: "City (1)" });
				answer = a; sent.length = 0; asked.length = 0; _sdFormAnswersWord = []; _sdFormAnswersKeep = []; delete _sharedSnapshots[5]; _sharedDirty = { 5: true };
				let stopped = false;
				await _flushDirtyShared().catch(e => { stopped = e === _sdFormAnswersStop; });
				out[a] = { sent: sent.slice(), asked: asked.length, stopped, dirty: !!_sharedDirty[5], tip: asked[0].includes("Make a copy") };
			}
			out.offered = [...new Set(offered)];
			console.log(JSON.stringify(out));
		})();');
	$said = (string) shell_exec('node ' . escapeshellarg($script) . ' 2>&1');
	$ran = json_decode($said, true);
	pg_assert_true(is_array($ran), 'the script ran: ' . substr($said, 0, 600));
	unlink($script);

	foreach (array('cancel', 'null') as $no) {
		pg_assert_same(array('sent' => array(array()), 'asked' => 1, 'stopped' => true, 'dirty' => true, 'tip' => true), $ran[$no] ?? null, 'no (' . $no . '): sent once, the save stops, the change stays unsaved');
	}

	pg_assert_same(array('sent' => array(array(), array(31)), 'asked' => 1, 'stopped' => false, 'dirty' => false, 'tip' => true), $ran['delete'] ?? null, 'yes: sent again with the ids');
	pg_assert_same(array(array(), array(-31)), $ran['keep']['sent'] ?? null, 'keep: sent again with the other word');
	pg_assert_same(array(array(), array(32, -31)), $ran['save']['sent'] ?? null, 'two questions, an answer for each');
	pg_assert_same(array('cancel,keep,delete', 'cancel,save'), $ran['offered'] ?? null, 'what the dialog offers');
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
	// All but designer_screen.php and form_widget_settle.php, which ask, write a page they have just made, or
	// (page_copy_parts.php) give every field the page has; the update's step (2026.11.0.php) only adds.
	pg_assert_same(array('2026.11.0.php', 'assist_form_new.php', 'assist_page_new.php', 'collection_pages.php', 'custom_form.php', 'designer.php', 'designer_screen.php', 'form_widget_settle.php', 'page_copy_parts.php'), $found, 'callers');
}

// Taken off with its answers kept, its line left the automatic list; put back
// later, the list without it is still the automatic one. It counted as
// somebody's own text, and no mail named this question, or a later one, again.
function test_form_sync_a_question_put_back_is_in_the_mail_again()
{
	$row = function ($id, $name, $rules = null) {
		return array('id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => 'text box', 'wysiwyg' => 0, 'rss_field' => '', 'rules' => $rules);
	};
	$write = function ($rules) use ($row) {
		$field = function ($id, $name) { return array('id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => 'text box'); };
		$input = array('rows' => array($row(1, 'name'), $row(2, 'topic', $rules)), 'answers' => array('2' => 1),
			'fields' => array($field(1, 'name'), $field(2, 'topic')),
			'bodies' => array('administrator_email_body' => 'Name: ^^name^^', 'submitter_email_body' => 'Name: ^^name^^'));
		$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_answers_run.php') . ' ' . escapeshellarg(json_encode($input))), true);

		return implode("\n", preg_grep('/_email_body = /', $out['writes'] ?? array()));
	};

	pg_assert_same(2, substr_count($write('{"retired":true}'), 'Topic: ^^topic^^'), 'the staff and the sender read it again');
	pg_assert_same('', $write(null), 'a line somebody deleted stays away');
}
