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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_link.php');
pg_widget_load('affiliate_sign_up');

// With the program switched off nobody applies: the form would approve an
// affiliate or ask the staff to, and mail a welcome to a program that pays
// nothing. The API's approval answers the same.
if (AFFILIATE_PROGRAM != true) {
    output_error(lang('The affiliate program is switched off.'));
}

// if user is not logged in, send user to registration entrance screen to login or register
if (pg_session_signed_in() == false) {
    // A post from a designed page whose sign-in ended comes back to that
    // page once signed in, not to this file's classic screen.
    // A page the visitor may not open is not named: they come back here.
    $sign_in_page = pg_page_for_visitor($_POST['current_page_id'] ?? '', 'affiliate sign up form', true);
    $send_to = pg_aff_sign_in_send_to(PATH, $sign_in_page['page_name'] ?? '', get_request_uri());
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php?send_to=' . urlencode(pg_url_without_send_to($send_to)));
    exit();
}

// if user has not yet completed registration form, output form
if (!isset($_POST['submit'])) {
    print get_affiliate_sign_up_form_screen();
    
// else user has completed registration form, so process form
} else {
    validate_token_field();
    
    include_once('liveform.class.php');
    $liveform = new liveform('affiliate_sign_up_form');
    
    // The signed-in account, by the session's user id: the session's
    // username is a copy taken at sign-in, and after a rename it names no
    // account or another account that took the old name.
    $query =
        "SELECT
            user.user_id,
            user.user_email,
            contacts.id as contact_id,
            contacts.email_address AS contact_email,
            contacts.affiliate_approved,
            contacts.affiliate_name,
            contacts.affiliate_code,
            contacts.company
        FROM user
        LEFT JOIN contacts ON user.user_contact = contacts.id
        WHERE user.user_id = ?";
    $result = db_q($query, array((int) pg_session_user_id($_SESSION))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $user_id = $row['user_id'];
    $contact_id = $row['contact_id'];
    $current_user_email = (string) $row['user_email'];
    $current_contact_email = (string) $row['contact_email'];
    $existing_affiliate_approved = $row['affiliate_approved'];
    $existing_affiliate_code = $row['affiliate_code'];
    $existing_affiliate_name = $row['affiliate_name'];
    $existing_company = $row['company'];

    $liveform->add_fields_to_session();

    // Every control on this form posts a single value.
    pg_liveform_single_values($liveform, array(
        'current_page_id', 'next_page_id', 'first_name', 'last_name', 'address_1', 'address_2',
        'city', 'state', 'zip_code', 'country', 'phone_number', 'fax_number', 'email_address',
        'affiliate_name', 'affiliate_website', 'affiliate_code', 'terms_and_conditions'));

    // An approved affiliate keeps its code whatever the form posts: its
    // links, key code and commissions carry it. So does one switched off
    // whose code has earned, or those commissions would name nobody.
    $existing_code_earned = pg_aff_code_earned($existing_affiliate_code);
    $liveform->assign_field_value('affiliate_code', pg_aff_kept_code($liveform->get_field_value('affiliate_code'), $existing_affiliate_code, $existing_affiliate_approved, $existing_code_earned));

    // The page the form names to come back to; it can be left out, and one
    // the visitor may not open counts as left out. The page to go on to is the one that page's
    // affiliate_sign_up_form_pages row names, never the posted one: its
    // content is mailed to the applicant without an access check.
    $current_page = pg_page_for_visitor($_POST['current_page_id'] ?? '', 'affiliate sign up form', true);
    $current_page_id = ($current_page !== null) ? (string) $current_page['page_id'] : '';
    $next_page_id = pg_aff_handler_next_page_id((int) $current_page_id > 0
        ? db_item("SELECT next_page_id FROM affiliate_sign_up_form_pages WHERE page_id = '" . (int) $current_page_id . "'")
        : null);

    // A page that was deleted or lies in the Recycle Bin is no page to go on
    // to, and its content is not mailed.
    if (pg_live_page_name($next_page_id) === '') {
        $next_page_id = 0;
    }

    $liveform->validate_required_field('first_name', lang('First Name is required.'));
    $liveform->validate_required_field('last_name', lang('Last Name is required.'));
    $liveform->validate_required_field('address_1', lang(array('string'=>'{var:1} is required.','vars'=>lang('Address') )) );
    $liveform->validate_required_field('city', pg_address_required_error('city', $liveform->get('country')) );
    $liveform->validate_required_field('country', lang(array('string'=>'{var:1} is required.','vars'=>lang('Country') )) );

    // If a country has been selected and then determine if state and zip code are required.
    if ($liveform->get('country')) {

        // If there is a state in this system for the selected country, then require state.
        if (db(
            "SELECT states.id FROM states
            LEFT JOIN countries ON countries.id = states.country_id
            WHERE countries.code = '" . e($liveform->get('country')) . "'
            LIMIT 1")
        ) {
            $liveform->validate_required_field('state', pg_address_required_error('state', $liveform->get('country')) );
        }

        // If this country requires a zip code, then require it.
        if (
            db(
                "SELECT zip_code_required FROM countries
                WHERE code = '" . e($liveform->get('country')) . "'")
        ) {
            $liveform->validate_required_field('zip_code', pg_address_required_error('zip', $liveform->get('country')) );
        }
    }

    $liveform->validate_required_field('phone_number', lang(array('string'=>'{var:1} is required.','vars'=>lang('Phone') )));
    $liveform->validate_required_field('email_address', lang(array('string'=>'{var:1} is required.','vars'=>lang('Email') )) );
    $liveform->validate_required_field('affiliate_code', lang(array('string'=>'{var:1} is required.','vars'=>lang('Affiliate Code') )) );
    $liveform->validate_required_field('affiliate_name', lang(array('string'=>'{var:1} is required.','vars'=>lang('Affiliate/Company Name') )));
    
    // determine if a terms check box appeared on the form
    $query =
        "SELECT page.page_name
        FROM affiliate_sign_up_form_pages
        LEFT JOIN page ON affiliate_sign_up_form_pages.terms_page_id = page.page_id
        WHERE affiliate_sign_up_form_pages.page_id = ?";
    $result = db_q($query, array((string) $liveform->get_field_value('current_page_id'))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    // No row for the legacy screen (current page 0) or a page that is not an affiliate form.
    $terms_page_name = $row ? $row['page_name'] : '';

    // if a terms page name was found, then require terms check box to be checked
    if ($terms_page_name != '') {
        $liveform->validate_required_field('terms_and_conditions', lang('Agreement to the terms and conditions is required.') );
        
    // else a terms page name was not found, so unmark error
    } else {
        $liveform->unmark_error('terms_and_conditions');
    }
    
    // if there is not already an error for the e-mail address field, validate e-mail address
    if ($liveform->check_field_error('email_address') == false) {
        if (validate_email_address($liveform->get_field_value('email_address')) == false) {
            $liveform->mark_error('email_address', lang(array('string'=>'{var:1} is invalid.','vars'=>lang('Email'))) );
        }
    }

    // The address also becomes the account's e-mail: one longer than its
    // column would be cut to another address, and the member could no longer
    // sign in with the one typed.
    pg_member_text_lengths($liveform, array('first_name' => 'first_name', 'last_name' => 'last_name', 'email' => 'email_address'));
    pg_aff_text_lengths($liveform);

    // A country or a state the form does not offer comes back to be chosen.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_places.php');
    pg_address_liveform_places($liveform);

    // The address becomes the account's e-mail, which signs in like a
    // username: it must not be another account's e-mail or username, or the
    // sign-in lookup could find either account for it.
    // On a site that does not say whether an address has an account the new
    // one waits for its link, and nothing is said about it here.
    $new_email_address = $liveform->get_field_value('email_address');
    $address_waits = !$liveform->check_field_error('email_address') && pg_account_address_waits($current_user_email, $new_email_address);
    $query = "SELECT user_id FROM user WHERE ((" . pg_email_address_sql('user_username', $new_email_address) . ") OR (" . pg_email_address_sql('user_email', $new_email_address) . ")) AND (user_id != ?)";
    $result = db_q($query, array((string) (int) $user_id)) or output_error('Query failed.');
    if (!$address_waits && (mysqli_num_rows($result) > 0)) {
        $liveform->mark_error('email_address', lang('That email address is already in use. Please enter a different email address.'));
        $liveform->assign_field_value('email_address', '');
    }
    
    // An approved affiliate's kept code is not checked again: one stored
    // before these rules, or typed by staff, would refuse every later send.
    $code_kept = pg_aff_code_is_kept($existing_affiliate_code, $existing_affiliate_approved, $existing_code_earned);

    // At most the key code's 50 characters, and never a referral code's
    // shape (pg_aff_code_refusal()).
    if (!$code_kept && ($liveform->check_field_error('affiliate_code') == false)) {
        $code_refusal = pg_aff_code_refusal($liveform->get_field_value('affiliate_code'));

        if ($code_refusal === 'too_long') {
            $liveform->mark_error('affiliate_code', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Affiliate Code'), 50))));
        } elseif ($code_refusal === 'reserved') {
            $liveform->mark_error('affiliate_code', lang('That affiliate code is reserved. Please enter a different affiliate code.'));
        }
    }

    // A code that commissions name stays with the affiliate they are owed
    // to, whether or not a contact still holds it.
    if (!$code_kept && ($liveform->check_field_error('affiliate_code') == false) && pg_aff_code_earned($liveform->get_field_value('affiliate_code'))) {
        $liveform->mark_error('affiliate_code', lang('That affiliate code is already in use. Please enter a different affiliate code.'));
    }

    // if there is not already an error for the affiliate code field, check if the affiliate code is already in use
    if (!$code_kept && ($liveform->check_field_error('affiliate_code') == FALSE)) {
        $query =
            "SELECT id
            FROM contacts
            WHERE
                (affiliate_code = ?)
                AND (id != ?)";
        $result = db_q($query, array((string) $liveform->get_field_value('affiliate_code'), (string) $contact_id)) or output_error('Query failed.');
        
        // if the affiliate code is already in use, then add error
        if (mysqli_num_rows($result) > 0) {
            $liveform->mark_error('affiliate_code', lang('That affiliate code is already in use. Please enter a different affiliate code.'));
        }
    }

    // if an error does not exist
    if ($liveform->check_form_errors() == false) {
        // The application is stored with the account's own address until then.
        $address_told = '';

        if ($address_waits) {
            $address_told = pg_account_address_ask((int) $user_id, $current_user_email, $new_email_address);
            $liveform->assign_field_value('email_address', $current_user_email);
        }

        // if the user did not enter a website, then clear http:// from website value
        if ($liveform->get_field_value('affiliate_website') == 'http://') {
            $liveform->assign_field_value('affiliate_website', '');
        }

        $approves_itself = pg_aff_approves_itself(AFFILIATE_AUTOMATIC_APPROVAL == true, $existing_affiliate_code);

        // An application that waits and is sent again as it stands is
        // stored, but asks nobody anew: no confirmation, no request.
        $application_unchanged = false;

        // if a contact was found, update contact
        if ($contact_id != '') {
            $stored_contact = db_item("SELECT * FROM contacts WHERE id = '" . (int) $contact_id . "'");

            if (is_array($stored_contact)) {
                $stored_contact['affiliate_earned'] = $existing_code_earned;
                $posted_application = array();

                foreach (array_keys(pg_aff_prefill(null)) as $name) {
                    $posted_application[$name] = $liveform->get_field_value($name);
                }

                $application_unchanged = pg_aff_is_waiting($stored_contact) && pg_aff_same_application($stored_contact, $posted_application);
            }

            // if the program approves by itself or contact is already approved, set contact to be approved
            if ($approves_itself || ($existing_affiliate_approved == 1)) {
                $affiliate_approved = 1;
            } else {
                $affiliate_approved = 0;
            }
            
            $audit_before = pg_audit_fetch('contacts', (int) $contact_id);
            $query = "UPDATE contacts
                     SET
                        first_name = ?,
                        last_name = ?,
                        business_address_1 = ?,
                        business_address_2 = ?,
                        business_city = ?,
                        business_state = ?,
                        business_zip_code = ?,
                        business_country = ?,
                        business_phone = ?,
                        business_fax = ?,
                        email_address = ?,
                        affiliate_name = ?,
                        company = ?,
                        website = ?,
                        affiliate_approved = ?,
                        affiliate_code = ?,
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()
                     WHERE id = ?";
            $result = db_q($query, array(
                (string) $liveform->get_field_value('first_name'),
                (string) $liveform->get_field_value('last_name'),
                (string) $liveform->get_field_value('address_1'),
                (string) $liveform->get_field_value('address_2'),
                (string) $liveform->get_field_value('city'),
                (string) $liveform->get_field_value('state'),
                (string) $liveform->get_field_value('zip_code'),
                (string) $liveform->get_field_value('country'),
                (string) $liveform->get_field_value('phone_number'),
                (string) $liveform->get_field_value('fax_number'),
                (string) $liveform->get_field_value('email_address'),
                (string) $liveform->get_field_value('affiliate_name'),
                pg_aff_company($liveform->get_field_value('affiliate_name'), $existing_affiliate_name, $existing_company),
                (string) $liveform->get_field_value('affiliate_website'),
                (string) $affiliate_approved,
                (string) $liveform->get_field_value('affiliate_code'),
                (int) $user_id,
                (int) $contact_id)) or output_error('Query failed.');

            // An opt-out of the new address stays, and the e-mails waiting
            // for their send time go to it.
            if (pg_email_given($current_contact_email, $liveform->get_field_value('email_address'))) {
                pg_email_keep_opt_out((int) $contact_id, $liveform->get_field_value('email_address'), true);
            }

            pg_email_move_waiting_mail($current_contact_email, $liveform->get_field_value('email_address'));
            pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);

        // else a contact was not found, so create contact
        } else {
            // if the program approves by itself, then approve affiliate
            if ($approves_itself) {
                $affiliate_approved = 1;
            } else {
                $affiliate_approved = 0;
            }
            
            // The form asks for no opt-in, so the contact starts off, marked.
            $opt_in_columns = pg_contact_opt_in_columns(false, true, 0);

            // create contact
            $query = "INSERT INTO contacts (
                         " . implode(', ', array_keys($opt_in_columns)) . ",
                         first_name,
                         last_name,
                         business_address_1,
                         business_address_2,
                         business_city,
                         business_state,
                         business_zip_code,
                         business_country,
                         business_phone,
                         business_fax,
                         email_address,
                         affiliate_name,
                         company,
                         website,
                         affiliate_approved,
                         affiliate_code,
                         user,
                         timestamp)
                     VALUES (
                         '" . implode("', '", $opt_in_columns) . "',
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         ?,
                         UNIX_TIMESTAMP())";
            $result = db_q($query, array(
                (string) $liveform->get_field_value('first_name'),
                (string) $liveform->get_field_value('last_name'),
                (string) $liveform->get_field_value('address_1'),
                (string) $liveform->get_field_value('address_2'),
                (string) $liveform->get_field_value('city'),
                (string) $liveform->get_field_value('state'),
                (string) $liveform->get_field_value('zip_code'),
                (string) $liveform->get_field_value('country'),
                (string) $liveform->get_field_value('phone_number'),
                (string) $liveform->get_field_value('fax_number'),
                (string) $liveform->get_field_value('email_address'),
                (string) $liveform->get_field_value('affiliate_name'),
                pg_aff_company($liveform->get_field_value('affiliate_name'), '', ''),
                (string) $liveform->get_field_value('affiliate_website'),
                (string) $affiliate_approved,
                (string) $liveform->get_field_value('affiliate_code'),
                (string) $user_id)) or output_error('Query failed.');

            // get contact id so we can connect user to contact
            $contact_id = mysqli_insert_id(db::$con);

            // An opt-out of the address holds for the new contact as well; its
            // own 0 is none.
            pg_email_keep_opt_out((int) $contact_id, $liveform->get_field_value('email_address'), true, false);

            // The affiliate sign-up form just created this contact.
            pg_audit_site_record('create', 'contacts', (int) $contact_id);
            pg_announce_contact_created($contact_id);
        }
        
        // add contact to the affiliate contact group (skipped when the group
        // is gone or filled by rules, or the contact is already in it) and
        // announce the join
        pg_audience_door_join($contact_id, (int) AFFILIATE_CONTACT_GROUP_ID);

        // Read before the write, which takes the proof away.
        $address_proven = pg_email_account_proven((int) $user_id);

        // A pending reset or set password link went to the old address: a
        // new address ends it, so the old mailbox cannot set the password,
        // and the new address is not proven yet. The fragment compares with
        // the stored address, so it comes before user_email in the SET.
        $sql_clear_reset_link = pg_user_reset_link_clear_sql((string) $liveform->get_field_value('email_address'));

        $user_before = pg_audit_fetch('user', (int) $user_id);

        // update user
        $query = "UPDATE user
                 SET
                    " . $sql_clear_reset_link . "
                    user_email = ?,
                    user_contact = ?,
                    user_user = ?,
                    user_timestamp = UNIX_TIMESTAMP()
                 WHERE user_id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('email_address'), (string) $contact_id, (string) $user_id, (string) $user_id)) or output_error('Query failed.');

        // Staff see on the account that its address changed, and by whom.
        pg_audit_site_record('update', 'user', (int) $user_id, $user_before);

        pg_email_move_bookings((int) $user_id, $current_user_email, $liveform->get_field_value('email_address'));
        pg_account_address_changed((int) $user_id, $current_user_email, $liveform->get_field_value('email_address'), $address_proven);
        
        // if there is a group offer and the affiliate has been approved, then determine if we need to add a key code for group offer for this affiliate
        if ((AFFILIATE_GROUP_OFFER_ID != 0) && ($affiliate_approved == 1)) {
            // check if offer exists and get offer code
            $query = "SELECT code FROM offers WHERE id = ?";
            $result = db_q($query, array((string) AFFILIATE_GROUP_OFFER_ID)) or output_error('Query failed.');
            
            // if an offer was found, then continue to check if a key code should be added for group offer
            if (mysqli_num_rows($result) > 0) {
                $offer = mysqli_fetch_assoc($result);
                
                // check if a key code already exists for this group offer and affiliate
                $query =
                    "SELECT id
                    FROM key_codes
                    WHERE
                        (code = ?)
                        AND (offer_code = ?)";
                $result = db_q($query, array((string) $liveform->get_field_value('affiliate_code'), (string) $offer['code'])) or output_error('Query failed.');
                
                // if a key code does not already exist for this group offer and affiliate, then create key code
                if (mysqli_num_rows($result) == 0) {
                    $query =
                        "INSERT INTO key_codes (
                            code,
                            offer_code,
                            enabled,
                            user,
                            timestamp)
                        VALUES (
                            ?,
                            ?,
                            '1',
                            ?,
                            UNIX_TIMESTAMP())";
                    $result = db_q($query, array((string) $liveform->get_field_value('affiliate_code'), (string) $offer['code'], (string) $user_id)) or output_error('Query failed.');
                }
            }
        }

        // The approval opens the affiliate's key codes; an affiliate approved
        // before this send moved no switch.
        if (pg_affiliate_switch_moved($existing_affiliate_approved, $affiliate_approved) === 'on') {
            pg_affiliate_codes_switch($liveform->get_field_value('affiliate_code'), true, $user_id);
        }

        // store information in session so affiliate sign up confirmation page can output values
        $_SESSION['software']['affiliate_sign_up_confirmation']['first_name'] = $liveform->get_field_value('first_name');
        $_SESSION['software']['affiliate_sign_up_confirmation']['last_name'] = $liveform->get_field_value('last_name');
        $_SESSION['software']['affiliate_sign_up_confirmation']['address_1'] = $liveform->get_field_value('address_1');
        $_SESSION['software']['affiliate_sign_up_confirmation']['address_2'] = $liveform->get_field_value('address_2');
        $_SESSION['software']['affiliate_sign_up_confirmation']['city'] = $liveform->get_field_value('city');
        $_SESSION['software']['affiliate_sign_up_confirmation']['state'] = $liveform->get_field_value('state');
        $_SESSION['software']['affiliate_sign_up_confirmation']['zip_code'] = $liveform->get_field_value('zip_code');
        $_SESSION['software']['affiliate_sign_up_confirmation']['country'] = $liveform->get_field_value('country');
        $_SESSION['software']['affiliate_sign_up_confirmation']['phone_number'] = $liveform->get_field_value('phone_number');
        $_SESSION['software']['affiliate_sign_up_confirmation']['fax_number'] = $liveform->get_field_value('fax_number');
        $_SESSION['software']['affiliate_sign_up_confirmation']['email_address'] = $liveform->get_field_value('email_address');
        $_SESSION['software']['affiliate_sign_up_confirmation']['affiliate_code'] = $liveform->get_field_value('affiliate_code');
        $_SESSION['software']['affiliate_sign_up_confirmation']['affiliate_name'] = $liveform->get_field_value('affiliate_name');
        $_SESSION['software']['affiliate_sign_up_confirmation']['affiliate_website'] = $liveform->get_field_value('affiliate_website');
        
        $_SESSION['software']['affiliate_sign_up_confirmation']['address_told'] = '';

        // Both e-mails to the affiliate are in their language: that of the
        // page they wrote from, else the one the site knows them by.
        require_once(dirname(__FILE__) . '/includes/fn/outside_mail_language.php');
        $affiliate = array('contact_id' => $contact_id, 'user_id' => $user_id, 'email' => $liveform->get_field_value('email_address'), 'language' => pg_tr_language());
        pg_auto_campaign_renderer_language();

        if (!$application_unchanged) {
            // prepare body for affiliate sign up confirmation e-mail
            list($subject, $body) = pg_outside_mail_lang($affiliate, function () use ($next_page_id) {
                if ($next_page_id) {
                    require_once(dirname(__FILE__) . '/get_page_content.php');
                    $body = get_page_content($next_page_id, $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true));
                } else {
                    $body = pg_consent_without_notice(function () {
                        return get_affiliate_sign_up_confirmation_screen(true);
                    });
                    // The screen is drawn as a page, not as an e-mail, so its
                    // language and direction are written here.
                    $body = pg_tr_mail_html_lang($body, pg_tr_mail_language());
                }

                return array(lang('Affiliate Sign Up Confirmation'), pg_tr_email($body));
            });

            // Queued, like the two below: the application is stored, so the
            // applicant does not wait on the mail server, and an e-mail it
            // refuses is tried again.
            email(array(
                'to' => $liveform->get_field_value('email_address'),
                'bcc' => AFFILIATE_EMAIL_ADDRESS,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject' => $subject,
                'format' => 'html',
                'body' => $body,
                'source' => 'account',
                'queue' => true));
        }

        // A new affiliate is welcomed (automatic approval) or put to the
        // staff; an approved one who sent the form again gets neither, nor does
        // a waiting one who changed nothing.
        $second_mail = $application_unchanged ? '' : pg_aff_sign_up_mail($approves_itself, $existing_affiliate_approved);

        if ($second_mail === 'welcome') {
            // store values in session, so they are accessible on affiliate welcome screen
            $_SESSION['software']['affiliate_welcome']['affiliate_code'] = $liveform->get_field_value('affiliate_code');

            list($subject, $body) = pg_outside_mail_lang($affiliate, function () {
                return array(lang('Welcome to the Affiliate Program'), pg_tr_email(get_affiliate_welcome_screen()));
            });

            email(array(
                'to' => $liveform->get_field_value('email_address'),
                'bcc' => AFFILIATE_EMAIL_ADDRESS,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject' => $subject,
                'format' => 'html',
                'body' => $body,
                'source' => 'account',
                'queue' => true));
            
        // else the request waits for the staff's approval
        } elseif ($second_mail === 'approval') {

            // In the past we would set the from info to the submitter's address (if one existed),
            // however this caused issues with mail providers using DMARC (e.g. Yahoo, AOL),
            // so we now send it from this site's info and add a reply to for the submitter (if exists).
            
            // The approver reads the software language, not the language of
            // the page the form was posted from.
            list($subject, $body) = pg_staff_lang(function () use ($liveform, $contact_id) {
                return array(
                    lang('Affiliate Approval Needed'),
                    lang('An affiliate has requested your approval.') . "\n" .
                        "\n" .
                        lang('Affiliate Code') . ': ' . $liveform->get_field_value('affiliate_code') . "\n" .
                        lang('Affiliate / Company Name') . ': ' . $liveform->get_field_value('affiliate_name') . "\n" .
                        lang('Affiliate Website') . ': ' . $liveform->get_field_value('affiliate_website') . "\n" .
                        lang('First Name') . ': ' . $liveform->get_field_value('first_name') . "\n" .
                        lang('Last Name') . ': ' . $liveform->get_field_value('last_name') . "\n" .
                        lang('Address') . ' 1: ' . $liveform->get_field_value('address_1') . "\n" .
                        lang('Address') . ' 2: ' . $liveform->get_field_value('address_2') . "\n" .
                        lang('City') . ': ' . $liveform->get_field_value('city') . "\n" .
                        lang('State / Province') . ': ' . $liveform->get_field_value('state') . "\n" .
                        lang('Zip / Postal Code') . ': ' . $liveform->get_field_value('zip_code') . "\n" .
                        lang('Country') . ': ' . $liveform->get_field_value('country') . "\n" .
                        lang('Phone') . ': ' . $liveform->get_field_value('phone_number') . "\n" .
                        lang('Fax') . ': ' . $liveform->get_field_value('fax_number') . "\n" .
                        lang('Email') . ': ' . $liveform->get_field_value('email_address') . "\n" .
                        "\n" .
                        lang('If you approve, please click on the link below.  If you are not currently logged in, you will be asked to log in.') . "\n" .
                        "\n" .
                        URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/approve_affiliate.php?id=' . (int) $contact_id . "\n" .
                        "\n");
            });

            email(array(
                'to' => AFFILIATE_EMAIL_ADDRESS,
                'bcc' => AFFILIATE_EMAIL_ADDRESS,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'reply_to' => $liveform->get_field_value('email_address'),
                'subject' => $subject,
                'body' => $body,
                'source' => 'account',
                'queue' => true));

        }

        // The connected applications hear of it last, once everything is
        // stored and the e-mails are queued.
        pg_announce_affiliate_sign_up(
            pg_affiliate_sign_up_event($existing_affiliate_approved, $affiliate_approved, $application_unchanged),
            $contact_id,
            $liveform->get_field_value('affiliate_code'),
            $liveform->get_field_value('affiliate_name'));

        // The page that follows says it; the e-mails above, drawn from the same
        // screen, do not.
        $_SESSION['software']['affiliate_sign_up_confirmation']['address_told'] = $address_told;

        // remove liveform because we don't need it anymore
        $liveform->remove_form('affiliate_sign_up_form');

        // A designed page (the affiliate sign-up widget names itself in
        // pg_widget_id) with no next page keeps the visitor: it shows the
        // widget's confirmation message in place of the form.
        $widget_cfg = (!$next_page_id && $current_page_id)
            ? pg_member_widget_cfg($_POST['pg_widget_id'] ?? 0, 'affiliate_sign_up_form') : null;

        // if a next page was supplied, forward user to specific page that was supplied
        if ($next_page_id) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path(pg_live_page_name($next_page_id)));
            
        } elseif ($widget_cfg !== null) {
            $confirmed = new liveform('affiliate_sign_up_form');
            $confirmed->assign_field_value('screen', 'confirm');
            $confirmed->add_notice($application_unchanged
                ? pg_aff_waiting_notice()
                : pg_member_confirmation_notice($widget_cfg, lang('Thank you. Your affiliate application has been sent.')));

            if ($address_told !== '') {
                $confirmed->add_notice(h($address_told));
            }

            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path($current_page['page_name']));

        // else a next page was not supplied, so forward user to general screen
        } else {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/affiliate_sign_up_confirmation.php');
        }

    // else an error does exist
    } else {
        // if a current page was supplied, forward user to specific page
        if ($current_page_id) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path($current_page['page_name']));
            
        // else a current page was not supplied, so forward user to general screen
        } else {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/affiliate_sign_up_form.php');
        }
    }
}