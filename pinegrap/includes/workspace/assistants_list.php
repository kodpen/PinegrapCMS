<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the one list of Site Settings > Assistants and agents:
 * Pinegrap AI, Claude, each model assistant, each agent and each MCP server
 * that answers by a name, one row each with one state pill and one action.
 * The ws_assistants_list_<kind>() rows are pure but for lang() and date();
 * the facts they take are read by ws_assistants_list_card(). Also what
 * Claude's and Pinegrap AI's drawers share, which the rows open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   A row's state
   --------------------------------------------------------------------------- */

/**
 * A row's state in the list's words.
 *
 * @param string $state ready | setup | late | unseen | failed | off | paused
 * @param string $words said in place of the state's own ("Last seen 2 h ago")
 * @return array state, words, tone, asks (it needs something)
 */
function ws_assistants_list_state($state, $words = '')
{
    $states = array(
        'ready'  => array(lang('Ready'), 'pg-tone-teal'),
        'setup'  => array(lang('Set-up waits'), 'pg-tone-amber'),
        'late'   => array(lang('Not seen yet'), 'pg-tone-amber'),
        'unseen' => array(lang('Not seen yet'), 'pg-tone-gray'),
        'failed' => array(lang('Failed'), 'pg-tone-rose'),
        'paused' => array(lang('Paused'), 'pg-tone-gray'),
        'off'    => array(lang('Off'), 'pg-tone-gray'),
    );
    $state = isset($states[$state]) ? $state : 'off';

    return array(
        'state' => $state,
        'words' => ($words !== '') ? $words : $states[$state][0],
        'tone'  => $states[$state][1],
        'asks'  => in_array($state, array('setup', 'late', 'failed'), true),
    );
}

/**
 * The state Claude and Pinegrap AI share: a switch, what is missing and the
 * last error.
 *
 * @param array $facts enabled, missing (sentences; the switch's own first
 *                     while it is off), error ('' for none)
 * @param bool  $built_in it was never set up by anyone: switched off, it is
 *                        off and no set-up waits
 * @return string a state of ws_assistants_list_state()
 */
function ws_assistants_list_own_state($facts, $built_in)
{
    $missing = count((array) ($facts['missing'] ?? array()));

    if (empty($facts['enabled'])) {
        return ($built_in || ($missing <= 1)) ? 'off' : 'setup';
    }

    if ($missing > 0) {
        return 'setup';
    }

    return ((string) ($facts['error'] ?? '') !== '') ? 'failed' : 'ready';
}

/**
 * Claude's row.
 *
 * @param array $facts enabled, missing, error, note (what the routine's
 *                     prompt needs, '' for nothing), last_run (a time, 0 for
 *                     none), pages_lacking (its application lacks Page
 *                     design), name, handle
 * @param int   $now
 * @return array a row of ws_assistants_list_row_html()
 */
function ws_assistants_list_claude($facts, $now)
{
    $state = ws_assistants_list_own_state($facts, false);
    $line = lang('Your routine on claude.ai');
    $last = (int) ($facts['last_run'] ?? 0);

    if (($state === 'ready') && !empty($facts['pages_lacking'])) {
        // Ready for the channels, but the Studio's Assistant does not offer
        // it (designer_ai_permission.php).
        $line .= ' · ' . lang('cannot change pages yet');
    } elseif ($last > 0) {
        $when = pg_short_time_text($last, (date('Y-m-d', $last) === date('Y-m-d', (int) $now)) ? 'time' : 'date_and_time');
        $line .= ' · ' . lang(array('string' => 'last run {var:1}', 'vars' => $when));
    } elseif ($state === 'ready') {
        $line .= ' · ' . lang('no run yet');
    }

    return array(
        'key'     => 'claude',
        'anchor'  => '',
        'face'    => '<span class="pg-icon-tile ws-agset-face pg-tone-violet" aria-hidden="true"><i class="bi bi-stars"></i></span>',
        'name'    => (string) ($facts['name'] ?? lang('Claude')),
        'handle'  => (string) ($facts['handle'] ?? 'claude'),
        'line'    => $line,
        'state'   => ws_assistants_list_state($state),
        'warning' => ws_assistants_list_warning($state, $facts, (string) ($facts['note'] ?? '')),
        'drawer'  => 'pgset-ws-claude',
        'setup'   => 'pgset-ws-claude-setup',
    );
}

