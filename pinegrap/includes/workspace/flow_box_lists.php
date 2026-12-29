<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the lists the boxes of a flow choose from (a table, a contact
 * group, a list page, a kind of record, an agent, an MCP server, a scheduled
 * action, another flow, a channel): why one is empty and the screen that ends it, and that a chosen
 * value is gone. Each sentence is worded here alone and said by the box on
 * the canvas, the draft's problems, publishing, a run and the note of a
 * drafted flow. The "Write a post" box words its own (flow_post_box.php).
 *
 * A list of its own costs a case in each of ws_flow_box_choice(),
 * ws_flow_list_items(), ws_flow_list_misfit() (when something can be there
 * that does not fit), ws_flow_list_reason() and ws_flow_list_gone(), and
 * listChoice() on the canvas.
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
 * The list a box chooses from, the value it has chosen, and the settings it
 * would have with a choice made: what it lacks besides the choice is what it
 * still lacks with those. Null for a box with no such list. Pure.
 *
 * @param array $node a box of a normalized graph
 * @return array|null list, chosen ('' for none), filled (settings)
 */
function ws_flow_box_choice($node)
{
    $config = is_array($node['config'] ?? null) ? $node['config'] : array();
    $choice = function ($list, $setting, $filled) use ($config) {
        $chosen = $config[$setting] ?? '';
        $chosen = is_scalar($chosen) ? trim((string) $chosen) : '';

        return array('list' => $list, 'chosen' => ($chosen === '0') ? '' : $chosen, 'filled' => $filled);
    };

    switch ((string) ($node['kind'] ?? '')) {
        case 'row':
        case 'row_get':
        case 'rows_get':
            return $choice('tables', 'table_id', array('table_id' => 1));

        case 'row_add':
        case 'row_set':
            return $choice('tables_edit', 'table_id', array('table_id' => 1, 'cells' => '{"1":"-"}'));

        case 'contact_group':
            return $choice('groups', 'group_id', array('group_id' => 1));

        case 'email':
            return (($config['recipient'] ?? '') === 'group') ? $choice('mail_groups', 'group_id', array('group_id' => 1)) : null;

        case 'list_records':
            return $choice('list_pages', 'page_id', array('page_id' => 1));

        case 'record_get':
        case 'records_find':
            return $choice('reads', 'record', array('record' => 'order'));

        case 'agent':
            return $choice('agents', 'agent_id', array('agent_id' => 1, 'channel_id' => 1));

        case 'mcp':
            return $choice('mcp', 'server_id', array('server_id' => 1, 'tool' => '-'));

        case 'start_action':
            return $choice('targets', 'target_id', array('target_id' => 1));

        case 'start_flow':
            return $choice('flows', 'flow_id', array('flow_id' => 1));

        case 'post':
        case 'checkin':
        case 'approval':
        case 'mention':
            return $choice('channels', 'channel_id', array('channel_id' => 1));

        case 'task_digest':
            return (($config['mode'] ?? '') === 'channel') ? $choice('channels', 'channel_id', array('channel_id' => 1)) : null;
    }

    return null;
}

/**
 * ws_flow_box_choice() of a box in its flow: a message box of a flow that
 * starts when somebody joins a channel can write in the channel joined, so
 * no channel is missing there. Pure.
 *
 * @param array $node
 * @param array $graph ws_flow_graph_normalize()
 * @return array|null
 */
function ws_flow_node_choice($node, $graph)
{
    return ((($node['kind'] ?? '') === 'post') && ws_flow_starts_on_join($graph)) ? null : ws_flow_box_choice($node);
}

/**
 * May a box that writes rows write in this table: one the person may change
 * with a column that keeps what is written in it. Pure.
 *
 * @param array $table ws_flow_row_tables() entry
 * @return bool
 */
function ws_flow_table_writable($table)
{
    if (empty($table['edit'])) {
        return false;
    }

    foreach ((array) ($table['columns'] ?? array()) as $column) {
        if (ws_wtable_type_stores((string) $column['type'])) {
            return true;
        }
    }

    return false;
}

/**
 * The MCP servers an MCP box's form offers a person (ws_step_mcp_form_servers()):
 * a role-3 member's own flows hold no such box, so none.
 *
 * @param array $viewer
 * @return array[]
 */
