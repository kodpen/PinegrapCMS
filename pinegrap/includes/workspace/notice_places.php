<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - where a notification is counted in the Workspace list of the
 * main menu: a channel's unread notification lines (ws_inbox rows with a
 * channel) on that channel's row, a discussion's on the discussion's row when
 * the reader's "My discussions" lists it, else on its parent channel's row.
 * The sum of what was placed is the count the list and the menu show.
 *
 * The bell is not changed by this: ws_inbox_unread_count() keeps counting
 * every line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/**
 * The reader's unread notification lines that belong to a channel, counted
 * per channel (a discussion is a channel of its own).
 *
 * @param int $user_id
 * @return int[] channel id => count
 */
function ws_notice_lines($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT channel_id, COUNT(*) AS lines_count
        FROM ws_inbox
        WHERE user_id = '" . $user_id . "' AND read_at = 0 AND channel_id > 0
        GROUP BY channel_id") as $row) {
        $out[(int) $row['channel_id']] = (int) $row['lines_count'];
    }

    return $out;
}

/**
 * Places the counted lines on the rows the list draws. A line of a channel
 * row counts there; one of a discussion row there; one of a discussion the
 * list does not draw, on its parent's row when the list draws that; any
 * other line has no place and is left out.
 *
 * @param array $lines   ws_notice_lines(): channel id => count
 * @param array $channels the list's channel rows (each with 'id')
 * @param array $threads  the list's discussion rows (each with 'id')
 * @param array $parents  discussion id => parent channel id, for the
 *                        discussions the list does not draw
 * @return array 'channels' (id => count), 'threads' (id => count), 'sum'
 */
function ws_notice_places(array $lines, array $channels, array $threads, array $parents)
{
    $channel_ids = array();
    $thread_ids = array();

    foreach ($channels as $row) {
        $channel_ids[(int) ($row['id'] ?? 0)] = true;
    }

    foreach ($threads as $row) {
        $thread_ids[(int) ($row['id'] ?? 0)] = true;
    }

    $out = array('channels' => array(), 'threads' => array(), 'sum' => 0);

    foreach ($lines as $id => $count) {
        $id = (int) $id;
        $count = (int) $count;

        if (($id <= 0) || ($count <= 0)) {
            continue;
        }

        if (isset($channel_ids[$id])) {
            $out['channels'][$id] = ($out['channels'][$id] ?? 0) + $count;
        } elseif (isset($thread_ids[$id])) {
            $out['threads'][$id] = ($out['threads'][$id] ?? 0) + $count;
        } elseif (isset($parents[$id]) && isset($channel_ids[(int) $parents[$id]]) && ((int) $parents[$id] > 0)) {
            $parent = (int) $parents[$id];
            $out['channels'][$parent] = ($out['channels'][$parent] ?? 0) + $count;
        } else {
            continue;
        }

        $out['sum'] += $count;
    }

    return $out;
}

/**
 * The list's channel and discussion rows with 'notices' on every row (0 when
 * none) and their sum. The parents are read only for the lines whose channel
 * is neither a channel row nor a discussion row, in one query.
 *
 * @param array $viewer   ws_viewer()
 * @param array $channels ws_channels_for()
 * @param array $threads  ws_threads_for()
 * @return array 'channels', 'threads', 'sum'
 */
function ws_notice_apply($viewer, array $channels, array $threads)
{
    $lines = empty($viewer['member']) ? array() : ws_notice_lines((int) ($viewer['id'] ?? 0));
    $parents = array();

    if (!empty($lines)) {
        $known = array();

        foreach (array_merge($channels, $threads) as $row) {
            $known[(int) ($row['id'] ?? 0)] = true;
        }

        $missing = array();

        foreach (array_keys($lines) as $id) {
            if (!isset($known[(int) $id])) {
                $missing[] = (int) $id;
            }
        }

        if (!empty($missing) && ws_threads_ready()) {
            foreach ((array) db_items("SELECT channel_id, parent_channel_id FROM ws_threads
                WHERE channel_id IN (" . implode(',', $missing) . ")") as $row) {
                $parents[(int) $row['channel_id']] = (int) $row['parent_channel_id'];
            }
        }
    }

    $places = ws_notice_places($lines, $channels, $threads, $parents);

    foreach ($channels as $i => $row) {
        $channels[$i]['notices'] = $places['channels'][(int) ($row['id'] ?? 0)] ?? 0;
    }

    foreach ($threads as $i => $row) {
        $threads[$i]['notices'] = $places['threads'][(int) ($row['id'] ?? 0)] ?? 0;
    }

    return array('channels' => $channels, 'threads' => $threads, 'sum' => (int) $places['sum']);
}

/**
 * The sum of the reader's placed notifications, for a page that draws no
 * list: one COUNT(*). A line counts when its channel, or for a discussion the
 * channel it is about, is not archived, is not a mailbox room, and is public
 * or has the reader as a member - the channels ws_channels_for() gives.
 *
 * @param int $user_id
 * @return int
 */
function ws_notice_count($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;

    if (isset($cache[$user_id])) {
        return $cache[$user_id];
    }

    if (($user_id <= 0) || !ws_ready()) {
        return $cache[$user_id] = 0;
    }

    // Without discussions every line's channel is its own place.
    $place = ws_threads_ready()
        ? "INNER JOIN ws_channels c ON c.id = i.channel_id
        LEFT JOIN ws_threads t ON c.kind = 'thread' AND t.channel_id = c.id
        INNER JOIN ws_channels p ON p.id = IF(c.kind = 'thread', t.parent_channel_id, c.id)"
        : "INNER JOIN ws_channels p ON p.id = i.channel_id";

    $cache[$user_id] = (int) db_value("SELECT COUNT(*) FROM ws_inbox i
        " . $place . "
        LEFT JOIN ws_channel_members m ON m.channel_id = p.id AND m.user_id = '" . $user_id . "'
        WHERE i.user_id = '" . $user_id . "' AND i.read_at = 0 AND i.channel_id > 0
        AND p.archived_at = 0 AND p.kind NOT IN ('thread', 'mailbox', 'direct')
        AND (p.kind = 'public' OR m.user_id IS NOT NULL)");

    return $cache[$user_id];
}
