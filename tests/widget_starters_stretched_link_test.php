<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the product name's stretched link in every catalog card starter
 * (includes/fn/widgets_starters.php) covers the whole card: Bootstrap's
 * stretched-link places its covering ::after against the nearest positioned
 * ancestor, so no positioned element smaller than the card may sit between
 * the link and the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function widget_starters_stretched_link_test_classes($node)
{
	$class = isset($node['props']['cssClass']) ? (string) $node['props']['cssClass'] : '';
	return preg_split('/\s+/', trim($class), -1, PREG_SPLIT_NO_EMPTY);
}

// True when the node's class makes it a containing block for an absolute child.
function widget_starters_stretched_link_test_positioned($classes)
{
	return (bool) array_intersect($classes, array('position-relative', 'position-absolute', 'position-fixed', 'position-sticky', 'ratio'));
}

// True when an absolutely placed node fills its own containing block.
function widget_starters_stretched_link_test_covers($classes)
{
	return !array_diff(array('position-absolute', 'top-0', 'bottom-0', 'start-0', 'end-0'), $classes)
		&& !preg_grep('/^m[tbsexy]?-[1-5]$/', $classes);
}

// The ancestor chains (card first) of every stretched link under $node.
function widget_starters_stretched_link_test_chains($node, $chain = array())
{
	$out = array();
	if (in_array('stretched-link', widget_starters_stretched_link_test_classes($node), true)) {
		$out[] = $chain;
	}
	$chain[] = $node;
	foreach ($node['children'] as $child) {
		$out = array_merge($out, widget_starters_stretched_link_test_chains($child, $chain));
	}
	return $out;
}

function test_widget_starters_stretched_link_covers_the_card()
{
	foreach (pg_sw_starters('catalog_listing') as $item) {
		$cards = array();
		foreach ($item['loop'] as $col) {
			foreach ($col['children'] as $card) {
				$cards[] = $card;
			}
		}
		$links = 0;
		foreach ($cards as $card) {
			pg_assert_true(widget_starters_stretched_link_test_positioned(widget_starters_stretched_link_test_classes($card)),
				$item['key'] . ': the card is positioned');
			foreach (widget_starters_stretched_link_test_chains($card) as $chain) {
				$links++;
				$holder = null;
				foreach (array_reverse($chain) as $ancestor) {
					$classes = widget_starters_stretched_link_test_classes($ancestor);
					if (!widget_starters_stretched_link_test_positioned($classes)) continue;
					if ($ancestor !== $card && widget_starters_stretched_link_test_covers($classes)) continue;
					$holder = $ancestor;
					break;
				}
				pg_assert_true($holder === $card, $item['key'] . ': the stretched link covers the whole card, not a smaller positioned part');
			}
		}
		pg_assert_same(1, $links, $item['key'] . ': one stretched link per card');
	}
}
