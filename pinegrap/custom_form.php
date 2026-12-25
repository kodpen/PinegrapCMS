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

// this script processes a submitted custom form; init.php asks whose entry it is
define('PG_CUSTOM_FORM_ENTRY', true);
include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

// The visitor is back from a payment service's 3-D Secure or hosted page for
// a form's fee: the service's request carries no form token
// (includes/fn/form_payment_step.php).
if (isset($_GET['mode']) && is_string($_GET['mode']) && ($_GET['mode'] !== 'paypal_express_checkout_return') && pg_payment_is_return_mode($_GET['mode'])) {
    pg_form_payment_return((int) ($_GET['page_id'] ?? 0));
}

// A file over post_max_size arrives as an empty body, the token gone with it:
// name the limit, not an expired session.
pg_upload_refuse_discarded_body();

validate_token_field();

// The payment alone of a record saved unpaid: a retry, or a new submission.
if (isset($_POST['pg_form_pay']) || isset($_POST['pg_form_pay_discard'])) {
    pg_form_payment_retry((int) ((isset($_POST['page_id']) && is_string($_POST['page_id'])) ? $_POST['page_id'] : 0));
}

check_banned_ip_addresses('submit custom form');

/* begin: check that user has access to submit this form */

// get page properties
// Only a string can name the page: page_id[]= finds no page, as a missing id
// does, and the script stops below, so every later read of page_id is a string.
$query =
    "SELECT
        page.page_folder,
        custom_form_pages.form_name,
        custom_form_pages.enabled,
        custom_form_pages.quiz,
        custom_form_pages.quiz_pass_percentage,
        custom_form_pages.watcher_page_id,
        custom_form_pages.save,
        custom_form_pages.auto_registration,
        custom_form_pages.hook_code,
        custom_form_pages.submitter_email,
        custom_form_pages.submitter_email_from_email_address,
        custom_form_pages.submitter_email_subject,
        custom_form_pages.submitter_email_format,
        custom_form_pages.submitter_email_body,
        custom_form_pages.submitter_email_page_id,
        custom_form_pages.administrator_email,
        custom_form_pages.administrator_email_to_email_address,
        custom_form_pages.administrator_email_bcc_email_address,
        custom_form_pages.administrator_email_subject,
        custom_form_pages.administrator_email_format,
        custom_form_pages.administrator_email_body,
        custom_form_pages.administrator_email_page_id,
        custom_form_pages.contact_group_id,
        custom_form_pages.membership,
        custom_form_pages.membership_days,
        custom_form_pages.membership_start_page_id,
        custom_form_pages.private,
        custom_form_pages.private_folder_id,
        custom_form_pages.private_days,
        custom_form_pages.private_start_page_id,
        custom_form_pages.offer,
        custom_form_pages.offer_id,
        custom_form_pages.offer_days,
        custom_form_pages.offer_eligibility,
        custom_form_pages.confirmation_type,
        custom_form_pages.confirmation_page_id,
        custom_form_pages.confirmation_alternative_page,
        custom_form_pages.confirmation_alternative_page_contact_group_id,
        custom_form_pages.confirmation_alternative_page_id,
        custom_form_pages.return_type,
        custom_form_pages.return_message,
        custom_form_pages.return_page_id,
        custom_form_pages.return_alternative_page,
        custom_form_pages.return_alternative_page_contact_group_id,
        custom_form_pages.return_alternative_page_id
        " . (pg_fs_ready() ? ", custom_form_pages.double_opt_in" : '') . "
    FROM page
    LEFT JOIN custom_form_pages ON page.page_id = custom_form_pages.page_id
    WHERE page.page_id = ?";
$result = db_q($query, array((string) ((isset($_POST['page_id']) && is_string($_POST['page_id'])) ? $_POST['page_id'] : ''))) or output_error('Query failed.');

$row = mysqli_fetch_assoc($result);

// A page the visitor may not open is answered as one that does not exist. One
// that opens to whoever signs in, or goes on as a guest, is asked for below.
if (!$row || (pg_page_for_visitor($_POST['page_id'], 'custom form', true) === null)) {
    if ($row) {
        log_activity(pg_log_lang(array('string'=>'access denied to submit data to custom form ({var:1})','vars'=>$row['form_name'])), $_SESSION['sessionusername'] ?? '');
    }

    pg_page_not_found();
}

$folder_id = $row['page_folder'];
$form_name = $row['form_name'];
$enabled = $row['enabled'];
$quiz = $row['quiz'];
$quiz_pass_percentage = $row['quiz_pass_percentage'];
$watcher_page_id = $row['watcher_page_id'];
$save = $row['save'];
$auto_registration = $row['auto_registration'];
$hook_code = $row['hook_code'];
$submitter_email = $row['submitter_email'];
$submitter_email_from_email_address = $row['submitter_email_from_email_address'];
$submitter_email_subject = $row['submitter_email_subject'];
$submitter_email_format = $row['submitter_email_format'];
$submitter_email_body = $row['submitter_email_body'];
$submitter_email_page_id = $row['submitter_email_page_id'];
$administrator_email = $row['administrator_email'];
$administrator_email_to_email_address = $row['administrator_email_to_email_address'];
$administrator_email_bcc_email_address = $row['administrator_email_bcc_email_address'];
$administrator_email_subject = $row['administrator_email_subject'];
$administrator_email_format = $row['administrator_email_format'];
$administrator_email_body = $row['administrator_email_body'];
$administrator_email_page_id = $row['administrator_email_page_id'];
$contact_group_id = $row['contact_group_id'];
$membership = $row['membership'];
$membership_days = $row['membership_days'];
$membership_start_page_id = $row['membership_start_page_id'];
$private = $row['private'];
$private_folder_id = $row['private_folder_id'];
$private_days = $row['private_days'];
$private_start_page_id = $row['private_start_page_id'];
$offer = $row['offer'];
$offer_id = $row['offer_id'];
$offer_days = $row['offer_days'];
$offer_eligibility = $row['offer_eligibility'];
$confirmation_type = $row['confirmation_type'];
$confirmation_page_id = $row['confirmation_page_id'];
$confirmation_alternative_page = $row['confirmation_alternative_page'];
$confirmation_alternative_page_contact_group_id = $row['confirmation_alternative_page_contact_group_id'];
$confirmation_alternative_page_id = $row['confirmation_alternative_page_id'];
$return_settings = $row;
// Read only once the 11.0.27 column is there; off until then.
$double_opt_in = isset($row['double_opt_in']) ? (int) $row['double_opt_in'] : 0;

// The same drawing of the form sent again with the same answers (Back, then
// the button once more, or two requests at once, which PHP's session lock
// runs one after the other) ends here, on the confirmation of the first.
require_once(dirname(__FILE__) . '/includes/fn/form_sent_once.php');
pg_form_sent_once_open((int) $_POST['page_id']);

