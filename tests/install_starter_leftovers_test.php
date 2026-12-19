<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a design template at installation takes of the starter site beside
 * its pages (includes/fn/install_starter_leftovers.php): the menu items
 * whose page is gone, the common regions no page uses and the starter's
 * empty folders, and the installer's second request calling them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_starter_leftovers.php');

function _idt_item($id, $parent, $page, $url = '')
{
	return array('id' => $id, 'parent_id' => $parent, 'link_page_id' => $page, 'link_url' => $url);
}

function test_install_starter_menu_items_to_remove()
{
	$items = array(
		_idt_item(1, 0, 10),            // gone page
		_idt_item(2, 0, 20),            // kept page
		_idt_item(3, 0, 0, 'https://x'),// address
		_idt_item(4, 0, 0),             // heading, all sub-items gone
		_idt_item(5, 4, 11),
		_idt_item(6, 4, 12),
		_idt_item(7, 0, 0),             // heading, one sub-item kept
		_idt_item(8, 7, 13),
		_idt_item(9, 7, 20),
		_idt_item(10, 0, 14),           // gone page, but a kept sub-item
		_idt_item(11, 10, 0, '/x'),
		_idt_item(12, 0, 0),            // heading that never had sub-items
		_idt_item(13, 0, 15),           // not the starter's
		_idt_item(14, 1, 16),           // under a gone item
		_idt_item(15, 0, 0, '#mega-menu'), // mega menu column, its sub-items gone
		_idt_item(16, 15, 0, '#title'),
		_idt_item(17, 16, 17),
		_idt_item(18, 0, 0, '#hide'),   // a mark with no sub-items
		_idt_item(19, 0, 0, '#mega-menu'), // a column holding an address
		_idt_item(20, 19, 0, '{path}blog/a-post'),
		_idt_item(21, 15, 0, '#title'),  // a label in a column that goes
		_idt_item(22, 19, 0, '#title'),  // a label in a column that stays
		_idt_item(23, 0, 0, '{path}shop-product/Chair'), // address of a gone page
		_idt_item(24, 0, 0, '{path}'),   // the home page
	);
	$starter = array(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24);
	$left = array(20 => 'blog');
	pg_assert_same(array(1, 4, 5, 6, 8, 14, 15, 16, 17, 21, 23), pg_idt_menu_items_to_remove($items, $starter, $left));
	pg_assert_same(array(), pg_idt_menu_items_to_remove($items, array(), array()), 'no item the starter did not have is touched');
	pg_assert_same(array(), pg_idt_menu_items_to_remove(array(_idt_item(1, 0, 20)), array(1), $left), 'a link to a kept page stays');
	pg_assert_same(array(1), pg_idt_menu_items_to_remove(array(_idt_item(1, 0, 0, '{path}Old-Page')), array(1), array(5 => 'old-page2')), 'a name is matched whole');
}

function test_install_starter_regions_to_remove()
{
	$regions = array(
		1 => array('name' => 'header', 'content' => ''),
		2 => array('name' => 'footer', 'content' => 'x <cregion>social</cregion>'),
		3 => array('name' => 'social', 'content' => ''),
		4 => array('name' => 'old banner', 'content' => '<cregion>old inner</cregion>'),
		5 => array('name' => 'old inner', 'content' => ''),
		6 => array('name' => 'converted', 'content' => ''),
		7 => array('name' => 'tree/region', 'content' => ''),
		8 => array('name' => 'template region', 'content' => ''),
		9 => array('name' => 'Çalışma', 'content' => ''),
	);
	$texts = array(
		'<div><CREGION>header</CREGION></div>',                       // a kept page's region
		'{"type":"region","props":{"regionType":"common","regionName":"footer"}}',
		'{"props":{"regionName":"tree\/region"}}',
		'{"props":{"regionName":"Çalışma"}}',
	);
	pg_assert_same(array(4, 5), pg_idt_regions_to_remove($regions, array(1, 2, 3, 4, 5, 6, 7, 9), $texts, array(6)));
	pg_assert_same(array(), pg_idt_regions_to_remove($regions, array(), array(), array()), 'a region the starter did not have stays');
	pg_assert_true(pg_idt_text_names_region('{"regionName": "Çalışma"}', 'Çalışma'), 'unescaped unicode in a tree');
	pg_assert_false(pg_idt_text_names_region('<cregion>header2</cregion>', 'header'), 'another name');
}

