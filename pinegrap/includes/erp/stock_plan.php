<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the daily stock record behind stock planning (erp_stock_days).
 *
 * Per stock-tracked product and site day, one row when it sold or its stock
 * was 0 at the night pass: the units sold and that stock (NULL = unknown).
 * Units come from complete and exported orders of every type (web,
 * marketplace, counter), from typed sales invoices (an invoice of one order
 * or of several is those orders and is not counted again) and from makes: goods
 * used in one are gone from the shelf as sold goods are. A bundle's units go
 * to its components and a bundle has no row of its own. Carts, cancelled
 * orders, drafts, cancelled invoices and undone makes never count; a return
 * is not taken off.
 *
 * The night pass (erp_stock_plan_run(), from erp_stock_plan_job.php):
 *   1. yesterday's row with the stock read now; a day's stock is written
 *      once and never rewritten,
 *   2. the 14 days before today counted again (a late marketplace order, a
 *      later cancel): only the units change,
 *   3. once, on the first runs, the sold units of the 420 days before the
 *      record began, stock unknown, in slices so a tick can stop and resume,
 *   4. rows older than 430 days deleted,
 *   5. the forecast (erp_stock_plan) rebuilt for every tracked product.
 * Its bookkeeping (the day the record began, the fill's place, the last day
 * recorded) is kept as marks in cron_runs, a day written as YYYYMMDD.
 *
 * The record only reads stock and sales; it never changes a count.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

// Days counted again every night, before today.
define('ERP_STOCK_PLAN_RECOUNT_DAYS', 14);
// Days of sales filled in once, before the record began: last year's 56
// days ahead and the 56 before them (the season), from the first night.
define('ERP_STOCK_PLAN_FILL_DAYS', 420);
// Days a fill slice reads at once.
define('ERP_STOCK_PLAN_FILL_SLICE', 30);
// Rows older than this many days are deleted; the season reads back 420.
define('ERP_STOCK_PLAN_KEEP_DAYS', 430);
// Rows written by one INSERT.
define('ERP_STOCK_PLAN_WRITE_BATCH', 200);
// The marks in cron_runs.
define('ERP_STOCK_PLAN_MARK_BEGAN', 'erp_stock_plan_began');
define('ERP_STOCK_PLAN_MARK_FILL', 'erp_stock_plan_fill');
define('ERP_STOCK_PLAN_MARK_FILLED', 'erp_stock_plan_filled');
define('ERP_STOCK_PLAN_MARK_DAY', 'erp_stock_plan_day');

/**
 * A Y-m-d day as the number kept in a mark. Pure.
 *
 * @param string $day
 * @return int
 */
function erp_stock_plan_day_mark($day)
{
    return (int) str_replace('-', '', (string) $day);
}

/**
 * A mark's number as a Y-m-d day, '' for none. Pure.
 *
 * @param int $mark
 * @return string
 */
function erp_stock_plan_mark_day($mark)
{
    $mark = (int) $mark;

    if ($mark < 10000101) {
        return '';
    }

    $text = (string) $mark;

    return substr($text, 0, 4) . '-' . substr($text, 4, 2) . '-' . substr($text, 6, 2);
}

/**
 * A day moved by whole days, on the calendar (no clock change involved). Pure.
 *
 * @param string $day Y-m-d
 * @param int $days
 * @return string
 */
function erp_stock_plan_shift_day($day, $days)
{
    $date = new DateTime((string) $day . ' 12:00:00', new DateTimeZone('UTC'));
    $date->modify(((int) $days >= 0 ? '+' : '') . (int) $days . ' days');

    return $date->format('Y-m-d');
}

/**
 * The site day a moment falls on (PHP's zone is the site's, set by init.php).
 *
 * @param int $ts
 * @return string Y-m-d
 */
function erp_stock_plan_day_of($ts)
{
    return date('Y-m-d', (int) $ts);
}

/**
 * The first moment of a site day and of the next one; a day the clocks
 * change has 23 or 25 hours.
 *
 * @param string $day Y-m-d
 * @return array{0:int,1:int}
 */
function erp_stock_plan_day_bounds($day)
{
    $parts = explode('-', (string) $day);
    $year = (int) ($parts[0] ?? 0);
    $month = (int) ($parts[1] ?? 0);
    $date = (int) ($parts[2] ?? 0);

    return array(
        (int) mktime(0, 0, 0, $month, $date, $year),
        (int) mktime(0, 0, 0, $month, $date + 1, $year),
    );
}

/**
 * Whether a line counts: a complete or exported order of any type, an issued
 * sales invoice (erp_stock_plan_invoices_sql() reads the typed ones alone), or
 * what went into a make that is not undone. Pure.
 *
 * @param array $line
 * @return bool
 */
function erp_stock_plan_line_counts(array $line)
{
    if (($line['source'] ?? '') === 'order') {
        return in_array((string) ($line['status'] ?? ''), array('complete', 'exported'), true);
    }

    if (($line['source'] ?? '') === 'invoice') {
        return (($line['direction'] ?? '') === 'sales')
            && (($line['doc_type'] ?? '') === 'invoice')
            && in_array((string) ($line['status'] ?? ''), array('issued', 'partially_paid', 'paid'), true);
    }

    if (($line['source'] ?? '') === 'make') {
        return (($line['direction'] ?? '') === 'out') && (($line['status'] ?? '') === 'done');
    }

    return false;
}

/**
 * Units sold or used in a make per site day and tracked product. Pure.
 *
 * A line: source ('order' with ts, 'invoice' or 'make' with date), status,
 * product_id, quantity, and components (product id => units per bundle,
 * the snapshot taken at the sale); a bundle line without a snapshot takes
 * the bundle's contents today from $bundles.
 *
 * Quantities are added as they were sold and a day's sum is rounded once:
 * goods sold by weight go in small amounts, and rounding each line would
 * lose them all. A product whose day rounds to 0 is left out.
 *
 * @param array $lines
 * @param array<int,bool> $tracked Tracked products that are not bundles.
 * @param array<int,array<int,int>> $bundles Bundle id => component => units.
 * @return array<string,array<int,int>> day => product id => units
 */
function erp_stock_plan_count_units(array $lines, array $tracked, array $bundles)
{
    $units = array();

    foreach ($lines as $line) {

        if (!erp_stock_plan_line_counts($line)) {
            continue;
        }

        $day = ($line['source'] === 'order') ? erp_stock_plan_day_of((int) ($line['ts'] ?? 0)) : (string) ($line['date'] ?? '');
        $quantity = (float) ($line['quantity'] ?? 0);
        $product_id = (int) ($line['product_id'] ?? 0);

        if (($day === '') || ($quantity <= 0) || ($product_id <= 0)) {
            continue;
        }

        $parts = !empty($line['components']) ? $line['components'] : ($bundles[$product_id] ?? array($product_id => 1));

        foreach ($parts as $part_id => $per_unit) {

            $part_id = (int) $part_id;

            if (empty($tracked[$part_id])) {
                continue;
            }

            $units[$day][$part_id] = ($units[$day][$part_id] ?? 0) + $quantity * max(1, (int) $per_unit);
        }
    }

    ksort($units);

    $days = array();

    foreach ($units as $day => $products) {
        ksort($products);

        foreach ($products as $part_id => $sold) {
            // To the column's four decimals first, so that a half the binary
            // sum left a hair short still rounds up.
            $sold = (int) round(round($sold, 4));

            if ($sold > 0) {
                $days[$day][$part_id] = $sold;
            }
        }
    }

    return $days;
}

/**
 * A day's rows: only a product that sold or whose stock was 0. Without a
 * stock map (the fill) only the sales, stock unknown. A product in $first
 * (new to the record tonight) also gets a row in stock, the night dead stock
 * counts from when it never sells. Pure.
 *
 * @param array<int,int> $units product id => units sold
 * @param array<int,int>|null $stock product id => stock now
 * @param int[] $first product ids seen by the record for the first time
 * @return array<int,array{product_id:int,sold:int,stock:int|null}>
 */
function erp_stock_plan_rows(array $units, $stock, array $first = array())
{
    $first = array_flip(array_map('intval', $first));
    $ids = array_keys($units);

    if (is_array($stock)) {
        $ids = array_merge($ids, array_keys($stock));
    }

    $ids = array_unique(array_map('intval', $ids));
    sort($ids);

    $rows = array();

    foreach ($ids as $id) {

        $sold = max(0, (int) ($units[$id] ?? 0));
        $level = (is_array($stock) && isset($stock[$id])) ? max(0, (int) $stock[$id]) : null;

        if (($sold > 0) || ($level === 0) || (($level !== null) && isset($first[$id]))) {
            $rows[] = array('product_id' => $id, 'sold' => $sold, 'stock' => $level);
        }
    }

    return $rows;
}

/**
 * What a recount changes in a day's rows: the units it now finds, a row
 * that sold nothing kept only for a stock of 0 or as a product's first night
 * (no sale, in stock: no other row has that shape). Stock is never named.
 * Pure.
 *
 * @param array<int,array{sold:int,stock:int|null}> $existing product id => row
 * @param array<int,int> $units product id => units now
 * @return array{set:array<int,int>,delete:array<int,int>}
 */
function erp_stock_plan_recount(array $existing, array $units)
{
    $set = array();
    $delete = array();

    foreach ($units as $id => $sold) {

        $sold = (int) $sold;

        if (($sold > 0) && (!isset($existing[$id]) || ((int) $existing[$id]['sold'] !== $sold))) {
            $set[(int) $id] = $sold;
        }
    }

    foreach ($existing as $id => $row) {

        if ((int) ($units[$id] ?? 0) > 0) {
            continue;
        }

        if (($row['stock'] !== null) && ((int) $row['stock'] === 0)) {
            if ((int) $row['sold'] !== 0) {
                $set[(int) $id] = 0;
            }
        } elseif (($row['stock'] !== null) && ((int) $row['sold'] === 0)) {
            continue;
        } else {
            $delete[] = (int) $id;
        }
    }

    ksort($set);
    sort($delete);

    return array('set' => $set, 'delete' => $delete);
}

