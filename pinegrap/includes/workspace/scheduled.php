<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - scheduled actions: something the team wants done at a given
 * time, or when another scheduled action has finished, written once and left
 * to run. Each has a name, the rules that must all hold when it runs (its
 * time or "when another one starts it", and optionally the value of a record,
 * a count such as the overdue tasks or the new orders, a working day, some
 * days of the week or the hours of the day), one action, and follow-ups done
 * depending on how the action went: on success, on failure, when it was
 * skipped, or always.
 *
 * The actions are ones the workspace already does safely, and a few that
 * look outwards: write in a channel, send an e-mail, let people know in
 * their inbox, open a task, ask people of a channel to approve something
 * (approvals.php), change a record the way a change proposed by
 * Claude is applied (includes/workspace/changes.php), post a summary of the
 * counts, call a webhook, check that a web address answers or how long its
 * certificate has left, and start another scheduled action.
 *
 * An action may also have no time of its own and wait for somebody to join a
 * channel (the "join" rule): the join puts it in the queue with the newcomer
 * named, which is how a channel greets the people who come in and asks them
 * to say who they are.
 *
 * Or it waits for something to happen on the site (the "event" rule): a new
 * order, an order that changed status, a submitted form, a product low in
 * stock - or in the workspace itself: a task completed, moved or gone
 * overdue, an approval request settled, a guest writing. The event is kept
 * where it happened and the run picks it up (includes/workspace/watch.php),
 * putting the action in the queue with the event carried, so its texts can
 * name the record ({{record}}).
 *
 * A scheduled message (kind "message", scheduled_messages.php) is the plain
 * bridge from the writing box: one message written now and posted later, by
 * anybody in the team, run by the same machinery.
 *
 * Starting another one is how actions are chained: the follow-up puts the
 * other action in a queue (ws_scheduled_queue) for now or for a while later,
 * and the next run takes it from there. A chain carries its depth, and stops
 * at WS_SCHEDULED_CHAIN_DEPTH; an action is not started by others more often
 * than WS_SCHEDULED_CHAIN_HOURLY times an hour, so two actions that start
 * each other cannot run away.
 *
 * Staff only (roles 0-2) create, change and see them. An action runs with the
 * rights its creator holds when it runs, not the ones held when it was
 * written: somebody who has left the staff since leaves actions that fail.
 *
 * Nothing here runs by itself. ws_scheduled_run() is called by the screens'
 * ws_tick (a channel that is open asks for it as soon as ws_sync reports
 * something due), by the general job on every tick (job.php) and by the
 * workspace's scheduled job, so an action is late by at most the time until
 * somebody opens the workspace or the general job next runs - a minute on a
 * site that schedules it every minute. The same run lets approval requests
 * expire and reminds about them and about read receipts (approvals.php,
 * acks.php); ws_scheduled_due() reports those as due too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/**
 * The most addresses one e-mail action writes to.
 */
define('WS_SCHEDULED_MAX_RECIPIENTS', 20);

/**
 * Seconds a claimed run holds its action before another run may take it: a
 * request that died half way through does not keep the action forever.
 */
define('WS_SCHEDULED_LOCK', 600);

/**
 * The most actions one run carries out: a backlog after a long quiet spell
 * is worked off over several requests rather than in one.
 */
define('WS_SCHEDULED_BATCH', 5);

/**
 * How many actions may follow one another in a chain, the first included.
 */
define('WS_SCHEDULED_CHAIN_DEPTH', 8);

/**
 * How often one action may be started by others in an hour.
 */
define('WS_SCHEDULED_CHAIN_HOURLY', 60);

/**
 * The most follow-ups one action has.
 */
define('WS_SCHEDULED_MAX_FOLLOW', 5);

/**
 * The shortest repeat in minutes: a web check every five minutes is often
 * enough, and a page that is asked for every minute notices.
 */
define('WS_SCHEDULED_MIN_MINUTES', 5);

/**
 * How many channels for customers one person's lead steps open in an hour:
 * a form sent again and again with new addresses must not fill the
 * Workspace. A channel the customer already has is reused, not counted.
 */
define('WS_SCHEDULED_LEAD_HOURLY', 20);

/**
 * The most of a webhook's answer a flow's box keeps for the boxes after it
 * ({{node.<id>.body}}), in bytes.
 */
define('WS_SCHEDULED_WEBHOOK_BODY_BYTES', 16384);

/**
 * Are the tables there (2026.4.5, 5.81)?
 *
 * @return bool
 */
function ws_scheduled_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_scheduled_actions') && pg_schema_has('ws_scheduled_runs');
    }

    return $ready;
}

/**
 * Are the follow-ups, the queue of chains and the notices there (2026.4.5,
 * 5.85)? Without them an action keeps the single "then" of 5.81.
 *
 * @return bool
 */
function ws_scheduled_chains_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_scheduled_ready()
            && function_exists('waf_table_has_column')
            && waf_table_has_column('ws_scheduled_actions', 'follow')
            && waf_table_has_column('ws_scheduled_runs', 'source_action_id')
            && waf_table_has_column('ws_scheduled_queue', 'due_at')
            && waf_table_has_column('ws_scheduled_notices', 'inbox_id');
    }

    return $ready;
}

/**
 * Do scheduled actions know their kind (2026.4.8, 8.81)? Without the column
 * every row is an action and no message can be scheduled.
 *
 * @return bool
 */
function ws_scheduled_messages_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_scheduled_ready() && function_exists('waf_table_has_column')
            && waf_table_has_column('ws_scheduled_actions', 'kind');
    }

    return $ready;
}

/**
 * The condition that keeps a list to the scheduled actions, leaving the
 * scheduled messages (each person's own) out.
 *
 * @param string $alias the table's alias in the query
 * @return string " AND ..." or ""
 */
function ws_scheduled_actions_only($alias = '')
{
    return ws_scheduled_messages_ready() ? " AND " . (($alias !== '') ? $alias . '.' : '') . "kind = 'action'" : '';
}

/**
 * The condition that keeps a run to the rows of ws_scheduled_actions it may
 * carry out: every one while the Workspace is on; with it off only the
 * anchors of flows, which run at every site (pg_flows_enabled()), while the
 * Workspace's own scheduled actions and messages wait for it to be switched
 * on again. Pure.
 *
 * @param bool   $workspace_on ws_enabled()
 * @param bool   $flows_ready  ws_flows_ready(): the flow_id column is there
 * @param string $alias        the table's alias in the query
 * @return string " AND ..." or ""
 */
function ws_scheduled_running_where($workspace_on, $flows_ready, $alias = '')
{
    if ($workspace_on) {
        return '';
    }

    return $flows_ready ? " AND " . (($alias !== '') ? $alias . '.' : '') . "flow_id > 0" : ' AND 1 = 0';
}

/**
 * ws_scheduled_running_where() for this site.
 *
 * @param string $alias
 * @return string
 */
function ws_scheduled_running_only($alias = '')
{
    return ws_scheduled_running_where(ws_enabled(), function_exists('ws_flows_ready') && ws_flows_ready(), $alias);
}

/**
 * The condition that leaves out the scheduled actions and messages of a
 * creator whose account is disabled (user.user_disabled_at): nothing runs
 * in such an account's name, and the row is left as it is, so enabling the
 * account brings it back at its next pass. A flow's anchor is asked by
 * ws_flow_anchor_start(), whose failed start the flow's runs show. Pure.
 *
 * @param bool   $disabled_column pg_user_has_disabled_at()
 * @param bool   $flows_ready     ws_flows_ready(): the flow_id column is there
 * @param string $alias           the table's alias in the query
 * @return string " AND ..." or ""
 */
function ws_scheduled_creator_enabled_where($disabled_column, $flows_ready, $alias = '')
{
    if (!$disabled_column) {
        return '';
    }

    $prefix = ($alias !== '') ? $alias . '.' : '';
    $creator = $prefix . "created_by NOT IN (SELECT user_id FROM user WHERE user_disabled_at > 0)";

    return $flows_ready ? " AND (" . $prefix . "flow_id > 0 OR " . $creator . ")" : " AND " . $creator;
}

/**
 * ws_scheduled_creator_enabled_where() for this site.
 *
 * @param string $alias
 * @return string
 */
function ws_scheduled_creator_enabled_only($alias = '')
{
    return ws_scheduled_creator_enabled_where(function_exists('pg_user_has_disabled_at') && pg_user_has_disabled_at(),
        function_exists('ws_flows_ready') && ws_flows_ready(), $alias);
}

/**
 * Is the action, not a flow's anchor, one whose creator's account is
 * disabled?
 *
 * @param array $row
 * @return bool
 */
function ws_scheduled_creator_disabled($row)
{
    return ((int) ($row['flow_id'] ?? 0) <= 0) && function_exists('pg_user_id_is_disabled')
        && pg_user_id_is_disabled((int) ($row['created_by'] ?? 0));
}

/**
 * The status and next time a run held back by a disabled creator leaves on
 * the action: those it had, so enabling the account carries it on. Pure.
 *
 * @param array $row status, next_run_at
 * @return array array(status, next_run_at)
 */
function ws_scheduled_held_finish($row)
{
    $status = (string) ($row['status'] ?? '');

    return array(in_array($status, array('active', 'paused', 'done', 'failed', 'cancelled'), true) ? $status : 'active', max(0, (int) ($row['next_run_at'] ?? 0)));
}

/**
 * The same for a start waiting in ws_scheduled_queue: with the Workspace
 * off, only a start of a flow's anchor is taken. Pure.
 *
 * @param bool $workspace_on
 * @param bool $flows_ready
 * @return string " AND ..." or ""
 */
function ws_scheduled_queue_running_where($workspace_on, $flows_ready)
{
    if ($workspace_on) {
        return '';
    }

    return $flows_ready ? " AND action_id IN (SELECT id FROM ws_scheduled_actions WHERE flow_id > 0)" : ' AND 1 = 0';
}

/**
 * ws_scheduled_queue_running_where() for this site.
 *
 * @return string
 */
function ws_scheduled_queue_running_only()
{
    return ws_scheduled_queue_running_where(ws_enabled(), function_exists('ws_flows_ready') && ws_flows_ready());
}

/**
 * Do scheduled actions say which of them are a flow's anchor (2026.11.0,
 * 11.0.88)? Before the step every row with a flow is a hidden anchor.
 *
 * @return bool
 */
function ws_scheduled_anchor_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('ws_flows_ready') && ws_flows_ready()
            && pg_schema_has('ws_scheduled_actions', 'anchor');
    }

    return $ready;
}

/**
 * Is the row the hidden anchor of a flow, the row its start box writes? A
 * converted anchor, a scheduled action a flow now carries out, is not: it
 * stays an action with its card, history and news. A row read before the
 * anchor column is hidden when it has a flow. Pure.
 *
 * @param array $row ws_scheduled_actions row
 * @return bool
 */
function ws_scheduled_anchor_hidden($row)
{
    if (array_key_exists('anchor', (array) $row)) {
        return (string) $row['anchor'] === 'hidden';
    }

    return (int) ($row['flow_id'] ?? 0) > 0;
}

/**
 * Is the row a scheduled action a flow now carries out (a converted
 * anchor)? Pure.
 *
 * @param array $row ws_scheduled_actions row
 * @return bool
 */
function ws_scheduled_anchor_converted($row)
{
    return ((int) ($row['flow_id'] ?? 0) > 0) && ((string) ($row['anchor'] ?? '') === 'converted');
}

/**
 * The condition that leaves the hidden anchors of flows (flow_anchors.php)
 * out of the lists of scheduled actions; a converted one stays in them. The
 * starts by event and join read every anchor through
 * ws_scheduled_actions_only(): they are what starts the flow.
 *
 * @param string $alias the table's alias in the query
 * @return string " AND ..." or ""
 */
function ws_scheduled_anchors_out($alias = '')
{
    $column = (($alias !== '') ? $alias . '.' : '');

    if (ws_scheduled_anchor_ready()) {
        return " AND " . $column . "anchor <> 'hidden'";
    }

    return (function_exists('ws_flows_ready') && ws_flows_ready()) ? " AND " . $column . "flow_id = 0" : '';
}

/**
 * Can a start in the queue carry who it is about (2026.4.8, 8.81)? The join
 * rule names the newcomer that way.
 *
 * @return bool
 */
function ws_scheduled_join_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_scheduled_chains_ready() && waf_table_has_column('ws_scheduled_queue', 'context');
    }

    return $ready;
}

/**
 * May this person create, change and see scheduled actions? Staff in the
 * team.
 *
 * @param array $viewer
 * @return bool
 */
function ws_can_schedule($viewer)
{
    return !empty($viewer['member']) && ((int) $viewer['role'] < 3) && ws_scheduled_ready();
}

/**
 * One scheduled action, its JSON parts decoded.
 *
 * @param int $id
 * @return array|null
 */
function ws_scheduled($id)
{
    if (!ws_scheduled_ready() || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_scheduled_actions WHERE id = '" . (int) $id . "'");

    return is_array($row) ? ws_scheduled_decode($row) : null;
}

/**
 * One scheduled action, never somebody's scheduled message: what the staff's
 * screen reads, changes and runs.
 *
 * @param int $id
 * @return array|null
 */
function ws_scheduled_action($id)
{
    $row = ws_scheduled($id);

    // A flow's hidden anchor is the flow's, changed and run only through it;
    // a converted one is still the action it was.
    return ($row && ((string) ($row['kind'] ?? 'action') === 'action') && !ws_scheduled_anchor_hidden($row)) ? $row : null;
}

/**
 * The JSON columns of a row as arrays. An action written before the
 * follow-ups (5.81) has one "then", done when the action went well: it reads
 * as that follow-up.
 *
 * @param array $row
 * @return array
 */
function ws_scheduled_decode($row)
{
    foreach (array('rules', 'action', 'then_action', 'follow') as $column) {
        $value = json_decode((string) ($row[$column] ?? ''), true);
        $row[$column] = is_array($value) ? $value : null;
    }

    if (!is_array($row['rules'])) {
        $row['rules'] = array();
    }

    if (!is_array($row['follow'])) {
        $row['follow'] = is_array($row['then_action']) ? array(array('on' => 'done', 'do' => $row['then_action'])) : array();
    }

    return $row;
}

/**
 * How a time rule repeats.
 *
 * @return array key => label
 */
function ws_scheduled_repeats()
{
    return array(
        'none'     => lang('Once'),
        'minutes'  => lang('Every few minutes'),
        'hourly'   => lang('Every hour'),
        'daily'    => lang('Every day'),
        'workdays' => lang('Every working day'),
        'weekly'   => lang('Every week'),
        'monthly'  => lang('Every month'),
        'yearly'   => lang('Every year'),
    );
}

/**
 * How a record rule or a count compares.
 *
 * @return array key => label
 */
function ws_scheduled_operators()
{
    return array(
        'eq'        => lang('is'),
        'neq'       => lang('is not'),
        'empty'     => lang('is empty'),
        'not_empty' => lang('is not empty'),
        'gt'        => lang('is more than'),
        'gte'       => lang('is at least'),
        'lt'        => lang('is less than'),
        'lte'       => lang('is at most'),
        'contains'  => lang('contains'),
        'within'    => lang('falls within the next days'),
        'overdue'   => lang('has gone by'),
    );
}

/**
 * The comparisons a count takes.
 *
 * @return string[]
 */
function ws_scheduled_count_operators()
{
    return array('gt', 'gte', 'lt', 'lte', 'eq', 'neq');
}

/**
 * When a follow-up is done: by how the action went.
 *
 * @return array key => label
 */
function ws_scheduled_outcomes()
{
    return array(
        'done'    => lang('If it went well'),
        'failed'  => lang('If it failed'),
        'skipped' => lang('If it was skipped'),
        'always'  => lang('Always'),
    );
}

/**
 * The shapes a webhook's body takes: the full account of the run, or the one
 * text field the chat services read (Slack, Microsoft Teams and Google Chat
 * read "text", Discord "content").
 *
 * @return array key => label
 */
function ws_scheduled_webhook_formats()
{
    return array(
        'generic' => lang('JSON with the details of the run'),
        'text'    => lang('Chat message (Slack, Teams, Google Chat)'),
        'discord' => lang('Discord message'),
    );
}

/**
 * The kinds of change a scheduled action does not make: a channel's summary,
 * the workspace's own tasks and notes, which an assistant proposes, and a
 * sales quote or a variant set, which is only ever added, and the site's
 * settings and a person's own status, quiet hours and plans, which a person applies
 * from their assistant's card, an earlier version of a page, a release
 * bundle and a page's times, which a person presses, and the rest of a task
 * (ai_task_kinds.php) and of its board (ai_board_kinds.php).
 *
 * @return string[]
 */
function ws_scheduled_change_skipped()
{
    return array('channel', 'task', 'task_note', 'task_file', 'note', 'erp_quote', 'erp_invoice', 'erp_make', 'variant_set', 'setting', 'maintenance_page', 'own_status', 'own_quiet_hours', 'own_plan', 'memory_record', 'message_mark', 'message_task', 'approval',
        'page_restore', 'bundle_publish', 'page_times', 'board_column', 'board_statuses', 'board_field', 'board_import',
        'task_note_edit', 'task_restore', 'task_copy', 'task_item', 'task_repeat', 'task_handover', 'task_time', 'task_timer');
}

/**
 * The kinds of record a rule can look at, and a change can be made to: the
 * kinds of change the workspace knows (a channel's summary aside - it is not
 * something to wait for), and tasks, whose state is the usual thing to wait
 * on.
 *
 * @return array type => [label, tag, fields => name => [kind, limit, label, column]]
 */
function ws_scheduled_record_types()
{
    $out = array();

    foreach (ws_change_types() as $type => $info) {
        // A task note or file, a note, a sales quote or a variant set is
        // only ever added from here: nothing to wait on.
        if (in_array($type, array('channel', 'task_note', 'task_file', 'note', 'erp_quote', 'erp_invoice', 'variant_set', 'setting', 'maintenance_page', 'own_status', 'own_quiet_hours', 'own_plan', 'memory_record', 'message_mark', 'message_task', 'approval',
            'page_restore', 'bundle_publish', 'page_times', 'board_column', 'board_statuses', 'board_field', 'board_import', 'keeper_rhythm',
            'task_note_edit', 'task_restore', 'task_copy', 'task_item', 'task_repeat', 'task_handover', 'task_time', 'task_timer'), true)) {
            continue;
        }

        // A form's answers, a product's pictures, options, prices by market,
        // zones, stock and shelves by location, a bundle's contents and the
        // values of its Submit Form are sets, not one value to wait on. What
        // only a kind's card sets (`card`) is not offered either. The staff's note
        // of an order goes into no run: a run's messages may reach the buyer.
        $fields = array_filter(array_diff_key($info['fields'], array_flip($info['card'] ?? array())), function ($field) {
            return !in_array($field[0], array('answers', 'images', 'image_alts', 'options', 'market_prices', 'zones', 'stock_places', 'shelves', 'bundle_items', 'sale_values', 'record_files', 'page_picture'), true)
                && !in_array($field[3] ?? '', array('staff_note'), true);
        });

        $out[$type] = array('label' => $info['label'], 'tag' => $info['tag'], 'fields' => $fields);
    }

    // A make is entered once and at most undone: nothing to wait on.
    unset($out['erp_make']);

    $out['task'] = array(
        'label'  => lang('Task'),
        'tag'    => 'task',
        'fields' => array(
            'status'   => array('enum', array('todo', 'doing', 'waiting', 'done', 'cancelled'), lang('Status'), 'status'),
            'priority' => array('enum', array('low', 'normal', 'high', 'urgent'), lang('Priority'), 'priority'),
            'due_date' => array('date', 0, lang('Due date'), 'due_date'),
        ),
    );

    return $out;
}

// ─── Counts ─────────────────────────────────────────────────────────────

/**
 * The counts a rule can wait on and a summary can list. Each is one indexed
 * read of a table the site keeps anyway; the visitor counts come from the
 * hourly rollup, never from the raw log. since: the count is of what came
 * "since the last run", in the bounds ws_scheduled_count_bounds() gives.
 *
 * kind: count | money | minutes. scope: '' | channel (a channel's tasks only) |
 * threshold (a number the count is measured against). right: what the
 * creator must be able to see. help: what is counted, for a count its label
 * does not tell.
 *
 * @return array key => label, kind, scope, right, group, since, help (both optional)
 */
function ws_scheduled_metrics()
{
    static $metrics = null;

    if ($metrics !== null) {
        return $metrics;
    }

    $metrics = array(
        'tasks_open'        => array('label' => lang('Open tasks'), 'kind' => 'count', 'scope' => 'channel', 'right' => '', 'group' => 'work'),
        'tasks_overdue'     => array('label' => lang('Overdue tasks'), 'kind' => 'count', 'scope' => 'channel', 'right' => '', 'group' => 'work'),
        'tasks_due_today'   => array('label' => lang('Tasks due today'), 'kind' => 'count', 'scope' => 'channel', 'right' => '', 'group' => 'work'),
        'tasks_done_today'  => array('label' => lang('Tasks done today'), 'kind' => 'count', 'scope' => 'channel', 'right' => '', 'group' => 'work'),
        'forms_new'         => array('label' => lang('New form submissions since the last run'), 'kind' => 'count', 'scope' => '', 'right' => 'forms', 'group' => 'web', 'since' => true,
            'help' => lang('What visitors and customers sent. A record staff made or imported is not counted, unless it was made for a customer.')),
        'comments_pending'  => array('label' => lang('Comments waiting for approval'), 'kind' => 'count', 'scope' => '', 'right' => '', 'group' => 'web'),
        'visitors_yesterday' => array('label' => lang('Visitors yesterday'), 'kind' => 'count', 'scope' => '', 'right' => '', 'group' => 'web'),
        'views_yesterday'   => array('label' => lang('Page views yesterday'), 'kind' => 'count', 'scope' => '', 'right' => '', 'group' => 'web'),
    );

    // Minutes written on tasks this week, from Monday (task_time.php).
    if (function_exists('ws_task_time_ready') && ws_task_time_ready()) {
        $metrics['time_logged_week'] = array('label' => lang('Time spent on tasks this week'), 'kind' => 'minutes', 'scope' => 'channel', 'right' => '', 'group' => 'work');
    }

    if (defined('ECOMMERCE') && (ECOMMERCE === true)) {
        $metrics += array(
            'orders_new'    => array('label' => lang('New orders since the last run'), 'kind' => 'count', 'scope' => '', 'right' => 'ecommerce', 'group' => 'shop', 'since' => true),
            'orders_today'  => array('label' => lang('Orders today'), 'kind' => 'count', 'scope' => '', 'right' => 'ecommerce', 'group' => 'shop'),
            'sales_today'   => array('label' => lang('Sales today'), 'kind' => 'money', 'scope' => '', 'right' => 'ecommerce', 'group' => 'shop'),
            'stock_low'     => array('label' => lang('Products low in stock'), 'kind' => 'count', 'scope' => 'threshold', 'right' => 'ecommerce', 'group' => 'shop'),
        );
    }

    if (defined('ERP_ENABLED') && ERP_ENABLED && function_exists('waf_table_has_column') && waf_table_has_column('erp_invoices', 'due_date')) {
        $metrics += array(
            'invoices_overdue'        => array('label' => lang('Overdue sales invoices'), 'kind' => 'count', 'scope' => '', 'right' => 'erp', 'group' => 'erp'),
            'invoices_overdue_amount' => array('label' => lang('Amount overdue on sales invoices'), 'kind' => 'money', 'scope' => '', 'right' => 'erp', 'group' => 'erp'),
        );
    }

    return $metrics;
}

/**
 * The keys of the counts in money, whose condition is kept in minor units
 * and sent by the form in major units.
 *
 * @return string[]
 */
function ws_scheduled_money_metrics()
{
    $keys = array();

    foreach (ws_scheduled_metrics() as $key => $metric) {
        if ($metric['kind'] === 'money') {
            $keys[] = $key;
        }
    }

    return $keys;
}

/**
 * The channel condition of a task count: the channel the action names, or,
 * with none named, every channel but the agent channels and the discussions
 * under them, as the general task lists leave them out (tasks.php,
 * ws_tasks_agent_rule()). Pure.
 *
 * @param array   $metric ws_scheduled_metrics() entry
 * @param int     $param  the channel named, 0 for none
 * @param array[] $agents ws_tasks_agent_channels()
 * @return string '' or an " AND ..." condition on channel_id
 */
function ws_scheduled_metric_channel_sql($metric, $param, $agents)
{
    if (($metric['scope'] ?? '') !== 'channel') {
        return '';
    }

    if ((int) $param > 0) {
        return " AND channel_id = '" . (int) $param . "'";
    }

    if (empty($agents)) {
        return '';
    }

    $out = ws_tasks_agent_sql(ws_tasks_agent_rule((array) $agents, ''), 'channel_id');

    return ($out === '') ? '' : ' AND ' . $out;
}

/**
 * The moments a "since the last run" count is counted between. A box of a
 * flow counts in its run's window (ws_flow_count_window()); anything else
 * from the second after the action's previous run on, or the last day for one
 * that has not run.
 *
 * @param array $row the action, or what a box writes as (ws_step_action_row())
 * @return int[] the first second in; the first one past the end, 0 for no end
 */
function ws_scheduled_count_bounds($row)
{
    $window = !empty($row['count_of']) ? ws_flow_count_window($row['count_of']) : null;

    if ($window !== null) {
        return array($window['from'], $window['before']);
    }

    $last = (int) ($row['last_run_at'] ?? 0);

    return array((($last > 0) ? $last : time() - 86400) + 1, 0);
}

/**
 * One count now.
 *
 * @param array  $viewer the creator: a count they may not see, or one of a
 *                       channel they do not read, is refused
 * @param string $key
 * @param int    $param  a channel (scope channel) or a threshold
 * @param array  $row    what counts, for a count since its last run
 *                       (ws_scheduled_count_bounds())
 * @return array ok, value (int: a number, or minor units for money), text, error
 */
function ws_scheduled_metric_value($viewer, $key, $param = 0, $row = array())
{
    $metrics = ws_scheduled_metrics();
    $metric = $metrics[$key] ?? null;

    if ($metric === null) {
        return array('ok' => false, 'value' => 0, 'text' => '', 'error' => lang('That count is not known.'));
    }

    if (($metric['right'] !== '') && empty($viewer[$metric['right']])) {
        return array('ok' => false, 'value' => 0, 'text' => '', 'error' => lang('You may not see this count.'));
    }

    // A channel's count needs the creator to read that channel, asked at
    // every count: they may have left it after the action was saved.
    if (($metric['scope'] === 'channel') && ((int) $param > 0)) {
        $channel_row = ws_channel((int) $param);

        if (!$channel_row || !ws_can_read_channel($viewer, $channel_row)) {
            return array('ok' => false, 'value' => 0, 'text' => '', 'error' => lang('You may not see this count.'));
        }
    }

    list($from, $before) = !empty($metric['since']) ? ws_scheduled_count_bounds((array) $row) : array(0, 0);
    $today = date('Y-m-d');
    $midnight = strtotime($today . ' 00:00:00');
    $channel = ws_scheduled_metric_channel_sql($metric, $param, function_exists('ws_tasks_agent_channels') ? ws_tasks_agent_channels() : array());
    $channel .= ' AND ' . ws_task_live_sql();
    $open = "status NOT IN ('done', 'cancelled')";
    $value = 0;

    switch ($key) {
        case 'tasks_open':
            $value = (int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE " . $open . $channel);
            break;

        case 'tasks_overdue':
            $value = (int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE " . $open . " AND due_date IS NOT NULL AND due_date <> '0000-00-00' AND due_date < '" . $today . "'" . $channel);
            break;

        case 'tasks_due_today':
            $value = (int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE " . $open . " AND due_date = '" . $today . "'" . $channel);
            break;

        case 'tasks_done_today':
            $value = (int) db_value("SELECT COUNT(*) FROM ws_tasks WHERE status = 'done' AND completed_at >= '" . $midnight . "'" . $channel);
            break;

        case 'time_logged_week':
            $value = ws_task_time_week_minutes((int) $param, function_exists('ws_tasks_agent_out_sql') ? ws_tasks_agent_out_sql('t.channel_id') : '');
            break;

        case 'forms_new':
            // What visitors sent.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
            $value = pg_form_visitor_count($from, 0, $before)['count'];
            break;

        case 'comments_pending':
            // Comments on pages in the Recycle Bin are not waiting on anyone.
            $value = (int) db_value("SELECT COUNT(*) FROM comments LEFT JOIN page ON comments.page_id = page.page_id WHERE comments.published = '0'" . pg_comment_live_page_sql(pg_recycle_bin_folder_ids()));
            break;

        case 'visitors_yesterday':
        case 'views_yesterday':
            $column = ($key === 'visitors_yesterday') ? 'new_visitors' : 'page_views';
            $value = (int) db_value("SELECT COALESCE(SUM(" . $column . "), 0) FROM visitor_stats_hourly WHERE stat_date = '" . date('Y-m-d', strtotime('-1 day')) . "'");
            break;

        case 'orders_new':
            $value = (int) db_value("SELECT COUNT(*) FROM orders WHERE status IN ('complete', 'exported') AND order_date >= '" . $from . "'"
                . (($before > 0) ? " AND order_date < '" . $before . "'" : ''));
            break;

        case 'orders_today':
            $value = (int) db_value("SELECT COUNT(*) FROM orders WHERE status IN ('complete', 'exported') AND order_date >= '" . $midnight . "'");
            break;

        case 'sales_today':
            // In base: a market's order keeps its total in its own currency.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
            $value = (int) db_value("SELECT COALESCE(SUM(" . pg_order_revenue_base_sql() . "), 0) FROM orders WHERE status IN ('complete', 'exported') AND order_date >= '" . $midnight . "'");
            break;

        case 'stock_low':
            $threshold = max(0, (int) $param);
            $value = (int) db_value("SELECT COUNT(*) FROM products WHERE enabled = '1' AND inventory = '1' AND inventory_quantity <= '" . $threshold . "'"
                . (waf_table_has_column('products', 'recycled') ? " AND recycled = '0'" : ''));
            break;

        case 'invoices_overdue':
        case 'invoices_overdue_amount':
            // The Overdue list's rule, as the ERP row of the main menu counts
            // it: an invoice returned in full owes nothing, one with no due
            // date is due on its issue date, and the amount is in the base
            // currency.
            $value = ($key === 'invoices_overdue')
                ? (int) db_value(pg_erp_overdue_badge_sql($today))
                : (int) db_value(pg_erp_overdue_amount_sql($today));
            break;
    }

    return array('ok' => true, 'value' => $value, 'text' => ws_scheduled_metric_show($key, $value), 'error' => '');
}

/**
 * A count as a summary writes it.
 *
 * @param string $key
 * @param int    $value
 * @return string
 */
function ws_scheduled_metric_show($key, $value)
{
    $metric = ws_scheduled_metrics()[$key] ?? null;

    if ($metric && ($metric['kind'] === 'money')) {
        return ws_money_out((int) $value);
    }

    // Minutes, the way the planning screens say them ("9 h 30 min").
    if ($metric && ($metric['kind'] === 'minutes')) {
        return ws_minutes_label((int) $value);
    }

    return function_exists('pg_format_number') ? (string) pg_format_number((int) $value, 0) : number_format((int) $value);
}

/**
 * A count's name, with its scope.
 *
 * @param string $key
 * @param int    $param
 * @param array|null $viewer who reads it, null for a text many read
 * @param int        $home   the channel it is written in, whose readers read its name
 * @return string
 */
function ws_scheduled_metric_label($key, $param = 0, $viewer = null, $home = 0)
{
    $metric = ws_scheduled_metrics()[$key] ?? null;

    if ($metric === null) {
        return (string) $key;
    }

    if (($metric['scope'] === 'channel') && ((int) $param > 0)) {
        $channel = ws_channel((int) $param);

        return $metric['label'] . ($channel ? ' (' . (((int) $param === (int) $home) ? '#' . $channel['name'] : ws_scheduled_channel_said($viewer, $channel)) . ')' : '');
    }

    if ($metric['scope'] === 'threshold') {
        return $metric['label'] . ' (≤ ' . (int) $param . ')';
    }

    return $metric['label'];
}

// ─── Placeholders ───────────────────────────────────────────────────────

/**
 * The words a text of an action can hold in double braces, filled in when
 * it runs.
 *
 * @return array placeholder => what it becomes
 */
function ws_scheduled_placeholders()
{
    return array(
        '{{date}}'          => lang('today\'s date'),
        '{{time}}'          => lang('the time it runs'),
        '{{weekday}}'       => lang('the day of the week'),
        '{{name}}'          => lang('the name of the scheduled action'),
        '{{run}}'           => lang('which run this is'),
        '{{result}}'        => lang('what the action did, in a follow-up'),
        '{{status}}'        => lang('how the action went, in a follow-up'),
        '{{source}}'        => lang('the action that started this one'),
        '{{source_result}}' => lang('what the action that started this one did'),
        '{{newcomer}}'      => lang('the person who joined the channel, tagged'),
        '{{newcomer_name}}' => lang('the name of the person who joined'),
        '{{channel}}'       => lang('the channel they joined'),
        '{{event}}'         => lang('what happened, for an action started by an event'),
        '{{record}}'        => lang('the record it happened to, tagged'),
        '{{record_title}}'  => lang('the name of the record'),
        '{{record_link}}'   => lang('the address of the record in the panel'),
        '{{record_status}}' => lang('the status of the order or the task, or how the approval request ended'),
        '{{customer}}'      => lang('the customer of the order, the contact or the form, or the guest who wrote'),
        '{{actor}}'         => lang('the person who completed or moved the task or settled the request, tagged'),
        '{{message}}'       => lang('what the guest wrote'),
        '{{amount}}'        => lang('the amount of the order'),
        '{{amount_due}}'    => lang('what the buyer still has to pay of the order, 0 once it is paid'),
        '{{form_fields}}'   => lang('the fields of the submitted form, a line each. Members who may not see forms read the values too.'),
        '{{count:tasks_overdue}}' => lang('a count, by its key'),
    );
}

/**
 * The longest text each filled field keeps: the action form cuts the text
 * as written to it, and the action cuts the filled text to it again where
 * it lands, since placeholders may put in far more than was written.
 *
 * @return array field => characters
 */
function ws_scheduled_text_limits()
{
    return array(
        'email_subject'  => 250,
        'email_body'     => 20000,
        'digest_subject' => 250,
        'digest_intro'   => 2000,
        'webhook_text'   => 4000,
        'summary_title'  => 160,
    );
}

/**
 * Cuts a filled text to a field's length, by character (never mid-UTF-8).
 *
 * @param string $text
 * @param int    $limit characters
 * @return string
 */
function ws_scheduled_fill_cut($text, $limit)
{
    $text = (string) $text;

    return (mb_strlen($text) > $limit) ? mb_substr($text, 0, $limit) : $text;
}

/**
 * Fills the placeholders of a text in one pass over the text as written:
 * a value (a customer's name, a form field, a follow-up's result) is never
 * read again as a placeholder, a count included.
 *
 * @param string $text
 * @param array  $context viewer, row, result, status, source, source_result
 * @return string
 */
function ws_scheduled_fill($text, $context)
{
    $text = (string) $text;

    if (strpos($text, '{{') === false) {
        return $text;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
    $row = $context['row'] ?? array();
    $names = function_exists('ws_recurrence_weekday_names') ? ws_recurrence_weekday_names() : array();
    $values = array(
        '{{date}}'          => pg_short_time_text(time(), 'date'),
        '{{time}}'          => pg_short_time_text(time(), 'time'),
        '{{weekday}}'       => $names[(int) date('N')] ?? '',
        '{{name}}'          => (string) ($row['name'] ?? ''),
        '{{run}}'           => (string) ((int) ($row['run_count'] ?? 0) + 1),
        '{{result}}'        => (string) ($context['result'] ?? ''),
        '{{status}}'        => (string) ($context['status'] ?? ''),
        '{{source}}'        => (string) ($context['source'] ?? ''),
        '{{source_result}}' => (string) ($context['source_result'] ?? ''),
        '{{newcomer}}'      => ((int) ($context['newcomer'] ?? 0) > 0) ? '<@user:' . (int) $context['newcomer'] . '>' : '',
        '{{newcomer_name}}' => ((int) ($context['newcomer'] ?? 0) > 0) ? ws_person_name((int) $context['newcomer']) : '',
        '{{channel}}'       => ws_channel_filled($context['viewer'] ?? null, (int) ($context['join_channel_id'] ?? 0)),
    );

    // An action started by an event: the record and what is known of it,
    // read only when the text asks for one of them (watch.php). Run by hand
    // or by another action, there is no event and they are left empty.
    if (preg_match_all('/\{\{(event|record|record_title|record_link|record_status|customer|amount|form_fields|actor|message)\}\}/', $text, $asked)) {
        $values += (!empty($context['event']) && function_exists('ws_events_fill_values'))
            ? ws_events_fill_values(is_array($context['viewer'] ?? null) ? $context['viewer'] : array(), (string) $context['event'], (array) ($context['event_payload'] ?? array()))
            : array_fill_keys($asked[0], '');

        // The word standing for a name begins a sentence with a capital.
        if (!empty($context['event']) && in_array('record_title', $asked[1], true) && function_exists('ws_events_title_opening')) {
            $text = ws_events_title_opening($text, $values['{{record_title}}'], (string) $context['event'], (array) ($context['event_payload'] ?? array()));
        }
    }

    // A count by its key: {{count:orders_new}}, {{count:stock_low:5}}.
    if (preg_match_all('/\{\{count:([a-z_]+)(?::(\d+))?\}\}/', $text, $counts, PREG_SET_ORDER)) {
        $viewer = $context['viewer'] ?? null;

        foreach ($counts as $match) {
            if (isset($values[$match[0]])) {
                continue;
            }

            if (!is_array($viewer)) {
                $values[$match[0]] = '';
                continue;
            }

            $count = ws_scheduled_metric_value($viewer, $match[1], (int) ($match[2] ?? 0), $row);
            $values[$match[0]] = $count['ok'] ? $count['text'] : '?';
        }
    }

    // strtr() never looks again at what it put in.
    return strtr($text, $values);
}

/**
 * What the flow canvas and the flow templates take from scheduled actions:
 * the kinds of record with their fields, the kinds of change with their
 * actions, the counts, and the lists a box offers. Null for somebody who
 * may not schedule; the panel also reads it as the gate of the scheduled
 * actions screens.
 *
 * @param array $viewer
 * @param bool  $flows  asked by the flow canvas: a role-3 member building
 *                      their own flows has it too
 * @return array|null
 */
function ws_scheduled_js_config($viewer, $flows = false)
{
    // The flow canvas also asks it for a role-3 member building their own
    // flows (its conditions, times and events); the scheduled screens do not.
    if (!ws_can_schedule($viewer) && !($flows && function_exists('ws_flow_member') && ws_flow_member($viewer))) {
        return null;
    }

    $describe = function ($type, $fields) {
        $out = array();

        foreach ($fields as $name => $field) {
            $labels = array();

            if ($field[0] === 'enum') {
                foreach ((array) $field[1] as $value) {
                    $labels[$value] = ws_scheduled_value_label($type, $name, $value);
                }
            }

            // The site's decimal mark tells "1.250" from a thousand and more
            // in the box (ws_quick_edit_field_meta()).
            $decimal = ($field[0] === 'money') ? array('decimal' => pg_number_separators()['decimal']) : array();
            $thousandths = (($field[0] === 'money') && pg_currency_thousandths(pg_shop_currency_code()))
                ? array('thousandths' => array('decimal' => pg_number_separators()['decimal'], 'note' => pg_currency_thousandths_note()))
                : array();

            $out[$name] = $thousandths + $decimal + array(
                'kind'   => (string) $field[0],
                // A bare weight or size of an action or a flow is in the unit
                // the record keeps, so that one saved before keeps its meaning.
                'label'  => ws_change_measure_label($field, false),
                'values' => ($field[0] === 'enum') ? array_values((array) $field[1]) : array(),
                'labels' => $labels,
                'column' => ($field[3] !== ''),
            );
        }

        return $out;
    };

    $records = array();

    foreach (ws_scheduled_record_types() as $type => $info) {
        // A kind the person may not change is no use to look at either.
        if (($type !== 'task') && !ws_change_allowed($viewer, $type, 0)) {
            continue;
        }

        $records[$type] = array('label' => $info['label'], 'tag' => $info['tag'], 'fields' => $describe($type, $info['fields']));
    }

    $changes = array();

    foreach (ws_change_types() as $type => $info) {
        if (in_array($type, ws_scheduled_change_skipped(), true) || !ws_change_allowed($viewer, $type, 0)) {
            continue;
        }

        $changes[$type] = array(
            'label'   => $info['label'],
            'tag'     => $info['tag'],
            'actions' => array_values(array_intersect($info['actions'], array('update', 'delete'))),
            'fields'  => $describe($type, ws_scheduled_change_fields($info['fields'], $info['card'] ?? array())),
        );
    }

    $metrics = array();

    foreach (ws_scheduled_metrics() as $key => $metric) {
        if (($metric['right'] === '') || !empty($viewer[$metric['right']])) {
            $metrics[$key] = array('label' => $metric['label'], 'kind' => $metric['kind'], 'scope' => $metric['scope'], 'group' => $metric['group']);
        }
    }

    return array(
        'ready'     => true,
        'join'      => ws_scheduled_join_ready(),
        // What an event rule offers (watch.php): null where it cannot be had.
        'events'    => function_exists('ws_events_js_config') ? ws_events_js_config($viewer) : null,
        // Whether the task e-mail can offer Pinegrap AI's summary of what
        // was missed (briefing.php).
        'recap_ai'  => function_exists('ws_ai_ready') && ws_ai_ready(),
        'records'   => $records,
        'changes'   => $changes,
        'metrics'   => $metrics,
        'repeats'   => ws_scheduled_repeats(),
        'operators' => ws_scheduled_operators(),
        'counts'    => ws_scheduled_count_operators(),
        // The address a new web check starts from: the job runs it later, so
        // it is the site's own address, not the host this request named.
        'site'      => (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/') : '',
        'email'     => (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $viewer['id'] . "'"),
    );
}

// ─── Reading what was sent ──────────────────────────────────────────────

/**
 * The fields a flow or a scheduled action may look at and write: not those
 * only the kind's card sets, nor the picture of a post or a page
 * (change_picture.php): what happens to the old file and whether visitors
 * see the new one is read on the card. Nor the staff's note of an order: it
 * holds people's words, which a run would write over unread. Pure.
 *
 * @param array    $fields name => field
 * @param string[] $card   the kind's `card`
 * @return array the same without them
 */
function ws_scheduled_change_fields($fields, $card = array())
{
    return array_filter(array_diff_key((array) $fields, array('staff_note' => true), array_flip((array) $card)), function ($field) {
        return !in_array($field[0], array('record_files', 'page_picture'), true);
    });
}

/**
 * Checks and tidies a scheduled action as the form sends it.
 *
 * @param array $viewer
 * @param array $data name, rules, action, follow (or then_action), channel_id, note_id
 * @param array|null $existing the action being changed
 * @return array ok, error, field, row (columns to write)
 */
function ws_scheduled_input($viewer, $data, $existing = null)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'row' => null);
    };

    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($data['name'] ?? ''))), 0, 160);

    if ($name === '') {
        return $fail(lang('A scheduled action needs a name.'), 'name');
    }

    // The rules: one "when" - a time, or being started by another action -
    // and any number of conditions beside it.
    $rules = array();
    $when = null;

    foreach (array_slice(array_values((array) ($data['rules'] ?? array())), 0, 12) as $rule) {
        if (!is_array($rule)) {
            continue;
        }

        $checked = ws_scheduled_rule_input($viewer, $rule);

        if (!$checked['ok']) {
            return $fail($checked['error'], 'rules');
        }

        if (in_array($checked['rule']['type'], array('at', 'trigger', 'join', 'event'), true)) {
            if ($when !== null) {
                return $fail(lang('A scheduled action has one time; add the other rules as conditions.'), 'rules');
            }

            $when = $checked['rule'];
        }

        $rules[] = $checked['rule'];
    }

    if ($when === null) {
        return $fail(lang('Say when it should run.'), 'rules');
    }

    if ((($when['type'] === 'trigger') && !ws_scheduled_chains_ready()) || (($when['type'] === 'join') && !ws_scheduled_join_ready())
        || (($when['type'] === 'event') && (!ws_scheduled_join_ready() || !function_exists('ws_events_ready') || !ws_events_ready()))) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'), 'rules');
    }

    $next = 0;

    if ($when['type'] === 'at') {
        $next = ws_scheduled_next_run($when, time());

        // A time that has gone by is only accepted for an action that
        // repeats; a single run in the past would run at once, which nobody
        // meant.
        if ($next <= 0) {
            return $fail(lang('That time has already gone by.'), 'rules');
        }
    }

    $self_id = $existing ? (int) $existing['id'] : 0;
    $channel_id = (int) ($existing['channel_id'] ?? ($data['channel_id'] ?? 0));

    // "The channel they joined" is a channel only a join rule names.
    $joined = ($when['type'] === 'join');
    $action = ws_scheduled_action_input($viewer, $data['action'] ?? null, $channel_id, $self_id, $joined);

    if (!$action['ok']) {
        return $fail($action['error'], 'action');
    }

    if (ws_scheduled_completes_form($action['action'])) {
        return $fail(ws_change_form_scheduled_refusal(), 'action');
    }

    // What follows, by how the action went. The one "then" of 5.81 is a
    // follow-up done when it went well.
    $given = $data['follow'] ?? null;

    if (!is_array($given)) {
        $given = (is_array($data['then_action'] ?? null) && !in_array(($data['then_action']['type'] ?? ''), array('', 'none'), true))
            ? array(array('on' => 'done', 'do' => $data['then_action']))
            : array();
    }

    if ((count($given) > 1) && !ws_scheduled_chains_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'), 'follow');
    }

    if (count($given) > WS_SCHEDULED_MAX_FOLLOW) {
        return $fail(lang(array('string' => 'An action has at most {var:1} follow-ups.', 'vars' => WS_SCHEDULED_MAX_FOLLOW)), 'follow');
    }

    $follow = array();
    $outcomes = ws_scheduled_outcomes();

    foreach (array_values($given) as $item) {
        if (!is_array($item) || !is_array($item['do'] ?? null) || in_array(($item['do']['type'] ?? ''), array('', 'none'), true)) {
            continue;
        }

        $on = (string) ($item['on'] ?? 'done');

        if (!isset($outcomes[$on])) {
            $on = 'done';
        }

        $checked = ws_scheduled_action_input($viewer, $item['do'], $channel_id, $self_id, $joined);

        if (!$checked['ok']) {
            return $fail($checked['error'], 'follow');
        }

        if (ws_scheduled_completes_form($checked['action'])) {
            return $fail(ws_change_form_scheduled_refusal(), 'follow');
        }

        $follow[] = array('on' => $on, 'do' => $checked['action']);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'row' => array(
        'name'        => $name,
        'rules'       => $rules,
        'action'      => $action['action'],
        'follow'      => $follow,
        'next_run_at' => $next,
    ));
}

