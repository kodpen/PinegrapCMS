<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Shipping in bulk: "mark shipped" on the selected orders (edit_orders.php)
 * and the tracking-number CSV upload (import_shipments.php). Reading and
 * checking the file, the list an address is sent and the request a mark
 * sends are pure; the writes go through update_order(), the order screen's
 * own save, so a parcel entered in bulk is recorded, announced and mailed the
 * same way as one typed in by hand.
 *
 * Loaded by the two screens, not by functions.php.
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

/**
 * The column separator of a CSV line: of the comma, the semicolon (Excel
 * saves with semicolons in a Turkish locale) and the tab, the one the line
 * holds most outside quoted cells, else a comma (pg_csv_separator(), the
 * other importers' rule).
 *
 * @param  string $line the file's first line
 * @return string
 */
function pg_shipping_import_delimiter($line)
{
    return pg_csv_separator((string) $line);
}

/**
 * The single-byte encoding a cell that is not UTF-8 is read as: Windows-1254
 * where mbstring knows it, ISO-8859-9 otherwise (the two differ only in the
 * 0x80-0x9F range).
 *
 * @return string
 */
function pg_shipping_import_fallback_encoding()
{
    static $encoding = null;

    if ($encoding === null) {
        $known = array_map('strtolower', mb_list_encodings());
        $encoding = in_array('windows-1254', $known, true) ? 'Windows-1254' : 'ISO-8859-9';
    }

    return $encoding;
}

/**
 * The rows of a tracking-number CSV: order_number, number, carrier (the
 * carrier may be left out). A first row whose first cell is "order_number" is
 * the header and is skipped; blank lines are skipped; cells are trimmed and
 * lose the formula guard an export put on them (pg_csv_formula_unguard()). A
 * UTF-8 byte order mark at the start is stepped over before the first cell is
 * read, so a quoted first heading loses its quotes like any other. A cell
 * that is not UTF-8 is read as Excel's Turkish encoding (Windows-1254), so
 * 'Yurtiçi Kargo' saved by Excel in a Turkish locale names the carrier. A
 * row's line is the file line it starts on (a quoted cell may hold a line
 * break), so the result list can point at it.
 *
 * @param  resource $handle an open stream at the start of its first line
 *                          (pg_csv_open() gives one with LF line breaks)
 * @param  int      $limit  the most rows read; reading stops after it
 * @return array 'rows' => list of line, order_number, number, carrier;
 *               'more' => true when the file had rows past the limit
 */
function pg_shipping_import_read($handle, $limit)
{
    $out = array('rows' => array(), 'more' => false);

    $start = (int) ftell($handle);

    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        fseek($handle, $start);
    }

    $delimiter = pg_csv_read_separator($handle);

    $next_line = 1;
    $seen_row = false;
    $width = 0;

    while (($cells = pg_csv_row_read($handle, $delimiter, $width)) !== false) {

        $line = $next_line;
        $next_line += pg_csv_row_lines($cells);
        $width = $width ?: ((count($cells) > 1) ? count($cells) : 0);

        $cells = array_map(function ($cell) {
            $cell = (string) $cell;

            if (!mb_check_encoding($cell, 'UTF-8')) {
                $cell = mb_convert_encoding($cell, 'UTF-8', pg_shipping_import_fallback_encoding());
            }

            // A cell an order export guarded ('-…) reads back as it was.
            return pg_csv_formula_unguard(pg_shipping_import_trim($cell));
        }, (array) $cells);

        if (implode('', $cells) === '') {
            continue;
        }

        // The header is the first row that is not blank.
        if (!$seen_row && (strtolower($cells[0]) === 'order_number')) {
            $seen_row = true;
            continue;
        }

        $seen_row = true;

        if (count($out['rows']) >= $limit) {
            $out['more'] = true;
            break;
        }

        $out['rows'][] = array(
            'line'         => $line,
            'order_number' => $cells[0],
            'number'       => isset($cells[1]) ? $cells[1] : '',
            'carrier'      => isset($cells[2]) ? $cells[2] : '',
        );
    }

    return $out;
}

/**
 * A cell without the spaces at its edges, the invisible ones included: a
 * no-break space (U+00A0, U+2007, U+202F), a zero-width space or joiner
 * (U+200B-U+200D, U+2060) and a byte order mark (U+FEFF), which a cell copied
 * from a web page or a carrier's portal carries and trim() leaves on.
 *
 * @param  string $cell UTF-8
 * @return string
 */
function pg_shipping_import_trim($cell)
{
    $trimmed = preg_replace('/^[\s\x{00A0}\x{2007}\x{202F}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+|[\s\x{00A0}\x{2007}\x{202F}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+$/u', '', (string) $cell);

    return is_string($trimmed) ? $trimmed : trim((string) $cell);
}

/**
 * A tracking number as a statement upload's is looked up in the table
 * (pg_order_payments_file_find()): lower case, without spaces. The import
 * itself compares by pg_shipment_number_key().
 *
 * @param  string $number
 * @return string
 */
function pg_shipping_import_number_key($number)
{
    $key = preg_replace('/[\s\x{00A0}\x{2007}\x{202F}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', (string) $number);

    return mb_strtolower(is_string($key) ? $key : (string) $number);
}

/**
 * The rows of an uploaded tracking-number file (pg_shipping_import_read()),
 * opened with pg_csv_open() as the other importers open theirs: a file whose
 * line breaks are a lone CR reads line by line, and the byte order mark is
 * stepped over.
 *
 * @param  string $path  the uploaded file
 * @param  int    $limit the most rows read
 * @param  string $error set to why there is no answer (pg_csv_open())
 * @param  string $encoding the character set a person picked, '' for none
 * @param  array  $set   set to what the file was read as (pg_csv_read_state())
 * @return array|null as pg_shipping_import_read(); null when the file cannot
 *                    be opened, or its copy does not fit the temporary folder
 */
function pg_shipping_import_read_file($path, $limit, &$error = '', $encoding = '', &$set = null)
{
    $handle = pg_csv_open($path, $error, $encoding, $set);

    if (!$handle) {
        return null;
    }

    $read = pg_shipping_import_read($handle, $limit);

    fclose($handle);

    return $read;
}

/**
 * Why a row cannot be imported, or '' when it can. A number of a shape its
 * carrier does not use is not refused: like the order screen, the row is
 * saved with a format warning.
 *
 * @param  array  $row from pg_shipping_import_read()
 * @return string
 */
