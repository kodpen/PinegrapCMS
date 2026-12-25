<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site kit a "Describe it" plan adds (includes/fn/site_plan.php):
 * which parts the plan's pages and brief bring by rule, who may open each
 * kit page, the plan page that stands for a kit page, the kit's addresses
 * unique against the plan's and the site's (#17154), and the plan screen's
 * twin of those addresses (assets/js/designer_describe.js) run in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');

function _site_plan_kit_page($name, $address)
{
	return array('name' => $name, 'address' => $address, 'purpose' => '', 'sections' => array('x'), 'menu' => 'main');
}

function _site_plan_kit_rows($parts, $pages, $site = null)
{
	$kit = pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), $parts);

	return pg_site_plan_kit_rows($kit, $pages, $site);
}

function _site_plan_kit_row($rows, $key)
{
	foreach ($rows['rows'] as $r) {
		if ($r['key'] === $key) {
			return $r;
		}
	}
	return null;
}

// A plan page's kind, from a word of its name or address.
function test_site_plan_kit_role()
{
	pg_assert_same('contact', pg_site_plan_kit_role('İletişim', 'iletisim'));
	pg_assert_same('contact', pg_site_plan_kit_role('Bize ulaşın', 'bize-ulasin'));
	pg_assert_same('contact', pg_site_plan_kit_role('Get in touch', 'contact'), 'the address counts');
	pg_assert_same('blog', pg_site_plan_kit_role('News & Notes', 'news'));
	pg_assert_same('blog', pg_site_plan_kit_role('Haberler', 'haberler'));
	pg_assert_same('shop', pg_site_plan_kit_role('Ürünler', 'urunler'));
	pg_assert_same('shop', pg_site_plan_kit_role('Our Store', 'store'));
	pg_assert_same('', pg_site_plan_kit_role('About', 'about'));
	pg_assert_same('', pg_site_plan_kit_role('Contacts lens care', 'lens-care'), 'a word, not a part of one');
}

// The parts come by rule: the account, search and error always; the shop
// only when it is on and the brief sells; the blog (with the staff area)
// for a blog or news page; the inbox with a contact page.
function test_site_plan_kit_parts_by_rule()
{
	$company = array('kind' => 'company');
	$shop = array('kind' => 'shop');
	$plain = array(_site_plan_kit_page('Home page', 'home'), _site_plan_kit_page('About', 'about'));

	pg_assert_same(array('account', 'search', 'error'), pg_site_plan_kit_parts($company, $plain, true), 'the core always');
	pg_assert_same(array('account', 'search', 'error'), pg_site_plan_kit_parts($shop, $plain, false), 'no shop while it is off');
	pg_assert_same(array('account', 'shop', 'search', 'error'), pg_site_plan_kit_parts($shop, $plain, true), 'a shop site with the shop on');
	pg_assert_same(array('account', 'shop', 'search', 'error'), pg_site_plan_kit_parts($company, array(_site_plan_kit_page('Products', 'products')), true), 'a page of products sells');
	pg_assert_same(array('account', 'staff', 'comment', 'blog', 'search', 'error'), pg_site_plan_kit_parts($company, array(_site_plan_kit_page('News', 'news')), false), 'the blog brings the staff area');
	pg_assert_same(array('account', 'inbox', 'search', 'error'), pg_site_plan_kit_parts($company, array(_site_plan_kit_page('Contact us', 'contact-us')), false), 'the inbox with a contact page');
	pg_assert_same(array('account', 'search', 'error'), pg_site_plan_kit_parts(null, null, true), 'nothing given');
}

