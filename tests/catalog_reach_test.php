<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What only a private page lists opens for those who may open that page
 * (includes/fn/catalog_reach.php): the shop's doors asked as a guest, a member
 * who may open the page, one who may not, and staff, and the saves that change
 * the answer.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

/**
 * A site of its own. Folders: 1 public, 10 private (member 7 may view), 12
 * guest, 13 registration, 14 membership, 90 the Recycle Bin, 91 Drafts.
 * 106 is in the bin from the private folder.
 * Groups below the top one: 2 on a public page; 3 on a private page's widget,
 * with 4 and the set 5 below it; 6 on a public and a private page; 7 on none,
 * with 8 below it, which a private page's order form lists. Products, by their
 * groups: 20 (2), 21 (3), 22 (4), 23 (5), 24 (3, 2), 25 (6), 26 (none), 27
 * (7), 28 (8), 29 (3, 7).
 *
 * @return array folder, PDO
 */
function _catalog_reach_site()
{
	$folder = sys_get_temp_dir() . '/pgreach' . str_replace('.', '', uniqid('', true));
	mkdir($folder);
	register_shutdown_function('_catalog_reach_remove', $folder);
	$pdo = new PDO('sqlite:' . $folder . '/site.sqlite');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$widget = function ($type, $settings) {
		return json_encode(array('regionType' => $type) + $settings);
	};
	$tree = function ($id) {
		return json_encode(array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => $id)))));
	};

	foreach (array(
		'CREATE TABLE config (page_cache_generation INTEGER, recycle_folder_id INTEGER)',
		'INSERT INTO config VALUES (1, 90)',
		'CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_parent INTEGER, folder_access_control_type TEXT)',
		"INSERT INTO folder VALUES (1, 0, 'public'), (10, 1, 'private'), (12, 1, 'guest'), (13, 1, 'registration'), (14, 1, 'membership'), (90, 1, 'private'), (91, 1, 'private')",
		'CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)',
		"INSERT INTO aclfolder VALUES (7, 10, 1, '0000-00-00')",
		'CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, parent_id INTEGER, enabled INTEGER, display_type TEXT, address_name TEXT, image_name TEXT, short_description TEXT, full_description TEXT)',
		"INSERT INTO product_groups (id, name, parent_id, enabled, display_type) VALUES (1, 'Top', 0, 1, 'browse'), (2, 'Shop', 1, 1, 'browse'), (3, 'Club', 1, 1, 'browse'),
			(4, 'Club lower', 3, 1, 'browse'), (5, 'Club set', 3, 1, 'select'), (6, 'Both', 1, 1, 'browse'), (7, 'Loose', 1, 1, 'browse'), (8, 'Loose lower', 7, 1, 'browse')",
		"UPDATE product_groups SET address_name = 'g' || id",
		'CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, enabled INTEGER DEFAULT 1, address_name TEXT, image_name TEXT, short_description TEXT, full_description TEXT, price INTEGER,
			selection_type TEXT, brand TEXT, meta_description TEXT, mpn TEXT, gtin TEXT, inventory INTEGER, inventory_quantity INTEGER, backorder INTEGER)',
		'INSERT INTO products (id) VALUES (20), (21), (22), (23), (24), (25), (26), (27), (28), (29)',
		"UPDATE products SET name = 'P' || id, address_name = 'p' || id",
		'CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER, sort_order INTEGER DEFAULT 0)',
		'INSERT INTO products_groups_xref (product, product_group) VALUES (20, 2), (21, 3), (22, 4), (23, 5), (24, 3), (24, 2), (25, 6), (27, 7), (28, 8), (29, 3), (29, 7)',
		'CREATE TABLE wishlist_items (id INTEGER PRIMARY KEY, product_id INTEGER, added_at INTEGER)',
		'INSERT INTO wishlist_items VALUES (1, 20, 1), (2, 21, 2), (3, 23, 3), (4, 26, 4)',
		'CREATE TABLE experiments (id INTEGER, page_id INTEGER, status TEXT)',
		'CREATE TABLE experiment_variants (experiment_id INTEGER, draft_page_id INTEGER)',
		'CREATE TABLE recycle_bin (id INTEGER PRIMARY KEY, item_type TEXT, item_id INTEGER, original_parent_id INTEGER)',
		"INSERT INTO recycle_bin VALUES (1, 'page', 106, 10)",
		'CREATE TABLE page_drafts (page_id INTEGER, folder_id INTEGER)',
		'CREATE TABLE page_revisions (page_id INTEGER, settings_json TEXT)',
		'CREATE TABLE style (style_id INTEGER PRIMARY KEY, style_tree_json TEXT)',
		"INSERT INTO style VALUES (1, '')",
		'CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_title TEXT, page_folder INTEGER, page_type TEXT, page_style INTEGER, page_tree_json TEXT)',
		"INSERT INTO page VALUES (100, 'shop', '', 1, 'catalog', 0, ''), (101, 'club', '', 10, 'standard', 1, '" . $tree(50) . "'), (102, 'both', '', 1, 'catalog', 0, ''),
			(103, 'both-club', '', 10, 'catalog', 0, ''), (104, 'club-form', '', 10, 'order form', 0, ''), (105, 'plain', '', 1, 'standard', 1, ''),
			(106, 'old-club', '', 90, 'catalog', 0, ''), (107, 'product', '', 1, 'standard', 1, '" . $tree(52) . "')",
		'CREATE TABLE catalog_pages (page_id INTEGER, product_group_id INTEGER)',
		'INSERT INTO catalog_pages VALUES (100, 2), (102, 6), (103, 6), (106, 3)',
		'CREATE TABLE order_form_pages (page_id INTEGER, product_group_id INTEGER)',
		'INSERT INTO order_form_pages VALUES (104, 8)',
		'CREATE TABLE shopping_cart_pages (page_id INTEGER, quick_add_product_group_id INTEGER)',
		'CREATE TABLE express_order_pages (page_id INTEGER, quick_add_product_group_id INTEGER)',
		'CREATE TABLE shared_components (id INTEGER PRIMARY KEY, system_region_config TEXT, tree_json TEXT)',
		// 51 holds the widget 50; 52, a product view, lists nothing.
		"INSERT INTO shared_components VALUES (50, '" . $widget('catalog_listing', array('product_group_id' => 3)) . "', ''), (51, '', '" . $tree(50) . "'),
			(52, '" . $widget('catalog_item_view', array('product_group_id' => 3)) . "', '')",
	) as $sql) {
		$pdo->exec($sql);
	}

	return array($folder, $pdo);
}

