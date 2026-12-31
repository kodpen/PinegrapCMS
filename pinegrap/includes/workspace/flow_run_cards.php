<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - flows started from a channel's composer (Add › Start a flow)
 * and the card a run started there leaves in the channel.
 *
 * The composer lists the flows the member may start in the channel: live,
 * started by hand, run or edit access, and an owner whose flows may run (on
 * the staff, or a role-3 member listing their own) who may write in the
 * channel (the run's tasks carry the owner's name). The
 * start itself is the flow canvas's own (ws_flow_run_start() with the
 * channel named, ws_flow_run_channel_check()), so the list and the start
 * cannot disagree for long.
 *
 * A run started there writes one system line into the channel. The line is
 * tied to its run by a ws_refs row (ref_type flow_run), which no record
 * list reads, so no column is needed; the screen draws the run's flag under
 * the line (window.PGWsFlow.runFlag()) and reads the run again while it is
 * open. A reader of the channel reads the run as every run is read: by its
 * channel (ws_flow_run_access()).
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
 * May this flow be started from the channel's composer? Live with a
 * published version, started by hand, run or edit access for the person,
 * and an owner whose flows the person may start who may write in the
 * channel (ws_flow_runnable_owner_ok()).
 *
 * @param array  $row      ws_flows row with access
 * @param string $start    ws_flow_start_kind() of its live version
 * @param bool   $owner_ok the person may start the owner's flows and the owner may write in the channel
 * @return bool
 */
function ws_flow_runnable_here($row, $start, $owner_ok)
{
    return ((string) ($row['status'] ?? '') === 'live')
        && ((int) ($row['version_id'] ?? 0) > 0)
        && in_array((string) ($row['access'] ?? ''), array('run', 'edit'), true)
        && ((string) $start === 'manual')
        && $owner_ok;
}

/**
 * May the person start a flow of this owner, by the owner's kind
 * (ws_flow_builder_kind()): any staff member's flow, and a role-3 member's
 * own flow by its owner alone (ws_flow_member_starter_refusal()). Pure.
 *
 * @param string $builder   staff | member | '' (off the team)
 * @param int    $owner_id
 * @param int    $viewer_id
 * @return bool
 */
function ws_flow_runnable_owner_ok($builder, $owner_id, $viewer_id)
{
    return ((string) $builder === 'staff') || (((string) $builder === 'member') && ((int) $owner_id === (int) $viewer_id));
}

/**
 * The flows the person may start in a channel, by name. None in a channel
 * a run cannot name (a direct message, a customer channel) or one they do
 * not read.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @return array[] ws_flows rows with access
 */
function ws_flows_runnable_in($viewer, $channel_id)
{
    $channel = ws_channel((int) $channel_id);

    if (!ws_flows_ready() || !ws_flow_run_channel_allowed($channel, is_array($channel) && ws_can_read_channel($viewer, $channel), true)) {
        return array();
    }

    $rows = ws_flows_list($viewer, 'all', array('status' => 'live'));

    if (empty($rows)) {
        return array();
    }

    $starts = ws_flows_start_kinds($rows);
    $owners = array();
    $out = array();

    foreach ($rows as $row) {
        $owner_id = (int) $row['owner_id'];

        // The owner's flows may run (staff, or a role-3 member building
        // their own), the person may start them (ws_flow_run_start_check()
        // asks the same) and the owner may write in the channel.
        if (!isset($owners[$owner_id])) {
            $owner = ws_change_viewer_for_id($owner_id);
            $owners[$owner_id] = is_array($owner) && ws_flow_builder($owner)
                && ws_flow_runnable_owner_ok(ws_flow_builder_kind($owner), $owner_id, $viewer['id'])
                && ws_can_post_channel($owner, $channel);
        }

        if (ws_flow_runnable_here($row, $starts[(int) $row['id']] ?? '', $owners[$owner_id])) {
            $out[] = $row;
        }
    }

    usort($out, function ($a, $b) {
        return pg_geo_label_compare($a['name'], $b['name']);
    });

    return $out;
}

/**
 * The flows the person may start in the channel, read once as it opens and
 * never on each "/": Add › Start a flow is offered only where there is one,
 * and the "/" list and /flow offer the same. The drawer's own list
 * (ws_flows_runnable_in()), for whoever the Workspace shows Flows to, in a
 * public or private channel.
 *
 * @param array      $viewer
 * @param array|null $channel ws_channel()
 * @return array[] id, name, version
 */
function ws_flows_here($viewer, $channel)
{
    if (!is_array($channel) || !in_array((string) ($channel['kind'] ?? ''), array('public', 'private'), true)
        || !function_exists('ws_flows_nav_visible') || !ws_flows_nav_visible($viewer)) {
        return array();
    }

    $rows = ws_flows_runnable_in($viewer, (int) $channel['id']);

    return empty($rows) ? array() : ws_flows_here_present($rows, ws_flow_version_numbers($rows));
}

/**
 * The composer's entry of each flow: its id, its name and the number of its
 * live version, which the start's question names.
 *
 * @param array[] $rows    ws_flows rows
 * @param array   $numbers version id => number (ws_flow_version_numbers())
 * @return array[]
 */
function ws_flows_here_present($rows, $numbers)
{
    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'id'      => (int) $row['id'],
            'name'    => (string) $row['name'],
            'version' => (int) ($numbers[(int) $row['version_id']] ?? 0),
        );
    }

    return $out;
}

/**
 * The contact a channel about a customer stands for: the contact itself, or
 * the contact kept for a company or an account (ws_channel_customer_present()
 * keeps it); 0 for a channel about nobody.
 *
 * @param array|null $channel ws_channels row
 * @return int
 */
