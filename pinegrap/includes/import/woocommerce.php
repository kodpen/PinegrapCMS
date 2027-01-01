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
 * - A variation that leaves an attribute empty stands for any value of it:
 *   it becomes one variant for each value its parent lists
 *   (pg_import_woocommerce_variants()).
 * - Prices go through the product import's cell reader
 *   (pg_products_import_price_cents()): a sale price is the price and the
 *   regular price above it the compare-at price.
 * - The exporter writes the headings in the language of the WordPress user;
 *   those of a full export are told by their order and their cells
 *   (pg_import_woocommerce_layout()).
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

// The variants a product may come to by its rows with an empty attribute: as
// many as POST /product-groups/variant-sets takes.
if (!defined('PG_IMPORT_VARIANTS_MAX')) {
    define('PG_IMPORT_VARIANTS_MAX', 250);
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
        'product_group' => pg_import_product_group_row(),
        'file_folder'   => pg_import_folder_row('pictures'),
    );

    foreach ($unknown as $name => $headings) {
        $rows[$name] = pg_import_measure_unit_row($name, '', lang(array('string' => 'The file names a unit that is not known here: {var:1}. Choose the unit its figures are in.', 'vars' => array(implode(', ', $headings)))));
    }

    return $rows;
}

/**
 * The separator and the headings, in lower case, of an open file; the
 * handle is left at the first row. A full export in another language gets
 * the English headings (pg_import_woocommerce_layout()).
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
    $headings = array_map(function ($cell) {
        return trim((string) $cell);
    }, (array) pg_import_csv_cells($handle, $separator));
    $header = array_map('mb_strtolower', $headings);

    // A heading missing beside the units, which no English file spells alike.
    if (array_diff(array_diff(array_keys(pg_import_woocommerce_columns()), array('weight', 'length', 'width', 'height')), $header)) {
        $start = (int) ftell($handle);
        $layout = pg_import_woocommerce_layout($handle, $separator, $headings);
        fseek($handle, $start);

        if ($layout['header']) {
            $header = $layout['header'];
        }
    }

    return array('separator' => $separator, 'header' => $header);
}

/**
 * The columns every full export has since WooCommerce 3.5, in the exporter's
 * order, by the reader's name of their heading: what a cell looks like and
 * whether it is written for every product (a variation may leave it empty).
 * Headings are translated, ID and SKU too; the order and these values never
 * are. Pure.
 *
 * @return array<string,array{0:string,1:bool}> heading => array(pattern, always written)
 */
function pg_import_woocommerce_columns()
{
    $any = '/^/';
    $flag = '/^[01]$/D';
    $day = '/^\d{4}-\d{2}-\d{2}( \d{1,2}:\d{2}:\d{2})?$/D';
    $number = '/^\'?-?\d+([.,]\d+)?$/D';
    $price = '/^\d[\d.,]*$/D';
    $count = '/^\'?-?\d+$/D';

    return array(
        'id'                      => array('/^\d+$/D', true),
        'type'                    => array('/^[a-z][a-z0-9_-]*(, ?(downloadable|virtual))*$/D', true),
        'sku'                     => array($any, false),
        'name'                    => array($any, true),
        'published'               => array('/^\'?-?[012]$/D', true),
        'is featured?'            => array($flag, true),
        'visibility in catalog'   => array('/^(visible|catalog|search|hidden)$/D', true),
        'short description'       => array($any, false),
        'description'             => array($any, false),
        'date sale price starts'  => array($day, false),
        'date sale price ends'    => array($day, false),
        'tax status'              => array('/^(taxable|shipping|none)$/D', true),
        'tax class'               => array($any, false),
        'in stock?'               => array('/^([01]|backorder)$/D', true),
        'stock'                   => array('/^(parent|\'?-?\d+([.,]\d+)?)$/D', false),
        'low stock amount'        => array($number, false),
        'backorders allowed?'     => array('/^([01]|notify)$/D', true),
        'sold individually?'      => array($flag, true),
        'weight'                  => array($number, false),
        'length'                  => array($number, false),
        'width'                   => array($number, false),
        'height'                  => array($number, false),
        'allow customer reviews?' => array($flag, true),
        'purchase note'           => array($any, false),
        'sale price'              => array($price, false),
        'regular price'           => array($price, false),
        'categories'              => array($any, false),
        'tags'                    => array($any, false),
        'shipping class'          => array($any, false),
        'images'                  => array('#^(https?:)?/#', false),
        'download limit'          => array($count, false),
        'download expiry days'    => array($count, false),
        'parent'                  => array($any, false),
        'grouped products'        => array($any, false),
        'upsells'                 => array($any, false),
        'cross-sells'             => array($any, false),
        'external url'            => array('/^\S+$/D', false),
        'button text'             => array($any, false),
        // Five digits: a commodity code moved here by a column left out
        // has six or more.
        'position'                => array('/^\'?-?\d{1,5}$/D', true),
    );
}

