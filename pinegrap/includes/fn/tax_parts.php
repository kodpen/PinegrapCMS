<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The named taxes of a tax zone (GST and QST, CGST and SGST) and what an order
 * was charged under each name. Only this module reads and writes the two
 * tables, tax_zone_taxes and order_tax_parts; whoever needs them calls:
 *
 *   pg_zone_taxes()          the named taxes of a zone, in their order
 *   pg_zone_taxes_by_zone()  the same of every zone, for a list
 *   pg_zone_taxes_typed()    a zone's taxes as typed or sent, checked
 *   pg_zone_taxes_text()     the names with their rates in one line
 *   pg_zone_taxes_rate()     the rate they come to, for tax_zones.tax_rate
 *   pg_tax_parts_split()     a line's tax spread over the names
 *   pg_tax_parts_share()     each name's share of a tax given back
 *   pg_order_tax_parts()     what an order was charged under each name
 *   pg_orders_tax_parts()    the same of several orders, for a list
 *   pg_order_line_tax_parts_save()  the names of an order's lines, written by
 *                            every door that writes the lines' tax
 *   pg_zone_taxes_save(), pg_order_tax_parts_save() and the two deletes
 *   pg_zone_taxes_seed_sql() the taxes of a zone a new site starts with
 *
 * The parts of an order's charges and of what is given back are worked out in
 * tax_parts_order.php, and the lines a page or a paper prints in
 * tax_parts_lines.php; each is loaded where it is asked.
 *
 * The sums stay where they are and stay right without this module:
 * tax_zones.tax_rate, order_items.tax_total and orders.tax. A tax is counted
 * at the summed rate first and spread over the names after, so the parts
 * always add up to it. A zone or an order without rows is one tax without a
 * name, and so is every one of them while the tables are missing (the files of
 * an update land before its schema step runs).
 *
 * Every named tax counts on the net price; none counts on another tax.
 *
 * Amounts are whole hundredths. $step is the currency's smallest unit in
 * hundredths (pg_currency_minor_step()).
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
 * The named taxes of a zone in the order they print.
 *
 * @param int $tax_zone_id
 * @return array  of ['name' => string, 'rate' => string percent]; empty for a zone that is one tax without a name
 */
function pg_zone_taxes($tax_zone_id)
{
    if (!pg_schema_has('tax_zone_taxes')) {
        return array();
    }

    return (array) db_items("SELECT name, rate FROM tax_zone_taxes WHERE tax_zone_id = '" . (int) $tax_zone_id . "' ORDER BY position, id");
}

/**
 * The named taxes of every zone that has them, read once for a list.
 *
 * @return array  zone id => pg_zone_taxes()
 */
function pg_zone_taxes_by_zone()
{
    $zones = array();

    if (!pg_schema_has('tax_zone_taxes')) {
        return $zones;
    }

    foreach ((array) db_items("SELECT tax_zone_id, name, rate FROM tax_zone_taxes ORDER BY tax_zone_id, position, id") as $row) {
        $zones[(int) $row['tax_zone_id']][] = array('name' => (string) $row['name'], 'rate' => (string) $row['rate']);
    }

    return $zones;
}

/**
 * A zone's taxes as a person typed them or an application sent them, checked
 * for pg_zone_taxes_save(): each rate from 0 to 100 (parse_tax_rate(), a comma
 * is a decimal point), a name for each of two or more, no name twice, and no
 * more than 100 % together. Pure but for lang().
 *
 * @param array $rows  of ['name' => string, 'rate' => string|float]
 * @return array  'taxes' => what to save, empty for one tax without a name;
 *                'rate' => string, what they come to; 'errors' => of
 *                ['row' => int, 'field' => 'name'|'rate', 'message' => string],
 *                empty when the two others can be saved
 */
