<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Shopify reader of the content import framework (includes/fn/
 * importers.php). Shopify exports two CSV files and either may be uploaded:
 *
 * - products: the rows of one product share its Handle and stand together;
 *   the first carries the title and body, every row a variant (Option1-3
 *   values, SKU, price, stock) and/or a picture. One "Default Title" variant
 *   is a simple product, more are a variable one (its options as the variant
 *   set's attributes). Items go to the product writer (write_product.php),
 *   in the shape the WooCommerce reader gives it. The columns were renamed
 *   ("Handle" is "URL handle", "Variant Taxable" is "Charge tax"); both
 *   spellings are read.
 * - customers: one contact per row, its default address as the business
 *   address, "Accepts Email Marketing" as opt_in, "Accepts SMS Marketing" as
 *   sms_opt_in for the Phone column's number, tags as contact groups
 *   (write_contact.php).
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
 * The mapping rows: the product group categories go under and the folder
 * pictures are stored in (products), as the WooCommerce reader asks.
 *
 * @return array
 */
function pg_import_shopify_mapping()
{
    return array(
        'product_group' => pg_import_product_group_row(),
        'file_folder'   => pg_import_folder_row('pictures'),
    );
}

/**
 * Which file this is from its header (lower case): products, customers or
 * ''. Pure.
 *
 * @param string[] $header
 * @return string
 */
function pg_import_shopify_file_kind($header)
{
    if (in_array('handle', $header, true)) {
        return 'products';
    }

    if (in_array('email', $header, true) && (in_array('first name', $header, true) || in_array('customer id', $header, true))) {
        return 'customers';
    }

    return '';
}

/**
 * The products headings (lower case) by the names this reader reads, the
 * ones Shopify wrote before it renamed them. A heading that was not renamed
 * stays. Pure.
 *
 * @param string[] $header
 * @return string[]
 */
function pg_import_shopify_columns($header)
{
    if (!in_array('url handle', $header, true)) {
        return str_replace('variant barcodes', 'variant barcode', $header);
    }

    $names = array(
        'url handle' => 'handle', 'description' => 'body (html)', 'published on online store' => 'published',
        'sku' => 'variant sku', 'barcode' => 'variant barcode', 'barcodes' => 'variant barcode', 'variant barcodes' => 'variant barcode',
        'price' => 'variant price', 'compare-at price' => 'variant compare at price',
        'charge tax' => 'variant taxable', 'tax code' => 'variant tax code',
        'inventory tracker' => 'variant inventory tracker', 'inventory quantity' => 'variant inventory qty',
        'continue selling when out of stock' => 'variant inventory policy',
        'weight value (grams)' => 'variant grams', 'requires shipping' => 'variant requires shipping',
        'fulfillment service' => 'variant fulfillment service',
        'product image url' => 'image src', 'variant image url' => 'variant image',
    );

    return array_map(function ($name) use ($names) {
        return $names[$name] ?? $name;
    }, $header);
}

/**
 * @param string $file
 * @return array the cursor
 */
function pg_import_shopify_open($file)
{
    $cursor = array('file' => (string) $file, 'offset' => -1, 'separator' => ',', 'header' => array(), 'line' => 1, 'kind' => '');
    $handle = @fopen($file, 'rb');

    if (!$handle) {
        return $cursor;
    }

    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    $cursor['separator'] = pg_csv_read_separator($handle);
    $cursor['header'] = array_map(function ($cell) {
        return mb_strtolower(trim((string) $cell));
    }, (array) fgetcsv($handle, 0, $cursor['separator'], '"', '\\'));
    $cursor['header'] = pg_import_shopify_columns($cursor['header']);
    $cursor['kind'] = pg_import_shopify_file_kind($cursor['header']);
    $cursor['offset'] = ($cursor['kind'] !== '') ? (int) ftell($handle) : -1;

    fclose($handle);

    return $cursor;
}

/**
 * The next item: a product with all the rows of its handle, or a contact.
 * Null at the end.
 *
 * @param array $cursor
 * @return array|null
 */
function pg_import_shopify_next(&$cursor)
{
    if ((int) $cursor['offset'] < 0) {
        return null;
    }

    $handle = @fopen($cursor['file'], 'rb');

    if (!$handle) {
        return null;
    }

    fseek($handle, (int) $cursor['offset']);
    $rows = array();
    $line = (int) $cursor['line'];

    while (true) {
        $at = (int) ftell($handle);
        $cells = pg_import_csv_cells($handle, $cursor['separator']);

        if ($cells === false) {
            $cursor['offset'] = -1;
            break;
        }

        if (trim(implode('', $cells)) === '') {
            $cursor['line'] += pg_csv_row_lines($cells);
            $cursor['offset'] = (int) ftell($handle);
            continue;
        }

        $row = pg_import_shopify_row($cursor['header'], $cells);

        // A product ends where the next handle starts; that row is read again
        // by the next call.
        if (($cursor['kind'] === 'products') && $rows && ($row['handle'] !== $rows[0]['handle'])) {
            $cursor['offset'] = $at;
            break;
        }

        $cursor['line'] += pg_csv_row_lines($cells);
        $cursor['offset'] = (int) ftell($handle);
        $line = (int) $cursor['line'];
        $rows[] = $row;

        if ($cursor['kind'] === 'customers') {
            break;
        }
    }

    fclose($handle);

    if (!$rows) {
        return null;
    }

    return ($cursor['kind'] === 'products') ? pg_import_shopify_product($rows) : pg_import_shopify_customer($rows[0], $line);
}

/**
 * The dry run's line of an item.
 *
 * @param array $item
 * @return array{title:string,detail:string}
 */
function pg_import_shopify_plan($item)
{
    $data = (array) ($item['data'] ?? array());

    if (($item['kind'] ?? '') === 'contact') {
        $parts = array((string) ($data['email_address'] ?? ''), !empty($data['tax_exempt']) ? lang('Tax exempt') : '');

        $title = (string) ($item['title'] ?? '');

        return array('title' => ($title !== '') ? $title : (string) ($data['mobile_phone'] ?? ''), 'detail' => implode(' · ', array_filter($parts, 'strlen')));
    }

    $detail = (($data['type'] ?? '') === 'variable')
        ? lang(array('string' => 'Variant set with {var:1} variants', 'vars' => array(count((array) $data['variants']))))
        : (string) ($data['sku'] ?? '');

    return array('title' => (string) ($item['title'] ?? ''), 'detail' => $detail);
}

// ---- Rows ------------------------------------------------------------------

/**
 * A row as column => trimmed cell, every header column present. Pure.
 *
 * @param string[] $header
 * @param array    $cells
 * @return array<string,string>
 */
function pg_import_shopify_row($header, $cells)
{
    $row = array();

    foreach ($header as $index => $name) {
        if ($name !== '') {
            $row[$name] = trim((string) ($cells[$index] ?? ''));
        }
    }

    return $row + array('handle' => '');
}

/**
 * A yes/true cell; a spreadsheet program saves TRUE as its own language's
 * word (WAHR, DOĞRU). Pure.
 *
 * @param string $cell
 * @return bool
 */
function pg_import_shopify_yes($cell)
{
    return pg_opt_in_answer($cell, true) === true;
}

/**
 * A yes/no column of a row: null when the file has no such column, what
 * Shopify takes an empty (or unreadable) cell for when it says nothing. Pure.
 *
 * @param array     $row
 * @param string    $column
 * @param bool|null $empty
 * @return bool|null
 */
function pg_import_shopify_flag($row, $column, $empty)
{
    if (!array_key_exists($column, $row)) {
        return null;
    }

    if (pg_opt_in_answer($row[$column], true) === false) {
        return false;
    }

    return pg_import_shopify_yes($row[$column]) ? true : $empty;
}

/**
 * What a variant row says of tax, shipping and selling past its stock. An
 * empty cell is a yes for tax and shipping, as Shopify reads it, but on a
 * gift card, which starts untaxed and unshipped here, it says nothing. Pure.
 *
 * @param array $row
 * @param bool  $gift_card
 * @return array{taxable:bool|null,shippable:bool|null,backorder:bool|null,tax_class:string}
 */
function pg_import_shopify_sale($row, $gift_card)
{
    return array(
        'taxable'   => pg_import_shopify_flag($row, 'variant taxable', $gift_card ? null : true),
        'shippable' => pg_import_shopify_flag($row, 'variant requires shipping', $gift_card ? null : true),
        'backorder' => array_key_exists('variant inventory policy', $row) ? (mb_strtolower($row['variant inventory policy']) === 'continue') : null,
        'tax_class' => (string) ($row['variant tax code'] ?? ''),
    );
}

/**
 * The first barcode of a cell: "gtin:00012345678905; INTERNAL-1" holds
 * several, each with its type in front when it has one, and a backslash
 * before a ";" or ":" that belongs to the code. Pure.
 *
 * @param string $cell
 * @return string
 */
function pg_import_shopify_barcode($cell)
{
    $first = preg_split('/(?<!\\\\);/', (string) $cell)[0];
    $first = preg_replace('/^\s*[a-z]+\s*(?<!\\\\):/i', '', $first);

    return trim(preg_replace('/\\\\(.)/', '$1', ltrim($first, " '")));
}

/**
 * The price and compare-at price of a row in minor units: the compare-at
 * price only when above the price. 'refused' names a cell that is not an
 * amount. Pure but for the price reader's file.
 *
 * @param array $row
 * @return array{price:int|null,compare_at:int|null,refused:string}
 */
function pg_import_shopify_money($row)
{
    if (!function_exists('pg_pb_price_figure')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    $money = array('price' => null, 'compare_at' => null, 'refused' => '');

    foreach (array('price' => 'variant price', 'compare_at' => 'variant compare at price') as $key => $column) {
        $cell = (string) ($row[$column] ?? '');

        if ($cell === '') {
            continue;
        }

        $money[$key] = pg_products_import_price_cents($cell);

        if ($money[$key] === null) {
            $money['refused'] = lang(array('string' => 'The price {var:1} is not an amount.', 'vars' => array($cell)));

            return $money;
        }
    }

    if (($money['compare_at'] !== null) && (($money['price'] === null) || ($money['compare_at'] <= $money['price']))) {
        $money['compare_at'] = null;
    }

    return $money;
}

/**
 * The stock of a variant row: a count when Shopify tracks it, null when it
 * does not or the file carries no count (a shop with more than one location
 * exports no Variant Inventory Qty column). Orders taken past zero make it
 * 0. Pure.
 *
 * @param array $row
 * @return int|null
 */
function pg_import_shopify_stock($row)
{
    if (((string) ($row['variant inventory tracker'] ?? '') === '') || !array_key_exists('variant inventory qty', $row)) {
        return null;
    }

    return (int) pg_import_stock_count($row['variant inventory qty'] ?? '');
}

/**
 * The weight of a variant in pounds, the unit products.weight holds:
 * Shopify keeps grams whatever unit the shop shows (Variant Weight Unit).
 * Pure.
 *
 * @param array $row
 * @return string
 */
function pg_import_shopify_weight($row)
{
    $grams = trim((string) ($row['variant grams'] ?? ''));

    // A spreadsheet program saves 1200.5 as "1200,5" or "1,200.5". A lone dot
    // stays a decimal one: Shopify writes a pound as 453.592.
    if (preg_match('/^[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/D', $grams)) {
        $grams = str_replace(',', '', $grams);
    } elseif (preg_match('/^(\d+|[1-9]\d{0,2}(\.\d{3})+),\d+$/D', $grams)) {
        $grams = str_replace(array('.', ','), array('', '.'), $grams);
    }

    return pg_import_measure($grams, 'g', 'weight');
}

/**
 * The product item of one handle's rows. Pure but for the price reader.
 *
 * @param array[] $rows
 * @return array
 */
function pg_import_shopify_product($rows)
{
    $first = $rows[0];
    $handle = $first['handle'];
    $title = ($first['title'] ?? '') !== '' ? $first['title'] : $handle;
    $status = mb_strtolower((string) ($first['status'] ?? ''));

    $gift_card = pg_import_shopify_yes($first['gift card'] ?? '') || (($first['variant fulfillment service'] ?? '') === 'gift_card');
    $axes = array();

    for ($number = 1; $number <= 3; $number++) {
        $axis = (string) ($first['option' . $number . ' name'] ?? '');

        if ($axis !== '') {
            $axes[$number] = $axis;
        }
    }

    $images = array();
    $variants = array();
    $uncounted = false;

    foreach ($rows as $index => $row) {
        if ((string) ($row['image src'] ?? '') !== '') {
            $images[(int) ($row['image position'] ?? 0) * 1000 + $index] = $row['image src'];
        }

        // A row with neither a price nor a SKU carries only a picture.
        if (((string) ($row['variant price'] ?? '') === '') && ((string) ($row['variant sku'] ?? '') === '')) {
            continue;
        }

        $options = array();

        foreach ($axes as $number => $axis) {
            $options[$axis] = (string) ($row['option' . $number . ' value'] ?? '');
        }

        $label = implode(' / ', array_filter($options, 'strlen'));
        $money = pg_import_shopify_money($row);
        $variant = array(
            'source_key' => 'shopify:variant:' . $handle . ':' . (($row['variant sku'] ?? '') !== '' ? mb_strtolower($row['variant sku']) : $index),
            'sku'        => ($row['variant sku'] ?? '') !== '' ? $row['variant sku'] : $handle . '-' . ($index + 1),
            'name'       => ($label !== '') ? $title . ' - ' . $label : $title,
            'enabled'    => true,
            'price'      => $money['price'],
            'compare_at' => $money['compare_at'],
            'stock'      => pg_import_shopify_stock($row),
            'weight'     => pg_import_shopify_weight($row),
            'barcode'    => pg_import_shopify_barcode($row['variant barcode'] ?? ''),
            'images'     => (($row['variant image'] ?? '') !== '') ? array($row['variant image']) : array(),
            'options'    => $options,
            'error'      => '',
        ) + pg_import_shopify_sale($row, $gift_card);

        // Shopify writes no count for a shop with more than one location.
        if (((string) ($row['variant inventory tracker'] ?? '') !== '') && ($variant['stock'] === null)) {
            $uncounted = true;
        }

        if ($money['refused'] !== '') {
            $variant['error'] = $money['refused'];
        } elseif ($money['price'] === null) {
            $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it has no price.', 'vars' => array($label)));
        } elseif (count(array_filter($options, 'strlen')) < count($axes)) {
            $variant['error'] = lang(array('string' => 'Variation {var:1} is left out: it does not name a value for every attribute.', 'vars' => array($label)));
        }

        $variants[] = $variant;
    }

    ksort($images);

    $simple = (count($variants) === 1) && (array_values($axes) === array('Title'));
    $base = $variants ? $variants[0] : array('sku' => $handle, 'price' => null, 'compare_at' => null, 'stock' => null, 'weight' => '', 'error' => lang('The product has no variant row.'));

    $data = array(
        'type'        => $simple ? 'simple' : 'variable',
        'source_type' => $simple ? 'simple' : 'variable',
        'sku'         => $base['sku'],
        'name'        => $title,
        'enabled'     => (pg_import_shopify_flag($first, 'published', true) !== false) && in_array($status, array('', 'active'), true),
        'description' => (string) ($first['body (html)'] ?? ''),
        'details'     => '',
        'keywords'    => implode(', ', array_filter(array_map('trim', explode(',', (string) ($first['tags'] ?? ''))), 'strlen')),
        'categories'  => (($first['type'] ?? '') !== '') ? array(array($first['type'])) : array(),
        'images'      => array_values(array_unique($images)),
        'price'       => $base['price'],
        'compare_at'  => $base['compare_at'],
        'stock'       => $base['stock'],
        'weight'      => $base['weight'],
        'barcode'     => (string) ($base['barcode'] ?? ''),
        'brand'       => (string) ($first['vendor'] ?? ''),
        'title'       => (string) ($first['seo title'] ?? ''),
        'meta_description' => (string) ($first['seo description'] ?? ''),
        'gift_card'   => $gift_card,
        'axes'        => array(),
        'variants'    => array(),
        'notes'       => $uncounted ? array(lang('The file carries no stock count for it, as the old shop has more than one location: its stock is not tracked until you enter it.')) : array(),
        'error'       => '',
    ) + array_intersect_key($base, array_flip(array('taxable', 'shippable', 'backorder', 'tax_class')));

    if ($simple || !$variants) {
        $data['error'] = $base['error'];
    } else {
        foreach ($variants as $variant) {
            if ($variant['error'] !== '') {
                $data['notes'][] = $variant['error'];
                continue;
            }

            unset($variant['error']);
            $data['variants'][] = $variant;
        }

        $data['axes'] = array_values($axes);

        if (!$data['variants']) {
            $data['error'] = lang('None of its variations can be imported.');
        }
    }

    return array('kind' => 'product', 'source_key' => 'shopify:product:' . mb_strtolower($handle), 'title' => $title, 'data' => $data);
}

/**
 * The contact item of a customers row. The customer id, and a phone number
 * where a spreadsheet would read a sum, carries a leading apostrophe that
 * keeps it as text. Pure.
 *
 * @param array $row
 * @param int   $line
 * @return array
 */
function pg_import_shopify_customer($row, $line)
{
    if (!function_exists('pg_import_contact_unsubscribed')) {
        require_once(__DIR__ . '/write_contact.php');
    }

    $id = ltrim((string) ($row['customer id'] ?? ''), "'");
    $email = mb_strtolower((string) ($row['email'] ?? ''));
    $cell = function ($new, $old) use ($row) {
        return (string) (($row[$new] ?? '') !== '' ? $row[$new] : ($row[$old] ?? ''));
    };

    $key = ($id !== '') ? 'shopify:customer:' . $id : (($email !== '') ? 'shopify:email:' . $email : 'shopify:line:' . $line);
    $name = trim(($row['first name'] ?? '') . ' ' . ($row['last name'] ?? ''));

    return array(
        'kind'       => 'contact',
        'source_key' => $key,
        'title'      => ($name !== '') ? $name : (($email !== '') ? $email : $cell('default address company', 'company')),
        'data'       => array(
            'first_name'         => (string) ($row['first name'] ?? ''),
            'last_name'          => (string) ($row['last name'] ?? ''),
            'email_address'      => $email,
            'company'            => $cell('default address company', 'company'),
            'business_address_1' => $cell('default address address1', 'address1'),
            'business_address_2' => $cell('default address address2', 'address2'),
            'business_city'      => $cell('default address city', 'city'),
            'business_state'     => $cell('default address province code', 'province code'),
            'business_country'   => $cell('default address country code', 'country code'),
            'business_zip_code'  => ltrim($cell('default address zip', 'zip'), "'"),
            'business_phone'     => ltrim($cell('default address phone', 'phone'), "'"),
            'mobile_phone'       => ltrim((string) ($row['phone'] ?? ''), "'"),
            'description'        => (string) ($row['note'] ?? ''),
            // Both spellings: "Accepts Email Marketing" (2023 on) and the
            // older "Accepts Marketing"; null in a file with neither.
            'opt_in'             => (isset($row['accepts email marketing']) || isset($row['accepts marketing']))
                ? pg_import_shopify_yes($cell('accepts email marketing', 'accepts marketing')) : null,
            'opt_out'            => pg_import_contact_unsubscribed($cell('accepts email marketing', 'accepts marketing')),
            // Null for an empty cell, another word or a file without it.
            'sms_opt_in'         => pg_opt_in_answer($row['accepts sms marketing'] ?? ''),
            // Named in the report; nobody is made exempt by the import. The
            // words a spreadsheet saves TRUE as are read too.
            'tax_exempt'         => pg_opt_in_answer($row['tax exempt'] ?? '', true) === true,
            'tags'               => array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($row['tags'] ?? ''))), 'strlen'))),
        ),
    );
}
