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

function get_email_preferences($properties = array()) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');

    // No page id when the site has no email preferences page: the screen is
    // then drawn without page properties (get_email_preferences_screen()).
    $page_id = isset($properties['page_id']) ? $properties['page_id'] : 0;

    $form = new liveform('email_preferences');

    // The address and signature from an email preferences link. Only a string can be
    // either; an array (id[]=) is no link at all and must not reach trim() or h().
    $link_id = (isset($_GET['id']) && is_string($_GET['id'])) ? $_GET['id'] : '';
    $link_signature = (isset($_GET['sig']) && is_string($_GET['sig'])) ? $_GET['sig'] : '';

    // if user is logged in, get e-mail information for user
    if (pg_session_signed_in() == true) {
        // get user information to find contact
        $query =
            "SELECT
                user_email,
                user_contact
            FROM user
            WHERE user_id = ?";
        $result = db_q($query, array((string) pg_session_user_id($_SESSION))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $email_address = $row['user_email'];
        $contact_id = $row['user_contact'];

        $address_proven = pg_email_account_proven(pg_session_user_id($_SESSION));

    // else user is not logged in
    } else {
        // If an id was not passed in the query string, then the visitor did not come to this page
        // from an email preferences link in an email campaign, so require that the visitor login or register.
        // A link without the signature (issued before links were signed) takes the same route: the
        // visitor signs in and lands back here on the signed-in path.
        if (!$link_id || !$link_signature) {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php?send_to=' . urlencode(pg_url_without_send_to(get_request_uri()))));
            exit();
        }
        
        $email_address = str_rot13(base64_decode(trim($link_id)));
        
        if (validate_email_address($email_address) == false) {
            output_error(lang('The id for the email address is not valid.'));
        }
        
        // The signature proves the link was issued by this site for this address; without it
        // the id alone would let anyone who can spell an address change that contact's preferences.
        if (pg_email_preferences_signature_valid($email_address, trim($link_signature)) == false) {
            output_error(lang('The email preferences link is not valid.'));
        }
        
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
        $contact_id = pg_email_link_contact($email_address, $link_signature);

        // The link opens the unsubscribe card only. email_preferences.php
        // answers such a link itself, before it draws this screen, so only a
        // page of the site opened at its own address comes here.
        if ($contact_id === 0) {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/email_preferences.php?id=' . urlencode($link_id) . '&sig=' . urlencode($link_signature)));
            exit();
        }
        
        $address_proven = true;
    }

    // A user without a contact record (an administrator created in the control
    // panel) starts with the boxes unticked.
    $answers_where = pg_email_answers_where(pg_session_signed_in() ? pg_session_user_id($_SESSION) : 0, (int) $contact_id, $email_address, $address_proven);
    $opt_in = pg_email_opt_in_shown($answers_where);
    $lists_shown = pg_email_lists_drawn(pg_email_lists_shown($answers_where), $opt_in);

    // The SMS box beside the opt-in, while SMS is on and the contact has a
    // mobile number. Its answer lives in the consent log, so it starts from
    // the person's last SMS answer, ticked when there is none.
    $sms_opt_in = pg_consent_sms_offered(pg_consent_sms_contact_known($contact_id));

    // The boxes a member cannot use before the address is confirmed.
    $locked = array();
    $held = ($answers_where === '');
    $user_id = pg_session_signed_in() ? (int) pg_session_user_id($_SESSION) : 0;

    $attributes =
        'action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/email_preferences.php" ' .
        'method="post"';

    $form->set('email_address', 'required', true);
    $form->set('email_address', 'maxlength', 100);

    if (pg_email_preferences_box_type($email_address) === 'text') {
        $form->set('email_address', 'type', 'text');
        $form->set('email_address', 'inputmode', 'email');
    }

    // If the form has not been submitted yet, then prefill values.
    if (!$form->field_in_session('token')) {
        $form->set('email_address', 'value', $email_address);

        if ($opt_in) {
            $form->set('opt_in', 'value', 1);
        }

        if ($sms_opt_in && pg_consent_sms_start_for(array(
                'email' => $email_address,
                'contact_id' => (int) $contact_id))) {
            $form->set('opt_in_sms', 'value', 1);
        }
    }

    // Get all email subscription contact groups,
    // in order to figure out which ones should be shown to the user.
    $contact_groups = db_items(
        "SELECT
            id,
            name,
            description,
            email_subscription_type
        FROM contact_groups
        WHERE email_subscription = '1'
        ORDER BY name");

    // Loop through the contact groups in order to remove ones that should
    // not be shown to the user.
    foreach ($contact_groups as $key => $contact_group) {
        // If we should not show this contact group, then remove it from the array,
        // so the contact group will not be passed to the layout, and move to
        // to the next contact group.
        if (($contact_group['email_subscription_type'] != 'open') && !isset($lists_shown[(int) $contact_group['id']])) {
            unset($contact_groups[$key]);
            continue;
        }

        // The layouts print the name and the description in one line, which
        // the pass over the finished page does not find as a text.
        $contact_groups[$key]['name'] = pg_tr_data_text((string) $contact_group['name']);
        $contact_groups[$key]['description'] = pg_tr_data_text(trim((string) $contact_group['description']));

        // Until the form is submitted, a list is ticked while its mail reaches
        // the person.
        if (!$form->field_in_session('token') && !empty($lists_shown[(int) $contact_group['id']])) {
            $form->set('contact_group_' . $contact_group['id'], 'value', 1);
        }
    }

    $my_account_url = '';

    // If the user is logged in then get my account URL, for cancel button.
    if (USER_LOGGED_IN) {
        $my_account_url = pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY);
    }

    $system =
        get_token_field() . '

        <input type="hidden" name="id" value="' . h($link_id) . '">
        <input type="hidden" name="sig" value="' . h($link_signature) . '">';

    // The boxes the layout really draws are known once it is rendered.
    $system .= '<!--pg-preferences-drawn-->' . pg_email_preferences_script();

    // No email preferences page: the default screen, a card in
    // output_header_secure()'s frame on look A's field and button recipes.
    // The field names stay those of the system layout, which
    // email_preferences.php reads and prepare() fills.
    if (!$page_id) {
        $output = pg_secure_card('bi-envelope', lang('Email Preferences'), pg_email_preferences_default_form(array(
            'messages' => $form->get_messages() . '<!--pg-confirm-address-->',
            'attributes' => $attributes,
            'contact_groups' => $contact_groups,
            'sms_opt_in' => $sms_opt_in,
            'my_account_url' => $my_account_url,
            'system' => $system)));

    } else {
        $output = render_layout(array(
            'page_id' => $page_id,
            'page_type' => 'email preferences',
            'messages' => $form->get_messages(),
            'form' => $form,
            'attributes' => $attributes,
            'contact_groups' => $contact_groups,
            'sms_opt_in' => $sms_opt_in,
            'my_account_url' => $my_account_url,
            'system' => $system));

        // Beside the layout, not inside its form.
        $output = '<!--pg-confirm-address-->' . $output;
    }

    $output = $form->prepare($output);

    // After prepare(), which would fill the field with the last post's value.
    $boxes = array();

    foreach ($contact_groups as $contact_group) {
        $boxes[(int) $contact_group['id']] = !empty($lists_shown[(int) $contact_group['id']]);
    }

    if (!$address_proven) {
        $locked = pg_email_boxes_locked($held, $opt_in, $boxes);
        $output = pg_email_boxes_lock($output, $locked);
    }

    // In both places after prepare(), which fills the forms it finds.
    $output = str_replace('<!--pg-confirm-address-->', pg_email_boxes_locked_note($user_id, $locked, $held, $page_id ? 'classic' : 'panel'), $output);
    $output = str_replace('<!--pg-preferences-drawn-->', pg_email_preferences_drawn_field(pg_email_preferences_drawn_in($output, $opt_in, $boxes), $email_address), $output);
        
    $form->remove_form();

    return $output;

}