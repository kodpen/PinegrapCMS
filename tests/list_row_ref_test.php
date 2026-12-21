<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a panel list row carrying its record's tag
 * (pg_list_table_ref(), includes/fn/list_table.php): the tag a row of the
 * products, orders and contacts lists carries, how the row prints it for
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

	$orders = list_row_ref_test_file('view_orders.php');
	pg_assert_contains("pg_list_table_ref('order', (int) \$id,", $orders);
	pg_assert_contains('pg_list_row_ask_menu($output_cancel_button)', $orders);

	$contacts = list_row_ref_test_file('includes/fn/contact_list.php');
	pg_assert_same(2, substr_count($contacts, "pg_list_table_ref('contact', \$id,"), 'the main list and Hot Contacts');
	pg_assert_same(2, substr_count($contacts, 'pg_list_row_ask_menu()'));
}
