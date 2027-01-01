<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mails a submitted custom form sends: the copy for the person who
 * sent it (and a watcher named through the add watcher field) and the
 * administrator's e-mail. custom_form.php sends them when the form is
 * submitted; a record that owes a fee (includes/fn/form_payments.php) is
 * unpaid then and sends them when its order is paid
 * (pg_form_payment_mark_paid()), with the recipients read back from the
 * stored record.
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
 * The custom_form_pages columns the form's e-mails read.
 *
 * @return string[]
 */
function pg_cf_form_mails_columns()
{
    return array(
        'submitter_email', 'submitter_email_from_email_address', 'submitter_email_subject',
        'submitter_email_format', 'submitter_email_body', 'submitter_email_page_id',
        'administrator_email', 'administrator_email_to_email_address', 'administrator_email_bcc_email_address',
        'administrator_email_subject', 'administrator_email_format', 'administrator_email_body',
        'administrator_email_page_id', 'offer');
}

/**
 * The subject a form's e-mail goes out with: the one filled in, else the
 * form's name. A subject left empty on the page, or made only of fields the
 * sender left empty, arrived as "(no subject)". Pure.
 *
 * @param string $subject   with its fields filled in
 * @param string $form_name
 * @return string
 */
function pg_cf_form_mail_subject($subject, $form_name)
{
    return (trim((string) $subject) !== '') ? (string) $subject : trim((string) $form_name);
}

/**
 * Who gets the form's e-mails now. Pure. Nothing while the record owes a
 * fee: it is unpaid, and the e-mails go when it is paid. The sender's copy
 * goes to the sender's address and to a watcher, one e-mail each (they do
 * not see each other's address); the administrator's e-mail to the
 * addresses of the options chosen and the To address, sent when it has a
 * To or a Bcc.
 *
 * @param array $settings pg_cf_form_mails_columns() values
 * @param array $mail     submitter_email_address, watcher_email_address,
 *                        administrator_email_addresses (from the chosen
 *                        options), fee_owed, address_held (the sender's
 *                        address is over its limit for the day and gets
 *                        nothing, pg_cf_address_limit_outcome())
 * @return array submitter (addresses), administrator (To addresses),
 *               administrator_send (bool)
 */
function pg_cf_form_mails_plan(array $settings, array $mail)
{
    $plan = array('submitter' => array(), 'administrator' => array(), 'administrator_send' => false);

    if (!empty($mail['fee_owed'])) {
        return $plan;
    }

    if ((int) ($settings['submitter_email'] ?? 0) === 1) {
        foreach (array('submitter_email_address', 'watcher_email_address') as $key) {
            $address = (string) ($mail[$key] ?? '');

            // Held back whichever way it is named, a watcher's own included.
            if (!empty($mail['address_held']) && (strcasecmp($address, (string) ($mail['submitter_email_address'] ?? '')) === 0)) {
                continue;
            }

            if ($address !== '') {
                $plan['submitter'][] = $address;
            }
        }
    }

    if ((int) ($settings['administrator_email'] ?? 0) === 1) {
        $to = array_values(array_map('strval', (array) ($mail['administrator_email_addresses'] ?? array())));
        $to_address = (string) ($settings['administrator_email_to_email_address'] ?? '');

        if (($to_address !== '') && !in_array($to_address, $to, true)) {
            $to[] = $to_address;
        }

        if ((count($to) > 0) || ((string) ($settings['administrator_email_bcc_email_address'] ?? '') !== '')) {
            $plan['administrator'] = $to;
            $plan['administrator_send'] = true;
        }
    }

    return $plan;
}

/**
 * The administrator addresses the chosen options of a pick list, radio
 * button or check box add, in the order found, each once. An option may
 * hold several, separated by commas; an empty one between commas is
 * skipped. Pure.
 *
 * @param string[] $option_addresses form_field_options.email_address values
 * @return string[]
 */
