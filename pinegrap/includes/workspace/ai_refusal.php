<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An AI service that refuses the request itself (HTTP 400, 413, 422): too
 * long for its model, or for another reason. Loaded only when a call was
 * refused or a request is given up.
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
 * The code and the words of a service's error, in the shapes services use:
 * {"error": {...}} (OpenAI, Anthropic), the same in a list (Gemini),
 * {"error": "..."}, {"message": "..."} and plain text. Pure.
 *
 * @param array $response ws_ai_http()
 * @return array code, said
 */
function ws_ai_refusal_error($response)
{
    $json = $response['json'] ?? null;

    if (!is_array($json)) {
        return array('code' => '', 'said' => mb_strcut((string) ($response['body'] ?? ''), 0, 4000));
    }

    if (!isset($json['error']) && isset($json[0]['error']) && is_array($json[0])) {
        $json = $json[0];
    }

    $error = is_array($json['error'] ?? null) ? $json['error'] : $json;
    $said = $error['message'] ?? ($error['error'] ?? ($error['detail'] ?? ''));
    $code = '';

    foreach (array('code', 'type', 'status') as $key) {
        if (is_string($error[$key] ?? null) && ($error[$key] !== '') && ($error[$key] !== 'error')) {
            $code = $error[$key];
            break;
        }
    }

    return array('code' => $code, 'said' => is_string($said) ? $said : '');
}

/**
 * Did the service refuse the request itself, so that the same request can
 * only be refused again? A model that is not served, a key and a bill are no
 * refusal of the request, though some services answer them with 400. Pure.
 *
 * @param array $response ws_ai_http()
 * @return string too_long | refused, '' for any other answer
 */
function ws_ai_refusal($response)
{
    $http = (int) ($response['http'] ?? 0);

    if (!in_array($http, array(400, 413, 422), true)) {
        return '';
    }

    $error = ws_ai_refusal_error($response);
    $text = $error['code'] . ' ' . $error['said'];

    if (($http === 413) || preg_match('/context[ _-]?(length|window|size|limit)|string_above_max_length|request_too_large'
        . '|(prompt|input|request|conversation|messages?) (is |are )?too (long|large)|too many (input |prompt )?tokens'
        . '|input token count.{0,40}exceed|input tokens? exceed|exceeds? the max(imum)?( allowed)?( number of)?( input)? tokens|reduce the length of/i', $text)) {
        return 'too_long';
    }

    if (preg_match('/model_not_found|(invalid|unknown|unsupported) model\b|not a valid model|\bmodels?\b.{0,120}(does not exist|not found|not available|decommissioned|deprecated|no longer)'
        . '|\bmodel [`\'"][^`\'"]{1,120}[`\'"] is not supported'
        . '|api[ _-]?key|authenticat|unauthori[sz]ed|credit balance|billing|insufficient_quota/is', $text)) {
        return '';
    }

    return 'refused';
}

/**
 * What a refusal tells the person who asked, the same on every screen. Of
 * the service's own words only a code of letters and underscores: its
 * message can repeat the conversation or the key. Pure but for lang().
 *
 * @param string $name     who was asked
 * @param string $problem  too_long | refused
 * @param array  $response ws_ai_http()
 * @return string
 */
function ws_ai_refusal_words($name, $problem, $response)
{
    if ($problem === 'too_long') {
        return lang(array('string' => 'The conversation is too long for {var:1}. Start a new conversation, or ask about fewer records at once.', 'vars' => $name));
    }

    return lang(array('string' => '{var:1} refused the request (HTTP {var:2}).', 'vars' => array($name, ws_ai_refusal_code($response))));
}

/**
 * The status of a refusal and, when it is safe to show, its code. Pure.
 *
 * @param array $response ws_ai_http()
 * @return string "400, invalid_request_error"
 */
function ws_ai_refusal_code($response)
{
    $code = ws_ai_refusal_error($response)['code'];

    return (int) $response['http'] . (preg_match('/^[a-z][a-z_]{2,59}$/iD', $code) ? ', ' . $code : '');
}

/**
 * Who a call was made to: the model assistant whose request is answered,
 * else Pinegrap AI.
 *
 * @return string
 */
function ws_ai_refusal_name()
{
    $running = function_exists('ws_model_running') ? ws_model_running() : null;

    return $running ? (string) $running['name'] : 'Pinegrap AI';
}

/**
 * Notes a refusal without holding a request back: a line without anybody's
 * words in the Site Log and, unless the conversation was only too long, the
 * reason where the administrator reads the connection's last error. The
 * service answered, so failures counted before are over; a hold another
 * request set meanwhile stays.
 *
 * @param string     $problem  too_long | refused
 * @param array      $response ws_ai_http()
 * @param string     $error    the administrator's sentence
 * @param array|null $agent    the model assistant, null for Pinegrap AI
 */