/**
 * Pinegrap AI's row, always there.
 *
 * @param array $facts enabled, missing, error, pages_lacking
 * @return array a row of ws_assistants_list_row_html()
 */
function ws_assistants_list_ai($facts)
{
    $state = ws_assistants_list_own_state($facts, true);

    return array(
        'key'     => 'ai',
        'anchor'  => '',
        'face'    => '<span class="pg-icon-tile ws-agset-face pg-tone-blue" aria-hidden="true"><i class="bi bi-cpu"></i></span>',
        'name'    => lang('Pinegrap AI'),
        'handle'  => 'ai',
        'line'    => lang('Built in') . ((($state === 'ready') && !empty($facts['pages_lacking'])) ? ' · ' . lang('cannot change pages yet') : ''),
        'state'   => ws_assistants_list_state($state),
        'warning' => ws_assistants_list_warning($state, $facts),
        'drawer'  => 'pgset-ws-ai',
        'setup'   => 'pgset-ws-ai',
    );
}

/**
 * The one line under a row that says what is wrong with Claude or
 * Pinegrap AI.
 *
 * @param string $state
 * @param array  $facts missing, error
 * @param string $note  said while nothing else is wrong
 * @return string text, '' for none
 */
function ws_assistants_list_warning($state, $facts, $note = '')
{
    if ($state === 'failed') {
        return (string) $facts['error'];
    }

    if ($state === 'setup') {
        // The switch's own sentence stands first; what is to be done is said.
        $missing = array_values((array) $facts['missing']);

        return (string) ((empty($facts['enabled']) && isset($missing[1])) ? $missing[1] : $missing[0]);
    }

    return ($state === 'ready') ? $note : '';
}

/**
 * A model assistant's or an application agent's row.
 *
 * @param array  $agent  ws_agent_shape()
 * @param array  $counts ws_agent_request_counts()
 * @param int    $now
 * @param string $lack   the part its set-up lacks (ws_assistants_list_agent_lack())
 * @return array a row of ws_assistants_list_row_html()
 */
function ws_assistants_list_agent($agent, $counts, $now, $lack = '')
{
    $id = (int) $agent['id'];
    $door_error = ws_agent_door_error_shown($agent);
    $double = ws_agent_door_double($agent);
    $seen = ws_agent_seen_words($agent, $now);
    $mine = ((array) $counts)[ws_agent_request_value($agent)] ?? array();
    $waiting = (int) ($mine['queued'] ?? 0);
    $words = '';

    if ((string) $agent['status'] !== 'active') {
        $state = ((string) $agent['status'] === 'off') ? 'off' : 'paused';
    } elseif ($lack !== '') {
        $state = 'setup';
    } elseif (($door_error !== '') || $double) {
        $state = 'failed';
    } elseif ($seen['not_seen']) {
        $state = ((int) ($agent['seen_at'] ?? 0) > 0) ? 'late' : 'unseen';
        $words = ($state === 'late') ? (string) $seen['label'] : '';
    } else {
        $state = 'ready';
    }

    $model = ((string) $agent['kind'] === 'model');
    $line = array(
        $model ? lang('A model on your own key') : lang('An agent that connects from outside'),
        ws_agent_role_label($agent['role'] ?? ''),
        ws_agents_settings_summary($agent),
        ($waiting > 1) ? str_replace('{1}', (string) $waiting, lang('{1} requests are waiting')) : (($waiting === 1) ? lang('A request is waiting') : ''),
    );

    return array(
        'key'     => 'agent-' . $id,
        'anchor'  => 'pgset-ws-agent-row-' . $id,
        'face'    => ws_agents_settings_face_html($agent),
        'name'    => ((string) $agent['name'] !== '') ? (string) $agent['name'] : '@' . $agent['handle'],
        'handle'  => (string) $agent['handle'],
        'line'    => implode(' · ', array_filter($line, 'strlen')),
        'state'   => ws_assistants_list_state($state, $words),
        'warning' => ($state === 'setup') ? $lack : (($state === 'failed') ? (($door_error !== '') ? $door_error : ws_agent_door_double_words()) : ''),
        'drawer'  => 'pgset-ws-agent-' . $id,
        'setup'   => 'pgset-ws-agent-' . $id,
    );
}

