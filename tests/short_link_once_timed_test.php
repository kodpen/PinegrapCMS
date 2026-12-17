<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one-time and timed short links (includes/fn/short_link_redirects.php):
 * which links close, and which requests may spend a one-time link.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_short_link_once_timed_closes_for_once_and_timed_only()
{
	pg_assert_same(false, pg_short_link_closes(array('link_mode' => 'permanent', 'expires_at' => '0')), 'permanent');
	pg_assert_same(false, pg_short_link_closes(array()), 'a row from before the step');
	pg_assert_same(true, pg_short_link_closes(array('link_mode' => 'once', 'expires_at' => '0')), 'one-time');
	pg_assert_same(true, pg_short_link_closes(array('link_mode' => 'timed', 'expires_at' => '1900000000')), 'timed');
	pg_assert_same(true, pg_short_link_closes(array('link_mode' => 'permanent', 'expires_at' => '1900000000')), 'an end time on any link');
}

function test_short_link_once_timed_a_person_spends_the_link()
{
	pg_assert_same('person', pg_short_link_visit_kind('GET', array(), 'human'), 'a plain GET');
	pg_assert_same('person', pg_short_link_visit_kind('get', array('HTTP_SEC_PURPOSE' => ''), 'human'), 'an empty purpose');
}

function test_short_link_once_timed_a_bot_or_head_only_previews()
{
	pg_assert_same('preview', pg_short_link_visit_kind('HEAD', array(), 'human'), 'HEAD');
	pg_assert_same('preview', pg_short_link_visit_kind('POST', array(), 'human'), 'POST');
	pg_assert_same('preview', pg_short_link_visit_kind('GET', array(), 'good'), 'a link unfurler');
	pg_assert_same('preview', pg_short_link_visit_kind('GET', array(), 'empty'), 'no user agent');
}

function test_short_link_once_timed_a_browser_prefetch_spends_nothing()
{
	pg_assert_same('prefetch', pg_short_link_visit_kind('GET', array('HTTP_SEC_PURPOSE' => 'prefetch'), 'human'), 'speculation rules prefetch');
	pg_assert_same('prefetch', pg_short_link_visit_kind('GET', array('HTTP_SEC_PURPOSE' => 'prefetch;prerender'), 'human'), 'prerender');
	pg_assert_same('prefetch', pg_short_link_visit_kind('GET', array('HTTP_PURPOSE' => 'prefetch'), 'human'), 'link rel=prefetch');
	pg_assert_same('prefetch', pg_short_link_visit_kind('GET', array('HTTP_X_MOZ' => 'prefetch'), 'human'), 'Firefox');
	pg_assert_same('prefetch', pg_short_link_visit_kind('GET', array('HTTP_X_PURPOSE' => 'preview'), 'human'), 'Safari top sites');
}
