<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pairing a folder's pictures with products by the Product ID /
 * SKU at the start of the file name
 * (includes/workspace/ai_product_pictures.php): the longest code that fits,
 * upper and lower case, Turkish letters, where a code ends, the order of a
 * product's files and the files left without a product.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_product_pictures.php');

function workspace_ai_product_pictures_test_pair($files, $codes)
{
	$products = array();

	foreach ($codes as $id => $code) {
		$products[] = array('id' => $id, 'name' => $code);
	}

	return ws_ai_pp_pair($files, $products);
}

function test_ws_ai_pp_longest_code_wins()
{
	$codes = array(1 => 'MUG', 2 => 'MUG-RED', 3 => 'MUG-RED-L');
	$out = workspace_ai_product_pictures_test_pair(array('MUG-1.jpg', 'MUG-RED.jpg', 'MUG-RED-2.jpg', 'MUG-RED-L-1.jpg', 'MUG-BLUE.jpg'), $codes);

	pg_assert_same(array(1 => array('MUG-1.jpg', 'MUG-BLUE.jpg'), 2 => array('MUG-RED.jpg', 'MUG-RED-2.jpg'), 3 => array('MUG-RED-L-1.jpg')), $out['pairs']);
	pg_assert_same(array(), $out['none']);

	$out = workspace_ai_product_pictures_test_pair(array('MUG-RED.jpg'), array_reverse($codes, true));
	pg_assert_same(array(2 => array('MUG-RED.jpg')), $out['pairs'], 'whatever the order of the products');
}

function test_ws_ai_pp_case_letters_and_separators()
{
	$out = workspace_ai_product_pictures_test_pair(
		array('scarf-01.JPG', 'SAL_IPEK_01-2.jpg', 'şal ipek 01.jpg', 'CICEK.1-on.png', 'KUPA_A.webp', '12345.png'),
		array(1 => 'SCARF-01', 2 => 'ŞAL İPEK 01', 3 => 'çiçek.1', 4 => 'Kupa/A', 5 => '12345')
	);

	pg_assert_same(array(1 => array('scarf-01.JPG'), 2 => array('şal ipek 01.jpg', 'SAL_IPEK_01-2.jpg'), 3 => array('CICEK.1-on.png'), 4 => array('KUPA_A.webp'), 5 => array('12345.png')), $out['pairs']);
	pg_assert_same('isik-1', ws_ai_pp_fold(' IŞIK_1 '), 'the capital I without a dot');
	pg_assert_same('isik-1', ws_ai_pp_fold('ışık--1'), 'the small one');
}

// A code ends where a word of the file name ends: a longer number is
// another product's, there or not.
function test_ws_ai_pp_code_ends_at_a_word()
{
	$out = workspace_ai_product_pictures_test_pair(array('SHIRT-10.jpg', 'SHIRT-1.jpg', 'SHIRT-1[1].jpg', 'SHIRT-1b.jpg', 'banner.jpg'), array(1 => 'SHIRT-1'));

	pg_assert_same(array(1 => array('SHIRT-1.jpg', 'SHIRT-1[1].jpg')), $out['pairs']);
	pg_assert_same(array('SHIRT-10.jpg' => 'SHIRT-1', 'SHIRT-1b.jpg' => 'SHIRT-1'), $out['longer']);
	pg_assert_same(array('banner.jpg'), $out['none']);

	$out = workspace_ai_product_pictures_test_pair(array('AB-12x.jpg', 'AB-13.jpg'), array(1 => 'AB', 2 => 'AB-12'));
	pg_assert_same(array('AB-12x.jpg' => 'AB-12'), $out['longer'], 'not given to the shorter code');
	pg_assert_same(array(1 => array('AB-13.jpg')), $out['pairs']);
}

function test_ws_ai_pp_order_of_files()
{
	$out = workspace_ai_product_pictures_test_pair(array('MUG-10.jpg', 'MUG-2.jpg', 'mug_1.jpg', 'MUG-side.jpg', 'MUG.png'), array(7 => 'MUG'));

	pg_assert_same(array('MUG.png', 'mug_1.jpg', 'MUG-2.jpg', 'MUG-10.jpg', 'MUG-side.jpg'), $out['pairs'][7], 'the code alone first, then 1, 2, 10, then words');
}

function test_ws_ai_pp_codes_that_fold_alike()
{
	$codes = array(1 => 'ŞAL-1', 2 => 'SAL-1');
	$out = workspace_ai_product_pictures_test_pair(array('şal-1.jpg', 'SAL-1.jpg', 'sal-1-2.jpg', 'sal_1.jpg'), $codes);

	pg_assert_same(array(1 => array('şal-1.jpg'), 2 => array('SAL-1.jpg', 'sal-1-2.jpg')), $out['pairs'], 'told apart by the letters');
	pg_assert_same(array('sal_1.jpg' => array('ŞAL-1', 'SAL-1')), $out['several'], 'given to neither');

	$out = workspace_ai_product_pictures_test_pair(array('MUG.jpg'), array(1 => 'MUG', 2 => 'MUG'));
	pg_assert_same(array('MUG.jpg' => array('MUG', 'MUG')), $out['several'], 'one code on two products');
}

function test_ws_ai_pp_codes_without_letters()
{
	$out = workspace_ai_product_pictures_test_pair(array('-.jpg', '茶.jpg', 'a.jpg'), array(1 => '', 2 => '茶', 3 => ' - '));

	pg_assert_same(array(), $out['pairs'], 'an empty code fits no file');
	pg_assert_same(3, count($out['none']));
}

function test_ws_ai_pp_starts()
{
	$starts = ws_ai_pp_starts(array('Ab-1.jpg'));

	pg_assert_same(array('ab-1', 'ab-', 'ab', 'a'), array_map('strval', array_keys($starts)));
}

// Named, offered to whoever may change products, run, and told by the
// words of a request that asks for it.
function test_ws_ai_pp_tool_is_wired()
{
	pg_assert_true(in_array('match_product_pictures', ws_ai_tool_names(), true));
	pg_assert_true(in_array('match_product_pictures', ws_ai_tool_groups()['change']['tools'], true));
	pg_assert_contains("ws_change_allowed(\$asker, 'product', 0)) {\n                \$tools[] = ws_ai_pp_tool(\$tool);", pg_test_function_source('ws_ai_tools'));
	pg_assert_contains('ws_ai_pp_tool_run($asker, $state, (array) $args)', pg_test_function_source('ws_ai_tool_run'));
	pg_assert_same(lang('Searched'), ws_talk_work_label('match_product_pictures'));

	foreach (array('Resimleri ürünlere yerleştir', 'Add the pictures of the folder to the products') as $words) {
		pg_assert_true(in_array('change', ws_ai_tool_groups_called($words, false, array()), true), $words);
	}
}
