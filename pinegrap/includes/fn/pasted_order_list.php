<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads an order pasted as a list, one line for each product with its code
 * and its quantity. A tab or a semicolon parts the two for certain. A comma
 * and a blank may be part of the code, so such a line has several readings
 * and the products decide which one is meant; a line two readings fit alike
 * is refused, never guessed.
 *
 * pg_pasted_list_read() is the one reader: the door that asks it says which
 * products it may find and holds them against its own rules afterwards.
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most lines, bytes and characters a line that are read at a time.
define('PG_PASTED_LIST_LINES', 500);
define('PG_PASTED_LIST_BYTES', 100000);
define('PG_PASTED_LIST_WIDTH', 250);

/**
 * A pasted text with one kind of line end and one kind of blank, without
 * invisible marks. Tabs stay. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_pasted_list_clean($text)
{
    $text = is_string($text) ? $text : '';

    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    return trim((string) preg_replace(
        array('/\r\n?|[\x{0B}\x{0C}\x{85}\x{2028}\x{2029}]/u', '/\p{Cf}+/u', '/\p{Zs}/u'),
        array("\n", '', ' '),
        $text
    ), "\n ");
}

/**
 * How one line may be read. Pure.
 *
 * @param string $line of pg_pasted_list_clean()
 * @return array list of code, quantity (as typed, '' when left out) and weak:
 *               true for a reading that counts only when no other one fits
 */
function pg_pasted_list_readings($line)
{
    $line = ltrim($line, "\t ");

    if (mb_strlen($line, 'UTF-8') > PG_PASTED_LIST_WIDTH) {
        return array();
    }

    $cell = function ($text) {
        $text = trim($text);

        // A sheet puts quotes around a cell that holds one.
        return preg_match('/^"(.*)"$/s', $text, $inside) ? trim(str_replace('""', '"', $inside[1])) : $text;
    };
    $number = '/^[+\-]?\d[\d.,]*$/D';

    foreach (array("\t", ';') as $mark) {
        $cells = array_map($cell, explode($mark, $line));
        $code = array_shift($cells);
        $filled = array_values(array_filter($cells, 'strlen'));

        // "AB-1200 3;" ends in a semicolon that parts nothing.
        if (!$cells || (!$filled && ($mark === ';'))) {
            continue;
        }

        $quantity = $filled ? end($filled) : '';

        // The last column is the quantity; an empty one is a quantity left
        // out, unless the cell before it is a number.
        if ((end($cells) === '') && !preg_match($number, $quantity)) {
            $quantity = '';
        }

        return ($code === '') ? array() : array(array('code' => $code, 'quantity' => $quantity, 'weak' => false));
    }

    $line = rtrim($line, ' ,;');
    $found = array();
    $add = function ($code, $quantity, $weak) use (&$found, $cell) {
        $code = $cell(rtrim($code, ' ,'));

        if (($code !== '') && !isset($found[$code . "\t" . $quantity])) {
            $found[$code . "\t" . $quantity] = array('code' => $code, 'quantity' => $quantity, 'weak' => $weak);
        }
    };

    $add($line, '', false);

    // Each blank or comma with nothing but one number after it.
    for ($at = strlen($line) - 1; ($at > 0) && (count($found) < 8); $at--) {
        if (($line[$at] !== ' ') && ($line[$at] !== ',')) {
            continue;
        }

        $tail = ltrim(substr($line, $at + 1));

        if (preg_match($number, $tail)) {
            $add(substr($line, 0, $at), $tail, false);
        } elseif (strpos($tail, ' ') !== false) {
            break;
        }
    }

    // Code, name and quantity parted by commas, or a code and a text. "2,5"
    // at the end is one number.
    if (preg_match('/^([^,]+),(.*?)([^,]*|(?<=,)\s*\d+,\d+)$/sD', $line, $parts)) {
        $tail = trim($parts[3]);

        if (preg_match('/\p{L}/u', $parts[2]) || !preg_match($number, $tail)) {
            $add($parts[1], $tail, true);
        }
    }

    return array_values($found);
}

