<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's name of a product's short_description: "Product
 * Name" on the product screen (first box, before the SKU), its preview and
 * "Still empty" list, the variant matrix, the Products list, the quick edit,
 * the variant set list and the AI write button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Behind their gates these files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_write.php');

function product_name_label_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The preview of the product page names an attribute as the page does, by its
// label; the card, the SKU tokens and the price rules keep the panel's name.
function test_product_builder_preview_names_the_attribute_by_its_label()
{
	$card = function ($label) {
		return pg_pb_render_attribute_card(array('id' => 7, 'name' => 'Size (T-shirt)', 'label' => $label, 'options' => array()));
	};

	pg_assert_contains('data-attr-name="Size (T-shirt)" data-attr-title="Size &amp; fit"', $card('Size & fit'));
	pg_assert_contains('data-attr-title="Size (T-shirt)"', $card(' '), 'no label: the name, as on the page');
	pg_assert_contains("array('id' => \$attribute_id, 'name' => \$name, 'label' => \$label,", product_name_label_source('product_attribute_action.php'), 'an attribute made on the screen too');

	$script = product_name_label_source('assets/js/product_builder.js');
	$start = strpos($script, 'var picks      =');
	$preview = substr($script, $start, strpos($script, "\$('#pg_pb_wf_options')") - $start);
	pg_assert_contains('esc(dimensions[i][0].attr_title)', $preview);
	pg_assert_false(strpos($preview, 'attr_name') !== false);
	pg_assert_contains("\$card.data('attr-title')", $script);
}

function test_product_name_label_lists()
{
	$labels = pg_product_list_labels('all_products', array(1 => '', 2 => '', 3 => '', 4 => ''));
	pg_assert_same('Product Name', $labels['short_description'], 'Products list heading');

	$quick = pg_pb_quick_edit_columns();
	pg_assert_same('Product Name', $quick['short_description']['label'], 'quick edit label');

	$sets = pg_variant_set_list_columns();
	pg_assert_same('Product Name', $sets['short_description']['heading'], 'variant set list heading');

	pg_assert_same('Product Name', pg_ai_write_target_label('product_short'), 'AI write label');
}

function test_product_name_label_comes_first_on_the_product_screen()
{
	$php = product_name_label_source('product_builder.php');

	$short = strpos($php, '<label for="short_description" class="form-label">\' . lang(\'Product Name\') . \'</label>');
	$sku   = strpos($php, '<label for="name" class="form-label">\' . lang(\'Product ID / SKU\') . \'</label>');

	pg_assert_true($short !== false, 'the name box is labelled Product Name');
	pg_assert_true($sku !== false, 'the SKU box keeps its label');
	pg_assert_true($short < $sku, 'Product Name comes before Product ID / SKU');
	pg_assert_contains('id="name" class="form-control" maxlength="100" required', $php, 'the SKU stays required');

	// The preview's bold line is the name customers see.
	pg_assert_contains('<div class="pg-pb-wf-line fw-semibold" id="pg_pb_wf_short">', $php);
	pg_assert_contains('<div class="pg-pb-wf-line fw-semibold" id="pg_pb_wf_short2">', $php);
	pg_assert_contains("'Product Name'       => lang('Product Name'),", $php, 'label for the script');
}

function test_product_name_label_still_empty_order()
{
	$js = product_name_label_source('assets/js/product_builder.js');

	$short = strpos($js, "if (!short) { todo.push(label('Product Name')); }");
	$sku   = strpos($js, "if (!name)  { todo.push(label('Product ID / SKU')); }");

	pg_assert_true($short !== false && $sku !== false, 'both are listed');
	pg_assert_true($short < $sku, 'Product Name is listed before the SKU');
	pg_assert_same(false, strpos($js, "label('Short Description')"), 'no product label says Short Description');
}
