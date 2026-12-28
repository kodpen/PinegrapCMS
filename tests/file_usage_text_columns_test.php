<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the texts a file's "Where used" searches
 * (includes/explorer/handle_file_usage.php): the list names every column
 * that can hold a link to a file, each one exists in the install schema, and
 * the handler lists the record and links it where its screen opens.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The columns of each table of the install schema.
function file_usage_text_test_schema()
{
	static $schema = null;

	if ($schema !== null) {
		return $schema;
	}

	$schema = array();
	$table = '';

	foreach (file(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql') as $line) {
		if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`(\w+)`/', $line, $match)) {
			$table = $match[1];
		} elseif (($table !== '') && preg_match('/^\s+`(\w+)` /', $line, $match)) {
			$schema[$table][] = $match[1];
		}
	}

	return $schema;
}

// Every text that can hold a link to a file, by its table.
function test_file_usage_text_columns_name_them_all()
{
	pg_assert_same(array(
		'pregion' => array('pregion_content'),
		'cregion' => array('cregion_content'),
		'dregion' => array('dregion_code'),
		'login_regions' => array('not_logged_in_header', 'not_logged_in_footer', 'logged_in_header', 'logged_in_footer'),
		'page' => array('page_tree_code', 'page_tree_json', 'page_meta_tags', 'custom_jsonld', 'system_region_header', 'system_region_footer', 'page_custom_css', 'page_custom_js', 'comments_message', 'comments_disallow_new_comment_message'),
		'style' => array('style_code', 'style_head', 'style_tree_json', 'style_custom_css', 'style_custom_js', 'style_meta_tags'),
		'shared_components' => array('tree_json'),
		'system_theme_css_rules' => array('value'),
		'custom_form_pages' => array('submitter_email_body', 'administrator_email_body', 'confirmation_message', 'return_message'),
		'express_order_pages' => array('order_receipt_email_header', 'order_receipt_email_footer'),
		'order_preview_pages' => array('order_receipt_email_header', 'order_receipt_email_footer'),
		'form_list_view_pages' => array('layout', 'search_advanced_layout', 'header', 'footer'),
		'form_item_view_pages' => array('layout'),
		'form_fields' => array('information'),
		'menu_items' => array('link_url'),
		'auto_dialogs' => array('url'),
		'products' => array('image_name', 'full_description', 'details', 'short_description', 'order_receipt_message', 'out_of_stock_message', 'add_comment_message', 'gift_card_email_body', 'code'),
		'offers' => array('description', 'upsell_message'),
		'product_groups' => array('image_name', 'full_description', 'details', 'short_description', 'code'),
		'calendar_events' => array('full_description', 'notes', 'no_remaining_spots_message'),
		'email_campaigns' => array('body'),
		'email_campaign_profiles' => array('body'),
		'ads' => array('content', 'caption'),
		'config' => array('custom_css', 'opt_in_label', 'ecommerce_product_restriction_message', 'ecommerce_no_shipping_methods_message', 'ecommerce_preinfo_template', 'ecommerce_contract_template', 'cookie_consent_policy_url', 'custom_jsonld', 'additional_sitemap_content', 'additional_robots_content', 'additional_llms_content'),
		'config_text' => array('value'),
	), pg_explorer_file_usage_text_columns());
}

// A column the schema does not have is skipped without a word, so a wrong
// name would leave its text unread.
function test_file_usage_text_columns_exist()
{
	$schema = file_usage_text_test_schema();

	foreach (pg_explorer_file_usage_text_columns() as $table => $columns) {
		pg_assert_same(array(), array_values(array_diff($columns, $schema[$table] ?? array())), $table);
	}
}