/**
 * The English headings of a full export in any language, told by the
 * exporter's order and proved by the cells of every row: Published, the
 * flags, Tax status and Position stand at fixed places and are never empty,
 * so a column left out or put between them breaks a pattern. 'header' is
 * empty when one does, 'doubt' the heading it was, as the file writes it
 * ('' for a missing column). Columns after Position are read by
 * pg_import_woocommerce_numbered(); any other keeps its own heading.
 *
 * @param resource $handle   at the first row; left anywhere
 * @param string   $separator
 * @param string[] $headings as the file writes them
 * @return array{header:string[],doubt:string}
 */
function pg_import_woocommerce_layout($handle, $separator, $headings)
{
    $columns = pg_import_woocommerce_columns();
    $start = (int) ftell($handle);

    // The one heading looked at: "GTIN, UPC, EAN, or ISBN" keeps its codes in
    // every language. It stands after SKU since WooCommerce 9.2, with MPN
    // after it in the newest; anywhere else a column was left out.
    $codes = array_keys(preg_grep('/GTIN|EAN|ISBN/', $headings));
    $layouts = array(array());

    if ($codes && ($codes[0] === 3)) {
        $layouts = array(array('gtin, upc, ean, or isbn'), array('gtin, upc, ean, or isbn', 'mpn'));
    } elseif ($codes && ($codes[0] < 3)) {
        return array('header' => array(), 'doubt' => $headings[$codes[0]]);
    }

    $answer = array('header' => array(), 'doubt' => '');
    $furthest = -1;

    foreach ($layouts as $extra) {
        $names = array_keys($columns);
        array_splice($names, 3, 0, $extra);

        if (count($headings) < count($names)) {
            continue;
        }

        fseek($handle, $start);
        $read = pg_import_woocommerce_layout_check($handle, $separator, $headings, $names);

        if ($read['header']) {
            return array('header' => $read['header'], 'doubt' => '');
        }

        // The layout that held longest names the column in doubt.
        if ($read['at'] > $furthest) {
            $furthest = $read['at'];
            $answer = array('header' => array(), 'doubt' => $read['doubt']);
        }
    }

    return $answer;
}

/**
 * One layout against the file: the answer of pg_import_woocommerce_layout()
 * and the place of the column in doubt.
 *
 * @param resource $handle at the first row
 * @param string   $separator
 * @param string[] $headings
 * @param string[] $names    the layout's columns in order
 * @return array{header:string[],doubt:string,at:int}
 */
