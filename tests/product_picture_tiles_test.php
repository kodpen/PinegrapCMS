<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a tile of the Pictures card (pg_pb_render_picture_tile() in
 * product_builder.php): the cover draws the picture itself, any other tile
 * the 320 px panel thumb, a picture kept as its address is drawn as it is,
 * and the hidden input keeps the stored name.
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/image_engine.php');

function test_picture_tile_cover_draws_the_picture_itself()
{
	$html = pg_pb_render_picture_tile('lamp.jpg', true, '/');

	pg_assert_true(strpos($html, 'src="/lamp.jpg"') !== false, 'the cover draws the picture itself');
	pg_assert_true(strpos($html, 'data-pg-thumb="/lamp.jpg?w=320&amp;f=webp"') !== false, 'the cover keeps its thumb for a later place');
	pg_assert_true(strpos($html, 'pg-pic-mark-cover') !== false, 'the cover carries its mark');
	pg_assert_true(strpos($html, 'name="selected_images[]" value="lamp.jpg"') !== false, 'the hidden input keeps the stored name');
}

function test_picture_tile_other_places_draw_the_thumb()
{
	$html = pg_pb_render_picture_tile('lamp.jpg', false, '/');

	pg_assert_true(strpos($html, 'src="/lamp.jpg?w=320&amp;f=webp"') !== false, 'a tile past the first draws the panel thumb');
	pg_assert_true(strpos($html, 'data-pg-full="/lamp.jpg"') !== false, 'it keeps the picture for when it becomes the cover');
	pg_assert_true(strpos($html, 'pg-pic-mark-cover') === false, 'no cover mark');
	pg_assert_true(strpos($html, 'pg-pb-move') !== false && strpos($html, 'pg-pic-remove') !== false, 'the grip and Remove are drawn');
}

function test_picture_tile_address_is_drawn_as_it_is()
{
	$url = 'https://images.example.com/photo.jpg';
	$html = pg_pb_render_picture_tile($url, false, '/');

	pg_assert_true(strpos($html, 'src="' . $url . '"') !== false, 'a picture kept as its address is not asked for a thumb');
	pg_assert_true(strpos($html, 'value="' . $url . '"') !== false, 'the address is posted whole');
}

function test_picture_tile_escapes_the_name()
{
	$html = pg_pb_render_picture_tile('a"b<c>.jpg', false, '/');

	pg_assert_true(strpos($html, 'a"b<c>') === false, 'the name is escaped');
}

function test_picture_upload_labels_cover_every_word_the_card_script_says()
{
	$labels = pg_pb_picture_upload_labels();
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	preg_match_all("/label\\('(pics?_[a-z_]+)'\\)/", $script, $matches);

	pg_assert_true(count($matches[1]) > 10, 'the card script asks for its words by key');

	foreach (array_unique($matches[1]) as $key) {
		pg_assert_true(isset($labels[$key]) && $labels[$key] !== '', 'the label ' . $key . ' is handed over');
	}

	foreach (array('Close', 'Try again', 'Undo', 'Show') as $key) {
		pg_assert_true(isset($labels[$key]), 'the label ' . $key . ' is handed over');
	}
}

function test_picture_uploads_no_longer_use_the_bar_and_notice_under_the_card()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	pg_assert_true(strpos($script, 'pg_pb_image_progress') === false, 'no bar under the card');
	pg_assert_true(strpos($script, 'pg_pb_image_notice') === false, 'no notice box under the card');
	pg_assert_true(strpos($script, 'pg-pic-busy') !== false && strpos($script, 'pg-pic-fail') !== false, 'a file is a tile while it goes up, and when refused');
}

