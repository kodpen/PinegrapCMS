<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one receipt or payment: what it closed, what is left of it, and the
 * way to take it back.
 *
 * A receipt is two movements, one on the till and one on the account, and
 * the allocations that say which invoices it paid. This screen shows all of
 * that in one place and offers the three corrections a wrong entry needs:
 * remove an allocation, allocate what is still unallocated, and cancel the
 * receipt outright. Cancelling reverses, it never deletes; the reversal is
 * shown here afterwards, and a cancelled receipt takes no further action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'cash')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_paper_screen.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
$liveform = new liveform('erp_receipt');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php';

$cash_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$receipt = ($cash_id > 0) ? erp_receipt($cash_id) : null;

if ($receipt === null) {
    output_error(lang('The receipt could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Cash and Bank') . '</a>');
    exit();
}

// The till's Cash Book this receipt was opened from: the period it was read
// for stays in its address, on the way back and over a correction made here.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$send_to_field = ($send_to !== '') ? '<input type="hidden" name="send_to" value="' . h($send_to) . '" />' : '';
$till_url = pg_send_to_list_url(PATH . SOFTWARE_DIRECTORY . '/edit_erp_till.php');
if ($send_to === '' || $till_url !== $send_to) {
    $till_url = PATH . SOFTWARE_DIRECTORY . '/edit_erp_till.php?id=' . (int) $receipt['cash_account_id'];
}

$self_url = PATH . SOFTWARE_DIRECTORY . '/erp_receipt.php?id=' . $cash_id . $send_to_query;
$ledger_id = (int) $receipt['ledger_id'];
$is_collection = ((string) $receipt['doc_type'] === 'collection');
$is_cancelled = ((int) $receipt['reversal_id'] > 0);

// The read-only accountant reads the receipt; it is offered no correction.
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

