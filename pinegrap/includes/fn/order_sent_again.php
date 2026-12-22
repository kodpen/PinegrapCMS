<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A checkout sent once more after its order was placed (two requests at the
 * same moment, or the old page sent again after Back): it leads to the
 * order's receipt instead of saying that the cart is empty.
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
 * Whether a checkout sent with an empty cart is the order this session has
 * just completed, sent once more (two requests at the same moment, or the old
 * page sent again after Back): the form's own total is that order's. A form
 * of another cart, emptied since, is not. Pure.
 *
 * @param array|false|null $order  the completed order's row: status, total
 *                                 (minor units)
 * @param array            $totals the form's total and total_with_surcharge
 *                                 (major units)
 * @return bool
 */
function pg_order_sent_again($order, $totals)
{
    if (!is_array($order) || !in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)) {
        return false;
    }

    foreach ((array) $totals as $total) {
        if (is_numeric($total) && ((int) round($total * 100) === (int) $order['total'])) {
            return true;
        }
    }

    return false;
}

/**
 * Leads a checkout sent once more, after its order was placed, to that
 * order's receipt and ends the request: the cart is empty because the order
 * went through, and submit_order() would say only that there are no items.
 * Any other checkout returns and goes on.
 *
 * @param string $type_value order_preview or express_order
 * @return void
 */
function pg_order_sent_again_receipt($type_value)
{
    $order_id = (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0);

    if (($order_id <= 0) || pg_payment_is_return_mode($_GET['mode'] ?? '')) {
        return;
    }

    $totals = array($_POST['total'] ?? '', $_POST['total_with_surcharge'] ?? '');

    if (!pg_order_sent_again(db_item("SELECT status, total FROM orders WHERE id = '" . $order_id . "'"), $totals)) {
        return;
    }

    $lines = db_q(pg_order_lines_sql(), array((string) ($_SESSION['ecommerce']['order_id'] ?? '')));

    if (!$lines || (mysqli_num_rows($lines) > 0)) {
        return;
    }

    include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    $liveform = new liveform($type_value);
    $liveform->remove_form();

    $page_id = (isset($_POST['page_id']) && is_string($_POST['page_id'])) ? $_POST['page_id'] : '';
    $page = mysqli_fetch_assoc(db_q(pg_order_checkout_page_sql($type_value), array($page_id)));
    $next_page_url = URL_SCHEME . HOSTNAME . PATH . get_page_name(is_array($page) ? $page['next_page_id'] : '');
    $next_page_url .= (strpos($next_page_url, '?') === false ? '?' : '&') . 'order_id=' . $order_id;

    header('Location: ' . $next_page_url);
    exit();
}
