<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - one change over many records (propose_bulk_change) by the job
 * of a "Complete with an assistant" flow box.
 *
 * The change is the windows' own (bulk.php, bulk_work.php). Here every record
 * it reaches passes the job's gate as a change of its own would, and counts
 * against the box's most changes: a job that may change ten records changes
 * ten this way too. The records are fixed as it is proposed, so the yes
 * covers those that were looked at. Whatever the area's level, it waits for a
 * person, and it neither deletes nor has a model write words after the yes.
 *
 * Loaded by the job's own path (assist_jobs.php). No table or column.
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
 * The change a row of a bulk change stands for, as the gate asks it: a new
 * product is the area's kind for a new one. Pure.
 *
 * @param string $type
 * @param string $action update | create
 * @return string[] type, action
 */
function ws_assist_bulk_as($type, $action)
{
    return ((string) $action === 'create') ? array(((string) $type === 'product') ? 'product_new' : (string) $type, 'create') : array((string) $type, 'update');
}

/**
 * What a job may do to many records at once. Listed by name: an operation
 * that comes later, or one that writes documents or to people (run), is none
 * until it stands here, as the gate is asked for a plain update. Pure.
 *
 * @return string[]
 */
function ws_assist_bulk_operations()
{
    return array('set', 'percent', 'add', 'values', 'pictures', 'picture_texts', 'hand_over');
}

/**
 * The kinds a job may change, and make, many of at once. Not orders: their
 * rows invoice, label and ship, which the gate is asked one order at a time.
 *
 * @param array $job
 * @return array update, create: kinds
 */
function ws_assist_bulk_kinds($job)
{
    $kinds = array('update' => array_diff(ws_bulk_types(), array('order')), 'create' => array('product', 'task'));

    foreach ($kinds as $action => $types) {
        $kinds[$action] = array_values(array_filter($types, function ($type) use ($job, $action) {
            list($as, $does) = ws_assist_bulk_as($type, $action);

            return isset(ws_change_types()[$type]) && in_array(ws_assist_gate($job, $as, $does, 0, array(), null, true), array('propose', 'apply'), true);
        }));
    }

    return $kinds;
}

/**
 * The tool of a job, none in a list, whose turns are about one record each,
 * and none where no kind may be changed.
 *
 * @param array $job
 * @return array[]
 */
function ws_assist_bulk_tools($job)
{
    if (((string) ($job['mode'] ?? '') === 'list') || !ws_bulk_ready()) {
        return array();
    }

    $kinds = ws_assist_bulk_kinds($job);

    if (!$kinds['update'] && !$kinds['create']) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
    $tool = ws_bulk_ai_tool(function ($name, $description, $properties, $required) use ($kinds) {
        $properties['type']['enum'] = array_values(array_unique(array_merge($kinds['update'], $kinds['create'])));
        $properties['action']['enum'] = array_keys(array_filter($kinds));
        $properties['operation']['enum'] = ws_assist_bulk_operations();
        $properties['field']['description'] = 'The field to change.';
        unset($properties['instruction']);

        return array('type' => 'function', 'function' => array(
            'name'        => $name,
            'description' => 'Propose one change for many records at once, only when the job asks to change many the same way or to make several. It waits on the job\'s card as one proposal a person answers. Every record it reaches counts as one of the job\'s changes. '
                . 'Changed: ' . ($kinds['update'] ? implode(', ', $kinds['update']) : 'none') . '. Made, with rows: ' . ($kinds['create'] ? implode(', ', $kinds['create']) : 'none') . '.',
            'parameters'  => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required),
        ));
    }, array_filter(array_merge($kinds['update'], $kinds['create']), 'ws_change_currency_kind') ? ws_change_currency_params() : array());

    return array($tool);
}

/**
 * The fields a bulk change writes on every record. Pictures given out name
 * the field of the products they go on. Pure.
 *
 * @param array $spec ws_bulk_input()'s
 * @return string[]
 */