function pg_import_woocommerce_layout_check($handle, $separator, $headings, $names)
{
    $columns = pg_import_woocommerce_columns();
    $header = array_map('mb_strtolower', $headings);
    $at = array_flip($names);
    $refuse = function ($index) use ($headings) {
        return array('header' => array(), 'doubt' => (string) ($headings[$index] ?? ''), 'at' => (int) $index);
    };

    // A file that has the reader's own headings is English: one of them at
    // another place means the order is not the exporter's.
    if (!array_diff(array('id', 'type', 'sku', 'regular price'), $header)) {
        foreach ($at as $name => $index) {
            $found = array_search($name, $header, true);

            if (($found !== false) && ($found !== $index)) {
                return $refuse($found);
            }
        }
    }

    // MPN in the place of Name: Name was left out.
    if (preg_match('/\bMPN\b/', $headings[$at['name']]) === 1) {
        return $refuse($at['name']);
    }

    $known = false;
    $base = count($names);
    $stats = array_fill_keys(array_keys(array_slice($headings, $base, null, true)), array('rows' => '', 'filled' => 0, 'flag' => true, 'address' => true));

    for ($line = 1; ($cells = pg_import_csv_cells($handle, $separator)) !== false; $line++) {
        if (trim(implode('', $cells)) === '') {
            continue;
        }

        $type = pg_import_woocommerce_type($cells[$at['type']] ?? '');
        $known = $known || in_array($type, array('simple', 'variable', 'variation', 'grouped', 'external'), true);

        foreach ($names as $index => $name) {
            $cell = trim((string) ($cells[$index] ?? ''));
            $rule = $columns[$name] ?? array('/^/', false);

            if (($cell === '') ? ($rule[1] && (($type !== 'variation') || ($index < 2))) : (preg_match($rule[0], $cell) !== 1)) {
                return $refuse($index);
            }
        }

        // A variation names its parent, and a sale price stands beside a
        // regular one: the two price columns are not taken for each other.
        if (($type === 'variation') && (trim((string) $cells[$at['parent']]) === '')) {
            return $refuse($at['parent']);
        }

        if (($type !== 'variable') && (trim((string) $cells[$at['sale price']]) !== '') && (trim((string) $cells[$at['regular price']]) === '')) {
            return $refuse($at['sale price']);
        }

        foreach ($stats as $index => $stat) {
            $cell = trim((string) ($cells[$index] ?? ''));

            if ($cell !== '') {
                // A running sum of the filled rows: columns filled in the
                // same rows have the same one.
                $stats[$index]['rows'] = md5($stat['rows'] . ' ' . $line);
                $stats[$index]['filled']++;
                $stats[$index]['flag'] = $stat['flag'] && (($cell === '0') || ($cell === '1'));
                $stats[$index]['address'] = $stat['address'] && (preg_match('#^(https?:/)?/#i', $cell) === 1);
            }
        }
    }

    if (!$known) {
        return $refuse($at['type']);
    }

    $numbered = pg_import_woocommerce_numbered($headings, $stats);

    if ($numbered['doubt'] !== null) {
        return $refuse($numbered['doubt']);
    }

    foreach ($names as $index => $name) {
        // The unit is kept from the heading; one without brackets goes whole,
        // which is no known unit, so it is asked.
        if (in_array($name, array('weight', 'length', 'width', 'height'), true)) {
            $unit = (preg_match('/^[^(]*\((.+)\)$/us', str_replace(array('（', '）'), array('(', ')'), $header[$index]), $match) === 1) ? trim($match[1]) : $header[$index];
            $name .= ' (' . $unit . ')';
        }

        $header[$index] = $name;
    }

    return array('header' => array_replace($header, $numbered['names']), 'doubt' => '', 'at' => 0);
}

/**
 * The numbered columns after the fixed ones. The exporter adds an attribute's
 * four at once (name, values, visible, global), each heading with its number;
 * name and global are filled in the same rows, visible and global hold flags.
 * A download's name and address are filled in the same rows. An attribute
 * that fits no place or two is a doubt: without it a variant would lose an
 * option. Pure.
 *
 * @param string[] $headings as the file writes them
 * @param array    $stats    column => rows, filled, flag, address
 * @return array{names:array<int,string>,doubt:int|null}
 */
