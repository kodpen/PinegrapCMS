<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product lists (includes/fn/widgets_lists_product.php): the
 * catalog detail widget lists a product's images, its attribute values and
 * the products bought with it, drawn by the finish pass from the rows the
 * renderer published, keyed by the product's id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _wlp_node($tag, $class, $children = array(), $extra = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class) + $extra, 'children' => $children);
}

function _wlp_text($token, $class, $tag = 'span')
{
	return _wlp_node($tag, $class, array(), array('text' => 'Sample', '_bindings' => array('text' => $token)));
}

function _wlp_list($source, $children, $props = array())
{
	return array('type' => 'loop_area', 'props' => array('source' => $source) + $props, 'children' => $children);
}

// What the catalog detail renderer does: the tree split, the product's
// template filled once with pg_sw_fill_longest(), the rows of the lists it
// drew published for product $pid ($read: source => rows), then the
// finish pass. Returns array(finished markup, the sources it asked for).
function _wlp_detail($tree, $pid, $name, $read)
{
	$scope = pg_sw_finish_open(array('sid' => 77, 'kind' => 'catalog_item_view', 'email' => false));
	try {
		$split = _split_widget_tree($tree);
		$tpl = '';
		foreach ($split['loop_children'] as $child) $tpl .= _render_tree_node($child, 0, 0);
		$wanted = pg_sw_list_wanted('product');
		$rows = array();
		foreach ($read as $source => $list) {
			if (isset($wanted[$source])) $rows[$source][$pid] = $list;
		}
		pg_sw_list_publish('product', $rows);
		$html = pg_sw_sweep_tokens(pg_sw_fill_longest(trim($tpl), pg_sw_escape_token_values(array('__id' => (string)$pid, '__name' => $name))));
		return array(pg_sw_finish_widget_html($html, $scope), $wanted);
	} finally {
		pg_sw_finish_close();
	}
}

function _wlp_base()
{
	return defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
}

function _wlp_texts($html, $class)
{
	preg_match_all('#<[a-z][a-z0-9]* class="' . preg_quote($class, '#') . '"[^>]*>(.*?)</#s', $html, $m);
	return $m[1];
}

// Every product source's row keys are its tokens; the catalog detail view
// offers the product sources and the crumbs, the form views none.
function test_widget_lists_product_descriptors()
{
	$rows = array(
		'product.images'     => pg_sw_list_product_image_rows('a.jpg', array()),
		'product.attributes' => pg_sw_list_product_attr_rows(array(array('name' => 'color', 'label' => 'Colour', 'option_label' => 'Red', 'no_value' => '0'))),
		'product.related'    => pg_sw_list_product_related_rows(array(array('id' => 4, 'name' => 'Cup'))),
		'product.bundle_items' => pg_sw_list_product_bundle_rows(array(array('product_id' => 4, 'quantity' => 2, 'enabled' => '1')), ''),
		'product.quantity_prices' => pg_sw_list_product_quantity_price_rows(array(array('quantity' => 10, 'price' => 900)), '$'),
		'product.lines' => array(pg_civ_product_line_row('Cup', '$4.00')),
		'product.keywords' => pg_civ_keyword_rows('linen', '/shop?query='),
	);
	$sources = pg_sw_list_sources();
	pg_assert_same(array_merge(array_keys($rows), array('catalog.crumbs')), array_keys(pg_sw_kind_lists('catalog_item_view')), 'the detail view offers the product sources and the crumbs');
	foreach ($rows as $source => $list) {
		$d = $sources[$source];
		pg_assert_same('product', $d['family'], $source);
		pg_assert_same('__id', $d['key'], $source);
		pg_assert_false($d['arg_required'], $source);
		$tokens = array();
		foreach ($d['tokens'] as $pair) $tokens[] = $pair[0];
		pg_assert_same(1, count($list), $source . ' one row');
		pg_assert_same($tokens, array_keys($list[0]), $source . ' row keys');
		pg_assert_true(pg_sw_list_spec(array('source' => $source)) !== false, $source . ' needs no arg');
	}
	foreach (array('form_list_view', 'form_item_view') as $kind) {
		foreach (pg_sw_kind_lists($kind) as $d) pg_assert_true(in_array($d['family'], array('form_record', 'paging'), true), $kind . ': no product list');
	}
	pg_assert_same(array('product.images', 'product.attributes', 'product.bundle_items', 'catalog.crumbs', 'catalog.active_filters', 'paging.pages'), array_keys(pg_sw_kind_lists('catalog_listing')), 'the listing: no products bought together');
}

