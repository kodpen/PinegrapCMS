<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the explorer's short-link sub-action handlers
 * (includes/explorer/handle_short_links.php): the handlers live there, behind
 * the gate, pg_explorer_handle() calls each one for its sub-action, and the
 * destination columns an update writes are unchanged by the move.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// Each short-link sub-action has its own handler, loaded by the explorer's
// functions and called from pg_explorer_handle().
function test_explorer_short_link_handlers_live_in_their_own_file()
{
	$handlers = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_short_links.php');
	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	$actions = array(
		'explorer_short_links_list' => 'pg_explorer_handle_short_links_list',
		'explorer_short_link_options' => 'pg_explorer_handle_short_link_options',
		'explorer_short_link_create' => 'pg_explorer_handle_short_link_create',
		'explorer_short_link_rename' => 'pg_explorer_handle_short_link_rename',
		'explorer_short_link_update' => 'pg_explorer_handle_short_link_update',
		'explorer_short_link_duplicate' => 'pg_explorer_handle_short_link_duplicate',
		'explorer_short_link_delete' => 'pg_explorer_handle_short_link_delete');

	foreach ($actions as $action => $function) {
		pg_assert_contains('function ' . $function . '(', $handlers, $function);
		pg_assert_true(function_exists($function), $function . ' loaded');
		pg_assert_contains("case '" . $action . "':\n            " . $function . '($type, $request, $user);' . "\n            break;", $explorer, $action . ' calls its handler');
	}

	pg_assert_true(function_exists('pg_explorer_short_link_destination_columns'), 'destination columns helper loaded');
	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR')) {", $handlers, 'gate');
	pg_assert_false(strpos($handlers, '__FILE__') !== false, 'paths built from PG_FUNCTIONS_DIR');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_short_links.php');", $explorer, 'loaded by the explorer');
}

// An update writes every destination column: the ones the new type does not
// use go back to empty, so a link turned from a product into an address keeps
// no product id.
function test_explorer_short_link_destination_columns()
{
	pg_assert_same(
		array('product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 0),
		pg_explorer_short_link_destination_columns(array()),
		'page link clears every other destination');

	pg_assert_same(
		array('product_group_id' => 0, 'product_id' => 0, 'url' => 'https://example.com/', 'file_id' => 0),
		pg_explorer_short_link_destination_columns(array('url' => 'https://example.com/')),
		'address link keeps only its address');

	pg_assert_same(
		array('product_group_id' => 3, 'product_id' => 7, 'url' => '', 'file_id' => 0),
		pg_explorer_short_link_destination_columns(array('product_id' => 7, 'product_group_id' => 3)),
		'product link keeps its product and group, in the written order');
}

// A copy is a new link, so it is held to the checks a new one is: the request
// read back from the stored row names the same destination, with the page in
// the field its type uses.
function test_explorer_short_link_copy_request()
{
	pg_assert_same(
		array('destination_type' => 'page', 'page_id' => '4', 'catalog_page_id' => '', 'catalog_detail_page_id' => '', 'product_group_id' => '0', 'product_id' => '0', 'url' => '', 'file_id' => '0'),
		pg_explorer_short_link_copy_request(array('destination_type' => 'page', 'page_id' => 4, 'product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 0), 'standard'),
		'page link');

	pg_assert_same(
		array('destination_type' => 'product_group', 'page_id' => '', 'catalog_page_id' => '9', 'catalog_detail_page_id' => '', 'product_group_id' => '3', 'product_id' => '0', 'url' => '', 'file_id' => '0'),
		pg_explorer_short_link_copy_request(array('destination_type' => 'product_group', 'page_id' => 9, 'product_group_id' => 3, 'product_id' => 0, 'url' => '', 'file_id' => 0), 'catalog'),
		'product group link on a catalog page');

	pg_assert_same(
		array('destination_type' => 'product', 'page_id' => '', 'catalog_page_id' => '', 'catalog_detail_page_id' => '9', 'product_group_id' => '0', 'product_id' => '7', 'url' => '', 'file_id' => '0'),
		pg_explorer_short_link_copy_request(array('destination_type' => 'product', 'page_id' => 9, 'product_group_id' => 0, 'product_id' => 7, 'url' => '', 'file_id' => 0), 'catalog_detail'),
		'product link');

	pg_assert_same(
		array('destination_type' => 'file', 'page_id' => '', 'catalog_page_id' => '', 'catalog_detail_page_id' => '', 'product_group_id' => '0', 'product_id' => '0', 'url' => '', 'file_id' => '12'),
		pg_explorer_short_link_copy_request(array('destination_type' => 'file', 'page_id' => 0, 'product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 12), ''),
		'file link');
}

// Duplicate (and paste) refused a copy only for a one-time link: a link to a
// page, product, group or file in the Recycle Bin was copied into a new link
// to it, which Create refuses.
function test_explorer_short_link_duplicate_checks_the_destination()
{
	$handlers = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_short_links.php');
	$start = strpos($handlers, 'function pg_explorer_handle_short_link_duplicate(');
	$body = substr($handlers, $start, strpos($handlers, 'function pg_explorer_handle_short_link_delete(') - $start);

	pg_assert_contains('pg_short_link_read_request(pg_explorer_short_link_copy_request(', $body, 'the copy is read as a new link');
	pg_assert_true(strpos($body, "pg_short_link_read_request(") < strpos($body, 'INSERT INTO short_links'), 'checked before the row is written');
}

// A short link in the Recycle Bin keeps its name and is off the list: Rename
// and the window's name field said only "already in use", pointing at no link
// the screen shows. They say what the classic screens say.
function test_explorer_short_link_name_held_in_the_bin()
{
	$handlers = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_short_links.php');

	foreach (array('pg_explorer_handle_short_link_rename(' => 'function pg_explorer_handle_short_link_update(', 'pg_explorer_handle_short_link_update(' => 'function pg_explorer_handle_short_link_duplicate(') as $from => $to) {
		$start = strpos($handlers, 'function ' . $from);
		$body = substr($handlers, $start, strpos($handlers, $to) - $start);

		pg_assert_contains('pg_explorer_short_link_name_taken($short_link_name, $short_link_row[\'id\'])', $body, $from . ' names a binned holder');
		pg_assert_false(strpos($body, "lang('The name that you entered is already in use") !== false, $from . ' has no plain message of its own');
	}

	$start = strpos($handlers, 'function pg_explorer_short_link_name_taken(');
	pg_assert_true($start !== false, 'helper defined');
	$body = substr($handlers, $start, 900);
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');", $body, 'asks the classic form');
	pg_assert_contains('pg_short_link_form_name_binned(', $body, 'the classic check');
}
