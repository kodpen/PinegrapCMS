<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's lists that draw a product's picture ask the File Manager for
 * the files of all their rows (pg_product_rows_pictures_shown()) before they
 * draw one, so a picture that was deleted leaves the list's icon and no
 * broken image. What the function answers is tested in
 * product_own_picture_test.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/explorer/catalog.php');

// Each list's file, what it asks with, and the drawing that must come after.
function test_panel_lists_ask_before_they_draw()
{
	foreach (array(
		array('pick_wave.php', "pg_product_rows_pictures_shown(\$pw_list['lines'], 'image')", "\$line['image'] !== ''"),
		array('pack.php', "pg_product_rows_pictures_shown(\$pack['lines'], 'image')", "\$line['image'] !== ''"),
		array('view_order.php', 'pg_product_pictures_read(', "pg_product_picture_shown(\$order_item['image_name'], \$line_pictures)"),
		array('edit_erp_invoice.php', 'pg_product_rows_pictures_shown($lines)', "erp_product_thumb((string) (\$line['image_name']"),
		array('get_erp_products.php', 'pg_product_rows_pictures_shown(array($row))', 'erp_product_for_line($row, $account_id)'),
		array('includes/local_sale.php', 'pg_product_rows_pictures_shown($lines)', 'pg-sale-thumb'),
		array('includes/dashboard/widgets/widget_3.php', 'pg_product_rows_pictures_shown($best_sellers)', "\$best['image_name'] != ''"),
		array('includes/dashboard/widgets/widget_9.php', 'pg_product_pictures_read(', '$image = pg_product_picture_shown('),
		array('product_builder.php', 'foreach (pg_product_rows_pictures_shown($sets) as $set)', 'pg_variant_set_list_cells($set'),
		array('includes/fn/duplicate_product_list.php', 'foreach (pg_product_rows_pictures_shown($rows) as $row)', "\$row['image_name'], \$row['name']"),
		array('edit_product_group.php', "pg_product_rows_pictures_shown(\$items, 'image_name', \$more_images)", "\$item['image_name'], \$item['name']"),
		array('add_product_group.php', "pg_product_rows_pictures_shown(\$ticked_items, 'image_name', \$more_images)", "\$ticked['image_name'], \$ticked['name']"),
		array('includes/forms/product_group_form.php', "pg_product_rows_pictures_shown(\$products, 'image_name', \$more_images)", "\$urow['image_name'], \$urow['name']"),
		array('includes/fn/product_list.php', "pg_product_rows_pictures_shown(\$products, 'image_name', \$more_images)", '$rows[] = pg_product_list_row($product'),
		array('includes/fn/ws_task_files.php', 'pg_product_rows_pictures_shown(', "ws_file_thumb_url(pg_file_page_address(\$row['image_name']))"),
		array('includes/panel/search.php', 'pg_product_rows_pictures_shown($rows)', "pg_panel_search_picture(\$r['image_name'])"),
	) as $list) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $list[0]);
		$asked = strpos($source, $list[1]);

		pg_assert_true($asked !== false, $list[0] . ' asks: ' . $list[1]);
		pg_assert_true(($asked !== false) && (strpos($source, $list[2], $asked) !== false), $list[0] . ' draws after it has asked');
		pg_assert_contains('/includes/fn/product_own_picture.php', $source, $list[0] . ' loads the function');
	}
}

// Every read that ends in a line's picture, where one file has several.
function test_panel_lists_ask_at_every_read()
{
	$count = function ($file, $text) {
		return substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $text);
	};

	pg_assert_same(2, $count('view_order.php', "pg_product_picture_shown(\$order_item['image_name'], \$line_pictures)"), 'View Order: the lines of a parcel and the others');
	pg_assert_same(2, $count('includes/erp/products.php', 'pg_product_rows_pictures_shown('), 'the ERP search and the lines read again for an account');
	pg_assert_same(3, $count('includes/fn/picker_products.php', 'pg_product_rows_pictures_shown('), 'the product picker: search, list and the stored values');
	pg_assert_same(1, $count('includes/api/outbound/remote_products.php', 'pg_product_rows_pictures_shown('), 'Marketplace Products: the shop\'s side of a listing');
	pg_assert_same(1, $count('marketplace_products.php', "\$list['rows'] = pg_product_rows_pictures_shown(\$list['rows']);"), 'its shop view');
	pg_assert_same(1, $count('marketplace_products.php', 'foreach (pg_product_rows_pictures_shown($rows) as $product_id => $row)'), 'and the rows drawn again after an action');
}

// Catalog Manager's cards: a name that is gone takes its address with it, and
// the groups, the products and the open group come back in their places.
function test_catalog_cards_draw_no_gone_picture()
{
	eval('namespace PgCatalogCards;
		const PG_FUNCTIONS_DIR = ' . var_export(PG_FUNCTIONS_DIR, true) . ';
		function pg_product_rows_pictures_shown($rows) {
			return array_map(function ($row) {
				$row["image_name"] = ($row["image_name"] === "deleted.jpg") ? "" : $row["image_name"];
				return $row;
			}, $rows);
		}
		' . pg_test_function_source('pg_catalog_items_pictures_shown'));

	$card = function ($name) {
		return array('image_name' => $name, 'image_url' => '/' . $name);
	};
	$none = array('image_name' => '', 'image_url' => '');
	$groups = array($card('a.jpg'), $card('deleted.jpg'));
	$products = array($card('deleted.jpg'), $card('b.jpg'), $card('https://images.example.com/c.jpg'));
	$current = $card('deleted.jpg');
	\PgCatalogCards\pg_catalog_items_pictures_shown($groups, $products, $current);

	pg_assert_same(array($card('a.jpg'), $none), $groups);
	pg_assert_same(array($none, $card('b.jpg'), $card('https://images.example.com/c.jpg')), $products);
	pg_assert_same($none, $current);

	$empty = array();
	$no_group = null;
	\PgCatalogCards\pg_catalog_items_pictures_shown($empty, $products, $no_group);
	pg_assert_same(array(), $empty, 'a listing without groups');
	pg_assert_same(3, count($products));
	pg_assert_same(null, $no_group, 'and without an open group');

	$answer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	pg_assert_true(strpos($answer, 'pg_catalog_items_pictures_shown($groups, $products, $current);') < strpos($answer, "'groups' => \$groups,"), 'before the listing is answered');
}
