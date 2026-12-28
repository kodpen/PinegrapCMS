<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The main menu's To ship number after the page: when it is due the Orders
 * row is drawn with the last one and marked, and the browser asks for the new
 * one in a request of its own (api.php's menu_to_ship_count), so no page waits
 * for a count that reads every order line of the shop.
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

/**
 * The words of the count, the hover text of its pill.
 *
 * @param int $count
 * @return string
 */
function pg_menu_to_ship_title($count)
{
    return lang(array('string' => '{var:1} order(s) to ship', 'vars' => $count));
}

/**
 * The mark of a row whose number is late, for backend.src.js; '' when the
 * number is not.
 *
 * @param array $to_ship pg_order_to_ship_menu_count()
 * @param bool  $entry   whether the row's panel has a To ship entry
 * @return string attributes for the row's tag
 */
function pg_menu_to_ship_mark(array $to_ship, $entry)
{
    return empty($to_ship['late']) ? '' : ' data-pg-menu-to-ship="' . ($entry ? 'entry' : 'row') . '"';
}

/**
 * The To ship entry of the Orders row's panel, under All Orders: the list the
 * count is about, with the same pill. Nothing to ship draws no entry.
 *
 * @param array  $to_ship pg_order_to_ship_menu_count()
 * @param string $target  the menu links' target attribute, ready to print
 * @return string HTML
 */
function pg_menu_to_ship_entry(array $to_ship, $target)
{
    if ($to_ship['count'] <= 0) {
        return '';
    }

    return '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . h(pg_order_to_ship_menu_url($to_ship['oldest'], time())) . '\'' . $target . ' data-pg-menu-label=\'' . h(lang('To ship')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-box-seam bi-me-2 pg-menu-has-badge pg-menu-to-ship\'>' . lang('To ship') . pg_menu_count_badge($to_ship['count'], pg_menu_to_ship_title($to_ship['count'])) . '</a>';
}

/**
 * The answer to a marked row's request: the row's pill and the entry, each ''
 * when nothing is to ship, and the dashboard's quiet line, null for none. The
 * entry carries no target; the browser gives it the one of the entry above it.
 *
 * @param array      $to_ship pg_order_to_ship_menu_count(true)
 * @param array|null $older   pg_older_orders_line()
 * @return array
 */
function pg_menu_to_ship_answer(array $to_ship, $older = null)
{
    return array(
        'status' => 'success',
        'badge'  => pg_menu_count_badge($to_ship['count'], pg_menu_to_ship_title($to_ship['count'])),
        'entry'  => pg_menu_to_ship_entry($to_ship, ''),
        'older'  => $older,
    );
}