/**
 * What an agent's set-up still lacks, in one sentence.
 *
 * @param array    $agent     ws_agent_shape()
 * @param callable $connected (provider key) => bool: its connection holds a key
 * @return string '' for nothing
 */
function ws_assistants_list_agent_lack($agent, $connected)
{
    $parts = array();

    if ((string) $agent['kind'] === 'model') {
        $provider = ws_model_providers()[(string) $agent['provider']] ?? null;

        if (!$provider) {
            $parts[] = 'provider';
        } elseif (!empty($provider['key']) && empty($agent['key_set']) && !call_user_func($connected, (string) $agent['provider'])) {
            $parts[] = 'key';
        }

        if (trim((string) $agent['model']) === '') {
            $parts[] = 'model';
        }
    }

    if ((int) $agent['app_id'] <= 0) {
        $parts[] = 'app';
    }

    if (empty($parts)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');

    return lang(array('string' => 'Missing: {var:1}.', 'vars' => ws_setup_missing_words($parts)));
}

/**
 * The row of an MCP server that answers by its own name.
 *
 * @param array  $server ws_mcp_servers()'s
 * @param string $state  ws_mcp_server_state()'s
 * @param string $reason the same's
 * @return array a row of ws_assistants_list_row_html()
 */
function ws_assistants_list_server($server, $state, $reason)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');

    $id = (int) $server['id'];
    $states = array('ready' => 'ready', 'connect_again' => 'setup', 'not_connected' => 'setup', 'no_tool_on' => 'setup', 'unreachable' => 'failed');
    $state = ws_assistants_list_state($states[$state] ?? 'off');

    return array(
        'key'     => 'mcp-' . $id,
        'anchor'  => '',
        'face'    => '<span class="pg-icon-tile ws-agset-face pg-tone-amber" aria-hidden="true"><i class="bi bi-plug"></i></span>',
        'name'    => ((string) $server['name'] !== '') ? (string) $server['name'] : '@' . $server['alias'],
        'handle'  => (string) $server['alias'],
        'line'    => lang('MCP server') . ' · ' . ws_mcp_host($server['url']),
        'state'   => $state,
        'warning' => $state['asks'] ? (string) $reason : '',
        'drawer'  => 'pgset-ws-mcp-' . $id,
        'setup'   => 'pgset-ws-mcp-' . $id,
    );
}

/* ---------------------------------------------------------------------------
   The list
   --------------------------------------------------------------------------- */

/**
 * One row: the picture, the name and @name, one line, the state's pill and
 * one action, "Finish the set-up" while a set-up waits and "Edit" else.
 *
 * @param array $row    key, anchor (its id in the pane), face (HTML), name,
 *                      handle, line, state (ws_assistants_list_state()),
 *                      warning, drawer, setup (the drawers' ids)
 * @param bool  $admin  the reader may finish a set-up
 * @param bool  $anchor with its id: the pane's row, not its copy
 * @return string HTML
 */
function ws_assistants_list_row_html($row, $admin, $anchor = true)
{
    $state = $row['state'];
    $finish = $admin && ($state['state'] === 'setup');
    $drawer = $finish ? $row['setup'] : $row['drawer'];
    $label = $finish ? lang('Finish the set-up') : lang('Edit');

    return '
            <div class="ws-agset-row"' . (($anchor && ($row['anchor'] !== '')) ? ' id="' . h($row['anchor']) . '"' : '') . ' data-ws-assistant-row="' . h($row['key']) . '">
                ' . $row['face'] . '
                <div class="ws-agset-main">
                    <div class="ws-agset-name">
                        <strong class="pg-list-row-title">' . h($row['name']) . '</strong>
                        <span class="pg-text-meta">@' . h($row['handle']) . '</span>
                    </div>
                    <div class="pg-text-meta ws-agset-summary">' . h($row['line']) . '</div>
                    ' . (($row['warning'] !== '') ? '<div class="pg-text-meta' . (($state['state'] === 'failed') ? ' fg-danger' : '') . '">' . h($row['warning']) . '</div>' : '') . '
                </div>
                <span class="pg-pill ws-agset-state ' . $state['tone'] . '">' . h($state['words']) . '</span>
                <button type="button" class="pg-button pg-button-quiet pg-button-sm ws-agset-edit" data-bs-toggle="drawer" data-bs-target="#' . h($drawer) . '" aria-controls="' . h($drawer) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($label, '@' . $row['handle'])))) . '"><i class="bi ' . ($finish ? 'bi-list-ol' : 'bi-pencil') . '" aria-hidden="true"></i><span class="pg-btn-label">' . h($label) . '</span></button>
            </div>';
}

