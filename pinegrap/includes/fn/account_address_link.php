<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A member's change of their account's e-mail address on a site set not to
 * say whether an address has an account (account_existence.php): the page says
 * one sentence for every address, a free one gets two links, one with an
 * account the note that somebody tried, and the address changes from the page
 * behind the link (confirm_account_address.php). Loaded where it is needed
 * (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');

// One account asks for this many new addresses in a day.
define('PG_ACCOUNT_ADDRESS_LINKS_A_DAY', 10);

/**
 * Whether the address a member typed waits for its link: the setting is on,
 * the member is not staff, and it is another address than the account's.
 *
 * @param mixed $stored the account's address
 * @param mixed $typed
 * @return bool
 */
function pg_account_address_waits($stored, $typed)
{
    return (trim((string) $typed) !== '')
        && !pg_email_address_matches((string) $stored, (string) $typed)
        && pg_account_opening_quiet()
        && pg_email_confirmation_on();
}

/**
 * Asks for the change. Nothing about the address is looked up before the
 * answer went out, so neither its words nor its time tell whether it has an
 * account.
 *
 * @param int    $user_id
 * @param string $stored the account's address now
 * @param string $typed
 * @return string the sentence for every address
 */
function pg_account_address_ask($user_id, $stored, $typed)
{
    register_shutdown_function('pg_account_address_send', (int) $user_id, trim((string) $stored), trim((string) $typed), pg_tr_active() ? pg_tr_language() : '');

    return lang('We sent a link to the new address.');
}

/**
 * Whether an address belongs to another account, as its e-mail address or as
 * its username.
 *
 * @param int    $user_id the account that wants it
 * @param string $email
 * @return bool
 */
function pg_account_address_taken($user_id, $email)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM user
        WHERE (user_id != '" . (int) $user_id . "') AND ((" . pg_email_address_sql('user_email', $email) . ") OR (" . pg_email_address_sql('user_username', $email) . "))") > 0;
}

/**
 * Mails the typed address: the two links, or the note that somebody tried.
 * The account's newest request replaces its earlier ones.
 *
 * @param int    $user_id
 * @param string $stored
 * @param string $typed
 * @param string $language of the page, '' for the site's
 * @return void
 */
function pg_account_address_send($user_id, $stored, $typed, $language)
{
    pg_link_request_answer_out();
    pg_link_request_sweep();

    if ((waf_rate_record('user:' . (int) $user_id, 'acc_adr_link', 86400) > PG_ACCOUNT_ADDRESS_LINKS_A_DAY) || !pg_email_confirmation_turn($typed)) {
        return;
    }

    if (pg_account_address_taken($user_id, $typed)) {
        pg_email_confirmation_tried_mail($typed);

        return;
    }

    $token = pg_link_request_token();
    $refuse = pg_link_request_token();

    db_q("DELETE FROM email_confirmations WHERE (kind = 'address') AND (user_id = ?)", array((int) $user_id));

    if (!pg_email_confirmation_save('address', $user_id, $typed, array('address' => $typed, 'from' => $stored, 'language' => $language), $token, $refuse)) {
        return;
    }

    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/confirm_account_address.php?t=';

    pg_email_confirmation_mail($typed, true, function () use ($url, $token, $refuse, $language) {
        return pg_account_address_link_text(pg_email_confirmation_site(), pg_tr_script_url($url . $token, $language), pg_tr_script_url($url . $refuse, $language));
    });
}

/**
 * The subject and the text of the e-mail that carries the two links.
 *
 * @param string $site
 * @param string $confirm_url
 * @param string $refuse_url
 * @return array subject, body
 */
function pg_account_address_link_text($site, $confirm_url, $refuse_url)
{
    return array(
        'subject' => lang('Confirm your new e-mail address'),
        'body'    => implode("\n\n", array(
            lang(array(
                'string' => 'Somebody, probably you, wants to use this e-mail address for their account at {var:1}.',
                'vars'   => array($site))),
            lang('To make it the address of the account, follow the link below and confirm:'),
            $confirm_url,
            lang('If this was not you, follow this link and the request ends:'),
            $refuse_url,
            lang('Nothing changes until the first link is confirmed. Both links stop working after 24 hours.'))) . "\n");
}

