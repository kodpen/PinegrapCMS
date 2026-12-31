<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a flow is built from, for whoever builds one without the
 * canvas (an application, an assistant over MCP): every kind of box with the
 * outcomes its arrows may leave on, the values it gives the boxes after it
 * and its settings, read from the normalizers the draft is kept through, so
 * the catalogue cannot drift from what a save keeps; and a draft looked at
 * as publishing would look at it, without publishing it.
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
 * The settings whose type a box's empty settings do not show: a number left
 * empty for none (kept as ''), a set of named values, and the lists of
 * objects rather than of ids. "*.key" stands for the same setting on every
 * box that keeps it.
 *
 * @return array "kind.key" => type, blank, of
 */
function ws_flow_setting_overrides()
{
    $blank_integer = array('type' => 'integer', 'blank' => true);

    return array(
        'task.due_in'       => $blank_integer,
        'task.timeout'      => $blank_integer,
        'task_open.due_in'  => $blank_integer,
        'delay.amount'      => $blank_integer,
        'approval.closes_in' => $blank_integer,
        'mcp.closes_in'     => $blank_integer,
        'change.closes_in'  => $blank_integer,
        // The minutes a step box waits before it tries again (ws_flow_retry_normalize()).
        '*.retry_after'     => $blank_integer,
        'change.fields'     => array('type' => 'object'),
        // A record's number, or one value alone such as {{trigger.record_id}}.
        'change.id'         => array('type' => 'text'),
        'condition.rule'    => array('type' => 'object'),
        'report.metrics'    => array('of' => 'object'),
        'for_each.fields'   => array('of' => 'text'),
        'constants.rows'    => array('of' => 'object'),
        'ai.classes'        => array('of' => 'text'),
        'split.arms'        => array('of' => 'object'),
        'web.fields'        => array('of' => 'object'),
        'assist.memory'     => array('type' => 'object'),
        'assist.filters'    => array('of' => 'object'),
        // Area key => what it is narrowed to; the "Do not touch" records;
        // the web addresses read; the checklist read from the instruction.
        'assist.scope'      => array('type' => 'object'),
        'assist.never'      => array('of' => 'object'),
        'assist.web'        => array('of' => 'text'),
        'assist.checks'     => array('of' => 'text'),
    );
}

/**
 * The settings that take one of a few words, each kept by its normalizer
 * and any other word replaced by the first (tests/workspace_flow_catalogue_test.php
 * holds the two together).
 *
 * @return array "kind.key" => string[]
 */
function ws_flow_setting_values()
{
    $priorities = array('normal', 'low', 'high', 'urgent');

    return array(
        'task.priority'      => $priorities,
        'task_open.priority' => $priorities,
        'delay.unit'         => array_keys(ws_flow_delay_units()),
        'delay.mode'         => array('for', 'until'),
        'delay.side'         => array('before', 'after'),
        'delay.passed'       => array('go', 'end'),
        'email.recipient'    => ws_flow_mail_recipients(),
        'email.purpose'      => ws_flow_mail_purposes(),
        'sms.recipient'      => ws_step_sms_recipients(),
        'sms.purpose'        => ws_step_sms_purposes(),
        'whatsapp.recipient' => ws_step_whatsapp_recipients(),
        'webhook.format'     => array('generic', 'text', 'discord'),
        'web_check.mode'     => array('status', 'ssl'),
        'set_variable.op'    => array_keys(ws_flow_set_variable_ops()),
        'task_digest.mode'   => array('mine', 'channel'),
        'task_digest.only'   => array('open', 'week', 'overdue', 'stale'),
        'change.action'      => array('update', 'delete'),
        'approval.rule'      => array('any', 'all'),
        'row.what'           => array_keys(ws_flow_row_whats()),
        // How a row box finds its row: by its id first, as a box saved before the choice meant.
        'row_set.by'         => ws_step_row_bys(),
        'row_get.by'         => ws_step_row_get_bys(),
        // How conditions join, all first; how rows are sorted, ascending first.
        'row_get.match'      => ws_wtable_where_joins(),
        'rows_get.match'     => ws_wtable_where_joins(),
        'rows_get.dir'       => ws_wtable_sort_directions(),
        'records_find.match' => ws_wtable_where_joins(),
        // The newest record first.
        'records_find.dir'   => array_reverse(ws_wtable_sort_directions()),
        // A derived value box's rule: join first, as ws_flow_derived_normalize() keeps an unknown one.
        'value.rule'         => array_values(array_unique(array_merge(array('join'), array_keys(ws_flow_derived_rules())))),
        'value.op'           => ws_flow_derived_operators(),
        'value.format'       => ws_flow_derived_formats(),
        'for_each.mode'      => array('list', 'count'),
        'ai.mode'            => ws_step_ai_modes(),
        'assist.mode'        => ws_step_assist_modes(),
        'assist.overlap'     => array('skip', 'queue'),
        'contact_group.way'  => ws_step_contact_group_ways(),
        // What Approve asks for; what a job does with its proposals at its
        // deadline; whether it goes on when some proposals were turned down.
        'approval.answer'    => array('none', 'text', 'number'),
        'assist.on_close'    => array('dismiss', 'apply'),
        'assist.partial'     => array('go', 'none'),
        // An unknown repeat is kept and refused by the time rule's check
        // (ws_scheduled_rule_input()), never turned into once in silence.
        'schedule.repeat'    => array_keys(ws_scheduled_repeats()),
    );
}

