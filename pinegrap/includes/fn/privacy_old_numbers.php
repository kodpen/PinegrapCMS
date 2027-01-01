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
 * The same holds the other way round: whoever has such a number today has the
 * records made since the last delete line of it. Such a number is called held:
 * its records are found by their ids, never by the number.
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
 * Of a person's contact numbers, those another contact had before: one with
 * a contact today that has a delete line, and one without that has several.
 * An erasure that deleted the contact is such a line (pg_contact_since_erased()).
 *
 * @param int[] $contact_ids
 * @param int[] $live         those of them a contact has now
 * @return array  number => line (id of its last delete line), at, live
 */
function pg_privacy_held_numbers(array $contact_ids, array $live)
{
    $where = _pg_privacy_export_in('entity_id', _pg_privacy_export_ids($contact_ids));
    $held = array();
    $gone = array();

    if (($where === '') || !pg_audit_ready()) {
        return $held;
    }

    foreach ((array) db_items("SELECT entity_id, COUNT(*) AS times, MAX(id) AS line, MAX(created_at) AS at FROM audit_log WHERE (entity_type = 'contact') AND (action = 'delete') AND " . $where . " GROUP BY entity_id") as $row) {
        $gone[(int) $row['entity_id']] = array('times' => (int) $row['times'], 'line' => (int) $row['line'], 'at' => (int) $row['at']);
    }

    foreach (pg_contact_since_erased($contact_ids) as $row) {
        $one = $gone[$row['entity_id']] ?? array('times' => 0, 'line' => 0, 'at' => 0);
        $gone[$row['entity_id']] = array('times' => $one['times'] + 1, 'line' => max($one['line'], $row['id']), 'at' => max($one['at'], $row['created_at']));
    }

    foreach ($gone as $number => $one) {
        $is_live = in_array($number, $live, true);

        if ($is_live || ($one['times'] > 1)) {
            $held[$number] = array('line' => $one['line'], 'at' => $one['at'], 'live' => $is_live);
        }
    }

    return $held;
}

/**
 * The contact a record names, by the day it was made: 0 when the number has
 * gone to somebody else since, or its contact had gone before.
 *
 * @param int $contact_id
 * @param int $at          when the record was made
 * @return int
 */
function pg_privacy_number_then($contact_id, $at)
{
    $contact_id = (int) $contact_id;

    if (($contact_id <= 0) || !pg_audit_ready()) {
        return max(0, $contact_id);
    }

    $gone = array_map('intval', (array) db_values("SELECT created_at FROM audit_log WHERE (entity_type = 'contact') AND (action = 'delete') AND (entity_id = '" . $contact_id . "')"));
    $gone = array_merge($gone, array_column(pg_contact_since_erased(array($contact_id)), 'created_at'));

    if (!$gone) {
        return $contact_id;
    }

    $since = count(array_filter($gone, function ($day) use ($at) {
        return $day >= (int) $at;
    }));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    $live = (bool) _pg_privacy_people_live('contacts', 'id', array($contact_id));

    return ($live ? ($since === 0) : ($since === 1)) ? $contact_id : 0;
}

/**
 * The contact a personal data request is tied to: whoever had the number
 * when it was received.
 *
 * @param array $request  contact_id, received_at
 * @return int
 */
function pg_privacy_request_contact(array $request)
{
    return pg_privacy_number_then($request['contact_id'] ?? 0, $request['received_at'] ?? 0);
}

/**
 * The delete lines of the contacts that carried one of the addresses.
 *
 * @param string[] $emails
 * @param int[]    $contact_ids  numbers not to look for: every record of them
 *                               is found by the number
 * @param int[]|null $numbers    the numbers with a delete line
 *                               (pg_contact_since_deleted()): their lines are
 *                               read by the index on the record, which spares
 *                               a long trail; null reads the trail
 * @return array[]  id, contact_id, at, email, first_name, last_name, merged
 *                  (its records went to the contact it was merged into, by
 *                  staff's word the same person)
 */