if ($_POST) {

    validate_token_field();

    // Every field of the forms but the amounts to allocate is one value. One
    // posted as an array counts as not given: (int) read an array allocation
    // as allocation 1 and took that one off, (string) wrote "Array" into
    // the reason.
    pg_request_single_values(array('erp_action', 'reason', 'settlement_id', 'invoice_id', 'over_allocated'));

    $action = (string) ($_POST['erp_action'] ?? '');

    if ($action === 'mail') {
        erp_receipt_mail_posted($receipt, $user);
        go($self_url . '#erp-mail');
    }

    if ($action === 'cancel') {
        // A second cancel (two tabs, a resent form) is refused in the
        // direction's own words: the shared refusal calls a payment a receipt.
        if ($is_cancelled) {
            $liveform->mark_error('_error', $is_collection ? lang('That receipt has already been cancelled.') : lang('That payment has already been cancelled.'));
            go($self_url);
        }

        // The orders the cancellation may put back to waiting, read while the
        // allocations still stand.
        $orders_to_wait = erp_txn_orders_to_wait($ledger_id);

        $result = erp_receipt_cancel($cash_id, (string) ($_POST['reason'] ?? ''), (int) $user['id']);

        if ($result['success']) {
            log_activity(lang(array('string' => $is_collection ? 'erp receipt (#{var:1}) was cancelled' : 'erp payment (#{var:1}) was cancelled', 'vars' => $cash_id)), $_SESSION['sessionusername']);
            $reopened = count((array) ($result['reopened'] ?? array()));
            $liveform->add_notice(($reopened > 0)
                ? lang(array('string' => $is_collection ? 'The receipt has been cancelled and {var:1} invoice(s) reopened.' : 'The payment has been cancelled and {var:1} invoice(s) reopened.', 'vars' => $reopened))
                : ($is_collection ? lang('The receipt has been cancelled.') : lang('The payment has been cancelled.')));

            $orders_text = erp_orders_waiting_text(erp_orders_put_back($orders_to_wait), true);
            if ($orders_text !== '') {
                $liveform->add_notice($orders_text);
            }
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go($self_url);
    }

    if ($action === 'unsettle') {
        $settlement_id = (int) ($_POST['settlement_id'] ?? 0);
        $orders_to_wait = erp_orders_to_wait_of(erp_txn_orders_to_wait($ledger_id), $settlement_id);

        $result = erp_settlement_remove($settlement_id, (int) $user['id'], array('account_txn_id' => $ledger_id));

        if ($result['success']) {
            erp_event_receipt_allocated($cash_id);
            log_activity(lang(array('string' => $is_collection ? 'erp allocation was removed from receipt (#{var:1})' : 'erp allocation was removed from payment (#{var:1})', 'vars' => $cash_id)), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The allocation has been removed.'));

            $orders_text = erp_orders_waiting_text(erp_orders_put_back($orders_to_wait), true);
            if ($orders_text !== '') {
                $liveform->add_notice($orders_text);
            }
        } else {
            // Escaped as the cancel's and the allocation's refusals are: a
            // failed write returns the database's error text.
            $liveform->mark_error('_error', h($result['error']));
        }

        go($self_url);
    }

    // What a return left on an invoice, taken off this receipt's allocation;
    // the amount the question named comes with the press.
    if ($action === 'free') {
        if (!erp_can_record_receipt()) {
            $liveform->mark_error('_error', lang('Access denied'));
            go($self_url);
        }

        $result = ($ledger_id > 0)
            ? erp_over_allocated_free((int) ($_POST['invoice_id'] ?? 0), (int) ($_POST['over_allocated'] ?? 0), (int) $user['id'], $ledger_id)
            : array('success' => false, 'error' => lang('The receipt could not be found.'));

        if ($result['success']) {
            $liveform->add_notice(h(erp_over_allocated_done($result, (string) $receipt['currency'])));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go($self_url);
    }

    // The mark of a deposit put on or taken off a movement no document used.
    if (($action === 'deposit_mark') || ($action === 'deposit_unmark')) {
        $result = erp_can_record_receipt() ? erp_held_deposit_mark($cash_id, $action === 'deposit_mark', (int) $user['id']) : array('success' => false, 'error' => lang('Access denied'));

        if ($result['success']) {
            $liveform->add_notice(($action === 'deposit_mark') ? lang('The money is held as a deposit to be given back.') : lang('The money is no longer held as a deposit.'));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go($self_url);
    }

    if ($action === 'deposit_back') {
        pg_form_saved_once_open('erp_receipt');
        pg_request_single_values(array('back_amount', 'back_till', 'back_date', 'back_method', 'back_description'));

        $currency = strtoupper(trim((string) $receipt['currency']));
        $amount_text = (string) ($_POST['back_amount'] ?? '');
        $day_text = trim((string) ($_POST['back_date'] ?? ''));
        $error = erp_can_record_receipt() ? pg_money_thousandth_refusal(lang('Amount'), $amount_text, $currency) : lang('Access denied');

        if (($error === '') && ($day_text !== '') && (validate_date($day_text) == false)) {
            $error = lang('Please enter a valid date.');
        }

        if ($error === '') {
            $error = erp_amount_too_large_refusal(erp_kurus($amount_text, $currency));
        }

        if ($error === '') {
            $result = erp_held_deposit_give_back($cash_id, array(
                'amount' => erp_kurus($amount_text, $currency),
                'cash_account_id' => (int) ($_POST['back_till'] ?? 0),
                'doc_date' => ($day_text !== '') ? prepare_form_data_for_input($day_text, 'date') : date('Y-m-d'),
                'payment_method' => (string) ($_POST['back_method'] ?? ''),
                'description' => (string) ($_POST['back_description'] ?? ''),
                'created_by' => (int) $user['id'],
            ));
            $error = (string) $result['error'];
        }

        if ($error !== '') {
            $liveform->mark_error('_error', h($error));
        } else {
            $liveform->add_notice(lang(array('string' => 'Given back: {var:1}.', 'vars' => h(erp_money_out_currency(erp_kurus($amount_text, $currency), $currency)))));
            pg_form_saved_once_remember('erp_receipt', $self_url, 'erp_receipt');
        }

        go($self_url);
    }

    if (($action === 'allocate') || ($action === 'deposit_set')) {
        $amounts = isset($_POST['allocate']) && is_array($_POST['allocate']) ? $_POST['allocate'] : array();
        $done = 0;
        $errors = array();

        // One invoice at a time, each in its own transaction, so a refused
        // line does not undo the accepted ones and the message names the line.
        // The figure typed is what to allocate on top of what this receipt
        // already holds on that invoice: the pair is unique, so the total is
        // what gets written.
        foreach ($amounts as $invoice_id => $text) {
            // An amount is one figure; one posted as an array
            // (allocate[5][]=x) is nothing allocated to that invoice.
            $amount = is_scalar($text) ? erp_kurus((string) $text, (string) $receipt['currency']) : 0;

            if (is_scalar($text) && (($refusal = pg_money_thousandth_refusal(lang('Amount'), $text, (string) $receipt['currency'])) !== '')) {
                $errors[] = $refusal;
                continue;
            }

            if ($amount <= 0) {
                continue;
            }

            if ($action === 'deposit_set') {
                // The step adds what the invoice has of the deposit, and writes
                // its own line of the log.
                $result = erp_can_record_receipt()
                    ? erp_held_deposit_set_against($cash_id, (int) $invoice_id, $amount, (int) $user['id'])
                    : array('success' => false, 'error' => lang('Access denied'));
            } elseif ((int) $invoice_id < 0) {
                // A line of the opening balance (erp_opening_lines_open()).
                $held = (int) db_value("SELECT " . pg_erp_settled_sql("e.account_txn_id = '" . $ledger_id . "' AND e.opening_txn_id = '" . -(int) $invoice_id . "'"));

                $result = erp_opening_line_allocate(array(
                    'opening_txn_id' => -(int) $invoice_id,
                    'account_txn_id' => $ledger_id,
                    'amount' => $amount + $held,
                    'created_by' => (int) $user['id'],
                ));
            } else {
                $held = (int) db_value("SELECT " . pg_erp_settled_sql("e.account_txn_id = '" . $ledger_id . "' AND e.invoice_id = '" . (int) $invoice_id . "'"));

                $result = erp_settlement_allocate(array(
                    'invoice_id' => (int) $invoice_id,
                    'account_txn_id' => $ledger_id,
                    'amount' => $amount + $held,
                    'created_by' => (int) $user['id'],
                ));
            }

            if ($result['success']) {
                $done++;
            } else {
                $number = ((int) $invoice_id < 0)
                    ? erp_opening_line_number(-(int) $invoice_id, (int) $receipt['account_id'])
                    : (string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");
                $errors[] = (($number !== '') ? ($number . ': ') : '') . $result['error'];
            }
        }

        if ($done > 0) {
            erp_event_receipt_allocated($cash_id);
        }

        if (($done > 0) && ($action === 'deposit_set')) {
            $liveform->add_notice(lang('The deposit was set against the document.'));
        } elseif ($done > 0) {
            log_activity(lang(array('string' => $is_collection ? 'erp receipt (#{var:1}) was allocated to {var:2} invoice(s)' : 'erp payment (#{var:1}) was allocated to {var:2} invoice(s)', 'vars' => array($cash_id, $done))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang(array('string' => '{var:1} allocation(s) saved.', 'vars' => $done)));
        } elseif (empty($errors)) {
            $liveform->mark_error('_error', lang('Nothing was allocated.'));
        }

        foreach ($errors as $error) {
            $liveform->mark_error('_error', h($error));
        }

        go($self_url);
    }

    go($self_url);
}

// ------------------------------------------------------------------ render

$currency = strtoupper(trim((string) $receipt['currency']));
$is_foreign = ($currency !== erp_base_currency());

$money = function ($kurus, $show_sign = true) use ($currency) {
    return h(erp_money_out_currency((int) $kurus, $currency, $show_sign));
};

$settlements = erp_txn_settlements($ledger_id);
$unallocated = erp_txn_unallocated($ledger_id);
$deposit = erp_held_deposit_state($receipt);
$cash_rounding = (int) (pg_cash_rounding_of(array($cash_id))[$cash_id]['amount'] ?? 0);
$reversal = $is_cancelled ? db_item("SELECT * FROM erp_cash_transactions WHERE id = '" . (int) $receipt['reversal_id'] . "' LIMIT 1") : null;

// A cheque's or note's movement is not cancelled here, and once the cheque
// bounced it takes no allocation either: the movement that took it in and
// the one that sent it back cancel each other out.
$receipt_cheque = (!$is_cancelled && function_exists('erp_cheque_for_cash')) ? erp_cheque_for_cash($cash_id) : null;
$cheque_allocation_refusal = function_exists('erp_cheque_allocation_refusal') ? erp_cheque_allocation_refusal($receipt_cheque) : '';
$no_allocation = $is_cancelled || ($cheque_allocation_refusal !== '');

$method_labels = array(
    'cash' => lang('Cash'),
    'transfer' => lang('Bank transfer'),
    'card' => lang('Card'),
    'cheque' => lang('Cheque'),
    'other' => lang('Other'),
);

$title = $is_collection ? lang('Receipt') : lang('Payment');
$receipt_name = $title . ' ' . erp_receipt_name($receipt);

// A deposit to be given back: what is still held, and what went back.
$output_deposit_facts = '';

if ($deposit['mark'] === 1) {
    $deposit_back = array();

    foreach ($deposit['given'] as $given) {
        $deposit_back[] = erp_receipt_link_html((int) $given['id'], '#' . (int) $given['id'], 'pg-link-body-emphasis') . ' ' . $money((int) $given['amount']);
    }

    $output_deposit_facts = '<dt>' . lang('Held deposit') . '</dt>
                        <dd>' . ($no_allocation ? lang('Nothing is held.') : lang(array('string' => 'To be given back: {var:1}', 'vars' => $money($deposit['left'])))) . '</dd>
                        ' . ($deposit_back ? '<dt>' . lang('Given back') . '</dt>
                        <dd>' . implode('<br>', $deposit_back) . '</dd>' : '');
} elseif ($deposit['gives_back'] > 0) {
    $output_deposit_facts = '<dt>' . lang('Held deposit') . '</dt>
                        <dd>' . lang(array('string' => 'Gives back the deposit of {var:1}', 'vars' => erp_receipt_link_html($deposit['gives_back'], '#' . $deposit['gives_back'], 'pg-link-body-emphasis'))) . '</dd>';
}

// The mark, while it can still be changed: an old receipt was a deposit, or
// this one was marked by mistake.
$output_deposit_mark = '';

if (erp_can_record_receipt() && !$no_allocation && ($deposit['mark'] !== 2) && (erp_held_deposit_mark_refusal($receipt, $deposit['mark'] === 0) === '')) {
    $output_deposit_mark = '
                    <form method="post" action="erp_receipt.php" class="mt-5">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $cash_id . '" />
                        ' . $send_to_field . '
                        <input type="hidden" name="erp_action" value="' . (($deposit['mark'] === 0) ? 'deposit_mark' : 'deposit_unmark') . '" />
                        <button type="submit" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h(($deposit['mark'] === 0)
                            ? lang('Hold this money as a deposit to be given back? It then pays no invoice, and reminders and late fees count the debt whole.')
                            : lang('Stop holding this money as a deposit? It then counts as money on the account that can pay an invoice.')) . '">' . (($deposit['mark'] === 0) ? lang('Hold as a deposit') : lang('Not a deposit')) . '</button>
                    </form>';
}

// The receipt itself.
$output_header = '
            <div class="card my-7">
                <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <h2 class="pg-title-status mb-0">' . h($receipt_name) . '</h2>
                    ' . ($is_cancelled
                        ? '<span class="badge theme-secondary"><i class="bi bi-x-circle me-1"></i>' . lang('Cancelled') . '</span>'
                        : '<span class="badge ' . ($is_collection ? 'theme-success' : 'theme-danger') . '">' . ($is_collection ? lang('Money in') : lang('Money out')) . '</span>') . '
                </div>
                <div class="card-body pt-0">
                    <div class="mb-5">
                        <div class="pg-figure-label">' . lang('Amount') . '</div>
                        <div class="pg-figure-value ' . ($is_cancelled ? 'text-decoration-line-through fg-secondary' : '') . '">' . $money((int) $receipt['amount']) . '</div>
                        ' . ($is_foreign ? '<div class="pg-figure-note">' . h(erp_money_out((int) $receipt['amount_base'])) . ' &middot; ' . h(erp_fx_rate_text($receipt['exchange_rate'])) . '</div>' : '') . '
                    </div>
                    <dl class="pg-kv">
                        <dt>' . lang('Date') . '</dt>
                        <dd>' . h(prepare_form_data_for_output($receipt['doc_date'], 'date')) . '</dd>
                        <dt>' . lang('Account') . '</dt>
                        <dd><a href="edit_erp_account.php?id=' . (int) $receipt['account_id'] . '" class="pg-link-body-emphasis">' . h($receipt['account_title']) . '</a></dd>
                        <dt>' . lang('Till or Bank Account') . '</dt>
                        <dd><a href="' . h($till_url) . '" class="pg-link-body-emphasis">' . h($receipt['cash_account_name']) . '</a></dd>
                        <dt>' . lang('Payment Method') . '</dt>
                        <dd>' . h(isset($method_labels[$receipt['payment_method']]) ? $method_labels[$receipt['payment_method']] : (string) $receipt['payment_method']) . '</dd>
                        ' . (($cash_rounding !== 0) ? '<dt>' . lang('Cash rounding') . '</dt>
                        <dd>' . lang(array('string' => '{var:1}; it stands for {var:2}', 'vars' => array($money($cash_rounding), $money((int) $receipt['amount'] + $cash_rounding)))) . '</dd>' : '') . '
                        <dt>' . lang('Description') . '</dt>
                        <dd>' . h($receipt['description']) . '</dd>
                        ' . $output_deposit_facts . '
                    </dl>' . $output_deposit_mark . '
                    ' . (is_array($reversal) ? '
                    <div class="alert theme-secondary mt-5 mb-0"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i>' . h(lang(array('string' => 'Cancelled on {var:1}', 'vars' => prepare_form_data_for_output($reversal['doc_date'], 'date', false)))) . ' &middot; ' . h($reversal['description']) . '</div>' : '') . '
                </div>
            </div>';

// The orders that wait for their payment again when an allocation goes, named
// in the questions below.
$orders_to_wait = (!$readonly && !$is_cancelled) ? erp_txn_orders_to_wait($ledger_id) : array();

// The allocations, and what is left over. One of the closed period keeps its
// row as it was filed, with what changed since under it.
$output_allocation_rows = '';
$settlement_changes = erp_settlement_changes("e.account_txn_id = '" . (int) $ledger_id . "'");

foreach (erp_txn_settlements($ledger_id, true) as $settlement) {
    $invoice_id = (int) $settlement['invoice_id'];

    $output_remove = '';
    if (!$readonly && !$is_cancelled && ((int) $settlement['amount'] !== 0) && ((string) $settlement['invoice_status'] !== 'cancelled')) {
        $remove_orders = trim(h(erp_settlement_closed_note((string) $settlement['doc_date'])) . ' '
            . erp_orders_waiting_text(erp_orders_to_wait_of($orders_to_wait, (int) $settlement['id']), false));
        $output_remove = '<form method="post" action="erp_receipt.php" class="d-inline">
                                        ' . get_token_field() . '
                                        <input type="hidden" name="id" value="' . $cash_id . '" />
                                        ' . $send_to_field . '
                                        <input type="hidden" name="erp_action" value="unsettle" />
                                        <input type="hidden" name="settlement_id" value="' . (int) $settlement['id'] . '" />
                                        <button type="submit" class="pg-button pg-button-danger pg-button-sm" title="' . lang('Remove allocation') . '" data-confirm-content="' . h(lang('Remove this allocation? The money stays on the account; the invoice will ask for it again.')) . (($remove_orders !== '') ? ' ' . $remove_orders : '') . '"><i class="bi bi-x-circle" aria-hidden="true"></i>' . lang('Remove') . '</button>
                                    </form>';
    }

    $output_allocation_rows .= '
                                <tr>
                                    <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $settlement['doc_date'])) . '">' . h(prepare_form_data_for_output($settlement['doc_date'], 'date')) . '</td>
                                    <td>' . (((int) $settlement['opening_txn_id'] > 0)
                                        ? h($settlement['full_number']) . '<div class="pg-text-meta">' . lang('Opening balance') . '</div>'
                                        : '<a href="edit_erp_invoice.php?id=' . $invoice_id . '" class="pg-link-body-emphasis">' . h($settlement['full_number']) . '</a>')
                                        . erp_settlement_changes_html($settlement_changes[(int) $settlement['id']] ?? array(), $money) . '</td>
                                    <td>' . h(erp_invoice_status_label((string) $settlement['invoice_status'])) . '</td>
                                    <td class="text-end" data-sort="' . (int) $settlement['amount'] . '">' . $money((int) $settlement['amount'])
                                        . ($is_foreign ? ' <span class="fg-secondary small">' . h(erp_money_out((int) $settlement['amount_base'])) . '</span>' : '') . '</td>
                                    <td class="text-end text-nowrap">' . $output_remove . '</td>
                                </tr>';
}

if ($output_allocation_rows === '') {
    $output_allocation_rows = pg_table_empty_row(5, $is_collection ? lang('This receipt has not been allocated to any invoice.') : lang('This payment has not been allocated to any invoice.'));
}

// What a return left on one of the invoices, more than it asks for.
$output_over = '';

foreach ($no_allocation ? array() : (erp_over_allocated_receipts(array($ledger_id))[$ledger_id] ?? array()) as $over_invoice_id => $over) {
    $output_over .= erp_over_allocated_html($over['own'], $over['invoice'],
        '<div class="mt-3"><a href="edit_erp_invoice.php?id=' . (int) $over_invoice_id . '" class="pg-link-body-emphasis">' . h($over['invoice']['full_number']) . '</a></div>',
        erp_can_record_receipt() ? '<form method="post" action="erp_receipt.php" class="mt-3">
                                ' . get_token_field() . '
                                <input type="hidden" name="id" value="' . $cash_id . '" />
                                ' . $send_to_field . '
                                <input type="hidden" name="erp_action" value="free" />
                                <input type="hidden" name="invoice_id" value="' . (int) $over_invoice_id . '" />' : '');
}

$output_allocations = '
            <div class="card my-7">
                <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <h2 class="pg-title-section mb-0">' . lang('Allocations') . '</h2>
                    <span class="small fw-normal fg-secondary">' . (($deposit['mark'] === 1) ? lang('Deposit held') : lang('Unallocated')) . ': <span class="fw-bold ' . (($unallocated > 0 && !$no_allocation) ? 'fg-warning' : '') . '" id="unallocated_amount">' . $money($no_allocation ? 0 : $unallocated) . '</span></span>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0" id="allocations_table" data-pg-sort>
                            <thead>
                                <tr>
                                    <th>' . lang('Date') . '</th>
                                    <th>' . lang('Invoice') . '</th>
                                    <th>' . lang('Status') . '</th>
                                    <th class="text-end">' . lang('Amount') . '</th>
                                    <th class="text-end" data-pg-sort="none">' . lang(array('string' => 'Action')) . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $output_allocation_rows . '
                            </tbody>
                        </table>
                    </div>' . $output_over . '
                </div>
            </div>';

// Allocating what is left: the account's open invoices in this currency, the
// oldest first, with a proposal already typed in. A deposit is set against
// one by hand, so nothing is proposed for it.
$output_allocate = '';
$output_deposit = '';
$is_deposit = ($deposit['mark'] === 1);

if (!$readonly && !$no_allocation && $is_deposit && ($deposit['left'] > 0)) {
    $back_cheque_refusal = erp_held_deposit_give_back_refusal($receipt, $deposit['left'], date('Y-m-d'));
    $back_tills = '';

    // Only the tills the save takes the deposit's currency from.
    $back_allowed = erp_fx_currency_allowed($currency);

    foreach (erp_receipt_tills_offered((array) db_items("SELECT id, name, currency FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC"),
        $currency, erp_base_currency(), erp_fx_enabled(), $back_allowed) as $till) {
        $back_tills .= '<option value="' . (int) $till['id'] . '"' . (((int) $till['id'] === (int) $receipt['cash_account_id']) ? ' selected' : '') . '>' . h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), erp_fx_enabled())) . '</option>';
    }

    $back_no_till = ($back_tills !== '') ? '' : erp_receipt_no_till_hint($currency, erp_fx_enabled(), $back_allowed,
        ((int) $user['role'] < 3) ? pg_settings_link('accounting', 'pgset-erp-currency') : '');

    $back_methods = '';

    foreach ($method_labels as $method => $label) {
        $back_methods .= '<option value="' . h($method) . '"' . (($method === (string) $receipt['payment_method']) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $back_title = $is_collection ? lang('Give back the deposit') : lang('Record the deposit given back');
    $output_deposit = '
            <div class="card my-7" id="erp_deposit">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Deposit, to be given back') . '</h2>
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-5">
                    <div class="flex-grow-1 min-w-0" style="flex-basis:18rem">
                        <div class="pg-figure-value">' . $money($deposit['left']) . '</div>
                        <div class="fg-secondary">' . h(($back_cheque_refusal !== '') ? $back_cheque_refusal : ($is_collection
                            ? lang('It covers no invoice. Give it back, or set it against a document below.')
                            : lang('It covers no invoice. Record it when it comes back, or set it against a document below.'))) . '</div>
                    </div>
                    ' . (($back_cheque_refusal === '') ? '<button type="button" class="pg-button pg-button-fill" data-bs-toggle="dialog" data-bs-target="#deposit_back_modal"><i class="bi bi-arrow-return-left" aria-hidden="true"></i>' . ($is_collection ? lang('Give back') : lang('Record it given back')) . '</button>' : '') . '
                </div>
            </div>' . (($back_cheque_refusal !== '') ? '' : '
            <dialog class="dialog" id="deposit_back_modal" aria-labelledby="deposit_back_modal_label" data-pg-question>
                    <form class="d-contents" method="post" action="erp_receipt.php">
                        ' . get_token_field() . pg_form_saved_once_field() . '
                        <input type="hidden" name="id" value="' . $cash_id . '" />
                        ' . $send_to_field . '
                        <input type="hidden" name="erp_action" value="deposit_back" />
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="deposit_back_modal_label">' . $back_title . '</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                            </div>
                            <div class="dialog-body d-flex flex-column gap-5">
                                <div>
                                    <label for="back_amount" class="form-label">' . lang('Amount') . '</label>
                                    <label class="form-control form-adorn form-adorn-end">
                                        <span class="form-adorn-text" aria-hidden="true">' . h($currency) . '</span>
                                        <input type="text" name="back_amount" id="back_amount" class="form-ghost text-end" inputmode="decimal" autocomplete="off" maxlength="' . erp_amount_box_width() . '" required value="' . h(erp_money_input($deposit['left'], $currency)) . '" />
                                    </label>
                                </div>
                                <div>
                                    ' . (($back_no_till !== '')
                                        ? '<div class="form-label">' . ($is_collection ? lang('Paid from') : lang('Till it goes into')) . '</div>' . $back_no_till
                                        : '<label for="back_till" class="form-label">' . ($is_collection ? lang('Paid from') : lang('Till it goes into')) . '</label>
                                    <select name="back_till" id="back_till" class="form-control" required>' . $back_tills . '</select>') . '
                                </div>
                                <div>
                                    <label for="back_date" class="form-label">' . lang('Date') . '</label>
                                    <input type="text" name="back_date" id="back_date" data-pg-date class="form-control" maxlength="10" autocomplete="off" value="' . h(prepare_form_data_for_output(date('Y-m-d'), 'date', false)) . '" />
                                    ' . get_date_picker_format() . pg_fields_script() . '
                                </div>
                                <div>
                                    <label for="back_method" class="form-label">' . lang('Payment Method') . '</label>
                                    <select name="back_method" id="back_method" class="form-control">' . $back_methods . '</select>
                                </div>
                                <div>
                                    <label for="back_description" class="form-label">' . lang('Description') . '</label>
                                    <input type="text" name="back_description" id="back_description" class="form-control" maxlength="255" autocomplete="off" aria-describedby="back_description_help" />
                                    <div class="form-text" id="back_description_help">' . lang('The customer or supplier reads this on their statement.') . '</div>
                                </div>
                            </div>
                            <div class="dialog-footer">
                                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                                <button type="submit" class="pg-button pg-button-fill"' . (($back_no_till !== '') ? ' disabled aria-describedby="erp_receipt_no_till"' : '') . '><span class="pg-btn-label">' . ($is_collection ? lang('Give back') : lang('Record it given back')) . '</span></button>
                            </div>
                    </form>
            </dialog>');
}

