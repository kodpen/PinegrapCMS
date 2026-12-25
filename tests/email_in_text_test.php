<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail addresses in the texts a page takes from its content
 * into its head and its feed (includes/fn/email_in_text.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/email_in_text.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_in_text.php');
}

// The address leaves an ellipsis, in any language and writing direction.
function test_email_in_text_reads_well_without_the_address()
{
	$cases = array(
		'Write to info@firm.com for a quote' => 'Write to … for a quote',
		'Questions? Mail us at sales@firm.co.uk.' => 'Questions? Mail us at …',
		'Custom sizes (info@firm.com) on request' => 'Custom sizes on request',
		'Made by Jane Doe <jane.doe+shop@firm.com>' => 'Made by Jane Doe',
		'Call us [ info@firm.com ], or visit.' => 'Call us, or visit.',
		'Ask (e-mail: info@firm.com) first' => 'Ask (e-mail: …) first',
		'Mail a@firm.com, b@firm.com / c@firm.com today' => 'Mail … today',
		'Mail "info@firm.com" today' => 'Mail … today',
		'Mail "john doe"@firm.com today' => 'Mail … today',
		'mailto:info@firm.com?subject=Quote now' => '… now',
		'Schreiben Sie an büro@müller-möbel.de, wir antworten.' => 'Schreiben Sie an …, wir antworten.',
		'راسلنا على info@firm.com للحصول على عرض' => 'راسلنا على … للحصول على عرض',
		"اطلب عرضا (\u{200E}info@firm.com\u{200E}) اليوم" => 'اطلب عرضا اليوم',
		'如需报价请联系info@firm.cn获取报价。' => '如需报价请联系…获取报价。',
		'Пишите на почта@фирма.рф сегодня' => 'Пишите на … сегодня',
		'Server admin@[192.168.0.1] down' => 'Server … down',
		'See https://x.com/?to=info@firm.com now' => 'See https://x.com/?to=… now',
		'The author’s own… info@firm.com' => 'The author’s own… …',
		'A long text ends in the middle of info@fir…' => 'A long text ends in the middle of …',
	);

	foreach ($cases as $text => $expected) {
		pg_assert_same($expected, pg_text_without_email($text), $text);
	}
}

// What is no address stays byte for byte, odd spaces and brackets included.
function test_email_in_text_leaves_other_texts_alone()
{
	$texts = array(
		'',
		'Write to  us () … .',
		'info (at) firm.com',
		'Follow @firm.shop and @jane@social.example',
		'https://www.instagram.com/@firm.shop and medium.com/@jane.doe',
		'https://unpkg.com/lib@next.js/a, https://maps.example/@41.01,28.97,15z',
		'bootstrap@5.3.8 for root@localhost at 5 @ 3.50',
		'full width info＠firm.com',
		"broken \xC3 @ byte",
	);

	foreach ($texts as $text) {
		pg_assert_same($text, pg_text_without_email($text), $text);
	}
}

// Nothing but an address: empty, or the ellipsis where a name is needed. A
// broken byte does not let the address through.
function test_email_in_text_edges()
{
	pg_assert_same('', pg_text_without_email(' info@firm.com '));
	pg_assert_same('…', pg_name_without_email('info@firm.com'));
	pg_assert_same('', pg_name_without_email(''));
	pg_assert_same(false, strpos(pg_text_without_email("broken \xC3 info@firm.com"), 'info@'));

	// Long runs that almost match stay quick and lose nothing.
	$long = str_repeat('1.', 20000) . '@' . str_repeat('1.', 20000);
	$start = microtime(true);
	pg_assert_same($long, pg_text_without_email($long));
	pg_assert_same($long, pg_text_without_email($long));
	pg_assert_true((microtime(true) - $start) < 2, 'no runaway pattern');
}

