<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the agents of a channel in the channel settings
 * (assets/js/workspace_channel_agents.js): the panel actions that list a
 * channel's agents with the registered ones it can still take, add one,
 * change what wakes it there and take it out. The same rules as the
 * workspace.channels.agents.* routes (api_agents.php): whoever may post in a
 * channel changes its agents, in a private channel only a member; a new
 * agent in a private channel and the tier are the channel manager's.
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
 * The panel actions this file answers.
 *
 * @return string[]
 */
function ws_channel_agents_actions()
{
    return array('ws_channel_agents_list', 'ws_channel_agents_set', 'ws_channel_agents_add_many', 'ws_channel_agents_remove', 'ws_channel_agents_take_back', 'ws_agent_card', 'ws_channel_activity');
}

/**
 * A channel-agent row as the settings draw it: the agent's last seen
 * (ws_agent_seen_words()), its role, picture and state, and in a few words
 * what wakes it and what it may do by itself. Pure but for lang() and the
 * clock.
 *
 * @param array      $row    ws_channel_agent_shape()
 * @param int|null   $now
 * @param array|null $counts ws_agent_request_counts() of the channel's agents, for the card's state
 * @return array
 */
function ws_channel_agent_panel_row($row, $now = null, $counts = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $seen = ws_agent_seen_words($row['agent'], $now);
    $member = ws_channel_member_agent($row, $now, $counts);
    $active = ((string) $row['agent']['status'] === 'active');

    return array(
        'agent_id'    => (int) $row['agent']['id'],
        'kind'        => (string) $row['agent']['kind'],
        'handle'      => (string) $row['agent']['handle'],
        'name'        => (string) $row['agent']['name'],
        'role'        => $member['role'],
        'avatar'      => ws_channel_agent_avatar_url($row['agent']['avatar'] ?? ''),
        'face'        => $member['face'],
        'active'      => $active,
        'state'       => ws_channel_agent_panel_state($active, $member['seen_state'], $member['state'] ?? ''),
        'waiting'     => (int) ($member['waiting'] ?? 0),
        'wake_rule'   => (string) $row['wake_rule'],
        'wake_prefix' => (string) $row['wake_prefix'],
        'wake_words'  => $member['wake'],
        'tier'        => (int) $row['tier'],
        'tier_words'  => ws_channel_agent_tier_words($row['tier']),
        'loop_guard'  => (bool) $row['loop_guard'],
        'seen'        => $seen['label'],
        'not_seen'    => $seen['not_seen'],
        'state_words' => ws_channel_agent_state_words($row['agent'], $seen, $member['seen']),
    );
}

/**
 * The state the agents panel shows on a row: 'paused' for an agent not
 * active, first of all; then the agent card's working or waiting
 * (ws_agent_card_state()); else its last-seen state as the member list
 * reads it ('on', 'off', 'late', 'ready'), so an idle agent's pill still
 * says when it was seen. Pure.
 *
 * @param bool   $active
 * @param string $seen_state ws_channel_member_agent()'s seen_state
 * @param string $card_state ws_agent_card_state(), '' when not read
 * @return string
 */
function ws_channel_agent_panel_state($active, $seen_state, $card_state = '')
{
    if (!$active) {
        return 'paused';
    }

    if (in_array((string) $card_state, array('working', 'waiting'), true)) {
        return (string) $card_state;
    }

    $seen_state = (string) $seen_state;

    return in_array($seen_state, array('on', 'off', 'late', 'ready'), true) ? $seen_state : 'off';
}

/**
 * The words of the state's pill on a row, each saying what its time is: a
 * poll agent's "Seen 6 min ago" (ws_agent_seen_words()), "Never seen" for
 * one that never called; else the member list's words, a push agent's
 * "Last knock …" or a model agent's "Always ready". Pure but for lang().
 *
 * @param array  $agent  ws_agent_shape()
 * @param array  $seen   ws_agent_seen_words()
 * @param string $member ws_channel_member_agent()'s seen
 * @return string
 */
