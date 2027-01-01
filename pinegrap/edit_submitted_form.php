<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// A file over post_max_size arrives as an empty body, the record's id gone with
// it. A site's record page has no screen of the panel to go back to: the
// limit is named, and the browser's Back fills the form in again.
if (!empty($_GET['form_item_view_page_id'])) {
    pg_upload_refuse_discarded_body();
}

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM forms WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// Get info about submitted form.
$query =
    "SELECT 
        page.page_folder as folder_id,
        forms.user_id,
        forms.page_id,
        forms.form_editor_user_id,
        custom_form_pages.form_name,
        custom_form_pages.enabled AS form_enabled,
        forms.reference_code,
        forms.complete,
        forms.address_name,
        forms.contact_id
    FROM forms
    LEFT JOIN page on forms.page_id = page.page_id
    LEFT JOIN custom_form_pages ON forms.page_id = custom_form_pages.page_id
    WHERE forms.id = ?";
$result = db_q($query, array((string) $id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// The id comes straight from the query string, so it can point at a form that
// was deleted (or never existed). Without this the 17 reads below all run
// against null.
if (!$row) {
    output_error(lang('Sorry, the item could not be found.'), 404);
}

$folder_id = $row['folder_id'];
$custom_form_page_id = $row['page_id'];
$submitter_id = $row['user_id'];
$form_editor_user_id = $row['form_editor_user_id'];
$form_name = $row['form_name'];
$form_enabled = $row['form_enabled'];
$reference_code = $row['reference_code'];
$complete = $row['complete'];
$old_address_name = $row['address_name'];
$contact_id = $row['contact_id'];

// The page the edit came from and the lists to go back to are one value each.
pg_request_single_values(array('form_item_view_page_id', 'form_list_view_send_to', 'give_to_user', 'reply_seen', 'request_seen'));

// If there is a form_item_view_page_id submitted in the post,
// then get properties for that page.  We will use these properties
// in several places further below.
if (!empty($_POST['form_item_view_page_id'])) {
    $query =
        "SELECT 
            form_item_view_pages.custom_form_page_id,
            form_item_view_pages.submitted_form_editable_by_registered_user,
            form_item_view_pages.submitted_form_editable_by_submitter,
            form_item_view_pages.submitter_security,
            form_item_view_pages.hook_code,
            page.page_folder
        FROM form_item_view_pages
        LEFT JOIN page ON form_item_view_pages.page_id = page.page_id
        WHERE
            (form_item_view_pages.page_id = ?)
            AND (form_item_view_pages.collection = 'a')";
    $result = db_q($query, array((string) ($_POST['form_item_view_page_id'] ?? ''))) or output_error('Query failed.');
    // A posted page that is not a form item view (or no longer one) has no
    // row: its form matches no form and it allows no edit.
    $row = mysqli_fetch_assoc($result) ?: array();
    
    // The page grants its edit only to someone who may open it.
    $form_item_view_page = $row
        ? $row + array('can_view' => (($row['page_folder'] ?? '') != '') && pg_page_view_access($_POST['form_item_view_page_id'], $row['page_folder']))
        : null;

    // A page with submitter security edits only a record it would show.
    if ($form_item_view_page && ((string) $form_item_view_page['submitter_security'] === '1')) {
        $form_item_view_page['can_see_record'] = pg_submitted_form_item_view_sees_record(
            $_POST['form_item_view_page_id'],
            $form_item_view_page['submitter_security'],
            array(
                'id'                  => $id,
                'reference_code'      => $reference_code,
                'user_id'             => $submitter_id,
                'form_editor_user_id' => $form_editor_user_id,
            ),
            pg_page_judged_folder($custom_form_page_id, $folder_id));
    }
    $form_item_view_custom_form_page_id = $row['custom_form_page_id'] ?? '';
    $submitted_form_editable_by_registered_user = $row['submitted_form_editable_by_registered_user'] ?? '';
    $submitted_form_editable_by_submitter = $row['submitted_form_editable_by_submitter'] ?? '';
    $hook_code = $row['hook_code'] ?? '';
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');

// if user is a user level and does not have access to manage forms or the user does not have access to edit the folder the form is in
if (!pg_submitted_forms_manager($user, $custom_form_page_id, $folder_id)) {
    // remember that the user is not a submitted forms manager for this form (we will use this later)
    $submitted_forms_manager = FALSE;

    // The finish pressed twice: the first press completed the record, whose
    // sender may not edit it now, and opened the payment of its fee.
    if (isset($_POST['complete_button']) && $complete && ((int) $submitter_id === (int) $user['id'])) {
        validate_token_field();
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
        pg_form_finish_pay_again($custom_form_page_id, $id, $reference_code);
    }
    
    // If there is a form_item_view_page_id submitted in the post
    if (!empty($_POST['form_item_view_page_id'])) {
        $item_view_refusal = pg_submitted_form_item_view_edit_refusal(
            $form_item_view_page,
            array(
                'page_id'             => $custom_form_page_id,
                'user_id'             => $submitter_id,
                'complete'            => $complete,
                'form_editor_user_id' => $form_editor_user_id,
                'enabled'             => $form_enabled,
            ),
            $user['id'],
            isset($_POST['delete_button']));

        // If the form_item_view page does not belong to the custom form being submitted, output error
        if ($item_view_refusal === 'mismatch') {
            log_activity(lang('access denied to edit form submission'), $_SESSION['sessionusername']);
            output_error(lang('Access denied. The submitted form item view page does not match the custom form id.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // The form is switched off: its sent answers stay as they are.
        if ($item_view_refusal === 'closed') {
            output_error(h(pg_form_answers_closed_sentence()) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        if ($item_view_refusal !== '') {
            log_activity(lang('access denied to forms'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
    // Else, there was not a form_item_view_page_id submitted in the post, so output error
    } else {
        log_activity(lang('access denied to forms'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }
    
// else remember that the user is a submitted forms manager (we will use this later)
} else {
    $submitted_forms_manager = TRUE;
}

$pretty_urls = check_if_pretty_urls_are_enabled($custom_form_page_id);

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');
$liveform = new liveform('edit_submitted_form', $id);

// An attachment over post_max_size makes PHP throw the whole request away.
// The id and the screen to return to ride in the form's address, so the
// record comes back with what happened instead of "Record not found".
if (pg_post_body_discarded()) {
    $liveform->mark_error('', h(pg_submitted_form_discarded_message()));
    $discarded_send_to = pg_safe_redirect_path(pg_send_to_url(''), '/__none__');
    go(PATH . SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id . (($discarded_send_to !== '/__none__') ? '&send_to=' . urlencode($discarded_send_to) : ''));
}

// if form has not been submitted yet
if (!$_POST) {
    // Opening a submission reads its bell row for whoever manages it, so the
    // main menu's Forms count falls where the work is done.
    if ($submitted_forms_manager) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
        pg_notification_record_opened('form_id', $id, $user);
    }

    // get form information
    $query =
        "SELECT
            custom_form_pages.form_name,
            custom_form_pages.quiz,
            forms.page_id,
            forms.quiz_score,
            forms.reference_code,
            forms.complete,
            forms.tracking_code,
            forms.affiliate_code,
            forms.http_referer,
            INET_NTOA(forms.ip_address) as ip_address,
            form_editor_user.user_username as form_editor_username,
            contacts.member_id,
            contacts.id as contact_id,
            contacts.first_name AS contact_first_name,
            contacts.last_name AS contact_last_name,
            contacts.business_country AS contact_country,
            submitted_user.user_username as submitted_username,
            forms.submitted_timestamp,
            forms.last_modified_user_id,
            last_modified_user.user_username as last_modified_username,
            forms.last_modified_timestamp,
            custom_form_pages.label_column_width
        FROM forms
        LEFT JOIN custom_form_pages on forms.page_id = custom_form_pages.page_id
        LEFT JOIN contacts ON forms.contact_id = contacts.id" . pg_contact_since_sql('forms', null) . "
        LEFT JOIN user as form_editor_user ON forms.form_editor_user_id = form_editor_user.user_id
        LEFT JOIN user as submitted_user ON forms.user_id = submitted_user.user_id
        LEFT JOIN user as last_modified_user ON forms.last_modified_user_id = last_modified_user.user_id
        WHERE forms.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // Same as above: a stale id gives null here, and the 17 reads that follow
    // would each warn and then render blank.
    if (!$row) {
        output_error(lang('Sorry, the item could not be found.'), 404);
    }

    $form_name = $row['form_name'];
    $quiz = $row['quiz'];
    $page_id = $row['page_id'];
    $quiz_score = $row['quiz_score'];
    $reference_code = $row['reference_code'];
    $complete = $row['complete'];
    $tracking_code = $row['tracking_code'];
    $affiliate_code = $row['affiliate_code'];
    $http_referer = $row['http_referer'];
    $ip_address = $row['ip_address'];
    $form_editor_username = $row['form_editor_username'];
    $member_id = $row['member_id'];
    $contact_id = (int) $row['contact_id'];
    $contact_name = pg_person_name($row['contact_first_name'], $row['contact_last_name'], $row['contact_country']);
    $submitted_username = $row['submitted_username'];
    $submitted_timestamp = $row['submitted_timestamp'];
    $last_modified_username = $row['last_modified_username'];
    $last_modified_timestamp = $row['last_modified_timestamp'];
    $label_column_width = $row['label_column_width'];
    
    $output_quiz_score_row = '';

    // if this is for a quiz custom form, prepare to output quiz score row
    if ($quiz == 1) {
        $output_quiz_score_row = pg_submitted_form_status_row(lang('Quiz Score'), h($quiz_score));
    }

    if ($complete) {
        $status = '<span class="pg-pill pg-tone-teal">' . lang('Complete') . '</span>';
    } else {
        $status = '<span class="pg-pill pg-tone-amber">' . lang('Incomplete') . '</span>';
    }

    $output_address_name = '';
    
    // If pretty URLs are enabled, then output address name.
    if ($pretty_urls == true) {
        $output_address_name = h($old_address_name);
    }
    
    $output_affiliate_code = '';

    if (AFFILIATE_PROGRAM == true) {
        $output_affiliate_code = pg_submitted_form_status_row(lang('Affiliate Code'), h($affiliate_code ? $affiliate_code : '-'));
    }
    
    // if http referer is greater than 25 characters, then shorten text version
    if (mb_strlen($http_referer) > 25) {
        $http_referer_text = mb_substr($http_referer, 0, 25) . '...';
    } else {
        $http_referer_text = $http_referer;
    }

    // If we don't know the IP address for the submitted form, then set it to empty string.
    if ($ip_address == '0.0.0.0') {
        $output_ip_address = '-';

    // Otherwise, we do know the IP address, so output it.
    } else {
        $output_ip_address = $ip_address;
    }
    

    // Nobody is named where no account sent or changed the record.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
    $output_submitted = pg_list_when($submitted_timestamp, pg_submitted_form_person($submitter_id, $submitted_username));
    $output_last_modified = pg_list_when($last_modified_timestamp, pg_submitted_form_person($row['last_modified_user_id'], $last_modified_username));

    // Whether the form is filled from the stored item (no posted values
    // waiting from a save that came back with errors). Only the screen's own
    // save stores posted values (add_fields_to_session()); a notice or a
    // refused side action (reply, offline payment, application note) leaves
    // the record's values in the fields.
    $prefill = $liveform->prefill();

    $form_fields = db_items("SELECT id, name, type, office_use_only, multiple, default_value FROM form_fields WHERE page_id = '" . (int) $page_id . "'");

    // if edit submitted form screen has not been submitted already, pre-populate fields with form data
    if ($prefill) {
        $query = "SELECT
                    form_data.form_field_id,
                    form_data.data,
                    count(*) as number_of_values,
                    form_fields.type,
                    form_fields.wysiwyg
                 FROM form_data
                 LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                 WHERE
                    (form_data.form_id = ?)
                    AND (form_fields.type != 'file upload')
                    AND (form_fields.type != 'signature')
                 GROUP BY form_data.form_field_id";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');

        $fields = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $fields[] = $row;
        }
        
        // loop through all field data in order to add it to liveform session
        foreach ($fields as $field) {
            // if there is more than one value, get all values
            if ($field['number_of_values'] > 1) {
                $query = "SELECT data
                         FROM form_data
                         WHERE (form_id = ?) AND (form_field_id = ?)
                         ORDER BY id";
                $result = db_q($query, array((string) $id, (string) $field['form_field_id'])) or output_error('Query failed.');
                
                $field['data'] = array();
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $field['data'][] = $row['data'];
                }
            }
            
            $shown_answer = pg_submitted_form_shown_answer($field, $field['data']);

            $liveform->assign_field_value($field['form_field_id'], $shown_answer);
            $liveform->assign_field_value($field['form_field_id'] . '_was', pg_submitted_form_was_value($shown_answer));
        }

        // A field added to the form after this submission was sent, or one of
        // another form widget of the page.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_parts.php');
        foreach (pg_submitted_form_unanswered_ids($form_fields, array_column($fields, 'form_field_id'), pg_form_part_not_asked($page_id, $id, $form_fields)) as $unanswered_id) {
            $liveform->assign_field_value($unanswered_id, '');
            $liveform->assign_field_value($unanswered_id . '_was', pg_submitted_form_was_value(array()));
        }

        // An office use only field without an answer is drawn with its default.
        foreach ($form_fields as $form_field) {
            if (!$liveform->field_in_session($form_field['id']) && !in_array($form_field['type'], array('file upload', 'signature', 'information'), true)) {
                $liveform->assign_field_value($form_field['id'] . '_was', pg_submitted_form_was_value(pg_submitted_form_default_answer($form_field,
                    db_items("SELECT value, default_selected FROM form_field_options WHERE form_field_id = '" . (int) $form_field['id'] . "' ORDER BY sort_order"))));
            } elseif ($form_field['type'] == 'file upload') {
                $liveform->assign_field_value($form_field['id'] . '_opened', pg_submitted_form_opened_mark(pg_submitted_form_stored_file($id, $form_field['id'])['file_id']));
            }
        }

        $liveform->assign_field_value('form_editor_username_was', pg_submitted_form_was_value((string) $form_editor_username));
    }
    
    // The History section of a collection item: Compare shows one revision
    // beside the current values, Load fills the form with one; saving a
    // loaded revision records it with source 'restore'.
    $history_enabled = pg_record_revision_history_enabled($page_id);
    $history_revision = null;
    $history_notes = array();

    if ($history_enabled && !empty($_GET['revision']) && is_scalar($_GET['revision'])) {
        $history_revision = pg_record_revision_get($id, (int) $_GET['revision']);

        if ($history_revision) {
            $history_notes = pg_record_revision_load($liveform, $id, $page_id, $history_revision, $prefill);
        }
    }

    // Office use only fields are shown to a manager and above, and to a user who
    // manages forms and may edit the custom form's folder.
    $office_use_only_access = (
        ($user['role'] < 3)
        || ((pg_page_edit_access($custom_form_page_id, $folder_id) == true) && ($user['manage_forms'] == TRUE))
    );

    // Under the e-mail address: whether the account that sent the record
    // keeps seeing it once the address is changed (includes/fn/record_sender.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');
    $record_sender = $submitted_forms_manager ? pg_record_sender($id) : null;
    $sender_addresses = ($record_sender !== null) ? pg_record_sender_addresses($id) : array();
    $below_fields = array();

    if ($sender_addresses) {
        $sender_answers = array();

        foreach (array_keys($sender_addresses) as $sender_field_id) {
            $sender_answers[$sender_field_id] = $liveform->get_field_value($sender_field_id);
        }

        $below_fields[key($sender_addresses)] = pg_record_sender_choice(
            pg_record_sender_name($user, $record_sender),
            (int) $record_sender['user_id'],
            $sender_addresses,
            pg_record_sender_address_changes($sender_addresses, $sender_answers),
            ($liveform->get_field_value('record_sender_leaves') == 1) && ((int) $liveform->get_field_value('record_sender') === (int) $record_sender['user_id']),
            pg_record_sender_lines(pg_record_sender_effects($record_sender), null, (bool) $complete, array(
                'orders'   => ($user['role'] < 3) || $user['manage_ecommerce'],
                'may_open' => function ($channel_id) use ($user) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

                    return ws_can_read_channel(ws_rights_for_id((int) $user['id']), ws_channel($channel_id));
                },
            )));
    }

    $form_markup = pg_submitted_form_fields_markup($liveform, $user, $custom_form_page_id, $office_use_only_access, (string) $id, 0, $below_fields);

    // What each field opened with, for the save (pg_submitted_form_keeps_stored()).
    $was_names = array('form_editor_username');

    foreach ($form_fields as $form_field) {
        if (($form_field['office_use_only'] == 0) || $office_use_only_access) {
            $was_names[] = $form_field['id'];
        }
    }

    // If the form is incomplete then show certain buttons.
    if (!$complete) {
        $output_buttons =
            '<button type="submit" name="complete_button" value="Complete" class="btn my-1  btn-solid theme-secondary"><span class="material-icons me-3">radio_button_unchecked</span><span class="pg-btn-label">' . lang(array('string'=>'Convert Complete') ) . '</span></button>
            <button type="submit" name="save_for_later_button" value="Save for Later" class="btn my-1  btn-solid theme-success " data-pg-save-shortcut><span class="material-icons me-3">save_as</span><span class="pg-btn-label" >' . lang(array('string'=>'Save for Later') ) . '</span></button>';

    // Otherwise the form is complete, so show different buttons.
    } else {
        $output_buttons =
            '<button type="submit" name="incomplete_button" value="Incomplete" class="btn my-1  btn-solid theme-warning "><span class="material-icons me-3">radio_button_checked</span><span class="pg-btn-label">' . lang(array('string'=>'Convert Incomplete') ) . '</span></button>
            <button type="submit" name="save_button" value="Save" class="btn my-1  btn-solid theme-success " data-pg-save-shortcut><span class="material-icons me-3">save</span><span class="pg-btn-label" >' . lang(array('string'=>'Save') ) . '</span></button>';
    }
    
    // Where it was talked about in the workspace, and the tasks about it.
    $output_workspace_button = '';

    // The fee of a designed form (includes/fn/form_payments.php): the
    // Payment pill of the Submitted Forms list for staff, the order's link
    // for those who may open orders, and, for an offline payment the order
    // still waits on, the order screen's own Payment Received path from here.
    $output_payment = '';
    $output_payment_button = '';
    $output_payment_form = '';
    $form_payment = $submitted_forms_manager ? pg_form_payment_record($id) : null;

    if ($form_payment) {
        $payment_order = $form_payment['order'];
        $may_open_orders = (($user['role'] < 3) || $user['manage_ecommerce']);

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
        $payment_value = pg_submitted_form_list_payment_badge($form_payment);

        if ($payment_order && $may_open_orders) {
            $payment_value .= ' <a class="pg-link-secondary" href="view_order.php?id=' . $payment_order['id'] . '">'
                . ((($payment_order['order_number'] !== '') && ($payment_order['order_number'] !== '0'))
                    ? h(lang(array('string' => 'Order #{var:1}', 'vars' => array($payment_order['order_number']))))
                    : lang('Incomplete order'))
                . '</a>';
        }

        $output_payment = pg_submitted_form_status_row(lang('Payment'), $payment_value);

        // Paid, sent signed out, and the typed address has an account.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');
        $waits_line = pg_form_account_staff_line((int) $id);

        if ($waits_line !== '') {
            $output_payment .= pg_submitted_form_status_row(lang('Access'), h($waits_line));
        }

        // The button sits under the Summary's lines, inside the screen's form, so
        // it posts this separate form through its form attribute: a form
        // inside a form is dropped by the browser.
        $payment_waits = $payment_order && $may_open_orders && ($form_payment['state'] === 'unpaid') && pg_order_awaiting_payment($payment_order);
        $payment_shared_invoice = '';

        // Recorded on the invoice the order shares with others, not here.
        if ($payment_waits) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');
            $payment_shared_invoice = pg_order_shared_invoice_refusal_html((int) $payment_order['id'], ((int) $user['role'] < 3) || !empty($user['manage_erp']));
        }

        if ($payment_shared_invoice !== '') {
            $output_payment .= pg_submitted_form_status_row(lang('Invoice'), $payment_shared_invoice);
        } elseif ($payment_waits) {
            // The payment asked about, which the press records or nothing: the
            // part the gift cards left unpaid comes before the order's own.
            $payment_row = (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $payment_order['id'] . "'");
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
            $payment_question = (pg_order_gift_card_short_waits($payment_order)
                ? pg_order_short_text($payment_row, 'question')
                : lang('Record that the payment for this order has arrived?'))
                . pg_order_paid_mail_line($payment_row);
            $output_payment_button = '<button type="submit" form="pg_record_offline_payment" name="record_offline_payment" value="1" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h($payment_question) . '"><i class="bi bi-cash-coin" aria-hidden="true"></i>' . lang('Record an offline payment') . '</button>';
            $output_payment_form = '
                    <form id="pg_record_offline_payment" action="edit_submitted_form.php?id=' . $id . '" method="post">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $id . '" />
                        <input type="hidden" name="payment_part" value="' . h(pg_order_record_payment_plan($payment_order)) . '" autocomplete="off" />
                    </form>';
        }
    }

    // The Account card of a record without an account, and when one was given
    // to the account it has (includes/fn/record_sender_give.php).
    $output_give = array('card' => '', 'form' => '');
    $given_row = '';

    if ($submitted_forms_manager) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_give.php');
        $output_give = pg_record_give_card($id, $user, (string) ($liveform->field_error_texts()['give_to_user'] ?? ''));
        $given = pg_record_given($id, $submitter_id);

        if ($given !== null) {
            $given_row = pg_submitted_form_status_row(lang('Given to the Account'), get_relative_time(array('timestamp' => $given['at']))
                . (($given['by'] !== '') ? ' ' . lang(array('string' => 'by {var:1}', 'vars' => array(h($given['by'])))) : ''));
        }
    }

    // The order whose line made the record, for who may open orders.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');
    $made_by_order = pg_order_made_forms_order($id, $user);

    // Its order cancelled or its ticket given back, for everybody who reads
    // the record.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
    $ticket_state = pg_order_made_state_pill(pg_order_made_states(array($id))[(int) $id] ?? null);

    // The sender's address was over its limit for the day, so the form's
    // e-mails did not go (pg_cf_address_limit_outcome()).
    $address_limit_note = $submitted_forms_manager ? pg_cf_address_limit_note($id, $reference_code) : '';

    // The question before the delete, with what goes with the record and its
    // unpaid fee order, whose cancel may e-mail the customer.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
    $rows_held = (array) pg_coll_rows_held_ids(array($id), true);
    $delete_fee = pg_form_fee_delete_question(pg_form_fee_delete_read(array($id)), false, ($user['role'] < 3) || $user['manage_ecommerce']);
    $delete_confirm = pg_form_fee_delete_confirm(trim(pg_coll_rows_delete_question(lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('submitted form')))), count($rows_held), false, pg_coll_reference_named_count(array_merge(array($id), $rows_held)))
        . ' ' . $delete_fee['text']), $delete_fee['check']);

    // The day a form finished in a second sitting was first saved.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
    $first_saved = $submitted_forms_manager ? pg_form_finish_first_saved($id, $reference_code) : 0;

    // The submission's application programme entry: eligibility and the
    // note that lets a not eligible one in (includes/fn/application_programs.php).
    $output_application = $submitted_forms_manager ? pg_application_entry_card($id) : array('card' => '', 'form' => '');

    // The Reply card (includes/fn/form_reply.php): a reply e-mailed to the
    // person who sent the submission and kept under it. A refused reply
    // comes back with its text and the reason.
    $output_reply = array('card' => '', 'form' => '');

    if ($submitted_forms_manager) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

        $reply_address = (string) get_submitter_email_address($id);
        $output_reply = pg_form_reply_card(array(
            'id'               => $id,
            'address'          => validate_email_address($reply_address) ? $reply_address : '',
            'conversation_url' => pg_form_reply_conversation_url($id),
            'rows'             => pg_form_reply_rows($id),
            'request'          => pg_form_reply_request($id, function ($channel_id) use ($user) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

                return ws_can_read_channel(ws_rights_for_id((int) $user['id']), ws_channel($channel_id));
            }),
            'message'          => $liveform->field_in_session('reply_message') ? (string) $liveform->get_field_value('reply_message') : '',
            'error'            => (string) ($liveform->field_error_texts()['reply_message'] ?? ''),
        ));
    }

    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $output_workspace_button = ws_record_button($user, 'form', $id, trim($form_name . ' ' . $reference_code));
    }

    // A record that is not live on its designed record page (a draft, a
    // future date) is opened there for staff who may edit it, marked not
    // live (pg_sw_record_staff_preview()). A live record has no button.
    $output_page_button = pg_sw_record_staff_preview_panel_button(pg_sw_record_staff_preview_page_url(array(
        'id'             => $id,
        'page_id'        => $custom_form_page_id,
        'reference_code' => $reference_code,
        'address_name'   => $old_address_name,
    )));
    $output_summary_buttons = trim($output_payment_button . ' ' . $output_page_button . ' ' . $output_workspace_button);

    // A record of a content form (a blog post, a collection record) or of a
    // form whose records the site map lists is audited for SEO as a page of
    // its own (includes/fn/seo_record.php): its panel as Edit Page draws it.
    // Any other form visitors only submit has none.
    $output_seo_card = '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

    if (pg_seo_record_screen_shows(array((int) $custom_form_page_id))) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');
        require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');

        $output_seo_card = pg_submitted_form_status_card(lang('Search Engine Optimization'), pg_seo_record_panel($id) . pg_seo_render_run_script());
    }

    // The page a site's Edit button opened this screen from
    // (pg_sw_backend_edit_url()): saving or cancelling goes back there.
    // Only a path on this site.
    $send_to = pg_safe_redirect_path(pg_send_to_url(''), '/__none__');
    if ($send_to === '/__none__') $send_to = '';

    // The form editor. A manager or above finds the account as they type,
    // among the users they see on the users list (user_search_action.php);
    // the typed text can also be picked as it is, so a username outside that
    // list is still taken. The save checks the username either way. A role-3
    // forms manager cannot list users and types the username.
    $form_editor_value = $liveform->field_in_session('form_editor_username') ? $liveform->get_field_value('form_editor_username') : $form_editor_username;
    $form_editor_value = is_scalar($form_editor_value) ? trim((string) $form_editor_value) : '';

    if (pg_user_picker_may_search($user['role'])) {
        $output_form_editor_field = '<select class="form-control' . ($liveform->check_field_error('form_editor_username') ? ' is-invalid' : '') . '" id="form_editor_username" name="form_editor_username" data-pg-combobox data-pg-source="user_search_action.php?value=username" data-pg-min-length="2" data-pg-free-text data-placeholder="' . h(lang('Search for a user')) . '">
                                            <option value=""></option>'
            . (($form_editor_value !== '') ? '<option value="' . h($form_editor_value) . '" selected>' . h(pg_user_picker_label($form_editor_value, 'username')) . '</option>' : '') . '
                                        </select>' . pg_fields_script();
    } else {
        $output_form_editor_field = $liveform->output_field(array('type'=>'text', 'name'=>'form_editor_username', 'id'=>'form_editor_username', 'value'=>$form_editor_username, 'class'=>'form-control', 'maxlength'=>'100'));
    }

    // A record completed or reopened meanwhile has other buttons: a hidden
    // value of no field makes the open screen offer to be reloaded for them.
    $output_complete_shown = '<input type="hidden" name="complete_shown" value="' . (int) $complete . '" />';

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('form', $id);

    echo
    pg_page_shell(
        array(
            'title'=> lang('Edit Submitted Form'),
            'extra classes'=>'form pg-measure-edit',
            'icon'=>'form',
            'heading'=>lang('Edit Submitted Form'),
            'heading_description' => lang('View or update this submitted form. Office use only fields are also visible.'),
            'cancel'=>array('enable'=>'true','url'=>($send_to !== '') ? $send_to : 'view_submitted_forms.php'),
            'breadcrumb' => array(
                array('label' => lang('Forms'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_submitted_forms.php'),
                array('label' => lang('Edit Submitted Form')),
            ),
        )
    ) . '
<main id="content" class="container-fluid">
            ' . $form_markup['wysiwyg_javascript'] . (($form_markup['wysiwyg_javascript'] !== '') ? pg_submitted_form_was_editor_script() : '') . '
        ' . $liveform->output_errors() . '
        ' . $liveform->get_warnings() . '
        ' . $liveform->output_notices() . '
                    <form' . $form_markup['enctype'] . ' name="form" action="edit_submitted_form.php?id=' . $id . (($send_to !== '') ? '&amp;send_to=' . h(urlencode($send_to)) : '') . '" method="post"' . pg_record_form_attributes('form', $id, !$prefill || $history_revision) . '>
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $id . '" />
                        ' . $output_complete_shown . '
                        ' . (($send_to !== '') ? '<input type="hidden" name="send_to" value="' . h($send_to) . '" />' : '') . '
                        ' . pg_submitted_form_was_fields($liveform, $was_names) . '
                        ' . ($history_revision ? '<input type="hidden" name="restore_revision" value="' . (int) $history_revision['revision_no'] . '" />' : '') . '
                        ' . pg_submitted_form_layout(
                            pg_submitted_form_data_card($form_markup['fields'], ($history_revision ? pg_record_revision_loaded_notice($history_revision, $history_notes) : '')),
                            pg_submitted_form_status_card(lang('Summary'), '
                                        <dl class="pg-kv">'
                                . pg_submitted_form_status_row(lang('Status'), $status)
                                . pg_submitted_form_status_row(lang('Reference Code'), $reference_code)
                                . pg_submitted_form_status_row(lang('Custom Form'), h($form_name))
                                . pg_coll_rows_parent_row(pg_coll_rows_parent_of($custom_form_page_id, $reference_code))
                                . pg_submitted_form_contact_row($contact_id, $contact_name, pg_can_open_contact($user, $contact_id))
                                . $output_quiz_score_row
                                . (($made_by_order !== '') ? pg_submitted_form_status_row(lang('Made by order'), $made_by_order) : '')
                                . (($ticket_state !== '') ? pg_submitted_form_status_row(lang('Ticket'), $ticket_state) : '')
                                . $output_payment
                                . (($address_limit_note !== '') ? pg_submitted_form_status_row(lang('Automatic e-mails'), h($address_limit_note)) : '')
                                . pg_submitted_form_status_row(lang('Submitted Date'), $output_submitted)
                                . $given_row
                                . (($first_saved > 0) ? pg_submitted_form_status_row(lang('First Saved'), get_relative_time(array('timestamp' => $first_saved))) : '')
                                . pg_submitted_form_status_row(lang('Last Modified Date'), $output_last_modified) . '
                                        </dl>'
                                . (($output_summary_buttons !== '') ? '
                                        <div class="mt-4 d-flex flex-wrap gap-2">' . $output_summary_buttons . '</div>' : ''))
                            . $output_give['card']
                            . $output_seo_card
                            . $output_reply['card']
                            . $output_application['card']
                            . pg_submitted_form_status_card(lang('Form Editor'), '
                                        <label for="form_editor_username" class="form-label">' . lang('Username') . '</label>
                                        ' . $output_form_editor_field)
                            . pg_submitted_form_status_card(lang('Details'), '
                                        <dl class="pg-kv">'
                                . pg_submitted_form_status_row(lang('Address Name'), ($output_address_name ? $output_address_name : '-'))
                                . pg_submitted_form_status_row(lang('Tracking Code'), h($tracking_code ? $tracking_code : '-'))
                                . $output_affiliate_code
                                . pg_submitted_form_status_row(lang('Referring URL'), ($http_referer_text ? '<a class="pg-link-secondary" href="' . h(escape_url($http_referer)) . '" target="_blank">' . h($http_referer_text) . '</a>' : '-'))
                                . pg_submitted_form_status_row(MEMBER_ID_LABEL, h($member_id ? $member_id : '-'))
                                . pg_submitted_form_status_row(lang('IP Address'), h($output_ip_address)) . '
                                        </dl>'),
                            pg_save_bar_return_button() . '
                                        <button type="submit" name="delete_button" value="Delete" class="btn my-1  btn-solid theme-danger " ' . $delete_confirm . '><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>' . $output_buttons
                        ) . '
                    </form>' . $output_payment_form . $output_give['form'] . $output_reply['form'] . $output_application['form'] . '
                    ' . ($history_enabled ? pg_record_revision_history_markup($id, $page_id, (is_scalar($_GET['compare'] ?? null) ? (int) $_GET['compare'] : 0), $send_to) : '') . '
    
    ' . pg_ai_write_assets() . '
</main>' . output_footer();
    
    $liveform->remove_form();
    
// else form has been submitted
} else {
    validate_token_field();

    // Staff record that an offline payment for the record's fee order
    // arrived: the order screen's Payment Received (pg_order_mark_paid()),
    // which marks the record paid and announces form.paid.
    if (!empty($_POST['record_offline_payment'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');
        $form_payment = pg_form_payment_record($id);
        $payment_order = $form_payment ? $form_payment['order'] : null;

        if (!$submitted_forms_manager || !(($user['role'] < 3) || $user['manage_ecommerce'])) {
            log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        if (!$payment_order || ($form_payment['state'] !== 'unpaid') || !pg_order_awaiting_payment($payment_order)) {
            $liveform->mark_error('_error', lang('This order is not awaiting payment.'));
        } elseif (($payment_refusal = pg_order_payment_shown_refusal($payment_order, is_string($_POST['payment_part'] ?? null) ? $_POST['payment_part'] : '')) !== '') {
            $liveform->mark_error('_error', h($payment_refusal));
        } elseif (($payment_refusal = pg_order_shared_invoice_refusal((int) $payment_order['id'], ((int) $user['role'] < 3) || !empty($user['manage_erp']))) !== '') {
            $liveform->mark_error('_error', h($payment_refusal));
        } else {
            $audit_before = pg_audit_fetch('orders', $payment_order['id']);

            if (pg_order_record_payment($payment_order['id'], (int) $user['id'], pg_order_record_payment_plan($payment_order))) {
                pg_audit_record('update', 'orders', $payment_order['id'], $audit_before);
                $liveform->add_notice(lang('Payment recorded.'));
            } elseif (($form_payment = pg_form_payment_record($id)) && ($form_payment['state'] === 'paid')) {
                // Somebody recorded it since the read above.
                $liveform->add_notice(lang('Payment recorded.'));
            } else {
                // Its cancel was under way, so nothing was recorded.
                $liveform->mark_error('_error', lang('This order is not awaiting payment.'));
            }
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id);
    }

    // A record without an account given to the one that was chosen.
    if (!empty($_POST['give_record'])) {
        if (!$submitted_forms_manager) {
            log_activity(lang('access denied to forms'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_give.php');
        $given = pg_record_give($id, $_POST['give_to_user'] ?? 0, $user, $_SESSION['sessionusername']);

        if ($given['state'] === 'given') {
            $liveform->add_notice(h(lang(array('string' => 'The record was given to {var:1}.', 'vars' => array($given['name'])))));
        } else {
            $liveform->mark_error('give_to_user', h(pg_record_give_refusal($given['state'])));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id);
    }

    // A reply e-mailed to the person who sent the submission
    // (pg_form_reply_send()): kept only once the mailer took it; a refused
    // one comes back in the box with the reason.
    if (!empty($_POST['reply_send'])) {
        if (!$submitted_forms_manager) {
            log_activity(lang('access denied to forms'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');

        $reply_message = is_string($_POST['reply_message'] ?? null) ? $_POST['reply_message'] : '';

        // Sent once more after the first answer was lost: one e-mail, one
        // reply in the thread.
        $reply_error = pg_form_saved_once_answer('form_reply', function () use ($id, $user, $reply_message) {
            // A colleague answered after this screen was opened: their reply is
            // shown and the text stays; the next press sends it.
            $reply_newer = pg_form_reply_newer(pg_form_reply_rows($id), $_POST['reply_seen'] ?? null, (int) $user['id']);

            if ($reply_newer !== null) {
                $error = lang(array('string' => '{var:1} has already answered this submission. Read that reply below; press Send reply again to send yours too.', 'vars' => array(pg_form_reply_who($reply_newer))));
            } elseif (pg_form_reply_request_newer(pg_form_reply_request($id), $_POST['request_seen'] ?? null)) {
                // The same for an answer sent from the submission's support request.
                $error = lang('The support request of this submission has already been answered. Press Send reply again to send yours too.');
            } else {
                $error = pg_form_reply_send($id, (int) $user['id'], $reply_message);
            }

            return array('success' => ($error === ''), 'error' => $error);
        })['error'];

        if ($reply_error === '') {
            $liveform->add_notice(h(lang('The reply was sent.')));
        } else {
            $liveform->assign_field_value('reply_message', $reply_message);
            $liveform->mark_error('reply_message', h($reply_error));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id);
    }

    // A not eligible application entry let in with a note, by someone who
    // runs the form's records.
    if (!empty($_POST['application_override'])) {
        $application = $submitted_forms_manager ? pg_application_entry_for_form($id) : null;

        if (($application !== null) && pg_application_entry_override($application['entry'], is_string($_POST['application_note'] ?? null) ? $_POST['application_note'] : '', (int) $user['id'])) {
            $liveform->add_notice(h(lang('The entry is let in.')));
        } else {
            $liveform->add_error(h(lang('Write why the entry is let in.')));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id);
    }

    // A correction link mailed to a not eligible entry's submitter.
    if (!empty($_POST['application_fix_send'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_jurors.php');
        $application = $submitted_forms_manager ? pg_application_entry_for_form($id) : null;
        $application_fix = ($application !== null) ? pg_application_fix_send($application) : lang('The correction link could not be made.');

        if ($application_fix === '') {
            $liveform->add_notice(h(lang('The correction link was sent.')));
        } else {
            $liveform->add_error(h($application_fix));
        }

        go(URL_SCHEME . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id);
    }

    // if form was selected for deletion
    if (isset($_POST['delete_button'])) {
        // assume that the user does not have delete access until we find out otherwise
        $delete_access = FALSE;
        
        // if the user is greater than a user role,
        // or if user has access to manage forms and can edit the folder the form is in,
        // or if the user is deleting this from a form item view page and submitted forms are editable by a registered user from the form item view page,
        // or if the user is deleting this from a form item view page and the user is the submitter and the form item view page allows users to edit their submissions,
        // then the user has access to edit and delete submitted form
        // the only type of user that can edit but cannot delete are form editors
        if (
            ($user['role'] < 3)
            || ((pg_page_edit_access($custom_form_page_id, $folder_id) == true) && ($user['manage_forms'] == true))
            || ((!empty($_POST['form_item_view_page_id'])) && ($submitted_form_editable_by_registered_user == '1'))
            || ((!empty($_POST['form_item_view_page_id'])) && ($user['id'] == $submitter_id) && ($submitted_form_editable_by_submitter == '1'))
        ) {
            $delete_access = TRUE;
        }
        
        // if the user does not have delete access (e.g. form editor), then log activity and output error
        if ($delete_access == FALSE) {
            log_activity(lang('access denied to delete submitted form'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
        
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

        // The staff's screen asked whether the customer is told of the fee
        // order's cancel. The sender reads it on the page; a record somebody
        // else deletes from the site is told as every cancel is.
        $own_delete = !$submitted_forms_manager && ((int) $user['id'] > 0) && ((string) $user['id'] === (string) $submitter_id);
        $fee_ask = array('service' => true, 'by_customer' => $own_delete, 'user_id' => (int) $user['id'],
            'mail' => $own_delete ? false : (empty($_POST['form_item_view_page_id']) ? !empty($_POST['tell_customer']) : null));

        // The record with its files, signatures, views and comment thread.
        $deleted_files = pg_submitted_form_delete($id, $fee_ask);

        if ($deleted_files === false) {
            output_error(lang('Query failed.'));
        }

        foreach ($deleted_files as $deleted_file) {
            log_activity(lang(array('string'=>'file ({var:1}) was deleted because the submitted form (form name: {var:2}, reference code: {var:3}) for the file was deleted','vars'=>array($deleted_file,$form_name,$reference_code) )), $_SESSION['sessionusername']);
        }

        log_activity(lang(array('string'=>'submitted form (form name: {var:1}, reference code: {var:2}) was deleted','vars'=>array($form_name,$reference_code) )), $_SESSION['sessionusername']);

        // What became of its fee order.
        $fee_results = pg_form_fee_delete_results();
        $fee_notices = $own_delete
            ? (($fee_results !== array()) ? array(array('warning' => false, 'html' => h(pg_form_fee_delete_sender_text($fee_results)))) : array())
            : pg_form_fee_delete_notices($fee_results, count($fee_results) > 1, ($user['role'] < 3) || $user['manage_ecommerce']);
        
        // if the there is a form list view send to, then forward user there
        if ((isset($_POST['form_list_view_send_to']) == TRUE) && ($_POST['form_list_view_send_to'] != '')) {
            // Get the form list view page id for this form item view in order to setup liveform correctly.
            $query = "SELECT page_id FROM form_list_view_pages WHERE form_item_view_page_id = ?";
            $result = db_q($query, array((string) ($_POST['form_item_view_page_id'] ?? ''))) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $form_list_view_page_id = $row['page_id'];

            // If a form list view page was found, then add notice.
            if ($form_list_view_page_id != '') {
                $liveform->remove_form();
                $liveform_form_list_view = new liveform('form_list_view', $form_list_view_page_id);
                
                // add notice that submitted form has been deleted
                $liveform_form_list_view->add_notice(lang('The submitted form has been deleted.'));

                foreach ($fee_notices as $fee_notice) {
                    $liveform_form_list_view->add_notice($fee_notice['html']);
                }
            }
            
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_POST['form_list_view_send_to'] ?? '')));
            
        // else somebody who does not manage the form deleted it on the site and
        // the address named no list: the panel's list is closed to them, so
        // they go to a list the record was opened from, else to the home page
        } elseif (!$submitted_forms_manager) {
            $liveform->remove_form();
            $deleted_list = pg_submitted_form_deleted_list_page($_POST['form_item_view_page_id']);

            if ($deleted_list['page_id'] > 0) {
                $liveform_form_list_view = $deleted_list['classic'] ? new liveform('form_list_view', $deleted_list['page_id']) : new liveform('form_list_view');
                $liveform_form_list_view->add_notice(lang('The submitted form has been deleted.'));
            }

            go(PATH . (($deleted_list['page_id'] > 0) ? encode_url_path(get_page_name($deleted_list['page_id'])) : ''));

        // else forward user to view submitted forms in backend
        } else {
            $liveform->remove_form();
            $liveform_view_submitted_forms = new liveform('view_submitted_forms');
            
            // add notice that submitted form has been deleted
            $liveform_view_submitted_forms->add_notice(lang('The submitted form has been deleted.'));

            foreach ($fee_notices as $fee_notice) {
                $liveform_view_submitted_forms->{$fee_notice['warning'] ? 'add_warning' : 'add_notice'}($fee_notice['html']);
            }
            
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php');
        }
        
        
        
    // else form was not selected for deletion, so form is being edited
    } else {
        // A list sent for a field that takes one answer is refused; the other
        // answers stay as typed.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_lists.php');
        pg_request_take_fields($liveform, pg_submitted_form_list_fields($custom_form_page_id));
        
        $sql_form_editor = "";

        // The changes somebody else made while this form was open that this
        // save replaces (includes/fn/submitted_form_meanwhile.php).
        $replaced_changes = array();
        
        // if the user is a submitted forms manager for this submitted form
        // (i.e. manager or above or has access to manage forms and has edit access to the folder for the custom form)
        // and the form editor field appeared on the form
        // then prepare SQL to update form editor
        if (
            ($submitted_forms_manager == TRUE)
            && ($liveform->field_in_session('form_editor_username') == TRUE)
        ) {
            $stored_form_editor = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $form_editor_user_id . "'");

            // A form editor a colleague gave meanwhile stays.
            if (pg_submitted_form_keep_stored($liveform, array('id' => 'form_editor_username', 'type' => 'text box'), $stored_form_editor)) {
                $sql_form_editor = "";

            // if a username was entered, then validate username
            } elseif ($liveform->get_field_value('form_editor_username') != '') {
                // try to find a user with the username that was entered for the form editor
                $query = "SELECT user_id FROM user WHERE " . pg_email_address_sql('user_username', $liveform->get_field_value('form_editor_username'));
                $result = db_q($query, array()) or output_error('Query failed.');
                
                // if a user was found, then prepare SQL for updating form editor
                if (mysqli_num_rows($result) > 0) {
                    $row = mysqli_fetch_assoc($result);
                    $sql_form_editor = "form_editor_user_id = '" . $row['user_id'] . "',";
                    
                // else a user was not found, so prepare error
                } else {
                    $liveform->mark_error('form_editor_username', lang('Please enter a valid username for the form editor.'));
                }
                
            // else a username was not entered, so prepare to set an empty form editor
            } else {
                $sql_form_editor = "form_editor_user_id = '0',";
            }

            if (pg_submitted_form_replaces_change(array('type' => 'text box'), $liveform->get_field_value('form_editor_username'), $liveform->get_field_value('form_editor_username_opened'), $stored_form_editor)) {
                $replaced_changes[] = pg_submitted_form_replaced_item(array('label' => lang('Form Editor')), array($stored_form_editor));
            }
        }
        
        // get page id
        $query = "SELECT page_id
                 FROM forms
                 WHERE forms.id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        $page_id = $row['page_id'];
        
        // get all fields for this form
        $fields = db_items(
            "SELECT
                id,
                name,
                rss_field,
                label,
                type,
                multiple,
                wysiwyg,
                contact_field,
                required,
                office_use_only,
                upload_folder_id,
                maxlength"
            . ((function_exists('pg_cf_form_fields_has_column') && pg_cf_form_fields_has_column('validation_regex'))
                ? ",\n                validation_regex,\n                validation_message"
                : ",\n                '' AS validation_regex,\n                '' AS validation_message")
            . (pg_schema_has('form_fields', 'rules') ? ",\n                rules" : ",\n                '' AS rules") . "
             FROM form_fields
             WHERE
                (page_id = '$page_id')
                AND (type != 'information')
             ORDER BY sort_order");


        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

        // The button that was pressed, and the status the save leaves.
        $pressed_button = '';

        foreach (array('save_for_later_button', 'incomplete_button', 'complete_button', 'save_button') as $status_button) {
            if ($liveform->field_in_session($status_button)) {
                $pressed_button = $status_button;
                break;
            }
        }

        $new_complete = pg_submitted_form_edit_status($pressed_button, $complete);

        // The fields this save leaves as they are stored: an answer older
        // than the field's type shown as it was given, a field added after
        // the submission was sent that is still empty, and one a colleague
        // changed while this screen was open and nobody touched on it.
        $stored_answers = array();
        $untouched_answers = array();

        $stored_files = array();

        foreach (db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . (int) $id . "' ORDER BY id") as $stored_row) {
            $stored_answers[(int) $stored_row['form_field_id']][] = (string) $stored_row['data'];

            if ((int) $stored_row['file_id'] > 0) {
                $stored_files[(int) $stored_row['form_field_id']] = true;
            }
        }

        $site_rule_kinds = $submitted_forms_manager ? array() : pg_reference_visitor_kinds(pg_coll_field_kinds((int) $page_id), $stored_answers, $liveform);

        // Who the save loop below lets write an office use only field.
        $office_use_only_access = (
            ($user['role'] < 3)
            || ((pg_page_edit_access($custom_form_page_id, $folder_id) == true) && ($user['manage_forms'] == TRUE))
            || ($user['id'] == $form_editor_user_id)
        );

        // A visitor's save writes the fields the page offers. Any other one
        // reads as it is stored, for the checks and the page's hook code.
        $not_offered = array();
        $refused_changes = array();
        $page_layouts = $submitted_forms_manager ? null : pg_submitted_form_page_layouts($_POST['form_item_view_page_id']);

        if ($page_layouts !== null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_page_own_form.php');
            $own_form_fields = pg_own_form_page_fields($_POST['form_item_view_page_id']);

            foreach ($fields as $field) {
                if (pg_submitted_form_page_offers($field, $page_layouts, $own_form_fields)) {
                    continue;
                }

                if (
                    (($field['office_use_only'] == 0) || $office_use_only_access)
                    && pg_submitted_form_sends_change($liveform, $field, $stored_answers[(int) $field['id']] ?? array(), $page_id, $id)
                ) {
                    $refused_changes[] = $field;
                }

                $not_offered[] = $field['id'];
                $untouched_answers[] = $field['id'];
                $liveform->assign_field_value('rows_' . $field['id'], '');

                if (($field['type'] != 'file upload') && ($field['type'] != 'signature')) {
                    $stored_answer = $stored_answers[(int) $field['id']] ?? array('');
                    $liveform->assign_field_value($field['id'], pg_submitted_form_shown_answer($field, (count($stored_answer) > 1) ? $stored_answer : $stored_answer[0]));
                }
            }
        }

        // A visitor's rows are written from the posted list alone: a rows
        // field drawn as a text box of its codes stays as it is stored.
        if (!$submitted_forms_manager) {
            $rows_kinds = pg_coll_field_kinds((int) $page_id);

            foreach ($fields as $field) {
                if (!pg_coll_is_rows_field($field['id'], $rows_kinds) || in_array($field['id'], $not_offered, true)) {
                    continue;
                }

                if (
                    (($field['office_use_only'] == 0) || $office_use_only_access)
                    && (pg_coll_rows_posted($liveform->get_field_value('rows_' . $field['id'])) === null)
                    && pg_submitted_form_sends_change($liveform, $field, $stored_answers[(int) $field['id']] ?? array(), $page_id, $id)
                ) {
                    $refused_changes[] = $field;
                }

                $untouched_answers[] = $field['id'];
            }

            pg_coll_rows_visitor_values($liveform, $page_id, (string) $id);
        }

        // Before the checks: the address name's reads the slug and the title.
        foreach ($fields as $field) {
            if (in_array($field['id'], $not_offered, true)) {
                continue;
            }

            $stored_answer = $stored_answers[(int) $field['id']] ?? array();

            if (!$stored_answer || ($field['type'] == 'file upload') || ($field['type'] == 'signature')) {
                continue;
            }

            if (($field['office_use_only'] != 0) && !$office_use_only_access) {
                continue;
            }

            if (pg_submitted_form_keep_stored($liveform, $field, pg_submitted_form_shown_answer($field, (count($stored_answer) > 1) ? $stored_answer : $stored_answer[0]))) {
                $untouched_answers[] = $field['id'];
            }
        }

        // The questions the form's own rules hide for these answers: their
        // sender never saw them, so none of them is a missing answer. An
        // answer this save does not write counts as it is stored, whatever
        // was posted for it.
        $not_written = array();

        // The signature its sender still owes a form saved for later.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
        $to_sign = pg_form_finish_to_sign($id, $fields, $complete, $user['id'], $submitter_id);

        foreach ($fields as $field) {
            if ((($field['office_use_only'] != 0) && !$office_use_only_access)
                || (!pg_submitted_form_edit_writes_field($field) && !in_array((int) $field['id'], $to_sign, true))) {
                $not_written[] = $field['id'];
            }
        }

        $posted_answers = pg_submitted_form_posted_answers($liveform, $fields, $submitted_forms_manager, array_merge($not_offered, $not_written));
        $rule_hidden = pg_submitted_form_rule_hidden($page_id, $id, $posted_answers);

        // What the form's visitor rules compare an edit from a record page with.
        $rule_stored = $office_use_only_access ? array() : pg_submitted_form_rule_stored($id, $fields);

        // The fields this save does not ask for, id => whether nobody was
        // ever asked: the rows fields' own check below reads them.
        $spared_fields = array();

        // Loop through fields in order to validate them.
        foreach ($fields as $field) {
            if (in_array($field['id'], $not_offered, true)) {
                continue;
            }

            $not_asked = false;
            $keeps_file = false;

            if (($field['type'] != 'file upload') && ($field['type'] != 'signature')) {
                $stored_answer = $stored_answers[(int) $field['id']] ?? array();
                $not_asked = pg_submitted_form_not_asked($liveform->get_field_value($field['id']), $stored_answer);

                $untouched = pg_submitted_form_answer_untouched($field, $liveform->get_field_value($field['id']), $stored_answer, isset($stored_files[(int) $field['id']]));
                $keeps_file = $untouched && isset($stored_files[(int) $field['id']]);

                if ($not_asked || $untouched) {
                    $untouched_answers[] = $field['id'];
                }
            } else if ($field['type'] == 'file upload') {
                // A field the sender left empty has a row without a file.
                $not_asked = !isset($stored_answers[(int) $field['id']]);
            }

            $spared = isset($rule_hidden[(string) $field['id']]) || ($not_asked && $complete && $submitted_forms_manager);

            if ($spared) {
                $spared_fields[(int) $field['id']] = $not_asked;
            }

            // If field is required and the visitor clicked complete button
            // (for incomplete form) or save button (for complete form), or
            // saved for later a form somebody completed meanwhile,
            // then determine if field appeared on form and should be required.
            // Staff correcting a complete submission are not asked for the
            // answer to a question its sender never saw, and a file given
            // while the question asked for one is an answer.
            if (
                $field['required']
                and !$spared
                and !$keeps_file
                and
                (
                    $liveform->field_in_session('complete_button')
                    or $liveform->field_in_session('save_button')
                    or (($pressed_button === 'save_for_later_button') and $new_complete)
                )
            ) {
                // If field is a file upload type then determine if field should be required, in a certain way.
                if ($field['type'] == 'file upload') {
                    // If field appeared on form and a file was not uploaded as a replacement, then check if there is an existing file.
                    if (
                        (isset($_FILES[$field['id']]) == true)
                        && ($_FILES[$field['id']]['name'] == '')
                    ) {
                        $file_id = db_value(
                            "SELECT files.id
                            FROM form_data
                            LEFT JOIN files on form_data.file_id = files.id
                            WHERE
                                (form_data.form_id = '" . $id . "')
                                AND (form_data.form_field_id = '" . $field['id'] . "')");

                        // If there is not an existing file, then add error.
                        if ($file_id == '') {
                            $error_message = '';
                            
                            if (pg_submitted_form_field_caption($field) !== '') {
                                $error_message = lang(array('string'=>'{var:1} is required.','vars'=>h(pg_submitted_form_field_caption($field))));
                            }
                            
                            $liveform->mark_error($field['id'], $error_message);
                        }
                    }
                    
                // Otherwise field is not a file upload type, so determine if field should be required, in a different way.
                } else {
                    // If field appeared on form, then require field.
                    if (isset($_POST[$field['id']]) == true) {
                        $error_message = '';
                        
                        if (pg_submitted_form_field_caption($field) !== '') {
                            $error_message = lang(array('string'=>'{var:1} is required.','vars'=>h(pg_submitted_form_field_caption($field))));
                        }
                        
                        $liveform->validate_required_field($field['id'], $error_message);
                    }
                }
            }

            if (in_array($field['id'], $untouched_answers, true)) {
                continue;
            }

            if (in_array((int) $field['id'], $to_sign, true)
                && !$liveform->check_field_error($field['id'])
                && ($liveform->get_field_value($field['id']) != '')
                && (pg_signature_png_from_data_url($liveform->get_field_value($field['id'])) === false)) {
                $liveform->mark_error($field['id'], pg_signature_refusal_message($liveform->get_field_value($field['id'])));
            }

            pg_submitted_form_check_field($liveform, $field, $page_id, $pretty_urls, (string) $id);

            // A visitor's edit from a form item view page is held to the site
            // form's maximum length, pattern and option list; the forms'
            // managers are not, as with the site form's visitor rules.
            // A reference names a record the site shows them, or one the
            // record holds already.
            if (!$submitted_forms_manager) {
                pg_submitted_form_check_site_rules($liveform, $field, $site_rule_kinds,
                    pg_submitted_form_option_values($field['id']),
                    pg_submitted_form_stored_values($id, $field['id']));
            }

            // Nor are the record's form editor and the staff held to "Not
            // before today" and "Require this field if".
            if (!$office_use_only_access) {
                pg_submitted_form_check_visitor_rules($liveform, $field, $fields, $posted_answers + $rule_stored, $rule_stored, $rule_hidden,
                    isset($_POST[$field['id']]) || isset($_FILES[$field['id']]),
                    ($new_complete == 1) || ($pressed_button === 'save_button'), ($new_complete == 1) && !$complete);
            }
        }

        // Nor to "Not before this field", which looks at two dates.
        if (!$office_use_only_access) {
            pg_submitted_form_check_date_order($liveform, $fields, $posted_answers + $rule_stored, $rule_stored, $rule_hidden,
                array_filter(array_column($fields, 'id'), function ($field_id) { return isset($_POST[$field_id]); }), ($new_complete == 1) && !$complete);
        }

        // The rows of a collection's rows fields, checked before anything is
        // written (includes/fn/collection_rows.php); a record saved
        // incomplete asks no row field to be filled. An office use only
        // rows field is written by whoever the save loop below lets write it.
        $replaced_rows = pg_coll_rows_screen_keep($liveform, $page_id, $id, $office_use_only_access);
        pg_coll_rows_screen_check($liveform, $page_id, (string) $id,
            ($new_complete == 1) || ($pressed_button === 'save_button'),
            $office_use_only_access, !$submitted_forms_manager, $not_offered, $spared_fields);

        // If hooks are enabled and visitor is editing this form from a form item view page,
        // and there is hook code, then run it.
        if (
            (defined('PHP_REGIONS') and PHP_REGIONS === true)
            && (!empty($_POST['form_item_view_page_id']))
            && ($hook_code != '')
        ) {
            $values_before_hook = array_map(array($liveform, 'get_field_value'), $untouched_answers);

            eval(prepare_for_eval($hook_code));

            // A value the hook code changed is written, also in a field this
            // save would have left as it is stored.
            $untouched_answers = pg_submitted_form_untouched_by_hook($liveform, $untouched_answers, $values_before_hook);
        }
        
        // Completing a draft of an application programme's form is refused
        // outside the programme's period, as a new entry is
        // (includes/fn/application_programs.php); the forms' managers may
        // always complete it.
        if (!$submitted_forms_manager && !$complete && $liveform->field_in_session('complete_button')) {
            $application_refusal = pg_application_submit_refusal($custom_form_page_id);

            if ($application_refusal !== '') {
                $liveform->add_error(h($application_refusal));
            }
        }

        // Nor is a draft completed into a form switched off since it was saved,
        // or into a second answer to a form that takes one of each member.
        if (!$office_use_only_access && !$complete && $new_complete) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_one_answer.php');
            $draft_refusal = pg_form_draft_refusal($custom_form_page_id, $id, $reference_code, $submitter_id);

            if ($draft_refusal !== '') {
                $liveform->add_error(h($draft_refusal));
            }
        }

        // The sender's own first finish of a draft (includes/fn/form_finish.php)
        // is checked, gives and is charged as a form sent in one go.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
        $finish = null;

        if (!$complete && $new_complete && pg_form_finish_by_sender($submitted_forms_manager, $user['id'], $submitter_id)) {
            $finish = pg_form_finish_check($liveform,
                array('page_id' => $custom_form_page_id, 'id' => $id, 'reference_code' => $reference_code, 'user_id' => $submitter_id),
                $fields, $untouched_answers, $rule_hidden);
        }

        // if an error does not exist
        if ($liveform->check_form_errors() == false) {


            // The item as it was, for its revision (collection items only;
            // includes/fn/record_revisions.php).
            $revision_before = pg_record_revision_before($id);

            // A revision loaded from the History section: only the panel's
            // own users load one, and only a revision of this item counts.
            $restore_revision = null;

            if ($submitted_forms_manager && $revision_before && !empty($_POST['restore_revision']) && is_scalar($_POST['restore_revision'])) {
                $restore_revision = pg_record_revision_get($id, (int) $_POST['restore_revision']);
            }

            // File fields this save uploaded to or emptied itself: a restore
            // leaves them as this save made them.
            $files_changed = array();

            // What to say of each upload the server could not keep.
            $uploads_failed = array();

            foreach ($fields as $field) {
                if (in_array((int) $field['id'], $replaced_rows, true)) {
                    $replaced_changes[] = pg_submitted_form_replaced_item($field, array(pg_coll_rows_stored($id, $field['id'])), 'rows');
                }
            }

            // The account staff ticked off the record: only for an address
            // this save changes, or a colleague changed to the same one since
            // the screen opened.
            $sender_leaves = 0;

            if ($submitted_forms_manager && empty($_POST['form_item_view_page_id']) && ($liveform->get_field_value('record_sender_leaves') == 1)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');
                $sender_opened = $sender_posted = array();

                foreach (pg_record_sender_addresses($id) as $sender_field_id => $sender_address) {
                    if (isset($_POST[$sender_field_id])) {
                        $sender_posted[$sender_field_id] = $liveform->get_field_value($sender_field_id);
                        $sender_was = json_decode((string) $liveform->get_field_value($sender_field_id . '_was'), true);
                        $sender_opened[$sender_field_id] = is_array($sender_was) ? (string) ($sender_was[0] ?? '') : $sender_address;
                    }
                }

                if (pg_record_sender_address_changes(pg_record_sender_addresses($id), $sender_posted) || pg_record_sender_address_changes($sender_opened, $sender_posted)) {
                    $sender_leaves = (int) $liveform->get_field_value('record_sender');
                }
            }

            // The folder the stored choice files the uploads in, and the files
            // this save stores: they follow the choice once it is written.
            $option_folder = pg_submitted_form_option_folder($id, $page_id);
            $stored_uploads = array();

            // Whether this save is the one that completes the record.
            $completed_now = $new_complete && pg_submitted_form_take_complete($id);

            // update form
            $query = "UPDATE forms
                     SET
                        complete = '$new_complete',
                        $sql_form_editor
                        last_modified_user_id = '" . $user['id'] . "',
                        last_modified_timestamp = UNIX_TIMESTAMP()
                     WHERE id = '" . $id . "'";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

            // Loop through all fields in order to save data for each one.
            foreach ($fields as $field) {
                // A signature keeps the row written when the form was created.
                if (!pg_submitted_form_edit_writes_field($field)) {
                    continue;
                }

                // if this is not an office use only field or the user has access to edit office use only fields, then update field
                if (($field['office_use_only'] == 0) || $office_use_only_access) {
                    // If field is a file upload type then save data in a certain way.
                    if ($field['type'] == 'file upload') {
                        // If this field appeared on the form, then determine if we need to save data for it.
                        if ((isset($_FILES[$field['id']]) == true) && !in_array($field['id'], $not_offered, true)) {
                            // If a new file was uploaded, then deal with that.
                            if ($_FILES[$field['id']]['name'] != '') {
                                $user_id = '';

                                // If the user is logged in, then store user id.
                                if (USER_LOGGED_IN == true) {
                                    $user_id = USER_ID;
                                }

                                // The new file is stored first: when the server cannot
                                // keep it (a full disk), the file the record has stays
                                // and the page says so.
                                $file_id = pg_submitted_form_store_upload($field, $user_id);

                                if ($file_id <= 0) {
                                    $uploads_failed[] = h(lang(array('string' => 'The server could not accept {var:1}. Please try again.', 'vars' => array(pg_basename((string) $_FILES[$field['id']]['name'])))));
                                    continue;
                                }

                                $stored_uploads[] = $file_id;
                                $files_changed[] = $field['id'];
                                $replaced_changes[] = pg_submitted_form_replaced_file($field, $liveform->get_field_value($field['id'] . '_opened'), pg_submitted_form_stored_file($id, $field['id']));

                                // The file it replaces goes, with the field's rows
                                // (the same replacement the API's update uses).
                                $removed_file = pg_submitted_form_set_upload($id, $field, $file_id);

                                // A corrected document sent under the same name keeps
                                // the address the first one was shared by.
                                pg_submitted_form_upload_take_name($file_id, (string) $_FILES[$field['id']]['name'], $removed_file);

                                if ($removed_file !== '') {
                                    log_activity(lang(array('string'=>'file ({var:1}) was deleted because a visitor uploaded a new file to replace it for the submitted form (form name: {var:2}, reference code: {var:3})','vars'=>array($removed_file,$form_name,$reference_code) )), $_SESSION['sessionusername']);
                                }

                            // Otherwise if this field is optional and the existing file was set to be deleted, then delete it.
                            } else if (
                                ($field['required'] == 0)
                                && ($liveform->get_field_value($field['id'] . '_delete_file') == 1)
                            ) {
                                $files_changed[] = $field['id'];
                                $replaced_changes[] = pg_submitted_form_replaced_file($field, $liveform->get_field_value($field['id'] . '_opened'), pg_submitted_form_stored_file($id, $field['id']));

                                $removed_file = pg_submitted_form_remove_upload($id, $field['id']);

                                if ($removed_file !== '') {
                                    log_activity(lang(array('string'=>'file ({var:1}) was deleted for the submitted form (form name: {var:2}, reference code: {var:3})','vars'=>array($removed_file,$form_name,$reference_code) )), $_SESSION['sessionusername']);
                                }

                                // Insert blank form_data record.  We are not sure if this is necessary,
                                // however, we appear to do this when a submitted form is originally created,
                                // when a file is not uploaded, so we have decided to also do it here.
                                db(
                                    "INSERT INTO form_data (
                                        form_id,
                                        form_field_id,
                                        name)
                                    VALUES (
                                        '" . $id . "',
                                        '" . $field['id'] . "',
                                        '" . escape($field['name']) . "')");
                            }
                        }

                    // Otherwise the field is not a file upload type so save data in a different way.
                    } else {
                        // if field appeared on form
                        if ((isset($_POST[$field['id']]) == true) && !in_array($field['id'], $untouched_answers, true)) {
                            $stored_answer = $stored_answers[(int) $field['id']] ?? array();

                            if ($stored_answer && pg_submitted_form_replaces_change($field, $liveform->get_field_value($field['id']), $liveform->get_field_value($field['id'] . '_opened'),
                                pg_submitted_form_shown_answer($field, (count($stored_answer) > 1) ? $stored_answer : $stored_answer[0]))) {
                                $replaced_changes[] = pg_submitted_form_replaced_item($field, $stored_answer);
                            }

                            $replaced_rows = pg_submitted_form_answer_rows($id, $field['id']);

                            // A visitor's rich text is filtered as the site's
                            // form filters it; a forms manager's is kept.
                            pg_submitted_form_save_value($liveform, $id, $field, !$submitted_forms_manager);
                            pg_submitted_form_answer_rows_delete($replaced_rows) or output_error('Query failed.');
                        }
                    }
                }
            }

            pg_submitted_form_files_follow_option($id, $page_id, $option_folder, $stored_uploads);

            if ($restore_revision) {
                pg_record_revision_restore_files($id, $page_id, $restore_revision, $files_changed);
            }

            // If pretty URLs are enabled, then update address name.
            if ($pretty_urls == true) {
                $new_address_name = update_submitted_form_address_name($id);
            }

            // The rows of its rows fields, before the record's revision is
            // taken, so its History holds the list as saved.
            $rows_failed = array_merge($uploads_failed, pg_coll_rows_screen_write($liveform, $page_id, $id, ($new_complete == 1), $user['id'], $office_use_only_access, !$submitted_forms_manager));

            // Once every answer is stored: the signature covers them.
            pg_form_finish_sign($liveform, $id, $page_id, $fields, $to_sign);

            pg_record_revision_after($id, $revision_before, $restore_revision ? 'restore' : 'edit', $user['id']);

            // After the revision: the notice links to the one that holds
            // the text this save replaced.
            $save_warnings = array_merge($rows_failed, pg_submitted_form_replaced_notices($id, array_filter($replaced_changes), (int) $user['id'], $submitted_forms_manager));

            // Before what a completed record sends, so that goes to the
            // record's account and contact as they are now.
            $sender_notice = '';

            if ($sender_leaves > 0) {
                $record_sender = pg_record_sender($id);
                $sender_left = pg_record_sender_leave($id, $sender_leaves, $_SESSION['sessionusername'], (int) $user['id']);
                $sender_texts = pg_record_sender_texts($sender_left, ($record_sender !== null) ? pg_record_sender_name($user, $record_sender) : '');
                $sender_notice = h($sender_texts['notice']);

                if ($sender_texts['warning'] !== '') {
                    $save_warnings[] = h($sender_texts['warning']);
                }

                foreach (pg_record_sender_fee_notices($sender_left, ($user['role'] < 3) || $user['manage_ecommerce']) as $fee_notice) {
                    if ($fee_notice['warning']) {
                        $save_warnings[] = $fee_notice['html'];
                    } else {
                        $sender_notice .= (($sender_notice !== '') ? ' ' : '') . $fee_notice['html'];
                    }
                }

                if ($sender_left['state'] === 'moved') {
                    $contact_id = (int) db_value("SELECT contact_id FROM forms WHERE id = '" . (int) $id . "'");
                }
            }

            // Incomplete before and completed now: what a completed record
            // sends (notification e-mails, auto e-mail campaigns, the entry
            // of the form's open application programme), as the list's
            // Status and the designer's Publish send it.
            if ($completed_now) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

                $finish = ($finish !== null) ? pg_form_finish($custom_form_page_id, $id, $finish) : null;

                if ($finish === null) {
                    pg_form_status_keep($id, $reference_code, 0, 1);
                }

                pg_submitted_form_completed_actions($custom_form_page_id, $id, $contact_id, $finish);

                // Finished by its sender: staff find it in the bell, as a
                // form sent in one go.
                if (!$submitted_forms_manager) {
                    create_notification(array('action' => 'form_submited', 'type' => 'success', 'form_id' => $id, 'title' => $reference_code, 'user' => ''));
                }
            }
            
            if (!$new_complete) {
                pg_form_status_keep($id, $reference_code, $complete, 0);
            }

            log_activity(lang(array('string'=>'submitted form (form name: {var:1}, reference code: {var:2}) was modified','vars'=>array($form_name,$reference_code))), $_SESSION['sessionusername']);

            if ($refused_changes) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_refused_answers.php');
                $save_warnings[] = pg_form_refused_sentence();
                $refused_to_log = pg_form_refused_to_log((int) $_POST['form_item_view_page_id'], $refused_changes);

                if ($refused_to_log) {
                    log_activity(
                        pg_submitted_form_refused_line($refused_to_log, get_page_name((int) $_POST['form_item_view_page_id']), $form_name, $reference_code),
                        $_SESSION['sessionusername']);
                }
            }

            // Saved complete by someone who may edit the form's records: its
            // texts go to the languages that translate on save. A submitter
            // or form editor editing their own record does not spend the
            // site's engine credit.
            if ($submitted_forms_manager && $new_complete) {
                pg_tr_records_saved($custom_form_page_id, $user['id']);
            }

            // The sender pays the fee of the form next; what the save could
            // not keep is said when they come back to the record.
            if (!$submitted_forms_manager && ($finish !== null) && ($finish['fee'] !== null)) {
                $liveform->remove_form();
                $liveform_form_item_view = new liveform('form_item_view');

                foreach ($save_warnings as $save_warning) {
                    $liveform_form_item_view->add_warning($save_warning);
                }

                if ($completed_now) {
                    pg_form_finish_pay($custom_form_page_id, $id, $reference_code, $finish);
                }

                // Finished on another screen meanwhile.
                pg_form_finish_pay_again($custom_form_page_id, $id, $reference_code);
            }

            // The notice for the button that was clicked; a save posted with
            // no button name (by a script, for one) reads as saved.
            $message = lang('The form has been saved.');

            // If the save-for-later button was clicked.
            if ($liveform->field_in_session('save_for_later_button')) {
                $message = lang('The form has been saved for later.');

            // Otherwise if the complete button was clicked.
            } else if ($liveform->field_in_session('complete_button')) {
                $message = lang('The form has been completed.');

            // Otherwise if the save button was clicked.
            } else if ($liveform->field_in_session('save_button')) {
                $message = lang('The form has been saved.');

            // Otherwise if the incomplete button was clicked.
            } else if ($liveform->field_in_session('incomplete_button')) {
                $message = lang('The form has been saved and marked as incomplete.');
            }

            $message .= ($sender_notice !== '') ? ' ' . $sender_notice : '';
            
            // The sender of a quiz finished in a second sitting reads its
            // result, as on the form's page.
            if ($completed_now && !$submitted_forms_manager) {
                $message = pg_form_finish_message($message, db_item(
                    "SELECT custom_form_pages.quiz, custom_form_pages.quiz_pass_percentage, forms.quiz_score
                    FROM forms INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
                    WHERE forms.id = '" . e($id) . "'"));
            }

            // A visitor whose form names no page to go to (a script's post, for
            // one) reads the answer on the record's page: the panel's list
            // would refuse them.
            if (!$submitted_forms_manager && (($_POST['send_to'] ?? '') == '')) {
                $_POST['send_to'] = PATH . encode_url_path(get_page_name((int) $_POST['form_item_view_page_id'])) . '?r=' . urlencode($reference_code);
            }

            // if there is a send to, then forward user to send to
            if ((isset($_POST['send_to']) == TRUE) && ($_POST['send_to'] != '')) {
                $liveform->remove_form();
                $liveform_form_item_view = new liveform('form_item_view');
                
                // add notice that submitted form has been saved
                $liveform_form_item_view->add_notice($message);

                foreach ($save_warnings as $save_warning) {
                    $liveform_form_item_view->add_warning($save_warning);
                }

                $send_to = $_POST['send_to'];

                // If pretty URLs are enabled and the address name has changed, then the record's
                // own address follows the new name, so that we don't forward the visitor to an
                // invalid address. Any other page to go to stays as it was given.
                // A record without a name now keeps the old address, which leads on to it.
                if (
                    ($pretty_urls == true)
                    && ($new_address_name != '')
                    && ($new_address_name != $old_address_name)
                ) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_destination.php');
                    $send_to = pg_submitted_form_renamed_send_to($send_to, $old_address_name, $new_address_name, PATH, null, function ($page_name) use ($custom_form_page_id) {
                        return pg_submitted_form_page_names_records($page_name, $custom_form_page_id);
                    });
                }
                
                // remove edit submitted form name and value from send to query string, because we don't want to send the user to edit the submitted form
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_destination.php');
                $send_to = pg_submitted_form_send_to_without_edit($send_to);
                
                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
                
            // else forward user to view submitted forms in backend
            } else {
                $liveform->remove_form();
                $liveform_view_submitted_forms = new liveform('view_submitted_forms');
                
                // add notice that submitted form has been saved
                $liveform_view_submitted_forms->add_notice($message);

                foreach ($save_warnings as $save_warning) {
                    $liveform_view_submitted_forms->add_warning($save_warning);
                }
                
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php');
            }
            
            
            
        // else an error does exist, so forward user back to edit submitted form
        } else {
            // The page's own edit form (form_item_view_page_id) shows the
            // errors where it was posted from; this screen shows them itself
            // and keeps the page to go back to.
            if (!empty($_POST['form_item_view_page_id']) && (isset($_POST['send_to']) == TRUE) && ($_POST['send_to'] != '')) {
                // The files chosen on the form that goes back are lost with
                // this request.
                $files_again = pg_cf_files_again_message($fields, $_FILES, $liveform->field_error_texts());

                if ($files_again !== '') {
                    $liveform->add_warning($files_again);
                }

                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_POST['send_to'] ?? '')));
                
            // else forward user to edit submitted form in backend
            } else {
                pg_submitted_form_mark_chosen_files($liveform, $fields, $_FILES);

                $send_to = pg_safe_redirect_path(pg_send_to_url(''), '/__none__');
                if ($send_to === '/__none__') $send_to = '';
                // A loaded revision stays loaded, so its save is still a restore.
                $restore_no = (is_scalar($_POST['restore_revision'] ?? null) && (int) $_POST['restore_revision'] > 0) ? (int) $_POST['restore_revision'] : 0;
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_submitted_form.php?id=' . $id . (($send_to !== '') ? '&send_to=' . urlencode($send_to) : '') . (($restore_no > 0) ? '&revision=' . $restore_no : ''));
            }
        }
    }
}