/**
 * The INSERT for a day's rows. The night's own row fills only a stock not
 * known yet; every other write leaves stock as it was. Pure.
 *
 * @param string $day Y-m-d
 * @param array $rows erp_stock_plan_rows() shape
 * @param bool $night
 * @return string
 */
function erp_stock_plan_upsert_sql($day, array $rows, $night)
{
    $values = array();

    foreach ($rows as $row) {
        $values[] = "(" . (int) $row['product_id'] . ", '" . erp_stock_plan_shift_day($day, 0) . "', "
            . max(0, (int) $row['sold']) . ", "
            . (($row['stock'] === null) ? 'NULL' : max(0, (int) $row['stock'])) . ")";
    }

    return "INSERT INTO erp_stock_days (product_id, day, sold, stock) VALUES " . implode(', ', $values)
        . " ON DUPLICATE KEY UPDATE sold = VALUES(sold), "
        . ($night ? 'stock = IF(stock IS NULL, VALUES(stock), stock)' : 'stock = stock');
}

/**
 * The days counted again tonight: the 14 before today. Pure.
 *
 * @param string $today
 * @return array{0:string,1:string}
 */
function erp_stock_plan_recount_range($today)
{
    return array(erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_RECOUNT_DAYS), erp_stock_plan_shift_day($today, -1));
}

/**
 * The days the fill covers: the 420 before the record began. Pure.
 *
 * @param string $began
 * @return array{from:string,to:string}
 */
function erp_stock_plan_fill_range($began)
{
    return array('from' => erp_stock_plan_shift_day($began, -ERP_STOCK_PLAN_FILL_DAYS), 'to' => erp_stock_plan_shift_day($began, -1));
}

/**
 * The fill's next slice, going back from the day before the record began;
 * null when the 420 days are done. Pure.
 *
 * @param string $began
 * @param string $cursor The earliest day filled so far, '' before the first.
 * @param int $days
 * @return array{from:string,to:string}|null
 */
function erp_stock_plan_fill_slice($began, $cursor, $days)
{
    $range = erp_stock_plan_fill_range($began);
    $to = ($cursor === '') ? $range['to'] : erp_stock_plan_shift_day($cursor, -1);

    if ($to < $range['from']) {
        return null;
    }

    $from = erp_stock_plan_shift_day($to, -(max(1, (int) $days) - 1));

    return array('from' => max($from, $range['from']), 'to' => $to);
}

/**
 * Whether the one-time fill still has work. Pure.
 *
 * @param array $marks began (Y-m-d or ''), filled (bool)
 * @return bool
 */
function erp_stock_plan_fill_due(array $marks)
{
    return (($marks['began'] ?? '') !== '') && empty($marks['filled']);
}

/**
 * The order lines of [$start, $end). Pure.
 *
 * @param int $start
 * @param int $end
 * @return string
 */
function erp_stock_plan_orders_sql($start, $end)
{
    return "SELECT oi.id AS line_id, oi.product_id, oi.quantity, o.order_date, o.status
        FROM orders o
        JOIN order_items oi ON oi.order_id = o.id
        WHERE o.status IN ('complete', 'exported')
        AND o.order_date >= " . (int) $start . "
        AND o.order_date < " . (int) $end;
}

/**
 * The lines of sales invoices not raised from an order, issued from $from
 * to $to. Pure.
 *
 * @param string $from Y-m-d
 * @param string $to Y-m-d
 * @return string
 */
function erp_stock_plan_invoices_sql($from, $to)
{
    return "SELECT ii.id AS line_id, ii.product_id, ii.quantity, i.issue_date, i.status, i.direction, i.doc_type
        FROM erp_invoices i
        JOIN erp_invoice_items ii ON ii.invoice_id = i.id
        WHERE i.direction = 'sales'
        AND i.doc_type = 'invoice'
        AND " . erp_invoice_typed_sql('i') . "
        AND i.status IN ('issued', 'partially_paid', 'paid')
        AND i.issue_date >= '" . erp_stock_plan_shift_day($from, 0) . "'
        AND i.issue_date <= '" . erp_stock_plan_shift_day($to, 0) . "'";
}

/**
 * What went into the makes dated from $from to $to. Pure.
 *
 * @param string $from Y-m-d
 * @param string $to Y-m-d
 * @return string
 */
function erp_stock_plan_makes_sql($from, $to)
{
    return "SELECT mi.product_id, mi.quantity, mi.direction, m.make_date, m.status
        FROM erp_makes m
        JOIN erp_make_items mi ON mi.make_id = m.id
        WHERE mi.direction = 'out'
        AND m.status = 'done'
        AND m.make_date >= '" . erp_stock_plan_shift_day($from, 0) . "'
        AND m.make_date <= '" . erp_stock_plan_shift_day($to, 0) . "'";
}

/**
 * Whether erp_stock_days is in place (2026.11.0, 11.0.249).
 *
 * @return bool
 */
function erp_stock_plan_ready()
{
    return pg_schema_has('erp_stock_days');
}

/**
 * Rows of a read, or false when it failed.
 *
 * @param string $sql
 * @return array|false
 */
