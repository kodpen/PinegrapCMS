<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure link resolver (includes/fn/link_resolve.php): one href
 * resolved to what router.php would find, from name maps handed in. The SEO
 * link graph (seo_links.php, pg_seo_resolve_link()) and the prototype viewer
 * (prototype.php) both stand on it, so every branch the SEO resolver had is
 * pinned here with the answer it gave before the split.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function link_resolve_test_env($path = '/')
{
	return array('host' => 'example.com', 'path' => $path, 'software_directory' => 'pinegrap');
}

function link_resolve_test_maps()
{
	return array(
		'pages' => array(
			'home' => array('id' => 1, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'about' => array('id' => 2, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'shop' => array('id' => 3, 'type' => 'catalog', 'layout_type' => 'custom', 'folder' => 1),
			'blog' => array('id' => 4, 'type' => 'form list view', 'layout_type' => 'custom', 'folder' => 1),
			'designed' => array('id' => 5, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'events' => array('id' => 6, 'type' => 'calendar view', 'layout_type' => 'custom', 'folder' => 1),
			'about us' => array('id' => 7, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'old-blog' => array('id' => 8, 'type' => 'form list view', 'layout_type' => 'system', 'folder' => 1),
		),
		'files' => array('logo.png' => 10),
		'short_links' => array('promo' => true),
		'products' => array('red-shirt' => 20),
		'product_groups' => array('shirts' => 30),
		'home_page_id' => 1,
	);
}

// type and id only: the shape pg_seo_resolve_link() returns.
function link_resolve_test_type_id($href, $env = null, $form_names = array('hello-world' => true))
{
	$result = pg_link_resolve($href, link_resolve_test_maps(), ($env === null) ? link_resolve_test_env() : $env, $form_names);

	return array($result['type'], $result['id']);
}

function test_link_resolve_empty_href_is_unknown()
{
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id(''));
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('   '));
}

function test_link_resolve_schemes_and_fragments_are_external()
{
	foreach (array('mailto:a@example.com', 'TEL:+90123', 'sms:123', 'javascript:void(0)', 'data:text/plain,x', 'ftp://files.example.com/a', '#top', '#') as $href) {
		pg_assert_same(array('external', 0), link_resolve_test_type_id($href), $href);
	}
}

function test_link_resolve_classes_name_what_external_means()
{
	$expect = array(
		'mailto:a@example.com' => 'mailto',
		'TEL:+90123' => 'tel',
		'sms:123' => 'sms',
		'javascript:void(0)' => 'script',
		'data:text/plain,x' => 'data',
		'ftp://files.example.com/a' => 'ftp',
		'#top' => 'anchor',
		'#' => 'anchor',
		'https://other.example.org/about' => 'host',
		'?page=2' => 'self',
		'/robots.txt' => 'robots',
		'/pinegrap/edit_page.php' => 'backend',
		'' => 'empty',
		'/missing' => 'unknown',
		'/about' => 'page',
		'/logo.png' => 'file',
	);

	foreach ($expect as $href => $class) {
		$result = pg_link_resolve($href, link_resolve_test_maps(), link_resolve_test_env(), array());
		pg_assert_same($class, $result['class'], $href);
	}
}

function test_link_resolve_other_host_is_external_own_host_is_resolved()
{
	pg_assert_same(array('external', 0), link_resolve_test_type_id('https://other.example.org/about'));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('https://EXAMPLE.com/about'));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('https://example.com:8080/about'));
}

function test_link_resolve_without_own_host_every_host_is_external()
{
	$env = link_resolve_test_env();
	$env['host'] = '';

	pg_assert_same(array('external', 0), link_resolve_test_type_id('https://example.com/about', $env));
}

function test_link_resolve_bare_query_and_host_without_path_are_external()
{
	pg_assert_same(array('external', 0), link_resolve_test_type_id('?a=1'));
	pg_assert_same(array('external', 0), link_resolve_test_type_id('https://example.com'));
}

function test_link_resolve_unparsable_href_is_unknown()
{
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('http:///example.com'));
}

