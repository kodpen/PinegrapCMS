<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name a visit to a public record lands on
 * (includes/fn/visitor_record_landing.php) and for the page key that keeps
 * each record apart on it (pg_visitor_page_key()): a pretty address, a ?r=
 * address, the home page showing a record, a record not found.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_record_landing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');

function test_visitor_record_landing_pretty_address()
{
	$record = array('path' => '/site/blog/yeni-%C3%BCr%C3%BCn', 'query' => '');

	pg_assert_same('blog/yeni-ürün', pg_visitor_record_landing_name('blog-post', $record, '/site/'), 'the record\'s own pretty address, decoded');
	pg_assert_same('blog/yeni-ürün', pg_visitor_page_key(pg_visitor_record_landing_name('blog-post', $record, '/site/')), 'its key');
	pg_assert_same('blog/yeni-ürün', pg_visitor_page_key('/blog/yeni-%C3%BCr%C3%BCn'), 'the Google address meets it');

	$other = pg_visitor_record_landing_name('blog-post', array('path' => '/blog/second', 'query' => ''), '/');
	pg_assert_same('blog/second', $other, 'another record, another name');
}

function test_visitor_record_landing_reference_code_address()
{
	$name = pg_visitor_record_landing_name('blog-post', array('path' => '/blog-post', 'query' => '?r=AB12CD'), '/');

	pg_assert_same('blog-post?r=AB12CD', $name, 'the page with the reference code');
	pg_assert_same('blog-post?r=ab12cd', pg_visitor_page_key($name), 'the key keeps the record apart');
	pg_assert_same('blog-post?r=ab12cd', pg_visitor_page_key('https://www.example.com/blog-post?utm_source=x&r=AB12CD#top'), 'a Google address with the code meets it');
	pg_assert_true(pg_visitor_page_key($name) !== pg_visitor_page_key('blog-post?r=ZZ99'), 'two records, two keys');
	pg_assert_same('blog-post', pg_visitor_page_key('blog-post'), 'the drawing page keeps its own key');
	pg_assert_same('blog-post', pg_visitor_page_key('blog-post?ar=1&rr=2'), 'only a parameter named r is a reference code');
	pg_assert_same('blog-post', pg_visitor_page_key('blog-post?r='), 'an empty code is none');
}

function test_visitor_record_landing_home_page_showing_a_record()
{
	// A classic form item view marked as home: its canonical link is the
	// site root with the reference code.
	$name = pg_visitor_record_landing_name('ana-sayfa', array('path' => '/', 'query' => '?r=AB12'), '/');

	pg_assert_same('ana-sayfa?r=AB12', $name, 'the home page\'s own name, as landing pages store it, with the code');
	pg_assert_same('?r=ab12', pg_visitor_page_key($name, array('ana-sayfa')), 'the home name folds, the code stays');
	pg_assert_same('?r=ab12', pg_visitor_page_key('https://example.com/?r=AB12', array('ana-sayfa')), 'Google\'s root address meets it');
	pg_assert_same('', pg_visitor_page_key('ana-sayfa', array('ana-sayfa')), 'the home page itself stays the root');
}

function test_visitor_record_landing_record_not_found()
{
	pg_assert_same('blog-post', pg_visitor_record_landing_name('blog-post', null, '/'), 'no public record: the drawing page');
	pg_assert_same('blog-post', pg_visitor_record_landing_name('blog-post', array(), '/'), 'no address: the drawing page');
}

function test_visitor_record_landing_name_fits_the_column()
{
	$name = pg_visitor_record_landing_name('blog-post', array('path' => '/blog/' . str_repeat('ü', 150), 'query' => ''), '/');

	pg_assert_same(PG_VISITOR_RECORD_LANDING_MAX, mb_strlen($name, 'UTF-8'), 'cut to the column, in characters');
}
