<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a buyer who pays by bank transfer sends the money: the shop's bank,
 * its IBAN or account number and the bank's codes from the ERP's accounts, on
 * the payment step, the order page and the order e-mail. Nothing else of the
 * account leaves here: no name, no balance, no id. Without the ERP, or
 * without an account in the order's currency, every function answers as if
 * this file were not there and the payment method keeps its name.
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
 * The first account of the list that can take a transfer in a currency: an
 * active bank account with an IBAN, and where none has one, the first with an
 * account number, so an entry that is no IBAN never takes the place of one. A
 * blank stored currency is the store's (erp_transfer_till_currency()). Pure.
 *
 * @param array  $accounts erp_cash_accounts rows in the accounts' order: kind,
 *                         is_active, currency, bank_name, iban, and
 *                         routing_code and swift_code where there are any
 * @param string $currency the order's currency
 * @param string $base     BASE_CURRENCY_CODE
 * @return array|null 'bank', 'iban' (upper case, no spaces) or 'account' (the
 *                    number as written), 'code' and 'swift'; '' where not filled
 */
function pg_transfer_account_pick(array $accounts, $currency, $base)
{
    // Read here and not with every request: few of them name an account.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');

    $currency = pg_order_currency_code($currency);
    $numbered = null;

    foreach ($accounts as $account) {
        $number = pg_bank_number_kind($account['iban'] ?? '');
        $own = trim((string) ($account['currency'] ?? ''));

        if (((string) ($account['kind'] ?? '') === 'bank') && ((int) ($account['is_active'] ?? 0) === 1)
            && ($currency !== '') && (pg_order_currency_code(($own !== '') ? $own : $base) === $currency)
            && ($number !== '') && (($number === 'iban') || ($numbered === null))) {
            $stored = pg_bank_number_stored($account['iban']);
            $found = array(
                'bank' => trim((string) ($account['bank_name'] ?? '')),
                'iban' => ($number === 'iban') ? $stored : '',
                'account' => ($number === 'iban') ? '' : $stored,
                'code' => trim((string) ($account['routing_code'] ?? '')),
                'swift' => trim((string) ($account['swift_code'] ?? '')),
            );

            if ($number === 'iban') {
                return $found;
            }

            $numbered = $found;
        }
    }

    return $numbered;
}

/**
 * The account a transfer in a currency goes to (pg_transfer_account_pick()),
 * null without the ERP. The accounts are read once a request.
 *
 * @param string $currency
 * @return array|null
 */