// A tile's facts come with the tile: a stored file's are its files row's,
// a picture kept as its address has none, a name whose row was deleted is
// "gone".
function test_picture_facts_of_a_present_file()
{
	$facts = pg_pb_picture_facts('lamp.jpg', array('id' => '12', 'name' => 'lamp.jpg', 'type' => 'jpg', 'folder' => '4', 'size' => '2936012', 'image_width' => '4000', 'image_height' => '3000', 'optimized' => '0'));

	pg_assert_same(array('state' => 'file', 'id' => 12, 'folder' => 4, 'width' => 4000, 'height' => 3000, 'bytes' => 2936012, 'type' => 'jpg', 'optimized' => false, 'edit' => false), $facts);
	pg_assert_same(true, pg_pb_picture_facts('lamp.jpg', array('id' => '12', 'name' => 'lamp.jpg', 'type' => 'jpg'), true)['edit'], 'a file the person may edit says so');
	pg_assert_same(false, pg_pb_picture_facts('gone.jpg', null, true)['edit'], 'a deleted file has nothing to edit');
	pg_assert_same(false, pg_pb_picture_facts('https://images.example.com/a.jpg', null, true)['edit'], 'an address has no file to edit');
	pg_assert_same(true, pg_pb_picture_facts('lamp.jpg', array('id' => '12', 'name' => 'lamp.jpg', 'type' => 'jpg', 'optimized' => '1'))['optimized'], 'an optimised file says so');
	pg_assert_same(0, pg_pb_picture_facts('lamp.jpg', array('id' => '12', 'name' => 'lamp.jpg', 'type' => 'jpg'))['width'], 'a size not measured yet is 0');
}

function test_picture_facts_of_a_missing_file()
{
	$facts = pg_pb_picture_facts('gone.jpg', null);

	pg_assert_same('gone', $facts['state'], 'a name with no files row is gone');
	pg_assert_same(0, $facts['id']);
	pg_assert_same('jpg', $facts['type'], 'its kind is still read from the name');
}

function test_picture_facts_of_an_outside_address()
{
	$facts = pg_pb_picture_facts('https://images.example.com/photo.jpg?w=1200', null);

	pg_assert_same('address', $facts['state'], 'a picture kept as its address');
	pg_assert_same(0, $facts['id']);
	pg_assert_same(0, $facts['bytes']);
}

function test_picture_tile_prints_its_facts_and_marks()
{
	$file = pg_pb_render_picture_tile('lamp.jpg', false, '/', pg_pb_picture_facts('lamp.jpg', array('id' => '12', 'name' => 'lamp.jpg', 'type' => 'jpg', 'folder' => '4', 'size' => '2048', 'image_width' => '800', 'image_height' => '600', 'optimized' => '1')));

	pg_assert_true(strpos($file, 'data-pg-state="file"') !== false && strpos($file, 'data-pg-id="12"') !== false && strpos($file, 'data-pg-folder="4"') !== false, 'the id and folder are printed');
	pg_assert_true(strpos($file, 'data-pg-w="800"') !== false && strpos($file, 'data-pg-h="600"') !== false && strpos($file, 'data-pg-bytes="2048"') !== false && strpos($file, 'data-pg-opt="1"') !== false, 'the size, weight and optimised are printed');
	pg_assert_true(strpos($file, 'pg-pic-menu') !== false, 'the menu button is drawn');
	pg_assert_true(strpos($file, 'data-pg-edit') === false, 'no edit right is printed unless the person has it');

	$editable = pg_pb_render_picture_tile('lamp.jpg', false, '/', pg_pb_picture_facts('lamp.jpg', array('id' => '12', 'name' => 'lamp.jpg', 'type' => 'jpg'), true));

	pg_assert_true(strpos($editable, 'data-pg-edit="1"') !== false, 'the edit right is printed for the menu\'s file actions');
	pg_assert_true(strpos($file, 'pg-pic-mark-bad') === false && strpos($file, 'bi-link-45deg') === false, 'a present file has no mark');

	$gone = pg_pb_render_picture_tile('gone.jpg', false, '/', pg_pb_picture_facts('gone.jpg', null));

	pg_assert_true(strpos($gone, 'pg-pic-mark-bad') !== false, 'a deleted file is marked "File is gone"');
	pg_assert_true(strpos($gone, '<img') === false && strpos($gone, 'pg-pic-gone') !== false, 'its icon stands in place of a broken picture');
	pg_assert_true(strpos($gone, 'value="gone.jpg"') !== false, 'the name is still posted, so a Save changes nothing');

	$address = pg_pb_render_picture_tile('https://images.example.com/photo.jpg', false, '/', pg_pb_picture_facts('https://images.example.com/photo.jpg', null));

	pg_assert_true(strpos($address, 'data-pg-state="address"') !== false && strpos($address, 'bi-link-45deg') !== false, 'a picture at an address is marked "Address"');
}

