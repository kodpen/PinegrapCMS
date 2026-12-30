<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order and the order that follows it (an exchange, goods sent again) name
 * each other: the lines staff read on View Order, the same lines on the
 * buyer's order page, what the buyer of an exchange still has to pay, on the
 * page and in the order's e-mail, and what a return that paid an exchange
 * order tells the buyer.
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
 * Whether the database keeps which order an order follows.
 *
 * @return bool
 */
function pg_order_send_again_ready()
{
    return pg_schema_has('orders', 'follows_order_id') && pg_schema_has('orders', 'follows_kind');
}

/**
 * Why goods are sent again. Pure but for lang().
 *
 * @return array orders.follows_kind => label
 */
function pg_order_send_again_reasons()
{
    return array(
        'resend_broken' => lang('Arrived broken'),
        'resend_lost'   => lang('Lost on the way'),
        'resend_wrong'  => lang('Wrong item sent'),
        'resend_other'  => lang('Another reason'),
    );
}

/**
 * How an order may follow another. Pure but for lang().
 *
 * @return array orders.follows_kind => label; a sale of its own is '' and not
 *               among them
 */
function pg_order_follow_kind_labels()
{
    return array('exchange' => lang('Exchange')) + pg_order_send_again_reasons();
}

/**
 * An order's name in a link to it. Pure but for lang().
 *
 * @param array $order id, order_number
 * @return string HTML
 */
function pg_order_follow_link(array $order)
{
    return '<a href="view_order.php?id=' . (int) $order['id'] . '">#' . h(pg_order_log_number($order)) . '</a>';
}

/**
 * The line under an order's heading that names the order it follows, and
 * those that name the orders that follow it. A cancelled follower replaced
 * nothing and is not named. Pure but for lang() and $name.
 *
 * @param array      $order     orders row: follows_order_id, follows_kind
 * @param array|null $first     the followed order (id, order_number), null
 *                              when it is gone
 * @param array      $followers rows of id, order_number, status, follows_kind
 * @param callable   $name      order row => HTML, '' for an order the reader
 *                              is not told of
 * @return string[] HTML
 */
function pg_order_follow_lines(array $order, $first, array $followers, $name = 'pg_order_follow_link')
{
    $lines = array();
    $kind = (string) ($order['follows_kind'] ?? '');

    if ((int) ($order['follows_order_id'] ?? 0) > 0) {
        $reason = (strpos($kind, 'resend_') === 0) ? (pg_order_send_again_reasons()[$kind] ?? '') : '';
        $named = $first ? $name($first) : h(lang('a deleted order'));

        if ($named !== '') {
            $lines[] = lang(array(
                'string' => ($kind === 'exchange') ? 'Exchange for order {var:1}' : 'Sent again for order {var:1}',
                'vars'   => array($named),
            )) . (($reason !== '') ? ' (' . h($reason) . ')' : '');
        }
    }

    $links = array('exchange' => array(), 'resend' => array());

    foreach ($followers as $follower) {
        $named = ((string) ($follower['status'] ?? '') === 'cancelled') ? '' : $name($follower);

        if ($named !== '') {
            $links[((string) $follower['follows_kind'] === 'exchange') ? 'exchange' : 'resend'][] = $named;
        }
    }

    if ($links['exchange']) {
        $lines[] = lang(array('string' => 'Exchanged with order {var:1}', 'vars' => array(implode(', ', $links['exchange']))));
    }

    if ($links['resend']) {
        $lines[] = lang(array('string' => 'Sent again with order {var:1}', 'vars' => array(implode(', ', $links['resend']))));
    }

    return $lines;
}

/**
 * pg_order_follow_lines() of a stored order.
 *
 * @param array    $order orders row
 * @param callable $name  as pg_order_follow_lines() takes it; its rows carry
 *                        status, user_id, type and contact_id too
 * @return string[] HTML
 */
