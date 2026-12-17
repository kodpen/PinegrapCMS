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
