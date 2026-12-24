<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_record_list_page_pick() in includes/fn/seo.php: which page a
 * record page's breadcrumbs name as its list, and the BreadcrumbList that
 * get_page_content() builds from it.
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

function _seo_record_breadcrumb_page($id, $name, $title, $extra = array())
{
	return $extra + array(
		'page_id' => $id, 'page_name' => $name, 'page_title' => $title, 'page_home' => 'no',
		'sitemap' => 1, 'noindex' => 0, 'public' => true, 'archived' => false,
	);
}

// The list page is named by its title, else its name.
function test_seo_record_breadcrumb_names_the_list()
{
	pg_assert_same(array('name' => 'Blog', 'page_name' => 'blog', 'home' => false),
		pg_record_list_page_pick(array(_seo_record_breadcrumb_page(5, 'blog', 'Blog')), 9));
	pg_assert_same('archive', pg_record_list_page_pick(array(_seo_record_breadcrumb_page(5, 'archive', '  ')), 9)['name']);
	pg_assert_same(null, pg_record_list_page_pick(array(), 9));
}

// Private, archived, noindex pages and the record page itself are never
// the list step.
function test_seo_record_breadcrumb_skips_unlisted_pages()
{
	pg_assert_same(null, pg_record_list_page_pick(array(
		_seo_record_breadcrumb_page(1, 'members', 'Members', array('public' => false)),
		_seo_record_breadcrumb_page(2, 'old', 'Old', array('archived' => true)),
		_seo_record_breadcrumb_page(3, 'tags', 'Tags', array('noindex' => 1)),
		_seo_record_breadcrumb_page(9, 'blog-detail', 'Post'),
		_seo_record_breadcrumb_page(4, '', 'Nameless'),
	), 9));
}

// Several lists: not the home page, then one in the site map, then the oldest.
function test_seo_record_breadcrumb_order()
{
	$home = _seo_record_breadcrumb_page(1, 'home', 'Home', array('page_home' => 'yes'));
	$off_map = _seo_record_breadcrumb_page(2, 'latest', 'Latest', array('sitemap' => 0));
	$blog = _seo_record_breadcrumb_page(7, 'blog', 'Blog');
	$news = _seo_record_breadcrumb_page(4, 'news', 'News');

	pg_assert_same('news', pg_record_list_page_pick(array($home, $off_map, $blog, $news), 9)['page_name']);
	pg_assert_same('latest', pg_record_list_page_pick(array($home, $off_map), 9)['page_name']);
	pg_assert_same(true, pg_record_list_page_pick(array($home), 9)['home']);
}

// get_page_content() takes the step from the list page, not from the first
// part of the post's address.
function test_seo_record_breadcrumb_page_content()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains('$pg_list_page = pg_record_list_page($page_id, $pg_blog_form_id);', $source);
	pg_assert_contains("if (\$pg_list_page && !\$pg_list_page['home']) {", $source);
	pg_assert_false(strpos($source, '$pg_list_page_name = mb_substr(PRETTY_URL_PATH') !== false);

	$seo = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
	$start = strpos($seo, 'function pg_record_list_page(');
	$body = substr($seo, $start, strpos($seo, "\n}\n", $start) - $start);
	pg_assert_contains("(form_item_view_page_id = ?) AND (collection = 'a')", $body);
	pg_assert_contains("(int) (\$cfg['detail_page_id'] ?? 0) !== \$record_page_id", $body);
	pg_assert_contains('pg_sw_form_list_types()', $body);
}

