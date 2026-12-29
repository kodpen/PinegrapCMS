<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A forgot password request after its checks: the account lookup, the token
 * and the e-mail with the link. The forgot password page
 * (forgot_password.php) and the storefront API both call it; each checks its
 * own limits first and gives one answer whatever comes of it here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Mails the reset link when the address has an account. Answers nothing, so
 * no caller can tell the two apart to the person who asked.
 *
 * @param string     $email            the address as typed
 * @param mixed      $send_to          the page the person came from, '' for none
 * @param string     $set_password_url path of the set password page
 *                                     (pg_sign_in_screen_url())
 * @param array|null $reset_email      the designed e-mail
 *                                     (pg_account_email_setting()), found
 *                                     before this call so that both outcomes
 *                                     pay for it alike
 * @param bool       $kept_to_panel    the visitor is kept to the panel, and
 *                                     gets the built-in e-mail
 * @return void
 */
function pg_password_reset_request($email, $send_to, $set_password_url, $reset_email, $kept_to_panel = false)
{
    pg_widget_load('account');
    $user = db_item(
        "SELECT
            user_id AS id,
            user_username AS username,
            user_email AS email,
            user_role AS role
        FROM user
        WHERE " . pg_email_address_sql('user_email', $email) . pg_user_enabled_sql());

    // No account for this address (a disabled account counts as none).
    //
    // The column's collation also folds accents, so "jane@exámple.com" finds
    // the account of "jane@example.com". An address that differs from the
    // stored one by more than letter case is treated as unknown: no token is
    // written, and the reset link only ever goes to the stored address.
    //
    // The designed page is drawn and thrown away, so the time taken does not
    // tell the two apart either.
    if (empty($user['id']) || !pg_password_reset_address_matches($email, $user['email'])) {
        pg_account_email_reset_unsent($reset_email);
        return;
    }

    // The account's password hint is never shown: a hint for a known address
    // and the confirmation for an unknown one would tell anyone which
    // addresses hold an account, and what their hint says. The hint stays on
    // the forms of a signed-in user (register, change password, Edit User).

    $token = pg_password_reset_new_token();

    db(
        "UPDATE user 
        SET 
            token = '" . $token['hash'] . "',
            token_timestamp = UNIX_TIMESTAMP()
        WHERE user_id = '" . $user['id'] . "'");

    // Send reset password email to user. We use a short query string parameter ("k") for the token, to
    // prevent the link from from being too long and breaking in email clients.  We use "k" instead of
    // "t" for the token, because "t" is already used for tracking codes.
    //
    // The link is built from the configured hostname, never from the request's
    // Host header: this takes anonymous posts, so a spoofed header would
    // otherwise mail the victim a reset link that hands the token to another host.
    //
    // Both e-mails go to the address stored on the account, never the one typed,
    // and are marked secret: the link is kept out of the failure log and the
    // failure notice to the site's address. The designed e-mail (the page the
    // forgot password widget names, see pg_account_email_send_reset()) is sent
    // when its page shows the link; otherwise, and for a visitor kept to the
    // panel (whose link opens the panel's own screen), the built-in text.
    // The page the visitor came from (send_to) rides along, so setting the
    // password leads back there (see pg_password_reset_link()).
    $reset_link = pg_password_reset_link(URL_SCHEME . HOSTNAME_SETTING . $set_password_url, $token['token'], $send_to);

    if (
        $kept_to_panel
        || !pg_account_email_send_reset($user['id'], $user['email'], $reset_link, $token['token'], $reset_email, $user['role'])
    ) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

        list($subject, $body) = pg_outside_mail_account_lang($kept_to_panel ? 0 : $user['role'], function () use ($reset_email, $reset_link, $kept_to_panel, $set_password_url, $token, $send_to) {
            // The page the link opens speaks the language of the e-mail: the
            // page's directory, or pg_lang for the built-in screen. A designed
            // e-mail gets it from pg_tr_email().
            if (!$kept_to_panel) {
                $reset_link = pg_password_reset_link(URL_SCHEME . HOSTNAME_SETTING . pg_confirm_address_path($set_password_url), $token['token'], $send_to);
                $reset_link = pg_tr_redirect_script_url($reset_link, pg_tr_active() ? pg_tr_language() : '');
            }

            // The widget's own subject: its panel offers one with the
            // built-in text too.
            $subject = (!$kept_to_panel && is_array($reset_email)) ? (string) ($reset_email['subject'] ?? '') : '';

            return array(
                pg_account_email_subject(($subject !== '' && function_exists('pg_tr_text')) ? pg_tr_text($subject) : $subject, lang('Reset Password')),
                lang('We received a request to reset your password. You can reset your password by clicking the link below.') . "\n" .
                "\n" .
                $reset_link . "\n" .
                "\n" .
                lang('If you did not make this request, then you may safely ignore this email, and your password will remain the same.'));
        });

        email(array(
            'to' => $user['email'],
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject' => $subject,
            'body' => $body,
            'source' => 'account',
            'queue' => true,
            'secret' => true));
    }

    log_activity(pg_log_lang(array('string' => 'User requested reset password email.')), $user['username']);
}

/**
 * A token no account holds: 16 letters and numbers, strong and still short
 * enough that a mail client does not break the link. Only its hash is
 * stored, so reading the database gives no link; sha256 rather than a slow
 * hash, since the token is random, lives a day and is looked up by its hash.
 *
 * @return array token, hash
 */
function pg_password_reset_new_token()
{
    do {
        $token = get_random_string(array(
            'type' => 'letters_and_numbers',
            'length' => 16));

        $hash = hash('sha256', $token);
    } while (db("SELECT user_id FROM user WHERE token = '" . $hash . "' LIMIT 1"));

    return array('token' => $token, 'hash' => $hash);
}
