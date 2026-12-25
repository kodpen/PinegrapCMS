<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The proof of a new address typed on the e-mail preferences page by a
 * visitor who is not signed in (email_preferences.php). The address is not
 * written on the save: a link goes to the new address, and only the button on
 * confirm_email_address.php gives every contact of the old address the new
 * one. The link carries both addresses, its issue time and the contact it was
 * made for, and an HMAC over them under ENCRYPTION_KEY with a purpose of its
 * own, so nothing is stored for it; it runs out after seven days, and when
 * that contact has the old address no more. At most one mail a day goes to a new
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
 * which no address can hold. With a contact it is written as the preferences
 * link's is, "<contact id>-<mac>" (pg_email_preferences_signature_contact());
 * its text starts with a capital letter, so neither form passes for the other.
 * Pure.
 *
 * @param mixed  $old        the address the preferences link was for
 * @param mixed  $new        the address typed on the page
 * @param mixed  $issued_at  Unix time the link was made
 * @param string $key
 * @param int    $contact_id the contact the link is made for, 0 for none
 * @return string  '' when a part is missing or both addresses are the same
 */
function pg_eap_token($old, $new, $issued_at, $key, $contact_id = 0)
{
    $old = pg_privacy_normalize_email($old);
    $new = pg_privacy_normalize_email($new);
    $issued_at = (int) $issued_at;
    $key = (string) $key;

    if (($old === '') || ($new === '') || ($old === $new) || ($issued_at <= 0) || ($key === '')) {
        return '';
    }

    $contact_id = (int) $contact_id;

    if ($contact_id > 0) {
        return $contact_id . '-' . substr(hash_hmac('sha256', "Email-address-confirm\n" . $contact_id . "\n" . $issued_at . "\n" . $old . "\n" . $new, $key), 0, 40);
    }

    return hash_hmac('sha256', "email-address-confirm\n" . $issued_at . "\n" . $old . "\n" . $new, $key);
}

/**
 * The signature a parsed link must carry, for the contact it names. Pure.
 *
 * @param array  $parsed pg_eap_parse()
 * @param string $key
 * @return string
 */
function pg_eap_link_token(array $parsed, $key)
{
    return pg_eap_token($parsed['o'], $parsed['n'], $parsed['t'], $key, pg_email_preferences_signature_contact($parsed['s']));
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
 * positive whole number for the time and a signature that names its contact,
 * or 64 lower-case hex characters (a link sent before links named one);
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

    if (!is_string($signature) || ((pg_email_preferences_signature_contact($signature) === 0) && (preg_match('/^[0-9a-f]{64}$/D', $signature) !== 1))) {
        return null;
    }

    $parsed['s'] = $signature;

    return $parsed;
}

/**
 * What a confirmation link can do now. Pure.
 *
 * done:    this link's change was made (pg_eap_change_made());
 * confirm: the button may give the old address's contacts the new one;
 * invalid: everything else: not parsed, no expected signature (no key), a
 *          signature that does not match, issued more than five minutes ahead
 *          of this clock, older than pg_eap_ttl(), the link's contact has the
 *          old address no more, or the new address has a contact by now. The
 *          page says one sentence for all of them, so it never tells whose an
 *          address is.
 *
 * @param array|null $parsed        pg_eap_parse()
 * @param mixed      $expected   pg_eap_link_token()
 * @param int        $now
 * @param int        $contact_id pg_eap_link_contact()
 * @param bool       $new_taken  a contact has the new address
 * @param bool       $made       this link's change was made
 * @return string
 */
