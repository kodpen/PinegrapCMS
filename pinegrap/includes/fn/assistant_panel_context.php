<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel Assistant's Context: the Context row under the head, the ring's
 * popover in the writing box, the commands typed with "/" and New
 * conversation's mark row with the previous conversation folded above it.
 *
 * Every figure the column draws comes from one answer of the server,
 * ws_talk_context() of the talk module, never counted in the browser. A
 * command is run by the api.php action assistant_talk_command
 * (includes/panel/assistant.php); it is never sent to the assistant and
 * never kept as a line of the talk: assistant_talk_send refuses a line that
 * parses as one.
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
 * The commands, in the order the list shows them: each with the words that
 * say what it does and the example the list shows. Pure but for lang().
 *
 * @return array[] name, example, label
 */
function pg_assistant_panel_commands()
{
    return array(
        array('name' => 'compact', 'example' => '/compact', 'label' => lang('Compress the talk')),
        array('name' => 'clear', 'example' => '/clear', 'label' => lang('New conversation')),
        array('name' => 'autocompact', 'example' => '/autocompact 300000', 'label' => lang('Compress by itself at this size')),
        array('name' => 'context', 'example' => '/context', 'label' => lang('What fills the context')),
        array('name' => 'usage', 'example' => '/usage', 'label' => lang('Today\'s and this month\'s use')),
    );
}

/**
 * A line read as a command: a "/" and a word at its start, then what was
 * written after it. A line that does not start so (or that goes on with a
 * path, "/products/12") is no command. Pure.
 *
 * @param mixed $text the line as written
 * @return array|null name (compact, clear, autocompact, context, usage, or
 *                    unknown), value (the rest, trimmed); null for no command
 */
function pg_assistant_panel_command($text)
{
    if (!is_string($text) || !preg_match('~^\s*/([A-Za-z]*)(?:\s+(.*))?\s*$~s', $text, $match)) {
        return null;
    }

    $name = strtolower($match[1]);
    $known = array('compact', 'clear', 'autocompact', 'context', 'usage');

    return array(
        'name'  => in_array($name, $known, true) ? $name : 'unknown',
        'value' => trim((string) ($match[2] ?? '')),
    );
}

/**
 * The Context as the column shows it: a conversation with no line since its
 * last New conversation reads 0 % until the next line. Pure.
 *
 * @param array $view ws_talk_context_view() (with usage)
 * @param bool  $fresh no turn told yet
 * @return array the same keys
 */
function pg_assistant_panel_context_view($view, $fresh)
{
    if (!$fresh) {
        return $view;
    }

    $view['percent'] = 0;
    $view['tone'] = 'success';
    $view['tokens'] = 0;
    $view['told'] = 0;
    $view['kinds'] = array('conversation' => 0, 'screen' => 0, 'tools' => 0, 'rules' => 0);
    $view['shortened'] = false;
    $view['cache'] = null;

    return $view;
}

/**
 * Today and This month need the licence's counter and the Studio's month,
 * which a panel request has not loaded.
 *
 * @return void
 */
