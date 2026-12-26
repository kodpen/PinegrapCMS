<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the one list of what an agent makes itself in the channel it
 * was asked in: each tool's API routes, the guide it reads first, the
 * Pinegrap AI tools that are its twins and the lines Claude's routine
 * instructions give it. Claude's text, the channel agents' text and the
 * assistants' tools are tested against this list, so a tool given to one
 * and left out for another says why here.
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
 * The channel's tools. Each: name (how the instructions call it), label
 * (the English key of the tool's name on Claude's settings row), routes
 * (route ids of ws_api_routes()), guide (the route read before using it,
 * '' for none), assistant_tools (names of ws_ai_tool_names()), claude (the
 * lines of Claude's routine instructions, '' when not given), agents (the
 * lines of a channel agent's instructions, '' when not given) and not_for
 * (who - claude, agents, assistants - is not given it, with the reason).
 * Pure.
 *
 * @return array[] key => tool
 */
function ws_channel_tools()
{
    return array(
        'canvas' => array(
            'name'            => 'a canvas',
            'label'           => 'Canvas',
            'routes'          => array('workspace.canvas.guide', 'workspace.channels.canvases.create', 'workspace.messages.canvas.get', 'workspace.messages.canvas.edit'),
            'guide'           => 'GET /workspace/canvas/guide',
            'assistant_tools' => array('draw_canvas', 'read_canvas', 'edit_canvas'),
            'claude'          => implode("\n", array(
                '- When a request in a channel or a discussion asks for a picture, a drawing,',
                '  a chart, a diagram or a layout, draw it yourself as a canvas: read',
                '  GET /workspace/canvas/guide first and draw by it, then',
                '  POST /workspace/channels/{channel.id}/canvases with {"svg": "<svg ...>...</svg>",',
                '  "name": "...", "parent_id": message.id} - or "chart", "layout" or "template"',
                '  in place of svg (GET /workspace/canvas/templates lists templates and',
                '  layouts). It is posted under the message that asked, in the request\'s',
                '  channel only (in a discussion channel.id is the discussion); the site',
                '  refuses it anywhere else. The canvas draws shapes, charts and layouts, not',
                '  photographs: draw what is asked in shapes, and say so when a photograph',
                '  was asked for. To change a canvas of that channel, read it with',
                '  GET /workspace/messages/{id}/canvas, then POST /workspace/messages/{id}/canvas',
                '  with {"version": the version read, "operations": [...]}; a 409 conflict',
                '  means somebody saved since: read it again and redo. Then answer as in c,',
                '  pointing at the canvas: making it is done, not proposed.',
            )),
            'agents'          => implode("\n", array(
                '- A canvas: when a request asks for a picture, a drawing, a chart, a diagram',
                '  or a layout, draw it yourself. Read GET /workspace/canvas/guide first and',
                '  draw by it, then POST /workspace/channels/{channel.id}/canvases with',
                '  {"svg": "<svg ...>...</svg>", "name": "...", "parent_id": message.id} - or',
                '  "chart", "layout" or "template" in place of svg (GET /workspace/canvas/templates',
                '  lists templates and layouts). The canvas draws shapes, charts and layouts,',
                '  not photographs: draw what is asked in shapes, and say so when a photograph',
                '  was asked for. To change a canvas, read it with GET /workspace/messages/{id}/canvas,',
                '  then POST /workspace/messages/{id}/canvas with {"version": the version read,',
                '  "operations": [...]}; a 409 conflict means somebody saved since: read it',
                '  again and redo.',
            )),
            'not_for'         => array(),
        ),
        'page' => array(
            'name'            => 'a live page',
            'label'           => 'Live page',
            'routes'          => array('workspace.channels.pages.create', 'workspace.messages.page.get', 'workspace.messages.page.edit'),
            'guide'           => '',
            'assistant_tools' => array('make_live_page', 'read_live_page', 'edit_live_page'),
            'claude'          => implode("\n", array(
                '- When a request asks for something people use rather than look at - a chart',
                '  that shows a value on hover, a filter, a small tool, a presentation - make',
                '  it a live page: POST /workspace/channels/{channel.id}/pages with',
                '  {"html": "<!doctype html>...", "name": "...", "parent_id": message.id}, one',
                '  whole HTML document with its styles and script inside, at most 500 KB.',
                '  It runs in a guarded frame: no request out of it (no fetch, form or script',
                '  from an address), pictures and fonts only as data:. "libraries" names the',
                '  site\'s own copies it needs (GET /openapi lists them; "chart_guide" brings',
                '  Chart.js in the drawing guide\'s look). A still picture stays a canvas.',
                '  It is posted under the message that asked, in the request\'s channel only.',
                '  To change a page of that channel, read it with GET /workspace/messages/{id}/page,',
                '  then PATCH /workspace/messages/{id}/page with {"version": the version read,',
                '  "html": the whole document anew}; a 409 conflict means somebody saved since:',
                '  read it again and redo. Then answer as in c, pointing at the page: making',
                '  it is done, not proposed.',
            )),
            'agents'          => implode("\n", array(
                '- A live page: when a request asks for something people use rather than look',
                '  at - a chart that shows a value on hover, a filter, a small tool, a',
                '  presentation - POST /workspace/channels/{channel.id}/pages with',
                '  {"html": "<!doctype html>...", "name": "...", "parent_id": message.id}, one',
                '  whole HTML document with its styles and script inside, at most 500 KB. It',
                '  runs in a guarded frame: no request out of it (no fetch, form or script from',
                '  an address), pictures and fonts only as data:. "libraries" names the site\'s',
                '  own copies it needs (GET /openapi lists them; "chart_guide" brings Chart.js',
                '  in the drawing guide\'s look). A still picture stays a canvas. To change a',
                '  page, read it with GET /workspace/messages/{id}/page, then',
                '  PATCH /workspace/messages/{id}/page with {"version": the version read,',
                '  "html": the whole document anew}; a 409 conflict means somebody saved since:',
                '  read it again and redo.',
            )),
            'not_for'         => array(),
        ),
        'question' => array(
            'name'            => 'an agent question',
            'label'           => 'Agent question',
            'routes'          => array('workspace.polls.create'),
            'guide'           => '',
            'assistant_tools' => array(),
            'claude'          => implode("\n", array(
                '- When you cannot go on without a choice only the people can make - which of',
                '  two ways, a value nobody gave - ask it as an agent question:',
                '  POST /workspace/channels/{channel.id}/polls with {"question": "...",',
                '  "options": [{"label": "...", "description": "...", "recommended": true},',
                '  {"label": "..."}, {"other": true}]}, two to ten options, the one you',
                '  recommend first; mention in the question the people who should answer',
                '  (<@user:ID>), else the channel\'s owners answer. It is asked in the request\'s',
                '  channel only. Ask only what the request needs, never what you can read',
                '  through the Site API. Then answer as in c, saying what you asked: the first',
                '  answer settles it and brings you a new request whose brief holds the',
                '  question and the answer - carry on from there.',
            )),
            'agents'          => implode("\n", array(
                '- An agent question: when you cannot go on without a choice only the people',
                '  can make - which of two ways, a value nobody gave -',
                '  POST /workspace/channels/{channel.id}/polls with {"question": "...",',
                '  "options": [{"label": "...", "description": "...", "recommended": true},',
                '  {"label": "..."}, {"other": true}]}, two to ten options, the one you',
                '  recommend first; mention in the question the people who should answer',
                '  (<@user:ID>), else the channel\'s owners answer. Ask only what the request',
                '  needs, never what you can read through the Site API. Your answer says what',
                '  you asked: the first answer settles it and brings you a new request whose',
                '  brief holds the question and the answer - carry on from there.',
            )),
            'not_for'         => array(
                'assistants' => 'Pinegrap AI and the model assistants have no tool that asks people a question; they answer or propose within the turn.',
            ),
        ),
        'voice' => array(
            'name'            => 'a voice message',
            'label'           => 'Voice message',
            'routes'          => array('workspace.messages.voice'),
            'guide'           => '',
            'assistant_tools' => array('send_voice_message'),
            'claude'          => implode("\n", array(
                '- When a request asks in so many words for a voice message, post one with',
                '  POST /workspace/messages/voice and {"channel_id": channel.id, "text": "...",',
                '  "reply_to": message.id} (thread_id in place of channel_id in a discussion):',
                '  the site speaks the text with its speech service and posts it as a voice',
                '  message. Plain sentences, no tags, no Markdown. Then answer as in c. A 409',
                '  voice_unavailable means the site has no speech service, voice_closed that',
                '  the channel keeps its recordings on the site: answer in words and say so in',
                '  one plain sentence. In a person\'s own talk with you the brief names the route.',
            )),
            'agents'          => implode("\n", array(
                '- A voice message: only when a request asks for one in so many words,',
                '  POST /workspace/messages/voice with {"channel_id": channel.id, "text": "...",',
                '  "reply_to": message.id} (thread_id in place of channel_id in a discussion):',
                '  the site speaks the text with its speech service and posts it as a voice',
                '  message. Plain sentences, no tags, no Markdown. A 409 voice_unavailable',
                '  means the site has no speech service, voice_closed that the channel keeps',
                '  its recordings on the site: answer in words and say so in one plain sentence.',
            )),
            'not_for'         => array(),
        ),
    );
}

/**
 * The tools given to Claude's routine. Pure.
 *
 * @return array[] key => tool
 */
function ws_channel_tools_claude()
{
    return array_filter(ws_channel_tools(), function ($tool) {
        return $tool['claude'] !== '';
    });
}

/**
 * The names of Claude's tools for the "write only through" rule, as
 * "a canvas, a live page, an agent question and a voice message". Pure.
 *
 * @return string
 */
function ws_channel_tools_claude_names()
{
    $names = array_values(array_map(function ($tool) {
        return $tool['name'];
    }, ws_channel_tools_claude()));
    $last = array_pop($names);

    return ($names === array()) ? (string) $last : implode(', ', $names) . ' and ' . $last;
}

/**
 * The one line Claude's settings row gives what Claude makes in a channel,
 * translated. The labels are keys of the language file
 * (tests/workspace_channel_tool_list_test.php holds them to it).
 *
 * @return string
 */
function ws_channel_tools_card_line()
{
    $labels = array_values(array_map(function ($tool) {
        return lang($tool['label']);
    }, ws_channel_tools_claude()));

    return lang(array('string' => 'In the channel it is asked in, Claude also makes: {var:1|l}.', 'vars' => implode(', ', $labels)));
}

/**
 * The lines Claude's routine instructions give the channel's tools, one
 * rule after another. Pure.
 *
 * @return string
 */
function ws_channel_tools_claude_lines()
{
    return implode("\n", array_values(array_map(function ($tool) {
        return $tool['claude'];
    }, ws_channel_tools_claude())));
}

/**
 * The lines a channel agent's instructions give the channel's tools, one
 * rule after another. Pure.
 *
 * @return string[]
 */
function ws_channel_tools_agents_lines()
{
    $lines = array();

    foreach (ws_channel_tools() as $tool) {
        if ($tool['agents'] !== '') {
            $lines = array_merge($lines, explode("\n", $tool['agents']));
        }
    }

    return $lines;
}

/**
 * Why Claude may not write in a channel with its own key: '' when it may,
 * no_request when it holds no request there, parent when a message it
 * answers is not the message of a request it holds there. Pure.
 *
 * @param int[]    $message_ids the messages of the requests Claude is working on in the channel
 * @param int|null $parent_id   the message the write answers, null for a write that answers none (an edit)
 * @return string '' | no_request | parent
 */
function ws_claude_write_hold_rule($message_ids, $parent_id)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if ($message_ids === array()) {
        return 'no_request';
    }

    if (($parent_id !== null) && !in_array((int) $parent_id, $message_ids, true)) {
        return 'parent';
    }

    return '';
}

/**
 * The application agent that may make a canvas or a live page in a channel:
 * its row among those that reach the channel (ws_agent_reach_rows()), so an
 * agent woken in a discussion through the channel it is about may answer
 * there with what it makes. Pure.
 *
 * @param array[] $rows   ws_agent_reach_rows(): id, kind, app_id, handle
 * @param int     $app_id the calling application, 0 for none
 * @return array|null id, kind, handle
 */
function ws_channel_tools_agent_of($rows, $app_id)
{
    if ((int) $app_id <= 0) {
        return null;
    }

    foreach ((array) $rows as $row) {
        if (((string) ($row['kind'] ?? '') === 'app') && ((int) ($row['app_id'] ?? 0) === (int) $app_id)) {
            return array('id' => (int) $row['id'], 'kind' => 'app', 'handle' => (string) $row['handle']);
        }
    }

    return null;
}