function pg_zone_taxes_typed($rows)
{
    $rows = array_values((array) $rows);
    $taxes = array();
    $errors = array();
    $names = array();

    foreach ($rows as $key => $row) {
        $name = (is_array($row) && is_scalar($row['name'] ?? null)) ? trim((string) $row['name']) : '';
        $typed = (is_array($row) && is_scalar($row['rate'] ?? null)) ? (string) $row['rate'] : '';
        $rate = (pg_tax_rate_problem($typed) === '') ? parse_tax_rate($typed) : NULL;
        $same = mb_strtolower($name, 'UTF-8');

        if (($name === '') && (count($rows) > 1)) {
            $errors[] = array('row' => $key, 'field' => 'name', 'message' => lang('Enter a name: each of two or more taxes needs one.'));
        } elseif (mb_strlen($name, 'UTF-8') > 50) {
            $errors[] = array('row' => $key, 'field' => 'name', 'message' => lang(array('string' => '"{var:1}" is longer than 50 characters.', 'vars' => array($name))));
        } elseif (isset($names[$same])) {
            $errors[] = array('row' => $key, 'field' => 'name', 'message' => lang('Another tax of this zone has this name.'));
        }

        if ($rate === NULL) {
            $errors[] = array('row' => $key, 'field' => 'rate', 'message' => lang('Enter a tax rate between 0 and 100.'));
        }

        $names[$same] = true;
        $taxes[] = array('name' => $name, 'rate' => (string) $rate);
    }

    if (!$rows) {
        $errors[] = array('row' => 0, 'field' => 'rate', 'message' => lang('Enter a tax rate between 0 and 100.'));
    }

    $total = pg_zone_taxes_rate($taxes);

    if (!$errors && (pg_tax_parts_units($total) > 100000)) {
        $errors[] = array('row' => count($rows) - 1, 'field' => 'rate', 'message' => lang('The taxes of a zone cannot come to more than 100%.'));
    }

    return array(
        'taxes'  => ((count($taxes) === 1) && ($taxes[0]['name'] === '')) ? array() : $taxes,
        'rate'   => $total,
        'errors' => $errors,
    );
}

/**
 * The names with their rates in one line, as the tax zone list writes them:
 * "GST 5%, QST 9.975%", each rate with the decimals it has, the panel's
 * separators and the sign where the language puts it. Pure but for lang().
 *
 * @param array $taxes  pg_zone_taxes()
 * @return string  plain text, '' for a zone without names
 */
function pg_zone_taxes_text($taxes)
{
    $texts = array();

    foreach ((array) $taxes as $tax) {
        $rate = format_tax_rate($tax['rate']);
        $decimals = (strpos($rate, '.') === false) ? 0 : strlen($rate) - strpos($rate, '.') - 1;
        $texts[] = trim($tax['name'] . ' ' . lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number($rate, $decimals)))));
    }

    return implode(', ', $texts);
}

/**
 * The rate a zone's named taxes come to, which tax_zones.tax_rate holds. Pure.
 *
 * @param array $taxes  of ['rate' => float|string percent]
 * @return string  percent with three decimals
 */
function pg_zone_taxes_rate($taxes)
{
    return pg_tax_parts_rate_text(array_sum(array_map('pg_tax_parts_units', array_column((array) $taxes, 'rate'))));
}

/**
 * Puts these taxes in place of the zone's own. One tax without a name is
 * written as no row, which is what it reads as. The zone's tax_rate is the
 * caller's to save (pg_zone_taxes_rate()).
 *
 * @param int   $tax_zone_id
 * @param array $taxes  of ['name' => string, 'rate' => float|string percent], in the order they print
 * @return bool  false when a query failed
 */
function pg_zone_taxes_save($tax_zone_id, $taxes)
{
    if (!pg_schema_has('tax_zone_taxes')) {
        return true;
    }

    $taxes = array_values((array) $taxes);

    if ((count($taxes) === 1) && (trim((string) $taxes[0]['name']) === '')) {
        $taxes = array();
    }

    $rows = array();

    foreach ($taxes as $position => $tax) {
        $rows[] = array((int) $tax_zone_id, trim((string) $tax['name']), pg_tax_parts_rate_text(pg_tax_parts_units($tax['rate'])), $position);
    }

    return pg_tax_parts_put('tax_zone_taxes', "(tax_zone_id = " . (int) $tax_zone_id . ")", 'tax_zone_id, name, rate, position', $rows);
}

/**
 * Puts rows of named taxes in place of those $where finds: the new ones go in
 * first, so a refused write leaves the ones that were there.
 *
 * @param string  $table
 * @param string  $where
 * @param string  $columns
 * @param array[] $rows    values in the order of $columns
 * @param bool    $stored  false when $where is known to find nothing
 * @return bool false when the database refused
 */