function pg_transfer_account($currency)
{
    static $accounts = null;

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('erp_cash_accounts', 'iban')) {
        return null;
    }

    if ($accounts === null) {
        // The order of the Cash and Bank screen (erp_cash.php).
        $accounts = (array) db_items("SELECT kind, is_active, currency, bank_name, iban"
            . (pg_schema_has('erp_cash_accounts', 'routing_code') ? ', routing_code' : '')
            . (pg_schema_has('erp_cash_accounts', 'swift_code') ? ', swift_code' : '') . "
            FROM erp_cash_accounts
            WHERE is_active = 1 AND kind = 'bank' AND iban != ''
            ORDER BY sort_order ASC, name ASC, id ASC");
    }

    return pg_transfer_account_pick($accounts, $currency, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
}

/**
 * An IBAN as it is printed on paper, in groups of four. Pure.
 *
 * @param string $iban
 * @return string
 */
function pg_transfer_iban_groups($iban)
{
    return trim(chunk_split((string) $iban, 4, ' '));
}

/**
 * The days a buyer has to pay, while they last: the setting that cancels
 * unpaid transfer orders, 0 when it is off or the days are over. Pure.
 *
 * @param int $days       the setting, 0 for off
 * @param int $order_date Unix time, 0 for an order not placed yet
 * @param int $now
 * @return int
 */
function pg_transfer_pay_days($days, $order_date, $now)
{
    $days = max(0, (int) $days);

    return (((int) $order_date > 0) && ((int) $now > ((int) $order_date + ($days * 86400)))) ? 0 : $days;
}

/**
 * What the buyer reads, as label and value pairs and closing sentences. Pure
 * but for the language.
 *
 * @param array       $account   pg_transfer_account()
 * @param string      $reference the order number, '' while there is none
 * @param string      $amount    the money still awaited, '' on the payment step
 * @param int         $days      pg_transfer_pay_days()
 * @param string      $country   the store's, which names the bank's local code
 * @return array 'title', 'rows' (name => array(label, value)), 'notes'
 */
function pg_transfer_words(array $account, $reference, $amount, $days, $country = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');

    $rows = array();

    if ($account['bank'] !== '') {
        $rows['bank'] = array(lang('Bank'), $account['bank']);
    }

    if ($account['iban'] !== '') {
        $rows['iban'] = array(lang('IBAN'), pg_transfer_iban_groups($account['iban']));
    } else {
        $rows['account'] = array(lang('Account number'), $account['account']);
    }

    if (($account['code'] ?? '') !== '') {
        $rows['code'] = array(pg_bank_country_rules($country)['code'], $account['code']);
    }

    if (($account['swift'] ?? '') !== '') {
        $rows['swift'] = array(lang('SWIFT code'), $account['swift']);
    }

    if ((string) $reference !== '') {
        $rows['reference'] = array(lang('Payment reference'), (string) $reference);
    }

    if ((string) $amount !== '') {
        $rows['amount'] = array(lang('Amount to pay'), (string) $amount);
    }

    $notes = array();

    if ((string) $reference === '') {
        $notes[] = lang('Your order number is the payment reference. You get it as soon as the order is placed.');
    }

    if ((int) $days > 0) {
        $notes[] = lang(array('string' => 'Please pay within {var:1} day(s) of your order.', 'vars' => array((int) $days)));
    }

    return array('title' => lang('Pay by bank transfer to this account'), 'rows' => $rows, 'notes' => $notes);
}

/**
 * pg_transfer_words() as the box of a page or an e-mail. A page gets a Copy
 * button for the number, shown by its script where the browser lets a page copy.
 *
 * @param array  $words
 * @param string $number what the button copies (pg_transfer_copy_number());
 *                       '' for an e-mail
 * @param string $choice '' for a placed order; 'here' or 'move' on a checkout
 *                       form (pg_transfer_script())
 * @return string HTML
 */
function pg_transfer_html(array $words, $number = '', $choice = '')
{
    $lines = array('<strong>' . h($words['title']) . '</strong>');

    foreach ($words['rows'] as $name => $row) {
        $is_number = ($name === 'iban') || ($name === 'account');
        // An account number or a code of digits alone would have its groups
        // turned round on a page read from right to left.
        $line = h($row[0]) . ': <span translate="no"' . (in_array($name, array('account', 'code', 'swift'), true) ? ' dir="ltr"' : '')
            . ($is_number ? ' style="-webkit-user-select: all; user-select: all' . (($name === 'account') ? '; overflow-wrap: anywhere' : '') . '"' : '') . '>' . h($row[1]) . '</span>';

        if ($is_number && ($number !== '')) {
            $line .= ' <button type="button" class="btn btn-sm btn-outline-secondary" data-pg-transfer-copy="' . h($number) . '" data-copied="' . h(lang('Copied')) . '" aria-label="' . h(lang('Copy')) . ' ' . h($row[0]) . '" style="color: inherit; border-color: currentColor; background: transparent" hidden>' . h(lang('Copy')) . '</button>' /* @pg-site-output */
                . ' <span data-pg-transfer-copied role="status" aria-live="polite"></span>';
        }

        $lines[] = $line;
    }

    foreach ($words['notes'] as $note) {
        $lines[] = h($note);
    }

    return '<div class="order_transfer_account alert alert-info" data-pg-transfer="' . h($choice) . '" style="margin-bottom: 15px">' /* @pg-site-output */
        . implode('<br />', $lines) . '</div>' . (($number !== '') ? pg_transfer_script() : '');
}

/**
 * What the Copy button puts on the clipboard: an IBAN without spaces, an
 * account number as it was written. Pure.
 *
 * @param array $account pg_transfer_account()
 * @return string
 */
function pg_transfer_copy_number(array $account)
{
    return ($account['iban'] !== '') ? $account['iban'] : $account['account'];
}

/**
 * The script behind a box on a page: its Copy button and, on a checkout form,
 * showing it only while Offline Payment is chosen; a method the form disabled,
 * as it does where nothing is due, is not chosen. The system part of a
 * layout ('move') stands at the end of the form, so its box goes under the
 * method's radio, or above the last purchase button when the method is the
 * only one. A form drawn with two payment sections keeps the first box.
 *
 * @return string HTML
 */
function pg_transfer_script()
{
    return '<script>(function(){'
        . 'var box=document.currentScript&&document.currentScript.previousElementSibling;'
        . 'if(!box||!box.hasAttribute("data-pg-transfer"))return;'
        . 'var copy=box.querySelector("[data-pg-transfer-copy]"),said=box.querySelector("[data-pg-transfer-copied]");'
        . 'if(copy&&navigator.clipboard&&window.isSecureContext){copy.hidden=false;copy.addEventListener("click",function(){'
        .   'navigator.clipboard.writeText(copy.getAttribute("data-pg-transfer-copy")).then(function(){said.textContent=copy.getAttribute("data-copied");setTimeout(function(){said.textContent="";},3000);},function(){copy.hidden=true;});'
        . '});}'
        . 'var choice=box.getAttribute("data-pg-transfer"),form=box.closest("form");'
        . 'if(!choice||!form)return;'
        . 'if(form.querySelector("[data-pg-transfer-ready]")){box.remove();return;}'
        . 'box.setAttribute("data-pg-transfer-ready","1");'
        . 'function place(){if(choice!=="move")return;'
        .   'var radio=form.querySelector("input[type=radio][name=payment_method][value=\'Offline Payment\']"),row=radio&&(radio.closest(".radio,.form-check")||radio.closest("label"));' /* @pg-site-output */
        .   'if(row){row.insertAdjacentElement("afterend",box);return;}'
        .   'var buy=form.querySelectorAll("[name=submit_purchase_now]"),last=buy[buy.length-1];if(last)last.parentNode.insertBefore(box,last);}'
        . 'function sync(){var p=form.querySelector("input[name=payment_method]:checked")||form.querySelector("input[type=hidden][name=payment_method]");box.hidden=!(p&&!p.disabled&&p.value==="Offline Payment");}'
        // A theme that checks the radio itself and clicks it with jQuery fires
        // no change, and jQuery keeps that click from bubbling: it is captured.
        . '["change","click"].forEach(function(on){form.addEventListener(on,function(e){if(e.target&&e.target.name==="payment_method")sync();},true);});'
        . 'document.addEventListener("DOMContentLoaded",function(){place();sync();});'
        . 'window.addEventListener("pageshow",sync);place();sync();'
        . '})();</script>';
}

/**
 * The account of the visitor's cart on the payment step. None while Offline
 * Payment means cash on delivery: the event is on and the cart hands
 * goods over (pg_order_is_cod()).
 *
 * @return array|null
 */
function pg_transfer_checkout_account()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED
        || (pg_cod_event_on() && pg_order_hands_over((int) ($_SESSION['ecommerce']['order_id'] ?? 0)))) {
        return null;
    }

    return pg_transfer_account(pg_order_amount_currency(pg_payment_session_order_currency(), defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));
}

