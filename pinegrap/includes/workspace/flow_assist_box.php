<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Complete with an assistant" box of a flow (kind assist).
 * The box hands an assistant (Pinegrap AI or a model assistant the flow's
 * editor may use) a job: an instruction, filled with the run's values, the
 * memory entries it reads whole, and one record or a list of records to look
 * at. The assistant proposes changes that a person decides on the work card
 * in the box's report channel; the box leaves on one of six outcomes and
 * gives the boxes after it a summary, a report, the items it touched and
 * their counts.
 *
 * This file holds the box itself: its limits, its settings as they are kept,
 * what it still lacks, its outcomes and its values, and the check made with
 * somebody's rights as it is published. Every setting is read through
 * ws_step_assist_normalize(). The job that runs it waits on assist:<job id>.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The characters of the instruction, and of the memory texts handed over in all. */
define('WS_ASSIST_INSTRUCTION_MAX', 4000);
define('WS_ASSIST_MEMORY_MAX', 8000);

/** Records one run looks at: at most, and by default. */
define('WS_ASSIST_RECORDS_MAX', 50);
define('WS_ASSIST_RECORDS_DEFAULT', 20);

/** Turns of the assistant: for one job, and for each record of a list. */
define('WS_ASSIST_STEPS_SINGLE', 12);
define('WS_ASSIST_STEPS_RECORD', 6);

/** Changes one job may propose. */
define('WS_ASSIST_CHANGES_DEFAULT', 20);

/** Seconds a job may work in one run; what is left waits for the next. */
define('WS_ASSIST_TIME', 1800);

/** Hours a decision stays open: by default, and at most. */
define('WS_ASSIST_CLOSES_DEFAULT', 24);
define('WS_ASSIST_CLOSES_MAX', 720);

/** Memory entries one box may name, and filters one list may hold. */
define('WS_ASSIST_MEMORY_ENTRIES_MAX', 20);
define('WS_ASSIST_FILTERS_MAX', 10);

/**
 * The kinds of job, one job first (the default).
 *
 * @return string[]
 */
function ws_step_assist_modes()
{
    return array('single', 'list');
}

/**
 * What of the memory goes to the assistant, none first (the default): none,
 * the general memory, the entries chosen, one entry, or the entries of a tag.
 *
 * @return string[]
 */
function ws_step_assist_memory_kinds()
{
    return array('none', 'general', 'selected', 'one', 'tag');
}

/**
 * The outcomes the box leaves on, as the arrows list them. A job takes the
 * first that fits in another order: failed, changed, question, partial,
 * rejected, nothing. Pure.
 *
 * @return string[]
 */
function ws_step_assist_outcomes()
{
    return array('changed', 'nothing', 'question', 'partial', 'rejected', 'failed');
}

/**
 * The values the box gives the boxes after it. Pure but for the labels.
 *
 * @return array[] key, type, label
 */
function ws_step_assist_outputs()
{
    $value = function ($key, $type, $label) {
        return array('key' => $key, 'type' => $type, 'label' => $label);
    };

    return array(
        $value('summary', 'text', lang('Summary in two sentences')),
        $value('report', 'text', lang('Report, a line for each record')),
        $value('items', 'text', lang('Items as a list for For each')),
        $value('titles', 'text', lang('Titles of the applied items, a line each')),
        $value('count', 'number', lang('Changes applied')),
        $value('proposed', 'number', lang('Changes proposed')),
        $value('rejected', 'number', lang('Changes rejected')),
        $value('looked', 'number', lang('Records looked at')),
        $value('skipped', 'number', lang('Records skipped as unchanged')),
        $value('left', 'number', lang('Records left for the next run')),
        $value('tokens', 'number', lang('Tokens spent')),
        $value('duration', 'number', lang('Time taken (seconds)')),
        $value('questions', 'text', lang('Questions, a line each')),
        $value('answer', 'text', lang('The assistant\'s last answer')),
        $value('error', 'text', lang('Why it failed')),
        $value('card', 'number', lang('Work card message')),
    );
}

/**
 * The settings, as the box keeps them. The list settings (source: a key of
 * ws_assist_sources(); filters: {kind, days}; resume, per_run, skip_same)
 * are read by a job over a list. Pure.
 *
 * @param array $config
 * @return array assistant, mode, instruction, memory (kind, ids, tag),
 *               channel_id, source, filters, resume, per_run, skip_same,
 *               closes_in, areas, scope, never, tier3
 */
