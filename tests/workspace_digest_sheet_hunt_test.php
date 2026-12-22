<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest's sheet laid against the screens a person
 * opens to check it (includes/workspace/digest_sheet.php,
 * digest_sheet_ahead.php, digest_ai.php): a young site's usual day, a flow
 * run that failed late, orders paid late or not yet, mail nobody can
 * answer, a private channel's words, long lists and names, two screens
 * queueing at once.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// Two weeks of figures are no four weeks: the days before the first one kept
// are not zeros, or every day of a young site stands far above its usual.
function test_workspace_digest_sheet_young_site_has_no_usual_day()
{
	$days = array(mktime(0, 0, 0, 12, 21, 2026));

	for ($week = 1; $week <= 4; $week++) {
		$days[] = strtotime('-' . (7 * $week) . ' days', $days[0]);
	}

	pg_assert_false(ws_digest_sheet_days_kept($days, mktime(9, 30, 0, 12, 8, 2026)), 'figures begin two weeks ago');
	pg_assert_true(ws_digest_sheet_days_kept($days, mktime(9, 30, 0, 11, 22, 2026)), 'they begin the day before the first compared');
	pg_assert_true(ws_digest_sheet_days_kept($days, mktime(0, 0, 0, 11, 23, 2026)), 'or at its midnight');
	pg_assert_false(ws_digest_sheet_days_kept($days, mktime(9, 30, 0, 11, 23, 2026)), 'begun in the middle of it: not a whole day');
	pg_assert_false(ws_digest_sheet_days_kept($days, 0), 'nothing kept');
}
