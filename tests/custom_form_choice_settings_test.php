<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a designed form's choices keep when the design is saved:
 * the e-mail address, upload folder and pick list target stored for a
 * choice, which the markup cannot say (pg_cf_write_field_options(),
 * pg_cf_same_choices()), and the same for a copied form
 * (pg_cf_copy_choice_settings()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function _test_cf_choice_list($pairs)
{
	$list = array();
	foreach ($pairs as $pair) {
		$list[] = array('value' => $pair[0], 'label' => $pair[1]);
	}
	return $list;
}

// ── Which stored choice a choice of the design is ──────────────────────

function test_cf_same_choices_by_value_then_label()
{
	$stored = _test_cf_choice_list(array(array('a', 'Berlin'), array('b', 'Paris'), array('c', 'Lyon')));

	pg_assert_same(array(0 => 2, 1 => 0, 2 => 1),
		pg_cf_same_choices($stored, _test_cf_choice_list(array(array('c', 'Lyon'), array('a', 'Berlin Mitte'), array('b', 'Paris')))),
		'another order and another label');
	pg_assert_same(array(),
		pg_cf_same_choices($stored, _test_cf_choice_list(array(array('B', 'City of Paris')))), 'the value in another case is another value');
	pg_assert_same(array(0 => 2),
		pg_cf_same_choices($stored, _test_cf_choice_list(array(array('lyon-2', 'Lyon')))), 'a new value under the label it had');
	pg_assert_same(array(),
		pg_cf_same_choices($stored, _test_cf_choice_list(array(array('q', 'Oslo')))), 'value and label both new: another choice');

	$swapped = pg_cf_same_choices($stored, _test_cf_choice_list(array(array('b', 'Berlin'), array('a', 'Paris'))));
	pg_assert_same(array(0 => 1, 1 => 0), $swapped, 'the value is what a submission stores, so it comes before the label');
}

function test_cf_same_choices_with_one_value_twice()
{
	$stored = _test_cf_choice_list(array(array('x', 'Paris'), array('x', 'Lyon')));

	$both = pg_cf_same_choices($stored, _test_cf_choice_list(array(array('x', 'Paris centre'), array('x', 'Lyon'))));
	pg_assert_same(array(0 => 0, 1 => 1), $both, 'the label tells them apart, the other gets what is left');
	pg_assert_same(array(0 => 1), pg_cf_same_choices($stored, _test_cf_choice_list(array(array('x', 'Lyon')))), 'the one that stayed');
	pg_assert_same(array(0 => 0), pg_cf_same_choices(_test_cf_choice_list(array(array('x', 'Paris'))),
		_test_cf_choice_list(array(array('x', 'Paris'), array('x', 'Lyon')))), 'a stored choice is given once');
	pg_assert_same(array(), pg_cf_same_choices(_test_cf_choice_list(array(array('a', 'Other'), array('b', 'Other'))),
		_test_cf_choice_list(array(array('c', 'Other')))), 'a label that stood twice names no choice');
}

// ── What the design says about a choice ────────────────────────────────

function test_cf_controls_say_nothing_of_a_choice_address()
{
	$option = function ($value) {
		return array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => $value,
			'_attrs' => array(array('name' => 'value', 'value' => $value))), 'children' => array());
	};
	$box = function ($name, $value, $cf = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', '_cf' => $cf, '_attrs' => array(
			array('name' => 'type', 'value' => 'radio'), array('name' => 'name', 'value' => $name),
			array('name' => 'value', 'value' => $value))), 'children' => array());
	};
	$fields = _pg_cf_controls(array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'select', '_attrs' => array(array('name' => 'name', 'value' => 'branch'))),
			'children' => array($option('Berlin'))),
		$box('person', 'Ada'),
		$box('stars', '1', array('rules' => array('kind' => array('is' => 'rating', 'max' => 5)))),
	)));

	pg_assert_same(array('branch', 'person', 'stars'), array_keys($fields));
	foreach ($fields as $name => $field) {
		pg_assert_true(count($field['options']) > 0, $name . ' has its choices');
		foreach ($field['options'] as $option_read) {
			pg_assert_same(array('label', 'value', 'default'), array_keys($option_read), $name . ': an absent key keeps what is stored');
		}
	}
}

