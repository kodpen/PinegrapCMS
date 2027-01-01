<?php
/**
 * Pinegrap - Customer-facing (and per-row admin) order cancellation endpoint.
 *
 * Visitor (or admin) submits a POST here from:
 *   - the order_view widget's "Siparişi İptal Et" form (customer self-service)
 *   - the admin view_orders.php per-row "İptal" button (admin context)
 *
 * Endpoint responsibilities:
 *   1. CSRF token validation (validate_token_field).
 *   2. Ownership / role gate — a customer can cancel only their own orders;
 *      an operator (USER_MANAGE_ECOMMERCE, i.e. anyone validate_ecommerce_access
 *      lets into the orders screens) can cancel any order.
 *   3. Delegate to process_order_cancellation() — that helper handles the
 *      status gate, what the customer may cancel, the DB update, the email notification, and
 *      the optional Iyzipay auto-refund. Keeping that logic in one place
 *      means the bulk-cancel path in edit_orders.php shares the same code.
 *
 * "Customers can cancel an order that has not shipped" (Site Settings,
 * E-Commerce; pg_customer_cancel_on()) must be on for customer self-service.
 * Operators are not blocked by it (they always have escape-hatch access).
 *
 * Site settings (data/config.php defines):
 *   ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED   — bool, default true. FALSE lets the
 *                                            CUSTOMER cancel goods that have
 *                                            left the shop, are packed for
 *                                            pickup or whose proof is
 *                                            approved; what else closes an order for them stands
 *                                            (pg_customer_order_cancel_answer()).
 *                                            Operators are never blocked.
 *   ECOMMERCE_CANCEL_EMAIL_NOTIFICATION    — bool, default true. Sends a
 *                                            cancellation confirmation email
 *                                            to the billing address.
 *   ECOMMERCE_ORDER_CANCEL_AUTO_REFUND     — bool, default false. Opt-in.
 *                                            Calls Iyzipay Cancel API and
 *                                            records refund_status. A
 *                                            customer's cancel that rests on
 *                                            something deleted since is left
 *                                            to staff (manual_required).
 *
 * Request: POST order_id=N [cancellation_reason=text] token=csrf [send_to=path]
 * Response: 302 redirect back to send_to (or PATH) with ?cancelled=1|already|shipped|closed|err
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// The reason and the screen marker post one value each: one posted as an
// array (cancellation_reason[]=) counts as not given instead of being cast
// to "Array" with an "Array to string conversion" warning.
pg_request_single_values(array('cancellation_reason', 'admin_context'));

validate_token_field();

if (!defined('ECOMMERCE') || ECOMMERCE !== true) {
    output_error(lang('E-commerce is not enabled on this site.'));
}

$order_id = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
if ($order_id <= 0) {
    output_error(lang('Order id is missing.'));
}

// ── Identify the caller ─────────────────────────────────────────────────
// "Operator" means anyone the backend already trusts with the orders screens,
// NOT just role 0. USER_MANAGE_ECOMMERCE carries exactly the predicate
// validate_ecommerce_access() uses (role < 3, or a contributor with the
// manage_ecommerce flag) and is only defined for logged-in users.
//
// Matching that rule matters: view_orders.php admits Managers and Designers,
// so gating on role === 0 meant a Manager's per-row cancel button fell into
// the CUSTOMER branch and was rejected as "not the order owner" — while the
// bulk "Cancel Selected" button on the same screen worked for them, because
// edit_orders.php passes is_admin unconditionally. Same screen, same user,
// two different answers.
$is_admin        = defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE === true;
$current_user_id = defined('USER_ID') ? (int) USER_ID : 0;

// Customers need the site-wide cancel-allowed flag. Operators bypass it (they
// already have full ecommerce access; the flag is for self-service UX).
if (!$is_admin) {
    if (!pg_customer_cancel_on()) {
        output_error(lang('Order cancellation is not enabled on this site.'));
    }
}

// Ownership lookup — required for the customer path. Operators skip. The
// order is its buyer's (pg_order_rights_user_id()).
if (!$is_admin) {
    $owner = db_item(
        "SELECT id, user_id, order_number FROM orders WHERE id = '" . e($order_id) . "' LIMIT 1"
    );
    $owner_id = is_array($owner) ? pg_order_rights_user_id($owner) : 0;
    if ($current_user_id <= 0 || $owner_id !== $current_user_id) {
        // The order by its number, as every other cancellation line names it.
        log_activity(pg_log_lang(array('string' => 'Access denied — non-owner attempted to cancel order #{var:1}', 'vars' => array(pg_order_log_number(is_array($owner) ? $owner : array('id' => $order_id))))));
        output_error(lang('You are not allowed to cancel this order.'));
    }
}

$reason = isset($_POST['cancellation_reason']) ? (string) $_POST['cancellation_reason'] : '';

// The order's history records the cancel, as the bulk cancel, the order
// screen and the API record theirs.
$audit_before = pg_audit_fetch('orders', $order_id);

// An operator is told when part of the payment pays another invoice, and
// confirms on the order's own screen; a customer's cancel goes through and
// leaves the payment to the operator. The orders list's question carries the
// switch "Also cancel the booking"; a customer is asked nothing about it.
$result = process_order_cancellation($order_id, $reason, $is_admin, $current_user_id, null, null, null, $is_admin ? false : null,
    ($is_admin && isset($_POST['cancel_booking_shown'])) ? isset($_POST['cancel_booking']) : null);

if ($result['status'] === 'success') {
    pg_audit_record('cancel', 'orders', $order_id, $audit_before);
}

// ── Redirect resolution ────────────────────────────────────────────────
// send_to is the page the order_view widget renders on (or the admin
// view_orders.php for the admin per-row case); the widget reads ?cancelled=*
// and renders the matching flash. PATH-only fallback when send_to is
// missing/junk.
$back = pg_safe_redirect_path($_POST['send_to'] ?? '', PATH);

$flag = 'err';
switch ($result['status']) {
    case 'success':   $flag = '1';       break;
    case 'already':   $flag = 'already'; break;
    case 'shipped':   $flag = 'shipped'; break;
    case 'closed':    $flag = 'closed';  break;
    case 'not_found': $flag = 'notfound'; break;
}

// ── Backend flash ──────────────────────────────────────────────────────
// The customer-facing order_view widget reads the ?cancelled=* query flag,
// but the admin list screen renders liveform notices instead. When the POST
// came from view_orders.php (hidden admin_context field) push the outcome
// onto that screen's liveform so the operator gets real feedback rather than
// a silent page reload.
if (isset($_POST['admin_context']) && $_POST['admin_context'] === 'view_orders') {
    $liveform_view_orders = new liveform('view_orders');

    switch ($result['status']) {
        case 'success':
            // The order screen's notices: the provider sentence only where
            // the cancellation left the payment to staff (none for a
            // transfer that never arrived), the gift card part told apart.
            $cancelled_order = (array) db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "'");
            $cancelled_owed  = pg_order_cancel_refund_owed($cancelled_order);

            $liveform_view_orders->add_notice(
                lang(array('string' => 'Order #{var:1} has been cancelled.', 'vars' => pg_order_log_number($cancelled_order + array('id' => $order_id))))
            );
            if ($result['refund_status'] === 'refunded') {
                $liveform_view_orders->add_notice(lang('The payment has been refunded.'));
            } elseif (!empty($result['payment_by_hand'])) {
                $liveform_view_orders->add_notice(pg_order_refund_instruction(pg_order_refund_way($cancelled_order)));

                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');
                $cancelled_left = pg_order_cancel_left_text($cancelled_order, $result);
                if ($cancelled_left !== '') {
                    $liveform_view_orders->add_notice(h($cancelled_left));
                }

                $cancelled_refusal = pg_order_refund_refusal_text(pg_payment_provider_name($cancelled_order), $result['refund_refusal'] ?? '');
                if ($cancelled_refusal !== '') {
                    $liveform_view_orders->add_notice($cancelled_refusal);
                }
            }
            foreach (pg_order_subscriptions_cancel_notices($result['subscriptions'] ?? array()) as $subscription_notice) {
                $liveform_view_orders->{$subscription_notice['warning'] ? 'add_warning' : 'add_notice'}($subscription_notice['html']);
            }
            foreach (pg_booking_deposit_cancel_notices_for($result['booking'] ?? null, array('id' => $current_user_id, 'role' => (int) USER_ROLE)) as $booking_notice) {
                $liveform_view_orders->{$booking_notice['warning'] ? 'add_warning' : 'add_notice'}($booking_notice['html']);
            }
            if ($cancelled_owed['gift_card'] > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
                $cancelled_money = function ($cents) use ($cancelled_order) {
                    return h(pg_order_money($cancelled_order, $cents));
                };
                foreach (pg_order_cancel_parts_lines(pg_order_cancel_parts_of($cancelled_order), $cancelled_money, false) as $cancelled_line) {
                    $liveform_view_orders->add_notice(lang($cancelled_line));
                }
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
            $cancelled_cards_spent = pg_order_cancelled_cards_spent(array($order_id));
            if ($cancelled_cards_spent !== '') {
                $liveform_view_orders->add_warning(h($cancelled_cards_spent));
            }
            // Units back at a location that is turned off.
            if ((int) ($result['stock_put_back'] ?? 0) > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
                foreach (pg_stock_put_back_notices(array($order_id)) as $put_back_notice) {
                    $liveform_view_orders->add_warning($put_back_notice);
                }
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
            pg_order_group_left_tell($liveform_view_orders, (int) $order_id);
            break;

        case 'already':
            $liveform_view_orders->mark_error('_error',lang('Order is already cancelled.'));
            break;

        case 'shipped':
            $liveform_view_orders->mark_error('_error',lang('This order has already shipped and can no longer be cancelled.'));
            break;

        case 'busy':
            $liveform_view_orders->mark_error('_error', h($result['message']));
            break;

        case 'money_elsewhere':
            $liveform_view_orders->mark_error('_error', h($result['message'] . ' ' . lang('The order was not cancelled. Cancel it on its own screen, which asks you to confirm.')));
            break;

        default:
            $liveform_view_orders->mark_error('_error',lang('The order could not be cancelled.'));
            break;
    }
}

$sep = (strpos($back, '?') === false) ? '?' : '&';
header('Location: ' . URL_SCHEME . HOSTNAME . $back . $sep . 'cancelled=' . $flag);
exit();
