<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The activation of a membership through the address on file: what a request
 * leads to, the links of its e-mail and what each of them can still do.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long the links of an activation e-mail are accepted, in seconds: as
// long as a set password link (pg_set_password_link_live()).
define('PG_MEMBERSHIP_ACTIVATION_TTL', 86400);

/**
 * An address as it is told to somebody it may not belong to: its first letter
 * and its domain. Every character set is cut by letters, not bytes. Pure.
 *
 * @param mixed $email
 * @return string '' when it is no address
 */
function pg_membership_activation_address_hint($email)
{
    $email = is_scalar($email) ? trim((string) $email) : '';
    $at = mb_strrpos($email, '@', 0, 'UTF-8');

    if (($at === false) || ($at < 1) || ($at === mb_strlen($email, 'UTF-8') - 1)) {
        return '';
    }

    return mb_substr($email, 0, 1, 'UTF-8') . '…' . mb_substr($email, $at, null, 'UTF-8');
}

/**
 * What a request to activate a membership leads to. Pure.
 *
 * none:     nothing matches, or too many tries: no e-mail, nothing kept;
 * on_file:  a link to the address on file;
 * typed:    the contact has no address: a link to the typed one, whose
 *           account waits for staff;
 * activate: the typed address is the one on file and is proven already (a
 *           sign-in provider vouched for it).
 *
 * @param bool       $allowed under the limit of tries
 * @param array|null $contact the matched contact (email_address), null for none
 * @param string     $email   the typed address
 * @param bool       $proven  the visitor has proven that address
 * @return string
 */
function pg_membership_activation_route($allowed, $contact, $email, $proven)
{
    if (!$allowed || !is_array($contact)) {
        return 'none';
    }

    $on_file = trim((string) ($contact['email_address'] ?? ''));

    if ($on_file === '') {
        return 'typed';
    }

    return ($proven && pg_email_address_matches($email, $on_file)) ? 'activate' : 'on_file';
}

/**
 * A link's token: 64 lower-case hex characters. Only its SHA-256 is stored.
 *
 * @return string
 */
function pg_membership_activation_token()
{
    return bin2hex(random_bytes(32));
}

/**
 * The token of a request ($_GET or $_POST), '' when it holds none. Pure.
 *
 * @param mixed $source
 * @return string
 */
function pg_membership_activation_token_in($source)
{
    $token = is_array($source) ? ($source['t'] ?? null) : null;

    return (is_string($token) && (preg_match('/^[0-9a-f]{64}$/D', $token) === 1)) ? $token : '';
}

/**
 * What a link can do now. Pure.
 *
 * @param array|null $pending token_hash, refuse_hash, expires_at, user_id,
 *                            sent_to (the address the e-mail went to) and
 *                            on_file (the contact's address now)
 * @param string     $token   the link's token
 * @param int        $now
 * @return string 'confirm', 'refuse', or 'invalid' whatever the reason
 */
function pg_membership_activation_link_state($pending, $token, $now)
{
    $token = (string) $token;

    if (!is_array($pending) || ($token === '') || ((int) ($pending['user_id'] ?? 0) > 0) || ((int) ($pending['expires_at'] ?? 0) <= (int) $now)) {
        return 'invalid';
    }

    $hash = hash('sha256', $token);

    if (((string) ($pending['refuse_hash'] ?? '') !== '') && hash_equals((string) $pending['refuse_hash'], $hash)) {
        return 'refuse';
    }

    if (((string) ($pending['token_hash'] ?? '') === '') || !hash_equals((string) $pending['token_hash'], $hash)) {
        return 'invalid';
    }

    // The contact's address changed since the e-mail went out: the mailbox
    // that got the link is not the one on file any more. A contact without an
    // address stays without one until staff confirm the account.
    $on_file = trim((string) ($pending['on_file'] ?? ''));

    if (($on_file !== '') && !pg_email_address_matches($on_file, (string) ($pending['sent_to'] ?? ''))) {
        return 'invalid';
    }

    return 'confirm';
}

/**
 * The sentence every request ends with, whatever it led to.
 *
 * @return string
 */
function pg_membership_activation_sent_message()
{
    return lang('If the details match, we have sent an e-mail.');
}
