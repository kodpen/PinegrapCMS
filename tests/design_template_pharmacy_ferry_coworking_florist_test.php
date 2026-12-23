<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product features the Pharmacy, Ferry, Coworking and Florist
 * design templates carry (includes/design_templates/): the pharmacy's
 * Favourites page, the parcel's page in the footer of the two that post
 * what they sell, the maps of the ferry and the coworking space, the
 * coworking space's plans, guest tickets and sample calendar, and the
 * florist's listed bouquets and renewing subscriptions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// The pharmacy keeps the products a visitor saved with the heart: a page of
// its own, linked from the account menu, and from the footer with the shop
// on, where a visitor who is not signed in finds it.
function test_pharmacy_favourites_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-pharmacy');
	$page = _tpl_threads_page($tpl, 'favourites');
	pg_assert_same('ecommerce', $page['requires'], 'needs the shop');
	pg_assert_same('public', $page['folder'], 'open to a visitor who is not signed in');
	pg_assert_same(true, $page['noindex'], 'out of the search engines');
	pg_assert_contains('"templateWidget":"wishlist"', json_encode($page['tree']), 'places the wishlist');
	$w = $tpl['widgets']['wishlist'];
	pg_assert_same(array('favourites', 'ecommerce', 'wishlist'), array($w['page'], $w['requires'], $w['config']['regionType']));
	pg_assert_same(array('{{tab:login}}', '{{tab:shop}}'), array($w['config']['login_page_id'], $w['config']['shop_page_id']));
	$shop_on = defined('ECOMMERCE') && ECOMMERCE;
	pg_assert_same($shop_on, strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:favourites}}') !== false, 'the footer links it with the shop on');
	pg_assert_same($shop_on, strpos(json_encode($tpl['widgets']['my_account']['tree']), '__my_account_wishlist_url') !== false, 'and so does My Account');
}

// The two that post what they sell lead a buyer without an account to their
// parcel, only while the shop is on.
function test_pharmacy_and_florist_footers_link_the_parcel()
{
	$shop_on = defined('ECOMMERCE') && ECOMMERCE;
	foreach (array('pinegrap-pharmacy', 'pinegrap-florist') as $name) {
		$footer = json_encode(_tpl_threads_tpl($name)['shared']['footer']['tree'], JSON_UNESCAPED_SLASHES);
		pg_assert_same($shop_on, strpos($footer, '/track_shipment.php') !== false, "$name: the parcel's page");
	}
}

// The ferry's Ports page and the coworking space's Getting Here page show
// their places on a map that needs no key: the marks the site's script looks
// for, the list of the collection's records under it, the staff's form with
// the sample records, and Maps switched on by Publish.
function test_ferry_and_coworking_pages_carry_a_map_of_places()
{
	foreach (array(
		'pinegrap-ferry'     => array('ports', 'ferry_places', 4),
		'pinegrap-coworking' => array('location', 'coworking_places', 2),
	) as $name => list($page, $widget, $count)) {
		$tpl = _tpl_threads_tpl($name);
		pg_assert_true(in_array('maps', pg_design_template_features($tpl), true), "$name: Publish switches the map on");
		$tree = json_encode(_tpl_threads_page($tpl, $page)['tree']);
		foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $mark) {
			pg_assert_contains('"' . $mark . '"', $tree, "$name: the map carries $mark");
		}
		pg_assert_contains('"templateWidget":"' . $widget . '"', $tree, "$name: the places list under the map");
		$list = $tpl['widgets'][$widget]['config'];
		pg_assert_same(array('form_list_view', '{{tab:place_entry}}'), array($list['regionType'], $list['custom_form_page_id']), "$name: the list reads the places");

		$entry = _tpl_threads_page($tpl, 'place_entry');
		pg_assert_same('private', $entry['folder'], "$name: only the staff add a place");
		$records = $entry['form']['sample_records'];
		pg_assert_same($count, count($records), "$name: the sample places");
		$form = json_encode($tpl['widgets']['place_form']['tree']);
		foreach ($records as $r) {
			pg_assert_true(is_numeric($r['latitude']) && is_numeric($r['longitude']), "$name: {$r['name']} is on the map");
			foreach (array_keys($r) as $field) pg_assert_contains('"' . $field . '"', $form, "$name: the form asks $field");
		}
		pg_assert_contains('.pg-map-', (string)$tpl['assets']['css'], "$name: the map's styles");
	}
}