function pg_privacy_old_lines(array $emails, array $contact_ids, $numbers = null)
{
    $where = ($numbers === array()) ? '' : _pg_privacy_export_in('label', $emails);

    if (($where !== '') && $numbers) {
        $where .= " AND (entity_id IN (" . implode(', ', array_map('intval', $numbers)) . "))";
    }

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

        $before = pg_privacy_old_before($row);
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
 * What a line of the trail says a record held before it. Pure.
 *
 * @param array $row  before_json
 * @return array
 */
function pg_privacy_old_before(array $row)
{
    $before = json_decode((string) $row['before_json'], true);

    return is_array($before) ? $before : array();
}

/**
 * The lines of the trail that say which address or numbers some contacts or
 * accounts had before a change, with the delete lines that part one holder of
 * a number from the next. By the index on the record.
 *
 * @param string $type  contact or user
 * @param int[]  $ids
 * @return array  id => list of id, action, at, before (the fields that
 *                changed as they were), the newest first
 */
function pg_privacy_old_changes($type, array $ids)
{
    $where = _pg_privacy_export_in('entity_id', _pg_privacy_export_ids($ids));
    $changes = array();

    if (($where === '') || !pg_audit_ready()) {
        return $changes;
    }

    $fields = ($type === 'user') ? "(before_json LIKE '%\"user_email\"%')" : "(before_json LIKE '%\"email_address\"%') OR (before_json LIKE '%phone\"%')";

    foreach ((array) db_items("SELECT id, entity_id, action, created_at, before_json FROM audit_log WHERE (entity_type = '" . (($type === 'user') ? 'user' : 'contact') . "') AND " . $where . " AND ((action = 'delete') OR " . $fields . ") ORDER BY id DESC") as $row) {
        $changes[(int) $row['entity_id']][] = array('id' => (int) $row['id'], 'action' => (string) $row['action'], 'at' => (int) $row['created_at'], 'before' => array_filter(pg_privacy_old_before($row), 'is_scalar'));
    }

    return $changes;
}

/**
 * When each deleted contact held its number: from the delete line of whoever
 * had it before to its own. Pure.
 *
 * @param array[] $lines  pg_privacy_old_lines()
 * @param array[] $all    every contact line of those numbers: id, entity_id,
 *                        created_at, action
 * @param int[]   $live   the numbers a contact has now
 * @param array[] $held   pg_privacy_held_numbers(): the person has the living
 *                        ones since the last delete line. One only they
 *                        themselves had before is not in the answer
 * @return array  spans (number => list of (after, until)), again (the
 *                numbers somebody had since), alone (those nobody else had)
 */
function pg_privacy_old_spans(array $lines, array $all, array $live, array $held = array())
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

    foreach ($held as $number => $since) {
        $others = array_filter($all, function ($row) use ($number, $mine) {
            return ((int) $row['entity_id'] === $number) && ($row['action'] === 'delete') && !isset($mine[(int) $row['id']]);
        });

        if (!$others) {
            unset($spans[$number]);
            continue;
        }

        $spans[$number] = array_merge($spans[$number] ?? array(), $since['live'] ? array(array($since['at'], PHP_INT_MAX)) : array());
        $again[$number] = true;
    }

    $again = array_intersect_key($again, $spans);

    return array(
        'spans' => $spans,
        'again' => array_keys($again),
        'alone' => array_values(array_diff(array_keys($spans), array_keys($again), array_keys($shared))),
    );
}

/**
 * When the holders of a number that a contact was merged into began to have
 * it, those after a delete line only. Pure.
 *
 * @param array[] $all  see pg_privacy_old_spans()
 * @return array  number => days
 */
function pg_privacy_old_joined(array $all)
{
    $joined = array();

    foreach ($all as $merge) {
        $began = 0;

        foreach (($merge['action'] === 'merge') ? $all : array() as $row) {
            if (($row['action'] === 'delete') && ((int) $row['entity_id'] === (int) $merge['entity_id']) && ((int) $row['id'] < (int) $merge['id'])) {
                $began = max($began, (int) $row['created_at']);
            }
        }

        if ($began > 0) {
            $joined[(int) $merge['entity_id']][] = $began;
        }
    }

    return $joined;
}