function pg_eap_link_state($parsed, $expected, $now, $contact_id, $new_taken, $made = false)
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

    if ((int) $contact_id <= 0) {
        return ($new_taken && $made) ? 'done' : 'invalid';
    }

    if ($new_taken || ((int) $now > (int) $parsed['t'] + pg_eap_ttl())) {
        return 'invalid';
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
 * @param int    $contact_id the contact it is made for
 * @return string  '' without a key
 */
function pg_eap_confirm_url($old, $new, $contact_id)
{
    $issued_at = time();
    $token = pg_eap_token($old, $new, $issued_at, pg_fs_key(), $contact_id);

    if ($token === '') {
        return '';
    }

    return pg_tr_script_url(URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/confirm_email_address.php?' . pg_eap_query($old, $new, $issued_at, $token));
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

    list($subject, $body) = pg_site_lang(function () use ($site, $old, $new, $url) {
        return array(lang('Confirm your new e-mail address'),
        lang(array(
            'string' => 'Someone, probably you, asked to receive the e-mails of {var:1} at {var:2} instead of {var:3}.',
            'vars'   => array($site, $new, $old))) . "\n\n"
        . lang('To confirm, open the link below and press the button on the page:') . "\n"
        . $url . "\n\n"
        . lang('If you did not ask for this, you can ignore this e-mail: nothing changes without your confirmation, and the link stops working after seven days.') . "\n");
    }, true);

    return (bool) email(array(
        'to'                 => trim((string) $new),
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $subject,
        'format'             => 'plain_text',
        'body'               => $body,
        'secret'             => true,
        'queue'              => true,
        'resend_ref'         => pg_eap_resend_ref($old),
    ));
}

/**
 * The save of a new address: mails the confirmation link when the daily
 * limits allow it. The caller says the same sentence either way, so the page
 * never tells whether the address is known or a mail went.
 *
 * @param string $old
 * @param string $new
 * @param int    $contact_id the contact whose preferences are saved
 * @return void
 */
function pg_eap_request($old, $new, $contact_id)
{
    $url = pg_eap_confirm_url($old, $new, $contact_id);

    if ($url === '') {
        return;
    }

    // The day's mail to this address may have been refused by the mail server
    // and never have left: that same one is tried again.
    if (!pg_eap_mail_allowed($old, $new)) {
        pg_mail_refused_again(trim((string) $new), pg_eap_resend_ref($old), time() - 86400);

        return;
    }

    pg_eap_send($old, $new, $url);
}

/**
 * The name the confirmation mail of a change away from $old carries in the
 * mail queue (pg_mail_refused_again()); its recipient is the new address. Pure.
 *
 * @param string $old
 * @return string
 */
function pg_eap_resend_ref($old)
{
    return 'address-confirmation:' . sha1(pg_privacy_normalize_email($old));
}

/**
 * How many contacts have the address.
 *
 * @param string $email
 * @return int
 */
function pg_eap_contact_count($email)
{
    return (int) db_value("SELECT COUNT(*) FROM contacts WHERE " . pg_email_address_sql('email_address', (string) $email));
}

/**
 * The contact a confirmation link acts for: the one it names, or for a link
 * that names none the contact of the old address, as long as the audit log
 * saw no contact leave that address since the link was made.
 *
 * @param array $parsed pg_eap_parse(), its signature checked
 * @return int  0 for none: the link changes nothing
 */
function pg_eap_link_contact(array $parsed)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    return pg_email_link_contact($parsed['o'], $parsed['s'], $parsed['t']);
}

/**
 * Whether audit lines of contacts that hold the new address now show this
 * link's change: the e-mail address was the old one before and the new one
 * after, as pg_eap_confirm() records it. Lines of another field, of another
 * move or that cannot be read do not count. Pure.
 *
 * @param array  $rows  audit_log rows: before_json, after_json
 * @param string $old
 * @param string $new
 * @return bool
 */
function pg_eap_change_made_in($rows, $old, $new)
{
    $old = pg_privacy_normalize_email($old);
    $new = pg_privacy_normalize_email($new);

    if (!is_array($rows) || ($old === '') || ($new === '')) {
        return false;
    }

    foreach ($rows as $row) {
        if (!is_array($row) || !isset($row['before_json'], $row['after_json'])) {
            continue;
        }

        $before = json_decode((string) $row['before_json'], true);
        $after = json_decode((string) $row['after_json'], true);

        if (
            is_array($before) && is_array($after)
            && isset($before['email_address'], $after['email_address'])
            && is_string($before['email_address']) && is_string($after['email_address'])
            && (pg_privacy_normalize_email($before['email_address']) === $old)
            && (pg_privacy_normalize_email($after['email_address']) === $new)
        ) {
            return true;
        }
    }

    return false;
}

/**
 * Whether this link's change was made: the contact it names holds the new
 * address now and got it from the old one since the link was made, as the
 * audit line pg_eap_confirm() wrote tells. A contact that held the new
 * address already, or got it another way, does not count. A link that names
 * no contact is done only while no contact has the old address; without the
 * audit table any contact on the new address counts for it.
 *
 * @param array $parsed pg_eap_parse()
 * @return bool
 */
function pg_eap_change_made(array $parsed)
{
    $contact_id = pg_email_preferences_signature_contact($parsed['s']);

    if (($contact_id === 0) && (pg_eap_contact_count($parsed['o']) > 0)) {
        return false;
    }

    if (($contact_id === 0) && (!function_exists('pg_audit_ready') || !pg_audit_ready())) {
        return pg_eap_contact_count($parsed['n']) > 0;
    }

    return pg_eap_moved_contact($parsed) > 0;
}

/**
 * The contact a confirmation link moved: one that holds the new address now
 * and got it from the old one since the link was made: the contact the link
 * names, or for a link that names none the oldest of several.
 *
 * @param array $parsed pg_eap_parse()
 * @return int  0 for none. Without the audit table the contact the link
 *              names, while it holds the new address
 */
function pg_eap_moved_contact(array $parsed)
{
    $contact_id = pg_email_preferences_signature_contact($parsed['s']);

    if (!function_exists('pg_audit_ready') || !pg_audit_ready()) {
        return ($contact_id > 0) ? (int) db_value("SELECT id FROM contacts WHERE (id = '" . $contact_id . "') AND (" . pg_email_address_sql('email_address', $parsed['n']) . ")") : 0;
    }

    // Five minutes back for the clock skew the link is allowed. A failed
    // read finds no line: the page then says nothing was changed.
    $result = db_q(
        "SELECT audit_log.entity_id, audit_log.before_json, audit_log.after_json
        FROM audit_log
        WHERE
            audit_log.entity_type = 'contact'
            AND audit_log.action = 'update'
            AND audit_log.created_at >= ?
            AND audit_log.entity_id IN (SELECT contacts.id FROM contacts WHERE " . pg_email_address_sql('contacts.email_address', $parsed['n']) . ")
            " . (($contact_id > 0) ? "AND audit_log.entity_id = '" . $contact_id . "'" : '') . "
        ORDER BY audit_log.entity_id",
        array(max(0, (int) $parsed['t'] - 300)));

    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($result)) {
            if (pg_eap_change_made_in(array($row), $parsed['o'], $parsed['n'])) {
                return (int) $row['entity_id'];
            }
        }
    }

    return 0;
}