/**
 * A time as the form sends it.
 *
 * @param string $clock
 * @return bool
 */
function ws_scheduled_clock_ok($clock)
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $clock);
}

/**
 * A day as the form sends it (YYYY-MM-DD) that is on the calendar:
 * strtotime() alone takes 2027-02-29 and moves it to 1 March.
 *
 * @param string $date
 * @return bool
 */
function ws_scheduled_date_ok($date)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $part)) {
        return false;
    }

    return checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
}

/**
 * A count's number as a person types it, read the way the site writes
 * figures (pg_parse_amount(): in Turkish 1.500 is fifteen hundred, in English
 * one and a half). An int or a float is a number already read and keeps its
 * value. Null when it is no number: marks that group nothing (1.2.3) are
 * refused, never guessed. Pure but for the site's language.
 *
 * @param mixed $typed
 * @return float|null INF for a figure past a float (1e999)
 */
function ws_scheduled_typed_number($typed)
{
    if (is_int($typed) || is_float($typed)) {
        return (float) $typed;
    }

    if (!is_scalar($typed)) {
        return null;
    }

    $text = str_replace(array("\u{00A0}", "\u{202F}", ' '), '', trim((string) $typed));

    // Digits with at most one mark, or whole groups of three between one
    // kind of mark with the other kind before the decimals.
    if (preg_match('/^[+-]?(?:\d+(?:[.,]\d*)?|[.,]\d+|\d{1,3}([.,])\d{3}(?:\1\d{3})*(?:(?!\1)[.,]\d*)?)$/', $text)) {
        return pg_parse_amount($text);
    }

    // 1e3
    return is_numeric($text) ? (float) $text : null;
}

/**
 * The number a count is compared with, as a whole count (money in minor
 * units, rounded, never truncated), read by ws_scheduled_typed_number(). Null
 * when it is no number, or one past the largest whole number a float keeps
 * exactly (1e999, 1e30): an integer cast of such a figure gives a wrong
 * count, and a different one on PHP 7 and 8. Pure but for the site's
 * language.
 *
 * @param mixed $typed
 * @param bool  $money
 * @return int|null
 */
function ws_scheduled_count_number($typed, $money)
{
    $number = ws_scheduled_typed_number($typed);

    if ($number === null) {
        return null;
    }

    $number = round($number * ($money ? 100 : 1));
    $limit = (PHP_INT_SIZE >= 8) ? 9007199254740991 : PHP_INT_MAX;

    return (is_finite($number) && (abs($number) <= $limit)) ? (int) $number : null;
}

/**
 * Why the sum a count of money is compared with is refused: a third decimal in
 * a currency counted in thousandths. An int or a float is a number already
 * read, so its point is the decimal mark whatever the site writes. Plain text.
 *
 * @param string $label
 * @param mixed  $typed
 * @return string  '' when it can be kept
 */
function ws_scheduled_money_refusal($label, $typed)
{
    if (is_float($typed)) {
        $typed = str_replace('.', pg_number_separators()['decimal'], rtrim(rtrim(sprintf('%.8F', $typed), '0'), '.'));
    }

    return is_string($typed) ? pg_money_thousandth_refusal($label, $typed, pg_shop_currency_code()) : '';
}

/**
 * The delivery problem kinds a rule of shipment.problem and
 * shipment.problem_resolved may be narrowed to (pg_delivery_tower_kinds()).
 *
 * @return array kind => label
 */
function ws_events_problem_kinds()
{
    return array(
        'stuck'           => lang('Stuck in transit'),
        'not_handed_over' => lang('Not handed over'),
        'problem'         => lang('Delivery problem'),
        'returned'        => lang('Returned'),
    );
}

/**
 * One rule.
 *
 * @param array $viewer
 * @param array $rule
 * @return array ok, error, rule
 */
function ws_scheduled_rule_input($viewer, $rule)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'rule' => null);
    };

    $type = (string) ($rule['type'] ?? '');

    switch ($type) {

        case 'at':
            $date = (string) ($rule['date'] ?? '');
            $clock = (string) ($rule['time'] ?? '');
            $repeat = (string) ($rule['repeat'] ?? 'none');

            if (!ws_scheduled_date_ok($date)) {
                return $fail(lang('The date is not valid.'));
            }

            if (!ws_scheduled_clock_ok($clock)) {
                return $fail(lang('The time is not valid.'));
            }

            if (!isset(ws_scheduled_repeats()[$repeat])) {
                $repeat = 'none';
            }

            $out = array('type' => 'at', 'date' => $date, 'time' => $clock, 'repeat' => $repeat);

            if ($repeat === 'none') {
                return array('ok' => true, 'error' => '', 'rule' => $out);
            }

            // Every how many: minutes from WS_SCHEDULED_MIN_MINUTES, the
            // others from one.
            $every = max(1, (int) ($rule['every'] ?? 1));

            if ($repeat === 'minutes') {
                $every = max(WS_SCHEDULED_MIN_MINUTES, min(720, $every));
            } elseif ($repeat === 'hourly') {
                $every = min(24, $every);
            } elseif ($repeat === 'weekly') {
                $every = min(52, $every);
            } elseif ($repeat !== 'workdays') {
                $every = min(365, $every);
            } else {
                $every = 1;
            }

            $out['every'] = $every;

            // A weekly rule on some days of the week (1 Monday - 7 Sunday).
            if ($repeat === 'weekly') {
                $days = array_values(array_unique(array_filter(array_map('intval', (array) ($rule['days'] ?? array())), function ($day) {
                    return ($day >= 1) && ($day <= 7);
                })));
                sort($days);

                if (!empty($days)) {
                    $out['days'] = $days;
                }
            }

            $until = (string) ($rule['until'] ?? '');

            if ($until !== '') {
                if (!ws_scheduled_date_ok($until)) {
                    return $fail(lang('The last day is not valid.'));
                }

                if ($until < $date) {
                    return $fail(lang('The last day comes before the first.'));
                }

                $out['until'] = $until;
            }

            return array('ok' => true, 'error' => '', 'rule' => $out);

        // No time of its own: another action starts it, or somebody by hand.
        case 'trigger':
            return array('ok' => true, 'error' => '', 'rule' => array('type' => 'trigger'));

        // No time of its own either: somebody joining a channel starts it -
        // one channel, or (0) any public channel.
        case 'join':
            $join_channel = max(0, (int) ($rule['channel_id'] ?? 0));

            if ($join_channel > 0) {
                $channel = ws_channel($join_channel);

                if (!$channel || !ws_can_read_channel($viewer, $channel) || !ws_scheduled_greets($channel)) {
                    return $fail(lang('Choose a channel people join.'));
                }
            }

            return array('ok' => true, 'error' => '', 'rule' => array('type' => 'join', 'channel_id' => $join_channel));

        // No time either: something happening on the site starts it - an
        // event the creator may see the records of, narrowed to one form or
        // to one status an order moves to.
        case 'event':
            $event = (string) ($rule['event'] ?? '');
            $info = function_exists('ws_events_catalog') ? (ws_events_catalog()[$event] ?? null) : null;

            if (($info === null) || empty($viewer[$info['right']])) {
                return $fail(lang('Choose what happens.'));
            }

            $out = array('type' => 'event', 'event' => $event);

            if (ws_flow_event_takes_untracked($event) && !empty($rule['untracked'])) {
                $out['untracked'] = true;
            }

            if (ws_flow_event_takes_days($event)) {
                $out['days_before'] = pg_event_days_before($rule['days_before'] ?? null);
            }

            if ($info['filter'] === 'page') {
                $page_id = max(0, (int) ($rule['page_id'] ?? 0));

                if (($page_id > 0) && !db_value("SELECT page_id FROM custom_form_pages WHERE page_id = '" . $page_id . "'")) {
                    return $fail(lang('That form could not be found.'));
                }

                $out['page_id'] = $page_id;
            }

            // The contact group a contact joins, its id kept as the status;
            // empty for any.
            if ($info['filter'] === 'group') {
                $group = (string) ($rule['status'] ?? '');

                if (($group !== '') && (!ctype_digit($group) || !db_value("SELECT id FROM contact_groups WHERE id = '" . (int) $group . "'"))) {
                    return $fail(lang('That contact group could not be found.'));
                }

                $out['status'] = ($group === '') ? '' : (string) (int) $group;
            }

            // The status an order or a task moves to, how an approval
            // request ended, or how a conversation's message came; empty
            // for any.
            $filter_values = array(
                'status'      => ws_events_order_statuses(),
                'task_status' => ws_task_statuses(),
                'outcome'     => function_exists('ws_events_approval_outcomes') ? ws_events_approval_outcomes() : array(),
                'transport'   => function_exists('ws_mail_transport_labels') ? ws_mail_transport_labels() : array(),
                'problem_kind' => ws_events_problem_kinds(),
                'rhythm_stage' => function_exists('ws_events_rhythm_stages') ? ws_events_rhythm_stages() : array(),
            );

            if (isset($filter_values[$info['filter']])) {
                $status = (string) ($rule['status'] ?? '');

                if (($status !== '') && !isset($filter_values[$info['filter']][$status])) {
                    return $fail(lang('Choose one of the values the field takes.'));
                }

                $out['status'] = $status;
            }

            // A workspace event in one channel the creator reads, or (0) in
            // any; each event is checked against their rights again as it
            // comes (watch.php).
            if (!empty($info['channel'])) {
                $event_channel = max(0, (int) ($rule['channel_id'] ?? 0));

                if ($event_channel > 0) {
                    $channel = ws_channel($event_channel);

                    if (!$channel || ((string) $channel['kind'] === 'thread') || !ws_can_read_channel($viewer, $channel)) {
                        return $fail(lang('That channel could not be found.'));
                    }
                }

                $out['channel_id'] = $event_channel;
            }

            // The column a task comes to, by its id: one of the board's own
            // columns of the channel chosen above; empty for any.
            if ($info['filter'] === 'stage') {
                $stage = (string) ($rule['status'] ?? '');

                if ($stage !== '') {
                    $stages = ((int) ($out['channel_id'] ?? 0) > 0) ? ws_channel_stages((int) $out['channel_id']) : array();

                    if (!ctype_digit($stage) || (ws_channel_stage_find($stages, (int) $stage) === null)) {
                        return $fail(lang('That column is not on the board of the channel chosen.'));
                    }
                }

                $out['status'] = ($stage === '') ? '' : (string) (int) $stage;
            }

            return array('ok' => true, 'error' => '', 'rule' => $out + ws_scheduled_event_switch($rule));

        case 'workday':
            return array('ok' => true, 'error' => '', 'rule' => array('type' => 'workday'));

        case 'weekdays':
            $days = array_values(array_unique(array_filter(array_map('intval', (array) ($rule['days'] ?? array())), function ($day) {
                return ($day >= 1) && ($day <= 7);
            })));
            sort($days);

            if (empty($days)) {
                return $fail(lang('Choose at least one day of the week.'));
            }

            return array('ok' => true, 'error' => '', 'rule' => array('type' => 'weekdays', 'days' => $days));

        case 'hours':
            $from = (string) ($rule['from'] ?? '');
            $to = (string) ($rule['to'] ?? '');

            if (!ws_scheduled_clock_ok($from) || !ws_scheduled_clock_ok($to) || ($from === $to)) {
                return $fail(lang('Give the hours as a start and an end, like 09:00 and 18:00.'));
            }

            return array('ok' => true, 'error' => '', 'rule' => array('type' => 'hours', 'from' => $from, 'to' => $to));

        case 'metric':
            $key = (string) ($rule['metric'] ?? '');
            $metric = ws_scheduled_metrics()[$key] ?? null;

            if (($metric === null) || (($metric['right'] !== '') && empty($viewer[$metric['right']]))) {
                return $fail(lang('Choose a count.'));
            }

            $operator = (string) ($rule['op'] ?? 'gt');

            if (!in_array($operator, ws_scheduled_count_operators(), true)) {
                return $fail(lang('Choose how the value is compared.'));
            }

            $typed = ws_scheduled_typed_number($rule['value'] ?? '');

            if ($typed === null) {
                return $fail(lang('Give the number the count is compared with.'));
            }

            // Money is compared in minor units, like it is kept.
            $value = ws_scheduled_count_number($typed, $metric['kind'] === 'money');

            if ($value === null) {
                return $fail(lang('The number the count is compared with is too large.'));
            }

            $fraction = ($metric['kind'] === 'money') ? ws_scheduled_money_refusal($metric['label'], $rule['value'] ?? '') : '';

            if ($fraction !== '') {
                return $fail($fraction);
            }

            $param = max(0, (int) ($rule['param'] ?? 0));

            if (($metric['scope'] === 'channel') && ($param > 0)) {
                $channel = ws_channel($param);

                if (!$channel || !ws_can_read_channel($viewer, $channel)) {
                    return $fail(lang('That channel could not be found.'));
                }
            }

            return array('ok' => true, 'error' => '', 'rule' => array('type' => 'metric', 'metric' => $key, 'param' => $param, 'op' => $operator, 'value' => $value));

        case 'record':
            $types = ws_scheduled_record_types();
            $record_type = (string) ($rule['record'] ?? '');
            $id = (int) ($rule['id'] ?? 0);
            $field_name = (string) ($rule['field'] ?? '');
            $operator = (string) ($rule['op'] ?? 'eq');

            if (!isset($types[$record_type])) {
                return $fail(lang('Choose what kind of record the condition looks at.'));
            }

            if (($record_type !== 'task') && !ws_change_allowed($viewer, $record_type, $id)) {
                return $fail(lang('You may not see records of this kind.'));
            }

            $record = ($id > 0) ? ws_scheduled_record($record_type, $id) : null;

            if ($record === null) {
                return $fail(lang('Choose the record the condition looks at.'));
            }

            // A task the creator may not see is refused as one that is not
            // there: the words of the condition name the task by its title,
            // and a refusal of its own would tell that it exists.
            if (($record_type === 'task') && !ws_can_see_task($viewer, $record)) {
                return $fail(lang('Choose the record the condition looks at.'));
            }

            $field = $types[$record_type]['fields'][$field_name] ?? null;

            if (($field === null) || ($field[3] === '')) {
                return $fail(lang('Choose the field the condition looks at.'));
            }

            if (!isset(ws_scheduled_operators()[$operator])) {
                return $fail(lang('Choose how the value is compared.'));
            }

            // "Falls within the next days" and "has gone by" are for dates.
            if (in_array($operator, array('within', 'overdue'), true) && !in_array($field[0], array('date', 'datetime'), true)) {
                return $fail(lang('That comparison is for a date.'));
            }

            $value = mb_substr(trim((string) ($rule['value'] ?? '')), 0, 500);

            if ($operator === 'within') {
                $value = (string) max(0, min(3650, (int) $value));
            }

            if (($field[0] === 'enum') && in_array($operator, array('eq', 'neq'), true) && !in_array($value, (array) $field[1], true)) {
                return $fail(lang('Choose one of the values the field takes.'));
            }

            return array('ok' => true, 'error' => '', 'rule' => array(
                'type'   => 'record',
                'record' => $record_type,
                'id'     => $id,
                'field'  => $field_name,
                'op'     => $operator,
                'value'  => $value,
            ));
    }

    return $fail(lang('That kind of rule is not known.'));
}

/**
 * What an event rule of a flow an e-mail campaign profile became keeps of
 * the switch: the profile and the second it was turned off, read by
 * ws_events_start() around that second; nothing for any other rule. Pure.
 *
 * @param array $rule
 * @return array profile_id, switched_at; or empty
 */
function ws_scheduled_event_switch($rule)
{
    if (((int) ($rule['profile_id'] ?? 0) <= 0) || ((int) ($rule['switched_at'] ?? 0) <= 0)) {
        return array();
    }

    return array('profile_id' => (int) $rule['profile_id'], 'switched_at' => (int) $rule['switched_at']);
}

