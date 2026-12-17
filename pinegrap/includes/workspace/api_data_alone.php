<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Data tables in the external API on a site whose Workspace is off.
 *
 * Data tables are on at every site whose database holds their tables
 * (pg_data_enabled()), so their routes, objects and row events must not go
 * dark with the Workspace's switch: a key holding workspace:read or
 * workspace:write keeps reaching /workspace/tables… whichever way the switch
 * is set. With the Workspace on, includes/workspace/api.php contributes
 * everything, tables included; with it off, includes/api/modules.php loads
 * this file instead, which contributes only the tables' part of the same
 * declarations. The rows are picked from the Workspace's own lists, never
 * copied, so ids, paths, scopes and handlers stay one declaration, and the
 * MCP server, which reads api_schema(), offers the same tools.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

/**
 * The id prefixes of the table routes: tables (the bin, import, export and
 * card included), columns, rows and shares.
 *
 * @return array
 */
function ws_data_alone_route_prefixes()
{
    return array('workspace.tables.', 'workspace.table_columns.', 'workspace.table_rows.', 'workspace.table_shares.');
}

/**
 * The table routes among route rows (pure).
 *
 * @param array $routes
 * @return array
 */
function ws_data_alone_pick_routes($routes)
{
    $out = array();

    foreach ($routes as $route) {
        $id = isset($route['id']) ? (string) $route['id'] : '';

        foreach (ws_data_alone_route_prefixes() as $prefix) {
            if (strpos($id, $prefix) === 0) {
                $out[] = $route;
                break;
            }
        }
    }

    return $out;
}

/**
 * The table events among webhook events (pure): workspace.wtable.*, the
 * rows' changes.
 *
 * @param array $events name => line
 * @return array
 */
function ws_data_alone_pick_events($events)
{
    $out = array();

    foreach ($events as $name => $line) {
        if (strpos((string) $name, 'workspace.wtable.') === 0) {
            $out[$name] = $line;
        }
    }

    return $out;
}

/**
 * The table objects among OpenAPI objects (pure): WorkspaceTable* and
 * WorkspaceDeletedTable, the bin's line.
 *
 * @param array $objects name => declaring function
 * @return array
 */
function ws_data_alone_pick_objects($objects)
{
    $out = array();

    foreach ($objects as $name => $declare) {
        if ((strpos((string) $name, 'WorkspaceTable') === 0) || ((string) $name === 'WorkspaceDeletedTable')) {
            $out[$name] = $declare;
        }
    }

    return $out;
}

/**
 * The route rows.
 *
 * @return array
 */
function ws_data_alone_api_routes()
{
    return ws_data_alone_pick_routes(ws_api_routes());
}

/**
 * The events an application may subscribe to.
 *
 * @return array
 */
function ws_data_alone_webhook_events()
{
    return ws_data_alone_pick_events(ws_webhook_events());
}

/**
 * The read scope of each of those events (api_webhook_event_scopes()).
 *
 * @return array
 */
function ws_data_alone_webhook_event_scopes()
{
    return ws_data_alone_pick_events(ws_webhook_event_scopes());
}

/**
 * The object names a return or a field type holds (pure): "WorkspaceFlow?"
 * and "WorkspaceTableRow[]" name WorkspaceFlow and WorkspaceTableRow; a
 * shape (name => type) names what its types name.
 *
 * @param mixed $type
 * @return array names
 */
function ws_data_alone_named_objects($type)
{
    if (is_array($type)) {
        $out = array();

        foreach ($type as $part) {
            $out = array_merge($out, ws_data_alone_named_objects($part));
        }

        return array_values(array_unique($out));
    }

    return (is_string($type) && preg_match('/^(Workspace[A-Za-z]+)/', $type, $m)) ? array($m[1]) : array();
}

/**
 * The objects the routes return: the tables' own, and every object they or
 * a route of theirs name (the draft flow POST /workspace/tables/{id}/flow
 * makes), so the OpenAPI document holds each with the flows module off too.
 *
 * @return array
 */
function ws_data_alone_openapi_objects()
{
    $all = ws_openapi_objects();
    $out = ws_data_alone_pick_objects($all);
    $todo = array();

    foreach (ws_data_alone_api_routes() as $route) {
        $todo = array_merge($todo, ws_data_alone_named_objects($route['returns'] ?? null));
    }

    $todo = array_merge($todo, array_keys($out));
    $seen = array();

    while ($todo) {
        $name = array_shift($todo);

        if (isset($seen[$name]) || !isset($all[$name])) {
            continue;
        }

        $seen[$name] = true;
        $out[$name] = $all[$name];
        $todo = array_merge($todo, ws_data_alone_named_objects(call_user_func($all[$name])));
    }

    return $out;
}

/**
 * The permission row on the Application Access screen: the Workspace's own
 * scopes, which the table routes ask. The flows module, merged before this
 * one while flows run (api_flows_alone.php), asks the same scopes and its
 * row, read first, names the tables too.
 *
 * @return array
 */
function ws_data_alone_scope_groups()
{
    return array(
        'workspace' => array(
            'label'       => lang('Data tables'),
            'description' => lang('Tables, their columns, rows and shares'),
            'icon'        => 'bi-table',
            'read'        => 'workspace:read',
            'write'       => 'workspace:write',
        ),
    );
}

/**
 * Which of the scopes an application owner may delegate: the Workspace's
 * own ceiling (a member of the team, as pg_data_user_may()), kept to the two
 * scopes the table routes ask.
 *
 * @param array $owner
 * @return array
 */
function ws_data_alone_owner_scopes($owner)
{
    return array_values(array_intersect(ws_owner_scopes($owner), array('workspace:read', 'workspace:write')));
}
