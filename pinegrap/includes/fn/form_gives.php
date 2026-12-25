<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a sent custom form gives: the offer's key code, the contact with its
 * answers, membership, consent, volunteer application and groups, and the
 * private folder. custom_form.php calls pg_form_gives() for a form sent in
 * one go, pg_form_finish() (includes/fn/form_finish.php) for one saved for
 * later that its sender finishes.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Everything a completed form of this sender gives, in the order the parts
 * need each other: an offer for new contacts is asked before the contact is
 * written.
 *
 * @param array $form    pg_form_contact_part()'s, with offer, offer_id,
 *                       offer_days, offer_eligibility, quiz_need, private,
 *                       private_folder_id, private_days, private_start_page_id
 * @param array $sender  pg_form_contact_part()'s, with email
 * @param array $answers pg_form_contact_part()'s
 * @return array contact_id ('' for none), key_code ('' for none)
 */
function pg_form_gives(array $form, array $sender, array $answers)
{
    $key_code = pg_form_give_key_code($form, (string) $sender['email']);
    $contact_id = pg_form_contact_part($form, $sender, $answers);
    pg_form_give_private($form, $sender['user_id']);

    return array('contact_id' => $contact_id, 'key_code' => $key_code);
}

/**
 * The key code of the offer a form grants.
 *
 * @param array  $form pg_form_gives()'s
 * @param string $submitter_email_address
 * @return string '' when the sender gets none
 */