/**
 * The account a request may still change: enabled, with the address it had at
 * the request, while nobody else has the new one.
 *
 * @param array $row pg_email_confirmation_by_token()
 * @return array|null user_id, user_email, user_username, user_contact
 */
function pg_account_address_of_request(array $row)
{
    $user = db_item("SELECT user_id, user_email, user_username, user_contact FROM user WHERE (user_id = '" . (int) $row['user_id'] . "')" . pg_user_enabled_sql());

    if (!is_array($user) || !$user) {
        return null;
    }

    // An account may have had no address yet.
    $now = trim((string) $user['user_email']);
    $from = (string) ($row['data']['from'] ?? '');

    if (!(($now === $from) || pg_email_address_matches($now, $from)) || pg_account_address_taken($user['user_id'], $row['email'])) {
        return null;
    }

    return $user;
}

/**
 * The confirmation: writes the new address on the account, its contacts and
 * what follows them. The caller has checked the link.
 *
 * @param array  $row   pg_email_confirmation_by_token()
 * @param string $token
 * @return bool
 */
function pg_account_address_confirm(array $row, $token)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_changed.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    $user = pg_account_address_of_request($row);

    if (($user === null) || !pg_link_request_claim('email_confirmations', $row['id'], $token)) {
        return false;
    }

    $user_id = (int) $user['user_id'];
    $contact_id = (int) $user['user_contact'];
    $old = (string) $user['user_email'];
    $new = pg_email_address_matches((string) ($row['data']['address'] ?? ''), $row['email']) ? (string) $row['data']['address'] : (string) $row['email'];
    $renamed = pg_email_address_matches($old, (string) $user['user_username']);

    // Read before the write, which takes the proof away.
    $was_proven = pg_email_account_proven($user_id);
    $user_before = pg_audit_fetch('user', $user_id);

    if (!db_q("UPDATE user SET " . pg_user_reset_link_clear_sql($new) . " user_email = ?" . ($renamed ? ", user_username = ?" : "") . " WHERE user_id = ?",
        array_merge(array($new), $renamed ? array($new) : array(), array($user_id)))) {
        return false;
    }

    pg_audit_site_record('update', 'user', $user_id, $user_before);

    // The member's own contact, and with a proven address those of the same
    // person, as on the e-mail preferences page.
    $ids = ($contact_id > 0) ? array($contact_id) : array();

    if ($was_proven) {
        $ids = array_unique(array_merge($ids, pg_contacts_going_along(
            (array) db_items("SELECT id, first_name FROM contacts WHERE " . pg_email_address_sql('email_address', $old) . " ORDER BY id"), $contact_id)));
    }

    foreach ($ids as $id) {
        $contact_before = pg_audit_fetch('contacts', $id);
        db_q("UPDATE contacts SET email_address = ?, user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?", array($new, $user_id, (int) $id));
        pg_audit_site_record('update', 'contacts', $id, $contact_before);
    }

    pg_email_move_bookings($user_id, $old, $new);
    pg_email_move_waiting_mail($old, $new);

    $own_session = (pg_confirm_address_session_user() === $user_id);

    if ($renamed && $own_session) {
        $_SESSION['sessionusername'] = $new;
    }

    pg_account_address_changed($user_id, $old, $new, $was_proven);

    // The link shows who reads the mailbox. That this is the account's own
    // person shows only the session that asked, so elsewhere the address
    // waits for its proof as every new one does.
    if ($own_session) {
        pg_user_email_verified_stamp($user_id);
    }

    if ($contact_id > 0) {
        pg_email_keep_opt_out($contact_id, $new, true);
    }

    pg_link_request_forget('email_confirmations', $row['id']);
    log_activity(pg_log_lang('A member confirmed the new e-mail address of their account.'), $renamed ? $new : (string) $user['user_username']);

    return true;
}
