<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Complete with an assistant" box of a flow (kind assist).
 * It hands an assistant (Pinegrap AI or a model assistant) a job: one
 * record, or a list of records, to look at and complete by proposals a
 * person decides on the box's work card. This file holds the box itself:
 * its settings as a draft keeps them, what it still lacks, its outcomes
 * and outputs, the assistants and memory entries its form offers, and the
 * check made with the owner's rights before it is published or run.
 *
 * The job engine is not in place yet, so the check refuses the box at the
 * end: a flow holding it stays a draft and no run meets it. While
 * WS_ASSIST_READY is false no new box is offered either
 * (ws_flow_kinds_not_offered()); a test site defines it true in its
 * config.php to draw the box.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Whether new boxes of this kind are offered: false until the box can run. */
if (!defined('WS_ASSIST_READY')) {
    define('WS_ASSIST_READY', false);
}

/** The characters of the box's instruction. */
define('WS_ASSIST_INSTRUCTION_MAX', 4000);

/** Records one run of a list looks at: by default, and at most. */
define('WS_ASSIST_RECORDS_DEFAULT', 20);
define('WS_ASSIST_RECORDS_MAX', 50);

/** Hours a proposal waits for its decision: by default, and at most. */
define('WS_ASSIST_CLOSES_DEFAULT', 24);
define('WS_ASSIST_CLOSES_MAX', 720);

/** Memory entries the box may name, and filters it may hold. */
define('WS_ASSIST_MEMORY_IDS_MAX', 20);
define('WS_ASSIST_FILTERS_MAX', 3);

/** Days a "not looked at for" filter counts: by default, and at most. */
define('WS_ASSIST_FILTER_DAYS_DEFAULT', 30);
define('WS_ASSIST_FILTER_DAYS_MAX', 365);

/** Memory entries the form offers at most. */
define('WS_ASSIST_MEMORY_OFFERED_MAX', 300);

/**
 * The outcomes the box may leave on, in the order the first that fits is
 * taken when a job ends: failed, changed, question, partial, rejected,
 * nothing. The list is in the order the canvas draws its arrows. Pure.
 *
 * @return string[]
 */
function ws_step_assist_outcomes()
{
    return array('changed', 'nothing', 'question', 'partial', 'rejected', 'failed');
}

/**
 * What kind of job the box gives: one job, or one turn per record of a
 * list (single first, the default). Pure.
 *
 * @return string[]
 */
function ws_step_assist_modes()
{
    return array('single', 'list');
}

/**
 * Which memory texts go to the assistant: none, the general memory's live
 * entries, the entries chosen, one entry chosen, or the entries carrying a
 * tag in the general memory and the report channel's (none first). Pure.
 *
 * @return string[]
 */
function ws_step_assist_memory_kinds()
{
    return array('none', 'general', 'selected', 'one', 'tag');
}

/**
 * The filters a list may be narrowed by: its review date has come, not
 * looked at by this box for some days, changed since this box's last look.
 * Pure.
 *
 * @return string[]
 */
function ws_step_assist_filter_keys()
{
    return array('review_due', 'not_looked', 'changed');
}

/**
 * An assistant as the box keeps it: ai, model:<id>, or '' for none. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_step_assist_assistant($value)
{
    $value = is_string($value) ? trim($value) : '';

    return (preg_match('/^(ai|model:[1-9][0-9]{0,9})$/', $value) === 1) ? $value : '';
}

/**
 * The memory choice as the box keeps it: its kind, the entries it names
 * (selected up to WS_ASSIST_MEMORY_IDS_MAX, one a single entry, the others
 * none) and its tag (for kind tag only, as a memory entry keeps a tag).
 * Pure.
 *
 * @param mixed $value
 * @return array kind, ids, tag
 */
function ws_step_assist_memory($value)
{
    $value = is_array($value) ? $value : array();
    $kind = (string) ($value['kind'] ?? '');
    $kind = in_array($kind, ws_step_assist_memory_kinds(), true) ? $kind : 'none';
    $ids = array();

    foreach ((is_array($value['ids'] ?? null) ? $value['ids'] : array()) as $id) {
        if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0)) {
            $ids[(int) $id] = (int) $id;
        }
    }

    $ids = array_values($ids);

    if ($kind === 'selected') {
        $ids = array_slice($ids, 0, WS_ASSIST_MEMORY_IDS_MAX);
    } elseif ($kind === 'one') {
        $ids = array_slice($ids, 0, 1);
    } else {
        $ids = array();
    }

    $tag = '';

    if ($kind === 'tag') {
        // One tag as a memory entry keeps it (ws_memory_tags()), cut at 32.
        $tags = ws_memory_tags(ws_flow_line($value['tag'] ?? '', 64));
        $tag = mb_substr((string) ($tags[0] ?? ''), 0, 32);
    }

    return array('kind' => $kind, 'ids' => $ids, 'tag' => $tag);
}