// If auto-registration is disabled, then check if we need to show an error
// about the user not being logged in, if this form grants membership or private access.
if ($auto_registration == 0) {
    // if custom form grants membership access and the user is not logged in, then output error
    if ((($membership == 1) && ($membership_days > 0)) && ((isset($_SESSION['sessionusername']) == false ) || (pg_session_signed_in() == false))) {
        log_activity(pg_log_lang(array('string'=>'access denied to submit data to membership trial custom form ({var:1}) because user is not logged in','vars'=>$form_name)), $_SESSION['sessionusername'] ?? '');
        output_error(lang('You do not have access to submit data to this membership trial form because you are not logged in.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // If the user is not logged in and this form grants private access,
    // then log activity and output error.
    if (!USER_LOGGED_IN && $private && $private_folder_id) {
        log_activity(pg_log_lang(array('string'=>'access denied to submit data to custom form ({var:1}) that grants private access because user is not logged in','vars'=>$form_name)), $_SESSION['sessionusername'] ?? '');
        output_error(lang('You do not have access to submit data to this form because you are not logged in.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }
}

$user_id = '';
$contact_id = '';
$member_id = '';
$contact_mobile_phone = '';
$contact_countries = array();

// If the user is logged in, then get info for user.
if (USER_LOGGED_IN == true) {
    $query = "SELECT
                user.user_id,
                contacts.id as contact_id,
                contacts.member_id,
                contacts.mobile_phone,
                contacts.home_country,
                contacts.business_country
             FROM user
             LEFT JOIN contacts ON user.user_contact = contacts.id
             WHERE user.user_username = ?";
    $result = db_q($query, array((string) $_SESSION['sessionusername'])) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $user_id = $row['user_id'];
    $contact_id = $row['contact_id'];
    $member_id = $row['member_id'];
    $contact_mobile_phone = $row['mobile_phone'];
    $contact_countries = array('home_country' => $row['home_country'], 'business_country' => $row['business_country']);
}

// if custom form grants membership access and the user is a member or has been a member, then output error
if (($membership == 1) && ($membership_days > 0) && ($member_id != '')) {
    output_error(lang('You may not submit a membership trial form, because you are a member or have been a member.'));
}

// if user is logged into software, then get user info (we will use this in several places below)
if (isset($_SESSION['sessionusername']) == TRUE) {
    $user = validate_user();
}

// if user does not have access to form, log and output error
if (check_view_access($folder_id) == false) {
    log_activity(pg_log_lang(array('string'=>'access denied to submit data to custom form ({var:1})','vars'=>$form_name)), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to submit data to this form.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

/* end: check that user has access to submit this form */

// if form is disabled, output error
if (!$enabled) {
    output_error(lang('The form is disabled.'));
}

// A signed-in visitor who already sent the form is not shown it again ("If User
// has already submitted form in the past, then show"), so a second answer is not
// stored either: the visitor goes to the page or the message the form shows. Staff
// who opened the form from the panel or in edit mode may send it.
$drawn_on = pg_safe_redirect_path($_POST['send_to'] ?? '', PATH . encode_url_path(get_page_name((int) $_POST['page_id'])));
$answered = pg_cf_answered_screen((int) $_POST['page_id'], $return_settings,
    check_edit_access($folder_id) && ((($_POST['office_use_only'] ?? '') === 'true') || pg_cf_answered_from_panel($drawn_on)));

if ($answered['show'] != '') {
    go(($answered['show'] == 'page') ? $answered['url'] : URL_SCHEME . HOSTNAME . pg_cf_answered_address($drawn_on));
}

// An application programme's period (includes/fn/application_programs.php):
// before it opens and after it closes, a new entry or draft is refused with
// the programme's own text. A form with no open programme is not touched.
$application_refusal = pg_application_submit_refusal((int) $_POST['page_id']);

if ($application_refusal !== '') {
    output_error(h($application_refusal));
}

include_once('liveform.class.php');
$liveform = new liveform($_POST['page_id']);

$liveform->add_fields_to_session();

// If save-for-later is enabled and the visitor clicked save button,
// then remember that action.
if ($save and $liveform->field_in_session('save_button')) {
    $action = 'save';

// Otherwise visitor submitted form.
} else {
    $action = 'submit';
}

$connect_to_contact = '';

// if there is a connect to contact passed in the URL string then prepare and save it. This will be used later on.
// (only a string can be one; an array from connect_to_contact[]= counts as not passed)
if ((isset($_POST['connect_to_contact']) == TRUE) && is_string($_POST['connect_to_contact'])) {
    $connect_to_contact = trim(mb_strtolower($_POST['connect_to_contact']));
}

// get all fields for the custom form (we will use this in various areas below)
$query =
    "SELECT
        id,
        name,
        rss_field,
        label,
        type,
        required,
        default_value,
        use_folder_name_for_default_value,
        wysiwyg,
        multiple,
        maxlength,
        contact_field,
        office_use_only,
        upload_folder_id,
        quiz_question,
        quiz_answer" . (
            // Added in 2026.4.4; an installation running this code against an
            // older database must not lose its form to an unknown column.
            (function_exists('pg_cf_form_fields_has_column') && pg_cf_form_fields_has_column('validation_regex'))
                ? ",\n        validation_regex,\n        validation_message"
                : ",\n        '' AS validation_regex,\n        '' AS validation_message"
        ) . (
            // The visitor rules (2026.11.0), probed the same way.
            (function_exists('pg_schema_has') && pg_schema_has('form_fields', 'rules'))
                ? ",\n        rules"
                : ",\n        NULL AS rules"
        ) . "
    FROM form_fields
    WHERE (page_id = ?) AND (type != 'information')
    ORDER BY sort_order";
$result = db_q($query, array((string) ($_POST['page_id'] ?? ''))) or output_error('Query failed.');

$fields = array();

while ($row = mysqli_fetch_assoc($result)) {
    $fields[] = $row;
}

// The hidden fields the form carries, the CAPTCHA answer, and every field but a
// check box group or a multi-select post a single value. The CAPTCHA honeypot
// (body) is left out: anything in it, an array too, marks the submitter a bot.
$single_value_fields = array('folder_id', 'send_to', 'add_watcher', 'add_watcher_page_id', 'captcha_submitted_answer', 'captcha_validation', 'pg_form_issued', 'pg_form_drawing');

foreach ($fields as $field) {
    // A file control sends one file. One sent as name[] arrives with every key an
    // array, which the name checks and the copy below cannot take, so it counts
    // as no file chosen, the way an empty file control arrives.
    if ($field['type'] == 'file upload') {
        if (isset($_FILES[$field['id']]['name']) && is_array($_FILES[$field['id']]['name'])) {
            $_FILES[$field['id']] = array('name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0);
        }

    } else if (
        ($field['type'] != 'check box')
        && (($field['type'] != 'pick list') || ($field['multiple'] == 0))
    ) {
        $single_value_fields[] = $field['id'];
    }
}

// A ranking posts one value a place (`<id>[]`); its answer is the options
// in that order, one per line (pg_cf_ranking_join()).
foreach ($fields as $field) {
    $ranking_posted = $liveform->get_field($field['id']);
    $ranking_answer = pg_cf_ranking_join($field, isset($ranking_posted['value']) ? $ranking_posted['value'] : '');
    if ($ranking_answer !== null) {
        $liveform->assign_field_value($field['id'], $ranking_answer);
    }
}

pg_liveform_single_values($liveform, $single_value_fields);

// assume that we should not deal with office use only fields, until we find out otherwise
$office_use_only = FALSE;

// if the user has edit access to this page and if the user was in edit mode, then we need to deal with office use only fields, so remember that
if (
    (check_edit_access($folder_id) == true)
    && ($liveform->get_field_value('office_use_only') == 'true')
) {
    $office_use_only = TRUE;
}

$pretty_urls = check_if_pretty_urls_are_enabled($_POST['page_id']);

// A reference takes the records the form offered this visitor.
$collection_kinds = pg_reference_visitor_kinds(pg_coll_field_kinds(is_string($_POST['page_id'] ?? null) ? (int) $_POST['page_id'] : 0), array(), $liveform);

// The query of the address the form was drawn on: ?show_<field id>=false
// there draws the field hidden, and it still posts its default
// (get_form_info()).
$send_to_query = array();
parse_str((string) parse_url((string) $liveform->get_field_value('send_to'), PHP_URL_QUERY), $send_to_query);

// The SMS question the form did not draw, because the visitor could not be
// asked it (pg_cf_drop_sms_question()): it is neither required nor an answer.
$sms_question_dropped = array_diff_key($fields, pg_cf_drop_sms_question(
    $fields,
    (($connect_to_contact != 'false') && !empty($contact_mobile_phone)) ? array('mobile_phone' => $contact_mobile_phone) + $contact_countries : array(),
    $send_to_query));

// The fields "Shown when" hid from the visitor, because the field the rule
// names was not given one of its answers (pg_cf_shown_when_hidden()): such a
// field is neither required nor checked, its posted value is dropped and it
// writes nothing to the contact. The browser disabled it already; anything
// posted for it anyway is not an answer.
$shown_when_values = array();
foreach ($fields as $field) {
    $shown_when_values[$field['id']] = pg_cf_rule_value($liveform, $field);
}
$shown_when_hidden = pg_cf_shown_when_hidden($fields, $shown_when_values);
foreach ($fields as $field) {
    if (!isset($shown_when_hidden[$field['id']])) continue;
    if ($field['type'] == 'file upload') {
        $_FILES[$field['id']] = array('name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0);
    }
    $liveform->assign_field_value($field['id'], '');
    if ($liveform->field_in_session('rows_' . $field['id'])) {
        $liveform->assign_field_value('rows_' . $field['id'], '');
    }
}

// An upload field the form did not draw for this visitor takes no file: the
// checks below skip such a field, so a file posted for it anyway would be
// placed unchecked (its name, its size, PHP's error code).
foreach (pg_cf_undrawn_upload_ids($fields, $office_use_only, $sms_question_dropped) as $undrawn_upload_id) {
    $_FILES[$undrawn_upload_id] = array('name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0);
}

// A collection's rows fields (includes/fn/collection_rows.php): the posted
// list of each is checked here and written once the record exists; the
// field's own value is set by that write, never taken from the post.
$rows_field_ids = pg_coll_rows_site_check($liveform, is_string($_POST['page_id'] ?? null) ? (int) $_POST['page_id'] : 0, $action == 'submit', $office_use_only);

// loop through all fields in order to validate fields
foreach ($fields as $field_key => $field) {
    // if the field is an office use only field and we need to deal with office use only fields
    // or if the field is not an office use only field,
    // then the field appeared on the form, so validate the field
    if (
        (
            (($field['office_use_only'] == 1) && ($office_use_only == TRUE))
            || ($field['office_use_only'] == 0)
        )
        && !isset($sms_question_dropped[$field_key])
        && !isset($shown_when_hidden[$field['id']])
    ) {
        // if field is required and visitor clicked submit button,
        // then validate field
        // A rows field's own check is pg_coll_rows_site_check() above.
        if ($field['required'] and ($action == 'submit') and !in_array((int) $field['id'], $rows_field_ids, true)) {
            // if field is a file upload type
            if ($field['type'] == 'file upload') {
                if (empty($_FILES[$field['id']]['name'])) {
                    $error_message = pg_cf_required_message($field['type'], function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label'], 0);

                    $liveform->mark_error($field['id'], $error_message);
                }
                
            // else field is not a file upload type
            } else {
                // A lone check box (a consent) is labelled by a whole sentence,
                // so it gets a short message of its own.
                $option_count = ($field['type'] == 'check box')
                    ? (int) db_value("SELECT COUNT(*) FROM form_field_options WHERE form_field_id = '" . escape($field['id']) . "'")
                    : 0;
                $error_message = pg_cf_required_message($field['type'], function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label'], $option_count);

                $liveform->validate_required_field($field['id'], $error_message);
            }
        }

        // A signature that arrived as anything other than a PNG data URL is
        // refused here, so the form comes back with the field marked rather than
        // the submission being stored with a signature nobody can see.
        if (
            ($field['type'] == 'signature')
            && function_exists('pg_signature_png_from_data_url')
            && ($liveform->check_field_error($field['id']) == false)
            && ($liveform->get_field_value($field['id']) != '')
            && (pg_signature_png_from_data_url($liveform->get_field_value($field['id'])) === false)
        ) {
            $liveform->mark_error($field['id'], pg_signature_refusal_message($liveform->get_field_value($field['id'])));
        }

        // A file the web server would run or read as its own settings is
        // refused at validation, so the form comes back with the field marked
        // rather than a renamed file quietly landing in the upload folder.
        if (
            ($field['type'] == 'file upload')
            && ($liveform->check_field_error($field['id']) == false)
            && (isset($_FILES[$field['id']]) == true)
            && ($_FILES[$field['id']]['name'] != '')
            && pg_upload_name_blocked($_FILES[$field['id']]['name'])
        ) {
            $liveform->mark_error($field['id'], pg_upload_blocked_message(htmlspecialchars($_FILES[$field['id']]['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
        }

        // A file PHP did not accept (over upload_max_filesize, cut short, no
        // temporary folder) arrives with its name and an error code: the form
        // comes back with the field marked rather than storing a file that
        // is not there.
        if (
            ($field['type'] == 'file upload')
            && ($liveform->check_field_error($field['id']) == false)
            && (isset($_FILES[$field['id']]) == true)
            && ($_FILES[$field['id']]['name'] != '')
        ) {
            $upload_refusal = pg_upload_file_refusal($_FILES[$field['id']], pg_upload_limits()['file_max']);

            if ($upload_refusal !== '') {
                $liveform->mark_error($field['id'], htmlspecialchars($upload_refusal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }
        }

        // if field has date type and there is not already an error for this field and user entered value for field and submitted date is invalid, prepare error
        if (($field['type'] == 'date') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_date($liveform->get_field_value($field['id'])) == false)) {
            $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid date for {var:1}','vars'=>h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']))) );
        }
        
        // if field has date & time type and there is not already an error for this field and user entered value for field and submitted date & time is invalid, prepare error
        if (($field['type'] == 'date and time') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_date_and_time($liveform->get_field_value($field['id'])) == false)) {
            $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid date & time for {var:1}','vars'=>h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']))) );
        }
        
        // if field has email address type and there is not already an error for this field and user entered value for field and submitted e-mail address is invalid, prepare error
        if (($field['type'] == 'email address') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_email_address($liveform->get_field_value($field['id'])) == false)) {
            $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid e-mail address for {var:1}','vars'=>h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']))) );
        }
        
        // if field has time type and there is not already an error for this field and user entered value for field and submitted time is invalid, prepare error
        if (($field['type'] == 'time') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_time($liveform->get_field_value($field['id'])) == false)) {
            $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid time for {var:1}','vars'=>h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']))) );
        }

        // The field's maximum length and pattern, which the browser holds the
        // visitor to with maxlength and pattern: courtesies to somebody using
        // the form as intended, not controls, as anything can POST to this
        // script (pg_cf_answer_length_error(), pg_cf_pattern_error()). An answer
        // written to the contact also has to fit the contact's column, except
        // in a control the visitor does not see and could not shorten.
        if ($liveform->check_field_error($field['id']) == false) {
            $contact_width = ($connect_to_contact != 'false') ? pg_cf_contact_width($field) : 0;

            if (
                ($contact_width > 0)
                && (pg_cf_answer_length_error($field, $liveform->get_field_value($field['id']), $contact_width) !== null)
                && (
                    (isset($send_to_query['show_' . $field['id']]) && ($send_to_query['show_' . $field['id']] === 'false'))
                    || pg_cf_field_drawn_hidden((int) $_POST['page_id'], $field)
                )
            ) {
                $contact_width = 0;
            }

            $value_error = pg_cf_answer_length_error(pg_cf_account_email_field($field, $auto_registration), $liveform->get_field_value($field['id']), $contact_width);

            if ($value_error === null) {
                $value_error = pg_cf_pattern_error($field, $liveform->get_field_value($field['id']));
            }

            if ($value_error !== null) {
                $liveform->mark_error($field['id'], $value_error);
            }
        }

        // A number, an image or a reference of a collection's field.
        pg_coll_check_field($liveform, $field, $collection_kinds);

        // A pick list, radio button or check box group takes only values of
        // its option list; the browser sends nothing else. A field whose
        // choices are records, products or pages is checked above instead. A
        // field with no option rows (a designed box without a value posts
        // "on") has no list to hold it to.
        if (
            in_array($field['type'], array('pick list', 'radio button', 'check box'), true)
            && ($liveform->check_field_error($field['id']) == false)
            && !in_array(isset($collection_kinds[(int) $field['id']]) ? $collection_kinds[(int) $field['id']]['kind'] : '', array('reference', 'product', 'page'), true)
        ) {
            $option_values = array();
            $option_result = db_q("SELECT value FROM form_field_options WHERE form_field_id = ?", array((string) $field['id']));

            while ($option_result && ($option_row = mysqli_fetch_assoc($option_result))) {
                $option_values[] = $option_row['value'];
            }

            // A group ending with "Other" also takes that option's mark.
            $option_values = pg_cf_other_option_values($field, $option_values);

            $option_error = pg_cf_option_value_error($field, $liveform->get_field_value($field['id']), $option_values);

            if ($option_error !== null) {
                $liveform->mark_error($field['id'], $option_error);
            }
        }

        // A chosen "Other" asks for its text, at most 200 characters; the
        // text is posted as <id>_other and ignored while "Other" is not chosen.
        if ($liveform->check_field_error($field['id']) == false) {
            $other_error = pg_cf_other_error($field, $liveform->get_field_value($field['id']), $liveform->get_field_value($field['id'] . '_other'), $action == 'submit');

            if ($other_error !== null) {
                $liveform->mark_error($field['id'], $other_error);
            }
        }

        // A ranking's answer is every one of its options exactly once.
        if ($liveform->check_field_error($field['id']) == false) {
            $ranking_error = pg_cf_ranking_error($field, $liveform->get_field_value($field['id']));

            if ($ranking_error !== null) {
                $liveform->mark_error($field['id'], $ranking_error);
            }
        }

        // A video field takes the address of a video of the known services.
        if ($liveform->check_field_error($field['id']) == false) {
            $video_error = pg_cf_video_error($field, $liveform->get_field_value($field['id']));

            if ($video_error !== null) {
                $liveform->mark_error($field['id'], $video_error);
            }
        }

        // The field's visitor rules: a date not before today, a field required
        // for some answers of another. Checked here only; staff editing a
        // submission in the panel, the API and MCP are not held to them.
        pg_cf_check_rules($liveform, $field, $fields, $action == 'submit');

        // If this field is a title field and there is not already an error for this field,
        // and the visitor entered a value for this field, and pretty URLs are enabled,
        // then check if address name is already in use: only while the title
        // makes the address, a filled slug field comes first.
        if (
            ($field['rss_field'] == 'title')
            && ($liveform->check_field_error($field['id']) == false)
            && ($liveform->get_field_value($field['id']) != '')
            && ($pretty_urls == true)
            && ($address_field = pg_coll_address_field(array_map(function ($row) use ($liveform, $collection_kinds) {
                return array(
                    'id' => $row['id'],
                    'data' => is_scalar($liveform->get_field_value($row['id'])) ? (string) $liveform->get_field_value($row['id']) : '',
                    'kind' => $collection_kinds[(int) $row['id']]['kind'] ?? '',
                    'rss' => $row['rss_field']);
            }, $fields)))
            && ((string) $address_field['id'] === (string) $field['id'])
        ) {
            // If that address name is already in use, then output error.
            if (pg_record_address_taken($liveform->get_field_value($field['id']), $_POST['page_id'] ?? 0)) {
                $liveform->mark_error($field['id'], lang(array('string'=>'Sorry, that {var:1} is already in use. Can you please enter a different {var:1}?','vars'=>h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']))) );
            }
        }
    }
}

// The fee a submission of a form with a payment step owes, checked with the
// answers before anything is stored (null: none).
$form_fee = ($action == 'submit') ? pg_form_payment_check($liveform, (int) $_POST['page_id'], $fields, $shown_when_hidden) : null;

// The protections below hold every submission but staff's
// (pg_user_has_panel_access()); saving for later writes nothing to anyone.
$form_protected = ($action == 'submit') && !pg_user_has_panel_access();
$form_issued = '';

// A person needs a few seconds to fill a form; a script posting the moment
// it loaded the page, or a form drawn more than a day ago, is sent back. The
// time is signed when the form is drawn (pg_cf_issued_field()).
if ($form_protected && ($liveform->check_form_errors() == false)) {
    $form_issued = pg_cf_issued_verdict($liveform->get_field_value('pg_form_issued'), time(), pg_cf_issued_key());

    if ($form_issued == 'fast') {
        $liveform->mark_error('', lang('Please take a moment to check your entries and submit again.'));
    } else if ($form_issued != 'ok') {
        $liveform->mark_error('', lang('This form has expired. Please submit it again.'));
    }
}

// if CAPTCHA is enabled then validate CAPTCHA
if (CAPTCHA == TRUE) {
    validate_captcha_answer($liveform);
}

// The per address, per e-mail and per domain limits (Site Settings,
// Security). The address and domain counters apply only when the form mails,
// subscribes or registers the address typed in it, the case a stranger's
// inbox is flooded through; the visitor's own counter always applies.
$form_throttle_rows = array();

// What an e-mail address over its limit changes (pg_cf_address_limit_outcome()):
// '' nothing, 'hold' or 'paid'.
$form_address_outcome = '';
$form_address_full = array();

if ($form_protected && ($liveform->check_form_errors() == false)) {
    // StopForumSpam, when switched on, whether or not the CAPTCHA is; the
    // service is asked once per request (pg_form_spam_check()).
    pg_form_spam_check($liveform);

    // An office-use-only field a visitor cannot see is given its default
    // further down; the address is worked out from that same value.
    $form_field_values = array();

    foreach ($fields as $field) {
        if (($field['office_use_only'] == 1) && ($office_use_only == FALSE)) {
            $form_field_values[$field['id']] = ($field['use_folder_name_for_default_value'] == 1) ? '' : $field['default_value'];
        } else {
            $form_field_values[$field['id']] = $liveform->get_field_value($field['id']);
        }
    }

    $form_throttle_email = pg_cf_form_writes_to_submitter(array(
            'submitter_email'   => $submitter_email,
            'contact_group_id'  => $contact_group_id,
            'auto_registration' => $auto_registration))
        ? pg_cf_submitter_address_guess($fields, $form_field_values, (defined('USER_EMAIL_ADDRESS') ? (string) USER_EMAIL_ADDRESS : ''))
        : '';

    // An address the server could not resolve, or a proxy's or the local
    // network's, would count every visitor as one.
    $form_client_ip = waf_client_ip();
    $form_ip_subject = (pg_cf_visitor_address_counted($form_client_ip) && !waf_ip_is_infrastructure($form_client_ip)) ? waf_ip_subject($form_client_ip) : '';

    $form_throttle_rows = pg_cf_throttle_subjects($form_throttle_email, $form_ip_subject, pg_cf_throttle_limits());

    // Counted and tested in one step, before the hook code, so parallel
    // requests cannot all pass and a hook that ends the request is counted.
    if ($liveform->check_form_errors() == false) {
        $form_full_row = pg_cf_throttle_take($form_throttle_rows, null, $form_address_full);

        // The address's own limit holds back what the form writes to it, not
        // the message; only a fee that cannot wait for that is refused.
        if (!$form_full_row) {
            $form_address_outcome = pg_cf_address_limit_outcome($form_address_full, $form_fee, array(
                'contact_group_id'  => $contact_group_id,
                'auto_registration' => $auto_registration,
                'membership'        => (($membership == 1) && ($membership_days > 0))));

            if ($form_address_outcome === 'refuse') {
                $form_full_row = $form_address_full;
            } elseif ($form_address_outcome !== '') {
                pg_cf_throttle_log($form_address_full, false);
            }
        }

        if ($form_full_row) {
            pg_cf_throttle_log($form_full_row);
            $liveform->mark_error('', lang('Too many submissions. Please try again later.'));
        }
    }
}

// If hooks are enabled and there is hook code, then run it.
if ((defined('PHP_REGIONS') and PHP_REGIONS === true) && ($hook_code != '')) {
    eval(prepare_for_eval($hook_code));
}

// Every uploaded file is copied and given its files row before the forms row
// is written: a copy that fails (a full disk, a folder the web server cannot
// write) sends the form back with the field marked and takes back the files
// placed before it, rather than storing a submission whose attachment points
// at nothing.
$placed_uploads = array();

if ($liveform->check_form_errors() == false) {
    foreach ($fields as $field) {
        if (($field['type'] != 'file upload') || empty($_FILES[$field['id']]['name'])) {
            continue;
        }

        $file_name = prepare_file_name($_FILES[$field['id']]['name']);

        // Check if file name is already in use and change it if necessary.
        $file_name = get_unique_name(array(
            'name' => $file_name,
            'type' => 'file'));

        if (!pg_cf_place_upload($_FILES[$field['id']], FILE_DIRECTORY_PATH . '/' . $file_name)) {
            $liveform->mark_error($field['id'], lang(array('string' => 'The server could not accept {var:1}. Please try again.', 'vars' => h(pg_basename((string) $_FILES[$field['id']]['name'])))));
            pg_cf_remove_placed_uploads($placed_uploads);
            $placed_uploads = array();
            break;
        }

        // Get the position of the last period in order to get the extension.
        $position_of_last_period = mb_strrpos($file_name, '.');

        $file_extension = '';

        // If there is an extension then remember it.
        if ($position_of_last_period !== false) {
            $file_extension = mb_substr($file_name, $position_of_last_period + 1);
        }

        // create file record in database
        $query = "INSERT INTO files (
                    name,
                    folder,
                    type,
                    size,
                    user,
                    design,
                    attachment,
                    timestamp)
                 VALUES (?, ?, ?, ?, ?, '0', '1', UNIX_TIMESTAMP())";
        db_q($query, array(
            (string) $file_name,
            (string) pg_cf_upload_folder($field['upload_folder_id']),
            (string) $file_extension,
            (string) (int) @filesize(FILE_DIRECTORY_PATH . '/' . $file_name),
            (int) $user_id)) or output_error('Query failed.');

        $placed_uploads[$field['id']] = array('id' => mysqli_insert_id(db::$con), 'name' => $file_name);
    }
}