function ws_assist_bulk_fields($spec)
{
    return ws_bulk_pictures_is($spec) ? array(($spec['operation'] === 'picture_texts') ? 'image_alts' : 'images')
        : array_map('strval', (array) (($spec['fields'] ?? array()) ?: array($spec['field'] ?? '')));
}

/**
 * What of a checked bulk change the gate is asked: each record with the
 * fields it changes. Pure but for the records a rule finds.
 *
 * @param array $spec   ws_bulk_input()'s
 * @param array $actor
 * @return array[] id, fields
 */
function ws_assist_bulk_rows($spec, $actor)
{
    if (ws_bulk_work_is($spec)) {
        return array_map(function ($row) {
            return array('id' => (int) $row['id'], 'fields' => array_map('strval', array_column((array) $row['fields'], 'name')));
        }, array_values((array) $spec['rows']));
    }

    if (($spec['action'] ?? '') === 'create') {
        return array_map(function ($row) {
            return array('id' => 0, 'fields' => array_map('strval', array_keys((array) $row)));
        }, array_values((array) $spec['rows']));
    }

    $fields = ws_assist_bulk_fields($spec);

    return array_map(function ($id) use ($fields) {
        return array('id' => (int) $id, 'fields' => $fields);
    }, (array) ws_bulk_match($spec, $actor)['ids']);
}

/**
 * What a bulk change writes: each record with each field, a new one by its
 * name. Two that share one of these write the same thing twice. Pure.
 *
 * @param mixed      $spec ws_ai_changes.fields or ws_bulk_input()'s spec, JSON or decoded
 * @param int[]|null $ids  the records a rule found, where the spec names none
 * @return string[]
 */
function ws_assist_bulk_touches($spec, $ids = null)
{
    $spec = is_array($spec) ? $spec : (array) json_decode((string) $spec, true);
    $type = (string) ($spec['type'] ?? '');
    $out = array();

    if (($spec['action'] ?? '') === 'create') {
        foreach ((array) ($spec['rows'] ?? array()) as $row) {
            $name = (string) (is_scalar($row['name'] ?? null) ? $row['name'] : (is_scalar($row['title'] ?? null) ? $row['title'] : ''));
            $out[] = ($name !== '') ? $type . ':new:' . mb_strtolower(trim($name)) : '';
        }

        return array_values(array_unique(array_filter($out)));
    }

    if (ws_bulk_work_is($spec)) {
        foreach ((array) ($spec['rows'] ?? array()) as $row) {
            foreach (array_column((array) ($row['fields'] ?? array()), 'name') as $field) {
                $out[] = $type . ':' . (int) $row['id'] . ':' . $field;
            }
        }

        return array_values(array_unique($out));
    }

    $ids = $ids ?? ((array) ($spec['ids'] ?? array()) ?: array_keys((array) ($spec['values'] ?? array())));
    $fields = ws_assist_bulk_fields($spec);

    foreach ($ids as $id) {
        foreach ($fields as $field) {
            $out[] = $type . ':' . (int) $id . ':' . $field;
        }
    }

    return array_values(array_unique($out));
}

/**
 * The bulk changes of an answer a new one takes the place of. Both would be
 * applied, and a price raised twice, so one that covers all of an earlier one
 * replaces it, and one that covers a part is refused: the rest of the earlier
 * one would be lost without a word. Pure.
 *
 * @param array[]  $changes the answer's changes by key, bulk ones with touches
 * @param string[] $touches ws_assist_bulk_touches() of the new one
 * @return array replaced: keys, part: how many it shares with one it does not cover
 */
function ws_assist_bulk_before($changes, $touches)
{
    $out = array('replaced' => array(), 'part' => 0);

    foreach ((array) $changes as $key => $change) {
        $before = (array) ($change['touches'] ?? array());
        $shared = array_intersect($before, (array) $touches);

        if ($shared && (count($shared) === count($before))) {
            $out['replaced'][] = (string) $key;
        } elseif ($shared) {
            $out['part'] = max($out['part'], count($shared));
        }
    }

    return $out;
}

