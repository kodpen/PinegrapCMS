<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mark an update, a repair or a rollback leaves while it writes
 * the software files (pg_update_replacing_mark() and its readers,
 * includes/fn/update.php), which keeps the hourly integrity check out of
 * that window.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_update_replacing_fresh_only_within_the_limit()
{
	$now = 1766300000;

	pg_assert_true(pg_update_replacing_fresh(array('started' => $now), $now), 'just started');
	pg_assert_true(pg_update_replacing_fresh(array('started' => $now - PG_UPDATE_REPLACING_MAX + 1), $now), 'inside the limit');
	pg_assert_false(pg_update_replacing_fresh(array('started' => $now - PG_UPDATE_REPLACING_MAX), $now), 'a replacement that died half way');
	pg_assert_false(pg_update_replacing_fresh(array('started' => $now + 3600), $now), 'a start in the future');
	pg_assert_false(pg_update_replacing_fresh(array('started' => (string) $now), $now), 'not a number');
	pg_assert_false(pg_update_replacing_fresh(null, $now), 'an unreadable mark');
}

function test_update_replacing_mark_and_clear()
{
	$path = sys_get_temp_dir() . '/pg_update_replacing_' . bin2hex(random_bytes(6)) . '/update_replacing.json';

	pg_assert_false(pg_update_replacing_active($path), 'no mark');
	pg_assert_true(pg_update_replacing_mark($path), 'written');
	pg_assert_true(pg_update_replacing_active($path), 'marked');

	pg_update_replacing_clear($path);

	pg_assert_false(pg_update_replacing_active($path), 'cleared');
	@rmdir(dirname($path));
}
