<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the link the e-mail preferences page mails to a new
 * address typed by a visitor who is not signed in
 * (includes/fn/email_address_proof.php). Opening the link changes nothing:
 * mail scanners and link previews open links on their own. The page shows
 * both addresses and a button, and only its POST, with the form token and the
 * same signed values, gives every contact of the old address the new one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();

// A personal answer: never kept by a cache, never indexed, and the signed
// addresses are not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$pg_eap_post = (isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST'));

if ($pg_eap_post) {
    validate_token_field();
}

$pg_eap_link = pg_eap_parse($pg_eap_post ? $_POST : $_GET);
$pg_eap_state = 'invalid';

if ($pg_eap_link !== null) {
    $pg_eap_contact_id = pg_eap_link_contact($pg_eap_link);
    $pg_eap_new_taken = pg_eap_contact_count($pg_eap_link['n']) > 0;

    // Whether the contact on the new address got it through this link is
    // asked only when the link has no contact on the old address any more.
    $pg_eap_state = pg_eap_link_state(
        $pg_eap_link,
        pg_eap_link_token($pg_eap_link, pg_fs_key()),
        time(),
        $pg_eap_contact_id,
        $pg_eap_new_taken,
        ($pg_eap_contact_id <= 0) && $pg_eap_new_taken && pg_eap_change_made($pg_eap_link));
}

if ($pg_eap_post && ($pg_eap_state === 'confirm')) {
    $pg_eap_state = pg_eap_confirm($pg_eap_link['o'], $pg_eap_link['n'], $pg_eap_contact_id) ? 'confirmed' : 'failed';
}

$pg_eap_old = ($pg_eap_link !== null) ? $pg_eap_link['o'] : '';
$pg_eap_new = ($pg_eap_link !== null) ? $pg_eap_link['n'] : '';

switch ($pg_eap_state) {
    case 'confirm':
        $pg_eap_message = lang(array(
            'string' => 'Press the button below to receive the e-mails at {var:1} instead of {var:2}.',
            'vars'   => array($pg_eap_new, $pg_eap_old)));
        break;

    case 'confirmed':
        $pg_eap_message = lang(array(
            'string' => 'Your e-mail address is changed. The e-mails now go to {var:1}.',
            'vars'   => array($pg_eap_new)));
        break;

    case 'done':
        $pg_eap_message = lang('This address change is done already.');
        break;

    case 'failed':
        $pg_eap_message = lang('Your new e-mail address could not be saved. Please try again.');
        break;

    // One sentence whatever the reason: it never tells whose an address is.
    default:
        $pg_eap_message = lang('This link cannot be used. Open the whole link from the e-mail, or save the new address on the e-mail preferences page again.');
}

$pg_eap_content = '<p>' . h($pg_eap_message) . '</p>';

// The preferences link of the new address: read here only by whoever opened
// the link mailed to that address, and signed for the contact this link moved.
$pg_eap_preferences_url = '';

if (in_array($pg_eap_state, array('confirmed', 'done'), true)) {
    $pg_eap_preferences_url = pg_email_preferences_url($pg_eap_new, pg_eap_moved_contact($pg_eap_link));
}

if ($pg_eap_preferences_url !== '') {
    $pg_eap_content .= '<p class="mt-5 mb-0"><a href="' . h($pg_eap_preferences_url) . '">' . h(lang('Manage your e-mail preferences')) . '</a></p>';
}

if (($pg_eap_state === 'confirm') || ($pg_eap_state === 'failed')) {
    $pg_eap_content .=
        '<form method="post" action="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/confirm_email_address.php') . '" class="mt-5">'
        . get_token_field()
        . '<input type="hidden" name="o" value="' . h($pg_eap_old) . '"/>'
        . '<input type="hidden" name="n" value="' . h($pg_eap_new) . '"/>'
        . '<input type="hidden" name="t" value="' . h((string) $pg_eap_link['t']) . '"/>'
        . '<input type="hidden" name="s" value="' . h($pg_eap_link['s']) . '"/>'
        . '<button type="submit" class="pg-button pg-button-fill">' . h(lang('Confirm my new e-mail address')) . '</button>'
        . '</form>';
}

print output_header_secure(array('title' => lang('Confirm your new e-mail address')))
    . pg_secure_card('bi-envelope-check', lang('Confirm your new e-mail address'), $pg_eap_content)
    . output_footer_secure();