// ── The writer and the copy, against a small database ──────────────────

// Runs $calls with the real functions over SQLite; null without it. Every
// call answers the choices of its field: value => "address|folder|target:values".
function _test_cf_choice_run($calls)
{
	return pg_test_php_run('
		if (!class_exists("PDO") || !in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo "null"; exit; }
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$pdo = new PDO("sqlite::memory:");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec("CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, type TEXT)");
		$pdo->exec("CREATE TABLE folder (folder_id INT)");
		$pdo->exec("CREATE TABLE form_field_options (id INTEGER PRIMARY KEY, page_id INT, form_field_id INT, label TEXT, value TEXT,
			email_address TEXT DEFAULT \'\', default_selected INT, sort_order INT, target_form_field_id INT DEFAULT 0, upload_folder_id INT DEFAULT 0)");
		$pdo->exec("CREATE TABLE target_options (id INTEGER PRIMARY KEY, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)");
		$pdo->exec("INSERT INTO folder VALUES (7), (8)");
		$pdo->exec("INSERT INTO form_fields VALUES (1, 3, \'custom\', \'branch\', \'pick list\'), (2, 3, \'custom\', \'person\', \'pick list\'),
			(11, 4, \'custom\', \'branch\', \'pick list\'), (12, 4, \'custom\', \'person\', \'pick list\')");
		$pdo->exec("INSERT INTO form_field_options VALUES (1, 3, 1, \'Berlin\', \'a\', \'a@example.test\', 0, 1, 0, 7),
			(2, 3, 1, \'Paris\', \'b\', \'b@example.test, c@example.test\', 0, 2, 2, 0)");
		$pdo->exec("INSERT INTO target_options VALUES (1, 3, 1, 2, \'Ada, Zoe\'), (2, 3, 1, 2, \'Max\')");
		function e($value) { return str_replace("\'", "\'\'", (string) $value); }
		function db($sql) { global $pdo; return $pdo->query($sql); }
		function db_q($sql, $values = array()) { global $pdo; $q = $pdo->prepare($sql); $q->execute($values); return $q; }
		function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
		function db_value($sql) { return db($sql)->fetchColumn(); }
		function check_edit_access($folder) { return false; }
		function pg_email_one_spelling($address) { return (string) $address; }
		function validate_email_address($address) { return (bool) preg_match("/^[^@ ]+@[^@ ]+[.][a-z]+$/", $address); }
		function test_insert_id() { global $pdo; return $pdo->lastInsertId(); }
		require ' . var_export(__DIR__ . '/helpers/list_rows_load.php', true) . ';
		eval("?>" . test_list_rows_source("includes/fn/custom_form.php"));
		function pg_schema_has($table, $column = "") { return false; }
		function pg_schema_text_length($table, $column, $before, $wide) { return $before; }
		require $pg_dir . "/includes/fn/custom_form_kind.php";
		require $pg_dir . "/includes/fn/form_option_names.php";
		function test_choices($field) {
			$out = array();
			foreach (db_items("SELECT * FROM form_field_options WHERE form_field_id = " . (int) $field . " ORDER BY sort_order, id") as $row) {
				$out[$row["value"]] = $row["email_address"] . "|" . $row["upload_folder_id"] . "|" . $row["target_form_field_id"] . ":"
					. implode(";", db_values("SELECT value FROM target_options WHERE trigger_option_id = " . (int) $row["id"] . " ORDER BY id"));
			}
			return $out;
		}
		$answers = array();
		foreach (' . var_export($calls, true) . ' as $call) {
			call_user_func_array($call[0], $call[1]);
			$answers[] = test_choices($call[2]);
		}
		echo json_encode($answers);
	');
}

function test_cf_save_keeps_the_address_of_a_choice()
{
	$same = _test_cf_choice_list(array(array('a', 'Berlin'), array('b', 'Paris')));
	$kept = array('a' => 'a@example.test|7|0:', 'b' => 'b@example.test, c@example.test|0|2:Ada, Zoe;Max');
	$write = 'pg_cf_write_field_options';

	$answers = _test_cf_choice_run(array(
		array($write, array(3, 1, 'pick list', $same), 1),
		array($write, array(3, 1, 'radio button', $same), 1),
		array($write, array(3, 1, 'check box', $same), 1),
		array($write, array(3, 1, 'pick list', array_merge($same, array(array('value' => 'd', 'label' => 'Rome')))), 1),
		// A list that names the folder and the address: the folder it had
		// stays for someone who may not edit it, a new one is refused.
		array($write, array(3, 1, 'pick list', array(
			array('value' => 'a', 'label' => 'Berlin', 'email_address' => '', 'upload_folder' => 7),
			array('value' => 'b', 'label' => 'Paris', 'upload_folder' => 8, 'trigger' => ''))), 1),
		array($write, array(3, 1, 'pick list', array($same[1])), 1),
		array($write, array(3, 1, 'pick list', $same), 1),
		array($write, array(3, 1, 'text box', array()), 1),
	));

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), json_encode($answers));
	pg_assert_same($kept, $answers[0], 'the same list saved again');
	pg_assert_same($kept, $answers[1], 'as radio buttons');
	pg_assert_same($kept, $answers[2], 'as check boxes');
	pg_assert_same($kept + array('d' => '|0|0:'), $answers[3], 'a new choice starts without one');
	pg_assert_same(array('a' => '|7|0:', 'b' => 'b@example.test, c@example.test|0|0:'), $answers[4], 'a key that is there is written');
	pg_assert_same(array('b' => 'b@example.test, c@example.test|0|0:'), $answers[5], 'a removed choice is gone');
	pg_assert_same(array('a' => '|0|0:', 'b' => 'b@example.test, c@example.test|0|0:'), $answers[6], 'and starts anew when it is put back');
	pg_assert_same(array(), $answers[7], 'a text box has no choices');
}

function test_cf_copied_form_takes_the_addresses_along()
{
	$same = _test_cf_choice_list(array(array('a', 'Berlin'), array('b', 'Paris')));
	$answers = _test_cf_choice_run(array(
		array('pg_cf_write_field_options', array(4, 11, 'pick list', $same), 11),
		array('pg_cf_copy_choice_settings', array(array(1 => 11, 2 => 12), array(1, 2)), 11),
		array('pg_cf_copy_choice_settings', array(array(1 => 11, 2 => 12), array(1, 2)), 11),
		array('pg_cf_copy_choice_settings', array(array(1 => 11), array(1)), 1),
	));

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), json_encode($answers));
	pg_assert_same(array('a' => '|0|0:', 'b' => '|0|0:'), $answers[0], 'the design brings none');
	$copy = array('a' => 'a@example.test|7|0:', 'b' => 'b@example.test, c@example.test|0|12:Ada, Zoe;Max');
	pg_assert_same($copy, $answers[1], 'the target is the copy\'s own field');
	pg_assert_same($copy, $answers[2], 'a second run adds nothing');
	pg_assert_same('b@example.test, c@example.test|0|2:Ada, Zoe;Max', $answers[3]['b'], 'the original stays as it was');
}

// Both ways a page is copied reach the copier: a designed page through its
// settings, a custom form page through its fields.
function test_cf_page_copies_reach_the_choice_copier()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	foreach (array('pg_cf_copy_page_fields', 'pg_cf_copy_form_field_settings') as $name) {
		$start = (int) strpos($source, 'function ' . $name . '(');
		$body = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
		pg_assert_contains('pg_cf_copy_choice_settings($field_map, ', $body, $name);
	}
}

// ── "Send the answer by choice" ────────────────────────────────────────

// An option as the save hands it to the writer.
function _test_cf_choice_sent($value, $label, $from, $was, $mail)
{
	return array('value' => $value, 'label' => $label, 'choice' => array(
		'from' => $from ? array('value' => $from[0], 'label' => $from[1]) : null, 'was' => $was, 'mail' => $mail));
}

function test_cf_choice_mail_apply_finds_the_choice()
{
	$wanted = array('branch' => array('name' => 'Branch', 'options' => _test_cf_choice_list(array(array('x', 'Paris'), array('x', 'Lyon'), array('y', 'Rome')))));
	$got = pg_cf_choice_mail_apply($wanted, array(
		array('field' => 'Branch', 'value' => 'x', 'label' => 'Lyon', 'from' => array('value' => 'x', 'label' => 'Lyon'), 'was' => '', 'mail' => 'l@example.test'),
		array('field' => 'branch', 'value' => 'x', 'label' => 'Paris', 'from' => null, 'was' => '', 'mail' => ''),
		array('field' => 'gone', 'value' => 'x', 'label' => 'Paris', 'mail' => 'p@example.test'),
		'junk'));

	pg_assert_same('l@example.test', $got['branch']['options'][1]['choice']['mail'], 'two choices of one value are told apart by the label');
	pg_assert_same(null, $got['branch']['options'][0]['choice']['from'], 'a new choice');
	pg_assert_true(!isset($got['branch']['options'][2]['choice']), 'a choice nothing was sent for');
	pg_assert_same($wanted, pg_cf_choice_mail_apply($wanted, 'junk'));
}

function test_cf_choice_mail_merged_keeps_both_changes()
{
	$merged = function ($stored, $was, $mail) { return pg_cf_choice_mail_merged($stored, $was, $mail); };

	pg_assert_same(array('mail' => 'a@example.test', 'refused' => array()), $merged('a@example.test', 'a@example.test', 'a@example.test'), 'nothing changed');
	pg_assert_same('c@example.test', $merged('c@example.test', 'a@example.test', 'a@example.test')['mail'], 'changed elsewhere only: never the older one');
	pg_assert_same('b@example.test', $merged('a@example.test', 'a@example.test', 'b@example.test')['mail'], 'changed here only');
	pg_assert_same('c@example.test, b@example.test', $merged('c@example.test', 'a@example.test', 'b@example.test')['mail'], 'changed in both places: both stay');
	pg_assert_same('', $merged('a@example.test', 'a@example.test', '')['mail'], 'taken out');
	pg_assert_same('b@example.test', $merged('', '', 'b@example.test, B@example.test ,')['mail'], 'each address once');

	pg_assert_same(array('mail' => 'a@example.test', 'refused' => array('nobody')), $merged('a@example.test', 'a@example.test', 'a@example.test, nobody'), 'no address');
	$long = str_repeat('x', 60) . '@example.test';
	pg_assert_same(array('mail' => $long, 'refused' => array('y' . $long)), $merged($long, $long, $long . ', y' . $long), 'more than the column holds');
}

function test_cf_save_writes_the_address_of_a_choice()
{
	$write = 'pg_cf_write_field_options';
	$berlin = array('a', 'Berlin');
	$paris = array('b', 'Paris');
	$both = 'b@example.test, c@example.test';
	$renamed = array(
		_test_cf_choice_sent('q', 'Oslo', $berlin, 'a@example.test', 'a@example.test'),
		_test_cf_choice_sent('b', 'Paris', $paris, $both, 'b@example.test'),
		_test_cf_choice_sent('a', 'Rome', null, '', 'r@example.test'));

	$answers = _test_cf_choice_run(array(
		array($write, array(3, 1, 'pick list', $renamed), 1),
		// The second write of one save, as the reconcile makes it.
		array($write, array(3, 1, 'pick list', _test_cf_choice_list(array(array('q', 'Oslo'), array('b', 'Paris'), array('a', 'Rome')))), 1),
		array($write, array(3, 1, 'pick list', array(_test_cf_choice_sent('q', 'Oslo', null, '', ''))), 1),
	));

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), json_encode($answers));
	$now = array('q' => 'a@example.test|7|0:', 'b' => 'b@example.test|0|2:Ada, Zoe;Max', 'a' => 'r@example.test|0|0:');
	pg_assert_same($now, $answers[0], 'a choice renamed whole keeps its address and folder, a new one under its old value gets its own');
	pg_assert_same($now, $answers[1], 'written twice in one save');
	pg_assert_same(array('q' => '|0|0:'), $answers[2], 'a choice put in place of a removed one starts without an address');
}

