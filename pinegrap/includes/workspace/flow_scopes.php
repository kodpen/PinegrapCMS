<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an application reads of the boxes of a flow's run. A box
 * may read a record (its name, its fields) and another may pass on what it
 * gave; each is read with the scope that reads that kind of record
 * (change_scopes.php), and without it by what ran, its numbers and its
 * counts. It is decided here, as the boxes are handed out: the run and what
 * its later boxes are given never change. A box of a kind not named in
 * ws_flow_box_reads() is held.
 *
 * Loaded by ws_flow_steps_as_read() and ws_flow_tried_as_read() for an
 * application that does not read every kind of record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

/**
 * Do these scopes read every one of these kinds? A kind that is not tagged
 * (a shipping zone, a menu item) is read with the scope a change to it asks
 * (ws_change_own_scope()); one that is not known, with none.
 *
 * @param string[] $kinds  tags, or types of ws_change_types()
 * @param string[] $scopes
 * @return bool
 */
function ws_flow_kinds_read($kinds, $scopes)
{
    $types = ws_change_types();

    foreach ($kinds as $kind) {
        $read = isset(ws_change_named_kinds()[$kind]) ? ws_change_kind_read($kind, $scopes)
            : (isset($types[$kind]) && in_array(ws_change_own_scope($types[$kind]), $scopes, true));

        if (!$read) {
            return false;
        }
    }

    return true;
}

/**
 * The kinds of record a box reads or names by itself, whatever its texts
 * pass on (ws_flow_config_carries()): none for a box that says its own words
 * and counts, '' for a record whose kind is not known, which no scope reads.
 *
 * @param string $kind
 * @param array  $config
 * @return string[]|null kinds of ws_change_named_kinds(), null for a box
 *                       this list does not name
 */
function ws_flow_box_reads($kind, $config)
{
    switch ((string) $kind) {
        // Their own words, ids and counts, or what a table, a channel, an
        // address on the web or a page open to everybody holds. A change
        // box is asked with its fields (ws_flow_boxes_unread()), an
        // assistant's job names its records as they are read
        // (assist_names.php).
        case 'manual':
        case 'schedule':
        case 'web':
        case 'row':
        case 'join':
        case 'end':
        case 'split':
        case 'delay':
        case 'for_each':
        case 'for_each_end':
        case 'constants':
        case 'value':
        case 'set_variable':
        case 'post':
        case 'sms':
        case 'whatsapp':
        case 'notify':
        case 'task':
        case 'task_open':
        case 'task_digest':
        case 'webhook':
        case 'web_check':
        case 'report':
        case 'checkin':
        case 'start_action':
        case 'start_flow':
        case 'approval':
        case 'mcp':
        case 'row_add':
        case 'row_set':
        case 'row_get':
        case 'rows_get':
        case 'list_records':
        case 'ai':
        case 'agent':
        case 'assist':
        case 'change':
            return array();

        // What was written may name any record.
        case 'mention':
            return array('');

        case 'event':
            return ws_flow_event_reads((string) ($config['event'] ?? ''), null);

        case 'no_order':
            return array('contact', 'order');

        case 'record_get':
        case 'records_find':
            $record = (string) ($config['record'] ?? '');

            return array(($record === 'erp_invoice') ? 'invoice' : $record);

        case 'contact_group':
            return array('contact_group');

        case 'lead':
            return array('contact', 'form');

        case 'write_post':
            return array('form');

        case 'email':
            return array_merge(((int) ($config['page_id'] ?? 0) > 0) ? array('page') : array(),
                ((string) ($config['recipient'] ?? '') === 'group') ? array('contact_group') : array());

        case 'condition':
            $rule = (array) ($config['rule'] ?? array());

            switch ((string) ($rule['type'] ?? '')) {
                case 'workday':
                case 'weekdays':
                case 'hours':
                case 'metric':
                case 'value':
                    return array();

                case 'task_label':
                    return array('task');

                case 'record':
                    $record = (string) ($rule['record'] ?? '');
                    $tag = (string) (ws_scheduled_record_types()[$record]['tag'] ?? '');

                    // The value it is compared with may be another record.
                    $points = ws_change_names_kind($record, (string) ($rule['field'] ?? ''));

                    return array_merge(array(($tag !== '') ? $tag : $record), ($points !== '') ? array($points) : array());
            }

            return array('');
    }

    return null;
}

