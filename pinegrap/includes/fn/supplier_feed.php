<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Supplier feeds: reading a supplier's XML, CSV or JSON product list that was
 * pulled to a local file, proposing which of its fields is which, and working
 * out a selling price from a buy price. Tables (2026.11.0, 11.0.255):
 * supplier_feeds (one feed, its mapping and rules as JSON, the running pull's
 * cursor in state), supplier_feed_items (one row per feed and supplier record)
 * and supplier_feed_runs (one row per pull).
 *
 * Readers: pg_supplier_feed_read() returns up to $limit records as flat
 * arrays (key => text) and a cursor to go on from, null once the file ends,
 * so a large feed is read over several job ticks. Keys: an XML or JSON record
 * is flattened with "/" between levels ("Kategori/Ad"), an XML attribute as
 * "@name", a repeated element or list item as "key", "key[2]", "key[3]"; a
 * CSV record is keyed by its headings.
 * - XML: XMLReader, record path of element names from the root
 *   ("Root/Urunler/Urun"); the cursor is the count of records read, skipped
 *   without expanding on the next tick. Never resolves entities or the
 *   network (LIBXML_NONET, no LIBXML_NOENT).
 * - CSV: pg_csv_open() and pg_csv_read_separator(); the cursor keeps the
 *   byte offset, the separator and the headings. A file that is not UTF-8
 *   is made UTF-8 first (pg_supplier_feed_text_ready()).
 * - JSON: decoded whole on each call (PG_SUPPLIER_FEED_JSON_MAX_BYTES at
 *   most); record path of keys joined with "/", '' for a top-level list; the
 *   cursor is the index of the next record.
 *
 * Prices are integer minor units, rounded with round(), never cut by (int).
 * The price rule (pg_supplier_feed_price()) is pure: buy price net of VAT
 * × (1 + margin %) + fixed amount (in the feed's currency), times the rate to
 * the home currency, rounded (none, whole, ending in ,90 or ,99), never
 * under the floor: buy price × (1 + floor margin %) at the same rate. Where
 * the shop's prices hold their tax, it is put in before the rounding. In a
 * shop whose currency has no smaller unit every price is a whole amount.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A JSON feed is decoded whole; a larger file is refused as too large.
define('PG_SUPPLIER_FEED_JSON_MAX_BYTES', 67108864);

// Elements the XML record path search reads before it decides.
define('PG_SUPPLIER_FEED_PATH_SCAN_ELEMENTS', 20000);

/**
 * The format told from the first bytes of a feed: 'xml', 'json' or 'csv';
 * '' when there is nothing but a BOM and white space.
 *
 * @param string $head the first bytes of the file
 * @return string
 */
function pg_supplier_feed_format_detect($head)
{
    $head = (string) $head;

    if (substr($head, 0, 3) === "\xEF\xBB\xBF") {
        $head = substr($head, 3);
    }

    $head = ltrim($head);

    if ($head === '') {
        return '';
    }

    $first = $head[0];

    if ($first === '<') {
        return 'xml';
    }

    if (($first === '[') || ($first === '{')) {
        return 'json';
    }

    return 'csv';
}

/**
 * The format of a feed file from its first 4 KB; '' when it cannot be read.
 *
 * @param string $file
 * @return string
 */
function pg_supplier_feed_format_detect_file($file)
{
    $handle = @fopen((string) $file, 'rb');

    if (!$handle) {
        return '';
    }

    $head = (string) fread($handle, 4096);
    fclose($handle);

    return pg_supplier_feed_format_detect($head);
}

/**
 * Finds where the records sit in an XML or JSON feed.
 * XML: the shallowest element that holds other elements and occurs more than
 * once; when none repeats, the one seen most. JSON: the list holding the most
 * objects, the shallower on a tie. '' for CSV or a top-level JSON list, null
 * when nothing is found.
 *
 * @param string $file
 * @param string $format 'xml', 'json' or 'csv'
 * @return string|null
 */
function pg_supplier_feed_record_path($file, $format)
{
    $paths = pg_supplier_feed_record_paths($file, $format);

    return ($paths === array()) ? null : $paths[0];
}

/**
 * Every place records could sit in an XML or JSON feed, the one
 * pg_supplier_feed_record_path() picks first; the feed screen offers the
 * rest. XML: the elements that hold others and occur more than once, the
 * shallower first, then the more frequent; with none, the deepest element
 * holding others. JSON: the lists holding objects, the one with the most
 * first, the shallower on a tie. array('') for CSV, array() when nothing is
 * found.
 *
 * @param string $file
 * @param string $format 'xml', 'json' or 'csv'
 * @return array list of paths
 */
function pg_supplier_feed_record_paths($file, $format)
{
    if ($format === 'xml') {
        return pg_supplier_feed_xml_record_paths($file);
    }

    if ($format === 'json') {
        $data = pg_supplier_feed_json_load($file, $error);

        if ($error !== '') {
            return array();
        }

        $lists = array();
        pg_supplier_feed_json_find_list($data, '', 0, $lists);

        usort($lists, function ($a, $b) {
            if ($a['count'] !== $b['count']) {
                return ($a['count'] > $b['count']) ? -1 : 1;
            }

            return $a['depth'] - $b['depth'];
        });

        $paths = array();

        foreach ($lists as $list) {
            $paths[] = (string) $list['path'];
        }

        return $paths;
    }

    return array('');
}

/**
 * The XML half of pg_supplier_feed_record_paths().
 *
 * @param string $file
 * @return array
 */
function pg_supplier_feed_xml_record_paths($file)
{
    $reader = pg_supplier_feed_xml_open($file);

    if ($reader === null) {
        return array();
    }

    $stack = array();
    $counts = array();
    $parents = array();
    $seen = 0;

    while (@$reader->read() && ($seen < PG_SUPPLIER_FEED_PATH_SCAN_ELEMENTS)) {
        if ($reader->nodeType !== XMLReader::ELEMENT) {
            continue;
        }

        $seen++;
        $depth = (int) $reader->depth;
        $stack = array_slice($stack, 0, $depth);
        $stack[$depth] = (string) $reader->localName;
        $path = implode('/', $stack);
        $counts[$path] = isset($counts[$path]) ? $counts[$path] + 1 : 1;

        if ($depth > 0) {
            $parents[implode('/', array_slice($stack, 0, $depth))] = true;
        }
    }

    $reader->close();

    $repeated = array();

    foreach ($counts as $path => $count) {
        if (isset($parents[$path]) && ($count >= 2)) {
            $repeated[] = array('path' => (string) $path, 'count' => $count, 'depth' => substr_count((string) $path, '/'));
        }
    }

    usort($repeated, function ($a, $b) {
        if ($a['depth'] !== $b['depth']) {
            return $a['depth'] - $b['depth'];
        }

        if ($a['count'] !== $b['count']) {
            return ($a['count'] > $b['count']) ? -1 : 1;
        }

        return strcmp($a['path'], $b['path']);
    });

    $paths = array();

    foreach ($repeated as $candidate) {
        $paths[] = $candidate['path'];
    }

    if ($paths !== array()) {
        return $paths;
    }

    // One record only: the deepest element holding others.
    $best = null;

    foreach (array_keys($parents) as $path) {
        if (($best === null) || (substr_count((string) $path, '/') > substr_count($best, '/'))) {
            $best = (string) $path;
        }
    }

    return ($best === null) ? array() : array($best);
}

/**
 * Walks decoded JSON for the lists holding objects.
 *
 * @param mixed  $node
 * @param string $path
 * @param int    $depth
 * @param array  $lists list of array('path', 'count', 'depth'), added to
 * @return void
 */
function pg_supplier_feed_json_find_list($node, $path, $depth, &$lists)
{
    if (!is_array($node) || ($depth > 8)) {
        return;
    }

    if (pg_supplier_feed_is_list($node)) {
        $objects = 0;

        foreach ($node as $item) {
            if (is_array($item) && ($item !== array()) && !pg_supplier_feed_is_list($item)) {
                $objects++;
            }
        }

        if ($objects > 0) {
            $lists[] = array('path' => $path, 'count' => $objects, 'depth' => $depth);
        }

        return;
    }

    foreach ($node as $key => $child) {
        pg_supplier_feed_json_find_list($child, ($path === '') ? (string) $key : $path . '/' . $key, $depth + 1, $lists);
    }
}

/**
 * Whether an array is a list (keys 0..n-1 in order).
 *
 * @param array $array
 * @return bool
 */
function pg_supplier_feed_is_list($array)
{
    $i = 0;

    foreach ($array as $key => $unused) {
        if ($key !== $i) {
            return false;
        }

        $i++;
    }

    return true;
}

/**
 * The character set the Content-Type of a feed's answer names, for
 * pg_supplier_feed_text_ready(). ISO-8859-1 and ASCII say nothing: they are
 * what a server adds to every text file when nobody set one up. Pure.
 *
 * @param string $content_type text/csv; charset=windows-1254
 * @return string a set of pg_office_csv_sets(), '' for none
 */
function pg_supplier_feed_answer_set($content_type)
{
    if (!preg_match('/;\s*charset\s*=\s*["\']?\s*([\w.:-]+)/i', (string) $content_type, $said)
        || in_array(strtolower($said[1]), array('iso-8859-1', 'latin1'), true)) {
        return '';
    }

    $set = strtolower(pg_text_set_by_name($said[1]));

    return ($set === 'utf-8') ? '' : $set;
}

/**
 * Turns a downloaded feed into UTF-8 where it is, once, before its first
 * record is read, so each part of a pull reads the same letters. A CSV feed
 * is read by a byte order mark, $pick, valid UTF-8, $charset, the guess from
 * the site's language, in this order; $charset is left aside when the file
 * cannot be in it. An XML or JSON feed that is not UTF-8 and names no set of
 * its own is read in $charset, else left as it is but for damaged letters
 * (pg_supplier_feed_mend()).
 *
 * @param string     $file
 * @param string     $format  'xml', 'csv' or 'json'
 * @param string     $pick    the feed's own "Character set", '' for none
 * @param string     $charset pg_supplier_feed_answer_set()
 * @param array|null $read    what it was read as (pg_csv_read_state())
 * @return string '' or the error of pg_csv_open(); the file is untouched then
 */
function pg_supplier_feed_text_ready($file, $format, $pick, $charset, &$read = null)
{
    $file = (string) $file;
    $read = pg_csv_read_state();
    $csv = ($format === 'csv');

    if (!$csv && (($charset === '') || preg_match('/^\s*<\?xml\s[^>]*\bencoding\s*=/i', (string) @file_get_contents($file, false, null, 0, 1024)))) {
        return pg_supplier_feed_mend($file, $read);
    }

    $handle = pg_csv_open($file, $error, $csv ? $pick : '', $read);

    if (!$handle) {
        return $csv ? $error : '';
    }

    if (($read['source'] === 'guess') && ($charset !== '')) {
        if ($charset === $read['encoding']) {
            $read['source'] = 'answer';
        } elseif (($said = pg_csv_open($file, $refused, $charset, $answer)) && ($answer['source'] === 'pick')) {
            fclose($handle);
            $handle = $said;
            $read = pg_csv_read_state($charset, 'answer');
        }
    }

    if (($read['encoding'] === 'utf-8') || (!$csv && ($read['source'] !== 'answer'))) {
        fclose($handle);

        return $csv ? '' : pg_supplier_feed_mend($file, $read);
    }

    // Beside the file first: a full disk leaves the download whole.
    $copy = $file . '.utf8';
    $to = @fopen($copy, 'wb');
    $written = ($to !== false);
    $bytes = 0;

    while ($written && !feof($handle)) {
        $chunk = (string) fread($handle, 65536);
        $bytes += strlen($chunk);
        $written = pg_stream_write_all($to, $chunk);
    }

    fclose($handle);
    $written = ($to !== false) && fclose($to) && $written;
    clearstatcache(true, $copy);

    if (!$written || (@filesize($copy) !== $bytes) || !@rename($copy, $file)) {
        @unlink($copy);

        return $read['error'] = 'write';
    }

    return '';
}

/**
 * A UTF-8 feed with a letter the supplier's program cut in two: the letter
 * becomes the replacement mark. The XML and JSON readers refuse the whole
 * feed for it, and every product would miss its new price and stock.
 *
 * @param string $file
 * @param array  $read pg_csv_read_state()
 * @return string '' or 'write'
 */
function pg_supplier_feed_mend($file, &$read)
{
    require_once PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php';
    $error = pg_outside_file($file, false);

    if ($error !== '') {
        $read['error'] = $error;
    }

    return $error;
}

/**
 * Reads up to $limit records of a feed file from a cursor.
 *
 * @param string $file
 * @param string $format      'xml', 'csv' or 'json'
 * @param string $record_path see pg_supplier_feed_record_path()
 * @param array  $cursor      array() to start; the cursor a call returned to go on
 * @param int    $limit
 * @return array 'records' => list of flat arrays, 'cursor' => array or null
 *               when the file has ended, 'error' => '' or 'open', 'write',
 *               'parse', 'format', 'too_large', 'no_records'
 */
function pg_supplier_feed_read($file, $format, $record_path, $cursor, $limit)
{
    $cursor = is_array($cursor) ? $cursor : array();
    $limit = max(1, (int) $limit);

    if ($format === 'xml') {
        return pg_supplier_feed_read_xml($file, (string) $record_path, $cursor, $limit);
    }

    if ($format === 'csv') {
        return pg_supplier_feed_read_csv($file, $cursor, $limit);
    }

    if ($format === 'json') {
        return pg_supplier_feed_read_json($file, (string) $record_path, $cursor, $limit);
    }

    return array('records' => array(), 'cursor' => null, 'error' => 'format');
}

/**
 * An XMLReader on a feed file, null when it cannot be opened.
 *
 * @param string $file
 * @return XMLReader|null
 */
function pg_supplier_feed_xml_open($file)
{
    if (!class_exists('XMLReader') || !is_file((string) $file)) {
        return null;
    }

    $reader = new XMLReader();

    return @$reader->open((string) $file, null, LIBXML_NONET | LIBXML_NOCDATA) ? $reader : null;
}

/**
 * The XML reader of pg_supplier_feed_read().
 *
 * @param string $file
 * @param string $record_path
 * @param array  $cursor array('index' => records already read)
 * @param int    $limit
 * @return array
 */
function pg_supplier_feed_read_xml($file, $record_path, $cursor, $limit)
{
    $skip = isset($cursor['index']) ? max(0, (int) $cursor['index']) : 0;
    $reader = pg_supplier_feed_xml_open($file);

    if ($reader === null) {
        return array('records' => array(), 'cursor' => null, 'error' => 'open');
    }

    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();

    $records = array();
    $index = 0;
    $stack = array();
    $next = null;
    $moved = @$reader->read();

    while ($moved) {
        if ($reader->nodeType === XMLReader::ELEMENT) {
            $depth = (int) $reader->depth;
            $stack = array_slice($stack, 0, $depth);
            $stack[$depth] = (string) $reader->localName;

            if (implode('/', $stack) === $record_path) {
                if (count($records) >= $limit) {
                    $next = array('index' => $index);
                    break;
                }

                if ($index >= $skip) {
                    $node = @$reader->expand();

                    if (!($node instanceof DOMElement)) {
                        break;
                    }

                    $record = array();
                    pg_supplier_feed_flatten_dom($node, '', $record);
                    $records[] = $record;
                }

                $index++;
                $moved = @$reader->next();
                continue;
            }
        }

        $moved = @$reader->read();
    }

    $failed = (libxml_get_errors() !== array());
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $reader->close();

    if ($failed) {
        return array('records' => $records, 'cursor' => null, 'error' => 'parse');
    }

    return array('records' => $records, 'cursor' => $next, 'error' => '');
}

/**
 * Flattens an XML element into $out: attributes as "@name", children by
 * name with "/" between levels, a leaf's trimmed text under its key.
 *
 * @param DOMElement $element
 * @param string     $prefix the key of $element, '' for the record itself
 * @param array      $out
 * @return void
 */
function pg_supplier_feed_flatten_dom($element, $prefix, &$out)
{
    if ($element->hasAttributes()) {
        foreach ($element->attributes as $attribute) {
            pg_supplier_feed_flat_put($out, $prefix . '@' . $attribute->localName, trim((string) $attribute->value));
        }
    }

    $children = false;

    foreach ($element->childNodes as $child) {
        if ($child instanceof DOMElement) {
            $children = true;
            pg_supplier_feed_flatten_dom($child, (($prefix === '') ? '' : $prefix . '/') . $child->localName, $out);
        }
    }

    if (!$children && ($prefix !== '')) {
        pg_supplier_feed_flat_put($out, $prefix, trim((string) $element->textContent));
    }
}

/**
 * Puts a value under a key, "key[2]", "key[3]"... when the key is taken.
 *
 * @param array  $out
 * @param string $key
 * @param string $value
 * @return void
 */
function pg_supplier_feed_flat_put(&$out, $key, $value)
{
    if (!array_key_exists($key, $out)) {
        $out[$key] = $value;

        return;
    }

    $n = 2;

    while (array_key_exists($key . '[' . $n . ']', $out)) {
        $n++;
    }

    $out[$key . '[' . $n . ']'] = $value;
}

/**
 * The CSV reader of pg_supplier_feed_read().
 *
 * @param string $file
 * @param array  $cursor array('offset', 'separator', 'headings') once started
 * @param int    $limit
 * @return array
 */
function pg_supplier_feed_read_csv($file, $cursor, $limit)
{
    $handle = pg_csv_open((string) $file, $error, '', $read);

    if (!$handle) {
        return array('records' => array(), 'cursor' => null, 'error' => $error);
    }

    if (isset($cursor['offset'], $cursor['separator'], $cursor['headings'])) {
        $separator = (string) $cursor['separator'];
        $headings = (array) $cursor['headings'];
        fseek($handle, (int) $cursor['offset']);
    } else {
        $separator = pg_csv_read_separator($handle);
        $row = fgetcsv($handle, 0, $separator, '"', '\\');
        $headings = array();

        foreach ((is_array($row) ? $row : array()) as $i => $heading) {
            $heading = trim((string) $heading);
            $heading = ($heading === '') ? 'Column ' . ($i + 1) : $heading;
            $base = $heading;
            $n = 2;

            while (in_array($heading, $headings, true)) {
                $heading = $base . '[' . $n . ']';
                $n++;
            }

            $headings[] = $heading;
        }

        if ($headings === array()) {
            fclose($handle);

            return array('records' => array(), 'cursor' => null, 'error' => 'no_records');
        }
    }

    $records = array();
    $next = null;

    while (true) {
        if (count($records) >= $limit) {
            $offset = ftell($handle);

            // A cursor at the very end would cost the next tick nothing but
            // still mean "not done"; peek for one more row.
            if (fgets($handle) !== false) {
                $next = array('offset' => (int) $offset, 'separator' => $separator, 'headings' => $headings);
            }

            break;
        }

        $row = fgetcsv($handle, 0, $separator, '"', '\\');

        if ($row === false) {
            break;
        }

        if (!is_array($row) || pg_csv_row_blank($row)) {
            continue;
        }

        $record = array();

        foreach ($headings as $i => $heading) {
            $record[$heading] = isset($row[$i]) ? trim((string) $row[$i]) : '';
        }

        $records[] = $record;
    }

    fclose($handle);

    return array('records' => $records, 'cursor' => $next, 'error' => '');
}

/**
 * Decodes a JSON feed file; $error is '' or 'open', 'too_large', 'parse'.
 *
 * @param string $file
 * @param string $error
 * @return mixed
 */
function pg_supplier_feed_json_load($file, &$error)
{
    $error = '';
    $size = is_file((string) $file) ? @filesize((string) $file) : false;

    if ($size === false) {
        $error = 'open';

        return null;
    }

    if ($size > PG_SUPPLIER_FEED_JSON_MAX_BYTES) {
        $error = 'too_large';

        return null;
    }

    $text = (string) @file_get_contents((string) $file);

    if (substr($text, 0, 3) === "\xEF\xBB\xBF") {
        $text = substr($text, 3);
    }

    $data = json_decode($text, true);

    if (!is_array($data)) {
        $error = 'parse';

        return null;
    }

    return $data;
}

/**
 * The JSON reader of pg_supplier_feed_read().
 *
 * @param string $file
 * @param string $record_path
 * @param array  $cursor array('index' => the next record)
 * @param int    $limit
 * @return array
 */
function pg_supplier_feed_read_json($file, $record_path, $cursor, $limit)
{
    $data = pg_supplier_feed_json_load($file, $error);

    if ($error !== '') {
        return array('records' => array(), 'cursor' => null, 'error' => $error);
    }

    if ($record_path !== '') {
        foreach (explode('/', $record_path) as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return array('records' => array(), 'cursor' => null, 'error' => 'no_records');
            }

            $data = $data[$key];
        }
    }

    if (!is_array($data) || !pg_supplier_feed_is_list($data)) {
        return array('records' => array(), 'cursor' => null, 'error' => 'no_records');
    }

    $start = isset($cursor['index']) ? max(0, (int) $cursor['index']) : 0;
    $records = array();
    $total = count($data);

    for ($i = $start; ($i < $total) && (count($records) < $limit); $i++) {
        $record = array();
        pg_supplier_feed_flatten_json($data[$i], '', $record);
        $records[] = $record;
    }

    return array('records' => $records, 'cursor' => ($i < $total) ? array('index' => $i) : null, 'error' => '');
}

