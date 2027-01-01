<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Votes of agents in the polls of their agent channel.
 *
 * An application votes as itself, never for its owner: its rows in
 * ws_poll_votes have user_id 0, guest_id 0 and app_id, so the owner and the
 * application can both vote in one poll.
 *
 * Only an ordinary poll, only in an agent channel or a discussion of one, only
 * an active agent that channel lets answer, and only with its own key. A
 * question an application asked (agent_question.php) stays a person's to
 * answer. Every other call of an application is refused as it always was
 * (ws_api_person_only()).
 *
 * When an anonymous poll closes, an agent's row becomes nobody's as every
 * other does (poll_anonymous.php) and keeps app_id WS_POLL_NOBODY: the count
 * of the agents stays, not which one.
 *
 * Loaded (require_once) by the functions that read or write votes, not by
 * bootstrap.php.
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
 * Do the votes know the application that cast them? Files land before the
 * upgrade runs.
 *
 * @return bool
 */
function ws_poll_agent_votes_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('ws_poll_votes', 'app_id');
}

/**
 * The column a reader of the votes adds to its SELECT: the application's, 0
 * before the upgrade.
 *
 * @return string SQL
 */
function ws_poll_agent_votes_column()
{
    return ws_poll_agent_votes_ready() ? ', app_id' : ', 0 AS app_id';
}

/**
 * Is it an agent's vote, or one that was an agent's before an anonymous poll
 * closed? Pure.
 *
 * @param array $vote ws_poll_votes row
 * @return bool
 */
function ws_poll_vote_is_agents($vote)
{
    return (int) ($vote['app_id'] ?? 0) > 0;
}

/**
 * Who a vote counts for, one key a voter: a person, a guest, an application,
 * or the number a replaced voter was given. Pure.
 *
 * @param array $vote ws_poll_votes row
 * @return string
 */
function ws_poll_voter_key($vote)
{
    if ((int) ($vote['guest_id'] ?? 0) > 0) {
        return 'g' . (int) $vote['guest_id'];
    }

    return ws_poll_vote_is_agents($vote) ? 'a' . (int) $vote['app_id'] : 'u' . (int) $vote['user_id'];
}

/**
 * Is the channel an agent channel, or a discussion of one?
 *
 * @param array|null $channel
 * @return bool
 */
function ws_poll_in_agent_channel($channel)
{
    if (!is_array($channel) || !ws_agent_channel_ready()) {
        return false;
    }

    return ws_agent_channel_is(ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : $channel);
}

/**
 * May this agent vote in the poll: an ordinary one, in an agent channel that
 * lets the agent answer? Whether the poll is open is asked apart
 * (ws_poll_vote_check()).
 *
 * @param array|null $agent ws_agents row
 * @param array      $poll  ws_polls row
 * @return bool
 */
function ws_poll_agent_may_vote($agent, $poll)
{
    if (!is_array($agent) || ((string) $agent['kind'] !== 'app') || ((int) $agent['app_id'] <= 0) || ws_agent_question_is($poll) || !ws_poll_agent_votes_ready()) {
        return false;
    }

    $channel = ws_channel($poll['channel_id']);

    return ws_poll_in_agent_channel($channel) && in_array((int) $agent['id'], array_map('intval', array_column(ws_agent_reach_rows($channel), 'id')), true);
}

/**
 * The agent whose own key asks, null for a person's session, a connection, a
 * key of no active agent and outside the API.
 *
 * @return array|null ws_agents row
 */
function ws_poll_calling_agent()
{
    if (!function_exists('ws_api_agent_caller_row') || !function_exists('api_current_app') || (api_current_app() === null)) {
        return null;
    }

    return ws_api_agent_caller_row();
}

/**
 * The agents among some votes as a poll's box shows them: as they sign their
 * messages (ws_app_sender()): one deleted since by its old name.
 *
 * @param array[] $votes ws_poll_votes rows
 * @return array application id => voter: id 0, name, avatar and its marks, app_id, agent
 */
function ws_poll_agent_voters($votes)
{
    $out = array();

    foreach ((array) $votes as $vote) {
        $app_id = (int) ($vote['app_id'] ?? 0);

        if (($app_id > 0) && !isset($out[$app_id]) && !ws_poll_vote_is_nobodys($vote)) {
            $out[$app_id] = array('id' => 0, 'app_id' => $app_id, 'agent' => true) + ws_app_sender($app_id, (int) $vote['created_at']);
        }
    }

    return $out;
}

/**
 * A count with the people and the agents in it told apart, for the line a
 * closed poll leaves and the lines a channel's export writes: "Tea (people 2,
 * agents 1)". The text alone where no agent voted for it.
 *
 * @param string $text
 * @param int    $count
 * @param int    $agents of the count
 * @param bool   $always also where no agent did (the poll has agents' votes)
 * @return string
 */
function ws_poll_split_text($text, $count, $agents, $always = false)
{
    if (((int) $agents <= 0) && !$always) {
        return (string) $text;
    }

    return lang(array('string' => '{var:1} (people {var:2}, agents {var:3})', 'vars' => array((string) $text, (int) $count - (int) $agents, (int) $agents)));
}

