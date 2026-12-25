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

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

if (!$_POST) {
    $contact_groups = pg_contact_form_groups($user);

    // After a refused save the form comes back with what was typed.
    $liveform_add_contact = new liveform('add_contact');
    $sent = pg_contact_form_sent_values('add_contact');
    $values = pg_contact_form_redraw_values(array(), $sent);

    print
    pg_page_shell(
        array(
            'title'=> lang('Create Contact'),
            'extra classes'=>'contact pg-measure-edit',
            'icon'=>'contact',
            'heading'=>lang('Create Contact'),
            'heading_description' => lang('Create a new contact, subscriber, unregistered member, or unapproved affiliate, and add them to any of my contact groups.'),
            'cancel' => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php')),
            'breadcrumb' => array(
                array('label' => lang('Contacts'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php')),
                array('label' => lang('Create Contact')),
            ),
        )
    ) . '
<main id="content" class="container-fluid">
                ' . $liveform_add_contact->output_errors() . '
                <form name="form" action="add_contact.php" method="post">
                    ' . get_token_field() . pg_form_saved_once_field() . '
                    <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />
                    ' . pg_contact_form_mark_invalid(pg_contact_form_layout(
                        pg_contact_form_name_card($values, '
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="email_address" class="form-label pg-field-label">' . lang('Email') . '</label>
                                            <input value="' . pg_contact_form_value($values, 'email_address') . '" type="text" name="email_address" autocomplete="off" id="email_address" class="pg-input" maxlength="100" inputmode="email" data-inputmask-alias="email" />
                                        </div>
                                        <div class="col-12 my-3">' . pg_contact_form_new_opt_in_field(pg_contact_form_new_opt_in($sent)) . '
                                        </div>')
                            . pg_contact_form_detail_cards($values, '', pg_contact_form_group_cells($contact_groups, pg_contact_form_sent_group_states($contact_groups, array(), $sent)), null, pg_erp_store_country()),
                        pg_contact_form_picture_card($values),
                        '
                                        <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><span class="bi bi-plus-circle me-3"></span><span class="pg-btn-label">' . lang(array('string'=>'Create') ) . '</span></button>'
                    ), pg_contact_form_error_field('add_contact')) . '
                </form>

</main>' .
        output_footer();

    $liveform_add_contact->remove_form();

} else {

    validate_token_field();
    pg_form_saved_once_open('add_contact');

    $_POST['email_address'] = pg_contact_form_email($_POST['email_address'] ?? '');

    // get all contact groups, so that contact can be added to selected contact groups
    $contact_groups = pg_contact_form_all_groups();

    // A refusal goes back to the form with what was typed; nothing is
    // saved or announced.
    $problem = pg_contact_form_problem($user, $contact_groups, $_POST, 0);

    if ($problem) {
        $send_to_query = pg_contact_form_send_to_query();
        pg_contact_form_refuse('add_contact', $problem, 'add_contact.php' . (($send_to_query !== '') ? '?' . $send_to_query : ''));
    }

    // The code is saved even while the affiliate program is off ('').
    $affiliate_code = (AFFILIATE_PROGRAM == true) ? pg_contact_form_affiliate_code($_POST, 0) : '';

    // Not asked yet, agreed or refused; an address that refused before stays so.
    $opt_in_answer = pg_contact_form_new_opt_in($_POST);
    $address_refused = pg_contact_form_address_refused($_POST['email_address']);

    $columns = array_merge(pg_contact_form_columns($_POST, $user['id']), pg_contact_form_new_opt_in_columns($opt_in_answer, $address_refused)) + pg_contact_form_affiliate_columns($_POST, $affiliate_code);

    db_q(
        "INSERT INTO contacts (" . implode(', ', array_keys($columns)) . ", timestamp)
        VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ", UNIX_TIMESTAMP())",
        array_values($columns)) or output_error('Query failed');

    $contact_id = mysqli_insert_id(db::$con);

    pg_audit_record('create', 'contacts', $contact_id);

    $refusal_kept = pg_contact_form_new_opt_in_keep($contact_id, $_POST['email_address'], $opt_in_answer);

    // A contact that did not exist a moment ago. The panel's own screen is as
    // much a source of new customers as the checkout is, so an integration
    // watching the address book hears about this one too.
    pg_announce_contact_created($contact_id);

    // The other contacts with this address take an answer that was given; the
    // new contact's create line and event are already written.
    pg_contact_form_new_opt_in_pass_on($contact_id, $_POST['email_address'], $opt_in_answer, $address_refused, $refusal_kept);

    pg_contact_form_save_groups($user, $contact_id, $contact_groups, $_POST);

    // An approved affiliate gets a key code for the affiliate group offer,
    // and one that stands closed under the code opens.
    if ((AFFILIATE_PROGRAM == TRUE) && (($_POST['affiliate_approved'] ?? '') == 1)) {
        pg_contact_form_affiliate_key_code($affiliate_code, $user['id']);
        pg_affiliate_codes_switch($affiliate_code, true, $user['id']);
        pg_announce('affiliate.approved', pg_affiliate_approved_event($contact_id, $affiliate_code, $columns['affiliate_name']));
    }

    log_activity(lang(array('string' => '{var:1} ({var:2}) was created', 'vars' => array(lang('contact'), $columns['first_name'] . ' ' . $columns['last_name']))), $_SESSION['sessionusername']);

    (new liveform('add_contact'))->remove_form();

    $liveform_view_contacts = new liveform('view_contacts');
    $liveform_view_contacts->add_notice(lang('The contact has been created.'));

    if ($address_refused && ($opt_in_answer !== '0')) {
        $liveform_view_contacts->add_warning(h(lang('This e-mail address opted out earlier, so the contact stays opted out.')));
    }

    pg_form_saved_once_remember('add_contact', pg_safe_redirect_path($_REQUEST['send_to'] ?? '', PATH . SOFTWARE_DIRECTORY . '/view_contacts.php'), 'view_contacts');
    pg_contact_form_redirect();
}
?>