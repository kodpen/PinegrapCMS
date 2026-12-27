<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who reads the boxes of a flow's run. A person reads what a box
 * says of a record where they may see that record, by the rule the title of
 * a change request goes by (title_readers.php), a tag by the one it is drawn
 * by. An application reads with its scopes as well, so it is given what both
 * leave. It is judged as the run is read: a right given or taken since
 * counts, and a record that cannot be told is not read.
 *
 * Loaded by flow_scopes.php.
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
 * One reader of these runs, asked once for all of them.
 *
 * @param array         $viewer
 * @param string[]|null $scopes ws_change_reader_scopes(), null for a person
 * @param array[]       $items  graph; run (null for a box tried without one),
 *                              steps, tried (the texts of the boxes tried)
 * @return array[] scopes and open for ws_flow_boxes_unread(), one for each rule the reader has to meet
 */
function ws_flow_reader($viewer, $scopes, $items)
{
    $person = ws_flow_person_reads($viewer, array_column($items, 'graph'), $items);
    $reader = array(array('scopes' => $person['whole'], 'open' => $person['records'], 'channels' => ws_flow_reader_channels($viewer, $items)));

    if (!ws_change_kinds_all_read($scopes)) {
        $reader[] = array('scopes' => $scopes, 'open' => array());
    }

    return $reader;
}

/**
 * The channels the sentences and values of these runs' boxes name, as the
 * reader may be told them (ws_channel_names_held()).
 *
 * @param array|null $viewer
 * @param array[]    $items  ws_flow_reader()
 * @return array names, ids
 */
function ws_flow_reader_channels($viewer, $items)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
    $texts = array();
    $ids = array();

    foreach ($items as $item) {
        foreach ((array) ($item['tried'] ?? array()) as $text) {
            $texts[] = is_array($text) ? (string) ($text['text'] ?? '') : (string) $text;
        }

        foreach ((array) ($item['steps'] ?? array()) as $step) {
            if (strpos((string) ($step['result'] ?? ''), '#') === false) {
                continue;
            }

            $result = (array) json_decode((string) $step['result'], true);
            $data = (array) ($result['data'] ?? array());
            array_walk_recursive($result, function ($text) use (&$texts) {
                if (is_string($text)) {
                    $texts[] = $text;
                }
            });
            $ids = array_merge($ids, ws_flow_box_channels(ws_flow_graph_node((array) ($item['graph'] ?? array()), (string) $step['node_id']), $data));
        }

        // A box tried says what it would do; its values are its steps'.
        if (!empty($item['tried'])) {
            $ids = array_merge($ids, ws_channel_ids_in(array_column((array) ($item['graph']['nodes'] ?? array()), 'config')));
        }
    }

    return ws_channel_names_held($viewer, $texts, array_unique($ids));
}

/**
 * The channels a box of a run is about: those of its settings and the one it
 * opened.
 *
 * @param array|null $node
 * @param array      $data the values it gave
 * @return int[]
 */
function ws_flow_box_channels($node, $data = array())
{
    return ws_channel_ids_in(array((array) ($node['config'] ?? array()), array('channel_id' => (int) ($data['channel_id'] ?? 0))));
}

/**
 * The values of a box with the channels its reader may not open unnamed.
 *
 * @param array $data key => value
 * @param array $held ws_channel_names_held()
 * @return array
 */
function ws_flow_values_channels($data, $held)
{
    array_walk_recursive($data, function (&$value) use ($held) {
        $value = is_string($value) ? ws_channel_names_read($value, $held) : $value;
    });

    return $data;
}

/**
 * The boxes of a run without the names of the channels their reader may not
 * open. A box whose own channel has another name now says what ran.
 *
 * @param array[] $steps
 * @param array   $graph
 * @param array   $held  ws_channel_names_held()
 * @return array[]
 */
