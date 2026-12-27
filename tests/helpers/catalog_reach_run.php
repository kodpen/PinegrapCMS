<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the shop's doors as one visitor over a stored site in SQLite, in a
 * process of its own, for tests/catalog_reach_test.php. The folder it is given
 * holds the site and the kept answer, so two runs are two requests of one
 * site. The answer is one JSON object.
 *
 * catalog_reach_run.php <folder> <visitor> [notice]
 *
 * With "notice" the answer is what the panel tells this person of each group
 * (g3) and product (p21), and the queries the last one took.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace {
	if (PHP_SAPI !== 'cli') {
		exit;
	}

	error_reporting(E_ALL);
	set_error_handler(function ($level, $message, $file, $line) {
		if (!(error_reporting() & $level)) {
			return false;
		}

		throw new ErrorException($message, 0, $level, $file, $line);
	});

	$source = dirname(dirname(__DIR__)) . '/pinegrap';
	$site = $argv[1];

	// The doors load the rule from here; what it keeps is written here.
	foreach (array('/includes/fn', '/data/cache') as $directory) {
		if (!is_dir($site . $directory)) {
			mkdir($site . $directory, 0775, true);
		}
	}

	define('PG_FUNCTIONS_DIR', $site);
	define('VERSION', '1.0');
	define('PG_PAGE_CACHE_LOCK_SECONDS', 30);
	copy($source . '/includes/fn/catalog_reach.php', $site . '/includes/fn/catalog_reach.php');

	$visitors = array(
		'guest' => null,
		'member' => array(7, 3),
		'stranger' => array(8, 3),
		'staff' => array(9, 2),
	);

	if ($visitors[$argv[2]]) {
		define('USER_LOGGED_IN', true);
		define('USER_ID', $visitors[$argv[2]][0]);
		define('USER_ROLE', $visitors[$argv[2]][1]);
		define('USER_MEMBER', false);
	}

	$pdo = new PDO('sqlite:' . $site . '/site.sqlite');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$asked = array();

	function e($value) { return str_replace("'", "''", (string) $value); }
	function escape($value) { return e($value); }
	function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }

	function lang($text)
	{
		if (!is_array($text)) {
			return $text;
		}

		foreach ($text['vars'] as $index => $value) {
			$text['string'] = str_replace('{var:' . ($index + 1) . '}', $value, $text['string']);
		}

		return $text['string'];
	}


	// LIKE has no escape character in SQLite until one is named.
	function db_items($sql)
	{
		global $pdo, $asked;
		$asked[] = $sql;

		return $pdo->query(str_replace('\\_', '_', $sql))->fetchAll(PDO::FETCH_ASSOC);
	}

	function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
	function db_values($sql) { return array_map('current', db_items($sql)); }
	function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
	function db($sql) { return db_value($sql); }
	function db_page_items($sql) { return db_items($sql); }
	function db_page_value($sql) { return db_value($sql); }
	function db_page_item($sql) { return db_item($sql); }

	function pg_schema_has($table, $column = '') { return true; }
	function pg_page_cache_generation() { return (int) db_value('SELECT page_cache_generation FROM config'); }
	function pg_page_revision_settings_kept($id) { return db_values('SELECT settings_json FROM page_revisions WHERE page_id = ' . (int) $id); }
	function pg_page_off_site_folder_ids() { return array_merge(pg_recycle_bin_folder_ids(), array(91)); }
	function pg_recycle_bin_folder_ids() { return array_map('intval', db_values('SELECT folder_id FROM folder WHERE folder_id = 90 OR folder_parent = 90')); }
	function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' NOT IN (' . implode(',', pg_recycle_bin_folder_ids()) . ')'; }
	function pg_recycle_bin_folder_id() { return 90; }
	function pg_widget_load($family) {}
	function pg_page_draft_judged_folders() { return array(); }
	function pg_folder_hidden($id, $person = null) { return false; }
	function pg_folder_rooms() { return array(); }
	function pg_multi_page_design_ready() { return true; }
	function pg_page_edit_url($page) { return 'edit_page.php?id=' . $page['page_id']; }
	function pg_row_shown_name($name, $id, $folder_id, $bin_id) { return ((int) $folder_id === $bin_id) ? str_replace('-parked', '', $name) : $name; }
	function get_folders_that_user_has_access_to($user_id) { return CatalogReachDoors\get_folders_that_user_has_access_to($user_id); }
	function pg_page_tree_sql_expr() { return "COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json)"; }

	/** The source of the named functions, as the file declares them. */
	function catalog_reach_run_source($file, array $names)
	{
		$text = str_replace("\r\n", "\n", (string) file_get_contents($file));
		$code = '';

		foreach ($names as $name) {
			if (!preg_match('/^function ' . $name . '\(.*?^\}$/ms', $text, $match)) {
				throw new Exception($name . '() is not in ' . basename($file));
			}

			$code .= $match[0] . "\n";
		}

		return $code;
	}

	$fn = $source . '/includes/fn/';
	require $source . '/includes/authentication.php';
	eval(catalog_reach_run_source($fn . 'page_cache.php', array('pg_page_cache_held_lock', 'pg_page_cache_lock', 'pg_page_cache_write', 'pg_page_cache_unlock')));
	eval(catalog_reach_run_source($fn . 'seo.php', array('pg_page_tree_json')));
	eval(catalog_reach_run_source($fn . 'widget_helpers.php', array('pg_sw_widget_page_index', 'pg_sw_page_widgets', 'pg_sw_page_widget', 'pg_sw_tree_shared_ids')));
	eval(catalog_reach_run_source($fn . 'widgets_catalog.php', array('_pg_catalog_group_subtree_ids')));
	eval(catalog_reach_run_source($fn . 'product_feeds.php', array('pg_product_feed_catalog_roots')));
}

