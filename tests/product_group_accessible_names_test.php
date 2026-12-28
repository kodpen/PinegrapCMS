<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for accessible names on the product attribute and product
 * group screens: option rows and their move/remove buttons, the default
 * option select, the products table row controls, the Modify Selected
 * button, the image picker tile and the barcode dialogs' close buttons.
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

function product_group_accessible_names_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The body of a top-level function in backend.src.js, up to the next one.
function product_group_accessible_names_js_function($name)
{
	$js = product_group_accessible_names_source('assets/js/backend.src.js');
	$start = strpos($js, "\nfunction " . $name . '(');
	pg_assert_true($start !== false, $name . '() not found');
	$end = strpos($js, "\nfunction ", $start + 1);

	return $end === false ? substr($js, $start) : substr($js, $start, $end - $start);
}

function test_product_group_accessible_names_move_buttons_are_named_buttons()
{
	// The icon beside each name is decoration: hidden, whichever icon it is.
	$icons = array(
		'init_product_attribute_options' => array('<i class="bi bi-arrow-up" aria-hidden="true"></i>', '<i class="bi bi-arrow-down" aria-hidden="true"></i>'),
		'init_product_group_attributes' => array('<span class="material-icons" aria-hidden="true">north</span>', '<span class="material-icons" aria-hidden="true">south</span>'),
	);

	foreach ($icons as $function => $icon) {
		$body = product_group_accessible_names_js_function($function);

		pg_assert_false(strpos($body, '>north</a>') !== false, $function . ': move up is still an anchor named north');
		pg_assert_false(strpos($body, '>south</a>') !== false, $function . ': move down is still an anchor named south');
		pg_assert_contains('aria-label="\' + h(label[\'Move Up\']) + \'">' . $icon[0] . '</button>', $body, $function);
		pg_assert_contains('aria-label="\' + h(label[\'Move Down\']) + \'">' . $icon[1] . '</button>', $body, $function);
		pg_assert_contains(".prop('disabled', true)", $body, $function . ': real disabled property');
	}

	$options = product_group_accessible_names_js_function('init_product_attribute_options');
	pg_assert_false(strpos($options, '>delete</a>') !== false, 'remove is still an anchor named delete');
	pg_assert_contains('aria-label="\' + h(label[\'Remove\']) + \'"><i class="bi bi-trash3" aria-hidden="true"></i></button>', $options);
}

function test_product_group_accessible_names_option_label_and_default_option()
{
	$options = product_group_accessible_names_js_function('init_product_attribute_options');
	pg_assert_contains('class="option_label pg-input flex-grow-1 w-auto" style="flex-basis:14rem; min-width:0;" aria-label="\' + h(label[\'Option\']) + \'"', $options);

	$form = product_group_accessible_names_source('includes/forms/product_attribute_form.php');
	pg_assert_contains('"Option":"\' . lang(\'Option\') . \'"', $form);
	pg_assert_false(strpos($form, 'Atribute Options') !== false, 'Atribute Options typo');
	pg_assert_contains("lang('Attribute Options')", $form);

	$group = product_group_accessible_names_js_function('init_product_group_attributes');
	pg_assert_contains('<label class="form-label" for="default_option_id_\' + attribute.id + \'">', $group);
	pg_assert_contains('<label class="input-group-text pg-attribute-default-label" for="default_option_id_\' + attribute.id + \'">', $group);
	pg_assert_contains('<select id="default_option_id_\' + attribute.id + \'" class="default_option_id form-control">', $group);
	pg_assert_contains('<div class="input-group pg-attribute-default">', $group);

	// Below 576px the add-on hides so the select keeps its width (#4448).
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains(".pg-attribute-default > .pg-attribute-default-label {\n    display: none;", $css);
}

