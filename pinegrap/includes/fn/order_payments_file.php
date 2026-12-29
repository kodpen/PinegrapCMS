<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A carrier's or a payment service's list of collected payments, read from a
 * CSV file or a workbook (import_payments.php). A line is found by its order
 * number or its tracking number and recorded only when its amount is what the
 * order asks for; the recording itself is Payment Received for many orders
 * (order_payments_bulk.php), there is no second one here.
 *
 * No carrier and no country is built in: the columns are matched by their
 * headings in several languages and can be chosen by hand, and an amount is
 * read under both decimal marks. When the file does not show which of the two
 * it writes, the screen asks.
 *
 * The file as read, a "table", is a list of array(line in the file, cells);
 * a cell is its text, or array(text) for a number cell of a workbook, whose
 * decimal mark is known. The table travels in the screen's form, so nothing
 * of the file is kept on the server.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php');

/**
 * The most lines a file may have, and its most bytes.
 */
function pg_order_payments_file_limits()
{
    return array('rows' => 2000, 'bytes' => 2097152);
}

/**
 * Reads an uploaded list.
 *
 * @param string $path
 * @param string $name  the uploaded file's name
 * @param int    $sheet which sheet of a workbook, 0 for the first
 * @param string $encoding the character set picked for a CSV file, '' for none
 * @param array|null $set  set to what a CSV file was read as
 *                         (pg_csv_read_state()), null for a workbook
 * @return array table, error (plain text, '' when it was read)
 */
function pg_order_payments_file_read($path, $name, $sheet = 0, $encoding = '', &$set = null)
{
    $limits = pg_order_payments_file_limits();
    $kind = pg_sheet_import_content_kind($path, $name);
    $table = array();
    $error = '';
    $set = null;

    if ($kind === '') {
        $handle = pg_csv_open($path, $open_error, $encoding, $set);

        if (!$handle) {
            return array('table' => array(), 'error' => pg_csv_open_message($open_error, $set));
        }

        $rows = pg_order_payments_file_csv_rows($handle);
    } else {
        $rows = pg_sheet_rows($path, $kind, $error, $sheet);
    }

    foreach ($rows as $line => $row) {
        $cells = array();

        foreach (array_slice($row, 0, 60) as $cell) {
            $text = mb_substr(pg_csv_formula_unguard(pg_shipping_import_trim(($kind === '') ? $cell : pg_sheet_cell_text($cell))), 0, 200);
            $cells[] = (is_array($cell) && (($cell['t'] ?? '') === 'n') && is_numeric($text)) ? array($text) : $text;
        }

        if (implode('', array_map('pg_order_payments_file_text', $cells)) === '') {
            continue;
        }

        if (count($table) >= $limits['rows']) {
            return array('table' => array(), 'error' => lang(array('string' => 'The file has more than {var:1} lines. Please upload it in parts.', 'vars' => array(pg_format_number($limits['rows'], 0)))));
        }

        $table[] = array((int) $line, $cells);
    }

    if ($error !== '') {
        return array('table' => array(), 'error' => pg_sheet_import_error_text($error));
    }

    return array('table' => $table, 'error' => $table ? '' : lang('The file was empty.'));
}

/**
 * A cell's text, whatever its kind.
 *
 * @param string|array $cell
 * @return string
 */
function pg_order_payments_file_text($cell)
{
    return is_array($cell) ? (string) $cell[0] : (string) $cell;
}

/**
 * The rows of a CSV file, each under the line it starts on.
 *
 * @param resource $handle pg_csv_open()
 * @return Generator line => cells
 */
function pg_order_payments_file_csv_rows($handle)
{
    $start = (int) ftell($handle);
    $head = array();

    while ((count($head) < 20) && (($text = fgets($handle)) !== false)) {
        $head[] = rtrim($text, "\r\n");
    }

    fseek($handle, $start);
    $line = 1;

    // The line Excel reads its separator from.
    if (preg_match('/^"?sep=(.)"?$/i', $head[0] ?? '', $match)) {
        $separator = $match[1];
        fgets($handle);
        $line = 2;
    } else {
        $separator = pg_order_payments_file_separator($head);
    }

    while (($cells = pg_csv_row_read($handle, $separator)) !== false) {
        yield $line => array_map('strval', (array) $cells);
        $line += pg_csv_row_lines($cells);
    }

    fclose($handle);
}

/**
 * The separator of a list: the one under which a line names the most columns,
 * then the one that cuts the most lines into the same number of cells. The
 * comma comes last, because it is a decimal mark too: "1ZAA1;250,00" is two
 * cells either way. Pure.
 *
 * @param string[] $lines the first lines of the file
 * @return string
 */
function pg_order_payments_file_separator(array $lines)
{
    $best = ',';
    $most = array(0, 0);

    foreach (array(';', "\t", '|', ',') as $separator) {
        $named = 0;
        $widths = array();

        foreach ($lines as $line) {
            // NUL for no escape: a backslash before a quote means nothing.
            $cells = str_getcsv($line, $separator, '"', "\0");

            if (count($cells) > 1) {
                $widths[] = count($cells);
                $named = max($named, count(pg_order_payments_file_headings($cells)));
            }
        }

        $score = array($named, $widths ? max(array_count_values($widths)) : 0);

        if ($score > $most) {
            $most = $score;
            $best = $separator;
        }
    }

    return $best;
}

/**
 * The headings each column is known by, the surest first: the money collected
 * at the door comes before a plain "amount" or "total", which may be the
 * goods' value or hold the carrier's fee. A heading of another language is
 * chosen on the screen.
 *
 * @return array field => headings
 */