/**
 * The settings of one kind of box, in the order its normalizer keeps them:
 * the key, its type (text, integer, boolean, list or object), blank (an
 * integer left empty for none), of (what a list holds: integer or object)
 * and values (the words it takes, or null). Pure.
 *
 * @param string $kind
 * @param array  $empty ws_flow_config_normalize($kind, array())
 * @return array[]
 */
function ws_flow_kind_settings($kind, $empty)
{
    $overrides = ws_flow_setting_overrides();
    $words = ws_flow_setting_values();
    $out = array();

    foreach ($empty as $key => $value) {
        if (is_bool($value)) {
            $type = 'boolean';
        } elseif (is_int($value)) {
            $type = 'integer';
        } elseif (is_array($value)) {
            $type = (empty($value) || array_keys($value) === range(0, count($value) - 1)) ? 'list' : 'object';
        } else {
            $type = 'text';
        }

        $setting = (array) ($overrides[$kind . '.' . $key] ?? $overrides['*.' . $key] ?? array()) + array('type' => $type, 'blank' => false);

        $out[] = array(
            'key'    => (string) $key,
            'type'   => $setting['type'],
            'blank'  => (bool) $setting['blank'],
            'of'     => ($setting['type'] === 'list') ? (string) ($setting['of'] ?? 'integer') : null,
            'values' => $words[$kind . '.' . $key] ?? null,
        );
    }

    return $out;
}

/**
 * Every kind of box a flow knows, as ws_flow_kinds() has it, with its
 * settings: kind, label, starts (it starts the flow), step (a scheduled
 * action's step), outcomes, outputs (key, type, label; a web check's carry
 * the mode they belong to, a report adds one per count it sends), texts (the
 * settings that take {{node.ID.FIELD}}) and settings. A kind the canvas does
 * not draw yet is left out (ws_flow_kinds_unfinished()).
 *
 * @return array[]
 */