/**
 * Whether one address may be written to: an ASCII address as
 * validate_email_address() takes it, or one whose domain holds non-ASCII
 * letters (ali@örnek.com.tr) where a mail rule would take that domain
 * (ws_mail_rule_host_ok()) and its local part is one validate_email_address()
 * takes. The mailer sends such a domain in its punycode form. Pure.
 *
 * @param string $address lower case, trimmed
 * @return bool
 */
function ws_scheduled_address_ok($address)
{
    $address = (string) $address;

    if (!function_exists('validate_email_address')) {
        return false;
    }

    if (validate_email_address($address)) {
        return true;
    }

    $at = strrpos($address, '@');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_rules.php');

    if (($at === false) || !mb_check_encoding($address, 'UTF-8')) {
        return false;
    }

    $domain = substr($address, $at + 1);

    return preg_match('/[^\x00-\x7F]/', $domain) && validate_email_address(substr($address, 0, $at) . '@example.com') && ws_mail_rule_host_ok($domain);
}

/**
 * E-mail addresses as the form sends them: a list or a line.
 *
 * @param mixed $given
 * @param bool  $required
 * @return array ok, error, to
 */
function ws_scheduled_addresses($given, $required = true)
{
    $to = array();
    $list = is_array($given) ? $given : preg_split('/[\s,;]+/', (string) $given, -1, PREG_SPLIT_NO_EMPTY);

    foreach ($list as $address) {
        $address = mb_strtolower(pg_email_one_spelling(trim((string) $address)));

        if ($address === '') {
            continue;
        }

        if (!ws_scheduled_address_ok($address)) {
            return array('ok' => false, 'error' => lang(array('string' => '{var:1} is not an e-mail address.', 'vars' => $address)), 'to' => array());
        }

        if (!in_array($address, $to, true)) {
            $to[] = $address;
        }
    }

    if ($required && empty($to)) {
        return array('ok' => false, 'error' => lang('Write the address to send it to.'), 'to' => array());
    }

    if (count($to) > WS_SCHEDULED_MAX_RECIPIENTS) {
        return array('ok' => false, 'error' => lang(array('string' => 'An e-mail action writes to at most {var:1} addresses.', 'vars' => WS_SCHEDULED_MAX_RECIPIENTS)), 'to' => array());
    }

    return array('ok' => true, 'error' => '', 'to' => $to);
}

/**
 * The people an action names: members of the team only.
 *
 * @param mixed $given
 * @param bool  $all   every one of them, not the first 50
 * @return int[]
 */
function ws_scheduled_people($given, $all = false)
{
    $team = array_flip(ws_team_ids());
    $out = array();

    foreach ((array) $given as $user_id) {
        $user_id = (int) $user_id;

        if (($user_id > 0) && isset($team[$user_id]) && !in_array($user_id, $out, true)) {
            $out[] = $user_id;
        }
    }

    return $all ? $out : array_slice($out, 0, 50);
}

/**
 * An address the server is to call: https, outside this network.
 *
 * @param string $url
 * @return array ok, error, url
 */
function ws_scheduled_url_input($url)
{
    $url = trim((string) $url);

    if (($url === '') || (mb_strlen($url) > 2000) || !preg_match('#^https://#i', $url)) {
        return array('ok' => false, 'error' => lang('Give an address that starts with https://'), 'url' => '');
    }

    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $check = api_http_check_url($url);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => lang($check['error']), 'url' => '');
    }

    return array('ok' => true, 'error' => '', 'url' => $url);
}

/**
 * One action: what is done when the rules hold, or after.
 *
 * @param array $viewer
 * @param mixed $action
 * @param int   $channel_id the channel the scheduled action was written in
 * @param int   $self_id    the action being changed, 0 for a new one
 * @param bool  $joined     started by somebody joining a channel: "the channel
 *                          they joined" (channel_id -1) may be written in
 * @param bool  $id_later   a flow's change box: a record named by one value
 *                          of its run is checked as the box runs
 * @return array ok, error, action
 */
function ws_scheduled_action_input($viewer, $action, $channel_id = 0, $self_id = 0, $joined = false, $id_later = false)
{
    $limits = ws_scheduled_text_limits();
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'action' => null);
    };

    if (!is_array($action)) {
        return $fail(lang('Choose what should be done.'));
    }

    $type = (string) ($action['type'] ?? '');

    // What the kinds added in 5.85 need.
    if (in_array($type, array('notify', 'task', 'webhook', 'web_check', 'report', 'trigger', 'task_digest'), true) && !ws_scheduled_chains_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    switch ($type) {

        case 'post':
            $into_joined = $joined && ((int) ($action['channel_id'] ?? 0) === -1);
            $channel = $into_joined ? null : ws_channel((int) ($action['channel_id'] ?? 0));

            if (!$into_joined && (!$channel || !ws_can_post_channel($viewer, $channel))) {
                return $fail(lang('Choose a channel you can write in.'));
            }

            $body = ws_tokens_normalise(trim((string) ($action['body'] ?? '')));

            if ($body === '') {
                return $fail(lang('Write the message to post.'));
            }

            if (mb_strlen($body) > WS_MESSAGE_MAX) {
                return $fail(lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => WS_MESSAGE_MAX)));
            }

            return array('ok' => true, 'error' => '', 'action' => array('type' => 'post', 'channel_id' => $into_joined ? -1 : (int) $channel['id'], 'body' => $body));

        case 'email':
            $addresses = ws_scheduled_addresses($action['to'] ?? '');

            if (!$addresses['ok']) {
                return $fail($addresses['error']);
            }

            $to = $addresses['to'];
            $subject = mb_substr(trim(preg_replace('/[\r\n]+/', ' ', (string) ($action['subject'] ?? ''))), 0, $limits['email_subject']);
            $page_id = (int) ($action['page_id'] ?? 0);

            // A page: sent as the e-mail campaigns send one.
            if ($page_id > 0) {
                if (!db_value("SELECT page_id FROM page WHERE page_id = '" . $page_id . "'")) {
                    return $fail(lang('That page could not be found.'));
                }

                return array('ok' => true, 'error' => '', 'action' => array('type' => 'email', 'to' => $to, 'subject' => $subject, 'page_id' => $page_id, 'body' => ''));
            }

            $body = trim(str_replace("\r\n", "\n", (string) ($action['body'] ?? '')));

            if ($subject === '') {
                return $fail(lang('Write the subject of the e-mail.'));
            }

            if ($body === '') {
                return $fail(lang('Write the e-mail, or choose a page to send.'));
            }

            return array('ok' => true, 'error' => '', 'action' => array('type' => 'email', 'to' => $to, 'subject' => $subject, 'page_id' => 0, 'body' => mb_substr($body, 0, $limits['email_body'])));

        // A line in the inbox of some people, with their bell and their phone.
        case 'notify':
            $people = ws_scheduled_people($action['user_ids'] ?? array());
            $text = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($action['text'] ?? ''))), 0, 500);

            if (empty($people)) {
                return $fail(lang('Choose who is to be told.'));
            }

            if ($text === '') {
                return $fail(lang('Write what they are to be told.'));
            }

            return array('ok' => true, 'error' => '', 'action' => array('type' => 'notify', 'user_ids' => $people, 'text' => $text));

        // A task, opened with the creator's rights.
        case 'task':
            $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($action['title'] ?? ''))), 0, 200);

            if ($title === '') {
                return $fail(lang('A task needs a title.'));
            }

            $priority = (string) ($action['priority'] ?? 'normal');

            if (!isset(ws_task_priorities()[$priority])) {
                $priority = 'normal';
            }

            $task_channel = (int) ($action['channel_id'] ?? 0);

            if ($task_channel > 0) {
                $channel = ws_channel($task_channel);

                if (!$channel || !ws_can_post_channel($viewer, $channel)) {
                    return $fail(lang('Choose a channel you can write in.'));
                }
            }

            $assignees = ws_scheduled_people($action['assignees'] ?? array());

            if (!ws_can_assign_to($viewer, $assignees)) {
                return $fail(lang('You may only give tasks to yourself or to the people in the departments you lead.'));
            }

            $due = trim((string) ($action['due_in'] ?? ''));

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'        => 'task',
                'title'       => $title,
                'description' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($action['description'] ?? ''))), 0, 8000),
                'priority'    => $priority,
                'assignees'   => $assignees,
                'channel_id'  => $task_channel,
                'due_in'      => ($due === '') ? '' : max(0, min(3650, (int) $due)),
                // A column of the channel's board (a flow's box); a column
                // gone since opens the task in the first "To do" one.
                'stage_id'    => ($task_channel > 0) ? max(0, (int) ($action['stage_id'] ?? 0)) : 0,
            ));

        // Each person their tasks by e-mail (a weekly list, say): their own
        // open tasks, or the open tasks of one channel. With missed, each
        // e-mail also says what the person has not read yet; with ai,
        // Pinegrap AI puts that into a few sentences (briefing.php).
        case 'task_digest':
            $mode = ((string) ($action['mode'] ?? 'mine') === 'channel') ? 'channel' : 'mine';
            $digest_channel = max(0, (int) ($action['channel_id'] ?? 0));

            if ($digest_channel > 0) {
                $channel = ws_channel($digest_channel);

                if (!$channel || !ws_can_read_channel($viewer, $channel) || in_array((string) $channel['kind'], array('guest', 'thread'), true)) {
                    return $fail(lang('That channel could not be found.'));
                }
            } elseif ($mode === 'channel') {
                return $fail(lang('Choose the channel whose tasks are sent.'));
            }

            $only = (string) ($action['only'] ?? 'open');

            if (!isset(ws_scheduled_digest_filters()[$only])) {
                $only = 'open';
            }

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'       => 'task_digest',
                'mode'       => $mode,
                'channel_id' => $digest_channel,
                'user_ids'   => ws_scheduled_people($action['user_ids'] ?? array()),
                'only'       => $only,
                'subject'    => mb_substr(trim(preg_replace('/[\r\n]+/', ' ', (string) ($action['subject'] ?? ''))), 0, $limits['digest_subject']),
                'intro'      => mb_substr(trim(str_replace("\r\n", "\n", (string) ($action['intro'] ?? ''))), 0, $limits['digest_intro']),
                'missed'     => empty($action['missed']) ? 0 : 1,
                'ai'         => (empty($action['missed']) || empty($action['ai'])) ? 0 : 1,
            ));

        // A call to another system: Slack, Teams, n8n, Zapier, Make.
        case 'webhook':
            $url = ws_scheduled_url_input($action['url'] ?? '');

            if (!$url['ok']) {
                return $fail($url['error']);
            }

            $format = (string) ($action['format'] ?? 'generic');

            if (!isset(ws_scheduled_webhook_formats()[$format])) {
                $format = 'generic';
            }

            $text = mb_substr(trim(str_replace("\r\n", "\n", (string) ($action['text'] ?? ''))), 0, $limits['webhook_text']);

            if (($format !== 'generic') && ($text === '')) {
                return $fail(lang('Write the message to send.'));
            }

            return array('ok' => true, 'error' => '', 'action' => array('type' => 'webhook', 'url' => $url['url'], 'format' => $format, 'text' => $text));

        // Does a web address answer, and how long has its certificate left?
        case 'web_check':
            $url = ws_scheduled_url_input($action['url'] ?? '');

            if (!$url['ok']) {
                return $fail($url['error']);
            }

            $mode = ((string) ($action['mode'] ?? 'status') === 'ssl') ? 'ssl' : 'status';

            if ($mode === 'ssl') {
                return array('ok' => true, 'error' => '', 'action' => array('type' => 'web_check', 'url' => $url['url'], 'mode' => 'ssl', 'days' => max(1, min(365, (int) ($action['days'] ?? 14)))));
            }

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'     => 'web_check',
                'url'      => $url['url'],
                'mode'     => 'status',
                'redirect' => !empty($action['redirect']),
                'contains' => mb_substr(trim((string) ($action['contains'] ?? '')), 0, 200),
                'max_ms'   => max(0, min(60000, (int) ($action['max_ms'] ?? 0))),
            ));

        // The counts, written in a channel and / or e-mailed.
        case 'report':
            $metrics = ws_scheduled_metrics();
            $list = array();

            foreach ((array) ($action['metrics'] ?? array()) as $item) {
                $key = is_array($item) ? (string) ($item['key'] ?? '') : (string) $item;
                $param = is_array($item) ? max(0, (int) ($item['param'] ?? 0)) : 0;

                if (isset($metrics[$key]) && (($metrics[$key]['right'] === '') || !empty($viewer[$metrics[$key]['right']]))) {
                    // A channel's count, as a count condition checks it.
                    if (($metrics[$key]['scope'] === 'channel') && ($param > 0)) {
                        $channel = ws_channel($param);

                        if (!$channel || !ws_can_read_channel($viewer, $channel)) {
                            return $fail(lang('That channel could not be found.'));
                        }
                    }

                    $list[] = array('key' => $key, 'param' => $param);
                }
            }

            if (empty($list)) {
                return $fail(lang('Choose the counts the summary lists.'));
            }

            $report_channel = (int) ($action['channel_id'] ?? 0);

            if ($report_channel > 0) {
                $channel = ws_channel($report_channel);

                if (!$channel || !ws_can_post_channel($viewer, $channel)) {
                    return $fail(lang('Choose a channel you can write in.'));
                }
            }

            $addresses = ws_scheduled_addresses($action['to'] ?? '', false);

            if (!$addresses['ok']) {
                return $fail($addresses['error']);
            }

            if (($report_channel <= 0) && empty($addresses['to'])) {
                return $fail(lang('Say where the summary goes: a channel, e-mail addresses or both.'));
            }

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'       => 'report',
                'title'      => mb_substr(trim((string) ($action['title'] ?? '')), 0, $limits['summary_title']),
                'metrics'    => array_slice($list, 0, 20),
                'channel_id' => $report_channel,
                'to'         => $addresses['to'],
            ));

        // Another scheduled action, now or a while later.
        case 'trigger':
            $target_id = (int) ($action['target_id'] ?? 0);
            $target = ws_scheduled_action($target_id);

            if (!$target || in_array($target['status'], array('cancelled', 'done'), true)) {
                return $fail(ws_flow_list_refusal($viewer, 'targets', $target_id) ?: lang('Choose a scheduled action that is set to run.'));
            }

            $delay = max(0, min(10080, (int) ($action['delay'] ?? 0)));

            // Starting itself again is a retry: it has to wait at least a
            // minute, and the depth of the chain still stops it.
            if (($self_id > 0) && ($target_id === (int) $self_id) && ($delay < 1)) {
                return $fail(lang('An action that starts itself again has to wait at least a minute.'));
            }

            return array('ok' => true, 'error' => '', 'action' => array('type' => 'trigger', 'target_id' => $target_id, 'delay' => $delay));

        // An approval request in a channel (approvals.php): its title, its
        // text, the people asked and the rule. The people are checked
        // against the channel now and again when it runs.
        case 'approval':
            $channel = ws_channel((int) ($action['channel_id'] ?? 0));

            if (!$channel || !function_exists('ws_approval_input')) {
                return $fail(lang('Choose a channel you can write in.'));
            }

            $checked = ws_approval_input($viewer, $channel, array(
                'title'     => (string) ($action['title'] ?? ''),
                'text'      => (string) ($action['text'] ?? ''),
                'approvers' => (array) ($action['approvers'] ?? array()),
                'rule'      => (string) ($action['rule'] ?? 'any'),
            ));

            if (!$checked['ok']) {
                return $fail($checked['error']);
            }

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'       => 'approval',
                'channel_id' => (int) $channel['id'],
                'title'      => $checked['title'],
                'text'       => mb_substr($checked['text'], 0, WS_MESSAGE_MAX),
                'approvers'  => $checked['approvers'],
                'rule'       => $checked['rule'],
            ));

        // A check-in in a channel (status.php): the question, asked of the
        // channel's people each time it runs.
        case 'checkin':
            $channel = ws_channel((int) ($action['channel_id'] ?? 0));

            if (!$channel || !function_exists('ws_status_ready') || !ws_status_ready() || ws_channel_is_thread($channel) || !ws_can_post_channel($viewer, $channel)) {
                return $fail(lang('Choose a channel you can write in.'));
            }

            $question = ws_checkin_question((string) ($action['question'] ?? ''));

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'       => 'checkin',
                'channel_id' => (int) $channel['id'],
                'question'   => ($question !== '') ? $question : ws_checkin_default_question(),
            ));

        case 'change':
            $types = ws_change_types();
            $record_type = (string) ($action['record'] ?? '');
            $verb = (string) ($action['action'] ?? 'update');
            // A flow's change box may name its record by a value of its run,
            // read as the box runs; the record is checked then.
            $later = $id_later && function_exists('ws_step_row_names_row') && is_string($action['id'] ?? null) && ws_step_row_names_row($action['id']);
            $id = $later ? 0 : (int) ($action['id'] ?? 0);

            if (!isset($types[$record_type]) || in_array($record_type, ws_scheduled_change_skipped(), true)) {
                return $fail(lang('Choose what kind of record to change.'));
            }

            if (!in_array($verb, array_intersect($types[$record_type]['actions'], array('update', 'delete')), true)) {
                return $fail(lang(array('string' => 'A {var:1} takes the actions {var:2}.', 'vars' => array($record_type, implode(', ', $types[$record_type]['actions'])))));
            }

            $allowed = ws_change_allowed($viewer, $record_type, $id);
            $gone = ws_scheduled_change_gone($viewer, $record_type, $id, $allowed);

            if (!$allowed && !$gone) {
                return $fail(lang('You may not change a record of this kind.'));
            }

            if (!$later && ($id <= 0)) {
                return $fail(lang('Choose the record to change.'));
            }

            if ($gone) {
                return $fail(lang(array('string' => 'The record to change is not there: {var:1} #{var:2}. It may have been deleted.', 'vars' => array($types[$record_type]['label'], $id))));
            }

            $fields = array();

            if ($verb === 'update') {
                $allowed = ws_change_fields_off_card($types[$record_type], 'update');

                // Who goes on seeing a submitted form is a person's answer,
                // given with the address they change.
                unset($allowed['remove_sender']);
                $allowed = ws_scheduled_change_fields($allowed);

                foreach ((array) ($action['fields'] ?? array()) as $name => $value) {
                    $name = (string) $name;

                    if (!isset($allowed[$name])) {
                        return $fail(lang(array('string' => '{var:1} cannot be changed. The fields are: {var:2}.', 'vars' => array($name, implode(', ', array_keys($allowed))))));
                    }

                    if (ws_change_value($allowed[$name], $value) === null) {
                        return $fail(ws_change_value_refusal($allowed[$name], $value, $allowed[$name][2]));
                    }

                    $fields[$name] = $value;
                }

                if (empty($fields)) {
                    return $fail(lang('Choose at least one field and its new value.'));
                }
            }

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'   => 'change',
                'record' => $record_type,
                'action' => $verb,
                'id'     => $later ? (string) $action['id'] : $id,
                'fields' => $fields,
            ));

        // A submitted form's customer brought into a channel
        // (ws_scheduled_lead()): the creator chooses contacts and may open
        // channels with a template.
        case 'lead':
            if (!function_exists('ws_template') || !ws_templates_ready()) {
                return $fail(lang('The workspace is not installed yet: the database has to be updated first.'));
            }

            if (!isset(ws_ref_types($viewer)['contact'])) {
                return $fail(lang('Only somebody who may choose contacts can bring customers into channels.'));
            }

            return array('ok' => true, 'error' => '', 'action' => array(
                'type'     => 'lead',
                'private'  => !empty($action['private']),
                'user_ids' => ws_scheduled_people($action['user_ids'] ?? array()),
            ));
    }

    return $fail(lang('Choose what should be done.'));
}

/**
 * A record a rule looks at: a kind of change's own reader, or a task.
 *
 * @param string $type
 * @param int    $id
 * @return array|null
 */
function ws_scheduled_record($type, $id)
{
    if ($type === 'task') {
        return ws_task((int) $id);
    }

    return ws_change_record($type, (int) $id);
}

// ─── When ───────────────────────────────────────────────────────────────

/**
 * The next moment a time rule falls on after a given one, 0 for none. The
 * clock of the day stays the same for the rules that count in days; a
 * monthly rule on the 31st falls on the last day of a shorter month, a
 * yearly one on 29 February on the 28th; a rule for working days steps over
 * weekends and the company's days off (includes/workspace/workdays.php); a
 * weekly rule with days runs on each of them, every so many weeks counted
 * from the week of its first day. Nothing falls after the rule's last day.
 *
 * @param array $rule  type at: date, time, repeat, every, days, until
 * @param int   $after
 * @return int
 */
function ws_scheduled_next_run($rule, $after)
{
    $first = strtotime($rule['date'] . ' ' . $rule['time'] . ':00');

    if ($first === false) {
        return 0;
    }

    $repeat = (string) ($rule['repeat'] ?? 'none');
    $until = ((string) ($rule['until'] ?? '') !== '') ? strtotime($rule['until'] . ' 23:59:59') : 0;
    $every = max(1, (int) ($rule['every'] ?? 1));
    $next = 0;

    $cap = function ($time) use ($until) {
        return (($time > 0) && (($until <= 0) || ($time <= $until))) ? $time : 0;
    };

    if ($repeat === 'none') {
        return ($first > $after) ? $first : 0;
    }

    // Steps of a fixed length: counted from the first time, so the minutes
    // stay where they were set.
    if (($repeat === 'minutes') || ($repeat === 'hourly')) {
        $step = ($repeat === 'minutes') ? max(WS_SCHEDULED_MIN_MINUTES, $every) * 60 : $every * 3600;

        if ($first > $after) {
            return $cap($first);
        }

        return $cap($first + ((int) floor(($after - $first) / $step) + 1) * $step);
    }

    $clock = $rule['time'] . ':00';
    $day = (int) date('j', $first);
    $month_day = date('m-d', $first);

    // A cursor near "after" rather than at the first day, keeping the rhythm
    // of the rule: whole steps of "every" from the first day.
    $start_day = strtotime(date('Y-m-d', $first) . ' 12:00:00');
    $after_day = strtotime(date('Y-m-d', max($after, $first)) . ' 12:00:00');
    $days_between = max(0, (int) round(($after_day - $start_day) / 86400));
    $cursor = $first;

    if (in_array($repeat, array('daily', 'workdays'), true) && ($days_between > 2)) {
        $skip = (int) (floor(($days_between - 1) / $every) * $every);
        $cursor = strtotime(date('Y-m-d', strtotime('+' . $skip . ' days', $start_day)) . ' ' . $clock);
    }

    if ($repeat === 'weekly') {
        $days = !empty($rule['days']) ? array_map('intval', (array) $rule['days']) : array((int) date('N', $first));
        $week_of = function ($time) {
            // The Monday of the week, as a day count.
            return (int) floor((strtotime(date('Y-m-d', $time) . ' 12:00:00') - ((int) date('N', $time) - 1) * 86400) / 86400 / 7);
        };
        $first_week = $week_of($first);
        $probe = ($days_between > 14) ? strtotime(date('Y-m-d', strtotime('-7 days', $after_day)) . ' ' . $clock) : $first;

        for ($i = 0; $i < 800; $i++) {
            if (($probe >= $first) && ($probe > $after) && in_array((int) date('N', $probe), $days, true)
                && ((($week_of($probe) - $first_week) % $every) === 0)) {
                return $cap($probe);
            }

            $probe = strtotime(date('Y-m-d', strtotime('+1 day', strtotime(date('Y-m-d', $probe) . ' 12:00:00'))) . ' ' . $clock);

            if (($probe === false) || (($until > 0) && ($probe > $until))) {
                return 0;
            }
        }

        return 0;
    }

    if ($repeat === 'monthly') {
        $months = (((int) date('Y', $after_day) - (int) date('Y', $first)) * 12) + ((int) date('n', $after_day) - (int) date('n', $first));

        if ($months > 2) {
            $skip = (int) (floor(($months - 1) / $every) * $every);
            $base = strtotime(date('Y-m-01', $first) . ' 12:00:00 +' . $skip . ' months');
            $cursor = strtotime(date('Y-m-', $base) . sprintf('%02d', min($day, (int) date('t', $base))) . ' ' . $clock);
        }
    }

    if ($repeat === 'yearly') {
        $years = (int) date('Y', $after_day) - (int) date('Y', $first);

        if ($years > 1) {
            $skip = (int) (floor(($years - 1) / $every) * $every);
            $year = (int) date('Y', $first) + $skip;
            $cursor = strtotime(ws_scheduled_year_day($year, $month_day) . ' ' . $clock);
        }
    }

    for ($i = 0; $i < 1000; $i++) {
        if (($cursor > $after) && (($repeat !== 'workdays') || !function_exists('ws_day_off') || (ws_day_off(date('Y-m-d', $cursor)) === ''))) {
            return $cap($cursor);
        }

        switch ($repeat) {
            case 'monthly':
                $month = strtotime(date('Y-m-01', $cursor) . ' 12:00:00 +' . $every . ' month');
                $last = (int) date('t', $month);
                $cursor = strtotime(date('Y-m-', $month) . sprintf('%02d', min($day, $last)) . ' ' . $clock);
                break;

            case 'yearly':
                $cursor = strtotime(ws_scheduled_year_day((int) date('Y', $cursor) + $every, $month_day) . ' ' . $clock);
                break;

            case 'workdays':
                $cursor = strtotime(date('Y-m-d', strtotime('+1 day', strtotime(date('Y-m-d', $cursor) . ' 12:00:00'))) . ' ' . $clock);
                break;

            default:
                $cursor = strtotime(date('Y-m-d', strtotime('+' . $every . ' days', strtotime(date('Y-m-d', $cursor) . ' 12:00:00'))) . ' ' . $clock);
        }

        if (($cursor === false) || (($until > 0) && ($cursor > $until))) {
            return 0;
        }
    }

    return $next;
}

/**
 * A month and day in a year: 29 February is the 28th where there is none.
 *
 * @param int    $year
 * @param string $month_day mm-dd
 * @return string Y-m-d
 */
function ws_scheduled_year_day($year, $month_day)
{
    list($month, $day) = array_map('intval', explode('-', $month_day));
    $last = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month) . ' 12:00:00'));

    return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last));
}

/**
 * The time rule of an action.
 *
 * @param array $row decoded
 * @return array|null
 */
function ws_scheduled_time_rule($row)
{
    foreach ((array) $row['rules'] as $rule) {
        if (($rule['type'] ?? '') === 'at') {
            return $rule;
        }
    }

    return null;
}

/**
 * Has the action no time of its own: another one starts it, somebody joining
 * a channel does, or somebody by hand?
 *
 * @param array $row decoded
 * @return bool
 */
function ws_scheduled_trigger_only($row)
{
    return ws_scheduled_event_rule($row) !== null;
}

/**
 * The rule that starts an action with no time of its own: trigger (another
 * action), join (somebody joining a channel) or event (something happening
 * on the site).
 *
 * @param array $row decoded
 * @return array|null
 */
function ws_scheduled_event_rule($row)
{
    foreach ((array) $row['rules'] as $rule) {
        if (in_array(($rule['type'] ?? ''), array('trigger', 'join', 'event'), true)) {
            return $rule;
        }
    }

    return null;
}

// ─── Saying it in words ─────────────────────────────────────────────────

/**
 * A moment as the screens write it, in the site's date order and clock:
 * "Tomorrow 16:05", "24.12 16:05". Only for a text drawn when it is read: a
 * line that is kept takes pg_short_time_text().
 *
 * @param int  $time
 * @param bool $words the month in words (ws_day_words()), for the answer to a
 *                    date somebody typed
 * @return string
 */
function ws_scheduled_moment($time, $words = false)
{
    $time = (int) $time;

    if ($time <= 0) {
        return '';
    }

    $day = date('Y-m-d', $time);
    $clock = pg_short_time_text($time, 'time');

    if ($day === date('Y-m-d')) {
        return lang('Today') . ' ' . $clock;
    }

    if ($day === date('Y-m-d', strtotime('+1 day'))) {
        return lang('Tomorrow') . ' ' . $clock;
    }

    if ($day === date('Y-m-d', strtotime('-1 day'))) {
        return lang('Yesterday') . ' ' . $clock;
    }

    if ($words) {
        return ws_day_words($day) . ' ' . $clock;
    }

    return pg_short_time_text($time, (date('Y', $time) === date('Y')) ? 'day_and_time' : 'date_and_time');
}

/**
 * A clock a rule keeps as HH:MM, as the site writes a time. Pure.
 *
 * @param string $clock
 * @return string
 */
function ws_scheduled_clock_text($clock)
{
    return pg_short_time_text(strtotime('2000-01-01 ' . $clock), 'time');
}

/**
 * Days of the week in words: "Monday, Wednesday".
 *
 * @param int[] $days
 * @return string
 */
function ws_scheduled_days_text($days)
{
    $names = function_exists('ws_recurrence_weekday_names') ? ws_recurrence_weekday_names() : array();
    $out = array();

    foreach ((array) $days as $day) {
        $out[] = $names[(int) $day] ?? (string) $day;
    }

    return implode(', ', $out);
}

/**
 * A channel in the words of a rule or an action (ws_channel_said()).
 *
 * @param array|null $viewer
 * @param array|null $channel ws_channels row, null when it is gone
 * @return string
 */
function ws_scheduled_channel_said($viewer, $channel)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');

    return ws_channel_said($viewer, $channel);
}

/**
 * A rule in words.
 *
 * @param array $viewer
 * @param array $rule
 * @return string
 */
