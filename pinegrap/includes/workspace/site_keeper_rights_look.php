<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Look at the keeper's permission": every 90 days the people are
 * asked to look at what the Site keeper may do: what it holds, what it used
 * and what it never used. An unused right and a duty paused all that time are
 * offered for removal, which needs no new permission (ws_keeper_narrow()).
 * Nothing is taken away by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text: keeper, at (last told or looked at), days, told (the inbox lines that asked). */
define('WS_KEEPER_RIGHTS_LOOK_ROW', 'ws_site_keeper_rights_look');

/** Days between two looks: by default, least and most. */
define('WS_KEEPER_RIGHTS_LOOK_DAYS', 90);
define('WS_KEEPER_RIGHTS_LOOK_DAYS_MIN', 7);
define('WS_KEEPER_RIGHTS_LOOK_DAYS_MAX', 365);

/** Inbox lines that are remembered as asking for a look, the newest. */
define('WS_KEEPER_RIGHTS_LOOK_LINES', 200);

/**
 * When the look was last and how often it is. Pure.
 *
 * @param string $kept      the row
 * @param int    $keeper_id another keeper's look counts as none
 * @return array at, days
 */
function ws_keeper_rights_look_kept($kept, $keeper_id)
{
    $kept = json_decode((string) $kept, true);
    $kept = is_array($kept) ? $kept : array();
    $days = $kept['days'] ?? null;

    return array('at' => ((int) ($kept['keeper'] ?? 0) === (int) $keeper_id) ? max(0, (int) ($kept['at'] ?? 0)) : 0,
        'days' => is_numeric($days) ? max(WS_KEEPER_RIGHTS_LOOK_DAYS_MIN, min(WS_KEEPER_RIGHTS_LOOK_DAYS_MAX, (int) $days)) : WS_KEEPER_RIGHTS_LOOK_DAYS);
}

/**
 * What each duty used since a moment, from the site's own rows: the areas and
 * kinds of the records it opened and the changes it made or proposed.
 *
 * @param int $from
 * @return array duty key => areas, kinds, names (type.action and
 *               type.action.field), publish, each as a set
 */
function ws_keeper_rights_used($from)
{
    $out = array();
    $duty = function ($node) use (&$out) {
        $key = substr((string) $node, 2);
        $out += array($key => array('areas' => array(), 'kinds' => array(), 'names' => array(), 'publish' => false));

        return $key;
    };
    $jobs = "INNER JOIN ws_assist_jobs j ON j.id = %s WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 AND j.started_at >= '" . (int) $from . "'";

    foreach ((array) db_items("SELECT DISTINCT j.node_id, i.record_type FROM ws_assist_items i " . sprintf($jobs, 'i.job_id')) as $row) {
        $key = $duty($row['node_id']);
        $out[$key]['kinds'][(string) $row['record_type']] = true;
        $out[$key]['areas'][ws_assist_area_of((string) $row['record_type'], 'read')] = true;
    }

    foreach ((array) db_items("SELECT j.node_id, c.record_type, c.action, c.fields FROM ws_ai_changes c " . sprintf($jobs, 'c.assist_job_id')) as $row) {
        $key = $duty($row['node_id']);
        $name = $row['record_type'] . '.' . $row['action'];
        $out[$key]['areas'][ws_assist_area_of((string) $row['record_type'], (string) $row['action'])] = true;
        $out[$key]['names'][$name] = true;
        $out[$key]['publish'] = $out[$key]['publish'] || ws_assist_pn_publishes((string) $row['record_type']);

        foreach (ws_assist_change_fields($row) as $field) {
            $out[$key]['names'][$name . '.' . $field] = true;
        }
    }

    return $out;
}

/**
 * What no run used, in the shape ws_keeper_narrow() takes, so "Remove" hands
 * it over as it is. The outside addresses, servers and wakes are left out:
 * the site does not count their use by duty. Pure.
 *
 * @param array $plan   ws_keeper_plan()
 * @param array $used   ws_keeper_rights_used()
 * @param array $paused duties paused all this time: keys
 * @return array duties => key => true (the whole duty) or areas (key => off), tier3, reads, publish
 */
function ws_keeper_rights_unused($plan, $used, $paused = array())
{
    $out = array();

    foreach ($plan['duties'] as $duty) {
        if (!$duty['can']) {
            continue;
        }

        if (in_array((string) $duty['key'], array_map('strval', $paused), true)) {
            $out[$duty['key']] = true;
            continue;
        }

        $did = ($used[$duty['key']] ?? array()) + array('areas' => array(), 'kinds' => array(), 'names' => array(), 'publish' => false);
        $off = array('areas' => array_fill_keys(array_keys(array_diff_key($duty['areas'], $did['areas'])), 'off'),
            'tier3' => array_values(array_diff($duty['tier3'], array_keys($did['names']))),
            'reads' => array_values(array_diff($duty['reads'], array_keys($did['kinds']))),
            'publish' => $duty['publish'] && !$did['publish']);
        $off = array_filter($off);

        if ($off) {
            $out[$duty['key']] = $off;
        }
    }

    return $out ? array('duties' => $out) : array();
}