// Who may open a kit page follows its folder.
function test_site_plan_kit_access()
{
	pg_assert_same('everyone', pg_site_plan_kit_access('public'));
	pg_assert_same('members', pg_site_plan_kit_access('registration'));
	pg_assert_same('staff', pg_site_plan_kit_access('private'));
	pg_assert_same('staff', pg_site_plan_kit_access(''), 'unknown is closed');

	$rows = _site_plan_kit_rows(array('account', 'blog'), array());
	pg_assert_same('everyone', _site_plan_kit_row($rows, 'login')['who']);
	pg_assert_same('members', _site_plan_kit_row($rows, 'my_account')['who']);
	pg_assert_same('staff', _site_plan_kit_row($rows, 'blog_new')['who']);
	pg_assert_same('staff', _site_plan_kit_row($rows, 'email_password_reset')['who']);
	pg_assert_same('account', _site_plan_kit_row($rows, 'login')['part']);
	pg_assert_same('blog', _site_plan_kit_row($rows, 'blog_new')['part']);
	pg_assert_same(array('account', 'staff', 'comment', 'blog'), $rows['parts']);
	foreach ($rows['rows'] as $r) {
		pg_assert_true(isset(pg_site_plan_kit_names()[$r['key']]), $r['key'] . ' has a translated name');
	}
}

// The search page's row is named Search, with an address from that name,
// and every other row by the title its page has.
function test_site_plan_kit_names_match_pages()
{
	$parts = array_keys(pg_site_kit_parts());
	$rows = _site_plan_kit_rows($parts, array());
	pg_assert_same(pg_site_kit_search_title(), _site_plan_kit_row($rows, 'search')['name']);
	pg_assert_same(lang('search'), _site_plan_kit_row($rows, 'search')['address']);

	$kit = pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), $parts);
	$names = pg_site_plan_kit_names();
	foreach ($kit['pages'] as $p) {
		if ($p['key'] === 'logout') continue; // "Log Out" and "Logout", one word in Turkish
		pg_assert_same((string) $p['title'], $names[$p['key']], $p['key'] . ': the row names the page as it is titled');
	}
}

// A plan page that stands for a kit page is named by its address; the
// first one only.
function test_site_plan_kit_stands()
{
	$pages = array(_site_plan_kit_page('Contact us', 'contact-us'), _site_plan_kit_page('İletişim', 'iletisim'), _site_plan_kit_page('Blog', 'blog'));
	$rows = _site_plan_kit_rows(array('inbox'), $pages);
	pg_assert_same(array('contact' => 'contact-us'), $rows['stands'], 'the blog is not in the kit, so it stands for nothing');
	$rows = _site_plan_kit_rows(array('inbox', 'blog'), $pages);
	pg_assert_same(array('contact' => 'contact-us', 'blog' => 'blog'), $rows['stands']);
}

// The kit's addresses are never the plan's nor the site's (#17154): they
// get -2, -3; 'elsewhere' says the site had the template's address.
function test_site_plan_kit_unique_addresses()
{
	$pages = array(_site_plan_kit_page('Log in', 'login'), _site_plan_kit_page('Cart', 'cart'));
	$site = function ($name) {
		return in_array($name, array('my-account', 'my-account-2', 'page-not-found'), true);
	};
	$rows = _site_plan_kit_rows(array('account', 'shop', 'error'), $pages, $site);

	pg_assert_same('login-2', _site_plan_kit_row($rows, 'login')['address'], 'after the plan\'s');
	pg_assert_false(_site_plan_kit_row($rows, 'login')['elsewhere'], 'the plan\'s own, not the site\'s');
	pg_assert_same('cart-2', _site_plan_kit_row($rows, 'cart')['address']);
	pg_assert_same('my-account-3', _site_plan_kit_row($rows, 'my_account')['address'], 'each ending checked with the site');
	pg_assert_true(_site_plan_kit_row($rows, 'my_account')['elsewhere'], 'the site has one');
	pg_assert_same('page-not-found-2', _site_plan_kit_row($rows, 'error')['address']);
	pg_assert_same('forgot-password', _site_plan_kit_row($rows, 'forgot_password')['address'], 'a free one is kept');

	$seen = array('login' => true, 'cart' => true);
	foreach ($rows['rows'] as $r) {
		pg_assert_false(isset($seen[$r['address']]), $r['address'] . ' once');
		pg_assert_false($site($r['address']), $r['address'] . ' is not the site\'s');
		$seen[$r['address']] = true;
	}
}