function ws_step_assist_normalize($config)
{
    $config = is_array($config) ? $config : array();
    $number = function ($value) {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) ? max(0, (int) $value) : 0;
    };
    $within = function ($value, $default, $min, $max) {
        return (is_bool($value) || !is_numeric($value)) ? $default : max($min, min($max, (int) $value));
    };
    $flag = function ($value, $default) {
        return ($value === null) ? $default : (($value === true) || ($value === 1) || ($value === '1'));
    };
    $mode = (string) ($config['mode'] ?? '');

    // A Pinegrap AI or a model assistant, by its request key.
    $assistant = is_string($config['assistant'] ?? null) ? trim($config['assistant']) : '';

    if (($assistant !== 'ai') && !preg_match('/^model:[1-9][0-9]{0,9}$/', $assistant)) {
        $assistant = '';
    }

    $memory = is_array($config['memory'] ?? null) ? $config['memory'] : array();
    $kind = (string) ($memory['kind'] ?? '');
    $kind = in_array($kind, ws_step_assist_memory_kinds(), true) ? $kind : 'none';
    $ids = array();

    foreach ((is_array($memory['ids'] ?? null) ? $memory['ids'] : array()) as $id) {
        $id = $number($id);

        if (($id > 0) && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    // One entry keeps the first; only the kinds that name entries keep any.
    $ids = ($kind === 'one') ? array_slice($ids, 0, 1) : (($kind === 'selected') ? array_slice($ids, 0, WS_ASSIST_MEMORY_ENTRIES_MAX) : array());
    $tag = ($kind === 'tag') ? mb_substr(function_exists('ws_memory_tag') ? ws_memory_tag(ws_flow_line($memory['tag'] ?? '', 64)) : ws_flow_line($memory['tag'] ?? '', 32), 0, 32) : '';

    return array(
        'assistant'   => $assistant,
        'mode'        => in_array($mode, ws_step_assist_modes(), true) ? $mode : 'single',
        'instruction' => ws_flow_lines($config['instruction'] ?? '', WS_ASSIST_INSTRUCTION_MAX),
        'memory'      => array('kind' => $kind, 'ids' => $ids, 'tag' => $tag),
        'channel_id'  => $number($config['channel_id'] ?? 0),
        // A source of the registry by its key, the filters by their kinds
        // (assist_list.php); a value of another shape is dropped.
        'source'      => ws_assist_source_key($config['source'] ?? ''),
        'filters'     => array_slice(ws_assist_filters_normalize($config['filters'] ?? null), 0, WS_ASSIST_FILTERS_MAX),
        'resume'      => $flag($config['resume'] ?? null, true),
        'per_run'     => $within($config['per_run'] ?? '', WS_ASSIST_RECORDS_DEFAULT, 1, WS_ASSIST_RECORDS_MAX),
        'skip_same'   => $flag($config['skip_same'] ?? null, true),
        'closes_in'   => $within($config['closes_in'] ?? '', WS_ASSIST_CLOSES_DEFAULT, 1, WS_ASSIST_CLOSES_MAX),
        // The Permissions tab (assist_areas.php): a level for each area,
        // what an area is narrowed to, the box's "Do not touch" records.
        'areas'       => ws_assist_areas_normalize($config['areas'] ?? null),
        'scope'       => ws_assist_scope_normalize($config['scope'] ?? null),
        'never'       => ws_assist_never_normalize($config['never'] ?? null),
        // "Changes that cannot be undone" (tier 3: a deletion, a price, an
        // order's status): off unless chosen.
        'tier3'       => $flag($config['tier3'] ?? null, false),
    );
}

/**
 * What the box still lacks, in sentences: the assistant, the instruction,
 * the entries or the tag its memory choice names, and the channel it
 * reports to. Pure.
 *
 * @param array  $config ws_step_assist_normalize()
 * @param string $name   the box's name in the sentences
 * @return string[]
 */
function ws_step_assist_problems($config, $name)
{
    $problems = array();

    if ($config['assistant'] === '') {
        $problems[] = lang(array('string' => 'The box {var:1} needs the assistant who does the job.', 'vars' => $name));
    }

    if (trim($config['instruction']) === '') {
        $problems[] = lang(array('string' => 'The box {var:1} needs the instruction that says what to do.', 'vars' => $name));
    }

    $memory = $config['memory'];

    if ((in_array($memory['kind'], array('selected', 'one'), true) && empty($memory['ids'])) || (($memory['kind'] === 'tag') && ($memory['tag'] === ''))) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the memory entries it hands the assistant.', 'vars' => $name));
    }

    if ((int) $config['channel_id'] <= 0) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the channel it reports to.', 'vars' => $name));
    }

    if (($config['mode'] === 'list') && ($config['source'] === '')) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the records it goes through.', 'vars' => $name));
    }

    return $problems;
}

/**
 * The key a box waits on: its job. Pure.
 *
 * @param int $job_id
 * @return string
 */
function ws_step_assist_key($job_id)
{
    return 'assist:' . (int) $job_id;
}

