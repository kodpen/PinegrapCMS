<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the money papers of a customer return as changes of the return
 * kind (ai_store_kinds.php): its refund given as store credit (method credit
 * of the status refunded), written by the return screen's own refund, and the
 * return invoice of its lines (return_inv), written by the ERP as its Return
 * screen does. Each writes only what its card showed.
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
 * Why a return's refund cannot be given as store credit, in the order and the
 * words of pg_return_refund(), which asks them again under its locks. Pure
 * but for the texts.
 *
 * @param array $plan   pg_return_refund_plan()
 * @param int   $amount minor units of the order's currency
 * @param array $facts  ws_return_credit_facts()
 * @param array $values field => value: credit, the amount the card showed
 * @return string '' when it can
 */
function ws_return_credit_refusal($plan, $amount, $facts, $values)
{
    if (!pg_return_refund_order_open($plan['order']['status'])) {
        return lang('The order was cancelled: its money goes back with the cancellation, not with the return.');
    }

    if ($facts['held'] !== '') {
        return $facts['held'];
    }

    if (!$facts['account']) {
        return lang('This order has no customer account to give store credit to.');
    }

    if (!$facts['rate']) {
        return pg_credit_refund_rate_error();
    }

    if ($amount <= 0) {
        return lang('The refund amount must be greater than 0.');
    }

    $fraction = pg_return_refund_fraction_refusal($plan, $amount);

    if ($fraction !== '') {
        return $fraction;
    }

    if (((int) $plan['exchanged'] > 0 || $plan['given'] > 0) && ($amount > (int) $plan['rest'])) {
        return lang(array('string' => 'This return paid an exchange order or was refunded in part already: at most {var:1} can be given back.',
            'vars' => array(pg_return_money_text((int) $plan['rest'], $plan['order']))));
    }

    if ($facts['credit'] === null) {
        return ($plan['payment_waiting'] || ($plan['part'] !== null)) ? pg_return_refund_waiting_text($plan) : lang('The refund amount exceeds the remaining refundable amount.');
    }

    if ($facts['elsewhere'] !== '') {
        return $facts['elsewhere'] . ' ' . lang('Nothing has been refunded. Refund it on the return\'s own screen, which asks you to confirm.');
    }

    if (isset($values['credit']) && ((int) $values['credit'] !== $facts['credit'])) {
        return lang(array('string' => 'The store credit for this refund is {var:1} now, not the amount of this change, so nothing was given. Propose it again for the new amount.',
            'vars' => array(ws_money_out($facts['credit']))));
    }

    return '';
}

/**
 * What ws_return_credit_refusal() asks beside the plan.
 *
 * @param array $plan   pg_return_refund_plan()
 * @param int   $amount
 * @return array held, elsewhere (texts, '' for none), account, rate (bools),
 *               credit (what the customer gets, the bonus included, in minor
 *               units of the base currency; null for more than is left)
 */
function ws_return_credit_facts($plan, $amount)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

    $order_id = (int) $plan['order']['id'];
    $attempt = pg_refund_attempt_open($order_id);
    $rate = pg_order_card_rate_for($order_id);
    $split = pg_return_refund_split('credit', (int) $amount, $plan['remaining'], $plan['gift_card_owed']);
    $elsewhere = ($split !== null) ? pg_refund_elsewhere($order_id, (int) $split['payment']) : array();

    return array(
        'held'      => ($attempt !== null) ? pg_refund_attempt_held_text($plan['order'], $attempt) : '',
        'elsewhere' => (($split !== null) && pg_refund_elsewhere_asks($elsewhere, null)) ? pg_refund_elsewhere_text($elsewhere) : '',
        'account'   => pg_credit_refund_possible(pg_return_customer_id($order_id)),
        'rate'      => ($rate !== null),
        'credit'    => (($split !== null) && ($rate !== null))
            ? pg_credit_refund_card_base((int) $amount, (int) $split['payment'], pg_credit_refund_bonus(), $rate, pg_order_money_step($order_id)) : null,
    );
}

/**
 * ws_return_credit_refusal() of a return as it is now.
 *
 * @param array $record order_returns row
 * @param array $values field => value: amount, credit
 * @return array why, credit (null where it is not known)
 */
function ws_return_credit_read($record, $values)
{
    $return = pg_return_load((int) $record['id']);
    $plan = $return ? pg_return_refund_plan($return) : null;

    if ($plan === null) {
        return array('why' => lang('The order could not be found.'), 'credit' => null);
    }

    $amount = (int) round((float) ($values['amount'] ?? 0));
    $facts = ws_return_credit_facts($plan, $amount);

    return array('why' => ws_return_credit_refusal($plan, $amount, $facts, $values), 'credit' => $facts['credit']);
}

