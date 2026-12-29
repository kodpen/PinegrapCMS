<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's own draft: a record it wrote in an earlier
 * run, that holds what that run stored and is not on the site yet. Opening
 * one is no reading from outside, so the run may publish it by itself where
 * the permission names that. Every other record of a form holds, or may hold,
 * a visitor's words (outside_words.php).
 *
 * It is proved from the journal's own entry: whose write it was, under which
 * revision of the permission, and what the record held right after it
 * (ws_keeper_written()). Asked as the record is opened and once more right
 * before the write (ws_keeper_held_more()).
 *
 * A caller loads this file itself, after bootstrap.php.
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
 * The mark of all a record holds, row by row: an answer read back is the first
 * row of its field, and the site may show another.
 *
 * @param int $id forms.id
 * @return array rows => mark
 */
function ws_keeper_own_rows($id)
{
    return array('rows' => ws_keeper_value_mark(array(
        db_item("SELECT page_id, address_name, order_id, contact_id FROM forms WHERE id = '" . (int) $id . "'"),
        (array) db_items("SELECT form_field_id, data, file_id, name, type FROM form_data WHERE form_id = '" . (int) $id . "' ORDER BY id"),
    )));
}

/**
 * Whose write made a record: the mark a run of the keeper's left with the
 * journal's entry, null for a record of anybody else or one a person applied.
 * It says nothing of what became of the record since. Pure.
 *
 * @param array[] $entries ws_keeper_own_entries()
 * @return array|null run, job, duty (d_<key>), rev, wrote
 */
function ws_keeper_own_mark($entries)
{
    $entry = (count((array) $entries) === 1) ? $entries[0] : null;
    $mark = ($entry && ((string) $entry['status'] === 'applied') && pg_user_id_is_keeper($entry['requested_by']))
        ? ((array) json_decode((string) $entry['snapshot'], true))['keeper'] ?? null : null;

    return (is_array($mark) && ((string) ($mark['duty'] ?? '') !== '')) ? $mark : null;
}

/**
 * The journal's entries that made a record of a form.
 *
 * @param int $id forms.id
 * @return array[] status, requested_by, decided_at, snapshot
 */
