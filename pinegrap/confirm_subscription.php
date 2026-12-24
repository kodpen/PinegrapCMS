<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the link a double opt-in form mails
 * (includes/fn/form_subscription.php). Opening the link changes nothing: mail
 * scanners and link previews open links on their own. The page shows a button,
 * and only its POST, with the form token and the same signed values, adds the
 * contact to the group.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

// A personal answer: never kept by a cache, never indexed, and the signed
// address is not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$pg_fs_post = (isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST'));

if ($pg_fs_post) {
    validate_token_field();
}

$pg_fs_link = pg_fs_parse($pg_fs_post ? $_POST : $_GET);
$pg_fs_state = 'invalid';
$pg_fs_email = '';
$pg_fs_contact_id = 0;

// The link is checked against the contact's address as it is now and a group
// that still exists; a deleted contact or group leaves nothing to confirm. A
// contact merged into another since the mail went out is the one that stayed,
// as long as that one has the signed address.
if (($pg_fs_link !== null) && (pg_fs_group($pg_fs_link['g']) !== null)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
    $pg_fs_contact_id = pg_contact_merged_into($pg_fs_link['c']);
    $pg_fs_email = pg_fs_contact_email($pg_fs_contact_id);
    $pg_fs_expected = pg_fs_token($pg_fs_link['c'], $pg_fs_link['g'], $pg_fs_email, $pg_fs_link['t'], pg_fs_key());
    $pg_fs_state = pg_fs_link_state(
        $pg_fs_link,
        $pg_fs_expected,
        time(),
        ($pg_fs_expected !== '') && pg_fs_is_member($pg_fs_contact_id, $pg_fs_link['g']));
}

if ($pg_fs_post && ($pg_fs_state === 'confirm')) {
    $pg_fs_state = pg_fs_confirm($pg_fs_contact_id, $pg_fs_link['g'], $pg_fs_email) ? 'confirmed' : 'failed';

    // The double opt-in's yes is the person's own act: the browser that
    // allowed marketing cookies is tied to the contact of the signed link.
    if ($pg_fs_state === 'confirmed') {
        pg_lead_tie('newsletter', (int) $pg_fs_contact_id, (int) $pg_fs_link['g']);
    }
}

switch ($pg_fs_state) {
    case 'confirm':
        $pg_fs_message = lang('Press the button below to confirm your subscription.');
        break;

    case 'confirmed':
        $pg_fs_message = lang('Your subscription is confirmed. Thank you.');
        break;

    case 'member':
        $pg_fs_message = lang('You are already subscribed.');
        break;

    case 'expired':
        $pg_fs_message = lang('This link has expired. Submit the form again to get a new one.');
        break;

    case 'failed':
        $pg_fs_message = lang('Your confirmation could not be saved. Please try again.');
        break;

    default:
        $pg_fs_message = lang('This link cannot be used. Open the whole link from the e-mail, or submit the form again.');
}

$pg_fs_content = '<p>' . h($pg_fs_message) . '</p>';

// Confirming one group does not undo "unsubscribe from all" (pg_fs_confirm()),
// so the address owner is told why the group's mail will not come yet.
if ((($pg_fs_state === 'confirmed') || ($pg_fs_state === 'member')) && pg_fs_global_opt_out($pg_fs_contact_id)) {
    $pg_fs_content .= '<p>' . h(lang('All e-mails from this site are turned off for this address. Turn them back on in your e-mail preferences to receive this list.')) . '</p>';
}

if (($pg_fs_state === 'confirm') || ($pg_fs_state === 'failed')) {
    $pg_fs_content .=
        '<form method="post" action="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/confirm_subscription.php') . '" class="mt-5">'
        . get_token_field()
        . '<input type="hidden" name="c" value="' . h((string) $pg_fs_link['c']) . '"/>'
        . '<input type="hidden" name="g" value="' . h((string) $pg_fs_link['g']) . '"/>'
        . '<input type="hidden" name="t" value="' . h((string) $pg_fs_link['t']) . '"/>'
        . '<input type="hidden" name="s" value="' . h($pg_fs_link['s']) . '"/>'
        . '<button type="submit" class="btn btn-solid theme-primary">' . h(lang('Confirm my subscription')) . '</button>'
        . '</form>';
} else {
    $pg_fs_content .= pg_mail_link_way_on_html();
}

print output_header_secure(array('title' => lang('Confirm your subscription')))
    . pg_secure_card('bi-envelope-check', lang('Confirm your subscription'), $pg_fs_content)
    . output_footer_secure();
