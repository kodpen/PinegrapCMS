<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the comparison block of a form item view layout,
 * {if ^^name^^ == 'VALUE'} ... {else} ... {endif}: which part a record prints
 * (pg_form_item_view_if_holds(), includes/fn/forms.php) and the operators
 * the Edit Form Item View screen's Hints offer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A field the visitor left empty has no form_data row: its value arrives as
// null and must compare as the empty text the layout prints for it.
function test_form_item_view_if_empty_field_is_empty_text()
{
	pg_assert_same(true, pg_form_item_view_if_holds(null, '===', ''), 'no row is strictly empty');
	pg_assert_same(false, pg_form_item_view_if_holds(null, '!==', ''), 'no row is not strictly other than empty');
	pg_assert_same(true, pg_form_item_view_if_holds(null, '==', ''), 'no row is loosely empty');
	pg_assert_same(true, pg_form_item_view_if_holds(null, '!=', 'yes'), 'no row differs from a value');
}

// Every operator the Hints list compares the stored text with the quoted one.
function test_form_item_view_if_operators()
{
	pg_assert_same(true, pg_form_item_view_if_holds('Gold', '==', 'Gold'), '==');
	pg_assert_same(true, pg_form_item_view_if_holds('Gold', '=', 'Gold'), '= reads as ==');
	pg_assert_same(false, pg_form_item_view_if_holds('Gold', '===', 'Silver'), '===');
	pg_assert_same(true, pg_form_item_view_if_holds('Gold', '!=', 'Silver'), '!=');
	pg_assert_same(true, pg_form_item_view_if_holds('Gold', '<>', 'Silver'), '<>');
	pg_assert_same(false, pg_form_item_view_if_holds('Gold', '!==', 'Gold'), '!==');
	pg_assert_same(true, pg_form_item_view_if_holds('5', '<', '10'), '< compares numbers as numbers');
	pg_assert_same(true, pg_form_item_view_if_holds('10', '>', '5'), '>');
	pg_assert_same(true, pg_form_item_view_if_holds('5', '<=', '5'), '<=');
	pg_assert_same(true, pg_form_item_view_if_holds('5', '>=', '5'), '>=');
}

// An operator the page does not know drops the whole block.
function test_form_item_view_if_unknown_operator()
{
	pg_assert_same(null, pg_form_item_view_if_holds('Gold', '<=>', 'Gold'), '<=> is not a condition');
	pg_assert_same(null, pg_form_item_view_if_holds('Gold', 'is', 'Gold'), 'a word');
}

// The Hints dialog lists only the operators the page compares with.
function test_form_item_view_if_hints_list_known_operators()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_form_item_view.php');
	pg_assert_true(strpos($screen, '"<=>"') === false, 'the Hints do not offer <=>');
	pg_assert_contains('"<=",">="', $screen, 'the Hints keep the operators the page knows');
}

// The form list view compares through the same rule and offers the same
// operators in its Hints.
function test_form_list_view_if_uses_shared_rule()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_form_list_view.php');
	pg_assert_contains('pg_form_item_view_if_holds($form[$select_name] ?? \'\'', $page, 'an empty field compares as empty text');
	pg_assert_contains('$negative_string = $operator[10] ?? \'\';', $page, 'a block without {else} reads no missing group');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_form_list_view.php');
	pg_assert_true(strpos($screen, '"<=>"') === false, 'the Hints do not offer <=>');
	pg_assert_contains('"<=",">="', $screen, 'the Hints keep the operators the page knows');
}
