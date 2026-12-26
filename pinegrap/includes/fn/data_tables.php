<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Data tables outside the Workspace switch.
 *
 * Data tables are kept by the Workspace module's files
 * (includes/workspace/wtables.php, wtable_rows.php, wtable_shares.php), but
 * they are on at every site whose database holds their four tables, whether
 * or not the Workspace is switched on: they have no switch of their own, and
 * who may reach one is decided by the team's rights and the table's own
 * shares. This is the gate the places outside the module ask before they
 * load it; ws_enabled() stays the gate of everything else in the Workspace.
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
 * The tables Data keeps its tables, columns, rows and shares in (2026.11.0,
 * step 11.0.110). Their ws_ names are kept for running sites.
 *
 * @return array table names
 */
function pg_data_tables()
{
    return array('ws_wtables', 'ws_wtable_columns', 'ws_wtable_rows', 'ws_wtable_shares');
}

/**
 * Are all of Data's tables there, asked of a schema reader? Pure, so the
 * rule is tested without a database.
 *
 * @param callable $has function (string $table): bool
 * @return bool
 */
function pg_data_tables_present($has)
{
    foreach (pg_data_tables() as $table) {
        if (!$has($table)) {
            return false;
        }
    }

    return true;
}

/**
 * Are Data tables on at this site? Yes once their tables are there; read from
 * the schema cache, so every panel page may ask it for nothing. The Data
 * screens, their actions, the API routes, the site widget and data_rows.php
 * ask it; ws_wtables_ready() answers with it.
 *
 * @return bool
 */
function pg_data_enabled()
{
    return function_exists('pg_schema_has') && pg_data_tables_present('pg_schema_has');
}

/**
 * May this person reach Data tables: Data is on at the site and they are a
 * member of the team (ws_rights(), which never asks the Workspace switch).
 * Roles 0-2 are members unless their Workspace profile leaves them out; a
 * role-3 user needs the Workspace right (manage_workspace). Which tables
 * they then reach is each table's own rule (ws_wtable_access()). Loads only
 * the Workspace's access file.
 *
 * @param array $user validate_user()
 * @return bool
 */
function pg_data_user_may($user)
{
    if (!is_array($user) || ((int) ($user['id'] ?? 0) <= 0) || !pg_data_enabled()) {
        return false;
    }

    // A role-3 user whose own row says no Workspace right is no member
    // (ws_rights()): answered without loading the access file.
    if (((int) ($user['role'] ?? 3) >= 3) && array_key_exists('manage_workspace', $user) && empty($user['manage_workspace'])) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

    return ws_ready() && !empty(ws_rights($user)['member']);
}

/**
 * The main menu's Data tables row (slot 31) for this person, or null: built
 * only for whom pg_data_user_may() lets in, so it shows with the Workspace
 * on or off. One screen (workspace_wtables.php), so no panel and no count.
 *
 * @param array $user validate_user()
 * @return array|null the row's fields for output_menu(), null for no row
 */
function pg_data_menu_row($user)
{
    if (!pg_data_user_may($user)) {
        return null;
    }

    return array(
        'id'          => 31,
        'href'        => 'workspace_wtables.php',
        'menu_icon'   => 'data',
        'color_class' => 'workspace-color',
        'title'       => 'Data tables',
    );
}

/**
 * The Data screen's own actions (workspace_wtables.php, its wt_action
 * posts) that answer on a site whose Workspace is off: tables, columns,
 * rows, the bin, shares, the site access and imports from a file. Refused off are the parts
 * that live in a channel: moving a table into a channel (table_home),
 * posting its card (card_post), a table from a note (import_note) and Run
 * from table (flow_from_table), whose task boxes need the Workspace. The
 * screen sends no ws_ panel action, so ws_action_switch_allows() is not
 * asked for it. Pure.
 *
 * @return string[]
 */
