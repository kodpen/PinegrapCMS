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
validate_forms_access($user);

validate_token_field();

include_once('liveform.class.php');
$liveform = new liveform('view_submitted_forms');

// The submitted forms list sends its selection as the list table driver
// keeps it: the forms picked, or the whole list by its filters less the
// exceptions. It is read back with the list's own query and the user's
// rights (pg_submitted_form_list_selected_ids()).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_contacts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');

// The filters the page was drawn with: a whole-list selection is read by
// them, not by a filter picked in another tab since.
$list_tab_state = pg_list_tab_state('view_submitted_forms', pg_list_tab_posted($_POST['selection'] ?? '', $_POST['list_params'] ?? ''));

if ($list_tab_state !== null) {
    $_SESSION['software']['forms']['view_submitted_forms'] = $list_tab_state;
} elseif (empty($_POST['rows_count'])) {
    $liveform->mark_error('list_tab', lang('The filters of this list are no longer known, so nothing was changed. Check the list and try again.'));
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php');
    exit;
}

$form_ids = pg_submitted_form_list_selected_ids($user, $_POST['selection'] ?? '');

if ($form_ids === false) {
    output_error(lang('Query failed.'));
}

// The question Delete Selected asks, with the rows of Record rows fields
// that go with the selected forms the user may delete, the other forms that
// name one of them, and the contacts the forms made (asked as the button is pressed, data-confirm-ask). Nothing is
// deleted.
if (!empty($_POST['rows_count'])) {
    $rows_form_ids = array();

    foreach ((array) $form_ids as $form_id) {
        $folder = db_item("SELECT forms.page_id, page.page_folder AS folder_id FROM forms LEFT JOIN page ON forms.page_id = page.page_id WHERE forms.id = '" . (int) $form_id . "'");

        if ($folder && (pg_page_edit_access($folder['page_id'], $folder['folder_id']))) {
            $rows_form_ids[] = (int) $form_id;
        }
    }

    $rows_held = pg_coll_rows_held_ids($rows_form_ids, true);

    $question = pg_coll_rows_delete_question(
        lang(array('string'=>'WARNING: Selected {var:1} will be permanently deleted.','vars'=>array(lang('submitted form(s)')))),
        is_array($rows_held) ? count($rows_held) : 0,
        true,
        pg_coll_reference_named_count(array_merge($rows_form_ids, is_array($rows_held) ? $rows_held : array())));

    // Who may delete no contact reads how many stay and gets no switch.
    $rows_contacts = pg_submitted_form_contacts_read($rows_form_ids);
    $may_delete_contacts = (validate_contacts_access($user, true) == true);
    $contacts_part = pg_submitted_form_contacts_question(count($rows_contacts),
        ($rows_contacts && $may_delete_contacts) ? pg_submitted_form_contacts_kept($rows_contacts, $rows_form_ids, $user) : array(),
        $may_delete_contacts);

    // Their unpaid fee orders, and the switch for the e-mails of the cancel.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
    $fee_part = pg_form_fee_delete_question(pg_form_fee_delete_read(array_merge($rows_form_ids, is_array($rows_held) ? $rows_held : array())), true, false);
    $question = trim($question . ' ' . $fee_part['text']);

    // The number of rows, which the list adds to a button's own question.
    $rows_selected = ' ' . lang(array('string' => 'Rows selected: {var:1}', 'vars' => array(pg_format_number(count((array) $form_ids), 0))));

    // More forms than one action takes: the plain question, and the refusal
    // after it says how many may be selected.
    if ($form_ids === null) {
        $rows_selected = '';
    }

    header('Content-Type: application/json; charset=utf-8');
    print json_encode(array(
        'message' => trim($question . ' ' . $contacts_part['stay']) . $rows_selected,
        'check' => ($contacts_part['check'] !== null)
            ? array('label' => $contacts_part['check']['label'], 'message' => trim($question . ' ' . $contacts_part['check']['content']) . $rows_selected)
            : null,
        'checks' => ($fee_part['check'] !== null) ? array(array('name' => 'tell_customer') + $fee_part['check']) : array(),
    ));
    exit;
}