function erp_stock_plan_select($sql)
{
    $result = db_q($sql);

    if (!($result instanceof mysqli_result)) {
        return false;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    mysqli_free_result($result);

    return $rows;
}

/**
 * The record's marks.
 *
 * @return array{began:string,fill:string,filled:bool,day:string,planned:string}|false
 */
function erp_stock_plan_marks()
{
    $rows = erp_stock_plan_select("SELECT job_name, last_run_at FROM cron_runs WHERE job_name IN ('"
        . ERP_STOCK_PLAN_MARK_BEGAN . "', '" . ERP_STOCK_PLAN_MARK_FILL . "', '" . ERP_STOCK_PLAN_MARK_FILLED . "', '" . ERP_STOCK_PLAN_MARK_DAY . "', '" . ERP_STOCK_PLAN_MARK_PLANNED . "')");

    if ($rows === false) {
        return false;
    }

    $values = array();

    foreach ($rows as $row) {
        $values[$row['job_name']] = (int) $row['last_run_at'];
    }

    return array(
        'began'  => erp_stock_plan_mark_day($values[ERP_STOCK_PLAN_MARK_BEGAN] ?? 0),
        'fill'   => erp_stock_plan_mark_day($values[ERP_STOCK_PLAN_MARK_FILL] ?? 0),
        'filled' => !empty($values[ERP_STOCK_PLAN_MARK_FILLED]),
        'day'    => erp_stock_plan_mark_day($values[ERP_STOCK_PLAN_MARK_DAY] ?? 0),
        'planned' => erp_stock_plan_mark_day($values[ERP_STOCK_PLAN_MARK_PLANNED] ?? 0),
    );
}

/**
 * Write a mark.
 *
 * @param string $name
 * @param int $value
 * @return bool
 */
function erp_stock_plan_mark_set($name, $value)
{
    return db_q(
        "INSERT INTO cron_runs (job_name, last_run_at) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at)",
        array((string) $name, (int) $value)) !== false;
}

/**
 * The day the record began (the first night recorded), '' before it.
 *
 * @return string
 */
function erp_stock_plan_began()
{
    $marks = erp_stock_plan_marks();

    return ($marks === false) ? '' : $marks['began'];
}

/**
 * The tracked products among $ids that are not bundles, with their stock.
 *
 * @param array<int,int> $ids
 * @return array<int,int>|false product id => stock
 */
function erp_stock_plan_tracked(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $not_bundle = pg_bundles_ready() ? ' AND bundle = 0' : '';
    $stock = array();

    foreach (array_chunk($ids, 500) as $chunk) {

        $rows = erp_stock_plan_select("SELECT id, inventory_quantity FROM products
            WHERE inventory = 1" . $not_bundle . " AND id IN (" . implode(',', $chunk) . ")");

        if ($rows === false) {
            return false;
        }

        foreach ($rows as $row) {
            $stock[(int) $row['id']] = (int) $row['inventory_quantity'];
        }
    }

    return $stock;
}

/**
 * Units sold or used in a make per day and tracked product from $from to $to.
 *
 * @param string $from Y-m-d
 * @param string $to Y-m-d
 * @return array<string,array<int,int>>|false
 */
function erp_stock_plan_units($from, $to)
{
    $start = erp_stock_plan_day_bounds($from);
    $end = erp_stock_plan_day_bounds($to);
    $bundles_ready = pg_bundles_ready();

    $orders = erp_stock_plan_select(erp_stock_plan_orders_sql($start[0], $end[1]));
    $invoices = erp_stock_plan_select(erp_stock_plan_invoices_sql($from, $to));
    $makes = erp_make_ready() ? erp_stock_plan_select(erp_stock_plan_makes_sql($from, $to)) : array();

    if (($orders === false) || ($invoices === false) || ($makes === false)) {
        return false;
    }

    // The components each bundle line recorded at the sale.
    $order_parts = array();
    $invoice_parts = array();

    if ($bundles_ready) {

        $rows = erp_stock_plan_select("SELECT c.order_item_id, c.product_id, c.quantity
            FROM order_item_components c
            JOIN orders o ON o.id = c.order_id
            WHERE o.status IN ('complete', 'exported')
            AND o.order_date >= " . (int) $start[0] . "
            AND o.order_date < " . (int) $end[1]);

        if ($rows === false) {
            return false;
        }

        foreach ($rows as $row) {
            $order_parts[(int) $row['order_item_id']][(int) $row['product_id']] = max(1, (int) $row['quantity']);
        }

        $line_ids = array();

        foreach ($invoices as $row) {
            $line_ids[] = (int) $row['line_id'];
        }

        foreach (array_chunk($line_ids, 500) as $chunk) {

            $rows = erp_stock_plan_select("SELECT line_id, product_id, quantity FROM erp_invoice_item_components
                WHERE line_id IN (" . implode(',', $chunk) . ")");

            if ($rows === false) {
                return false;
            }

            foreach ($rows as $row) {
                $invoice_parts[(int) $row['line_id']][(int) $row['product_id']] = max(1, (int) $row['quantity']);
            }
        }
    }

    $lines = array();
    $ids = array();

    foreach ($orders as $row) {
        $lines[] = array(
            'source'     => 'order',
            'status'     => $row['status'],
            'ts'         => (int) $row['order_date'],
            'product_id' => (int) $row['product_id'],
            'quantity'   => $row['quantity'],
            'components' => $order_parts[(int) $row['line_id']] ?? array(),
        );
        $ids[(int) $row['product_id']] = true;
    }

    foreach ($invoices as $row) {
        $lines[] = array(
            'source'     => 'invoice',
            'status'     => $row['status'],
            'direction'  => $row['direction'],
            'doc_type'   => $row['doc_type'],
            'date'       => (string) $row['issue_date'],
            'product_id' => (int) $row['product_id'],
            'quantity'   => $row['quantity'],
            'components' => $invoice_parts[(int) $row['line_id']] ?? array(),
        );
        $ids[(int) $row['product_id']] = true;
    }

    foreach ($makes as $row) {
        $lines[] = array(
            'source'     => 'make',
            'status'     => $row['status'],
            'direction'  => $row['direction'],
            'date'       => (string) $row['make_date'],
            'product_id' => (int) $row['product_id'],
            'quantity'   => $row['quantity'],
        );
        $ids[(int) $row['product_id']] = true;
    }

    // Bundles sold without a snapshot take their contents today.
    $bundles = array();

    if ($bundles_ready && !empty($ids)) {

        foreach (array_chunk(array_keys($ids), 500) as $chunk) {

            $rows = erp_stock_plan_select("SELECT bundle_id, product_id, quantity FROM product_bundle_items
                WHERE bundle_id IN (" . implode(',', $chunk) . ")");

            if ($rows === false) {
                return false;
            }

            foreach ($rows as $row) {
                $bundles[(int) $row['bundle_id']][(int) $row['product_id']] = max(1, (int) $row['quantity']);
            }
        }
    }

    foreach (erp_stock_plan_part_ids(array($order_parts, $invoice_parts, $bundles)) as $id) {
        $ids[$id] = true;
    }

    $stock = erp_stock_plan_tracked(array_keys($ids));

    if ($stock === false) {
        return false;
    }

    return erp_stock_plan_count_units($lines, array_fill_keys(array_keys($stock), true), $bundles);
}

/**
 * The component ids of several maps of line or bundle id => component =>
 * units. Each map is read on its own: order lines and invoice lines are
 * numbered in two tables, so one id can stand in both, and a union of the
 * maps by key would drop one of them. Pure.
 *
 * @param array<int,array<int,array<int,int>>> $maps
 * @return int[]
 */
function erp_stock_plan_part_ids(array $maps)
{
    $ids = array();

    foreach ($maps as $map) {
        foreach ($map as $parts) {
            foreach ($parts as $id => $quantity) {
                $ids[(int) $id] = true;
            }
        }
    }

    return array_keys($ids);
}

/**
 * Write a day's rows in batches.
 *
 * @param string $day
 * @param array $rows
 * @param bool $night
 * @return bool
 */
function erp_stock_plan_write($day, array $rows, $night)
{
    foreach (array_chunk($rows, ERP_STOCK_PLAN_WRITE_BATCH) as $chunk) {
        if (db_q(erp_stock_plan_upsert_sql($day, $chunk, $night)) === false) {
            return false;
        }
    }

    return true;
}

/**
 * Yesterday's row: its units and the stock read now, for every tracked
 * product that sold or has none left. With $first, a tracked product the
 * plan does not hold yet (new, or just set to track stock) also gets a row
 * in stock: the first night the record shows it. Off until the plan has
 * been built once, or every product would look new.
 *
 * @param string $day
 * @param bool $first
 * @return bool
 */
function erp_stock_plan_record_day($day, $first = false)
{
    $units = erp_stock_plan_units($day, $day);

    if ($units === false) {
        return false;
    }

    $sold = $units[$day] ?? array();
    $stock = erp_stock_plan_tracked(array_keys($sold));

    if ($stock === false) {
        return false;
    }

    $empty = erp_stock_plan_select("SELECT id, inventory_quantity FROM products
        WHERE inventory = 1" . (pg_bundles_ready() ? ' AND bundle = 0' : '') . " AND inventory_quantity <= 0");

    if ($empty === false) {
        return false;
    }

    foreach ($empty as $row) {
        $stock[(int) $row['id']] = (int) $row['inventory_quantity'];
    }

    $new = array();

    if ($first) {

        $fresh = erp_stock_plan_select("SELECT p.id, p.inventory_quantity FROM products p
            LEFT JOIN erp_stock_plan sp ON sp.product_id = p.id
            WHERE p.inventory = 1" . (pg_bundles_ready() ? ' AND p.bundle = 0' : '') . " AND sp.product_id IS NULL");

        if ($fresh === false) {
            return false;
        }

        foreach ($fresh as $row) {
            $stock[(int) $row['id']] = (int) $row['inventory_quantity'];
            $new[] = (int) $row['id'];
        }
    }

    return erp_stock_plan_write($day, erp_stock_plan_rows($sold, $stock, $new), true);
}

/**
 * Count the units of $from to $to again; a day's stock stays as it was.
 *
 * @param string $from
 * @param string $to
 * @return bool
 */
function erp_stock_plan_recount_days($from, $to)
{
    $units = erp_stock_plan_units($from, $to);

    if ($units === false) {
        return false;
    }

    $rows = erp_stock_plan_select("SELECT product_id, day, sold, stock FROM erp_stock_days
        WHERE day >= '" . erp_stock_plan_shift_day($from, 0) . "' AND day <= '" . erp_stock_plan_shift_day($to, 0) . "'");

    if ($rows === false) {
        return false;
    }

    $existing = array();

    foreach ($rows as $row) {
        $existing[(string) $row['day']][(int) $row['product_id']] = array(
            'sold'  => (int) $row['sold'],
            'stock' => ($row['stock'] === null) ? null : (int) $row['stock'],
        );
    }

    for ($day = $from; $day <= $to; $day = erp_stock_plan_shift_day($day, 1)) {

        $plan = erp_stock_plan_recount($existing[$day] ?? array(), $units[$day] ?? array());
        $write = array();

        foreach ($plan['set'] as $id => $sold) {
            $write[] = array('product_id' => $id, 'sold' => $sold, 'stock' => null);
        }

        if (!erp_stock_plan_write($day, $write, false)) {
            return false;
        }

        foreach (array_chunk($plan['delete'], 500) as $chunk) {
            if (db_q("DELETE FROM erp_stock_days WHERE day = ? AND product_id IN (" . implode(',', array_map('intval', $chunk)) . ")", array($day)) === false) {
                return false;
            }
        }
    }

    return true;
}

/**
 * The sold units of a fill slice, stock unknown; a day already recorded
 * keeps its stock.
 *
 * @param string $from
 * @param string $to
 * @return bool
 */
function erp_stock_plan_fill_days($from, $to)
{
    $units = erp_stock_plan_units($from, $to);

    if ($units === false) {
        return false;
    }

    foreach ($units as $day => $sold) {
        if (!erp_stock_plan_write($day, erp_stock_plan_rows($sold, null), false)) {
            return false;
        }
    }

    return true;
}

/**
 * Adds the night pass to the jobs the general job runs, when the general
 * job is the one running them; a site that schedules each job on its own
 * keeps its own schedule.
 *
 * @return bool the job is (now) in the list
 */
function erp_stock_plan_job_switch_on()
{
    return pg_cron_job_join('erp_stock_plan_job', false);
}

/**
 * The night pass. Returns when done or when $time_left says the tick is
 * over; 'more' asks the caller to come back.
 *
 * @param bool|null $erp_on The Accounting module; null reads ERP_ENABLED.
 * @param callable|null $time_left Seconds this tick may still work.
 * @param int|null $now
 * @return array{ran:bool,reason:string,rows_day:string}
 */
function erp_stock_plan_run($erp_on = null, $time_left = null, $now = null)
{
    if ($erp_on === null) {
        $erp_on = defined('ERP_ENABLED') && ERP_ENABLED;
    }

    if (!$erp_on) {
        return array('ran' => false, 'reason' => 'off', 'rows_day' => '');
    }

    if (!erp_stock_plan_ready()) {
        return array('ran' => false, 'reason' => 'not_ready', 'rows_day' => '');
    }

    if ($time_left === null) {
        $time_left = function () {
            return 60;
        };
    }

    $today = erp_stock_plan_day_of(($now === null) ? time() : (int) $now);
    $yesterday = erp_stock_plan_shift_day($today, -1);
    $marks = erp_stock_plan_marks();

    if ($marks === false) {
        return array('ran' => false, 'reason' => 'error', 'rows_day' => '');
    }

    // The record begins with the first night recorded.
    if ($marks['began'] === '') {

        if (!erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_BEGAN, erp_stock_plan_day_mark($yesterday))) {
            return array('ran' => false, 'reason' => 'error', 'rows_day' => '');
        }

        $marks['began'] = $yesterday;
    }

    // Yesterday's row, the recount and the pruning, once a night.
    if ($marks['day'] < $yesterday) {

        $recount = erp_stock_plan_recount_range($today);

        if (!erp_stock_plan_record_day($yesterday, ($marks['planned'] !== '') && erp_stock_plan_cache_ready())
            || !erp_stock_plan_recount_days($recount[0], $recount[1])
            || (db_q("DELETE FROM erp_stock_days WHERE day < ?", array(erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_KEEP_DAYS))) === false)
            || !erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_DAY, erp_stock_plan_day_mark($yesterday))) {
            return array('ran' => false, 'reason' => 'error', 'rows_day' => '');
        }

        $marks['day'] = $yesterday;
    }

    // The 420 days before the record, a slice at a time.
    while (erp_stock_plan_fill_due($marks)) {

        if ($time_left() <= 5) {
            return array('ran' => true, 'reason' => 'more', 'rows_day' => $yesterday);
        }

        $slice = erp_stock_plan_fill_slice($marks['began'], $marks['fill'], ERP_STOCK_PLAN_FILL_SLICE);

        if ($slice === null) {

            if (!erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_FILLED, 1)) {
                return array('ran' => false, 'reason' => 'error', 'rows_day' => '');
            }

            $marks['filled'] = true;
            break;
        }

        if (!erp_stock_plan_fill_days($slice['from'], $slice['to'])
            || !erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_FILL, erp_stock_plan_day_mark($slice['from']))) {
            return array('ran' => false, 'reason' => 'error', 'rows_day' => '');
        }

        $marks['fill'] = $slice['from'];
    }

    // The forecast, once the night's row and the fill are in.
    if (erp_stock_plan_rebuild_due($marks, $yesterday, erp_stock_plan_cache_ready())) {

        $rebuilt = erp_stock_plan_rebuild($marks, $today, $time_left);

        if ($rebuilt !== 'done') {
            return array('ran' => ($rebuilt === 'more'), 'reason' => $rebuilt, 'rows_day' => ($rebuilt === 'more') ? $yesterday : '');
        }
    }

    return array('ran' => true, 'reason' => 'done', 'rows_day' => $yesterday);
}

/* ---------------------------------------------------------------------------
 * The forecast (erp_stock_plan): one row per tracked product, rebuilt every
 * night after the day's row. Pure functions first, then the reads and the
 * rebuild.
 * ------------------------------------------------------------------------- */

// Days the sales speed is read over, ending yesterday.
define('ERP_STOCK_PLAN_SPEED_DAYS', 56);
// Fewer in-stock days than this in the speed window: not enough history.
define('ERP_STOCK_PLAN_MIN_DAYS', 14);
// Last year's weeks: the season looks this many days back (52 weeks, so a
// weekday falls on the same weekday).
define('ERP_STOCK_PLAN_YEAR_DAYS', 364);
// Each season window must have sold at least this many units.
define('ERP_STOCK_PLAN_SEASON_MIN_UNITS', 10);
define('ERP_STOCK_PLAN_SEASON_MIN', 0.5);
define('ERP_STOCK_PLAN_SEASON_MAX', 2.0);
// The supplier's last orders with an invoice the lead time is measured on.
define('ERP_STOCK_PLAN_LEAD_ORDERS', 5);
// An order-by day within this many days is Soon.
define('ERP_STOCK_PLAN_SOON_DAYS', 14);
// Days left are capped here (about 100 years): a large stock over a slow
// speed would otherwise give millions of days, a run-out year past 9999 that
// no DATE column holds, and the batch's INSERT would fail every night.
define('ERP_STOCK_PLAN_MAX_DAYS_LEFT', 36500);
// Products rebuilt per batch.
define('ERP_STOCK_PLAN_BATCH', 500);
// Purchase orders read for the supplier of a product never invoiced.
define('ERP_STOCK_PLAN_ORDER_SCAN', 5000);
define('ERP_STOCK_PLAN_MARK_PLANNED', 'erp_stock_plan_planned');
define('ERP_STOCK_PLAN_MARK_CURSOR', 'erp_stock_plan_cursor');
// The config_text row of the settings card.
define('ERP_STOCK_PLAN_SETTINGS', 'erp_stock_plan_settings');

/**
 * Safety, cover and dead-stock days: the Stock Planning settings card's,
 * stored in config_text, or the defaults 7, 30 and 90.
 *
 * @return array{safety:int,cover:int,dead:int}
 */
function erp_stock_plan_settings()
{
    return erp_stock_plan_settings_parse(function_exists('pg_config_text') ? pg_config_text(ERP_STOCK_PLAN_SETTINGS) : '');
}

/**
 * Whole days from one day to another (negative when $to is earlier). Pure.
 *
 * @param string $from Y-m-d
 * @param string $to Y-m-d
 * @return int
 */
function erp_stock_plan_days_between($from, $to)
{
    $a = new DateTime((string) $from . ' 12:00:00', new DateTimeZone('UTC'));
    $b = new DateTime((string) $to . ' 12:00:00', new DateTimeZone('UTC'));

    return (int) round(($b->getTimestamp() - $a->getTimestamp()) / 86400);
}

/**
 * The days of a window on which the product was in stock, and the units
 * sold on them. A day with stock 0 is out of stock and left out, its units
 * too; a day with no row was in stock and sold nothing; a day with stock
 * unknown (before the record began) counts as in stock. Days before
 * $history_from are not known at all and are not counted. With $keep_end
 * the days after the window's last day in stock are counted too, with what
 * they sold: goods that did not come back were at the end of their season.
 * 'stocked' is the days in stock alone and 'sold' every unit of the window,
 * the days left out too. Pure.
 *
 * @param array<string,array{sold:int,stock:int|null}> $days day => row
 * @param string $before The day after the window's last day, Y-m-d.
 * @param string $history_from The first day the record holds.
 * @param bool $keep_end
 * @return array{days:int,units:int,stocked:int,sold:int}
 */
function erp_stock_plan_in_stock(array $days, $before, $history_from, $keep_end = false)
{
    $counted = 0;
    $stocked = 0;
    $units = 0;
    $sold = 0;

    for ($back = 1; $back <= ERP_STOCK_PLAN_SPEED_DAYS; $back++) {

        $day = erp_stock_plan_shift_day($before, -$back);

        if (($history_from !== '') && ($day < $history_from)) {
            break;
        }

        $row = $days[$day] ?? null;
        $day_sold = ($row === null) ? 0 : max(0, (int) $row['sold']);
        $sold += $day_sold;

        $out = ($row !== null) && ($row['stock'] !== null) && ((int) $row['stock'] === 0);
        $stocked += $out ? 0 : 1;

        // Read from the last day back: none in stock yet is the window's end.
        if ($out && (!$keep_end || ($stocked > 0))) {
            continue;
        }

        $counted++;
        $units += $day_sold;
    }

    return array('days' => $counted, 'units' => $units, 'stocked' => $stocked, 'sold' => $sold);
}

/**
 * (P3) Units a day: the units of the 56 days before today on which the
 * product was in stock, over those days (erp_stock_plan_in_stock()). Under
 * 14 in-stock days, or no sale on them: null, not enough history. Pure.
 *
 * @param array<string,array{sold:int,stock:int|null}> $days day => row
 * @param string $today Y-m-d
 * @param string $history_from The first day the record holds.
 * @return float|null
 */
function erp_stock_plan_speed(array $days, $today, $history_from)
{
    $window = erp_stock_plan_in_stock($days, $today, $history_from);

    if (($window['days'] < ERP_STOCK_PLAN_MIN_DAYS) || ($window['units'] <= 0)) {
        return null;
    }

    return (float) $window['units'] / $window['days'];
}

/**
 * (P4) Season: last year's units a day in the coming 56 days over last
 * year's units a day in the 56 days before them, between 0.5 and 2. Both
 * are read per day in stock, as the speed is, so weeks a shop was closed or
 * a product was missing are no slow weeks; only the days after the coming
 * window's last day in stock count, as the end of the season. 1 when either
 * window sold under 10 units, has under 14 days to read or reaches back
 * before the record; but 0.5 when the coming one had goods to sell and only
 * it sold under 10. Pure.
 *
 * @param array<string,array{sold:int,stock:int|null}> $days
 * @param string $today
 * @param string $history_from
 * @return float
 */
function erp_stock_plan_season(array $days, $today, $history_from)
{
    $year_ago = erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_YEAR_DAYS);
    $before_from = erp_stock_plan_shift_day($year_ago, -ERP_STOCK_PLAN_SPEED_DAYS);

    if (($history_from === '') || ($before_from < $history_from)) {
        return 1.0;
    }

    $before = erp_stock_plan_in_stock($days, $year_ago, $history_from);
    $ahead = erp_stock_plan_in_stock($days, erp_stock_plan_shift_day($year_ago, ERP_STOCK_PLAN_SPEED_DAYS), $history_from, true);

    // Weeks that had goods to sell and sold next to none after a window of
    // twice the minimum: the season was over, so the lower bound is certain.
    // A thin window before says less, as the product may have been new.
    if (($ahead['sold'] < ERP_STOCK_PLAN_SEASON_MIN_UNITS) && ($before['sold'] >= (2 * ERP_STOCK_PLAN_SEASON_MIN_UNITS)) && ($ahead['stocked'] >= ERP_STOCK_PLAN_MIN_DAYS)) {
        return ERP_STOCK_PLAN_SEASON_MIN;
    }

    foreach (array($ahead, $before) as $window) {
        // Too few units, or too few days to know what a day sold.
        if (($window['sold'] < ERP_STOCK_PLAN_SEASON_MIN_UNITS) || ($window['days'] < ERP_STOCK_PLAN_MIN_DAYS) || ($window['units'] <= 0)) {
            return 1.0;
        }
    }

    // Units a day over units a day, divided once so equal windows give 1.
    $season = ($ahead['units'] * $before['days']) / ($before['units'] * $ahead['days']);

    return round(min(ERP_STOCK_PLAN_SEASON_MAX, max(ERP_STOCK_PLAN_SEASON_MIN, $season)), 2);
}

/**
 * (P5) Each product's supplier: the account of its latest purchase
 * invoice, else of its latest purchase order, else the ERP account of the
 * supplier feed that carries it. Pure.
 *
 * @param array $invoice_lines product_id, account_id, issue_date, id
 * @param array $orders account_id, issue_date, id, lines (each product_id)
 * @param array $feeds product id => the feed's ERP account id (erp_stock_plan_feed_accounts())
 * @return array<int,array{account_id:int,source:string}> product id => supplier
 */
function erp_stock_plan_suppliers(array $invoice_lines, array $orders, array $feeds = array())
{
    $newer = function ($row, $than) {
        return ($than === null)
            || ((string) $row['issue_date'] > (string) $than['issue_date'])
            || (((string) $row['issue_date'] === (string) $than['issue_date']) && ((int) $row['id'] > (int) $than['id']));
    };

    $from_invoice = array();

    foreach ($invoice_lines as $row) {
        $id = (int) $row['product_id'];
        if (($id > 0) && ((int) $row['account_id'] > 0) && $newer($row, $from_invoice[$id] ?? null)) {
            $from_invoice[$id] = $row;
        }
    }

    $from_order = array();

    foreach ($orders as $order) {
        if ((int) $order['account_id'] <= 0) {
            continue;
        }

        foreach ((array) ($order['lines'] ?? array()) as $line) {
            $id = (int) ($line['product_id'] ?? 0);
            if (($id > 0) && $newer($order, $from_order[$id] ?? null)) {
                $from_order[$id] = $order;
            }
        }
    }

    $suppliers = array();

    foreach ($feeds as $id => $account_id) {
        if (((int) $id > 0) && ((int) $account_id > 0)) {
            $suppliers[(int) $id] = array('account_id' => (int) $account_id, 'source' => 'feed');
        }
    }

    foreach ($from_order as $id => $order) {
        $suppliers[$id] = array('account_id' => (int) $order['account_id'], 'source' => 'order');
    }

    foreach ($from_invoice as $id => $row) {
        $suppliers[$id] = array('account_id' => (int) $row['account_id'], 'source' => 'invoice');
    }

    ksort($suppliers);

    return $suppliers;
}

/**
 * (P6) Measured lead times: per supplier, the median of the days from a
 * purchase order's date to its first purchase invoice, over its last five
 * orders that have one. Pure.
 *
 * @param array $orders account_id, id, issue_date, invoice_date (first invoice)
 * @return array<int,int> account id => days
 */
function erp_stock_plan_lead_measured(array $orders)
{
    usort($orders, function ($a, $b) {
        $by_date = strcmp((string) $b['issue_date'], (string) $a['issue_date']);
        return ($by_date !== 0) ? $by_date : ((int) $b['id'] - (int) $a['id']);
    });

    $spans = array();

    foreach ($orders as $order) {
        $account = (int) $order['account_id'];

        if (($account <= 0) || (count($spans[$account] ?? array()) >= ERP_STOCK_PLAN_LEAD_ORDERS)) {
            continue;
        }

        $spans[$account][] = max(0, erp_stock_plan_days_between($order['issue_date'], $order['invoice_date']));
    }

    $lead = array();

    foreach ($spans as $account => $days) {
        sort($days);
        $count = count($days);
        $middle = intdiv($count, 2);
        $lead[$account] = ($count % 2 === 1) ? $days[$middle] : (int) round(($days[$middle - 1] + $days[$middle]) / 2);
    }

    ksort($lead);

    return $lead;
}

/**
 * (P6) A supplier's lead time and where it came from: measured, else the
 * days typed on the account card (0 = not typed), else unknown. Pure.
 *
 * @param int|null $measured
 * @param int $typed
 * @return array{days:int|null,source:string} source measured|typed|none
 */
function erp_stock_plan_lead($measured, $typed)
{
    if ($measured !== null) {
        return array('days' => max(0, (int) $measured), 'source' => 'measured');
    }

    if ((int) $typed > 0) {
        return array('days' => (int) $typed, 'source' => 'typed');
    }

    return array('days' => null, 'source' => 'none');
}

/**
 * Open quantities per product: what purchase orders still wait for.
 * Pure.
 *
 * @param array $progress_lists erp_purchase_order_progress() of each open order
 * @return array<int,float> product id => units
 */
function erp_stock_plan_open_quantities(array $progress_lists)
{
    $open = array();

    foreach ($progress_lists as $progress) {
        foreach ((array) $progress as $row) {
            $id = (int) ($row['product_id'] ?? 0);
            if (($id > 0) && ((float) $row['open'] > 0)) {
                $open[$id] = round(($open[$id] ?? 0) + (float) $row['open'], 4);
            }
        }
    }

    ksort($open);

    return $open;
}

/**
 * (P7, P8, P9) A product's plan. Days left are the stock over units a day
 * with the season; the run-out day is today plus them; the order-by day is
 * the run-out day less lead time and safety days, none while the lead time
 * is unknown. The quantity covers lead time, safety and cover days, less the
 * stock and the open quantity on purchase orders, rounded up, never below 0
 * (a stock below 0, sold on back order, adds the units owed); an unknown
 * lead time counts as 0 days for the quantity and the state.
 * Days left stop at ERP_STOCK_PLAN_MAX_DAYS_LEFT so the days stay dates.
 * Pure.
 *
 * @param array $in speed (float|null), season, stock, open, lead (int|null), today
 * @param array $settings erp_stock_plan_settings()
 * @return array{days_left:int|null,runout_day:string|null,order_by_day:string|null,quantity:int,state:string}
 */
function erp_stock_plan_forecast(array $in, array $settings)
{
    $speed = $in['speed'];
    $today = (string) $in['today'];

    if (($speed === null) || ($speed <= 0)) {
        return array('days_left' => null, 'runout_day' => null, 'order_by_day' => null, 'quantity' => 0, 'state' => 'no_history');
    }

    $daily = $speed * (float) $in['season'];
    $stock = max(0, (int) $in['stock']);
    $lead = ($in['lead'] === null) ? null : max(0, (int) $in['lead']);
    $lead_days = ($lead === null) ? 0 : $lead;

    $days_left = (int) min(ERP_STOCK_PLAN_MAX_DAYS_LEFT, floor(round($stock / $daily, 6)));
    $runout = erp_stock_plan_shift_day($today, $days_left);
    $order_by = erp_stock_plan_shift_day($runout, -($lead_days + (int) $settings['safety']));

    // Stock below 0 is units sold on back order and owed to customers: they
    // are ordered on top of the cover, so the quantity reads the stock as is.
    $need = $daily * ($lead_days + (int) $settings['safety'] + (int) $settings['cover']) - (int) $in['stock'] - (float) $in['open'];
    $quantity = max(0, (int) ceil(round($need, 6)));

    if (($lead !== null) && ($days_left < $lead)) {
        $state = 'runs_out';
    } elseif ($order_by <= $today) {
        $state = 'order_now';
    } elseif ($order_by <= erp_stock_plan_shift_day($today, ERP_STOCK_PLAN_SOON_DAYS)) {
        $state = 'soon';
    } else {
        $state = 'fine';
    }

    return array(
        'days_left'    => $days_left,
        'runout_day'   => $runout,
        'order_by_day' => ($lead === null) ? null : $order_by,
        'quantity'     => $quantity,
        'state'        => $state,
    );
}

/**
 * (P10) Dead stock: in stock and neither sold nor used in a make for more than
 * the dead-stock days, counting only days in stock. The count starts at the
 * last such day ($last_sale); for a product without one, at the first night the record holds it when that came
 * after the record began, else at the first day the record holds (days
 * before the record began count as in stock), and never before the day the
 * product was added, when that is known. The days at stock 0 since the
 * start are taken off. Its value is units times the average cost, in minor
 * units; null when no cost is known. Pure.
 *
 * @param int $stock
 * @param string|null $last_sale Y-m-d
 * @param string $history_from
 * @param string $today
 * @param int $dead_days
 * @param int|float|null $avg_cost Minor units, with decimals for a cost finer
 *                       than one (pg_stock_cost_number()); null or 0 = not known.
 * @param array $record first: the product's first day in erp_stock_days,
 *                      out: its days at stock 0 since the start, began: the
 *                      day the record began, added: the day the product was
 *                      added, '' = not known (erp_stock_plan_dead_records())
 * @return array{dead:bool,value:int|null}
 */
function erp_stock_plan_dead($stock, $last_sale, $history_from, $today, $dead_days, $avg_cost, array $record = array())
{
    $first = (string) ($record['first'] ?? '');
    $began = (string) ($record['began'] ?? '');

    if (($last_sale !== null) && ($last_sale !== '')) {
        $since = (string) $last_sale;
    } elseif (($first !== '') && ($began !== '') && ($first > $began)) {
        $since = $first;
    } else {
        $since = (string) $history_from;
    }

    // A shop that keeps its books here since last night has products it added
    // last week: they were on no shelf before.
    if ((($last_sale === null) || ($last_sale === '')) && ($since !== '')) {
        $since = max($since, (string) ($record['added'] ?? ''));
    }

    $stock = (int) $stock;

    if (($stock <= 0) || ($since === '')
        || ((erp_stock_plan_days_between($since, $today) - max(0, (int) ($record['out'] ?? 0))) <= (int) $dead_days)) {
        return array('dead' => false, 'value' => null);
    }

    $known = ($avg_cost !== null) && ($avg_cost > 0);

    return array('dead' => true, 'value' => $known ? pg_stock_cost_total($avg_cost, $stock) : null);
}

/**
 * The read behind dead stock for these products: the first day the record
 * holds each, and its days at stock 0 since the last sale the plan holds
 * (all of them when it never sold). '' without a product. Pure.
 *
 * @param array $product_ids
 * @return string
 */
function erp_stock_plan_dead_records_sql(array $product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));

    if (empty($ids)) {
        return '';
    }

    return "SELECT d.product_id, MIN(d.day) AS first_day,
            SUM(CASE WHEN d.stock = 0 AND (sp.last_sale IS NULL OR d.day >= sp.last_sale) THEN 1 ELSE 0 END) AS out_days
        FROM erp_stock_days d
        INNER JOIN erp_stock_plan sp ON sp.product_id = d.product_id
        WHERE d.product_id IN (" . implode(',', $ids) . ")
        GROUP BY d.product_id";
}