/**
 * Flattens a decoded JSON value into $out (see the file header for keys).
 *
 * @param mixed  $value
 * @param string $prefix
 * @param array  $out
 * @return void
 */
function pg_supplier_feed_flatten_json($value, $prefix, &$out)
{
    if (is_array($value)) {
        $list = pg_supplier_feed_is_list($value);

        foreach ($value as $key => $child) {
            $child_key = $list ? $prefix : (($prefix === '') ? (string) $key : $prefix . '/' . $key);
            pg_supplier_feed_flatten_json($child, $child_key, $out);
        }

        return;
    }

    if ($prefix === '') {
        return;
    }

    if (is_bool($value)) {
        $text = $value ? '1' : '0';
    } elseif ($value === null) {
        $text = '';
    } elseif (is_float($value)) {
        $text = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');

        // pg_supplier_feed_parse_amount() reads one mark before exactly three
        // digits as a thousands mark ("1.250" is 1250); a JSON number's point
        // is always a decimal point, so 12.375 is written 12.3750.
        if (preg_match('/\.\d{3}$/', $text) && (strpos($text, '0.') !== 0)) {
            $text .= '0';
        }
    } else {
        $text = trim((string) $value);
    }

    pg_supplier_feed_flat_put($out, $prefix, $text);
}

