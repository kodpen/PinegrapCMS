<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the words of a "Let people know" line. The text a scheduled
 * action or a flow leaves beside an inbox line (ws_scheduled_notices) may tag
 * records, as {{record}} does. The line names each to a reader who may see it
 * and says its kind to one who may not, and never shows a tag's code. The
 * bell, its phone banner, the Workspace inbox and the API's inbox all draw
 * the line through ws_inbox_describe(), which asks here.
 *
 * Loaded where such a line is read ahead or drawn.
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
 * How many characters of a text are stored beside its line, cut there by
 * those that write it (ws_scheduled_notify(), ws_flow_run_tell_owner()).
 */
const WS_NOTICE_CHARS = 1000;

/**
 * A stored text without the half of a tag its cut may have left at its end.
 * Pure.
 *
 * @param string $text
 * @return string
 */
function ws_notice_whole($text)
{
    $text = (string) $text;

    return (mb_strlen($text) >= WS_NOTICE_CHARS)
        ? preg_replace('/<(?:[@#](?:[a-z_]{1,40}(?::[0-9]{0,10})?)?)?$/D', '', $text)
        : $text;
}

/**
 * The reader a line's records are named to: every right that is not told is
 * one the reader does not have, and an application reads a record's name
 * with the scope that reads the record (change_scopes.php).
 *
 * @param array $viewer
 * @return array
 */
function ws_notice_reader($viewer)
{
    $viewer = (array) $viewer + array('id' => 0, 'role' => 3, 'member' => false, 'ecommerce' => false, 'contacts' => false,
        'erp' => false, 'erp_cash' => false, 'forms' => false, 'calendars' => false, 'users' => false);

    return isset($viewer['record_scopes']) ? $viewer : ws_viewer_scoped($viewer, ws_change_reader_scopes());
}

/**
 * Reads the records the texts of these lines tag, all at once. Called once
 * the texts themselves are read ahead.
 *
 * @param array $viewer    whose lines they are
 * @param int[] $inbox_ids the lines that have such a text
 */
function ws_notice_refs_ahead($viewer, $inbox_ids)
{
    $tokens = array();

    foreach ($inbox_ids as $inbox_id) {
        $notice = ws_row_ahead('notice', $inbox_id);

        foreach (is_array($notice) ? ws_tokens($notice['text']) : array() as $token) {
            $tokens[$token['type'] . ':' . $token['id']] = $token;
        }
    }

    if ($tokens) {
        $reader = ws_notice_reader($viewer);
        ws_rows_ahead_keep('notice_refs', array($reader['id']), array((int) $reader['id'] => array(
            'reader' => $reader,
            'tokens' => $tokens,
            'refs'   => ws_refs_resolve($reader, array_values($tokens)),
        )));
    }
}

/**
 * A line's text in plain words, as this reader may read it.
 *
 * @param array  $viewer
 * @param string $text
 * @return string
 */
function ws_notice_words($viewer, $text)
{
    $text = ws_notice_whole($text);
    $reader = ws_notice_reader($viewer);
    $ahead = ws_row_ahead('notice_refs', $reader['id']);
    $refs = null;

    // What was read ahead answers only for the very same rights.
    if (is_array($ahead) && ($ahead['reader'] == $reader)) {
        $refs = $ahead['refs'];

        foreach (ws_tokens($text) as $token) {
            if (!isset($ahead['tokens'][$token['type'] . ':' . $token['id']])) {
                $refs = null;
                break;
            }
        }
    }

    return ws_plain_line($reader, $text, $refs);
}

/**
 * Reads what the sentences of these lines about a run say to this reader
 * (flow_scopes.php).
 *
 * @param array $viewer    whose lines they are
 * @param int[] $inbox_ids flow_finished lines
 * @return array inbox id => sentence
 */
function ws_notice_runs_ahead($viewer, $inbox_ids)
{
    if (!$inbox_ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
    $reader = ws_notice_reader($viewer);
    $said = ws_flow_notices_scoped($reader, $inbox_ids, $reader['record_scopes'] ?? null);
    $rows = array();

    foreach ($inbox_ids as $inbox_id) {
        $rows[(int) $inbox_id] = array('reader' => $reader, 'said' => $said[(int) $inbox_id] ?? null);
    }

    ws_rows_ahead_keep('run_notice', $inbox_ids, $rows);

    return $said;
}

/**
 * The sentence of a run that ended. The software writes it; what it says of
 * a record, or of a tag a value a box was given brought into it, is read as
 * the run's own boxes are.
 *
 * @param array  $viewer
 * @param string $text
 * @param int    $inbox_id
 * @return string
 */
function ws_notice_run_words($viewer, $text, $inbox_id)
{
    $kept = ws_row_ahead('run_notice', $inbox_id);
    // What was read ahead answers only for the very same rights.
    $said = (is_array($kept) && ($kept['reader'] == ws_notice_reader($viewer))) ? $kept['said']
        : (ws_notice_runs_ahead($viewer, array((int) $inbox_id))[(int) $inbox_id] ?? null);
    // A line about a start that did not happen names no record.
    $text = ws_notice_whole($said ?? (ws_inbox_flow_missed($inbox_id) ? $text : ''));

    return ws_tokens($text) ? ws_notice_words($viewer, $text) : $text;
}
