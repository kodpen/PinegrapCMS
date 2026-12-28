<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace external API - "Remove preview" on the person's own message
 * (ws_link_preview_remove()): the link preview card under it taken away for
 * everyone. The writer's own change to their message, from their team
 * devices session only, so no MCP tool.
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
function ws_link_preview_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.messages.link_preview.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/messages/{id}/link-preview/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_messages_link_preview_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceMessage',
            'summary'     => 'Remove a message\'s link preview',
            'description' => 'Takes the link preview card away from one of the person\'s own messages for everyone, the way Remove preview in the message menu does: link_preview becomes null and the same address is not read again (an edit to another address is). Only the writer, while the message stands and carries a card: can_remove on link_preview says so, and anything else is 403 forbidden. The answer is the message as every read now gives it; changed_since and GET /workspace/sync bring it to every reader\'s devices. Refusals: 404 for a message the person cannot read or a deleted one; 422 for one in an earlier version of the conversation. Only a team devices session (a Bearer token from POST /auth/login) may: an application key and an OAuth connection are refused with 403 forbidden.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),
    );
}

function ws_api_messages_link_preview_delete($params)
{
    $viewer = ws_api_viewer();
    $message = ws_api_message_or_404($viewer, $params['id']);

    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can remove a preview from their message; an application key or an OAuth connection cannot do it for them.'));

    $cards = ws_link_preview_cards_map(array((int) $message['id']));

    if (!ws_link_preview_can_remove($viewer, $message, !empty($cards))) {
        api_fail(403, 'forbidden', lang('Only the person who wrote the message can remove its preview.'));
    }

    api_dry_run_stop('deleted', 'workspace_link_preview', array('message_id' => (int) $message['id']));

    $result = ws_link_preview_remove($viewer, $message);

    if (!$result['ok']) {
        api_fail(403, 'forbidden', $result['error']);
    }

    $row = ws_message((int) $message['id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    api_ok(ws_api_message_present($viewer, $row, ws_refs_resolve($viewer, ws_tokens($row['body']))));
}
