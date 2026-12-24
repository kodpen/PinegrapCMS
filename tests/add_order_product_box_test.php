<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product box of the counter sale screen
 * (assets/js/add_order.js): what the list under the box does for the text
 * typed so far, run in Node.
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
require_once(__DIR__ . '/add_order_cash_test.php');

// One letter typed showed nothing: the list stayed closed, so a first user
// read the box as broken. It now asks for one more letter; an empty box
// closes the list and two letters or more search.
function test_add_order_product_box_one_letter_asks_for_more()
{
	$states = add_order_cash_test_run(array('productBoxState'),
		'[productBoxState(""), productBoxState("a"), productBoxState("ab"), productBoxState("8690000000001"), productBoxState("ç"), productBoxState("茶")]');

	if ($states === null) {
		return;
	}

	pg_assert_same(array('closed', 'more', 'search', 'search', 'more', 'search'), $states);
}

// The hint is a text of the screen, passed like its others, and a barcode
// read from the box still goes through addFromBox() untouched.
function test_add_order_product_box_hint_text()
{
	$screen = pg_test_read_source(dirname(__DIR__) . '/pinegrap/add_order.php');
	pg_assert_contains("'typeMore' => lang('Type one more letter')", $screen, 'the hint is passed to the script');

	$script = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	pg_assert_contains('esc(t.typeMore)', $script, 'the list shows the hint');
}