function pg_import_woocommerce_numbered($headings, $stats)
{
    $names = array();
    $run = function ($index, $length, $number) use ($headings, $stats, &$names) {
        for ($column = $index; $column < $index + $length; $column++) {
            if (!isset($stats[$column]) || isset($names[$column]) || (preg_match('/(?<!\d)' . $number . '(?!\d)/', $headings[$column]) !== 1)) {
                return false;
            }
        }

        return true;
    };

    for ($number = 1; true; $number++) {
        $places = array();
        $likely = null;

        foreach (array_keys($stats) as $index) {
            if (!$run($index, 4, $number) || !$stats[$index + 2]['flag'] || !$stats[$index + 3]['flag'] || !$stats[$index + 3]['filled']) {
                continue;
            }

            $likely = $index;

            if (($stats[$index]['rows'] === $stats[$index + 3]['rows']) && ($stats[$index + 1]['filled'] <= $stats[$index]['filled'])) {
                $places[] = $index;
            }
        }

        if ($likely === null) {
            break;
        }

        if (count($places) !== 1) {
            return array('names' => array(), 'doubt' => $likely);
        }

        foreach (array('name', 'value(s)', 'visible', 'global') as $offset => $part) {
            $names[$places[0] + $offset] = 'attribute ' . $number . ' ' . $part;
        }
    }

    for ($number = 1; true; $number++) {
        $places = array();

        foreach (array_keys($stats) as $index) {
            if ($run($index, 2, $number) && $stats[$index + 1]['filled'] && $stats[$index + 1]['address'] && ($stats[$index]['rows'] === $stats[$index + 1]['rows'])) {
                $places[] = $index;
            }
        }

        if (count($places) !== 1) {
            break;
        }

        $names[$places[0]] = 'download ' . $number . ' name';
        $names[$places[0] + 1] = 'download ' . $number . ' url';
    }

    return array('names' => $names, 'doubt' => null);
}

/**
 * Whether a CSV without the English headings is a WooCommerce products
 * export: 'read' when its columns are told for certain, else 'like' when a
 * column holds WooCommerce's product types alone, with the heading in doubt.
 *
 * @param string $file
 * @return array{read:bool,like:bool,doubt:string}
 */
function pg_import_woocommerce_recognize($file)
{
    $answer = array('read' => false, 'like' => false, 'doubt' => '');
    $handle = @fopen($file, 'rb');

    if (!$handle) {
        return $answer;
    }

    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    $separator = pg_csv_read_separator($handle);
    $headings = array_map(function ($cell) {
        return trim((string) $cell);
    }, (array) pg_import_csv_cells($handle, $separator));
    $start = (int) ftell($handle);
    $types = null;

    // The product types in the first rows; a file without them is not read on.
    for ($line = 0; ($line < 200) && (($cells = pg_import_csv_cells($handle, $separator)) !== false); $line++) {
        if (trim(implode('', $cells)) === '') {
            continue;
        }

        $found = array_keys(preg_grep('/^(simple|variable|variation|grouped|external)(, ?(downloadable|virtual))*$/D', array_map('trim', $cells)));
        $types = ($types === null) ? $found : array_intersect($types, $found);

        if (!$types) {
            break;
        }
    }

    // One column of them beside three others; a plugin's own type ("bundle")
    // is taken by the full reading alone.
    $answer['like'] = (bool) $types && (count($headings) > 3);

    fseek($handle, $start);
    $layout = pg_import_woocommerce_layout($handle, $separator, $headings);
    fclose($handle);

    $answer['read'] = (bool) $layout['header'];
    $answer['doubt'] = $layout['doubt'];

    return $answer;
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
        $cells = pg_import_csv_cells($handle, $cursor['separator']);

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
        $cells = pg_import_csv_cells($handle, $cursor['separator']);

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
                $children[] = pg_import_woocommerce_row($cursor['header'], (array) pg_import_csv_cells($handle, $cursor['separator']));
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
 * What a row says of tax, shipping, selling past its stock and selling one
 * an order. An empty "Tax status" is taxable, as WooCommerce takes it;
 * "shipping" taxes the delivery alone, so the goods are untaxed. A virtual
 * product is not shipped; the flag is one of the Type cell's parts. A
 * variation whose tax class is "parent" takes its product's. Null for what
 * the file has no column for. Pure.
 *
 * @param array $row
 * @param array $parent the parent's item data, for a variation
 * @return array{taxable:bool|null,tax_class:string,shippable:bool,backorder:bool|null,one_per_order:bool}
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
        // Set on the product alone; it holds for each of its variations.
        'one_per_order' => !empty($parent['one_per_order']) || (($row['sold individually?'] ?? '') === '1'),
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
 * The first and last day of a row's sale price as Y-m-d, '' for a side
 * without a limit: an empty, zero or unreadable cell. Pure.
 *
 * @param array $row
 * @return array{starts:string,ends:string}
 */
function pg_import_woocommerce_sale_days($row)
{
    $days = array();

    foreach (array('starts', 'ends') as $side) {
        $day = substr(trim((string) ($row['date sale price ' . $side] ?? '')), 0, 10);
        $days[$side] = ((preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) === 1) && !pg_date_input_zero($day)) ? $day : '';
    }

    return $days;
}

