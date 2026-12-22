<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a product or a product group restored from the Catalog Manager's
 * Recycle Bin is told to the integrations: the restore moves the row's
 * timestamp (updated_since) and announces product.updated or
 * product_group.updated for every row that really left the bin. The handler
 * queries the database, so its source is read; what is announced for the rows
 * is a pure function.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The restore handler's group branch and product branch, whitespace folded.
function catalog_restore_announced_test_branches()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, "\nfunction pg_explorer_handle_catalog_restore(");
	$next = strpos($source, "\nfunction ", $start + 1);
	$body = preg_replace('/\s+/', ' ', substr($source, $start, $next - $start));
	$split = strpos($body, "elseif (\$item_kind == 'product')");

	pg_assert_true($split !== false, 'both branches found');

	return array('group' => substr($body, 0, $split), 'product' => substr($body, $split));
}

// {id, name}, the payload the other product screens send, once per row.
function test_catalog_restored_events_payload()
{
	pg_assert_same(
		array(
			array('product.updated', array('id' => 215, 'name' => 'Ceramic mug')),
			array('product.updated', array('id' => 216, 'name' => 'Glass mug'))),
		pg_explorer_catalog_restored_events('product', array(
			array('id' => '215', 'name' => 'Ceramic mug'),
			array('id' => '216', 'name' => 'Glass mug'))));

	pg_assert_same(
		array(array('product_group.updated', array('id' => 40, 'name' => 'Mugs'))),
		pg_explorer_catalog_restored_events('product_group', array(array('id' => '40', 'name' => 'Mugs'))));
}

// Nothing came back, or the read failed: nothing is announced.
function test_catalog_restored_events_nothing_restored()
{
	pg_assert_same(array(), pg_explorer_catalog_restored_events('product', array()));
	pg_assert_same(array(), pg_explorer_catalog_restored_events('product', false));
}

// All three writes move the timestamp GET /products and GET /product-groups
// read updated_since from.
function test_catalog_restore_moves_the_timestamp()
{
	$branches = catalog_restore_announced_test_branches();

	pg_assert_same(2, substr_count($branches['group'], "seo_analysis_current = '0', timestamp = UNIX_TIMESTAMP() WHERE"), 'the groups and their variants');
	pg_assert_same(1, substr_count($branches['product'], "seo_analysis_current = '0', timestamp = UNIX_TIMESTAMP() WHERE"), 'a product');
}

// Only the rows still in the bin are read for the announcement, before the
// write takes them out: a row restored earlier in the batch is not told twice.
// It goes out after the write and the bin record, so a receiver that reads the
// product back finds it restored.
function test_catalog_restore_announces_what_left_the_bin()
{
	$branches = catalog_restore_announced_test_branches();

	foreach (array(
		array('group', 'product_groups', 'sql_ids', 'product_group', 'restored_groups'),
		array('group', 'products', 'sql_variant_ids', 'product', 'restored_variants')) as $case) {

		list($branch, $table, $ids, $type, $rows) = $case;
		$body = $branches[$branch];

		$read = strpos($body, "SELECT id, name FROM " . $table . " WHERE (id IN (\" . \$" . $ids . " . \")) AND (recycled = '1')");
		$write = strpos($body, 'UPDATE ' . $table . " SET recycled = '0'");
		$record = strpos($body, "DELETE FROM recycle_bin WHERE (item_type = '" . $type . "')");
		$announce = strpos($body, "pg_explorer_catalog_announce_restored('" . $type . "', \$" . $rows . ')');

		pg_assert_true(($read !== false) && ($write > $read), $type . ' read before the write');
		pg_assert_true(($record > $write) && ($announce > $record), $type . ' announced after the write');
	}

	$product = $branches['product'];
	$refused = strpos($product, 'mysqli_affected_rows(');
	$announce = strpos($product, "pg_explorer_catalog_announce_restored('product', ");

	pg_assert_true(($refused !== false) && ($announce > $refused), 'a product not in the bin announces nothing');
}