function ws_channel_agent_state_words($agent, $seen, $member)
{
    if (((string) ($agent['kind'] ?? '') === 'app') && ((string) ($agent['door_kind'] ?? '') === 'poll')) {
        return ((int) ($agent['seen_at'] ?? 0) <= 0) ? lang('Never seen') : (string) $seen['label'];
    }

    return (string) $member;
}

/**
 * What an agent may do by itself in a channel, in the few words of its row:
 * tier 1 asks before every change of a record, 2 makes the changes that
 * can be undone, 3 every change. A value out of range counts as 1, as
 * ws_agent_tier_allows() reads it. Pure but for lang().
 *
 * @param int $tier
 * @return string
 */
function ws_channel_agent_tier_words($tier)
{
    switch ((int) $tier) {
        case 2:
            return lang('makes changes that can be undone');
        case 3:
            return lang('makes every change by itself');
    }

    return lang('asks before any change');
}

/**
 * What wakes an agent in a channel, in the short words of its row and of
 * Channel info. Pure but for lang().
 *
 * @param string $rule   mention, all, prefix, replies
 * @param string $prefix the word of the prefix rule
 * @return string
 */
function ws_channel_agent_wake_words($rule, $prefix = '')
{
    switch ((string) $rule) {
        case 'all':
            return lang('wakes on every message');
        case 'prefix':
            return lang(array('string' => 'wakes on {var:1}', 'vars' => (string) $prefix));
        case 'replies':
            return lang('wakes on replies to it');
    }

    return lang('wakes when mentioned');
}

/**
 * What wakes an agent in a channel as a fact of its own, with no verb: the
 * "Wakes" line of an opened row in Channel info's agents block. Pure but
 * for lang().
 *
 * @param string $rule   mention, all, prefix, replies
 * @param string $prefix the word of the prefix rule
 * @return string
 */
function ws_channel_agent_wake_fact($rule, $prefix = '')
{
    switch ((string) $rule) {
        case 'all':
            return lang('On every message');
        case 'prefix':
            return lang(array('string' => 'On {var:1}', 'vars' => (string) $prefix));
        case 'replies':
            return lang('On replies to it');
    }

    return lang('When mentioned');
}

/**
 * An agent's own picture for the panel: a web address or a path of the
 * site, else '' and the screen draws the robot tile. Pure.
 *
 * @param string $avatar ws_agents.avatar
 * @return string
 */
function ws_channel_agent_avatar_url($avatar)
{
    $avatar = trim((string) $avatar);

    if (preg_match('~^(https://|/(?!/))[^\s"\'<>]+$~i', $avatar)) {
        return $avatar;
    }

    return '';
}

/**
 * The registered agents a channel does not have yet, for the Add list: only
 * what the list shows, never the door or the key. Claude is no channel agent
 * (ws_channel_agent_kind_problem()) and is not offered. Pure.
 *
 * @param array[] $agents ws_agent_shape() rows
 * @param int[]   $in     ids of the agents already in the channel
 * @return array[] agent_id, kind, handle, name, status, active
 */
function ws_channel_agents_addable($agents, $in)
{
    $in = array_map('intval', (array) $in);
    $out = array();

    foreach ((array) $agents as $agent) {
        if (in_array((int) $agent['id'], $in, true) || (ws_channel_agent_kind_problem($agent['kind']) !== '')) {
            continue;
        }

        $out[] = array(
            'agent_id' => (int) $agent['id'],
            'kind'     => (string) $agent['kind'],
            'handle'   => (string) $agent['handle'],
            'name'     => (string) $agent['name'],
            'status'   => (string) $agent['status'],
            'active'   => ((string) $agent['status'] === 'active'),
        );
    }

    return $out;
}

