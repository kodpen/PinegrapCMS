<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact binding of a form field (form_fields.contact_field):
 * the column holds every binding of the list, a posted value outside it is
 * refused in words, and a binding the column once lost is found in the layout.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/form_binding_fill.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php';
require_once PG_FUNCTIONS_DIR . '/includes/forms/field_form.php';

// The column's type in the schema of a new site, and in the step.
function form_field_binding_test_types()
{
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$steps = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match('/CREATE TABLE `form_fields` \((.*?)\n\) ENGINE/s', $baseline, $table), 'the table is found');
	pg_assert_same(1, preg_match('/^\s*`contact_field` (.*?) DEFAULT NULL,$/m', $table[1], $new), 'baseline: nullable, no default');
	pg_assert_same(1, preg_match_all('/install_modify_column\(\'form_fields\', \'contact_field\', "(\w+\(\d+\))"/', $steps, $step), 'one step changes the column');

	return array('baseline' => strtolower($new[1]), 'step' => strtolower($step[1][0]));
}

// What a column of that type gives back for a value when the connection is
// not strict: a list stores '' for a value it does not hold, text is cut.
function form_field_binding_test_stored($type, $value)
{
	if (preg_match('/^enum\((.*)\)$/', $type, $list)) {
		return in_array($value, str_getcsv($list[1], ',', "'", '\\'), true) ? $value : '';
	}

	pg_assert_same(1, preg_match('/^varchar\((\d+)\)$/', $type, $length), 'a type the test knows: ' . $type);

	return mb_substr($value, 0, (int) $length[1], 'UTF-8');
}

function test_form_field_binding_column_holds_every_binding()
{
	$types = form_field_binding_test_types();

	pg_assert_same($types['baseline'], $types['step'], 'a new site and an upgraded one have the same type');
	pg_assert_same('', form_field_binding_test_stored("enum('','opt_in','image')", 'opt_in_sms'), 'a list without the value loses it');

	foreach (array_keys(pg_cf_contact_fields()) as $binding) {
		foreach ($types as $where => $type) {
			pg_assert_same((string) $binding, form_field_binding_test_stored($type, (string) $binding), $where . ' holds ' . $binding);
		}
	}
}

function test_form_field_binding_save_takes_the_list_and_what_is_stored()
{
	pg_assert_true(pg_cf_contact_field_takes(''), 'none');
	pg_assert_true(pg_cf_contact_field_takes(null), 'not posted');
	pg_assert_true(pg_cf_contact_field_takes('opt_in_sms'), 'the SMS question');
	pg_assert_false(pg_cf_contact_field_takes('fax_of_old'), 'not in the list');
	pg_assert_false(pg_cf_contact_field_takes('Opt_In'), 'the list is taken by the letter');
	pg_assert_false(pg_cf_contact_field_takes(array('opt_in')), 'a list is no binding');
	pg_assert_true(pg_cf_contact_field_takes('fax_of_old', 'fax_of_old'), 'the stored one stays, untouched');
	pg_assert_false(pg_cf_contact_field_takes('fax_of_old', 'opt_in'), 'another stored one does not open it');
}

function test_form_field_binding_design_save_refuses_in_words()
{
	$list = pg_cf_contact_fields();
	pg_cf_contact_field_refused();

	pg_assert_same('opt_in_sms', pg_cf_contact_field_save_value(array('contact_field' => 'opt_in_sms'), '', $list));
	pg_assert_same('', pg_cf_contact_field_save_value(array('contact_field' => ''), 'opt_in', $list), 'taken off');
	pg_assert_same('fax_of_old', pg_cf_contact_field_save_value(array('contact_field' => 'fax_of_old'), 'fax_of_old', $list), 'stored, left alone');
	pg_assert_same('', pg_cf_contact_field_refused_text(), 'nothing refused, nothing said');

	pg_assert_same('opt_in', pg_cf_contact_field_save_value(array('label' => 'News', 'name' => 'n', 'contact_field' => 'bogus'), 'opt_in', $list), 'the stored one stays');
	pg_assert_same('', pg_cf_contact_field_save_value(array('label' => '', 'name' => 'phone', 'contact_field' => 'bogus'), '', $list), 'a new field gets none');
	pg_assert_contains('News, phone', pg_cf_contact_field_refused_text(), 'both are named');
	pg_assert_same('', pg_cf_contact_field_refused_text(), 'said once');
}

function test_form_field_binding_field_screen_options()
{
	$chosen = function ($html) {
		return preg_match_all('/<option value="([^"]*)"[^>]*selected/', $html, $m) ? $m[1] : array();
	};

	pg_assert_same(array('opt_in_sms'), $chosen(pg_field_form_contact_field_options('opt_in_sms', 'opt_in_sms')));
	pg_assert_same(array(), $chosen(pg_field_form_contact_field_options('', '')), 'none');
	pg_assert_same(array('fax_of_old'), $chosen(pg_field_form_contact_field_options('fax_of_old', 'fax_of_old')), 'a stored one outside the list is offered');
	pg_assert_same(array('opt_in'), $chosen(pg_field_form_contact_field_options('bogus', 'opt_in')), 'a refused choice shows the stored one');
	pg_assert_false(strpos(pg_field_form_contact_field_options('bogus', 'opt_in'), 'bogus') !== false, 'and is not offered');
}