// Runs the handler for guide.pdf (file 12) as a viewer of the role, on a
// fake db layer: a read of a table answers its row when it asks for the
// column that names the file.
function file_usage_text_test_answer($role, $rows)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$schema = ' . var_export(file_usage_text_test_schema(), true) . ';
$rows = ' . var_export($rows, true) . ';
$user = array("id" => 5, "role" => ' . (int) $role . ', "manage_emails" => false, "manage_forms" => false, "publish_calendar_events" => false);
' . <<<'PHP'
define('ECOMMERCE', true);
define('ADS', true);
define('USER_MANAGE_ECOMMERCE', $user['role'] < 3);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function escape_like($text) { return addcslashes($text, '\\%_'); }
function respond($answer) { echo json_encode($answer); exit; }
function pg_explorer_file_row($id) { return array('id' => $id, 'name' => 'guide.pdf', 'folder' => 1); }
function pg_explorer_folder_visible($folder, $folders) { return true; }
function check_edit_access($folder) { return (int) $folder === 1; }
function pg_folder_hidden($id, $person = null) { return false; }
function validate_calendars_access($user, $quiet) { return false; }
function validate_calendar_event_access($id) { return false; }
function validate_contacts_access($user, $quiet) { return false; }
function get_items_user_can_edit($kind, $id) { return array(4); }
function pg_widget_load($family) { }
function pg_gal_file_is_photo($file) { return false; }
function pg_fv_pages_listing_file($file) { return array(); }
function pg_geo_sort_by_label($rows, $key) { uasort($rows, function ($a, $b) use ($key) { return strcmp($a[$key], $b[$key]); }); return array_values($rows); }
function db_q($sql, $values) { return false; }
function pg_schema_has($table, $column = null) { return true; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }

function db_items($sql) {
	if (preg_match('/^SHOW COLUMNS FROM (\w+)/', $sql, $match)) {
		return array_map(function ($column) { return array('Field' => $column); }, $GLOBALS['schema'][$match[1]] ?? array());
	}

	if (!preg_match('/\sFROM\s+(\w+)/', $sql, $match)) {
		return array();
	}

	$out = array();

	foreach ($GLOBALS['rows'] as $row) {
		if (($row['table'] === $match[1]) && preg_match($row['asks'], $sql)) {
			$out[] = $row['row'];
		}
	}

	return $out;
}

require PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php';

pg_explorer_handle_file_usage('explorer_file_usage', array('file_id' => 12), $user, array());
PHP
	);
}

// One record of every text added beside the descriptions: each is listed
// under its kind, and linked where its screen opens.
function test_file_usage_lists_each_text()
{
	$like = function ($column) {
		return '/\b' . $column . " LIKE '%guide\\.pdf%'/";
	};
	$page = array('page_id' => 7, 'page_name' => 'contact', 'page_folder' => 1);
	$rows = array(
		array('table' => 'products', 'asks' => $like('order_receipt_message'), 'row' => array('id' => 31, 'name' => 'Software', 'short_description' => 'A download')),
		array('table' => 'product_groups', 'asks' => $like('full_description'), 'row' => array('id' => 32, 'name' => 'Downloads')),
		array('table' => 'login_regions', 'asks' => $like('logged_in_header'), 'row' => array('id' => 33, 'name' => 'members')),
		array('table' => 'custom_form_pages', 'asks' => $like('confirmation_message'), 'row' => $page),
		array('table' => 'form_list_view_pages', 'asks' => $like('header'), 'row' => $page),
		array('table' => 'order_preview_pages', 'asks' => $like('order_receipt_email_footer'), 'row' => array('page_id' => 8, 'page_name' => 'checkout', 'page_folder' => 2)),
		array('table' => 'form_fields', 'asks' => $like('information'), 'row' => array('id' => 34, 'name' => 'upload', 'form_type' => 'custom', 'page_name' => 'contact', 'page_folder' => 1)),
		array('table' => 'menu_items', 'asks' => $like('link_url'), 'row' => array('id' => 35, 'name' => 'Price list', 'menu_id' => 4, 'menu_name' => 'main')),
		array('table' => 'auto_dialogs', 'asks' => $like('url'), 'row' => array('id' => 36, 'name' => 'Welcome')),
		array('table' => 'email_campaign_profiles', 'asks' => $like('body'), 'row' => array('id' => 37, 'name' => 'After an order', 'created_user_id' => 5)),
		array('table' => 'system_theme_css_rules', 'asks' => $like('value'), 'row' => array('id' => 38, 'name' => 'site.css')),
		array('table' => 'short_links', 'asks' => "/destination_type = 'file' AND short_links\\.file_id = '12'/", 'row' => array('id' => 39, 'name' => 'guide')),
		array('table' => 'config', 'asks' => $like('ecommerce_contract_template'), 'row' => array('ecommerce_contract_template' => '1', 'custom_css' => '0')),
	);

	$answer = file_usage_text_test_answer(1, $rows);

	if ($answer === null) {
		return;
	}

	pg_assert_same('success', $answer['status'] ?? '', (string) ($answer['error'] ?? ''));

	$listed = array();

	foreach ($answer['groups'] as $group) {
		foreach ($group['items'] as $item) {
			$listed[$group['label']][] = array($item['name'], $item['note'], $item['url']);
		}
	}

	ksort($listed);

	pg_assert_same(array(
		'Auto Dialogs' => array(array('Welcome', '', 'edit_auto_dialog.php?id=36')),
		'Campaign Profiles' => array(array('After an order', '', 'edit_email_campaign_profile.php?id=37')),
		'Form Fields' => array(array('upload', 'contact', 'edit_field.php?id=34')),
		'Login Regions' => array(array('members', '', 'edit_login_region.php?id=33')),
		'Menu Items' => array(array('Price list', 'main', 'edit_menu_item.php?id=35')),
		'Page Settings' => array(array('checkout', '', ''), array('contact', '', 'edit_page.php?id=7')),
		'Product Groups' => array(array('Downloads', '', 'edit_product_group.php?id=32')),
		'Products' => array(array('Software', 'A download', 'edit_product.php?id=31')),
		'Settings' => array(array('Distance Sales Contract', '', '')),
		'Short Links' => array(array('/guide', '', 'edit_short_link.php?id=39')),
		'Themes' => array(array('site.css', '', 'edit_theme_css.php?id=38')),
	), $listed);
	pg_assert_same(12, $answer['total'], 'a page named by two settings counts once');
}

