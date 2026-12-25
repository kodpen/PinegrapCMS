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

// if user is not logged in, send user to registration entrance screen to login or register
if (pg_session_signed_in() == false) {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php?send_to=' . urlencode(pg_url_without_send_to(get_request_uri())));
    exit();
}

// if user has not yet completed form
if (!$_POST) {
    print get_my_account_profile_screen();

// else user has completed form, so process form
} else {
    validate_token_field();
    
    $liveform = new liveform('my_account_profile');
    $my_account = new liveform('my_account');

    $liveform->add_fields_to_session();

    // Every column this form writes takes a single value. The timezone is left
    // out: an array is refused below as an invalid timezone.
    pg_liveform_single_values($liveform, array(
        'salutation', 'first_name', 'last_name', 'suffix', 'company', 'title',
        'business_address_1', 'business_address_2', 'business_city', 'business_state',
        'business_zip_code', 'business_phone', 'business_fax', 'business_country',
        'home_phone', 'mobile_phone', 'tax_number', 'tax_office'));
    pg_liveform_salutation_values($liveform, array('salutation'));

    // A designed page (the account_profile widget) names itself in
    // return_to and lists the controls it drew in pg_controls: only those
    // are required and written, the rest of the contact stays as it is.
    $pg_return_to = pg_sw_return_to();
    $pg_controls  = pg_sw_posted_controls();

    if (pg_sw_posted_control($pg_controls, 'first_name')) {
        $liveform->validate_required_field('first_name', lang('First Name is required.'));
    }
    if (pg_sw_posted_control($pg_controls, 'last_name')) {
        $liveform->validate_required_field('last_name', lang('Last Name is required.'));
    }

    // A text longer than its column would lose its end in the database.
    pg_address_liveform_lengths($liveform);
    pg_address_liveform_lengths($liveform, 'business_');

    // If this PHP version supports user timezones, and a timezone was set,
    // and timezone is not valid, then output error.
    if (
        (version_compare(PHP_VERSION, '5.2.0', '>=') == true)
        && ($liveform->get_field_value('timezone') != '')
        && (in_array($liveform->get_field_value('timezone'), get_timezones()) == false)
    ) {
        $liveform->mark_error('timezone', lang('Sorry, that timezone is not valid.'));
    }
    
    // get my account profile page, if one exists
    // (a page in the Recycle Bin keeps its type and is not counted)
    // A visitor kept off the site's pages (maintenance mode) comes back to
    // the default screen, which get_*_screen() draws for them.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('my account profile');

    // if there is a my account profile page, prepare path with page name
    if ($row !== null) {
        $my_account_profile_path = PATH . encode_url_path(get_page_name($row['page_id']));
        
    // else there is not a my account profile page, so prepare default path
    } else {
        $my_account_profile_path = PATH . SOFTWARE_DIRECTORY . '/my_account_profile.php';
    }
    if ($pg_return_to !== '') {
        $my_account_profile_path = $pg_return_to;
    }
    
    // if an error does not exist
    if ($liveform->check_form_errors() == false) {
        // The account is the session's user id, the one pg_session_signed_in()
        // checked above. The username in the session is the one of the sign-in
        // and goes stale when the address (and with it the username) changes on
        // another device; it may then name no account, or the one that took
        // the old username since.
        $query = "SELECT user_id, user_contact, user_email FROM user WHERE user_id = ?";
        $result = db_q($query, array((string) (int) $_SESSION['sessionuserid'])) or output_error('Query failed');
        $row = mysqli_fetch_assoc($result);
        $user_id = $row['user_id'];
        $contact_id = $row['user_contact'];
        $user_email = (string) $row['user_email'];

        // look for contact
        $query = "SELECT id FROM contacts WHERE id = ?";
        $result = db_q($query, array((string) $contact_id)) or output_error('Query failed');

        // Only write the tax fields the form submitted.
        $pg_tax_columns = pg_my_account_profile_tax_columns($pg_controls,
            $liveform->field_in_session('tax_number') || $liveform->field_in_session('tax_office'),
            array(
                'tax_number' => $liveform->get_field_value('tax_number'),
                'tax_office' => $liveform->get_field_value('tax_office')));
        $sql_profile_tax = '';
        $sql_profile_tax_insert = '';
        foreach ($pg_tax_columns as $pg_column => $pg_value) {
            $sql_profile_tax .= $pg_column . " = '" . escape($pg_value) . "',";
            $sql_profile_tax_insert .= ', ' . $pg_column . ' = ?';
        }

        // The columns this post writes: the fields the default screen or a
        // custom layout sent, and for a widget only the controls it drew.
        $pg_columns = pg_my_account_profile_columns($pg_controls, array_keys($_POST));
        $sql_profile_set = '';
        foreach ($pg_columns as $pg_column) {
            if ($pg_column !== 'timezone') {
                $sql_profile_set .= $pg_column . " = '" . escape($liveform->get_field_value($pg_column)) . "',\n";
            }
        }

        // if a contact was found, update contact
        if (mysqli_num_rows($result) > 0) {
            $audit_before = pg_audit_fetch('contacts', (int) $contact_id);
            $query = "UPDATE contacts
                     SET
                        $sql_profile_set
                        $sql_profile_tax
                        user = $user_id,
                        timestamp = UNIX_TIMESTAMP()
                     WHERE id = $contact_id";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed');
            pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);

        // else a contact was not found, so create contact
        } else {
            // The tax columns go in too: a member without a contact (one an
            // administrator created) typed them on this first save. The
            // contact carries the account's address, so the contact list and
            // the campaigns know it, with the opt-in the address already has
            // (a refusal on any of them wins; the column's default would opt
            // it in unasked).
            $pg_address = ($user_email !== '')
                ? db_item(
                    "SELECT
                        SUM(CASE WHEN " . pg_contact_refused_sql() . " THEN 1 ELSE 0 END) AS refused,
                        SUM(CASE WHEN opt_in = '1' THEN 1 ELSE 0 END) AS opted_in
                    FROM contacts
                    WHERE " . pg_email_address_sql('email_address', $user_email))
                : array();
            $pg_opt_in = pg_my_account_profile_new_contact_opt_in($pg_address['refused'] ?? 0, $pg_address['opted_in'] ?? 0);

            $query = "INSERT INTO contacts SET
                        email_address = ?,
                        " . implode(' = ?, ', array_keys($pg_opt_in)) . " = ?,
                        salutation = ?,
                        first_name = ?,
                        last_name = ?,
                        suffix = ?,
                        company = ?,
                        title = ?,
                        business_address_1 = ?,
                        business_address_2 = ?,
                        business_city = ?,
                        business_state = ?,
                        business_zip_code = ?,
                        business_phone = ?,
                        business_fax = ?,
                        business_country = ?,
                        home_phone = ?,
                        mobile_phone = ?,
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()
                        $sql_profile_tax_insert";
            $result = db_q($query, array_merge(array($user_email), array_values($pg_opt_in), array((string) ($liveform->get_field_value('salutation')), (string) ($liveform->get_field_value('first_name')), (string) ($liveform->get_field_value('last_name')), (string) ($liveform->get_field_value('suffix')), (string) ($liveform->get_field_value('company')), (string) ($liveform->get_field_value('title')), (string) ($liveform->get_field_value('business_address_1')), (string) ($liveform->get_field_value('business_address_2')), (string) ($liveform->get_field_value('business_city')), (string) ($liveform->get_field_value('business_state')), (string) ($liveform->get_field_value('business_zip_code')), (string) ($liveform->get_field_value('business_phone')), (string) ($liveform->get_field_value('business_fax')), (string) ($liveform->get_field_value('business_country')), (string) ($liveform->get_field_value('home_phone')), (string) ($liveform->get_field_value('mobile_phone')), (string) $user_id), array_values($pg_tax_columns))) or output_error('Query failed');

            // get contact id so we can connect user to contact
            $contact_id = mysqli_insert_id(db::$con);
            pg_audit_site_record('create', 'contacts', (int) $contact_id);
            pg_announce_contact_created($contact_id, $user_email);

            // assign contact to the registration contact group when it exists
            // and is not filled by rules (pg_audience_hand_sql()), announcing the join
            pg_audience_door_join($contact_id, (int) REGISTRATION_CONTACT_GROUP_ID);
        }

        $sql_timezone = "";

        // If this PHP version supports user timezones, then save timezone in database.
        if ((version_compare(PHP_VERSION, '5.2.0', '>=') == true) && in_array('timezone', $pg_columns, true)) {
            $sql_timezone = ", timezone = '" . escape($liveform->get_field_value('timezone')) . "'";
        }

        // update user
        $query =
            "UPDATE user
            SET
                user_contact = '$contact_id'
                $sql_timezone
            WHERE user_id = '" . $user_id . "'";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed');

        log_activity(pg_log_lang(array('string' => 'user ({var:1}) updated account', 'vars' => array($_SESSION['sessionusername']))), $_SESSION['sessionusername']);
        
        // remove liveform because software does not need it anymore
        $liveform->remove_form('my_account_profile');

        if ($pg_return_to !== '') {
            go(pg_sw_account_done(lang('Your profile has been updated.'), ($_POST['send_to'] ?? ''), $pg_return_to, 'my_account_profile'));
        }

        $my_account->add_notice(lang('Your profile has been updated.'));

        go(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));

    // else an error does exist
    } else {
        // send user back to previous form
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $my_account_profile_path);
    }
}