// products.name is the stock code the panel calls "Product ID / SKU"; the
// name shoppers read is short_description. The row labels say which is
// which, so a list never offers the SKU as the product's name.
function test_widget_lists_product_name_labels()
{
	$sources = pg_sw_list_sources();
	$labels  = array();
	foreach (array('product.related', 'product.bundle_items') as $source) {
		foreach ($sources[$source]['tokens'] as $pair) $labels[$pair[0]] = $pair[1];
	}
	foreach (array('__related_name', '__bundle_item_name') as $token) {
		pg_assert_same('Product ID / SKU', $labels[$token], $token);
	}
	foreach (array('__related_short_description', '__bundle_item_short_description') as $token) {
		pg_assert_same('Product name (shown in the store)', $labels[$token], $token);
	}
}

// A bundle's contents: in its order, the quantity at least one, the
// address on the detail page and the main image; a component switched off
// by its name and quantity alone, marked as having no page to link to.
function test_widget_lists_product_bundle_rows()
{
	$rows = pg_sw_list_product_bundle_rows(array(
		array('product_id' => 7, 'quantity' => '2', 'name' => 'MUG-1', 'short_description' => 'Mug', 'address_name' => 'big mug', 'image_name' => 'mug 1.jpg', 'enabled' => '1'),
		array('product_id' => 8, 'quantity' => '4', 'name' => 'OFF', 'short_description' => 'Hidden', 'address_name' => 'off', 'image_name' => 'off.jpg', 'enabled' => '0'),
		array('product_id' => 9, 'quantity' => '0', 'name' => 'TEA', 'short_description' => 'Tea', 'address_name' => '', 'image_name' => '', 'enabled' => '1'),
		array('quantity' => 3),
		'junk',
	), '/shop/');
	pg_assert_same(array(
		array('__bundle_item_name' => 'MUG-1', '__bundle_item_short_description' => 'Mug', '__bundle_item_quantity' => '2',
		      '__bundle_item_url' => '/shop/big%20mug', '__bundle_item_image_url' => _wlp_base() . 'mug%201.jpg'),
		array('__bundle_item_name' => 'Hidden', '__bundle_item_short_description' => 'Hidden', '__bundle_item_quantity' => '4',
		      '__bundle_item_url' => '', '__bundle_item_image_url' => '', 'unlinked' => '__bundle_item_url'),
		array('__bundle_item_name' => 'TEA', '__bundle_item_short_description' => 'Tea', '__bundle_item_quantity' => '1',
		      '__bundle_item_url' => '#', '__bundle_item_image_url' => ''),
	), $rows);
	pg_assert_same('#', $rows ? pg_sw_list_product_bundle_rows(array(array('product_id' => 7, 'address_name' => 'mug')), '')[0]['__bundle_item_url'] : '', 'no detail page, no address');
	pg_assert_same(array(), pg_sw_list_product_bundle_rows(null, '/shop/'), 'a plain product lists nothing');
}

