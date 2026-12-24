<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Idempotency-Key as the table keeps it
 * (api_idempotency_column_key(), includes/api/idempotency_key.php): the
 * column compares without case and accents, two keys must not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/idempotency_key.php');

// Two keys that differ only in case or accents are two keys, also for a
// column that folds both.
function test_api_idempotency_column_key_tells_case_and_accents_apart()
{
	$kept = array();

	foreach (array('SaleAbC', 'SaleaBc', 'saleabc', "sale\xC3\xA4bc", 'SALEABC') as $key) {
		$kept[] = api_idempotency_column_key($key);
	}

	pg_assert_same(5, count(array_unique($kept)));

	foreach ($kept as $key) {
		pg_assert_same(1, preg_match('/^[a-z0-9_-]{1,64}$/D', $key), 'nothing left to fold');
	}
}

// A lower-case key, a UUID or a device's hashed key stays as it was sent, so
// the records made before are found.
function test_api_idempotency_column_key_keeps_a_plain_key()
{
	$uuid = '0b0f6f0e-0a56-4a51-9a3b-4f2f0f6f0e0a';

	pg_assert_same($uuid, api_idempotency_column_key($uuid));
	pg_assert_same('order_1042', api_idempotency_column_key('order_1042'));
	pg_assert_same(str_repeat('a', 64), api_idempotency_column_key(str_repeat('a', 64)));
	pg_assert_same('', api_idempotency_column_key(''), 'no key stays none');
}

// The same key is always kept under the same name, within the column.
function test_api_idempotency_column_key_is_stable()
{
	$long = str_repeat('K', 64);

	pg_assert_same(api_idempotency_column_key($long), api_idempotency_column_key($long));
	pg_assert_same(64, strlen(api_idempotency_column_key($long)));
}

// The endpoint puts every key through it.
function test_api_idempotency_bootstrap_uses_the_column_key()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');

	pg_assert_true(strpos($source, 'api_idempotency_column_key(api_idempotency_scoped_key($app, api_idempotency_key()))') !== false);
}
