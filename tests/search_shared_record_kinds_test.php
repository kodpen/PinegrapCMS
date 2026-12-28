<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record kinds the panel's search box (includes/panel/search.php) and
 * the Workspace's (ws_ref_search() in includes/workspace/refs.php) both
 * find: the columns each is found by, the screen it opens and whose records
 * a reader finds come from one place, ws_record_kinds() and
 * ws_record_search_scope(), so neither box finds what the other does not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Per kind: the columns a word is looked for in, whether a number typed is
// the record's id too, and the address of record 7.
function search_shared_record_kinds_test_expected()
{
	return array(
		'order'         => array(array('orders.billing_company', 'orders.billing_first_name', 'orders.billing_last_name', 'contacts.first_name', 'contacts.last_name', 'orders.order_number', 'orders.billing_email_address', 'contacts.email_address'), 'orders.id', 'view_order.php?id=7'),
		'product'       => array(array('products.name', 'products.short_description', 'products.mpn', 'products.gtin'), 'products.id', 'edit_product.php?id=7'),
		'product_group' => array(array('product_groups.name', 'product_groups.short_description'), 'product_groups.id', 'edit_product_group.php?id=7'),
		'offer'         => array(array('offers.code', 'offers.description'), '', 'edit_offer.php?id=7'),
		'contact'       => array(array('contacts.company', 'contacts.first_name', 'contacts.last_name', 'contacts.email_address'), '', 'edit_contact.php?id=7'),
		'user_account'  => array(array('user.user_username', 'user.user_email'), 'user.user_id', 'edit_user.php?id=7'),
		'form'          => array(array('custom_form_pages.form_name', 'forms.reference_code', 'title_data.data'), '', 'edit_submitted_form.php?id=7'),
		'booking'       => array(array('bookings.name', 'booking_services.name', 'bookings.email', 'bookings.phone'), 'bookings.id', 'edit_booking.php?id=7'),
		'file'          => array(array('files.name'), '', 'view_folders.php?file=7&window=1'),
		'page'          => array(array('page.page_name'), '', 'edit_page.php?id=7'),
	);
}

function search_shared_record_kinds_test_ready()
{
	$ready = function_exists('ws_record_search_where') && function_exists('ws_record_search_scope') && function_exists('ws_record_address');
	pg_assert_true($ready, 'the shared list of record kinds is there');

	return $ready;
}

// Both boxes' conditions of a kind for a query.
function search_shared_record_kinds_test_sql($kind, $query)
{
	return array(
		'panel'     => pg_panel_search_record_sql($kind, $query, ''),
		'workspace' => ws_record_search_where($kind, $query, function ($names, $exact, $words) {
			return ws_ref_search_like_sql($words, $names, $exact, '');
		}),
	);
}

function test_search_shared_kinds_columns()
{
	if (!search_shared_record_kinds_test_ready()) {
		return;
	}

	$searched = array_keys(array_filter(ws_record_kinds(), function ($entry) {
		return isset($entry['search']);
	}));
	$expected = search_shared_record_kinds_test_expected();
	pg_assert_same(array(), array_merge(array_diff($searched, array_keys($expected)), array_diff(array_keys($expected), $searched)), 'the ten kinds');

	foreach ($expected as $kind => $entry) {
		foreach (search_shared_record_kinds_test_sql($kind, 'kupa') as $box => $sql) {
			// A name of a person or a company is asked with its marks folded.
			preg_match_all("/([a-z_.]+)(?: USING utf8mb4\) COLLATE utf8mb4_unicode_520_ci)? LIKE '%kupa%'/", $sql, $found);
			$columns = $found[1];
			$wanted = $entry[0];
			sort($columns);
			sort($wanted);
			pg_assert_same($wanted, $columns, $kind . ': the columns of the ' . $box . "'s box");
		}

		foreach (search_shared_record_kinds_test_sql($kind, '#45') as $box => $sql) {
			// The number of a GTIN holds any two digits: the whole one alone.
			pg_assert_same($kind === 'product', strpos($sql, "products.gtin LIKE '45'") !== false, $kind . ': GTIN, ' . $box);
			pg_assert_contains("LIKE '%45%'", $sql, $kind . ': # is no part of the number, ' . $box);
			pg_assert_same($entry[1] !== '', strpos($sql, ".id = '45'") !== false || strpos($sql, "user_id = '45'") !== false, $kind . ': the number as its id, ' . $box);

			if ($entry[1] !== '') {
				pg_assert_contains($entry[1] . " = '45'", $sql, $kind . ': its own id, ' . $box);
			}
		}
	}
}