function ws_flow_mcp_offered($viewer)
{
    if (ws_flow_builder_kind($viewer) === 'member') {
        return array();
    }

    return ws_step_mcp_form_servers(ws_mcp_active_servers(), function ($server) use ($viewer) {
        return ws_flow_mcp_account($viewer, $server);
    });
}

/**
 * Has the person an account to call this server with: their own or the
 * site's where people sign in, always elsewhere.
 *
 * @param array $viewer
 * @param array $server ws_mcp_servers() row
 * @return bool
 */
function ws_flow_mcp_account($viewer, $server)
{
    return ($server['auth_kind'] !== 'oauth') || (bool) ws_mcp_oauth_account($server, (int) $viewer['id']);
}

/**
 * What a list holds for a person, as the canvas offers it.
 *
 * @param array  $viewer
 * @param string $list    ws_flow_box_choice() list
 * @param int    $flow_id the flow the box is in, 0 for one not kept yet
 * @return array[]
 */
function ws_flow_list_items($viewer, $list, $flow_id = 0)
{
    switch ($list) {
        case 'tables':
            return ws_flow_row_tables($viewer);

        case 'tables_edit':
            return array_values(array_filter(ws_flow_row_tables($viewer), 'ws_flow_table_writable'));

        case 'groups':
            return ws_step_contact_group_choices($viewer);

        case 'mail_groups':
            return ws_flow_mail_groups($viewer);

        case 'list_pages':
            return ws_flow_records_pages();

        case 'reads':
            return ws_flow_steps_workspace_choices(ws_enabled(), array('reads' => ws_flow_record_get_kinds($viewer)))['reads'];

        case 'agents':
            return ws_step_agent_form_list($viewer);

        case 'mcp':
            return ws_flow_mcp_offered($viewer);

        case 'targets':
            return ws_scheduled_targets($viewer);

        case 'flows':
            // As chainTargets() on the canvas.
            return array_values(array_filter(ws_flows_list($viewer), function ($flow) use ($flow_id) {
                return ((int) $flow['id'] !== (int) $flow_id) && in_array($flow['access'], array('run', 'edit'), true);
            }));

        case 'channels':
            return ws_flow_list_channels($viewer);
    }

    return array();
}

/**
 * A channel the select of a flow's box offers (channelPick()), as one row:
 * public, or private with the person in it, and not archived. Whether there
 * is any is all that is asked.
 *
 * @param array $viewer
 * @return array[] id
 */
