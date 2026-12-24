<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the options of a designed product page reaching the cart: the
 * lists and radios are posted by name (_civ_expand_variant_attr_markers()),
 * once for each attribute, and the options seen chosen decide which product
 * is added (pg_catalog_designed_options_match(), catalog_detail.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php';

// What a browser without scripts posts of the attributes 4 and 5, drawn with
// the options 10 and 20, once $pick (id of a control => option id) is made.
function designed_options_test_posted(array $styles, array $pick)
{
	$markers = '';
	foreach ($styles as $style) {
		$markers .= '<!--pg-variant-attr:' . base64_encode(json_encode(array('renderStyle' => $style))) . '-->';
	}
	$html = _civ_expand_variant_attr_markers($markers, array(
		4 => array('label' => 'Card', 'options' => array(10 => 'Fifty', 11 => 'Hundred')),
		5 => array('label' => 'Paper', 'options' => array(20 => 'Matt', 21 => 'Glossy')),
	), array(4 => 10, 5 => 20));
	$dom = new DOMDocument();
	@$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
	$x = new DOMXPath($dom);
	$post = array();

	foreach ($x->query('//select[@name]') as $list) {
		$name = $list->getAttribute('name');
		pg_assert_false(isset($post[$name]), $name . ' is one control');
		$chosen = $x->query('.//option[@selected]', $list)->item(0);
		$post[$name] = isset($pick[$name]) ? (string) $pick[$name] : $chosen->getAttribute('value');
	}

	foreach ($x->query('//input[@type="radio"]') as $radio) {
		$name = $radio->getAttribute('name');
		if (isset($pick[$name]) ? ((string) $pick[$name] === $radio->getAttribute('value')) : $radio->hasAttribute('checked')) {
			pg_assert_false(isset($post[$name]), $name . ' is one group and no list has its name');
			$post[$name] = $radio->getAttribute('value');
		}
	}

	return $post;
}

function designed_options_test_products()
{
	return array(
		70 => array(4 => array(10), 5 => array(20)),
		71 => array(4 => array(11), 5 => array(20)),
		72 => array(4 => array(11), 5 => array(21)),
	);
}

function designed_options_test_match(array $post, $posted_id = 70, $products = null, array $no_value = array())
{
	$products = ($products === null) ? designed_options_test_products() : $products;

	return pg_catalog_designed_options_match($products, $posted_id, isset($products[$posted_id]) ? $products[$posted_id] : array(), pg_catalog_designed_options($post), $no_value);
}

// Buttons wider than the row go on to the next one, and one long word breaks.
function test_designed_options_button_group_wraps()
{
	$html = _civ_expand_variant_attr_markers('<!--pg-variant-attr:' . base64_encode(json_encode(array('renderStyle' => 'button_group'))) . '-->', array(4 => array('label' => 'Card', 'options' => array(10 => 'Fifty', 11 => 'Hundred'))), array(4 => 10));

	pg_assert_contains('<div class="btn-group flex-wrap ', $html);
	pg_assert_same(2, substr_count($html, 'btn btn-outline-primary text-break'), 'each option');
}

function test_designed_options_each_style_posts_the_choice()
{
	foreach (array('select', 'radio', 'button_group', 'button_list') as $style) {
		pg_assert_same(array('attribute_4' => '10', 'attribute_5' => '20'), designed_options_test_posted(array($style), array()), $style . ': as drawn');
		$post = designed_options_test_posted(array($style), array('attribute_4' => 11));
		pg_assert_same(array('attribute_4' => '11', 'attribute_5' => '20'), $post, $style . ': the second option');
		pg_assert_same(array(71, ''), designed_options_test_match($post), $style . ': its product, not the one drawn first');
	}
}

function test_designed_options_a_choice_in_either_copy()
{
	foreach (array('select', 'radio', 'button_group') as $style) {
		$styles = array($style, 'select');
		pg_assert_same(array(70, ''), designed_options_test_match(designed_options_test_posted($styles, array())), $style . ': as drawn');
		pg_assert_same(array(71, ''), designed_options_test_match(designed_options_test_posted($styles, array('attribute_4' => 11))), $style . ': in the first copy');
		pg_assert_same(array(72, ''), designed_options_test_match(designed_options_test_posted($styles, array('attribute_4' => 11, 'attribute_5_2' => 21))), $style . ': one in each copy');
	}

	pg_assert_same(array(0, 'incomplete'), designed_options_test_match(array('attribute_4' => '11', 'attribute_4_2' => '12', 'attribute_5' => '20')), 'the copies say two different things');
}

function test_designed_options_what_fits_no_product_is_refused()
{
	pg_assert_same(array(0, 'none'), designed_options_test_match(array('attribute_4' => '10', 'attribute_5' => '21')), 'a combination that does not exist, or is switched off');
	pg_assert_same(array(0, 'incomplete'), designed_options_test_match(array('attribute_4' => '11', 'attribute_5' => '')), 'a list put back to Select...');
	pg_assert_same(array(0, 'incomplete'), designed_options_test_match(array('attribute_4' => '11')), 'radios with none picked are not posted');
	pg_assert_same(array(0, 'incomplete'), designed_options_test_match(array('attribute_4' => array('11'), 'attribute_5' => '20')), 'an array');
	pg_assert_same(array(0, 'none'), designed_options_test_match(array('attribute_4' => '11', 'attribute_5' => '20'), 70, designed_options_test_products() + array(73 => array(4 => array(11), 5 => array(20)))), 'two fit: nothing is guessed');
}

function test_designed_options_with_scripts_the_product_stays()
{
	$twins = designed_options_test_products() + array(73 => array(4 => array(11), 5 => array(20)));
	pg_assert_same(array(73, ''), designed_options_test_match(array('attribute_4' => '11', 'attribute_5' => '20'), 73, $twins), 'the script\'s product has the options');
	pg_assert_same(array(71, ''), designed_options_test_match(array('attribute_4' => '11', 'attribute_5' => '20'), 72), 'they differ: the options seen win');
	pg_assert_same(array(70, ''), pg_catalog_designed_options_product(array('product_id' => '70', 'quantity' => '1', 'pg_civ_attr_4' => '11'), 70, '/shop/card'), 'a page drawn before the names: nothing is read');
}

function test_designed_options_no_thanks()
{
	$products = array(70 => array(4 => array(10)), 71 => array(4 => array(10), 5 => array(20)));
	pg_assert_same(array(70, ''), designed_options_test_match(array('attribute_4' => '10', 'attribute_5' => '29'), 71, $products, array(29 => true)));
	pg_assert_same(array(71, ''), designed_options_test_match(array('attribute_4' => '10', 'attribute_5' => '20'), 70, $products, array(29 => true)));
	pg_assert_same(array(70, ''), designed_options_test_match(array('attribute_4' => '10', 'attribute_5' => ''), 70, $products), 'a product without the attribute, left as it was drawn');
}

function test_designed_options_asked_before_the_sale()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/catalog_detail.php');
	$asked = strpos($page, 'pg_catalog_designed_options_product($_POST');
	pg_assert_true($asked !== false && $asked < strpos($page, 'FROM products'), 'so price, stock and sale are read of the product chosen');
	pg_assert_contains("} elseif ((string) \$liveform->get_field_value('page_id') === '') {", $page, 'a classic page\'s product stays');
}