function ws_scheduled_rule_text($viewer, $rule)
{
    switch ($rule['type'] ?? '') {

        case 'at':
            $time = strtotime($rule['date'] . ' ' . $rule['time'] . ':00');
            $repeat = (string) ($rule['repeat'] ?? 'none');
            $every = max(1, (int) ($rule['every'] ?? 1));
            $from = pg_short_time_text($time, 'date');
            $clock = pg_short_time_text($time, 'time');

            if ($repeat === 'none') {
                return lang(array('string' => 'On {var:1} at {var:2}', 'vars' => array($from, $clock)));
            }

            switch ($repeat) {
                case 'minutes':
                    $text = lang(array('string' => 'Every {var:1} minutes, from {var:2} {var:3}', 'vars' => array($every, $from, $clock)));
                    break;

                case 'hourly':
                    $text = ($every > 1)
                        ? lang(array('string' => 'Every {var:1} hours, from {var:2} {var:3}', 'vars' => array($every, $from, $clock)))
                        : lang(array('string' => 'Every hour, from {var:1} {var:2}', 'vars' => array($from, $clock)));
                    break;

                case 'daily':
                    $text = ($every > 1)
                        ? lang(array('string' => 'Every {var:1} days at {var:2}, from {var:3}', 'vars' => array($every, $clock, $from)))
                        : lang(array('string' => 'Every day at {var:1}, from {var:2}', 'vars' => array($clock, $from)));
                    break;

                case 'workdays':
                    $text = lang(array('string' => 'Every working day at {var:1}, from {var:2}', 'vars' => array($clock, $from)));
                    break;

                case 'weekly':
                    $days = !empty($rule['days']) ? ws_scheduled_days_text($rule['days']) : ws_scheduled_days_text(array((int) date('N', $time)));
                    $text = ($every > 1)
                        ? lang(array('string' => 'Every {var:1} weeks on {var:2} at {var:3}, from {var:4}', 'vars' => array($every, $days, $clock, $from)))
                        : lang(array('string' => 'Every week on {var:1} at {var:2}, from {var:3}', 'vars' => array($days, $clock, $from)));
                    break;

                case 'monthly':
                    $text = ($every > 1)
                        ? lang(array('string' => 'Every {var:1} months on day {var:2} at {var:3}, from {var:4}', 'vars' => array($every, (int) date('j', $time), $clock, $from)))
                        : lang(array('string' => 'Every month on day {var:1} at {var:2}, from {var:3}', 'vars' => array((int) date('j', $time), $clock, $from)));
                    break;

                case 'yearly':
                    $text = lang(array('string' => 'Every year on {var:1} at {var:2}', 'vars' => array(pg_short_time_text($time, 'day'), $clock)));
                    break;

                default:
                    $text = (string) (ws_scheduled_repeats()[$repeat] ?? '');
            }

            if ((string) ($rule['until'] ?? '') !== '') {
                $text .= ' ' . lang(array('string' => 'until {var:1}', 'vars' => pg_short_time_text(strtotime($rule['until'] . ' 12:00:00'), 'date')));
            }

            return $text;

        case 'trigger':
            return lang('When another scheduled action starts it, or by hand');

        case 'join':
            $join_channel = ((int) ($rule['channel_id'] ?? 0) > 0) ? ws_channel((int) $rule['channel_id']) : null;

            return ((int) ($rule['channel_id'] ?? 0) > 0)
                ? lang(array('string' => 'When somebody joins {var:1}', 'vars' => ws_scheduled_channel_said($viewer, $join_channel)))
                : lang('When somebody joins a public channel');

        case 'event':
            // A box on the canvas whose event is still to be picked.
            if ((string) ($rule['event'] ?? '') === '') {
                return lang('When something happens: not chosen yet');
            }

            $info = function_exists('ws_events_catalog') ? (ws_events_catalog()[$rule['event'] ?? ''] ?? null) : null;

            if ($info === null) {
                return lang('When something happens that this site no longer tells');
            }

            // The form or the contact group it waits for is named to an
            // application by the scope that reads it, as in the choices.
            $kind = ((int) ($rule['page_id'] ?? 0) > 0) ? 'form_page' : (((string) ($rule['status'] ?? '') !== '') ? ws_change_event_filter_kind($info['filter']) : '');

            if (($kind !== '') && !ws_change_kind_read($kind, $viewer['record_scopes'] ?? null)) {
                return lang(array('string' => '{var:1}: {var:2}', 'vars' => array((string) $info['when'], lang('A record'))));
            }

            if ((int) ($rule['page_id'] ?? 0) > 0) {
                $forms = ws_events_forms();

                return lang(array('string' => 'When a form is submitted: {var:1}', 'vars' => $forms[(int) $rule['page_id']] ?? lang('a form that is gone')));
            }

            $status = (string) ($rule['status'] ?? '');
            $text = (string) $info['when'];

            if (ws_flow_event_takes_untracked($rule['event'])) {
                $text .= ' · ' . (!empty($rule['untracked']) ? lang('tracked or not') : lang('only when tracked'));
            }

            if (ws_flow_event_takes_days($rule['event'])) {
                $days = pg_event_days_before($rule['days_before'] ?? null);
                $text .= ' · ' . lang(array('string' => '{var:1} day{suffix:1} before the last day', 'vars' => $days, 'suffix' => ($days === 1) ? '' : 's'));
            }

            if ($status !== '') {
                switch ($info['filter']) {
                    case 'status':
                        return lang(array('string' => 'When the status of an order becomes “{var:1}”', 'vars' => ws_events_order_statuses()[$status] ?? $status));

                    case 'task_status':
                        $text = lang(array('string' => 'When the status of a task becomes “{var:1}”', 'vars' => ws_task_status_label($status)));
                        break;

                    case 'outcome':
                        $text = lang(array('string' => 'When an approval request ends: {var:1}', 'vars' => ws_events_approval_outcomes()[$status] ?? $status));
                        break;

                    case 'transport':
                        $text = lang(array('string' => 'When a message is received by {var:1}', 'vars' => ws_mail_transport_labels()[$status] ?? $status));
                        break;

                    case 'problem_kind':
                        $text = lang(array('string' => '{var:1}: {var:2}', 'vars' => array($text, ws_events_problem_kinds()[$status] ?? $status)));
                        break;

                    case 'rhythm_stage':
                        $text = lang(array('string' => '{var:1}: {var:2}', 'vars' => array($text, ws_events_rhythm_stages()[$status] ?? $status)));
                        break;

                    case 'stage':
                        $stage = ((int) ($rule['channel_id'] ?? 0) > 0) ? ws_channel_stage_find(ws_channel_stages((int) $rule['channel_id']), (int) $status) : null;
                        $text = lang(array('string' => 'When a task comes to the column “{var:1}”', 'vars' => ($stage !== null) ? (string) $stage['name'] : lang('a column that is gone')));
                        break;

                    case 'group':
                        $group = db_value("SELECT name FROM contact_groups WHERE id = '" . (int) $status . "'");
                        $text = lang(array('string' => 'When a contact joins the contact group {var:1}', 'vars' => ($group !== null) ? (string) $group : lang('a contact group that is gone')));
                        break;
                }
            }

            if ((int) ($rule['channel_id'] ?? 0) > 0) {
                $event_channel = ws_channel((int) $rule['channel_id']);
                $text = lang(array('string' => '{var:1}, in {var:2}', 'vars' => array($text, ws_scheduled_channel_said($viewer, $event_channel))));
            }

            return $text;

        case 'workday':
            return lang('Only on a working day');

        case 'weekdays':
            return lang(array('string' => 'Only on {var:1}', 'vars' => ws_scheduled_days_text($rule['days'] ?? array())));

        case 'hours':
            return lang(array('string' => 'Only between {var:1} and {var:2}', 'vars' => array(ws_scheduled_clock_text($rule['from']), ws_scheduled_clock_text($rule['to']))));

        case 'metric':
            $operators = ws_scheduled_operators();
            $metric = ws_scheduled_metrics()[$rule['metric']] ?? null;
            $value = ($metric && ($metric['kind'] === 'money')) ? ws_money_out((int) $rule['value']) : (($metric && ($metric['kind'] === 'minutes')) ? ws_minutes_label((int) $rule['value']) : (string) (int) $rule['value']);

            return lang(array('string' => 'If {var:1} {var:2} {var:3}', 'vars' => array(
                ws_scheduled_metric_label($rule['metric'], (int) ($rule['param'] ?? 0), $viewer), $operators[$rule['op']] ?? $rule['op'], $value)));

        case 'record':
            $types = ws_scheduled_record_types();
            $info = $types[$rule['record']] ?? null;
            $field = $info['fields'][$rule['field']] ?? null;
            $operators = ws_scheduled_operators();
            $name = ws_scheduled_record_label($viewer, $rule['record'], $rule['id']);

            if (in_array($rule['op'], array('empty', 'not_empty', 'overdue'), true)) {
                $value = '';
            } elseif ($rule['op'] === 'within') {
                $value = ' ' . lang(array('string' => '({var:1} day{suffix:1})', 'vars' => (int) $rule['value'], 'suffix' => ((int) $rule['value'] === 1) ? '' : 's'));
            } else {
                $value = ' “' . ws_scheduled_value_label($rule['record'], $rule['field'], $rule['value']) . '”';
            }

            return lang(array('string' => 'If {var:1}: {var:2} {var:3}{var:4}', 'vars' => array(
                $name, $field ? $field[2] : $rule['field'], $operators[$rule['op']] ?? $rule['op'], $value)));
    }

    return '';
}

/**
 * A record named as the screens name it: its kind and its name.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_scheduled_record_label($viewer, $type, $id)
{
    $types = ws_scheduled_record_types();
    $label = $types[$type]['label'] ?? $type;

    if ($type === 'task') {
        $task = ws_task((int) $id);

        return $task ? ws_task_number($task['id']) . ' · ' . $task['title'] : $label . ' #' . (int) $id;
    }

    $record = ws_change_record($type, (int) $id);

    if ($record === null) {
        return $label . ' #' . (int) $id . ' (' . lang('gone') . ')';
    }

    return $label . ' “' . ws_change_record_name($type, $record) . '”';
}

/**
 * A value as the screen shows it: an order state by its name, a boolean as
 * yes / no, anything else as it is.
 *
 * @param string $type
 * @param string $field_name
 * @param mixed  $value
 * @return string
 */
function ws_scheduled_value_label($type, $field_name, $value)
{
    if (($type === 'task') && ($field_name === 'status')) {
        return (string) (ws_task_statuses()[$value] ?? $value);
    }

    if (($type === 'task') && ($field_name === 'priority')) {
        return (string) (ws_task_priorities()[$value] ?? $value);
    }

    if (($type !== 'task') && function_exists('ws_change_show')) {
        return (string) ws_change_show($type, $field_name, $value, 120);
    }

    return (string) $value;
}

/**
 * The name of another scheduled action, for the words of a chain.
 *
 * @param int $id
 * @return string
 */
function ws_scheduled_name($id)
{
    static $names = array();

    $id = (int) $id;

    if (!isset($names[$id])) {
        $name = ($id > 0) ? db_value("SELECT name FROM ws_scheduled_actions WHERE id = '" . $id . "'") : null;
        $names[$id] = ($name === null || $name === false) ? lang('a scheduled action that is gone') : '“' . $name . '”';
    }

    return $names[$id];
}

/**
 * A name as ws_scheduled_name() gives it, without its quotes. Cut by whole
 * characters: trim() with the quote characters as its list cuts bytes, and
 * took the last byte of a name ending in an emoji or a capital Ü. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_scheduled_unquote($text)
{
    $text = (string) $text;
    $open = '“';
    $close = '”';

    if ((strlen($text) >= strlen($open) + strlen($close)) && (strpos($text, $open) === 0)
        && (substr($text, -strlen($close)) === $close)) {
        return (string) substr($text, strlen($open), -strlen($close));
    }

    return $text;
}

/**
 * An action in words.
 *
 * @param array $viewer
 * @param array $action
 * @return string
 */
function ws_scheduled_action_text($viewer, $action)
{
    if (!is_array($action)) {
        return lang('Nothing more');
    }

    switch ($action['type'] ?? '') {

        case 'post':
            $channel = ((int) $action['channel_id'] > 0) ? ws_channel((int) $action['channel_id']) : null;

            if ((int) $action['channel_id'] === -1) {
                return lang(array('string' => 'Write in the channel they joined: “{var:1}”', 'vars' => ws_plain_excerpt($viewer, (string) $action['body'], 140)));
            }

            return lang(array('string' => 'Write in {var:1}: “{var:2}”', 'vars' => array(
                ws_scheduled_channel_said($viewer, $channel), ws_plain_excerpt($viewer, (string) $action['body'], 140))));

        case 'task_digest':
            $channel = ((int) ($action['channel_id'] ?? 0) > 0) ? ws_channel((int) $action['channel_id']) : null;
            $who = !empty($action['user_ids'])
                ? implode(', ', array_filter(array_map('ws_person_name', (array) $action['user_ids'])))
                : ((($action['mode'] ?? '') === 'channel') ? lang('the members of the channel') : lang('everybody with open tasks'));
            $what = (string) (ws_scheduled_digest_filters()[$action['only'] ?? 'open'] ?? '');

            if (!empty($action['missed'])) {
                $what = !empty($action['ai'])
                    ? lang(array('string' => '{var:1}, and what they missed, summed up by Pinegrap AI', 'vars' => $what))
                    : lang(array('string' => '{var:1}, and what they missed', 'vars' => $what));
            }

            return (($action['mode'] ?? '') === 'channel')
                ? lang(array('string' => 'E-mail the tasks of {var:1} ({var:2}) to {var:3}', 'vars' => array(ws_scheduled_channel_said($viewer, $channel), $what, $who)))
                : lang(array('string' => 'E-mail each person their tasks ({var:1}{var:2}) · {var:3}', 'vars' => array($what, $channel ? ', ' . ws_scheduled_channel_said($viewer, $channel) : '', $who)));

        case 'email':
            $to = implode(', ', (array) $action['to']);

            if ((int) $action['page_id'] > 0) {
                $page = db_item("SELECT page_name FROM page WHERE page_id = '" . (int) $action['page_id'] . "'");

                return lang(array('string' => 'E-mail the page {var:1} to {var:2}', 'vars' => array(
                    is_array($page) ? '“' . pg_row_own_name($page['page_name'], $action['page_id']) . '”' : '#' . (int) $action['page_id'], $to)));
            }

            return lang(array('string' => 'E-mail “{var:1}” to {var:2}', 'vars' => array($action['subject'], $to)));

        case 'notify':
            return lang(array('string' => 'Let {var:1} know: “{var:2}”', 'vars' => array(
                implode(', ', array_filter(array_map('ws_person_name', (array) $action['user_ids']))), mb_substr((string) $action['text'], 0, 140))));

        case 'task':
            $people = array_filter(array_map('ws_person_name', (array) ($action['assignees'] ?? array())));

            return lang(array('string' => 'Open the task “{var:1}”{var:2}', 'vars' => array(
                $action['title'], empty($people) ? '' : ' → ' . implode(', ', $people))));

        case 'webhook':
            return lang(array('string' => 'Call the webhook {var:1}', 'vars' => ws_scheduled_host($action['url'])));

        case 'web_check':
            if (($action['mode'] ?? '') === 'ssl') {
                return lang(array('string' => 'Check that the certificate of {var:1} has at least {var:2} day{suffix:2} left', 'vars' => array(ws_scheduled_host($action['url']), (int) $action['days']), 'suffix' => array('', ((int) $action['days'] === 1) ? '' : 's')));
            }

            return lang(array('string' => 'Check that {var:1} answers', 'vars' => ws_scheduled_page($action['url'])))
                . (((string) ($action['contains'] ?? '') !== '') ? ' · ' . lang(array('string' => 'with “{var:1}” on it', 'vars' => $action['contains'])) : '')
                . (((int) ($action['max_ms'] ?? 0) > 0) ? ' · ' . lang(array('string' => 'within {var:1} ms', 'vars' => (int) $action['max_ms'])) : '');

        case 'report':
            $names = array();

            foreach ((array) $action['metrics'] as $item) {
                $names[] = ws_scheduled_metric_label($item['key'], (int) ($item['param'] ?? 0), $viewer);
            }

            $where = array();
            $channel = ((int) $action['channel_id'] > 0) ? ws_channel((int) $action['channel_id']) : null;

            if ($channel) {
                $where[] = ws_scheduled_channel_said($viewer, $channel);
            }

            if (!empty($action['to'])) {
                $where[] = implode(', ', (array) $action['to']);
            }

            return lang(array('string' => 'Post a summary to {var:1}: {var:2}', 'vars' => array(implode(' · ', $where), implode(', ', $names))));

        case 'approval':
            $channel = ((int) ($action['channel_id'] ?? 0) > 0) ? ws_channel((int) $action['channel_id']) : null;

            return lang(array('string' => 'Ask {var:1} to approve “{var:2}” in {var:3}', 'vars' => array(
                implode(', ', array_filter(array_map('ws_person_name', (array) ($action['approvers'] ?? array())))),
                (string) ($action['title'] ?? ''),
                ws_scheduled_channel_said($viewer, $channel))));

        case 'checkin':
            $channel = ((int) ($action['channel_id'] ?? 0) > 0) ? ws_channel((int) $action['channel_id']) : null;

            return lang(array('string' => 'Ask for a check-in in {var:1}: “{var:2}”', 'vars' => array(
                ws_scheduled_channel_said($viewer, $channel),
                (string) ($action['question'] ?? ''))));

        case 'trigger':
            return ((int) ($action['delay'] ?? 0) > 0)
                ? lang(array('string' => 'Start {var:1} {var:2} minute{suffix:2} later', 'vars' => array(ws_scheduled_name($action['target_id']), (int) $action['delay']), 'suffix' => array('', ((int) $action['delay'] === 1) ? '' : 's')))
                : lang(array('string' => 'Start {var:1}', 'vars' => ws_scheduled_name($action['target_id'])));

        case 'change':
            $types = ws_change_types();
            $name = ws_scheduled_record_label($viewer, $action['record'], $action['id']);

            if ($action['action'] === 'delete') {
                return lang(array('string' => 'Delete {var:1}', 'vars' => $name));
            }

            $parts = array();

            foreach ((array) $action['fields'] as $field_name => $value) {
                $field = $types[$action['record']]['fields'][$field_name] ?? null;
                $parts[] = ($field ? $field[2] : $field_name) . ' → “' . ws_scheduled_value_label($action['record'], $field_name, $value) . '”';
            }

            return lang(array('string' => 'Change {var:1}: {var:2}', 'vars' => array($name, implode(', ', $parts))));

        case 'lead':
            return !empty($action['private'])
                ? lang('Bring the customer of the submitted form into their channel, or open a private one for them')
                : lang('Bring the customer of the submitted form into their channel, or open one for them');
    }

    return '';
}

/**
 * The host of an address, for the words: a webhook's address may carry its
 * secret in the path, so only its host is shown.
 *
 * @param string $url
 * @return string
 */
function ws_scheduled_host($url)
{
    $host = parse_url((string) $url, PHP_URL_HOST);

    return is_string($host) ? $host : '';
}

/**
 * The page a web check asks for, for the words: its host and path. Pure.
 *
 * @param string $url
 * @return string
 */
function ws_scheduled_page($url)
{
    $url = (string) preg_replace('/[?#].*$/s', '', (string) $url);

    return (string) preg_replace('#^([a-z][a-z0-9+.-]*://)[^/]*@#i', '$1', $url);
}

/**
 * The words of a state.
 *
 * @return array state => label
 */
function ws_scheduled_states()
{
    return array(
        'active'    => lang('Set to run'),
        'paused'    => lang('Paused'),
        'done'      => lang('Done'),
        'failed'    => lang('Failed'),
        'cancelled' => lang('Cancelled'),
    );
}

/**
 * Which actions start which: id => the ids that start it, read once per
 * request (there are few).
 *
 * @return array target id => source ids
 */
function ws_scheduled_starters()
{
    static $map = null;

    if ($map !== null) {
        return $map;
    }

    $map = array();

    if (!ws_scheduled_chains_ready()) {
        return $map;
    }

    foreach ((array) db_items("SELECT id, action, follow FROM ws_scheduled_actions WHERE status IN ('active', 'paused', 'failed')" . ws_scheduled_actions_only()) as $row) {
        $row = ws_scheduled_decode($row + array('rules' => '[]', 'then_action' => ''));
        $actions = array($row['action']);

        foreach ((array) $row['follow'] as $follow) {
            $actions[] = $follow['do'] ?? null;
        }

        foreach ($actions as $action) {
            if (is_array($action) && (($action['type'] ?? '') === 'trigger')) {
                $map[(int) $action['target_id']][] = (int) $row['id'];
            }
        }
    }

    return $map;
}

/**
 * One scheduled action as the screens show it. Somebody who is not staff
 * sees that there is one, its name, when and in what state - never what it
 * does.
 *
 * @param array $viewer
 * @param array $row decoded
 * @param bool  $full with the latest runs
 * @return array
 */
function ws_scheduled_present($viewer, $row, $full = false)
{
    $staff = ws_can_schedule($viewer);
    $states = ws_scheduled_states();
    $history = ($full && $staff) ? (array) db_items("SELECT * FROM ws_scheduled_runs WHERE action_id = '" . (int) $row['id'] . "' AND finished_at > 0 ORDER BY id DESC LIMIT 20") : array();
    $time = ws_scheduled_time_rule($row);
    $trigger_only = ws_scheduled_trigger_only($row);
    $channel = ((int) $row['channel_id'] > 0) ? ws_channel($row['channel_id']) : null;
    $note = (((int) $row['note_id'] > 0) && function_exists('ws_note')) ? ws_note($row['note_id']) : null;
    $last = null;
    $waits = ws_scheduled_waits($row);

    if ((int) $row['last_run_at'] > 0) {
        $last = db_item("SELECT status, detail, finished_at FROM ws_scheduled_runs
            WHERE action_id = '" . (int) $row['id'] . "' AND finished_at > 0 ORDER BY id DESC LIMIT 1");
    }

    $said = $staff ? ws_scheduled_runs_said($viewer, $row, array_merge(array((array) $last), $history)) : array('');

    $out = array(
        'id'          => (int) $row['id'],
        'name'        => (string) $row['name'],
        'status'      => (string) $row['status'],
        'status_label' => $waits ? lang('Waits for a person') : ($states[$row['status']] ?? $row['status']),
        'waits'       => $waits,
        'next'        => (((string) $row['status'] === 'active') && ((int) $row['next_run_at'] > 0)) ? ws_scheduled_moment($row['next_run_at']) : '',
        'when'        => $time ? ws_scheduled_rule_text($viewer, $time) : ($trigger_only ? ws_scheduled_rule_text($viewer, ws_scheduled_event_rule($row)) : ''),
        'joins'       => (($event = ws_scheduled_event_rule($row)) !== null) && ($event['type'] === 'join'),
        'on_event'    => ($event !== null) && ($event['type'] === 'event'),
        'repeats'     => $time && (($time['repeat'] ?? 'none') !== 'none'),
        'trigger_only' => $trigger_only,
        'runs'        => (int) $row['run_count'],
        'last'        => is_array($last) ? array(
            'status' => (string) $last['status'],
            'label'  => ws_scheduled_run_label($last['status']),
            'time'   => ws_scheduled_moment($last['finished_at']),
            'text'   => $said[0],
        ) : null,
        'staff'       => $staff,
    );

    if (!$staff) {
        return $out;
    }

    $rules = array();

    foreach ((array) $row['rules'] as $rule) {
        if (!in_array(($rule['type'] ?? ''), array('at', 'trigger', 'join', 'event'), true)) {
            $rules[] = ws_scheduled_rule_text($viewer, $rule);
        }
    }

    $outcomes = ws_scheduled_outcomes();
    $follow = array();
    // The name of the action a step starts, as the card's starters have it.
    $target_name = function ($action) {
        return ((($action['type'] ?? '') === 'trigger')) ? ws_scheduled_unquote(ws_scheduled_name($action['target_id'])) : '';
    };

    foreach ((array) $row['follow'] as $item) {
        $follow[] = array(
            'on'      => (string) $item['on'],
            'label'   => $outcomes[$item['on']] ?? '',
            'text'    => ws_scheduled_action_text($viewer, $item['do']),
            'target'  => ((($item['do']['type'] ?? '') === 'trigger')) ? (int) $item['do']['target_id'] : 0,
            'target_name' => $target_name($item['do']),
        );
    }

    $starters = array();

    foreach (ws_scheduled_starters()[(int) $row['id']] ?? array() as $source_id) {
        $starters[] = array('id' => (int) $source_id, 'name' => ws_scheduled_unquote(ws_scheduled_name($source_id)));
    }

    $out += array(
        'conditions'  => $rules,
        'action_text' => ws_scheduled_action_text($viewer, $row['action']),
        'action_target' => ((($row['action']['type'] ?? '') === 'trigger')) ? (int) $row['action']['target_id'] : 0,
        'action_target_name' => $target_name($row['action']),
        'follow'      => $follow,
        'then_text'   => '',
        'starters'    => $starters,
        'channel'     => $channel ? array('id' => (int) $channel['id'], 'name' => ltrim(ws_scheduled_channel_said($viewer, $channel), '#')) : null,
        'note'        => $note ? array('id' => (int) $note['id'], 'name' => ws_note_lock_name($viewer, $note)) : null,
        'message_id'  => (int) $row['message_id'],
        'creator'     => current(ws_people(array((int) $row['created_by']))) ?: null,
        'created'     => ws_time_label($row['created_at']),
        'can_edit'    => in_array($row['status'], array('active', 'paused', 'failed'), true),
        // What the form is filled with when it is changed.
        'data'        => ws_scheduled_form_data($viewer, $row),
        'flow'        => null,
    );

    // A converted action is changed on its flow's canvas, where its
    // conditions, step and follow-ups are boxes.
    if (ws_scheduled_anchor_converted($row) && function_exists('ws_flow')) {
        $flow = ws_flow((int) $row['flow_id']);
        $flow_name = is_array($flow) ? (string) $flow['name'] : (string) $row['name'];

        $out['flow'] = array('id' => (int) $row['flow_id'], 'name' => $flow_name);
        $out['action_text'] = lang(array('string' => 'runs the flow “{var:1}”', 'vars' => $flow_name));
        $out['data'] = null;
    }

    if ($full) {
        $out['history'] = array();

        foreach (array_values($history) as $n => $run) {
            $out['history'][] = array(
                'status'  => (string) $run['status'],
                'label'   => ws_scheduled_run_label($run['status']),
                'time'    => ws_scheduled_moment($run['finished_at'] ?: $run['started_at']),
                'text'    => $said[$n + 1],
                'by_hand' => !empty($run['by_hand']),
                'source'  => ((int) ($run['source_action_id'] ?? 0) > 0) ? ws_scheduled_unquote(ws_scheduled_name($run['source_action_id'])) : '',
            );
        }
    }

    return $out;
}

/**
 * A scheduled action drawn as a graph the flow canvas shows read-only: the
 * "when" box, one box per condition, the step, and a box per follow-up on
 * an arrow named by its outcome. What lies outside the action is told in
 * chips: the actions that start it, those it starts, and a step that starts
 * the action itself again (a retry). Built from the card a staff member
 * gets (ws_scheduled_present()), so it shows what the card says; nothing
 * is read here.
 *
 * Boxes sit in columns of 256 canvas units (a 208 box and its gap) on the
 * flow canvas's 16 grid; the follow-ups stack in the last column, the
 * boxes before them on the middle of that stack.
 *
 * @param array $item ws_scheduled_present() for staff
 * @return array v, nodes (id, kind, kind_label, icon, label, meta, x, y),
 *               edges (from, to, on, label), chips (starters, started,
 *               self_retry)
 */
function ws_scheduled_graph($item)
{
    $id = (int) ($item['id'] ?? 0);
    $follow = array_values((array) ($item['follow'] ?? array()));
    $row_gap = 112;
    $middle = (int) (round(max(0, count($follow) - 1) * $row_gap / 2 / 16) * 16);
    $nodes = array();
    $edges = array();
    $started = array();
    $self_retry = array();
    $column = 0;

    $add = function ($node_id, $kind, $kind_label, $icon, $label, $meta, $y) use (&$nodes, &$column) {
        $nodes[] = array(
            'id'         => $node_id,
            'kind'       => $kind,
            'kind_label' => $kind_label,
            'icon'       => $icon,
            'label'      => (string) $label,
            'meta'       => (string) $meta,
            'x'          => $column * 256,
            'y'          => $y,
        );
    };

    // A step that starts an action: a chip for it, or the retry mark when
    // it is this action again.
    $starts = function ($target, $name, $from, $on_label) use ($id, &$started, &$self_retry) {
        if ($target <= 0) {
            return;
        }

        if ($target === $id) {
            $self_retry[] = $on_label;
        } elseif (!in_array($target, array_column($started, 'id'), true)) {
            $started[] = array('id' => $target, 'name' => (string) $name, 'from' => $from);
        }
    };

    if (!empty($item['joins'])) {
        $when_icon = 'bi-person-plus';
    } elseif (!empty($item['on_event'])) {
        $when_icon = 'bi-broadcast';
    } elseif (!empty($item['trigger_only'])) {
        $when_icon = 'bi-diagram-3';
    } else {
        $when_icon = !empty($item['repeats']) ? 'bi-arrow-repeat' : 'bi-calendar-event';
    }

    $add('when', 'when', lang('When'), $when_icon, $item['when'] ?? '', (($item['next'] ?? '') !== '') ? lang('Next') . ': ' . $item['next'] : '', $middle);
    $previous = 'when';

    foreach (array_values((array) ($item['conditions'] ?? array())) as $n => $text) {
        $column++;
        $add('if_' . ($n + 1), 'condition', lang('Condition'), 'bi-funnel', $text, lang('If it does not hold, the run is skipped.'), $middle);
        $edges[] = array('from' => $previous, 'to' => 'if_' . ($n + 1), 'on' => 'next', 'label' => '');
        $previous = 'if_' . ($n + 1);
    }

    $column++;
    $add('step', 'step', lang('Step'), 'bi-lightning-charge', $item['action_text'] ?? '', '', $middle);
    $edges[] = array('from' => $previous, 'to' => 'step', 'on' => 'next', 'label' => '');
    $starts((int) ($item['action_target'] ?? 0), $item['action_target_name'] ?? '', 'step', '');

    if (!empty($follow)) {
        $column++;
    }

    foreach ($follow as $n => $then) {
        $node_id = 'then_' . ($n + 1);
        $target = (int) ($then['target'] ?? 0);

        $add($node_id, 'follow', lang('Follow-up'), $target ? 'bi-diagram-3' : 'bi-arrow-return-right', $then['text'] ?? '', '', $n * $row_gap);
        $edges[] = array('from' => 'step', 'to' => $node_id, 'on' => (string) ($then['on'] ?? ''), 'label' => (string) ($then['label'] ?? ''));
        $starts($target, $then['target_name'] ?? '', $node_id, (string) ($then['label'] ?? ''));
    }

    $starters = array();

    foreach ((array) ($item['starters'] ?? array()) as $starter) {
        // The action starting itself is told as its retry, not as a starter.
        if ((int) ($starter['id'] ?? 0) !== $id) {
            $starters[] = array('id' => (int) $starter['id'], 'name' => (string) ($starter['name'] ?? ''));
        }
    }

    return array(
        'v'     => 1,
        'nodes' => $nodes,
        'edges' => $edges,
        'chips' => array(
            'starters'   => $starters,
            'started'    => $started,
            'self_retry' => $self_retry,
        ),
    );
}

/**
 * The parts of an action as the form takes them, with the names of the
 * records they name so its search boxes show them.
 *
 * @param array $viewer
 * @param array $row decoded
 * @return array name, rules, action, follow
 */
function ws_scheduled_form_data($viewer, $row)
{
    $name_of = function ($type, $id) use ($viewer) {
        if ($type === 'task') {
            $task = ws_task((int) $id);

            return $task ? ws_task_number($task['id']) . ' · ' . $task['title'] : '#' . (int) $id;
        }

        $record = ws_change_record($type, (int) $id);

        return $record ? ws_change_record_name($type, $record) : '#' . (int) $id;
    };

    $label = function ($action) use ($name_of) {
        if (!is_array($action)) {
            return $action;
        }

        if (($action['type'] ?? '') === 'change') {
            $action['label'] = $name_of($action['record'], $action['id']);
        }

        if ((($action['type'] ?? '') === 'email') && ((int) ($action['page_id'] ?? 0) > 0)) {
            $action['page_label'] = pg_row_own_name((string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $action['page_id'] . "'"), $action['page_id']);
        }

        return $action;
    };

    $rules = array();

    foreach ((array) $row['rules'] as $rule) {
        if (($rule['type'] ?? '') === 'record') {
            $rule['label'] = $name_of($rule['record'], $rule['id']);
        }

        $rules[] = $rule;
    }

    $follow = array();

    foreach ((array) $row['follow'] as $item) {
        $follow[] = array('on' => $item['on'], 'do' => $label($item['do']));
    }

    return array(
        'name'   => (string) $row['name'],
        'rules'  => $rules,
        'action' => $label($row['action']),
        'follow' => $follow,
    );
}

/**
 * Rules as they are kept, or as the form reads them, turned into the rules
 * the form sends (pure): a count in money back in major units with two
 * decimals, since ws_scheduled_input() multiplies it by 100 again. Anything
 * else is left as it is.
 *
 * @param array    $rules as kept
 * @param string[] $money the counts in money (ws_scheduled_money_metrics())
 * @return array
 */
function ws_scheduled_rules_as_sent($rules, $money)
{
    foreach ($rules as $i => $rule) {
        if (is_array($rule) && (($rule['type'] ?? '') === 'metric') && isset($rule['value'])
            && in_array((string) ($rule['metric'] ?? ''), (array) $money, true)) {
            $rules[$i]['value'] = number_format(((int) $rule['value']) / 100, 2, '.', '');
        }
    }

    return $rules;
}

/**
 * The word for how a run went.
 *
 * @param string $status
 * @return string
 */
function ws_scheduled_run_label($status)
{
    $labels = array('done' => lang('Ran'), 'skipped' => lang('Skipped'), 'failed' => lang('Failed'));

    return $labels[$status] ?? (string) $status;
}

/**
 * What a run did, in a line: each step and how it went.
 *
 * @param array $run status, detail (JSON)
 * @param bool  $own without what a change's write had to say beside it: for
 *                   a text others read
 * @return string
 */
function ws_scheduled_run_summary($run, $own = false)
{
    $detail = json_decode((string) ($run['detail'] ?? ''), true);

    if (!is_array($detail)) {
        return '';
    }

    $parts = array();

    foreach ($detail as $step) {
        $parts[] = (string) (($own ? ($step['own'] ?? null) : null) ?? $step['text'] ?? '');
    }

    return implode(' · ', array_filter($parts));
}

/**
 * What runs of an action did, each in a line as its reader reads it: a
 * channel is named to those who may open it (ws_channel_names_read()).
 *
 * @param array   $viewer
 * @param array   $row  the action, decoded
 * @param array[] $runs status, detail (JSON)
 * @return string[] in the order of the runs
 */
function ws_scheduled_runs_said($viewer, $row, $runs)
{
    $details = array();

    foreach ($runs as $n => $run) {
        $steps = json_decode((string) ($run['detail'] ?? ''), true);
        $details[$n] = array_map('strval', array_column(is_array($steps) ? $steps : array(), 'text'));
    }

    $texts = array_merge(array(), ...array_values($details));

    if (strpos(implode('', $texts), '#') === false) {
        return array_map('ws_scheduled_run_summary', $runs);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
    $ids = ws_channel_ids_in(array($row['rules'], $row['action'], $row['follow']));
    $held = ws_channel_names_held($viewer, $texts, $ids);

    return array_map(function ($texts) use ($held, $ids) {
        return implode(' · ', array_filter(array_map(function ($text) use ($held, $ids) {
            return (string) ws_channel_names_read($text, $held, $ids);
        }, $texts)));
    }, $details);
}

/**
 * The cards of the scheduled actions written in these messages.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => card
 */
function ws_scheduled_cards_map($viewer, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_scheduled_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_scheduled_actions WHERE message_id IN (" . implode(',', $message_ids) . ")") as $row) {
        $out[(int) $row['message_id']] = ws_scheduled_present($viewer, ws_scheduled_decode($row));
    }

    return $out;
}

/**
 * The scheduled actions of a note, for its screen.
 *
 * @param array $viewer
 * @param int   $note_id
 * @return array[]
 */
function ws_scheduled_for_note($viewer, $note_id)
{
    if (!ws_can_schedule($viewer) || ((int) $note_id <= 0)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_scheduled_actions WHERE note_id = '" . (int) $note_id . "' AND status <> 'cancelled' ORDER BY id") as $row) {
        $out[] = ws_scheduled_present($viewer, ws_scheduled_decode($row));
    }

    return $out;
}

/**
 * The list of the screen: every scheduled action, the ones still to run
 * first by their next time, then the rest newest first.
 *
 * @param array $viewer
 * @param array $filters status (active | paused | done | failed | cancelled | ''), channel_id
 * @return array[]
 */
function ws_scheduled_list($viewer, $filters = array())
{
    if (!ws_can_schedule($viewer)) {
        return array();
    }

    $where = array('1 = 1' . ws_scheduled_actions_only() . ws_scheduled_anchors_out());
    $status = (string) ($filters['status'] ?? '');

    if (isset(ws_scheduled_states()[$status])) {
        $where[] = "status = '" . e($status) . "'";
    }

    if ((int) ($filters['channel_id'] ?? 0) > 0) {
        $where[] = "channel_id = '" . (int) $filters['channel_id'] . "'";
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_scheduled_actions WHERE " . implode(' AND ', $where) . "
        ORDER BY (status = 'active') DESC, IF(status = 'active' AND next_run_at > 0, next_run_at, 4294967295), id DESC LIMIT 300") as $row) {
        $out[] = ws_scheduled_present($viewer, ws_scheduled_decode($row));
    }

    return $out;
}

/**
 * The actions a flow's step can start (the flow catalogue, flows.php): the
 * ones that are not over.
 *
 * @param array $viewer
 * @return array[] id, name, status, trigger_only
 */
function ws_scheduled_targets($viewer)
{
    if (!ws_can_schedule($viewer)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_scheduled_actions WHERE status IN ('active', 'paused', 'failed')" . ws_scheduled_actions_only() . ws_scheduled_anchors_out() . " ORDER BY name, id LIMIT 300") as $row) {
        $row = ws_scheduled_decode($row);
        $out[] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'status' => (string) $row['status'], 'trigger_only' => ws_scheduled_trigger_only($row));
    }

    return $out;
}