// Every write of a posted value asks; the sites that carry a stored one over do not.
function test_form_field_binding_writers_ask()
{
	foreach (array('add_field.php', 'edit_field.php') as $file) {
		pg_assert_contains('pg_field_form_validate_contact_field($liveform, $_POST[\'contact_field\']', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	$model = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_same(1, preg_match("/'contact_field' +=> pg_cf_contact_field_save_value\(/", $model), 'the design save');

	foreach (array('includes/fn/form_widget_settle.php', 'includes/fn/designer.php', 'includes/fn/page_copy_parts.php') as $file) {
		pg_assert_contains('pg_cf_contact_field_refused_text()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' says what was refused');
	}
}

function test_form_field_binding_templates_name_bindings_of_the_list()
{
	$list = pg_cf_contact_fields();
	$seen = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		preg_match_all("/'contact_field' => '([^']*)'/", (string) pg_test_read_source($file), $named);

		foreach (array_unique($named[1]) as $binding) {
			$seen++;
			pg_assert_true(isset($list[$binding]), basename($file) . ': ' . $binding);
		}
	}

	pg_assert_true($seen > 10, 'the templates bind their fields');
}

// The step writes only a row that lost its binding and whose control names it.
function test_form_field_binding_lost_rows()
{
	$control = function ($id, $binding) {
		return array('id' => $id, 'contact_field' => $binding);
	};
	$wanted = array($control(1, 'opt_in_sms'), $control(2, 'opt_in_sms'), $control(3, ''), $control(4, 'opt_in'), $control(0, 'opt_in_sms'), $control(9, 'opt_in_sms'));
	$fields = array($control(1, ''), $control(2, 'opt_in_sms'), $control(3, ''), $control(4, ''), $control(5, null));

	pg_assert_same(array(1), pg_form_binding_lost($wanted, $fields, 'opt_in_sms'));
	pg_assert_same(array(), pg_form_binding_lost(array(), $fields, 'opt_in_sms'), 'no layout, no row');
}

function test_form_field_binding_control_finds_its_row()
{
	$box = function ($name, $cf) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', '_cf' => $cf, '_attrs' => array(
			array('name' => 'type', 'value' => 'checkbox'), array('name' => 'name', 'value' => $name), array('name' => 'value', 'value' => 'yes'))), 'children' => array());
	};
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		$box('renamed', array('contact_field' => 'opt_in_sms', 'ids' => array('7' => 21))),
		$box('by_name', array('contact_field' => 'opt_in_sms')),
	));
	$fields = array(
		array('id' => 21, 'name' => 'old_name', 'contact_field' => ''),
		array('id' => 22, 'name' => 'by_name', 'contact_field' => ''),
		array('id' => 23, 'name' => 'renamed', 'contact_field' => ''),
	);

	pg_assert_same(array(21, 22), pg_form_binding_lost(_pg_cf_wanted_fields(array(array('tree' => $tree)), 7, $fields), $fields, 'opt_in_sms'), 'by its row id, else by its name, as the save');
}

// Only a binding of the list is the name of a contacts column.
function test_form_field_binding_names_a_column_only_from_the_list()
{
	foreach (array_keys(pg_cf_contact_fields()) as $binding) {
		pg_assert_same(!in_array($binding, array('', 'opt_in_sms'), true), pg_cf_contact_column($binding), 'binding "' . $binding . '"');
	}

	foreach (array('fax_of_old', 'member_id', 'Opt_In', ' opt_in', null) as $other) {
		pg_assert_false(pg_cf_contact_column($other), 'not of the list: ' . var_export($other, true));
	}
}

// A form finished later: an answer whose binding is not of the list goes to
// no column and is no answer to the SMS question.
function test_form_field_binding_finished_form_skips_what_is_not_listed()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php';

	$field = function ($id, $type, $binding) {
		return array('id' => $id, 'name' => 'f' . $id, 'type' => $type, 'contact_field' => $binding, 'office_use_only' => 0, 'multiple' => 0);
	};
	$fields = array($field(1, 'text box', 'company'), $field(2, 'text box', 'fax_of_old'), $field(3, 'check box', 'fax_of_old'));
	$rows = array();

	foreach (array(1 => 'Acme', 2 => '555', 3 => '1') as $id => $data) {
		$rows[] = array('form_field_id' => $id, 'data' => $data, 'file_id' => 0);
	}

	$answers = pg_form_finish_answers($fields, $rows, array(), array(3 => 1), false, false);

	pg_assert_same(array('company' => 'Acme'), $answers['columns']);
	pg_assert_same(array(false, ''), array($answers['sms_opt_in_asked'], $answers['sms_opt_in']), 'no SMS answer');
}

// The readers tell the SMS question by its own name, not by "no column".
function test_form_field_binding_readers_name_the_sms_question()
{
	$found = 0;

	foreach (array('custom_form.php', 'generate_layout_content.php', 'get_custom_form_screen_content.php', 'includes/fn/content.php', 'includes/fn/custom_form.php', 'includes/fn/form_finish.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$found += substr_count($source, 'pg_cf_contact_sms(');
		pg_assert_contains('pg_cf_contact_sms(', $source, $file);
	}

	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$gate = strpos($submit, "elseif (!pg_cf_contact_column(\$field['contact_field']))");
	pg_assert_true(($gate !== false) && ($gate < strpos($submit, "\$sql_update_contact .= \$field['contact_field']")), 'the submit asks before it names the column');
	pg_assert_same(1, substr_count($submit, "\$sql_update_contact .= \$field['contact_field']"), 'in one place');
	pg_assert_true($found >= 7, 'every reader');
}
