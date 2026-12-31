<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Translate on save" of a menu item: the scope of a save is the
 * item's menu, its name in the updates list, only a menu a translatable page
 * shows is read, and every way that saves an item opens the update.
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

function test_translate_menu_items_scope()
{
	pg_tr_load();

	pg_assert_true(in_array('menu', pg_tr_saved_owner_types(), true), 'a menu is a saved owner type');
	pg_assert_same(array(array('menu', 12)), pg_tr_scope_owners('menu:12'), 'the scope of a save is the menu');
	pg_assert_same(array(), pg_tr_scope_owners('menu:x'), 'no id is no menu');
	pg_assert_same(lang('Menus'), pg_tr_activity_scope_label('menu:12', pg_tr_owner_groups(), array()), 'the updates list names it');
}

// The menu is read again through the one-item reader, and only when a page
// that can be translated shows it: the full scan removes the uses of others.
function test_translate_menu_items_read()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$extract = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');

	pg_assert_contains("if (\$owner_type === 'menu') {\n        return pg_tr_menu_shown(\$owner_id) ? pg_tr_extract_menu(\$owner_id) : 0;", $content, 'one menu read again');
	pg_assert_contains("owner_type = 'page_ref' AND node_id = 'menu' AND field = '", $extract, 'a menu a page references');
}

// Items saved one after the other share the menu's scope: the second one's
// name is not lost while the first one's update is open, nor sent twice.
function test_translate_menu_items_while_one_is_open()
{
	$jobs = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

	pg_assert_contains("(\$waiting > 0) && !\$several) ? array() : pg_tr_pending_string_ids(", $jobs, 'only a menu or a form\'s records open a second one');
	pg_assert_contains("\$pending = array_diff(\$pending, ", $jobs, 'without the texts an open one carries');
}

function test_translate_menu_items_every_save()
{
	$call = "pg_tr_owner_auto_saved('menu', ";

	foreach (array('add_menu_item.php' => 1, 'edit_menu_item.php' => 1, 'includes/api/resources/menus.php' => 2, 'includes/workspace/ai_content_kinds.php' => 2) as $file => $times) {
		pg_assert_same($times, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $call), $file);
	}

	// The API answers and ends the request, so the update is opened before.
	foreach (explode("\nfunction ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/menus.php')) as $function) {
		if (strpos($function, $call) !== false) {
			pg_assert_true(strpos($function, $call) < strpos($function, 'api_menu_item_answer($menu_id'), 'opened before the answer');
		}
	}
}
