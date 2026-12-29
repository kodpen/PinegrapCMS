<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product on sale in no product group
 * (includes/fn/product_shown_in.php): which products are told, the sentence
 * and its button, the button's write, the products list's view, the field
 * "Shown in" of Create Product and the assistants' card.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_shown_in.php');

function product_shown_in_test_run()
{
	static $answer = null;

	if ($answer === null) {
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_shown_in_run.php') . ' 2>&1');
		$answer = json_decode($out, true);
		pg_assert_true(is_array($answer), $out);
	}

	return $answer;
}

function test_product_in_no_group_is_told_by_its_links_alone()
{
	$run = product_shown_in_test_run();

	// 1 has no link, 6 only one to a group in the bin, 7 only one to a
	// deleted group. A switched-off group (3) and one under no top group (4)
	// are groups: the sentence "in no product group" would be false. A set's
	// member (5) is in its set; 8 is off sale, 9 in the Recycle Bin.
	pg_assert_same(array(1, 6, 7), $run['view'], 'a link without a product does not empty the view');
	pg_assert_same(array(1, 6), $run['asked'], 'asked about some');
	pg_assert_same(array(), $run['asked_none']);
}

function test_product_in_no_group_message_and_its_button()
{
	$run = product_shown_in_test_run();

	pg_assert_same('It is in no product group, so the shop\'s lists and its search do not show it.', pg_product_no_group_text());
	pg_assert_contains(h(pg_product_no_group_text()), $run['message']);
	pg_assert_contains('add_product_to_top_group.php?id=1&amp;token=t', $run['message'], 'the button carries the token');
	pg_assert_contains('Add to G31', $run['message'], 'it names the group');
	pg_assert_same('', $run['message_filed'], 'nothing of a product in a group');
	pg_assert_same('', $run['message_off_sale'], 'nor of one off sale');

	pg_assert_contains(h(pg_product_no_group_text()), $run['empty_message'], 'a shop without groups');
	pg_assert_false(strpos($run['empty_message'], 'add_product_to_top_group.php') !== false, 'has no group to add it to');
	pg_assert_contains('view_product_groups.php', $run['empty_message']);
}

function test_top_group_is_one_the_shop_shows()
{
	$run = product_shown_in_test_run();

	pg_assert_same(null, $run['empty_top']);
	pg_assert_same(array('id' => 31, 'name' => 'G31'), $run['top']);
	pg_assert_same(null, $run['off_top'], 'switched off');
	pg_assert_same(null, $run['set_top'], 'a variant set takes members only');
}

function test_product_is_added_to_the_top_group_once()
{
	$run = product_shown_in_test_run();

	pg_assert_same('no_top', $run['empty_add']['status']);
	pg_assert_same('added', $run['first']['status']);
	pg_assert_same('G31', $run['first']['group']['name']);
	pg_assert_same('in_group', $run['second']['status'], 'the button pressed twice');
	pg_assert_same('in_group', $run['filed']['status'], 'filed meanwhile in another group');
	pg_assert_same('missing', $run['binned']['status']);
	pg_assert_same('missing', $run['missing']['status']);

	pg_assert_same(1, count($run['links']));
	pg_assert_same(array(31, 5), array((int) $run['links'][0]['product_group'], (int) $run['links'][0]['sort_order']), 'last in the group');
	pg_assert_same(array(array('groups', array(31), 5), array('marketplaces', array(1)), array('product.updated', 1)), $run['told']);
	pg_assert_same(array(), $run['told_again'], 'nothing written, nothing told');
}

function test_product_button_file_checks_access_and_token()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_product_to_top_group.php');
	$write = strpos($source, 'pg_product_add_to_top_group(');

	foreach (array('validate_ecommerce_access($user);', 'validate_token_field();') as $check) {
		pg_assert_true((strpos($source, $check) !== false) && (strpos($source, $check) < $write), $check);
	}
}