function ws_flow_kind_catalogue()
{
    $steps = function_exists('ws_step_kinds') ? ws_step_kinds() : array();
    $out = array();

    foreach (array_diff_key(ws_flow_kinds(), array_flip(ws_flow_kinds_unfinished())) as $kind => $info) {
        $outputs = array();

        foreach ((array) $info['outputs'] as $output) {
            $outputs[] = array(
                'key'   => (string) $output['key'],
                'type'  => (string) $output['type'],
                'label' => (string) $output['label'],
                'mode'  => isset($output['mode']) ? (string) $output['mode'] : null,
            );
        }

        $settings = ws_flow_kind_settings($kind, ws_flow_config_normalize($kind, array()));

        // Kept with one event alone (ws_flow_anchor_normalize()), so an empty
        // box does not show them. Their meaning goes to Pinegrap AI as well.
        if ($kind === 'event') {
            $settings[] = array('key' => 'untracked', 'type' => 'boolean', 'blank' => false, 'of' => null, 'values' => null, 'hint' => ws_flow_setting_shapes()['event.untracked']);
            $settings[] = array('key' => 'days_before', 'type' => 'integer', 'blank' => false, 'of' => null, 'values' => null, 'hint' => ws_flow_setting_shapes()['event.days_before']);
        }

        // A start box also keeps when a run tells the flow's owner it ended,
        // kept by the graph's normalizer rather than the box's
        // (ws_flow_graph_normalize()).
        if (!empty($info['trigger'])) {
            $settings[] = array('key' => 'tell', 'type' => 'text', 'blank' => false, 'of' => null, 'values' => ws_flow_tell_choices());
        }

        $out[] = array(
            'kind'     => (string) $kind,
            'label'    => (string) $info['label'],
            'starts'   => !empty($info['trigger']),
            'step'     => !empty($info['step']),
            'outcomes' => array_values(array_map('strval', (array) $info['outcomes'])),
            'outputs'  => $outputs,
            'texts'    => array_values(array_map('strval', (array) ($info['texts'] ?? $steps[$kind]['texts'] ?? array()))),
            'settings' => $settings,
        );
    }

    return $out;
}

/**
 * The shape of the settings whose type alone says too little and that
 * Pinegrap AI's hints (ws_flow_ai_catalogue_hints()) leave out: what an
 * object or a list of objects holds, with an example, for whoever builds a
 * flow over the API. Pure.
 *
 * @return array "kind.key" => text ("*.tell" for every start box)
 */
function ws_flow_setting_shapes()
{
    $areas = ws_assist_area_rows();
    $narrowed = array();

    foreach ($areas as $key => $row) {
        if ($row['narrow'] !== '') {
            $narrowed[$row['narrow']][] = $key;
        }
    }

    return array(
        '*.tell'          => 'when a run\'s end tells the flow\'s owner: every run, failures (only a run that failed) or never',
        'event.untracked' => 'with event order.shipped only: true starts the flow also for an address marked shipped without a tracking number, so the customer hears of every shipment; left out, only a recorded number starts it',
        'event.days_before' => 'with event access.ending only: how many days before the last day of a customer\'s bought access the flow starts, 1-' . PG_EVENT_DAYS_BEFORE_MAX . '; left out, ' . PG_EVENT_DAYS_BEFORE . '. A send time is a wait box after the start',
        'task.timeout'    => 'the hours, 1-' . (defined('WS_FLOW_TIMEOUT_MAX') ? WS_FLOW_TIMEOUT_MAX : 720) . ', after which a task still open leaves the box on its timeout outcome; empty for none',
        'task.stage_id'   => 'the board column of the channel the task opens in, 0 for the first',
        'change.fields'   => 'an object of field => new value for the kind of record in record, as workspace.changes.propose takes fields (money in minor units, dates YYYY-MM-DD), values allowed, such as {"status":"complete","notes":"{{node.ID.answer}}"}; none with action delete',
        'report.metrics'  => 'up to 20 counts, each {"key":"stock_low","param":5}: key a count the flow\'s owner may read (the same key as {{count:KEY}} in a text), param the number it takes (the stock level of stock_low), else 0',
        'constants.rows'  => 'up to ' . WS_FLOW_CONSTANTS_MAX . ' values, each {"key":"vat_rate","type":"number","value":"18"}: key lower case letters, digits and _, not starting with a digit, once; type ' . implode(' or ', ws_flow_constant_types()) . '; value up to ' . WS_FLOW_CONSTANT_LENGTH . ' characters; read as {{node.ID.KEY}}',
        'web.fields'      => 'up to ' . WS_FLOW_WEB_FIELDS_MAX . ' fields of the posted body, each {"key":"order_no","type":"text"}: key lower case letters, digits and _, not starting with a digit, once; type text or number; read as {{trigger.KEY}}',
        'assist.areas'    => 'the level of each area, {"page_info":"propose","products":"read"}: areas ' . implode(', ', array_keys($areas)) . '; levels ' . implode(', ', ws_assist_levels()) . '; an area left out keeps its level',
        'assist.scope'    => 'what an area is narrowed to, {"page_info":{"folder":12},"records":{"forms":[34]},"translations":{"languages":["de"]}}: '
            . implode(', ', $narrowed['folder'] ?? array()) . ' by a page folder id; ' . implode(', ', $narrowed['forms'] ?? array()) . ' by up to ' . WS_ASSIST_SCOPE_FORMS_MAX . ' custom form page ids; '
            . implode(', ', $narrowed['languages'] ?? array()) . ' by up to ' . WS_ASSIST_SCOPE_LANGUAGES_MAX . ' language codes; an area left out is not narrowed',
        'assist.never'    => 'records the job never changes, up to ' . WS_ASSIST_NEVER_MAX . ' of {"type":"page","id":12,"label":"Home"}',
        'assist.web'      => 'up to ' . WS_ASSIST_OUTSIDE_WEB_MAX . ' http(s) addresses the job may read',
        'assist.checks'   => 'read from instruction, one per line starting with "[ ]", up to ' . WS_ASSIST_CHECKS_MAX . '; what is sent here is not kept',
        'assist.fallback' => '{"assistant":"model:ID","after":15}: the assistant (written as assistant, not the box\'s own) the job goes to when the first has not answered after that many minutes (' . WS_ASSIST_FALLBACK_MIN . '-' . WS_ASSIST_FALLBACK_MAX . '); assistant "" for none',
        'assist.second'   => '{"assistant":"model:ID"}: a second assistant, not the box\'s own, that looks the proposals over; "" for none',
        'assist.tokens'   => 'the job\'s token budget: {"kind":"none"}, {"kind":"share","value":10} a percent (1-100) of Pinegrap AI\'s daily allowance, or {"kind":"number","value":50000} tokens (at most ' . WS_ASSIST_TOKENS_MAX . ') for another assistant',
        'assist.deciders' => 'who decides the proposals: {"kind":"owner"} the flow\'s owner, {"kind":"channel"} the members of channel_id, or {"kind":"chosen","ids":[4,7],"need":"one"} up to ' . WS_ASSIST_DECIDERS_MAX . ' user ids, need all when every one of them must',
        'assist.hours'    => 'the hours changes may be applied, in the site\'s time zone: {"days":[1,2,3,4,5],"from":"09:00","to":"18:00"}; days 1 Monday to 7 Sunday; the same time twice is the whole day, an end before the start runs over midnight; every day, all day, unless set',
    );
}