function pg_shipping_import_row_error($row)
{
    if ($row['order_number'] === '') {
        return lang('The order number is missing.');
    }

    // orders.order_number is a number column: MySQL compares '10045-1' or
    // '10045abc' by its numeric prefix and would find order 10045, and a
    // UTF-16 file's cells would read as one-digit order numbers.
    if (!preg_match('/^[0-9]{1,18}$/', $row['order_number'])) {
        return lang('An order number is made of digits only.');
    }

    // Carts and rows without an order number hold 0, so it would find
    // another customer's order.
    if (ltrim($row['order_number'], '0') === '') {
        return lang('No order has this order number.');
    }

    if ($row['number'] === '') {
        return lang('The tracking number is missing.');
    }

    if (mb_strlen($row['number']) > 100) {
        return lang('A tracking number cannot be longer than 100 characters.');
    }

    // Excel saves a long number it shows in scientific notation as shown
    // ('1.23457E+11'): the digits are lost, and the customer would be mailed
    // a number no carrier knows.
    if (preg_match('/^[0-9]+([.,][0-9]+)?E\+[0-9]+$/i', $row['number'])) {
        return lang('The spreadsheet shortened this tracking number. Format the column as text and save the file again.');
    }

    $refusal = pg_tracking_number_refusal($row['number']);

    if ($refusal !== '') {
        return $refusal;
    }

    if (($row['carrier'] !== '') && (pg_shipping_method_carrier($row['carrier']) === '')) {
        return lang('The carrier is not one the store knows.');
    }

    return '';
}

/**
 * The tracking_numbers list update_order() is sent for one address: the
 * numbers it has, then the rows' new ones. update_order() replaces the
 * address's list with what it is sent, so the numbers it has go back as they
 * are (plain, so each keeps its own carrier); a new one names its carrier
 * when the row gave one. A number the address has, or one an earlier row
 * added, is not added again (compared without regard to case, as the
 * shipment rows' unique key does, and without spaces: a re-upload that
 * spells a number with or without them would otherwise add a second parcel
 * and mail the customer again). The first row that names a bought label
 * nobody has reported yet is that parcel's report.
 *
 * @param  string[] $existing the address's numbers
 * @param  array    $rows     the order's valid rows
 * @param  string[] $labels   those of its numbers a label brought and nobody
 *                            has reported (pg_order_ship_mark_told())
 * @return array 'entries' => the list; 'status' => line => 'add' | 'present'
 *               | 'label'
 */
function pg_shipping_import_entries($existing, $rows, $labels = array())
{
    $out = array('entries' => array(), 'status' => array());

    $seen = array();
    $unreported = array_fill_keys(array_map('pg_shipment_number_key', (array) $labels), true);

    foreach ((array) $existing as $number) {
        $out['entries'][] = $number;
        $seen[pg_shipment_number_key($number)] = true;
    }

    foreach ($rows as $row) {

        $key = pg_shipment_number_key($row['number']);

        if (isset($seen[$key])) {
            $out['status'][$row['line']] = isset($unreported[$key]) ? 'label' : 'present';
            unset($unreported[$key]);
            continue;
        }

        $seen[$key] = true;

        $out['entries'][] = ($row['carrier'] !== '')
            ? array('number' => $row['number'], 'carrier' => $row['carrier'])
            : $row['number'];

        $out['status'][$row['line']] = 'add';
    }

    return $out;
}

/**
 * The numbers of an address whose parcels have left once a file is written,
 * as pg_shipping_sent_items() counts them: all but the bought labels nobody
 * has reported and the file does not name, which are still in the shop. One
 * bought before a pack was closed short stays: it is that pack's own box
 * (pg_shipping_sent_boxes()). Pure.
 *
 * @param  string[] $numbers  every number the address has once the file is
 *                            written
 * @param  string[] $named    the numbers the file reports
 * @param  array    $stored   pg_shipping_sent_parcels()
 * @param  int      $short_at order_packs.short_at, 0 without a short pack
 * @return string[]
 */
function pg_shipping_import_left_numbers($numbers, $named, $stored, $short_at)
{
    $named = array_fill_keys(array_map('pg_shipment_number_key', (array) $named), true);
    $waiting = array();

    foreach ((array) $stored as $row) {
        $key = pg_shipment_number_key($row['number']);

        if (!isset($named[$key]) && !pg_order_ship_mark_told(array($row))
            && (((int) $short_at === 0) || ((int) $row['created_at'] >= (int) $short_at))) {
            $waiting[$key] = true;
        }
    }

    $left = array();

    foreach ((array) $numbers as $number) {
        if (!isset($waiting[pg_shipment_number_key($number)])) {
            $left[] = $number;
        }
    }

    return $left;
}

/**
 * Why a number the address does not have is refused, by the labels bought
 * with it: the order's own label was cancelled, or a label in use belongs to
 * another customer's order, whose parcel this customer would be mailed. Two
 * orders of one customer may leave in one box, so that is taken; a cancelled
 * label of another order says nothing, since carriers use numbers again. Pure.
 *
 * @param  array $order  orders row: id, contact_id, billing_email_address
 * @param  array $labels the labels with the number: order_id, state and
 *                       their order's contact_id, billing_email_address
 * @return string '', 'cancelled' or 'other'
 */
function pg_shipping_import_label_error($order, $labels)
{
    $own = '';
    $other = '';
    $email = mb_strtolower(trim((string) $order['billing_email_address']));

    foreach ((array) $labels as $label) {
        $active = ((string) $label['state'] === 'active');

        if ((int) $label['order_id'] === (int) $order['id']) {
            if ($active) {
                return '';
            }

            $own = 'cancelled';
        } elseif ($active) {
            if ((((int) $order['contact_id'] > 0) && ((int) $order['contact_id'] === (int) $label['contact_id']))
                || (($email !== '') && ($email === mb_strtolower(trim((string) $label['billing_email_address']))))) {
                return '';
            }

            $other = 'other';
        }
    }

    return ($own !== '') ? $own : $other;
}

/**
 * The labels bought with the numbers of a file, read together: the label
 * table has no index on the number alone, so a read a row would scan it for
 * each. Return labels are left out, they bring a parcel back.
 *
 * @param  array $rows valid rows of the file
 * @return array pg_shipment_number_key() => list for
 *               pg_shipping_import_label_error()
 */