function test_product_group_accessible_names_image_tile_and_barcode_dialogs()
{
	$js = product_group_accessible_names_source('assets/js/backend.src.js');

	pg_assert_false(strpos($js, 'title="remove"') !== false, 'image tile remove still named by title="remove"');
	// Every pick is a picture tile (pgPicsTile()): Remove named, the
	// picture decorative beside the tile's name.
	pg_assert_contains('<button type="button" class="pg-pic-tool pg-pic-remove" aria-label="\' + h(pgLang(\'Remove\')) + \'"', $js);
	pg_assert_contains('<img class="pg-pic-img" src="\' + h(thumb) + \'"', $js);
	pg_assert_contains('alt="" draggable="false"', $js);

	pg_assert_false(strpos($js, '<button type="button" class="btn-close" data-bs-dismiss="dialog"></button>') !== false, 'a dialog close button without aria-label');
	pg_assert_contains('<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="\' + h(_L(\'Close\')) + \'"></button>', $js);
	pg_assert_contains('<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="\' + h(pgLang(\'Close\')) + \'"></button>', $js);

	$output = product_group_accessible_names_source('includes/fn/output.php');
	pg_assert_contains("'Remove' => lang('Remove'),", $output);
	pg_assert_contains("'Close' => lang('Close'),", $output);
}

function test_product_group_accessible_names_products_table_rows()
{
	$php = product_group_accessible_names_source('includes/forms/product_group_form.php');
	pg_assert_contains('name="products[]"', $php);
	pg_assert_contains('aria-label="\' . h(lang(array(\'string\' => \'Select {var:1}\', \'vars\' => array($item[\'name\'])))) . \'"', $php, 'row checkbox');
	// The order is set with the grip (a hidden box is posted): the grip names its product.
	pg_assert_contains("\$move_label = lang(array('string' => 'Move {var:1}', 'vars' => array(\$item['name'])));", $php, 'the grip names its product');
	pg_assert_contains('class="pg-icon-button pg-icon-button-sm pg-order-move" aria-label="\' . h($move_label) . \'"', $php, 'the grip has its name');
	pg_assert_contains('aria-label="\' . h(lang(\'Edit\') . \': \' . $item[\'name\']) . \'"', $php, 'the row\'s Edit names its product');

	// The other two places print the same row.
	pg_assert_contains('pg_product_group_form_row(', product_group_accessible_names_source('edit_product_group.php'));
	pg_assert_contains('pg_product_group_form_unselected_rows(', product_group_accessible_names_source('includes/panel/commerce.php'));
}

function test_product_group_accessible_names_group_screen_buttons_and_landmarks()
{
	$edit = product_group_accessible_names_source('edit_product_group.php');
	pg_assert_contains('aria-label="\' . h(lang(\'Modify Selected Products\')) . \'"', $edit);
	pg_assert_contains('<span class="material-icons" aria-hidden="true">living</span></button>', $edit);
	pg_assert_false(strpos($edit, 'material-icons" onclick="convert_product_group_to_product_form') !== false, 'Modify Selected named by its ligature');
	// The bar is drawn by pg_screen_toolbar(), which names it Button Bar.
	pg_assert_contains('pg_screen_toolbar(', $edit);
	// The save bar landmark is drawn by pg_product_group_form_layout().
	pg_assert_contains('pg_product_group_form_layout(array(', $edit);
	pg_assert_false(strpos($edit, 'aria-label="data edit buttons ') !== false, 'literal English landmark');

	$add = product_group_accessible_names_source('add_product_group.php');
	pg_assert_contains('pg_product_group_form_layout(array(', $add);
	pg_assert_contains('aria-label="\' . h(lang(\'data edit buttons\')) . \'"', product_group_accessible_names_source('includes/forms/product_group_form.php'));

	$form = product_group_accessible_names_source('includes/forms/product_group_form.php');
	pg_assert_false(strpos($form, '<label for="address_name" class="input-group-text material-icons"') !== false, 'icon label joins the Catalog Name field name');
}
