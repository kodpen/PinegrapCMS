<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the looks of the general job (job.php): whether a pass has
 * anything due.
 *
 * A pass itself reaches nearly every file of the module, so job.php loads
 * these looks with the part "job" (parts.php) on every tick, and the module
 * (bootstrap.php) only where one says yes. Each asks what its pass asks first
 * and may say yes too often, never too seldom: the pass decides again. The
 * looks of the scheduled actions and the link previews stand beside their
 * passes, whose files the part loads anyway.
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
            WHERE kind = 'app' AND status = 'active' AND wake_next_at > 0 AND wake_next_at <= '" . time() . "' LIMIT 1");
}

/**
 * Does a message wait at an agent's hourly brake (ws_agent_waiting_run())?
 *
 * @return bool
 */
function ws_agent_waiting_due()
{
    return ws_agents_ready() && pg_schema_has('ws_ai_requests', 'agent')
        && (bool) db_value("SELECT id FROM ws_ai_requests
            WHERE (agent LIKE 'await:%' OR agent LIKE 'mwait:%') AND status = 'queued' LIMIT 1");
}

/**
 * Are there still notes or table rows whose tags were not written
 * (ws_ref_sources_backfill_run())?
 *
 * @return bool
 */
function ws_ref_sources_backfill_due()
{
    return !ws_ref_backfill_cursor(pg_config_text('ws_refs_backfill'))['done']
        && pg_schema_has('config_text') && ws_ref_sources_ready();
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
        && (bool) db_value("SELECT i.id
            FROM ws_mail_items AS i
            LEFT JOIN mail_outbox AS o ON o.id = i.outbox_id
            WHERE
                i.created_at > '" . ((int) $now - WS_MAIL_SEND_ORPHAN_DAYS * 86400) . "'
                AND i.direction = 'out'
                AND i.send_state = 'queued'
                AND i.outbox_id > 0
                AND o.id IS NULL
            LIMIT 1");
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
            WHERE send_state = '" . WS_MAIL_LATER_STATE . "' AND send_at <= '" . (int) $now . "' LIMIT 1");
}
