<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a responsive offcanvas ("Below LG" in Offcanvas Options): the
 * element carries both `offcanvas` and `offcanvas-lg`, and Bootstrap's
 * `offcanvas` rule alone would keep it off the screen at every width. The
 * page (pg_offcanvas_responsive_inject()) and the editor's canvas and
 * Preview put it in the page's flow from the breakpoint up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/designer_canvas_controls_test.php';

// A page with such an offcanvas gets the style once, at the end of its head.
function test_offcanvas_responsive_page_style()
{
	$page = '<html><head><link rel="stylesheet" href="b.css"></head><body><div id="m" class="offcanvas offcanvas-start offcanvas-lg">x</div></body></html>';
	$out = pg_offcanvas_responsive_inject($page);
	pg_assert_contains('@media (min-width:992px){.offcanvas.offcanvas-lg.offcanvas-lg{position:static;', $out, 'in the flow from LG up');
	pg_assert_contains('visibility:visible', $out, 'and seen');
	pg_assert_true(strpos($out, 'b.css') < strpos($out, 'pg-offcanvas-css'), 'after the framework');
	pg_assert_same($out, pg_offcanvas_responsive_inject($out), 'once');
}

// Any other page is left as it is: a drawer at every width, Bootstrap's own
// responsive form, a word in the text.
function test_offcanvas_responsive_other_pages()
{
	foreach (array(
		'<div class="offcanvas offcanvas-start">x</div>',
		'<div class="offcanvas-lg offcanvas-start">x</div>',
		'<p>offcanvas offcanvas-lg</p>',
	) as $html) {
		pg_assert_same($html, pg_offcanvas_responsive_inject($html), $html);
	}
}

// The canvas draws it as the page does, at the same five widths.
function test_offcanvas_responsive_canvas_twin()
{
	$css = _test_canvas_controls_iframe_css();
	if ($css === null) {
		return;
	}
	pg_assert_contains(pg_offcanvas_responsive_css(), implode("\n", $css), 'the canvas holds the page\'s rules');
	pg_assert_contains('_SD_OFFCANVAS_RESP.pattern.test(html)', _test_canvas_controls_js(), 'the Preview takes them too');
}
