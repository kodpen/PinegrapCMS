<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A custom form saved for later and finished by its sender: once, it gives
 * what the form gives when it is sent in one go (pg_form_gives()), it asks for
 * the form's fee, and its Submitted Date is the day of the finish. Whether a record was sent or
 * finished before is read from the lines its status changes leave in the
 * audit trail.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_submission_fee.php');

/**
 * Whether the person saving a record is its sender: the user it was saved for
 * later by, on the site. Whoever manages the form's records is staff, also on
 * a record of their own. Pure.
 *
 * @param bool $manager   manages the form's records
 * @param mixed $user_id  the person saving
 * @param mixed $sender_id forms.user_id
 * @return bool
 */
function pg_form_finish_by_sender($manager, $user_id, $sender_id)
{
    return !$manager && ((int) $user_id > 0) && ((int) $user_id === (int) $sender_id);
}

/**
 * The signature fields the sender of a form saved for later may still sign:
 * they left the field empty, and nobody else signs for them. A signature
 * given is never offered again. Pure.
 *
 * @param array $fields    form_fields rows: id, type, office_use_only
 * @param mixed $complete  forms.complete
 * @param mixed $user_id   the person at the form
 * @param mixed $sender_id forms.user_id
 * @param array $signed    ids of the fields that hold a signature
 * @return array field ids
 */
function pg_form_finish_unsigned(array $fields, $complete, $user_id, $sender_id, array $signed)
{
    $open = array();

    if (!empty($complete) || !pg_form_finish_by_sender(false, $user_id, $sender_id)) {
        return $open;
    }

    $signed = array_map('intval', $signed);

    foreach ($fields as $field) {
        if (($field['type'] === 'signature') && empty($field['office_use_only']) && !in_array((int) $field['id'], $signed, true)) {
            $open[] = (int) $field['id'];
        }
    }

    return $open;
}

/**
 * pg_form_finish_unsigned() of a stored record.
 *
 * @param int   $form_id
 * @param array $fields    form_fields rows: id, type, office_use_only
 * @param mixed $complete  forms.complete
 * @param mixed $user_id   the person at the form
 * @param mixed $sender_id forms.user_id
 * @return array field ids
 */
function pg_form_finish_to_sign($form_id, array $fields, $complete, $user_id, $sender_id)
{
    if (!in_array('signature', array_column($fields, 'type'), true) || !pg_signature_ready()) {
        return array();
    }

    return pg_form_finish_unsigned($fields, $complete, $user_id, $sender_id,
        (array) db_values("SELECT form_field_id FROM form_signatures WHERE form_id = '" . (int) $form_id . "'"));
}

/**
 * Stores what the sender signed on the form they come back to, once its
 * answers are stored: the signature covers them (pg_signature_store_pending()).
 *
 * @param object $liveform
 * @param int    $form_id
 * @param int    $page_id
 * @param array  $fields  form_fields rows: id, name, label, type
 * @param array  $to_sign pg_form_finish_to_sign()
 * @return void
 */
function pg_form_finish_sign($liveform, $form_id, $page_id, array $fields, array $to_sign)
{
    $pending = array();

    foreach ($fields as $field) {
        if (!in_array((int) $field['id'], $to_sign, true)) {
            continue;
        }

        $png = pg_signature_png_from_data_url($liveform->get_field_value($field['id']));

        if ($png === false) {
            continue;
        }

        // The form may have got the field since the draft was saved.
        if (!db_value("SELECT COUNT(*) FROM form_data WHERE (form_id = '" . (int) $form_id . "') AND (form_field_id = '" . (int) $field['id'] . "')")) {
            db_q("INSERT INTO form_data (form_id, form_field_id, file_id, data, name, type) VALUES (?, ?, 0, '', ?, 'standard')",
                array((string) $form_id, (string) $field['id'], (string) $field['name']));
        }

        $pending[] = array(
            'field_id' => $field['id'],
            'label'    => $field['label'],
            'png'      => $png,
            'strokes'  => pg_signature_clean_strokes($liveform->get_field_value($field['id'] . '_strokes')),
        );
    }

    pg_signature_store_pending($form_id, $page_id, $pending);
}

/**
 * Keeps a change of a record's status in the audit trail, which says later
 * whether the record had been sent (pg_form_finish_given()). Every door that
 * changes the status calls it; an unchanged status writes nothing.
 *
 * @param int    $form_id
 * @param string $reference_code
 * @param mixed  $before forms.complete before
 * @param mixed  $after  forms.complete now
 * @return bool whether a line was written
 */
