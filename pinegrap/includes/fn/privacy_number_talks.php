<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace's SMS and WhatsApp conversations found by a phone number in a
 * personal data request. One goes by its contact or account, as every record
 * found by a number (includes/fn/privacy_numbers.php), and one of nobody by
 * the WhatsApp name it came in under, which is a profile name. A conversation
 * is never split: where a second person wrote in it, it goes whole and the
 * screens say so.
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
 * The conversations of some numbers, each with its number and whose it is.
 * The mailboxes are named, as the index on the number begins with them.
 *
 * @param string[] $numbers
 * @return array[]  table, id, value, number, contact_id, user_id, name
 */
function pg_privacy_talk_rows(array $numbers)
{
    if (!$numbers || !pg_schema_has('ws_mail_conversations', 'customer_phone')) {
        return array();
    }

    $boxes = array_map('intval', (array) db_values("SELECT DISTINCT box_id FROM ws_mail_conversations"));
    $rows = $boxes ? _pg_privacy_address_rows('ws_mail_conversations', 'customer_phone', array_map('strval', $numbers), '(box_id IN (' . implode(', ', $boxes) . '))') : array();

    foreach ($rows as $index => $row) {
        $rows[$index] = array('table' => 'ws_mail_conversations', 'number' => (string) $row['value']) + $row;
    }

    return $rows;
}

/**
 * Rows with quiet set on the conversations that were tied to a contact which
 * is gone, or to an earlier holder of its number: they go with the number as
 * a record of nobody does, and their name asks nothing. Pure.
 *
 * @param array[] $rows  table, contact_id, user_id; was: the contact number
 *                       the row holds, where contact_id is worked out
 * @param array   $live  contacts, users: ids that still exist
 * @return array[]
 */
function pg_privacy_talks_quiet(array $rows, array $live)
{
    foreach ($rows as $index => $row) {
        $rows[$index]['quiet'] = ($row['table'] === 'ws_mail_conversations') && ((int) ($row['was'] ?? $row['contact_id']) > 0)
            && !in_array((int) $row['contact_id'], $live['contacts'], true) && !in_array((int) $row['user_id'], $live['users'], true);
    }

    return $rows;
}

/**
 * The person's conversations among the records of their numbers, and the
 * WhatsApp names that are surely theirs: their own, and those of messages
 * tied to their contact. Pure.
 *
 * @param array[] $rows    pg_privacy_number_named(), of all their numbers
 * @param array   $mine    contact_ids, user_ids, names, called, profiles
 * @param array   $live    contacts, users: ids that still exist
 * @param array   $sorted  pg_privacy_numbers_sort()
 * @param bool    $ticked  the tick of a shared number
 * @return array  others (how many are another contact's or account's), ids,
 *                names (folded)
 */
function pg_privacy_talks_found(array $rows, array $mine, array $live, array $sorted, $ticked)
{
    $ids = array();
    $names = $mine['called'];

    foreach ($rows as $row) {
        if ($row['table'] !== 'ws_mail_conversations') {
            if (($row['profile'] !== '') && in_array((int) $row['contact_id'], $mine['contact_ids'], true)) {
                $names[] = $row['profile'];
            }

            continue;
        }

        $is = pg_privacy_row_is_meant((int) $row['contact_id'], (int) $row['user_id'], $row['name'], array('address_only' => false) + $mine, $live);
        $by_number = $ticked || !in_array($row['number'], $sorted['shared'], true) || (($row['profile'] !== '') && in_array($row['profile'], $mine['profiles'], true));

        if ($is || (($is === null) && $by_number)) {
            $ids[] = (int) $row['id'];
        }
    }

    return array('others' => $sorted['others'], 'ids' => _pg_privacy_export_ids($ids), 'names' => array_values(array_unique($names)));
}

/**
 * How many of the person's conversations hold messages of two WhatsApp names,
 * one of which is not known to be theirs.
 *
 * @param array $found  pg_privacy_export_find()
 * @return int
 */
function pg_privacy_talks_mixed(array $found)
{
    $where = _pg_privacy_export_in('conversation_id', $found['talks']['ids'] ?? array());

    if (($where === '') || !pg_schema_has('ws_mail_items', 'from_name')) {
        return 0;
    }

    $of = array();

    foreach ((array) db_items("SELECT DISTINCT conversation_id, from_name FROM ws_mail_items WHERE (direction = 'in') AND (from_name <> '') AND " . $where) as $row) {
        $of[(int) $row['conversation_id']][pg_privacy_name_fold($row['from_name'])] = true;
    }

    return count(array_filter($of, function ($names) use ($found) {
        return (count($names) > 1) && array_diff(array_map('strval', array_keys($names)), $found['talks']['names']);
    }));
}

/**
 * The sentences for the conversations of a number: those that are another
 * customer's, and those a second person wrote in; '' for none. Names nobody.
 * Pure but for lang().
 *
 * @param int $others
 * @param int $mixed
 * @return string
 */
function pg_privacy_talks_text($others, $mixed)
{
    $said = array();

    if ((int) $others > 0) {
        $said[] = ((int) $others === 1)
            ? lang('1 SMS or WhatsApp conversation of the phone number belongs to another customer and is left out.')
            : lang(array('string' => '{var:1} SMS and WhatsApp conversations of the phone number belong to other customers and are left out.', 'vars' => array(pg_format_number((int) $others, 0))));
    }

    if ((int) $mixed > 0) {
        $said[] = ((int) $mixed === 1)
            ? lang('In 1 conversation messages came under another WhatsApp name too: somebody else has probably written from this number. The conversation is not split.')
            : lang(array('string' => 'In {var:1} conversations messages came under another WhatsApp name too: somebody else has probably written from this number. The conversations are not split.', 'vars' => array(pg_format_number((int) $mixed, 0))));
    }

    return implode(' ', $said);
}

/**
 * pg_privacy_talks_text() of a person found; '' until it is chosen who is
 * meant.
 *
 * @param array $found  pg_privacy_export_find()
 * @return string
 */
function pg_privacy_talks_said(array $found)
{
    return (empty($found['talks']) || !empty($found['choose'])) ? '' : pg_privacy_talks_text($found['talks']['others'] ?? 0, pg_privacy_talks_mixed($found));
}
