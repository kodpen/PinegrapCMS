<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The passes that render pages in the background (seo_structure.php,
 * includes/fn/seo_record.php): what the structure pass forgets of a page it
 * no longer examines, what a record's audit clears before its render, and
 * which product a catalog detail page is rendered with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');
require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

// The structure pass forgets a page it cannot render; the accessibility rows
// (the nightly pass's and those measured in the editor) are not its own.
function test_structure_forget_keeps_the_accessibility_rows()
{
	$statements = pg_seo_forget_findings_sql('page', 12, true);

	pg_assert_same(2, count($statements));
	pg_assert_contains("(entity_type = 'page') AND (entity_id = '12')", $statements[0]);
	pg_assert_contains("(LEFT(code, 5) <> 'a11y_')", $statements[0], 'a11y_ rows stay');
	pg_assert_contains("DELETE FROM seo_link WHERE (from_type = 'page') AND (from_id = '12')", $statements[1]);
	pg_assert_same(1, count(pg_seo_forget_findings_sql('record', 5, false)), 'no seo_link table, no link statement');
}

// A record whose render now fails must not keep the score of an earlier
// render: the audit's opening statement clears the score's time.
function test_record_audit_start_clears_the_old_score()
{
	$sql = pg_seo_record_audit_start_sql(41, 7);

	pg_assert_contains("VALUES ('41', '7', NULL, 1, UNIX_TIMESTAMP(), 0)", $sql);
	pg_assert_contains('seo_checked_at = 0', $sql, 'an existing row loses its old score');
	pg_assert_contains('seo_struct_score = NULL', $sql);
}
