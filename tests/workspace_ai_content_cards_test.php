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
		$GLOBALS["has"] = array_merge($GLOBALS["has"], array("ws_channels", "ws_messages", "ws_tasks", "ws_inbox", "ws_event_people", "ws_ai_changes.applied_by_kind", "ws_ai_changes.undone_at"));
		foreach (array(
			"ALTER TABLE ws_ai_changes ADD COLUMN undone_by INTEGER DEFAULT 0",
			"ALTER TABLE ws_ai_changes ADD COLUMN undone_at INTEGER DEFAULT 0",
			"ALTER TABLE ws_profiles ADD COLUMN excluded INTEGER DEFAULT 0",
			"ALTER TABLE folder ADD COLUMN folder_name TEXT DEFAULT \'\'",
			"ALTER TABLE folder ADD COLUMN folder_level INTEGER DEFAULT 0",
			"UPDATE folder SET folder_name = CASE folder_id WHEN 1 THEN \'Home\' ELSE \'Staff only\' END",
			"INSERT INTO page (page_id, page_name, page_folder, page_type) VALUES (8, \'about\', 1, \'standard\'), (9, \'salaries\', 2, \'standard\')",
			"CREATE TABLE menus (id INTEGER PRIMARY KEY, name TEXT, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)",
			"INSERT INTO menus (id, name) VALUES (3, \'Main\')",
			"CREATE TABLE menu_items (id INTEGER PRIMARY KEY, menu_id INTEGER, parent_id INTEGER, name TEXT, sort_order INTEGER, link_page_id INTEGER DEFAULT 0, link_url TEXT DEFAULT \'\', link_target TEXT DEFAULT \'Same Window\', security INTEGER DEFAULT 0, class TEXT DEFAULT \'\', created_user_id INTEGER, created_timestamp INTEGER, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)",
			"INSERT INTO menu_items (id, menu_id, parent_id, name, sort_order, link_page_id, link_url) VALUES (20, 3, 0, \'Company\', 1, 7, \'\'), (21, 3, 20, \'Team\', 1, 0, \'/team\'), (22, 3, 21, \'Founders\', 1, 8, \'\'), (23, 3, 0, \'Blog\', 2, 0, \'https://blog.example.com/\')",
			"CREATE TABLE short_links (id INTEGER PRIMARY KEY, name TEXT, destination_type TEXT, page_id INTEGER DEFAULT 0, product_group_id INTEGER DEFAULT 0, product_id INTEGER DEFAULT 0, url TEXT DEFAULT \'\', file_id INTEGER DEFAULT 0, tracking_code TEXT DEFAULT \'\', created_user_id INTEGER, created_timestamp INTEGER, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)",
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
	// Before PHP 8 escapeshellarg() drops letters the C locale does not know.
	$locale = setlocale(LC_CTYPE, 0);
	setlocale(LC_CTYPE, 'C.UTF-8');
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($before . $script) . ' 2>&1');
	setlocale(LC_CTYPE, $locale);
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

function test_workspace_ai_content_cards_the_link_a_menu_item_loses_is_shown_and_comes_back()
{
	$out = _workspace_ai_content_cards_run('
		$item = function ($id) { $row = t_item("SELECT link_page_id, link_url FROM menu_items WHERE id = " . (int) $id); return array((int) $row["link_page_id"], $row["link_url"]); };
		$out = array();
		foreach (array("page" => array(20, array("url" => "/company")), "url" => array(23, array("page_id" => 8)), "short" => array(22, array("url" => "www.example.com"))) as $case => $change) {
			$id = $propose("menu_item", "update", $change[0], $change[1]);
			$out[$case] = array($rows($id), press($id, 1, true), $item($change[0]));
			t_db("UPDATE ws_ai_changes SET applied_by_kind = \'app\' WHERE id = " . (int) $id);
			$undone = ws_agent_change_undo(ws_change_viewer_for_id(1), $id);
			$out[$case][] = $undone["ok"] ? $item($change[0]) : $undone["error"];
		}
		return $out;');

	if ($out === null) {
		return;
	}

	$none = lang('(empty)');
	pg_assert_same(array('url' => array($none, '/company'), 'page_id' => array('repair', lang('None'))), $out['page'][0], 'the page the address takes the place of');
	pg_assert_same(array(0, '/company'), $out['page'][2]);
	pg_assert_same(array(7, ''), $out['page'][3], 'Undo brings the page back');
	pg_assert_same(array('page_id' => array(lang('None'), 'about'), 'url' => array('https://blog.example.com/', $none)), $out['url'][0]);
	pg_assert_same(array(0, 'https://blog.example.com/'), $out['url'][3], 'and the address');
	pg_assert_same(array($none, 'https://www.example.com'), $out['short'][0]['url'], 'an address is shown as it is stored');
	pg_assert_same(array(8, ''), $out['short'][3]);
}

function test_workspace_ai_content_cards_an_address_too_long_is_refused_not_cut()
{
	$out = _workspace_ai_content_cards_run('
		$long = "https://shop.example.com/" . str_repeat("kampanya-", 30);
		return array(
			$propose("menu_item", "update", 23, array("url" => $long)),
			$propose("short_link", "create", 0, array("name" => "sale", "destination_type" => "url", "url" => $long)),
			$propose("folder", "create", 0, array("name" => str_repeat("ğ", 101), "parent_id" => 1)),
			is_int($propose("folder", "create", 0, array("name" => str_repeat("ğ", 100), "parent_id" => 1))),
		);');

	if ($out !== null) {
		foreach (array(array('url', 255), array('url', 255), array('name', 100)) as $index => $case) {
			pg_assert_contains((string) $case[1], (string) $out[$index], 'refused with the limit');
			pg_assert_contains($case[0], (string) $out[$index]);
		}

		pg_assert_same(true, $out[3], 'as long as the column is taken');
	}

	$types = ws_change_types();

	foreach (array('campaign' => array('subject', 'from_name', 'from_email', 'reply_to'), 'contact_group' => array('name'), 'glossary_term' => array('term', 'translation'), 'page' => array('canonical_url')) as $type => $names) {
		foreach ($names as $name) {
			$field = $types[$type]['fields'][$name] ?? ($types[$type]['create'][$name] ?? null);

			if ($field !== null) {
				pg_assert_same(null, ws_change_value($field, str_repeat('a', (int) $field[1] + 1)), $type . '.' . $name);
			}
		}
	}
}

function test_workspace_ai_content_cards_a_deleted_menu_item_names_the_items_that_go_with_it()
{
	$out = _workspace_ai_content_cards_run('
		$warning = function ($id) { return cards()[$id]["warning"]; };
		$all = $propose("menu_item", "delete", 20, array());
		$one = $propose("menu_item", "delete", 22, array());
		$out = array($warning($all), $warning($one));
		press($all);
		return array_merge($out, array((int) t_value("SELECT COUNT(*) FROM menu_items")));');

	if ($out !== null) {
		pg_assert_contains('Team, Founders', $out[0], 'the items under it, the deeper ones too');
		pg_assert_false(strpos($out[1], lang(array('string' => 'The items under it are deleted too: {var:1}.', 'vars' => ''))) !== false);
		pg_assert_false(strpos($out[1], 'Founders') !== false, 'nothing under it, nothing said');
		pg_assert_same(1, $out[2]);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_menu_use.php');
	$many = ws_ai_menu_use_under_said(array_map('strval', range(1, 14)));
	pg_assert_contains('1, 2, 3, 4, 5, 6, 7, 8, 9, 10', $many);
	pg_assert_contains('4', substr($many, -20), 'the rest by their number');
	pg_assert_same('', ws_ai_menu_use_under_said(array()));
}

function test_workspace_ai_content_cards_a_page_closed_to_search_engines_says_it_leaves_the_site_map()
{
	$out = _workspace_ai_content_cards_run('
		$GLOBALS["has"] = array_merge($GLOBALS["has"], array("page.noindex", "page.nofollow"));
		pg_page_noindex_ready(true);
		foreach (array("noindex", "nofollow", "sitemap") as $column) { @t_db("ALTER TABLE page ADD COLUMN " . $column . " INTEGER DEFAULT 0"); }
		t_db("UPDATE page SET sitemap = 1 WHERE page_id = 7");
		$list = ws_changes_input(array(array("type" => "page", "action" => "update", "id" => 7, "fields" => array("noindex" => true))), 1, 3);
		return $list["ok"] ? array_map(function ($row) { return array($row["name"], $row["from"], $row["to"]); }, is_array($list["rows"][0]["fields"]) ? $list["rows"][0]["fields"] : json_decode($list["rows"][0]["fields"], true)) : $list["error"];');

	if ($out !== null) {
		pg_assert_same(array(array('noindex', false, true), array('sitemap', true, false)), $out, "it leaves the site map, and the card says so");
	}

	$row = function ($name, $from, $to) { return array('name' => $name, 'from' => $from, 'to' => $to); };
	$fields = array('noindex', 'sitemap', 'nofollow');
	$open = array($row('noindex', true, false));
	pg_assert_same(array($open[0], $row('nofollow', true, false)), ws_page_reach_search_fill($open, array('nofollow' => 1, 'sitemap' => 0), $fields), 'opened again it follows its links');
	$close = array($row('noindex', false, true));
	pg_assert_same($close, ws_page_reach_search_fill($close, array('sitemap' => 0), $fields), 'not in the site map, nothing to say');
	$both = array($row('noindex', false, true), $row('sitemap', true, false));
	pg_assert_same($both, ws_page_reach_search_fill($both, array('sitemap' => 1), $fields), 'named by the proposal, once');
	pg_assert_same(array($row('title', 'a', 'b')), ws_page_reach_search_fill(array($row('title', 'a', 'b')), array('sitemap' => 1), $fields));
}

function test_workspace_ai_content_cards_a_short_link_shows_the_name_it_will_open_under()
{
	$out = _workspace_ai_content_cards_run('
		$new = $propose("short_link", "create", 0, array("name" => "https://shop.example.com/Yaz%20Kampanyası/", "destination_type" => "page", "page_id" => 8));
		$out = array($rows($new)["name"] ?? $rows($new), press($new), t_value("SELECT name FROM short_links ORDER BY id DESC LIMIT 1"));
		$GLOBALS["has"][] = "short_links.is_pattern";
		return array_merge($out, array(ws_ai_content_kinds()["short_link"]["fields"]["name"][1], ws_ai_content_kinds()["short_link"]["fields"]["url"][1]));');

	if ($out !== null) {
		pg_assert_same(array('', 'Yaz_Kampanyası'), $out[0], 'the address that opens, not the one typed');
		pg_assert_same('ok', $out[1]);
		pg_assert_same('Yaz_Kampanyası', $out[2]);
		pg_assert_same(array(191, 2048), array_slice($out, 3), 'as long as the short links screen takes');
	}
}

function test_workspace_ai_content_cards_no_start_time_is_said_in_words()
{
	pg_assert_same(lang('(empty)'), ws_change_show('campaign', 'send_at', '1000-01-01 00:00:00'));
	pg_assert_same(lang('(empty)'), ws_change_show('campaign', 'send_at', '0000-00-00 00:00:00'));
	pg_assert_contains('2027', ws_change_show('campaign', 'send_at', '2027-01-05 09:30:00'));
}

function test_workspace_ai_content_cards_a_page_drawn_as_a_tag_keeps_the_one_it_replaces()
{
	$out = _workspace_ai_content_cards_run('
		$id = $propose("menu_item", "update", 22, array("page_id" => 7));
		$row = array_column(cards(1)[$id]["fields"], null, "name")["page_id"];
		return array($row["from"], $row["html"] !== "", $row["was"] ?? null);');

	if ($out !== null) {
		pg_assert_same(array('about', true, true), $out, 'the card is told to print the old one beside the tag');
	}

	pg_assert_contains('if (field.was && field.from)', (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/workspace.js'));
}
