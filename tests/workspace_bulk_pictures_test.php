<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card that gives many products their pictures
 * (includes/workspace/bulk_pictures.php): the rows it takes, what a product
 * has after a row, what the card says, a row taken out, a product deleted
 * meanwhile, and what Pinegrap AI reads of a folder's pairs
 * (ws_ai_pp_answer()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

function workspace_bulk_pictures_test_rows($rows)
{
	return ws_bulk_pictures_rows($rows, array(30, 100), 'https://example.com/');
}

function workspace_bulk_pictures_test_card()
{
	$spec = array('type' => 'product', 'action' => 'update', 'operation' => 'pictures', 'value' => 'add',
		'values' => array(4 => array('a.jpg'), 9 => array('b.jpg')), 'had' => array(4 => array(), 9 => array('x.jpg')), 'codes' => array(4 => 'A', 9 => 'B'));
	$state = array('matched' => 2, 'sample' => array(array('label' => 'A', 'from' => '', 'to' => '1', 'row' => 4), array('label' => 'B', 'from' => '', 'to' => '1', 'row' => 9)));

	return array($spec, $state);
}

function test_ws_bulk_pictures_rows()
{
	$read = workspace_bulk_pictures_test_rows(array(array('id' => 4, 'images' => array('a.jpg', 'https://example.com/b.jpg', 'a.jpg')), array('sku' => ' MUG ', 'images' => 'c.jpg')));

	pg_assert_same(array(array('id' => 4, 'sku' => '', 'images' => array('a.jpg', 'b.jpg')), array('id' => 0, 'sku' => 'MUG', 'images' => array('c.jpg'))), $read['rows']);

	foreach (array(
		array(array('images' => array('a.jpg'))),
		array(array('id' => 4)),
		array(array('id' => 4, 'images' => array())),
		array(array('id' => 4, 'images' => array(str_repeat('a', 101)))),
		array(array('id' => 4, 'images' => array('a.jpg')), array('id' => 4, 'images' => array('b.jpg'))),
		array(array('sku' => 'mug', 'images' => array('a.jpg')), array('sku' => 'MUG', 'images' => array('b.jpg'))),
	) as $rows) {
		$read = workspace_bulk_pictures_test_rows($rows);
		pg_assert_false($read['ok'], json_encode($rows));
		pg_assert_contains('rows[' . (count($rows) - 1) . ']', $read['error'], 'the row is named');
	}

	foreach (array(null, array(), array('id' => 4, 'images' => array('a.jpg')), 'text') as $rows) {
		pg_assert_false(workspace_bulk_pictures_test_rows($rows)['ok']);
	}
}

function test_ws_bulk_pictures_limit_of_rows()
{
	$rows = array();

	for ($id = 1; $id <= WS_BULK_PICTURES_MAX; $id++) {
		$rows[] = array('id' => $id, 'images' => array($id . '.jpg'));
	}

	pg_assert_true(workspace_bulk_pictures_test_rows($rows)['ok']);
	$rows[] = array('id' => $id, 'images' => array('a.jpg'));
	pg_assert_contains((string) WS_BULK_PICTURES_MAX, workspace_bulk_pictures_test_rows($rows)['error']);
}

function test_ws_bulk_pictures_after()
{
	pg_assert_same(array('x.jpg', 'a.jpg', 'b.jpg'), ws_bulk_pictures_after(array('x.jpg', 'a.jpg'), array('a.jpg', 'b.jpg'), 'add'), 'after the ones it has, each once');
	pg_assert_same(array('a.jpg'), ws_bulk_pictures_after(array('x.jpg'), array('a.jpg'), 'replace'));
	pg_assert_same(array('x.jpg', 'a.jpg'), ws_bulk_pictures_after(array('tile.png', 'x.jpg'), array('a.jpg'), 'add', array('tile.png')), 'a placeholder gives way');
	pg_assert_same(array('x.jpg'), ws_bulk_pictures_after(array('x.jpg'), array('x.jpg'), 'add'), 'nothing new');
}

// The database finds a file whatever the case of the name: "Mug.JPG" on an
// imported product is the file mug.jpg.
function test_ws_bulk_pictures_names_in_another_case()
{
	pg_assert_same(array('Mug.JPG', 'b.jpg'), ws_bulk_pictures_after(array('Mug.JPG'), array('mug.jpg', 'b.jpg'), 'add'), 'the picture is not put on twice');
	pg_assert_same(array('a.jpg'), ws_bulk_pictures_after(array('Tile.PNG'), array('a.jpg'), 'add', array('tile.png')), 'the placeholder still gives way');
	pg_assert_same(array('ÇAY.jpg'), ws_bulk_pictures_names(array('ÇAY.jpg', 'çay.jpg')));
	pg_assert_same(array('https://cdn.example.com/A.jpg', 'https://cdn.example.com/a.jpg'), ws_bulk_pictures_names(array('https://cdn.example.com/A.jpg', 'https://cdn.example.com/a.jpg')), 'on another site the case can tell two pictures apart');
	pg_assert_same(array('b.jpg'), ws_bulk_pictures_new(array('mug.jpg', 'b.jpg'), array('Mug.JPG'), 'add'));
	pg_assert_true(ws_bulk_pictures_same(array('Mug.JPG'), array('mug.jpg')));
	pg_assert_false(ws_bulk_pictures_same(array('b.jpg', 'mug.jpg'), array('mug.jpg', 'b.jpg')), 'the order counts');
	pg_assert_same('1 picture: a.jpg · in place of its placeholder', ws_bulk_pictures_text(array('Tile.PNG'), array('a.jpg'), 'add', array('tile.png')));

	$product = array('name' => 'MUG', 'short_description' => 'Mug', 'images' => array('Mug.JPG'), 'placeholders' => array());
	$out = ws_ai_pp_answer(array('pairs' => array(3 => array('mug.jpg')), 'none' => array(), 'several' => array(), 'longer' => array()), array(3 => $product));
	pg_assert_same(array('MUG'), $out['already_on_their_product']);
	pg_assert_same(array(), $out['pairs']);
}

// A product with a placeholder in front of a picture of its own: giving it
// that picture takes the placeholder off.
function test_ws_bulk_pictures_the_placeholder_alone_goes()
{
	$has = array('tile.png', 'mug.jpg');

	pg_assert_same(array('mug.jpg'), ws_bulk_pictures_new(array('mug.jpg'), $has, 'add', array('tile.png')), 'the row is written, not skipped');
	pg_assert_same(array('mug.jpg'), ws_bulk_pictures_after($has, array('mug.jpg'), 'add', array('tile.png')));
	pg_assert_same(array('b.jpg'), ws_bulk_pictures_new(array('mug.jpg', 'b.jpg'), $has, 'add', array('tile.png')), 'a new one: only that is told');
	pg_assert_same(array(), ws_bulk_pictures_new(array('mug.jpg'), array('mug.jpg'), 'add', array()));
	pg_assert_same('1 picture: mug.jpg · in place of its placeholder', ws_bulk_pictures_text($has, array('mug.jpg'), 'add', array('tile.png')));
	pg_assert_same('1 picture: b.jpg · added after the 1 it has', ws_bulk_pictures_text($has, array('b.jpg'), 'add', array('tile.png')));

	$product = array('name' => 'MUG', 'short_description' => 'Mug', 'images' => $has, 'placeholders' => array('tile.png'));
	$out = ws_ai_pp_answer(array('pairs' => array(3 => array('mug.jpg')), 'none' => array(), 'several' => array(), 'longer' => array()), array(3 => $product));
	pg_assert_same(array(array('id' => 3, 'sku' => 'MUG', 'name' => 'Mug', 'images' => array('mug.jpg'), 'has' => 1, 'has_placeholder' => true)), $out['pairs']);
}

function test_ws_bulk_pictures_card_says_what_becomes_of_the_pictures()
{
	pg_assert_same('1 picture: a.jpg', ws_bulk_pictures_text(array(), array('a.jpg'), 'add'));
	pg_assert_same('2 pictures: a.jpg, b.jpg · added after the 1 it has', ws_bulk_pictures_text(array('x.jpg'), array('a.jpg', 'b.jpg'), 'add'));
	pg_assert_same('1 picture: a.jpg · in place of the 3 it has', ws_bulk_pictures_text(array('x', 'y', 'z'), array('a.jpg'), 'replace'));
	pg_assert_same('1 picture: a.jpg · in place of its placeholder', ws_bulk_pictures_text(array('t.png'), array('a.jpg'), 'add', array('t.png')));
	pg_assert_same('7 pictures: 1, 2, 3, 4, 5, 2 more', ws_bulk_pictures_text(array(), array('1', '2', '3', '4', '5', '6', '7'), 'add'));
	pg_assert_contains('added to the ones they have', ws_bulk_pictures_summary('add', 3));
	pg_assert_contains('in place of the ones they have', ws_bulk_pictures_summary('replace', 3));
}

function test_ws_bulk_pictures_without_a_row()
{
	list($spec, $state) = workspace_bulk_pictures_test_card();
	$left = ws_bulk_pictures_without($spec, $state, 4);

	pg_assert_same(array(9), array_keys($left['spec']['values']));
	pg_assert_same(array(9), array_keys($left['spec']['had']));
	pg_assert_same(array(1, array('B')), array($left['state']['matched'], array_column($left['state']['sample'], 'label')));
	pg_assert_same(null, ws_bulk_pictures_without($left['spec'], $left['state'], 9), 'the last row stays');
	pg_assert_same(null, ws_bulk_pictures_without($spec, $state, 5), 'a product not on the card');
}

// A product deleted after the card was made keeps its place, so that it is
// named as left out rather than missing from the count.
function test_ws_bulk_pictures_match_and_unwritten()
{
	list($spec) = workspace_bulk_pictures_test_card();

	pg_assert_same(array('ids' => array(4, 9), 'total' => 2), ws_bulk_match($spec));
	pg_assert_false(ws_bulk_pictures_is(array('operation' => 'values')));

	$code = pg_test_function_source('ws_bulk_pictures_write');
	$at = array_map(function ($call) use ($code) {
		$place = strpos($code, $call);
		pg_assert_true($place !== false, $call);

		return $place;
	}, array("ws_change_record('product'", 'ws_change_allowed(', 'ws_bulk_pictures_refusal(', 'ws_bulk_save_state(', 'ws_change_write('));
	$sorted = $at;
	sort($sorted);
	pg_assert_same($sorted, $at, 'the right and the files are asked, the place kept, then written');
	pg_assert_contains("ws_change_check(\$viewer, 'product', 'update'", pg_test_function_source('ws_bulk_pictures_refusal'));
}

function test_ws_bulk_pictures_on_the_talks_card()
{
	list(, $state) = workspace_bulk_pictures_test_card();
	$entry = array('id' => 3, 'type' => 'product', 'action' => 'bulk', 'status' => 'pending', 'can_apply' => true, 'fields' => array(array('label' => 'A', 'from' => '', 'to' => '1'), array('label' => 'B', 'from' => '', 'to' => '1')), 'bulk' => array('total' => 2));
	$card = ws_talk_change_card(ws_bulk_pictures_entry($entry, $state['sample'], false), '');

	pg_assert_same(array(4, 9), array_column($card['rows'], 'row'));
	pg_assert_same(array(true, 0), array($card['take_out'], $card['more']));
	pg_assert_false(ws_talk_change_card(ws_bulk_pictures_entry($entry, $state['sample'], true), '')['take_out'], 'a job\'s card');
	pg_assert_false(ws_talk_change_card(ws_bulk_pictures_entry(array('can_apply' => false) + $entry, $state['sample'], false), '')['take_out'], 'a reader who may not apply it');
	pg_assert_false(ws_talk_change_card(ws_bulk_pictures_entry($entry, array_slice($state['sample'], 0, 1), false), '')['take_out'], 'one row');

	$entry['fields'] = array_fill(0, 12, $entry['fields'][0]);
	pg_assert_same(12, count(ws_talk_change_card(ws_bulk_pictures_entry($entry, array(), false), '')['rows']), 'every row is approved, so every row is shown');

	$entry['status'] = 'applied';
	$entry['bulk']['progress'] = array('done' => 1, 'skipped' => 1, 'failed' => 0, 'total' => 2, 'errors' => array('B: gone'));
	pg_assert_contains('B: gone', ws_talk_change_card(ws_bulk_pictures_entry($entry, $state['sample'], false), '')['note']);
}

function test_ws_ai_pp_answer()
{
	$product = function ($name, $images = array(), $tiles = array()) {
		return array('name' => $name, 'short_description' => 'N ' . $name, 'images' => $images, 'placeholders' => $tiles);
	};
	$found = array('pairs' => array(7 => array('B.jpg', 'B-2.jpg'), 3 => array('A.jpg'), 5 => array('C.jpg')), 'none' => array('banner.jpg'), 'several' => array('S.jpg' => array('S', 'Ş')), 'longer' => array('A1.jpg' => 'A'));
	$out = ws_ai_pp_answer($found, array(7 => $product('B', array('B.jpg')), 3 => $product('A', array('t.png'), array('t.png')), 5 => $product('C', array('C.jpg'))));

	pg_assert_same(array(
		array('id' => 3, 'sku' => 'A', 'name' => 'N A', 'images' => array('A.jpg'), 'has' => 0, 'has_placeholder' => true),
		array('id' => 7, 'sku' => 'B', 'name' => 'N B', 'images' => array('B-2.jpg'), 'has' => 1),
	), $out['pairs'], 'only the pictures a product does not have, by code');
	pg_assert_same(array('C'), $out['already_on_their_product']);
	pg_assert_same(array('banner.jpg'), $out['no_product']);
	pg_assert_same(array(array('file' => 'S.jpg', 'products' => array('S', 'Ş'))), $out['several_products']);
	pg_assert_same(array(array('file' => 'A1.jpg', 'code' => 'A')), $out['name_goes_on_after_the_code']);
	pg_assert_false(isset($out['next']));
}

// A long folder comes in parts that each fit one answer, and no pair is
// lost between them.
function test_ws_ai_pp_answer_in_parts()
{
	$pairs = array();
	$products = array();
	$none = array();

	for ($id = 1; $id <= 260; $id++) {
		$pairs[$id] = array('CODE-' . $id . '-front.jpg', 'CODE-' . $id . '-back.jpg');
		$products[$id] = array('name' => 'CODE-' . $id, 'short_description' => 'A product with a name', 'images' => array(), 'placeholders' => array());
		$none[] = 'a-picture-of-something-else-' . $id . '.jpg';
	}

	$ids = array();
	$offset = 0;

	do {
		$out = ws_ai_pp_answer(array('pairs' => $pairs, 'none' => $none, 'several' => array(), 'longer' => array()), $products, $offset);
		pg_assert_true(ws_ai_answer_length($out) < WS_AI_ANSWER_MAX, 'one answer');
		pg_assert_true(count($out['pairs']) <= WS_BULK_PICTURES_MAX, 'one card');
		pg_assert_same($offset === 0, isset($out['no_product']), 'the unplaced files once');
		$ids = array_merge($ids, array_column($out['pairs'], 'id'));
		$offset = $out['next'] ?? 0;
	} while ($offset > 0);

	pg_assert_same(range(1, 260), $ids);
}

function test_ws_ai_pp_folders_named()
{
	$folders = array(array('id' => 4, 'name' => 'Ürün Resimleri'), array('id' => 5, 'name' => 'Banners'), array('id' => 6, 'name' => 'Old banners'), array('id' => 7, 'name' => '2026'));
	$ids = function ($asked) use ($folders) {
		return array_column(ws_ai_pp_folders_named($folders, $asked), 'id');
	};

	pg_assert_same(array(4), $ids('ürün resimleri'));
	pg_assert_same(array(4), $ids('urun_resimleri'));
	pg_assert_same(array(5), $ids('5'));
	pg_assert_same(array(7), $ids('2026'), 'a name of digits');
	pg_assert_same(array(5), $ids('banners'), 'the whole name before a part of it');
	pg_assert_same(array(5, 6), $ids('banner'));
	pg_assert_same(array(), $ids('nothing'));
	pg_assert_same(array(), $ids(''));
}