function pg_shipping_import_labels($rows)
{
    if (!$rows || !pg_shipment_labels_ready()) {
        return array();
    }

    $numbers = array();

    foreach ($rows as $row) {
        $numbers[$row['number']] = true;
        $numbers[pg_shipping_import_number_key($row['number'])] = true;
        $numbers[pg_shipment_number_key($row['number'])] = true;
    }

    $found = array();

    foreach (array_chunk(array_keys($numbers), 1000) as $chunk) {
        $labels = db_items(
            "SELECT shipment_labels.number, shipment_labels.order_id, shipment_labels.state,
                orders.contact_id, orders.billing_email_address
            FROM shipment_labels
            INNER JOIN orders ON orders.id = shipment_labels.order_id
            WHERE (shipment_labels.is_return = 0)
                AND shipment_labels.number IN ('" . implode("', '", array_map('e', array_map('strval', $chunk))) . "')");

        foreach (is_array($labels) ? $labels : array() as $label) {
            $found[pg_shipment_number_key($label['number'])][] = $label;
        }
    }

    return $found;
}

/**
 * One address's part of the update_order() request a bulk "mark shipped"
 * sends: the customer is told ('shipped' true), the ship date is today, the
 * delivery date goes back as it is (update_order() writes the two together
 * and one sent alone blanks the other), and every line is shipped in full, one
 * the shop holds a part of as far as it does, so
 * the Unshipped filter, the shipping report and the dashboard read the order
 * as shipped. What a pack closed short left out of its box waits for the next
 * mark (pg_shipping_mark_items()). No tracking numbers: the address's list stays as it is, and a
 * mark without a number is no parcel, so the order does not count as shipped
 * for the customer's cancel gate (pg_order_parcels_left()).
 *
 * @param  array  $recipient ship_tos row: id, ship_date, delivery_date, and
 *                           pack (pg_shipping_sent_pack()) where it has one
 * @param  array  $items     the address's order_items rows, as
 *                           pg_shipping_mark_items() takes them
 * @param  string $today     Y-m-d
 * @return array
 */
function pg_shipping_bulk_mark_recipient($recipient, $items, $today)
{
    return array(
        'id'            => (int) $recipient['id'],
        'shipped'       => true,
        'ship_date'     => (string) $today,
        'delivery_date' => (string) $recipient['delivery_date'],
        'items'         => pg_shipping_mark_items($items, $recipient['pack'] ?? null),
    );
}

/**
 * The items part of a mark without a parcel of its own. After a pack closed
 * short it counts what is in the box; the rest is counted by a mark made once
 * the box is counted, when the missing pieces leave. Any other address ships
 * every line in full, one the shop holds a part of as far as it does. Pure.
 *
 * @param  array      $items as pg_shipping_sent_items() takes them;
 *                           product_id and components only with a short pack
 * @param  array|null $pack  pg_shipping_sent_pack(), or null
 * @param  bool       $rest  false never counts the rest: a report that may be
 *                           the same box told again, so a line that has a
 *                           shipped quantity (show_shipped_quantity) keeps it
 * @return array as pg_shipping_full_items()
 */
function pg_shipping_mark_items($items, $pack, $rest = true)
{
    $left_out = pg_shipping_mark_left_out($items, $pack);
    $sent = pg_shipping_full_items($items, ($rest && pg_shipping_mark_box_counted($items, $left_out)) ? array() : $left_out);

    if ($rest) {
        return $sent;
    }

    // What came in since the first report is in no box it could tell of.
    foreach (array_values((array) $items) as $i => $item) {
        if (!empty($item['show_shipped_quantity']) && ($sent[$i]['shipped_quantity'] > (int) $item['shipped_quantity'])) {
            $sent[$i]['shipped_quantity'] = (int) $item['shipped_quantity'];
        }
    }

    return $sent;
}

/**
 * The units of each line that are not in the box of a pack closed short;
 * none for any other pack, or for one closed with an empty box. Pure.
 *
 * @param  array      $items as pg_shipping_mark_items() takes them
 * @param  array|null $pack
 * @return array order_items.id => units
 */
function pg_shipping_mark_left_out($items, $pack)
{
    if (!$pack || !$pack['short'] || ((int) $pack['scanned'] <= 0)) {
        return array();
    }

    foreach ((array) $items as $i => $item) {
        $items[$i]['quantity'] = max(0, (int) $item['quantity'] - (int) ($item['refunded'] ?? 0));
    }

    return pg_shipping_sent_left_out($items, $pack['missing']);
}

/**
 * Whether the lines count everything but what was left out of the box. Pure.
 *
 * @param  array $items
 * @param  array $left_out pg_shipping_mark_left_out()
 * @return bool
 */
function pg_shipping_mark_box_counted($items, $left_out)
{
    foreach (pg_shipping_full_items($items, $left_out) as $i => $line) {
        if ($line['shipped_quantity'] > (int) (array_values((array) $items)[$i]['shipped_quantity'] ?? 0)) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a mark now would count the rest of a pack closed short: its box is
 * counted already and pieces are left. Whoever marks has to have seen that:
 * the second of two people who mark the same box would count pieces that are
 * still in the shop and mail the customer again. Pure.
 *
 * @param  array      $items as pg_shipping_mark_items() takes them
 * @param  array|null $pack
 * @return bool
 */
function pg_shipping_mark_rest($items, $pack)
{
    $left_out = pg_shipping_mark_left_out($items, $pack);

    return $left_out && pg_shipping_bulk_mark_left($items) && pg_shipping_mark_box_counted($items, $left_out);
}

/**
 * The items part of an update_order() recipient that ships every line in
 * full: each line's shipped quantity is its quantity, less what was refunded
 * before it was sent. A quantity counted before is never lowered. A line the
 * shop holds a part of counts no more than that.
 *
 * @param  array $items    order_items rows: id, quantity, and where known
 *                         shipped_quantity, refunded (before sending,
 *                         pg_pack_items_refunded()) and held
 *                         (pg_units_held_lines())
 * @param  array $left_out order_items.id => units that stay behind
 * @return array list of id, shipped_quantity, and waits on a line that is
 *               short: its units that are not in the shop yet
 */
function pg_shipping_full_items($items, $left_out = array())
{
    $out = array();

    foreach ((array) $items as $item) {
        $ordered = (int) $item['quantity'] - (int) ($item['refunded'] ?? 0);
        $out[] = pg_shipping_held_line($item, $ordered, max((int) ($item['shipped_quantity'] ?? 0), $ordered - (int) ($left_out[(int) $item['id']] ?? 0)));
    }

    return $out;
}

/**
 * One line of a report: the units it counts, cut to what the shop holds of a
 * line that is short. Pure.
 *
 * @param  array $item    id, shipped_quantity, held (pg_units_held_lines(),
 *                        only on a line that is short)
 * @param  int   $ordered its units less those refunded before they were sent
 * @param  int   $units   what the report would count of it
 * @return array id, shipped_quantity, and waits on a line that is short
 */
function pg_shipping_held_line($item, $ordered, $units)
{
    $line = array('id' => (int) $item['id'], 'shipped_quantity' => (int) $units);

    if (isset($item['held'])) {
        $line['shipped_quantity'] = max((int) ($item['shipped_quantity'] ?? 0), min($line['shipped_quantity'], (int) $item['held']));

        if ($line['shipped_quantity'] < (int) $ordered) {
            $line['waits'] = (int) $ordered - $line['shipped_quantity'];
        }
    }

    return $line;
}

/**
 * The items part of an update_order() recipient for a parcel somebody
 * reports (the tracking number file, POST /orders/{id}/shipment): each line
 * of the address in full, a gift card, a download and a bundle like any
 * other, less the pieces a pack closed "Short" left out of its box and
 * those refunded before they were sent. A quantity counted before is never
 * lowered, and a line the shop holds a part of counts no more than that.
 *
 * The rest of a short pack is counted with the second parcel recorded since
 * the pack was closed (pg_shipping_sent_boxes()). A parcel told again, or a
 * number put in the place of another, counts nothing more once a line of the
 * address is counted. Read and written under the order's ship mark lock, so
 * a report sent twice at once counts a line once. Pure.
 *
 * @param  array      $items   order_items rows: id, quantity,
 *                             shipped_quantity, product_id, components (rows:
 *                             product_id, quantity per bundle), refunded
 *                             (before sending, none without it), held
 *                             (pg_units_held_lines()), show_shipped_quantity
 * @param  array      $numbers every number the address has once the report is
 *                             written; none counts nothing
 * @param  array      $stored  the address's parcels before it: number,
 *                             source, created_at, counted (a label older
 *                             than what the software counted of a line)
 * @param  array|null $pack    pg_shipping_sent_pack(), or null
 * @return array as pg_shipping_full_items()
 */
function pg_shipping_sent_items($items, $numbers, $stored, $pack)
{
    $keys = array_values(array_unique(array_filter(array_map('pg_shipment_number_key', (array) $numbers), 'strlen')));

    if (!$keys) {
        return array();
    }

    $by_key = array();
    $told = 0;

    foreach ((array) $stored as $row) {
        $key = pg_shipment_number_key($row['number'] ?? '');

        if ($key !== '') {
            $by_key[$key] = $row;
            $told += pg_order_ship_mark_told(array($row)) ? 1 : 0;
        }
    }

    foreach ((array) $items as $i => $item) {
        $items[$i]['quantity'] = max(0, (int) $item['quantity'] - (int) ($item['refunded'] ?? 0));
    }

    $short_at = $pack ? (int) $pack['short_at'] : 0;
    $rest = ($short_at > 0) && (pg_shipping_sent_boxes($keys, $by_key, $short_at) > 1);
    $left_out = array();
    $keep = false;

    if ($pack && $pack['short'] && ((int) $pack['scanned'] > 0)) {
        $left_out = $rest ? array() : pg_shipping_sent_left_out($items, $pack['missing']);
    } else {
        $added = false;

        foreach ($keys as $key) {
            // A bought label leaves the shop only now. After a short pack its
            // box may be the one counted already: the boxes above decide.
            $label = isset($by_key[$key]) && !pg_order_ship_mark_told(array($by_key[$key]));
            // One bought before a line was counted is on the box counted then.
            $label = $label && empty($by_key[$key]['counted']);
            $added = $added || !isset($by_key[$key]) || ($label && ($short_at === 0));
        }

        // A 0 recorded for goods that were not in is a count too.
        $counted = array_sum(array_map('intval', array_merge(array_column((array) $items, 'shipped_quantity'), array_column((array) $items, 'show_shipped_quantity')))) > 0;
        $keep = $counted && !$rest && (!$added || (count($keys) <= $told));
    }

    $out = array();

    foreach ((array) $items as $item) {
        $id = (int) $item['id'];
        $before = (int) $item['shipped_quantity'];
        $sent = (int) $item['quantity'] - (isset($left_out[$id]) ? $left_out[$id] : 0);

        $out[] = pg_shipping_held_line($item, (int) $item['quantity'], $keep ? $before : max($before, $sent));
    }

    return $out;
}

/**
 * How many of an address's numbers are boxes that left since its pack was
 * closed short: those recorded since, or recorded by the report itself. A
 * label bought before the close is the pack's own box, one however many were
 * bought; a parcel the customer was told of before it is none. Pure.
 *
 * @param  string[] $keys     pg_shipment_number_key() of each number
 * @param  array    $by_key   the stored parcels by the same key: number,
 *                            source, created_at
 * @param  int      $short_at order_packs.short_at
 * @return int
 */
function pg_shipping_sent_boxes($keys, $by_key, $short_at)
{
    $boxes = 0;
    $label_before = 0;

    foreach ($keys as $key) {
        if (!isset($by_key[$key]) || ((int) ($by_key[$key]['created_at'] ?? 0) >= (int) $short_at)) {
            $boxes++;
        } elseif (!pg_order_ship_mark_told(array($by_key[$key]))) {
            $label_before = 1;
        }
    }

    return $boxes + $label_before;
}

/**
 * The pieces of each product in one unit of an order line. Pure.
 *
 * @param  array $item product_id, components
 * @return array product_id => pieces
 */
function pg_shipping_sent_line_pieces($item)
{
    $pieces = array();

    foreach (!empty($item['components']) ? $item['components'] : array(array('product_id' => $item['product_id'], 'quantity' => 1)) as $part) {
        $id = (int) $part['product_id'];
        $pieces[$id] = ($pieces[$id] ?? 0) + max(1, (int) $part['quantity']);
    }

    return $pieces;
}

/**
 * The units of each order line a short pack left out. A pack counts by
 * product, so of two lines of one product the last stays short; a bundle
 * that misses a component is left out whole. Pure.
 *
 * @param  array $items   as pg_shipping_sent_items() takes them
 * @param  array $missing product_id => units (pg_pack_missing_decode()), 0 for
 *                        the products that are gone
 * @return array order_items.id => units, only the lines that miss some
 */
function pg_shipping_sent_left_out($items, $missing)
{
    $out = array();

    foreach (array_reverse((array) $items) as $item) {
        $parts = pg_shipping_sent_line_pieces($item);
        $units = 0;

        foreach ($parts as $id => $each) {
            $units = max($units, (int) ceil((isset($missing[$id]) ? (int) $missing[$id] : 0) / $each));
        }

        $units = min($units, (int) $item['quantity']);

        if ($units <= 0) {
            continue;
        }

        foreach ($parts as $id => $each) {
            if (isset($missing[$id])) {
                $missing[$id] = max(0, (int) $missing[$id] - $units * $each);
            }
        }

        $out[(int) $item['id']] = $units;
    }

    return $out;
}

/**
 * What pg_shipping_sent_items() asks of an address's pack, the one not packed
 * yet or else the last, or null when the address was never packed on the Pack
 * screen.
 *
 * @param  int $ship_to_id
 * @return array|null short (closed short and not opened again), short_at,
 *                    scanned, missing (product_id => units, less what was
 *                    refunded since)
 */
function pg_shipping_sent_pack($ship_to_id)
{
    if (!pg_schema_has('order_packs')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    $packs = pg_pack_rows(array($ship_to_id))[(int) $ship_to_id] ?? array();
    $row = pg_pack_rows_unfinished($packs) ?: end($packs);

    if (!$row) {
        return null;
    }

    // What a packed one left for a further parcel is not missing from it.
    $missing = ($row['status'] === PG_PACK_PACKED) ? array() : pg_pack_missing_decode($row['missing']);

    if ($missing) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
        $pack = pg_pack_read(array('ship_to_id' => (int) $ship_to_id, 'order_id' => 0, 'wave_id' => 0));
        $closed = $missing;
        $missing = pg_pack_missing_now($missing, $pack['lines']);

        // The pack's lines take its box as counted among the units sent. While
        // it is not, what was refunded since the close tells what is missing.
        $since = $missing ? pg_shipping_refunded_since($ship_to_id, (int) $row['short_at']) : array();

        if ($since) {
            $after = pg_shipping_missing_after($closed, array_column($since, 'units', 'id'), array_column($since, 'parts', 'id'));

            foreach ($missing as $id => $units) {
                $missing[$id] = min($units, $after[$id] ?? 0);
            }

            $missing = array_filter($missing);
        }
    }

    return array(
        'short'    => ((int) $row['status'] === PG_PACK_SHORT),
        'short_at' => (int) $row['short_at'],
        'scanned'  => (int) $row['scanned'],
        'missing'  => $missing,
    );
}

/**
 * What a short pack misses once units were refunded since it was closed: they
 * were among the missing. Pure.
 *
 * @param  array $missing product_id => units, as the pack was closed
 * @param  array $units   order_items.id => units refunded since
 * @param  array $parts   order_items.id => product_id => pieces in one unit
 * @return array product_id => units
 */
function pg_shipping_missing_after($missing, $units, $parts)
{
    foreach ($units as $line_id => $count) {
        foreach ($parts[$line_id] ?? array() as $id => $each) {
            if (isset($missing[$id])) {
                $missing[$id] = (int) $missing[$id] - (int) $count * (int) $each;
            }
        }
    }

    return array_filter($missing, function ($left) {
        return $left > 0;
    });
}

/**
 * The lines of an address with units refunded, before they were sent, after
 * a time.
 *
 * @param  int $ship_to_id
 * @param  int $since      unix time
 * @return array list of id, units, parts (product_id => pieces in one unit)
 */
function pg_shipping_refunded_since($ship_to_id, $since)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');

    $order_id = (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . (int) $ship_to_id . "'");
    $notes = array_filter(pg_orders_refund_notes(array($order_id))[$order_id] ?? array(), function ($note) use ($since) {
        return $note['at'] > (int) $since;
    });

    if (!$notes) {
        return array();
    }

    $items = (array) db_items("SELECT id, quantity FROM order_items WHERE ship_to_id = '" . (int) $ship_to_id . "' ORDER BY id");
    $out = array();

    foreach (pg_shipping_sent_lines_parts(pg_pack_items_refunded($items, $ship_to_id)) as $item) {
        $units = min((int) $item['refunded'], array_sum(array_map(function ($note) use ($item) {
            return $note['lines'][(int) $item['id']] ?? 0;
        }, $notes)));

        if ($units > 0) {
            $out[] = array('id' => (int) $item['id'], 'units' => $units, 'parts' => pg_shipping_sent_line_pieces($item));
        }
    }

    return $out;
}

/**
 * Order lines with what a pack counts them by: product_id (0 for a product
 * deleted since the sale) and the components of a bundle.
 *
 * @param  array $items order_items rows: id
 * @return array the rows with product_id, components (rows: product_id,
 *               quantity per bundle)
 */
function pg_shipping_sent_lines_parts(array $items)
{
    if (!$items) {
        return array();
    }

    $ids = array_map('intval', array_column($items, 'id'));
    $products = array_column((array) db_items(
        "SELECT order_items.id, products.id AS product_id
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(',', $ids) . ")"), 'product_id', 'id');
    $components = pg_pick_pack_goods(pg_pick_pack_bundle_components($ids));

    foreach ($items as $i => $item) {
        $items[$i]['product_id'] = (int) ($products[(int) $item['id']] ?? 0);
        $items[$i]['components'] = array();

        foreach ($components[(int) $item['id']] ?? array() as $part) {
            $items[$i]['components'][] = array(
                'product_id' => ($part['catalog_id'] !== null) ? (int) $part['product_id'] : 0,
                'quantity'   => (int) $part['quantity'],
            );
        }
    }

    return $items;
}

/**
 * pg_shipping_sent_items() of one address, read from the database. The caller
 * holds the order's ship mark lock.
 *
 * @param  int      $order_id
 * @param  int      $ship_to_id
 * @param  string[] $numbers every number the address has once the report is
 *                           written
 * @return array as pg_shipping_full_items()
 */
function pg_shipping_sent_items_read($order_id, $ship_to_id, $numbers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    $items = (array) db_items(
        "SELECT id, quantity, shipped_quantity, show_shipped_quantity FROM order_items
        WHERE ship_to_id = '" . (int) $ship_to_id . "' AND order_id = '" . (int) $order_id . "'
        ORDER BY id");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');
    $items = pg_units_held_lines(pg_shipping_sent_lines_parts(pg_pack_items_refunded($items, $ship_to_id)), $ship_to_id);

    $parcels = pg_shipping_sent_parcels($ship_to_id);
    $marks = $parcels ? array_column(pg_units_left_marks($order_id, $ship_to_id), 'at') : array();

    foreach ($marks ? $parcels : array() as $i => $parcel) {
        $parcels[$i]['counted'] = (int) $parcel['created_at'] <= max($marks);
    }

    return pg_shipping_sent_items($items, $numbers, $parcels, pg_shipping_sent_pack($ship_to_id));
}

/**
 * The parcels an address has, as pg_shipping_sent_items() and
 * pg_order_ship_report_new() read them.
 *
 * @param  int $ship_to_id
 * @return array list of number, source, created_at, carrier (null before the
 *               parcel columns)
 */
function pg_shipping_sent_parcels($ship_to_id)
{
    $columns = pg_shipment_rows_ready() ? 'source, created_at, carrier' : "'' AS source, 0 AS created_at, NULL AS carrier";

    return (array) db_items("SELECT number, " . $columns . " FROM shipping_tracking_numbers WHERE ship_to_id = '" . (int) $ship_to_id . "' ORDER BY id");
}

/**
 * The update_order() recipient an import sends for an address it adds a
 * number to: the address's whole list (pg_shipping_import_entries()), the
 * e-mail switch, and the lines the parcel counts as sent, so the Unshipped
 * filter, the shipping report and the dashboard read the order as shipped
 * unless a short pack left some out. An address without a ship date gets today's, with its delivery date sent back as it is, because
 * update_order() writes the two together; one with a ship date keeps it.
 *
 * @param  array  $recipient ship_tos row: id, ship_date, delivery_date
 * @param  array  $entries   the tracking_numbers list
 * @param  array  $items     pg_shipping_sent_items_read()
 * @param  bool   $notify    whether the customer gets the shipping e-mail
 * @param  string $today     Y-m-d
 * @return array
 */
function pg_shipping_import_request($recipient, $entries, $items, $notify, $today)
{
    $request = array(
        'id'               => (int) $recipient['id'],
        'shipped'          => (bool) $notify,
        'tracking_numbers' => $entries,
        'items'            => $items,
    );

    if (in_array((string) $recipient['ship_date'], array('', '0000-00-00'), true)) {
        $request['ship_date'] = (string) $today;
        $request['delivery_date'] = (string) $recipient['delivery_date'];
    }

    return $request;
}

/**
 * What a mark reads of an address's lines beside their quantities: what was
 * refunded before it was sent, what the shop holds of a line that is short,
 * and for a pack closed short what the pack counts them by.
 *
 * @param  array      $items      the address's order_items rows: id, quantity,
 *                                shipped_quantity, show_shipped_quantity
 * @param  int        $ship_to_id
 * @param  array|null $pack       pg_shipping_sent_pack()
 * @param  array|null $units      the order's lines (pg_orders_units_to_send()),
 *                                for a screen that read them; null reads now
 * @return array the rows as pg_shipping_mark_items() takes them
 */
function pg_shipping_mark_lines(array $items, $ship_to_id, $pack, $units = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');
    $items = pg_units_held_lines(pg_pack_items_refunded($items, $ship_to_id, $units), $ship_to_id, $units);

    return ($pack && $pack['short']) ? pg_shipping_sent_lines_parts($items) : $items;
}

/**
 * The recipients part of a bulk "mark shipped" update_order() request: the
 * addresses that still have a line to ship (pg_shipping_bulk_mark_recipient()).
 * An address shipped in full before is left out, so its ship date stays and
 * the shipping e-mail does not name it as shipped again.
 *
 * @param  array  $recipients ship_tos rows, as
 *                            pg_shipping_bulk_mark_recipient() takes them
 * @param  array  $items      ship_tos id => its order_items rows: id,
 *                            quantity, shipped_quantity
 * @param  string $today      Y-m-d
 * @return array
 */
function pg_shipping_bulk_mark_request($recipients, $items, $today)
{
    $request = array();

    foreach ((array) $recipients as $recipient) {

        $lines = isset($items[$recipient['id']]) ? $items[$recipient['id']] : array();

        if (pg_shipping_bulk_mark_left($lines)) {
            $request[] = pg_shipping_bulk_mark_recipient($recipient, $lines, $today);
        }
    }

    return $request;
}

/**
 * Whether any of the lines still has something to ship; what was refunded
 * before it was sent is not, nor are units that are not in the shop yet
 * (pg_shipping_mark_waits()): a mark would tell the customer of a parcel that
 * left before, or of none.
 *
 * @param  array $items order_items rows: quantity, shipped_quantity, and
 *                      where known refunded (before sending) and held
 *                      (pg_units_held_lines())
 * @return bool
 */
function pg_shipping_bulk_mark_left($items)
{
    foreach ((array) $items as $item) {
        if (((int) $item['quantity'] - (int) ($item['refunded'] ?? 0) > (int) $item['shipped_quantity']) && !pg_shipping_mark_waits($item)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether all the shop holds of a line that is short is counted: the rest is
 * sent when it comes in. So is a line sold on pre-order of which nothing is
 * here, counted or not. Pure.
 *
 * @param  array $item as pg_shipping_bulk_mark_left() takes it
 * @return bool
 */
function pg_shipping_mark_waits($item)
{
    return isset($item['held']) && ((int) $item['held'] <= (int) $item['shipped_quantity']);
}

/**
 * Why the bulk mark leaves an order alone, or '' to mark it: a cancelled
 * order, a cart that was never ordered, an order with nothing to ship to, one
 * that already has a tracking number (its customer was told when the number
 * went in), and one whose lines are all shipped already (marked before, or
 * shipped on the order screen); a second mark would mail the customer again.
 *
 * @param  string $status        orders.status
 * @param  int    $address_count the order's ship_tos rows
 * @param  bool   $has_parcel    a parcel of the order left
 * @param  bool   $left          pg_shipping_bulk_mark_left() over its lines
 * @return string '', 'cancelled', 'incomplete', 'no_address', 'shipped' or
 *                'shipped_in_full'
 */
function pg_shipping_bulk_mark_skip($status, $address_count, $has_parcel, $left)
{
    if ($status === 'cancelled') {
        return 'cancelled';
    }

    if ($status === 'incomplete') {
        return 'incomplete';
    }

    if ((int) $address_count <= 0) {
        return 'no_address';
    }

    if ($has_parcel) {
        return 'shipped';
    }

    if (!$left) {
        return 'shipped_in_full';
    }

    return '';
}

/**
 * The valid rows grouped by the order they name, so an order is written once
 * with all of its new numbers and its customer is mailed once. The key is the
 * number without leading zeros: orders.order_number is a number column, so
 * '010045' finds order 10045 too.
 *
 * @param  array $rows valid rows from pg_shipping_import_read()
 * @return array order number => its rows, in the file's order
 */
function pg_shipping_import_orders($rows)
{
    $orders = array();

    foreach ((array) $rows as $row) {

        $key = ltrim((string) $row['order_number'], '0');

        $orders[($key === '') ? '0' : $key][] = $row;
    }

    return $orders;
}

/**
 * Reads the uploaded file, writes each order's numbers and returns the result
 * list as HTML.
 *
 * @param  string $path      the uploaded file
 * @param  bool   $notify    whether customers get the shipping e-mail
 * @param  int    $max_rows
 * @param  string $encoding  the character set a person picked, '' for none
 * @return string
 */
function pg_shipping_import_run($path, $notify, $max_rows, $encoding = '')
{
    $read = pg_shipping_import_read_file($path, $max_rows, $open_error, $encoding, $set);

    if ($read === null) {
        return '<div class="alert theme-danger">' . h(pg_csv_open_message($open_error, $set)) . '</div>';
    }

    // line => array(class, message[, 'sent']); rows are listed in the file's order.
    $results = array();

    $valid = array();

    foreach ($read['rows'] as $row) {

        $error = pg_shipping_import_row_error($row);

        if ($error !== '') {
            $results[$row['line']] = array('danger', $error);
            continue;
        }

        $valid[] = $row;
    }

    $orders = pg_shipping_import_orders($valid);
    $labels = pg_shipping_import_labels($valid);

    require_once(PG_FUNCTIONS_DIR . '/update_order.php');

    $counts = array('added' => 0, 'sent' => 0, 'present' => 0, 'failed' => 0);

    foreach ($orders as $order_number => $rows) {

        $outcome = pg_shipping_import_order($order_number, $rows, $notify, $labels);

        foreach ($rows as $row) {
            $results[$row['line']] = $outcome[$row['line']];
        }
    }

    foreach ($results as $result) {
        if (isset($result[2])) {
            $counts['sent']++;
        } elseif ($result[0] === 'success' || $result[0] === 'warning') {
            $counts['added']++;
        } elseif ($result[0] === 'secondary') {
            $counts['present']++;
        } else {
            $counts['failed']++;
        }
    }

    if ($counts['added'] > 0) {
        log_activity(lang(array(
            'string' => '{var:1} tracking number(s) were imported from a CSV file',
            'vars'   => array(pg_format_number($counts['added'], 0)),
        )));
    }

    if ($counts['sent'] > 0) {
        log_activity(lang(array(
            'string' => '{var:1} bought label(s) were marked as sent from a CSV file',
            'vars'   => array(pg_format_number($counts['sent'], 0)),
        )));
    }

    $output_rows = '';

    foreach ($read['rows'] as $row) {

        $result = $results[$row['line']];
        $output_result = '<span class="badge theme-' . $result[0] . ' text-wrap text-start" style="word-break: normal">' . h($result[1]) . '</span>';

        // On a phone the carrier and the result stand under the number: the
        // result was behind a sideways scroll there.
        $output_rows .= '
            <tr>
                <td class="text-end">' . h($row['line']) . '</td>
                <td>' . h($row['order_number']) . '</td>
                <td><span class="text-break">' . h($row['number']) . '</span>
                    <div class="md:d-none">' . (($row['carrier'] !== '') ? '<div class="pg-text-meta">' . h($row['carrier']) . '</div>' : '') . $output_result . '</div>
                </td>
                <td class="d-none md:d-table-cell">' . h($row['carrier']) . '</td>
                <td class="d-none md:d-table-cell">' . $output_result . '</td>
            </tr>';
    }

    $output = '
        <div class="alert theme-info">
            ' . h(lang(array(
                'string' => 'Added: {var:1}. Already on the order: {var:2}. Not imported: {var:3}.',
                'vars'   => array(pg_format_number($counts['added'], 0), pg_format_number($counts['present'], 0), pg_format_number($counts['failed'], 0)),
            ))) . (($counts['sent'] > 0) ? ' ' . h(lang(array(
                'string' => 'Bought labels marked as sent: {var:1}.',
                'vars'   => array(pg_format_number($counts['sent'], 0)),
            ))) : '') . '
        </div>';

    if (pg_csv_read_text($set) !== '') {
        $output .= '
        <p class="small mb-2"><i class="bi bi-fonts me-1" aria-hidden="true"></i>' . h(pg_csv_read_text($set)) . '</p>';
    }

    if ($read['more']) {
        $output .= '
        <div class="alert theme-warning">' . h(lang(array(
            'string' => 'Only the first {var:1} rows were read. Please upload the rest in another file.',
            'vars'   => array(pg_format_number($max_rows, 0)),
        ))) . '</div>';
    }

    if ($output_rows === '') {
        return $output . '<div class="alert theme-warning">' . h(lang('The file has no rows.')) . '</div>';
    }

    return $output . '
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th class="text-end">' . h(lang('Row')) . '</th>
                        <th>' . h(lang('Order Number')) . '</th>
                        <th>' . h(lang('Tracking Number')) . '</th>
                        <th class="d-none md:d-table-cell">' . h(lang('Shipping carrier')) . '</th>
                        <th class="d-none md:d-table-cell">' . h(lang('Result')) . '</th>
                    </tr>
                </thead>
                <tbody>' . $output_rows . '
                </tbody>
            </table>
        </div>';
}