function test_search_shared_kinds_person_and_empty()
{
	if (!search_shared_record_kinds_test_ready()) {
		return;
	}

	$contact = ws_record_name_sql('contacts.first_name', 'contacts.last_name');
	$billed = ws_record_name_sql('orders.billing_first_name', 'orders.billing_last_name');

	foreach (search_shared_record_kinds_test_sql('contact', "Ada  Moss") as $box => $sql) {
		pg_assert_contains(pg_name_search_sql($contact, 'Ada Moss'), $sql, 'the two names joined, ' . $box);
		pg_assert_contains(pg_name_search_sql('contacts.company', 'Ada  Moss'), $sql, 'the other columns as typed, ' . $box);
	}

	foreach (search_shared_record_kinds_test_sql('order', 'Ada Moss') as $box => $sql) {
		pg_assert_contains(pg_name_search_sql($contact, 'Ada Moss'), $sql, 'an order by its contact, ' . $box);
		pg_assert_contains(pg_name_search_sql($billed, 'Ada Moss'), $sql, 'an order by who was billed, ' . $box);
	}

	pg_assert_same('(1 = 1)', search_shared_record_kinds_test_sql('contact', '')['workspace'], 'a kind picked and nothing typed: the latest');
}

function test_search_shared_kinds_address()
{
	if (!search_shared_record_kinds_test_ready()) {
		return;
	}

	foreach (search_shared_record_kinds_test_expected() as $kind => $entry) {
		pg_assert_same('/pinegrap/' . $entry[2], ws_record_address($kind, 7, '/pinegrap/'), $kind);
	}

	pg_assert_same('', ws_record_address('nope', 7, '/pinegrap/'), 'no such kind');

	foreach (pg_panel_search_types() as $type) {
		pg_assert_true(pg_panel_search_address($type, 7, '/pinegrap/') !== '', $type . " of the panel's box has an address");
	}

	pg_assert_same('/pinegrap/edit_page.php?id=7', pg_panel_search_address('form', 7, '/pinegrap/'), 'a form by its page');
	pg_assert_same('/pinegrap/edit_user.php?id=7', pg_panel_search_address('user', 7, '/pinegrap/'), 'a user');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_panel_search.js');
	pg_assert_true(strpos($js, 'TYPE_META') === false, 'the browser holds no address');
	pg_assert_contains('leave(item.url)', $js, 'it opens the one the server sent');
}

function test_search_shared_kinds_scope()
{
	if (!search_shared_record_kinds_test_ready()) {
		return;
	}

	$reader = function ($role) {
		return array('id' => 9, 'role' => $role, 'folder_ids' => array(3, 7));
	};

	pg_assert_same('', ws_record_search_scope('user_account', $reader(0)), 'an administrator finds every account');
	pg_assert_same(' AND (user.user_role > 1)', ws_record_search_scope('user_account', $reader(1)), 'a designer those of managers and users');
	pg_assert_same(' AND (user.user_role > 2)', ws_record_search_scope('user_account', $reader(2)), 'a manager no administrator');
	pg_assert_same(' AND (0 = 1)', ws_record_search_scope('user_account', $reader(3)), 'the user role none');

	pg_assert_same('', ws_record_search_scope('contact', $reader(2)));
	pg_assert_same(' AND ' . pg_contact_owner_sql(9, 'contacts.id'), ws_record_search_scope('contact', $reader(3)), 'the contacts of their groups');

	pg_assert_same('', ws_record_search_scope('form', $reader(2)));
	pg_assert_same(' AND (page.page_folder IN (3, 7))', ws_record_search_scope('form', $reader(3)), 'the submissions of forms in their folders');

	pg_assert_same(" AND orders.status <> 'incomplete'", ws_record_search_scope('order', $reader(0)));
	pg_assert_same(' AND (0 = 1)', ws_record_search_scope('nope', $reader(0)), 'an unknown kind finds nothing');

	// What asks the database is read from source.
	$source = pg_test_function_source('ws_record_search_scope');
	pg_assert_contains("pg_page_judged_folder_sql(\$reader['folder_ids'] ?? get_folders_that_user_has_access_to((int) \$reader['id'])) : '') . pg_designer_not_binned_sql('page.page_folder')", $source, 'pages by the folder that judges them, none binned');
	pg_assert_contains("\$folder('files.folder') . pg_designer_not_binned_sql('files.folder')", $source, 'files by folder, none binned');
	pg_assert_contains("(\$role > 1) ? ' AND files.design = 0'", $source, 'design files for designers');
	pg_assert_contains("waf_table_has_column('files', 'erp_doc_type')", $source, 'ERP column guarded');
	pg_assert_contains("files.erp_doc_type = ''", $source, 'ERP-kept documents left out');
	pg_assert_contains("pg_volunteer_doc_files_sql('files.name')", $source, 'volunteer documents left out');
	pg_assert_contains("pg_catalog_bin_live_sql('products')", $source, 'no binned product');
	pg_assert_contains("pg_catalog_bin_live_sql('product_groups')", $source, 'no binned group');
	pg_assert_contains("bookings.status <> 'held'", $source, 'no held booking');
	pg_assert_contains('pg_booking_agenda_scope_sql($scope)', $source, 'the bookings of their agenda');
}