/**
 * The product fields a feed can be mapped to, each with the names suppliers
 * give it, folded as pg_supplier_feed_fold() folds (Turkish and English).
 * Order matters: a source key goes to the first field that claims it.
 *
 * @return array field => list of names
 */
function pg_supplier_feed_field_names()
{
    return array(
        'supplier_key' => array('stokkodu', 'stokkod', 'urunkodu', 'urunkod', 'sku', 'productcode', 'itemcode', 'code', 'kod', 'productid', 'urunid', 'id', 'stockcode'),
        'barcode' => array('barkod', 'barcode', 'ean', 'ean13', 'gtin', 'upc', 'barkodno'),
        'model_code' => array('modelkodu', 'modelkod', 'model', 'modelcode', 'grupkodu', 'parentsku', 'groupcode', 'varyantgrubu'),
        'buy_price' => array('alisfiyati', 'alisfiyat', 'alis', 'bayifiyati', 'bayifiyat', 'maliyet', 'cost', 'buyprice', 'purchaseprice', 'dealerprice', 'price', 'fiyat', 'netfiyat', 'listefiyati'),
        'stock' => array('stok', 'stokadedi', 'stokmiktari', 'miktar', 'adet', 'stock', 'quantity', 'qty', 'stockquantity', 'inventory'),
        'currency' => array('parabirimi', 'doviz', 'dovizcinsi', 'currency', 'kur'),
        'vat' => array('kdv', 'kdvorani', 'vat', 'vatrate', 'tax', 'taxrate', 'vergi'),
        'name' => array('urunadi', 'urunismi', 'urunad', 'ad', 'adi', 'isim', 'baslik', 'name', 'productname', 'title'),
        'brand' => array('marka', 'brand', 'manufacturer', 'uretici'),
        'category' => array('kategori', 'kategoriadi', 'category', 'categoryname', 'kategoriyolu', 'categorypath'),
        'description' => array('aciklama', 'urunaciklamasi', 'detay', 'description', 'details', 'body'),
        'image' => array('resim', 'resimler', 'gorsel', 'gorseller', 'foto', 'image', 'images', 'picture', 'pictures', 'imageurl', 'resimurl', 'photo'),
    );
}