function pg_form_status_keep($form_id, $reference_code, $before, $after)
{
    if (empty($before) === empty($after)) {
        return false;
    }

    return pg_audit('update', 'submitted_form', (int) $form_id,
        array('complete' => empty($before) ? 0 : 1), array('complete' => empty($after) ? 0 : 1), (string) $reference_code);
}

/**
 * Whether a record has already given what its form gives. It has when its
 * sender finished it, and when the first change of its status took it back to
 * incomplete: it was complete before anybody changed it, so it was sent in
 * one go. A draft staff completed and took back gave nothing. The two signs
 * stand for a record taken back before the lines were kept: the bell row of
 * a sent form and the membership number a form gives. Pure.
 *
 * @param array $lines audit_log rows of the record, oldest first: action, after_json
 * @param bool  $signs a bell row or a member number of the record
 * @return bool
 */
function pg_form_finish_given(array $lines, $signs)
{
    $first = null;

    foreach ($lines as $line) {
        if ($line['action'] === 'finished') {
            return true;
        }

        $after = json_decode((string) $line['after_json'], true);

        if (($first === null) && ($line['action'] === 'update') && is_array($after) && array_key_exists('complete', $after)) {
            $first = (int) $after['complete'];
        }
    }

    return ($first === 0) || $signs;
}

/**
 * pg_form_finish_given() of a stored record.
 *
 * @param int    $form_id
 * @param string $reference_code tells the record from a deleted one whose id
 *                               it has
 * @return bool
 */