function test_cf_choice_mail_stays_out_of_a_template()
{
	$portable = pg_dtc_tokenize_form(array('form_name' => 'Contact', 'choice_mail' => array(array('name' => 'branch'))), array());
	pg_assert_same(array('form_name' => 'Contact'), $portable);
}

function test_cf_choice_mail_is_handed_over_once_a_save()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = (int) strpos($source, 'function pg_cf_reconcile_page_form(');
	$body = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
	pg_assert_contains("isset(\$settings['choice_mail']) && !isset(\$mail_sent[\$page_id])", $body);
	pg_assert_true(strpos($body, "unset(\$settings['choice_mail']);") < strpos($body, 'pg_cf_sync_page_form('), 'no form setting of its own');
}

// ── A classic form turned into design elements ─────────────────────────

// The classic form's rows as pg_cf_load_page_fields() returns them, over the
// choices the database of _test_cf_choice_run() holds.
function _test_cf_classic_field($more = array())
{
	$choice = function ($value, $label, $mail, $folder = 0, $trigger = '') {
		return array('value' => $value, 'label' => $label, 'email_address' => $mail, 'default' => false, 'upload_folder' => $folder, 'trigger' => $trigger);
	};

	return $more + array('id' => 1, 'name' => 'branch', 'label' => 'Which branch?', 'type' => 'pick list',
		'required' => false, 'multiple' => false, 'office_use_only' => false, 'wysiwyg' => false, 'translate' => true, 'rss_field' => '',
		'contact_field' => '', 'default_value' => '', 'folder_default' => false, 'size' => 0, 'maxlength' => 0, 'rows' => 0, 'cols' => 0,
		'upload_folder' => 0, 'quiz_question' => false, 'quiz_answer' => '', 'information' => '', 'regex' => '', 'regex_message' => '',
		'options' => array($choice('a', 'Berlin', 'a@example.test', 7), $choice('b', 'Paris', 'b@example.test, c@example.test', 0, 'person=Ada, Zoe')));
}