function test_product_message_stands_on_the_saved_notice_and_the_screen_once()
{
	pg_assert_contains('pg_product_no_group_message(', pg_test_function_source('pg_product_saved_notice'));
	pg_assert_same('<p data-pg-no-group></p>', pg_product_no_group_after('<p data-pg-no-group></p>', 4), 'the saved notice says it already');
	pg_assert_same('<p>x</p>', pg_product_no_group_after('<p>x</p>', 0), 'a new product, or one in the Recycle Bin');
	pg_assert_same(1, substr_count(product_shown_in_test_run()['screen'], 'data-pg-no-group'), 'said once on the screen');

	$screen = pg_test_function_source('pg_pb_render_product_screen');
	pg_assert_contains('pg_product_no_group_after(', $screen);
	pg_assert_contains('pg_product_shown_in_field(', $screen);
}

function test_product_view_on_sale_in_no_group()
{
	foreach (array(true, false) as $ships) {
		$filters = pg_product_list_filters($ships);
		$keys = array_keys($filters);

		pg_assert_same(pg_product_on_sale_no_group_where(), $filters['no_group_products']['where'], 'the one condition');
		pg_assert_same('On sale, in no group', $filters['no_group_products']['label']);
		pg_assert_same($ships ? 'no_zone_products' : 'no_picture_products', $keys[array_search('no_group_products', $keys, true) - 1], 'beside the products without a picture');
	}

	$labels = array(1 => 'Colour', 2 => '', 3 => '', 4 => '');
	pg_assert_same(pg_product_list_column_codes('no_picture_products', true, true, $labels), pg_product_list_column_codes('no_group_products', true, true, $labels));
}

function test_shown_in_posts_nothing_of_its_own()
{
	$html = pg_product_shown_in_field();

	pg_assert_same(2, substr_count($html, '<select'), 'one for a product, one for a variant set\'s parent');
	pg_assert_same(0, preg_match('/<select[^>]*\sname=/', $html), 'Parent Product Groups is what is posted');
	pg_assert_contains('data-pg-shown-in="catalog_group_ids"', $html);
	pg_assert_contains('data-pg-shown-in="parent_group_id"', $html);
	pg_assert_false(strpos($html, 'selected') !== false, 'nothing starts chosen');
	pg_assert_contains('product_shown_in.js', $html);
}

function test_assistants_card_says_a_product_is_in_no_group()
{
	pg_new_item_shop_lists(array());

	$text = pg_product_no_group_text();
	$line = ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => true));
	pg_assert_contains($text, $line['text'], 'no group named');
	pg_assert_contains(ws_picture_line_new_text(), $line['text'], 'beside the picture');

	$line = ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => true, 'group_ids' => array(3)));
	pg_assert_same(ws_picture_line_new_text(), $line['text'], 'a group is named');
	pg_assert_same(null, ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => false)), 'off sale');

	$run = product_shown_in_test_run();
	pg_assert_contains($text, $run['card_update']['text'], 'a stored product off sale that is put on sale');
	pg_assert_contains('edit_product.php?id=8#pg_pb_sec_images', $run['card_update']['url'], 'the way to its Pictures card');
	pg_assert_false(strpos($run['card_update_filed']['text'], $text) !== false, 'one in a group');

	$rows = array(array('enabled' => true), array('enabled' => true, 'group_ids' => array(3)), array('enabled' => false));
	pg_assert_contains('In no product group once applied, so the shop\'s lists and its search do not show them: 1 of 2 products.', ws_picture_line_bulk(array('type' => 'product', 'action' => 'create', 'rows' => $rows))['text']);
}

function test_a_fact_that_stands_alone_brings_its_own_link()
{
	pg_assert_same(null, ws_picture_line_and(null, ''));
	pg_assert_same(array('text' => 'B', 'url' => 'u', 'link' => 'l'), ws_picture_line_and(null, 'B', 'u', 'l'));
	pg_assert_same(array('text' => 'A B', 'url' => 'a', 'link' => 'k'), ws_picture_line_and(array('text' => 'A', 'url' => 'a', 'link' => 'k'), 'B', 'u', 'l'));
}