/**
 * A code as two spellings of it are compared: as written, and without its
 * signs ('' when it is no such code), both as the product search folds them
 * (pg_list_search_fold(), pg_list_search_code()). Pure.
 *
 * @param string $code
 * @return string[] written, bare
 */
function pg_pasted_list_keys($code)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/isbn.php');
    $bare = pg_list_search_bare(pg_list_search_code($code));

    return array(
        'written' => pg_list_search_fold(pg_list_search_bare(trim((string) $code))),
        // A ten-digit ISBN is the 978 number of the same book.
        'bare' => ((strlen($bare) === 10) && (pg_isbn_twin($bare) !== '')) ? pg_isbn_twin($bare) : $bare,
    );
}

/**
 * The condition of the products any of the codes names as a whole, by ID /
 * SKU, MPN and GTIN: pg_product_search_whole_sql() for a list, in one query.
 *
 * @param string[]    $codes
 * @param string|null $charset  null asks pg_list_search_connection_charset()
 * @param bool        $barcodes by the product's barcodes too: for staff, as
 *                              they are the shop's own
 * @return string '(…)'
 */
function pg_pasted_list_codes_sql(array $codes, $charset = null, $barcodes = false)
{
    $charset = ($charset === null) ? pg_list_search_connection_charset() : (string) $charset;
    $written = $bare = $long = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/isbn.php');

    foreach ($codes as $code) {
        $written["'" . e($code) . "'"] = true;
        $key = pg_list_search_code($code);

        if ($key !== '') {
            $bare["'" . e($key) . "'"] = true;

            if (pg_isbn_twin($key) !== '') {
                $bare["'" . pg_isbn_twin($key) . "'"] = true;
            }
        }

        // A UPC is the EAN with a 0 in front.
        if (preg_match('/^[0-9]{12,14}$/D', $key)) {
            $long["'" . str_pad($key, 14, '0', STR_PAD_LEFT) . "'"] = true;
        }
    }

    $parts = array();

    foreach ($written ? array_merge(array('products.name', 'products.mpn', 'products.gtin'), $barcodes ? array('product_barcodes.barcode') : array()) : array() as $column) {
        $stored = pg_list_search_code_sql($column, $charset);
        $same = array($column . ' IN (' . implode(', ', array_keys($written)) . ')');

        if ($bare) {
            $same[] = $stored . ' IN (' . implode(', ', array_keys($bare)) . ')';
        }

        if ($long && (($column === 'products.gtin') || ($column === 'product_barcodes.barcode'))) {
            $same[] = '((CHAR_LENGTH(' . $stored . ') BETWEEN 11 AND 14) AND (LPAD(' . $stored . ", 14, '0') IN (" . implode(', ', array_keys($long)) . ')))';
        }

        $parts[] = ($column === 'product_barcodes.barcode')
            ? 'products.id IN (SELECT product_barcodes.product_id FROM product_barcodes WHERE ' . implode(' OR ', $same) . ')'
            : implode(' OR ', $same);
    }

    return $parts ? '(' . implode(' OR ', $parts) . ')' : '(1 = 0)';
}

/**
 * Which products each code names. A code that is written the same way comes
 * before one that differs in its signs. Pure.
 *
 * @param string[] $codes
 * @param array    $products product id => row with name, mpn, gtin and, where
 *                           the door reads them, barcodes (a list)
 * @return array code => array(ids, written: whether they are written so)
 */
function pg_pasted_list_match(array $codes, array $products)
{
    $by = array('written' => array(), 'bare' => array());
    $long = function ($key) {
        return preg_match('/^[0-9]{12,14}$/D', $key) ? '#' . str_pad($key, 14, '0', STR_PAD_LEFT) : '';
    };

    foreach ($products as $id => $product) {
        $numbers = array_merge(array($product['gtin'] ?? ''), $product['barcodes'] ?? array());

        foreach (array_merge(array($product['name'] ?? '', $product['mpn'] ?? ''), $numbers) as $at => $own) {
            $keys = pg_pasted_list_keys($own);

            // Eleven digits are a UPC that lost its zero.
            if (($at > 1) && (strlen($keys['bare']) > 10)) {
                $by['bare'][$long(str_pad($keys['bare'], 12, '0', STR_PAD_LEFT))][$id] = $id;
            }

            foreach ($keys as $kind => $key) {
                $by[$kind]['=' . $key][$id] = $id;
            }
        }
    }

    $found = array();

    foreach ($codes as $code) {
        $keys = pg_pasted_list_keys($code);
        $ids = ($keys['written'] !== '') ? ($by['written']['=' . $keys['written']] ?? array()) : array();
        $written = (bool) $ids;

        if (!$ids && ($keys['bare'] !== '')) {
            $ids = ($by['bare']['=' . $keys['bare']] ?? array())
                + (($long($keys['bare']) !== '') ? ($by['bare'][$long($keys['bare'])] ?? array()) : array());
        }

        $found[$code] = array('ids' => array_values($ids), 'written' => $written);
    }

    return $found;
}