// The menu's entries by state (pg_pics_menu.js), run in node.
function picture_menu_js_run($body)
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
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_pics_menu.js') . "\n"
		. "var P = window.pgPicsMenu.pure;\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgpics') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_picture_menu_entries_by_state()
{
	$out = picture_menu_js_run('return [
		P.entries({ state: "file", folder: 4 }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "file", folder: 4 }, { index: 0, total: 3 }, false, 2400),
		P.entries({ state: "address" }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "gone", edit: false }, { index: 2, total: 3 }, false, 2400),
		P.entries({ state: "file", folder: 4 }, { index: 1, total: 3 }, true, 2400),
		P.entries({ state: "file", folder: 4 }, { index: 0, total: 1 }, true, 2400)
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('cover', 'view', '-', 'replace', 'files', '-', 'remove'), $out[0], 'a file the person may not edit has no file actions');
	pg_assert_same(array('view', '-', 'replace', 'files', '-', 'remove'), $out[1], 'the cover has no Make cover');
	pg_assert_same(array('cover', 'view', '~edit', '-', '~optimize', '~rotate_left', '~rotate_right', '-', 'replace', '-', 'remove'), $out[2], 'an address has no File Manager and its file actions greyed');
	pg_assert_same(array('cover', '-', 'replace', '-', 'remove'), $out[3], 'a gone file is replaced or removed');
	pg_assert_same(array('cover', 'earlier', 'later', 'view', '-', 'replace', 'files', '-', 'remove'), $out[4], 'the phone sheet adds the two moves');
	pg_assert_same(array('view', '-', 'replace', 'files', '-', 'remove'), $out[5], 'no move where there is nowhere to go');
}