function test_install_starter_folders_to_remove()
{
	$folders = array(
		1 => 0,  // root
		2 => 1,  // empty
		3 => 2,  // empty, under an empty one
		4 => 1,  // holds a page
		5 => 1,  // holds a product's private folder
		6 => 5,  // empty, under a held one
		7 => 1,  // empty, a template folder under it
		8 => 7,  // the template's
		9 => 1,  // the template's, empty
		10 => 1, // the Recycle Bin
	);
	$starter = array(1, 2, 3, 4, 5, 6, 7, 10);
	pg_assert_same(array(2, 3, 6), pg_idt_folders_to_remove($folders, $starter, array(4, 5, 10)));
	pg_assert_same(array(), pg_idt_folders_to_remove(array(1 => 0), array(1), array()), 'the root folder stays');
}

function test_install_starter_leftovers_called_by_the_installer()
{
	$src = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_design_template.php');
	pg_assert_contains('install_starter_removal.php', $src);
	pg_assert_contains('install_starter_leftovers.php', (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_starter_removal.php'));
	pg_assert_contains('pg_idt_remove_starter_leftovers(', $src);
	// The starter's rows are read before the template writes its own.
	pg_assert_true(strpos($src, 'pg_idt_starter_rows()') < strpos($src, 'pg_design_template_install($idt_template'), 'snapshot before the template');
}

// Table => column list of the install schema (includes/install/baseline.sql).
function _idt_schema_columns()
{
	$sql = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match_all('/CREATE TABLE `(\w+)` \((.*?)\n\)/s', $sql, $tables, PREG_SET_ORDER);
	$out = array();
	foreach ($tables as $table) {
		preg_match_all('/^\s*`(\w+)`/m', $table[2], $columns);
		$out[$table[1]] = $columns[1];
	}
	return $out;
}

function test_install_starter_clears_every_page_setting()
{
	// The settings the panel's page usage lists (handle_page_usage.php):
	// columns "*_page_id", "send_to_page" and "email_page" of these tables.
	$schema = _idt_schema_columns();
	$lists = pg_idt_page_setting_columns();
	foreach (array('config', 'products', 'offers', 'calendar_events') as $table) {
		pg_assert_true(isset($schema[$table]), $table . ' is in the schema');
		foreach ($schema[$table] as $column) {
			if (($column === 'page_id') || !(preg_match('/_page_id$/', $column) || in_array($column, array('send_to_page', 'email_page'), true))) continue;
			pg_assert_true(isset($lists[$table]) && in_array($column, $lists[$table], true), $table . '.' . $column . ' is cleared when its page is removed');
		}
	}
}

function test_install_starter_takes_every_row_of_a_removed_page()
{
	// Kept on purpose: statistics (visitor and click counts, not shown per
	// removed page), revisions (their daily sweep takes a gone page's rows,
	// a new page forgets its id's), the designer's lock and presence rows
	// (they time out) and records that name a page as a setting rather than
	// hang on it; a starter site has none of the latter.
	$kept = array(
		'ai_fetch_daily', 'page_click_daily', 'page_vitals_hourly', 'visitor_content_hourly',
		'page_revisions', 'designer_page_lock', 'designer_presence',
		'application_programs', 'course_lesson', 'volunteer_programmes', 'email_campaigns',
		'experiments', 'design_proposals', 'prototype_comments', 'prototype_verdicts',
		'record_revisions', 'seo_record', 'form_old_address', 'ws_ai_requests',
	);
	$taken = array();
	foreach (pg_idt_page_row_columns() as $pair) $taken[$pair[0]] = true;
	foreach (pg_idt_page_setting_columns() as $table => $columns) $taken[$table] = true;
	foreach (_idt_schema_columns() as $table => $columns) {
		if (($table === 'page') || !in_array('page_id', $columns, true) || in_array($table, $kept, true)) continue;
		pg_assert_true(isset($taken[$table]), $table . '.page_id goes with its page');
	}
}

function test_install_starter_takes_the_uploads_of_removed_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_files.php');
	// Every row going with its page that holds a file by id names its file
	// column, so the uploads only those rows held go with them.
	$taken = array();
	foreach (pg_idt_page_row_columns() as $pair) $taken[$pair[0]] = $pair[1];
	$uploads = pg_idt_page_upload_columns();
	// A short link only opens a file; the file is not its own.
	foreach (pg_record_file_id_uses() as $table => $columns) {
		if (!isset($taken[$table]) || ($table === 'short_links')) continue;
		pg_assert_true(isset($uploads[$table]), $table . ' names its upload column');
	}
	foreach ($uploads as $table => $column) {
		pg_assert_true(isset($taken[$table]), $table . ' goes with its page');
		$uses = pg_record_file_id_uses();
		pg_assert_true(isset($uses[$table]) && in_array($column, $uses[$table], true), $table . '.' . $column . ' is a file use');
	}
	$src = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_starter_removal.php');
	pg_assert_contains('pg_record_files_delete(pg_record_files_owned(', $src);
}
