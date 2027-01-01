<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a job given to one assistant from outside the channel: the
 * dashboard's Assistant card writes it with ws_send and names whom it is for
 * (job_for). The message goes only where that one can take it now: written
 * and not taken up, it would stand in the channel unanswered while the
 * person, on another screen, believes the work has begun. So what a message
 * written in the channel itself is told by a line under it is refused here
 * before anything is written, in the same words.
 *
 *   ws_job_refusal($viewer, $channel, $to)  why it cannot be given, '' when it can
 *   ws_job_body($to, $body)                 the message, its tag before the words
 *
 * $to is ai, claude, model:<id> or agent:<id>.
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
 * The registry agent a key names. Pure.
 *
 * @param mixed $to
 * @return array kind (app | model, '' for any other key), id
 */
function ws_job_agent_of($to)
{
    if (is_string($to) && preg_match('/^(agent|model):([1-9][0-9]{0,9})$/D', $to, $match)) {
        return array('kind' => ($match[1] === 'agent') ? 'app' : 'model', 'id' => (int) $match[2]);
    }

    return array('kind' => '', 'id' => 0);
}

/**
 * May this one be asked in the channel, its channel-agent row given: the
 * channel's own switches for Pinegrap AI and Claude, the row for a model
 * assistant and an agent.
 *
 * @param string     $to
 * @param array      $channel a public or a private one
 * @param array|null $row     its ws_channel_agents row there
 * @return bool
 */
function ws_job_channel_allowed($to, $channel, $row)
{
    if ($to === 'ai') {
        return ws_ai_channel_allowed($channel);
    }

    if ($to === 'claude') {
        return ws_claude_channel_allowed($channel);
    }

    if (ws_job_agent_of($to)['kind'] === 'model') {
        return ws_model_channel_verdict($channel, $row);
    }

    return is_array($row) && ((int) ($row['allowed'] ?? 0) === 1);
}

/**
 * The application whose tag asks this one, 0 when there is none now.
 *
 * @param string $to
 * @return int
 */
function ws_job_app($to)
{
    if ($to === 'ai') {
        return ws_ai_schema_ready() ? (int) ws_ai_config()['app_id'] : 0;
    }

    if ($to === 'claude') {
        return ws_claude_schema_ready() ? (int) ws_claude_config()['app_id'] : 0;
    }

    $agent = ws_agent(ws_job_agent_of($to)['id']);

    return $agent ? (int) $agent['app_id'] : 0;
}

/**
 * The job as a channel's message: the one's tag, then the words. Empty words
 * stay empty, so the send refuses them. The tag stands first, so words that
 * start with "/" run no command.
 *
 * @param string $to
 * @param string $body
 * @return string
 */
function ws_job_body($to, $body)
{
    $body = trim((string) $body);

    return ($body === '') ? '' : '<@app:' . ws_job_app($to) . '> ' . $body;
}

/**
 * Why this person may not give this one a job in this channel now: '' when
 * they may. Whether they may post there is ws_send's own check, made before.
 *
 * @param array $viewer
 * @param array $channel
 * @param mixed $to
 * @return string
 */
function ws_job_refusal($viewer, $channel, $to)
{
    if (!ws_user_may_use_assistants($viewer)) {
        return ws_assistants_off_note();
    }

    $named = ws_job_agent_of($to);

    if ((($to !== 'ai') && ($to !== 'claude') && ($named['id'] === 0))
        || !in_array((string) $channel['kind'], array('public', 'private'), true)) {
        return lang('This assistant is not available.');
    }

    if ($named['id'] > 0) {
        return ws_job_agent_refusal($channel, $to, $named);
    }

    $claude = ($to === 'claude');

    if ($claude ? !(ws_claude_schema_ready() && ws_claude_ready()) : !(ws_ai_schema_ready() && ws_ai_ready())) {
        return $claude ? lang('Claude is not connected yet.') : lang('Pinegrap AI cannot answer yet.');
    }

    if (!ws_job_channel_allowed($to, $channel, null)) {
        return $claude
            ? lang('Claude cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.')
            : lang('Pinegrap AI cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.');
    }

    $most = $claude ? WS_CLAUDE_PER_PERSON : WS_AI_PER_PERSON;
    $waiting = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running')" . ws_ai_agent_where($to));

    if ($waiting >= $most) {
        return $claude
            ? lang(array('string' => 'Claude already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => $most))
            : lang(array('string' => 'Pinegrap AI already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => $most));
    }

    return '';
}

/**
 * ws_job_refusal() for a model assistant or an application agent.
 *
 * @param array  $channel
 * @param string $to
 * @param array  $named ws_job_agent_of()
 * @return string
 */
function ws_job_agent_refusal($channel, $to, $named)
{
    $agent = ws_agent($named['id']);

    if (!$agent || ($agent['kind'] !== $named['kind'])) {
        return lang('This assistant is not available.');
    }

    if (($named['kind'] === 'model') ? !ws_talk_assistant_on($to) : (($agent['status'] !== 'active') || ($agent['app_id'] <= 0))) {
        return lang('This assistant is not switched on.');
    }

    if ($named['kind'] === 'model') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');
        $lack = ws_setup_sentence(ws_model_agent_row($named['id']));

        if ($lack !== '') {
            return $lack;
        }
    }

    if (!ws_job_channel_allowed($to, $channel, ws_channel_agent_row((int) $channel['id'], $named['id']))) {
        return lang(array('string' => '{var:1} cannot be asked in this channel. Somebody who manages the channel can allow it from the channel menu.', 'vars' => $agent['name']));
    }

    return '';
}
