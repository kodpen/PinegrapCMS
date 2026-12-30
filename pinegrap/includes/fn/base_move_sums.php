<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The last part of the move to another base currency (base_move.php): sums
 * kept without a currency. The order total of a visit and of a day of the
 * visitor statistics are converted; the customer figures are worked out again
 * from the orders by their own passes, asked for here.
 *
 * Nobody types a visit's total: an order that completes adds to it. A visit
 * not seen for a day before the move has only orders of the old base. Later
 * ones, which may get another order while the job runs, are in the copy
 * (base_move_copy.php): what the total had then is converted, what was added
 * since is of the new base already.
 *
 * The daily statistics are not written while this part is open
 * (pg_visitor_cleanup_run()), so a day found here is one of the old base.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_copy.php');

// Seconds before the move from which a visit may still get an order.
define('PG_BASE_MOVE_VISIT_SECONDS', 86400);

// Ids of a table one batch looks through.
define('PG_BASE_MOVE_SUMS_SPAN', 50000);

/**
 * The visits the copy holds.
 *
 * @param int $at  the moment of the move
 * @return array  table => description (base_move_copy.php)
 */
function pg_base_move_sums_tables($at)
{
    return array(
        'visitors' => array('amounts' => array('order_total'), 'where' => "visitors.stop_timestamp >= " . ((int) $at - PG_BASE_MOVE_VISIT_SECONDS)),
    );
}

/**
 * The highest total a table keeps.
 *
 * @param string $table
 * @return int
 */
function pg_base_move_sums_max($table)
{
    return (($table === 'visitors') && (pg_order_amount_max() <= PG_PRODUCT_PRICE_MAX)) ? 2147483647 : 9007199254740991;
}

/**
 * A total in the new base: what it had at the opening converted, what was
 * added since as it is. A statistic never stops the move, so one too high
 * for its column gets the highest. Pure.
 *
 * @param string $table
 * @param int    $now   the total as it is
 * @param int    $then  as it was at the opening
 * @param array  $move  new, rate
 * @return int
 */
function pg_base_move_sums_total($table, $now, $then, array $move)
{
    $max = pg_base_move_sums_max($table);

    if (abs((int) $then) * (float) $move['rate'] > $max) {
        return ((int) $then < 0) ? -$max : $max;
    }

    return max(-$max, min($max, pg_base_move_amount($then, $move['rate'], $move['new']) + (int) $now - (int) $then));
}

/**
 * The first place.
 *
 * @param array $move  at
 * @return array|null  pg_base_move_copy_take(); tops (table => ids below it
 *                     are older than the move), table and after (ids up to it
 *                     are through) of the walk that follows the copy
 */
function pg_base_move_sums_start(array $move)
{
    $tops = array();

    foreach (array('visitors', 'visitor_stats_daily') as $table) {
        if (!pg_schema_has($table)) {
            continue;
        }

        $result = db_q("SELECT COALESCE(MAX(id), 0) + 1 FROM " . $table);

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $tops[$table] = (int) mysqli_fetch_row($result)[0];
    }

    $place = pg_base_move_copy_take('sums', pg_base_move_sums_tables($move['at']), function () {
        return true;
    });

    return is_array($place) ? $place + array('tops' => $tops, 'table' => (string) key($tops), 'after' => 0) : null;
}

/**
 * The writes of rows read by the walk, rows with the same total in one. Pure.
 *
 * @param string $table
 * @param array  $rows  id, order_total
 * @param array  $move
 * @return array
 */
function pg_base_move_sums_writes($table, array $rows, array $move)
{
    $writes = array();

    foreach ($rows as $row) {
        $was = (int) $row['order_total'];
        $set = pg_base_move_sums_total($table, $was, $was, $move);

        if ($set !== $was) {
            $writes[$was] = $writes[$was] ?? array('table' => $table, 'ids' => array(), 'was' => array('order_total' => $was), 'set' => array('order_total' => $set));
            $writes[$was]['ids'][] = (int) $row['id'];
        }
    }

    return array_values($writes);
}

