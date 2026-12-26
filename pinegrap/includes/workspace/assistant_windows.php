<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the one list of the windows a person asks an assistant in, and
 * what the assistant can do in each. An ability is offered in every window;
 * the one a window lacks is a line here with its reason: "left_out: ..."
 * where the window has nothing for it, "owed: ..." where a person misses it.
 * The list is the last gate of ws_ai_request_tools(): there
 * ws_assistant_window_tools() takes out what the window lacks, and
 * ws_ai_tool_run() refuses it when it is called all the same.
 *
 * tests/assistant_windows_test.php fails on a new place, a new function that
 * starts a request, a new tool or tool group, and a window that is given
 * more or less than this list says, until the line is here.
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
 * The windows, each with the place its lines carry (ws_talk_place_origins(),
 * '' for a window with none) and the kind of request it starts. Windows of
 * one kind have the same tools. Pure.
 *
 * @return array window => place, request
 */
function ws_assistant_windows()
{
    return array(
        'panel'     => array('place' => 'panel', 'request' => 'talk'),
        'dashboard' => array('place' => 'dashboard', 'request' => 'talk'),
        'workspace' => array('place' => 'workspace', 'request' => 'talk'),
        'canvas'    => array('place' => 'canvas', 'request' => 'canvas'),
        'studio'    => array('place' => 'studio', 'request' => 'studio'),
        // A channel, a discussion and a direct message.
        'channel'   => array('place' => '', 'request' => 'channel'),
        'task'      => array('place' => '', 'request' => 'task'),
        'note'      => array('place' => '', 'request' => 'note'),
    );
}

/**
 * What an assistant can do in a window: ability => the tools that do it. An
 * ability is what one window may lack while another has it, so a group of
 * ws_ai_tool_groups() may stand here as two. Pure.
 *
 * @return array ability => tool names
 */
function ws_assistant_abilities()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');

    return array(
        'answer'       => array('answer', 'fail', 'load_tools'),
        'records'      => array('read_task', 'search_records', 'read_record', 'read_file'),
        'look_picture' => array('view_image'),
        'channel_read' => array('read_channel'),
        'channel_work' => ws_ai_channel_tool_names(),
        'talk_read'    => array('read_talk', 'read_card'),
        'change'       => array('propose_change'),
        'bulk'         => array('propose_bulk_change', 'match_product_pictures'),
        'task'         => array('propose_task', 'add_task_note'),
        'schedule'     => array('propose_scheduled_action'),
        'flow'         => array('propose_flow', 'read_flow'),
        'runs'         => array('read_flow_runs', 'list_waiting'),
        'mail'         => array('list_mail', 'read_mail_conversation'),
        'module'       => array('read_module'),
        'report'       => array('read_report'),
        'site'         => array('read_site'),
        'post'         => array('find_post_homes', 'read_posts', 'draft_post'),
        'messages'     => array('search_messages'),
        'allowance'    => ws_ai_allowance_tool_names(),
        'screen'       => array('find_screen'),
        'screen_look'  => ws_ai_screen_tool_names(),
        'own_plans'    => ws_ai_own_plans_tool_names(),
        'feedback'     => ws_ai_feedback_tool_names(),
        'ask'          => array('ask_person'),
        'voice'        => array('send_voice_message'),
        'page_start'   => array('ask_page_design'),
        'design'       => array(
            'read_page', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'page_details', 'design_details',
            'replace_text_many', 'find_components', 'place_component', 'find_collections', 'bind_list', 'move_to_variables', 'read_recipe',
            'add_site_part', 'add_folder', 'add_form', 'add_page', 'add_capability', 'place_photo', 'draw_illustration',
        ),
        'studio'       => array('console_read', 'console_run', 'list_pages', 'find_text'),
        'live_page'    => array('make_live_page', 'read_live_page', 'edit_live_page'),
        'canvas'       => array('draw_canvas', 'read_canvas', 'edit_canvas'),
        'photos'       => array('find_photos'),
        'open_canvas'  => array('change_canvas'),
        'drawing3d'    => array('read_3d_guide', 'draw_3d'),
        'picture'      => array('draw_picture'),
        'video'        => array('make_video'),
        'document'     => array('write_document'),
    );
}

