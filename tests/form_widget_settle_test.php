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
			"CREATE TABLE page (page_id INT, page_name TEXT, page_title TEXT DEFAULT \'\', page_folder INT, page_style INT, page_tree_json TEXT, page_type TEXT DEFAULT \'standard\')",
			"CREATE TABLE style (style_id INT, style_tree_json TEXT DEFAULT \'\')",
			"CREATE TABLE shared_components (id INT, name TEXT DEFAULT \'\', tree_json TEXT, system_region_config TEXT, updated_at INT DEFAULT 0)",
			"CREATE TABLE custom_form_pages (id INTEGER PRIMARY KEY, page_id INT, form_name TEXT, enabled INT,
				administrator_email_body TEXT DEFAULT \'\', submitter_email_body TEXT DEFAULT \'\', administrator_email_subject TEXT DEFAULT \'\',
				submitter_email_subject TEXT DEFAULT \'\', confirmation_message TEXT DEFAULT \'\', return_message TEXT DEFAULT \'\')",
			"CREATE TABLE log (log_description TEXT)",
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
			if (in_array($sql, array("START TRANSACTION", "COMMIT", "ROLLBACK"), true)) {
				if ($sql === "START TRANSACTION") $pdo->beginTransaction();
				elseif ($pdo->inTransaction()) ($sql === "COMMIT") ? $pdo->commit() : $pdo->rollBack();
				return true;
			}
			$sql = str_replace("UNIX_TIMESTAMP()", (string) time(), $sql);
			if (!preg_match("/^\s*SELECT/i", $sql)) {
				$writes[] = trim(preg_replace("/\s+/", " ", $sql));
				$sql = preg_replace("/^(\s*(?:UPDATE|DELETE).*?)\s+LIMIT 1\s*$/s", "$1", $sql);
			}
			// Of the other tables a deleted or renamed field is looked up in, none has a row.
			if (preg_match_all("/(?:FROM|UPDATE|INTO|JOIN)\s+`?([a-z_]+)/", $sql, $found) && array_diff($found[1], $tables)) $sql = "SELECT 1 WHERE 0";
			$result = $pdo->query($sql);
			if (!empty($GLOBALS["cut_after"]) && preg_match($GLOBALS["cut_after"], ltrim($sql))) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				throw new TestPause("cut");
			}
			return $result;
		}
		function db_q($sql, $values = array()) {
			global $pdo, $writes;
			if ($sql === "ROLLBACK") return db($sql);
			if (strpos($sql, "SHOW") === 0) return false;
			$writes[] = $sql;
			$q = $pdo->prepare($sql); $q->execute($values);
			return $q;
		}
		function db_items($sql) {
			global $pdo;
			if (preg_match("/^SHOW COLUMNS FROM (\w+)$/", $sql, $m)) return array_map(function ($c) {
				return array("Field" => $c["name"], "Type" => $c["type"], "Null" => "YES", "Default" => null, "Extra" => ""); }, $pdo->query("PRAGMA table_info($m[1])")->fetchAll(PDO::FETCH_ASSOC));
			return db($sql)->fetchAll(PDO::FETCH_ASSOC);
		}
		function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
		function db_value($sql) { $value = db($sql)->fetchColumn(); return ($value === false) ? "" : $value; }
		function db_item($sql) { $row = db($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : array(); }
		function test_insert_id() { global $pdo; return $pdo->lastInsertId(); }
		function log_activity($message, $user = "") {
			global $pdo, $log_cut;
			$pdo->prepare("INSERT INTO log (log_description) VALUES (?)")->execute(array($message));
			if (!empty($log_cut)) { $log_cut = false; throw new TestPause("cut"); }
		}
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
				"require_once(PG_FUNCTIONS_DIR . \'/includes/fn/form_number_box.php\');",
				"require_once(PG_FUNCTIONS_DIR . \'/includes/fn/form_widget_settle.php\');",
				"require_once(PG_FUNCTIONS_DIR . \'/includes/fn/form_answers.php\');"), "", test_list_rows_source("includes/fn/" . $file . ".php")));
		}
		require $pg_dir . "/includes/fn/form_field_rename.php";
		require $pg_dir . "/includes/fn/custom_form_kind.php";
		require $pg_dir . "/includes/fn/form_option_names.php";
		require $pg_dir . "/includes/fn/form_date_order.php";

		$designer = file_get_contents($pg_dir . "/includes/fn/designer.php");
		foreach (array("_vt_collect_shared_ids", "pg_shared_component_reach_read", "pg_shared_component_holders") as $fn) {
			preg_match("/^function " . $fn . "\\(.*?^\\}/ms", $designer, $m); eval($m[0]);
		}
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
		// A tree placing these components, and a component or page with it.
		function test_places($ids) {
			return json_encode(array("type" => "semantic", "children" => array_map(function ($id) {
				return array("type" => "shared_ref", "props" => array("sharedId" => $id)); }, $ids)));
		}
		function test_component($id, $tree, $config = "") {
			db("INSERT INTO shared_components (id, tree_json, system_region_config) VALUES ($id, \'" . e($tree) . "\', \'" . e($config) . "\')");
		}
		function test_page($id, $ids) {
			db("DELETE FROM page WHERE page_id = $id");
			db("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES ($id, \'page-$id\', 7, 2, \'" . test_places($ids) . "\')");
			if (!db_value("SELECT id FROM custom_form_pages WHERE page_id = $id")) db("INSERT INTO custom_form_pages (page_id, form_name, enabled) VALUES ($id, \'Form of $id\', 1)");
			pg_cf_reconcile_page_form($id, 1, array("form_name" => "Form of $id"));
		}
		// As the panel writes a component that is no form widget.
		function test_write_component($id, $ids, $request = array()) {
			$before = pg_form_widget_before($id, test_places($ids), false, $request, array());
			if ($before["refusal"] !== null) return $before["refusal"];
			db("UPDATE shared_components SET tree_json = \'" . test_places($ids) . "\' WHERE id = $id");
			return $before["opts"] ? pg_form_widget_settle($id, 1, $before["opts"]) : "nothing to settle";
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

function test_fws_a_widget_inside_a_plain_component()
{
	_test_fws_same(array(
		array(6 => 'name phone*', 7 => 'name phone*'),
		array(6 => 'name', 7 => 'name'),
	), '
		// Pages 6 and 7 place component 20, which holds 21, which holds the widget.
		test_component(21, test_places(array(9)));
		test_component(20, test_places(array(21)));
		foreach (array(6, 7) as $page) test_page($page, array(20));
		$pages = array(6 => 1, 7 => 1);
		$out = array(array_intersect_key(test_fields(), $pages));
		test_write(array("name" => $name));
		$out[] = array_intersect_key(test_fields(), $pages);
		echo json_encode($out);', 'the pages have the form, and follow the widget');
}

function test_fws_a_widget_both_on_the_page_and_in_its_component()
{
	_test_fws_same(array(1, 'name phone*', 'name'), '
		test_component(20, test_places(array(9)));
		test_page(7, array(20, 9));
		$out = array(count(_pg_cf_page_form_widgets(7)), test_fields()[7]);
		test_write(array("name" => $name));
		echo json_encode(array_merge($out, array(test_fields()[7])));', 'read once, each field once');
}

function test_fws_two_widgets_of_which_one_is_nested()
{
	_test_fws_same(array(array(array(8, true), array(9, false)), 'city name phone*', 'city name'), '
		test_component(8, json_encode(test_tree(array("city" => array("id" => "c1")))), json_encode(array("regionType" => "custom_form", "form_source" => "page")));
		test_component(20, test_places(array(8)));
		test_page(7, array(20, 9));
		$out = array(array_map(function ($widget) { return array($widget["id"], $widget["nested"]); }, _pg_cf_page_form_widgets(7)), test_fields()[7]);
		test_write(array("name" => $name));
		echo json_encode(array_merge($out, array(test_fields()[7])));', 'in page order, and one widget\'s change leaves the other\'s field');
}

// Which form was sent is read from the page's stored layout and the
// components it shows (includes/fn/form_widget_parts.php).
function test_fws_the_sent_widget_is_found_on_its_page_only()
{
	_test_fws_same(array(array(8, 'city'), array(9, 'name phone'), array(0, 'city name phone'), array(0, 'city name phone'), array(0, 'city name phone')), '
		require $pg_dir . "/includes/fn/form_widget_parts.php";
		$widget = json_encode(array("regionType" => "custom_form", "form_source" => "page"));
		test_component(8, json_encode(test_tree(array("city" => array("id" => "c1")))), $widget);
		test_component(10, json_encode(test_tree(array("name" => array("id" => "x1")))), $widget);
		test_component(20, test_places(array(8)));
		test_page(7, array(20, 9));
		$sent = function ($key) {
			$sent = pg_form_part_sent(7, $key, db_items("SELECT id, name FROM form_fields WHERE page_id = 7 ORDER BY sort_order"));
			return array($sent["widget"], implode(" ", array_column($sent["fields"], "name")));
		};
		$out = array($sent("8"), $sent("9"), $sent("10"), $sent("20"));
		// The widget was taken off the page while the form stood open.
		db("UPDATE page SET page_tree_json = \'" . test_places(array(20)) . "\' WHERE page_id = 7");
		$out[] = $sent("9");
		echo json_encode($out);', 'inside a component, on the page, of another page, no form, gone');
}

function test_fws_eight_levels_deep_and_no_deeper()
{
	_test_fws_same(array('name phone*', false, 'name'), '
		test_component(21, test_places(array(9)));
		for ($id = 22; $id < 29; $id++) test_component($id, test_places(array($id - 1)));
		test_page(6, array(27));   // 27 to 21, then the widget as the eighth
		test_page(7, array(28));   // the page does not draw the ninth
		$out = array(test_fields()[6], isset(test_fields()[7]));
		test_write(array("name" => $name));
		echo json_encode(array_merge($out, array(test_fields()[6])));', 'as deep as the page draws');
}

function test_fws_components_placing_each_other_end()
{
	_test_fws_same(array('name phone*', 'name'), '
		test_component(20, test_places(array(21)));
		test_component(21, test_places(array(20, 9)));
		test_page(7, array(20));
		$out = array(test_fields()[7]);
		test_write(array("name" => $name));
		echo json_encode(array_merge($out, array(test_fields()[7])));', 'a loop is walked once');
}

function test_fws_a_form_put_into_a_component_and_taken_out()
{
	_test_fws_same(array(
		'nothing to settle',
		'name city',
		array('form_answers', array(7)),
		'name city',
		'city name-',
		'city',
	), '
		test_component(8, json_encode(test_tree(array("city" => array("id" => "c1")))), json_encode(array("regionType" => "custom_form", "form_source" => "page")));
		test_component(30, "{}");
		test_component(20, "{}");
		test_page(7, array(20, 8));
		db("UPDATE shared_components SET tree_json = \'" . e(json_encode(test_tree(array("name" => $name)))) . "\' WHERE id = 9");
		$out = array(test_write_component(20, array(30)));
		test_write_component(20, array(30, 9));
		$out[] = test_fields()[7];
		$id = db_value("SELECT id FROM form_fields WHERE page_id = 7 AND name = \'name\'");
		db("INSERT INTO form_data (form_id, form_field_id, data) VALUES (500, $id, \'Ada\')");
		$asked = test_write_component(20, array(30));
		$out[] = array($asked["code"], $asked["page_ids"]);
		$out[] = test_fields()[7];
		test_write_component(20, array(30), array("form_answers_keep" => $asked["form_answers"]));
		$out[] = test_fields()[7];
		test_write_component(20, array(30, 9));
		test_write_component(20, array(30), array("form_answers" => $asked["form_answers"]));
		$out[] = test_fields()[7];
		echo json_encode($out);', 'the pages get its fields at once, and taking it out asks about the answers');
}

function test_fws_a_nested_form_taken_off_the_page_keeps_its_answers_as_a_direct_one()
{
	_test_fws_same(array(array(), 'name phone*', '1'), '
		test_component(20, test_places(array(9)));
		test_page(7, array(20));
		$id = db_value("SELECT id FROM form_fields WHERE page_id = 7 AND name = \'phone\'");
		db("INSERT INTO form_data (form_id, form_field_id, data) VALUES (500, $id, \'555\')");
		$left = json_decode(test_places(array()), true);
		$out = array(pg_form_answers_page_losses(7, _pg_cf_page_form_widgets(7, $left)));
		db("UPDATE page SET page_tree_json = \'" . test_places(array()) . "\' WHERE page_id = 7");
		pg_cf_reconcile_page_form(7, 1, array());
		echo json_encode(array_merge($out, array(test_fields()[7], (string) db_value("SELECT COUNT(*) FROM form_data WHERE form_field_id = $id"))));',
		'a page left without a form keeps the form and its answers, and nothing is asked');
}

function test_fws_a_component_saved_while_a_page_of_it_is_open_elsewhere()
{
	_test_fws_same(array('nothing asked', array(4 => 'name-', 7 => '')), '
		test_component(20, test_places(array(9)));
		test_component(8, json_encode(test_tree(array("city" => array("id" => "c1")))), json_encode(array("regionType" => "custom_form", "form_source" => "page")));
		test_write(array("name" => $name), array("session_key" => "other"));
		db("DELETE FROM form_fields WHERE page_id = 4");
		test_page(4, array(20, 8));
		test_page(7, array(20, 8));
		$id = db_value("SELECT id FROM form_fields WHERE page_id = 4 AND name = \'name\'");
		db("INSERT INTO form_data (form_id, form_field_id, data) VALUES (500, $id, \'Ada\')");
		$said = test_write_component(20, array());
		$fields = array();
		foreach (array(4, 7) as $page) $fields[$page] = trim(str_replace("city", "", test_fields()[$page]));
		echo json_encode(array(isset($said["code"]) ? "asked" : "nothing asked", $fields));', 'the page open elsewhere follows, and its answers stay');
}

function test_fws_a_component_saved_while_one_of_its_pages_is_a_draft()
{
	_test_fws_same(array(
		array(6 => 'name phone*', 7 => 'name phone*', 8 => 'city'),
		array(6 => 'name phone* city', 7 => 'name phone* city', 8 => 'city'),
		array('form_answers', array(6)),
	), '
		// 7 is on the site, 6 its new version in the drafts folder; 8 is the
		// new version of a page, with the component taken off it.
		$city = json_encode(array("regionType" => "custom_form", "form_source" => "page"));
		test_component(8, json_encode(test_tree(array("city" => array("id" => "c1")))), $city);
		test_component(20, test_places(array(9)));
		foreach (array(6 => array(20), 7 => array(20), 8 => array(8)) as $page => $ids) test_page($page, $ids);
		db("UPDATE page SET page_folder = 80 WHERE page_id IN (6, 8)");
		$pages = array(6 => 1, 7 => 1, 8 => 1);
		$out = array(array_intersect_key(test_fields(), $pages));
		test_write_component(20, array(9, 8));
		$out[] = array_intersect_key(test_fields(), $pages);
		$id = db_value("SELECT id FROM form_fields WHERE page_id = 6 AND name = \'city\'");
		db("INSERT INTO form_data (form_id, form_field_id, data) VALUES (500, $id, \'Paris\')");
		$asked = test_write_component(20, array(9));
		$out[] = array($asked["code"], $asked["page_ids"]);
		echo json_encode($out);', 'the draft follows as the page on the site does, and its answers are asked about');
}

function test_fws_a_nested_form_is_not_a_form_of_the_page_alone()
{
	_test_fws_same(array(array(), array(9), array(8)), '
		test_component(8, json_encode(test_tree(array("city" => array("id" => "c1")))), json_encode(array("regionType" => "custom_form", "form_source" => "page")));
		test_component(20, test_places(array(9)));
		$out = array();
		foreach (array(array(20), array(20, 9), array(20, 8)) as $ids) {
			test_page(7, $ids);
			$out[] = array_column(_pg_cf_page_direct_forms(7), "id");
		}
		echo json_encode($out);', 'a copy of the page keeps sharing it, and it opens the page\'s form to nobody new');
}

function test_fws_the_two_other_searches_find_a_nested_form()
{
	_test_fws_same(array(array(1, 2, 3, 4, 5, 7), true, false), '
		foreach (array("form_binding_fill", "form_number_box") as $file) {
			$source = file_get_contents($pg_dir . "/includes/fn/" . $file . ".php");
			$fn = ($file === "form_binding_fill") ? "pg_form_binding_pages" : "pg_form_number_box_broken";
			preg_match("/^function " . $fn . "\\(.*?^\\}/ms", $source, $m); eval($m[0]);
		}
		test_component(8, "{cut", json_encode(array("regionType" => "custom_form", "form_source" => "page")));
		test_component(20, test_places(array(9)));
		test_component(21, test_places(array(8)));
		test_page(7, array(20));
		$pages = pg_form_binding_pages(array(9));
		sort($pages);
		echo json_encode(array($pages, pg_form_number_box_broken(test_places(array(21))), pg_form_number_box_broken(test_places(array(20)))));',
		'the repair of a lost connection, and a design that cannot be read');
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

// ── What the update completes ──────────────────────────────────────────

// Runs $script with test_step(): the update's step as an update runs it, the
// runner's helpers replaced. It gives what it wrote, said and kept.
function _test_fws_update($script)
{
	return _test_fws_run('
		$said = array(); $kept = ""; $slice = 1000; $walked = 0;
		class TestPause extends Exception { }
		function install_place($name) { global $kept; return $kept; }
		function install_place_keep($name, $value) { global $kept; $kept = $value; }
		function install_table_exists($table) { return true; }
		function install_pass_seconds() { return 0; }
		function install_slice_spent($since) { global $slice, $walked; return ++$walked >= $slice; }
		function install_pause($text) { throw new TestPause($text); }
		function install_note($text, $kind = "note") { global $said; $said[] = array($kind, $text); }
		foreach (array("ran", "skipped") as $kind) eval("function install_$kind(\$text) { global \$said; \$said[] = array(\"$kind\", \$text); }");
		function install_undone($step, $text) { global $said; $said[] = array("undone", $text); }
		preg_match("/^function upgrade_2026_11_0_form_widget_fields\\(.*?^\\}/ms", file_get_contents($pg_dir . "/includes/migrations/2026.11.0.php"), $m);
		$step = str_replace("require_once(PG_FUNCTIONS_DIR . \'/includes/fn/form_widget_settle.php\');", "", $m[0]); eval($step);
		preg_match("/^function pg_form_number_box_broken\\(.*?^\\}/ms", file_get_contents($pg_dir . "/includes/fn/form_number_box.php"), $m); eval($m[0]);
		function test_step($from_the_start = true) {
			global $said, $writes, $kept, $walked;
			$said = $writes = array(); $walked = 0;
			if ($from_the_start) $kept = "";
			try { upgrade_2026_11_0_form_widget_fields(); } catch (TestPause $pause) { $said[] = array("pause", $pause->getMessage()); }
			return array("writes" => $writes, "said" => $said, "fields" => test_fields());
		}
		// The widget written as before: no page is settled.
		function test_stale($fields, $id = 9) {
			$tree = pg_form_widget_carry_ids(test_tree($fields), json_decode((string) db_value("SELECT tree_json FROM shared_components WHERE id = $id"), true));
			db("UPDATE shared_components SET tree_json = \'" . e(json_encode($tree)) . "\' WHERE id = $id");
		}
		$city = array("id" => "n3", "required" => true);
	' . $script);
}

function _test_fws_update_same($expected, $script, $message)
{
	$got = _test_fws_update($script);
	if ($got === null) {
		pg_assert_true(true, 'PHP with SQLite is not here');
		return;
	}
	pg_assert_same($expected, $got, $message);
}

function test_fws_update_makes_the_form_of_a_nested_widget()
{
	_test_fws_update_same(array('name phone*', 'page-7', array(array('ran', 'Forms completed: 1. Fields no longer required: 0.'),
		array('note', 'Forms that now keep answers lost before: 1 (page-7); form fields no longer required, as no page shows them: 0.'),
		array('do', 'Check in the settings of each new form whom its notice e-mail goes to: 1 (page-7).')), array(), 'skipped'), '
		test_component(20, test_places(array(9)));
		db("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES (7, \'page-7\', 7, 2, \'" . test_places(array(20)) . "\')");
		$first = test_step();
		$again = test_step();
		echo json_encode(array($first["fields"][7], db_value("SELECT form_name FROM custom_form_pages WHERE page_id = 7"), $first["said"], $again["writes"], $again["said"][0][0]));',
		'the rows are made, the second run writes nothing');
}

function test_fws_update_completes_a_page_left_behind()
{
	_test_fws_update_same(array(
		array(1 => 'name phone city*', 2 => 'name phone city*', 3 => 'name phone city*', 4 => 'name phone city*', 5 => 'name phone*'),
		array('ran', 'note'), 0, 5, '1 of 1', 'name: ^^name^^ city: ^^city^^', array(),
	), '
		test_answer("phone");
		test_stale(array("name" => $name, "city" => $city));
		$first = test_step();
		$id = db_value("SELECT id FROM form_fields WHERE page_id = 1 AND name = \'city\'");
		$tree = db_value("SELECT tree_json FROM shared_components WHERE id = 9");
		$again = test_step();
		echo json_encode(array($first["fields"], array_column($first["said"], 0), count(preg_grep("/DELETE/", $first["writes"])), (int) db_value("SELECT COUNT(*) FROM form_data"),
			(strpos($tree, "\"1\":" . $id) !== false) . " of 1", trim(preg_replace("/\s+/", " ", db_value("SELECT submitter_email_body FROM custom_form_pages WHERE page_id = 1"))), $again["writes"]));',
		'the missing field is made, the one gone is not required, its answers stay; the page in the bin is left alone');
}

function test_fws_update_touches_no_field_that_is_there()
{
	_test_fws_update_same(array('name phone*', array(), 'full name phone*'), '
		test_stale(array("full name" => $name, "phone" => $phone));
		$first = test_step();
		pg_form_widget_settle(9, 1);
		echo json_encode(array($first["fields"][1], $first["writes"], test_fields()[1]));', 'a renamed field waits for the next save, which finds its row');
}

function test_fws_update_keeps_required_what_is_drawn_elsewhere()
{
	_test_fws_update_same(array('name phone*', 'name phone', 'name phone*', 'name phone*'), '
		test_stale(array("name" => $name));
		// The form of page 1 on page 7, the classic layout beside it on page 3.
		test_component(30, json_encode(test_tree(array("Phone" => $phone))), json_encode(array("regionType" => "custom_form", "form_source" => "existing", "form_id" => "1")));
		db("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES (7, \'page-7\', 7, 2, \'" . test_places(array(30)) . "\')");
		db("UPDATE page SET page_type = \'custom form\' WHERE page_id = 3");
		// A second form widget on page 4 that cannot be read.
		test_component(8, "{cut", json_encode(array("regionType" => "custom_form", "form_source" => "page")));
		db("UPDATE page SET page_tree_json = \'" . test_places(array(9, 8)) . "\' WHERE page_id = 4");
		$fields = test_step()["fields"];
		echo json_encode(array_values(array_slice($fields, 0, 4)));', 'a field somebody draws, or may draw, stays required');
}

function test_fws_update_drops_a_rule_that_asks_for_an_undrawn_field()
{
	_test_fws_update_same(array(0, array('kind'), array()), '
		db("UPDATE form_fields SET required = 0, rules = \'{\"required_when\":{\"field\":\"name\",\"answers\":[\"a\"]},\"kind\":{\"is\":\"video\"}}\' WHERE name = \'phone\'");
		test_stale(array("name" => $name));
		test_step();
		$row = db_item("SELECT required, rules FROM form_fields WHERE page_id = 1 AND name = \'phone\'");
		echo json_encode(array((int) $row["required"], array_keys(json_decode($row["rules"], true)), test_step()["writes"]));', 'required for some answers of another field counts as required');
}

function test_fws_update_goes_on_where_it_stopped()
{
	_test_fws_update_same(array('pause', 2, 2, 'note', 'Forms that now keep answers lost before: 4 (page-1, page-2, page-3, page-4); form fields no longer required, as no page shows them: 0.', 'done', array()), '
		test_stale(array("name" => $name, "phone" => $phone, "city" => $city));
		$slice = 2;
		$first = test_step();
		$left = count(json_decode($kept, true)["left"]);
		$slice = 1000;
		$second = test_step(false);
		echo json_encode(array($first["said"][0][0], $left, count(preg_grep("/^INSERT INTO form_fields/", $second["writes"])), $second["said"][1][0], $second["said"][1][1], $kept, test_step(false)["writes"]));',
		'the note tells the pages of both passes');
}

// Sixty pages with a nested form widget, p-100 to p-159, and what the log says.
function _test_fws_update_many($script)
{
	return '
		test_component(20, test_places(array(9)));
		for ($i = 100; $i < 160; $i++) db("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES ($i, \'p-$i\', 7, 2, \'" . test_places(array(20)) . "\')");
		function test_logged() {
			$lines = db_values("SELECT log_description FROM log");
			preg_match_all("/p-\d+/", implode(" ", $lines), $names);
			sort($names[0]);
			return array(count($lines), $names[0] === array_map(function ($i) { return "p-$i"; }, range(100, 159)));
		}' . $script;
}

function test_fws_update_logs_every_page_whose_form_it_made()
{
	_test_fws_update_same(array(array(2, true), 'do',
		'Check in the settings of each new form whom its notice e-mail goes to: 60 (p-100, p-101, p-102, p-103, p-104 and 55 more). The whole list is in the Site Log.',
		array(2, true), array(2, true)), _test_fws_update_many('
		$said = test_step()["said"];
		$note = end($said);
		$first = test_logged();
		test_step(false);
		$again = test_logged();
		test_step();
		echo json_encode(array($first, $note[0], $note[1], $again, test_logged()));'),
		'in two lines, and a second run adds none');
}

function test_fws_update_logs_a_page_once_when_a_pass_stops()
{
	_test_fws_update_same(array(array(0, false), array(1, false), array(2, true), 'done'), _test_fws_update_many('
		$slice = 40;
		test_step();
		$paused = test_logged();
		$slice = 1000;
		$log_cut = true;
		test_step(false);
		$cut = test_logged();
		test_step(false);
		echo json_encode(array($paused, $cut, test_logged(), $kept));'),
		'after its thirty seconds, and between two lines of the log');
}

function test_fws_update_remembers_a_form_made_before_a_cut()
{
	_test_fws_update_same(array(array(100), 59), _test_fws_update_many('
		$states = array();
		function test_keep($name, $value) { global $states; $states[] = json_decode($value, true); }
		eval(str_replace(array("upgrade_2026_11_0_form_widget_fields(", "install_place_keep("), array("test_step_kept(", "test_keep("), $step));
		test_step_kept();
		echo json_encode(array($states[0]["new"], count($states[0]["left"])));'), 'kept with the form, not a hundred pages later');
}

// The update cut after the field of a page is made, before its e-mail names it,
// and cut after the form of a page is made: each page is written whole or not
// at all, so the next pass finds it as it was.
function test_fws_update_cut_within_a_page_completes_it()
{
	_test_fws_update_same(array('name: ^^name^^ phone: ^^phone^^ city: ^^city^^', 'name phone* city*', 'page-7', true), '
		test_stale(array("name" => $name, "phone" => $phone, "city" => $city));
		test_component(20, test_places(array(9)));
		db("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES (7, \'page-7\', 7, 2, \'" . test_places(array(20)) . "\')");
		$cut_after = "/^INSERT INTO form_fields/";
		test_step();
		$cut_after = "/^INSERT INTO custom_form_pages/";
		test_step(false);
		$cut_after = "";
		$said = test_step(false)["said"];
		$note = end($said);
		echo json_encode(array(
			trim(preg_replace("/\s+/", " ", db_value("SELECT administrator_email_body FROM custom_form_pages WHERE page_id = 1"))),
			test_fields()[7], db_value("SELECT page_name FROM page WHERE page_id = 7 AND (SELECT COUNT(*) FROM log WHERE log_description LIKE \'%page-7%\') = 1"),
			strpos($note[1], "page-7") !== false));',
		'the e-mail names the new field, the new form is in the log and the note');
}

function test_fws_update_says_when_it_could_not()
{
	_test_fws_update_same(array(array('undone'), array(), ''), '
		eval(str_replace(array("upgrade_2026_11_0_form_widget_fields(", "pg_multi_page_design_ready()"), array("test_step_lacking(", "false"), $step));
		$said = $writes = array();
		test_step_lacking();
		echo json_encode(array(array_column($said, 0), $writes, $kept));', 'it runs again with the next update');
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

function test_fws_a_renamed_group_with_a_new_first_choice_keeps_its_row()
{
	$radio = function ($id, $name, $value, $ids) {
		return array('_id' => $id, 'type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
			array('name' => 'type', 'value' => 'radio'), array('name' => 'name', 'value' => $name), array('name' => 'value', 'value' => $value)))
			+ ($ids ? array('_cf' => array('ids' => $ids)) : array()), 'children' => array());
	};
	$tree = function ($controls) { return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => $controls); };

	$group = _pg_cf_controls($tree(array($radio('a', 'subject', 'New', array()), $radio('b', 'subject', 'Sales', array('3' => 41)))), 3);
	pg_assert_same(41, $group['subject']['id'], 'the row its other choices name');
	$group = _pg_cf_controls($tree(array($radio('a', 'subject', 'New', array()), $radio('b', 'subject', 'Sales', array('3' => 41)), $radio('c', 'topic', 'Old', array('3' => 41)))), 3);
	pg_assert_same(array(0, 41), array($group['subject']['id'], $group['topic']['id']), 'not the row of a question that is still there');
}

// ── A name taken by another question ───────────────────────────────────

function test_fws_a_question_renamed_to_the_name_of_one_taken_off()
{
	_test_fws_same(array(
		array_fill(1, 5, 'phone* phone_2-'),
		array(true, true),
		array_fill(1, 5, 'name* phone_2-'),
	), '
		test_answer("phone");
		$asked = db_values("SELECT id FROM form_fields WHERE name = \'name\' ORDER BY id");
		$off = db_values("SELECT id FROM form_fields WHERE name = \'phone\' ORDER BY id");
		$all = array("session_key" => "other", "form_answers_keep" => $off);
		$first = array("id" => "n1", "required" => true);
		test_write(array("name" => $first), $all);
		test_write(array("phone" => $first), $all);
		$out = array(test_fields());
		$tree = json_decode(db_value("SELECT tree_json FROM shared_components WHERE id = 9"), true);
		$out[] = array(array_map("strval", array_values($tree["children"][0]["props"]["_cf"]["ids"])) === array_map("strval", $asked),
			$off === db_values("SELECT form_field_id FROM form_data ORDER BY form_field_id"));
		test_write(array("name" => $first), $all);
		$out[] = test_fields();
		echo json_encode($out);', 'each keeps its own row and answers: no form has two fields of one name');
}

function test_fws_the_mails_of_two_questions_that_swap_their_names()
{
	_test_fws_same(array(
		array('name: ^^phone^^ phone: ^^name^^', 'Of ^^phone^^, ^^name^^', '^^phone^^'),
		array('name: ^^mobile^^ phone: ^^name^^ phone: ^^phone^^', 'Of ^^mobile^^, ^^name^^', '^^mobile^^'),
	), '
		// Labels stay what they were: the controls carry them.
		$write = function ($names) {
			$tree = test_tree(array_combine($names, array_slice(array(array("id" => "n1"), array("id" => "n2"), array("id" => "n3")), 0, count($names))));
			foreach (array("name", "phone", "phone") as $i => $label) if (isset($tree["children"][$i])) $tree["children"][$i]["props"]["_cf"] = array("label" => $label);
			$before = pg_form_widget_before(9, json_encode($tree), false, array("session_key" => "other"), array());
			db("UPDATE shared_components SET tree_json = \'" . e(json_encode(pg_form_widget_carry_ids($tree, $before["tree"]))) . "\' WHERE id = 9");
			pg_form_widget_settle(9, 1, $before["opts"]);
			$row = db_item("SELECT * FROM custom_form_pages WHERE page_id = 1");
			return array(preg_replace("/\s+/", " ", $row["administrator_email_body"]), $row["submitter_email_body"], $row["administrator_email_subject"]);
		};
		$write(array("name", "phone"));
		db("UPDATE custom_form_pages SET submitter_email_body = \'Of ^^name^^, ^^phone^^\', administrator_email_subject = \'^^name^^\'");
		$out = array($write(array("phone", "name")));
		$out[] = $write(array("mobile", "name", "phone"));
		echo json_encode($out);', 'the list made from the fields is not renamed a second time, a text of the operator once');
}

function test_fws_a_free_name_is_not_taken_twice()
{
	pg_assert_same('phone_2', pg_form_answers_free_name('phone', array('phone' => true)));
	pg_assert_same('Phone_3', pg_form_answers_free_name('Phone', array('phone' => true, 'phone_2' => true)), 'in small letters');
	pg_assert_same(100, mb_strlen(pg_form_answers_free_name(str_repeat('ş', 100), array(str_repeat('ş', 100) => true))), 'within the column');
}

// ── A page written by a door that writes no form itself ───────────────

function test_fws_a_page_that_gets_its_form_back()
{
	_test_fws_same(array('city* name phone', '555'), '
		// Page 2 shows the form no more, and the form changes meanwhile.
		test_answer("phone");
		$places = db_value("SELECT page_tree_json FROM page WHERE page_id = 2");
		db("UPDATE page SET page_tree_json = \'{}\' WHERE page_id = 2");
		test_write(array("city" => array("id" => "n3", "required" => true)), array("session_key" => "other", "form_answers_keep" => db_values("SELECT id FROM form_fields WHERE name = \'phone\'")));
		db("UPDATE page SET page_tree_json = \'" . e($places) . "\' WHERE page_id = 2");
		pg_form_page_settle(2, 1);
		$fields = explode(" ", test_fields()[2]);
		sort($fields);
		echo json_encode(array(implode(" ", $fields), db_value("SELECT data FROM form_data WHERE form_field_id = (SELECT id FROM form_fields WHERE page_id = 2 AND name = \'phone\')")));',
		'the new field takes answers, what is drawn no more is not required, and no field is deleted');
}

function test_fws_a_page_that_gets_a_form_for_the_first_time()
{
	_test_fws_same(array('name phone*', '1', false), '
		db("UPDATE page SET page_tree_json = \'" . e($places) . "\' WHERE page_id = 6");
		pg_form_page_settle(6, 1);
		$out = array(test_fields()[6], (string) db_value("SELECT COUNT(*) FROM custom_form_pages WHERE page_id = 6"));
		db("INSERT INTO page (page_id, page_name, page_folder, page_style, page_tree_json) VALUES (7, \'page-7\', 7, 1, \'{}\')");
		pg_form_page_settle(7, 1);
		echo json_encode(array_merge($out, array((bool) db_value("SELECT COUNT(*) FROM custom_form_pages WHERE page_id = 7"))));', 'a page without a form gets none');
}

function test_fws_every_writer_of_a_page_settles_its_form()
{
	foreach (array(
		'includes/designer_ai.php' => 'pg_design_ai_write_page',
		'includes/fn/page_revisions.php' => 'pg_page_rewrite',
		'includes/api/resources/design.php' => 'api_design_pages_create',
		'includes/fn/collection_pages.php' => 'pg_coll_pages_make',
		'includes/import/write_page.php' => 'pg_import_write_page',
		'includes/fn/feature_pages.php' => 'pg_feature_pages_write',
	) as $file => $function) {
		preg_match('/^function ' . $function . '\(.*?^\}/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $body);
		pg_assert_true(!empty($body[0]) && (strpos($body[0], 'pg_form_page_settle(') > strpos($body[0], 'pg_designer_save_page(')), $function);
	}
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
