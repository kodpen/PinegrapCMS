<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The finding model of the Security Scan (2026.11.0, 11.0.277): what a
 * finding is (a rule's kind, a place, a severity and a reason), its
 * fingerprint, its states and the moves between them, and how a scan's
 * sighting is merged into the stored row. Everything but the readiness
 * probe is pure: the scan, the screen and the writes come later and only
 * call these.
 *
 * The scan only reads: a finding is never acted on by itself. Quarantine,
 * Restore and Ignore are a person's clicks; a scan may only open a finding,
 * update it, or mark it gone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Severity: higher is worse, so idx_state (state, severity) lists the worst
// open findings first.
define('PG_SECURITY_SEVERITY_LOW', 1);
define('PG_SECURITY_SEVERITY_MEDIUM', 2);
define('PG_SECURITY_SEVERITY_HIGH', 3);
define('PG_SECURITY_SEVERITY_CRITICAL', 4);

// State.
define('PG_SECURITY_STATE_OPEN', 0);
define('PG_SECURITY_STATE_QUARANTINED', 1);
define('PG_SECURITY_STATE_IGNORED', 2);
define('PG_SECURITY_STATE_GONE', 3);

// A gone finding is removed this long after it was last seen.
define('PG_SECURITY_GONE_KEEP', 90 * 86400);

/**
 * Does the database carry the findings table (2026.11.0, 11.0.277)?
 *
 * @return bool
 */
function pg_security_finding_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('security_finding', 'fingerprint');
    }

    return $ready;
}

/**
 * The severities by their key, worst last.
 *
 * @return array<string, int>
 */
function pg_security_severities()
{
    return array(
        'low' => PG_SECURITY_SEVERITY_LOW,
        'medium' => PG_SECURITY_SEVERITY_MEDIUM,
        'high' => PG_SECURITY_SEVERITY_HIGH,
        'critical' => PG_SECURITY_SEVERITY_CRITICAL,
    );
}

/**
 * The key of a severity ('low' ... 'critical'), '' for an unknown value.
 *
 * @param mixed $severity
 * @return string
 */
function pg_security_severity_key($severity)
{
    $key = array_search((int) $severity, pg_security_severities(), true);

    return ($key === false) ? '' : $key;
}

/**
 * The states by their key.
 *
 * @return array<string, int>
 */
function pg_security_states()
{
    return array(
        'open' => PG_SECURITY_STATE_OPEN,
        'quarantined' => PG_SECURITY_STATE_QUARANTINED,
        'ignored' => PG_SECURITY_STATE_IGNORED,
        'gone' => PG_SECURITY_STATE_GONE,
    );
}

/**
 * The key of a state ('open' ... 'gone'), '' for an unknown value.
 *
 * @param mixed $state
 * @return string
 */
function pg_security_state_key($state)
{
    $key = array_search((int) $state, pg_security_states(), true);

    return ($key === false) ? '' : $key;
}

/**
 * Is this a rule's kind: lower-case ASCII letters, digits and underscores,
 * starting with a letter, at most 40 characters (the column)?
 *
 * @param mixed $kind
 * @return bool
 */
function pg_security_kind_valid($kind)
{
    return is_string($kind) && (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $kind) === 1);
}

/**
 * The kinds a scan records as information, never as a problem: a new
 * application key is expected work of the team. Their findings are left out
 * of every list, count, warning and mail of findings (rows already stored
 * included); the Maintenance scan says them in one info line instead.
 *
 * @return string[]
 */
function pg_security_info_kinds()
{
    return array('api_key_new');
}

/**
 * Is a finding of this kind a problem (listed, counted, told)?
 *
 * @param mixed $kind
 * @return bool
 */
function pg_security_kind_is_problem($kind)
{
    return !in_array((string) $kind, pg_security_info_kinds(), true);
}

/**
 * The SQL condition that keeps only problem kinds, for a query on
 * security_finding.
 *
 * @return string
 */
function pg_security_problem_kinds_sql()
{
    return "(kind NOT IN ('" . implode("', '", pg_security_info_kinds()) . "'))";
}

/**
 * The place of a file: relative to the software folder, forward slashes, no
 * leading "./" or "/", no empty or "." segments. '' when nothing is left,
 * when a ".." segment is in it or when it is longer than the column's 500
 * characters (a truncated path would name another file).
 *
 * @param mixed $path
 * @return string
 */
