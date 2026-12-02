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
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_report.php');

// if user does not have access to contact, then output error
if (validate_contact_access($user, $id) == false) {
    log_activity(lang('access denied to edit contact because user does not have access to a contact group that the contact is in'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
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

    // The ledger account behind this contact, for a user the ERP module lets
    // in: its balance and a way to it, or a button to open one filled in from
    // this card. Read from the account side; contacts.erp_account_id is only
    // a mirror.
    if (defined('ERP_ENABLED') && ERP_ENABLED && (($user['role'] < 3) || !empty($user['manage_erp']))) {
        $erp_account = db_item("SELECT id, balance FROM erp_accounts WHERE contact_id = '" . $id . "' ORDER BY id ASC LIMIT 1");

        if (is_array($erp_account)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

            $erp_balance = (int) $erp_account['balance'];
            $erp_side = ($erp_balance > 0) ? lang('owes you') : (($erp_balance < 0) ? lang('you owe') : '');

            $output_bar_links .= '
                    <a class="btn btn-link pg-link-secondary py-0 mb-3 " href="edit_erp_account.php?id=' . (int) $erp_account['id'] . '"><i class="bi bi-journal-text me-1"></i>' . lang('Ledger account') . ': <b class="' . (($erp_balance > 0) ? 'fg-success' : (($erp_balance < 0) ? 'fg-danger' : '')) . '">' . h(erp_money_out(abs($erp_balance))) . '</b>' . (($erp_side !== '') ? ' <span class="fg-secondary">' . h($erp_side) . '</span>' : '') . '</a>';
        } elseif (($user['role'] < 3) || empty($user['manage_erp_readonly'])) {
            // The ERP's read-only right opens no account.
            $output_bar_links .= '
                    <a class="btn btn-link pg-link-secondary py-0 mb-3 " href="add_erp_account.php?contact_id=' . $id . '"><i class="bi bi-journal-plus me-1"></i>' . lang('Open an Account') . '</a>';
        }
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

    // Where the contact was talked about in the workspace, its customer
    // channels and the tasks about it.
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $workspace_contact = db_item("SELECT first_name, last_name, company FROM contacts WHERE id = '" . $id . "'");
        $workspace_label = is_array($workspace_contact)
            ? trim(trim($workspace_contact['first_name'] . ' ' . $workspace_contact['last_name']) ?: (string) $workspace_contact['company'])
            : '';
        $output_bar_links .= ws_record_button($user, 'contact', $id, $workspace_label, 'btn btn-link pg-link-secondary py-0 mb-3');
    }

    $output_orders_button = pg_screen_toolbar(array(
        'secondary' => $output_bar_links,
        'overflow'  => $output_bar_overflow,
    ));

    $query =
        "SELECT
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
            contacts.description,
            contacts.member_id,
            contacts.expiration_date,
            contacts.affiliate_approved,
            contacts.affiliate_name,
            contacts.affiliate_code,
            contacts.affiliate_commission_rate,
            contacts.tax_number,
            contacts.tax_office,
            contacts.parasut_contact_id,
            user.user_id,
            user.user_username AS username,
            user.user_role
        FROM contacts
        LEFT JOIN user ON contacts.id = user.user_contact
        WHERE contacts.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);

    // The browser title names the stored contact.
    $page_title = pg_contact_form_edit_title($row);

    // After a refused save of this contact the form comes back with what
    // was typed (pg_contact_form_redraw_values()), the picture included.
    $sent = pg_contact_form_sent_values('edit_contact');

    if (pg_contact_form_posted($sent, 'id') !== (string) $id) {
        $sent = array();
    }

    if ($sent) {
        // The form shows a refused date as typed, not the stored one.
        $row = pg_contact_form_redraw_values($row, $sent);
    }

    $image = '';
    // A file deleted in the File Manager leaves contacts.file_id behind;
    // without its files row the contact gets the letters, and the stored id
    // stays in the form so a Save changes nothing.
    $picture_name = pg_contact_picture_name($row['file_id']);
    $kept_file_id = '';

    if ($picture_name !== '') {
        $image = '
        <div class="item col">
            <div class="card bg-transparent border-0 shadow-none cursor-pointer image">
                <div class="card-header d-flex justify-content-end p-1 border-0 bg-transparent"><button type="button" class="btn btn-link pg-link-danger bi bi-x-lg p-0" title="' . h(lang('Remove')) . '" aria-label="' . h(lang('Remove')) . '" onclick=" $(this).closest(\'.item\').remove();"></button></div>
                <div class="card-body overflow-hidden position-relative rounded-4 w-100 p-0" style="aspect-ratio: 5 / 4; background: var(--pg-surface-inset);" title="' . h($picture_name) . '">
                    <input type="hidden" name="file_id" id="file_id" value="' . (int) $row['file_id'] . '"/>
                    <img class="lazy object-fit-contain w-100 h-100" alt="' . h(lang('Picture')) . '" src="' . OUTPUT_PATH . SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="' . h(pg_contact_picture_address($row['file_id'])) . '" />
                </div>
            </div>
        </div>';
    } elseif (((int) $row['file_id'] == 0) && $row['image']) {
        $image = '
        <div class="item col">
            <div class="card bg-transparent border-0 shadow-none cursor-pointer image">
                <div class="card-header d-flex justify-content-end p-1 border-0 bg-transparent"><button type="button" class="btn btn-link pg-link-danger bi bi-x-lg p-0" title="' . h(lang('Remove')) . '" aria-label="' . h(lang('Remove')) . '" onclick=" $(this).closest(\'.item\').remove();"></button></div>
                <div class="card-body overflow-hidden position-relative rounded-4 w-100 p-0" style="aspect-ratio: 5 / 4; background: var(--pg-surface-inset);" title="' . h($row['image']) . '">
                    <input type="hidden" name="image_url" id="image_url" value="' . h($row['image']) . '">
                    <img class="lazy object-fit-contain w-100 h-100" alt="' . h(lang('Picture')) . '" src="' . OUTPUT_PATH . SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="' . h(pg_contact_image_address($row['image'])) . '" />
                </div>
            </div>
        </div>';
    } else {
        if ((int) $row['file_id'] != 0) {
            $kept_file_id = '<input type="hidden" name="file_id" id="file_id" value="' . (int) $row['file_id'] . '"/>';
        }

        $image = '
        <div class="item col">
            <div class="card bg-transparent border-0 shadow-none cursor-pointer image">
                <div class="card-header d-flex justify-content-end p-1 border-0 bg-transparent"><button type="button" class="btn btn-link pg-link-danger bi bi-x-lg p-0 opacity-0" tabindex="-1" aria-hidden="true"></button></div>
                <div class="card-body overflow-hidden position-relative rounded-4 w-100 p-0" style="aspect-ratio: 5 / 4; background: var(--pg-surface-inset);" title="' . h($row['image']) . '">' . $kept_file_id . '
                    <div class="d-flex align-items-center justify-content-center w-100 h-100">' . pg_avatar_markup_for($row['first_name'] ?? '', $row['last_name'] ?? '', $row['company'] ?? '', $id, 'avatar-xl') . '</div>
                </div>
            </div>
        </div>';
    }
    $parasut_contact_id = h($row['parasut_contact_id'] ?? '');
    $user_id = $row['user_id'];
    $username = $row['username'];
    $user_role = $row['user_role'];

    // If this contact has a user connected to it, then output username.
    if ($username != '') {
        // If the editor user is an administrator or the editor user has access to edit this user,
        // then prepare username with link.
        if ((USER_ROLE == 0) || (USER_ROLE < $user_role)) {
            $output_user_info = '
            <div class="col-12 my-3">
                <a class="btn btn-link pg-link-secondary py-0 mb-3  users-color" href="edit_user.php?id=' . $user_id . '"><span class="material-icons me-3" aria-hidden="true">account_circle</span>' . h($username) . '</a>
            </div>';

        // Otherwise the editor user does not have access to edit this user,
        // so prepare username without link.
        } else {
            $output_user_info ='
            <div class="col-12 my-3">
                <span class="py-3 mb-3 users-color"><span class="material-icons me-3" aria-hidden="true">account_circle</span>' . h($username) . '</span>
            </div>';
        }

    // Otherwise this contact does not have a user connected to it, so output different content.
    } else {
        // If the user editing this contact has a manager role or above,
        // then add button to allow user to create a user for this contact.
        $output_create_user_button = '';
        if (USER_ROLE < 3) {
            $output_create_user_button = ' <a class="alert-link" href="' . h(PATH . SOFTWARE_DIRECTORY . '/add_user.php?contact_id=' . $id) . '">' . h(lang('Create a user for this contact')) . '</a>';
        }

        $output_user_info ='
        <div class="col-12 my-3">
            <div class="alert theme-primary">
                <p class="mb-0">' . h(lang('This contact has no user connected to it.')) . $output_create_user_button . '</p>
            </div>
        </div>';
    }

    // The form shows the expiration date in the site's date format, a
    // lifetime membership blank; after a refused save, as it was typed.
    if (!$sent) {
        if ($row['expiration_date'] == '0000-00-00') {
            $row['expiration_date'] = '';
        }

        $row['expiration_date'] = prepare_form_data_for_output($row['expiration_date'], 'date');
    }

    $contact_groups = pg_contact_form_groups($user);

    // The Parasut contact id: shown read-only-ish once the first invoice set
    // it, else a note; posted back unchanged either way.
    $output_parasut = (ENABLE_PARASUT ? ($parasut_contact_id ? '
                                        <div class="col-12 pg-field-span-4 my-3">
                                            <label for="parasut_contact_id" class="form-label fg-secondary small">' . lang('Parasut Contact ID') . '</label>
                                            <div class="input-group">
                                                <input value="' . $parasut_contact_id . '" type="text" name="parasut_contact_id" id="parasut_contact_id" aria-describedby="parasut_contact_id_hint" class="form-control form-control-sm font-monospace fg-secondary" />
                                                <span class="input-group-text small fg-secondary" aria-hidden="true"><i class="bi bi-link-45deg"></i></span>
                                            </div>
                                            <div class="form-text fg-secondary" id="parasut_contact_id_hint">' . lang('Set automatically when the first invoice is created.') . '</div>
                                        </div>' : '
                                        <div class="col-12 md:col-4 my-3">
                                            <input type="hidden" name="parasut_contact_id" value="" />
                                            <div class="form-text fg-secondary"><i class="bi bi-info-circle me-1"></i>' . lang('Parasut Contact ID will be set automatically when the first invoice is created.') . '</div>
                                        </div>') : '<input type="hidden" name="parasut_contact_id" value="' . $parasut_contact_id . '" />');

    $email_address = h($row['email_address']);

    // Return in a field presses the form's first submit button. While the
    // address is suppressed the subscriber card holds Allow again, printed
    // before the save bar, so the form opens with a hidden nameless submit:
    // it reaches the save branch (the final else, which reads no button
    // name), as on Edit User.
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
                ' . $liveform_edit_contact->output_notices() . '
                <form name="form" action="edit_contact.php" method="post">
                    ' . get_token_field() . '
                    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
                    <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />
                    ' . pg_contact_form_mark_invalid(pg_contact_form_layout(
                        pg_contact_form_name_card($row, false) . '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Contact\'s Subscriber Information') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 pg-field-span-6 my-3">
                                            <label for="email_address" class="form-label">' . lang('Email') . '</label>
                                            <div class="input-group">
                                                <input value="' . $email_address . '" type="text" name="email_address" id="email_address" autocomplete="off" class="form-control" maxlength="100" inputmode="email" data-inputmask-alias="email" />
                                                <a class="btn btn-solid theme-primary" href="mailto:' . $email_address . '" aria-label="' . h(lang('Send Email')) . '"><span class="material-icons" aria-hidden="true">email</span></a>
                                            </div>
                                        </div>
                                        <div class="col-12 my-1">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="opt_in" name="opt_in" value="1"' . ($row['opt_in'] ? ' checked="checked"' : '') . '></div>
                                                <label class="" for="opt_in">' . lang('Opt-In Status') . '</label>
                                            </div>
                                        </div>' . pg_mail_bounce_contact_badge(pg_mail_bounce_row($row['email_address'])) . '
                                    </div>
                                </div>
                            </div>
                            ' . pg_contact_form_detail_cards($row, false, $output_parasut, pg_contact_form_group_cells($contact_groups, pg_contact_form_sent_group_states($contact_groups, pg_contact_form_group_states($id, $contact_groups), $sent)))
                            . pg_lead_journey_contact_card($id, $user)
                            . pg_customer_rhythm_contact_card($id, (string) $row['email_address'], $user)
                            . pg_feedback_contact_card($id, $row),
                        pg_contact_form_picture_card(false, $image) . pg_lead_score_contact_card($id) . '
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Connected Account of this Contact') . '
                                    </h2>
                                    <div class="card-body">
                                        <div class="row">
                                            ' . $output_user_info . '
                                        </div>
                                    </div>
                                </div>',
                        '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" class="btn my-1 btn-solid theme-danger" data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('contact')))) . '"><span class="material-icons me-3" aria-hidden="true">delete</span><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button>
                                        <button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3" aria-hidden="true">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>'
                    ), ($sent ? pg_contact_form_error_field('edit_contact') : '')) . '
                    <input type="hidden" name="id" value="' . $id . '">
                </form>

    <script>
        // The photo x removes its item from an inline handler. This listener
        // runs first, in the capture phase, and moves focus to Change Image,
        // so focus does not fall to the page top with the removed button.
        (function () {
            var photos = document.getElementById("software_image_picker_container");
            if (photos) {
                photos.addEventListener("click", function (event) {
                    if (event.target.closest(".item .card-header button[onclick]")) {
                        photos.closest(".card").querySelector(".card-footer button").focus();
                    }
                }, true);
            }
        }());
    </script>
</main>' .
        output_footer();

    $liveform_edit_contact->remove_form();

} else {
    validate_token_field();

    // "Allow again" on the suppressed badge: lift the block on the stored
    // address and come back to the card; the rest of the form is not saved.
    if (($_POST['submit_allow_again'] ?? '') == '1') {
        pg_mail_bounce_allow_contact($id);

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?id=' . $id
            . ((isset($_REQUEST['send_to']) && is_string($_REQUEST['send_to']) && ($_REQUEST['send_to'] !== '')) ? '&send_to=' . urlencode($_REQUEST['send_to']) : ''));
        exit();
    }

    // if contact was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // A contact a user account or an ERP account holds stays: the
        // holder would point at nothing.
        $refusals = pg_contact_delete_refusals(array($id));

        if (isset($refusals[$id])) {
            output_error(h(pg_contact_delete_refusal_text($refusals[$id])) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.', 409);
        }

        $audit_before = pg_audit_fetch('contacts', $id);

        // delete contact
        $query =
            "DELETE FROM contacts
            WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');

        pg_audit_record('delete', 'contacts', $id, $audit_before);
        
        // delete contact references in contacts_contact_groups_xref
        $query = "DELETE FROM contacts_contact_groups_xref WHERE contact_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        
        // delete contact references in opt_in
        $query = "DELETE FROM opt_in WHERE contact_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');

        log_activity(lang(array('string' => 'contact ({var:1} {var:2}) was deleted', 'vars' => array(pg_contact_form_posted($_POST, 'first_name'), pg_contact_form_posted($_POST, 'last_name')))), $_SESSION['sessionusername']);
        
        $liveform_view_contacts = new liveform('view_contacts');
        $liveform_view_contacts->add_notice(lang('The contact has been deleted.'));
        
    // else contact was not selected for delete
    } else {
        $contact_id = (string) $id;

        $_POST['email_address'] = pg_contact_form_email($_POST['email_address'] ?? '');

        // A refusal goes back to the form with what was typed.
        $problem = pg_contact_form_problem($user, pg_contact_form_all_groups(), $_POST, $id);

        if ($problem) {
            $send_to_query = pg_contact_form_send_to_query();
            pg_contact_form_refuse('edit_contact', $problem, 'edit_contact.php?id=' . $id . (($send_to_query !== '') ? '&' . $send_to_query : ''));
        }

        $columns = pg_contact_form_columns($_POST, $user['id']);
        $columns['parasut_contact_id'] = trim(pg_contact_form_posted($_POST, 'parasut_contact_id'));

        if (AFFILIATE_PROGRAM == true) {
            // determine if affiliate was approved already (we will use this later)
            $result = db_q("SELECT affiliate_approved FROM contacts WHERE id = ?", array($contact_id)) or output_error('Query failed');
            $row = mysqli_fetch_assoc($result);
            $original_affiliate_approved = $row['affiliate_approved'];

            $affiliate_code = pg_contact_form_affiliate_code($_POST, $contact_id);

            $columns += pg_contact_form_affiliate_columns($_POST, $affiliate_code);
        }

        $audit_before = pg_audit_fetch('contacts', (int) $contact_id);

        $assignments = array();

        foreach (array_keys($columns) as $column) {
            $assignments[] = $column . ' = ?';
        }

        db_q(
            "UPDATE contacts
            SET " . implode(', ', $assignments) . ", timestamp = UNIX_TIMESTAMP()
            WHERE id = ?",
            array_merge(array_values($columns), array($contact_id))) or output_error('Query failed');

        // The other contacts with this address take its opt-in status; this
        // contact's own line is written below.
        pg_contact_form_sync_opt_in((int) $contact_id, $_POST['email_address'], $columns['opt_in']);

        pg_audit_record('update', 'contacts', (int) $contact_id, $audit_before);

        pg_contact_form_save_groups($user, $contact_id, pg_contact_form_all_groups(), $_POST);

        // An affiliate approved just now gets a key code for the affiliate
        // group offer, and the approval is announced as the approval link's
        // screen announces it (no welcome e-mail from here, as before).
        if ((AFFILIATE_PROGRAM == TRUE) && (($_POST['affiliate_approved'] ?? '') == 1) && ($original_affiliate_approved == 0)) {
            pg_contact_form_affiliate_key_code($affiliate_code, $user['id']);
            pg_announce('affiliate.approved', pg_affiliate_approved_event($contact_id, $affiliate_code, (string) ($columns['affiliate_name'] ?? '')));
        }

        log_activity(lang(array('string' => 'contact ({var:1} {var:2}) was modified', 'vars' => array($columns['first_name'], $columns['last_name']))), $_SESSION['sessionusername']);
          
        // The save ends on the contacts list when there is no send to (the
        // form always posts the hidden field, empty when the screen was
        // opened without one) or the send to is that list: announce it there.
        $send_to = (isset($_REQUEST['send_to']) && is_string($_REQUEST['send_to'])) ? $_REQUEST['send_to'] : '';

        if (($send_to === '') || (mb_strpos($send_to, 'view_contacts.php') !== false)) {
            $liveform_view_contacts = new liveform('view_contacts');
            $liveform_view_contacts->add_notice(lang('The contact has been saved.'));
        }
    }

    pg_contact_form_redirect();
}
?>