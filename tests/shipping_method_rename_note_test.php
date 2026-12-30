<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line under Display Name on Edit Shipping Method: a method
 * orders already use says, while its name differs from the stored one, that
 * those orders will show the new name too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

function test_shipping_method_rename_note_markup()
{
	$note = pg_shipping_method_rename_note('UPS "Ground"');

	pg_assert_contains('id="name_note"', $note, 'the element the name field is described by');
	pg_assert_contains('data-stored="UPS &quot;Ground&quot;"', $note, 'the name is compared with the stored one, also on a form drawn again with a typed one');
	pg_assert_contains('aria-live="polite"', $note, 'a screen reader hears it appear');
	pg_assert_contains(h(pg_shipping_method_rename_text()), $note, 'it says what happens to the orders');
	pg_assert_contains('<a href="add_shipping_method.php">' . h(lang('Create Shipping Method')) . '</a>', $note, 'and leads to a method of its own');
	pg_assert_same(1, preg_match('/<div id="name_note"[^>]*><div[^>]* hidden>/', $note), 'the live region stands, its words are hidden until the name changes');
	pg_assert_contains('<noscript><input type="hidden" name="rename_unsaid" value="1"></noscript>', $note, 'a browser without scripts tells the save that nothing was said');
}

function test_shipping_method_rename_notice()
{
	pg_assert_true(pg_shipping_method_rename_unsaid(array('rename_unsaid' => '1'), 'UPS Ground', 'New Carrier'), 'no script, another name');
	pg_assert_false(pg_shipping_method_rename_unsaid(array('rename_unsaid' => '1'), 'UPS Ground', 'UPS Ground'), 'the same name');
	pg_assert_false(pg_shipping_method_rename_unsaid(array(), 'UPS Ground', 'New Carrier'), 'the screen has said it already');
	pg_assert_false(pg_shipping_method_rename_unsaid(array('rename_unsaid' => array('1')), 'UPS Ground', 'New Carrier'), 'a list is no answer');
}

function test_shipping_method_rename_note_screens()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_shipping_method.php');
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_shipping_method.php');

	pg_assert_contains("!empty(\$values['has_orders'])", $form, 'only a method orders use carries the line');
	pg_assert_contains("\$values['has_orders'] = pg_shipping_method_has_orders(\$id);", $edit, 'Edit Shipping Method asks once');
	pg_assert_false(strpos($add, 'has_orders') !== false, 'a new method never asks');
	pg_assert_false(array_key_exists('has_orders', pg_shipping_method_form_new_values()), 'nor carries it');
	pg_assert_true(strpos($edit, 'pg_shipping_method_save(') < strpos($edit, 'pg_shipping_method_rename_unsaid('), 'the notice comes after the save, never instead of it');

	$rename = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_rename.php');
	$query = substr($rename, (int) strpos($rename, 'function pg_shipping_method_has_orders('), 900);
	pg_assert_contains('LIMIT 1', $query, 'the question stops at the first order');
	pg_assert_false(stripos($query, 'COUNT(') !== false, 'and counts nothing');
	pg_assert_contains("orders.status != 'incomplete'", $query, 'an open cart is no order');
}