function test_widget_lists_product_rows()
{
	$images = pg_sw_list_product_image_rows('main.jpg', array('b one.jpg', 'main.jpg', '', null));
	pg_assert_same(array(_wlp_base() . 'main.jpg', _wlp_base() . 'b%20one.jpg'), array_column($images, '__gallery_url'), 'main first, each once, encoded');
	pg_assert_same(array(_wlp_base() . 'b.jpg'), array_column(pg_sw_list_product_image_rows('', array('b.jpg')), '__gallery_url'), 'no main image');

	$attrs = pg_sw_list_product_attr_rows(array(
		array('name' => 'color', 'label' => 'Colour', 'option_label' => 'Red', 'no_value' => '0'),
		array('name' => 'size', 'label' => '', 'option_label' => ' 42 ', 'no_value' => '0'),
		array('name' => 'gift', 'label' => 'Gift wrap', 'option_label' => 'None', 'no_value' => '1'),
		array('name' => 'x', 'label' => 'X', 'option_label' => '', 'no_value' => '0'),
	));
	pg_assert_same(array(array('__attr_name' => 'Colour', '__attr_value' => 'Red'), array('__attr_name' => 'size', '__attr_value' => '42')), $attrs, 'label or name; no-value and empty options give none');

	// The order the product's own attributes were given in (sort_order, as
	// the product builder saves it), not the attribute's id; rows without
	// one keep the order the query gave.
	$ordered = pg_sw_list_product_attr_rows(array(
		array('name' => 'size', 'label' => 'Size', 'option_label' => 'M', 'no_value' => '0', 'sort_order' => '2'),
		array('name' => 'color', 'label' => 'Colour', 'option_label' => 'Red', 'no_value' => '0', 'sort_order' => '1'),
		array('name' => 'fit', 'label' => 'Fit', 'option_label' => 'Slim', 'no_value' => '0', 'sort_order' => '2'),
	));
	pg_assert_same(array('Colour', 'Size', 'Fit'), array_column($ordered, '__attr_name'), 'the product\'s own attribute order');

	$related = pg_sw_list_product_related_rows(array(
		array('id' => 3, 'name' => 'Mug', 'short_description' => 'A mug', 'url' => '/p/mug', 'image_url' => '/mug.jpg',
			'price_formatted' => '₺90.00', 'has_discount' => '1', 'original_price_formatted' => '₺100.00'),
		array('id' => 5, 'name' => 'Pen', 'price_formatted' => '₺5.00', 'has_discount' => '0', 'original_price_formatted' => '₺5.00'),
		array('id' => 0, 'name' => 'none'),
	));
	pg_assert_same(2, count($related), 'an item without an id gives none');
	pg_assert_same('₺100.00', $related[0]['__related_original_price'], 'the sticker price with a discount');
	pg_assert_same('', $related[1]['__related_original_price'], 'none without');
	pg_assert_same('#', $related[1]['__related_url'], 'no address');
	pg_assert_same('', $related[1]['__related_reference_price'], 'no reference');
	pg_assert_same('', $related[1]['__related_reference_label']);

	$referenced = pg_sw_list_product_related_rows(array(
		array('id' => 3, 'price_formatted' => '₺90.00', 'has_discount' => '1', 'reference_price' => '₺95.00', 'reference_label' => 'Lowest price of the last 30 days'),
	));
	pg_assert_same('₺95.00', $referenced[0]['__related_reference_price'], 'the price before the discount');
	pg_assert_same('Lowest price of the last 30 days', $referenced[0]['__related_reference_label'], 'its words');
}