/**
 * What erp_stock_plan_dead() reads from the record for these products (only
 * those in stock need it), in chunks of 500.
 *
 * @param array $product_ids
 * @param string $began The day the record began.
 * @return array<int,array{first:string,out:int,began:string,added:string}>
 *         product id => record; a product without rows, added on a day not
 *         known, is left out
 */
function erp_stock_plan_dead_records(array $product_ids, $began)
{
    $records = array();

    foreach (array_chunk(array_values(array_unique(array_map('intval', $product_ids))), 500) as $chunk) {

        $sql = erp_stock_plan_dead_records_sql($chunk);
        $rows = ($sql === '') ? array() : erp_stock_plan_select($sql);

        if (($sql !== '') && pg_product_day_added_ready()) {
            $records += erp_stock_plan_dead_added_records(erp_stock_plan_select("SELECT id, created_timestamp FROM products
                WHERE created_timestamp > 0 AND id IN (" . implode(',', $chunk) . ")"), $began);
        }

        // A failed read leaves the products without a record: counted as
        // before, from the last sale or the record's first day.
        if ($rows === false) {
            continue;
        }

        foreach ($rows as $row) {
            $records[(int) $row['product_id']] = array(
                'first' => (string) $row['first_day'],
                'out'   => (int) $row['out_days'],
                'began' => (string) $began,
                'added' => (string) ($records[(int) $row['product_id']]['added'] ?? ''),
            );
        }
    }

    return $records;
}

/**
 * The records of products by the day each was added, before the daily record
 * is read. Pure.
 *
 * @param mixed  $rows  products rows (id, created_timestamp), false on a failed read
 * @param string $began The day the record began.
 * @return array product id => record as erp_stock_plan_dead_records() gives it
 */
function erp_stock_plan_dead_added_records($rows, $began)
{
    $records = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $added = pg_product_day_text($row['created_timestamp']);

        if ($added !== '') {
            $records[(int) $row['id']] = array('first' => '', 'out' => 0, 'began' => (string) $began, 'added' => $added);
        }
    }

    return $records;
}

/**
 * The INSERT of a batch of plan rows. The notice stamp is the bell's and
 * survives the rebuild. Pure.
 *
 * @param array $rows
 * @return string
 */
function erp_stock_plan_cache_sql(array $rows)
{
    $sql_day = function ($day) {
        return ($day === null) ? 'NULL' : "'" . erp_stock_plan_shift_day($day, 0) . "'";
    };

    $values = array();

    foreach ($rows as $row) {
        $values[] = '(' . (int) $row['product_id'] . ', '
            . number_format((float) $row['units_day'], 3, '.', '') . ', '
            . number_format((float) $row['season'], 2, '.', '') . ', '
            . (int) $row['supplier_id'] . ', '
            . (($row['lead_days'] === null) ? 'NULL' : min(65535, max(0, (int) $row['lead_days']))) . ", '"
            . (in_array($row['lead_source'], array('measured', 'typed'), true) ? $row['lead_source'] : 'none') . "', "
            . (($row['days_left'] === null) ? 'NULL' : max(0, (int) $row['days_left'])) . ', '
            . $sql_day($row['runout_day']) . ', '
            . $sql_day($row['order_by_day']) . ', '
            . max(0, (int) $row['quantity']) . ", '"
            . (in_array($row['state'], array('runs_out', 'order_now', 'soon', 'fine'), true) ? $row['state'] : 'no_history') . "', "
            . $sql_day($row['last_sale']) . ')';
    }

    return "INSERT INTO erp_stock_plan (product_id, units_day, season, supplier_id, lead_days, lead_source, days_left,
        runout_day, order_by_day, quantity, state, last_sale) VALUES " . implode(', ', $values) . "
        ON DUPLICATE KEY UPDATE units_day = VALUES(units_day), season = VALUES(season), supplier_id = VALUES(supplier_id),
        lead_days = VALUES(lead_days), lead_source = VALUES(lead_source), days_left = VALUES(days_left),
        runout_day = VALUES(runout_day), order_by_day = VALUES(order_by_day), quantity = VALUES(quantity),
        state = VALUES(state), last_sale = VALUES(last_sale)";
}

