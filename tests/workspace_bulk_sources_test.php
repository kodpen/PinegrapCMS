<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sources of bulk product drafts in the Workspace
 * (includes/workspace/bulk_sources.php): a pasted list and a channel's
 * spreadsheet laid out as the rows of one bulk create card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_sources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

// Lines split on tabs (a range copied from a sheet), semicolons or bars;
// empty lines left out.
function test_ws_bulk_text_table_splits_lines_and_cells()
{
	$table = ws_bulk_text_table("Mavi kupa\t129,90\n\n  Kırmızı kupa ; 99 TL \r\nYeşil kupa | 1.250,00\n");

	pg_assert_same(array(array('Mavi kupa', '129,90'), array('Kırmızı kupa', '99 TL'), array('Yeşil kupa', '1.250,00')), $table, 'three rows');
	pg_assert_same(array(array('Tek ürün')), ws_bulk_text_table('Tek ürün'), 'one name');
	pg_assert_same(array(), ws_bulk_text_table(" \n\t\n"), 'nothing');
}

// Several lines (empty ones not counted) make a list; one line does not.
function test_ws_bulk_text_is_list()
{
	pg_assert_true(ws_bulk_text_is_list("Mavi kupa 129,90\nKırmızı kupa 99"), 'two lines');
	pg_assert_true(ws_bulk_text_is_list("Ürün adı;Fiyat\nMavi kupa;129,90"), 'a header and a row');
	pg_assert_false(ws_bulk_text_is_list('Mavi kupa 129,90'), 'one line');
	pg_assert_false(ws_bulk_text_is_list("\nMavi kupa 129,90\n\n  \n"), 'one line among empty ones');
	pg_assert_false(ws_bulk_text_is_list(''), 'nothing');
}

// With no header, the first cell is the name (written as the short
// description too, as /product does) and an amount after it the price.
function test_ws_bulk_table_rows_without_a_header()
{
	$laid = ws_bulk_table_rows(array(array('Mavi kupa', '129,90'), array('Kırmızı kupa'), array('Yeşil kupa', '1.250,00 TL')));

	pg_assert_true($laid['ok'], 'laid out');
	pg_assert_same(array('name' => 'Mavi kupa', 'short_description' => 'Mavi kupa', 'price' => 12990), $laid['rows'][0], 'name and price');
	pg_assert_same(array('name' => 'Kırmızı kupa', 'short_description' => 'Kırmızı kupa'), $laid['rows'][1], 'a name alone');
	pg_assert_same(125000, $laid['rows'][2]['price'], 'grouped price with a code');

	$bad = ws_bulk_table_rows(array(array('Mavi kupa', '129,90'), array('Kırmızı kupa', 'pahalı', '12')));
	pg_assert_true($bad['ok'], 'words in a later cell are not a price');
	pg_assert_same(1200, $bad['rows'][1]['price'], 'the amount after them is');
}

// A first row that names known columns is a header, read in English or
// Turkish as the import names them; columns it does not know are named back.
function test_ws_bulk_table_rows_with_a_header()
{
	$laid = ws_bulk_table_rows(array(
		array('Stok kodu', 'Ürün adı', 'Fiyat', 'Stok', 'Renk', 'Marka'),
		array('KUPA-1', 'Mavi kupa', '129,90', '12', 'mavi', 'Kodpen'),
		array('KUPA-2', 'Kırmızı kupa', '', '', 'kırmızı', ''),
	));

	pg_assert_true($laid['ok'], 'laid out');
	pg_assert_same(array('name' => 'KUPA-1', 'short_description' => 'Mavi kupa', 'price' => 12990, 'quantity' => '12', 'brand' => 'Kodpen'), $laid['rows'][0], 'mapped by the header');
	pg_assert_same(array('name' => 'KUPA-2', 'short_description' => 'Kırmızı kupa'), $laid['rows'][1], 'empty cells left out');
	pg_assert_same(array('Renk'), $laid['ignored'], 'the unknown column is named');

	$import = ws_bulk_table_rows(array(array('name', 'short_description', 'price'), array('A-1', 'Kupa', '10.5')));
	pg_assert_same(array('name' => 'A-1', 'short_description' => 'Kupa', 'price' => 1050), $import['rows'][0], 'the import file\'s own column names');

	$title_only = ws_bulk_table_rows(array(array('Ürün adı', 'Fiyat'), array('Mavi kupa', '5')));
	pg_assert_same('Mavi kupa', $title_only['rows'][0]['name'], 'no code column: the title is the code');

	$bad = ws_bulk_table_rows(array(array('Ürün adı', 'Fiyat'), array('Mavi kupa', 'yok')));
	pg_assert_false($bad['ok'], 'a price that is not an amount');
	pg_assert_contains('2', $bad['error'], 'the row is named');
}