if (!$readonly && !$no_allocation && ($unallocated > 0)) {
    // The lines of the opening balance came before every invoice. A deposit is
    // set against an invoice alone.
    $account_invoices = erp_open_invoices((int) $receipt['account_id'], 201, $is_collection ? 'sales' : 'purchase', erp_fx_money_currency($receipt));
    $more_invoices = (count($account_invoices) > 200);
    $open_invoices = array_merge(
        $is_deposit ? array() : erp_opening_lines_open((int) $receipt['account_id'], $is_collection ? 'sales' : 'purchase'),
        array_slice($account_invoices, 0, 200)
    );
    $suggestion = $is_deposit ? array() : erp_settlement_suggest($ledger_id, $open_invoices);

    $output_open_rows = '';
    foreach ($open_invoices as $invoice) {
        if (erp_fx_money_currency($invoice) !== erp_fx_money_currency($receipt)) {
            continue;
        }

        $invoice_id = (int) $invoice['id'];
        $proposed = isset($suggestion[$invoice_id]) ? (int) $suggestion[$invoice_id] : 0;

        $output_open_rows .= '
                                <tr>
                                    <td>' . (($invoice_id < 0)
                                        ? h($invoice['full_number']) . '<div class="pg-text-meta">' . lang('Opening balance') . '</div>'
                                        : '<a href="edit_erp_invoice.php?id=' . $invoice_id . '" class="pg-link-body-emphasis">' . h($invoice['full_number']) . '</a>') . '</td>
                                    <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $invoice['issue_date'])) . '">' . h(prepare_form_data_for_output($invoice['issue_date'], 'date')) . '</td>
                                    <td class="text-end" data-sort="' . (int) $invoice['open_amount'] . '">' . $money((int) $invoice['open_amount']) . '</td>
                                    <td class="text-end" style="width:12rem; min-width:7rem">
                                        <input type="text" name="allocate[' . $invoice_id . ']" id="allocate_' . $invoice_id . '" aria-label="' . h(lang(array('string' => 'Allocate to {var:1}', 'vars' => $invoice['full_number']))) . '" class="form-control form-control-sm text-end" inputmode="decimal" autocomplete="off" value="' . (($proposed > 0) ? h(erp_money_input($proposed, (string) $receipt['currency'])) : '') . '" />
                                    </td>
                                </tr>';
    }

    if ($output_open_rows !== '') {
        $output_allocate = '
                <div class="card my-7">
                    <form name="allocate_form" action="erp_receipt.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . $cash_id . '" />
                    ' . $send_to_field . '
                    <input type="hidden" name="erp_action" value="' . ($is_deposit ? 'deposit_set' : 'allocate') . '" />
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . ($is_deposit ? lang('Set against a document') : lang('Allocate to open invoices')) . '
                    </h2>
                    <div class="card-body">
                        <div class="form-text mb-3">' . ($is_deposit
                            ? lang('For damage or a last rent: type how much of the deposit pays which invoice. It counts from today; on an invoice that has, or had, a part of this deposit it can count from that part\'s day. The rest stays held.')
                            : lang('The amounts are suggested oldest first; change them before saving. Nothing is written until you save.'))
                            . ($more_invoices ? ' ' . h(lang(array('string' => 'The oldest {var:1} open invoices are listed; a newer one comes here once these are closed.', 'vars' => array(200)))) : '') . '</div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0" id="open_invoices_table" data-pg-sort>
                                <thead>
                                    <tr>
                                        <th>' . lang('Invoice') . '</th>
                                        <th>' . lang('Date') . '</th>
                                        <th class="text-end">' . lang('Outstanding') . '</th>
                                        <th class="text-end" data-pg-sort="none">' . lang('Allocate') . '</th>
                                    </tr>
                                </thead>
                                <tbody>' . $output_open_rows . '
                                </tbody>
                            </table>
                        </div>
                        <div class="text-end mt-5">
                            <button type="submit" name="submit_allocate" value="Allocate" class="pg-button pg-button-fill"' . ($is_deposit ? ' data-confirm-content="' . h(lang('Set this part of the deposit against the invoice? It is then no longer held to be given back.')) . '"' : '') . '><i class="bi bi-link-45deg" aria-hidden="true"></i><span class="pg-btn-label">' . ($is_deposit ? lang('Set against') : lang('Save the allocations')) . '</span></button>
                        </div>
                    </div>
                    </form>
                </div>';
    } else {
        $output_allocate = '
            <div class="card my-7">
                <div class="card-body fg-secondary"><i class="bi bi-info-circle me-3"></i>' . lang('There is no open invoice in this currency on the account to allocate the rest to.') . '</div>
            </div>';
    }
} elseif ($cheque_allocation_refusal !== '') {
    // Allocations a bounce made before it took them off itself are named,
    // so the invoices they close can be opened again with Remove above.
    $output_allocate = '
            <div class="card my-7">
                <div class="card-body fg-secondary"><i class="bi bi-info-circle me-3" aria-hidden="true"></i>' . h($cheque_allocation_refusal)
                    . (!empty($settlements) ? ' ' . lang('Remove the allocations above: the invoices they close read as paid by money that never came.') : '') . '</div>
            </div>';
}

