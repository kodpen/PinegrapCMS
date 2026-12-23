<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a settings form opened before an update and saved after it: a
 * form of another release is refused, since the settings it does not carry
 * would be stored empty (pg_settings_refuse_outdated()).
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

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

function test_settings_form_of_another_release_is_outdated()
{
	pg_assert_same(true, pg_settings_form_outdated(null, '2026.11.0'), 'a form older than the field names no release');
	pg_assert_same(true, pg_settings_form_outdated('2026.4.10', '2026.11.0'), 'the release before');
	pg_assert_same(true, pg_settings_form_outdated('', '2026.11.0'), 'an empty release');
	pg_assert_same(true, pg_settings_form_outdated(array('2026.11.0'), '2026.11.0'), 'a list is no release');
	pg_assert_same(false, pg_settings_form_outdated('2026.11.0', '2026.11.0'), 'the same release saves');
	pg_assert_same(false, pg_settings_form_outdated(null, ''), 'an unreadable version list refuses nothing');
}

function test_settings_release_field_names_the_release()
{
	pg_assert_contains('name="pg_settings_release" value="' . pg_code_version() . '"', pg_settings_release_field());
	pg_assert_contains(' form="other-form"', pg_settings_release_field('other-form'));
	pg_assert_same(array(), pg_settings_typed_values(array('pg_settings_release' => '2026.4.10')), 'never put back into a redrawn form');
}

function test_settings_saves_check_the_release_before_they_write()
{
	foreach (array('screen.php', 'fragment.php') as $file) {

		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/' . $file);

		pg_assert_contains('pg_settings_release_field()', $source, $file . ': the form carries its release');

		$check = strpos($source, 'pg_settings_refuse_outdated($liveform');
		$write = strpos($source, ".save.php');");

		pg_assert_true(($check !== false) && ($write !== false) && ($check < $write), $file . ': checked before the category writes');
	}

	$mailboxes = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/mailboxes.php');

	pg_assert_contains("pg_settings_release_field('pgset-ws-mail-eml-form')", $mailboxes, 'the .eml form posts to the same save');
}