// The detail view draws each list from the product's published rows, the
// product's own values read in every row; a source not drawn is not read.
function test_widget_lists_product_detail_end_to_end()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'loop_area', 'props' => array(), 'children' => array(
			_wlp_text('__name', 'title', 'h1'),
			_wlp_node('div', 'gallery', array(_wlp_list('product.images', array(
				_wlp_node('img', 'pic', array(), array('src' => 'x.jpg', '_bindings' => array('src' => '__gallery_url', 'alt' => '__name'))),
			)))),
			_wlp_node('dl', 'specs', array(_wlp_list('product.attributes', array(
				_wlp_text('__attr_name', 'k', 'dt'),
				_wlp_text('__attr_value', 'v', 'dd'),
			), array('order' => 'za')))),
		)),
	));
	$read = array(
		'product.images'     => pg_sw_list_product_image_rows('a.jpg', array('b.jpg')),
		'product.attributes' => array(array('__attr_name' => 'Colour', '__attr_value' => 'Red & Blue'), array('__attr_name' => 'Size', '__attr_value' => '42')),
		'product.related'    => array(array('__related_name' => 'never asked')),
	);
	list($out, $wanted) = _wlp_detail($tree, 12, 'Mug <b>', $read);
	pg_assert_same(array('product.images' => true, 'product.attributes' => true), $wanted, 'the sources drawn');
	pg_assert_same(false, strpos($out, 'pg-list'), 'no span left');
	pg_assert_same(false, strpos($out, '^^'), 'no token left');
	pg_assert_same(2, substr_count($out, 'class="pic"'), 'one image each');
	pg_assert_contains('src="' . _wlp_base() . 'b.jpg"', $out);
	pg_assert_same(2, substr_count($out, 'alt="Mug &lt;b&gt;"'), 'the product name in each row, escaped once');
	pg_assert_same(array('Size', 'Colour'), _wlp_texts($out, 'k'), 'Z to A');
	pg_assert_same(array('42', 'Red &amp; Blue'), _wlp_texts($out, 'v'), 'escaped once');
	pg_assert_same(false, strpos($out, 'never asked'));

	// Another product's rows, or none: the list draws nothing.
	list($none) = _wlp_detail($tree, 13, 'Pen', array());
	pg_assert_same(0, substr_count($none, 'class="pic"'), 'no rows');
	pg_assert_same(false, strpos($none, 'pg-list'));

	// The same tree in a form view: no product list is drawn there.
	$scope = pg_sw_finish_open(array('sid' => 78, 'kind' => 'form_item_view', 'email' => false));
	try {
		$html = _render_tree_node(_wlp_list('product.images', array(_wlp_text('__gallery_url', 'u'))), 0, 0);
		pg_assert_same('', $html, 'a form view offers no product list');
		pg_assert_same(array(), pg_sw_list_wanted('product'));
	} finally {
		pg_sw_finish_close();
	}
}

// A catalog listing draws product and group cards from one template: each
// product card lists its own rows; a group card, whose id may be a
// product's too, lists none.
function test_widget_lists_product_listing_cards()
{
	$card = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'loop_area', 'props' => array(), 'children' => array(
			_wlp_node('div', 'card', array(
				_wlp_text('__name', 'name', 'h3'),
				_wlp_node('ul', 'specs', array(_wlp_list('product.attributes', array(_wlp_text('__attr_value', 'v', 'li'))))),
			)),
		)),
	));
	$scope = pg_sw_finish_open(array('sid' => 79, 'kind' => 'catalog_listing', 'email' => false));
	try {
		$split = _split_widget_tree($card);
		$tpl = '';
		foreach ($split['loop_children'] as $child) $tpl .= _render_tree_node($child, 0, 0);
		pg_assert_same(array('product.attributes' => true), pg_sw_list_wanted('product'));
		pg_sw_list_publish('product', array('product.attributes' => array(
			5 => array(array('__attr_name' => 'Size', '__attr_value' => 'S'), array('__attr_name' => 'Size', '__attr_value' => 'M')),
			6 => array(array('__attr_name' => 'Size', '__attr_value' => 'L')),
		)));
		$cards = array(
			array('__row_type' => 'group', '__id' => '5', '__name' => 'Shirts'),
			array('__id' => '5', '__name' => 'Tee'),
			array('__id' => '6', '__name' => 'Polo'),
		);
		$html = '';
		foreach ($cards as $values) $html .= pg_sw_fill_longest(trim($tpl), pg_sw_escape_token_values($values));
		$out = pg_sw_finish_widget_html(pg_sw_sweep_tokens($html), $scope);
	} finally {
		pg_sw_finish_close();
	}
	pg_assert_same(array('Shirts', 'Tee', 'Polo'), _wlp_texts($out, 'name'));
	pg_assert_same(array('S', 'M', 'L'), _wlp_texts($out, 'v'), 'the group card lists nothing, each product its own');
	pg_assert_same(false, strpos($out, 'pg-l'), 'no span left');
	pg_assert_same(false, strpos($out, '^^'), 'no token left');
}

