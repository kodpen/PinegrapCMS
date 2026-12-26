<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What goes with a person whose e-mail address changes: an address that
 * turned off all e-mail stays off whoever moves to it, and an unsubscribe
 * pressed in a mail to the old address still finds the person, the link of
 * such a mail opens a page with a way on, and coming bookings and waiting
 * mails go to the new address.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');

/**
 * Whether a save gives a person an address they did not have. A change of
 * letter case or of the spaces around it is none, nor is an emptied box. Pure.
 *
 * @param mixed $old the address stored before
 * @param mixed $new the address saved
 * @return bool
 */
function pg_email_given($old, $new)
{
    $old = mb_strtolower(trim((string) $old), 'UTF-8');
    $new = mb_strtolower(trim((string) $new), 'UTF-8');

    return ($new !== '') && ($old !== $new);
}

/**
 * Whether the save of a contact answers the opt-in question itself: the
 * value written differs from the one stored. A switch left as it stood is no
 * answer for the address the contact moves to. Pure.
 *
 * @param mixed $stored contacts.opt_in before the save
 * @param mixed $saved  the value written, null when none was
 * @return bool
 */
function pg_email_opt_in_answered($stored, $saved)
{
    return ($saved !== null) && (((int) $stored === 1) !== ((int) $saved === 1));
}

/**
 * Whether an account has proven that an address is its own.
 *
 * @param int    $user_id
 * @param string $email
 * @return bool
 */
function pg_email_address_proven_by($user_id, $email)
{
    if ((int) $user_id <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');

    return pg_email_account_proven($user_id)
        && pg_email_address_matches($email, db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $user_id . "'"));
}

/**
 * Keeps the opt-out of an address a contact was just written to: with one
 * of its contacts opted out, all of them are. A contact that is off only
 * because nobody asked it (pg_contact_refused_sql()) is no such one, but a
 * refusal of its address reaches it too. Campaigns go to an address
 * while any of its contacts is opted in, so without this an address that
 * unsubscribed is mailed again through the contact that took it, and a
 * person who unsubscribed under the old address through a contact that held
 * the new one. Call it after the contact's own write.
 *
 * A visitor's save writes the visitor's contact alone: the refusal that
 * contact brings reaches the others of the address when the account has
 * proven it, at once or at the proof (pg_email_answers_kept_apply()).
 *
 * @param int    $contact_id the contact written; its audit line is the caller's
 * @param string $email      its address now
 * @param bool   $site       the change is a visitor's, not staff's
 * @param bool   $own_counts false for a contact that started at 0 because
 *                           nobody was asked: its own 0 is no opt-out (the
 *                           mark says so by itself once the column is there)
 * @param bool   $log        false where the caller keeps the refusal of a
 *                           staff change in the consent log itself
 * @return bool  whether the address is opted out
 */
function pg_email_keep_opt_out($contact_id, $email, $site = false, $own_counts = true, $log = true)
{
    $email = trim((string) $email);

    if ($email === '') {
        return false;
    }

    $refused = (int) db_value("SELECT COUNT(*) FROM contacts WHERE (" . pg_email_address_sql('email_address', $email) . ") AND " . pg_contact_refused_sql()
        . ($own_counts ? '' : " AND (id != '" . (int) $contact_id . "')"));

    if ($refused === 0) {
        return false;
    }

    $reached = pg_email_address_sql('email_address', $email);

    if ($site) {
        $user_id = pg_session_signed_in() ? (int) pg_session_user_id($_SESSION) : 0;

        if (!pg_email_address_proven_by($user_id, $email)) {
            $reached = "(" . $reached . ") AND (id = '" . (int) $contact_id . "')";
            $own = $own_counts && db_value("SELECT COUNT(*) FROM contacts WHERE (id = '" . (int) $contact_id . "') AND " . pg_contact_refused_sql());

            if ($own) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
                pg_email_answer_keep($user_id, $contact_id, $email, 'marketing', false);
            }
        }
    }

    $audit_before = pg_audit_fetch_by('contacts', 'email_address', $email);
    unset($audit_before[(int) $contact_id]);

    db("UPDATE contacts SET opt_in = '0'" . pg_contact_answered_sql() . " WHERE (" . $reached . ") AND (opt_in = '1')");
    pg_contact_answered($reached);

    if ($site) {
        pg_audit_site_record_many('update', 'contacts', $audit_before);
    } else {
        pg_audit_record_many('update', 'contacts', $audit_before);

        // The refusal now stands for this address too.
        if ($log) {
            pg_consent_log_staff($contact_id, $email, false);
        }
    }

    return true;
}

