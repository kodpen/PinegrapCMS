<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page of a ready design writes no price of its own shop as text: the
 * figure is drawn from the product (pg_design_template_price_widget() in
 * includes/fn/design_template_prices.php), so a changed price changes it
 * too. The cards of four shops draw the product's picture, and the icon of
 * its kind while it has none.
 *
 * Run: php tools/test.php design_template_shop_prices
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_prices.php');

// Every node of a tree, a widget's place left out: its tree is its own.
function _test_shop_prices_nodes($node, &$out)
{
	if (!is_array($node)) return;
	$out[] = $node;
	foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
		_test_shop_prices_nodes($child, $out);
	}
}

// The texts a page or a widget writes itself, a bound one left out.
function _test_shop_prices_texts($tree)
{
	$nodes = array();
	_test_shop_prices_nodes($tree, $nodes);
	$out = array();
	foreach ($nodes as $node) {
		$props = isset($node['props']) ? $node['props'] : array();
		if (isset($props['_bindings']['text']) || !isset($props['text']) || !is_string($props['text'])) continue;
		$out[] = $props['text'];
	}
	return $out;
}

// "<template>|<page or widget>|<text>" of every text that holds a figure the
// template's shop asks for a product.
function _test_shop_prices_written()
{
	static $found = null;
	if ($found !== null) return $found;
	$found = array();
	$currency = defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : 'USD';

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);
		$figures = array();
		foreach (isset($tpl['catalog']['groups']) ? $tpl['catalog']['groups'] : array() as $group) {
			foreach (isset($group['products']) ? $group['products'] : array() as $product) {
				$prices = isset($product['price']) ? $product['price'] : 0;
				$amount = is_array($prices) ? (isset($prices[$currency]) ? $prices[$currency] : reset($prices)) : $prices;
				if ($amount > 0) $figures[(string) round($amount * 100)] = true;
			}
		}
		if (!$figures) continue;

		foreach (array('pages', 'shared', 'widgets') as $part) {
			foreach (isset($tpl[$part]) ? $tpl[$part] : array() as $key => $one) {
				$key = isset($one['key']) ? $one['key'] : $key;
				foreach (_test_shop_prices_texts(isset($one['tree']) ? $one['tree'] : array()) as $text) {
					preg_match_all('/[$€£₺]\s?(\d[\d,]*(?:\.\d\d)?)/u', $text, $m);
					foreach ($m[1] as $figure) {
						if (isset($figures[(string) round((float) str_replace(',', '', $figure) * 100)])) $found[] = basename($file, '.php') . '|' . $key . '|' . $text;
					}
				}
			}
		}
		unset($tpl);
	}
	return $found = array_values(array_unique($found));
}

// Where the figure is another thing's: "<template>|<page or widget>" => what.
function _test_shop_prices_others()
{
	$gift = 'the amount the visitor chooses to give, carried to the donation';
	$session = 'the session itself; its voucher is the product';
	$lesson = 'a lesson, which costs what a pass does by chance';
	$health = 'a health service, no product';
	return array(
		'pinegrap-bikeshop|workshop'             => 'a service of the workshop; its voucher is the product',
		'pinegrap-bikeshop|fit'                  => 'the fitting itself; its voucher is the product',
		'pinegrap-charity|home'                  => $gift,
		'pinegrap-charity|donate'                => $gift,
		'pinegrap-charity|campaign_detail'       => $gift,
		'pinegrap-florist|delivery'              => 'the delivery fee of a zone',
		'pinegrap-pharmacy|home'                 => $health,
		'pinegrap-pharmacy|services'             => $health,
		'pinegrap-pharmacy|health_checks'        => $health,
		'pinegrap-pharmacy|service_health_checks' => $health,
		'pinegrap-pharmacy|service_travel_health' => $health,
		'pinegrap-photo|home'                    => $session,
		'pinegrap-photo|packages'                => $session,
		'pinegrap-photo|notice'                  => $session,
		'pinegrap-restaurant|tasting'            => 'the wine pairing, served at the table',
		'pinegrap-salon|services'                => 'a treatment in the price list',
		'pinegrap-skiresort|home'                => $lesson,
		'pinegrap-skiresort|ski_school'          => $lesson,
	);
}

function test_design_template_pages_write_no_price_of_the_shop()
{
	$others = _test_shop_prices_others();
	$met = array();
	$written = array();
	foreach (_test_shop_prices_written() as $line) {
		list($id, $page) = explode('|', $line, 3);
		if (isset($others[$id . '|' . $page])) $met[$id . '|' . $page] = true;
		else $written[] = $line;
	}
	pg_assert_same(array(), $written, 'a price of the shop stands in a text: draw it with pg_design_template_price_widget()');
	pg_assert_same(array(), array_values(array_diff(array_keys($others), array_keys($met))), 'no longer written: take it off the list');
}

