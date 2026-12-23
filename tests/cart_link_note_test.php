<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a designed cart or express order page says when the
 * saved-cart link (?r=) of an old message opens no cart any more
 * (includes/fn/cart_link_owner.php): the cart was ordered, or is gone.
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

function test_cart_link_note_says_why_the_cart_did_not_open()
{
	pg_assert_same('', pg_cart_link_note(array('status' => 'incomplete', 'order_number' => null)), 'a cart that opens needs no note');
	pg_assert_same('', pg_cart_link_note(array('status' => 'incomplete', 'order_number' => '0')), 'no number yet');

	$ordered = lang('The cart this link opened has already been ordered.');
	pg_assert_same($ordered, pg_cart_link_note(array('status' => 'complete', 'order_number' => '12340')), 'bought');
	pg_assert_same($ordered, pg_cart_link_note(array('status' => 'exported', 'order_number' => '12340')), 'bought and exported');
	pg_assert_same($ordered, pg_cart_link_note(array('status' => 'cancelled', 'order_number' => '12340')), 'ordered, then cancelled');
	pg_assert_same($ordered, pg_cart_link_note(array('status' => 'incomplete', 'order_number' => '12340')), 'a number means it was placed');

	pg_assert_same(lang('The cart this link opened is no longer kept.'), pg_cart_link_note(null), 'deleted');
}

function test_cart_link_note_reads_one_well_formed_code()
{
	pg_assert_same('AB12CD34EF', pg_cart_link_note_code(array('r' => ' AB12CD34EF ')));
	pg_assert_same('', pg_cart_link_note_code(array('r' => array('AB12CD34EF'))), 'a list');
	pg_assert_same('', pg_cart_link_note_code(array('r' => "x' OR 1")), 'not a code');
	pg_assert_same('', pg_cart_link_note_code(array('r' => str_repeat('A', 51))), 'too long');
	pg_assert_same('', pg_cart_link_note_code(array()), 'no link');
}

function test_cart_link_note_is_shown_by_both_designed_pages()
{
	$cart = pg_test_function_source('_render_system_widget_shopping_cart');
	$express = pg_test_function_source('_render_system_widget_express_order');

	pg_assert_contains('pg_cart_link_note_add($_pg_cart_form_lf)', $cart, 'the cart');
	pg_assert_contains('pg_cart_link_note_add($_eo_lf)', $express, 'the express order page');
	pg_assert_true(strpos($cart, 'pg_cart_link_note_add(') < strpos($cart, '_pg_sw_render_message_only('), 'before the empty cart is drawn');
	pg_assert_true(strpos($express, 'pg_cart_link_note_add(') < strpos($express, 'pg_express_order_empty_html('), 'before the empty cart is drawn');
}
