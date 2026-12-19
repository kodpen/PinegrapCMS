<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the widget map of the design templates
 * (includes/fn/design_template_widget_map.php): a template whose `features`
 * names a feature places the map's system widget or block on a page of that
 * kind, and no page draws a stand-in for a widget outside a widget's tree
 * (a catalog product's price written as text, a row of catalog products'
 * names as headings, an event list, a calendar grid, form fields). The
 * stand-ins drawn when the test came in are on a list that may only
 * shrink; three schedule blocks that redraw no record are allowed by name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_widget_map.php');

// The stand-ins the shipped templates drew when the test came in, as
// "<template>|<page>|<sign>" => why it is a fault. The list may only shrink:
// a template leaves it when its cards and prices become the catalog
// listing's tree; nothing is ever added.
function _test_dtwm_known()
{
	return array(
		'pinegrap-bakery|bakes|product_cards'              => 'catalog products drawn as hand-built cards',
		'pinegrap-bakery|bakes|product_price'              => 'a catalog product\'s price written by hand',
		'pinegrap-bakery|cakes|product_price'              => 'a catalog product\'s price written by hand',
		'pinegrap-bakery|home|product_cards'               => 'catalog products drawn as hand-built cards',
		'pinegrap-bakery|home|product_price'               => 'a catalog product\'s price written by hand',
		'pinegrap-bookshop|home|product_cards'             => 'catalog products drawn as hand-built cards',
		'pinegrap-boutique|home|product_cards'             => 'catalog products drawn as hand-built cards',
		'pinegrap-boutique|home|product_price'             => 'a catalog product\'s price written by hand',
		'pinegrap-charity|home|product_price'              => 'a catalog product\'s price written by hand',
		'pinegrap-charity|our_work|product_cards'          => 'catalog products drawn as hand-built cards',
		'pinegrap-courses|course_data|product_price'       => 'the course page writes the course\'s price by hand',
		'pinegrap-courses|course_ux|product_price'         => 'the course page writes the course\'s price by hand',
		'pinegrap-courses|course_web|product_price'        => 'the course page writes the course\'s price by hand',
		'pinegrap-courses|courses|product_cards'           => 'catalog products drawn as hand-built cards',
		'pinegrap-courses|courses|product_price'           => 'a catalog product\'s price written by hand',
		'pinegrap-courses|home|product_cards'              => 'catalog products drawn as hand-built cards',
		'pinegrap-courses|home|product_price'              => 'a catalog product\'s price written by hand',
		'pinegrap-courses|instructors|product_cards'       => 'catalog products drawn as hand-built cards',
		'pinegrap-courses|my_courses|product_cards'        => 'catalog products drawn as hand-built cards',
		'pinegrap-courses|pricing|product_cards'           => 'catalog products drawn as hand-built cards',
		'pinegrap-courses|pricing|product_price'           => 'a catalog product\'s price written by hand',
		'pinegrap-coworking|plans|product_cards'           => 'catalog products drawn as hand-built cards',
		'pinegrap-coworking|plans|product_price'           => 'a catalog product\'s price written by hand',
		'pinegrap-events|tickets|product_cards'            => 'hand-built cards repeat the listing on the same page',
		'pinegrap-events|tickets|product_price'            => 'prices repeat the listing on the same page',
		'pinegrap-florist|bouquets|product_cards'          => 'catalog products drawn as hand-built cards',
		'pinegrap-florist|bouquets|product_price'          => 'a catalog product\'s price written by hand',
		'pinegrap-florist|home|product_cards'              => 'catalog products drawn as hand-built cards',
		'pinegrap-florist|home|product_price'              => 'a catalog product\'s price written by hand',
		'pinegrap-florist|subscriptions|product_price'     => 'a catalog product\'s price written by hand',
		'pinegrap-gym|home|product_cards'                  => 'catalog products drawn as hand-built cards',
		'pinegrap-gym|home|product_price'                  => 'a catalog product\'s price written by hand',
		'pinegrap-gym|plans|product_cards'                 => 'catalog products drawn as hand-built cards',
		'pinegrap-gym|plans|product_price'                 => 'a catalog product\'s price written by hand',
		'pinegrap-launch|buy|product_cards'                => 'hand-built cards repeat the listing on the same page',
		'pinegrap-launch|buy|product_price'                => 'prices repeat the listing on the same page',
		'pinegrap-launch|camera|product_price'             => 'a catalog product\'s price written by hand',
		'pinegrap-launch|compare|product_price'            => 'a catalog product\'s price written by hand',
		'pinegrap-launch|home|product_price'               => 'a catalog product\'s price written by hand',
		'pinegrap-launch|specs|product_price'              => 'a catalog product\'s price written by hand',
		'pinegrap-magazine|subscribe|product_cards'        => 'hand-built cards repeat the listing on the same page',
		'pinegrap-market|categories|product_cards'         => 'catalog products drawn as hand-built cards',
		'pinegrap-market|categories|product_price'         => 'a catalog product\'s price written by hand',
		'pinegrap-market|gift_guide|product_cards'         => 'catalog products drawn as hand-built cards',
		'pinegrap-market|gift_guide|product_price'         => 'a catalog product\'s price written by hand',
		'pinegrap-market|home|product_cards'               => 'catalog products drawn as hand-built cards',
		'pinegrap-market|home|product_price'               => 'a catalog product\'s price written by hand',
		'pinegrap-museum|support|product_price'            => 'ticket and membership prices written by hand',
		'pinegrap-museum|visit|product_price'              => 'ticket and membership prices written by hand',
		'pinegrap-photo|packages|product_price'            => 'shoot deposits written by hand in the price table',
		'pinegrap-planetarium|memberships|product_cards'   => 'catalog products drawn as hand-built cards',
		'pinegrap-planetarium|memberships|product_price'   => 'a catalog product\'s price written by hand',
		'pinegrap-planetarium|tickets|product_cards'       => 'catalog products drawn as hand-built cards',
		'pinegrap-planetarium|tickets|product_price'       => 'a catalog product\'s price written by hand',
		'pinegrap-podcast|support|product_cards'           => 'hand-built cards repeat the listing on the same page',
		'pinegrap-podcast|support|product_price'           => 'prices repeat the listing on the same page',
		'pinegrap-skiresort|home|product_cards'            => 'catalog products drawn as hand-built cards',
		'pinegrap-skiresort|home|product_price'            => 'a catalog product\'s price written by hand',
		'pinegrap-skiresort|passes|product_cards'          => 'catalog products drawn as hand-built cards',
		'pinegrap-skiresort|passes|product_price'          => 'a catalog product\'s price written by hand',
		'pinegrap-skiresort|rental|product_price'          => 'a catalog product\'s price written by hand',
		'pinegrap-store|home|product_cards'                => 'catalog products drawn as hand-built cards',
		'pinegrap-store|home|product_price'                => 'a catalog product\'s price written by hand',
		'pinegrap-theatre|home|product_price'              => 'ticket and Friends prices written by hand',
		'pinegrap-theatre|production|product_price'        => 'ticket and Friends prices written by hand',
		'pinegrap-theatre|support|product_price'           => 'ticket and Friends prices written by hand',
		'pinegrap-theatre|visit|product_price'             => 'ticket and Friends prices written by hand',
		'pinegrap-veterinary|health_plans|product_cards'   => 'catalog products drawn as hand-built cards',
		'pinegrap-veterinary|home|product_cards'           => 'catalog products drawn as hand-built cards',
		'pinegrap-zoo|memberships|product_cards'           => 'catalog products drawn as hand-built cards',
		'pinegrap-zoo|memberships|product_price'           => 'a catalog product\'s price written by hand',
		'pinegrap-zoo|tickets|product_cards'               => 'catalog products drawn as hand-built cards',
		'pinegrap-zoo|tickets|product_price'               => 'a catalog product\'s price written by hand',
	);
}