/**
 * The contacts an audit line took off an address: the line's e-mail address
 * was it before and another one after. Lines of another field, or that
 * cannot be read, do not count. Pure.
 *
 * @param mixed  $rows  audit_log rows: entity_id, before_json, after_json
 * @param string $email
 * @return int[] contact ids, each once
 */
function pg_email_moved_from_in($rows, $email)
{
    $ids = array();

    if (!is_array($rows)) {
        return array();
    }

    foreach ($rows as $row) {
        $before = json_decode((string) ($row['before_json'] ?? ''), true);
        $after = json_decode((string) ($row['after_json'] ?? ''), true);

        if (!is_array($before) || !is_array($after)
            || !is_string($before['email_address'] ?? null) || !is_string($after['email_address'] ?? null)) {
            continue;
        }

        if (!pg_email_given($email, $before['email_address']) && pg_email_given($email, $after['email_address'])) {
            $ids[(int) $row['entity_id']] = (int) $row['entity_id'];
        }
    }

    return array_values($ids);
}

/**
 * The addresses an unsubscribe pressed in a mail to $email is for: $email
 * itself while a contact has it, else the addresses its contacts moved to
 * since; for a contact merged into another one, the address the person gave
 * it last. Only moves a person made on the site are followed: an address staff
 * corrected may have been a stranger's, who must not unsubscribe somebody
 * else.
 *
 * @param string $email
 * @return string[]
 */