function _catalog_reach_remove($folder)
{
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
		$entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
	}

	@rmdir($folder);
}

/** One request of the site by the visitor: what each door opens. */
function _catalog_reach_ask($site, $visitor, $asks = '')
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/catalog_reach_run.php')
		. ' ' . escapeshellarg($site[0]) . ' ' . $visitor . ' ' . $asks . ' 2>&1');
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), $out);

	return $answer;
}

/** The site as it is made, asked once by each visitor. */
function _catalog_reach_answers()
{
	static $answers = null;

	if ($answers === null) {
		$site = _catalog_reach_site();
		$answers = array();

		foreach (array('guest', 'member', 'stranger', 'staff') as $visitor) {
			$answers[$visitor] = _catalog_reach_ask($site, $visitor);
		}
	}

	return $answers;
}

// 21, 22 and 23 (a set's own) stand below the private page's group alone; 24
// is in the shop too, 25 in a group both pages list, 26 in none, 27 in a group
// no page lists; 28 stands on a private order form; 29 in the private page's
// group and in one no page lists.
function test_catalog_reach_doors_for_those_who_may_not_open_the_page()
{
	foreach (array('guest', 'stranger') as $visitor) {
		$run = _catalog_reach_answers()[$visitor];

		pg_assert_same(array(1, 2, 6, 7), $run['listing'], $visitor . ': the listing');
		pg_assert_same(array('p20', 'p24', 'p25', 'p26', 'p27'), $run['view'], $visitor . ': the product view');
		pg_assert_same(array('g1', 'g2', 'g6', 'g7', 'p20', 'p24', 'p25', 'p26', 'p27'), $run['classic'], $visitor . ': the classic pages');
		pg_assert_same(array(20, 24, 25, 26, 27), $run['wish'], $visitor . ': what the wish list takes');
		pg_assert_same(array(20, 26), $run['wish_list'], $visitor . ': what the wish list shows');
		pg_assert_same(array('groups' => array(1, 2, 6, 7), 'products' => array(20, 24, 25, 26, 27)), $run['search'], $visitor . ': the search');
		pg_assert_same(array('groups' => array(), 'products' => array(27)), $run['below'], $visitor . ': below a group no page lists');
		pg_assert_same(array(21, 22, 23, 28, 29), $run['closed'], $visitor . ': the carts');
		pg_assert_same(array(2, 20), $run['mixed'], $visitor . ': products and groups in one list');
		pg_assert_same('P21', $run['background'], 'a background pass scores the page of the product it names');
	}
}