/**
 * Whether a change of a return gives its refund as store credit. Pure.
 *
 * @param string $action
 * @param array  $values field => value
 * @return bool
 */
function ws_return_credit_is($action, $values)
{
    return ((string) $action === 'update') && (($values['status'] ?? '') === 'refunded') && (($values['method'] ?? '') === 'credit');
}

/**
 * What the customer gets, kept with a refund as store credit: its card shows
 * it and its press compares it. An amount that was given stays.
 *
 * @param string     $action
 * @param array|null $record
 * @param array[]    $list field rows: name, from, to
 * @return array[]
 */
function ws_return_credit_fill($action, $record, $list)
{
    $values = array_column($list, 'to', 'name');

    if (!is_array($record) || !ws_return_credit_is($action, $values) || !isset($values['amount']) || isset($values['credit'])) {
        return $list;
    }

    $credit = ws_return_credit_read($record, $values)['credit'];

    return ($credit !== null) ? array_merge($list, array(array('name' => 'credit', 'from' => null, 'to' => $credit))) : $list;
}

/**
 * What the person who gave a return's refund as store credit is told, as the
 * return's screen tells it; the mail that did not go is in the same sentence.
 *
 * @param array $done pg_return_refund()
 * @return array told (lines), or empty
 */
function ws_return_credit_told($done)
{
    if (empty($done['ok']) || empty($done['credit'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_mail_tick.php');
    $vars = array($done['amount_text'], pg_return_money_text($done['credit']));

    return array('told' => array(pg_return_mail_notice($done,
        lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}.', 'vars' => $vars)),
        lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}. The customer was told by e-mail.', 'vars' => $vars)),
        lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}, but the e-mail to the customer could not be sent.', 'vars' => $vars)))));
}

/* ---------------------------------------------------------------------------
   The return invoice
   --------------------------------------------------------------------------- */

/**
 * The return invoice a return has already. The register keeps no word of
 * which return a return invoice was written for, so it is told by its lines
 * among those written since the return was opened: one that gives back exactly
 * this return's pieces is its own unless another return of the order has the
 * same pieces. Pure.
 *
 * @param array   $mine   invoice line id => pieces of this return
 * @param array[] $papers return invoices of the invoice: id, full_number,
 *                        units (invoice line id => pieces)
 * @param array[] $others the same pieces of the order's other refunded returns
 * @return array state (none, already, or unsure: somebody has to look), paper
 *               (the one it has, or null)
 */
function ws_return_invoice_mine($mine, $papers, $others)
{
    $same = function ($a, $b) {
        foreach ($a + $b as $line => $unused) {
            if (abs((float) ($a[$line] ?? 0) - (float) ($b[$line] ?? 0)) > 0.00001) {
                return false;
            }
        }

        return true;
    };
    $equal = array();
    $near = array();

    foreach ($papers as $paper) {
        if ($same($mine, $paper['units'])) {
            $equal[] = $paper;
        } elseif (array_intersect_key($mine, $paper['units'])
            && !array_filter($others, function ($units) use ($same, $paper) { return $same($units, $paper['units']); })) {
            $near[] = $paper;
        }
    }

    $rivals = array_filter($others, function ($units) use ($same, $mine) { return $same($units, $mine); });

    if (count($equal) > count($rivals)) {
        return array('state' => 'already', 'paper' => end($equal));
    }

    if (!$equal && !$near) {
        return array('state' => 'none', 'paper' => null);
    }

    // Written for more than this return, and no other return has its lines.
    if (!array_filter($others, function ($units) use ($mine) { return (bool) array_intersect_key($units, $mine); })) {
        foreach ($near as $paper) {
            $short = array_filter(array_keys($mine), function ($line) use ($mine, $paper) {
                return (float) ($paper['units'][$line] ?? 0) < (float) $mine[$line] - 0.00001;
            });

            if (!$short) {
                return array('state' => 'already', 'paper' => $paper);
            }
        }
    }

    return array('state' => 'unsure', 'paper' => null);
}

/**
 * The pieces of a return on its order's invoice: a set of which nothing came
 * back stands on no return invoice (pg_return_refund_plan()).
 *
 * @param array $return pg_return_load()
 * @param array $map    order item id => invoice line id
 * @return array|null invoice line id => pieces; null when a line is not on it
 */
function ws_return_invoice_units($return, $map)
{
    $kept = pg_return_kept_of_return((int) $return['order_id'], (int) $return['id']);
    $units = array();

    foreach (array_diff_key(pg_return_refund_quantities($return), $kept['whole']) as $item_id => $count) {
        if (!isset($map[$item_id])) {
            return null;
        }

        $units[(int) $map[$item_id]] = ($units[(int) $map[$item_id]] ?? 0) + (float) $count;
    }

    return $units;
}

/**
 * ws_return_invoice_mine() of a return on its invoice as they are now.
 *
 * @param array $return pg_return_load()
 * @param array $source erp_order_refund_lines() of its order
 * @return array state, paper
 */
function ws_return_invoice_found($return, $source)
{
    $unsure = array('state' => 'unsure', 'paper' => null);
    $order_id = (int) $return['order_id'];
    $items = array_column((array) db_items("SELECT id, product_id FROM order_items WHERE order_id = '" . $order_id . "' AND saved_for_later = 0 ORDER BY id"), 'product_id', 'id');
    $map = pg_return_erp_line_map($items, $source);
    $mine = is_array($map) ? ws_return_invoice_units($return, $map) : null;

    if (!$mine) {
        return $unsure;
    }

    $papers = array();
    $lines = array_flip($map);
    $by_product = array_column($source['lines'], 'id', 'product_id');

    foreach ((array) db_items("SELECT d.id, d.full_number, r.parent_line_id, r.product_id, r.quantity
        FROM erp_invoices d INNER JOIN erp_invoice_items r ON r.invoice_id = d.id
        WHERE d.parent_invoice_id = '" . (int) $source['invoice_id'] . "' AND d.doc_type = 'return' AND d.status <> 'cancelled'
            AND d.created_at >= '" . (int) $return['requested_at'] . "'
        ORDER BY d.id, r.id") as $row) {
        // A line written before the register knew its parent goes by its product.
        $line = (int) $row['parent_line_id'] ?: (int) ($by_product[(int) $row['product_id']] ?? 0);

        // Shipping, or a discount line, which follows the goods.
        if (!isset($lines[$line])) {
            continue;
        }

        $papers += array((int) $row['id'] => array('id' => (int) $row['id'], 'full_number' => (string) $row['full_number'], 'units' => array()));
        $papers[(int) $row['id']]['units'][$line] = ($papers[(int) $row['id']]['units'][$line] ?? 0) + (float) $row['quantity'];
    }

    if (!$papers) {
        return array('state' => 'none', 'paper' => null);
    }

    $others = array();

    foreach ((array) db_items("SELECT id FROM order_returns WHERE order_id = '" . $order_id . "' AND id <> '" . (int) $return['id'] . "' AND refunded_at > 0") as $row) {
        $other = pg_return_load((int) $row['id']);
        $units = $other ? ws_return_invoice_units($other, $map) : null;

        if ($units === null) {
            return $unsure;
        }

        $others[] = $units;
    }

    return ws_return_invoice_mine($mine, array_values($papers), $others);
}

/**
 * The return invoice of a return as it would be written now, or why it is
 * not. The figures are those erp_invoice_return() stores.
 *
 * @param array $viewer
 * @param array $record order_returns row; in a chain, as the steps before it
 *                      leave it
 * @return array why, key ("already"), made (type, id, or null), return,
 *               invoice (erp_invoices row or null), quantities, built
 *               (erp_return_build_kept() or null)
 */
function ws_return_invoice_read($viewer, $record)
{
    $out = array('why' => '', 'key' => '', 'made' => null, 'return' => null, 'invoice' => null, 'quantities' => array(), 'built' => null);
    $no = function ($why) use (&$out) {
        return array('why' => (string) $why) + $out;
    };
    $refused = ws_order_documents_refused($viewer, 'return', 'return_inv');

    if ($refused !== '') {
        return $no($refused);
    }

    if ((int) ($record['refunded_at'] ?? 0) <= 0) {
        return $no(lang('The return has to be refunded first: its return invoice follows the refund.'));
    }

    if (!empty($record['refund_unclear'])) {
        return $no(lang('It is not known whether the refund of this return went through. Look at it on the return\'s own screen first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

    $out['return'] = pg_return_load((int) ($record['id'] ?? 0));

    if (!$out['return']) {
        return $no(lang('The return could not be found.'));
    }

    $source = erp_order_refund_lines((int) $out['return']['order_id']);

    if (!is_array($source) || ($source['source'] !== 'invoice')) {
        return $no(lang('The order has no issued invoice to take back.'));
    }

    $found = ws_return_invoice_found($out['return'], $source);

    if ($found['state'] === 'already') {
        $out['key'] = 'already';
        $out['made'] = array('type' => 'invoice', 'id' => (int) $found['paper']['id']);

        return $no(lang(array('string' => 'This return has its return invoice already: {var:1}.', 'vars' => array($found['paper']['full_number']))));
    }

    $by_hand = lang('Which lines of the invoice this return gives back cannot be told for certain. Make the return invoice on the invoice\'s own screen, where the lines are chosen.');

    if ($found['state'] === 'unsure') {
        return $no($by_hand);
    }

    $lines = erp_returnable_lines((int) $source['invoice_id']);

    if (!erp_return_lines_left($lines)) {
        return $no(lang('Everything on this invoice has already been returned.'));
    }

    $plan = pg_return_refund_plan($out['return']);
    $out['quantities'] = (array) ($plan['erp']['quantities'] ?? array());

    if (!$out['quantities'] || ((int) $plan['erp']['invoice_id'] !== (int) $source['invoice_id'])) {
        return $no($by_hand);
    }

    $out['invoice'] = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $source['invoice_id'] . "'");

    foreach (array(erp_return_refusal($out['invoice']), erp_return_date_refusal($out['invoice'], date('Y-m-d')), erp_lock_refusal(date('Y-m-d'))) as $why) {
        if ($why !== '') {
            return $no($why);
        }
    }

    $built = erp_return_build_kept($out['invoice'], $lines, $out['quantities'], (int) $out['return']['id']);

    if ($built['error'] !== '') {
        return $no($built['error']);
    }

    // Everything at once takes the invoice's own totals (erp_invoice_return()).
    if ($built['is_full']) {
        foreach (array_keys($built['totals']) as $name) {
            $built['totals'][$name] = (int) $out['invoice'][$name];
        }
    }

    $out['built'] = $built;

    return $out;
}

/**
 * What a return invoice's card was proposed on, for its press to compare: the
 * invoice, its pieces and its amounts. Pure.
 *
 * @param array $read ws_return_invoice_read()
 * @return string '' where nothing would be written
 */
function ws_return_invoice_seen($read)
{
    if (($read['why'] !== '') || !is_array($read['built'])) {
        return '';
    }

    $lines = array();

    foreach ($read['built']['lines'] as $line) {
        $lines[] = array((int) $line['parent_line_id'], sprintf('%.4F', (float) $line['quantity']), (int) $line['line_total'], (int) $line['discount_amount'], (int) $line['tax_total']);
    }

    return sha1(json_encode(array((int) $read['invoice']['id'], $lines, array_map('intval', $read['built']['totals']))));
}

/**
 * What a proposed return invoice keeps beside its fields, which hold no
 * figure: a return's card is read with the shop's right alone. Null while a
 * step before it still has to refund the return.
 *
 * @param array $viewer
 * @param int   $id
 * @return array|null paper
 */
function ws_return_invoice_kept($viewer, $id)
{
    $now = pg_return_load((int) $id);
    $seen = $now ? ws_return_invoice_seen(ws_return_invoice_read($viewer, $now)) : '';

    return ($seen !== '') ? array('paper' => $seen) : null;
}

/**
 * Why a return invoice proposed earlier is not written as it was shown.
 *
 * @param array $change ws_ai_changes
 * @param array $viewer
 * @param array $record order_returns row
 * @return string '' when nothing moved
 */
function ws_return_invoice_moved($change, $viewer, $record)
{
    $paper = (string) (((array) json_decode((string) ($change['snapshot'] ?? ''), true))['paper'] ?? '');

    if ($paper === '') {
        return '';
    }

    $read = ws_return_invoice_read($viewer, $record);

    // A refusal says its own words when the change is checked.
    return (($read['why'] !== '') || (ws_return_invoice_seen($read) === $paper)) ? ''
        : lang('What is left of the invoice changed since this was proposed, so no return invoice was issued. Propose it again.');
}

/**
 * The lines and the amounts of the return invoice on its card, for whoever
 * may open the ERP.
 *
 * @param array $viewer
 * @param array $record order_returns row
 * @return array[] name, label, from, to, html
 */
function ws_return_invoice_rows($viewer, $record)
{
    $read = is_array($record) ? ws_return_invoice_read($viewer, array('refunded_at' => $record['refunded_at'] ?: 1, 'refund_unclear' => 0) + $record) : array('built' => null);

    if (!is_array($read['built'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $currency = (string) $read['invoice']['currency'];
    $tax = ws_change_erp_tax_name();
    $rows = array();
    $add = function ($label, $text) use (&$rows) {
        $rows[] = array('name' => '', 'label' => $label, 'from' => '', 'to' => $text, 'html' => str_replace("\n", '<br>', h($text)));
    };
    $add(lang('Invoice'), (string) $read['invoice']['full_number']);
    $add(lang('Lines'), implode("\n", array_map(function ($line) use ($currency, $tax) {
        return ws_change_erp_line_text(array('unit' => $line['unit_code'], 'unit_price_exact' => erp_price_exact($line, 'unit_price')) + $line, $currency, $tax)
            . ' · ' . ws_erp_money_out((int) $line['line_total'] - (int) $line['discount_amount'], $currency);
    }, $read['built']['lines'])));

    foreach (array('subtotal' => lang('Subtotal'), 'discount_total' => lang('Discount'), 'tax_total' => $tax,
        'tax2_total' => erp_tax2_name(), 'withholding_total' => lang('Withholding'), 'grand_total' => lang('Total')) as $name => $label) {
        $figure = (int) ($read['built']['totals'][$name] ?? 0);

        if (($figure !== 0) || in_array($name, array('subtotal', 'grand_total'), true)) {
            $add($label, ws_erp_money_out($figure, $currency));
        }
    }

    return $rows;
}

/**
 * What a person has to know before the press.
 *
 * @param array $viewer
 * @param array $record order_returns row
 * @return string '' for one who may not issue it
 */
function ws_return_invoice_warning($viewer, $record)
{
    if (ws_order_documents_refused($viewer, 'return', 'return_inv') !== '') {
        return '';
    }

    return (((int) ($record['refunded_at'] ?? 0) <= 0) ? lang('The amounts are worked out again once the return is refunded.') . ' ' : '')
        . lang('There is no way back: a return invoice is issued today for the lines of this return, it keeps its number and is never deleted. Its e-document, once handed to the tax office, cannot be taken back. No money moves with it.');
}

/**
 * Issues the return invoice of a return as the invoice's Return screen does.
 * The return's lock is held, so two presses cannot both find it without one.
 *
 * @param array $viewer
 * @param array $record order_returns row
 * @return array ok, error, id, made (type, id), told
 */
function ws_return_invoice_write($viewer, $record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $id = (int) $record['id'];
    $fail = function ($error) use ($id) {
        return array('ok' => false, 'error' => (string) $error, 'id' => $id);
    };
    $lock = pg_return_refund_lock_names((int) $record['order_id'])[0];

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('Another return is being saved for this order. Try again in a moment.'));
    }

    try {
        $read = ws_return_invoice_read($viewer, (array) pg_return_load($id));

        if ($read['why'] !== '') {
            return $fail($read['why']);
        }

        $done = erp_invoice_return(array('invoice_id' => (int) $read['invoice']['id'], 'quantities' => $read['quantities'], 'return_id' => $id,
            'issue_date' => date('Y-m-d'), 'created_by' => (int) $viewer['id']));
    } finally {
        pg_payment_refund_locks_release(array($lock));
    }

    if (empty($done['success'])) {
        return $fail($done['error']);
    }

    ws_change_log(lang(array('string' => 'erp return ({var:1}) was created', 'vars' => $done['full_number'])));
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');
    $made = (int) $done['invoice_id'];
    $told = array_merge(array(lang(array('string' => 'Return {var:1} created.', 'vars' => $done['full_number']))),
        erp_stock_shortage_warnings($made), erp_stock_fraction_warnings($made), array(erp_stock_measure_notice($made),
            erp_invoice_recurring_returned_html(erp_invoice_recurrence_reaching((int) $read['invoice']['id']), 'edit_erp_invoice.php?id=')));

    return array('ok' => true, 'error' => '', 'id' => $id, 'made' => array('type' => 'invoice', 'id' => $made),
        'told' => array_values(array_filter(array_map(function ($line) {
            return trim(html_entity_decode(strip_tags((string) $line), ENT_QUOTES, 'UTF-8'));
        }, $told), 'strlen')));
}

/**
 * What the money papers of a return take now, for its read.
 *
 * @param array      $return order_returns row
 * @param array|null $viewer the person who asks, null for a read without one
 * @return array store_credit and, for a person, return_invoice: possible, why_not
 */
function ws_return_money_now($return, $viewer)
{
    $say = function ($why) {
        return array('possible' => ($why === '')) + (($why !== '') ? array('why_not' => $why) : array());
    };
    $credit = !pg_return_can_refund($return) ? pg_return_not_refundable_text()
        : (pg_credit_refund_possible(pg_return_customer_id((int) $return['order_id'])) ? '' : lang('This order has no customer account to give store credit to.'));

    return array('store_credit' => $say($credit)) + (is_array($viewer) ? array('return_invoice' => $say(ws_return_invoice_read($viewer, $return)['why'])) : array());
}
