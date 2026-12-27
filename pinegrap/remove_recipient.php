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
pg_widget_load('account');

// if user is not logged in, send user to registration entrance screen to login or register
if (pg_session_signed_in() == false) {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/registration_entrance.php?send_to=' . urlencode(get_request_uri()));
    exit();
}

// Opening the link only asks: the address goes with the question's POST,
// which carries the session token.
$pg_posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

if ($pg_posted) {
    validate_token_field();
}

// Stop on "not found" when the id is missing, unknown or sent as an array
// (?id[]=x): escape() fails on an array with an error page.
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM address_book WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// check to see if recipient exists
$query = "SELECT id FROM address_book WHERE id = ?";
$result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');

// if recipient does not exist, output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The signed-in account, by the session's id, in order to see if it has
// access to remove the recipient (the session's username goes stale on a
// rename in another browser)
$user_id = pg_session_user_id($_SESSION);

// check to see if user has access to remove this recipient; $user_id is a
// database id and stays inline as it was
$query = "SELECT id, ship_to_name, first_name, last_name, company, address_1, city FROM address_book WHERE id = ? AND user = $user_id";
$result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');

// if recipient does not have access to remove recipient, output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('That address is not in your address book.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 403);
}

$pg_recipient = mysqli_fetch_assoc($result);
$pg_label = pg_address_book_label($pg_recipient);

// The subscriptions delivered there go back to their first order's address.
$pg_left = pg_subscription_address_book_left_text(pg_subscription_address_book_uses(array($pg_recipient), $user_id)[0]);

// The address book widget's remove link names the page it came from.
$pg_send_to = pg_safe_redirect_path((string) (is_scalar($_GET['send_to'] ?? null) ? $_GET['send_to'] : ''), '/__none__');
$pg_back = ($pg_send_to !== '/__none__') ? $pg_send_to : pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY);

if (!$pg_posted) {
    $pg_action = pg_address_book_remove_url(PATH . SOFTWARE_DIRECTORY, $id, ($pg_send_to !== '/__none__') ? $pg_send_to : '');

    print output_header_secure(array('title' => lang('Remove this address?')))
        . pg_secure_card('bi-trash', lang('Remove this address?'), pg_address_book_remove_question($pg_action, $pg_label, $pg_back, $pg_left))
        . output_footer_secure();
    exit();
}

// remove recipient from address book
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_book.php');
pg_address_book_delete($id, $user_id) or output_error('Query failed.');

// The page the member goes back to says which address went: the address book
// widget prints its own form's notice, My Account the other one.
$pg_form = new liveform(($pg_send_to !== '/__none__') ? 'update_address_book' : 'my_account');
$pg_form->add_notice(h(lang(array('string' => '{var:1} was removed from your address book.', 'vars' => array($pg_label))) . $pg_left));

go($pg_back);
