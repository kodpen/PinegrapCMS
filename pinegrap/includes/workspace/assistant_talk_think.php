<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: "Think deeply", the icon toggle of a talk's writing box (the
 * panel's Assistant column and the Workspace's talk). A line sent while it
 * is on carries the mark: it is kept in the line's requests' work file
 * (assistant_talk_cards.php), beside the other things a request was asked
 * with, never in a column. While such a request is answered, every call to
 * Pinegrap AI names the mark in the X-Pinegrap-Think header beside the
 * site's own; the gateway then turns thinking on for the same model. The
 * answer's foot says "Thought deeply".
 *
 * Claude, and an application agent asked by such a line, is told it in
 * its brief instead: "the person asked for deep thought"
 * (ws_talk_think_told()).
 *
 * A model assistant's calls carry the setting its provider's own page names
 * for it (the mark think of ws_model_providers()). Only an assistant whose
 * way to think longer is known takes the mark (ws_talk_think_offered()); for
 * any other the toggle is drawn disabled with a tip that says why, and a
 * mark sent anyway is dropped.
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
 * Whether a talk's assistant takes "Think deeply": Pinegrap AI through its
 * gateway, Claude through a line of its brief, a model assistant where its
 * provider's row names a setting for it (ws_model_providers(), think).
 *
 * @param string $key ai | claude | model:<id>
 * @return bool
 */
function ws_talk_think_offered($key)
{
    if (in_array((string) $key, array('ai', 'claude'), true)) {
        return true;
    }

    $row = (strpos((string) $key, 'model:') === 0) ? (ws_talk_model_rows()[(string) $key] ?? null) : null;

    if (!$row) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');

    return (bool) ws_model_marks((string) ($row['provider'] ?? ''))['think'];
}

/**
 * Whether a line's request asks for deep thought: think is 1, "1", true or
 * "true"; anything else is no. Pure.
 *
 * @param array $request assistant_talk_send's or _attach's request
 * @return bool
 */
function ws_talk_think_asked($request)
{
    $value = is_array($request) ? ($request['think'] ?? null) : null;

    return ($value === true) || ($value === 1) || ($value === '1') || ($value === 'true');
}

/**
 * Keeps the mark on the requests the line just made, before any of them
 * ran: the asker's own queued requests of that line.
 *
 * @param int  $message_id
 * @param int  $user_id
 * @param bool $on
 * @return void
 */
function ws_talk_think_keep($message_id, $user_id, $on)
{
    if (!$on || ((int) $message_id <= 0) || !function_exists('ws_talk_work_file_change')) {
        return;
    }

    foreach ((array) db_items("SELECT id FROM ws_ai_requests WHERE message_id = '" . (int) $message_id . "' AND requested_by = '" . (int) $user_id . "' AND status = 'queued'") as $request) {
        ws_talk_work_file_change((int) $request['id'], function ($file) {
            $file['think'] = 1;

            return $file;
        });
    }
}

/**
 * Takes the mark off a request whose model refused the setting: it was
 * answered without it, and its foot must not say "Thought deeply".
 *
 * @param int $request_id 0 for a call that answers no request
 * @return void
 */
function ws_talk_think_drop($request_id)
{
    if (((int) $request_id <= 0) || !ws_talk_think_of(array('id' => (int) $request_id))) {
        return;
    }

    ws_talk_work_file_change((int) $request_id, function ($file) {
        unset($file['think']);

        return $file;
    });
}

/**
 * Whether a request was asked with the mark.
 *
 * @param array $row ws_ai_requests: id
 * @return bool
 */
function ws_talk_think_of($row)
{
    if ((int) ($row['id'] ?? 0) <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

    $file = ws_talk_work_file((int) $row['id']);

    return !empty($file['think']);
}

/**
 * The brief's lines for the mark: none without it. Claude and an
 * application agent have no header to carry it, so they are told. Pure.
 *
 * @param bool $on ws_talk_think_of()
 * @return string[]
 */
function ws_talk_think_told($on)
{
    if (!$on) {
        return array();
    }

    return array(
        'The person asked for deep thought ("Think deeply" was on when they wrote this line): take the time to think the request through, weigh the ways to do it and check your answer before you give it, even when that takes longer.',
    );
}

/**
 * The request being answered now asks for deep thought: set around one step
 * by ws_ai_kick() for Pinegrap AI and by ws_model_agent_steps() for a model
 * assistant, read by ws_ai_http() for its header and by ws_model_http() for
 * the provider's own setting.
 *
 * @param bool|null $set true or false to set it, null to read it
 * @return bool
 */
function ws_ai_thinking($set = null)
{
    static $on = false;

    if ($set !== null) {
        $on = (bool) $set;
    }

    return $on;
}

/**
 * The headers a call to Pinegrap AI adds for the mark. A model assistant's
 * call goes to its own API with the provider's own setting instead
 * (ws_model_payload()). Pure.
 *
 * @param bool $on
 * @return string[]
 */
function ws_ai_think_headers($on)
{
    return $on ? array('X-Pinegrap-Think: deep') : array();
}

/**
 * What an answer's foot says of how it was asked: thought for a request
 * with the mark ("Thought deeply"), whichever assistant or agent answered,
 * and model, the one a model assistant's answer was written by. One query
 * for the page of lines.
 *
 * @param array[] $out ws_talk_view_lines()'s lines
 * @return array[] the same lines
 */
function ws_talk_think_marks($out)
{
    $ids = array();

    foreach ((array) $out as $line) {
        if (empty($line['mine']) && empty($line['quiet']) && ((int) ($line['id'] ?? 0) > 0)) {
            $ids[] = (int) $line['id'];
        }
    }

    if (!$ids) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_answer_model.php');

    $thought = array();
    $models = array();

    foreach ((array) db_items("SELECT id, reply_message_id FROM ws_ai_requests WHERE reply_message_id IN ('" . implode("','", $ids) . "')") as $row) {
        if (ws_talk_think_of($row)) {
            $thought[(int) $row['reply_message_id']] = true;
        }

        $models[(int) $row['reply_message_id']] = ws_answer_model_of((int) $row['id']);
    }

    foreach ($out as $index => $line) {
        $model = (empty($line['mine']) && empty($line['quiet'])) ? (string) ($models[(int) ($line['id'] ?? 0)] ?? '') : '';

        if ($model !== '') {
            $out[$index]['model'] = $model;
        }
    }

    return ws_talk_think_lines($out, $thought);
}

/**
 * Sets thought on the answer lines named. Pure.
 *
 * @param array[] $out     ws_talk_view_lines()'s lines
 * @param bool[]  $thought reply message id => true
 * @return array[]
 */
function ws_talk_think_lines($out, $thought)
{
    foreach ($out as $index => $line) {
        if (empty($line['mine']) && empty($line['quiet']) && !empty($thought[(int) ($line['id'] ?? 0)])) {
            $out[$index]['thought'] = true;
        }
    }

    return $out;
}
