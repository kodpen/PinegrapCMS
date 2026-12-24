<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dates an article's share card, structured data and sitemap
 * line name (includes/fn/record_live_time.php): the moment a post planned
 * ahead went live, by the rule of the Fediverse posts, and a change date that
 * never lies before it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _article_published_filter($field, $dynamic = 'current date and time')
{
	return array('field' => $field, 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => $dynamic);
}

function test_article_published_when_it_went_live()
{
	$sent = strtotime('2026-12-13 10:00:00');
	$live = array(_article_published_filter('publish_date'));

	pg_assert_same(strtotime('2026-12-21 08:00:00'), pg_record_published($sent, '2026-12-21 08:00', $live), 'planned ahead');
	pg_assert_same(strtotime('2026-12-28 08:00:00'), pg_record_published($sent, '2026-12-28 08:00', $live), 'moved to a later day after it was live');
	pg_assert_same($sent, pg_record_published($sent, '2026-12-01 08:00', $live), 'an earlier date typed');
	pg_assert_same($sent, pg_record_published($sent, '', $live), 'no date');
	pg_assert_same($sent, pg_record_published($sent, '2026-12-21 08:00', array()), 'nothing holds it back');
	pg_assert_same($sent, pg_record_published($sent, '2026-12-21 08:00', array($live[0], _article_published_filter('embargo'))), 'two answers');
	pg_assert_same(strtotime('2026-12-21 00:00:00'), pg_record_published($sent, '2026-12-21', array(_article_published_filter('publish_date', 'current date'))), 'a day alone opens at the midnight of the site');
}

// The Fediverse, the share card and the structured data ask one function.
function test_article_published_is_the_fediverse_rule()
{
	$sent = strtotime('2026-12-13 10:00:00');
	$live = array(_article_published_filter('publish_date'));

	foreach (array('2026-12-21 08:00', '2026-12-01 08:00', '', 'soon') as $value) {
		pg_assert_same(pg_ap_record_published($sent, $value, $live), pg_record_published($sent, $value, $live), var_export($value, true));
	}
}

// A form without such a filter reads nothing and keeps the day it was sent.
function test_article_published_reads_nothing_without_a_date_filter()
{
	pg_assert_same(0, pg_record_published_field_id(12, array()));
	pg_assert_same(1700000000, pg_record_published_at(5, 12, '1700000000', array()));
}

function test_article_modified_never_before_published()
{
	pg_assert_same(200, pg_record_modified_after(100, 200), 'last saved before it went live');
	pg_assert_same(300, pg_record_modified_after(300, 200), 'changed afterwards');
	pg_assert_same(0, pg_record_modified_after(0, 200), 'a date not known stays unknown');
}

function test_article_published_is_what_the_page_and_the_sitemap_write()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains("'published' => \$pg_blog_published,", $page, 'the share card and the structured data');
	pg_assert_contains("\$pg_blog_published = pg_record_published_at(", $page);
	pg_assert_false(strpos($page, "'published' => (int) \$pg_blog_form['submitted_timestamp']"), 'not the day it was sent');

	$sitemap = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');
	pg_assert_contains("pg_record_modified_after(\$record['last_modified_timestamp'], pg_record_published(", $sitemap);
}
