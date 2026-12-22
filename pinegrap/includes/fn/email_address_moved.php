<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What goes with a person whose e-mail address changes: an address that
 * turned off all e-mail stays off whoever moves to it, and an unsubscribe
 * pressed in a mail to the old address still finds the person, and coming
 * bookings and waiting mails go to the new address.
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
 * Keeps the opt-out of an address a contact was just written to: with one
 * of its contacts opted out, all of them are. Campaigns go to an address
 * while any of its contacts is opted in, so without this an address that
 * unsubscribed is mailed again through the contact that took it, and a
 * person who unsubscribed under the old address through a contact that held
 * the new one. Call it after the contact's own write.
 *
 * @param int    $contact_id the contact written; its audit line is the caller's
 * @param string $email      its address now
 * @param bool   $site       the change is a visitor's, not staff's
 * @return bool  whether the address is opted out
 */
function pg_email_keep_opt_out($contact_id, $email, $site = false)
{
    $email = trim((string) $email);

    if ($email === '') {
        return false;
    }

    $refused = (int) db_value("SELECT COUNT(*) FROM contacts WHERE (email_address = '" . e($email) . "') AND (opt_in = '0')");

    if ($refused === 0) {
        return false;
    }

    $audit_before = pg_audit_fetch_by('contacts', 'email_address', $email);
    unset($audit_before[(int) $contact_id]);

    db("UPDATE contacts SET opt_in = '0' WHERE (email_address = '" . e($email) . "') AND (opt_in = '1')");

    if ($site) {
        pg_audit_site_record_many('update', 'contacts', $audit_before);
    } else {
        pg_audit_record_many('update', 'contacts', $audit_before);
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
 * since. Only moves a person made on the site are followed: an address staff
 * corrected may have been a stranger's, who must not unsubscribe somebody
 * else.
 *
 * @param string $email
 * @return string[]
 */
function pg_email_unsubscribe_addresses($email)
{
    $email = (string) $email;

    if (((int) db_value("SELECT COUNT(*) FROM contacts WHERE email_address = '" . e($email) . "'") > 0) || !pg_audit_ready()) {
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

    foreach ((array) db_items("SELECT DISTINCT email_address FROM contacts WHERE (id IN (" . implode(', ', $ids) . ")) AND (email_address != '')") as $row) {
        $addresses[] = (string) $row['email_address'];
    }

    return $addresses ? $addresses : array($email);
}

/**
 * Gives an account's coming bookings its new address. A booking keeps the
 * address it was made with and its mails, the reminder with the link that
 * moves or cancels it among them, went on to the old mailbox. One made with
 * another address than the account's keeps that; past bookings are left as
 * they were.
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

    if (((int) $user_id <= 0) || ($old === '') || !pg_email_given($old, $new) || !pg_booking_ready()) {
        return;
    }

    db("UPDATE bookings
        SET email = '" . e($new) . "'
        WHERE
            (user_id = '" . (int) $user_id . "')
            AND (email = '" . e($old) . "')
            AND (end_at > '" . (($now === null) ? time() : (int) $now) . "')
            AND (status IN ('held', 'requested', 'confirmed'))");
}

/**
 * Gives the e-mails that wait for their send time the address their contact
 * has now. A recipient keeps the address read when the campaign was made: a
 * commercial one was dropped without a word, as no contact has the old
 * address any more, and any other went to the old mailbox. Call it after the
 * contact is written. Left alone: an address typed in by hand, a mail being
 * sent, and a campaign that has the new address already.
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

    db("UPDATE email_recipients
        INNER JOIN contacts ON contacts.id = email_recipients.contact_id
        LEFT JOIN email_recipients AS twin
            ON (twin.email_campaign_id = email_recipients.email_campaign_id) AND (twin.email_address = '" . e($new) . "')
        SET email_recipients.email_address = '" . e($new) . "'
        WHERE
            (email_recipients.email_address = '" . e($old) . "')
            AND (contacts.email_address = '" . e($new) . "')
            AND (email_recipients.complete = '0')
            AND (email_recipients.claimed_at = 0)
            AND (twin.id IS NULL)");
}
