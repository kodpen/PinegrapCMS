<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a variant row's picture strip on the product screen
 * (imageChip(), imageAddChip() and the plus's sheet in product_builder.js,
 * their pure part in pg_pics_menu.js): what the strip holds after a drag
 * and after the sheet ticks and unticks a picture, and a picture brought
 * from the sheet joining that variant only. The strip's order is what the
 * save posts as the variant's images, the first its cover.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

// The pure part of pg_pics_menu.js, run in node; null without node.
function variant_strip_js_run($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_pics_menu.js') . "\n"
		. "var P = window.pgPicsMenu.pure;\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgstrip') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A drag (SortableJS's old and new index) and an arrow key move one
// picture; the rest keep their order.
function test_variant_strip_saves_the_order_after_a_drag()
{
	$out = variant_strip_js_run('var v = ["a.jpg", "b.jpg", "c.jpg"]; return [
		P.variantMove(v, 0, 2),
		P.variantMove(v, 2, 0),
		P.variantMove(v, 1, 1),
		P.variantMove(v, 2, 5),
		P.variantMove(v, 0, -1),
		v
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('b.jpg', 'c.jpg', 'a.jpg'), $out[0], 'the cover dragged to the end');
	pg_assert_same(array('c.jpg', 'a.jpg', 'b.jpg'), $out[1], 'the last dragged first becomes the cover');
	pg_assert_same(array('a.jpg', 'b.jpg', 'c.jpg'), $out[2], 'dropped in its own place');
	pg_assert_same(array('a.jpg', 'b.jpg', 'c.jpg'), $out[3], 'past the end: nowhere to go');
	pg_assert_same(array('a.jpg', 'b.jpg', 'c.jpg'), $out[4], 'before the start: nowhere to go');
	pg_assert_same(array('a.jpg', 'b.jpg', 'c.jpg'), $out[5], 'the list given is not changed');
}

// The sheet lists the card's pictures of that moment, ticking the row's;
// a click ticks one on (it goes last) or off.
function test_variant_sheet_ticks_and_unticks()
{
	$out = variant_strip_js_run('var product = ["a.jpg", "b.jpg", "c.jpg"]; var v = ["c.jpg"]; return [
		P.variantSheet(product, v),
		P.variantToggle(v, "a.jpg"),
		P.variantToggle(P.variantToggle(v, "a.jpg"), "c.jpg"),
		P.variantToggle(["c.jpg"], "c.jpg"),
		P.variantToggle(v, ""),
		v
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('name' => 'a.jpg', 'on' => false, 'own' => false),
		array('name' => 'b.jpg', 'on' => false, 'own' => false),
		array('name' => 'c.jpg', 'on' => true, 'own' => false)), $out[0], 'the product\'s pictures in the card\'s order, the row\'s ticked');
	pg_assert_same(array('c.jpg', 'a.jpg'), $out[1], 'ticked on: joins at the end');
	pg_assert_same(array('a.jpg'), $out[2], 'ticked off: leaves the strip');
	pg_assert_same(array(), $out[3], 'the last one unticked leaves the strip empty');
	pg_assert_same(array('c.jpg'), $out[4], 'no name, no change');
	pg_assert_same(array('c.jpg'), $out[5], 'the list given is not changed');
}

// A picture chosen from Files or uploaded in the sheet joins the variant
// and not the product: the card's list stays as it was, and the sheet shows
// the picture after the product's, ticked and marked as the variant's own.
function test_variant_sheet_brought_picture_joins_the_variant_only()
{
	$out = variant_strip_js_run('var product = ["a.jpg", "b.jpg"]; var v = ["b.jpg"];
		var after = P.variantBring(v, ["new.jpg", "b.jpg", "new.jpg"]);
		return [after, product, P.variantSheet(product, after), P.variantBring(v, [])];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('b.jpg', 'new.jpg'), $out[0], 'joins the variant once, at the end');
	pg_assert_same(array('a.jpg', 'b.jpg'), $out[1], 'the product\'s pictures do not change');
	pg_assert_same(array(
		array('name' => 'a.jpg', 'on' => false, 'own' => false),
		array('name' => 'b.jpg', 'on' => true, 'own' => false),
		array('name' => 'new.jpg', 'on' => true, 'own' => true)), $out[2], 'the sheet shows it after the product\'s, ticked');
	pg_assert_same(array('b.jpg'), $out[3], 'nothing brought, nothing changed');
}

// The words of the strip and its sheet reach the product screen's script.
function test_variant_strip_labels_are_handed_to_the_script()
{
	$labels = pg_pb_picture_upload_labels();

	foreach (array('pics_variant_title', 'pics_variant_from', 'pics_variant_none', 'Choose from Files', 'Upload') as $key) {
		pg_assert_true(isset($labels[$key]) && $labels[$key] !== '', 'label ' . $key);
	}

	pg_assert_contains('{variant}', $labels['pics_variant_title'], 'the sheet names the variant');
}

// The strip is drawn from the tile recipe; the old chip button is gone.
function test_variant_strip_draws_small_tiles()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	pg_assert_contains('pg-pics-vt', $js, 'the small tile');
	pg_assert_true(strpos($js, 'btn btn-sm btn-outline theme-secondary pg-pb-chip-add') === false, 'no old button on the plus');
	pg_assert_contains("Sortable.create(", $js);
	pg_assert_contains('pg-pb-chip-input', $js, 'the strip still saves through its hidden inputs');

	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains('.pg-pics-vt {', $css, 'the recipe is in the look');
	pg_assert_contains('.pg-pics-vsheet {', $css, 'the sheet\'s recipe is in the look');
}