function test_catalog_reach_doors_for_those_who_may_open_the_page()
{
	$groups = array(1, 2, 3, 4, 5, 6, 7, 8);
	$products = array(20, 21, 22, 23, 24, 25, 26, 27, 28, 29);

	foreach (array('member', 'staff') as $visitor) {
		$run = _catalog_reach_answers()[$visitor];

		pg_assert_same($groups, $run['listing'], $visitor . ': the listing');
		pg_assert_same(array_merge(array('g5'), preg_replace('/^/', 'p', $products)), $run['view'], $visitor . ': the product view, the set too');
		pg_assert_same(array_merge(preg_replace('/^/', 'g', $groups), preg_replace('/^/', 'p', $products)), $run['classic'], $visitor . ': the classic pages');
		pg_assert_same($products, $run['wish'], $visitor . ': what the wish list takes');
		pg_assert_same(array(20, 21, 23, 26), $run['wish_list'], $visitor . ': what the wish list shows');
		pg_assert_same(array('groups' => $groups, 'products' => $products), $run['search'], $visitor . ': the search');
		pg_assert_same(array('groups' => array(8), 'products' => array(27, 29)), $run['below'], $visitor . ': below a group no page lists');
		pg_assert_same(array(), $run['closed'], $visitor . ': the carts');
		pg_assert_same(array(3, 2, 21, 20), $run['mixed'], $visitor . ': products and groups in one list');
	}
}

// The feeds follow the Catalog pages and widgets of public folders, whoever
// asks.
function test_catalog_reach_feeds_follow_public_pages()
{
	foreach (_catalog_reach_answers() as $visitor => $run) {
		pg_assert_same(array(2, 6), $run['feeds'], $visitor);
	}
}

// The page trees are read once for a content generation; what a save changes
// is there at the next request after it.
function test_catalog_reach_answer_is_renewed_by_the_saves()
{
	$site = _catalog_reach_site();
	list(, $pdo) = $site;
	$closed = function () use ($site) {
		return _catalog_reach_ask($site, 'guest')['closed'];
	};
	$save = function ($sql) use ($pdo) {
		$pdo->exec($sql);
		$pdo->exec('UPDATE config SET page_cache_generation = page_cache_generation + 1');
	};

	$pdo->exec('DELETE FROM page WHERE page_id = 106');
	pg_assert_true(_catalog_reach_ask($site, 'guest')['trees_read'] > 0, 'the first request reads the pages');
	pg_assert_same(0, _catalog_reach_ask($site, 'guest')['trees_read'], 'the next one does not');
	pg_assert_same(0, _catalog_reach_ask($site, 'member')['trees_read'], 'nor does another visitor\'s');

	$save('INSERT INTO catalog_pages VALUES (105, 4)');
	$save("UPDATE page SET page_type = 'catalog' WHERE page_id = 105");
	pg_assert_same(array(21, 23, 28, 29), $closed(), 'a page saved');

	$save("UPDATE page SET page_type = 'standard' WHERE page_id = 105");
	pg_assert_same(array(21, 22, 23, 28, 29), $closed(), 'and saved back');

	$save("UPDATE page SET page_tree_json = '" . json_encode(array('type' => 'root', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => 51))))) . "' WHERE page_id = 105");
	pg_assert_same(array(28), $closed(), 'a layout gone live, the widget inside another component');

	$save("UPDATE page SET page_tree_json = '' WHERE page_id = 105");
	$save('UPDATE product_groups SET parent_id = 2 WHERE id = 4');
	pg_assert_same(array(21, 23, 28, 29), $closed(), 'a group moved under one a public page lists');

	$save('UPDATE product_groups SET parent_id = 3 WHERE id = 4');
	$save("UPDATE shared_components SET system_region_config = '" . json_encode(array('regionType' => 'catalog_listing', 'product_group_id' => 4)) . "' WHERE id = 50");
	pg_assert_same(array(22, 28), $closed(), 'the widget\'s group changed');
}