// The request carries the kit, checked with the same site names.
function test_site_plan_kit_in_request()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
	pg_assert_contains("\$kit = pg_site_plan_kit(\$in['brief'], \$pages, \$site, \$more);", $source);
	pg_assert_contains("'kit'          => \$kit,", $source);
}

// The screen's twin: a kit row stood for by a plan row waits behind it and
// comes back when that row goes; the others take addresses after the
// plan's, a renamed one from its name; an empty name is marked; the run
// gets the rows and the plan rows' indexes.
function test_site_plan_kit_screen_twin()
{
	$limits = pg_site_plan_limits();
	$L = array('pages' => PG_SITE_PLAN_PAGES, 'name' => $limits['name'], 'address' => $limits['address'], 'guess' => PG_SITE_PLAN_GUESS);
	$kit = array(
		'parts'  => array('account', 'inbox'),
		'rows'   => array(
			array('key' => 'login', 'part' => 'account', 'name' => 'Log In', 'address' => 'login', 'who' => 'everyone'),
			array('key' => 'inbox', 'part' => 'inbox', 'name' => 'Inbox', 'address' => 'inbox', 'who' => 'members'),
			array('key' => 'contact', 'part' => 'inbox', 'name' => 'Contact us', 'address' => 'contact-us-2', 'who' => 'everyone'),
		),
		'stands' => array('contact' => 'contact-us'),
	);
	$pages = array(
		array('name' => 'Home', 'address' => 'home', 'sections' => array('x'), 'auto' => false),
		array('name' => 'Contact us', 'address' => 'contact-us', 'sections' => array('x'), 'auto' => false),
	);
	$body = 'var L = ' . json_encode($L) . '; var kit = ' . json_encode($kit) . '; var pages = ' . json_encode($pages) . ";\n"
		. "d.standsOn(pages, kit);\n"
		. "var a = d.checkKit(pages, kit, L);\n"
		. "pages[0].name = 'Login'; pages[0].auto = true; kit.rows[1].name = ' '; kit.rows[1].auto = true;\n"
		. "var b = d.checkKit(pages, kit, L);\n"
		. "var gone = d.checkKit([pages[0]], kit, L);\n"
		. "console.log(JSON.stringify({stood: pages[1].kit, a: a, b: b, gone: gone.rows.map(function (r) { return r.key + ' ' + r.address; }),"
		. " run: d.kitPlan(kit, a), none: d.kitPlan(null, a)}));";
	$r = _site_plan_screen_node_kit($body);
	if ($r === null) {
		return;
	}
	pg_assert_same('contact', $r['stood'], 'the plan row is marked');
	pg_assert_same(array('login', 'inbox'), array_column($r['a']['rows'], 'key'), 'the contact row waits');
	pg_assert_same(array('contact' => 1), $r['a']['stands']);
	pg_assert_same('login', $r['a']['rows'][0]['address']);
	pg_assert_same('everyone', $r['a']['rows'][0]['who']);
	pg_assert_same('login-2', $r['b']['rows'][0]['address'], 'a plan row renamed takes the address first');
	pg_assert_same(array('rows' => array('inbox' => 'name')), $r['b']['codes'], 'a kit row without a name');
	pg_assert_same(array('login login-2', 'inbox page', 'contact contact-us-2'), $r['gone'], 'back with the contact page gone');
	pg_assert_same(array('account', 'inbox'), $r['run']['parts']);
	pg_assert_same(array('key' => 'login', 'name' => 'Log In', 'address' => 'login'), $r['run']['pages'][0]);
	pg_assert_same(array('contact' => 1), $r['run']['stands']);
	pg_assert_same(null, $r['none']);
}

// Node with the part's pure parts as `d`; null without Node.
function _site_plan_screen_node_kit($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_describe.js');
	$file = tempnam(sys_get_temp_dir(), 'pgkit') . '.js';
	file_put_contents($file, "var window = {};\n" . $js . "\nvar d = window.sdStartParts.describe;\n" . $body . "\n");
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));

	return json_decode(implode("\n", $lines), true);
}
