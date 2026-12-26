<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Data table that gets a new owner because the account of its owner is
 * deleted, or was: the one write that decides who has it, the Site Log line
 * and the line in the new owner's bell. A table that belongs to a channel is
 * the channel's and is never handed over.
 *
 * Loaded where a table is handed over (includes/fn/user_tables_left.php), not
 * with the module.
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
 * Whether a person has room for so many more tables of their own. A table in
 * the bin counts, as it does for a new one.
 *
 * @param int $user_id
 * @param int $count
 * @return bool
 */
function ws_wtable_take_room($user_id, $count)
{
    return ((int) $count <= 0)
        || ws_wtable_limit_allows('tables', (int) db_value("SELECT COUNT(*) FROM ws_wtables WHERE " . ws_wtable_own_sql((int) $user_id)) + (int) $count - 1);
}

/**
 * Gives tables to a new owner. One write a table decides it: it still belongs
 * to the owner it was read with, to no channel, and is not in the bin, so of
 * two people handing the same one over at once one does. Its columns, rows,
 * views, files and shares stay; only a share with the new owner goes, who
 * needs none.
 *
 * @param array[] $tables     ws_wtables rows with id, name, user_id
 * @param int     $to         the new owner
 * @param int     $by         who hands them over
 * @param string  $owner_name the name of who had them, '' when it is not known
 * @param string  $log_as     the user name the Site Log names
 * @return int[] the ids handed over
 */
function ws_wtables_take(array $tables, $to, $by, $owner_name, $log_as)
{
    $taken = array();
    $names = array();

    foreach ($tables as $table) {
        $id = (int) $table['id'];

        db("UPDATE ws_wtables SET user_id = '" . (int) $to . "' WHERE id = '" . $id . "' AND " . ws_wtable_own_sql((int) $table['user_id']) . " AND deleted_at = 0");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        db("DELETE FROM ws_wtable_shares WHERE table_id = '" . $id . "' AND target_type = 'user' AND target_id = '" . (int) $to . "'");

        log_activity(lang(array('string' => 'workspace table ({var:1}) was taken over; its owner was {var:2}', 'vars' => array($table['name'], ($owner_name !== '') ? $owner_name : lang('Deleted account')))), $log_as);

        $taken[] = $id;
        $names[] = (string) $table['name'];
    }

    if ($names && ((int) $to !== (int) $by)) {
        ws_wtables_take_tell((int) $to, (int) $by, $names);
    }

    return $taken;
}

/**
 * The sentence beside the new owner's line: the tables by name. Pure.
 *
 * @param string[] $names
 * @return string
 */
function ws_wtables_take_text(array $names)
{
    $quoted = array_map(function ($name) {
        return '“' . $name . '”';
    }, $names);

    return (count($quoted) === 1)
        ? lang(array('string' => 'Table {var:1} is yours now.', 'vars' => $quoted[0]))
        : lang(array('string' => 'These tables are yours now: {var:1}', 'vars' => implode(', ', $quoted)));
}

/**
 * One line in the new owner's inbox and bell for all tables handed over
 * together; its sentence is kept beside it, as for a table shared
 * (ws_wtable_share_tell()). Nobody else is told.
 *
 * @param int      $to
 * @param int      $by
 * @param string[] $names
 * @return int the inbox row
 */
function ws_wtables_take_tell($to, $by, array $names)
{
    $inbox_id = ws_notify($to, 'wtable_taken', array('channel_id' => 0, 'message_id' => 0, 'actor_id' => $by, 'separate' => true));

    if (($inbox_id > 0) && function_exists('ws_scheduled_chains_ready') && ws_scheduled_chains_ready()) {
        db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
            VALUES ('" . (int) $inbox_id . "', 0, '" . e(mb_substr(ws_wtables_take_text($names), 0, 1000)) . "', '" . time() . "')");
    }

    return $inbox_id;
}
