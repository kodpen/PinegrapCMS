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
 * @param int   $at       the day of the order asked about, 0 for today: one
 *                        made up to $since is the earlier holder's, and so is
 *                        the one account that carried the number then
 * @return array state (theirs, undecided, none), id (0 unless theirs),
 *               accounts (the undecided ones), repair (the card is to name it)
 */
function pg_contact_account_told($card, array $accounts, $since, $at = 0)
{
    $told = array('state' => 'none', 'id' => 0, 'accounts' => array(), 'repair' => false);

    if (((int) $at > 0) && ((int) $at <= (int) $since)) {
        unset($accounts[(int) $card]);
        $then = array_keys(array_filter($accounts, function ($day) use ($since) {
            return (int) $day <= (int) $since;
        }));

        return array_replace($told, (count($then) === 1)
            ? array('state' => 'theirs', 'id' => $then[0])
            : array('state' => 'undecided', 'accounts' => $then));
    }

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
    $found = pg_contact_account_days(array_intersect_key($found, $since)) + $found;
    $told = array();

    foreach ($found as $number => $accounts) {
        $told[$number] = pg_contact_account_told($cards[$number][1], $accounts, $since[$number] ?? 0);
    }

    return $told;
}

/**
 * The accounts under these numbers with the day of each instead of the day it
 * was opened (pg_contact_account_day()).
 *
 * @param array $found contact number => account => the day it was opened
 * @return array the same, account => its day
 */