/**
 * One product's cache row from what the night read. Pure.
 *
 * @param int $product_id
 * @param array $ctx days, stock, today, history_from, supplier, lead, open, last_sale
 * @param array $settings
 * @return array
 */
function erp_stock_plan_product_row($product_id, array $ctx, array $settings)
{
    $speed = erp_stock_plan_speed($ctx['days'], $ctx['today'], $ctx['history_from']);
    $season = ($speed === null) ? 1.0 : erp_stock_plan_season($ctx['days'], $ctx['today'], $ctx['history_from']);
    $lead = $ctx['lead'];

    $plan = erp_stock_plan_forecast(array(
        'speed'  => $speed,
        'season' => $season,
        'stock'  => $ctx['stock'],
        'open'   => $ctx['open'],
        'lead'   => $lead['days'],
        'today'  => $ctx['today'],
    ), $settings);

    return array(
        'product_id'   => (int) $product_id,
        'units_day'    => ($speed === null) ? 0.0 : round($speed, 3),
        'season'       => $season,
        'supplier_id'  => (int) $ctx['supplier'],
        'lead_days'    => $lead['days'],
        'lead_source'  => $lead['source'],
        'days_left'    => $plan['days_left'],
        'runout_day'   => $plan['runout_day'],
        'order_by_day' => $plan['order_by_day'],
        'quantity'     => $plan['quantity'],
        'state'        => $plan['state'],
        'last_sale'    => $ctx['last_sale'],
    );
}