// The quantity prices of the product page: one row per break, the
// sentence escaped once; a product without a break draws nothing. The
// listing does not offer them: each card would read the offers again.
function test_widget_lists_product_quantity_prices_detail()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'loop_area', 'props' => array(), 'children' => array(
			_wlp_text('__name', 'title', 'h1'),
			_wlp_node('ul', 'breaks', array(_wlp_list('product.quantity_prices', array(
				_wlp_text('__qty_break_label', 'qb', 'li'),
			)))),
		)),
	));
	$read = array('product.quantity_prices' => pg_sw_list_product_quantity_price_rows(array(
		array('quantity' => 10, 'price' => 9000),
		array('quantity' => 20, 'price' => 7500),
	), '<b>&'));
	list($out, $wanted) = _wlp_detail($tree, 12, 'Mug', $read);
	pg_assert_true(isset($wanted['product.quantity_prices']), 'the source drawn');
	$texts = _wlp_texts($out, 'qb');
	pg_assert_same(2, count($texts), 'one row per break');
	pg_assert_contains('10 or more: each for ', $texts[0]);
	pg_assert_contains('&lt;b&gt;&amp;', $texts[0], 'escaped once');
	pg_assert_same(false, strpos($out, '<b>&'), 'never raw');
	pg_assert_same(false, strpos($out, '&amp;amp;'), 'never twice');
	pg_assert_same(false, strpos($out, '^^'), 'no token left');

	list($none) = _wlp_detail($tree, 12, 'Mug', array('product.quantity_prices' => array()));
	pg_assert_same(0, count(_wlp_texts($none, 'qb')), 'no break, nothing drawn');
	pg_assert_same(false, strpos($none, 'pg-list'));

	pg_assert_false(isset(pg_sw_kind_lists('catalog_listing')['product.quantity_prices']), 'not in the listing');
}

// On a product page with variants the "Quantity prices" box is the one the
// variant script redraws: the nearest box marked Hide when empty around
// the list, else the element holding it, marked data-pg-civ-qty-prices.
// Drawn alone for each variant it holds that variant's breaks, worked out
// on its own list price; an empty box waits hidden for a variant to fill it.
function test_widget_lists_product_quantity_prices_variant_box()
{
	$list = _wlp_list('product.quantity_prices', array(_wlp_text('__qty_break_label', 'qb', 'li')));
	$box = _wlp_node('div', 'mb-3 pg-hide-if-empty', array(
		_wlp_text('__name', 'h6', 'h2'),
		_wlp_node('ul', 'list-group pg-field-value', array($list)),
	));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'loop_area', 'props' => array(), 'children' => array(_wlp_text('__name', 'title', 'h1'), $box)),
	));
	pg_assert_same(array(0, 1), _civ_list_part_path($tree, 'product.quantity_prices'), 'the box marked Hide when empty');
	$plain = array('type' => 'root', 'props' => array(), 'children' => array(_wlp_node('div', 'outer', array(_wlp_node('ul', 'breaks', array($list))))));
	pg_assert_same(array(0, 0), _civ_list_part_path($plain, 'product.quantity_prices'), 'unmarked: the element holding the list');
	pg_assert_same(null, _civ_list_part_path(array('type' => 'root', 'props' => array(), 'children' => array($list)), 'product.quantity_prices'), 'no element around it');
	$none = array('type' => 'root', 'props' => array(), 'children' => array(_wlp_text('__name', 'title', 'h1')));
	pg_assert_same(null, _civ_list_part_mark($none, 'product.quantity_prices'), 'no list, no box');

	$node = _civ_list_part_mark($tree, 'product.quantity_prices');
	pg_assert_same('mb-3 pg-hide-if-empty', $node['props']['cssClass'], 'the box answered');
	pg_assert_same(array(array('name' => 'data-pg-civ-qty-prices', 'value' => '1')), $tree['children'][0]['children'][1]['props']['_attrs'], 'marked in the tree');

	// Two variants, S at 100.00 and XL at 150.00, one offer: 10% for 10.
	$breaks = array(array('quantity' => 10, 'amount' => 0, 'percentage' => 10));
	$drawn = array();
	foreach (array(21 => 10000, 22 => 15000) as $pid => $list_cents) {
		$rows = pg_sw_list_product_quantity_price_rows(pg_offer_quantity_break_rows($breaks, $list_cents, $list_cents), '$');
		$drawn[$pid] = _civ_list_part_draw($node, 77, $pid, 'product.quantity_prices', $rows);
	}
	foreach (array(21 => '90', 22 => '135') as $pid => $amount) {
		pg_assert_contains('data-pg-civ-qty-prices="1"', $drawn[$pid], 'the box keeps its mark');
		$texts = _wlp_texts($drawn[$pid], 'qb');
		pg_assert_same(1, count($texts), 'one break');
		pg_assert_contains('10 or more: each for ', $texts[0]);
		pg_assert_contains($amount, $texts[0], 'on the variant\'s own list price');
		pg_assert_same(false, strpos($drawn[$pid], '^^'), 'no token left');
	}
	pg_assert_true(strpos($drawn[21], '135') === false && strpos($drawn[22], '90.00') === false, 'not the other variant\'s');

	$empty = '<div class="mb-3 pg-hide-if-empty" data-pg-civ-qty-prices="1"><h2>Quantity prices</h2><ul class="pg-field-value"></ul></div>';
	pg_assert_contains('hidden data-pg-empty-wait', pg_sw_hide_empty_fields($empty, null, true), 'waits for a variant with breaks');
	pg_assert_same('', trim(pg_sw_hide_empty_fields($empty)), 'without a variant picker it goes');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_civ_variants.js');
	pg_assert_contains("'data-pg-civ-qty-prices', 'get_quantity_prices_for_product'", $js, 'the script asks for the box');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');
	pg_assert_contains("_pg_panel_civ_list_part(\$request, 'product.quantity_prices')", $api, 'the action draws it');
}