/**
 * Whether the viewer may add a new agent to the channel: they may post
 * there, and in a private channel or a discussion of one they manage it
 * (ws_channel_agent_enter_problem()). The panel and the API read it.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_channel_agents_can_add($viewer, $channel)
{
    return (ws_channel_agent_add_problem($viewer, $channel) === '') && (ws_channel_agent_enter_problem($viewer, $channel, null) === '');
}

/**
 * Whether the viewer may change the channel's agents: the registry is
 * there and ws_channel_agent_add_problem() lets them. The settings
 * section's can_edit, and the channel detail's agents_can_edit.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_channel_agents_can_edit($viewer, $channel)
{
    return ws_agents_ready() && (ws_channel_agent_add_problem($viewer, $channel) === '');
}

/**
 * What the settings section needs about one channel.
 *
 * @param array $viewer
 * @param array $channel
 * @return array
 */
function ws_channel_agents_panel_state($viewer, $channel)
{
    if (!ws_agents_ready()) {
        return array('ready' => false, 'agents' => array(), 'addable' => array(), 'from_channel' => array(), 'can_edit' => false, 'can_add' => false, 'can_tier' => false);
    }

    $rows = ws_channel_agents($channel['id']);
    $in = array();
    $agents = array();

    foreach ($rows as $row) {
        $in[] = (int) $row['agent']['id'];
        $agents[] = $row['agent'];
    }

    $now = time();
    // One grouped read of the requests for every agent of the channel, for
    // the card's working and waiting states.
    $counts = ws_agent_request_counts($agents, $now);
    $can_edit = ws_channel_agents_can_edit($viewer, $channel);
    $addable = ws_channel_agents_addable(ws_agents_list(), $in);

    // In a discussion the channel's agents not yet its own, offered as a
    // ticked list to add in one go (everyone_hint.php).
    $parent = ws_channel_is_thread($channel) && function_exists('ws_thread_parent_channel') ? ws_thread_parent_channel($channel) : null;
    $from_channel = ($parent && ((int) ($parent['archived_at'] ?? 0) === 0))
        ? ws_channel_agents_from_channel($addable, array_column(ws_agent_channel_rows((int) $parent['id']), 'id'))
        : array();

    // What its managers allowed each agent here for good.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
    $leaves = array();

    foreach (ws_standing_list(0, (int) $channel['id']) as $leave) {
        $leaves[$leave['assistant']][] = $leave;
    }

    return array(
        'ready'    => true,
        'agents'   => array_map(function ($row) use ($now, $counts, $leaves) {
            return ws_channel_agent_panel_row($row, $now, $counts) + array('leaves' => $leaves['agent:' . (int) $row['agent']['id']] ?? array());
        }, $rows),
        'addable'  => $addable,
        'from_channel' => $from_channel,
        'can_edit' => $can_edit,
        // A new agent: in a private channel, and in a discussion of one,
        // only from its manager (ws_channel_agent_enter_problem()), so
        // nobody else is offered the list.
        'can_add'  => $can_edit && ws_channel_agents_can_add($viewer, $channel),
        'can_tier' => ws_can_manage_channel($viewer, $channel),
    );
}

/**
 * Answers a ws_channel_agents_* action. Who may read the channel is checked
 * by ws_action_channel() (actions.php), who may change its agents here.
 *
 * @param string $action
 * @param array  $request channel_id; agent_id, wake_rule, wake_prefix, tier, loop_guard for a write
 * @return array
 */