function pg_tax_parts_put($table, $where, $columns, $rows, $stored = true)
{
    $last = $stored ? (int) (db_items("SELECT MAX(id) AS id FROM $table WHERE $where")[0]['id'] ?? 0) : 0;

    foreach (array_chunk($rows, 200) as $chunk) {
        $marks = '(' . implode(', ', array_fill(0, count($chunk[0]), '?')) . ')';

        if (!db_q("INSERT INTO $table ($columns) VALUES " . implode(', ', array_fill(0, count($chunk), $marks)), array_merge(...$chunk))) {
            db_q("DELETE FROM $table WHERE $where AND (id > $last)");

            return false;
        }
    }

    return !$last || (bool) db_q("DELETE FROM $table WHERE $where AND (id <= $last)");
}

/**
 * The statement that gives the tax zone the statement before it wrote its
 * named taxes, for a new site's region (pg_install_region_statements()). One
 * INSERT, because every row reads the zone's id from LAST_INSERT_ID() and the
 * rows get ids of their own; so it comes after the zone's links too. Pure.
 *
 * @param array    $taxes  of ['name' => string, 'rate' => string percent], not empty
 * @param callable $quote  a value => its SQL literal
 * @return string
 */
function pg_zone_taxes_seed_sql($taxes, $quote)
{
    $rows = array();

    foreach (array_values($taxes) as $position => $tax) {
        $rows[] = '(LAST_INSERT_ID(), ' . $quote($tax['name']) . ', ' . $quote($tax['rate']) . ', ' . $position . ')';
    }

    return 'INSERT INTO tax_zone_taxes (tax_zone_id, name, rate, position) VALUES ' . implode(', ', $rows);
}

/**
 * Removes a zone's named taxes; an order keeps the names it was sold under.
 *
 * @param int $tax_zone_id
 * @return bool  false when the query failed
 */
function pg_zone_taxes_delete($tax_zone_id)
{
    return !pg_schema_has('tax_zone_taxes')
        || (bool) db_q("DELETE FROM tax_zone_taxes WHERE tax_zone_id = ?", array((int) $tax_zone_id));
}

/**
 * A tax spread over the names of its zone, by their rates. A product with a
 * rate of its own takes the names, its rate split in the zone's proportions
 * (9 and 9, a product at 12: 6 and 6). The amounts add up to $tax and the
 * rates to $rate; a negative tax takes from each name what the same tax put
 * on it. Where every name of the zone is at 0, the first carries it all. Pure.
 *
 * @param int                   $tax    counted at the summed rate, minor units
 * @param array                 $taxes  pg_zone_taxes()
 * @param float|string|null     $rate   the rate the tax was counted at; null is the zone's own
 * @param int                   $step
 * @return array  of ['name', 'rate' => string, 'amount' => int, 'position' => int]; empty for a zone without names
 */
function pg_tax_parts_split($tax, $taxes, $rate = null, $step = 1)
{
    $taxes = array_values((array) $taxes);
    $weights = array_map('pg_tax_parts_units', array_column($taxes, 'rate'));
    $rates = pg_tax_spread(($rate === null) ? array_sum($weights) : pg_tax_parts_units($rate), $weights);
    $amounts = pg_tax_parts_spread($tax, $weights, $step);
    $parts = array();

    foreach ($taxes as $position => $named) {
        $parts[] = array(
            'name'     => (string) $named['name'],
            'rate'     => pg_tax_parts_rate_text($rates[$position]),
            'amount'   => $amounts[$position],
            'position' => $position,
        );
    }

    return $parts;
}

/**
 * Each name's share of a tax that is given back (a refund, a return) or that
 * is left of a line after its order's discount, by what the names were
 * charged. $earlier holds the taxes given back before, oldest first: each
 * piece is shared over what the names still hold, so pieces that add up to the
 * whole give every name back exactly what it was charged. Pure.
 *
 * @param array $parts    pg_order_tax_parts() of one line or of the charges, or pg_tax_parts_split()
 * @param int   $tax      minor units
 * @param int   $step
 * @param array $earlier  of int, minor units
 * @return array  $parts with each 'amount' its share of $tax
 */