// 28 stands in the group the private order form 104 lists, 20 in the group the
// public page 100 lists; no other page lists them.
function test_catalog_reach_a_page_put_away()
{
	$site = _catalog_reach_site();
	list(, $pdo) = $site;
	$save = function (array $statements) use ($pdo) {
		foreach ($statements as $sql) {
			$pdo->exec($sql);
		}

		$pdo->exec('UPDATE config SET page_cache_generation = page_cache_generation + 1');
	};
	// Of $product: whether it is closed to the guest and the stranger, and to
	// the member who may open the private folder.
	$check = function ($product, $closed, $when, $to_member = false) use ($site) {
		foreach (array('guest' => $closed, 'stranger' => $closed, 'member' => $to_member, 'staff' => false) as $visitor => $expected) {
			pg_assert_same($expected, in_array($product, _catalog_reach_ask($site, $visitor)['closed'], true), $when . ': ' . $visitor);
		}
	};
	$revision = function ($page_id, $folder_id) {
		return 'INSERT INTO page_revisions VALUES (' . $page_id . ", '" . json_encode(array('page_folder' => $folder_id)) . "')";
	};
	$check(28, true, 'the only page is private');

	$save(array('INSERT INTO page_drafts VALUES (104, 10)', 'UPDATE page SET page_folder = 91 WHERE page_id = 104'));
	$check(28, true, 'the only page private and in Drafts');

	$save(array("INSERT INTO recycle_bin VALUES (2, 'page', 104, 91)", 'UPDATE page SET page_folder = 90 WHERE page_id = 104'));
	$check(28, true, 'a draft in the bin');

	$save(array('DELETE FROM page_drafts', "UPDATE recycle_bin SET original_parent_id = 10 WHERE id = 2"));
	$check(28, true, 'the only page private and in the bin');

	$save(array('DELETE FROM recycle_bin WHERE id = 2'));
	$check(28, true, 'where it came from is not known', true);

	$save(array('UPDATE page SET page_folder = 10 WHERE page_id = 104'));
	$check(28, true, 'taken back');

	$save(array("INSERT INTO recycle_bin VALUES (2, 'page', 104, 10)", 'UPDATE page SET page_folder = 90 WHERE page_id = 104', 'UPDATE order_form_pages SET product_group_id = 0'));
	$check(28, false, 'the group taken off it');

	$save(array('UPDATE order_form_pages SET product_group_id = 8'));
	$check(28, true, 'and put on it again');

	$save(array('DELETE FROM recycle_bin WHERE id = 2', 'UPDATE page SET page_folder = 1 WHERE page_id = 104'));
	$check(28, false, 'made open');

	$save(array('UPDATE page SET page_folder = 10 WHERE page_id = 104', 'DELETE FROM page WHERE page_id = 104'));
	$check(28, false, 'erased');

	// 105 is private and lists the public page's group too.
	$save(array("INSERT INTO recycle_bin VALUES (3, 'page', 100, 1)", 'UPDATE page SET page_folder = 90 WHERE page_id = 100'));
	$check(20, false, 'an open page in the bin');
	pg_assert_same(array(6), _catalog_reach_ask($site, 'guest')['feeds'], 'which is in no feed');

	$save(array('INSERT INTO catalog_pages VALUES (105, 2)', "UPDATE page SET page_type = 'catalog', page_folder = 10 WHERE page_id = 105"));
	$check(20, false, 'an open page in the bin beside a private one');

	$save(array('DELETE FROM recycle_bin WHERE id = 3', 'INSERT INTO page_drafts VALUES (100, 1)', 'UPDATE page SET page_folder = 91 WHERE page_id = 100'));
	$check(20, true, 'a draft never seen on the site beside a private page');

	$save(array($revision(100, 91), $revision(100, 1)));
	$check(20, false, 'an open page in Drafts beside a private one');

	$save(array('DELETE FROM page_revisions', "UPDATE page SET page_type = 'standard' WHERE page_id = 105"));
	$check(20, false, 'an open page in Drafts alone');
}

// A designed page in the bin, which the index of the pages leaves out: 21, 22
// and 23 stand in what 101 lists.
function test_catalog_reach_a_designed_page_in_the_bin()
{
	$site = _catalog_reach_site();
	$site[1]->exec('DELETE FROM page WHERE page_id = 106');
	$site[1]->exec("INSERT INTO recycle_bin VALUES (2, 'page', 101, 10)");
	$site[1]->exec('UPDATE page SET page_folder = 90 WHERE page_id = 101');
	pg_assert_same(array(21, 22, 23, 28, 29), _catalog_reach_ask($site, 'guest')['closed']);
	pg_assert_same(array(), _catalog_reach_ask($site, 'member')['closed'], 'as it was for the member');
}

// A folder goes to the bin with its pages, and keeps its own access or that of
// the folder it hung in. 20 stands on its page alone, 24 on the private page
// too.
function test_catalog_reach_a_folder_in_the_bin()
{
	$with_20 = array(20, 21, 22, 23, 24, 28, 29);
	$without_20 = array(21, 22, 23, 28, 29);

	foreach (array(array('private', 1, $with_20), array('', 10, $with_20), array('public', 1, $without_20), array('', 1, $without_20)) as $case) {
		list($access, $parent, $expected) = $case;
		$site = _catalog_reach_site();
		$site[1]->exec("INSERT INTO folder VALUES (20, 90, '" . $access . "')");
		$site[1]->exec("INSERT INTO recycle_bin VALUES (2, 'folder', 20, " . $parent . ')');
		$site[1]->exec('UPDATE page SET page_folder = 20 WHERE page_id = 100');
		pg_assert_same($expected, _catalog_reach_ask($site, 'guest')['closed'], '"' . $access . '" under ' . $parent);
	}
}

