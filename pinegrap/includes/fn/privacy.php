<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Personal data: the person token and the consent log.
 *
 * The person token is a keyed hash of a person's e-mail address. It ties the
 * rows that must outlive the person's own records (a consent kept as proof, an
 * anonymised order) to the person without keeping the address itself.
 *
 * consent_log (2026.11.0, 11.0.16) keeps one row each time a person gives or
 * refuses a consent: the cookie notice's categories, marketing by e-mail, SMS
 * or phone call, and the documents accepted at checkout. Rows are appended,
 * never changed; the person's current answer is the newest row of each
 * channel and purpose (pg_consent_log_current()), and a screen that asks again
 * adds a row only for an answer that differs from it (pg_consent_log_answers()).
 * Writing a row never stops the action it records: a row that cannot be
 * written is left out.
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
 * An e-mail address in the one form the person token is made from: trimmed
 * and lower-cased, its domain in the one spelling (pg_email_one_spelling()).
 * Anything that is not one address comes back empty.
 *
 * @param mixed $email
 * @return string
 */
function pg_privacy_normalize_email($email)
{
    if (!is_string($email)) {
        return '';
    }

    $email = mb_strtolower(pg_email_one_spelling(trim($email)), 'UTF-8');

    if (($email === '') || (strlen($email) > 254) || preg_match('/[\s<>,;"]/u', $email)) {
        return '';
    }

    $at = strrpos($email, '@');

    if (($at === false) || ($at === 0) || ($at === strlen($email) - 1) || (strpos($email, '@') !== $at)) {
        return '';
    }

    return $email;
}

/**
 * The person token of an e-mail address: HMAC-SHA256 under the site's
 * ENCRYPTION_KEY, 64 hex characters. A plain hash would be read back by
 * hashing candidate addresses; the key keeps it a pseudonym. The prefix keeps
 * it apart from any other HMAC made with the same key.
 *
 * @param mixed       $email
 * @param string|null $key  the key, ENCRYPTION_KEY when null
 * @return string  '' for an address that is not one, or without a key
 */
function pg_privacy_person_token($email, $key = null)
{
    $email = pg_privacy_normalize_email($email);

    if ($key === null) {
        $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    }

    if (($email === '') || ((string) $key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'person:' . $email, (string) $key);
}

/**
 * Whether a value has the shape of a person token.
 *
 * @param mixed $token
 * @return bool
 */
function pg_privacy_is_person_token($token)
{
    return is_string($token) && (preg_match('/^[0-9a-f]{64}$/', $token) === 1);
}

/**
 * An e-mail address as it is shown, written or sent: the one reader of a
 * column that holds the person token of an erased person. Of several
 * addresses with commas between them the erased ones alone change. Pure but
 * for lang().
 *
 * @param mixed  $email
 * @param string $as  what stands for an erased one: '' nothing (a paper, a
 *                    field, a recipient, a file another program reads),
 *                    'words' the words for it (a screen, an export), 'api'
 *                    null when no address is left (the API, an event)
 * @return string|null
 */
function pg_privacy_shown_address($email, $as = '')
{
    if (preg_match('/(?:^|,)\s*[0-9a-f]{64}\s*(?:,|$)/', (string) $email) !== 1) {
        return (string) $email;
    }

    $shown = array();

    foreach (explode(',', (string) $email) as $address) {
        $address = trim($address);
        $shown[] = pg_privacy_is_person_token($address) ? (($as === 'words') ? lang('Erased') : '') : $address;
    }

    $shown = implode(', ', array_unique(array_filter($shown, 'strlen')));

    return (($as === 'api') && ($shown === '')) ? null : $shown;
}

/**
 * Whether an order is an erased person's: its bill holds the person token,
 * or, where no address was ever on it, the name an erasure writes. The links
 * worked out from an order are signed differently from then on. Pure but for
 * lang().
 *
 * @param array $order  billing_email_address, billing_first_name
 * @return bool
 */
function pg_privacy_order_erased(array $order)
{
    if (pg_privacy_is_person_token($order['billing_email_address'] ?? '')) {
        return true;
    }

    // Written in the panel's language, read on pages in any.
    return (trim((string) ($order['billing_email_address'] ?? '')) === '')
        && in_array((string) ($order['billing_first_name'] ?? ''), array('Deleted customer', pg_staff_lang(function () {
            return lang('Deleted customer');
        })), true);
}

/**
 * What a form that shows no address for an erased person stores: left empty
 * it keeps the person token, so the record stays the erased person's. Pure.
 *
 * @param mixed $typed
 * @param mixed $stored
 * @return string
 */
function pg_privacy_kept_address($typed, $stored)
{
    return ((trim((string) $typed) === '') && pg_privacy_is_person_token($stored)) ? $stored : (string) $typed;
}

/**
 * The channels a consent is given on, with the purposes each one takes.
 *
 * cookie:   the cookie notice's optional categories (pg_consent_category_letters()).
 * email, sms, call: commercial messages, the three İYS channels.
 * contract: the documents accepted at checkout, the order_documents types.
 * push:     the site's news by browser notification (includes/fn/site_push.php).
 *
 * @return array  channel => list of purposes
 */
function pg_consent_log_purposes()
{
    return array(
        'cookie'   => array_keys(pg_consent_category_letters()),
        'email'    => array('marketing'),
        'sms'      => array('marketing'),
        'call'     => array('marketing'),
        'contract' => array('preinfo', 'contract', 'kvkk'),
        'push'     => array('news'),
    );
}

/**
 * Whether a purpose may be recorded on a channel: one of the channel's
 * purposes, or on the e-mail channel one contact group, "group:<id>" (the
 * group a double opt-in form adds to once the person confirms). The column is
 * 32 characters; the longest group purpose is 16.
 *
 * @param string $channel
 * @param mixed  $purpose
 * @return bool
 */
function pg_consent_log_purpose_valid($channel, $purpose)
{
    $purposes = pg_consent_log_purposes();
    $channel = (string) $channel;

    if (!isset($purposes[$channel]) || !is_string($purpose)) {
        return false;
    }

    if (in_array($purpose, $purposes[$channel], true)) {
        return true;
    }

    if (($channel !== 'email') || (preg_match('/^group:([1-9][0-9]{0,9})$/', $purpose, $match) !== 1)) {
        return false;
    }

    // INT UNSIGNED, the contact_groups.id column.
    return (float) $match[1] <= 4294967295;
}

/**
 * The answers a row records. A withdrawal is a refused row after a granted
 * one; pending is a request sent and not answered yet (a double opt-in mail),
 * never a consent.
 *
 * @return string[]
 */
function pg_consent_log_statuses()
{
    return array('granted', 'refused', 'pending');
}

/**
 * Where a consent was given. A new writer adds its source here.
 *
 * @return string[]
 */
function pg_consent_log_sources()
{
    return array(
        'banner',       // the cookie notice
        'signup',       // registration and membership forms
        'signup_link',  // an answer changed on the page behind a sign-up's link (email_confirmation.php)
        'checkout',     // express order, order preview
        'account',      // My Account preferences
        'account_unproven', // the same by an account that has not confirmed its address
        'unsubscribe',  // the link in an e-mail
        'panel',        // set by staff on the contact (consent_staff.php)
        'import',       // brought in with a contact list
        'api',          // set by an application on the customer (consent_staff.php)
        'iys',          // pulled back from İYS
        'form',         // a custom form: a double opt-in group or a field bound to the e-mail opt-in
        'complaint',    // a spam complaint reported back for a message (includes/fn/mail_bounces.php)
        'message',      // a stop word in a customer's SMS (includes/fn/sms_inbox.php)
        'notify',       // the site's "Notify me" block (site_push.php)
        'erasure',      // an erasure of personal data the person asked for (consent_staff.php)
        'upgrade',      // an opt-in the upgrade matched with its confirmation (opt_in_confirmation.php)
    );
}

/**
 * Whether a source may be recorded: one of the list, or "form:<number>", the
 * stored submission a tick was read back from (lone_box_people.php).
 *
 * @param string $source
 * @return bool
 */
function pg_consent_log_source_valid($source)
{
    return in_array($source, pg_consent_log_sources(), true) || (pg_consent_log_submission($source) > 0);
}

/**
 * The submission a source "form:<number>" names, 0 for any other source.
 *
 * @param string $source
 * @return int
 */
function pg_consent_log_submission($source)
{
    return preg_match('/^form:([1-9][0-9]{0,9})$/', (string) $source, $match) ? (int) $match[1] : 0;
}

/**
 * The row one consent event becomes, or the reason it is refused.
 *
 * The person is the token (given, or made from 'email'), the user and the
 * contact; at least one is needed, except for a cookie answer or a
 * notification yes or stop, which an anonymous visitor gives. ip and user_agent are taken as given and cut to
 * their columns; an address that is not an IP is dropped.
 *
 * @param array    $event  channel, purpose, status, source, and any of email,
 *                         person_token, user_id, contact_id, ip, user_agent,
 *                         created_at
 * @param int|null $now    the time stamped when created_at is missing
 * @return array|string  the row (column => value), or an error code:
 *                       channel, purpose, status, source, person
 */
function pg_consent_log_row(array $event, $now = null)
{
    $purposes = pg_consent_log_purposes();
    $channel = isset($event['channel']) ? (string) $event['channel'] : '';

    if (!isset($purposes[$channel])) {
        return 'channel';
    }

    $purpose = isset($event['purpose']) ? (string) $event['purpose'] : '';

    if (!pg_consent_log_purpose_valid($channel, $purpose)) {
        return 'purpose';
    }

    $status = isset($event['status']) ? (string) $event['status'] : '';

    if (!in_array($status, pg_consent_log_statuses(), true)) {
        return 'status';
    }

    $source = isset($event['source']) ? (string) $event['source'] : '';

    if (!pg_consent_log_source_valid($source)) {
        return 'source';
    }

    $token = (isset($event['person_token']) && pg_privacy_is_person_token($event['person_token']))
        ? $event['person_token']
        : pg_privacy_person_token(isset($event['email']) ? $event['email'] : '');
    $user_id = isset($event['user_id']) ? max(0, (int) $event['user_id']) : 0;
    $contact_id = isset($event['contact_id']) ? max(0, (int) $event['contact_id']) : 0;

    if (!in_array($channel, array('cookie', 'push'), true) && ($token === '') && ($user_id === 0) && ($contact_id === 0)) {
        return 'person';
    }

    $ip = isset($event['ip']) ? trim((string) $event['ip']) : '';

    if (($ip !== '') && (filter_var($ip, FILTER_VALIDATE_IP) === false)) {
        $ip = '';
    }

    $agent = isset($event['user_agent']) ? (string) $event['user_agent'] : '';
    $agent = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $agent);
    $agent = mb_substr(is_string($agent) ? $agent : '', 0, 255, 'UTF-8');

    $created_at = isset($event['created_at']) ? (int) $event['created_at'] : 0;

    if ($created_at <= 0) {
        $created_at = ($now === null) ? time() : (int) $now;
    }

    return array(
        'created_at'   => $created_at,
        'person_token' => $token,
        'user_id'      => $user_id,
        'contact_id'   => $contact_id,
        'channel'      => $channel,
        'purpose'      => $purpose,
        'status'       => $status,
        'source'       => $source,
        'ip'           => substr($ip, 0, 45),
        'user_agent'   => $agent,
    );
}

/**
 * Whether the 11.0.16 table is there.
 *
 * @return bool
 */
function pg_consent_log_ready()
{
    return pg_schema_has('consent_log', 'person_token');
}

/**
 * Record one consent event.
 *
 * ip and user_agent default to this request's visitor (the address as the
 * firewall resolves it, so a proxy or CDN is not recorded for everyone); pass
 * them, empty when unknown, for an event that did not come from this request
 * (an import, an İYS pull).
 *
 * @param array $event  see pg_consent_log_row(), and announce: false on a bulk
 *                      path, which sends no customer.consent_changed
 * @return int  the new row's id, 0 when nothing was written
 */
function pg_consent_log_record(array $event)
{
    if (!array_key_exists('ip', $event)) {
        $event['ip'] = function_exists('waf_client_ip') ? waf_client_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
    }

    if (!array_key_exists('user_agent', $event)) {
        $event['user_agent'] = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    }

    $row = pg_consent_log_row($event);

    if (!is_array($row) || !pg_consent_log_ready()) {
        return 0;
    }

    // Every value quoted, as before: an int is written as '5'.
    if (!db_q("INSERT INTO consent_log (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", array_map('strval', array_values($row)))) {
        return 0;
    }

    $id = (int) mysqli_insert_id(db::$con);

    if (($event['announce'] ?? true) && function_exists('pg_announce_consent_changed')) {
        pg_announce_consent_changed($id, $row);
    }

    return $id;
}

/**
 * The SQL condition that finds a person's rows: by token (given, or made from
 * 'email'), user or contact, any of them.
 *
 * @param array $person  any of email, person_token, user_id, contact_id, and
 *                       previous_email or previous_token: an address the
 *                       person had before this request, whose rows are
 *                       theirs as well
 * @return string  '' when the person has no identifier
 */
function pg_consent_log_person_where(array $person)
{
    $conditions = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

    // An address stands under the mark of each key the site has had.
    $marks = array();

    foreach (array('person_token' => 'email', 'previous_token' => 'previous_email') as $token => $email) {
        $marks = array_merge($marks, (isset($person[$token]) && pg_privacy_is_person_token($person[$token]))
            ? array($person[$token])
            : pg_person_marks(isset($person[$email]) ? $person[$email] : ''));
    }

    foreach (array_unique($marks) as $mark) {
        $conditions[] = "person_token = '" . $mark . "'";
    }

    foreach (array('user_id', 'contact_id') as $column) {
        $id = isset($person[$column]) ? (int) $person[$column] : 0;

        if ($id > 0) {
            $conditions[] = $column . " = '" . $id . "'";
        }
    }

    return $conditions ? '(' . implode(' OR ', $conditions) . ')' : '';
}

/**
 * A person's consent rows, newest first. Of a contact number given again, a
 * yes of the one who had it before is left out, as every reader of the log
 * does; a no stays.
 *
 * @param array $person  see pg_consent_log_person_where()
 * @param int   $limit
 * @return array[]
 */
function pg_consent_log_rows(array $person, $limit = 1000)
{
    $where = pg_consent_log_person_where($person);

    if (($where === '') || !pg_consent_log_ready()) {
        return array();
    }

    $contact_id = isset($person['contact_id']) ? (int) $person['contact_id'] : 0;

    if ($contact_id > 0) {
        // What the address or the account finds is the person's whatever the number.
        $others = pg_consent_log_person_where(array('contact_id' => 0) + $person);
        $where .= pg_contact_since_sql('consent_log', $contact_id, '', "consent_log.status = 'refused'" . (($others !== '') ? ' OR ' . $others : ''));
    }

    $rows = db_items(
        "SELECT id, created_at, person_token, user_id, contact_id, channel, purpose, status, source, ip, user_agent
        FROM consent_log
        WHERE " . $where . "
        ORDER BY created_at DESC, id DESC
        LIMIT " . max(1, min(10000, (int) $limit))
    );

    return is_array($rows) ? $rows : array();
}

/**
 * The current answer of each channel and purpose: the newest row of each
 * (by created_at, then id), in any order of input.
 *
 * @param array[] $rows  consent_log rows
 * @return array  "channel:purpose" => row, sorted by key
 */
function pg_consent_log_current(array $rows)
{
    $current = array();

    foreach ($rows as $row) {
        if (!is_array($row) || !isset($row['channel'], $row['purpose'])) {
            continue;
        }

        $key = $row['channel'] . ':' . $row['purpose'];

        if (!isset($current[$key])) {
            $current[$key] = $row;
            continue;
        }

        $held = $current[$key];
        $newer = ((int) $row['created_at'] > (int) $held['created_at'])
            || (((int) $row['created_at'] === (int) $held['created_at']) && ((int) ($row['id'] ?? 0) > (int) ($held['id'] ?? 0)));

        if ($newer) {
            $current[$key] = $row;
        }
    }

    ksort($current);

    return $current;
}

/**
 * The status a person's answer is recorded as, or '' when it repeats the last
 * recorded one. Pure. Nothing recorded yet, or only a pending request (a
 * confirmation mail not answered), counts as no answer: any answer is new.
 *
 * @param array|null $last    the newest row for that channel and purpose (an
 *                            entry of pg_consent_log_current()), or null
 * @param bool       $answer  true = yes
 * @return string  'granted', 'refused' or ''
 */
function pg_consent_log_change($last, $answer)
{
    $status = $answer ? 'granted' : 'refused';

    if (is_array($last) && isset($last['status']) && ((string) $last['status'] === $status)) {
        return '';
    }

    return $status;
}

/**
 * Whether a confirmation mail was sent after the person's last no and is not
 * answered yet: the same no, said again, is then an answer to that mail and
 * is recorded (pg_fs_refused_since() reads it). E-mail only. Pure.
 *
 * @param array      $current  pg_consent_log_current() of the person
 * @param array|null $last     the no recorded last
 * @return bool
 */
function pg_consent_log_mail_waits(array $current, $last)
{
    foreach ($current as $key => $row) {
        if ((strpos((string) $key, 'email:') === 0) && (($row['status'] ?? '') === 'pending')
            && ((int) ($row['created_at'] ?? 0) >= (int) ($last['created_at'] ?? 0))) {
            return true;
        }
    }

    return false;
}

/**
 * The rows a set of answers needs against the person's current answers: one
 * per answer that differs from the last recorded one, and a no again after a
 * confirmation mail (pg_consent_log_mail_waits()). Pure.
 *
 * @param array $current  pg_consent_log_current() of the person
 * @param array $answers  "channel:purpose" => bool
 * @return array[]  list of array('channel' => .., 'purpose' => .., 'status' => ..)
 *                  in the order of $answers; a key that does not split into
 *                  a valid channel and purpose (pg_consent_log_purpose_valid())
 *                  is skipped
 */
function pg_consent_log_changes(array $current, array $answers)
{
    $changes = array();

    foreach ($answers as $key => $answer) {
        $key = (string) $key;
        $parts = explode(':', $key, 2);

        // The purpose keeps its own colon: "email:group:12" is email, group:12.
        if ((count($parts) !== 2) || !pg_consent_log_purpose_valid($parts[0], $parts[1])) {
            continue;
        }

        $status = pg_consent_log_change(isset($current[$key]) ? $current[$key] : null, $answer);

        if (($status === '') && !$answer && ($parts[0] === 'email') && pg_consent_log_mail_waits($current, $current[$key])) {
            $status = 'refused';
        }

        if ($status !== '') {
            $changes[] = array('channel' => $parts[0], 'purpose' => $parts[1], 'status' => $status);
        }
    }

    return $changes;
}

/**
 * Where a set of answers came from: the screen, or staff who act as the
 * person ("Log in as this user"), whose address and browser are not the
 * person's. Pure.
 *
 * @param string $source    a pg_consent_log_sources() value
 * @param mixed  $software  $_SESSION['software']
 * @return array  source, and ip and user_agent (empty) for staff
 */
function pg_consent_answer_origin($source, $software)
{
    return pg_consent_staff_session($software)
        ? array('source' => 'panel', 'ip' => '', 'user_agent' => '')
        : array('source' => (string) $source);
}

/**
 * Record the answers a person gave on one screen. The person's rows are read
 * once and only the answers that differ from the last recorded ones are
 * written, so a form sent again, a second one-click unsubscribe or a save that
 * changed only the address adds nothing. The baseline is the log, not the
 * opt-in flags of the contact. Nothing is written before the upgrade, or for
 * a person with no identifier (the last answer could not be read).
 *
 * ip and user_agent are this request's (pg_consent_log_record()): the person
 * answers in their own request, unless staff act as them
 * (pg_consent_answer_origin()).
 *
 * @param array  $person   any of email (the address after the save),
 *                         person_token, user_id, contact_id, and
 *                         previous_email: the address before the save, whose
 *                         rows are read with the person's but never written
 * @param array  $answers  "channel:purpose" => bool, true = yes
 * @param string $source   a pg_consent_log_sources() value
 * @return int  rows written
 */
function pg_consent_log_answers(array $person, array $answers, $source)
{
    // Only the identifiers: the event's own fields come from the answer and the request.
    $person = array_intersect_key($person, array_flip(array('email', 'person_token', 'user_id', 'contact_id', 'previous_email')));

    // A row written keeps the person as they are after the save.
    $stored = $person;
    unset($stored['previous_email']);

    if (!$answers || (pg_consent_log_person_where($stored) === '') || !pg_consent_log_ready()) {
        return 0;
    }

    $changes = pg_consent_log_changes(pg_consent_log_current(pg_consent_log_rows($person)), $answers);
    $written = 0;
    $origin = pg_consent_answer_origin($source, $_SESSION['software'] ?? null);

    // Only a write that proves the address is the person's own lifts a
    // bounce or complaint block: anyone can type any address into a public
    // form or a checkout.
    $proves = in_array((string) $source, pg_consent_log_proving_sources(), true) && function_exists('pg_mail_bounce_clear');

    foreach ($changes as $change) {
        if (pg_consent_log_record($change + $origin + $stored) > 0) {
            $written++;

            // The person's own yes to e-mail marketing is an explicit
            // resubscribe: a bounce or complaint block on the address lifts.
            if ($proves && pg_consent_log_resubscribes($change) && isset($stored['email'])) {
                pg_mail_bounce_clear($stored['email']);
            }
        }
    }

    // A changed address is a new address: an old block on it no longer
    // stands for the person who now gives it.
    if (
        $proves
        && isset($person['previous_email'], $stored['email'])
        && (strtolower(trim((string) $person['previous_email'])) !== strtolower(trim((string) $stored['email'])))
    ) {
        pg_mail_bounce_clear($stored['email']);
    }

    return $written;
}

/**
 * The consent sources whose writes prove the address belongs to the person:
 * a signed-in person's own account, the page behind the link mailed to it, or
 * staff in the panel. Only these (and
 * the double opt-in confirmation, pg_fs_confirm()) lift a bounce or
 * complaint block. An account that has not confirmed its address, a public
 * form, a checkout, a sign-up, an import, the API,
 * İYS and the cookie banner record consent but never clear. Pure.
 *
 * @return string[]
 */
function pg_consent_log_proving_sources()
{
    return array('account', 'signup_link', 'panel');
}

/**
 * Whether a recorded change is a yes to e-mail marketing (the global opt-in
 * or a list), which clears a bounce block on the address. Pure.
 *
 * @param array $change  channel, purpose, status
 * @return bool
 */
function pg_consent_log_resubscribes(array $change)
{
    return (isset($change['channel'], $change['status']) && ($change['channel'] === 'email') && ($change['status'] === 'granted'));
}

/**
 * The contacts.opt_in a sign-up or a checkout writes, or null when it writes
 * none. Pure. Where the e-mail box was asked the answer is written ('1' only
 * for a 1). Where it was not (a registration or membership widget without
 * the box, a provider sign-up, a checkout that did not draw it), an existing
 * contact keeps the value it holds, and a contact made there starts at '0':
 * nobody is subscribed without having been asked, and the column's default
 * of 1 is never relied on.
 *
 * @param bool  $asked        the screen that posted drew the e-mail box
 * @param bool  $new_contact  the contact is made by this sign-up or checkout
 * @param mixed $answer       the box's value, 1 or '1' when ticked
 * @return string|null  '1', '0', or null to leave the contact's opt_in alone
 */