function ws_flow_steps_channels($steps, $graph, $held)
{
    if (!$held['ids']) {
        return $steps;
    }

    foreach ($steps as $index => $step) {
        if (strpos((string) ($step['result'] ?? ''), '#') === false) {
            continue;
        }

        $result = json_decode((string) $step['result'], true);

        if (!is_array($result)) {
            continue;
        }

        $node = ws_flow_graph_node($graph, (string) $step['node_id']);
        $data = is_array($result['data'] ?? null) ? $result['data'] : array();

        if (isset($result['text'])) {
            $result['text'] = ws_channel_names_read($result['text'], $held, ws_flow_box_channels($node, $data)) ?? ws_flow_box_kind_said((string) ($node['kind'] ?? ''));
        }

        if ($data) {
            $result['data'] = ws_flow_values_channels($data, $held);
        }

        $steps[$index]['result'] = (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    return $steps;
}

/**
 * What trying a box says, without those names.
 *
 * @param array $tried
 * @param array $graph
 * @param array $held  ws_channel_names_held()
 * @return array
 */
function ws_flow_tried_channels($tried, $graph, $held)
{
    if (!$held['ids']) {
        return $tried;
    }

    $node = ws_flow_graph_node($graph, (string) $tried['node_id']);

    foreach (array('said' => ws_flow_box_kind_said((string) ($node['kind'] ?? '')), 'refusal' => lang('The box would not run.')) as $key => $else) {
        if (isset($tried[$key])) {
            $tried[$key] = ws_channel_names_read($tried[$key], $held, ws_flow_box_channels($node)) ?? $else;
        }
    }

    foreach ((array) ($tried['texts'] ?? array()) as $n => $text) {
        $tried['texts'][$n]['text'] = ws_channel_names_read($text['text'] ?? '', $held);
    }

    if (is_array($tried['values'] ?? null)) {
        $tried['values'] = ws_flow_values_channels($tried['values'], $held);
    }

    return $tried;
}

/**
 * The boxes of a graph a reader does not read whole.
 *
 * @param array      $graph
 * @param array[]    $reader ws_flow_reader()
 * @param array|null $run
 * @param array[]    $steps
 * @return array node id => kind of box
 */
function ws_flow_reader_misses($graph, $reader, $run = null, $steps = array())
{
    $unread = array();

    foreach ($reader as $rule) {
        $unread += ws_flow_boxes_unread($graph, $rule['scopes'], $run, $steps, $rule['open']);
    }

    return $unread;
}

/**
 * Does a text name a record by a tag the reader does not read?
 *
 * @param string  $text
 * @param array[] $reader ws_flow_reader()
 * @return bool
 */
function ws_flow_reader_misses_tag($text, $reader)
{
    foreach ($reader as $rule) {
        if (ws_flow_text_tags_unread($text, $rule['scopes'], $rule['open'])) {
            return true;
        }
    }

    return false;
}

/**
 * The boxes of a tried draft as steps of a run: the values each would give.
 *
 * @param array[] $tried ws_flow_trial() steps, or one ws_flow_box_try()
 * @return array[]
 */
function ws_flow_tried_steps($tried)
{
    $steps = array();

    foreach ($tried as $box) {
        $data = array_filter((array) ($box['values'] ?? ($box['data'] ?? array())), 'is_scalar');

        if ($data) {
            $steps[] = array('node_id' => (string) $box['node_id'], 'result' => (string) json_encode(array('data' => $data), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        }
    }

    return $steps;
}

/**
 * The records a value of a box's settings gave in a run, by their numbers:
 * one of the event that started it, or of a box before.
 *
 * @param mixed      $text  such as {{trigger.record_id}}
 * @param array|null $run
 * @param array[]    $steps
 * @return int[] none where it cannot be told
 */
function ws_flow_value_records($text, $run, $steps)
{
    $text = trim(is_scalar($text) ? (string) $text : '', " \"");

    if (($run === null) || (preg_match(WS_STEP_VALUE_PATTERN, $text, $value) !== 1) || ($value[0] !== $text)) {
        return array();
    }

    $given = array();

    if ((string) $value[1] === '') {
        $context = ws_flow_run_context($run);
        $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : array();
        $given[] = ($value[2] === 'record_id') ? ws_events_record_of((string) ($context['event'] ?? ''), $payload)[1]
            : ($payload[$value[2]] ?? ((($value[2] === 'contact_id') && ((string) ($run['subject_type'] ?? '') === 'contact')) ? $run['subject_id'] : 0));
    } else {
        foreach ($steps as $step) {
            if (((string) $step['node_id'] === (string) $value[1]) && ((string) ($step['result'] ?? '') !== '')) {
                $given[] = json_decode((string) $step['result'], true)['data'][$value[2]] ?? 0;
            }
        }
    }

    $ids = array();

    foreach ($given as $id) {
        if (!is_scalar($id) || !ctype_digit((string) $id) || ((int) $id <= 0)) {
            return array();
        }

        $ids[(int) $id] = (int) $id;
    }

    return array_values($ids);
}

/**
 * The records a box names: by the id in its settings, or the ones its value
 * gave in the run, of every pass.
 *
 * @param string     $kind
 * @param array      $config
 * @param string     $node_id
 * @param array|null $run
 * @param array[]    $steps
 * @return array[] type of ws_change_types() or 'task', id; 0 where it cannot
 *                 be told, or a field names another record read by the same scope
 */
function ws_flow_box_records($kind, $config, $node_id = '', $run = null, $steps = array())
{
    switch ((string) $kind) {
        case 'email':
            return array_merge(((int) ($config['page_id'] ?? 0) > 0) ? array(array('page', (int) $config['page_id'])) : array(),
                ((string) ($config['recipient'] ?? '') === 'group') ? array(array('contact_group', (int) ($config['group_id'] ?? 0))) : array());

        // The title of a task opened in a contact's run ends with the name.
        case 'task':
            return (($run !== null) && ((string) ($run['subject_type'] ?? '') === 'contact')) ? array(array('contact', (int) $run['subject_id'])) : array();

        case 'contact_group':
            return array(array('contact_group', (int) ($config['group_id'] ?? 0)));

        case 'condition':
            $config = (array) ($config['rule'] ?? array());

            if ((string) ($config['type'] ?? '') === 'task_label') {
                return array_map(function ($id) {
                    return array('task', $id);
                }, ws_flow_value_records($config['task'] ?? '', $run, $steps) ?: array(0));
            }

            break;

        case 'records_find':
            return array_map(function ($id) use ($config) {
                return array((string) ($config['record'] ?? ''), $id);
            }, ws_flow_found_records($node_id, $steps));

        case 'change':
        case 'record_get':
            break;

        default:
            return array();
    }

    $type = (string) ($config['record'] ?? '');
    $types = ws_change_types();
    $scope = isset($types[$type]) ? ws_change_own_scope($types[$type]) : '';

    foreach (array_merge(array((string) ($config['field'] ?? '')), array_keys((array) ($config['fields'] ?? array()))) as $field) {
        $points = ws_change_names_kind($type, (string) $field);

        if (($points !== '') && ((ws_change_named_kinds()[$points]['scope'] ?? $scope) === $scope) && !in_array($points, ws_flow_team_kinds(), true)) {
            return array(array($type, 0));
        }
    }

    $id = $config['id'] ?? 0;

    if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0)) {
        return array(array($type, (int) $id));
    }

    // A record the box added, or one its value named, by what each pass kept.
    return array_map(function ($id) use ($type) {
        return array($type, $id);
    }, ws_flow_value_records('{{node.' . $node_id . '.record_id}}', $run, $steps) ?: (ws_flow_value_records($id, $run, $steps) ?: array(0)));
}

/**
 * The records a box that finds records listed, of every pass; 0 where its
 * list leaves one out.
 *
 * @param string  $node_id
 * @param array[] $steps
 * @return int[]
 */
function ws_flow_found_records($node_id, $steps)
{
    $ids = array();

    foreach ($steps as $step) {
        if ((string) $step['node_id'] !== (string) $node_id) {
            continue;
        }

        $data = json_decode((string) ($step['result'] ?? ''), true)['data'] ?? array();
        $list = json_decode((string) ($data['list'] ?? ''), true);

        if (!is_array($list) || (count($list) < (int) ($data['count'] ?? 0))) {
            return array(0);
        }

        foreach ($list as $item) {
            $id = (int) ($item['record_id'] ?? 0);
            $ids[$id] = $id;
        }
    }

    return $ids ? array_values($ids) : array(0);
}

/**
 * The scopes a box is read with beside the reader's own: that of each kind
 * whose records it names are all seen by the person.
 *
 * @param string     $kind
 * @param array      $config
 * @param string     $node_id
 * @param array|null $run
 * @param array[]    $steps
 * @param string[]   $open    ws_flow_person_reads(), its records
 * @return string[]
 */
function ws_flow_box_scopes($kind, $config, $node_id, $run, $steps, $open)
{
    $scopes = array();

    foreach (ws_flow_box_records($kind, $config, $node_id, $run, $steps) as $record) {
        $scopes[$record[0]][] = $open[$record[0] . ' ' . $record[1]] ?? '';
    }

    return array_map('current', array_filter($scopes, function ($given) {
        return !in_array('', $given, true);
    }));
}

/**
 * The kinds of record whose names everybody on the team reads.
 *
 * @return string[] kinds of ws_change_named_kinds()
 */
function ws_flow_team_kinds()
{
    return array('person', 'department', 'label', 'board_column');
}

/**
 * The records a run is about: what started it, or started the flow that
 * started it, what that event's filter chose, and the contact it is for.
 *
 * @param array|null $run
 * @return array[] kind of ws_change_named_kinds(), id; 0 where it cannot be told
 */
function ws_flow_run_records($run)
{
    if ($run === null) {
        return array();
    }

    $context = ws_flow_run_context($run);
    $event = (string) ($context['event'] ?? '');
    $records = ((string) ($run['subject_type'] ?? '') === 'contact') ? array(array('contact', (int) $run['subject_id'])) : array();

    if ($event !== '') {
        $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : null;
        $record = ($payload !== null) ? ws_events_record_of($event, $payload) : array('', 0);
        $kinds = ws_flow_event_reads($event, $payload);

        if (($record[0] !== '') && ($event !== 'workspace.flow.run.failed')) {
            $records[] = $record;
            $kinds = array_diff($kinds, array($record[0]), ($record[0] === 'form') ? array('form_page') : array());
        }

        foreach ($kinds as $kind) {
            $records[] = array($kind, ($kind === 'contact_group') ? (int) ($payload['group_id'] ?? 0) : 0);
        }

        return $records;
    }

    // Another flow's box carries the event that started that flow, if any.
    $trigger = (string) ($context['trigger'] ?? '');

    foreach (($trigger === 'chain') ? array() : (ws_flow_box_reads($trigger, array()) ?? array('')) as $kind) {
        if (!$records || ($kind !== 'contact')) {
            $records[] = array($kind, 0);
        }
    }

    return $records;
}

/**
 * What a person reads of the records the boxes of these graphs name, told as
 * an application's scopes are (ws_flow_boxes_unread()): the scopes whose
 * every kind they open whole, and the records they may see among the ones
 * the boxes and the runs name. A kind that is neither is not theirs.
 *
 * @param array   $viewer
 * @param array[] $graphs
 * @param array[] $items  ws_flow_reader(), none where the graphs alone are read
 * @return array whole (scopes), records ("type id" => scope; "tag type id",
 *               "kind type" and "run id" => '')
 */
function ws_flow_person_reads($viewer, $graphs, $items = array())
{
    if (!is_array($viewer) || ((int) ($viewer['id'] ?? 0) <= 0) || !empty($viewer['guest_id'])) {
        return array('whole' => array(), 'records' => array());
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/title_readers.php');
    ws_change_open_load();
    $viewer = ws_title_viewer($viewer);
    $types = ws_change_types();
    $scopes = array('task' => 'tasks:read');
    $whole = array();
    $records = array();

    // The accounts' papers have no kind of change; a right opens them whole.
    foreach (array('erp', 'erp_cash') as $right) {
        $whole[$right . ':read'] = !empty($viewer[$right]);
    }

    foreach ($types as $type => $kind) {
        $scopes[$type] = $scopes[$type] ?? ws_change_own_scope($kind);
        $whole[$scopes[$type]] = ($whole[$scopes[$type]] ?? true) && (ws_title_kind_open($viewer, $type) === true);
    }

    $whole = array_keys(array_filter($whole));
    $asked = array();
    $texts = array();
    $about = array();

    foreach ($items ?: array_map(function ($graph) {
        return array('graph' => $graph);
    }, $graphs) as $item) {
        $run = $item['run'] ?? null;
        $steps = (array) ($item['steps'] ?? array());

        foreach ((array) ($item['graph']['nodes'] ?? array()) as $node) {
            $config = (array) ($node['config'] ?? array());
            $named = ((string) $node['kind'] === 'assist') ? ws_flow_assist_records($node['id'], $steps) : ws_flow_box_records($node['kind'], $config, (string) $node['id'], $run, $steps);

            foreach ($named as $record) {
                if (($record[1] > 0) && isset($scopes[$record[0]]) && !in_array($scopes[$record[0]], $whole, true)) {
                    $asked[$record[0]][$record[1]] = $record[1];
                }
            }

            // A graph many runs follow is looked at once.
            if ($config && (strpos($text = (string) json_encode($config, JSON_UNESCAPED_SLASHES), '<') !== false)) {
                $texts[$text] = $text;
            }
        }

        $texts[] = implode(' ', array_column((array) ($item['tried'] ?? array()), 'text'));

        if (array_key_exists('run', $item)) {
            $about[(int) ($run['id'] ?? 0)] = ws_flow_run_records($run);
        }
    }

    $tokens = ws_tokens(implode(' ', $texts));
    $tags = '/^(?:' . ($about ? ws_token_types_pattern() : '-') . ')$/';

    foreach ($about as $run_records) {
        foreach ($run_records as $record) {
            if (($record[1] <= 0) || ws_flow_kinds_read(array($record[0]), $whole)) {
                continue;
            }

            if (preg_match($tags, $record[0]) === 1) {
                $tokens[] = array('sigil' => '#', 'type' => $record[0], 'id' => $record[1]);
            } elseif (isset($scopes[$record[0]])) {
                $asked[$record[0]][$record[1]] = $record[1];
            }
        }
    }

    foreach ($asked as $type => $ids) {
        foreach (($type === 'task') ? ws_flow_tasks_seen($viewer, $ids) : ws_title_records_open($viewer, $type, array_values($ids)) as $id) {
            $records[$type . ' ' . $id] = $scopes[$type];
        }
    }

    foreach ($tokens ? ws_refs_resolve($viewer, $tokens) : array() as $tag => $ref) {
        if (!empty($ref['known'])) {
            $records['tag ' . str_replace(':', ' ', $tag)] = '';
        }
    }

    foreach (!empty($viewer['member']) ? ws_flow_team_kinds() : array() as $kind) {
        $records['kind ' . $kind] = '';
    }

    foreach ($about as $run_id => $run_records) {
        $seen = true;

        foreach ($run_records as $record) {
            $seen = $seen && (ws_flow_kinds_read(array($record[0]), $whole) || isset($records['tag ' . $record[0] . ' ' . $record[1]]) || isset($records[$record[0] . ' ' . $record[1]]));
        }

        if ($seen) {
            $records['run ' . $run_id] = '';
        }
    }

    return array('whole' => $whole, 'records' => $records);
}

/**
 * The records an assistant's job lists as the ones it changed.
 *
 * @param string  $node_id
 * @param array[] $steps
 * @return array[] type, id
 */
function ws_flow_assist_records($node_id, $steps)
{
    $records = array();

    foreach ($steps as $step) {
        if ((string) $step['node_id'] === (string) $node_id) {
            foreach ((array) json_decode((string) (json_decode((string) ($step['result'] ?? ''), true)['data']['items'] ?? ''), true) as $item) {
                $records[] = array((string) ($item['record_type'] ?? ''), (int) ($item['record_id'] ?? 0));
            }
        }
    }

    return $records;
}

/**
 * Which of these tasks a person sees, their people read once for all.
 *
 * @param array $viewer
 * @param int[] $ids
 * @return int[]
 */
function ws_flow_tasks_seen($viewer, $ids)
{
    $people = ws_task_assignees_map(array_values($ids));
    $seen = array();

    foreach ((array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . implode(',', array_map('intval', $ids)) . ") AND " . ws_task_live_sql()) as $task) {
        if (ws_can_see_task($viewer, $task, $people[(int) $task['id']] ?? array())) {
            $seen[] = (int) $task['id'];
        }
    }

    return $seen;
}