/**
 * The kinds of request a window starts, each with the abilities it lacks and
 * why. Pure.
 *
 * @return array kind => ability => reason
 */
function ws_assistant_window_kinds()
{
    $studio = array('studio' => 'left_out: the Studio\'s Console and its search over a whole design stand in the Studio alone');
    $canvas = array('open_canvas' => 'left_out: no open canvas stands behind the window');
    $drawing = array('drawing3d' => 'owed: a 3D drawing is made for a canvas of a talk or a channel alone');
    $talk = array(
        'channel_read' => 'left_out: a talk is read with read_talk; it is no channel others write in',
        'channel_work' => 'left_out: pins, emoji, the summary and the topic are a channel\'s, and a talk has none',
    );

    // Offered once the talk draws them (assistant_talk_ask.php).
    if (!ws_talk_questions_on()) {
        $talk['ask'] = 'owed: the talk does not draw questions before a job yet';
    }

    $others = $studio + $canvas + array(
        'screen_look'  => 'left_out: no screen of the panel stands behind the window',
        'own_plans'    => 'left_out: a person\'s own plans are read in their own talk alone, as others read this answer',
        'feedback'     => 'left_out: a message to Kodpen is drafted in the person\'s own talk, where they alone send it',
        'ask'          => 'left_out: questions before a job are asked in the person\'s own talk; a channel\'s are the agent\'s polls',
        'talk_read'    => 'left_out: a talk is private; a channel reads it only for a person who chose "Remember" there',
    );
    $task = $others + $drawing + array(
        'channel_work' => 'left_out: pins, emoji, the summary and the topic are asked for in the channel itself',
        'allowance'    => 'left_out: the licence\'s figure is told in a talk or a channel (workspace-ai-allowance-left)',
        'voice'        => 'left_out: a voice message is a message of a channel or a talk',
        'page_start'   => 'left_out: the page tools themselves are here',
    );

    return array(
        'talk'    => $talk + $studio + $canvas,
        'canvas'  => $talk + $studio,
        'studio'  => $talk + $canvas + $drawing + array(
            'records'      => 'owed: records, tasks and files cannot be searched or read from here',
            'look_picture' => 'owed: an older picture of the talk cannot be looked at from here',
            'change'       => 'owed: a change to a record cannot be proposed from here',
            'bulk'         => 'owed: one change for many records cannot be proposed from here',
            'task'         => 'owed: a task or a note on a task cannot be proposed from here',
            'schedule'     => 'owed: a scheduled action cannot be drafted from here',
            'flow'         => 'owed: a flow cannot be read or drafted from here',
            'runs'         => 'owed: a flow\'s runs and what waits for the person cannot be read from here',
            'mail'         => 'owed: e-mail conversations cannot be read from here',
            'module'       => 'owed: the records of the site\'s modules cannot be read from here',
            'site'         => 'owed: store and content records cannot be read from here',
            'post'         => 'owed: the site\'s posts cannot be read or drafted from here',
            'messages'     => 'owed: messages of the channels cannot be searched from here',
            'screen'       => 'owed: a screen of the panel cannot be found and linked from here',
            'screen_look'  => 'left_out: the page being designed is read with read_page and the Console',
            'own_plans'    => 'owed: the person\'s own plans cannot be read from here',
            'feedback'     => 'owed: a message to Kodpen cannot be drafted from here',
            'allowance'    => 'left_out: the tab\'s Context row shows the allowance (workspace-ai-allowance-left)',
            'voice'        => 'owed: a voice message cannot be made from here',
            'page_start'   => 'left_out: the page tools themselves are here',
            'live_page'    => 'owed: a live page cannot be made or changed from here',
            'canvas'       => 'owed: a canvas cannot be drawn or changed from here',
            'video'        => 'owed: a video of a canvas cannot be made from here',
            'document'     => 'owed: a document cannot be written as a card from here',
            'ask'          => 'left_out: the Studio\'s tab draws no questions; the person is asked in their talk',
        ),
        'channel' => $others + array(
            'page_start'   => 'left_out: the page tools themselves are here',
        ),
        'task'    => $task,
        // What it makes and proposes stands in the asker's own talk
        // (assistant_note_cards.php, assistant_task_note.php,
        // assistant_page_proposals.php).
        'note'    => $task + array(
            'channel_read' => 'left_out: a note stands in no channel',
            'look_picture' => 'left_out: a note stands in no channel whose older pictures could be looked at',
        ),
    );
}