/**
 * Whether tonight's plan is still to be built: after the night's row and
 * the fill, once a night. Pure.
 *
 * @param array $marks erp_stock_plan_marks()
 * @param string $yesterday
 * @param bool $ready The table is in place.
 * @return bool
 */
function erp_stock_plan_rebuild_due(array $marks, $yesterday, $ready)
{
    return $ready && ($marks['began'] !== '') && !empty($marks['filled'])
        && ($marks['day'] >= $yesterday) && (($marks['planned'] ?? '') < $yesterday);
}

/**
 * Whether erp_stock_plan is in place (2026.11.0, 11.0.251).
 *
 * @return bool
 */
function erp_stock_plan_cache_ready()
{
    return pg_schema_has('erp_stock_plan');
}

/**
 * The first day the record holds: the fill's start, or the day the record
 * began while the fill has not run, never before the pruning edge.
 *
 * @param array $marks erp_stock_plan_marks()
 * @param string $today
 * @return string
 */
function erp_stock_plan_history_from(array $marks, $today)
{
    if ($marks['began'] === '') {
        return '';
    }

    $from = $marks['filled'] ? erp_stock_plan_fill_range($marks['began'])['from'] : (($marks['fill'] !== '') ? $marks['fill'] : $marks['began']);

    return max($from, erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_KEEP_DAYS));
}

/**
 * The ERP account of the supplier feed each of these products follows: the
 * item in use (active) first, else the newest item, among feeds that name an
 * account. Read only; empty without the feeds' tables.
 *
 * @param int[] $product_ids
 * @return array|false product id => account id
 */
