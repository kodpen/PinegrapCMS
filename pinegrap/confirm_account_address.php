<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the two links of the e-mail to a member's new address
 * (includes/fn/account_address_link.php): one makes it the address of the
 * account, the other ends the request. Opening the page changes nothing, as
 * mail scanners open links; its button does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_link.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

// A personal answer: never kept by a cache, never indexed, and the link is
// not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$pg_aa_post = (isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST'));

if ($pg_aa_post) {
    validate_token_field();
}

$pg_aa_token = pg_link_request_token_in($pg_aa_post ? $_POST : $_GET);
$pg_aa_row = pg_email_confirmation_by_token('address', $pg_aa_token);
$pg_aa_state = pg_link_request_state($pg_aa_row, $pg_aa_token, time());

if (($pg_aa_state === 'confirm') && (pg_account_address_of_request($pg_aa_row) === null)) {
    $pg_aa_state = 'invalid';
}

if ($pg_aa_post && ($pg_aa_state === 'confirm')) {
    $pg_aa_state = pg_account_address_confirm($pg_aa_row, $pg_aa_token) ? 'confirmed' : 'invalid';
} elseif ($pg_aa_post && ($pg_aa_state === 'refuse')) {
    $pg_aa_state = 'invalid';

    if (pg_link_request_claim('email_confirmations', $pg_aa_row['id'], $pg_aa_token)) {
        pg_link_request_forget('email_confirmations', $pg_aa_row['id']);
        $pg_aa_state = 'refused';
    }
}

$pg_aa_button = function ($label) use ($pg_aa_token) {
    return '
            <form action="' . h(pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/confirm_account_address.php')) . '" method="post">
                ' . get_token_field() . '
                <input type="hidden" name="t" value="' . h($pg_aa_token) . '">
                <button type="submit" class="pg-button pg-button-fill w-100">' . h($label) . '</button>
            </form>';
};

switch ($pg_aa_state) {
    case 'confirm':
        $pg_aa_content = '<p>' . h(lang(array(
            'string' => 'Press the button to make {var:1} the e-mail address of your account.',
            'vars'   => array((string) ($pg_aa_row['data']['address'] ?? $pg_aa_row['email']))))) . '</p>'
            . $pg_aa_button(lang('Confirm my new e-mail address'));
        break;

    case 'refuse':
        $pg_aa_content = '<p>' . h(lang('Somebody asked to use your e-mail address for their account. If that was not you, end the request here.')) . '</p>'
            . $pg_aa_button(lang('This was not me'));
        break;

    case 'confirmed':
        $pg_aa_content = '<p>' . h(lang('The e-mail address of your account is changed.')) . '</p>' . pg_mail_link_way_on_html();
        break;

    case 'refused':
        $pg_aa_content = '<p>' . h(lang('The request is ended. Nothing was changed.')) . '</p>' . pg_mail_link_way_on_html();
        break;

    // One sentence whatever the reason: it never tells whose an address is.
    default:
        $pg_aa_content = '<p>' . h(lang('This link cannot be used any more. Open the whole link from the newest e-mail, or save the new address again.')) . '</p>' . pg_mail_link_way_on_html();
}

$pg_aa_title = lang('Confirm your new e-mail address');

print output_header_secure(array('title' => $pg_aa_title))
    . pg_secure_card('bi-envelope-check', $pg_aa_title, $pg_aa_content)
    . output_footer_secure();
