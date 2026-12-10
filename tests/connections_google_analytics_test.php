<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Google Analytics on Connections: the Google tag (switch, ID,
 * analytics address) and the GA4 figures are set on Google Analytics' page
 * under the gate of Site Settings › Visitors and privacy they came from; the
 * Visitor Tracking card shows the connection and leads there; the registry
 * row and the old anchors follow the move.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_centre.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_inventory.php');

function connections_google_analytics_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_connections_google_analytics_tag_input()
{
	$taken = pg_ga_tag_input(array('google_analytics' => '1', 'google_analytics_web_property_id' => ' G-ABC123 ', 'stats_url' => ' https://analytics.google.com/ '));
	pg_assert_same(array(), $taken['errors'], 'a tag ID and an address are taken');
	pg_assert_same(array('google_analytics' => 1, 'google_analytics_web_property_id' => 'G-ABC123', 'stats_url' => 'https://analytics.google.com/'), $taken['values'], 'as the tag and the menu print them');

	$off = pg_ga_tag_input(array());
	pg_assert_same(array(), $off['errors'], 'nothing typed is no error');
	pg_assert_same(array('google_analytics' => 0, 'google_analytics_web_property_id' => '', 'stats_url' => ''), $off['values'], 'the switch off, both empty');

	$bad = pg_ga_tag_input(array('google_analytics' => '1', 'google_analytics_web_property_id' => 'G-1"><script>', 'stats_url' => 'javascript:alert(1)'));
	pg_assert_same(array('google_analytics_web_property_id', 'stats_url'), array_keys($bad['errors']), 'each refused in its own format');

	$array = pg_ga_tag_input(array('google_analytics_web_property_id' => array('G-1'), 'stats_url' => array('x')));
	pg_assert_same(array(), $array['errors'], 'a posted array is read as empty');
}

function test_connections_google_analytics_page_card_keeps_the_privacy_gate()
{
	pg_assert_same(array('status', 'details', 'uses'), pg_connections_screen_page_cards('google_analytics', array('manager' => true, 'privacy' => true)), 'who may open Visitors and privacy sets the tag');
	pg_assert_same(array('status', 'uses'), pg_connections_screen_page_cards('google_analytics', array('manager' => true, 'privacy' => false)), 'a manager without it sees no tag');
	pg_assert_same(array('status', 'uses'), pg_connections_screen_page_cards('search_console', array('privacy' => true)), 'only Google Analytics takes the privacy gate');

	$screen = connections_google_analytics_test_source('connections.php');
	pg_assert_contains("return pg_settings_may_open('privacy', \$user);", $screen, 'the gate is the Visitors and privacy category');
	pg_assert_contains("in_array(\$action, array('ga_tag_save', 'ga_figures'), true) && connections_privacy_may_manage(\$user)", $screen, 'the write checks the gate');
}

function test_connections_google_analytics_registry_and_anchors_follow_the_move()
{
	$registry = pg_connections_registry();

	pg_assert_same('connections.php', $registry['google_analytics']['place'], 'its place is Connections');
	pg_assert_same('#settings/privacy/pgset-analytics', $registry['google_analytics']['found_at'], 'the Visitor Tracking card still finds it');
	pg_assert_same(92, pg_connections_count(), 'the figure stays');

	$anchors = pg_settings_legacy_anchors();

	foreach (array('google_analytics', 'google_analytics_web_property_id', 'stats_url', 'ga_property') as $field) {
		pg_assert_same(array('privacy', 'pgset-analytics'), $anchors[$field], 'an old link to ' . $field . ' lands on the Visitor Tracking card');
	}
}