// Who may open a folder and the groups a product is in are asked in the
// request itself.
function test_catalog_reach_folder_access_and_product_groups_answer_at_once()
{
	$site = _catalog_reach_site();
	list(, $pdo) = $site;
	$closed = array(21, 22, 23, 28, 29);
	pg_assert_same($closed, _catalog_reach_ask($site, 'guest')['closed']);

	foreach (array('public' => array(), 'guest' => array(), 'registration' => array(), 'membership' => $closed, 'private' => $closed) as $access => $expected) {
		$pdo->exec("UPDATE folder SET folder_access_control_type = '" . $access . "' WHERE folder_id = 10");
		pg_assert_same($expected, _catalog_reach_ask($site, 'guest')['closed'], 'the folder is ' . $access);
	}

	$pdo->exec("UPDATE aclfolder SET expiration_date = '2001-01-01'");
	pg_assert_same($closed, _catalog_reach_ask($site, 'member')['closed'], 'a member whose access ended');

	$pdo->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (21, 2)');
	pg_assert_same(array(22, 23, 28, 29), _catalog_reach_ask($site, 'guest')['closed'], 'a product put in a second group');

	$pdo->exec('DELETE FROM products_groups_xref WHERE product = 24 AND product_group = 2');
	pg_assert_same(array(22, 23, 24, 28, 29), _catalog_reach_ask($site, 'guest')['closed'], 'and one taken out of it');
}

// Each save that changes the answer raises the number it is kept under.
function test_catalog_reach_saves_raise_the_generation()
{
	foreach (array('edit_page.php', 'edit_product_group.php', 'add_product_group.php', 'update_product_group_status.php', 'edit_product.php', 'edit_products.php') as $screen) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
		pg_assert_true(pg_page_cache_request_dirties('POST', $screen, true, false), $screen);
	}

	$designer = array('file' => 'designer.php', 'write' => true);
	pg_assert_true(pg_page_cache_panel_dirties('designer', $designer, array('sub_action' => 'design_publish')), 'a layout goes live');

	$sub_actions = pg_page_cache_panel_sub_actions();

	foreach (array('explorer_folder_access_set', 'explorer_move', 'explorer_recycle_delete', 'explorer_catalog_enable', 'explorer_catalog_paste', 'explorer_catalog_recycle') as $sub) {
		pg_assert_true(in_array($sub, $sub_actions['file_explorer']['dirty'], true), $sub);
	}
}

function test_catalog_reach_kept_answer_is_whole_and_of_this_content()
{
	$entry = array('created' => 1000, 'generation' => 4, 'version' => '1', 'map' => array('listers' => array(), 'all' => array(), 'sets' => array(), 'groups' => array(), 'drafts' => array(), 'parents' => array()));

	pg_assert_true(pg_catalog_reach_fresh($entry, 4, '1', 1001));
	pg_assert_false(pg_catalog_reach_fresh($entry, 5, '1', 1001), 'content saved since');
	pg_assert_false(pg_catalog_reach_fresh($entry, 4, '2', 1001), 'another version');
	pg_assert_false(pg_catalog_reach_fresh($entry, 4, '1', 1000 + PG_CATALOG_REACH_TTL), 'too old');
	pg_assert_false(pg_catalog_reach_fresh($entry, 4, '1', 900), 'from the future');
	unset($entry['map']['sets']);
	pg_assert_false(pg_catalog_reach_fresh($entry, 4, '1', 1001), 'half a map');
	pg_assert_false(pg_catalog_reach_fresh(null, 4, '1', 1001), 'none');
}