/**
 * What the report says of sale prices with days: a product here has no such
 * days, so a sale that runs now does not end by itself, and one planned for
 * later is not taken. '' when neither is the case. Pure.
 *
 * @param array[]     $rows  the product's row, or its variations' that are kept
 * @param string|null $today Y-m-d, null for the server's today
 * @return string
 */
function pg_import_woocommerce_sale_note($rows, $today = null)
{
    $today = ($today !== null) ? (string) $today : date('Y-m-d');
    $ends = array();
    $later = array();

    foreach ($rows as $row) {
        $sale = pg_import_woocommerce_sale_days($row);

        if ((trim((string) ($row['sale price'] ?? '')) === '') || (($sale['ends'] !== '') && ($sale['ends'] < $today))) {
            continue;
        }

        if ($sale['starts'] > $today) {
            $later[] = $sale['starts'];
        } elseif ($sale['ends'] !== '') {
            $ends[] = $sale['ends'];
        }
    }

    $notes = array();

    if ($ends) {
        $notes[] = lang(array('string' => 'The old shop ends its sale price on {var:1}. Here the price stays until you change it.', 'vars' => array(min($ends))));
    }

    if ($later) {
        $notes[] = lang(array('string' => 'The sale price the old shop planned from {var:1} on was not taken.', 'vars' => array(min($later))));
    }

    return implode(' ', $notes);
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

        // The exporter writes the shop's decimal mark and never groups
        // thousands: a comma alone is the decimal one ("8,4034", "12,500").
        $amounts[$column] = pg_products_import_price_cents((preg_match('/^\d+,\d+$/D', $cell) === 1) ? str_replace(',', '.', $cell) : $cell);

        if ($amounts[$column] === null) {
            $money['refused'] = lang(array('string' => 'The price {var:1} is not an amount.', 'vars' => array($cell)));

            return $money;
        }
    }

    // A scheduled sale: WooCommerce writes its first and last day as Y-m-d.
    $today = ($today !== null) ? (string) $today : date('Y-m-d');
    $sale = pg_import_woocommerce_sale_days($row);
    $on_sale = !(($sale['starts'] !== '') && ($sale['starts'] > $today)) && !(($sale['ends'] !== '') && ($sale['ends'] < $today));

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
 * taken on backorder) is 0. A shop that sells by measure has parts of a unit
 * in it ("2.5", or "2,5" once a spreadsheet saved the file): stock here is
 * whole units, so the part is left off, never sold. Pure.
 *
 * @param array $row
 * @return int|null
 */
function pg_import_woocommerce_stock($row)
{
    $stock = (string) ($row['stock'] ?? '');

    if (preg_match('/^\'?(-?\d+)([.,]\d+)?$/D', $stock, $match) === 1) {
        return max(0, (int) $match[1]);
    }

    return ((string) ($row['in stock?'] ?? '') === '0') ? 0 : null;
}

/**
 * What the report says of the stock counts that lost a part of a unit
 * (pg_import_woocommerce_stock()) or were below zero, '' when none did. Pure.
 *
 * @param array[] $rows the product's row, or its variations' that are kept
 * @return string
 */