/**
 * The name the payment step offers a method under: "Bank transfer" for
 * Offline Payment when the buyer is told the account.
 *
 * @param string $method
 * @return string plain text
 */
function pg_transfer_checkout_label($method)
{
    return (((string) $method === 'Offline Payment') && (pg_transfer_checkout_account() !== null))
        ? lang('Bank transfer')
        : pg_payment_method_label($method);
}

/**
 * The payment step's box. There is no order number yet, so it says what the
 * reference will be.
 *
 * @param bool $move the box is printed with a layout's system part
 * @return string HTML, '' without an account
 */
function pg_transfer_checkout_html($move = false)
{
    $account = pg_transfer_checkout_account();

    if ($account === null) {
        return '';
    }

    $days = pg_transfer_pay_days(defined('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS') ? ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS : 0, 0, time());

    return pg_transfer_html(pg_transfer_words($account, '', '', $days, pg_erp_store_country()), pg_transfer_copy_number($account), $move ? 'move' : 'here');
}

/**
 * Whether an order is one the buyer pays by transfer: Offline Payment, not on
 * the customer's account and not collected on delivery. Pure.
 *
 * @param array $order  as pg_order_row_is_cod() takes it
 * @param bool  $cod_on pg_cod_event_on()
 * @return bool
 */
