<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The proof of a new address typed on the e-mail preferences page by a
 * visitor who is not signed in (email_preferences.php). The address is not
 * written on the save: a link goes to the new address, and only the button on
 * confirm_email_address.php gives every contact of the old address the new
 * one. The link carries both addresses and its issue time and an HMAC over
 * them under ENCRYPTION_KEY with a purpose of its own, so nothing is stored
 * for it; it runs out after seven days. At most one mail a day goes to a new
 * address and three a day from one old address, counted in waf_rate.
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
 * How long a confirmation link is accepted, in seconds: seven days.
 *
 * @return int
 */
function pg_eap_ttl()
{
    return 604800;
}

/**
 * Whether the address posted on the preferences page is another address than
 * the one the link was for. A change of case or surrounding spaces is not:
 * it is the same mailbox. Pure.
 *
 * @param string $current
 * @param string $posted
 * @return bool
 */
function pg_eap_needed($current, $posted)
{
    return mb_strtolower(trim((string) $current), 'UTF-8') !== mb_strtolower(trim((string) $posted), 'UTF-8');
}

/**
 * The signature of a confirmation link. Its own purpose keeps it apart from
 * every other HMAC made with the same key (the double opt-in link, the
 * preferences link, the person token). The parts are joined by a line break,
 * which no address can hold. Pure.
 *
 * @param mixed  $old        the address the preferences link was for
 * @param mixed  $new        the address typed on the page
 * @param mixed  $issued_at  Unix time the link was made
 * @param string $key
 * @return string  64 hex characters, '' when a part is missing or both
 *                 addresses are the same
 */
function pg_eap_token($old, $new, $issued_at, $key)
{
    $old = pg_privacy_normalize_email($old);
    $new = pg_privacy_normalize_email($new);
    $issued_at = (int) $issued_at;
    $key = (string) $key;

    if (($old === '') || ($new === '') || ($old === $new) || ($issued_at <= 0) || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', "email-address-confirm\n" . $issued_at . "\n" . $old . "\n" . $new, $key);
}

/**
 * The query string of a confirmation link, without the leading "?". Pure.
 *
 * @param string $old
 * @param string $new
 * @param int    $issued_at
 * @param string $signature
 * @param string $separator  '&amp;' when the link is written into HTML
 * @return string
 */
function pg_eap_query($old, $new, $issued_at, $signature, $separator = '&')
{
    return 'o=' . rawurlencode(trim((string) $old))
        . $separator . 'n=' . rawurlencode(trim((string) $new))
        . $separator . 't=' . (int) $issued_at
        . $separator . 's=' . rawurlencode((string) $signature);
}

/**
 * Reads a confirmation link's values from the request ($_GET or $_POST). Two
 * different addresses (as pg_privacy_normalize_email() takes them), a plain
 * positive whole number for the time and 64 lower-case hex characters;
 * anything else is no link. The addresses come back trimmed, as typed. Pure.
 *
 * @param mixed $source
 * @return array|null  o, n (string), t (int), s (string)
 */
function pg_eap_parse($source)
{
    if (!is_array($source)) {
        return null;
    }

    $parsed = array();

    foreach (array('o', 'n') as $name) {
        $value = isset($source[$name]) ? $source[$name] : null;

        if (!is_string($value) || (pg_privacy_normalize_email($value) === '') || (strpos($value, '@') === false)) {
            return null;
        }

        $parsed[$name] = trim($value);
    }

    if (!pg_eap_needed($parsed['o'], $parsed['n'])) {
        return null;
    }

    $time = isset($source['t']) ? $source['t'] : null;

    if (!is_string($time) || (preg_match('/^[1-9][0-9]{0,9}$/', $time) !== 1) || ((string) (int) $time !== $time)) {
        return null;
    }

    $parsed['t'] = (int) $time;

    $signature = isset($source['s']) ? $source['s'] : null;

    if (!is_string($signature) || (preg_match('/^[0-9a-f]{64}$/', $signature) !== 1)) {
        return null;
    }

    $parsed['s'] = $signature;

    return $parsed;
}

/**
 * What a confirmation link can do now. Pure.
 *
 * invalid: not parsed, no expected signature (no key), a signature that does
 *          not match, or issued more than five minutes ahead of this clock;
 * done:    no contact has the old address any more and one has the new
 *          address (confirmed already);
 * gone:    no contact has the old address any more and none has the new
 *          one: the old address went elsewhere (another new address
 *          confirmed, the contact deleted), so this change was never made;
 * expired: older than pg_eap_ttl();
 * taken:   the new address is another contact's by now: nothing changes;
 * confirm: the button may give the old address's contacts the new one.
 *
 * @param array|null $parsed        pg_eap_parse()
 * @param mixed      $expected      pg_eap_token() for the parsed values
 * @param int        $now
 * @param int        $old_contacts  contacts with the old address
 * @param bool       $new_taken     a contact has the new address
 * @return string
 */
function pg_eap_link_state($parsed, $expected, $now, $old_contacts, $new_taken)
{
    if (
        !is_array($parsed)
        || !isset($parsed['s'], $parsed['t'])
        || !is_string($expected)
        || ($expected === '')
        || !hash_equals($expected, (string) $parsed['s'])
        || ((int) $parsed['t'] > (int) $now + 300)
    ) {
        return 'invalid';
    }

    if ((int) $old_contacts <= 0) {
        return $new_taken ? 'done' : 'gone';
    }

    if ((int) $now > (int) $parsed['t'] + pg_eap_ttl()) {
        return 'expired';
    }

    if ($new_taken) {
        return 'taken';
    }

    return 'confirm';
}

/**
 * Counts one confirmation mail against the daily limits and says whether it
 * may go: three a day from one old address, one a day to a new address, each
 * address folded to its inbox (pg_cf_throttle_mailbox()), so a "+tag" or a
 * Gmail dot is no new address. The old address is counted first; a refused
 * one does not count the new address. A counter that cannot be written lets
 * the mail go, as every waf_rate counter fails open.
 *
 * @param string        $old
 * @param string        $new
 * @param callable|null $record  waf_rate_record(); a test passes its own
 * @return bool
 */
function pg_eap_mail_allowed($old, $new, $record = null)
{
    return !pg_cf_throttle_take(array(
        array('subject' => pg_cf_throttle_mailbox($old), 'scope' => 'epo', 'window' => 86400, 'limit' => 3),
        array('subject' => pg_cf_throttle_mailbox($new), 'scope' => 'epn', 'window' => 86400, 'limit' => 1),
    ), $record);
}

/**
 * The confirmation link for a change from $old to $new, made now.
 *
 * @param string $old
 * @param string $new
 * @return string  '' without a key
 */
function pg_eap_confirm_url($old, $new)
{
    $issued_at = time();
    $token = pg_eap_token($old, $new, $issued_at, pg_fs_key());

    if ($token === '') {
        return '';
    }

    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/confirm_email_address.php?' . pg_eap_query($old, $new, $issued_at, $token);
}

/**
 * Mails the confirmation link to the new address. Plain text, queued, and
 * kept out of the failure log like any other mail that carries a working
 * link.
 *
 * @param string $old
 * @param string $new
 * @param string $url
 * @return bool
 */
function pg_eap_send($old, $new, $url)
{
    $site = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== '')) ? ORGANIZATION_NAME : HOSTNAME_SETTING;

    $body =
        lang(array(
            'string' => 'Someone, probably you, asked to receive the e-mails of {var:1} at {var:2} instead of {var:3}.',
            'vars'   => array($site, $new, $old))) . "\n\n"
        . lang('To confirm, open the link below and press the button on the page:') . "\n"
        . $url . "\n\n"
        . lang('If you did not ask for this, you can ignore this e-mail: nothing changes without your confirmation, and the link stops working after seven days.') . "\n";

    return (bool) email(array(
        'to'                 => $new,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => lang('Confirm your new e-mail address'),
        'format'             => 'plain_text',
        'body'               => $body,
        'secret'             => true,
        'queue'              => true,
    ));
}