function pg_tax_parts_share($parts, $tax, $step = 1, $earlier = array())
{
    $parts = array_values((array) $parts);
    $charged = array_map(function ($part) {
        return abs((int) $part['amount']);
    }, $parts);
    $left = $charged;
    $shares = $charged;

    foreach (array_merge(array_values((array) $earlier), array($tax)) as $piece) {
        // More than the names still hold: by what they were charged.
        $shares = pg_tax_parts_spread($piece, (abs((int) $piece) > array_sum($left)) ? $charged : $left, $step);

        foreach ($shares as $key => $share) {
            $left[$key] = max(0, $left[$key] - abs($share));
        }
    }

    foreach ($parts as $key => $part) {
        $parts[$key]['amount'] = $shares[$key];
    }

    return $parts;
}

/**
 * What an order was charged under each name, as it was named that day: the
 * charges first (order_item_id null), then line by line.
 *
 * @param int $order_id
 * @return array  of ['order_item_id' => int|null, 'name', 'rate' => string, 'amount' => int, 'position' => int]; empty for an order whose tax has no names
 */
function pg_order_tax_parts($order_id)
{
    return pg_orders_tax_parts(array($order_id))[(int) $order_id] ?? array();
}

/**
 * pg_order_tax_parts() of several orders, read in one query.
 *
 * @param int[] $order_ids
 * @return array  order id => its parts, the orders with parts alone
 */
function pg_orders_tax_parts(array $order_ids)
{
    $ids = array_filter(array_map('intval', $order_ids));
    $parts = array();

    if (!$ids || !pg_schema_has('order_tax_parts')) {
        return $parts;
    }

    foreach ((array) db_items("SELECT order_id, order_item_id, name, rate, amount, position FROM order_tax_parts WHERE order_id IN (" . implode(', ', $ids) . ") ORDER BY order_id, order_item_id, position, id") as $row) {
        $parts[(int) $row['order_id']][] = array(
            'order_item_id' => ($row['order_item_id'] === null) ? null : (int) $row['order_item_id'],
            'name'          => (string) $row['name'],
            'rate'          => (string) $row['rate'],
            'amount'        => (int) $row['amount'],
            'position'      => (int) $row['position'],
        );
    }

    return $parts;
}

/**
 * Puts these parts in place of the ones a line of an order has, or of its
 * charges'. No parts removes them: a line that left, or one whose tax has no
 * names any more.
 *
 * @param int      $order_id
 * @param int|null $order_item_id  null for the order's charges
 * @param array    $parts          pg_tax_parts_split()
 * @return bool  false when a query failed
 */
function pg_order_tax_parts_save($order_id, $order_item_id, $parts)
{
    if (!pg_schema_has('order_tax_parts')) {
        return true;
    }

    $line = ($order_item_id === null) ? null : (int) $order_item_id;
    $rows = array();

    foreach (array_values((array) $parts) as $position => $part) {
        $rows[] = array((int) $order_id, $line, (string) $part['name'], (string) $part['rate'], (int) $part['amount'], $position);
    }

    return pg_tax_parts_put('order_tax_parts', "(order_id = " . (int) $order_id . ") AND (order_item_id " . (($line === null) ? "IS NULL" : "= " . $line) . ")",
        'order_id, order_item_id, name, rate, amount, position', $rows);
}

/**
 * Removes every part of an order, with the order.
 *
 * @param int $order_id
 * @return bool  false when the query failed
 */
function pg_order_tax_parts_delete($order_id)
{
    return !pg_schema_has('order_tax_parts')
        || (bool) db_q("DELETE FROM order_tax_parts WHERE order_id = ?", array((int) $order_id));
}

/**
 * Splits the tax of an order's lines over the names of the zone each is taxed
 * in and puts them in place of what the order's lines had. Called by every
 * door that writes order_items.tax_total, with the same figures and all of the
 * order's lines, so a line that left takes its parts with it. A line charged
 * no tax at a rate of 0 (an exempt one) and a line taxed in no zone or in one
 * without names has none. Nothing is written when nothing changed. The
 * charges' parts are left as they are.
 *
 * @param int   $order_id
 * @param array $lines  order_items id => ['rate' => float percent, 'place' => [country, state]
 *                      whose zone taxes it, missing for a line that pays no tax]
 * @param array $taxes  order_items id => int minor units, as written to tax_total
 * @param int   $step   the order currency's smallest unit in hundredths
 * @return bool  false when a query failed
 */