/**
 * Which rows of one table are the person's. Pure.
 *
 * @param array[] $rows   id, contact_id, made (0 when the row does not say),
 *                        known (it carries their address, which finds it)
 * @param array   $spans  pg_privacy_old_spans(), and joined of
 *                        pg_privacy_old_joined()
 * @return array  ids; left, how many cannot be told to be theirs: a row
 *                without a day under a number others had, one written under
 *                the number after the contact was gone, or one a merge may
 *                have brought to it
 */
function pg_privacy_old_sort(array $rows, array $spans)
{
    $ids = array();
    $left = 0;

    foreach ($rows as $row) {
        $number = (int) $row['contact_id'];
        $made = (int) $row['made'];
        $mine = false;
        $unsure = false;

        if ($made <= 0) {
            $mine = in_array($number, $spans['alone'], true);
            $unsure = !$mine;
        } else {
            $theirs = $spans['spans'][$number] ?? array();
            $began = array_column($theirs, 0);
            $joined = $spans['joined'][$number] ?? array();

            foreach ($theirs as $span) {
                $mine = $mine || (($made > $span[0]) && ($made <= $span[1]));
            }

            // One made since is the new holder's when there is one.
            $unsure = !$mine && !in_array($number, $spans['again'], true) && ($made > max(array_column($theirs, 1) ?: array(0)));

            // Of what was there before a merge it cannot be told what came
            // with it: one of theirs may be the other's, and the reverse.
            foreach ($joined as $day) {
                if (($made <= $day) && ($mine !== in_array($day, $began, true))) {
                    $mine = false;
                    $unsure = true;
                    break;
                }
            }
        }

        $left += ($unsure && empty($row['known'])) ? 1 : 0;

        if ($mine) {
            $ids[] = (int) $row['id'];
        }
    }

    return array('ids' => _pg_privacy_export_ids($ids), 'left' => $left);
}

/**
 * The column of each table that holds the address its rows are found by too.
 * Pure but for lang().
 *
 * @return array  table => column
 */
function pg_privacy_old_addresses()
{
    $columns = array();

    foreach (pg_privacy_erase_tables() as $entry => $spec) {
        $column = array_search('emails', $spec['find'], true);

        if ($column !== false) {
            $columns[$spec['table'] ?? $entry] = $column;
        }
    }

    // The erasure finds these by a list of their own.
    return $columns + array('orders' => 'billing_email_address', 'ws_mail_conversations' => 'customer_email');
}

/**
 * The rows of one table, a channel tied by hand to the number it has as made
 * on the day of the last tie, and a browser or a visit of the visitor journey
 * on the day of its own: it is of whoever had the number then.
 *
 * @param string  $table
 * @param array[] $rows  see pg_privacy_old_sort()
 * @return array[]
 */
function pg_privacy_old_tied($table, array $rows)
{
    if (!in_array($table, array('ws_channels', 'lead_browsers', 'lead_visits'), true) || !$rows) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');

    if ($table !== 'ws_channels') {
        $days = pg_contact_since_browser_days($table, array_unique(array_column($rows, 'contact_id')), array_column($rows, 'id'));

        foreach ($rows as $index => $row) {
            $rows[$index]['made'] = $days[(int) $row['id']]['at'] ?? (int) $row['made'];
        }

        return $rows;
    }

    $ties = pg_contact_since_channel_ties(array_unique(array_column($rows, 'contact_id')), array_column($rows, 'id'));

    foreach ($rows as $index => $row) {
        $rows[$index]['made'] = max((int) $row['made'], $ties[(int) $row['id']]['at'] ?? 0);
    }

    return $rows;
}

/**
 * The records tied to the numbers of the deleted contacts, and to those of
 * the living ones that somebody else had before.
 *
 * @param array[]  $lines   pg_privacy_old_lines()
 * @param array[]  $held    pg_privacy_held_numbers()
 * @param string[] $emails  the person's
 * @return array  rows (table => ids), numbers (those nobody else had: what
 *                names a contact without a day is looked for by them), held
 *                (those of $held somebody else did have), left
 */
