<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the home page's JSON-LD blocks: pg_organization_jsonld() and
 * pg_website_jsonld() in includes/fn/seo.php, and pg_tr_jsonld_language() in
 * includes/translate/render.php, which names the served language in a page
 * drawn in another site language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');

// The Organization carries the @id the WebSite names as its publisher.
function test_seo_home_organization_has_id()
{
	pg_assert_same(array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'@id'      => 'https://example.com/#organization',
		'name'     => 'Example',
		'url'      => 'https://example.com/',
	), pg_organization_jsonld('Example', 'https://example.com/', null));
}

// One id for the site's Organization: the home page's block, the WebSite's
// publisher, and a record page's site author and publisher name the same
// node, so a reader joins them into one organization.
function test_seo_home_organization_id_is_shared_with_record_pages()
{
	$home = 'https://example.com/';
	$id = pg_organization_jsonld_id($home);

	pg_assert_same('https://example.com/#organization', $id);
	pg_assert_same('', pg_organization_jsonld_id(' '), 'no address known: no id');
	pg_assert_same($id, pg_organization_jsonld('Example', $home, null)['@id'], 'home Organization');
	pg_assert_same($id, pg_website_jsonld('Example', $home, '')['publisher']['@id'], 'WebSite publisher');
	pg_assert_same($id, pg_blogposting_author_node('', 'Example', $home)['@id'], 'record page site author');
	pg_assert_same($id, pg_blogposting_publisher_node('Example', $home, null)['@id'], 'record page publisher');
}

// The logo is an ImageObject; width and height only when both are known.
function test_seo_home_organization_logo_image_object()
{
	$data = pg_organization_jsonld('Example', 'https://example.com/', array('url' => 'https://example.com/logo.png', 'width' => 600, 'height' => 200));
	pg_assert_same(array('@type' => 'ImageObject', 'url' => 'https://example.com/logo.png', 'width' => 600, 'height' => 200), $data['logo']);

	$data = pg_organization_jsonld('Example', 'https://example.com/', array('url' => 'https://example.com/logo.png', 'width' => 600, 'height' => 0));
	pg_assert_same(array('@type' => 'ImageObject', 'url' => 'https://example.com/logo.png'), $data['logo']);

	$data = pg_organization_jsonld('Example', 'https://example.com/', array('url' => '', 'width' => 0, 'height' => 0));
	pg_assert_same(false, isset($data['logo']));
}

// The WebSite: name, address, language and the Organization as publisher.
function test_seo_home_website_block()
{
	pg_assert_same(array(
		'@context'   => 'https://schema.org',
		'@type'      => 'WebSite',
		'@id'        => 'https://example.com/#website',
		'name'       => 'Example',
		'url'        => 'https://example.com/',
		'inLanguage' => 'tr',
		'publisher'  => array('@id' => 'https://example.com/#organization'),
	), pg_website_jsonld('Example', 'https://example.com/', 'tr'));

	pg_assert_same(false, isset(pg_website_jsonld('Example', 'https://example.com/', ' ')['inLanguage']));
}

// A page served in another language names that language; other blocks stay.
function test_seo_home_jsonld_served_language()
{
	pg_assert_same('{"@type":"WebSite","inLanguage":"de","url":"x"}', pg_tr_jsonld_language('{"@type":"WebSite","inLanguage":"tr","url":"x"}', 'de'));
	pg_assert_same('{"inLanguage" : "pt-BR"}', pg_tr_jsonld_language('{"inLanguage" : "en"}', 'pt-BR'));
	pg_assert_same('{"@type":"Organization"}', pg_tr_jsonld_language('{"@type":"Organization"}', 'de'));
	pg_assert_same('{"inLanguage":"tr"}', pg_tr_jsonld_language('{"inLanguage":"tr"}', ''));
}

// The site's name in its JSON-LD: the site title, else the host. A blank
// title (Site Settings saves one) left the Organization and WebSite names
// empty and dropped the home step of every breadcrumb.
function test_seo_jsonld_site_name_falls_back_to_host()
{
	pg_assert_same('Example', pg_jsonld_site_name('Example', 'example.com'));
	pg_assert_same('Example', pg_jsonld_site_name('  Example ', 'example.com'));
	pg_assert_same('example.com', pg_jsonld_site_name('', 'example.com'));
	pg_assert_same('example.com', pg_jsonld_site_name('   ', 'example.com'));
	pg_assert_same('example.com', pg_jsonld_site_name(null, 'example.com'));
}