// The coworking space sells its plans on the plans page and guest tickets on
// the events page: listings of the shop's products with the lowest price of
// the last thirty days, left out without the shop, on pages that stand
// without it.
function test_coworking_sells_plans_and_guest_tickets()
{
	$tpl = _tpl_threads_tpl('pinegrap-coworking');
	foreach (array('plans_catalog' => array('plans', 'memberships'), 'plans_day_pass' => array('plans', 'day_passes'),
		'ticket_catalog' => array('events', 'event_tickets')) as $key => list($page, $group)) {
		$w = $tpl['widgets'][$key];
		pg_assert_same(array($page, 'ecommerce'), array($w['page'], $w['requires']), "$key: its page, only with the shop");
		pg_assert_same('{{product_group:' . $group . '}}', $w['config']['product_group_id'], "$key: its products");
		$json = json_encode($w['tree']);
		foreach (array('__reference_label', '__reference_price', '__description', 'catalog_add_to_cart') as $var) {
			pg_assert_contains($var, $json, "$key: the card binds $var");
		}
		$p = _tpl_threads_page($tpl, $page);
		pg_assert_contains('"templateWidget":"' . $key . '"', json_encode($p['tree']), "$page places $key");
		pg_assert_false(isset($p['requires']), "$page stands without the shop");
	}
	pg_assert_true(in_array('tickets', pg_design_template_features($tpl), true), 'Publish switches Tickets on');
	$tickets = $tpl['catalog']['groups']['event_tickets']['products'];
	pg_assert_same(2, count($tickets), 'a talk and a workshop');
	foreach ($tickets as $t) {
		pg_assert_same(array(true, false), array($t['gives_tickets'], $t['shippable']), $t['sku'] . ': a ticket, not a parcel');
		pg_assert_false(isset($t['membership_days']), $t['sku'] . ': no membership');
	}
	pg_assert_true(count($tpl['events']['items']) >= 3, 'the calendar has sample events');
}

// The florist lists its bouquets and its renewing subscriptions on the pages
// that present them: the shop's products with the heart and the lowest price
// of the last thirty days, left out without the shop, on pages that stand
// without it.
function test_florist_lists_its_bouquets_and_renewing_subscriptions()
{
	$tpl = _tpl_threads_tpl('pinegrap-florist');
	foreach (array('home_bouquets' => array('home', 'fl_bouquets'), 'bouquet_catalog' => array('bouquets', 'fl_bouquets'),
		'renewing_subscriptions' => array('subscriptions', 'fl_subscriptions_renewing')) as $key => list($page, $group)) {
		$w = $tpl['widgets'][$key];
		pg_assert_same(array($page, 'ecommerce'), array($w['page'], $w['requires']), "$key: its page, only with the shop");
		pg_assert_same('{{product_group:' . $group . '}}', $w['config']['product_group_id'], "$key: its products");
		$json = json_encode($w['tree']);
		foreach (array('__image_url', '__reference_label', '__reference_price', '__description', 'catalog_add_to_cart', 'catalog_wishlist') as $var) {
			pg_assert_contains($var, $json, "$key: the card binds $var");
		}
		$p = _tpl_threads_page($tpl, $page);
		pg_assert_contains('"templateWidget":"' . $key . '"', json_encode($p['tree']), "$page places $key");
		pg_assert_false(isset($p['requires']), "$page stands without the shop");
	}
	// The home lists the favourites: they lead the group it reads.
	$max = $tpl['widgets']['home_bouquets']['config']['max_results'];
	$flags = array_column($tpl['catalog']['groups']['fl_bouquets']['products'], 'featured');
	pg_assert_same(array_fill(0, $max, true), array_slice($flags, 0, $max), 'the favourites come first');
	pg_assert_same($max, count(array_filter($flags)), 'and the home shows them all');

	$periods = array();
	foreach ($tpl['catalog']['groups']['fl_subscriptions_renewing']['products'] as $p) {
		$cols = _pg_tpl_recurring_columns($p);
		pg_assert_same(array('1', 0), array($cols['recurring'], $cols['number_of_payments']), $p['sku'] . ': charged until it is stopped');
		$periods[] = $cols['payment_period'];
	}
	pg_assert_same(array('Weekly', 'Every Two Weeks', 'Monthly'), $periods, 'a renewing product per plan');
	pg_assert_contains('"section":"subscriptions"', json_encode($tpl['widgets']['my_account']['tree']), 'My Account stops one');
}

// The page renderer knows a button as componentType 'btn': any other name
// leaves a hole on the page where the button should be.
function test_the_four_templates_buttons_are_drawn()
{
	foreach (array('pinegrap-pharmacy', 'pinegrap-ferry', 'pinegrap-coworking', 'pinegrap-florist') as $name) {
		pg_assert_false(strpos(json_encode(_tpl_threads_tpl($name)), '"componentType":"button"'), "$name: a button is a btn");
	}
}

// An event on both the Events page and the calendar has one date.
function test_coworking_calendar_gives_an_event_its_own_day()
{
	$tpl  = _tpl_threads_tpl('pinegrap-coworking');
	$days = array_column($tpl['events']['items'], 'day', 'name');
	foreach (array(lang('Members\' Breakfast') => 3, lang('Founders\' Office Hours') => 5, lang('Lunch and Learn: Pricing Your Work') => 8) as $name => $in_days) {
		$day = new DateTime(pg_design_template_today());
		$day->modify('+' . $in_days . ' days');
		while ((int)$day->format('N') > 5) $day->modify('+1 day');
		pg_assert_same((int)(new DateTime(pg_design_template_today()))->diff($day)->days, $days[$name], $name . ': the day of the Events page');
	}
}

