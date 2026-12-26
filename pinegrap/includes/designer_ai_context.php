<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the Assistant's Context and allowance figures.
 *
 * Context is what the assistant holds of a request's conversation, over the
 * model's window, in four kinds: the conversation itself, the pages it read,
 * the recipes it read and the tools it was given. It is measured each time
 * Pinegrap AI's conversation is kept (ws_ai_save()) and written into the
 * request's work file, so it stays after the request closes. At 90 %, or when
 * the person presses Compress, the older rounds of the conversation are
 * folded into the lines of the work's list.
 *
 * The allowance is the licence's daily Pinegrap AI tokens (pg_ai_quota());
 * the month's is the daily one times the month's days, used counted from
 * this site's own requests.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Pinegrap AI's model window, in tokens. */
define('PG_DESIGN_AI_WINDOW_AI', 131072);

/** Claude's model window, in tokens. */
define('PG_DESIGN_AI_WINDOW_CLAUDE', 200000);

/** The share of the window from which the older rounds are folded. */
define('PG_DESIGN_AI_FOLD_AT', 90);

/** The share of the window from which Context is amber. */
define('PG_DESIGN_AI_CONTEXT_WARN', 80);

/** How many of the newest rounds a fold keeps as they are. */
define('PG_DESIGN_AI_FOLD_KEEP', 2);

/**
 * A text's tokens, estimated at four characters a token. Pure.
 *
 * @param mixed $text
 * @return int
 */