/**
 * The filters as the box keeps them: known keys once each, at most
 * WS_ASSIST_FILTERS_MAX, a "not looked at" filter with its days. Pure.
 *
 * @param mixed $value
 * @return array[] key, days
 */
function ws_step_assist_filters($value)
{
    $out = array();

    foreach ((is_array($value) ? $value : array()) as $filter) {
        $key = is_array($filter) ? (string) ($filter['key'] ?? '') : '';

        if (!in_array($key, ws_step_assist_filter_keys(), true) || isset($out[$key]) || (count($out) >= WS_ASSIST_FILTERS_MAX)) {
            continue;
        }

        $days = $filter['days'] ?? '';
        $out[$key] = array(
            'key'  => $key,
            'days' => ($key !== 'not_looked') ? 0
                : ((is_bool($days) || !is_numeric($days)) ? WS_ASSIST_FILTER_DAYS_DEFAULT : max(1, min(WS_ASSIST_FILTER_DAYS_MAX, (int) $days))),
        );
    }

    return array_values($out);
}

/**
 * The settings, as the box keeps them. Those of a list (source, filters,
 * resume, per_run, skip_same) are kept whatever the mode, so a box turned
 * back to a list finds them. Pure.
 *
 * @param array $config
 * @return array assistant, mode, instruction, memory, channel_id, source, filters, resume, per_run, skip_same, closes_in
 */
function ws_step_assist_normalize($config)
{
    $config = is_array($config) ? $config : array();
    $mode = (string) ($config['mode'] ?? '');
    $channel_id = $config['channel_id'] ?? 0;
    $source = strtolower(ws_flow_line($config['source'] ?? '', 40));
    $per_run = $config['per_run'] ?? '';
    $closes_in = $config['closes_in'] ?? '';
    $flag = function ($value, $default) {
        return ($value === null) ? $default : (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
    };

    return array(
        'assistant'   => ws_step_assist_assistant($config['assistant'] ?? ''),
        'mode'        => in_array($mode, ws_step_assist_modes(), true) ? $mode : 'single',
        'instruction' => ws_flow_lines($config['instruction'] ?? '', WS_ASSIST_INSTRUCTION_MAX),
        'memory'      => ws_step_assist_memory($config['memory'] ?? null),
        'channel_id'  => (is_int($channel_id) || (is_string($channel_id) && ctype_digit($channel_id))) ? max(0, (int) $channel_id) : 0,
        // A source of records by its key and id, such as form:12 or page.
        'source'      => (preg_match('/^[a-z_]{1,24}(:[1-9][0-9]{0,9})?$/', $source) === 1) ? $source : '',
        'filters'     => ws_step_assist_filters($config['filters'] ?? null),
        'resume'      => $flag($config['resume'] ?? null, true),
        'per_run'     => (is_bool($per_run) || !is_numeric($per_run)) ? WS_ASSIST_RECORDS_DEFAULT : max(1, min(WS_ASSIST_RECORDS_MAX, (int) $per_run)),
        'skip_same'   => $flag($config['skip_same'] ?? null, true),
        'closes_in'   => (is_bool($closes_in) || !is_numeric($closes_in)) ? WS_ASSIST_CLOSES_DEFAULT : max(1, min(WS_ASSIST_CLOSES_MAX, (int) $closes_in)),
    );
}

/**
 * What the box still lacks, in sentences: the assistant, the instruction,
 * the channel its work card goes to, and the memory its choice names (an
 * entry, or a tag). Pure.
 *
 * @param array  $config ws_step_assist_normalize()
 * @param string $name   the box's name in the sentences
 * @return string[]
 */
function ws_step_assist_problems($config, $name)
{
    $problems = array();

    if ((string) $config['assistant'] === '') {
        $problems[] = lang(array('string' => 'The box {var:1} needs the assistant who does the job.', 'vars' => $name));
    }

    if (trim((string) $config['instruction']) === '') {
        $problems[] = lang(array('string' => 'The box {var:1} needs the instruction that says what to do.', 'vars' => $name));
    }

    if ((int) $config['channel_id'] <= 0) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the channel its work card goes to.', 'vars' => $name));
    }

    $memory = $config['memory'];

    if (in_array($memory['kind'], array('selected', 'one'), true) && empty($memory['ids'])) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the memory entries it reads.', 'vars' => $name));
    }

    if (($memory['kind'] === 'tag') && ($memory['tag'] === '')) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the tag of the memory entries it reads.', 'vars' => $name));
    }

    return $problems;
}