// The files chosen on the form that goes back are lost with this request.
if ($liveform->check_form_errors()) {
    $files_again = pg_cf_files_again_message($fields, $_FILES, $liveform->field_error_texts());

    if ($files_again !== '') {
        $liveform->add_warning($files_again);
    }
}

// A visitor sent back with an error has spent the fill time once; the form
// drawn for them next is signed accordingly (pg_cf_issued_time()), unless
// the refusal was for posting too fast (pg_cf_retry_noted()).
if (pg_cf_retry_noted($form_protected, $liveform->check_form_errors(), $form_issued)) {
    $_SESSION['software']['pg_form_retry'] = time();
}

// A chosen "Other" is stored as its text marked with the option's own
// ("Other: …", pg_cf_other_answer()), once every check has passed, so a form
// sent back still shows the option chosen.
if ($liveform->check_form_errors() == false) {
    foreach ($fields as $field) {
        if (pg_cf_field_other($field) !== null) {
            $liveform->assign_field_value($field['id'], pg_cf_other_answer($field, $liveform->get_field_value($field['id']), $liveform->get_field_value($field['id'] . '_other')));
        }
    }
}

// if an error does not exist
if ($liveform->check_form_errors() == false) {
    $reference_code = generate_form_reference_code();

    if ($action == 'save') {
        $complete = 0;
    } else {
        $complete = 1;
    }
    
    // create form
    $query = "INSERT INTO forms (
                page_id,
                complete,
                user_id,
                reference_code,
                tracking_code,
                affiliate_code,
                http_referer,
                ip_address,
                submitted_timestamp,
                last_modified_user_id,
                last_modified_timestamp)
             VALUES (?, ?, ?, ?, ?, ?, ?, IFNULL(INET_ATON(?), 0), UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())";
    $result = db_q($query, array(
        (string) ($_POST['page_id'] ?? ''),
        (string) $complete,
        (int) $user_id,
        (string) $reference_code,
        (string) get_tracking_code(),
        (string) get_affiliate_code(),
        (string) (isset($_SESSION['software']['http_referer']) ? $_SESSION['software']['http_referer'] : ''),
        (string) pg_auth_request_address(),
        (int) $user_id)) or output_error('Query failed.');
    $form_id = mysqli_insert_id(db::$con);
    pg_record_revisions_forget($form_id);
    
    // Prepare to keep track of whether there are selected options that override the upload folder
    // for file upload fields.
    $upload_folder_id = '';

    // Prepare to keep track of uploaded files so that we can update the folder for all of the files,
    // if we find a selected option that overrides the upload folder.
    $files = array();
    
    $administrator_email_addresses = array();

    // Prepare to keep track of the number of email address fields in order to determine if we can use
    // email address field value for recipient's address.
    $number_of_email_address_fields = 0;

    // Prepare variable that we will use to store value for email address field in case we need to use it for recipient email.
    $email_address = '';

    // Prepare to store connect to contact email address value which we will use for submitter email address.
    $connect_to_contact_email_address = '';

    // The first name the form writes to the contact, which tells apart two
    // people of one e-mail address.
    $connect_to_contact_first_name = '';

    // Built up one "column = value," clause at a time in the loop below and in
    // the membership block further down, so it has to start out empty.
    $sql_update_contact = '';

    // Whether the e-mail opt-in the contact gets below is the visitor's own
    // answer: set by the last field bound to opt_in, as that one is stored.
    $contact_opt_in_asked = false;

    // The same for the SMS marketing question, a field bound to opt_in_sms:
    // no contacts column holds it, so its posted value is kept here for the
    // consent log.
    $contact_sms_opt_in_asked = false;
    $contact_sms_opt_in = '';

    // Only set when this submission creates a user account; the notification
    // further below is written either way.
    $username = '';

    // The signatures drawn on the form, stored after the loop.
    $signature_pending = array();
    
    // loop through all fields
    foreach ($fields as $field_key => $field) {
        // If the field is an office use only field and office use only fields did not appear on the form,
        // then set the value of the field to the default value
        if (($field['office_use_only'] == 1) && ($office_use_only == FALSE)) {
            // If field is set to use folder name for default value, then use it.
            if ($field['use_folder_name_for_default_value'] == 1) {
                $folder_name = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . escape($liveform->get_field_value('folder_id')) . "'");
                $liveform->assign_field_value($field['id'], $folder_name);

            // Otherwise use default value from field.
            } else {
                $liveform->assign_field_value($field['id'], $field['default_value']);
            }
        }
        
        // assume that the form data type is standard until we find out otherwise
        $form_data_type = 'standard';
        
        // if the form field's type is date, date and time, or time, then set form data type to the form field type
        if (
            ($field['type'] == 'date')
            || ($field['type'] == 'date and time')
            || ($field['type'] == 'time')
        ) {
            $form_data_type = $field['type'];
            
        // else if the form field is a wysiwyg text area, then set type to html and prepare content for input
        } elseif (($field['type'] == 'text area') && ($field['wysiwyg'] == 1)) {
            $form_data_type = 'html';
            
            $liveform->assign_field_value($field['id'], prepare_rich_text_editor_content_for_input(pg_sanitize_rich_text($liveform->get_field_value($field['id']))));
        }
        
        // if this field has multiple values (i.e. check box group or pick list)
        if (is_array($liveform->get_field_value($field['id'])) == true) {
            foreach ($liveform->get_field_value($field['id']) as $value) {
                // store form data
                $query = "INSERT INTO form_data (
                            form_id,
                            form_field_id,
                            data,
                            name,
                            type)
                         VALUES (?, ?, ?, ?, ?)";
                $result = db_q($query, array(
                    (string) $form_id,
                    (string) $field['id'],
                    (string) prepare_form_data_for_input($value, $field['type']),
                    (string) $field['name'],
                    (string) $form_data_type)) or output_error('Query failed.');
            }

        // else this field does not have multiple values
        } else {
            // if field has file upload type and file was uploaded for field, prepare uploaded file
            // The file and its files row were placed before the forms row.
            if (($field['type'] == 'file upload') && isset($placed_uploads[$field['id']])) {
                $file_id = $placed_uploads[$field['id']]['id'];
                $data = '';

                // Add file to array, so later we can update the folder for the file,
                // if we find a selected option that overrides the upload folder.
                $files[] = array('id' => $file_id);
                
            // A signature is stored the way an uploaded file is - the drawing
            // becomes a file and form_data points at it - but through its own
            // path, because what makes it worth keeping is the record written
            // beside it. Its row is written without a file here; the record is
            // written once every answer is stored (pg_signature_store_pending()),
            // because the document it is bound to is the answers as stored.
            } else if (($field['type'] == 'signature') && function_exists('pg_signature_ready') && pg_signature_ready()) {
                $file_id = '';
                $data = '';

                $signature_png = pg_signature_png_from_data_url($liveform->get_field_value($field['id']));

                if ($signature_png !== false) {
                    $signature_pending[] = array(
                        'field_id' => $field['id'],
                        'label' => $field['label'],
                        'png' => $signature_png,
                        'strokes' => pg_signature_clean_strokes(isset($_POST[$field['id'] . '_strokes']) ? $_POST[$field['id'] . '_strokes'] : ''),
                    );
                }

            // else field does not have file upload type
            } else {
                $file_id = '';
                $data = $liveform->get_field_value($field['id']);
            }
            
            // store form data
            $query = "INSERT INTO form_data (
                        form_id,
                        form_field_id,
                        file_id,
                        data,
                        name,
                        type)
                     VALUES (?, ?, ?, ?, ?, ?)";
            $result = db_q($query, array(
                (string) $form_id,
                (string) $field['id'],
                (int) $file_id,
                (string) prepare_form_data_for_input($data, $field['type']),
                (string) $field['name'],
                (string) $form_data_type)) or output_error('Query failed.');
            
            // if this field is connected to a contact field, and if connect to contact is on, prepare SQL for updating contact
            // An e-mail question the form did not draw is no answer: the contact keeps its own.
            if (($field['contact_field']) && ($connect_to_contact != 'false') && !isset($shown_when_hidden[$field['id']]) && !pg_form_opt_in_undrawn($field, $_POST)) {
                // Only a choice the visitor saw holds the visitor's answer.
                // An office-use-only field is filled by staff in edit mode
                // or carries its default, a designed hidden input is
                // stored as a text box, and a field hidden through the
                // address posts its default.
                $field_asked = ($field['office_use_only'] == 0)
                    && pg_cf_type_has_options($field['type'])
                    && !(isset($send_to_query['show_' . $field['id']]) && ($send_to_query['show_' . $field['id']] === 'false'));

                if (!pg_cf_contact_column($field['contact_field'])) {
                    $contact_sms_opt_in_asked = $field_asked && !isset($sms_question_dropped[$field_key]);
                    $contact_sms_opt_in = $liveform->get_field_value($field['id']);

                // if contact_field is image and type is file upload we can use file id for connect to contact image
                } else if(($field['contact_field'] == 'image') && ($field['type'] == 'file upload')){
                    $sql_update_contact .= "file_id = '" . escape($file_id) . "', ";
                    // we remove image data. we dont need it while field type changed
                    $sql_update_contact .= "image = '', ";
                }else{
                    // if this is not file upload but contact_field is image than remove file_id.
                    if($field['contact_field'] == 'image'){
                        $sql_update_contact .= "file_id = '0', ";
                    }
                    $sql_update_contact .= $field['contact_field'] . " = '" . escape($liveform->get_field_value($field['id'])) . "', ";

                    if ($field['contact_field'] == 'opt_in') {
                        $contact_opt_in_asked = $field_asked;

                        // A 0 out of a field the visitor did not see is no
                        // answer, unless staff filled the field in.
                        if (
                            pg_contact_unasked_ready()
                            && ($field_asked || (($field['office_use_only'] == 1) && $office_use_only) || ((int) $liveform->get_field_value($field['id']) === 1))
                        ) {
                            $sql_update_contact .= "opt_in_unasked = '0', ";
                        }
                    }
                }
            }

            // If this field has an email address field type, then increment counter and store email address
            // in case we need to use email address for submitter email address.
            if ($field['type'] == 'email address') {
                $number_of_email_address_fields++;

                $email_address = $liveform->get_field_value($field['id']);
            }
            
            // if this field is connected to contact e-mail address, then remember this e-mail address because we will use it later
            if ($field['contact_field'] == 'email_address') {
                $connect_to_contact_email_address = $liveform->get_field_value($field['id']);
            }

            if ($field['contact_field'] == 'first_name') {
                $connect_to_contact_first_name = $liveform->get_field_value($field['id']);
            }
        }
        
        // If this field is a pick list (without multi-selection) or radio button, then determine if there is an upload folder
        // set for the option that was selected, so that we can override the upload folder
        // for file upload fields if any exist.
        if (
            (
                ($field['type'] == 'pick list')
                && ($field['multiple'] == 0)
            )
            || ($field['type'] == 'radio button')
        ) {
            // The value is compared as it is written: to the column's
            // collation "Istanbul" and "İstanbul" are one text.
            // We join the folder table in order to make sure that folder still exists for id.
            $test_upload_folder_id = db_value(
                "SELECT folder.folder_id
                FROM form_field_options
                LEFT JOIN folder ON form_field_options.upload_folder_id = folder.folder_id
                WHERE
                    (form_field_options.form_field_id = '" . escape($field['id']) . "')
                    AND (form_field_options.upload_folder_id != 0)
                    AND (CAST(form_field_options.value AS BINARY) = CAST('" . escape(trim((string) $liveform->get_field_value($field['id']))) . "' AS BINARY))");

            // If an upload folder was found for the option that was selected,
            // then store upload folder.
            if ($test_upload_folder_id != '') {
                $upload_folder_id = pg_cf_upload_folder($test_upload_folder_id);
            }
        }
        
        // if field is a pick list, checkbox or radio button, then add e-mail addressess for form field options to array if there are any, so that we can later send e-mails to those administrators
        if (($field['type'] == 'pick list') || ($field['type'] == 'radio button') || ($field['type'] == 'check box')) {
            $where = '';
            
            // if this field has multiple values (i.e. check box group or pick list), then loop through it and build sql where statement to include all values
            if (is_array($liveform->get_field_value($field['id'])) == true) {
                foreach ($liveform->get_field_value($field['id']) as $value) {
                    // if the where statement is not blank, then add OR
                    if ($where != '') {
                        $where .= ' OR ';
                    }
                    
                    $where .= "CAST(value AS BINARY) = CAST('" . escape(trim((string) $value)) . "' AS BINARY)";
                }

            // else this field does not have multiple values, so build sql where statement to include only this value
            } else {
                $where = "CAST(value AS BINARY) = CAST('" . escape(trim((string) $liveform->get_field_value($field['id']))) . "' AS BINARY)";
            }
            
            // get e-mail address from form_field_options table for the field
            $query = "SELECT email_address FROM form_field_options WHERE (form_field_id = '" . escape($field['id']) . "') AND (email_address != '') AND ($where)";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            
            // An option may hold several addresses, separated by commas; each
            // is added once (pg_cf_option_admin_addresses()).
            $option_email_addresses = $administrator_email_addresses;

            while ($row = mysqli_fetch_assoc($result)) {
                $option_email_addresses[] = $row['email_address'];
            }

            $administrator_email_addresses = pg_cf_option_admin_addresses($option_email_addresses);
        }
    }

    // The rows of its rows fields, now that the record exists; the save was
    // checked above, so only a failed write is left, and the record stays.
    if (pg_coll_rows_screen_write($liveform, is_string($_POST['page_id'] ?? null) ? (int) $_POST['page_id'] : 0, $form_id, $complete == 1, $user_id, $office_use_only)) {
        log_activity(pg_log_lang(array('string' => 'the rows of submitted form ({var:1}) could not be saved', 'vars' => $reference_code)), $_SESSION['sessionusername'] ?? '');
    }

    if ($signature_pending) {
        pg_signature_store_pending($form_id, $_POST['page_id'] ?? 0, $signature_pending);
    }

    // A completed entry of an open application programme: its entry row,
    // with its eligibility checked now that every answer is stored. It never
    // refuses the entry.
    if ($complete == 1) {
        pg_application_entry_record((int) $_POST['page_id'], (int) $form_id);
    }

    // If pretty URLs are enabled, then update address name.
    if ($pretty_urls == true) {
        update_submitted_form_address_name($form_id);
    }

    // If a selected option that overrides the upload folder was found
    // and at least one file was uploaded, then update the folder for all files that were uploaded.
    if (
        ($upload_folder_id != '')
        && (count($files) > 0)
    ) {
        foreach ($files as $file) {
            db("UPDATE files SET folder = '$upload_folder_id' WHERE id = '" . $file['id'] . "'");
        }
    }

    // A signed-in person may fill a form in for somebody else - staff booking
    // an appointment for a patient on the phone. When the e-mail the form
    // writes to the contact is not theirs, the values belong to that other
    // person: the submission gets a contact of its own, as an anonymous one
    // does, and the signed-in person's contact is left as it was. A form with
    // no contact e-mail field cannot tell the two apart and keeps updating
    // the signed-in person's contact. A parent gives one address for two
    // children: there the first name tells them apart, but on a form that
    // grants a membership, which is the account's whatever name is typed. The
    // name tells them apart too where the address was asked and left empty.
    $contact_for_someone_else = pg_cf_contact_is_someone_else(
        $connect_to_contact_email_address,
        $contact_id,
        $sql_update_contact,
        ($membership == 1) ? '' : $connect_to_contact_first_name,
        pg_cf_form_asks_contact_email($fields, $shown_when_hidden));

    if ($contact_for_someone_else) {
        $contact_id = '';
    }

    // If the visitor clicked save-for-later button, then send visitor back to
    // custom form page with a confirmation notice and don't complete actions below.
    if ($action == 'save') {

        // If there is a contact, then connect form to contact.
        // We have to do this here, because we are not going to run
        // the rest of the code in this script for save-for-later.
        if ($contact_id) {
            db(
                "UPDATE forms
                SET contact_id = '$contact_id'
                WHERE id = '$form_id'");
        }

        $url = build_url(array(
            'url' => $liveform->get('send_to'),
            'parameters' => array($_POST['page_id'] . '_save_confirmation' => 'true')));

        $liveform->remove();

        pg_form_sent_once_remember($url, '', true);
        go($url);

    }

    // The score of a quiz, before anything the form gives (a form saved for
    // later ended above; it is scored when it is completed,
    // pg_cf_quiz_rescore()).
    $quiz_score = null;
    $quiz_need = ($quiz == 1) ? (int) $quiz_pass_percentage : 0;

    if ($quiz == 1) {
        $quiz_values = array();

        foreach ($fields as $field) {
            $quiz_values[$field['id']] = $liveform->get_field_value($field['id']);
        }

        // A question "Shown when" hid from the visitor was not asked.
        $quiz_score = pg_cf_quiz_score($fields, $quiz_values, $shown_when_hidden, pg_cf_quiz_options($fields));

        // update submitted form with quiz score
        $query =
            "UPDATE forms
            SET quiz_score = ?
            WHERE id = ?";
        $result = db_q($query, array((string) $quiz_score, (string) $form_id)) or output_error('Query failed.');
    }

    $quiz_passed = pg_cf_quiz_passed($quiz_score, $quiz_need);

    // What the form gives goes to those who pass: the membership, the private
    // folder, the contact group and the offer are off for this submission.
    // $offer stays, so the e-mails still replace ^^key_code^^, with nothing.
    if (!$quiz_passed) {
        $membership = 0;
        $private = 0;
        $contact_group_id = 0;
        $offer_id = 0;
    }

    // The typed address has used up its day: nothing is set up for it. No
    // account, group, offer code or new contact, as for an address that has
    // an account already, so the answer tells the sender nothing. A signed-in
    // person's own contact and what the form gives their account stay.
    if ($form_address_outcome === 'hold') {
        $auto_registration = 0;
        $contact_group_id = 0;
        $offer_id = 0;

        if (!$contact_id) {
            $membership = 0;
            $sql_update_contact = '';
        }
    }

    if ($form_address_outcome !== '') {
        pg_cf_address_limit_keep($form_id, $reference_code, $form_address_outcome, $form_address_full['limit']);
    }

    // create array that will be used to store contact groups that contact should be added to
    $contact_groups = array();

    // Figure out the email address for the submitter, that we will use in several locations below.
    $submitter_email_address = '';

    // If a connect to contact email address field exists on this form,
    // then use the value for that field for the submitter email address.
    if ($connect_to_contact_email_address != '') {
        $submitter_email_address = $connect_to_contact_email_address;

    // Otherwise if the user is logged, then let's use the user's email address.
    } else if (USER_EMAIL_ADDRESS) {
        $submitter_email_address = USER_EMAIL_ADDRESS;

    // Otherwise if there was just one email address field,
    // then let's assume that is the submitter's email address.
    } else if ($number_of_email_address_fields == 1) {
        $submitter_email_address = $email_address;
    }

    // Assume that an existing auto-registration user is not found,
    // until we find out otherwise.  We will use this later to
    // determine where we should connect to the contact to the user or not.
    $auto_registration_existing_user_found = false;

    // If auto-registration is enabled and the user is not logged in,
    // or the user is logged in but connect to contact is disabled,
    // and there is a submitter email address, then deal with auto-registration.
    if (
        ($auto_registration == 1)
        &&
        (
            (!USER_LOGGED_IN)
            || ($connect_to_contact == 'false')
        )
        && ($submitter_email_address != '')
        // A blocked address gets no account from a form submission either.
        // The submission itself is still stored - the operator wanted the
        // message; what is refused is the membership it would have created.
        && (pg_email_blocked($submitter_email_address) == false)
    ) {
        // Check if a user already exists for the email address.
        $existing_user_id = db_value("SELECT user_id FROM user WHERE " . pg_email_address_sql('user_email', $submitter_email_address));

        // If a user does not exist, then create user.
        if (!$existing_user_id) {
            // Create a username by using everything before "@" in the email address,
            // and, if necessary, add numbers to the end to make it unique.
            $username = strtok($submitter_email_address, '@');
            $username = get_unique_username($username);

            // Created without a password (algo 3, which no password matches):
            // the visitor sets one through the set password link issued below,
            // or on the change password screen while still signed in.
            $user_id = create_member_user(array(
                'username' => $username,
                'email'    => $submitter_email_address,
            ));

            pg_set_password_link_issue($user_id);

            pg_ad_conversion_registration((int) $user_id, $submitter_email_address);

            // Remember the account in the session, so the sender's e-mail and
            // the confirmation page can name it and draw its set password link.
            $_SESSION['software']['custom_form_auto_registration'][$form_id] = array(
                'email_address' => $submitter_email_address,
                'user_id'       => (int) $user_id,
                'kiosk'         => pg_form_account_in_kiosk($_SESSION),
            );

            // If there is a registration contact group, then add the user to it.
            if (REGISTRATION_CONTACT_GROUP_ID) {
                $contact_groups[] = REGISTRATION_CONTACT_GROUP_ID;
            }

            // If the user is not already logged in, then auto-login user.
            // The user might already be logged in if connect-to-contact was disabled.
            // A kiosk's browser is the next visitor's too and stays signed out:
            // the set password link goes by e-mail (pg_form_account_kiosk_mail()).
            if (!USER_LOGGED_IN && !pg_form_account_in_kiosk($_SESSION)) {
                pg_session_sign_in($user_id, $username);
                pg_form_account_mark($user_id);

                // Bind this fresh session to a device token, so it is in the
                // session lists, counts toward the device limit and can be signed
                // out from another device. The browser gets no cookie: this
                // sign-in ends with its session.
                pg_login_set_device_cookie((int) $_SESSION['sessionuserid'], false, false);

                require_once(dirname(__FILE__) . '/connect_user_to_order.php');
                connect_user_to_order();

                log_activity(pg_log_lang(array('string' => 'user was auto-logged in by custom form auto-registration')), $_SESSION['sessionusername']);
            }

            // Update the submitter for the submitted form, so it matches
            // the user we just created.
            db(
                "UPDATE forms
                SET user_id = '$user_id'
                WHERE id = '$form_id'");

        // Otherwise a user was found, so remember that. A typed e-mail address
        // is not proof of being that user, so the submission is not bound to
        // the account: $user_id stays what the session says - empty for an
        // anonymous visitor, or the signed-in user, who may well have typed
        // their own address. Binding it would let anybody attach a submission
        // to an account they do not own, and the membership start page and the
        // private folder access granted further below would follow that
        // account instead of the person who actually submitted the form.
        } else {
            $auto_registration_existing_user_found = true;
        }
    }

    $key_code = '';

    // If this form grants an offer, then deal with that.
    if ($offer && $offer_id) {
        $offer_code = db_value("SELECT code FROM offers WHERE id = '$offer_id'");

        // If an offer was found, then continue.
        if ($offer_code != '') {
            // Assume the visitor is not eligible until we find out otherwise.
            $eligible = false;

            switch ($offer_eligibility) {
                case 'everyone':
                    $eligible = true;
                    break;

                case 'new_contacts':
                    if (
                        ($submitter_email_address != '')
                        && !pg_cf_quiz_address_known($submitter_email_address, (int) $_POST['page_id'], $quiz_need)
                    ) {
                        $eligible = true;
                    }

                    break;
                
                case 'existing_contacts':
                    if (
                        ($submitter_email_address != '')
                        && pg_cf_quiz_address_known($submitter_email_address, (int) $_POST['page_id'], $quiz_need)
                    ) {
                        $eligible = true;
                    }

                    break;
            }

            // If the visitor is eligible for the offer, then create key code.
            if ($eligible == true) {
                $key_code = $reference_code;

                // A code with no end date keeps the zero date, as the panel writes it.
                $expiration_date = '0000-00-00';

                // If a number of validity days has been defined, then calculate expiration date.
                if ($offer_days) {
                    $expiration_date = date('Y-m-d', strtotime('+' . $offer_days . ' day'));
                }

                db(
                    "INSERT INTO key_codes (
                        code,
                        offer_code,
                        enabled,
                        expiration_date,
                        single_use,
                        report,
                        notes,
                        user,
                        timestamp)
                    VALUES (
                        '$key_code',
                        '" . e($offer_code) . "',
                        '1',
                        '" . $expiration_date . "',
                        '1',
                        'offer_code',
                        '',
                        '" . (int) USER_ID . "',
                        UNIX_TIMESTAMP())");

                log_activity(pg_log_lang(array('string'=>'key code ({var:1}) was created because a custom form, that grants an offer, was submitted','vars'=>$reference_code)), $_SESSION['sessionusername'] ?? '');
            }
        }
    }
    
    // If the custom form grants membership access, and if connect to contact is on, then update the contact's member id (i.e. reference code) and expiration date and set user's start page if necessary
    if (($membership == 1) && ($membership_days > 0) && ($connect_to_contact != 'false')) {
        // Create expiration date based on membership_days value, in calendar
        // days: a clock change is no part of the count.
        $expiration_date = date('Y-m-d', pg_calendar_days_later($membership_days));
        
        // Add member_id and expiration_date to query.
        $sql_update_contact .= 
            "member_id = '" . $reference_code . "', 
            expiration_date = '" . $expiration_date . "', ";
        
        // if there is a membership start page selected for this custom form, then check if page still exists and set user's start page if necessary
        if ($membership_start_page_id != 0) {
            // check if membership start page still exists
            $query = "SELECT page_id FROM page WHERE page_id = ?";
            $result = db_q($query, array((string) $membership_start_page_id)) or output_error('Query failed.');
            
            // if the membership start page still exists, then continue to set user's start page
            if (mysqli_num_rows($result) > 0) {
                $query = "UPDATE user SET user_home = ? WHERE user_id = ?";
                $result = db_q($query, array((string) $membership_start_page_id, (string) $user_id)) or output_error('Query failed.');
            }
        }
    }
    
    // if contact needs to be updated, create contact if necessary and then update contact
    if ($sql_update_contact) {
        // if contact does not exist, create new contact
        if (!$contact_id) {
            $query = "INSERT INTO contacts
                     SET
                        description = '',
                        " . pg_cf_new_contact_opt_in_sql((int) $contact_group_id) . ",
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()";
            $result = db_q($query, array((int) $user_id)) or output_error('Query failed.');
            $contact_id = mysqli_insert_id(db::$con);
            $new_contact_id = $contact_id;

            // If there is a user for this submitted form,
            // and it is not an existing user that was found via auto-registation
            // then connect contact record to user record.
            // We don't want to connect the contact to the user record
            // if the user was found via auto-registation,
            // because this visitor did not login as that user,
            // so we don't want the visitor to be allowed to destroy
            // and existing connection to some other contact. A form filled
            // in for somebody else is not connected to the signed-in user
            // either: the contact is that other person's.
            if (($user_id) && ($auto_registration_existing_user_found == false) && !$contact_for_someone_else) {
                $query = "UPDATE user SET user_contact = ? WHERE user_id = ?";
                $result = db_q($query, array((string) $contact_id, (string) $user_id)) or output_error('Query failed.');
            }
        }
        
        // a contact made above is traced once it is filled in, as a create
        $audit_before = empty($new_contact_id) ? pg_audit_fetch('contacts', (int) $contact_id) : array();
        $query = "UPDATE contacts
                 SET
                    $sql_update_contact
                    user = '" . (int) $user_id . "',
                    timestamp = UNIX_TIMESTAMP()
                 WHERE id = '$contact_id'";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

        if (empty($new_contact_id)) {
            pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);
        } else {
            // A new contact of an address that turned off all e-mail keeps
            // that, unless the form asked or signs up to a mailing list.
            pg_cf_new_contact_keep_opt_out((int) $contact_id, $contact_opt_in_asked, (int) $contact_group_id);
        }

        // The visitor's answers go to the consent log as stored: the opt_in
        // column keeps the posted value cast to an integer; the SMS answer
        // counts only while SMS is ready and the contact has a mobile number
        // after the save (pg_cf_sms_answers()). A contact filled in for
        // somebody else holds that person's values, not the visitor's answer.
        // A repeated answer writes nothing (pg_consent_log_answers()).
        if (($contact_opt_in_asked || $contact_sms_opt_in_asked) && !$contact_for_someone_else) {
            $consent_contact = db_item("SELECT email_address, opt_in, mobile_phone, home_country, business_country FROM contacts WHERE id = '" . (int) $contact_id . "'");

            if ($consent_contact) {
                $consent_answers = pg_cf_sms_answers($contact_sms_opt_in_asked, $consent_contact['mobile_phone'], $contact_sms_opt_in, pg_sms_contact_countries($consent_contact));

                if ($contact_opt_in_asked) {
                    $consent_answers['email:marketing'] = ((int) $consent_contact['opt_in'] === 1);
                }

                pg_consent_log_answers(
                    array(
                        'email' => $consent_contact['email_address'],
                        'user_id' => (int) $user_id,
                        'contact_id' => (int) $contact_id),
                    $consent_answers,
                    'form');
            }
        }
    }

    // Announced only now: the row above was created empty and has just been
    // filled in from the submitted form.
    if (!empty($new_contact_id)) {
        pg_audit_site_record('create', 'contacts', (int) $new_contact_id);
        pg_announce_contact_created($new_contact_id, null, $form_address_outcome !== '');
    }
    
    // A completed entry on a volunteer programme's form becomes an
    // application of that contact (includes/fn/volunteer_programmes.php).
    if ($contact_id && ($complete == 1)) {
        pg_volunteer_application_record((int) ($_POST['page_id'] ?? 0), (int) $form_id, (int) $contact_id);
    }

    // if there is a contact, then add contact to contact groups and connect contact to submitted form
    if ($contact_id) {
        // The form's own group. With double opt-in the contact joins it only
        // through the confirmation link (includes/fn/form_subscription.php).
        // Kept apart because the loop below reuses $contact_group_id.
        $form_contact_group_id = (int) $contact_group_id;
        $form_contact_group_held = ($double_opt_in === 1)
            && ($form_contact_group_id > 0)
            && pg_fs_hold_group($double_opt_in, $form_contact_group_id, pg_fs_is_member($contact_id, $form_contact_group_id))
            && (pg_fs_group($form_contact_group_id) !== null);

        // if contact group is set for custom form, add it to array
        if (($contact_group_id != 0) && !$form_contact_group_held) {
            $contact_groups[] = $contact_group_id;
        }
        
        // if the custom form grants membership access,
        // and the membership contact group is set,
        // and the membership contact group has not already been added to the contact groups array
        // then add membership contact group to contact groups array
        if (($membership == 1) && ($membership_days > 0) && (MEMBERSHIP_CONTACT_GROUP_ID != 0) && (in_array(MEMBERSHIP_CONTACT_GROUP_ID, $contact_groups) == false)) {
            $contact_groups[] = MEMBERSHIP_CONTACT_GROUP_ID;
        }

        // The registration or membership group may be the form's group too;
        // the contact joins it through that, and nothing waits for a link.
        if ($form_contact_group_held && in_array($form_contact_group_id, array_map('intval', $contact_groups), true)) {
            $form_contact_group_held = false;
        }
        
        // loop through contact groups that contact should be added to
        foreach ($contact_groups as $contact_group_id) {
            // check if contact group exists
            // a group filled by rules is never written by a form
            $query = "SELECT id FROM contact_groups WHERE (id = ?) AND " . pg_audience_hand_sql();
            $result = db_q($query, array((string) $contact_group_id)) or output_error('Query failed.');
            
            // if contact group exists
            if (mysqli_num_rows($result) > 0) {
                // check if contact is already in contact group
                $query =
                    "SELECT contact_id
                    FROM contacts_contact_groups_xref
                    WHERE
                        (contact_id = ?)
                        AND (contact_group_id = ?)";
                $result = db_q($query, array((string) $contact_id, (string) $contact_group_id)) or output_error('Query failed.');
                
                // if contact is not already in contact group, then add contact to contact group
                if (mysqli_num_rows($result) == 0) {
                    $query =
                        "INSERT INTO contacts_contact_groups_xref (
                            contact_id,
                            contact_group_id)
                        VALUES (?, ?)";
                    $result = db_q($query, array((string) $contact_id, (string) $contact_group_id)) or output_error('Query failed.');

                    // The same seam every other door announces through, so a
                    // "joined a group" profile, flow and the members_changed
                    // webhook start for a form sign-up too.
                    $joined = pg_fs_confirm_joined($contact_id, mysqli_affected_rows(db::$con));

                    if ($joined && function_exists('pg_announce_contact_group_members')) {
                        pg_announce_contact_group_members($contact_group_id, $joined);
                    }
                }
            }
        }

        // A signed-in visitor who left the form's list on the e-mail
        // preferences screen and signs up again through a single opt-in form
        // is subscribed again: the group's opt_in row 0 would otherwise keep
        // every mail of the list away (pg_fs_resubscribe()).
        if (!$form_contact_group_held
            && in_array($form_contact_group_id, array_map('intval', $contact_groups), true)
            && pg_fs_resubscribe(
                $double_opt_in,
                $form_contact_group_id,
                USER_LOGGED_IN && !$contact_for_someone_else,
                pg_fs_group_opt_in($contact_id, $form_contact_group_id))
            && (pg_fs_group($form_contact_group_id) !== null)) {
            pg_fs_resubscribe_write($contact_id, $form_contact_group_id);
        }

        // A member's sign-up to a mailing list is their yes to marketing
        // e-mail; with double opt-in the press on the mailed link is.
        if (!$form_contact_group_held && ($double_opt_in !== 1)
            && in_array($form_contact_group_id, array_map('intval', $contact_groups), true)
            && ($form_contact_group = pg_fs_group($form_contact_group_id))
            && pg_fs_sign_up_opts_in(
                (int) $form_contact_group['email_subscription'] === 1,
                USER_LOGGED_IN && !$contact_for_someone_else,
                $contact_opt_in_asked)) {
            pg_fs_opt_in_write($contact_id, (int) $user_id);
        }

        // connect contact to submitted form
        $query =
            "UPDATE forms
            SET contact_id = ?
            WHERE id = ?";
        $result = db_q($query, array((string) $contact_id, (string) $form_id)) or output_error('Query failed.');
        pg_lead_tie('form', (int) $contact_id, (int) $form_id); // visitor journey: the form sent (and its group yes) ties the consenting browser
        pg_lead_became('form', (int) $contact_id, (int) $form_id); // the contact's first form: its first and last touch

        // Mail the confirmation link to the contact's own address.
        if ($form_contact_group_held) {
            pg_fs_hold_submission($form_id, $contact_id, $form_contact_group_id);
        }
    }

    // If this form grants private access and there is a user,
    // then give user access to private folder, and set start page, if necessary.
    // There should almost always be a user here, however there are very rare situations
    // where, for example, if auto-registration was enabled, but there is no email address field,
    // there might be no user at this point.  The admin should resolve that themselves.
    if ($private && $private_folder_id && $user_id) {
        // Get access control values for this user and folder.
        $row = db_item(
            "SELECT 
                aclfolder_rights AS rights,
                expiration_date
            FROM aclfolder
            WHERE
                (aclfolder_user = '" . $user_id . "')
                AND (aclfolder_folder = '$private_folder_id')");

        $rights = $row['rights'];
        $expiration_date = $row['expiration_date'];

        // If the user does not have edit rights and does not have infinite private rights already,
        // then continue to give user private access or extend it.
        if (
            ($rights != 2)
            && 
            (
                ($rights != 1)
                || ($expiration_date != '0000-00-00')
            )
        ) {
            // Delete existing access control record if one exists, so we can add a new one.
            db(
                "DELETE FROM aclfolder
                WHERE
                    (aclfolder_user = '" . $user_id . "')
                    AND (aclfolder_folder = '$private_folder_id')");

            $new_expiration_date = '';

            // If the private access is limited in length, then prepare new expiration date.
            if ($private_days) {
                // The expiration date is the number of calendar days from today.
                $calculated_expiration_date = pg_cf_private_expiry_date(date('Y-m-d'), $private_days);

                // If the calculated expiration is greater than the previous expiration date,
                // then use the calculated expiration date.
                if ($calculated_expiration_date > $expiration_date) {
                    $new_expiration_date = $calculated_expiration_date;

                // Otherwise just use the old expiration date (we don't want to reduce the expiration date).
                } else {
                    $new_expiration_date = $expiration_date;
                }
            }

            // Add access control record in order to give user private access.
            db(
                "INSERT INTO aclfolder (
                    aclfolder_user,
                    aclfolder_folder,
                    aclfolder_rights,
                    expiration_date)
                VALUES (
                    '" . $user_id . "',
                    '$private_folder_id',
                    '1',
                    '$new_expiration_date')");
        }

        // If a start page is set, then set start page for user.
        if ($private_start_page_id) {
            db("UPDATE user SET user_home = '$private_start_page_id' WHERE user_id = '" . $user_id . "'");
        }
    }
    
    // Remember in session that visitor submitted this form, so we know that
    // this visitor is allowed to view the confirmation for this form on
    // custom form confirmation and form item view pages.
    $_SESSION['software']['submitted_form_reference_codes'][] = $reference_code;

    // A record entered on the site by someone who may edit the form's
    // records (staff): its texts go to the languages that translate on
    // save. A visitor's submission never opens a translation job, so no
    // anonymous post spends the site's engine credit.
    if (isset($user) && is_array($user) && pg_tr_records_editor($user['role'] ?? null, $user['manage_forms'] ?? 0, check_edit_access($folder_id))) {
        pg_tr_records_saved((int) $_POST['page_id'], (int) $user['id']);
    }

    $add_watcher_user = array();

    // If the add watcher feature was used where a watcher can be passed via
    // the query string to the custom form, then get watcher info.
    //
    // The value arrives through a hidden field from the query string, so it is
    // whatever the visitor chose to send. It is honoured only for a signed-in
    // visitor who names themselves, or who may edit the custom form's folder
    // and so could subscribe anybody to its submissions anyway. Without that,
    // an anonymous request could make the site e-mail any registered user a
    // submission with content of the sender's choosing.
    if (USER_LOGGED_IN && ($liveform->field_in_session('add_watcher') == true)) {
        $add_watcher_user = db_item(
            "SELECT
                user_id AS id,
                user_email AS email_address
            FROM user
            WHERE
                (" . pg_email_address_sql('user_username', $liveform->get_field_value('add_watcher')) . ")
                OR (" . pg_email_address_sql('user_email', $liveform->get_field_value('add_watcher')) . ")");
        if (
            (!$add_watcher_user)
            || (($add_watcher_user['id'] != USER_ID) && (check_edit_access($folder_id) == false))
        ) {
            $add_watcher_user = array();
        }
    }

    // The form's e-mails (includes/fn/form_mails.php). A record that owes a
    // fee is unpaid yet: its e-mails go when the payment marks it paid
    // (pg_form_payment_mark_paid()).
    pg_cf_form_mails_send((int) $_POST['page_id'], (int) $form_id, array(
        'submitter_email'                       => $submitter_email,
        'submitter_email_from_email_address'    => $submitter_email_from_email_address,
        'submitter_email_subject'               => $submitter_email_subject,
        'submitter_email_format'                => $submitter_email_format,
        'submitter_email_body'                  => $submitter_email_body,
        'submitter_email_page_id'               => $submitter_email_page_id,
        'administrator_email'                   => $administrator_email,
        'administrator_email_to_email_address'  => $administrator_email_to_email_address,
        'administrator_email_bcc_email_address' => $administrator_email_bcc_email_address,
        'administrator_email_subject'           => $administrator_email_subject,
        'administrator_email_format'            => $administrator_email_format,
        'administrator_email_body'              => $administrator_email_body,
        'administrator_email_page_id'           => $administrator_email_page_id,
        'offer'                                 => $offer,
    ), array(
        'submitter_email_address'       => $submitter_email_address,
        'watcher_email_address'         => (string) ($add_watcher_user['email_address'] ?? ''),
        'administrator_email_addresses' => $administrator_email_addresses,
        'contact_id'                    => (int) $contact_id,
        'key_code'                      => $key_code,
        'fee_owed'                      => ($form_fee !== null),
        'address_held'                  => ($form_address_outcome === 'hold'),
    ));

    // An account opened in kiosk mode is handed over by e-mail alone.
    if (!empty($_SESSION['software']['custom_form_auto_registration'][$form_id]['kiosk'])) {
        $_SESSION['software']['custom_form_auto_registration'][$form_id] = pg_form_account_kiosk_mail($_SESSION['software']['custom_form_auto_registration'][$form_id]);
    }
    
    // If the user is allowed to select to be a watcher
    // and there is a user for this submitted form
    // and the user selected that he/she wants to be a watcher,
    // and the watcher page still exists and is valid for watching,
    // and conditional admins are disabled
    // or the user is not a conditional admin (already notified),
    // then add user as a watcher.
    // There are certain things that we have already checked when
    // deciding whether to output the check box on the custom form page,
    // so we don't have to check for those again, because the check box should
    // not be checked in those cases anyway (e.g. user is the moderator).
    // We have to check about the conditional admin now, because we did not know
    // what data was going to be submitted, and therefore what conditional admins
    // are valid for this submitted form until it was submitted.
    if (
        ($watcher_page_id != 0)
        && ($user_id)
        && ($liveform->get_field_value('watcher') == 1)
        && ($watcher_page = db_item(
            "SELECT
                page_id AS id,
                comments_administrator_email_conditional_administrators
            FROM page
            WHERE
                (page_id = '$watcher_page_id')
                AND (comments = '1')
                AND (comments_watcher_email_page_id != '0')"))
        && (
            (!$watcher_page['comments_administrator_email_conditional_administrators'])
            ||
            (
                !db_value(
                    "SELECT COUNT(*)
                    FROM form_field_options
                    LEFT JOIN form_data ON form_field_options.form_field_id = form_data.form_field_id
                    WHERE
                        (form_field_options.page_id = '" . e($_POST['page_id'] ?? '') . "')
                        AND (form_data.form_id = '$form_id')
                        AND (form_field_options.email_address LIKE '%" . e(escape_like(USER_EMAIL_ADDRESS)) . "%')
                        AND " . pg_cf_option_answer_sql($_POST['page_id'] ?? 0))
            )
        )
    ) {
        db(
            "INSERT INTO watchers (
                user_id,
                page_id,
                item_id,
                item_type)
             VALUES (
                '$user_id',
                '$watcher_page_id',
                '$form_id',
                'submitted_form')");
    }

    // If the add watcher feature has been used, then determine if we should add the watcher.
    // The add watcher feature allows a watcher to be passed in the query string to the custom form.
    if (
        (!empty($add_watcher_user['id']))
        && ($liveform->get_field_value('add_watcher_page_id') != '')
    ) {
        // Get details for form item view page. The page has to be a form item
        // view of the custom form that was just submitted, so that a watcher
        // cannot be added to an unrelated page through this field.
        $add_watcher_page = db_item(
            "SELECT
                page.page_id AS id,
                page.page_folder AS folder_id
            FROM page
            LEFT JOIN form_item_view_pages ON (form_item_view_pages.page_id = page.page_id) AND (form_item_view_pages.collection = 'a')
            WHERE
                (page.page_id = '" . escape($liveform->get_field_value('add_watcher_page_id')) . "')
                AND (page.page_type = 'form item view')
                AND (page.comments = '1')
                AND (page.comments_watcher_email_page_id != '0')
                AND (form_item_view_pages.custom_form_page_id = '" . escape($_POST['page_id'] ?? '') . "')");

        // If a page was found and this visitor has view access to the page,
        // then continue to add watcher.  Checking view access just makes sure that
        // visitor can't add watcher to some other page that they don't have access to.
        if (
            (!empty($add_watcher_page['id']))
            && (check_view_access($add_watcher_page['folder_id'], true) == true)
        ) {
            db(
                "INSERT INTO watchers (
                    user_id,
                    page_id,
                    item_id,
                    item_type)
                 VALUES (
                    '" . $add_watcher_user['id'] . "',
                    '" . $add_watcher_page['id'] . "',
                    '$form_id',
                    'submitted_form')");
        }
    }
    
    // The sender follows the public thread their record opens, and can stop.
    pg_comment_author_follow_sent((int) $_POST['page_id'], (int) $form_id);

    // store send to before we remove form
    $send_to = $liveform->get_field_value('send_to');
    
    $liveform->remove_form();
    
    // if visitor tracking is on, update visitor record with custom form information, if visitor has not already submitted a custom form
    // (a bot, or a post without a page view first, has no visitor record)
    if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
        $query = "UPDATE visitors
                 SET
                    custom_form_submitted = '1',
                    custom_form_name = ?,
                    stop_timestamp = UNIX_TIMESTAMP()
                 WHERE (id = ?) AND (custom_form_submitted = '0')";
        $result = db_q($query, array((string) $form_name, (string) $_SESSION['software']['visitor_id'])) or output_error('Query failed.');
    }

    // A page experiment whose goal is this form counts it for the visitor's
    // variant, outside the visitor tracking switch (includes/fn/experiments.php).
    // A Custom Form widget showing another page's form names the page that
    // drew it, so that page's experiment counts the form too.
    pg_experiment_goal('form', pg_experiment_form_event($_POST['page_id'], $_POST['drawn_page_id'] ?? null));

    // Check if there are auto e-mail campaigns that should be created based on this custom form being submitted.
    // They write to the contact, so not for an address over its limit.
    if ($form_address_outcome === '') {
        create_auto_email_campaigns(array(
            'action' => 'custom_form_submitted',
            'action_item_id' => $_POST['page_id'],
            'contact_id' => $contact_id));
    }

    // Tell whoever is listening, from the same place the site tells itself.
    // Queued rather than sent: the visitor is waiting for a confirmation page
    // and a slow receiver must not hold it up. The values are not in the
    // payload - a form carries whatever the operator drew on it, including the
    // fields people are least willing to see posted to a third party - so the
    // event carries the identifiers and the subscriber reads the submission
    // from /forms/{id}/submissions with the permission that takes.
    require_once(dirname(__FILE__) . '/includes/api/outbound/webhooks.php');

    $form_submitted_event = array(
        'id'             => (int) $form_id,
        'form_id'        => (int) $_POST['page_id'],
        'form_name'      => $form_name,
        'reference_code' => $reference_code,
        'contact_id'     => ((int) $contact_id > 0) ? (int) $contact_id : null,
        // Whoever listens writes nothing to the sender either; a flow's
        // boxes ask ws_flow_address_held_line().
        'address_held'   => ($form_address_outcome !== '')
    );

    pg_announce('form.submitted', $form_submitted_event, array('listeners' => false));

    // The satisfaction surveys that follow this form (pg_announce() tells
    // them elsewhere; this event goes to the queue directly).
    if ($form_address_outcome === '') {
        pg_feedback_heard('form.submitted', $form_submitted_event);
    }

    // A form the shop picked on an ad service's page is a Lead there, sent
    // only with the visitor's consent (includes/fn/ad_conversions.php).
    pg_ad_conversion_lead((int) $_POST['page_id'], $reference_code, $submitter_email_address);
    
    // The fee: the record is saved unpaid, its order written and charged.
    // Returns once the order is completed; a payment page or a refusal (the
    // form's page then shows the payment alone) ends the request.
    if ($form_fee !== null) {
        pg_form_payment_start((int) $_POST['page_id'], (int) $form_id, $reference_code, $form_fee, (int) $contact_id, $submitter_email_address, (int) $user_id, $send_to);
    }

    // A quiz that was not passed: back to the form with a notice.
    if (!$quiz_passed) {
        $quiz_notice = lang(array('string'=>'The quiz was submitted successfully, however you did not pass the quiz. Your score was {var:1}%.','vars'=>$quiz_score));
        $liveform->add_notice($quiz_notice);
        pg_form_sent_once_remember(URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to), $quiz_notice);

        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
        exit();
    }

    // If the confirmation type is page, the visitor is logged in,
    // an alternative confirmation page is enabled,
    // and the user is in the alternative page contact group,
    // then set confirmation page to alternative page.
    if (
        ($confirmation_type == 'page')
        && (USER_LOGGED_IN == true)
        && ($confirmation_alternative_page == 1)
        && ($confirmation_alternative_page_contact_group_id != 0)
        && ($confirmation_alternative_page_id != 0)
        && (db_value("SELECT COUNT(*) FROM contact_groups WHERE id = '$confirmation_alternative_page_contact_group_id'") > 0)
        && (db_value("SELECT COUNT(*) FROM page WHERE page_id = '$confirmation_alternative_page_id'") > 0)
        && (db_value("SELECT COUNT(*) FROM contacts_contact_groups_xref WHERE (contact_id = '" . USER_CONTACT_ID . "') AND (contact_group_id = '$confirmation_alternative_page_contact_group_id')") > 0)
    ) {
        $confirmation_page_id = $confirmation_alternative_page_id;
    }

    // If the confirmation type is message, or the next page was never chosen
    // or no longer exists, then forward visitor to send to with confirmation
    // parameter in query string, so that message can be outputted.
    // So does a form sent in kiosk mode whose next page is only for those who
    // signed in: nobody is.
    if (pg_cf_confirmation_shows_message($confirmation_type, $confirmation_page_id)
        || pg_form_account_page_shut((int) $confirmation_page_id)) {
        $url = build_url(array(
            'url' => $send_to,
            'scheme' => URL_SCHEME,
            'hostname' => HOSTNAME,
            'parameters' => array($_POST['page_id'] . '_confirmation' => 'true')));

        // A form with a fee is recognised by its own check.
        if ($form_fee === null) {
            pg_form_sent_once_remember($url);
        }

        header('Location: ' . $url);

    // Otherwise the confirmation type is page, so forward visitor to page.
    } else {
        // get the confirmation page's page type to see if we need to pass a reference code to it
        $query = "SELECT page_type FROM page WHERE page_id = ?";
        $result = db_q($query, array((string) $confirmation_page_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $page_type = $row['page_type'];
        
        $submitted_form_reference_code = '';
        
        // If the page type is a custom form confirmation or form item view,
        // then pass the submitted form's reference code to the page. A
        // designed page carrying a form item view widget reads it the same
        // way, and shows the answers to the visitor who just sent them.
        if (($page_type == 'custom form confirmation') || ($page_type == 'form item view')
            || (function_exists('pg_sw_page_widget') && pg_sw_page_widget($confirmation_page_id, 'form_item_view'))) {
            $submitted_form_reference_code = '?r=' . urlencode($reference_code);
        }
        
        $url = URL_SCHEME . HOSTNAME . PATH . get_page_name($confirmation_page_id) . $submitted_form_reference_code;

        if ($form_fee === null) {
            pg_form_sent_once_remember($url);
        }

        header('Location: ' . $url);
    }
    //create Submit form notification.
    create_notification(array('action'=>'form_submited', 'type'=>'success','form_id'=>$form_id, 'title'=>$reference_code,'user'=>$username));

    


// else an error does exist
} else {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($liveform->get_field_value('send_to')));
}
?>