function ws_wtable_actions_without_workspace()
{
    return array(
        'table_create', 'table_update', 'table_delete', 'table_bulk_delete', 'table_restore', 'tables_left',
        'column_create', 'column_update', 'column_retype', 'column_delete', 'column_move',
        'row_move', 'row_save', 'row_delete', 'row_restore', 'bin_row_delete', 'row_status', 'row_cell',
        'share_set', 'share_remove', 'site_save',
        'import_read', 'import_write', 'import_cancel',
    );
}

/**
 * Whether the Workspace's switch lets one of the Data screen's actions
 * through: every action while it is on; with it off only
 * ws_wtable_actions_without_workspace(), where a share goes to a person
 * only (a share made with a channel earlier is still taken back) and a
 * file is read from an upload only, never from a channel's message. Pure.
 *
 * @param string $action       wt_action
 * @param array  $request      the posted fields
 * @param bool   $workspace_on ws_enabled()
 * @return bool
 */
function ws_wtable_action_switch_allows($action, $request, $workspace_on)
{
    if ($workspace_on) {
        return true;
    }

    if (!in_array((string) $action, ws_wtable_actions_without_workspace(), true)) {
        return false;
    }

    $request = is_array($request) ? $request : array();

    if ($action === 'share_set') {
        return strpos((string) ($request['target'] ?? ''), 'channel:') !== 0;
    }

    if ($action === 'import_read') {
        return (int) ($request['message'] ?? 0) <= 0;
    }

    return true;
}

/**
 * The problem lines a table's screen shows while the Workspace is off and
 * the table keeps a tie to a channel: it belongs to one, or it is shared
 * with channels. The tie is kept as it is and works again once the
 * Workspace is switched on. None while it is on. Pure.
 *
 * @param bool        $workspace_on   ws_enabled()
 * @param string|null $home           the name of the table's channel, null for none
 * @param int         $channel_shares how many channels it is shared with
 * @return string[] texts
 */
function ws_wtable_workspace_problems($workspace_on, $home, $channel_shares)
{
    if ($workspace_on) {
        return array();
    }

    $problems = array();

    if ($home !== null) {
        $problems[] = lang(array('string' => 'This table belongs to the channel {var:1}, which needs the Workspace, switched off on this site. It is kept as it is.', 'vars' => '#' . $home));
    }

    if ((int) $channel_shares === 1) {
        $problems[] = lang('Shared with a channel, which needs the Workspace, switched off on this site. You may still take the share back.');
    } elseif ((int) $channel_shares > 1) {
        $problems[] = lang(array('string' => 'Shared with {var:1} channels, which need the Workspace, switched off on this site. You may still take the shares back.', 'vars' => (int) $channel_shares));
    }

    return $problems;
}

/**
 * Whether the Workspace's switch lets one Data API call through, as
 * ws_wtable_action_switch_allows() does for the Data screen: every call
 * while it is on; with it off none that lives in a channel or needs the
 * Workspace: a table's card (workspace.tables.card), its move into or out of
 * a channel (workspace.tables.home), a draft flow of task boxes
 * (workspace.tables.flow), a new table in a channel or with its card, a
 * share with a channel, an import from a note. Pure.
 *
 * @param string $route_id     the route's id (api_schema())
 * @param array  $params       the call's fields
 * @param bool   $workspace_on ws_enabled()
 * @return bool
 */
function ws_wtable_api_switch_allows($route_id, $params, $workspace_on)
{
    if ($workspace_on) {
        return true;
    }

    $params = is_array($params) ? $params : array();

    switch ((string) $route_id) {
        case 'workspace.tables.card':
        case 'workspace.tables.home':
        case 'workspace.tables.flow':
            return false;
        case 'workspace.tables.create':
            return ((int) ($params['channel_id'] ?? 0) <= 0) && empty($params['card']);
        case 'workspace.tables.import':
            return (int) ($params['note_id'] ?? 0) <= 0;
        case 'workspace.table_shares.set':
            return (string) ($params['target_type'] ?? '') !== 'channel';
    }

    return true;
}