/**
 * The folded row's line and pill for the whole list.
 *
 * @param array[] $rows    ws_assistants_list_row_html()'s
 * @param int     $waiting requests waiting for an agent
 * @return array line, pill, attention
 */
function ws_assistants_list_fold($rows, $waiting = 0)
{
    $states = array();

    foreach ($rows as $row) {
        $states[$row['state']['state']] = ($states[$row['state']['state']] ?? 0) + 1;
    }

    $total = count($rows);
    $line = ($total === 1) ? lang('1 assistant or agent') : lang(array('string' => '{var:1} assistants and agents', 'vars' => $total));
    $not_seen = ($states['late'] ?? 0) + ($states['unseen'] ?? 0);

    if ($not_seen > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} not seen yet', 'vars' => $not_seen));
    }

    $pill = null;

    if (!empty($states['failed'])) {
        $pill = array(lang('Failed'), 'pg-tone-rose');
    } elseif (!empty($states['setup'])) {
        $pill = array(lang('Set-up waits'), 'pg-tone-amber');
    } elseif ($waiting > 0) {
        $pill = array(lang(array('string' => '{var:1} waiting', 'vars' => (int) $waiting)), 'pg-tone-amber');
    } elseif (($total > 0) && (($states['ready'] ?? 0) === $total)) {
        $pill = array(lang('Ready'), 'pg-tone-teal');
    }

    return array('line' => $line, 'pill' => $pill, 'attention' => !empty($states['failed']) || !empty($states['setup']));
}

/**
 * "+ Add": the one button that adds, a menu of what can be added. Each opens
 * the drawer it is set up in.
 *
 * @param bool $claude Claude can be added: the site has it and it is not added
 * @param bool $agents the agents' table is there
 * @param bool $server an MCP server can be added
 * @param bool $reopen a server's form a check refused waits in its drawer
 * @return string HTML, '' when nothing can be added
 */
function ws_assistants_list_add_html($claude, $agents, $server, $reopen = false)
{
    $item = function ($drawer, $icon, $label, $attrs = '') {
        return '<li><button type="button" class="menu-item" data-bs-toggle="drawer" data-bs-target="#' . $drawer . '" aria-controls="' . $drawer . '"' . $attrs . '><i class="bi ' . $icon . ' me-3" aria-hidden="true"></i>' . h($label) . '</button></li>';
    };
    $items = ($agents ? $item('pgset-ws-agent-0', 'bi-key', lang('A model on your own key'), ' data-ws-agent-add="model"') : '')
        . ($claude ? $item('pgset-ws-claude-setup', 'bi-stars', lang('Claude')) : '')
        . ($agents ? $item('pgset-ws-agent-0', 'bi-robot', lang('An agent that connects from outside'), ' data-ws-agent-add="app"') : '')
        . ($server ? $item('pgset-ws-mcp-add', 'bi-plug', lang('An MCP server'), $reopen ? ' data-ws-mcp-reopen' : '') : '');

    if ($items === '') {
        return '';
    }

    return '<span class="pg-menu-wrap flex-shrink-0"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="menu" aria-expanded="false" data-ws-assistants-add><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add')) . '</button>'
        . '<ul class="menu pg-menu-end">' . $items . '</ul></span>';
}

/**
 * "12 of 15 people may use assistants · Choose people", which opens the row
 * Use by person. One query beside the team's.
 *
 * @return string HTML, '' before the right's column is there
 */
function ws_assistants_list_people_html()
{
    if (!pg_schema_has('user', 'use_assistants')) {
        return '';
    }

    $ids = array_map('intval', ws_team_ids());

    if (empty($ids)) {
        return '';
    }

    $may = 0;

    foreach ((array) db_items("SELECT user_id AS id, use_assistants FROM user WHERE user_id IN (" . implode(',', $ids) . ")") as $person) {
        $may += ws_user_may_use_assistants($person) ? 1 : 0;
    }

    return ws_assistants_list_people_line($may, count($ids));
}