/**
 * The next batch (base_move.php): the copy's visits, the older ones, the
 * days, then the customer figures are asked for again.
 *
 * @param array $move
 * @param array $place  pg_base_move_sums_start()
 * @param array $again  ids of rows changed between a plan and its write
 * @param int   $limit
 * @return array|null
 */
function pg_base_move_sums_plan(array $move, array $place, array $again, $limit)
{
    $batch = array('writes' => array(), 'place' => $place, 'done' => false, 'counts' => array());

    if ($place === array()) {
        // The part joined the move after it was opened.
        $batch['place'] = pg_base_move_sums_start($move);

        return is_array($batch['place']) ? $batch : null;
    }

    if ($place['n'] <= $place['of']) {
        return pg_base_move_copy_plan('sums', pg_base_move_sums_tables($move['at']), $place, $again, $limit, function ($table, $row, $copy) use ($move) {
            $set = pg_base_move_sums_total($table, $row['order_total'], $copy['order_total'], $move);

            return ($set === (int) $row['order_total'])
                ? array('was' => array(), 'set' => array())
                : array('was' => array('order_total' => (int) $row['order_total']), 'set' => array('order_total' => $set));
        });
    }

    $table = (string) $place['table'];

    if ($table === '') {
        pg_base_move_sums_customers();
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');

        return pg_base_move_copy_drop('sums') ? array('done' => true, 'counts' => pg_base_move_by_hand_counts()) + $batch : null;
    }

    $after = (int) $place['after'];
    $top = (int) $place['tops'][$table];

    if (($again === array()) && ($after + 1 >= $top)) {
        $tables = array_keys($place['tops']);
        $batch['place'] = array('table' => (string) ($tables[(int) array_search($table, $tables, true) + 1] ?? ''), 'after' => 0) + $place;

        return $batch;
    }

    $until = min($top - 1, $after + PG_BASE_MOVE_SUMS_SPAN);
    $result = db_q("SELECT id, order_total FROM " . $table . " WHERE order_total <> 0"
        . (($again === array()) ? " AND id > " . $after . " AND id <= " . $until : " AND id IN (" . implode(', ', array_map('intval', $again)) . ")")
        . (($table === 'visitors') ? " AND stop_timestamp < " . ((int) $move['at'] - PG_BASE_MOVE_VISIT_SECONDS) : "")
        . " ORDER BY id LIMIT " . max(1, (int) $limit));

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    $batch['writes'] = pg_base_move_sums_writes($table, $rows, $move);

    if ($again === array()) {
        $batch['place']['after'] = (count($rows) < (int) $limit) ? $until : (int) end($rows)['id'];
        $batch['counts'] = array($table => array_sum(array_map(function ($write) {
            return count($write['ids']);
        }, $batch['writes'])));
    }

    return $batch;
}

/**
 * Has the customer figures (Customers report, buying rhythm) worked out anew
 * at the next run of the general job: a pass is noted as begun at a time no
 * kept state is of, so it starts from the first order.
 *
 * @return void
 */
function pg_base_move_sums_customers()
{
    foreach (array('customer_values', 'customer_rhythm') as $name) {
        if ((string) db_value("SELECT COUNT(*) FROM config_text WHERE name IN ('" . $name . "', '" . $name . "_pass')") !== '0') {
            pg_config_text_save($name . '_pass', (string) json_encode(array('lease' => 0, 'started' => 1, 'done' => 0, 'total' => 0)));
        }
    }
}

/**
 * The figures as the Site Log names them.
 *
 * @return array  table => name
 */
function pg_base_move_sums_names()
{
    return array(
        'visitors' => lang('Visits with an order'),
        'visitor_stats_daily' => lang('Daily visitor statistics'),
    );
}

/**
 * The part's line of the Site Log.
 *
 * @param array $move
 * @param array $counts  table => rows
 * @return string
 */
function pg_base_move_sums_log(array $move, array $counts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');

    return pg_log_lang(array(
        'string' => 'Move from {var:1} to {var:2}, visitor statistics expressed in {var:2} at the rate {var:3}: {var:4}. The scheduled job works the customer figures out again.',
        'vars' => array($move['old'], $move['new'], $move['rate'], pg_base_move_told_line(pg_base_move_told_named($counts, pg_base_move_sums_names()))),
    ));
}
