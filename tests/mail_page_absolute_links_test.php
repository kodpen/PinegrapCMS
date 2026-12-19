<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_mail_page_absolute_links() (includes/fn/mail.php), shared by
 * campaign profile pages, every page-body mail and a flow's e-mail box: an
 * address that names its scheme or host, or is a mail-merge field, stays
 * whole, quoted or not and with a space before it; a relative one gets the
 * site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_mail_page_absolute_links_body($inner)
{
	$out = pg_mail_page_absolute_links('<html><head></head><body>' . $inner . '</body></html>', 'https://site.test');
	$start = strpos($out, '<body>') + 6;

	return substr($out, $start, strrpos($out, '</body>') - $start);
}

// A CSS url() keeps a whole address with double, single or no quotes.
function test_mail_page_absolute_links_css_url_whole()
{
	foreach (array('//cdn.e.com/a.png', 'https://e.com/a.png', 'HTTPS://e.com/a.png', 'data:image/png;base64,AAA', 'cid:logo', '^^picture^^') as $address) {
		foreach (array('', '"', '\'') as $quote) {
			$css = '<td style="background-image:url(' . $quote . $address . $quote . ')"></td>';
			$css = ($quote === '"') ? str_replace('style="', 'style=\'', str_replace(')"', ')\'', $css)) : $css;

			pg_assert_same($css, pg_test_mail_page_absolute_links_body($css), 'url(' . $quote . $address . $quote . ')');
		}
	}

	pg_assert_same('<div style="background-image: url( \'//cdn.e.com/a.png\' )"></div>', pg_test_mail_page_absolute_links_body('<div style="background-image: url( \'//cdn.e.com/a.png\' )"></div>'), 'spaces inside url()');
}

// A relative CSS url() gets the site, quoted or not, its quote kept.
function test_mail_page_absolute_links_css_url_relative()
{
	pg_assert_same('<td style="background-image:url(https://site.test/img/a.png)"></td>', pg_test_mail_page_absolute_links_body('<td style="background-image:url(img/a.png)"></td>'));
	pg_assert_same('<td style="background-image:url(\'https://site.test/img/a.png\')"></td>', pg_test_mail_page_absolute_links_body('<td style="background-image:url(\'/img/a.png\')"></td>'));
	pg_assert_same('<td style=\'background-image:url("https://site.test/img/a.png")\'></td>', pg_test_mail_page_absolute_links_body('<td style=\'background-image:url("./img/a.png")\'></td>'));
}

// href, src and background attributes: whole addresses stay, relative ones,
// an #anchor and a ?query get the site.
function test_mail_page_absolute_links_attributes()
{
	$cases = array(
		'<a href="https://e.com/x">' => '<a href="https://e.com/x">',
		'<a href=\'HTTP://e.com/x\'>' => '<a href=\'HTTP://e.com/x\'>',
		'<a href="Mailto:a@e.com">' => '<a href="Mailto:a@e.com">',
		'<a href="javascript:void(0)">' => '<a href="javascript:void(0)">',
		'<a href="//cdn.e.com/x">' => '<a href="//cdn.e.com/x">',
		'<a href="^^url^^">' => '<a href="^^url^^">',
		'<a href="shop/item">' => '<a href="https://site.test/shop/item">',
		'<a href="../shop">' => '<a href="https://site.test/shop">',
		'<a href="#top">' => '<a href="https://site.test/#top">',
		'<a href="?page=2">' => '<a href="https://site.test/?page=2">',
		'<img src="https://e.com/a.png">' => '<img src="https://e.com/a.png">',
		'<img src=\'files/a.png\'>' => '<img src=\'https://site.test/files/a.png\'>',
		'<td background="//cdn.e.com/b.png">' => '<td background="//cdn.e.com/b.png">',
		'<td background=\'files/b.png\'>' => '<td background=\'https://site.test/files/b.png\'>',
	);

	foreach ($cases as $in => $want) {
		pg_assert_same($want, pg_test_mail_page_absolute_links_body($in), $in);
	}
}

// A space before a whole address keeps it whole; before a relative one, the
// site still goes in.
function test_mail_page_absolute_links_space_before_address()
{
	pg_assert_same('<a href=" https://e.com">', pg_test_mail_page_absolute_links_body('<a href=" https://e.com">'));
	pg_assert_same('<img src="  //cdn.e.com/a.png">', pg_test_mail_page_absolute_links_body('<img src="  //cdn.e.com/a.png">'));
	pg_assert_same('<td background=" data:image/gif;base64,R0">', pg_test_mail_page_absolute_links_body('<td background=" data:image/gif;base64,R0">'));
	pg_assert_same('<a href=" https://site.test/shop">', pg_test_mail_page_absolute_links_body('<a href=" shop">'));
}

// A page with a base tag of its own is left as it is.
function test_mail_page_absolute_links_own_base()
{
	$page = '<html><head><base href="https://other.test/"></head><body><a href="x">x</a></body></html>';

	pg_assert_same($page, pg_mail_page_absolute_links($page, 'https://site.test'));
}
