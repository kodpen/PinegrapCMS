<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the link in a payer's e-mail
 * (includes/fn/form_paid_link.php). Opening the link changes nothing: mail
 * scanners and link previews open links on their own. The page asks for the
 * sign-in, then shows a button, and only its POST, with the form token and
 * the same signed values, gives the account what the paid form gives.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php'); // pg_sign_in_refused()
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_paid_link.php');

// A personal answer: never kept by a cache, never indexed, and the signed
// address is not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$pg_pl_post = (isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST'));

if ($pg_pl_post) {
    validate_token_field();
}

$pg_pl_link = pg_form_paid_link_parse($pg_pl_post ? $_POST : $_GET);
$pg_pl_viewer = pg_form_paid_link_viewer($_SESSION, pg_session_signed_in(), defined('USER_ID') ? USER_ID : 0);
$pg_pl_gift = (($pg_pl_link !== null) && $pg_pl_viewer['proven']) ? pg_form_account_fee_gift($pg_pl_link['f']) : array();
$pg_pl_state = pg_form_paid_link_state($pg_pl_link, $pg_pl_gift, $pg_pl_viewer, pg_encryption_key_own());

if ($pg_pl_post && ($pg_pl_state === 'give')) {
    if (pg_form_paid_link_give($pg_pl_gift)) {
        $pg_pl_state = 'done';
    } else {
        // Given by another press meanwhile, or the payment went back.
        $pg_pl_state = pg_form_paid_link_state($pg_pl_link, pg_form_account_fee_gift($pg_pl_link['f']), $pg_pl_viewer, pg_encryption_key_own());
    }
}

$pg_pl_button = '';

switch ($pg_pl_state) {
    case 'sign_in':
    case 'sign_out':
        $pg_pl_back = pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/open_paid_form.php?f=' . $pg_pl_link['f'] . '&s=' . $pg_pl_link['s']);

        // The sign-in leads back here before any page of its own.
        pg_sign_in_refused($pg_pl_back);

        if ($pg_pl_state === 'sign_in') {
            $pg_pl_message = lang('Sign in to the account this e-mail was sent to. Your form is opened there.');
            $pg_pl_url = pg_sw_sign_in_url($pg_pl_back, pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', $pg_pl_back)), 'login', true);
            $pg_pl_label = lang('Sign In');
        } else {
            $pg_pl_message = lang('Sign out, then sign in again to the account this e-mail was sent to. Your form is opened there.');
            $pg_pl_url = pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/logout.php', $pg_pl_back));
            $pg_pl_label = lang('Logout');
        }

        $pg_pl_button = '<a href="' . h($pg_pl_url) . '" class="pg-button pg-button-fill mt-5">' . h($pg_pl_label) . '</a>';
        break;

    case 'give':
        $pg_pl_message = lang('Your form is paid. Press the button below to open what it gives for your account.')
            . (pg_form_gives_has_days($pg_pl_gift['wait']) ? ' ' . lang('The days of your access have not begun yet: they count from the day you open it.') : '');
        $pg_pl_button =
            '<form method="post" action="' . h(pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/open_paid_form.php')) . '" class="mt-5">'
            . get_token_field()
            . '<input type="hidden" name="f" value="' . h((string) $pg_pl_link['f']) . '"/>'
            . '<input type="hidden" name="s" value="' . h($pg_pl_link['s']) . '"/>'
            . '<button type="submit" class="pg-button pg-button-fill">' . h(lang('Open it for my account')) . '</button>'
            . '</form>';
        break;

    case 'done':
        $pg_pl_message = lang('What your form gives is now open for your account.');
        break;

    case 'given':
        $pg_pl_message = lang('Your account was already given what your form gives.');
        break;

    case 'broken':
        $pg_pl_message = lang('Your form could not be opened for your account completely. Please contact us.');
        break;

    default:
        $pg_pl_message = lang('This link gives nothing here. If something is missing from your account, please contact us.');
}

// The start page the form names, once it is open; the home page otherwise.
$pg_pl_page = '';

if ($pg_pl_state === 'done') {
    $pg_pl_page = (string) get_page_name((int) (($pg_pl_gift['wait']['folder_page'] ?? 0) ?: ($pg_pl_gift['wait']['member_page'] ?? 0)));
}

$pg_pl_content = '<p>' . h($pg_pl_message) . '</p>' . (($pg_pl_button !== '')
    ? $pg_pl_button
    : pg_mail_link_way_on_html(($pg_pl_page !== '') ? PATH . encode_url_path($pg_pl_page) : '', ($pg_pl_page !== '') ? lang('Continue') : ''));

// Only a link that holds says that the form is paid.
$pg_pl_title = in_array($pg_pl_state, array('sign_in', 'sign_out', 'refused'), true) ? lang('Your form') : lang('Your form is paid');

print output_header_secure(array('title' => $pg_pl_title))
    . pg_secure_card('bi-envelope-check', $pg_pl_title, $pg_pl_content)
    . output_footer_secure();
