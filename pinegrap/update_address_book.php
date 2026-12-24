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
    print get_update_address_book_screen();

// else user has completed form, so process form
} else {

    validate_token_field();

    // The page, the widget, the recipient and the return path each post one
    // value; one sent as a list counts as not given, where a cast would log
    // "Array to string conversion" or pick the recipient with id 1.
    pg_request_single_values(array('page_id', 'pg_widget_id', 'id', 'send_to'));

    // get address type value for page, so we know if it was enabled or not
    $query = "SELECT address_type FROM update_address_book_pages WHERE page_id = ?";
    $result = db_q($query, array((string) ($_POST['page_id'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $address_type = is_array($row) ? $row['address_type'] : 0;

    $liveform = new liveform('update_address_book');

    $liveform->add_fields_to_session();

    // The salutation is one of the pick list's values or none.
    pg_liveform_salutation_values($liveform, array('salutation'));

    // A designed page (the address_book widget) names itself in return_to
    // and lists the controls it drew in pg_controls: only those are required
    // and written. Its own switch says whether the address type is asked.
    $pg_return_to = pg_sw_return_to();
    $pg_controls  = pg_sw_posted_controls();
    if ($pg_return_to !== '') {
        $pg_widget_cfg = pg_sw_widget_cfg((int) ($_POST['pg_widget_id'] ?? 0), 'address_book');
        $address_type  = (is_array($pg_widget_cfg) && !empty($pg_widget_cfg['address_type'])) ? 1 : 0;
    }

    $liveform->validate_required_field('ship_to_name', lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Ship to Name')))));
    foreach (array(
        'first_name' => lang('First Name is required.'),
        'last_name'  => lang('Last Name is required.'),
        'address_1'  => lang('Address 1 is required.'),
        'city'       => lang('City is required.'),
        'country'    => lang('Country is required.')) as $pg_field => $pg_message) {
        if (pg_sw_posted_control($pg_controls, $pg_field)) {
            $liveform->validate_required_field($pg_field, $pg_message);
        }
    }

    // A text longer than its column would lose its end in the database.
    pg_address_liveform_lengths($liveform);

    // If a country has been selected and then determine if state and zip code are required.
    if ($liveform->get('country')) {

        // If there is a state in this system for the selected country, then require state.
        if (db(
            "SELECT states.id FROM states
            LEFT JOIN countries ON countries.id = states.country_id
            WHERE countries.code = '" . e($liveform->get('country')) . "'
            LIMIT 1")
        ) {
            if (pg_sw_posted_control($pg_controls, 'state')) {
                $liveform->validate_required_field('state', lang('State/Province is required.'));
            }
        }

        // If this country requires a zip code, then require it.
        if (
            db(
                "SELECT zip_code_required FROM countries
                WHERE code = '" . e($liveform->get('country')) . "'")
        ) {
            if (pg_sw_posted_control($pg_controls, 'zip_code')) {
                $liveform->validate_required_field('zip_code', lang('Zip/Postal Code is required.'));
            }
        }
    }
    
    // if this page has the address type field enabled, then require the field
    if ($address_type == 1) {
        $liveform->validate_required_field('address_type', lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Address Type')))));
    }

    // The signed-in account, by the session's id: the session's username
    // goes stale when the account is renamed in another browser.
    $user_id = pg_session_user_id($_SESSION);

    // check to see if ship to name is already in use
    $query = "SELECT id FROM address_book WHERE (user = ?) AND (id != ?) AND (ship_to_name = ?)";
    $result = db_q($query, array(
        (string) $user_id,
        (string) (int) ($_POST['id'] ?? 0),
        (string) $liveform->get_field_value('ship_to_name'))) or output_error('Query failed.');
    if (mysqli_num_rows($result) > 0) {
        $liveform->mark_error('ship_to_name', lang('That ship to name is already in use. Please enter a different ship to name.'));
        $liveform->assign_field_value('ship_to_name', '');
    }
    
    // get update address book page, if one exists
    // (a page in the Recycle Bin keeps its type and is not counted)
    // A visitor kept off the site's pages (maintenance mode) comes back to
    // the default screen, which get_*_screen() draws for them.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('update address book');

    // if there is a update address book page, prepare path with page name
    if ($row !== null) {
        $update_address_book_path = PATH . encode_url_path(get_page_name($row['page_id']));
        
    // else there is not a update address book, so prepare default path
    } else {
        $update_address_book_path = PATH . SOFTWARE_DIRECTORY . '/update_address_book.php';
    }
    if ($pg_return_to !== '') {
        $update_address_book_path = strtok($pg_return_to, '?');
    }

    // if an error does not exist
    if ($liveform->check_form_errors() == false) {
        // if an id was supplied, then update current recipient in address book
        if (!empty($_POST['id'])) {
            $sql_address_type = "";
            $sql_address_type_values = array();
            
            // if the address type field is enabled, then update address type in address book
            if ($address_type == 1) {
                $sql_address_type = "address_type = ?,";
                $sql_address_type_values = array((string) $liveform->get_field_value('address_type'));
            }
            
            // Every column for the legacy screen; for a widget, the ones it drew.
            $sql_address_book_set = '';
            $sql_address_book_set_values = array();
            foreach (array('salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2',
                'city', 'state', 'zip_code', 'country', 'phone_number') as $pg_column) {
                if (pg_sw_posted_control($pg_controls, $pg_column)) {
                    $sql_address_book_set .= $pg_column . " = ?,\n";
                    $sql_address_book_set_values[] = (string) $liveform->get_field_value($pg_column);
                }
            }

            $query = "UPDATE address_book SET
                        $sql_address_book_set
                        $sql_address_type
                        ship_to_name = ?
                     WHERE id = ? AND user = ?";
            $result = db_q($query, array_merge(
                $sql_address_book_set_values,
                $sql_address_type_values,
                array((string) $liveform->get_field_value('ship_to_name'), (string) (int) $_POST['id'], (string) $user_id))) or output_error('Query failed.');

        // else an id was not supplied, so create new recipient in address book
        } else {
            $query = "INSERT INTO address_book (
                        user,
                        ship_to_name,
                        salutation,
                        first_name,
                        last_name,
                        company,
                        address_1,
                        address_2,
                        city,
                        state,
                        zip_code,
                        country,
                        address_type,
                        phone_number)
                     VALUES (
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
                        ?)";
            $result = db_q($query, array(
                (string) $user_id,
                (string) $liveform->get_field_value('ship_to_name'),
                (string) $liveform->get_field_value('salutation'),
                (string) $liveform->get_field_value('first_name'),
                (string) $liveform->get_field_value('last_name'),
                (string) $liveform->get_field_value('company'),
                (string) $liveform->get_field_value('address_1'),
                (string) $liveform->get_field_value('address_2'),
                (string) $liveform->get_field_value('city'),
                (string) $liveform->get_field_value('state'),
                (string) $liveform->get_field_value('zip_code'),
                (string) $liveform->get_field_value('country'),
                (string) $liveform->get_field_value('address_type'),
                (string) $liveform->get_field_value('phone_number'))) or output_error('Query failed.');
        }
        
        // add recipient to session so that ship to name appears in ship to pick lists
        add_recipient($liveform->get_field_value('ship_to_name'));

        // remove liveform because software does not need it anymore
        $liveform->remove_form('update_address_book');

        // The widget lists the recipients itself, so it comes back to itself
        // (or goes where it was told) with a word that the save went through.
        // The word is left on the liveform the destination prints, as
        // pg_sw_account_done() does: the widget's own form back here,
        // 'my_account' away from it.
        if ($pg_return_to !== '') {
            $pg_send_to = pg_safe_redirect_path((string) ($_POST['send_to'] ?? ''), '/__none__');
            $pg_done = new liveform(($pg_send_to !== '/__none__') ? 'my_account' : 'update_address_book');
            $pg_done->add_notice(lang('The address book has been updated.'));
            go(($pg_send_to !== '/__none__') ? $pg_send_to : $pg_return_to);
        }

        go(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));

    // else an error does exist
    } else {
        // send user back to previous form
        // A designed page keeps the page to go to after the next try.
        $pg_send_to = ($pg_return_to !== '') ? pg_safe_redirect_path((string) ($_POST['send_to'] ?? ''), '/__none__') : '/__none__';
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $update_address_book_path . '?id=' . (int) ($_POST['id'] ?? 0)
            . (($pg_send_to !== '/__none__') ? '&send_to=' . urlencode($pg_send_to) : ''));
    }
}