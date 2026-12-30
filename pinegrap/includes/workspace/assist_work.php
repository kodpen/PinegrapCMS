<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what else the job of a "Complete with an assistant" flow box
 * gives beside changes, pictures and pages: a task with its parts
 * (propose_task), a note on a task (add_task_note), a scheduled action
 * (propose_scheduled_action) and a post's draft (draft_post).
 *
 * A task and a note are changes of the area "Workspace", checked, limited
 * and decided as every other of the job. A scheduled action is drafted as a
 * flow that waits on the work card for the person the flow runs for, whatever
 * the area's level: they open it on the canvas and publish it. A post's draft
 * is written into the site at once, so only where its area is at "Applies"
 * and nobody is to look first; elsewhere propose_record or propose_page keeps
 * it as a proposal. It counts in "Made things a run", once however often the
 * step is repeated (config.posts).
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
 * The tools of this file. Pure.
 *
 * @return string[]
 */
function ws_assist_work_names()
{
    return array('propose_task', 'add_task_note', 'propose_scheduled_action', 'draft_post', 'search_web', 'read_web_page');
}

/**
 * The same tools as a job is given them: each where its area lets the job
 * propose, the draft of a post where it applies.
 *
 * @param array $row   the request
 * @param array $job
 * @param array $actor who the flow runs for, ws_ai_viewer()
 * @return array[]
 */
function ws_assist_work_tools($row, $job, $actor)
{
    $tool = function ($name, $description, $properties, $required) {
        return array('type' => 'function', 'function' => array(
            'name'        => $name,
            'description' => ws_assist_work_words($description),
            'parameters'  => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required),
        ));
    };
    $may = function ($type, $action, $area = null) use ($job) {
        return in_array(ws_assist_gate($job, $type, $action, 0, array(), $area), array('propose', 'apply'), true);
    };
    $tools = array();

    if ($may('task', 'create')) {
        $tools[] = ws_ai_task_tool($tool, false);
    }

    if ($may('task_note', 'create')) {
        $tools[] = ws_ai_task_note_tool($tool);
    }

    if ($may('', 'schedule', 'workspace') && ws_scheduled_draft_ai_offered($row, $actor)) {
        $tools[] = ws_scheduled_draft_ai_tool($tool);
    }

    if (ws_assist_work_post_applies($job, 'record_new') || ws_assist_work_post_applies($job, 'page_new')) {
        foreach (ws_ai_posts_tools($tool, ws_assist_reading_row($row), $actor) as $one) {
            if ($one['function']['name'] === 'draft_post') {
                $tools[] = $one;
            }
        }
    }

    // The box's switch "Web search" (ai_web_search.php).
    if (ws_ai_web_job_may($job)) {
        $tools = array_merge($tools, ws_ai_web_tool_list($tool));
    }

    return $tools;
}

/**
 * A window's words said for a job: nobody asked it and nothing stands under
 * an answer. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_assist_work_words($text)
{
    return strtr((string) $text, array(
        'only when the request asks for tasks. It is shown under your answer and opened with one click.' => 'only when the job asks for tasks. It waits on the job\'s card.',
        'only when the request asks in so many words for a note on that task' => 'only when the job asks for a note on that task',
        'only when the request asks for something to be done later on its own' => 'only when the job asks for something to be done later on its own',
        'waits under your answer; the person who asked opens it' => 'waits on the job\'s card; the person the flow runs for opens it',
        'with the request as one complete sentence' => 'as one complete sentence',
        'the person publishes it on its own screen' => 'a person publishes it on its own screen',
    ));
}

/**
 * Whether a job writes a post's draft itself: its area applies, and no second
 * assistant looks first.
 *
 * @param array  $job
 * @param string $type record_new, or page_new for a folder of article pages
 * @return bool
 */
function ws_assist_work_post_applies($job, $type)
{
    return (ws_assist_gate($job, $type, 'create', 0) === 'apply') && (ws_assist_job_settings($job)['second']['assistant'] === '')
        && !ws_assist_second_did_job(json_decode((string) ($job['config'] ?? ''), true));
}

/**
 * Runs one of these tools behind the job's gate and limits.
 *
 * @param array  $row   the request
 * @param array  $state by reference: post_n, scheduled_todo, proposals
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return array what the model is told
 */
