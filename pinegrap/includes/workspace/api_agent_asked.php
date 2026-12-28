<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an application agent that works only on what it is asked: the
 * mark on its application, and what a general call with its key then reaches.
 * An agent that works on a request reaches what the request may reach, as
 * Claude does (api_claude.php): a call names the request it works on, or
 * carries its job's token. An application that is no agent is not touched.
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
 * Whether an agent works only on what it is asked. On for an agent added
 * from now on (ws_agents_settings_write()), off for one with no row.
 *
 * @param int $agent_id
 * @return bool
 */
function ws_agent_asked_only($agent_id)
{
    return ((int) $agent_id > 0) && ((string) pg_config_text('ws_agent_asked_only_' . (int) $agent_id) === '1');
}

/**
 * Why the mark of this agent may not be turned off, '' when it may. The one
 * place an agent that always has to keep it is refused.
 *
 * @param array $agent ws_agent_shape()
 * @return string
 */
function ws_agent_asked_only_kept($agent)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    $keeper = ws_site_keeper();

    return ($keeper && $keeper['living'] && ($keeper['assistant'] === 'agent:' . (int) $agent['id']))
        ? lang('This agent is the Site keeper, which works only on what it is asked. Choose another assistant for the Site keeper first.') : '';
}

/**
 * Turns the mark on or off; turning it off is a Site Log line. The caller
 * has checked that the person may edit agents.
 *
 * @param array $agent ws_agent_shape()
 * @param bool  $on
 * @return string why not, '' when it is done
 */
function ws_agent_asked_only_set($agent, $on)
{
    if ((bool) $on === ws_agent_asked_only($agent['id'])) {
        return '';
    }

    $kept = $on ? '' : ws_agent_asked_only_kept($agent);

    if ($kept !== '') {
        return $kept;
    }

    if (!pg_config_text_save('ws_agent_asked_only_' . (int) $agent['id'], $on ? '1' : '')) {
        return lang('The setting could not be saved. Please try again.');
    }

    // Read again in this request, as saved.
    $texts = &pg_config_texts_kept();
    $texts['ws_agent_asked_only_' . (int) $agent['id']] = $on ? '1' : '';

    if (!$on) {
        log_activity(lang(array('string' => '"Works only on what it is asked" was turned off for the agent @{var:1}', 'vars' => $agent['handle'])), $_SESSION['sessionusername'] ?? '');
    }

    return '';
}

/**
 * The marked agent whose application's own key makes this call, null for
 * every other caller. A paused agent's key is held as well: pausing it must
 * not open what the mark closes.
 *
 * @return array|null ws_agents row
 */
function ws_api_asked_agent()
{
    static $agents = array();

    $app_id = ws_api_app_id();

    if (($app_id <= 0) || !function_exists('ws_agents_ready') || !ws_agents_ready() || (function_exists('api_current_device') && (api_current_device() !== null))) {
        return null;
    }

    if (!array_key_exists($app_id, $agents)) {
        $row = db_item("SELECT * FROM ws_agents WHERE kind = 'app' AND app_id = '" . $app_id . "' ORDER BY status = 'active' DESC, id LIMIT 1");
        $agents[$app_id] = (is_array($row) && ws_agent_asked_only($row['id'])) ? $row : null;
    }

    return $agents[$app_id];
}

/**
 * The one sentence for a call of a marked agent that names no request, or
 * one it does not work on: it names the switch.
 *
 * @return string
 */
function ws_api_asked_text()
{
    return lang('This application\'s agent works only on what it is asked (the switch "Works only on what it is asked" on its AI agent tab): send the number of the open request it works on as request, or its job\'s token.');
}

/**
 * What a marked agent's call may not do at all: reach a record of the site
 * for no request, or write one itself. A record is changed by a proposal,
 * which a person applies.
 *
 * @param array $route
 * @param bool  $named the call names a request or carries a job's token
 */
