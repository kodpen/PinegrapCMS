<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the stock history and the transfer between
 * two locations (includes/fn/stock_moves.php, view_stock_moves.php): a
 * product in the Recycle Bin, the product screen's history link, a bundle's
 * card and the field and text of every refusal.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');

function stock_moves_hunt_function_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$body = substr($source, (int) strpos($source, 'function ' . $function . '('));

	return substr($body, 0, (int) strpos($body, "\n}\n"));
}

// A product in the Recycle Bin is refused, as Edit Product, the barcode
// screens and the Workspace refuse a stock write to one, before any write.
function test_stock_moves_hunt_transfer_refuses_a_binned_product()
{
	$transfer = stock_moves_hunt_function_source('includes/fn/stock_moves.php', 'pg_stock_transfer');
	$binned = strpos($transfer, 'pg_catalog_product_binned((int) $product_id)');

	pg_assert_true($binned !== false, 'the transfer asks whether the product is in the Recycle Bin');
	pg_assert_true($binned < strpos($transfer, 'START TRANSACTION'), 'before any write');
	pg_assert_true(strpos($transfer, "\$refuse('recycled')") !== false, 'and refuses it as recycled');

	pg_assert_same('The product is in the Recycle Bin. Restore it in the Catalog Manager or choose another product.',
		pg_stock_transfer_error_text('recycled'), 'the screens\' sentence for a binned product');
	pg_assert_same('transfer_product', pg_stock_transfer_error_field('recycled'), 'the product field is marked');
}

// The API answers the same refusal, and before its dry run stop, so a
// rehearsal does not say yes to a transfer the real call refuses.
function test_stock_moves_hunt_api_transfer_refuses_a_binned_product()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/inventory.php');

	pg_assert_same(array(409, 'already_recycled', null), api_inventory_transfer_refusal('recycled'), 'the code a binned product\'s write answers');

	$route = stock_moves_hunt_function_source('includes/api/resources/inventory.php', 'api_inventory_transfer');
	$binned = strpos($route, "api_inventory_transfer_fail('recycled')");

	pg_assert_true($binned !== false, 'the route checks the Recycle Bin');
	pg_assert_true($binned < strpos($route, 'api_dry_run_stop('), 'before the dry run stops');
}

// The product screen's link names the product by its id: a SKU is not
// unique on every catalogue, and a SKU shaped like #12 is read as product 12.
function test_stock_moves_hunt_card_links_the_history_by_id()
{
	$card = stock_moves_hunt_function_source('includes/fn/stock_moves.php', 'pg_stock_product_moves_card');

	pg_assert_true(strpos($card, "view_stock_moves.php?product=' . h(urlencode('#' . \$product_id))") !== false, 'the link filters by #id');
	pg_assert_true(strpos($card, "urlencode((string) \$product['name'])") === false, 'never by the SKU');

	pg_assert_same(array('id' => 12), pg_stock_product_reference(urldecode(urlencode('#12'))), 'the screen reads the link back as the id');

	// The Transfer dialog takes the product from the filter as it was typed,
	// so a history opened by #id transfers that product, not the first of
	// its SKU.
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_stock_moves.php');
	pg_assert_true(strpos($screen, "(\$stock_product_filter ? \$stock_product_text : '')") !== false, 'the dialog is filled with the filter\'s own reference');
}

// A bundle's rows were seeded with the first location and are never kept up
// (its stock follows its components): the card showed those stale figures.
function test_stock_moves_hunt_card_leaves_a_bundle_out()
{
	$card = stock_moves_hunt_function_source('includes/fn/stock_moves.php', 'pg_stock_product_moves_card');
	$bundle = strpos($card, 'pg_bundle_ids_among(array($product_id))');

	pg_assert_true($bundle !== false, 'the card asks whether the product is a bundle');
	pg_assert_true($bundle < strpos($card, 'pg_stock_rows($product_id)'), 'before it reads the rows');
}

// Every refusal the writer can give marks the field it is about and says
// what happened; before, a location gone, a product gone and a target that
// would pass the column's top all marked the quantity with "could not be
// saved".
function test_stock_moves_hunt_every_refusal_has_its_field_and_text()
{
	$fields = array(
		'quantity' => 'transfer_quantity', 'same' => 'transfer_to', 'to' => 'transfer_to', 'to_disabled' => 'transfer_to',
		'location' => 'transfer_to', 'too_many' => 'transfer_to', 'from' => 'transfer_from', 'not_enough' => 'transfer_from',
		'untracked' => 'transfer_product', 'bundle' => 'transfer_product', 'product' => 'transfer_product', 'recycled' => 'transfer_product',
	);

	foreach ($fields as $error => $field) {
		pg_assert_same($field, pg_stock_transfer_error_field($error), 'the field of ' . $error);
		pg_assert_true(pg_stock_transfer_error_text($error) !== pg_stock_transfer_error_text('write'), $error . ' has its own sentence');
	}

	pg_assert_same('transfer_quantity', pg_stock_transfer_error_field('write'), 'anything else marks the quantity');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_stock_moves.php');
	pg_assert_true(strpos($screen, "mark_error(pg_stock_transfer_error_field(\$stock_done['error'])") !== false, 'the screen marks the field the module names');
}

// The Filter and Clear filters buttons stood in a 1/12 column: in Turkish
// "Süzgeçleri temizle" ran past the row and the page scrolled sideways at 1440.
function test_stock_moves_hunt_filter_buttons_take_their_width()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_stock_moves.php');

	pg_assert_true(strpos($screen, '<div class="col-12 lg:col-auto d-flex gap-2">') !== false, 'the buttons\' column is as wide as they are');
	pg_assert_true(strpos($screen, 'lg:col-1 d-flex gap-2') === false, 'never a twelfth of the row');
}

// A refused Transfer came back with data-pg-open-on-load, but the inline
// script ran before the Bootstrap module had set window.bootstrap, so
// pgUI.dialog.show() found no Dialog and the marked field stayed hidden.
function test_stock_moves_hunt_refused_transfer_reopens_after_bootstrap()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_stock_moves.php');
	$script = substr($screen, (int) strpos($screen, "getElementById(\\'stock_transfer_dialog\\')"), 600);

	pg_assert_true((bool) preg_match('/pgUI\.ready\(function \(\) \{\s*pgUI\.dialog\.show\(dialog\);/', $script), 'the dialog opens once pgUI is ready');
	pg_assert_true(strpos($script, 'setTimeout') === false, 'no timer');
	pg_assert_true(strpos($screen, 'bootstrap.Dialog') === false, 'no direct Bootstrap call');
}

// The reopened dialog focused Product even when From or Quantity was marked.
function test_stock_moves_hunt_refused_transfer_focuses_the_marked_field()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_stock_moves.php');

	foreach (array('transfer_product', 'transfer_from', 'transfer_to', 'transfer_quantity') as $field) {
		pg_assert_true(strpos($screen, 'id="' . $field . '" name="' . $field . '"\' . $stock_autofocus(\'' . $field . '\')') !== false, $field . ' can take the focus');
	}
}

// "Change" is a button's verb in the language files; the column that shows
// how many pieces a move added or took is headed by a noun.
function test_stock_moves_hunt_quantity_column_is_headed_by_a_noun()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/stock_moves.php');

	pg_assert_same(0, substr_count($source, "lang('Change')"), 'the verb of the buttons');
	pg_assert_same(2, substr_count($source, "lang('Quantity change')"), 'the list and the product card');
}