/**
 * The kinds of record an event tells of: its record's, and the one its
 * filter chooses from (the form, the contact group).
 *
 * @param string     $event
 * @param array|null $payload null where only the event is known
 * @return string[]
 */
function ws_flow_event_reads($event, $payload)
{
    $info = ws_events_catalog()[$event] ?? null;

    // A failed run tells the sentence of one of its boxes.
    if (($info === null) || ($event === 'workspace.flow.run.failed')) {
        return array('');
    }

    $kind = ($payload !== null) ? (string) ws_events_record_of($event, $payload)[0] : '';
    $chosen = ws_change_event_filter_kind($info['filter']);

    return array_merge(array(($kind !== '') ? $kind : (string) $info['record']), ($chosen !== '') ? array($chosen) : array());
}

/**
 * The kinds of record a run is about: what started it, or started the flow
 * that started it, and the contact it was started for. Without a run, what
 * the graph's start boxes tell of.
 *
 * @param array      $graph
 * @param array|null $run ws_flow_runs row
 * @return string[]
 */
function ws_flow_run_reads($graph, $run)
{
    $kinds = array();

    if ($run === null) {
        $all = ws_flow_kinds();

        foreach ((array) ($graph['nodes'] ?? array()) as $node) {
            if (!empty($all[(string) $node['kind']]['trigger'])) {
                $kinds = array_merge($kinds, ws_flow_box_reads($node['kind'], (array) ($node['config'] ?? array())) ?? array(''));
            }
        }

        return $kinds;
    }

    $context = ws_flow_run_context($run);

    if ((string) ($run['subject_type'] ?? '') === 'contact') {
        $kinds[] = 'contact';
    }

    if ((string) ($context['event'] ?? '') !== '') {
        return array_merge($kinds, ws_flow_event_reads((string) $context['event'], is_array($context['event_payload'] ?? null) ? $context['event_payload'] : null));
    }

    // Another flow's box carries the event that started that flow, if any.
    $trigger = (string) ($context['trigger'] ?? '');

    return array_merge($kinds, ($trigger === 'chain') ? array() : (ws_flow_box_reads($trigger, array()) ?? array('')));
}

/**
 * Is a value of a box, or of the run's trigger, one of its numbers: an id or
 * a count, which an application reads without the record's scope?
 *
 * @param string $kind  '' for the trigger
 * @param string $field
 * @return bool
 */
function ws_flow_value_counts($kind, $field)
{
    static $kinds = null;

    // The keys and types of the outputs alone; no reader's data is kept.
    $kinds = $kinds ?? ws_flow_kinds();
    $info = $kinds[(string) $kind] ?? null;

    if (((string) $kind === '') || !empty($info['trigger'])) {
        return in_array((string) $field, array('id', 'record_id', 'contact_id', 'order_id', 'form_id', 'page_id', 'group_id', 'task_id', 'channel_id', 'table_id', 'row_id', 'actor_id', 'event'), true);
    }

    foreach ((array) ($info['outputs'] ?? array()) as $output) {
        if (((string) $output['key'] === (string) $field) && ((string) $output['type'] === 'number')) {
            return true;
        }
    }

    return false;
}

/**
 * Does a text name a record these scopes do not read, by a tag that is shown
 * as the record's name?
 *
 * @param string   $text
 * @param string[] $scopes
 * @param string[] $open   ws_flow_person_reads(), its records
 * @return bool
 */
function ws_flow_text_tags_unread($text, $scopes, $open = array())
{
    preg_match_all('/<#([a-z_]+):(\d+)/', (string) $text, $tags, PREG_SET_ORDER);

    foreach ($tags as $tag) {
        if (!isset($open['tag ' . $tag[1] . ' ' . (int) $tag[2]]) && !ws_change_kind_read($tag[1], $scopes)) {
            return true;
        }
    }

    return false;
}

/**
 * What the texts of a box's settings refer to: values of other boxes,
 * variables, the record the run is about, and what may name any record (a
 * tag these scopes do not read, what another flow did).
 *
 * @param array    $config
 * @param string[] $scopes
 * @param string[] $open   ws_flow_person_reads(), its records
 * @return array boxes (array of node id, field), variables (names), run (bool), unsure (bool)
 */