// How many entries the list held when the test came in.
function _test_dtwm_known_start()
{
	return 73;
}

// Blocks that read as an event list or a calendar grid but redraw no
// record: each is the template's own block family, what it draws is kept
// in no calendar or collection, and no widget carries it. Keyed
// "<template>|<page>|<sign>|<block label>" => why it is allowed.
function _test_dtwm_allowed()
{
	$rota = 'a weekly duty rota of the doctors: no calendar event or record holds it';
	$day = 'the repeating times of an ordinary day: no calendar event or record holds them';
	$programme = 'the sessions of the one conference the site is about: no calendar event or record holds them';
	return array(
		'pinegrap-clinic|home|calendar_grid|Doctors\' Week'     => $rota,
		'pinegrap-clinic|doctors|calendar_grid|Doctors\' Week'  => $rota,
		'pinegrap-zoo|home|event_list|Today\'s Schedule'        => $day,
		'pinegrap-zoo|today|event_list|Today\'s Schedule'       => $day,
		'pinegrap-events|home|event_list|Programme'             => $programme,
		'pinegrap-events|programme|event_list|Programme'        => $programme,
	);
}

// Pages whose prices equal a catalog product's by chance: no product of
// that price is named on the page, so the price is another thing's and no
// product_price sign. "<template>|<page>" => what the price is.
function _test_dtwm_not_products()
{
	return array(
		'pinegrap-pharmacy|home'                   => 'health check and travel clinic services',
		'pinegrap-pharmacy|services'               => 'health check and travel clinic services',
		'pinegrap-pharmacy|health_checks'          => 'health check services',
		'pinegrap-pharmacy|service_health_checks'  => 'health check services',
		'pinegrap-pharmacy|service_travel_health'  => 'travel clinic services',
		'pinegrap-salon|services'                  => 'a treatment in the price list',
		'pinegrap-florist|delivery'                => 'the delivery fee of a zone',
		'pinegrap-zoo|adopt'                       => 'an adoption, no catalog product',
		'pinegrap-travel|faq'                      => 'the deposit in a running sentence',
		'pinegrap-travel|packages'                 => 'the deposit in a running sentence',
		'pinegrap-wedding|faq'                     => 'the deposit in a running sentence',
		'pinegrap-wedding|shop'                    => 'the deposit in a running sentence',
	);
}

