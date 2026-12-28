<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the model that wrote an answer.
 *
 * A model assistant's model is a setting that may be changed at any time;
 * an answer names the one that was asked for it. It is kept in the request's
 * work file (assistant_talk_cards.php) beside the other things the request
 * was asked with, never in a column, and read back for the lines that are
 * drawn: a talk's (assistant_talk_view.php), a channel's (messages.php) and
 * the guest page's (guests.php). An answer from before it was kept names no
 * model rather than today's. Loaded by its callers, never by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

/**
 * A model's name as an answer shows it: one line of plain words. Pure.
 *
 * @param mixed $model
 * @return string '' for none
 */
function ws_answer_model_clean($model)
{
    return is_string($model) ? mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $model)), 0, 100) : '';
}

/**
 * Keeps the model a request is asked of. Called at every step of the
 * request and written only when it changed, so the last one asked, the one
 * that writes the answer, stays.
 *
 * @param int   $request_id
 * @param array $agent ws_agents: model
 * @return void
 */
function ws_answer_model_keep($request_id, $agent)
{
    $model = ws_answer_model_clean($agent['model'] ?? '');

    if (((int) $request_id <= 0) || ($model === '') || ((ws_talk_work_file((int) $request_id)['model'] ?? '') === $model)) {
        return;
    }

    ws_talk_work_file_change((int) $request_id, function ($file) use ($model) {
        $file['model'] = $model;

        return $file;
    });
}

/**
 * The model a request was asked of.
 *
 * @param int $request_id
 * @return string '' when none was kept
 */
function ws_answer_model_of($request_id)
{
    return ((int) $request_id > 0) ? ws_answer_model_clean(ws_talk_work_file((int) $request_id)['model'] ?? '') : '';
}

/**
 * The models that wrote these messages: one query for all of them, and a
 * file read only for a model assistant's answer.
 *
 * @param int[] $message_ids
 * @return string[] message id => model
 */
function ws_answer_models_map($message_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));
    $out = array();

    if (!$ids) {
        return $out;
    }

    foreach ((array) db_items("SELECT id, reply_message_id FROM ws_ai_requests
        WHERE reply_message_id IN (" . implode(',', $ids) . ") AND agent LIKE 'model:%'") as $row) {
        $model = ws_answer_model_of((int) $row['id']);

        if ($model !== '') {
            $out[(int) $row['reply_message_id']] = $model;
        }
    }

    return $out;
}
