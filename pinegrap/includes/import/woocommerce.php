<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The WooCommerce reader of the content import framework: the products
 * export CSV (Products > Export) read row by row.
 *
 * - A simple product is one product item.
 * - A variable product is one product item carrying its variations: the
 *   variation rows name their parent ("id:11" or the parent's SKU) and may
 *   stand anywhere in the file, so the first cursor holds, for every
 *   parent, the byte offsets of its variation rows, found in one pass.
 * - A variation whose parent is not in the file is an item that fails with
 *   its reason; a grouped or external product one that is skipped.
 * - Prices go through the product import's cell reader
 *   (pg_products_import_price_cents()): a sale price is the price and the
 *   regular price above it the compare-at price.
 *
 * The item's data is the shape write_product.php writes, whichever reader
 * made it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The mapping rows: the group the categories are made under and the folder
 * the pictures are stored in. A heading naming a unit that is not known
 * ("Length (cubit)") adds the row that asks it, with the heading under it.
 *
 * @param string $file the uploaded export
 * @return array
 */
function pg_import_woocommerce_mapping($file = '')
{
    $handle = ((string) $file !== '') ? @fopen($file, 'rb') : false;
    $header = array();
    $unknown = array();

    if ($handle) {
        $header = pg_import_woocommerce_header($handle)['header'];
        fclose($handle);
    }

    foreach (pg_import_woocommerce_measure_columns($header) as $heading => $column) {
        if (!$column[2]) {
            $unknown[($column[0] === 'weight') ? 'weight_unit' : 'dimension_unit'][] = $heading;
        }
    }

    $rows = array(
        'product_group' => array('label' => lang('Product group the categories go under'), 'type' => 'product_group', 'required' => false),
        'file_folder'   => array('label' => lang('Folder for pictures'), 'type' => 'folder', 'required' => false),
    );

    foreach ($unknown as $name => $headings) {
        $rows[$name] = pg_import_measure_unit_row($name, '', lang(array('string' => 'The file names a unit that is not known here: {var:1}. Choose the unit its figures are in.', 'vars' => array(implode(', ', $headings)))));
    }

    return $rows;
}

/**
 * The separator and the headings, in lower case, of an open file; the
 * handle is left at the first row.
 *
 * @param resource $handle
 * @return array{separator:string,header:string[]}
 */
function pg_import_woocommerce_header($handle)
{
    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    $separator = pg_csv_read_separator($handle);

    return array('separator' => $separator, 'header' => array_map(function ($cell) {
        return mb_strtolower(trim((string) $cell));
    }, (array) fgetcsv($handle, 0, $separator, '"', '\\')));
}

/**
 * The first cursor: the header, where the rows start, and the variation
 * rows of every parent.
 *
 * @param string $file
 * @return array
 */
function pg_import_woocommerce_open($file)
{
    $cursor = array('file' => (string) $file, 'offset' => 0, 'separator' => ',', 'header' => array(), 'line' => 1, 'children' => array(), 'parents' => array());
    $handle = @fopen($file, 'rb');

    if (!$handle) {
        $cursor['offset'] = -1;

        return $cursor;
    }

    $cursor = array_merge($cursor, pg_import_woocommerce_header($handle));
    $cursor['offset'] = (int) ftell($handle);

    while (true) {
        $at = (int) ftell($handle);
        $cells = fgetcsv($handle, 0, $cursor['separator'], '"', '\\');

        if ($cells === false) {
            break;
        }

        $row = pg_import_woocommerce_row($cursor['header'], $cells);
        $type = pg_import_woocommerce_type($row['type']);

        if ($type === 'variation') {
            $cursor['children'][pg_import_woocommerce_ref($row['parent'])][] = $at;
        } elseif ($type === 'variable') {
            if ($row['id'] !== '') {
                $cursor['parents']['id:' . $row['id']] = 1;
            }

            if ($row['sku'] !== '') {
                $cursor['parents'][pg_import_woocommerce_ref($row['sku'])] = 1;
            }
        }
    }

    fclose($handle);

    return $cursor;
}

/**
 * The next product item, null at the end. Variation rows of a parent in the
 * file are read with it and passed over here.
 *
 * @param array $cursor
 * @return array|null
 */
function pg_import_woocommerce_next(&$cursor)
{
    if ((int) $cursor['offset'] < 0) {
        return null;
    }

    $handle = @fopen($cursor['file'], 'rb');

    if (!$handle) {
        return null;
    }

    fseek($handle, (int) $cursor['offset']);
    $item = null;

    while ($item === null) {
        $cells = fgetcsv($handle, 0, $cursor['separator'], '"', '\\');

        if ($cells === false) {
            $cursor['offset'] = -1;
            break;
        }

        $cursor['line'] += pg_csv_row_lines($cells);
        $cursor['offset'] = (int) ftell($handle);

        if (trim(implode('', $cells)) === '') {
            continue;
        }

        $row = pg_import_woocommerce_row($cursor['header'], $cells);
        $type = pg_import_woocommerce_type($row['type']);

        // A variation of a parent in the file comes with its parent.
        if (($type === 'variation') && isset($cursor['parents'][pg_import_woocommerce_ref($row['parent'])])) {
            continue;
        }

        $children = array();

        if ($type === 'variable') {
            $offsets = array();

            foreach (array('id:' . $row['id'], pg_import_woocommerce_ref($row['sku'])) as $ref) {
                if (($ref !== 'id:') && ($ref !== '') && isset($cursor['children'][$ref])) {
                    $offsets = array_merge($offsets, $cursor['children'][$ref]);
                }
            }

            sort($offsets);

            foreach (array_unique($offsets) as $offset) {
                fseek($handle, (int) $offset);
                $children[] = pg_import_woocommerce_row($cursor['header'], (array) fgetcsv($handle, 0, $cursor['separator'], '"', '\\'));
            }

            fseek($handle, (int) $cursor['offset']);
        }

        $item = pg_import_woocommerce_item($row, $children, (int) $cursor['line']);
    }

    fclose($handle);

    return $item;
}

/**
 * The dry run's line of an item.
 *
 * @param array $item
 * @return array{title:string,detail:string}
 */
function pg_import_woocommerce_plan($item)
{
    $data = (array) ($item['data'] ?? array());

    if (($data['error'] ?? '') !== '') {
        $detail = $data['error'];
    } elseif (($data['type'] ?? '') === 'variable') {
        $detail = lang(array('string' => 'Variant set with {var:1} variants', 'vars' => array(count((array) $data['variants']))));
    } elseif (($data['type'] ?? '') === 'simple') {
        $detail = lang('Product');
    } else {
        $detail = lang('Not imported: only simple and variable products are.');
    }

    return array('title' => (string) ($item['title'] ?? ''), 'detail' => $detail);
}

/**
 * The cells of a row by heading, the columns the reader reads always
 * present. Pure.
 *
 * @param string[] $header lower-case headings
 * @param array    $cells
 * @return array<string,string>
 */
function pg_import_woocommerce_row($header, $cells)
{
    $row = array();

    foreach ($header as $index => $name) {
        if (($name !== '') && !isset($row[$name])) {
            $row[$name] = pg_import_woocommerce_cell((string) ($cells[$index] ?? ''));
        }
    }

    foreach (array('id', 'type', 'sku', 'name', 'published', 'short description', 'description', 'in stock?', 'stock',
        'sale price', 'regular price', 'categories', 'tags', 'images', 'parent') as $name) {
        if (!isset($row[$name])) {
            $row[$name] = '';
        }
    }

    return $row;
}

/**
 * A cell as it was in the shop: the exporter puts an apostrophe before a
 * text a spreadsheet would run as a formula ("'+5 kg"). Pure.
 *
 * @param string $cell
 * @return string
 */
function pg_import_woocommerce_cell($cell)
{
    return trim(preg_replace("/^'(?=[=+\\-@\\t\\r])/", '', trim($cell, " \n\0\x0B")));
}

/**
 * A description cell: the exporter writes a line break as the two characters
 * "\n", and those two characters themselves with one more backslash. Pure.
 *
 * @param string $cell
 * @return string
 */
function pg_import_woocommerce_text($cell)
{
    return str_replace("\x01", '\n', str_replace(array('\\\\n', '\n'), array("\x01", "\n"), (string) $cell));
}

/**
 * What a row says of tax, shipping and selling past its stock. An empty
 * "Tax status" is taxable, as WooCommerce takes it; "shipping" taxes the
 * delivery alone, so the goods are untaxed. A virtual product is not
 * shipped; the flag is one of the Type cell's parts. A variation whose tax
 * class is "parent" takes its product's. Null for what the file has no
 * column for. Pure.
 *
 * @param array $row
 * @param array $parent the parent's item data, for a variation
 * @return array{taxable:bool|null,tax_class:string,shippable:bool,backorder:bool|null}
 */
function pg_import_woocommerce_sale($row, $parent = array())
{
    $class = trim((string) ($row['tax class'] ?? ''));

    if (mb_strtolower($class) === 'parent') {
        $class = (string) ($parent['tax_class'] ?? '');
    }

    return array(
        'taxable'   => array_key_exists('tax status', $row) ? !in_array(mb_strtolower($row['tax status']), array('none', 'shipping', 'false'), true) : null,
        'tax_class' => (mb_strtolower($class) === 'standard') ? '' : $class,
        'shippable' => !in_array('virtual', array_map('trim', explode(',', mb_strtolower($row['type'] ?? ''))), true),
        'backorder' => array_key_exists('backorders allowed?', $row) ? in_array(mb_strtolower($row['backorders allowed?']), array('1', 'notify', 'yes'), true) : null,
    );
}

/**
 * The texts for search engines an SEO plugin keeps with the product, in the
 * file when its custom meta was exported: Yoast SEO's, else Rank Math's. One
 * written with the plugin's own placeholders ("%%title%%") is left out. Pure.
 *
 * @param array $row
 * @return array{title:string,meta_description:string}
 */
function pg_import_woocommerce_seo($row)
{
    $seo = array('title' => '', 'meta_description' => '');

    foreach (array('title' => array('_yoast_wpseo_title', 'rank_math_title'), 'meta_description' => array('_yoast_wpseo_metadesc', 'rank_math_description')) as $field => $keys) {
        foreach ($keys as $key) {
            $text = (string) ($row['meta: ' . $key] ?? '');

            if (($seo[$field] === '') && !preg_match('/%[a-z_]+%/i', $text)) {
                $seo[$field] = $text;
            }
        }
    }

    return $seo;
}

/**
 * What the report says of a product's parts that have no place here: its
 * files to download, a stock its variations share, and that the old shop's
 * catalog did not show it. Pure.
 *
 * @param array   $row
 * @param array[] $children variation rows
 * @return string[]
 */
function pg_import_woocommerce_notes($row, $children)
{
    $notes = array();
    $files = array();
    $shared = false;

    foreach (array_merge(array($row), $children) as $one) {
        foreach ($one as $heading => $cell) {
            if (($cell !== '') && preg_match('/^download \d+ url$/', (string) $heading)) {
                $files[$cell] = $cell;
            }
        }

        $shared = $shared || (mb_strtolower($one['stock'] ?? '') === 'parent');
    }

    if ($files) {
        $notes[] = lang(array('string' => 'Its files to download ({var:1}) are not brought over: put them in a private folder and choose it under Grant Private Access to Customer.', 'vars' => array(count($files))));
    }

    if ($shared) {
        $notes[] = lang(array('string' => 'Its variations share one stock ({var:1}) in the old shop: here each is counted by itself, and not tracked until you enter its count.', 'vars' => array($row['stock'])));
    }

    if (in_array(mb_strtolower($row['visibility in catalog'] ?? ''), array('hidden', 'search'), true)) {
        $notes[] = lang('The old shop did not list it in its catalog: here it is listed in its product group.');
    }

    return $notes;
}

/**
 * The kind of a row's Type cell: WooCommerce adds the downloadable and
 * virtual flags to it ("simple, virtual", "variation, downloadable,
 * virtual"), so variable, variation or simple is read among the parts; any
 * other cell is kept as written, in lower case. Pure.
 *
 * @param string $cell
 * @return string
 */
function pg_import_woocommerce_type($cell)
{
    $type = mb_strtolower(trim((string) $cell));
    $types = array_map('trim', explode(',', $type));

    foreach (array('variable', 'variation', 'simple') as $kind) {
        if (in_array($kind, $types, true)) {
            return $kind;
        }
    }

    return $type;
}

/**
 * A parent reference as variations write it and parents are keyed: "id:11"
 * as it is, a SKU in lower case (WooCommerce compares SKUs so). Pure.
 *
 * @param string $ref
 * @return string
 */
function pg_import_woocommerce_ref($ref)
{
    $ref = trim((string) $ref);

    return (preg_match('/^id:\s*(\d+)$/i', $ref, $match) === 1) ? 'id:' . $match[1] : mb_strtolower($ref);
}

/**
 * A list cell (categories, tags, images): comma separated, "\," a comma
 * inside a name. Pure.
 *
 * @param string $cell
 * @return string[]
 */
function pg_import_woocommerce_list($cell)
{
    $list = array();

    foreach (explode("\x00", str_replace(',', "\x00", str_replace('\\,', "\x01", (string) $cell))) as $part) {
        $part = trim(str_replace("\x01", ',', $part));

        if ($part !== '') {
            $list[] = $part;
        }
    }

    return $list;
}

/**
 * The categories of a row, each as its path from the top
 * ("Clothing > Tshirts" is array('Clothing', 'Tshirts')). Pure.
 *
 * @param string $cell
 * @return array[]
 */
function pg_import_woocommerce_categories($cell)
{
    $paths = array();

    foreach (pg_import_woocommerce_list($cell) as $category) {
        $path = array_values(array_filter(array_map('trim', explode('>', $category)), 'strlen'));

        if ($path) {
            $paths[] = $path;
        }
    }

    return $paths;
}

/**
 * The money of a row in minor units: the price (the sale price when there
 * is one and $today is inside its "Date sale price starts/ends" days), the
 * compare-at price (the regular price above a sale price) and the refusal
 * when a cell is not an amount. An empty price is null. Pure but for
 * product_builder.php, which the price reader needs.
 *
 * @param array       $row
 * @param string|null $today Y-m-d, null for the server's today
 * @return array{price:int|null,compare_at:int|null,refused:string}
 */
function pg_import_woocommerce_money($row, $today = null)
{
    if (!function_exists('pg_pb_price_figure')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    $money = array('price' => null, 'compare_at' => null, 'refused' => '');
    $amounts = array();

    foreach (array('regular price', 'sale price') as $column) {
        $cell = (string) ($row[$column] ?? '');
        $amounts[$column] = null;

        if ($cell === '') {
            continue;
        }

        $amounts[$column] = pg_products_import_price_cents($cell);

        if ($amounts[$column] === null) {
            $money['refused'] = lang(array('string' => 'The price {var:1} is not an amount.', 'vars' => array($cell)));

            return $money;
        }
    }

    // A scheduled sale: WooCommerce writes its first and last day as Y-m-d.
    $today = ($today !== null) ? (string) $today : date('Y-m-d');
    $starts = substr(trim((string) ($row['date sale price starts'] ?? '')), 0, 10);
    $ends = substr(trim((string) ($row['date sale price ends'] ?? '')), 0, 10);
    $day = '/^\d{4}-\d{2}-\d{2}$/';
    $on_sale = !((preg_match($day, $starts) === 1) && ($starts > $today)) && !((preg_match($day, $ends) === 1) && ($ends < $today));

    if (($amounts['sale price'] !== null) && $on_sale) {
        $money['price'] = $amounts['sale price'];

        if (($amounts['regular price'] !== null) && ($amounts['regular price'] > $amounts['sale price'])) {
            $money['compare_at'] = $amounts['regular price'];
        }
    } else {
        $money['price'] = $amounts['regular price'];
    }

    return $money;
}

/**
 * The stock of a row: a count when the row tracks it ("Stock" given, or
 * marked out of stock), null when it does not. A negative count (orders
 * taken on backorder) is 0. Pure.
 *
 * @param array $row
 * @return int|null
 */
function pg_import_woocommerce_stock($row)
{
    $stock = (string) ($row['stock'] ?? '');

    if (preg_match('/^-?\d+(\.0+)?$/', $stock) === 1) {
        return max(0, (int) $stock);
    }

    return ((string) ($row['in stock?'] ?? '') === '0') ? 0 : null;
}

/**
 * The option pairs of a variation: axis name => value, in the order of its
 * attribute columns. Pure.
 *
 * @param array $row
 * @return array<string,string>
 */
function pg_import_woocommerce_options($row)
{
    $options = array();

    for ($number = 1; isset($row['attribute ' . $number . ' name']); $number++) {
        $axis = trim($row['attribute ' . $number . ' name']);

        if ($axis !== '') {
            $options[$axis] = trim((string) ($row['attribute ' . $number . ' value(s)'] ?? ''));
        }
    }

    return $options;
}

/**
 * The weight, length, width and height headings of the file and the unit
 * each names, as "Weight (kg)", "Weight (lbs)" or "Length (cm)":
 * heading => array(field, unit, known). A heading without a unit is in
 * kilograms or centimetres, WooCommerce's defaults. known is false for a
 * unit pg_measure_units() has not, which the plan step asks. Pure.
 *
 * @param string[] $header lower-case headings
 * @return array<string,array{0:string,1:string,2:bool}>
 */
function pg_import_woocommerce_measure_columns($header)
{
    $columns = array();

    foreach ($header as $heading) {
        if (!preg_match('/^(weight|length|width|height)\s*(?:\((.*)\))?$/us', (string) $heading, $match)) {
            continue;
        }

        $unit = rtrim(trim((string) ($match[2] ?? '')), '.');

        if ($unit === '') {
            $unit = ($match[1] === 'weight') ? 'kg' : 'cm';
        }

        $columns[(string) $heading] = array($match[1], $unit, isset(pg_measure_units($match[1])[$unit]));
    }

    return $columns;
}

/**
 * The weight and sizes of a row by the keys the product writer reads:
 * 'weight' in pounds and 'length', 'width', 'height' in inches, as products
 * keeps them, '' when the cell is empty or not a number; a figure whose unit
 * is not known goes as written under weight_figure, length_figure and so on.
 * A decimal comma is read too. Pure.
 *
 * @param array $row lower-case header => cell
 * @return array<string,string>
 */
function pg_import_woocommerce_measures($row)
{
    $measures = array('weight' => '', 'length' => '', 'width' => '', 'height' => '');

    foreach (pg_import_woocommerce_measure_columns(array_keys($row)) as $heading => $column) {
        $figure = trim((string) $row[$heading]);

        if ((strpos($figure, ',') !== false) && (strpos($figure, '.') === false)) {
            $figure = str_replace(',', '.', $figure);
        }

        if (!is_numeric($figure)) {
            continue;
        }

        if ($column[2]) {
            $measures[$column[0]] = pg_import_measure($figure, $column[1], $column[0]);
        } else {
            $measures[$column[0] . '_figure'] = $figure;
        }
    }

    return $measures;
}

/**
 * The product item of a row and, for a variable product, its variation
 * rows. Pure but for the price reader's file.
 *
 * @param array $row
 * @param array $children variation rows
 * @param int   $line     the line the row ends on, for a key without an id
 * @return array
 */
function pg_import_woocommerce_item($row, $children, $line)
{
    $type = pg_import_woocommerce_type($row['type']);

    if ($row['id'] !== '') {
        $key = 'woo:product:' . $row['id'];
    } elseif ($row['sku'] !== '') {
        $key = 'woo:sku:' . mb_strtolower($row['sku']);
    } else {
        $key = 'woo:line:' . $line;
    }

    $name = ($row['name'] !== '') ? $row['name'] : $row['sku'];
    $money = pg_import_woocommerce_money($row);

    $data = array(
        'type'        => in_array($type, array('simple', 'variable'), true) ? $type : 'other',
        'source_type' => $type,
        'sku'         => ($row['sku'] !== '') ? $row['sku'] : (($row['id'] !== '') ? 'woo-' . $row['id'] : ''),
        'name'        => $name,
        'enabled'     => ($row['published'] === '1'),
        'description' => pg_import_woocommerce_text($row['description']),
        'details'     => pg_import_woocommerce_text($row['short description']),
        'keywords'    => implode(', ', pg_import_woocommerce_list($row['tags'])),
        'categories'  => pg_import_woocommerce_categories($row['categories']),
        'images'      => pg_import_woocommerce_list($row['images']),
        'price'       => $money['price'],
        'compare_at'  => $money['compare_at'],
        'stock'       => pg_import_woocommerce_stock($row),
        'axes'        => array(),
        'variants'    => array(),
        'notes'       => in_array($type, array('simple', 'variable'), true) ? pg_import_woocommerce_notes($row, $children) : array(),
        'error'       => '',
        'barcode'     => (string) ($row['gtin, upc, ean, or isbn'] ?? ''),
        'brand'       => (string) (pg_import_woocommerce_list($row['brands'] ?? '')[0] ?? ''),
        'gift_card'   => in_array(mb_strtolower($row['meta: _gift_card'] ?? ''), array('yes', '1', 'true'), true),
    );

    $data += pg_import_woocommerce_measures($row) + pg_import_woocommerce_sale($row) + pg_import_woocommerce_seo($row);

    if ($type === 'variation') {
        $data['error'] = lang(array('string' => 'Its parent product ({var:1}) is not in the file.', 'vars' => array($row['parent'])));
    } elseif (($data['type'] !== 'other') && ($money['refused'] !== '')) {
        $data['error'] = $money['refused'];
    }

    if ($data['type'] === 'variable') {
        foreach ($children as $child) {
            $variant = pg_import_woocommerce_variant($child, $data);

            if ($variant['error'] !== '') {
                $data['notes'][] = $variant['error'];
                continue;
            }

            foreach (array_keys($variant['options']) as $axis) {
                if (!in_array($axis, $data['axes'], true)) {
                    $data['axes'][] = $axis;
                }
            }

            unset($variant['error']);
            $data['variants'][] = $variant;
        }

        if (!$data['variants'] && ($data['error'] === '')) {
            $data['error'] = lang('None of its variations can be imported.');
        }
    }

    return array('kind' => 'product', 'source_key' => $key, 'title' => $name, 'data' => $data);
}

/**
 * One variation of a variable product: its own SKU (else the parent's with
 * its id), price (else the parent's), stock and picture, and its option
 * pairs; 'error' says why it is left out. Pure but for the price reader.
 *
 * @param array $row
 * @param array $parent the parent's item data
 * @return array
 */
function pg_import_woocommerce_variant($row, $parent)
{
    $money = pg_import_woocommerce_money($row);
    $label = ($row['name'] !== '') ? $row['name'] : $row['sku'];

    $variant = array(
        'source_key' => ($row['id'] !== '') ? 'woo:product:' . $row['id'] : 'woo:sku:' . mb_strtolower($row['sku']),
        'sku'        => ($row['sku'] !== '') ? $row['sku'] : $parent['sku'] . '-' . $row['id'],
        'name'       => $label,
        'enabled'    => ($row['published'] === '1'),
        'price'      => ($money['price'] !== null) ? $money['price'] : $parent['price'],
        'compare_at' => ($money['price'] !== null) ? $money['compare_at'] : $parent['compare_at'],
        'stock'      => pg_import_woocommerce_stock($row),
        'images'     => pg_import_woocommerce_list($row['images']),
        'options'    => pg_import_woocommerce_options($row),
        'error'      => '',
        'barcode'    => (string) ($row['gtin, upc, ean, or isbn'] ?? ''),
    ) + pg_import_woocommerce_measures($row) + pg_import_woocommerce_sale($row, $parent);

    if ($money['refused'] !== '') {
        $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: {var:2}', 'vars' => array($label, $money['refused'])));
    } elseif ($variant['price'] === null) {
        $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it has no price.', 'vars' => array($label)));
    } elseif (!$variant['options'] || in_array('', $variant['options'], true)) {
        // "Any" value: one row stands for several, which a variant set has no row for.
        $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it does not name a value for every attribute.', 'vars' => array($label)));
    }

    return $variant;
}