/**
 * The confirmation: the contact the link is for gets the new address, and so
 * do the person's other contacts of the old one (guest orders and forms make
 * a contact each). Somebody else who shares the old address, a contact with
 * another first name, keeps it (pg_contacts_going_along()). Each contact is
 * recorded in the audit trail and the change in the activity log. The
 * signed link proves the new mailbox is the person's, so a bounce or
 * complaint block on it lifts, as a double opt-in confirmation lifts one.
 * The preferences themselves were recorded in the consent log on the save;
 * the confirmation is no answer to a marketing question and adds no row.
 *
 * @param string $old
 * @param string $new
 * @param int    $contact_id pg_eap_link_contact()
 * @return bool  false when the write failed
 */
function pg_eap_confirm($old, $new, $contact_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    $ids = pg_contacts_going_along(
        db_items("SELECT id, first_name FROM contacts WHERE " . pg_email_address_sql('email_address', $old) . " ORDER BY id"),
        $contact_id);

    if (!$ids) {
        return false;
    }

    $audit_before = array_intersect_key(pg_audit_fetch_by('contacts', 'email_address', $old), array_flip($ids));

    // Not db(): a failed query there ends the request with an error page.
    if (@mysqli_query(db::$con,
        "UPDATE contacts
        SET email_address = '" . e($new) . "', timestamp = UNIX_TIMESTAMP()
        WHERE (" . pg_email_address_sql('email_address', $old) . ") AND (id IN (" . implode(', ', $ids) . "))") === false) {
        error_log('Pinegrap: e-mail address confirmation failed: ' . mysqli_error(db::$con));
        return false;
    }

    pg_audit_site_record_many('update', 'contacts', $audit_before);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
    pg_email_move_waiting_mail($old, $new);

    if (function_exists('pg_mail_bounce_clear')) {
        pg_mail_bounce_clear($new);
    }

    log_activity(pg_log_lang(array(
        'string' => '{var:1} confirmed the new e-mail address {var:2} on the e-mail preferences page.',
        'vars'   => array((string) $old, (string) $new))), 'UNKNOWN');

    return true;
}