/**
 * The answer's changes without some of them. A bulk change's key is its place
 * in the list, so those left are named again, or the next one would take the
 * key of one that stands. Pure.
 *
 * @param array    $state
 * @param string[] $keys
 * @return array the state
 */
function ws_assist_bulk_without($state, $keys)
{
    $changes = array();
    $names = array();

    foreach ((array) ($state['proposals']['changes'] ?? array()) as $key => $change) {
        if (!in_array((string) $key, (array) $keys, true)) {
            $names[$key] = (strpos((string) $key, 'bulk:') === 0) ? 'bulk:' . count($changes) : $key;
            $changes[$names[$key]] = $change;
        }
    }

    // The waiting cards a change repeats are kept under its key.
    foreach (array('twins', 'twins_stood') as $list) {
        $kept = array();

        foreach ((array) ($state[$list] ?? array()) as $key => $value) {
            if (isset($names[$key]) || !isset($state['proposals']['changes'][$key])) {
                $kept[$names[$key] ?? $key] = $value;
            }
        }

        $state = isset($state[$list]) ? array($list => $kept) + $state : $state;
    }

    $state['proposals']['changes'] = $changes;

    return $state;
}

/**
 * propose_bulk_change of a job.
 *
 * @param array $row
 * @param array $state by reference
 * @param array $job
 * @param array $args
 * @return array what the model is told
 */