function pg_order_payments_file_names()
{
    return array(
        'tracking' => array(
            'tracking number', 'tracking no', 'tracking code', 'tracking id', 'tracking', 'awb number', 'awb no', 'awb', 'waybill number', 'waybill no', 'waybill',
            'consignment number', 'consignment', 'parcel number', 'parcel no', 'parcel', 'shipment number', 'shipment no', 'shipment id', 'barcode',
            'kargo takip numarası', 'kargo takip no', 'gönderi takip no', 'takip numarası', 'takip no', 'takip kodu', 'gönderi numarası', 'gönderi no', 'gönderi kodu', 'kargo no', 'kargo kodu', 'barkod no', 'barkod',
            'sendungsnummer', 'trackingnummer', 'paketnummer', 'frachtbriefnummer',
            'número de seguimiento', 'seguimiento', 'número de guía', 'guía', 'número de envío',
            'numéro de suivi', 'suivi', 'numéro de colis', 'colis', "numéro d'expédition",
            'numero di tracking', 'lettera di vettura', 'numero spedizione', 'zendingsnummer', 'código de rastreio', 'código de rastreamento', 'rastreio',
            'numer przesyłki', 'nr przesyłki', 'numer listu przewozowego', 'номер отправления', 'трек-номер', 'номер накладной', 'رقم التتبع', 'رقم الشحنة',
        ),
        'order' => array(
            'order number', 'order no', 'order id', 'order', 'merchant order number', 'order reference', 'merchant reference', 'customer reference', 'shipper reference', 'reference number', 'reference',
            'sipariş numarası', 'sipariş no', 'sipariş', 'müşteri referans no', 'müşteri referansı', 'referans no', 'referans',
            'bestellnummer', 'auftragsnummer', 'bestellung', 'kundenreferenz', 'referenz',
            'número de pedido', 'pedido', 'referencia', 'numéro de commande', 'commande', 'référence',
            'numero ordine', 'ordine', 'riferimento', 'bestelnummer', 'ordernummer', 'referentie', 'número do pedido', 'encomenda', 'referência',
            'numer zamówienia', 'zamówienie', 'номер заказа', 'заказ', 'رقم الطلب',
        ),
        'amount' => array(
            'collected amount', 'amount collected', 'cod amount', 'cod value', 'cash on delivery amount', 'cash on delivery', 'collected', 'cod',
            'tahsil edilen tutar', 'tahsilat tutarı', 'kapıda ödeme tutarı', 'tahsil edilen', 'tahsilat', 'kapıda ödeme',
            'nachnahmebetrag', 'nachnahme', 'importe reembolso', 'contra reembolso', 'reembolso', 'montant encaissé', 'contre remboursement',
            'importo contrassegno', 'contrassegno', 'rembours', 'valor cobrado', 'kwota pobrania', 'pobranie', 'наложенный платеж',
            'payment amount', 'paid amount', 'amount', 'total amount', 'total', 'ödeme tutarı', 'tutar', 'toplam tutar', 'toplam',
            'betrag', 'gesamtbetrag', 'summe', 'importe', 'monto', 'montant', 'importo', 'bedrag', 'valor', 'montante', 'kwota', 'сумма', 'المبلغ',
        ),
        'currency' => array(
            'currency', 'currency code', 'para birimi', 'döviz cinsi', 'döviz', 'währung', 'moneda', 'divisa', 'devise', 'monnaie', 'valuta', 'moeda', 'waluta', 'валюта', 'العملة',
        ),
    );
}

/**
 * A heading as it is compared: lower case, letters without their marks,
 * nothing but letters and digits, what stands in brackets left out. Pure.
 *
 * @param string $heading
 * @return string
 */
function pg_order_payments_file_heading_key($heading)
{
    $key = mb_strtolower((string) preg_replace('/[(\[].*?[)\]]/u', '', (string) $heading), 'UTF-8');
    $key = strtr($key, array(
        'ı' => 'i', 'ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'ä' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e',
        'í' => 'i', 'î' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'û' => 'u', 'ñ' => 'n', 'ł' => 'l', 'ß' => 'ss',
    ));

    return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $key);
}

/**
 * The columns a row of headings names. Pure.
 *
 * @param array $cells
 * @return array field => column, only the fields that were found
 */
function pg_order_payments_file_headings(array $cells)
{
    static $ranks = null;

    if ($ranks === null) {
        $ranks = array();

        foreach (pg_order_payments_file_names() as $field => $names) {
            foreach ($names as $rank => $name) {
                $ranks[pg_order_payments_file_heading_key($name)] = array($field, $rank);
            }
        }
    }

    $best = array();

    foreach (array_values($cells) as $column => $cell) {
        $known = is_array($cell) ? null : ($ranks[pg_order_payments_file_heading_key($cell)] ?? null);

        if (($known !== null) && (!isset($best[$known[0]]) || ($known[1] < $best[$known[0]][1]))) {
            $best[$known[0]] = array($column, $known[1]);
        }
    }

    return array_map(function ($found) {
        return $found[0];
    }, $best);
}

/**
 * Where a list's columns stand. The heading row is the one of the first
 * twenty that names the most columns, so a title above it is stepped over;
 * without one, a first row that holds no figure. Pure.
 *
 * @param array $table
 * @return array header (index in the table, -1 for none), tracking, order,
 *               amount, currency (a column, -1 when it was not found)
 */
function pg_order_payments_file_columns(array $table)
{
    $header = -1;
    $found = array();

    foreach (array_slice($table, 0, 20) as $index => $row) {
        $named = (count($row[1]) > 1) ? pg_order_payments_file_headings($row[1]) : array();

        if (count($named) > count($found)) {
            $header = $index;
            $found = $named;
        }
    }

    $text = isset($table[0]) ? implode('', array_map('pg_order_payments_file_text', $table[0][1])) : '';

    if (($header === -1) && ($text !== '') && !preg_match('/\p{N}/u', $text)) {
        $header = 0;
    }

    return array(
        'header' => $header,
        'tracking' => $found['tracking'] ?? -1,
        'order' => $found['order'] ?? -1,
        'amount' => $found['amount'] ?? -1,
        'currency' => $found['currency'] ?? -1,
    );
}

/**
 * An amount as any country writes it, read under both decimal marks: 1,250.50
 * and 1.250,50, 1 250,50, 1'250.50, 1,23,456.50, a minus on either side or
 * brackets, Arabic digits, a currency beside it. 1.250 is 1.25 under one mark
 * and 1250 under the other; which it is, one amount cannot say. Pure.
 *
 * @param string|array $cell
 * @return array '.' and ',' => minor units with that decimal mark; null when
 *               it is no amount written so, false when it has more decimals
 *               than an amount is kept in; currency (the word beside it)
 */
