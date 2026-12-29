<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - purchase orders.
 *
 * What the store asks a supplier for: the lines of a purchase invoice, written
 * before the supplier's bill exists, with the day the goods are expected
 * instead of a due date. Like a quote it moves no money, no stock and no tax,
 * and lives in a table of its own (erp_purchase_orders, 10.58) so that no
 * report has to learn to leave it out. It is typed in the invoice editor on
 * the purchase side, takes a number of its own series when first saved, is
 * printed (includes/erp/templates/purchase_order.html) and e-mailed to the
 * supplier.
 *
 * Status: open (editable), sent (it went to the supplier, still editable),
 * partial and received (read back from the purchase invoices made from it),
 * cancelled. Stock and cost change only with the purchase invoice, as they
 * always have (includes/erp/stock.php).
 *
 * Every line carries a key of its own (source_line, up to 16 letters and
 * digits) that stays with it while the order is edited; the purchase
 * invoice lines made from the order name it, which is how the order knows
 * what has come.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

/**
 * Whether the 10.58 table is there.
 *
 * @return bool
 */
function erp_purchase_orders_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_purchase_orders', 'line_data');
    }

    return $ready;
}

/**
 * The series purchase orders are numbered in: config.php may name one
 * (ERP_PURCHASE_ORDER_SERIES); otherwise the invoice series with a P after
 * it. S is the delivery notes' (erp_waybill_series()), and two documents
 * printed with the same number are the one thing a numbering must not do.
 *
 * @param string|null $invoice_series  the invoice series to work it out for;
 *                                     null for the one that is set
 * @return string
 */
function erp_purchase_order_series($invoice_series = null)
{
    if (defined('ERP_PURCHASE_ORDER_SERIES') && (trim((string) ERP_PURCHASE_ORDER_SERIES) !== '')) {
        return trim((string) ERP_PURCHASE_ORDER_SERIES);
    }

    return erp_invoice_series('sales', $invoice_series) . 'P';
}

/**
 * @return array  status => [label, badge colour]
 */
function erp_purchase_order_statuses()
{
    return array(
        'open' => array(lang('Open'), 'primary'),
        'sent' => array(lang('Sent to the supplier'), 'info'),
        'partial' => array(lang('Partly received'), 'warning'),
        'received' => array(lang('Received in full'), 'success'),
        'cancelled' => array(lang('Cancelled'), 'inverse'),
    );
}

/**
 * One purchase order with its account's live details.
 *
 * @param int $order_id
 * @return array|null
 */
