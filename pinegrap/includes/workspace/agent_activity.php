<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the registry's app and model agents did, on the Agents
 * card: their requests of the last 7 and 30 days by state, the next wake,
 * the push door's failures, and their newest waiting and failed requests
 * with Cancel, Ask again and Knock now. The tokens a request's answers
 * used are counted here too (ws_ai_usage_add()), for Pinegrap AI and the
 * model assistants, and shown as sums of 7 and 30 days; a model
 * assistant's monthly token limit is checked here before each of its steps
 * (ws_agent_token_refusal()).
 *
 * A request is matched to its agent by every value its row may carry
 * (ws_agent_activity_keys()), so older rows are still counted after the
 * request key's shape changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many waiting and failed requests an agent's block lists. */
define('WS_AGENT_ACTIVITY_LIST', 10);

/** The top of the INT UNSIGNED token columns of ws_ai_requests. */
define('WS_AI_TOKENS_MAX', 4294967295);

/* ---------------------------------------------------------------------------
   Pure helpers
   --------------------------------------------------------------------------- */

/**
 * Every ws_ai_requests.agent value a registry agent's requests may carry:
 * an app agent's rows were written as app:<id> and are written as
 * agent:<id>; a model agent's as model:<id>. Pure.
 *
 * @param array $agent kind, id
 * @return string[] empty for Claude's row or a bad id
 */
function ws_agent_activity_keys($agent)
{
    $id = (int) ($agent['id'] ?? 0);

    if ($id <= 0) {
        return array();
    }

    switch ((string) ($agent['kind'] ?? '')) {
        case 'app':
            return array('agent:' . $id, 'app:' . $id);

        case 'model':
            return array('model:' . $id);
    }

    return array();
}

/**
 * The SQL condition over ws_ai_requests for the requests of registry
 * agents: every value their rows may carry (ws_agent_activity_keys()), an
 * older app:<id> row only on a message, as the API's agent filter reads it
 * (ws_api_assistant_requests_registry_where()): an application's proposal
 * carries app:<api app id> too, never on a message, and is no agent's
 * request. Pure.
 *
 * @param array[] $agents kind, id
 * @return string '' when none of them is a registry agent
 */
function ws_agent_activity_where($agents)
{
    $plain = array();
    $older = array();

    // The keys are built from integer ids, so they need no escaping.
    foreach ((array) $agents as $agent) {
        foreach (ws_agent_activity_keys($agent) as $key) {
            if (strpos($key, 'app:') === 0) {
                $older[] = "'" . $key . "'";
            } else {
                $plain[] = "'" . $key . "'";
            }
        }
    }

    $parts = array();

    if (!empty($plain)) {
        $parts[] = "(agent IN (" . implode(', ', $plain) . "))";
    }

    if (!empty($older)) {
        $parts[] = "(agent IN (" . implode(', ', $older) . ") AND message_id > 0)";
    }

    return empty($parts) ? '' : '(' . implode(' OR ', $parts) . ')';
}

/**
 * The registry agent's id a ws_ai_requests.agent value names, in either
 * shape. Pure.
 *
 * @param string $value agent:<id> | app:<id> | model:<id>
 * @return int 0 for any other value
 */
function ws_agent_activity_agent_id($value)
{
    return preg_match('/^(agent|app|model):([1-9][0-9]*)$/', (string) $value, $match) ? (int) $match[2] : 0;
}

/**
 * The column a request's status is counted under. Pure.
 *
 * @param string $status
 * @return string waiting | answered | failed | cancelled
 */
function ws_agent_activity_bucket($status)
{
    switch ((string) $status) {
        case 'answered':
        case 'failed':
        case 'cancelled':
            return (string) $status;
    }

    return 'waiting';
}

/**
 * The counts of every agent from grouped rows: the last 30 days, and the
 * last 7 within them. Pure.
 *
 * @param array[] $rows agent, status, week (1: within 7 days), n
 * @return array agent id => d7 => bucket => n, d30 => bucket => n
 */
function ws_agent_activity_counts($rows)
{
    $empty = array('waiting' => 0, 'answered' => 0, 'failed' => 0, 'cancelled' => 0);
    $out = array();

    foreach ((array) $rows as $row) {
        $id = ws_agent_activity_agent_id((string) ($row['agent'] ?? ''));

        if ($id <= 0) {
            continue;
        }

        if (!isset($out[$id])) {
            $out[$id] = array('d7' => $empty, 'd30' => $empty);
        }

        $bucket = ws_agent_activity_bucket((string) ($row['status'] ?? ''));
        $n = (int) ($row['n'] ?? 0);

        $out[$id]['d30'][$bucket] += $n;

        if ((int) ($row['week'] ?? 0) === 1) {
            $out[$id]['d7'][$bucket] += $n;
        }
    }

    return $out;
}

/**
 * One period's counts in words, the empty buckets left out. Pure.
 *
 * @param array $counts bucket => n
 * @return string
 */
function ws_agent_activity_counts_text($counts)
{
    $n = function ($bucket) use ($counts) {
        return (int) ($counts[$bucket] ?? 0);
    };
    $parts = array();

    if ($n('waiting') > 0) {
        $parts[] = lang(array('string' => '{var:1} waiting', 'vars' => $n('waiting')));
    }

    if ($n('answered') > 0) {
        $parts[] = lang(array('string' => '{var:1} answered', 'vars' => $n('answered')));
    }

    if ($n('failed') > 0) {
        $parts[] = lang(array('string' => '{var:1} failed', 'vars' => $n('failed')));
    }

    if ($n('cancelled') > 0) {
        $parts[] = lang(array('string' => '{var:1} cancelled', 'vars' => $n('cancelled')));
    }

    return empty($parts) ? lang('no requests') : implode(', ', $parts);
}