/**
 * The catalogue as the API hands it out: Pinegrap AI's hints
 * (ws_flow_ai_catalogue_hints()) with the shapes of
 * ws_flow_setting_shapes() over them, so a setting's 'hint' says what it
 * holds and a kind's what it does. Pure.
 *
 * @param array[]  $catalogue ws_flow_kind_catalogue()
 * @param string[] $subjects  the kinds of record a run may be about
 * @return array[]
 */
function ws_flow_kind_catalogue_hinted($catalogue, $subjects)
{
    $catalogue = ws_flow_ai_catalogue_hints($catalogue, $subjects);
    $shapes = ws_flow_setting_shapes();

    foreach ($catalogue as $at => $kind) {
        foreach ((array) $kind['settings'] as $index => $setting) {
            $shape = $shapes[$kind['kind'] . '.' . $setting['key']] ?? (!empty($kind['starts']) ? ($shapes['*.' . $setting['key']] ?? null) : null);

            if ($shape !== null) {
                $catalogue[$at]['settings'][$index]['hint'] = $shape;
            }
        }
    }

    return $catalogue;
}

/**
 * What stops a draft from being published and what is only worth a look,
 * as the canvas shows them (ws_flow_detail()): the graph's problems, a box
 * that needs the Workspace while it is off, and for a role-3 owner reading
 * their own flow a box their flows may not hold; the warnings apart.
 *
 * @param array $viewer
 * @param array $flow  ws_flows row
 * @param array $draft its draft graph
 * @return array problems, warnings (ws_flow_problem() rows)
 */
