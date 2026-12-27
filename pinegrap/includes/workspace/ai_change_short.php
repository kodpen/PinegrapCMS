<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI: the short propose_change of a request whose words
 * call for no change.
 *
 * No list of words holds every verb of every language, so the words of a
 * request decide only whether the whole tool, with its guide to every kind
 * of record, comes with the first step. Any other request is sent the tool's
 * name with a few lines; its first call proposes nothing and brings the
 * whole tool for the next step, as load_tools does. An answer that says a
 * tool is missing, before any was loaded, is sent back once.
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
 * propose_change as a request is sent it whose words did not call for the
 * change group. The same for every request, so a provider's cache keeps it.
 * Pure.
 *
 * @return array
 */
function ws_ai_change_short_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'propose_change',
        'description' => 'Propose any change to a record of the site, in whatever words it is asked for: set a field, create, delete, publish, move, cancel, ship, invoice, answer or thank a form\'s sender, tie a submission to its contact. The first call proposes nothing: it brings this tool whole, with the records and fields it takes. Make it before you say that a change cannot be done.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'type' => array('type' => 'string', 'description' => 'The kind of record.'),
        ), 'required' => array('type')),
    ));
}

/**
 * The first call of the short propose_change: loads the whole tool and says
 * so. Null when the request was sent the whole tool, and the call is run.
 *
 * @param array $row
 * @param array $state by reference: tools_loaded, change_whole_from
 * @return array|null what the model is told
 */
function ws_ai_change_short_run($row, &$state)
{
    if (!ws_ai_tools_picked_for($row) || in_array(ws_assistant_window_of($row), array('studio', 'job'), true)) {
        return null;
    }

    // Each turn is one message of the assistant. A second call of the turn
    // that brought the tool was written without having seen it.
    $turn = count(array_filter((array) ($state['messages'] ?? array()), function ($message) {
        return ($message['role'] ?? '') === 'assistant';
    }));
    $whole = in_array('change', ws_ai_tool_groups_called((string) ($state['request'] ?? ''), ((int) ($row['task_id'] ?? 0) > 0), (array) ($state['tools_loaded'] ?? array())), true);

    if ($whole && ((int) ($state['change_whole_from'] ?? 0) !== $turn)) {
        return null;
    }

    if (!$whole) {
        $done = ws_ai_load_tools_run($row, $state, array('names' => array('propose_change')));

        if (isset($done['error'])) {
            return $done;
        }

        $state['change_whole_from'] = $turn;
    }

    return array(
        'loaded' => array('propose_change'),
        'note'   => 'Nothing is proposed yet. From the next step on propose_change is given whole: read there which records, actions and fields it takes, find the record, then call it for what the request asks.',
    );
}

/**
 * Does an answer say that the assistant has no way to do what was asked:
 * a tool or a kind of change it misses, or work it cannot do? What cannot
 * be read or found is no such answer. Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_ai_says_no_tool($text)
{
    $text = str_replace('’', '\'', (string) $text);

    return (bool) preg_match('/\b(?:araç|arac|yetenek|yeteneğ|özelli[kğ]|(?:değişiklik|işlem) tür)\p{L}*(?:\s+\S+){0,4}\s+(?:yok|bulunmuyor|bulamadım|göremiyorum|verilmedi|değil)\b'
        . '|\b(?!oku|bul|gör|eriş|bil|söyle|emin|tamam|hamam)\p{L}+(?:[ae]m[ıiuü]yorum|[ae]mam|[ae]mem)\b'
        . '|(?:\b(?:no|not have|without|lack|missing)|n\'t have)\s+(?:(?:a|an|any|the|such|direct|suitable)\s+)*(?:tool|function|ability|capability|way to)\b'
        . '|\b(?:I|we)\s*(?:can\'t|cannot|can not|\'m unable to|am unable to|\'m not able to|am not able to)\s+(?!read|see|find|open|tell|say|know|access|look)\w+/iu', $text);
}

/**
 * What an answer, or a request given up, is sent back with once when no tool
 * was loaded and nothing is proposed; '' lets it go. Pure but for the place
 * the request was asked in.
 *
 * @param array       $row
 * @param array       $state by reference: tool_nudged
 * @param string|null $text  the answer; null for a request given up
 * @return string
 */
function ws_ai_no_tool_note($row, &$state, $text)
{
    if (!empty($state['tool_nudged']) || !empty($state['tools_loaded']) || array_filter((array) ($state['proposals'] ?? array()))
        || !ws_ai_tools_picked_for($row) || in_array(ws_assistant_window_of($row), array('studio', 'job'), true)
        || (($text !== null) && !ws_ai_says_no_tool($text))) {
        return '';
    }

    $state['tool_nudged'] = 1;

    return 'Nobody read that. You were not given every tool: call propose_change, if it is there, for a change to a record, or load_tools with the name of the tool the request needs, then go on with the request. If no tool named there does it, or something else stands in the way, say so again.';
}
