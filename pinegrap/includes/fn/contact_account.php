<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which ERP account a contact number stands for. An account carries a contact
 * number (erp_accounts.contact_id) and the contact's card names an account
 * (contacts.erp_account_id); an old database server can give the number of a
 * deleted contact out again, so the number alone does not say whose the
 * account is. Three answers:
 *
 *   theirs     the card names it, or it is the one account under the number
 *              that is newer than the day the number became its holder's
 *   earlier    older than that day and not named by the card: no obstacle to
 *              an account of the holder's own
 *   undecided  the card is silent and the day is not known, or two accounts
 *              are newer: nobody guesses, staff choose on the account form
 *
 * Every reader from a contact to its account asks here, never with a query of
 * its own on erp_accounts.contact_id. Reading writes nothing; the card is
 * repaired by whoever finds the account in order to write
 * (erp_account_for_contact()).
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
 * The account of one contact among those that carry its number. Pure.
 *
 * @param int   $card     the account the contact's card names, 0 for none
 * @param array $accounts id => its day, the accounts that carry the number
 * @param int   $since    the day the number became its holder's, 0 for unknown
 * @return array state (theirs, undecided, none), id (0 unless theirs),
 *               accounts (the undecided ones), repair (the card is to name it)
 */
function pg_contact_account_told($card, array $accounts, $since)
{
    $told = array('state' => 'none', 'id' => 0, 'accounts' => array(), 'repair' => false);

    if (((int) $card > 0) && isset($accounts[(int) $card])) {
        return array_replace($told, array('state' => 'theirs', 'id' => (int) $card));
    }

    $newer = array_keys(((int) $since > 0) ? array_filter($accounts, function ($day) use ($since) {
        return (int) $day > (int) $since;
    }) : $accounts);

    if (!$newer) {
        return $told;
    }

    if (((int) $since > 0) && (count($newer) === 1)) {
        return array_replace($told, array('state' => 'theirs', 'id' => $newer[0], 'repair' => true));
    }

    return array_replace($told, array('state' => 'undecided', 'accounts' => $newer));
}

/**
 * The day of an account under a number: that of the line its link to the
 * number left in the audit trail, else the day it was opened. Pure.
 *
 * @param int     $opened     erp_accounts.created_at
 * @param int     $contact_id
 * @param array[] $lines      the account's link lines, the oldest first
 * @return int
 */
function pg_contact_account_day($opened, $contact_id, array $lines)
{
    $last = end($lines);
    $after = is_array($last) ? json_decode((string) $last['after_json'], true) : null;

    return (is_array($after) && ((int) ($after['contact_id'] ?? 0) === (int) $contact_id)) ? (int) $last['created_at'] : (int) $opened;
}

/**
 * The accounts of these contacts. One query, whatever the number of contacts;
 * the audit trail is read only for a contact whose card does not name the
 * account that carries its number.
 *
 * @param int[] $contact_ids
 * @return array contact number => pg_contact_account_told(), without the
 *               numbers no account carries
 */
function pg_contact_accounts(array $contact_ids)
{
    $ids = array_filter(array_unique(array_map('intval', $contact_ids)), function ($id) {
        return $id > 0;
    });
    $found = array();
    $cards = array();

    foreach (array_chunk($ids, 1000) as $chunk) {
        foreach ((array) db_items("SELECT erp_accounts.id, erp_accounts.contact_id, erp_accounts.created_at, contacts.id AS live, contacts.erp_account_id AS card
            FROM erp_accounts LEFT JOIN contacts ON contacts.id = erp_accounts.contact_id
            WHERE erp_accounts.contact_id IN (" . implode(', ', $chunk) . ") ORDER BY erp_accounts.id") as $row) {
            $found[(int) $row['contact_id']][(int) $row['id']] = (int) $row['created_at'];
            $cards[(int) $row['contact_id']] = array((int) $row['live'] > 0, (int) $row['card']);
        }
    }

    $silent = array();

    foreach ($found as $number => $accounts) {
        // Nobody has the number now: its one account stays what it was.
        if (!$cards[$number][0] && (count($accounts) === 1)) {
            $cards[$number][1] = (int) key($accounts);
        } elseif (!isset($accounts[$cards[$number][1]])) {
            $silent[] = $number;
        }
    }

    $since = $silent ? pg_contact_since_list($silent) : array();
    $lines = $since ? pg_contact_account_lines(array_keys(array_replace(...array_values(array_intersect_key($found, $since))))) : array();
    $told = array();

    foreach ($found as $number => $accounts) {
        foreach (isset($since[$number]) ? $accounts : array() as $id => $opened) {
            $accounts[$id] = pg_contact_account_day($opened, $number, $lines[$id] ?? array());
        }

        $told[$number] = pg_contact_account_told($cards[$number][1], $accounts, $since[$number] ?? 0);
    }

    return $told;
}

/**
 * The lines the links of these accounts left in the audit trail
 * (erp_account_contact_log()).
 *
 * @param int[] $account_ids not empty
 * @return array account => its lines, the oldest first
 */
function pg_contact_account_lines(array $account_ids)
{
    $lines = array();

    foreach (pg_audit_ready() ? (array) db_items("SELECT entity_id, created_at, after_json FROM audit_log WHERE (entity_type = 'erp_account') AND (entity_id IN (" . implode(', ', array_map('intval', $account_ids)) . ")) AND (action IN ('contact_link', 'contact_unlink')) ORDER BY id") : array() as $row) {
        $lines[(int) $row['entity_id']][] = $row;
    }

    return $lines;
}

/**
 * The account of one contact, with what is not decided.
 *
 * @param int $contact_id
 * @return array pg_contact_account_told()
 */
function pg_contact_account($contact_id)
{
    return pg_contact_accounts(array($contact_id))[(int) $contact_id] ?? pg_contact_account_told(0, array(), 0);
}

/**
 * @param int $contact_id
 * @return int the contact's account, 0 for none and for one nobody can tell
 */
function pg_contact_account_id($contact_id)
{
    return pg_contact_account($contact_id)['id'];
}

/**
 * Whose an account is, asked from the account's side.
 *
 * @param int $account_id
 * @param int $contact_id the number it carries
 * @return string theirs, earlier, undecided; '' for an account without a contact
 */
function pg_contact_account_holder($account_id, $contact_id)
{
    if ((int) $contact_id <= 0) {
        return '';
    }

    $told = pg_contact_account($contact_id);

    if ($told['id'] === (int) $account_id) {
        return 'theirs';
    }

    return in_array((int) $account_id, $told['accounts'], true) ? 'undecided' : 'earlier';
}
