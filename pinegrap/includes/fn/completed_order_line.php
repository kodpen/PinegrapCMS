<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line over the cart, express order and order preview pages that tells a
 * visitor the order they have just placed was received, with a link to its
 * receipt.
 * When the checkout's answer is lost on the way, the visitor comes back to an
 * empty cart; without the line nothing says that the order was placed, and
 * they may place it again.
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

// How long after the order was completed the line is drawn, in seconds.
if (!defined('PG_COMPLETED_ORDER_LINE_SECONDS')) {
    define('PG_COMPLETED_ORDER_LINE_SECONDS', 1800);
}

/**
 * Whether the line is drawn for the session's last completed order: a placed
 * order, not a cancelled one, completed less than 30 minutes ago. The
 * completion writes order_date, so it is the time the order was placed. Pure.
 *
 * @param array|null $order the order's row: status, order_date (Unix time)
 * @param int        $now   Unix time
 * @return bool
 */
function pg_completed_order_line_shown($order, $now)
{
    if (!is_array($order) || !in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)) {
        return false;
    }

    $age = (int) $now - (int) ($order['order_date'] ?? 0);

    return ($age >= 0) && ($age < PG_COMPLETED_ORDER_LINE_SECONDS);
}

/**
 * The address a completed checkout sends the visitor to: the checkout page's
 * next page with the order's id. Pure.
 *
 * @param string $page_name the next page's name, '' when there is none
 * @param int    $order_id
 * @param string $base      the site's path, with its last slash
 * @return string unescaped; '' without a page
 */
function pg_completed_order_receipt_url($page_name, $order_id, $base)
{
    $page_name = (string) $page_name;

    if (($page_name === '') || ((int) $order_id <= 0)) {
        return '';
    }

    return $base . $page_name . ((strpos($page_name, '?') === false) ? '?' : '&') . 'order_id=' . (int) $order_id;
}

/**
 * The line itself, drawn as a form's notice is. It names the order: over a
 * cart filled again it would else read as the answer to the new order, above
 * the reason that one's card was refused.
 *
 * @param string     $receipt_url  unescaped; '' leaves the link out
 * @param string|int $order_number '' or 0 for an order without a number
 * @return string
 */
function pg_completed_order_line_html($receipt_url, $order_number = '')
{
    $receipt_url = (string) $receipt_url;
    $order_number = trim((string) $order_number);
    $sentence = in_array($order_number, array('', '0'), true)
        ? lang('Your order was received.')
        : lang(array('string' => 'Your order {var:1} was received.', 'vars' => array($order_number)));

    return '<div class="software_notice alert alert-success show pg-completed-order" role="status">'
        . '<p class="notice mb-0">' . h($sentence)
        . (($receipt_url !== '') ? ' <a class="alert-link" href="' . h($receipt_url) . '">' . h(lang('View your receipt')) . '</a>' : '')
        . '</p></div>';
}

/**
 * The line in a page container, for a widget that draws nothing else. Pure.
 *
 * @param string $line pg_completed_order_line()
 * @return string '' without a line
 */
function pg_completed_order_line_boxed($line)
{
    return ((string) $line === '') ? '' : '<div class="container py-4">' . $line . '</div>';
}

/**
 * The page a checkout page leads to once the order is completed.
 *
 * @param mixed $page_id orders.checkout_page_id
 * @return int 0 when the page is gone or names none
 */
function pg_completed_order_next_page_id($page_id)
{
    $row = pg_order_checkout_page_row($page_id);

    return (int) ($row['next_page_id'] ?? 0);
}

/**
 * Whether the next page draws the order now: while the shop is off, only the
 * classic order receipt and a page with the designer's order view do. Pure.
 *
 * @param string $page_type      the next page's page_type
 * @param bool   $has_order_view whether the page carries the order view widget
 * @param bool   $shop_off       pg_shop_off()
 * @return bool
 */
function pg_completed_order_receipt_opens($page_type, $has_order_view, $shop_off)
{
    return !$shop_off || $has_order_view || ((string) $page_type === 'order receipt');
}

/**
 * The line for this visitor, '' when their session has completed no order in
 * the last 30 minutes. The receipt is the next page of the checkout page the
 * order was placed on; that page's own access rule decides who opens it.
 * Nothing is drawn for a render no visitor sees: an e-mail, the editor's
 * Preview, the SEO pass, the search index.
 *
 * @return string
 */
function pg_completed_order_line()
{
    $order_id = (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0);

    if (($order_id <= 0) || pg_sw_messages_held_back() || (defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true))) {
        return '';
    }

    $order = db_item(
        "SELECT status, order_date, order_number" . (pg_schema_has('orders', 'checkout_page_id') ? ', checkout_page_id' : '') . "
        FROM orders
        WHERE id = '" . $order_id . "'");

    if (!pg_completed_order_line_shown($order, time())) {
        return '';
    }

    pg_page_cache_personal('completed_order');

    $next_page_id = pg_completed_order_next_page_id($order['checkout_page_id'] ?? 0);
    $page = ($next_page_id > 0) ? db_item("SELECT page_name, page_type FROM page WHERE page_id = '" . $next_page_id . "'") : null;
    $shop_off = pg_shop_off();
    $has_order_view = $shop_off && is_array($page) && !empty(_pg_find_system_widget_on_page($next_page_id, 'order_view'));
    $page_name = (is_array($page) && pg_completed_order_receipt_opens($page['page_type'], $has_order_view, $shop_off)) ? (string) $page['page_name'] : '';

    return pg_completed_order_line_html(pg_completed_order_receipt_url($page_name, $order_id, PATH), $order['order_number'] ?? '');
}
