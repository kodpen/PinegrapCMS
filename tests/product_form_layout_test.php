<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product form a cart or an express order prints
 * (includes/templates/product_form.php): the mark of a required field on
 * every kind of field, and the number of the form in the page's language; the
 * same in the starter content's own layouts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/starter_dump.php');

/** The form printed for one line whose form holds the one field. */
function _pfl_printed($type, $required)
{
	defined('PG_INIT_LOADED') || define('PG_INIT_LOADED', true);

	$item = array('id' => 7, 'number_of_forms' => 2, 'form_title' => 'Health form', 'fields' => array(array(
		'id' => 3, 'type' => $type, 'label' => 'Heart trouble?', 'required' => $required,
		'size' => 0, 'maxlength' => 0, 'rows' => 0, 'cols' => 0, 'multiple' => 0, 'titles' => array(1 => array('title' => ''), 2 => array('title' => '')),
		'options' => array(array('label' => 'No', 'value' => 'No'), array('label' => 'Yes', 'value' => 'Yes')),
		'file_html' => array(1 => '<input type="file">', 2 => '<input type="file">'),
	)));

	ob_start();
	require PG_FUNCTIONS_DIR . '/includes/templates/product_form.php';

	return preg_replace('/\s+/', ' ', ob_get_clean());
}

function test_product_form_layout_marks_every_required_field()
{
	foreach (array('text box', 'text area', 'pick list', 'radio button', 'check box', 'file upload') as $type) {
		pg_assert_same(2, substr_count(_pfl_printed($type, 1), 'Heart trouble?*'), $type . ', required');
		pg_assert_same(0, substr_count(_pfl_printed($type, 0), 'Heart trouble?*'), $type . ', not required');
	}
}

function test_product_form_layout_numbers_the_forms()
{
	pg_assert_contains('Health form (2 of 2)', _pfl_printed('text box', 0), 'the number of the form');

	foreach (array('includes/templates/product_form.php', 'get_order_preview.php', 'get_express_order.php') as $file) {
		$code = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match("/quantity_number \\. ' of '|^\\s*of\\s*$/m", $code), $file . ' writes "of" in the page\'s language');
		pg_assert_contains("h(lang(' of '))", $code, $file);
	}
}

/** The starter content's layouts that hold $text, by file name. */
function _pfl_starter_layouts($text)
{
	$found = array();

	foreach (glob(pg_test_starter_path('english_default', 'layouts') . '/*.php') as $path) {
		$code = str_replace("\r\n", "\n", (string) file_get_contents($path));

		if (strpos($code, $text) !== false) {
			$found[basename($path)] = $code;
		}
	}

	return $found;
}

// Cart, express order, donation and quote pages of the starter content.
function test_starter_layouts_mark_every_required_field()
{
	$layouts = _pfl_starter_layouts("['label'])?>*<?php endif ?>") + _pfl_starter_layouts("<?php case 'radio button': ?>");
	$read = 0;

	foreach ($layouts as $file => $code) {
		if (strpos($code, "\$field['label']") === false) {
			continue;
		}

		$read++;
		pg_assert_same(0, preg_match_all("/\\\$field\\['label'\\]\\)\\?>\\s*<\\/label>/", $code), $file . ': a label without the star of a required field');
	}

	pg_assert_true($read >= 4, 'the layouts with a product form are read');
}

// Cart, checkout, order preview and receipt: forms and gift cards of one line.
function test_starter_layouts_number_the_forms_in_the_page_language()
{
	$layouts = _pfl_starter_layouts("\$item['number_of_forms'] > 1") + _pfl_starter_layouts("\$item['number_of_gift_cards'] > 1");

	pg_assert_true(count($layouts) >= 10, 'the layouts are read');

	foreach ($layouts as $file => $code) {
		pg_assert_same(0, preg_match('/^\s*of\s*$/m', $code), $file . ' writes "of" in the page\'s language');
		pg_assert_same(3, substr_count($code, "<?=h(lang(' of '))?>"), $file);
	}
}
