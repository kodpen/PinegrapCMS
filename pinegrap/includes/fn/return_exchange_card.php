<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Exchange card of View Return: what each returned line is exchanged for,
 * the sums, the press that makes the order, and the order once it is made.
 *
 * Loaded by view_return.php alone (require_once).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');

/**
 * Whether a person who is on the return's screen may make its exchange
 * order: what Create Order asks beyond it.
 *
 * @return bool
 */
function pg_return_exchange_may_make()
{
    return pg_shop_part_open('counter');
}

/**
 * The card's own post: works out the sums, or makes the order.
 *
 * @param int    $return_id
 * @param string $action  exchange_sums or exchange_make
 * @param array  $posted
 * @param int    $user_id
 * @return array ok (the order was made), error (plain text, '' when only the
 *               sums were asked for), notice
 */
function pg_return_exchange_post($return_id, $action, array $posted, $user_id)
{
    if (!pg_return_exchange_may_make()) {
        return array('ok' => false, 'error' => lang('You may not create an order here.'), 'notice' => '');
    }

    $seen = is_string($posted['exchange_seen'] ?? null) ? $posted['exchange_seen'] : '';
    $made = pg_return_exchange_order_make($return_id, $posted, $seen, $user_id, $action === 'exchange_sums');

    if ($made['ok']) {
        unset($_SESSION['software']['return_exchange']);

        return array('ok' => true, 'error' => '', 'notice' => lang(array('string' => 'Order {var:1} was made in exchange for this return.', 'vars' => array($made['order_number']))));
    }

    // The choice and the delivery just worked out, for the page that follows.
    $kept = array_filter($posted, function ($value, $name) {
        return is_string($value) && (preg_match('/^exchange_to_\d{1,10}$/D', (string) $name) === 1);
    }, ARRAY_FILTER_USE_BOTH);
    $_SESSION['software']['return_exchange'] = array(
        'return_id' => (int) $return_id,
        'choice'    => $kept,
        'shipping'  => ($made['sums'] !== null) ? $made['sums']['shipping'] : null,
    );

    // The card itself says what the choice still wants.
    $error = (($action === 'exchange_sums') && ($made['code'] === 'choice')) ? '' : $made['error'];

    return array('ok' => false, 'error' => $error, 'notice' => '');
}

/**
 * What pg_return_exchange_post() kept for this return, taken once.
 *
 * @param int $return_id
 * @return array choice (null for none), shipping
 */
function pg_return_exchange_form_kept($return_id)
{
    $kept = $_SESSION['software']['return_exchange'] ?? null;
    unset($_SESSION['software']['return_exchange']);

    if (!is_array($kept) || ((int) ($kept['return_id'] ?? 0) !== (int) $return_id)) {
        return array('choice' => null, 'shipping' => null);
    }

    return array('choice' => $kept['choice'], 'shipping' => $kept['shipping']);
}

/**
 * The Exchange card, '' where it has no place.
 *
 * @param array  $return    pg_return_load()'s
 * @param string $form_keys the screen's hidden fields: token, id, status
 * @param array  $user
 * @return string HTML
 */