function test_link_resolve_relative_and_absolute_page_names()
{
	pg_assert_same(array('page', 2), link_resolve_test_type_id('about'));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/about'));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/about?x=1#y'));
	pg_assert_same(array('page', 7), link_resolve_test_type_id('/about%20us'));
}

function test_link_resolve_site_root_and_index_are_the_home_page()
{
	pg_assert_same(array('page', 1), link_resolve_test_type_id('/'));
	pg_assert_same(array('page', 1), link_resolve_test_type_id('/index.php'));
}

function test_link_resolve_robots_sitemap_and_backend_are_external()
{
	pg_assert_same(array('external', 0), link_resolve_test_type_id('/robots.txt'));
	pg_assert_same(array('external', 0), link_resolve_test_type_id('/Sitemap.XML'));
	pg_assert_same(array('external', 0), link_resolve_test_type_id('/pinegrap/edit_page.php'));
}

function test_link_resolve_files_short_links_and_unknown_names()
{
	pg_assert_same(array('file', 10), link_resolve_test_type_id('/logo.png'));
	pg_assert_same(array('short_link', 0), link_resolve_test_type_id('/promo'));
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/missing'));
}

function test_link_resolve_pretty_addresses_follow_the_page_type()
{
	pg_assert_same(array('product', 20), link_resolve_test_type_id('/shop/red-shirt'));
	pg_assert_same(array('product_group', 30), link_resolve_test_type_id('/shop/shirts'));
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/shop/nothing'));
	pg_assert_same(array('page', 5), link_resolve_test_type_id('/designed/whatever'));
	pg_assert_same(array('page', 4), link_resolve_test_type_id('/blog/hello-world'));
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/blog/nope'));
	// A custom-layout calendar view is looked up by its whole name by
	// get_page.php, which finds no page: 404.
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/events/2026'));
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/nope/x'));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/about/'));
}

function test_link_resolve_system_layout_list_is_read_as_a_catalog_page_first()
{
	// layout_type 'system' sends the address down the catalog branch before
	// the form list view branch is reached, as router-mirroring code did.
	pg_assert_same(array('page', 8), link_resolve_test_type_id('/old-blog/nope'));
}

function test_link_resolve_outside_the_installation_path_is_external()
{
	pg_assert_same(array('external', 0), link_resolve_test_type_id('/other/about', link_resolve_test_env('/site/')));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/site/about', link_resolve_test_env('/site/')));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('about', link_resolve_test_env('/site/')));
}

function test_link_resolve_reads_form_names_only_for_a_form_list_address()
{
	$calls = 0;
	$loader = function () use (&$calls) {
		$calls++;
		return array('hello-world' => true);
	};

	pg_link_resolve('/about', link_resolve_test_maps(), link_resolve_test_env(), $loader);
	pg_link_resolve('mailto:a@example.com', link_resolve_test_maps(), link_resolve_test_env(), $loader);
	pg_assert_same(0, $calls);

	$result = pg_link_resolve('/blog/hello-world', link_resolve_test_maps(), link_resolve_test_env(), $loader);
	pg_assert_same('page', $result['type']);
	pg_assert_same(1, $calls);
}

function test_link_resolve_parse_hands_back_the_item_name()
{
	$parsed = pg_link_parse('https://example.com/shop/red-shirt?x=1', link_resolve_test_env());
	pg_assert_same(null, $parsed['result']);
	pg_assert_same('shop/red-shirt', $parsed['item']);

	$parsed = pg_link_parse('mailto:a@example.com', link_resolve_test_env());
	pg_assert_same('external', $parsed['result']['type']);
	pg_assert_same('mailto', $parsed['result']['class']);
}

function test_link_resolve_lookup_names_cover_page_prefix_and_slug()
{
	$names = pg_link_lookup_names(array('about', 'shop/red-shirt', 'shop/red-shirt', 'blog/hello-world/'));

	pg_assert_same(array('about', 'shop/red-shirt', 'shop', 'blog/hello-world/', 'blog/hello-world', 'blog'), $names['items']);
	pg_assert_same(array('red-shirt', 'hello-world'), $names['slugs']);
}