function ws_channel_agents_action($action, $request)
{
    if (!ws_enabled()) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    $viewer = ws_viewer(validate_user());

    if (!$viewer['member']) {
        return ws_action_error(lang('Access denied.'));
    }

    session_write_close();

    $request = is_array($request) ? $request : array();
    $channel = ws_action_channel($viewer, $request);

    if (!is_array($channel)) {
        return ws_action_error($channel);
    }

    if ($action === 'ws_channel_agents_list') {
        return ws_action_ok(ws_channel_agents_panel_state($viewer, $channel));
    }

    // The agent card on an agent's name or picture: every reader of the
    // channel (agent_card.php).
    if ($action === 'ws_agent_card') {
        $card = ws_agents_ready() ? ws_agent_card($viewer, $channel, (int) ($request['agent_id'] ?? 0), time()) : null;

        return is_array($card) ? ws_action_ok(array('card' => $card)) : ws_action_error(lang('That agent could not be found.'));
    }

    // The Activity tab of Channel info: every reader of the channel
    // (channel_activity.php).
    if ($action === 'ws_channel_activity') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity.php');

        return ws_action_ok(array('activity' => ws_channel_activity($viewer, $channel, time())));
    }

    if (!ws_agents_ready()) {
        return ws_action_error(lang('The database has to be updated first.'));
    }

    // What an agent was allowed here for good, taken back by whoever manages
    // the channel (standing_leave.php).
    if ($action === 'ws_channel_agents_take_back') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
        $id = (int) ($request['leave_id'] ?? 0);
        $here = in_array($id, array_column(ws_standing_list(0, (int) $channel['id']), 'id'), true);

        // One that is gone already is taken back.
        if ($here && !ws_standing_take_back($viewer, $id)) {
            return ws_action_error(lang('Access denied.'));
        }

        return ws_action_ok(ws_channel_agents_panel_state($viewer, $channel));
    }

    $problem = ws_channel_agent_add_problem($viewer, $channel);

    if ($problem !== '') {
        return ws_action_error(($problem === 'forbidden') ? lang('You cannot post in that channel.') : ws_channel_agent_error_text($problem));
    }

    // Several agents picked in a discussion's ticked list: each added as a
    // single add is, with that form's defaults; a refused one is named.
    if ($action === 'ws_channel_agents_add_many') {
        $done = ws_channel_agents_add_many((array) ($request['agent_ids'] ?? array()), function ($id) use ($viewer, $channel) {
            $agent = ws_agent($id);

            if (!$agent) {
                return array('name' => '#' . $id, 'error' => lang('That agent could not be found.'));
            }

            $result = ws_channel_agent_set_one($viewer, $channel, $agent, array());

            return array('name' => (string) ($agent['name'] ?: $agent['handle']), 'error' => $result['error']);
        });

        return ws_action_ok(ws_channel_agents_panel_state($viewer, $channel) + array('added' => $done['added'], 'refused' => $done['refused']));
    }

    $agent = ws_agent((int) ($request['agent_id'] ?? 0));

    if (!$agent) {
        return ws_action_error(lang('That agent could not be found.'));
    }

    if ($action === 'ws_channel_agents_remove') {
        ws_channel_agent_remove($viewer, $channel['id'], $agent['id']);

        return ws_action_ok(ws_channel_agents_panel_state($viewer, $channel));
    }

    $input = array();

    foreach (array('wake_rule', 'wake_prefix', 'tier', 'loop_guard') as $field) {
        if (array_key_exists($field, $request)) {
            $input[$field] = $request[$field];
        }
    }

    $result = ws_channel_agent_set_one($viewer, $channel, $agent, $input);

    if ($result['error'] !== '') {
        return ws_action_error($result['error'], $result['field']);
    }

    return ws_action_ok(ws_channel_agents_panel_state($viewer, $channel));
}

/**
 * Adds or changes one agent of a channel as the panel's single add does:
 * its kind, who may bring it in, then its settings, checked and saved.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $agent ws_agent()
 * @param array $input wake_rule, wake_prefix, tier, loop_guard (any of them)
 * @return array error: '' when saved, else the text; field
 */
