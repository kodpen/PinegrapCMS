<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Changes products and groups of a small shop in SQLite and prints what the
 * tag clouds of its search results pages hold after
 * pg_tag_cloud_follow_products(), beside what a build of the whole pages
 * gives, as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

require_once(__DIR__ . '/tag_cloud_shop.php');

// The rows without their order: a build and a product's save write them in
// another one.
function tag_cloud_follow_rows()
{
	$rows = pg_shop_rows();
	sort($rows['keywords'], SORT_STRING);
	sort($rows['members'], SORT_STRING);

	return $rows;
}

function tag_cloud_follow_build_all()
{
	foreach (db_items("SELECT page_id, product_group_id FROM search_results_pages WHERE search_catalog_items = '1'") as $page) {
		delete_tag_cloud_keywords_for_search_results_page($page['page_id']);
		update_tag_cloud_keywords_for_search_results_page_product_group($page['page_id'], $page['product_group_id']);
	}
}

function tag_cloud_follow_words($product_id)
{
	return array_values(array_map('strval', array_column(db_items("SELECT keyword FROM tag_cloud_keywords WHERE item_type = 'product' AND item_id = " . (int) $product_id . " ORDER BY keyword"), 'keyword')));
}

function tag_cloud_follow_pages($product_id)
{
	return array_map('intval', array_column(db_items("SELECT search_results_page_id FROM tag_cloud_keywords_xref WHERE item_type = 'product' AND item_id = " . (int) $product_id . " ORDER BY search_results_page_id"), 'search_results_page_id'));
}

function tag_cloud_follow_state($product_id)
{
	return array('pages' => tag_cloud_follow_pages($product_id), 'words' => tag_cloud_follow_words($product_id));
}

// 1 All > 2 Shoes > 5 Boots, 1 > 3 Hats > 4 Set (variants) > 6 Under the set.
// 90 is under a group that is gone.
$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, display_type, keywords) VALUES
	(1, 'All', 0, 'browse', ''), (2, 'Shoes', 1, 'browse', ''), (3, 'Hats', 1, 'browse', ''),
	(4, 'Set', 3, 'select', 'set word'), (5, 'Boots', 2, 'browse', ''), (6, 'Under the set', 4, 'browse', ''),
	(90, 'Left behind', 99, 'browse', ''), (91, 'Left set', 99, 'select', 'left set')");

for ($id = 1; $id <= 12; $id++) {
	$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES ($id, 'P$id', 1, 'w$id, shared')");
}

$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (1, 2), (2, 5), (3, 3), (4, 4), (5, 4), (5, 2), (6, 6), (7, 90)');

$out = array();

// A shop without a page that searches products.
$pg_shop->exec('INSERT INTO search_results_pages VALUES (50, 0, 1)');
$pg_statements = 0;
pg_tag_cloud_follow_products(1);
$out['no_page'] = array('statements' => $pg_statements, 'rows' => pg_shop_rows());
$pg_statements = 0;
pg_tag_cloud_follow_products(array(0, '', -4));
$out['no_product'] = $pg_statements;

// What a page over each kind of group holds.
foreach (array('all' => 0, 'top' => 1, 'shoes' => 2, 'set' => 4, 'gone' => 77, 'gone_with_groups' => 99) as $name => $group_id) {
	$pg_shop->exec('DELETE FROM search_results_pages');
	$pg_shop->exec('INSERT INTO search_results_pages VALUES (100, 1, ' . $group_id . ')');
	tag_cloud_follow_build_all();
	$out['page_over'][$name] = tag_cloud_follow_rows();
	$out['widget_over'][$name] = array_column(pg_tcw_widget_keywords(array('search_scope' => 'products', 'product_group_id' => $group_id)), 'keyword');
	sort($out['widget_over'][$name], SORT_STRING);
	delete_tag_cloud_keywords_for_search_results_page(100);

	// The same rows from the products' own saves.
	pg_tag_cloud_follow_products(range(1, 12));
	foreach (array(4, 91) as $set_id) {
		pg_tag_cloud_follow_set($set_id);
	}

	$out['followed_over'][$name] = (tag_cloud_follow_rows() === $out['page_over'][$name]);
	$pg_shop->exec('DELETE FROM tag_cloud_keywords');
	$pg_shop->exec('DELETE FROM tag_cloud_keywords_xref');
}