function pg_order_payments_file_amount($cell)
{
    $none = array('.' => null, ',' => null, 'currency' => '');

    if (is_array($cell)) {
        $value = (float) $cell[0];

        if (!is_numeric($cell[0]) || (abs($value) >= 1e13)) {
            return $none;
        }

        $minor = (int) round($value * 100);

        return array('.' => $minor, ',' => $minor, 'currency' => '');
    }

    static $digits = null;

    if ($digits === null) {
        $digits = array("\u{2212}" => '-', "\u{2019}" => "'", "\u{066C}" => "'");

        foreach (range(0, 9) as $digit) {
            $digits["\xD9" . chr(0xA0 + $digit)] = (string) $digit;
            $digits["\xDB" . chr(0xB0 + $digit)] = (string) $digit;
        }
    }

    $text = strtr(trim((string) $cell), $digits);

    // A space or an apostrophe only ever groups thousands.
    $text = (string) preg_replace('/(?<=\p{N})[\s\x{00A0}\x{2009}\x{202F}\'](?=\p{N}{3}(?!\p{N}))/u', '', $text);

    if (!preg_match('/^(\P{N}*?)((?<!\p{L})[.,\x{066B}]?[0-9](?:[0-9.,\x{066B}]*[0-9])?)(\P{N}*)$/u', $text, $match)) {
        return $none;
    }

    list(, $before, $number, $after) = $match;
    $minus = (strpos($before, '-') !== false) || (preg_match('/^\s*-|[^,.\s]\s*-\s*$/u', $after) === 1)
        || ((strpos($before, '(') !== false) && (strpos($after, ')') !== false));
    $out = array('currency' => trim((string) preg_replace('/^[\s,.\-+()]+|[\s\-+()]+$/u', '', trim($before . $after))));

    // The Arabic decimal mark is never a thousands mark.
    $sure = (strpos($number, "\u{066B}") !== false);
    $number = $sure ? str_replace("\u{066B}", '.', str_replace(array('.', ','), '', $number)) : $number;

    foreach (array('.' => ',', ',' => '.') as $mark => $group) {
        $out[$mark] = pg_order_payments_file_minor($number, $sure ? '.' : $mark, $sure ? ',' : $group);

        if ($minus && is_int($out[$mark])) {
            $out[$mark] = -$out[$mark];
        }
    }

    return $out;
}

/**
 * The minor units of digits under one decimal mark: null when they are not
 * written so, false when more decimals follow than an amount is kept in.
 * Thousands stand in groups of three, or of two before the last three
 * (12,34,567). Pure.
 *
 * @param string $number digits with '.' and ','
 * @param string $mark   the decimal mark
 * @param string $group  the thousands mark
 * @return int|false|null
 */
function pg_order_payments_file_minor($number, $mark, $group)
{
    $parts = explode($mark, $number);
    $whole = $parts[0];
    $fraction = rtrim($parts[1] ?? '', '0');
    $g = preg_quote($group, '/');

    if ((count($parts) > 2) || (strpos($parts[1] ?? '', $group) !== false)
        || !preg_match('/^(?:[0-9]*|[1-9][0-9]{0,2}(?:' . $g . '[0-9]{3})+|[1-9][0-9]?(?:' . $g . '[0-9]{2})*' . $g . '[0-9]{3})$/', $whole)) {
        return null;
    }

    $whole = ltrim(str_replace($group, '', $whole), '0');

    if (strlen($whole) > 12) {
        return null;
    }

    return (strlen($fraction) > 2) ? false : ((int) $whole * 100 + (int) str_pad($fraction, 2, '0'));
}

/**
 * The currencies a word or a sign may stand for: none for no text, array('')
 * for a word that names no currency, so it fits no order. A sign several
 * countries share stands for each of them. Pure but for the shop's own list.
 *
 * @param string $text
 * @param array  $own code => symbol, the shop's currencies
 * @return string[] codes
 */
function pg_order_payments_file_currencies($text, array $own = array())
{
    static $signs = array(
        '$' => 'USD CAD AUD NZD SGD HKD TWD MXN ARS CLP COP UYU BBD BSD BZD JMD TTD XCD NAD FJD', '€' => 'EUR', '£' => 'GBP EGP LBP GIP FKP', '¥' => 'JPY CNY', '₺' => 'TRY', 'TL' => 'TRY', 'TRL' => 'TRY', 'YTL' => 'TRY',
        'US$' => 'USD', 'C$' => 'CAD', 'CA$' => 'CAD', 'A$' => 'AUD', 'AU$' => 'AUD', 'S$' => 'SGD', 'HK$' => 'HKD', 'NT$' => 'TWD', 'R$' => 'BRL', 'MX$' => 'MXN',
        'KR' => 'SEK NOK DKK ISK', 'KČ' => 'CZK', 'ZŁ' => 'PLN', 'FT' => 'HUF', 'LEI' => 'RON MDL', 'ЛВ' => 'BGN', '₽' => 'RUB', 'РУБ' => 'RUB', '₴' => 'UAH', 'ГРН' => 'UAH', '₼' => 'AZN', '₾' => 'GEL', '₸' => 'KZT',
        '₹' => 'INR', 'RS' => 'INR PKR LKR NPR MUR', '₨' => 'INR PKR LKR NPR MUR', '৳' => 'BDT', '₩' => 'KRW', '₫' => 'VND', '฿' => 'THB', '₱' => 'PHP', 'RP' => 'IDR', 'RM' => 'MYR', '₪' => 'ILS',
        'R' => 'ZAR', '₦' => 'NGN', 'KSH' => 'KES', 'DH' => 'MAD AED', 'DHS' => 'AED MAD', 'SR' => 'SAR', 'FR' => 'CHF', 'FCFA' => 'XAF XOF', 'CFA' => 'XAF XOF',
    );

    $word = mb_strtoupper((string) preg_replace('/[\s\x{00A0}]+|(?<=\p{L})\./u', '', (string) $text), 'UTF-8');

    if ($word === '') {
        return array();
    }

    $codes = isset($signs[$word]) ? explode(' ', $signs[$word]) : (preg_match('/^[A-Z]{3}$/', $word) ? array($word) : array());

    foreach ($own as $code => $symbol) {
        if (mb_strtoupper(trim(html_entity_decode((string) $symbol, ENT_QUOTES, 'UTF-8')), 'UTF-8') === $word) {
            $codes[] = (string) $code;
        }
    }

    return $codes ? array_values(array_unique($codes)) : array('');
}