// A page that lists the whole catalog: open, it opens everything; closed, it
// closes what no open page lists.
function test_catalog_reach_whole_catalog_page()
{
	$rows = array(array('id' => 1, 'parent_id' => 0), array('id' => 2, 'parent_id' => 1), array('id' => 3, 'parent_id' => 2), array('id' => 4, 'parent_id' => 3), array('id' => 3, 'parent_id' => 4));
	$map = pg_catalog_reach_groups(array(array(0, 10, 'catalog', 1), array(2, 1, 'catalog', 1)), $rows) + array('drafts' => pg_catalog_reach_groups(array(), $rows));
	$none = pg_catalog_reach_groups(array(), $rows);
	$only = function ($open) {
		return function ($folder_id) use ($open) {
			return in_array($folder_id, $open, true);
		};
	};

	pg_assert_same(array('any' => false, 'all' => false, 'groups' => array()), pg_catalog_reach_state($map, $only(array(10))));
	pg_assert_same(array('any' => true, 'all' => true, 'groups' => array(2 => true, 3 => true, 4 => true)), pg_catalog_reach_state($map, $only(array(1))), 'groups in a ring are walked once');
	pg_assert_same(array('any' => false, 'all' => false, 'groups' => array()), pg_catalog_reach_state($none + array('drafts' => $none), $only(array())), 'no page lists anything');
	pg_assert_same(array('any' => true, 'all' => true, 'groups' => array(2 => true, 3 => true, 4 => true)), pg_catalog_reach_state($none + array('drafts' => $map), $only(array(1))), 'the page is a draft');
	pg_assert_same(array('any' => false, 'all' => false, 'groups' => array()), pg_catalog_reach_state($none + array('drafts' => $map), $only(array(10))), 'and its folder open to the visitor');

	$two = pg_catalog_reach_groups(array(array(2, 10, 'catalog', 1), array(2, 11, 'catalog', 1)), $rows);
	pg_assert_same(array('any' => false, 'all' => false, 'groups' => array()), pg_catalog_reach_state($none + array('drafts' => $two), $only(array(11))), 'one of two drafts is enough');

	pg_assert_same(array('type' => 'shopping_cart', 'group' => 6), pg_catalog_reach_widget(array('regionType' => 'shopping_cart', 'quick_add_product_group_id' => '6')));
	pg_assert_same(null, pg_catalog_reach_widget(array('regionType' => 'shopping_cart')));
	pg_assert_same(null, pg_catalog_reach_widget(array('regionType' => 'catalog_item_view', 'product_group_id' => 6)), 'a product view lists nothing');
	pg_assert_same(null, pg_catalog_reach_widget(null));
}

// An address in another language reaches the doors without its language, as the
// page's name and the item's own address: the same question.
function test_catalog_reach_addresses_in_another_language()
{
	$router = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/router.php');
	$strip = strpos($router, '$request_url_without_path = (string) substr($request_url_without_path, strlen($router_prefix));');
	pg_assert_true($strip !== false, 'the language is taken off the address');
	pg_assert_true($strip < strpos($router, "\$_GET['page'] = \$item_name;"), 'before the page is named');
}

// Every door that takes a product or a group from an address or a form, or
// draws a list of them, asks the one rule.
function test_catalog_reach_is_asked_at_every_door()
{
	foreach (array(
		'add_to_cart.php' => array('pg_catalog_product_closed('),
		'cart_action.php' => array('pg_catalog_product_closed('),
		'catalog_detail.php' => array('pg_catalog_product_closed('),
		'shopping_cart.php' => array('pg_catalog_product_closed('),
		'express_order.php' => array('pg_catalog_product_closed('),
		'browse_catalog_menu.php' => array('pg_catalog_group_closed('),
		'get_catalog.php' => array('pg_catalog_open_items('),
		'get_page.php' => array('pg_catalog_open_items('),
		'get_cross_sell_items.php' => array('pg_catalog_group_closed(', 'pg_catalog_product_closed('),
		'includes/panel/commerce.php' => array('pg_catalog_product_closed('),
		'includes/fn/classic_catalog.php' => array('pg_catalog_group_closed('),
		'includes/fn/collections.php' => array('pg_catalog_closed_products('),
		'includes/fn/content.php' => array('pg_catalog_open_search_ids(', 'pg_catalog_group_closed(', 'pg_catalog_product_closed('),
		'includes/fn/seo.php' => array('pg_catalog_group_closed('),
		'includes/fn/share_card.php' => array('pg_catalog_product_closed('),
		'includes/fn/stock_notify.php' => array('pg_catalog_product_closed('),
		'includes/fn/widgets_wishlist.php' => array('pg_catalog_open_items('),
	) as $file => $asks) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, '/includes/fn/catalog_reach.php') !== false, $file . ' loads the rule');

		foreach ($asks as $ask) {
			pg_assert_true(strpos($source, $ask) !== false, $file . ' asks ' . $ask . ')');
		}
	}

	// The widgets: each function that resolves an address or draws a list.
	foreach (array(
		'_pg_catalog_listing_resolve_active_group' => 'pg_catalog_group_closed(',
		'_pg_catalog_item_resolve_product' => 'pg_catalog_product_closed(',
		'_civ_get_cross_sell_items' => 'pg_catalog_closed_products(',
		'_pg_catalog_listing_rss_products' => 'pg_catalog_open_below_sql(',
		'_render_system_widget_catalog_listing' => 'pg_catalog_group_closed(',
		'_render_system_widget_catalog_item_view' => 'pg_catalog_group_closed(',
	) as $function => $ask) {
		pg_assert_true(strpos(pg_test_function_source($function), $ask) !== false, $function);
	}
}

/** What the panel tells the person of each product and group, without 'asked'. */
function _catalog_reach_notices($site, $visitor)
{
	$answer = _catalog_reach_ask($site, $visitor, 'notice');
	unset($answer['asked']);
	ksort($answer);

	return $answer;
}

