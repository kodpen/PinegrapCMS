<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every panel screen the code of System Status, the bell and the
 * operations alerts names is a file of the product, that a fragment behind
 * it is an element the screen draws, and that the upgrade screen's count of
 * versions reads right at one (pg_install_ui_versions_count()).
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
require_once(__DIR__ . '/helpers/language_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/states.php');

/**
 * The files whose rows lead to a panel screen.
 *
 * @return array paths under the software folder
 */
function system_status_links_exist_sources()
{
	$files = array('includes/fn/system_status.php', 'includes/fn/health_gauge.php', 'includes/fn/ops_alerts.php', 'includes/fn/settings_home_lines.php', 'includes/notifications.php');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/fn/*_status.php') as $path) {
		$files[] = 'includes/fn/' . basename($path);
	}

	return array_values(array_unique($files));
}

/**
 * The panel addresses a source's own strings begin with: 'backups.php',
 * '/view_tax_zones.php', 'view_order.php?id=', 'api_settings.php#events'.
 *
 * @param string $source PHP code
 * @return array list of array(file, fragment)
 */
function system_status_links_exist_addresses($source)
{
	$found = array();

	foreach (token_get_all($source) as $token) {
		if (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING)
			&& preg_match('/^[\'"]\/?([a-z0-9_]+\.php)(?:\?[^#\'"]*)?(?:#([a-z0-9_-]+))?[\'"]?/i', $token[1], $match)) {
			$found[] = array($match[1], $match[2] ?? '');
		}
	}

	return $found;
}

function test_system_status_links_name_files_that_exist()
{
	$read = 0;

	foreach (system_status_links_exist_sources() as $file) {
		foreach (system_status_links_exist_addresses((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)) as $address) {
			$read++;

			// '/push.php' is required beside notifications.php, not linked.
			if (($file === 'includes/notifications.php') && ($address[0] === 'push.php')) {
				continue;
			}

			pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $address[0]), $file . ' names ' . $address[0]);
		}
	}

	pg_assert_true($read > 40, 'the addresses were read: ' . $read);
}

// A card of Site Settings is settings_deep_links_test.php's; the others stand
// on the screen itself or in the module that draws the card.
function test_system_status_link_fragments_are_on_their_screen()
{
	$drawn_by = array('profile-flows' => 'includes/fn/campaign_profile_switch.php');
	$read = 0;

	foreach (system_status_links_exist_sources() as $file) {
		foreach (system_status_links_exist_addresses((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)) as $address) {
			list($screen, $fragment) = $address;

			if (($fragment === '') || (strpos($fragment, 'pgset-') === 0) || !is_file(PG_FUNCTIONS_DIR . '/' . $screen)) {
				continue;
			}

			$read++;
			$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . ($drawn_by[$fragment] ?? $screen));
			pg_assert_true(strpos($source, 'id="' . $fragment . '"') !== false, $file . ': ' . $screen . ' draws #' . $fragment);
		}
	}

	pg_assert_true($read > 2, 'the fragments were read: ' . $read);
}

function test_tax_rate_notice_opens_the_store_card()
{
	$shown = pg_notification_display(array('action' => 'tax_rate_change', 'title' => '', 'order_total' => '1'), 0);

	pg_assert_same('settings_commerce.php#pgset-store', $shown['url']);
}

function test_upgrade_versions_count_reads_right_at_one()
{
	pg_assert_same('1 version is applied', pg_install_ui_versions_count(1));
	pg_assert_same('3 versions are applied', pg_install_ui_versions_count(3));
	pg_assert_same('1 version was applied', pg_install_ui_versions_count(1, true));
	pg_assert_same('0 versions were applied', pg_install_ui_versions_count(0, true));
	pg_assert_same('3 versions were applied', pg_install_ui_versions_count('3', true));
}

// The streamed run counts in the browser: it takes the text for one, too.
function test_upgrade_screen_script_has_the_text_for_one()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("escape_javascript(lang('1 version was applied'))", $source);
	pg_assert_contains('if (pg_upgrade_applied === 1)', $source);
}