// The doors, with the few functions around them that ask for a whole site.
namespace CatalogReachDoors {
	function db_q($sql, $values)
	{
		$statement = $GLOBALS['pdo']->prepare($sql);
		$statement->execute($values);

		return new \ArrayIterator($statement->fetchAll(\PDO::FETCH_ASSOC));
	}

	class db { public static $con = null; }

	function mysqli_query($con, $sql) { return db_q($sql, array()); }
	function mysqli_num_rows($rows) { return count($rows); }
	function mysqli_fetch_assoc($rows) { $row = $rows->current(); $rows->next(); return $row; }
	function output_error($text) { throw new \Exception($text); }
	function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
	function pg_product_preorder_ready() { return false; }
	function pg_preorder_select_sql($table, $ready) { return ''; }
	function pg_track_content($type, $id) {}
	function pg_seo_rendering() { return !empty($GLOBALS['background']); }
	function pg_catalog_set_on_sale_sql() { return '(1 = 1)'; }
	function _pg_catalog_rss_product_columns() { return 'products.id, products.address_name'; }
	function pg_wishlist_ready() { return true; }
	function pg_wishlist_owner($create) { return array(); }
	function pg_wishlist_owner_sql($owner) { return '(1 = 1)'; }
	function pg_catalog_open_group($group) { return $group; }

	eval('namespace CatalogReachDoors;' . \catalog_reach_run_source($fn . 'content.php', array('pg_catalog_address_from_page_parameter', 'get_catalog_item_from_url'))
		. \catalog_reach_run_source($fn . 'widgets_catalog.php', array('_pg_catalog_listing_resolve_active_group', '_pg_catalog_item_resolve_product', '_civ_select_group_id'))
		. \catalog_reach_run_source($fn . 'classic_catalog_pages.php', array('pg_catalog_browse_sources'))
		. \catalog_reach_run_source($fn . 'wishlist.php', array('pg_wishlist_product_live_sql', 'pg_wishlist_product_ok', 'pg_wishlist_ids')));

	if (isset($argv[3]) && ($argv[3] === 'notice')) {
		eval('namespace CatalogReachDoors;' . \catalog_reach_run_source($fn . 'auth.php', array('get_folders_that_user_has_access_to', 'get_child_folders')));
		require_once \PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php';
		$person = array('id' => $visitors[$argv[2]][0], 'role' => $visitors[$argv[2]][1]);
		$answer = array();

		foreach (array('g' => 'product group', 'p' => 'product') as $letter => $type) {
			foreach (\db_values('SELECT id FROM ' . (($letter === 'g') ? 'product_groups' : 'products')) as $id) {
				$asked = array();
				$text = \pg_catalog_reach_notice($type, $id, $person);

				if ($text !== '') {
					$answer[$letter . $id] = $text;
				}

				$answer['asked'] = count($asked);
			}
		}

		echo json_encode($answer);
		exit;
	}

	$answer = array('listing' => array(), 'view' => array(), 'classic' => array(), 'wish' => array());
	$sort = function (array $ids) {
		$ids = array_map('intval', $ids);
		sort($ids);

		return $ids;
	};
	$products = $sort(\db_values('SELECT id FROM products'));
	$groups = $sort(\db_values('SELECT id FROM product_groups'));

	foreach ($groups as $id) {
		$_GET['page'] = 'shop/g' . $id;

		if (_pg_catalog_listing_resolve_active_group(0, $_GET['page']) === $id) {
			$answer['listing'][] = $id;
		}

		get_catalog_item_from_url(true);

		if ((int) get_catalog_item_from_url()['id'] === $id) {
			$answer['classic'][] = 'g' . $id;
		}

		if (_pg_catalog_item_resolve_product(0)) {
			$answer['view'][] = 'g' . $id;
		}
	}

	foreach ($products as $id) {
		$_GET['page'] = 'product/p' . $id;

		if (_pg_catalog_item_resolve_product(0)) {
			$answer['view'][] = 'p' . $id;
		}

		get_catalog_item_from_url(true);

		if ((int) get_catalog_item_from_url()['id'] === $id) {
			$answer['classic'][] = 'p' . $id;
		}

		if (pg_wishlist_product_ok($id)) {
			$answer['wish'][] = $id;
		}
	}

	// A background pass names the product it scores its page with.
	$GLOBALS['background'] = true;
	$_GET['page'] = 'product/p21';
	get_catalog_item_from_url(true);
	$answer['background'] = get_catalog_item_from_url()['name'];
	$GLOBALS['background'] = false;

	$answer['wish_list'] = $sort(pg_wishlist_ids());
	$below = pg_catalog_browse_sources(7);
	$answer['below'] = array(
		'groups' => $sort(\db_values('SELECT product_groups.id ' . $below['product group'])),
		'products' => $sort(\db_values('SELECT products.id ' . $below['product'])),
	);

	require_once \PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php';
	$found = \pg_catalog_open_search_ids(array('product_groups' => $groups, 'products' => $products));
	$answer['search'] = array('groups' => $sort($found['product_groups']), 'products' => $sort($found['products']));
	$answer['closed'] = $sort(array_keys(\pg_catalog_closed_products($products)));
	$answer['mixed'] = array_column(\pg_catalog_open_items(array(
		array('id' => 3, 'type' => 'product group'), array('id' => 2, 'type' => 'product group'),
		array('id' => 21, 'type' => 'product'), array('id' => 20),
	)), 'id');
	$answer['feeds'] = \pg_product_feed_catalog_roots();
	$answer['trees_read'] = count(array_filter($GLOBALS['asked'], function ($sql) {
		return strpos($sql, 'tree_json') !== false;
	}));

	echo json_encode($answer);
}
