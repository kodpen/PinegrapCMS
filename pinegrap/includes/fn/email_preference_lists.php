<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which mailing lists the E-mail Preferences page shows a person as being on,
 * and which contacts an answer given there is written to. One address can
 * have several contacts: a guest who joined a list and opened an account
 * later has the guest's contact and the account's.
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
 * The lists some contacts are in, and whether mail of each still reaches one
 * of them: a member without a refusal (an opt_in row of 0) takes it. Pure.
 *
 * @param mixed $members contacts_contact_groups_xref rows
 * @param mixed $answers opt_in rows of the same contacts
 * @return bool[] by contact group id; a group nobody is in is left out
 */
function pg_email_lists_state($members, $answers)
{
    $refused = array();
    $state = array();

    foreach (is_array($answers) ? $answers : array() as $row) {
        if ((int) $row['opt_in'] !== 1) {
            $refused[(int) $row['contact_id'] . ':' . (int) $row['contact_group_id']] = true;
        }
    }

    foreach (is_array($members) ? $members : array() as $row) {
        $group_id = (int) $row['contact_group_id'];
        $takes = !isset($refused[(int) $row['contact_id'] . ':' . $group_id]);
        $state[$group_id] = $takes || !empty($state[$group_id]);
    }

    return $state;
}

/**
 * Whether the answer to a list is written to a contact. A changed answer goes
 * to every contact of the address. A box that came back unticked as it was
 * drawn is a refusal of the visitor's own contact only: another contact may be
 * on the list without the page having shown it. One that came back ticked
 * changes nothing, so the own contact does not join beside the other. Pure.
 *
 * @param bool $own    the contact is the visitor's own
 * @param bool $shown  the box was drawn ticked
 * @param bool $ticked the box was posted ticked
 * @return bool
 */
function pg_email_list_answer_for($own, $shown, $ticked)
{
    return ((bool) $shown !== (bool) $ticked) || ($own && !$ticked);
}

/**
 * Whether an account has proven that its e-mail address is its own.
 *
 * @param int $user_id
 * @return bool
 */
function pg_email_account_proven($user_id)
{
    return ((int) $user_id > 0)
        && pg_user_email_verified_at_column()
        && ((int) db_value("SELECT user_email_verified_at FROM user WHERE user_id = '" . (int) $user_id . "'") > 0);
}

/**
 * The contacts the preferences page reads: the visitor's own, and for somebody
 * who has proven the address (a signed link of a mail to it, or an account
 * that confirmed it) the others that have it.
 *
 * @param int    $contact_id the visitor's own contact, 0 for none
 * @param string $address    the address the page is about
 * @param bool   $proven     the address is known to be the visitor's
 * @return string an SQL condition on contacts
 */
function pg_email_shown_where($contact_id, $address, $proven)
{
    $where = "(contacts.id = '" . (int) $contact_id . "')";
    $address = trim((string) $address);

    if ($proven && ($address !== '')) {
        $where = "(" . $where . " OR (contacts.email_address = '" . e($address) . "'))";
    }

    return $where;
}

/**
 * Whether the opt-in box is drawn ticked: campaigns go to an address while one
 * of its contacts is opted in. Parameters as pg_email_shown_where().
 *
 * @return bool
 */
function pg_email_opt_in_shown($contact_id, $address, $proven)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM contacts
        WHERE (contacts.opt_in = '1') AND " . pg_email_shown_where($contact_id, $address, $proven)) > 0;
}

/**
 * The lists the preferences page shows, as pg_email_lists_state() gives them.
 * Parameters as pg_email_shown_where().
 *
 * @return bool[]
 */
function pg_email_lists_shown($contact_id, $address, $proven)
{
    $where = pg_email_shown_where($contact_id, $address, $proven);

    return pg_email_lists_state(
        db_items(
            "SELECT contacts_contact_groups_xref.contact_id, contacts_contact_groups_xref.contact_group_id
            FROM contacts_contact_groups_xref
            INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
            WHERE " . $where),
        db_items(
            "SELECT opt_in.contact_id, opt_in.contact_group_id, opt_in.opt_in
            FROM opt_in
            INNER JOIN contacts ON contacts.id = opt_in.contact_id
            WHERE " . $where));
}