function pg_transfer_order_is_one(array $order, $cod_on)
{
    return ((string) ($order['payment_method'] ?? '') === 'Offline Payment')
        && empty($order['erp_on_account'])
        && !pg_order_row_is_cod($order, $cod_on);
}

/**
 * Whether the money a transfer order waits for is what an exchange left to
 * pay.
 *
 * @param array $order id, status, gift_card_short and follows_kind (absent: no exchange)
 * @return bool
 */
function pg_transfer_order_exchange_waits(array $order)
{
    return pg_order_exchange_unpaid($order) && pg_order_gift_card_short_waits($order);
}

/**
 * What a transfer order still waits for, in minor units of its currency: 0
 * once it is paid, cancelled or refunded. An exchange order waits for the
 * difference its return left, although its paid_at is set. Pure but for
 * pg_order_payment_not_arrived()'s limit and the goods given back.
 *
 * @param array $order    id, status, payment_method, paid_at, order_date, total,
 *                        gift_card_short, follows_kind, refunded_amount, refund_status
 * @param int   $received pg_order_erp_received()
 * @return int
 */
function pg_transfer_order_awaits(array $order, $received)
{
    if ((!pg_order_payment_not_arrived($order) && !pg_transfer_order_exchange_waits($order)) || ((int) ($order['refunded_amount'] ?? 0) > 0) || ((string) ($order['refund_status'] ?? '') !== '')) {
        return 0;
    }

    return pg_order_cod_remainder(array('received' => (int) $received) + $order);
}

/**
 * A placed transfer order with the account it is paid to, null for any other
 * order or without an account. A booking's deposit is paid on arrival.
 *
 * @param int $order_id
 * @return array|null 'order' the orders row, 'account' pg_transfer_account()
 */
function pg_transfer_order($order_id)
{
    if (((int) $order_id <= 0) || !defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('orders', 'paid_at')) {
        return null;
    }

    $columns = 'id, order_number, status, payment_method, transaction_id, paid_at, order_date, total';

    foreach (array('erp_on_account', 'charged_currency', 'gift_card_short', 'follows_kind', 'refunded_amount', 'refund_status') as $column) {
        $columns .= pg_schema_has('orders', $column) ? ', ' . $column : '';
    }

    $order = db_item("SELECT " . $columns . " FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || !pg_transfer_order_is_one($order, pg_cod_event_on())
        || (pg_booking_deposit_ready() && ((int) db_value("SELECT COUNT(*) FROM bookings WHERE order_id = '" . (int) $order_id . "'") > 0))) {
        return null;
    }

    $account = pg_transfer_account(pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));

    return ($account === null) ? null : array('order' => $order, 'account' => $account);
}