/**
 * That line's markup.
 *
 * @param int $may
 * @param int $of
 * @return string HTML
 */
function ws_assistants_list_people_line($may, $of)
{
    return '<p class="pg-text-meta mt-3 mb-0">' . h(lang(array('string' => '{var:1} of {var:2} people may use assistants', 'vars' => array((int) $may, (int) $of))))
        . ' · <a class="pg-link-secondary" href="#settings/workspace_assistants/pgset-ws-use">' . h(lang('Choose people')) . '</a></p>';
}

/**
 * The list's card: the help line with "+ Add" at its right, five rows with
 * the ones that need something first, "Show all N" and the people's line.
 *
 * @param array[] $rows  ws_assistants_list_row_html()'s, in the list's order
 * @param array   $v     admin, add (HTML of ws_assistants_list_add_html()),
 *                       people (HTML of ws_assistants_list_people_html()),
 *                       added (the key of a row just added, '' for none)
 * @param string  $all   set to every row for the drawer "Show all N" opens,
 *                       '' while all fit
 * @return string HTML
 */
function ws_assistants_list_card_html($rows, $v, &$all = '')
{
    $all = '';
    $by_key = array_column($rows, null, 'key');
    $asks = array();
    $list = '';

    foreach ($by_key as $key => $row) {
        $asks[$key] = $row['state']['asks'];
    }

    // Of a list that is cut, a failed row stands before a set-up that waits
    // and one not seen.
    if (count($asks) > 5) {
        $first = array('failed' => array(), 'setup' => array(), 'late' => array());

        foreach ($by_key as $key => $row) {
            if ($asks[$key]) {
                $first[$row['state']['state']][$key] = true;
            }
        }

        $asks = $first['failed'] + $first['setup'] + $first['late'] + $asks;
    }

    $shown = ws_assistants_list_cut($asks);

    // The page opens the drawer of an assistant just added from its row.
    if (isset($by_key[$v['added']]) && !in_array($v['added'], $shown, true)) {
        $shown[count($shown) - 1] = $v['added'];
    }

    foreach ($shown as $key) {
        $list .= ws_assistants_list_row_html($by_key[$key], $v['admin']);
    }

    if (count($shown) < count($by_key)) {
        foreach ($by_key as $row) {
            $all .= ws_assistants_list_row_html($row, $v['admin'], false);
        }

        $all = '<div class="pg-card-inner ws-agset-list">' . $all . '</div>';
    }

    return '
    <div id="pgset-ws-agents" class="pg-set-card">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                    <div class="ws-assistants-help">' . ws_assistants_help_html('ws-agents') . '</div>
                    ' . $v['add'] . '
                </div>
                ' . (($list !== '') ? '<div class="pg-card-inner ws-agset-list">' . $list . '</div>' : '<p class="pg-text-2 mb-0">' . h(lang('No agent yet')) . '</p>') . '
                ' . ws_assistants_show_all_html('ws-agents', count($by_key)) . '
                ' . $v['people'] . '
            </div>
        </div>
    </div>';
}

/**
 * Has Claude been added: anything of its set-up is there.
 *
 * @param array $config ws_claude_config()
 * @return bool
 */
function ws_assistants_list_claude_added($config)
{
    return !empty($config['enabled']) || ((int) $config['app_id'] > 0) || ((string) $config['routine_url'] !== '') || !empty($config['token_set']);
}

/**
 * The rows of this site, in the list's order, with what the row's state
 * needs read once for all of them.
 *
 * @param array[] $agents   ws_agents_list(); Claude's own row is not listed twice
 * @param array   $requests ws_agent_request_counts()
 * @param array[] $servers  ws_mcp_servers()
 * @param int     $now
 * @return array[] ws_assistants_list_row_html()'s
 */
