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

// Creates a new submitted form from the back-end.
//
// This screen has two phases, which are driven by the page_id of the custom form:
//
//   add_submitted_form.php               -> phase 1, pick the custom form
//   add_submitted_form.php?page_id=42    -> phase 2, fill in that custom form's fields
//
// The fields, their type checks and the stored values are shared with
// edit_submitted_form.php (includes/forms/submitted_form_form.php); the
// database inserts are modeled on import_submitted_forms.php and custom_form.php.

include('init.php');
$user = validate_user();
validate_forms_access($user);

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_submission_fee.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');

// The custom form's page is one value; one sent as an array (page_id[]=x)
// counts as not given: it ended in an error page.
pg_request_single_values(array('page_id'));

// Get the custom form's page id from the post (saving) or the query string (screen).
$page_id = '';

if (isset($_POST['page_id']) == true) {
    $page_id = trim($_POST['page_id']);
} elseif (isset($_GET['page_id']) == true) {
    $page_id = trim($_GET['page_id']);
}

$folder_id = '';
$form_name = '';

// If a custom form was chosen, then make sure it exists and that the user has access to it.
if ($page_id != '') {
    $custom_form = db_item(
        "SELECT
            page.page_id,
            page.page_name,
            page.page_folder as folder_id,
            custom_form_pages.form_name
        FROM page
        LEFT JOIN custom_form_pages ON page.page_id = custom_form_pages.page_id
        WHERE
            (page.page_id = '" . escape($page_id) . "')
            AND " . pg_form_page_sql('page'));

    // If a custom form could not be found for that page id, then output an error.
    if (!$custom_form) {
        log_activity(lang('access denied to add a submitted form because the custom form could not be found'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $folder_id = $custom_form['folder_id'];

    // If the user does not have access to modify the folder that the custom form is in,
    // then output an error.  We validate this here, in addition to when we build the pick
    // list, because the custom form can also be passed in the query string or the post.
    if (!pg_page_edit_access($page_id, $folder_id)) {
        log_activity(lang('access denied to add a submitted form because user does not have access to modify folder that custom form is in'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // A form whose page is in the Recycle Bin takes no new submissions: the
    // pick list leaves it out, and one asked for by its page_id goes back
    // to the pick list with the reason.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
    $binned_refusal = pg_submitted_form_add_refusal($folder_id, pg_recycle_bin_folder_ids());

    if ($binned_refusal !== '') {
        $picker_liveform = new liveform('add_submitted_form', '');
        $picker_liveform->mark_error('page_id', h($binned_refusal));
        go(PATH . SOFTWARE_DIRECTORY . '/add_submitted_form.php');
    }

    if ($custom_form['form_name']) {
        $form_name = $custom_form['form_name'];
    } else {
        $form_name = $custom_form['page_name'];
    }
}

// The live form is indexed by the custom form's page id, because a submitted form id
// does not exist yet, and because we do not want values that were entered for one
// custom form to bleed into another custom form.
$liveform = new liveform('add_submitted_form', $page_id);

// An attachment over post_max_size makes PHP throw the whole request away.
// The custom form rides in the form's address, so the screen comes back to
// it and says what happened instead of drawing the pick list.
if (pg_post_body_discarded()) {
    $liveform->mark_error('', h(pg_submitted_form_discarded_message()));
    go(PATH . SOFTWARE_DIRECTORY . '/add_submitted_form.php' . (($page_id != '') ? '?page_id=' . urlencode($page_id) : ''));
}

$pretty_urls = false;

if ($page_id != '') {
    $pretty_urls = check_if_pretty_urls_are_enabled($page_id);
}

// The user got this far, so validate_forms_access() has already confirmed that the user
// is a manager or above, or has access to manage forms, and check_edit_access() has
// confirmed access to the custom form's folder.  This mirrors the office use only gate in
// edit_submitted_form.php, and is used in both the render loop and the save loop, so that
// the exact same set of fields is displayed and saved.
$office_use_only_access = (
    ($user['role'] < 3)
    || (($page_id != '') && pg_page_edit_access($page_id, $folder_id) && ($user['manage_forms'] == TRUE))
);

if (!$_POST) {

    // If a custom form has not been chosen yet, then output the custom form pick list.
    if ($page_id == '') {

        // If the user submitted the pick list without choosing a custom form, then prepare an error.
        if (isset($_GET['page_id']) == true) {
            $liveform->mark_error('page_id', lang('Custom Form is required.'));
        }

        // get custom forms for pick list
        $custom_form_options = array();
        $custom_form_options['-' . lang('Select') . '-'] = '';

        // The Forms screen's filter list without the forms whose page is in
        // the Recycle Bin: a repeated form name carries its page name, so
        // every form has its own option (the labels are the option keys).
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

        $custom_form_options += pg_submitted_form_list_options(pg_submitted_form_live_forms(pg_submitted_form_list_custom_forms()));

        // With no form to add to, the card says so ("New form" by right)
        // and there is nothing to continue with.
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
        $may_design = pg_designer_is_full($user);
        $has_forms = (count($custom_form_options) > 1);

        print
        pg_page_shell(
            array(
                'title'=> lang('Add a submission'),
                'extra classes'=>'form pg-measure-edit',
                'icon'=>'form',
                'heading'=>lang('Add a submission'),
                'heading_description' => lang('Manually create a submitted form for any existing custom form.'),
                'cancel'=>array('enable'=>'true','url'=>'view_submitted_forms.php'),

                'breadcrumb' => array(array('label' => lang('Forms'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_submitted_forms.php'), array('label' => lang('Add a submission'))),
            )
        ) . '
<main id="content" class="container-fluid">
                <div class="row">
                <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                    
                    <form name="form" action="add_submitted_form.php" method="get" class="product_form">
                        <div class="row">
                            <div class="col-12">
                                <div class="card my-7">
                                    <div class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Custom Form') . '
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-12 md:col-6 lg:col-4 my-3">
                                                ' . pg_submitted_form_add_picker($custom_form_options, '<label class="form-label" for="page_id">' . lang('Select the Custom Form') . '</label>
                                                ' . $liveform->output_field(array('type'=>'select', 'name'=>'page_id', 'id'=>'page_id', 'class'=>'form-control', 'options'=>$custom_form_options)), $may_design) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        ' . ($has_forms ? pg_save_bar('
                                    <button type="submit" id="continue_button" name="continue_button" value="Continue" class="btn my-1  btn-solid theme-success " ><span class="material-icons me-3">arrow_forward</span><span class="pg-btn-label" >' . lang(array('string'=>'Continue') ) . '</span></button>') : '') . '
                    </form>
                </div>
            </div>
        
</main>' .
        ((!$has_forms && $may_design) ? pg_designer_target_modal() : '') .
        output_footer();

        $liveform->unmark_errors();
        $liveform->clear_notices();

    // Otherwise a custom form was chosen, so output that custom form's fields.
    } else {

        $form_markup = pg_submitted_form_fields_markup($liveform, $user, $page_id, $office_use_only_access, '', $folder_id);

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
        $customer_fields = pg_submitted_form_fields($page_id);

        // The form's fee, named before the save; the amounts drawn are kept
        // for a move of the shop to another base currency.
        $typed_fee_settings = pg_typed_fee_settings($page_id);

        if ($typed_fee_settings !== null) {
            pg_base_move_form_drawn($page_id);
        }

        echo
        pg_page_shell(
            array(
                'title'=> lang('Add a submission'),
                'extra classes'=>'form pg-measure-edit',
                'icon'=>'form',
                'heading'=>h(pg_add_submitted_form_heading($form_name)),
                'heading_description' => lang('Manually create a submitted form for this custom form. Office use only fields are also visible.'),
                'cancel'=>array('enable'=>'true','url'=>'view_submitted_forms.php'),
                'breadcrumb' => array(
                    array('label' => lang('Forms'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_submitted_forms.php'),
                    array('label' => lang('Add a submission')),
                ),
            )
        ) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'secondary' => array('label' => lang('Select a different custom form'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_submitted_form.php', 'icon' => 'bi-arrow-left-right'),
        'grow'      => '<span class="fw-semibold text-break">' . h($form_name) . '</span>',
    )) . '
                ' . $form_markup['wysiwyg_javascript'] . '
        ' . $liveform->output_errors() . '
        ' . $liveform->get_warnings() . '
        ' . $liveform->output_notices() . '
                    <form' . $form_markup['enctype'] . ' name="form" action="add_submitted_form.php?page_id=' . h(urlencode($page_id)) . '" method="post">
                        ' . get_token_field() . pg_form_saved_once_field() . '
                        <input type="hidden" name="page_id" value="' . h($page_id) . '" />
                        ' . pg_submitted_form_layout(
                            pg_submitted_form_data_card($form_markup['fields']),
                            pg_submitted_form_status_card(lang('Summary'), '
                                        <dl class="pg-kv">'
                                . pg_submitted_form_status_row(lang('Custom Form'), h($form_name))
                                . (($typed_fee_settings !== null) ? pg_submitted_form_status_row(lang('Fee'), pg_typed_fee_text($typed_fee_settings)) : '') . '
                                        </dl>')
                            . pg_submission_customer_card($liveform, $user, $page_id, $customer_fields)
                            . pg_submitted_form_status_card(lang('Notifications'), '
                                        <div class="d-flex align-items-center gap-3">
                                            ' . $liveform->output_field(array('type'=>'checkbox', 'name'=>'send_notifications', 'id'=>'send_notifications', 'value'=>'1', 'class'=>'pg-switch no-bs', 'aria-describedby'=>'send_notifications_help')) . '
                                            <label class="pg-text-2" for="send_notifications">' . lang('Send notification e-mails') . '</label>
                                        </div>
                                        <div id="send_notifications_help" class="pg-field-help">' . (($typed_fee_settings !== null)
                                                ? lang('Off by default. When on, the receipt of the fee is sent now and the flows and webhooks that wait for this form run. The e-mails of the form are sent when the payment is recorded, also when this is off.')
                                                : lang('Off by default. When on, the same e-mails that a visitor submission would send are sent, and the flows and webhooks that wait for this form run.')) . '</div>'),
                            '
                                        <button type="submit" name="save_for_later_button" value="Save for Later" class="btn my-1  btn-solid theme-secondary " data-pg-save-shortcut><span class="material-icons me-3">save_as</span><span class="pg-btn-label" >' . lang(array('string'=>'Save for Later') ) . '</span></button>
                                        <button type="submit" name="complete_button" value="Complete" class="btn my-1  btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save and Complete') ) . '</span></button>'
                        ) . '
                    </form>
        
    ' . pg_ai_write_assets() . '
</main>' . output_footer();

        $liveform->unmark_errors();
        $liveform->clear_notices();
    }

// Otherwise the form was submitted, so create the submitted form.
} else {
    validate_token_field();

    // The box "For the customer" asks for the contacts of the typed address.
    if (isset($_POST['customer_choices'])) {
        $address = $_POST['address'] ?? '';
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(array('html' => (($page_id != '') && is_string($address) && validate_contacts_access($user, true)) ? pg_submission_customer_choices_read($user, $page_id, $address) : ''));
        exit();
    }

    pg_form_saved_once_open('add_submitted_form');

    // If a custom form was not posted, then send the user back to choose one.
    if ($page_id == '') {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/add_submitted_form.php');
        exit();
    }

    $liveform->add_fields_to_session();

    // The button pressed in this request. The session keeps the entry of a
    // button pressed before a validation error, so asking it would count that
    // older button as pressed again.
    $save_for_later_clicked = isset($_POST['save_for_later_button']);
    $complete_clicked = isset($_POST['complete_button']);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $fields = pg_submitted_form_fields($page_id);

    // Required fields are not enforced for the save for later button, so that
    // a partially filled in submitted form can still be stored.
    pg_submitted_form_create_check($liveform, $fields, $page_id, $complete_clicked, $office_use_only_access, $pretty_urls, $_FILES);

    // The customer staff confirmed, null for none.
    $customer = pg_submission_customer_check($liveform, $user, $page_id, $fields);

    // The form's fee, owed once the record is completed.
    $typed_fee = $complete_clicked ? pg_typed_fee_check($liveform, $page_id, $fields) : null;

    // The rows of a collection's rows fields, checked before anything is
    // written (includes/fn/collection_rows.php).
    pg_coll_rows_screen_check($liveform, $page_id, '', $complete_clicked, $office_use_only_access);

    // if an error does not exist
    if ($liveform->check_form_errors() == false) {

        // The save for later button marks the form as incomplete.
        $new_complete = $save_for_later_clicked ? 0 : 1;

        // The user creating the submitted form is stored as the submitter,
        // which is what import_submitted_forms.php does as well. The e-mails
        // of a record that owes a fee wait until its payment is recorded.
        $created = pg_submitted_form_create($liveform, $fields, $page_id, ($new_complete == 1), $user['id'], $office_use_only_access, $pretty_urls, $_FILES, ($typed_fee === null) && ($liveform->get_field_value('send_notifications') == 1), $customer);

        if ($created === false) {
            output_error(lang('Query failed.'));
        }

        $reference_code = $created['reference_code'];

        // The rows of its rows fields, now that the record exists.
        $rows_failed = pg_coll_rows_screen_write($liveform, $page_id, $created['id'], ($new_complete == 1), $user['id'], $office_use_only_access);

        log_activity(lang(array('string'=>'submitted form (form name: {var:1}, reference code: {var:2}) was created','vars'=>array($form_name,$reference_code))), $_SESSION['sessionusername']);

        // Its fee, as an offline payment nobody has recorded yet.
        $fee_failed = ($typed_fee !== null)
            && !pg_typed_fee_write($created['id'], $typed_fee, $user, ($liveform->get_field_value('send_notifications') == 1));

        // Flows and webhooks waiting for the form hear of it when the form's
        // campaign profiles start: with the notifications on.
        pg_submitted_form_typed_announce($page_id, $created['id'], $form_name, $reference_code, ($new_complete == 1), ($liveform->get_field_value('send_notifications') == 1), $created['contact_id']);

        // A record the screen's user (who may edit the form's records)
        // completed: its texts go to the languages that translate on save.
        if ($new_complete == 1) {
            pg_tr_records_saved($page_id, $user['id']);
        }

        // If the save for later button was clicked.
        if ($save_for_later_clicked) {
            $message = lang('The form has been created and saved for later.');

        // Otherwise the complete button was clicked.
        } else {
            $message = lang('The form has been created.');
        }

        $liveform->remove_form();

        $liveform_view_submitted_forms = new liveform('view_submitted_forms');

        // add notice that submitted form has been created
        $liveform_view_submitted_forms->add_notice($message);

        if ($fee_failed) {
            log_activity('The fee order of submitted form ' . $reference_code . ' could not be written.');
            $liveform_view_submitted_forms->add_warning(lang('The submission was saved, but its fee could not be recorded.'));
        }

        foreach ($rows_failed as $rows_message) {
            $liveform_view_submitted_forms->add_warning($rows_message);
        }

        // Send the user back to the submitted forms list.  The custom form is passed along so
        // that the list focuses on it, and the end of the date range is moved to today, because
        // the list is always filtered by a date range that is remembered in the session, and a
        // stale date range would hide the submitted form that was just created.
        $list_url = PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php?custom_form=' . urlencode($page_id) . '&stop_month=' . date('m') . '&stop_day=' . date('d') . '&stop_year=' . date('Y');
        pg_form_saved_once_remember('add_submitted_form', $list_url, 'view_submitted_forms');

        header('Location: ' . URL_SCHEME . HOSTNAME . $list_url);

    // else an error does exist, so forward user back to add submitted form
    } else {
        pg_submitted_form_mark_chosen_files($liveform, $fields, $_FILES);

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/add_submitted_form.php?page_id=' . urlencode($page_id));
    }
}
?>