function test_cf_converted_form_keeps_the_address_of_each_choice()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

	// The classic page fills its pick list from the row: what the layout
	// file has typed in the list is never on the page.
	$layouts = array(
		'an empty list'   => array('pick list', '<select name="1"></select>'),
		'a typed prompt'  => array('pick list', '<select name="1"><option value="">Choose</option></select>'),
		'an old list'     => array('pick list', '<select name="1"><option value="a">Berlin</option><option value="old">Bonn</option></select>'),
		'a loop'          => array('pick list', '<select name="1"><option value="">Choose</option><?php foreach ($o as $x): ?><option><?=$x?></option><?php endforeach ?></select>'),
		'radio buttons'   => array('radio button', '<label><input type="radio" name="1" value="a"> Berlin</label>'),
		'check boxes'     => array('check box', '<label><input type="checkbox" name="1[]" value="a"> Berlin</label>'),
		'not drawn'       => array('pick list', '<p>Hello</p>'),
	);
	$calls = array();

	foreach ($layouts as $name => $layout) {
		$field = _test_cf_classic_field(array('type' => $layout[0]));
		$tree = pg_layout_form_convert($layout[1], array($field), array('page_id' => 3))['tree'];
		$wanted = _pg_cf_wanted_fields(array(array('tree' => $tree)), 3, array($field));

		pg_assert_same(1, $wanted['branch']['id'], $name . ': the same row');
		$calls[] = array('pg_cf_write_field_options', array(3, 1, $wanted['branch']['type'], $wanted['branch']['options']), 1);

		foreach (pg_layout_form_choice_losses($tree, array($field), 3) as $loss) {
			pg_assert_same('', $loss['mail'], $name . ': no address is lost');
		}
	}

	$answers = _test_cf_choice_run($calls);

	if ($answers === null) {
		return;
	}

	pg_assert_true(!isset($answers['error']), json_encode($answers));
	foreach (array_keys($layouts) as $i => $name) {
		pg_assert_same(array('a' => 'a@example.test|7|0:', 'b' => 'b@example.test, c@example.test|0|2:Ada, Zoe;Max'), $answers[$i], $name . ', saved');
	}
}

