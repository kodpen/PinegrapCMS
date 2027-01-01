<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant card's one writing box (cards/ai.php): "Just ask" writes into
 * the person's own talk with the assistant picked, "Give a job" writes a
 * message into a channel for any assistant or agent that can take it.
 *
 * Here stands what the box is drawn from: whom a job can be given, which
 * channel it goes to and what is said about it. Nothing here writes: the job
 * is sent with the Workspace's own ws_send, which checks the person, the
 * channel and the assistant again (includes/workspace/job_send.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * How many of the site's newest requests are looked through for the channel
 * a person last asked each one in: the table has no index by the person.
 */
if (!defined('PG_DASHBOARD_V2_AI_ASKED_SPAN')) {
    define('PG_DASHBOARD_V2_AI_ASKED_SPAN', 5000);
}

/**
 * Whom the picker lists under "Give a job", in order: Pinegrap AI while it is
 * on, the model assistants, the active application agents, Claude always.
 * One that cannot take a job now stands in the list as off. Pure but for
 * lang().
 *
 * @param array    $ready pg_dashboard_v2_ai_ready_ones(): key => name
 * @param string[] $able  keys of the talks' assistants that lack nothing
 * @return array[] key, name, kind (ai | model | agent | claude), off, line
 *                 (an agent's without its channel)
 */
function pg_dashboard_v2_ai_job_ones($ready, $able)
{
    $groups = array('ai' => array(), 'model' => array(), 'agent' => array(), 'claude' => array());

    foreach ((array) $ready as $key => $name) {
        $kind = explode(':', (string) $key)[0];
        $off = ($kind !== 'agent') && !in_array((string) $key, (array) $able, true);

        if (!isset($groups[$kind]) || ($kind === 'claude')) {
            continue;
        }

        if ($off) {
            $line = lang('not ready');
        } elseif ($kind === 'ai') {
            $line = lang('ready');
        } else {
            $line = ($kind === 'model') ? lang('model assistant') : lang('agent');
        }

        $groups[$kind][] = array('key' => (string) $key, 'name' => (string) $name, 'kind' => $kind, 'off' => $off, 'line' => $line);
    }

    $claude = in_array('claude', (array) $able, true);
    $groups['claude'][] = array('key' => 'claude', 'name' => lang('Claude'), 'kind' => 'claude', 'off' => !$claude,
        'line' => $claude ? lang('ready') : lang('not connected'));

    return array_merge($groups['ai'], $groups['model'], $groups['agent'], $groups['claude']);
}

/**
 * The channel a job for this one goes to: the one the person last asked it
 * in, else the oldest public one, else, for a registry's agent, the oldest
 * private one they are a member of; only where they may post and it may be
 * asked.
 *
 * @param array   $viewer  ws_viewer()
 * @param string  $key     ai | claude | model:<id> | agent:<id>
 * @param int     $last    the channel it was last asked in, 0 for none
 * @param array[] $rooms   ws_channels rows by id, oldest first
 * @param array   $allowed channel id => agent id => its ws_channel_agents row
 * @return array|null id, name
 */
function pg_dashboard_v2_ai_job_channel($viewer, $key, $last, $rooms, $allowed)
{
    $agent = ws_job_agent_of($key)['id'];
    $of_kind = function ($kind) use ($rooms) {
        return array_keys(array_filter((array) $rooms, function ($room) use ($kind) {
            return (string) $room['kind'] === $kind;
        }));
    };
    $ids = array_merge($of_kind('public'), ($agent > 0) ? $of_kind('private') : array());

    if (isset($rooms[$last])) {
        array_unshift($ids, $last);
    }

    foreach ($ids as $id) {
        $room = $rooms[$id];

        if (ws_job_channel_allowed($key, $room, $allowed[$id][$agent] ?? null) && ws_can_post_channel($viewer, $room)) {
            return array('id' => (int) $room['id'], 'name' => (string) $room['name']);
        }
    }

    return null;
}

/**
 * The channel each one's job goes to, read together: the same few queries
 * however many assistants and channels the site has.
 *
 * @param array   $viewer ws_viewer()
 * @param array[] $ones   pg_dashboard_v2_ai_job_ones()
 * @return array key => array id, name; null where there is none
 */
function pg_dashboard_v2_ai_job_channels($viewer, $ones)
{
    $me = (int) $viewer['id'];
    $last = array();
    $rooms = array();
    $allowed = array();

    // Only what the person asked themself, in a channel others read: neither
    // the day's digest nor a line of their own talk.
    foreach ((array) db_items("SELECT " . (pg_schema_has('ws_ai_requests', 'agent') ? 'r.agent' : "'claude'") . " AS agent, r.channel_id
        FROM ws_ai_requests r
        INNER JOIN ws_channels c ON c.id = r.channel_id AND c.kind IN ('public', 'private') AND c.archived_at = 0
        WHERE r.id > (SELECT IF(MAX(id) > " . PG_DASHBOARD_V2_AI_ASKED_SPAN . ", MAX(id) - " . PG_DASHBOARD_V2_AI_ASKED_SPAN . ", 0) FROM ws_ai_requests)
            AND r.requested_by = '" . $me . "' AND r.message_id > 0
        ORDER BY r.id DESC LIMIT 200") as $row) {
        $last += array((string) $row['agent'] => (int) $row['channel_id']);
    }

    // The oldest public ones for Pinegrap AI and Claude, and for the
    // registry's agents those that let one of them in, the private ones only
    // where the person is a member: no other private channel is read.
    $agents = array_filter(array_map(function ($one) {
        return ws_job_agent_of($one['key'])['id'];
    }, $ones));
    $sql = "(SELECT id FROM ws_channels WHERE kind = 'public' AND archived_at = 0 ORDER BY id LIMIT 20)";

    if ($agents) {
        $sql .= " UNION (SELECT c.id FROM ws_channel_agents a
            INNER JOIN ws_channels c ON c.id = a.channel_id AND c.kind = 'public' AND c.archived_at = 0
            WHERE a.allowed = 1 AND a.agent_id IN (" . implode(',', $agents) . ") ORDER BY c.id LIMIT 200)
            UNION (SELECT c.id FROM ws_channel_agents a
            INNER JOIN ws_channels c ON c.id = a.channel_id AND c.kind = 'private' AND c.archived_at = 0
            INNER JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . $me . "'
            WHERE a.allowed = 1 AND a.agent_id IN (" . implode(',', $agents) . ") ORDER BY c.id LIMIT 200)";
    }

    $ids = array_unique(array_merge(array_values($last), array_map('intval', (array) db_values($sql))));

    if ($ids) {
        $rooms = ws_channels_by_ids($ids);
        ksort($rooms);
        ws_channels_can_read_ahead($viewer, $rooms);
    }

    if ($rooms && $agents) {
        foreach ((array) db_items("SELECT * FROM ws_channel_agents WHERE allowed = 1
            AND agent_id IN (" . implode(',', $agents) . ") AND channel_id IN (" . implode(',', array_keys($rooms)) . ")") as $row) {
            $allowed[(int) $row['channel_id']][(int) $row['agent_id']] = $row;
        }
    }

    $out = array();

    foreach ($ones as $one) {
        $out[$one['key']] = $one['off'] ? null : pg_dashboard_v2_ai_job_channel($viewer, $one['key'], $last[$one['key']] ?? 0, $rooms, $allowed);
    }

    return $out;
}

/**
 * The picker's rows under "Give a job" with what the card says of each: the
 * line under its name, the note under the box naming the channel, and what
 * is said once it was sent. Pure but for lang().
 *
 * @param array[] $ones     pg_dashboard_v2_ai_job_ones()
 * @param array   $channels pg_dashboard_v2_ai_job_channels()
 * @param array   $faces    key => avatar, avatar_kind
 * @return array[] key, name, avatar, avatar_kind, line, off, channel_id (0
 *                 for none), mark (the channel as the note writes it), note,
 *                 sent, held, kick (what starts it, '' when its mention does)
 */
function pg_dashboard_v2_ai_job_rows($ones, $channels, $faces)
{
    $rows = array();

    foreach ($ones as $one) {
        $channel = $one['off'] ? null : ($channels[$one['key']] ?? null);
        $name = (string) ($channel['name'] ?? '');
        $line = $one['line'];

        if ($one['off']) {
            $note = lang(array('string' => '{var:1} cannot take a job yet.', 'vars' => $one['name']));
        } elseif ($channel) {
            $note = lang(array('string' => 'Written to #{var:1}; the team reads it too. If it changes a record, it comes for your approval first.', 'vars' => $name));
            $line = ($one['kind'] === 'agent') ? lang(array('string' => 'agent · in #{var:1}', 'vars' => $name)) : $line;
        } else {
            $note = lang(array('string' => 'There is no channel where you may ask {var:1}. Somebody who manages a channel can allow it from the channel menu.', 'vars' => $one['name']));
        }

        $rows[] = array(
            'key'         => $one['key'],
            'name'        => $one['name'],
            'avatar'      => (string) ($faces[$one['key']]['avatar'] ?? ''),
            // 'agent': a picture of its own, cut to the hexagon.
            'avatar_kind' => (string) ($faces[$one['key']]['avatar_kind'] ?? ''),
            'line'        => $line,
            'off'         => $one['off'],
            'channel_id'  => (int) ($channel['id'] ?? 0),
            'mark'        => $channel ? '#' . $name : '',
            'note'        => $note,
            'sent'        => $channel ? lang(array('string' => 'Sent to #{var:1}. {var:2} answers there.', 'vars' => array($name, $one['name']))) : '',
            // The Workspace asks the person something first, in the channel.
            'held'        => $channel ? lang(array('string' => 'Sent to #{var:1}. {var:2} starts once you say there whether it may remember your history.', 'vars' => array($name, $one['name']))) : '',
            'kick'        => array('claude' => 'ws_claude_kick', 'agent' => '')[$one['kind']] ?? 'ws_ai_kick',
        );
    }

    return $rows;
}

/**
 * The box: the two ways, whom each lists, and its words. Without a talk
 * (nobody can be asked, only agents work) "Just ask" is off and the card
 * draws "Give a job" chosen. Pure but for lang().
 *
 * @param array|null $talk pg_dashboard_v2_ai_talk()
 * @param array[]    $rows pg_dashboard_v2_ai_job_rows()
 * @param int        $max  the longest text the field takes
 * @param int        $me   the person, whose chosen one the browser keeps
 * @return array
 */
function pg_dashboard_v2_ai_box_data($talk, $rows, $max, $me)
{
    return array(
        'max'    => (int) $max,
        'what'   => lang('What should be done'),
        'whom'   => lang('To whom'),
        'send'   => lang('Send'),
        'failed' => lang('That could not be sent. Please try again.'),
        'open'   => lang('Open it'),
        'ask'    => array(
            // Not "Ask", whose Turkish asks for an approval.
            'label'       => lang('Just ask'),
            'placeholder' => lang('Ask the assistant'),
            'off'         => !$talk,
            'ones'        => (array) ($talk['ones'] ?? array()),
        ),
        'job'    => array(
            'label'       => lang('Give a job'),
            'placeholder' => lang('What should be done?'),
            'ones'        => $rows,
            'keep'        => 'pg_dash_ai_job_' . (int) $me,
        ),
    );
}

/**
 * The box for the person, with the channel each one's job goes to.
 *
 * @param array      $viewer ws_viewer()
 * @param array|null $talk   pg_dashboard_v2_ai_talk()
 * @param array      $ready  pg_dashboard_v2_ai_ready_ones()
 * @param string[]   $able   keys of the talks' assistants that lack nothing
 * @return array pg_dashboard_v2_ai_box_data()
 */
function pg_dashboard_v2_ai_box($viewer, $talk, $ready, $able)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_send.php');

    $ones = pg_dashboard_v2_ai_job_ones($ready, $able);
    $faces = array();

    foreach ($ones as $one) {
        $faces[$one['key']] = ws_agent_face_of_key($one['key']);
    }

    return pg_dashboard_v2_ai_box_data($talk, pg_dashboard_v2_ai_job_rows($ones, pg_dashboard_v2_ai_job_channels($viewer, $ones), $faces),
        defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000, $viewer['id']);
}