function ws_flow_config_refers($config, $scopes, $open = array())
{
    $refers = array('boxes' => array(), 'variables' => array(), 'run' => false, 'unsure' => false);

    // The run's person is written to at their own address, and a campaign
    // draws the records of the box it names.
    if ((string) ($config['recipient'] ?? '') === 'record_person') {
        $refers['run'] = true;
    }

    if (is_string($config['records'] ?? null) && ($config['records'] !== '')) {
        $refers['boxes'][] = array($config['records'], '');
    }

    array_walk_recursive($config, function ($text) use ($scopes, $open, &$refers) {
        if (!is_string($text) || (strpos($text, '<#') === false && strpos($text, '{{') === false)) {
            return;
        }

        $refers['unsure'] = $refers['unsure'] || ws_flow_text_tags_unread($text, $scopes, $open);
        preg_match_all(WS_STEP_VALUE_PATTERN, $text, $values, PREG_SET_ORDER);

        foreach ($values as $value) {
            if ((string) $value[1] !== '') {
                $refers['boxes'][] = array((string) $value[1], (string) $value[2]);
            } elseif (!ws_flow_value_counts('', $value[2])) {
                $refers['run'] = true;
            }
        }

        preg_match_all('/\{\{var\.([a-z][a-z0-9_]*)/', $text, $names);
        $refers['variables'] = array_merge($refers['variables'], $names[1]);

        // The words of ws_scheduled_placeholders(): the clock's, the flow's
        // and the newcomer's name no record; what another flow did may name
        // any; the others are the run's record's.
        preg_match_all('/\{\{([a-z_]+)(?=[}:|])/', $text, $words);

        foreach (array_diff($words[1], array('date', 'time', 'weekday', 'name', 'run', 'count', 'source', 'newcomer', 'newcomer_name', 'channel', 'event')) as $word) {
            $refers[in_array($word, array('source_result', 'result'), true) ? 'unsure' : 'run'] = true;
        }
    });

    return $refers;
}

/**
 * Does a box pass on a value held from these scopes: one of a box, of a
 * variable such a box set, or of the record the run is about?
 *
 * @param array $refers ws_flow_config_refers()
 * @param array $held   boxes (node id => kind of box), variables (name => true), run (bool)
 * @return bool
 */
function ws_flow_box_carries($refers, $held)
{
    if ($refers['unsure'] || ($refers['run'] && $held['run'])) {
        return true;
    }

    foreach ($refers['variables'] as $name) {
        if (isset($held['variables'][$name])) {
            return true;
        }
    }

    foreach ($refers['boxes'] as $value) {
        if (isset($held['boxes'][$value[0]]) && (($value[1] === '') || !ws_flow_value_counts($held['boxes'][$value[0]], $value[1]))) {
            return true;
        }
    }

    return false;
}

/**
 * Does an assistant's job name a record these scopes do not read? Its
 * records are the ones its box's result lists; a list cut short, or no
 * result at all, may leave one out.
 *
 * @param string   $node_id
 * @param array[]  $steps  ws_flow_run_steps rows
 * @param string[] $scopes
 * @return bool
 */
function ws_flow_assist_unread($node_id, $steps, $scopes)
{
    $types = ws_change_types();
    $found = false;

    foreach ($steps as $step) {
        if ((string) $step['node_id'] !== (string) $node_id) {
            continue;
        }

        $data = json_decode((string) ($step['result'] ?? ''), true)['data'] ?? array();
        $items = json_decode((string) ($data['items'] ?? ''), true);
        $found = true;

        if (!is_array($items) || (count($items) < (int) ($data['count'] ?? 0))) {
            return true;
        }

        foreach ($items as $item) {
            $type = (string) ($item['record_type'] ?? '');
            $tag = (string) ($types[$type]['tag'] ?? '');

            if (!ws_flow_kinds_read(array(($tag !== '') ? $tag : $type), $scopes)) {
                return true;
            }
        }
    }

    return !$found;
}

/**
 * The boxes of a flow's graph an application with these scopes does not read
 * whole: one that reads or changes a record it lacks a scope for, and one
 * that passes on what such a box gave, or what it may not read of the run's
 * own record.
 *
 * @param array      $graph
 * @param string[]   $scopes
 * @param array|null $run    ws_flow_runs row, null for the graph alone
 * @param array[]    $steps  the run's ws_flow_run_steps rows
 * @param string[]   $open   the records a person sees among those the boxes
 *                           name, "type id" => scope (ws_flow_person_reads())
 * @return array node id => kind of box
 */