function pg_consent_contact_opt_in($asked, $new_contact, $answer)
{
    if ($asked) {
        return (is_scalar($answer) && ((string) (int) $answer === '1')) ? '1' : '0';
    }

    return $new_contact ? '0' : null;
}

/**
 * Whether staff act as a customer in this session: "Log in as this user", or
 * a ghost session. What they tick is no answer of the customer. Pure when
 * $software is given.
 *
 * @param mixed $software $_SESSION['software']
 * @return bool
 */
function pg_consent_staff_session($software)
{
    return is_array($software) && pg_lead_session_is_staff($software, false);
}

/**
 * The opt_in_displayed a checkout page posts, which says whether it draws the
 * e-mail box: 'true' for a buyer who is asked, 'false' for one subscribed
 * already, and '' (nobody asked) while staff act as the customer: an order
 * taken on the phone must not subscribe the caller. A yes the caller says is
 * written on the contact's own screen.
 *
 * @param bool $subscribed the contact is there and opted in
 * @return string 'true', 'false' or ''
 */
function pg_consent_checkout_box($subscribed)
{
    if ($subscribed) {
        return 'false';
    }

    return pg_consent_staff_session($_SESSION['software'] ?? null) ? '' : 'true';
}

/**
 * Takes the marketing boxes out of a checkout post while staff act as the
 * customer: a layout may draw them all the same, ticked. The contact keeps
 * its opt-in and nothing is logged; 'false' (subscribed already) stays.
 *
 * @param liveform $form
 * @return void
 */
function pg_consent_checkout_staff_quiet($form)
{
    if (!pg_consent_staff_session($_SESSION['software'] ?? null)) {
        return;
    }

    if ($form->get_field_value('opt_in_displayed') !== 'false') {
        $form->assign_field_value('opt_in_displayed', '');
    }

    foreach (array('opt_in', 'opt_in_sms_shown', 'opt_in_sms') as $name) {
        $form->assign_field_value($name, '');
    }
}

/**
 * The e-mail marketing answer a checkout records when it writes the box's
 * value to the contact, or array() when that value is not the buyer's own
 * answer. Pure. The system screens and the shipped layouts post
 * opt_in_displayed 'true' when they draw the box and 'false' when the
 * contact was opted in already; a designed express order posts 'true' only
 * while its tree draws the box, and nothing without it. Without 'true' the
 * contact is not written, or starts at 0 when the checkout made it
 * (pg_consent_contact_opt_in()). A custom billing
 * information or express order layout edited to leave the box out posts ''
 * (pg_layout_opt_in_marker()). While staff are ghosting, the box is answered by
 * the staff member, not by the customer.
 *
 * @param mixed $opt_in_displayed  the posted opt_in_displayed
 * @param mixed $ghost             $_SESSION['software']['ghost']
 * @param mixed $opt_in            the opt_in written to the contact, 0 or 1
 * @return array  "channel:purpose" => bool, for pg_consent_log_answers()
 */
function pg_consent_checkout_answers($opt_in_displayed, $ghost, $opt_in)
{
    if (($opt_in_displayed !== 'true') || $ghost) {
        return array();
    }

    return array('email:marketing' => ((int) $opt_in === 1));
}

/**
 * The person a checkout answer is recorded for. Pure. The billing address
 * only when validate_email_address() accepts it: an express order writes the
 * contact before its billing errors stop the order, and an address the
 * checkout refuses must not become the row's person token. The account and
 * the contact still name the person then.
 *
 * @param mixed $email       the billing e-mail address written to the contact
 * @param mixed $user_id     the buyer's account, empty for a guest
 * @param mixed $contact_id  the contact just updated
 * @return array  for pg_consent_log_answers()
 */
function pg_consent_checkout_person($email, $user_id, $contact_id)
{
    $person = array();

    if (is_string($email) && validate_email_address($email)) {
        $person['email'] = $email;
    }

    return $person + array('user_id' => (int) $user_id, 'contact_id' => (int) $contact_id);
}

/**
 * The SMS marketing answer of a checkout post, or array() when it is not the
 * buyer's own: the box marks itself with opt_in_sms_shown=1 where it is
 * drawn (a layout without it posts nothing, and its silence is no refusal),
 * a ghosting staff member answers for nobody, and a billing phone that is
 * not a mobile number gives no answer (pg_consent_sms_answers()). Pure.
 *
 * @param mixed $shown   the posted opt_in_sms_shown
 * @param mixed $ghost   $_SESSION['software']['ghost']
 * @param mixed $phone   the billing phone number written to the order
 * @param mixed $posted  the posted opt_in_sms, '1' when ticked
 * @param mixed $country the billing country written to the order
 * @return array  "channel:purpose" => bool, for pg_consent_log_checkout()
 */
function pg_consent_checkout_sms_answers($shown, $ghost, $phone, $posted, $country = '')
{
    if ($ghost || !is_scalar($shown) || ((string) $shown !== '1')) {
        return array();
    }

    return pg_consent_sms_answers(true, pg_consent_sms_number_known($phone, $country), $posted);
}

/**
 * Record the e-mail marketing answer a checkout has just written to the
 * contact (billing_information.php, express_order.php, submit_order()). It is
 * called right after the write that carries opt_in, by the handlers where the
 * contact is updated and by pg_checkout_opt_in_alone() where it is not, so the
 * log holds what the contact holds: a submit refused or never paid afterwards
 * keeps its row. A repeated answer writes nothing (pg_consent_log_answers()).
 *
 * @param mixed $email             the billing e-mail address written to the contact
 * @param mixed $user_id           the buyer's account, empty for a guest
 * @param mixed $contact_id        the contact just updated
 * @param mixed $opt_in_displayed  the posted opt_in_displayed
 * @param mixed $ghost             $_SESSION['software']['ghost']
 * @param mixed $opt_in            the opt_in written to the contact, 0 or 1
 * @param array $sms               pg_consent_checkout_sms_answers(), written in the same call
 * @return int  rows written
 */
function pg_consent_log_checkout($email, $user_id, $contact_id, $opt_in_displayed, $ghost, $opt_in, array $sms = array())
{
    $answers = pg_consent_checkout_answers($opt_in_displayed, $ghost, $opt_in) + $sms;

    if (!$answers) {
        return 0;
    }

    return pg_consent_log_answers(pg_consent_checkout_person($email, $user_id, $contact_id), $answers, 'checkout');
}

/**
 * Whether the SMS marketing box is drawn: only while the site can send SMS
 * (a provider switched on with a complete account, pg_sms_ready()) and the
 * screen has a mobile number to send to, either one it asks for or the one
 * the contact holds. A site without SMS draws nothing new. Pure when
 * $sms_ready is given.
 *
 * @param bool      $has_number  the screen asks for the mobile number, or
 *                               the contact's number is one (pg_consent_sms_number_known())
 * @param bool|null $sms_ready   whether SMS is on; read from the site when null
 * @return bool
 */
function pg_consent_sms_offered($has_number, $sms_ready = null)
{
    if ($sms_ready === null) {
        $sms_ready = function_exists('pg_sms_ready') && pg_sms_ready();
    }

    return (bool) $sms_ready && (bool) $has_number;
}

/**
 * Whether a stored or posted number is one an SMS can go to
 * (pg_sms_number()). Pure.
 *
 * @param mixed        $number  contacts.mobile_phone, or the posted value
 * @param string|array $country the person's, as pg_sms_number() takes it
 * @return bool
 */
function pg_consent_sms_number_known($number, $country = '')
{
    return function_exists('pg_sms_number') && is_scalar($number) && (pg_sms_number((string) $number, $country) !== '');
}

/**
 * Whether the SMS box starts ticked on a screen that shows the person's
 * answer (the e-mail preferences): unticked only after a recorded refusal.
 * The log is the record of the SMS answer; a person with no answer yet starts
 * ticked, as the e-mail box of a contact stored with the default opt-in does.
 * Pure.
 *
 * @param array $current  pg_consent_log_current() of the person
 * @return bool
 */
function pg_consent_sms_start(array $current)
{
    return !(isset($current['sms:marketing']['status']) && ($current['sms:marketing']['status'] === 'refused'));
}

/**
 * The SMS marketing answer of a post, or array() when the box was not on the
 * screen or the person has no mobile number (no number, no answer). Pure.
 *
 * @param bool  $asked         the screen drew the box
 * @param bool  $number_known  the contact's number after the save is one (pg_consent_sms_number_known())
 * @param mixed $posted        the posted opt_in_sms, '1' when ticked
 * @return array  "channel:purpose" => bool, for pg_consent_log_answers()
 */
function pg_consent_sms_answers($asked, $number_known, $posted)
{
    if (!$asked || !$number_known) {
        return array();
    }

    return array('sms:marketing' => (is_scalar($posted) && ((string) $posted === '1')));
}

/**
 * The SMS box's start state for a person, read from their log rows.
 *
 * @param array $person  see pg_consent_log_person_where()
 * @return bool
 */
function pg_consent_sms_start_for(array $person)
{
    return pg_consent_sms_start(pg_consent_log_current(pg_consent_log_rows($person)));
}

/**
 * Whether a checkout draws the SMS box: while it is offered (the checkout
 * asks the billing phone number) and the person has not said yes already,
 * as the e-mail box is drawn only for a contact not opted in. Pure.
 *
 * @param array $current  pg_consent_log_current() of the buyer
 * @param bool  $offered  pg_consent_sms_offered()
 * @return bool
 */
function pg_consent_sms_checkout_ask(array $current, $offered)
{
    return (bool) $offered
        && !(isset($current['sms:marketing']['status']) && ($current['sms:marketing']['status'] === 'granted'));
}

/**
 * Whether a checkout draws the SMS box for this buyer, read from their log
 * rows. Guests with no contact yet have no rows.
 *
 * @param array|null $contact  the buyer's contacts row (id, email_address), or none
 * @return bool
 */
function pg_consent_sms_checkout_shown($contact)
{
    // Staff who act as the customer are not asked for them.
    if (!pg_consent_sms_offered(true) || pg_consent_staff_session($_SESSION['software'] ?? null)) {
        return false;
    }

    $contact = is_array($contact) ? $contact : array();
    $person = pg_consent_checkout_person(isset($contact['email_address']) ? $contact['email_address'] : '', 0, isset($contact['id']) ? $contact['id'] : 0);

    return pg_consent_sms_checkout_ask(pg_consent_log_current(pg_consent_log_rows($person)), true);
}

/**
 * The SMS box row of the classic billing information and express order
 * tables, with its opt_in_sms_shown mark.
 *
 * @param liveform $form
 * @return string
 */
function pg_consent_sms_checkout_row($form)
{
    return
        '<tr>
            <td>&nbsp;</td>
            <td>' . $form->output_field(array('type' => 'checkbox', 'name' => 'opt_in_sms', 'id' => 'opt_in_sms', 'value' => '1', 'class' => 'software_input_checkbox')) . '<label for="opt_in_sms"> ' . h(pg_sms_opt_in_label()) . '</label><input type="hidden" name="opt_in_sms_shown" value="1"></td>
        </tr>';
}

/**
 * Whether a contact holds a mobile number an SMS can go to, read by the
 * contact's own country (pg_sms_contact_number()).
 *
 * @param int $contact_id
 * @return bool
 */
function pg_consent_sms_contact_known($contact_id)
{
    return function_exists('pg_sms_contact_number') && (pg_sms_contact_number((int) $contact_id) !== '');
}


/**
 * What erasing a person does to each table that holds their data, in the
 * order it is done; the entries with a mark run after all the others.
 *
 * find:      how the person's rows are found, column => the list of the
 *            erasure's scope it is matched against (pg_privacy_erase_scope());
 *            the conditions are joined with OR.
 * action:    delete removes the rows; anonymise keeps them (an order, an ERP
 *            invoice or waybill kept for the legal retention period, a
 *            comment kept on its page, a consent kept as proof) and replaces
 *            the columns in fields.
 * fields:    column => new value. '{name}' is "Deleted customer" and
 *            '{token}' the person token of the address the column holds
 *            (pg_privacy_erase_token()); any other value is written as it
 *            is. An empty comment name is shown as "Anonymous".
 *
 * A column not listed is kept: amounts, dates, statuses, products, payment
 * and carrier references, the country (tax reports read it). An entry keyed
 * otherwise than its table names it in 'table'; one that replaces only a
 * part of the inventory's categories names that part in 'categories'. An
 * entry with 'files' has no table: that function finds and removes.
 *
 * last:      the mark of an entry on a table the person or their records
 *            are found by (pg_privacy_erase_scope()). It runs only when
 *            every entry before it has succeeded, so an erasure that stops
 *            still finds the person when it is finished. 1 the finders of
 *            single records, 2 those other finders are found by, 3 the
 *            person's contact and account, 4 their requests, which hold
 *            the address the answer goes to.
 *
 * @return array  key => find, action, fields, and table when it is not the key
 */