/** The notice of a product (or group) naming the page, and how many more. */
function _catalog_reach_line($page_id, $name, $what, $more = 0, $place = '')
{
	return 'Only people who may open the page <a class="text-break" href="edit_page.php?id=' . $page_id . '">' . $name . '</a>' . ($more ? ' and ' . $more . ' more' : '') . ' see this ' . $what . '.'
		. ($place ? ' That page is in ' . $place . ' and still counts there; this ends when it is erased, made open or the product group is taken off it.' : '');
}

// The private page 101 and 106 in the bin list 3, which 4 and 5 hang in; the
// private 104 lists 8. 24, 25, 26 and 27 are open.
function test_catalog_reach_notice_names_the_page_that_closes_it()
{
	$site = _catalog_reach_site();
	$site[1]->exec('DELETE FROM page WHERE page_id = 106');
	$expected = array('g3' => 101, 'g4' => 101, 'g5' => 101, 'g8' => 104, 'p21' => 101, 'p22' => 101, 'p23' => 101, 'p28' => 104, 'p29' => 101);

	foreach ($expected as $key => $page_id) {
		$expected[$key] = _catalog_reach_line($page_id, ($page_id === 101) ? 'club' : 'club-form', ($key[0] === 'g') ? 'product group' : 'product');
	}

	pg_assert_same($expected, _catalog_reach_notices($site, 'staff'));
	pg_assert_same(array(), _catalog_reach_notices($site, 'stranger'), 'a person without the folder is told nothing');
	pg_assert_same(array(), _catalog_reach_notices($site, 'member'), 'who may only view it cannot open its edit screen');

	$site[1]->exec("INSERT INTO aclfolder VALUES (8, 10, 2, '0000-00-00')");
	pg_assert_same($expected, _catalog_reach_notices($site, 'stranger'), 'with the right to edit the folder');

	$site[1]->exec('UPDATE products SET enabled = 0 WHERE id = 21');
	$site[1]->exec('UPDATE product_groups SET enabled = 0 WHERE id = 8');
	$site[1]->exec('UPDATE config SET page_cache_generation = 2');
	$off = _catalog_reach_notices($site, 'staff');
	pg_assert_false(isset($off['p21']), 'nobody sees a product that is off');
	pg_assert_false(isset($off['g8']), 'nor a group that is off');

	$site[1]->exec("UPDATE folder SET folder_access_control_type = 'guest' WHERE folder_id = 10");
	pg_assert_same(array(), _catalog_reach_notices($site, 'staff'), 'the page is open');
}

function test_catalog_reach_notice_of_several_pages()
{
	$site = _catalog_reach_site();
	list(, $pdo) = $site;
	$notices = _catalog_reach_notices($site, 'staff');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product', 1), $notices['p21'], 'the page on the site before the one in the bin');

	$pdo->exec("INSERT INTO aclfolder VALUES (8, 10, 2, '0000-00-00')");
	$notices = _catalog_reach_notices($site, 'stranger');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product'), $notices['p21'], 'a page the person may not see is not counted');

	// 29 is in the private order form's group too.
	$pdo->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (29, 8)');
	$notices = _catalog_reach_notices($site, 'staff');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product', 2), $notices['p29'], 'the pages of each of its groups');

	// A page that lists a group alone does not reach what hangs in it.
	$pdo->exec('UPDATE order_form_pages SET product_group_id = 3');
	$pdo->exec('UPDATE config SET page_cache_generation = 2');
	$notices = _catalog_reach_notices($site, 'staff');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product', 2), $notices['p21'], 'the order form lists the group');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product', 1), $notices['p22'], 'and not the one below it');

	// A widget of the whole catalog, on the private page.
	$pdo->exec("UPDATE shared_components SET system_region_config = '" . json_encode(array('regionType' => 'catalog_listing')) . "' WHERE id = 50");
	$pdo->exec('UPDATE config SET page_cache_generation = 3');
	$notices = _catalog_reach_notices($site, 'staff');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product'), $notices['p26'], 'a product in no group');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product group'), $notices['g7'], 'a group no page names');
	pg_assert_same(_catalog_reach_line(101, 'club', 'product', 2), $notices['p21'], 'beside the pages of its group');
	pg_assert_false(isset($notices['p20']), 'an open page lists it');
}

