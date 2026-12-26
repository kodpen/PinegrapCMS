<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what is left of the day's Pinegrap AI tokens in the external
 * API and MCP: the figures Pinegrap AI itself reads with read_ai_allowance
 * (ai_allowance.php), the licence card's own.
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
function ws_ai_allowance_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.ai_allowance.get',
            'method'      => 'GET',
            'path'        => '/workspace/ai-allowance',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_ai_allowance_get',
            'returns'     => 'WorkspaceAiAllowance',
            'summary'     => 'What is left of today\'s Pinegrap AI allowance',
            'description' => 'The Pinegrap AI tokens the site\'s licence has used today and has left, as the licence card of the account menu shows them: known, used, limit (0: no daily limit), left and percent_left (null with no limit), resets_at and counted_at. Every site of the licence shares the allowance. known is false, and every other field null, while the site has not read today\'s figure: say so, never guess one.',
            'details'     => 'The figure is read again from Pinegrap AI when the kept one is older than a minute; when that fails, the last one of the same day is answered, with counted_at saying when it was read. The tokens are Pinegrap AI\'s only: what Claude or another assistant uses is not in them.',
            'params'      => array(),
        ),
    );
}

function ws_api_ai_allowance_get($params)
{
    ws_api_viewer();
    ws_ai_quota_refresh();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');
    api_ok(ws_api_ai_allowance_present(ws_ai_allowance_figures(pg_ai_quota(), time())));
}

/**
 * The allowance as the API gives it. Pure.
 *
 * @param array|null $figures ws_ai_allowance_figures()
 * @return array
 */
function ws_api_ai_allowance_present($figures)
{
    $known = is_array($figures);

    return array(
        'known'        => $known,
        'used'         => $known ? $figures['used'] : null,
        'limit'        => $known ? $figures['limit'] : null,
        'left'         => $known ? $figures['left'] : null,
        'percent_left' => $known ? $figures['percent_left'] : null,
        'resets_at'    => $known ? api_time($figures['resets_at']) : null,
        'counted_at'   => $known ? api_time($figures['checked']) : null,
    );
}

function ws_api_ai_allowance_schema()
{
    return array(
        'known'        => 'boolean',
        'used'         => 'integer?',
        'limit'        => 'integer?',
        'left'         => 'integer?',
        'percent_left' => 'integer?',
        'resets_at'    => 'datetime?',
        'counted_at'   => 'datetime?',
    );
}
