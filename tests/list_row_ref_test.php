<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a panel list row carrying its record's tag
 * (pg_list_table_ref(), includes/fn/list_table.php): the tag a row of the
 * products, orders, contacts, pages and submitted forms lists and the File
 * Manager's files and pages carry, how the row prints it for
 * the drag into the Assistant column (assets/js/workspace_ref_drag.js), the
 * rows answer and the driver's row builder, and the row menu's "Ask the
 * assistant".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

function list_row_ref_test_file($path)
{
	return (string) @file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// The tag: the token the # list writes, the record's words on one line and
// a Bootstrap icon; a kind or an id that is not one gives none.
function test_list_row_ref_token()
{
	pg_assert_same(array('token' => '<#product:12>', 'label' => 'Blue mug', 'icon' => 'bi-box-seam'),
		pg_list_table_ref('product', 12, "  Blue \n mug ", 'bi-box-seam'));
	pg_assert_same('<#order:7>', pg_list_table_ref('order', '7', 'A-1007', 'bi-bag-check')['token']);
	pg_assert_same('Ayşe <Yılmaz>', pg_list_table_ref('contact', 3, 'Ayşe <Yılmaz>', 'bi-person-vcard')['label'], 'words kept as text, escaped where printed');
	pg_assert_same('', pg_list_table_ref('product', 12, 'Mug', 'x" onload="')['icon'], 'an icon that is not one is dropped');
	pg_assert_same(120, mb_strlen(pg_list_table_ref('product', 1, str_repeat('ş', 300), '')['label'], 'UTF-8'), 'long words are cut');

	foreach (array(array('product', 0), array('product', -3), array('product', '12abc'), array('product', '012'), array('Product', 1), array('pro"duct', 1), array('', 1)) as $case) {
		pg_assert_same(array(), pg_list_table_ref($case[0], $case[1], 'x', 'bi-box'), 'no tag for ' . json_encode($case));
	}
}

// The row prints its tag as data-pg-ref with its words and icon, escaped;
// the rows answer carries it for the driver; a row without one prints none.
function test_list_row_ref_printed()
{
	$columns = pg_list_table_columns(array('name' => array('heading' => 'Name')));
	$ref = pg_list_table_ref('product', 12, 'Mug "large" & <co>', 'bi-box-seam');
	$html = pg_list_table_row_html(array('id' => 12, 'cells' => array('name' => pg_list_cell('Mug')), 'ref' => $ref), $columns);

	pg_assert_contains(' data-pg-ref="&lt;#product:12&gt;"', $html);
	pg_assert_contains(' data-pg-ref-label="Mug &quot;large&quot; &amp; &lt;co&gt;"', $html);
	pg_assert_contains(' data-pg-ref-icon="bi-box-seam"', $html);

	$plain = pg_list_table_row_html(array('id' => 12, 'cells' => array('name' => pg_list_cell('Mug'))), $columns);
	pg_assert_true(strpos($plain, 'data-pg-ref') === false, 'a row without a tag prints none');

	$data = pg_list_table_row_data(array('id' => 12, 'cells' => array(), 'ref' => $ref), $columns);
	pg_assert_same($ref, $data['ref'], 'the rows answer carries the tag');
	pg_assert_true(!isset(pg_list_table_row_data(array('id' => 12, 'cells' => array(), 'ref' => array()), $columns)['ref']), 'an empty tag is left out');

	$driver = list_row_ref_test_file('assets/js/pg_list_table.js');
	pg_assert_contains("tr.setAttribute('data-pg-ref', data.ref.token);", $driver, 'a row the driver reads later carries it too');
}

// The menu: "Ask the assistant" is a plain button (the list's form is not
// posted); a menu holding only it is marked whole, so a screen without the
// Assistant column shows no empty menu.
function test_list_row_ref_ask_menu()
{
	$item = pg_list_row_ask_item();
	pg_assert_contains('<li data-pg-ref-ask><button type="button" class="menu-item">', $item);
	pg_assert_contains('bi-stars', $item);

	$alone = pg_list_row_ask_menu();
	pg_assert_true(strpos($alone, '<span data-pg-ref-ask-menu class="pg-menu-wrap menu-wrapper">') === 0, 'a menu with only the item is marked whole');

	$with = pg_list_row_ask_menu('<li><button type="button" class="menu-item">Print</button></li>');
	pg_assert_true(strpos($with, 'data-pg-ref-ask-menu') === false, 'a menu with items of its own stays');
	pg_assert_true(strpos($with, 'Print') < strpos($with, 'data-pg-ref-ask'), 'its own items first');

	$css = list_row_ref_test_file('assets/css/backend.src.css');
	pg_assert_contains('body:not(.pg-assistant-on) [data-pg-ref-ask]', $css, 'hidden without the column');
	pg_assert_contains("\$output_body_class .= ' pg-assistant-on';", list_row_ref_test_file('includes/fn/output.php'), 'the column\'s screens mark the body');

	$module = list_row_ref_test_file('assets/js/workspace_ref_drag.js');
	pg_assert_contains("closest('[data-pg-ref-ask]')", $module, 'the item asks the column');
	pg_assert_contains('window.pgAssistantPanel.ask(ref,', $module);
	pg_assert_contains("closest('[data-pg-ref]:not([draggable])')", $module, 'a row the server drew becomes draggable');
}

// The lists: products, orders and contacts (the main list and Hot
// Contacts) tag their rows and offer the item.
function test_list_row_ref_lists()
{
	$products = list_row_ref_test_file('includes/fn/product_list.php');
	pg_assert_contains("pg_list_table_ref('product', \$id,", $products);
	pg_assert_contains('pg_list_row_ask_menu($menu)', $products);

	$orders = list_row_ref_test_file('includes/fn/order_page_list.php');
	pg_assert_contains("pg_list_table_ref('order', \$id,", $orders);
	pg_assert_contains('pg_list_row_ask_menu($cancel)', $orders);

	$contacts = list_row_ref_test_file('includes/fn/contact_list.php');
	pg_assert_same(2, substr_count($contacts, "pg_list_table_ref('contact', \$id,"), 'the main list and Hot Contacts');
	pg_assert_same(2, substr_count($contacts, 'pg_list_row_ask_menu()'));
}

// A submitted form's row: tagged <#form:N> and named as the Workspace's #
// list names it (the form, then its code; "Form" for a form without a
// name); Edit and the menu with only "Ask the assistant".
function test_list_row_ref_submitted_form()
{
	$record = array(
		'id' => '41', 'complete' => '1', 'form_name' => 'Contact us', 'reference_code' => 'R-7',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => '', 'form_editor_username' => '',
		'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	);
	$row = pg_submitted_form_list_row($record, false);
	pg_assert_same(array('token' => '<#form:41>', 'label' => 'Contact us R-7', 'icon' => 'bi-ui-checks'), $row['ref']);
	pg_assert_contains('<span data-pg-ref-ask-menu ', $row['cells']['actions']['html'], 'the menu holds only the item');
	pg_assert_contains('pg-icon-button pg-icon-button-sm', $row['cells']['actions']['html']);

	$row = pg_submitted_form_list_row(array('form_name' => '', 'reference_code' => '') + $record, false);
	pg_assert_same(lang('Form'), $row['ref']['label'], 'a form without a name or a code');

	$columns = pg_list_table_columns(pg_submitted_form_list_columns());
	pg_assert_contains(' data-pg-ref="&lt;#form:41&gt;"', pg_list_table_row_html($row, $columns), 'the row prints it');
}

// The Pages list: <#page:N> named by the page's name; Experiments moved
// into the row menu beside "Ask the assistant".
function test_list_row_ref_pages()
{
	$pages = list_row_ref_test_file('includes/fn/page_list.php');
	pg_assert_contains("'ref' => pg_list_table_ref('page', \$id, \$shown_name, 'bi-window')", $pages);
	pg_assert_contains('pg_list_row_ask_menu($menu)', $pages);
	pg_assert_contains('<li><a class="menu-item" href="page_experiments.php?page_id=', $pages, 'Experiments is a menu item');
	pg_assert_true(strpos($pages, 'btn-data-control') === false, 'the action cell uses the icon buttons');
}

// The File Manager: a file's or a page's tile and row carry their tag, but
// not in the bin, backups, ERP documents, the store or short links; the
// menu offers "Ask the assistant" where the column is; its own dragover
// leaves the column's field its drop.
function test_list_row_ref_file_manager()
{
	$explorer = list_row_ref_test_file('view_folders.php');
	pg_assert_same(2, substr_count($explorer, "+ '\"' + assistantRefAttrs(item) + '>'"), 'the grid tile and the list row');
	pg_assert_contains("if (insideBin() || insideBackups() || insideErp() || insideCatalog() || insideShortLinks()) { return null; }", $explorer);
	pg_assert_contains("token: '<#' + item.kind + ':' + item.id + '>'", $explorer);
	pg_assert_contains("(item.kind !== 'file') && (item.kind !== 'page')", $explorer);
	pg_assert_contains("document.body.classList.contains('pg-assistant-on')", $explorer);
	pg_assert_contains("window.pgAssistantPanel.ask(asked,", $explorer);
	pg_assert_contains("menuItem('bi-stars', L.ask_assistant, 'ask_assistant');", $explorer, 'with several picked too');
	pg_assert_contains("'ask_assistant' => lang('Ask the assistant'),", $explorer);
	pg_assert_contains("if (event.target.closest && event.target.closest('#assistant_panel')) { clearDropTargets(); return; }", $explorer);
}