function pg_security_place_path($path)
{
    if (!is_string($path) || ($path === '') || (strpos($path, "\0") !== false)) {
        return '';
    }

    $parts = array();

    foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
        if (($part === '') || ($part === '.')) {
            continue;
        }

        if ($part === '..') {
            return '';
        }

        $parts[] = $part;
    }

    $place = implode('/', $parts);

    if (($place === '') || (mb_strlen($place, 'UTF-8') > 500)) {
        return '';
    }

    return $place;
}

/**
 * The place of a stored record or an account: "<type>:<id>", for example
 * "page:12" or "user:3". A finding about an account keeps the user id only.
 * '' for a type that is not lower-case ASCII or an id below 1.
 *
 * @param mixed $type
 * @param mixed $id
 * @return string
 */
function pg_security_place_record($type, $id)
{
    if (!is_string($type) || (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $type) !== 1)) {
        return '';
    }

    if (!is_numeric($id) || ((int) $id < 1) || ((string) (int) $id !== (string) $id)) {
        return '';
    }

    return $type . ':' . (int) $id;
}

/**
 * Does a place lie in a part a run could not read: under a folder place the
 * walk could not list ('' is the whole software folder), or a record of a
 * type the content pass could not read? Its findings were not looked at, so
 * the run must not mark them gone.
 *
 * @param string $place
 * @param string[] $unread Folder places and record types
 * @return bool
 */
function pg_security_place_unread($place, array $unread)
{
    $place = (string) $place;

    foreach ($unread as $part) {
        $part = (string) $part;

        if (($part === '') || (strpos($place, $part . '/') === 0) || (strpos($place, $part . ':') === 0)) {
            return true;
        }
    }

    return false;
}

/**
 * The fingerprint of a finding: sha1 of its kind and place, so the same rule
 * at the same place is one row however often it is found.
 *
 * @param string $kind
 * @param string $place
 * @return string 40 hex characters
 */
function pg_security_fingerprint($kind, $place)
{
    return sha1((string) $kind . "\n" . (string) $place);
}

/**
 * A scan's sighting as the columns it brings, or null when it is not a
 * finding (unknown kind, empty place, unknown severity). The detail is the
 * reason in words, cut to what a TEXT column holds.
 *
 * @param mixed $kind
 * @param mixed $place A place from pg_security_place_path() or pg_security_place_record()
 * @param mixed $severity
 * @param mixed $detail
 * @return array|null
 */
function pg_security_sighting($kind, $place, $severity, $detail = '')
{
    if (!pg_security_kind_valid($kind) || !is_string($place) || ($place === '') || (mb_strlen($place, 'UTF-8') > 500)) {
        return null;
    }

    if (pg_security_severity_key($severity) === '') {
        return null;
    }

    $detail = is_string($detail) ? $detail : '';

    if (strlen($detail) > 65535) {
        $detail = mb_strcut($detail, 0, 65535, 'UTF-8');
    }

    return array(
        'kind' => $kind,
        'place' => $place,
        'fingerprint' => pg_security_fingerprint($kind, $place),
        'severity' => (int) $severity,
        'detail' => $detail,
    );
}

/**
 * A file finding's detail with the file's content digest after its words
 * ("<words> sha1:<40 hex>"), so a later change of the file is told apart.
 * The detail is returned as it is without a digest.
 *
 * @param string $detail
 * @param string $digest
 * @return string
 */
function pg_security_detail_with_digest($detail, $digest)
{
    $detail = (string) $detail;

    if (preg_match('/^[0-9a-f]{40}$/', (string) $digest) !== 1) {
        return $detail;
    }

    return ltrim($detail . ' sha1:' . $digest);
}

/**
 * A detail's words and its file digest ('' when it carries none).
 *
 * @param string $detail
 * @return array words, digest
 */
function pg_security_detail_parts($detail)
{
    $detail = (string) $detail;

    if (preg_match('/^(.*?) ?sha1:([0-9a-f]{40})$/s', $detail, $match) === 1) {
        return array($match[1], $match[2]);
    }

    return array($detail, '');
}

/**
 * Did what a finding names change between the stored detail and a new
 * sighting's: other words (hosts, a shell mark, a mode, a version), or
 * another file digest. A stored detail without a digest (kept before the
 * digest was) is compared by its words only.
 *
 * @param string $stored
 * @param string $seen
 * @return bool
 */