function test_ws_bulk_table_rows_refuses_more_than_a_card()
{
	$table = array();

	for ($i = 1; $i <= WS_BULK_CREATE_MAX + 1; $i++) {
		$table[] = array('Ürün ' . $i);
	}

	$laid = ws_bulk_table_rows($table);
	pg_assert_false($laid['ok'], '201 rows');
	pg_assert_contains('import_products.php', $laid['error'], 'the import is named');

	pg_assert_false(ws_bulk_table_rows(array())['ok'], 'no rows');
	pg_assert_false(ws_bulk_table_rows(array(array('Ürün adı', 'Fiyat')))['ok'], 'a header alone');
}

// Without a header only an amount is a price: a measure such as "350 ml" or
// "12 adet" is not, while a currency symbol or code around the figure is.
function test_ws_bulk_table_rows_headerless_price_is_an_amount()
{
	$laid = ws_bulk_table_rows(array(
		array('Mavi kupa', '350 ml', '129,90'),
		array('Kırmızı kupa', '12 adet', '99 TL'),
		array('Yeşil kupa', '₺45'),
		array('Sarı kupa', '10 USD'),
	));

	pg_assert_true($laid['ok'], 'laid out');
	pg_assert_same(12990, $laid['rows'][0]['price'], 'a measure is not the price');
	pg_assert_same(9900, $laid['rows'][1]['price'], 'a count is not the price');
	pg_assert_same(4500, $laid['rows'][2]['price'], 'a symbol before the figure');
	pg_assert_same(1000, $laid['rows'][3]['price'], 'a currency code after it');
}

// An amount the price column cannot hold is refused with its row, in either
// layout, and named as too large rather than "not a price"; without a header
// it is no longer dropped in silence for a later cell.
function test_ws_bulk_table_rows_refuses_a_price_too_large()
{
	$bare = ws_bulk_table_rows(array(array('Mavi kupa', '129,90'), array('Kırmızı kupa', '99.999.999,00', '5')));
	pg_assert_false($bare['ok'], 'no header: refused');
	pg_assert_contains('Row 2', $bare['error'], 'the row is named');
	pg_assert_contains('too large', $bare['error'], 'as too large');

	$headed = ws_bulk_table_rows(array(array('Ürün adı', 'Fiyat'), array('Mavi kupa', '99999999')));
	pg_assert_false($headed['ok'], 'header: refused');
	pg_assert_contains('Row 2', $headed['error'], 'the row is named');
	pg_assert_contains('too large', $headed['error'], 'as too large, not as no price');
}

// Each laid-out row keeps the number the person sees (a header counts, empty
// rows are skipped), and a name twice is refused with those numbers, not
// with the card's zero-based places.
function test_ws_bulk_table_rows_row_numbers_and_twice_named()
{
	$laid = ws_bulk_table_rows(array(array('Stok kodu', 'Renk'), array('A-1', 'mavi'), array('', 'kırmızı'), array('A-2', '')));
	pg_assert_true($laid['ok'], 'laid out');
	pg_assert_same(array(2, 4), $laid['lines'], 'the person\'s row numbers');

	$twice = ws_bulk_table_rows(array(array('Stok kodu', 'Fiyat'), array('KUPA-1', '5'), array('Kupa-2', '6'), array('  kupa-1 ', '7')));
	pg_assert_false($twice['ok'], 'a name twice');
	pg_assert_contains('Row 4', $twice['error'], 'the second row is named');
	pg_assert_contains('row 2', $twice['error'], 'and the first');

	pg_assert_same('Row 3: Weight is not a number.', ws_bulk_row_error('rows[1]: Weight is not a number.', array(2, 3)), 'a check\'s place is the person\'s row');
	pg_assert_same('Something else.', ws_bulk_row_error('Something else.', array(2)), 'other errors as they are');
}

// A CSV file is read with its own separator.
function test_ws_bulk_file_table_reads_csv()
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsv');
	file_put_contents($path, "\xEF\xBB\xBFÜrün adı;Fiyat\n\"Mavi; kupa\";129,90\n");

	$read = ws_bulk_file_table($path, 'liste.csv');
	unlink($path);

	pg_assert_true($read['ok'], 'read');
	pg_assert_same(array(array('Ürün adı', 'Fiyat'), array('Mavi; kupa', '129,90')), $read['table'], 'semicolons, quotes and the BOM');

	pg_assert_false(ws_bulk_file_table(__FILE__, 'notlar.txt')['ok'], 'not a table file');
}