function ws_flow_draft_checks($viewer, $flow, $draft)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_tools_api.php');
    $builder = ((int) $flow['owner_id'] === (int) ($viewer['id'] ?? 0)) ? ws_flow_builder_kind($viewer) : '';

    return array(
        'problems' => array_merge(ws_flow_list_problems(ws_flow_problems($draft), $draft, (int) $flow['owner_id'], 'ws_flow_list_refusal', null, (int) ($flow['id'] ?? 0)), ws_flow_workspace_problems(ws_enabled(), $draft), ws_flow_member_problems($builder, $draft),
            ws_step_post_box_draft_problems((int) $flow['owner_id'], $draft)),
        'warnings' => array_merge(ws_flow_warnings($draft), ws_step_assist_left_warnings((int) $flow['owner_id'], $draft, (int) ($flow['channel_id'] ?? 0)), ws_assist_tools_api_warnings((int) $flow['owner_id'], $draft)),
    );
}

/**
 * A flow's draft looked at as publishing it would look at it, nothing
 * written: its problems and warnings as the canvas shows them
 * (ws_flow_draft_checks()) for whoever may change it, and for its owner also
 * the checks made with their rights now (ws_flow_publish_check()), whose
 * first refusal is answered. A colleague the flow is shared with at edit
 * does not publish it, so only the problems are theirs.
 *
 * @param array $viewer
 * @param array $flow ws_flow_for() with access
 * @return array ok, error, status, field; problems, warnings, publishable, refusal ('' for none), checked_rights
 */
function ws_flow_validate($viewer, $flow)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    if (ws_flow_access($viewer, $flow) !== 'edit') {
        return ws_flow_refusal(lang('Only the owner of a flow can change it.'), 403);
    }

    $checks = ws_flow_draft_checks($viewer, $flow, ws_flow_graph_of($flow));
    $problems = $checks['problems'];
    $owner = ws_flow_share_manager($viewer, $flow);
    $refusal = '';

    if ($owner && empty($problems)) {
        $check = ws_flow_publish_check($viewer, $flow);
        $refusal = $check['ok'] ? '' : (string) $check['error'];
    }

    return array(
        'ok'             => true,
        'error'          => '',
        'status'         => 200,
        'field'          => '',
        'problems'       => $problems,
        'warnings'       => $checks['warnings'],
        'publishable'    => $owner && empty($problems) && ($refusal === ''),
        'refusal'        => $refusal,
        'checked_rights' => $owner,
    );
}

/**
 * The kinds of box a person may add, in the catalogue's order, as the
 * canvas palette offers them (paletteItems() and memberKind() in
 * workspace_flow.js): never a kind no new box is made of
 * (ws_flow_kinds_not_offered()); a role-3 member only their own kinds; with
 * the Workspace off none that needs it; and a box whose choices are empty
 * for the person (no table they read, no MCP server, Pinegrap AI or SMS not
 * set up) not at all. Pure.
 *
 * @param string[] $kinds  every kind, ws_flow_kinds() order
 * @param array    $config ws_flow_js_config() for mode flows
 * @return string[]
 */
function ws_flow_choice_kinds($kinds, $config)
{
    $steps = is_array($config['steps'] ?? null) ? $config['steps'] : array();
    $count = function ($key) use ($steps) {
        return count((array) ($steps[$key] ?? array()));
    };
    $edit_tables = array_filter((array) ($steps['tables'] ?? array()), 'ws_flow_table_writable');
    $needs = array(
        'mcp'           => $count('mcp') > 0,
        'row'           => $count('tables') > 0,
        'row_get'       => $count('tables') > 0,
        'rows_get'      => $count('tables') > 0,
        'row_add'       => !empty($edit_tables),
        'row_set'       => !empty($edit_tables),
        'no_order'      => !empty($steps['no_order']),
        'record_get'    => $count('reads') > 0,
        'records_find'  => $count('reads') > 0,
        'list_records'  => $count('list_pages') > 0,
        'contact_group' => $count('groups') > 0,
        'ai'            => !empty($steps['ai']),
        'write_post'    => !empty($steps['ai']) && ($count('posts') > 0),
        'sms'           => !empty($steps['sms']),
        'whatsapp'      => !empty($steps['whatsapp']),
        'agent'         => $count('agents') > 0,
        'assist'        => !empty($steps['assist']),
    );
    $member_kinds = is_array($config['member_kinds'] ?? null) ? $config['member_kinds'] : null;
    $workspace_kinds = (($config['workspace'] ?? true) === false) ? (array) ($config['workspace_kinds'] ?? array()) : array();
    $out = array();

    if (empty($config['build'])) {
        return $out;
    }

    foreach ((array) $kinds as $kind) {
        $kind = (string) $kind;

        if (in_array($kind, ws_flow_kinds_not_offered(), true) || (($member_kinds !== null) && !in_array($kind, $member_kinds, true))
            || in_array($kind, $workspace_kinds, true) || (isset($needs[$kind]) && !$needs[$kind])) {
            continue;
        }

        $out[] = $kind;
    }

    return $out;
}

