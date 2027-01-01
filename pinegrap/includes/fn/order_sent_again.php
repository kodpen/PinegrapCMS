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
 * Keeps a cart that this visit's own payment completed as the order it has
 * placed. A payment service's message completes the order while the visitor is
 * away, and init.php lets go of it: without this the visitor who had paid came
 * back to a receipt page with no order, and the checkout page sent once more
 * said that there are no items. Somebody else's order is not named: only the
 * visit that started the payment, while nobody opened the cart since.
 *
 * @param array $order the row let go of: id, status
 * @param array $io    stand-ins: mine, forget
 * @return bool whether the order is kept
 */
function pg_order_paid_while_away($order, array $io = array())
{
    if (!in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

    $io += array(
        'mine'   => 'pg_order_payment_is_mine',
        'forget' => function ($form_name) {
            include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
            $form = new liveform($form_name);
            $form->remove_form();
        },
    );

    if (!$io['mine']((int) $order['id'])) {
        return false;
    }

    $_SESSION['ecommerce']['completed_order_id'] = (int) $order['id'];

    // What was typed for this order is not the next one's.
    $io['forget']('order_preview');
    $io['forget']('express_order');

    return true;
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

    $page_id = (isset($_POST['page_id']) && is_scalar($_POST['page_id'])) ? (string) $_POST['page_id'] : '';
    $page = mysqli_fetch_assoc(db_q(pg_order_checkout_page_sql($type_value), array($page_id)));

    header('Location: ' . pg_order_next_page_url($page_id, is_array($page) ? $page['next_page_id'] : 0, $order_id));
    exit();
}