function ws_keeper_own_entries($id)
{
    return ((int) $id > 0) ? (array) db_items("SELECT status, requested_by, decided_at, snapshot FROM ws_ai_changes
        WHERE record_type = 'record_new' AND action = 'create' AND record_id = '" . (int) $id . "'") : array();
}

/**
 * Is a record the keeper's own draft, as its run left it? Pure.
 *
 * @param array $facts record (complete, submitted_timestamp, last_modified_timestamp, last_modified_user_id),
 *                     entries (the journal's rows that made it: status, requested_by, decided_at, snapshot),
 *                     later (other journal rows and comments of it), marks (what it holds now),
 *                     job (the writing job: id, trial, outside), keeper (created_at, rev), duty (who asks, d_<key>),
 *                     web (its run may have known words from outside)
 * @return bool
 */
function ws_keeper_own_draft_holds($facts)
{
    $record = $facts['record'];
    $mark = ws_keeper_own_mark($facts['entries']);

    // Whose: written by a run of this duty, of this keeper, under the permission that stands.
    if (!is_array($record) || !$mark || ((string) $mark['duty'] !== (string) $facts['duty'])
        || ((int) ($mark['rev'] ?? 0) !== (int) $facts['keeper']['rev']) || ((int) $facts['keeper']['rev'] <= 0) || ((int) $facts['entries'][0]['decided_at'] < (int) $facts['keeper']['created_at'])) {
        return false;
    }

    // From what: a run that knew no words from outside, its row still there to say so.
    if (!is_array($facts['job']) || ((int) $facts['job']['id'] !== (int) ($mark['job'] ?? 0)) || !empty($facts['job']['trial']) || (!empty($facts['job']['outside']) && empty($facts['web']))) {
        return false;
    }

    // Untouched: never on the site, saved by nobody since, and it holds what was stored.
    if (((int) $record['complete'] !== 0) || ((int) $record['last_modified_timestamp'] !== (int) $record['submitted_timestamp'])
        || !pg_user_id_is_keeper($record['last_modified_user_id']) || ((int) $facts['later'] > 0)) {
        return false;
    }

    $wrote = (array) ($mark['wrote'] ?? array());

    if (!isset($wrote['answers'], $wrote['form'], $wrote['rows'])) {
        return false;
    }

    foreach ($wrote as $name => $value) {
        if (($facts['marks'][$name] ?? null) !== $value) {
            return false;
        }
    }

    return true;
}

/**
 * ws_keeper_own_draft_holds() for a record of a form, everything read anew.
 *
 * @param int    $id   forms.id
 * @param string $duty the duty that asks, a job's node_id (d_<key>)
 * @param bool   $web  one a run wrote that knew words from outside counts too
 * @return bool
 */
function ws_keeper_own_draft($id, $duty, $web = false)
{
    $id = (int) $id;
    $keeper = ws_site_keeper();

    if (($id <= 0) || !$keeper) {
        return false;
    }

    $entries = ws_keeper_own_entries($id);
    $mark = ws_keeper_own_mark($entries);

    // A person's or a visitor's record, by far the most, ends here.
    if (!$mark) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $job = ws_assist_job((int) ($mark['job'] ?? 0));

    return ws_keeper_own_draft_holds(array(
        'record'  => db_item("SELECT complete, submitted_timestamp, last_modified_timestamp, last_modified_user_id FROM forms WHERE id = '" . $id . "'"),
        'entries' => $entries,
        'later'   => (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE record_type = 'form' AND record_id = '" . $id . "' AND status IN ('applied', 'undone')")
            + (int) db_value("SELECT COUNT(*) FROM comments WHERE item_id = '" . $id . "' AND item_type = 'submitted_form'"),
        'marks'   => (array) ws_keeper_record_marks('record_new', $id, ws_change_types()) + ws_keeper_own_rows($id),
        'job'     => $job ? array('id' => $job['id'], 'trial' => $job['trial'], 'outside' => ws_outside_words_read($job)) : null,
        'keeper'  => array('created_at' => $keeper['created_at'], 'rev' => ws_keeper_permission($keeper)['rev']),
        'duty'    => (string) $duty,
        'web'     => $web,
    ));
}

/**
 * Is a record a draft an earlier run of a duty wrote after reading the web,
 * as that run left it? A duty that may publish after the web may publish it
 * (ws_keeper_after_web_own()); opening it is a reading from outside all the
 * same, so the run does no more by itself than that right's list.
 *
 * @param array|null $duty ws_keeper_duty(), read now
 * @param array      $job  ws_assist_jobs row of the run that asks
 * @param int        $id   forms.id
 * @return bool
 */
function ws_keeper_own_web_draft($duty, $job, $id)
{
    return is_array($duty) && (($duty['after_web'] ?? false) === true) && ws_keeper_own_draft($id, (string) $job['node_id'], true);
}

/**
 * Is a tool call the opening of the keeper's own draft? The job keeps its
 * number then, in place of the mark that it knows words from outside.
 *
 * @param array  $job  ws_assist_jobs row
 * @param string $name
 * @param array  $args
 * @return bool
 */
function ws_keeper_own_opened($job, $name, $args)
{
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;

    if (((string) $name !== 'read_record') || !is_scalar($args['type'] ?? null) || (strtolower(trim((string) $args['type'])) !== 'form') || !ws_keeper_job_is($job)) {
        return false;
    }

    $web = !ws_keeper_own_draft($id, (string) $job['node_id']);

    if ($web && !ws_keeper_own_web_draft(ws_keeper_job_duty($job), $job, $id)) {
        return false;
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($id, $web) {
        // Written from the web: the run knows words from outside from here on.
        $kept = $web ? 'own_web' : 'keeper_own';
        $config = ($web ? array('outside_words' => 1) : array()) + $config;
        $config[$kept] = array_values(array_unique(array_merge((array) ($config[$kept] ?? array()), array($id))));

        return $config;
    });

    return true;
}

/**
 * Why a change of a draft the run opened as its own is left to a person: only
 * its publication alone goes on, of a draft that still is as it was stored,
 * and the mend of what that publication put on the site broken. '' for every
 * other change.
 *
 * @param array $job    ws_assist_jobs row, read now
 * @param array $change ws_ai_changes row
 * @return string '' | own
 */
function ws_keeper_own_held($job, $change)
{
    $id = (int) $change['record_id'];
    $config = json_decode((string) $job['config'], true) ?: array();
    $own = (array) ($config['keeper_own'] ?? array());

    if (((string) $change['record_type'] !== 'form') || !in_array($id, array_map('intval', $own), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

    if (ws_keeper_look_mend_is(ws_keeper_look_mending($config), $change)) {
        return '';
    }

    // A person's switch for words from outside lets the duty change any record.
    if (empty(ws_assist_job_settings($job)['outside_texts']) && (((string) $change['action'] !== 'update') || (ws_assist_change_fields($change) !== array('complete')) || !ws_keeper_own_draft($id, (string) $job['node_id']))) {
        return 'own';
    }

    return '';
}
