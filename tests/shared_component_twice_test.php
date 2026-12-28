<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shared component placed more than once on a page
 * (_pg_shared_refs_replace(), pg_shared_fresh_ids()): a slider, tab list or
 * accordion in it is driven by its own buttons in every place, not by the
 * first one's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function shared_component_twice_draw($html, $part)
{
	return _pg_shared_refs_replace($html, array(7 => $part), array(7 => array()), function () {
		return '';
	});
}

function test_shared_component_twice_each_slider_its_own()
{
	$part = '<div id="carA" class="carousel"><button data-bs-target="#carA" data-bs-slide="next">N</button></div>';
	$mark = '<!--pg-shared-ref:7-->';
	pg_assert_same($part . '|' . str_replace('carA', 'carA_2', $part) . '|' . str_replace('carA', 'carA_3', $part),
		shared_component_twice_draw($mark . '|' . $mark . '|' . $mark, $part), 'the first keeps its ids');
	pg_assert_same('<i id="carA_2"></i>' . $part . str_replace('carA', 'carA_3', $part),
		shared_component_twice_draw('<i id="carA_2"></i>' . $mark . $mark, $part), 'an id of the page is not taken');
}

// The page's own slider and the component's, both #carA: the page keeps it.
function test_shared_component_twice_page_holds_the_id()
{
	$part = '<div id="carA"><button data-bs-target="#carA">N</button></div>';
	pg_assert_same($part . str_replace('carA', 'carA_2', $part), shared_component_twice_draw($part . '<!--pg-shared-ref:7-->', $part));
}

function test_shared_component_twice_every_reference_follows()
{
	$part = '<ul><li><button id="t1" data-bs-target="#p1" aria-controls="p1">A</button></li></ul>'
		. '<div id="p1" aria-labelledby="t1 other"><a href="#p1">x</a></div><h2 id="about">H</h2><b data-id="p1">k</b>';
	$out = shared_component_twice_draw('<!--pg-shared-ref:7--><!--pg-shared-ref:7-->', $part);
	pg_assert_same($part, substr($out, 0, strlen($part)), 'the first place');
	pg_assert_same(str_replace(
		array('id="t1"', '#p1', 'aria-controls="p1"', '<div id="p1"', '"t1 other"'),
		array('id="t1_2"', '#p1_2', 'aria-controls="p1_2"', '<div id="p1_2"', '"t1_2 other"'),
		$part
	), substr($out, strlen($part)), 'the second: a section anchor nothing names and data-id stay');
}

// The component's own style or script naming the id would lose it: such an
// id stays, and markup inside a script is not touched.
function test_shared_component_twice_own_style_keeps_the_id()
{
	$part = '<style>#carA{color:red}</style><div id="carA"><button data-bs-target="#carA">N</button></div>';
	pg_assert_same($part . $part, shared_component_twice_draw('<!--pg-shared-ref:7--><!--pg-shared-ref:7-->', $part));
}
