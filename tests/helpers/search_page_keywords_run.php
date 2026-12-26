<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds and takes down the tag cloud rows of search results pages over a
 * small and a larger shop in SQLite, with the functions of
 * includes/fn/seo.php, and prints the rows and the number of statements as
 * JSON. A process of its own, because the test runner has the real db_q().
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

$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, display_type, keywords) VALUES
	(1, 'All', 0, 'browse', ''), (2, 'Shoes', 1, 'browse', 'not read'), (3, 'Hats', 1, 'browse', ''), (4, 'Set', 3, 'select', 'set, ,hat')");
$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES
	(11, 'A', 1, ' Ayakkabı,ayakkabı , İstanbul,,Ayakkabı'),
	(12, 'B', 1, '10,10.0,010,ten'),
	(13, 'C', 0, 'off sale'),
	(14, 'D', 1, ''),
	(15, 'E', 1, 'hat,it''s')");
$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (11, 2), (12, 2), (13, 2), (12, 3), (14, 3), (15, 3), (15, 4), (77, 3)');
// 77 is a product that is gone. A page's own keyword under the number of a product, and one kept from before.
$pg_shop->exec("INSERT INTO tag_cloud_keywords (keyword, item_id, item_type) VALUES ('page word', 11, 'page')");

$out = array();

update_tag_cloud_keywords_for_search_results_page_product_group(100, 1);
$out['built'] = pg_shop_rows();

update_tag_cloud_keywords_for_search_results_page_product_group(200, 3);
$out['second_page'] = pg_shop_rows();

// A second build of one save, and the words the Tag Cloud widget reads.
update_tag_cloud_keywords_for_search_results_page_product_group(200, 3);
$out['built_again'] = pg_shop_rows();
$out['cloud'] = pg_tcw_keywords(array('page_id' => 100, 'search_catalog_items' => 1));

// Membership rows an earlier version wrote more than once.
$pg_shop->exec('INSERT INTO tag_cloud_keywords_xref SELECT * FROM tag_cloud_keywords_xref WHERE search_results_page_id = 100');
$out['cloud_of_repeats'] = pg_tcw_keywords(array('page_id' => 100, 'search_catalog_items' => 1));

delete_tag_cloud_keywords_for_search_results_page(100);
$out['first_down'] = pg_shop_rows();

$pg_statements = 0;
delete_tag_cloud_keywords_for_search_results_page(999);
$out['no_search_page'] = array('statements' => $pg_statements, 'same' => (pg_shop_rows() === $out['first_down']));

delete_tag_cloud_keywords_for_search_results_page(200);
$out['both_down'] = pg_shop_rows();

// 1,201 products more, three keywords each.
$pg_shop->beginTransaction();

for ($id = 1000; $id <= 2200; $id++) {
	$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES ($id, 'P$id', 1, 'a$id,b$id,shared')");
	$pg_shop->exec("INSERT INTO products_groups_xref (product, product_group) VALUES ($id, 2)");
}

$pg_shop->commit();

$pg_statements = 0;
update_tag_cloud_keywords_for_search_results_page_product_group(100, 2);
$rows = pg_shop_rows();
$expected = array();

for ($id = 1000; $id <= 2200; $id++) {
	array_push($expected, "product $id a$id", "product $id b$id", "product $id shared");
}

$out['large'] = array(
	'statements' => $pg_statements,
	'in_order'   => (array_slice($rows['keywords'], -count($expected)) === $expected),
	'members'    => count($rows['members']),
);

$pg_statements = 0;
delete_tag_cloud_keywords_for_search_results_page(100);
$rows = pg_shop_rows();
$out['large_down'] = array('statements' => $pg_statements, 'keywords' => $rows['keywords'], 'members' => count($rows['members']));

echo json_encode($out);