function pg_security_detail_changed($stored, $seen)
{
    $stored = pg_security_detail_parts($stored);
    $seen = pg_security_detail_parts($seen);

    if ($stored[0] !== $seen[0]) {
        return true;
    }

    return ($stored[1] !== '') && ($seen[1] !== '') && ($stored[1] !== $seen[1]);
}

/**
 * The row to write for a sighting: a new open finding when nothing is stored
 * under its fingerprint, otherwise the stored row seen again. A gone finding
 * found again opens again, and so does a quarantined one found back at its
 * place (the file came back); an ignored one stays ignored while what was
 * found is the same, and opens again when it changed (another host in the
 * record, other content in the file). A person's note, acted_by and acted_at
 * are kept.
 *
 * @param array|null $stored The stored row, or null
 * @param array $sighting From pg_security_sighting()
 * @param int $now
 * @return array
 */
function pg_security_finding_merge($stored, array $sighting, $now)
{
    $now = (int) $now;

    if (!is_array($stored)) {
        return array_merge($sighting, array(
            'state' => PG_SECURITY_STATE_OPEN,
            'note' => '',
            'acted_by' => 0,
            'first_seen' => $now,
            'last_seen' => $now,
            'acted_at' => 0,
        ));
    }

    $row = array_merge($stored, $sighting);
    $row['last_seen'] = $now;
    $state = isset($stored['state']) ? (int) $stored['state'] : PG_SECURITY_STATE_OPEN;
    $changed = pg_security_detail_changed(isset($stored['detail']) ? $stored['detail'] : '', $sighting['detail']);
    $row['state'] = (($state === PG_SECURITY_STATE_IGNORED) && !$changed) ? PG_SECURITY_STATE_IGNORED : PG_SECURITY_STATE_OPEN;

    return $row;
}

/**
 * The state of a stored finding a full scan did not see. Open and ignored
 * become gone; a quarantined one stays quarantined (its file was moved away
 * by the quarantine, not fixed); a gone one stays gone.
 *
 * @param mixed $state
 * @return int
 */
function pg_security_state_unseen($state)
{
    $state = (int) $state;

    if ($state === PG_SECURITY_STATE_QUARANTINED) {
        return PG_SECURITY_STATE_QUARANTINED;
    }

    return PG_SECURITY_STATE_GONE;
}

/**
 * The state a person's action leads to from this state, or null when the
 * action is not allowed there. Quarantine, Ignore and Turn it off from open
 * (Turn it off removes the cause, so the finding is gone); Restore from
 * quarantined; Reopen from ignored.
 *
 * @param mixed $state
 * @param string $action quarantine, restore, ignore, reopen, turn_off
 * @return int|null
 */
function pg_security_state_after($state, $action)
{
    $moves = array(
        PG_SECURITY_STATE_OPEN => array('quarantine' => PG_SECURITY_STATE_QUARANTINED, 'ignore' => PG_SECURITY_STATE_IGNORED, 'turn_off' => PG_SECURITY_STATE_GONE),
        PG_SECURITY_STATE_QUARANTINED => array('restore' => PG_SECURITY_STATE_OPEN),
        PG_SECURITY_STATE_IGNORED => array('reopen' => PG_SECURITY_STATE_OPEN),
    );
    $state = (int) $state;

    return isset($moves[$state][$action]) ? $moves[$state][$action] : null;
}

/**
 * The note given with Ignore, as the column keeps it: one line, no control
 * characters, at most 255 characters.
 *
 * @param mixed $note
 * @return string
 */
function pg_security_note_clean($note)
{
    if (!is_string($note)) {
        return '';
    }

    $note = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $note);

    if (!is_string($note)) {
        return '';
    }

    return mb_substr(trim(preg_replace('/ {2,}/', ' ', $note)), 0, 255, 'UTF-8');
}

/**
 * Is this stored finding due for removal: gone and last seen 90 days ago or
 * more?
 *
 * @param array $row
 * @param int $now
 * @return bool
 */
function pg_security_finding_expired(array $row, $now)
{
    if (!isset($row['state']) || ((int) $row['state'] !== PG_SECURITY_STATE_GONE)) {
        return false;
    }

    $last_seen = isset($row['last_seen']) ? (int) $row['last_seen'] : 0;

    return ((int) $now - $last_seen) >= PG_SECURITY_GONE_KEEP;
}
