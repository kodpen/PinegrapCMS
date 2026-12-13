<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line under Update channel that says what license and update
 * checks send Kodpen: its English key in the settings card, its Turkish and
 * German values, the old key gone from both, and the X-Pinegrap-Env fields
 * the line's list is written from (a new field there must be named in it).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_api.php');

function update_channel_sends_new_key()
{
	return 'License and update checks send Kodpen only this: the site\'s Hostname, the server\'s IP address, the license key, the edition, the update channel and four version numbers (the software, PHP, the database server, the web server). Apart from these, nothing from your database or your files is sent.';
}

function update_channel_sends_old_key()
{
	return 'License and update checks send Kodpen this site\'s Hostname, the server\'s IP address and the versions of the software, PHP, the database and the web server.';
}

function test_update_channel_card_uses_the_new_line()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.php');

	pg_assert_contains("lang('" . str_replace("'", "\\'", update_channel_sends_new_key()) . "')", $src, 'the card prints the new line');
	pg_assert_false(strpos($src, 'and the versions of the software, PHP, the database and the web server') !== false, 'the old line is left in the card');
}

function test_update_channel_line_is_translated_and_the_old_key_removed()
{
	foreach (array('tr', 'de') as $code) {
		$map = pg_lang_read_folder(PG_FUNCTIONS_DIR . '/includes/local/' . $code);
		$map = is_array($map) ? $map : array();

		pg_assert_true(isset($map[update_channel_sends_new_key()]) && ($map[update_channel_sends_new_key()] !== ''), $code . ': the new line has a value');
		pg_assert_false(array_key_exists(update_channel_sends_old_key(), $map), $code . ': the old key is still there');
	}
}

// The line names the edition, PHP, the database server, the web server and
// the update channel because X-Pinegrap-Env carries exactly these.
function test_env_header_carries_only_the_fields_the_line_names()
{
	$value = pg_vendor_api_env_value(array('edition' => 'CE', 'php' => '8.3.1', 'db' => 'MariaDB 10.11', 'server' => 'Apache/2.4.58', 'channel' => 'stable', 'os' => 'Linux'));

	pg_assert_same('edition=CE; php=8.3.1; db=MariaDB 10.11; server=Apache/2.4.58; channel=stable', $value);
}

function test_license_body_carries_only_version_and_channel()
{
	$options = pg_license_v1_options('KEY', '2026.11.0', 'beta');

	pg_assert_same(array('version' => '2026.11.0', 'channel' => 'beta'), json_decode($options['body'], true));
	pg_assert_same(array('Authorization: Bearer KEY'), $options['headers']);
}
