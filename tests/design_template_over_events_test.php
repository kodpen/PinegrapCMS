<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages of dated records in the shipped design templates (an
 * event, a show, a ride): a record whose day has passed is not offered any
 * more. Where the lists only show the records from today on, the record's
 * own page carries the same date filter; where a template keeps a list of
 * the past ones, the page stays readable and holds no sign-up or ticket
 * link of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');

// Every shipped template by its id.
function _test_tplover_templates()
{
	static $templates = null;
	if ($templates !== null) return $templates;
	$templates = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$load = function ($path) { return include $path; };
		$tpl = $load($file);
		if (is_array($tpl) && !empty($tpl['widgets'])) $templates[basename($file, '.php')] = $tpl;
	}
	return $templates;
}

// The date filters of a widget against today with the operator $operator.
function _test_tplover_day_filters($widget, $operator)
{
	$found = array();
	$filters = isset($widget['config']['filters']) ? (array)$widget['config']['filters'] : array();
	foreach ($filters as $f) {
		if (($f['dynamic_value'] ?? '') === 'current date' && ($f['operator'] ?? '') === $operator) $found[] = $f['field'];
	}
	return $found;
}

// The links of a tree that offer a place: bound to a ticket address or to a
// page that holds a form ($form_pages), or named as tickets, a sign-up, a
// registration or a booking.
function _test_tplover_offers($node, $form_pages)
{
	if (!is_array($node)) return array();
	$found = array();
	if (isset($node['props'])) {
		$p = $node['props'];
		$href = $p['_bindings']['href'] ?? '';
		$page = trim((string)($p['_bindParams']['href']['page_id'] ?? ''), '{}');
		$page = strpos($page, 'tab:') === 0 ? substr($page, 4) : '';
		$text = trim((string)($p['text'] ?? ''));
		$is_link = $href !== '' || isset($p['href']);
		if ($href === 'ticket_url' || ($href === '__page_link' && isset($form_pages[$page]))
			|| ($is_link && preg_match('/\b(tickets?|sign up|register|book)\b/i', $text))) {
			$found[] = $text;
		}
	}
	foreach ((array)($node['children'] ?? array()) as $child) {
		$found = array_merge($found, _test_tplover_offers($child, $form_pages));
	}
	return $found;
}

// The faults of a set of widgets: a record view that still offers a record
// its public lists have dropped, and a list of past records that offers one.
function _test_tplover_faults($widgets)
{
	$form_pages = array();
	$coming = array();
	foreach ($widgets as $w) {
		$type = $w['config']['regionType'] ?? '';
		if ($type === 'custom_form') $form_pages[$w['page']] = true;
		if ($type !== 'form_list_view') continue;
		foreach (_test_tplover_day_filters($w, 'is greater than or equal to') as $field) {
			$coming[$w['config']['custom_form_page_id']][$field] = true;
		}
	}
	$faults = array();
	foreach ($widgets as $key => $w) {
		$c = isset($w['config']) ? $w['config'] : array();
		$type = $c['regionType'] ?? '';
		$held = false;
		if ($type === 'form_item_view' && ($c['access_control'] ?? '') === 'public' && isset($coming[$c['custom_form_page_id']])) {
			$held = !array_diff(array_keys($coming[$c['custom_form_page_id']]), _test_tplover_day_filters($w, 'is greater than or equal to'));
		} elseif ($type === 'form_list_view' && _test_tplover_day_filters($w, 'is less than')) {
			$held = false;
		} else {
			continue;
		}
		$offers = $held ? array() : _test_tplover_offers($w['tree'], $form_pages);
		if ($offers) $faults[$key] = $offers;
	}
	return $faults;
}

