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

require_once(__DIR__ . '/helpers/source_reader.php');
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

function background_render_passes_test_groups()
{
	return array(
		array('id' => 1, 'parent_id' => 0, 'enabled' => '1'),   // top
		array('id' => 2, 'parent_id' => 1, 'enabled' => '1'),   // shoes
		array('id' => 3, 'parent_id' => 2, 'enabled' => '1'),   // shoes > boots
		array('id' => 4, 'parent_id' => 1, 'enabled' => '0'),   // disabled
		array('id' => 5, 'parent_id' => 4, 'enabled' => '1'),   // under the disabled one
		array('id' => 6, 'parent_id' => 1, 'enabled' => '1'),   // bags
	);
}

// A catalog page names a group whose products sit in its subgroups, or no
// group at all (0, the top of the tree): the detail page is rendered with a
// product of that subtree, not skipped.
function test_catalog_group_subtree()
{
	$groups = background_render_passes_test_groups();

	pg_assert_same(array(2, 3), pg_seo_catalog_group_subtree($groups, array(2)), 'a group and the groups under it');
	pg_assert_same(array(1, 2, 3, 6), pg_seo_catalog_group_subtree($groups, array(0)), '0 is the top; a disabled group hides its subtree');
	pg_assert_same(array(2, 3, 6), pg_seo_catalog_group_subtree($groups, array(6, 2, 3)), 'several catalog pages, no id twice');
	pg_assert_same(array(), pg_seo_catalog_group_subtree($groups, array(4)), 'a disabled group shows nothing');
	pg_assert_same(array(), pg_seo_catalog_group_subtree($groups, array(99)), 'a group that is gone');
}

// Every catalog page that points at the detail page is read, not the first.
function test_catalog_detail_context_reads_every_catalog_page()
{
	$function = new ReflectionFunction('pg_seo_render_context');
	$lines = pg_test_read_source_lines($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	pg_assert_contains('pg_seo_catalog_group_subtree(', $source);
	pg_assert_true(strpos($source, "WHERE catalog_detail_page_id = '\" . (int) \$page_id . \"'\n            LIMIT 1") === false, 'not only the first catalog page');
}