function pg_return_exchange_card(array $return, $form_keys, $user)
{
    $made = ((int) ($return['exchange_order_id'] ?? 0) > 0) ? pg_return_exchange_order($return) : null;

    if ($made !== null) {
        return pg_return_exchange_card_frame(pg_return_exchange_made_html($return, $made, $user));
    }

    $freed = pg_return_exchange_freed($return);
    $cancelled = ((int) ($return['exchange_order_id'] ?? 0) > 0)
        ? db_item("SELECT id, order_number FROM orders WHERE (id = '" . (int) $return['exchange_order_id'] . "') AND (follows_kind = 'exchange') AND (status = 'cancelled')")
        : null;

    if ((!$freed && !in_array((string) $return['status'], array('approved', 'shipped', 'received'), true)) || !pg_return_exchange_may_make()) {
        return '';
    }

    $kept = pg_return_exchange_form_kept($return['id']);
    $read = pg_return_exchange_order_read($return, time());

    // Nothing wished for and nothing to offer: every other return.
    if (($read === null) || (!$cancelled && !array_filter(array_column($read['lines'], 'wish')) && !array_filter(array_column($read['lines'], 'exchanges')))) {
        return '';
    }

    $html = $cancelled ? '
                    <div class="alert theme-warning mb-5" role="status">' . lang(array('string' => 'Order {var:1} was made in exchange for this return and then cancelled: the return can be refunded or exchanged again.', 'vars' => array(pg_return_exchange_order_link($cancelled)))) . '</div>' : '';

    if ($read['refusal'] !== '') {
        return pg_return_exchange_card_frame($html . '
                    <p class="small fg-secondary mb-0">' . h($read['refusal']) . '</p>');
    }

    $choice = pg_return_exchange_order_choice($read['lines'], $kept['choice']);

    return pg_return_exchange_card_frame($html . '
                    <form method="post" action="view_return.php">
                        ' . $form_keys . pg_return_exchange_order_lines_html($read, $choice)
                        . pg_return_exchange_sums_html($return, $read, $choice, $read['charged'] ? $kept['shipping'] : 0) . '
                    </form>');
}

/**
 * The card around its content.
 *
 * @param string $html
 * @return string HTML
 */
function pg_return_exchange_card_frame($html)
{
    return '
            <div class="card mb-7" id="exchange">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Exchange')) . '</span>
                </div>
                <div class="card-body">' . $html . '
                </div>
            </div>';
}

/**
 * An order's number as a link to its screen.
 *
 * @param array $order id, order_number
 * @return string HTML
 */
function pg_return_exchange_order_link(array $order)
{
    return '<a href="view_order.php?id=' . (int) $order['id'] . '">#' . h((string) $order['order_number']) . '</a>';
}

/**
 * The sums and the buttons under the lines.
 *
 * @param array    $return
 * @param array    $read
 * @param array    $choice
 * @param int|null $shipping null while the delivery is not worked out
 * @return string HTML
 */
function pg_return_exchange_sums_html(array $return, array $read, array $choice, $shipping)
{
    $order = $read['first']['order'];
    $money = function ($cents) use ($order) {
        return h(pg_return_money_text((int) $cents, $order));
    };
    $cell = function ($label, $value, $strong = false) {
        return '
                            <div class="col-12 md:col-4"><span class="fg-secondary">' . h($label) . ':</span> ' . ($strong ? '<strong>' . $value . '</strong>' : $value) . '</div>';
    };
    $refusal = pg_return_exchange_order_choice_refusal($read, $choice);
    $sums = ($refusal === '') ? pg_return_exchange_order_sums($read, $choice, $shipping) : null;
    $seen = ($sums !== null) ? pg_return_exchange_order_seen($sums) : '';
    $html = '
                        <div class="row g-3 small mb-5">' . $cell(lang('The return is worth'), $money($read['worth']));

    if ($sums !== null) {
        $html .= $cell(lang('The new products cost'), $money($sums['goods']))
            . $cell(lang('Shipping'), ($shipping === null) ? h(lang('worked out with the sums')) : ($shipping ? $money($shipping) : h(lang('Free'))));

        if ($sums['due'] > 0) {
            $html .= $cell(lang('The customer still pays'), $money($sums['due']), true);
        } elseif ($sums['back'] > 0) {
            $html .= $cell(lang('Goes back to the customer'), $money($sums['back']), true);
        } else {
            $html .= $cell(lang('Difference'), $money(0), true);
        }
    }

    $html .= '
                        </div>';
    $notes = array();

    if ($refusal !== '') {
        $notes[] = $refusal;
    } elseif ($sums['back'] > 0) {
        $notes[] = lang('What is left over is given back with the refund of this return.');
    }

    if (($sums !== null) && pg_return_exchange_tax_moved($read, $choice)) {
        $notes[] = lang('The tax rate has changed since the first order: the new order carries the rate of today.');
    }

    if (((int) $return['received_at'] === 0) && !pg_return_without_goods($return)) {
        $notes[] = lang('The returned goods are not back yet.');
    }

    foreach ($notes as $note) {
        $html .= '
                        <p class="small fg-secondary mb-3">' . h($note) . '</p>';
    }

    return $html . '
                        <input type="hidden" name="exchange_seen" value="' . h($seen) . '" autocomplete="off">
                        <div class="d-flex flex-wrap gap-3 mt-5">
                            <button type="submit" name="action" value="exchange_sums" class="pg-button pg-button-quiet">' . h(lang('Work out the sums')) . '</button>' . (($seen !== '') ? '
                            <button type="submit" name="action" value="exchange_make" class="pg-button pg-button-fill" data-confirm-content="' . h(pg_return_exchange_question($sums, $order)) . '"><i class="bi bi-arrow-left-right me-2" aria-hidden="true"></i>' . h(lang('Make the exchange order')) . '</button>' : '') . '
                        </div>';
}

/**
 * What the button asks before the order is made.
 *
 * @param array $sums
 * @param array $order
 * @return string plain text
 */
function pg_return_exchange_question(array $sums, array $order)
{
    $question = lang('A new order is made with these products and the customer is told by e-mail.');

    if ($sums['due'] > 0) {
        $question .= ' ' . lang(array('string' => '{var:1} is left to be paid.', 'vars' => array(pg_return_money_text($sums['due'], $order))));
    }

    return $question;
}

/**
 * Whether a chosen line is taxed at another rate than it was sold at. Pure.
 *
 * @param array $read
 * @param array $choice
 * @return bool
 */
function pg_return_exchange_tax_moved(array $read, array $choice)
{
    foreach (array_filter($choice) as $id => $product_id) {
        $sold = $read['sale']['lines'][$id]['tax_rate'] ?? null;
        $now = $read['lines'][$id]['exchanges'][$product_id]['rate'] ?? null;

        if (($sold !== null) && ($now !== null) && (abs((float) $sold - (float) $now) > 0.0005)) {
            return true;
        }
    }

    return false;
}

/**
 * The card once the order is made: its link, what the return paid of it,
 * what is left to be paid or given back, and the return invoice that is not
 * issued yet.
 *
 * @param array $return
 * @param array $made   pg_return_exchange_order()'s
 * @param array $user
 * @return string HTML
 */
function pg_return_exchange_made_html(array $return, array $made, $user)
{
    $paid = pg_order_return_paid_row(array('id' => $made['id'], 'follows_kind' => 'exchange'));
    $money = function ($cents) use ($made) {
        return pg_return_money_text((int) $cents, $made);
    };
    $html = '
                    <p class="mb-3">' . lang(array('string' => 'Order {var:1} was made in exchange for this return.', 'vars' => array(pg_return_exchange_order_link($made)))) . '</p>
                    <div class="row g-3 small">
                        <div class="col-12 md:col-4"><span class="fg-secondary">' . h(lang('Order total')) . ':</span> ' . h($money($made['total'])) . '</div>
                        <div class="col-12 md:col-4"><span class="fg-secondary">' . h(lang('Paid by this return')) . ':</span> ' . h($money($paid['return_paid'])) . '</div>' . (((int) $made['gift_card_short'] > 0) ? '
                        <div class="col-12 md:col-4"><span class="fg-secondary">' . h(lang('The customer still pays')) . ':</span> <strong>' . h($money($made['gift_card_short'])) . '</strong></div>' : '') . '
                    </div>';
    $plan = pg_return_refund_plan($return);

    if ($plan === null) {
        return $html;
    }

    if (((int) $plan['rest'] > 0) && ((string) $return['status'] !== 'refunded')) {
        $html .= '
                    <p class="small fg-secondary mt-3 mb-0">' . h(lang(array('string' => '{var:1} of this return is left to be given back with its refund.', 'vars' => array($money($plan['rest']))))) . '</p>';
    }

    $invoice_id = (int) ($plan['erp']['invoice_id'] ?? 0);

    if (($invoice_id > 0) && !empty($plan['erp']['quantities'])) {
        $html .= '
                    <p class="small fg-secondary mt-3 mb-0">' . h(lang(array('string' => 'The return invoice for {var:1} is not issued yet. Until then the new invoice shows as unpaid by the part the return pays.', 'vars' => array((string) $plan['erp']['invoice_number']))));

        if (pg_return_erp_hand_off($user)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            $html .= ' <a href="' . h('add_erp_return.php?' . http_build_query(array(
                'invoice_id' => $invoice_id,
                'back_order' => (int) $return['order_id'],
                'refund'     => erp_return_hand_off_keep($invoice_id, $plan['erp']['quantities']),
            ))) . '">' . h(lang('Issue the return invoice')) . '</a>';
        }

        $html .= '</p>';
    }

    return $html;
}
