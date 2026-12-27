<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a panel control which removes, hides or replaces the focused
 * element hands focus to a neighbour instead of dropping it to the page top:
 * ERP invoice and waybill lines, product bundle rows, the contact photo, the
 * API applications result sheet and its delete confirm, and the Modify
 * Selected price method select, which keeps focus on itself.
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

function focus_after_removal_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_focus_after_removal_erp_line()
{
	$js = focus_after_removal_source('assets/js/erp_invoice_editor.js');

	pg_assert_contains('var neighbour = list[list.indexOf(row) + 1] || list[list.indexOf(row) - 1];', $js, 'a removed line picks the next line, else the previous one');
	pg_assert_contains("var target = neighbour ? field(neighbour, 'product_name') : null;", $js, 'the neighbour is read before the row goes');
	pg_assert_contains("row.parentNode.removeChild(row);\n            if (target) {\n                target.focus();", $js, 'focus moves to the neighbour\'s product name');
}

function test_focus_after_removal_bundle_row()
{
	$js = focus_after_removal_source('assets/js/product_bundle.js');

	pg_assert_contains("var next = row.nextElementSibling ? row.nextElementSibling.querySelector('input[name=\"bundle_item_quantity[]\"]') : null;", $js, 'the next row\'s quantity is read before the row goes');
	pg_assert_contains('(next || search).focus();', $js, 'focus moves to the next quantity, else the search box');
}

function test_focus_after_removal_contact_photo()
{
	$js = focus_after_removal_source('assets/js/pg_contact_photo.js');

	// Remove takes the tile out and the dashed tile, shown in its place,
	// takes the focus; Undo gives it back to the tile's menu button.
	pg_assert_contains("announce(label('pics_removed').replace('{file}', function () { return name; }));\n            \$choose.trigger('focus');", $js, 'Remove focuses the dashed tile');
	pg_assert_contains("\$item.find('.pg-pic-menu').trigger('focus');", $js, 'Undo focuses the tile\'s menu');
}

function test_focus_after_removal_api_sheet()
{
	$php = focus_after_removal_source('api_settings.php');
	$js = focus_after_removal_source('assets/js/api_app_new.js');

	// Step 3 stands in New application's window, modal by itself; closing it
	// takes the values out and focuses New application.
	pg_assert_contains("if (step === 3) { return byId('nc_token_copy') ||", $js, 'step 3 takes focus on the token\'s Copy');
	pg_assert_contains("e.preventDefault();\n\t\t\t\tsayWhy();", $js, 'a shown token keeps the window open until it is copied, and says why');
	pg_assert_contains("doc.querySelector('[data-bs-target=\"#api_new\"]')", $js, 'Close focuses New application');
	pg_assert_contains('document.querySelector("#d_delete_confirm .pg-button-danger").focus();', $php, 'Delete focuses Yes, delete');
	pg_assert_contains("ask.classList.remove(\"d-none\");\n\t\task.focus();", $php, 'Cancel focuses Delete this application');
}

function test_focus_after_removal_price_method_keeps_focus()
{
	$php = focus_after_removal_source('includes/templates/edit_products.php');

	pg_assert_true(strpos($php, '$price_value_input.focus()') === false, 'changing the price method leaves focus on the select');
}

// Edit Product: an attribute card moved by its arrows keeps the focus on the
// arrow, and the small Add Option form gives it back to its "+".
function test_focus_after_removal_product_attributes()
{
	$js = focus_after_removal_source('assets/js/product_builder.js');

	foreach (array('$card.insertBefore($prev);', '$card.insertAfter($next);') as $move) {
		pg_assert_contains($move . "\n            keepMoveFocus(\$card, this);", $js, $move . ' is followed by the focus');
	}

	pg_assert_contains("\$wrap.find('.pg-pb-option-add-open').trigger('focus');", $js, 'the closed form gives the focus to its button');
}

// Edit Product: the first picture hides the empty card's buttons.
function test_focus_after_removal_first_product_picture()
{
	$js = focus_after_removal_source('assets/js/product_builder.js');

	pg_assert_contains("\$items.last().find('.pg-pic-menu').trigger('focus');", $js, 'the picture\'s menu takes the focus of the hidden button');
	pg_assert_contains("if (add.contains(focused)) {\n                focused.focus();", $js, 'the Add tile keeps the focus when it is moved to the end');
}

// A Workspace message deleted: its neighbours are read before it goes, and
// the focus moves once the question has closed.
function test_focus_after_removal_workspace_message()
{
	$js = focus_after_removal_source('assets/js/workspace.js');

	pg_assert_true(strpos($js, "var beside = self.besideMessage(message.id);\n\n                    self.replaceMessage(message);\n                    self.focusAfterDelete([message.id].concat(beside));") !== false, 'the neighbours are read before the message goes');
	pg_assert_true(strpos($js, "askClosed().then(function () {\n                window.setTimeout(function () {\n                    if (!focusIsLost() || !self.pane) {") !== false, 'after the question, and only when nothing else has the focus');
}

// A channel's tab is drawn anew when pressed: the new one takes the focus.
function test_focus_after_removal_workspace_channel_tab()
{
	$js = focus_after_removal_source('assets/js/workspace.js');

	pg_assert_true(strpos($js, "var held = tabs.contains(document.activeElement);\n\n                    self.tab = tab[0];\n                    self.drawCenter();") !== false, 'the focus is looked at before the redraw');
	pg_assert_true(strpos($js, "if (held && focusIsLost()) {") !== false);
}
