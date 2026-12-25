<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bookshop template's events (includes/design_templates/
 * pinegrap-bookshop.php): the events are records of a collection form the
 * staff add to on the New Event page, its first events are dated from the
 * day the template is opened, and the home page and the events page list
 * them from today on, the nearest first, so a past event drops out. No
 * fixed date is left in the template's trees.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _bookshop_events_tpl()
{
	static $tpl = null;
	if ($tpl === null) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bookshop.php');
	}
	return $tpl;
}

function _bookshop_events_page($key)
{
	foreach (_bookshop_events_tpl()['pages'] as $p) {
		if (isset($p['key']) && $p['key'] === $key) {
			return $p;
		}
	}
	return null;
}

// Every node of a tree, in document order.
function _bookshop_events_nodes($node)
{
	$out = array();
	if (!is_array($node)) {
		return $out;
	}
	if (isset($node['type'])) {
		$out[] = $node;
	}
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		$out = array_merge($out, _bookshop_events_nodes($child));
	}
	return $out;
}

function _bookshop_events_attr($node, $name)
{
	foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
		if (isset($a['name']) && $a['name'] === $name) {
			return (string) $a['value'];
		}
	}
	return null;
}

// The fields of the events form: name => the control's node.
function _bookshop_events_fields()
{
	$fields = array();
	foreach (_bookshop_events_nodes(_bookshop_events_tpl()['widgets']['event_form']['tree']) as $n) {
		$tag = isset($n['props']['tag']) ? $n['props']['tag'] : '';
		$name = _bookshop_events_attr($n, 'name');
		if (in_array($tag, array('input', 'select', 'textarea'), true) && $name !== null) {
			$fields[$name] = $n;
		}
	}
	return $fields;
}

// The New Event page: a collection form whose first events are the
// template's, each on its weekday within the next three weeks.
function test_bookshop_events_form()
{
	$tpl = _bookshop_events_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version moved');

	$page = _bookshop_events_page('event_new');
	pg_assert_true(is_array($page), 'the New Event page');
	if (!is_array($page)) {
		return;
	}
	pg_assert_same('private', $page['folder'], 'in the staff area');
	pg_assert_same(1, $page['form']['collection'], 'a collection form');
	pg_assert_same('{{tab:events}}', $page['form']['confirmation_page_id'], 'sending it opens the events page');
	pg_assert_contains('"templateWidget":"event_form"', json_encode($page['tree']), 'the form on its page');

	$fields = _bookshop_events_fields();
	$names = array_keys($fields);
	sort($names);
	pg_assert_same(array('event_date', 'event_time', 'kind', 'place', 'summary', 'title'), $names, 'the form\'s fields');
	pg_assert_same('date', isset($fields['event_date']) ? _bookshop_events_attr($fields['event_date'], 'type') : null, 'the date is a date field');
	$kinds = array();
	foreach (isset($fields['kind']['children']) ? $fields['kind']['children'] : array() as $option) {
		$value = _bookshop_events_attr($option, 'value');
		if ($value !== null && $value !== '') {
			$kinds[] = $value;
		}
	}

	$records = $page['form']['sample_records'];
	pg_assert_same(5, count($records), 'five first events');
	$today = new DateTime(pg_design_template_today());
	$last = (new DateTime(pg_design_template_today()))->modify('+21 days');
	foreach ($records as $r) {
		$keys = array_keys($r);
		sort($keys);
		pg_assert_same($names, $keys, $r['title'] . ': one value for each field');
		$day = DateTime::createFromFormat('!Y-m-d', $r['event_date']);
		pg_assert_true($day instanceof DateTime, $r['title'] . ': a date');
		if (!($day instanceof DateTime)) {
			continue;
		}
		pg_assert_true($day > $today && $day <= $last, $r['title'] . ': still to come, within three weeks');
		$weekday = (int) $day->format('N');
		$evening = ($r['kind'] === lang('Reading night') || $r['kind'] === lang('Book club'));
		pg_assert_same($evening ? 4 : 6, $weekday, $r['title'] . ': ' . ($evening ? 'a Thursday evening' : 'a Saturday'));
		pg_assert_true(in_array($r['kind'], $kinds, true), $r['title'] . ': a kind the form offers');
		pg_assert_true((bool) preg_match('/^\d{2}:\d{2}$/', $r['event_time']), $r['title'] . ': a time');
	}
}

