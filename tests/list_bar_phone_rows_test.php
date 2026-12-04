<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the list bars of Forms, Contacts, Users, the Accessibility report
 * the Database engine and Subscriptions are drawn by pg_screen_toolbar(), so below 768 px
 * they are its two rows (primary and search, then the scrolling tools) and
 * not a hand-written bar that wraps every control onto a line of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function list_bar_phone_rows_test_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_list_bar_phone_rows_screens_use_shared_toolbar()
{
	foreach (array('view_submitted_forms.php', 'view_contacts.php', 'view_users.php', 'view_accessibility.php', 'database_engine.php') as $file) {
		$source = list_bar_phone_rows_test_source($file);
		pg_assert_true(strpos($source, '<nav id="button_bar"') === false, $file . ' writes no bar by hand');
		pg_assert_true(strpos($source, 'pg_screen_toolbar(array(') !== false, $file . ' draws its bar with pg_screen_toolbar()');
	}
}

function test_list_bar_phone_rows_subscriptions_filters_are_tools()
{
	$source = list_bar_phone_rows_test_source('view_subscriptions.php');
	pg_assert_true(strpos($source, '<nav id="button_bar"') === false, 'Subscriptions writes no list bar by hand');

	// The list search leads the search slot (head row); the filter form
	// follows it, so it lands in the scrolling tools row.
	$slot = strpos($source, "'search' => array(");
	$box = strpos($source, "pg_list_table_search_box('view_subscriptions')", (int) $slot);
	$form = strpos($source, '<form action="view_subscriptions.php"', (int) $slot);
	pg_assert_true($slot !== false && $box !== false && $form !== false && $box < $form, 'Subscriptions passes the search field, then the filter form');
	pg_assert_true(strpos($source, 'btn-text') === false, 'Subscriptions Clear takes look A\'s ghost button');
}

function test_list_bar_phone_rows_search_and_primary_in_their_slots()
{
	foreach (array('view_submitted_forms.php', 'view_contacts.php', 'view_users.php') as $file) {
		$source = list_bar_phone_rows_test_source($file);
		$search = strpos($source, "'search'    => array(");
		$field = strpos($source, 'pg-toolbar-search', (int) $search);
		$primary = strpos($source, "'primary'   =>");
		pg_assert_true($search !== false && $field !== false && $field - $search < 200, $file . ' passes the search field first in the search slot');
		pg_assert_true($primary !== false && $primary < $search, $file . ' passes Create as the primary action');
	}

	// Contacts' Create left the export form: inside it, it could not lead the head row.
	$contacts = list_bar_phone_rows_test_source('view_contacts.php');
	$form = strpos($contacts, '<form id="export_form"');
	$create = strpos($contacts, 'href="add_contact.php?send_to=');
	pg_assert_true($form !== false && $create !== false && $create < $form, 'Contacts Create is outside the export form');
}

function test_list_bar_phone_rows_shared_toolbar_rows()
{
	$bar = pg_screen_toolbar(array(
		'primary'   => '<a class="pg-button pg-button-fill" href="add_user.php">Create</a>',
		'secondary' => '<a class="pg-button pg-button-ghost" href="import_users.php">Import</a>',
		'search'    => array('<label class="pg-toolbar-search"><input type="search"></label>', '<form id="search_form"><select></select></form>'),
	), array('class' => 'navigation'));

	pg_assert_true(strpos($bar, 'class="pg-toolbar pg-toolbar-rows navigation"') !== false, 'the bar keeps its navigation class and takes the rows');
	$head = strpos($bar, 'pg-toolbar-head');
	$tools = strpos($bar, 'pg-toolbar-tools');
	pg_assert_true($head !== false && $tools !== false && $head < $tools, 'head row before tools row');
	pg_assert_true(strpos($bar, 'Import') > $tools && strpos($bar, 'search_form') > $tools, 'Import and the filter are tools');
	pg_assert_true(strpos($bar, 'Create') < $tools && strpos($bar, 'type="search"') < $tools, 'Create and the search are in the head');
}
