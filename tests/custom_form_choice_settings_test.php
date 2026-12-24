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
	pg_assert_same(array(0 => 1),
		pg_cf_same_choices($stored, _test_cf_choice_list(array(array('B', 'City of Paris')))), 'the value without case, as the database reads it');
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
		function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
		function db_value($sql) { return db($sql)->fetchColumn(); }
		function check_edit_access($folder) { return false; }
		function test_insert_id() { global $pdo; return $pdo->lastInsertId(); }
		eval("?>" . str_replace("mysqli_insert_id(db::\$con)", "test_insert_id()", file_get_contents($pg_dir . "/includes/fn/custom_form.php")));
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
