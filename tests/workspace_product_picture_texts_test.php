<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the alt texts of a product's pictures in a Workspace change
 * (includes/workspace/product_picture_texts.php): the texts it takes, what a
 * change names of them, the card's rows, the card for many products and the
 * reads that tell which pictures have none.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');

function test_ws_pt_value_is_a_plain_line_for_each_picture()
{
	$read = function ($value) {
		return ws_pt_value($value, array(3, 255), 'https://example.com/');
	};

	pg_assert_same(array('a b.jpg' => 'Red mug on a table', 'c.jpg' => '', 'd.jpg' => ''), $read(array('https://example.com/a%20b.jpg' => " Red mug\n on a  table ", 'c.jpg' => null, 'd.jpg' => '')));
	pg_assert_same(str_repeat('ş', 255), $read(array('a.jpg' => str_repeat('ş', 255)))['a.jpg'], 'the longest');

	foreach (array('a.jpg', array(), array('a text'), array('' => 'x'), array('a.jpg' => array('x')), array('a.jpg' => 5), array('a.jpg' => str_repeat('a', 256)),
		array('a.jpg' => 'x', 'https://example.com/a.jpg' => 'y'), array('a.jpg' => '', 'b.jpg' => '', 'c.jpg' => '', 'd.jpg' => '')) as $wrong) {
		pg_assert_same(null, $read($wrong));
	}
}

// A change keeps only what differs, by the names the product holds, and is
// laid against the pictures it names alone.
function test_ws_pt_pair_and_now()
{
	$has = ws_pt_record(array('A.jpg', 'b.jpg', 'c.jpg'), array('a.jpg' => 'Mug', 'c.jpg' => 'Lid'));

	pg_assert_same(array('A.jpg' => 'Mug', 'b.jpg' => '', 'c.jpg' => 'Lid'), $has);

	$pair = ws_pt_pair($has, array('a.jpg' => 'Red mug', 'b.jpg' => '', 'c.jpg' => ''));

	pg_assert_same(array('from' => array('A.jpg' => 'Mug', 'c.jpg' => 'Lid'), 'to' => array('A.jpg' => 'Red mug', 'c.jpg' => '')), $pair);
	pg_assert_same(array('from' => array(), 'to' => array()), ws_pt_pair($has, array('b.jpg' => '')), 'nothing to change');
	pg_assert_same($pair['from'], ws_pt_now(array('b.jpg' => 'New') + $has, $pair['from']), 'another picture\'s text leaves it standing');
	pg_assert_true(ws_pt_now(array('A.jpg' => 'Other') + $has, $pair['from']) !== $pair['from']);

	// The field runs through the change's own shape, pair and stale check.
	$field = array('image_alts', array(100, 255), 'Alt text', '__image_alts');

	pg_assert_same(array('a.jpg' => 'x'), ws_change_value($field, array('a.jpg' => ' x ')));
	pg_assert_same($pair, ws_pf_pair($field, $has, array('a.jpg' => 'Red mug', 'c.jpg' => '')));
	pg_assert_same($pair['from'], ws_pf_now($field, $has, $pair['from']));
	pg_assert_same($has, ws_change_current_value($field, array('__image_alts' => $has)));
	pg_assert_contains('255', ws_change_value_refusal($field, 'x', 'Alt text'));
}

function test_ws_pt_refusal_and_new_names()
{
	pg_assert_same('', ws_pt_refusal(array('A.JPG' => 'x', 'new.png' => 'y'), array('a.jpg', 'new.png')));
	pg_assert_contains('other.jpg', ws_pt_refusal(array('other.jpg' => 'x'), array('a.jpg')));
	pg_assert_same(array('talk-1.png' => 'x', 'b.jpg' => 'y'), ws_pt_renamed(array('talk.png' => 'x', 'b.jpg' => 'y'), array('b.jpg', 'talk.png'), array('b.jpg', 'talk-1.png')));
}

// One row a picture: the picture, the old and the new text, and who else
// shows it.
function test_ws_pt_rows()
{
	$item = array('name' => 'image_alts', 'from' => array('a.jpg' => 'Mug', 'b.jpg' => 'Lid'), 'to' => array('a.jpg' => 'Red <b>mug</b>', 'b.jpg' => ''), 'shared' => array('b.jpg' => 2));
	$field = array('image_alts', array(100, 255), 'Alt text', '__image_alts');
	$rows = ws_cp_rows(array('status' => 'pending', 'record_id' => 4), $field, $item, 'update');

	pg_assert_same(2, count($rows));
	pg_assert_same(array('Mug', 'Red <b>mug</b>', 'a.jpg', ''), array($rows[0]['from'], $rows[0]['to'], $rows[0]['picture']['name'], $rows[0]['about']));
	pg_assert_contains('a.jpg', $rows[0]['label']);
	pg_assert_same(array('Lid', 'No alt text'), array($rows[1]['from'], $rows[1]['to']));
	pg_assert_contains('2 other products', $rows[1]['about']);
	pg_assert_same(array('a.jpg: Mug', 'b.jpg: No alt text'), ws_pt_show(array('a.jpg' => 'Mug', 'b.jpg' => '')));

	$card = ws_talk_change_card(array('id' => 1, 'type' => 'product', 'action' => 'update', 'status' => 'pending', 'fields' => $rows), 'bi-box');

	pg_assert_same($rows[1]['picture'], $card['rows'][1]['picture'], 'the talk\'s card draws the same');
	pg_assert_same($rows[1]['about'], $card['rows'][1]['about']);
}

