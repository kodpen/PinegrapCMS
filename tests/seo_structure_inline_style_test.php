<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Heavy use of inline style attributes" (seo_structure.php): the marks
 * Pinegrap itself writes into a finished page's style attributes
 * (pg_style_own_marks(), includes/fn/image.php) are no inline style.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');
require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');

// The number the rule reports for $html, '' without the finding.
function _test_inline_style_count($html)
{
	$findings = pg_seo_analyze_html($html, 'fragment');

	return isset($findings['inline_style_heavy']) ? $findings['inline_style_heavy']['detail'] : '';
}

function test_style_own_marks_alone_are_no_inline_style()
{
	foreach (array(
		'--pg-ratio:1200/800;--pg-size:1200px 800px',
		'--pg-size:1200px 800px;--pg-ratio:1200/800;',
		' --pg-ratio : 3/2 ; ; ',
		'--pg-ratio:3/2;--pg-size:min(100vw,1200px) calc(min(100vw,1200px)*800/1200)',
		'--pg-carousel-active-border:#0d6efd',
	) as $style) {
		pg_assert_true(pg_style_only_own_marks($style), $style);
	}

	foreach (array(
		'', ' ; ', 'color:red', '--pg-ratio:3/2;color:red', 'width:50%;--pg-size:1px 1px', '--pg-ratio-x:1', '--brand:red', 'x--pg-ratio:3/2',
	) as $style) {
		pg_assert_false(pg_style_only_own_marks($style), 'not a mark alone: ' . $style);
	}
}

function test_inline_style_heavy_leaves_out_the_pages_own_marks()
{
	$page = '';
	for ($i = 0; $i < 30; $i++) {
		$page .= '<img src="/p.jpg" alt="A">';
	}
	$placed = pg_img_place_html('<html><head></head><body>' . $page . '</body></html>', function () {
		return array(1200, 800);
	});
	pg_assert_same(30, substr_count($placed, '--pg-ratio:1200/800'), 'the page carries the marks');
	pg_assert_same('', _test_inline_style_count($placed), 'thirty pictures and no typed style');

	$typed = str_repeat('<p style="color:red">a</p>', 20);
	pg_assert_same('', _test_inline_style_count($typed . $placed), 'twenty typed ones stay under the limit');
	pg_assert_same('21', _test_inline_style_count($typed . '<p style="color:red">a</p>' . $placed), 'only the typed ones are counted');
	pg_assert_same('21', _test_inline_style_count($typed . '<img src="/p.jpg" alt="A" style="--pg-ratio:3/2;width:50%">'), 'a mark beside a typed rule is counted');
}

// A mark written under a new name on a site page is added to the list.
function test_style_own_marks_name_what_the_writers_write()
{
	$style = pg_img_place_style(pg_img_tag_attrs('<img src="/p.jpg">'), function () {
		return array(1200, 800);
	});
	pg_assert_true(pg_style_only_own_marks($style), 'the picture pass: ' . $style);

	$designer = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	preg_match_all('/style="(--pg-[a-z-]+):/', $designer, $matches);
	pg_assert_true($matches[1] !== array(), 'the carousel is found');
	pg_assert_same(array(), array_values(array_diff($matches[1], pg_style_own_marks())), 'the designer\'s components');
}
