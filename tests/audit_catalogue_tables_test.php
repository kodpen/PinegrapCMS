<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The audit trail of product groups, attributes, calendar events, folders,
 * menus and short links: every save path reads the row first and records it
 * after, whether a person or an application of the external API saves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit_view.php');
require_once(__DIR__ . '/helpers/php_run.php');

// What a save, a visitor's click or the SEO check rewrites is no change.
function test_audit_catalogue_tables_compare_what_was_written()
{
	$who = array('created_user_id' => '3', 'last_modified_user_id' => '4', 'last_modified_timestamp' => '9');

	pg_assert_same(array('id' => '5', 'name' => 'Kalemler'), pg_audit_volatile('product_groups', array('id' => '5', 'name' => 'Kalemler', 'user' => '3', 'timestamp' => '9', 'seo_score' => '80')), 'product group');
	pg_assert_same(array('id' => '5', 'name' => 'Konser'), pg_audit_volatile('calendar_events', array('id' => '5', 'name' => 'Konser') + $who), 'calendar event');
	pg_assert_same(array('folder_id' => '5', 'folder_name' => 'Belgeler'), pg_audit_volatile('folder', array('folder_id' => '5', 'folder_name' => 'Belgeler', 'folder_user' => '3', 'folder_timestamp' => '9')), 'folder');
	pg_assert_same(array('id' => '5', 'name' => 'kampanya'), pg_audit_volatile('short_links', array('id' => '5', 'name' => 'kampanya', 'token_hash' => 'h', 'token_hint' => 'abc', 'used_at' => '9', 'use_count' => '2', 'last_used_at' => '9') + $who), 'short link');

	pg_assert_same(array('id' => '5', 'file_id' => ''), pg_audit_volatile('short_links', array('id' => '5', 'file_id' => '0')), 'no file is no file, stored as nothing or as 0');
	pg_assert_same(array('id' => '5', 'file_id' => '30'), pg_audit_volatile('short_links', array('id' => '5', 'file_id' => '30')), 'a file stays');

	foreach (array('menus', 'menu_items', 'product_attributes') as $table) {
		pg_assert_same(array('id' => '5', 'name' => 'Ana'), pg_audit_volatile($table, array('id' => '5', 'name' => 'Ana') + $who), $table);
	}

	foreach (pg_audit_tables() as $table => $spec) {
		pg_assert_true(isset(pg_audit_view_labels('type')[$spec['type']]), $table . ' has a name in the Type filter');
	}
}

