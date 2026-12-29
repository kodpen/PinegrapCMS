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

    // A field sent as a list is refused and the others stay as typed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_lists.php');
    pg_request_take_fields($liveform);

    // A designed page (the address_book widget) names itself in return_to
    // and lists the controls it drew in pg_controls: only those are required
    // and written. Its own switch says whether the address type is asked.
    pg_widget_load('account');
    $pg_return_to = pg_sw_return_to();
    $pg_controls  = pg_sw_posted_controls();
    if ($pg_return_to !== '') {
        $pg_widget_cfg = pg_sw_widget_cfg((int) ($_POST['pg_widget_id'] ?? 0), 'address_book');
        $address_type  = (is_array($pg_widget_cfg) && !empty($pg_widget_cfg['address_type'])) ? 1 : 0;
    }

    // The signed-in account, by the session's id: the session's username
    // goes stale when the account is renamed in another browser.
    $user_id = pg_session_user_id($_SESSION);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_book.php');
    $pg_address_id = (int) ($_POST['id'] ?? 0);
    $pg_address_ok = pg_address_book_check($liveform, $pg_controls, $user_id, $pg_address_id, $address_type);

    // A country, a state or an address type the form does not offer comes
    // back to be chosen.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_places.php');
    pg_address_liveform_places($liveform);
    $pg_address_ok = $pg_address_ok && !$liveform->check_form_errors();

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

    if ($pg_address_ok) {
        if (pg_address_book_save($liveform, $pg_controls, $user_id, $pg_address_id, $address_type) <= 0) {
            output_error('Query failed.');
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