<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what the card of a menu item, a short link or a folder an assistant
 * proposes tells the person, over the product's own code from the proposal
 * to the write (tests/helpers/change_form_reply_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** What a script returns over a site with a menu, a short link and folders; null where SQLite is missing. */
function _workspace_ai_content_cards_run($script)
{
	$before = 'db::$con = true;
		$GLOBALS["has"] = array_merge($GLOBALS["has"], array("ws_channels", "ws_messages", "ws_tasks", "ws_inbox", "ws_event_people"));
		foreach (array(
			"ALTER TABLE ws_profiles ADD COLUMN excluded INTEGER DEFAULT 0",
			"ALTER TABLE folder ADD COLUMN folder_name TEXT DEFAULT \'\'",
			"ALTER TABLE folder ADD COLUMN folder_level INTEGER DEFAULT 0",
			"UPDATE folder SET folder_name = CASE folder_id WHEN 1 THEN \'Home\' ELSE \'Staff only\' END",
			"INSERT INTO page (page_id, page_name, page_folder, page_type) VALUES (8, \'about\', 1, \'standard\'), (9, \'salaries\', 2, \'standard\')",
			"CREATE TABLE menus (id INTEGER PRIMARY KEY, name TEXT, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)",
			"INSERT INTO menus (id, name) VALUES (3, \'Main\')",
			"CREATE TABLE menu_items (id INTEGER PRIMARY KEY, menu_id INTEGER, parent_id INTEGER, name TEXT, sort_order INTEGER, link_page_id INTEGER DEFAULT 0, link_url TEXT DEFAULT \'\', link_target TEXT DEFAULT \'Same Window\', security INTEGER DEFAULT 0, class TEXT DEFAULT \'\', created_user_id INTEGER, created_timestamp INTEGER, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)",
			"INSERT INTO menu_items (id, menu_id, parent_id, name, sort_order, link_page_id, link_url) VALUES (20, 3, 0, \'Company\', 1, 7, \'\'), (21, 3, 20, \'Team\', 1, 0, \'/team\'), (22, 3, 21, \'Founders\', 1, 8, \'\'), (23, 3, 0, \'Blog\', 2, 0, \'https://blog.example.com/\')",
			"CREATE TABLE short_links (id INTEGER PRIMARY KEY, name TEXT, destination_type TEXT, page_id INTEGER DEFAULT 0, product_group_id INTEGER DEFAULT 0, product_id INTEGER DEFAULT 0, url TEXT DEFAULT \'\', file_id INTEGER DEFAULT 0, tracking_code TEXT DEFAULT \'\', last_modified_user_id INTEGER, last_modified_timestamp INTEGER)",
			"INSERT INTO short_links (id, name, destination_type, page_id) VALUES (40, \'spring\', \'page\', 7)",
		) as $sql) { t_db($sql); }
		$propose = function ($type, $action, $id, $fields, $asker = 1) {
			$checked = ws_changes_input(array(array("type" => $type, "action" => $action, "id" => $id, "fields" => $fields)), $asker, 3);
			if (!$checked["ok"]) { return $checked["error"]; }
			ws_changes_store(array("id" => 1, "channel_id" => 3, "requested_by" => $asker), 9, $checked["rows"]);
			return (int) t_value("SELECT MAX(id) FROM ws_ai_changes");
		};
		$rows = function ($id, $person = 1) {
			if (!is_int($id)) { return $id; }
			$out = array();
			foreach (cards($person)[$id]["fields"] as $row) { $out[$row["name"]] = array($row["from"], $row["to"]); }
			return $out;
		};
		';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($before . $script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 900));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

function test_workspace_ai_content_cards_what_a_field_points_at_is_named()
{
	$out = _workspace_ai_content_cards_run('
		$out = array(
			"new"    => $rows($propose("menu_item", "create", 0, array("menu_id" => 3, "parent_id" => 20, "name" => "Contact", "page_id" => 8))),
			"moved"  => $rows($propose("menu_item", "update", 22, array("parent_id" => 20, "page_id" => 7))),
			"gone"   => $rows($propose("menu_item", "delete", 22, array())),
			"link"   => $rows($propose("short_link", "update", 40, array("page_id" => 8))),
			"folder" => $rows($propose("folder", "create", 0, array("name" => "Photos", "parent_id" => 1))),
		);
		$top = $propose("menu_item", "update", 21, array("parent_id" => 0));
		$out["top"] = $rows($top);
		press($top);
		$out["told"] = end($GLOBALS["told"]);
		return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('menu_id' => array('', 'Main'), 'parent_id' => array('', 'Company'), 'name' => array('', 'Contact'), 'page_id' => array('', 'about')), $out['new']);
	pg_assert_same(array('parent_id' => array('Team', 'Company'), 'page_id' => array('about', 'repair')), array_intersect_key($out['moved'], array('parent_id' => 1, 'page_id' => 1)));
	pg_assert_same(array('Team', ''), $out['gone']['parent_id'], 'an item deleted, by the item it stood under');
	pg_assert_same(array('about', ''), $out['gone']['page_id']);
	pg_assert_same(array('repair', 'about'), $out['link']['page_id']);
	pg_assert_same(array('', 'Home'), $out['folder']['parent_id']);
	pg_assert_same(array('Company', lang('None')), $out['top']['parent_id'], 'to the top of the menu');
	pg_assert_contains('“Company” → “' . lang('None') . '”', $out['told'], 'and so does the line under the applied change');
}

function test_workspace_ai_content_cards_a_name_the_reader_may_not_see_stays_a_number()
{
	$page = array('page:9' => array('known' => false, 'label' => 'Page'), 'page:8' => array('known' => true, 'label' => 'about'));

	pg_assert_same('<#page:9>', ws_change_point_tag('short_link', 'page_id', 9));
	pg_assert_same(null, ws_change_point_show(array('id' => 5, 'role' => 3), 'page', 9, $page));

	$out = _workspace_ai_content_cards_run('
		$new = $propose("folder", "create", 0, array("name" => "Photos", "parent_id" => 2));
		$show = function ($person, $point, $id) { return ws_change_point_show(ws_change_viewer_for_id($person), $point, $id, array())["to"] ?? null; };
		t_db("CREATE TABLE users_menus_xref (user_id INTEGER, menu_id INTEGER)");
		return array($show(1, "folder", 2), $show(9, "folder", 2), $show(4, "folder", 2), $show(1, "menu_item", 20), $show(4, "menu_item", 20), $show(4, "menu", 3));');

	if ($out !== null) {
		pg_assert_same(array('Staff only', 'Staff only', null, 'Company', null, null), $out);
	}
}