// Every shipped template's scan and unmet requirements, keyed by id, read
// one file at a time. Read once per run.
function _test_dtwm_templates()
{
	static $all = null;
	if ($all !== null) return $all;
	$all = array();
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	sort($files);
	foreach ($files as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages'])) continue;
		$scan = pg_design_template_widget_map_scan($tpl);
		$all[basename($file, '.php')] = array('scan' => $scan, 'missing' => pg_design_template_widget_map_missing($tpl, $scan));
		unset($tpl);
	}
	return $all;
}

// A node: $tag with $text and children.
function _test_dtwm_node($tag, $text = '', $children = array(), $props = array())
{
	$p = array_merge(array('tag' => $tag), $props);
	if ($text !== '') $p['text'] = $text;
	return array('type' => 'semantic', 'props' => $p, 'children' => $children);
}

// A card: a heading with $name and, if given, a price line.
function _test_dtwm_card($name, $price = '')
{
	$children = array(_test_dtwm_node('h3', $name));
	if ($price !== '') $children[] = _test_dtwm_node('span', $price);
	return _test_dtwm_node('div', '', array(_test_dtwm_node('div', '', $children, array('cssClass' => 'card'))), array('cssClass' => 'col'));
}

// A template selling three products, its home page holding $main.
function _test_dtwm_template($main, $extra = array())
{
	return array_merge(array(
		'features' => array(),
		'catalog'  => array('groups' => array(
			'root' => array('title' => 'Shop'),
			'bread' => array('products' => array(
				array('title' => 'Country Sourdough', 'price' => array('USD' => 8, 'EUR' => 7)),
				array('title' => 'Seeded Rye', 'price' => array('USD' => 9)),
				array('title' => 'Theatre Ticket: Stalls', 'price' => array('USD' => 45), 'gives_tickets' => true),
			)),
		)),
		'pages'    => array(array('key' => 'home', 'tree' => _test_dtwm_node('main', '', $main))),
		'widgets'  => array(
			'shop' => array('config' => array('regionType' => 'catalog_listing'), 'tree' => _test_dtwm_node('div', '', array(_test_dtwm_card('Country Sourdough', '$8.00'), _test_dtwm_card('Seeded Rye', '$9.00')))),
		),
		'shared'   => array(),
	), $extra);
}

// The signs of a template's home page, as "<sign>: <what>".
function _test_dtwm_home_signs($tpl)
{
	$scan = pg_design_template_widget_map_scan($tpl);
	$out = array();
	foreach ($scan['home']['signs'] as $s) $out[] = $s['sign'] . ': ' . $s['what'];
	sort($out);
	return $out;
}