/**
 * The lines of a list under the columns chosen. A line that names no order
 * and no parcel is no payment: the last one with an amount, after every
 * payment, is the file's own total. Pure.
 *
 * @param array $table
 * @param array $columns pg_order_payments_file_columns()
 * @return array list of line, order, tracking, amount (the cell), currency
 *               (the text of its column, else what the heading names), order_id
 *               (0), reason ('' or 'no_key'), total (bool)
 */
function pg_order_payments_file_lines(array $table, array $columns)
{
    $lines = array();
    $last = -1;
    $heading = pg_order_payments_file_text($table[$columns['header']][1][$columns['amount']] ?? '');
    $named = preg_match('/[(\[]\s*([^)\]]{1,5}?)\s*[)\]]/u', $heading, $match) ? $match[1] : '';
    $named = in_array('', pg_order_payments_file_currencies($named), true) ? '' : $named;

    foreach (array_slice($table, $columns['header'] + 1) as $row) {
        $cell = function ($field) use ($row, $columns) {
            return ($columns[$field] >= 0) ? ($row[1][$columns[$field]] ?? '') : '';
        };
        $order = ltrim(pg_order_payments_file_text($cell('order')), '# ');
        $tracking = pg_order_payments_file_text($cell('tracking'));
        $currency = pg_order_payments_file_text($cell('currency'));
        // A word where a number stands ("Total") names no order.
        $keyed = (preg_match('/\p{N}/u', $order . $tracking) === 1);

        if (!$keyed && (pg_order_payments_file_text($cell('amount')) === '')) {
            continue;
        }

        $lines[] = array('line' => $row[0], 'order' => $order, 'tracking' => $tracking, 'amount' => $cell('amount'), 'currency' => ($currency !== '') ? $currency : $named,
            'order_id' => 0, 'reason' => $keyed ? '' : 'no_key', 'total' => false);
        $last = $keyed ? count($lines) : $last;
    }

    if ($last < 0) {
        return $lines;
    }

    if (count($lines) > $last) {
        $end = end($lines);
        $lines = array_slice($lines, 0, $last);
        $lines[] = array('total' => true) + $end;
    }

    return $lines;
}

/**
 * The orders the lines name, read in two questions.
 *
 * @param array $lines pg_order_payments_file_lines()
 * @return array tracking (pg_shipping_import_number_key() => order ids),
 *               number (order number => order ids)
 */