function ws_flow_channel_contact_id($channel)
{
    if (!is_array($channel)) {
        return 0;
    }

    $channel = ws_channel_as_held($channel);

    if (((string) ($channel['customer_type'] ?? '') === 'contact') && ((int) ($channel['customer_id'] ?? 0) > 0)) {
        return (int) $channel['customer_id'];
    }

    return max(0, (int) ($channel['contact_id'] ?? 0));
}

/**
 * The customer a run started in a channel is about: the channel's contact
 * when the starter reads it (ws_flow_run_contact_check()), so the start has
 * the contact step a run the canvas starts for a picked customer has (one
 * open run per flow and customer); 0 otherwise, and the run is about nobody.
 *
 * @param array      $viewer  the starter
 * @param array|null $channel ws_channels row
 * @return int
 */
function ws_flow_run_channel_contact($viewer, $channel)
{
    $contact_id = ws_flow_channel_contact_id($channel);

    if ($contact_id <= 0) {
        return 0;
    }

    return ws_flow_run_contact_check($viewer, $contact_id)['ok'] ? $contact_id : 0;
}

/**
 * The line a run started from the composer writes into its channel, tied to
 * the run so the screen draws the run's card under it.
 *
 * @param array $viewer     the starter
 * @param array $flow       ws_flows row
 * @param int   $run_id
 * @param int   $channel_id
 * @return int the message id, 0 when it could not be written
 */
function ws_flow_run_card_post($viewer, $flow, $run_id, $channel_id)
{
    $message_id = ws_message_system((int) $channel_id, lang(array('string' => '{var:1} started the flow {var:2}.',
        'vars' => array(ws_person_name($viewer['id']), ws_flow_run_card_name($flow['name'])))));

    if ($message_id > 0) {
        ws_refs_store('message', $message_id, (int) $channel_id, array(array('type' => 'flow_run', 'id' => (int) $run_id)));
    }

    return $message_id;
}

/**
 * A flow's name as plain words in a system line: the characters that would
 * make a tag, a mark or a link of it are taken out.
 *
 * @param string $name
 * @return string
 */
function ws_flow_run_card_name($name)
{
    return trim(str_replace(array('<', '>', '*', '_', '`', '[', ']', '#', '~'), '', (string) $name));
}

/**
 * What the screen draws under a run's line: the run as the flow screens read
 * it (without its boxes), the flow's name, and whether the reader may open
 * the run on the canvas (any access to the flow; a reader who reaches the
 * run only by its channel sees the flag alone).
 *
 * @param array  $run         ws_api_flow_run_present() answer
 * @param string $flow_name
 * @param string $flow_access ws_flow_access() of the reader
 * @param string $box         the box the run failed at, '' for none: the
 *                            card opens the canvas on it
 * @return array run, flow_id, flow_name, can_open, box
 */
function ws_flow_run_card_payload($run, $flow_name, $flow_access, $box = '')
{
    unset($run['steps'], $run['graph']);

    return array(
        'run'       => $run,
        'flow_id'   => (int) $run['flow_id'],
        'flow_name' => (string) $flow_name,
        'can_open'  => ((string) $flow_access !== ''),
        'box'       => ((string) ($run['status'] ?? '') === 'failed') ? (string) $box : '',
    );
}

/**
 * The box each failed run of a page failed at first, as
 * ws_flow_run_failure() picks it.
 *
 * @param array[] $runs ws_flow_runs rows
 * @return array run id => node id
 */
function ws_flow_run_cards_failed_boxes($runs)
{
    $ids = array();

    foreach ((array) $runs as $run) {
        if ((string) ($run['status'] ?? '') === 'failed') {
            $ids[] = (int) $run['id'];
        }
    }

    if (empty($ids)) {
        return array();
    }

    $out = array();
    $rows = (array) db_items("SELECT run_id, node_id FROM ws_flow_run_steps
        WHERE run_id IN (" . implode(',', $ids) . ") AND status = 'failed' ORDER BY effect = '" . WS_FLOW_STOPPED . "' DESC, finished_at, id");

    foreach ($rows as $row) {
        if (!isset($out[(int) $row['run_id']])) {
            $out[(int) $row['run_id']] = (string) $row['node_id'];
        }
    }

    return $out;
}

/**
 * The run cards of a page of messages, as the reader reaches each run: a
 * run they may not read (or one deleted with its flow) has none, and its
 * line stays a plain line.
 *
 * @param array $viewer
 * @param int[] $ids message ids
 * @return array message id => ws_flow_run_card_payload()
 */
function ws_flow_run_cards_map($viewer, $ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));

    if (empty($ids) || !ws_flows_ready()) {
        return array();
    }

    $links = (array) db_items("SELECT source_id, ref_id FROM ws_refs
        WHERE source_type = 'message' AND ref_type = 'flow_run' AND source_id IN (" . implode(',', $ids) . ")");

    if (empty($links)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

    $runs = array();
    $by_message = array();

    foreach ($links as $link) {
        $run = ws_flow_run_for($viewer, (int) $link['ref_id']);

        if ($run) {
            $runs[(int) $run['id']] = $run;
            $by_message[(int) $link['source_id']] = (int) $run['id'];
        }
    }

    $results = ws_flow_runs_results($viewer, $runs);
    $numbers = ws_flow_version_numbers($runs);
    $failed = ws_flow_run_cards_failed_boxes($runs);
    $out = array();

    foreach ($by_message as $message_id => $run_id) {
        $run = $runs[$run_id];
        $present = ws_api_flow_run_present($viewer, $run, $numbers[(int) $run['version_id']] ?? 0, null, null, $results[$run_id] ?? '');
        $out[$message_id] = ws_flow_run_card_payload($present, (string) $run['flow']['name'], ws_flow_access($viewer, $run['flow']), $failed[$run_id] ?? '');
    }

    return $out;
}
