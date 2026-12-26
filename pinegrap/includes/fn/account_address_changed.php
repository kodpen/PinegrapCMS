<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What follows when the e-mail address of an account has changed: the old
 * address is told, the account's other sessions end and its support requests
 * keep a line of it. Loaded by the code that writes the address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');

/**
 * Called by every write of an account's e-mail address, right after it. The
 * account's sessions end, but for the one that made the change when it is
 * the account's own; then the old address is told, when it was proven, and
 * the account's support requests are written the change. An
 * address that differs in letter case or in the spelling of its domain is no
 * change. An import and an erasure of personal data do not call it.
 *
 * @param int    $user_id
 * @param mixed  $old_address the address stored before the write
 * @param mixed  $new_address the address written
 * @param bool   $was_proven  pg_email_account_proven(), read before the write,
 *                            which takes the proof away
 * @return bool whether the address changed
 */
function pg_account_address_changed($user_id, $old_address, $new_address, $was_proven)
{
    $user_id = (int) $user_id;
    $old_address = trim((string) $old_address);

    if (($user_id <= 0) || !pg_email_given(pg_email_one_spelling($old_address), pg_email_one_spelling(trim((string) $new_address)))) {
        return false;
    }

    pg_account_address_end_sessions($user_id);

    if ($was_proven && ($old_address !== '')) {
        pg_account_address_tell_old($user_id, $old_address);
    }

    // Its support requests: each keeps a line with the old address and
    // follows now when the new one is proven already.
    pg_support_request_address_lines($user_id, $old_address, (bool) $was_proven);
    pg_support_requests_follow_account($user_id);

    return true;
}

/**
 * Ends the sessions of an account, as a password change does. The session or
 * the device this request came with stays when it is the account's own.
 *
 * @param int $user_id
 * @return void
 */
function pg_account_address_end_sessions($user_id)
{
    $device = function_exists('api_current_device') ? api_current_device() : null;
    $keep_device = (is_array($device) && ((int) ($device['user_id'] ?? 0) === (int) $user_id)) ? (int) $device['id'] : 0;

    if ((int) ($_SESSION['sessionuserid'] ?? 0) === (int) $user_id) {
        pg_mfa_revoke_other_sessions($user_id);

        return;
    }

    pg_auth_token_revoke_user($user_id, false, $keep_device);
}

/**
 * Tells the old address that the account's address was changed. It names
 * neither the new address nor the person: whoever reads the mailbox now may
 * be somebody else. A mail that cannot be sent stops nothing.
 *
 * @param int    $user_id
 * @param string $old_address
 * @return bool whether the mail was handed over
 */
function pg_account_address_tell_old($user_id, $old_address)
{
    try {
        $build = function () {
            return pg_account_address_mail_text(
                ((string) ORGANIZATION_NAME !== '') ? (string) ORGANIZATION_NAME : (string) HOSTNAME_SETTING,
                (string) EMAIL_ADDRESS);
        };

        // The panel's language for an account that reaches the panel, as in
        // its "New Account" mail; the person's own for anybody else.
        list($subject, $body) = pg_panel_entry_open($user_id)
            ? pg_staff_lang($build)
            : pg_outside_mail_lang(array(
                'contact_id' => (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $user_id . "'"),
                'user_id'    => (int) $user_id,
                'email'      => $old_address), $build);

        return (bool) email(array(
            'to'                 => $old_address,
            'from_name'          => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $subject,
            'format'             => 'plain_text',
            'body'               => $body,
            'queue'              => true,
        ));
    } catch (Throwable $error) {
        log_activity(pg_log_lang(array(
            'string' => 'The old e-mail address of an account could not be told of the change: {var:1}',
            'vars'   => array($error->getMessage()))));

        return false;
    }
}

/**
 * The subject and the text of that mail, in the language spoken. Pure.
 *
 * @param string $site    the site's name
 * @param string $contact the site's own e-mail address
 * @return string[] subject, body
 */
function pg_account_address_mail_text($site, $contact)
{
    return array(
        lang('The e-mail address of your account was changed'),
        lang(array(
            'string' => 'The e-mail address of your account at {var:1} was changed. This address no longer belongs to the account.',
            'vars'   => array($site))) . "\n\n"
        . lang(array(
            'string' => 'If you did not change it, write to us: {var:1}',
            'vars'   => array($contact))) . "\n",
    );
}
