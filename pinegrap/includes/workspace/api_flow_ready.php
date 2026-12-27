<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - GET /workspace/flow-templates over the external API: the ready
 * setups and the flow templates as one list (flow_ready.php), searched, by
 * area and a page at a time. Loaded by the call that lists them
 * (ws_api_flow_templates_list()), not with the module's other routes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ready.php');

/**
 * What the caller was granted, before its owner's rights and the modules
 * switched on narrow it: a connection by what was consented to, a key by its
 * own list.
 *
 * @return string[]
 */
function ws_api_flow_ready_granted()
{
    $device = api_current_device();
    $stored = is_array($device)
        ? db_value("SELECT scopes FROM api_devices WHERE id = '" . (int) $device['id'] . "'")
        : db_value("SELECT scopes FROM api_apps WHERE id = '" . (int) (api_current_app()['id'] ?? 0) . "'");
    $granted = array_map('strval', (array) json_decode((string) $stored, true));

    // Not api_scopes_expand(): it knows no permission of a module that is off.
    return array_merge($granted, str_replace(':write', ':read', $granted));
}

/**
 * Ready setups and templates as one list, a page at a time: whole with
 * their boxes, or with view short without them.
 *
 * @param array $viewer
 * @param array $params view, kind, area, category, search, key, limit, cursor
 */
function ws_api_flow_ready_list($viewer, $params)
{
    $from = 0;

    if ((string) ($params['cursor'] ?? '') !== '') {
        $cursor = api_cursor_decode($params['cursor']);

        if ($cursor === null) {
            api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');
        }

        $from = max(0, (int) $cursor['i']);
    }

    $entries = ws_api_as_owner(function () use ($viewer, $params) {
        return ws_flow_ready_for($viewer, (string) ($params['kind'] ?? ''), ws_change_reader_scopes(), ws_api_flow_ready_granted());
    });
    $entries = array_values(array_filter(ws_flow_ready_only($entries, (string) ($params['area'] ?? ''), (string) ($params['search'] ?? '')), function ($entry) use ($params) {
        return in_array((string) ($params['key'] ?? ''), array('', $entry['key']), true)
            && in_array((string) ($params['category'] ?? ''), array('', (string) ($entry['row']['category'] ?? '')), true);
    }));
    $limit = max(1, min(100, (int) ($params['limit'] ?? 25)));
    $short = ((string) ($params['view'] ?? '') === 'short');
    $rows = array_map(function ($entry) use ($short) {
        return ws_api_flow_ready_present($entry, $short);
    }, array_slice($entries, $from, $limit));
    $next = $from + $limit;

    api_ok_list($rows, $limit, ($next < count($entries)) ? api_cursor_encode($next, $next) : null, count($entries));
}

/**
 * The templates GET /workspace/flow-templates was asked for: the one of key,
 * those of category, or all when neither is sent. Pure.
 *
 * @param array[] $templates ws_flow_templates_for() rows
 * @param array   $params    key and category
 * @return array[]
 */
function ws_api_flow_templates_only($templates, $params)
{
    $key = (string) ($params['key'] ?? '');
    $category = (string) ($params['category'] ?? '');

    return array_values(array_filter((array) $templates, function ($template) use ($key, $category) {
        return ($key === '' || (string) $template['key'] === $key)
            && ($category === '' || (string) $template['category'] === $category);
    }));
}

// An entry of the one list (flow_ready.php) in the shape a template has. A
// setup has no group, no settings by type and nobody's own copy: what it
// asks stands in asks, and url opens it.
function ws_api_flow_ready_present($entry, $short)
{
    $setup = ($entry['kind'] === 'setup');
    $row = $setup ? array('key' => $entry['key'], 'category' => '', 'title' => $entry['title'], 'help' => $entry['help'],
        'start' => (strpos($entry['start'], 'event:') === 0) ? 'event' : $entry['start'],
        'boxes' => 1 + ws_flow_ready_steps($entry['row']['steps']), 'threads' => 0, 'settings' => array(), 'graph' => ws_flow_graph_normalize(array()), 'usable' => $entry['usable'],
        'unusable_code' => $entry['unusable_code'], 'unusable_reason' => $entry['unusable_reason']) : $entry['row'];

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

    $out = ws_api_flow_template_present($row);

    // Laid, it also has the boxes that read its record and hold its condition.
    if ($setup) {
        $graph = $entry['graph'];
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $out = array_merge($out, is_array($graph)
            ? array('graph' => ws_api_flow_graph_present($graph, true), 'boxes' => count($graph['nodes']), 'threads' => count(ws_flow_template_threads($graph)))
            : array('graph' => null));
    }

    $said = array('kind' => $entry['kind'], 'area' => $entry['area'], 'asks' => $entry['asks'], 'url' => $setup ? ws_flow_ready_url($entry) : null);

    return array_merge($out, $said, $short ? array('graph' => null, 'roles' => array(), 'places' => array()) : array());
}
