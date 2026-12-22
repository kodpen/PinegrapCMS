<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Planetarium design template (includes/design_templates/
 * pinegrap-planetarium.php) since 1.1.0: the sky calendar and its event
 * page, the tickets and the memberships of the shop, the reviews with stars
 * on a product's page, the visitors' Google reviews on the home page and
 * the features Publish switches on.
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

function test_planetarium_refresh_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-planetarium');
	pg_assert_same(array('forms', 'commerce', 'calendars', 'tickets', 'maps'), pg_design_template_features($tpl), 'Publish switches on the forms, the shop, Calendars, Tickets and Maps');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every feature name is known');
	pg_assert_true(version_compare($tpl['version'], '1.2.0', '>='), 'the version is raised');
}

// The visit page's map reads the places the staff add with a form; the
// block's own styles come with the template.
function test_planetarium_refresh_visit_page_carries_a_map_of_places()
{
	$tpl = _tpl_threads_tpl('pinegrap-planetarium');
	$tree = json_encode(_tpl_threads_page($tpl, 'visit')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $mark) {
		pg_assert_contains('"' . $mark . '"', $tree, "the map carries $mark");
	}
	pg_assert_contains('"templateWidget":"planetarium_places"', $tree, 'the places list under the map');
	$list = $tpl['widgets']['planetarium_places']['config'];
	pg_assert_same(array('form_list_view', '{{tab:place_entry}}'), array($list['regionType'], $list['custom_form_page_id']), 'the list reads the places');
	$entry = _tpl_threads_page($tpl, 'place_entry');
	pg_assert_same('private', $entry['folder'], 'only the staff add a place');
	$records = $entry['form']['sample_records'];
	pg_assert_same(2, count($records), 'two sample places');
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach ($records as $r) {
		pg_assert_true(is_numeric($r['latitude']) && is_numeric($r['longitude']), "{$r['name']} is on the map");
		foreach (array_keys($r) as $field) pg_assert_contains('"' . $field . '"', $form, "the form asks $field");
	}
	pg_assert_contains('.pg-map-', (string)$tpl['assets']['css'], 'the map\'s styles');
}

// The calendar page places the month view, whose events open on the event
// page; both stand without the shop, fade in as they come into view, and
// the footer and the telescope nights link the calendar.
function test_planetarium_refresh_calendar()
{
	$tpl = _tpl_threads_tpl('pinegrap-planetarium');
	$cal = $tpl['widgets']['calendar'];
	$event = $tpl['widgets']['calendar_event'];
	pg_assert_same('calendar_view', $cal['config']['regionType']);
	pg_assert_same('calendar', $cal['page']);
	pg_assert_same('{{tab:calendar_event}}', $cal['config']['event_page_id'], 'events open on the event page');
	pg_assert_same('calendar_event_view', $event['config']['regionType']);
	pg_assert_same('calendar_event', $event['page']);
	foreach (array('calendar' => 'calendar', 'calendar_event' => 'calendar_event') as $page_key => $widget_key) {
		$page = _tpl_threads_page($tpl, $page_key);
		pg_assert_true(is_array($page), $page_key . ': a page of the template');
		pg_assert_false(isset($page['requires']), $page_key . ': stands without the shop');
		pg_assert_same('public', $page['folder'], $page_key . ': public');
		pg_assert_true(in_array($widget_key, _tpl_threads_order($page['tree']), true), $page_key . ': places its widget');
		$fx = 0;
		foreach (_tpl_threads_nodes($page['tree']) as $n) {
			$fx += isset($n['props']['_fx']['effect']) ? 1 : 0;
		}
		pg_assert_true($fx >= 1, $page_key . ': carries motion');
	}
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:calendar}}') !== false, 'the footer links the calendar');
	pg_assert_true(strpos(json_encode(_tpl_threads_page($tpl, 'nights')['tree']), '{{page:calendar}}') !== false, 'the telescope nights link the calendar');
}

// A ticket product carries the mark that gives a ticket with its code; a
// membership product renews the buyer's membership for a year.
function test_planetarium_refresh_tickets_and_memberships()
{
	$tpl = _tpl_threads_tpl('pinegrap-planetarium');
	$groups = $tpl['catalog']['groups'];
	pg_assert_true(count($groups['tickets']['products']) >= 1, 'tickets on sale');
	foreach ($groups['tickets']['products'] as $p) {
		pg_assert_same(array('gives_tickets' => '1'), _pg_tpl_ticket_columns($p, true), $p['sku'] . ': gives a ticket with its code');
		pg_assert_same('0', _pg_tpl_product_kind($p)['shippable'], $p['sku'] . ': not shipped');
	}
	pg_assert_true(count($groups['memberships']['products']) >= 1, 'memberships on sale');
	foreach ($groups['memberships']['products'] as $p) {
		pg_assert_same(array('membership_renewal' => 365), _pg_tpl_product_access($p, array()), $p['sku'] . ': a year of membership once paid');
		pg_assert_same(array(), _pg_tpl_ticket_columns($p, true), $p['sku'] . ': no ticket');
	}
}

// A product's page takes reviews with stars from signed-in visitors, shown
// under the product by its own Comments widget, which ships its layout.
function test_planetarium_refresh_product_reviews()
{
	$tpl = _tpl_threads_tpl('pinegrap-planetarium');
	$page = _tpl_threads_page($tpl, 'product');
	$c = $page['comments'];
	pg_assert_same(lang('Review'), $c['label']);
	pg_assert_true($c['rating'] && $c['login'] && $c['allow_new'], 'stars, from signed-in visitors');
	pg_assert_same('{{site_email}}', $c['notify_email'], 'the planetarium is told of each review');
	$order = _tpl_threads_order($page['tree']);
	$pos = array_search('product_reviews', $order, true);
	pg_assert_true($pos !== false && $pos > 0 && $order[$pos - 1] === 'product_detail', 'the reviews sit under the product');
	$w = $tpl['widgets']['product_reviews'];
	pg_assert_same('comments', pg_sw_widget_kind($w['config']));
	pg_assert_same('ecommerce', $w['requires'], 'only with the shop');
	pg_assert_same(array('order' => 'newest', 'featured' => 'none', 'layout' => 'threaded', 'max_depth' => 1, 'per_page' => 10, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false),
		pg_comments_widget_options($w['config']), 'newest first, an answer under its review');
	pg_assert_true(is_array($w['tree']), 'ships its layout');
	$stars = false;
	foreach (_tpl_threads_nodes($w['tree']) as $n) {
		$stars = $stars || _tpl_threads_binding($n, 'eo_visible_if') === 'comment_has_rating';
	}
	pg_assert_true($stars, 'a review shows its stars');
}

// The home page's Google reviews: the section is the widget's own, so
// nothing is drawn until Google Reviews is set up and Google returns
// reviews.
function test_planetarium_refresh_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-planetarium', 'google_reviews', 'home', lang('Google Reviews'));
}