/**
 * The tokens one answer used, from its usage, with the part of the input the
 * provider read from or wrote to its prompt cache. Pure.
 *
 * - OpenAI shape (chat completions, also Gemini's OpenAI endpoint):
 *   prompt_tokens and completion_tokens; prompt_tokens already holds
 *   prompt_tokens_details.cached_tokens, the part read from the cache
 *   (DeepSeek: prompt_cache_hit_tokens; a gateway in front of Claude:
 *   cache_read_input_tokens, never added to prompt_tokens). Thinking that
 *   completion_tokens leaves out is what total_tokens holds beyond both.
 * - Responses shape: input_tokens and output_tokens, with
 *   input_tokens_details.cached_tokens inside input_tokens.
 * - Anthropic shape: input_tokens holds only what came after the last cache
 *   mark; cache_read_input_tokens and cache_creation_input_tokens are beside
 *   it, so they are added to give everything that was sent.
 * - Gemini's own shape (usageMetadata at the top): promptTokenCount holds
 *   cachedContentTokenCount; the output is candidatesTokenCount plus
 *   thoughtsTokenCount.
 *
 * A provider that sends no usage counts nothing.
 *
 * @param mixed $json the decoded answer
 * @return array in (everything sent, the cached part included), out,
 *               cache_read, cache_written (int, never below 0), and advisor:
 *               the tokens of a second model the gateway asked during the
 *               call, which are in none of the others and added to none
 */
function ws_ai_usage_tokens($json)
{
    // Each figure is held to the INT UNSIGNED columns' range: compared as a
    // float first, so a huge or exponent figure never wraps to a negative
    // int, and an UPDATE past the column's top is never refused.
    $number = function ($value) {
        return is_numeric($value) ? (int) max(0, min(WS_AI_TOKENS_MAX, (float) $value)) : 0;
    };
    $sum = function () {
        return (int) min(WS_AI_TOKENS_MAX, array_sum(func_get_args()));
    };

    if (is_array($json) && !isset($json['usage']) && isset($json['usageMetadata']) && is_array($json['usageMetadata'])) {
        $meta = $json['usageMetadata'];

        return array(
            'in'            => $number($meta['promptTokenCount'] ?? 0),
            'out'           => $sum($number($meta['candidatesTokenCount'] ?? 0), $number($meta['thoughtsTokenCount'] ?? 0)),
            'cache_read'    => min($number($meta['cachedContentTokenCount'] ?? 0), $number($meta['promptTokenCount'] ?? 0)),
            'cache_written' => 0,
            'advisor'       => 0,
        );
    }

    $usage = (is_array($json) && isset($json['usage']) && is_array($json['usage'])) ? $json['usage'] : array();
    $read = function ($names) use ($usage, $number) {
        foreach ($names as $name) {
            if (isset($usage[$name]) && is_numeric($usage[$name])) {
                return $number($usage[$name]);
            }
        }

        return 0;
    };

    $in = $read(array('prompt_tokens', 'input_tokens'));
    $out = $read(array('completion_tokens', 'output_tokens'));
    $advisor = $read(array('advisor_tokens'));

    // Anthropic's own shape: input_tokens is only what followed the last
    // cache mark. An OpenAI-compatible gateway in front of Claude sends the
    // same keys beside prompt_tokens, which already holds them all.
    $openai = isset($usage['prompt_tokens']) && is_numeric($usage['prompt_tokens']);

    if (!$openai && (array_key_exists('cache_read_input_tokens', $usage) || array_key_exists('cache_creation_input_tokens', $usage))) {
        $cache_read = $read(array('cache_read_input_tokens'));
        $cache_written = $read(array('cache_creation_input_tokens'));

        return array('in' => $sum($in, $cache_read, $cache_written), 'out' => $out, 'cache_read' => $cache_read, 'cache_written' => $cache_written, 'advisor' => $advisor);
    }

    // Gemini's OpenAI address leaves the thinking out of completion_tokens
    // and holds it in total_tokens alone; it is paid for as output.
    $total = $read(array('total_tokens'));

    if ($openai && ($total > $sum($in, $out))) {
        $out = $total - $in;
    }

    $cache_read = 0;

    foreach (array('prompt_tokens_details', 'input_tokens_details') as $details) {
        if (isset($usage[$details]) && is_array($usage[$details]) && isset($usage[$details]['cached_tokens'])) {
            $cache_read = $number($usage[$details]['cached_tokens']);
            break;
        }
    }

    // DeepSeek's own name (prompt_tokens holds it), then Anthropic's key
    // as a gateway passes it on.
    if ($cache_read === 0) {
        $cache_read = $read(array('prompt_cache_hit_tokens', 'cache_read_input_tokens'));
    }

    return array('in' => $in, 'out' => $out, 'cache_read' => min($cache_read, $in), 'cache_written' => 0, 'advisor' => $advisor);
}

/**
 * The tokens of the last 30 days, and of the last 7 within them, from rows
 * already narrowed to one agent: sent (in, the cached part included), read
 * from the provider's cache (cached; 0 before its column) and answered
 * (out). Pure.
 *
 * @param array[] $rows week (1: within 7 days), tokens_in, tokens_out, tokens_cached
 * @return array d7 => in, out, cached; d30 => in, out, cached
 */