// A page over all, one over Shoes, one that no longer searches products.
$pg_shop->exec('DELETE FROM search_results_pages');
$pg_shop->exec('INSERT INTO search_results_pages VALUES (100, 1, 1), (200, 1, 2), (300, 0, 1)');
tag_cloud_follow_build_all();

$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (8, 5)');
pg_tag_cloud_follow_products(8);
$out['put_in'] = tag_cloud_follow_state(8);

$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (8, 3)');
pg_tag_cloud_follow_products(8);
$out['in_two'] = tag_cloud_follow_state(8);

$pg_shop->exec('DELETE FROM products_groups_xref WHERE product = 8 AND product_group = 5');
pg_tag_cloud_follow_products(8);
$out['out_of_one'] = tag_cloud_follow_state(8);

$pg_shop->exec('UPDATE products SET enabled = 0 WHERE id = 8');
pg_tag_cloud_follow_products(8);
$out['switched_off'] = tag_cloud_follow_state(8);

$pg_shop->exec("UPDATE products SET enabled = 1, keywords = '10,10.0, new ,,new' WHERE id = 8");
pg_tag_cloud_follow_products('8');
$out['switched_on'] = tag_cloud_follow_state(8);

$before = $pg_shop->query('SELECT MAX(id) FROM tag_cloud_keywords')->fetchColumn();
$pg_statements = 0;
pg_tag_cloud_follow_products(8);
$out['unchanged'] = array('statements' => $pg_statements, 'same' => ($before === $pg_shop->query('SELECT MAX(id) FROM tag_cloud_keywords')->fetchColumn()));

$pg_shop->exec('DELETE FROM products_groups_xref WHERE product = 8');
pg_tag_cloud_follow_products(8);
$out['out_of_all'] = tag_cloud_follow_state(8);

$pg_shop->exec('DELETE FROM products_groups_xref WHERE product = 3');
$pg_shop->exec('DELETE FROM products WHERE id = 3');
pg_tag_cloud_follow_products(3);
$out['deleted'] = tag_cloud_follow_state(3);

$out['whole'] = tag_cloud_follow_rows();
tag_cloud_follow_build_all();
$out['whole_built'] = tag_cloud_follow_rows();

// The page's group goes while an earlier build left the whole shop there: the
// next save of any product takes it all down.
$pg_shop->exec('UPDATE search_results_pages SET product_group_id = 77 WHERE page_id = 100');
pg_tag_cloud_follow_products(12);
$out['group_gone'] = array('of_page' => count(preg_grep('/^100 /', pg_shop_rows()['members'])), 'other_page' => tag_cloud_follow_pages(1), 'words' => tag_cloud_follow_words(1), 'gone_words' => tag_cloud_follow_words(6));

// A group stored under itself ends the walk.
$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, display_type) VALUES (70, 'Ring', 71, 'browse'), (71, 'Ring too', 70, 'browse')");
$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (9, 70)');
pg_tag_cloud_follow_products(9);
$out['ring'] = tag_cloud_follow_state(9);
$pg_shop->exec('DELETE FROM products_groups_xref WHERE product = 9');
$pg_shop->exec('DELETE FROM product_groups WHERE id IN (70, 71)');

// Edits drawn by a fixed seed: after each, what the products' saves left is
// what a build of all pages gives.
$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES (3, 'P3', 1, 'w3')");
$pg_shop->exec('UPDATE search_results_pages SET product_group_id = 1 WHERE page_id = 100');
$pg_shop->exec('INSERT INTO search_results_pages VALUES (400, 1, 4), (500, 1, 0)');
tag_cloud_follow_build_all();
mt_srand(21566);
$out['edits'] = 0;
$out['first_difference'] = null;
$places = array(1, 2, 3, 4, 5, 6, 90, 91);