// The attribute list of a product page follows the variant picked: its box
// is marked, and drawn alone for a variant it holds that variant's options.
function test_widget_lists_product_attributes_variant_box()
{
	$list = _wlp_list('product.attributes', array(_wlp_text('__attr_name', 'an', 'dt'), _wlp_text('__attr_value', 'av', 'dd')));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		_wlp_text('__name', 'title', 'h1'),
		_wlp_node('div', 'pg-hide-if-empty', array(_wlp_node('dl', 'pg-field-value', array($list)))),
	));
	pg_assert_same(null, _civ_list_part_path($tree, 'product.quantity_prices'), 'another list is not taken for it');
	$node = _civ_list_part_mark($tree, 'product.attributes');
	pg_assert_same(array(array('name' => 'data-pg-civ-attributes', 'value' => '1')), $node['props']['_attrs'], 'the box is marked');

	foreach (array(21 => 'Small', 22 => 'Large & wide') as $pid => $size) {
		$rows = pg_sw_list_product_attr_rows(array(array('name' => 'size', 'label' => 'Size', 'option_label' => $size, 'no_value' => 0, 'sort_order' => 1)));
		$html = _civ_list_part_draw($node, 77, $pid, 'product.attributes', $rows);
		pg_assert_contains('data-pg-civ-attributes="1"', $html, 'the box keeps its mark for the next pick');
		pg_assert_same(array('Size'), _wlp_texts($html, 'an'));
		pg_assert_same(array(str_replace('&', '&amp;', $size)), _wlp_texts($html, 'av'), 'the variant\'s own option');
	}

	$empty = '<div class="pg-hide-if-empty" data-pg-civ-attributes="1"><dl class="pg-field-value"></dl></div>';
	pg_assert_contains('hidden data-pg-empty-wait', pg_sw_hide_empty_fields($empty, null, true), 'waits for a variant with attributes');
	pg_assert_same('', trim(pg_sw_hide_empty_fields($empty)), 'without a variant picker it goes');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_civ_variants.js');
	pg_assert_contains("'data-pg-civ-attributes', 'get_attributes_for_product'", $js, 'the script asks for the list');
	pg_assert_contains('refreshAttributes(p.id);', $js, 'when a variant is picked');
}