function pg_import_woocommerce_stock_note($rows)
{
    $cut = array();

    foreach ($rows as $row) {
        if (preg_match('/^(\d+[.,]0*[1-9]\d*|\'?-[\d.,]*[1-9][\d.,]*)$/D', (string) ($row['stock'] ?? '')) === 1) {
            $cut[] = $row;
        }
    }

    if (count($cut) > 1) {
        return lang(array('string' => 'Stock is a whole number here, 0 or more: the counts of {var:1} variations were rounded down or set to 0.', 'vars' => array(count($cut))));
    }

    return $cut ? lang(array('string' => 'Stock is a whole number here, 0 or more: {var:1} became {var:2}.', 'vars' => array(ltrim($cut[0]['stock'], "'"), pg_import_woocommerce_stock($cut[0])))) : '';
}

/**
 * The option pairs of a variation: axis name => value, in the order of its
 * attribute columns, '' for any value; "\," is a comma in the value. Pure.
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
            $options[$axis] = trim(str_replace('\\,', ',', (string) ($row['attribute ' . $number . ' value(s)'] ?? '')));
        }
    }

    return $options;
}

/**
 * The attributes of a parent's row with the values it lists: the name in
 * lower case => array(name, lower-case value => value). Pure.
 *
 * @param array $row
 * @return array<string,array{name:string,values:array<string,string>}>
 */
function pg_import_woocommerce_listed($row)
{
    $listed = array();

    for ($number = 1; isset($row['attribute ' . $number . ' name']); $number++) {
        $axis = trim($row['attribute ' . $number . ' name']);

        if ($axis === '') {
            continue;
        }

        $values = array();

        foreach (pg_import_woocommerce_list($row['attribute ' . $number . ' value(s)'] ?? '') as $value) {
            $values += array(mb_strtolower($value) => $value);
        }

        $listed += array(mb_strtolower($axis) => array('name' => $axis, 'values' => $values));
    }

    return $listed;
}

/**
 * The options of every variation in the parent's spelling. An attribute one
 * of them has and another has not is an empty one there. Pure.
 *
 * @param array[] $options pg_import_woocommerce_options() of each variation
 * @param array   $listed  pg_import_woocommerce_listed()
 * @return array[]
 */
function pg_import_woocommerce_spelled($options, $listed)
{
    $axes = array();

    foreach ($options as $index => $pairs) {
        $options[$index] = array();

        foreach ($pairs as $axis => $value) {
            $own = $listed[mb_strtolower($axis)] ?? array('name' => $axis, 'values' => array());
            $axes += array(mb_strtolower($axis) => $own['name']);
            $options[$index][$axes[mb_strtolower($axis)]] = (string) ($own['values'][mb_strtolower($value)] ?? $value);
        }
    }

    foreach ($options as $index => $pairs) {
        $options[$index] = $pairs + array_fill_keys(array_values($axes), '');
    }

    return $options;
}

/**
 * Every combination a row stands for: its own options with each value the
 * parent lists in the place of an empty one. Pure.
 *
 * @param array $options
 * @param array $listed pg_import_woocommerce_listed()
 * @return array[]
 */
function pg_import_woocommerce_combinations($options, $listed)
{
    $combinations = array($options);

    foreach (array_keys($options, '', true) as $axis) {
        $next = array();

        foreach ($combinations as $combination) {
            foreach ($listed[mb_strtolower($axis)]['values'] as $value) {
                $combination[$axis] = $value;
                $next[] = $combination;
            }
        }

        $combinations = $next;
    }

    return $combinations;
}

/**
 * The SKU of a variant opened from a row: the row's with the values the row
 * left empty ("TEE-RED-Extra-Large"), so it is the same in every run. One
 * that is taken in its product or longer than a SKU may be ends in six
 * characters told from those values. Pure.
 *
 * @param string   $sku
 * @param string[] $values
 * @param array    $taken  lower-case SKU => anything
 * @return string
 */
