<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Duplicate on a common region made a shared component
 * (duplicate_common_region.php): the copy is converted too, with a copy of
 * the component tied to the new region and opened to content editors
 * (pg_common_region_component_copy_row()), made by the insert the panel's
 * create uses (pg_shared_component_insert()), and the new region is taken
 * back when the component's copy is not made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_common_region_duplicate_component_row_ties_the_copy_to_the_new_region()
{
	$row = pg_common_region_component_copy_row(
		array('description' => 'Footer text', 'tree_json' => '{"type":"root","props":{},"children":[]}', 'category' => 'common_region:4'),
		17,
		'Footer [1]');

	pg_assert_same('Footer [1]', $row['name'], 'named after the new region');
	pg_assert_same('common_region:17', $row['category'], 'the new region draws it, not the source');
	pg_assert_same(1, $row['content_editable'], 'opened to content editors as a conversion opens it');
	pg_assert_same('{"type":"root","props":{},"children":[]}', $row['tree_json'], 'the component\'s content now, not the row\'s kept content');
	pg_assert_same('Footer text', $row['description']);
	pg_assert_same(null, $row['system_region_config'], 'a plain component, not a system widget');
}

function test_common_region_duplicate_component_row_with_a_bare_source()
{
	$row = pg_common_region_component_copy_row(array(), '9', 'Side');

	pg_assert_same('common_region:9', $row['category']);
	pg_assert_same('', $row['description']);
	pg_assert_same('', $row['tree_json'], 'an empty tree, which pg_common_region_duplicate_component() refuses');
}

function test_common_region_duplicate_copies_the_component_or_takes_the_region_back()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_common_region.php');
	$lookup = strpos($source, 'pg_common_region_components(array($id))');
	$insert = strpos($source, "pg_cregion_save(0, \$common_region['name'], \$common_region['content'], 'no', USER_ID)");
	$copy = strpos($source, "pg_common_region_duplicate_component(\$component_id, \$new_id, \$common_region['name'], USER_ID) === null");
	$undo = strpos($source, 'pg_cregion_delete($new_id)');
	$refusal = strpos($source, "lang('The common region was not duplicated: its shared component could not be copied.')");

	pg_assert_true($lookup !== false && $insert !== false && $lookup < $insert, 'the source component is found before the row is made');
	pg_assert_true($copy !== false && $copy > $insert, 'the component is copied for the new row');
	pg_assert_true($undo !== false && $undo > $copy, 'a failed copy deletes the new row');
	pg_assert_true($refusal !== false && $refusal > $undo, 'and the screen says why');
	pg_assert_true(strpos($source, 'INSERT INTO') === false, 'no SQL of its own');
}

function test_common_region_duplicate_uses_the_panel_create_insert()
{
	$fn = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/common_regions.php');
	pg_assert_contains('pg_shared_component_insert(pg_common_region_component_copy_row(', $fn, 'the copy goes through the shared insert');
	pg_assert_contains('INSERT IGNORE INTO users_shared_components_xref', $fn, 'the grants are carried');

	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php');
	pg_assert_contains('pg_shared_component_insert(array(', $panel, 'the panel create uses the same insert');
	pg_assert_true(strpos($panel, 'INSERT INTO shared_components') === false, 'the panel has no insert of its own');
}

// Duplicate Common Region opened for a designer region (a stale link, a type
// changed meanwhile, a hand-typed id) made a common region copy holding the
// designer region's code, which managers may then edit as page content. It
// hands the region to Duplicate Designer Region, which keeps the type, before
// anything is written; that screen hands a common region back, so the two
// never send a region to each other in turn.
function test_common_region_duplicate_hands_a_designer_region_on()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_common_region.php'));
	$guard = strpos($source, "if (db_value(\"SELECT cregion_designer_type FROM cregion WHERE cregion_id = '\" . \$id . \"'\") === 'yes') {");

	pg_assert_true($guard !== false, 'the stored type is read');
	pg_assert_true($guard > strpos($source, 'validate_token_field();'), 'after the token check');
	pg_assert_true($guard > strpos($source, "validate_area_access(\$user, 'designer');"), 'after the role check');
	pg_assert_true($guard < strpos($source, 'pg_cregion_save('), 'before the row is made');
	pg_assert_true($guard < strpos($source, 'pg_common_region_components('), 'before the component is looked up');
	pg_assert_contains("/duplicate_designer_region.php?id=' . \$id . '&token=' . urlencode((string) (\$_SESSION['software']['token'] ?? '')));", substr($source, (int) $guard, 600), 'Duplicate Designer Region makes the copy');

	$designer = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_designer_region.php'));
	pg_assert_contains("cregion_designer_type FROM cregion WHERE cregion_id = '\" . \$id . \"'\") !== 'yes') {", $designer, 'the other screen sends back only what is not a designer region');
}
