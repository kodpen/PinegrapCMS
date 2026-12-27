<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what is read of the boxes of a flow's run. A box may read a
 * record (its name, its fields) and another may pass on what it gave; an
 * application reads each with the scope that reads that kind of record
 * (change_scopes.php), a person where they may see the record
 * (flow_readers.php), and without it by what ran, its numbers and its
 * counts. It is decided here, as the boxes are handed out: the run and what
 * its later boxes are given never change. A box of a kind not named in
 * ws_flow_box_reads() is held.
 *
 * Loaded by ws_flow_steps_as_read() and ws_flow_tried_as_read().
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_readers.php');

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
 * @param string[] $open    ws_flow_person_reads(), its records
 * @return bool
 */
function ws_flow_assist_unread($node_id, $steps, $scopes, $open = array())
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

            if (!isset($open[$type . ' ' . (int) ($item['record_id'] ?? 0)]) && !ws_flow_kinds_read(array(($tag !== '') ? $tag : $type), $scopes)) {
                return true;
            }
        }
    }

    return !$found;
}

/**
 * The boxes of a flow's graph a reader with these scopes does not read
 * whole: one that reads or changes a record it lacks a scope for, and one
 * that passes on what such a box gave, or what it may not read of the run's
 * own record.
 *
 * @param array      $graph
 * @param string[]   $scopes
 * @param array|null $run    ws_flow_runs row, null for the graph alone
 * @param array[]    $steps  the run's ws_flow_run_steps rows
 * @param string[]   $open   the records a person sees among those the boxes
 *                           name, and whether they see the run's
 *                           (ws_flow_person_reads(), its records)
 * @return array node id => kind of box
 */