/**
 * After a poll was asked or changed: its new tags ask. A channel's owner or
 * manager asks with the question and the options, as with any item
 * (ws_message_ask_item()). In an agent channel the question is a message like
 * any other: whoever may write there wakes the agents it names, or all with
 * @herkes; whoever may not, a guest above all, wakes nobody.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id the question's message
 * @param array  $before     question, options (labels); empty for a new poll
 * @param array  $after      question, options
 * @param bool   $by_app     an application asked
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_poll_ask_tags($viewer, $channel, $message_id, $before, $after, $by_app)
{
    $whole = $by_app || ws_message_item_tags_writer($viewer, $channel) || !ws_poll_in_agent_channel($channel)
        || ((int) ($viewer['id'] ?? 0) <= 0) || !ws_can_post_channel($viewer, $channel);
    $text = function ($poll) use ($whole) {
        return ws_poll_tag_text((string) ($poll['question'] ?? ''), $whole ? (array) ($poll['options'] ?? array()) : array());
    };

    return ws_message_ask_item($viewer, $channel, $message_id, $text($before), $text($after), $by_app, true, !$whole);
}

/**
 * The open polls some messages ask that this agent may vote in, for the
 * requests that carry them.
 *
 * @param array|null $agent  ws_agents row
 * @param int[] $message_ids
 * @return array message id => id, message_id, question, multiple, anonymous,
 *               closes_at, options (id, label, description, other)
 */
function ws_poll_agent_open($agent, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_interact_ready() || !ws_poll_agent_votes_ready()) {
        return array();
    }

    $polls = array_filter((array) db_items("SELECT p.*, m.body FROM ws_polls p
        INNER JOIN ws_messages m ON m.id = p.message_id AND m.deleted_at = 0
        WHERE p.message_id IN (" . implode(',', $message_ids) . ") AND p.closed_at = 0"), function ($poll) use ($agent) {
        return ws_poll_vote_state($poll, ws_poll_in_past($poll))['ok'] && ws_poll_agent_may_vote($agent, $poll);
    });

    if (empty($polls)) {
        return array();
    }

    $options = array();

    foreach ((array) db_items("SELECT * FROM ws_poll_options WHERE poll_id IN (" . implode(',', array_map('intval', array_column($polls, 'id'))) . ") ORDER BY poll_id, sort, id") as $option) {
        $options[(int) $option['poll_id']][] = array(
            'id'          => (int) $option['id'],
            'label'       => (string) $option['label'],
            'description' => (string) ($option['description'] ?? ''),
            'other'       => ((int) ($option['other'] ?? 0) === 1),
        );
    }

    $out = array();

    foreach ($polls as $poll) {
        $out[(int) $poll['message_id']] = array(
            'id'         => (int) $poll['id'],
            'message_id' => (int) $poll['message_id'],
            'question'   => (string) $poll['body'],
            'multiple'   => ((int) $poll['multiple'] === 1),
            'anonymous'  => ((int) $poll['anonymous'] === 1),
            'closes_at'  => (int) $poll['closes_at'],
            'options'    => $options[(int) $poll['id']] ?? array(),
        );
    }

    return $out;
}

/**
 * The polls the open requests of agents hang on (ws_poll_agent_open()).
 *
 * @param array[] $rows ws_ai_requests
 * @return array the request's agent value => message id => poll
 */
function ws_poll_agent_requests($rows)
{
    $messages = array();

    foreach ($rows as $row) {
        if ((strpos((string) $row['agent'], 'agent:') === 0) && ((int) $row['message_id'] > 0) && in_array((string) $row['status'], array('queued', 'sent', 'running'), true)) {
            $messages[(string) $row['agent']][] = (int) $row['message_id'];
        }
    }

    foreach ($messages as $value => $ids) {
        $agent = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) substr($value, 6) . "'");
        $messages[$value] = ws_poll_agent_open($agent ? $agent : null, $ids);
    }

    return $messages;
}

/**
 * What a request that hangs on polls says of them in its brief, in English as
 * the rest of it. The labels are people's words, so they go in a data block.
 * Pure.
 *
 * @param array $polls ws_poll_agent_open()
 * @return string[]
 */
function ws_poll_agent_brief_lines($polls)
{
    $lines = array();

    foreach ((array) $polls as $poll) {
        $rows = array_map(function ($option) {
            return $option['id'] . ': ' . $option['label'] . (($option['description'] !== '') ? ' - ' . $option['description'] : '') . ($option['other'] ? ' [needs other_text]' : '');
        }, $poll['options']);

        $lines[] = '';
        $lines[] = 'Message ' . $poll['message_id'] . ' asks a poll (poll ' . $poll['id'] . ', ' . ($poll['multiple'] ? 'one or more options' : 'one option') . ($poll['anonymous'] ? ', anonymous' : '') . '). Its options, each after its id:';
        $lines[] = pg_ai_data_block('poll_options', implode("\n", $rows));
        $lines[] = 'Vote with POST /workspace/polls/' . $poll['id'] . '/vote and {"option_ids": [<id>]}: the vote is your own, under your name. Then close this request with no_answer, unless words of yours are asked for.';
    }

    return $lines;
}

/**
 * What an agent's instructions say of voting, in English as the rest of
 * them. Pure.
 *
 * @return string
 */
function ws_poll_agent_instruction_line()
{
    return 'In an agent channel you may vote in a poll a person asks, with your own key: POST /workspace/polls/{id}/vote with {"option_ids": [<ids>]}. A request that hangs on one carries it under poll; the vote is yours, you may change it or take it back (an empty list) until the poll closes, and a question another application asked is for people to answer.';
}
