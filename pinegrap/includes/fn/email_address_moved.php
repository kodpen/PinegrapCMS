<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What goes with a person whose e-mail address changes: an address that
 * turned off all e-mail stays off whoever moves to it, and an unsubscribe
 * pressed in a mail to the old address still finds the person.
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
