<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a WooCommerce products export whose headings are not English
 * (includes/import/woocommerce.php): the columns told by the exporter's
 * order and proved by the cells, the refusal when they cannot be, and the
 * decimal comma. The shop and its products are invented.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/woocommerce.php');

// The headings of a full export by the reader's name for them.
function pg_test_woo_language_headings($language)
{
	$english = array('id' => 'ID', 'type' => 'Type', 'sku' => 'SKU', 'gtin' => 'GTIN, UPC, EAN, or ISBN', 'mpn' => 'MPN', 'name' => 'Name', 'published' => 'Published', 'featured' => 'Is featured?',
		'visibility' => 'Visibility in catalog', 'short' => 'Short description', 'description' => 'Description', 'starts' => 'Date sale price starts', 'ends' => 'Date sale price ends', 'tax_status' => 'Tax status',
		'tax_class' => 'Tax class', 'in_stock' => 'In stock?', 'stock' => 'Stock', 'low' => 'Low stock amount', 'backorders' => 'Backorders allowed?', 'sold' => 'Sold individually?', 'weight' => 'Weight (kg)',
		'length' => 'Length (cm)', 'width' => 'Width (cm)', 'height' => 'Height (cm)', 'reviews' => 'Allow customer reviews?', 'note' => 'Purchase note', 'sale' => 'Sale price', 'regular' => 'Regular price',
		'categories' => 'Categories', 'tags' => 'Tags', 'shipping' => 'Shipping class', 'images' => 'Images', 'limit' => 'Download limit', 'expiry' => 'Download expiry days', 'parent' => 'Parent',
		'grouped' => 'Grouped products', 'upsells' => 'Upsells', 'cross' => 'Cross-sells', 'url' => 'External URL', 'button' => 'Button text', 'position' => 'Position', 'brands' => 'Brands',
		'd1id' => 'Download 1 ID', 'd1name' => 'Download 1 name', 'd1url' => 'Download 1 URL',
		'a1name' => 'Attribute 1 name', 'a1value' => 'Attribute 1 value(s)', 'a1visible' => 'Attribute 1 visible', 'a1global' => 'Attribute 1 global',
		'a2name' => 'Attribute 2 name', 'a2value' => 'Attribute 2 value(s)', 'a2visible' => 'Attribute 2 visible', 'a2global' => 'Attribute 2 global', 'a1default' => 'Attribute 1 default');

	if ($language === 'en') {
		return $english;
	}

	// The words are of no language: the reader goes by none.
	$headings = array();

	foreach (array_keys($english) as $place => $name) {
		$headings[$name] = 'Wörd ' . chr(65 + ($place % 26)) . chr(65 + intdiv($place, 26));
	}

	foreach (array('weight' => 'кг', 'length' => 'cm', 'width' => 'cm', 'height' => 'cm') as $name => $unit) {
		$headings[$name] .= ' (' . $unit . ')';
	}

	$headings['gtin'] = 'GTIN、UPC、EAN 或 ISBN';

	foreach (array('d1id', 'd1name', 'd1url', 'a1name', 'a1value', 'a1visible', 'a1global', 'a2name', 'a2value', 'a2visible', 'a2global', 'a1default') as $name) {
		$headings[$name] .= ' ' . $name[1];
	}

	return $headings;
}