/**
 * Adds one order's rows to its address.
 *
 * @param  string $order_number
 * @param  array  $rows   the order's valid rows
 * @param  bool   $notify
 * @param  array  $labels pg_shipping_import_labels() of the file
 * @return array line => array(badge class, message), and 'sent' behind them
 *               for a row that reported a bought label
 */
function pg_shipping_import_order($order_number, $rows, $notify, $labels = array())
{
    $refuse = function ($message) use ($rows) {
        $out = array();
        foreach ($rows as $row) {
            $out[$row['line']] = array('danger', $message);
        }
        return $out;
    };

    $order = db_item("SELECT id, status, contact_id, billing_email_address FROM orders WHERE order_number = '" . e($order_number) . "' LIMIT 1");

    if (!$order) {
        return $refuse(lang('No order has this order number.'));
    }

    if ($order['status'] === 'cancelled') {
        return $refuse(lang('This order was cancelled, so a shipment cannot be recorded against it.'));
    }

    if ($order['status'] === 'incomplete') {
        return $refuse(lang('This order was never completed.'));
    }

    $recipients = db_items("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order['id'] . "' ORDER BY id");

    if (count($recipients) === 0) {
        return $refuse(lang('This order has no shipping address, so there is nothing to ship.'));
    }

    if (count($recipients) > 1) {
        return $refuse(lang('This order ships to more than one address. Enter its tracking numbers on the order screen.'));
    }

    // The numbers are read, added to, written back whole and mailed as one
    // step: a second file or the API may be at the same order, and its number
    // would be dropped from the list or the customer mailed twice.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    if (!pg_order_ship_mark_lock((int) $order['id'])) {
        return $refuse(lang('This order is being shipped by somebody else at this moment. Import its row again.'));
    }

    $out = pg_shipping_import_order_write($order, $recipients[0], $rows, $notify, $labels);
    pg_order_ship_mark_unlock((int) $order['id']);

    return ($out === null) ? $refuse(lang('The tracking numbers could not be saved.')) : $out;
}