// Protection keeps every word of a long text.
function test_email_in_text_long_texts()
{
	$words = str_repeat('oak table ', 6000);
	$row = str_repeat('info@firm.com, ', 6000);
	$gap = str_repeat(' ', 40000);
	$labels = str_repeat('1.', 20000);

	pg_assert_same($words . '… ' . trim($words), pg_text_without_email($words . 'info@firm.com ' . trim($words)));
	pg_assert_same('Write to … now', pg_text_without_email('Write to ' . $row . 'a@b.com now'));
	pg_assert_same('a' . $gap . 'b … c', pg_text_without_email('a' . $gap . 'b info@firm.com c'));
	pg_assert_same('…' . $gap . 'c', pg_text_without_email('info@firm.com' . $gap . 'c'));
	pg_assert_same($labels . ' …', pg_text_without_email($labels . ' info@firm.com'));
	pg_assert_same('Ask … now', pg_text_without_email('Ask jo@a.b.c.d.e.f.g.example.co.uk now'));

	$links = pg_html_without_email(str_repeat('<a href="mailto:info@firm.com">us ', 3000) . 'end');
	pg_assert_same(false, strpos($links, 'info@'));
	pg_assert_true(strpos($links, 'end') !== false, 'the text after the links stays');

	pg_assert_same('Ask … now', pg_html_without_email('Ask <a href="mailto:info@firm.com">info</a>@firm.com now'));

	pg_assert_same('5 < 6 <us', pg_html_without_email('5 < 6 <<a href="mailto:info@firm.com">us</a>'));

	$full = '<p>' . str_repeat('oak table ', 150000) . '</p>';
	$item = '<item><title>Oak</title><content:encoded><![CDATA[' . $full . '<p>Ask <a href="mailto:a@b.com">a@b.com</a></p>]]></content:encoded></item>';
	$out = pg_feed_items_without_email($item . '<item><title>b@c.com</title></item>', true);
	pg_assert_same(str_replace('<a href="mailto:a@b.com">a@b.com</a>', '…', $item) . '<item><title>…</title></item>', $out);
}

// The plain walk beside the pattern.
function test_email_in_text_plain_walk()
{
	pg_assert_same("Write to \u{FDD0} or \u{FDD0} (\u{FDD0}) for a quote", pg_text_email_words_marked('Write to info@firm.com or mailto:a@b.com (c@d.com) for a quote', "\u{FDD0}"));
	pg_assert_same('No address', pg_text_email_words_marked('No address', "\u{FDD0}"));

	$limit = ini_get('pcre.backtrack_limit');
	$jit = ini_get('pcre.jit');
	ini_set('pcre.jit', '0');

	try {
		foreach (array('1', '5', '20', '100', '1000') as $low) {
			ini_set('pcre.backtrack_limit', $low);
			$text = pg_text_without_email('راسلنا على sales@firm.com (jo@firm.com) الآن');
			$html = pg_html_without_email('<p>Ask <a href="mailto:a@b.com">a@b.com</a> or c@d.com today</p>');
			$feed = pg_feed_items_without_email('<item><title>Ask a@b.com today</title><content:encoded><![CDATA[<p>c@d.com today</p>]]></content:encoded></item>', true);
			ini_set('pcre.backtrack_limit', $limit);

			foreach (array($text, $html, $feed) as $out) {
				pg_assert_same(false, strpos($out, '@'), 'no address at a limit of ' . $low);
			}

			pg_assert_true((strpos($text, 'راسلنا') !== false) && (strpos($text, 'الآن') !== false), 'the text stays at a limit of ' . $low);
			pg_assert_true((strpos($html, 'today') !== false) && (strpos($feed, 'today') !== false), 'the HTML stays at a limit of ' . $low);
		}
	} finally {
		ini_set('pcre.backtrack_limit', $limit);
		ini_set('pcre.jit', $jit);
	}
}

// The body's rule: on unless switched off, never in an e-mail or the editor.
function test_email_in_text_protection_rule()
{
	$on = !defined('EMAIL_PROTECTION') || EMAIL_PROTECTION;
	pg_assert_same($on, pg_email_protection_on(false, 'preview'));
	pg_assert_same(false, pg_email_protection_on(true, 'preview'));
	pg_assert_same(false, pg_email_protection_on(false, 'edit'));

	$code = pg_test_function_source('pg_email_protection_on');
	$off = "define('EMAIL_PROTECTION', false); " . $code . " echo pg_email_protection_on(false, 'preview') ? 'on' : 'off';";
	pg_assert_same('off', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($off))));
}

