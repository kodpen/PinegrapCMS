<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes the rights of a user on folders (aclfolder) so that a write the
 * database refuses leaves the rights the user had: a row that is there is
 * updated, one that is missing is added, and what goes is deleted last. The
 * table has no row id and no unique key, so a folder with two rows of one
 * user is left with one.
 *
 * Loaded by the screen or the job that writes such a right.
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
 * Gives a user one right on one folder in place of what the user has there.
 *
 * @param int    $user_id
 * @param int    $folder_id
 * @param int    $rights 1 view, 2 edit
 * @param string $end    the day the right ends (Y-m-d), '' for never
 * @return bool false when the database refused; the right is as it was
 */
function pg_folder_right_write($user_id, $folder_id, $rights, $end = '')
{
    $where = "(aclfolder_user = '" . (int) $user_id . "') AND (aclfolder_folder = '" . (int) $folder_id . "')";
    $rows = (int) db_value("SELECT COUNT(*) FROM aclfolder WHERE " . $where);

    if (!$rows) {
        return (bool) db_q("INSERT INTO aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights, expiration_date) VALUES (?, ?, ?, ?)",
            array((string) (int) $user_id, (string) (int) $folder_id, (string) (int) $rights, (string) $end));
    }

    if (!db_q("UPDATE aclfolder SET aclfolder_rights = ?, expiration_date = ? WHERE " . $where, array((string) (int) $rights, (string) $end))) {
        return false;
    }

    // Both say the same by now, so either may go.
    return ($rows === 1) || (bool) db_q("DELETE FROM aclfolder WHERE " . $where . " LIMIT " . ($rows - 1));
}

/**
 * Puts these rights in place of all a user has, but for the rows $kept_sql
 * leaves out.
 *
 * @param int    $user_id
 * @param array  $rights   folder id => array(rights, end)
 * @param string $kept_sql ' AND …' that leaves out the rows to keep
 * @return bool false when the database refused; no right was taken away
 */
function pg_folder_rights_replace($user_id, $rights, $kept_sql = '')
{
    $where = "(aclfolder_user = '" . (int) $user_id . "')" . $kept_sql;
    $held = array();
    $add = array();
    $change = array();

    foreach ((array) db_items("SELECT aclfolder_folder, aclfolder_rights AS rights, expiration_date FROM aclfolder WHERE " . $where) as $row) {
        $held[(int) $row['aclfolder_folder']][] = array((int) $row['rights'], str_replace('0000-00-00', '', (string) $row['expiration_date']));
    }

    foreach ($rights as $folder_id => $right) {
        $right = array((int) $right[0], str_replace('0000-00-00', '', (string) $right[1]));

        if (!isset($held[$folder_id])) {
            $add[] = "('" . (int) $user_id . "', '" . (int) $folder_id . "', '" . $right[0] . "', '" . e($right[1]) . "')";
        } elseif (count(array_keys($held[$folder_id], $right, true)) < count($held[$folder_id])) {
            $change[$right[0] . ' ' . $right[1]][] = (int) $folder_id;
        }
    }

    // One statement, so that all the new rows are there or none.
    if ($add && !db_q("INSERT INTO aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights, expiration_date) VALUES " . implode(', ', $add))) {
        return false;
    }

    foreach ($change as $right => $folder_ids) {
        list($level, $end) = explode(' ', $right, 2);

        if (!db_q("UPDATE aclfolder SET aclfolder_rights = ?, expiration_date = ? WHERE " . $where . " AND (aclfolder_folder IN (" . implode(',', $folder_ids) . "))", array($level, $end))) {
            return false;
        }
    }

    foreach (array_intersect_key($held, $rights) as $folder_id => $rows) {
        if ((count($rows) > 1) && !db_q("DELETE FROM aclfolder WHERE " . $where . " AND (aclfolder_folder = '" . $folder_id . "') LIMIT " . (count($rows) - 1))) {
            return false;
        }
    }

    // Folders that are gone.
    $gone = array_keys(array_diff_key($held, $rights));

    return !$gone || (bool) db_q("DELETE FROM aclfolder WHERE " . $where . " AND (aclfolder_folder IN (" . implode(',', $gone) . "))");
}
