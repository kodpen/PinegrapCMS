<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Storage card of Site Settings > Updates and maintenance
 * (includes/settings/maintenance.php). Its group heading over the bucket's
 * fields was lang('Bucket'), a key the cash flow report uses for a period
 * ("Dönem dilimi" in Turkish), so the card named the bucket a time period.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_settings_storage_card_bucket_heading_is_its_own_key()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.php');

	pg_assert_false(strpos($source, "pg_maintenance_settings_group(lang('Bucket'))") !== false, 'the period key is not the bucket heading');
	pg_assert_true(strpos($source, "pg_maintenance_settings_group(lang('Storage bucket'))") !== false);

	$turkish = '';

	foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $shard) {
		$keys = json_decode((string) file_get_contents($shard), true);

		if (is_array($keys) && isset($keys['Storage bucket'])) {
			$turkish = (string) $keys['Storage bucket'];
		}
	}

	pg_assert_contains('kova', mb_strtolower($turkish, 'UTF-8'), 'the Turkish names a bucket');
}
