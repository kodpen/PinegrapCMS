<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's and the Workspace's lists of names in the order of
 * the language (pg_geo_label_compare()), so ç, ş, İ, ö, ü do not stand after
 * z: reports whose equal figures go by name, places, titles, categories,
 * projects and the lists read from the database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_scorecard.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php');

// The names the lists below are given, out of order, and the order expected.
function panel_names_test_given()
{
	return array('Zeynep', 'Şule', 'Çınar', 'İrem', 'Berk', 'Ömer', 'Ülkü');
}

function panel_names_test_expected()
{
	return array('Berk', 'Çınar', 'İrem', 'Ömer', 'Şule', 'Ülkü', 'Zeynep');
}

function test_panel_names_sales_map_ties()
{
	if (!class_exists('Collator')) {
		return;
	}

	$rows = array();

	foreach (panel_names_test_given() as $name) {
		$rows[] = array('name' => $name, 'total' => 100, 'count' => 1);
	}

	$rows[] = array('name' => 'Zonguldak', 'total' => 900, 'count' => 1);
	usort($rows, 'pg_sales_map_sort_by_total');
	pg_assert_same(array_merge(array('Zonguldak'), panel_names_test_expected()), array_column($rows, 'name'), 'the sales first, then the name');
}

function test_panel_names_volunteer_report_ties()
{
	if (!class_exists('Collator')) {
		return;
	}

	$signups = array();

	foreach (panel_names_test_given() as $index => $name) {
		$signups[] = array('shift_id' => null, 'volunteer_id' => $index + 1, 'name' => $name, 'role' => '', 'state' => 'signed', 'outcome' => '', 'cancelled' => '', 'day' => '2026-11-10', 'minutes' => 60, 'approved' => true);
	}

	$report = pg_volunteer_report_build(array(), $signups, 24, '2026-11-09', '2026-11-22');
	pg_assert_same(panel_names_test_expected(), array_values(array_column($report['volunteers'], 'name')));
}

function test_panel_names_walk_in_queue_ties()
{
	if (!class_exists('Collator')) {
		return;
	}

	$names = array_combine(range(1, 7), panel_names_test_given());
	$groups = array_fill_keys(array_keys($names), pg_waiting_report_group_new());
	pg_assert_same(panel_names_test_expected(), array_column(pg_waiting_report_lines($groups, $names), 'name'));
}

function test_panel_names_volunteer_places()
{
	if (!class_exists('Collator')) {
		return;
	}

	$shifts = array();

	foreach (panel_names_test_given() as $place) {
		$shifts[] = array('start' => '2026-11-10 09:00:00', 'place' => $place);
	}

	$shifts[] = array('start' => '2026-11-10 08:00:00', 'place' => 'Zeynep');
	pg_assert_same(panel_names_test_expected(), pg_volunteer_board_places($shifts));

	$days = pg_volunteer_board_days($shifts, '2026-11-09');
	pg_assert_same(array_merge(array('Zeynep'), panel_names_test_expected()), array_column($days['2026-11-10'], 'place'), 'the earlier shift first, then the place');
}

function test_panel_names_messages_of_one_moment()
{
	if (!class_exists('Collator')) {
		return;
	}

	$at = mktime(9, 0, 0, 11, 10, 2026);
	$entries = array();

	foreach (panel_names_test_given() as $title) {
		$entries[] = array('kind' => 'mail', 'at' => $at, 'title' => $title, 'url' => '', 'groups' => array(), 'clash' => array());
	}

	$out = pg_messages_calendar_bucket($entries, pg_messages_calendar_days('week', '2026-11-10', '2026-11-10'));
	pg_assert_same(panel_names_test_expected(), array_column($out['2026-11-10']['09'], 'title'));
}

