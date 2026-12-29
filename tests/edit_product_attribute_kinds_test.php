<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an attribute's kind and use on Create and Edit Product: the dot
 * on an option's chip, a typed number that finds its option, the slots of a
 * way to look at the product and the pictures bound to them, a quality of one
 * option on Create Product, and the picture an option row of the API and the
 * Workspace carries. Attribute 1 is Color, a shopper's choice; 6 "Cable" a
 * number of meters; 7 "Light" a way to look at the product; 8 "Made of" a
 * quality it has one of; 9 "Fits" one it can have several of.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_pictures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_view_form.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

function edit_product_kinds_test_settings()
{
	return array(
		1 => pg_product_attribute_settings_of(array('kind' => 'color')),
		6 => pg_product_attribute_settings_of(array('kind' => 'number', 'unit' => 'm')),
		7 => pg_product_attribute_settings_of(array('role' => 'view')),
		8 => pg_product_attribute_settings_of(array('role' => 'quality', 'kind' => 'color')),
		9 => pg_product_attribute_settings_of(array('role' => 'quality', 'several' => '1')),
	);
}

function edit_product_kinds_test_with($work)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = edit_product_kinds_test_settings();

	try {
		return $work();
	} finally {
		$state = $before;
	}
}

function edit_product_kinds_test_attributes()
{
	$option = function ($id, $label, $more = array()) {
		return $more + array('id' => (string) $id, 'label' => $label, 'color' => '', 'color2' => '', 'image_name' => '');
	};

	return array(
		1 => array('id' => '1', 'name' => 'Color', 'label' => '', 'options' => array($option(10, 'Red', array('color' => 'D32F2F')), $option(11, 'Clear'))),
		6 => array('id' => '6', 'name' => 'Cable', 'label' => '', 'options' => array($option(60, '1,5'))),
		7 => array('id' => '7', 'name' => 'Light', 'label' => '', 'options' => array($option(71, 'Lit "on"'), $option(72, 'Unlit'))),
		8 => array('id' => '8', 'name' => 'Made of', 'label' => '', 'options' => array($option(81, 'Brass', array('color' => 'B5A642')), $option(82, 'Steel'))),
		9 => array('id' => '9', 'name' => 'Fits', 'label' => '', 'options' => array($option(91, 'A'), $option(92, 'B'))),
	);
}

/* ------------------------------------------------- the attribute card */

function test_edit_product_kinds_chip_shows_the_dot()
{
	$settings = edit_product_kinds_test_settings();
	$attributes = edit_product_kinds_test_attributes();
	$red = pg_pb_render_option_chip($attributes[1]['options'][0], true, $settings[1]);

	pg_assert_contains('--pg-option-1: #D32F2F', $red);
	pg_assert_contains('aria-hidden="true"><span class="pg-option-sample', $red, 'the label is said once');
	pg_assert_contains('data-label="Red"', $red);
	pg_assert_false(strpos(pg_pb_render_option_chip($attributes[1]['options'][1], false, $settings[1]), 'pg-option-sample'), 'without a color: its words alone, no button in a button');

	$cable = pg_pb_render_option_chip($attributes[6]['options'][0], false, $settings[6]);
	pg_assert_contains('>1,5 m</label>', $cable, 'a number with its unit');
	pg_assert_contains('data-label="1,5"', $cable, 'the SKU and the variant take the label');
	pg_assert_same(pg_pb_render_option_chip(array('id' => 10, 'label' => 'Red')), pg_pb_render_option_chip(array('id' => 10, 'label' => 'Red'), false, pg_product_attribute_settings_of(array())), 'a site before the kinds');
}

function test_edit_product_kinds_number_card_takes_a_number()
{
	edit_product_kinds_test_with(function () {
		$attributes = edit_product_kinds_test_attributes();
		$number = pg_pb_render_attribute_card($attributes[6], array(60), 0, true);
		$color = pg_pb_render_attribute_card($attributes[1], array(), 0, true);

		pg_assert_contains('data-pg-number', $number);
		pg_assert_contains('inputmode="decimal"', $number);
		pg_assert_contains('aria-describedby="pg_pb_number_6_help"', $number);
		pg_assert_contains('id="pg_pb_number_6_help"', $number);
		pg_assert_false(strpos($number, 'pg-pb-option-add-open'), 'the box stands open');
		pg_assert_contains('pg-pb-option-add-open', $color);
		pg_assert_false(strpos($color, 'data-pg-number'));
	});
}

