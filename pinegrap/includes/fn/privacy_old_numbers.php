<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The records tied to the old number of a contact that was deleted before
 * its person asked for the export or erasure of their data. The contact row
 * is gone, so its number is read from the delete line the audit trail keeps
 * under its address; once that line has expired the link is gone too.
 *
 * A number can be given out again after a server restart, so a record is
 * taken only while the deleted contact held it: not newer than the delete
 * line, and in a table without a date only when nobody had the number since.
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
 * The tables that keep a contact's number after the contact is deleted: the
 * column a row is taken by, the one that says when it was made ('' for none),
 * and whether a row left out is counted. A score and a rhythm are worked out
 * again every night, so one of a number somebody else has now is theirs. The
 * groups and opt-ins go with the contact. Pure.
 *
 * @return array  table => array(id column, date column, counted)
 */
function pg_privacy_old_tables()
{
    return array(
        'orders'                 => array('id', 'order_date', true),
        'forms'                  => array('id', 'submitted_timestamp', true),
        'cart_quotes'            => array('id', 'created_at', true),
        'consent_log'            => array('id', 'created_at', true),
        'contact_journey'        => array('id', 'at', true),
        'contact_scores'         => array('contact_id', '', false),
        'contact_tax_exemptions' => array('id', 'created_at', true),
        'customer_rhythm'        => array('id', '', false),
        'email_recipients'       => array('id', '', true),
        'erp_accounts'           => array('id', 'created_at', true),
        'feedback_responses'     => array('id', 'created_at', true),
        'lead_browsers'          => array('id', 'created_at', true),
        'lead_visits'            => array('id', 'started_at', true),
        'membership_activations' => array('id', 'created_at', true),
        'privacy_requests'       => array('id', 'received_at', true),
        'volunteers'             => array('id', 'applied_at', true),
        'waiting_tickets'        => array('id', 'joined_at', true),
        'whatsapp_inbox'         => array('id', 'received_at', true),
        'whatsapp_outbox'        => array('id', 'created_at', true),
        'ws_channels'            => array('id', 'created_at', true),
        'ws_events'              => array('id', 'created_at', true),
        'ws_mail_conversations'  => array('id', 'created_at', true),
        'ws_personal_plans'      => array('id', 'created_at', true),
    );
}

/**
 * The delete lines of the contacts that carried one of the addresses, whose
 * number is not one the person has now.
 *
 * @param string[] $emails
 * @param int[]    $contact_ids  the person's living contacts
 * @return array[]  id, contact_id, at, email, first_name, last_name, merged
 *                  (its records went to the contact it was merged into, by
 *                  staff's word the same person)
 */
function pg_privacy_old_lines(array $emails, array $contact_ids)
{
    $where = _pg_privacy_export_in('label', $emails);

    if (($where === '') || !pg_audit_ready()) {
        return array();
    }

    $lines = array();
    $requests = array();

    foreach ((array) db_items("SELECT id, created_at, request_id, entity_id, label, before_json FROM audit_log WHERE (entity_type = 'contact') AND (action = 'delete') AND " . $where . " ORDER BY id") as $row) {
        $email = pg_privacy_normalize_email($row['label']);

        // The database compares without accents, the address does not.
        if (((int) $row['entity_id'] <= 0) || !in_array($email, $emails, true) || in_array((int) $row['entity_id'], $contact_ids, true)) {
            continue;
        }

        $before = json_decode((string) $row['before_json'], true);
        $before = is_array($before) ? $before : array();
        $lines[] = array(
            'id'         => (int) $row['id'],
            'contact_id' => (int) $row['entity_id'],
            'at'         => (int) $row['created_at'],
            'email'      => $email,
            'first_name' => (string) ($before['first_name'] ?? ''),
            'last_name'  => (string) ($before['last_name'] ?? ''),
            'request'    => (string) $row['request_id'],
            'merged'     => false,
        );

        if ((string) $row['request_id'] !== '') {
            $requests[(string) $row['request_id']] = "'" . e($row['request_id']) . "'";
        }
    }

    $merged = array();

    foreach ($requests ? (array) db_items("SELECT request_id, after_json FROM audit_log WHERE request_id IN (" . implode(', ', $requests) . ") AND (entity_type = 'contact') AND (action = 'merge')") : array() as $row) {
        $after = json_decode((string) $row['after_json'], true);

        foreach (explode(',', (string) ($after['merged_ids'] ?? '')) as $id) {
            $merged[$row['request_id'] . ' ' . (int) $id] = true;
        }
    }

    foreach ($lines as $index => $line) {
        $lines[$index]['merged'] = isset($merged[$line['request'] . ' ' . $line['contact_id']]);
    }

    return $lines;
}