/**
 * The functions that start a request, each with the kinds it starts, or why
 * nobody asks it in a window: such a request has a list of its own. Pure.
 *
 * @return array function => kinds, or the reason
 */
function ws_assistant_window_starters()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_ai.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');

    return array(
        'ws_ai_after_send'               => array('talk', 'canvas', 'channel'),
        'ws_claude_after_send'           => array('talk', 'canvas', 'channel'),
        'ws_agent_after_send'            => array('channel'),
        'ws_mcp_agent_after_send'        => 'an MCP server asked by its alias answers with its own tools',
        'pg_design_ai_ask'               => array('studio'),
        'ws_note_claude_ask'             => array('note'),
        'ws_task_delegation_run'         => array('task'),
        'ws_talk_questions_wake'         => array('talk', 'canvas'),
        'ws_ai_permission_ask_again'     => array('talk', 'canvas', 'studio', 'channel', 'task', 'note'),
        'ws_agent_wait_add'              => 'a turn kept until the agent is free; the window that asked it is the message\'s own',
        'ws_agent_waiting_turn'          => 'a turn kept until the agent is free; the window that asked it is the message\'s own',
        'ws_agent_activity_retry_locked' => 'a failed turn of an agent run again; the window that asked it is the message\'s own',
        'ws_agent_wake_request'          => 'an agent is woken by its own schedule; no person asks',
        'ws_claude_summary_queue_write'  => 'a channel\'s summary is written on a schedule; no person asks',
        'ws_digest_ai_queue_write'       => 'the daily digest is written on a schedule with its own tools',
        'ws_assist_request_add'          => 'a flow\'s assistant job has the tools its box allows (ws_assist_job_tools())',
        'ws_assist_followup_add'         => 'a flow\'s assistant job has the tools its box allows (ws_assist_job_tools())',
        'ws_assist_second_ask'           => 'the second reading of a flow\'s job only reads (ws_assist_second_tools())',
        'ws_proposal_store'              => 'an application posts a finished proposal; nothing is asked of an assistant',
    );
}

/**
 * Claude's routes that serve some windows alone: their ability, and the
 * kinds of request they take. Every other thing Claude does goes through
 * the Site API, the same whatever window asked. Pure.
 *
 * @return array route id => ability ('' for none of the tools'), kinds
 */