function pg_email_unsubscribe_addresses($email)
{
    $email = (string) $email;

    if (((int) db_value("SELECT COUNT(*) FROM contacts WHERE " . pg_email_address_sql('email_address', $email)) > 0) || !pg_audit_ready()) {
        return array($email);
    }

    $ids = pg_email_moved_from_in(
        db_items(
            "SELECT entity_id, before_json, after_json
            FROM audit_log
            WHERE
                (entity_type = 'contact')
                AND (action = 'update')
                AND (source = 'site')
                AND (before_json LIKE '%" . e(escape_like($email)) . "%')"),
        $email);

    if (!$ids) {
        return array($email);
    }

    $addresses = array();
    $gone = array_combine($ids, $ids);

    foreach ((array) db_items("SELECT id, email_address FROM contacts WHERE id IN (" . implode(', ', $ids) . ")") as $row) {
        unset($gone[(int) $row['id']]);

        if ((string) $row['email_address'] !== '') {
            $addresses[(string) $row['email_address']] = (string) $row['email_address'];
        }
    }

    foreach (pg_email_last_given_addresses($gone) as $address) {
        $addresses[$address] = $address;
    }

    return $addresses ? array_values($addresses) : array($email);
}

/**
 * The addresses the people behind contacts that are gone gave them last on
 * the site, as far as a contact has them today: a merge deletes the contact
 * and leaves its address on the one that stays, unless staff chose another.
 *
 * @param int[] $ids contacts no longer there
 * @return string[]
 */
function pg_email_last_given_addresses(array $ids)
{
    if (!$ids) {
        return array();
    }

    $last = array();

    $rows = db_items(
        "SELECT entity_id, after_json
        FROM audit_log
        WHERE
            (entity_type = 'contact')
            AND (entity_id IN (" . implode(', ', array_map('intval', $ids)) . "))
            AND (action = 'update')
            AND (source = 'site')
        ORDER BY id");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $after = json_decode((string) $row['after_json'], true);

        if (is_array($after) && is_string($after['email_address'] ?? null)) {
            $last[(int) $row['entity_id']] = trim($after['email_address']);
        }
    }

    $last = array_filter($last, 'strlen');

    if (!$last) {
        return array();
    }

    $addresses = array();

    // By the bytes: two addresses may differ by an accent alone.
    foreach ((array) db_items("SELECT DISTINCT CAST(email_address AS BINARY) AS email_address FROM contacts WHERE " . pg_email_addresses_sql('email_address', $last)) as $row) {
        $addresses[] = (string) $row['email_address'];
    }

    return $addresses;
}

/**
 * The unsubscribe pressed in a mail to $email: every contact of the address
 * the person has now is opted out, and the refusal is kept with the person.
 * The caller has checked the signature over $email. Repeating it changes
 * nothing.
 *
 * @param string $email
 * @return void
 */
function pg_email_unsubscribe($email)
{
    foreach (pg_email_unsubscribe_addresses($email) as $target) {
        // Every contact with the address, as the preferences form does.
        $audit_same_address = pg_audit_fetch_by('contacts', 'email_address', $target);
        db(
            "UPDATE contacts
            SET opt_in = '0'" . pg_contact_answered_sql() . ", timestamp = UNIX_TIMESTAMP()
            WHERE " . pg_email_address_sql('email_address', $target));
        pg_audit_site_record_many('update', 'contacts', $audit_same_address);

        // The person behind the address: the account that uses it and that
        // account's contact, else the first contact with the address (as the
        // signed preferences link picks it, with no account). The refusal is
        // kept with them as well as with the address, so it is still found
        // after the person saves a new address. contacts.user is not read: a
        // form a signed-in visitor fills in for somebody else stores the
        // visitor there.
        $person = db_item(
            "SELECT user_id, user_contact AS contact_id
            FROM user
            WHERE " . pg_email_address_sql('user_email', $target) . "
            ORDER BY user_id
            LIMIT 1");

        if (!$person || ((int) $person['contact_id'] <= 0)) {
            $person = array(
                'user_id' => $person ? (int) $person['user_id'] : 0,
                'contact_id' => pg_contact_of_address($target));
        }

        // The refusal goes to the consent log once: a repeated press finds it
        // already recorded for the person and adds nothing.
        pg_consent_log_answers(
            array(
                'email' => $target,
                'user_id' => (int) $person['user_id'],
                'contact_id' => (int) $person['contact_id']),
            array('email:marketing' => false),
            'unsubscribe');
    }
}

/**
 * Whether an audit line shows a contact leaving an address: it had the
 * address before, and after it another one, none, or was deleted. Pure.
 *
 * @param mixed  $rows  audit_log rows of contacts: before_json, after_json
 * @param string $email
 * @return bool
 */
function pg_email_left_in($rows, $email)
{
    $address = function ($json) {
        $side = json_decode((string) $json, true);

        return (is_array($side) && is_string($side['email_address'] ?? null)) ? mb_strtolower(trim($side['email_address']), 'UTF-8') : '';
    };

    $email = mb_strtolower(trim((string) $email), 'UTF-8');

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (($email !== '') && ($address($row['before_json'] ?? '') === $email) && ($address($row['after_json'] ?? '') !== $email)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the audit log saw a contact leave an address, whoever made the
 * change. No without the audit table.
 *
 * @param string $email
 * @param int    $since Unix time: only leaving since then counts, 0 for ever
 * @return bool
 */
function pg_email_left($email, $since = 0)
{
    return pg_audit_ready() && pg_email_left_in(
        db_items(
            "SELECT before_json, after_json
            FROM audit_log
            WHERE
                (entity_type = 'contact')
                AND (action IN ('update', 'delete'))
                " . (((int) $since > 0) ? "AND (created_at >= '" . (int) $since . "')" : '') . "
                AND (before_json LIKE '%" . e(escape_like((string) $email)) . "%')"),
        $email);
}

/**
 * The contact a signed link acts for, 0 for none: the preferences link then
 * opens only the unsubscribe card, the confirmation link of a new address
 * (pg_eap_link_contact()) changes nothing. The whole page is for the person the e-mail was sent to:
 * a link that carries its contact opens while that contact has the address.
 * One that carries none (a mail without a contact, a link sent before links
 * carried it) opens for the contact of the address, unless the audit log saw
 * a contact leave the address: the mail may have been that one's. The caller
 * has checked the signature over $email.
 *
 * @param string $email     the address of the link
 * @param string $signature the link's sig
 * @param int    $since     when the link was made, 0 when it does not tell
 * @return int
 */
function pg_email_link_contact($email, $signature, $since = 0)
{
    $contact_id = pg_email_preferences_signature_contact(trim((string) $signature));

    if ($contact_id > 0) {
        return (int) db_value("SELECT id FROM contacts WHERE (id = '" . $contact_id . "') AND (" . pg_email_address_sql('email_address', (string) $email) . ")");
    }

    $contact_id = pg_contact_of_address($email);

    return (($contact_id > 0) && pg_email_left($email, $since)) ? 0 : $contact_id;
}

/**
 * The address of a preferences link this site signed that opens only the
 * unsubscribe card (pg_email_link_contact()). '' for every other link.
 *
 * @param mixed $id        the link's id
 * @param mixed $signature the link's sig
 * @return string
 */
function pg_email_link_left($id, $signature)
{
    if (!is_string($id) || !is_string($signature) || ($id === '') || ($signature === '')) {
        return '';
    }

    $email = str_rot13((string) base64_decode(trim($id)));

    if (!validate_email_address($email) || !pg_email_preferences_signature_valid($email, trim($signature))) {
        return '';
    }

    return (pg_email_link_contact($email, $signature) > 0) ? '' : $email;
}

/**
 * The card's content for such a link: a button that unsubscribes as the
 * one-click unsubscribe of the same e-mail does, or the answer after it. An
 * old link may have been forwarded, so neither says whether the address was
 * changed, the contact deleted or the address given to another contact, and
 * no other address is named.
 *
 * @param string $email     the address of the link
 * @param string $id        the link's id
 * @param string $signature the link's sig
 * @param bool   $done      the button was pressed
 * @return string HTML
 */
function pg_email_link_left_html($email, $id, $signature, $done)
{
    $software = PATH . SOFTWARE_DIRECTORY;
    $sign_in = '<a href="' . h($software . '/registration_entrance.php?send_to=' . urlencode($software . '/email_preferences.php')) . '">' . h(lang('Sign in')) . '</a>';

    if ($done) {
        return '<p>' . h(lang('Your unsubscribe is recorded.')) . '</p>
            <p>' . h(lang('If an e-mail from us still reaches you, press the unsubscribe link in that e-mail, or sign in to change your preferences.')) . '</p>
            <p class="mb-0">' . $sign_in . '</p>';
    }

    return '<p>' . h(lang(array('string' => 'This link no longer opens the e-mail preferences of {var:1}.', 'vars' => array($email)))) . '</p>
        <p>' . h(lang('If you still get our e-mails, press the button to unsubscribe.')) . '</p>
        <form method="post" action="' . h($software . '/email_preferences.php') . '" class="my-5">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . h($id) . '">
            <input type="hidden" name="sig" value="' . h($signature) . '">
            <button type="submit" name="unsubscribe" value="1" class="pg-button pg-button-fill">' . h(lang('Unsubscribe')) . '</button>
        </form>
        <p>' . h(lang('To choose which e-mails you get, open the link in a newer e-mail or sign in.')) . '</p>
        <p class="mb-0">' . $sign_in . '</p>';
}

/**
 * Prints the card as a page of its own and ends the request.
 *
 * @param string $email     the address of the link
 * @param string $id        the link's id
 * @param string $signature the link's sig
 * @param bool   $done      the button was pressed
 * @return void
 */
function pg_email_link_left_page($email, $id, $signature, $done = false)
{
    // A personal answer behind a signed link: never kept by a cache, never
    // indexed, and the link is not handed to another site as a referrer.
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');

    print output_header_secure(array('title' => lang('Email Preferences')))
        . pg_secure_card('bi-envelope', lang('Email Preferences'), pg_email_link_left_html($email, $id, $signature, $done))
        . output_footer_secure();
    exit;
}

/**
 * Gives an account's coming bookings, its waiting back-in-stock and waiting
 * list requests and its unfinished carts its new address, so that their mails
 * go there. One
 * made with another address than the account's keeps that; past bookings and
 * requests already answered are left as they were.
 *
 * @param int      $user_id
 * @param string   $old the account's address before
 * @param string   $new the address saved
 * @param int|null $now
 * @return void
 */
function pg_email_move_bookings($user_id, $old, $new, $now = null)
{
    $old = trim((string) $old);
    $new = trim((string) $new);

    if (((int) $user_id <= 0) || ($old === '') || !pg_email_given($old, $new)) {
        return;
    }

    if (pg_booking_ready()) {
        db("UPDATE bookings
            SET email = '" . e($new) . "'
            WHERE
                (user_id = '" . (int) $user_id . "')
                AND (" . pg_email_address_sql('email', $old) . ")
                AND (end_at > '" . (($now === null) ? time() : (int) $now) . "')
                AND (status IN ('held', 'requested', 'confirmed'))");
    }

    // The send prefers the request's own address to the account's.
    if (pg_stock_notify_ready()) {
        db("UPDATE stock_notify
            SET email_address = '" . e($new) . "'
            WHERE
                (user_id = '" . (int) $user_id . "')
                AND (" . pg_email_address_sql('email_address', $old) . ")
                AND (sent_at = 0)");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
    pg_carts_take_details(array((int) $user_id), array('email_address' => $old), array('email_address' => $new));
}

/**
 * Gives the e-mails that wait for their send time the address their contact
 * has now. A recipient keeps the address read when the campaign was made: a
 * commercial one was dropped without a word, as no contact has the old
 * address any more, and any other went to the old mailbox. Call it after the
 * contact is written. Left alone: an address typed in by hand, a mail being
 * sent, and a campaign that has the new address already.
 *
 * A campaign has one recipient per address, with one of its contacts: when
 * that one moves off a shared address, the others the campaign was for (in
 * one of its groups, opted in unless it is transactional) get a recipient of
 * their own at the old address. The send checks their opt-in and lists again.
 *
 * @param string $old
 * @param string $new
 * @return void
 */
function pg_email_move_waiting_mail($old, $new)
{
    $old = trim((string) $old);
    $new = trim((string) $new);

    if (($old === '') || !pg_email_given($old, $new) || !pg_schema_has('email_recipients', 'claimed_at')) {
        return;
    }

    // The rows of the update below, so it comes before it. The new row waits
    // for the pick at the send when the first one does (its claim_token).
    db("INSERT INTO email_recipients (email_campaign_id, type, email_address, contact_id, claim_token)
        SELECT email_recipients.email_campaign_id, email_recipients.type, '" . e($old) . "', MIN(others.id), email_recipients.claim_token
        FROM email_recipients
        INNER JOIN contacts ON contacts.id = email_recipients.contact_id
        INNER JOIN email_campaigns ON email_campaigns.id = email_recipients.email_campaign_id
        INNER JOIN contact_groups_email_campaigns_xref AS lists
            ON (lists.email_campaign_id = email_recipients.email_campaign_id) AND (lists.type = 'included')
        INNER JOIN contacts_contact_groups_xref AS members ON members.contact_group_id = lists.contact_group_id
        INNER JOIN contacts AS others ON (others.id = members.contact_id) AND (" . pg_email_address_sql('others.email_address', $old) . ")
        LEFT JOIN email_recipients AS twin
            ON (twin.email_campaign_id = email_recipients.email_campaign_id) AND (" . pg_email_address_sql('twin.email_address', $new) . ")
        WHERE
            (" . pg_email_address_sql('email_recipients.email_address', $old) . ")
            AND (" . pg_email_address_sql('contacts.email_address', $new) . ")
            AND (email_recipients.complete = '0')
            AND (email_recipients.claimed_at = 0)
            AND (twin.id IS NULL)
            AND ((email_campaigns.purpose = 'transactional') OR (others.opt_in = '1'))
        GROUP BY email_recipients.id, email_recipients.email_campaign_id, email_recipients.type, email_recipients.claim_token");

    db("UPDATE email_recipients
        INNER JOIN contacts ON contacts.id = email_recipients.contact_id
        LEFT JOIN email_recipients AS twin
            ON (twin.email_campaign_id = email_recipients.email_campaign_id) AND (" . pg_email_address_sql('twin.email_address', $new) . ")
        SET email_recipients.email_address = '" . e($new) . "'
        WHERE
            (" . pg_email_address_sql('email_recipients.email_address', $old) . ")
            AND (" . pg_email_address_sql('contacts.email_address', $new) . ")
            AND (email_recipients.complete = '0')
            AND (email_recipients.claimed_at = 0)
            AND (twin.id IS NULL)");
}