function pg_order_follow_head(array $order, $name = 'pg_order_follow_link')
{
    if (!pg_order_send_again_ready()) {
        return array();
    }

    $first_id = (int) ($order['follows_order_id'] ?? 0);
    $columns = 'id, order_number, status, user_id, type, contact_id, follows_kind';

    return pg_order_follow_lines(
        $order,
        ($first_id > 0) ? db_item("SELECT " . $columns . " FROM orders WHERE id = '" . $first_id . "'") : null,
        (array) db_items("SELECT " . $columns . " FROM orders
            WHERE (follows_order_id = '" . (int) $order['id'] . "') AND (status <> 'incomplete')
            ORDER BY id"),
        $name);
}

/* ---------------------------------------------------------------------------
   The buyer's side
   --------------------------------------------------------------------------- */

/**
 * Another order's name for a buyer: a link where the site has an order page,
 * the plain number where it has none, and '' for an order this buyer may not
 * open, whose number is not told either.
 *
 * @param array $order     orders row: id, order_number, user_id, type, contact_id
 * @param int   $viewer_id the signed-in account
 * @return string HTML
 */
function pg_order_follow_buyer_name(array $order, $viewer_id)
{
    static $page = null;

    if (!pg_order_view_owner_matches(pg_order_rights_user_id($order), $viewer_id)) {
        return '';
    }

    $number = '#' . h(pg_order_log_number($order));
    $page = ($page === null) ? (string) get_page_type_url('view order') : $page;

    return ($page === '')
        ? $number
        : '<a href="' . h($page . ((strpos($page, '?') === false) ? '?' : '&') . 'id=' . (int) $order['id']) . '">' . $number . '</a>';
}

/**
 * What the buyer of an exchange order that costs more than its return still
 * has to pay, while the order asks for it. A row is read by its id, so any
 * reader of an order may ask. An order of the same price, a cheaper one, one
 * paid in full, cancelled or whose goods came back has none.
 *
 * @param int $order_id
 * @return array|null order (its row), paid (what the return paid) and left,
 *                    minor units of the order's currency
 */
function pg_order_exchange_due($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_send_again_ready() || !pg_order_gift_card_short_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $order = db_item("SELECT id, order_number, status, user_id, type, contact_id, follows_order_id, follows_kind, gift_card_short"
        . (pg_order_return_paid_ready() ? ', return_paid' : '') . (pg_order_charged_ready() ? ', charged_currency' : '') . "
        FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || !$order || (pg_order_short_reason($order) !== 'exchange') || !pg_order_gift_card_short_waits($order)) {
        return null;
    }

    return array(
        'order' => $order,
        'paid'  => pg_order_return_paid($order),
        'left'  => pg_order_short_asked($order),
    );
}

/**
 * pg_order_exchange_due() in words, for the notice above the order and the
 * order's e-mail. Pure but for lang().
 *
 * @param array|null $due
 * @return string[] plain text
 */
function pg_order_exchange_due_lines($due)
{
    if ($due === null) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $lines = ($due['paid'] > 0) ? array(lang('Paid by a return') . ': ' . pg_order_money($due['order'], $due['paid'])) : array();
    $lines[] = pg_order_short_text($due['order'], 'label', $due['left']);

    return $lines;
}

/**
 * The columns pg_order_exchange_to_pay_text() reads of a listed order, as SQL
 * after other columns; '' before the update brings them.
 *
 * @return string
 */
function pg_order_exchange_to_pay_sql()
{
    return (pg_order_send_again_ready() && pg_order_gift_card_short_ready()) ? ', follows_kind, gift_card_short' : '';
}

/**
 * What the buyer still has to pay of an order, as their list of orders says
 * it under the total: the amount the order's own page asks for
 * (pg_order_exchange_due()). Only an exchange order whose difference is open
 * is asked about, so a list costs no query for its other orders.
 *
 * @param array $order id and the columns of pg_order_exchange_to_pay_sql()
 * @return string plain text, '' where the total says it all
 */
function pg_order_exchange_to_pay_text(array $order)
{
    if (!pg_order_exchange_unpaid($order)) {
        return '';
    }

    $due = pg_order_exchange_due((int) ($order['id'] ?? 0));

    return (($due !== null) && ($due['left'] > 0))
        ? lang(array('string' => '{var:1} to pay', 'vars' => array(pg_order_money($due['order'], $due['left']))))
        : '';
}

/**
 * What the receipt e-mail of an exchange order says of the money still to
 * pay: the order it is the exchange of, by its number alone, what the return
 * paid and the rest. A guest has no order page, so the e-mail says it all.
 *
 * @param int $order_id
 * @return string[] plain text, empty when nothing is open
 */
function pg_order_exchange_mail_lines($order_id)
{
    $due = pg_order_exchange_due($order_id);

    if ($due === null) {
        return array();
    }

    $order = $due['order'];
    $first = ((int) $order['follows_order_id'] > 0)
        ? db_item("SELECT id, order_number, user_id, type, contact_id FROM orders WHERE id = '" . (int) $order['follows_order_id'] . "'")
        : null;
    // A first order that went to another account is not told, as on the page.
    $named = is_array($first) && $first && (pg_order_rights_user_id($first) === pg_order_rights_user_id($order));

    return array_merge(
        $named ? pg_order_follow_lines($order, $first, array(), function ($other) {
            return '#' . pg_order_log_number($other);
        }) : array(),
        pg_order_exchange_due_lines($due));
}

/**
 * pg_order_exchange_mail_lines() above an order in its HTML e-mail and on the
 * receipt page. Drawn beside the layout, so one saved earlier has it.
 *
 * @param int $order_id
 * @return string HTML, '' when nothing is open
 */
function pg_order_exchange_mail_html($order_id)
{
    $lines = pg_order_exchange_mail_lines($order_id);

    return $lines
        ? '<div class="alert alert-info pg-order-follow" style="margin-bottom: 15px">' . implode('<br>', array_map('h', $lines)) . '</div>' /* @pg-site-output */
        : '';
}

/**
 * The notice above an order on the buyer's order page that names the order it
 * follows and the orders that follow it. Staff's reason for sending goods
 * again stays with staff, and an order that was cancelled replaced nothing.
 * What an exchange left to pay stands under the names
 * (pg_order_exchange_due()).
 * The caller has checked that the viewer owns the order.
 *
 * @param array $order     orders row; follows_order_id and follows_kind are
 *                         read by id when the row lacks them
 * @param int   $viewer_id the signed-in account
 * @param string[] $more   further lines of the notice, HTML
 * @return string HTML, '' when there is nothing to name
 */
function pg_order_follow_buyer_html(array $order, $viewer_id, array $more = array())
{
    if (((int) $viewer_id <= 0) || !pg_order_send_again_ready()) {
        return '';
    }

    if (!array_key_exists('follows_order_id', $order) || !array_key_exists('follows_kind', $order)) {
        $order = (array) db_item("SELECT id, follows_order_id, follows_kind FROM orders WHERE id = '" . (int) ($order['id'] ?? 0) . "'");
    }

    if (empty($order['id'])) {
        return '';
    }

    $order['follows_kind'] = ((string) $order['follows_kind'] === 'exchange') ? 'exchange' : 'resend';

    $lines = pg_order_follow_head($order, function ($other) use ($viewer_id) {
        return pg_order_follow_buyer_name($other, $viewer_id);
    });

    if ($order['follows_kind'] === 'exchange') {
        $lines = array_merge($lines, array_map('h', pg_order_exchange_due_lines(pg_order_exchange_due((int) $order['id']))));
    }

    $lines = array_merge($lines, $more);

    return $lines
        ? '<div class="alert alert-info pg-order-follow" role="status" style="margin-bottom: 15px">' . implode('<br>', $lines) . '</div>' /* @pg-site-output */
        : '';
}

/**
 * What the returns of an order tell of their exchange, for a layout saved
 * before the returns list had a place for it. Pure but for lang().
 *
 * @param array  $returns   pg_return_customer_view()'s returns
 * @param string $tree_json the widget's layout
 * @return string[] HTML
 */
function pg_return_exchange_unplaced(array $returns, $tree_json)
{
    $lines = array();

    if (strpos((string) $tree_json, '__return_exchange_html') === false) {
        foreach ($returns as $return) {
            if ((string) ($return['exchange_html'] ?? '') !== '') {
                $lines[] = h(lang(array('string' => 'Return request #{var:1}', 'vars' => array((int) $return['id'])))) . ': ' . $return['exchange_html'];
            }
        }
    }

    return $lines;
}

/**
 * What the buyer reads on a return that paid an exchange order: that the
 * goods were exchanged, with which order, and the money that is still open or
 * went back. Pure but for lang().
 *
 * @param string $name    the exchange order's name, HTML; '' when the buyer
 *                        may not open it
 * @param string $short   what the buyer still owes, plain text, '' for none
 * @param string $paid    what the buyer paid on top, plain text, '' for none
 * @param string $refund  what went back to the buyer, plain text, '' for none
 * @param bool   $covered the return paid the whole order; false where a rest
 *                        was never paid and is asked for no more
 * @return string HTML
 */
function pg_return_exchange_told_html($name, $short, $paid, $refund, $covered = true)
{
    $said = array(($name !== '')
        ? lang(array('string' => 'Exchanged with order {var:1}', 'vars' => array($name))) . '.'
        : h(lang('Exchanged')) . '.');

    if ($short !== '') {
        $said[] = h(lang(array('string' => 'Still to pay: {var:1}.', 'vars' => array($short))));
    } elseif ($paid !== '') {
        $said[] = h(lang(array('string' => 'Paid for the difference: {var:1}.', 'vars' => array($paid))));
    } elseif ($covered) {
        $said[] = h(lang('Your return paid for it in full.'));
    }

    if ($refund !== '') {
        $said[] = h(lang(array('string' => 'Given back: {var:1}.', 'vars' => array($refund))));
    }

    return implode(' ', $said);
}

/**
 * A return as the buyer reads it (pg_return_present()), once it paid an
 * exchange order: exchange_html says so, a finished one is called exchanged
 * rather than refunded, and no refund date stands where nothing is left to
 * give back.
 *
 * @param array $shown  pg_return_present()
 * @param array $return order_returns row with its items
 * @param array $order  the first order's row; its owner is who reads this
 * @return array $shown
 */
function pg_return_exchange_shown(array $shown, array $return, array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $made = pg_return_exchange_order($return);

    if ($made === null) {
        return $shown;
    }

    $done = ((int) ($return['refunded_at'] ?? 0) > 0);
    $short = max(0, (int) $made['gift_card_short']);
    $paid = max(0, (int) $made['total'] - pg_order_return_paid($made) - $short);
    $asked = pg_order_short_asked($made);
    $refund = $done ? max(0, (int) ($return['refund_amount'] ?? 0)) : 0;

    $shown['exchange_html'] = pg_return_exchange_told_html(
        pg_order_follow_buyer_name($made, pg_order_rights_user_id($order)),
        ($asked > 0) ? pg_order_money($made, $asked) : '',
        ($paid > 0) ? pg_order_money($made, $paid) : '',
        ($refund > 0) ? pg_return_money_text($refund, $order) : '',
        $short <= 0);

    if ($done) {
        $shown['status_label'] = lang('Exchanged');
    } elseif (((string) $shown['refund_deadline'] !== '') && pg_return_exchange_settled($return)) {
        $shown['refund_deadline'] = '';
    }

    return $shown;
}