/**
 * What a line stands for once the products are known. Pure.
 *
 * "AB-12 2" is two of AB-12 also where the shop has an AB-122, which it is
 * only with its signs dropped. A code without a digit is no such proof: with
 * an AB and an AB-1200, "AB 1200" stays open.
 *
 * @param array      $readings   pg_pasted_list_readings()
 * @param array      $matches    pg_pasted_list_match()
 * @param array|null $separators pg_number_separators(), null for the site's
 * @return array state (found, unknown, several, ways or quantity), product,
 *               quantity, ids (several), ways (list of code, quantity)
 */
function pg_pasted_list_line(array $readings, array $matches, $separators = null)
{
    $line = array('state' => 'unknown', 'product' => 0, 'quantity' => 0, 'ids' => array(), 'ways' => array());
    $fits = array();

    foreach (array(false, true) as $weak) {
        foreach ($fits ? array() : $readings as $reading) {
            if (($reading['weak'] === $weak) && !empty($matches[$reading['code']]['ids'])) {
                $fits[] = $reading;
            }
        }
    }

    if (!$fits) {
        return $line;
    }

    $sure = array_values(array_filter($fits, function ($reading) use ($matches) {
        return $matches[$reading['code']]['written'] && preg_match('/\d/', $reading['code']);
    }));

    if (count($sure) === 1) {
        $fits = $sure;
    }

    if (count($fits) > 1) {
        return array('state' => 'ways', 'ways' => $fits) + $line;
    }

    $ids = $matches[$fits[0]['code']]['ids'];

    if (count($ids) > 1) {
        return array('state' => 'several', 'ids' => $ids) + $line;
    }

    $quantity = ($fits[0]['quantity'] === '') ? 1 : (int) pg_cart_posted_quantity($fits[0]['quantity'], $separators);

    return array('state' => ($quantity > 0) ? 'found' : 'quantity', 'product' => (int) $ids[0], 'quantity' => $quantity) + $line;
}

/**
 * Reads a pasted list. The products are asked for once, for the whole list.
 *
 * @param string     $text       pg_pasted_list_clean()
 * @param callable   $find       codes => rows by product id (name, mpn, gtin,
 *                               short_description and the door's own columns):
 *                               only the products the door may name
 * @param array|null $separators pg_number_separators(), null for the site's
 * @return array problem ('' or why nothing was read, plain text),
 *               lines (list of text and pg_pasted_list_line(); state heading
 *               for a first line of column names),
 *               items (product id => quantity, a repeated product added up),
 *               products ($find's rows)
 */
