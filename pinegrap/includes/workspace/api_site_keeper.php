<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's record in the external API, read
 * only (site_keeper.php).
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

/**
 * The route, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_site_keeper_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.site_keeper.get',
            'method'      => 'GET',
            'path'        => '/workspace/site-keeper',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_site_keeper_get',
            'returns'     => 'WorkspaceSiteKeeper',
            'summary'     => 'The Site keeper of the site',
            'description' => 'The one assistant that is given the site\'s daily duties: offered (whether this site can have one now), state (none, set_up, paused or ended), its assistant, share (the part of the day\'s allowance it may use, in percent) and when it was set up, allowed and ended. Every field but offered and state is null while state is none.',
            'details'     => 'For an administrator\'s own application or connection; an assistant\'s key is refused. A site has one keeper; ended is the last one it had. What the keeper is allowed and whom it reports to are not in the answer.',
            'params'      => array(),
            // No tool of an assistant until a site can have a keeper.
            'mcp'         => false,
        ),
    );
}

function ws_api_site_keeper_get($params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    $viewer = ws_api_viewer();

    // An assistant's key answers whoever writes in a channel, though its
    // owner is an administrator.
    if (ws_api_is_assistant() || !ws_site_keeper_may($viewer)) {
        api_fail(403, 'forbidden', lang('Only an administrator reads the Site keeper\'s record.'));
    }

    if (!ws_site_keeper_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    api_ok(ws_api_site_keeper_present(ws_site_keeper(), ws_site_keeper_offered()));
}

/**
 * The record as the API gives it.
 *
 * @param array|null $keeper  ws_site_keeper()
 * @param bool       $offered ws_site_keeper_offered()
 * @return array
 */
function ws_api_site_keeper_present($keeper, $offered)
{
    $is = is_array($keeper);
    $assistant = $is ? ws_assistant($keeper['assistant']) : null;

    return array(
        'offered'        => (bool) $offered,
        'state'          => $is ? $keeper['state'] : 'none',
        'assistant'      => $is ? $keeper['assistant'] : null,
        'assistant_name' => $assistant ? (string) $assistant['name'] : null,
        'share'          => $is ? $keeper['share'] : null,
        'created_at'     => $is ? api_time($keeper['created_at']) : null,
        'allowed_at'     => ($is && ($keeper['allowed_at'] > 0)) ? api_time($keeper['allowed_at']) : null,
        'ended_at'       => ($is && ($keeper['ended_at'] > 0)) ? api_time($keeper['ended_at']) : null,
    );
}

function ws_api_site_keeper_schema()
{
    return array(
        'offered'        => 'boolean',
        'state'          => 'string',
        'assistant'      => 'string?',
        'assistant_name' => 'string?',
        'share'          => 'integer?',
        'created_at'     => 'datetime?',
        'allowed_at'     => 'datetime?',
        'ended_at'       => 'datetime?',
    );
}
