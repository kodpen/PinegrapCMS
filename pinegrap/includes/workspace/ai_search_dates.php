<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the date of what search_records finds, and the order it comes
 * in. A list sorted by a date its rows do not show had an assistant open
 * record after record to learn the dates. A date is given only where the
 * answer is sorted by it and the kind's line ("about") names none, so a
 * search by a word or a number is as short as it was.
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
 * The date a kind's hits are given: its table, column and name in the hit,
 * and whether the hour is told. Pure.
 *
 * @return array[] kind => table, column, name, hour
 */
function ws_ai_search_date_columns()
{
    return array(
        'order'      => array('orders', 'order_date', 'placed', false),
        'invoice'    => array('erp_invoices', 'issue_date', 'issued', false),
        'erp_quote'  => array('erp_quotes', 'issue_date', 'issued', false),
        'edoc'       => array('erp_edoc_inbox', 'issue_date', 'issued', false),
        'cart_quote' => array('cart_quotes', 'created_at', 'made', false),
        'file'       => array('files', 'timestamp', 'at', true),
    );
}

/**
 * The order ws_ref_search() gives a kind in; '' for all kinds at once, and
 * where what was typed puts the better matches first. files.timestamp also
 * moves when a file is written over or moved, so a file's words say both.
 * Pure.
 *
 * @param string $kind
 * @param string $query what matched
 * @return string
 */
function ws_ai_search_order($kind, $query)
{
    $orders = array(
        'order' => 'newest first', 'contact' => 'newest first', 'form' => 'newest first',
        'file' => 'newest first; at: when it was added or last changed',
        'invoice' => 'newest first', 'waybill' => 'newest first', 'receipt' => 'newest first', 'edoc' => 'newest first',
        'erp_quote' => 'newest first', 'cart_quote' => 'newest first',
        'booking' => 'latest first', 'calendar_event' => 'latest first', 'plan' => 'latest first',
        'offer' => 'those in force first, then the newest', 'task' => 'open ones first, then the newest',
        'page' => 'by name', 'product' => 'those on sale first, by name', 'product_group' => 'those on sale first, by name',
    );
    $best_first = array('order', 'contact', 'product', 'product_group', 'booking', 'receipt');

    return (($query !== '') && in_array($kind, $best_first, true)) ? '' : ($orders[$kind] ?? '');
}

/**
 * The hits of one kind with their dates. They were resolved for the reader
 * already, so nothing is dated that the reader may not open. The Site API
 * runs the same search (ws_ai_tool_caller()) and answers as it did.
 *
 * @param string  $kind
 * @param array[] $found tag, name, about
 * @return array[]
 */
function ws_ai_search_dated($kind, $found)
{
    $date = ws_ai_search_date_columns()[$kind] ?? null;

    if (!$date || !$found || (function_exists('ws_ai_tool_caller') && ws_ai_tool_caller())) {
        return $found;
    }

    return ws_ai_search_dates_put($found, $date, array_column((array) db_items("SELECT id, " . $date[1] . " AS dated FROM " . $date[0]
        . " WHERE id IN (" . implode(',', array_map('ws_ai_search_hit_id', $found)) . ")"), 'dated', 'id'));
}

/**
 * The number in a hit's tag. Pure.
 */
function ws_ai_search_hit_id($hit)
{
    return (int) preg_replace('/\D+/', '', (string) $hit['tag']);
}

/**
 * Writes the dates into the hits, in the site's zone, the hour as last_changed
 * tells it (ws_ai_changed_told()); a record that keeps none stays as it is.
 *
 * @param array[] $found
 * @param array   $date  one of ws_ai_search_date_columns()
 * @param array   $times id => a Unix time or a day (Y-m-d)
 * @return array[]
 */
function ws_ai_search_dates_put($found, $date, $times)
{
    foreach ($found as $index => $hit) {
        $at = (string) ($times[ws_ai_search_hit_id($hit)] ?? '');
        $time = ctype_digit($at) ? (int) $at : (int) strtotime($at);

        if (($time > 0) && ($at !== '0000-00-00')) {
            $found[$index][$date[2]] = $date[3] ? pg_short_time_text($time, 'date_and_time') : date('Y-m-d', $time);
        }
    }

    return $found;
}