function pg_contact_account_days(array $found)
{
    $lines = $found ? pg_contact_account_lines(array_keys(array_replace(...array_values($found)))) : array();

    foreach ($found as $number => $accounts) {
        foreach ($accounts as $id => $opened) {
            $found[$number][$id] = pg_contact_account_day($opened, $number, $lines[$id] ?? array());
        }
    }

    return $found;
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
 * The account an order's contact number stands for: that of whoever had the
 * number on the day of the order.
 *
 * @param array $order contact_id, order_date
 * @return array pg_contact_account_told()
 */
function pg_contact_account_of_order(array $order)
{
    $contact_id = (int) ($order['contact_id'] ?? 0);
    $at = (int) ($order['order_date'] ?? 0);
    $since = (($contact_id > 0) && ($at > 0)) ? pg_contact_since($contact_id) : 0;

    if (($since <= 0) || ($at > $since)) {
        return pg_contact_account($contact_id);
    }

    $accounts = array();

    foreach ((array) db_items("SELECT id, created_at FROM erp_accounts WHERE contact_id = '" . $contact_id . "' ORDER BY id") as $row) {
        $accounts[(int) $row['id']] = (int) $row['created_at'];
    }

    return pg_contact_account_told(
        (int) db_value("SELECT erp_account_id FROM contacts WHERE id = '" . $contact_id . "'"),
        $accounts ? pg_contact_account_days(array($contact_id => $accounts))[$contact_id] : array(),
        $since,
        $at
    );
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
 * The accounts that count as these contacts': theirs and, unless only those
 * are asked for, those nobody can tell not to be. For what an account forbids
 * or is only counted by, such as deleting its contact.
 *
 * @param int[] $contact_ids
 * @param bool  $theirs only the contacts' own
 * @return array account => contact number
 */
function pg_contact_account_held(array $contact_ids, $theirs = false)
{
    $held = array();

    foreach (pg_contact_accounts($contact_ids) as $number => $told) {
        $held += array_fill_keys(($told['id'] > 0) ? array($told['id']) : ($theirs ? array() : $told['accounts']), $number);
    }

    return $held;
}

/**
 * The accounts pg_contact_account_held() counts, with their titles.
 *
 * @param int[] $contact_ids
 * @param bool  $theirs only the contacts' own
 * @return array[] rows with id, contact_id and title
 */
function pg_contact_account_titles(array $contact_ids, $theirs = false)
{
    $held = pg_contact_account_held($contact_ids, $theirs);
    $rows = array();

    foreach ($held ? (array) db_items("SELECT id, title FROM erp_accounts WHERE id IN (" . implode(',', array_keys($held)) . ") ORDER BY id") : array() as $row) {
        $rows[] = array('id' => (int) $row['id'], 'contact_id' => $held[(int) $row['id']], 'title' => (string) $row['title']);
    }

    return $rows;
}

/**
 * A condition that leaves out the accounts of a number's earlier holders, for
 * a query over all accounts. '' while no number was given again.
 *
 * @param string $column the account id column of the query
 * @return string
 */
function pg_contact_account_earlier_sql($column)
{
    $numbers = array_keys(pg_contact_since_all());

    if (!$numbers) {
        return '';
    }

    $earlier = array_diff(
        array_map('intval', (array) db_values("SELECT id FROM erp_accounts WHERE contact_id IN (" . implode(',', $numbers) . ")")),
        array_keys(pg_contact_account_held($numbers))
    );

    return $earlier ? " AND " . $column . " NOT IN (" . implode(',', $earlier) . ")" : '';
}

/**
 * Every account that is the contact's: the one pg_contact_account() answers
 * and, where an older link left several under one number, the others that no
 * earlier holder can have had.
 *
 * @param int $contact_id
 * @return int[]
 */
function pg_contact_account_all($contact_id)
{
    return pg_contact_accounts_all(array($contact_id))[(int) $contact_id] ?? array();
}

/**
 * pg_contact_account_all() for many contacts at once: the number of queries
 * does not grow with them.
 *
 * @param int[] $contact_ids
 * @return array contact number => int[], without the contacts that have none
 */
function pg_contact_accounts_all(array $contact_ids)
{
    $first = array_filter(array_map(function ($told) {
        return $told['id'];
    }, pg_contact_accounts($contact_ids)));
    $found = array();

    foreach ($first ? (array) db_items("SELECT id, contact_id, created_at FROM erp_accounts WHERE contact_id IN (" . implode(', ', array_keys($first)) . ") ORDER BY id") : array() as $row) {
        $found[(int) $row['contact_id']][(int) $row['id']] = (int) $row['created_at'];
    }

    $several = array_filter($found, function ($accounts) {
        return count($accounts) > 1;
    });
    $since = $several ? array_filter(pg_contact_since_list(array_keys($several))) : array();
    $days = pg_contact_account_days(array_intersect_key($several, $since));
    $all = array();

    foreach ($first as $number => $id) {
        $accounts = isset($since[$number]) ? array_filter($days[$number], function ($day) use ($since, $number) {
            return $day > $since[$number];
        }) : ($found[$number] ?? array());

        $all[$number] = array_keys($accounts + array($id => 0));
    }

    return $all;
}

/**
 * Of these accounts, those that are the account of the contact whose number
 * they carry (pg_contact_account_holder()), for a list: the number of
 * queries does not grow with it.
 *
 * @param int[] $account_ids
 * @return int[]
 */
function pg_contact_accounts_theirs(array $account_ids)
{
    $ids = array_values(array_unique(array_map('intval', $account_ids)));
    $numbers = $ids ? (array) db_values("SELECT DISTINCT contact_id FROM erp_accounts WHERE contact_id > 0 AND id IN (" . implode(',', $ids) . ")") : array();
    $all = pg_contact_accounts_all($numbers);

    return $all ? array_values(array_intersect($ids, array_merge(...array_values($all)))) : array();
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

    if (in_array((int) $account_id, pg_contact_account_all($contact_id), true)) {
        return 'theirs';
    }

    return in_array((int) $account_id, pg_contact_account($contact_id)['accounts'], true) ? 'undecided' : 'earlier';
}

/**
 * The contact of an account, for a reader that goes on to the contact.
 *
 * @param int $account_id
 * @return int 0 for none, and for a number that is an earlier holder's or
 *             that nobody can tell
 */
function pg_contact_of_account($account_id)
{
    $contact_id = (int) db_value("SELECT contact_id FROM erp_accounts WHERE id = '" . (int) $account_id . "'");

    return (pg_contact_account_holder($account_id, $contact_id) === 'theirs') ? $contact_id : 0;
}

/**
 * Whether the contact number an account has, or had before it was linked to
 * another, stands for the number's present holder.
 *
 * @param int $account_id
 * @param int $contact_id
 * @return bool
 */
function pg_contact_account_had($account_id, $contact_id)
{
    $account = db_item("SELECT contact_id, created_at FROM erp_accounts WHERE id = '" . (int) $account_id . "'");

    if (is_array($account) && ((int) $account['contact_id'] === (int) $contact_id)) {
        return pg_contact_account_holder($account_id, $contact_id) === 'theirs';
    }

    $since = pg_contact_since($contact_id);

    if ($since === 0) {
        return true;
    }

    $lines = array_filter(pg_contact_account_lines(array($account_id))[(int) $account_id] ?? array(), function ($line) use ($contact_id) {
        return (int) (json_decode((string) $line['after_json'], true)['contact_id'] ?? 0) === (int) $contact_id;
    });

    return pg_contact_account_day(is_array($account) ? $account['created_at'] : 0, $contact_id, $lines) > $since;
}