function pg_form_give_key_code(array $form, $submitter_email_address)
{
    $reference_code = (string) $form['reference_code'];
    $offer = $form['offer'];
    $offer_id = (int) $form['offer_id'];
    $offer_days = $form['offer_days'];
    $offer_eligibility = $form['offer_eligibility'];
    $quiz_need = (int) $form['quiz_need'];

    $key_code = '';

    // If this form grants an offer, then deal with that.
    if ($offer && $offer_id) {
        $offer_code = db_value("SELECT code FROM offers WHERE id = '$offer_id'");

        // A code of an offer that is switched off or over opens nothing, so
        // none is made and mailed. One that starts later is given ahead.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_offer.php');

        if (($offer_code != '') && !pg_whatsapp_offer_enabled($offer_code)) {
            log_activity(pg_log_lang(array('string' => 'no key code was created for the custom form submission ({var:1}), because the offer ({var:2}) of the form is switched off or over', 'vars' => array($reference_code, $offer_code))), $_SESSION['sessionusername'] ?? '');

        // If an offer was found, then continue.
        } elseif ($offer_code != '') {
            // Assume the visitor is not eligible until we find out otherwise.
            $eligible = false;

            switch ($offer_eligibility) {
                case 'everyone':
                    $eligible = true;
                    break;

                case 'new_contacts':
                    if (
                        ($submitter_email_address != '')
                        && !pg_cf_quiz_address_known($submitter_email_address, (int) $form['page_id'], $quiz_need)
                    ) {
                        $eligible = true;
                    }

                    break;
                
                case 'existing_contacts':
                    if (
                        ($submitter_email_address != '')
                        && pg_cf_quiz_address_known($submitter_email_address, (int) $form['page_id'], $quiz_need)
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

    return $key_code;
}

/**
 * The private folder a form grants its sender's account, and its start page.
 *
 * @param array $form    pg_form_gives()'s
 * @param mixed $user_id
 * @return void
 */
function pg_form_give_private(array $form, $user_id)
{
    $private = $form['private'];
    $private_folder_id = (int) $form['private_folder_id'];
    $private_days = $form['private_days'];
    $private_start_page_id = (int) $form['private_start_page_id'];

    // If this form grants private access and there is a user,
    // then give user access to private folder, and set start page, if necessary.
    // There should almost always be a user here, however there are very rare situations
    // where, for example, if auto-registration was enabled, but there is no email address field,
    // there might be no user at this point.  The admin should resolve that themselves.
    if ($private && $private_folder_id && $user_id) {
        // Nobody who may open the files of a folder left behind gives this
        // right, so the rights there stay as they are.
        $left_behind = pg_folders_right_refused_ids(array($private_folder_id), array('id' => 0)) !== array();

        // Get access control values for this user and folder.
        $row = db_item(
            "SELECT 
                aclfolder_rights AS rights,
                expiration_date
            FROM aclfolder
            WHERE
                (aclfolder_user = '" . $user_id . "')
                AND (aclfolder_folder = '$private_folder_id')");

        $rights = $row['rights'] ?? null;
        $expiration_date = $row['expiration_date'] ?? null;

        // If the user does not have edit rights and does not have infinite private rights already,
        // then continue to give user private access or extend it.
        if (
            !$left_behind
            && ($rights != 2)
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
}

/**
 * Writes the contact part of a sent form.
 *
 * @param array $form    page_id, form_id, reference_code, complete and the
 *                       form's own settings: contact_group_id, double_opt_in,
 *                       membership, membership_days, membership_start_page_id
 *                       (0 for what this submission is not given)
 * @param array $sender  user_id; contact_id (theirs, '' for none or for a
 *                       form filled in for somebody else); connect (false for
 *                       ?connect_to_contact=false); for_someone_else;
 *                       existing_user_found (the typed address has an account
 *                       the sender did not sign in to); contact_groups
 *                       (joined beside the form's own); address_over (the
 *                       address is over its limit for the day); by_staff
 *                       (staff typed it in for the contact: the trail names
 *                       them and it is no act of the contact's own)
 * @param array $answers sql ("column = value, " clauses, escaped),
 *                       opt_in_asked, sms_opt_in_asked, sms_opt_in
 * @return int|string the submission's contact, '' for none
 */
function pg_form_contact_part(array $form, array $sender, array $answers)
{
    $page_id = (int) $form['page_id'];
    $form_id = (int) $form['form_id'];
    $reference_code = (string) $form['reference_code'];
    $complete = !empty($form['complete']);
    $contact_group_id = $form['contact_group_id'];
    $double_opt_in = (int) $form['double_opt_in'];
    $membership = $form['membership'];
    $membership_days = $form['membership_days'];
    $membership_start_page_id = $form['membership_start_page_id'];

    $user_id = $sender['user_id'];
    $contact_id = $sender['contact_id'];
    $connect = !empty($sender['connect']);
    $contact_for_someone_else = !empty($sender['for_someone_else']);
    $auto_registration_existing_user_found = !empty($sender['existing_user_found']);
    $contact_groups = (array) $sender['contact_groups'];
    $address_over = !empty($sender['address_over']);
    $by_staff = !empty($sender['by_staff']);

    $sql_update_contact = (string) $answers['sql'];
    $contact_opt_in_asked = !empty($answers['opt_in_asked']);
    $contact_sms_opt_in_asked = !empty($answers['sms_opt_in_asked']);
    $contact_sms_opt_in = $answers['sms_opt_in'];

    // If the custom form grants membership access, and if connect to contact is on, then update the contact's member id (i.e. reference code) and expiration date and set user's start page if necessary
    if (($membership == 1) && ($membership_days > 0) && $connect) {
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
        $by_staff ? pg_audit_record('create', 'contacts', (int) $new_contact_id) : pg_audit_site_record('create', 'contacts', (int) $new_contact_id);
        pg_announce_contact_created($new_contact_id, null, $address_over);
    }
    
    // A completed entry on a volunteer programme's form becomes an
    // application of that contact (includes/fn/volunteer_programmes.php).
    if ($contact_id && $complete) {
        pg_volunteer_application_record($page_id, $form_id, (int) $contact_id);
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

        if (!$by_staff) {
            pg_lead_tie('form', (int) $contact_id, (int) $form_id); // visitor journey: the form sent (and its group yes) ties the consenting browser
            pg_lead_became('form', (int) $contact_id, (int) $form_id); // the contact's first form: its first and last touch
        }

        // Mail the confirmation link to the contact's own address.
        if (pg_fs_ask_by_mail($form_contact_group_held, $contact_opt_in_asked, !pg_fs_global_opt_out($contact_id))) {
            pg_fs_hold_submission($form_id, $contact_id, $form_contact_group_id);
        }
    }

    return $contact_id;
}
