<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form field filled into a link's address by
 * pg_sw_apply_tokens() (includes/fn/widgets.php): a submitted value whose
 * scheme can run script (javascript:, vbscript:, data:) never becomes the
 * address; a web address, a mail address and a relative path still do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _href_scheme_fill($template, $value)
{
	if (!defined('DATE_FORMAT')) define('DATE_FORMAT', 'day_month');
	if (!defined('TIME_FORMAT')) define('TIME_FORMAT', 'twenty_four_hours');
	$custom = array('website' => array('data' => $value, 'type' => 'text box', 'wysiwyg' => 0));
	return pg_sw_apply_tokens($template, array(), $custom);
}

function test_widget_href_scheme_script_is_not_linked()
{
	$tpl = '<a href="^^website^^" target="_blank">^^website^^</a>';
	pg_assert_same('<a href="#" target="_blank">javascript:alert(document.cookie)</a>',
		_href_scheme_fill($tpl, 'javascript:alert(document.cookie)'), 'javascript: is not the address, the text stays');
	pg_assert_same('<a href="#" target="_blank">JavaScript:x</a>', _href_scheme_fill($tpl, 'JavaScript:x'), 'any case');
	pg_assert_same('<a href="#">', _href_scheme_fill('<a href="^^website^^">', " java\tscript:x"), 'a tab inside the scheme');
	pg_assert_same('<a href="#">', _href_scheme_fill('<a href="^^website^^">', 'vbscript:x'), 'vbscript:');
	pg_assert_same('<a href="#">', _href_scheme_fill('<a href="^^website^^">', 'data:text/html,<b>x</b>'), 'data:');
	pg_assert_same("<a href='#'>", _href_scheme_fill("<a href='^^website^^'>", 'javascript:x'), 'single quotes');
	pg_assert_same('<form action="#">', _href_scheme_fill('<form action="^^website^^">', 'javascript:x'), 'a form action');
}

function test_widget_href_scheme_web_address_is_linked()
{
	pg_assert_same('<a href="https://example.com/a?b=1&amp;c=2">', _href_scheme_fill('<a href="^^website^^">', 'https://example.com/a?b=1&c=2'), 'https');
	pg_assert_same('<a href="http://example.com">', _href_scheme_fill('<a href="^^website^^">', 'http://example.com'), 'http');
	pg_assert_same('<a href="mailto:a@example.com">', _href_scheme_fill('<a href="^^website^^">', 'mailto:a@example.com'), 'mailto');
	pg_assert_same('<a href="tel:+905551112233">', _href_scheme_fill('<a href="^^website^^">', 'tel:+905551112233'), 'tel');
	pg_assert_same('<a href="/files/a.pdf">', _href_scheme_fill('<a href="^^website^^">', '/files/a.pdf'), 'a path');
	pg_assert_same('<a href="example.com">', _href_scheme_fill('<a href="^^website^^">', 'example.com'), 'no scheme');
	pg_assert_same('<a href="/x/javascript:y">', _href_scheme_fill('<a href="/x/^^website^^">', 'javascript:y'), 'inside an address the page wrote');
	pg_assert_same('<p>javascript:x</p>', _href_scheme_fill('<p>^^website^^</p>', 'javascript:x'), 'text is text');
}

function test_widget_href_scheme_inline_picture_in_img_src()
{
	$svg = "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg'><path d='M0 0h1'/></svg>";
	$out = _href_scheme_fill('<img src="^^website^^" alt="">', $svg);
	pg_assert_contains('<img src="data:image/svg+xml;utf8,', $out, 'an inline SVG icon stays the picture');
	pg_assert_same('<img class="ikon" loading="lazy" src="data:image/png;base64,iVBORw0KGgo=">',
		_href_scheme_fill('<img class="ikon" loading="lazy" src="^^website^^">', 'data:image/png;base64,iVBORw0KGgo='), 'a PNG after other attributes');
	pg_assert_same('<IMG SRC="data:image/webp;base64,UklGR">', _href_scheme_fill('<IMG SRC="^^website^^">', 'data:image/webp;base64,UklGR'), 'any case');
	pg_assert_same('<img src="#">', _href_scheme_fill('<img src="^^website^^">', 'data:text/html,<b>x</b>'), 'not a picture');
	pg_assert_same('<img src="#">', _href_scheme_fill('<img src="^^website^^">', 'javascript:x'), 'javascript: still not');
	pg_assert_same('<img data-src="#">', _href_scheme_fill('<img data-src="^^website^^">', 'data:image/png;base64,x'), 'only the src attribute');
	pg_assert_same('<a href="#">', _href_scheme_fill('<a href="^^website^^">', 'data:image/svg+xml,x'), 'a link never opens one');
	pg_assert_same('<iframe src="#">', _href_scheme_fill('<iframe src="^^website^^">', 'data:image/svg+xml,x'), 'a frame never shows one');
	pg_assert_same('<video poster="#"></video>', _href_scheme_fill('<video poster="^^website^^"></video>', 'data:image/png,x'), 'a player poster never');
	pg_assert_same('<form action="#">', _href_scheme_fill('<form action="^^website^^">', 'data:image/png,x'), 'a form never');
}

// A value the renderer finished ($extra: the value a URL filter took from
// the page address, an entity's value) is escaped already, yet a visitor
// wrote it: it opens an address only when its scheme runs no script. The
// renderer's own addresses (a page address, '#') stay.
function test_widget_href_scheme_finished_value()
{
	$fill = function ($tpl, $value) {
		return pg_sw_apply_tokens($tpl, array(), array(), array('__filter_value' => pg_sw_filter_value_html($value)));
	};
	pg_assert_same('<a href="#">javascript:alert(1)</a>', $fill('<a href="^^__filter_value^^">^^__filter_value^^</a>', 'javascript:alert(1)'), 'a URL filter value');
	pg_assert_same('<a href="#">', $fill('<a href="^^__filter_value^^%%upper%%">', ' JavaScript:x'), 'with a filter');
	pg_assert_same('<a href="/blog?r=a&amp;b">', $fill('<a href="^^__filter_value^^">', '/blog?r=a&b'), 'a path stays');
	pg_assert_same('<img src="data:image/png;base64,AAAA">', $fill('<img src="^^__filter_value^^">', 'data:image/png;base64,AAAA'), 'a picture keeps an inline image');
}