/**
 * The name the buyer reads for a placed order's method: "Bank transfer" in
 * place of the standard name of a transfer order whose account they are told;
 * a name the shop gave the method on its page stays.
 *
 * @param string $name     pg_order_payment_name()
 * @param int    $order_id
 * @return string plain text
 */
function pg_transfer_order_name($name, $order_id)
{
    return (($name === lang('Offline Payment')) && (pg_transfer_order($order_id) !== null)) ? lang('Bank transfer') : $name;
}

/**
 * The words of an order whose transfer is still awaited: with its number as
 * the reference and the money still open, in the order's own currency.
 *
 * @param array|null $found pg_transfer_order()
 * @return array|null
 */
function pg_transfer_order_words($found)
{
    if ($found === null) {
        return null;
    }

    $order = $found['order'];
    $left = pg_transfer_order_awaits($order, pg_order_erp_received((int) $order['id']));

    if ($left <= 0) {
        return null;
    }

    // The job that cancels unpaid transfer orders reads paid_at, so it leaves
    // an exchange alone and no days are named.
    $cancelled_after = (defined('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS') && !pg_transfer_order_exchange_waits($order)) ? ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS : 0;
    $days = pg_transfer_pay_days($cancelled_after, (int) $order['order_date'], time());

    return pg_transfer_words($found['account'], (string) $order['order_number'], pg_order_money($order, $left), $days, pg_erp_store_country());
}

/**
 * The box above an order on its page and in the HTML order e-mail. Drawn by
 * the page and not by its layout, so a custom layout saved earlier has it.
 *
 * @param int $order_id
 * @return string HTML, '' when no transfer is awaited
 */
function pg_transfer_order_html($order_id)
{
    $found = pg_transfer_order($order_id);
    $words = pg_transfer_order_words($found);

    if ($words === null) {
        return '';
    }

    return pg_transfer_html($words, empty(pg_sw_render_context()['email']) ? pg_transfer_copy_number($found['account']) : '');
}

/**
 * The box in an order view widget's tree, on the page and in the designed
 * order e-mail (pg_transfer_html_into_tree()).
 *
 * @param array $tree     changed in place
 * @param int   $order_id
 * @return void
 */
function pg_transfer_order_into_tree(array &$tree, $order_id)
{
    pg_transfer_html_into_tree($tree, pg_transfer_order_html($order_id));
}

/**
 * Put HTML under a tree's messages, or at its top when it has no place of the
 * kind. Every node of the tree stays as it is. Pure.
 *
 * @param array  $tree changed in place
 * @param string $html '' changes nothing
 * @return void
 */
function pg_transfer_html_into_tree(array &$tree, $html)
{
    if ($html === '') {
        return;
    }

    $before = $tree;
    _pg_inject_html_after_messages($tree, $html);

    if ($tree === $before) {
        $tree['children'] = array_merge(
            array(array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $html, 'cssClass' => ''), 'children' => array())),
            (isset($tree['children']) && is_array($tree['children'])) ? $tree['children'] : array()
        );
    }
}

/**
 * The same for the plain-text order e-mail.
 *
 * @param int $order_id
 * @return string '' when no transfer is awaited
 */
function pg_transfer_order_text($order_id)
{
    $words = pg_transfer_order_words(pg_transfer_order($order_id));

    return ($words === null) ? '' : pg_transfer_text($words);
}

/**
 * pg_transfer_words() as lines of a plain-text e-mail. In a language read from
 * right to left a mark (U+200E) keeps the groups of a number in their order.
 *
 * @param array $words
 * @return string
 */
function pg_transfer_text(array $words)
{
    $lines = array($words['title'] . ':');
    $mark = pg_tr_language_rtl(lang(array('info' => ''))) ? "\u{200E}" : '';

    foreach ($words['rows'] as $name => $row) {
        $lines[] = $row[0] . ': ' . (in_array($name, array('account', 'code', 'swift'), true) ? $mark : '') . $row[1];
    }

    return implode("\n", array_merge($lines, $words['notes']));
}
