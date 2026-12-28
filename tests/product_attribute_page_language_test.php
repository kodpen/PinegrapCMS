<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of a product's attributes on a page in another
 * language: a view's switch, a range, a tick, the chips of the filters in use
 * and the choices of the classic product page. A translation belongs to the
 * text as the shop stored it, a label's closing colon included ("Light:").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// The answer of $code on a page in German ($translated) or in the site's own
// language. Attribute 2 is a color, 5 a number, 7 a yes or no, 8 a view.
function product_attribute_page_language_test_run($translated, $code)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . '$translated = ' . var_export($translated, true) . ";\n" . <<<'PHP'
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$words = array('Light:' => 'Licht:', 'Length:' => 'Länge:', 'Waterproof:' => 'Wasserdicht:', 'Color:' => 'Farbe:', 'Green' => 'Grün', 'Red' => 'Rot', 'Fit' => 'Passform', 'Slim' => 'Schmal', 'cm' => 'cm');
function pg_tr_data_text($text) { return $GLOBALS['translated'] ? ($GLOBALS['words'][$text] ?? $text) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_catalog_range_form_html($class, $attributes) { return '<form' . $attributes . '>'; }
function pg_schema_has() { return true; }
function pg_format_input_amount($amount) { return $amount; }
function pg_transliterate_to_ascii($text) { return $text; }
function db_items($sql) {
	return (strpos($sql, 'INNER JOIN product_attribute_options') === false) ? array() : array(
		array('id' => '8', 'name' => 'light', 'label' => 'Light:', 'option_id' => '80', 'option_label' => 'Unlit'),
		array('id' => '8', 'name' => 'light', 'label' => 'Light:', 'option_id' => '81', 'option_label' => 'Lit'),
	);
}
foreach (array('product_attributes', 'product_choices_classic', 'catalog_list_range', 'product_view_shop', 'widgets_lists_product') as $file) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php';
}
$state = &pg_product_attribute_settings_state();
$state = array_map('pg_product_attribute_settings_of', array(1 => array('kind' => 'text'), 2 => array('kind' => 'color'), 5 => array('kind' => 'number', 'unit' => 'cm'), 7 => array('kind' => 'yesno'), 8 => array('role' => 'view')));
PHP
	. "\n" . $code);
}

// $code once on the German page and once on the site's own.
function product_attribute_page_language_test_both($german, $own, $code)
{
	foreach (array(array(true, $german), array(false, $own)) as $case) {
		$answer = product_attribute_page_language_test_run($case[0], $code);

		if ($answer === null) {
			return;
		}

		pg_assert_same($case[1], $answer);
	}
}

function test_product_attribute_page_language_names_without_their_colon()
{
	product_attribute_page_language_test_both(array('Licht', 'Wasserdicht', 'Länge', 'Wasserdicht', 'Länge: ≥ 10 cm'), array('Light', 'Waterproof', 'Length', 'Waterproof', 'Length: ≥ 10 cm'), <<<'PHP'
$tick = pg_catalog_range_filter_html(7, array('attr_label' => 'Waterproof:'), array('kind' => 'yesno', 'hidden' => '', 'value' => 71, 'ticked' => false), 3);
$range = pg_catalog_range_filter_html(5, array('attr_label' => 'Length:'), array('kind' => 'number', 'hidden' => '', 'slide' => null, 'unit' => 'cm', 'min' => '', 'max' => '', 'low' => '1', 'high' => '9'), 3);
preg_match('~<label[^>]*>([^<]*)~', $tick, $name);
preg_match('~role="group" aria-label="([^"]*)"~', $range, $group);
echo json_encode(array(pg_product_view_names()[8]['title'], $name[1], $group[1], pg_catalog_range_chip(7, 'yesno', 71, 'Waterproof:'), pg_catalog_range_chip(5, 'number', '10..', 'Length:')));
PHP
	);
}

function test_product_attribute_page_language_filter_chips()
{
	product_attribute_page_language_test_both(array('Farbe: Grün', 'Passform: Schmal', 'Farbe: #99', 'Attribute: #1'), array('Color: Green', 'Fit: Slim', 'Color: #99', 'Attribute: #1'), <<<'PHP'
$color = array('attr_label' => 'Color:', 'options' => array(array('option_id' => 21, 'option_label' => 'Green')));
$fit = array('attr_label' => 'Fit', 'options' => array(array('option_id' => 10, 'option_label' => 'Slim')));
$rows = array_merge(
	pg_sw_list_active_filter_rows(array(2 => 21, 1 => 10), array(1 => $fit, 2 => $color), 'strval'),
	pg_sw_list_active_filter_rows(array(2 => 99, 9 => 1), array(2 => $color), 'strval')
);
echo json_encode(array_column($rows, '__filter_chip_label'));
PHP
	);
}

// The classic product page's script draws the drop-downs again from its own
// data, and the product's name and description with them.
function test_product_attribute_page_language_classic_script()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$answer = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . '$data = array(array("label" => "Color:", "options" => array(array("id" => "21", "label" => "Green", "look" => "<label for=\"a\"><span class=\"pg-attr-name\">Green</span></label>"))));' . "\n" . <<<'PHP'
$words = array('Color:' => 'Farbe:', 'Green' => 'Grün', 'A shirt' => 'Ein Hemd');
function pg_tr_language() { return 'de'; }
function pg_tr_render_scope($scope) { return ''; }
function pg_schema_has() { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function db_items($sql) {
	return array_map(function ($text, $word) { return array('hash' => pg_tr_hash($text, 'text'), 'text' => $word, 'engine' => '', 'status' => 'reviewed'); }, array_keys($GLOBALS['words']), $GLOBALS['words']);
}
require PG_FUNCTIONS_DIR . '/includes/translate/store.php';
require PG_FUNCTIONS_DIR . '/includes/translate/content.php';
$page = '<script>software.init_product_attributes({attributes: ' . json_encode($data) . ', default_full_description: ' . json_encode('<p>A shirt</p>') . '});</script>';
$other = '<script>other({"label":"Green"});</script>';
$drawn = pg_tr_render_db_texts($page . $other);
echo json_encode(array(strpos($drawn, 'Color:'), substr_count($drawn, 'Green'), substr_count($drawn, 'Grün'), strpos($drawn, 'Ein Hemd') > 0, strpos($drawn, 'Farbe:') > 0, strpos($drawn, $other) > 0));
PHP
	);

	if ($answer !== null) {
		pg_assert_same(array(false, 1, 2, true, true, true), $answer);
	}

	$page = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_catalog_detail.php');

	foreach (array('short_description', 'full_description', 'details', 'code') as $field) {
		pg_assert_same(2, substr_count($page, 'default_' . $field . ": ' . encode_json("), $field . ' is a string the page pass can read');
	}
}
