<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields of the pages showing a form widget, settled when the
 * widget is written (includes/fn/form_widget_settle.php): the widget's change
 * is on the site at once, on a page the save does not write too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');

/**
 * Runs a script with the real writer over SQLite; null without SQLite.
 *
 * Pages 1 and 2 are of one design, 3 of another, 4 is open in another
 * person's editor, 5 lies in the Recycle Bin, 6 shows no form. Widget 9 asks
 * name and phone (required) on pages 1 to 5, and everyone answered the phone.
 *
 * $script writes the widget with test_write(array(name => array(id, more
 * attributes)), request) and echoes JSON.
 */
function _test_fws_run($script)
{
	return pg_test_php_run('
		if (!class_exists("PDO") || !in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo "null"; exit; }
		define("PG_FUNCTIONS_DIR", $pg_dir);
		class db { public static $con = true; }
		$pdo = new PDO("sqlite::memory:");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$writes = array();
		foreach (array(
			"CREATE TABLE page (page_id INT, page_name TEXT, page_title TEXT DEFAULT \'\', page_folder INT, page_style INT, page_tree_json TEXT)",
			"CREATE TABLE style (style_id INT, style_tree_json TEXT DEFAULT \'\')",
			"CREATE TABLE shared_components (id INT, name TEXT DEFAULT \'\', tree_json TEXT, system_region_config TEXT, updated_at INT DEFAULT 0)",
			"CREATE TABLE custom_form_pages (id INTEGER PRIMARY KEY, page_id INT, form_name TEXT, enabled INT,
				administrator_email_body TEXT DEFAULT \'\', submitter_email_body TEXT DEFAULT \'\')",
			"CREATE TABLE form_data (form_id INT, form_field_id INT, data TEXT, file_id INT DEFAULT 0)",
			"CREATE TABLE form_field_options (id INTEGER PRIMARY KEY, page_id INT, form_field_id INT, label TEXT, value TEXT,
				email_address TEXT DEFAULT \'\', default_selected INT, sort_order INT, target_form_field_id INT DEFAULT 0, upload_folder_id INT DEFAULT 0)",
			"CREATE TABLE target_options (id INTEGER PRIMARY KEY, page_id INT, trigger_form_field_id INT, trigger_option_id INT, value TEXT)",
			"CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, label TEXT, type TEXT, required INT,
				multiple INT DEFAULT 0, office_use_only INT DEFAULT 0, wysiwyg INT DEFAULT 0, rss_field TEXT DEFAULT \'\', contact_field TEXT DEFAULT \'\',
				default_value TEXT DEFAULT \'\', use_folder_name_for_default_value INT DEFAULT 0, size INT DEFAULT 0, maxlength INT DEFAULT 0,
				rows INT DEFAULT 0, cols INT DEFAULT 0, spacing_above INT DEFAULT 0, spacing_below INT DEFAULT 0, quiz_question INT DEFAULT 0,
				quiz_answer TEXT DEFAULT \'\', information TEXT DEFAULT \'\', sort_order INT, rules TEXT, user INT DEFAULT 0, timestamp INT DEFAULT 0)",
		) as $sql) $pdo->exec($sql);
		$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = \'table\'")->fetchAll(PDO::FETCH_COLUMN);

		function e($value) { return str_replace("\'", "\'\'", (string) $value); }
		function h($value) { return htmlspecialchars((string) $value); }
		function lang($text) {
			if (!is_array($text)) return $text;
			foreach ((array) ($text["vars"] ?? array()) as $i => $value) $text["string"] = str_replace("{var:" . ($i + 1) . "}", $value, $text["string"]);
			return $text["string"];
		}
		function db($sql) {
			global $pdo, $writes, $tables;
			$sql = str_replace("UNIX_TIMESTAMP()", (string) time(), $sql);
			if (!preg_match("/^\s*SELECT/i", $sql)) {
				$writes[] = trim(preg_replace("/\s+/", " ", $sql));
				$sql = preg_replace("/^(\s*(?:UPDATE|DELETE).*?)\s+LIMIT 1\s*$/s", "$1", $sql);
			}
			// Of the other tables a deleted or renamed field is looked up in, none has a row.
			if (preg_match_all("/(?:FROM|UPDATE|INTO|JOIN)\s+`?([a-z_]+)/", $sql, $found) && array_diff($found[1], $tables)) $sql = "SELECT 1 WHERE 0";
			return $pdo->query($sql);
		}
		function db_q($sql, $values = array()) {
			global $pdo, $writes;
			if (strpos($sql, "SHOW") === 0) return false;
			$writes[] = $sql;
			$q = $pdo->prepare($sql); $q->execute($values);
			return $q;
		}
		function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
		function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
		function db_value($sql) { $value = db($sql)->fetchColumn(); return ($value === false) ? "" : $value; }
		function db_item($sql) { $row = db($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : array(); }
		function test_insert_id() { global $pdo; return $pdo->lastInsertId(); }
		function log_activity($message, $user = "") { }
		function pg_schema_has($table, $column = "") { return ($column === "") || (($table === "form_fields") && ($column === "rules")); }
		function pg_schema_text_length($table, $column, $before, $wide) { return $before; }
		function get_standard_fields_for_view() { return array(); }
		function pg_coll_ready() { return false; }
		function check_if_pretty_urls_are_enabled($page_id) { return false; }
		function pg_record_files_owned($ids, $where) { return array(); }
		function pg_record_files_delete($files) { return array(); }
		function pg_record_old_file_delete($column, $id) { }
		function pg_tr_field_on($type, $name, $value = null) { return true; }
		function pg_email_one_spelling($address) { return (string) $address; }
		function pg_form_field_renames($before, $after) { return array(); }
		function pg_form_fields_renamed($page_id, $renames) { return 0; }
		function pg_multi_page_design_ready() { return true; }
		function pg_page_tree_sql_expr() { return "COALESCE(page.page_tree_json, style.style_tree_json)"; }
		function pg_page_tree_json($page_id) { return db_value("SELECT page_tree_json FROM page WHERE page_id = " . (int) $page_id); }
		function pg_recycle_bin_folder_ids() { return array(70); }
		function pg_collab_may_edit_page($session_key, $page_id) { return ((int) $page_id !== 4) || ($session_key === "other"); }
		function pg_designer_page_access($page, $user) { return "edit"; }
		function pg_designer_tree_encode($tree) { return (string) json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
		require $pg_dir . "/includes/fn/form_list_filters.php";
		require ' . var_export(__DIR__ . '/helpers/list_rows_load.php', true) . ';
		// The places where the real files would bring the site in with them.
		foreach (array("form_widget_settle", "form_answers", "custom_form") as $file) {
			eval("?>" . str_replace(array(
				"require_once(PG_FUNCTIONS_DIR . \'/includes/designer_access.php\');",
				"require_once(PG_FUNCTIONS_DIR . \'/includes/designer_collab.php\');",
				"require_once(PG_FUNCTIONS_DIR . \'/includes/fn/form_field_rename.php\');",
				"require_once(PG_FUNCTIONS_DIR . \'/includes/fn/form_answers.php\');"), "", test_list_rows_source("includes/fn/" . $file . ".php")));
		}
		require $pg_dir . "/includes/fn/custom_form_kind.php";
		require $pg_dir . "/includes/fn/form_option_names.php";
		require $pg_dir . "/includes/fn/form_date_order.php";

		$pdo->exec("INSERT INTO style (style_id) VALUES (1), (2)");
		$places = json_encode(array("type" => "root", "children" => array(array("type" => "shared_ref", "props" => array("sharedId" => 9)))));
		foreach (array(1 => 1, 2 => 1, 3 => 2, 4 => 1, 5 => 1, 6 => 1) as $page => $style) {
			$pdo->exec("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES ($page, \'page-$page\', "
				. (($page === 5) ? 70 : 7) . ", $style, \'" . (($page === 6) ? "{}" : $places) . "\')");
			if ($page === 6) continue;
			$pdo->exec("INSERT INTO custom_form_pages (page_id, form_name, enabled) VALUES ($page, \'Form of $page\', " . (($page === 2) ? 0 : 1) . ")");
		}
		$pdo->exec("INSERT INTO shared_components (id, tree_json, system_region_config) VALUES (9, \'{}\', \'{\"regionType\":\"custom_form\",\"form_source\":\"page\"}\')");

		function test_tree($fields) {
			$children = array();
			foreach ($fields as $name => $field) {
				$attrs = array(array("name" => "type", "value" => "text"), array("name" => "name", "value" => $name));
				if (!empty($field["required"])) $attrs[] = array("name" => "required", "value" => "required");
				$node = array("_id" => $field["id"], "type" => "semantic", "props" => array("tag" => "input", "_attrs" => $attrs), "children" => array());
				if (isset($field["options"])) {
					$node["props"]["tag"] = "select";
					$node["props"]["_attrs"] = array(array("name" => "name", "value" => $name));
					foreach ($field["options"] as $id => $text) {
						$node["children"][] = array("_id" => $id, "type" => "semantic", "props" => array("tag" => "option", "text" => $text,
							"_attrs" => array(array("name" => "value", "value" => $text))), "children" => array());
					}
				}
				$children[] = $node;
			}
			return array("type" => "semantic", "props" => array("tag" => "div"), "children" => $children);
		}
		// As the panel writes a widget: asked first, written, settled.
		function test_write($fields, $request = array()) {
			$before = pg_form_widget_before(9, json_encode(test_tree($fields)), false, $request, array());
			if ($before["refusal"] !== null) return $before["refusal"];
			$tree = pg_form_widget_carry_ids(test_tree($fields), $before["tree"]);
			db("UPDATE shared_components SET tree_json = \'" . e(json_encode($tree)) . "\' WHERE id = 9");
			return pg_form_widget_settle(9, 1, $before["opts"]);
		}
		// page => its fields, "*" for a required one, "-" for one not asked any more
		function test_fields() {
			$out = array();
			foreach (db_items("SELECT page_id, name, required, rules FROM form_fields ORDER BY page_id, sort_order, id") as $row) {
				$rules = json_decode((string) $row["rules"], true);
				$out[$row["page_id"]][] = $row["name"] . ($row["required"] ? "*" : "") . (!empty($rules["retired"]) ? "-" : "");
			}
			return array_map(function ($names) { return implode(" ", $names); }, $out);
		}
		function test_answer($name) {
			foreach (db_values("SELECT id FROM form_fields WHERE name = \'$name\'") as $i => $id) db("INSERT INTO form_data (form_id, form_field_id, data) VALUES ($i + 100, $id, \'555\')");
		}
		$name = array("id" => "n1");
		$phone = array("id" => "n2", "required" => true);
		test_write(array("name" => $name, "phone" => $phone), array("session_key" => "other"));
		$writes = array();
	' . $script);
}

function _test_fws_same($expected, $script, $message)
{
	$result = _test_fws_run($script);
	if ($result === null) {
		pg_assert_true(true, 'PHP with SQLite is not here');
		return;
	}
	pg_assert_same($expected, $result, $message);
}

// ── The fields follow the widget on every page ─────────────────────────

function test_fws_a_removed_required_field_is_asked_on_no_page()
{
	_test_fws_same(array(
		array(1 => 'name phone*', 2 => 'name phone*', 3 => 'name phone*', 4 => 'name phone*', 5 => 'name phone*'),
		array(),
		array(1 => 'name', 2 => 'name', 3 => 'name', 4 => 'name', 5 => 'name'),
	), 'echo json_encode(array(test_fields(), test_write(array("name" => $name)), test_fields()));', 'a page of another design, a locked one and one in the Recycle Bin too');
}

function test_fws_a_field_made_optional_and_a_new_one()
{
	_test_fws_same(array_fill(1, 5, 'name phone city*'),
		'test_write(array("name" => $name, "phone" => array("id" => "n2"), "city" => array("id" => "n3", "required" => true))); echo json_encode(test_fields());',
		'the new field has a row to take its answer on every page');
}

function test_fws_a_renamed_field_keeps_its_row()
{
	_test_fws_same(array(true, array_fill(1, 5, 'name mobile*'), array_fill(1, 5, 'name mobile* phone')), '
		$rows = db_values("SELECT id FROM form_fields ORDER BY id");
		test_write(array("name" => $name, "mobile" => $phone));
		$once = array($rows === db_values("SELECT id FROM form_fields ORDER BY id"), test_fields());
		test_write(array("name" => $name, "mobile" => $phone, "phone" => array("id" => "n9")));
		echo json_encode(array_merge($once, array(test_fields())));',
		'the tree was sent without the row ids the server had written');
}

function test_fws_the_page_and_its_form_stay()
{
	_test_fws_same(array(true, true, array(), 'name: ^^name^^ city: ^^city^^'), '
		$pdo->exec("UPDATE custom_form_pages SET administrator_email_body = \'Our own text\', submitter_email_body = \'Thank you\'");
		$forms = db_items("SELECT * FROM custom_form_pages");
		$pages = db_items("SELECT * FROM page");
		test_write(array("name" => $name, "city" => array("id" => "n3")));
		echo json_encode(array($forms === db_items("SELECT * FROM custom_form_pages"), $pages === db_items("SELECT * FROM page"),
			array_values(preg_grep("/^(?:UPDATE|INSERT INTO|DELETE FROM) (?:page|style|custom_form_pages)\b/", $writes)),
			(function () {
				db("UPDATE custom_form_pages SET administrator_email_body = \'name: ^^name^^\' WHERE page_id = 2");
				test_write(array("name" => array("id" => "n1")));
				test_write(array("name" => array("id" => "n1"), "city" => array("id" => "n3")));
				return preg_replace("/\s+/", " ", db_value("SELECT administrator_email_body FROM custom_form_pages WHERE page_id = 2"));
			})()));',
		'a form switched off stays off, no name is given, and only a mail text made from the fields follows them');
}

function test_fws_a_renamed_option_keeps_its_row()
{
	_test_fws_same(array(true, array('Berlin Mitte', 'Berlin')), '
		test_write(array("branch" => array("id" => "n5", "options" => array("o1" => "Berlin"))));
		$pdo->exec("UPDATE form_field_options SET email_address = \'a@example.test\'");
		test_write(array("branch" => array("id" => "n5", "options" => array("o1" => "Berlin Mitte", "o2" => "Berlin"))));
		echo json_encode(array(
			array("Berlin Mitte") === array_values(array_unique(db_values("SELECT value FROM form_field_options WHERE email_address <> \'\'"))),
			db_values("SELECT value FROM form_field_options WHERE page_id = 2 ORDER BY sort_order")));',
		'the address goes with the option, not with the text');
}

function test_fws_the_pages_own_save_after_it_keeps_every_address()
{
	// The editor read the page before the widget was written: its "from" is
	// the text each choice had then, which is another choice's text by now.
	_test_fws_same(array('Berlin' => 'paris@example.test', 'Paris' => 'berlin@example.test', 'Rome' => 'rome@example.test'), '
		test_write(array("branch" => array("id" => "n5", "options" => array("o1" => "Berlin", "o2" => "Paris"))));
		function validate_email_address($text) { return strpos($text, "@") !== false; }
		$pdo->exec("UPDATE form_field_options SET email_address = LOWER(value) || \'@example.test\'");
		test_write(array("branch" => array("id" => "n5", "options" => array("o1" => "Paris", "o2" => "Berlin", "o3" => "Rome"))));
		$entry = function ($value, $from, $was, $mail) {
			return array("field" => "branch", "value" => $value, "label" => $value, "from" => $from === null ? null : array("value" => $from, "label" => $from), "was" => $was, "mail" => $mail);
		};
		pg_cf_reconcile_page_form(1, 1, array("choice_mail" => array(
			$entry("Paris", "Berlin", "berlin@example.test", "berlin@example.test"),
			$entry("Berlin", "Paris", "paris@example.test", "paris@example.test"),
			$entry("Rome", null, "", "rome@example.test"))));
		$out = array();
		foreach (db_items("SELECT value, email_address FROM form_field_options WHERE page_id = 1 ORDER BY value") as $row) $out[$row["value"]] = $row["email_address"];
		echo json_encode($out);', 'swapped choices keep their addresses, a new one gets the address typed for it');
}

// ── The answers ────────────────────────────────────────────────────────

function test_fws_a_field_with_answers_is_asked_about()
{
	$result = _test_fws_run('
		test_answer("phone");
		$writes = array();
		$asked = test_write(array("name" => $name));
		$none = $writes;
		echo json_encode(array("code" => $asked["code"], "text" => json_encode($asked), "writes" => $none, "fields" => test_fields()));');
	if ($result === null) {
		pg_assert_true(true, 'PHP with SQLite is not here');
		return;
	}
	pg_assert_same('form_answers', $result['code']);
	pg_assert_same(array(), $result['writes'], 'the widget is not written before the answer');
	pg_assert_same(array_fill(1, 5, 'name phone*'), $result['fields']);
	foreach (array('page-1' => true, 'page-2' => true, 'page-3' => true, 'page-4' => false, 'page-5' => false) as $page => $named) {
		pg_assert_same($named, strpos($result['text'], $page) !== false, $page . ' in the question');
	}
}

function test_fws_the_word_deletes_or_keeps()
{
	$script = '
		test_answer("phone");
		$ids = db_values("SELECT id FROM form_fields WHERE name = \'phone\'");
		$said = test_write(array("name" => $name), array("%s" => $ids));
		echo json_encode(array(count($said), test_fields(), (int) db_value("SELECT COUNT(*) FROM form_data")));';
	_test_fws_same(array(1, array(1 => 'name', 2 => 'name', 3 => 'name', 4 => 'name phone-', 5 => 'name phone-'), 2),
		sprintf($script, 'form_answers'), 'where the person may not edit, the answers stay although their ids were sent');
	_test_fws_same(array(0, array_fill(1, 5, 'name phone-'), 5), sprintf($script, 'form_answers_keep'), 'kept everywhere, required nowhere');
}

function test_fws_held_fields_are_not_deleted()
{
	_test_fws_same(array(array_fill(1, 5, 'name phone'), array_fill(1, 5, 'name')), '
		db("UPDATE shared_components SET tree_json = \'" . e(json_encode(test_tree(array("name" => $name)))) . "\' WHERE id = 9");
		pg_form_widget_settle(9, 1, array("hold" => true));
		$held = test_fields();
		pg_form_widget_settle(9, 1);
		echo json_encode(array($held, test_fields()));', 'another form source leaves the rows until the tree is saved');
}

// ── A page is settled once ─────────────────────────────────────────────

function test_fws_a_page_the_save_writes_is_settled_once()
{
	_test_fws_same(array(true, array(), array(2, 3, 4, 5)), '
		test_write(array("name" => $name, "branch" => array("id" => "n5", "options" => array("o1" => "Berlin", "o2" => "Paris"))));
		$first = (bool) preg_grep("/^INSERT INTO form_fields/", $writes);
		$writes = array();
		pg_cf_reconcile_page_form(1, 1, array());
		$again = array_values(preg_grep("/form_field|shared_components/", $writes));
		db("UPDATE shared_components SET tree_json = \'" . e(json_encode(test_tree(array("name" => $name)))) . "\' WHERE id = 9");
		pg_form_widget_settle(9, 1, array("skip" => array(1)));
		echo json_encode(array($first, $again, array_values(array_diff(range(1, 5),
			array_map("intval", db_values("SELECT page_id FROM form_fields WHERE name = \'branch\'"))))));',
		'the page\'s own save finds its rows and choices as they are; a skipped page is the caller\'s');
}

function test_fws_another_widget_settles_nothing()
{
	_test_fws_same(array(array(), array(), null), '
		$pdo->exec("UPDATE shared_components SET system_region_config = \'{\"regionType\":\"menu\"}\'");
		$before = pg_form_widget_before(9, "{}", false, array(), array());
		$writes = array();
		echo json_encode(array(pg_form_widget_settle(9, 1), $writes, $before["opts"]));', 'no form widget');
}

// ── Pure parts ─────────────────────────────────────────────────────────

function test_fws_row_ids_are_carried_over()
{
	$node = function ($id, $ids = null) {
		$node = array('_id' => $id, 'type' => 'semantic', 'props' => array('tag' => 'input'));
		if ($ids !== null) {
			$node['props']['_cf'] = array('ids' => $ids);
		}
		return array('type' => 'root', 'children' => array($node));
	};
	pg_assert_same($node('a', array('3' => 7, '4' => 8)), pg_form_widget_carry_ids($node('a', array('3' => 5, '4' => 8)), $node('a', array('3' => 7))), 'the stored id wins');
	pg_assert_same($node('b'), pg_form_widget_carry_ids($node('b'), $node('a', array('3' => 7))), 'another control');
	pg_assert_same($node('a'), pg_form_widget_carry_ids($node('a'), null), 'nothing stored');
}

function test_fws_settings_that_change_the_form()
{
	$was = '{"regionType":"custom_form","form_source":"page"}';
	pg_assert_same(false, pg_form_widget_form_changes($was, '{"regionType":"custom_form","form_source":"page","button":"Send"}'));
	pg_assert_same(true, pg_form_widget_form_changes($was, '{"regionType":"custom_form","form_source":"existing","form_id":4}'));
	pg_assert_same(true, pg_form_widget_form_changes('', $was));
	pg_assert_same(false, pg_form_widget_form_changes('{"form_id":"4"}', '{"form_id":4}'));
}

function test_fws_a_row_that_holds_its_values()
{
	pg_assert_same(true, pg_cf_row_holds(array('name' => 'a', 'required' => '1', 'rules' => null, 'x' => 2), array('name' => 'a', 'required' => 1, 'rules' => null)));
	pg_assert_same(false, pg_cf_row_holds(array('rules' => null), array('rules' => '')), 'NULL is not empty');
	pg_assert_same(false, pg_cf_row_holds(array('name' => 'a'), array('size' => 0)), 'a column that was not read');
}

// ── The doors ──────────────────────────────────────────────────────────

function test_fws_every_door_settles()
{
	foreach (array('includes/panel/shared_component.php' => 2, 'find_and_replace.php' => 1, 'includes/designer_screen.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_form_widget_settle('), $file);
	}
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(2, substr_count($script, '_sdFormMessages(resp);'), 'the editor says what the write did');
	pg_assert_contains("form_answers_keep: _sdFormAnswersKeep,\n                    session_key: _collabKey()", $script, 'and says which editor writes');
}