function ws_flow_boxes_unread($graph, $scopes, $run = null, $steps = array(), $open = array())
{
    $types = ws_change_types();
    $unread = array();
    $boxes = array();
    // Values other boxes may not pass on: the ones of the boxes held, and
    // of an assistant's job, whose own box names its records as read.
    $held = array('boxes' => array(), 'variables' => array(), 'run' => !ws_flow_kinds_read(ws_flow_run_reads($graph, $run), $scopes));

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $id = (string) $node['id'];
        $kind = (string) $node['kind'];
        $config = (array) ($node['config'] ?? array());
        $boxes[$id] = array($kind, ws_flow_config_refers($config, $scopes, $open), (string) ($config['name'] ?? ''));
        $reads = ws_flow_box_reads($kind, $config);

        // The title of a task opened in a contact's run ends with the name.
        if (($kind === 'task') && ($run !== null) && ((string) ($run['subject_type'] ?? '') === 'contact')) {
            $reads[] = 'contact';
        }

        // The one record the box names, where the person sees it.
        $own = $open ? ($open[implode(' ', ws_flow_box_record($kind, $config))] ?? null) : null;
        $read = ($own === null) ? $scopes : array_merge($scopes, array($own));

        if (($reads === null) || !ws_flow_kinds_read($reads, $read) || (($kind === 'change') && ws_flow_change_unread($types, $config, $read))) {
            $unread[$id] = $kind;
        } elseif (($kind === 'assist') && ws_flow_assist_unread($id, $steps, $scopes)) {
            $held['boxes'][$id] = $kind;
        }
    }

    // What a box passes on may be passed on again.
    do {
        $more = false;
        $held['boxes'] += $unread;

        foreach ($unread as $id => $kind) {
            if ($kind === 'set_variable') {
                $held['variables'][$boxes[$id][2]] = true;
            }
        }

        foreach ($boxes as $id => $box) {
            if (!isset($unread[$id]) && ws_flow_box_carries($box[1], $held)) {
                $unread[$id] = $box[0];
                $more = true;
            }
        }
    } while ($more);

    return $unread;
}

/**
 * The one record a box names by its id in its settings.
 *
 * @param string $kind
 * @param array  $config
 * @return array type of ws_change_types() or 'task', id; 0 where a value
 *               gives it, the box names none, or its fields name another
 */
function ws_flow_box_record($kind, $config)
{
    $named = ((string) $kind === 'condition') ? (array) ($config['rule'] ?? array()) : $config;

    if ((string) $kind === 'contact_group') {
        $named = array('record' => 'contact_group', 'id' => $config['group_id'] ?? 0);
    } elseif (!in_array((string) $kind, array('condition', 'change', 'record_get'), true)) {
        $named = array();
    }

    $type = (string) ($named['record'] ?? '');
    $id = $named['id'] ?? 0;

    foreach (array_merge(array((string) ($named['field'] ?? '')), array_keys((array) ($named['fields'] ?? array()))) as $field) {
        if (ws_change_names_kind($type, (string) $field) !== '') {
            return array($type, 0);
        }
    }

    return array($type, (is_int($id) || (is_string($id) && ctype_digit($id))) ? (int) $id : 0);
}

/**
 * What a person reads of the records the boxes of these graphs name, told as
 * an application's scopes are (ws_flow_boxes_unread()): the scopes whose
 * every kind they open whole, and the records named by id they may see, by
 * the rule the title of a change request goes by (title_readers.php), a tag
 * by the one it is drawn by. A kind that is neither is not theirs.
 *
 * @param array   $viewer
 * @param array[] $graphs
 * @return array whole (scopes), records ("type id" => scope, "tag type id" => '')
 */