function ws_flow_list_channels($viewer)
{
    if (empty($viewer['member'])) {
        return array();
    }

    return (array) db_items("SELECT c.id FROM ws_channels c
        LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.archived_at = 0 AND c.kind IN ('public', 'private') AND (c.kind = 'public' OR m.user_id IS NOT NULL)
        LIMIT 1");
}

/**
 * The value an item of a list stands for in a box's settings. Pure.
 *
 * @param array $item ws_flow_list_items() entry
 * @return string
 */
function ws_flow_list_value($item)
{
    return (string) ($item['kind'] ?? $item['id'] ?? '');
}

/**
 * What is there for an empty list and does not fit, '' for nothing at all:
 * the word ws_flow_list_reason() reads.
 *
 * @param array  $viewer
 * @param string $list
 * @return string
 */
function ws_flow_list_misfit($viewer, $list)
{
    switch ($list) {
        case 'tables_edit':
            $tables = ws_flow_row_tables($viewer);

            return empty($tables) ? '' : (empty(array_filter(array_column($tables, 'edit'))) ? 'access' : 'columns');

        case 'groups':
            return db_value("SELECT id FROM contact_groups LIMIT 1") ? 'rules' : '';

        case 'list_pages':
            return !empty(ws_flow_records_pages_beside()) ? 'record' : (empty(ws_flow_records_pages(false)) ? '' : 'pages');

        case 'agents':
            return db_value("SELECT id FROM ws_agents WHERE status = 'active' AND kind IN ('app', 'model') LIMIT 1") ? 'channel' : '';

        case 'mcp':
            $servers = ws_mcp_active_servers();

            foreach ($servers as $server) {
                if (!ws_flow_mcp_account($viewer, $server) && !empty(ws_mcp_form_tools($server))) {
                    return 'account';
                }
            }

            return empty($servers) ? '' : 'tools';
    }

    return '';
}

/**
 * Why a list is empty for a person, null while it holds something: the
 * Workspace is off, its tables are not there yet, the account lacks a right,
 * there is nothing, or nothing that fits. Read by the person themself and by
 * a colleague, so it names the account and not "you"; it says who ends it
 * and names nothing the reader may not know of.
 *
 * @param array  $viewer
 * @param string $list
 * @param array  $items ws_flow_list_items()
 * @return array|null kind, text, to (ws_flow_list_door())
 */
function ws_flow_list_why($viewer, $list, $items)
{
    if (!empty($items)) {
        return null;
    }

    $ready = array('tables' => 'ws_wtables_ready', 'tables_edit' => 'ws_wtables_ready', 'agents' => 'ws_agents_ready', 'mcp' => 'ws_mcp_ready', 'targets' => 'ws_scheduled_ready');
    $ready = !isset($ready[$list]) || $ready[$list]();
    $may = true;

    if ($list === 'groups') {
        $may = ws_change_allowed($viewer, 'contact');
    } elseif ($list === 'targets') {
        $may = ws_can_schedule($viewer);
    } elseif ($list === 'mcp') {
        $may = (ws_flow_builder_kind($viewer) !== 'member');
    }

    return ws_flow_list_reason($list, array(
        'workspace' => ws_enabled(),
        'ready'     => $ready,
        'may'       => $may,
        'staff'     => (int) ($viewer['role'] ?? 3) < 3,
        'misfit'    => $ready ? ws_flow_list_misfit($viewer, $list) : '',
    ));
}

/**
 * ws_flow_list_why() from what was read. Pure but for lang().
 *
 * @param string $list
 * @param array  $facts workspace (it is on), ready (the tables are there),
 *                      may (the account's right), staff (role 0 to 2),
 *                      misfit (ws_flow_list_misfit())
 * @return array kind (off, setup, person, none, fit), text, to
 */
function ws_flow_list_reason($list, $facts)
{
    $why = function ($kind, $text, $to = '') {
        return array('kind' => $kind, 'text' => $text, 'to' => $to);
    };
    $misfit = (string) $facts['misfit'];

    if (!$facts['workspace'] && in_array($list, array('tables', 'tables_edit', 'agents', 'mcp', 'targets', 'channels'), true)) {
        return $why('off', ws_flow_workspace_off_text(), 'features');
    }

    if (!$facts['ready']) {
        return $why('setup', lang('The database has to be updated first: an administrator runs the software update.'), 'update');
    }

    switch ($list) {
        case 'tables':
        case 'tables_edit':
            if ($misfit === 'access') {
                return $why('fit', lang('No table was found whose rows may be changed with this account: make one under Data, or ask the owner of a table to share it for editing.'), 'data');
            }

            if ($misfit === 'columns') {
                return $why('fit', lang('No table was found with a column this box can write: whoever may change a table adds one to it under Data.'), 'data');
            }

            return $why('none', lang('No table was found that may be read with this account: make one under Data, or ask the owner of a table to share it.'), 'data');

        case 'groups':
            if (!$facts['may']) {
                return $why('person', lang('Contacts may not be changed with this account: it lacks the right to contacts. An administrator gives it on the account\'s screen.'));
            }

            if (!$facts['staff']) {
                return $why('person', lang('No contact group filled by hand is given to this account. An administrator gives one on the account\'s screen.'));
            }

            return ($misfit === 'rules')
                ? $why('fit', lang('Every contact group of this site is filled by rules, and this box changes only a group filled by hand: whoever manages contacts adds one.'), 'groups')
                : $why('none', lang('This site has no contact group yet: whoever manages contacts adds one.'), 'groups');

        case 'mail_groups':
            return $facts['staff']
                ? $why('none', lang('This site has no contact group yet: whoever manages contacts adds one.'), 'groups')
                : $why('person', lang('Only a team member who sends campaigns can write to a contact group.'));

        case 'list_pages':
            if ($misfit === 'record') {
                return $why('fit', lang('Every page whose list could be read shows a single record too, and its feed gives that record\'s part in the place of the list: whoever designs the site puts the list on a page of its own.'), 'studio');
            }

            return ($misfit === 'pages')
                ? $why('fit', lang('No page with a list of records can be read: the page and its list have to be open to everyone, and the form needs an RSS title field. Whoever designs the site sets them.'), 'studio')
                : $why('none', lang('No page of this site lists records yet: whoever designs the site puts a list of a form\'s records on a page.'), 'studio');

        case 'reads':
            return $why('person', lang('No kind of record may be read with this account: it lacks the rights to orders, products, contacts and forms. An administrator gives them on the account\'s screen.'));

        case 'agents':
            return ($misfit === 'channel')
                ? $why('fit', lang('No agent is allowed in a channel this account may write in: whoever manages a channel adds one in the channel\'s settings.'), 'channels')
                : $why('none', lang('No agent is turned on on this site. An administrator adds one in Site Settings > Assistants and agents.'), 'ws-agents');

        case 'flows':
            return $why('none', lang('There is no other flow this account may start: make one that is started by hand and publish it, or ask the owner of a flow to share it.'), 'flows');

        case 'channels':
            return $why('none', lang('No channel was found that this account reads: make one in the Workspace, or ask the owner of a private channel to add it.'), 'channels');

        case 'mcp':
            if (!$facts['may']) {
                return $why('person', lang('This kind of box is not open to your own flows.'));
            }

            if ($misfit === 'account') {
                return $why('person', lang('The MCP servers of this site are called with an account of one\'s own, and none is connected for this account: its owner connects one under My MCP connections.'), 'mcp');
            }

            return ($misfit === 'tools')
                ? $why('fit', lang('No MCP server has a tool turned on that reads. An administrator turns one on in Site Settings > Assistants and agents.'), 'ws-mcp')
                : $why('none', lang('No MCP server is turned on on this site. An administrator adds one in Site Settings > Assistants and agents.'), 'ws-mcp');
    }

    return $facts['may']
        ? $why('none', lang('This site has no scheduled action left to start: scheduled work is a flow of its own now, which the box “Start a flow” starts.'))
        : $why('person', lang('Only staff can schedule actions.'));
}

/**
 * That a chosen value is no longer among what a list holds: the one wording
 * for every value the reader may not know more of. Pure but for lang().
 *
 * @param string $list
 * @return string
 */
function ws_flow_list_gone($list)
{
    switch ($list) {
        case 'tables':
            return lang('The chosen table is gone, or it may not be read with this account: choose another one.');

        case 'tables_edit':
            return lang('The chosen table is gone, or its rows may not be changed with this account: choose another one.');

        case 'groups':
            return lang('The chosen contact group is gone, is filled by rules now, or may not be changed with this account: choose another one.');

        case 'mail_groups':
            return lang('The chosen contact group is gone: choose another one.');

        case 'list_pages':
            return lang('The chosen page is gone, or it no longer shows a list of records open to everyone with an RSS title field: choose another one.');

        case 'reads':
            return lang('Records of the chosen kind may not be read with this account: choose another kind.');

        case 'agents':
            return lang('The chosen agent is gone, is paused, or is allowed in no channel this account may write in: choose another one.');

        case 'mcp':
            return lang('The chosen MCP server is gone or turned off: choose another one.');

        case 'flows':
            return ws_flow_chain_refusal_text('gone');
    }

    return lang('The chosen scheduled action is gone, has ended or was cancelled: choose another one.');
}

/**
 * The values a person knows of that a list does not offer them, each by its
 * name with why; an empty text for one a box may keep all the same. A value
 * in neither is said to be gone (ws_flow_list_gone()).
 *
 * @param array  $viewer
 * @param string $list
 * @param array  $items ws_flow_list_items()
 * @return array value => name, text
 */
function ws_flow_list_unfit($viewer, $list, $items)
{
    $offered = array_map('ws_flow_list_value', $items);
    $out = array();

    if ($list === 'tables_edit') {
        foreach (ws_flow_row_tables($viewer) as $table) {
            $out[$table['id']] = array('name' => $table['name'], 'text' => $table['edit']
                ? lang(array('string' => '“{var:1}” has no column this box can write: whoever may change the table adds one to it.', 'vars' => $table['name']))
                : ws_flow_list_gone($list));
        }
    }

    if ($list === 'list_pages') {
        foreach (ws_flow_records_pages_beside() as $page) {
            $name = ($page['title'] !== '') ? $page['title'] . ' (' . $page['name'] . ')' : $page['name'];
            $out[$page['id']] = array('name' => $name, 'text' => lang(array(
                'string' => '“{var:1}” shows a single record beside its list, and its feed gives that record\'s part in the place of the list: choose a page that shows the list alone.', 'vars' => $name)));
        }
    }

    if ($list === 'reads') {
        foreach (ws_flow_record_get_fields() as $kind => $info) {
            $out[$kind] = array('name' => (string) $info['label'], 'text' => (!ws_enabled() && in_array($kind, ws_flow_records_workspace(), true))
                ? ws_flow_workspace_off_text() : ws_flow_list_gone($list));
        }
    }

    // The servers turned on stand on everybody's My MCP connections; one
    // whose tools all ask first is built over the API and runs.
    if (($list === 'mcp') && (ws_flow_builder_kind($viewer) !== 'member')) {
        foreach (ws_mcp_active_servers() as $id => $server) {
            $out[$id] = array('name' => '@' . $server['alias'], 'text' => ws_flow_mcp_account($viewer, $server)
                ? (empty(ws_mcp_tools_on($server)) ? lang(array('string' => '@{var:1} has no tool turned on. An administrator turns one on in Site Settings > Assistants and agents.', 'vars' => $server['alias'])) : '')
                : lang(array('string' => 'Connect your own account to @{var:1} first: nobody\'s account is connected there for you.', 'vars' => $server['alias'])));
        }
    }

    return array_diff_key($out, array_flip($offered));
}

/**
 * How many entries a list stops at, 0 for one that is whole: past it a value
 * not offered may still be there.
 *
 * @param string $list
 * @return int
 */
function ws_flow_list_limit($list)
{
    return array('tables' => 200, 'tables_edit' => 200, 'groups' => 300, 'targets' => 300)[$list] ?? 0;
}

/**
 * Is a chosen value there for the person, although their list does not name
 * it: past the list's end, or a table whose owner has left the team, which
 * the box waits for.
 *
 * @param array  $viewer
 * @param string $list
 * @param string $chosen
 * @return bool
 */
function ws_flow_list_reaches($viewer, $list, $chosen)
{
    switch ($list) {
        case 'tables':
            return ws_wtables_ready() && (ws_wtable_flow_check($viewer, (int) $chosen, 'view') !== 'refused');

        case 'tables_edit':
            return ws_wtables_ready() && (ws_wtable_flow_check($viewer, (int) $chosen, 'edit') !== 'refused')
                && ws_flow_table_writable(array('edit' => true, 'columns' => ws_wtable_columns((int) $chosen)));

        case 'groups':
            return ws_step_contact_group_name($viewer, (int) $chosen) !== null;

        case 'targets':
            $target = ws_can_schedule($viewer) ? ws_scheduled_action((int) $chosen) : null;

            return $target && !in_array($target['status'], array('cancelled', 'done'), true);

        case 'flows':
            // Its own flow, a draft: ws_flow_chain_check() says what is wrong.
            return in_array(ws_flow_access($viewer, ws_flow((int) $chosen)), array('run', 'edit'), true);

        case 'channels':
            // Each box says itself what is wrong with a channel it names.
            return true;
    }

    return false;
}

/**
 * What is wrong with a box's choice for a person, '' for nothing: the list
 * is empty, or the chosen value is gone. Nothing chosen from a list that
 * holds something is the box's own to say.
 *
 * @param array      $viewer
 * @param string     $list
 * @param string|int $chosen '' or 0 for none
 * @param int        $flow_id the flow the box is in
 * @return string
 */
function ws_flow_list_refusal($viewer, $list, $chosen, $flow_id = 0)
{
    $chosen = in_array($chosen, array('', '0', 0), true) ? '' : (string) $chosen;

    if (($chosen !== '') && ws_flow_list_reaches($viewer, $list, $chosen)) {
        return '';
    }

    $items = ws_flow_list_items($viewer, $list, $flow_id);

    if (($chosen !== '') && in_array($chosen, array_map('ws_flow_list_value', $items), true)) {
        return '';
    }

    $unfit = ($chosen !== '') ? (ws_flow_list_unfit($viewer, $list, $items)[$chosen] ?? null) : null;

    if (($unfit !== null) && ($unfit['text'] === '')) {
        return '';
    }

    $why = ws_flow_list_why($viewer, $list, $items);

    if ($why !== null) {
        return $why['text'];
    }

    return ($chosen === '') ? '' : (($unfit !== null) ? $unfit['text'] : ws_flow_list_gone($list));
}

/**
 * A graph's problems with what is wrong with the choices of its boxes, in
 * the place of the sentences that only ask for the choice. A box refused
 * whole (the Workspace is off, a kind a role-3 member's flow may not hold)
 * is left to that refusal.
 *
 * @param array[]    $problems ws_flow_problems()
 * @param array      $graph    ws_flow_graph_normalize()
 * @param array|int|null $viewer whose rights count, the flow's owner: their
 *                               id is read only for a graph with such a box
 * @param callable   $refusal  ws_flow_list_refusal()
 * @param bool|null  $workspace_on ws_enabled() when null
 * @param int        $flow_id  the flow, which is no choice of its own box
 * @return array[] ws_flow_problem()
 */
function ws_flow_list_problems($problems, $graph, $viewer, $refusal = 'ws_flow_list_refusal', $workspace_on = null, $flow_id = 0)
{
    $names = null;
    $said = array();

    foreach ((array) $graph['nodes'] as $node) {
        $choice = ws_flow_node_choice($node, $graph);

        if ($choice === null) {
            continue;
        }

        $viewer = is_int($viewer) ? ws_step_post_box_viewer($viewer) : $viewer;

        if (!is_array($viewer)) {
            return $problems;
        }

        if (ws_flow_list_box_refused($viewer, $node, $workspace_on)) {
            continue;
        }

        $key = $choice['list'] . ':' . $choice['chosen'];
        $said[$key] = $said[$key] ?? (string) $refusal($viewer, $choice['list'], $choice['chosen'], $flow_id);

        if ($said[$key] === '') {
            continue;
        }

        $names = $names ?? ws_flow_box_names($graph['nodes']);
        $id = (string) $node['id'];
        $name = $names[$id] ?? ws_flow_box_name($node);
        $lacks = function ($config) use ($node, $name) {
            if ($node['kind'] === 'start_flow') {
                return ws_flow_chain_problems($config, $name);
            }

            return in_array($node['kind'], array('row', 'mention'), true) ? ws_flow_anchor_problems($node['kind'], $config, $name) : ws_step_config_problems($node['kind'], $config, $name);
        };
        $asks = array_diff($lacks($node['config']), $lacks($choice['filled'] + $node['config']));

        // A row start's deleted table has a sentence of its own too
        // (ws_flow_start_gone_problems()).
        $problems = array_values(array_filter($problems, function ($problem) use ($id, $asks) {
            return ((string) $problem['node'] !== $id) || (($problem['code'] !== 'start_gone') && !in_array($problem['text'], $asks, true));
        }));
        $problems[] = ws_flow_problem('bad_config', ($id !== '') ? $id : null, null,
            lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array($name, $said[$key]))));
    }

    return $problems;
}