/**
 * A key => label map as a list of {key, label}. Pure.
 *
 * @param array $map
 * @return array[]
 */
function ws_flow_choice_pairs($map)
{
    $out = array();

    foreach ((array) $map as $key => $label) {
        $out[] = array('key' => (string) $key, 'label' => (string) $label);
    }

    return $out;
}

/**
 * The fields of a kind of record as the condition and change boxes offer
 * them (ws_scheduled_js_config()), as a list: name, kind, label, the words
 * an enum takes with their labels, and whether it is a column of the
 * record's table. Pure.
 *
 * @param array $fields name => kind, label, values, labels, column
 * @return array[]
 */
function ws_flow_choice_fields($fields)
{
    $out = array();

    foreach ((array) $fields as $name => $field) {
        $values = array();

        foreach ((array) ($field['values'] ?? array()) as $value) {
            $values[] = array('key' => (string) $value, 'label' => (string) (((array) ($field['labels'] ?? array()))[$value] ?? $value));
        }

        $out[] = array('name' => (string) $name, 'kind' => (string) ($field['kind'] ?? ''), 'label' => (string) ($field['label'] ?? ''),
            'values' => $values, 'column' => !empty($field['column']));
    }

    return $out;
}

/**
 * What a flow editor chooses from, read from the canvas's own config so the
 * API offers what the panel offers: the start events with their filter, the
 * channels with their board columns and task fields, the values each start
 * gives ({{trigger.KEY}}), the kinds of record a condition looks at and a
 * change changes, the comparisons, the counts a report sends, the ways a
 * time repeats, the events a run leaves on, the limits, and the kinds the
 * person may add. Each list is cut to the person's rights by the config; the
 * records a start's filter offers, each a name, are left out for an
 * application without the scope that reads them (change_scopes.php). Pure.
 *
 * @param array         $config ws_flow_js_config() for mode flows
 * @param string[]      $kinds  every kind, ws_flow_kinds() order
 * @param string[]|null $scopes ws_change_reader_scopes(), null for a person
 * @return array
 */