// The file actions by state: Optimize until the file is optimised, then the
// inactive Optimized; Scale down only above the shop's ceiling.
function test_picture_menu_file_entries_by_state()
{
	$out = picture_menu_js_run('return [
		P.entries({ state: "file", edit: true, width: 4000, height: 3000, optimized: false }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "file", edit: true, width: 2400, height: 1600, optimized: false }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "file", edit: true, width: 1200, height: 3000, optimized: true }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "file", edit: true, width: 0, height: 0, optimized: true }, { index: 0, total: 1 }, false, 2400),
		P.entries({ state: "file", edit: true, width: 4000, height: 3000 }, { index: 1, total: 3 }, false, 0),
		P.entries({ state: "gone", edit: true }, { index: 1, total: 3 }, false, 2400)
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('cover', 'view', 'edit', '-', 'optimize', 'scale', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[0], 'not optimised and above the ceiling: every file action');
	pg_assert_same(array('cover', 'view', 'edit', '-', 'optimize', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[1], 'at the ceiling: no Scale down');
	pg_assert_same(array('cover', 'view', 'edit', '-', '~optimized', 'scale', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[2], 'optimised and taller than the ceiling: Optimized greyed, Scale down offered');
	pg_assert_same(array('view', 'edit', '-', '~optimized', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[3], 'a size not measured has no Scale down');
	pg_assert_same(array('cover', 'view', 'edit', '-', 'optimize', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[4], 'no ceiling, no Scale down');
	pg_assert_same(array('cover', '-', 'replace', '-', 'remove'), $out[5], 'a deleted file has no file actions');
}

// What the line under the tiles says after a file action answered.
function test_picture_menu_says_the_result()
{
	$out = picture_menu_js_run('var L = function (k) { return { bytes: "{before} → {after}", optimized: "{file} optimized.", scaled: "{file} scaled down to {w} × {h} px.", as_small: "{file} is already as small as we can make it.", turned_left: "{file} turned left.", turned_right: "{file} turned right.", failed: "Failed." }[k] || k; };
		var size = function (b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + " MB" : Math.round(b / 1024) + " KB"; };
		return [
			P.said({ status: "success", action: "optimize", changed: true, bytes_before: 2936012, bytes_after: 655360, facts: {} }, "lamp.jpg", L, size),
			P.said({ status: "success", action: "scale", changed: true, bytes_before: 2936012, bytes_after: 655360, facts: { width: 2400, height: 1800 } }, "lamp.jpg", L, size),
			P.said({ status: "success", action: "optimize", changed: false, bytes_before: 1, bytes_after: 1 }, "lamp.jpg", L, size),
			P.said({ status: "success", action: "rotate_left", changed: true }, "lamp.jpg", L, size),
			P.said({ status: "error", message: "Access denied" }, "lamp.jpg", L, size),
			P.said({ status: "success", action: "facts", changed: false }, "lamp.jpg", L, size)
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('tone' => 'ok', 'lead' => 'lamp.jpg optimized.', 'rest' => '2.8 MB → 640 KB'), $out[0]);
	pg_assert_same(array('tone' => 'ok', 'lead' => 'lamp.jpg scaled down to 2400 × 1800 px.', 'rest' => '2.8 MB → 640 KB'), $out[1]);
	pg_assert_same('lamp.jpg is already as small as we can make it.', $out[2]['lead'], 'nothing gained');
	pg_assert_same('lamp.jpg turned left.', $out[3]['lead']);
	pg_assert_same(array('tone' => 'bad', 'lead' => 'Access denied', 'rest' => ''), $out[4], 'a refusal says the server\'s sentence');
	pg_assert_same(null, $out[5], 'reading the facts again says nothing');
}

function test_picture_menu_facts_line()
{
	$out = picture_menu_js_run('var L = function (k) { return { px: "{w} × {h} px", gone: "File is gone", address: "Address" }[k] || k; };
		var size = function (b) { return (b / 1048576).toFixed(1) + " MB"; };
		return [
			P.factsLine({ state: "file", width: 4000, height: 3000, bytes: 2936012, type: "jpg" }, L, size),
			P.factsLine({ state: "file", width: 0, height: 0, bytes: 2936012, type: "png" }, L, size),
			P.factsLine({ state: "file", width: 10, height: 10, bytes: 0, type: "webp" }, L, size),
			P.factsLine({ state: "gone", type: "jpg" }, L, size),
			P.factsLine({ state: "address", host: "images.example.com" }, L, size)
		];');

	if ($out === null) {
		return;
	}

	pg_assert_same('4000 × 3000 px · 2.8 MB · JPEG', $out[0]);
	pg_assert_same('2.8 MB · PNG', $out[1], 'a size not measured is left out');
	pg_assert_same('10 × 10 px · WEBP', $out[2]);
	pg_assert_same('File is gone', $out[3]);
	pg_assert_same('Address · images.example.com', $out[4]);
}

// Replace on the card hands its pick to software_image_picker(), which the
// product screen patches to send a pick to the variant strip that last
// opened the picker (pickerTarget). Replace clears that target first, or
// after a variant strip's "Choose from Files" the new picture went into
// that strip and the card's tile was not replaced.
function test_picture_replace_goes_to_the_card_after_a_variant_strip_pick()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	$start = strpos($script, 'function replacePicture(');
	pg_assert_true($start !== false, 'product_builder.js has replacePicture()');

	$end = strpos($script, "\n    }\n", $start);
	$body = substr($script, $start, $end - $start);
	$clear = strpos($body, 'pickerTarget = null;');
	$hand = strpos($body, 'window.software_image_picker(');

	pg_assert_true($hand !== false, 'Replace hands its pick to software_image_picker()');
	pg_assert_true($clear !== false && $clear < $hand, 'Replace clears the variant strip target before handing its pick on');
}

// A kind the image engine cannot take (an SVG, an AVIF) has Optimize and
// the turns greyed and no Scale down: the server refuses each of them on
// such a file (pg_optimizable_image_types(), pg_file_rotatable_types()).
// A kind the tile does not know is left to the server.
function test_picture_menu_greys_the_file_actions_on_a_kind_the_engine_cannot_take()
{
	$out = picture_menu_js_run('return [
		P.entries({ state: "file", edit: true, type: "svg", width: 4000, height: 3000 }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "file", edit: true, type: "tif", width: 4000, height: 3000 }, { index: 1, total: 3 }, false, 2400),
		P.entries({ state: "file", edit: true, type: "JPG", width: 4000, height: 3000 }, { index: 1, total: 3 }, false, 2400),
		P.engineTypes
	];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('cover', 'view', 'edit', '-', '~optimize', '~rotate_left', '~rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[0], 'an SVG: Optimize and the turns greyed, no Scale down');
	pg_assert_same(array('cover', 'view', 'edit', '-', '~optimize', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[1], 'a .tif turns but is not optimized');
	pg_assert_same(array('cover', 'view', 'edit', '-', 'optimize', 'scale', 'rotate_left', 'rotate_right', '-', 'replace', 'files', '-', 'remove'), $out[2], 'the kind is read in any case');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_file_actions.php');

	pg_assert_same(pg_optimizable_image_types(), $out[3]['optimize'], 'the menu\'s optimizable kinds are the server\'s');
	pg_assert_same(pg_file_rotatable_types(), $out[3]['rotate'], 'the menu\'s turnable kinds are the server\'s');
}