function test_catalog_reach_notice_of_a_page_put_away()
{
	$site = _catalog_reach_site();
	list(, $pdo) = $site;
	$save = function (array $statements) use ($pdo) {
		foreach ($statements as $sql) {
			$pdo->exec($sql);
		}

		$pdo->exec('UPDATE config SET page_cache_generation = page_cache_generation + 1');
	};
	$of_28 = function ($visitor = 'staff') use ($site) {
		$notices = _catalog_reach_notices($site, $visitor);

		return isset($notices['p28']) ? $notices['p28'] : '';
	};
	$save(array("INSERT INTO aclfolder VALUES (8, 10, 2, '0000-00-00')"));
	pg_assert_same(_catalog_reach_line(104, 'club-form', 'product'), $of_28('stranger'));

	// In Drafts, not known to have been on the site, and known to have been.
	$save(array('INSERT INTO page_drafts VALUES (104, 10)', 'UPDATE page SET page_folder = 91 WHERE page_id = 104'));
	pg_assert_same(_catalog_reach_line(104, 'club-form', 'product', 0, 'Drafts'), $of_28(), 'a draft');
	pg_assert_same('', $of_28('stranger'), 'who may not see Drafts');

	$save(array("INSERT INTO page_revisions VALUES (104, '" . json_encode(array('page_folder' => 10)) . "')"));
	pg_assert_same(_catalog_reach_line(104, 'club-form', 'product', 0, 'Drafts'), $of_28(), 'taken off the site');

	// Another page beside a draft: only one that was on the site counts.
	$save(array("UPDATE page SET page_type = 'catalog', page_folder = 10 WHERE page_id = 105", 'INSERT INTO catalog_pages VALUES (105, 8)'));
	pg_assert_same(_catalog_reach_line(105, 'plain', 'product', 1), $of_28(), 'beside a page on the site');
	$save(array('DELETE FROM page_revisions'));
	pg_assert_same(_catalog_reach_line(105, 'plain', 'product'), $of_28(), 'a draft that never was there does not count');
	$save(array('DELETE FROM catalog_pages WHERE page_id = 105'));

	// Two drafts, one meant for an open folder: that one closes nothing.
	$save(array('INSERT INTO catalog_pages VALUES (105, 8)', 'INSERT INTO page_drafts VALUES (105, 1)', 'UPDATE page SET page_folder = 91 WHERE page_id = 105'));
	pg_assert_same(_catalog_reach_line(104, 'club-form', 'product', 0, 'Drafts'), $of_28(), 'a draft for an open folder is not named');
	$save(array('DELETE FROM catalog_pages WHERE page_id = 105', 'DELETE FROM page_drafts'));

	// The bin.
	$save(array("INSERT INTO recycle_bin VALUES (2, 'page', 104, 10)", "UPDATE page SET page_folder = 90, page_name = 'club-form-parked' WHERE page_id = 104"));
	pg_assert_same(_catalog_reach_line(104, 'club-form', 'product', 0, 'the Recycle Bin'), $of_28(), 'in the bin, by its own name');
	pg_assert_same('', $of_28('stranger'), 'who may not see the bin');
	$save(array("INSERT INTO aclfolder VALUES (8, 90, 2, '0000-00-00')"));
	pg_assert_same(_catalog_reach_line(104, 'club-form', 'product', 0, 'the Recycle Bin'), $of_28('stranger'), 'who may');

	$save(array('UPDATE order_form_pages SET product_group_id = 0'));
	pg_assert_same('', $of_28(), 'the group taken off it');
}

// The kept answer holds no page, and a product in many groups asks no more
// than one in a single group.
function test_catalog_reach_notice_costs_the_same_for_every_group()
{
	$site = _catalog_reach_site();
	list(, $pdo) = $site;
	$pdo->exec('DELETE FROM products WHERE id <> 29');
	$one = _catalog_reach_ask($site, 'staff', 'notice');
	pg_assert_true(isset($one['p29']));

	for ($id = 200; $id < 240; $id++) {
		$pdo->exec("INSERT INTO product_groups (id, name, parent_id, enabled, display_type) VALUES ($id, 'Many', 3, 1, 'browse')");
		$pdo->exec("INSERT INTO products_groups_xref (product, product_group) VALUES (29, $id)");
		$pdo->exec("INSERT INTO page VALUES ($id, 'form$id', '', 91, 'order form', 0, '')");
		$pdo->exec("INSERT INTO page_drafts VALUES ($id, 10)");
		$pdo->exec("INSERT INTO order_form_pages VALUES ($id, $id)");
	}

	$pdo->exec('UPDATE config SET page_cache_generation = 2');
	$many = _catalog_reach_ask($site, 'staff', 'notice');
	pg_assert_same($one['p29'], $many['p29']);
	pg_assert_true($many['asked'] <= $one['asked'] + 1, $one['asked'] . ' and ' . $many['asked'] . ' queries');

	$kept = json_decode((string) file_get_contents($site[0] . '/data/cache/catalog-reach.json'), true);

	foreach ($kept['map']['listers'] as $row) {
		pg_assert_same(4, count($row), 'a kept row names no page');
	}
}
