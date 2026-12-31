<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - why an ERP account has nothing to be reminded of
 * (change_erp_reminder.php): the reason that holds, each once, with the
 * invoices it holds for. Loaded only where a reminder is refused.
 *
 * The lists of the overdue run are read here and not changed: who is
 * reminded stays with includes/erp/notify.php.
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
 * The reasons that hold for an account's overdue invoices, one for each
 * invoice, those with the same one together. Pure.
 *
 * Money that covers an invoice comes first: it may be the very payment its
 * order was paid with, and recording that again would count it twice. A paid
 * order comes before a day the invoice is put off to, as no reminder would go
 * after that day either; so does a cancelled one.
 *
 * @param array[] $rows   erp_overdue_notify_candidates() rows of the account,
 *                        and its paid counter sales
 * @param array[] $orders erp_overdue_orders() of them
 * @param int     $now
 * @return array[] kind (none, covered, paid, cancelled, later) and rows
 */
function ws_reminder_reasons($rows, $orders, $now)
{
    $unpaid = array_map('erp_overdue_row_key', erp_overdue_unpaid_documents($rows, $orders));
    $cancelled = erp_overdue_cancelled_documents($rows, $orders);
    $reasons = array('covered' => array(), 'paid' => array(), 'cancelled' => array(), 'later' => array());

    foreach ($rows as $row) {
        if (isset($row['money_left']) && ((int) $row['money_left'] <= 0)) {
            $reasons['covered'][erp_fx_money_currency($row)][] = $row;
        } elseif (!in_array(erp_overdue_row_key($row), $unpaid, true)) {
            $reasons['paid'][0][] = $row;
        } elseif (isset($cancelled[erp_overdue_row_key($row)])) {
            $reasons['cancelled'][0][] = $row;
        } elseif ((int) ($row['snoozed_until'] ?? 0) > $now) {
            $reasons['later'][date('Y-m-d', (int) $row['snoozed_until'])][] = $row;
        }
    }

    ksort($reasons['later']);
    $out = array();

    foreach ($reasons as $kind => $groups) {
        foreach ($groups as $group) {
            $out[] = array('kind' => $kind, 'rows' => $group);
        }
    }

    return $out ?: array(array('kind' => 'none', 'rows' => array()));
}

/**
 * A reason in a sentence, with its invoices, day and amounts.
 *
 * @param array $reason of ws_reminder_reasons()
 * @param array $orders order id => number, of the orders that may be named
 * @return string
 */
function ws_reminder_reason_text($reason, $orders)
{
    $numbers = array();

    foreach (array_slice($reason['rows'], 0, 5) as $row) {
        $number = ((string) $row['full_number'] !== '') ? (string) $row['full_number'] : '#' . (int) $row['id'];
        $order = in_array($reason['kind'], array('paid', 'cancelled'), true) ? (string) ($orders[(int) $row['order_id']] ?? '') : '';
        $number = (erp_overdue_row_key($row) < 0) ? lang(array('string' => '{var:1} (opening balance)', 'vars' => $number)) : $number;
        $numbers[] = ($order !== '') ? lang(array('string' => '{var:1} (order {var:2})', 'vars' => array($number, $order))) : $number;
    }

    if (count($reason['rows']) > 5) {
        $numbers[] = '+' . (count($reason['rows']) - 5);
    }

    $numbers = implode(', ', $numbers);

    if ($reason['kind'] === 'paid') {
        return lang(array('string' => 'Invoice {var:1}: its order is already paid, but the payment is not recorded on the invoice. Record the payment on the invoice.', 'vars' => $numbers));
    }

    if ($reason['kind'] === 'cancelled') {
        return lang(array('string' => 'Invoice {var:1}: its order was cancelled, so the customer is not reminded of it. Cancel or return the invoice.', 'vars' => $numbers));
    }

    if ($reason['kind'] === 'later') {
        return lang(array('string' => 'Invoice {var:1}: the reminder is put off until {var:2}.', 'vars' => array($numbers, prepare_form_data_for_output(date('Y-m-d', (int) $reason['rows'][0]['snoozed_until']), 'date'))));
    }

    if ($reason['kind'] !== 'covered') {
        return lang('This account has no overdue sales invoice.');
    }

    $first = $reason['rows'][0];
    $currency = erp_fx_money_currency($first);
    $held = ws_erp_money_out((int) $first['money_held'], $currency);
    $own = ws_erp_money_out((int) $first['own_debt'], $currency);

    if (!array_filter(array_column($reason['rows'], 'covered_by'))) {
        return lang(array('string' => 'Invoice {var:1}: covered by the unallocated money on the account ({var:2}).', 'vars' => array($numbers, $held)));
    }

    return (array_sum(array_column($reason['rows'], 'money_used')) > 0)
        ? lang(array('string' => 'Invoice {var:1}: covered by the unallocated money on the account ({var:2}) and by what you owe it ({var:3}).', 'vars' => array($numbers, $held, $own)))
        : lang(array('string' => 'Invoice {var:1}: covered by what you owe this account ({var:2}).', 'vars' => array($numbers, $own)));
}

/**
 * Why an account no reminder goes to gets none.
 *
 * @param int     $account_id
 * @param array[] $candidates   erp_overdue_notify_candidates() of the account
 * @param int     $now
 * @param bool    $names_orders whether the reader may see orders
 * @return array why, and kind: the same in general words, which many accounts
 *               share
 */
function ws_reminder_reasons_read($account_id, $candidates, $now, $names_orders)
{
    $rows = array_merge(...array_values($candidates));
    $ids = array_map('erp_overdue_row_key', $rows);
    $aged = array();

    // Overdue and in no list of the run: a counter sale its order says is paid.
    foreach (erp_aging_invoices('sales', date('Y-m-d', $now), array('account_id' => (int) $account_id)) as $row) {
        if (((int) $row['days'] > 0) && !in_array(erp_overdue_row_key($row), $ids, true)) {
            $aged[] = $row;
        }
    }

    $rows = array_merge($rows, $aged);
    $orders = erp_overdue_orders($rows);
    $reasons = ws_reminder_reasons($rows, $orders, $now);
    $kinds = array_column($reasons, 'kind');
    $numbers = ($names_orders && array_intersect(array('paid', 'cancelled'), $kinds) && $orders)
        ? array_column((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', array_map('intval', array_column($orders, 'id'))) . ")"), 'order_number', 'id') : array();
    $general = array(
        'none'    => lang('This account has no overdue sales invoice.'),
        'covered' => lang('Money on the account or what you owe it covers what is overdue.'),
        'paid'    => lang('What is overdue belongs to an order already paid, and the payment is not recorded on the invoice.'),
        'cancelled' => lang('What is overdue belongs to a cancelled order, and its invoice is still open.'),
        'later'   => lang('The reminder is put off to a later day.'),
    );

    return array(
        'why'  => implode(' ', array_map(function ($reason) use ($numbers) {
            return ws_reminder_reason_text($reason, $numbers);
        }, $reasons)),
        'kind' => implode(' ', array_intersect_key($general, array_flip($kinds))),
    );
}