function ws_assist_work_run($row, &$state, $job, $name, $args)
{
    if (ws_assist_second_is($row) || !in_array($name, ws_assist_work_names(), true)) {
        return array('error' => 'There is no tool named ' . $name . ' in this job.');
    }

    // Loaded here too: a step may run a tool without drawing the list up.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');

    if (in_array($name, ws_ai_web_tool_names(), true)) {
        return ws_ai_web_job_run($state, $job, $name, (array) $args);
    }

    ws_person_ask_again((int) $job['actor_id']);
    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor) {
        return array('error' => 'The person the flow runs for is no longer a member of the workspace.');
    }

    $args = (array) $args;

    if ($name === 'draft_post') {
        return ws_assist_work_post($row, $state, $job, $actor, $args);
    }

    if ($name === 'propose_scheduled_action') {
        return ws_assist_work_schedule($row, $state, $job, $actor, $args);
    }

    $keep = array_intersect_key($args, array('new' => 1, 'again' => 1, 'reason' => 1, 'rule' => 1));

    if ($name === 'propose_task') {
        $fields = ws_ai_task_whole_fields($args, (int) $actor['id']);
        $channel = ws_channel((int) $job['channel_id']);

        // As one proposed in a channel, it is the report channel's.
        if ($channel && !ws_channel_is_assistant_talk($channel)) {
            $fields['channel_id'] = (int) $channel['id'];
        }

        return ws_assist_work_change($row, $state, array('type' => 'task', 'fields' => $fields, 'whole' => true) + $keep);
    }

    $task = ws_task((int) ($args['task_id'] ?? 0));

    if (!$task || !ws_search_ai_task_reached($actor, $task) || (ws_assist_gate($job, 'task', 'read', (int) $task['id']) === 'off')) {
        return array('error' => 'There is no such task, or it cannot be read in this job.');
    }

    return ws_assist_work_change($row, $state, array('type' => 'task_note', 'fields' => array('task_id' => array((int) $task['id']), 'text' => (string) (is_scalar($args['text'] ?? '') ? $args['text'] : ''))) + $keep);
}

/**
 * A new record proposed as propose_change proposes it, past its gate, its
 * limit and a trial. In a list the turn's record in hand stays what it is.
 *
 * @param array $row
 * @param array $state by reference
 * @param array $call  type, fields
 * @return array
 */
function ws_assist_work_change($row, &$state, $call)
{
    $record = $state['record'] ?? null;

    if ($record !== null) {
        $state['record'] = $call['type'] . ':0';
    }

    $told = ws_assist_tool_run($row, $state, 'propose_change', array('action' => 'create', 'id' => 0) + $call);

    if ($record !== null) {
        $state['record'] = $record;
    }

    return $told;
}

/**
 * propose_scheduled_action of a job: the sentence is drafted as in a window,
 * and the draft waits on the card, whatever the area's level.
 *
 * @param array $row
 * @param array $state by reference
 * @param array $job
 * @param array $actor
 * @param array $args  sentence
 * @return array
 */
