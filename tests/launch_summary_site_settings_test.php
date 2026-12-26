<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the agency summary's drawer outside the set-up card: the
 * "Agency summary" button in Site Settings > Appearance > Dashboard
 * (includes/settings/appearance.php), the drawer on every panel screen
 * (assets/js/pg_launch_summary.js in backend.min.js), the bell line's
 * #launch-summary with or without the card, and the texts the first read
 * brings (pg_launch_summary_labels(), panel action launch_summary).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');

function launch_summary_site_settings_test_file($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// Once "Set up your site" was hidden or closed itself, the drawer had no
// place: a text answer could not be read and the link could not be
// withdrawn. Site Settings > Appearance draws an "Agency summary" button for an
// administrator, in the block the purpose and the card's switch are drawn in.
function test_launch_summary_site_settings_button_for_role_0()
{
	$general = launch_summary_site_settings_test_file('includes/settings/appearance.php');

	$start = strpos($general, "if ((int) \$user['role'] === 0) {");
	$end = strpos($general, 'if ($dashboard_appearance_ready) {');
	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end), 'the administrator block is found');

	$block = substr($general, $start, $end - $start);
	pg_assert_contains('data-pg-launch-summary', $block, 'the button is in the administrator block');
	pg_assert_contains("h(lang('Agency summary'))", $block, 'named as the card\'s menu names it');
	pg_assert_same(1, substr_count($general, 'data-pg-launch-summary'), 'drawn once, nowhere else');
	pg_assert_true(strpos($block, "\$dashboard_launch['closed']") < strpos($block, 'data-pg-launch-summary'), 'drawn after the card\'s switch');
	pg_assert_same(false, strpos($block, "if (!\$dashboard_launch['closed'])"), 'not hidden with the card');
}

// The drawer runs on every panel screen, since Site Settings opens over any
// of them and the old dashboard has no card script.
function test_launch_summary_site_settings_drawer_in_backend_bundle()
{
	$bundles = pg_js_bundles();

	pg_assert_true(in_array('assets/js/pg_launch_summary.js', $bundles['assets/js/backend.min.js'], true), 'in the panel\'s own bundle');
	pg_assert_true(!in_array('assets/js/pg_launch_summary.js', $bundles['assets/js/pg_dash.min.js'], true), 'not in the dashboard\'s');
}

// One drawer: the card's menu opens the shared one with its texts, and the
// card's script keeps no drawer or hash handler of its own, so the bell
// line on the dashboard opens one drawer, not two.
function test_launch_summary_site_settings_card_uses_shared_drawer()
{
	$card = launch_summary_site_settings_test_file('assets/js/pg_dash_cards_launch.js');
	$js = launch_summary_site_settings_test_file('assets/js/pg_launch_summary.js');

	pg_assert_contains('window.pgLaunchSummary(labels);', $card, 'the card\'s menu opens the shared drawer');
	pg_assert_same(false, strpos($card, 'function summaryDrawer('), 'no second drawer in the card');
	pg_assert_same(false, strpos($card, '#launch-summary'), 'no hash handler in the card');
	pg_assert_same(1, substr_count($js, 'function summaryDrawer('), 'one drawer');
	pg_assert_contains('window.pgLaunchSummary = function (labels, done) {', $js, 'opened by name');
}

// The bell line's welcome.php#launch-summary opens the drawer on arrival and
// on a hash change, whether the card is drawn or not; the button reads the
// data first, disabled only while it does.
function test_launch_summary_site_settings_hash_and_button_open()
{
	$js = launch_summary_site_settings_test_file('assets/js/pg_launch_summary.js');

	pg_assert_true((bool) preg_match('/function fromHash\(\) \{\s*if \(window\.location\.hash === "#launch-summary" && !document\.getElementById\("pg_launch_summary"\)\) \{\s*window\.pgLaunchSummary\(\);/', $js), 'the hash opens the drawer once');
	pg_assert_contains('document.addEventListener("DOMContentLoaded", fromHash);', $js, 'on arrival');
	pg_assert_contains('window.addEventListener("hashchange", fromHash);', $js, 'on a hash change');
	pg_assert_contains('closest("[data-pg-launch-summary]")', $js, 'the Site Settings button');
	pg_assert_true((bool) preg_match('/button\.disabled = true;\s*window\.pgLaunchSummary\(null, function \(\) \{\s*button\.disabled = false;/', $js), 'enabled again on every path');

	$bell = pg_launch_summary_bell_display(array('title' => 'Logo', 'form_id' => 0));
	pg_assert_same('welcome.php#launch-summary', $bell['url'], 'a text answer\'s bell line');
	$bell = pg_launch_summary_bell_display(array('title' => 'Logo', 'form_id' => 2));
	pg_assert_same('welcome.php#launch-summary', $bell['url'], 'a file answer\'s bell line');
}

// Opened from Site Settings or the bell, the drawer has no card to take its
// texts from: the first read brings them, and every text the drawer uses is
// one of them.
function test_launch_summary_site_settings_labels_cover_drawer()
{
	$labels = pg_launch_summary_labels();
	$js = launch_summary_site_settings_test_file('assets/js/pg_launch_summary.js');

	preg_match_all('/\blabels\.([a-z_]+)/', $js, $used);
	$missing = array_values(array_diff(array_unique($used[1]), array_keys($labels)));
	pg_assert_same(array(), $missing, 'every drawer text is sent');

	$card = launch_summary_site_settings_test_card_keys();
	pg_assert_same(array(), array_values(array_diff(array_keys($labels), $card)), 'the card still sends them');

	$panel = launch_summary_site_settings_test_file('includes/panel/dashboard.php');
	pg_assert_true((bool) preg_match("/if \(\\\$op === 'get'\) \{\s*\\\$answer\['labels'\] = pg_launch_summary_labels\(\);/", $panel), 'the first read brings the texts');
}

// The card's label keys, read without the dashboard's gates.
function launch_summary_site_settings_test_card_keys()
{
	if (!function_exists('pg_dashboard_v2_launch_labels')) {
		if (!defined('PG_DASHBOARD_V2')) {
			define('PG_DASHBOARD_V2', true);
		}
		require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/launch.php');
	}

	return array_keys(pg_dashboard_v2_launch_labels());
}