function ws_api_asked_records_stop($route, $named)
{
    if (((string) $route['scope'] === '') || ($route['path'] === '/meta') || (strpos((string) $route['path'], '/workspace/') === 0)) {
        return;
    }

    if ($route['method'] !== 'GET') {
        api_fail(403, 'proposal_only', lang('This application\'s agent works only on what it is asked (the switch on its AI agent tab), so it changes a record of the site only by proposing it: POST /workspace/channels/{id}/changes.'));
    }

    if (!$named) {
        api_fail(403, 'request_needed', ws_api_asked_text());
    }
}

/**
 * A live page of a marked agent is made for a request and names the message
 * it answers, as Claude's does; a scheduled run has no message to name.
 *
 * @param int $parent_id
 */
function ws_api_asked_page_stop($parent_id)
{
    $agent = ws_api_asked_agent();

    if (!$agent) {
        return;
    }

    $named = ws_api_claude_request_named();

    if ($named <= 0) {
        api_fail(403, 'request_needed', ws_api_asked_text());
    }

    if (((int) $parent_id <= 0) && ((int) db_value("SELECT message_id FROM ws_ai_requests WHERE id = '" . $named . "'" . ws_ai_agent_where('agent:' . (int) $agent['id'])) > 0)) {
        api_fail_validation(lang('Name the message the page answers: the one that asked for it.'), 'parent_id');
    }
}

/**
 * Is this a channel, no discussion, that the agent is allowed in?
 *
 * @param int        $agent_id
 * @param array|null $channel ws_channels row
 * @return bool
 */
function ws_api_asked_channel_open($agent_id, $channel)
{
    $row = (is_array($channel) && !ws_channel_is_thread($channel)) ? ws_channel_agent_row((int) $channel['id'], (int) $agent_id) : null;

    return $row && ((int) $row['allowed'] === 1);
}

/**
 * May whoever set a wake read the channel its run works in, now? A wake the
 * agent set itself, or one from before it was kept, has nobody to ask.
 *
 * @param int        $person_id ws_api_asked_asker()
 * @param array|null $channel   ws_channels row
 * @return bool
 */
function ws_api_asked_setter_reads($person_id, $channel)
{
    if ((int) $person_id <= 0) {
        return true;
    }

    $person = ws_ai_viewer((int) $person_id);

    return $person && ws_can_read_channel($person, $channel);
}

/**
 * @return string why a run was stopped
 */
function ws_api_asked_setter_text()
{
    return lang('Whoever set this wake does not read this channel, so the run stops here. A member of the channel sets a wake there with /wake.');
}

/**
 * Stops a marked agent's scheduled run in a channel its setter does not read
 * any more: asked at each call of the run, its brief, claim and answer too.
 * The request is closed with the reason, which its line then says.
 *
 * @param array $agent ws_agents row
 * @param array $row   ws_ai_requests
 */
function ws_api_asked_setter_stop($agent, $row)
{
    if (((int) $row['channel_id'] <= 0) || !ws_agent_asked_only($agent['id']) || (ws_agent_wake_of($row) === null)
        || ws_api_asked_setter_reads(ws_api_asked_asker($row), ws_channel((int) $row['channel_id']))) {
        return;
    }

    if (!api_dry_run_requested()) {
        ws_agent_request_cancel((int) $row['id'], ws_api_asked_setter_text());
    }

    api_fail(403, 'wake_setter', ws_api_asked_setter_text());
}

/**
 * What the Agents card says when a schedule is saved by somebody who does
 * not read each private channel of a marked agent, '' for nothing. The
 * channels are not named: they are private to them.
 *
 * @param array $viewer
 * @param int   $agent_id
 * @return string
 */
function ws_agent_asked_wake_warning($viewer, $agent_id)
{
    if (!ws_agent_asked_only($agent_id)) {
        return '';
    }

    foreach ((array) db_items("SELECT c.* FROM " . ws_agent_wake_channels_from((int) $agent_id)) as $channel) {
        if (!ws_can_read_channel($viewer, $channel)) {
            return lang('You are not in one of this agent\'s private channels, so the wakes you set do not run there. A member of that channel sets one with /wake.');
        }
    }

    return '';
}