/**
 * When each deleted contact held its number: from the delete line of whoever
 * had it before to its own. Pure.
 *
 * @param array[] $lines  pg_privacy_old_lines()
 * @param array[] $all    every contact line of those numbers: id, entity_id,
 *                        created_at, action
 * @param int[]   $live   the numbers a contact has now
 * @return array  spans (number => list of (after, until)), again (the
 *                numbers somebody had since), alone (those nobody else had)
 */
function pg_privacy_old_spans(array $lines, array $all, array $live)
{
    $spans = array();
    $again = array_fill_keys(array_map('intval', $live), true);
    $shared = array();
    $mine = array_column($lines, null, 'id');

    foreach ($lines as $line) {
        $after = 0;

        foreach ($all as $row) {
            if ((int) $row['entity_id'] !== $line['contact_id']) {
                continue;
            }

            if (((int) $row['id'] < $line['id']) && ($row['action'] === 'delete')) {
                $after = max($after, (int) $row['created_at']);
                $shared += isset($mine[(int) $row['id']]) ? array() : array($line['contact_id'] => true);
            } elseif (((int) $row['id'] > $line['id']) && !isset($mine[(int) $row['id']])) {
                $again[$line['contact_id']] = true;
            }
        }

        $spans[$line['contact_id']][] = array($after, $line['at']);
    }

    $again = array_intersect_key($again, $spans);

    return array(
        'spans' => $spans,
        'again' => array_keys($again),
        'alone' => array_values(array_diff(array_keys($spans), array_keys($again), array_keys($shared))),
    );
}

/**
 * Which rows of one table are the deleted contact's. Pure.
 *
 * @param array[] $rows   id, contact_id, made (0 when the row does not say)
 * @param array   $spans  pg_privacy_old_spans()
 * @return array  ids; left, how many cannot be told to be theirs: a row
 *                without a day under a number others had, or one written
 *                under the number after the contact was gone
 */
function pg_privacy_old_sort(array $rows, array $spans)
{
    $ids = array();
    $left = 0;

    foreach ($rows as $row) {
        $number = (int) $row['contact_id'];
        $made = (int) $row['made'];
        $mine = false;

        if ($made <= 0) {
            $mine = in_array($number, $spans['alone'], true);
            $left += $mine ? 0 : 1;
        } else {
            foreach ($spans['spans'][$number] ?? array() as $span) {
                $mine = $mine || (($made > $span[0]) && ($made <= $span[1]));
            }

            // One made since is the new holder's when there is one.
            $last = max(array_column($spans['spans'][$number] ?? array(array(0, 0)), 1));
            $left += (!$mine && ($made > $last) && !in_array($number, $spans['again'], true)) ? 1 : 0;
        }

        if ($mine) {
            $ids[] = (int) $row['id'];
        }
    }

    return array('ids' => _pg_privacy_export_ids($ids), 'left' => $left);
}

/**
 * The records tied to the numbers of the deleted contacts.
 *
 * @param array[] $lines  pg_privacy_old_lines()
 * @return array  rows (table => ids), numbers (those nobody else had: what
 *                names a contact without a day is looked for by them), left
 */
function pg_privacy_old_records(array $lines)
{
    $old = array('rows' => array(), 'numbers' => array(), 'left' => 0);
    $numbers = _pg_privacy_export_ids(array_column($lines, 'contact_id'));

    if (!$numbers) {
        return $old;
    }

    $spans = pg_privacy_old_spans(
        $lines,
        (array) db_items("SELECT id, entity_id, created_at, action FROM audit_log WHERE (entity_type = 'contact') AND " . _pg_privacy_export_in('entity_id', $numbers)),
        _pg_privacy_people_live('contacts', 'id', $numbers)
    );
    $old['numbers'] = _pg_privacy_export_ids($spans['alone']);

    foreach (pg_privacy_old_tables() as $table => $columns) {
        list($id, $day, $counted) = $columns;

        if (!pg_schema_has($table, 'contact_id')) {
            continue;
        }

        $day = (($day !== '') && pg_schema_has($table, $day)) ? "`" . $day . "`" : '0';
        $sorted = pg_privacy_old_sort((array) db_items("SELECT " . $id . " AS id, contact_id, " . $day . " AS made FROM `" . $table . "` WHERE " . _pg_privacy_export_in('contact_id', $numbers)), $spans);

        if ($sorted['ids']) {
            $old['rows'][$table] = $sorted['ids'];
        }

        $old['left'] += $counted ? $sorted['left'] : 0;
    }

    return $old;
}

/**
 * What the names on an address and the marks of it are once its deleted
 * contacts are counted in: with another name among them it is shared, and
 * the records of the old numbers stand with those that carry only it. Pure.
 *
 * @param array[]    $lines     pg_privacy_old_lines()
 * @param array[]    $contacts  everybody who has the address now
 * @param array|null $kept      pg_privacy_address_kept()
 * @return array|null  the mark, null when the address is one person's
 */
