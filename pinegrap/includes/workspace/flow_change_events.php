<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a flow itself tells the webhooks: that it was made,
 * published, paused, resumed or deleted (workspace.flow.changed, change
 * naming which). Each is announced by the function that made the move
 * (flows.php, flow_versions.php), after its write took the row, so the
 * screen, the API and Pinegrap AI announce through the same place. A
 * draft saved again is not a change of the flow here: its draft has no
 * event. The flows the site makes of old scheduled actions
 * (scheduled_convert.php) are not announced, nor a move of a flow another
 * request deleted meanwhile.
 *
 * The flow's name goes out only for a flow published at least once with a
 * public home channel, which every reader of that channel may see on the
 * Flows list; any other carries its ids and states alone, as a run of a
 * channel that is not public does (flow_run_events.php).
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
 * The moves workspace.flow.changed tells, as change says them. Pure.
 *
 * @return string[]
 */
function ws_flow_change_kinds()
{
    return array('made', 'published', 'paused', 'resumed', 'taken_over', 'deleted');
}

/**
 * The body of workspace.flow.changed (pure): the flow's id, its home
 * channel (what a subscription narrowed to a group of channels is matched
 * by), its name only with words, what changed, its status and live version
 * after the move, its owner and who moved it.
 *
 * @param array    $flow    ws_flows row, as the move left it
 * @param int|null $version the live version's number, null before the first publish
 * @param string   $change  one of ws_flow_change_kinds()
 * @param int      $by      who made the move
 * @param bool     $words   ws_flow_changed_words()
 * @return array
 */
function ws_flow_changed_body($flow, $version, $change, $by, $words)
{
    $channel_id = (int) ($flow['channel_id'] ?? 0);

    return array(
        'id'         => (int) $flow['id'],
        'channel_id' => ($channel_id > 0) ? $channel_id : null,
        'name'       => $words ? (string) $flow['name'] : null,
        'change'     => (string) $change,
        'status'     => (string) $flow['status'],
        'version'    => ((int) $version > 0) ? (int) $version : null,
        'owner_id'   => (int) $flow['owner_id'],
        'by'         => (int) $by,
    );
}

/**
 * Does the flow's name go out with its event? Only for a flow published
 * at least once whose home channel is public. Pure.
 *
 * @param array      $flow    ws_flows row
 * @param array|null $channel ws_channels row of its home channel
 * @return bool
 */
function ws_flow_changed_words($flow, $channel)
{
    return ((int) ($flow['version_id'] ?? 0) > 0) && is_array($channel) && ((string) ($channel['kind'] ?? '') === 'public');
}

/**
 * Is a move told, the flow's status read again after it? A flow another
 * request deleted between the move's write and its announcement (a publish
 * whose UPDATE found the row binned) tells only its deletion, which that
 * request announced already. Pure.
 *
 * @param string $change one of ws_flow_change_kinds()
 * @param string $status the flow's status read again
 * @return bool
 */
function ws_flow_change_told($change, $status)
{
    if (!in_array((string) $change, ws_flow_change_kinds(), true)) {
        return false;
    }

    return ((string) $status !== 'binned') || ((string) $change === 'deleted');
}

/**
 * Announces a move of a flow, the row read again as the move left it.
 * Called only after the write that made the move took the row.
 *
 * @param int    $flow_id
 * @param string $change one of ws_flow_change_kinds()
 * @param int    $by     who made the move
 * @return bool whether it was announced
 */
function ws_flow_announce_changed($flow_id, $change, $by)
{
    if (!function_exists('pg_announce') || !in_array((string) $change, ws_flow_change_kinds(), true)) {
        return false;
    }

    $flow = ws_flow((int) $flow_id);

    if (!$flow || !ws_flow_change_told($change, $flow['status'])) {
        return false;
    }

    $version = ws_flow_version((int) $flow['version_id']);
    $channel_id = (int) $flow['channel_id'];
    $words = ws_flow_changed_words($flow, ($channel_id > 0) ? ws_channel($channel_id) : null);

    pg_announce('workspace.flow.changed', ws_flow_changed_body($flow, is_array($version) ? (int) $version['n'] : null, $change, $by, $words));

    return true;
}