function test_connections_google_analytics_card_shows_the_connection()
{
	$card = connections_google_analytics_test_source('includes/settings/privacy.php');
	$save = connections_google_analytics_test_source('includes/settings/privacy.save.php');

	foreach (array('google_analytics', 'google_analytics_web_property_id', 'stats_url', 'ga_property') as $field) {
		pg_assert_false(strpos($card, 'name="' . $field . '"') !== false, 'the card no longer types ' . $field);
		pg_assert_false(strpos($save, $field . ' = ') !== false, 'the card\'s save cannot empty ' . $field);
	}

	pg_assert_contains('id="pgsub-google-analytics"', $card, 'the card shows the connection');
	pg_assert_contains("pg_connections_lead_url('google_analytics', 'privacy', 'pgset-analytics')", $card, 'and leads to its page, and back');
	pg_assert_contains("lang('Manage in Connections')", $card, 'with Manage in Connections');
	pg_assert_contains('pg_ga_two_part_state($google_analytics_connected, pg_ga_figures_state())', $card, 'the card names the tag and the figures');
	pg_assert_contains("if (\$id === 'google_analytics') {", connections_google_analytics_test_source('connections.php'), 'the Connections row and page say the same');
	pg_assert_false(is_file(PG_FUNCTIONS_DIR . '/includes/settings/privacy_analytics.php'), 'the figures part left the card');
	pg_assert_contains('connections.php?service=google_analytics', connections_google_analytics_test_source('includes/dashboard/v2/cards/ga.php'), 'the dashboard card leads to the page');
}

// "Measure visitors who refuse cookies, without cookies": saved by the
// form's Save, left alone while the cookie notice is off (the switch is
// drawn disabled, never posted), a change writes an activity log line.
function test_connections_google_analytics_cookieless_save()
{
	pg_assert_same('1', pg_ga_cookieless_change(false, true, true), 'turned on');
	pg_assert_same('', pg_ga_cookieless_change(true, false, true), 'turned off: the row goes');
	pg_assert_same(null, pg_ga_cookieless_change(true, true, true), 'on stays on');
	pg_assert_same(null, pg_ga_cookieless_change(false, false, true), 'off stays off');
	pg_assert_same(null, pg_ga_cookieless_change(true, false, false), 'the notice off: the stored answer stays');
	pg_assert_same(null, pg_ga_cookieless_change(false, true, false), 'nor is it turned on then');

	$screen = connections_google_analytics_test_source('connections.php');
	pg_assert_contains("pg_ga_cookieless_change(pg_ga_cookieless(), !empty(\$_POST['ga_cookieless']), pg_consent_enabled())", $screen, 'the Save reads the switch');
	pg_assert_contains('name="ga_cookieless"', $screen, 'the switch is on the form');
	pg_assert_contains("(\$consent_on ? '' : ' disabled')", $screen, 'disabled while the notice is off');
	pg_assert_contains("pg_settings_link('privacy', 'pgset-cookies')", $screen, 'with a link to Cookie consent');

	$fn = connections_google_analytics_test_source('includes/fn/google_analytics.php');
	pg_assert_contains("pg_config_text_save('ga_cookieless', \$value)", $fn, 'a config_text row, no column');
	pg_assert_contains("log_activity((\$value === '1')", $fn, 'turning it writes an activity log line');
}

function test_connections_google_analytics_cookieless_lines()
{
	$tag = pg_ga_two_part_state(true, 'not_connected');
	$line = pg_privacy_fold_tracking(true, $tag, true);
	pg_assert_same(lang('Visits are recorded') . ' · Google Analytics: ' . lang('Tag on · figures not connected') . ' · ' . lang('without cookies on refusal'), $line['line'], 'the Visitor tracking row says it');
	pg_assert_same(lang('Visits are recorded') . ' · Google Analytics: ' . lang('Tag on · figures not connected'), pg_privacy_fold_tracking(true, $tag)['line'], 'off: as before');
	pg_assert_same(lang('Visits are recorded'), pg_privacy_fold_tracking(true, pg_ga_two_part_state(false, 'not_connected'), true)['line'], 'nothing set up: nothing about it');

	$rows = pg_privacy_centre_transfer_rows(array('google_analytics' => array('name' => 'Google Analytics', 'country' => 'US', 'data' => array('ip_cookie'), 'personal' => true, 'abroad' => true, 'unknown' => false, 'note' => 'Also measures the visitors who refuse cookies, without cookies')), 'strval');
	pg_assert_same('Also measures the visitors who refuse cookies, without cookies', $rows[0]['note'], 'the Privacy centre row names it');

	pg_assert_contains("\$registry['google_analytics']['note'] = 'Also measures the visitors who refuse cookies, without cookies';", connections_google_analytics_test_source('includes/fn/privacy_inventory.php'), 'while the switch acts');
	pg_assert_contains("\$states['google_analytics'] = 'connected';", connections_google_analytics_test_source('includes/fn/privacy_inventory.php'), 'the tag on is a transfer, with or without the figures\' Google account');
}
