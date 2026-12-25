<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the links of a channel brought back from the archive.
 *
 * An archived channel lets no guest in and answers none of its share links.
 * Back from the archive, a guest whose share was not ended and whose link has
 * not expired would come in again, and an open share link of one of its items
 * (or of its board) would answer again. ws_channel_archive() asks here which
 * those are and ends them with the bring-back, unless somebody who may share
 * the channel with a guest keeps them. The panel shows them in a window first
 * (assets/js/workspace_channel_back.js); the API ends them by default and
 * names them in a dry run.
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
 * What would work again once an archived channel is back, and whether this
 * person may keep it.
 *
 * @param array $viewer
 * @param array $channel ws_channels row, archived
 * @return array guests (ws_guests rows), links (ws_share_link_row()), may_keep
 */
function ws_channel_back($viewer, $channel)
{
    $open = ws_channel_unarchived($channel);

    return array(
        'guests'   => ws_channel_back_guests($channel),
        'links'    => ws_channel_back_links($viewer, $open),
        'may_keep' => ws_channel_back_may_keep($viewer, $open),
    );
}

/**
 * The guests of a channel, or of a guest's room, whose link is not ended and
 * has not expired.
 *
 * @param array $channel
 * @return array[] ws_guests rows
 */
function ws_channel_back_guests($channel)
{
    if (!ws_guests_ready()) {
        return array();
    }

    $now = time();
    $rows = (array) db_items("SELECT * FROM ws_guests WHERE channel_id = '" . (int) $channel['id'] . "' AND ended_at = 0 ORDER BY id");

    return array_values(array_filter($rows, function ($guest) use ($now) {
        return !ws_guest_share_closed($guest, ws_guest_last_link($guest['id']), $now);
    }));
}

/**
 * The share links that answer once the channel is open: the items' and the
 * board's in an agent channel, the board's alone in any other channel.
 *
 * @param array $viewer
 * @param array $open ws_channel_unarchived()
 * @return array[] ws_share_link_row()
 */
function ws_channel_back_links($viewer, $open)
{
    $rows = ws_channel_share_links($viewer, $open);

    if ($rows !== null) {
        return $rows;
    }

    $out = array();
    $now = time();

    foreach (ws_share_links_of_channel((int) $open['id'], true) as $link) {
        if (((string) $link['kind'] === 'board') && (ws_share_link_board_state($link, $now, $open, ws_channel_board_available($open)) === 'open')) {
            $out[] = ws_share_link_row($link, ws_share_link_board_name($open), ws_share_link_maker_name($link, (int) $open['id']), true);
        }
    }

    return $out;
}

/**
 * May this person let the links work again: who may share the channel with a
 * guest, in a guest's own room the staff who talk in it.
 *
 * @param array $viewer
 * @param array $open ws_channel_unarchived()
 * @return bool
 */
function ws_channel_back_may_keep($viewer, $open)
{
    if (ws_channel_is_guest($open)) {
        return ws_can_host_guests($viewer) && (bool) ws_channel_membership($open['id'], $viewer['id']);
    }

    return ws_channel_can_share($viewer, $open);
}

/**
 * Would anything work again? Pure.
 *
 * @param array $back ws_channel_back()
 * @return bool
 */
function ws_channel_back_any($back)
{
    return !empty($back['guests']) || !empty($back['links']);
}

/**
 * Are the links kept: asked for, by somebody who may? Pure.
 *
 * @param array  $back  ws_channel_back()
 * @param string $links end | keep
 * @return bool
 */
function ws_channel_back_kept($back, $links)
{
    return ((string) $links === 'keep') && !empty($back['may_keep']);
}

/**
 * What the window shows: the guests and the links by name, each with its
 * line, and whether they may be kept.
 *
 * @param array $channel
 * @param array $back    ws_channel_back()
 * @return array name, guests, links, may_keep
 */
function ws_channel_back_ask($channel, $back)
{
    $guests = array();

    foreach ($back['guests'] as $guest) {
        $sharer = ((int) $guest['created_by'] > 0) ? (string) ws_person_name((int) $guest['created_by']) : '';
        $row = ws_channel_info_guest($guest, array(), $sharer, false, time());
        $guests[] = array('icon' => ($row['access'] === 'read') ? 'bi-eye' : 'bi-chat-dots', 'name' => $row['name'], 'line' => $row['line']);
    }

    return array(
        'name'     => (string) $channel['name'],
        'guests'   => $guests,
        'links'    => array_map(function ($link) {
            return array('icon' => $link['icon'], 'name' => $link['name'], 'line' => $link['line']);
        }, $back['links']),
        'may_keep' => (bool) $back['may_keep'],
    );
}

/**
 * What a dry run of the API says of them: the guests by name and the links
 * by id, kind and name, as ended or as kept. Pure.
 *
 * @param array  $back  ws_channel_back()
 * @param string $links end | keep
 * @return array ended_guests and ended_links, or kept_guests and kept_links
 */
function ws_channel_back_rehearsal($back, $links)
{
    $what = ws_channel_back_kept($back, $links) ? 'kept' : 'ended';

    return array(
        $what . '_guests' => array_map(function ($guest) {
            return (string) $guest['name'];
        }, $back['guests']),
        $what . '_links' => array_map(function ($link) {
            return array('id' => (int) $link['id'], 'kind' => (string) $link['kind'], 'name' => (string) $link['name']);
        }, $back['links']),
    );
}

/**
 * Ends them while the channel is still archived, so none answers in between.
 * No line is written here: the channel's first is that it is back.
 *
 * @param array $viewer
 * @param array $back   ws_channel_back()
 * @return array guests, links: those this call ended
 */
function ws_channel_back_end($viewer, $back)
{
    $now = time();

    return array(
        'guests' => array_filter($back['guests'], function ($guest) use ($viewer, $now) {
            return ws_guest_way_in_close($viewer, $guest, $now);
        }),
        'links' => array_filter($back['links'], function ($row) use ($now) {
            $link = ws_share_link((int) $row['id']);

            return $link && ws_share_link_revoke($link, $now);
        }),
    );
}

/**
 * The usual line of each ended share, in the conversation it was in.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $ended   ws_channel_back_end()
 */
function ws_channel_back_ended_lines($viewer, $channel, $ended)
{
    $maker = ws_share_link_maker((int) $viewer['id']);

    foreach ($ended['guests'] as $guest) {
        ws_guest_way_in_closed_line($viewer, $channel, $guest);
    }

    foreach ($ended['links'] as $link) {
        $message = ((int) $link['message_id'] > 0) ? ws_message((int) $link['message_id']) : null;

        if ($message) {
            ws_share_link_note($message, $maker, false, (int) $link['until_at'], (int) $channel['id'], (string) $link['name']);
        } else {
            // A board's link: its line goes to the channel itself.
            ws_message_system((int) $channel['id'], ws_share_link_line(false, ws_share_link_who($maker, (int) $channel['id']), (string) $link['name'], (int) $link['until_at']));
        }
    }
}