// A file is made into drafts by /create product answering it or sent with
// it; the file's button, its action and the channel's flag are gone. A card
// the person made names them, not an assistant, when it is applied.
function test_ws_bulk_file_source_and_own_card()
{
	pg_assert_true(ws_bulk_file_is_table('Liste.CSV'), 'a CSV');
	pg_assert_true(ws_bulk_file_is_table('urunler.xlsx') && ws_bulk_file_is_table('a.xlsm') && ws_bulk_file_is_table('a.xls') && ws_bulk_file_is_table('a.ods'), 'the spreadsheets the import reads');
	pg_assert_false(ws_bulk_file_is_table('notlar.txt') || ws_bulk_file_is_table('csv') || ws_bulk_file_is_table('a.xlsx.pdf'), 'nothing else');

	pg_assert_false(is_array(pg_panel_action('ws_bulk_create_propose')), 'the button\'s action is gone from the table');

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_false(strpos($actions, "case 'ws_bulk_create_propose':") !== false, 'and from the workspace actions');

	$channels = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');
	pg_assert_false(strpos($channels, 'bulk_products') !== false, 'the channel carries no flag for it');

	$bulk = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
	pg_assert_contains("\$own = ((int) \$change['request_id'] === 0);", $bulk, 'the step knows a card of the person\'s own');
	pg_assert_contains("ws_change_source(array('kind' => 'person'", $bulk, 'and names the person in the records\' sentences');
	pg_assert_contains("'Bulk change by {var:1}:", $bulk, 'and in the decision');
	pg_assert_false(strpos($bulk, "'bulk_make_products'") !== false, 'the button\'s label is gone');

	$sources = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_sources.php');
	pg_assert_contains('ws_bulk_create_input($viewer, \'product\', $laid[\'rows\'])', $sources, 'the rows are checked as an assistant\'s would be');
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $sources, 'a file is read only from a channel the person may read');
	pg_assert_contains('!ws_can_post_channel($viewer, $channel)', $sources, 'the card only where they may post');
	pg_assert_contains("!ws_change_allowed(\$viewer, 'product', 0)", $sources, 'and only with the product right');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_false(strpos($script, 'bulk_make_intro') !== false, 'the window is gone from the screen');
	pg_assert_false(strpos($script, 'bulkMakeProducts') !== false || strpos($script, 'bulk_products') !== false || strpos($script, 'ws_bulk_create_propose') !== false, 'and the file\'s button');
	pg_assert_contains('result.command.bulk', $script, 'a bulk card from a command is told');
}

// A list with no header is read by its order: its first row is a product, not
// a row of columns that were not read.
function test_ws_bulk_table_rows_without_a_header_names_no_column()
{
	$laid = ws_bulk_table_rows(array(array('Mavi kupa', '129,90'), array('Tabak', '5')));
	pg_assert_same(2, count($laid['rows']));
	pg_assert_same(array(), $laid['ignored']);
}

// Beside a column of codes "Name" is the product's title; alone, or beside
// the import file's own short_description, it is the code.
function test_ws_bulk_table_rows_name_beside_a_code()
{
	foreach (array(array('Name', 'SKU', 'Price'), array('name', 'Product code', 'price')) as $header) {
		$laid = ws_bulk_table_rows(array($header, array('Blue mug', 'HM-1', '10'), array('Blue mug', 'HM-2', '10')));
		pg_assert_same(array('name' => 'HM-1', 'short_description' => 'Blue mug', 'price' => 1000), array('name' => $laid['rows'][0]['name'] ?? '') + ($laid['rows'][0] ?? array()), $laid['error']);
		pg_assert_same(array(), $laid['ignored']);
	}

	$sku_first = ws_bulk_table_rows(array(array('SKU', 'Name'), array('HM-1', 'Blue mug')));
	pg_assert_same(array('name' => 'HM-1', 'short_description' => 'Blue mug'), $sku_first['rows'][0]);

	$import = ws_bulk_table_rows(array(array('name', 'short_description', 'code'), array('A-1', 'Kupa', 'X')));
	pg_assert_same(array(array('name' => 'A-1', 'short_description' => 'Kupa')), $import['rows']);
	pg_assert_same(array('code'), $import['ignored']);
}

// A list longer than is read is refused, never cut in the middle of a row.
function test_ws_command_product_bulk_refuses_a_text_too_long()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
	$row = "Kupa %d;10;" . str_repeat('x', 3000) . "\n";
	$text = '';

	for ($i = 1; $i <= 80; $i++) {
		$text .= sprintf($row, $i);
	}

	$out = ws_command_product_bulk(array('id' => 1), array('id' => 1), $text, array());
	pg_assert_same('error', $out['type']);
	pg_assert_contains('200000', $out['error']);
}