// The home page's next three events and the events page's list: the events
// form's records from today on, the nearest first, drawn from its fields.
function test_bookshop_events_lists()
{
	$tpl = _bookshop_events_tpl();
	$fields = array_keys(_bookshop_events_fields());
	$today_on = array(array('field' => 'event_date', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'current date'));
	foreach (array('home_events' => array('home', 3), 'events_list' => array('events', 0)) as $key => $want) {
		$w = isset($tpl['widgets'][$key]) ? $tpl['widgets'][$key] : null;
		pg_assert_true(is_array($w), $key . ' exists');
		if (!is_array($w)) {
			continue;
		}
		$cfg = $w['config'];
		pg_assert_same($want[0], $w['page'], $key . ': its page');
		pg_assert_same('form_list_view', $cfg['regionType'], $key . ': a list of the form\'s records');
		pg_assert_same('{{tab:event_new}}', $cfg['custom_form_page_id'], $key . ': the events form');
		pg_assert_same('event_date', $cfg['order_by_field'], $key . ': by date');
		pg_assert_same('ASC', $cfg['order_by_direction'], $key . ': the nearest first');
		pg_assert_same($today_on, $cfg['filters'], $key . ': from today on');
		pg_assert_same($want[1], isset($cfg['max_results']) ? $cfg['max_results'] : 0, $key . ': ' . ($want[1] ? 'the next ' . $want[1] : 'every one'));
		pg_assert_true(!empty($cfg['empty_message']), $key . ': a sentence while there is none');

		$loops = 0;
		$bound = array();
		foreach (_bookshop_events_nodes($w['tree']) as $n) {
			$loops += ($n['type'] === 'loop_area') ? 1 : 0;
			if (isset($n['props']['_bindings']['text'])) {
				$bound[] = $n['props']['_bindings']['text'];
			}
		}
		pg_assert_same(1, $loops, $key . ': one card for each event');
		pg_assert_same(array(), array_values(array_diff($bound, $fields)), $key . ': every value is a field of the form');
		foreach (array('title', 'event_date', 'event_time', 'kind', 'place') as $f) {
			pg_assert_true(in_array($f, $bound, true), $key . ': shows ' . $f);
		}

		$page = _bookshop_events_page($want[0]);
		pg_assert_contains('"templateWidget":"' . $key . '"', json_encode($page['tree']), $key . ': placed on ' . $want[0]);
	}
	// The installer's preview draws both pages from their trees, a card for
	// each sample event.
	$tpl_records = _bookshop_events_page('event_new')['form']['sample_records'];
	foreach (array('home', 'events') as $key) {
		$html = pg_design_template_preview_html('pinegrap-bookshop', $key);
		$titles = array_filter(array_column($tpl_records, 'title'), function ($title) use ($html) { return strpos($html, h($title)) !== false; });
		pg_assert_true(count($titles) >= 2, $key . ': the preview shows different sample events');
		pg_assert_false(strpos(preg_replace('/href="[^"]*"/', '', $html), '^^') !== false, $key . ': no ^^ outside an address');
	}
	pg_assert_contains('{{page:event_new}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar opens the New Event page');
	pg_assert_contains('{{page:event_new}}', json_encode(_bookshop_events_page('staff')['tree']), 'and so does the staff area');
}