function ws_ai_tokens_periods($rows)
{
    $out = array('d7' => array('in' => 0, 'out' => 0, 'cached' => 0), 'd30' => array('in' => 0, 'out' => 0, 'cached' => 0));

    foreach ((array) $rows as $row) {
        $in = max(0, (int) ($row['tokens_in'] ?? 0));
        $used = max(0, (int) ($row['tokens_out'] ?? 0));
        $cached = min($in, max(0, (int) ($row['tokens_cached'] ?? 0)));

        foreach (((int) ($row['week'] ?? 0) === 1) ? array('d30', 'd7') : array('d30') as $period) {
            $out[$period]['in'] += $in;
            $out[$period]['out'] += $used;
            $out[$period]['cached'] += $cached;
        }
    }

    return $out;
}

/**
 * The tokens of every registry agent from grouped rows, both request key
 * shapes summed. Pure.
 *
 * @param array[] $rows agent, week, tokens_in, tokens_out
 * @return array agent id => ws_ai_tokens_periods()
 */
function ws_agent_activity_tokens($rows)
{
    $grouped = array();

    foreach ((array) $rows as $row) {
        $id = ws_agent_activity_agent_id((string) ($row['agent'] ?? ''));

        if ($id > 0) {
            $grouped[$id][] = $row;
        }
    }

    return array_map('ws_ai_tokens_periods', $grouped);
}

/**
 * One period's tokens in words, with the part of the input read from the
 * provider's cache when there was one. Pure but for the site's number
 * separators.
 *
 * @param array $period in, out, cached
 * @return string
 */
function ws_ai_tokens_text($period)
{
    $format = function ($n) {
        return function_exists('pg_format_number') ? pg_format_number((int) $n, 0) : number_format((int) $n);
    };
    $cached = (int) ($period['cached'] ?? 0);

    if ($cached > 0) {
        return lang(array('string' => '{var:1} in ({var:2} from the cache), {var:3} out', 'vars' => array($format($period['in'] ?? 0), $format($cached), $format($period['out'] ?? 0))));
    }

    return lang(array('string' => '{var:1} in, {var:2} out', 'vars' => array($format($period['in'] ?? 0), $format($period['out'] ?? 0))));
}

/**
 * The tokens of 7 and 30 days in one line. Pure but for the site's number
 * separators.
 *
 * @param array $tokens ws_ai_tokens_periods()
 * @return string
 */
function ws_ai_tokens_line($tokens)
{
    return lang(array('string' => 'Tokens, last 7 days: {var:1}; last 30 days: {var:2}', 'vars' => array(ws_ai_tokens_text($tokens['d7'] ?? array()), ws_ai_tokens_text($tokens['d30'] ?? array()))));
}

/**
 * A monthly token limit as typed on a model assistant's form: empty is 0
 * (none), otherwise a whole number up to the column's 4,294,967,295,
 * separators only between groups of three digits. Pure.
 *
 * @param mixed $raw
 * @return array ok, value (int), error
 */
function ws_agent_token_limit_check($raw)
{
    // Separators only between groups of three digits (pg_whole_number_digits()).
    $text = pg_whole_number_digits($raw);

    if ($text === '') {
        return array('ok' => true, 'value' => 0, 'error' => '');
    }

    if (($text === null) || (preg_match('/^[0-9]{1,10}$/', $text) !== 1) || ((float) $text > 4294967295)) {
        return array('ok' => false, 'value' => 0, 'error' => lang('Give the monthly token limit as a whole number, or 0 for none.'));
    }

    return array('ok' => true, 'value' => (int) $text, 'error' => '');
}

/**
 * Whether a month's tokens have reached the limit; 0 is no limit. Pure.
 *
 * @param int $used
 * @param int $limit
 * @return bool
 */
function ws_agent_token_limit_reached($used, $limit)
{
    return ((int) $limit > 0) && ((int) $used >= (int) $limit);
}

/**
 * The first second of the calendar month a time falls in, in the site's
 * time zone. Pure.
 *
 * @param int $now
 * @return int
 */
function ws_agent_month_start($now)
{
    return (int) mktime(0, 0, 0, (int) date('n', (int) $now), 1, (int) date('Y', (int) $now));
}

/**
 * The sentence a request gets when its assistant has used its month's
 * tokens: names the assistant and the limit.
 *
 * @param string $name
 * @param int    $limit
 * @return string
 */
function ws_agent_token_limit_sentence($name, $limit)
{
    $format = function_exists('pg_format_number') ? pg_format_number((int) $limit, 0) : number_format((int) $limit);

    return lang(array('string' => '{var:1} has used its monthly limit of {var:2} tokens; it answers again next month or when the limit is raised.', 'vars' => array((string) $name, $format)));
}

/**
 * This month's tokens of a limit, in words. Pure but for the site's number
 * separators.
 *
 * @param int $used
 * @param int $limit
 * @return string
 */
function ws_agent_token_limit_text($used, $limit)
{
    $format = function ($n) {
        return function_exists('pg_format_number') ? pg_format_number((int) $n, 0) : number_format((int) $n);
    };

    return lang(array('string' => 'This month: {var:1} of {var:2} tokens', 'vars' => array($format($used), $format($limit))));
}

/**
 * Which buttons a request's line offers its reader: Cancel while it waits,
 * Ask again when it failed on a message that may still be answered, Knock
 * now while it waits on a push door. The one who asked and an administrator
 * use them, as an MCP agent's Cancel. Pure.
 *
 * @param array $viewer       id, role
 * @param array $row          ws_ai_requests: status, requested_by, message_id, channel_id
 * @param array $agent        ws_agent_shape(): kind, status, door_kind
 * @param bool  $message_open false when the request's message was deleted or
 *                            is in an earlier version of the conversation
 *                            (ws_agent_request_message_refusal())
 * @param bool  $can_post     false when the reader may no longer write in the
 *                            request's channel (ws_can_post_channel()): asking
 *                            again is asking there
 * @return array cancel, retry, knock (bool)
 */
