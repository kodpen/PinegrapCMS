<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_page_for_visitor() (includes/fn/page_answer.php) and
 * pg_catalog_address_gone() (includes/fn/classic_catalog.php) over pages,
 * folders, products and product groups held in arrays, with the real folder
 * access of includes/authentication.php. Prints the outcomes as JSON after
 * @@RESULT@@.
 *
 * Usage: php page_answer_run.php guest|chosen-guest|member|member-in|manager
 *
 * Not a test file: tests/page_answer_test.php runs it as a process of its
 * own, because it declares its own database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */


if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$who = (string) ($argv[1] ?? 'guest');

// Folder id => parent, access type, archived. 90 is the Recycle Bin.
$GLOBALS['run_folders'] = array(
	1 => array(0, 'public', '0'),
	2 => array(1, 'registration', '0'),
	3 => array(1, 'private', '0'),
	4 => array(1, 'membership', '0'),
	5 => array(1, 'guest', '0'),
	6 => array(1, 'public', '1'),
	90 => array(1, 'public', '0'),
	91 => array(90, 'public', '0'),
);

// Page id => name, type, folder: 10 + the folder's id is its catalog page.
$GLOBALS['run_pages'] = array(500 => array('about', 'standard', 1), 501 => array('apply', 'standard', 1));

foreach ($GLOBALS['run_folders'] as $id => $folder) {
	$GLOBALS['run_pages'][10 + $id] = array('shop-' . $id, 'catalog', $id);
}

// Address => id, enabled.
$GLOBALS['run_groups'] = array('chairs' => array(1, '1'), 'old-chairs' => array(2, '0'), 'empty-set' => array(3, '1'), 'set' => array(4, '1'));
$GLOBALS['run_products'] = array('lamp' => array('id' => '7', 'type' => 'product', 'enabled' => '1'), 'old-lamp' => array('id' => '8', 'type' => 'product', 'enabled' => '0'));
$GLOBALS['run_term'] = '';
$GLOBALS['run_shop_off'] = false;
$GLOBALS['run_seo'] = false;

function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }
function waf_config_row() { return array('recycle_folder_id' => '90'); }
function pg_shop_off() { return $GLOBALS['run_shop_off']; }
function pg_seo_rendering() { return $GLOBALS['run_seo']; }
function get_layout_type($page_id) { return 'system'; }
function pg_catalog_search_term($page_id, $layout_type) { return $GLOBALS['run_term']; }

// No page lists a product group here (catalog_reach.php), and its answer is
// neither read from the site's own file nor kept there.
define('VERSION', 'test');
function pg_folder_hidden($id, $person = null) { return false; }
function pg_page_cache_generation() { return -1; }
function pg_page_cache_held_lock($lock = null) { return null; }
function pg_page_cache_lock($file) { return false; }
function pg_page_off_site_folder_ids() { return array(); }
function pg_page_view_access($page_id, $folder_id, $always = false) { return check_view_access($folder_id, $always); }
function pg_schema_has($table) { return false; }

function db_items($sql)
{
	if (preg_match("/FROM aclfolder WHERE aclfolder_user = '(\d+)'/", $sql, $match)) {
		return (($GLOBALS['who'] === 'member-in') && ($match[1] === '7'))
			? array(array('aclfolder_folder' => '3', 'rights' => '1', 'expiration_date' => '0000-00-00')) : array();
	}

	// pg_cart_region_page_drawn(): the cart page is named after its folder.
	if (preg_match("/^SELECT page_id, page_folder FROM page WHERE page_name IN \('cart-(\d+)'\)/", $sql, $match)) {
		return array(array('page_id' => 10 + $match[1], 'page_folder' => $match[1]));
	}

	if (strpos($sql, 'folder_parent') === false) {
		return array();
	}

	$rows = array();

	foreach ($GLOBALS['run_folders'] as $id => $folder) {
		$rows[] = array('folder_id' => (string) $id, 'folder_parent' => (string) $folder[0], 'folder_access_control_type' => $folder[1]);
	}

	return $rows;
}