function pg_privacy_erase_tables()
{
    $user = array('user_id' => 'user_ids');

    return array(
        'ship_tos' => array('find' => array('order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'ship_to_name' => '',
            'salutation'   => '',
            'first_name'   => '{name}',
            'last_name'    => '',
            'company'      => '',
            'address_1'    => '',
            'address_2'    => '',
            // Added by a later step: an older site without it skips it.
            'district'     => '',
            'city'         => '',
            'state'        => '',
            'zip_code'     => '',
            'phone_number' => '',
        )),
        'order_documents' => array('find' => array('order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'ip'         => '',
            'user_agent' => '',
        )),
        'order_returns' => array('last' => 1, 'find' => array('order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'customer_note' => '',
            'decision_note' => '',
            'requested_by'  => 0,
        )),
        // What a refund was for is emptied when it is settled; one that waits
        // loses the shop's sentence to the buyer alone
        // (_pg_privacy_erase_apply_order_refund_attempts()).
        'order_refund_attempts' => array('find' => array('order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'message' => '',
        )),
        // A payment's record row holds its amount there and names nobody.
        'order_refunds' => array('find' => array('order_id' => 'order_ids'), 'where' => "(refund_type <> 'gift_card_rest_paid')", 'action' => 'anonymise', 'fields' => array(
            'notes' => '',
        )),
        // A label's document holds the recipient's address: the files go
        // (_pg_privacy_erase_apply_shipment_labels()), the rows stay with
        // the order; their reference and barcode name nobody.
        'shipment_labels' => array('find' => array('order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'label_file' => '',
        )),
        // The ad services' events of the person's orders, sent or not: the
        // buyer's ids and what each order said; and their Lead and sign-up
        // rows, which have no order, found by the hashed e-mail they hold.
        'ad_conversion_events' => array('last' => 1, 'find' => array('order_id' => 'order_ids', 'id' => 'ad_conversion_ids'), 'action' => 'delete', 'fields' => array()),
        // A card the person bought loses the sender's name and message, a
        // card sent to them the address (_pg_privacy_erase_apply_gift_cards()).
        'gift_cards' => array('find' => array('order_id' => 'order_ids', 'recipient_email_address' => 'emails'), 'action' => 'anonymise', 'fields' => array(
            'from_name'               => '',
            'message'                 => '',
            'recipient_email_address' => '',
        )),
        // The order line a card is issued from holds the same three, also
        // before the order is paid (_pg_privacy_erase_apply_order_item_gift_cards()).
        'order_item_gift_cards' => array('find' => array('order_id' => 'order_ids', 'recipient_email_address' => 'emails'), 'action' => 'anonymise', 'fields' => array(
            'from_name'               => '',
            'message'                 => '',
            'recipient_email_address' => '',
        )),
        // The person's store credit is voided and no longer names their
        // account (_pg_privacy_erase_apply_store_credit()); the cards stay
        // with the orders that spent them.
        'store_credit' => array('table' => 'gift_cards', 'find' => $user, 'action' => 'anonymise', 'fields' => array(
            'user_id' => 0,
        )),
        // A subscription the store charges from the person's stored card
        // ends and the service forgets the card
        // (_pg_privacy_erase_apply_subscriptions()); the row stays with the
        // orders it made, without the card or the account.
        'subscriptions' => array('find' => array('user_id' => 'user_ids', 'order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'card_ref'   => '',
            'card_last4' => '',
            'user_id'    => 0,
            // The entry goes with the address book.
            'address_book_id' => null,
            // The person's own words, as the answers of their orders.
            'line_answers' => null,
        )),
        // The site log's lines written with a line of the trails about the
        // person (includes/fn/privacy_copied_texts.php). Before those trails,
        // whose old words find them.
        'site_log' => array('table' => 'log', 'find' => array('log_id' => 'site_log_ids'), 'action' => 'anonymise', 'categories' => array('identity', 'contact'), 'fields' => array(
            'log_description' => '{name}',
        )),
        // The audit trail of a product the person sold to the store: their
        // name in what the product said, not the product itself.
        'product_audit' => array('last' => 1, 'table' => 'audit_log', 'find' => array('id' => 'product_audit_ids'), 'action' => 'anonymise', 'categories' => array('identity'), 'fields' => array(
            'label' => '{name}',
        )),
        // The addresses that open a paper of theirs without a sign-in: no
        // table, the entry's function counts them and takes them out of use.
        'public_addresses' => array('files' => 'pg_privacy_public_addresses_close', 'find' => array('id' => 'public_addresses'), 'action' => 'delete', 'fields' => array()),
        // An import's report keeps whom it skipped by name or address.
        'import_reports' => array('table' => 'imports', 'find' => array('id' => 'import_report_ids'), 'action' => 'anonymise', 'fields' => array(
            'report' => '',
        )),
        // An import knows a row again by its source key, which may be the
        // address: a one-way hash stands for it, and the uploaded files that
        // hold them go (includes/fn/privacy_imports.php).
        'import_items' => array('find' => array('id' => 'import_item_ids'), 'action' => 'anonymise', 'fields' => array(
            'source_key' => '',
        )),
        'import_files' => array('files' => 'pg_privacy_import_files_delete', 'find' => array('id' => 'import_file_ids'), 'action' => 'delete', 'fields' => array()),
        // An import that waits or runs leaves the person's rows out
        // (includes/fn/privacy_waiting_imports.php).
        'waiting_imports' => array('files' => 'pg_privacy_waiting_imports', 'find' => array('email' => 'plain_emails'), 'action' => 'delete', 'fields' => array()),
        // What was noted when something was sent: the number in a key code's
        // note, not the note, and the address of a reconciliation letter
        // (includes/fn/privacy_sent_copies.php).
        'key_code_notes' => array('table' => 'key_codes', 'find' => array('id' => 'key_code_note_ids'), 'action' => 'anonymise', 'fields' => array(
            'notes' => '',
        )),
        'erp_reconciliation_log' => array('find' => array('id' => 'reconciliation_letter_ids'), 'action' => 'anonymise', 'fields' => array(
            'sent_to' => '{token}',
        )),
        // The number of a confirmed EU VAT id goes in every case, with its
        // copies (includes/fn/privacy_vat_ids.php). The notes of invoices are
        // searched by the numbers of the orders and the checks: these go last.
        'order_vat_ids' => array('last' => 1, 'table' => 'orders', 'find' => array('id' => 'order_ids'), 'where' => "((vat_id NOT IN ('', '" . PG_VAT_ID_ERASED . "')) OR (vat_request_id <> ''))", 'action' => 'anonymise', 'categories' => array('order_payment'), 'fields' => array(
            'vat_id'         => PG_VAT_ID_ERASED,
            'vat_request_id' => '',
        )),
        'subscription_vat_checks' => array('last' => 1, 'table' => 'subscription_events', 'find' => array('id' => 'vat_check_ids'), 'action' => 'anonymise', 'categories' => array('order_payment'), 'fields' => array(
            'detail' => PG_VAT_ID_ERASED,
        )),
        'invoice_vat_notes' => array('table' => 'erp_invoices', 'find' => array('id' => 'vat_note_ids'), 'action' => 'anonymise', 'categories' => array('order_payment'), 'fields' => array(
            'notes' => '',
        )),
        // An order line of anybody that names the person as its watcher.
        'order_line_watchers' => array('table' => 'order_items', 'find' => array('id' => 'line_watcher_ids'), 'action' => 'anonymise', 'categories' => array('contact'), 'fields' => array(
            'add_watcher' => '',
        )),
        // The events about them an application or a chat service has not been
        // sent yet go out without them (includes/fn/privacy_webhook_queue.php).
        'webhook_queue' => array('table' => 'api_webhook_queue', 'find' => array('id' => 'webhook_event_ids'), 'action' => 'anonymise', 'fields' => array(
            'payload' => '{name}',
        )),
        // What flows hold of the person (includes/fn/privacy_flows.php): the
        // events and starts no run has taken yet go, their runs still going
        // are cancelled. Before the assistants' jobs, whose end moves an
        // open run on; what the runs keep goes further down.
        'ws_events_in'                 => array('find' => array('id' => 'flow_event_ids'), 'action' => 'delete', 'fields' => array()),
        'ws_scheduled_queue'           => array('find' => array('id' => 'flow_start_ids'), 'action' => 'delete', 'fields' => array()),
        'ws_flow_runs_open'            => array('table' => 'ws_flow_runs', 'find' => array('id' => 'flow_open_ids'), 'action' => 'anonymise', 'fields' => array('status' => 'cancelled')),
        // Other people's that mention the person in their words go on without
        // the mention.
        'ws_events_in_said'            => array('table' => 'ws_events_in', 'find' => array('id' => 'flow_said_event_ids'), 'action' => 'anonymise', 'fields' => array('payload' => '{name}')),
        'ws_scheduled_queue_said'      => array('table' => 'ws_scheduled_queue', 'find' => array('id' => 'flow_said_start_ids'), 'action' => 'anonymise', 'fields' => array('context' => '{name}')),
        'ws_flow_runs_said'            => array('table' => 'ws_flow_runs', 'find' => array('id' => 'flow_said_run_ids'), 'action' => 'anonymise', 'fields' => array('context' => '{name}')),
        // The records an assistant's job worked on and the lines of its log,
        // then the changes proposed to the contact or the person's current
        // account in the Workspace, a card of many records included: who,
        // when and which fields stay (includes/fn/privacy_ws_records.php).
        'ws_assist_items' => array('find' => array('id' => 'ws_item_ids'), 'action' => 'anonymise', 'fields' => array(
            'title' => '{name}', 'question' => '', 'answer' => '', 'note' => '',
        )),
        'ws_assist_jobs' => array('find' => array('id' => 'ws_job_ids'), 'action' => 'anonymise', 'fields' => array(
            'log' => '{name}',
        )),
        'ws_ai_changes' => array('find' => array('id' => 'ws_change_ids'), 'action' => 'anonymise', 'fields' => array(
            'fields' => '', 'snapshot' => '', 'reason' => '', 'error' => '',
        )),
        // The ERP audit trail's lines of the person's current account, and
        // those with their e-mail address: the name goes, the row stays (_pg_privacy_erase_apply_erp_audit_log()).
        // Before the accounts, whose old title finds the log lines.
        // So do the addresses its letters and documents were e-mailed to.
        // The IP address a line was written from stays, so the summary names
        // less than the inventory holds.
        'erp_audit_log' => array('last' => 1, 'find' => array('id' => 'erp_audit_ids'), 'action' => 'anonymise', 'categories' => array('identity', 'contact'), 'fields' => array(
            'label' => '{name}',
        )),
        // The words a movement took from the bank's line, which may cut or turn
        // the name: they go whole, the line itself keeps them. The account's
        // row first, as the movement finds it.
        'erp_bank_ledger' => array('table' => 'erp_account_transactions', 'find' => array('id' => 'bank_ledger_ids'), 'action' => 'anonymise', 'fields' => array(
            'description' => lang('Bank statement line'),
        )),
        'erp_bank_cash' => array('last' => 1, 'table' => 'erp_cash_transactions', 'find' => array('id' => 'bank_cash_ids'), 'action' => 'anonymise', 'fields' => array(
            'description' => lang('Bank statement line'),
        )),
        'erp_accounts' => array('last' => 2, 'find' => array('id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'title'            => '{name}',
            'tax_number'       => '',
            'tax_office'       => '',
            'email'            => '{token}',
            'invoice_email'    => '',
            'phone'            => '',
            'address'          => '',
            'district'         => '',
            'city'             => '',
            'state'            => '',
            'postcode'         => '',
            'einvoice_alias'   => '',
            'einvoice_aliases' => '',
            'notes'            => '',
            'contact_id'       => 0,
        )),
        'erp_invoices' => array('last' => 1, 'find' => array('account_id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'account_title'      => '{name}',
            'account_tax_number' => '',
            'account_tax_office' => '',
            'account_address'    => '',
            'account_district'   => '',
            'account_city'       => '',
            'account_state'      => '',
            'account_postcode'   => '',
            'account_email'      => '{token}',
        )),
        'erp_quotes' => array('find' => array('account_id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'form_data' => '',
        )),
        // A repeat would go on billing the emptied account, from its own copy
        // of the invoice's lines and note
        // (_pg_privacy_erase_apply_erp_invoice_recurrences()).
        'erp_invoice_recurrences' => array('find' => array('account_id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'status'     => 'stopped',
            'form_data'  => '',
            'last_error' => '',
        )),
        'erp_waybills' => array('find' => array('account_id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'ship_to_title'      => '{name}',
            'ship_to_address'    => '',
            'ship_to_district'   => '',
            'ship_to_city'       => '',
            'ship_to_state'      => '',
            'account_title'      => '{name}',
            'account_tax_number' => '',
            'account_tax_office' => '',
            'account_address'    => '',
            'account_district'   => '',
            'account_city'       => '',
            'account_state'      => '',
            'account_postcode'   => '',
        )),
        // The copy of the name and tax number. The amount, the till, the date
        // and the account stay: they are the books.
        'erp_cash_transactions' => array('find' => array('account_id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'account_title'      => '{name}',
            'account_tax_number' => '',
        )),
        'erp_cheques' => array('find' => array('account_id' => 'account_ids'), 'action' => 'anonymise', 'fields' => array(
            'account_title'      => '{name}',
            'account_tax_number' => '',
        )),
        // The log of the e-mails a document went out in: the address and the
        // covering text that greets the person. A company's document sent to
        // the person too loses only their address
        // (_pg_privacy_erase_apply_erp_document_mails()).
        'erp_document_mails' => array('last' => 1, 'find' => array('id' => 'document_mail_ids'), 'action' => 'anonymise', 'fields' => array(
            'to_address' => '{token}',
            'message'    => '',
        )),
        // The proofs of the order's lines keep their versions, states and
        // days; what was written and the files, which may show the person's
        // own words, go (_pg_privacy_erase_apply_order_item_proofs()).
        'order_item_proofs' => array('find' => array('order_id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'note'        => '',
            'answer_name' => '',
            'answer_note' => '',
        )),
        // A statement of withdrawal stays with its order as the order does;
        // one made for somebody else's order is found by its account or its
        // address.
        'order_withdrawals' => array('find' => array('order_id' => 'order_ids', 'user_id' => 'user_ids', 'email' => 'emails'), 'action' => 'anonymise', 'fields' => array(
            'name'       => '{name}',
            'email'      => '{token}',
            'note'       => '',
            'staff_note' => '',
            'user_id'    => 0,
        )),
        'comments' => array('find' => array('created_user_id' => 'user_ids'), 'action' => 'anonymise', 'fields' => array(
            'name'            => '',
            'created_user_id' => 0,
        ), 'last' => 2),
        // A staff member's answer under a guest's prototype comment stays in
        // its thread without their name or account.
        'prototype_comments' => array('find' => $user, 'action' => 'anonymise', 'fields' => array(
            'author_name' => '{name}',
            'user_id'     => 0,
        )),
        // A verdict on a prototype link that names the person as its approver
        // stays with the design, sealed to its draft, without the name typed
        // or the note; then the link no longer names the approver, so no
        // mail of the review goes to the address.
        'prototype_verdicts' => array('find' => array('link_id' => 'prototype_link_ids'), 'action' => 'anonymise', 'fields' => array(
            'author_name' => '{name}',
            'note'        => '',
        )),
        'prototype_link_approvers' => array('last' => 1, 'table' => 'prototype_links', 'find' => array('approver_email' => 'emails'), 'action' => 'anonymise', 'fields' => array(
            'approver_name'  => '',
            'approver_email' => '',
        )),
        // What a Fediverse account sent goes whole, as a block or a Delete
        // of the account removes it (_pg_privacy_erase_apply_remote_comments()).
        // Found by the ids written down when the erasure begins, as the
        // account's address is not kept.
        'remote_comments' => array('last' => 2, 'table' => 'comments', 'find' => array('id' => 'remote_comment_ids'), 'action' => 'delete', 'fields' => array()),
        // A Fediverse account that only follows the site or liked and
        // boosted its posts has no comment: its follower row and reactions
        // are found by themselves, or the erasure would leave them.
        'ap_followers' => array('find' => array('id' => 'ap_follower_ids'), 'action' => 'delete', 'fields' => array()),
        'ap_reactions' => array('find' => array('id' => 'ap_reaction_ids'), 'action' => 'delete', 'fields' => array()),
        // Not the refusals an erasure itself wrote (pg_consent_log_erasure()):
        // they hold nothing but the token.
        'consent_log' => array('find' => array('person_token' => 'tokens', 'user_id' => 'user_ids', 'contact_id' => 'contact_ids'), 'action' => 'anonymise', 'fields' => array(
            'user_id'    => 0,
            'contact_id' => 0,
            'ip'         => '',
            'user_agent' => '',
        ), 'where' => "(source <> 'erasure')"),
        'ws_approval_guests' => array('last' => 1, 'find' => array('email' => 'emails'), 'action' => 'anonymise', 'fields' => array(
            'name'          => '',
            'email'         => '{token}',
            'note'          => '',
            'decided_ip'    => '',
            'decided_agent' => '',
        )),
        // A cart quote keeps its products for the store; only whom it was
        // made for goes.
        // A customer visit on the Work Calendar stays on the team's plan; it
        // no longer names the person.
        'ws_events' => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'anonymise', 'fields' => array(
            'contact_id' => 0,
        )),
        // The person's rooms in the Workspace stay with what was said in
        // them; the names the software wrote there and the tie to the record
        // that goes do not (pg_privacy_ws_names_scope()). An e-mail, SMS or
        // WhatsApp conversation stays whole: only the retention rule names
        // conversations to this entry, an erasure never does.
        'ws_mail_conversations' => array('last' => 1, 'files' => 'pg_privacy_mail_conversations_erase', 'find' => array('id' => 'mail_conversation_ids'), 'action' => 'delete', 'fields' => array()),
        // The lines read the guest's name and the room, the channel's name the
        // guest's, the room is found by the channel's tie: hence the marks.
        'ws_own_lines' => array('table' => 'ws_messages', 'find' => array('id' => 'ws_line_ids'), 'action' => 'anonymise', 'fields' => array(
            'body' => '{name}',
        )),
        'ws_guest_sessions' => array('find' => array('guest_id' => 'ws_room_guest_ids'), 'action' => 'delete', 'fields' => array()),
        'ws_channels' => array('last' => 1, 'find' => array('id' => 'ws_channel_ids'), 'action' => 'anonymise', 'fields' => array(
            'name'       => '{name}',
            'contact_id' => 0,
        )),
        'ws_guests' => array('last' => 2, 'find' => array('id' => 'ws_guest_ids'), 'action' => 'anonymise', 'fields' => array(
            'name' => '{name}',
        )),
        // A person's own plan made for the customer stays its owner's; it no
        // longer names the person.
        'ws_personal_plans' => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'anonymise', 'fields' => array(
            'contact_id' => 0,
        )),
        'cart_quotes' => array('last' => 1, 'find' => array('contact_id' => 'contact_ids'), 'action' => 'anonymise', 'fields' => array(
            'contact_id' => 0,
        )),
        // A request about the person's data stays as the record that it was
        // answered (its kind, dates and status); whom it came from and what
        // was written go. The closed-requests rule finds it by id. A request
        // whose address was never proven is not a request yet: it is not
        // counted here and the erasure deletes it
        // (_pg_privacy_erase_unproven_requests()).
        'privacy_requests' => array('last' => 4, 'find' => array('id' => 'request_ids', 'contact_id' => 'contact_ids', 'user_id' => 'user_ids', 'email' => 'emails'), 'where' => '(received_at > 0)', 'action' => 'anonymise', 'fields' => array(
            'name'       => '{name}',
            'email'      => '{token}',
            'message'    => '',
            'answer'     => '',
            'contact_id' => 0,
            'user_id'    => 0,
        )),
        // The trail's lines about the person: the field list's columns are
        // replaced inside before_json and after_json
        // (_pg_privacy_erase_apply_audit_log()); who did what and when stays.
        // After the sections that replace a name only these lines still hold
        // (pg_privacy_person_names()).
        'audit_log' => array('last' => 2, 'find' => array('id' => 'audit_ids'), 'action' => 'anonymise', 'fields' => array(
            'label' => '',
        )),
        // Every run of a flow about the person stays without its names and
        // values (includes/fn/privacy_flows.php). Before the records that
        // find them.
        'ws_flow_runs'                 => array('last' => 1, 'find' => array('id' => 'flow_run_ids'), 'action' => 'anonymise', 'fields' => array('subject_type' => '', 'subject_id' => 0, 'context' => '')),
        // The Data table rows a flow added for the person's submissions
        // carry a copy of the answers: they go with them, out of the table
        // (_pg_privacy_erase_apply_ws_wtable_added()) and out of its bin.
        // Before the forms, whose ids find them.
        'ws_wtable_added'              => array('last' => 1, 'table' => 'ws_wtable_rows', 'find' => array('id' => 'wtable_added_ids'), 'action' => 'delete', 'fields' => array()),
        'ws_wtable_bin_added'          => array('last' => 1, 'table' => 'ws_wtable_row_bin', 'find' => array('id' => 'wtable_bin_added_ids'), 'action' => 'delete', 'fields' => array()),
        // The revisions of every item the erasure deletes or blanks: an old
        // copy would still hold what the record no longer does.
        'record_revisions'             => array('last' => 2, 'find' => array('form_id' => 'revision_form_ids'), 'action' => 'delete', 'fields' => array()),
        // The files an import of corrected records keeps to undo it hold the
        // records as they were (includes/fn/record_import_erase.php). No
        // table: the entry's function counts the files and takes out of them
        // the same records whose revisions go.
        'record_imports'               => array('files' => 'pg_record_import_erase', 'find' => array('form_id' => 'revision_form_ids'), 'action' => 'delete', 'fields' => array()),
        // The rows of imports of a list that were cut off and may still
        // go on (includes/fn/list_import_run_erase.php).
        'list_imports'                 => array('files' => 'pg_list_run_erase', 'find' => array('email' => 'emails'), 'action' => 'delete', 'fields' => array()),
        'files'                        => array('last' => 1, 'find' => array('id' => 'file_ids'), 'action' => 'delete', 'fields' => array()),
        // A field of somebody else's record that holds the person's address
        // (a colleague's e-mail, a gift recipient) loses only that value.
        'form_data_cells'              => array('last' => 1, 'table' => 'form_data', 'find' => array('id' => 'cell_ids'), 'action' => 'anonymise', 'fields' => array('data' => '')),
        'form_data'                    => array('last' => 1, 'find' => array('form_id' => 'gone_form_ids', 'order_id' => 'order_ids'), 'action' => 'delete', 'fields' => array()),
        'form_signatures'              => array('last' => 1, 'find' => array('form_id' => 'form_ids'), 'action' => 'delete', 'fields' => array()),
        // The names a record had before (a title can name the person).
        'form_old_address'             => array('find' => array('form_id' => 'form_ids'), 'action' => 'delete', 'fields' => array()),
        // The names its replaced files had (a file can be named after the person).
        'form_old_file'                => array('find' => array('form_id' => 'form_ids'), 'action' => 'delete', 'fields' => array()),
        // The SEO audit of the person's records: their scores, findings and
        // the links on and to them (_pg_privacy_erase_apply_seo_record()).
        'seo_record'                   => array('find' => array('submitted_form_id' => 'form_ids'), 'action' => 'delete', 'fields' => array()),
        // The person's applications go with their submissions, each with the
        // reviews given on it. A juror who is erased keeps their reviews on
        // others' entries, without name, address or a working link
        // (_pg_privacy_erase_apply_application_reviewers()).
        'application_reviews'          => array('find' => array('entry_id' => 'application_entry_ids'), 'action' => 'delete', 'fields' => array()),
        'application_entries'          => array('last' => 1, 'find' => array('form_id' => 'form_ids'), 'action' => 'delete', 'fields' => array()),
        'application_reviewers'        => array('find' => array('user_id' => 'user_ids', 'email' => 'emails'), 'action' => 'anonymise', 'fields' => array(
            'name'  => '',
            'email' => '{token}',
        )),
        // A submission other people answered on a public page stays in its
        // place with their answers, as the person's own comments do: its
        // texts are replaced, its files go and it names nobody
        // (_pg_privacy_erase_apply_kept_forms()).
        'kept_forms' => array('last' => 1, 'table' => 'forms', 'find' => array('id' => 'kept_form_ids'), 'action' => 'anonymise', 'categories' => array('identity', 'contact', 'messages', 'ip_cookie'), 'fields' => array(
            'user_id'        => 0,
            'contact_id'     => 0,
            'ip_address'     => 0,
            'tracking_code'  => '',
            'affiliate_code' => '',
            'http_referer'   => '',
            'quiz_score'     => 0,
            'gives_waiting'  => null,
            // The address made from the title; its code still opens it.
            'address_name'   => '',
        )),
        // A row another record keeps stays whole and no longer points to the
        // person; each column only where it is theirs
        // (_pg_privacy_erase_apply_shared_rows()). No 'last': it is told apart
        // by the lists of the person's records, which form_data holds, so it
        // is done before those go.
        'shared_rows' => array('table' => 'forms', 'find' => array('id' => 'linked_row_ids'), 'action' => 'anonymise', 'categories' => array('identity', 'ip_cookie'), 'fields' => array(
            'user_id'               => 0,
            'contact_id'            => 0,
            'last_modified_user_id' => 0,
            'ip_address'            => 0,
            'tracking_code'         => '',
            'affiliate_code'        => '',
            'http_referer'          => '',
            'gives_waiting'         => null,
        )),
        'forms'                        => array('last' => 1, 'find' => array('id' => 'gone_form_ids'), 'action' => 'delete', 'fields' => array()),
        'watchers'                     => array('find' => array('user_id' => 'user_ids', 'email_address' => 'emails'), 'action' => 'delete', 'fields' => array()),
        'wishlist_items'               => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // The comments the person liked count one like fewer
        // (_pg_privacy_erase_apply_comment_likes()).
        'comment_likes'                => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'record_likes'                 => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // The person is no longer named on a Data table's site access.
        'ws_wtable_site_people'        => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // The mail signature, the meeting address, the working hours.
        'ws_profiles'                  => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // What an hour of theirs is billed at.
        'ws_time_rates'                => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // What they allowed an assistant for good: for their own work, for a
        // channel or for the whole site.
        'ws_standing_leaves'           => array('find' => array('user_id' => 'user_ids', 'given_by' => 'user_ids'), 'action' => 'delete', 'fields' => array()),
        // The notes nobody else reads (includes/fn/privacy_own_notes.php).
        'ws_notes'                     => array('files' => 'pg_privacy_own_notes_erase', 'find' => $user, 'action' => 'delete', 'fields' => array()),
        // Their conversations with the assistants (includes/fn/privacy_own_talks.php).
        'ws_own_talks'                 => array('table' => 'ws_messages', 'files' => 'pg_privacy_own_talks_erasure', 'find' => $user, 'action' => 'delete', 'fields' => array()),
        // The Data tables nobody else opens (includes/fn/privacy_own_tables.php),
        // after the rows in them that were found by their form or run.
        'ws_wtables'                   => array('last' => 2, 'files' => 'pg_privacy_own_tables_erase', 'find' => $user, 'action' => 'delete', 'fields' => array()),
        'membership_activations'       => array('find' => array('contact_id' => 'contact_ids', 'user_id' => 'user_ids', 'email' => 'emails'), 'action' => 'delete', 'fields' => array()),
        'stock_notify'                 => array('find' => array('user_id' => 'user_ids', 'email_address' => 'emails'), 'action' => 'delete', 'fields' => array()),
        // The person's order rhythm, by the Customers Report's key of their
        // addresses or by their contact; the next nightly pass works it out
        // again only from orders that still name them.
        'customer_rhythm'              => array('find' => array('customer_key' => 'customer_keys', 'contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        // A booking stays on the staff agenda without naming the person; a
        // live one still to come is cancelled first, so its slot opens
        // (_pg_privacy_erase_apply_bookings()).
        'bookings' => array('last' => 2, 'find' => array('user_id' => 'user_ids', 'email' => 'emails', 'id' => 'booking_ids'), 'action' => 'anonymise', 'fields' => array(
            'name'         => '{name}',
            'email'        => '{token}',
            'phone'        => '',
            'notes'        => '',
            'manage_token' => '',
            'user_id'      => 0,
        )),
        // One the person made for somebody else is that one's: it stays as it
        // is and lets go of the account (_pg_privacy_erase_apply_other_bookings()).
        'other_bookings' => array('last' => 2, 'table' => 'bookings', 'find' => array('id' => 'other_booking_ids'), 'action' => 'anonymise', 'categories' => array('identity', 'contact'), 'fields' => array('user_id' => 0)),
        // A satisfaction survey's answer keeps its score, band and dates for
        // the report; whom it went to and what they wrote go, and so does
        // the answer link's hash, so the link left in the person's mailbox
        // no longer opens the row and writes a comment into it again. A send
        // still queued is cancelled and one still waiting for its answer is
        // closed first (_pg_privacy_erase_apply_feedback_responses()).
        'feedback_responses' => array('find' => array('contact_id' => 'contact_ids', 'person_hash' => 'feedback_hashes'), 'action' => 'anonymise', 'fields' => array(
            'contact_id'  => 0,
            'person_hash' => '',
            'recipient'   => '',
            'comment'     => null,
            'answers'     => null,
            'token_hash'  => null,
        )),
        // Their own assistant memory: a channel's and the general one have
        // no user_id.
        'ws_channel_memory'            => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // A volunteer goes whole: their shifts and hours, their documents
        // (whose files are in the scope's file_ids) and their profiles. A
        // place they held on a shift to come goes to the waitlist first
        // (_pg_privacy_erase_apply_volunteer_signups()).
        'volunteer_signups'            => array('find' => array('volunteer_id' => 'volunteer_ids'), 'action' => 'delete', 'fields' => array()),
        'volunteer_documents'          => array('last' => 1, 'find' => array('volunteer_id' => 'volunteer_ids'), 'action' => 'delete', 'fields' => array()),
        'volunteers'                   => array('last' => 2, 'find' => array('id' => 'volunteer_ids', 'contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        // A walk-in queue number keeps its service, state, desk and times
        // for the report; who took it goes, and its link stops opening. A
        // number still waiting or called leaves the queue first
        // (_pg_privacy_erase_apply_waiting_tickets()).
        'waiting_tickets' => array('find' => array('contact_id' => 'contact_ids', 'email' => 'emails', 'phone' => 'phones'), 'action' => 'anonymise', 'fields' => array(
            'name'       => '',
            'phone'      => '',
            'email'      => '',
            'contact_id' => 0,
            'priority'   => '',
            'token_hash' => '',
        )),
        // A member's course progress (lessons done, first open, completion)
        // goes whole; the course and its lessons stay.
        'course_progress'              => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'email_confirmations'          => array('find' => array('user_id' => 'user_ids', 'email' => 'emails'), 'action' => 'delete', 'fields' => array()),
        // The visitor journey: the visits tied to the contact, its own rows,
        // the score and the browser the contact's key points at. A visit
        // no contact holds is nobody's and stays until the keep period.
        'lead_visits'                  => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'contact_journey'              => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'contact_scores'               => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'lead_browsers'                => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'email_recipients'             => array('find' => array('contact_id' => 'contact_ids', 'email_address' => 'emails'), 'action' => 'delete', 'fields' => array()),
        // With the notices about the person's submissions and orders that
        // went to the staff.
        'mail_outbox'                  => array('last' => 1, 'find' => array('recipient' => 'emails', 'id' => 'mail_ids'), 'action' => 'delete', 'fields' => array()),
        // The bell's lines of messages to the person that could not be sent
        // (pg_mail_given_up_notices()): the queue drops a message sooner than
        // the bell, so they are found by the address they show.
        'mail_failed_bells'            => array('table' => 'notifications', 'find' => array('order_total' => 'emails'), 'where' => "(action = 'mail_failed')", 'action' => 'delete', 'fields' => array()),
        'mail_bounces'                 => array('find' => array('address' => 'bounce_keys'), 'action' => 'delete', 'fields' => array()),
        'sms_outbox'                   => array('last' => 1, 'find' => array('recipient' => 'phones', 'id' => 'booking_sms_ids'), 'action' => 'delete', 'fields' => array()),
        'whatsapp_outbox'              => array('find' => array('recipient' => 'phones', 'contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'whatsapp_inbox'               => array('find' => array('from_number' => 'phones', 'contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'chat_messages'                => array('last' => 1, 'find' => array('conversation_id' => 'conversation_ids'), 'action' => 'delete', 'fields' => array()),
        'chat_conversations'           => array('last' => 2, 'find' => array('id' => 'conversation_ids'), 'action' => 'delete', 'fields' => array()),
        'address_book'                 => array('find' => array('user' => 'user_ids'), 'action' => 'delete', 'fields' => array()),
        'push_subscriptions'           => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'site_push_subscription'       => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'user_passkeys'                => array('last' => 1, 'find' => $user, 'action' => 'delete', 'fields' => array()),
        'user_identities'              => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'user_mfa_recovery'            => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'user_mfa'                     => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        'auth_tokens'                  => array('find' => $user, 'action' => 'delete', 'fields' => array()),
        // The tax exemption certificates kept on the contact.
        'contact_tax_exemptions'       => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'opt_in'                       => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'contacts_contact_groups_xref' => array('find' => array('contact_id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        // A workflow table row keeps its place in its owner's table; only the
        // cells naming the person are emptied (_pg_privacy_erase_apply_ws_wtable_cells()).
        'ws_wtable_cells'              => array('last' => 1, 'table' => 'ws_wtable_rows', 'find' => array('id' => 'wtable_row_ids'), 'action' => 'anonymise', 'fields' => array('cells' => '')),
        // The rows in a table's bin are kept data too: the same cells are
        // emptied there (_pg_privacy_erase_apply_ws_wtable_bin_cells()).
        'ws_wtable_bin_cells'          => array('last' => 1, 'table' => 'ws_wtable_row_bin', 'find' => array('id' => 'wtable_bin_ids'), 'action' => 'anonymise', 'fields' => array('cells' => '')),
        // Orders go late: the person's other records are found through them,
        // so a run stopped half-way still reaches those records.
        'orders' => array('last' => 2, 'find' => array('id' => 'order_ids'), 'action' => 'anonymise', 'fields' => array(
            'billing_salutation'       => '',
            'billing_first_name'       => '{name}',
            'billing_last_name'        => '',
            'billing_company'          => '',
            'billing_address_1'        => '',
            'billing_address_2'        => '',
            'billing_city'             => '',
            'billing_state'            => '',
            'billing_zip_code'         => '',
            'billing_phone_number'     => '',
            'billing_fax_number'       => '',
            'billing_email_address'    => '{token}',
            'tax_number'               => '',
            'tax_office'               => '',
            'cardholder'               => '',
            'card_number'              => '',
            'expiration_month'         => '',
            'expiration_year'          => '',
            'cancellation_reason'      => '',
            'po_number'                => '',
            'card_verification_number' => '',
            'custom_field_1'           => '',
            'custom_field_2'           => '',
            'http_referer'             => '',
            'ip_address'               => 0,
            // The address and browser the legal documents were accepted
            // with (step 11.0.121). NULL is what an order from before the
            // column holds; a payment message that completes the order
            // later reads it as the two required documents accepted.
            'legal_acceptance'         => null,
            'notes'                    => null,
            'staff_note'               => null,
            // The person's own key code, whose notes may name them.
            'key_code'                 => '',
            'user_id'                  => 0,
            'contact_id'               => 0,
        )),
        'contacts'                     => array('last' => 3, 'find' => array('id' => 'contact_ids'), 'action' => 'delete', 'fields' => array()),
        'user'                         => array('last' => 3, 'find' => $user, 'action' => 'delete', 'fields' => array()),
    );
}

/**
 * The records whose revisions an erasure removes: those it deletes and
 * those whose field holding the person's address it blanks. Pure.
 *
 * @param array $form_ids      forms deleted
 * @param array $cell_form_ids forms of the fields blanked
 * @return array<int,int>
 */
function pg_privacy_erase_revision_form_ids(array $form_ids, array $cell_form_ids)
{
    $out = array();

    foreach (array_merge($form_ids, $cell_form_ids) as $id) {
        $id = (int) $id;

        if ($id > 0) {
            $out[$id] = $id;
        }
    }

    sort($out);

    return $out;
}

/**
 * What a kept section of the erasure replaces, in words: the labels of the
 * personal data inventory's categories for the section's table, as the
 * Privacy centre's Personal data table names them ("Identity, Contact,
 * Messages and notes"), or the entry's own 'categories'. A deleted section, or a table the inventory lacks,
 * gets ''. Never column names. Pure.
 *
 * @param string   $key        a key of pg_privacy_erase_tables()
 * @param array    $spec       its entry
 * @param array    $inventory  table => line (pg_privacy_inventory())
 * @param array    $categories key => label (pg_privacy_inventory_categories())
 * @param callable $translate  English source text => shown text
 * @return string plain text
 */
function pg_privacy_erase_section_words($key, array $spec, array $inventory, array $categories, $translate)
{
    if (($spec['action'] ?? '') !== 'anonymise') {
        return '';
    }

    $table = isset($spec['table']) ? (string) $spec['table'] : (string) $key;

    // An entry that replaces only a part of what its table holds names that
    // part itself.
    $replaced = isset($spec['categories']) ? (array) $spec['categories'] : (array) ($inventory[$table]['categories'] ?? array());
    $words = array();

    foreach ($replaced as $category) {
        if (isset($categories[$category])) {
            $words[] = (string) call_user_func($translate, $categories[$category]);
        }
    }

    return implode(', ', $words);
}

/**
 * What the erasure leaves in the accounting, for the reader of its summary
 * to look at: said whenever an account of the person, a line of its trail,
 * or a line that keeps their address is among the kept records.
 *
 * @param array $tables        the summary's sections (pg_privacy_erase())
 * @param int   $shared_lines  the trail lines that keep an address another
 *                             living record has ('erp_audit_left')
 * @return string[] plain text, a sentence each
 */
function pg_privacy_erase_left_notes(array $tables, $shared_lines)
{
    $shared_lines = (int) $shared_lines;

    if (!isset($tables['erp_accounts']) && !isset($tables['erp_audit_log']) && ($shared_lines === 0)) {
        return array();
    }

    $notes = array(lang('Notes written by hand in the accounting, and ERP audit trail lines that may belong to another account with the same title, are not cleaned; check them yourself.'));

    if ($shared_lines > 0) {
        $notes[] = lang(array(
            'string' => 'ERP audit trail lines that keep the person\'s e-mail address, because another account, contact or user has the same one: {var:1}.',
            'vars' => pg_format_number($shared_lines, 0),
        ));
    }

    $notes[] = lang('An old e-mail address that the person changed before the erasure, and that no record holds any more, cannot be found in the ERP audit trail.');

    return $notes;
}

/**
 * The export screen's sections split in two: those holding a record, in the
 * file's order, and the count of those holding nothing. Pure.
 *
 * @param array $sections key => section with 'count' (the document's)
 * @return array array('listed' => key => section, 'empty' => int)
 */
function pg_privacy_export_screen_sections(array $sections)
{
    $listed = array();
    $empty = 0;

    foreach ($sections as $key => $section) {
        if ((int) ($section['count'] ?? 0) > 0) {
            $listed[$key] = $section;
        } else {
            $empty++;
        }
    }

    return array('listed' => $listed, 'empty' => $empty);
}

/**
 * The name each table of pg_privacy_erase_tables() is shown under.
 *
 * @return array  table => label
 */
function pg_privacy_erase_labels()
{
    return array(
        'ship_tos'                     => lang('Shipping addresses'),
        'order_documents'              => lang('Accepted documents'),
        'order_returns'                => lang('Returns'),
        'order_refund_attempts'        => lang('Refunds asked of the payment service'),
        'order_refunds'                => lang('Refunds'),
        'shipment_labels'              => lang('Shipping labels'),
        'ad_conversion_events'         => lang('Ad service events'),
        'gift_cards'                   => lang('Gift cards'),
        'order_item_gift_cards'        => lang('Gift card details on order lines'),
        'store_credit'                 => lang('Store credit'),
        'subscriptions'                => lang('Subscriptions'),
        'site_log'                     => lang('Site log'),
        'product_audit'                => lang('Audit trail of products'),
        'public_addresses'             => lang('Addresses that open their papers without signing in'),
        'import_reports'               => lang('Reports of imports'),
        'import_items'                 => lang('Row keys of imports'),
        'import_files'                 => lang('Uploaded files of finished imports'),
        'waiting_imports'              => lang('Rows left out of imports that wait or run (number of imports)'),
        'key_code_notes'               => lang('Notes of key codes'),
        'erp_reconciliation_log'       => lang('Addresses reconciliation letters were sent to'),
        'order_vat_ids'                => lang('EU VAT ids of orders'),
        'subscription_vat_checks'      => lang('VAT id checks of subscriptions'),
        'invoice_vat_notes'            => lang('VAT ids in the notes of invoices'),
        'order_line_watchers'          => lang('Watchers named on order lines'),
        'webhook_queue'                => lang('Events waiting to be sent to applications'),
        'ws_events_in'                 => lang('Events waiting for flows'),
        'ws_scheduled_queue'           => lang('Queued starts of flows'),
        'ws_flow_runs_open'            => lang('Flow runs still open, cancelled'),
        'ws_events_in_said'            => lang('Other events waiting for flows that mention the person'),
        'ws_scheduled_queue_said'      => lang('Other queued starts of flows that mention the person'),
        'ws_flow_runs_said'            => lang('Other flow runs that mention the person'),
        'ws_assist_items'              => lang('Records assistants worked on in the Workspace'),
        'ws_assist_jobs'               => lang('Logs of the assistants\' jobs in the Workspace'),
        'ws_ai_changes'                => lang('Changes proposed in the Workspace, emptied of values'),
        'erp_audit_log'                => lang('ERP audit trail'),
        'erp_bank_ledger'              => lang('Account movements described by a bank line'),
        'erp_bank_cash'                => lang('Receipts and payments described by a bank line'),
        'erp_accounts'                 => lang('Current accounts'),
        'erp_invoices'                 => lang('Invoices'),
        'erp_quotes'                   => lang('Quotes'),
        'erp_invoice_recurrences'      => lang('Repeating invoices, which stop'),
        'erp_waybills'                 => lang('Waybills'),
        'erp_cash_transactions'        => lang('Receipts and payments'),
        'erp_cheques'                  => lang('Cheques and notes'),
        'erp_document_mails'           => lang('E-mails sent with accounting documents'),
        'order_item_proofs'            => lang('Proofs of order lines'),
        'order_withdrawals'            => lang('Withdrawal statements'),
        'comments'                     => lang('Comments and reviews'),
        'prototype_comments'           => lang('Prototype comment answers'),
        'prototype_verdicts'           => lang('Prototype approvals'),
        'prototype_link_approvers'     => lang('Prototype approvers'),
        'remote_comments'              => lang('Fediverse comments'),
        'ap_followers'                 => lang('Fediverse follow'),
        'ap_reactions'                 => lang('Fediverse likes and boosts'),
        'consent_log'                  => lang('Consents'),
        'ws_approval_guests'           => lang('Workspace approvals'),
        'ws_events'                    => lang('Customer visits'),
        'ws_mail_conversations'        => lang('Customer conversations'),
        'ws_own_lines'                 => lang('Lines the Workspace wrote with the name'),
        'ws_guest_sessions'            => lang('Browser sessions of Workspace guests'),
        'ws_channels'                  => lang('Workspace channels about the person'),
        'ws_guests'                    => lang('Workspace guests'),
        'ws_personal_plans'            => lang('Roadmaps'),
        'cart_quotes'                  => lang('Cart quotes'),
        'privacy_requests'             => lang('Privacy requests'),
        'audit_log'                    => lang('Audit trail'),
        'ws_flow_runs'                 => lang('Flow runs, emptied of names and values'),
        'ws_wtable_added'              => lang('Data table rows a flow added for the submissions'),
        'ws_wtable_bin_added'          => lang('Deleted Data table rows a flow had added for the submissions'),
        'record_revisions'             => lang('Item revisions'),
        'record_imports'               => lang('Copies of the records in import files (number of files)'),
        'list_imports'                 => lang('Rows of imports that were cut off (number of imports)'),
        'files'                        => lang('Uploaded files'),
        'form_data_cells'              => lang('Form answers holding the address'),
        'form_data'                    => lang('Form answers'),
        'form_signatures'              => lang('Signatures'),
        'form_old_address'             => lang('Earlier record addresses'),
        'form_old_file'                => lang('Earlier file names of records'),
        'seo_record'                   => lang('SEO audit of records'),
        'application_reviews'          => lang('Reviews of applications'),
        'application_entries'          => (lang(array('string' => 'Applications (to a programme)', 'if_known' => true)) ?? lang('Applications')),
        'application_reviewers'        => lang('Application reviewers'),
        'kept_forms'                   => lang('Form submissions other people answered'),
        'shared_rows'                  => lang('Rows another record keeps'),
        'forms'                        => lang('Form submissions'),
        'watchers'                     => lang('Watched items'),
        'wishlist_items'               => lang('Favourites'),
        'comment_likes'                => lang('Comment likes'),
        'record_likes'                 => lang('Record likes'),
        'ws_wtable_site_people'        => lang('Named on a data table\'s site access'),
        'ws_profiles'                  => lang('Workspace profile'),
        'ws_time_rates'                => lang('Hourly rates'),
        'ws_standing_leaves'           => lang('What an assistant may do without asking'),
        'ws_notes'                     => lang('Own Workspace notes'),
        'ws_own_talks'                 => lang('Own conversations with assistants'),
        'ws_wtables'                   => lang('Own data tables'),
        'membership_activations'       => lang('Requests to activate a membership'),
        'stock_notify'                 => lang('Back-in-stock requests'),
        'customer_rhythm'              => lang('Order rhythm'),
        'bookings'                     => lang('Appointment bookings'),
        'other_bookings'               => lang('Bookings made for somebody else, which stay'),
        'feedback_responses'           => lang('Satisfaction survey answers'),
        'ws_channel_memory'            => lang('Own assistant memory'),
        'volunteer_signups'            => lang('Volunteer shifts and hours'),
        'volunteer_documents'          => lang('Volunteer documents'),
        'volunteers'                   => lang('Volunteer profiles'),
        'waiting_tickets'              => lang('Queue numbers'),
        'course_progress'              => lang('Course progress'),
        'email_confirmations'          => lang('Requests waiting for the link of their e-mail'),
        'lead_visits'                  => lang('Visits tied to the contact'),
        'contact_journey'              => lang('Journey'),
        'contact_scores'               => lang('Interest score'),
        'lead_browsers'                => lang('Browsers tied to the contact'),
        'email_recipients'             => lang('E-mail campaigns'),
        'mail_outbox'                  => lang('E-mail messages'),
        'mail_failed_bells'            => lang('Notices of e-mails that could not be sent'),
        'mail_bounces'                 => lang('E-mail bounces and complaints'),
        'sms_outbox'                   => lang('Text messages'),
        'whatsapp_outbox'              => lang('WhatsApp messages'),
        'whatsapp_inbox'               => lang('WhatsApp messages received'),
        'chat_messages'                => lang('Chat messages'),
        'chat_conversations'           => lang('Site chat'),
        'address_book'                 => lang('Address book'),
        'push_subscriptions'           => lang('Device notifications'),
        'site_push_subscription'       => lang('Site notifications'),
        'user_passkeys'                => lang('Passkeys'),
        'user_identities'              => lang('Connected sign-in accounts'),
        'user_mfa_recovery'            => lang('Recovery codes'),
        'user_mfa'                     => lang('Two-step verification'),
        'auth_tokens'                  => lang('Sign-in sessions'),
        'contact_tax_exemptions'       => lang('Tax exemption certificates'),
        'opt_in'                       => lang('Opt-in answers'),
        'contacts_contact_groups_xref' => lang('Contact groups'),
        'ws_wtable_cells'              => lang('Data table cells naming the person'),
        'ws_wtable_bin_cells'          => lang('Deleted Data table rows naming the person'),
        'orders'                       => lang('Orders'),
        'contacts'                     => lang('Contact'),
        'user'                         => lang('User account'),
    );
}

/**
 * The condition that finds a person's rows of one table: each find column
 * matched against its list of the scope, joined with OR. Pure, unless
 * several people share the address: a row found by an address, a number or a
 * key of one is then read and taken only when it is about the people meant
 * (pg_privacy_address_where()).
 *
 * @param array  $find   column => scope key (pg_privacy_erase_tables())
 * @param array  $scope  see pg_privacy_erase_scope()
 * @param string $table  the table; without it nothing is found by a shared
 *                       address
 * @return string  '' when the scope has nothing to match, so no statement is
 *                 run: a condition left out would match every row
 */
function pg_privacy_erase_where(array $find, array $scope, $table = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $conditions = array();
    $meant = isset($scope['meant']) ? $scope['meant'] : null;

    foreach ($find as $column => $key) {
        // A phone number goes by a tick of its own (pg_privacy_number_meant()).
        if (isset($scope['number_meant']) && in_array($key, array('phones', 'feedback_hashes'), true)) {
            $conditions[] = ($table === '') ? '' : (($key === 'phones')
                ? pg_privacy_address_where($table, $column, $scope['phones'], $scope['number_meant'])
                : pg_privacy_feedback_where($scope['emails'], $scope['phones'], $meant, $scope['number_meant']));
            continue;
        }

        if (is_array($meant)) {
            if (isset($scope['own'][$key])) {
                $conditions[] = ($table === '') ? '' : pg_privacy_address_where($table, $column, (array) $scope[$key], array('own' => $scope['own'][$key]) + $meant);
                continue;
            }

            if (($key === 'customer_keys') && !empty($meant['one']) && ($table !== '')) {
                $conditions[] = pg_privacy_address_where($table, $column, (array) $scope[$key], $meant);
                continue;
            }

            // A request is tied to a contact by its address, and a rhythm is
            // worked out over every order of one.
            if (($column === 'contact_id') && empty($meant['one']) && (($table === 'privacy_requests') || (($table === 'customer_rhythm') && !$meant['address_only']))) {
                continue;
            }
        }

        $condition = _pg_privacy_export_in($column, isset($scope[$key]) ? (array) $scope[$key] : array());

        // The rows tied to the number of a contact deleted before, and only
        // theirs of a number somebody else had. The groups and opt-ins went
        // with that one's contact.
        if (($key === 'contact_ids') && (!empty($scope['old_' . $table . '_ids']) || !empty($scope['held_contact_ids']))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
            $condition = isset(pg_privacy_old_tables()[$table]) ? pg_privacy_scope_contact_rows($table, $scope) : $condition;
        }

        // A booking the account made for somebody else is that one's.
        if (($table === 'bookings') && ($column === 'user_id') && ($condition !== '') && !empty($scope['other_booking_ids'])) {
            $condition = '(' . $condition . ' AND NOT (' . _pg_privacy_export_in('id', $scope['other_booking_ids']) . '))';
        }

        $conditions[] = $condition;
    }

    // The rows taken at an address or number they had before.
    if (($table !== '') && !empty($scope['former_' . $table . '_ids']) && array_intersect($find, array('emails', 'tokens', 'phones', 'feedback_hashes', 'bounce_keys'))) {
        $conditions[] = _pg_privacy_export_in('id', $scope['former_' . $table . '_ids']);
    }

    return _pg_privacy_export_any($conditions);
}

/**
 * What an e-mail column of a kept row becomes: the person token of the
 * address it holds. A token already there stays, so an erasure run twice
 * does not lose it; anything that is not an address becomes ''. Pure.
 *
 * @param mixed       $value
 * @param string|null $key  see pg_privacy_person_token()
 * @return string
 */
function pg_privacy_erase_token($value, $key = null)
{
    if (pg_privacy_is_person_token($value)) {
        return $value;
    }

    return pg_privacy_person_token($value, $key);
}

/**
 * The SET list of an anonymising UPDATE. Pure.
 *
 * @param array  $fields  column => value (pg_privacy_erase_tables())
 * @param string $name    what '{name}' becomes
 * @param string $token   what '{token}' becomes
 * @return string
 */
function pg_privacy_erase_set(array $fields, $name, $token)
{
    $set = array();

    foreach ($fields as $column => $value) {
        if ($value === '{name}') {
            $value = (string) $name;
        } elseif ($value === '{token}') {
            $value = (string) $token;
        }

        if ($value === null) {
            $set[] = '`' . $column . '` = NULL';
        } else {
            $set[] = '`' . $column . '` = ' . (is_int($value) ? (string) $value : "'" . e((string) $value) . "'");
        }
    }

    return implode(', ', $set);
}

/**
 * The Customers Report's keys of a person (pg_customer_value_key()): one per
 * address, and one per contact for orders that carry no address. Pure.
 *
 * @param array $emails
 * @param array $contact_ids
 * @return array
 */
function pg_privacy_customer_keys(array $emails, array $contact_ids)
{
    $keys = array();

    foreach ($emails as $email) {
        $keys[] = pg_customer_value_key(array('billing_email_address' => (string) $email));
    }

    foreach ($contact_ids as $contact_id) {
        $keys[] = pg_customer_value_key(array('contact_id' => (int) $contact_id));
    }

    return array_values(array_unique(array_filter($keys, 'strlen')));
}

/**
 * The orders that name the person: their contact, or their address on the
 * bill. An order only their account placed is left out, as a counter sale
 * they rang up carries it too.
 *
 * @param array $scope contact_ids, emails, meant (pg_privacy_erase_scope())
 * @return string SQL condition over orders, '' when nothing can match
 */
function pg_privacy_erase_named_orders_where(array $scope)
{
    return pg_privacy_erase_where(array('contact_id' => 'contact_ids', 'billing_email_address' => 'emails'), $scope, 'orders');
}

/**
 * The person's orders. A counter sale keeps the cashier in user_id and its
 * buyer in contact_id, so the person's account finds only the orders it
 * placed itself.
 *
 * @param array $scope  contact_ids, user_ids, emails; with a shared address
 *                      also meant and own
 * @return int[]
 */
function pg_privacy_erase_order_ids(array $scope)
{
    $mine = pg_privacy_erase_named_orders_where($scope);
    $by_user = _pg_privacy_export_in('user_id', $scope['user_ids']);

    if (($by_user !== '') && pg_schema_has('orders', 'type')) {
        $by_user = "(" . $by_user . " AND (type <> 'local'))";
    }

    $where = _pg_privacy_export_any(array($mine, $by_user));

    return ($where !== '') ? _pg_privacy_export_ids(db_values("SELECT id FROM orders WHERE " . $where)) : array();
}

/**
 * The lists of ids a Fediverse account's address gives: list => (table, the
 * column that holds the address).
 *
 * @return array[]
 */
function pg_privacy_fediverse_lists()
{
    return array(
        'remote_comment_ids' => array('comments', 'remote_actor'),
        'ap_follower_ids' => array('ap_followers', 'actor_id'),
        'ap_reaction_ids' => array('ap_reactions', 'actor_id'),
    );
}

/**
 * The records of Fediverse accounts, by their ids: a finished erasure finds
 * them without the accounts' addresses.
 *
 * @param string[] $actors
 * @return array  remote_comment_ids, ap_follower_ids, ap_reaction_ids
 */
function pg_privacy_fediverse_ids(array $actors)
{
    $ids = array();

    foreach (pg_privacy_fediverse_lists() as $key => $of) {
        $where = $actors ? _pg_privacy_export_in($of[1], $actors) : '';
        $ids[$key] = (($where !== '') && pg_schema_has($of[0], $of[1])) ? _pg_privacy_export_ids(db_values("SELECT id FROM " . $of[0] . " WHERE " . $where)) : array();
    }

    return $ids;
}

/**
 * Everything an erasure works on: the person as pg_privacy_export_find()
 * puts them together, their person tokens and mobile numbers, and the ids
 * of the records tied to them. ERP accounts are the person's only when
 * marked as a person (is_person): a company account that names their
 * contact or address is the company's and stays.
 *
 * @param array $found  see pg_privacy_export_find()
 * @param bool  $listed for the export: form_ids holds every row the person's
 *                      records list, those another record keeps too
 * @return array  user_ids, of which member_ids cannot have entered a record in
 *                the panel (pg_privacy_member_accounts()),
 *                contact_ids, emails, tokens, phones, order_ids,
 *                another_form_ids (pg_privacy_forms_for_another()), form_ids, of which gone_form_ids are deleted and
 *                kept_form_ids stay with other people's answers (threads,
 *                pg_privacy_kept_threads()), shared_row_ids (rows another
 *                record keeps, pg_privacy_erase_form_scope()), of which
 *                linked_row_ids point to the person, account_ids and
 *                left_account_ids (pg_privacy_person_accounts()),
 *                conversation_ids, file_ids,
 *                return_ids, audit_ids, cell_ids, revision_form_ids,
 *                wtable_row_ids, wtable_bin_ids, wtable_added_ids,
 *                wtable_bin_added_ids, wtable_form_rows
 *                (pg_privacy_wtable_form_tables()), application_entry_ids,
 *                feedback_hashes, volunteer_ids, ad_conversion_ids,
 *                customer_keys, bounce_keys, document_mail_ids, mail_ids,
 *                remote_comment_ids, ap_follower_ids, ap_reaction_ids
 *                (pg_privacy_fediverse_ids()), erp_audit_ids and request_ids
 *                (filled by pg_privacy_erase())
 */
function pg_privacy_erase_scope(array $found, $listed = false)
{
    $person = $found['person'];

    // Who is meant, and the addresses that stand for them alone where a
    // record says nothing else.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
    $meant = pg_privacy_whose($found);
    $plain = !$meant['address_only'] ? $meant['own'] : $person['emails'];
    // And those they had before, with the tick of what names nobody there.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
    $former = pg_privacy_former_plain($found);
    $plain = array_merge($plain, $former);

    $scope = array(
        'meant'            => $meant,
        'user_ids'         => $person['user_ids'],
        'member_ids'       => pg_privacy_member_accounts($person['user_ids']),
        'contact_ids'      => $person['contact_ids'],
        'emails'           => $person['emails'],
        'kept_tokens'      => array_values(array_diff(pg_person_marks($person['emails']), array_map('pg_privacy_person_token', $person['emails']))),
        'actors'           => isset($person['actors']) ? $person['actors'] : array(),
        'tokens'           => pg_person_marks($person['emails']),
        'phones'           => array(),
        'order_ids'        => array(),
        'form_ids'         => array(),
        'gone_form_ids'    => array(),
        'kept_form_ids'    => array(),
        'threads'          => array('kept' => array(), 'gone' => array()),
        'account_ids'      => array(),
        'left_account_ids' => array(),
        'conversation_ids' => array(),
        'file_ids'         => array(),
        'return_ids'       => array(),
        'audit_ids'        => array(),
        'cell_ids'         => array(),
        'revision_form_ids' => array(),
        'wtable_row_ids'   => array(),
        'wtable_bin_ids'   => array(),
        'application_entry_ids' => array(),
        'request_ids'      => array(),
        'feedback_hashes'  => array(),
        'volunteer_ids'    => array(),
        'ad_conversion_ids' => array(),
'prototype_link_ids' => array(),
        'document_mail_ids' => array(),
        'erp_audit_ids'    => array(),
        'booking_ids'      => array(),
        'merged_booking_ids' => array(),
        'other_booking_ids' => array(),
        'booking_sms_ids'  => array(),
        'mail_ids'         => array(),
        'customer_keys'    => pg_privacy_customer_keys($plain, $person['contact_ids']),
        // The bounce record keys an IDN domain in punycode; an old row may
        // hold the Unicode spelling.
        'bounce_keys'      => function_exists('pg_mail_bounce_spellings_of') ? pg_mail_bounce_spellings_of($plain) : $plain,
        'plain_emails'     => $plain,
    );

    $scope = pg_privacy_fediverse_ids($person['actors'] ?? array()) + $scope;
    // The records of a contact deleted before, by the number it had.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $scope = pg_privacy_old_scope($found) + $scope;
    $scope = pg_privacy_former_scope($found) + array('former_emails' => array_map('strval', array_keys($found['former']['emails'] ?? array()))) + $scope;

    $scope['own'] = array('emails' => $meant['own'], 'tokens' => pg_person_marks($meant['own']), 'phones' => array(), 'feedback_hashes' => array());

    $scope['order_ids'] = pg_privacy_erase_order_ids($scope);

    // Form submissions are the person's by their contact, or when their
    // account sent them from the site for nobody else
    // (pg_privacy_own_forms_sql()); one filled in for somebody else names
    // that person's contact. One that carries only the address is theirs too
    // (pg_privacy_address_only_forms()). The export takes this list.
    $where = pg_privacy_export_forms_where($scope['user_ids'], pg_privacy_scope_plain_contacts($scope), array(), '', $scope['member_ids']);
    $own = ($where !== '') ? (array) db_items("SELECT id, user_id, contact_id FROM forms WHERE " . $where) : array();
    // Not one their account sent or saved for somebody else without a contact.
    $scope['another_form_ids'] = pg_privacy_forms_for_another($own);
    $own = array_diff(_pg_privacy_export_column($own, 'id'), $scope['another_form_ids']);
    $scope['form_ids'] = _pg_privacy_export_ids(array_merge($own, $scope['old_forms_ids'], $found['former']['rows']['forms'] ?? array(), pg_privacy_address_only_forms($scope['emails'], $scope['user_ids'], $meant)));

    $scope = array_merge($scope, pg_privacy_erase_form_scope($scope['form_ids'], $scope['user_ids'], $scope['actors']));
    $scope['linked_row_ids'] = pg_privacy_linked_row_ids($scope['shared_row_ids'], $scope['user_ids'], pg_privacy_scope_plain_contacts($scope), $scope['old_forms_ids']);

    // What the person's records list, for the export: nothing goes there.
    if ($listed) {
        $scope['form_ids'] = $scope['listed_form_ids'];
    }

    // The applications of the person's submissions (application review).
    if ($scope['form_ids'] && pg_schema_has('application_entries', 'form_id')) {
        $scope['application_entry_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM application_entries WHERE " . _pg_privacy_export_in('form_id', $scope['form_ids'])));
    }

    // Fields of other records that hold the person's address.
    $not_own = '';

    foreach (array('form_id' => 'form_ids', 'order_id' => 'order_ids') as $column => $key) {
        $not_own .= $scope[$key] ? " AND NOT (" . _pg_privacy_export_in($column, $scope[$key]) . ")" : '';
    }

    if ($scope['emails']) {
        $scope['cell_ids'] = pg_privacy_address_cell_ids(_pg_privacy_export_ids(db_values("SELECT id FROM form_data WHERE " . _pg_privacy_export_in('data', $scope['emails']) . $not_own)), $meant);
    }

    if (!empty($found['former']['rows']['form_data'])) {
        $scope['cell_ids'] = _pg_privacy_export_ids(array_merge($scope['cell_ids'], (array) db_values("SELECT id FROM form_data WHERE " . _pg_privacy_export_in('id', $found['former']['rows']['form_data']) . $not_own)));
    }

    // Revisions go with the records deleted and with those that lose a
    // field (pg_privacy_erase_revision_form_ids()).
    $cell_form_ids = $scope['cell_ids']
        ? db_values("SELECT DISTINCT form_id FROM form_data WHERE " . _pg_privacy_export_in('id', $scope['cell_ids']))
        : array();

    // So do those whose earlier revision held the address in a field, the
    // current values no longer.
    foreach (pg_schema_has('record_revisions', 'source') ? array_filter(array($scope['emails'], $former)) : array() as $emails) {
        $likes = array();

        foreach (pg_record_revision_value_patterns(pg_email_spellings($emails)) as $pattern) {
            $likes[] = "CAST(LOWER(values_json) AS BINARY) LIKE CAST('" . e($pattern) . "' AS BINARY)";
        }

        if ($likes) {
            $of = ($emails === $former) ? array('emails' => $former) + $meant : $meant;
            $cell_form_ids = array_merge((array) $cell_form_ids, pg_privacy_address_form_ids((array) db_values("SELECT DISTINCT form_id FROM record_revisions WHERE " . implode(' OR ', $likes)), $of));
        }
    }

    $scope['revision_form_ids'] = pg_privacy_erase_revision_form_ids($scope['form_ids'], $cell_form_ids);

    if (pg_schema_has('chat_conversations', 'party_email')) {
        $where = _pg_privacy_export_any(array(
            pg_privacy_address_where('chat_conversations', 'party_email', $scope['emails'], $meant),
            _pg_privacy_export_in('initiator_user_id', $scope['user_ids']),
        ));

        if ($where !== '') {
            $scope['conversation_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM chat_conversations WHERE (channel = 'site') AND " . $where));
        }
    }

    // The prototype links naming the person as their approver, by address.
    if ($scope['emails'] && pg_schema_has('prototype_links', 'approver_email')) {
        $where = pg_privacy_address_where('prototype_links', 'approver_email', $scope['emails'], $meant);
        $scope['prototype_link_ids'] = ($where !== '') ? _pg_privacy_export_ids(db_values("SELECT id FROM prototype_links WHERE " . $where)) : array();
    }

    // The person's volunteer profiles, by their contacts.
    $where = pg_privacy_scope_contact_rows('volunteers', $scope);

    if (($where !== '') && pg_schema_has('volunteers', 'contact_id')) {
        $scope['volunteer_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM volunteers WHERE " . $where));
    }

    // Uploads: files sent with the person's forms and product forms, their
    // signature images, the attachments of their chats and the files of
    // their volunteer documents.
    // The contacts go too, so the picture one of them holds does not keep
    // the upload it came from.
    $form_data = pg_privacy_erase_where(array('form_id' => 'form_ids', 'order_id' => 'order_ids'), $scope);
    $contacts = array('contacts' => _pg_privacy_export_in('id', $scope['contact_ids']));
    $files = pg_privacy_erase_form_file_ids($form_data, $scope['revision_form_ids'], $contacts);
    $files = array_merge($files, pg_privacy_erase_picture_file_ids(array_values($found['contacts']), $scope['user_ids'], $form_data, $contacts));

    if ($scope['form_ids'] && pg_schema_has('form_signatures', 'file_id')) {
        $files = array_merge($files, db_values("SELECT file_id FROM form_signatures WHERE (file_id > 0) AND " . _pg_privacy_export_in('form_id', $scope['form_ids'])));
    }

    if ($scope['conversation_ids'] && pg_schema_has('chat_messages', 'attachment_file_id')) {
        $files = array_merge($files, db_values("SELECT attachment_file_id FROM chat_messages WHERE (attachment_file_id > 0) AND " . _pg_privacy_export_in('conversation_id', $scope['conversation_ids'])));
    }

    if ($scope['volunteer_ids'] && pg_schema_has('volunteer_documents', 'file_id')) {
        $files = array_merge($files, db_values("SELECT file_id FROM volunteer_documents WHERE (file_id > 0) AND " . _pg_privacy_export_in('volunteer_id', $scope['volunteer_ids'])));
    }

    $scope['file_ids'] = _pg_privacy_export_ids($files);

    // Mobile numbers, for the text messages sent to them: the person's own,
    // not an address book's or a shipment's, which may be a recipient's.
    $rows = array_values($found['contacts']);

    if ($scope['order_ids']) {
        $rows = array_merge($rows, db_items("SELECT billing_phone_number, billing_country FROM orders WHERE " . _pg_privacy_export_in('id', $scope['order_ids'])));
    }

    $scope['phones'] = pg_privacy_export_phones($rows);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
    $scope['number_meant'] = pg_privacy_number_meant($found, $scope['phones']);

    // Satisfaction survey answers are found by the hash of the address or
    // number they went to, as well as by the contact.
    $scope['feedback_hashes'] = pg_feedback_person_hashes(array_merge($scope['emails'], $scope['phones']));

    // Bookings made by phone for somebody without an e-mail address, those
    // with an address that went in a merge, and the text messages about any
    // of the person's bookings.
    if (pg_booking_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php');

        $merged = pg_contact_booking_of_found($found, $meant);
        $scope['merged_booking_ids'] = $merged['all'];
        $scope['booking_ids'] = _pg_privacy_export_ids(array_merge(pg_booking_ids_by_phone(array_values($found['contacts'])), $merged['own']));
        $scope['other_booking_ids'] = pg_booking_ids_of_others($scope['user_ids'], array_values($found['contacts']), $scope['emails'], pg_privacy_people_other_names($found));
        $where = pg_privacy_erase_where(array('user_id' => 'user_ids', 'email' => 'emails', 'id' => 'booking_ids'), $scope, 'bookings');
        $scope['booking_sms_ids'] = ($where !== '') ? pg_booking_sms_ids(_pg_privacy_export_ids(db_values("SELECT id FROM bookings WHERE " . $where))) : array();
    }

    $scope['mail_ids'] = pg_mail_about_ids(array('form' => $scope['form_ids'], 'order' => $scope['order_ids']));

    // Lead and sign-up rows of the ad services have no order: they are found
    // by the person's e-mail hashed as the queue hashes it.
    $by_email = pg_ad_conversion_person_where($scope['plain_emails']);

    if (($by_email !== '') && pg_schema_has('ad_conversion_events', 'ids')) {
        $scope['ad_conversion_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM ad_conversion_events WHERE " . $by_email));
    }

    if ($scope['order_ids'] && pg_schema_has('order_returns', 'order_id')) {
        $scope['return_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM order_returns WHERE " . _pg_privacy_export_in('order_id', $scope['order_ids'])));
    }

    // The trail's lines about the person's account, orders, returns and
    // contacts, and the export lines labelled with their address. A contact
    // line is also found by its label, the address, so the lines of a
    // contact deleted earlier are reached too.
    if (pg_audit_ready()) {
        $conditions = array(pg_privacy_contact_lines_where($found));

        foreach (array('user' => 'user_ids', 'order' => 'order_ids', 'order_return' => 'return_ids', 'person' => 'plain_emails', 'application_entry' => 'application_entry_ids') as $type => $key) {
            if ($scope[$key]) {
                $conditions[] = "((entity_type = '" . $type . "') AND " . _pg_privacy_export_in(($type === 'person') ? 'label' : 'entity_id', $scope[$key]) . ")";
            }
        }

        if ($scope['plain_emails']) {
            // Never the lines of a contact of somebody else who shares it.
            $others = " AND (entity_id NOT IN (SELECT id FROM contacts))";

            if (!empty($meant['one'])) {
                $tied = _pg_privacy_export_in('id', pg_privacy_tied_contact_lines($scope['plain_emails'], $scope['contact_ids']));
                $others = ($tied !== '') ? ' AND NOT ' . $tied : '';
            }

            $conditions[] = "((entity_type = 'contact') AND " . _pg_privacy_export_in('label', $scope['plain_emails']) . $others . ")";
        }

        if (array_filter($conditions, 'strlen')) {
            $scope['audit_ids'] = _pg_privacy_export_ids(db_values("SELECT id FROM audit_log WHERE " . _pg_privacy_export_any($conditions)));
        }
    }

    // ERP accounts that are the person's own, by one rule for the export and
    // the erasure; it reads the names the trail kept.
    if (pg_schema_has('erp_accounts', 'is_person')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');
        $accounts = pg_privacy_person_accounts($found, $scope);
        $scope['account_ids'] = $accounts['own'];
        $scope['left_account_ids'] = $accounts['left'];
    }

    if (pg_schema_has('erp_document_mails', 'to_address')) {
        $scope['document_mail_ids'] = _pg_privacy_export_column(_pg_privacy_erase_document_mail_rows($scope), 'id');
    }

    // Workflow table rows linked to the person's submissions: those a flow
    // added go with them.
    $scope = array_merge($scope, pg_privacy_wtable_form_scope($scope['form_ids']));

    // Workflow table rows with a cell naming the person or their records,
    // less those that go whole.
    $scope['wtable_row_ids'] = array_values(array_diff(_pg_privacy_export_column(pg_privacy_wtable_rows($scope)['rows'], 'id'), $scope['wtable_added_ids']));
    $scope['wtable_bin_ids'] = array_values(array_diff(_pg_privacy_export_column(pg_privacy_wtable_rows($scope, 0, array(), 'bin')['rows'], 'id'), $scope['wtable_bin_added_ids']));

    return $scope;
}

/**
 * The scope lists of a person's submissions: with them the records their
 * Record rows fields list, which go with a submission as when it is deleted,
 * and which of them stay with other people's answers. A row that a record
 * outside the scope lists too stays with that record, whole, whoever made it:
 * it is no part of the scope and is named in shared_row_ids.
 *
 * @param int[]    $form_ids
 * @param int[]    $user_ids the person's accounts
 * @param string[] $actors   the person's Fediverse accounts
 * @return array  form_ids, gone_form_ids, kept_form_ids, shared_row_ids,
 *                listed_form_ids (form_ids with every row the submissions
 *                list, the shared ones too), threads
 */
function pg_privacy_erase_form_scope(array $form_ids, array $user_ids, array $actors = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');

    $own = $form_ids;
    $shared = array();
    $listed = null;

    // A row that stays keeps the rows it lists itself, so the list is made
    // anew without it until no more of them stay.
    do {
        $form_ids = array_diff($own, $shared);

        while ($form_ids && ($rows = array_diff(pg_coll_rows_held_ids($form_ids) ?: array(), $shared))) {
            $form_ids = array_merge($form_ids, $rows);
        }

        $listed = ($listed === null) ? $form_ids : $listed;
        $stay = pg_coll_rows_shared_ids($form_ids);

        // Not known which rows stay: only the submissions themselves go.
        if ($stay === false) {
            $form_ids = array_diff($own, $shared);
            break;
        }

        $stay = array_diff($stay, $shared);
        $shared = array_merge($shared, $stay);
    } while ($stay);

    $form_ids = _pg_privacy_export_ids($form_ids);
    $threads = pg_privacy_kept_threads($form_ids, $user_ids, $actors);

    return array(
        'form_ids'      => $form_ids,
        'gone_form_ids' => array_values(array_diff($form_ids, array_keys($threads['kept']))),
        'kept_form_ids' => array_values(array_intersect($form_ids, array_keys($threads['kept']))),
        'shared_row_ids' => _pg_privacy_export_ids($shared),
        'listed_form_ids' => _pg_privacy_export_ids($listed),
        'threads'       => $threads,
    );
}

/**
 * Of the rows an erasure leaves with another record, those whose own record
 * carries the person's account or contact.
 *
 * @param int[] $row_ids
 * @param int[] $user_ids    the person's accounts
 * @param int[] $contact_ids the person's contacts
 * @return int[]
 */
function pg_privacy_linked_row_ids(array $row_ids, array $user_ids, array $contact_ids, array $old_ids = array())
{
    $rows = _pg_privacy_export_in('id', $row_ids);
    $theirs = _pg_privacy_export_any(array(
        _pg_privacy_export_in('user_id', $user_ids),
        _pg_privacy_export_in('contact_id', $contact_ids),
        _pg_privacy_export_in('id', $old_ids),
        _pg_privacy_export_in('last_modified_user_id', $user_ids),
    ));

    return (($rows !== '') && ($theirs !== '')) ? _pg_privacy_export_ids(db_values("SELECT id FROM forms WHERE " . $rows . " AND " . $theirs)) : array();
}

/**
 * The files that go with form answers. A file counts only when the record
 * owns it: an upload nothing outside the rows that go names
 * (pg_record_files_owned()); a library picture chosen in the Preview stays.
 * So do the uploads only the records' History names (a restore and the
 * Preview's picture change keep the file they replace) when nothing else
 * names them. The erasure and the form submissions rule both ask here.
 *
 * @param string $where             the form_data rows that go, built from
 *                                  integers only; '' for none
 * @param int[]  $revision_form_ids records whose revisions go
 * @param array  $leaving           rows of other places that go too
 *                                  (pg_record_files_owned())
 * @return int[]
 */
function pg_privacy_erase_form_file_ids($where, array $revision_form_ids, array $leaving = array())
{
    $files = array();

    if ($where !== '') {
        $files = array_column(pg_record_files_owned(db_values("SELECT file_id FROM form_data WHERE (file_id > 0) AND " . $where), $where, $leaving), 'id');
    }

    if ($revision_form_ids && pg_schema_has('record_revisions', 'source')) {
        $revisions_where = _pg_privacy_export_in('form_id', $revision_form_ids);

        $revision_files = pg_record_revision_file_ids(db_values(
            "SELECT values_json FROM record_revisions
            WHERE " . $revisions_where . " AND (values_json LIKE '%{\"file_id\":%')"));

        $files = array_merge($files, array_column(pg_record_revision_files_unnamed($revision_files, $where, $revisions_where), 'id'));
    }

    return _pg_privacy_export_ids($files);
}

/**
 * What an erasure makes of one e-mail an accounting document went out in.
 * On a document of the person's own account every address becomes its token;
 * on another account's only the person's does. The covering text goes once
 * no address is left to read it. Pure.
 *
 * @param mixed       $to_address  addresses, comma separated
 * @param string[]    $emails      the person's addresses, normalised
 * @param bool        $own         the document is of the person's account
 * @param string|null $key         see pg_privacy_person_token()
 * @return array|null  to_address, message (bool: it goes); null when the
 *                     row does not name the person
 */
function pg_privacy_erase_document_mail($to_address, array $emails, $own, $key = null)
{
    $out = array();
    $changed = false;
    $left = 0;

    foreach (explode(',', (string) $to_address) as $address) {
        $address = trim($address);

        if ($address === '') {
            continue;
        }

        if (!pg_privacy_is_person_token($address)) {
            if ($own || in_array(pg_privacy_normalize_email($address), $emails, true)) {
                $address = pg_privacy_erase_token($address, $key);
                $changed = true;
            } else {
                $left++;
            }
        }

        if ($address !== '') {
            $out[] = $address;
        }
    }

    return $changed ? array('to_address' => implode(', ', $out), 'message' => ($left === 0)) : null;
}

/**
 * The document e-mails naming the person: those of the invoices and quotes
 * of their accounts, and any other sent to one of their addresses.
 *
 * @param array $scope  account_ids, emails
 * @return array[]  id, own (bool), change (pg_privacy_erase_document_mail())
 */
function _pg_privacy_erase_document_mail_rows(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

    $of = function (array $account_ids) {
        $accounts = _pg_privacy_export_in('account_id', $account_ids);
        $any = array();

        foreach (array('invoice' => 'erp_invoices', 'quote' => 'erp_quotes', 'receipt' => 'erp_cash_transactions') as $type => $table) {
            if (($accounts !== '') && pg_schema_has($table, 'account_id')) {
                $any[] = "((doc_type = '" . $type . "') AND (doc_id IN (SELECT id FROM " . $table . " WHERE " . $accounts . ")))";
            }
        }

        return $any ? '(' . implode(' OR ', $any) . ')' : '(1 = 0)';
    };
    $own = $of($scope['account_ids']);
    $tied = pg_privacy_tied_accounts($scope);
    $not_tied = $tied ? ' AND NOT ' . $of($tied) : '';
    $where = array($own);

    foreach (pg_email_spellings($scope['plain_emails']) as $email) {
        $where[] = "((LOCATE('" . e($email) . "', to_address) > 0)" . $not_tied . ")";
    }

    $rows = array();

    foreach (db_items("SELECT id, to_address, " . $own . " AS own FROM erp_document_mails WHERE " . implode(' OR ', $where) . " ORDER BY id") as $row) {
        $change = pg_privacy_erase_document_mail($row['to_address'], $scope['plain_emails'], (bool) (int) $row['own']);

        if ($change !== null) {
            $rows[] = array('id' => (int) $row['id'], 'own' => (bool) (int) $row['own'], 'change' => $change);
        }
    }

    return $rows;
}

/**
 * The names pg_contact_photo_store() gives the photos of these accounts, as
 * a REGEXP. Pure.
 *
 * @param array $user_ids
 * @return string  '' without an account
 */
function pg_privacy_erase_photo_pattern(array $user_ids)
{
    $ids = _pg_privacy_export_ids($user_ids);

    return $ids ? '^profile-(' . implode('|', $ids) . ')-[0-9a-f]{12}' : '';
}

/**
 * The picture files that go with a person: an upload kept as the picture of
 * one of their contacts, and every photo their account stored from the
 * account menu, the replaced ones too. A library picture chosen for a
 * contact, or a file something that stays names, is not taken.
 *
 * @param array[] $contacts   contacts rows
 * @param int[]   $user_ids
 * @param string  $form_data  the form_data rows that go, '' for none
 * @param array   $leaving    rows of other places that go too
 *                            (pg_record_files_owned())
 * @return int[]
 */
function pg_privacy_erase_picture_file_ids(array $contacts, array $user_ids, $form_data, array $leaving)
{
    $files = array_column(pg_record_files_owned(_pg_privacy_export_column($contacts, 'file_id'), $form_data, $leaving), 'id');
    $pattern = pg_privacy_erase_photo_pattern($user_ids);

    if ($pattern !== '') {
        $photos = _pg_privacy_export_ids(db_values("SELECT id FROM files WHERE (name LIKE 'profile-%') AND (name REGEXP '" . e($pattern) . "') AND " . _pg_privacy_export_in('user', $user_ids)));
        $files = array_merge($files, array_diff($photos, pg_record_files_named($photos, $form_data, $leaving)));
    }

    return _pg_privacy_export_ids($files);
}

/**
 * The record-link kinds of a workflow table cell that point at a person, and
 * the list of the erasure's scope (pg_privacy_erase_scope()) the linked id is
 * matched against. A current account is the person's only when it is in the
 * list: a company account stays with the company. Pure.
 *
 * @return array  kind => scope key
 */
function pg_privacy_wtable_link_kinds()
{
    return array('contact' => 'contact_ids', 'user_account' => 'user_ids', 'erp_account' => 'account_ids');
}

/**
 * The cells of one workflow table row that name the person: a person cell
 * holding one of their accounts, a record link to their contact, account or
 * current account. A cell of a column the table no longer has stays in the
 * JSON until the row's next write, so it is read as either; a list cell
 * (texts or numbers) is neither. Pure.
 *
 * @param array $types  column id => type, every column the table has
 * @param array $cells  column id => value, as stored
 * @param array $scope  user_ids, contact_ids, account_ids
 * @return string[]  column ids, in the row's order
 */
function pg_privacy_wtable_cell_hits(array $types, array $cells, array $scope)
{
    $kinds = pg_privacy_wtable_link_kinds();
    $hits = array();

    foreach ($cells as $id => $value) {
        $id = (string) $id;
        $type = isset($types[$id]) ? (string) $types[$id] : 'gone';
        $targets = array();

        // A list holds texts or numbers, never an account: its number 7 is
        // nobody's id, now or once its column is deleted. A row link holds a
        // row id of another table, nobody's either.
        if (($type === 'list') || ($type === 'row') || (is_array($value) && !empty($value) && ($value === array_values($value)))) {
            continue;
        }

        if (($type === 'person') || ($type === 'gone')) {
            $targets[] = array('user_ids', $value);
        }

        if ((($type === 'link') || ($type === 'gone')) && is_array($value) && isset($value['kind'], $value['id']) && is_string($value['kind']) && isset($kinds[$value['kind']])) {
            $targets[] = array($kinds[$value['kind']], $value['id']);
        }

        foreach ($targets as $target) {
            // A cell has no day beside the number: only one nobody else had.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
            $list = ($target[0] === 'contact_ids') ? pg_privacy_scope_contact_numbers($scope) : _pg_privacy_export_ids((array) ($scope[$target[0]] ?? array()));

            $wanted = (is_int($target[1]) || (is_string($target[1]) && ctype_digit($target[1]))) ? (int) $target[1] : 0;

            if (($wanted > 0) && in_array($wanted, $list, true)) {
                $hits[] = $id;
                break;
            }
        }
    }

    return $hits;
}

/**
 * A row's cells without those that name the person. Pure.
 *
 * @param array    $cells  column id => value
 * @param string[] $hits   see pg_privacy_wtable_cell_hits()
 * @return array
 */
function pg_privacy_wtable_cells_erased(array $cells, array $hits)
{
    foreach ($hits as $id) {
        unset($cells[(string) $id]);
    }

    return $cells;
}

/**
 * The condition that narrows workflow table rows to those whose JSON may hold
 * one of the person's ids: JSON writes an integer value after a colon and
 * before a comma or the closing brace, so a row without such text names
 * nobody of the scope. The cells are then read in PHP
 * (pg_privacy_wtable_cell_hits()). Pure.
 *
 * @param array $scope  user_ids, contact_ids, account_ids
 * @return string  '' when there is no id, so nothing is read
 */
function pg_privacy_wtable_rows_where(array $scope)
{
    $ids = array();

    foreach (array_unique(array_values(pg_privacy_wtable_link_kinds())) as $key) {
        $ids = array_merge($ids, isset($scope[$key]) ? (array) $scope[$key] : array());
    }

    $conditions = array();

    foreach (_pg_privacy_export_ids($ids) as $id) {
        $conditions[] = "`cells` LIKE '%:" . $id . ",%'";
        $conditions[] = "`cells` LIKE '%:" . $id . "}%'";
    }

    return _pg_privacy_export_any($conditions);
}

/**
 * The workflow table rows with a cell naming the person, read in batches of
 * id order: those of the tables, or those in the tables' bins
 * (ws_wtable_row_bin), whose id is the bin entry's and row_id the row's.
 *
 * @param array  $scope   user_ids, contact_ids, account_ids
 * @param int    $limit   the most rows to give, 0 for all
 * @param int[]  $ids     only these rows, when given
 * @param string $store   rows | bin
 * @return array  rows (id, row_id, table_id, revision, cells, hits,
 *                created_at, updated_at, deleted_at), columns (table id =>
 *                column id => name, type), truncated
 */
function pg_privacy_wtable_rows(array $scope, $limit = 0, array $ids = array(), $store = 'rows')
{
    $result = array('rows' => array(), 'columns' => array(), 'truncated' => false);
    $where = pg_privacy_wtable_rows_where($scope);
    $bin = ($store === 'bin');
    $table = $bin ? 'ws_wtable_row_bin' : 'ws_wtable_rows';
    $select = $bin ? 'id, row_id, table_id, revision, cells, created_at, updated_at, deleted_at' : 'id, table_id, revision, cells, created_at, updated_at';

    if (($where === '') || !pg_schema_has($table, 'cells') || !pg_schema_has('ws_wtable_columns', 'type')) {
        return $result;
    }

    if ($ids) {
        $where .= " AND " . _pg_privacy_export_in('id', _pg_privacy_export_ids($ids));
    }

    $after = 0;

    do {
        $batch = db_items("SELECT " . $select . " FROM " . $table . " WHERE (id > '" . $after . "') AND " . $where . " ORDER BY id LIMIT 500");
        $missing = array();

        foreach ($batch as $row) {
            if (!isset($result['columns'][(int) $row['table_id']])) {
                $missing[(int) $row['table_id']] = (int) $row['table_id'];
            }
        }

        if ($missing) {
            foreach ($missing as $table_id) {
                $result['columns'][$table_id] = array();
            }

            foreach (db_items("SELECT id, table_id, name, type FROM ws_wtable_columns WHERE " . _pg_privacy_export_in('table_id', array_values($missing))) as $column) {
                $result['columns'][(int) $column['table_id']][(string) $column['id']] = array('name' => (string) $column['name'], 'type' => (string) $column['type']);
            }
        }

        foreach ($batch as $row) {
            $after = (int) $row['id'];
            $cells = is_string($row['cells']) ? json_decode($row['cells'], true) : null;
            $cells = is_array($cells) ? $cells : array();
            $types = array_map(function ($column) {
                return $column['type'];
            }, $result['columns'][(int) $row['table_id']]);
            $hits = pg_privacy_wtable_cell_hits($types, $cells, $scope);

            if (!$hits) {
                continue;
            }

            if ($limit && (count($result['rows']) >= $limit)) {
                $result['truncated'] = true;

                return $result;
            }

            $result['rows'][] = array(
                'id'         => (int) $row['id'],
                'row_id'     => (int) ($bin ? $row['row_id'] : $row['id']),
                'table_id'   => (int) $row['table_id'],
                'revision'   => (int) $row['revision'],
                'cells'      => $cells,
                'hits'       => $hits,
                'created_at' => (int) $row['created_at'],
                'updated_at' => (int) $row['updated_at'],
                'deleted_at' => (int) ($bin ? $row['deleted_at'] : 0),
            );
        }
    } while (count($batch) === 500);

    return $result;
}

/**
 * Whether a workflow table row links to one of these form submissions: a
 * record-link cell of a column the table has now. A cell left behind by a
 * deleted column links to nothing, as nobody sees it any more. Pure.
 *
 * @param array $types     column id => type, every column the table has
 * @param array $cells     column id => value, as stored
 * @param int[] $form_ids
 * @return bool
 */
function pg_privacy_wtable_links_form(array $types, array $cells, array $form_ids)
{
    foreach ($cells as $id => $value) {
        if ((($types[(string) $id] ?? '') !== 'link') || !is_array($value) || (($value['kind'] ?? '') !== 'form')) {
            continue;
        }

        $form_id = $value['id'] ?? 0;

        if ((is_int($form_id) || (is_string($form_id) && ctype_digit($form_id))) && ((int) $form_id > 0) && in_array((int) $form_id, $form_ids, true)) {
            return true;
        }
    }

    return false;
}

/**
 * The workflow table rows that link to these form submissions, in the tables
 * and in their bins, each with whether a flow added it. A table's rows are
 * found by their tags (ws_refs), a binned row, which has none, by its JSON;
 * the link cell itself decides (pg_privacy_wtable_links_form()).
 *
 * @param int[] $form_ids
 * @param int[] $ids       only these rows of the tables, when given
 * @return array[] store (rows | bin), id (the bin entry's in the bin),
 *                 table_id, revision, added
 */
function pg_privacy_wtable_form_rows(array $form_ids, array $ids = array())
{
    $form_ids = _pg_privacy_export_ids($form_ids);
    $out = array();
    $types = array();

    if (!$form_ids || !pg_schema_has('ws_wtable_columns', 'type')) {
        return $out;
    }

    foreach ($ids ? array('rows') : array('rows', 'bin') as $store) {
        $table = ($store === 'bin') ? 'ws_wtable_row_bin' : 'ws_wtable_rows';

        if (!pg_schema_has($table, 'cells') || (($store === 'rows') && !pg_schema_has('ws_refs', 'source_type'))) {
            continue;
        }

        $mark = pg_schema_has($table, 'added_by_flow') ? 'added_by_flow' : '0 AS added_by_flow';
        $seen = array();

        foreach (array_chunk($form_ids, 100) as $chunk) {
            if ($store === 'rows') {
                $where = "id IN (SELECT source_id FROM ws_refs WHERE (source_type = 'wtable_row') AND (ref_type = 'form') AND " . _pg_privacy_export_in('ref_id', $chunk) . ")"
                    . ($ids ? " AND " . _pg_privacy_export_in('id', _pg_privacy_export_ids($ids)) : '');
            } else {
                $where = pg_privacy_wtable_rows_where(array('contact_ids' => $chunk));
            }

            foreach (db_items("SELECT id, table_id, revision, cells, " . $mark . " FROM " . $table . " WHERE " . $where . " ORDER BY id") as $row) {
                $table_id = (int) $row['table_id'];

                if (!isset($types[$table_id])) {
                    $types[$table_id] = array();

                    foreach (db_items("SELECT id, type FROM ws_wtable_columns WHERE table_id = '" . $table_id . "'") as $column) {
                        $types[$table_id][(string) $column['id']] = (string) $column['type'];
                    }
                }

                $cells = is_string($row['cells']) ? json_decode($row['cells'], true) : null;

                if (isset($seen[(int) $row['id']]) || !is_array($cells) || !pg_privacy_wtable_links_form($types[$table_id], $cells, $form_ids)) {
                    continue;
                }

                $seen[(int) $row['id']] = true;
                $out[] = array(
                    'store'    => $store,
                    'id'       => (int) $row['id'],
                    'table_id' => $table_id,
                    'revision' => (int) $row['revision'],
                    'added'    => ((int) $row['added_by_flow'] > 0),
                );
            }
        }
    }

    return $out;
}

/**
 * Rows linked to form submissions, counted by table: those a flow added,
 * which go with the submission, and those that stay. The bin counts with its
 * table. Pure.
 *
 * @param array[] $rows   pg_privacy_wtable_form_rows()
 * @param array   $names  table id => name
 * @return array  table id => name, deleted, kept
 */
function pg_privacy_wtable_form_tables(array $rows, array $names)
{
    $tables = array();

    foreach ($rows as $row) {
        $id = (int) $row['table_id'];

        if (!isset($tables[$id])) {
            $tables[$id] = array('name' => (string) ($names[$id] ?? ('#' . $id)), 'deleted' => 0, 'kept' => 0);
        }

        $tables[$id][$row['added'] ? 'deleted' : 'kept']++;
    }

    ksort($tables);

    return $tables;
}

/**
 * The erasure screen's card of the Data table rows linked to the person's
 * submissions: by table, how many go and how many stay linked. Pure but for
 * lang().
 *
 * @param array $tables  pg_privacy_wtable_form_tables()
 * @param bool  $done    whether the erasure has run
 * @return string  '' for none
 */
function pg_privacy_erase_wtables_card(array $tables, $done)
{
    if (!$tables) {
        return '';
    }

    $rows = '';

    foreach ($tables as $table) {
        $rows .= '
                            <tr>
                                <td class="text-break">' . h($table['name']) . '</td>
                                <td class="text-end">' . pg_format_number($table['deleted'], 0) . '</td>
                                <td class="text-end">' . pg_format_number($table['kept'], 0) . '</td>
                            </tr>';
    }

    return '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Data table rows linked to the submissions')) . '</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Table')) . '</th>
                                <th class="text-end">' . h($done ? lang('Deleted') : lang('Will be deleted')) . '</th>
                                <th class="text-end">' . h(lang('Linked but kept')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>
                <div class="card-body pg-text-meta">' . h(lang('A row a flow added goes with its submission. A row added any other way is the team\'s and stays; check it yourself if it holds the person\'s data.')) . '</div>
            </div>';
}

/**
 * The same counts as rows of the export's Workspace section, one a table:
 * no cell of any row. Pure.
 *
 * @param array $tables  pg_privacy_wtable_form_tables()
 * @return array[]
 */
function pg_privacy_export_wtable_form_rows(array $tables)
{
    $rows = array();

    foreach ($tables as $id => $table) {
        $rows[] = array(
            'record'               => 'table_rows',
            'table_id'             => (int) $id,
            'table'                => (string) $table['name'],
            'goes_with_submission' => (int) $table['deleted'],
            'linked_but_kept'      => (int) $table['kept'],
        );
    }

    return $rows;
}

/**
 * The export summary's table of those counts. Pure but for lang().
 *
 * @param array[] $rows  the Workspace section's rows, of every record
 * @return string  '' when none is a count of linked rows
 */
function pg_privacy_export_wtable_form_html(array $rows)
{
    $html = '';

    foreach ($rows as $row) {
        if (($row['record'] ?? '') === 'table_rows') {
            $html .= '<tr><td>' . h((string) $row['table']) . '</td><td class="num">' . (int) $row['goes_with_submission'] . '</td><td class="num">' . (int) $row['linked_but_kept'] . '</td></tr>';
        }
    }

    return ($html === '') ? '' : '<h2>' . h(lang('Data table rows linked to the submissions')) . '</h2><table><tr><th>' . h(lang('Table')) . '</th><th class="num">'
        . h(lang('Goes with the submission')) . '</th><th class="num">' . h(lang('Linked but kept')) . '</th></tr>' . $html . '</table>';
}

/**
 * What the deletion of these form submissions does to the workflow tables,
 * as parts of the erasure's scope.
 *
 * @param int[] $form_ids
 * @return array  wtable_added_ids, wtable_bin_added_ids (the rows that go),
 *                wtable_form_rows (pg_privacy_wtable_form_tables())
 */
function pg_privacy_wtable_form_scope(array $form_ids)
{
    $rows = pg_privacy_wtable_form_rows($form_ids);
    $scope = array('wtable_added_ids' => array(), 'wtable_bin_added_ids' => array(), 'wtable_form_rows' => array());

    if (!$rows) {
        return $scope;
    }

    foreach ($rows as $row) {
        if ($row['added']) {
            $scope[($row['store'] === 'bin') ? 'wtable_bin_added_ids' : 'wtable_added_ids'][] = $row['id'];
        }
    }

    $names = array();

    foreach (db_items("SELECT id, name FROM ws_wtables WHERE " . _pg_privacy_export_in('id', _pg_privacy_export_column($rows, 'table_id'))) as $table) {
        $names[(int) $table['id']] = (string) $table['name'];
    }

    $scope['wtable_form_rows'] = pg_privacy_wtable_form_tables($rows, $names);

    return $scope;
}

/**
 * What is replaced in the audit trail's lines about the person, by record
 * type: the field list's columns inside before_json and after_json. A user
 * line has the person's account (deleted, so it has no field list of its
 * own); a contact line has the deleted contact's personal columns; a person
 * line (an export) holds only ids, the token and counts. The label is
 * cleared on user, contact, person and application entry lines, where it is
 * the user name, the address or the name; an order keeps its number.
 *
 * @return array  entity_type => column => value, as pg_privacy_erase_tables()
 */
function pg_privacy_erase_audit_fields()
{
    $tables = pg_privacy_erase_tables();

    return array(
        'user'         => array(
            'user_username'      => '{name}',
            'user_email'         => '{token}',
            'user_password_hint' => '',
            'user_google_id'     => '',
        ),
        // With the order's own columns, the product form answers corrected on
        // View Order (pg_order_line_answers_audit()).
        'order'        => $tables['orders']['fields'] + $tables['order_vat_ids']['fields'] + array('line_answers' => ''),
        'order_return' => $tables['order_returns']['fields'],
        'order_withdrawal' => $tables['order_withdrawals']['fields'],
        'contact'      => array(
            'salutation'         => '',
            'first_name'         => '{name}',
            'last_name'          => '',
            'nickname'           => '',
            'suffix'             => '',
            'company'            => '',
            'title'              => '',
            'department'         => '',
            'office_location'    => '',
            'business_address_1' => '',
            'business_address_2' => '',
            'business_city'      => '',
            'business_state'     => '',
            'business_zip_code'  => '',
            'business_phone'     => '',
            'business_fax'       => '',
            'home_address_1'     => '',
            'home_address_2'     => '',
            'home_city'          => '',
            'home_state'         => '',
            'home_zip_code'      => '',
            'home_phone'         => '',
            'home_fax'           => '',
            'mobile_phone'       => '',
            'email_address'      => '{token}',
            'website'            => '',
            'description'        => '',
            'member_id'          => '',
            'affiliate_name'     => '',
            'tax_exemptions'     => '',
            'tax_number'         => '',
            'tax_office'         => '',
            'image'              => '',
        ),
        'person'       => array(),
        // An application's line holds its state and scores; its label may
        // name the applicant.
        'application_entry' => array(),
    );
}

/**
 * What is replaced in the ERP audit trail's payloads, by record type: the
 * columns the erasure replaces on the record itself, and the name a quote
 * was signed with. An account's contact number and note are not payload
 * keys that name a person, and a quote's 'state' is its stage.
 *
 * @return array  object_type => payload key => value, as pg_privacy_erase_tables()
 */
function pg_privacy_erase_erp_audit_fields()
{
    $tables = pg_privacy_erase_tables();

    return array(
        'account' => array_diff_key($tables['erp_accounts']['fields'], array('contact_id' => 0, 'notes' => '')),
        'invoice' => $tables['erp_invoices']['fields'],
        'waybill' => $tables['erp_waybills']['fields'],
        'quote'   => array('signer_name' => '{name}', 'note' => ''),
    );
}

/**
 * What changes in one audit_log row about the person. Pure.
 *
 * Only the columns that are there and differ are replaced; a value left as
 * the trail compacted it (a long text) is replaced whole. A token already in
 * place stays, so an erasure run twice changes nothing.
 *
 * @param array       $row   entity_type, label, before_json, after_json
 * @param string      $name  what '{name}' becomes
 * @param string|null $key   see pg_privacy_person_token()
 * @return array  column => new value, empty when nothing changes
 */
function pg_privacy_erase_audit_row(array $row, $name, $key = null)
{
    $type = isset($row['entity_type']) ? (string) $row['entity_type'] : '';
    $all = pg_privacy_erase_audit_fields();

    if (!isset($all[$type])) {
        return array();
    }

    $changes = array();

    foreach (array('before_json', 'after_json') as $side) {
        $values = isset($row[$side]) && is_string($row[$side]) ? json_decode($row[$side], true) : null;

        if (!is_array($values)) {
            continue;
        }

        $changed = false;

        foreach ($all[$type] as $column => $value) {
            if (!array_key_exists($column, $values)) {
                continue;
            }

            if ($value === '{name}') {
                $value = (string) $name;
            } elseif ($value === '{token}') {
                $value = pg_privacy_erase_token($values[$column], $key);
            }

            if (is_array($values[$column]) || ((string) $values[$column] !== (string) $value)) {
                $values[$column] = $value;
                $changed = true;
            }
        }

        if ($changed) {
            $changes[$side] = json_encode($values, pg_audit_json_flags());
        }
    }

    if (in_array($type, array('user', 'contact', 'person', 'application_entry'), true) && isset($row['label']) && ((string) $row['label'] !== '')) {
        $changes['label'] = '';
    }

    return $changes;
}

/**
 * The statement reading a person's open privacy requests: proven (a request
 * whose address is not proven yet holds nothing back, as anybody can type an
 * address into the site's form), found as the erase entry finds the
 * person's requests, less the one a caller lets through. Only an erasure
 * request is let through, and the person's other erasure requests do not
 * hold it: "Erase and send" answers them with it. Pure.
 *
 * @param array $scope   see pg_privacy_erase_scope()
 * @param int   $except  an erasure request's id, 0 for none
 * @return string  '' when the scope has nothing to match
 */
function pg_privacy_erase_open_requests_query(array $scope, $except = 0)
{
    $where = pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope, 'privacy_requests');

    if ($where === '') {
        return '';
    }

    return "SELECT id, kind, status, received_at, due_at FROM privacy_requests WHERE (" . $where . ") AND (status = 'open') AND (received_at > 0)"
        . (((int) $except > 0) ? " AND (id <> '" . (int) $except . "') AND (kind <> 'erasure')" : '')
        . " ORDER BY due_at ASC, id ASC LIMIT 50";
}

/**
 * The statement reading the person's other open, proven erasure requests,
 * answered and closed with the erasure request let through. Pure.
 *
 * @param array $scope   see pg_privacy_erase_scope()
 * @param int   $except  the erasure request answered
 * @return string  '' when none is let through or the scope has nothing to
 *                 match
 */
function pg_privacy_erase_sibling_erasures_query(array $scope, $except)
{
    $where = pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope, 'privacy_requests');

    if (($where === '') || ((int) $except <= 0)) {
        return '';
    }

    return "SELECT * FROM privacy_requests WHERE (" . $where . ") AND (kind = 'erasure') AND (status = 'open') AND (received_at > 0) AND (id <> '" . (int) $except . "') ORDER BY id ASC LIMIT 50";
}

/**
 * The person's other open erasure requests, whole rows: read before the
 * erasure, which anonymises them.
 *
 * @param array $scope   see pg_privacy_erase_scope()
 * @param int   $except  the erasure request answered
 * @return array  rows of privacy_requests
 */
function pg_privacy_erase_sibling_erasures(array $scope, $except)
{
    if (!pg_schema_has('privacy_requests', 'received_at')) {
        return array();
    }

    $sql = pg_privacy_erase_sibling_erasures_query($scope, $except);

    return ($sql === '') ? array() : db_items($sql);
}

/**
 * A person's open privacy requests, soonest due first: what holds an
 * erasure, "Erase and send" and the passive contacts rule.
 *
 * @param array $scope   see pg_privacy_erase_scope()
 * @param int   $except  a request id, 0 for none
 * @return array  rows: id, kind, status, received_at, due_at
 */
function pg_privacy_erase_open_requests(array $scope, $except = 0)
{
    if (!pg_schema_has('privacy_requests', 'received_at')) {
        return array();
    }

    $sql = pg_privacy_erase_open_requests_query($scope, $except);

    return ($sql === '') ? array() : db_items($sql);
}

/**
 * The statement reading a person's answered information requests, found as
 * the erase entry finds the person's requests: the ones whose download link
 * may still be live. Pure.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return string  '' when the scope has nothing to match
 */
function pg_privacy_erase_link_requests_query(array $scope)
{
    $where = pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope, 'privacy_requests');

    if ($where === '') {
        return '';
    }

    return "SELECT id, kind, received_at, due_at FROM privacy_requests WHERE (" . $where . ") AND (kind = 'information') AND (status = 'answered') ORDER BY id ASC LIMIT 50";
}

/**
 * Whether a request's download link holds an erasure: it still works and
 * nothing was downloaded through it. Ended, withdrawn or downloaded frees
 * the erasure. Pure.
 *
 * @param array $state  pg_privacy_link_state()
 * @return bool
 */
function pg_privacy_erase_link_holds(array $state)
{
    return (($state['state'] ?? '') === 'active') && ((int) ($state['downloaded_at'] ?? 0) === 0);
}

/**
 * A person's answered information requests whose link holds an erasure:
 * what holds an erasure, "Erase and send" and the passive contacts rule.
 * Downloaded is what the request's drawer reads (the audit lines since the
 * last link).
 *
 * @param array    $scope  see pg_privacy_erase_scope()
 * @param int|null $now
 * @return array  rows: id, kind, received_at, due_at, expires_at
 */
function pg_privacy_erase_live_links(array $scope, $now = null)
{
    if (!pg_schema_has('privacy_requests', 'received_at')) {
        return array();
    }

    $sql = pg_privacy_erase_link_requests_query($scope);

    if ($sql === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');

    $now = ($now === null) ? time() : (int) $now;
    $rows = array();

    foreach (db_items($sql) as $row) {
        $expires_at = pg_privacy_link_expires_at((int) $row['id']);

        // No live file: no audit lines to read.
        if (($expires_at === null) || ($expires_at <= $now)) {
            continue;
        }

        $state = pg_privacy_link_state(pg_privacy_request_history((int) $row['id']), $expires_at, $now);

        if (pg_privacy_erase_link_holds($state)) {
            $row['expires_at'] = $state['expires_at'];
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The after side of an erasure's audit line: the person token (under a name
 * the trail does not mask), the ids, and the rows of each table. No address
 * and no name. A person with several addresses has the tokens of the rest
 * under others. An unfinished erasure says partial and the sections that did
 * not run to their end; the line that finishes it says finished. With
 * records of a shared address left out also how many
 * (left) and the marks of those addresses: pg_privacy_address_kept() reads
 * them. Pure.
 *
 * @param array    $scope
 * @param array    $tables  see pg_privacy_erase_run()
 * @param int      $left    pg_privacy_address_left()
 * @param string[] $marks   pg_privacy_address_marks()
 * @param array    $names_left  where the name may still stand, by id
 *                              (pg_privacy_names_left_entry())
 * @param array    $more  further keys of the line
 *                        (pg_privacy_old_left_entry())
 * @return array
 */
function pg_privacy_erase_audit_entry(array $scope, array $tables, $left = 0, array $marks = array(), array $names_left = array(), array $more = array())
{
    $entry = array(
        'person'      => $scope['tokens'] ? (string) reset($scope['tokens']) : '',
        'user_ids'    => implode(',', array_map('intval', $scope['user_ids'])),
        'contact_ids' => implode(',', array_map('intval', $scope['contact_ids'])),
        'deleted'     => array(),
        'anonymised'  => array(),
    );

    foreach ($tables as $table => $done) {
        $entry[($done['action'] === 'delete') ? 'deleted' : 'anonymised'][$table] = (int) $done['rows'];
    }

    // The line is written under the site's own key alone.
    $others = array_values(array_diff(array_slice($scope['tokens'], 1), $scope['kept_tokens'] ?? array()));

    if ($others) {
        $entry['others'] = $others;
    }

    if ($names_left) {
        $entry['names_left'] = $names_left;
    }

    if (isset($scope['work']) && !$scope['work']->whole) {
        $entry['partial'] = true;
        $entry['left_sections'] = implode(',', $scope['work']->failed);
    } elseif (isset($scope['work']) && $scope['work']->told) {
        $entry['finished'] = true;
    }

    // Finished without the answer to the request that asked for it.
    if (isset($scope['work']) && $scope['work']->unsent) {
        $entry['answer'] = $scope['work']->sending ? 'not_known' : 'not_sent';
    }

    $entry += $more;

    return $marks ? $entry + array('left' => (int) $left, 'marks' => array_values($marks)) : $entry;
}

/**
 * Delete the rows found, or replace their columns. A '{token}' column is
 * written one address at a time, each with its own token.
 *
 * @param string $table
 * @param string $where   from pg_privacy_erase_where(); '' writes nothing
 * @param array  $fields  column => value, none for a delete
 * @param string $name    what '{name}' becomes
 */
function _pg_privacy_erase_write($table, $where, array $fields, $name)
{
    if ($where === '') {
        return;
    }

    if (!$fields) {
        db("DELETE FROM `" . $table . "` WHERE " . $where);

        return;
    }

    $column = array_search('{token}', $fields, true);

    if ($column === false) {
        db("UPDATE `" . $table . "` SET " . pg_privacy_erase_set($fields, $name, '') . " WHERE " . $where);

        return;
    }

    foreach (db_values("SELECT DISTINCT `" . $column . "` FROM `" . $table . "` WHERE " . $where) as $value) {
        $same = ($value === null) ? " IS NULL" : " = '" . e($value) . "'";

        db("UPDATE `" . $table . "` SET " . pg_privacy_erase_set($fields, $name, pg_privacy_erase_token($value)) . " WHERE " . $where . " AND (`" . $column . "`" . $same . ")");
    }
}

/**
 * The bookings the person made for somebody else let go of the account, and
 * of the person's own number where that was given for them.
 *
 * @param string $where
 * @param array  $fields
 * @param array  $scope
 * @param string $name
 */
function _pg_privacy_erase_apply_other_bookings($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

    // A number the other person has too stays with their booking.
    $phones = array_diff((array) ($scope['phones'] ?? array()), (array) ($scope['meant']['others_phones'] ?? array()));

    foreach ((array) db_items("SELECT id, phone FROM bookings WHERE " . $where) as $booking) {
        foreach ($phones as $phone) {
            if (pg_booking_phone_same($booking['phone'], $phone)) {
                db("UPDATE bookings SET phone = '' WHERE id = '" . (int) $booking['id'] . "'");
            }
        }
    }

    _pg_privacy_erase_write('bookings', $where, $fields, $name);
}

/**
 * An erasure's step for privacy_requests: an answered information request
 * keeps the person's export as a file behind its signed link for 7 days
 * (includes/fn/privacy_request_link.php). The files of the rows found are
 * deleted before the rows lose the address that finds them, then the rows
 * are anonymised as every other table.
 *
 * @param string $where
 * @param array  $fields
 * @param array  $scope
 * @param string $name
 */
function _pg_privacy_erase_apply_privacy_requests($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_link.php');

    foreach (db_values("SELECT id FROM privacy_requests WHERE " . $where) as $id) {
        pg_privacy_link_delete((int) $id);
    }

    // The answer that has gone stays with its request, as it is kept: with
    // no name and no address.
    $answered = (isset($scope['work']) && $scope['work']->mailed) ? (int) $scope['work']->request : 0;

    if ($answered > 0) {
        _pg_privacy_erase_write('privacy_requests', '(' . $where . ") AND (id = '" . $answered . "')", array_diff_key($fields, array('answer' => '')), $name);
        $where = '(' . $where . ") AND (id <> '" . $answered . "')";
    }

    _pg_privacy_erase_write('privacy_requests', $where, $fields, $name);
}

/**
 * An erasure's last step for privacy_requests: a request whose address was
 * never proven holds nothing back (anybody can type an address into the
 * site's form) and goes with the person, so its proof link pressed later
 * opens no request without an address but answers as a swept one does.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 */
function _pg_privacy_erase_unproven_requests(array $scope)
{
    $where = pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope, 'privacy_requests');

    if (($where !== '') && pg_schema_has('privacy_requests', 'received_at')) {
        db("DELETE FROM privacy_requests WHERE (" . $where . ") AND (received_at = 0)");
    }
}

/**
 * An automatic campaign is one person's e-mail: its own row holds the text
 * as it was filled in, the name, the booked service and the links with it.
 * Without its recipient it keeps its dates for the reports and says nothing
 * of the person; one still waiting is cancelled. A bulk campaign's text is
 * everybody's and stays.
 */
function _pg_privacy_erase_apply_email_recipients($where, array $fields, array $scope, $name)
{
    $ids = _pg_privacy_export_ids((array) db_values("SELECT DISTINCT email_campaign_id FROM email_recipients WHERE " . $where));

    _pg_privacy_erase_write('email_recipients', $where, $fields, $name);

    foreach (array_chunk($ids, 500) as $chunk) {
        db("UPDATE email_campaigns
            SET subject = '" . e($name) . "', body = '', status = IF(status IN ('ready', 'paused'), 'cancelled', status)
            WHERE (type = 'automatic') AND " . _pg_privacy_export_in('id', $chunk) . "
                AND NOT EXISTS (SELECT 1 FROM email_recipients WHERE email_recipients.email_campaign_id = email_campaigns.id)");
    }
}

/**
 * The person's live bookings still to come are cancelled first, the way the
 * agenda cancels one (status and slot in one UPDATE, so the slot opens
 * again, and hold_until 0, so a deposit paid later never books it again),
 * without the mails: the person is being erased. A hold already cancelled
 * when its time was given back loses its hold_until too, so a deposit paid
 * later records the payment and books nothing. Then the personal columns of
 * all their bookings are replaced, the unpaid deposit order of each one
 * cancelled goes with it, and the staff hears of it as of one the customer
 * cancels, by then without the person's name.
 */
function _pg_privacy_erase_apply_bookings($where, array $fields, array $scope, $name)
{
    $now = time();
    $cancelled = (array) db_values("SELECT id FROM bookings WHERE (" . $where . ") AND " . pg_booking_erase_cancel_where($now));

    db("UPDATE bookings SET status = 'cancelled', slot_at = NULL, hold_until = 0, updated_at = '" . $now . "' WHERE (" . $where . ") AND " . pg_booking_erase_cancel_where($now));
    db("UPDATE bookings SET hold_until = 0 WHERE (" . $where . ") AND " . pg_booking_erase_unlapse_where());

    _pg_privacy_erase_write('bookings', $where, $fields, $name);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_staff_bell.php');

    foreach ($cancelled as $id) {
        pg_booking_cancel_order_end((array) db_item("SELECT * FROM bookings WHERE id = '" . (int) $id . "'"));
        pg_booking_staff_bell((int) $id, 'cancelled');
    }
}

/**
 * A record's SEO rows are spread over three tables, seo_issue and seo_link
 * by kind and id: they go with its scores, as when the record is deleted.
 */
function _pg_privacy_erase_apply_seo_record($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

    pg_seo_record_delete(isset($scope['form_ids']) ? (array) $scope['form_ids'] : array());
}

/**
 * The answers of the submissions that go: the copies the site keeps of them
 * (search, translations, the Fediverse) are found by them and go first.
 */
function _pg_privacy_erase_apply_form_data($where, array $fields, array $scope, $name)
{
    if (!empty($scope['gone_form_ids'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');

        pg_privacy_forget_copies((array) $scope['gone_form_ids'], false);
    }

    _pg_privacy_erase_write('form_data', $where, $fields, $name);
}

/**
 * A submission takes what names it, as when it is deleted on its screen
 * (pg_submitted_form_delete()): the comments on it with their attachments,
 * watchers and counters, its bell rows, its view rows, its answers to "Was
 * this helpful?" and its likes. No foreign key ties them to forms.
 */
function _pg_privacy_erase_apply_forms($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

    $form_ids = isset($scope['gone_form_ids']) ? array_map('intval', (array) $scope['gone_form_ids']) : array();

    if ($form_ids) {
        pg_notification_delete_for_record('form_id', $form_ids);
        pg_kb_vote_delete_records($form_ids);
        pg_record_likes_forget_records($form_ids);
        pg_submitted_form_mails_drop($form_ids);
    }

    // Their unpaid fee orders go with them, and nobody is e-mailed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
    $fees = pg_form_fee_delete_read($form_ids);

    foreach ($form_ids as $form_id) {
        pg_sfv_delete_views('submitted_form_id', $form_id);
        pg_comment_delete_record_thread($form_id);
    }

    _pg_privacy_erase_write('forms', $where, $fields, $name);

    pg_form_fee_delete_apply($fees);
    pg_form_fee_delete_results();
}

/**
 * A submission that stays with other people's answers loses its texts, its
 * name and the copies the site keeps of them (search, translations, the
 * Fediverse) and its bell rows. Its thread, view counts and "Was this
 * helpful?" answers are other people's and stay.
 */
function _pg_privacy_erase_apply_kept_forms($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

    $form_ids = array_map('intval', (array) $scope['kept_form_ids']);

    pg_privacy_forget_copies($form_ids, true);
    pg_notification_delete_for_record('form_id', $form_ids);
    // An e-mail still waiting quotes the texts replaced below.
    pg_submitted_form_mails_drop($form_ids);
    pg_privacy_kept_replace($form_ids, $fields, isset($scope['user_ids']) ? (array) $scope['user_ids'] : array(), isset($scope['gone_form_ids']) ? (array) $scope['gone_form_ids'] : array());
}

/**
 * A row that stays with another record loses what points to the person: their
 * account and contact, each only where it is theirs, so another sender stays
 * its sender; and the visit it was sent on, when that was the person's. Its
 * answers, files and address stay.
 */
function _pg_privacy_erase_apply_shared_rows($where, array $fields, array $scope, $name)
{
    $user = _pg_privacy_export_in('user_id', isset($scope['user_ids']) ? (array) $scope['user_ids'] : array());
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $contact = pg_privacy_scope_contact_rows('forms', $scope);
    $links = array(
        'user_id'               => $user,
        'contact_id'            => $contact,
        'last_modified_user_id' => _pg_privacy_export_in('last_modified_user_id', isset($scope['user_ids']) ? (array) $scope['user_ids'] : array()),
    );

    // The visit first: whose it was is read from the links.
    $sent = _pg_privacy_export_any(array($user, ($contact !== '') ? "(" . $contact . " AND (user_id = 0))" : ''));
    $visit = array_diff_key($fields, $links);

    if (($sent !== '') && $visit) {
        _pg_privacy_erase_write('forms', "(" . $where . ") AND " . $sent, $visit, $name);
    }

    foreach (array_intersect_key($links, $fields) as $column => $theirs) {
        if ($theirs !== '') {
            _pg_privacy_erase_write('forms', "(" . $where . ") AND " . $theirs, array($column => $fields[$column]), $name);
        }
    }
}

/**
 * A comment stays in its thread without its writer's name; so do the bell
 * rows that told the staff of it and the search rows of the pages that show
 * it, which hold the name too. Those pages are read again by the next hourly
 * index run. A name too short to stand for the person alone is left to the
 * daily one.
 */
function _pg_privacy_erase_apply_comments($where, array $fields, array $scope, $name)
{
    foreach ((array) db_values("SELECT DISTINCT name FROM comments WHERE " . $where) as $written) {
        if (mb_strlen((string) $written, 'UTF-8') >= 8) {
            db("UPDATE search_items SET content = REPLACE(content, '" . e($written) . "', ''), timestamp = 0 WHERE content LIKE '%" . e(escape_like($written)) . "%'");
        }
    }

    foreach (array_chunk((array) db_values("SELECT id FROM comments WHERE " . $where), 500) as $chunk) {
        db("UPDATE notifications SET user = '' WHERE (action = 'new_comment') AND " . _pg_privacy_export_in('comment_id', array_map('strval', $chunk)));
    }

    _pg_privacy_erase_write('comments', $where, $fields, $name);
}

/**
 * A site chat goes with the bell line that told the operator of it and quotes
 * the visitor's words, as pg_chat_delete() does.
 */
function _pg_privacy_erase_apply_chat_conversations($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/chat.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    foreach (array_chunk((array) db_values("SELECT id FROM chat_conversations WHERE " . $where), 500) as $chunk) {
        $marks = array_map('pg_chat_bell_mark', $chunk);
        pg_notification_delete((array) db_values("SELECT id FROM notifications WHERE (action = 'custom') AND " . _pg_privacy_export_in('send_to', $marks)));
    }

    _pg_privacy_erase_write('chat_conversations', $where, array(), $name);
}

/**
 * An order keeps its row without its buyer; so does the bell row that told
 * the staff of it, whose user column holds the buyer's name and address.
 */
function _pg_privacy_erase_apply_orders($where, array $fields, array $scope, $name)
{
    foreach (array_chunk((array) db_values("SELECT id FROM orders WHERE " . $where), 500) as $chunk) {
        db("UPDATE notifications SET user = '' WHERE (action = 'new_order') AND " . _pg_privacy_export_in('order_id', array_map('strval', $chunk)));
    }

    // The software's own sentence on an unpaid transfer stays.
    if (isset($fields['cancellation_reason'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_texts.php');
        db("UPDATE orders SET cancellation_reason = '' WHERE (" . $where . ") AND " . pg_privacy_reason_goes());
        unset($fields['cancellation_reason']);
    }

    _pg_privacy_erase_write('orders', $where, $fields, $name);
}

/**
 * Bell lines whose title is the title of the person's customer account get
 * the name their account has from now on. The line stays with its receipt or
 * quote, which stay too.
 *
 * @param string[] $actions
 * @param string   $table the table the lines' form_id names
 * @param string   $where the rows of it that are the person's
 * @param string   $name
 */
function _pg_privacy_erase_bell_titles(array $actions, $table, $where, $name)
{
    foreach (array_chunk((array) db_values("SELECT id FROM `" . $table . "` WHERE " . $where), 500) as $chunk) {
        db("UPDATE notifications SET title = '" . e($name) . "' WHERE (action IN ('" . implode("', '", $actions) . "')) AND " . _pg_privacy_export_in('form_id', array_map('strval', $chunk)));
    }
}

/**
 * A receipt keeps its row under another name; so does the bell line that
 * told the staff whose money came in.
 */
function _pg_privacy_erase_apply_erp_cash_transactions($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_bell_titles(array('erp_money'), 'erp_cash_transactions', $where, $name);
    _pg_privacy_erase_write('erp_cash_transactions', $where, $fields, $name);
}

/**
 * A quote stays; the bell lines that say who signed or declined it, or asked
 * for a change, lose the name.
 */
function _pg_privacy_erase_apply_erp_quotes($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_bell_titles(array('erp_quote_signed', 'erp_quote_declined', 'erp_quote_change'), 'erp_quotes', $where, $name);
    _pg_privacy_erase_write('erp_quotes', $where, $fields, $name);
}

/**
 * A received message goes with the bell line that repeats its words and its
 * sender.
 */
function _pg_privacy_erase_apply_whatsapp_inbox($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    foreach (array_chunk((array) db_values("SELECT id FROM whatsapp_inbox WHERE " . $where), 500) as $chunk) {
        pg_notification_delete((array) db_values("SELECT id FROM notifications WHERE (action = 'whatsapp_message') AND " . _pg_privacy_export_in('form_id', array_map('strval', $chunk))));
    }

    _pg_privacy_erase_write('whatsapp_inbox', $where, $fields, $name);
}

/**
 * The lines go with everybody's read marks of them.
 */
function _pg_privacy_erase_apply_mail_failed_bells($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    pg_notification_delete((array) db_values("SELECT id FROM notifications WHERE " . $where));
}

/**
 * A juror's link stops working and their place in the programme is ended
 * first, while the address still finds the row; then the name and the
 * address go. The token hash is set to NULL, not '', as the column is
 * unique. The reviews they gave stay with the entries.
 */
function _pg_privacy_erase_apply_application_reviewers($where, array $fields, array $scope, $name)
{
    db("UPDATE application_reviewers SET token_hash = NULL, revoked_at = IF(revoked_at = 0, '" . time() . "', revoked_at) WHERE " . $where);

    _pg_privacy_erase_write('application_reviewers', $where, $fields, $name);
}

/**
 * A satisfaction survey still queued for the person is cancelled (status 3)
 * and one sent and still unanswered is closed as no answer (status 4) while
 * the person hash still finds them, so the job never sends it or its
 * reminder to an empty recipient; then the person and what they wrote go,
 * the score, band and dates stay.
 */
function _pg_privacy_erase_apply_feedback_responses($where, array $fields, array $scope, $name)
{
    db("UPDATE feedback_responses SET status = 3 WHERE (status = 0) AND (" . $where . ")");
    db("UPDATE feedback_responses SET status = 4 WHERE (status = 1) AND (" . $where . ")");

    _pg_privacy_erase_write('feedback_responses', $where, $fields, $name);
}

/**
 * A walk-in queue number of the person still waiting or called leaves the
 * queue (state left), so no desk calls a number that names nobody; then the
 * person's fields go, the figures stay.
 */
function _pg_privacy_erase_apply_waiting_tickets($where, array $fields, array $scope, $name)
{
    db("UPDATE waiting_tickets SET state = 'left', done_at = '" . time() . "' WHERE (state IN ('waiting', 'called')) AND (" . $where . ")");

    _pg_privacy_erase_write('waiting_tickets', $where, $fields, $name);
}

/**
 * A volunteer's places on shifts not started yet are given up first, each
 * under its shift's lock as their own Cancel gives one up
 * (_pg_volunteer_signup_give_up()): a swap asked of the place ends and the
 * waitlist moves up, which deleting the row alone never did. Then every
 * sign-up of the volunteer goes.
 */
function _pg_privacy_erase_apply_volunteer_signups($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_signup.php');

    $rows = (array) db_items("SELECT volunteer_signups.id, volunteer_signups.programme_id, volunteer_signups.shift_id, volunteer_signups.state, volunteer_shifts.start_time AS start
        FROM volunteer_signups INNER JOIN volunteer_shifts ON volunteer_shifts.id = volunteer_signups.shift_id
        WHERE (volunteer_signups.state IN ('signed', 'waiting')) AND (" . $where . ")");
    $signed = array();

    foreach (pg_volunteer_give_up_rows($rows, date('Y-m-d H:i:s')) as $row) {
        $programme = pg_volunteer_programme_get((int) $row['programme_id']);
        $lock = 'pg_volunteer_shift_' . (int) $row['shift_id'];

        if (($programme === null) || ((int) db_value("SELECT GET_LOCK('" . escape($lock) . "', 5)") !== 1)) {
            continue;
        }

        $shift = pg_volunteer_shift_get((int) $programme['id'], (int) $row['shift_id']);

        foreach (($shift !== null) ? $shift['signups'] : array() as $signup) {
            if ((int) $signup['id'] === (int) $row['id']) {
                _pg_volunteer_signup_give_up($programme, $shift, $signup, $signed);
            }
        }

        db_value("SELECT RELEASE_LOCK('" . escape($lock) . "')");
    }

    foreach ($signed as $place) {
        pg_volunteer_announce('shift.signed_up', $place[0], $place[1]);
    }

    _pg_privacy_erase_write('volunteer_signups', $where, $fields, $name);
}

/**
 * A Fediverse account's comments go the way a block or a Delete of the
 * account takes them (pg_ap_remove_comments()): with their notifications and
 * the records' counters rebuilt. The account's follower row and its likes and
 * boosts have entries of their own.
 */
function _pg_privacy_erase_apply_remote_comments($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_moderation.php');

    pg_ap_remove_comments($where, array());
}

/**
 * A member's likes go with each liked comment's count lowered, as when the
 * account is deleted (pg_comment_likes_forget_user()).
 */
function _pg_privacy_erase_apply_comment_likes($where, array $fields, array $scope, $name)
{
    foreach ((array) $scope['user_ids'] as $user_id) {
        pg_comment_likes_forget_user($user_id);
    }

    _pg_privacy_erase_write('comment_likes', $where, array(), $name);
}

/**
 * Uploaded files go from the disk with their smaller copies, as well as from
 * the files table, as the submitted forms and chat screens delete them, and
 * their texts from the translation store.
 */
function _pg_privacy_erase_apply_files($where, array $fields, array $scope, $name)
{
    $files = db_items("SELECT id, name FROM files WHERE " . $where);

    require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
    $texts = pg_tr_files_texts(array_column((array) $files, 'id'));

    foreach ((array) $files as $file) {
        if (defined('FILE_DIRECTORY_PATH') && ((string) $file['name'] !== '')) {
            @unlink(FILE_DIRECTORY_PATH . '/' . basename((string) $file['name']));
        }

        pg_image_derivative_forget(array($file['id']));
    }

    _pg_privacy_erase_write('files', $where, array(), $name);
    pg_tr_texts_drop($texts, true);
}

/**
 * A gift card the person bought keeps its recipient, who may still be
 * waiting for it; a card sent to the person keeps the buyer's name and
 * message, which are the buyer's.
 */
function _pg_privacy_erase_apply_gift_cards($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_gift_parts('gift_cards', $fields, $scope, $name);
}

/**
 * The order line a gift card is issued from loses the same parts.
 */
function _pg_privacy_erase_apply_order_item_gift_cards($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_gift_parts('order_item_gift_cards', $fields, $scope, $name);
}

/**
 * The two parts of a table that holds gift cards: the sender's name and
 * message of the cards the person bought, the address of those sent to them.
 *
 * @param string $table
 * @param array  $fields  the entry's columns this site has
 * @param array  $scope
 * @param string $name
 */
function _pg_privacy_erase_gift_parts($table, array $fields, array $scope, $name)
{
    $parts = array(
        array(array('order_id' => 'order_ids'), array('from_name', 'message')),
        array(array('recipient_email_address' => 'emails'), array('recipient_email_address')),
    );

    foreach ($parts as $part) {
        $part_where = pg_privacy_erase_where($part[0], $scope, $table);
        $part_fields = array_intersect_key($fields, array_flip($part[1]));

        if (($part_where !== '') && $part_fields) {
            _pg_privacy_erase_write($table, $part_where, $part_fields, $name);
        }
    }
}

/**
 * A document's e-mail is rewritten row by row: each address has its own
 * token, and another recipient of a company's document stays.
 */
function _pg_privacy_erase_apply_erp_document_mails($where, array $fields, array $scope, $name)
{
    foreach (_pg_privacy_erase_document_mail_rows($scope) as $row) {
        db("UPDATE erp_document_mails SET to_address = '" . e(mb_substr($row['change']['to_address'], 0, 500, 'UTF-8')) . "'"
            . ($row['change']['message'] ? ", message = ''" : '') . " WHERE id = '" . $row['id'] . "'");
    }
}

/**
 * The person's store credit: every card with a balance is voided first, with
 * a note line and an audit line (pg_credit_void()), so nothing is left to
 * spend, then the cards brought to zero stop naming the account. A void that
 * lost a race with an order spending the card is tried once more on a fresh
 * read. A card that still holds a balance after that keeps its account, so
 * it never turns into a plain gift card that pays for whoever knows the
 * code; staff void it.
 */
function _pg_privacy_erase_apply_store_credit($where, array $fields, array $scope, $name)
{
    if (function_exists('pg_credit_void')) {
        foreach (db_values("SELECT id FROM gift_cards WHERE (balance > 0) AND " . $where) as $card_id) {
            if (!pg_credit_void((int) $card_id, lang('Personal data erased'))) {
                pg_credit_void((int) $card_id, lang('Personal data erased'));
            }
        }
    }

    _pg_privacy_erase_write('gift_cards', '(' . $where . ') AND (balance = 0)', $fields, $name);
}

/**
 * An erasure's step for erp_invoice_recurrences: a repeat still running
 * stops today, one that ended before keeps the day it did. The write waits
 * for a run that is making the repeat's invoice, which holds the row
 * (erp_invoice_recurring_write()).
 *
 * @param string $where
 * @param array  $fields
 * @param array  $scope
 * @param string $name
 */
function _pg_privacy_erase_apply_erp_invoice_recurrences($where, array $fields, array $scope, $name)
{
    db("UPDATE erp_invoice_recurrences SET stopped_at = '" . time() . "', updated_at = '" . time() . "' WHERE (" . $where . ") AND (status = 'active')");

    _pg_privacy_erase_write('erp_invoice_recurrences', $where, $fields, $name);
}

/**
 * The stored card a person's subscription still charges, as a key that is
 * the same for every row with that card: the sealed text differs from row to
 * row, so the opened one is compared where it can be opened. Pure.
 *
 * @param array  $row  the subscriptions row: status, driver, card_ref
 * @param string $card the opened card_ref, '' when it cannot be opened
 * @return string '' for an ended row or one without a card
 */
function pg_privacy_erase_subscription_card(array $row, $card)
{
    $sealed = (string) ($row['card_ref'] ?? '');

    if ((($row['status'] ?? '') === 'ended') || ($sealed === '')) {
        return '';
    }

    return (string) ($row['driver'] ?? '') . "\n" . (((string) $card !== '') ? (string) $card : $sealed);
}

/**
 * The person's subscriptions end, so the renewal job charges no card once
 * the person is gone: each row is ended under the renewal job's lock (a
 * charge in flight finishes first), without the subscription mails, and
 * the payment service is asked once per card to forget it. A service that
 * does not answer leaves the end standing. Then the card and the account
 * leave the rows.
 */
function _pg_privacy_erase_apply_subscriptions($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions.php');

    $forgotten = array();

    foreach ((array) db_values("SELECT id FROM subscriptions WHERE " . $where) as $id) {
        $id = (int) $id;
        $lock = 'pg_subscription_renewal_' . $id;
        $locked = (int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") === 1;

        // Read inside the lock: a renewal that held it may have charged a
        // replaced card and kept that one.
        $row = (array) db_item("SELECT * FROM subscriptions WHERE id = '" . $id . "'");
        $card = pg_privacy_erase_subscription_card($row, pg_subscription_card_ref_open($row['card_ref'] ?? ''));

        if (($card !== '') && !isset($forgotten[$card])) {
            $forgotten[$card] = true;
            $answer = pg_payment_call((string) $row['driver'], 'subscription_cancel', array(pg_subscription_driver_row($row)));

            if (empty($answer['success'])) {
                log_activity(pg_log_lang(array('string' => 'The payment service did not forget the card of cancelled subscription {var:1}.', 'vars' => array($id))), 'UNKNOWN');
            }
        }

        $now = time();

        if ((string) ($row['status'] ?? 'ended') !== 'ended') {
            // Its history says so with it, however the erasure ends.
            db("START TRANSACTION");
            db("UPDATE subscriptions SET status = 'ended', next_charge_at = 0, updated_at = '" . $now . "', ended_at = IF(ended_at = 0, '" . $now . "', ended_at) WHERE id = '" . $id . "'");
            pg_subscription_event_write($id, 'status_ended', 0, 0, '', lang('Personal data erased'));
            db("COMMIT");
        }

        if ($locked) {
            db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
        }
    }

    _pg_privacy_erase_write('subscriptions', $where, $fields, $name);
}

/**
 * A refund that waits for a clear answer keeps its lines, which its booking
 * needs, and loses the sentence written to the buyer.
 */
function _pg_privacy_erase_apply_order_refund_attempts($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');

    pg_refund_attempts_forget_message($where);
    _pg_privacy_erase_write('order_refund_attempts', $where, $fields, $name);
}

/**
 * A label's document is removed from the disk before its row loses the file
 * name; the row is marked as having lost it (pg_shipment_label_remove_files()).
 */
function _pg_privacy_erase_apply_shipment_labels($where, array $fields, array $scope, $name)
{
    pg_shipment_label_remove_files($where);
    _pg_privacy_erase_write('shipment_labels', $where, $fields, $name);
}

/**
 * The files of an order's proofs are made for them alone, so they go with
 * what was written on them; the versions stay with the order.
 */
function _pg_privacy_erase_apply_order_item_proofs($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    pg_order_proof_files_delete($where);
    _pg_privacy_erase_write('order_item_proofs', $where, $fields, $name);
}

/**
 * A consent kept as proof is tied to the person by their token alone: a row
 * written with only a user or contact id gets the token of their first
 * address before the ids go.
 */
function _pg_privacy_erase_apply_consent_log($where, array $fields, array $scope, $name)
{
    if ($scope['tokens']) {
        db("UPDATE consent_log SET person_token = '" . e(reset($scope['tokens'])) . "' WHERE (person_token = '') AND " . $where);
    }

    _pg_privacy_erase_write('consent_log', $where, $fields, $name);
}

/**
 * The person's back-in-stock requests go with the devices waiting for them
 * (site_push_watch), as pg_stock_notify_forget() removes them: the waits
 * first, while the requests can still be found.
 */
function _pg_privacy_erase_apply_stock_notify($where, array $fields, array $scope, $name)
{
    if (function_exists('pg_site_push_watch_ready') && pg_site_push_watch_ready()) {
        db("DELETE FROM site_push_watch WHERE (kind = '" . PG_SITE_PUSH_KIND_STOCK . "') AND record_id IN (SELECT id FROM stock_notify WHERE " . $where . ")");
    }

    _pg_privacy_erase_write('stock_notify', $where, $fields, $name);
}

/**
 * An account goes as pg_user_delete() deletes one, without the audit line
 * per row: its API devices are revoked, what pg_user_doors_close_queries()
 * lists is closed, its connected accounts ended and revoked, its rights and
 * memberships go with it, and so do the Workspace rows that are only its own
 * (saved replies, command answers, highlights, its plans). It leaves its
 * channels, and one it owned passes on; the line a channel gets carries the
 * replaced name.
 */
function _pg_privacy_erase_apply_user($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    foreach ($scope['user_ids'] as $user_id) {
        pg_auth_token_revoke_user($user_id);

        if (function_exists('pg_connect_forget_user')) {
            pg_connect_forget_user($user_id);
        }

        if (pg_user_ws_load()) {
            ws_gone_flows_user_deleted((int) $user_id, 0, $name);
            ws_channels_user_deleted((int) $user_id, 0, $name);
        }

        // Last, as in pg_user_delete(): leaving can still write a line for it.
        pg_user_doors_close($user_id);
    }

    _pg_privacy_erase_write('user', $where, array(), $name);

    $links = array(
        'aclfolder'                    => 'aclfolder_user',
        'users_contact_groups_xref'    => 'user_id',
        'users_calendars_xref'         => 'user_id',
        'users_ad_regions_xref'        => 'user_id',
        'users_common_regions_xref'    => 'user_id',
        'users_menus_xref'             => 'user_id',
        'users_messages_xref'          => 'user_id',
        'users_shared_components_xref' => 'user_id',
        'ws_saved_replies'             => 'user_id',
        'ws_app_answers'               => 'user_id',
        'ws_highlights'                => 'user_id',
    );

    foreach ($links as $table => $column) {
        if (pg_schema_has($table, $column)) {
            _pg_privacy_erase_write($table, _pg_privacy_export_in($column, $scope['user_ids']), array(), $name);
        }
    }

    // The person's own plans, and their place on plans shared with them.
    if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php');

        foreach ($scope['user_ids'] as $user_id) {
            ws_personal_plans_user_deleted((int) $user_id);
        }
    }
}

/**
 * A workflow table row loses only the cells naming the person, each row in
 * one write against the revision it was read at, so a change made meanwhile
 * is read again rather than lost; the bumped revision tells an open screen
 * the row changed.
 */
function _pg_privacy_erase_apply_ws_wtable_cells($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_wtable_cells($scope['wtable_row_ids'], $scope, 'rows');
}

/**
 * The rows in the tables' bins lose the same cells, as the tables' rows do.
 */
function _pg_privacy_erase_apply_ws_wtable_bin_cells($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_wtable_cells(isset($scope['wtable_bin_ids']) ? $scope['wtable_bin_ids'] : array(), $scope, 'bin');
}

/**
 * The rows a flow added for the submissions leave their tables for good,
 * with no copy in the bin: the rows after each move up, links to it are
 * cleared and its table's channel card is drawn again. The webhooks hear of
 * the delete by the row's id alone; no flow does, as its event would keep the
 * cells. A row changed meanwhile is read again, up to three times: it stays
 * only when its link was emptied. The entries of the bin need no such step.
 */
function _pg_privacy_erase_apply_ws_wtable_added($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    foreach ($scope['wtable_added_ids'] as $id) {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $rows = pg_privacy_wtable_form_rows($scope['form_ids'], array($id));

            if (!$rows || !$rows[0]['added']) {
                break;
            }

            // The whole row, at the revision whose link cell was just read.
            $row = db_item("SELECT * FROM ws_wtable_rows WHERE (id = '" . (int) $id . "') AND (revision = '" . $rows[0]['revision'] . "')");
            $table = db_item("SELECT * FROM ws_wtables WHERE id = '" . $rows[0]['table_id'] . "'");

            if (!is_array($row)) {
                continue;
            }

            $table = is_array($table) ? $table : array('id' => $rows[0]['table_id'], 'name' => '', 'deleted_at' => 1);
            // A table in the bin tells nobody of its rows.
            $events = empty($table['deleted_at']) ? array('webhooks', 'notifications') : array();

            if (ws_wtable_row_delete_store(array('id' => 0), $table, $row, array('revision' => (int) $row['revision']), $events, false)['ok']) {
                break;
            }
        }
    }
}

/**
 * Empty the cells naming the person in these rows of a store
 * (pg_privacy_wtable_rows()), each row written on its revision and read
 * again, up to three times, when it changed meanwhile.
 *
 * @param int[]  $pending
 * @param array  $scope
 * @param string $store  rows | bin
 */
function _pg_privacy_erase_wtable_cells(array $pending, array $scope, $store)
{
    $table = ($store === 'bin') ? 'ws_wtable_row_bin' : 'ws_wtable_rows';

    for ($attempt = 0; $pending && ($attempt < 3); $attempt++) {
        $read = pg_privacy_wtable_rows($scope, 0, $pending, $store);
        $pending = array();

        foreach ($read['rows'] as $row) {
            $cells = pg_privacy_wtable_cells_erased($row['cells'], $row['hits']);
            $json = json_encode((object) $cells, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

            db("UPDATE " . $table . " SET cells = '" . e(($json === false) ? '{}' : $json) . "', revision = revision + 1, updated_at = '" . time() . "'
                WHERE id = '" . $row['id'] . "' AND revision = '" . $row['revision'] . "'");

            if ((int) mysqli_affected_rows(db::$con) !== 1) {
                $pending[] = $row['id'];
            }
        }
    }
}

/**
 * The trail's lines keep who did what and when; what they recorded about the
 * person is replaced, line by line (pg_privacy_erase_audit_row()).
 */
function _pg_privacy_erase_apply_audit_log($where, array $fields, array $scope, $name)
{
    foreach (db_items("SELECT id, entity_type, label, before_json, after_json FROM audit_log WHERE " . $where) as $row) {
        $set = array();

        foreach (pg_privacy_erase_audit_row($row, $name) as $column => $value) {
            $set[] = '`' . $column . '` = ' . (($value === false) ? 'NULL' : "'" . e($value) . "'");
        }

        if ($set) {
            db("UPDATE audit_log SET " . implode(', ', $set) . " WHERE id = '" . (int) $row['id'] . "'");
        }
    }
}

/**
 * The ERP audit trail's functions, which only the ERP's own screens load. A
 * require from here is no web request, which is what their gate stops.
 *
 * @return bool false where the site has no trail
 */
function _pg_privacy_erase_erp_audit_load()
{
    if (!pg_schema_has('erp_audit_log', 'request_id') || !pg_schema_has('erp_accounts', 'title')) {
        return false;
    }

    if (!function_exists('erp_audit_erase_changes')) {
        if (!defined('PG_ERP_ENTRY')) {
            define('PG_ERP_ENTRY', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
    }

    return true;
}

/**
 * What the erasure changes in the ERP audit trail for the scope's accounts.
 *
 * @param array  $scope
 * @param string $name
 * @return array  changes, left, titles (erp_audit_erase_changes())
 */
function _pg_privacy_erase_erp_audit_changes(array $scope, $name)
{
    if (!_pg_privacy_erase_erp_audit_load()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');

        return array('changes' => array(), 'left' => 0, 'titles' => array());
    }

    $emails = _pg_privacy_erase_known_emails($scope);
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $trail = erp_audit_erase_changes($scope['account_ids'], pg_privacy_erase_erp_audit_fields(), $name, 'pg_privacy_erase_token', $emails, _pg_privacy_erase_shared_emails($emails, $scope));

    // A receipt's line repeats the words its movement took from the bank.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');
    $trail['changes'] += pg_privacy_bank_copies_trail(pg_privacy_bank_copies($scope['account_ids'])['cash'], lang('Bank statement line'));

    return $trail;
}

/**
 * The addresses in fields that hold one or several, normalised. Pure.
 *
 * @param array $values
 * @return string[]
 */
function pg_privacy_erase_field_emails(array $values)
{
    $emails = array();

    foreach ($values as $value) {
        foreach (preg_split('/[\s,;]+/', (string) $value) as $email) {
            $email = pg_privacy_normalize_email($email);

            if ($email !== '') {
                $emails[$email] = $email;
            }
        }
    }

    return array_values($emails);
}

/**
 * Every address the person's records hold: those they were found by, their
 * current accounts', and the ones their orders and invoices were made with.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return string[]  normalised
 */
function _pg_privacy_erase_known_emails(array $scope)
{
    $values = $scope['emails'];

    foreach (array(
        array('erp_accounts', 'email', 'id', 'account_ids'),
        array('erp_accounts', 'invoice_email', 'id', 'account_ids'),
        array('erp_invoices', 'account_email', 'account_id', 'account_ids'),
        array('orders', 'billing_email_address', 'id', 'order_ids'),
    ) as $source) {
        $where = _pg_privacy_export_in($source[2], $scope[$source[3]]);

        if (($where !== '') && pg_schema_has($source[0], $source[1])) {
            $values = array_merge($values, (array) db_values("SELECT DISTINCT " . $source[1] . " FROM " . $source[0] . " WHERE " . $where));
        }
    }

    return pg_privacy_erase_field_emails($values);
}

/**
 * Those of the addresses that a current account, a contact or a user which
 * is not the person's has too.
 *
 * @param string[] $emails  normalised
 * @param array    $scope   see pg_privacy_erase_scope()
 * @return string[]
 */
function _pg_privacy_erase_shared_emails(array $emails, array $scope)
{
    if (!$emails) {
        return array();
    }

    $values = array();

    foreach (array(
        array('erp_accounts', 'email', 'id', 'account_ids'),
        array('erp_accounts', 'invoice_email', 'id', 'account_ids'),
        array('contacts', 'email_address', 'id', 'contact_ids'),
        array('user', 'user_email', 'user_id', 'user_ids'),
    ) as $source) {
        if (!pg_schema_has($source[0], $source[1])) {
            continue;
        }

        $own = _pg_privacy_export_in($source[2], $scope[$source[3]]);
        $holds = array();

        foreach (pg_email_spellings($emails) as $email) {
            $holds[] = "(LOCATE('" . e($email) . "', " . $source[1] . ") > 0)";
        }

        $values = array_merge($values, (array) db_values("SELECT DISTINCT " . $source[1] . " FROM `" . $source[0] . "` WHERE (" . implode(' OR ', $holds) . ")" . (($own !== '') ? " AND NOT (" . $own . ")" : '')));
    }

    return array_values(array_intersect($emails, pg_privacy_erase_field_emails($values)));
}

/**
 * The ERP audit trail is rewritten line by line: each keeps who did what,
 * when and for how much, without the person's name and e-mail address.
 */
function _pg_privacy_erase_apply_erp_audit_log($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    erp_audit_erase_write(_pg_privacy_erase_erp_audit_changes($scope, $name)['changes']);
}

/**
 * The person's contacts go, and with them their number from every current
 * account that carries it: one left out as it is not the person's own, a
 * company's, would be linked to whoever has the number. An account of an
 * earlier holder of the number is not touched.
 */
function _pg_privacy_erase_apply_contacts($where, array $fields, array $scope, $name)
{
    if (pg_schema_has('erp_accounts', 'contact_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
        $accounts = pg_privacy_scope_contact_rows('erp_accounts', $scope);

        if ($accounts !== '') {
            db("UPDATE erp_accounts SET contact_id = 0 WHERE (contact_id <> 0) AND " . $accounts);
        }
    }

    _pg_privacy_erase_write('contacts', $where, $fields, $name);
}

/**
 * The person's current accounts lose their personal columns as every other
 * table does, and the ERP audit trail says so: one line an account, under
 * the title it has from now on.
 */
function _pg_privacy_erase_apply_erp_accounts($where, array $fields, array $scope, $name)
{
    _pg_privacy_erase_write('erp_accounts', $where, $fields, $name);

    if (!_pg_privacy_erase_erp_audit_load()) {
        return;
    }

    // An erasure finished later finds the account again: its line is written.
    $since = isset($scope['work']) ? (int) $scope['work']->at : 0;

    foreach ($scope['account_ids'] as $account_id) {
        if (($since > 0) && db_value("SELECT id FROM erp_audit_log WHERE (event = 'erp.account.erased') AND (object_type = 'account') AND (object_id = '" . (int) $account_id . "') AND (created_at >= '" . $since . "') LIMIT 1")) {
            continue;
        }

        erp_audit_write(array(
            'event'       => 'erp.account.erased',
            'object_type' => 'account',
            'object_id'   => (int) $account_id,
            'label'       => (string) $name,
            'detail'      => array('id' => (int) $account_id),
        ));
    }
}
