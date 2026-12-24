<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event an order line reserved, on the order page and in the
 * receipt e-mail (pg_sw_order_event_lines(), includes/fn/widgets_starters.php):
 * every design template that lists an order's lines names it under the
 * product, a line without an event shows nothing, and the day and the hours
 * are written as the site writes them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_starters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
require_once(__DIR__ . '/helpers/template_threads.php');

function order_event_lines_test_token($node, $binding = 'text')
{
	return isset($node['props']['_bindings'][$binding]) ? $node['props']['_bindings'][$binding] : '';
}

// The children lists of a tree that hold a node bound to $token.
function order_event_lines_test_lists($node, $token)
{
	$found = array();
	$children = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();

	foreach ($children as $child) {
		if (order_event_lines_test_token($child) === $token) {
			$found[] = $children;
		}
		$found = array_merge($found, order_event_lines_test_lists($child, $token));
	}

	return $found;
}

function test_order_event_lines_are_left_out_without_an_event()
{
	foreach (array(false, true) as $mail) {
		$box = pg_sw_order_event_lines($mail);
		pg_assert_same('div', $box['props']['tag'], 'under the name, not beside it');
		pg_assert_true(in_array('text-break', explode(' ', $box['props']['cssClass']), true), 'a long name wraps on a phone');
		pg_assert_same('__item_event_name', order_event_lines_test_token($box, 'show_if'), 'the box goes with the event');
		pg_assert_same('not_empty', $box['props']['_bindParams']['show_if']['op'], 'no gap under a product without one');
		pg_assert_same($mail, isset($box['props']['_attrs']), 'a mail program reads the size from the element itself');
		pg_assert_same(array('__item_event_name', '__item_event_date'), array_map('order_event_lines_test_token', $box['children']), 'the event, then its day and hours');

		foreach ($box['children'] as $line) {
			pg_assert_same('div', $line['props']['tag'], 'a line of its own');
			pg_assert_same(order_event_lines_test_token($line), order_event_lines_test_token($line, 'show_if'), 'drawn for its own value');
			pg_assert_same('not_empty', $line['props']['_bindParams']['show_if']['op'], 'only while there is one');
		}
	}
}

// The tokens are the ones the order view fills for each line.
function test_order_event_lines_name_tokens_the_order_view_fills()
{
	$columns = pg_sw_entity_fields('order_line');

	foreach (pg_sw_order_event_lines()['children'] as $line) {
		pg_assert_true(isset($columns[order_event_lines_test_token($line)]), order_event_lines_test_token($line));
	}
}

function test_order_event_lines_stand_in_every_template_that_lists_an_order()
{
	$pages = 0;
	$mails = 0;
	$starter = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('_bindings' => array('text' => '__item_short_description')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('_bindings' => array('text' => '__item_number')), 'children' => array()),
	));

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);

		foreach ($tpl['widgets'] as $key => $w) {
			if (pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null) !== 'order_view') {
				continue;
			}
			$where = $id . '/' . $key;

			if ($w['tree'] === 'starter') {
				$pages++;
				$tree = pg_design_template_starter_add($starter, isset($w['starter_add']) ? $w['starter_add'] : array());
				pg_assert_same(3, count($tree['children']), $where . ': one part more');
				pg_assert_same(pg_sw_order_event_lines(), $tree['children'][1], $where . ': under the product\'s name');
				continue;
			}

			$mails++;
			$lists = order_event_lines_test_lists($w['tree'], '__item_short_description');
			pg_assert_same(1, count($lists), $where . ': one row for the order\'s lines');
			pg_assert_same(pg_sw_order_event_lines(true), end($lists[0]), $where . ': under the name and the quantity');
		}
	}

	pg_assert_true($pages >= 36, 'the order pages were read');
	pg_assert_same($pages, $mails, 'each has its receipt');
}

// A layout saved before the lines were there: the block above the order names
// every reserved event, and is silent once the layout places one of the two.
function test_order_event_lines_told_above_a_saved_layout()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

	$told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'bookings' => array(), 'return_url' => '');
	pg_assert_same('', pg_order_view_told_html($told, '{}'), 'an order without an event');

	$row = function ($product, $event, $date) {
		return array('product' => $product, 'event_name' => $event, 'event_date' => $date);
	};
	$told['events'] = pg_order_view_told_event_lines(array(
		$row('Trial Class', 'Yoga & <Breath>', 'Monday, January 4, 2027 10:00 AM - 11:30 AM'),
		$row('Trial Class', 'Yoga & <Breath>', 'Monday, January 11, 2027 10:00 AM - 11:30 AM'),
		$row('Trial Class', 'Yoga & <Breath>', 'Monday, January 11, 2027 10:00 AM - 11:30 AM'),
		$row('Mug', '', ''),
		$row('Open Day', 'Open Day', 'Samstag, 6. Februar 2027'),
		$row('', 'Evening', ''),
	));

	pg_assert_same(array(
		'Trial Class: Yoga &amp; &lt;Breath&gt;<br>Monday, January 4, 2027 10:00 AM - 11:30 AM',
		'Trial Class: Yoga &amp; &lt;Breath&gt;<br>Monday, January 11, 2027 10:00 AM - 11:30 AM',
		'Open Day<br>Samstag, 6. Februar 2027',
		'Evening',
	), $told['events'], 'each event once, in the order of the lines');

	$html = pg_order_view_told_html($told, '{"text":"__item_short_description"}');
	pg_assert_same(4, substr_count($html, '<p '), 'a paragraph each');
	pg_assert_contains('January 11, 2027', $html);

	foreach (array('__item_event_name', '__item_event_date') as $token) {
		pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^' . $token . '^^"}'), $token . ': not said twice');
	}
}