function ws_channel_agent_set_one($viewer, $channel, $agent, $input)
{
    $kind_problem = ws_channel_agent_kind_problem($agent['kind']);

    if ($kind_problem !== '') {
        return array('error' => ws_channel_agent_error_text($kind_problem), 'field' => '');
    }

    // The settings open only for whoever manages the channel, and a
    // discussion has none; the request can still be made without them.
    $current = ws_channel_agent_row($channel['id'], $agent['id']);
    $problem = ws_channel_agent_enter_problem($viewer, $channel, $current);

    if ($problem !== '') {
        return array('error' => ws_channel_agent_error_text($problem), 'field' => '');
    }

    $check = ws_channel_agent_check($input, $current, ws_can_manage_channel($viewer, $channel));

    if (!$check['ok']) {
        return array('error' => ws_channel_agent_error_text($check['error']), 'field' => (string) $check['field']);
    }

    ws_channel_agent_save($viewer, $channel['id'], $agent['id'], $check['values']);

    return array('error' => '', 'field' => '');
}

/**
 * The words of the channel settings' Agents section.
 *
 * @return array key => text
 */
function ws_channel_agents_js_strings()
{
    return array(
        'cha_title'       => lang('Agents in this channel'),
        'cha_not_seen'    => lang('Not seen'),
        'cha_help'        => lang('Open an agent to choose when it is woken here and what it may do by itself. Adding it changes only when it wakes, never what it may read.'),
        'cha_empty'       => lang('No agent in this channel yet.'),
        'cha_add'         => lang('Add to the channel'),
        'cha_choose'      => lang('Choose an agent'),
        'cha_remove'      => lang('Remove from the channel'),
        'cha_remove_ask'  => lang('Take this agent out of the channel? It is no longer woken here.'),
        'cha_save'        => lang('Save this agent'),
        'cha_saved'       => lang('Saved.'),
        'cha_paused'      => lang('Paused'),
        'cha_state_working' => lang('Working on a request'),
        'cha_state_waiting' => lang('A request is waiting'),
        'cha_state_waiting_n' => lang('{1} requests are waiting'),
        'cha_wake'        => lang('When is it woken?'),
        'cha_wake_mention' => lang('When its name is written'),
        'cha_wake_all'    => lang('On every message'),
        'cha_wake_prefix' => lang('On messages starting with a word'),
        'cha_wake_replies' => lang('On answers to its messages'),
        'cha_wake_mention_help' => lang('It reads a message only when someone writes @{1} in it.'),
        'cha_wake_all_help' => lang('Every message written here wakes it, which can be many requests in a busy channel. Writing its name always wakes it too.'),
        'cha_wake_prefix_help' => lang('A message that starts with the word below wakes it. Writing its name always wakes it too.'),
        'cha_wake_replies_help' => lang('An answer to one of its messages wakes it, also when another agent writes it. Writing its name always wakes it too.'),
        'cha_prefix'      => lang('The word a message starts with'),
        'cha_tier'        => lang('What may it do by itself?'),
        'cha_tier_1'      => lang('Only read and write messages'),
        'cha_tier_1_help' => lang('Every change of a record waits for a person\'s approval.'),
        'cha_tier_2'      => lang('Make changes that can be undone'),
        'cha_tier_2_help' => lang('It applies changes that can be undone, for seven days; the rest, a product\'s "on sale" and an offer\'s status wait for approval.'),
        'cha_tier_3'      => lang('Make every change'),
        'cha_tier_3_help' => lang('It applies every change, deletions and money included; these cannot be undone. A product\'s "on sale" and an offer\'s status still wait for approval.'),
        'cha_tier_help'   => lang('Only the manager of the channel changes what it may do by itself.'),
        'cha_leaves'      => lang('What it may do without asking'),
        'cha_leave_back'  => lang('Take back'),
        'cha_loop_guard'  => lang('Stop long agent conversations'),
        'cha_loop_guard_help' => lang('Agents answering one another are told to stop after a few turns and wait for a person.'),
        'cha_readonly'    => lang('Only whoever may post here, and in a private channel only a member, changes the agents.'),
        // The same section in a discussion's people panel.
        'cha_title_thread' => lang('Agents in this discussion'),
        'cha_help_thread' => lang('An agent added here is woken by this discussion\'s messages as you choose. The channel\'s agents answer here only when named.'),
        'cha_empty_thread' => lang('No agent of its own yet.'),
        'cha_remove_thread' => lang('Remove from the discussion'),
        'cha_remove_ask_thread' => lang('Take this agent out of the discussion? It is no longer woken here.'),
        'cha_from_channel' => lang('The channel\'s agents'),
        'cha_from_channel_help' => lang('They answer here only when named. Added here, they are woken by this discussion\'s messages as an agent added one by one is; messages written before are not read again.'),
        'cha_add_all'     => lang('Add all'),
        'cha_add_chosen'  => lang('Add the chosen'),
        'cha_add_refused' => lang('Not added:'),
        'cm_following'    => lang('Follows here'),
        // Channel info and the channel head: people and agents.
        'cm_people'       => lang('People here'),
        'cm_agents'       => lang('Agents here'),
        'cm_agent'        => lang('AI agent'),
        'cm_assistant'    => lang('Assistant'),
        'cm_manage'       => lang('Manage'),
        'cm_manage_label' => lang('Manage the agents in this channel'),
        'cm_ready'        => lang('Always ready'),
    );
}