/**
 * A field name folded for matching: Turkish letters to ASCII, lower case,
 * letters and digits only.
 *
 * @param string $name
 * @return string
 */
function pg_supplier_feed_fold($name)
{
    $name = strtr((string) $name, array(
        'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
    ));

    return (string) preg_replace('/[^a-z0-9]/', '', strtolower($name));
}

/**
 * Proposes which source key holds which product field, from the keys of
 * the first records (F2). A key is folded at its last level and without its
 * "@" ("[n]" keys are left out); a name in the field's list matches whole,
 * or the key starts with one, or holds one. A key goes to one field at
 * most; the better match wins, then the shallower key, the name listed
 * earlier and the field listed first. A field nothing matches
 * gets ''.
 *
 * @param array $records flat records from pg_supplier_feed_read()
 * @return array field => source key or ''
 */
function pg_supplier_feed_propose_fields($records)
{
    $keys = array();

    foreach ((array) $records as $record) {
        foreach (array_keys((array) $record) as $key) {
            $key = (string) $key;

            if (!preg_match('/\[\d+\]$/', $key)) {
                $keys[$key] = true;
            }
        }
    }

    $fields = pg_supplier_feed_field_names();
    $candidates = array();
    $order = 0;

    foreach ($fields as $field => $names) {
        foreach (array_keys($keys) as $key) {
            $key = (string) $key;
            $parts = explode('/', $key);
            $last = pg_supplier_feed_fold(ltrim((string) end($parts), '@'));
            $full = pg_supplier_feed_fold($key);
            $score = 0;

            foreach ($names as $rank => $name) {
                if (($last === $name) || ($full === $name)) {
                    $level = 3;
                } elseif ((strlen($name) >= 3) && (strpos($last, $name) === 0)) {
                    $level = 2;
                } elseif ((strlen($name) >= 4) && (strpos($full, $name) !== false)) {
                    $level = 1;
                } else {
                    continue;
                }

                // A better match first, then a shallower key ("title" over
                // "brand/name"), then a name listed earlier.
                $score = max($score, $level * 100000 - substr_count($key, '/') * 1000 - $rank);
            }

            if ($score > 0) {
                $candidates[] = array($score, $order, $field, $key);
            }
        }

        $order++;
    }

    usort($candidates, function ($a, $b) {
        if ($a[0] !== $b[0]) {
            return ($a[0] > $b[0]) ? -1 : 1;
        }

        return $a[1] - $b[1];
    });

    $proposal = array_fill_keys(array_keys($fields), '');
    $used = array();

    foreach ($candidates as $candidate) {
        list(, , $field, $key) = $candidate;

        if (($proposal[$field] === '') && !isset($used[$key])) {
            $proposal[$field] = $key;
            $used[$key] = true;
        }
    }

    return $proposal;
}

