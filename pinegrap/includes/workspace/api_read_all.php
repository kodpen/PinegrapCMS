<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace external API - "Mark all as read" of the Workspace list
 * (ws_read_all()): every channel, discussion, direct message and talk with
 * an assistant of the person marked read up to its newest message in one
 * call. The person's own answer, from their
 * team devices session only, so no MCP tool.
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
 * The route of this file, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_read_all_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.channels.read_all',
            'method'      => 'POST',
            'path'        => '/workspace/channels/read-all',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_channels_read_all',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => array('marked' => 'integer'),
            'summary'     => 'Mark all as read',
            'description' => 'Marks read every channel, discussion, direct message and talk with an assistant the person is in, muted ones too, and every channel holding a notification of theirs not read yet, joined or not, each up to its newest message, the way Mark all as read in the Workspace list does: unread and notices fall to 0 on each (GET /workspace/sync brings the list again) and the notifications of those messages are read. Archived channels and mailbox rooms are left alone; direct messages and talks with an assistant are read like the rest; nobody is told and no read receipt is sent. marked is how many conversations were marked. Only a team devices session (a Bearer token from POST /auth/login) may: an application key and an OAuth connection are refused with 403 forbidden.',
            'params'      => array(),
        ),
    );
}

function ws_api_channels_read_all($params)
{
    $viewer = ws_api_viewer();

    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can mark everything read; an application key or an OAuth connection cannot do it for them.'));

    // The route is the person's own session only (checked above), so it
    // opens the reads of their direct messages and talks with an assistant,
    // which ws_can_read_channel() otherwise refuses over the API.
    ws_api_direct_reads_open();
    ws_talk_api_reach(true);

    api_dry_run_stop('read', 'workspace_channels', array('user_id' => (int) $viewer['id']));

    api_ok(array('marked' => (int) ws_read_all($viewer)));
}