function pg_pasted_list_read($text, $find, $separators = null)
{
    $read = array('problem' => '', 'lines' => array(), 'items' => array(), 'products' => array());
    $texts = array_values(array_filter(explode("\n", $text), function ($line) {
        return trim($line) !== '';
    }));

    if (count($texts) > PG_PASTED_LIST_LINES) {
        $read['problem'] = lang(array('string' => 'A list can hold at most {var:1} lines; this one has {var:2}.', 'vars' => array(PG_PASTED_LIST_LINES, count($texts))));
    } elseif (strlen($text) > PG_PASTED_LIST_BYTES) {
        $read['problem'] = lang('This list is too long to be read.');
    } elseif (!$texts) {
        $read['problem'] = lang('Write at least one code.');
    }

    if ($read['problem'] !== '') {
        return $read;
    }

    $readings = array_map('pg_pasted_list_readings', $texts);
    // Kept as values: a code of digits would become a number as a key.
    $codes = array_values(array_unique(array_column(array_merge(array(), ...$readings), 'code')));
    $read['products'] = $codes ? call_user_func($find, $codes) : array();
    $matches = pg_pasted_list_match($codes, $read['products']);

    foreach ($texts as $at => $line_text) {
        $line = array('text' => $line_text) + pg_pasted_list_line($readings[$at], $matches, $separators);

        if (($at === 0) && (count($texts) > 1) && ($line['state'] === 'unknown') && preg_match('/^\D+$/D', $line_text) && preg_match('/\S[\t;, ]+\S/', $line_text)) {
            $line['state'] = 'heading';
        } elseif ($line['state'] === 'found') {
            $read['items'][$line['product']] = ($read['items'][$line['product']] ?? 0) + $line['quantity'];
        }

        $read['lines'][] = $line;
    }

    // Lines that add up to more than one box takes.
    foreach ($read['lines'] as $at => $line) {
        if (($line['state'] === 'found') && ($read['items'][$line['product']] > 999999999)) {
            $read['lines'][$at]['state'] = 'quantity';
        }
    }

    $read['items'] = array_filter($read['items'], function ($quantity) {
        return $quantity <= 999999999;
    });

    return $read;
}

/**
 * A read list parted into what may go in and what stays, once the door has
 * held the products against its rules. Pure.
 *
 * @param array $read    pg_pasted_list_read()
 * @param array $refused product id => why the door does not take it
 * @return array items (product id => quantity that may go in), typed (product
 *               id => its lines), left (lines that may not: text, product,
 *               reason), heading ('' or the line left out as one)
 */
function pg_pasted_list_parted(array $read, array $refused)
{
    $state = array('items' => array_diff_key($read['items'], $refused), 'typed' => array(), 'left' => array(), 'heading' => '');

    foreach ($read['lines'] as $line) {
        $reason = pg_pasted_list_line_text($line, $read['products']);

        if ($line['state'] === 'heading') {
            $state['heading'] = trim($line['text']);
        } elseif (($reason !== '') || isset($refused[$line['product']])) {
            $state['left'][] = array('text' => $line['text'], 'product' => ($reason === '') ? $line['product'] : 0, 'reason' => ($reason !== '') ? $reason : $refused[$line['product']]);
        } else {
            $state['typed'][$line['product']][] = $line['text'];
        }
    }

    return $state;
}

/**
 * The lines that were not taken, as they were typed. Pure.
 *
 * @param array $state   pg_pasted_list_parted()
 * @param array $refused product id => why, of its items that were refused
 *                       as they were added
 * @return string
 */
function pg_pasted_list_rest(array $state, array $refused)
{
    $rest = array_column($state['left'], 'text');

    foreach (array_keys($refused) as $id) {
        $rest = array_merge($rest, $state['typed'][$id]);
    }

    return implode("\n", $rest);
}

/**
 * Why a line was not taken, '' for one that was. Plain text. Pure.
 *
 * @param array $line     of pg_pasted_list_read()
 * @param array $products its products
 * @return string
 */
function pg_pasted_list_line_text(array $line, array $products)
{
    switch ($line['state']) {
        case 'unknown':
            return lang('No product with this code was found.');

        case 'several':
            return lang(array('string' => 'More than one product has this code: {var:1}. Add the one you mean by itself.', 'vars' => array(implode(', ', array_map(function ($id) use ($products) {
                return pg_product_pair_name($products[$id]['name'], pg_tr_data_text((string) $products[$id]['short_description']));
            }, array_slice($line['ids'], 0, 5))))));

        case 'ways':
            return lang(array('string' => 'This line can be read in more than one way: {var:1}. Put a semicolon between the code and the quantity.', 'vars' => array(implode(', ', array_map(function ($way) {
                return $way['code'] . ' × ' . (($way['quantity'] === '') ? '1' : $way['quantity']);
            }, $line['ways'])))));

        case 'quantity':
            return lang('Please enter a valid quantity.');

        case 'heading':
            return lang('Read as the heading of the columns and left out.');
    }

    return '';
}