function pg_privacy_old_records(array $lines, array $held = array(), array $emails = array())
{
    $old = array('rows' => array(), 'numbers' => array(), 'held' => array(), 'left' => 0);
    $numbers = _pg_privacy_export_ids(array_merge(array_column($lines, 'contact_id'), array_keys($held)));

    if (!$numbers) {
        return $old;
    }

    $all = (array) db_items("SELECT id, entity_id, created_at, action FROM audit_log WHERE (entity_type = 'contact') AND " . _pg_privacy_export_in('entity_id', $numbers));
    $all = array_merge($all, pg_contact_since_erased($numbers));
    $spans = pg_privacy_old_spans($lines, $all, _pg_privacy_people_live('contacts', 'id', $numbers), $held);
    $spans['joined'] = pg_privacy_old_joined($all);
    $numbers = array_keys($spans['spans']);
    $old['numbers'] = _pg_privacy_export_ids($spans['alone']);
    $old['held'] = array_intersect_key($held, $spans['spans']);

    if (!$numbers) {
        return $old;
    }

    // What is worked out again every night is about whoever has the number.
    $nightly = array('alone' => array_merge($spans['alone'], array_keys(array_filter($old['held'], function ($since) {
        return $since['live'];
    })))) + $spans;
    $addresses = $emails ? pg_privacy_old_addresses() : array();

    foreach (pg_privacy_old_tables() as $table => $columns) {
        list($id, $day, $counted) = $columns;

        if (!pg_schema_has($table, 'contact_id')) {
            continue;
        }

        $day = (($day !== '') && pg_schema_has($table, $day)) ? "`" . $day . "`" : '0';
        $known = (isset($addresses[$table]) && pg_schema_has($table, $addresses[$table])) ? ", (" . _pg_privacy_export_in($addresses[$table], $emails) . ") AS known" : '';
        $sorted = pg_privacy_old_sort(pg_privacy_old_tied($table, (array) db_items("SELECT " . $id . " AS id, contact_id, " . $day . " AS made" . $known . " FROM `" . $table . "` WHERE " . _pg_privacy_export_in('contact_id', $numbers))), $counted ? $spans : $nightly);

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
 * @param array[]    $contacts  everybody who has the address now, and the
 *                              names its records carry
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
 * The person found, with the records of their old numbers and those of a
 * number they have now that somebody else had before. Of a shared address the
 * old numbers' go only with the tick for what carries the address alone;
 * without it they are counted as left out, and none is read for a caller
 * that has not said who is meant.
 *
 * @param array   $found  pg_privacy_export_find()
 * @param array[] $lines  pg_privacy_old_lines()
 * @param array[] $held   pg_privacy_held_numbers()
 * @return array  old: pg_privacy_old_records(), when there is any
 */
function pg_privacy_old_add(array $found, array $lines, array $held = array())
{
    $choose = !empty($found['choose']);
    $held = array_intersect_key($held, array_flip($found['person']['contact_ids']));
    $emails = $found['person']['emails'];
    $lines = $choose ? array() : $lines;

    if (!$lines && !$held) {
        return $found;
    }

    $narrow = $lines && is_array($found['meant'] ?? null) && !$found['meant']['address_only'];
    // Narrowed, a deleted contact of the address is somebody else: what it
    // left under a number of theirs is counted, not taken.
    $old = pg_privacy_old_records($lines, $narrow ? array_diff_key($held, array_flip(array_column($lines, 'contact_id'))) : $held, $emails);

    if ($narrow) {
        $tables = pg_privacy_old_tables();
        $own = pg_privacy_old_records(array(), $held, $emails);

        foreach ($old['rows'] as $table => $ids) {
            $ids = array_values(array_diff($ids, $own['rows'][$table] ?? array()));

            if ($ids && $tables[$table][2]) {
                pg_privacy_address_left($table, $ids);
                pg_privacy_address_left_by(array_column($lines, 'email'));
            }
        }

        $old = array('left' => $old['left']) + $own;
    }

    if (!$lines && !$old['held']) {
        return $found;
    }

    $found['old'] = $old;

    if (is_array($found['meant'] ?? null)) {
        $found['meant'] = pg_privacy_held_meant($found['meant'], $found);
    }

    return $found;
}

/**
 * Who is meant, with the held numbers among theirs and the records under
 * those that are theirs: the number says nothing of another record. Pure.
 *
 * @param array $meant  pg_privacy_people_choice()
 * @param array $found  old: pg_privacy_old_add()
 * @return array
 */
function pg_privacy_held_meant(array $meant, array $found)
{
    return empty($found['old']['held']) ? $meant
        : array('held' => array_keys($found['old']['held']), 'held_rows' => $found['old']['rows']) + $meant;
}

/**
 * The contact number a record says it is by: 0 for one an earlier holder of
 * a held number may have left. Pure.
 *
 * @param string $table
 * @param array  $row    id, contact_id
 * @param array  $meant  pg_privacy_held_meant()
 * @return int
 */
function pg_privacy_held_contact($table, array $row, array $meant)
{
    $contact_id = (int) $row['contact_id'];

    return (in_array($contact_id, $meant['held'] ?? array(), true) && !in_array((int) $row['id'], $meant['held_rows'][$table] ?? array(), true)) ? 0 : $contact_id;
}

/**
 * The person's contacts whose number alone finds a record. Pure.
 *
 * @param array $scope  contact_ids, held_contact_ids
 * @return int[]
 */
function pg_privacy_scope_plain_contacts(array $scope)
{
    return _pg_privacy_export_ids(array_diff(array_map('intval', (array) ($scope['contact_ids'] ?? array())), array_map('intval', (array) ($scope['held_contact_ids'] ?? array()))));
}

/**
 * The condition that keeps what an earlier holder of a held number left out
 * of a statement that finds by the person's contacts. Pure.
 *
 * @param string $table
 * @param array  $scope
 * @param string $alias  with its dot, '' for none
 * @return string  '' when nobody had a number of theirs before
 */
function pg_privacy_scope_held_except($table, array $scope, $alias = '')
{
    $held = _pg_privacy_export_in($alias . 'contact_id', _pg_privacy_export_ids((array) ($scope['held_contact_ids'] ?? array())));

    if ($held === '') {
        return '';
    }

    $theirs = _pg_privacy_export_in($alias . (pg_privacy_old_tables()[$table][0] ?? 'id'), (array) ($scope['old_' . $table . '_ids'] ?? array()));

    return "NOT (" . $held . (($theirs !== '') ? " AND NOT (" . $theirs . ")" : '') . ")";
}

/**
 * The lines of the audit trail about the person's contacts, by their number:
 * of one somebody else had before, those written since. Pure.
 *
 * @param array $found  person, old
 * @return string  '' for none
 */
function pg_privacy_contact_lines_where(array $found)
{
    $held = $found['old']['held'] ?? array();
    $lines = array(_pg_privacy_export_in('entity_id', pg_privacy_scope_contact_numbers(array('contact_ids' => $found['person']['contact_ids']) + pg_privacy_old_scope($found))));

    foreach ($held as $number => $since) {
        // Of a merged contact that is not theirs only records are.
        $lines[] = ($since['live'] && in_array($number, $found['person']['contact_ids'], true)) ? "((entity_id = " . (int) $number . ") AND (id > " . (int) $since['line'] . "))" : '';
    }

    $where = _pg_privacy_export_any($lines);

    return ($where === '') ? '' : "((entity_type = 'contact') AND " . $where . ")";
}

/**
 * The condition on the rows of a table tied to the person's contacts, those
 * of their old numbers included. Pure.
 *
 * @param string $table
 * @param int[]  $contact_ids  pg_privacy_scope_plain_contacts()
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
 * The erasure's scope lists of these records: old_<table>_ids,
 * old_contact_ids for the numbers nobody else had, and held_contact_ids for
 * those of the person's contacts somebody else had before. Pure.
 *
 * @param array $found
 * @return array[]
 */
function pg_privacy_old_scope(array $found)
{
    $scope = array('old_contact_ids' => $found['old']['numbers'] ?? array(), 'held_contact_ids' => array_keys($found['old']['held'] ?? array()));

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
    return pg_privacy_contact_rows_where($table, pg_privacy_scope_plain_contacts($scope), array($table => (array) ($scope['old_' . $table . '_ids'] ?? array())));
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
    return _pg_privacy_export_ids(array_merge(pg_privacy_scope_plain_contacts($scope), (array) ($scope['old_contact_ids'] ?? array())));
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