function ws_flow_person_reads($viewer, $graphs)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/title_readers.php');
    ws_change_open_load();
    $viewer = ws_title_viewer($viewer);
    $scopes = array('task' => 'tasks:read');
    $whole = array();
    $asked = array();
    $records = array();

    // The accounts' papers have no kind of change; a right opens them whole.
    foreach (array('erp', 'erp_cash') as $right) {
        $whole[$right . ':read'] = !empty($viewer[$right]);
    }

    foreach (ws_change_types() as $type => $kind) {
        $scopes[$type] = $scopes[$type] ?? ws_change_own_scope($kind);
        $whole[$scopes[$type]] = ($whole[$scopes[$type]] ?? true) && (ws_title_kind_open($viewer, $type) === true);
    }

    foreach ($graphs as $graph) {
        foreach ((array) ($graph['nodes'] ?? array()) as $node) {
            list($type, $id) = ws_flow_box_record($node['kind'], (array) ($node['config'] ?? array()));

            if (($id > 0) && isset($scopes[$type]) && empty($whole[$scopes[$type]])) {
                $asked[$type][$id] = $id;
            }
        }
    }

    foreach ($asked as $type => $ids) {
        $open = ($type === 'task') ? array_filter($ids, function ($id) use ($viewer) {
            return ws_can_see_task($viewer, ws_task($id));
        }) : ws_title_records_open($viewer, $type, array_values($ids));

        foreach ($open as $id) {
            $records[$type . ' ' . $id] = $scopes[$type];
        }
    }

    foreach (ws_refs_resolve($viewer, ws_tokens((string) json_encode($graphs, JSON_UNESCAPED_SLASHES))) as $tag => $ref) {
        if (!empty($ref['known'])) {
            $records['tag ' . str_replace(':', ' ', $tag)] = '';
        }
    }

    return array('whole' => array_keys(array_filter($whole)), 'records' => $records);
}

/**
 * Does a change box write to a record these scopes do not read, or name one
 * in its fields? Its sentence tells what a field held before too, so a field
 * that is emptied asks its kind as one that is given does.
 *
 * @param array    $types  ws_change_types()
 * @param array    $config
 * @param string[] $scopes
 * @return bool
 */
function ws_flow_change_unread($types, $config, $scopes)
{
    $type = (string) ($config['record'] ?? '');
    $fields = array_map(function ($name) {
        return array('name' => (string) $name, 'new' => true);
    }, array_keys((array) ($config['fields'] ?? array())));

    return !isset($types[$type]) || ws_change_scopes_lack($types, array('record_type' => $type,
        'action' => (string) ($config['action'] ?? ''), 'fields' => json_encode($fields)), $scopes);
}

/**
 * Does a box's own sentence only count, or say what starts the flow, so that
 * it stays when the box's values are held?
 *
 * @param string $kind
 * @return bool
 */
function ws_flow_box_says_counts($kind)
{
    return in_array((string) $kind, array('for_each', 'for_each_end', 'event', 'mention'), true);
}

/**
 * The titles of the tasks a run's boxes opened (ws_api_flow_run_titles()) an
 * application reads: a title filled with what it does not read is left as it
 * is written in the flow.
 *
 * @param array         $titles node id => title
 * @param array[]       $steps
 * @param array         $graph
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @param array         $run    ws_flow_runs row
 * @return array
 */
function ws_flow_titles_scoped($titles, $steps, $graph, $scopes, $run)
{
    return ($titles && !ws_change_kinds_all_read($scopes)) ? array_diff_key($titles, ws_flow_boxes_unread($graph, $scopes, $run, $steps)) : $titles;
}

/**
 * The name of a kind of box, for a sentence that is held.
 *
 * @param string $kind
 * @return string
 */
function ws_flow_box_kind_said($kind)
{
    return (string) (ws_flow_kinds()[(string) $kind]['label'] ?? lang('Flow box'));
}

/**
 * The values of a held box that are read: its ids and counts, and a list
 * without its items.
 *
 * @param string $kind
 * @param array  $data key => value
 * @return array
 */
function ws_flow_values_scoped($kind, $data)
{
    foreach ($data as $key => $value) {
        if (in_array((string) $key, array('items', 'list'), true)) {
            $data[$key] = '[]';
        } elseif (!ws_flow_value_counts($kind, $key)) {
            unset($data[$key]);
        }
    }

    return $data;
}

/**
 * ws_flow_steps_as_read() for an application that lacks a scope.
 *
 * @param array[]    $steps
 * @param array      $graph
 * @param string[]   $scopes
 * @param array|null $run
 * @return array[]
 */
