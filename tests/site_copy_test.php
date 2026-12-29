<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The warning on a site set up from a backup taken at another address: the
 * list of work the copy still sends (includes/fn/site_copy.php), where each
 * row leads, and the two screens that show it, the installer's result and
 * Site Settings > General.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_copy.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Every sender on.
function site_copy_test_all()
{
	return array_fill_keys(array('subscriptions', 'labels', 'mail', 'sms', 'whatsapp', 'staff_push', 'site_push', 'webhooks', 'chat', 'marketplaces', 'iys', 'mailboxes', 'mailchimp', 'fediverse', 'search', 'indexnow'), true);
}

function test_site_copy_lists_only_what_is_on()
{
	$facts = array_merge(array_fill_keys(array_keys(site_copy_test_all()), false), array('mail' => true, 'staff_push' => true, 'webhooks' => true, 'search' => true, 'indexnow' => true));

	pg_assert_same(array('mail', 'staff_push', 'webhooks', 'search', 'indexnow'), array_column(pg_site_copy_list($facts), 'key'), 'what a new encryption key leaves');
	pg_assert_same(array_keys(site_copy_test_all()), array_column(pg_site_copy_list(site_copy_test_all()), 'key'), 'all of them when the secrets open');
	pg_assert_same(array(), pg_site_copy_list(array()), 'nothing on, nothing listed');
}

function test_site_copy_facts_name_the_listed_senders()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_copy.php');
	$reader = substr($source, strpos($source, 'function pg_site_copy_facts()'));
	$reader = substr($reader, 0, strpos($reader, "\n}\n"));
	preg_match_all("/^        '([a-z_]+)' +=>/m", $reader, $match);

	pg_assert_same(array(), array_merge(array_diff(array_keys(site_copy_test_all()), $match[1]), array_diff($match[1], array_keys(site_copy_test_all()))), 'each sender of the list has its fact');
}

function test_site_copy_rows_lead_to_screens_that_are_there()
{
	$registry = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	foreach (pg_site_copy_list(site_copy_test_all()) as $row) {
		if ($row['pane'] === '') {
			pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . strtok($row['screen'], '?')), $row['key'] . ': ' . $row['screen']);
			continue;
		}

		pg_assert_contains("'" . $row['section'] . "'", $registry, $row['key'] . ': the settings know the card');
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/settings_' . $row['pane'] . '.php'), $row['key'] . ': the pane has a page');
		pg_assert_same('#settings/' . $row['pane'] . '/' . $row['section'], pg_site_copy_href($row), 'inside the dialog the pane opens in place');
		pg_assert_same('/panel/settings_' . $row['pane'] . '.php#' . $row['section'], pg_site_copy_href($row, '/panel/'), 'elsewhere at its page');
	}
}

function test_site_copy_rows_html()
{
	pg_assert_same('', pg_site_copy_rows_html(array()), 'no empty box');

	$list = pg_site_copy_list(array('webhooks' => true));
	$html = pg_site_copy_rows_html($list, '/panel/');
	pg_assert_contains('href="/panel/api_settings.php" target="_blank"', $html, 'the installer keeps its own window');
	pg_assert_false(strpos(pg_site_copy_rows_html($list), 'target=') !== false, 'the settings open their own screens in place');
}

function test_site_copy_warning_is_shown_and_ended_in_general()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/general.php');
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');

	pg_assert_contains('pg_site_copy_from()', $screen);
	pg_assert_contains('name="site_copy_seen" value="1"', $screen, '"Got it"');
	pg_assert_contains("post_value('site_copy_seen') === '1'", $save);
	pg_assert_contains('pg_site_copy_seen();', $save);
}

function test_site_copy_installer_notes_the_old_address()
{
	$installer = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$campaigns = strpos($installer, 'pg_address_move_campaigns($install_old_address');
	$moved = strpos($installer, 'pg_outside_moved($install_old_address');
	$versions = strpos($installer, 'install_versions:');

	pg_assert_true(($campaigns !== false) && ($moved !== false) && ($campaigns < $moved) && ($moved < $versions), 'the outside work gets its owner before the versions run');
	pg_assert_contains("\$install_restore['owed']['moved']", $installer, 'the old address is kept in the state');
	pg_assert_contains("pg_schema_has('config_text') ? (string) db_value(", $installer, 'a backup of a version this package does not know stays without the table');
	pg_assert_contains('pg_site_copy_list(pg_site_copy_facts())', $installer, 'the result lists what the copy sends');
}

// Two servers at one address: nothing waits, so what would wait at another address is on the
// list too, and what charges a card is read first.
function test_site_copy_same_address_on_another_server()
{
	$shared = array('backup_copies' => true, 'file_store' => true, 'assistants' => true, 'calendars' => true);
	$list = pg_site_copy_list(site_copy_test_all() + $shared);

	pg_assert_same('subscriptions', $list[0]['key'], 'charges first');
	pg_assert_same(array_keys($shared), array_slice(array_column($list, 'key'), -4));
	pg_assert_same(array(), pg_site_copy_list(array_fill_keys(array_keys($shared), false)), 'only what is on');

	$bell = pg_site_copy_same_bell(array_column($list, 'name'));
	pg_assert_true(mb_strlen($bell) <= 256, 'the title column holds it');
	pg_assert_contains('Recurring payments', $bell);
	pg_assert_contains('…', $bell, 'the names left out are hinted at');
	pg_assert_same(pg_site_copy_same_sentence(true), pg_site_copy_same_bell(array()));
	pg_assert_true(pg_site_copy_same_sentence(true) !== pg_site_copy_same_sentence(false));
}

function test_site_copy_same_address_and_secure_mode_notices_stand_until_answered()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/general.php');
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');

	pg_assert_contains('pg_site_copy_same()', $screen);
	pg_assert_contains('name="secure_mode_off_seen" value="1"', $screen);
	pg_assert_contains("post_value('secure_mode_off_seen') === '1'", $save);
	pg_assert_contains("pg_config_text_save('secure_mode_off_by_restore', '');", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/firewall.save.php'), 'turned on again, it is answered');
}