if ($form_ids === null) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
    output_error(lang('Too many forms are selected. Select fewer forms and try again.') . ' ' . h(pg_bulk_result_limit_text()) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// Rows picked that the list no longer holds are counted aloud.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
$bulk_gone_text = pg_bulk_result_gone_text($_POST['selection'] ?? '', $form_ids);

if ($bulk_gone_text !== '') {
    $liveform->add_warning(h($bulk_gone_text));
}

// if at least one form was selected
if ($form_ids) {
    $number_of_forms = 0;
    $deleted_form_ids = array();

    // Hundreds of forms, each with its files, comments and bell rows.
    if (function_exists('set_time_limit')) {
        pg_time_limit(0);
    }

    // The contacts the forms name, read while the forms are there.
    $form_contacts = array();
    $contact_ids_of_forms = array();

    foreach (array_chunk(array_map('intval', $form_ids), 500) as $form_ids_chunk) {
        foreach ((array) db_items("SELECT id, contact_id FROM forms WHERE id IN (" . implode(',', $form_ids_chunk) . ")") as $form_row) {
            $contact_ids_of_forms[(int) $form_row['id']] = (int) $form_row['contact_id'];
        }
    }

    $form_contacts = pg_submitted_form_contacts_read($form_ids);

    // Where the translation store uses their texts, read once for all.
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
    pg_tr_records_ahead($form_ids);

    // loop through all forms that were selected for deletion
    foreach ($form_ids as $form_id) {
        // get folder id so we can validate access to this form
        $query = "SELECT forms.page_id, page.page_folder as folder_id
                 FROM forms
                 LEFT JOIN page ON forms.page_id = page.page_id
                 WHERE forms.id = ?";
        $result = db_q($query, array((string) $form_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        // A form deleted meanwhile (another tab, another user) is passed over
        // and not counted: check_edit_access() of no folder is true for a
        // manager.
        if (!$row) {
            continue;
        }

        // if user has access to edit this form's custom form then user has access to delete form
        if (pg_page_edit_access($row['page_id'], $row['folder_id'])) {
            // The record with its files, signatures, views and comment thread.
            if (pg_submitted_form_delete($form_id, array('mail' => !empty($_POST['tell_customer']))) === false) {
                output_error(lang('Query failed.'));
            }

            $number_of_forms++;
            $deleted_form_ids[(int) $form_id] = true;
        }
    }
    
    // if more than 0 forms were deleted, then log activity
    if ($number_of_forms > 0) {
        log_activity(lang(array('string'=>'{var:1} submitted form(s) were deleted','vars'=>$number_of_forms)), $_SESSION['sessionusername']);
        $liveform->add_notice(lang(array('string'=>'{var:1} form(s) have been deleted.','vars'=>$number_of_forms)) );

        // What became of their fee orders.
        foreach (pg_form_fee_delete_notices(pg_form_fee_delete_results(), true, ($user['role'] < 3) || $user['manage_ecommerce']) as $fee_notice) {
            $liveform->{$fee_notice['warning'] ? 'add_warning' : 'add_notice'}($fee_notice['html']);
        }

        // Only the contacts of forms that did go; one whose other form was
        // left is kept for that form.
        $form_contacts = array_intersect_key($form_contacts, array_flip(array_intersect_key($contact_ids_of_forms, $deleted_form_ids)));

        if ($form_contacts && !empty($_POST['delete_contacts']) && (validate_contacts_access($user, true) == true)) {
            $contacts_done = pg_submitted_form_contacts_delete($form_contacts, $user);

            if ($contacts_done['deleted'] > 0) {
                log_activity(lang(array('string'=>'{var:1} contact(s) were deleted','vars'=>pg_format_number($contacts_done['deleted'], 0))), $_SESSION['sessionusername']);
                $liveform->add_notice(lang(array('string'=>'{var:1} contact(s) were deleted','vars'=>pg_format_number($contacts_done['deleted'], 0))));
            }

            if ($contacts_done['kept']) {
                $liveform->add_notice(h(lang(array('string' => 'Contacts that stay: {var:1}, because of: {var:2}.', 'vars' => array(pg_format_number(count($contacts_done['kept']), 0), pg_submitted_form_contacts_reasons_text($contacts_done['kept']))))));
            }
        } elseif ($form_contacts) {
            $liveform->add_notice(h(pg_submitted_form_contacts_question(count($form_contacts), array(), false)['stay']));
        }
    } else {
        $liveform->mark_error('no_forms_selected_error', lang('No forms were deleted'));
    }
    
// else no forms were selected
} elseif ($bulk_gone_text === '') {
    $liveform->mark_error('no_forms_selected_error', lang('No forms were deleted because none were selected.'));
}

// forward user to view forms screen
header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php');
?>