/**
 * The job a wait key names, 0 for another key. Pure.
 *
 * @param string $key
 * @return int
 */
function ws_step_assist_key_job($key)
{
    return preg_match('/^assist:([1-9][0-9]{0,9})$/', (string) $key, $match) ? (int) $match[1] : 0;
}

/**
 * The assistants the box offers a person: Pinegrap AI while it is set up,
 * and each model assistant allowed in a channel the person may write in
 * (ws_step_agent_form_list()). No other kind.
 *
 * @param array $viewer
 * @return array key => key, name, icon, meta (a counter, '' for none)
 */
function ws_step_assist_assistants($viewer)
{
    $out = array();

    if (function_exists('ws_ai_ready') && ws_ai_ready()) {
        $quota = function_exists('pg_ai_quota') ? pg_ai_quota() : null;
        $meta = '';

        if (is_array($quota) && $quota['enabled'] && ((int) $quota['limit'] > 0)) {
            $meta = lang(array('string' => '{var:1} / {var:2} tokens today', 'vars' => array(number_format((int) $quota['used']), number_format((int) $quota['limit']))));
        }

        $out['ai'] = array('key' => 'ai', 'name' => 'Pinegrap AI', 'icon' => 'bi-stars', 'meta' => $meta);
    }

    $allowed = array_column(function_exists('ws_step_agent_form_list') ? ws_step_agent_form_list($viewer) : array(), 'id');

    foreach ((function_exists('ws_agent_assistants') ? ws_agent_assistants() : array()) as $key => $assistant) {
        if ((strpos((string) $key, 'model:') === 0) && in_array((int) ($assistant['agent_id'] ?? 0), $allowed, true)) {
            $out[$key] = array('key' => (string) $key, 'name' => (string) $assistant['name'], 'icon' => 'bi-robot', 'meta' => '');
        }
    }

    return $out;
}

/**
 * The memory entries the box offers a person, those they may read: the
 * general memory first, then the channels', the newest first, expired ones
 * left out.
 *
 * @param array $viewer
 * @param int   $limit
 * @return array[] id, title, tags, general
 */
