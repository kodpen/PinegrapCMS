<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The fee of a submission typed in by staff (add_submitted_form.php) for a
 * designed form with a fee: its order is written as an unpaid offline
 * payment, whatever the form offers a visitor, so the record counts as
 * unpaid and "Record an offline payment" can record the money.
 *
 * The fee's rules and the order's columns are the visitor's
 * (form_payments.php); only the payment method is not asked for.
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
 * The fee setting of a form staff type a submission into, null when the form
 * has none or Commerce is off.
 *
 * @param int $page_id
 * @return array|null pg_form_payment_settings()
 */
function pg_typed_fee_settings($page_id)
{
    return (defined('ECOMMERCE') && (ECOMMERCE == true)) ? pg_form_payment_settings((int) $page_id) : null;
}

/**
 * The fee a typed submission owes. Pure. As pg_form_fee(), but the order may
 * always be paid offline, and a figure typed as 0 is a fee nobody owes; one
 * left empty is still refused, or a fee would be lost unseen.
 *
 * @param array|null $settings pg_typed_fee_settings()
 * @param array      $values   the answers by field name
 * @return array|null pg_form_fee()
 */
function pg_typed_fee_owed($settings, $values)
{
    $fee = pg_form_fee($settings, $values);

    if ($fee === null) {
        return null;
    }

    if (!$fee['ok'] && ($fee['error'] === 'no_amount')) {
        $raw = $values[$settings['amount_field']] ?? '';
        $raw = (is_array($raw) && (count($raw) === 1)) ? reset($raw) : $raw;

        if (is_scalar($raw) && (preg_match('/^0+([.,]0+)?\z/', trim((string) $raw)) === 1)) {
            return null;
        }
    }

    $fee['offline'] = 1;

    return $fee;
}

/**
 * Checks the fee of a typed submission before anything is stored: a refused
 * amount marks its field.
 *
 * @param object $liveform
 * @param int    $page_id
 * @param array  $fields  the fields the record is written for (id, name)
 * @return array|null the fee owed, null for none
 */
function pg_typed_fee_check($liveform, $page_id, $fields)
{
    $settings = pg_typed_fee_settings($page_id);

    if ($settings === null) {
        return null;
    }

    $values = array();
    $ids = array();
    $answers = array();

    foreach ((array) $fields as $field) {
        $answers[$field['id']] = $liveform->get_field_value($field['id']);
        $values[$field['name']] = $answers[$field['id']];
        $ids[$field['name']] = $field['id'];
    }

    // A question the form's rules hide for these answers is not asked here
    // either (pg_submitted_form_create_check()), so its fee is not owed.
    if (pg_form_fee_unasked($settings, $fields, $answers, pg_submitted_form_rule_hidden($page_id, 0, $answers))) {
        return null;
    }

    $fee = pg_typed_fee_owed($settings, $values);

    if ($fee === null) {
        return null;
    }

    if (!$fee['ok']) {
        $liveform->mark_error($ids[$settings['amount_field']] ?? '_error', h(pg_form_payment_amount_message($fee['error'], $fee['typed'] ?? null)));

        return $fee;
    }

    // Nothing is priced while the shop's amounts move to another base
    // currency, or at an amount the screen did not show.
    $refusal = pg_base_move_form_refusal($page_id, '');

    if ($refusal !== '') {
        $liveform->mark_error('_error', h($refusal));
    }

    return $fee;
}

/**
 * The payer of a typed submission as a contacts row, from the answers of the
 * fields connected to the contact. Pure. The address is the connected one,
 * else the form's only e-mail address field; never the member of staff's,
 * who is the record's submitter.
 *
 * @param array $answers rows of the record: contact_field, type, data
 * @return array for pg_form_payment_contact()
 */
function pg_typed_fee_payer($answers)
{
    $payer = array();
    $emails = array();

    foreach ((array) $answers as $answer) {
        $column = (string) ($answer['contact_field'] ?? '');
        $data = trim((string) ($answer['data'] ?? ''));

        // 'id' would name a contact, and no field is connected to it.
        if (pg_cf_contact_column($column) && ($column !== 'id') && ($data !== '') && !isset($payer[$column])) {
            $payer[$column] = $data;
        }

        if (($answer['type'] ?? '') === 'email address') {
            $emails[] = $data;
        }
    }

    if (!isset($payer['email_address'])) {
        $payer['email_address'] = pg_cf_record_submitter_address('', '', $emails);
    }

    return $payer;
}

/**
 * The answers of a record the payer is read from.
 *
 * @param int   $record_id forms.id
 * @param array $given     field id => the value about to be saved, over the
 *                         stored one
 * @return array rows: form_field_id, contact_field, type, data
 */