function pg_design_ai_context_tokens($text)
{
    if (is_array($text)) {
        $text = (string) json_encode($text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $length = mb_strlen((string) $text);

    return ($length > 0) ? (int) ceil($length / 4) : 0;
}

/**
 * The kind a tool's answer is counted as. Pure.
 *
 * @param string $name
 * @return string pages | recipes | conversation
 */
function pg_design_ai_context_tool_kind($name)
{
    $name = (string) $name;

    if (preg_match('/guide|recipe/', $name)) {
        return 'recipes';
    }

    if (in_array($name, array('read_page', 'list_pages', 'find_text', 'check_design'), true) || (strpos($name, 'read_') === 0)) {
        return 'pages';
    }

    return 'conversation';
}

/**
 * The tokens of the talk's conversation inside a brief: its data block
 * (pg_design_ai_work_brief()), counted as Conversation, not as a page read.
 * Pure.
 *
 * @param string $text
 * @return int
 */
function pg_design_ai_context_talk_tokens($text)
{
    $name = defined('WS_TALK_TOLD_BLOCK') ? WS_TALK_TOLD_BLOCK : 'conversation';
    $text = is_string($text) ? $text : '';
    $start = strpos($text, '<<<' . $name . '>>>');
    $end = ($start === false) ? false : strpos($text, '<<<end ' . $name . '>>>', $start);

    if ($end === false) {
        return 0;
    }

    return pg_design_ai_context_tokens(substr($text, $start, $end - $start + strlen('<<<end ' . $name . '>>>')));
}

/**
 * A conversation's tokens by kind. The first person message is the brief
 * that carries the page, so it counts as a page read, but for the page's
 * conversation it carries, which counts as Conversation; the tools' own
 * definitions and the calls' arguments count as tools, the system text as
 * the standing instructions. Pure.
 *
 * @param array[] $messages chat messages (role, content, tool_calls, tool_call_id)
 * @param int     $tools    the tokens of the tool definitions sent with each call
 * @return array conversation, pages, recipes, tools, rules (tokens)
 */
function pg_design_ai_context_measure($messages, $tools = 0)
{
    $out = array('conversation' => 0, 'pages' => 0, 'recipes' => 0, 'tools' => max(0, (int) $tools), 'rules' => 0);
    $names = array();
    $brief = false;

    foreach ((array) $messages as $message) {
        if (!is_array($message)) {
            continue;
        }

        $role = (string) ($message['role'] ?? '');
        $tokens = pg_design_ai_context_tokens($message['content'] ?? '');

        if ($role === 'assistant') {
            foreach ((array) ($message['tool_calls'] ?? array()) as $call) {
                $names[(string) ($call['id'] ?? '')] = (string) ($call['function']['name'] ?? '');
                $out['tools'] += pg_design_ai_context_tokens($call['function']['arguments'] ?? '');
            }

            $out['conversation'] += $tokens;
        } elseif ($role === 'tool') {
            $out[pg_design_ai_context_tool_kind($names[(string) ($message['tool_call_id'] ?? '')] ?? '')] += $tokens;
        } elseif (($role === 'user') && !$brief) {
            $brief = true;
            $talk = min($tokens, pg_design_ai_context_talk_tokens($message['content'] ?? ''));
            $out['conversation'] += $talk;
            $out['pages'] += $tokens - $talk;
        } elseif ($role === 'system') {
            $out['rules'] += $tokens;
        } else {
            $out['conversation'] += $tokens;
        }
    }

    return $out;
}

/**
 * Context as the editor shows it: the whole and each kind as a share of the
 * window. Pure.
 *
 * @param array|null $context the work file's context: kinds (tokens), window, summarised
 * @return array percent, tone (normal | warning), kinds (percent each), summarised
 */
function pg_design_ai_context_view($context)
{
    $context = is_array($context) ? $context : array();
    $window = max(1, (int) ($context['window'] ?? PG_DESIGN_AI_WINDOW_AI));
    $kinds = array();
    $total = 0;

    foreach (array('conversation', 'pages', 'recipes', 'tools', 'rules') as $kind) {
        $tokens = max(0, (int) ($context['kinds'][$kind] ?? 0));
        $total += $tokens;
        $kinds[$kind] = min(100, (int) round($tokens * 100 / $window));
    }

    $percent = min(100, (int) round($total * 100 / $window));

    return array(
        'percent'    => $percent,
        'tone'       => ($percent >= PG_DESIGN_AI_CONTEXT_WARN) ? 'warning' : 'normal',
        'kinds'      => $kinds,
        'summarised' => !empty($context['summarised']),
    );
}

/**
 * Folds the older rounds of a conversation into one message carrying the
 * work's list: the system prompt and the brief stay, and so do the newest
 * rounds (an assistant message with the tool answers that follow it). Pure.
 *
 * @param array[]  $messages
 * @param string[] $lines the work's list as text, one line a step
 * @param int      $keep  rounds kept as they are
 * @return array messages, folded (rounds folded, 0 when nothing was)
 */
function pg_design_ai_context_fold($messages, $lines, $keep = PG_DESIGN_AI_FOLD_KEEP)
{
    $messages = array_values((array) $messages);
    $head = array();
    $rounds = array();

    foreach ($messages as $message) {
        $role = (string) ($message['role'] ?? '');

        if (empty($rounds) && in_array($role, array('system', 'user'), true)) {
            $head[] = $message;
        } elseif (($role === 'assistant') || empty($rounds)) {
            $rounds[] = array($message);
        } else {
            $rounds[count($rounds) - 1][] = $message;
        }
    }

    $fold = count($rounds) - max(1, (int) $keep);

    if ($fold < 1) {
        return array('messages' => $messages, 'folded' => 0);
    }

    $text = "Older steps were summarised to save room. What was done so far:\n";
    $text .= pg_ai_data_block('work so far', implode("\n", array_map('strval', (array) $lines)));

    $out = $head;
    $out[] = array('role' => 'user', 'content' => $text);

    foreach (array_slice($rounds, $fold) as $round) {
        foreach ($round as $message) {
            $out[] = $message;
        }
    }

    return array('messages' => $out, 'folded' => $fold);
}

/**
 * Measures a design request's conversation as it is kept, folds it at 90 %
 * or when Compress was pressed, and writes Context into its work file.
 *
 * @param array $row   ws_ai_requests row
 * @param array $state Pinegrap AI's conversation state
 * @return array the state to keep
 */
function pg_design_ai_context_step($row, $state)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    if (!is_array($state) || empty($state['messages']) || !pg_design_ai_is_design_request($row)) {
        return $state;
    }

    $id = (int) $row['id'];
    $work = pg_design_ai_work_read($id);

    // The tools a step is sent, counted again only when load_tools brought more.
    $loaded = implode(',', (array) ($state['tools_loaded'] ?? array()));

    if (!isset($state['tools_tokens'], $state['tools_counted']) || ($state['tools_counted'] !== $loaded)) {
        $state['tools_tokens'] = pg_design_ai_context_tokens(ws_ai_tools_offered($row, $state));
        $state['tools_counted'] = $loaded;
    }

    $window = PG_DESIGN_AI_WINDOW_AI;
    $kinds = pg_design_ai_context_measure($state['messages'], (int) $state['tools_tokens']);
    $summarised = !empty($work['context']['summarised']);

    if (!empty($work['compress']) || (array_sum($kinds) * 100 >= PG_DESIGN_AI_FOLD_AT * $window)) {
        $lines = array_map('pg_design_ai_work_line_text', (array) $work['lines']);
        $folded = pg_design_ai_context_fold($state['messages'], $lines);

        if ($folded['folded'] > 0) {
            $state['messages'] = $folded['messages'];
            $kinds = pg_design_ai_context_measure($state['messages'], (int) $state['tools_tokens']);
            $summarised = true;
        }
    }

    pg_design_ai_work_change($id, function ($work) use ($kinds, $window, $summarised) {
        $work['context'] = array('kinds' => $kinds, 'window' => $window, 'summarised' => $summarised);
        unset($work['compress']);

        return $work;
    });

    return $state;
}

/**
 * Context of a Claude request: the brief it reads and the person's words,
 * written when Claude takes the brief. The page's conversation in the brief
 * counts as Conversation, as for Pinegrap AI.
 *
 * @param array  $row
 * @param string $brief
 */
function pg_design_ai_context_brief($row, $brief)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    if (!pg_design_ai_is_design_request($row)) {
        return;
    }

    $talk = min(pg_design_ai_context_tokens($brief), pg_design_ai_context_talk_tokens((string) $brief));
    $kinds = array(
        'conversation' => pg_design_ai_context_tokens((string) $row['note_text']) + $talk,
        'pages'        => pg_design_ai_context_tokens($brief) - $talk,
        'recipes'      => 0,
        'tools'        => 0,
    );

    pg_design_ai_work_change((int) $row['id'], function ($work) use ($kinds) {
        $work['context'] = array('kinds' => $kinds, 'window' => PG_DESIGN_AI_WINDOW_CLAUDE, 'summarised' => false);

        return $work;
    });
}

