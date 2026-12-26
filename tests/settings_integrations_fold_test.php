<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Integrations as folded rows: each row's line of state and
 * pill, the rows' order and faces, "Related screens" as a group of quiet
 * links under the rows, the switches as pg-switch rows, Google reviews as a
 * connect row, and the names that stay (card ids, field names, the save).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/integrations_settings_fold.php');

function settings_integrations_fold_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_settings_integrations_fold_order_and_faces()
{
	pg_assert_same(array('api', 'api-storage', 'google-reviews'), pg_integrations_fold_order(), 'the three rows; Related screens is no row');

	pg_assert_same(array('name' => lang('Application API'), 'icon' => 'bi-plug', 'tone' => 'pg-tone-teal'), pg_integrations_fold_face('api'));
	pg_assert_same(array('name' => lang('Uploads and logs'), 'icon' => 'bi-cloud-arrow-up', 'tone' => 'pg-tone-blue'), pg_integrations_fold_face('api-storage'));
	pg_assert_same(array('name' => lang('Google reviews'), 'icon' => 'bi-star', 'tone' => 'pg-tone-amber'), pg_integrations_fold_face('google-reviews'));
}

function test_settings_integrations_fold_api_line()
{
	$all = pg_integrations_fold_api(true, true, true, true);
	pg_assert_same(lang('On') . ' · ' . lang('HTTPS required') . ' · ' . lang('team devices may sign in'), $all['line'], 'on, with what else is on');
	pg_assert_same(null, $all['pill'], 'no pill: the line says it');
	pg_assert_same(false, $all['attention']);

	pg_assert_same(lang('On'), pg_integrations_fold_api(true, true, false, false)['line'], 'on alone');
	pg_assert_same(lang('On') . ' · ' . lang('team devices may sign in'), pg_integrations_fold_api(true, true, false, true)['line'], 'devices without HTTPS');
	pg_assert_same(lang('Off'), pg_integrations_fold_api(true, false, true, true)['line'], 'off says nothing of the rest');
	pg_assert_same(lang('Arrives with the 2026.4.4 upgrade'), pg_integrations_fold_api(false, false, false, false)['line'], 'before the upgrade');
}

function test_settings_integrations_fold_storage_line()
{
	$named = pg_integrations_fold_storage(true, 'API uploads', 90);
	pg_assert_same(lang(array('string' => 'Uploads go to {var:1}', 'vars' => '"API uploads"')) . ' · ' . lang(array('string' => 'the log is kept {var:1} day{suffix:1}', 'vars' => 90, 'suffix' => array('s'))), $named['line']);
	pg_assert_same(null, $named['pill']);

	$none = pg_integrations_fold_storage(true, '', 1);
	pg_assert_same(lang('No upload folder chosen') . ' · ' . lang(array('string' => 'the log is kept {var:1} day{suffix:1}', 'vars' => 1, 'suffix' => array(''))), $none['line'], 'no folder, one day');

	pg_assert_same(lang('Arrives with the 2026.4.4 upgrade'), pg_integrations_fold_storage(false, 'x', 90)['line'], 'before the upgrade');
}

function test_settings_integrations_fold_reviews_line()
{
	$on = pg_integrations_fold_reviews(true);
	$off = pg_integrations_fold_reviews(false);

	pg_assert_same(lang('Shown by the Google Reviews widget'), $on['line']);
	pg_assert_same(array(lang('Connected'), 'pg-tone-teal'), $on['pill']);
	pg_assert_same(lang('Type the Places API key in Connections'), $off['line']);
	pg_assert_same(array(lang('Not connected'), 'pg-tone-gray'), $off['pill']);
	pg_assert_same(false, $off['attention'], 'an unused widget is no fault');
}

function test_settings_integrations_fold_links_are_a_group()
{
	$html = pg_integrations_settings_links_html(array(
		array('label' => 'Application Access', 'icon' => 'bi-key', 'url' => 'api_settings.php'),
		array('label' => 'Connected accounts', 'icon' => 'bi-cloud-check', 'url' => 'connections.php?a=1&b=2'),
	));

	pg_assert_contains('id="pgset-integration-links"', $html, 'the card id stays');
	pg_assert_contains('pg-group-label', $html, 'a group label');
	pg_assert_contains(h(lang('Related screens')), $html);
	pg_assert_same(2, substr_count($html, 'pg-button pg-button-quiet pg-button-sm'), 'one quiet button a screen');
	pg_assert_contains('href="connections.php?a=1&amp;b=2"', $html, 'escaped');
	pg_assert_same(false, strpos($html, 'pg-set-fold'), 'not a folded row');
	pg_assert_same('', pg_integrations_settings_links_html(array()), 'nothing when no screen may be opened');
}

