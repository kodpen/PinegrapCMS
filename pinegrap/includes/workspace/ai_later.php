<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: small work for Pinegrap AI that nobody's screen waits for and
 * that has no queue of its own: the suggestion on a new e-mail conversation
 * (mail_triage.php) and the rule a job's dismissed proposals give
 * (assist_notes.php). Each runs once its request's answer has gone. In a web
 * request it needs one of the site's places (run_lock.php); with every place
 * taken it is kept here, a row of config_text for each, and the next round
 * of the mail job or the hourly job takes it up. The row is deleted by the
 * one request that carries the work out, so two rounds that meet never do it
 * twice. Loaded by its callers, never by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/run_lock.php');

/** How the rows' names begin; the kind and the id follow. */
define('WS_AI_LATER_ROW', 'ws_ai_later_');

/** The most one round takes up. */
define('WS_AI_LATER_PER_ROUND', 5);

/**
 * Carries one piece of work out in a place of its own, or keeps it for a
 * round when every place is taken.
 *
 * @param string   $kind mail | rule
 * @param int      $id   ws_mail_conversations or ws_assist_jobs
 * @param callable $work
 * @param bool     $kept it comes from a row, which this request must win first
 * @return bool whether the work was carried out
 */
function ws_ai_later_do($kind, $id, $work, $kept = false)
{
    $row = WS_AI_LATER_ROW . $kind . '_' . (int) $id;

    if (!ws_run_slot_take()) {
        if (!$kept) {
            db_q("INSERT IGNORE INTO config_text (name, value) VALUES (?, ?)", array($row, (string) time()));
        }

        return false;
    }

    try {
        if ($kept) {
            db_q("DELETE FROM config_text WHERE name = ?", array($row));

            if ((int) mysqli_affected_rows(db::$con) !== 1) {
                return false;
            }
        }

        $work();
    } finally {
        ws_run_slot_leave();
    }

    return true;
}

/**
 * The work a row's name stands for. Pure.
 *
 * @param string $name
 * @return array|null kind, id
 */
function ws_ai_later_of($name)
{
    return preg_match('/\A' . WS_AI_LATER_ROW . '(mail|rule)_([1-9][0-9]{0,9})\z/', (string) $name, $found)
        ? array('kind' => $found[1], 'id' => (int) $found[2])
        : null;
}

/**
 * A job's round: the oldest rows are taken up when its request ends, as the
 * work itself is. While the Workspace is off or Pinegrap AI on hold they stay.
 */
function ws_ai_later_round()
{
    if (!ws_enabled() || !ws_ai_schema_ready() || (ws_ai_config(true)['hold_until'] > time())) {
        return;
    }

    $names = (array) db_values("SELECT name FROM config_text WHERE name LIKE '" . e(escape_like(WS_AI_LATER_ROW)) . "%' ORDER BY value, name LIMIT " . WS_AI_LATER_PER_ROUND);
    $rows = array_filter(array_map('ws_ai_later_of', $names));

    if ($rows) {
        register_shutdown_function('ws_ai_later_flush', $rows);
    }
}

/**
 * At the end of the job's request.
 *
 * @param array[] $rows ws_ai_later_of()
 */
function ws_ai_later_flush($rows)
{
    pg_finish_request();
    pg_ignore_user_abort(true);

    foreach ($rows as $row) {
        pg_time_limit(ws_ai_call_timeout() + 30);

        ws_ai_later_do($row['kind'], $row['id'], function () use ($row) {
            pg_staff_lang(function () use ($row) {
                return ($row['kind'] === 'mail') ? ws_mail_triage_run($row['id']) : ws_assist_notes_ask($row['id']);
            });
        }, true);
    }
}
