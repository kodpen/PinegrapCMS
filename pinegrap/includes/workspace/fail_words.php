<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the words an assistant gives a request up with. Whoever asked
 * reads them whole, as long as an answer may be. The column
 * ws_ai_requests.error holds 255 characters: it keeps them on one line, cut
 * at a word's end, and what did not fit stands whole in note_reply, which a
 * request that failed has no answer in. Loaded where it is called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// As long as an answer (ws_ai_deliver()), and as the column takes it.
define('WS_FAIL_WORDS_MAX', 3900);
define('WS_FAIL_COLUMN_MAX', 250);

/**
 * A text within a number of characters, cut at a word's end with "…", which
 * counts. One long word, or a script that writes no spaces, is cut where the
 * room ends. Pure.
 *
 * @param string $text
 * @param int    $max
 * @return string
 */
function ws_fail_cut($text, $max)
{
    $text = (string) $text;

    if (mb_strlen($text) <= $max) {
        return $text;
    }

    // The word the room ends in goes; one that ends right there stays.
    $cut = mb_substr($text, 0, $max);

    if (preg_match('/^(.*\S)\s+\S*$/us', $cut, $match) && (mb_strlen($match[1]) > $max / 2)) {
        $cut = $match[1];
    } else {
        $cut = mb_substr($cut, 0, $max - 1);
    }

    return rtrim($cut, " \n\t,.;:") . '…';
}

/**
 * The words on one line, as a column takes them. Pure.
 *
 * @param string $reason
 * @param int    $max
 * @return string
 */
function ws_fail_short($reason, $max = WS_FAIL_COLUMN_MAX)
{
    return ws_fail_cut(trim((string) preg_replace('/\s+/u', ' ', (string) $reason)), $max);
}

/**
 * The words whole, their lines kept. Pure.
 *
 * @param string $reason
 * @return string
 */
function ws_fail_whole($reason)
{
    $reason = str_replace(array("\r\n", "\r"), "\n", (string) $reason);
    $reason = preg_replace(array('/[^\S\n]+/u', '/ ?\n ?/u', '/\n{3,}/'), array(' ', "\n", "\n\n"), $reason);

    return ws_fail_cut(trim((string) $reason), WS_FAIL_WORDS_MAX);
}

/**
 * A model's words as an ordinary answer is written: no tool call, no name or
 * id only the model works with, no link the person may not open.
 *
 * @param array  $row    ws_ai_requests
 * @param string $reason
 * @return string
 */
function ws_fail_reason_said($row, $reason)
{
    return ws_fail_links_said($row, ws_ai_strip_text_calls(ws_ai_text_answer(ws_ai_clean($reason))));
}

/**
 * The same of words that hold no text calls: Claude's, whose answers are
 * written so (ws_api_claude_answer()).
 *
 * @param array  $row    ws_ai_requests
 * @param string $reason
 * @return string
 */
function ws_fail_links_said($row, $reason)
{
    $asker = (int) ($row['requested_by'] ?? 0);
    $text = ws_answer_tags_said(trim((string) $reason), $asker, (int) ($row['channel_id'] ?? 0));

    return ws_fail_whole(ws_talk_screen_links_keep($asker, $text));
}

/**
 * What an UPDATE of ws_ai_requests sets for the words: the column's copy,
 * and the whole where that is not all of it.
 *
 * @param string $whole
 * @return string
 */
function ws_fail_columns($whole)
{
    $short = ws_fail_short($whole);
    $sql = "error = '" . e($short) . "'";

    if (($short !== (string) $whole) && pg_schema_has('ws_ai_requests', 'note_reply')) {
        $sql .= ", note_reply = '" . e($whole) . "'";
    }

    return $sql;
}

/**
 * The whole words of a request that ended undone. note_reply is read only
 * where error is its short copy: an answer that found no room in its note
 * stays there too, under another reason. Pure.
 *
 * @param array $row ws_ai_requests: status, error, note_reply when read
 * @return string
 */
function ws_fail_said($row)
{
    $short = (string) ($row['error'] ?? '');
    $whole = (string) ($row['note_reply'] ?? '');

    return (in_array((string) ($row['status'] ?? ''), array('failed', 'cancelled'), true) && ($whole !== '') && (ws_fail_short($whole) === $short))
        ? $whole
        : $short;
}

/**
 * The whole words a flow's job failed with: the job keeps the short copy,
 * its request the whole. Read only where the copy was cut.
 *
 * @param array $job ws_assist_jobs: id, error
 * @return string
 */
function ws_fail_job_said($job)
{
    $short = (string) ($job['error'] ?? '');

    if ((mb_substr($short, -1) !== '…') || !pg_schema_has('ws_ai_requests', 'note_reply')) {
        return $short;
    }

    foreach ((array) db_items("SELECT status, error, note_reply FROM ws_ai_requests
        WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'failed' ORDER BY id DESC LIMIT 5") as $row) {
        if ((string) $row['error'] === $short) {
            return ws_fail_said($row);
        }
    }

    return $short;
}