// An export file: a simple product on sale, a download, a variable product
// with two variations. $without leaves columns out, $cells changes a row's.
function pg_test_woo_language_file($language = 'xx', $without = array('mpn'), $cells = array())
{
	$headings = array_diff_key(pg_test_woo_language_headings($language), array_flip($without));
	$usual = array('published' => 1, 'featured' => 0, 'visibility' => 'visible', 'tax_status' => 'taxable', 'in_stock' => 1, 'backorders' => 0, 'sold' => 0, 'reviews' => 1, 'position' => 0);
	$rows = array(
		10 => array('type' => 'simple', 'sku' => 'MUG', 'name' => 'Mug', 'sale' => '12,5', 'regular' => '1234,50', 'stock' => 7, 'low' => 2, 'weight' => '0.4', 'length' => '10', 'categories' => 'Kitchen > Mugs, Gifts', 'tags' => 'mug', 'images' => 'https://shop.example.com/mug.jpg'),
		11 => array('type' => 'simple, downloadable, virtual', 'sku' => 'SONG', 'name' => 'Song', 'published' => -1, 'regular' => '8,4034', 'categories' => 'Music', 'd1id' => 'ab1', 'd1name' => 'song.mp3', 'd1url' => 'https://shop.example.com/song.mp3'),
		12 => array('type' => 'variable', 'sku' => 'TEE', 'name' => 'Tee', 'categories' => 'Clothing', 'a1name' => 'Color', 'a1value' => 'Red, Blue', 'a1visible' => 1, 'a1global' => 1, 'a1default' => 'Red', 'a2name' => 'Size', 'a2value' => 'S, M', 'a2visible' => 0, 'a2global' => 0),
		13 => array('type' => 'variation', 'sku' => 'TEE-RED', 'name' => 'Tee - Red, S', 'regular' => '20', 'stock' => 3, 'parent' => 'TEE', 'a1name' => 'Color', 'a1value' => 'Red', 'a1global' => 1, 'a2name' => 'Size', 'a2value' => 'S', 'a2global' => 0),
		14 => array('type' => 'variation', 'sku' => '', 'name' => 'Tee - Blue, M', 'regular' => '21,00', 'parent' => 'TEE', 'a1name' => 'Color', 'a1value' => 'Blue', 'a1global' => 1, 'a2name' => 'Size', 'a2value' => 'M', 'a2global' => 0),
	);

	$file = tempnam(sys_get_temp_dir(), 'woo');
	$handle = fopen($file, 'wb');
	fwrite($handle, "\xEF\xBB\xBF");
	fputcsv($handle, $headings, ',', '"', '\\');

	foreach ($rows as $id => $row) {
		$row = ($cells[$id] ?? array()) + $row + array('id' => $id) + $usual;
		$line = array();

		foreach (array_keys($headings) as $name) {
			$line[] = (string) ($row[$name] ?? '');
		}

		fputcsv($handle, $line, ',', '"', '\\');
	}

	fclose($handle);

	return $file;
}

// The items of a file, which is deleted.
function pg_test_woo_language_items($file)
{
	$cursor = pg_import_woocommerce_open($file);
	$items = array();

	while (true) {
		$cursor = json_decode(json_encode($cursor), true);
		$item = pg_import_woocommerce_next($cursor);

		if ($item === null) {
			break;
		}

		$items[$item['title']] = $item;
	}

	unlink($file);

	return $items;
}

// What the upload answers for a file, which is deleted.
function pg_test_woo_language_detect($file)
{
	$answer = pg_import_detect_file($file);
	unlink($file);

	return $answer;
}

// The headings of each generation of the exporter come back in English.
function test_import_woocommerce_language_header()
{
	foreach (array(array(), array('mpn'), array('gtin', 'mpn', 'brands')) as $without) {
		$file = pg_test_woo_language_file('xx', $without);
		$handle = fopen($file, 'rb');
		$header = pg_import_woocommerce_header($handle);
		$first = fgetcsv($handle, 0, $header['separator'], '"', '\\');
		fclose($handle);

		pg_assert_same(array('kind' => 'woocommerce', 'refusal' => ''), pg_test_woo_language_detect($file), 'told, without ' . implode(', ', $without));
		pg_assert_same('10', $first[0], 'the handle stands at the first row');

		$expected = array_map('mb_strtolower', array_values(array_diff_key(pg_test_woo_language_headings('en'), array_flip($without))));
		$expected[array_search('weight (kg)', $expected, true)] = 'weight (кг)';

		// Columns the reader does not read keep the heading of the file.
		foreach ($expected as $place => $name) {
			if (!in_array($name, array('brands', 'download 1 id', 'attribute 1 default'), true)) {
				pg_assert_same($name, $header['header'][$place], $name);
			}
		}
	}
}

// Every product reads as from the English file, the unit aside.
function test_import_woocommerce_language_items()
{
	$items = pg_test_woo_language_items(pg_test_woo_language_file());
	$english = pg_test_woo_language_items(pg_test_woo_language_file('en'));

	pg_assert_same('0.4', $items['Mug']['data']['weight_figure'], 'a unit in other letters is asked');
	pg_assert_same('0.8818', $english['Mug']['data']['weight'], 'weight (kg)');
	unset($items['Mug']['data']['weight_figure']);
	$items['Mug']['data']['weight'] = '0.8818';
	pg_assert_same($english, $items, 'the same items');

	$mug = $items['Mug']['data'];
	pg_assert_same(array(1250, 123450, 7), array($mug['price'], $mug['compare_at'], $mug['stock']), 'price, compare-at, stock');
	pg_assert_same(array(array('Kitchen', 'Mugs'), array('Gifts')), $mug['categories'], 'categories');
	pg_assert_same(array(array('Color' => 'Red', 'Size' => 'S'), array('Color' => 'Blue', 'Size' => 'M')), array_column($items['Tee']['data']['variants'], 'options'), 'options');
	pg_assert_same(array(2000, 2100), array_column($items['Tee']['data']['variants'], 'price'), 'variant prices');
}

