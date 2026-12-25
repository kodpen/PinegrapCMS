<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for convert_html_to_text() (includes/fn/mail.php), which writes the
 * plain-text part of an HTML e-mail: bold text and headings with the letters
 * as written, a heading between empty lines, a link followed by its address.
 * Calling it declares no named function and a second call gives the same
 * text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A heading stands between empty lines, also when a paragraph follows it.
function test_mail_html_to_text_headings_keep_letters_and_empty_lines()
{
	pg_assert_same("\n\nOrder received\n\nThank you", convert_html_to_text('<h1>Order received</h1><p>Thank you</p>'), 'h1 before a paragraph');
	pg_assert_same("\n\nçok güzel\n\nthird\n\n", convert_html_to_text('<h2 class="x">çok güzel</h2><h3>third</h3>'), 'h2 and h3, multibyte letters too');
	pg_assert_same("\n\nshipping address\n\nMain street", convert_html_to_text('<h4>shipping address</h4>Main street'), 'h4');
	pg_assert_same("\n\nküçük başlık\n\n", convert_html_to_text('<h6 id="y">küçük başlık</h6>'), 'h6 with attributes');
	pg_assert_same("Before\n\nTitle\n\nAfter", convert_html_to_text("<div>Before</div>\n<h2>Title</h2>\n<div>After</div>"), 'between two blocks');
	pg_assert_same('ab', convert_html_to_text("a\x02b"), 'a control character in the text is no heading');
}

// A code in bold is the code: capitals made it another one, a Turkish i an I,
// and an entity with a small letter one that PHP does not know.
function test_mail_html_to_text_bold_keeps_its_letters()
{
	pg_assert_same("\n\nTotal: ten lira and şoför", convert_html_to_text('<p>Total: <b>ten lira</b> and <strong>şoför</strong></p>'));
	pg_assert_same('Code: abC12x, rt-9xYz', convert_html_to_text('Code: <strong>abC12x</strong>, <b style="color:#000">rt-9xYz</b>'), 'codes');
	pg_assert_same("\n\nabC12x\n\nabC-9x\n\n", convert_html_to_text('<h2>abC12x</h2><h5>abC-9x</h5>'), 'codes in headings');
	pg_assert_same('Tişört siparişi, teklifi', convert_html_to_text('<strong>Tişört siparişi</strong>, <b>teklifi</b>'), 'Turkish i');
	pg_assert_same('çay & kahve', convert_html_to_text('<b>&ccedil;ay &amp; kahve</b>'), 'entities');
}

function test_mail_html_to_text_table_headings_keep_their_letters()
{
	pg_assert_same(
		"\n\t\tÜrün\n\t\tQty\n\t\tPen\n\t\t2\n",
		convert_html_to_text('<table><tr><th>Ürün</th><th>Qty</th></tr><tr><td>Pen</td><td>2</td></tr></table>'));
	pg_assert_same(
		"\n\t\tÜrün\n\t\tPen\n",
		convert_html_to_text('<table><thead><tr><th>Ürün</th></tr></thead><tbody><tr><td>Pen</td></tr></tbody></table>'),
		'<thead> is no <th>');
	pg_assert_same(
		"\n\t\tINV-1\nDays: 41\n\t\t45.00\n",
		convert_html_to_text('<table><tr><td>INV-1<br>Days: 41</td><td>45.00</td></tr></table>'),
		'a cell with a line break ends its line too');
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

// A link inside bold or a heading keeps its address as written: a path or a
// signed query is case-sensitive.
function test_mail_html_to_text_link_inside_bold_or_heading()
{
	pg_assert_same(
		"\n\ngo (https://example.com/Track?t=aB)",
		convert_html_to_text('<p><strong><a href="https://example.com/Track?t=aB">go</a></strong></p>'),
		'bold link');
	pg_assert_same(
		"\n\nsee (https://example.com/Page)\n\n",
		convert_html_to_text('<h2><a href="https://example.com/Page">see</a></h2>'),
		'heading link');
}

// <b> and <i> are those tags alone: <body>, <blockquote>, <img> and
// <iframe> start with the same letters.
function test_mail_html_to_text_b_and_i_are_whole_tag_names()
{
	pg_assert_same(
		"Hello there, your order is ready",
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

// The other ways a link's tag is written, and what may stand inside it.
function test_mail_html_to_text_links_written_otherwise()
{
	$link = 'Renew Now (https://x.test/r?a=1&b=2)';

	foreach (array(
		'no quotes' => '<a class=btn href=https://x.test/r?a=1&amp;b=2>Renew Now</a>',
		'spaces around the sign' => '<a class="btn" href = "https://x.test/r?a=1&amp;b=2" >Renew Now</a>',
		'capitals and a line end' => "<A CLASS='btn'\n   HREF='https://x.test/r?a=1&amp;b=2'>Renew Now</A>",
		'a bracket in another value' => '<a title="more > less" href="https://x.test/r?a=1&amp;b=2">Renew Now</a>',
		'an address in another value' => '<a title=\'see href="https://x.test/no"\' href="https://x.test/r?a=1&amp;b=2">Renew Now</a>',
		'text on lines of its own' => "<a href=\"https://x.test/r?a=1&amp;b=2\">\n\t<strong>Renew</strong> Now\n</a>",
	) as $case => $html) {
		pg_assert_same($link, convert_html_to_text($html), $case);
	}

	pg_assert_same("Renew\nNow (https://x.test/r)", convert_html_to_text('<a href="https://x.test/r">Renew<br>Now</a>'), 'a line break inside');
	pg_assert_same("\n\nTitle\n\n(https://x.test/r)", convert_html_to_text('<a href="https://x.test/r"><h3>Title</h3></a>'), 'a heading inside');
	pg_assert_same('Top and Next (https://x.test/n)', convert_html_to_text('<a href="https://x.test/e"></a>Top and <a href="https://x.test/n">Next</a>'), 'an empty link takes nothing after it');
	pg_assert_same('Plain', convert_html_to_text('<a class="btn" data-href="https://x.test/no">Plain</a>'), 'no href');
}

// A block starts a line of its own: the receipt's member line stood glued to
// the product's name ("Monthly membershipMember ID"). Blocks inside each
// other, and one alone in a cell or a button, add no empty line.
function test_mail_html_to_text_a_block_is_a_line_of_its_own()
{
	pg_assert_same("Monthly membership\nMember ID: 5D6", convert_html_to_text('Monthly membership<div class="m">Member ID: <strong>5D6</strong></div>'), 'after a text');
	pg_assert_same("a\nb\nc", convert_html_to_text("<div><div>a</div>\n\t<div>b</div></div><div></div> c"), 'blocks inside each other');
	pg_assert_same("\n\t\tPen\n\t\t2\n", convert_html_to_text('<table><tr><td><div>Pen</div></td><td><div> 2 </div></td></tr></table>'), 'alone in a cell');
	pg_assert_same("Go (https://x.test/a)\nnext", convert_html_to_text('<a href="https://x.test/a"><div>Go</div></a><div>next</div>'), 'inside a button');
	pg_assert_same("a\nb", convert_html_to_text('<div>a</div><br><div>b</div>'), 'a line break beside it');
	pg_assert_same("ab", convert_html_to_text("a\x03b"), 'a control character in the text is no block');
}