function ws_ai_refusal_note($problem, $response, $error, $agent = null)
{
    if ($problem === 'refused') {
        $error = e(mb_substr((string) $error, 0, 250));

        if ($agent) {
            db("UPDATE ws_agents SET door_failures = 0, door_error = '" . $error . "' WHERE id = '" . (int) $agent['id'] . "'");
        } else {
            db("UPDATE config SET ws_ai_error = '" . $error . "', ws_ai_hold_until = 0 WHERE ws_ai_hold_until <= '" . time() . "'");
            ws_ai_config(true);
        }
    }

    $name = $agent ? (string) $agent['name'] : 'Pinegrap AI';
    ws_ai_log(ws_ai_refusal_words($name, $problem, $response) . (($problem === 'too_long') ? ' HTTP ' . ws_ai_refusal_code($response) . '.' : ''));
}

/**
 * How a step ends after a refusal of its request. Too long: the conversation
 * is made shorter once and asked again on the next step; refused again, or
 * for another reason, this request alone is closed.
 *
 * @param array  $row
 * @param array  $state    the conversation as the step began
 * @param string $problem  too_long | refused
 * @param array  $response ws_ai_http()
 * @return string done | step
 */
function ws_ai_refusal_step_end($row, $state, $problem, $response)
{
    if (($problem === 'too_long') && empty($state['shortened'])) {
        $shorter = ws_ai_refusal_shorter_state($row, $state);

        if ($shorter) {
            ws_ai_save($row, array('shortened' => 1) + $shorter, (int) $row['ai_steps']);
            return 'step';
        }
    }

    $row['ai_state'] = json_encode($state);
    ws_ai_quota_close($row, ws_ai_refusal_words(ws_ai_refusal_name(), $problem, $response));

    return 'done';
}

/**
 * The same request with a shorter conversation. At its first step it is
 * begun again as a last try begins it, with less of the channel or the page
 * and of the talk at most a quarter of what was sent; later its tool answers
 * are cut.
 *
 * @param array $row
 * @param array $state
 * @return array|null null when nothing gets shorter
 */
function ws_ai_refusal_shorter_state($row, $state)
{
    $kept = json_decode((string) ($row['ai_state'] ?? ''), true);

    if (!empty($kept['messages'])) {
        $shorter = array('messages' => ws_ai_refusal_shorter($state['messages'])) + $state;
    } else {
        $sent = implode('', array_filter(array_column($state['messages'], 'content'), 'is_string'));
        $start = ws_ai_start(array('ai_attempts' => WS_AI_MAX_ATTEMPTS - 1, 'talk_most' => (int) ceil(ws_talk_tokens($sent) / 4)) + $row);
        $shorter = $start['ok'] ? $start['state'] : null;
    }

    return ($shorter && (strlen(serialize($shorter['messages'])) < strlen(serialize($state['messages'])))) ? $shorter : null;
}

/**
 * A conversation with its tool answers cut, those of the newest round less.
 * Every message stays, so each answer still follows its call, and a data
 * block stays closed. What the Site keeper was given at its start
 * (site_keeper_brief_apart.php) stays whole: it is judged by it. Pure.
 *
 * @param array[] $messages
 * @param int     $newest characters kept of an answer of the newest round
 * @param int     $older  characters kept of any other
 * @return array[]
 */
function ws_ai_refusal_shorter($messages, $newest = 4000, $older = 600)
{
    $round = 0;

    foreach ($messages as $index => $message) {
        $round = !empty($message['tool_calls']) ? $index : $round;
    }

    foreach ($messages as $index => $message) {
        $text = $message['content'] ?? null;
        $most = ($index > $round) ? $newest : $older;

        if ((($message['role'] ?? '') !== 'tool') || (($message['tool_call_id'] ?? '') === 'read_given') || !is_string($text) || (mb_strlen($text) <= $most + 100)) {
            continue;
        }

        $cut = mb_substr($text, 0, $most);
        // The block's own end, when the cut fell inside it.
        $end = (preg_match('/\n<<<end [a-z0-9 ]+>>>$/D', $text, $match) && (strpos($cut, '<<<' . substr($match[0], 8)) !== false)) ? $match[0] : '';
        $messages[$index]['content'] = $cut . ' …[cut]' . $end;
    }

    return $messages;
}

/**
 * Why a request whose tries are used up got no answer, when the service was
 * reached and answered each time with an error of the request, the key or
 * the model (4xx). It is read from the error the last failed try left with
 * its hold; a refusal noted without a hold is another request's.
 *
 * @return string '' when it was not reached, too slow or down
 */
function ws_ai_refusal_last()
{
    $running = function_exists('ws_model_running') ? ws_model_running() : null;

    if ($running) {
        $error = (string) db_value("SELECT door_error FROM ws_agents WHERE id = '" . (int) $running['id'] . "' AND door_failures > 0");
    } else {
        $config = ws_ai_config(true);
        $error = ($config['hold_until'] > 0) ? (string) $config['error'] : '';
    }

    if (!preg_match('/\bHTTP (4\d\d)\b/', $error, $match) || ($match[1] === '408')) {
        return '';
    }

    return lang(array(
        'string' => ($running && in_array($match[1], array('401', '403'), true)) ? '{var:1} refused the key (HTTP {var:2}).' : '{var:1} answered with an error (HTTP {var:2}).',
        'vars'   => array(ws_ai_refusal_name(), $match[1]),
    ));
}