// Each writer: the row read, the statement, the line, in that order; the new
// row's id is read before the line, which is an INSERT too.
function test_audit_catalogue_tables_every_writer_leaves_a_line()
{
	$api = 'includes/api/resources/';
	$writers = array(
		array($api . 'folders.php', 'folder', 'api_insert_id()', '"UPDATE folder SET " .', '"DELETE FROM folder '),
		array($api . 'short_links.php', 'short_links', 'api_insert_id()', '"UPDATE short_links SET " .', '"DELETE FROM short_links '),
		array($api . 'calendars.php', 'calendar_events', 'api_insert_id()', '"UPDATE calendar_events SET " .', '"DELETE FROM calendar_events WHERE'),
		array($api . 'menus.php', 'menus', 'api_insert_id()', '"UPDATE menus SET " .', ''),
		array($api . 'menus.php', 'menu_items', '$item_id = api_insert_id()', '"UPDATE menu_items SET " . implode', '"DELETE FROM menu_items '),
		array($api . 'product_groups.php', 'product_groups', '$id = pg_catalog_group_create(', '"UPDATE product_groups SET " .', '"DELETE FROM product_groups WHERE'),
		array('add_product_group.php', 'product_groups', 'mysqli_insert_id(', '', ''),
		array('edit_product_group.php', 'product_groups', '', '"UPDATE product_groups SET', '"DELETE FROM product_groups '),
		array('includes/explorer/handle_catalog.php', 'product_groups', '$group_id = mysqli_insert_id(', '"UPDATE product_groups SET name', ''),
		array('product_builder.php', 'product_groups', '$created = pg_catalog_variant_set_create(', '', '"DELETE FROM product_groups '),
		array('add_calendar_event.php', 'calendar_events', 'mysqli_insert_id(', '', ''),
		array('edit_calendar_event.php', 'calendar_events', '', '"UPDATE calendar_events', '"DELETE FROM calendar_events WHERE'),
		array('add_menu.php', 'menus', '"INSERT INTO menus', '', ''),
		array('includes/forms/menu_form.php', 'menus', '', '$saved = (bool) db_q(', ''),
		array('edit_menu.php', 'menus', '', '', '"DELETE FROM menus '),
		array('add_menu_item.php', 'menu_items', '"INSERT into menu_items', '', ''),
		array('edit_menu_item.php', 'menu_items', '', '"UPDATE menu_items', '"DELETE FROM menu_items '),
		array('add_short_link.php', 'short_links', '"INSERT INTO short_links', '', ''),
		array('includes/forms/short_link_form.php', 'short_links', '', '"UPDATE short_links', ''),
		array('edit_short_link.php', 'short_links', '', '', '"DELETE FROM short_links '),
		array('includes/explorer/handle_short_links.php', 'short_links', '$short_link_id = (int) mysqli_insert_id(', '"UPDATE short_links', '"DELETE FROM short_links '),
		array('includes/explorer/handle_items.php', 'folder', '$new_folder_id = mysqli_insert_id(', '"UPDATE folder SET', ''),
		array('includes/explorer/handle_folders.php', 'folder', '', '"UPDATE folder', ''),
	);

	foreach ($writers as $writer) {
		list($file, $table, $create, $update, $delete) = $writer;
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		if ($create !== '') {
			$made = strpos($source, $create);
			pg_assert_true(($made !== false) && (strpos($source, "pg_audit_record('create', '" . $table . "'", $made) !== false), $file . ' records a new row of ' . $table);
		}

		foreach (array('update' => $update, 'delete' => $delete) as $action => $statement) {
			if ($statement === '') {
				continue;
			}

			$found = preg_match('/pg_audit_fetch(_many)?\(\'' . $table . '\'(?:(?!pg_audit_record).)*?' . preg_quote($statement, '/') . '.*?pg_audit_record(_many)?\(\'' . $action . '\', \'' . $table . '\'/s', $source);
			pg_assert_same(1, $found, $file . ' reads a row of ' . $table . ' before its ' . $action . ' and records it after');
		}
	}

	foreach (array($api . 'product_attributes.php' => 3, 'edit_product_attribute.php' => 2, 'add_product_attribute.php' => 1, 'product_attribute_action.php' => 2, 'includes/fn/commerce_list.php' => 1, 'includes/fn/variant_set_whole.php' => 1) as $file => $lines) {
		pg_assert_same($lines, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_audit_attribute_record('), $file . ' records its attribute');
	}
}

// The roads beside the forms: switches, moves, the Recycle Bin, a list's cell.
// The row is read, the statement runs, the line follows, in that order.
function test_audit_catalogue_tables_the_other_roads_leave_a_line_too()
{
	$explorer = 'includes/explorer/';

	foreach (array(
		array('update_product_group_status.php', "pg_audit_fetch_many('product_groups'", '"UPDATE product_groups', "pg_audit_record_many('update', 'product_groups'"),
		array($explorer . 'handle_catalog.php', "pg_audit_fetch('product_groups'", "SET parent_id = '\" . e(\$target_id)", "pg_audit_record('update', 'product_groups'"),
		array($explorer . 'handle_catalog.php', "pg_audit_fetch_many('product_groups'", "pg_catalog_bin_statements('product_group'", "pg_audit_record_many('recycle', 'product_groups'"),
		array($explorer . 'handle_catalog.php', "pg_audit_fetch_many('product_groups'", 'enabled = recycled_enabled', "pg_audit_record_many('restore', 'product_groups'"),
		array($explorer . 'handle_folder_access.php', "pg_audit_fetch('folder'", 'folder_access_control_type = ', "pg_audit_record('update', 'folder'"),
		array($explorer . 'handle_items.php', "pg_audit_fetch('folder'", "folder_parent = '\" . e(\$target_id)", "pg_audit_record(\$from_bin ? 'restore' : 'update', 'folder'"),
		array($explorer . 'handle_recycle.php', "pg_audit_fetch('folder'", "folder_parent = '\" . e(\$bin_id)", "pg_audit_record('recycle', 'folder'"),
		array($explorer . 'handle_recycle.php', "pg_audit_fetch('folder'", "folder_parent = '\" . e(\$target_id)", "pg_audit_record('restore', 'folder'"),
		array($explorer . 'handle_recycle.php', "pg_audit_fetch('short_links'", '"UPDATE short_links', "pg_audit_record('restore', 'short_links'"),
		array($explorer . 'recycle_bin.php', "pg_audit_fetch('short_links'", '"DELETE FROM short_links WHERE id', "pg_audit_record('delete', 'short_links'"),
		array($explorer . 'recycle_bin.php', "pg_audit_fetch('folder'", "folder_parent = '\" . \$target_id", "pg_audit_record('restore', 'folder'"),
		array($explorer . 'handle_short_links.php', "pg_audit_fetch('short_links'", 'SET expires_at', "pg_audit_record('update', 'short_links'"),
		array('includes/fn/commerce_list.php', 'pg_audit_attribute(', '"UPDATE product_attributes SET', "pg_audit_attribute_record('update'"),
		array('product_attribute_action.php', '$audit_before = pg_audit_attribute(', '$option = pg_paa_insert_option(', "pg_audit_attribute_record('update'"),
		array('includes/panel/content.php', 'pg_audit_menu_order(', '"UPDATE menu_items', "pg_audit('update', 'menu'"),
		array('includes/api/resources/menus.php', "pg_audit_fetch('menu_items'", 'api_menu_item_reorder($menu_id, $old_parent', "pg_audit_record('update', 'menu_items'"),
		array('includes/api/resources/design.php', '$stored = api_row("SELECT page_home, publish_at', 'pg_page_rewrite($page, $changes, $user, false)', "pg_audit('update', 'page', (int)\$page['page_id'], array('publish_at'"),
		array($explorer . 'handle_zip.php', '"INSERT INTO folder', '$extract_folder_id = (int) mysqli_insert_id(', "pg_audit_record('create', 'folder'"),
		array('import_zip.php', '"INSERT INTO folder', '$folder_id = mysqli_insert_id(', "pg_audit_record('create', 'folder'"),
	) as $road) {
		list($file, $read, $statement, $record) = $road;
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$found = false;

		for ($at = strpos($source, $statement); ($at !== false) && !$found; $at = strpos($source, $statement, $at + 1)) {
			$before = substr($source, 0, $at);
			$reading = strrpos($before, $read);
			$found = ($reading !== false) && (strpos($source, $record, $at) !== false)
				&& (strpos($before, 'pg_audit_record', $reading) === false);
		}

		pg_assert_true($found, $file . ': ' . $record);
	}

	// The switch and the fields of a group are one save and one line.
	$groups = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/product_groups.php');
	$switch = strpos($groups, '$items = update_product_group_status(');
	pg_assert_same(1, substr_count($groups, "pg_audit_record('update', 'product_groups', \$id, \$audit_before)"), 'one record');
	pg_assert_true($switch < strpos($groups, "pg_audit_record('update', 'product_groups', \$id, \$audit_before)"), 'after the switch');
	pg_assert_contains("'audited' => true", substr($groups, $switch, 250), 'the switch leaves the line to the save');
}

// The calendars an event stands in are rows of another table: its row in the
// trail carries them, so a save that moves the event alone is told too.
function test_audit_catalogue_tables_an_events_calendars()
{
	$made = pg_test_php_run('
$source = str_replace("mysqli_fetch_assoc(", "next_row(", file_get_contents($pg_dir . "/includes/fn/audit.php"));
$at = strpos($source, "function pg_audit_event_calendars(");
eval(substr($source, $at, strpos($source, "\n}\n", $at) - $at) . "\n}");
$answer = array(array("calendar_event_id" => "7", "calendar_id" => "2", "name" => "Staff"), array("calendar_event_id" => "7", "calendar_id" => "4", "name" => "Concerts"), array("calendar_event_id" => "7", "calendar_id" => "9", "name" => null));
function db_q($sql) { return $GLOBALS["answer"] ? true : false; }
function next_row($result) { return array_shift($GLOBALS["answer"]); }
$rows = array(7 => array("id" => "7"), 8 => array("id" => "8"));
$out = array(pg_audit_event_calendars($rows));
$answer = array();
$out[] = pg_audit_event_calendars($rows);
echo json_encode($out);
');
	pg_assert_same(array(7 => array('id' => '7', 'calendars' => array('2 Staff', '4 Concerts', '9')), 8 => array('id' => '8', 'calendars' => array())), $made[0], 'by their ids, none as an empty list');
	pg_assert_same(array(7 => array('id' => '7'), 8 => array('id' => '8')), $made[1], 'not read: the rows as they are');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
	pg_assert_contains('pg_audit_event_calendars($rows)', substr($source, strpos($source, 'function pg_audit_fetch_many('), 1500), 'every reader of an event gets them');

	// Each save records after the calendars are written, once.
	$api = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
	foreach (array(
		'the API creates' => array(substr($api, strpos($api, 'function api_calendar_events_create(')), "pg_audit_record('create', 'calendar_events'"),
		'the API updates' => array(substr($api, strpos($api, 'function api_calendar_events_update(')), "pg_audit_record('update', 'calendar_events'"),
		'the panel creates' => array(file_get_contents(PG_FUNCTIONS_DIR . '/add_calendar_event.php'), "pg_audit_record('create', 'calendar_events'"),
		'the panel updates' => array(file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php'), "pg_audit_record('update', 'calendar_events'"),
	) as $road => $save) {
		$written = stripos($save[0], 'INSERT INTO calendar_events_calendars_xref');
		pg_assert_true(($written !== false) && ($written < strpos($save[0], $save[1])), $road);
		pg_assert_same(1, substr_count($save[0], $save[1]), $road . ', one line');
	}
}

// The order of a menu in the trail: each item under its parent, one line for
// the menu however many items it has.
function test_audit_catalogue_tables_a_menus_order()
{
	$made = pg_test_php_run('
$source = file_get_contents($pg_dir . "/includes/fn/audit.php");
$at = strpos($source, "function pg_audit_menu_order(");
eval(substr($source, $at, strpos($source, "\n}\n", $at) - $at) . "\n}");
function pg_audit_ready() { return true; }
function db_items($sql) { return array(array("id" => "4", "parent_id" => "0", "name" => "Home"), array("id" => "6", "parent_id" => "4", "name" => "News"), array("id" => "5", "parent_id" => "0", "name" => "Shop")); }
echo json_encode(pg_audit_menu_order(3));
');
	pg_assert_same(array('order' => array('4 Home', '4 > 6 News', '5 Shop')), $made, 'item by item');
}

// A copy says what it was copied from, whoever pressed the button.
function test_audit_catalogue_tables_a_copy_names_its_original()
{
	foreach (array(
		'duplicate_product_group.php' => 'product_groups',
		'includes/explorer/catalog_pages.php' => 'product_groups',
		'duplicate_calendar_event.php' => 'calendar_events',
		'duplicate_folder_f.php' => 'folder',
		'view_folder_and_files_f.php' => 'folder',
		'includes/explorer/handle_short_links.php' => 'short_links',
		'includes/fn/menu_duplicate.php' => 'menus',
		'includes/api/resources/design.php' => 'page',
		'duplicate_page_f.php' => 'page',
		'duplicate_products.php' => 'products',
		'includes/fn/ecommerce.php' => 'products',
	) as $file => $table) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$made = strpos($source, "pg_audit_record('create', '" . $table . "'");
		$copied = strpos($source, "pg_audit_copied('" . $table . "'");
		pg_assert_true(($made !== false) && ($copied !== false) && ($made < $copied), $file);
	}

	pg_assert_contains("pg_audit_copied('menu_items'", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/menu_duplicate.php'), 'a menu\'s items too');
}

// A page copied in the designer is a new tab until it is saved: the tab names
// the page it was copied from, and the save that makes the page writes it down.
function test_audit_catalogue_tables_a_page_copied_in_the_designer()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	foreach (array('_pgTabsDuplicateActive' => 'copied_from: src.page_id || src.copied_from || 0', '_pgTabsAddCopy' => 'copied_from: sp.page_id || 0') as $name => $sent) {
		$body = substr($script, (int) strpos($script, 'function ' . $name . '('), 6000);
		pg_assert_contains($sent, $body, $name);
	}
	pg_assert_contains('if (!(p.page_id > 0) && p.copied_from > 0) rec.copied_from = p.copied_from;', $script, 'a new page alone sends it');

	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$made = strpos($save, '$page_created = true;');
	$copied = strpos($save, 'pg_audit_copied(\'page\', $page_id, (int)($page[\'copied_from\'] ?? 0), true);');
	pg_assert_true(($made !== false) && ($copied !== false) && ($made < $copied), 'the save writes it for a page it made');
}

// Text an application writes on a page of a design leaves a line of its own:
// the version it makes carries the name of the application's owner.
function test_audit_catalogue_tables_an_applications_page_text()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');

	pg_assert_same(3, substr_count($source, 'api_design_words_audited($page)'), 'its rule, a proposal applied, a version restored');
	pg_assert_contains("pg_audit('update', 'page', (int)\$page['page_id'], array(), array('page_text' => 'changed')", $source, 'the line');
}

// An event older than its trail: a person opens it and saves it unchanged, and
// its texts stand in the trail from then on, once.
function test_audit_catalogue_tables_an_unchanged_save_leaves_the_words_once()
{
	$written = pg_test_php_run('
$source = file_get_contents($pg_dir . "/includes/fn/audit.php");
$at = strpos($source, "function pg_audit_words_saved(");
eval(substr($source, $at, strpos($source, "\n}\n", $at) - $at) . "\n}");
$lines = array(); $asked = array(); $held = array("full_description");
function pg_audit_tables() { return array("calendar_events" => array("type" => "calendar_event")); }
function pg_audit_fetch($table, $id) { return ($id === 5) ? array("id" => "5", "name" => "Concert", "short_description" => "Short", "full_description" => "Long", "location" => "") : array(); }
function pg_audit_ready() { return true; }
function db_value($sql) { foreach ($GLOBALS["held"] as $column) { if (strpos($sql, "\"" . $column . "\":") !== false) { return "1"; } } return ""; }
function pg_audit_label_of($table, $row) { return $row["name"]; }
function pg_audit($action, $type, $id, $before, $after, $label) { $GLOBALS["lines"][] = array($action, $type, $id, $before, $after, $label); return true; }
$columns = array("short_description", "full_description", "location");
$out = array(pg_audit_words_saved("calendar_events", 5, $columns));
$held[] = "short_description";
$out[] = pg_audit_words_saved("calendar_events", 5, $columns); $out[] = pg_audit_words_saved("calendar_events", 6, $columns); $out[] = pg_audit_words_saved("elsewhere", 5, $columns);
echo json_encode(array($out, $lines));
');
	pg_assert_same(array(array(true, false, false, false), array(array('update', 'calendar_event', 5, array(), array('short_description' => 'Short'), 'Concert'))), $written, 'the text no line holds, and nothing the next time');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	pg_assert_true(strpos($source, "pg_audit_record('update', 'calendar_events'") < strpos($source, "pg_audit_words_saved('calendar_events'"), 'after the line of what changed');
}
