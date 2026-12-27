<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Saves the settings of search results pages over a small shop in SQLite with
 * update_tag_cloud_keywords_for_search_results_page_type() of
 * includes/fn/seo.php, for a page without a stored row and for stored ones,
 * and prints the tag cloud rows and the PHP warnings of each save as JSON. A
 * process of its own, because the test runner has the real db_q().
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

$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, display_type) VALUES (1, 'All', 0, 'browse'), (2, 'Shoes', 1, 'browse'), (3, 'Hats', 1, 'browse')");
$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES (11, 'A', 1, 'shoe'), (12, 'B', 1, 'hat')");
$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (11, 2), (12, 3)');

// Warnings are collected here and the save goes on, as on a site.
$pg_warnings = array();
set_error_handler(function ($level, $message) {
	global $pg_warnings;

	$pg_warnings[] = $message;

	return true;
});

// Page 100 with the stored settings, then a save with the new ones.
function search_page_settings_save($stored, $search, $group)
{
	global $pg_shop, $pg_warnings;

	$pg_warnings = array();
	$pg_shop->exec('DELETE FROM search_results_pages');
	$pg_shop->exec('DELETE FROM tag_cloud_keywords');
	$pg_shop->exec('DELETE FROM tag_cloud_keywords_xref');

	if ($stored) {
		$pg_shop->exec('INSERT INTO search_results_pages (page_id, search_catalog_items, product_group_id) VALUES (100, ' . $stored[0] . ', ' . $stored[1] . ')');

		if ($stored[0]) {
			update_tag_cloud_keywords_for_search_results_page_product_group(100, $stored[1]);
		}
	}

	update_tag_cloud_keywords_for_search_results_page_type(100, $search, $group);

	return pg_shop_rows() + array('warnings' => $pg_warnings);
}

echo json_encode(array(
	'new_on'       => search_page_settings_save(null, '1', '2'),
	'new_on_whole' => search_page_settings_save(null, '1', ''),
	'new_off'      => search_page_settings_save(null, 0, ''),
	'new_off_text' => search_page_settings_save(null, '0', '2'),
	'switched_on'  => search_page_settings_save(array(0, 2), '1', '2'),
	'switched_off' => search_page_settings_save(array(1, 2), 0, '2'),
	'group_moved'  => search_page_settings_save(array(1, 2), '1', '3'),
	'unchanged'    => search_page_settings_save(array(1, 2), '1', '2'),
	'stays_off'    => search_page_settings_save(array(0, 2), 0, '3'),
));