function test_link_resolve_seo_wrapper_delegates_to_the_pure_resolver()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/seo_links.php');

	pg_assert_contains('pg_link_parse(', $source);
	pg_assert_contains('pg_link_resolve_site_item(', $source);
	pg_assert_contains("'pg_seo_form_address_names'", $source);
	// The maps now live with the resolver; a second definition would be a
	// fatal "cannot redeclare" in every request that loads both.
	pg_assert_false(strpos($source, 'function pg_seo_link_maps') !== false);
	pg_assert_false(strpos($source, 'function pg_seo_form_address_names') !== false);
}

function test_link_resolve_names_match_without_letter_case()
{
	// The name columns compare without case, so the router opens /About,
	// /LOGO.png and /Shop/Red-Shirt: none of them is a broken link.
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/About'), 'a page name in other case');
	pg_assert_same(array('file', 10), link_resolve_test_type_id('/LOGO.png'), 'a file name in other case');
	pg_assert_same(array('short_link', 0), link_resolve_test_type_id('/Promo'), 'a short link in other case');
	pg_assert_same(array('product', 20), link_resolve_test_type_id('/Shop/Red-Shirt'), 'a product address in other case');
	pg_assert_same(array('product_group', 30), link_resolve_test_type_id('/shop/SHIRTS'), 'a group address in other case');
	pg_assert_same(array('page', 4), link_resolve_test_type_id('/Blog/Hello-World'), 'a record address in other case');
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/Abouts'), 'a name that is not there stays unknown');

	$folded = pg_link_maps_fold(link_resolve_test_maps());
	pg_assert_same(array('type' => 'page', 'id' => 7, 'class' => 'page'), pg_link_resolve_item('About Us', $folded), 'through the folded index');
	pg_assert_same('unknown', pg_link_resolve_item('nothing', $folded)['type'], 'a miss through the folded index');
}

function test_link_resolve_other_uri_schemes_are_external()
{
	// A WhatsApp, Skype, Viber or map link opens an application, not an
	// address of this site: never a broken link.
	foreach (array('whatsapp:+905551112233', 'skype:someone?call', 'geo:41.0,29.0', 'callto:+90555', 'about:blank', 'file:///x', 'WHATSAPP:+90') as $href) {
		$result = pg_link_resolve($href, link_resolve_test_maps(), link_resolve_test_env(), array());
		pg_assert_same(array('type' => 'external', 'id' => 0, 'class' => 'scheme'), $result, $href);
	}

	// Another host under any scheme stays a host; http and https are read.
	pg_assert_same('host', pg_link_resolve('viber://chat?number=1', link_resolve_test_maps(), link_resolve_test_env(), array())['class']);
	pg_assert_same(array('page', 2), link_resolve_test_type_id('https:/about'));
}

function test_link_resolve_short_link_by_its_stored_form()
{
	// A short link pasted from an old address is stored with no slash at
	// either end, one slash between parts and _ for a space; the router
	// finds it by the old address as written, so the link is not broken.
	$maps = link_resolve_test_maps();
	$maps['short_links']['blog/old_post'] = true;
	$maps['short_links']['Old_Page'] = true;

	foreach (array('/blog/old_post/', '/blog//old_post', '/Old%20Page', '/old page', '/blog//old_post/') as $href) {
		pg_assert_same('short_link', pg_link_resolve($href, $maps, link_resolve_test_env(), array())['type'], $href);
		pg_assert_same('short_link', pg_link_resolve($href, pg_link_maps_fold($maps), link_resolve_test_env(), array())['type'], $href . ' folded');
	}

	// A page of the name still wins over the stored form, as in the router:
	// the exact short link is looked up first, then its stored form.
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/about/'));

	$names = pg_link_lookup_names(array('blog/old_post/', 'Old Page'));
	pg_assert_true(in_array('blog/old_post', $names['items'], true), 'the stored form is looked up');
	pg_assert_true(in_array('Old_Page', $names['items'], true), 'the stored form of a spaced name is looked up');
}

