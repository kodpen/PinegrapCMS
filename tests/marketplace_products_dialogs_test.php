<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dialogs of the marketplace products screen
 * (assets/js/marketplace_products.js): the product picker, the category
 * search and the attributes form tell a refused step inside the open dialog,
 * the picker follows its row when the row is drawn again, and the attributes
 * form opens only once the category dialog has closed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function marketplace_products_dialogs_test_script()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/marketplace_products.js');
}

// The body of one function of the script, up to its closing brace at four
// spaces of indent.
function marketplace_products_dialogs_test_function($name)
{
	$script = marketplace_products_dialogs_test_script();
	$start = strpos($script, 'function ' . $name . '(');

	pg_assert_true($start !== false, $name . '() is there');

	return substr($script, $start, (int) strpos($script, "\n    }\n", $start) - $start);
}

// A pick the screen refused (the product matched elsewhere meanwhile, an
// expired session) was told in the page's message area behind the open
// picker, so the click seemed to do nothing. The refused step also drew the
// row again, and the picker kept the old, detached row: the next pick was
// stored but its row on the page never changed.
function test_marketplace_products_picker_tells_a_refused_pick_and_follows_its_row()
{
	$body = marketplace_products_dialogs_test_function('card');

	pg_assert_contains("picker.row = (list && list.querySelector('[data-mp-row=\"' + id + '\"]')) || row;", $body,
		'the picker takes the row drawn again');
	pg_assert_contains("picker.caption.textContent = answer.error || label('failed');", $body,
		'a refused pick is told in the picker');
}

// Choosing a category the screen refused (one gone since the list was
// fetched again, an expired session) left the category dialog open with no
// word in it: the message went to the page behind the dialog.
function test_marketplace_products_category_dialog_tells_a_refused_choice()
{
	$body = marketplace_products_dialogs_test_function('chooseCategory');

	pg_assert_contains("categories.status.textContent = answer.error || label('failed');", $body,
		'a refused choice is told in the category dialog');
}

// One article filed under a category that asks for something goes on to its
// answers. The attributes dialog was shown while the category dialog was
// still closing, when a Bootstrap 6 dialog keeps the page inert; it now opens
// once that dialog has closed.
function test_marketplace_products_attributes_open_after_the_category_dialog_closed()
{
	$body = marketplace_products_dialogs_test_function('chooseCategory');

	pg_assert_contains('Promise.resolve(pgUI.dialog.hide(categories.root)).then(function () {', $body,
		'the category dialog is closed first');
	pg_assert_true(preg_match('/hide\(categories\.root\)\)\.then\(function \(\) \{\s*if \(answer\.ask\) \{\s*openForm\(ids\[0\]\);/', $body) === 1,
		'the answers open once it has closed');
}

// A refused Save of an article's answers (its category taken away meanwhile,
// an expired session) left the attributes dialog open with no word in it.
function test_marketplace_products_attributes_dialog_tells_a_refused_save()
{
	$body = marketplace_products_dialogs_test_function('buildForm');

	pg_assert_contains("element('div', 'alert theme-warning mb-3', answer.error || label('failed'))", $body,
		'a refused save is told in the dialog');
	pg_assert_contains("setAttribute('role', 'alert')", $body, 'and read out');
}