/**
 * How long ago a moment was, in the short words of the channel's member
 * list: "a moment ago", "12 min ago", "3 h ago", then the date. Pure but
 * for lang().
 *
 * @param int $timestamp 0 for never
 * @param int $now
 * @return string
 */
function ws_seen_ago_words($timestamp, $now)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0) {
        return lang('Not seen yet');
    }

    $age = max(0, (int) $now - $timestamp);

    if ($age < 60) {
        return lang('a moment ago');
    }

    if ($age < 3600) {
        return lang(array('string' => '{var:1} min ago', 'vars' => (int) floor($age / 60)));
    }

    if ($age < 86400) {
        return lang(array('string' => '{var:1} h ago', 'vars' => (int) floor($age / 3600)));
    }

    return pg_short_time_text($timestamp);
}

/**
 * A person's last seen in the channel's member list: "Online" while the
 * panel's heartbeat is fresh (ws_presence()), else how long ago it beat.
 * Sent only to a channel manager (ws_channel_member_seen()). Pure but for
 * lang() and ws_presence()'s clock.
 *
 * @param int $online_timestamp user.user_online_timestamp
 * @param int $now
 * @return string
 */
function ws_person_seen_words($online_timestamp, $now)
{
    return (ws_presence($online_timestamp) === 'online') ? lang('Online') : ws_seen_ago_words($online_timestamp, $now);
}

/**
 * The people's last seen of a channel, for its manager: user id => words.
 * Empty for everyone else, who see only the online dot.
 *
 * @param bool  $can_manage ws_can_manage_channel() of the reader
 * @param int[] $user_ids
 * @param int   $now
 * @return array
 */
function ws_channel_member_seen($can_manage, $user_ids, $now)
{
    $user_ids = array_filter(array_map('intval', (array) $user_ids));

    if (!$can_manage || empty($user_ids)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT user_id, user_online_timestamp FROM user WHERE user_id IN (" . implode(',', $user_ids) . ")") as $row) {
        $out[(int) $row['user_id']] = ws_person_seen_words($row['user_online_timestamp'], $now);
    }

    return $out;
}

/**
 * One registry agent of a channel as its member list draws it: name,
 * handle, badge, what wakes it here and its last seen, which everyone in
 * the channel reads. A poll agent's last call with its key
 * (ws_agent_seen_words()'s rule: amber once unseen for ten minutes), a push
 * agent's last knock, a model assistant always ready while it is active.
 * Pure but for lang().
 *
 * With the agent's request counts it also carries ws_agent_card_brief():
 * role_key, state, state_words, waiting, usage_high.
 *
 * @param array      $row    ws_channel_agent_shape()
 * @param int        $now
 * @param array|null $counts ws_agent_request_counts() of the channel's agents; null leaves the brief out
 * @return array id, handle, name, role (its label, '' for none), kind, face (ws_agent_face()), assistant, active, wake, wake_fact
 *               (the rule with no verb), seen, seen_state ('on', 'off', 'late', 'ready'), seen_rest (the last
 *               seen in running words)
 */