// Cancelling: a modal that asks why, so the reversal carries the reason.
// A cheque's or note's movement is not cancelled here: the screen shows
// why and leads to the cheque, whose steps change it.
$output_cancel = '';
// The note of a cheque or of the locked books is read with the allocations,
// not pinned in the save bar.
$output_cheque_note = '';
// A receipt dated inside the locked books cannot be cancelled: the button
// stays visible but disabled, with the reason above it.
$cancel_locked = ($receipt_cheque === null && !$is_cancelled) ? erp_lock_refusal((string) $receipt['doc_date']) : '';

if ($receipt_cheque !== null) {
    $output_cheque_note = '
            <div class="alert theme-info d-flex flex-wrap align-items-center gap-3 my-7">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <span class="flex-grow-1">' . h(erp_cheque_receipt_refusal($receipt_cheque)) . '</span>
                <a class="btn btn-sm btn-outline theme-primary" href="erp_cheque.php?id=' . (int) $receipt_cheque['id'] . '"><i class="bi bi-arrow-right me-1" aria-hidden="true"></i>' . lang('Open the cheque or note') . '</a>
            </div>';
} elseif ($readonly) {
    $output_cancel = '';
} elseif ($cancel_locked !== '') {
    $output_cancel = '
            <nav class="buttons navigation text-center mb-3" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <div class="btn-group flex-wrap justify-content-center">
                        <button type="button" class="btn my-1 btn-outline theme-warning" disabled aria-describedby="erp_receipt_cancel_note"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i>' . ($is_collection ? lang('Cancel the Receipt') : lang('Cancel the Payment')) . '</button>
                    </div>
                </div>
            </nav>';
    // Read with the allocations: in the save bar it covered them on a phone.
    $output_cheque_note = '
            <p class="small fg-secondary my-7" id="erp_receipt_cancel_note">' . h($cancel_locked) . '</p>';
} elseif (!$is_cancelled) {
    $cancel_orders = erp_orders_waiting_text($orders_to_wait, false);
    $output_cancel = '
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <div class="btn-group flex-wrap justify-content-center">
                        <button type="button" class="btn my-1 btn-outline theme-warning" data-bs-toggle="dialog" data-bs-target="#cancel_receipt_modal"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i>' . ($is_collection ? lang('Cancel the Receipt') : lang('Cancel the Payment')) . '</button>
                    </div>
                </div>
            </nav>

            <dialog class="dialog" id="cancel_receipt_modal" aria-labelledby="cancel_receipt_modal_label" data-pg-question>
                    <form class="d-contents" method="post" action="erp_receipt.php">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $cash_id . '" />
                        ' . $send_to_field . '
                        <input type="hidden" name="erp_action" value="cancel" />
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="cancel_receipt_modal_label">' . ($is_collection ? lang('Cancel the Receipt') : lang('Cancel the Payment')) . '</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                            </div>
                            <div class="dialog-body">
                                <p>' . lang('The till and the account get an opposite movement of the same amount, dated today; nothing is deleted. Every invoice this money closed will ask for it again.') . '</p>
                                ' . (($cancel_orders !== '') ? '<p>' . $cancel_orders . '</p>' : '') . '
                                <label for="reason" class="form-label">' . lang('Reason for the cancellation') . '</label>
                                <textarea name="reason" id="reason" class="form-control" rows="3" maxlength="200" aria-describedby="reason_help" required></textarea>
                                <div class="form-text" id="reason_help">' . lang('The reason is for the books and is not shown to the customer or supplier.') . '</div>
                            </div>
                            <div class="dialog-footer">
                                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                                <button type="submit" name="submit_cancel" value="Cancel" class="pg-button pg-button-danger"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Confirm the cancellation') . '</span></button>
                            </div>
                    </form>
            </dialog>';
}