/**
 * Compress: a running Pinegrap AI request folds its older rounds when its
 * conversation is next kept; a stopped one keeps only the newest entries
 * of its transcript for "Go on".
 *
 * @param array $user
 * @param int   $id
 * @return array ok, error
 */
function pg_design_ai_compress($user, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $row = pg_design_ai_request($id);

    if (!$row || !pg_design_ai_is_design_request($row) || ((int) $row['requested_by'] !== (int) $user['id']) || !pg_design_ai_in_steps($row['agent'])) {
        return array('ok' => false, 'error' => lang('The request was not found.'));
    }

    $running = in_array((string) $row['status'], array('queued', 'sent', 'running'), true);
    $work = pg_design_ai_work_read((int) $row['id']);

    if (!$running && empty($work['transcript'])) {
        return array('ok' => false, 'error' => lang('There is nothing to compress.'));
    }

    pg_design_ai_work_change((int) $row['id'], function ($work) use ($running) {
        if ($running) {
            $work['compress'] = true;

            return $work;
        }

        $all = (array) $work['transcript'];
        $work['transcript'] = array_slice($all, -6);
        $context = is_array($work['context'] ?? null) ? $work['context'] : array('kinds' => array(), 'window' => PG_DESIGN_AI_WINDOW_AI);
        $context['kinds']['conversation'] = pg_design_ai_context_tokens($work['transcript']);
        $context['summarised'] = true;
        $work['context'] = $context;

        return $work;
    });

    return array('ok' => true, 'error' => '');
}

/**
 * The first day of the next month, in words ("1 January"). Pure but for
 * lang().
 *
 * @param int $now
 * @return string
 */
function pg_design_ai_month_restart_text($now)
{
    $months = array(1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December');
    $next = ((int) date('n', $now) % 12) + 1;

    return lang(array('string' => 'Starts again on {var:1}', 'vars' => '1 ' . lang($months[$next])));
}

/**
 * The month's allowance: the day's limit times the month's days, against
 * this site's own tokens of the month. Pure.
 *
 * @param int $daily the licence's daily limit (0: none)
 * @param int $used  this site's tokens of the month
 * @param int $now
 * @return array used, limit (0: none), percent, tone
 */
function pg_design_ai_month_view($daily, $used, $now)
{
    $limit = max(0, (int) $daily) * (int) date('t', $now);
    $used = max(0, (int) $used);
    $percent = ($limit > 0) ? min(100, (int) floor($used * 100 / $limit)) : 0;
    $tone = 'success';

    if (($limit > 0) && ($used >= $limit)) {
        $tone = 'danger';
    } elseif ($percent >= 80) {
        $tone = 'warning';
    }

    return array('used' => $used, 'limit' => $limit, 'percent' => $percent, 'tone' => $tone);
}

/**
 * This site's Pinegrap AI tokens since the month began.
 *
 * @param int $now
 * @return int
 */
function pg_design_ai_month_used($now)
{
    if (!pg_schema_has('ws_ai_requests', 'tokens_in') || !pg_schema_has('ws_ai_requests', 'tokens_out')) {
        return 0;
    }

    $start = mktime(0, 0, 0, (int) date('n', $now), 1, (int) date('Y', $now));

    return (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests WHERE agent = 'ai' AND created_at >= '" . (int) $start . "'");
}

/**
 * Today and This month for the ring, as the editor shows them; null when AI
 * is not part of the licence or nothing is known yet.
 *
 * @return array|null today, month: used, limit, percent, tone, figure, restart
 */
function pg_design_ai_usage()
{
    if (!function_exists('pg_ai_quota_view')) {
        return null;
    }

    $now = time();
    $today = pg_ai_quota_view(pg_ai_quota(), $now);

    if (!is_array($today)) {
        return null;
    }

    $month = pg_design_ai_month_view($today['limit'], pg_design_ai_month_used($now), $now);
    $today['figure'] = pg_ai_quota_number($today['used']);
    $today['restart'] = pg_ai_quota_reset_text($today);
    $month['figure'] = pg_ai_quota_number($month['used']);
    $month['restart'] = pg_design_ai_month_restart_text($now);

    return array('today' => $today, 'month' => $month);
}

/**
 * Whether today's allowance is used up: a request to Pinegrap AI is refused.
 *
 * @param array|null $usage pg_design_ai_usage()
 * @return bool
 */
function pg_design_ai_usage_spent($usage)
{
    return is_array($usage) && ((int) $usage['today']['limit'] > 0) && ((int) $usage['today']['used'] >= (int) $usage['today']['limit']);
}