function ws_assist_work_schedule($row, &$state, $job, $actor, $args)
{
    if (!in_array(ws_assist_gate($job, '', 'schedule', 0, array(), 'workspace'), array('propose', 'apply'), true) || !ws_scheduled_draft_ai_offered($row, $actor)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_scheduled_action', 'action' => 'create'));

        return array('error' => 'Outside the job\'s permission: a scheduled action cannot be proposed in this job. Leave it and go on.');
    }

    // A trial proposes none and says so (assist_trial.php).
    if (!empty($job['trial'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

        return ws_assist_trial_held($job, 'propose_scheduled_action', $args, $state);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $over = ws_assist_change_refusal(ws_assist_design_counted($state), 'flow:draft:new', (int) ($state['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT));

    return ($over !== '') ? array('error' => $over) : ws_scheduled_draft_ai_propose($row, $state, $args);
}

/* ---------------------------------------------------------------------------
   A post's draft
   --------------------------------------------------------------------------- */

/**
 * draft_post of a job.
 *
 * @param array $row
 * @param array $state by reference: post_n
 * @param array $job
 * @param array $actor
 * @param array $args  home, values
 * @return array
 */
function ws_assist_work_post($row, &$state, $job, $actor, $args)
{
    $homes = ws_ai_posts_all_homes($actor, true);
    $home = is_scalar($args['home'] ?? null) ? ($homes['homes'][(int) $args['home']] ?? null) : null;

    if (!$home) {
        return array('error' => ($homes['error'] !== '') ? $homes['error'] : 'home must be the id of a home find_post_homes gave.');
    }

    $type = ($home['kind'] === 'page') ? 'page_new' : 'record_new';
    $settings = ws_assist_job_settings($job);
    $folder = (int) ($settings['scope']['page_new']['folder'] ?? 0);
    $inside = ($type === 'record_new') ? ws_assist_rn_inside($settings, (int) $home['home'])
        : (($folder <= 0) || in_array((int) ($home['folder'] ?? 0), ws_assist_folder_tree($folder), true));

    if (!$inside || !ws_assist_work_post_applies($job, $type)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'draft_post', 'action' => 'create'));

        return array('error' => !$inside ? 'Outside the job\'s permission: this home is not one the job may write in. Leave it and go on.'
            : 'This job writes nothing into the site by itself, so no draft was made. Propose the post with ' . (($type === 'page_new') ? 'propose_page' : 'propose_record') . ' if you have it; else say so in your answer.');
    }

    // A trial writes nothing (assist_trial.php).
    if (!empty($job['trial'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');

        return ws_assist_trial_made($state, $job, 'draft_post', (array) $args) ?? ws_assist_trial_held($job, 'draft_post', $args, $state);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    $token = bin2hex(random_bytes(8));
    $place = ws_assist_made_begin($row, $state, $job, 'draft_post', $args, array('key' => (int) $row['id'] . ':post' . (int) ($state['post_n'] ?? 0), 'token' => $token, 'kind' => 'post'), 'posts');

    if (isset($place['error'])) {
        return $place;
    }

    $state['post_n'] = (int) ($state['post_n'] ?? 0) + 1;

    if ($place['had'] !== null) {
        return array('drafted' => true, 'id' => (int) $place['had']['record_id'], 'note' => 'It was written earlier in this run and is not written again.');
    }

    $told = ws_ai_posts_tool_run(ws_assist_reading_row($row), $state, 'draft_post', $args, $actor);

    if (!empty($told['error']) || ((int) ($told['id'] ?? 0) <= 0)) {
        ws_assist_made_write((int) $job['id'], $token, null, 'posts');

        return $told;
    }

    $title = ws_ai_posts_title((array) $args['values'], (array) ($home['__fields'] ?? array()));
    ws_assist_made_write((int) $job['id'], $token, array('token' => '', 'record_id' => (int) $told['id'], 'type' => ($type === 'page_new') ? 'page' : 'form',
        'name' => ($title !== '') ? $title : (string) $home['name'], 'home' => (string) $home['name'], 'url' => (string) preg_replace('/^https?:\/\/[^\/]+/i', '', (string) $told['open']), 'time' => time()), 'posts');
    ws_assist_log((int) $job['id'], 'made', array('id' => '#' . (int) $told['id'], 'thing' => 'post'));

    return $told;
}

/**
 * The drafted posts of a job as the part "Made" shows them to one reader: who
 * may not change the record is told that it is there and nothing else of it.
 *
 * @param array $viewer
 * @param array $config the job's config, decoded
 * @return array[] rows for ws_assist_made_html()
 */
function ws_assist_work_post_rows($viewer, $config)
{
    $rows = array();

    foreach (ws_assist_made_done($config, 'posts') as $one) {
        $open = ws_change_allowed($viewer, (string) $one['type'], (int) $one['record_id']);
        $rows[] = array(
            'icon'  => 'bi-journal-text',
            'thumb' => '',
            'edit'  => '',
            'url'   => $open ? (string) $one['url'] : '',
            'title' => $open ? (string) $one['name'] : lang('A post'),
            'line'  => $open ? lang(array('string' => 'Draft post · {var:1}', 'vars' => (string) $one['home'])) : lang('You may not open it.'),
        );
    }

    return $rows;
}

/* ---------------------------------------------------------------------------
   A scheduled action on the work card
   --------------------------------------------------------------------------- */

/**
 * The row of a drafted scheduled action: opened as a flow by the person it
 * waits for, set aside by whoever may, and never approved. Pure but for
 * lang().
 *
 * @param string     $state  ws_assist_card_state()
 * @param array      $change ws_ai_changes (id, status, error)
 * @param array|null $entry  its ws_changes_map() entry for the reader
 * @return array
 */
function ws_assist_work_flow_row($state, $change, $entry)
{
    $entry = is_array($entry) ? $entry : array();
    $status = (string) $change['status'];
    $title = (string) ($entry['record_label'] ?? '');
    $words = array('applied' => array(lang('Opened as a flow'), 'teal'), 'dismissed' => array(lang('Dismissed'), 'rose'));
    $row = array('kind' => 'change', 'title' => ($title !== '') ? $title : lang('A scheduled action'), 'line' => lang('Scheduled action'), 'tile' => array('icon' => 'bi-diagram-3', 'tone' => 'blue'),
        'pill' => null, 'change' => (int) $change['id'], 'buttons' => array());

    if ((string) ($entry['reason'] ?? '') !== '') {
        $row['line'] .= ' · ' . $entry['reason'];
    }

    if ($status !== 'pending') {
        list($label, $tone) = $words[$status] ?? array(lang('Not applied'), 'rose');

        return array('pill' => array('label' => $label, 'tone' => $tone), 'line' => $row['line'] . ((($status === 'dismissed') && ((string) ($change['error'] ?? '') !== '')) ? ' · ' . $change['error'] : '')) + $row;
    }

    if ($state !== 'working') {
        $row['buttons'] = array_keys(array_filter(array('open-flow' => !empty($entry['draft']), 'dismiss' => !empty($entry['can_dismiss']))));
    }

    return in_array('open-flow', $row['buttons'], true) ? $row : array('pill' => array('label' => lang('Proposal'), 'tone' => 'amber')) + $row;
}

/**
 * What tells one new task, or one note of a task, of a job from another: they
 * have no record yet, and a reply that corrects one keeps the rest. Pure.
 *
 * @param string $type
 * @param mixed  $fields the change's, JSON or decoded
 * @return string '' for every other kind
 */
function ws_assist_work_name($type, $fields)
{
    $by = array('task' => 'title', 'task_note' => 'task_id');
    $fields = is_array($fields) ? $fields : json_decode((string) $fields, true);

    foreach (isset($by[(string) $type]) ? (array) $fields : array() as $field) {
        if (is_array($field) && ((string) ($field['name'] ?? '') === $by[(string) $type])) {
            return mb_strtolower(trim(implode(',', (array) ($field['to'] ?? ''))));
        }
    }

    return '';
}

/**
 * The records of a job as the boxes after it are given them: its new records
 * and its changes over many share one row with no record, which here becomes a
 * row each, named by its own words as the card names it. One that was not made
 * is told by its kind: no record says who may read its name. Pure but for
 * lang().
 *
 * @param array[] $items   ws_assist_items of the job
 * @param array[] $changes its ws_ai_changes (record_type, record_id, action, status, fields)
 * @return array[] rows of ws_assist_items, title, record_id and status filled
 */
function ws_assist_work_items_each($items, $changes)
{
    $out = array();
    $named = array('task' => 'title', 'product_new' => 'name', 'page_new' => 'title', 'record_new' => 'answers', 'task_note' => 'text');

    foreach ((array) $items as $item) {
        $each = array();

        foreach (((int) $item['record_id'] === 0) ? (array) $changes : array() as $change) {
            if (ws_assist_change_item($change, $items) !== $item['record_type'] . ':0') {
                continue;
            }

            $fields = json_decode((string) ($change['fields'] ?? ''), true);
            $fields = is_array($fields) ? $fields : array();
            $title = '';

            if ((string) $change['action'] === 'bulk') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
                $title = isset($fields['type'], $fields['action']) ? ws_bulk_summary_unnamed($fields, ws_assist_bulk_reach($fields)) : '';
            }

            if (($title === '') && ((int) $change['record_id'] === 0)) {
                $title = (string) (ws_change_types()[(string) $change['record_type']]['label'] ?? '');
            }

            foreach (($title === '') ? $fields : array() as $field) {
                if (is_array($field) && ((string) ($field['name'] ?? '') === ($named[(string) $change['record_type']] ?? '')) && ($title === '')) {
                    $title = trim((string) preg_replace('/\s+/u', ' ', implode(', ', array_filter((array) ($field['to'] ?? ''), 'is_scalar'))));
                }
            }

            $each[] = array(
                'title'     => mb_substr(($title !== '') ? $title : (string) $item['title'], 0, 255),
                'record_id' => (int) $change['record_id'],
                'status'    => ws_assist_item_state('', array((string) $change['status']), false),
            ) + ($each ? array('question' => '') : array()) + $item;
        }

        $out = array_merge($out, $each ? $each : array($item));
    }

    return $out;
}
