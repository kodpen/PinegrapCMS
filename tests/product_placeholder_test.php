<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's placeholder picture
 * (includes/fn/product_placeholder.php) and for what a bulk row of new
 * products says and does with its pictures (includes/workspace/bulk.php):
 * the words of the tile and its document, a row that asks for a
 * placeholder, the card's count of a row's pictures, and the order the
 * runner draws, writes and takes back in.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_placeholder.php');

function test_product_placeholder_text()
{
	$latin = function ($text) {
		return (bool) preg_match('/^[\x20-\x7E]+$/', $text);
	};

	pg_assert_same('Ivory silk scarf', pg_product_placeholder_text("  Ivory \n silk scarf ", 'SCARF-01', $latin), 'the Product Name, on one line');
	pg_assert_same('SCARF-01', pg_product_placeholder_text('', 'SCARF-01', $latin), 'no Product Name');
	pg_assert_same('SCARF-01', pg_product_placeholder_text('وشاح', 'SCARF-01', $latin), 'letters the server does not draw');
	pg_assert_same('', pg_product_placeholder_text('وشاح', 'حرير', $latin), 'neither: a tile without words');
}

// The document is one image_draw.php draws whole: a field it does not know
// would leave the tile to a browser, which is never there.
function test_product_placeholder_document()
{
	pg_product_placeholder_load();

	$can = array('shapes' => true, 'text' => true, 'icons' => false, 'svg' => false, 'pictures' => array(), 'paused' => 0, 'engine' => 'x');
	$look = pg_product_placeholder_look();
	$doc = pg_product_placeholder_document(array('Ivory silk scarf', 'with a hem'), 640.0);
	$plan = pg_image_draw_plan($doc, $can);

	pg_assert_same('', $plan['error'], 'drawn by the server');
	pg_assert_same(array($look['side'], $look['side']), array($plan['width'], $plan['height']), 'a square');
	pg_assert_same("Ivory silk scarf\nwith a hem", $doc['layers'][1]['text']);
	pg_assert_same((float) $look['side'], round(2 * $doc['layers'][1]['y'] + $doc['layers'][1]['h'], 1), 'the words in the middle, down');
	pg_assert_same((float) $look['side'], (float) (2 * $doc['layers'][1]['x'] + $doc['layers'][1]['w']), 'and across');
	pg_assert_same(array('solid', 0), array($doc['layers'][0]['fill'], $doc['layers'][0]['stroke']), 'a filled tile, no outline');

	$bare = pg_product_placeholder_document(array());

	pg_assert_same(1, count($bare['layers']), 'no words, no text layer');
	pg_assert_same('', pg_image_draw_plan($bare, $can)['error']);
	pg_assert_true($look['lines'] * $look['size'] * $look['lineHeight'] <= $look['side'] - 2 * $look['pad'], 'the most lines fit');
}

function test_product_placeholder_bulk_row()
{
	$types = pg_test_ws_change_types();
	$rows = function ($row) use ($types) {
		return ws_bulk_create_rows('product', array($row), $types['product']);
	};

	foreach (array(true, 1, '1') as $yes) {
		pg_assert_same(array('name' => 'SCARF-01', 'placeholder' => true), $rows(array('name' => 'SCARF-01', 'placeholder' => $yes))['rows'][0] ?? null, 'asked for');
	}

	pg_assert_same(array('name' => 'SCARF-01'), $rows(array('name' => 'SCARF-01', 'placeholder' => false))['rows'][0] ?? null, 'not asked for');
	pg_assert_same(array('name' => 'SCARF-01', 'images' => array('a.jpg')), $rows(array('name' => 'SCARF-01', 'images' => array('a.jpg'), 'placeholder' => false))['rows'][0] ?? null);

	$both = $rows(array('name' => 'SCARF-01', 'images' => array('a.jpg'), 'placeholder' => true));

	pg_assert_false($both['ok'], 'pictures and a placeholder');
	pg_assert_contains('rows[0]', $both['error']);
	pg_assert_true($rows(array('name' => 'SCARF-01', 'images' => array(), 'placeholder' => true))['ok'], 'an empty list is no picture');
	pg_assert_same(array('name' => 'SCARF-01'), ws_bulk_create_fields(array('name' => 'SCARF-01', 'placeholder' => true)), 'no field of the product');
}

// The card says what pictures a row brings, and nothing where it brings none.
function test_product_placeholder_bulk_sample()
{
	$to = function ($row, $price = '120.00') {
		return ws_bulk_create_sample_row($row + array('name' => 'SCARF-01', 'short_description' => 'Scarf'), $price)['to'];
	};

	pg_assert_same('Product ID / SKU: SCARF-01 · 120.00', $to(array()));
	pg_assert_same('Product ID / SKU: SCARF-01 · 120.00', $to(array('images' => array())));
	pg_assert_same('Product ID / SKU: SCARF-01 · 120.00 · 1 picture', $to(array('images' => array('a.jpg'))));
	pg_assert_same('Product ID / SKU: SCARF-01 · 120.00 · 2 pictures', $to(array('images' => array('a.jpg', 'b.jpg'))));
	pg_assert_same('Product ID / SKU: SCARF-01 · a placeholder picture', $to(array('placeholder' => true), ''));
	pg_assert_same('2 pictures', ws_bulk_create_sample_row(array('name' => 'SCARF-01', 'images' => array('a.jpg', 'b.jpg')), '')['to'], 'no Product Name, no price');
}

// Drawn after the row's place is kept and before the product is made; taken
// away again when the product is not made.
function test_product_placeholder_bulk_runner()
{
	$code = pg_test_function_source('ws_bulk_create_row');
	$at = array_map(function ($call) use ($code) {
		$place = strpos($code, $call);
		pg_assert_true($place !== false, $call);

		return $place;
	}, array('pg_product_placeholder_refusal(', 'ws_bulk_save_state(', 'pg_product_placeholder_make(', 'ws_change_write(', 'pg_product_placeholder_drop('));
	$sorted = $at;
	sort($sorted);

	pg_assert_same($sorted, $at, 'the order');
	pg_assert_contains('pg_product_placeholder_refusal(', pg_test_function_source('ws_bulk_create_input'), 'refused when proposed, too');
}

function test_product_placeholder_folder()
{
	$code = pg_test_function_source('pg_top_folder_named');

	pg_assert_contains('pg_recycle_bin_folder_ids(', $code, 'never one in the Recycle Bin');
	pg_assert_contains("'public'", $code, 'a folder a visitor opens');
	pg_assert_contains('pg_folder_edit_access(', pg_test_function_source('pg_product_placeholder_refusal'), 'with the applying person\'s rights');
}

function test_product_placeholder_is_told()
{
	$bulk = pg_test_function_source('ws_bulk_guide');

	pg_assert_contains('placeholder: true', $bulk);
	pg_assert_contains('offer the choice in your answer (no pictures, files already on the site, or placeholders) and add none on your own', $bulk);
	pg_assert_contains('placeholder: true', ws_api_changes_param('The person')['description']);
}