function test_cf_conversion_names_what_a_choice_loses()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

	$read = function ($field, $code) {
		$out = array();
		$tree = pg_layout_form_convert($code, array($field), array('page_id' => 3))['tree'];
		foreach (pg_layout_form_choice_losses($tree, array($field), 3) as $loss) {
			$out[$loss['choice']] = array($loss['mail'], $loss['folder'], $loss['list']);
			pg_assert_same('Which branch?', $loss['field']);
		}
		return $out;
	};

	// The default of an office use only list shortens another one on the
	// classic page; a designed form shows every list whole.
	pg_assert_same(array(), $read(_test_cf_classic_field(), '<select name="1"></select>'), 'nothing was shortened, nothing to say');
	pg_assert_same(array(), $read(_test_cf_classic_field(array('office_use_only' => true, 'default_value' => 'a')), '<select name="1"></select>'), 'another default');
	pg_assert_same(array('Paris' => array('', false, true)), $read(_test_cf_classic_field(array('office_use_only' => true, 'default_value' => 'B')), '<select name="1"></select>'));
	pg_assert_same(array('Berlin' => array('a@example.test', true, false), 'Paris' => array('b@example.test, c@example.test', false, false)),
		$read(_test_cf_classic_field(), '<input type="text" name="1">'), 'a list drawn as a text box has no choices');

	// Two boxes of one value are one box.
	$twice = _test_cf_classic_field(array('type' => 'radio button'));
	$twice['options'][1]['value'] = 'a';
	pg_assert_same(array('Paris' => array('b@example.test, c@example.test', false, false)), $read($twice, '<input type="radio" name="1" value="a">'));
}

// The field's default value picks the choice on the classic page, before the
// choices' own mark. A visitor's answer holds it on an office use only list.
function test_cf_converted_form_starts_with_the_same_choice()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

	foreach (array('pick list' => '<select name="1"></select>', 'radio button' => '<input type="radio" name="1" value="a">') as $type => $code) {
		foreach (array('b' => array(false, true), '' => array(true, false)) as $default => $chosen) {
			$field = _test_cf_classic_field(array('type' => $type, 'office_use_only' => true, 'default_value' => (string) $default));
			$field['options'][0]['default'] = true;
			$tree = pg_layout_form_convert($code, array($field), array('page_id' => 3))['tree'];
			$branch = _pg_cf_wanted_fields(array(array('tree' => $tree)), 3, array($field))['branch'];
			pg_assert_same($chosen, array_column($branch['options'], 'default'), $type . ' "' . $default . '"');
			if ($type === 'pick list') pg_assert_same(($default === '') ? 'a' : 'b', $branch['default_value'], 'what a visitor stores');
		}
	}
}