for ($edit = 1; ($edit <= 250) && ($out['first_difference'] === null); $edit++) {
	$changed = array();

	for ($at = mt_rand(1, 3); $at > 0; $at--) {
		$product_id = mt_rand(1, 12);
		$changed[] = $product_id;
		$group_id = $places[mt_rand(0, count($places) - 1)];

		switch (mt_rand(0, 3)) {
			case 0:
				$pg_shop->exec("DELETE FROM products_groups_xref WHERE product = $product_id AND product_group = $group_id");
				$pg_shop->exec("INSERT INTO products_groups_xref (product, product_group) VALUES ($product_id, $group_id)");
				break;
			case 1:
				$pg_shop->exec("DELETE FROM products_groups_xref WHERE product = $product_id AND product_group IN ($group_id, " . $places[mt_rand(0, 7)] . ')');
				break;
			case 2:
				$pg_shop->exec("UPDATE products SET enabled = 1 - enabled WHERE id = $product_id");
				break;
			default:
				$pg_shop->exec("UPDATE products SET keywords = 'w" . mt_rand(1, 4) . ', w' . mt_rand(1, 4) . ',,' . mt_rand(1, 9) . "' WHERE id = $product_id");
		}
	}

	pg_tag_cloud_follow_products($changed);
	$followed = tag_cloud_follow_rows();
	tag_cloud_follow_build_all();
	$built = tag_cloud_follow_rows();
	$out['edits'] = $edit;

	if ($followed !== $built) {
		$out['first_difference'] = array('edit' => $edit, 'changed' => $changed, 'followed' => $followed, 'built' => $built);
	}
}

// A variant set just made, and what is asked for it.
$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, display_type, keywords) VALUES (95, 'New set', 5, 'select', 'new set, two,two'), (96, 'Browse', 5, 'browse', 'not read')");
$pg_statements = 0;
pg_tag_cloud_follow_set(95);
pg_tag_cloud_follow_set(96);
$out['new_set'] = array('statements' => $pg_statements,
	'words' => array_column(db_items("SELECT keyword FROM tag_cloud_keywords WHERE item_type = 'product_group' AND item_id = 95 ORDER BY id"), 'keyword'),
	'pages' => array_map('intval', array_column(db_items("SELECT search_results_page_id FROM tag_cloud_keywords_xref WHERE item_type = 'product_group' AND item_id = 95 ORDER BY 1"), 'search_results_page_id')),
	'browse' => (int) db_value('SELECT COUNT(*) FROM tag_cloud_keywords_xref WHERE item_type = \'product_group\' AND item_id = 96'));
$followed = tag_cloud_follow_rows();
tag_cloud_follow_build_all();
$out['new_set']['as_built'] = ($followed === tag_cloud_follow_rows());

// 600 products of one group in one call, and what is asked for them.
$pg_shop->beginTransaction();

for ($id = 1000; $id < 1600; $id++) {
	$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES ($id, 'P$id', 1, 'a$id,shared')");
	$pg_shop->exec("INSERT INTO products_groups_xref (product, product_group) VALUES ($id, 5)");
}

$pg_shop->commit();
$pg_statements = 0;
pg_tag_cloud_follow_products(range(1000, 1599));
$out['many'] = array('statements' => $pg_statements, 'members' => (int) db_value('SELECT COUNT(*) FROM tag_cloud_keywords_xref WHERE item_id >= 1000'), 'words' => (int) db_value("SELECT COUNT(*) FROM tag_cloud_keywords WHERE item_type = 'product' AND item_id >= 1000"));
$followed = tag_cloud_follow_rows();
tag_cloud_follow_build_all();
$out['many']['as_built'] = ($followed === tag_cloud_follow_rows());

echo json_encode($out);
