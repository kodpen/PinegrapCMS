<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name Pinegrap.
 * The final LiveSite update (2019) has been integrated into Pinegrap.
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

    // A field sent as a list is refused and the others stay as typed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_lists.php');
    pg_request_take_fields($liveform);

    // A designed page (the account_profile widget) names itself in
    // return_to and lists the controls it drew in pg_controls: only those
    // are required and written, the rest of the contact stays as it is.
    pg_widget_load('account');
    $pg_return_to = pg_sw_return_to();
    $pg_controls  = pg_sw_posted_controls();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/member_profile.php');
    $pg_profile_ok = pg_member_profile_check($liveform, $pg_controls);

    // A country or a state the form does not offer comes back to be chosen.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_places.php');
    pg_address_liveform_places($liveform, 'business_');
    $pg_profile_ok = $pg_profile_ok && !$liveform->check_form_errors();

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
    if ($pg_profile_ok) {
        // The account is the session's user id, the one pg_session_signed_in()
        // checked above. The username in the session is the one of the sign-in
        // and goes stale when the address (and with it the username) changes on
        // another device; it may then name no account, or the one that took
        // the old username since.
        if (pg_member_profile_save($liveform, (int) $_SESSION['sessionuserid'], $pg_controls, array_keys($_POST)) <= 0) {
            output_error('Query failed');
        }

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