// Asked about one record: a page that does not show it is left out, its own
// section comes before an older list of everything, and the home page stays
// last. Without a page that shows it there is no step.
function test_seo_record_breadcrumb_own_section()
{
	$marked = function ($id, $name, $shows, $section, $extra = array()) {
		return _seo_record_breadcrumb_page($id, $name, $name, $extra + array('shows' => $shows, 'section' => $section));
	};

	$us = $marked(2, 'us-news', false, false);
	$latest = $marked(3, 'latest', true, false);
	$sports = $marked(8, 'sports', true, true);
	$home = $marked(1, 'home', true, true, array('page_home' => 'yes'));

	pg_assert_same('sports', pg_record_list_page_pick(array($home, $us, $latest, $sports), 9)['page_name']);
	pg_assert_same('sports', pg_record_list_page_pick(array($latest, $marked(8, 'sports', true, true, array('sitemap' => 0))), 9)['page_name'], 'a section off the site map');
	pg_assert_same('latest', pg_record_list_page_pick(array($us, $latest), 9)['page_name'], 'no page of its section');
	pg_assert_same(null, pg_record_list_page_pick(array($us, $marked(4, 'world', false, false)), 9), 'no list shows it');
}

// What a page's lists say about one record.
function test_seo_record_breadcrumb_page_mark()
{
	$own = array('shows' => true, 'section' => true);
	$other = array('shows' => false, 'section' => false);
	$all = array('shows' => true, 'section' => null);
	$none = array('shows' => false, 'section' => null);

	pg_assert_same(array('shows' => true, 'section' => true), pg_record_list_page_mark(array($own, $all)), 'its section, with the most read beside it');
	pg_assert_same(array('shows' => false, 'section' => false), pg_record_list_page_mark(array($other, $all)), 'another section, with the most read beside it');
	pg_assert_same(array('shows' => true, 'section' => false), pg_record_list_page_mark(array($own, $other)), 'a page of several sections');
	pg_assert_same(array('shows' => true, 'section' => true), pg_record_list_page_mark(array($own, array('shows' => false, 'section' => true))), 'an older article of the section');
	pg_assert_same(array('shows' => true, 'section' => false), pg_record_list_page_mark(array($all)), 'a list of everything');
	pg_assert_same(array('shows' => false, 'section' => false), pg_record_list_page_mark(array($none)));
	pg_assert_same(array('shows' => false, 'section' => false), pg_record_list_page_mark(array()));
}

// Only a fixed value on the category field names a section.
function test_seo_record_breadcrumb_section_filters()
{
	$row = function ($field, $operator, $value, $dynamic = '') {
		return array('field' => $field, 'operator' => $operator, 'value' => $value, 'dynamic_value' => $dynamic);
	};
	$sports = $row('Section', 'is equal to', 'Sports');

	pg_assert_same(array($sports), pg_record_list_section_filters(array($row('status', 'is equal to', 'Published'), $sports), 'section'));
	pg_assert_same(array(), pg_record_list_section_filters(array($row('section', 'is not equal to', 'Sports')), 'section'), 'leaves one out');
	pg_assert_same(array(), pg_record_list_section_filters(array($row('section', 'is equal to', '', 'url parameter')), 'section'), 'from the address');
	pg_assert_same(array(), pg_record_list_section_filters(array($sports), ''), 'a form without a category field');
}

// A list that differs by visitor or by the shown record places no record.
function test_seo_record_breadcrumb_same_for_all()
{
	$list = function ($dynamic, $value = '', $extra = array()) {
		return $extra + array('regionType' => 'form_list_view', 'filters' => array(
			array('field' => 'section', 'operator' => 'is equal to', 'value' => $value, 'dynamic_value' => $dynamic)));
	};

	pg_assert_true(pg_record_list_same_for_all(array('regionType' => 'form_list_view')));
	pg_assert_true(pg_record_list_same_for_all($list('', 'Sports')));
	pg_assert_true(pg_record_list_same_for_all($list('url parameter')));
	pg_assert_true(pg_record_list_same_for_all($list('viewer', 'Sports')), 'a fixed value wins');
	pg_assert_false(pg_record_list_same_for_all($list('viewer')));
	pg_assert_false(pg_record_list_same_for_all($list('shown record')));
	pg_assert_false(pg_record_list_same_for_all($list('', 'Sports', array('viewer_filter' => 1))));
	pg_assert_false(pg_record_list_same_for_all($list('', 'Sports', array('access_control' => 'logged_in'))));
}

// The feed's channel names no record and keeps the order without one.
function test_seo_record_breadcrumb_feed_channel_asks_no_record()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_contains('$list = pg_record_list_page((int)$record_page_id);', $source);
}