/**
 * The values the box gives the boxes after it (flows-assist-box-run in the
 * plan): texts, the walkable list of items, and its numbers. Pure.
 *
 * @return array[] key, type, label
 */
function ws_step_assist_outputs()
{
    $text = function ($key, $label) {
        return array('key' => $key, 'type' => 'text', 'label' => $label);
    };
    $number = function ($key, $label) {
        return array('key' => $key, 'type' => 'number', 'label' => $label);
    };

    return array(
        $text('summary', lang('Summary')),
        $text('report', lang('Report, a line for each record')),
        $text('items', lang('The items as a list')),
        $text('titles', lang('Titles of the changed records')),
        $number('count', lang('Changes applied')),
        $number('proposed', lang('Changes proposed')),
        $number('rejected', lang('Changes rejected')),
        $number('looked', lang('Records looked at')),
        $number('skipped', lang('Records skipped')),
        $number('left', lang('Records left for the next run')),
        $number('tokens', lang('Tokens used')),
        $number('duration', lang('Time taken (seconds)')),
        $text('questions', lang('Questions')),
        $text('answer', lang('The assistant\'s last answer')),
        $text('error', lang('Error')),
        $number('card', lang('Work card message')),
    );
}

/**
 * The values the box gives once its job has ended, from the job's row and
 * its items (each title, action, record_type, record_id, url, state and,
 * for a question, question): the summary, a report line for each item, the
 * items as a list a For each box walks and the applied items' titles, held
 * to WS_FLOW_LOOP_ITEMS_MAX items and WS_FLOW_LOOP_LIST_BYTES, and the
 * counts. Pure.
 *
 * @param array   $job   ws_assist_jobs row
 * @param array[] $items
 * @return array the data of ws_step_result_data()
 */
function ws_step_assist_answers($job, $items)
{
    $list = array();
    $report = array();
    $titles = array();
    $questions = array();
    $max = defined('WS_FLOW_LOOP_ITEMS_MAX') ? WS_FLOW_LOOP_ITEMS_MAX : 50;
    $bytes = defined('WS_FLOW_LOOP_LIST_BYTES') ? WS_FLOW_LOOP_LIST_BYTES : 16384;
    $cut = function ($lines) use ($bytes) {
        return mb_strcut(implode("\n", $lines), 0, $bytes, 'UTF-8');
    };

    foreach (array_slice(array_values((array) $items), 0, $max) as $item) {
        $title = ws_flow_line($item['title'] ?? '', 255);
        $state = (string) ($item['state'] ?? '');
        $list[] = array(
            'title'       => $title,
            'action'      => ws_flow_line($item['action'] ?? '', 40),
            'record_type' => ws_flow_line($item['record_type'] ?? '', 20),
            'record_id'   => max(0, (int) ($item['record_id'] ?? 0)),
            'url'         => ws_flow_line($item['url'] ?? '', 500),
            'state'       => $state,
        );
        $report[] = $title . ' · ' . $state;

        if ($state === 'applied') {
            $titles[] = $title;
        }

        if (($state === 'question') && (trim((string) ($item['question'] ?? '')) !== '')) {
            $questions[] = $title . ': ' . ws_flow_line($item['question'], 500);
        }
    }

    // Items fall off the end until the list fits its bytes.
    while (!empty($list) && (strlen((string) json_encode($list)) > $bytes)) {
        array_pop($list);
    }

    $started = (int) ($job['started_at'] ?? 0);
    $finished = (int) ($job['finished_at'] ?? 0);

    return array(
        'summary' => (string) ($job['summary'] ?? ''),
        'report' => $cut($report),
        'items' => (string) json_encode($list),
        'titles' => $cut($titles),
        'count' => (int) ($job['applied'] ?? 0),
        'proposed' => (int) ($job['proposed'] ?? 0),
        'rejected' => (int) ($job['rejected'] ?? 0),
        'looked' => (int) ($job['looked'] ?? 0),
        'skipped' => (int) ($job['skipped'] ?? 0),
        'left' => (int) ($job['left_over'] ?? 0),
        'tokens' => (int) ($job['tokens_in'] ?? 0) + (int) ($job['tokens_out'] ?? 0),
        'duration' => (($started > 0) && ($finished >= $started)) ? $finished - $started : 0,
        'questions' => $cut($questions),
        'answer' => (string) ($job['answer'] ?? ''),
        'error' => (string) ($job['error'] ?? ''),
        'card' => (int) ($job['message_id'] ?? 0),
    );
}

