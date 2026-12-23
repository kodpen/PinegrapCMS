<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for convert_html_to_text() (includes/fn/mail.php), which writes the
 * plain-text part of an HTML e-mail: h1-h3, bold and table headings in
 * capitals, h4-h6 in title case, a link followed by its address. The case
 * changes are callbacks of the function itself, so calling it declares no
 * named function and a second call gives the same text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_mail_html_to_text_big_headings_in_capitals()
{
	pg_assert_same("\n\nORDER RECEIVED\nThank you", convert_html_to_text('<h1>Order received</h1><p>Thank you</p>'), 'h1');
	pg_assert_same("\n\nÇOK GÜZEL\nTHIRD\n\n", convert_html_to_text('<h2 class="x">çok güzel</h2><h3>third</h3>'), 'h2 and h3, multibyte letters too');
}

function test_mail_html_to_text_small_headings_in_title_case()
{
	pg_assert_same("\n\nShipping Address\n\nMain street", convert_html_to_text('<h4>shipping address</h4>Main street'), 'h4');
	pg_assert_same("\n\nKüçük Başlık\n\n", convert_html_to_text('<h6 id="y">küçük başlık</h6>'), 'h6 with attributes');
}

function test_mail_html_to_text_bold_in_capitals()
{
	pg_assert_same("\n\nTotal: TEN LIRA and ŞOFÖR", convert_html_to_text('<p>Total: <b>ten lira</b> and <strong>şoför</strong></p>'));
}

function test_mail_html_to_text_table_headings_in_capitals()
{
	pg_assert_same(
		"\n\t\tÜRÜN\n\t\tQTY\n\t\tPen\n\t\t2\n",
		convert_html_to_text('<table><tr><th>ürün</th><th>qty</th></tr><tr><td>Pen</td><td>2</td></tr></table>'));
}

function test_mail_html_to_text_links_and_entities()
{
	pg_assert_same(
		"\n\nSee our site (https://example.com/x) & more text",
		convert_html_to_text('<p>See <a href="https://example.com/x">our site</a> &amp; more&nbsp;text</p>'));
}

// A campaign or a queue run converts many messages in one request.
function test_mail_html_to_text_repeat_call_declares_no_function()
{
	$html = '<h1>a</h1><h5>b c</h5><b>d</b><strong>e</strong><table><tr><th>f</th></tr></table>';
	$first = convert_html_to_text($html);

	pg_assert_same($first, convert_html_to_text($html), 'same text on the second call');

	foreach (array('heading_big', 'heading_small', 'bold', 'strong', 'table_heading') as $name) {
		pg_assert_false(function_exists('convert_html_to_text_' . $name . '_callback'), $name);
	}
}

// The case changes reach the text only: a link inside bold or a heading keeps
// its address as written, since a path or a signed query is case-sensitive.
function test_mail_html_to_text_capitals_keep_link_addresses()
{
	pg_assert_same(
		"\n\nGO (https://example.com/Track?t=aB)",
		convert_html_to_text('<p><strong><a href="https://example.com/Track?t=aB">go</a></strong></p>'),
		'bold link');
	pg_assert_same(
		"\n\nSEE (https://example.com/Page)\n\n",
		convert_html_to_text('<h2><a href="https://example.com/Page">see</a></h2>'),
		'heading link');
}

// <b> and <i> are those tags alone: <body>, <blockquote>, <img> and
// <iframe> start with the same letters.
function test_mail_html_to_text_b_and_i_are_whole_tag_names()
{
	pg_assert_same(
		"Hello there, your order is READY",
		convert_html_to_text('<body style="margin:0">Hello there, your order is <b>ready</b></body>'),
		'body before a bold word');
	pg_assert_same(
		"\n\nHi _there_",
		convert_html_to_text('<p><img src="a.png" alt="">Hi <i>there</i></p>'),
		'image before an italic word');
}

// Entities outside the fixed list are decoded after the tags are stripped,
// not left raw in the plain-text part; one PHP does not know is dropped.
function test_mail_html_to_text_decodes_other_entities()
{
	pg_assert_same('a…b ’ … €', convert_html_to_text('a&hellip;b &rsquo; &#8230; &euro;'), 'named and numeric entities');
	pg_assert_same("a\nb c & d", convert_html_to_text('a<br>b&nbsp;c &amp; d'), 'line break, no-break space and ampersand as before');
	pg_assert_same('x y', convert_html_to_text('x &nosuchentity;y'), 'an unknown entity is dropped');
	pg_assert_same('x <b> y', convert_html_to_text('x &#60;b&#62; y'), 'an escaped tag outside the fixed list stays as text');
}

// Text the sender typed with angle brackets is no tag: it is decoded once,
// after the tags are gone.
function test_mail_html_to_text_keeps_escaped_angle_brackets()
{
	$name = 'Ali\'s "Çay & Kahve" <Şişli> 100%';

	pg_assert_same("\n\n" . $name, convert_html_to_text('<p>' . htmlspecialchars($name, ENT_QUOTES) . '</p>'), 'a name');
	pg_assert_same("Cable <5 m, red\nnext", convert_html_to_text('Cable &lt;5 m, red<br><b></b>next'), 'a lone bracket keeps what follows it');
	pg_assert_same('&copy; &lt; &nosuch; a&b;', convert_html_to_text('&amp;copy; &#38;lt; &amp;nosuch; a&amp;b;'), 'an entity typed as text is text');
	pg_assert_same('go (https://e.com/?a=1&b=2)', convert_html_to_text('<a href="https://e.com/?a=1&amp;b=2">go</a>'), 'a link\'s address');
}

// A button's address stays whatever stands before its href: a receipt's
// download button reads class="btn" first.
function test_mail_html_to_text_link_address_after_other_attributes()
{
	pg_assert_contains('Download (https://x.test/A.pdf?s=1)', convert_html_to_text('<a class="btn" href="https://x.test/A.pdf?s=1" target="_blank">Download</a>'));
	pg_assert_contains("Get it (https://x.test/a)", convert_html_to_text("<a target='_blank' href='https://x.test/a'>Get it</a>"));
	pg_assert_contains('Go (https://x.test/b)', convert_html_to_text('<a data-href="https://x.test/no" href="https://x.test/b">Go</a>'));
	pg_assert_same('Top', trim(convert_html_to_text('<a name="top">Top</a>')));
	pg_assert_same(false, strpos(convert_html_to_text('<abbr title="a">AB</abbr> <a class="btn" href="https://x.test/c">C</a>'), 'AB ('));
}