function ws_agent_activity_actions($viewer, $row, $agent, $message_open = true, $can_post = true)
{
    $none = array('cancel' => false, 'retry' => false, 'knock' => false);

    if (!is_array($viewer) || !(((int) $viewer['id'] === (int) ($row['requested_by'] ?? 0)) || ((int) $viewer['role'] === 0))) {
        return $none;
    }

    $status = (string) ($row['status'] ?? '');
    $active = ((string) ($agent['status'] ?? '') === 'active');

    return array(
        'cancel' => in_array($status, array('queued', 'sent', 'running'), true),
        'retry'  => ($status === 'failed') && $active && $message_open && $can_post && ((int) ($row['message_id'] ?? 0) > 0) && ((int) ($row['channel_id'] ?? 0) > 0),
        'knock'  => ($status === 'queued') && $active && ((string) ($agent['kind'] ?? '') === 'app') && ((string) ($agent['door_kind'] ?? '') === 'push'),
    );
}

/**
 * Whether a failed request was asked again already: a newer request of the
 * same agent on the same message is still waiting or being answered. Its
 * Ask again would queue a second one beside it. Pure.
 *
 * @param array   $row  ws_ai_requests: id, message_id
 * @param array[] $rows the same agent's requests: id, status, message_id
 * @return bool
 */
function ws_agent_activity_asked_again($row, $rows)
{
    $message_id = (int) ($row['message_id'] ?? 0);

    if ($message_id <= 0) {
        return false;
    }

    foreach ((array) $rows as $other) {
        if (((int) ($other['message_id'] ?? 0) === $message_id) && ((int) ($other['id'] ?? 0) > (int) ($row['id'] ?? 0))
            && (ws_agent_activity_bucket((string) ($other['status'] ?? '')) === 'waiting')) {
            return true;
        }
    }

    return false;
}

/**
 * Why a request's message may not be asked about again: it is gone, deleted,
 * or in an earlier version of a cleared conversation, which is kept as it
 * was. The sentence an answer to it meets (ws_message_parent_refusal()).
 * Pure: the row and its channel's floor are read by the caller.
 *
 * @param array|null $message ws_messages row, null when it is gone
 * @param int        $floor   ws_channel_floor() of the message's channel
 * @return string '' when it may be asked about
 */
function ws_agent_request_message_refusal($message, $floor)
{
    return ws_message_parent_refusal($message, is_array($message) ? (int) $message['channel_id'] : 0, (int) $floor);
}

/**
 * The refusal of ws_agent_request_message_refusal() for a request's row,
 * read from the database; '' for a request asked by no message.
 *
 * @param array $row ws_ai_requests: message_id
 * @return string
 */
function ws_agent_request_message_check($row)
{
    if ((int) ($row['message_id'] ?? 0) <= 0) {
        return '';
    }

    $message = ws_message((int) $row['message_id']);

    return ws_agent_request_message_refusal($message, is_array($message) ? ws_channel_floor((int) $message['channel_id']) : 0);
}

/**
 * Where a request was asked, as its reader may see it: the channel's name
 * and the message's link, or neither when the reader may not read the
 * channel. A wake has no message: its channel alone. Pure.
 *
 * @param array       $row          channel_id, message_id
 * @param string|null $channel_name null when the channel is gone
 * @param bool        $can_read     ws_can_read_channel() for the reader
 * @param bool        $message_here false when the message was deleted: the
 *                                  link opens the channel, not a message
 *                                  that is no longer there
 * @return array name ('' when hidden), url ('' when none)
 */
function ws_agent_activity_place($row, $channel_name, $can_read, $message_here = true)
{
    $channel_id = (int) ($row['channel_id'] ?? 0);

    if (($channel_id <= 0) || ($channel_name === null) || !$can_read) {
        return array('name' => '', 'url' => '');
    }

    $message_id = $message_here ? (int) ($row['message_id'] ?? 0) : 0;

    return array(
        'name' => '#' . $channel_name,
        'url'  => 'workspace.php?channel=' . $channel_id . (($message_id > 0) ? '&message=' . $message_id : ''),
    );
}

/**
 * A request's row as its line is said to a reader: the failure or
 * cancellation text (an application agent's own words, a provider's error)
 * is about the conversation, so a reader who may not read the request's
 * channel, or whose channel is gone, gets the state without it. A wake asked
 * in no channel keeps it. Pure.
 *
 * @param array $row      ws_ai_requests: channel_id, error
 * @param bool  $can_read the reader may read the request's channel, and it is there
 * @return array the row, its error emptied when hidden
 */
function ws_agent_activity_shown_row($row, $can_read)
{
    if (((int) ($row['channel_id'] ?? 0) > 0) && !$can_read) {
        $row['error'] = '';
    }

    return $row;
}

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * The counts of every registry agent over the last 30 days.
 *
 * @param array[] $agents ws_agent_shape()
 * @return array ws_agent_activity_counts()
 */
function ws_agent_activity_read_counts($agents)
{
    $where = ws_agent_activity_where($agents);

    if (($where === '') || !ws_ai_schema_ready()) {
        return array();
    }

    $now = time();
    $tokens = ws_ai_tokens_ready() ? ', SUM(tokens_in) AS tokens_in, SUM(tokens_out) AS tokens_out' . (ws_ai_tokens_cached_ready() ? ', SUM(tokens_cached) AS tokens_cached' : '') : '';
    $rows = (array) db_items("SELECT agent, status, (created_at > '" . ($now - 7 * 86400) . "') AS week, COUNT(*) AS n" . $tokens . "
        FROM ws_ai_requests
        WHERE " . $where . " AND created_at > '" . ($now - 30 * 86400) . "'
        GROUP BY agent, status, week");
    $counts = ws_agent_activity_counts($rows);

    foreach (ws_agent_activity_tokens($rows) as $id => $periods) {
        if (isset($counts[$id])) {
            $counts[$id]['tokens'] = $periods;
        }
    }

    return $counts;
}

/**
 * Whether the schema step that added the token columns has run.
 *
 * @return bool
 */
function ws_ai_tokens_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_ai_requests', 'tokens_in') && pg_schema_has('ws_ai_requests', 'tokens_out');
    }

    return $ready;
}