// Many products: a row for each picture, taken out by its product.
function test_ws_pt_card_of_many_products()
{
	$row = function ($id, $file) {
		return array('label' => 'P' . $id . ' · ' . $file, 'from' => '', 'to' => 'Text of ' . $file, 'row' => $id, 'file' => $file, 'shared' => 0);
	};
	$spec = array('values' => array(4 => array('a.jpg' => 'x', 'b.jpg' => 'y'), 9 => array('c.jpg' => 'z')), 'had' => array(4 => array(), 9 => array()), 'codes' => array(4 => 'A', 9 => 'B'))
		+ ws_bulk_pictures_spec('image_alts', 'picture_texts', '');
	$state = array('matched' => 2, 'sample' => array($row(4, 'a.jpg'), $row(4, 'b.jpg'), $row(9, 'c.jpg')));

	pg_assert_true(ws_bulk_pictures_is($spec));
	pg_assert_same(array('ids' => array(4, 9), 'total' => 2), ws_bulk_match($spec));
	pg_assert_contains('2', ws_bulk_summary($spec, 2, true));
	pg_assert_contains('Alt texts', ws_bulk_summary($spec, 2, true));

	$present = ws_bulk_present(array('fields' => json_encode($spec), 'snapshot' => json_encode($state)));

	pg_assert_same(3, count($present['sample']), 'every picture is on the card');

	$entry = ws_bulk_pictures_entry(array('can_apply' => true, 'bulk' => array('total' => 2), 'fields' => array_map(function ($one) {
		return array('label' => $one['label'], 'from' => $one['from'], 'to' => $one['to'], 'html' => '');
	}, $state['sample'])), $state['sample'], false);

	pg_assert_true($entry['bulk']['take_out']);
	pg_assert_same(array(4, 0, 9), array_column($entry['fields'], 'row'), 'one button a product');
	pg_assert_same('b.jpg', $entry['fields'][1]['picture']['name']);

	$left = ws_bulk_pictures_without($spec, $state, 4);

	pg_assert_same(array(9), array_keys($left['spec']['values']));
	pg_assert_same(array('c.jpg'), array_column($left['state']['sample'], 'file'));
	pg_assert_same(null, ws_bulk_pictures_without($left['spec'], $left['state'], 9), 'the last one stays');
	pg_assert_false(ws_bulk_pictures_entry($entry, $left['state']['sample'], false)['bulk']['take_out']);

	$parts = ws_change_twin_parts(array('record_type' => 'product', 'action' => 'bulk', 'fields' => json_encode($spec), 'snapshot' => json_encode($state)));

	pg_assert_same(array(4, 9), array_keys($parts));
	pg_assert_true($parts[9]['values']['image_alts'] !== null, 'compared by its texts');
}

function test_ws_pt_which_pictures_have_no_text()
{
	pg_assert_contains("products.image_alt = ''", pg_product_pictures_no_text_where(true));
	pg_assert_contains("alt = ''", pg_product_pictures_no_text_where(true));
	pg_assert_false(strpos(pg_product_pictures_no_text_where(false), 'alt') !== false, 'before the update no picture has one');

	$kind = ws_ai_reads_catalogue()['products_picture_no_text'];

	pg_assert_same('true', ws_ai_reads_query($kind, array())['without_alt'] ?? null);
	pg_assert_contains("isset(\$params['without_alt'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php'));
}

// A site's picture is looked at by its name, and stays one when it is kept.
function test_ws_pt_a_picture_of_the_site_is_looked_at()
{
	$kept = ws_ai_images_kept(array(array('message_id' => 0, 'file_id' => 7, 'name' => 'a.jpg', 'site' => 1, 'url' => 'data:x')));

	pg_assert_same(array(array('message_id' => 0, 'file_id' => 7, 'name' => 'a.jpg', 'site' => 1)), $kept);
	pg_assert_contains('a.jpg (a file of the site)', ws_ai_images_lines(array('shown' => $kept, 'not_shown' => array()))[0]);
	pg_assert_contains("['public_image']", pg_test_function_source('ws_ai_image_candidates_site'), 'only what visitors can see');
}

// The person who pressed Apply takes the texts back; beside another field, or
// on a card of many products, there is no such Undo.
function test_ws_pt_undo_is_open_to_who_pressed()
{
	$row = function ($names, $more = array()) {
		return $more + array('record_type' => 'product', 'action' => 'update', 'applied_by_kind' => 'user', 'status' => 'applied', 'decided_at' => 1000, 'record_id' => 4,
			'fields' => json_encode(array_map(function ($name) { return array('name' => $name, 'from' => array('a.jpg' => ''), 'to' => array('a.jpg' => 'Mug')); }, $names)));
	};
	$types = array('product' => array('actions' => array('update'), 'asks' => array('enabled'), 'fields' => array('image_alts' => array('image_alts', array(100, 255), 'Alt text', '__image_alts'))));

	pg_assert_true(ws_agent_undo_open($row(array('image_alts')), 2000, $types));
	pg_assert_false(ws_agent_undo_open($row(array('image_alts')), 1001 + WS_AGENT_UNDO_SECONDS, $types), 'for 7 days');
	pg_assert_false(ws_agent_undo_open($row(array('image_alts', 'title')), 2000, $types));
	pg_assert_false(ws_agent_undo_open($row(array('image_alts'), array('action' => 'bulk')), 2000, $types));

	$back = ws_agent_undo_reverse($row(array('image_alts')), $types);

	pg_assert_same(array('a.jpg' => ''), $back['fields'][0]['to']);
}
