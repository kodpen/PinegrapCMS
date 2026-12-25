<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether an address refused marketing before, asked by the imports before
 * they opt anybody in: a refusal outlives the contact it was given for. The
 * answers are read from the consent log (by the address's token), from the
 * audit trail for what staff or an application set, which the consent log
 * does not keep, and from the erasures of personal data.
 *
 * Loaded by the importers (require_once), not by functions.php.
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
 * Whether the answers recorded for an address end in a refusal. Pure.
 *
 * What a file said stands behind what the person or staff said: its yes never
 * lifts their no, and its no gives way to the clear yes of a later file once
 * the contact it was written for is gone. It is left out before the last
 * answer is looked for, so it hides no refusal given before it.
 *
 * @param array[] $answers  at, id, refused (bool), import (bool: said by a
 *                          file), gone (bool: that contact is deleted); in any
 *                          order, id only orders the consent log's own rows
 * @param bool    $file_yes the file says yes for this very row; false for the
 *                          switch of a file without the column
 * @return bool
 */
function pg_marketing_answers_refuse(array $answers, $file_yes)
{
    // In one second a yes from outside the log comes first and a no last.
    $rank = function ($answer) {
        return isset($answer['id']) ? 1 : ($answer['refused'] ? 2 : 0);
    };

    usort($answers, function ($a, $b) use ($rank) {
        return ((int) $a['at'] <=> (int) $b['at']) ?: (($rank($a) <=> $rank($b)) ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0)));
    });

    $by_person = false;
    $by_file = false;

    foreach ($answers as $answer) {
        if (empty($answer['import'])) {
            $by_person = !empty($answer['refused']);
            $by_file = false;
        } elseif (empty($answer['refused'])) {
            $by_file = false;
        } elseif (!$file_yes || empty($answer['gone'])) {
            $by_file = true;
        }
    }

    return $by_person || $by_file;
}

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
 * The last e-mail answer staff or an application set, by address. Read once a
 * request: the trail has no index on the address, a file has thousands.
 *
 * @return array address as pg_privacy_normalize_email() folds it =>
 *               array(at, refused)
 */
function pg_marketing_staff_answers()
{
    static $answers = null;

    if ($answers !== null) {
        return $answers;
    }

    $answers = array();

    if (!pg_audit_ready()) {
        return $answers;
    }

    // The person's own answers (source site) and the jobs' are in the log.
    $rows = db_items(
        "SELECT label, created_at, after_json
        FROM audit_log
        WHERE
            (entity_type = 'contact')
            AND (action = 'update')
            AND (source IN ('panel', 'api'))
            AND (label != '')
            AND ((after_json LIKE '%\"opt_in\":%') OR (after_json LIKE '%\"opt_in_unasked\":%'))
        ORDER BY id");

    foreach ((array) $rows as $row) {
        $address = pg_privacy_normalize_email((string) $row['label']);
        $answer = ($address === '') ? null : pg_marketing_audit_answer($row['after_json']);

        if ($answer !== null) {
            $answers[$address] = array('at' => (int) $row['created_at'], 'refused' => !$answer);
        }
    }

    return $answers;
}

/**
 * When each erased person was last erased, by person token. Read once a
 * request; the trail keeps one line an erasure.
 *
 * @return array token => time
 */
function pg_marketing_erased()
{
    static $erased = null;

    if ($erased !== null) {
        return $erased;
    }

    $erased = array();

    if (!pg_audit_ready()) {
        return $erased;
    }

    foreach ((array) db_items("SELECT created_at, after_json FROM audit_log WHERE (entity_type = 'person') AND (entity_id = '0') AND (action = 'erase') ORDER BY created_at") as $row) {
        foreach (pg_marketing_erased_tokens($row['after_json']) as $token) {
            $erased[$token] = (int) $row['created_at'];
        }
    }

    return $erased;
}

/**
 * Whether an import has to leave an address opted out for an answer given
 * before. The log is read by its index on the token.
 *
 * @param string $address
 * @param string $channel  email or sms
 * @param bool   $file_yes the file says yes for this very row; false for the
 *                         switch of a file without the column
 * @return bool
 */
function pg_marketing_refused_before($address, $channel, $file_yes)
{
    $address = pg_privacy_normalize_email((string) $address);

    if ($address === '') {
        return false;
    }

    $token = pg_privacy_person_token($address);
    $answers = array();

    if ($token !== '') {
        $erased = pg_marketing_erased();

        if (isset($erased[$token])) {
            $answers[] = array('at' => $erased[$token], 'refused' => true);
        }
    }

    if ($channel === 'email') {
        $staff = pg_marketing_staff_answers();

        if (isset($staff[$address])) {
            $answers[] = $staff[$address];
        }
    }

    if (($token !== '') && pg_consent_log_ready()) {
        $rows = db_items(
            "SELECT consent_log.id, consent_log.created_at, consent_log.status, consent_log.source, contacts.id AS held_by
            FROM consent_log
            LEFT JOIN contacts ON contacts.id = consent_log.contact_id
            WHERE
                (consent_log.person_token = '" . e($token) . "')
                AND (consent_log.channel = '" . e((string) $channel) . "')
                AND (consent_log.purpose = 'marketing')
                AND (consent_log.status IN ('granted', 'refused'))");

        foreach ((array) $rows as $row) {
            $answers[] = array(
                'at'      => (int) $row['created_at'],
                'id'      => (int) $row['id'],
                'refused' => ($row['status'] === 'refused'),
                'import'  => ($row['source'] === 'import'),
                'gone'    => ((int) $row['held_by'] === 0),
            );
        }
    }

    return pg_marketing_answers_refuse($answers, (bool) $file_yes);
}
