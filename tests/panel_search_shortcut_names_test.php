<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Ctrl+K shortcuts of the States and Shipping Zones lists
 * (includes/panel/search.php): named as the menu names them and found by
 * those words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

// The search box's screen row with the address $url.
function panel_search_shortcut_screen($url)
{
	foreach (pg_panel_search_screens() as $screen) {
		if ($screen['url'] === $url) {
			return $screen;
		}
	}

	return null;
}

function test_panel_search_states_and_zones_shortcut_names()
{
	$zones = panel_search_shortcut_screen('view_zones.php');
	$states = panel_search_shortcut_screen('view_states.php');

	pg_assert_same(array('Shipping Zones', 'bi-map'), array($zones['label'], $zones['icon']), 'zones named as in the menu');
	pg_assert_same(array('States/Provinces', 'bi-geo-alt'), array($states['label'], $states['icon']), 'states named as in the menu');
	pg_assert_true(in_array('nakliye bolge', $zones['keys'], true), 'zones found by their Turkish menu words');
	pg_assert_true(in_array('iller', $states['keys'], true), 'states found by "il" and "iller"');
	pg_assert_true(in_array('province', $states['keys'], true), 'states found by "province"');
}

// Each screen the menu names is a line of the search box too, under the same
// name and the gate of its menu row.
function test_panel_search_offers_the_menus_screens()
{
	$screens = array(
		'view_system_styles.php'         => array('Page Design Studio', 'folders'),
		'translations.php'               => array('Translations', 'manage'),
		'import.php'                     => array('Import from another platform', 'imports'),
		'view_courses.php'               => array('Courses', 'courses'),
		'workspace_flows.php'            => array('Automation flows', 'flows'),
		'workspace_wtables.php'          => array('Data tables', 'data_tables'),
		'view_returns.php'               => array('Returns', 'ecommerce'),
		'view_delivery_problems.php'     => array('Delivery problems', 'ecommerce'),
		'view_pick_waves.php'            => array('Pick waves', 'pick_waves'),
		'view_cart_quotes.php'           => array('Cart quotes', 'ecommerce'),
		'view_subscriptions.php'         => array('Subscriptions', 'ecommerce'),
		'view_customer_report.php'       => array('Customers Report', 'order_reports'),
		'view_application_programs.php'  => array('Application programmes', 'forms'),
		'view_volunteer_programmes.php'  => array('Volunteers', 'volunteers'),
		'privacy_export.php'             => array('Personal data export', 'manage'),
		'privacy_erase.php'              => array('Personal data erasure', 'manage'),
		'privacy_centre.php'             => array('Privacy centre', 'manage'),
		'messages_mail.php'              => array('Incoming e-mail', 'incoming_mail'),
		'messages_automatic.php'         => array('Automatic sends', 'campaigns'),
		'messages_templates.php'         => array('Templates', 'campaigns'),
		'messages_sends.php'             => array('Sends', 'campaigns'),
		'messages_surveys.php'           => array('Surveys', 'manage'),
		'messages_channels.php'          => array('Channels', 'manage'),
		'page_bundles.php'               => array('Bundles', 'design'),
	);
	$menu = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php')
		. (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php')
		. (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_tables.php');

	foreach ($screens as $url => $wanted) {
		$screen = panel_search_shortcut_screen($url);

		pg_assert_true($screen !== null, $url . ' is in the search box');
		pg_assert_same($wanted, array($screen['label'], $screen['gate']), $url);
		pg_assert_contains("'" . $wanted[0] . "'", $menu, $url . ' keeps the name of its menu row');
	}
}

// A gate the viewer's rights cannot answer stays shut for a missing role.
function test_panel_search_every_screen_has_a_gate()
{
	$gate = pg_panel_search_viewer_gates(array());

	foreach (pg_panel_search_screens() as $screen) {
		pg_assert_same(false, array_key_exists($screen['gate'], $gate) ? $gate[$screen['gate']] : null, $screen['url'] . ' has a gate');
	}
}