function pg_assistant_panel_usage_load()
{
    if (!function_exists('pg_ai_quota') && is_file(PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php');
    }

    if (!function_exists('pg_design_ai_usage') && is_file(PG_FUNCTIONS_DIR . '/includes/designer_ai_context.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai_context.php');
    }
}

/**
 * The tokens of the screen a line is asked from: the `screen` block the
 * brief tells of the record or the list the about line names
 * (ws_talk_screen_text()); 0 for none.
 *
 * @param array|null $about pg_assistant_panel_about()
 * @param string     $view  the list's source
 * @return int
 */
function pg_assistant_panel_screen_tokens($about, $view)
{
    if (!is_array($about)) {
        return 0;
    }

    $kind = (string) ($about['kind'] ?? '');
    $facts = !empty($about['view'])
        ? array('screen' => (string) $view, 'reads' => ws_talk_screen_reads((string) $view))
        : array('screen' => $kind, 'kind' => $kind, 'id' => (int) ($about['id'] ?? 0), 'kind_name' => $kind, 'label' => (string) ($about['label'] ?? ''));

    return ws_talk_tokens(ws_talk_screen_text($facts));
}

/**
 * The Context figure of the person's talk with an assistant, for the row,
 * the ring and /context and /usage: ws_talk_context() for a talk, the empty
 * figure (with Today and This month for Pinegrap AI) before its first line.
 *
 * @param array|null $talk      ws_talk_find()
 * @param array      $viewer    ws_viewer()
 * @param string     $assistant ai | claude
 * @param int        $screen    pg_assistant_panel_screen_tokens()
 * @return array ws_talk_context()
 */
function pg_assistant_panel_context($talk, $viewer, $assistant, $screen = 0)
{
    pg_assistant_panel_usage_load();

    if (!$talk) {
        $view = ws_talk_context_view(array(), ws_talk_window($assistant), 0, ws_talk_limit_view(0, $assistant, ws_talk_site_cap())['limit']);
        $view['leaves'] = pg_schema_has('ws_standing_leaves');
        $view['usage'] = (($assistant === 'ai') && function_exists('pg_design_ai_usage')) ? pg_design_ai_usage() : null;

        return $view;
    }

    $view = ws_talk_context($talk, $viewer, $screen);
    // The opened row asks for what the person allowed the assistant for good.
    $view['leaves'] = pg_schema_has('ws_standing_leaves');

    return pg_assistant_panel_context_view($view, $view['fresh']);
}

/**
 * The previous conversations of a talk, as the column folds them above New
 * conversation's mark row: how many lines, the mark's line and its words.
 *
 * @param array $viewer ws_viewer()
 * @param array $talk
 * @return array|null count, mark_id, label; null before any New conversation
 */
function pg_assistant_panel_previous($viewer, $talk)
{
    $previous = ws_talk_previous($viewer, $talk);

    if (!$previous) {
        return null;
    }

    $at = (int) $previous['at'];
    $when = ($at > 0) ? trim(ws_talk_day_label($at, time()) . ' ' . pg_short_time_text($at, 'time')) : '';

    return array(
        'count'   => (int) $previous['count'],
        'mark_id' => (int) $previous['mark_id'],
        'label'   => ($when !== '') ? lang(array('string' => 'New conversation · {var:1}', 'vars' => $when)) : lang('New conversation'),
    );
}

/**
 * The words of the Context row, the ring's popover, the More menu, the
 * command list and the mark row, translated on the server. Pure but for
 * lang().
 *
 * @return array
 */
function pg_assistant_panel_context_words()
{
    return array(
        'standing'     => lang('What it may do without asking'),
        'standing_back' => lang('Take back'),
        'standing_failed' => lang('An error occurred.'),
        'context'      => lang('Context'),
        'context_hint' => lang('What the assistant holds of this conversation'),
        'conversation' => lang('Conversation'),
        'screen'       => lang('This screen'),
        'tools'        => lang('Tools'),
        'rules'        => lang('Instructions'),
        'shortened'    => lang('Older turns were shortened'),
        'compress'     => lang('Compress'),
        'new'          => lang('New conversation'),
        'more_actions' => lang('More actions'),
        'usage_hint'   => lang('Context and allowance'),
        'today'        => lang('Today'),
        'month'        => lang('This month'),
        // What filled the ring: {k} is Context, Today or This month.
        'ring_shows'   => lang('The ring shows the fullest: {k}'),
        'ctx_next'     => lang('What the next message sends, of what the assistant can read'),
        'ctx_sub'      => lang('Older lines are shortened at the limit. Limit: /autocompact'),
        'usage_foot'   => lang('This month is the daily allowance times the days of the month, and counts this site only.'),
        'tokens'       => lang(array('string' => '{var:1} tokens', 'vars' => '{n}')),
        'cache'        => lang('Read from the cache'),
        'cache_figure' => lang(array('string' => '{var:1} tokens · {var:2}%', 'vars' => array('{n}', '{p}'))),
        'cache_hint'   => lang('What the provider read from its prompt cache in this conversation\'s answers, and its share of what was sent'),
        'commands'     => lang('Commands'),
        'unknown'      => lang('No such command.'),
        'previous'     => lang('Previous conversation'),
        'earlier'      => lang('Show earlier'),
    );
}

/**
 * assistant_leaves: what the person allowed this assistant for good, in
 * their own work, as the opened Context row lists it; with take_back, that
 * one taken back first (standing_leave.php).
 *
 * @param array $user    validate_user()
 * @param array $request assistant; take_back: the row's id
 * @return array a respond() answer: items (id, text, given, holds)
 */
function pg_assistant_panel_leaves($user, $request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');

    if ($key === '') {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    $items = ws_standing_list((int) $viewer['id'], 0, $key);
    $id = (int) ($request['take_back'] ?? 0);

    // One that is gone already is taken back.
    if (in_array($id, array_column($items, 'id'), true)) {
        ws_standing_take_back($viewer, $id);
        $items = ws_standing_list((int) $viewer['id'], 0, $key);
    }

    return array('status' => 'success', 'data' => array('items' => $items));
}

/**
 * assistant_talk_command: a command typed with "/" (or the same pressed in
 * the More menu, the Context row or the popover), run for the person's own
 * talk with the assistant. Nothing of it is sent to the assistant or kept
 * as a line.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, line, kind, id, view (the screen's about line)
 * @return array a respond() answer: command, text, card (context, usage or
 *               ''), made (New conversation kept one), context
 */
function pg_assistant_talk_command($user, $request)
{
    $command = pg_assistant_panel_command($request['line'] ?? '');

    if (!$command || ($command['name'] === 'unknown')) {
        return array('status' => 'error', 'message' => lang('No such command.'));
    }

    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');

    if ($key === '') {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    $refused = ws_talk_open_refusal(ws_talk_ready(), $key, !empty($viewer['member']), ws_user_may_use_assistants((int) $viewer['id']), ws_talk_assistant_on($key), ws_talk_closed_reason($key));

    if ($refused !== '') {
        return array('status' => 'error', 'message' => $refused);
    }

    $talk = ws_talk_find($viewer, $key);
    $text = '';
    $made = false;
    $writes = array('compact' => 'ws_talk_compress', 'clear' => 'ws_talk_new', 'autocompact' => 'ws_talk_limit');

    if (isset($writes[$command['name']])) {
        // Nothing is made before the talk's first line.
        if (!$talk) {
            return array('status' => 'error', 'message' => lang('Nothing was asked of this assistant yet.'));
        }

        $done = ws_talk_action($writes[$command['name']], $viewer, $talk, array('value' => $command['value']));

        if (!$done['ok']) {
            return array('status' => 'error', 'message' => (string) $done['error']);
        }

        $text = (string) ($done['text'] ?? '');
        $made = !empty($done['made']);
        $talk = ws_channel((int) $talk['id']);
    }

    $about = pg_assistant_panel_about($user, $viewer, (string) ($request['kind'] ?? ''), (int) ($request['id'] ?? 0), (string) ($request['view'] ?? ''));

    return array('status' => 'success', 'data' => array(
        'command' => $command['name'],
        'text'    => $text,
        'card'    => in_array($command['name'], array('context', 'usage'), true) ? $command['name'] : '',
        'made'    => $made,
        'context' => pg_assistant_panel_context($talk, $viewer, $key, pg_assistant_panel_screen_tokens($about, (string) ($request['view'] ?? '')) + ws_talk_screen_view_tokens($request)),
    ));
}
