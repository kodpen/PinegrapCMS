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
require_once(dirname(__FILE__) . '/includes/forms/email_campaign_form.php');
require_once(dirname(__FILE__) . '/includes/fn/email_campaign_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_test_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
$user = validate_user();
validate_email_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
// Every read and write below uses this one id, the one the creator check
// was made on: $_REQUEST takes a cookie over the query and the form where
// request_order is empty, so a check on the request and a save by the posted id
// could name two campaigns.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM email_campaigns WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// if user has a user role
if ($user['role'] == 3) {
    // get user that created this e-mail campaign, in order to check if user has access to this e-mail campaign
    $query =
        "SELECT created_user_id
        FROM email_campaigns
        WHERE id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $created_user_id = $row['created_user_id'];
    
    // if user did not create this e-mail campaign, then output error
    if ($created_user_id != $user['id']) {
        log_activity(lang('access denied to edit e-mail campaign because user is not the creator of the e-mail campaign'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.'));
    }
}

// A save is checked before anything is drawn or stored: a refused one draws
// the form again with what was posted and the refusals above it, as New
// campaign does, and stores nothing.
$refusals = array();

// Fields the campaign would send as written, not shown to the person yet: a
// save that lets it go draws the form once more with them named.
$ask_unfilled = false;
$taken_design_body = null;

if ($_POST) {
        validate_token_field();

        // The two answers to a held campaign (pg_campaign_held_card()) change
        // the status and the start time only; the form below is not posted.
        if (isset($_POST['held_answer'])) {
            $held_answer = is_string($_POST['held_answer']) ? $_POST['held_answer'] : '';
            $held_campaign = db_item("SELECT id, type, subject, body, format, created_user_id, page_id, action, action_item_id FROM email_campaigns WHERE id = '" . $id . "'");
            $held_subject = (string) $held_campaign['subject'];

            include_once('liveform.class.php');
            $edit_liveform = new liveform('edit_email_campaign');

            if (($held_answer === 'send') && (pg_email_campaign_sender_refusal($user['id'], $held_campaign) !== '')) {
                $edit_liveform->add_warning(h(pg_email_campaign_sender_refused_text()));
            } elseif (($held_answer === 'send') && pg_campaign_unfilled_unread(pg_campaign_unfilled_fields('email', $held_campaign), $_POST['unfilled_shown'] ?? '')) {
                // Not released: the screen names the fields first.
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign.php?id=' . $id . '&unfilled=ask');
                exit;
            } elseif (!pg_email_campaign_held_answer($id, $held_answer, $user['id'], time())) {
                $edit_liveform->add_warning(lang('Nothing was changed: the campaign is no longer paused.'));
            } elseif ($held_answer === 'send') {
                log_activity(lang(array('string' => 'campaign (subject: {var:1}) was released to be sent now', 'vars' => array($held_subject))), $_SESSION['sessionusername']);
                $edit_liveform->add_notice(email_campaign_job_enabled()
                    ? lang('The campaign goes out with the next run of the scheduled task.')
                    : lang('The campaign is ready: press "Send Campaign" to send it.'));
            } else {
                log_activity(lang(array('string' => 'campaign (subject: {var:1}) was cancelled', 'vars' => array($held_subject))), $_SESSION['sessionusername']);
                $edit_liveform->add_notice(lang('The campaign has been cancelled.'));
            }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign.php?id=' . $id);
            exit;
        }

        // The sender name, body and return address are text: one posted as an
        // array (from_name[]=x) ended in a fatal error, a missing send_to in
        // warnings. The sender name goes into the From header, so it is trimmed
        // like the subject and the addresses.
        $_POST['from_name'] = trim(pg_email_campaign_posted_text($_POST, 'from_name'));
        $_POST['body'] = pg_email_campaign_posted_text($_POST, 'body');
        $_POST['send_to'] = pg_email_campaign_posted_text($_POST, 'send_to');
    
        // check if the e-mail campaign is complete
        $query =
            "SELECT
                type,
                status,
                subject,
                format,
                body,
                page_id,
                action,
                start_time,
                from_name,
                from_email_address,
                reply_email_address,
                bcc_email_address,
                purpose
            FROM email_campaigns
            WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
    
        $type = $row['type'];
        $status = $row['status'];
        $subject = $row['subject'];
        $format = $row['format'];
        $body_kind = pg_campaign_content_kind($format, $row['page_id']);
    
        // if the e-mail campaign is complete, then output error
        if ($status == 'complete') {
            output_error(lang('You may not edit a completed campaign.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // A field nobody changed here stands for what is stored now, in the
        // checks and in the save.
        $_POST = pg_email_campaign_form_keep($_POST, pg_email_campaign_form_drawn($row, email_campaign_job_enabled()));

        // The status is one the form offers ('complete' is set only by sending),
        // and the subject and addresses are checked as on create. BCC is drawn
        // only for an automatic campaign.
        $posted_status = pg_email_campaign_allowed_value('status', $_POST['status'] ?? null);
        $new_status = pg_email_campaign_kept_status($posted_status, $_POST['status_was'] ?? null, $status);
        $status_moved = ($new_status !== $posted_status);
        $new_purpose = pg_email_campaign_allowed_value('purpose', $_POST['purpose'] ?? null);

        foreach (array('from_email_address', 'reply_email_address', 'bcc_email_address') as $address_field) {
            if (is_string($_POST[$address_field] ?? null)) {
                $_POST[$address_field] = pg_email_address_pasted(trim($_POST[$address_field]));
            }
        }

        $checked_fields = array(
            'subject' => $_POST['subject'] ?? '',
            'from_email_address' => $_POST['from_email_address'] ?? '',
            'reply_email_address' => $_POST['reply_email_address'] ?? '',
        );

        if ($type == 'automatic') {
            $checked_fields['bcc_email_address'] = $_POST['bcc_email_address'] ?? '';
        }

        $field_errors = pg_email_campaign_field_errors($checked_fields);

        // A plain text body emptied by a correction is refused as on create.
        $body_error = pg_email_campaign_body_error($format, $_POST['body']);

        if ($body_error !== '') {
            $field_errors['body'] = $body_error;
        }

        if ($new_status === null) {
            $field_errors['status'] = lang('Select a status.');
        }

        if ($new_purpose === null) {
            $field_errors['purpose'] = lang('Select a purpose.');
        }

        // The send time field is drawn only while the campaign job is on; without
        // it the stored start time is kept. A text that is not a date and time
        // was stored as the zero date, which the campaign job reads as due at
        // once, so it is refused with the other fields.
        $start_time_check = null;

        if (isset($_POST['start_time']) && is_string($_POST['start_time'])) {
            $start_time_check = pg_email_campaign_start_time($_POST['start_time']);

            if ($start_time_check['error'] !== '') {
                $field_errors['start_time'] = $start_time_check['error'];
            }
        }

        $refusals = $field_errors;

        // "Send a test to me": the addresses are checked before anything is
        // saved; the test goes out once the campaign is saved, with the body as
        // stored.
        $send_test = !empty($_POST['send_test']) && ($type == 'manual');
        $test_addresses = array();

        if ($send_test) {
            $test_check = pg_campaign_test_addresses(pg_email_campaign_posted_text($_POST, 'test_addresses'), (string) $user['email_address']);

            if ($test_check['error'] !== '') {
                $refusals['test_addresses'] = $test_check['error'];
            }

            $test_addresses = $test_check['addresses'];
        }

        if (!$refusals && ($new_status === 'ready')) {
            $unfilled_body = $_POST['body'];

            if ($body_kind === 'html') {
                $unfilled_body = pg_mail_decode_merge_fields(pg_email_campaign_posted_text($_POST, 'html_body'));
            } elseif ($body_kind === 'design') {
                // "Take the design again": the page as it is drawn now, which
                // the save below stores.
                $design_folder = (($type == 'manual') && !empty($_POST['take_design'])) ? db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $row['page_id'] . "'") : '';

                if (((string) $design_folder !== '') && pg_page_view_access($row['page_id'], $design_folder)) {
                    $taken_design_body = pg_email_campaign_design_body($row['page_id']);
                }

                $unfilled_body = ($taken_design_body !== null) ? $taken_design_body : (string) db_value("SELECT body FROM email_campaigns WHERE id = '" . $id . "'");
            }

            $ask_unfilled = pg_campaign_unfilled_unread(
                pg_campaign_unfilled_fields('email', array('type' => $type, 'action' => $row['action'], 'subject' => $_POST['subject'], 'body' => $unfilled_body, 'format' => $format)),
                $_POST['unfilled_shown'] ?? '');
        }
}

// if form has not been submitted yet, or its save was refused or asks first
$drawn_again = $refusals || $ask_unfilled;

if (!$_POST || $drawn_again) {
    // get e-mail campaign information
    $query = 
        "SELECT 
            email_campaigns.type,
            email_campaigns.action,
            email_campaigns.subject,
            email_campaigns.format,
            email_campaigns.body,
            email_campaigns.status,
            email_campaigns.email_campaign_profile_id,
            email_campaign_profiles.name AS email_campaign_profile_name,
            email_campaigns.order_id,
            orders.reference_code AS order_reference_code,
            email_campaigns.from_name, 
            email_campaigns.from_email_address, 
            email_campaigns.reply_email_address, 
            email_campaigns.bcc_email_address, 
            email_campaigns.start_time,
            email_campaigns.purpose,
            email_campaigns.created_timestamp, 
            email_campaigns.page_id,
            email_campaigns.last_modified_timestamp,
            user.user_username
        FROM email_campaigns
        LEFT JOIN email_campaign_profiles ON email_campaigns.email_campaign_profile_id = email_campaign_profiles.id
        LEFT JOIN orders ON email_campaigns.order_id = orders.id
        LEFT JOIN user ON user.user_id = email_campaigns.created_user_id
        WHERE email_campaigns.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    $output_opened_values = pg_form_opened_fields(pg_email_campaign_form_drawn($row, email_campaign_job_enabled()), array('start_time' => 'date'), $_POST['opened_values'] ?? '');
    $type = $row['type'];
    $subject = $row['subject'];
    $format = $row['format'];
    $body = $row['body'];
    $row_body = $row['body'];
    $campaign_action = $row['action'];
    $status = $row['status'];
    $status_was = $status;
    $email_campaign_profile_id = $row['email_campaign_profile_id'];
    $email_campaign_profile_name = $row['email_campaign_profile_name'];
    $order_id = $row['order_id'];
    $order_reference_code = $row['order_reference_code'];
    $creator_username = $row['user_username'];
    $from_name = $row['from_name'];
    $from_email_address = $row['from_email_address'];
    $reply_email_address = $row['reply_email_address'];
    $bcc_email_address = $row['bcc_email_address'];
    $start_time = $row['start_time'];
    $purpose = $row['purpose'];
    $created_timestamp = $row['created_timestamp'];
    $page_id = $row['page_id'];
    $last_modified_timestamp = (int) $row['last_modified_timestamp'];
    
    // if the creator username is blank then set to placeholder
    if ($creator_username == '') {
        $creator_username = '[' . lang('Unknown') . ']';
    }
    
    $output_button_bar = '';
    
    // if e-mail campaign job is off and e-mail campaign status is ready, then prepare to output button bar with send campaign button
    if ((email_campaign_job_enabled() == false) && ($status == 'ready')) {
        $output_button_bar = pg_screen_toolbar(array(
            'secondary' => '<a class="btn btn-sm btn-text theme-secondary" href="send_email_campaign.php?id=' . $id . get_token_query_string_field() . '" onclick="window.open(\'send_email_campaign.php?id=' . $id . get_token_query_string_field() . '\', \'\', \'width=560, height=640, resizable=1, scrollbars=1\'); return false;"><i class="bi bi-send me-1" aria-hidden="true"></i>' . lang('Send Campaign') . '</a>',
        ));
    }
    
    // A campaign that reached somebody and is not going out: New Campaign
    // opens with its people chosen.
    if (pg_email_campaign_got_id($user, $id) > 0) {
        $output_button_bar .= pg_screen_toolbar(array(
            'secondary' => array(array('label' => lang('Send a correction'), 'url' => 'add_email_campaign.php?got_campaign_id=' . $id, 'icon' => 'bi-envelope-exclamation')),
        ));
    }

    // A campaign held for its scheduler's right, or for being more than a day
    // late, asks what to do with it (its card is drawn below).
    $held = pg_email_campaign_held(array('id' => $id, 'type' => $type, 'status' => $status, 'start_time' => $start_time), time());

    // A completed campaign is shown with its values as text.
    $readonly = ($status == 'complete');

    // A save not made shows what was posted, not what is stored. The status
    // and purpose only when they are ones the form offers.
    $typed_start_time = null;

    if ($drawn_again) {
        $subject = pg_email_campaign_posted_text($_POST, 'subject');
        $body = $_POST['body'];
        $from_name = $_POST['from_name'];
        $from_email_address = pg_email_campaign_posted_text($_POST, 'from_email_address');
        $reply_email_address = pg_email_campaign_posted_text($_POST, 'reply_email_address');

        if ($type == 'automatic') {
            $bcc_email_address = pg_email_campaign_posted_text($_POST, 'bcc_email_address');
        }

        if ($new_status !== null) {
            $status = $new_status;
        }

        if ($new_purpose !== null) {
            $purpose = $new_purpose;
        }

        if ($start_time_check !== null) {
            $typed_start_time = pg_email_campaign_posted_text($_POST, 'start_time');
        }
    }

    // if the e-mail campaign is not complete, then prepare information for editing
    if (!$readonly) {
        $output_heading = lang('Edit Campaign');
        $output_subheading = lang('Update this e-mail campaign\'s properties.');
        
        // Return in a text field presses the form's first submit button; the
        // content card's "Take the design again" and "Send a test" come
        // before Save, so a hidden, nameless one that only saves goes first.
        $output_form_start =
            '<form name="form" action="edit_email_campaign.php?id=' . $id . '" method="post"' . pg_record_form_attributes('campaign', $id, $drawn_again) . '>
                ' . get_token_field() . '
                ' . $output_opened_values . '
                <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
                <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                <input type="hidden" name="id" value="' . $id . '">
                <input type="hidden" name="status_was" value="' . h($status_was) . '">';
        
        $ready_status = '';
        $paused_status = '';
        $cancelled_status = '';
        
        switch ($status) {
            case 'ready':
                $ready_status = ' selected="selected"';
                break;

            case 'paused':
                $paused_status = ' selected="selected"';
                break;

            case 'cancelled':
                $cancelled_status = ' selected="selected"';
                break;
        }
        
        $output_status_options = '<option value="ready"' . $ready_status . '>' . h(get_email_campaign_status_name('ready')) . '</option>';
        
        $output_status_options .= '<option value="paused"' . $paused_status . '>' . h(isset($held['reason']) ? lang('On hold') : lang('Paused')) . '</option>';
        
        $output_status_options .= '<option value="cancelled"' . $cancelled_status . '>' . lang('Cancelled') . '</option>';
        
        $output_status = '<label class="form-label pg-field-label" for="status">' . lang('Status') . '</label>
            <select id="status" name="status" class="pg-input" aria-describedby="status_help">' .  $output_status_options . '</select>
            <div class="pg-field-help" id="status_help">' . h(pg_email_campaign_status_help(email_campaign_job_enabled(), pg_messages_campaign_start_time($start_time), time())) . '</div>';
        
        $output_bcc_email_address = '<div class="row"><div class="col-12 md:col-auto"><input value="' . h($bcc_email_address) . '" type="text" class="pg-input" id="bcc_email_address" aria-label="' . h(lang('BCC E-mail Address')) . '" name="bcc_email_address" maxlength="100" inputmode="email" data-inputmask-alias="email"></div></div>';

        $output_buttons = '<button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1  btn-solid theme-success "><span class="bi bi-save me-3" aria-hidden="true"></span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>';
        $output_form_end = '</form>';
        
    // else the e-mail campaign is complete, so prepare information for viewing
    } else {
        $output_heading = lang('View Campaign');
        $output_subheading = lang('View this e-mail campaign\'s information.');
        $output_form_start = '';
        $output_status = '<div class="form-label">' . lang('Status') . '</div>
            <p class="mb-0">' . h(get_email_campaign_status_name($status)) . '</p>';
        $output_bcc_email_address = '<p>' . h($bcc_email_address) . '</p>';

        $output_buttons = '';
        $output_form_end = '';
    }

    $output_auto_campaign = '';
    
    if ($email_campaign_profile_id) {

        $output_order = '';

        if ($order_reference_code) {
            $output_order_reference = h($order_reference_code);

            // view_order.php asks for commerce; a campaign manager without it
            // reads the reference code without a link to "Access denied".
            if (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE) {
                $output_order_reference = '<a href="view_order.php?id=' . (int) $order_id . '">' . $output_order_reference . '</a>';
            }

            $output_order =
                '<div class="col-12 my-3">
                    <div class="form-label">' . lang('Order') . '</div>
                    <p class="mb-0">' . $output_order_reference . '</p>
                </div>';
        }

        $output_auto_campaign =
            '<div class="col-12 my-3">
                <div class="form-label">' . lang('Profile') . '</div>
                <p class="mb-0">' . (($email_campaign_profile_name !== null)
                    ? '<a href="edit_email_campaign_profile.php?id=' . $email_campaign_profile_id . '">' . h($email_campaign_profile_name) . '</a>'
                    : h(lang('The campaign profile has been deleted.'))) . '</p>
            </div>
            ' . $output_order;
            
    }
    
    // get total number of recipients
    $query = "SELECT COUNT(*) FROM email_recipients WHERE email_campaign_id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $number_of_email_recipients = $row[0];

    // Until the send picks them, today's count of a campaign to a group
    // filled by rules is an estimate.
    $pick_estimate = ($type == 'manual') ? pg_email_campaign_pick_estimate($id) : null;
    $number_of_email_recipients = ($pick_estimate !== null) ? $pick_estimate : $number_of_email_recipients;
    
    // get total number of complete recipients
    $query = "SELECT COUNT(*) FROM email_recipients WHERE (email_campaign_id = ?) AND (complete = '1')";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $number_of_completed_email_recipients = $row[0];
    
    if ($number_of_email_recipients > 0) {
        $output_progress_percentage = pg_format_number($number_of_completed_email_recipients / $number_of_email_recipients * 100, 0);
    } else {
        $output_progress_percentage = '100';
    }

    // Recipients the job gave up on after its last attempt. They count as
    // complete above, so the campaign can finish; this says how many of them
    // never received the message.
    $output_failed_email_recipients = '';

    if (pg_email_retry_ready()) {
        $number_of_failed_email_recipients = (int) db_value(
            "SELECT COUNT(*)
            FROM email_recipients
            WHERE
                (email_campaign_id = '" . $id . "')
                AND (failed = '1')");

        if ($number_of_failed_email_recipients > 0) {
            $output_failed_email_recipients = '<p class="small fg-danger mb-0">' . lang(array('string' => '{var:1} could not be delivered', 'vars' => array(pg_format_number($number_of_failed_email_recipients, 0)))) . '</p>';
        }

        // The stored reason of the deliveries still waiting or given up, so
        // the sender learns what to fix (often the mail server settings).
        $delivery_problem = pg_email_campaign_delivery_problem($id);
        $problem_line = pg_email_campaign_problem_line($delivery_problem['error'], $delivery_problem['count']);

        if ($problem_line !== '') {
            $output_failed_email_recipients .= '<p class="small fg-danger mb-0 text-break">' . h($problem_line) . '</p>';

            if ($user['role'] <= 2) {
                $output_failed_email_recipients .= '<p class="small mb-0"><a href="' . h(pg_settings_link('mail_sending', 'pgset-mail-campaign')) . '">' . lang('E-mail sending') . '</a></p>';
            }
        }
    }

    include_once('liveform.class.php');
    $edit_liveform = new liveform('edit_email_campaign');

    // The content card: the stored kind, the stored body's preview, and for
    // a manual campaign drawn from a page whether the page changed since.
    $content = array(
        'mode'    => $readonly ? 'read' : 'edit',
        'kind'    => pg_campaign_content_kind($format, $page_id),
        'subject' => $subject,
        'preview' => ($format == 'html') ? 'view_email_campaign.php?id=' . $id : '',
    );

    if ($content['kind'] === 'text') {
        $content['text'] = $body;
    } elseif ($content['kind'] === 'html') {
        $content['html'] = pg_campaign_content_without_footer($body);

        if ($drawn_again) {
            $content['html'] = pg_email_campaign_posted_text($_POST, 'html_body');
        }
    } else {
        $design_result = db_q("SELECT page_id, page_name, page_folder, page_style, page_timestamp FROM page WHERE page_id = ?", array((string) (int) $page_id)) or output_error('Query failed.');
        $design = mysqli_fetch_assoc($design_result);

        if ($design) {
            $content['page_name'] = pg_row_own_name($design['page_name'], $design['page_id']);
            $content['edit_url'] = pg_page_edit_access($design['page_id'], $design['page_folder']) ? pg_page_edit_url($design) : '';
            $content['changed'] = ($type == 'manual') && pg_page_view_access($design['page_id'], $design['page_folder']) && pg_campaign_content_design_changed($design['page_timestamp'], pg_campaign_content_taken_at($row_body, $last_modified_timestamp));
        } else {
            $content['page_name'] = '[' . lang('Deleted') . ']';
        }
    }

    // "Send a test to me" while a manual campaign can still be saved; the
    // stored body is what a test sends, sample photos in it are pointed out.
    if (!$readonly && ($type == 'manual')) {
        $content['test'] = array(
            'own'     => (string) $user['email_address'],
            // A refused test address is shown as it was typed.
            'addresses' => $drawn_again ? pg_email_campaign_posted_text($_POST, 'test_addresses') : '',
            'samples' => ($format == 'html') ? pg_campaign_test_sample_photos($body) : 0,
        );
    }

    // The fields this kind of campaign cannot fill, named while it can still
    // go out; the marks say with the next save that they were read.
    $output_unfilled = '';

    if (!$readonly) {
        $content['fields_help'] = pg_campaign_fields_help('email', $type, $campaign_action);
        $unfilled = pg_campaign_unfilled_fields('email', array(
            'type'    => $type,
            'action'  => $campaign_action,
            'subject' => $subject,
            'body'    => ($content['kind'] === 'html') ? pg_mail_decode_merge_fields($content['html']) : (($content['kind'] === 'text') ? $body : (($taken_design_body !== null) ? $taken_design_body : $row_body)),
            'format'  => $format,
        ));
        $output_unfilled = pg_campaign_unfilled_alert($unfilled, $content['fields_help'], $ask_unfilled
            ? lang('Nothing has been saved yet. Correct the text, or press the same button again to go on as it is.')
            : ((($_GET['unfilled'] ?? '') === 'ask') ? lang('Nothing has been sent yet.') : ''));
        $output_form_start .= pg_campaign_unfilled_field($unfilled);

        if ($held !== null) {
            $output_button_bar .= pg_campaign_held_card('edit_email_campaign.php', $id, $held,
                pg_email_campaign_sender_refusal($user['id'], db_item("SELECT id, created_user_id, page_id, action, action_item_id FROM email_campaigns WHERE id = '" . $id . "'")) === '',
                'email', pg_campaign_unfilled_field($unfilled));
        }
    }

    // Prepare to area differently based on the type of campaign.
    switch ($type) {
        case 'manual':
            // get all contact groups that are associated with this e-mail campaign
            $query =
                "SELECT
                    contact_groups.name,
                    contact_groups_email_campaigns_xref.type
                FROM contact_groups_email_campaigns_xref
                LEFT JOIN contact_groups ON contact_groups_email_campaigns_xref.contact_group_id = contact_groups.id
                WHERE contact_groups_email_campaigns_xref.email_campaign_id = ?
                ORDER BY contact_groups.name ASC";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            
            $output_included_contact_groups = '';
            $output_excluded_contact_groups = '';
            
            // loop through all contact groups, in order to prepare list of contact groups
            while ($row = mysqli_fetch_assoc($result)) {
                $contact_group_name = $row['name'];
                $contact_group_type = $row['type'];
                
                // if contact group is included
                if ($contact_group_type == 'included') {
                    if ($output_included_contact_groups) {
                        $output_included_contact_groups .= ', ';
                    }
                    
                    $output_included_contact_groups .= h($contact_group_name);
                    
                // else contact group is excluded
                } else {
                    if ($output_excluded_contact_groups) {
                        $output_excluded_contact_groups .= ', ';
                    }
                    
                    $output_excluded_contact_groups .= h($contact_group_name);
                }
            }
            
            // if there are no included contact groups, then prepare notice
            if ($output_included_contact_groups == '') {
                $output_included_contact_groups = '[' . lang('None') . ']';
            }
            
            // if there are no excluded contact groups, then prepare notice
            if ($output_excluded_contact_groups == '') {
                $output_excluded_contact_groups = '[' . lang('None') . ']';
            }
            
            // get entered e-mail address
            $query = "SELECT email_address FROM email_recipients WHERE (email_campaign_id = ?) AND (contact_id = '0')";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            
            // if an entered e-mail address was found, then prepare to output it
            if (mysqli_num_rows($result) > 0) {
                // More than one when the people of a campaign that had a typed
                // address were taken.
                $entered_email_addresses = array();

                while ($row = mysqli_fetch_assoc($result)) {
                    $entered_email_addresses[] = h($row['email_address']);
                }

                $output_entered_email_address = implode(', ', $entered_email_addresses);

            // else an entered e-mail address was not found, so prepare to output notice
            } else {
                $output_entered_email_address = '[' . lang('None') . ']';
            }

            // The campaign whose people were taken as recipients, when one was.
            $made_for = db_item("SELECT action, action_item_id FROM email_campaigns WHERE id = '" . (int) $id . "'");
            $got_source_id = pg_email_campaign_got_source($made_for['action'] ?? '', $made_for['action_item_id'] ?? 0);
            $output_got_row = ($got_source_id > 0)
                ? pg_email_campaign_value_row('violet', 'bi-envelope-check', lang('People who got a campaign'), pg_email_campaign_got_source_html($got_source_id, $user))
                : '';

            // The recipients are fixed once the campaign is created: the look's
            // alert says so, and each list is a value row (Design examples ›
            // Value rows).
            $output_to_rows = pg_email_campaign_card(
                lang('Recipients'),
                '<div class="col-12 my-3">
                    <div class="alert theme-primary py-3 px-5 small mb-4"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h(pg_email_campaign_pick_text(pg_email_campaign_pick_time($id))) . '</div>
                    <div class="pg-card-inner">
                        ' . pg_email_campaign_value_row('teal', 'bi-people', lang('Include'), $output_included_contact_groups) . '
                        ' . $output_got_row . '
                        ' . pg_email_campaign_value_row('amber', 'bi-person-dash', lang('Exclude'), $output_excluded_contact_groups) . '
                        ' . pg_email_campaign_value_row('blue', 'bi-envelope', lang('Also send message to the following e-mail address'), $output_entered_email_address) . '
                    </div>
                </div>');

            break;
        
        case 'automatic':
            $to_email_address = db_value("SELECT email_address FROM email_recipients WHERE email_campaign_id = '" . $id . "'");

            $output_to_rows = pg_email_campaign_card(
                lang('E-Mail Message To'),
                '<div class="col-12 my-3">
                    <div class="pg-card-inner">
                        ' . pg_email_campaign_value_row('blue', 'bi-envelope', lang('To'), h($to_email_address)) . '
                    </div>
                </div>
                <div class="col-12 my-3">
                    ' . ($readonly ? '<div class="form-label">' . lang('BCC E-mail Address') . '</div>' : '<label class="form-label pg-field-label" for="bcc_email_address">' . lang('BCC E-mail Address') . '</label>') . '
                    ' . $output_bcc_email_address . '
                </div>');

            break;
    }
    
    print
    pg_page_shell(
        array(
            'title'=> $output_heading,
            'extra classes'=>'campaign pg-measure-edit',
            'icon'=>'campaign', 
            'heading'=> $output_heading,
            'heading_description' => $output_subheading,
            'cancel' => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaigns.php')),
            'breadcrumb' => array(array('label' => lang('My Campaigns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaigns.php'), array('label' => $output_heading)),
        )
    ) . '
<main id="content" class="container-fluid">
                ' . $edit_liveform->get_warnings() . $edit_liveform->output_notices() . pg_email_campaign_refusals_alert($refusals) . $output_unfilled . '
                ' . $output_button_bar . '
                ' . $output_form_start . '
                ' . pg_email_campaign_layout(
                    pg_campaign_content_card($content)
 . $output_to_rows . pg_email_campaign_from_card(array(
                        'from_name' => $from_name,
                        'from_email_address' => $from_email_address,
                        'reply_email_address' => $reply_email_address,
                    ), $readonly),
                    pg_email_campaign_card(
                        lang('Summary'),
                        '<div class="col-12 my-3">
                            ' . $output_status . '
                        </div>
                        <div class="col-12 my-3">
                            <div class="form-label">' . lang('Progress') . '</div>
                            <div class="progress mb-2" role="progressbar" aria-label="' . h(lang('Progress')) . '" aria-valuenow="' . h($output_progress_percentage) . '" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" style="width: ' . h($output_progress_percentage) . '%"></div>
                            </div>
                            <p class="mb-0">' . lang(array('string' => '{var:1}%', 'vars' => array($output_progress_percentage))) . ' (' . pg_format_number($number_of_completed_email_recipients, 0) . lang(' of ') . pg_format_number($number_of_email_recipients, 0) . ' ' . lang('subscribers') . ')</p>
                            ' . pg_email_campaign_pick_progress_note($pick_estimate, ($type == 'manual') ? $status : '', $number_of_email_recipients) . $output_failed_email_recipients . '
                        </div>
                        ' . $output_auto_campaign . '
                        <div class="col-12 my-3">
                            <p class="small fg-secondary mb-0">' . lang(array('string'=>'Created {var:1} by {var:2}.','vars'=>array( get_relative_time(array('timestamp' => $created_timestamp)),h($creator_username) ))) . '</p>
                        </div>'
                    ) . pg_email_campaign_schedule_card($start_time, $readonly, null, $typed_start_time) . pg_email_campaign_purpose_card($purpose, $readonly),
                    $output_buttons
                ) . '
                ' . $output_form_end . '
</main>' .
        output_footer();

    $edit_liveform->remove_form();
    
// else form has been submitted
} else {

    $sql_body = "";
    $took_design = false;

    // if the format is plain text, then allow the body to be updated
    if ($format == 'plain_text') {
        $sql_body = "body = '" . escape($_POST['body']) . "',";

    // Pasted HTML is cleaned again, without the footer it was stored with,
    // and made ready as on create, under the code its links have: a link
    // added by a correction got one of its own, and the visits were split.
    } elseif ($body_kind === 'html') {
        $pasted_html = pg_email_campaign_pasted_html(pg_email_campaign_posted_text($_POST, 'html_body'));

        if ($pasted_html === '') {
            output_error(lang('Paste the HTML of the e-mail: nothing that can be sent was left of it.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        $sql_body = "body = '" . escape(pg_email_campaign_prepare_html_body($pasted_html, trim((string) $_POST['subject']), true, pg_email_campaign_tracking_code_in((string) db_value("SELECT body FROM email_campaigns WHERE id = '" . $id . "'"), HOSTNAME_SETTING))) . "',";

    // "Take the design again": a manual campaign's page drawn anew, on the
    // same terms as on create (the user may view the page).
    } elseif (($body_kind === 'design') && ($type == 'manual') && !empty($_POST['take_design'])) {
        $design_result = db_q("SELECT page_folder FROM page WHERE page_id = ?", array((string) (int) $row['page_id'])) or output_error('Query failed.');
        $design = mysqli_fetch_assoc($design_result);

        if (!$design || !pg_page_view_access($row['page_id'], $design['page_folder'])) {
            output_error(lang('You are not authorized to send that page for the body of the campaign.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        $sql_body = "body = '" . escape(($taken_design_body !== null) ? $taken_design_body : pg_email_campaign_design_body($row['page_id'])) . "',";
        $took_design = true;
    }

    $sql_bcc_email_address = "";

    // If the campaign is an automatic campaign, then allow BCC email address to be updated.
    if ($type == 'automatic') {
        $sql_bcc_email_address = "bcc_email_address = '" . escape(trim((string) ($_POST['bcc_email_address'] ?? ''))) . "',";
    }
    
    // Only a checked send time is written ('' for as soon as possible).
    $sql_start_time = '';
    $saved_start_time = ($start_time_check !== null) ? (string) $start_time_check['value'] : (string) $row['start_time'];

    if ($start_time_check !== null) {
        $sql_start_time = "start_time = '" . escape($start_time_check['value']) . "',";
    }

    // A paused or cancelled bulk campaign made ready with a start time more
    // than a day old goes now: the job would hold it again.
    if ($type == 'manual') {
        $released_start_time = pg_email_campaign_released_start($saved_start_time, $status, $new_status, time());

        if ($released_start_time !== $saved_start_time) {
            $sql_start_time = "start_time = '" . escape($released_start_time) . "',";
            $saved_start_time = $released_start_time;
        }
    }

    $query =
        "UPDATE email_campaigns
        SET
            status = '" . escape($new_status) . "',
            subject = '" . escape(trim((string) $_POST['subject'])) . "',
            " . $sql_body . "
            from_name = '" . escape($_POST['from_name']) . "',
            from_email_address = '" . escape(trim((string) $_POST['from_email_address'])) . "',
            reply_email_address = '" . escape(trim((string) ($_POST['reply_email_address'] ?? ''))) . "',
            " . $sql_bcc_email_address . "
            " . $sql_start_time . "
            purpose = '" . e($new_purpose) . "',
            last_modified_user_id = '" . $user['id'] . "',
            last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $id . "'";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    if (($type == 'manual') && ($status == 'paused') && ($new_status != 'paused')) {
        pg_email_campaign_held_clear($id);
    }
    
    log_activity(lang(array('string'=>'campaign (subject: {var:1}) was modified','vars'=>$subject)), $_SESSION['sessionusername']);

    include_once('liveform.class.php');

    // Both campaign states are one list now (view_email_campaigns.php).
    $liveform = new liveform('view_email_campaigns');

    // Somebody else changed the status while this screen was open.
    $status_moved_text = $status_moved
        ? h(lang(array('string' => 'The status was changed to "{var:1}" while this screen was open. It stays so.', 'vars' => array(get_email_campaign_status_name($new_status)))))
        : '';

    // Scheduled by somebody who may not send it: said now, not first at its
    // send time.
    $refused_text = (($type == 'manual') && ($new_status === 'ready'))
        ? pg_campaign_save_refused_text(
            pg_email_campaign_sender_refusal($user['id'], db_item("SELECT id, created_user_id, page_id, action, action_item_id FROM email_campaigns WHERE id = '" . $id . "'")),
            $new_status, 'email', email_campaign_job_enabled())
        : '';

    // A test: the campaign as just saved, to the checked addresses, at most
    // pg_campaign_test_hourly_limit() presses an hour per user (fails open
    // without the firewall's rate buckets). The screen stays open.
    if ($send_test) {
        $edit_liveform = new liveform('edit_email_campaign');

        if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('campaign_test|' . (int) $user['id'], 'campaign_test', pg_campaign_test_hourly_limit(), 3600)) {
            $edit_liveform->add_warning(lang(array('string' => 'The test was not sent: a user may send {var:1} tests an hour. The campaign was saved.', 'vars' => array(pg_campaign_test_hourly_limit()))));
        } else {
            $test_campaign = db_item("SELECT subject, body, format, purpose, from_name, from_email_address, reply_email_address FROM email_campaigns WHERE id = '" . $id . "'");
            $test_result = is_array($test_campaign) ? pg_campaign_test_send($test_campaign, $test_addresses, (int) $user['id']) : array('sent' => 0, 'failed' => $test_addresses);

            if ($test_result['sent'] > 0) {
                $edit_liveform->add_notice(lang(array('string' => 'The campaign was saved and a test was sent ({var:1}).', 'vars' => array(implode(', ', array_diff($test_addresses, $test_result['failed']))))));

                // The activity line only for a test that went out.
                log_activity(lang(array('string' => 'a test of campaign (subject: {var:1}) was sent', 'vars' => array($subject))), $_SESSION['sessionusername']);
            }

            if ($test_result['failed']) {
                $edit_liveform->add_warning(lang(array('string' => 'The test could not be sent ({var:1}): check the campaign mail server in Site Settings › E-mail › Campaign mail.', 'vars' => array(implode(', ', $test_result['failed'])))));
            }
        }

        if ($status_moved_text !== '') {
            $edit_liveform->add_warning($status_moved_text);
        }

        if ($refused_text !== '') {
            $edit_liveform->add_warning(h($refused_text));
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign.php?id=' . $id);
        exit;
    }

    // After "Take the design again" the screen stays open on the new body.
    if ($took_design) {
        $edit_liveform = new liveform('edit_email_campaign');
        $edit_liveform->add_notice(lang('The design was taken again; the e-mail below is what will be sent.'));

        if ($status_moved_text !== '') {
            $edit_liveform->add_warning($status_moved_text);
        }

        if ($refused_text !== '') {
            $edit_liveform->add_warning(h($refused_text));
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign.php?id=' . $id);
        exit;
    }

    if ($refused_text !== '') {
        $liveform->add_notice(h(lang('The campaign has been saved.')));
        $liveform->add_warning(h($refused_text));
    } else {
        $liveform->add_notice(pg_email_campaign_saved_html($new_status, $id, pg_messages_campaign_start_time($saved_start_time), time(), email_campaign_job_enabled()));
    }

    if ($status_moved_text !== '') {
        $liveform->add_warning($status_moved_text);
    }

    // If there is a send to set, then forward user to send to. A campaign that
    // waits for "Send Campaign", or will be put on hold, goes to the campaigns
    // list instead of another screen: only there is the notice that says so
    // shown.
    $waits = ($refused_text !== '') || (pg_email_campaign_waits_text($new_status, email_campaign_job_enabled()) !== '');

    if (($_POST['send_to'] != '') && (!$waits || (strpos($_POST['send_to'], '/view_email_campaigns.php') !== false))) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_POST['send_to']));
        
    // Otherwise there is not a send to set, so forward user to view e-mail campaigns screen.
    } else {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaigns.php');
    }
}