// A product block: name, description and questions; addresses given on
// purpose, links and the typed meta description stay.
function test_email_in_text_jsonld()
{
	$block = array(
		'@context' => 'https://schema.org/',
		'@type' => 'Product',
		'name' => 'info@firm.com',
		'description' => 'Oak table. Write to info@firm.com for a quote',
		'email' => 'info@firm.com',
		'url' => 'https://firm.com/a@b.com',
		'position' => 1,
		'contactPoint' => array('email' => 'help@firm.com'),
		'organizer' => array('@type' => 'Organization', 'email' => 'fair@firm.com'),
		'subjectOf' => array(array('@type' => 'Question', 'text' => 'Is a@b.com yours?')),
	);

	pg_assert_same($block, pg_jsonld_without_email($block, false));
	pg_assert_same(null, pg_jsonld_without_email(null, true));

	$out = pg_jsonld_without_email($block, true);
	pg_assert_same(array(
		'name' => '…',
		'description' => 'Oak table. Write to … for a quote',
		'subjectOf' => array(array('@type' => 'Question', 'text' => 'Is … yours?')),
	) + $block, array_replace(array('name' => '', 'description' => '', 'subjectOf' => ''), $out));

	$typed = pg_jsonld_without_email($block, true, array($block['description']));
	pg_assert_same($block['description'], $typed['description']);
	pg_assert_same('…', $typed['name']);
}

function test_email_in_text_head_text()
{
	pg_assert_same('Write to a@b.com now', pg_head_text_without_email('Write to a@b.com now', false));
	pg_assert_same('Write to … now', pg_head_text_without_email('Write to a@b.com now', true));
	pg_assert_same(' as  it is ', pg_head_text_without_email(' as  it is ', true));
}

// A mail link leaves its words; other markup and links stay.
function test_email_in_text_html_and_feed()
{
	pg_assert_same('<p>Write <b>to us</b> or … &amp; <a href="/x@y.com">see</a></p>',
		pg_html_without_email('<p>Write <a class="m" href="mailto:info@firm.com"><b>to us</b></a> or <a href=\'mailto:a@b.com\'>a@b.com</a> &amp; <a href="/x@y.com">see</a></p>'));
	pg_assert_same('<img alt="Card of …" src="/a@b.com.jpg"> ok', pg_html_without_email('<img alt="Card of a@b.com" src="/a@b.com.jpg"> ok'));
	pg_assert_same('<p>a &quot;b&quot; @ c</p>', pg_html_without_email('<p>a &quot;b&quot; @ c</p>'));

	$item = '<item><title>a@b.com</title><link>https://firm.com/a@b.com</link><description>Tom &amp; Jo: a@b.com, today</description>'
		. '<content:encoded><![CDATA[<p>Mail a@b.com now</p>]]></content:encoded></item>';
	pg_assert_same($item, pg_feed_items_without_email($item, false));
	pg_assert_same('<item><title>…</title><link>https://firm.com/a@b.com</link><description>Tom &amp; Jo: …, today</description>'
		. '<content:encoded><![CDATA[<p>Mail … now</p>]]></content:encoded></item>', pg_feed_items_without_email($item, true));
}

// Every structured data block of the page made from its content goes through
// the rule; the site's own blocks and the custom ones do not.
function test_email_in_text_page_wiring()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	preg_match_all('~pg_jsonld_script_json\((\w*\$?\w+)~', $source, $m);
	$open = array_values(array_diff($m[1], array('pg_jsonld_without_email')));
	sort($open);
	// Already without addresses where they are printed: the product block and
	// its breadcrumb, the record's and the site's own blocks.
	pg_assert_same(array('$_pg_sw_breadcrumb', '$_pg_sw_jsonld', '$jsonld', '$jsonld', '$jsonld_breadcrumb',
		'pg_build_blogposting_jsonld', 'pg_build_breadcrumb_jsonld', 'pg_build_organization_jsonld', 'pg_build_website_jsonld'), $open);

	foreach (array(
		'$_pg_sw_jsonld = pg_jsonld_without_email($_pg_sw_jsonld, $pg_hide_email,',
		'$jsonld = pg_jsonld_without_email($jsonld, $pg_hide_email);',
		'$jsonld = pg_jsonld_without_email($jsonld, $pg_hide_email,',
		'$jsonld = pg_jsonld_without_email($group_jsonld, $pg_hide_email);',
		'pg_search_sections_jsonld_json(pg_jsonld_without_email(',
		'$combined_title = pg_head_text_without_email(',
		'$pg_record_description = pg_head_text_without_email(',
		'$pg_sw_item_title = pg_head_text_without_email(',
		'$pg_sw_item_description = pg_head_text_without_email(',
		'if ($pg_hide_email) {',
	) as $code) {
		pg_assert_contains($code, $source);
	}

	$feed = file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_contains("if (\$output_google_declaration === '')", $feed, 'product feeds stay');
	pg_assert_contains('pg_feed_items_without_email($output_rss_items, pg_email_protection_on(', $feed);
}