function pg_typed_fee_answers($record_id, array $given = array())
{
    $rows = (array) db_items(
        "SELECT form_data.form_field_id, form_fields.contact_field, form_fields.type, form_data.data
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . (int) $record_id . "'
        ORDER BY form_fields.sort_order, form_data.id");

    return $given ? pg_typed_fee_answers_given($rows, (array) db_items(
        "SELECT form_fields.id, form_fields.contact_field, form_fields.type
        FROM form_fields
        INNER JOIN forms ON forms.page_id = form_fields.page_id
        WHERE forms.id = '" . (int) $record_id . "'
        ORDER BY form_fields.sort_order, form_fields.id"), $given) : $rows;
}

/**
 * The rows pg_typed_fee_answers() reads once $given is saved: a value takes
 * the place of its field's first row, or is a row of its own. Pure.
 *
 * @param array $rows   form_field_id, contact_field, type, data
 * @param array $fields the form's fields in their order: id, contact_field, type
 * @param array $given  field id => value, a list for a choice of several
 * @return array rows
 */
function pg_typed_fee_answers_given(array $rows, array $fields, array $given)
{
    $stored = array();
    $out = array();

    foreach ($rows as $row) {
        $stored[(int) $row['form_field_id']][] = $row;
    }

    foreach ($fields as $field) {
        $id = (int) $field['id'];
        $own = $stored[$id] ?? array();

        if (isset($given[$id])) {
            $new = array();

            foreach ((array) $given[$id] as $value) {
                $new[] = array('form_field_id' => $id, 'contact_field' => $field['contact_field'], 'type' => $field['type'], 'data' => (string) $value);
            }

            $own = is_array($given[$id]) ? $new : array_merge($new, array_slice($own, 1));
        }

        $out = array_merge($out, $own);
    }

    return $out;
}

/**
 * Whether the fee order pg_typed_fee_write() would write for a record
 * e-mails its payer the page of the fee's product, as
 * pg_order_complete_line_email_page() sends it when the order is completed,
 * before the money is recorded. Nothing is written or logged.
 *
 * @param int   $record_id forms.id
 * @param array $fee       an accepted fee that is owed
 * @param array $given     as pg_typed_fee_answers()
 * @return bool
 */
function pg_typed_fee_mails_page($record_id, array $fee, array $given = array())
{
    $page_id = (int) db_value("SELECT email_page FROM products WHERE id = '" . (int) ($fee['product_id'] ?? 0) . "' LIMIT 1");

    return ($page_id > 0) && (trim((string) pg_typed_fee_payer(pg_typed_fee_answers($record_id, $given))['email_address']) !== '')
        && pg_order_mail_page_kept($page_id);
}

/**
 * What the fee order of a typed submission is completed with. Pure. The
 * order holds nothing the payer accepted, so no legal document is kept, and
 * it opens no account; the receipt goes only when asked for.
 *
 * @param array  $order   the orders row
 * @param array  $charged pg_order_lines_charged()
 * @param array  $lines   pg_order_lines_sql() rows
 * @param array  $user    id, username of the member of staff
 * @param array  $receipt the receipt's settings, array() for none
 * @param int    $now
 * @param bool   $page_column orders.checkout_page_id exists
 * @return array values, context for pg_order_complete()
 */
function pg_typed_fee_completion($order, $charged, $lines, $user, $receipt, $now, $page_column)
{
    $order['payment_method'] = 'Offline Payment';
    $order['transaction_id'] = '';

    return array(
        'values'  => pg_order_payment_completion_values($order, 'paid', $now, '', '', null, $page_column),
        'context' => array(
            'lines'              => $lines,
            'order'              => array_intersect_key($order, array_flip(array(
                'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
                'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
                'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
                'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'))),
            'contact_id'         => 0,
            'reference_code'     => (string) ($order['reference_code'] ?? ''),
            'receipt'            => $receipt,
            'recurring_products' => $charged['recurring'],
            'created_user_id'    => (int) $user['id'],
            'actor'              => (string) $user['username'],
            'legal_acceptance'   => array('ip' => '', 'user_agent' => '', 'at' => $now, 'language' => '', 'shown' => false),
        ),
    );
}

/**
 * Writes the fee order of a typed submission just saved and completes it as
 * an unpaid offline payment.
 *
 * @param int   $record_id forms.id
 * @param array $fee       pg_typed_fee_check()
 * @param array $user      id, username of the member of staff
 * @param bool  $receipt   whether the payer gets the order's receipt
 * @return bool false when the record is left without a payment to record
 */
function pg_typed_fee_write($record_id, $fee, $user, $receipt)
{
    $record_id = (int) $record_id;
    $answers = pg_typed_fee_answers($record_id);

    // No user: the order would stand among the member of staff's own.
    $order_id = pg_form_payment_order_write($record_id, $fee, pg_form_payment_contact(pg_typed_fee_payer($answers), '', 0));
    $order = ($order_id > 0) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    if (!is_array($order)) {
        return false;
    }

    $result = db_q(pg_order_lines_sql(), array((string) $order_id)) or output_error('Query failed.');
    $lines = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $lines[] = $row;
    }

    $now = time();
    $charged = pg_order_lines_charged($lines, date('Y-m-d'), false);

    // The payer reads the site's language, not the panel's.
    $order_number = pg_order_mail_lang(array(), function () use ($order_id, $order, $charged, $lines, $user, $receipt, $now) {
        $settings = pg_order_payment_page_settings(null);
        $completion = pg_typed_fee_completion($order, $charged, $lines, $user, $receipt ? $settings['receipt'] : array(), $now, pg_schema_has('orders', 'checkout_page_id'));

        return pg_order_complete($order_id, $completion['values'], array(), $completion['context']);
    });

    return $order_number !== null;
}

/**
 * The line that names the fee on the screen before the save. Pure but for
 * lang() and the site's currency.
 *
 * @param array $settings pg_typed_fee_settings()
 * @return string HTML
 */
function pg_typed_fee_text($settings)
{
    return _pg_form_payment_amount_html($settings) . ' · ' . h(lang('saved as unpaid'));
}