// A column left out moves the others: the file is refused, never read with
// a price or a stock figure in another field.
function test_import_woocommerce_language_column_left_out()
{
	$columns = array_slice(array_keys(pg_test_woo_language_headings('xx')), 0, 41);

	foreach (array(array(), array('gtin', 'mpn')) as $older) {
		foreach (array_diff($columns, $older, array('mpn')) as $column) {
			// Without MPN the layout is the one before MPN came, and is read.
			pg_assert_same('', pg_test_woo_language_detect(pg_test_woo_language_file('xx', array_merge($older, array($column))))['kind'], 'without ' . $column);
		}
	}

	$refusal = pg_test_woo_language_detect(pg_test_woo_language_file('xx', array('mpn', 'regular')))['refusal'];
	pg_assert_contains('looks like a WooCommerce products export', $refusal, 'named');
	pg_assert_contains('"' . pg_test_woo_language_headings('xx')['categories'] . '"', $refusal, 'the column in doubt');
	pg_assert_contains('English (United States)', $refusal, 'what to do');
}

// Cells that are not what the exporter writes in a column refuse the file.
function test_import_woocommerce_language_cells_in_doubt()
{
	foreach (array(
		'a price that is a word'         => array(10 => array('regular' => 'Kitchen')),
		'a sale price without a regular' => array(10 => array('regular' => '')),
		'a stock that is a word'         => array(10 => array('stock' => 'many')),
		'no publish state'               => array(11 => array('published' => '')),
		'a variation without a parent'   => array(13 => array('parent' => '')),
		'a commodity code as position'   => array(10 => array('position' => '691200')),
		'an attribute that fits nowhere' => array(13 => array('a2global' => '')),
	) as $what => $cells) {
		pg_assert_same('', pg_test_woo_language_detect(pg_test_woo_language_file('xx', array('mpn'), $cells))['kind'], $what);
	}
}

// An English file keeps its own headings, whatever it leaves out.
function test_import_woocommerce_language_english_as_before()
{
	$file = pg_test_woo_language_file('en', array('mpn', 'low', 'note'));
	$handle = fopen($file, 'rb');
	$header = pg_import_woocommerce_header($handle)['header'];
	fclose($handle);
	unlink($file);

	pg_assert_same(array_map('mb_strtolower', array_values(array_diff_key(pg_test_woo_language_headings('en'), array_flip(array('mpn', 'low', 'note'))))), $header, 'as written');
}

// Other files stay what they were.
function test_import_woocommerce_language_other_files()
{
	$folder = dirname(__DIR__) . '/tests/fixtures/import/';

	foreach (scandir($folder) as $name) {
		if (preg_match('/^([a-z]+)[a-z0-9_-]*\.(csv|xml)$/', $name, $match) !== 1) {
			continue;
		}

		$kind = pg_import_detect_kind((string) file_get_contents($folder . $name, false, null, 0, 8192));
		pg_assert_same($kind, pg_import_detect_file($folder . $name)['kind'], $name);
	}

	foreach (array("Name,Email\nMara Lind,mara@example.com\n", "from,to,code\n/a,/b,301\n", "a,b,c,d\n", '', '<html></html>', "PK\x03\x04\0\0") as $text) {
		$file = tempnam(sys_get_temp_dir(), 'woo');
		file_put_contents($file, $text);
		$answer = pg_test_woo_language_detect($file);
		pg_assert_same('', $answer['kind'], 'no kind');
		pg_assert_contains('is not an export this screen knows', $answer['refusal'], 'the general refusal');
	}
}

// The exporter writes the shop's decimal mark and groups nothing, so a
// comma alone is the decimal one, however many digits follow it.
function test_import_woocommerce_language_decimal_comma()
{
	foreach (array('12,5' => 1250, '12.5' => 1250, '8,4034' => 840, '8.4034' => 840, '12,500' => 1250, '0,125' => 13, '1234,567' => 123457, '1.234,50' => 123450, '1,234.50' => 123450, '1234' => 123400) as $cell => $cents) {
		pg_assert_same($cents, pg_import_woocommerce_money(array('regular price' => (string) $cell))['price'], (string) $cell);
	}
}