/**
 * The request whose answers are counted now: set by the shared loop around
 * each ws_ai_step(), 0 outside it, so a call that answers no request (a
 * translation, a bulk text, the connection try) counts nothing.
 *
 * @param int|false $set a request id to hold, 0 to let go, false to read
 * @return int
 */
function ws_ai_usage_request($set = false)
{
    static $request_id = 0;

    if ($set !== false) {
        $request_id = max(0, (int) $set);
    }

    return $request_id;
}

/**
 * Adds one answer's tokens to the request being answered. The advisor's go
 * beside them on the job of the request (ws_assist_advisor_add()); a request
 * outside a job keeps none.
 *
 * @param array $response ws_ai_http()
 * @return void
 */
function ws_ai_usage_add($response)
{
    $request_id = ws_ai_usage_request();

    if (($request_id <= 0) || !is_array($response) || !ws_ai_tokens_ready()) {
        return;
    }

    $tokens = ws_ai_usage_tokens($response['json'] ?? null);

    if ($tokens['advisor'] > 0) {
        ws_assist_advisor_add($request_id, $tokens['advisor']);
    }

    if (($tokens['in'] + $tokens['out']) <= 0) {
        return;
    }

    if (ws_ai_tokens_cached_ready()) {
        db_q("UPDATE ws_ai_requests SET tokens_in = LEAST(tokens_in + ?, " . WS_AI_TOKENS_MAX . "), tokens_out = LEAST(tokens_out + ?, " . WS_AI_TOKENS_MAX . "),
            tokens_cached = LEAST(tokens_cached + ?, " . WS_AI_TOKENS_MAX . ") WHERE id = ?",
            array($tokens['in'], $tokens['out'], $tokens['cache_read'], $request_id));

        return;
    }

    db_q("UPDATE ws_ai_requests SET tokens_in = LEAST(tokens_in + ?, " . WS_AI_TOKENS_MAX . "), tokens_out = LEAST(tokens_out + ?, " . WS_AI_TOKENS_MAX . ") WHERE id = ?",
        array($tokens['in'], $tokens['out'], $request_id));
}

/**
 * Whether the schema step that added tokens_cached (the input tokens a
 * provider read from its prompt cache) to ws_ai_requests and ws_assist_jobs
 * has run.
 *
 * @return bool
 */
function ws_ai_tokens_cached_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_ai_tokens_ready() && pg_schema_has('ws_ai_requests', 'tokens_cached') && pg_schema_has('ws_assist_jobs', 'tokens_cached');
    }

    return $ready;
}

/**
 * The SQL that sets a job's token columns to the sums of its requests:
 * tokens_in, tokens_out and, once its schema step ran, tokens_cached.
 *
 * @param int $job_id ws_assist_jobs.id
 * @return string the SET list, without the word SET
 */
function ws_assist_job_tokens_set($job_id)
{
    $job_id = (int) $job_id;
    $set = array();
    $columns = ws_ai_tokens_cached_ready() ? array('tokens_in', 'tokens_out', 'tokens_cached') : array('tokens_in', 'tokens_out');

    foreach ($columns as $column) {
        $set[] = $column . " = (SELECT COALESCE(SUM(" . $column . "), 0) FROM ws_ai_requests WHERE assist_job_id = '" . $job_id . "')";
    }

    return implode(', ', $set);
}

/**
 * Whether the schema step that added ws_agents.token_limit has run.
 *
 * @return bool
 */
function ws_agent_token_limit_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_ai_tokens_ready() && pg_schema_has('ws_agents', 'token_limit');
    }

    return $ready;
}

/**
 * A model assistant's monthly token limit, 0 for none.
 *
 * @param int $agent_id
 * @return int
 */
function ws_agent_token_limit($agent_id)
{
    if (((int) $agent_id <= 0) || !ws_agent_token_limit_ready()) {
        return 0;
    }

    return (int) db_value("SELECT token_limit FROM ws_agents WHERE id = '" . (int) $agent_id . "' AND kind = 'model'");
}

/**
 * Stores a model assistant's monthly token limit.
 *
 * @param int $agent_id
 * @param int $limit
 * @return void
 */
function ws_agent_token_limit_save($agent_id, $limit)
{
    if (((int) $agent_id <= 0) || !ws_agent_token_limit_ready()) {
        return;
    }

    db_q("UPDATE ws_agents SET token_limit = ? WHERE id = ? AND kind = 'model'", array(max(0, (int) $limit), (int) $agent_id));
}

/**
 * A model assistant's tokens in the calendar month so far: over its
 * requests made since the month began, and its tests' own.
 *
 * @param int $agent_id
 * @return int
 */