function pg_privacy_old_kept(array $lines, array $contacts, $kept)
{
    $names = array_filter($lines, function ($line) {
        return !$line['merged'];
    });

    if (!$lines || (($kept === null) && !pg_privacy_people_shared(array_merge(array_values($contacts), array_values($names))))) {
        return $kept;
    }

    $kept = ($kept === null) ? array('emails' => array(), 'at' => max(array_column($lines, 'at')), 'by' => 'leave', 'left' => 0) : $kept;
    $kept['emails'] = array_values(array_unique(array_merge($kept['emails'], array_column($lines, 'email'))));

    return $kept;
}

/**
 * The person found, with the records of their old numbers. Of a shared
 * address they go only with the tick for what carries the address alone;
 * without it they are counted as left out, and nothing is read for a caller
 * that has not said who is meant.
 *
 * @param array   $found  pg_privacy_export_find()
 * @param array[] $lines  pg_privacy_old_lines()
 * @return array
 */
function pg_privacy_old_add(array $found, array $lines)
{
    if (!$lines || !empty($found['choose'])) {
        return $found;
    }

    $old = pg_privacy_old_records($lines);

    if (is_array($found['meant'] ?? null) && !$found['meant']['address_only']) {
        $tables = pg_privacy_old_tables();

        foreach ($old['rows'] as $table => $ids) {
            if ($tables[$table][2]) {
                pg_privacy_address_left($table, $ids);
                pg_privacy_address_left_by(array_column($lines, 'email'));
            }
        }

        $old['rows'] = $old['numbers'] = array();
    }

    $found['old'] = $old;

    return $found;
}

/**
 * The condition on the rows of a table tied to the person's contacts, those
 * of their old numbers included. Pure.
 *
 * @param string $table
 * @param int[]  $contact_ids
 * @param array  $old    rows of pg_privacy_old_records()
 * @param string $alias  the table's alias with its dot, '' for none
 * @return string  '' when there is nothing to look for
 */
function pg_privacy_contact_rows_where($table, array $contact_ids, array $old, $alias = '')
{
    $id = pg_privacy_old_tables()[$table][0] ?? 'id';

    $living = _pg_privacy_export_in($alias . 'contact_id', _pg_privacy_export_ids($contact_ids));
    $gone = _pg_privacy_export_in($alias . $id, $old[$table] ?? array());

    return ($gone === '') ? $living : _pg_privacy_export_any(array($living, $gone));
}

/**
 * The erasure's scope lists of these records: old_<table>_ids, and
 * old_contact_ids for the numbers nobody else had. Pure.
 *
 * @param array $found
 * @return array[]
 */
function pg_privacy_old_scope(array $found)
{
    $scope = array('old_contact_ids' => $found['old']['numbers'] ?? array());

    foreach (array_keys(pg_privacy_old_tables()) as $table) {
        $scope['old_' . $table . '_ids'] = $found['old']['rows'][$table] ?? array();
    }

    return $scope;
}

/**
 * The same condition from a scope. Pure.
 *
 * @param string $table
 * @param array  $scope
 * @return string
 */
function pg_privacy_scope_contact_rows($table, array $scope)
{
    return pg_privacy_contact_rows_where($table, (array) ($scope['contact_ids'] ?? array()), array($table => (array) ($scope['old_' . $table . '_ids'] ?? array())));
}

/**
 * The numbers a text, a cell or a line without a day names the person by.
 * Pure.
 *
 * @param array $scope
 * @return int[]
 */
function pg_privacy_scope_contact_numbers(array $scope)
{
    return _pg_privacy_export_ids(array_merge((array) ($scope['contact_ids'] ?? array()), (array) ($scope['old_contact_ids'] ?? array())));
}

/**
 * The records left out in the erasure's line of the audit trail: how many,
 * nothing else. Pure.
 *
 * @param array $found  pg_privacy_export_find()
 * @return array
 */
function pg_privacy_old_left_entry(array $found)
{
    $left = (int) ($found['old']['left'] ?? 0);

    return ($left > 0) ? array('old_number_left' => $left) : array();
}

/**
 * What the screens say of the records left out. Pure but for lang().
 *
 * @param int $count
 * @return string
 */
function pg_privacy_old_left_text($count)
{
    if ((int) $count <= 0) {
        return '';
    }

    return ((int) $count === 1)
        ? lang('1 record is tied to the number of a deleted contact and is left out: it cannot be told whether it is this person\'s.')
        : lang(array('string' => '{var:1} records are tied to the number of a deleted contact and are left out: it cannot be told whether they are this person\'s.', 'vars' => array(pg_format_number((int) $count, 0))));
}