/**
 * Is a box refused whole, whatever it has chosen? Pure but for the
 * Workspace's switch when it is not given.
 *
 * @param array     $viewer
 * @param array     $node
 * @param bool|null $workspace_on
 * @return bool
 */
function ws_flow_list_box_refused($viewer, $node, $workspace_on = null)
{
    return (!($workspace_on ?? ws_enabled()) && ws_flow_node_needs_workspace($node))
        || ((ws_flow_builder_kind($viewer) === 'member') && (ws_flow_member_node_refusal($node) !== ''));
}

/**
 * The first notes of a draft: why a box of it finds its list empty, each
 * reason once, read with the rights of whoever asked for the draft; the
 * "Write a post" box's first.
 *
 * @param array    $viewer
 * @param array    $graph ws_flow_graph_normalize()
 * @param callable $why   viewer, list => ws_flow_list_why()
 * @return string[]
 */
function ws_flow_empty_notes($viewer, $graph, $why = null)
{
    $notes = ws_step_post_box_empty_notes($viewer, $graph);
    $lists = array();
    $why = $why ?? function ($viewer, $list) {
        return ws_flow_list_why($viewer, $list, ws_flow_list_items($viewer, $list));
    };

    foreach ((array) $graph['nodes'] as $node) {
        $choice = ws_flow_node_choice($node, $graph);

        if (($choice === null) || isset($lists[$choice['list']]) || ws_flow_list_box_refused($viewer, $node)) {
            continue;
        }

        $lists[$choice['list']] = true;
        $found = $why($viewer, $choice['list']);

        if ($found !== null) {
            $notes[] = (string) $found['text'];
        }
    }

    return array_values(array_unique($notes));
}

