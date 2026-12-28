<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the two links of a sign-up's e-mail
 * (includes/fn/email_confirmation.php): one shows what was entered on the
 * form, to be corrected, and opens the account with what stands there at the
 * button and a password chosen here, the other ends the request. Opening the
 * page changes nothing, as mail scanners open links; its button does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

// A personal answer: never kept by a cache, never indexed, and the link is
// not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$pg_su_post = (isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST'));

if ($pg_su_post) {
    validate_token_field();
    check_banned_ip_addresses('register');
}

$pg_su_token = pg_link_request_token_in($pg_su_post ? $_POST : $_GET);
$pg_su_row = pg_email_confirmation_by_token('sign_up', $pg_su_token);
$pg_su_state = pg_link_request_state($pg_su_row, $pg_su_token, time());
$pg_su_form = new liveform('sign_up_confirmation');

// The address got an account since: the link is as good as a used one.
if (($pg_su_state === 'confirm') && pg_link_request_address_known($pg_su_row['email'])) {
    $pg_su_state = 'invalid';
}

// A username nobody typed is asked for only when the one made from the
// address is taken; a typed one is shown with the rest and checked at the
// button.
$pg_su_ask_username = ($pg_su_state === 'confirm') && ((string) ($pg_su_row['data']['username'] ?? '') === '') && pg_sign_up_username_taken($pg_su_row);

if ($pg_su_post && ($pg_su_state === 'refuse')) {
    $pg_su_state = pg_sign_up_refuse($pg_su_row, $pg_su_token) ? 'refused' : 'invalid';
}

if ($pg_su_post && ($pg_su_state === 'confirm')) {
    $pg_su_form->remove();
    $pg_su_form->add_fields_to_session();

    if (pg_sign_up_fields_ok($pg_su_row, $pg_su_form, $pg_su_ask_username)) {
        $pg_su_done = pg_sign_up_confirm($pg_su_row, $pg_su_token, $pg_su_form);

        if ($pg_su_done['ok']) {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_sign_up_done($pg_su_done, new liveform('register'), $pg_su_row['data']));
            exit();
        }

        $pg_su_state = 'invalid';
    }
}

$pg_su_title = lang('Your account');
$pg_su_content = '';
$pg_su_hidden = '
    ' . get_token_field() . '
    <input type="hidden" name="t" value="' . h($pg_su_token) . '">';
$pg_su_action = h(pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/confirm_sign_up.php'));

switch ($pg_su_state) {
    case 'confirm':
        if (!$pg_su_post) {
            foreach (pg_sign_up_entered($pg_su_row) + array('remember_me' => empty($pg_su_row['data']['remember']) ? '' : '1') as $pg_su_field => $pg_su_value) {
                $pg_su_form->assign_field_value($pg_su_field, $pg_su_value);
            }
        }

        $pg_su_content = $pg_su_form->get_messages() . '<p>' . h(lang('Check what was entered, choose a password and open your account.')) . '</p>
            <form action="' . $pg_su_action . '" method="post">' . $pg_su_hidden
            . pg_sign_up_fields_html($pg_su_row, $pg_su_form, $pg_su_ask_username) . '
                <button type="submit" class="pg-button pg-button-fill w-100">' . h(lang('Open the account')) . '</button>
            </form>';
        break;

    case 'refuse':
        $pg_su_content = '<p>' . h(lang('Somebody asked to open an account with your e-mail address. If that was not you, end the request here.')) . '</p>
            <form action="' . $pg_su_action . '" method="post">' . $pg_su_hidden . '
                <button type="submit" class="pg-button pg-button-fill w-100">' . h(lang('This was not me')) . '</button>
            </form>';
        break;

    case 'refused':
        $pg_su_content = '<p>' . h(lang('The request is ended. Nothing was changed.')) . '</p>' . pg_mail_link_way_on_html();
        break;

    // One sentence whatever the reason.
    default:
        $pg_su_content = '<p>' . h(lang('This link cannot be used any more. Open the whole link from the newest e-mail, or fill in the sign-up form again.')) . '</p>' . pg_mail_link_way_on_html();
}

$pg_su_form->remove();

print output_header_secure(array('title' => $pg_su_title))
    . pg_secure_card('bi-person-plus', $pg_su_title, $pg_su_content)
    . output_footer_secure();
