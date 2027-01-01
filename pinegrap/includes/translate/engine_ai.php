<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - Pinegrap AI (the site's own model connection,
 * ai.pinegrap.com), and the one chat call every caller outside the Workspace
 * goes through.
 *
 * The connection, its licence, the model and the hold after a failed call
 * belong to the Workspace module (includes/workspace/ai.php); this file loads
 * that module and asks it, rather than carrying a second copy of the licence
 * logic. A site without the Workspace switched on has no Pinegrap AI, and the
 * engine says so.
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
 * Texts per model call. Small on purpose: the model answers in a web
 * request's time (ws_ai_call_timeout()), and a short list is what a small
 * local model answers reliably and quickly. A site with a fast model may
 * raise it with PG_TR_AI_BATCH_ITEMS in data/config.php.
 */
if (!defined('PG_TR_AI_BATCH_ITEMS')) {
    define('PG_TR_AI_BATCH_ITEMS', 3);
}

/** Characters of source text per model call. */
if (!defined('PG_TR_AI_BATCH_CHARS')) {
    define('PG_TR_AI_BATCH_CHARS', 2400);
}

/**
 * Tokens the answer may run to: the floor for a batch of short texts, and
 * the ceiling every model connection accepts (some providers refuse more
 * than 8,192). Between them it follows the batch (pg_tr_ai_max_tokens()).
 */
define('PG_TR_AI_MAX_TOKENS', 2000);
define('PG_TR_AI_MAX_TOKENS_CEILING', 8000);

/**
 * Loads the Workspace module's files, which hold the Pinegrap AI connection.
 * Safe to call on a site without the module: the functions are then there
 * and answer "not ready".
 */
function pg_ai_boot()
{
    static $booted = false;

    if ($booted) {
        return;
    }

    $booted = true;

    // Not asked by function_exists(): a part of the module (ws_part()) brings
    // some of its functions and not the others.
    if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }
}

/**
 * Whether Pinegrap AI can be asked right now, and why not when it cannot.
 * A hold after a failed call is temporary (retry true): a job waits it out
 * rather than failing.
 *
 * @return array('ready' => bool, 'reason' => string, 'retry' => bool)
 */
function pg_ai_state()
{
    pg_ai_boot();

    return pg_ai_state_read();
}

/**
 * pg_ai_state() with the module loaded by the caller: all of it, or the part
 * 'assistant' (ws_part()) where nothing is asked of the model.
 *
 * @return array as pg_ai_state()
 */
function pg_ai_state_read()
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !function_exists('ws_ai_ready')) {
        return array('ready' => false, 'reason' => lang('Pinegrap AI is set up in the Workspace module, which this site has not switched on.'), 'retry' => false);
    }

    // Inside a model assistant's request the call goes to its own API:
    // its readiness counts, never Pinegrap AI's switch, application or
    // licence (model assistants run on every site).
    $agent = function_exists('ws_model_running') ? ws_model_running() : null;

    if ($agent) {
        $blocked = ws_model_agent_blocked($agent);

        if ($blocked !== '') {
            return array('ready' => false, 'reason' => lang(array('string' => '{var:1} cannot answer right now.', 'vars' => (string) $agent['name'])), 'retry' => ($blocked === 'held'));
        }

        return array('ready' => true, 'reason' => '', 'retry' => false);
    }

    $missing = ws_ai_missing();

    if ($missing) {
        return array('ready' => false, 'reason' => implode(' ', $missing), 'retry' => false);
    }

    $config = ws_ai_config(true);

    if (($config['hold_until'] > time())
        // A call of the Site keeper's own run (site_keeper_gateway.php).
        && !(function_exists('ws_keeper_gateway_mark') && ws_keeper_gateway_mark() && ws_keeper_goes_on($config['hold_until']))) {
        return array('ready' => false, 'reason' => (($config['error'] !== '') ? $config['error'] . ' ' : '') . lang(array('string' => 'Pinegrap AI is paused until {var:1}.', 'vars' => pg_short_time_text($config['hold_until'], 'time'))), 'retry' => true);
    }

    return array('ready' => true, 'reason' => '', 'retry' => false);
}

/**
 * Takes one of the site's places for a request that waits for a model
 * (includes/workspace/run_lock.php), without waiting for one: the assistants
 * and the pressed buttons share them. Each is given back with
 * pg_ai_place_leave(), and with the process however it ends.
 *
 * @return bool false while every place is taken
 */
function pg_ai_place_take()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/run_lock.php');

    return ws_run_slot_take();
}