/**
 * The line under an assistant's name on the form: today's tokens of
 * Pinegrap AI's quota, a model assistant's tokens of the month when it has
 * a limit; '' when there is no counter. Pure but for lang() and the
 * site's number separators.
 *
 * @param string $key   ai or model:<id>
 * @param int    $used
 * @param int    $limit 0 for none
 * @return string
 */
function ws_step_assist_counter($key, $used, $limit)
{
    if ((int) $limit <= 0) {
        return '';
    }

    $number = function ($n) {
        return function_exists('pg_ai_quota_number') ? pg_ai_quota_number($n) : number_format((int) $n);
    };
    $vars = array($number(max(0, (int) $used)), $number((int) $limit));

    return ((string) $key === 'ai')
        ? lang(array('string' => '{var:1} / {var:2} tokens today', 'vars' => $vars))
        : lang(array('string' => '{var:1} / {var:2} tokens this month', 'vars' => $vars));
}

/**
 * The assistants the box may hand its job to for this person: Pinegrap AI
 * while it is set up, and each active model assistant allowed in a channel
 * the person may write in. No other kind yet.
 *
 * @param array $viewer
 * @return array[] key, name, counter
 */
function ws_step_assist_assistants($viewer)
{
    $out = array();

    if (function_exists('ws_ai_ready') && ws_ai_ready()) {
        $quota = function_exists('pg_ai_quota') ? pg_ai_quota() : null;
        $out[] = array('key' => 'ai', 'name' => 'Pinegrap AI',
            'counter' => is_array($quota) ? ws_step_assist_counter('ai', (int) $quota['used'], (int) $quota['limit']) : '');
    }

    if (!function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return $out;
    }

    $rows = (array) db_items("SELECT a.id, a.handle, a.name, ca.channel_id
        FROM ws_channel_agents ca
        INNER JOIN ws_agents a ON a.id = ca.agent_id
        WHERE ca.allowed = 1 AND a.status = 'active' AND a.kind = 'model' AND a.app_id > 0
        ORDER BY a.handle, ca.channel_id");
    $postable = array();
    $seen = array();

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $channel_id = (int) $row['channel_id'];

        if (isset($seen[$id])) {
            continue;
        }

        if (!isset($postable[$channel_id])) {
            $channel = ws_channel($channel_id);
            $postable[$channel_id] = $channel && ws_can_post_channel($viewer, $channel);
        }

        if (!$postable[$channel_id]) {
            continue;
        }

        $seen[$id] = true;
        $limit = function_exists('ws_agent_token_limit') ? ws_agent_token_limit($id) : 0;
        $out[] = array(
            'key'     => 'model:' . $id,
            'name'    => ((string) $row['name'] !== '') ? (string) $row['name'] . ' (@' . $row['handle'] . ')' : '@' . $row['handle'],
            'counter' => ($limit > 0) ? ws_step_assist_counter('model:' . $id, ws_agent_month_tokens($id), $limit) : '',
        );
    }

    return $out;
}

/**
 * Whether a memory entry is live: not expired. Pure.
 *
 * @param array $row ws_channel_memory
 * @param int   $now
 * @return bool
 */
function ws_step_assist_memory_live($row, $now)
{
    $expires = (int) ($row['expires_at'] ?? 0);

    return ($expires === 0) || ($expires > (int) $now);
}

/**
 * The memory entries the form offers this person: the live entries of the
 * general memory while they keep it, and of each channel they may read,
 * pinned first and then the newest, at most WS_ASSIST_MEMORY_OFFERED_MAX.
 *
 * @param array $viewer
 * @return array[] id, title, channel_id, tags
 */