function db_item($sql)
{
	if (preg_match("/FROM page\s.*page_id = '(\d+)'.*page_type = '([^']*)'/s", $sql, $match)) {
		$page = $GLOBALS['run_pages'][(int) $match[1]] ?? null;
		// Page 501 is a designed page with a custom form's settings.
		$settings = ($match[1] === '501') && (strpos($sql, 'FROM custom_form_pages ') !== false);

		return ($page && (($page[1] === $match[2]) || $settings)) ? array('page_id' => $match[1], 'page_name' => $page[0], 'page_folder' => (string) $page[2], 'folder_archived' => $GLOBALS['run_folders'][$page[2]][2]) : null;
	}

	if (preg_match("/FROM product_groups WHERE address_name = '([^']*)'/", $sql, $match)) {
		$group = $GLOBALS['run_groups'][$match[1]] ?? null;

		return $group ? array('id' => (string) $group[0], 'enabled' => $group[1]) : null;
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_value($sql)
{
	// pg_catalog_set_off_sale(): group 3 is a set with nothing on sale.
	if (preg_match("/WHERE \(id = '(\d+)'\) AND NOT/", $sql, $match)) {
		return ($match[1] === '3') ? '3' : null;
	}

	if (strpos($sql, 'parent_id =') !== false) {
		return null;
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function get_catalog_item_from_url()
{
	$address = (string) substr($_GET['page'], strpos($_GET['page'], '/') + 1);

	if (isset($GLOBALS['run_groups'][$address])) {
		return array('id' => (string) $GLOBALS['run_groups'][$address][0], 'type' => 'product group', 'enabled' => $GLOBALS['run_groups'][$address][1]);
	}

	return $GLOBALS['run_products'][$address] ?? array('id' => '', 'type' => '', 'enabled' => '');
}

$signed_in = in_array($who, array('member', 'member-in', 'manager'), true);
define('USER_LOGGED_IN', $signed_in);
define('USER_ID', $signed_in ? 7 : 0);
define('USER_ROLE', ($who === 'manager') ? 2 : 3);
define('USER_MEMBER', $who === 'member-in');
$_SESSION = ($who === 'chosen-guest') ? array('software' => array('guest' => true)) : array();

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_header_late.php');

$result = array('pages' => array(), 'gone' => array());

foreach (array(11, 12, 13, 14, 15, 16, 100, 101, 500, 999, 0, '', '11x', '11 ', null, array(11)) as $page_id) {
	$page = pg_page_for_visitor($page_id, 'catalog');
	$result['pages'][json_encode($page_id)] = ($page === null) ? null : $page['page_name'];
	$page = pg_page_for_visitor($page_id, 'catalog', true);
	$result['sent on'][json_encode($page_id)] = ($page === null) ? null : $page['page_name'];
}

$result['designed'] = array(
	pg_page_for_visitor(501, 'custom form')['page_name'] ?? null,
	pg_page_for_visitor(501, 'catalog')['page_name'] ?? null,
	pg_page_for_visitor(500, 'custom form')['page_name'] ?? null,
);

foreach (array('chairs', 'old-chairs', 'empty-set', 'set', 'lamp', 'old-lamp', 'nothing') as $address) {
	$_GET = array('page' => 'shop/' . $address);

	foreach (array('catalog', 'catalog detail', 'standard') as $type) {
		$result['gone'][$type][$address] = pg_catalog_address_gone($type, 11);
	}
}

$_GET = array('page' => 'shop');
$result['bare'] = array(pg_catalog_address_gone('catalog', 11), pg_catalog_address_gone('catalog detail', 11));
$_GET = array('page' => 'shop', 'from' => 'control_panel');
$result['panel'] = pg_catalog_address_gone('catalog detail', 11);
$_GET = array();
$result['root'] = array(pg_catalog_address_gone('catalog', 11), pg_catalog_address_gone('catalog detail', 11));
$_GET = array('page' => 'shop/old-chairs');
$GLOBALS['run_term'] = 'chair';
$result['search'] = pg_catalog_address_gone('catalog', 11);
$GLOBALS['run_term'] = '';
$GLOBALS['run_shop_off'] = true;
$result['shop off'] = pg_catalog_address_gone('catalog', 11);
$GLOBALS['run_shop_off'] = false;
$GLOBALS['run_seo'] = true;
$result['seo'] = pg_catalog_address_gone('catalog', 11);

foreach (array_keys($GLOBALS['run_folders']) as $folder) {
	$result['region'][$folder] = pg_region_page_shown(10 + $folder, $folder);
	$result['region sent'][$folder] = pg_region_page_shown(10 + $folder, $folder, true);
	$result['cart region'][$folder] = pg_cart_region_page_drawn('<main><system>cart-' . $folder . '</system></main>', 'standard');
}

echo '@@RESULT@@' . json_encode($result);