function ws_flow_boxes_unread($graph, $scopes, $run = null, $steps = array(), $open = array())
{
    $types = ws_change_types();
    $unread = array();
    $boxes = array();
    // Values other boxes may not pass on: the ones of the boxes held, and
    // of an assistant's job, whose own box names its records as read.
    $held = array('boxes' => array(), 'variables' => array(), 'run' => !isset($open['run ' . (int) ($run['id'] ?? 0)]) && !ws_flow_kinds_read(ws_flow_run_reads($graph, $run), $scopes));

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

        // The records the box names, where the person sees them; a start box
        // tells of the run's own.
        $read = $open ? array_merge($scopes, ws_flow_box_scopes($kind, $config, $id, $run, $steps, $open)) : $scopes;

        if ($open && ($reads !== null)) {
            $reads = (!$held['run'] && in_array($kind, array('event', 'mention', 'no_order'), true)) ? array() : array_filter($reads, function ($read) use ($open) {
                return !isset($open['kind ' . $read]);
            });
        }

        if (($reads === null) || !ws_flow_kinds_read($reads, $read) || (($kind === 'change') && ws_flow_change_unread($types, $config, $read, $open))) {
            $unread[$id] = $kind;
        } elseif (($kind === 'assist') && ws_flow_assist_unread($id, $steps, $scopes, $open)) {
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
 * Does a change box write to a record these scopes do not read, or name one
 * in its fields? Its sentence tells what a field held before too, so a field
 * that is emptied asks its kind as one that is given does.
 *
 * @param array    $types  ws_change_types()
 * @param array    $config
 * @param string[] $scopes
 * @param string[] $open   ws_flow_person_reads(), its records
 * @return bool
 */
function ws_flow_change_unread($types, $config, $scopes, $open = array())
{
    $type = (string) ($config['record'] ?? '');
    $fields = array();

    foreach (array_keys((array) ($config['fields'] ?? array())) as $name) {
        if (!$open || !isset($open['kind ' . ws_change_names_kind($type, (string) $name)])) {
            $fields[] = array('name' => (string) $name, 'new' => true);
        }
    }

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
 * The boxes of a run without what the ones held from the reader say.
 *
 * @param array[] $steps
 * @param array   $graph
 * @param array   $unread ws_flow_boxes_unread()
 * @return array[]
 */
function ws_flow_steps_scoped($steps, $graph, $unread)
{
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
 * What trying a box says, without what is held from the reader. A value may
 * have brought a tagged record into a text whose box names none.
 *
 * @param array   $tried
 * @param array   $graph
 * @param array   $unread ws_flow_boxes_unread()
 * @param array[] $reader ws_flow_reader()
 * @return array
 */
function ws_flow_tried_scoped($tried, $graph, $unread, $reader)
{
    $kind = $unread[(string) $tried['node_id']] ?? '';

    if ($kind === '') {
        if (!ws_flow_reader_misses_tag(implode(' ', array_column((array) ($tried['texts'] ?? array()), 'text')), $reader)) {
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
 * @param array|null $viewer  its owner, with channel_app its own id
 * @param array|null $run     ws_flow_runs row; read by the payload's run when null
 * @param array|null $graph   the version it follows, with the run
 * @param array[]    $steps   the run's ws_flow_run_steps rows, with the run
 * @param array[]|null $reader ws_flow_reader(), null to ask for these
 * @return array
 */
function ws_flow_event_as_read($payload, $scopes, $viewer, $run = null, $graph = null, $steps = array(), $reader = null)
{
    foreach (array('result', 'waiting') as $part) {
        $box = $payload[$part] ?? null;

        if (!is_array($box) || (($box['result'] ?? null) === null)) {
            continue;
        }

        if ($run === null) {
            $run = ws_flow_run((int) ($payload['run']['id'] ?? 0));
            $graph = $run ? ws_flow_run_graph($run) : ws_flow_graph_empty();
            $steps = $run ? ws_flow_run_steps($run['id']) : array();
            $run = $run ?? array();
        }

        $told = array(array(
            'node_id' => (string) $box['node_id'],
            'status'  => (string) $box['status'],
            'outcome' => (string) ($box['outcome'] ?? ''),
            'result'  => json_encode(array('text' => (string) $box['result'], 'data' => (array) ($box['outputs'] ?? array())), JSON_UNESCAPED_UNICODE),
        ));
        $all = array_merge($steps, $told);
        $asks = $reader ?? ws_flow_reader($viewer, $scopes, array(array('graph' => $graph, 'run' => $run ?: null, 'steps' => $all)));
        $step = ws_flow_steps_channels(ws_flow_steps_scoped($told, $graph, ws_flow_reader_misses($graph, $asks, $run ?: null, $all)), $graph, $asks[0]['channels'])[0];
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
 * The sentence of a flow's inbox line (ws_flow_chain_notice_text()) as its
 * reader reads it. A line that says a run is done names no record. One that
 * ends with what the box the run failed at says is read as that box is; any
 * other, as a failed run may go on, by every box of the run's flow, and
 * held, it is said anew from the run as it stands.
 *
 * @param string     $text   as it is stored
 * @param array|null $run    ws_flow_runs row with flow_name, null when it is gone
 * @param array|null $graph  the version it follows
 * @param array|null $failed the ws_flow_run_steps row it failed at
 * @param array[]    $reader ws_flow_reader()
 * @param bool       $untold the box is an assistant's whose words the reader is not told (assist_told.php)
 * @return string
 */
function ws_flow_notice_scoped($text, $run, $graph, $failed, $reader, $untold = false)
{
    $text = (string) $text;

    if (!$run || ws_flow_notice_says_done($text, $run)) {
        return $run ? $text : '';
    }

    if (!$graph) {
        return '';
    }

    $steps = $failed ? array($failed) : array();
    $unread = ws_flow_reader_misses($graph, $reader, $run, $steps);
    $known = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $known[(string) $node['id']] = $node;
    }

    $id = (string) ($failed['node_id'] ?? '');
    $kind = (string) ($known[$id]['kind'] ?? '');

    // Its job names the records it changed in words of its own.
    foreach (($kind === 'assist') ? $reader : array() as $n => $rule) {
        if ((($n > 0) || ws_flow_assist_records($id, $steps)) && ws_flow_assist_unread($id, $steps, $rule['scopes'], $rule['open'])) {
            $unread[$id] = $kind;
        }
    }

    // Nor are its words told to somebody who may not read all it was given.
    if ($untold && ($kind === 'assist')) {
        $unread[$id] = $kind;
    }

    // So does one whose own channel has another name now.
    if ($failed && (ws_channel_names_read(ws_flow_result_text($failed['result']), $reader[0]['channels'], ws_flow_box_channels($known[$id] ?? null)) === null)) {
        $unread[$id] = $kind;
    }

    $held = isset($unread[$id]) || !isset($known[$id]);
    $said = $failed ? ws_flow_text_with_reason(ws_flow_result_text($failed['result']), 'failed', (string) $failed['result'], true) : '';
    $box = isset($known[$id]) ? ws_flow_graph_box_name($graph, $known[$id]) : $id;
    $line = function ($said) use ($run, $box) {
        return ws_flow_chain_notice_text((string) $run['flow_name'], (int) $run['id'], 0, array('run' => (int) $run['id'], 'flow' => (string) $run['flow_name'], 'box' => $box, 'text' => $said));
    };
    // How a line about this box ends, whatever run it counts from.
    $whole = $line($said);
    $end = ($said !== '') ? substr($whole, (int) strrpos(substr($whole, 0, -strlen($said)), $box)) : '';
    $told = ($end !== '') && (substr($text, -strlen($end)) === $end);

    if ($told ? !$held : (!$unread && !$held && !in_array('assist', array_column($known, 'kind'), true))) {
        return $text;
    }

    if ($held) {
        $shown = ws_step_result_shown($kind, (string) ($failed['outcome'] ?? ''), '-', false);
        $shown = in_array($shown, array('', '-'), true) ? ws_flow_box_kind_said($kind) : $shown;

        if ($told) {
            return substr($text, 0, -strlen($said)) . $shown;
        }

        $said = $shown;
    }

    if ((string) $run['status'] === 'done') {
        return ws_flow_chain_notice_text((string) $run['flow_name'], (int) $run['id'], 0, null);
    }

    return (((string) $run['status'] === 'failed') && $failed) ? $line($said) : '';
}

/**
 * Is a line the sentence of a run, or of its chain, that is done?
 *
 * @param string $text
 * @param array  $run  ws_flow_runs row with flow_name
 * @return bool
 */
function ws_flow_notice_says_done($text, $run)
{
    preg_match_all('/[0-9]{1,6}/', $text, $counts);

    foreach (array_merge(array(0, 1), $counts[0]) as $count) {
        if ($text === ws_flow_chain_notice_text((string) $run['flow_name'], (int) $run['id'], (int) $count, null)) {
            return true;
        }
    }

    return false;
}

/**
 * The sentences of these inbox lines, their runs, versions and failed boxes
 * read once for all of them, and the reader asked once.
 *
 * @param array         $viewer
 * @param int[]         $inbox_ids flow_finished lines
 * @param string[]|null $scopes    ws_change_reader_scopes()
 * @return array inbox id => sentence; a line about no run (a start that did not happen) is not in it
 */
function ws_flow_notices_scoped($viewer, $inbox_ids, $scopes)
{
    $ids = implode(',', array_map('intval', $inbox_ids));
    $lines = ($ids === '') ? array() : (array) db_items("SELECT inbox_id, action_id, text FROM ws_scheduled_notices WHERE inbox_id IN (" . $ids . ") AND action_id > 0");
    $run_ids = implode(',', array_unique(array_map('intval', array_column($lines, 'action_id'))));
    $runs = array();
    $graphs = array();
    $failed = array();
    $items = array();
    $said = array();

    if ($run_ids !== '') {
        foreach ((array) db_items("SELECT r.*, f.name AS flow_name FROM ws_flow_runs r JOIN ws_flows f ON f.id = r.flow_id WHERE r.id IN (" . $run_ids . ")") as $run) {
            $runs[(int) $run['id']] = $run;
        }
    }

    // The runs a line tells more of than that they are done.
    foreach ($lines as $line) {
        $run = $runs[(int) $line['action_id']] ?? null;

        if ($run && !ws_flow_notice_says_done((string) $line['text'], $run)) {
            $items[(int) $run['id']] = array('run' => $run);
        }
    }

    if ($items) {
        $versions = array_unique(array_map(function ($item) {
            return (int) $item['run']['version_id'];
        }, $items));

        foreach ((array) db_items("SELECT id, graph FROM ws_flow_versions WHERE id IN (" . implode(',', $versions) . ")") as $version) {
            $graphs[(int) $version['id']] = ws_flow_graph_of($version);
        }

        // The box a run failed at first, as ws_flow_run_failure() finds it.
        foreach ((array) db_items("SELECT id, run_id, node_id, status, outcome, result FROM ws_flow_run_steps
            WHERE run_id IN (" . implode(',', array_keys($items)) . ") AND status = 'failed'
            ORDER BY effect = '" . WS_FLOW_STOPPED . "' DESC, finished_at, id") as $step) {
            $failed += array((int) $step['run_id'] => $step);
        }
    }

    // Whether each failed box's job tells the reader its words now
    // (assist_told.php): the line may be older than what they may read.
    $untold = array();
    $of_step = array_column($failed, 'run_id', 'id');

    if ($of_step && function_exists('ws_assist_ready') && ws_assist_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');

        foreach ((array) db_items("SELECT * FROM ws_assist_jobs WHERE step_id IN (" . implode(',', array_map('intval', array_keys($of_step))) . ") ORDER BY id") as $job) {
            $untold[(int) $of_step[(int) $job['step_id']]] = !ws_assist_told($viewer, $job);
        }
    }

    foreach ($items as $run_id => $item) {
        $items[$run_id] += array('graph' => $graphs[(int) $item['run']['version_id']] ?? array(), 'steps' => isset($failed[$run_id]) ? array($failed[$run_id]) : array());
    }

    $reader = $items ? ws_flow_reader($viewer, $scopes, $items) : array();

    foreach ($lines as $line) {
        $run_id = (int) $line['action_id'];
        $text = ws_flow_notice_scoped($line['text'], $runs[$run_id] ?? null, $items[$run_id]['graph'] ?? null, $failed[$run_id] ?? null, $reader, !empty($untold[$run_id]));
        $said[(int) $line['inbox_id']] = isset($items[$run_id]) ? ws_channel_names_read($text, $reader[0]['channels']) : $text;
    }

    return $said;
}