/**
 * The place of a scheduled run, which nobody asked in a channel: the first
 * private channel it names, one the agent is allowed in, is its channel
 * until the request is closed, kept as the request's own. From then on the
 * run is judged as a request asked there. Another private channel is
 * refused: a wake of its own serves that one.
 *
 * @param array $agent  ws_agents row
 * @param array $route
 * @param array $params the validated input
 * @param int   $named  the request the call names
 */
function ws_api_asked_run_place($agent, $route, $params, $named)
{
    $row = ((int) $named > 0) ? db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $named . "' AND status = 'running'" . ws_ai_agent_where('agent:' . (int) $agent['id'])) : null;

    if (!is_array($row) || (ws_agent_wake_of($row) === null)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_wider.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

    $target = (int) ws_api_claude_wider_target($route, $params);
    $channel = ($target > 0) ? ws_change_told_channel(ws_channel($target)) : null;

    if (!$channel || (($channel['kind'] ?? '') === 'public') || ((int) $channel['id'] === (int) $row['channel_id'])
        || !ws_api_asked_channel_open($agent['id'], $channel) || !ws_can_read_channel(ws_viewer((array) (api_current_app()['owner'] ?? array())), $channel)) {
        return;
    }

    // Refused without taking the place: another channel may still be named.
    if (((int) $row['channel_id'] === 0) && !ws_api_asked_setter_reads(ws_api_asked_asker($row), $channel)) {
        api_fail(403, 'wake_setter', ws_api_asked_setter_text());
    }

    if ((int) $row['channel_id'] === 0) {
        // A rehearsal is judged there and keeps nothing.
        if (api_dry_run_requested()) {
            ws_api_asked_run_rehearsed((int) $row['id'], (int) $channel['id']);

            return;
        }

        db("UPDATE ws_ai_requests SET channel_id = '" . (int) $channel['id'] . "' WHERE id = '" . (int) $row['id'] . "' AND channel_id = 0 AND status = 'running'");

        if ((int) db_value("SELECT channel_id FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'") === (int) $channel['id']) {
            return;
        }
    }

    api_fail(403, 'one_private_channel', lang('This run already works in another channel: one private channel a run. A wake of its own serves this one.'));
}

/**
 * The channel a rehearsed call of a scheduled run would take, for this call
 * alone.
 *
 * @param int      $request_id
 * @param int|null $channel_id sets it
 * @return int 0 for none
 */
function ws_api_asked_run_rehearsed($request_id, $channel_id = null)
{
    static $taken = array();

    if ($channel_id !== null) {
        $taken[(int) $request_id] = (int) $channel_id;
    }

    return $taken[(int) $request_id] ?? 0;
}

/**
 * The person whose rights a request of a marked agent has beside those of
 * the application's owner: who asked it, for a wake who set it; 0 for a
 * wake the agent set itself, which goes by the owner's reach alone.
 *
 * @param array $row ws_ai_requests
 * @return int
 */
function ws_api_asked_asker($row)
{
    $wake = ws_agent_wake_of($row);

    return ($wake === null) ? (int) $row['requested_by'] : (int) $wake['by'];
}

/**
 * What a marked agent's brief says of its calls. Pure.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $wake    ws_agent_wake_of()
 * @param string     $channel the run's channel by name, '' for none
 * @return string[]
 */
function ws_agent_asked_brief_lines($row, $wake, $channel)
{
    $lines = array('You work only on what you are asked: send request=' . (int) $row['id'] . ' in the address of every call you make for this request, reads and writes, except those under /workspace/agent-*. Such a call reaches what this request may reach; without the number it reaches public channels alone.'
        . ' You change a record of the site only by proposing it.');

    if (($wake !== null) && ($channel !== '')) {
        $lines[] = 'This run works in #' . $channel . '; another private channel needs a wake of its own.';
    } elseif ($wake !== null) {
        $lines[] = 'The first private channel you name in a call becomes this run\'s channel until you close the request; another private channel needs a wake of its own.';
    }

    return $lines;
}
