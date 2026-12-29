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
validate_contacts_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
// The id is the one the handlers act on (the form's on a submit, the URL's
// otherwise), never $_REQUEST's, which a cookie of the same name can feed:
// the contact access check below must look at the contact that is written.
$requested_contact_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_contact_id) ? (int) $requested_contact_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . $id . "'") < 1)) {
    // A saved link to a contact merged into another opens the one that
    // stayed, for whoever may open that one; for anybody else it is a link
    // to a contact that is not there.
    if (!$_POST && ($id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
        $stayed_id = pg_contact_merged_into($id);

        if (($stayed_id > 0) && validate_contact_access($user, $stayed_id)) {
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?' . http_build_query(array('id' => $stayed_id) + $_GET));
            exit;
        }
    }

    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_bookings.php');

// if user does not have access to contact, then output error
if (validate_contact_access($user, $id) == false) {
    log_activity(lang('access denied to edit contact because user does not have access to a contact group that the contact is in'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

// Opening the contact reads its membership's bell rows for the person who
// opened it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
pg_notification_record_opened('membership', $id, $user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');

// The answer to an account that waits for this contact's membership comes
// from a form of its own.
if (isset($_POST['membership_account'])) {
    validate_token_field();

    if (in_array($_POST['membership_account'], array('confirm', 'refuse'), true)) {
        (new liveform('edit_contact'))->add_notice(h(pg_membership_activation_staff($id, $_POST['membership_account'] === 'confirm')));
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?id=' . $id);
    exit();
}

// The "Tax exemption" part writes by itself, so nothing typed in the
// contact's own form is lost.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_card.php');

if (isset($_POST['tax_exemption_action'])) {
    validate_token_field();
    pg_tax_exemption_card_answer($id, $_POST, $user);
}

if (!$_POST) {
    // Notices queued for this screen (an affiliate approval leads here).
    $liveform_edit_contact = new liveform('edit_contact');

    $output_orders_button = '';
    $output_bar_links = '';
    $output_bar_overflow = '';

    // if ecommerce is on, then output orders button to show orders for contact
    if ((ECOMMERCE === true) && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
        $output_bar_links .= '
                    <a class="btn btn-link pg-link-secondary py-0 mb-3 " href="view_orders_for_contact.php?id=' . $id . '"><span class="material-icons me-1" aria-hidden="true">storefront</span>' . lang('View Orders') . '</a>';
    }

    // Everything the site keeps about this contact, and its erasure, for a
    // KVKK / GDPR request (privacy_export.php and privacy_erase.php are open
    // to staff only).
    // They are rare and screen-specific, so they sit in the overflow menu.
    if ($user['role'] < 3) {
        $output_bar_overflow = '<div class="pg-menu-wrap">
            <button type="button" class="btn btn-sm btn-text theme-secondary" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false" title="' . h(lang('More')) . '" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
            <ul class="menu pg-menu-end">
                <li><a class="menu-item pg-link-body-emphasis" href="privacy_export.php?contact_id=' . (int) $id . '"><i class="bi bi-person-down me-3" aria-hidden="true"></i>' . lang('Export personal data') . '</a></li>
                <li><a class="menu-item pg-link-body-emphasis" href="privacy_erase.php?contact_id=' . (int) $id . '"><i class="bi bi-person-x me-3" aria-hidden="true"></i>' . lang('Erase personal data') . '</a></li>
            </ul>
        </div>';
    }

    $query =
        "SELECT
            contacts.id,
            contacts.image,
            contacts.file_id,
            contacts.salutation,
            contacts.first_name,
            contacts.last_name,
            contacts.suffix,
            contacts.nickname,
            contacts.company,
            contacts.title,
            contacts.department,
            contacts.office_location,
            contacts.business_address_1,
            contacts.business_address_2,
            contacts.business_city,
            contacts.business_state,
            contacts.business_country,
            contacts.business_zip_code,
            contacts.business_phone,
            contacts.business_fax,
            contacts.home_address_1,
            contacts.home_address_2,
            contacts.home_city,
            contacts.home_state,
            contacts.home_country,
            contacts.home_zip_code,
            contacts.home_phone,
            contacts.home_fax,
            contacts.mobile_phone,
            contacts.email_address,
            contacts.website,
            contacts.lead_source,
            contacts.opt_in,
            " . (pg_contact_unasked_ready() ? 'contacts.opt_in_unasked,' : '') . "
            contacts.description,
            contacts.member_id,
            contacts.expiration_date,
            contacts.affiliate_approved,
            contacts.affiliate_name,
            contacts.affiliate_code,
            contacts.affiliate_commission_rate,
            contacts.tax_number,
            contacts.tax_office,
            contacts.parasut_contact_id
        FROM contacts
        WHERE contacts.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);

    // Where the contact was talked about in the workspace, its customer
    // channels and the tasks about it.
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $workspace_label = is_array($row) ? pg_contact_heading_name($row) : '';
        $output_bar_links .= ws_record_button($user, 'contact', $id, $workspace_label, 'btn btn-link pg-link-secondary py-0 mb-3');
    }

    $output_orders_button = pg_screen_toolbar(array(
        'secondary' => $output_bar_links,
        'overflow'  => $output_bar_overflow,
    )) . pg_membership_activation_card($id);

    // Whose bookings they are is asked of the stored address, name and
    // numbers, not of a refused save's.
    $stored_row = $row;

    // The browser title names the stored contact.
    $page_title = pg_contact_form_edit_title($row);

    // After a refused save of this contact the form comes back with what
    // was typed (pg_contact_form_redraw_values()), the picture included.
    $sent = pg_contact_form_sent_values('edit_contact');

    if (pg_contact_form_posted($sent, 'id') !== (string) $id) {
        $sent = array();
    }

    $stored_opt_in = $row['opt_in'];
    $contact_unasked = ((int) ($row['opt_in_unasked'] ?? 0) === 1);

    // Told beside the Approved switch before a contact is approved.
    if ((AFFILIATE_PROGRAM == true) && ($row['affiliate_approved'] != 1)) {
        $row['affiliate_commission_count'] = pg_affiliate_commission_count($row['affiliate_code']);
    }

    if ($sent) {
        // The form shows a refused date as typed, not the stored one.
        $row = pg_contact_form_redraw_values($row, $sent);
    }

    // The picture card reads the photo itself (pg_contact_form_photo()); a
    // contact without one, or whose file was deleted in the File Manager,
    // shows its letters in the card's empty tile.
    $avatar = pg_avatar_markup_for($row['first_name'] ?? '', $row['last_name'] ?? '', $row['company'] ?? '', $id, 'avatar-xl');
    $parasut_contact_id = h($row['parasut_contact_id'] ?? '');

    // The contact's user by name, a link only when its screen would open, and
    // the ledger account behind the contact.
    $person_records = pg_person_records('contact', $id, array('direct_names' => true) + pg_person_viewer($user));

    // Without a user, a manager and above may create one for this contact.
    $output_create_user_button = '';
    if (USER_ROLE < 3) {
        $output_create_user_button = ' <a class="alert-link" href="' . h(PATH . SOFTWARE_DIRECTORY . '/add_user.php?contact_id=' . $id) . '">' . h(lang('Create a user for this contact')) . '</a>';
    }

    $output_connected_card = pg_person_records_card_html($person_records, array(
        'class'        => 'mb-7',
        'open_account' => pg_person_may_open_account($user),
        'missing'      => '<div class="alert theme-primary mb-0">
                <p class="mb-0">' . h(lang('This contact has no user connected to it.')) . $output_create_user_button . '</p>
            </div>',
    ));

    // The form shows the expiration date in the site's date format, a
    // lifetime membership blank; after a refused save, as it was typed.
    if (!$sent) {
        if ($row['expiration_date'] == '0000-00-00') {
            $row['expiration_date'] = '';
        }

        // A stored date that is none (2027-00-10) is shown as it is stored, so
        // it posts back unchanged.
        if (pg_date_input_iso($row['expiration_date']) !== '') {
            $row['expiration_date'] = prepare_form_data_for_output($row['expiration_date'], 'date');
        }
    }

    $contact_groups = pg_contact_form_groups($user);
    $stored_group_states = pg_contact_form_group_states($id, $contact_groups);

    // Read once for the cards that ask whose accounts the contact has.
    $contact_accounts = pg_lead_journey_contact_accounts($id);

    // The Parasut contact id: shown read-only-ish once the first invoice set
    // it, else a note; posted back unchanged either way.
    $output_parasut = (ENABLE_PARASUT ? ($parasut_contact_id ? '
                                        <div class="col-12 pg-field-span-4 my-3">
                                            <label for="parasut_contact_id" class="form-label pg-field-label">' . lang('Parasut Contact ID') . '</label>
                                            <span class="pg-input pg-input-sm">
                                                <input value="' . $parasut_contact_id . '" type="text" name="parasut_contact_id" id="parasut_contact_id" aria-describedby="parasut_contact_id_hint" class="font-monospace" />
                                                <span class="pg-input-end" aria-hidden="true"><i class="bi bi-link-45deg"></i></span>
                                            </span>
                                            <div class="pg-field-help" id="parasut_contact_id_hint">' . lang('Set automatically when the first invoice is created.') . '</div>
                                        </div>' : '
                                        <div class="col-12 md:col-4 my-3">
                                            <input type="hidden" name="parasut_contact_id" value="" />
                                            <div class="pg-field-help"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . lang('Parasut Contact ID will be set automatically when the first invoice is created.') . '</div>
                                        </div>') : '<input type="hidden" name="parasut_contact_id" value="' . $parasut_contact_id . '" />');

    $email_address = h($row['email_address']);

    // Return in a field presses the form's first submit button. While the
    // address is suppressed the subscriber card holds Allow again, printed
    // before the save bar, so the form opens with a hidden nameless submit:
    // it reaches the save branch (the final else, which reads no button
    // name), as on Edit User.
    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('contact', $id);

    print
    pg_page_shell(
        array(
            'title'=> $page_title,
            'extra classes'=>'contact pg-measure-edit',
            'icon'=>'contact', 
            'heading'=>lang('Edit Contact'),
            'heading_description' => lang('View or update this contact\'s information, subscriber status, member status, affiliate status, or contact groups.'),
            'cancel' => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php')),
        
            'breadcrumb' => array(array('label' => lang('Contacts'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php')), array('label' => lang('Edit Contact'))),
        )
    ) . '
<main id="content" class="container-fluid">
                ' . $output_orders_button . '
                ' . $liveform_edit_contact->output_errors() . '
                ' . $liveform_edit_contact->get_warnings() . '
                ' . $liveform_edit_contact->output_notices() . '
                <form name="form" action="edit_contact.php" method="post"' . pg_record_form_attributes('contact', $id, (bool) $sent) . '>
                    ' . get_token_field() . '
                    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
                    <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />
                    ' . pg_contact_form_mark_invalid(pg_contact_form_layout(
                        pg_contact_form_name_card($row, '
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="email_address" class="form-label pg-field-label">' . lang('Email') . '</label>
                                            <span class="pg-input">
                                                <input value="' . $email_address . '" type="text" name="email_address" id="email_address" autocomplete="off" maxlength="100" inputmode="email"' . pg_contact_form_email_mask($row['email_address'] ?? '') . ' />
                                                ' . (($email_address !== '') ? '<a class="pg-icon-button pg-icon-button-sm" href="mailto:' . $email_address . '" aria-label="' . h(lang('Send Email')) . '"><span class="bi bi-envelope" aria-hidden="true"></span></a>' : '') . '
                                            </span>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" id="opt_in" name="opt_in" value="1"' . ($contact_unasked ? ' aria-describedby="opt_in_hint"' : '') . ($row['opt_in'] ? ' checked="checked"' : '') . '>
                                                <label class="pg-text-2" for="opt_in">' . lang('Opt-In Status') . '</label>
                                            </div>' . ($contact_unasked ? '
                                            <div class="pg-field-help" id="opt_in_hint">' . h(lang('This person has not been asked yet.')) . '</div>' : '') . '
                                        </div>' . pg_mail_bounce_contact_badge(pg_mail_bounce_row($row['email_address'])))
                            . pg_contact_form_detail_cards($row, $output_parasut, pg_contact_form_group_cells($contact_groups, pg_contact_form_sent_group_states($contact_groups, $stored_group_states, $sent)), null, pg_erp_store_country(), pg_tax_exemption_card($id))
                            . pg_lead_journey_contact_card($id, $user, $contact_accounts)
                            . pg_customer_rhythm_contact_card($id, (string) $row['email_address'], $user)
                            . pg_contact_bookings_card($id, $stored_row, $user, $contact_accounts['user_ids'])
                            . pg_feedback_contact_card($id, $row),
                        pg_contact_form_picture_card($row, $avatar) . pg_lead_score_contact_card($id, $contact_accounts) . $output_connected_card,
                        '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" class="btn my-1 btn-solid theme-danger" data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('contact')))) . '"><span class="material-icons me-3" aria-hidden="true">delete</span><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button>
                                        <button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3" aria-hidden="true">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>'
                    ), ($sent ? pg_contact_form_error_field('edit_contact') : '')) . '
                    <input type="hidden" name="id" value="' . $id . '">
                    ' . pg_contact_form_was_fields($stored_opt_in, $contact_groups, $stored_group_states, $sent) . '
                    ' . pg_form_opened_field($sent ? pg_contact_form_posted($sent, 'opened_values') : pg_form_opened_text($stored_row, pg_contact_form_opened_kinds())) . '
                </form>
                ' . pg_tax_exemption_card_dialog($id) . '

</main>' .
        output_footer();

    $liveform_edit_contact->remove_form();

} else {
    validate_token_field();

    // "Allow again" on the suppressed badge posts the whole card: the block
    // on the stored address is lifted, what was typed is saved as Save does,
    // and the card opens again.
    $allow_again = (($_POST['submit_allow_again'] ?? '') == '1');

    // if contact was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // A contact a user account or an ERP account holds stays, as the
        // holder would point at nothing, and so does one whose order waits
        // for its invoice.
        $refusals = pg_contact_delete_refusals(array($id));

        if (isset($refusals[$id])) {
            output_error(h(pg_contact_delete_refusal_text($refusals[$id], pg_contact_orders_may_name($user))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.', 409);
        }

        $audit_before = pg_audit_fetch('contacts', $id);

        // delete contact
        $query =
            "DELETE FROM contacts
            WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');

        pg_audit_record('delete', 'contacts', $id, $audit_before);
        pg_contact_left_behind(array((int) $id => $audit_before));
        
        // delete contact references in contacts_contact_groups_xref
        $query = "DELETE FROM contacts_contact_groups_xref WHERE contact_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        
        // delete contact references in opt_in
        $query = "DELETE FROM opt_in WHERE contact_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');

        pg_tax_exemptions_contact_deleted(array($id));

        log_activity(lang(array('string' => 'contact ({var:1} {var:2}) was deleted', 'vars' => array(pg_contact_form_posted($_POST, 'first_name'), pg_contact_form_posted($_POST, 'last_name')))), $_SESSION['sessionusername']);
        
        $liveform_view_contacts = new liveform('view_contacts');
        $liveform_view_contacts->add_notice(lang('The contact has been deleted.'));
        
    // else contact was not selected for delete
    } else {
        $contact_id = (string) $id;

        $_POST['email_address'] = pg_contact_form_email($_POST['email_address'] ?? '');

        // A box nobody changed here stands for what is stored now, in the
        // checks and in everything the save sets off.
        $stored_row = (array) db_item("SELECT * FROM contacts WHERE id = '" . (int) $id . "'");
        $untouched = pg_contact_form_untouched($_POST, AFFILIATE_PROGRAM == true);
        $_POST = pg_contact_form_keep_unchanged($_POST, $stored_row, AFFILIATE_PROGRAM == true);

        // A refusal goes back to the form with what was typed.
        $problem = pg_contact_form_problem($user, pg_contact_form_all_groups(), $_POST, $id, $untouched);

        if ($problem) {
            $send_to_query = pg_contact_form_send_to_query();
            pg_contact_form_refuse('edit_contact', $problem, 'edit_contact.php?id=' . $id . (($send_to_query !== '') ? '&' . $send_to_query : ''));
        }

        $result = db_q("SELECT email_address, opt_in, member_id, expiration_date FROM contacts WHERE id = ?", array($contact_id)) or output_error('Query failed.');
        $stored_contact = mysqli_fetch_assoc($result);

        // A switch nobody moved here keeps what is stored now: the person may
        // have unsubscribed while the screen was open.
        $opt_in_moved = pg_contact_form_opt_in_moved($_POST);
        $_POST = pg_contact_form_keep_unmoved(
            $_POST,
            $stored_contact['opt_in'] ?? 0,
            pg_contact_form_group_states($id, pg_contact_form_all_groups()));

        if ($allow_again) {
            pg_mail_bounce_allow_contact($id);
        }

        $columns = pg_contact_form_columns($_POST, $user['id']);
        $columns['parasut_contact_id'] = trim(pg_contact_form_posted($_POST, 'parasut_contact_id'));

        if (AFFILIATE_PROGRAM == true) {
            // determine if affiliate was approved already (we will use this later)
            $result = db_q("SELECT affiliate_approved, affiliate_code FROM contacts WHERE id = ?", array($contact_id)) or output_error('Query failed');
            $row = mysqli_fetch_assoc($result);
            $original_affiliate = (array) $row;
            $original_affiliate_approved = $row['affiliate_approved'];

            // A code left alone is not asked again whether another contact has it.
            $affiliate_code = pg_contact_form_affiliate_code_kept($_POST, $untouched)
                ? pg_contact_form_affiliate_code($_POST, $contact_id, function () { return false; })
                : pg_contact_form_affiliate_code($_POST, $contact_id);

            $columns += pg_contact_form_affiliate_columns($_POST, $affiliate_code);
        }

        $kept_columns = pg_contact_form_kept_columns($columns, $stored_row, $untouched);
        $columns = $kept_columns + $columns;

        $audit_before = pg_audit_fetch('contacts', (int) $contact_id);

        // Nobody answered the opt-in here, so its status is not written.
        if (!$opt_in_moved) {
            unset($columns['opt_in']);
        } elseif (pg_contact_unasked_ready()) {
            $columns['opt_in_unasked'] = '0';
        }

        $written = array_diff_key($columns, $kept_columns);
        $assignments = array();

        foreach (array_keys($written) as $column) {
            $assignments[] = $column . ' = ?';
        }

        db_q(
            "UPDATE contacts
            SET " . implode(', ', $assignments) . ", timestamp = UNIX_TIMESTAMP()
            WHERE id = ?",
            array_merge(array_values($written), array($contact_id))) or output_error('Query failed');

        // The other contacts with this address take a switch moved here; this
        // contact's own line is written below. With the switch left alone they
        // keep theirs, but a contact given another address answers nothing for
        // that address: an opt-out on either side holds.
        if ($opt_in_moved) {
            pg_contact_form_sync_opt_in((int) $contact_id, $_POST['email_address'], $columns['opt_in']);
        } elseif (pg_email_given($stored_contact['email_address'] ?? '', $_POST['email_address'])) {
            pg_email_keep_opt_out((int) $contact_id, $_POST['email_address']);
        }

        pg_audit_record('update', 'contacts', (int) $contact_id, $audit_before);
        pg_contact_left_behind(array((int) $contact_id => $audit_before));

        // The account's carts and coming bookings take the new details.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
        pg_contact_details_moved((int) $contact_id, $audit_before);

        pg_email_move_waiting_mail($stored_contact['email_address'] ?? '', $_POST['email_address']);

        pg_contact_form_save_groups($user, $contact_id, pg_contact_form_all_groups(), $_POST);

        // A later end date on an ended membership brings the contact back into
        // the membership group; the group is named with the saved notice.
        $membership_group = pg_membership_restart_join($contact_id, (array) $stored_contact, $columns);
        $membership_notice = ($membership_group !== '')
            ? h(lang(array('string' => 'The membership runs again, so the contact is back in the contact group {var:1}.', 'vars' => array($membership_group))))
            : '';

        // An affiliate approved just now gets a key code for the affiliate
        // group offer, as one whose code changed does: the link with the new
        // code gave no offer.
        if ((AFFILIATE_PROGRAM == TRUE) && pg_contact_form_affiliate_key_code_due($_POST, $original_affiliate, $affiliate_code)) {
            pg_contact_form_affiliate_key_code($affiliate_code, $user['id']);
        }

        // The affiliate's key codes close and open with the switch. Going
        // off, the code the contact had counts: the box may name another.
        $affiliate_moved = (AFFILIATE_PROGRAM == TRUE) ? pg_affiliate_switch_moved($original_affiliate_approved, $columns['affiliate_approved']) : '';

        if ($affiliate_moved === 'on') {
            pg_affiliate_codes_switch($affiliate_code, true, $user['id']);
        } elseif ($affiliate_moved === 'off') {
            pg_affiliate_codes_switch((string) $original_affiliate['affiliate_code'], false, $user['id']);
        }

        // The approval is announced as the approval link's
        // screen announces it (no welcome e-mail from here, as before).
        if ((AFFILIATE_PROGRAM == TRUE) && (($_POST['affiliate_approved'] ?? '') == 1) && ($original_affiliate_approved == 0)) {
            pg_announce('affiliate.approved', pg_affiliate_approved_event($contact_id, $affiliate_code, (string) ($columns['affiliate_name'] ?? '')));
        }

        log_activity(lang(array('string' => 'contact ({var:1} {var:2}) was modified', 'vars' => array($columns['first_name'], $columns['last_name']))), $_SESSION['sessionusername']);
          
        // The save ends on the contacts list when there is no send to (the
        // form always posts the hidden field, empty when the screen was
        // opened without one) or the send to is that list: announce it there.
        $send_to = (isset($_REQUEST['send_to']) && is_string($_REQUEST['send_to'])) ? $_REQUEST['send_to'] : '';

        if ($allow_again) {
            if ($membership_notice !== '') {
                (new liveform('edit_contact'))->add_notice($membership_notice);
            }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?id=' . $id
                . (($send_to !== '') ? '&send_to=' . urlencode($send_to) : ''));
            exit();
        }

        if (($send_to === '') || (mb_strpos($send_to, 'view_contacts.php') !== false)) {
            $liveform_view_contacts = new liveform('view_contacts');
            $liveform_view_contacts->add_notice(lang('The contact has been saved.') . (($membership_notice !== '') ? ' ' . $membership_notice : ''));
        }
    }

    pg_contact_form_redirect();
}
?>