function test_design_template_widget_map_price()
{
	pg_assert_same(array('currency' => 'USD', 'amount' => 8.0), pg_design_template_widget_map_price('$8.00'), 'dollars');
	pg_assert_same(array('currency' => 'USD', 'amount' => 1099.0), pg_design_template_widget_map_price('From $1,099.00'), 'from, thousands');
	pg_assert_same(array('currency' => 'GBP', 'amount' => 12.0), pg_design_template_widget_map_price('£12 a month'), 'words after it');
	pg_assert_same(array('currency' => 'TRY', 'amount' => 180.0), pg_design_template_widget_map_price('180 TL'), 'lira after the amount');
	pg_assert_same(array('currency' => 'EUR', 'amount' => 7.5), pg_design_template_widget_map_price('7,50 €'), 'euro after the amount');
	pg_assert_same(null, pg_design_template_widget_map_price('Open from 9 to 5'), 'no price');
	pg_assert_same(null, pg_design_template_widget_map_price('Save $5 on your first order'), 'a price inside a sentence is not the node\'s text');
}

function test_design_template_widget_map_name_forms()
{
	pg_assert_same(array('theatre ticket: stalls', 'stalls'), pg_design_template_widget_map_name_forms('Theatre Ticket: Stalls'), 'the variant after a colon');
	pg_assert_same(array('orbit mini, 128 gb', 'orbit mini'), pg_design_template_widget_map_name_forms('Orbit Mini, 128 GB'), 'the name before a comma');
	pg_assert_same(array('seeded rye'), pg_design_template_widget_map_name_forms('Seeded Rye'), 'a plain name');
}

function test_design_template_widget_map_card_row_is_refused()
{
	$tpl = _test_dtwm_template(array(_test_dtwm_node('div', '', array(_test_dtwm_card('Country Sourdough'), _test_dtwm_card('Seeded Rye')), array('cssClass' => 'row'))));
	pg_assert_same(array('product_cards: Country Sourdough | Seeded Rye'), _test_dtwm_home_signs($tpl), 'two names as headings of sibling cards');
	$scan = pg_design_template_widget_map_scan($tpl);
	pg_assert_same('main > div', $scan['home']['signs'][0]['node'], 'the row is named');
}

function test_design_template_widget_map_one_price_is_refused()
{
	$tpl = _test_dtwm_template(array(_test_dtwm_card('Country Sourdough', '$8.00')));
	pg_assert_same(array('product_price: $8.00'), _test_dtwm_home_signs($tpl), 'one product with its price is enough');
	$tpl = _test_dtwm_template(array(_test_dtwm_node('ul', '', array(_test_dtwm_node('li', 'Stalls'), _test_dtwm_node('li', '$45.00')))));
	pg_assert_same(array('product_price: $45.00'), _test_dtwm_home_signs($tpl), 'a ticket band named by its variant');
	$tpl = _test_dtwm_template(array(_test_dtwm_card('Country Sourdough', '€7')));
	pg_assert_same(array('product_price: €7'), _test_dtwm_home_signs($tpl), 'the price in another currency');
}

function test_design_template_widget_map_what_is_no_stand_in()
{
	$tpl = _test_dtwm_template(array(_test_dtwm_node('p', 'Our Country Sourdough and Seeded Rye are baked every morning.')));
	pg_assert_same(array(), _test_dtwm_home_signs($tpl), 'names in running text');
	$tpl = _test_dtwm_template(array(_test_dtwm_node('section', '', array(_test_dtwm_node('h2', 'Country Sourdough'))), _test_dtwm_node('section', '', array(_test_dtwm_node('div', '', array(_test_dtwm_node('h2', 'Seeded Rye')))))));
	pg_assert_same(array(), _test_dtwm_home_signs($tpl), 'two names in sections of a different shape');
	$tpl = _test_dtwm_template(array(_test_dtwm_card('Our Breads', '$8.00')));
	pg_assert_same(array(), _test_dtwm_home_signs($tpl), 'a price that names no product of the page');
	$tpl = _test_dtwm_template(array(_test_dtwm_card('Country Sourdough', '$12.00')));
	pg_assert_same(array(), _test_dtwm_home_signs($tpl), 'a price no product has');
	$tpl = _test_dtwm_template(array(array('type' => 'shared_ref', 'props' => array('templateWidget' => 'shop'), 'children' => array())));
	pg_assert_same(array(), _test_dtwm_home_signs($tpl), 'cards inside the listing\'s tree');
	$scan = pg_design_template_widget_map_scan($tpl);
	pg_assert_same(array('catalog_listing'), $scan['home']['kinds'], 'the listing is placed');
}