function ws_channel_member_agent($row, $now, $counts = null)
{
    $agent = (array) $row['agent'];
    $kind = (string) ($agent['kind'] ?? '');
    $state = 'off';

    if (($kind !== 'app') && ((string) ($agent['status'] ?? 'active') !== 'active')) {
        // Switched off: the state says it, and nothing is ready.
        $seen = '';
        $rest = '';
    } elseif ($kind !== 'app') {
        $seen = lang('Always ready');
        $rest = lang('always ready');
        $state = 'ready';
    } elseif ((string) ($agent['door_kind'] ?? '') === 'poll') {
        $at = (int) ($agent['seen_at'] ?? 0);
        $seen = ws_seen_ago_words($at, $now);
        $state = (($at <= 0) || (((int) $now - $at) >= WS_AGENT_NOT_SEEN_AFTER)) ? 'late' : 'on';
    } else {
        $at = (int) ($agent['door_last_knock'] ?? 0);
        $seen = ($at > 0) ? lang(array('string' => 'Last knock {var:1}', 'vars' => ws_seen_ago_words($at, $now))) : lang('Not knocked yet');
        $state = ((string) ($agent['door_error'] ?? '') !== '') ? 'late' : 'off';
    }

    // The last seen in running words, after the state's word on the second
    // line of the agents block: "Not seen · last knock 3 h ago". A poll
    // agent is never knocked on: its moment is its last call.
    if (($kind === 'app') && ((string) ($agent['door_kind'] ?? '') === 'poll')) {
        $rest = ($at > 0) ? lang(array('string' => 'last seen {var:1}', 'vars' => ws_seen_ago_words($at, $now))) : lang('not seen yet');
    } elseif ($kind === 'app') {
        $rest = ($at > 0) ? lang(array('string' => 'last knock {var:1}', 'vars' => ws_seen_ago_words($at, $now))) : lang('not knocked yet');
    }

    $reach_from = (int) ($row['reach_from'] ?? 0);
    // A channel's agent in its discussion is asked there by name only.
    $wake = ($reach_from > 0) ? lang('from the channel, answers when named') : ws_channel_agent_wake_words($row['wake_rule'] ?? 'mention', $row['wake_prefix'] ?? '');
    $wake_fact = ($reach_from > 0) ? lang('When mentioned') : ws_channel_agent_wake_fact($row['wake_rule'] ?? 'mention', $row['wake_prefix'] ?? '');

    $out = array(
        'id'         => (int) ($agent['id'] ?? 0),
        // The application it writes as, so the screen can tell its
        // messages in this channel (workspace.js speaksAnswer()).
        'app_id'     => (int) ($agent['app_id'] ?? 0),
        'handle'     => (string) ($agent['handle'] ?? ''),
        'name'       => (string) ($agent['name'] ?? ''),
        'role'       => ws_agent_role_label($agent['role'] ?? ''),
        'kind'       => $kind,
        'face'       => ws_agent_face($agent),
        'assistant'  => ($kind === 'model'),
        'active'     => ((string) ($agent['status'] ?? '') === 'active'),
        'wake'       => $wake,
        'wake_fact'  => $wake_fact,
        'seen'       => $seen,
        'seen_state' => $state,
        'seen_rest'  => $rest,
        // In a discussion: the channel it comes from (0 for a row of its
        // own) and whether the discussion follows it.
        'reach_from' => $reach_from,
        'following'  => !empty($row['following']),
    );

    if (is_array($counts)) {
        $out += ws_agent_card_brief($agent, $state, $counts[ws_agent_request_value($agent)] ?? array(), $now);
    }

    return $out;
}