function erp_purchase_order($order_id)
{
    if (!erp_purchase_orders_ready() || ((int) $order_id <= 0)) {
        return null;
    }

    $invoice_email = waf_table_has_column('erp_accounts', 'invoice_email') ? 'a.invoice_email' : "''";

    $order = db_item("SELECT o.*, a.title AS account_title, a.email AS account_email, " . $invoice_email . " AS invoice_email,
            a.kind AS account_kind
        FROM erp_purchase_orders o
        LEFT JOIN erp_accounts a ON a.id = o.account_id
        WHERE o.id = '" . (int) $order_id . "' LIMIT 1");

    return is_array($order) ? $order : null;
}

/**
 * Whether the order's lines can still be changed: while it is open or sent,
 * before anything has come in against it.
 *
 * @param array $order
 * @return bool
 */
function erp_purchase_order_editable($order)
{
    return in_array((string) $order['status'], array('open', 'sent'), true);
}

/**
 * The lines as stored, shaped like erp_invoice_items rows with their key in
 * source_line.
 *
 * @param array $order
 * @return array
 */
function erp_purchase_order_lines($order)
{
    $lines = json_decode((string) ($order['line_data'] ?? ''), true);

    return is_array($lines) ? $lines : array();
}

/**
 * The lines for the editor, with the product names the editor shows.
 *
 * @param array $order
 * @return array
 */
function erp_purchase_order_editor_rows($order)
{
    $lines = erp_purchase_order_lines($order);
    $ids = array();

    foreach ($lines as $line) {
        if ((int) ($line['product_id'] ?? 0) > 0) {
            $ids[] = (int) $line['product_id'];
        }
    }

    $names = array();
    if (!empty($ids)) {
        foreach ((array) db_items("SELECT id, COALESCE(NULLIF(short_description, ''), name) AS product_name FROM products WHERE id IN (" . implode(', ', array_unique($ids)) . ")") as $row) {
            $names[(int) $row['id']] = (string) $row['product_name'];
        }
    }

    foreach ($lines as $index => $line) {
        $lines[$index]['product_name'] = $names[(int) ($line['product_id'] ?? 0)] ?? '';
    }

    return $lines;
}

/**
 * Give every line a key: the one it came with when that is usable and not
 * already taken by an earlier line, otherwise a new one. A key the order
 * already used is never handed to another line, so an invoice line that
 * names it cannot be read as a different line.
 *
 * @param array    $lines      Each may carry source_line
 * @param callable $new_key    Returns a fresh key; random by default
 * @return array  The lines, each with source_line set
 */
function erp_purchase_order_line_keys($lines, $new_key = null)
{
    if (!is_callable($new_key)) {
        $new_key = function () {
            try {
                return bin2hex(random_bytes(4));
            } catch (Exception $e) {
                return substr(md5(uniqid('', true) . mt_rand()), 0, 8);
            }
        };
    }

    $taken = array();
    $keyed = array();

    foreach (array_values((array) $lines) as $line) {
        $key = erp_source_line_key($line['source_line'] ?? '');

        while (($key === '') || isset($taken[strtolower($key)])) {
            $key = erp_source_line_key(call_user_func($new_key));
        }

        $taken[strtolower($key)] = true;
        $line['source_line'] = $key;
        $keyed[] = $line;
    }

    return $keyed;
}

/**
 * Why the account cannot be the order's supplier, '' when it can.
 *
 * An order goes to a supplier: an account kept as a customer only is
 * refused, as the form does not offer it and the account card lists no
 * orders for it. The account an order was already written to stays
 * allowed, so an order saved before the account's kind changed can still
 * be changed.
 *
 * @param array|null $account          From erp_account()
 * @param int        $kept_account_id  The stored order's account, 0 for a new order
 * @return string
 */
function erp_purchase_order_account_refusal($account, $kept_account_id = 0)
{
    if (!is_array($account)) {
        return lang('Choose an account.');
    }

    if (((string) ($account['kind'] ?? '') === 'customer') && ((int) $account['id'] !== (int) $kept_account_id)) {
        return lang('A purchase order goes to a supplier. Choose an account kept as a supplier, or make this account a supplier on its card first.');
    }

    return '';
}

/**
 * What the edit form posts back of the order it was opened on, as one hash:
 * the columns a save writes from the form, the lines included. The status
 * stays out, so marking the order sent does not stop a save.
 *
 * @param array $order  An erp_purchase_orders row
 * @return string  64 hex characters
 */
function erp_purchase_order_shown_hash($order)
{
    $shown = array();
    foreach (array('account_id', 'issue_date', 'expected_date', 'currency', 'exchange_rate', 'line_data', 'notes') as $column) {
        $shown[] = (string) ($order[$column] ?? '');
    }

    // serialize() takes any bytes; json_encode() answers false for broken UTF-8.
    return hash('sha256', serialize($shown));
}

/**
 * Whether two states of an order read the same on the paper the supplier
 * gets. The exchange rate is ours and is not on it; of a line only what is
 * printed counts, as its fields are stored in no fixed order.
 *
 * @param array $before erp_purchase_orders columns
 * @param array $after
 * @return bool
 */
function erp_purchase_order_same_paper($before, $after)
{
    $paper = function ($order) {
        $lines = array();
        foreach (erp_purchase_order_lines($order) as $line) {
            $printed = array();
            foreach (array('product_id', 'description', 'quantity', 'unit_code', 'unit_price', 'discount_amount', 'tax_rate', 'line_total') as $field) {
                $printed[] = (string) ($line[$field] ?? '');
            }
            $lines[] = $printed;
        }

        return erp_purchase_order_shown_hash(array('exchange_rate' => '', 'line_data' => serialize($lines)) + $order);
    };

    return $paper($before) === $paper($after);
}

/**
 * Save a new purchase order, which takes its number, or rewrite one that can
 * still be changed (erp_purchase_order_editable()).
 *
 * @param array $data      What erp_invoice_form_read() returns; due_date is
 *                         the day the goods are expected ('' for none)
 * @param int   $order_id  0 for a new order
 * @param int   $user_id
 * @param string $shown_hash  erp_purchase_order_shown_hash() of the order the
 *                            form was opened on; '' for a caller that has none
 * @return array ['success' => bool, 'order_id' => int, 'full_number' => string, 'error' => string, 'field' => string],
 *               'changed_meanwhile' => true when somebody saved it since,
 *               and on a rewritten order 'resend' => bool: it went to the
 *               supplier before and no longer reads as they have it
 */
function erp_purchase_order_save($data, $order_id, $user_id, $shown_hash = '')
{
    $fail = function ($message, $field = '_error') {
        return array('success' => false, 'order_id' => 0, 'full_number' => '', 'error' => $message, 'field' => $field);
    };

    if (!erp_purchase_orders_ready()) {
        return $fail(lang('Purchase orders come with the software update; run the update to use them.'));
    }

    $data['direction'] = 'purchase';
    $built_header = erp_manual_header_build($data);

    if ($built_header['error'] !== '') {
        return $fail($built_header['error'], $built_header['field']);
    }

    $header = $built_header['header'];

    $stored = ((int) $order_id > 0) ? erp_purchase_order((int) $order_id) : null;
    $account_refusal = erp_purchase_order_account_refusal(erp_account((int) $header['account_id']), is_array($stored) ? (int) $stored['account_id'] : 0);

    if ($account_refusal !== '') {
        return $fail($account_refusal, 'account_id');
    }

    // A caller that does not know the on-behalf mark leaves the stored one.
    $lines_in = erp_on_behalf_fill_lines($data['lines'] ?? array(), is_array($stored) ? erp_purchase_order_lines($stored) : array());
    $built = erp_manual_lines_build($lines_in, pg_currency_minor_step($header['currency']), 'purchase');

    if ($built['error'] !== '') {
        return $fail($built['error'], $built['field']);
    }

    if (empty($built['lines'])) {
        return $fail(lang('Enter at least one line.'), 'lines[0][description]');
    }

    // erp_manual_header_build() fills an empty date with the account's
    // payment term; an order has no due date, only the day the goods are
    // expected, which may be left open.
    $expected_date = (string) ($data['due_date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expected_date)) {
        $expected_date = '0000-00-00';
    }

    if (($expected_date !== '0000-00-00') && ($expected_date < $header['issue_date'])) {
        return $fail(lang('The goods cannot be expected before the order\'s date.'), 'due_date');
    }

    $totals = $built['totals'];
    $base = erp_base_currency();
    $grand_total_base = ($header['currency'] === $base)
        ? $totals['grand_total']
        : (($header['exchange_rate'] > 0) ? erp_home_value($totals['grand_total'], $header['exchange_rate']) : 0);

    // The keys the lines came with (the form's hidden source_line) are kept;
    // a new line is given one.
    $lines = array();
    foreach (array_values($built['lines']) as $index => $line) {
        $line['line_no'] = $index + 1;
        $line['source_line'] = (string) ($line['source_line'] ?? '');
        $lines[] = $line;
    }

    $lines = erp_purchase_order_line_keys($lines);

    $set = "
            account_id = '" . (int) $header['account_id'] . "',
            issue_date = '" . escape($header['issue_date']) . "',
            expected_date = '" . escape($expected_date) . "',
            currency = '" . escape($header['currency']) . "',
            exchange_rate = '" . escape(erp_rate_text((float) $header['exchange_rate'])) . "',
            subtotal = '" . (int) $totals['subtotal'] . "',
            discount_total = '" . (int) $totals['discount_total'] . "',
            tax_total = '" . (int) $totals['tax_total'] . "',
            tax2_total = '" . (int) $totals['tax2_total'] . "',
            withholding_total = '" . (int) $totals['withholding_total'] . "',
            grand_total = '" . (int) $totals['grand_total'] . "',
            grand_total_base = '" . (int) $grand_total_base . "',
            line_data = '" . escape(json_encode($lines, JSON_UNESCAPED_UNICODE)) . "',
            notes = '" . escape($header['notes']) . "',
            updated_at = UNIX_TIMESTAMP()";

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if ((int) $order_id > 0) {
        $existing = db_item("SELECT * FROM erp_purchase_orders WHERE id = '" . (int) $order_id . "' LIMIT 1 FOR UPDATE");

        if (!is_array($existing)) {
            erp_tx_rollback();
            return $fail(lang('The purchase order could not be found.'));
        }

        if (!erp_purchase_order_editable($existing)) {
            erp_tx_rollback();
            return $fail(lang('Only an open or sent purchase order can be changed.'));
        }

        // Saved by somebody else since the form was opened: writing the
        // whole form over it would take their lines away unseen.
        if (((string) $shown_hash !== '') && !hash_equals(erp_purchase_order_shown_hash($existing), (string) $shown_hash)) {
            erp_tx_rollback();
            return $fail(lang('Somebody changed this purchase order while you were editing it. What you typed is still here: look at the saved purchase order in another tab, then save again to replace it.')) + array('changed_meanwhile' => true);
        }

        if (erp_query("UPDATE erp_purchase_orders SET " . $set . " WHERE id = '" . (int) $order_id . "'") === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        // A change of lines, prices or dates is announced in the transaction
        // too, so the order's audit trail shows who changed its total.
        erp_event_purchase_order((int) $order_id, 'erp.purchase_order.changed');

        if (!erp_tx_commit()) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        $resend = ((int) $existing['sent_at'] > 0) && !erp_purchase_order_same_paper($existing, array(
            'account_id' => (int) $header['account_id'],
            'issue_date' => $header['issue_date'],
            'expected_date' => $expected_date,
            'currency' => $header['currency'],
            'line_data' => json_encode($lines, JSON_UNESCAPED_UNICODE),
            'notes' => $header['notes'],
        ));

        return array('success' => true, 'order_id' => (int) $order_id, 'full_number' => (string) $existing['full_number'], 'error' => '', 'field' => '', 'resend' => $resend);
    }

    $series = erp_purchase_order_series();
    $numbered = erp_next_number($series, 'purchase_order', $header['issue_date']);

    if (empty($numbered['success'])) {
        erp_tx_rollback();
        return $fail((string) $numbered['error']);
    }

    $ok = erp_query("INSERT INTO erp_purchase_orders SET
            series = '" . escape($series) . "',
            number = '" . (int) $numbered['number'] . "',
            issue_year = '" . (int) $numbered['year'] . "',
            full_number = '" . escape((string) $numbered['full']) . "',
            status = 'open',
            created_by = '" . (int) $user_id . "',
            created_at = UNIX_TIMESTAMP()," . $set);

    if ($ok === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $new_id = (int) mysqli_insert_id(db::$con);

    // Announced inside the writer's transaction, the way quotes are: the
    // queue row and the audit line roll back with the order they announce.
    erp_event_purchase_order($new_id, 'erp.purchase_order.created');

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'order_id' => $new_id, 'full_number' => (string) $numbered['full'], 'error' => '', 'field' => '');
}

/**
 * Move the day the rest of the goods is expected, on an order that can no
 * longer be edited because part of them has come in. Only the day is
 * written; an open or sent order takes it too.
 *
 * @param int    $order_id
 * @param string $expected_date YYYY-MM-DD, '' for none agreed
 * @return array ['success' => bool, 'error' => string]
 */
function erp_purchase_order_expected_save($order_id, $expected_date)
{
    $expected_date = (string) $expected_date;

    if (($expected_date !== '') && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expected_date)) {
        return array('success' => false, 'error' => lang('Please enter a valid date.'));
    }

    $expected_date = ($expected_date === '') ? '0000-00-00' : $expected_date;

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    // Read under the lock: the last goods can come in, or the order be
    // cancelled, while the form is open.
    $order = db_item("SELECT id, status, issue_date, expected_date FROM erp_purchase_orders WHERE id = '" . (int) $order_id . "' LIMIT 1 FOR UPDATE");
    $refusal = '';

    if (!is_array($order)) {
        $refusal = lang('The purchase order could not be found.');
    } elseif (!in_array((string) $order['status'], array('open', 'sent', 'partial'), true)) {
        $refusal = lang('The expected day is moved only while goods are still to come.');
    } elseif (($expected_date !== '0000-00-00') && ($expected_date < (string) $order['issue_date'])) {
        $refusal = lang('The goods cannot be expected before the order\'s date.');
    }

    if (($refusal !== '') || ((string) $order['expected_date'] === $expected_date)) {
        erp_tx_rollback();
        return array('success' => ($refusal === ''), 'error' => $refusal);
    }

    if (erp_query("UPDATE erp_purchase_orders SET expected_date = '" . escape($expected_date) . "', updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $order['id'] . "'") === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    erp_event_purchase_order((int) $order['id'], 'erp.purchase_order.changed');

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    return array('success' => true, 'error' => '');
}

/**
 * Why the order cannot be moved to a status, or '' when it can: sent (it went
 * to the supplier), cancelled, or open again. The screen's buttons and the
 * API ask the same question before they move it.
 *
 * @param array  $order  From erp_purchase_order()
 * @param string $to     sent | cancelled | open
 * @return string
 */
function erp_purchase_order_status_refusal($order, $to)
{
    $status = (string) $order['status'];

    switch ((string) $to) {
        case 'sent':
            if ($status === 'received') {
                return lang('Everything on the purchase order has come in; it is not sent to the supplier again.');
            }

            return ($status === 'cancelled') ? lang('A cancelled purchase order is not sent. Open it again first.') : '';

        case 'cancelled':
            if ($status === 'received') {
                return lang('Everything on the purchase order has come in; there is nothing left to cancel.');
            }

            return ($status === 'cancelled') ? lang('The purchase order is already cancelled.') : '';

        case 'open':
            return ($status !== 'cancelled') ? lang('Only a cancelled purchase order is opened again.') : '';
    }

    return lang('The purchase order cannot be moved to that status.');
}

/**
 * Mark the order as gone to the supplier, by hand (it went by phone, or on
 * paper) or after the e-mail. The first time is kept: sending it again does
 * not move sent_at.
 *
 * @param int $order_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_purchase_order_mark_sent($order_id)
{
    $order = erp_purchase_order($order_id);

    if ($order === null) {
        return array('success' => false, 'error' => lang('The purchase order could not be found.'));
    }

    if (($refusal = erp_purchase_order_status_refusal($order, 'sent')) !== '') {
        return array('success' => false, 'error' => $refusal);
    }

    // The first send is claimed by a guarded update: of two presses at once
    // one stamps sent_at and announces it. Neither moves an order cancelled
    // or received in full since it was read.
    $waiting = "status NOT IN ('cancelled', 'received')";

    db("UPDATE erp_purchase_orders SET sent_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $order['id'] . "' AND sent_at = 0 AND " . $waiting);

    $first = (mysqli_affected_rows(db::$con) === 1);

    db("UPDATE erp_purchase_orders SET
            status = IF(status = 'open', 'sent', status),
            updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $order['id'] . "' AND " . $waiting);

    if ($first) {
        erp_event_purchase_order((int) $order['id'], 'erp.purchase_order.sent');
    }

    return array('success' => true, 'error' => '');
}

/**
 * Cancel the order, or open a cancelled one again.
 *
 * A cancelled order keeps its number and its lines; whatever already came in
 * against it stays where it is, on its purchase invoices. Opened again it
 * goes back to the status its history gives it.
 *
 * @param int    $order_id
 * @param string $to  cancelled | open
 * @return array ['success' => bool, 'error' => string]
 */
function erp_purchase_order_set_status($order_id, $to)
{
    $order = erp_purchase_order($order_id);

    if ($order === null) {
        return array('success' => false, 'error' => lang('The purchase order could not be found.'));
    }

    if (($refusal = erp_purchase_order_status_refusal($order, $to)) !== '') {
        return array('success' => false, 'error' => $refusal);
    }

    // Guarded on the status the move starts from: a second press moves and
    // announces nothing, and a cancel never overwrites an order whose last
    // goods came in since it was read. Either answers with what stopped it.
    $moved = function () use ($order, $to) {
        if (mysqli_affected_rows(db::$con) === 1) {
            return '';
        }

        $now = erp_purchase_order((int) $order['id']);
        $refusal = is_array($now) ? erp_purchase_order_status_refusal($now, $to) : '';

        return ($refusal !== '') ? $refusal : lang('The purchase order cannot be moved to that status.');
    };

    if ($to === 'cancelled') {
        db("UPDATE erp_purchase_orders SET status = 'cancelled', updated_at = UNIX_TIMESTAMP()
            WHERE id = '" . (int) $order['id'] . "' AND status NOT IN ('cancelled', 'received')");

        if (($refusal = $moved()) !== '') {
            return array('success' => false, 'error' => $refusal);
        }

        erp_event_purchase_order((int) $order['id'], 'erp.purchase_order.cancelled');

        return array('success' => true, 'error' => '');
    }

    if ($to === 'open') {
        db("UPDATE erp_purchase_orders SET status = IF(sent_at > 0, 'sent', 'open'), updated_at = UNIX_TIMESTAMP()
            WHERE id = '" . (int) $order['id'] . "' AND status = 'cancelled'");

        if (($refusal = $moved()) !== '') {
            return array('success' => false, 'error' => $refusal);
        }

        if (function_exists('erp_purchase_order_refresh')) {
            erp_purchase_order_refresh((int) $order['id']);
        }

        erp_event_purchase_order((int) $order['id'], 'erp.purchase_order.reopened');

        return array('success' => true, 'error' => '');
    }

    return array('success' => false, 'error' => lang('The purchase order cannot be moved to that status.'));
}

/**
 * The order as the purchase order template reads a document.
 *
 * @param array $order  From erp_purchase_order()
 * @return array  erp_invoice_document_data()'s $source
 */
function erp_purchase_order_document_source($order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

    $account = db_item("SELECT * FROM erp_accounts WHERE id = '" . (int) $order['account_id'] . "' LIMIT 1");
    $account = is_array($account) ? $account : array();

    $row = array(
        'id' => (int) $order['id'],
        'full_number' => (string) $order['full_number'],
        'issue_date' => (string) $order['issue_date'],
        'due_date' => (string) $order['expected_date'],
        'doc_type' => 'purchase_order',
        // A cancelled order is printed marked as such (invoice.is_cancelled).
        'status' => ((string) $order['status'] === 'cancelled') ? 'cancelled' : 'issued',
        'direction' => 'purchase',
        'order_id' => 0,
        'order_number' => '',
        'parent_invoice_id' => 0,
        'currency' => (string) $order['currency'],
        'exchange_rate' => (float) $order['exchange_rate'],
        'exchange_rate_date' => erp_invoice_form_rate_origin($order)['rate_date'],
        'grand_total_base' => (int) $order['grand_total_base'],
        'is_internet_sale' => 0,
        'payment_method' => '',
        'payment_date' => '0000-00-00',
        'shipment_date' => '0000-00-00',
        'carrier_title' => '',
        'carrier_vkn' => '',
        'web_address' => '',
        'notes' => (string) $order['notes'],
        'supplier_invoice_no' => '',
        'supplier_invoice_date' => '0000-00-00',
        'subtotal' => (int) $order['subtotal'],
        'discount_total' => (int) $order['discount_total'],
        'shipping_total' => 0,
        'surcharge_total' => 0,
        'gift_card_total' => 0,
        'tax_total' => (int) $order['tax_total'],
        'tax2_total' => (int) $order['tax2_total'],
        'withholding_total' => (int) $order['withholding_total'],
        'grand_total' => (int) $order['grand_total'],
        // No copy of the account is kept on an order: it is printed with the
        // supplier as it reads today.
        'account_title' => '',
        'live_title' => (string) ($account['title'] ?? ''),
        'live_is_person' => (int) ($account['is_person'] ?? 0),
        'live_tax_number' => (string) ($account['tax_number'] ?? ''),
        'live_tax_office' => (string) ($account['tax_office'] ?? ''),
        'live_address' => (string) ($account['address'] ?? ''),
        'live_district' => (string) ($account['district'] ?? ''),
        'live_city' => (string) ($account['city'] ?? ''),
        'live_state' => (string) ($account['state'] ?? ''),
        'live_country_code' => (string) ($account['country_code'] ?? ''),
        'live_postcode' => (string) ($account['postcode'] ?? ''),
        'live_email' => (string) ($account['email'] ?? ''),
        'live_phone' => (string) ($account['phone'] ?? ''),
    );

    return array(
        'invoice' => $row,
        'items' => erp_purchase_order_lines($order),
        'title' => lang('PURCHASE ORDER'),
        'label' => array(
            'invoice_no' => lang('Order No'),
            'invoice_date' => lang('Order Date'),
            'due_date' => lang('Expected delivery'),
            'bill_to' => lang('SUPPLIER'),
            'cancelled' => lang('CANCELLED'),
        ),
    );
}

/**
 * The built-in purchase order template, as shipped.
 *
 * @return string
 */
function erp_purchase_order_template()
{
    $path = PG_FUNCTIONS_DIR . '/includes/erp/templates/purchase_order.html';
    $contents = is_file($path) ? @file_get_contents($path) : false;

    return ($contents === false) ? '' : $contents;
}

/**
 * The order as a complete HTML document, in the supplier's language.
 *
 * @param int $order_id
 * @return string|false
 */
function erp_purchase_order_html($order_id)
{
    $order = erp_purchase_order($order_id);

    if ($order === null) {
        return false;
    }

    return erp_outsider_lang(erp_account_language($order['account_id']), function () use ($order) {
        $data = erp_invoice_document_data(0, erp_purchase_order_document_source($order));

        return ($data === false) ? false : erp_template_render(erp_purchase_order_template(), $data);
    });
}

/**
 * The order's file name, without the extension.
 *
 * @param array $order
 * @return string
 */
function erp_purchase_order_file_name($order)
{
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $order['full_number']);

    return (trim((string) $name, '_') !== '') ? $name : ('purchase_order_' . (int) $order['id']);
}

/**
 * What a new e-mail of the order starts with, in the supplier's language.
 *
 * @param array $order
 * @return array ['to', 'subject', 'message']
 */
function erp_purchase_order_mail_defaults($order)
{
    $to = erp_mail_paper_recipient($order['account_email'] ?? '', $order['invoice_email'] ?? '');

    return erp_outsider_lang(erp_account_language($order['account_id'] ?? 0), function () use ($order, $to) {
        $expected = ((string) $order['expected_date'] > '0000-00-00')
            ? lang(array('string' => 'We would like to receive it by {var:1}.', 'vars' => erp_document_date($order['expected_date'])))
            : '';

        return array(
            'to' => $to,
            'subject' => ORGANIZATION_NAME . ' - ' . lang('Purchase order') . ' ' . (string) $order['full_number'],
            'message' => trim(lang('Please find our purchase order attached and confirm it by replying to this e-mail.') . ' ' . $expected),
        );
    });
}

/**
 * E-mail the order, with its PDF, record it with the order and mark the
 * order sent.
 *
 * @param int    $order_id
 * @param string $to
 * @param string $subject
 * @param string $message
 * @param int    $user_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_purchase_order_mail_send($order_id, $to, $subject, $message, $user_id)
{
    $mail_id = 0;
    $fail = function ($message) use (&$mail_id) {
        if ($mail_id > 0) {
            erp_mail_settle($mail_id, false, '', $message);
        }
        return array('success' => false, 'error' => $message);
    };

    $order = erp_purchase_order($order_id);

    if ($order === null) {
        return $fail(lang('The purchase order could not be found.'));
    }

    if (($refusal = erp_purchase_order_status_refusal($order, 'sent')) !== '') {
        return $fail($refusal);
    }

    if (!function_exists('erp_mail_ready') || !erp_mail_ready()) {
        return $fail(lang('Sending documents by e-mail comes with the software update; run the update to use it.'));
    }

    $addresses = erp_mail_addresses($to);

    if ($addresses['error'] !== '') {
        return $fail($addresses['error']);
    }

    $defaults = erp_purchase_order_mail_defaults($order);
    $subject = (trim((string) $subject) !== '') ? mb_substr(trim((string) $subject), 0, 255) : $defaults['subject'];
    $message = (trim((string) $message) !== '') ? mb_substr(trim((string) $message), 0, 5000) : $defaults['message'];
    $sender = function_exists('erp_reconciliation_sender') ? erp_reconciliation_sender() : '';

    if ($sender === '') {
        return $fail(lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.'));
    }

    $mail_id = erp_mail_record('purchase_order', (int) $order['id'], 'manual', implode(', ', $addresses['addresses']), $subject, $message, $user_id);

    $html = erp_purchase_order_html((int) $order['id']);
    $pdf = ($html !== false) ? erp_invoice_pdf($html) : false;

    if ($pdf === false) {
        return $fail(lang('The PDF library is not installed.'));
    }

    $file = erp_purchase_order_file_name($order) . '.pdf';
    $body = erp_outsider_lang(erp_account_language($order['account_id']), function () use ($order, $message, $sender) {
        return erp_purchase_order_mail_html($order, $message, $sender);
    });
    $sent = email(array(
        'to' => $addresses['addresses'],
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => $sender,
        'reply_to' => $sender,
        'subject' => $subject,
        'format' => 'html',
        'body' => $body,
        'type' => 'system',
        'attachments' => array(
            array('name' => $file, 'content' => $pdf, 'type' => 'application/pdf'),
        ),
    ));

    if (!$sent) {
        $error = pg_mail_failure_sentence(lang('The e-mail could not be sent.'));
        erp_mail_settle($mail_id, false, $file, $error);
        return array('success' => false, 'error' => $error);
    }

    erp_mail_settle($mail_id, true, $file, '');
    erp_purchase_order_mark_sent((int) $order['id']);

    log_activity(lang(array(
        'string' => 'erp purchase order {var:1} was e-mailed to {var:2}',
        'vars' => array((string) $order['full_number'], implode(', ', $addresses['addresses'])),
    )), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('success' => true, 'error' => '');
}

/**
 * The e-mail itself: the covering text and the order's figures.
 *
 * @param array  $order
 * @param string $message
 * @param string $sender
 * @return string
 */
function erp_purchase_order_mail_html($order, $message, $sender)
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';
    $cell = 'font-size: 14px; padding: 4px 16px 4px 0; vertical-align: top;';
    $title = trim((string) ($order['account_title'] ?? ''));

    $rows = array(
        array(lang('Purchase order'), (string) $order['full_number']),
        array(lang('Date'), erp_document_date($order['issue_date'])),
    );

    if ((string) $order['expected_date'] > '0000-00-00') {
        $rows[] = array(lang('Expected delivery'), erp_document_date($order['expected_date']));
    }

    $rows[] = array(lang('Total'), erp_money_out_currency((int) $order['grand_total'], (string) $order['currency']));

    $output_rows = '';
    foreach ($rows as $row) {
        $output_rows .= '<tr><td style="' . $cell . ' color: #666666;">' . h($row[0]) . '</td><td style="' . $cell . ' font-weight: bold;">' . h($row[1]) . '</td></tr>';
    }

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h(lang('Purchase order')) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 640px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 16px 0;">' . h(ORGANIZATION_NAME) . ' &middot; ' . h(lang('Purchase order')) . ' ' . h((string) $order['full_number']) . '</h2>
        ' . (($title !== '') ? '<p style="' . $paragraph . '">' . h(lang(array('string' => 'Dear {var:1},', 'vars' => $title))) . '</p>' : '') . '
        <p style="' . $paragraph . '">' . nl2br(h(trim((string) $message))) . '</p>
        <table style="border-collapse: collapse; margin: 8px 0 16px 0;">' . $output_rows . '</table>
        <p style="' . $paragraph . '">' . h(lang('If you have a question about this order, simply reply to this e-mail.')) . '</p>
        <p style="' . $paragraph . '">' . h(ORGANIZATION_NAME) . (($sender !== '') ? '<br>' . h($sender) : '') . '</p>
    </div>
</body>
</html>';
}

/**
 * The purchase orders for the list, newest first.
 *
 * @param array $filters  status (a key of erp_purchase_order_statuses(), 'waiting' for
 *                        open, sent and partial, or ''), search, account_id, limit
 * @return array
 */
function erp_purchase_order_rows($filters = array())
{
    if (!erp_purchase_orders_ready()) {
        return array();
    }

    $where = array('1 = 1');
    $status = (string) ($filters['status'] ?? '');

    if ($status === 'waiting') {
        $where[] = "o.status IN ('open', 'sent', 'partial')";
    } elseif (array_key_exists($status, erp_purchase_order_statuses())) {
        $where[] = "o.status = '" . escape($status) . "'";
    }

    if ((int) ($filters['account_id'] ?? 0) > 0) {
        $where[] = "o.account_id = '" . (int) $filters['account_id'] . "'";
    }

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $like = "'%" . escape(addcslashes($search, '%_\\')) . "%'";
        $where[] = "(o.full_number LIKE " . $like . " OR a.title LIKE " . $like . ")";
    }

    return (array) db_items("SELECT o.id, o.full_number, o.account_id, o.issue_date, o.expected_date, o.currency, o.grand_total,
            o.status, o.sent_at, a.title AS account_title
        FROM erp_purchase_orders o
        LEFT JOIN erp_accounts a ON a.id = o.account_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY o.id DESC
        LIMIT " . max(1, min(1000, (int) ($filters['limit'] ?? 300))));
}

/**
 * How many orders are still waiting for goods: open, sent or partly
 * received.
 *
 * @param int $account_id  Only this supplier's orders; 0 for all
 * @return int
 */
function erp_purchase_order_waiting_count($account_id = 0)
{
    if (!erp_purchase_orders_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM erp_purchase_orders WHERE status IN ('open', 'sent', 'partial')"
        . (((int) $account_id > 0) ? " AND account_id = '" . (int) $account_id . "'" : ''));
}

/**
 * How much the store asks a supplier for, for a product at or below its
 * minimum: one more than what is missing, as a count at the minimum is still
 * low (pg_product_stock_low()), and at least one. A product without a minimum
 * is never low, so nothing is added.
 *
 * @param int|float $minimum
 * @param int|float $current  The count on hand; may be below zero
 * @return int
 */
function erp_purchase_order_suggested_quantity($minimum, $current)
{
    $missing = (int) ceil((float) $minimum - (float) $current);

    return max(1, ((float) $minimum > 0) ? $missing + 1 : $missing);
}

/**
 * The quantities Stock Planning sends with a new order, by POST: product id
 * => whole units above 0, at most a million each and one order's lines in
 * all. Anything else (an array, a fraction, a key that is no id) is left
 * out. Pure.
 *
 * @param mixed $posted
 * @return array<int,int>
 */
function erp_purchase_order_plan_quantities($posted)
{
    $quantities = array();

    if (!is_array($posted)) {
        return $quantities;
    }

    foreach ($posted as $id => $quantity) {
        if (count($quantities) >= ERP_MANUAL_MAX_LINES) {
            break;
        }

        if (!preg_match('/^[1-9][0-9]{0,9}$/', (string) $id) || !is_scalar($quantity) || !preg_match('/^[0-9]{1,12}$/', trim((string) $quantity))) {
            continue;
        }

        $units = min(1000000, (int) trim((string) $quantity));

        if ($units > 0) {
            $quantities[(int) $id] = $units;
        }
    }

    return $quantities;
}

/**
 * A product's quantity on a new order: the one Stock Planning sent, else
 * what brings it above its minimum. Pure.
 *
 * @param array<int,int> $quantities erp_purchase_order_plan_quantities()
 * @param int $product_id
 * @param int|float $minimum
 * @param int|float $current
 * @return int
 */
function erp_purchase_order_product_quantity(array $quantities, $product_id, $minimum, $current)
{
    return isset($quantities[(int) $product_id])
        ? (int) $quantities[(int) $product_id]
        : erp_purchase_order_suggested_quantity($minimum, $current);
}

/**
 * The product ids sent with a new order: one field of ids with commas (the
 * minimum stock screen posts hundreds at a time), or the list ?products[]=
 * makes. An entry that is no id is left out; an array inside the list
 * (?products[0][]=x) cast to 1 and put product 1 on the order. Pure.
 *
 * @param mixed $sent
 * @return int[]  Each id once, in the order sent
 */
function erp_purchase_order_product_ids($sent)
{
    if (is_string($sent)) {
        $sent = explode(',', $sent);
    }

    $ids = array();
    foreach (is_array($sent) ? $sent : array() as $id) {
        if (is_scalar($id) && ((int) $id > 0)) {
            $ids[(int) $id] = (int) $id;
        }
    }

    return array_values($ids);
}

/**
 * The products that go on one order, and the ones left for the next: an
 * order holds ERP_MANUAL_MAX_LINES lines. Pure.
 *
 * @param int[] $ids  erp_purchase_order_product_ids()
 * @return array{lines:int[],rest:int[]}
 */
function erp_purchase_order_product_split(array $ids)
{
    return array(
        'lines' => array_slice($ids, 0, ERP_MANUAL_MAX_LINES),
        'rest' => array_slice($ids, ERP_MANUAL_MAX_LINES),
    );
}

/**
 * Editor rows for a new order from products (the minimum stock screen, or
 * Stock Planning with its quantities): the quantity, the last purchase
 * price and the product's own tax rate, or the store's default. The
 * operator checks the figures before saving. The price is a cost in the home
 * currency, so an order in another one leaves it to be typed; the product goes
 * with the row, and the editor treats it as a product picked there.
 *
 * @param array $product_ids
 * @param array<int,int> $quantities erp_purchase_order_plan_quantities(); a
 *                       product without one is brought above its minimum
 * @param bool  $in_base the order is in the home currency
 * @return array  Rows shaped like erp_purchase_order_editor_rows()
 */
function erp_purchase_order_rows_for_products($product_ids, array $quantities = array(), $in_base = true)
{
    $split = erp_purchase_order_product_split(erp_purchase_order_product_ids((array) $product_ids));
    $ids = $split['lines'];

    if (empty($ids)) {
        return array();
    }

    $minimums = function_exists('erp_stock_minimums_ready') && erp_stock_minimums_ready();

    $found = array();
    foreach ((array) db_items("SELECT p.*, " . ($minimums ? erp_stock_minimum_columns_sql() : '0 AS min_quantity')
        . " FROM products p" . ($minimums ? " LEFT JOIN erp_stock_minimums m ON m.product_id = p.id" : '') . " WHERE p.id IN (" . implode(', ', $ids) . ")") as $row) {
        $found[(int) $row['id']] = $row;
    }

    $rows = array();
    foreach ($ids as $id) {
        if (!isset($found[$id])) {
            continue;
        }

        $product = erp_product_for_line($found[$id]);
        $current = ((int) ($found[$id]['inventory'] ?? 0) === 1) ? (int) $found[$id]['inventory_quantity'] : 0;

        $rows[] = array(
            'product_id' => $id,
            'product_name' => (string) $product['name'],
            'description' => (string) $product['name'],
            'quantity' => erp_purchase_order_product_quantity($quantities, $id, $minimums ? erp_stock_order_need($found[$id]) : 0, $current),
            'unit_code' => 'C62',
            'unit_price' => $in_base ? (is_array($product['cost']) ? (int) $product['cost']['last'] : 0) : '',
            'tax_rate' => (float) $product['tax_rate'],
            'source_line' => '',
            'picked' => $product,
        ) + (($in_base && isset($product['cost']['last_exact'])) ? array('unit_price_fine' => erp_price_pair($product['cost']['last_exact'])['fine']) : array());
    }

    return $rows;
}

/**
 * The order's lines against what has come: per line what was ordered, what
 * the issued purchase invoices brought, what is on drafts made from the
 * order, and what a new draft would ask for.
 *
 * @param array $lines     erp_purchase_order_lines()
 * @param array $received  key => quantity, from erp_purchase_order_quantities()
 * @param array $drafted   key => quantity, the same
 * @param array $instead   key => what came instead, the same
 * @return array  One row per line, in order: source_line, line_no,
 *                description, product_id, ordered, received, drafted,
 *                remaining (not received and not on a draft), open (not
 *                received), instead (the other products among the received)
 */
function erp_purchase_order_progress($lines, $received = array(), $drafted = array(), $instead = array())
{
    $rows = array();

    foreach (array_values((array) $lines) as $index => $line) {
        $key = strtolower(erp_source_line_key($line['source_line'] ?? ''));
        $ordered = round((float) ($line['quantity'] ?? 0), 4);
        $in = ($key !== '') ? round((float) ($received[$key] ?? 0), 4) : 0.0;
        $on_drafts = ($key !== '') ? round((float) ($drafted[$key] ?? 0), 4) : 0.0;

        $rows[] = array(
            'source_line' => $key,
            'line_no' => (int) ($line['line_no'] ?? ($index + 1)),
            'description' => (string) ($line['description'] ?? ''),
            'product_id' => (int) ($line['product_id'] ?? 0),
            'ordered' => $ordered,
            'received' => $in,
            'drafted' => $on_drafts,
            'remaining' => max(0.0, round($ordered - $in - $on_drafts, 4)),
            'open' => max(0.0, round($ordered - $in, 4)),
            'instead' => ($key !== '') ? array_values((array) ($instead[$key] ?? array())) : array(),
        );
    }

    return $rows;
}

/**
 * Where the goods stand: 'none' before anything has come, 'partial' once
 * something has, 'received' when every line has come in full (more than was
 * ordered counts as in full).
 *
 * @param array $progress  erp_purchase_order_progress()
 * @return string  none | partial | received
 */
function erp_purchase_order_receipt_state($progress)
{
    $counted = 0;
    $any = false;
    $all = true;

    foreach ((array) $progress as $row) {
        if ((float) $row['ordered'] <= 0) {
            continue;
        }

        $counted++;

        if ((float) $row['received'] > 0) {
            $any = true;
        }
        if ((float) $row['received'] < (float) $row['ordered']) {
            $all = false;
        }
    }

    if ($counted === 0) {
        return 'none';
    }

    return $all ? 'received' : ($any ? 'partial' : 'none');
}

/**
 * The product each of the order's lines asks for, by the line's key; a line
 * typed without a product is left out. Pure.
 *
 * @param array $lines  erp_purchase_order_lines()
 * @return array<string,int>
 */
function erp_purchase_order_ordered_ids($lines)
{
    $ordered = array();

    foreach ((array) $lines as $line) {
        $key = strtolower(erp_source_line_key($line['source_line'] ?? ''));

        if (($key !== '') && ((int) ($line['product_id'] ?? 0) > 0)) {
            $ordered[$key] = (int) $line['product_id'];
        }
    }

    return $ordered;
}

/**
 * Add up invoice lines tied to an order, per order line. A line with
 * another product than the order's counts as erp_source_line_counts() says;
 * one that came and counts is also named under 'instead'. Pure.
 *
 * @param array $lines  erp_purchase_order_lines()
 * @param array $rows   source_line, product_id, description, unit_code,
 *                      is_draft, quantity
 * @return array ['received' => key => quantity, 'drafted' => key => quantity,
 *               'instead' => key => rows of product_id, description, unit_code, quantity]
 */
function erp_purchase_order_quantities_of($lines, $rows)
{
    $quantities = array('received' => array(), 'drafted' => array(), 'instead' => array());
    $ordered = erp_purchase_order_ordered_ids($lines);

    foreach ((array) $rows as $row) {
        $tie = erp_source_line_read($row['source_line']);
        $key = strtolower($tie['key']);
        $issued = ((int) $row['is_draft'] !== 1);
        $ordered_id = $ordered[$key] ?? 0;
        $product_id = (int) $row['product_id'];

        if (!erp_source_line_counts($ordered_id, $product_id, $tie['answer'], $issued)) {
            continue;
        }

        $bucket = $issued ? 'received' : 'drafted';
        $quantities[$bucket][$key] = round(($quantities[$bucket][$key] ?? 0) + (float) $row['quantity'], 4);

        if ($issued && erp_source_line_other_product($ordered_id, $product_id)) {
            $unit = (string) $row['unit_code'];
            $came = $quantities['instead'][$key][$product_id . ' ' . $unit] ?? array(
                'product_id' => $product_id,
                'description' => (string) $row['description'],
                'unit_code' => $unit,
                'quantity' => 0.0,
            );
            $came['quantity'] = round($came['quantity'] + (float) $row['quantity'], 4);
            $quantities['instead'][$key][$product_id . ' ' . $unit] = $came;
        }
    }

    return $quantities;
}

/**
 * The quantities the purchase invoices made from the order carry, per order
 * line. Received: issued purchase invoices (paid or not); a cancelled one
 * counts for nothing and a return is not looked at. On drafts: the drafts
 * made from the order, not yet issued.
 *
 * @param int        $order_id
 * @param array|null $lines  erp_purchase_order_lines() when already read
 * @return array  erp_purchase_order_quantities_of()
 */
function erp_purchase_order_quantities($order_id, $lines = null)
{
    $quantities = erp_purchase_order_quantities_of(array(), array());

    if (!erp_purchase_orders_ready() || !erp_invoice_lines_have_source() || ((int) $order_id <= 0)) {
        return $quantities;
    }

    if ($lines === null) {
        $lines = erp_purchase_order_lines(array('line_data' => db_value("SELECT line_data FROM erp_purchase_orders WHERE id = '" . (int) $order_id . "' LIMIT 1")));
    }

    $rows = (array) db_items("SELECT it.source_line, it.product_id, it.unit_code, MIN(it.description) AS description,
            IF(i.status = 'draft', 1, 0) AS is_draft, SUM(it.quantity) AS quantity
        FROM erp_invoices i
        INNER JOIN erp_invoice_items it ON it.invoice_id = i.id
        WHERE i.purchase_order_id = '" . (int) $order_id . "'
            AND i.direction = 'purchase'
            AND i.doc_type = 'invoice'
            AND i.status <> 'cancelled'
            AND it.source_line <> ''
        GROUP BY it.source_line, it.product_id, it.unit_code, is_draft");

    return erp_purchase_order_quantities_of($lines, $rows);
}

/**
 * The order's lines with what has come against each of them.
 *
 * @param array $order  From erp_purchase_order()
 * @return array  erp_purchase_order_progress()
 */
function erp_purchase_order_order_progress($order)
{
    $lines = erp_purchase_order_lines($order);
    $quantities = erp_purchase_order_quantities((int) $order['id'], $lines);

    return erp_purchase_order_progress($lines, $quantities['received'], $quantities['drafted'], $quantities['instead']);
}

/**
 * The purchase invoices and drafts made from the order, newest first.
 *
 * @param int $order_id
 * @return array
 */
function erp_purchase_order_invoices($order_id)
{
    if (!erp_purchase_orders_ready() || ((int) $order_id <= 0)) {
        return array();
    }

    return (array) db_items("SELECT id, full_number, status, issue_date, supplier_invoice_no, currency, grand_total
        FROM erp_invoices
        WHERE purchase_order_id = '" . (int) $order_id . "' AND direction = 'purchase' AND doc_type = 'invoice'
        ORDER BY id DESC
        LIMIT 200");
}

/**
 * Read the order's status again from its purchase invoices: received in
 * full, partly, or nothing yet (open, or sent once it went). A cancelled
 * order stays cancelled. Announces erp.purchase_order.received the moment
 * the last of the goods comes in.
 *
 * @param int $order_id
 * @return string  The status now, '' when there is no such order
 */
function erp_purchase_order_refresh($order_id)
{
    $order = erp_purchase_order($order_id);

    if ($order === null) {
        return '';
    }

    $status = (string) $order['status'];

    if ($status === 'cancelled') {
        return $status;
    }

    $state = erp_purchase_order_receipt_state(erp_purchase_order_order_progress($order));
    $to = ($state === 'none') ? (((int) $order['sent_at'] > 0) ? 'sent' : 'open') : $state;

    // The quantities came or went even when the status stays: a client that
    // follows changes by updated_at reads the order again.
    if ($to === $status) {
        db("UPDATE erp_purchase_orders SET updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $order['id'] . "'");
        return $status;
    }

    // Guarded on the status read above: of two requests that both see the
    // last goods come in, one moves the order and announces it.
    db("UPDATE erp_purchase_orders SET status = '" . escape($to) . "', updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $order['id'] . "' AND status = '" . escape($status) . "'");

    if (($to === 'received') && (mysqli_affected_rows(db::$con) > 0)) {
        erp_event_purchase_order((int) $order['id'], 'erp.purchase_order.received');
    }

    return $to;
}

/**
 * The invoice lines whose tie to the order an issue empties: a wrong
 * delivery, and another product nobody was asked about. Pure.
 *
 * @param array $lines  erp_purchase_order_lines()
 * @param array $rows   The invoice's lines: id, source_line, product_id
 * @return int[]  Their ids
 */
function erp_purchase_order_loose_lines($lines, $rows)
{
    $ordered = erp_purchase_order_ordered_ids($lines);
    $loose = array();

    foreach ((array) $rows as $row) {
        $tie = erp_source_line_read($row['source_line']);

        if (!erp_source_line_counts($ordered[strtolower($tie['key'])] ?? 0, (int) $row['product_id'], $tie['answer'], false)) {
            $loose[] = (int) $row['id'];
        }
    }

    return $loose;
}

/**
 * On the issue of a purchase invoice made from an order, let go of the lines
 * that do not deliver what the order asked for (erp_purchase_order_loose_lines()).
 *
 * @param int $invoice_id
 * @param int $order_id
 * @return void
 */
function erp_purchase_order_settle_lines($invoice_id, $order_id)
{
    $order = erp_invoice_lines_have_source() ? erp_purchase_order($order_id) : null;

    if ($order === null) {
        return;
    }

    $loose = erp_purchase_order_loose_lines(erp_purchase_order_lines($order), (array) db_items("SELECT id, source_line, product_id
        FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice_id . "' AND source_line <> ''"));

    if (!empty($loose)) {
        db("UPDATE erp_invoice_items SET source_line = '' WHERE id IN (" . implode(',', $loose) . ")");
    }
}

/**
 * Products by id as a person tells them apart: the name, and the code behind
 * it where the two differ (variants often share a name).
 *
 * @param int[] $product_ids
 * @return array<int,string>
 */
function erp_purchase_order_product_labels($product_ids)
{
    $ids = array_filter(array_unique(array_map('intval', (array) $product_ids)));
    $labels = array();

    if (!empty($ids)) {
        foreach ((array) db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $title = trim((string) $row['short_description']);
            $code = trim((string) $row['name']);
            $labels[(int) $row['id']] = (($title === '') || ($title === $code)) ? $code : ($title . ' (' . $code . ')');
        }
    }

    return $labels;
}

/**
 * After a purchase invoice was issued or cancelled (erp_event_invoice()):
 * the order it was made from, if any, reads its status again.
 *
 * @param int $invoice_id
 * @return void
 */
function erp_purchase_order_refresh_for_invoice($invoice_id)
{
    if (!erp_purchase_orders_ready()) {
        return;
    }

    $invoice = db_item("SELECT purchase_order_id, status FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");
    $order_id = is_array($invoice) ? (int) $invoice['purchase_order_id'] : 0;

    if ($order_id > 0) {
        if (!in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
            erp_purchase_order_settle_lines((int) $invoice_id, $order_id);
        }

        erp_purchase_order_refresh($order_id);
    }
}

/**
 * Why no purchase invoice draft can be made from the order now, or '' when
 * one can: a cancelled order, one that has come in full, or one whose every
 * line is already on an invoice or a draft.
 *
 * @param array $order     From erp_purchase_order()
 * @param array $progress  erp_purchase_order_order_progress()
 * @return string
 */
function erp_purchase_order_invoice_refusal($order, $progress)
{
    if ((string) $order['status'] === 'cancelled') {
        return lang('A cancelled purchase order is not invoiced. Open it again first.');
    }

    if ((string) $order['status'] === 'received') {
        return lang('Everything on the purchase order has come in.');
    }

    foreach ((array) $progress as $row) {
        if ((float) $row['remaining'] > 0) {
            return '';
        }
    }

    return lang('Every line of the purchase order is already on a purchase invoice or a draft.');
}

/**
 * The purchase invoice draft an order becomes, as erp_invoice_draft_save()
 * takes it: what has not come and is on no draft yet, dated today.
 *
 * @param array $order     From erp_purchase_order()
 * @param array $progress  erp_purchase_order_order_progress()
 * @param int   $user_id
 * @return array
 */
function erp_purchase_order_invoice_data($order, $progress, $user_id)
{
    $lines = array();

    foreach (array_values(erp_purchase_order_lines($order)) as $index => $line) {
        $remaining = (float) ($progress[$index]['remaining'] ?? 0);

        if ($remaining <= 0) {
            continue;
        }

        $lines[] = erp_price_fine_of($line, 'unit_price') + array(
            'product_id' => (int) ($line['product_id'] ?? 0),
            'description' => (string) ($line['description'] ?? ''),
            'quantity' => $remaining,
            'unit_code' => (string) ($line['unit_code'] ?? 'C62'),
            'unit_price' => (int) ($line['unit_price'] ?? 0),
            'discount_rate' => (float) ($line['discount_rate'] ?? 0),
            'tax_rate' => (float) ($line['tax_rate'] ?? 0),
            'tax2_rate' => (float) ($line['tax2_rate'] ?? 0),
            'withholding_code' => (string) ($line['withholding_code'] ?? ''),
            'withholding_rate' => (float) ($line['withholding_rate'] ?? 0),
            'source_line' => (string) ($line['source_line'] ?? ''),
            'on_behalf' => erp_on_behalf_marked($line) ? 1 : 0,
        );
    }

    $data = array(
        'direction' => 'purchase',
        'account_id' => (int) $order['account_id'],
        'issue_date' => date('Y-m-d'),
        'due_date' => '',
        'currency' => (string) $order['currency'],
        'supplier_invoice_no' => '',
        'supplier_invoice_date' => '',
        'series' => defined('ERP_DEFAULT_SERIES') ? ERP_DEFAULT_SERIES : 'PGF',
        'created_by' => (int) $user_id,
        'lines' => $lines,
        'purchase_order_id' => (int) $order['id'],
    );

    // A foreign-currency bill at today's recorded rate; without one the
    // draft is saved with none and asks for it when issued.
    if (strtoupper((string) $order['currency']) !== erp_base_currency()) {
        $recorded = erp_fx_rate_for((string) $order['currency'], date('Y-m-d'));
        $data['exchange_rate'] = is_array($recorded) ? $recorded['rate'] : 0;
        $data['exchange_rate_date'] = is_array($recorded) ? $recorded['rate_date'] : date('Y-m-d');
        $data['exchange_rate_source'] = is_array($recorded) ? $recorded['source'] : '';
    }

    $reference = lang(array('string' => 'Purchase order {var:1}', 'vars' => (string) $order['full_number']));
    $data['notes'] = trim(trim((string) $order['notes']) . "\n" . $reference);

    return $data;
}

/**
 * Make a purchase invoice draft from the order, for what has not come yet
 * and is not already on a draft: the order's prices, today's date, the
 * account's payment term. Repeatable, one draft per delivery. Stock and cost
 * move when the draft is issued, as with any purchase invoice.
 *
 * @param int $order_id
 * @param int $user_id
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string]
 */
function erp_purchase_order_to_invoice($order_id, $user_id)
{
    $fail = function ($message) {
        return array('success' => false, 'invoice_id' => 0, 'error' => $message);
    };

    // What is left is read with the order's row locked and the draft written
    // before the lock goes: of two presses at once the second waits, then
    // finds the goods on the first one's draft, rather than drafting them
    // again and receiving them twice once both are issued.
    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $refuse = function ($message) use ($fail) {
        erp_tx_rollback();

        return $fail($message);
    };

    if (!is_array(db_item("SELECT id FROM erp_purchase_orders WHERE id = '" . (int) $order_id . "' LIMIT 1 FOR UPDATE"))) {
        return $refuse(lang('The purchase order could not be found.'));
    }

    $order = erp_purchase_order($order_id);

    if ($order === null) {
        return $refuse(lang('The purchase order could not be found.'));
    }

    $progress = erp_purchase_order_order_progress($order);

    if (($refusal = erp_purchase_order_invoice_refusal($order, $progress)) !== '') {
        return $refuse($refusal);
    }

    $saved = erp_invoice_draft_save(erp_purchase_order_invoice_data($order, $progress, $user_id), 0);

    if (empty($saved['success'])) {
        // A refusal inside the draft's own transaction has rolled it back.
        if (erp_tx_depth() > 0) {
            erp_tx_rollback();
        }

        return $fail((string) $saved['error']);
    }

    // What is on drafts is part of the order as it is read; a client that
    // follows changes by updated_at sees it.
    if (erp_query("UPDATE erp_purchase_orders SET updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $order['id'] . "'") === false) {
        return $refuse(erp_db_error());
    }

    erp_event_purchase_order((int) $order['id'], 'erp.purchase_order.invoiced');

    if (!erp_tx_commit()) {
        return $refuse(erp_db_error());
    }

    return array('success' => true, 'invoice_id' => (int) $saved['invoice_id'], 'error' => '');
}

/**
 * How many orders still waiting for goods are past the day they were
 * expected.
 *
 * @return int
 */
function erp_purchase_order_late_count()
{
    if (!erp_purchase_orders_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM erp_purchase_orders
        WHERE status IN ('open', 'sent', 'partial') AND expected_date > '0000-00-00' AND expected_date < '" . escape(date('Y-m-d')) . "'");
}
