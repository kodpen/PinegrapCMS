<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Overline choice of the editor's Decoration list: Bootstrap
 * 5.3 has no rule for its class, so the page, the canvas and the Preview
 * bring one (pg_overline_text_inject(), _SD_OVERLINE).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/overline_text.php';
require_once __DIR__ . '/designer_canvas_controls_test.php';

// A page with such a text gets the rule once, after the framework.
function test_overline_page_gets_the_rule_once()
{
	$page = '<html><head><link rel="stylesheet" href="b.css"></head><body><p class="lead text-decoration-overline">x</p></body></html>';
	$out = pg_overline_text_inject($page);
	pg_assert_contains('.text-decoration-overline{text-decoration-line:overline', $out, 'the line is drawn');
	pg_assert_true(strpos($out, 'b.css') < strpos($out, 'pg-overline-css'), 'after the framework');
	pg_assert_same($out, pg_overline_text_inject($out), 'once');
}

// A page without one is left as it is, whatever its text says.
function test_overline_other_pages_are_left()
{
	foreach (array(
		'<p class="text-decoration-underline">x</p>',
		'<p class="my-text-decoration-overline text-decoration-overline-2">x</p>',
		'<p>text-decoration-overline</p>',
	) as $html) {
		pg_assert_same($html, pg_overline_text_inject($html), $html);
	}
}

// The visitor's page asks for it, not an e-mail.
function test_overline_page_builder_asks()
{
	$php = file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains("if (!\$email && strpos(\$content, 'text-decoration-overline') !== false)", $php, 'the page builder');
}

// The canvas and the Preview draw it as the page does.
function test_overline_canvas_twin()
{
	$css = _test_canvas_controls_iframe_css();
	if ($css === null) {
		return;
	}
	pg_assert_contains(pg_overline_text_css(), implode("\n", $css), 'the canvas holds the rule');
	pg_assert_contains('_SD_OVERLINE.pattern.test(html)', _test_canvas_controls_js(), 'the Preview takes it too');
}