function test_design_template_widget_map_shared_part_is_read()
{
	$tpl = _test_dtwm_template(array(array('type' => 'shared_ref', 'props' => array('templateShared' => 'band'), 'children' => array())));
	$tpl['shared']['band'] = array('tree' => _test_dtwm_node('div', '', array(_test_dtwm_card('Country Sourdough'), _test_dtwm_card('Seeded Rye'))));
	pg_assert_same(array('product_cards: Country Sourdough | Seeded Rye'), _test_dtwm_home_signs($tpl), 'a shared part is outside a widget');
}

function test_design_template_widget_map_missing()
{
	$tpl = _test_dtwm_template(array(), array('features' => array('commerce', 'tickets', 'maps', 'workspace')));
	$tpl['pages'][0]['tree'] = _test_dtwm_node('main', '', array(array('type' => 'shared_ref', 'props' => array('templateWidget' => 'shop'), 'children' => array())));
	$missing = array();
	foreach (pg_design_template_widget_map_missing($tpl, pg_design_template_widget_map_scan($tpl)) as $m) {
		$missing[] = $m['feature'] . ':' . implode('/', $m['carriers']) . '@' . implode('/', $m['pages']);
	}
	pg_assert_same(array(
		'commerce:catalog_item_view@product',
		'commerce:shopping_cart@cart',
		'commerce:express_order@checkout',
		'commerce:order_view@order',
		'maps:block:data-pg-map@',
	), $missing, 'the listing with a ticket product meets catalog and tickets; workspace has no widget');
}

function test_design_template_widget_map_every_feature_is_placed()
{
	foreach (_test_dtwm_templates() as $id => $t) {
		foreach ($t['missing'] as $m) {
			pg_test_record(false, $id . ': `' . $m['feature'] . '` without its widget',
				'none of ' . implode(', ', $m['carriers']) . ($m['pages'] ? ' on ' . implode(', ', $m['pages']) : ' on any page') . ' (docs/memory/designer/design-template-widget-map.md)');
		}
		pg_assert_true(true, $id . ': read');
	}
}

function test_design_template_widget_map_no_stand_in()
{
	$known = _test_dtwm_known();
	$allowed = _test_dtwm_allowed();
	$signs = pg_design_template_widget_map_signs();
	$found = array();
	foreach (_test_dtwm_templates() as $id => $t) {
		foreach ($t['scan'] as $page => $p) {
			foreach ($p['signs'] as $s) {
				$key = $id . '|' . $page . '|' . $s['sign'];
				if (isset($allowed[$key . '|' . $s['what']])) {
					$found[$key . '|' . $s['what']] = true;
					continue;
				}
				$found[$key] = true;
				if (isset($known[$key])) continue;
				pg_test_record(false, $id . ', page ' . $page . ': ' . $signs[$s['sign']],
					'node ' . $s['node'] . ': ' . $s['what'] . '; place the widget of docs/memory/designer/design-template-widget-map.md instead');
			}
		}
	}
	foreach (array_keys($known) as $key) {
		pg_assert_true(isset($found[$key]), $key . ' is no longer drawn: take it off _test_dtwm_known()');
	}
	foreach (array_keys($allowed) as $key) {
		pg_assert_true(isset($found[$key]), $key . ' is no longer drawn: take it off _test_dtwm_allowed()');
	}
}

function test_design_template_widget_map_list_only_shrinks()
{
	$known = _test_dtwm_known();
	pg_assert_true(count($known) <= _test_dtwm_known_start(), 'nothing is added to the list');
	$signs = pg_design_template_widget_map_signs();
	foreach ($known as $key => $why) {
		$parts = explode('|', $key);
		pg_assert_same(3, count($parts), $key . ': template, page and sign');
		pg_assert_true(isset($parts[2]) && in_array($parts[2], array('product_price', 'product_cards'), true) && isset($signs[$parts[2]]), $key . ': a product sign');
		pg_assert_true(is_string($why) && $why !== '', $key . ': has its reason');
	}
}

function test_design_template_widget_map_chance_prices_are_no_sign()
{
	$all = _test_dtwm_templates();
	foreach (_test_dtwm_not_products() as $key => $what) {
		list($id, $page) = explode('|', $key);
		pg_assert_true(isset($all[$id]['scan'][$page]), $key . ': the page exists');
		$prices = array();
		foreach (isset($all[$id]['scan'][$page]) ? $all[$id]['scan'][$page]['signs'] : array() as $s) {
			if ($s['sign'] === 'product_price') $prices[] = $s['what'];
		}
		pg_assert_same(array(), $prices, $key . ': ' . $what . ' is no product\'s price');
	}
}
