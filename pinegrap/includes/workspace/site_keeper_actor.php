<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who acts in the Site keeper's runs: the keeper itself, under a
 * number no account can have (PG_SITE_KEEPER_ID, includes/fn/auth.php). It
 * is no row of the user table: nothing signs in as it, and whoever looks for
 * it as a person finds nobody. The two functions that load who a run acts
 * for (ws_change_viewer_for_id(), ws_ai_viewer()) ask here for that number.
 *
 * It holds a manager's role, since the folders are asked by role; what it may
 * do is the stored permission's alone, which the gate of a job reads
 * (ws_assist_gate()). With no permission, paused or ended there is no actor.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

/**
 * Whether a record lets the keeper act: living, set up and allowed by a
 * person. Pure.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return bool
 */
function ws_site_keeper_acts($keeper)
{
    return is_array($keeper) && $keeper['living'] && ($keeper['state'] === 'set_up') && !empty($keeper['permission'])
        && ($keeper['allowed_by'] > 0) && ($keeper['allowed_at'] > 0);
}

/**
 * The keeper as a run's actor, as ws_viewer() gives a person; null while it
 * may not act. The record is read each time, so a pause ends the next step.
 *
 * @return array|null
 */
function ws_site_keeper_viewer()
{
    $keeper = ws_site_keeper();

    return ws_site_keeper_acts($keeper) ? ws_site_keeper_viewer_of($keeper) : null;
}

/**
 * The same of a keeper that may be paused, for the site's own hand in its
 * name: what a run published and stands broken is taken back all the same.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return array|null null where there is none
 */
function ws_site_keeper_viewer_of($keeper)
{
    if (!is_array($keeper) || empty($keeper['living'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_channel.php');
    $channel_id = (int) ($keeper['report']['channel_id'] ?? 0);

    // Neither the site's settings nor people nor designs' reviews are ever
    // in a permission.
    return array('users' => false, 'designs' => false, 'report_channel' => (ws_site_keeper_channel_refusal(null, $channel_id) === '') ? $channel_id : 0) + ws_viewer_rights(array(
        'id'       => PG_SITE_KEEPER_ID,
        'role'     => 2,
        'member'   => true,
        'assign'   => true,
        'board'    => true,
        'settings' => false,
        'replies'  => false,
    ), array());
}

/**
 * The keeper as the drawing and picture functions take the person they work
 * for (pg_load_user_row()): its number, role and name, with no address.
 *
 * @return array|null
 */
function ws_site_keeper_user_row()
{
    $viewer = ws_site_keeper_viewer();

    return $viewer ? array('id' => $viewer['id'], 'username' => lang('Site keeper'), 'email_address' => '', 'role' => $viewer['role'], 'timezone' => '') : null;
}

/**
 * Whether a tool of a keeper's run runs in this moment (ws_keeper_tool_run()).
 *
 * @param bool|null $set
 * @return bool
 */
function ws_site_keeper_reading($set = null)
{
    static $on = false;
    $on = ($set === null) ? $on : (bool) $set;

    return $on;
}

/**
 * Who asks, as the reading tools hand them to the Site API's own readers
 * (api_load_owner()): a person by their account, the keeper by what it holds
 * as a run's actor, and only while a tool of its run runs. An application, a
 * key or a device is never the keeper's: those ask api_load_owner(), which
 * finds no account.
 *
 * @param array $asker ws_viewer()
 * @return array|null
 */
function ws_ai_asker_owner($asker)
{
    if (!pg_user_id_is_keeper($asker['id'] ?? 0)) {
        return api_load_owner((int) $asker['id']);
    }

    $viewer = ws_site_keeper_reading() ? ws_site_keeper_viewer() : null;

    if (!$viewer) {
        return null;
    }

    $owner = array('id' => $viewer['id'], 'username' => lang('Site keeper'), 'role' => $viewer['role']);

    foreach (array('ecommerce', 'contacts', 'forms', 'calendars', 'emails', 'erp', 'erp_cash') as $right) {
        $owner['manage_' . $right] = !empty($viewer[$right]);
    }

    return $owner;
}

/**
 * Its brief where people are named (ws_people()): a name with nothing to
 * open behind it.
 *
 * @return array
 */
function ws_site_keeper_brief()
{
    $name = lang('Site keeper');

    return array(
        'id'          => PG_SITE_KEEPER_ID,
        'name'        => $name,
        'username'    => '',
        'role'        => 3,
        'title'       => '',
        'avatar'      => function_exists('pg_initials_avatar_url') ? pg_initials_avatar_url(mb_substr($name, 0, 1), 'user') : PATH . SOFTWARE_DIRECTORY . '/assets/images/person1.png',
        'avatar_kind' => 'user',
        'initials'    => mb_substr($name, 0, 1),
        'tone'        => 0,
        'presence'    => 'offline',
        'gone'        => true,
    );
}

/**
 * Who hears of the keeper's runs in the Workspace: the person who allowed
 * it while they are on the team, else the administrators.
 *
 * @return int[]
 */
function ws_site_keeper_told()
{
    $keeper = ws_site_keeper();
    $by = $keeper ? $keeper['allowed_by'] : 0;

    if (($by > 0) && ws_is_team_member($by) && !pg_user_id_is_disabled($by)) {
        return array($by);
    }

    return ws_site_keeper_administrators();
}

/**
 * The administrators whose accounts are open.
 *
 * @return int[]
 */
function ws_site_keeper_administrators()
{
    $people = array();

    foreach (ws_team_members() as $person) {
        if (((int) $person['role'] === 0) && !pg_user_id_is_disabled((int) $person['id'])) {
            $people[] = (int) $person['id'];
        }
    }

    return $people;
}