// ─── Writing ────────────────────────────────────────────────────────────

/**
 * May this scheduled action be created or changed as sent? A draft of @ai
 * meets these refusals; nothing is written. A new one is made
 * in a channel the person may post in, or in a note they may change.
 *
 * @param array $viewer
 * @param array $data id (0 for a new one), name, rules, action, follow, channel_id, note_id
 * @return array ok, status (403 | 404 | 422 on a refusal), error, field,
 *               row (columns to write), existing, channel, note_id
 */
function ws_scheduled_save_check($viewer, $data)
{
    $fail = function ($status, $error, $field = '') {
        return array('ok' => false, 'status' => $status, 'error' => $error, 'field' => $field, 'row' => null, 'existing' => null, 'channel' => null, 'note_id' => 0);
    };

    if (!ws_can_schedule($viewer)) {
        return $fail(403, lang('Only staff can schedule actions.'));
    }

    $id = (int) ($data['id'] ?? 0);
    $existing = ($id > 0) ? ws_scheduled_action($id) : null;

    if (($id > 0) && !$existing) {
        return $fail(404, lang('That scheduled action could not be found.'));
    }

    if ($existing && !in_array($existing['status'], array('active', 'paused', 'failed'), true)) {
        return $fail(422, lang('A scheduled action that is done or cancelled cannot be changed.'));
    }

    // Its rules, step and follow-ups are its flow's boxes now: the form
    // would write them over the flow's start.
    if ($existing && ws_scheduled_anchor_converted($existing)) {
        return $fail(422, lang('This scheduled action runs as a flow now: change it on the flow canvas.'));
    }

    $checked = ws_scheduled_input($viewer, $data, $existing);

    if (!$checked['ok']) {
        return $fail(422, $checked['error'], $checked['field']);
    }

    $channel = null;
    $note_id = 0;

    if (!$existing && ((int) ($data['channel_id'] ?? 0) > 0)) {
        $channel = ws_channel((int) $data['channel_id']);

        if (!$channel || !ws_can_post_channel($viewer, $channel)) {
            return $fail(422, lang('You cannot post in that channel.'));
        }
    } elseif (!$existing && ((int) ($data['note_id'] ?? 0) > 0)) {
        $note = function_exists('ws_note_for') ? ws_note_for($viewer, (int) $data['note_id'], 'edit') : null;

        if (!$note) {
            return $fail(422, lang('That note could not be found.'));
        }

        $note_id = (int) $note['id'];
    }

    return array('ok' => true, 'status' => 200, 'error' => '', 'field' => '', 'row' => $checked['row'], 'existing' => $existing, 'channel' => $channel, 'note_id' => $note_id);
}

/**
 * What a scheduled action would do, in words: checked the way a save checks
 * it, nothing written. The card of a draft @ai made shows it, with the next
 * times it would run.
 *
 * @param array $viewer
 * @param array $data as ws_scheduled_save_check() takes it
 * @return array ok, error, field, when, conditions, action, follow, next
 */
function ws_scheduled_preview($viewer, $data)
{
    if (!ws_can_schedule($viewer)) {
        return array('ok' => false, 'error' => lang('Only staff can schedule actions.'), 'field' => '');
    }

    $existing = ((int) ($data['id'] ?? 0) > 0) ? ws_scheduled_action((int) $data['id']) : null;
    $checked = ws_scheduled_input($viewer, $data, $existing);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'field' => $checked['field']);
    }

    $row = $checked['row'];
    $when = '';
    $conditions = array();
    $next = array();

    foreach ($row['rules'] as $rule) {
        if (in_array($rule['type'], array('at', 'trigger', 'join', 'event'), true)) {
            $when = ws_scheduled_rule_text($viewer, $rule);
        } else {
            $conditions[] = ws_scheduled_rule_text($viewer, $rule);
        }

        // The next three times a time rule falls on.
        if ($rule['type'] === 'at') {
            $after = time();

            for ($i = 0; $i < 3; $i++) {
                $after = ws_scheduled_next_run($rule, $after);

                if ($after <= 0) {
                    break;
                }

                $next[] = ws_scheduled_moment($after);
            }
        }
    }

    $outcomes = ws_scheduled_outcomes();
    $follow = array();

    foreach ($row['follow'] as $item) {
        $follow[] = array('label' => $outcomes[$item['on']] ?? '', 'text' => ws_scheduled_action_text($viewer, $item['do']));
    }

    return array(
        'ok'         => true,
        'error'      => '',
        'field'      => '',
        'when'       => $when,
        'conditions' => $conditions,
        'action'     => ws_scheduled_action_text($viewer, $row['action']),
        'follow'     => $follow,
        'next'       => $next,
    );
}

/**
 * May this scheduled action be paused, resumed or cancelled now? The panel
 * and the API meet the same refusals; next is the time it is set to run
 * from (a resumed one from the next time it falls on from now).
 *
 * @param array  $viewer
 * @param array  $row decoded
 * @param string $to  paused | active | cancelled
 * @return array ok, status (403 | 422 on a refusal), error, next
 */
function ws_scheduled_set_status_check($viewer, $row, $to)
{
    if (!ws_can_schedule($viewer)) {
        return array('ok' => false, 'status' => 403, 'error' => lang('Only staff can schedule actions.'), 'next' => 0);
    }

    if (!in_array($to, array('paused', 'active', 'cancelled'), true) || in_array($row['status'], array('done', 'cancelled'), true)) {
        return array('ok' => false, 'status' => 422, 'error' => lang('Invalid request.'), 'next' => 0);
    }

    $next = (int) $row['next_run_at'];

    // Resumed: from the next time it falls on from now, not a time that
    // went by while it was paused. One without a time of its own waits to be
    // started again.
    if ($to === 'active') {
        $rule = ws_scheduled_time_rule($row);
        $next = $rule ? ws_scheduled_next_run($rule, time()) : 0;

        if (($next <= 0) && !ws_scheduled_trigger_only($row)) {
            return array('ok' => false, 'status' => 422, 'error' => lang('Its time has already gone by. Change it to run again.'), 'next' => 0);
        }
    }

    return array('ok' => true, 'status' => 200, 'error' => '', 'next' => $next);
}

/**
 * Pauses, resumes or cancels a scheduled action. A cancelled one takes its
 * waiting starts out of the queue with it.
 *
 * @param array  $viewer
 * @param array  $row decoded
 * @param string $to  paused | active | cancelled
 * @return array ok, error
 */
