<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names "Where used" searches (a binned row's own name, a
 * file name written URL-encoded), the screens a calendar event or an e-mail
 * campaign hit links to, and the sources a file's answer reads
 * (includes/explorer/handle_file_usage.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// A row in the Recycle Bin is searched by the name content carries, not by
// its parked one; another row's prefix is not stripped.
function test_file_usage_search_name_of_a_binned_row()
{
	pg_assert_same('logo.png', pg_explorer_usage_search_name('pgbin_12_logo.png', 12), 'a parked file');
	pg_assert_same('about', pg_explorer_usage_search_name('pgbin_7_about', '7'), 'a parked page');
	pg_assert_same('logo.png', pg_explorer_usage_search_name('logo.png', 12), 'not parked');
	pg_assert_same('pgbin_9_logo.png', pg_explorer_usage_search_name('pgbin_9_logo.png', 12), 'another row\'s prefix');
}

// The stored name and the ways an editor encodes it, each once.
function test_file_usage_name_forms()
{
	pg_assert_same(array('logo.png'), pg_explorer_file_usage_name_forms('logo.png'), 'a plain name');
	pg_assert_same(array('my photo.jpg', 'my%20photo.jpg'), pg_explorer_file_usage_name_forms('my photo.jpg'), 'a space');
	pg_assert_same(array('a b (1).jpg', 'a%20b%20(1).jpg', 'a%20b%20%281%29.jpg'), pg_explorer_file_usage_name_forms('a b (1).jpg'), 'a space and parentheses');
	pg_assert_same(array('a+b.jpg', 'a%2Bb.jpg'), pg_explorer_file_usage_name_forms('a+b.jpg'), 'a plus');
	pg_assert_same(array(), pg_explorer_file_usage_name_forms(''), 'no name');
}

// Edit Calendar Event's rule: Managers always; a role-3 user with the
// calendars right and a calendar of the event, and for a published event
// the right to publish.
function test_file_usage_event_open()
{
	pg_assert_true(pg_explorer_usage_event_open(2, false, false, false, true), 'manager');
	pg_assert_true(pg_explorer_usage_event_open(3, true, true, false, false), 'an unpublished event of their calendar');
	pg_assert_false(pg_explorer_usage_event_open(3, true, false, true, false), 'another calendar');
	pg_assert_false(pg_explorer_usage_event_open(3, true, true, false, true), 'published, no publish right');
	pg_assert_true(pg_explorer_usage_event_open(3, true, true, true, true), 'published, with the publish right');
	pg_assert_false(pg_explorer_usage_event_open(3, false, true, true, false), 'no calendars right');
}

// Edit E-mail Campaign's rule: Managers always; a role-3 user with the
// e-mail right only on a campaign they created.
function test_file_usage_campaign_open()
{
	pg_assert_true(pg_explorer_usage_campaign_open(1, false, 5, 9), 'designer');
	pg_assert_true(pg_explorer_usage_campaign_open(3, true, 9, 9), 'their own campaign');
	pg_assert_false(pg_explorer_usage_campaign_open(3, true, 5, 9), 'another\'s campaign');
	pg_assert_false(pg_explorer_usage_campaign_open(3, false, 9, 9), 'no e-mail right');
	pg_assert_false(pg_explorer_usage_campaign_open(3, true, 0, 0), 'no user');
}

// The handler searches the binned row's own name in every form, and reads
// the page's meta tags and structured data, event descriptions and campaign
// bodies, each linked by its screen's rule.
function test_file_usage_reads_its_sources()
{
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');

	pg_assert_contains("\$usage_name = pg_explorer_usage_search_name(\$usage_file['name'], \$usage_file['id']);", $handler, 'the binned file\'s own name');
	pg_assert_contains('foreach (pg_explorer_file_usage_name_forms($usage_name) as $usage_form)', $handler, 'every form of the name');
	pg_assert_contains("array('page_tree_code', 'page_tree_json', 'page_meta_tags', 'custom_jsonld')", $handler, 'page meta tags and structured data');
	pg_assert_contains("\$usage_columns('calendar_events', array('full_description'))", $handler, 'event descriptions');
	pg_assert_contains("\$usage_columns('email_campaigns', array('body'))", $handler, 'campaign bodies');
	pg_assert_contains("\$open ? ('edit_calendar_event.php?id='", $handler, 'events linked by their rule');
	pg_assert_contains("\$open ? ('edit_email_campaign.php?id='", $handler, 'campaigns linked by their rule');
}