function ws_step_assist_memory_offered($viewer)
{
    if (!function_exists('ws_memory_ready') || !ws_memory_ready()) {
        return array();
    }

    $now = time();
    $general = function_exists('ws_memory_general_can') && ws_memory_general_can($viewer);
    $readable = array();
    $out = array();

    foreach ((array) db_items("SELECT id, channel_id, title, tags FROM ws_channel_memory
        WHERE expires_at = 0 OR expires_at > '" . $now . "'
        ORDER BY pinned DESC, updated_at DESC, id DESC
        LIMIT 2000") as $row) {
        $channel_id = (int) $row['channel_id'];

        if ($channel_id === 0) {
            if (!$general) {
                continue;
            }
        } else {
            if (!isset($readable[$channel_id])) {
                $readable[$channel_id] = ws_can_read_channel($viewer, ws_channel($channel_id));
            }

            if (!$readable[$channel_id]) {
                continue;
            }
        }

        $out[] = array(
            'id'         => (int) $row['id'],
            'title'      => (string) $row['title'],
            'channel_id' => $channel_id,
            'tags'       => function_exists('ws_memory_tags') ? ws_memory_tags((string) $row['tags']) : array(),
        );

        if (count($out) >= WS_ASSIST_MEMORY_OFFERED_MAX) {
            break;
        }
    }

    return $out;
}

/**
 * The first reason a box's choices no longer stand for this person, '' for
 * none: an assistant they may not hand a job to, a report channel they may
 * not write in, a memory entry that is gone, expired or out of their reach.
 * Pure: what the person reaches is given.
 *
 * @param array    $config     ws_step_assist_normalize()
 * @param string[] $assistants the keys the person may choose
 * @param bool     $postable   the person may write in the report channel
 * @param array    $entries    id => ws_channel_memory row or null, for each named entry
 * @param callable $readable   whether the person may read an entry's row
 * @param int      $now
 * @return string
 */
function ws_step_assist_reach_problem($config, $assistants, $postable, $entries, $readable, $now)
{
    if (!in_array((string) $config['assistant'], (array) $assistants, true)) {
        return ((string) $config['assistant'] === 'ai')
            ? lang('Pinegrap AI is not set up on this site.')
            : lang('You may not hand a job to that assistant, or it is not there.');
    }

    if (!$postable) {
        return lang('You cannot post in that channel.');
    }

    foreach ($config['memory']['ids'] as $id) {
        $row = $entries[$id] ?? null;

        if (!is_array($row) || !ws_step_assist_memory_live($row, $now) || !$readable($row)) {
            return lang(array('string' => 'The memory entry #{var:1} the box reads is gone or out of your reach.', 'vars' => (int) $id));
        }
    }

    return '';
}

/**
 * Whether the box can run yet. False until the job engine and the work
 * card are in place; until then a flow holding the box stays a draft.
 *
 * @return bool
 */
function ws_step_assist_runs()
{
    return false;
}

/**
 * The box checked with the rights of the person who publishes or runs it:
 * what it lacks, then whether its assistant, channel and memory still stand
 * for them, then whether the box can run at all.
 *
 * @param array $viewer
 * @param array $config
 * @return array ok, error, paused, action
 */
function ws_step_assist_check($viewer, $config)
{
    $config = ws_step_assist_normalize($config);
    $problems = ws_step_assist_problems($config, lang('Complete with an assistant'));
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'paused' => false, 'action' => null);
    };

    if (!empty($problems)) {
        return $fail($problems[0]);
    }

    $channel = ws_channel($config['channel_id']);
    $entries = array();

    foreach ($config['memory']['ids'] as $id) {
        $entries[$id] = function_exists('ws_memory_row') ? ws_memory_row($id) : null;
    }

    $problem = ws_step_assist_reach_problem($config, array_column(ws_step_assist_assistants($viewer), 'key'),
        $channel && ws_can_post_channel($viewer, $channel), $entries, function ($row) use ($viewer) {
            return ws_memory_can_read($viewer, $row);
        }, time());

    if ($problem !== '') {
        return $fail($problem);
    }

    if (!ws_step_assist_runs()) {
        return $fail(lang('The box Complete with an assistant cannot run yet; keep the flow as a draft.'));
    }

    return array('ok' => true, 'error' => '', 'paused' => false, 'action' => array('type' => 'assist') + $config);
}

/**
 * What the canvas's form is given: false while new boxes are not offered,
 * else the assistants and memory entries this person may choose.
 *
 * @param array $viewer
 * @return array|false assistants, memory
 */
function ws_step_assist_form($viewer)
{
    if (!WS_ASSIST_READY) {
        return false;
    }

    return array(
        'assistants' => ws_step_assist_assistants($viewer),
        'memory'     => ws_step_assist_memory_offered($viewer),
    );
}