function ws_scheduled_set_status($viewer, $row, $to)
{
    $checked = ws_scheduled_set_status_check($viewer, $row, $to);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $next = (int) $checked['next'];

    db("UPDATE ws_scheduled_actions SET status = '" . e($to) . "', next_run_at = '" . (int) $next . "',
            updated_by = '" . (int) $viewer['id'] . "', updated_at = '" . time() . "'
        WHERE id = '" . (int) $row['id'] . "'");

    // A cancelled action asks nothing any more.
    if (($to === 'cancelled') && ws_scheduled_waits($row)) {
        ws_approval_settle(ws_scheduled_asked_open($row['id']), 'withdrawn', (int) $viewer['id']);
    }

    if (($to === 'cancelled') && ws_scheduled_chains_ready()) {
        db("UPDATE ws_scheduled_queue SET status = 'dropped' WHERE action_id = '" . (int) $row['id'] . "' AND status = 'waiting'");
    }

    if ((int) $row['message_id'] > 0) {
        ws_message_touch($row['message_id']);
    }

    return array('ok' => true, 'error' => '');
}

// ─── Running ────────────────────────────────────────────────────────────

/**
 * The scheduled actions whose time has come: the condition of the look
 * (ws_scheduled_due()) and of the pass (ws_scheduled_run()).
 *
 * @param int $now
 * @return string SQL
 */
function ws_scheduled_due_where($now)
{
    return "status = 'active' AND next_run_at > 0 AND next_run_at <= '" . (int) $now . "'
        AND running_at < '" . ((int) $now - WS_SCHEDULED_LOCK) . "'" . ws_scheduled_running_only() . ws_scheduled_creator_enabled_only();
}

/**
 * The queued starts whose time has come, for the same two.
 *
 * @param int $now
 * @return string SQL
 */
function ws_scheduled_queue_due_where($now)
{
    return "status = 'waiting' AND due_at <= '" . (int) $now . "'" . ws_scheduled_queue_running_only();
}

/**
 * Is something due? Indexed reads, for ws_sync to tell an open screen to
 * start a run, and for the general job. With the Workspace off only what
 * flows run is asked about (ws_scheduled_running_only()).
 *
 * @return bool
 */
function ws_scheduled_due()
{
    $workspace = ws_enabled();

    // Events from the site waiting to be taken (watch.php): the channels
    // that watch a record hear about them even where nothing is scheduled.
    if (function_exists('ws_events_due') && ws_events_due()) {
        return true;
    }

    // A deadline of an approval request, a read receipt to remind about
    // (approvals.php, acks.php): one indexed row each, run below.
    if ($workspace && ((function_exists('ws_approvals_due') && ws_approvals_due()) || (function_exists('ws_acks_due') && ws_acks_due()))) {
        return true;
    }

    // A box of a flow's run that is ready, waits past its next look or
    // stopped half way (flow_runs.php).
    if (function_exists('ws_flow_due') && ws_flow_due()) {
        return true;
    }

    if (!ws_scheduled_ready()) {
        return false;
    }

    $now = time();

    if (db_value("SELECT id FROM ws_scheduled_actions
        WHERE " . ws_scheduled_due_where($now) . " LIMIT 1")) {
        return true;
    }

    return ws_scheduled_chains_ready()
        && (bool) db_value("SELECT id FROM ws_scheduled_queue WHERE " . ws_scheduled_queue_due_where($now) . " LIMIT 1");
}

/**
 * Runs the scheduled actions whose time has come, and then the ones other
 * actions started, a few at a time. The starts are read after the timed
 * runs, so a chain whose next step waits for nothing goes on in the same
 * run. The runs of the flows are carried on first (flow_runs.php), within
 * the time the caller gives them.
 *
 * Flows run at every site, the Workspace on or off (pg_flows_enabled()).
 * With it off the run is theirs alone: their anchors' times and starts, the
 * events they wait for and their boxes. The Workspace's own parts wait for
 * it to be switched on again: converting the scheduled actions, the lines
 * in watching channels, approval deadlines, read receipts, the scheduled
 * actions and messages that are no flow.
 *
 * @param int $limit
 * @param int $flow_budget seconds after which no box of a flow starts: 0 for
 *                         a screen's (WS_FLOW_BUDGET_TICK), WS_FLOW_BUDGET_JOB
 *                         in a job
 * @return array ran, skipped, failed
 */
function ws_scheduled_run($limit = WS_SCHEDULED_BATCH, $flow_budget = 0)
{
    $result = array('ran' => 0, 'skipped' => 0, 'failed' => 0);
    $workspace = ws_enabled();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_convert.php');

    // Scheduled actions not yet converted into flows become flows first
    // (scheduled_convert.php), so they run below as converted anchors.
    if ($workspace) {
        ws_scheduled_convert_due();
    }

    // What happened on the site since the last run: the actions it starts
    // are queued and read below, the channels watching its records are told
    // (watch.php).
    if (function_exists('ws_events_process')) {
        ws_events_process();
    }

    // Approval requests whose deadline passed or is a day away, and read
    // receipts a day old (approvals.php, acks.php).
    if ($workspace && function_exists('ws_approvals_run')) {
        ws_approvals_run();
    }

    if ($workspace && function_exists('ws_acks_run')) {
        ws_acks_run();
    }

    // What the Site keeper's quiet hours held and no longer do, and the look
    // at its permission.
    if ($workspace) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
        ws_keeper_held_apply(time());
        ws_keeper_cut_take_up(time());
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_look.php');
        ws_keeper_rights_look_tell(time());
    }

    // The boxes of the flows' runs that are due, the ones the events above
    // woke among them (flow_runs.php).
    if (function_exists('ws_flow_advance')) {
        ws_flow_advance(((int) $flow_budget > 0) ? (int) $flow_budget : WS_FLOW_BUDGET_TICK);
    }

    if (!ws_scheduled_ready()) {
        return $result;
    }

    $now = time();
    $left = max(1, (int) $limit);

    foreach ((array) db_values("SELECT id FROM ws_scheduled_actions
        WHERE " . ws_scheduled_due_where($now) . "
        ORDER BY next_run_at LIMIT " . $left) as $id) {

        $status = ws_scheduled_execute((int) $id, false);

        if (isset($result[$status])) {
            $result[$status]++;
            $left--;
        }
    }

    if (!ws_scheduled_chains_ready()) {
        return $result;
    }

    // A start that was taken by a request that died is taken again.
    db("UPDATE ws_scheduled_queue SET status = 'waiting' WHERE status = 'taken' AND taken_at < '" . ($now - WS_SCHEDULED_LOCK) . "'");

    // Round by round: a start written by this run with no wait is read in
    // the next round, as long as the batch has room.
    for ($round = 0; ($round < WS_SCHEDULED_CHAIN_DEPTH) && ($left > 0); $round++) {
        $queue = (array) db_items("SELECT * FROM ws_scheduled_queue WHERE " . ws_scheduled_queue_due_where(time()) . " ORDER BY due_at, id LIMIT " . max(1, $left));

        if (empty($queue)) {
            break;
        }

        foreach ($queue as $item) {
            $status = ws_scheduled_queue_take($item);

            if (isset($result[$status])) {
                $result[$status]++;
                $left--;
            }
        }
    }

    return $result;
}

/**
 * The key a flow is started under by a start waiting in the queue: the row's
 * number and the second it was written, the same however often the row is
 * taken (ws_flow_runs.start_key is unique per flow). The number alone may
 * come again once the table was emptied. An event's start gets none: its key
 * is the event's (ws_flow_anchor_start()). Pure.
 *
 * @param array $item a ws_scheduled_queue row
 * @return string '' for an event's start
 */
function ws_scheduled_queue_start_key($item)
{
    $carried = json_decode((string) ($item['context'] ?? ''), true);

    if (is_array($carried) && ((string) ($carried['event'] ?? '') !== '')) {
        return '';
    }

    return 'queue:' . (int) $item['id'] . '-' . (int) $item['created_at'];
}

/**
 * What a start in the queue carries, with the run it began and whether that
 * run was a flow's anchor: an action may be converted into a flow before its
 * row is taken again. Pure.
 *
 * @param string|null $context ws_scheduled_queue.context
 * @param int         $run_id  ws_scheduled_runs id
 * @param bool        $anchor  the run starts a flow
 * @return string '' when the column (TEXT, 65535 bytes) cannot hold it
 */
function ws_scheduled_queue_context_with_run($context, $run_id, $anchor)
{
    $carried = json_decode((string) $context, true);
    $carried = is_array($carried) ? $carried : array();
    $carried['run_id'] = (int) $run_id;
    $carried['run_anchor'] = $anchor ? 1 : 0;
    $text = json_encode($carried, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return (is_string($text) && (strlen($text) <= 65535)) ? $text : '';
}

/**
 * Writes the run a start began on its row in the queue, before the run does
 * anything: a row taken again after its request died knows by it what was
 * begun (ws_scheduled_queue_again()).
 *
 * @param int  $queue_id ws_scheduled_queue id
 * @param int  $run_id   ws_scheduled_runs id
 * @param bool $anchor   the run starts a flow
 */
function ws_scheduled_queue_began($queue_id, $run_id, $anchor)
{
    if (((int) $queue_id <= 0) || !ws_scheduled_join_ready()) {
        return;
    }

    $context = ws_scheduled_queue_context_with_run(db_value("SELECT context FROM ws_scheduled_queue WHERE id = '" . (int) $queue_id . "'"), $run_id, $anchor);

    if ($context !== '') {
        db("UPDATE ws_scheduled_queue SET context = '" . e($context) . "' WHERE id = '" . (int) $queue_id . "'");
    }
}

/**
 * What a start taken from the queue does, by the run it began when it was
 * taken before. A run that ended is not repeated: only the row was left
 * open. A flow's anchor goes on with its run, since the start key finds the
 * flow run already started. An action that stopped half way may have posted
 * or sent already, so it is not tried again, as a flow's box is not
 * (ws_flow_stale_action()). Pure.
 *
 * @param array|null $run    id, finished_at; null when none was begun
 * @param bool       $anchor the run was begun to start a flow
 * @return string run | resume | done | stopped
 */
function ws_scheduled_queue_again($run, $anchor)
{
    if (!is_array($run)) {
        return 'run';
    }

    if ((int) $run['finished_at'] > 0) {
        return 'done';
    }

    return $anchor ? 'resume' : 'stopped';
}

/**
 * Ends the run of an action whose request died half way: failed, told as
 * any failed run is.
 *
 * @param array $row the action, decoded
 * @param array $run ws_scheduled_runs row: id, started_at
 */
function ws_scheduled_queue_stopped($row, $run)
{
    $now = time();
    $steps = ws_scheduled_stopped_steps();

    ws_scheduled_run_end($run['id'], 'failed', $steps, 0, $now);
    db("UPDATE ws_scheduled_actions SET last_run_at = '" . $now . "', run_count = run_count + 1,
            running_at = IF(running_at = '" . (int) $run['started_at'] . "', 0, running_at)
        WHERE id = '" . (int) $row['id'] . "'");

    ws_scheduled_report($row, 'failed', $steps, ws_scheduled_run_news($row, $run['id'], 'failed', false));
}

/**
 * What the run of an action that stopped half way says. The same rule as a
 * flow's box (ws_flow_stale_action()).
 *
 * @return array[] steps
 */
function ws_scheduled_stopped_steps()
{
    return array(array('step' => 'action', 'ok' => false, 'text' => lang('The action stopped half way and may have done its work, so it was not tried again.')));
}

/**
 * What the run begun under a claim nobody let go of means for the row, which
 * has no queue row to remember it when it is carried out at its own time or
 * by hand. A run that carried out the row's time is not repeated: ended, only
 * the row was not closed; open, it may have posted or sent already. One begun
 * by hand before the time of a row that repeats, or of a row with no time of
 * its own, is told as stopped and the row is carried out. Pure.
 *
 * @param array|null $run ws_scheduled_runs row: started_at, finished_at; null when none was begun
 * @param array      $row the action, decoded
 * @return string run | aside | done | stopped
 */
function ws_scheduled_left_behind($run, $row)
{
    if (!is_array($run)) {
        return 'run';
    }

    $ended = (int) $run['finished_at'] > 0;
    $rule = ws_scheduled_time_rule($row);
    $due = (int) ($row['next_run_at'] ?? 0);

    if (!$rule || ((($rule['repeat'] ?? 'none') !== 'none') && (($due <= 0) || ((int) $run['started_at'] < $due)))) {
        return $ended ? 'run' : 'aside';
    }

    return $ended ? 'done' : 'stopped';
}

/**
 * Closes what a request that died left of an action or a scheduled message,
 * so that it is not done a second time (ws_scheduled_left_behind()). A run
 * is begun in the second its row is claimed, so running_at names it: this
 * is asked before a new claim writes over it. The run is closed first and
 * the row after it, in one write that matches the old claim: of two requests
 * one tells how it went, and one that dies in between leaves the claim to be
 * read again.
 *
 * A flow's anchor is left out, its start key finds the flow run already
 * started, and so is a run another action's chain began, which its row in
 * the queue closes (ws_scheduled_queue_again()).
 *
 * @param int $id
 * @return string|null null when the row may be carried out; ran | skipped | failed,
 *                     how the run that was begun went; '' when another request closed it
 */
function ws_scheduled_settle($id)
{
    $row = ws_scheduled($id);
    $claimed = (int) ($row['running_at'] ?? 0);
    $now = time();

    if (!$row || ($claimed <= 0) || ($claimed >= $now - WS_SCHEDULED_LOCK) || ((int) ($row['flow_id'] ?? 0) > 0)
        || !in_array((string) $row['status'], array('active', 'paused', 'failed'), true)) {
        return null;
    }

    $run = db_item("SELECT * FROM ws_scheduled_runs WHERE action_id = '" . (int) $row['id'] . "' AND started_at = '" . $claimed . "'
        ORDER BY (finished_at = 0) DESC, id DESC LIMIT 1");

    if (!is_array($run) || ((int) ($run['source_action_id'] ?? 0) > 0)) {
        return null;
    }

    $left = ws_scheduled_left_behind($run, $row);
    $message = (string) ($row['kind'] ?? 'action') === 'message';

    if ($left === 'aside') {
        ws_scheduled_queue_stopped($row, $run);
    }

    if (($left === 'aside') || ($left === 'run')) {
        return null;
    }

    // A message can be looked for: found in its channel, it was posted.
    $posted = ($message && ($left === 'stopped')) ? ws_scheduled_message_found($row, $run) : 0;

    if ($posted > 0) {
        $status = 'done';
        $steps = array(array('step' => 'action', 'ok' => true, 'text' => ''));
        ws_scheduled_run_end($run['id'], $status, $steps, $posted, $now);
    } elseif ($left === 'stopped') {
        $status = 'failed';
        $steps = ws_scheduled_stopped_steps();
        ws_scheduled_run_end($run['id'], $status, $steps, 0, $now);
    } else {
        $status = (string) $run['status'];
        $steps = json_decode((string) $run['detail'], true);
        $steps = is_array($steps) ? $steps : array();
    }

    if ($message) {
        $closed = ($status === 'failed') ? ws_scheduled_message_failed($row, ws_scheduled_run_summary(array('detail' => json_encode($steps))))
            : ws_scheduled_message_posted($row);
    } else {
        // One paused since then stays paused.
        list($new_status, $next) = ws_scheduled_next_state($row, $status, $now, !empty($run['by_hand']) || ($row['status'] === 'paused'), false);
        db(ws_scheduled_finish_sql($row, $new_status, $next, $now) . " AND running_at = '" . $claimed . "'");
        $closed = mysqli_affected_rows(db::$con) === 1;

        if ($closed) {
            ws_scheduled_report($row, $status, $steps, ws_scheduled_run_news($row, $run['id'], $status, !empty($run['by_hand'])));
        }
    }

    if (!$closed) {
        return '';
    }

    return ($status === 'done') ? 'ran' : $status;
}

/**
 * Takes one start from the queue and runs its action. A paused or finished
 * action does not run, and its history says that a chain reached it; one
 * that is running already is tried again half a minute later. A row taken
 * before by a request that died does not do its work a second time
 * (ws_scheduled_queue_again()). Somebody who joined waits for their turn
 * when the hour is full (ws_starts_turn()).
 *
 * @param array $item a ws_scheduled_queue row
 * @return string ran | skipped | failed | ''
 */
function ws_scheduled_queue_take($item)
{
    db("UPDATE ws_scheduled_queue SET status = 'taken', taken_at = '" . time() . "' WHERE id = '" . (int) $item['id'] . "' AND status = 'waiting'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return '';
    }

    $target = ws_scheduled((int) $item['action_id']);
    $joined = ws_starts_row_waits($item);
    $context = array(
        'trigger'          => true,
        'depth'            => (int) $item['depth'],
        'source_action_id' => (int) $item['source_action_id'],
        'source_run_id'    => (int) $item['source_run_id'],
        'queue_id'         => (int) $item['id'],
        'start_key'        => ws_scheduled_queue_start_key($item),
    );

    // A start a join wrote: who joined, and where.
    $carried = json_decode((string) ($item['context'] ?? ''), true);

    if (is_array($carried)) {
        $context['newcomer'] = (int) ($carried['newcomer'] ?? 0);
        $context['join_channel_id'] = (int) ($carried['channel_id'] ?? 0);

        // A start an event wrote (watch.php): what happened, to what.
        if ((string) ($carried['event'] ?? '') !== '') {
            $context['event'] = (string) $carried['event'];
            $context['event_payload'] = is_array($carried['payload'] ?? null) ? $carried['payload'] : array();
            $context['event_id'] = (int) ($carried['event_id'] ?? 0);
        }
    }

    // Taken before, by a request that died: the run it began.
    $begun = (is_array($carried) && ((int) ($carried['run_id'] ?? 0) > 0))
        ? db_item("SELECT id, started_at, finished_at FROM ws_scheduled_runs WHERE id = '" . (int) $carried['run_id'] . "' AND action_id = '" . (int) $item['action_id'] . "'") : null;
    $again = $target ? ws_scheduled_queue_again($begun, is_array($carried) && !empty($carried['run_anchor'])) : 'run';

    if (($again === 'done') || ($again === 'stopped')) {
        if ($again === 'stopped') {
            ws_scheduled_queue_stopped($target, $begun);
        }

        db("UPDATE ws_scheduled_queue SET status = 'done' WHERE id = '" . (int) $item['id'] . "'");

        return ($again === 'stopped') ? 'failed' : '';
    }

    if ($again === 'resume') {
        $context['run_id'] = (int) $begun['id'];
    }

    // A duty of the Site keeper takes no start by event while it works: one
    // is kept (site_keeper_wakes.php).
    if ($target && ((int) $target['created_by'] === PG_SITE_KEEPER_ID) && ($target['status'] === 'active') && !is_array($begun)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');

        $flow = ws_flow((int) $target['flow_id']);

        if ($flow && ws_site_keeper_start_kept($item, $target, ws_site_keeper_start_until($flow, time()), time())) {
            return '';
        }
    }

    // Asked with the row taken, so two runs at once do not both use the last
    // start of the hour. A row that began its run is past its turn.
    if ($joined && !is_array($begun)) {
        $turn = ws_starts_turn($item, $target, $carried);

        if ($turn === 'drop') {
            db("UPDATE ws_scheduled_queue SET status = 'dropped' WHERE id = '" . (int) $item['id'] . "'");
        }

        if ($turn !== 'run') {
            return '';
        }
    }

    if (!$target || ($target['status'] !== 'active')) {
        // An event's start that finds the action paused leaves no trace: nobody chained
        // it, and a busy channel would fill its history with skips.
        if ($target && ((int) $item['source_action_id'] > 0)) {
            ws_scheduled_record_run($target, 'skipped', array(array('step' => 'rules', 'ok' => false, 'text' => lang(array(
                'string' => '{var:1} started it, but it is not set to run ({var:2}).',
                'vars'   => array(ws_scheduled_name($item['source_action_id']), ws_scheduled_states()[$target['status']] ?? $target['status']),
            )))), $context, 0, time());
        }

        db("UPDATE ws_scheduled_queue SET status = 'dropped' WHERE id = '" . (int) $item['id'] . "'");

        return $target ? 'skipped' : '';
    }

    $status = ws_scheduled_execute((int) $target['id'], false, $context);

    if ($status === '') {
        db("UPDATE ws_scheduled_queue SET status = 'waiting', due_at = '" . (time() + 30) . "' WHERE id = '" . (int) $item['id'] . "'");

        // Those who joined later do not go ahead.
        if ($joined) {
            ws_starts_put_off($item['action_id'], time() + 30);
        }

        return '';
    }

    db("UPDATE ws_scheduled_queue SET status = 'done' WHERE id = '" . (int) $item['id'] . "'");

    return $status;
}

/**
 * Keeps a run.
 *
 * @param array  $row
 * @param string $status done | skipped | failed
 * @param array  $steps
 * @param array  $context trigger, depth, source_action_id, source_run_id, by_hand
 * @param int    $message_id
 * @param int    $started
 * @param bool   $open  the run only begins (ws_scheduled_run_end() ends it)
 * @return int the run's id
 */
function ws_scheduled_record_run($row, $status, $steps, $context, $message_id, $started, $open = false)
{
    $chains = ws_scheduled_chains_ready();

    db("INSERT INTO ws_scheduled_runs (action_id, started_at, finished_at, status, detail, message_id, by_hand"
        . ($chains ? ', source_action_id, source_run_id, depth' : '') . ")
        VALUES ('" . (int) $row['id'] . "', '" . (int) $started . "', '" . ($open ? 0 : time()) . "', '" . e($status) . "',
            '" . e(json_encode($steps, JSON_UNESCAPED_UNICODE)) . "', '" . (int) $message_id . "', '" . (!empty($context['by_hand']) ? 1 : 0) . "'"
            . ($chains ? ", '" . (int) ($context['source_action_id'] ?? 0) . "', '" . (int) ($context['source_run_id'] ?? 0) . "', '" . min(255, (int) ($context['depth'] ?? 0)) . "'" : '') . ")");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Ends a run that was written open.
 *
 * @param int    $run_id
 * @param string $status done | skipped | failed
 * @param array  $steps
 * @param int    $message_id
 * @param int    $finished
 */
function ws_scheduled_run_end($run_id, $status, $steps, $message_id, $finished)
{
    db("UPDATE ws_scheduled_runs SET finished_at = '" . (int) $finished . "', status = '" . e($status) . "',
            detail = '" . e(json_encode($steps, JSON_UNESCAPED_UNICODE)) . "', message_id = '" . (int) $message_id . "'
        WHERE id = '" . (int) $run_id . "'");
}

/**
 * Runs one scheduled action now: on its time, by hand from its card, or
 * started by another one.
 *
 * Claimed first, so two requests that meet cannot both run it; what a
 * request that died left is closed before that (ws_scheduled_settle()), and
 * a start from the queue then waits for its next turn. The rules
 * are checked with its creator's rights as they are now, then the action,
 * then each follow-up whose outcome matches how the action went. What
 * happened is kept as a run, said in the channel it was written in when it
 * is news (the first run, a run that went otherwise than the one before, or
 * an action that runs once), and - when it newly failed - sent to its
 * creator's inbox.
 *
 * @param int   $id
 * @param bool  $by_hand run at once, whatever its time
 * @param array $context approved (a person's press on what it asked for, scheduled_ask.php); trigger, depth, source_action_id, source_run_id (a start from a chain); start_key (a flow's anchor run now from its canvas, or started from the queue); queue_id (the queue row it was taken from), run_id (the run that row began before)
 * @return string ran | skipped | failed | '' (not run: somebody else has it)
 */
function ws_scheduled_execute($id, $by_hand = false, $context = array())
{
    $now = time();
    $triggered = !empty($context['trigger']);

    // The press on the request it left (ws_scheduled_asked_settled()).
    $approved = !empty($context['approved']);

    if ($approved) {
        $claim = " AND status IN ('active', 'paused', 'failed', 'done')";
    } elseif ($by_hand) {
        $claim = " AND status IN ('active', 'paused', 'failed')";
    } elseif ($triggered) {
        $claim = " AND status = 'active'";
    } else {
        $claim = " AND status = 'active' AND next_run_at > 0 AND next_run_at <= '" . $now . "'";
    }

    $left = ws_scheduled_settle($id);

    if ($left !== null) {
        return $triggered ? '' : $left;
    }

    db("UPDATE ws_scheduled_actions SET running_at = '" . $now . "'
        WHERE id = '" . (int) $id . "' AND running_at < '" . ($now - WS_SCHEDULED_LOCK) . "'" . $claim);

    if (mysqli_affected_rows(db::$con) !== 1) {
        return '';
    }

    $row = ws_scheduled($id);

    if (!$row) {
        return '';
    }

    // A message written in the writing box and scheduled: posted, kept in
    // the log, gone (scheduled_messages.php).
    if ((string) ($row['kind'] ?? 'action') === 'message') {
        return ws_scheduled_message_run($row, $by_hand);
    }

    $context['by_hand'] = $by_hand;
    $context['depth'] = (int) ($context['depth'] ?? 0);
    $steps = array();
    $status = 'done';
    $posted = 0;
    $flow_run = 0;
    $waits = false;
    $viewer = ws_change_viewer_for_id($row['created_by']);

    // What placeholders and follow-ups read: this action, and the run that
    // started it.
    $fill = array('row' => $row, 'viewer' => $viewer, 'depth' => $context['depth'], 'source' => '', 'source_result' => '');

    if ($triggered && ((int) ($context['source_action_id'] ?? 0) > 0)) {
        $fill['source'] = ws_scheduled_unquote(ws_scheduled_name($context['source_action_id']));
        $source_run = ((int) ($context['source_run_id'] ?? 0) > 0) ? db_item("SELECT status, detail FROM ws_scheduled_runs WHERE id = '" . (int) $context['source_run_id'] . "'") : null;
        $fill['source_result'] = is_array($source_run) ? ws_scheduled_run_summary($source_run, true) : '';
        $steps[] = array('step' => 'source', 'ok' => true, 'text' => lang(array('string' => 'started by {var:1}', 'vars' => ws_scheduled_name($context['source_action_id']))));
    }

    if ($triggered && ((int) ($context['newcomer'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
        $fill['newcomer'] = (int) $context['newcomer'];
        $fill['join_channel_id'] = (int) ($context['join_channel_id'] ?? 0);
        $steps[] = array('step' => 'source', 'ok' => true, 'text' => lang(array('string' => '{var:1} joined {var:2}', 'vars' => array(
            ws_person_name($fill['newcomer']), ws_channel_filled($viewer, $fill['join_channel_id'])))));
    }

    if ($triggered && ((string) ($context['event'] ?? '') !== '')) {
        $fill['event'] = (string) $context['event'];
        $fill['event_payload'] = (array) ($context['event_payload'] ?? array());
        $info = function_exists('ws_events_catalog') ? (ws_events_catalog()[$fill['event']] ?? null) : null;
        $steps[] = array('step' => 'source', 'ok' => true, 'text' => $info ? (string) $info['label'] : $fill['event']);
    }

    // The run is written first, so a start it hands on can name it, and its
    // row in the queue is told. It is written open: one that reads as ended
    // would not be carried out again (ws_scheduled_queue_again(),
    // ws_scheduled_settle()). A row taken again goes on with its run.
    $resumed = (int) ($context['run_id'] ?? 0) > 0;
    $run_id = $resumed ? (int) $context['run_id'] : ws_scheduled_record_run($row, 'done', array(), $context, 0, $now, true);

    if (!$resumed) {
        ws_scheduled_queue_began((int) ($context['queue_id'] ?? 0), $run_id, (int) ($row['flow_id'] ?? 0) > 0);
    }

    $fill['run_id'] = $run_id;

    // A workspace event this run causes starts the actions waiting for it
    // one step further down this chain (watch.php).
    if (function_exists('ws_event_depth')) {
        ws_event_depth($context['depth']);
    }

    // A flow's anchor also runs for a role-3 member's own flow
    // (flow_member.php); a scheduled action is staff's alone.
    $anchor = ((int) ($row['flow_id'] ?? 0) > 0) && function_exists('ws_flow_builder');

    // Nothing runs in a disabled account's name: skipped, its status and
    // time kept, so enabling the account carries it on.
    $held = ws_scheduled_creator_disabled($row);

    if ($held) {
        $status = 'skipped';
        $steps[] = array('step' => 'rules', 'ok' => false, 'text' => lang('The one who wrote it is no longer on the staff.'));
    } elseif (!is_array($viewer) || !($anchor ? ws_flow_builder($viewer) : ws_can_schedule($viewer))) {
        $status = 'failed';
        $steps[] = array('step' => 'rules', 'ok' => false, 'text' => lang('The one who wrote it is no longer on the staff.'));
    } else {
        $hold = ws_scheduled_rules_hold($viewer, $approved ? ws_scheduled_rules_at_press($row['rules']) : $row['rules'], $approved ? ws_scheduled_before_asking($row) : $row);
        $outcome = 'done';

        if (!$hold['ok']) {
            $status = 'skipped';
            $outcome = 'skipped';
            $steps[] = array('step' => 'rules', 'ok' => false, 'text' => $hold['reason']);
            $fill['result'] = $hold['reason'];
        } else {
            // A flow's anchor starts a run of its flow (flow_anchors.php);
            // it is no step a scheduled action takes. A Run now on the
            // canvas names the run's start key (ws_flow_run_now()).
            $done = (((int) ($row['flow_id'] ?? 0) > 0) && function_exists('ws_flow_anchor_start'))
                ? ws_flow_anchor_start($viewer, $row, $fill + array('by_hand' => $by_hand, 'by_user' => (int) ($context['by_user'] ?? 0), 'told' => (string) ($context['told'] ?? ''), 'start_key' => (string) ($context['start_key'] ?? '')))
                : ws_scheduled_do_or_ask($viewer, $row, $row['action'], $fill, -1, $approved);
            $flow_run = (int) ($done['run_id'] ?? 0);
            $steps[] = array('step' => 'action', 'ok' => $done['ok'], 'text' => $done['text']) + array_intersect_key($done, array('own' => 1));
            $posted = (int) $done['message_id'];
            $outcome = $done['ok'] ? 'done' : 'failed';
            // What the write had to say goes into no message (`own`).
            $fill['result'] = $done['own'] ?? $done['text'];
            $waits = !empty($done['waits']);

            if (!$done['ok']) {
                $status = 'failed';
            } elseif ($waits) {
                $status = 'skipped';
            } elseif (ws_scheduled_flow_run_left($flow_run)) {
                $status = 'skipped';
                $outcome = 'skipped';
            }
        }

        $fill['status'] = ws_scheduled_run_label($outcome);

        // The follow-ups whose outcome matches, in their order. One that
        // fails after an action that went well makes the run a failure. An
        // action that waits for a person has no outcome yet: they follow the
        // press.
        foreach ($waits ? array() : array_values((array) $row['follow']) as $place => $item) {
            $on = (string) ($item['on'] ?? 'done');

            if (($on !== 'always') && ($on !== $outcome)) {
                continue;
            }

            $then = ws_scheduled_do_or_ask($viewer, $row, $item['do'], $fill, $place, false);
            $steps[] = array('step' => 'follow', 'ok' => $then['ok'], 'text' => $then['text']) + array_intersect_key($then, array('own' => 1));

            if (!$then['ok'] && ($status === 'done')) {
                $status = 'failed';
            }

            if (!$posted) {
                $posted = (int) $then['message_id'];
            }
        }
    }

    if (function_exists('ws_event_depth')) {
        ws_event_depth(-1);
    }

    $finished = time();

    ws_scheduled_run_end($run_id, $status, $steps, $posted, $finished);

    list($new_status, $next) = $held ? ws_scheduled_held_finish($row) : ws_scheduled_next_state($row, $status, $finished, $by_hand, $triggered);

    db(ws_scheduled_finish_sql($row, $new_status, $next, $finished));

    // A converted anchor that started its flow tells how it went once the
    // flow's run ends (ws_flow_anchor_run_ended()), and so does one taken
    // again whose flow was started already.
    if ((($flow_run === 0) && !($resumed && ($status === 'done'))) || !ws_scheduled_anchor_converted($row)) {
        ws_scheduled_report($row, $status, $steps, !$waits && ws_scheduled_run_news($row, $run_id, $status, $by_hand));
    }

    return ($status === 'done') ? 'ran' : $status;
}

/**
 * Did the flow run an anchor just started leave its flow already? What it
 * leaves on happened while the start waited in the queue
 * (ws_flow_leave_before_start()): none of its boxes worked, so the action's
 * run reads as skipped, as it does when a run leaves later
 * (ws_flow_anchor_run_status()).
 *
 * @param int $flow_run ws_flow_runs id, 0 for none
 * @return bool
 */
function ws_scheduled_flow_run_left($flow_run)
{
    return ((int) $flow_run > 0) && ((int) db_value("SELECT id FROM ws_flow_runs WHERE id = '" . (int) $flow_run . "' AND status = 'left'") > 0);
}

/**
 * What an action waits for after a run: the rule's next time from now for
 * one that repeats. Pure but for the rule's own reads.
 *
 * @param array  $row       the action as the run read it, decoded
 * @param string $status    done | skipped | failed
 * @param int    $finished
 * @param bool   $by_hand
 * @param bool   $triggered started by a row of the queue
 * @return array array(status, next_run_at)
 */
function ws_scheduled_next_state($row, $status, $finished, $by_hand, $triggered)
{
    // A start from a chain leaves the action's own time as it was; one with
    // no time of its own waits for the next start.
    if ($triggered || ws_scheduled_trigger_only($row)) {
        return array(((string) $row['status'] === 'failed') ? 'active' : (string) $row['status'], (int) $row['next_run_at']);
    }

    $rule = ws_scheduled_time_rule($row);

    // A single run is over once it ran, by hand too: running it early is
    // running it instead.
    if (!$rule || (($rule['repeat'] ?? 'none') === 'none')) {
        return array(($status === 'failed') ? 'failed' : 'done', 0);
    }

    // One that repeats goes on from its next time, and one paused and run by
    // hand stays paused.
    $next = ws_scheduled_next_run($rule, $finished);

    if ($by_hand && ((string) $row['status'] === 'paused')) {
        return array('paused', $next);
    }

    return array(($next > 0) ? 'active' : (($status === 'failed') ? 'failed' : 'done'), $next);
}

/**
 * The write that ends a run: the action's next status and time, worked out
 * from the row the run read, and the run counted. A Pause or Cancel pressed
 * while it ran, or a flow switched off or published again in that time,
 * wrote the row as well: the status and the next time are the run's only
 * while the row still has the status and change time it read, so that
 * write is kept. Pure.
 *
 * @param array  $row        the action as the run read it: id, status, updated_at
 * @param string $new_status active | paused | done | failed
 * @param int    $next       the next time, 0 for none
 * @param int    $finished
 * @return string
 */
function ws_scheduled_finish_sql($row, $new_status, $next, $finished)
{
    $states = array('active', 'paused', 'done', 'failed', 'cancelled');
    $read = in_array((string) ($row['status'] ?? ''), $states, true) ? (string) $row['status'] : '';
    $unchanged = "(status = '" . $read . "' AND updated_at = '" . (int) ($row['updated_at'] ?? 0) . "')";
    $status = in_array((string) $new_status, $states, true) ? "'" . $new_status . "'" : 'status';

    // MySQL sets the columns from left to right: the next time is compared
    // with the status before the status is written.
    return "UPDATE ws_scheduled_actions SET next_run_at = IF(" . $unchanged . ", '" . max(0, (int) $next) . "', next_run_at),
            status = IF(" . $unchanged . ", " . $status . ", status),
            last_run_at = '" . (int) $finished . "', run_count = run_count + 1, running_at = 0
        WHERE id = '" . (int) $row['id'] . "'";
}

/**
 * Is a run of an action news? A first run, an outcome other than the last
 * one, a single action or a run by hand: a check every five minutes that
 * keeps going well is not, and nor is a greeting that went well for the
 * next newcomer.
 *
 * @param array  $row     the action, decoded
 * @param int    $run_id  its ws_scheduled_runs row
 * @param string $status  done | skipped | failed
 * @param bool   $by_hand
 * @return bool
 */
function ws_scheduled_run_news($row, $run_id, $status, $by_hand)
{
    $previous = db_value("SELECT status FROM ws_scheduled_runs WHERE action_id = '" . (int) $row['id'] . "' AND id < '" . (int) $run_id . "' AND finished_at > 0 ORDER BY id DESC LIMIT 1");
    $rule = ws_scheduled_time_rule($row);
    $repeats = $rule && (($rule['repeat'] ?? 'none') !== 'none');
    $event = ws_scheduled_event_rule($row);
    $every_time = $repeats || ($event && in_array($event['type'], array('join', 'event'), true));

    return !$every_time || ($previous === null) || ($previous === false) || ((string) $previous !== $status) || $by_hand;
}

/**
 * Tells the channel an action was written in how its run went, under its
 * card, and its creator when it failed.
 *
 * @param array  $row
 * @param string $status done | skipped | failed
 * @param array  $steps
 * @param bool   $news   written in the channel and to the creator
 */
function ws_scheduled_report($row, $status, $steps, $news = true)
{
    // A flow's hidden anchor has no card or channel: the flow's runs say how
    // it went. Only a start that did not happen is written to the Site Log.
    if (ws_scheduled_anchor_hidden($row)) {
        if ($status === 'failed') {
            $why = array();

            foreach ($steps as $step) {
                $why[] = (string) $step['text'];
            }

            log_activity(lang(array('string' => 'workspace flow “{var:1}” did not start on its own: {var:2}', 'vars' => array($row['name'], implode(' · ', $why)))), ws_person_name($row['created_by']));
        }

        return;
    }

    $lines = array();

    foreach ($steps as $step) {
        $lines[] = (string) $step['text'];
    }

    $sentence = array(
        'done'    => 'Scheduled action “{var:1}” ran: {var:2}',
        'skipped' => 'Scheduled action “{var:1}” was skipped: {var:2}',
        'failed'  => 'Scheduled action “{var:1}” failed: {var:2}',
    );

    if ($news && ((int) $row['channel_id'] > 0)) {
        ws_message_system((int) $row['channel_id'], lang(array('string' => $sentence[$status] ?? $sentence['done'], 'vars' => array($row['name'], implode(' · ', $lines)))));
    }

    if ((int) $row['message_id'] > 0) {
        ws_message_touch($row['message_id']);
    }

    if ($news && ($status === 'failed')) {
        ws_notify((int) $row['created_by'], 'scheduled_failed', array(
            'channel_id' => (int) $row['channel_id'],
            'message_id' => (int) $row['message_id'],
            'actor_id'   => 0,
        ));
    }

    if ($news) {
        log_activity(lang(array('string' => $sentence[$status] ?? $sentence['done'], 'vars' => array($row['name'], implode(' · ', $lines)))), ws_person_name($row['created_by']));
    }
}

/**
 * Do the conditions hold now? The time is why the run is happening; the
 * other rules are asked here.
 *
 * @param array $viewer the creator
 * @param array $rules
 * @param array $row    the action, for counts since its last run
 * @return array ok, reason
 */
function ws_scheduled_rules_hold($viewer, $rules, $row = array())
{
    foreach ((array) $rules as $rule) {
        switch ($rule['type'] ?? '') {

            // The creator has to be able to see the records of the event
            // still: a right taken away since stops the action.
            case 'event':
                $info = function_exists('ws_events_catalog') ? (ws_events_catalog()[$rule['event'] ?? ''] ?? null) : null;

                if (($info === null) || empty($viewer[$info['right']])) {
                    return array('ok' => false, 'reason' => lang('The one who wrote it may no longer see the records of this event.'));
                }

                break;

            case 'workday':
                $off = function_exists('ws_day_off') ? ws_day_off(date('Y-m-d')) : '';

                if ($off !== '') {
                    return array('ok' => false, 'reason' => lang(array('string' => 'Not a working day ({var:1}).', 'vars' => $off)));
                }

                break;

            case 'weekdays':
                if (!in_array((int) date('N'), array_map('intval', (array) ($rule['days'] ?? array())), true)) {
                    return array('ok' => false, 'reason' => lang(array('string' => 'Not one of its days ({var:1}).', 'vars' => ws_scheduled_days_text($rule['days'] ?? array()))));
                }

                break;

            case 'hours':
                $now = time();

                if (!ws_scheduled_hours_hold($rule['from'], $rule['to'], (int) date('G', $now) * 60 + (int) date('i', $now))) {
                    return array('ok' => false, 'reason' => lang(array('string' => 'Outside its hours ({var:1} – {var:2}).', 'vars' => array(ws_scheduled_clock_text($rule['from']), ws_scheduled_clock_text($rule['to'])))));
                }

                break;

            case 'metric':
                // An amount and its bound may be of two bases until the ERP's
                // records and the settings are through.
                if (in_array((string) $rule['metric'], ws_scheduled_money_metrics(), true) && pg_base_move_waits('erp')) {
                    return array('ok' => false, 'reason' => lang('The shop is moving to another base currency; amounts are compared again when it is complete.'));
                }

                $count = ws_scheduled_metric_value($viewer, $rule['metric'], (int) ($rule['param'] ?? 0), $row);

                if (!$count['ok']) {
                    return array('ok' => false, 'reason' => $count['error']);
                }

                if (!ws_scheduled_compare($count['value'], $rule['op'], (string) (int) $rule['value'], 'int')) {
                    return array('ok' => false, 'reason' => lang(array('string' => 'The condition did not hold: {var:1} (now {var:2}).', 'vars' => array(ws_scheduled_rule_text($viewer, $rule), $count['text']))));
                }

                break;

            case 'record':
                $types = ws_scheduled_record_types();
                $field = $types[$rule['record']]['fields'][$rule['field']] ?? null;
                $record = ws_scheduled_record($rule['record'], $rule['id']);

                if (($field === null) || ($record === null)) {
                    return array('ok' => false, 'reason' => lang(array('string' => 'The record the condition looks at is gone: {var:1}.', 'vars' => ws_scheduled_record_label($viewer, $rule['record'], $rule['id']))));
                }

                $current = ($rule['record'] === 'task') ? trim((string) ($record[$field[3]] ?? '')) : ws_change_current_value($field, $record);

                if (!ws_scheduled_compare($current, $rule['op'], $rule['value'], $field[0])) {
                    return array('ok' => false, 'reason' => lang(array('string' => 'The condition did not hold: {var:1}.', 'vars' => ws_scheduled_rule_text($viewer, $rule))));
                }

                break;
        }
    }

    return array('ok' => true, 'reason' => '');
}

/**
 * Is a minute of the day inside the hours of an "hours" rule? The start is
 * in, the end is out; a start later than the end runs past midnight (22:00
 * to 06:00 holds from 22:00 to 05:59). The clocks are compared as the form
 * writes them, "HH:MM", so a start equal to the end holds all day (the form
 * refuses one). Pure: the caller gives the clock.
 *
 * @param string $from   HH:MM
 * @param string $to     HH:MM
 * @param int    $minute minutes since midnight in the site's time zone, 0-1439
 * @return bool
 */
function ws_scheduled_hours_hold($from, $to, $minute)
{
    $minute = (((int) $minute % 1440) + 1440) % 1440;
    $clock = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    $from = (string) $from;
    $to = (string) $to;

    return ($from < $to)
        ? (($clock >= $from) && ($clock < $to))
        : (($clock >= $from) || ($clock < $to));
}

/**
 * One comparison of a rule. Texts are compared without case, the Turkish
 * capitals and dotted or dotless i folded alike (ws_fold()).
 *
 * @param mixed  $current what the record holds
 * @param string $operator
 * @param string $value    what the rule says
 * @param string $kind     the field's kind of value
 * @return bool
 */
function ws_scheduled_compare($current, $operator, $value, $kind)
{
    // A list (tracking numbers) is compared as the words it holds.
    if (is_array($current)) {
        $current = implode(', ', array_map('strval', $current));
    }

    if (is_bool($current)) {
        $current = $current ? '1' : '0';
        $value = in_array(mb_strtolower((string) $value), array('1', 'yes', 'true', 'evet', 'on'), true) ? '1' : '0';
    }

    $text = trim((string) $current);
    $empty = ($text === '') || ($text === '0000-00-00') || ($text === '0000-00-00 00:00:00') || ((($kind === 'money') || ($kind === 'int')) && ((int) $current === 0));

    switch ($operator) {
        case 'empty':
            return $empty;

        case 'not_empty':
            return !$empty;

        case 'contains':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            return ((string) $value !== '') && ws_text_contains($text, (string) $value);

        // A date, today or within so many days from today.
        case 'within':
            if ($empty) {
                return false;
            }

            $day = substr($text, 0, 10);

            return ($day >= date('Y-m-d')) && ($day <= date('Y-m-d', strtotime('+' . max(0, (int) $value) . ' days')));

        // A date before today.
        case 'overdue':
            return !$empty && (substr($text, 0, 10) < date('Y-m-d'));

        case 'gt':
        case 'gte':
        case 'lt':
        case 'lte':
            $a = is_numeric($current) ? (float) $current : $text;
            $b = is_numeric($value) ? (float) $value : (string) $value;

            switch ($operator) {
                case 'gt':
                    return $a > $b;

                case 'gte':
                    return $a >= $b;

                case 'lt':
                    return $a < $b;
            }

            return $a <= $b;

        case 'neq':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            return ws_fold($text) !== ws_fold(trim((string) $value));

        default:
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            return ws_fold($text) === ws_fold(trim((string) $value));
    }
}

// ─── Doing ──────────────────────────────────────────────────────────────

/**
 * Does one step of an action, or asks the person who set the action up to
 * approve it where it completes a submitted form (scheduled_ask.php).
 *
 * @param array $viewer   the creator
 * @param array $row
 * @param array $action
 * @param array $context  ws_scheduled_do()
 * @param int   $place    -1 for the action's own step, else the follow-up's place
 * @param bool  $approved that person has approved the step
 * @return array ws_scheduled_do(); waits where a person is asked
 */
function ws_scheduled_do_or_ask($viewer, $row, $action, $context, $place, $approved)
{
    if (!ws_scheduled_completes_form($action)) {
        return ws_scheduled_do($viewer, $row, $action, $context);
    }

    if ($approved) {
        return ws_scheduled_do($viewer, $row, array('approved' => true) + $action, $context);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_ask.php');

    return ws_scheduled_ask($viewer, $row, $action, $place);
}

/**
 * Does the action wait for a person's answer?
 *
 * @param array $row decoded
 * @return bool
 */
function ws_scheduled_waits($row)
{
    if (!ws_scheduled_completes_any($row)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_ask.php');

    return ws_scheduled_asked_open($row['id']) !== null;
}

/**
 * Whether a step of the action, its own or a follow-up, completes a
 * submitted form. Pure.
 *
 * @param array $row
 * @return bool
 */
function ws_scheduled_completes_any($row)
{
    foreach (array_merge(array((array) ($row['action'] ?? array())), array_column((array) ($row['follow'] ?? array()), 'do')) as $action) {
        if (ws_scheduled_completes_form($action)) {
            return true;
        }
    }

    return false;
}

/**
 * The conditions asked again when a person approves what an action asked for:
 * those about records and counts. Its days and hours say when it may run by
 * itself, and held when it asked. Pure.
 *
 * @param array $rules
 * @return array
 */
function ws_scheduled_rules_at_press($rules)
{
    return array_values(array_filter((array) $rules, function ($rule) {
        return !in_array($rule['type'] ?? '', array('workday', 'weekdays', 'hours'), true);
    }));
}

/**
 * The action with its last run read as the last one that did not only ask or
 * skip: a count "since the last run" would else begin at the asking.
 *
 * @param array $row
 * @return array
 */
function ws_scheduled_before_asking($row)
{
    return array('last_run_at' => (int) db_value("SELECT MAX(finished_at) FROM ws_scheduled_runs
        WHERE action_id = '" . (int) $row['id'] . "' AND status <> 'skipped' AND finished_at > 0
            AND started_at < '" . (int) $row['running_at'] . "'")) + $row;
}

/**
 * Does one action.
 *
 * @param array $viewer  the creator
 * @param array $row     the scheduled action
 * @param array $action
 * @param array $context what placeholders read (ws_scheduled_fill()), the run and its depth
 * @return array ok, text, message_id; task_id, channel_id where a task or a
 *               channel was opened; data: the values a flow's box gives the
 *               boxes after it (ws_step_result_data())
 */
function ws_scheduled_do($viewer, $row, $action, $context = array())
{
    $fail = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0);
    };

    $context['viewer'] = $viewer;
    $context['row'] = $row;

    switch ($action['type'] ?? '') {

        case 'post':
            $channel = ws_channel(((int) $action['channel_id'] === -1) ? (int) ($context['join_channel_id'] ?? 0) : (int) $action['channel_id']);

            if (!$channel) {
                return $fail(lang('The channel to write in is gone.'));
            }

            $body = mb_substr(ws_scheduled_fill((string) $action['body'], $context), 0, WS_MESSAGE_MAX);
            $sent = ws_message_send($viewer, $channel, $body, array('app_id' => 0, 'unattended' => true));

            if (!$sent['ok']) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
                return $fail(lang(array('string' => 'Could not write in {var:1}: {var:2}', 'vars' => array(ws_channel_said($viewer, $channel), $sent['error']))));
            }

            // A tag in it asks as in the flow owner's own message; the
            // agents' brakes hold a flow that answers its own wake.
            ws_message_ask_noted($viewer, $channel, $sent['message_id'], $body);

            return array('ok' => true, 'text' => lang(array('string' => 'written in #{var:1}', 'vars' => $channel['name'])), 'message_id' => (int) $sent['message_id']);

        case 'email':
            // A page body below is site HTML, not filled with {{values}},
            // and stays whole; a flow's box fills its ^^fields^^ as a
            // campaign does (flow_mail_campaign.php).
            $limits = ws_scheduled_text_limits();
            $fields = is_array($action['fields'] ?? null) ? $action['fields'] : array();
            $subject = ws_scheduled_fill_cut(ws_scheduled_fill((string) $action['subject'], $context), $limits['email_subject']);
            $format = 'plain_text';
            $body = ws_scheduled_fill_cut(ws_scheduled_fill((string) $action['body'], $context), $limits['email_body']);

            if ((int) $action['page_id'] > 0) {
                $page = db_item("SELECT page_id, page_name, page_title FROM page WHERE page_id = '" . (int) $action['page_id'] . "'");

                if (!is_array($page)) {
                    return $fail(lang('The page to send is gone.'));
                }

                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

                $data = is_array($action['data'] ?? null) ? $action['data'] : array();
                $marketing = !empty($action['marketing']);
                $drawn = ws_flow_mail_in_language($action, function () use ($page, $data) {
                    return pg_mail_page_drawn(function () use ($page, $data) {
                        return (string) get_page_content((int) $page['page_id'], '', '', 'preview', true, array('email_sent' => true) + (array) $data);
                    });
                });

                if ($drawn['error'] !== '') {
                    return $fail(lang(array('string' => 'The page to send could not be drawn: {var:1}', 'vars' => $drawn['error'])));
                }

                $body = $drawn['html'];
                $format = 'html';

                // A flow's page goes as a campaign's page: a base tag and
                // absolute addresses; marketing adds the ?t= codes and the
                // commercial footer.
                if (!empty($context['flow']['id'])) {
                    $body = ws_flow_mail_in_language($action, function () use ($marketing, $page, $body) {
                        return ws_flow_mail_page_html($body, $marketing, URL_SCHEME . HOSTNAME_SETTING, pg_mail_page_tracking_code((string) $page['page_name'], time()), HOSTNAME_SETTING,
                            pg_mail_organization(), URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/email_preferences.php?id=' . ws_flow_mail_preferences_placeholder());
                    });
                }

                if ($subject === '') {
                    $subject = ((string) ($page['page_title'] ?? '') !== '') ? (string) $page['page_title'] : pg_row_own_name((string) $page['page_name'], (int) $page['page_id']);
                }
            }

            if (!empty($fields)) {
                // The run keeps the subject, so a link is filled in the body
                // alone; a date reads in the language the mail is written in.
                $unless_named = (array) ($action['unless_named'] ?? array());
                list($subject, $body) = ws_flow_mail_in_language($action, function () use ($subject, $body, $fields, $format, $unless_named) {
                    return array(
                        replace_variables(array('content' => $subject, 'fields' => ws_flow_mail_subject_fields($fields), 'format' => 'plain_text')),
                        replace_variables(array('content' => pg_auto_campaign_unless_named($body, $format, $fields, $unless_named), 'fields' => $fields, 'format' => $format)),
                    );
                });
            }

            if ((string) ($action['withdrawal_url'] ?? '') !== '') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
                $withdrawal_url = (string) $action['withdrawal_url'];
                $body = pg_mail_body_ended($body, $format, ws_flow_mail_in_language($action, function () use ($withdrawal_url, $format) {
                    return pg_withdrawal_mail_line($withdrawal_url, $format);
                }));
            }

            // A flow's box hands its mail to the queue under the flow's id,
            // so Communication › Sends lists it with the flow as source.
            $flow_source = !empty($context['flow']['id']) ? 'flow:' . (int) $context['flow']['id'] : '';
            $sender = is_array($action['sender'] ?? null) ? ws_flow_mail_sender_properties($action['sender']) : array();
            // A reminder of a left cart is told when it left.
            $sender += (array) ($action['recovery'] ?? array());
            $to = (array) $action['to'];
            $marketing = !empty($action['marketing']);
            $sent = ws_flow_mail_in_language($action, function () use ($to, $marketing, $subject, $body, $format, $flow_source, $sender) {
                return ws_scheduled_mail($to, $subject, $body, $format, $marketing, $flow_source, $sender);
            });

            if ($sent === 0) {
                return $fail(lang(array('string' => 'The e-mail to {var:1} could not be sent.', 'vars' => implode(', ', (array) $action['to'])))) + array('data' => array('sent' => 0));
            }

            return array('ok' => true, 'text' => lang(array('string' => 'e-mail “{var:1}” sent to {var:2}', 'vars' => array($subject, implode(', ', (array) $action['to'])))), 'message_id' => 0,
                'data' => array('sent' => $sent));

        case 'notify':
            return ws_scheduled_notify($viewer, $row, $action, $context);

        case 'task':
            return ws_scheduled_task($viewer, $row, $action, $context);

        case 'task_digest':
            return ws_scheduled_task_digest($viewer, $row, $action, $context);

        case 'webhook':
            return ws_scheduled_webhook($viewer, $row, $action, $context);

        case 'web_check':
            return (($action['mode'] ?? '') === 'ssl') ? ws_scheduled_ssl_check($action) : ws_scheduled_web_check($action);

        case 'report':
            return ws_scheduled_summary($viewer, $row, $action, $context);

        case 'trigger':
            return ws_scheduled_start($row, $action, $context);

        case 'change':
            return ws_scheduled_change($viewer, $row, $action);

        case 'lead':
            return ws_scheduled_lead($viewer, $action, $context);

        // An approval request, with the creator's rights; somebody who left
        // the channel since is no longer asked.
        case 'approval':
            $channel = ws_channel((int) $action['channel_id']);

            if (!$channel || !function_exists('ws_approval_create')) {
                return $fail(lang('The channel to write in is gone.'));
            }

            $created = ws_approval_create($viewer, $channel, array(
                'title'     => mb_substr(ws_scheduled_fill((string) $action['title'], $context), 0, 255),
                'text'      => mb_substr(ws_scheduled_fill((string) $action['text'], $context), 0, WS_MESSAGE_MAX),
                'approvers' => (array) $action['approvers'],
                'rule'      => (string) $action['rule'],
                // A flow's approval box gives its request a deadline.
                'closes_at' => (int) ($action['closes_at'] ?? 0),
            ), 0, false, true);

            if (!$created['ok']) {
                return $fail(lang(array('string' => 'Could not ask for approval in #{var:1}: {var:2}', 'vars' => array($channel['name'], $created['error']))));
            }

            return array('ok' => true, 'text' => lang(array('string' => 'asked for approval in #{var:1}', 'vars' => $channel['name'])), 'message_id' => (int) $created['message_id'], 'approval_id' => (int) $created['approval_id']);

        // A check-in, asked in the creator's name; somebody no longer able
        // to write in the channel cannot ask there.
        case 'checkin':
            $channel = ws_channel((int) $action['channel_id']);

            if (!$channel || !function_exists('ws_checkin_start') || !ws_status_ready()) {
                return $fail(lang('The channel to write in is gone.'));
            }

            $started = ws_checkin_start($viewer, $channel, (string) $action['question'], 0, 0, true);

            if (!$started['ok']) {
                return $fail(lang(array('string' => 'Could not write in #{var:1}: {var:2}', 'vars' => array($channel['name'], $started['error']))));
            }

            return array('ok' => true, 'text' => lang(array('string' => 'asked for a check-in in #{var:1}', 'vars' => $channel['name'])), 'message_id' => (int) $started['message_id']);
    }

    return $fail(lang('Nothing to do.'));
}

/**
 * Sends one e-mail to each address, from the site.
 *
 * @param string[] $to
 * @param string   $subject
 * @param string   $body
 * @param string   $format plain_text | html
 * @param bool     $marketing commercial mail: each with its preferences and
 *                            unsubscribe link and List-Unsubscribe headers
 * @param string   $source    'flow:<id>' for a flow's box: queued under it
 * @param array    $sender    a flow box's own sender: email() from_name,
 *                            from_email_address, reply_to, bcc, only those set;
 *                            and pg_cart_recovery_flow_mail()
 * @return int how many went out (or were queued)
 */
function ws_scheduled_mail($to, $subject, $body, $format = 'plain_text', $marketing = false, $source = '', $sender = array())
{
    $sent = 0;

    foreach ((array) $to as $address) {
        $properties = array(
            'to'                 => $address,
            'from_name'          => defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '',
            'from_email_address' => defined('EMAIL_ADDRESS') ? EMAIL_ADDRESS : '',
            'subject'            => $subject,
            'format'             => $format,
            'body'               => $body,
        );

        // A flow's e-mail box may send as a sender of its own
        // (ws_flow_mail_sender_properties()).
        $properties = (array) $sender + $properties;

        // A page body carries the campaigns' commercial footer already, its
        // preferences link waiting for the address; any other marketing
        // mail gets the footer here. The links are for the contact that has
        // the address at the send.
        if ($marketing) {
            $properties['contact_id'] = pg_contact_of_address($address);
        }

        if ($marketing && ws_flow_mail_footer_waiting($body, $format)) {
            $properties['type'] = 'campaign';
            $properties['purpose'] = 'commercial';
            $properties['body'] = str_replace(ws_flow_mail_preferences_placeholder(), pg_email_preferences_placeholder_value($address, $properties['contact_id']), (string) $body);
        } elseif ($marketing) {
            $properties['type'] = 'campaign';
            $properties['purpose'] = 'commercial';
            $properties['body'] = ws_flow_mail_unsubscribe_footer($body, $format, pg_email_preferences_url($address, $properties['contact_id']), pg_mail_organization_line(pg_mail_organization()));
        }

        // A message with a source goes through the queue while a job works
        // it (email() sends at once otherwise), carrying the source along.
        if ((string) $source !== '') {
            $properties['queue'] = true;
            $properties['source'] = (string) $source;
        }

        $ok = email($properties);

        if ($ok !== false) {
            $sent++;

            // Sent here and now, so the queue has nobody to tell.
            if ((($properties['on_outcome'] ?? '') === 'cart_reminder') && !pg_mail_last_queued()) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php');
                pg_cart_recovery_flow_mail_sent(0, 'sent', $properties['outcome_ref']);
            }
        }
    }

    return $sent;
}

/**
 * Lets people know in their inbox. Their bell rings and, where it is set up,
 * their phone. A notice of the same action that is still unread is brought
 * up to date rather than written twice.
 *
 * @return array ok, text, message_id
 */
function ws_scheduled_notify($viewer, $row, $action, $context)
{
    $text = mb_substr(ws_scheduled_fill((string) $action['text'], $context), 0, 1000);
    $told = array();

    foreach (ws_scheduled_people($action['user_ids'] ?? array()) as $user_id) {
        // A flow's box (no action row) gets a line of its own each time: the
        // inbox keys a line by its channel, message and task, all 0 then.
        $inbox_id = ws_notify($user_id, 'scheduled_notice', array(
            'channel_id' => 0,
            'message_id' => (int) $row['message_id'],
            'actor_id'   => (int) $viewer['id'],
            'separate'   => ((int) $row['id'] <= 0),
        ));

        if ($inbox_id > 0) {
            db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
                VALUES ('" . (int) $inbox_id . "', '" . (int) $row['id'] . "', '" . e($text) . "', '" . time() . "')");
            $told[] = ws_person_name($user_id);
        }
    }

    if (empty($told)) {
        return array('ok' => false, 'text' => lang('Nobody could be told: the people are no longer in the team.'), 'message_id' => 0, 'data' => array('told' => 0));
    }

    return array('ok' => true, 'text' => lang(array('string' => '{var:1} told', 'vars' => implode(', ', $told))), 'message_id' => 0, 'data' => array('told' => count($told)));
}

/**
 * The words of a notice in the inbox.
 *
 * @param int $inbox_id
 * @return array|null text, name, channel_id, message_id
 */
function ws_scheduled_notice($inbox_id)
{
    if (!ws_scheduled_chains_ready()) {
        return null;
    }

    $ahead = ws_row_ahead('notice', $inbox_id);

    if ($ahead !== false) {
        return $ahead;
    }

    $row = db_item("SELECT n.text, a.name, a.channel_id, a.message_id
        FROM ws_scheduled_notices n
        LEFT JOIN ws_scheduled_actions a ON a.id = n.action_id
        WHERE n.inbox_id = '" . (int) $inbox_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * Which tasks a task e-mail lists.
 *
 * @return array key => label
 */
function ws_scheduled_digest_filters()
{
    return array(
        'open'    => lang('all open tasks'),
        'week'    => lang('due within a week, and overdue'),
        'overdue' => lang('overdue only'),
        // Going stale: open, and nobody changed it or wrote a note on it for
        // WS_STATUS_STALE_DAYS (status.php).
        'stale'   => lang('untouched for a week or more'),
    );
}

/**
 * E-mails people their tasks: each person the open tasks they are on (in
 * one channel, or in all), or the open tasks of one channel to each person
 * who reads it. Somebody with nothing to list gets no e-mail.
 *
 * With missed, each e-mail also says what the person has not read yet (in
 * that channel, or in all of theirs), and somebody with no tasks but
 * something missed gets one too. With ai, Pinegrap AI writes that part in a
 * few sentences - only in a background run (the general job), never on the
 * way to a screen, and for as many people as WS_RECAP_MAIL_AI_BUDGET allows;
 * the rest get the counted list alone.
 *
 * @return array ok, text, message_id
 */
function ws_scheduled_task_digest($viewer, $row, $action, $context)
{
    $mode = (($action['mode'] ?? 'mine') === 'channel') ? 'channel' : 'mine';
    $channel_id = (int) ($action['channel_id'] ?? 0);
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (($channel_id > 0) && !$channel) {
        return array('ok' => false, 'text' => lang('The channel whose tasks are sent is gone.'), 'message_id' => 0);
    }

    $today = date('Y-m-d');
    $where = array("t.status IN ('todo', 'doing', 'waiting')", ws_task_live_sql('t'));

    if ($channel_id > 0) {
        $where[] = "t.channel_id = '" . $channel_id . "'";
    }

    switch ($action['only'] ?? 'open') {
        case 'overdue':
            $where[] = "t.due_date IS NOT NULL AND t.due_date <> '0000-00-00' AND t.due_date < '" . $today . "'";
            break;

        case 'week':
            $where[] = "t.due_date IS NOT NULL AND t.due_date <> '0000-00-00' AND t.due_date <= '" . date('Y-m-d', strtotime('+7 days')) . "'";
            break;

        case 'stale':
            $where[] = "GREATEST(t.updated_at, t.created_at) < '" . (time() - (defined('WS_STATUS_STALE_DAYS') ? WS_STATUS_STALE_DAYS : 7) * 86400) . "'";
            break;
    }

    $people = ws_scheduled_people($action['user_ids'] ?? array());

    // Nobody named: the people on the tasks, or the members of the channel,
    // every one of them.
    if (empty($people)) {
        $people = ($mode === 'channel')
            ? ws_scheduled_people(db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $channel_id . "'"), true)
            : ws_scheduled_people(db_values("SELECT DISTINCT a.user_id FROM ws_task_assignees a
                INNER JOIN ws_tasks t ON t.id = a.task_id WHERE " . implode(' AND ', $where)), true);
    }

    // A mail to many goes through the queue, so the job is not held by it.
    $sender = (count($people) > 50) ? array('queue' => true) : array();

    $channel_tasks = ($mode === 'channel')
        ? (array) db_items("SELECT t.* FROM ws_tasks t WHERE " . implode(' AND ', $where) . " ORDER BY (t.due_date IS NULL), t.due_date, t.id LIMIT 200")
        : array();
    $channel_count = (count($channel_tasks) === 200) ? (int) db_value("SELECT COUNT(*) FROM ws_tasks t WHERE " . implode(' AND ', $where)) : count($channel_tasks);

    $limits = ws_scheduled_text_limits();
    $subject = ws_scheduled_fill_cut(ws_scheduled_fill(((string) ($action['subject'] ?? '') !== '') ? (string) $action['subject'] : (string) $row['name'], $context), $limits['digest_subject']);
    $intro = ws_scheduled_fill_cut(ws_scheduled_fill((string) ($action['intro'] ?? ''), $context), $limits['digest_intro']);
    $sent = 0;
    $tried = 0;
    $listed = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

    $missed = !empty($action['missed']);
    $ai_until = ($missed && !empty($action['ai']) && pg_cron_is_background_run() && function_exists('ws_ai_ready') && ws_ai_ready())
        ? time() + WS_RECAP_MAIL_AI_BUDGET : 0;

    foreach ($people as $user_id) {
        $address = (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $user_id . "'");
        $rights = ws_rights_for_id($user_id);

        if (($address === '') || !$rights['member'] || ($channel && !ws_can_read_channel($rights, $channel))) {
            continue;
        }

        $tasks = ($mode === 'channel') ? $channel_tasks : (array) db_items("SELECT t.* FROM ws_tasks t
            INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . (int) $user_id . "'
            WHERE " . implode(' AND ', $where) . " ORDER BY (t.due_date IS NULL), t.due_date, t.id LIMIT 200");
        $count = ($mode === 'channel') ? $channel_count : count($tasks);

        if (($mode !== 'channel') && ($count === 200)) {
            $count = (int) db_value("SELECT COUNT(*) FROM ws_tasks t
                INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . (int) $user_id . "'
                WHERE " . implode(' AND ', $where));
        }

        $recap = $missed ? ws_recap_person($rights, $channel_id) : null;

        if (empty($tasks) && (!$recap || $recap['empty'])) {
            continue;
        }

        $summary = '';

        if ($recap && !$recap['empty'] && ($ai_until > time())) {
            $answer = ws_recap_person_ai($rights, $recap, max(20, min(ws_ai_call_timeout(), $ai_until - time())));
            $summary = $answer['ok'] ? $answer['text'] : '';
        }

        $tried++;

        if (ws_scheduled_mail(array($address), $subject, ws_scheduled_digest_html($rights, $tasks, $subject, $intro, ($mode === 'channel'), $recap ? ws_recap_mail_html($recap, $summary) : '', $count), 'html', false, '', $sender) > 0) {
            $sent++;
            $listed += count($tasks);
        }
    }

    $data = array('sent' => $sent, 'tasks' => $listed);

    if ($tried === 0) {
        return array('ok' => true, 'text' => lang('no task e-mail went out: nobody had a task to list'), 'message_id' => 0, 'data' => $data);
    }

    if ($sent === 0) {
        return array('ok' => false, 'text' => lang('The task e-mail could not be sent.'), 'message_id' => 0, 'data' => $data);
    }

    return array('ok' => true, 'text' => (((int) $sent === 1) ? lang(array('string' => 'task e-mail sent to 1 person ({var:1} task{suffix:1} listed)', 'vars' => $listed, 'suffix' => ((int) $listed === 1) ? '' : 's')) : lang(array('string' => 'task e-mail sent to {var:1} people ({var:2} task{suffix:2} listed)', 'vars' => array($sent, $listed), 'suffix' => array('', ((int) $listed === 1) ? '' : 's')))), 'message_id' => 0, 'data' => $data);
}

/**
 * The body of a task e-mail: a short table, each task linked to its page,
 * and what the person missed above it when the action asks for that.
 *
 * @param array   $reader  the person it goes to
 * @param array[] $tasks
 * @param string  $title
 * @param string  $intro
 * @param bool    $with_people list who is on each task
 * @param string  $missed  ws_recap_mail_html(), '' for none
 * @param int     $count   how many tasks there are; more than $tasks holds is said under the table
 * @return string HTML
 */
function ws_scheduled_digest_html($reader, $tasks, $title, $intro, $with_people, $missed = '', $count = 0)
{
    $base = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/';
    $statuses = ws_task_statuses();
    $priorities = ws_task_priorities();
    $assignees = $with_people ? ws_task_assignees_map(array_map(function ($task) { return (int) $task['id']; }, $tasks)) : array();
    $today = date('Y-m-d');
    $style = 'padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top';
    $cell = 'style="' . $style . '"';
    $rows = '';

    foreach ($tasks as $task) {
        $due = ((string) ($task['due_date'] ?? '') !== '') && ($task['due_date'] !== '0000-00-00') ? (string) $task['due_date'] : '';
        $late = ($due !== '') && ($due < $today);
        $channel = ((int) $task['channel_id'] > 0) ? ws_channel((int) $task['channel_id']) : null;
        $people = $with_people ? implode(', ', array_filter(array_map('ws_person_name', (array) ($assignees[(int) $task['id']] ?? array())))) : '';

        $rows .= '<tr>'
            . '<td ' . $cell . '><a href="' . h($base . 'workspace_tasks.php?task=' . (int) $task['id']) . '">' . h(ws_task_number($task['id'])) . '</a></td>'
            . '<td ' . $cell . '><strong>' . h((string) $task['title']) . '</strong>' . ($channel ? '<br><span style="color:#6b7280">#' . h((string) $channel['name']) . '</span>' : '') . '</td>'
            . '<td ' . $cell . '>' . h((string) ($statuses[$task['status']] ?? $task['status'])) . '</td>'
            . '<td ' . $cell . '>' . h((string) ($priorities[$task['priority']] ?? $task['priority'])) . '</td>'
            . '<td style="' . $style . ($late ? ';color:#b91c1c;font-weight:600' : '') . '">' . h(($due !== '') ? pg_short_time_text(strtotime($due . ' 12:00:00'), 'date') : '—') . '</td>'
            . ($with_people ? '<td ' . $cell . '>' . h($people) . '</td>' : '')
            . '</tr>';
    }

    $head = '<tr>'
        . '<th ' . $cell . '>#</th>'
        . '<th ' . $cell . '>' . h(lang('Task')) . '</th>'
        . '<th ' . $cell . '>' . h(lang('Status')) . '</th>'
        . '<th ' . $cell . '>' . h(lang('Priority')) . '</th>'
        . '<th ' . $cell . '>' . h(lang('Due')) . '</th>'
        . ($with_people ? '<th ' . $cell . '>' . h(lang('People')) . '</th>' : '')
        . '</tr>';

    return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#111827">'
        . '<h2 style="font-size:18px;margin:0 0 12px">' . h($title) . '</h2>'
        . '<p style="margin:0 0 12px">' . h(lang(array('string' => 'Hello {var:1},', 'vars' => ws_person_name($reader['id'])))) . '</p>'
        . (($intro !== '') ? '<p style="margin:0 0 12px">' . nl2br(h($intro), false) . '</p>' : '')
        . $missed
        . (empty($tasks) ? '' : (($missed !== '') ? '<h3 style="font-size:16px;margin:16px 0 8px">' . h($with_people ? lang('Tasks') : lang('Your tasks')) . '</h3>' : '')
            . '<table style="border-collapse:collapse;width:100%;max-width:760px">' . $head . $rows . '</table>'
            . (($count > count($tasks)) ? '<p style="margin:12px 0 0">' . h(lang(array('string' => 'The first {var:1} of {var:2} tasks are listed.', 'vars' => array(count($tasks), $count)))) . '</p>' : '')
            . '<p style="margin:16px 0 0"><a href="' . h($base . 'workspace_tasks.php') . '">' . h(lang('Open My Tasks')) . '</a></p>')
        . '<p style="margin:12px 0 0;color:#6b7280;font-size:12px">' . h(lang(array('string' => 'Sent by the Workspace of {var:1} on {var:2}.', 'vars' => array((string) HOSTNAME_SETTING, pg_short_time_text(time()))))) . '</p>'
        . '</div>';
}

/**
 * Can a channel greet the people who join it? Not a guest's room, nor a
 * discussion: nobody joins those, people are brought in.
 *
 * @param array $channel
 * @return bool
 */
function ws_scheduled_greets($channel)
{
    return is_array($channel) && in_array((string) $channel['kind'], array('public', 'private'), true) && ((int) $channel['archived_at'] === 0);
}

/**
 * Somebody joined a channel, or was brought into it: the actions waiting for
 * that (the join rule, for this channel or for any public one) are queued,
 * one start for each newcomer, the newcomer named. The next run - the screen
 * that is open, or the job - carries them out, those over the hourly limit
 * in the next hours (ws_starts_turn()); a join a run made is a chain and is
 * stopped at the limit.
 *
 * @param array $channel
 * @param int[] $user_ids
 */
function ws_scheduled_joined($channel, $user_ids)
{
    if (!ws_scheduled_join_ready() || !ws_scheduled_greets($channel) || empty($user_ids)) {
        return;
    }

    static $waiting = null;

    if ($waiting === null) {
        $waiting = array();

        foreach ((array) db_items("SELECT id, rules FROM ws_scheduled_actions WHERE status = 'active'" . ws_scheduled_actions_only() . " AND rules LIKE '%\"join\"%'") as $row) {
            foreach ((array) json_decode((string) $row['rules'], true) as $rule) {
                if (is_array($rule) && (($rule['type'] ?? '') === 'join')) {
                    $waiting[(int) $row['id']] = (int) ($rule['channel_id'] ?? 0);
                }
            }
        }
    }

    $now = time();
    $chain = ws_event_depth() > 0;

    foreach ($waiting as $action_id => $join_channel) {
        if (($join_channel !== (int) $channel['id']) && (($join_channel !== 0) || ((string) $channel['kind'] !== 'public'))) {
            continue;
        }

        $recent = $chain ? (int) db_value("SELECT COUNT(*) FROM ws_scheduled_queue WHERE action_id = '" . (int) $action_id . "' AND created_at > '" . ($now - 3600) . "'") : 0;
        $due = ws_starts_due_at($action_id, $now);

        foreach (array_values(array_unique(array_map('intval', (array) $user_ids))) as $user_id) {
            if (($user_id <= 0) || ($chain && ($recent >= WS_SCHEDULED_CHAIN_HOURLY))) {
                continue;
            }

            db("INSERT INTO ws_scheduled_queue (action_id, due_at, source_action_id, source_run_id, depth, status, created_at, taken_at, context)
                VALUES ('" . (int) $action_id . "', '" . $due . "', 0, 0, 0, 'waiting', '" . $now . "', 0,
                    '" . e(json_encode(array('newcomer' => $user_id, 'channel_id' => (int) $channel['id']))) . "')");
            $recent++;
        }
    }
}

/**
 * Opens a task with the creator's rights: in a channel if one was chosen,
 * due so many days from the day it runs.
 *
 * @return array ok, text, message_id
 */
function ws_scheduled_task($viewer, $row, $action, $context)
{
    $data = array(
        'title'       => mb_substr(ws_scheduled_fill((string) $action['title'], $context), 0, 200),
        'description' => ws_scheduled_fill((string) ($action['description'] ?? ''), $context),
        'priority'    => (string) ($action['priority'] ?? 'normal'),
        'assignees'   => ws_scheduled_people($action['assignees'] ?? array()),
    );

    if ((int) ($action['channel_id'] ?? 0) > 0) {
        $data['channel_id'] = (int) $action['channel_id'];
    }

    if ((string) ($action['due_in'] ?? '') !== '') {
        $data['due_date'] = date('Y-m-d', strtotime('+' . max(0, (int) $action['due_in']) . ' days'));
    }

    $stage = function_exists('ws_task_stage_new_fields') ? ws_task_stage_new_fields((int) ($action['channel_id'] ?? 0), (int) ($action['stage_id'] ?? 0)) : array();

    if (!empty($stage)) {
        $data['status'] = $stage['status'];
        $data['stage_id'] = $stage['stage_id'];
    }

    $made = ws_task_create($viewer, $data);

    if (!$made['ok']) {
        return array('ok' => false, 'text' => lang(array('string' => 'The task could not be opened: {var:1}', 'vars' => $made['error'])), 'message_id' => 0);
    }

    return array('ok' => true, 'text' => lang(array('string' => 'task {var:1} “{var:2}” opened', 'vars' => array(ws_task_number($made['task_id']), $data['title']))), 'message_id' => 0, 'task_id' => (int) $made['task_id']);
}

/**
 * Calls a webhook: a POST with a JSON body, through the client that refuses
 * addresses inside the network and does not follow redirects
 * (includes/api/outbound/http.php).
 *
 * @return array ok, text, message_id
 */
function ws_scheduled_webhook($viewer, $row, $action, $context)
{
    if (!function_exists('api_http_request')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $limits = ws_scheduled_text_limits();
    $text = ws_scheduled_fill_cut(ws_scheduled_fill((string) ($action['text'] ?? ''), $context), $limits['webhook_text']);

    switch ($action['format'] ?? 'generic') {
        case 'text':
            $payload = array('text' => $text);
            break;

        case 'discord':
            $payload = array('content' => mb_substr($text, 0, 2000));
            break;

        default:
            $payload = array(
                'event'  => 'workspace.scheduled_action',
                'site'   => (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING . (defined('PATH') ? PATH : '/') : '',
                'action' => array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'run' => (int) $row['run_count'] + 1),
                'text'   => $text,
                'result' => (string) ($context['result'] ?? ''),
                'status' => (string) ($context['status'] ?? ''),
                'source' => (string) ($context['source'] ?? ''),
                'at'     => date('c'),
            );

            // A flow's box (steps.php): which flow, run and box called.
            if (!empty($context['flow'])) {
                $payload['flow'] = $context['flow'];
            }
    }

    $headers = array('Content-Type: application/json; charset=utf-8');

    if ((string) ($context['idempotency_key'] ?? '') !== '') {
        $headers[] = 'Idempotency-Key: ' . preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $context['idempotency_key']);
    }

    $answer = api_http_request('POST', (string) $action['url'], array(
        'body'    => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'headers' => $headers,
        'timeout'  => 10,
        'agent'    => 'workspace',
        'max_body' => ws_scheduled_webhook_body_fetch(),
    ));

    $host = ws_scheduled_host($action['url']);
    // No status and no answer when nothing answered.
    $data = array(
        'status_code' => ($answer['status'] > 0) ? (int) $answer['status'] : null,
        'duration_ms' => (int) $answer['duration_ms'],
        'body' => ws_scheduled_webhook_body(($answer['status'] > 0) ? ($answer['body'] ?? '') : null),
    );

    if (!$answer['ok']) {
        // Without a status nothing says that the receiver refused it: it may
        // have taken the call and answered late.
        $refused = ws_scheduled_redirect((int) $answer['status'])
            ? 'the webhook {var:1} did not take it: {var:2} sends the call on to another address, which is not followed. Enter that final address instead.'
            : 'the webhook {var:1} did not take it: {var:2}';
        $text = ($answer['status'] > 0)
            ? lang(array('string' => $refused, 'vars' => array($host, 'HTTP ' . $answer['status'])))
            : lang(array('string' => 'no answer from the webhook {var:1}: {var:2}', 'vars' => array($host, api_http_failure_text($answer, true))));

        return array('ok' => false, 'text' => $text, 'message_id' => 0, 'data' => $data);
    }

    return array('ok' => true, 'text' => lang(array('string' => 'webhook {var:1} called (HTTP {var:2}, {var:3} ms)', 'vars' => array($host, $answer['status'], $answer['duration_ms']))), 'message_id' => 0, 'data' => $data);
}

/**
 * Whether an answer sends the caller to another address. Pure.
 *
 * @param int $status the HTTP status
 * @return bool
 */
function ws_scheduled_redirect($status)
{
    return in_array((int) $status, array(301, 302, 303, 307, 308), true);
}

/**
 * How many bytes of a webhook's answer to read: the kept part and enough
 * beyond it that a character the limit cuts is read whole.
 *
 * @return int
 */
function ws_scheduled_webhook_body_fetch()
{
    return WS_SCHEDULED_WEBHOOK_BODY_BYTES + 3;
}

/**
 * A webhook's answer as a box keeps it: up to WS_SCHEDULED_WEBHOOK_BODY_BYTES,
 * cut at a character, and only as UTF-8 text (an image or another charset
 * would break the result's JSON and the texts it is filled into). Pure.
 *
 * @param mixed $raw the body read, null when nothing answered
 * @return string|null
 */
function ws_scheduled_webhook_body($raw)
{
    if (!is_string($raw)) {
        return null;
    }

    if (strlen($raw) > WS_SCHEDULED_WEBHOOK_BODY_BYTES) {
        $raw = mb_strcut($raw, 0, WS_SCHEDULED_WEBHOOK_BODY_BYTES, 'UTF-8');
    }

    return mb_check_encoding($raw, 'UTF-8') ? $raw : null;
}

/**
 * Does a web address answer? Asked once, without following a redirect (a
 * redirect is an answer: it counts as one when that was allowed), optionally
 * looking for a text on the page and at how long it took.
 *
 * @param array $action url, redirect, contains, max_ms
 * @return array ok, text, message_id
 */
function ws_scheduled_web_check($action)
{
    if (!function_exists('api_http_request')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $contains = (string) ($action['contains'] ?? '');
    $answer = api_http_request('GET', (string) $action['url'], array(
        'timeout'  => 20,
        'max_body' => ($contains !== '') ? 2000000 : 1000,
        'agent'    => 'uptime-check',
    ));

    // Only the host in the sentence: a flow's run shows it to whoever reads
    // the run, and the address may carry a secret (user:pass@, a token).
    $url = ws_scheduled_host((string) $action['url']);
    $status = (int) $answer['status'];
    $data = array('status_code' => ($status > 0) ? $status : null, 'duration_ms' => (int) $answer['duration_ms']);
    $fail = function ($text) use ($data) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0, 'data' => $data);
    };

    if ($status === 0) {
        return $fail(lang(array('string' => '{var:1} did not answer: {var:2}', 'vars' => array($url, api_http_failure_text($answer)))));
    }

    $good = ($status >= 200) && ($status < 300);

    if (!$good && !empty($action['redirect']) && ($status >= 300) && ($status < 400)) {
        $good = true;
    }

    if (!$good) {
        return $fail(lang(array('string' => ws_scheduled_redirect($status)
            ? '{var:1} answered HTTP {var:2}, which sends on to another address. Enter that final address, or let a redirect count as an answer.'
            : '{var:1} answered HTTP {var:2}', 'vars' => array($url, $status))));
    }

    if (($contains !== '') && ($status < 300) && (mb_stripos((string) $answer['body'], $contains) === false)) {
        return $fail(lang(array('string' => '{var:1} answered, but “{var:2}” is not on the page', 'vars' => array($url, $contains))));
    }

    if (((int) ($action['max_ms'] ?? 0) > 0) && ($answer['duration_ms'] > (int) $action['max_ms'])) {
        return $fail(lang(array('string' => '{var:1} answered in {var:2} ms, slower than {var:3} ms', 'vars' => array($url, $answer['duration_ms'], (int) $action['max_ms']))));
    }

    return array('ok' => true, 'text' => lang(array('string' => '{var:1} answered HTTP {var:2} in {var:3} ms', 'vars' => array($url, $status, $answer['duration_ms']))), 'message_id' => 0, 'data' => $data);
}

/**
 * How many days the certificate of a web address has left. The host is
 * checked as every outgoing call is, and the connection goes to the address
 * that was checked; the certificate is read rather than trusted, so one that
 * ran out is reported as such instead of as a failed connection.
 *
 * @param array $action url, days
 * @return array ok, text, message_id
 */
function ws_scheduled_ssl_check($action)
{
    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $url = (string) $action['url'];
    $host = ws_scheduled_host($url);
    $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);
    $check = api_http_check_url($url);
    $fail = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0);
    };

    if (!$check['ok']) {
        return $fail(lang(array('string' => 'The certificate of {var:1} could not be read: {var:2}', 'vars' => array($host, lang($check['error'])))));
    }

    $stream = stream_context_create(array('ssl' => array(
        'capture_peer_cert' => true,
        'verify_peer'       => false,
        'verify_peer_name'  => false,
        'SNI_enabled'       => true,
        'peer_name'         => ws_scheduled_host($check['url']),
    )));

    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client('ssl://' . (filter_var($check['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $check['ip'] . ']' : $check['ip']) . ':' . $port,
        $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $stream);

    if (!$socket) {
        return $fail(lang(array('string' => 'The certificate of {var:1} could not be read: {var:2}', 'vars' => array($host, ($errstr !== '') ? $errstr : (string) $errno))));
    }

    $params = stream_context_get_params($socket);
    fclose($socket);

    $certificate = $params['options']['ssl']['peer_certificate'] ?? null;
    $parsed = $certificate ? openssl_x509_parse($certificate) : false;

    if (!is_array($parsed) || empty($parsed['validTo_time_t'])) {
        return $fail(lang(array('string' => 'The certificate of {var:1} could not be read: {var:2}', 'vars' => array($host, lang('no certificate')))));
    }

    $ends = (int) $parsed['validTo_time_t'];
    $left = (int) floor(($ends - time()) / 86400);

    // Below 0 once it ran out.
    $data = array('days_left' => $left);

    if ($ends <= time()) {
        return $fail(lang(array('string' => 'The certificate of {var:1} ran out on {var:2}', 'vars' => array($host, pg_short_time_text($ends, 'date'))))) + array('data' => $data);
    }

    if ($left < (int) $action['days']) {
        return $fail(lang(array('string' => 'The certificate of {var:1} ends in {var:2} day{suffix:2} ({var:3})', 'vars' => array($host, $left, pg_short_time_text($ends, 'date')), 'suffix' => array('', ((int) $left === 1) ? '' : 's')))) + array('data' => $data);
    }

    return array('ok' => true, 'text' => lang(array('string' => 'the certificate of {var:1} has {var:2} day{suffix:2} left ({var:3})', 'vars' => array($host, $left, pg_short_time_text($ends, 'date')), 'suffix' => array('', ((int) $left === 1) ? '' : 's'))), 'message_id' => 0, 'data' => $data);
}

/**
 * A summary of the counts: written in a channel, e-mailed, or both.
 *
 * @return array ok, text, message_id
 */
function ws_scheduled_summary($viewer, $row, $action, $context)
{
    $limits = ws_scheduled_text_limits();
    $title = ws_scheduled_fill_cut(ws_scheduled_fill(((string) ($action['title'] ?? '') !== '') ? (string) $action['title'] : (string) $row['name'], $context), $limits['summary_title']);
    $lines = array();
    $plain = array();
    $counts = array();

    foreach ((array) $action['metrics'] as $item) {
        $param = (int) ($item['param'] ?? 0);
        $count = ws_scheduled_metric_value($viewer, $item['key'], $param, $row);

        // A refused count of a channel is named without the channel; a
        // threshold is still given.
        if (!$count['ok'] && ((ws_scheduled_metrics()[$item['key']]['scope'] ?? '') === 'channel')) {
            $param = 0;
        }

        // The summary's channel is named to its own readers; an e-mail has none.
        $label = ws_scheduled_metric_label($item['key'], $param, null, (int) ($action['channel_id'] ?? 0));
        $value = $count['ok'] ? $count['text'] : '—';
        $counts[] = $count['ok'] ? (int) $count['value'] : null;

        $lines[] = '• ' . $label . ': **' . $value . '**';
        $plain[] = '- ' . ws_scheduled_metric_label($item['key'], $param) . ': ' . $value;
    }

    $now = time();
    $heading = '**' . $title . '** · ' . pg_short_time_text($now);
    $where = array();
    $message_id = 0;
    $channel = ((int) ($action['channel_id'] ?? 0) > 0) ? ws_channel((int) $action['channel_id']) : null;

    if ((int) ($action['channel_id'] ?? 0) > 0) {
        if (!$channel) {
            return array('ok' => false, 'text' => lang('The channel to write in is gone.'), 'message_id' => 0);
        }

        $sent = ws_message_send($viewer, $channel, mb_substr($heading . "\n" . implode("\n", $lines), 0, WS_MESSAGE_MAX), array('app_id' => 0, 'unattended' => true));

        if (!$sent['ok']) {
            return array('ok' => false, 'text' => lang(array('string' => 'Could not write in #{var:1}: {var:2}', 'vars' => array($channel['name'], $sent['error']))), 'message_id' => 0);
        }

        $message_id = (int) $sent['message_id'];
        $where[] = '#' . $channel['name'];
    }

    if (!empty($action['to'])) {
        if (ws_scheduled_mail((array) $action['to'], $title . ' · ' . pg_short_time_text($now, 'date'), $title . "\n" . pg_short_time_text($now) . "\n\n" . implode("\n", $plain)) === 0) {
            return array('ok' => false, 'text' => lang(array('string' => 'The e-mail to {var:1} could not be sent.', 'vars' => implode(', ', (array) $action['to']))), 'message_id' => $message_id);
        }

        $where[] = implode(', ', (array) $action['to']);
    }

    // The counts in the order of the metrics, null where one was refused.
    return array('ok' => true, 'text' => lang(array('string' => 'summary sent to {var:1}', 'vars' => implode(' · ', $where))), 'message_id' => $message_id,
        'data' => array('counts' => $counts));
}

/**
 * Starts another scheduled action: it goes in the queue, due now or so many
 * minutes later, one step deeper in the chain than the run that started it.
 *
 * @param array $row     the action that starts it
 * @param array $action  target_id, delay
 * @param array $context depth, run_id
 * @return array ok, text, message_id
 */
function ws_scheduled_start($row, $action, $context)
{
    $fail = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0);
    };

    if (!ws_scheduled_chains_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    $target = ws_scheduled_action((int) $action['target_id']);

    if (!$target) {
        return $fail(lang('The scheduled action to start is gone.'));
    }

    if ($target['status'] !== 'active') {
        return $fail(lang(array('string' => '{var:1} is not set to run ({var:2}).', 'vars' => array('“' . $target['name'] . '”', ws_scheduled_states()[$target['status']] ?? $target['status']))));
    }

    $depth = (int) ($context['depth'] ?? 0) + 1;

    if ($depth >= WS_SCHEDULED_CHAIN_DEPTH) {
        return $fail(lang(array('string' => 'The chain stops here: at most {var:1} actions follow one another.', 'vars' => WS_SCHEDULED_CHAIN_DEPTH)));
    }

    $recent = (int) db_value("SELECT COUNT(*) FROM ws_scheduled_queue WHERE action_id = '" . (int) $target['id'] . "' AND created_at > '" . (time() - 3600) . "'");

    if ($recent >= WS_SCHEDULED_CHAIN_HOURLY) {
        return $fail(lang(array('string' => '{var:1} was started {var:2} times in the last hour; it is not started again for now.', 'vars' => array('“' . $target['name'] . '”', $recent))));
    }

    $delay = max(0, (int) ($action['delay'] ?? 0));
    $due = time() + $delay * 60;

    db("INSERT INTO ws_scheduled_queue (action_id, due_at, source_action_id, source_run_id, depth, status, created_at, taken_at)
        VALUES ('" . (int) $target['id'] . "', '" . $due . "', '" . (int) $row['id'] . "', '" . (int) ($context['run_id'] ?? 0) . "',
            '" . $depth . "', 'waiting', '" . time() . "', 0)");

    return array('ok' => true, 'text' => ws_scheduled_start_text($target['name'], $delay, $due), 'message_id' => 0);
}

/**
 * What a run says of the action it started. The line is kept in the run and
 * read on later days: a start that waits names its date, never Today or
 * Tomorrow (ws_scheduled_moment()).
 *
 * @param string $name  the action started
 * @param int    $delay minutes it waits, 0 for none
 * @param int    $due   when it starts
 * @return string
 */
function ws_scheduled_start_text($name, $delay, $due)
{
    return ((int) $delay > 0)
        ? lang(array('string' => '{var:1} starts at {var:2}', 'vars' => array('“' . $name . '”', pg_short_time_text($due))))
        : lang(array('string' => '{var:1} started', 'vars' => '“' . $name . '”'));
}

/**
 * What a scheduled action says of a change it made, by the rules of a
 * decision (ws_change_decision_text()), which every member of the channel
 * reads: how the record is named, and which values are listed. A deleted
 * record goes by its name and number, by its number alone where it may not
 * be named, holds no name or is of a private kind. An update of a record that
 * may not be named lists the changed fields without their values.
 *
 * @param array      $types       ws_change_types()
 * @param string     $type
 * @param string     $action      update | delete
 * @param array      $fields      name, from, to (ws_changes_input())
 * @param array      $values      field => new value
 * @param array|null $record      the record before the change
 * @param int        $record_id
 * @param array      $done        the writer's answer
 * @param string     $action_name the scheduled action's name
 * @param string     $label       ws_assist_up_record_label()
 * @param bool       $named       ws_change_decision_named()
 * @param bool       $own         whether the channel is the person's own talk
 *                                (ws_ai_pk_own_talk())
 * @return array body (the channel's message), text (the run's sentence, which
 *               is read as plain text too: a tag goes by its number)
 */
function ws_scheduled_change_said($types, $type, $action, $fields, $values, $record, $record_id, $done, $action_name, $label, $named, $own = false)
{
    $kind = $types[$type];
    $numbered = ws_change_decision_unnamed($kind, $type, $record_id);

    // A name the change gives is a value too.
    $name = ws_change_said_name($kind, $type, $action, $named ? $values : array(), $record, $record_id, $label, $named, $own);

    if ((string) $action === 'delete') {
        return array(
            'body' => lang(array('string' => '{var:1} was deleted by the scheduled action “{var:2}”.', 'vars' => array($name, $action_name))),
            'text' => lang(array('string' => '{var:1} deleted', 'vars' => $name)),
        );
    }

    $lines = $named
        ? ws_change_decision_text($types, $type, $action, $fields, $values, $record, $record_id, $done, $label, true, $own)['lines']
        : ws_change_decision_changed($kind, $type, $fields);

    $plain_name = (strpos($name, '<#') === 0) ? $numbered : $name;
    $plain_lines = preg_replace('/<#[a-z_]+:([0-9]+)>/', '#$1', implode(', ', $lines));

    return array(
        'body' => trim(lang(array('string' => '{var:1} was changed by the scheduled action “{var:2}”. {var:3}', 'vars' => array($name, $action_name, implode(' · ', $lines))))),
        'text' => empty($lines)
            ? lang(array('string' => '{var:1} changed', 'vars' => $plain_name))
            : lang(array('string' => '{var:1} changed ({var:2})', 'vars' => array($plain_name, $plain_lines))),
    );
}

/**
 * Is the record a change step names gone, as far as this person may be told?
 * Whoever may change it is told; a page or a file that is gone has no folder
 * left to ask for the right, so for those roles 0 to 2, who reach every
 * folder, are told too. A member hears the same of a record that is gone and
 * of one they do not reach, and everybody of a file they may not open.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id      0 for a record not named (yet)
 * @param bool   $allowed ws_change_allowed() of the record
 * @return bool
 */
function ws_scheduled_change_gone($viewer, $type, $id, $allowed)
{
    if ((int) $id <= 0) {
        return false;
    }

    if (!$allowed && (!in_array((string) $type, array('page', 'file'), true) || ((int) ($viewer['role'] ?? 9) > 2) || !ws_change_allowed($viewer, $type))) {
        return false;
    }

    if (((string) $type === 'file') && !$allowed) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');

        if (!ws_file_ids_opened($viewer, array($id))) {
            return true;
        }
    }

    return ws_change_record($type, (int) $id) === null;
}

/**
 * What a change step says where the record already holds every value it would
 * set, '' where it would change something or may not be made (the step says
 * why itself). In a channel the record is named as a decision names it
 * (ws_change_decision_named()).
 *
 * @param array $viewer
 * @param int   $channel_id the channel the sentence is read in, 0 for none
 * @param array $action     record, action, id, fields
 * @param array $input      ws_changes_input() of the change, read here when
 *                          it is not given
 * @return string
 */
function ws_scheduled_change_held($viewer, $channel_id, $action, $input = null)
{
    $type = (string) $action['record'];
    $id = (int) $action['id'];

    if ($input === null) {
        $input = ws_changes_input(array(array(
            'type'   => $type,
            'action' => (string) $action['action'],
            'id'     => $id,
            'fields' => (array) $action['fields'],
        )), (int) $viewer['id'], (int) $channel_id, 0, false, false, array(), null, array(), true);
    }

    $record = empty($input['same']) ? null : ws_change_record($type, $id);

    if ($record === null) {
        return '';
    }

    $name = '“' . ws_change_record_name($type, $record) . '”';

    if ((int) $channel_id > 0) {
        $kind = ws_change_types()[$type];
        $channel = ws_channel((int) $channel_id);
        $label = (($kind['tag'] === '') && function_exists('ws_assist_up_record_label')) ? ws_assist_up_record_label($type, $id) : '';
        $named = ws_change_decision_named($viewer, $type, $record, $channel, array('action' => 'update', 'id' => $id, 'values' => array()));
        $name = ws_change_said_name($kind, $type, 'update', array(), $record, $id, $label, $named, ws_ai_pk_own_talk($channel, (int) $viewer['id']));
        // The run's line is plain text: a tag goes by its number.
        $name = (strpos($name, '<#') === 0) ? ws_change_decision_unnamed($kind, $type, $id) : $name;
    }

    return lang(array('string' => '{var:1} already held these values: nothing was changed', 'vars' => $name));
}

/**
 * Whether a checked step completes a submitted form, which no action does by
 * itself (change_form_complete.php). Pure.
 *
 * @param array $action ws_scheduled_action_input()
 * @return bool
 */
function ws_scheduled_completes_form($action)
{
    if (((string) ($action['type'] ?? '') !== 'change') || ((string) ($action['record'] ?? '') !== 'form')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

    return ws_change_form_finishes($action['record'] ?? '', $action['action'] ?? 'update', (array) ($action['fields'] ?? array()));
}

/**
 * A change to a record, through the same checks and writers as a change
 * Claude proposes: checked again as the record is now, written with the
 * creator's rights, and - when the action was written in a channel - kept
 * there as a locked decision, like every other change to a record the
 * workspace makes. A record that already holds the values ends it well, with
 * nothing written and no decision.
 *
 * @param array $viewer
 * @param array $row
 * @param array $action record, action, id, fields; approved: a person has
 *                      approved this change (ws_step_change_approved_write())
 * @return array ok, text, message_id, and own where the text also holds what
 *               the write had to say: the text without it
 */
function ws_scheduled_change($viewer, $row, $action)
{
    $fail = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0);
    };

    $types = ws_change_types();
    $type = (string) $action['record'];

    if (!isset($types[$type])) {
        return $fail(lang('Invalid request.'));
    }

    $input = ws_changes_input(array(array(
        'type'   => $type,
        'action' => (string) $action['action'],
        'id'     => (int) $action['id'],
        'fields' => (array) $action['fields'],
    )), (int) $viewer['id'], (int) $row['channel_id'], 0, false, false, array(), null, array(), true);

    $held = $input['ok'] ? '' : ws_scheduled_change_held($viewer, (int) $row['channel_id'], $action, $input);

    if ($held !== '') {
        return array('ok' => true, 'text' => $held, 'message_id' => 0, 'data' => array('record_id' => (int) $action['id']));
    }

    if (!$input['ok'] || empty($input['rows'])) {
        return $fail(preg_replace('/^changes\[0\]: /', '', (string) $input['error']));
    }

    $change = $input['rows'][0];
    $unread = empty($action['approved']) ? ws_flow_unread_turned_on(array('record_type' => $type, 'record_id' => (int) $action['id'], 'fields' => json_encode($change['fields']))) : '';

    // Nobody presses here either.
    if ($unread !== '') {
        return $fail(ws_flow_unread_refusal($unread));
    }

    // Nobody reads a card here: the booking of a cancelled order goes with it
    // only when the action itself says so.
    // So is what the Cancel window asks about the stock.
    $change['fields'] = ws_order_restock_unasked(ws_order_booking_unasked($change['fields'], (array) $action['fields']), (array) $action['fields']);

    $record = ws_change_record($type, (int) $action['id']);

    if ($record === null) {
        return $fail(lang('The record is gone.'));
    }

    $values = array();

    foreach ($change['fields'] as $item) {
        $values[$item['name']] = $item['to'];
    }

    if ($change['action'] === 'delete') {
        $values = array();
    }

    // The writers log in words about Claude; this run logs its own line. The
    // sentences a writer leaves on the record itself (a cancellation reason,
    // the note on a deleted offer) name this action instead (ws_change_source()).
    $GLOBALS['ws_change_log_quiet'] = true;
    ws_change_source(array('kind' => 'scheduled', 'name' => (string) $row['name']));
    $done = ws_change_write($viewer, $type, $change['action'], $record, $values, empty($action['approved']) ? true : 'approved');
    ws_change_source(false);
    $GLOBALS['ws_change_log_quiet'] = false;

    if (!$done['ok']) {
        return $fail($done['error']);
    }

    $name = ws_change_record_name($type, $record);
    $lines = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

    foreach ($change['fields'] as $item) {
        $field = ws_change_field($types[$type], (string) $item['name']);

        if ($field !== null) {
            $lines[] = $field[2] . ': “' . implode('” → “', ws_change_pair_said($type, $field, $item, 120)) . '”';
        }
    }

    $text = ($change['action'] === 'delete')
        ? lang(array('string' => '{var:1} deleted', 'vars' => '“' . $name . '”'))
        : lang(array('string' => '{var:1} changed ({var:2})', 'vars' => array('“' . $name . '”', implode(', ', $lines))));
    $log = $text;
    $decision_id = 0;
    $channel = ((int) $row['channel_id'] > 0) ? ws_channel($row['channel_id']) : null;
    $named = true;

    // Written in a channel, the run's sentence is read there as well
    // (ws_scheduled_report(), {{result}} in a follow-up): it keeps the
    // decision's rule. The Site Log keeps the whole sentence, and so does a
    // flow's box, which has no channel (ws_step_result_shown()).
    if ((int) $row['channel_id'] > 0) {
        $label = (($types[$type]['tag'] === '') && ($change['action'] !== 'delete') && function_exists('ws_assist_up_record_label')) ? ws_assist_up_record_label($type, (int) $action['id']) : '';
        $named = ws_change_decision_named($viewer, $type, $record, $channel, array('action' => $change['action'], 'id' => (int) $action['id'], 'values' => $values));
        $said = ws_scheduled_change_said($types, $type, $change['action'], $change['fields'], $values, $record, (int) $action['id'], $done, (string) $row['name'], $label, $named,
            ws_ai_pk_own_talk($channel, (int) $viewer['id']));
        $text = $said['text'];
    }

    // A product taken off sale that goes on being sold: nobody is at the
    // screen, so the run's line and the log say it. The log and a flow's box
    // name the bundles; in a channel a tag does, which the plain text gives by
    // its number.
    $off_sale = ws_off_sale_facts_after($type, $change['action'], $record, $values, $done);
    $goes_on = ws_off_sale_said($off_sale);

    if ($goes_on !== '') {
        $plain = pg_product_off_sale_sentence($off_sale, false);
        $log .= '. ' . $plain;
        // Beside a record the channel's readers could not open, neither.
        $goes_on = $named ? $goes_on : '';
        $text .= ($goes_on === '') ? '' : '. ' . (((int) $row['channel_id'] > 0) ? preg_replace('/<#[a-z_]+:([0-9]+)>/', '#$1', $goes_on) : $plain);
    }

    // The other ways in of an account given another e-mail address: a
    // channel's run line and decision say them only in the person's own talk
    // (user_ways_in_line.php).
    $ways_in = ws_ways_in_after($viewer, $type, $change['action'], $record, $values);
    $ways_in_shown = ($ways_in !== '') && ((int) $row['channel_id'] > 0) && ws_ways_in_decision($viewer, $channel);

    if ($ways_in_shown) {
        $log .= '. ' . $ways_in;
        $text .= '. ' . $ways_in;
    }

    // Nobody is at the screen: what the write had to say beside the change
    // stands under the line in the channel, each reader by their own right,
    // and in no message's text. The log keeps it, and so does a flow's box
    // without a channel, for the flow's owner; what such a box hands to the
    // boxes after it is `own`, without it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said_line.php');
    $said_beside = ws_change_said_beside($type, (int) $action['id'], ws_change_notice_lines($done), $done, $ways_in_shown ? '' : $ways_in);
    $beside = $said_beside ? '. ' . implode(' ', array_column($said_beside, 'text')) : '';
    $own = $text;
    $log .= $beside;
    $text .= ((int) $row['channel_id'] > 0) ? '' : $beside;

    if ($channel && ws_can_post_channel($viewer, $channel)) {
        $body = $said['body'] . (($goes_on !== '') ? "\n" . $goes_on : '') . ($ways_in_shown ? "\n" . $ways_in : '');
        $sent = ws_message_send($viewer, $channel, mb_substr($body, 0, WS_MESSAGE_MAX), array('kind' => 'decision', 'parent_id' => (int) $row['message_id'], 'unattended' => true));

        if ($sent['ok']) {
            $decision_id = (int) $sent['message_id'];
            db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $decision_id . "'");
            ws_change_said_line_keep($viewer, $row, $type, array('id' => (int) $action['id']) + $change, $decision_id, $said_beside);
        }
    }

    log_activity(lang(array('string' => 'scheduled action “{var:1}”: {var:2}', 'vars' => array($row['name'], $log))), ws_person_name($viewer['id']));

    return array('ok' => true, 'text' => $text, 'message_id' => $decision_id, 'data' => array('record_id' => (int) $action['id']))
        + (($text !== $own) ? array('own' => $own) : array());
}

/**
 * Brings the customer of a submitted form into a channel, with the
 * creator's rights: the contact the form tied the submission to, else the
 * one with its e-mail address (ws_lead_contact_find()). A channel about that
 * customer the creator reads is reused and told the form came; else one is
 * opened for the customer with the "New customer" template, within
 * WS_SCHEDULED_LEAD_HOURLY an hour. Two contacts of one person stay for the
 * contacts screen's duplicates and merge to settle.
 *
 * @param array $viewer  the creator
 * @param array $action  private, user_ids
 * @param array $context event, event_payload (form.submitted)
 * @return array ok, text, message_id, channel_id
 */
function ws_scheduled_lead($viewer, $action, $context)
{
    $fail = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0);
    };

    $payload = (array) ($context['event_payload'] ?? array());
    $submission = ws_lead_submission_of((string) ($context['event'] ?? ''), $payload);

    if ($submission === null) {
        return $fail(lang('Only a submitted form brings a customer in.'));
    }

    $contact_id = ws_lead_contact_find($submission);

    if ($contact_id <= 0) {
        return $fail(lang('The submitted form names no contact, and no contact has its e-mail address.'));
    }

    $form_name = trim((string) preg_replace('/\s+/u', ' ', (string) ($payload['form_name'] ?? '')));
    $form_name = ($form_name !== '') ? mb_substr($form_name, 0, 100) : lang('a form');

    // The customer's own channel, the newest one the creator reads.
    $channels = array_filter(ws_customer_channels('contact', $contact_id), function ($channel) use ($viewer) {
        return ws_can_read_channel($viewer, $channel);
    });
    $channel_id = ws_lead_channel_pick($channels);

    if ($channel_id > 0) {
        $channel = ws_channel($channel_id);
        ws_message_system($channel_id, lang(array('string' => 'The customer sent the form “{var:1}”.', 'vars' => $form_name)));

        return array('ok' => true, 'text' => lang(array('string' => 'the customer was brought into #{var:1}', 'vars' => $channel['name'])), 'message_id' => 0, 'channel_id' => $channel_id);
    }

    $recent = (int) db_value("SELECT COUNT(*) FROM ws_channels
        WHERE created_by = '" . (int) $viewer['id'] . "' AND created_at > '" . (time() - 3600) . "' AND contact_id > 0");

    if ($recent >= WS_SCHEDULED_LEAD_HOURLY) {
        return $fail(lang(array('string' => 'At most {var:1} channels for customers are opened an hour, so none was opened for this one.', 'vars' => WS_SCHEDULED_LEAD_HOURLY)));
    }

    $template = ws_template('builtin:new_customer');

    if (!$template) {
        return $fail(lang('That template could not be found.'));
    }

    $contact = db_item("SELECT first_name, last_name, company, email_address FROM contacts WHERE id = '" . $contact_id . "'");
    $made = null;

    foreach (ws_lead_channel_names(ws_lead_channel_name(is_array($contact) ? $contact : array(), $contact_id)) as $name) {
        if (!ws_channel_name_taken($name)) {
            $made = ws_channel_create($viewer, array(
                'name'          => $name,
                'kind'          => !empty($action['private']) ? 'private' : 'public',
                'customer_type' => 'contact',
                'customer_id'   => $contact_id,
                'members'       => ws_scheduled_people($action['user_ids'] ?? array()),
            ));
            break;
        }
    }

    if ($made === null) {
        return $fail(lang('There are already channels with every name tried for this customer.'));
    }

    if (!$made['ok']) {
        return $fail(lang(array('string' => 'The channel could not be opened: {var:1}', 'vars' => $made['error'])));
    }

    $channel = ws_channel($made['channel_id']);
    ws_message_system($made['channel_id'], lang(array('string' => 'Opened for the customer who sent the form “{var:1}”.', 'vars' => $form_name)));
    $applied = ws_template_apply($viewer, $channel, $template, array('new_channel' => true, 'unattended' => true));
    $text = lang(array('string' => '#{var:1} opened for the customer', 'vars' => $channel['name']));

    if (!$applied['ok']) {
        $text .= '; ' . lang(array('string' => 'the template could not be applied: {var:1}', 'vars' => $applied['error']));
    }

    return array('ok' => true, 'text' => $text, 'message_id' => 0, 'channel_id' => (int) $made['channel_id']);
}

/**
 * The texts of the scheduled actions on the screens.
 *
 * @return array key => text
 */
function ws_scheduled_js_strings()
{
    return array(
        'sa_title'          => lang('Scheduled actions'),
        'sa_record_search'  => lang('Search by name or number'),
        'sa_record_choose'  => lang('Choose one from the list, or leave this field empty.'),
        'sa_next'           => lang('Next'),
        'sa_last'           => lang('Last run'),
        'sa_runs'           => lang('Runs'),
        'sa_pause'          => lang('Pause'),
        'sa_resume'         => lang('Resume'),
        'sa_cancel'         => lang('Cancel it'),
        'sa_cancel_confirm' => lang('Cancel this scheduled action? It will not run again.'),
        'sa_cancel_no'      => lang('Do Not Cancel'),
        'sa_run_now'        => lang('Run now'),
        'sa_run_now_confirm' => lang('Run this scheduled action now? Its rules are checked first, as on its time.'),
        'sa_history'        => lang('History'),
        'sa_no_history'     => lang('It has not run yet.'),
        'sa_empty'          => lang('No scheduled actions yet. Write one from the + menu of a channel\'s writing box, or from a note.'),
        'sa_staff_only'     => lang('Only staff see what a scheduled action does.'),
        'sa_in_channel'     => lang('Written in'),
        'sa_in_note'        => lang('Written in the note'),
        'sa_started_by'     => lang('Started by'),
        'sa_show_canvas'    => lang('Show on canvas'),
        'sa_canvas_back'    => lang('Back to scheduled actions'),
        'sa_canvas_help'    => lang('Shown read-only. Change it with Edit.'),
        'sa_canvas_label'   => lang('The parts of the scheduled action, in order'),
        'sa_canvas_starts'  => lang('Starts'),
        'sa_canvas_retry'   => lang('Starts itself again'),
        'sa_canvas_retry_on' => ws_js_template('Starts itself again when: {var:1}', 1),
        'sa_all'            => lang('All'),
        'sa_state_active'   => lang('Set to run'),
        'sa_state_paused'   => lang('Paused'),
        'sa_state_done'     => lang('Done'),
        'sa_state_failed'   => lang('Failed'),
        'sa_state_cancelled' => lang('Cancelled'),
        'sa_by_hand'        => lang('by hand'),
        'sa_by'             => lang('Written by'),
        'sa_help'           => lang('A scheduled action runs by itself when its time comes: a channel that is open asks for it within seconds, and the site\'s general job runs it otherwise. For it to run on the minute when nobody has the workspace open, the general job has to be scheduled every minute.'),
        'sa_money_help'     => lang('An amount, like 1250.50'),
        'sa_yes'            => lang('Yes'),
        'sa_no'             => lang('No'),
        'sa_duplicate'      => lang('Duplicate'),
    );
}
