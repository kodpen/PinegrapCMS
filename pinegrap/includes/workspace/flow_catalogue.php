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
 * objects rather than of ids.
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
        'change.fields'     => array('type' => 'object'),
        // A record's number, or one value alone such as {{trigger.record_id}}.
        'change.id'         => array('type' => 'text'),
        'condition.rule'    => array('type' => 'object'),
        'report.metrics'    => array('of' => 'object'),
        'for_each.fields'   => array('of' => 'text'),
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
        'delay.passed'       => array('go', 'end'),
        'email.recipient'    => ws_flow_mail_recipients(),
        'email.purpose'      => ws_flow_mail_purposes(),
        'sms.recipient'      => ws_step_sms_recipients(),
        'sms.purpose'        => ws_step_sms_purposes(),
        'whatsapp.recipient' => ws_step_whatsapp_recipients(),
        'webhook.format'     => array('generic', 'text', 'discord'),
        'web_check.mode'     => array('status', 'ssl'),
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
        // A derived value box's rule: join first, as ws_flow_derived_normalize() keeps an unknown one.
        'value.rule'         => array_values(array_unique(array_merge(array('join'), array_keys(ws_flow_derived_rules())))),
        'value.op'           => ws_flow_derived_operators(),
        'value.format'       => ws_flow_derived_formats(),
        'for_each.mode'      => array('list', 'count'),
        'ai.mode'            => ws_step_ai_modes(),
        'assist.mode'        => ws_step_assist_modes(),
        'assist.overlap'     => array('skip', 'queue'),
        'contact_group.way'  => ws_step_contact_group_ways(),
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

        $setting = (array) ($overrides[$kind . '.' . $key] ?? array()) + array('type' => $type, 'blank' => false);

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
 * settings that take {{node.ID.FIELD}}) and settings.
 *
 * @return array[]
 */
function ws_flow_kind_catalogue()
{
    $steps = function_exists('ws_step_kinds') ? ws_step_kinds() : array();
    $out = array();

    foreach (ws_flow_kinds() as $kind => $info) {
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
        'task.timeout'    => 'the hours, 1-' . (defined('WS_FLOW_TIMEOUT_MAX') ? WS_FLOW_TIMEOUT_MAX : 720) . ', after which a task still open leaves the box on its timeout outcome; empty for none',
        'task.stage_id'   => 'the board column of the channel the task opens in, 0 for the first',
        'change.fields'   => 'an object of field => new value for the kind of record in record, as workspace.changes.propose takes fields (money in minor units, dates YYYY-MM-DD), values allowed, such as {"status":"complete","notes":"{{node.ID.answer}}"}; none with action delete',
        'report.metrics'  => 'up to 20 counts, each {"key":"stock_low","param":5}: key a count the flow\'s owner may read (the same key as {{count:KEY}} in a text), param the number it takes (the stock level of stock_low), else 0',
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
    $builder = ((int) $flow['owner_id'] === (int) ($viewer['id'] ?? 0)) ? ws_flow_builder_kind($viewer) : '';

    return array(
        'problems' => array_merge(ws_flow_problems($draft), ws_flow_workspace_problems(ws_enabled(), $draft), ws_flow_member_problems($builder, $draft)),
        'warnings' => ws_flow_warnings($draft),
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