/**
 * The save of a new address: mails the confirmation link when the daily
 * limits allow it. The caller says the same sentence either way, so the page
 * never tells whether the address is known or a mail went.
 *
 * @param string $old
 * @param string $new
 * @return void
 */
function pg_eap_request($old, $new)
{
    $url = pg_eap_confirm_url($old, $new);

    if (($url === '') || !pg_eap_mail_allowed($old, $new)) {
        return;
    }

    pg_eap_send($old, $new, $url);
}

/**
 * How many contacts have the address.
 *
 * @param string $email
 * @return int
 */
function pg_eap_contact_count($email)
{
    return (int) db_value("SELECT COUNT(*) FROM contacts WHERE email_address = '" . e((string) $email) . "'");
}

/**
 * The confirmation: every contact of the old address gets the new one, as
 * the preferences save did before the address needed a proof. Each contact is
 * recorded in the audit trail and the change in the activity log. The
 * signed link proves the new mailbox is the person's, so a bounce or
 * complaint block on it lifts, as a double opt-in confirmation lifts one.
 * The preferences themselves were recorded in the consent log on the save;
 * the confirmation is no answer to a marketing question and adds no row.
 *
 * @param string $old
 * @param string $new
 * @return bool  false when the write failed
 */
function pg_eap_confirm($old, $new)
{
    $audit_before = pg_audit_fetch_by('contacts', 'email_address', $old);

    // Not db(): a failed query there ends the request with an error page.
    if (@mysqli_query(db::$con,
        "UPDATE contacts
        SET email_address = '" . e($new) . "', timestamp = UNIX_TIMESTAMP()
        WHERE email_address = '" . e($old) . "'") === false) {
        error_log('Pinegrap: e-mail address confirmation failed: ' . mysqli_error(db::$con));
        return false;
    }

    pg_audit_site_record_many('update', 'contacts', $audit_before);

    if (function_exists('pg_mail_bounce_clear')) {
        pg_mail_bounce_clear($new);
    }

    log_activity(pg_log_lang(array(
        'string' => '{var:1} confirmed the new e-mail address {var:2} on the e-mail preferences page.',
        'vars'   => array((string) $old, (string) $new))), 'UNKNOWN');

    return true;
}
