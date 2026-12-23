<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_mail_page_absolute_links() (includes/fn/mail.php), shared by
 * campaign profile pages, every page-body mail and a flow's e-mail box: an
 * address that names its scheme or host, or is a mail-merge field, stays
 * whole, quoted or not and with a space before it, and so does an #anchor; a
 * relative one gets the site, with its folder when it stands in one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_mail_page_absolute_links_body($inner, $base = '/')
{
	$out = pg_mail_page_absolute_links('<html><head></head><body>' . $inner . '</body></html>', 'https://site.test', $base);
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

// href, src and background attributes: whole addresses and an #anchor stay,
// relative ones and a ?query get the site.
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
		'<a href="#top">' => '<a href="#top">',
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

// A site in a subfolder: a name is below the folder, a path from the root
// and "../x" are below the host, in links, pictures and backgrounds alike.
function test_mail_page_absolute_links_site_in_folder()
{
	$forms = array('<a href="%s">', '<img src=\'%s\'>', '<td background="%s">', '<td style="background-image:url(\'%s\')">', '<td style="background-image: url(%s)">');
	$cases = array(
		'shop' => 'https://site.test/magaza/shop',
		'./logo-x.png' => 'https://site.test/magaza/logo-x.png',
		'?page=2' => 'https://site.test/magaza/?page=2',
		'/magaza/shop' => 'https://site.test/magaza/shop',
		'/other/a.png' => 'https://site.test/other/a.png',
		'../other' => 'https://site.test/other',
	);

	foreach (array('tel:+905551112233', 'sms:123', 'whatsapp:send', 'cid:logo', 'data:image/png;base64,AAA', '//cdn.e.com/x', 'https://e.com/x', '#top', '^^url^^') as $whole) {
		$cases[$whole] = $whole;
	}

	foreach ($forms as $form) {
		foreach ($cases as $in => $want) {
			pg_assert_same(sprintf($form, $want), pg_test_mail_page_absolute_links_body(sprintf($form, $in), '/magaza/'), sprintf($form, $in));
		}
	}

	pg_assert_same('<html><head>' . "\n" . '<base href="https://site.test/magaza/" /></head></html>', pg_mail_page_absolute_links('<html><head></head></html>', 'https://site.test', '/magaza/'), 'the base tag');
	pg_assert_same('<html><head>' . "\n" . '<base href="https://site.test/a/$1/" /></head><a href="https://site.test/a/$1/x">', pg_mail_page_absolute_links('<html><head></head><a href="x">', 'https://site.test', '/a/$1'), 'a folder two deep, with a dollar sign');
	pg_assert_same('<html><head>' . "\n" . '<base href="https://site.test/" /></head></html>', pg_mail_page_absolute_links('<html><head></head></html>', 'https://site.test', '/'), 'the base tag at the root');
}

// Every mail that is made from a page goes through the one function; none
// keeps a rule of its own.
function test_mail_page_absolute_links_one_rule()
{
	foreach (array('forms.php', 'order_completion.php', 'email_campaign_create.php') as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);

		pg_assert_true(strpos($code, 'pg_mail_page_absolute_links(') !== false, $file . ' uses the shared rule');
		pg_assert_true(strpos($code, '<base href=') === false, $file . ' writes no base tag of its own');
	}
}