function ws_step_assist_memory_offered($viewer, $limit = 200)
{
    if (!function_exists('ws_memory_ready') || !ws_memory_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT id, channel_id, title, tags FROM ws_channel_memory
        WHERE expires_at = 0 OR expires_at > '" . time() . "'
        ORDER BY (channel_id = 0) DESC, updated_at DESC, id DESC
        LIMIT " . (int) ($limit * 2));
    $out = array();

    foreach ($rows as $row) {
        if ((count($out) < $limit) && ws_memory_can_read($viewer, $row)) {
            $out[] = array('id' => (int) $row['id'], 'title' => (string) $row['title'], 'tags' => ws_memory_tags((string) $row['tags']), 'general' => ws_memory_is_general($row));
        }
    }

    return $out;
}

/**
 * What the canvas offers for the box: false before the database holds the
 * jobs' tables, else the assistants and the memory entries to choose from.
 *
 * @param array $viewer
 * @return array|false assistants, memory, records_max, sources, filters,
 *                     look_days, permissions
 */
function ws_step_assist_form($viewer)
{
    // Nor to a person the site's "builders" setting leaves out.
    if (!function_exists('ws_assist_ready') || !ws_assist_ready() || !ws_assist_site_builder($viewer)) {
        return false;
    }

    // The records a list may go through and the filters each source takes.
    $list = ws_assist_list_offer(ws_assist_sources($viewer));

    return array(
        'assistants'  => array_values(ws_step_assist_assistants($viewer)),
        'memory'      => ws_step_assist_memory_offered($viewer),
        'records_max' => WS_ASSIST_RECORDS_MAX,
        'sources'     => $list['sources'],
        'filters'     => $list['filters'],
        'look_days'   => WS_ASSIST_LOOK_DAYS_DEFAULT,
        // The Permissions tab: areas, levels, presets, the site's list.
        'permissions' => ws_assist_areas_offer($viewer),
    );
}

/**
 * Checks the box with somebody's rights: as it is published, and again as it
 * runs. The assistant is one the person may use, every memory entry named
 * is there for them to read, they may write in the report channel, and a
 * list's records are a source they read with filters that fit it.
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

    // The site may leave the box to designers (assist_site.php).
    if (!ws_assist_site_builder($viewer)) {
        return $fail(lang('Only designers may add an assistant\'s job on this site.'));
    }

    $assistants = ws_step_assist_assistants($viewer);

    if (!isset($assistants[$config['assistant']])) {
        return $fail(lang('You may not use that assistant here, or it is switched off.'));
    }

    if (($config['memory']['kind'] === 'general') && (!function_exists('ws_memory_general_can') || !ws_memory_general_can($viewer))) {
        return $fail(lang('You may not read the general memory.'));
    }

    foreach ($config['memory']['ids'] as $id) {
        $row = function_exists('ws_memory_row') ? ws_memory_row($id) : null;

        if (!$row || !ws_memory_can_read($viewer, $row)) {
            return $fail(lang(array('string' => 'The memory entry #{var:1} is gone, or you may not read it.', 'vars' => (int) $id)));
        }
    }

    $channel = ws_channel($config['channel_id']);

    if (!$channel || !empty($channel['archived_at']) || !ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('The channel it reports to is gone, or you cannot post in it.'));
    }

    // A list's records: a source the person reads, filters that fit it.
    $sources = ($config['mode'] === 'list') ? ws_assist_sources($viewer) : array();
    $records = ws_assist_list_refusal($config, $sources);

    if ($records !== '') {
        return $fail($records);
    }

    // Nor an area the Permissions tab turns off.
    if (($config['mode'] === 'list') && (ws_assist_area_level($config['areas'], (string) $sources[$config['source']]['type'], 'read') === 'off')) {
        return $fail(lang('The records it goes through are in an area turned off on the Permissions tab.'));
    }

    $model = (strpos($config['assistant'], 'model:') === 0) && function_exists('ws_model_agent_row') ? ws_model_agent_row(ws_model_agent_id_of($config['assistant'])) : null;

    // And a kind the job's gate lets it read: the assistant's application
    // must hold the read scope of the source's records.
    if ($config['mode'] === 'list') {
        $source = $sources[$config['source']];
        $unread = ws_step_assist_source_refusal((string) $assistants[$config['assistant']]['name'], (string) $source['label'], (string) $source['type'], ws_step_assist_readable($viewer, $model));

        if ($unread !== '') {
            return $fail($unread);
        }
    }

    // The assistant is asked in the report channel, so it must be allowed
    // there: Pinegrap AI by the channel's rule, a model assistant by its row.
    $allowed = $model ? ws_model_channel_allowed($model, $channel) : (($config['assistant'] === 'ai') && ws_ai_channel_allowed($channel));
    $refusal = ws_step_assist_channel_refusal((string) $assistants[$config['assistant']]['name'], (string) $channel['name'], $allowed);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    return array('ok' => true, 'error' => '', 'paused' => false, 'action' => array(
        'type'           => 'assist',
        'assistant_name' => (string) $assistants[$config['assistant']]['name'],
        'channel_name'   => (string) $channel['name'],
    ) + $config);
}

/**
 * The kinds of record an assistant reads in a job: those of the person's
 * that its application holds the read scope of (ws_ai_readable_types(),
 * the gate's own list), for a model assistant through its application.
 *
 * @param array      $viewer
 * @param array|null $model the model assistant's row, null for Pinegrap AI
 * @return array type => label
 */
function ws_step_assist_readable($viewer, $model)
{
    $before = function_exists('ws_model_running') ? ws_model_running() : null;

    if ($model) {
        ws_model_running($model);
    }

    $readable = ws_ai_readable_types($viewer);

    if ($model) {
        ws_model_running(is_array($before) ? $before : null);
    }

    return $readable;
}

/**
 * Why a list's source is one the job could read nothing of: the gate is
 * off for its kind of record; '' when it reads it. Pure but for lang().
 *
 * @param string $assistant the assistant's name
 * @param string $label     the source's
 * @param string $type      its kind of record
 * @param array  $readable  ws_step_assist_readable()
 * @return string
 */
function ws_step_assist_source_refusal($assistant, $label, $type, $readable)
{
    if (isset($readable[(string) $type])) {
        return '';
    }

    return lang(array('string' => '{var:1} may not read {var:2}: its application has no permission for these records.', 'vars' => array((string) $assistant, (string) $label)));
}

/**
 * Why the box cannot report where it should: the assistant chosen is not
 * allowed in the report channel; '' when it is. Pure but for lang().
 *
 * @param string $assistant the assistant's name
 * @param string $channel   the report channel's name
 * @param bool   $allowed
 * @return string
 */
function ws_step_assist_channel_refusal($assistant, $channel, $allowed)
{
    return $allowed ? '' : lang(array('string' => '{var:1} may not be asked in #{var:2}.', 'vars' => array((string) $assistant, (string) $channel)));
}

/**
 * What the box does, in words, for a try. Nothing is asked in a try.
 *
 * @param array $action ws_step_assist_check()
 * @return string
 */
function ws_step_assist_text($action)
{
    return lang(array('string' => 'Hands the job to {var:1} and reports in #{var:2}; changes wait for a person\'s decision.', 'vars' => array((string) ($action['assistant_name'] ?? ''), (string) ($action['channel_name'] ?? ''))));
}