/**
 * An amount as written in a feed, in minor units (pg_supplier_feed_figure()).
 * Rounded with round(). Null for no number or a negative one.
 *
 * @param string $text
 * @param int    $decimals minor-unit places of the currency
 * @param string $mark     pg_supplier_feed_price_mark() of the feed
 * @return int|null
 */
function pg_supplier_feed_parse_amount($text, $decimals = 2, $mark = '')
{
    $figure = pg_supplier_feed_figure($text, $mark);

    return ($figure === null) ? null : (int) round((float) $figure * pow(10, max(0, (int) $decimals)));
}

/**
 * The digits and marks of an amount written in a feed, without the currency
 * sign or code and the blanks around them; '' for no number or a negative
 * one. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_supplier_feed_number_text($text)
{
    if (!preg_match('/-?\d[\d.,\s\x{00A0}\']*/u', trim((string) $text), $match)) {
        return '';
    }

    $number = rtrim((string) preg_replace('/[\s\x{00A0}\']/u', '', $match[0]), '.,');

    return (($number === '') || ($number[0] === '-')) ? '' : $number;
}

/**
 * The mark that is the decimal one in the prices of a feed whose currency is
 * counted in thousandths, where "1.250" is one and a quarter or a thousand
 * and more. The way all its prices are written says it: a price such as 12.5
 * shows the mark; with none, a mark every price has before three digits is it.
 * '' keeps the reading of any other currency (1250): prices that contradict
 * each other, a whole price beside "1.250", a repeated mark, and Iraqi
 * dinars, whose prices are written in thousands.
 *
 * $seen gathers what the prices show, a step of a pull at a time
 * (pg_supplier_feed_price_seen()).
 *
 * @param array  $seen
 * @param string $currency
 * @return string  '', '.' or ','
 */