function erp_stock_plan_feed_accounts(array $product_ids)
{
    $ids = array_values(array_filter(array_map('intval', $product_ids)));

    if (empty($ids) || !pg_schema_has('supplier_feed_items') || !pg_schema_has('supplier_feeds')) {
        return array();
    }

    $rows = erp_stock_plan_select("SELECT i.product_id, f.erp_account_id
        FROM supplier_feed_items i
        JOIN supplier_feeds f ON f.id = i.feed_id
        WHERE i.product_id IN (" . implode(',', $ids) . ") AND f.erp_account_id > 0 AND i.dismissed = 0
        ORDER BY i.active DESC, i.id DESC");

    if ($rows === false) {
        return false;
    }

    $accounts = array();

    foreach ($rows as $row) {
        if (!isset($accounts[(int) $row['product_id']])) {
            $accounts[(int) $row['product_id']] = (int) $row['erp_account_id'];
        }
    }

    return $accounts;
}

/**
 * The purchase orders still waiting for goods (open, sent, partly
 * received), every one of them. Pure.
 *
 * @return string
 */
function erp_stock_plan_open_orders_sql()
{
    return "SELECT id, account_id, issue_date, status, line_data FROM erp_purchase_orders
        WHERE status IN ('open', 'sent', 'partial')
        ORDER BY id ASC";
}

/**
 * Units owed on back order for a batch's products, in one read; empty
 * before order lines record what their sale took. The lines are those that
 * goods coming in are given to (pg_stock_waiting_lines()), so a unit given is
 * in neither the stock nor the units owed.
 *
 * @param array $product_ids
 * @return array|false product id => units, only products that owe
 */
function erp_stock_plan_owed_units(array $product_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    $lines = pg_stock_waiting_lines($product_ids, 'erp_stock_plan_select');

    if ($lines === false) {
        return false;
    }

    $owed = array();

    foreach ($lines as $line) {
        $owed[$line['product_id']] = ($owed[$line['product_id']] ?? 0) + $line['owed'];
    }

    return $owed;
}

/**
 * What every batch of the rebuild shares: suppliers' lead times, the typed
 * lead days, the open quantities and the purchase orders scanned for a
 * supplier.
 *
 * @return array|false
 */
function erp_stock_plan_shared()
{
    $shared = array('measured' => array(), 'typed' => array(), 'open' => array(), 'orders' => array());

    if (!function_exists('erp_purchase_orders_ready') || !erp_purchase_orders_ready()) {
        return $shared;
    }

    $orders = erp_stock_plan_select("SELECT o.id, o.account_id, o.issue_date, MIN(i.issue_date) AS invoice_date
        FROM erp_purchase_orders o
        JOIN erp_invoices i ON i.purchase_order_id = o.id
            AND i.direction = 'purchase' AND i.doc_type = 'invoice' AND i.status NOT IN ('draft', 'cancelled')
        WHERE o.status <> 'cancelled' AND o.account_id > 0
        GROUP BY o.id, o.account_id, o.issue_date");

    if ($orders === false) {
        return false;
    }

    $shared['measured'] = erp_stock_plan_lead_measured($orders);

    if (pg_schema_has('erp_accounts', 'lead_days')) {

        $rows = erp_stock_plan_select("SELECT id, lead_days FROM erp_accounts WHERE lead_days > 0");

        if ($rows === false) {
            return false;
        }

        foreach ($rows as $row) {
            $shared['typed'][(int) $row['id']] = (int) $row['lead_days'];
        }
    }

    $rows = erp_stock_plan_select("SELECT id, account_id, issue_date, line_data FROM erp_purchase_orders
        WHERE status <> 'cancelled'
        ORDER BY issue_date DESC, id DESC
        LIMIT " . ERP_STOCK_PLAN_ORDER_SCAN);

    if ($rows === false) {
        return false;
    }

    foreach ($rows as $row) {
        $shared['orders'][] = array('id' => (int) $row['id'], 'account_id' => (int) $row['account_id'], 'issue_date' => (string) $row['issue_date'], 'lines' => erp_purchase_order_lines($row));
    }

    // Every order still waiting for goods, however old: the supplier scan
    // above stops at the newest orders, the open quantity must not.
    $rows = erp_stock_plan_select(erp_stock_plan_open_orders_sql());

    if ($rows === false) {
        return false;
    }

    $progress = array();

    foreach ($rows as $row) {
        $quantities = erp_purchase_order_quantities((int) $row['id']);
        $progress[] = erp_purchase_order_progress(erp_purchase_order_lines($row), $quantities['received'], $quantities['drafted']);
    }

    $shared['open'] = erp_stock_plan_open_quantities($progress);

    return $shared;
}

/**
 * Rebuild the plan rows of one batch of tracked products after $cursor.
 *
 * @param int $cursor
 * @param array $shared erp_stock_plan_shared()
 * @param string $today
 * @param string $history_from
 * @param array $settings
 * @return int|false The last product id done, 0 when no product is left.
 */
function erp_stock_plan_rebuild_batch($cursor, array $shared, $today, $history_from, array $settings)
{
    $products = erp_stock_plan_select("SELECT id, inventory_quantity FROM products
        WHERE inventory = 1" . (pg_bundles_ready() ? ' AND bundle = 0' : '') . " AND id > " . (int) $cursor . "
        ORDER BY id ASC LIMIT " . ERP_STOCK_PLAN_BATCH);

    if ($products === false) {
        return false;
    }

    if (empty($products)) {
        return (db_q("DELETE FROM erp_stock_plan WHERE product_id > ?", array((int) $cursor)) === false) ? false : 0;
    }

    $stock = array();

    foreach ($products as $row) {
        $stock[(int) $row['id']] = (int) $row['inventory_quantity'];
    }

    $ids = implode(',', array_keys($stock));
    $last_id = max(array_keys($stock));

    // The speed window and last year's two season windows.
    $speed_from = erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_SPEED_DAYS);
    $season_from = erp_stock_plan_shift_day($today, -(ERP_STOCK_PLAN_YEAR_DAYS + ERP_STOCK_PLAN_SPEED_DAYS));
    $season_to = erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_YEAR_DAYS + ERP_STOCK_PLAN_SPEED_DAYS - 1);

    $rows = erp_stock_plan_select("SELECT product_id, day, sold, stock FROM erp_stock_days
        WHERE product_id IN (" . $ids . ")
        AND ((day >= '" . $speed_from . "' AND day < '" . erp_stock_plan_shift_day($today, 0) . "')
            OR (day >= '" . $season_from . "' AND day <= '" . $season_to . "'))");
    $sales = erp_stock_plan_select("SELECT product_id, MAX(day) AS last_sale FROM erp_stock_days
        WHERE product_id IN (" . $ids . ") AND sold > 0 GROUP BY product_id");
    $invoice_lines = erp_stock_plan_select("SELECT ii.product_id, i.account_id, i.issue_date, i.id
        FROM erp_invoices i
        JOIN erp_invoice_items ii ON ii.invoice_id = i.id
        WHERE i.direction = 'purchase' AND i.doc_type = 'invoice' AND i.status NOT IN ('draft', 'cancelled')
        AND ii.product_id IN (" . $ids . ")");

    if (($rows === false) || ($sales === false) || ($invoice_lines === false)) {
        return false;
    }

    $days = array();

    foreach ($rows as $row) {
        $days[(int) $row['product_id']][(string) $row['day']] = array(
            'sold'  => (int) $row['sold'],
            'stock' => ($row['stock'] === null) ? null : (int) $row['stock'],
        );
    }

    $last_sale = array();

    foreach ($sales as $row) {
        $last_sale[(int) $row['product_id']] = (string) $row['last_sale'];
    }

    $feeds = erp_stock_plan_feed_accounts(array_keys($stock));

    if ($feeds === false) {
        return false;
    }

    // Units sold on back order and still owed to customers: the stock
    // columns stop at 0, so the forecast is handed the stock less them.
    $owed = erp_stock_plan_owed_units(array_keys($stock));

    if ($owed === false) {
        return false;
    }

    $suppliers = erp_stock_plan_suppliers($invoice_lines, $shared['orders'], $feeds);
    $write = array();

    foreach ($stock as $id => $level) {

        $supplier = (int) ($suppliers[$id]['account_id'] ?? 0);
        $lead = ($supplier > 0)
            ? erp_stock_plan_lead($shared['measured'][$supplier] ?? null, (int) ($shared['typed'][$supplier] ?? 0))
            : array('days' => null, 'source' => 'none');

        $write[] = erp_stock_plan_product_row($id, array(
            'days'         => $days[$id] ?? array(),
            'stock'        => $level - ($owed[$id] ?? 0),
            'today'        => $today,
            'history_from' => $history_from,
            'supplier'     => $supplier,
            'lead'         => $lead,
            'open'         => (float) ($shared['open'][$id] ?? 0),
            'last_sale'    => $last_sale[$id] ?? null,
        ), $settings);
    }

    // A product no longer tracked (or deleted, or now a bundle) loses its row.
    if ((db_q(erp_stock_plan_cache_sql($write)) === false)
        || (db_q("DELETE FROM erp_stock_plan WHERE product_id > ? AND product_id <= ? AND product_id NOT IN (" . $ids . ")",
            array((int) $cursor, (int) $last_id)) === false)) {
        return false;
    }

    return (int) $last_id;
}

/**
 * The night's rebuild of the plan, in batches; resumes from the cursor mark.
 *
 * @param array $marks
 * @param string $today
 * @param callable $time_left
 * @return string done|more|error
 */
function erp_stock_plan_rebuild(array $marks, $today, $time_left)
{
    $shared = erp_stock_plan_shared();

    if ($shared === false) {
        return 'error';
    }

    $settings = erp_stock_plan_settings();
    $history_from = erp_stock_plan_history_from($marks, $today);
    $cursor = (int) db_value("SELECT last_run_at FROM cron_runs WHERE job_name = '" . ERP_STOCK_PLAN_MARK_CURSOR . "' LIMIT 1");

    while (true) {

        if ($time_left() <= 5) {
            return 'more';
        }

        $done = erp_stock_plan_rebuild_batch($cursor, $shared, $today, $history_from, $settings);

        if ($done === false) {
            return 'error';
        }

        if ($done === 0) {
            break;
        }

        $cursor = $done;

        if (!erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_CURSOR, $cursor)) {
            return 'error';
        }
    }

    if (!erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_CURSOR, 0)
        || !erp_stock_plan_mark_set(ERP_STOCK_PLAN_MARK_PLANNED, erp_stock_plan_day_mark(erp_stock_plan_shift_day($today, -1)))) {
        return 'error';
    }

    return 'done';
}

/**
 * The settings as stored (JSON of safety, cover and dead days), each in its
 * range and the default where missing: safety 0 to 365 (7), cover 0 to 365
 * (30), dead stock 1 to 3650 (90). Pure.
 *
 * @param string $stored
 * @return array{safety:int,cover:int,dead:int}
 */
function erp_stock_plan_settings_parse($stored)
{
    $values = json_decode((string) $stored, true);
    $values = is_array($values) ? $values : array();
    $settings = array();

    foreach (erp_stock_plan_settings_ranges() as $key => $range) {
        $value = (isset($values[$key]) && is_numeric($values[$key])) ? (int) $values[$key] : $range[2];
        $settings[$key] = min($range[1], max($range[0], $value));
    }

    return $settings;
}

/**
 * Each setting's lowest, highest and default value, keyed as stored.
 *
 * @return array<string,array{0:int,1:int,2:int}>
 */
function erp_stock_plan_settings_ranges()
{
    return array('safety' => array(0, 365, 7), 'cover' => array(0, 365, 30), 'dead' => array(1, 3650, 90));
}

/**
 * The settings card's field of each setting.
 *
 * @return array<string,string>
 */
function erp_stock_plan_settings_fields()
{
    return array('safety' => 'stock_plan_safety_days', 'cover' => 'stock_plan_cover_days', 'dead' => 'stock_plan_dead_days');
}

/**
 * What the settings card's post would refuse: a value that is not whole
 * days in its range. An empty box is the default. Pure.
 *
 * @param array $post
 * @return array field => sentence
 */
function erp_stock_plan_settings_refusals($post)
{
    $refusals = array();
    $ranges = erp_stock_plan_settings_ranges();

    foreach (erp_stock_plan_settings_fields() as $key => $field) {
        $value = $post[$field] ?? '';
        $value = is_string($value) ? trim($value) : null;

        if (($value === null) || (($value !== '') && ((preg_match('/^[0-9]{1,5}$/', $value) !== 1)
            || ((int) $value < $ranges[$key][0]) || ((int) $value > $ranges[$key][1])))) {
            $refusals[$field] = lang(array('string' => 'Enter whole days from {var:1} to {var:2}.', 'vars' => array($ranges[$key][0], $ranges[$key][1])));
        }
    }

    return $refusals;
}

/**
 * The value the settings card stores from its post; call it after
 * erp_stock_plan_settings_refusals() found nothing. Pure.
 *
 * @param array $post
 * @return string JSON
 */
function erp_stock_plan_settings_value($post)
{
    $values = array();

    foreach (erp_stock_plan_settings_fields() as $key => $field) {
        $value = (isset($post[$field]) && is_string($post[$field])) ? trim($post[$field]) : '';

        if ($value !== '') {
            $values[$key] = (int) $value;
        }
    }

    return json_encode(erp_stock_plan_settings_parse(json_encode($values)));
}

/**
 * Save the settings card. The plan takes them at the next night's rebuild.
 *
 * @param array $post
 * @return array ['success' => bool, 'field' => string, 'error' => string]
 */
function erp_stock_plan_settings_save($post)
{
    foreach (erp_stock_plan_settings_refusals($post) as $field => $error) {
        return array('success' => false, 'field' => $field, 'error' => $error);
    }

    $before = erp_stock_plan_settings();
    $value = erp_stock_plan_settings_value($post);

    if (!pg_config_text_save(ERP_STOCK_PLAN_SETTINGS, $value)) {
        return array('success' => false, 'field' => 'stock_plan_safety_days', 'error' => lang('The settings could not be saved.'));
    }

    if (erp_stock_plan_settings_parse($value) !== $before) {
        log_activity(lang('erp stock planning settings were changed'), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    return array('success' => true, 'field' => '', 'error' => '');
}

/**
 * The screen's states, in the order its filter lists them, dead stock last.
 *
 * @return array<string,string>
 */
function erp_stock_plan_state_labels()
{
    return array(
        'runs_out'   => lang('Runs out before goods can come'),
        'order_now'  => lang('Order now'),
        'soon'       => lang('Soon'),
        'fine'       => lang('Fine'),
        'no_history' => lang('Not enough history'),
        'dead'       => lang('Dead stock'),
    );
}

/**
 * The screen's filters from the address: a state (or 'all') and a supplier
 * account (0 for all). Pure.
 *
 * @param array $get
 * @return array{state:string,supplier:int}
 */
function erp_stock_plan_filters($get)
{
    $state = (isset($get['state']) && is_string($get['state'])) ? $get['state'] : 'all';
    $supplier = (isset($get['supplier']) && is_scalar($get['supplier'])) ? (int) $get['supplier'] : 0;

    return array(
        'state'    => array_key_exists($state, erp_stock_plan_state_labels()) ? $state : 'all',
        'supplier' => max(0, $supplier),
    );
}

/**
 * Whether a screen row passes the filters: dead stock by its own reading,
 * the other states by the plan's. Pure.
 *
 * @param array $row erp_stock_plan_screen_rows()
 * @param array $filters erp_stock_plan_filters()
 * @return bool
 */
function erp_stock_plan_row_matches(array $row, array $filters)
{
    if (($filters['supplier'] > 0) && ((int) $row['supplier_id'] !== (int) $filters['supplier'])) {
        return false;
    }

    if ($filters['state'] === 'dead') {
        return !empty($row['dead']);
    }

    return ($filters['state'] === 'all') || ($row['state'] === $filters['state']);
}

/**
 * Per supplier, the products the plan would order and how many: what one
 * press of New purchase order sends. A product with no supplier, nothing to
 * order or off sale (enabled '0') is left out. A supplier with more products than one purchase
 * order holds (ERP_MANUAL_MAX_LINES) gets one press per order's worth, as
 * the form keeps only that many lines. Sorted by supplier id. Pure.
 *
 * @param array $rows
 * @return array<int,array{supplier_id:int,name:string,quantities:array<int,int>}>
 */
function erp_stock_plan_supplier_orders(array $rows)
{
    $by_supplier = array();

    foreach ($rows as $row) {
        $supplier = (int) $row['supplier_id'];
        $quantity = (int) $row['quantity'];

        if (($supplier <= 0) || ($quantity <= 0) || ((string) ($row['enabled'] ?? '1') !== '1')) {
            continue;
        }

        if (!isset($by_supplier[$supplier])) {
            $by_supplier[$supplier] = array('name' => (string) $row['supplier_name'], 'quantities' => array());
        }

        $by_supplier[$supplier]['quantities'][(int) $row['product_id']] = $quantity;
    }

    ksort($by_supplier);

    $max = defined('ERP_MANUAL_MAX_LINES') ? (int) ERP_MANUAL_MAX_LINES : 200;
    $orders = array();

    foreach ($by_supplier as $supplier => $order) {
        foreach (array_chunk($order['quantities'], $max, true) as $quantities) {
            $orders[] = array('supplier_id' => (int) $supplier, 'name' => $order['name'], 'quantities' => $quantities);
        }
    }

    return $orders;
}

/**
 * A run-out or order-by day as the screen's list sorts it: an unknown day
 * last, after every real day, as an unknown days left is. Pure.
 *
 * @param string|null $day Y-m-d
 * @return string
 */
function erp_stock_plan_day_sort_value($day)
{
    return (($day === null) || ((string) $day === '')) ? '9999-12-31' : (string) $day;
}

/**
 * The day the plan was last worked out, when the nightly job has missed two
 * nights or more, '' while it runs or before the first plan. Pure.
 *
 * @param string $planned the mark's day (Y-m-d): the day before the run
 * @param string $today   Y-m-d
 * @return string Y-m-d or ''
 */
function erp_stock_plan_stopped_on($planned, $today)
{
    if (((string) $planned === '') || ((string) $planned >= erp_stock_plan_shift_day((string) $today, -2))) {
        return '';
    }

    return erp_stock_plan_shift_day((string) $planned, 1);
}

/**
 * The screen's read of the plan: products that still track stock and are
 * not bundles, out of the Recycle Bin, with name, stock, supplier and
 * average cost. The nightly cache keeps a product's row until the next
 * rebuild; a product switched off tracking stock (or made a bundle) since
 * would otherwise stay listed and in New purchase order. Pure.
 *
 * @param string $live_sql pg_catalog_bin_live_sql('p')
 * @param bool $bundles The products table has its bundle column.
 * @return string
 */
function erp_stock_plan_screen_sql($live_sql, $bundles)
{
    return "SELECT sp.product_id, sp.units_day, sp.season, sp.supplier_id, sp.lead_days, sp.lead_source,
            sp.days_left, sp.runout_day, sp.order_by_day, sp.quantity, sp.state, sp.last_sale,
            p.name AS product_sku, p.short_description AS product_name, p.inventory_quantity, p.enabled,
            COALESCE(a.title, '') AS supplier_name, COALESCE(" . pg_stock_cost_sql('avg_cost', 'c') . ", 0) AS avg_cost
        FROM erp_stock_plan sp
        INNER JOIN products p ON p.id = sp.product_id AND p.inventory = '1'" . ($bundles ? " AND p.bundle = '0'" : '') . (string) $live_sql . "
        LEFT JOIN erp_accounts a ON a.id = sp.supplier_id
        LEFT JOIN erp_product_costs c ON c.product_id = sp.product_id
        ORDER BY sp.product_id ASC";
}

/**
 * Every planned product with its name, stock, supplier and average cost,
 * and its dead-stock reading worked out now (P10).
 *
 * @param string $today
 * @param string $history_from
 * @param int $dead_days
 * @param string $began The day the record began.
 * @return array
 */
function erp_stock_plan_screen_rows($today, $history_from, $dead_days, $began = '')
{
    if (!erp_stock_plan_cache_ready()) {
        return array();
    }

    $rows = erp_stock_plan_select(erp_stock_plan_screen_sql(pg_catalog_bin_live_sql('p'), pg_bundles_ready()));

    if ($rows === false) {
        return array();
    }

    $in_stock = array();

    foreach ($rows as $row) {
        if ((int) $row['inventory_quantity'] > 0) {
            $in_stock[] = (int) $row['product_id'];
        }
    }

    $records = erp_stock_plan_dead_records($in_stock, $began);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');
    $held = pg_stock_supplier_held($in_stock);

    foreach ($rows as $i => $row) {
        // A supplier's units lie on no shelf of the shop.
        $dead = erp_stock_plan_dead(isset($held[(int) $row['product_id']]) ? 0 : (int) $row['inventory_quantity'], $row['last_sale'], $history_from, $today, $dead_days, pg_stock_cost_number($row['avg_cost']),
            $records[(int) $row['product_id']] ?? array());
        $rows[$i]['dead'] = $dead['dead'];
        $rows[$i]['dead_value'] = $dead['value'];
    }

    return $rows;
}
