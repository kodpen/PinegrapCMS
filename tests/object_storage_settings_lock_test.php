<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Storage card's save guard: while any file is in the store,
 * switching the store off or pointing it at another endpoint, bucket or
 * folder is refused, since the stored rows keep their keys in the old store.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!function_exists('lang')) {
	function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_storage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/object_storage.php');

function object_storage_settings_lock_now()
{
	return pg_os_normalize(array(
		'endpoint' => 'https://s3.example.com',
		'region'   => 'eu-west-1',
		'bucket'   => 'site',
		'prefix'   => 'pinegrap',
		'key_id'   => 'AKIA1',
		'secret'   => 'old',
	)) + array('enabled' => true, 'secret_stored' => true);
}

function test_object_storage_settings_lock_nothing_stored()
{
	$now = object_storage_settings_lock_now();
	$new = pg_os_normalize(array('endpoint' => 'https://other.example.com', 'bucket' => 'b2'));

	pg_assert_same(array(), pg_file_storage_settings_lock_errors($now, $new, false, 0), 'no stored file: anything may change');
}

function test_object_storage_settings_lock_switch_off()
{
	$now = object_storage_settings_lock_now();
	$errors = pg_file_storage_settings_lock_errors($now, pg_os_normalize($now), false, 3);

	pg_assert_same(array('object_storage_enabled'), array_keys($errors), 'switching off with stored files is refused');
	pg_assert_true(strpos($errors['object_storage_enabled'], 'Bring back') !== false, 'the error names Bring back');
}

function test_object_storage_settings_lock_address_change()
{
	$now = object_storage_settings_lock_now();

	$errors = pg_file_storage_settings_lock_errors($now, pg_os_normalize(array('endpoint' => 'https://other.example.com') + $now), true, 1);
	pg_assert_same(array('object_storage_endpoint'), array_keys($errors));

	$errors = pg_file_storage_settings_lock_errors($now, pg_os_normalize(array('bucket' => 'b2') + $now), true, 1);
	pg_assert_same(array('object_storage_bucket'), array_keys($errors));

	$errors = pg_file_storage_settings_lock_errors($now, pg_os_normalize(array('prefix' => 'other') + $now), true, 1);
	pg_assert_same(array('object_storage_prefix'), array_keys($errors));

	$errors = pg_file_storage_settings_lock_errors($now, pg_os_normalize(array('endpoint' => 'https://other.example.com', 'bucket' => 'b2') + $now), false, 1);
	pg_assert_same(array('object_storage_enabled', 'object_storage_endpoint', 'object_storage_bucket'), array_keys($errors), 'every changed field is named');
}

function test_object_storage_settings_lock_same_store()
{
	$now = object_storage_settings_lock_now();

	$same = pg_os_normalize(array('endpoint' => 'S3.Example.com/', 'prefix' => '/pinegrap/', 'key_id' => 'AKIA2', 'secret' => '', 'region' => 'eu-central-1', 'path_style' => true) + $now);
	pg_assert_same(array(), pg_file_storage_settings_lock_errors($now, $same, true, 5), 'keys, region, path style and how the address is typed stay changeable');
}

function test_object_storage_settings_lock_off_already()
{
	// A store switched off before this guard: switching it on again is how
	// the files are brought home, so it is never refused.
	$now = array('enabled' => false) + object_storage_settings_lock_now();

	pg_assert_same(array(), pg_file_storage_settings_lock_errors($now, pg_os_normalize($now), true, 2));
	pg_assert_same(array(), pg_file_storage_settings_lock_errors($now, pg_os_normalize($now), false, 2), 'saving it off again changes nothing');
}
