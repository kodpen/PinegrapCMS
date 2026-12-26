<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the external API route an application agent reads the push
 * door's guide from with its own key (GET /workspace/agent-door); the text
 * itself is built in agent_door_guide.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_instructions.php');

/**
 * The push door guide's route, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_agent_door_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.agent_door.get',
            'method'      => 'GET',
            'path'        => '/workspace/agent-door',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_agent_door',
            'mcp'         => 'agent',
            'returns'     => 'WorkspaceAgentDoor',
            'summary'     => 'How a push door is set up for the calling agent',
            'description' => 'The calling agent\'s door (poll, webhook or routine), its address\'s host, its last knock, failures in a row and error, and one text that says how a push door is set up: the knock and its signature, a receiver, a listener, the secret, what the person enters and the check. Never the address\'s path or the secret. For an active application agent\'s own key only (Workspace Settings, Agents): any other caller 403 forbidden.',
            'params'      => array(),
        ),
    );
}

// What the push door guide's route returns.
function ws_api_agent_door_schema()
{
    return array(
        'door'         => 'string',
        'address_host' => 'string',
        'last_knock'   => 'integer',
        'failures'     => 'integer',
        'error'        => 'string',
        'text'         => 'string',
    );
}

function ws_api_agent_door($params)
{
    $agent = ws_api_agent_caller();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_guide.php');

    api_ok(ws_agent_door_guide_present($agent, ws_claude_api_base()));
}