/**
 * The screen a reason leads to; no address for a reader who may not open it.
 *
 * @param array  $viewer
 * @param string $to ws-ai, ws-agents, ws-mcp (cards of Assistants and
 *                   agents), features, update, studio, data, groups,
 *                   channels, flows, mcp, '' for none
 * @return array url, label ('' for none)
 */
function ws_flow_list_door($viewer, $to)
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $staff = (int) ($viewer['role'] ?? 3) < 3;
    $none = array('url' => '', 'label' => '');

    switch ($to) {
        case 'ws-ai':
        case 'ws-agents':
        case 'ws-mcp':
            // Loads the settings registry with it, which asks who may open
            // the category.
            $link = pg_settings_workspace_link($to);

            return pg_settings_may_open('workspace_assistants', $viewer) ? array('url' => $base . $link, 'label' => lang('Open Assistants and agents')) : $none;

        case 'features':
            $link = pg_settings_link('features', 'pgset-features');

            return pg_settings_may_open('features', $viewer) ? array('url' => $base . $link, 'label' => lang('Open Site Settings')) : $none;

        case 'update':
            return $staff ? array('url' => $base . 'software_update.php', 'label' => lang('Open Software Updater')) : $none;

        case 'studio':
            // The studio's home admits managers and up as its menu row does.
            return $staff ? array('url' => $base . 'view_system_styles.php', 'label' => lang('Open the Page Design Studio')) : $none;

        case 'groups':
            return $staff ? array('url' => $base . 'view_contact_groups.php', 'label' => lang('Open Contact Groups')) : $none;
    }

    $pages = array('data' => array('workspace_wtables.php', lang('Open Data')), 'channels' => array('workspace.php', lang('Open the Workspace')), 'flows' => array('workspace_flows.php', lang('Open Flows')), 'mcp' => array('workspace_mcp.php', lang('Open My MCP connections')));

    return (isset($pages[$to]) && !empty($viewer['member'])) ? array('url' => $base . $pages[$to][0], 'label' => $pages[$to][1]) : $none;
}