function pg_import_woocommerce_opened_sku($sku, $values, $taken = array())
{
    $code = $sku . '-' . preg_replace('/[\s,]+/u', '-', implode('-', $values));

    if ((mb_strlen($code) > 100) || isset($taken[mb_strtolower($code)])) {
        $code = mb_substr($code, 0, 93) . '-' . substr(md5(mb_strtolower(json_encode(array_values($values)))), 0, 6);
    }

    return $code;
}

/**
 * The variants of a variable product. A row that leaves an attribute empty
 * ("any size" in the old shop) becomes one for each value the parent lists,
 * every combination when it leaves several. A combination belongs to the row
 * that names the most values, then to the first in the file; one whose own
 * row is left out for its price is not sold at another row's. Pure but for
 * the price reader.
 *
 * @param array   $row      the parent's row
 * @param array[] $children its variation rows
 * @param array   $parent   the parent's item data
 * @return array{variants:array[],rows:array[],notes:string[]} rows: those a
 *               variant came of, without a stock that was not taken
 */
function pg_import_woocommerce_variants($row, $children, $parent)
{
    $listed = pg_import_woocommerce_listed($row);
    $options = pg_import_woocommerce_spelled(array_map('pg_import_woocommerce_options', $children), $listed);
    $variants = array();
    $order = array();

    foreach ($children as $index => $child) {
        $variants[$index] = pg_import_woocommerce_variant($child, $parent, $options[$index]);
        $order[$index] = array(count(array_keys($options[$index], '', true)), $index);
    }

    sort($order);

    $made = array();
    $notes = array();
    $taken = array();
    $skus = array();
    $count = 0;
    $opened = array(0, 0);
    $shared = array('stock' => array(), 'barcode' => array());

    foreach ($order as list($empty, $index)) {
        $variant = $variants[$index];
        $unlisted = array();
        $total = 1;

        foreach (array_keys($options[$index], '', true) as $axis) {
            $values = count($listed[mb_strtolower($axis)]['values'] ?? array());
            $total *= $values;

            if ($values === 0) {
                $unlisted[] = $axis;
            }
        }

        if (($variant['error'] === '') && $unlisted) {
            $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it names no value for {var:2}, and its product lists none.', 'vars' => array($variant['name'], implode(', ', $unlisted))));
        }

        $free = array();

        // Above the limit the combinations are not even written down.
        if (($variant['error'] === '') ? (($empty === 0) || ($total <= PG_IMPORT_VARIANTS_MAX)) : ($empty === 0)) {
            foreach (pg_import_woocommerce_combinations($options[$index], $listed) as $combination) {
                $key = $combination;
                ksort($key);
                $key = mb_strtolower(json_encode($key, JSON_UNESCAPED_UNICODE));

                if (!isset($taken[$key])) {
                    $free[$key] = $combination;
                }
            }

            if (($variant['error'] === '') && !$free) {
                $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: other variations of the product stand for the same values.', 'vars' => array($variant['name'])));
            }
        }

        if (($variant['error'] === '') && ($empty > 0) && (!$free || ($count + count($free) > PG_IMPORT_VARIANTS_MAX))) {
            $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it stands for any value of an attribute, and with all of them the product would have more than {var:2} variants.', 'vars' => array($variant['name'], PG_IMPORT_VARIANTS_MAX)));
            $free = array();
        }

        $taken += $free;

        if ($variant['error'] !== '') {
            $notes[$index] = $variant['error'];
            continue;
        }

        unset($variant['error']);
        $count += count($free);

        if ($empty === 0) {
            $variant['opened_skus'] = pg_import_woocommerce_opened_skus($variant['sku'], $variant['options']);
            $skus[mb_strtolower($variant['sku'])] = true;
            $made[$index] = array($variant);
            continue;
        }

        $opened[0]++;
        $opened[1] += count($free);

        // One count or barcode of several variants is none's own.
        if (count($free) > 1) {
            if ($variant['stock'] > 0) {
                $shared['stock'][$index] = $variant['name'] . ': ' . $children[$index]['stock'];
                $variant['stock'] = null;
                $children[$index]['stock'] = '';
            }

            if ($variant['barcode'] !== '') {
                $shared['barcode'][$index] = $variant['name'] . ': ' . $variant['barcode'];
                $variant['barcode'] = '';
            }
        }

        foreach ($free as $key => $combination) {
            $sku = pg_import_woocommerce_opened_sku($variant['sku'], array_diff_key($combination, array_filter($options[$index], 'strlen')), $skus);
            $skus[mb_strtolower($sku)] = true;
            $made[$index][] = array_merge($variant, array(
                'sku'        => $sku,
                'source_key' => mb_substr($variant['source_key'], 0, 170) . ':' . substr(md5($key), 0, 12),
                'name'       => $parent['name'] . ' - ' . implode(', ', $combination),
                'options'    => $combination,
            ));
        }
    }

    ksort($made);
    ksort($notes);

    if ($opened[0] > 0) {
        $notes[] = lang(array('string' => 'Variations for any value of an attribute: {var:1}. They became {var:2} variants, one for each value the product lists, each with its own SKU.', 'vars' => $opened));
    }

    if ($shared['stock']) {
        ksort($shared['stock']);
        $notes[] = lang(array('string' => 'One stock stood for several variants in the old shop ({var:1}): here each is counted by itself. Until you enter its count, a variant is not tracked and can be ordered without a limit.', 'vars' => array(implode('; ', $shared['stock']))));
    }

    if ($shared['barcode']) {
        ksort($shared['barcode']);
        $notes[] = lang(array('string' => 'One barcode stood for several variants in the old shop and was not kept ({var:1}): give each variant its own.', 'vars' => array(implode('; ', $shared['barcode']))));
    }

    return array(
        'variants' => $made ? array_merge(...array_values($made)) : array(),
        'rows'     => array_values(array_intersect_key($children, $made)),
        'notes'    => array_values($notes),
    );
}