function pg_supplier_feed_price_mark($seen, $currency)
{
    if (!pg_currency_thousandths($currency) || (pg_order_currency_code($currency) === 'IQD')) {
        return '';
    }

    $has = function ($what) use ($seen) {
        return !empty($seen[$what]);
    };

    foreach (array('.' => ',', ',' => '.') as $mark => $other) {
        if ($has('groups' . $mark) || $has('decimal' . $other)) {
            continue;
        }

        if ($has('decimal' . $mark) || ($has('three' . $mark) && !$has('three' . $other) && !$has('whole'))) {
            return $mark;
        }
    }

    return '';
}

/**
 * What one price of a feed shows of its marks, added to $seen: decimal<mark>
 * (12.5, 0.250, 1,234.5), groups<mark> (1.250.000, 1,234.5), three<mark> (a
 * lone mark before three digits, which says nothing by itself) and whole
 * (950). A price of 0 is a placeholder and shows nothing. Pure.
 *
 * @param array  $seen
 * @param string $text
 * @return array
 */
function pg_supplier_feed_price_seen($seen, $text)
{
    $number = pg_supplier_feed_number_text($text);

    if (trim($number, '0') === '') {
        return $seen;
    }

    $at = max((int) strrpos($number, '.'), (int) strrpos($number, ','));

    if ($at === 0) {
        $seen['whole'] = 1;

        return $seen;
    }

    $mark = $number[$at];
    $other = ($mark === '.') ? ',' : '.';

    if (strpos($number, $other) !== false) {
        $seen['decimal' . $mark] = 1;
        $seen['groups' . $other] = 1;
    } elseif (substr_count($number, $mark) > 1) {
        $seen['groups' . $mark] = 1;
    } elseif (preg_match('/^[1-9]\d{0,2}.\d{3}$/D', $number)) {
        $seen['three' . $mark] = 1;
    } else {
        $seen['decimal' . $mark] = 1;
    }

    return $seen;
}

/**
 * Why a buy price of a feed cannot be kept: a third decimal in a currency
 * counted in thousandths. '' for any other. Plain text.
 *
 * @param string $text
 * @param string $currency the feed's
 * @param string $mark     pg_supplier_feed_price_mark()
 * @return string
 */
function pg_supplier_feed_price_refusal($text, $currency, $mark)
{
    $figure = pg_currency_thousandths($currency) ? pg_supplier_feed_figure($text, $mark) : null;

    return ($figure === null) ? '' : pg_money_cell_refusal(lang('Buy price'), $figure, $currency);
}

/**
 * An amount as written in a feed, as a dot-decimal text: Turkish ("1.234,50")
 * and English ("1,234.56") separators, a currency sign or code around it. With
 * both "." and "," the last one is the decimal mark; with one kind used
 * more than once it is a thousands mark; used once and followed by exactly
 * three digits it is a thousands mark too, unless it is $mark, else the
 * decimal mark. Null for no number or a negative one. Pure.
 *
 * @param string $text
 * @param string $mark the mark known to be the decimal one, '' for none
 * @return string|null
 */
function pg_supplier_feed_figure($text, $mark = '')
{
    $number = pg_supplier_feed_number_text($text);

    if ($number === '') {
        return null;
    }

    $dot = strrpos($number, '.');
    $comma = strrpos($number, ',');

    if (($dot !== false) && ($comma !== false)) {
        $decimal = ($dot > $comma) ? '.' : ',';
    } elseif (($dot !== false) || ($comma !== false)) {
        $lone = ($dot !== false) ? '.' : ',';
        $after = strlen($number) - strrpos($number, $lone) - 1;
        $leading = substr($number, 0, (int) strpos($number, $lone));

        if ((substr_count($number, $lone) > 1) || (($after === 3) && ($leading !== '0') && ($lone !== $mark))) {
            $decimal = '';
        } else {
            $decimal = $lone;
        }
    } else {
        $decimal = '';
    }

    $thousands = ($decimal === '.') ? ',' : (($decimal === ',') ? '.' : '.,');
    $number = str_replace(str_split($thousands), '', $number);

    if ($decimal === ',') {
        $number = str_replace(',', '.', $number);
    }

    return is_numeric($number) ? $number : null;
}