function pg_order_payments_file_find(array $lines)
{
    $found = array('tracking' => array(), 'number' => array());
    $keys = array_filter(array_unique(array_map('pg_shipping_import_number_key', array_column($lines, 'tracking'))), 'strlen');

    foreach (array_chunk($keys, 500) as $some) {
        foreach ((array) db_items("SELECT DISTINCT order_id, number FROM shipping_tracking_numbers
            WHERE order_id > 0 AND REPLACE(number, ' ', '') IN ('" . implode("', '", array_map('e', $some)) . "')") as $row) {
            $found['tracking'][pg_shipping_import_number_key($row['number'])][] = (int) $row['order_id'];
        }
    }

    // A number column: only digits are compared with it, and 0 is no order.
    $numbers = array_filter(array_map(function ($line) {
        return preg_match('/^0*([1-9][0-9]{0,17})$/', $line['order'], $match) ? $match[1] : '';
    }, $lines), 'strlen');

    foreach (array_chunk(array_unique($numbers), 500) as $some) {
        foreach ((array) db_items("SELECT id, order_number FROM orders WHERE order_number IN (" . implode(', ', $some) . ")") as $row) {
            $found['number'][(string) $row['order_number']][] = (int) $row['id'];
        }
    }

    return $found;
}

/**
 * Gives each line its order. A tracking number and an order number on one
 * line have to mean the same order; one that finds nothing leaves it to the
 * other, as a carrier may number the orders in its own way. Pure.
 *
 * @param array $lines pg_order_payments_file_lines()
 * @param array $found pg_order_payments_file_find()
 * @return array the lines with order_id, or a reason: not_found, several,
 *               shortened (the spreadsheet cut the number)
 */
function pg_order_payments_file_match(array $lines, array $found)
{
    foreach ($lines as $index => $line) {
        if (($line['reason'] !== '') || !empty($line['total'])) {
            continue;
        }

        $by_tracking = array_unique($found['tracking'][pg_shipping_import_number_key($line['tracking'])] ?? array());
        $by_number = array_unique($found['number'][ltrim($line['order'], '0')] ?? array());
        $ids = ($by_tracking && $by_number) ? array_intersect($by_tracking, $by_number) : array_merge($by_tracking, $by_number);

        if (count($ids) === 1) {
            $lines[$index]['order_id'] = (int) reset($ids);
        } elseif ($by_tracking || $by_number) {
            $lines[$index]['reason'] = 'several';
        } else {
            $lines[$index]['reason'] = (pg_sheet_shortened_number($line['tracking']) || pg_sheet_shortened_number($line['order'])) ? 'shortened' : 'not_found';
        }
    }

    return $lines;
}

/**
 * What would be recorded, what is left alone and why. Writes nothing.
 *
 * The file's decimal mark is the one its amounts can only be written with
 * (12,50). When none shows it, or some show the one and some the other, a
 * figure that reads two ways is asked about: 'ask' holds it, and nothing is
 * offered for recording. Pure but for the currency list handed in.
 *
 * @param array $lines   pg_order_payments_file_match()
 * @param array $reads   order id => pg_order_payments_read(), null when gone
 * @param array $options mark ('.', ',' or '' to read it off the file), base
 *                       (the shop's currency), receipts, symbols (code =>
 *                       symbol)
 * @return array ask (text, '' when nothing is unclear), mark, amounts, sums,
 *               left, no_invoice (as pg_order_payments_review()), lines (the
 *               payments, each with reason, minor, code, number, and
 *               order_code and asked: what the order asks for), file (currency => count, amount: every
 *               payment line), total (the file's own, null for none)
 */
function pg_order_payments_file_judge(array $lines, array $reads, array $options)
{
    $out = array('ask' => '', 'mark' => (string) $options['mark'], 'amounts' => array(), 'sums' => array(), 'left' => array(), 'no_invoice' => array(), 'mailed' => 0, 'lines' => array(), 'file' => array(), 'total' => null);
    $shows = array('.' => false, ',' => false);
    $unclear = '';

    foreach ($lines as $index => $line) {
        $read = $reads[$line['order_id'] ?? 0] ?? null;
        $ways = pg_order_payments_file_amount($line['amount']);
        $codes = pg_order_payments_file_currencies(($line['currency'] !== '') ? $line['currency'] : $ways['currency'], (array) ($options['symbols'] ?? array()));
        $code = (count($codes) === 1) ? $codes[0] : (($read !== null) ? $read['currency'] : '');

        // A currency without decimals has no decimal mark to doubt.
        if (pg_currency_decimals(($code !== '') ? $code : $options['base']) === 0) {
            foreach (array('.', ',') as $mark) {
                $ways[$mark] = (is_int($ways[$mark]) && ($ways[$mark] % 100 === 0)) ? $ways[$mark] : null;
            }
        }

        if (($ways['.'] !== null) && ($ways[','] === null)) {
            $shows['.'] = true;
        } elseif (($ways[','] !== null) && ($ways['.'] === null)) {
            $shows[','] = true;
        } elseif (($ways['.'] !== $ways[',']) && ($unclear === '')) {
            $unclear = pg_order_payments_file_text($line['amount']);
        }

        $lines[$index] += array('ways' => $ways, 'codes' => $codes, 'code' => $code, 'minor' => null, 'number' => ($read !== null) ? $read['number'] : '', 'order_code' => ($read !== null) ? $read['currency'] : '', 'asked' => null);
    }

    if ($out['mark'] === '') {
        if (($unclear !== '') && ($shows['.'] === $shows[','])) {
            $out['ask'] = $unclear;
        }

        $out['mark'] = $shows[','] ? ',' : '.';
    }

    foreach ($lines as $index => $line) {
        // Without a chosen mark, a figure that reads one way is that way.
        $way = $line['ways'][$out['mark']];
        $other = $line['ways'][($out['mark'] === ',') ? '.' : ','];
        $lines[$index]['minor'] = is_int($way) ? $way : ((((string) $options['mark'] === '') && ($way === null) && is_int($other)) ? $other : null);
    }

    $taken = array();

    foreach ($lines as $index => $line) {
        if (!empty($line['total'])) {
            $out['total'] = $line['minor'];
            continue;
        }

        if ($line['reason'] === '') {
            $lines[$index]['reason'] = pg_order_payments_file_reason($line, $reads[$line['order_id']] ?? null);
            $lines[$index]['asked'] = $reads[$line['order_id']]['amount'] ?? null;
        }

        if ($lines[$index]['reason'] === '') {
            if (isset($taken[$line['order_id']])) {
                $lines[$index]['reason'] = 'twice';
            } elseif (count($taken) >= pg_order_payments_max()) {
                $lines[$index]['reason'] = 'too_many';
            } else {
                $taken[$line['order_id']] = true;
            }
        }

        if (($line['minor'] !== null) && ($line['reason'] !== 'no_key')) {
            $out['file'] = pg_order_payments_add($out['file'], $line['code'], $line['minor']);
        }
    }

    foreach ($lines as $line) {
        if (!empty($line['total'])) {
            continue;
        }

        // Another line of the file is this order's payment.
        if (($line['reason'] !== '') && isset($taken[$line['order_id']])) {
            $line['reason'] = 'twice';
        }

        $out['lines'][] = $line;

        if (($line['reason'] !== '') || ($out['ask'] !== '')) {
            continue;
        }

        $read = $reads[$line['order_id']];
        $out['amounts'][$line['order_id']] = $read['amount'];
        $out['mailed'] += !empty($read['mailed']) ? 1 : 0;
        $out['sums'] = pg_order_payments_add($out['sums'], $read['currency'], $read['amount']);

        if (!empty($options['receipts']) && ($read['invoice'] === null)) {
            $out['no_invoice'][] = $read['number'];
        }
    }

    // The lines that name no currency and found no order stand with the
    // others when the file is in one currency.
    if (isset($out['file']['']) && (count($out['file']) === 2)) {
        $rest = $out['file'][''];
        unset($out['file']['']);
        $code = (string) key($out['file']);
        $out['file'][$code] = array('count' => $out['file'][$code]['count'] + $rest['count'], 'amount' => $out['file'][$code]['amount'] + $rest['amount']);
    }

    ksort($out['sums'], SORT_STRING);
    ksort($out['file'], SORT_STRING);

    return $out;
}

/**
 * Why a line whose order was found is left alone, '' when it fits. Pure.
 *
 * @param array      $line
 * @param array|null $read pg_order_payments_read()
 * @return string
 */
function pg_order_payments_file_reason(array $line, $read)
{
    if ($read === null) {
        return 'not_found';
    }

    if ($read['reason'] !== '') {
        return $read['reason'];
    }

    if ($line['codes'] && !in_array($read['currency'], $line['codes'], true)) {
        return 'other_currency';
    }

    if ($line['minor'] === null) {
        return (pg_order_payments_file_text($line['amount']) === '') ? 'no_amount' : 'unread';
    }

    if ($line['minor'] <= 0) {
        return 'no_amount';
    }

    return ($line['minor'] === $read['amount']) ? '' : 'differs';
}

/**
 * The sentence for a line left alone.
 *
 * @param array $line a line of pg_order_payments_file_judge()
 * @return string plain text
 */
function pg_order_payments_file_reason_text(array $line)
{
    switch ($line['reason']) {
        case 'no_key':
            return lang('The line has no order number and no tracking number.');
        case 'not_found':
            return lang('No order has this number.');
        case 'several':
            return lang('The numbers on the line belong to more than one order.');
        case 'shortened':
            return lang('The spreadsheet shortened this number. Format the column as text and save the file again.');
        case 'gone':
            return lang('The order was deleted.');
        case 'paid':
            return lang('The order is already paid.');
        case 'cancelled':
            return lang('The order is cancelled.');
        case 'incomplete':
            return lang('The order was never completed.');
        case 'service':
            return lang('The order waits for a card or a payment service; open it to record the payment.');
        case 'nothing':
            return lang('The order has nothing left to pay.');
        case 'other_currency':
            return lang(array('string' => 'The file names another currency; the order is in {var:1}.', 'vars' => array($line['order_code'])));
        case 'no_amount':
            return lang('The line has no amount above zero.');
        case 'unread':
            return lang('The amount could not be read.');
        case 'differs':
            return lang(array('string' => 'The amount differs: the order asks for {var:1}.', 'vars' => array(pg_order_money(array('charged_currency' => $line['order_code']), (int) $line['asked']))));
        case 'twice':
            return lang('The order is in the file twice; its payment is taken once.');
        case 'too_many':
            return lang(array('string' => 'At most {var:1} payments are recorded at a time. Upload the same file again for the rest.', 'vars' => array(pg_format_number(pg_order_payments_max(), 0))));
        default:
            return lang('The order does not wait for a payment.');
    }
}

/**
 * The table as text the screen's form carries. Pure.
 *
 * @param array $table
 * @return string
 */
function pg_order_payments_file_pack(array $table)
{
    return base64_encode((string) gzcompress((string) json_encode($table, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE)));
}

/**
 * The table a form posted back. Pure.
 *
 * @param mixed $packed
 * @return array|null null when it is no such table
 */
function pg_order_payments_file_unpack($packed)
{
    $bytes = is_string($packed) ? base64_decode($packed, true) : false;
    $text = $bytes ? @gzuncompress($bytes, 33554432) : false;
    $table = is_string($text) ? json_decode($text, true) : null;

    if (!is_array($table) || !$table || (count($table) > pg_order_payments_file_limits()['rows']) || (array_keys($table) !== range(0, count($table) - 1))) {
        return null;
    }

    foreach ($table as $row) {
        if (!is_array($row) || !is_int($row[0] ?? null) || !is_array($row[1] ?? null) || (count($row) !== 2)) {
            return null;
        }

        foreach ($row[1] as $cell) {
            if (!is_string($cell) && (!is_array($cell) || !is_string($cell[0] ?? null))) {
                return null;
            }
        }
    }

    return $table;
}

/**
 * Whether receipts are recorded: the ERP is on, the viewer may, and there is
 * a till to put them in, as the orders list's Payment Received decides.
 *
 * @return bool
 */
function pg_order_payments_file_receipts()
{
    return pg_order_payments_receipts_on() && ((int) db_value("SELECT COUNT(*) FROM erp_cash_accounts WHERE is_active = 1") > 0);
}

/**
 * Everything the screen shows of a table: the columns (chosen by hand or
 * matched by their headings) and, once they are known, what would be
 * recorded. Writes nothing.
 *
 * @param array $table
 * @param array $post  col_tracking, col_order, col_amount, col_currency and
 *                     mark, when the screen posts them
 * @return array table, columns, ready (whether the needed columns are
 *               known), judged (pg_order_payments_file_judge(), null when not
 *               ready), receipts
 */
function pg_order_payments_file_review(array $table, array $post)
{
    $columns = pg_order_payments_file_columns($table);
    $width = max(array_map(function ($row) {
        return count($row[1]);
    }, $table));

    foreach (array('tracking', 'order', 'amount', 'currency') as $field) {
        $chosen = $post['col_' . $field] ?? null;

        if (is_string($chosen) && preg_match('/^(-1|[0-9]{1,2})$/', $chosen) && ((int) $chosen < $width)) {
            $columns[$field] = (int) $chosen;
        }
    }

    // No heading names the parcel or the order: the column whose cells are
    // tracking numbers of the shop is the one, whatever its heading says.
    if (!isset($post['col_tracking']) && ($columns['tracking'] < 0) && ($columns['order'] < 0)) {
        $columns['tracking'] = pg_order_payments_file_guess_tracking($table, $columns['header'], $width);
    }

    $out = array('table' => $table, 'columns' => $columns, 'width' => $width, 'judged' => null, 'receipts' => pg_order_payments_file_receipts());
    $out['ready'] = ($columns['amount'] >= 0) && (($columns['tracking'] >= 0) || ($columns['order'] >= 0));

    if ($out['ready']) {
        $lines = pg_order_payments_file_lines($table, $columns);
        $lines = pg_order_payments_file_match($lines, pg_order_payments_file_find($lines));
        $reads = array();

        foreach (array_filter(array_unique(array_column($lines, 'order_id'))) as $order_id) {
            $reads[$order_id] = pg_order_payments_read($order_id, $out['receipts']);
        }

        $symbols = array();

        foreach ((array) db_items("SELECT code, symbol FROM currencies") as $row) {
            $symbols[strtoupper((string) $row['code'])] = (string) $row['symbol'];
        }

        $out['judged'] = pg_order_payments_file_judge($lines, $reads, array(
            'mark' => in_array($post['mark'] ?? '', array('.', ','), true) ? $post['mark'] : '',
            'base' => defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '',
            'receipts' => $out['receipts'],
            'symbols' => $symbols,
        ));
    }

    return $out;
}

/**
 * The column that holds the most of the shop's tracking numbers in the first
 * lines, -1 when none holds one.
 *
 * @param array $table
 * @param int   $header
 * @param int   $width
 * @return int
 */
function pg_order_payments_file_guess_tracking(array $table, $header, $width)
{
    $best = -1;
    $most = 0;

    for ($column = 0; $column < $width; $column++) {
        $lines = array();

        foreach (array_slice($table, $header + 1, 50) as $row) {
            $lines[] = array('order' => '', 'tracking' => pg_order_payments_file_text($row[1][$column] ?? ''));
        }

        $hits = count(pg_order_payments_file_find($lines)['tracking']);

        if ($hits > $most) {
            $most = $hits;
            $best = $column;
        }
    }

    return $best;
}

/**
 * Records the payments the screen showed: the till, the date and the fee are
 * checked first, so a refusal leaves nothing half done.
 *
 * @param array $post     payments (JSON, order id => the amount shown),
 *                        payments_till, payments_date, payments_fee…
 * @param bool  $receipts pg_order_payments_file_receipts()
 * @param int   $user_id
 * @return array error (plain text, '' when the run was made), texts
 *               (pg_order_payments_result_texts())
 */
function pg_order_payments_file_record(array $post, $receipts, $user_id)
{
    $fail = function ($error) {
        return array('error' => $error . ' ' . lang('Nothing was recorded.'), 'texts' => array());
    };
    $payments = pg_order_payments_posted($post['payments'] ?? null, pg_order_payments_max());

    if ($payments === null) {
        return array('error' => lang('The list of payments could not be read. Nothing was recorded.'), 'texts' => array());
    }

    $options = array('user_id' => (int) $user_id, 'till' => null);
    $fee = array('error' => '', 'expense' => null);

    if ($receipts) {
        $date = is_string($post['payments_date'] ?? null) ? trim($post['payments_date']) : '';

        if (!validate_date($date)) {
            return $fail(lang('Please enter a valid date.'));
        }

        $till = pg_order_payments_till(is_scalar($post['payments_till'] ?? null) ? (int) $post['payments_till'] : 0, prepare_form_data_for_input($date, 'date'));

        if ($till['error'] !== '') {
            return $fail($till['error']);
        }

        $fee = pg_order_payments_fee($post, pg_order_payments_review(array_keys($payments), true)['sums'], $till);

        if ($fee['error'] !== '') {
            return $fail($fee['error']);
        }

        $options = $till + $options;
    }

    // Each order may issue an invoice: a closed window does not end the run
    // between two orders.
    pg_time_limit(0);
    pg_ignore_user_abort(true);

    $result = pg_order_payments_record($payments, $options);
    $texts = pg_order_payments_result_texts($result);

    if (!empty($fee['expense'])) {
        $texts[] = pg_order_payments_fee_record($fee['expense'], $result, array_keys($payments), (int) $user_id);
    }

    return array('error' => '', 'texts' => $texts);
}

/**
 * What a line is called on the screen: its tracking number, else its order
 * number, as the file writes them.
 *
 * @param array $line
 * @return string
 */
function pg_order_payments_file_line_name(array $line)
{
    return ($line['tracking'] !== '') ? $line['tracking'] : (($line['order'] !== '') ? '#' . $line['order'] : lang(array('string' => 'Line {var:1}', 'vars' => array($line['line']))));
}

/**
 * An amount of the file as the screen writes it: with its currency when the
 * file or the order names one. Plain text.
 *
 * @param int    $minor
 * @param string $code
 * @return string
 */
function pg_order_payments_file_money($minor, $code)
{
    return ($code !== '') ? pg_order_money(array('charged_currency' => $code), $minor) : pg_format_number($minor / 100, 2);
}

/**
 * The card that says which column is which, with the file's first lines.
 *
 * @param array $review pg_order_payments_file_review()
 * @param array $post
 * @return string HTML
 */
function pg_order_payments_file_columns_html(array $review, array $post)
{
    $columns = $review['columns'];
    $head = ($columns['header'] >= 0) ? $review['table'][$columns['header']][1] : array();
    $names = array();

    for ($i = 0; $i < $review['width']; $i++) {
        $name = pg_order_payments_file_text($head[$i] ?? '');
        $names[$i] = ($name !== '') ? $name : lang(array('string' => 'Column {var:1}', 'vars' => array($i + 1)));
    }

    $fields = '';

    foreach (array('tracking' => lang('Tracking Number'), 'order' => lang('Order Number'), 'amount' => lang('Collected amount'), 'currency' => lang('Currency')) as $field => $label) {
        $options = '<option value="-1">' . h(($field === 'amount') ? lang('Choose a column') : lang('Not in the file')) . '</option>';

        foreach ($names as $i => $name) {
            $options .= '<option value="' . $i . '"' . (($columns[$field] === $i) ? ' selected' : '') . '>' . h($name) . '</option>';
        }

        $fields .= '<div class="col-12 sm:col-6"><label class="pg-field-label" for="col_' . $field . '">' . h($label) . '</label><select class="pg-input" id="col_' . $field . '" name="col_' . $field . '">' . $options . '</select></div>';
    }

    $ask = $review['judged']['ask'] ?? '';
    $mark = in_array($post['mark'] ?? '', array('.', ','), true) ? $post['mark'] : '';
    $marks = '';

    foreach (array('' => lang('Read from the file'), ',' => lang('Comma: 1.250,50'), '.' => lang('Point: 1,250.50')) as $value => $label) {
        $marks .= '<option value="' . h($value) . '"' . (($mark === (string) $value) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $ways = ($ask !== '') ? pg_order_payments_file_amount($ask) : null;
    $asks = '';

    if ($ways !== null) {
        $both = array_map(function ($minor) {
            return is_int($minor) ? pg_format_number($minor / 100, 2) : lang('a figure with more than two decimals');
        }, array($ways[','], $ways['.']));
        $asks = '<div class="pg-field-help pg-field-error" id="mark_help">' . h(lang(array('string' => 'The file does not show how it writes decimals: {var:1} is {var:2} with a comma, {var:3} with a point. Choose one and read the file again.', 'vars' => array($ask, $both[0], $both[1])))) . '</div>';
    }

    $fields .= '<div class="col-12 sm:col-6"><label class="pg-field-label" for="mark">' . h(lang('Decimal mark of the amounts')) . '</label><select class="pg-input" id="mark" name="mark"' . (($ways !== null) ? ' aria-invalid="true" aria-describedby="mark_help"' : '') . '>' . $marks . '</select>' . $asks . '</div>';
    $rows = '';

    foreach (array_slice($review['table'], $columns['header'] + 1, 5) as $row) {
        $cells = '';

        for ($i = 0; $i < $review['width']; $i++) {
            $cells .= '<td class="text-nowrap">' . h(mb_substr(pg_order_payments_file_text($row[1][$i] ?? ''), 0, 60)) . '</td>';
        }

        $rows .= '<tr>' . $cells . '</tr>';
    }

    return '<section class="pg-card p-5 my-7" aria-labelledby="payments_columns">
        <h2 class="pg-title-section mb-2" id="payments_columns">' . h(lang('Which column is which')) . '</h2>
        <p class="pg-card-sub mb-5">' . h(lang('A line is found by its tracking number or its order number; one of the two is enough.')) . '</p>
        <div class="row g-5">' . $fields . '</div>
        <details class="mt-5"' . ($review['ready'] ? '' : ' open') . '><summary class="pg-text-2">' . h(lang('The first lines of the file')) . '</summary>
            <div class="table-responsive mt-3"><table class="table table-sm my-0"><thead><tr><th scope="col">' . implode('</th><th scope="col">', array_map('h', $names)) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>
        </details>
        <button type="submit" class="pg-button pg-button-quiet mt-5" name="step" value="read" formnovalidate>' . h(lang('Read the file again')) . '</button>
    </section>';
}

/**
 * The file's own figures beside what would be recorded.
 *
 * @param array $judged pg_order_payments_file_judge()
 * @return string HTML
 */
function pg_order_payments_file_totals_html(array $judged)
{
    $rows = '';

    foreach (array_unique(array_merge(array_keys($judged['file']), array_keys($judged['sums']))) as $code) {
        $code = (string) $code;
        $file = $judged['file'][$code] ?? array('count' => 0, 'amount' => 0);
        $sum = $judged['sums'][$code] ?? array('count' => 0, 'amount' => 0);
        $rows .= '<tr><td>' . h(($code !== '') ? $code : '–') . '</td>'
            . '<td class="text-end pg-tabular">' . h(pg_format_number($file['count'], 0)) . '</td><td class="text-end pg-tabular">' . h(pg_order_payments_file_money($file['amount'], $code)) . '</td>'
            . '<td class="text-end pg-tabular">' . h(pg_format_number($sum['count'], 0)) . '</td><td class="text-end pg-tabular">' . h(pg_order_payments_file_money($sum['amount'], $code)) . '</td></tr>';
    }

    $note = '';

    if ($judged['total'] !== null) {
        $one = (count($judged['file']) === 1);
        $written = pg_order_payments_file_money($judged['total'], $one ? (string) key($judged['file']) : '');
        // A file in several currencies may add them all up in one figure.
        $same = (array_sum(array_column($judged['file'], 'amount')) === $judged['total']);
        $note = $same
            ? '<p class="pg-text-meta mt-4 mb-0">' . h(lang(array('string' => 'The total written in the file, {var:1}, is the sum of its lines.', 'vars' => array($written)))) . '</p>'
            : '<div class="alert theme-warning small mt-4 mb-0">' . h(lang(array('string' => 'The total written in the file is {var:1}, which is not the sum of the lines read here.', 'vars' => array($written)))) . '</div>';
    }

    return '<section class="pg-card p-5 my-7" aria-labelledby="payments_totals">
        <h2 class="pg-title-section mb-4" id="payments_totals">' . h(lang('The file and the orders')) . '</h2>
        <div class="table-responsive"><table class="table my-0">
            <thead><tr><th scope="col">' . h(lang('Currency')) . '</th><th scope="col" class="text-end">' . h(lang('Lines in the file')) . '</th><th scope="col" class="text-end">' . h(lang('Sum of the file')) . '</th><th scope="col" class="text-end">' . h(lang('To record')) . '</th><th scope="col" class="text-end">' . h(lang('Sum to record')) . '</th></tr></thead>
            <tbody>' . $rows . '</tbody>
        </table></div>' . $note . '
    </section>';
}

/**
 * The lines of the file in two lists: those left alone with their reason,
 * then those to record.
 *
 * @param array $judged pg_order_payments_file_judge()
 * @return string HTML
 */
function pg_order_payments_file_lines_html(array $judged)
{
    $left = '';
    $record = '';
    $counts = array(0, 0);

    foreach ($judged['lines'] as $line) {
        $order = ($line['number'] !== '') ? '<a href="view_order.php?id=' . (int) $line['order_id'] . '">#' . h($line['number']) . '</a>' : '';
        $amount = ($line['minor'] !== null) ? pg_order_payments_file_money($line['minor'], $line['code']) : pg_order_payments_file_text($line['amount']);
        $start = '<tr><td class="pg-tabular">' . (int) $line['line'] . '</td><td class="text-break" style="min-width:7rem">' . h(pg_order_payments_file_line_name($line)) . '</td>';

        if ($line['reason'] === '') {
            $counts[1]++;
            $record .= $start . '<td>' . $order . '</td><td class="text-end pg-tabular">' . h($amount) . '</td></tr>';
        } else {
            $counts[0]++;
            $left .= $start . '<td class="text-end pg-tabular">' . h($amount) . '</td><td style="min-width:12rem">' . h(pg_order_payments_file_reason_text($line)) . (($order !== '') ? ' ' . $order : '') . '</td></tr>';
        }
    }

    $th = '<th scope="col">' . h(lang('File line')) . '</th><th scope="col">' . h(lang('In the file')) . '</th>';
    $amount = '<th scope="col" class="text-end">' . h(lang('Amount')) . '</th>';
    $table = function ($head, $rows) {
        return '<div class="table-responsive" style="max-height:28rem" tabindex="0"><table class="table my-0"><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table></div>';
    };
    $html = '';

    if ($left !== '') {
        $html .= '<section class="pg-card p-5 my-7" aria-labelledby="payments_left"><h2 class="pg-title-section mb-4" id="payments_left">' . h(lang('Left as they are')) . ' (' . h(pg_format_number($counts[0], 0)) . ')</h2>'
            . $table($th . $amount . '<th scope="col">' . h(lang('Reason')) . '</th>', $left) . '</section>';
    }

    if ($record !== '') {
        $html .= '<section class="pg-card p-5 my-7" aria-labelledby="payments_record"><h2 class="pg-title-section mb-4" id="payments_record">' . h(lang('Payments to record')) . ' (' . h(pg_format_number($counts[1], 0)) . ')</h2>'
            . $table($th . '<th scope="col">' . h(lang('Order')) . '</th>' . $amount, $record) . '</section>';
    }

    return $html;
}

/**
 * Starts the till and fee boxes of the screen; after a refused confirm they
 * hold what was typed. A pressed confirm is sent once.
 *
 * @param array $post the refused post, empty for none
 * @return string HTML
 */
function pg_order_payments_file_script(array $post)
{
    $typed = array();

    foreach (array('payments_till', 'payments_date', 'payments_fee', 'payments_fee_category', 'payments_fee_tax_rate') as $name) {
        if (is_string($post[$name] ?? null)) {
            $typed[$name] = $post[$name];
        }
    }

    return '<script>
    (function () {
        var form = document.getElementById("order_payments_form");
        var body = document.getElementById("order_payments_body");
        var confirm = document.getElementById("order_payments_confirm");

        if (!form || !body || !confirm) { return; }

        var typed = ' . json_encode((object) $typed, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR) . ';
        var till = window.pgOrderPayments(body, confirm);

        Object.keys(typed).forEach(function (name) {
            if (form.elements[name]) { form.elements[name].value = typed[name]; }
        });

        if (typed.payments_fee) { form.elements["payments_fee"].dispatchEvent(new Event("input", { bubbles: true })); }
        till();

        var sent = false;
        form.addEventListener("submit", function (event) {
            if (sent) { event.preventDefault(); return; }
            sent = true;
        });
        window.addEventListener("pageshow", function () { sent = false; });
    })();
    </script>';
}
