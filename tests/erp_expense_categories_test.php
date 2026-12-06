<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Expense Categories save: a name another category already
 * carries is refused, and a name of spaces only is no name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');

function test_erp_expense_category_name_clean()
{
	pg_assert_same('Rent', erp_expense_category_name_clean("  Rent \t"), 'spaces around are dropped');
	pg_assert_same('Office supplies', erp_expense_category_name_clean("Office \xC2\xA0 supplies"), 'inner runs of spaces and no-break spaces become one space');
	pg_assert_same('', erp_expense_category_name_clean("\xC2\xA0 \xC2\xA0"), 'no-break spaces only are no name');
}

function test_erp_expense_categories_name_clash()
{
	$stored = array(1 => 'Rent', 2 => 'Fuel', 3 => 'Other');

	pg_assert_same(0, erp_expense_categories_name_clash($stored, array(1 => array('name' => 'Rent'), 2 => array('name' => 'Fuel')), ''), 'unchanged names pass');
	pg_assert_same(2, erp_expense_categories_name_clash($stored, array(1 => array('name' => 'Rent'), 2 => array('name' => 'rent ')), ''), 'a rename onto another name is refused, in any case');
	pg_assert_same(2, erp_expense_categories_name_clash($stored, array(2 => array('name' => 'Other')), ''), 'a row not posted keeps its stored name');
	pg_assert_same(0, erp_expense_categories_name_clash($stored, array(1 => array('name' => 'Fuel'), 2 => array('name' => 'Rent')), ''), 'two names swapped in one save pass');
	pg_assert_same(-1, erp_expense_categories_name_clash($stored, array(), 'FUEL'), 'a new category with a used name is refused');
	pg_assert_same(-1, erp_expense_categories_name_clash($stored, array(3 => array('name' => 'Travel')), 'Travel'), 'a new category clashing with a renamed one is refused');
	pg_assert_same(0, erp_expense_categories_name_clash($stored, array(3 => array('name' => 'Travel')), 'Other'), 'a name freed by a rename is taken by the new one');
	pg_assert_same(0, erp_expense_categories_name_clash($stored, array(99 => array('name' => 'Rent')), ''), 'a row the list does not know is skipped');
	pg_assert_same(0, erp_expense_categories_name_clash(array(1 => 'Rent', 2 => 'Rent'), array(1 => array('name' => 'Rent'), 2 => array('name' => 'Rent')), ''), 'two stored rows of one name left as they are do not block a save');
	pg_assert_same(4, erp_expense_categories_name_clash(array(1 => 'Rent', 2 => 'Rent', 4 => 'Fuel'), array(4 => array('name' => 'rent')), ''), 'a rename onto a name stored twice is refused');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	$start = (int) strpos($source, 'function erp_expense_categories_save(');
	$body = substr($source, $start, 6000);
	pg_assert_true(strpos($body, 'FOR UPDATE') !== false && strpos($body, 'FOR UPDATE') < strpos($body, 'erp_expense_categories_name_clash('), 'the names are compared on rows locked inside the transaction');
	pg_assert_true(strpos($body, 'erp_expense_categories_name_clash(') < strpos($body, 'UPDATE erp_expense_categories'), 'the clash is asked before the first write');
}

function test_erp_expense_categories_screen_marks_the_new_row()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_expense_categories.php');
	pg_assert_contains("(\$refused_id === -1) ? ' is-invalid' : ''", $screen, 'a refused new category marks the new name box');
}