// The number typed is held against the amounts, not the letters.
function test_edit_product_kinds_number_finds_its_option()
{
	$options = array(
		array('id' => '60', 'label' => '1,5', 'amount' => '1.5000'),
		array('id' => '61', 'label' => 'long', 'amount' => '0.0000'),
		array('id' => '62', 'label' => '2.0', 'amount' => '2.0000'),
		array('id' => '63', 'label' => '1.500', 'amount' => '1500.0000'),
	);
	$find = function ($typed, $comma = true) use ($options) {
		return pg_product_attribute_number_option($typed, $options, $comma);
	};

	pg_assert_same(60, $find('1.5'), 'a dot');
	pg_assert_same(60, $find(' 1,50 '), 'a comma, a needless zero');
	pg_assert_same(60, $find('١٫٥'), 'an Arabic keyboard');
	pg_assert_same(62, $find('2', false));
	pg_assert_same(63, $find('1500', false), 'the amount, whatever the label reads as here');
	pg_assert_same(63, $find('1.500'), 'the very label, though it has two readings');
	pg_assert_same(0, $find('0'), 'a label that is no number stands for no 0');
	pg_assert_same(0, $find('3'));
	pg_assert_same(0, $find('long way'));
	pg_assert_same(64, pg_product_attribute_number_option('0', array(array('id' => 64, 'label' => '0', 'amount' => '0.0000')), false));

	$action = (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_attribute_action.php');
	pg_assert_true(strpos($action, 'pg_product_attribute_several_lock()') < strpos($action, 'pg_product_attribute_number_option('), 'looked up under the lock: two people typing one number make one option');
}

/* ----------------------------------------- a quality on Create Product */

function test_edit_product_kinds_quality_of_one_option_on_create()
{
	edit_product_kinds_test_with(function () {
		$attributes = edit_product_kinds_test_attributes();
		$edit = pg_product_several_fields_html($attributes, array(81));
		$create = pg_product_several_fields_html($attributes, array(), true);

		pg_assert_contains('name="several_shown" value="9"', $edit, 'Edit Product has a card for it');
		pg_assert_false(strpos($edit, 'type="radio"'));
		pg_assert_contains('name="several_shown" value="8,9"', $create);
		pg_assert_contains('type="radio" class="radio" name="several_options[8]" value="81"', $create);
		pg_assert_contains('type="radio" class="radio" name="several_options[8]" value="" checked', $create, 'none, until one is chosen');
		pg_assert_contains('--pg-option-1: #B5A642', $create, 'its color');
		pg_assert_contains('type="checkbox" class="pg-checkbox" name="several_options[]" value="91"', $create);

		// What such a post comes to: ids only, the "none" row is nothing.
		$posted = pg_product_several_posted(array('several_options' => array(8 => '81', 0 => '91'), 'several_shown' => '8,9', 'several_were' => ''));
		pg_assert_same(array(81, 91), $posted['picked']);
		pg_assert_same(array(), pg_product_several_posted(array('several_options' => array(8 => ''), 'several_shown' => '8,9'))['picked']);

		$after = pg_product_options_after(array(array('attribute_id' => 1, 'option_id' => 10)), null, array(8 => array(81), 9 => array(91)), array(8, 9), array(), pg_product_attribute_hold_ids());
		pg_assert_same(array('1:10', '8:81', '9:91'), array_map(function ($pair) {
			return $pair['attribute_id'] . ':' . $pair['option_id'];
		}, $after['pairs']), 'beside the variant\'s own option');
		pg_assert_same(array(), $after['cut']);
	});
}

/* ------------------------------------------------- a view's pictures */

function test_edit_product_kinds_view_slots()
{
	edit_product_kinds_test_with(function () {
		$attributes = edit_product_kinds_test_attributes();
		$html = pg_product_view_fields_html($attributes, array(71 => 'https://CDN.example/lit.jpg', 72 => 'other-product.jpg'), array('front.jpg', 'https://cdn.example/lit.jpg'));

		pg_assert_same(2, substr_count($html, 'data-pg-view-slot='), 'a slot an option, the view alone');
		pg_assert_contains('name="view_pictures[71]" value="https://cdn.example/lit.jpg"', $html, 'the product\'s own spelling');
		pg_assert_contains('name="view_were[71]" value="https://cdn.example/lit.jpg"', $html);
		pg_assert_contains('name="view_pictures[72]" value=""', $html, 'a picture the product no longer has');
		pg_assert_contains('aria-label="' . h(lang('Change') . ': Lit "on"') . '"', $html);
		pg_assert_contains('aria-label="' . h(lang('Choose a picture') . ': Unlit') . '"', $html);
		pg_assert_contains('aria-haspopup="dialog"', $html);
		pg_assert_same(2, substr_count($html, 'type="button"'));

		pg_assert_same('', pg_product_view_fields_html(array(1 => $attributes[1]), array(), array('front.jpg')), 'nothing without a view');
	});

	pg_assert_same('', pg_product_view_fields_html(edit_product_kinds_test_attributes(), array(), array('front.jpg')), 'a site before the kinds');

	$lists = pg_pb_list_fields();
	pg_assert_same(array(1, 1), array($lists['view_pictures'] ?? 0, $lists['view_were'] ?? 0), 'the save takes the two lists');
}

function edit_product_kinds_test_rows($rows)
{
	return implode(' ', array_map(function ($row) {
		return $row['option_id'] . '=' . $row['image_name'];
	}, $rows));
}

function test_edit_product_kinds_view_rows_after_a_save()
{
	$stored = array(
		array('attribute_id' => '7', 'option_id' => '71', 'image_name' => 'lit.jpg'),
		array('attribute_id' => '7', 'option_id' => '73', 'image_name' => ''),
	);
	$after = function ($pictures, $were, $own = array('front.jpg', 'lit.jpg', 'dark.jpg')) use ($stored) {
		$posted = pg_product_view_posted(array('view_pictures' => $pictures, 'view_were' => $were));

		return pg_product_view_rows_after($stored, $posted, array(71 => 7, 72 => 7, 73 => 7), $own);
	};

	pg_assert_same($stored, $after(array(), array()), 'a form that drew no slot');
	pg_assert_same($stored, $after(array(71 => 'lit.jpg', 72 => '', 73 => ''), array(71 => 'lit.jpg', 72 => '', 73 => '')), 'saved without a change');
	pg_assert_same($stored, $after(array(71 => 'old.jpg'), array(71 => 'old.jpg')), 'another person\'s change stays');
	pg_assert_same('71=dark.jpg 73= 72=front.jpg', edit_product_kinds_test_rows($after(array(71 => 'dark.jpg', 72 => 'FRONT.jpg'), array(71 => 'lit.jpg', 72 => ''))), 'changed and chosen');
	pg_assert_same('73=', edit_product_kinds_test_rows($after(array(71 => ''), array(71 => 'lit.jpg'))), 'taken off');
	pg_assert_same('73=', edit_product_kinds_test_rows($after(array(71 => 'lit.jpg'), array(71 => 'lit.jpg'), array('front.jpg'))), 'the picture left the product');
	pg_assert_same($stored, $after(array(72 => 'secret.jpg', 99 => 'front.jpg'), array(72 => '', 99 => '')), 'no picture of the product, no option of a view');
	pg_assert_same(array(), pg_product_view_posted(array('view_pictures' => 'x', 'view_were' => array(array())))); 
}

// The writers against a small shop in SQLite.
function test_edit_product_kinds_writers_keep_the_pictures()
{
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_view_pictures_run.php') . ' 2>&1', $out);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($answer), implode("\n", $out));

	if (!is_array($answer) || isset($answer['skipped'])) {
		return;
	}

	pg_assert_same('1:10= 7:71=lit.jpg', $answer['start']);
	pg_assert_same(array('1:10= 7:71=lit.jpg', 0), $answer['unchanged'], 'nothing is written');
	pg_assert_same('1:10= 7:71=lit.jpg', $answer['not_drawn'], 'a form without the slots');
	pg_assert_same('1:11= 7:71=lit.jpg 7:72=dark.jpg', $answer['changed'], 'the choice beside it');
	pg_assert_same('1:11= 7:72=dark.jpg', $answer['picture_gone'], 'the save took lit.jpg off the product');
	pg_assert_same('1:11= 7:72=dark.jpg', $answer['images_reordered'], 'the API and the Workspace write the pictures in another order');
	pg_assert_same('1:11= 7:72=dark-copy.jpg', $answer['images_moved'], 'an address became a file of the site');
	pg_assert_same('1:11=', $answer['images_replaced']);
	pg_assert_same(2, $answer['reads_without_views'], 'a shop without a view is asked for the alt texts and the last gallery row alone');
}

/* ------------------------------------------- the copies and the readers */

function test_edit_product_kinds_bulk_copy_offers_no_view()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_products.php');

	pg_assert_same(2, substr_count($source, 'pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)'), 'not in the field, not from a post: one option in place of a view would lose its pictures');
}

function test_edit_product_kinds_option_rows_carry_image()
{
	pg_assert_same('string?', api_product_schema()['attributes'][0]['image'] ?? null);
	pg_assert_same(array('attribute_id', 'name', 'label', 'option_id', 'option', 'image'), array_keys(api_product_schema()['attributes'][0]));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach.php');

	$options = array(array('attribute_id' => 1, 'option_id' => 10), array('attribute_id' => 7, 'option_id' => 71));
	$record = array('__options' => $options, '__option_images' => array('7:71' => 'lit.jpg'));

	pg_assert_same(array($options[0], $options[1] + array('image' => 'lit.jpg')), ws_pr_options_read($record));
	pg_assert_same($options, ws_pr_options_read(array('__options' => $options)));
	pg_assert_same($options, ws_pr_options_value(ws_pr_options_read($record), 20, array(7)), 'what was read can be sent back');
	pg_assert_contains('image', ws_pr_guide('product', array('options' => array())));
}
