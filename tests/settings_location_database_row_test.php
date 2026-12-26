<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Visitors and privacy > Location database: the note and its
 * download button are drawn in that row alone, the Countries and Automatic
 * Language Redirect cards keep one line that leads there, old anchors land on
 * the row and the search finds it by the words of the two old places.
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

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/geo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_settings_fold.php');

function settings_location_database_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_settings_location_database_note_is_drawn_once()
{
	$drawn = array();
	$answered = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/settings/*.php') as $file) {
		$source = (string) pg_test_read_source($file);

		if (strpos($source, 'pg_geo_settings_note(') !== false) {
			$drawn[] = basename($file) . ' ' . substr_count($source, 'pg_geo_settings_note(');
		}

		if (strpos($source, "post_value('geo_db_refresh')") !== false) {
			$answered[] = basename($file);
		}
	}

	pg_assert_same(array('privacy.php 1'), $drawn, 'the note is drawn once, in Visitors and privacy');
	pg_assert_same(array('privacy.save.php'), $answered, 'its button is answered by the same screen');

	$privacy = settings_location_database_source('includes/settings/privacy.php');
	pg_assert_contains('<div id="pgset-location-database" class="pg-set-card">', $privacy, 'inside its own card');

	$note = pg_geo_settings_note();
	pg_assert_contains('name="geo_db_refresh"', $note, 'the button keeps its name');
	pg_assert_contains('href="https://db-ip.com"', $note, 'DB-IP is credited');
	pg_assert_contains('formaction="settings_privacy.php#pgset-location-database"', $note, 'the page path comes back to the row');
}

function test_settings_location_database_cards_lead_to_the_row()
{
	pg_assert_contains("pg_geo_settings_lead(lang('", settings_location_database_source('includes/settings/firewall.php'), 'Countries leads there');
	pg_assert_contains("pg_geo_settings_lead(lang('", settings_location_database_source('includes/settings/languages.php'), 'Automatic Language Redirect leads there');

	$none = pg_geo_settings_lead('Reads <it>.', false);
	pg_assert_contains('href="settings_privacy.php#pgset-location-database"', $none, 'the row\'s address');
	pg_assert_contains(h(lang('There is no location database yet.')), $none, 'a missing database is said in the line');
	pg_assert_contains('Reads &lt;it&gt;.', $none, 'escaped');
	pg_assert_false(strpos(pg_geo_settings_lead('Reads it.', true), h(lang('There is no location database yet.'))), 'nothing to say while there is one');

	// A setting saved there still fetches the first copy.
	foreach (array('firewall', 'languages') as $screen) {
		pg_assert_contains('pg_geo_db_refresh_for_screen($liveform, false, ', settings_location_database_source('includes/settings/' . $screen . '.save.php'), $screen . ' still fetches the first copy');
	}
}

function test_settings_location_database_anchors_and_search()
{
	$anchors = pg_settings_legacy_anchors();
	pg_assert_same(array('privacy', 'pgset-location-database'), $anchors['geo_db_refresh'] ?? null, 'a link to the old button');

	$source = settings_location_database_source('includes/settings/registry.php');
	$start = strpos($source, "\n        'privacy' => array(");
	$privacy = substr($source, $start, strpos($source, "\n        ),\n", $start) - $start);

	pg_assert_contains("'pgset-location-database' => lang('Location database')", $privacy, 'a section of Visitors and privacy');
	pg_assert_same(1, preg_match("/'pgset-location-database' => pg_settings_keywords\(lang\('([^']+)'\)\)/", $privacy, $found), 'with its search words');

	foreach (array('location', 'country', 'geo', 'geolocation', 'geo ip', 'geoblocking') as $word) {
		pg_assert_true(in_array($word, explode(', ', $found[1]), true), 'found by "' . $word . '"');
	}
}

function test_settings_location_database_line_and_pill()
{
	pg_assert_true(in_array('location-database', pg_privacy_fold_order(), true), 'a row of the pane');
	pg_assert_same(lang('Location database'), pg_privacy_fold_face('location-database')['name'], 'its name');

	$ready = pg_privacy_fold_location_database('2026-12', '25.12.2026', true);
	pg_assert_same(lang(array('string' => 'List of {var:1} · downloaded on {var:2}', 'vars' => array('2026-12', '25.12.2026'))), $ready['line'], 'the list\'s month and its day');
	pg_assert_same(array(lang('Ready'), 'pg-tone-teal'), $ready['pill'], 'ready');

	$idle = pg_privacy_fold_location_database('', '', false);
	pg_assert_same(lang('Not downloaded; no setting needs it yet'), $idle['line'], 'none, and none needed');
	pg_assert_same(array(lang('Not ready'), 'pg-tone-gray'), $idle['pill'], 'grey while nothing needs it');

	$waiting = pg_privacy_fold_location_database('', '', true);
	pg_assert_same(lang('Not downloaded, and a setting needs it'), $waiting['line'], 'none, though one is needed');
	pg_assert_same(array(lang('Not ready'), 'pg-tone-amber'), $waiting['pill'], 'amber while a setting waits for it');
	pg_assert_false($waiting['attention'], 'the job fetches it by itself');
}

function test_settings_location_database_failed_download()
{
	$text = pg_geo_db_refresh_message(array('status' => 'failed', 'version' => '', 'reason' => 'The folder is not writable.'))['text'];
	pg_assert_contains('The folder is not writable', $text, 'the reason');
	pg_assert_false(strpos($text, '..'), 'one full stop after it');

	// The warning is read at the top; the row the button stands in stays open.
	pg_assert_contains("if (caution) {\n                load(pane, { scroll: 0, folds: place.folds, drawer: '', drawerScroll: 0 })", str_replace("\r\n", "\n", settings_location_database_source('assets/js/backend.src.js')), 'a save with a warning keeps the open row');
}