function ws_assist_bulk_run($row, &$state, $job, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $args = (array) $args;
    $type = strtolower(trim((string) (is_scalar($args['type'] ?? '') ? $args['type'] : '')));
    $action = ((string) ($args['action'] ?? 'update') === 'create') ? 'create' : 'update';

    if (ws_assist_second_is($row) || isset($state['record'])) {
        return array('error' => 'There is no tool named propose_bulk_change in this job.');
    }

    $operation = is_scalar($args['operation'] ?? '') ? strtolower(trim((string) ($args['operation'] ?? ''))) : '?';

    if (((string) ($args['action'] ?? '') === 'delete') || (($operation !== '') && !in_array($operation, ws_assist_bulk_operations(), true))) {
        return array('error' => 'A job neither deletes many records at once nor has their words written later, and it runs no documents, shipments or reminders for many: give the words yourself with operation values, and propose anything else one record at a time with propose_change.');
    }

    ws_person_ask_again((int) $job['actor_id']);
    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor || !in_array($type, ws_assist_bulk_kinds($job)[$action], true)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_bulk_change', 'record_type' => $type, 'action' => $action, 'record_id' => 0));

        return array('error' => 'Outside the job\'s permission: many records of this kind cannot be ' . (($action === 'create') ? 'made' : 'changed') . ' in this job. Leave it and go on.');
    }

    $bulk = array('type' => $type, 'action' => $action) + $args;

    foreach (array('rows', 'filter', 'fields') as $list) {
        $read = is_string($bulk[$list] ?? null) ? json_decode($bulk[$list], true) : null;
        $bulk[$list] = is_array($read) ? $read : ($bulk[$list] ?? null);
    }

    $bulk = array_filter($bulk, function ($value) {
        return ($value !== null) && ($value !== '');
    });
    $checked = ws_bulk_input($actor, $bulk);

    if (!$checked['ok']) {
        return array('error' => $checked['error']);
    }

    // Every record is asked as a change of its own.
    $rows = ws_assist_bulk_rows($checked['spec'], $actor);
    list($as, $does) = ws_assist_bulk_as($type, $action);
    $outside = array();

    foreach ($rows as $at => $one) {
        if (!in_array(ws_assist_gate($job, $as, $does, $one['id'], $one['fields']), array('propose', 'apply'), true)) {
            $outside[] = ($one['id'] > 0) ? '#' . $one['id'] : 'rows[' . $at . ']';
        }
    }

    if ($outside) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_bulk_change', 'record_type' => $type, 'action' => $action, 'record_id' => 0));

        return array('error' => 'Outside the job\'s permission: ' . implode(', ', array_slice($outside, 0, 20)) . ((count($outside) > 20) ? ' and ' . (count($outside) - 20) . ' more' : '')
            . ' cannot be ' . (($action === 'create') ? 'made as asked' : 'changed this way') . ' in this job. Nothing was proposed: name the others with ids or values, or leave it.');
    }

    $touches = ws_assist_bulk_touches($checked['spec'], array_column($rows, 'id'));
    // A trial's proposals are in its own list (assist_trial.php).
    $before = ws_assist_bulk_before((empty($job['trial']) ? ($state['proposals']['changes'] ?? null) : ($state['trial_changes'] ?? null)) ?? array(), $touches);

    if ($before['part'] > 0) {
        return array('error' => 'An earlier bulk change of this answer already covers ' . $before['part'] . ' of these and others beside them, and both would be applied one after the other. Nothing was proposed. '
            . 'To correct the earlier one, send all of its records in one call, with operation values where they differ; it then takes the earlier one\'s place.');
    }

    // The one it replaces stands in no way, and stays if this one is refused.
    $held = $state;

    if (!empty($job['trial'])) {
        $state['proposals']['changes'] = (array) ($state['trial_changes'] ?? array());
    }

    $state = $before['replaced'] ? ws_assist_bulk_without($state, $before['replaced']) : $state;
    $most = (int) ($state['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT);
    $left = max(0, $most - ws_ai_changes_count(ws_assist_design_counted($state)));

    if (count($rows) > $left) {
        $state = $held;

        if (empty($state['limit_logged'])) {
            $state['limit_logged'] = 1;
            ws_assist_log((int) $job['id'], 'stopped', array('why' => 'changes'));
        }

        return array('error' => 'It reaches ' . count($rows) . ' records and this job may still change ' . $left . ' of its ' . $most . '. Nothing was proposed. '
            . (($left > 0) ? 'Name at most ' . $left . ' of them and say in your answer which are left.' : 'Propose nothing more; call answer.'));
    }

    // A trial proposes none and says so (assist_trial.php), but counts it.
    if (!empty($job['trial'])) {
        $trial = $state['proposals']['changes'];
        $trial['bulk:' . count($trial)] = array('type' => $type, 'action' => 'bulk', 'record_id' => 0, 'count' => count($rows), 'touches' => $touches);
        $state = array('trial_changes' => $trial) + $held;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

        return ws_assist_trial_held($job, 'propose_bulk_change', array('action' => $action, 'records' => count($rows), 'type' => $as, 'ids' => array_column($rows, 'id')), $state);
    }

    // The records looked at now are the ones a yes changes.
    if (($action === 'update') && in_array((string) ($bulk['scope'] ?? 'all'), array('all', 'group', 'search'), true) && !ws_bulk_work_is($bulk) && empty($checked['spec']['values'])) {
        $bulk = array('scope' => 'ids', 'ids' => array_column($rows, 'id'), 'only_these' => true) + $bulk;
        unset($bulk['group_id'], $bulk['search']);
    }

    $told = ws_ai_propose_bulk($row, $state, $bulk);

    if (empty($told['ok'])) {
        if ($before['replaced']) {
            $state['proposals'] = $held['proposals'];
            $state = array_intersect_key($held, array('twins' => 1, 'twins_stood' => 1)) + $state;
        }

        return $told;
    }

    $keys = array_keys($state['proposals']['changes']);
    $state['proposals']['changes'][end($keys)] += array('count' => count($rows), 'touches' => $touches);

    return array('note' => 'Proposed, not done: it waits on the job\'s card for a person\'s yes. Say in your answer what it changes and how many records it reaches.'
        . ($before['replaced'] ? ' It takes the place of your earlier bulk change of the same records and field in this answer: the person sees this one alone, reckoned on what the records hold now, so do not speak of the earlier one.' : '')) + $told;
}

/**
 * How many records a stored bulk change reaches. Pure.
 *
 * @param mixed $spec ws_ai_changes.fields, JSON or decoded
 * @return int at least 1
 */
function ws_assist_bulk_reach($spec)
{
    $spec = is_array($spec) ? $spec : json_decode((string) $spec, true);
    $spec = is_array($spec) ? $spec : array();

    return max(1, count((array) ($spec['rows'] ?? array())), count((array) ($spec['values'] ?? array())), count((array) ($spec['ids'] ?? array())));
}

/**
 * What the bulk changes of jobs count beyond one each.
 *
 * @param string $where of ws_ai_changes c and ws_assist_jobs j
 * @return int
 */
function ws_assist_bulk_more($where)
{
    $more = 0;

    foreach ((array) db_values("SELECT c.fields FROM ws_ai_changes c LEFT JOIN ws_assist_jobs j ON j.id = c.assist_job_id WHERE c.action = 'bulk' AND " . $where) as $fields) {
        $more += ws_assist_bulk_reach($fields) - 1;
    }

    return $more;
}

/**
 * What a bulk change's row on the work card says beside its kind: how many
 * records it reaches, while it is written how far it is, and once it is that
 * nothing was changed or how many could not be. Pure but for lang().
 *
 * @param array $entry its ws_changes_map() entry
 * @return string
 */
function ws_assist_bulk_line($entry)
{
    $total = (int) ($entry['bulk']['total'] ?? 0);
    $progress = $entry['bulk']['progress'] ?? null;
    $suffix = ($total === 1) ? '' : 's';

    if (!is_array($progress)) {
        return lang(array('string' => '{var:1} record{suffix:1}', 'vars' => $total, 'suffix' => $suffix));
    }

    $outcome = in_array((string) ($entry['status'] ?? ''), array('applied', 'failed'), true) ? (string) ($progress['outcome'] ?? '') : '';

    return lang(array('string' => '{var:1} / {var:2} record{suffix:2}', 'vars' => array((int) ($progress['done'] ?? 0), $total), 'suffix' => array('', $suffix))) . (($outcome !== '') ? ' · ' . $outcome : '');
}

/**
 * The records of a bulk change in "See the difference": each with what it
 * holds and what it would hold.
 *
 * @param array $entry its ws_changes_map() entry, for a reader who sees it
 * @return string
 */
function ws_assist_bulk_diff_html($entry)
{
    // The one who asked reads every row kept, another the first of them.
    $rows = (array) ($entry['bulk']['rows'] ?? array());
    $rows = $rows ? $rows : (array) ($entry['fields'] ?? array());
    $total = (int) ($entry['bulk']['total'] ?? 0);
    $html = '';

    $said = function ($text, $tag) {
        return '<td class="ws-diff-text">' . (($text !== '') ? '<' . $tag . '>' . h($text) . '</' . $tag . '>' : '') . '</td>';
    };

    foreach ($rows as $row) {
        $html .= '<tr><td>' . h((string) ($row['label'] ?? '')) . '</td>' . $said((string) ($row['from'] ?? ''), 'del') . $said((string) ($row['to'] ?? ''), 'ins') . '</tr>';
    }

    return '<div class="ws-diff-col"><table class="ws-fn-table"><thead><tr><th scope="col">' . h(lang('Record')) . '</th><th scope="col">' . h(lang('On the site now')) . '</th><th scope="col">'
        . h(lang('The assistant\'s proposal')) . '</th></tr></thead><tbody>' . $html . '</tbody></table>'
        . (($total > count($rows)) ? '<p class="pg-text-meta mt-2 mb-0">' . h(lang(array('string' => 'The first {var:1} of {var:2} records.', 'vars' => array(count($rows), $total)))) . '</p>' : '') . '</div>';
}
