<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Longer words than the English ones stay inside a phone's screen: a row
 * of link segments that is wider than the screen in German, Spanish or
 * French wraps, and a table of several columns scrolls in its own frame.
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

// "Aufbewahrungsregeln" and its neighbours are wider than a phone.
function test_panel_long_words_privacy_centre_views_wrap()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/privacy_requests.php');

	pg_assert_same(1, preg_match('/<nav class="([^"]*)" aria-label="\' \. h\(lang\(\'Privacy centre\'\)\)/', $source, $found), 'the views are found');
	pg_assert_true(in_array('pg-seg-wrap', explode(' ', $found[1] ?? ''), true), 'the views wrap');
}

// The groups of an SMS campaign: a name and three headed columns.
function test_panel_long_words_sms_campaign_groups_scroll_in_their_frame()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/edit_sms_campaign.php');

	preg_match_all('/(<div class="table-responsive">\s*)?<table class="table">/', $source, $tables);

	pg_assert_same(2, count($tables[0]), 'the two tables of groups');
	pg_assert_same(2, count(array_filter($tables[1])), 'each in a frame that scrolls');
}