/**
 * Writes the rows of pg_shipping_import_order(), which holds the order's ship
 * mark lock meanwhile. The state is read here: a wait for the lock may have
 * ended with the order cancelled, its dates changed or the numbers on it.
 *
 * A row that names a bought label reports its parcel as sent: the address's
 * lines are counted and the customer mailed when the report is news
 * (pg_order_ship_report_new()), and the label counts as reported from then
 * on, so the file loaded again finds a number the order has.
 *
 * @param  array $order     orders row: id, contact_id, billing_email_address
 * @param  array $recipient ship_tos row: id
 * @param  array $rows      the order's valid rows
 * @param  bool  $notify
 * @param  array $labels    pg_shipping_import_labels() of the file
 * @return array|null as pg_shipping_import_order(); null when nothing could
 *                    be saved
 */
function pg_shipping_import_order_write($order, $recipient, $rows, $notify, $labels = array())
{
    if (db_value("SELECT status FROM orders WHERE id = '" . (int) $order['id'] . "'") === 'cancelled') {
        $message = lang('This order was cancelled, so a shipment cannot be recorded against it.');

        return array_fill_keys(array_column($rows, 'line'), array('danger', $message));
    }

    $recipient = db_item("SELECT id, ship_date, delivery_date FROM ship_tos WHERE id = '" . (int) $recipient['id'] . "'");

    if (!is_array($recipient)) {
        return null;
    }

    $stored = pg_shipping_sent_parcels($recipient['id']);
    $existing = array();
    $unreported = array();
    $has = array();

    foreach ($stored as $parcel) {
        if (trim($parcel['number']) !== '') {
            $existing[] = $parcel['number'];
            $has[pg_shipment_number_key($parcel['number'])] = true;

            if (!pg_order_ship_mark_told(array($parcel))) {
                $unreported[pg_shipment_number_key($parcel['number'])] = $parcel['number'];
            }
        }
    }

    $out = array();

    foreach ($rows as $i => $row) {
        $key = pg_shipment_number_key($row['number']);
        $error = (isset($has[$key]) || !isset($labels[$key])) ? '' : pg_shipping_import_label_error($order, $labels[$key]);

        if ($error !== '') {
            $out[$row['line']] = array('danger', ($error === 'cancelled')
                ? lang('The shipping label with this number was cancelled.')
                : lang('This is the number of another order\'s shipping label.'));
            unset($rows[$i]);
        }
    }

    $entries = pg_shipping_import_entries($existing, $rows, $unreported);
    $added = array();
    $sent = array();

    foreach ($rows as $row) {
        $status = $entries['status'][$row['line']];
        $out[$row['line']] = ($status === 'add')
            ? array('success', lang('Added to the order'))
            : array('secondary', lang('Already on the order'));

        if ($status === 'add') {
            $added[$row['line']] = $row['number'];
        } elseif ($status === 'label') {
            $sent[$row['line']] = $unreported[pg_shipment_number_key($row['number'])];
        }
    }

    if (!$added && !$sent) {
        return $out;
    }

    $numbers = array();

    foreach ($entries['entries'] as $entry) {
        $numbers[] = is_array($entry) ? $entry['number'] : $entry;
    }

    $pack = pg_shipping_sent_pack($recipient['id']);
    $left = pg_shipping_import_left_numbers($numbers, array_merge($added, array_values($sent)), $stored, $pack ? $pack['short_at'] : 0);
    $items = pg_shipping_sent_items_read($order['id'], $recipient['id'], $left);

    $counted = db_item("SELECT SUM(shipped_quantity) AS units, SUM(show_shipped_quantity) AS recorded FROM order_items
        WHERE ship_to_id = '" . (int) $recipient['id'] . "' AND order_id = '" . (int) $order['id'] . "'");
    // The 0 of an address whose goods are not in yet is recorded too, once.
    $counts_more = (array_sum(array_column($items, 'shipped_quantity')) > (int) $counted['units'])
        || (((int) $counted['units'] + (int) $counted['recorded'] === 0) && (pg_units_waiting($items) > 0));
    $news = pg_order_ship_report_new($sent, $stored, $counts_more, false);

    if ($added || $news) {
        $request = pg_shipping_import_request($recipient, $entries['entries'], $items, $notify, date('Y-m-d'));

        $outcome = update_order(array('source' => 'csv', 'order' => array(
            'id'         => (int) $order['id'],
            'recipients' => array($request),
        )));

        if (is_array($outcome) && (($outcome['code'] ?? '') === 'proof_waits')) {
            return array_fill_keys(array_column($rows, 'line'), array('danger', (string) $outcome['message']));
        }

        if (!is_array($outcome) || (($outcome['status'] ?? '') !== 'success')) {
            return null;
        }
    }

    foreach ($sent as $line => $number) {
        $out[$line] = $news
            ? array('success', lang('Marked as sent'), 'sent')
            : array('secondary', lang('Already marked as sent'));
    }

    pg_shipment_label_reported($recipient['id'], $sent, 'csv');

    // A number of a shape its carrier does not use was saved with a warning,
    // the same one the order screen shows beside it. A bought label's number
    // came from its service, so its row says only that it was sent.
    $warned = array();

    foreach (pg_shipment_rows($recipient['id']) as $parcel) {
        if (!empty($parcel['format_warning'])) {
            $warned[mb_strtolower($parcel['number'])] = true;
        }
    }

    foreach ($rows as $row) {
        if ($out[$row['line']][0] === 'success' && !isset($out[$row['line']][2]) && isset($warned[mb_strtolower($row['number'])])) {
            $out[$row['line']] = array('warning', lang('Added to the order') . '. ' . pg_shipment_warning_text(''));
        }
    }

    // Said once an order, on the first of its rows that sent something.
    $waiting = ($added || $news) ? pg_units_waiting_text(pg_units_waiting($items)) : '';
    $line = key($added + $sent);

    if (($waiting !== '') && isset($out[$line])) {
        $out[$line][1] = rtrim($out[$line][1], '.') . '. ' . $waiting;
    }

    return $out;
}