/**
 * A stock figure as written in a feed: "10+" is 10, "5,00" is 5, never
 * below 0, 0 for text.
 *
 * @param string $text
 * @return int
 */
function pg_supplier_feed_parse_stock($text)
{
    $amount = pg_supplier_feed_parse_amount($text, 0);

    return ($amount === null) ? 0 : max(0, $amount);
}

/**
 * A price with VAT included, net of it, in the same minor units.
 *
 * @param int   $amount
 * @param float $vat_percent
 * @return int
 */
function pg_supplier_feed_net_of_vat($amount, $vat_percent)
{
    $vat_percent = (float) $vat_percent;

    if ($vat_percent <= 0) {
        return (int) $amount;
    }

    return (int) round((int) $amount / (1 + $vat_percent / 100));
}

/**
 * The rule that applies to one record (F4): of the feed's specific rules,
 * one naming both the category and the brand first, then one naming the
 * category, then one naming the brand (names compared without regard to
 * case), else the feed's own. A specific rule takes from the feed's own
 * what it does not set.
 *
 * @param array  $rules    the feed's rules JSON decoded: margin, fixed,
 *                         rounding, floor_margin, specific (list of rules
 *                         with category and/or brand)
 * @param string $category
 * @param string $brand
 * @return array margin, fixed, rounding, floor_margin
 */
function pg_supplier_feed_rule_pick($rules, $category, $brand)
{
    $rules = is_array($rules) ? $rules : array();
    $base = array(
        'margin' => isset($rules['margin']) ? $rules['margin'] : 0,
        'fixed' => isset($rules['fixed']) ? $rules['fixed'] : 0,
        'rounding' => isset($rules['rounding']) ? (string) $rules['rounding'] : 'none',
        'floor_margin' => isset($rules['floor_margin']) ? $rules['floor_margin'] : 0,
    );

    $category = pg_supplier_feed_lower($category);
    $brand = pg_supplier_feed_lower($brand);
    $best = null;
    $best_rank = 0;

    foreach ((isset($rules['specific']) && is_array($rules['specific'])) ? $rules['specific'] : array() as $rule) {
        if (!is_array($rule)) {
            continue;
        }

        $rule_category = isset($rule['category']) ? pg_supplier_feed_lower($rule['category']) : '';
        $rule_brand = isset($rule['brand']) ? pg_supplier_feed_lower($rule['brand']) : '';

        if ((($rule_category === '') && ($rule_brand === ''))
            || (($rule_category !== '') && ($rule_category !== $category))
            || (($rule_brand !== '') && ($rule_brand !== $brand))) {
            continue;
        }

        $rank = (($rule_category !== '') && ($rule_brand !== '')) ? 3 : (($rule_category !== '') ? 2 : 1);

        if ($rank > $best_rank) {
            $best = $rule;
            $best_rank = $rank;
        }
    }

    if ($best !== null) {
        foreach (array_keys($base) as $key) {
            if (isset($best[$key])) {
                $base[$key] = ($key === 'rounding') ? (string) $best[$key] : $best[$key];
            }
        }
    }

    return $base;
}

/**
 * A name in lower case for comparing, Turkish İ and I included.
 *
 * @param string $text
 * @return string
 */