function ws_assistant_claude_routes()
{
    $talk = array('talk', 'canvas');

    return array(
        // A channel's request reads the asker's talk where they chose "Remember".
        'workspace.claude.requests.talk'          => array('ability' => 'talk_read', 'kinds' => array('talk', 'canvas', 'studio')),
        'workspace.claude.requests.talk.card'     => array('ability' => 'talk_read', 'kinds' => array('talk', 'canvas', 'studio')),
        'workspace.claude.requests.drawing_guide' => array('ability' => 'drawing3d', 'kinds' => $talk),
        'workspace.claude.requests.drawing_draft' => array('ability' => 'drawing3d', 'kinds' => $talk),
        'workspace.claude.requests.drawing_picture' => array('ability' => 'drawing3d', 'kinds' => $talk),
        'workspace.claude.requests.screen'        => array('ability' => 'screen_look', 'kinds' => array('talk', 'canvas', 'studio')),
        'workspace.claude.requests.page_design'   => array('ability' => 'page_start', 'kinds' => $talk),
        'workspace.claude.requests.picture'       => array('ability' => 'picture', 'kinds' => array('talk', 'canvas', 'studio', 'channel', 'task', 'note')),
        'workspace.claude.requests.canvas'        => array('ability' => 'canvas', 'kinds' => array('talk', 'canvas', 'task', 'note')),
        // Elsewhere a live page is made with the channel's own route.
        'workspace.claude.requests.page'          => array('ability' => 'live_page', 'kinds' => array('task', 'note')),
        'workspace.claude.requests.canvas_steps'  => array('ability' => 'open_canvas', 'kinds' => array('canvas')),
        'workspace.claude.requests.canvas_picture' => array('ability' => 'open_canvas', 'kinds' => array('canvas')),
        'workspace.claude.requests.canvas_photos' => array('ability' => 'photos', 'kinds' => array('talk', 'canvas', 'task', 'note')),
        'workspace.claude.requests.work'          => array('ability' => '', 'kinds' => $talk),
        'workspace.claude.requests.document'      => array('ability' => 'document', 'kinds' => array('talk', 'canvas', 'channel', 'task', 'note')),
        'workspace.claude.requests.feedback'      => array('ability' => 'feedback', 'kinds' => $talk),
    );
}

/**
 * The kind of window a request was asked in, from what is known of it; ''
 * for a request no window asked. Pure.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $channel ws_channel()
 * @param bool       $studio  pg_design_ai_is_design_request()
 * @param bool       $canvas  asked from an open canvas
 * @return string a key of ws_assistant_window_kinds(), or ''
 */
function ws_assistant_window_kind($row, $channel, $studio, $canvas)
{
    if (((int) ($row['assist_job_id'] ?? 0) > 0) || ((int) ($row['mcp_server_id'] ?? 0) > 0)) {
        return '';
    }

    if ($studio) {
        return 'studio';
    }

    if ((int) ($row['note_id'] ?? 0) > 0) {
        return 'note';
    }

    if ((int) ($row['task_id'] ?? 0) > 0) {
        return 'task';
    }

    if (!ws_channel_is_assistant_talk($channel)) {
        return 'channel';
    }

    return $canvas ? 'canvas' : 'talk';
}

/**
 * ws_assistant_window_kind() of a stored request.
 *
 * @param array $row
 * @return string
 */
function ws_assistant_window_of($row)
{
    $studio = ((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row);
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;
    $canvas = !$studio && ws_channel_is_assistant_talk($channel) && (bool) ws_talk_canvas_asked((int) ($row['id'] ?? 0));

    return ws_assistant_window_kind($row, $channel, $studio, $canvas);
}

/**
 * Whether a window lacks a tool: it is neither offered nor run there. A
 * channel whose asker chose "Remember" keeps the talk's reading tools, which
 * have their own gate (ws_talk_channel_read()). A tool of no ability, and
 * every tool of a request no window asked, is not judged here. Pure.
 *
 * @param string $name a tool's name
 * @param string $kind ws_assistant_window_of()
 * @return bool
 */
function ws_assistant_window_refuses($name, $kind)
{
    $lacks = ws_assistant_window_kinds()[$kind] ?? array();

    if ($kind === 'channel') {
        unset($lacks['talk_read']);
    }

    foreach (array_intersect_key(ws_assistant_abilities(), $lacks) as $names) {
        if (in_array((string) $name, $names, true)) {
            return true;
        }
    }

    return false;
}

/**
 * The tools a window is given: without those it lacks. Pure.
 *
 * @param array[] $tools ws_ai_tools()
 * @param string  $kind  ws_assistant_window_of()
 * @return array[]
 */
function ws_assistant_window_tools($tools, $kind)
{
    return array_values(array_filter((array) $tools, function ($tool) use ($kind) {
        return !ws_assistant_window_refuses((string) ($tool['function']['name'] ?? ''), $kind);
    }));
}
