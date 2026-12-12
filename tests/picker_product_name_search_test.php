<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the picker's product kind finding a product by the name the
 * Product screen shows ("Product Name", the short_description column) as
 * well as by its ID / SKU (the name column), and the Product Group card's
 * filter looking in both.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker_products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

function test_picker_product_matches_the_product_name_and_the_sku()
{
	$rows = array(
		array('id' => 1, 'name' => '543', 'short_description' => 'Leather Pen Case'),
		array('id' => 2, 'name' => 'PEN-2', 'short_description' => 'Fountain pen'),
		array('id' => 3, 'name' => '20G', 'short_description' => 'Işık Lamba'),
		array('id' => 4, 'name' => 'CHAIR', 'short_description' => ''),
	);

	pg_assert_same(array(2, 1), array_column(pg_picker_product_matches($rows, 'pen'), 'id'), 'the SKU or the name holds it; one starting with it first');
	pg_assert_same(array(3), array_column(pg_picker_product_matches($rows, 'isik'), 'id'), 'the name folds as the picker does');
	pg_assert_same(array(4), array_column(pg_picker_product_matches($rows, 'chair'), 'id'), 'a product with no name is found by its SKU');
	pg_assert_same(array(), pg_picker_product_matches($rows, '  '), 'nothing typed finds nothing');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picker_products.php');
	pg_assert_contains("LOWER(short_description) LIKE", $source, 'the search reads the name column of the Product screen too');
}

function test_product_group_card_filter_reads_the_name_and_the_sku()
{
	$html = pg_product_group_form_products_card(array('table_id' => 't', 'title' => 'x', 'card_class' => '', 'image_header' => '', 'rows' => '', 'total_unselected' => 0, 'loaded' => 0, 'product_group_id' => 0));

	pg_assert_contains('$(row).children("td.chart_label").next("td").text()', $html, 'the filter reads the short description cell too');
}
