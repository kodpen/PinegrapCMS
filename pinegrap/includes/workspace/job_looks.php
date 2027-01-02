<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the looks of the general job (job.php): whether a pass has
 * anything due.
 *
 * A pass itself reaches nearly every file of the module, so job.php loads
 * these looks with the part "job" (parts.php) on every tick, and the module
 * (bootstrap.php) only where one says yes. A look and its pass take their
 * condition from one function (…_where(), …_from()), so that none says
 * "nothing due" where its pass would find work. The looks of the scheduled
 * actions, the link previews and the tags' backfill stand beside their passes,
 * whose files the part loads anyway.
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
 * Is a scheduled wake due (ws_agent_wakes_run())?
 *
 * @return bool
 */
function ws_agent_wakes_due()
{
    return ws_agents_ready()
        && (bool) db_value("SELECT id FROM ws_agents
            WHERE " . ws_agent_wakes_due_where(time()) . " LIMIT 1");
}

/**
 * Does a message wait at an agent's hourly brake, or an answer for the agents
 * it names to be woken or for its job to go on (ws_agent_waiting_run())?
 *
 * @return bool
 */
function ws_agent_waiting_due()
{
    return ws_agents_ready() && pg_schema_has('ws_ai_requests', 'agent')
        && (db_value("SELECT id FROM ws_ai_requests
            WHERE " . ws_agent_waiting_where() . " LIMIT 1")
            || db_value("SELECT id FROM ws_ai_requests
                WHERE " . ws_answer_wakes_where(time()) . " LIMIT 1")
            || (pg_schema_has('ws_ai_requests', 'assist_job_id') && db_value("SELECT id FROM ws_ai_requests
                WHERE " . ws_assist_finishes_where(time()) . " LIMIT 1")));
}

/**
 * Does an outgoing mail wait on a queue row that is gone
 * (ws_mail_send_orphans_run())?
 *
 * @param int $now
 * @return bool
 */
function ws_mail_send_orphans_due($now)
{
    return ws_mail_send_ready() && function_exists('pg_mail_queue_ready') && pg_mail_queue_ready()
        && (bool) db_value("SELECT i.id " . ws_mail_send_orphans_from($now) . " LIMIT 1");
}

/**
 * Has the time of a mail written to be sent later come (ws_mail_later_run())?
 *
 * @param int $now
 * @return bool
 */
function ws_mail_later_due($now)
{
    return ws_mail_later_ready()
        && (bool) db_value("SELECT id FROM ws_mail_items
            WHERE " . ws_mail_later_due_where($now) . " LIMIT 1");
}

/**
 * The answered requests of jobs whose finish was cut (assist_finish.php):
 * the condition of the general job's look and pass. Pure.
 *
 * @param int $now
 * @return string SQL
 */
function ws_assist_finishes_where($now)
{
    return "status = 'answered' AND assist_job_id > 0 AND answered_at > '" . ((int) $now - 259200) . "' AND ai_state LIKE '%\"assist_finish\":%'";
}
