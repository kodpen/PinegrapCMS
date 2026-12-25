<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product copy takes along beside its row: a running pre-order and the
 * settings of its order form's fields (includes/fn/product_copy_parts.php).
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/product_copy_parts.php';

function product_copy_parts_field($id, $changes = array())
{
	return array_merge(array(
		'id' => $id, 'name' => 'artwork', 'type' => 'file upload', 'label' => 'Artwork', 'sort_order' => '1',
		'upload_folder_id' => '0', 'rules' => null, 'validation_regex' => '', 'validation_message' => '', 'translate_values' => '1',
	), $changes);
}

// The File Upload field of a copy goes into the original's folder and keeps
// its file rule; a setting that is the same is not written again.
function test_product_copy_keeps_the_upload_settings()
{
	$rule = '{"upload":{"images":true,"pdf":false,"extensions":[],"max_mb":5}}';
	$changes = pg_product_copy_field_changes(
		array(product_copy_parts_field('4', array('upload_folder_id' => '17', 'rules' => $rule))),
		array(product_copy_parts_field('9')),
		pg_product_copy_field_columns());

	pg_assert_same(array(9 => array('upload_folder_id' => '17', 'rules' => $rule)), $changes);
}

// Two fields alike are paired in order, a field without a copy is passed
// over, and a column the site does not have yet is not written.
function test_product_copy_pairs_the_fields()
{
	$changes = pg_product_copy_field_changes(
		array(
			product_copy_parts_field('1', array('upload_folder_id' => '5')),
			product_copy_parts_field('2', array('upload_folder_id' => '6')),
			product_copy_parts_field('3', array('name' => 'gone', 'upload_folder_id' => '7'))),
		array(product_copy_parts_field('11'), product_copy_parts_field('12')),
		pg_product_copy_field_columns());

	pg_assert_same(array(11 => array('upload_folder_id' => '5'), 12 => array('upload_folder_id' => '6')), $changes);

	$original = product_copy_parts_field('1', array('rules' => '{}'));
	$copy = product_copy_parts_field('2');
	unset($original['rules'], $copy['rules']);
	pg_assert_same(array(), pg_product_copy_field_changes(array($original), array($copy), pg_product_copy_field_columns()));
}

function test_product_copy_keeps_a_running_preorder()
{
	$product = array('preorder' => '1', 'preorder_date' => '2026-12-30', 'inventory' => '1', 'inventory_quantity' => '0');

	pg_assert_same('2026-12-30', pg_product_copy_preorder_date($product, '2026-12-23'), 'running');
	pg_assert_same('', pg_product_copy_preorder_date($product, '2026-12-30'), 'the day has come');
	pg_assert_same('', pg_product_copy_preorder_date(array('preorder' => '0') + $product, '2026-12-23'), 'no pre-order');
	pg_assert_same('', pg_product_copy_preorder_date(null, '2026-12-23'), 'no row');
}

// The copy's barcode is emptied, and each screen's notice says so.
function test_product_copy_leaves_the_barcode_empty()
{
	pg_assert_contains("UPDATE products SET gtin = ''", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_copy_parts.php'));

	foreach (array('duplicate_product.php', 'duplicate_products.php', 'duplicate_product_group.php') as $file) {
		pg_assert_contains(' . pg_product_copy_barcode_notice(', str_replace('? pg', '. pg', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}
}

// Every screen that copies a product calls it before the copy is announced.
function test_product_copy_parts_is_called_by_every_copy()
{
	foreach (array('duplicate_product.php', 'duplicate_products.php', 'duplicate_product_group.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$call = strpos($source, 'pg_product_copy_parts(');

		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_copy_parts.php');", $source, $file);
		pg_assert_true($call !== false && $call < strpos($source, 'pg_product_announce_created('), $file . ' writes the parts first');
	}
}
