<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the one channel the Site keeper reports to: whether it may be
 * chosen, asked at the set-up and again at every run, and what follows when
 * it may not be any more.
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
 * Why a channel cannot take the keeper's cards; '' when it can: a public or
 * private one that is there, is not archived and is open to no guest. The
 * administrator who chooses it also has to read it and write in it.
 *
 * @param array|null $viewer     who chooses it, null at a run
 * @param int        $channel_id
 * @return string
 */
function ws_site_keeper_channel_refusal($viewer, $channel_id)
{
    if ((int) $channel_id <= 0) {
        return lang('No channel is chosen for the Site keeper to report to.');
    }

    $channel = ws_channel((int) $channel_id);

    if (!is_array($channel) || !in_array((string) $channel['kind'], array('public', 'private'), true) || (is_array($viewer) && !ws_can_read_channel($viewer, $channel))) {
        return lang('The channel the Site keeper reports to is not there.');
    }

    if ((int) $channel['archived_at'] > 0) {
        return lang('The channel the Site keeper reports to is archived.');
    }

    // Asked anew each time: a share may have been opened since.
    if (ws_channel_share_guests((int) $channel['id'], true)) {
        return lang('The channel the Site keeper reports to is open to a guest. Choose one that only the team reads.');
    }

    return (is_array($viewer) && !ws_can_post_channel($viewer, $channel)) ? lang('You cannot write in that channel.') : '';
}

/**
 * Why the keeper's assistant cannot work in the channel, '' when it can: as
 * for every assistant box it has to be allowed there, or no duty starts.
 *
 * @param string $assistant ai | model:<id>
 * @param int    $channel_id
 * @return string
 */
function ws_site_keeper_channel_assistant_refusal($assistant, $channel_id)
{
    $channel = ws_channel((int) $channel_id);
    $model = ws_model_agent_id_of($assistant);
    $agent = ($model > 0) ? ws_model_agent_row($model) : null;

    if ((strpos((string) $assistant, 'agent:') === 0) && is_array($channel) && ws_assist_agents_channel_allowed((string) $assistant, $channel)) {
        return '';
    }

    if (($model > 0) ? ($agent && ws_model_channel_allowed($agent, $channel)) : (((string) $assistant === 'ai') && is_array($channel) && ws_ai_channel_allowed($channel))) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');

    return lang(array('string' => '{var:1} is not in the channel #{var:2} yet. Add it in the settings of that channel, or choose another channel.', 'vars' => array(ws_assistant_name($assistant), is_array($channel) ? (string) $channel['name'] : '')));
}

/**
 * The line beside a public channel at the set-up, '' for a private one. Pure
 * but for lang().
 *
 * @param array $channel
 * @return string
 */
function ws_site_keeper_channel_note($channel)
{
    return ((string) ($channel['kind'] ?? '') === 'public') ? lang('Everybody on the team will see in this channel that the Site keeper ran; the administrators read what it found.') : '';
}

/**
 * The channel was lost since: the duties are paused, and every administrator
 * hears why, at the first start that finds it so.
 *
 * @param array $flow the flow that was to start
 * @param int   $now
 * @return string the reason
 */
function ws_site_keeper_channel_lost($flow, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    $keeper = ws_site_keeper();
    $reason = ws_site_keeper_channel_refusal(null, (int) ($keeper['report']['channel_id'] ?? 0));

    ws_site_keeper_duties_sync($now);

    foreach (ws_site_keeper_administrators() as $user_id) {
        ws_flow_start_missed(array('owner_id' => $user_id) + $flow, null, lang(array('string' => 'The Site keeper\'s duties are paused: {var:1}', 'vars' => $reason)));
    }

    return $reason;
}