// Neither box keeps a table, column or address of these kinds of its own.
function test_search_shared_kinds_both_boxes_read_the_list()
{
	if (!search_shared_record_kinds_test_ready()) {
		return;
	}

	$panel = pg_test_function_source('pg_panel_backend_search');
	$workspace = pg_test_function_source('ws_ref_search');

	pg_assert_contains('pg_panel_search_record_sql($kind, $search, $turkish) . ws_record_search_scope($kind, $reader)', $panel, 'the panel');
	pg_assert_contains('ws_ref_search_where($viewer, $type, $query)', $workspace, 'the Workspace');
	$workspace .= pg_test_function_source('ws_ref_search_where');
	pg_assert_contains('ws_record_search_scope($type, $viewer)', $workspace, 'the Workspace');
	pg_assert_contains('ws_record_search_where($type, $query,', $workspace, 'the Workspace');

	foreach (array('page', 'file', 'user_account', 'product', 'product_group', 'offer', 'order', 'contact', 'booking') as $kind) {
		pg_assert_true((bool) preg_match("/\\\$find\(\s*'" . $kind . "'/", $panel), 'the panel finds the kind ' . $kind);
	}

	foreach (array('page', 'files', 'user', 'products', 'product_groups', 'offers', 'orders', 'contacts', 'bookings', 'forms') as $table) {
		pg_assert_same(0, preg_match('/FROM ' . $table . '\s+(?!WHERE files\.id)/', $panel), 'the panel names no table ' . $table);
		pg_assert_same(0, preg_match('/FROM ' . $table . '\b/', $workspace), 'the Workspace names no table ' . $table);
	}

	$resolve = pg_test_function_source('ws_refs_resolve');

	foreach (array('order', 'product', 'product_group', 'offer', 'contact', 'user_account', 'form', 'booking') as $kind) {
		pg_assert_contains("ws_record_address('" . $kind . "'", $resolve, 'a tag opens the same screen: ' . $kind);
	}
}

// Nothing of a feature switched off in Site Settings is offered, in either
// box; a feature that is not known to be on counts as off.
function test_search_shared_kinds_closed_feature()
{
	if (!function_exists('ws_record_module_on')) {
		pg_assert_true(false, 'ws_record_module_on() is missing');

		return;
	}

	$modules = array_filter(array_map(function ($entry) {
		return $entry['module'];
	}, ws_record_kinds()), 'strlen');

	pg_assert_same(array(
		'order' => 'ECOMMERCE', 'product' => 'ECOMMERCE', 'product_group' => 'ECOMMERCE', 'offer' => 'ECOMMERCE', 'cart_quote' => 'ECOMMERCE',
		'erp_account' => 'ERP_ENABLED', 'invoice' => 'ERP_ENABLED', 'waybill' => 'ERP_ENABLED', 'label' => 'ECOMMERCE', 'receipt' => 'ERP_ENABLED', 'edoc' => 'ERP_ENABLED', 'erp_quote' => 'ERP_ENABLED',
		'form' => 'FORMS', 'calendar_event' => 'CALENDARS', 'booking' => 'CALENDARS',
	), $modules, 'the feature of each kind');

	foreach ($modules as $kind => $module) {
		pg_assert_same(defined($module) && (constant($module) == true), ws_record_module_on($kind), $kind);
	}

	pg_assert_true(ws_record_module_on('page') && ws_record_module_on('contact'), 'a kind of no feature is always found');
	pg_assert_contains('!ws_record_module_on($type)', pg_test_function_source('ws_ref_search'), 'the Workspace asks');

	$panel = pg_test_function_source('pg_panel_backend_search');
	pg_assert_contains('if (!ws_record_module_on($kind))', $panel, 'the panel asks');

	foreach (array('ecommerce', 'forms') as $gate) {
		pg_assert_contains("if (\$gate['" . $gate . "']) {", $panel, 'the records under the rule of the chips: ' . $gate);
	}

	pg_assert_same('CALENDARS', ws_panel_record_kinds()['calendar']['module'], 'calendars');
}