function ws_flow_choices($config, $kinds, $scopes = null)
{
    $steps = is_array($config['steps'] ?? null) ? $config['steps'] : array();
    $events = is_array($steps['events'] ?? null) ? $steps['events'] : array();
    $triggers = is_array($config['trigger_outputs'] ?? null) ? $config['trigger_outputs'] : array();
    $event_outputs = (array) ($triggers['events'] ?? array());
    $value = function ($output) {
        $choices = array();

        foreach ((array) ($output['values'] ?? array()) as $key => $label) {
            $choices[] = array('key' => (string) $key, 'label' => (string) $label);
        }

        return array('key' => (string) $output['key'], 'type' => (string) $output['type'], 'label' => (string) $output['label'], 'values' => $choices);
    };

    $starts = array();

    foreach ((array) ($events['list'] ?? array()) as $event => $info) {
        $filter = (string) ($info['filter'] ?? '');
        $options = array();

        if ($filter === 'page') {
            foreach ((array) ($events['forms'] ?? array()) as $form) {
                $options[] = array('key' => (string) $form[0], 'label' => (string) $form[1]);
            }
        } elseif (empty($info['per_channel'])) {
            foreach ((array) (($filter === 'status') ? ($events['statuses'] ?? array()) : ($info['options'] ?? array())) as $pair) {
                $options[] = array('key' => (string) $pair[0], 'label' => (string) $pair[1]);
            }
        }

        $fills = ($filter === 'page') ? 'page_id' : ((!empty($info['per_channel']) || !empty($options)) ? 'status' : null);
        $named = ws_change_event_filter_kind($filter);

        if (($named !== '') && !ws_change_kind_read($named, $scopes)) {
            $options = array();
        }

        // The event start's own two values, then those its payload gives,
        // as ws_flow_trigger_outputs() puts them.
        $outputs = array($value(array('key' => 'event', 'type' => 'text', 'label' => lang('What happened'))), $value(array('key' => 'record_id', 'type' => 'number', 'label' => lang('Record'))));
        $keys = array('event', 'record_id');

        foreach ((array) ($event_outputs[$event] ?? array()) as $output) {
            if (!in_array((string) $output['key'], $keys, true)) {
                $keys[] = (string) $output['key'];
                $outputs[] = $value($output);
            }
        }

        $starts[] = array(
            'event'        => (string) $event,
            'label'        => (string) ($info['label'] ?? ''),
            'filter'       => $fills,
            'filter_label' => isset($info['filter_label']) ? (string) $info['filter_label'] : null,
            'options'      => $options,
            'per_channel'  => !empty($info['per_channel']),
            'channel'      => !empty($info['channel']),
            'untracked'    => !empty($info['untracked']),
            'days_before'  => !empty($info['days_before']),
            'task_fields'  => strpos((string) $event, 'workspace.task.') === 0,
            'outputs'      => $outputs,
        );
    }

    $stages = (array) ($events['stages'] ?? array());
    $task_fields = (array) ($steps['task_fields'] ?? array());
    $channels = array();

    foreach ((array) ($events['channels'] ?? array()) as $pair) {
        $id = (int) $pair[0];
        $columns = array();
        $fields = array();

        foreach ((array) ($stages[$id] ?? array()) as $stage) {
            $columns[] = array('id' => (int) $stage[0], 'name' => (string) $stage[1], 'status' => (string) $stage[2]);
        }

        foreach ((array) ($task_fields[$id] ?? array()) as $field) {
            $fields[] = array('id' => (int) $field['id'], 'name' => (string) $field['name'], 'type' => (string) $field['type'], 'options' => (object) (array) $field['options']);
        }

        // The list marks a channel public (#) or private (🔒) before its name.
        $channels[] = array('id' => $id, 'name' => (string) preg_replace('/^(#|🔒 )/u', '', (string) $pair[1]), 'columns' => $columns, 'task_fields' => $fields);
    }

    $start_outputs = array();

    foreach ((array) ($triggers['kinds'] ?? array()) as $kind => $outputs) {
        $start_outputs[] = array('kind' => (string) $kind, 'outputs' => array_map($value, (array) $outputs));
    }

    $records = array();

    foreach ((array) ($steps['records'] ?? array()) as $type => $info) {
        $records[] = array('type' => (string) $type, 'label' => (string) $info['label'], 'tag' => (string) $info['tag'], 'fields' => ws_flow_choice_fields($info['fields'] ?? array()));
    }

    $changes = array();

    foreach ((array) ($steps['changes'] ?? array()) as $type => $info) {
        $changes[] = array('type' => (string) $type, 'label' => (string) $info['label'], 'tag' => (string) $info['tag'],
            'actions' => array_values(array_map('strval', (array) ($info['actions'] ?? array()))), 'fields' => ws_flow_choice_fields($info['fields'] ?? array()));
    }

    $counts = array();

    foreach ((array) ($steps['metrics'] ?? array()) as $metric) {
        $counts[] = array('key' => (string) $metric['key'], 'label' => (string) $metric['label'], 'scope' => (string) $metric['scope']);
    }

    $subjects = array();

    foreach ((array) ($config['subjects'] ?? array()) as $subject) {
        $subjects[] = array('key' => (string) $subject['key'], 'label' => (string) $subject['label']);
    }

    $leave = array();

    foreach ((array) ($config['leave'] ?? array()) as $pair) {
        $leave[] = array('event' => (string) $pair[0], 'label' => (string) $pair[1]);
    }

    $retry = is_array($steps['retry'] ?? null) ? $steps['retry'] : array();
    $limits = array();

    foreach (array('nodes', 'notes', 'frames', 'leave', 'coord', 'constants', 'web_fields') as $key) {
        $limits[$key] = (int) (((array) ($config['limits'] ?? array()))[$key] ?? 0);
    }

    return array(
        'build'           => !empty($config['build']),
        'member'          => !empty($config['member']),
        'workspace'       => ($config['workspace'] ?? true) !== false,
        'kinds'           => ws_flow_choice_kinds($kinds, $config),
        'events'          => $starts,
        'channels'        => $channels,
        'start_outputs'   => $start_outputs,
        'subjects'        => $subjects,
        'records'         => $records,
        'changes'         => $changes,
        'operators'       => ws_flow_choice_pairs($steps['operators'] ?? array()),
        'count_operators' => array_values(array_map('strval', (array) ($steps['counts'] ?? array()))),
        'counts'          => $counts,
        'repeats'         => ws_flow_choice_pairs($steps['repeats'] ?? array()),
        'leave'           => $leave,
        'retry'           => array('kinds' => array_values(array_map('strval', (array) ($retry['kinds'] ?? array()))),
            'max' => (int) ($retry['max'] ?? 0), 'after_max' => (int) ($retry['after_max'] ?? 0)),
        'hours_kinds'     => array_values(array_map('strval', (array) ($steps['hours_kinds'] ?? array()))),
        'limits'          => $limits,
    );
}