// No event date is written into a page, a widget or a shared part: every
// date on the site comes from a record.
function test_bookshop_events_no_fixed_dates()
{
	$tpl = _bookshop_events_tpl();
	$months = '(?:January|February|March|April|May|June|July|August|September|October|November|December)';
	$trees = array();
	foreach ($tpl['pages'] as $p) {
		$trees['page ' . $p['key']] = $p['tree'];
	}
	foreach ($tpl['widgets'] as $key => $w) {
		$trees['widget ' . $key] = $w['tree'];
	}
	foreach ($tpl['shared'] as $key => $s) {
		$trees['shared ' . $key] = $s['tree'];
	}
	foreach ($trees as $where => $tree) {
		$json = json_encode($tree);
		pg_assert_false((bool) preg_match('/\b20\d\d-\d\d-\d\d/', $json), $where . ': no fixed date');
		pg_assert_false((bool) preg_match('/\b\d{1,2} ' . $months . '\b|\b' . $months . ' \d{1,2}\b/', $json), $where . ': no day and month name');
	}
}

// The contact form's fields: name => the control's node.
function _bookshop_events_contact_fields()
{
	$fields = array();
	foreach (_bookshop_events_nodes(_bookshop_events_tpl()['widgets']['contact_form']['tree']) as $n) {
		$tag = isset($n['props']['tag']) ? $n['props']['tag'] : '';
		$name = _bookshop_events_attr($n, 'name');
		if (in_array($tag, array('input', 'select', 'textarea'), true) && $name !== null) {
			$fields[$name] = $n;
		}
	}
	return $fields;
}

// Reserve a seat opens the contact page with the reservation topic chosen
// and the event's title in the message: the row's link sends ?topic= as
// fixed text and ?event= from the record, and the contact form's two fields
// read them.
function test_bookshop_events_reserve_link()
{
	$tpl = _bookshop_events_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.3.3', '>='), 'the version moved');

	$links = array();
	foreach (_bookshop_events_nodes($tpl['widgets']['events_list']['tree']) as $n) {
		if (isset($n['props']['_bindings']['href'])) {
			$links[] = $n;
		}
	}
	pg_assert_same(1, count($links), 'one bound link in the row');
	if (count($links) !== 1) {
		return;
	}
	$link = $links[0]['props'];
	pg_assert_same('__page_link', $link['_bindings']['href'], 'a link to another page with the row\'s values');
	pg_assert_same('{{tab:contact}}', $link['_bindParams']['href']['page_id'], 'the contact page');

	$topic = lang('Reserving a seat at an event');
	$spec = pg_sw_page_link_spec(array('page_id' => 5) + $link['_bindParams']['href']);
	pg_assert_same(array(
		array('name' => 'topic', 'text' => $topic),
		array('name' => 'event', 'token' => 'title'),
	), $spec['params'], 'the topic as fixed text, the event from its title');

	$fields = _bookshop_events_contact_fields();
	pg_assert_same('topic', isset($fields['topic']['props']['_cf']['url_param']) ? $fields['topic']['props']['_cf']['url_param'] : '', 'the topic reads ?topic=');
	pg_assert_same('event', isset($fields['message']['props']['_cf']['url_param']) ? $fields['message']['props']['_cf']['url_param'] : '', 'the message reads ?event=');
	$options = array();
	foreach (isset($fields['topic']['children']) ? $fields['topic']['children'] : array() as $option) {
		$options[] = (string) _bookshop_events_attr($option, 'value');
	}
	pg_assert_same($topic, pg_cf_match_option($topic, $options), 'the topic sent is one the pick list offers');

	// After the renderer's pre-pass the row's <a> prints the link's token.
	$tree = $links[0];
	pg_assert_same(array('__page_link_0'), array_keys(pg_sw_page_link_bindings($tree)));
	pg_assert_contains('href="^^__page_link_0^^"', _render_tree_node($tree, 0), 'the row\'s link takes the address');

	// One row's address: the topic and the event's title, encoded once.
	$links = array('__page_link_0' => array('page_id' => 5, 'params' => $spec['params'], 'base' => '/contact'));
	$values = pg_sw_page_link_values($links, array(), array('title' => array('data' => 'Poems & Prose')), array());
	pg_assert_same(h('/contact?topic=' . rawurlencode($topic) . '&event=Poems%20%26%20Prose'), $values['__page_link_0']);
}