function pg_order_line_tax_parts_save($order_id, array $lines, array $taxes, $step = 1)
{
    $order_id = (int) $order_id;

    if (($order_id < 1) || !pg_schema_has('order_tax_parts')) {
        return true;
    }

    $rows = array();

    foreach (pg_tax_parts_of_lines($lines, $taxes, $step) as $line_id => $parts) {
        foreach ($parts as $part) {
            $rows[] = array($order_id, (int) $line_id, $part['name'], $part['rate'], $part['amount'], $part['position']);
        }
    }

    $stored = array();

    foreach (pg_order_tax_parts($order_id) as $part) {
        if ($part['order_item_id'] !== null) {
            $stored[] = array($order_id, $part['order_item_id'], $part['name'], $part['rate'], $part['amount'], $part['position']);
        }
    }

    if ($rows === $stored) {
        return true;
    }

    return pg_tax_parts_put('order_tax_parts', "(order_id = " . $order_id . ") AND (order_item_id IS NOT NULL)",
        'order_id, order_item_id, name, rate, amount, position', $rows, (bool) $stored);
}

/**
 * The parts of these lines by the zones of now, in the order of their ids. The
 * zones' names are read once, and a place's zone once and only while a zone
 * has names.
 *
 * @param array $lines  as for pg_order_line_tax_parts_save()
 * @param array $taxes
 * @param int   $step
 * @return array  order_items id => pg_tax_parts_split(), the lines with parts alone
 */
function pg_tax_parts_of_lines(array $lines, array $taxes, $step = 1)
{
    $named = $lines ? pg_zone_taxes_by_zone() : array();
    $zones = array();
    $parts = array();

    if (!$named) {
        return $parts;
    }

    ksort($lines);

    foreach ($lines as $id => $line) {
        $tax = (int) ($taxes[$id] ?? 0);

        if (empty($line['place']) || (($tax === 0) && ((float) $line['rate'] <= 0))) {
            continue;
        }

        $place = implode('/', $line['place']);

        if (!isset($zones[$place])) {
            // The zone get_tax_rate_for_address() takes the rate of.
            $zones[$place] = (int) (pg_zone_address_zone_ids('tax', $line['place'][0], $line['place'][1])[0] ?? 0);
        }

        if (isset($named[$zones[$place]])) {
            $parts[$id] = pg_tax_parts_split($tax, $named[$zones[$place]], $line['rate'], $step);
        }
    }

    return $parts;
}

/**
 * Removes the parts of lines that leave their order.
 *
 * @param int|int[] $order_item_ids
 * @return bool  false when the query failed
 */
function pg_tax_parts_lines_left($order_item_ids)
{
    $ids = array_filter(array_map('intval', (array) $order_item_ids));

    return !$ids || !pg_schema_has('order_tax_parts')
        || (bool) db_q("DELETE FROM order_tax_parts WHERE order_item_id IN (" . implode(', ', $ids) . ")");
}

/**
 * Removes the parts of open carts' lines that hold no tax any more, once the
 * shop's tax was switched off (pg_open_cart_tax_clear()).
 *
 * @return bool  false when the query failed
 */
function pg_tax_parts_open_carts_clear()
{
    return !pg_schema_has('order_tax_parts')
        || (bool) db_q("DELETE order_tax_parts FROM order_tax_parts
            INNER JOIN order_items ON order_items.id = order_tax_parts.order_item_id
            INNER JOIN orders ON orders.id = order_items.order_id
            WHERE (orders.status = 'incomplete') AND (order_items.tax_total = 0)");
}

/**
 * pg_tax_spread() for an amount of either sign: one below zero is shared as
 * the same amount above it, so the unit left over comes from the name it was
 * put on. Pure.
 *
 * @param int   $amount
 * @param array $weights
 * @param int   $step
 * @return array  key => int
 */
function pg_tax_parts_spread($amount, $weights, $step)
{
    $sign = ((int) $amount < 0) ? -1 : 1;

    return array_map(function ($share) use ($sign) {
        return $sign * (int) $share;
    }, pg_tax_spread(abs((int) $amount), $weights, $step));
}

/**
 * A rate as whole thousandths of a percent, the scale the rates are kept at.
 * Pure.
 *
 * @param float|string|null $rate
 * @return int
 */
function pg_tax_parts_units($rate)
{
    return max(0, (int) pg_decimal_units($rate, 3));
}

/**
 * Whole thousandths of a percent as the columns hold them. Pure.
 *
 * @param int $units
 * @return string
 */
function pg_tax_parts_rate_text($units)
{
    return sprintf('%d.%03d', intdiv((int) $units, 1000), (int) $units % 1000);
}