/**
 * The lists of ws_flow_choices() a caller may read one at a time (part of
 * GET /workspace/flow-choices); build, member and workspace always come.
 *
 * @return string[]
 */
function ws_flow_choice_parts()
{
    return array('kinds', 'events', 'channels', 'start_outputs', 'subjects', 'records', 'changes', 'operators', 'count_operators',
        'counts', 'repeats', 'leave', 'retry', 'hours_kinds', 'limits');
}

/**
 * The part of ws_flow_choices() a caller asked for, so a client that needs
 * one list does not read all of them: part keeps that list beside build,
 * member and workspace; event keeps the one start event of that name in
 * events; type keeps the one record kind of that type in records and
 * changes. Each left empty narrows nothing, so the whole answer stays the
 * default. Pure.
 *
 * @param array  $choices ws_flow_choices()
 * @param string $part    one of ws_flow_choice_parts(), or '' for all
 * @param string $event   an event name, or '' for all
 * @param string $type    a record type, or '' for all
 * @return array
 */
function ws_flow_choices_part($choices, $part = '', $event = '', $type = '')
{
    $part = (string) $part;
    $event = (string) $event;
    $type = (string) $type;

    if ($event !== '' && isset($choices['events'])) {
        $choices['events'] = array_values(array_filter((array) $choices['events'], function ($row) use ($event) {
            return (string) ($row['event'] ?? '') === $event;
        }));
    }

    if ($type !== '') {
        foreach (array('records', 'changes') as $list) {
            if (isset($choices[$list])) {
                $choices[$list] = array_values(array_filter((array) $choices[$list], function ($row) use ($type) {
                    return (string) ($row['type'] ?? '') === $type;
                }));
            }
        }
    }

    if ($part === '' || !in_array($part, ws_flow_choice_parts(), true)) {
        return $choices;
    }

    $keep = array('build' => true, 'member' => true, 'workspace' => true, $part => true);

    return array_intersect_key($choices, $keep);
}

/**
 * The kinds of a box catalogue a caller asked for (kind of GET
 * /workspace/flow-kinds): the one kind of that name, or every kind when
 * kind is empty. Pure.
 *
 * @param array[] $catalogue ws_flow_kind_catalogue() rows, each with kind
 * @param string  $kind
 * @return array[]
 */
function ws_flow_kind_catalogue_only($catalogue, $kind = '')
{
    $kind = (string) $kind;

    if ($kind === '') {
        return array_values($catalogue);
    }

    return array_values(array_filter($catalogue, function ($row) use ($kind) {
        return (string) ($row['kind'] ?? '') === $kind;
    }));
}