// A person with file access only reads the names and gets a link where the
// screen admits them: their own menu, their own page's field.
function test_file_usage_texts_link_for_a_user()
{
	$like = function ($column) {
		return '/\b' . $column . " LIKE '%guide\\.pdf%'/";
	};
	$rows = array(
		array('table' => 'login_regions', 'asks' => $like('logged_in_header'), 'row' => array('id' => 33, 'name' => 'members')),
		array('table' => 'form_fields', 'asks' => $like('information'), 'row' => array('id' => 34, 'name' => 'upload', 'form_type' => 'custom', 'page_name' => 'contact', 'page_folder' => 1)),
		array('table' => 'form_fields', 'asks' => $like('information'), 'row' => array('id' => 40, 'name' => 'engraving', 'form_type' => 'product', 'page_name' => null, 'page_folder' => null)),
		array('table' => 'menu_items', 'asks' => $like('link_url'), 'row' => array('id' => 35, 'name' => 'Price list', 'menu_id' => 4, 'menu_name' => 'main')),
		array('table' => 'menu_items', 'asks' => $like('link_url'), 'row' => array('id' => 41, 'name' => 'Staff', 'menu_id' => 6, 'menu_name' => 'staff')),
		array('table' => 'auto_dialogs', 'asks' => $like('url'), 'row' => array('id' => 36, 'name' => 'Welcome')),
		array('table' => 'email_campaign_profiles', 'asks' => $like('body'), 'row' => array('id' => 37, 'name' => 'After an order', 'created_user_id' => 5)),
	);

	$answer = file_usage_text_test_answer(3, $rows);

	if ($answer === null) {
		return;
	}

	pg_assert_same('success', $answer['status'] ?? '', (string) ($answer['error'] ?? ''));

	$links = array();

	foreach ($answer['groups'] as $group) {
		foreach ($group['items'] as $item) {
			$links[$item['name']] = $item['url'];
		}
	}

	ksort($links);

	pg_assert_same(array(
		'After an order' => '',
		'Price list' => 'edit_menu_item.php?id=35',
		'Staff' => '',
		'Welcome' => '',
		'engraving' => '',
		'members' => '',
		'upload' => 'edit_field.php?id=34',
	), $links);
}
