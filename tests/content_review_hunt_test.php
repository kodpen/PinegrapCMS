<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the Content review list
 * (includes/fn/content_review_list.php): who the Set person dialog offers
 * and how a row's accessibility checks are counted. The runner has no
 * connection, so the statements are checked as SQL.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_review_list.php');

function test_content_review_people_are_panel_users()
{
	$sql = preg_replace('/\s+/', ' ', pg_content_review_list_people_sql(false));

	pg_assert_contains('user_role < 3', $sql, 'roles 0 to 2 are offered');
	pg_assert_contains("aclfolder_rights = '2'", $sql, 'a user (role 3) only with edit rights to a folder');
	pg_assert_contains('aclfolder_user = user.user_id', $sql, 'the rights are the account\'s own');
	pg_assert_same(false, strpos($sql, 'user_role <= 3') !== false, 'a site member without rights is not offered');
	pg_assert_same(false, strpos($sql, 'user_disabled_at') !== false, 'no disabled column before its upgrade');

	$disabled = pg_content_review_list_people_sql(true);
	pg_assert_contains('(user_disabled_at IS NULL OR user_disabled_at = 0)', $disabled, 'a disabled account is left out');
	pg_assert_contains('ORDER BY user_username', $disabled, 'by name');
}

function test_content_review_a11y_counts_checks()
{
	$sql = pg_content_review_list_a11y_sql(array(4, 9, 0));

	pg_assert_contains('COUNT(DISTINCT code)', $sql, 'a check found by the nightly pass and in the editor counts once');
	pg_assert_contains('entity_id IN (4, 9)', $sql, 'only the batch\'s pages');
	pg_assert_contains("LEFT(code, 5) = 'a11y_'", $sql, 'only accessibility findings');
	pg_assert_same('', pg_content_review_list_a11y_sql(array()), 'no pages, no read');
}