/**
 * The agent rows a channel's member list shows. A channel: its own rows. A
 * discussion: its own rows, then the allowed rows of the channel it is
 * about for every active app or model agent with no row of its own, read as
 * ws_agent_reach_merge() reads them (an ask by name, tier 1, loop guard on,
 * reach_from that channel's id); an archived or missing channel gives none.
 * The row of the agent the discussion follows is marked following. Pure.
 *
 * @param array[]    $own         ws_channel_agents() of the channel
 * @param array|null $parent      the channel a discussion is about, null for a channel
 * @param array[]    $parent_rows ws_channel_agents() of that channel
 * @param string     $follow      the key the discussion follows (agent:<id> | model:<id>), '' for none
 * @return array[] ws_channel_agent_shape() rows with reach_from and following
 */
function ws_channel_member_agent_rows($own, $parent, $parent_rows, $follow = '')
{
    $out = array();
    $own_ids = array();

    foreach ((array) $own as $row) {
        $own_ids[] = (int) $row['agent']['id'];
        $row['reach_from'] = 0;
        $out[] = $row;
    }

    if (is_array($parent) && ((int) ($parent['archived_at'] ?? 0) === 0)) {
        foreach ((array) $parent_rows as $row) {
            $agent = (array) $row['agent'];

            if (in_array((int) $agent['id'], $own_ids, true) || empty($row['allowed'])
                || ((string) ($agent['status'] ?? '') !== 'active') || !in_array((string) ($agent['kind'] ?? ''), array('app', 'model'), true)) {
                continue;
            }

            $row['wake_rule'] = 'mention';
            $row['wake_prefix'] = '';
            $row['tier'] = 1;
            $row['loop_guard'] = true;
            $row['reach_from'] = (int) $parent['id'];
            $out[] = $row;
        }
    }

    foreach ($out as $index => $row) {
        // Only a row that reaches the discussion is followed: allowed, and
        // its agent active.
        $out[$index]['following'] = ((string) $follow !== '') && !empty($row['allowed'])
            && ((string) ($row['agent']['status'] ?? '') === 'active') && (ws_agent_request_value($row['agent']) === (string) $follow);
    }

    return $out;
}

/**
 * The agent rows of a channel's member list, read for one channel
 * (ws_channel_member_agent_rows()): Channel info, a discussion's people
 * panel, the agent card and the API's agent_count read these.
 *
 * @param array $channel
 * @return array[]
 */
function ws_channel_member_agent_list($channel)
{
    if (!ws_agents_ready() || !is_array($channel)) {
        return array();
    }

    $own = ws_channel_agents($channel['id']);
    $parent = (function_exists('ws_thread_parent_channel') && ws_channel_is_thread($channel)) ? ws_thread_parent_channel($channel) : null;

    if (!is_array($parent)) {
        return ws_channel_member_agent_rows($own, null, array());
    }

    $follow = ws_thread_follow_ready() ? ws_thread_follow_clean(db_value("SELECT follow_agent FROM ws_threads WHERE channel_id = '" . (int) $channel['id'] . "'")) : '';

    return ws_channel_member_agent_rows($own, $parent, ws_channel_agents($parent['id']), $follow);
}

/**
 * A channel's registry agents for its head and Channel info, read by
 * everyone who reads the channel; in a discussion also the channel's agents
 * asked there by name (ws_channel_member_agent_list()). Empty where the
 * registry is not there.
 *
 * @param array $channel
 * @param int   $now
 * @return array[] ws_channel_member_agent()
 */
function ws_channel_member_agents($channel, $now)
{
    if (!ws_agents_ready()) {
        return array();
    }

    $rows = ws_channel_member_agent_list($channel);
    $counts = ws_agent_request_counts(array_map(function ($row) {
        return $row['agent'];
    }, $rows), $now);

    return array_map(function ($row) use ($now, $counts) {
        return ws_channel_member_agent($row, $now, $counts);
    }, $rows);
}