// The widget: one product's price, or the lowest of a group; it needs the
// shop, belongs to no page and says nothing when there is no product.
function test_design_template_price_widget()
{
	$row = array('type' => 'semantic', 'props' => array('tag' => 'p', '_bindings' => array('eo_visible_if' => 'x')), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'span'), 'children' => array())));

	$from = pg_design_template_price_widget('deposit-from', 'deposits', $row);
	pg_assert_same(array('', 'ecommerce', 'deposit-from'), array($from['page'], $from['requires'], $from['slug']), 'the shop\'s, on any page');
	pg_assert_same('catalog_listing', $from['config']['regionType']);
	pg_assert_same('{{product_group:deposits}}', $from['config']['product_group_id']);
	pg_assert_same(array(1, 'price', 'ASC'), array($from['config']['max_results'], $from['config']['order_by_field'], $from['config']['order_by_direction']), 'the lowest');
	pg_assert_same('', trim($from['config']['empty_message']), 'nothing is said without a product');
	pg_assert_true($from['config']['empty_message'] !== '', 'an empty text would be the listing\'s own words');
	$drawn = $from['tree']['children'][0]['children'][0];
	pg_assert_same(array('eo_visible_if' => 'x'), $drawn['props']['_bindings'], 'the row keeps its bindings');
	pg_assert_same(3, count($drawn['children']), 'the row, its stock note and its reference line');
	pg_assert_contains('pg-hide-if-empty', $drawn['children'][1]['props']['cssClass'], 'the note goes when the product is in stock');
	pg_assert_contains('pg-hide-if-empty', $drawn['children'][2]['props']['cssClass'], 'the line goes without a reference price');

	$one = pg_design_template_price_widget('adoption-price', 'adoptions', $row, 'ZOO-1');
	$props = $one['tree']['children'][0]['children'][0]['props'];
	pg_assert_same(array('eo_visible_if' => 'x', 'show_if' => '__name'), $props['_bindings'], 'only the product\'s row is drawn');
	pg_assert_same(array('show_if' => array('op' => 'eq', 'value' => 'ZOO-1')), $props['_bindParams']);
	pg_assert_true($one['config']['max_results'] > 1, 'the product is found among the others');
}

// Every product a widget of one SKU names is in the group it lists, and
// within the rows it reads.
function test_design_template_price_widgets_name_a_product()
{
	$count = 0;
	foreach (array('zoo', 'coworking') as $name) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $name . '.php');
		foreach ($tpl['widgets'] as $key => $w) {
			if (!isset($w['tree']['children'][0]['children'][0]['props']['_bindings']['show_if']) || !isset($w['config']['empty_message']) || $w['config']['empty_message'] !== ' ') continue;
			$sku = $w['tree']['children'][0]['children'][0]['props']['_bindParams']['show_if']['value'];
			$group = trim(str_replace(array('{{product_group:', '}}'), '', $w['config']['product_group_id']));
			$skus = array_column($tpl['catalog']['groups'][$group]['products'], 'sku');
			pg_assert_true(in_array($sku, $skus, true), "$name $key: $sku is sold in $group");
			pg_assert_true(count($skus) <= $w['config']['max_results'], "$name $key: every product of $group is read");
			$count++;
		}
	}
	pg_assert_same(5, $count, 'three adoption levels and two plans');
}

// A card of these shops draws the product's picture with its words for who
// cannot see it, in a box of one shape; without a picture, the icon.
function test_design_template_shop_cards_draw_the_picture()
{
	foreach (array('bikeshop' => 2, 'music' => 1, 'sportsclub' => 1, 'brewery' => 1) as $name => $least) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $name . '.php');
		$cards = 0;
		foreach ($tpl['widgets'] as $key => $w) {
			if (!isset($w['config']['regionType']) || $w['config']['regionType'] !== 'catalog_listing') continue;
			$nodes = array();
			_test_shop_prices_nodes($w['tree'], $nodes);
			$shown = $icon = 0;
			foreach ($nodes as $n) {
				$b = isset($n['props']['_bindings']) ? $n['props']['_bindings'] : array();
				if (isset($b['eo_visible_if']) && $b['eo_visible_if'] === 'catalog_item_has_image') {
					$inner = array();
					_test_shop_prices_nodes($n, $inner);
					foreach ($inner as $i) {
						$ib = isset($i['props']['_bindings']) ? $i['props']['_bindings'] : array();
						if (!isset($ib['src']) || $ib['src'] !== '__image_url') continue;
						$shown++;
						pg_assert_same('__short_description', isset($ib['alt']) ? $ib['alt'] : '', "$name $key: the picture has the product's words");
						pg_assert_contains('ratio', $n['props']['cssClass'], "$name $key: one height for every picture");
					}
				}
				if (isset($b['show_if']) && $b['show_if'] === '__image_url' && $n['props']['_bindParams']['show_if']['op'] === 'empty') $icon++;
			}
			if ($shown === 0 && $icon === 0) continue;
			$cards++;
			pg_assert_same($shown, $icon, "$name $key: a picture or the icon, never both");
		}
		pg_assert_true($cards >= $least, "$name: its cards draw pictures ($cards)");
	}
}