function test_settings_integrations_fold_pane_source()
{
	$api = settings_integrations_fold_test_source('includes/settings/api.php');

	pg_assert_contains('pg_settings_fold($integrations_rows)', $api, 'drawn through the fold');
	pg_assert_contains('pg_integrations_settings_links_html(pg_settings_integration_links($user))', $api, 'the links under the rows');
	pg_assert_same(false, strpos($api, 'class="switch"'), 'no old switch left');

	foreach (array('pgset-api', 'pgset-api-storage', 'pgset-google-reviews') as $id) {
		pg_assert_contains('id="' . $id . '"', $api, $id . ' stays');
	}

	foreach (array('api_enabled', 'api_require_https', 'api_openapi_public', 'api_team_devices', 'api_upload_folder_id', 'api_log_retention_days') as $name) {
		pg_assert_contains("'" . $name . "'", $api . settings_integrations_fold_test_source('includes/settings/api.save.php'), $name . ' is drawn and saved');
	}

	pg_assert_contains('api_settings.php', $api, 'the Application Access link at the end of the first row');
}

// The three switches under the first are hidden while it is off, never
// disabled, so a save keeps what they hold.
function test_settings_integrations_fold_switches_hidden_not_disabled()
{
	$api = settings_integrations_fold_test_source('includes/settings/api.php');

	pg_assert_contains('id="api_switches_more"', $api);
	pg_assert_contains('classList.toggle("d-none", !master.checked)', $api);
	pg_assert_same(false, strpos($api, '.disabled ='), 'never disabled');
}

function test_settings_integrations_fold_reviews_connect_row()
{
	$on = pg_grev_settings_connection_html(true);
	$off = pg_grev_settings_connection_html(false);

	pg_assert_contains('connections-row', $on, 'drawn as a connect row');
	pg_assert_contains('pg-icon-tile', $on, 'with its tile');
	pg_assert_contains(h(lang('Manage in Connections')), $on);
	pg_assert_contains(h(lang('Connect in Connections')), $off);
	pg_assert_same(false, strpos($on . $off, 'fw-semibold'), 'the old markup is gone');
}

// A folder chosen once and since moved into the Recycle Bin or the Workspace
// is refused by the pane's save, and in the bin takes no uploads: the row
// names it without saying that they go there, and opens.
function test_settings_integrations_fold_storage_folder_no_longer_offered()
{
	$moved = pg_integrations_fold_storage(true, 'Old uploads', 30, false);

	pg_assert_same(0, strpos($moved['line'], '"Old uploads" ' . lang('(no longer offered)') . ' · '), 'the line names the refused folder, not where uploads go');
	pg_assert_same(array(lang('Choose another folder'), 'pg-tone-amber'), $moved['pill']);
	pg_assert_same(true, $moved['attention'], 'the row opens: the save refuses it');

	$kept = pg_integrations_fold_storage(true, 'API uploads', 30, true);
	pg_assert_same(null, $kept['pill']);
	pg_assert_same(false, $kept['attention']);
	pg_assert_same(false, strpos($kept['line'], lang('(no longer offered)')));
}

// A stored retention under one day is purged as 30 days
// (includes/api/maintenance.php), so the line says 30.
function test_settings_integrations_fold_storage_days_as_purged()
{
	$zero = pg_integrations_fold_storage(true, '', 0);

	pg_assert_contains(lang(array('string' => 'the log is kept {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))), $zero['line'], '0 is kept as 30 days');
}

// Set up, but Google's last answer was a failure: the widget shows nothing
// new and the row must not read Connected.
function test_settings_integrations_fold_reviews_failing()
{
	pg_assert_same(false, pg_integrations_fold_reviews_failing(array()), 'nothing read yet');
	pg_assert_same(false, pg_integrations_fold_reviews_failing(array('en' => array('logged' => false, 'fetched_at' => 1))), 'the last read worked');
	pg_assert_same(true, pg_integrations_fold_reviews_failing(array('en' => array('logged' => false), 'tr' => array('logged' => true))), 'one language fails');
	pg_assert_same(false, pg_integrations_fold_reviews_failing(array('en' => 'junk')), 'a broken entry is no failure');

	$failing = pg_integrations_fold_reviews(true, true);
	pg_assert_same(lang('Google could not be read: see the activity log'), $failing['line']);
	pg_assert_same(array(lang('Cannot be read'), 'pg-tone-amber'), $failing['pill']);
	pg_assert_same(true, $failing['attention']);

	pg_assert_same(array(lang('Not connected'), 'pg-tone-gray'), pg_integrations_fold_reviews(false, true)['pill'], 'not connected wins');
	pg_assert_same(array(lang('Connected'), 'pg-tone-teal'), pg_integrations_fold_reviews(true, false)['pill']);
}

// The search of the settings dialog names a card as its row does.
function test_settings_search_names_a_card_as_its_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/languages_settings_fold.php');

	$registry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	$named = array();

	foreach (pg_integrations_fold_order() as $key) {
		$named[$key] = array('integrations_settings_fold.php', pg_integrations_fold_face($key)['name']);
	}

	foreach (pg_languages_fold_order() as $key) {
		$named[$key] = array('languages_settings_fold.php', pg_languages_fold_face($key)['name']);
	}

	foreach ($named as $key => $row) {
		pg_assert_same(1, preg_match("/'pgset-" . $key . "'\s*=> lang\('([^']+)'\),/", $registry, $found), $key . ' is a section');
		pg_assert_same($row[1], lang($found[1]), $key . ': one name');
	}
}
