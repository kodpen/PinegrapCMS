<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Marketing answers read back from the audit trail: what staff or an
 * application set on a contact before the consent log kept it, and the
 * erasures of personal data. Only the upgrade step that writes them into the
 * consent log once calls this (2026.11.0,
 * upgrade_2026_11_0_consent_from_trail()); what is written since goes there
 * at once (includes/fn/consent_staff.php). The functions read the lines as
 * that version stored them, so they stay as they are.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');

/**
 * The person tokens an erasure's audit line names, less those of an address
 * that stayed with somebody else's records (pg_privacy_erase_audit_entry()).
 * Pure.
 *
 * @param mixed $after_json
 * @return string[]
 */
function pg_marketing_erased_tokens($after_json)
{
    $entry = json_decode((string) $after_json, true);

    if (!is_array($entry)) {
        return array();
    }

    $tokens = array_merge(array($entry['person'] ?? ''), (array) ($entry['others'] ?? array()));

    return array_values(array_filter(array_diff(array_map('strval', $tokens), array_map('strval', (array) ($entry['marks'] ?? array()))), 'pg_privacy_is_person_token'));
}

/**
 * The e-mail answer a contact's audit line holds: true for a yes, false for a
 * no (also one given to a contact nobody had asked), null for none. Pure.
 *
 * @param mixed $after_json
 * @return bool|null
 */
function pg_marketing_audit_answer($after_json)
{
    $after = json_decode((string) $after_json, true);

    if (!is_array($after) || ((string) ($after['opt_in_unasked'] ?? '0') === '1')) {
        return null;
    }

    if (isset($after['opt_in'])) {
        return (string) $after['opt_in'] === '1';
    }

    return isset($after['opt_in_unasked']) ? false : null;
}

/**
 * The consent events of one audit line, with the line's own time. Pure but
 * for the key of the token.
 *
 * @param array $line  audit_log row: created_at, source, action, entity_type,
 *                     entity_id, label, after_json
 * @return array[]  for pg_consent_log_row()
 */
function pg_consent_trail_events(array $line)
{
    if (($line['entity_type'] === 'person') && ($line['action'] === 'erase')) {
        return pg_consent_erasure_events(pg_marketing_erased_tokens($line['after_json']), array(), (int) $line['created_at']);
    }

    // The label is the contact's address, or a name where it had none.
    $email = trim((string) $line['label']);
    $token = (strpos($email, '@') !== false) ? pg_privacy_person_token($email) : '';
    $answer = pg_marketing_audit_answer($line['after_json']);

    if (($line['entity_type'] !== 'contact') || ($line['action'] !== 'update') || !in_array($line['source'], array('panel', 'api'), true) || ($token === '') || ($answer === null)) {
        return array();
    }

    return array(array(
        'channel'      => 'email',
        'purpose'      => 'marketing',
        'status'       => $answer ? 'granted' : 'refused',
        'source'       => (string) $line['source'],
        'person_token' => $token,
        'contact_id'   => (int) $line['entity_id'],
        'created_at'   => (int) $line['created_at'],
        'ip'           => '',
        'user_agent'   => '',
    ));
}

/**
 * Which events the log still lacks: those that differ from the answer that
 * stood for the token and channel at their time. A file's answer is not
 * taken for one, and an answer the log got in the same moment, from the code
 * that writes both, is the same one. Pure.
 *
 * @param array[] $events  in the order of the trail
 * @param array[] $held    consent_log rows of their tokens, id included
 * @return array[]
 */
function pg_consent_trail_missing(array $events, array $held)
{
    $rows = array();
    $missing = array();

    foreach ($held as $row) {
        if (($row['purpose'] === 'marketing') && ($row['source'] !== 'import') && in_array($row['status'], array('granted', 'refused'), true)) {
            $rows[$row['person_token'] . ':' . $row['channel']][] = array((int) $row['created_at'], (int) $row['id'], $row['status'], $row['source']);
        }
    }

    foreach ($events as $n => $event) {
        $key = $event['person_token'] . ':' . $event['channel'];
        $at = (int) $event['created_at'];
        $last = null;
        $there = false;

        foreach ($rows[$key] ?? array() as $row) {
            if (($row[0] <= $at) && (($last === null) || (array($row[0], $row[1]) > array($last[0], $last[1])))) {
                $last = $row;
            }

            $there = $there || (($row[2] === $event['status']) && ($row[3] === $event['source']) && (abs($row[0] - $at) <= 5));
        }

        if ($there || (($last !== null) && ($last[2] === $event['status']) && ($event['source'] !== 'erasure'))) {
            continue;
        }

        $missing[] = $event;
        // Newer than any row the log has now, as the ids will be.
        $rows[$key][] = array($at, PHP_INT_MAX - count($events) + $n, $event['status'], $event['source']);
    }

    return $missing;
}

/**
 * Writes the answers of one range of audit lines into the consent log. It
 * announces nothing: they were given long ago.
 *
 * @param int $after  the last line read
 * @param int $to     the last line to read
 * @return int|false  rows written, false when a statement failed
 */
function pg_consent_trail_copy($after, $to)
{
    $lines = db_items(
        "SELECT created_at, source, action, entity_type, entity_id, label, after_json
        FROM audit_log
        WHERE
            (id > '" . (int) $after . "')
            AND (id <= '" . (int) $to . "')
            AND (
                ((entity_type = 'person') AND (entity_id = '0') AND (action = 'erase'))
                OR (
                    (entity_type = 'contact')
                    AND (action = 'update')
                    AND (source IN ('panel', 'api'))
                    AND (label != '')
                    AND ((after_json LIKE '%\"opt_in\":%') OR (after_json LIKE '%\"opt_in_unasked\":%'))))
        ORDER BY id");

    if (!is_array($lines)) {
        return false;
    }

    $events = $lines ? array_merge(...array_map('pg_consent_trail_events', $lines)) : array();

    if (!$events) {
        return 0;
    }

    $held = array();

    foreach (array_chunk(array_values(array_unique(array_column($events, 'person_token'))), 500) as $tokens) {
        $rows = db_items("SELECT id, created_at, person_token, channel, purpose, status, source FROM consent_log WHERE person_token IN ('" . implode("', '", $tokens) . "')");

        if (!is_array($rows)) {
            return false;
        }

        $held = array_merge($held, $rows);
    }

    $written = 0;

    foreach (array_chunk(array_filter(array_map('pg_consent_log_row', pg_consent_trail_missing($events, $held)), 'is_array'), 500) as $rows) {
        $places = '(' . implode(', ', array_fill(0, count($rows[0]), '?')) . ')';

        if (db_q("INSERT INTO consent_log (" . implode(', ', array_keys($rows[0])) . ") VALUES " . implode(', ', array_fill(0, count($rows), $places)), array_map('strval', array_merge(...array_map('array_values', $rows)))) === false) {
            return false;
        }

        $written += count($rows);
    }

    return $written;
}