/**
 * The SKUs a variation that names every value was given if an earlier file
 * left one or more of them empty: the writer finds that variant by them. None
 * for more than four attributes. Pure.
 *
 * @param string $sku
 * @param array  $options
 * @return string[]
 */
function pg_import_woocommerce_opened_skus($sku, $options)
{
    $values = array_values($options);
    $skus = array();

    for ($mask = 1; (count($values) <= 4) && ($mask < (1 << count($values))); $mask++) {
        $left = array();

        foreach ($values as $place => $value) {
            if ($mask & (1 << $place)) {
                $left[] = $value;
            }
        }

        $skus[] = pg_import_woocommerce_opened_sku($sku, $left);
    }

    return $skus;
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

    $counted = ($data['type'] === 'simple') ? array($row) : array();

    if ($data['type'] === 'variable') {
        $read = pg_import_woocommerce_variants($row, $children, $data);
        $data['notes'] = array_merge($data['notes'], $read['notes']);
        $data['variants'] = $read['variants'];
        $data['axes'] = $read['variants'] ? array_keys($read['variants'][0]['options']) : array();
        $counted = $read['rows'];

        if (!$data['variants'] && ($data['error'] === '')) {
            $data['error'] = lang('None of its variations can be imported.');
        }
    }

    foreach (array(pg_import_woocommerce_stock_note($counted), pg_import_woocommerce_sale_note($counted)) as $note) {
        if ($note !== '') {
            $data['notes'][] = $note;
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
 * @param array $parent  the parent's item data
 * @param array $options its options, '' for any value
 * @return array
 */
function pg_import_woocommerce_variant($row, $parent, $options)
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
        'options'    => $options,
        'error'      => '',
        'barcode'    => (string) ($row['gtin, upc, ean, or isbn'] ?? ''),
    ) + pg_import_woocommerce_measures($row) + pg_import_woocommerce_sale($row, $parent);

    if ($money['refused'] !== '') {
        $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: {var:2}', 'vars' => array($label, $money['refused'])));
    } elseif ($variant['price'] === null) {
        $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it has no price.', 'vars' => array($label)));
    } elseif (!$variant['options']) {
        $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it does not name a value for every attribute.', 'vars' => array($label)));
    }

    return $variant;
}
