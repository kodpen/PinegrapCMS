<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the files of a person's own talk with Claude over the API. The
 * three reads of a message's file open one to the application Claude works
 * through, for the request it has claimed in that talk; the talk's other
 * limits hold for its files too. Loaded by the function those reads find the file with.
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
 * May Claude read the file of this message of a talk for the request its
 * call names? The request is Claude's own, claimed by its application's key
 * and still open, asked in this very talk by its one person, and the talk
 * may be read for it as GET /workspace/claude/requests/{id}/talk asks. Of
 * the lines, those since the last New conversation; of an earlier part the
 * talk goes on from, its files but not its pictures, as Pinegrap AI opens
 * them (ws_ai_image_can_open()).
 *
 * @param array $viewer  ws_api_viewer()
 * @param array $message ws_messages row
 * @param array $channel its talk
 * @return bool
 */
function ws_api_claude_talk_file_open($viewer, $message, $channel)
{
    $place = (array) ($viewer['answers_in'] ?? array());
    $id = empty($place['claude']) ? 0 : (int) ($place['request'] ?? 0);
    $row = ($id > 0) ? db_item("SELECT * FROM ws_ai_requests WHERE id = '" . $id . "' AND status = 'running'" . ws_claude_only()) : null;

    if (!$row || ((int) ($row['claimed_device_id'] ?? 0) > 0) || ((int) $row['channel_id'] !== (int) $message['channel_id'])
        || (ws_talk_request_assistant($row) !== 'claude') || !ws_claude_channel_allowed($channel)) {
        return false;
    }

    list($refused, , $whole) = ws_api_claude_talk_open($row, false);

    if (($refused !== '') || ws_talk_message_put_away($message, $whole)) {
        return false;
    }

    return (ws_file_kind($message['file_name']) !== 'image') || !ws_talk_message_put_away($message, $channel);
}