// The parts a set page is tried with: one that is on, one switched off, one
// in the Recycle Bin (switched off with it), one switched off with a very
// long name, and a variant that is on.
function _wlp_set_parts()
{
	return array(
		array('product_id' => 7, 'quantity' => '2', 'name' => 'MUG-1', 'short_description' => 'Çay bardağı', 'address_name' => 'cay-bardagi', 'image_name' => 'mug.jpg', 'price' => '1234', 'enabled' => '1'),
		array('product_id' => 8, 'quantity' => '3', 'name' => 'CODE-OFF', 'short_description' => 'Tea & <b>tray</b>', 'address_name' => 'address-off', 'image_name' => 'image-off.jpg', 'price' => '5678', 'enabled' => '0'),
		array('product_id' => 9, 'quantity' => '4', 'name' => 'CODE-BIN', 'short_description' => 'Şeker kabı', 'address_name' => 'address-bin', 'image_name' => 'image-bin.jpg', 'price' => '91011', 'enabled' => '0', 'recycled' => '1'),
		array('product_id' => 10, 'quantity' => '1', 'name' => 'CODE-LONG', 'short_description' => str_repeat('Uzun ad ', 30) . 'son', 'address_name' => 'address-long', 'image_name' => 'image-long.jpg', 'price' => '1213', 'enabled' => '0'),
		array('product_id' => 11, 'quantity' => '1', 'name' => 'TEE-M', 'short_description' => 'Tee, medium', 'address_name' => 'tee-m', 'image_name' => '', 'price' => '1415', 'enabled' => '1'),
	);
}

function _wlp_nothing_told($html, $where)
{
	foreach (array('CODE-', 'address-', 'image-off', 'image-bin', 'image-long', '56.78', '910.11', '12.13', '5678', '91011', '^^', 'pg-list', 'href=""') as $word) {
		pg_assert_same(false, strpos($html, $word), $where . ': ' . $word . ' is not in the page');
	}
}

// The box "Contents of the bundle" of each product page layout lists every
// part, in the set's order: those that are on with their link, the others as
// plain text with their number.
function test_widget_lists_product_bundle_parts_off_in_the_layouts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_starters.php');
	$box = _pg_st_product_bundle();
	unset($box['props']['_bindings']);
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array($box))));
	$parts = _wlp_set_parts();

	list($out) = _wlp_detail($tree, 12, 'Set', array('product.bundle_items' => pg_sw_list_product_bundle_rows($parts, '/shop/')));
	_wlp_nothing_told($out, 'layout');
	pg_assert_same(5, substr_count($out, '<li'), 'every part');
	pg_assert_same(array('2', '3', '4', '1', '1'), _wlp_texts($out, 'badge text-bg-light border'), 'its number');
	pg_assert_same(2, substr_count($out, '<a '), 'the two that are on are links');
	pg_assert_contains('href="/shop/cay-bardagi"', $out);
	pg_assert_contains('href="/shop/tee-m"', $out, 'the variant');
	pg_assert_same(3, substr_count($out, '<span class="link-body-emphasis text-break"'), 'the others keep the look of the row');
	pg_assert_contains('>Tea &amp; &lt;b&gt;tray&lt;/b&gt;</span>', $out, 'escaped once');
	pg_assert_contains('>Şeker kabı</span>', $out);
	pg_assert_contains('>' . str_repeat('Uzun ad ', 30) . 'son</span>', $out, 'a long name whole');

	// Every part switched off: the box still tells what is inside.
	foreach ($parts as $i => $part) $parts[$i]['enabled'] = '0';
	list($all) = _wlp_detail($tree, 12, 'Set', array('product.bundle_items' => pg_sw_list_product_bundle_rows($parts, '/shop/')));
	pg_assert_same(5, substr_count($all, '<li'));
	pg_assert_same(0, substr_count($all, '<a '), 'no link');
	pg_assert_same(false, strpos($all, 'cay-bardagi'));
}