/**
 * Gives the place of pg_ai_place_take() back.
 */
function pg_ai_place_leave()
{
    ws_run_slot_leave();
}

/**
 * What a person is told whose press found every place taken.
 *
 * @return string
 */
function pg_ai_busy_words()
{
    return lang('Several AI answers are being written on this site at the moment. Try again in a moment.');
}

/**
 * A pressed button's one call to Pinegrap AI, counted among the site's drafts
 * of the day. The place is taken first, so a press that finds none costs no
 * draft; then the draft is counted, the session let go (the person's other
 * screens do not wait for the answer) and the model asked.
 *
 * @param array $messages as for pg_ai_chat()
 * @param array $options  as for pg_ai_chat()
 * @return array pg_ai_chat()'s, with stop (why the model was not asked: busy |
 *               cap, '' when it was) and count (the day's drafts, this one in)
 */
function pg_ai_press($messages, $options = array())
{
    $stopped = function ($stop, $error) {
        return array('ok' => false, 'text' => '', 'error' => $error, 'cut' => false, 'stop' => $stop, 'count' => 0);
    };

    if (!pg_ai_place_take()) {
        return $stopped('busy', pg_ai_busy_words());
    }

    try {
        $cap = pg_ai_write_daily_cap();
        $usage = pg_ai_write_usage_take($cap);

        if (!$usage['taken']) {
            return $stopped('cap', lang(array('string' => 'This site has used its {var:1} drafts for today. Writing with AI is open again tomorrow.', 'vars' => $cap)));
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // A host's 30-second limit would end the request before a slow answer.
        if (function_exists('set_time_limit') && function_exists('ws_ai_call_timeout')) {
            pg_time_limit(ws_ai_call_timeout() + 30);
        }

        return pg_ai_chat($messages, $options) + array('stop' => '', 'count' => (int) $usage['count']);
    } finally {
        pg_ai_place_leave();
    }
}

/**
 * One chat completion from Pinegrap AI: the answer's words, or why there are
 * none. A failed call puts the connection on hold for a minute the way the
 * Workspace does, so a queue of jobs does not knock on a door that is shut.
 *
 * cut is true when the model stopped at max_tokens (finish_reason
 * "length"): the words are there but end mid-way, so a caller that reads
 * JSON from them can say the answer was too long rather than unreadable.
 *
 * @param array $messages OpenAI-style messages (role, content)
 * @param array $options  temperature, max_tokens, timeout; own_run, true from
 *                        a caller whose call is the work of the run that
 *                        makes it: any other call made within a step of the
 *                        Site keeper is not the keeper's
 * refused is true when the request itself was refused (ai_refusal.php): asked
 * again unchanged, it can only be refused again.
 *
 * A web request waits in one of the site's places (pg_ai_place_take()); one
 * that holds a place already, an assistant's run among them, goes on in it.
 * busy is true when every place was taken and nothing was asked: a job leaves
 * its work for its next round.
 *
 * @return array('ok' => bool, 'text' => string, 'error' => string, 'cut' => bool, 'refused' => bool, 'busy' => bool)
 */
function pg_ai_chat($messages, $options = array())
{
    if (empty($options['own_run']) && function_exists('ws_keeper_gateway_mark') && ws_keeper_gateway_mark()) {
        return ws_keeper_gateway_run(false, function () use ($messages, $options) {
            return pg_ai_chat($messages, $options);
        });
    }

    $state = pg_ai_state();

    if (!$state['ready']) {
        return array('ok' => false, 'text' => '', 'error' => $state['reason'], 'cut' => false);
    }

    $model = ws_ai_model();

    if ($model === '') {
        return array('ok' => false, 'text' => '', 'error' => lang('Pinegrap AI lists no model to answer with.'), 'cut' => false);
    }

    $timeout = isset($options['timeout']) ? (int) $options['timeout'] : (function_exists('ws_ai_call_timeout') ? ws_ai_call_timeout() : 500);

    if (!pg_ai_place_take()) {
        return array('ok' => false, 'text' => '', 'error' => pg_ai_busy_words(), 'cut' => false, 'busy' => true);
    }

    try {
        $response = ws_ai_http('POST', '/chat/completions', array(
            'model'            => $model,
            'messages'         => $messages,
            'temperature'      => isset($options['temperature']) ? (float) $options['temperature'] : 0.2,
            'reasoning_effort' => 'low',
            'max_tokens'       => isset($options['max_tokens']) ? (int) $options['max_tokens'] : 4000,
            'stream'           => false,
        ), max(20, $timeout));
    } finally {
        pg_ai_place_leave();
    }

    // Reads the licence verdict, clears or sets the hold, forgets a model
    // that is no longer served - the same bookkeeping the Workspace does.
    $problem = ws_ai_response_problem($response);

    if (in_array($problem, array('too_long', 'refused'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_refusal.php');

        return array('ok' => false, 'text' => '', 'error' => ws_ai_refusal_words(ws_ai_refusal_name(), $problem, $response), 'cut' => false, 'refused' => true);
    }

    if ($problem !== '') {
        $error = ($problem === 'license') ? ws_ai_license_problem() : ws_ai_http_error($response);

        if ($error === '') {
            $agent = function_exists('ws_model_running') ? ws_model_running() : null;
            $error = $agent ? ws_model_loop_sentence($agent, 'unreachable') : lang('Pinegrap AI did not answer.');
        }

        return array('ok' => false, 'text' => '', 'error' => $error, 'cut' => false);
    }

    $answer = pg_ai_chat_answer($response['json']);

    return array('ok' => true, 'text' => $answer['text'], 'error' => '', 'cut' => $answer['cut']);
}

/**
 * The words of a chat completion's first choice and whether the model
 * stopped at the length it was given (finish_reason "length"). Pure.
 *
 * @param mixed $json the decoded answer
 * @return array('text' => string, 'cut' => bool)
 */
function pg_ai_chat_answer($json)
{
    $choice = (is_array($json) && isset($json['choices'][0]) && is_array($json['choices'][0])) ? $json['choices'][0] : array();
    $message = (isset($choice['message']) && is_array($choice['message'])) ? $choice['message'] : array();
    $content = isset($message['content']) ? $message['content'] : '';

    // Some servers answer with content parts rather than one string.
    if (is_array($content)) {
        $joined = '';

        foreach ($content as $part) {
            if (is_array($part) && isset($part['text'])) {
                $joined .= (string) $part['text'];
            } elseif (is_string($part)) {
                $joined .= $part;
            }
        }

        $content = $joined;
    }

    return array(
        'text' => ws_ai_clean(is_scalar($content) ? (string) $content : ''),
        'cut'  => isset($choice['finish_reason']) && ($choice['finish_reason'] === 'length'),
    );
}

/**
 * Translates a set of strings with Pinegrap AI, in small batches, each with
 * its context. A batch whose answer cannot be read, and a text whose answer
 * looks like its neighbour's, is retried once without the context; what still
 * fails is left out and $error says why.
 *
 * @param array  $strings  translation_strings rows
 * @param string $source
 * @param string $target
 * @param string $error    out
 * @param array  $doubtful out: string_id => true for the answers that still
 *                         look like another text's after the second try
 * @return array string_id => translated text
 */
function pg_tr_ai_translate($strings, $source, $target, &$error, &$doubtful = null)
{
    $error = '';
    $doubtful = array();
    $out = array();
    $instructions = pg_tr_ai_instructions($source, $target);
    $batch = array();
    $chars = 0;

    $flush = function () use (&$batch, &$chars, &$out, &$error, &$doubtful, $instructions, $target) {
        if (!$batch) {
            return true;
        }

        $items = pg_tr_package_items($batch, $target);
        $result = pg_tr_ai_batch($instructions, $items, $out);

        if (!$result['ok'] && ($result['error'] !== '')) {
            $error = $result['error'];
            $batch = array();
            $chars = 0;
            return false;
        }

        foreach ($result['answers'] as $id => $text) {
            $out[(int) $id] = $text;
        }

        foreach ($result['doubtful'] as $id => $yes) {
            $doubtful[(int) $id] = true;
        }

        $batch = array();
        $chars = 0;

        return true;
    };

    foreach ($strings as $string) {
        $length = mb_strlen((string) $string['source_text']);

        if ($batch && (($chars + $length > PG_TR_AI_BATCH_CHARS) || (count($batch) >= PG_TR_AI_BATCH_ITEMS))) {
            if (!$flush()) {
                return $out;
            }
        }

        $batch[] = $string;
        $chars += $length;
    }

    $flush();

    return $out;
}

/**
 * The tokens a batch's answer may run to. A translation is about as long as
 * its source, and a script such as Thai, Hindi or Chinese takes about a token
 * a character; a single text longer than the batch limit is a batch of its
 * own, so a fixed figure cut its answer off every time. Pure.
 *
 * @param array $items package items (text)
 * @return int
 */
function pg_tr_ai_max_tokens($items)
{
    $tokens = 0;

    foreach ((array) $items as $item) {
        $tokens += mb_strlen(isset($item['text']) ? (string) $item['text'] : '') + 50;
    }

    return (int) min(PG_TR_AI_MAX_TOKENS_CEILING, max(PG_TR_AI_MAX_TOKENS, $tokens));
}

/**
 * Whether an answer looks like another text's: the neighbour's
 * (pg_tr_answer_is_beside()), or out of all proportion to its source. The
 * source given back is not: "Blog" is "Blog". Pure.
 *
 * @param array  $item    package item
 * @param string $text    the answer
 * @param array  $answers string_id => the answers of the same run
 * @return bool
 */
function pg_tr_ai_answer_doubtful($item, $text, $answers)
{
    if (pg_tr_answer_is_beside($item, $text, $answers)) {
        return true;
    }

    $check = pg_tr_result_check($item['text'], $text, $item['format']);

    return $check['suspicious'] && (mb_strtolower(trim($text)) !== mb_strtolower(trim((string) $item['text'])));
}

/**
 * One batch: the call and the answer read as JSON. A second call, the last
 * one, is made with the bare texts when the first answer was not an object
 * (all of them), or for the answers that look like another text's
 * (pg_tr_ai_answer_doubtful()). What is no better then is kept and named in
 * 'doubtful', so that it is written marked suspicious.
 *
 * @param string        $instructions
 * @param array         $items   package items
 * @param array         $earlier string_id => answers of the run's batches before
 * @param callable|null $chat    asks the model, as pg_ai_chat() does
 * @return array('ok' => bool, 'answers' => array id => text, 'doubtful' => array id => true, 'error' => string)
 */
function pg_tr_ai_batch($instructions, $items, $earlier = array(), $chat = null)
{
    $chat = $chat ? $chat : 'pg_ai_chat';
    $by_id = array();

    foreach ($items as $item) {
        $by_id[(string) $item['string_id']] = $item;
    }

    $ask = function ($asked, $bare) use ($chat, $instructions) {
        $payload = array();

        foreach ($asked as $item) {
            $payload[] = pg_tr_ai_entry($item, $bare);
        }

        $messages = array(
            array('role' => 'system', 'content' => $instructions),
            array('role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        );
        $options = array('max_tokens' => pg_tr_ai_max_tokens($asked));

        if ($bare) {
            $messages[] = array('role' => 'user', 'content' => 'Answer with the JSON object only.');
            $options['temperature'] = 0.1;
        }

        $reply = call_user_func($chat, $messages, $options);
        $reply['answers'] = $reply['ok'] ? pg_tr_ai_parse_answer($reply['text']) : null;

        return $reply;
    };

    $reply = $ask($by_id, false);
    $bare = false;

    if ($reply['ok'] && ($reply['answers'] === null)) {
        // Once more, with the texts alone: context is what a small model
        // most often trips over.
        $reply = $ask($by_id, true);
        $bare = true;
    }

    if (!$reply['ok']) {
        return array('ok' => false, 'answers' => array(), 'doubtful' => array(), 'error' => $reply['error']);
    }

    $kept = array_intersect_key((array) $reply['answers'], $by_id);
    $doubtful = array();

    foreach ($kept as $id => $text) {
        if (pg_tr_ai_answer_doubtful($by_id[$id], $text, $kept + $earlier)) {
            $doubtful[$id] = true;
        }
    }

    if ($doubtful && !$bare) {
        $reply = $ask(array_intersect_key($by_id, $doubtful), true);

        // A second answer that could not be written leaves the first one.
        foreach (array_intersect_key((array) $reply['answers'], $doubtful) as $id => $text) {
            $check = pg_tr_result_check($by_id[$id]['text'], pg_tr_sanitize_incoming($text, $by_id[$id]['format']), $by_id[$id]['format']);

            if ($check['ok']) {
                $kept[$id] = $text;
                unset($doubtful[$id]);
            }
        }

        // Read again once all of them are in: a neighbour's may have changed.
        foreach (array_diff_key(array_intersect_key($by_id, $kept), $doubtful) as $id => $item) {
            if (isset($reply['answers'][$id]) && pg_tr_ai_answer_doubtful($item, $kept[$id], $kept + $earlier)) {
                $doubtful[$id] = true;
            }
        }
    }

    return array('ok' => true, 'answers' => $kept, 'doubtful' => $doubtful, 'error' => '');
}
