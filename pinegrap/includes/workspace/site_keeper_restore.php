<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the way back of a large change of the Site keeper. Each change
 * it writes keeps what the record held (ws_ai_changes), and "Undo this run"
 * puts them back together. Past a set number of records in one run only a
 * change that has such a way back is written by the run; one without it goes
 * on only where the permission holds it by its name. A page's design is
 * never written by a run (assist_design.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text with the number of records, and its default. */
define('WS_KEEPER_RESTORE_ROW', 'ws_site_keeper_restore');
define('WS_KEEPER_RESTORE_RECORDS', 50);

/**
 * The records a run may change before its changes count as a large one. Pure.
 *
 * @param string $text the row of config_text
 * @return int
 */
function ws_keeper_restore_records($text)
{
    $kept = json_decode((string) $text, true);
    $records = is_array($kept) ? ($kept['records'] ?? null) : null;

    return is_int($records) ? max(1, min(1000, $records)) : WS_KEEPER_RESTORE_RECORDS;
}

/**
 * Has a change no way back, though its permission does not name it? Pure but
 * for the catalogue.
 *
 * @param array      $change ws_ai_changes row
 * @param array|null $types  ws_change_types()
 * @return bool
 */
function ws_keeper_no_way_back($change, $types = null)
{
    // A new record has its number only once it is written.
    $row = ((string) $change['action'] === 'create') ? array('record_id' => 1) + $change : $change;

    return (ws_agent_undo_reverse($row, $types) === null)
        && !ws_keeper_by_name((string) $change['record_type'], (string) $change['action'], ws_assist_change_fields($change), $types);
}

/**
 * Must a change wait because it makes a large one that could not be taken
 * back whole? The first change past the number is said in the job's log.
 *
 * @param array $job
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_restore_waits($job, $change)
{
    $most = ws_keeper_restore_records(pg_config_text(WS_KEEPER_RESTORE_ROW));
    // The records of the whole run, as a box tried again has a second job.
    $done = (int) db_value("SELECT COUNT(*) FROM (SELECT DISTINCT c.record_type, c.record_id FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.run_id = '" . (int) $job['run_id'] . "' AND c.status = 'applied' AND c.applied_by_kind = 'assist' AND NOT (c.record_type = '" . e((string) $change['record_type']) . "' AND c.record_id = '" . (int) $change['record_id'] . "')) done");

    if ($done < $most) {
        return false;
    }

    if (!in_array('restore', array_column(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")), 'kind'), true)) {
        ws_assist_log((int) $job['id'], 'restore', array('records' => $done));
    }

    return ws_keeper_no_way_back($change);
}
