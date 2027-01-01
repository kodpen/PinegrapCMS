<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a change with no card had to say: one applied at its
 * scheduled time, or by a flow's change box (ws_scheduled_change()). The
 * sentences are kept with the change as a card's are (change_said.php) and
 * stand under its line in the channel, each for its own reader; the line's
 * text, the bell, the e-mail and the device's notice hold none of them.
 *
 * Loaded by who writes such a line and who draws it, not with the module.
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
 * What a write had to say beside its change, as it is kept. Pure.
 *
 * @param string $type
 * @param int    $id      the record changed
 * @param string[] $notice ws_change_notice_lines()
 * @param array  $done    ws_change_write()'s: told, bookings, kinds
 * @param string $ways_in an account's other ways in (ws_ways_in_after()), ''
 *                        for none or where the line itself says them
 * @return array[] ws_change_said_list()
 */
function ws_change_said_beside($type, $id, $notice, $done, $ways_in = '')
{
    $bookings = $done['bookings'] ?? null;
    $lines = array_merge($notice, (array) ($done['told'] ?? array()), ($bookings !== null) ? array($bookings['text']) : array(), array((string) $ways_in));

    return ws_change_said_list($lines, (array) ($done['kinds'] ?? array()) + ws_change_said_kinds($ways_in, array((string) $type => (int) $id)), $bookings);
}

/**
 * Keeps what a change had to say with a change of its own, applied and with
 * no request behind it, that its line in the channel is found by; and tells
 * the person it ran for in the bell, one line a channel until it is read.
 *
 * @param array   $viewer     whose rights it was written with
 * @param array   $row        the action or the flow's run: name, channel_id
 * @param string  $type
 * @param array   $change     action, id, fields (name, from, to)
 * @param int     $message_id its line
 * @param array[] $said       ws_change_said_beside()
 */
function ws_change_said_line_keep($viewer, $row, $type, $change, $message_id, $said)
{
    if (!$said || !ws_changes_ready()) {
        return;
    }

    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
    $person = (int) $viewer['id'];
    $channel_id = (int) $row['channel_id'];
    $now = time();

    db_q("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, decision_message_id, requested_by, record_type, action, record_id, fields, reason, snapshot, status, decided_by, decided_at, created_at)
        VALUES (0, ?, 0, ?, ?, ?, ?, ?, ?, '', ?, 'applied', ?, ?, ?)", array(
        $channel_id, (int) $message_id, $person, (string) $type, (string) $change['action'], (int) $change['id'], json_encode($change['fields'], $flags),
        json_encode(array('said' => $said, 'said_for' => $person, 'scheduled' => (string) $row['name']), $flags), $person, $now, $now,
    ));

    // A screen that read the line before this draws it again.
    ws_message_touch((int) $message_id);

    if ((int) db_value("SELECT id FROM ws_inbox WHERE user_id = '" . $person . "' AND kind = 'change_said' AND channel_id = '" . $channel_id . "' AND read_at = 0 LIMIT 1") <= 0) {
        ws_notify($person, 'change_said', array('channel_id' => $channel_id, 'message_id' => (int) $message_id, 'actor_id' => 0));
    }
}

/**
 * What stands under the lines of such changes for this reader: each sentence
 * by their own right, and one general line where any is held back.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_messages rows
 * @return array message id => list of text, label, url
 */
function ws_change_said_lines_map($viewer, $rows)
{
    $ids = array();
    $channels = array();

    foreach ($rows as $row) {
        if (((string) $row['kind'] === 'decision') && !empty($row['locked']) && ((int) $row['deleted_at'] === 0)) {
            $ids[] = (int) $row['id'];
            $channels[(int) $row['channel_id']] = (int) $row['channel_id'];
        }
    }

    if (!$ids || !ws_changes_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_changes
        WHERE message_id = 0 AND request_id = 0 AND channel_id IN (" . implode(',', $channels) . ")
            AND decision_message_id IN (" . implode(',', $ids) . ") AND status = 'applied'") as $change) {
        $read = ws_change_said_read($viewer, $change);
        $lines = $read['lines'];

        if ($read['held']) {
            $lines[] = array('text' => ($read['for'] > 0) ? lang('The change was applied. The person who set it up sees the details here.') : ws_change_said_line(0, false));
        }

        if ($lines) {
            $out[(int) $change['decision_message_id']] = $lines;
        }
    }

    return $out;
}

/**
 * The same lines as markup, for a talk with an assistant, whose screen draws
 * a line from its markup alone. Pure.
 *
 * @param array[] $lines ws_change_said_lines_map()'s of one message
 * @return string
 */
function ws_change_said_lines_html($lines)
{
    $items = '';

    foreach ($lines as $one) {
        $items .= '<li>' . h($one['text']) . (!empty($one['url']) ? ' <a href="' . h($one['url']) . '">' . h($one['label']) . '</a>' : '') . '</li>';
    }

    return ($items === '') ? '' : '<ul class="pg-text-meta text-break mt-1 mb-0">' . $items . '</ul>';
}

/**
 * The bell's line for the person such a change ran for: that there is
 * something to read and where, never what.
 *
 * @param array|null $channel
 * @param array      $row   ws_inbox
 * @param string     $place the channel's name
 * @param string     $base
 * @return array title, body, url, icon
 */
function ws_change_said_inbox_describe($channel, $row, $place, $base)
{
    return array(
        'title' => lang('A change you set up was applied'),
        'body'  => lang(array('string' => 'The details are under its line in {var:1}.', 'vars' => $place)),
        'url'   => $base . (ws_channel_is_assistant_talk($channel) ? 'welcome.php#assistant'
            : 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id']),
        'icon'  => 'bi-card-checklist',
    );
}