function ws_flow_steps_scoped($steps, $graph, $scopes, $run)
{
    $unread = ws_flow_boxes_unread($graph, $scopes, $run, $steps);
    $known = array_flip(array_map('strval', array_column((array) ($graph['nodes'] ?? array()), 'id')));
    $names = array();

    foreach ($steps as $index => $step) {
        $id = (string) $step['node_id'];

        // A box its graph does not hold is not known to be one or the other.
        if ((!isset($unread[$id]) && isset($known[$id])) || ((string) ($step['result'] ?? '') === '')) {
            continue;
        }

        $kind = $unread[$id] ?? '';
        $status = (string) $step['status'];
        $result = json_decode((string) $step['result'], true);
        $result = is_array($result) ? $result : array();

        if (($status === 'waiting') && ($kind === 'change')) {
            $result['text'] = lang('A flow asks to approve a change');
        } elseif (($status === 'waiting') || !ws_flow_box_says_counts($kind) || ($status !== 'done')) {
            $said = ($status === 'waiting') ? '' : ws_step_result_shown($kind, (string) $step['outcome'], '-', false);
            $result['text'] = in_array($said, array('', '-'), true) ? ($names[$kind] = $names[$kind] ?? ws_flow_box_kind_said($kind)) : $said;
        }

        if (is_array($result['data'] ?? null)) {
            $result['data'] = ws_flow_values_scoped($kind, $result['data']);
        }

        $steps[$index]['result'] = (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    return $steps;
}

/**
 * ws_flow_tried_as_read() for an application that lacks a scope. A value may
 * have brought a tagged record into a text whose box names none.
 *
 * @param array      $tried
 * @param array      $graph
 * @param string[]   $scopes
 * @param array|null $run
 * @return array
 */
function ws_flow_tried_scoped($tried, $graph, $scopes, $run)
{
    $kind = ws_flow_boxes_unread($graph, $scopes, $run)[(string) $tried['node_id']] ?? '';

    if ($kind === '') {
        if (!ws_flow_text_tags_unread(implode(' ', array_column((array) ($tried['texts'] ?? array()), 'text')), $scopes)) {
            return $tried;
        }

        $kind = (string) (ws_flow_graph_node($graph, (string) $tried['node_id'])['kind'] ?? '');
    }

    $refused = ((string) ($tried['refusal'] ?? '') !== '');

    if (((string) ($tried['said'] ?? '') !== '') && ($refused || !ws_flow_box_says_counts($kind))) {
        $tried['said'] = ws_flow_box_kind_said($kind);
    }

    if ($refused) {
        $tried['refusal'] = lang('The box would not run.');
    }

    if (isset($tried['texts'])) {
        $tried['texts'] = array();
    }

    if (is_array($tried['values'] ?? null)) {
        $tried['values'] = ws_flow_values_scoped($kind, $tried['values']);
    }

    return $tried;
}

/**
 * What a run's event tells a subscribed application (ws_flow_run_event_body()):
 * its box is read as the run's own answer gives it. An event without words
 * is told as it is.
 *
 * @param array      $payload
 * @param string[]   $scopes  the application's
 * @param array|null $run     ws_flow_runs row; read by the payload's run when null
 * @param array|null $graph   the version it follows, with the run
 * @return array
 */
function ws_flow_event_as_read($payload, $scopes, $run = null, $graph = null)
{
    if (ws_change_kinds_all_read($scopes)) {
        return $payload;
    }

    foreach (array('result', 'waiting') as $part) {
        $box = $payload[$part] ?? null;

        if (!is_array($box) || (($box['result'] ?? null) === null)) {
            continue;
        }

        if ($run === null) {
            $run = ws_flow_run((int) ($payload['run']['id'] ?? 0));
            $graph = $run ? ws_flow_run_graph($run) : ws_flow_graph_empty();
            $run = $run ?? array();
        }

        $step = ws_flow_steps_scoped(array(array(
            'node_id' => (string) $box['node_id'],
            'status'  => (string) $box['status'],
            'outcome' => (string) ($box['outcome'] ?? ''),
            'result'  => json_encode(array('text' => (string) $box['result'], 'data' => (array) ($box['outputs'] ?? array())), JSON_UNESCAPED_UNICODE),
        )), $graph, $scopes, $run)[0];
        $read = json_decode($step['result'], true);
        $box['result'] = (string) ($read['text'] ?? '');
        $box['outputs'] = (object) ($read['data'] ?? array());

        if (($box['result'] !== (string) $payload[$part]['result']) || ((array) $box['outputs'] !== (array) $payload[$part]['outputs'])) {
            $payload[$part] = $box;
        }
    }

    return $payload;
}

/**
 * The sentence of a flow's inbox line (ws_flow_chain_notice_text()) as an
 * application that lacks a scope reads it. A line outlives the failure it
 * tells of, as a failed run may go on, so it is judged by every box of the
 * run's flow; held, it is said anew from the run as it stands.
 *
 * @param string        $text   as it is stored
 * @param array|null    $run    ws_flow_runs row with flow_name, null when it is gone
 * @param array|null    $graph  the version it follows
 * @param array|null    $failed the ws_flow_run_steps row it failed at
 * @param string[]      $scopes
 * @return string
 */
function ws_flow_notice_scoped($text, $run, $graph, $failed, $scopes)
{
    if (!$run || !$graph) {
        return '';
    }

    $unread = ws_flow_boxes_unread($graph, $scopes, $run);
    $known = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $known[(string) $node['id']] = $node;

        // Its job names the records it changed in words of its own.
        if ((string) $node['kind'] === 'assist') {
            $unread[(string) $node['id']] = 'assist';
        }
    }

    if (!$unread && (!$failed || isset($known[(string) $failed['node_id']]))) {
        return (string) $text;
    }

    if ((string) $run['status'] === 'done') {
        return ws_flow_chain_notice_text((string) $run['flow_name'], (int) $run['id'], 0, null);
    }

    if (((string) $run['status'] !== 'failed') || !$failed) {
        return '';
    }

    $id = (string) $failed['node_id'];
    $kind = (string) ($known[$id]['kind'] ?? '');
    $said = ws_flow_text_with_reason(ws_flow_result_text($failed['result']), 'failed', (string) $failed['result'], true);

    if (isset($unread[$id]) || !isset($known[$id])) {
        $said = ws_step_result_shown($kind, (string) $failed['outcome'], '-', false);
        $said = in_array($said, array('', '-'), true) ? ws_flow_box_kind_said($kind) : $said;
    }

    return ws_flow_chain_notice_text((string) $run['flow_name'], (int) $run['id'], 0, array('run' => (int) $run['id'], 'flow' => (string) $run['flow_name'],
        'box' => isset($known[$id]) ? ws_flow_graph_box_name($graph, $known[$id]) : $id, 'text' => $said));
}

/**
 * The sentences of these inbox lines, their runs, versions and failed boxes
 * read once for all of them.
 *
 * @param int[]    $inbox_ids flow_finished lines
 * @param string[] $scopes
 * @return array inbox id => sentence; a line about no run (a start that did not happen) is not in it
 */
function ws_flow_notices_scoped($inbox_ids, $scopes)
{
    $ids = implode(',', array_map('intval', $inbox_ids));
    $lines = ($ids === '') ? array() : (array) db_items("SELECT inbox_id, action_id, text FROM ws_scheduled_notices WHERE inbox_id IN (" . $ids . ") AND action_id > 0");
    $run_ids = implode(',', array_unique(array_map('intval', array_column($lines, 'action_id'))));
    $runs = array();
    $graphs = array();
    $failed = array();
    $said = array();

    if ($run_ids !== '') {
        foreach ((array) db_items("SELECT r.*, f.name AS flow_name FROM ws_flow_runs r JOIN ws_flows f ON f.id = r.flow_id WHERE r.id IN (" . $run_ids . ")") as $run) {
            $runs[(int) $run['id']] = $run;
        }
    }

    if ($runs) {
        foreach ((array) db_items("SELECT id, graph FROM ws_flow_versions WHERE id IN (" . implode(',', array_unique(array_map('intval', array_column($runs, 'version_id')))) . ")") as $version) {
            $graphs[(int) $version['id']] = ws_flow_graph_of($version);
        }

        // The box a run failed at first, as ws_flow_run_failure() finds it.
        foreach ((array) db_items("SELECT run_id, node_id, status, outcome, result FROM ws_flow_run_steps
            WHERE run_id IN (" . implode(',', array_keys($runs)) . ") AND status = 'failed'
            ORDER BY effect = '" . WS_FLOW_STOPPED . "' DESC, finished_at, id") as $step) {
            $failed += array((int) $step['run_id'] => $step);
        }
    }

    foreach ($lines as $line) {
        $run = $runs[(int) $line['action_id']] ?? null;
        $said[(int) $line['inbox_id']] = ws_flow_notice_scoped($line['text'], $run, $run ? ($graphs[(int) $run['version_id']] ?? null) : null, $failed[(int) $line['action_id']] ?? null, $scopes);
    }

    return $said;
}