function pg_cf_option_admin_addresses(array $option_addresses)
{
    $addresses = array();

    foreach ($option_addresses as $value) {
        foreach (explode(',', (string) $value) as $address) {
            $address = trim($address);

            if (($address !== '') && !in_array($address, $addresses, true)) {
                $addresses[] = $address;
            }
        }
    }

    return $addresses;
}

/**
 * The sender's address of a stored record, found as custom_form.php finds
 * it at submit. Pure. The value of the field connected to the contact's
 * e-mail address, else the signed-in submitter's own address, else the
 * value of the form's only e-mail address field.
 *
 * @param string $contact_field_value
 * @param string $user_email_address
 * @param array  $email_field_values the values of the form's e-mail address fields, one per field
 * @return string
 */
function pg_cf_record_submitter_address($contact_field_value, $user_email_address, array $email_field_values)
{
    if ((string) $contact_field_value !== '') {
        return (string) $contact_field_value;
    }

    if ((string) $user_email_address !== '') {
        return (string) $user_email_address;
    }

    return (count($email_field_values) === 1) ? (string) reset($email_field_values) : '';
}

/**
 * The form's e-mail settings, or null for a page that is no custom form.
 *
 * @param int $page_id
 * @return array|null
 */
function pg_cf_form_mails_settings($page_id)
{
    $row = db_item(
        "SELECT " . implode(', ', pg_cf_form_mails_columns()) . "
        FROM custom_form_pages
        WHERE page_id = '" . e((int) $page_id) . "'
        LIMIT 1");

    return $row ? $row : null;
}

/**
 * Sends the e-mails of a record whose fee has just been paid. The
 * recipients are read back from the record: the sender's address
 * (pg_cf_record_submitter_address()), the administrators of the options
 * chosen, the offer's key code. A watcher named through the add watcher
 * field is not stored and gets no copy; a new account's set password link
 * is given only while the session that opened it is the one paying.
 *
 * @param array $record forms row: id, page_id, user_id, contact_id,
 *                      reference_code; legal_acceptance of the fee's order
 * @param array $own    pg_cf_form_mails_send() values that stand before the
 *                      ones read back: a form its sender finishes now has no
 *                      order that paid it
 * @return void
 */
function pg_cf_form_mails_send_for_record(array $record, array $own = array())
{
    $form_id = (int) ($record['id'] ?? 0);
    $page_id = (int) ($record['page_id'] ?? 0);
    $record['contact_id'] = pg_contact_since_of('forms', $form_id, (int) ($record['contact_id'] ?? 0));
    $settings = pg_cf_form_mails_settings($page_id);

    if (($form_id <= 0) || ($settings === null)) {
        return;
    }

    $contact_field_value = (string) db_value(
        "SELECT form_data.data
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.form_id = '" . e($form_id) . "'
            AND form_fields.contact_field = 'email_address'
            AND form_data.data != ''
        LIMIT 1");

    $earlier = false;

    // Typed in by staff for a customer: theirs, not the account's.
    if ($contact_field_value === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
        $contact_field_value = pg_submission_customer_address($form_id);
        $earlier = ($contact_field_value === '') && pg_submission_customer_earlier($form_id);
    }

    $user_email_address = (((int) ($record['user_id'] ?? 0) > 0) && !$earlier)
        ? (string) db_value("SELECT user_email FROM user WHERE user_id = '" . e((int) $record['user_id']) . "'")
        : '';

    $email_field_values = array();

    foreach (db_items(
        "SELECT form_fields.id, form_data.data
        FROM form_fields
        LEFT JOIN form_data ON form_data.form_field_id = form_fields.id AND form_data.form_id = '" . e($form_id) . "'
        WHERE form_fields.page_id = '" . e($page_id) . "' AND form_fields.type = 'email address'") as $field) {
        $email_field_values[(int) $field['id']] = (string) $field['data'];
    }

    $option_addresses = db_values(
        "SELECT form_field_options.email_address
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        INNER JOIN form_field_options ON form_field_options.form_field_id = form_data.form_field_id
            AND " . pg_cf_option_answer_sql($page_id) . "
        WHERE form_data.form_id = '" . e($form_id) . "'
            AND form_fields.type IN ('pick list', 'radio button', 'check box')
            AND form_field_options.email_address != ''
        ORDER BY form_fields.sort_order, form_data.id");

    $key_code = '';

    if ($settings['offer'] && ((string) ($record['reference_code'] ?? '') !== '')) {
        $key_code = (string) db_value("SELECT code FROM key_codes WHERE code = '" . e((string) $record['reference_code']) . "' LIMIT 1");
    }

    // ^^confirm_subscription_url^^: the submission's request kept the link
    // (pg_fs_pending_url()); this mail goes in the payment's.
    pg_cf_form_mails_confirm_link($form_id, $page_id, (int) ($record['contact_id'] ?? 0));

    pg_cf_form_mails_send($page_id, $form_id, $settings, $own + array(
        'submitter_email_address'       => pg_cf_record_submitter_address($contact_field_value, $user_email_address, $email_field_values),
        'watcher_email_address'         => '',
        'administrator_email_addresses' => pg_cf_option_admin_addresses((array) $option_addresses),
        'contact_id'                    => (int) ($record['contact_id'] ?? 0),
        'key_code'                      => $key_code,
        'fee_owed'                      => false,
        'order'                         => array('legal_acceptance' => $record['legal_acceptance'] ?? null),
    ));
}

/**
 * The contact group whose confirmation link the mail of a record paid later
 * carries: the form's group while the form asks for double opt-in and the
 * contact is not subscribed to it yet (pg_fs_hold_group()), else 0. A quiz
 * that was not passed gives no group. Pure.
 *
 * @param array $form_row  custom_form_pages: contact_group_id, double_opt_in,
 *                         quiz, quiz_pass_percentage; forms: quiz_score
 * @param bool  $is_member pg_fs_is_member() for the contact and the group
 * @return int
 */
function pg_cf_paid_mail_confirm_group($form_row, $is_member)
{
    $group_id = (int) ($form_row['contact_group_id'] ?? 0);

    if (!pg_cf_quiz_passed($form_row['quiz_score'] ?? null, ((int) ($form_row['quiz'] ?? 0) === 1) ? (int) $form_row['quiz_pass_percentage'] : 0)) {
        return 0;
    }

    return pg_fs_hold_group($form_row['double_opt_in'] ?? 0, $group_id, (bool) $is_member) ? $group_id : 0;
}

/**
 * Makes again, for the mail of a record paid later, the confirmation link of
 * the group a double opt-in form held back (pg_fs_pending_url()), which only
 * the submission's own request had. The link is signed for the contact's own
 * address; pg_cf_confirm_subscription_url() puts it only into a mail to that
 * address. No mail is sent here.
 *
 * @param int $form_id
 * @param int $page_id
 * @param int $contact_id
 * @return void
 */
function pg_cf_form_mails_confirm_link($form_id, $page_id, $contact_id)
{
    if (((int) $contact_id <= 0) || !pg_fs_ready() || (pg_fs_pending_url($form_id) !== '')) {
        return;
    }

    $row = db_item(
        "SELECT contact_group_id, double_opt_in, quiz, quiz_pass_percentage,
            (SELECT quiz_score FROM forms WHERE id = '" . e((int) $form_id) . "') AS quiz_score
        FROM custom_form_pages
        WHERE page_id = '" . e((int) $page_id) . "'
        LIMIT 1");
    $group_id = (is_array($row) && ((int) $row['contact_group_id'] > 0))
        ? pg_cf_paid_mail_confirm_group($row, pg_fs_is_member((int) $contact_id, (int) $row['contact_group_id'])) : 0;

    if (($group_id <= 0) || (pg_fs_group($group_id) === null)) {
        return;
    }

    $email = pg_fs_contact_email((int) $contact_id);

    if (pg_privacy_normalize_email($email) !== '') {
        pg_fs_pending_url($form_id, pg_fs_confirm_url((int) $contact_id, $group_id, $email));
    }
}

/**
 * Takes the messages of deleted submissions out of the queues: e-mails and
 * WhatsApp messages that still wait. One being sent is left to its run, one
 * sent or given up to the Sends list. Every door that deletes a submission
 * comes here, so nobody is answered about a message that is gone.
 *
 * The queue is read once a request, then only the rows written since: a
 * waiting row holds its whole message, and five hundred submissions may be
 * deleted at once.
 *
 * @param int[] $form_ids
 * @return int how many were taken out
 */
function pg_submitted_form_mails_drop(array $form_ids)
{
    static $waiting = array();
    static $read_to = 0;

    $form_ids = array_values(array_unique(array_filter(array_map('intval', $form_ids))));
    $dropped = 0;

    if (!$form_ids) {
        return 0;
    }

    if (pg_mail_queue_ready()) {
        // 'source' as pg_mail_properties_encode() writes it; a quote inside
        // the message's own text is escaped there, so no text can match.
        $rows = (array) db_items(
            "SELECT id, SUBSTRING_INDEX(SUBSTRING_INDEX(properties, '\"source\":\"form:', -1), '\"', 1) AS form_id
            FROM mail_outbox
            WHERE (status = 'queued') AND (id > '" . (int) $read_to . "') AND (mail_type = 'form')
                AND (properties LIKE '%\"source\":\"form:%')
            ORDER BY id");

        foreach ($rows as $row) {
            $waiting[(int) $row['form_id']][] = (int) $row['id'];
            $read_to = (int) $row['id'];
        }

        $ids = array();

        foreach ($form_ids as $form_id) {
            $ids = array_merge($ids, $waiting[$form_id] ?? array());
            unset($waiting[$form_id]);
        }

        if ($ids) {
            db("DELETE FROM mail_outbox WHERE (status = 'queued') AND (id IN (" . implode(',', $ids) . "))");
            $dropped += max(0, (int) mysqli_affected_rows(db::$con));
        }
    }

    if (pg_schema_has('whatsapp_outbox')) {
        db("DELETE FROM whatsapp_outbox WHERE (status = 'queued') AND (reference IN ('form:" . implode("', 'form:", $form_ids) . "'))");
        $dropped += max(0, (int) mysqli_affected_rows(db::$con));
    }

    return $dropped;
}

/**
 * Sends a submitted form's e-mails (pg_cf_form_mails_plan() decides who
 * gets them).
 *
 * @param int   $page_id  the custom form page
 * @param int   $form_id  the record (forms.id)
 * @param array $settings pg_cf_form_mails_columns() values
 * @param array $mail     submitter_email_address, watcher_email_address,
 *                        administrator_email_addresses, contact_id,
 *                        key_code, fee_owed, address_held; order (the row
 *                        with legal_acceptance of the order that paid the
 *                        fee, whose language the sender's copy takes; none
 *                        when the request is the sender's own)
 * @return void
 */
function pg_cf_form_mails_send($page_id, $form_id, array $settings, array $mail)
{
    $page_id = (int) $page_id;
    $form_id = (int) $form_id;
    $plan = pg_cf_form_mails_plan($settings, $mail);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_parts.php');

    // The form's WhatsApp message to its sender goes when its e-mails do:
    // not while a fee is owed, once the record is paid. So does the support
    // request the form opens (support_forms.php). A sender whose address is
    // over its limit gets no message; the request is staff's and is opened,
    // without the box's automatic answer.
    if (empty($mail['fee_owed'])) {
        if (empty($mail['address_held'])) {
            pg_whatsapp_form_message($page_id, $form_id);
        }

        pg_support_form_request($page_id, $form_id, !empty($mail['address_held']));
    }

    $submitter_email_address = (string) ($mail['submitter_email_address'] ?? '');
    $contact_id = (int) ($mail['contact_id'] ?? 0);
    $key_code = (string) ($mail['key_code'] ?? '');
    $offer = !empty($settings['offer']);

    $submitter_email_from_email_address = (string) $settings['submitter_email_from_email_address'];
    $submitter_email_subject = (string) $settings['submitter_email_subject'];

    $submitter_email_format = (string) $settings['submitter_email_format'];
    $submitter_email_body = (string) $settings['submitter_email_body'];

    // The sender's copy reads in the language the form was sent in: the
    // page's, or the paid order's when the payment sends it, else the site's
    // source language, never the panel's.
    $in_sender_language = function (callable $build) use ($mail) {
        return isset($mail['order']) ? pg_order_mail_lang((array) $mail['order'], $build) : pg_site_lang($build, true);
    };

    // Its subject and plain-text body too: pg_tr_extract_forms() offers both
    // for translation as they are stored, before any field value is filled in.
    if (function_exists('pg_tr_text')) {
        $in_sender_language(function () use (&$submitter_email_subject, &$submitter_email_body) {
            $submitter_email_subject = (string) pg_tr_text($submitter_email_subject);
            $submitter_email_body = (string) pg_tr_text($submitter_email_body);
        });
    }
    $submitter_email_page_id = (int) $settings['submitter_email_page_id'];
    $administrator_email_bcc_email_address = (string) $settings['administrator_email_bcc_email_address'];
    $administrator_email_subject = (string) $settings['administrator_email_subject'];
    $administrator_email_format = (string) $settings['administrator_email_format'];
    $administrator_email_body = (string) $settings['administrator_email_body'];
    $administrator_email_page_id = (int) $settings['administrator_email_page_id'];

    // Stands in for an empty subject, the sender's in their language.
    $form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'");

    // Every copy, the administrator's too: none of them is the page that tells
    // the sender about a new account.
    pg_cf_new_account_mailing(true);

    // One e-mail to each recipient of the sender's copy: they do not see each
    // other's address.
    foreach ($plan['submitter'] as $to_email_address) {

        if ($submitter_email_from_email_address != '') {
            $from_email_address = $submitter_email_from_email_address;
        } else {
            $from_email_address = EMAIL_ADDRESS;
        }
        
        // The signed links (^^email_preferences_url^^, ^^confirm_subscription_url^^)
        // go into the sender's own copy only; a watcher's copy gets them empty.
        if ($to_email_address == $submitter_email_address) {
            pg_cf_mail_links_context(array(
                'email_address' => $submitter_email_address,
                'contact_id' => $contact_id,
                'custom_form_page_id' => $page_id,
                'form_id' => $form_id));
        } else {
            pg_cf_mail_links_context(false);
        }

        list($subject, $body, $mail_link_values, $subject_name) = $in_sender_language(function () use ($page_id, $form_id, $form_name, $offer, $key_code, $to_email_address, $submitter_email_address, $submitter_email_subject, $submitter_email_format, $submitter_email_body, $submitter_email_page_id) {
            $mail_link_values = pg_cf_mail_link_values();

            // The link fields are filled into the template before the submitted
            // values go in, so a value holding "[[" or "]]" cannot open or close
            // a block around other text. $submitter_email_subject stays the
            // template for the next recipient.
            $subject = pg_cf_fill_mail_links($submitter_email_subject, $mail_link_values, 'plain_text');

            // check the subject line for variable data and replace any variables with content from the submitted form
            $subject = get_variable_submitted_form_data_for_content($page_id, $form_id, $subject, $prepare_for_html = FALSE);

            // If this form grants an offer, then replace ^^key_code^^ mail-merge field,
            // with the key code that was created, or a blank value if no key code was created.
            if ($offer) {
                $subject = replace_variables(array(
                    'content' => $subject,
                    'fields' => array(array(
                        'name' => 'key_code',
                        'data' => $key_code,
                        'type' => '')),
                    'format' => 'plain_text'));
            }

            // if the format of the e-mail should be plain text, then prepare that
            if ($submitter_email_format == 'plain_text') {

                // Check the body for variable data and replace any variables with content from the submitted form.
                // An empty body becomes the list of the form's fields (pg_cf_email_body_or_default()).
                // The link fields go into the template first (see the subject).
                $body = get_variable_submitted_form_data_for_content($page_id, $form_id, pg_cf_fill_mail_links(pg_form_part_mail_list(pg_cf_email_body_or_default($page_id, $submitter_email_body, true), $page_id, $form_id), $mail_link_values, 'plain_text'), $prepare_for_html = FALSE);

                // If this form grants an offer, then replace ^^key_code^^ mail-merge field,
                // with the key code that was created, or a blank value if no key code was created.
                if ($offer) {
                    $body = replace_variables(array(
                        'content' => $body,
                        'fields' => array(array(
                            'name' => 'key_code',
                            'data' => $key_code,
                            'type' => '')),
                        'format' => 'plain_text'));
                }

                // If a user account was created via the auto-registration feature,
                // and this is the email for the submitter (i.e. not the email for the watcher)
                // then name the account and give the link to set its password.
                if ($to_email_address == $submitter_email_address) {
                    $body .= pg_cf_new_account_plain_text(pg_cf_new_account_email($form_id), pg_cf_new_account_link($form_id), true, pg_cf_new_account_link_mailed($form_id));
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
                    $body .= pg_account_opening_block(pg_account_opening_form_told($form_id), false);
                }

            // else the format of the e-mail should be HTML, so prepare that
            } else {

                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

                // A new account's set password link goes into the sender's copy only.
                pg_cf_new_account_recipient($to_email_address == $submitter_email_address);

                $body = get_page_content($submitter_email_page_id, $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true, 'form_id' => $form_id));

                pg_cf_new_account_recipient(true);

                // The sender's copy reads in the language they wrote in.
                if (function_exists('pg_tr_email')) {
                    $body = pg_tr_email($body);
                }

                // If this form grants an offer, then replace ^^key_code^^ mail-merge field,
                // with the key code that was created, or a blank value if no key code was created.
                if ($offer) {
                    $body = replace_variables(array(
                        'content' => pg_mail_decode_merge_fields($body, array('key_code')),
                        'fields' => array(array(
                            'name' => 'key_code',
                            'data' => $key_code,
                            'type' => '')),
                        'format' => 'html'));
                }

                // Bare link fields outside the form item view (other regions of the
                // e-mail page); the body already holds the submitted values, so no
                // [[...]] block is evaluated here.
                $body = pg_cf_fill_mail_link_tokens($body, $mail_link_values, 'html');

            }

            return array(
                $subject,
                $body,
                $mail_link_values,
                function_exists('pg_tr_text') ? (string) pg_tr_text($form_name) : $form_name);
        });

        $sent = email(array(
            'to' => $to_email_address,
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => $from_email_address,
            'subject' => pg_cf_form_mail_subject($subject, $subject_name),
            'format' => $submitter_email_format,
            'body' => $body,
            // The sender's copy may carry the set password link or a signed
            // link, which must stay out of the failure log and the
            // delivery-failed notice.
            'secret' => (($to_email_address == $submitter_email_address) && (pg_cf_new_account_email($form_id) !== ''))
                || pg_cf_mail_links_in($subject . $body, $mail_link_values),
            'source' => 'form:' . (int) $form_id,
            'queue' => true));

        if ($sent && ($to_email_address == $submitter_email_address)) {
            pg_form_account_link_mailed(pg_cf_new_account_link($form_id), $body);
        }

        pg_cf_mail_links_context(false);

    }

    if ($plan['administrator_send']) {
        // The administrator's e-mail in the site's own language, whatever
        // language the form was sent from.
        list($administrator_email_subject, $body) = pg_staff_lang(function () use ($administrator_email_subject, $administrator_email_format, $administrator_email_page_id, $administrator_email_body, $page_id, $form_id, $offer, $key_code, $mail) {
            // The signed links belong to the sender alone: empty in the administrator's
            // e-mail, filled into the template before the submitted values go in.
            $administrator_email_subject = pg_cf_fill_mail_links($administrator_email_subject, array(), 'plain_text');

            // check the subject line for variable data and replace any variables with content from the submitted form
            $administrator_email_subject = get_variable_submitted_form_data_for_content($page_id, $form_id, $administrator_email_subject, $prepare_for_html = FALSE);

            // If this form grants an offer, then replace ^^key_code^^ mail-merge field,
            // with the key code that was created, or a blank value if no key code was created.
            if ($offer) {
                $administrator_email_subject = replace_variables(array(
                    'content' => $administrator_email_subject,
                    'fields' => array(array(
                        'name' => 'key_code',
                        'data' => $key_code,
                        'type' => '')),
                    'format' => 'plain_text'));
            }

            // if the format of the e-mail should be plain text, then prepare that
            if ($administrator_email_format == 'plain_text') {
                // Check the body for variable data and replace any variables with content from the submitted form.
                // An empty body becomes the list of the form's fields (pg_cf_email_body_or_default()).
                $body = get_variable_submitted_form_data_for_content($page_id, $form_id, pg_cf_fill_mail_links(pg_form_part_mail_list(pg_cf_email_body_or_default($page_id, $administrator_email_body), $page_id, $form_id), array(), 'plain_text'), $prepare_for_html = FALSE);

                // If this form grants an offer, then replace ^^key_code^^ mail-merge field,
                // with the key code that was created, or a blank value if no key code was created.
                if ($offer) {
                    $body = replace_variables(array(
                        'content' => $body,
                        'fields' => array(array(
                            'name' => 'key_code',
                            'data' => $key_code,
                            'type' => '')),
                        'format' => 'plain_text'));
                }

                // If a user account was created via the auto-registration feature,
                // then say so. The set password link belongs to the visitor alone.
                $body .= pg_cf_new_account_plain_text(pg_cf_new_account_email($form_id), '', false);

            // else the format of the e-mail should be HTML, so prepare that
            } else {

                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

                $body = get_page_content($administrator_email_page_id, $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true, 'form_id' => $form_id));

                // If this form grants an offer, then replace ^^key_code^^ mail-merge field,
                // with the key code that was created, or a blank value if no key code was created.
                if ($offer) {
                    $body = replace_variables(array(
                        'content' => pg_mail_decode_merge_fields($body, array('key_code')),
                        'fields' => array(array(
                            'name' => 'key_code',
                            'data' => $key_code,
                            'type' => '')),
                        'format' => 'html'));
                }

                $body = pg_cf_fill_mail_link_tokens($body, array(), 'html');

            }

            // A paid form whose gift waits for staff.
            if (isset($mail['order'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');
                $body = pg_form_account_staff_line_in($body, ($administrator_email_format == 'plain_text') ? 'plain_text' : 'html', pg_form_account_staff_line($form_id));
            }

            return array($administrator_email_subject, $body);
        });

        // In the past we would set the from info to the submitter's address (if one existed),
        // however this caused issues with mail providers using DMARC (e.g. Yahoo, AOL),
        // so we now send it from this site's info and add a reply to for the submitter (if exists).
        
        email(array(
            'to' => $plan['administrator'],
            'bcc' => $administrator_email_bcc_email_address,
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'reply_to' => $submitter_email_address,
            'subject' => pg_cf_form_mail_subject($administrator_email_subject, $form_name),
            'format' => $administrator_email_format,
            'body' => $body,
            'source' => 'form:' . (int) $form_id,
            'queue' => true));

    }

    pg_cf_new_account_mailing(false);
}
