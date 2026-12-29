<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A save that puts a new list in place of the one a record has keeps the old
 * one when the database refuses a new row, and writes the same rows as before
 * when it does not (#23456).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs $script over the small database of helpers/list_rows_world.php.
function _test_list_kept_run($script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_rows_world.php', true) . ";\n" . $script);
}

// $answer is one test_kept(): the refused save left what there was, and said so.
function _test_list_kept_assert($answer, $saved, $what)
{
	pg_assert_true(!isset($answer['error']), $what . ': ' . json_encode($answer));
	pg_assert_same($saved, $answer['saved'] ?? null, $what . ': a save that goes through');
	pg_assert_same($answer['start'] ?? null, $answer['refused'] ?? null, $what . ': a refused row leaves the list there was');
	pg_assert_true(in_array($answer['said'] ?? '', array('Query failed.', 'false'), true), $what . ': the save says it');
}

function test_list_kept_choices_of_edit_field()
{
	$answers = _test_list_kept_run(<<<'PHP'
eval(test_function('includes/forms/field_form.php', 'pg_field_form_save_options'));
function pg_cf_type_has_options($type) { return $type === 'pick list'; }
function pg_field_form_option_lines($text, $were) {
	$out = array();
	foreach (array_filter(explode("\n", $text)) as $line) { $out[] = array('label' => $line, 'value' => $line, 'email_address' => '', 'default_selected' => 0, 'upload_folder_id' => '', 'invalid_email' => false, 'trigger' => ($line === 'New 1') ? 'town=x,y' : ''); }
	return $out;
}
function pg_cf_stored_choices($id) { return array(); }
function pg_cf_save_option_names($id, $stored, $options) { return array(); }
function pg_field_form_parse_trigger($text) { list($name, $list) = explode('=', $text); return array($name, explode(',', $list)); }
function pg_field_form_pick_by_name($rows, $name) { return $rows ? $rows[0] : null; }
$pdo->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, name TEXT, type TEXT)');
$pdo->exec('CREATE TABLE form_field_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, form_field_id INT, label TEXT, value TEXT, email_address TEXT, default_selected INT, sort_order INT, target_form_field_id INT, upload_folder_id INT)');
$pdo->exec('CREATE TABLE target_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)');
$pdo->exec("INSERT INTO form_fields VALUES (1, 3, 'city', 'pick list'), (2, 3, 'town', 'pick list')");
$start = function () {
	db('DELETE FROM form_field_options'); db('DELETE FROM target_options');
	db("INSERT INTO form_field_options (page_id, form_field_id, label, value, sort_order) VALUES (3, 1, 'Old 1', 'Old 1', 1), (3, 1, 'Old 2', 'Old 2', 2), (3, 2, 'x', 'x', 1)");
	db("INSERT INTO target_options (page_id, trigger_form_field_id, trigger_option_id, value) SELECT 3, 1, MIN(id), 'x' FROM form_field_options");
};
$read = function () { return array(
	db_values('SELECT value FROM form_field_options WHERE form_field_id = 1 ORDER BY sort_order, id'),
	db_values('SELECT o.value || t.value FROM target_options t JOIN form_field_options o ON o.id = t.trigger_option_id ORDER BY t.id'),
	(int) db_value('SELECT COUNT(*) FROM target_options'), (int) db_value('SELECT COUNT(*) FROM form_field_options WHERE form_field_id = 2')); };
$save = function ($type) { return function () use ($type) { pg_field_form_save_options(1, $type, "New 1\nNew 2\nNew 3", "page_id = '3'", array('page_id' => 3), 'page_id', 3); }; };
echo json_encode(array(
	test_kept('form_field_options', 1, $start, $save('pick list'), $read),
	test_kept('target_options', 1, $start, $save('pick list'), $read),
	test_kept('target_options', 0, $start, $save('text box'), $read)));
PHP
	);

	if ($answers === null) {
		return;
	}

	$new = array(array('New 1', 'New 2', 'New 3'), array('New 1x', 'New 1y'), 2, 1);
	_test_list_kept_assert($answers[0] ?? $answers, $new, 'the second choice');
	_test_list_kept_assert($answers[1] ?? $answers, $new, 'what the first choice shows');
	pg_assert_same(array(array(), array(), 0, 1), $answers[2]['saved'] ?? null, 'a field of a type without choices keeps none');
}

function test_list_kept_choices_of_a_designed_form()
{
	$answers = _test_list_kept_run(<<<'PHP'
eval(test_function('includes/fn/custom_form.php', 'pg_cf_write_field_options'));
function pg_cf_type_has_options($type) { return $type === 'pick list'; }
function pg_cf_option_list($options) { return $options; }
function pg_cf_stored_choices($id) { return array(); }
function pg_cf_save_option_names($id, $stored, $options) { return array(); }
function pg_email_one_spelling($text) { return $text; }
function pg_cf_clean_field_name($name) { return $name; }
$pdo->exec('CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, type TEXT)');
$pdo->exec('CREATE TABLE form_field_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, form_field_id INT, label TEXT, value TEXT, email_address TEXT, default_selected INT, sort_order INT, target_form_field_id INT, upload_folder_id INT)');
$pdo->exec('CREATE TABLE target_options (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)');
$pdo->exec("INSERT INTO form_fields VALUES (1, 3, 'custom', 'city', 'pick list'), (2, 3, 'custom', 'town', 'pick list')");
$start = function () {
	db('DELETE FROM form_field_options'); db('DELETE FROM target_options');
	db("INSERT INTO form_field_options (page_id, form_field_id, label, value, sort_order) VALUES (3, 1, 'Old 1', 'Old 1', 1), (3, 1, 'Old 2', 'Old 2', 2)");
	db("INSERT INTO target_options (page_id, trigger_form_field_id, trigger_option_id, value) SELECT 3, 0, MIN(id), 'x' FROM form_field_options");
};
$read = function () { return array(
	db_values("SELECT value || ' ' || default_selected FROM form_field_options WHERE default_selected IS NOT NULL ORDER BY sort_order"),
	db_values('SELECT label FROM form_field_options ORDER BY sort_order, id'),
	db_values('SELECT o.value || t.value FROM target_options t JOIN form_field_options o ON o.id = t.trigger_option_id ORDER BY t.id'),
	(int) db_value('SELECT COUNT(*) FROM target_options')); };
$save = function () { pg_cf_write_field_options(3, 1, 'pick list', array(
	array('label' => 'New 1', 'value' => "O'1", 'trigger' => 'town=x,y'), array('label' => 'New 2', 'value' => '2', 'default' => 1))); };
echo json_encode(array(
	test_kept('form_field_options', 1, $start, $save, $read),
	test_kept('target_options', 1, $start, $save, $read)));
PHP
	);

	if ($answers === null) {
		return;
	}

	$new = array(array("O'1 0", '2 1'), array('New 1', 'New 2'), array("O'1x", "O'1y"), 2);
	_test_list_kept_assert($answers[0] ?? $answers, $new, 'the second choice');
	_test_list_kept_assert($answers[1] ?? $answers, $new, 'what the first choice shows');
}
