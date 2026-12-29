<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Data tables an erased account kept for itself. They go with the
 * account, as its own notes do (includes/fn/privacy_own_notes.php): the
 * table, its columns, its rows and the rows in its bin. A table of a
 * channel, one shared with somebody who is still there, and one the site
 * shows or writes stay.
 *
 * pg_privacy_own_tables_erase() is the ws_wtables entry of
 * pg_privacy_erase_tables(); the dry run and the erasure ask the same
 * condition.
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
 * The condition on ws_wtables that matches the tables only these accounts
 * open (pure); one in the bin counts too. A share counts while its channel or
 * its person is still there; one account of the person sharing with another
 * of theirs does not count.
 *
 * @param array    $user_ids
 * @param string[] $home_kinds the kinds of channel a table may belong to,
 *                             empty when ws_wtables.channel_id is not there
 * @param string[] $site       the site access columns (site_view ...)
 * @return string '' when there is no account
 */
function pg_privacy_own_tables_where(array $user_ids, array $home_kinds, array $site)
{
    $ids = array();

    foreach ($user_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    if (!$ids) {
        return '';
    }

    $in = implode(',', $ids);
    $where = "ws_wtables.user_id IN (" . $in . ")";

    if ($home_kinds) {
        $where .= "
        AND NOT EXISTS (SELECT 1 FROM ws_channels h WHERE h.id = ws_wtables.channel_id AND h.kind IN ('" . implode("', '", $home_kinds) . "'))";
    }

    foreach ($site as $column) {
        $where .= " AND ws_wtables." . $column . " = 0";
    }

    return $where . "
        AND NOT EXISTS (SELECT 1 FROM ws_wtable_shares s WHERE s.table_id = ws_wtables.id
            AND ((s.target_type = 'channel' AND EXISTS (SELECT 1 FROM ws_channels c WHERE c.id = s.target_id))
                OR (s.target_type = 'user' AND s.target_id NOT IN (" . $in . ") AND EXISTS (SELECT 1 FROM user u WHERE u.user_id = s.target_id))))";
}

/**
 * The same condition for this site; '' when it has no Data tables.
 *
 * @param array $user_ids
 * @return string
 */
function _pg_privacy_own_tables_here(array $user_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    if (!pg_user_ws_load() || !ws_wtables_ready()) {
        return '';
    }

    $site = array();

    if (pg_data_site_ready()) {
        foreach (array_keys(pg_data_site_actions()) as $action) {
            $site[] = 'site_' . $action;
        }
    }

    return pg_privacy_own_tables_where($user_ids, ws_wtable_home_ready() ? ws_wtable_home_kinds() : array(), $site);
}

/**
 * Counts the tables that go with the accounts, and deletes them when the
 * erasure runs.
 *
 * @param array $user_ids
 * @param bool  $apply
 * @return int how many tables
 */
function pg_privacy_own_tables_erase(array $user_ids, $apply)
{
    $where = _pg_privacy_own_tables_here($user_ids);

    if ($where === '') {
        return 0;
    }

    if (!$apply) {
        return (int) db_value("SELECT COUNT(*) FROM ws_wtables WHERE " . $where);
    }

    $tables = array_map('intval', (array) db_values("SELECT id FROM ws_wtables WHERE " . $where . " ORDER BY id"));

    foreach ($tables as $table_id) {
        ws_wtable_delete_final($table_id);
    }

    return count($tables);
}