function pg_supplier_feed_lower($text)
{
    $text = trim(strtr((string) $text, array('İ' => 'i', 'I' => 'ı')));

    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

/**
 * The selling price of a record (F4), pure.
 *
 * @param int   $buy           buy price net of VAT, minor units of the feed's currency
 * @param array $rule          from pg_supplier_feed_rule_pick(): margin (%), fixed
 *                             (minor units of the feed's currency), rounding
 *                             ('none', 'whole', '90', '99'), floor_margin (%)
 * @param float $rate          home currency per unit of the feed's currency, 1 for the same
 * @param int   $step          the home currency's smallest unit in hundredths (pg_shop_money_step())
 * @param float $tax           percent the selling price holds as tax (pg_supplier_feed_tax_percent())
 * @return int minor units of the home currency; 0 when there is no buy price
 */
function pg_supplier_feed_price($buy, $rule, $rate, $step = 1, $tax = 0.0)
{
    $parts = pg_supplier_feed_price_parts($buy, $rule, $rate, $step, $tax);

    return $parts['price'];
}

/**
 * pg_supplier_feed_price() with whether the floor lifted the price: the
 * rounded price was under buy price plus the minimum margin.
 *
 * With a $step above 1 (yen, won) the exact figure is rounded once to the
 * nearest whole amount, up when the floor lifts it, and never to 0; the
 * endings ,90 and ,99 are whole there too.
 *
 * The rule works on amounts without tax. $tax is put into the price and the
 * floor before the rounding, so the ending is the price the buyer sees.
 *
 * @param int   $buy
 * @param array $rule
 * @param float $rate
 * @param int   $step
 * @param float $tax   percent, 0 where the shop adds its tax at the checkout
 * @return array 'price' (minor units of the home currency), 'floor' (bool)
 */
function pg_supplier_feed_price_parts($buy, $rule, $rate, $step = 1, $tax = 0.0)
{
    $buy = (int) $buy;
    $rate = (float) $rate;

    if (($buy <= 0) || ($rate <= 0)) {
        return array('price' => 0, 'floor' => false);
    }

    $margin = isset($rule['margin']) ? (float) $rule['margin'] : 0.0;
    $fixed = isset($rule['fixed']) ? (float) $rule['fixed'] : 0.0;
    $floor_margin = isset($rule['floor_margin']) ? (float) $rule['floor_margin'] : 0.0;
    $rounding = isset($rule['rounding']) ? (string) $rule['rounding'] : 'none';
    $step = (int) $step;

    $price = ($buy * (1 + $margin / 100) + $fixed) * $rate;
    $floor = ($floor_margin > 0) ? $buy * (1 + $floor_margin / 100) * $rate : 0.0;

    if ($tax > 0) {
        // Four places drop a float's last digits, as below.
        $price = round($price * (100 + $tax) / 100, 4);
        $floor = round($floor * (100 + $tax) / 100, 4);
    }

    if ($step > 1) {
        // Four places drop a float's last digits, so 2,200 kept as
        // 2,200.0000000001 is not lifted to 2,201.
        $price = max($step, (int) (floor(round($price, 4) / $step + 0.5) * $step));
        $floor = (int) (ceil(round($floor, 4) / $step) * $step);

        return array('price' => max($price, $floor), 'floor' => ($price < $floor));
    }

    $floor = (int) round($floor);
    $price = pg_supplier_feed_round_price((int) round($price), $rounding, false);
    $lifted = ($price < $floor);

    if ($lifted) {
        $price = pg_supplier_feed_round_price($floor, $rounding, true);
    }

    return array('price' => max(0, $price), 'floor' => $lifted);
}

/**
 * Whether a buy price is held for a person's yes: under half or over ten
 * times the last one.
 *
 * @param int      $last the item's last buy price, 0 for none
 * @param int|null $buy
 * @return bool
 */
function pg_supplier_feed_price_held($last, $buy)
{
    if (($buy === null) || ((int) $last <= 0)) {
        return false;
    }

    return ((int) $buy * 2 < (int) $last) || ((int) $buy > (int) $last * 10);
}

/**
 * Rounds a price in hundredths: 'whole' to the nearest whole unit, '90' or
 * '99' to the nearest price ending in ,90 or ,99 (a tie goes up, never 0 or
 * below). $up takes the first such price at or above instead.
 *
 * @param int    $price
 * @param string $rounding
 * @param bool   $up
 * @return int
 */
function pg_supplier_feed_round_price($price, $rounding, $up)
{
    $unit = 100;

    if ($rounding === 'whole') {
        $low = (int) (floor($price / $unit) * $unit);

        if ($low === $price) {
            return $price;
        }

        return ($up || (($price - $low) * 2 >= $unit)) ? $low + $unit : $low;
    }

    if (in_array($rounding, array('90', '99'), true)) {
        $ending = (int) $rounding;
        $below = (int) (floor(($price - $ending) / $unit) * $unit) + $ending;
        $above = ($below === $price) ? $below : $below + $unit;

        if ($up || ($below <= 0) || (($above - $price) <= ($price - $below))) {
            return $above;
        }

        return $below;
    }

    return $price;
}

/**
 * A run's detail with failed lines and a brake's reason added, as JSON:
 * 'reason' (the brake's or the failure's, '' for none), 'failed' (lines of
 * 'line' and 'reason', never more than $max: the first ones are kept) and,
 * only when there is something to say, 'still_sold' (where the products the
 * run took off sale go on being sold). A detail that is not JSON is read as a
 * reason.
 *
 * @param string      $detail the stored detail, '' for none
 * @param array       $lines  failed lines to add
 * @param int         $max
 * @param string|null $reason a reason to set, null to keep the stored one
 * @param array       $still_sold pg_product_off_sale_facts_kept(), empty to
 *                                keep the stored ones
 * @return string
 */
function pg_supplier_feed_detail_add($detail, $lines, $max, $reason = null, $still_sold = array())
{
    $data = json_decode((string) $detail, true);

    if (!is_array($data)) {
        $data = array('reason' => trim((string) $detail), 'failed' => array());
    }

    $data += array('reason' => '', 'failed' => array());

    foreach ((array) $lines as $line) {
        if (count($data['failed']) >= (int) $max) {
            break;
        }

        $data['failed'][] = array('line' => (string) $line['line'], 'reason' => (string) $line['reason']);
    }

    if ($reason !== null) {
        $data['reason'] = (string) $reason;
    }

    if ($still_sold === array()) {
        $still_sold = (isset($data['still_sold']) && is_array($data['still_sold'])) ? $data['still_sold'] : array();
    }

    return (string) json_encode(array('reason' => (string) $data['reason'], 'failed' => array_values($data['failed'])) + ($still_sold ? array('still_sold' => $still_sold) : array()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Where the products a run took off sale go on being sold, '' for nowhere:
 * the one sentence of product_off_sale.php, in the reader's language. Pure
 * but for the language.
 *
 * @param string|null $detail
 * @param bool        $html  with the links
 * @return string
 */
function pg_supplier_feed_detail_still_sold($detail, $html = true)
{
    $data = json_decode((string) $detail, true);

    if (!is_array($data) || empty($data['still_sold']) || !is_array($data['still_sold'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

    return pg_product_off_sale_sentence($data['still_sold'], $html);
}

/**
 * The reason a run's detail gives, '' for none.
 *
 * @param string|null $detail
 * @return string
 */
function pg_supplier_feed_detail_reason($detail)
{
    $data = json_decode((string) $detail, true);

    return is_array($data) ? (isset($data['reason']) ? (string) $data['reason'] : '') : trim((string) $detail);
}