function pg_form_finish_was_given($form_id, $reference_code)
{
    $form_id = (int) $form_id;
    $code = e((string) $reference_code);

    $lines = (array) db_items(
        "SELECT action, after_json FROM audit_log
        WHERE (entity_type = 'submitted_form') AND (entity_id = '" . $form_id . "')
            AND (label = '" . $code . "') AND (action IN ('finished', 'update'))
        ORDER BY id");

    $signs = ((int) db_value("SELECT COUNT(*) FROM notifications WHERE (form_id = '" . $form_id . "') AND (action = 'form_submited') AND (title = '" . $code . "')") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM contacts WHERE member_id = '" . $code . "'") > 0);

    return pg_form_finish_given($lines, $signs);
}

/**
 * Whether a record that gave its form's part before still owes the fee: its
 * order was ended when the account that sent it left it
 * (pg_record_sender_fee_end()), and no order was written since.
 *
 * @param int    $form_id
 * @param string $reference_code
 * @return bool
 */
function pg_form_finish_fee_open($form_id, $reference_code)
{
    return pg_form_payment_ready() && pg_audit_ready()
        && ((int) db_value("SELECT COUNT(*) FROM forms WHERE (id = '" . (int) $form_id . "') AND (order_id = 0) AND (paid_at = 0)") > 0)
        && ((int) db_value("SELECT COUNT(*) FROM audit_log WHERE (entity_type = 'submitted_form') AND (entity_id = '" . (int) $form_id . "')
            AND (action = 'fee_order_ended') AND (label = '" . e((string) $reference_code) . "')") > 0);
}

/**
 * Keeps that a form was saved for later with ?connect_to_contact=false in its
 * address, which the record does not hold: its finish writes nothing to the
 * sender's contact either.
 *
 * @param int    $form_id
 * @param string $reference_code
 * @param string $connect_to_contact
 * @return void
 */
function pg_form_saved_keep_connect($form_id, $reference_code, $connect_to_contact)
{
    if ($connect_to_contact === 'false') {
        pg_audit('saved_for_later', 'submitted_form', (int) $form_id, array(), array('connect_to_contact' => 'false'), (string) $reference_code);
    }
}

/**
 * The settings of a form its finish reads.
 *
 * @param int $page_id
 * @return array empty for a page that is no form
 */
function pg_form_finish_settings($page_id)
{
    return (array) db_item(
        "SELECT enabled, quiz, quiz_pass_percentage, submitter_email, contact_group_id, auto_registration,
            membership, membership_days, membership_start_page_id, offer, offer_id, offer_days, offer_eligibility,
            private, private_folder_id, private_days, private_start_page_id, "
            . (pg_fs_ready() ? 'double_opt_in' : '0 AS double_opt_in') . "
        FROM custom_form_pages
        WHERE page_id = '" . (int) $page_id . "'");
}

/**
 * Checks a sender's first finish of a record before anything is stored, as
 * custom_form.php checks a form sent in one go; whatever is refused marks its
 * error and leaves the draft as it is.
 *
 * @param object $liveform
 * @param array  $record page_id, id, reference_code, user_id (the sender)
 * @param array  $fields form_fields rows: id, name, type, contact_field, office_use_only
 * @param array  $kept   ids of the fields this save leaves as they are stored
 * @param array  $hidden pg_submitted_form_rule_hidden()
 * @return array|null fee (pg_form_fee(), null for none), outcome
 *                    (pg_cf_address_limit_outcome()) and limit; null for a
 *                    record that gave its form's part before. One that did
 *                    and still owes its fee (pg_form_finish_fee_open()) also
 *                    has fee_email, the payer's address: only the fee is asked
 */
function pg_form_finish_check($liveform, array $record, array $fields, array $kept, array $hidden)
{
    $page_id = (int) $record['page_id'];
    $check = array('fee' => null, 'outcome' => '', 'limit' => 0);

    $given = !pg_audit_ready() || pg_form_finish_was_given($record['id'], $record['reference_code']);

    if ($given && !pg_form_finish_fee_open($record['id'], $record['reference_code'])) {
        return null;
    }

    $settings = pg_form_finish_settings($page_id);

    if (!$settings || empty($settings['enabled'])) {
        return $given ? null : $check;
    }

    // A membership is for those who never had one; somebody may have become
    // a member since they saved the form.
    $member = !$given && ((int) $settings['membership'] === 1) && ((int) $settings['membership_days'] > 0);

    if ($member && ((string) db_value("SELECT contacts.member_id FROM user INNER JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id = '" . (int) $record['user_id'] . "'") !== '')) {
        $liveform->add_error(h(lang('You may not submit a membership trial form, because you are a member or have been a member.')));
    }

    $rows = (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . (int) $record['id'] . "' ORDER BY id");
    $stored = pg_cf_quiz_stored_values($fields, $rows);
    $values = array();
    $named = array();

    foreach ($fields as $field) {
        $id = $field['id'];

        if (isset($hidden[(string) $id])) {
            continue;
        }

        $values[$id] = (isset($_POST[$id]) && empty($field['office_use_only']) && !in_array($id, $kept, true))
            ? $liveform->get_field_value($id) : ($stored[(string) $id] ?? '');
        $named[$field['name']] = $id;
    }

    $fee_settings = pg_form_payment_settings($page_id);
    $check['fee'] = (($fee_settings !== null) && pg_form_fee_unasked($fee_settings, $fields, $values, $hidden))
        ? null : pg_form_finish_fee($liveform, $page_id, $values, $named);

    if ($given) {
        return ($check['fee'] === null) ? null : $check + array('fee_email' => pg_cf_submitter_address_guess($fields, $values, (string) USER_EMAIL_ADDRESS));
    }

    if ($liveform->check_form_errors() || pg_user_has_panel_access() || !pg_cf_form_writes_to_submitter($settings)) {
        return $check;
    }

    // The limits of the visitor and the domain guard a form anybody can
    // send; the finish is a signed-in person's, so the address's own counts.
    $full = array();
    $address = pg_cf_submitter_address_guess($fields, $values, (string) USER_EMAIL_ADDRESS);
    pg_cf_throttle_take(pg_cf_throttle_subjects($address, '', array('domain_hour' => 0) + pg_cf_throttle_limits_for($address, $record['user_id'])), null, $full);

    if ($full) {
        // How the fee is paid is chosen later: one that may be paid offline
        // is held to that.
        $fee = ($check['fee'] === null) ? null : array('method' => (!empty($check['fee']['offline']) ? 'Offline Payment' : ''));
        $check['outcome'] = pg_cf_address_limit_outcome($full, $fee, array('membership' => $member) + $settings);
        $check['limit'] = $full['limit'];
        pg_cf_throttle_log($full, $check['outcome'] === 'refuse');

        if ($check['outcome'] === 'refuse') {
            $liveform->add_error(h(lang('Too many submissions. Please try again later.')));
        }
    }

    return $check;
}

/**
 * The fee a finish owes, worked out from the answers as they are about to be
 * stored, at today's price. An amount the form refuses marks its field.
 *
 * @param object $liveform
 * @param int    $page_id
 * @param array  $values field id => answer
 * @param array  $named  field name => field id
 * @return array|null pg_form_fee(), null for no fee
 */
function pg_form_finish_fee($liveform, $page_id, array $values, array $named)
{
    $settings = pg_form_payment_settings($page_id);
    $fee = ($settings === null) ? null : pg_form_fee($settings, array_map(function ($id) use ($values) {
        return $values[$id];
    }, $named));

    if ($fee === null) {
        return null;
    }

    $refusal = '';

    if (!$fee['ok']) {
        $refusal = pg_form_payment_amount_message($fee['error'], $fee['typed'] ?? null);
    } elseif (!pg_form_payment_methods($settings['offline'])) {
        $refusal = lang('The payment could not be started. Please try again later.');
    } else {
        $refusal = pg_base_move_form_refusal($page_id, '');
    }

    if ($refusal !== '') {
        $field_id = $fee['ok'] ? '' : ($named[$settings['amount_field']] ?? '');
        $liveform->mark_error($field_id, h($refusal));
    }

    return $fee;
}

/**
 * What a record's stored answers write to the contact, read as custom_form.php
 * reads the posted ones: a group of boxes, a multiple list and a question the
 * form's rules hid write nothing, and only a choice the sender saw is their
 * answer to a marketing question. Pure.
 *
 * @param array $fields      form_fields rows in order: id, type, multiple,
 *                           contact_field, office_use_only
 * @param array $rows        form_data rows: form_field_id, data, file_id
 * @param array $hidden      pg_submitted_form_rule_hidden()
 * @param array $options     field id => number of its options
 * @param bool  $sms_dropped the SMS question is not asked of this person
 * @param bool  $unasked     contacts.opt_in_unasked is there
 * @return array columns (column => value), email, first_name, email_guess
 *               (the form's only e-mail field), opt_in_asked,
 *               sms_opt_in_asked, sms_opt_in
 */
function pg_form_finish_answers(array $fields, array $rows, array $hidden, array $options, $sms_dropped, $unasked)
{
    $stored = array();

    foreach ($rows as $row) {
        $stored[(int) $row['form_field_id']][] = $row;
    }

    $out = array('columns' => array(), 'email' => '', 'first_name' => '', 'email_guess' => '',
        'opt_in_asked' => false, 'sms_opt_in_asked' => false, 'sms_opt_in' => '');
    $emails = 0;

    foreach ($fields as $field) {
        $id = (int) $field['id'];
        $several = (($field['type'] === 'check box') && (($options[$id] ?? 0) > 1))
            || (($field['type'] === 'pick list') && !empty($field['multiple']));
        $value = (string) ($stored[$id][0]['data'] ?? '');

        // A list that was left empty posts nothing and is one empty value.
        if (!isset($stored[$id]) || (count($stored[$id]) > 1) || ($several && ($value !== ''))) {
            continue;
        }

        $column = (string) $field['contact_field'];

        if ($field['type'] === 'email address') {
            $emails++;
            $out['email_guess'] = $value;
        }

        if ($column === 'email_address') {
            $out['email'] = $value;
        } elseif ($column === 'first_name') {
            $out['first_name'] = $value;
        }

        if (($column === '') || isset($hidden[(string) $id])) {
            continue;
        }

        $asked = empty($field['office_use_only']) && pg_cf_type_has_options($field['type']);
        $value = pg_cf_opt_in_answer($field, $value);

        if (pg_cf_contact_sms($column)) {
            $out['sms_opt_in_asked'] = $asked && !$sms_dropped;
            $out['sms_opt_in'] = $value;
        } elseif (!pg_cf_contact_column($column)) {
            // Not a binding of the list: the answer stays in the record alone.
            continue;
        } elseif ($column === 'image') {
            $upload = ($field['type'] === 'file upload');
            $out['columns']['file_id'] = $upload ? (string) (int) $stored[$id][0]['file_id'] : '0';
            $out['columns']['image'] = $upload ? '' : $value;
        } else {
            $out['columns'][$column] = $value;

            if ($column === 'opt_in') {
                $out['opt_in_asked'] = $asked;

                if ($unasked && ($asked || ((int) $value === 1))) {
                    $out['columns']['opt_in_unasked'] = '0';
                }
            }
        }
    }

    if ($emails !== 1) {
        $out['email_guess'] = '';
    }

    return $out;
}

/**
 * The first finish of a record by its sender: the day becomes its Submitted
 * Date (the day it was first saved stays in the audit trail) and the form
 * gives what it gives in one go. Called once the record is complete and its
 * answers are stored.
 *
 * @param int   $page_id the custom form
 * @param int   $form_id forms.id
 * @param array $check   pg_form_finish_check()
 * @return array|null contact_id, email, key_code, fee, outcome; null when
 *                    the finish could not be kept, so nothing was given
 */
function pg_form_finish($page_id, $form_id, array $check)
{
    $page_id = (int) $page_id;
    $form_id = (int) $form_id;
    $record = db_item("SELECT reference_code, submitted_timestamp, contact_id FROM forms WHERE id = '" . $form_id . "'");

    if (!$record) {
        return null;
    }

    $reference_code = (string) $record['reference_code'];

    // It gave its part before, to the account that sent it: the fee alone.
    if (isset($check['fee_email'])) {
        pg_form_status_keep($form_id, $reference_code, 0, 1);

        return array('contact_id' => (int) $record['contact_id'], 'email' => $check['fee_email'], 'key_code' => '', 'fee' => $check['fee'], 'outcome' => '');
    }

    $now = time();

    // The line that says it was given comes first: without it nothing is.
    $was_site = pg_audit_as_site(true);
    $written = pg_audit('finished', 'submitted_form', $form_id,
        array('complete' => 0, 'submitted_date' => date('Y-m-d H:i:sP', (int) $record['submitted_timestamp'])),
        array('complete' => 1, 'submitted_date' => date('Y-m-d H:i:sP', $now)), $reference_code);
    pg_audit_as_site($was_site);

    if (!$written) {
        return null;
    }

    db_q("UPDATE forms SET submitted_timestamp = ? WHERE id = ?", array((string) $now, (string) $form_id));

    if ($check['outcome'] !== '') {
        pg_cf_address_limit_keep($form_id, $reference_code, $check['outcome'], $check['limit']);
    }

    $settings = pg_form_finish_settings($page_id);
    $given = array('contact_id' => (int) $record['contact_id'], 'email' => '', 'key_code' => '');

    if ($settings && !empty($settings['enabled'])) {
        $given = pg_form_finish_give($page_id, $form_id, $reference_code, $settings, $check['outcome'], $check['fee'] !== null);
    }

    return $given + array('fee' => $check['fee'], 'outcome' => $check['outcome']);
}

/**
 * What the form gives at a finish, from the stored answers.
 *
 * @param int    $page_id
 * @param int    $form_id
 * @param string $reference_code
 * @param array  $settings pg_form_finish_settings()
 * @param string $outcome  pg_cf_address_limit_outcome()
 * @param bool   $fee_owed the form gives when its payment is recorded
 * @return array contact_id, email, key_code
 */
function pg_form_finish_give($page_id, $form_id, $reference_code, array $settings, $outcome, $fee_owed = false)
{
    $user_id = (int) USER_ID;
    $contact = (array) db_item(
        "SELECT contacts.id, contacts.mobile_phone, contacts.home_country, contacts.business_country
        FROM user
        INNER JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id = '" . $user_id . "'");
    $contact_id = $contact ? (int) $contact['id'] : '';
    $fields = (array) db_items(
        "SELECT id, name, type, multiple, contact_field, office_use_only FROM form_fields
        WHERE (page_id = '" . $page_id . "') AND (type != 'information')
        ORDER BY sort_order");
    $rows = (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . $form_id . "' ORDER BY id");
    $hidden = pg_submitted_form_rule_hidden($page_id, $form_id);
    $options = array();

    foreach ((array) db_items("SELECT form_field_id, COUNT(*) AS number FROM form_field_options WHERE page_id = '" . $page_id . "' GROUP BY form_field_id") as $row) {
        $options[(int) $row['form_field_id']] = (int) $row['number'];
    }

    $connect = (int) db_value(
        "SELECT COUNT(*) FROM audit_log
        WHERE (entity_type = 'submitted_form') AND (entity_id = '" . $form_id . "')
            AND (action = 'saved_for_later') AND (label = '" . e($reference_code) . "')") === 0;

    $answers = pg_form_finish_answers($fields, $rows, $hidden, $options,
        count(pg_cf_drop_sms_question($fields, ($connect && !empty($contact['mobile_phone'])) ? $contact : array())) < count($fields),
        pg_contact_unasked_ready());
    $sql = '';

    // Off the sender's contact, no answer is the contact's either.
    if (!$connect) {
        $answers = array('columns' => array(), 'opt_in_asked' => false, 'sms_opt_in_asked' => false) + $answers;
    }

    // With double opt-in the press on the mailed link writes the yes.
    if (isset($answers['columns']['opt_in'])
        && pg_fs_opt_in_waits($settings['double_opt_in'], $settings['contact_group_id'], $answers['opt_in_asked'], (int) $answers['columns']['opt_in'] === 1, false)) {
        $answers['opt_in_waits'] = $answers['opt_in_asked'];
        unset($answers['columns']['opt_in'], $answers['columns']['opt_in_unasked']);
    }

    foreach ($answers['columns'] as $column => $value) {
        $sql .= $column . " = '" . e($value) . "', ";
    }

    $email = $answers['email'];

    if ($email === '') {
        $email = (USER_EMAIL_ADDRESS != '') ? (string) USER_EMAIL_ADDRESS : $answers['email_guess'];
    }

    // A membership is the account's, whatever name was typed.
    $for_someone_else = pg_cf_contact_is_someone_else($answers['email'], $contact_id, $sql,
        ((int) $settings['membership'] === 1) ? '' : $answers['first_name'],
        pg_cf_form_asks_contact_email($fields, $hidden));

    if ($for_someone_else) {
        $contact_id = '';
    }

    // A quiz gives to those who pass (custom_form.php).
    $settings['quiz_need'] = ((int) $settings['quiz'] === 1) ? (int) $settings['quiz_pass_percentage'] : 0;

    if (!pg_cf_quiz_passed(pg_cf_quiz_rescore($form_id), $settings['quiz_need'])) {
        $settings = array('membership' => 0, 'contact_group_id' => 0, 'offer_id' => 0, 'private' => 0) + $settings;
    }

    if ($outcome === 'hold') {
        $settings = array('contact_group_id' => 0, 'offer_id' => 0) + $settings;

        if (!$contact_id) {
            $settings['membership'] = 0;
            $sql = '';
        }
    }

    $gives = pg_form_gives(array(
        'page_id'        => $page_id,
        'form_id'        => $form_id,
        'reference_code' => $reference_code,
        'complete'       => true,
        'fee_owed'       => $fee_owed,
    ) + $settings, array(
        'user_id'             => $user_id,
        'contact_id'          => $contact_id,
        'email'               => $email,
        'connect'             => $connect,
        'for_someone_else'    => $for_someone_else,
        // The sender is signed in, so the finish opens no account.
        'existing_user_found' => false,
        'contact_groups'      => array(),
        'address_over'        => ($outcome !== ''),
        'own_contact'         => !$for_someone_else,
    ), array('sql' => $sql) + $answers);

    pg_ad_conversion_lead($page_id, $reference_code, $email);

    return array('contact_id' => (int) $gives['contact_id'], 'email' => $email, 'key_code' => $gives['key_code']);
}

/**
 * The notice a sender reads after the finish: that the quiz was not passed,
 * with its score, else the one given. Pure.
 *
 * @param string     $message
 * @param array|null $record  quiz, quiz_pass_percentage, quiz_score
 * @return string
 */
function pg_form_finish_message($message, $record)
{
    if (empty($record['quiz']) || pg_cf_quiz_passed($record['quiz_score'], (int) $record['quiz_pass_percentage'])) {
        return $message;
    }

    return lang(array('string' => 'The quiz was submitted successfully, however you did not pass the quiz. Your score was {var:1}%.', 'vars' => (int) $record['quiz_score']));
}

/**
 * The fee a record is owed when staff complete it, null when there is none:
 * the form takes no fee, the record has its order, or was given its due
 * already.
 *
 * @param int   $page_id
 * @param int   $form_id
 * @param array $given field id => the value being saved, over the stored one
 * @return array|null record, fee
 */
function pg_form_finish_staff_owed($page_id, $form_id, array $given = array())
{
    $settings = pg_typed_fee_settings($page_id);
    $record = ($settings === null) ? null : db_item("SELECT reference_code, order_id, user_id, ip_address FROM forms WHERE id = '" . (int) $form_id . "'");

    if (!$record || ((int) $record['order_id'] > 0)
        || (pg_form_finish_was_given($form_id, $record['reference_code']) && !pg_form_finish_fee_open($form_id, $record['reference_code']))) {
        return null;
    }

    $fields = (array) db_items("SELECT id, name, type FROM form_fields WHERE (page_id = '" . (int) $page_id . "') AND (type != 'information')");
    $values = array_diff_key(
        $given + pg_cf_quiz_stored_values($fields, (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . (int) $form_id . "' ORDER BY id")),
        pg_submitted_form_rule_hidden($page_id, $form_id, $given));
    $named = array();

    foreach ($fields as $field) {
        $named[$field['name']] = $values[(string) $field['id']] ?? '';
    }

    $fee = pg_typed_fee_owed($settings, $named);

    return (($fee !== null) && $fee['ok']) ? array('record' => $record, 'fee' => $fee) : null;
}

/**
 * The fee of a record staff complete, as one they type in: an unpaid order
 * to be paid offline, nothing charged. None for a record that has an order
 * or was sent before, or whose answers owe nothing.
 *
 * @param int $page_id
 * @param int $form_id
 * @param int $contact_id forms.contact_id
 * @return array|null pg_form_finish()'s; null when no order was written
 */
function pg_form_finish_staff_fee($page_id, $form_id, $contact_id)
{
    $owed = pg_form_finish_staff_owed($page_id, $form_id);

    if (($owed === null) || !pg_typed_fee_write($form_id, $owed['fee'], array('id' => (int) USER_ID, 'username' => (string) USER_USERNAME), false)) {
        return null;
    }

    if (!pg_form_finish_was_given($form_id, $owed['record']['reference_code'])) {
        pg_form_finish_staff_keep($page_id, $form_id, $owed['record'], (int) $contact_id);
    }

    return array('contact_id' => (int) $contact_id, 'email' => '', 'key_code' => '', 'fee' => $owed['fee'], 'outcome' => '');
}

/**
 * Whether a draft was typed in by the member of staff its forms.user_id
 * names, who is not its sender. A visitor's draft holds their address; one
 * that could not be kept (IPv6) is told by the account. Pure.
 *
 * @param mixed $ip_address forms.ip_address
 * @param mixed $role       user_role
 * @param mixed $forms      user_manage_forms
 * @return bool
 */
function pg_form_finish_typed_by_staff($ip_address, $role, $forms)
{
    return ((int) $ip_address === 0) && (((int) $role < 3) || ($forms === 'yes'));
}

/**
 * Keeps what a visitor's draft with a fee gives once it is paid, when staff
 * completed it: the completion itself gives nothing.
 *
 * @param int   $page_id
 * @param int   $form_id
 * @param array $record     reference_code, user_id, ip_address
 * @param int   $contact_id forms.contact_id
 * @return void
 */
function pg_form_finish_staff_keep($page_id, $form_id, array $record, $contact_id)
{
    $settings = pg_form_finish_settings($page_id);
    $sender = db_item("SELECT user_role, user_manage_forms, user_contact, user_email FROM user WHERE user_id = '" . (int) $record['user_id'] . "'");

    if (!$settings || empty($settings['enabled']) || !$sender || pg_form_finish_typed_by_staff($record['ip_address'], $sender['user_role'], $sender['user_manage_forms'])) {
        return;
    }

    $settings['quiz_need'] = ((int) $settings['quiz'] === 1) ? (int) $settings['quiz_pass_percentage'] : 0;

    // As at the sender's own finish (pg_form_finish_give()).
    if (!pg_cf_quiz_passed(pg_cf_quiz_rescore($form_id), $settings['quiz_need'])) {
        $settings = array('membership' => 0, 'contact_group_id' => 0, 'offer_id' => 0, 'private' => 0) + $settings;
    }

    $connect = (int) db_value(
        "SELECT COUNT(*) FROM audit_log
        WHERE (entity_type = 'submitted_form') AND (entity_id = '" . (int) $form_id . "')
            AND (action = 'saved_for_later') AND (label = '" . e($record['reference_code']) . "')") === 0;

    $form = array('page_id' => (int) $page_id) + $settings;

    // The sender gave no answer about marketing e-mail here, so none is
    // written for them.
    pg_form_gives_keep((int) $form_id, (string) $record['reference_code'], pg_form_gives_waiting($form, array(
        'connect'          => $connect,
        'for_someone_else' => ($contact_id > 0) && ($contact_id !== (int) $sender['user_contact']),
        'contact_groups'   => array(),
    ), array('opt_in_asked' => true), pg_form_offer_open($form, (string) $sender['user_email']), pg_volunteer_open_programme_ids($page_id)));
}

/**
 * Sends what a finished record sends, as custom_form.php does: the form's
 * messages and its campaigns, which both wait for an owed fee.
 *
 * @param int   $page_id
 * @param int   $form_id
 * @param array $finish  pg_form_finish()
 * @return bool false for a form that is switched off
 */
function pg_form_finish_send($page_id, $form_id, array $finish)
{
    $record = db_item("SELECT forms.id, forms.page_id, forms.user_id, forms.contact_id, forms.reference_code
        FROM forms INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        WHERE (forms.id = '" . (int) $form_id . "') AND (custom_form_pages.enabled = '1')");

    if (!$record) {
        return false;
    }

    pg_cf_quiz_rescore($form_id);
    pg_cf_form_mails_send_for_record($record, array(
        'fee_owed'     => ($finish['fee'] !== null),
        'address_held' => ($finish['outcome'] === 'hold'),
        'order'        => null,
    ));

    if (($finish['outcome'] === '') && ($finish['fee'] === null)) {
        create_auto_email_campaigns(array(
            'action' => 'custom_form_submitted',
            'action_item_id' => (int) $page_id,
            'contact_id' => $finish['contact_id'],
            'record' => array('forms', (int) $form_id)));
    }

    return true;
}

/**
 * Leads a sender whose finish owes a fee to its payment, on the form's page
 * (pg_form_payment_render()): the order is written, or the one the record has
 * is taken. Ends the request.
 *
 * @param int    $page_id
 * @param int    $form_id
 * @param string $reference_code
 * @param array  $finish pg_form_finish()
 * @return void
 */
function pg_form_finish_pay($page_id, $form_id, $reference_code, array $finish)
{
    $address = PATH . encode_url_path(get_page_name((int) $page_id));

    pg_form_payment_open($page_id, $form_id, $reference_code, $finish['fee'], $finish['contact_id'], $finish['email'], (int) USER_ID, $address);
    go(URL_SCHEME . HOSTNAME . $address);
}

/**
 * The finish pressed again, twice in a row or on a second screen: the sender
 * goes to the payment the first press opened. Does nothing for a record that
 * waits for none.
 *
 * @param int    $page_id
 * @param int    $form_id
 * @param string $reference_code
 * @return void
 */
function pg_form_finish_pay_again($page_id, $form_id, $reference_code)
{
    if (!pg_form_payment_ready()) {
        return;
    }

    $order = db_item(
        "SELECT orders.id, forms.contact_id FROM forms INNER JOIN orders ON orders.id = forms.order_id
        WHERE (forms.id = '" . (int) $form_id . "') AND (forms.paid_at = 0) AND (orders.status = 'incomplete')");

    $pending = pg_form_payment_pending($page_id);

    // Open in this session already: a payment under way keeps its state.
    if ($order && ($pending !== null) && ((int) $pending['order_id'] === (int) $order['id'])) {
        go(URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name((int) $page_id)));
    }

    if ($order) {
        pg_form_finish_pay($page_id, $form_id, $reference_code, array('fee' => array(), 'contact_id' => (int) $order['contact_id'], 'email' => ''));
    }
}

/**
 * The time a record was first saved for later, for the staff's screen: its
 * Submitted Date is the day it was finished.
 *
 * @param int    $form_id
 * @param string $reference_code
 * @return int 0 for a record sent in one go
 */
function pg_form_finish_first_saved($form_id, $reference_code)
{
    if (((int) $form_id <= 0) || !pg_audit_ready()) {
        return 0;
    }

    $before = json_decode((string) db_value(
        "SELECT before_json FROM audit_log
        WHERE (entity_type = 'submitted_form') AND (entity_id = '" . (int) $form_id . "')
            AND (action = 'finished') AND (label = '" . e((string) $reference_code) . "')
        ORDER BY id LIMIT 1"), true);

    return max(0, (int) strtotime((string) ($before['submitted_date'] ?? '')));
}