function test_link_resolve_old_address_format_reaches_the_new_name()
{
	// The router sends /pages/about and /files/logo.png to /about and
	// /logo.png for good: an old link in content is not broken.
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/pages/about'));
	pg_assert_same(array('page', 2), link_resolve_test_type_id('/PAGES/about'));
	pg_assert_same(array('file', 10), link_resolve_test_type_id('/files/logo.png'));
	pg_assert_same(array('product', 20), link_resolve_test_type_id('/pages/shop/red-shirt'));
	pg_assert_same(array('page', 1), link_resolve_test_type_id('/pages/'));
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/pages/missing'));

	$names = pg_link_lookup_names(array('pages/shop/red-shirt'));
	pg_assert_true(in_array('shop', $names['items'], true), 'the page under the old address is looked up');
	pg_assert_same(array('red-shirt'), $names['slugs']);
}

function test_link_resolve_bare_backend_directory_is_the_backend()
{
	// The web server opens /pinegrap as its directory /pinegrap/: the
	// control panel, not a missing page.
	foreach (array('/pinegrap', '/pinegrap?x=1', 'https://example.com/pinegrap') as $href) {
		pg_assert_same('backend', pg_link_resolve($href, link_resolve_test_maps(), link_resolve_test_env(), array())['class'], $href);
	}

	pg_assert_same('backend', pg_link_resolve('/site/pinegrap', link_resolve_test_maps(), link_resolve_test_env('/site/'), array())['class']);
	pg_assert_same(array('unknown', 0), link_resolve_test_type_id('/pinegrapx'));
}

// A link under a language directory (/en/about) is the page "about" drawn in
// another language: router.php cuts the prefix before it looks the name up,
// so the SEO pass must too, or it reports a working link as broken (#13374).
function test_link_resolve_language_directory_is_cut_before_the_lookup()
{
	$languages = array('en' => 'en', 'pt-br' => 'pt_BR');
	$maps = link_resolve_test_maps();

	pg_assert_same(array('language' => 'en', 'item' => 'about'), pg_link_split_language('en/about', $languages));
	pg_assert_same(array('language' => 'en', 'item' => ''), pg_link_split_language('en', $languages));
	pg_assert_same(array('language' => '', 'item' => 'EN/about'), pg_link_split_language('EN/about', $languages));
	pg_assert_same(array('language' => '', 'item' => 'en/about'), pg_link_split_language('en/about', array()));

	$about = pg_link_resolve_site_item('en/about', $maps, $languages, array());
	pg_assert_same(array('page', 2), array($about['type'], $about['id']));

	$product = pg_link_resolve_site_item('pt-br/shop/red-shirt', $maps, $languages, array());
	pg_assert_same('product', $product['type']);

	// The bare language directory is the home page in that language.
	pg_assert_same('page', pg_link_resolve_site_item('en/', $maps, $languages, array())['type']);
	// A file under a language directory is sent to its one address.
	pg_assert_same(array('file', 10), array_values(array_slice(pg_link_resolve_site_item('en/logo.png', $maps, $languages, array()), 0, 2)));
	// A prefix the site does not have stays part of the name.
	pg_assert_same('unknown', pg_link_resolve_site_item('de/about', $maps, $languages, array())['type']);
	pg_assert_same('unknown', pg_link_resolve_site_item('en/about', $maps, array(), array())['type']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/seo_links.php');
	pg_assert_contains('pg_link_resolve_site_item(', $source, 'the SEO resolver cuts the language directory');
	pg_assert_contains('pg_tr_prefix_map()', $source, 'with the prefixes the site has');
}

// The address code of a classic style, kept in a design made from one.
function test_link_resolve_fills_the_placeholders_a_page_fills()
{
	pg_assert_same(array('page', 2), link_resolve_test_type_id('{path}about'));
	pg_assert_same(link_resolve_test_type_id('/'), link_resolve_test_type_id('{PATH}'));
	pg_assert_same('unknown', link_resolve_test_type_id('{path}nothing')[0], 'a page that is not there stays broken');
	pg_assert_same('backend', pg_link_resolve('{path}{software_directory}/edit.php', link_resolve_test_maps(), link_resolve_test_env('/site/'), array())['class']);
	pg_assert_same('about', pg_link_parse('{path}about', link_resolve_test_env('/site/'))['item']);
	pg_assert_same('{path}about', pg_link_fill_placeholders('{path}about', array()), 'no site path handed in');
}