// A list drawn by hand: a picture in the link, a button and a link of the
// row that goes elsewhere.
function test_widget_lists_product_bundle_parts_off_in_a_page_drawn_by_hand()
{
	$link = function ($class, $children, $extra) {
		return _wlp_node('a', $class, $children, $extra);
	};
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array(
		_wlp_node('ul', 'set', array(_wlp_list('product.bundle_items', array(_wlp_node('li', 'part', array(
			$link('pic', array(_wlp_node('img', 'photo', array(), array('src' => 'x.jpg', '_bindings' => array('src' => '__bundle_item_image_url', 'alt' => '__bundle_item_name')))), array('_bindings' => array('href' => '__bundle_item_url'))),
			$link('btn btn-primary', array(), array('text' => 'See it', 'target' => '_blank', '_bindings' => array('href' => '__bundle_item_url'))),
			$link('help', array(), array('text' => 'Help', 'href' => '/help')),
		)))))),
	))));
	list($out) = _wlp_detail($tree, 12, 'Set', array('product.bundle_items' => pg_sw_list_product_bundle_rows(_wlp_set_parts(), '/shop/')));
	_wlp_nothing_told($out, 'by hand');
	pg_assert_same(5, substr_count($out, 'href="/help"'), 'another link of the row stays');
	pg_assert_same(4, substr_count($out, 'href="/shop/'), 'two links to each part that is on');
	pg_assert_same(3, substr_count($out, '<span class="disabled btn btn-primary"'), 'a button is drawn switched off');
	pg_assert_same(3, substr_count($out, 'aria-disabled="true"'));
}

function test_widget_lists_unlink()
{
	$t = '^^u^^';
	pg_assert_same('<span class="a">N</span>', pg_sw_lists_unlink('<a class="a" href="^^u^^" target="_blank" rel="nofollow noopener" download>N</a>', $t));
	pg_assert_same("<span class='a'><b>N</b></span>", pg_sw_lists_unlink("<a href='https://x.test^^u^^?a=1#b' class='a'><b>N</b></a>", $t));
	pg_assert_same('<span>N</span>', pg_sw_lists_unlink('<a href=^^u^^>N</a>', $t));
	pg_assert_same('<span title="a > b" data-type="x">N</span>', pg_sw_lists_unlink('<a title="a > b" data-type="x" href="^^u^^">N</a>', $t));
	pg_assert_same('<span class="btn-group">N</span>', pg_sw_lists_unlink('<a href="^^u^^" class="btn-group">N</a>', $t), 'not a button');
	foreach (array('<a href="/x">^^u^^</a>', '<a href="/x" data-href="^^u^^">N</a>', '<abbr title="^^u^^">N</abbr>', '<p>none</p>') as $html) {
		pg_assert_same($html, pg_sw_lists_unlink($html, $t), 'left as it is');
	}
	// A tag that is no whole link loses the address alone.
	pg_assert_same('<p><a class="a" title="N">N</p>', pg_sw_lists_unlink('<p><a class="a" href="^^u^^#x" title="N">N</p>', $t), 'an <a> never closed');
	pg_assert_same('<area alt="N"><a class="b">open <a>N</a>', pg_sw_lists_unlink('<area href=^^u^^ alt="N"><a class="b">open <a href=\'^^u^^\'>N</a>', $t));
	pg_assert_same('<span class="list-group-item py-3">N</span>', pg_sw_lists_unlink('<a class="list-group-item list-group-item-action py-3" href="^^u^^">N</a>', $t), 'a row that no longer lights up');
	pg_assert_same('<span class="">N</span>', pg_sw_lists_unlink('<a class="stretched-link" href="^^u^^">N</a>', $t), 'nothing lies over the card');
	pg_assert_same('<a href="/x">1</a><span>2</span><a href="/y">3</a>', pg_sw_lists_unlink('<a href="/x">1</a><a href="^^u^^">2</a><a href="/y">3</a>', $t));
}