function ws_agent_month_tokens($agent_id)
{
    if (((int) $agent_id <= 0) || !ws_ai_tokens_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests
        WHERE agent = 'model:" . (int) $agent_id . "' AND created_at >= '" . ws_agent_month_start(time()) . "'")
        + ws_agent_test_tokens(pg_config_text('ws_model_test_spent_' . (int) $agent_id), ws_agent_month_start(time()));
}

/**
 * The tokens a model assistant's ability tests spent in a month, out of
 * what ws_model_test_spend() keeps; 0 for another month's. Pure.
 *
 * @param string $kept        the config_text row
 * @param int    $month_start ws_agent_month_start()
 * @return int
 */
function ws_agent_test_tokens($kept, $month_start)
{
    $spent = ($kept === '') ? null : json_decode($kept, true);

    return (is_array($spent) && ((int) ($spent['month'] ?? 0) === (int) $month_start)) ? max(0, (int) ($spent['tokens'] ?? 0)) : 0;
}

/**
 * Why a model assistant may not run now for its tokens: the sentence of
 * ws_agent_token_limit_sentence() once the month's tokens reach its limit,
 * '' otherwise.
 *
 * @param array $agent the raw row: id, name, token_limit
 * @return string
 */
function ws_agent_token_refusal($agent)
{
    if (!is_array($agent) || !ws_agent_token_limit_ready()) {
        return '';
    }

    $limit = (int) ($agent['token_limit'] ?? 0);

    if (($limit <= 0) || !ws_agent_token_limit_reached(ws_agent_month_tokens((int) $agent['id']), $limit)) {
        return '';
    }

    return ws_agent_token_limit_sentence((string) $agent['name'], $limit);
}

/**
 * Pinegrap AI's own tokens over the last 30 days.
 *
 * @return array ws_ai_tokens_periods()
 */
function ws_ai_read_tokens()
{
    if (!ws_ai_schema_ready() || !ws_ai_tokens_ready()) {
        return ws_ai_tokens_periods(array());
    }

    $now = time();

    return ws_ai_tokens_periods((array) db_items("SELECT (created_at > '" . ($now - 7 * 86400) . "') AS week, SUM(tokens_in) AS tokens_in, SUM(tokens_out) AS tokens_out" . (ws_ai_tokens_cached_ready() ? ', SUM(tokens_cached) AS tokens_cached' : '') . "
        FROM ws_ai_requests
        WHERE agent = 'ai' AND created_at > '" . ($now - 30 * 86400) . "'
        GROUP BY week"));
}

/**
 * An agent's newest waiting and failed requests.
 *
 * @param array $agent ws_agent_shape()
 * @return array[] ws_ai_requests rows with channel_name, channel_kind
 */
function ws_agent_activity_open($agent)
{
    $keys = array_map(function ($key) {
        return "'" . e($key) . "'";
    }, ws_agent_activity_keys($agent));

    if (empty($keys) || !ws_ai_schema_ready()) {
        return array();
    }

    return (array) db_items("SELECT r.*, c.name AS channel_name
        FROM ws_ai_requests r
        LEFT JOIN ws_channels c ON c.id = r.channel_id
        WHERE r.agent IN (" . implode(', ', $keys) . ") AND r.status IN ('queued', 'sent', 'running', 'failed')
        ORDER BY r.id DESC
        LIMIT " . WS_AGENT_ACTIVITY_LIST);
}

/**
 * One request of an agent, with the agent it belongs to.
 *
 * @param int $request_id
 * @return array|null row, agent (ws_agent_shape())
 */
function ws_agent_activity_request($request_id)
{
    if (!ws_agents_ready() || !ws_ai_schema_ready() || ((int) $request_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");
    $agent = $row ? ws_agent(ws_agent_activity_agent_id((string) $row['agent'])) : null;

    if (!$agent || !in_array((string) $row['agent'], ws_agent_activity_keys($agent), true)) {
        return null;
    }

    return array('row' => $row, 'agent' => $agent);
}

/* ---------------------------------------------------------------------------
   Acting
   --------------------------------------------------------------------------- */

/**
 * Cancel, Ask again or Knock now from the Agents card.
 *
 * @param array    $viewer
 * @param string   $action agent_request_cancel | agent_request_retry | agent_request_knock
 * @param liveform $liveform
 * @param int      $request_id the Site Settings button's value
 * @param bool     $after_save the dialog ran it after its pane was saved: a
 *                 refusal is a warning then
 */
function ws_agent_activity_post($viewer, $action, $liveform, $request_id, $after_save = false)
{
    $found = ws_agent_activity_request((int) $request_id);

    if (!$found) {
        $after_save ? $liveform->add_warning(lang('That request could not be found.')) : $liveform->add_error(lang('That request could not be found.'));
        return;
    }

    $row = $found['row'];
    $agent = $found['agent'];
    // The message is not read here: ws_agent_activity_retry() refuses a
    // kept or deleted one with its own sentence.
    $may = ws_agent_activity_actions($viewer, $row, $agent);

    if ($action === 'agent_request_cancel') {
        $error = $may['cancel'] ? ws_agent_activity_cancel($viewer, $row, $agent) : lang('Only the person who asked, or an administrator, can stop it.');
    } elseif ($action === 'agent_request_retry') {
        $error = $may['retry'] ? ws_agent_activity_retry($viewer, $row, $agent) : lang('Only a failed request can be asked again, by the person who asked or an administrator.');
    } else {
        $error = $may['knock'] ? (ws_agent_knock(db_item("SELECT * FROM ws_agents WHERE id = '" . (int) $agent['id'] . "'"), (int) $row['id']) ? '' : lang('The push door did not answer.'))
            : lang('Only a waiting request of a push door can be knocked, by the person who asked or an administrator.');
    }

    if ($error !== '') {
        $after_save ? $liveform->add_warning(h($error)) : $liveform->add_error(h($error));
        return;
    }

    $liveform->add_notice(h(($action === 'agent_request_cancel') ? lang('The request was cancelled.')
        : (($action === 'agent_request_retry') ? lang('The agent was asked again.') : lang('The push door was knocked.'))));
}

/**
 * Cancels a waiting request; the line under its message says who stopped
 * it. An agent that claimed it is refused when it answers.
 *
 * @param array $viewer
 * @param array $row
 * @param array $agent
 * @return string '' when cancelled, else why not
 */
function ws_agent_activity_cancel($viewer, $row, $agent)
{
    $reason = lang(array('string' => 'Stopped by {var:1}.', 'vars' => ws_person_name((int) $viewer['id'])));

    // The shared cancel also lets a flow's agent box waiting on the request
    // go on now, not at its hourly look.
    if (!ws_agent_request_cancel((int) $row['id'], $reason)) {
        return lang('The request had already ended.');
    }

    if ((int) $row['message_id'] > 0) {
        if (((string) $agent['kind'] === 'app') && ((int) $agent['app_id'] > 0)) {
            ws_agent_react((int) $agent['app_id'], (int) $row['message_id'], '👀', false);
        } else {
            ws_message_touch((int) $row['message_id']);
        }
    }

    return '';
}

/**
 * Asks a failed request's agent again: a new request for the same message,
 * through the usual door and under the brakes, while the channel still
 * allows the agent.
 *
 * @param array $viewer
 * @param array $row
 * @param array $agent
 * @return string '' when asked, else why not
 */
function ws_agent_activity_retry($viewer, $row, $agent)
{
    // A deleted message, or one in an earlier version of the conversation,
    // is kept as it was: no new request and no mark on it.
    $refused = ws_agent_request_message_check($row);

    if ($refused !== '') {
        return $refused;
    }

    // Asking again is asking in the channel: one who left it, lost it or
    // sees it archived may not.
    $channel = ws_channel((int) $row['channel_id']);

    if (!is_array($channel) || !ws_can_post_channel($viewer, $channel)) {
        return lang('You cannot write in this channel.');
    }

    $rows = ws_agent_reach_rows($channel);
    $channel_row = null;

    foreach ($rows as $candidate) {
        if ((int) $candidate['id'] === (int) $agent['id']) {
            $channel_row = $candidate;
        }
    }

    $value = $channel_row ? ws_agent_request_value($channel_row) : '';

    if ($value === '') {
        return lang('The channel no longer allows this agent.');
    }

    // A second press, or a second person, while the first new request waits.
    // Two presses sent at once are taken one after the other: the second
    // finds the first one's request.
    $lock = 'pg_ws_agent_retry_' . (int) $agent['id'] . '_' . (int) $row['message_id'];

    if ((int) db_value("SELECT GET_LOCK('" . $lock . "', 5)") !== 1) {
        return lang('The agent is already being asked about this message again.');
    }

    $error = ws_agent_activity_retry_locked($viewer, $row, $agent, $rows, $channel_row, $value);
    db_value("SELECT RELEASE_LOCK('" . $lock . "')");

    return $error;
}

/**
 * The part of ws_agent_activity_retry() taken under its lock: the newer
 * request looked for, the brakes, the new request written and knocked.
 *
 * @param array   $viewer
 * @param array   $row         the failed request
 * @param array   $agent       ws_agent_shape()
 * @param array[] $rows        ws_agent_reach_rows() of the channel
 * @param array   $channel_row the agent's row among them
 * @param string  $value       ws_agent_request_value() of that row
 * @return string '' when asked, else why not
 */
function ws_agent_activity_retry_locked($viewer, $row, $agent, $rows, $channel_row, $value)
{
    $newer = (array) db_items("SELECT id, status, message_id FROM ws_ai_requests
        WHERE " . ws_agent_activity_where(array($agent)) . " AND message_id = '" . (int) $row['message_id'] . "' AND id > '" . (int) $row['id'] . "'
            AND status IN ('queued', 'sent', 'running')");

    if (ws_agent_activity_asked_again($row, $newer)) {
        return lang('The agent is already being asked about this message again.');
    }

    $apps = array_values(array_filter(array_map(function ($candidate) {
        return (int) $candidate['app_id'];
    }, $rows)));

    // A person presses Ask again: the hour does not hold it (agent_wait.php).
    if (ws_agent_brake(ws_agent_chain_depth(ws_agent_chain((int) $row['message_id'], $apps)), 0) !== '') {
        return lang('Agents have answered one another too many times in a row. A person\'s message starts the count again.');
    }

    // A request made of several messages that waited asks all of them again.
    $note = empty(ws_agent_waited_of($row)) ? 'NULL' : "'" . e((string) $row['note_text']) . "'";
    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, note_text, mcp_task_note, created_at" . $pv_column . ")
        VALUES ('" . (int) $row['channel_id'] . "', '" . (int) $row['message_id'] . "', '" . (int) $viewer['id'] . "', 'queued', '" . e($value) . "', " . $note . ", '" . ws_agent_wake_cause(true) . "', '" . time() . "'" . $pv_value . ")");

    $request_id = (int) mysqli_insert_id(db::$con);

    if ($request_id <= 0) {
        return lang('The request could not be saved.');
    }

    // The lines a talk's request held are told to the new one.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    ws_talk_added_carry((int) $row['id'], $request_id);

    if (((string) $channel_row['kind'] === 'app') && ((string) $channel_row['door_kind'] === 'push')) {
        ws_agent_knock($channel_row, $request_id);
    }

    ws_message_touch((int) $row['message_id']);

    return '';
}

/* ---------------------------------------------------------------------------
   The card
   --------------------------------------------------------------------------- */

/**
 * An agent's activity in its drawer on the Agents card.
 *
 * @param array  $viewer
 * @param array  $agent  ws_agent_shape()
 * @param array  $counts ws_agent_activity_counts() of every agent
 * @param string $form   the Site Settings form's id: a row's buttons are
 *                       named submit buttons of that form (ws_agent_request_cancel,
 *                       _retry, _knock, value the request's id)
 * @return string
 */
function ws_agent_activity_block($viewer, $agent, $counts, $form)
{
    if (empty(ws_agent_activity_keys($agent))) {
        return '';
    }

    $mine = $counts[(int) $agent['id']] ?? array('d7' => array(), 'd30' => array());
    $facts = array(
        lang('Last 7 days') . ': ' . ws_agent_activity_counts_text($mine['d7']),
        lang('Last 30 days') . ': ' . ws_agent_activity_counts_text($mine['d30']),
    );

    if (ws_ai_schema_ready()) {
        $facts[] = ws_agent_hour_text(ws_agent_hour_count(ws_agent_request_value($agent)), ws_agent_hourly_max($agent));
    }

    $waits = ws_ai_schema_ready() ? ws_agent_wait_count(ws_agent_request_value($agent)) : 0;

    if ($waits > 0) {
        $facts[] = lang(array('string' => 'Messages waiting for the hour to have room: {var:1}', 'vars' => $waits));
    }

    // How people marked its answers (agent_feedback.php), once any was.
    $marks = function_exists('ws_agent_feedback_counts_by_agent') ? ws_agent_feedback_counts_by_agent(time()) : array();
    $marked = ws_agent_feedback_counts_text($marks[ws_agent_request_value($agent)] ?? null);

    if ($marked !== '') {
        $facts[] = lang('Right or Wrong') . ': ' . $marked;
    }

    // Claude and application agents run elsewhere: no figure of theirs.
    if (($agent['kind'] === 'model') && ws_ai_tokens_ready()) {
        $tokens = $mine['tokens'] ?? ws_ai_tokens_periods(array());
        $facts[] = ws_ai_tokens_line($tokens);

        $limit = ws_agent_token_limit((int) $agent['id']);

        if ($limit > 0) {
            $facts[] = ws_agent_token_limit_text(ws_agent_month_tokens((int) $agent['id']), $limit);
        }
    }

    if ((int) $agent['wake_next_at'] > 0) {
        $facts[] = lang(array('string' => 'Next wake: {var:1}', 'vars' => pg_short_time_text((int) $agent['wake_next_at'])));
    }

    // A poll door is never knocked: its failures say nothing.
    if (((int) $agent['door_failures'] > 0) && (($agent['kind'] === 'model') || ($agent['door_kind'] === 'push'))) {
        $facts[] = lang(array('string' => 'Door failures in a row: {var:1}', 'vars' => (int) $agent['door_failures']));
    }

    $lines = '';
    $open = ws_agent_activity_open($agent);

    foreach ($open as $row) {
        $channel = ((int) $row['channel_id'] > 0) ? ws_channel((int) $row['channel_id']) : null;
        $can_read = is_array($channel) && ws_can_read_channel($viewer, $channel);
        $state = ws_agent_request_state(ws_agent_activity_shown_row($row, $can_read));
        $message = ((int) $row['message_id'] > 0) ? ws_message((int) $row['message_id']) : null;
        $message_here = is_array($message) && ((int) $message['deleted_at'] === 0);
        $place = ws_agent_activity_place($row, is_array($channel) ? (string) $row['channel_name'] : null, $can_read, $message_here);
        $failed = ((string) $row['status'] === 'failed');
        $message_open = !$failed || (((int) $row['message_id'] > 0)
            && (ws_agent_request_message_refusal($message, is_array($message) ? ws_channel_floor((int) $message['channel_id']) : 0) === ''));
        $may = ws_agent_activity_actions($viewer, $row, $agent, $message_open,
            !$failed || (is_array($channel) && ws_can_post_channel($viewer, $channel)));
        $may['retry'] = $may['retry'] && !ws_agent_activity_asked_again($row, $open);
        $asker = ((int) $row['requested_by'] > 0) ? ws_person_name((int) $row['requested_by']) : '';
        $button = function ($action, $label, $theme) use ($form, $row) {
            return '<button type="submit" name="ws_' . $action . '" value="' . (int) $row['id'] . '" form="' . h($form) . '" class="pg-button pg-button-sm ' . $theme . '">' . h($label) . '</button>';
        };
        $buttons = ($may['cancel'] ? $button('agent_request_cancel', lang('Cancel'), 'pg-button-danger') : '')
            . ($may['retry'] ? $button('agent_request_retry', lang('Ask again'), 'pg-button-quiet') : '')
            . ($may['knock'] ? $button('agent_request_knock', lang('Knock now'), 'pg-button-quiet') : '');
        $where = ($place['url'] !== '') ? '<a href="' . h($place['url']) . '">' . h($place['name']) . '</a>' : h($place['name']);

        $lines .= '
            <li class="d-flex flex-wrap align-items-center gap-2 py-1">
                <i class="bi ' . h($state['icon']) . '" aria-hidden="true"></i>
                <span class="ws-grow">' . h($state['label']) . '</span>
                <span class="small fg-secondary">' . h(pg_short_time_text((int) $row['created_at'])) . (($asker !== '') ? ' · ' . h($asker) : '') . (($where !== '') ? ' · ' . $where : '') . '</span>
                ' . (($buttons !== '') ? '<span class="d-inline-flex gap-1">' . $buttons . '</span>' : '') . '
            </li>';
    }

    return '
        <div class="small mt-3" id="ws-agent-' . (int) $agent['id'] . '-activity">
            <div class="fg-secondary">' . h(implode(' · ', $facts)) . '</div>
            ' . (($lines !== '') ? '<div class="fw-semibold mt-2">' . h(lang('Waiting and failed requests')) . '</div><ul class="list-unstyled mb-0">' . $lines . '</ul>' : '') . '
        </div>';
}