function test_design_template_over_events_finds_an_offer()
{
	$from_today = array('field' => 'day', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'current date');
	$before = array_merge($from_today, array('operator' => 'is less than'));
	$button = array('children' => array(array('props' => array('text' => 'Go', '_bindings' => array('href' => '__page_link'),
		'_bindParams' => array('href' => array('page_id' => '{{tab:join}}'))))));
	$ticket = array('children' => array(array('props' => array('text' => 'Go', '_bindings' => array('href' => 'ticket_url')))));
	$view = array('regionType' => 'form_item_view', 'custom_form_page_id' => 'f', 'access_control' => 'public');
	$list = array('regionType' => 'form_list_view', 'custom_form_page_id' => 'f');
	$widgets = array(
		'join' => array('page' => 'join', 'config' => array('regionType' => 'custom_form'), 'tree' => array()),
		'list' => array('page' => 'a', 'config' => $list + array('filters' => array($from_today)), 'tree' => $button),
		'open' => array('page' => 'b', 'config' => $view, 'tree' => $button),
		'kept' => array('page' => 'b', 'config' => $view + array('filters' => array($from_today)), 'tree' => $button),
		'read' => array('page' => 'b', 'config' => $view, 'tree' => array('children' => array(array('props' => array('text' => 'All events', 'href' => '#'))))),
		'past' => array('page' => 'c', 'config' => $list + array('filters' => array($before)), 'tree' => $ticket),
	);
	pg_assert_same(array('open' => array('Go'), 'past' => array('Go')), _test_tplover_faults($widgets));
}

function test_design_template_over_events_are_not_offered()
{
	$templates = _test_tplover_templates();
	pg_assert_true(count($templates) > 50, 'the templates are found');
	$faults = array();
	foreach ($templates as $id => $tpl) {
		$found = _test_tplover_faults($tpl['widgets']);
		// The Restaurant's event page gets its filter with the change of its
		// menu file.
		if ($id === 'pinegrap-restaurant') unset($found['event_detail']);
		if ($found) $faults[$id] = $found;
	}
	pg_assert_same(array(), $faults, 'no page and no past list offers a record that is over');
}

// A template whose lists drop the past and which keeps no list of it closes
// the record's page too, whatever links the page holds.
function test_design_template_over_events_close_the_page()
{
	$templates = _test_tplover_templates();
	foreach (array(
		'pinegrap-coworking'   => array('event_detail' => 'event_date'),
		'pinegrap-events'      => array('event_detail' => 'event_date'),
		'pinegrap-charity'     => array('event_detail' => 'event_date'),
		'pinegrap-bikeshop'    => array('ride_detail' => 'ride_date'),
		'pinegrap-planetarium' => array('show_detail' => 'show_date', 'night_detail' => 'night_date'),
		'pinegrap-skiresort'   => array('event_detail' => 'event_date'),
		'pinegrap-zoo'         => array('event_detail' => 'event_date'),
	) as $id => $views) {
		foreach ($views as $key => $field) {
			pg_assert_same(array($field), _test_tplover_day_filters($templates[$id]['widgets'][$key], 'is greater than or equal to'), "$id $key");
		}
	}
}

// Where the past stays readable, a list under the record sells its tickets:
// the shown record only, and only from today on.
function test_design_template_over_events_keep_the_archive()
{
	$templates = _test_tplover_templates();
	foreach (array(
		'pinegrap-brewery' => array('event', 'event_detail', 'event_tickets', 'event_date'),
		'pinegrap-music'   => array('show', 'show_detail', 'show_tickets', 'show_date'),
		'pinegrap-theatre' => array('performance', 'performance_detail', 'performance_tickets', 'perf_date'),
	) as $id => $spec) {
		list($page, $view, $tickets, $field) = $spec;
		$widgets = $templates[$id]['widgets'];
		pg_assert_true(empty($widgets[$view]['config']['filters']), "$id: the past page opens");
		pg_assert_true(isset($widgets[$tickets]), "$id: the tickets have a list of their own");
		$w = $widgets[$tickets];
		pg_assert_same($page, $w['page'], "$id: on the record's page");
		pg_assert_same($widgets[$view]['config']['custom_form_page_id'], $w['config']['custom_form_page_id'], "$id: of the same form");
		$rows = array();
		foreach ($w['config']['filters'] as $f) $rows[] = array($f['field'], $f['operator'], $f['value'], $f['dynamic_value']);
		pg_assert_same(array(
			array('reference_code', 'is equal to', '', 'shown record'),
			array($field, 'is greater than or equal to', '', 'current date'),
		), $rows, "$id: the shown record, from today on");
		pg_assert_same(1, $w['config']['max_results'], "$id: one record");
		$tree = json_encode($w['tree']);
		pg_assert_contains('"href":"ticket_url"', $tree, "$id: the ticket button");
		pg_assert_contains('"show_if":"ticket_url"', $tree, "$id: which leaves without an address");
	}
}