// Where it was talked about in the workspace, and the tasks about it.
$output_workspace_button = '';

if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $output_workspace_button = ws_record_button($user, 'receipt', (int) $cash_id, $receipt_name);
}

// Print and E-mail: the paper the other side holds.
$paper = erp_receipt_paper($cash_id);
$paper_letters = erp_receipt_paper_letters($paper);
$mail_card = erp_receipt_mail_card($paper, $user, $readonly, get_token_field() . '<input type="hidden" name="id" value="' . $cash_id . '" />' . $send_to_field, $paper_letters);
$output_toolbar = erp_receipt_toolbar($paper, $mail_card['can_mail'], $output_workspace_button);

// The record this screen shows, named to the top bar's "Ask the assistant".
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_subject('receipt', $cash_id);

echo
pg_page_shell([
    'title' => $title,
    'extra classes' => 'erp erp_cash pg-measure-edit',
    'icon' => 'erp',
    'heading' => h($receipt_name),
    'heading_description' => lang('The movement, the invoices it closed, and the corrections it allows.'),
    'cancel' => array('enable' => 'true', 'url' => $till_url, 'title' => $receipt['cash_account_name']),
    'breadcrumb' => array(
        array('label' => lang('Cash and Bank'), 'url' => $list_url),
        array('label' => $receipt['cash_account_name'], 'url' => $till_url),
        array('label' => $receipt_name),
    ),
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . erp_pdf_letters_notice($paper_letters, $receipt_name, 'get_erp_receipt_pdf.php?id=' . $cash_id) . '
            ' . $output_toolbar . '
        </div>

        <!-- The work column: what the money closed and what is left to allocate. -->
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . $output_deposit . '
            ' . $output_allocations . '
            ' . $output_allocate . '
            ' . $output_cheque_note . '
            ' . $mail_card['html'] . '
        </div>

        <!--
            What is read: the movement itself. Sticky under the fixed header,
            and after the work column in source order so a phone shows the
            allocations first.
        -->
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">' . $output_header . '
            </div>
        </div>

        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            ' . $output_cancel . '
        </div>
    </div>
</main>' .
output_footer();

$liveform->remove_form();