/**
 * What the canvas is told of each list beside its entries: why it is empty
 * with the way out, what it says of a chosen value it does not name, and the
 * values it names although it does not offer them.
 *
 * @param array $viewer
 * @param array $steps ws_flow_js_config() steps
 * @return array list => why (text, url, label; null while it holds something), gone ('' where the list may go on), unfit (value => name, text)
 */
function ws_flow_lists_form($viewer, $steps)
{
    $out = array();
    $steps['tables_edit'] = array_values(array_filter((array) $steps['tables'], 'ws_flow_table_writable'));

    foreach (array('tables', 'tables_edit', 'groups', 'mail_groups', 'list_pages', 'reads', 'agents', 'mcp', 'targets') as $list) {
        $items = (array) ($steps[$list] ?? array());
        $why = ws_flow_list_why($viewer, $list, $items);
        $limit = ws_flow_list_limit($list);
        // A list cut at its limit is asked before the values are sifted.
        $read = ($list === 'tables_edit') ? count((array) $steps['tables']) : count($items);

        $out[$list] = array(
            'why'   => ($why === null) ? null : array('text' => $why['text']) + ws_flow_list_door($viewer, $why['to']),
            'gone'  => (($limit > 0) && ($read >= $limit)) ? '' : ws_flow_list_gone($list),
            'unfit' => (object) ws_flow_list_unfit($viewer, $list, $items),
        );
    }

    // The canvas takes these entries from what it holds itself, the flow
    // list and the channels, so the reason goes along whatever there is.
    foreach (array('flows', 'channels') as $list) {
        $why = ws_flow_list_why($viewer, $list, array());

        $out[$list] = array(
            'why'   => array('text' => $why['text']) + ws_flow_list_door($viewer, $why['to']),
            'gone'  => ($list === 'flows') ? ws_flow_list_gone($list) : '',
            'unfit' => (object) array(),
        );
    }

    return $out;
}