/**
 * The look for the screen: since when it counts, and what is offered for
 * removal.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @return array days, last (0 for never), since, due (bool), unused (ws_keeper_rights_unused())
 */
function ws_keeper_rights_look($keeper, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $kept = ws_keeper_rights_look_kept(ws_keeper_text_now(WS_KEEPER_RIGHTS_LOOK_ROW), $keeper['id']);
    $since = (int) $now - $kept['days'] * 86400;
    $plan = ws_keeper_permission($keeper)['allowed'];
    // A permission younger than the look is not old yet: nothing of it is
    // called unused.
    $old = $plan && ($keeper['allowed_at'] > 0) && ($keeper['allowed_at'] <= $since);
    $paused = array_keys(array_filter(ws_keeper_stops($keeper['id'])['stops']['paused'], function ($at) use ($since) {
        return $at <= $since;
    }));

    return array('days' => $kept['days'], 'last' => $kept['at'], 'since' => $since, 'due' => $old && ($kept['at'] <= $since),
        'unused' => $old ? ws_keeper_rights_unused($plan, ws_keeper_rights_used($since), $paused) : array());
}

/**
 * Tells once that it is time for the look (ws_scheduled_run()): a line in the
 * inbox of every administrator, as they alone change the permission. Told or
 * looked at, it is due again after its days.
 *
 * @param int $now
 * @return bool whether it was told now
 */
function ws_keeper_rights_look_tell($now)
{
    $keeper = ws_site_keeper();

    if (!$keeper || !ws_site_keeper_acts($keeper)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $kept = ws_keeper_rights_look_kept(ws_keeper_text_now(WS_KEEPER_RIGHTS_LOOK_ROW), $keeper['id']);

    // Asked at every tick: nothing is counted before it is due.
    if (max($keeper['allowed_at'], $kept['at']) > (int) $now - $kept['days'] * 86400) {
        return false;
    }

    $told = array();

    foreach (ws_site_keeper_administrators() as $user_id) {
        $told[] = (int) ws_flow_start_missed(array('owner_id' => $user_id), null, lang('It is time to look at the Site keeper\'s permission: what it may do and what it never used.'));
    }

    $told = array_values(array_filter($told));

    return $told && ws_keeper_rights_looked($keeper, $now, null, $told);
}

/**
 * Keeps that the permission was looked at.
 *
 * @param array    $keeper
 * @param int      $now
 * @param int|null $days another number of days, null to keep it
 * @param int[]    $told the inbox lines that asked for it, beside those of the looks before
 * @return bool
 */
function ws_keeper_rights_looked($keeper, $now, $days = null, $told = array())
{
    $row = ws_keeper_text_now(WS_KEEPER_RIGHTS_LOOK_ROW);
    $kept = ws_keeper_rights_look_kept($row, $keeper['id']);

    return pg_config_text_save(WS_KEEPER_RIGHTS_LOOK_ROW, (string) json_encode(array('keeper' => (int) $keeper['id'], 'at' => (int) $now, 'days' => ($days === null) ? $kept['days'] : (int) $days,
        'told' => array_slice(array_merge(ws_keeper_rights_look_told($row), (array) $told), -WS_KEEPER_RIGHTS_LOOK_LINES))));
}

/**
 * The inbox lines that asked for a look. Pure.
 *
 * @param string $kept the row
 * @return int[]
 */
function ws_keeper_rights_look_told($kept)
{
    $kept = json_decode((string) $kept, true);

    return is_array($kept['told'] ?? null) ? array_map('intval', array_values(array_filter($kept['told'], 'is_scalar'))) : array();
}

/**
 * Title, address and icon of the inbox line that asks for the look; null for
 * another line. Pure.
 *
 * @param string $kept     the row
 * @param int    $inbox_id
 * @param string $base     the panel's address
 * @return array|null title, url, icon
 */
function ws_keeper_rights_look_line($kept, $inbox_id, $base)
{
    return in_array((int) $inbox_id, ws_keeper_rights_look_told($kept), true)
        ? array('title' => lang('Look at the Site keeper\'s permission'), 'url' => $base . 'site_keeper.php#ws-keeper-kept', 'icon' => 'bi-shield-check') : null;
}