function test_panel_names_library_groups_and_deposit_products()
{
	if (!class_exists('Collator')) {
		return;
	}

	$items = array();

	foreach (array_merge(panel_names_test_given(), array('Depo 10', 'Depo 2')) as $group) {
		$items[] = array('group' => $group);
	}

	pg_assert_same(array('Berk', 'Çınar', 'Depo 2', 'Depo 10', 'İrem', 'Ömer', 'Şule', 'Ülkü', 'Zeynep'), pg_library_groups($items), 'a number counts by its size');

	$products = array_combine(range(1, 7), panel_names_test_given());
	pg_assert_same(panel_names_test_expected(), array_values(pg_booking_settings_deposit_merge(array(), $products)));
}

function test_panel_names_application_categories()
{
	if (!class_exists('Collator')) {
		return;
	}

	$entries = array();

	foreach (panel_names_test_given() as $category) {
		$entries[] = array('round' => 1, 'category' => $category, 'eligible' => 1, 'shortlisted' => 0, 'decision' => 0, 'sent' => 0);
	}

	pg_assert_same(panel_names_test_expected(), array_column(pg_application_report_states($entries), 'category'));
}

function test_panel_names_delivery_scorecard_ties()
{
	if (!class_exists('Collator')) {
		return;
	}

	$rows = array();

	foreach (panel_names_test_given() as $name) {
		$rows[] = array('name' => $name, 'figures' => array('parcels' => 3));
	}

	usort($rows, '_pg_delivery_scorecard_by_parcels');
	pg_assert_same(panel_names_test_expected(), array_column($rows, 'name'));
}

function test_panel_names_memory_projects()
{
	if (!class_exists('Collator')) {
		return;
	}

	$entries = array(array('project' => ''));

	foreach (panel_names_test_given() as $project) {
		$entries[] = array('project' => $project);
	}

	pg_assert_same(array_merge(panel_names_test_expected(), array('')), array_column(ws_memory_groups($entries), 'project'), 'no project last');
}

// The Tag Cloud widget and the classic region are one list drawn twice.
function test_panel_names_tag_cloud()
{
	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_true(strpos($classic, "pg_geo_sort_by_label(\$tag_cloud_keywords, 'keyword')") !== false, 'the classic region');

	if (!class_exists('Collator')) {
		return;
	}

	$keywords = array();

	foreach (panel_names_test_given() as $keyword) {
		$keywords[] = array('keyword' => $keyword, 'count' => 2);
	}

	pg_assert_same(panel_names_test_expected(), array_column(pg_tcw_rows($keywords, 'search'), '__tag_keyword'), 'the widget');
	pg_assert_same(panel_names_test_expected(), array_column(pg_tcw_merge_keywords(array_fill_keys(panel_names_test_given(), 2), array()), 'keyword'), 'keywords used as often');
}

// The lists drawn from the database hand their names to the shared compare.
function test_panel_names_lists_use_the_language()
{
	$files = array(
		'messages_survey_results.php', 'includes/api/resources/feedback.php', 'includes/translate/screen.php',
		'includes/workspace/flow_run_cards.php', 'includes/workspace/flow_records.php', 'includes/workspace/personal_ical.php',
		'includes/workspace/channel_activity.php', 'includes/workspace/app_handles.php', 'includes/workspace/digest.php',
		'includes/fn/booking_settings.php', 'includes/fn/booking_agenda.php', 'includes/fn/privacy_centre.php',
		'includes/fn/design_style_guide.php', 'includes/fn/design_cleanup_list.php', 'includes/fn/legacy_to_designer.php',
		'includes/fn/lead_score.php', 'includes/fn/cart_recovery_weak.php', 'includes/fn/feedback_report.php',
		'includes/fn/quickbooks.php', 'includes/fn/xero.php', 'includes/fn/delivery_problems.php',
		'includes/fn/volunteer_board_view.php', 'includes/fn/designer_library.php', 'includes/panel/shared_component.php', 'includes/visitors/google.php',
	);

	foreach ($files as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, 'pg_geo_label_compare(') !== false, $file);
		pg_assert_same(0, preg_match('/str(?:nat)?(?:case)?cmp\((?:\(string\) ?)?\(?\$[a-z]+\[\'(?:name|title|label|person|page_name)\'\]/', $source), $file . ': no name in byte order');
	}
}
