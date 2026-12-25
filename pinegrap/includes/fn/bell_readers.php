<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who reads a bell line addressed to the person who made something: that
 * person while their account can still sign in, and once it cannot (deleted,
 * switched off, or of a role that no longer opens the screen), everybody
 * whose role opens it, so that an answer or a held publish is not told to
 * nobody. Loaded where it is needed.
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
 * The readers among the accounts read. Pure.
 *
 * @param int[]   $people the ones the line is meant for, in order
 * @param array[] $rows   user_id, user_role, user_disabled_at
 * @param int     $role   the highest role number that opens the screen
 * @return int[] the people who can read it, else everybody who can
 */
function pg_bell_readers_pick($people, $rows, $role)
{
    $able = array();

    foreach ((array) $rows as $row) {
        if (((int) $row['user_role'] <= (int) $role) && ((int) ($row['user_disabled_at'] ?? 0) === 0)) {
            $able[] = (int) $row['user_id'];
        }
    }

    $kept = array_values(array_intersect(array_unique(array_map('intval', (array) $people)), $able));

    return $kept ? $kept : $able;
}

/**
 * The user ids a bell line goes to.
 *
 * @param int[] $people the ones the line is meant for
 * @param int   $role   the highest role number that opens the screen
 * @return int[]
 */
function pg_bell_readers($people, $role)
{
    $rows = db_items("SELECT user_id, user_role" . (pg_user_has_disabled_at() ? ', user_disabled_at' : '') . "
        FROM user WHERE user_role <= " . (int) $role . pg_user_enabled_sql() . " ORDER BY user_id");

    return pg_bell_readers_pick($people, $rows, $role);
}
