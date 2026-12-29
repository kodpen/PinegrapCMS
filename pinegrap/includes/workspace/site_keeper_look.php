<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the general job does for the Site keeper beside its
 * duties' wakes, which the scheduled actions' engine makes: its single
 * wakes, its summary at the report's hour and the mail of the trial week's
 * last day. A site with
 * no keeper at work pays one small read (pg_site_keeper_works()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text with the time of the last look, and how often one is made, in seconds. */
define('WS_SITE_KEEPER_LOOK_ROW', 'ws_site_keeper_look');
define('WS_SITE_KEEPER_LOOK', 600);

/**
 * One look, every ten minutes at most: the module is loaded only for it. Of
 * two jobs at the same moment one looks. Both mails keep for themselves when
 * they were sent, so a look that comes late misses none.
 *
 * @param int $now
 * @return bool whether it looked
 */
function ws_site_keeper_look($now)
{
    $last = pg_config_text(WS_SITE_KEEPER_LOOK_ROW);

    // A time ahead of the clock, which was set back since, holds nothing up.
    if (((int) $last <= (int) $now) && ((int) $last > (int) $now - WS_SITE_KEEPER_LOOK)) {
        return false;
    }

    if (!pg_config_text_claim(WS_SITE_KEEPER_LOOK_ROW, $last, (string) (int) $now)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_seen.php');

    // Where the site's own line keeps it shut, no mail speaks of what it does
    // or why it stands still.
    if (WS_SITE_KEEPER_OPEN) {
        $keeper = ws_site_keeper();
        ws_keeper_tools_look($keeper, $now);
        ws_keeper_seen_look($keeper, $now);
        $trial_until = ws_keeper_permission($keeper)['trial_until'];

        ws_keeper_trial_mail($keeper, PG_SITE_KEEPER_ID, $trial_until, $now);
        ws_keeper_summary_send($keeper, PG_SITE_KEEPER_ID, $trial_until, $now);

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_watch.php');
        ws_keeper_watch_mail($keeper, $now);
    }

    // Last, as it waits on the network.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_heartbeat.php');
    pg_keeper_beat($now);

    return true;
}

/**
 * Is there a wake to take or to close? One small read, for the general job.
 *
 * @param int $now
 * @return bool
 */
function ws_site_keeper_wakes_due($now)
{
    return pg_schema_has('ws_site_keeper_wakes') && (bool) db_value("SELECT id FROM ws_site_keeper_wakes
        WHERE (status = 'waiting' AND due_at <= '" . (int) $now . "') OR status = 'taken' LIMIT 1");
}

/**
 * Takes the single wakes that are due, on every tick: the module is loaded
 * only where one is.
 *
 * @param int $now
 */
function ws_site_keeper_single_look($now)
{
    if (ws_site_keeper_wakes_due($now)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
        ws_site_keeper_wakes_run(ws_site_keeper_viewer(), $now);
    }
}