function ws_assistants_list_rows($agents, $requests, $servers, $now)
{
    $rows = array();
    $claude = ws_assistants_list_claude_agent($agents);
    // As the save before this draw left them.
    ws_claude_config(true);
    ws_ai_config(true);

    if (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready()) {
        $rows[] = ws_assistants_list_ai(ws_assistants_fold_facts_ai());
    }

    if (ws_claude_schema_ready() && ws_assistants_list_claude_added(ws_claude_config())) {
        $facts = ws_assistants_fold_facts_claude();

        if ($claude) {
            $facts['name'] = ((string) $claude['name'] !== '') ? (string) $claude['name'] : lang('Claude');
            $facts['handle'] = (string) $claude['handle'];
        }

        $rows[] = ws_assistants_list_claude($facts, $now);
    }

    foreach ($agents as $agent) {
        if ((string) $agent['kind'] !== 'claude') {
            $rows[] = ws_assistants_list_agent($agent, $requests, $now, ws_assistants_list_agent_lack($agent, 'ws_agents_settings_connected'));
        }
    }

    foreach ($servers as $server) {
        if (function_exists('ws_mcp_agent_on') && ws_mcp_agent_on($server)) {
            $state = ws_mcp_server_state($server);
            $rows[] = ws_assistants_list_server($server, $state['state'], $state['reason']);
        }
    }

    return $rows;
}

/**
 * Claude's own row among the agents.
 *
 * @param array[] $agents
 * @return array|null
 */
function ws_assistants_list_claude_agent($agents)
{
    foreach ((array) $agents as $agent) {
        if ((string) $agent['kind'] === 'claude') {
            return $agent;
        }
    }

    return null;
}

/* ---------------------------------------------------------------------------
   Claude's and Pinegrap AI's drawers
   --------------------------------------------------------------------------- */

/**
 * The drawer of Claude or Pinegrap AI, by the id its row had before.
 *
 * @param string $key       ws-claude or ws-ai
 * @param string $who       claude or ai
 * @param string $body      HTML
 * @param string $foot      HTML
 * @param bool   $in_dialog pg_settings_drawer()'s
 * @return string HTML
 */
function ws_settings_assistant_own_drawer($key, $who, $body, $foot, $in_dialog)
{
    $claude = ($who === 'claude');

    // The dialog opens its drawers by its own mark; a drawer's body is not
    // rewritten for it as a card is (pg_settings_fragment()).
    if ($in_dialog) {
        $body = str_replace('data-bs-toggle="drawer"', 'data-pgdrawer="open"', $body);
        $foot = str_replace('data-bs-toggle="drawer"', 'data-pgdrawer="open"', $foot);
    }

    return pg_settings_drawer('pgset-' . $key, h($claude ? lang('Claude') : lang('Pinegrap AI')), $body, $in_dialog, $foot,
        h($claude ? lang('Your routine on claude.ai') : lang('Built in')), '',
        '<span class="pg-icon-tile pg-icon-tile-lg ' . ($claude ? 'pg-tone-violet' : 'pg-tone-blue') . '" aria-hidden="true"><i class="bi ' . ($claude ? 'bi-stars' : 'bi-cpu') . '"></i></span>');
}

/**
 * A named submit button of the settings form in one of those drawers, with
 * what stands beside it.
 *
 * @param string $form    the settings form's id
 * @param string $action  the button's name without ws_
 * @param string $class
 * @param string $inner   HTML
 * @param string $confirm asked before it is sent, '' for nothing
 * @param string $after   HTML after the button
 * @param string $wrap    classes of the element around both
 * @return string HTML
 */
function ws_assistant_own_button($form, $action, $class, $inner, $confirm = '', $after = '', $wrap = '')
{
    return '<div' . (($wrap !== '') ? ' class="' . h($wrap) . '"' : '') . '><button type="submit" name="ws_' . h($action) . '" value="1" form="' . h($form) . '" class="' . h($class) . '"'
        . (($confirm !== '') ? ' onclick="return confirm(' . h(json_encode($confirm)) . ');"' : '') . '>' . $inner . '</button>' . $after . '</div>';
}

/**
 * The foot of those drawers: Save, the buttons given and the last request,
 * which opens the latest ones.
 *
 * @param bool   $admin
 * @param string $form     the settings form's id
 * @param string $buttons  HTML
 * @param string $requests the id of the requests' drawer
 * @param string $last     the last request in words
 * @return string HTML
 */
function ws_assistant_own_foot_html($admin, $form, $buttons, $requests, $last)
{
    return ($admin ? '<button type="submit" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>' : '') . $buttons
        . (($last !== '') ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm" title="' . h(lang('The latest requests')) . '" data-bs-toggle="drawer" data-bs-target="#' . h($requests) . '" aria-controls="' . h($requests) . '">' . h($last) . '</button>' : '');
}
