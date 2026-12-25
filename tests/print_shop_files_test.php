<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The customer's print file on a product form: a phone's HEIC photo is
 * refused with what to do where the field takes pictures, the designed cart's
 * file box names the types the field takes, a piece's answers keep the order
 * of the form whichever was given last, and a request too large for the
 * server names the largest single file as well.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

function print_shop_refusal($name, $rule, $bytes = 'plain')
{
	$path = tempnam(sys_get_temp_dir(), 'pgps');
	file_put_contents($path, $bytes);
	$refusal = pg_pfu_file_refusal(
		array('name' => $name, 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK, 'tmp_name' => $path),
		pg_pfu_rule_clean(array('upload' => $rule)), 0);
	unlink($path);

	return $refusal;
}

function test_print_shop_heic_photo_is_refused_with_what_to_do()
{
	$heic = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic" . str_repeat('x', 40);
	$pictures = array('images' => true, 'pdf' => true);

	pg_assert_same(pg_image_heic_refusal('IMG_1.HEIC'), print_shop_refusal('IMG_1.HEIC', $pictures, $heic), 'by its own name');
	pg_assert_same(pg_image_heic_refusal('image.jpg'), print_shop_refusal('image.jpg', $pictures, $heic), 'a phone names it .jpg');
	pg_assert_same('', print_shop_refusal('image.jpg', $pictures, "\xFF\xD8\xFF\xE0 a JPEG"), 'a JPEG is taken');
	pg_assert_same('', print_shop_refusal('IMG_1.HEIC', array('images' => true, 'extensions' => array('heic')), $heic), 'a field that names heic takes it');
	pg_assert_same('', print_shop_refusal('IMG_1.HEIC', array(), $heic), 'a field that takes any file takes it');
	pg_assert_contains('pdf', print_shop_refusal('IMG_1.HEIC', array('pdf' => true), $heic), 'a field without pictures names its types');
}

function test_print_shop_designed_cart_names_the_types()
{
	$field = array('id' => 11, 'label' => 'Artwork', 'type' => 'file upload', 'required' => 1, 'default_value' => '', 'rows_' => 0,
		'cols_' => 0, 'maxlength' => 0, 'multiple' => 0, 'information' => '', 'rules' => '{"upload":{"images":false,"pdf":true,"extensions":["ai"],"max_mb":0}}');
	$blocks = _pg_cart_item_form_blocks(41, array($field), array(), array(), 1, 'One Form per Product', '');

	pg_assert_same('.pdf,.ai', $blocks[0]['fields'][0]['accept']);
	pg_assert_contains(' accept=".pdf,.ai"', _pg_render_cart_item_form_html(41, $blocks));

	$field['rules'] = null;
	$open = _pg_cart_item_form_blocks(41, array($field), array(), array(), 1, 'One Form per Product', '');
	pg_assert_false(strpos(_pg_render_cart_item_form_html(41, $open), ' accept='), 'a field that takes any file names none');

	$node = array('type' => 'semantic', 'props' => array('tag' => 'input', '_bindings' => array('value' => 'form_field_file')), 'children' => array());
	$own = $node;
	$own['props']['_attrs'] = array(array('name' => 'accept', 'value' => '.png'));
	pg_sw_cart_form_control($node, 'cart');
	pg_sw_cart_form_control($own, 'cart');
	pg_assert_same('{{__field_accept}}', pg_sw_form_attr($node, 'accept'), 'the designed box takes the row\'s types');
	pg_assert_same('.png', pg_sw_form_attr($own, 'accept'), 'a design\'s own types stay');
	pg_assert_true(in_array('accept', pg_sw_attr_dropped_when_empty(), true), 'no types leaves the attribute out');
	pg_assert_contains("contact_field, \" . (pg_schema_has('form_fields', 'rules')", pg_test_read_source('pinegrap/includes/fn/widgets_catalog.php'), 'the cart reads the field\'s rule');
}

function test_print_shop_answers_keep_the_order_of_the_form()
{
	$order = pg_pfu_answer_order_sql();
	pg_assert_contains('form_fields.sort_order', $order);
	pg_assert_contains('form_data.id', $order, 'fields of one place keep the order stored');

	foreach (array('content.php' => 'get_submitted_product_form_content_without_form_fields', 'recipient_answers.php' => 'pg_recipient_line_rows') as $file => $function) {
		$source = pg_test_read_source('pinegrap/includes/fn/' . $file);
		$start = strpos($source, 'function ' . $function . '(');
		pg_assert_contains('pg_pfu_answer_order_sql()', substr($source, $start, 3000), $function);
	}
}

function test_print_shop_too_large_request_names_the_largest_file()
{
	$both = pg_upload_body_discarded_message(8388608, 2097152);
	pg_assert_contains(convert_bytes_to_string(2097152, 1), $both, 'the largest single file');
	pg_assert_contains(convert_bytes_to_string(8388608, 1), $both, 'and the whole request');
	pg_assert_same(pg_upload_body_discarded_message(8388608), pg_upload_body_discarded_message(8388608, 8388608), 'one limit is said once');

	foreach (array('cart_action.php', 'includes/fn/files.php') as $file) {
		pg_assert_contains("pg_upload_body_discarded_message(\$limits['post_max'], \$limits['file_max'])", pg_test_read_source('pinegrap/' . $file), $file);
	}
}
