<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data erasure and what an order says of its buyer beside the
 * billing fields: the reason it was cancelled for, the EU VAT id it was sold
 * under, and the watcher an order line names.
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

// The order lines one read brings.
const PG_PRIVACY_ORDER_TEXTS_PIECE = 200;

/**
 * The condition that an order's cancellation reason goes: any text but the
 * sentence the software writes itself on an order whose bank transfer never
 * came. That one names nobody and is told as the sweep tells it when it
 * finds its orders (pg_transfer_cancel_before_limit_query()). Pure.
 *
 * @param string[] $patterns pg_transfer_cancel_reason_patterns()
 * @return string
 */
function pg_privacy_reason_goes_where(array $patterns)
{
    $own = array_map(function ($pattern) {
        return "(`cancellation_reason` LIKE '" . e($pattern) . "' ESCAPE '|')";
    }, $patterns);

    return "((`cancellation_reason` <> '')" . ($own ? " AND NOT (" . implode(' OR ', $own) . ")" : '') . ")";
}

/**
 * The same on this site, in every language the software comes with.
 *
 * @return string
 */
function pg_privacy_reason_goes()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');

    return pg_privacy_reason_goes_where(pg_transfer_cancel_reason_patterns(pg_transfer_cancel_reason_texts()));
}

/**
 * The order lines that name one of the person's addresses or user names as
 * the watcher. No index serves the column, so the table is walked by its id
 * and only the lines that match come.
 *
 * @param string[] $names
 * @return int[]
 */
function pg_privacy_line_watcher_ids(array $names)
{
    $names = array_values(array_unique(array_filter(array_map(function ($name) {
        return mb_strtolower(trim((string) $name), 'UTF-8');
    }, $names), 'strlen')));
    $ids = array();
    $last = 0;

    if (!$names || !pg_schema_has('order_items', 'add_watcher')) {
        return $ids;
    }

    $in = "'" . implode("', '", array_map('e', $names)) . "'";

    do {
        $rows = (array) db_items("SELECT id, add_watcher FROM order_items WHERE id > " . $last . " AND LOWER(add_watcher) IN (" . $in . ") ORDER BY id LIMIT " . PG_PRIVACY_ORDER_TEXTS_PIECE);

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            // Compared here: the database takes "ayşe" and "ayse" for one.
            if (in_array(mb_strtolower(trim((string) $row['add_watcher']), 'UTF-8'), $names, true)) {
                $ids[] = $last;
            }
        }
    } while (count($rows) === PG_PRIVACY_ORDER_TEXTS_PIECE);

    return $ids;
}
