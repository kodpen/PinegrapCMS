<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the cancel box of the order screen says beside
 * pg_order_cancel_effects(): the payment as the cancelled order will owe it,
 * and the folders the customer loses.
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
 * The cancel's payment plan as the box words it, by the figure the cancelled
 * order's screen names. The plan knows neither a payment out of a till, which
 * moves no refunded_amount, nor the money of a counter sale paid in full: that
 * one names no payment method, so the cancel flags nothing. A void is not sent
 * once a till paid a part back (pg_order_cancel_plan_paid_back()). Pure.
 *
 * @param array $plan    pg_order_cancel_payment_plan()
 * @param array $owed    pg_credit_refund_cancel_owed(): payment and sent
 * @param bool  $by_hand the Payment card of the cancelled counter sale asks to
 *                       give the money back (pg_order_view_counter_payment())
 * @return array the plan
 */
function pg_order_cancel_box_payment(array $plan, array $owed, $by_hand)
{
    if ($plan['action'] === 'void') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');

        return pg_order_cancel_plan_paid_back($plan, (int) $owed['sent']);
    }

    if ($by_hand && ($plan['action'] === 'none')) {
        $plan['action'] = 'manual';
    }

    if ($plan['action'] !== 'manual') {
        return $plan;
    }

    $plan['refunded'] += max(0, (int) $owed['sent']);
    $plan['remaining'] = max(0, (int) $owed['payment']);

    if ($plan['remaining'] === 0) {
        $plan['action'] = 'none';
    }

    return $plan;
}

/**
 * The cancel box's line for each folder whose access ends or gets shorter, in
 * the form pg_order_cancel_effects() gives its lines and in the words of the
 * refund box (pg_order_refund_back_texts()). Pure.
 *
 * @param array    $changes pg_order_folder_access_back()
 * @param callable $name    folder id => its name, escaped
 * @param callable $date    Y-m-d => the date as it is printed, escaped
 * @param string   $today   Y-m-d
 * @return array
 */
function pg_order_cancel_folder_effects(array $changes, callable $name, callable $date, $today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
    $effects = array();

    foreach ($changes as $folder => $change) {
        // The days other purchases gave can be over as well.
        $ends_now = ($change['action'] === 'delete') || ($change['expiration_date'] < (string) $today);

        $effects[] = array('key' => 'folder', 'tone' => 'secondary', 'icon' => 'bi-folder', 'text' => $ends_now
            ? array('string' => 'Access to the folder {var:1} ends now.', 'vars' => array($name($folder)))
            : array('string' => 'Access to the folder {var:1} ends on {var:2}, {var:3} day(s) earlier.',
                'vars' => array($name($folder), $date($change['expiration_date']), pg_order_refund_days_between($change['expiration_date'], $change['end']))));
    }

    return $effects;
}