// From 1200 px the name, the links and the button share one row. In Turkish
// the ferry's and the florist's links took the name's room, which ended in an
// ellipsis, and the coworking space's links fell under it: the menu's own
// class sets the links smaller and closer, and a site name too long for the
// row moves the links under it instead of being cut.
function test_ferry_coworking_florist_header_gives_the_name_room()
{
	foreach (array('pinegrap-ferry' => 'pfy', 'pinegrap-coworking' => 'pcw', 'pinegrap-florist' => 'pfl') as $name => $prefix) {
		$tpl = _tpl_threads_tpl($name);
		$header = json_encode($tpl['shared']['header']['tree']);
		pg_assert_contains('flex-xl-wrap', $header, "$name: a long name moves the links under it");
		pg_assert_contains('navbar-nav ' . $prefix . '-nav ', $header, "$name: the menu has its own class");
		pg_assert_contains('px-xl-3 px-xxl-4', $header, "$name: the button gives up its room below 1400 px");
		pg_assert_contains($prefix . '-brand fs-4 text-truncate', $header, "$name: on a phone a long name ends in an ellipsis");
		$css = json_encode($tpl, JSON_UNESCAPED_SLASHES);
		pg_assert_contains('@media (min-width:1200px) and (max-width:1399.98px){.' . $prefix . '-nav{--bs-nav-link-font-size:.875rem;', $css, "$name: smaller links from 1200 to 1399 px");
		pg_assert_contains('.navbar-brand{min-width:0;max-width:calc(100% - 5rem)}', $css, "$name: the name leaves room for the menu button");
	}
}

// A footer's contact lines are paragraphs. A div inside one ended it in the
// browser, so the coworking space's hours fell under their icon in larger
// text, on every page.
function test_the_four_footers_contact_lines_hold_no_block()
{
	foreach (array('pinegrap-pharmacy', 'pinegrap-ferry', 'pinegrap-coworking', 'pinegrap-florist') as $name) {
		$inside = array();
		$walk = function ($node, $in_paragraph) use (&$walk, &$inside) {
			$tag = isset($node['props']['tag']) ? $node['props']['tag'] : '';
			if ($in_paragraph && in_array($tag, array('div', 'p', 'ul', 'ol'), true)) $inside[] = $tag;
			foreach (isset($node['children']) ? (array) $node['children'] : array() as $child) {
				$walk($child, $in_paragraph || $tag === 'p');
			}
		};
		$walk(_tpl_threads_tpl($name)['shared']['footer']['tree'], false);
		pg_assert_same(array(), $inside, "$name: no block element inside a paragraph");
	}
}

// The page that asks for a booking and the page of one booking request had
// one Turkish address, so Publish numbered the second ("-2"). No two pages
// of these templates share a name in Turkish.
function test_the_four_templates_page_names_differ_in_turkish()
{
	$words = _test_pfcf_turkish();
	foreach (array('pinegrap-pharmacy', 'pinegrap-ferry', 'pinegrap-coworking', 'pinegrap-florist') as $name) {
		$seen = array();
		foreach (_tpl_threads_tpl($name)['pages'] as $page) {
			$slug = isset($words[$page['name']]) ? $words[$page['name']] : $page['name'];
			$seen[$slug][] = $page['key'];
		}
		$twice = array_filter($seen, function ($keys) { return count($keys) > 1; });
		pg_assert_same(array(), $twice, "$name: each page has its own Turkish address");
	}
}

// The Turkish language files as one list.
function _test_pfcf_turkish()
{
	static $words = null;
	if ($words === null) {
		$words = array();
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
			$words += (array) json_decode((string) file_get_contents($file), true);
		}
	}
	return $words;
}

// The ferry's islands, town and ship have Turkish names on every page; its
// news, its sample messages and the hint of the sailing field kept the
// English ones.
function test_ferry_place_names_are_turkish_everywhere()
{
	$left = array();
	foreach (_test_pfcf_turkish() as $english => $turkish) {
		if (preg_match('/Island Star|Gull Island|Cedar Island|Cedar Town|from Pine Bay/', $english)
			&& preg_match('/Island Star|Gull Island|Cedar Island|Cedar Town|Pine Bay/', $turkish)) {
			$left[] = $english;
		}
	}
	pg_assert_same(array(), $left, 'no English place name left in the Turkish text');
}

// The florist's closing band puts the cut-off and the promise in one
// paragraph: two sentences, with a full stop between them.
function test_florist_delivery_band_ends_its_first_sentence()
{
	$band = json_encode(_tpl_threads_tpl('pinegrap-florist')['shared']['delivery_band']['tree']);
	pg_assert_contains('for delivery today. We write your message', $band);
}

// The Favourites widget brings its own heading. A page header with the same
// title above it showed the word twice, as two h1 headings.
function test_pharmacy_and_florist_favourites_have_one_title()
{
	foreach (array('pinegrap-pharmacy', 'pinegrap-florist') as $name) {
		$tree = json_encode(_tpl_threads_page(_tpl_threads_tpl($name), 'favourites')['tree']);
		pg_assert_contains('"templateWidget":"wishlist"', $tree, "$name: the widget is on the page");
		pg_assert_same(false, strpos($tree, '"tag":"h1"'), "$name: the page writes no title of its own");
	}
}
