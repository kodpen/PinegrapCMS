<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the jobs of the "Complete with an assistant" flow box (kind
 * assist, flow_assist_box.php). A run that reaches the box writes a job
 * (ws_assist_jobs) with the box's settings as filled for that run, and one
 * request to the assistant (ws_ai_requests.assist_job_id) asked by the run's
 * actor in the box's report channel. The request runs in the assistants'
 * own loop (ws_ai_step() in ai.php, the same for a model assistant), which
 * calls in here for the job's brief, its tools and its ends.
 *
 * Every read and change of a job passes one gate, ws_assist_gate(): off,
 * read, propose or apply, from the box's areas (assist_areas.php) capped by
 * the actor's rights, the "Do not touch" lists and the site's settings.
 * A change is proposed as any assistant's is (ws_ai_changes, marked with its
 * job) and decided by a person on its card; each decision tells the job
 * (ws_assist_job_changed()), and once none waits the box leaves on the
 * job's outcome with its values. The box's hourly look (ws_assist_recheck())
 * moves a job nothing else moved, gives up on a request that stopped, and
 * closes the decisions left open past the job's deadline.
 *
 * Each record the job reads, asks about or changes is an item
 * (ws_assist_items); the job's log keeps values, never sentences
 * ({t, kind, values, tokens, item}).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ws_assist_config_change() for whoever loads this file alone.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_advisor.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/** Lines, and bytes, one job's log keeps. */
define('WS_ASSIST_LOG_LINES', 500);
define('WS_ASSIST_LOG_BYTES', 65536);

/** Choices a question offers, and the characters of each. */
define('WS_ASSIST_CHOICES_MAX', 4);
define('WS_ASSIST_CHOICE_CHARS', 80);

/** Characters of the rule a proposal names (propose_change's rule). */
define('WS_ASSIST_RULE_MAX', 160);

/** The characters of the assistant's answer a job keeps. */
define('WS_ASSIST_ANSWER_MAX', 8000);

/**
 * Whether the tables and columns of the jobs are there.
 *
 * @return bool
 */
function ws_assist_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_assist_jobs', 'log') && pg_schema_has('ws_assist_items', 'question')
            && pg_schema_has('ws_ai_requests', 'assist_job_id') && pg_schema_has('ws_ai_changes', 'assist_job_id');
    }

    return $ready;
}

/**
 * The box's settings a job was written with, read through the box's
 * normalize function, once a request for each job. A job of the Site keeper
 * has its permission's in their place, read anew each time.
 *
 * @param array $job ws_assist_jobs row
 * @return array ws_step_assist_normalize()
 */
function ws_assist_job_settings($job)
{
    static $read = array();

    $key = (int) ($job['id'] ?? 0) . ':' . md5((string) ($job['config'] ?? ''));

    if (!isset($read[$key])) {
        $read[$key] = ws_step_assist_normalize(json_decode((string) ($job['config'] ?? ''), true));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return ws_keeper_job_is($job) ? ws_keeper_job_settings($read[$key], ws_keeper_job_duty($job)) : $read[$key];
}

/**
 * The kind of record a kind is read as: the one its change names (a stock
 * change its product), a kind of record itself where its change names none
 * (a booking), '' for one with no record to read (a new note). Pure.
 *
 * @param string $type
 * @param array  $types ws_change_types()
 * @param array  $kinds ws_record_kinds()
 * @return string
 */
function ws_assist_gate_tag($type, $types, $kinds)
{
    $tag = isset($types[$type]) ? (string) $types[$type]['tag'] : (string) $type;

    return (($tag === '') && isset($kinds[$type])) ? (string) $type : $tag;
}

/**
 * The one gate of a job: what it may do with a record, decided by the
 * lines of ws_assist_gate_answer() from the actor's rights as they are now,
 * the "Do not touch" lists of the site and the box, the box's areas and
 * their narrowing, and the site's highest level.
 *
 * A change's tier (agent_tiers.php) from its kind, action and the names
 * of the fields it writes holds a tier 3 change to the box's and the
 * site's "Changes that cannot be undone".
 *
 * @param array    $job         ws_assist_jobs row
 * @param string   $record_type
 * @param string   $action      read for a read, make for the making tools
 *                              (assist_making.php), design for the page tools
 *                              (assist_design.php), else the change's action
 * @param int      $record_id   0 for a kind as a whole or a new record
 * @param string[] $fields      the names of the fields a change writes
 * @param string|null $area     for a reading that is no kind of record
 *                              ($record_type is ''): the area that holds
 *                              it, '' for none (assist_reading.php)
 * @param bool     $made        a change of the record an earlier step of the
 *                              same chain makes: it has no id yet
 * @return string off | read | propose | apply
 */
function ws_assist_gate($job, $record_type, $action, $record_id, $fields = array(), $area = null, $made = false)
{
    $actor = ws_ai_viewer((int) ($job['actor_id'] ?? 0));
    $type = strtolower(trim((string) $record_type));
    $action = (string) $action;
    $id = (int) $record_id;

    $types = ws_change_types();
    $tag = ws_assist_gate_tag($type, $types, ws_record_kinds());

    // The kinds the assistant's application reads: Claude's own for its
    // job (assist_claude.php), an agent's (assist_agents.php).
    $readable = $actor ? ((((string) ($job['assistant'] ?? '') === 'claude') && function_exists('ws_assist_claude_readable')) ? ws_assist_claude_readable($actor) : ws_ai_readable_types($actor)) : array();
    $readable = ($actor && function_exists('ws_assist_agents_kind') && (ws_assist_agents_kind((string) ($job['assistant'] ?? '')) !== '')) ? ws_assist_agents_readable((string) $job['assistant'], $actor) : $readable;

    if (!$actor || (($tag !== '') && !isset($readable[$tag]))) {
        return 'off';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    // A duty's rhythm is an administrator's press under every permission.
    if ($type === 'keeper_rhythm') {
        return ws_keeper_rhythm_level($job, $action, $id);
    }

    $config = ws_assist_job_settings($job);
    $site = ws_assist_site_settings();
    $change = ($action !== 'read');
    // Making a file is no change of a record: its area alone holds it, and
    // the folder's upload right is asked as the file is saved.
    $makes = ($action === 'make') && ($type === '') && in_array($area, array('makes', 'page_design'), true);
    // A page's design is a proposal of its own (assist_design.php).
    $designs = ($action === 'design') && ($type === 'page') && ($area === 'page_design');
    // A scheduled action is drafted for a person who opens it (assist_work.php).
    $drafts = ($action === 'schedule') && ($type === '') && ($area === 'workspace');

    // An outside assistant is sent only what the site's "Content sent to
    // outside assistants" allows; what it may not read it may not change.
    if (!ws_assist_site_outside_allows($site, (string) ($job['assistant'] ?? ''), ($area === null) ? ws_assist_area_of($type, 'read') : (string) $area)) {
        return 'off';
    }

    // Another person's application runs the job's tools (assist_tools_api.php).
    if (!empty(ws_ai_tool_caller()['apart'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_tools_api.php');

        if (ws_assist_tools_api_shut($type, $area)) {
            return 'off';
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');
    $keeper = ws_keeper_job_is($job);
    $duty = $keeper ? ws_keeper_job_duty($job) : null;

    if ($designs) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    } elseif ($keeper && ($type === 'page_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
    }

    $facts = array(
        'may_read'     => ($id <= 0) || ($tag === '') || (ws_assist_record_ref($actor, $tag, $id) !== null),
        'may_change'   => $makes || ($drafts && ws_can_schedule($actor)) || ($designs && ws_design_ai() && pg_design_ai_user_may(ws_keeper_designer($job, $actor)) && (($id <= 0) || ws_change_allowed($actor, 'page', $id))) || (!$designs && $change && (($id > 0) || $made || ($action === 'create')) && (($keeper && ($type === 'page_text')) ? ws_keeper_words_open($duty, $id) : ws_change_allowed($actor, $type, $id))),
        'never'        => ws_assist_never_has(array_merge((array) $site['never'], $config['never']), $type, $id),
        'kind_level'   => empty($area) ? ws_assist_area_level($config['areas'], $type, 'read') : (string) ($config['areas'][$area] ?? 'read'),
        'action_level' => ($makes || $drafts) ? (string) ($config['areas'][$area] ?? 'off') : ($designs ? (string) $config['areas']['page_design'] : ($change ? ws_assist_area_level($config['areas'], $type, $action) : 'read')),
        'inside'       => !$change || $makes || ws_assist_scope_reaches($config['scope'], $type, $action, $id, array_map('strval', (array) $fields), $designs ? 'page_design' : ''),
        'ceiling'      => (string) $site['ceiling'],
        'action'       => $change ? $action : 'read',
        'tier'         => $change ? ws_assist_change_tier($type, $action, array_map('strval', (array) $fields), $types) : WS_TIER_READ,
        'tier3_box'    => !empty($config['tier3']),
        'tier3_site'   => !empty($site['tier3']) || ($keeper && $change && ws_keeper_publishes_own($job, $duty, $type, $action, $id, array_map('strval', (array) $fields))),
        'hours_open'   => !$change || ws_step_assist_hours_open($config['hours'], time()),
        // Line seven: publishing and "May publish", which reaches the drafts
        // the job made itself (assist_page_new.php).
        'publishes'    => $change && function_exists('ws_assist_pn_publishes') && ws_assist_pn_publishes($type),
        'may_publish'  => !empty($config['publish']) && $change && ($type === 'page_publish') && ws_assist_pn_own_draft($job, $id),
        // A new product put on sale waits for a person (assist_record_new.php),
        // and so does a submission's status (change_form_complete.php).
        'person'       => $change && !$makes && ((function_exists('ws_assist_rn_on_sale') && ws_assist_rn_on_sale($type, $action, array_map('strval', (array) $fields)))
            || ws_change_form_waits($type, $action, array_map('strval', (array) $fields))),
    );

    // So does every field asked every time (agent_tiers.php), unless the
    // person the job runs for, or the site, allowed it for good. as_allowed
    // is no column: standing_leave.php asks what is left to stand in the way.
    $facts['person'] = $facts['person'] || ($change && !$makes && ws_change_asks_always($type, $action, (array) $fields, $types)
        && empty($job['as_allowed']) && !ws_assist_gate_standing($job, $type, $action, $id, (array) $fields));

    // The Site keeper's job: no more than its permission names. What is asked
    // of a person every time is done at once where it is named there.
    $publishes = $duty && $change && ws_keeper_after_web_publishes($duty, $job, $type, $action, $id, (array) $fields);

    // Its own new article or page, by the right that names the place: the
    // person's own yes, which the site's switch does not hold.
    if ($publishes) {
        $duty['tier3'][] = 'form.update.complete';
        $facts = array('inside' => true, 'may_publish' => true, 'tier3_box' => true, 'tier3_site' => true) + $facts;
    }

    // A page's draft of this duty, of an earlier run too while nobody touched
    // it, counts by where it will stand.
    if ($duty && ($type === 'page_publish') && !empty($config['publish']) && (!$facts['inside'] || !$facts['may_publish'])
        && ($facts['may_publish'] || ws_keeper_after_web_draft($job, $id))) {
        $facts = array('inside' => ws_keeper_after_web_inside($duty, $id), 'may_publish' => true) + $facts;
    }

    $allowed = $keeper ? ws_keeper_gate_allows($duty, $type, $action, array_map('strval', (array) $fields), $area, $types) : '';

    // Publishing a page that the permission does not name is no proposal either.
    if ($keeper && $facts['publishes'] && empty($config['publish']) && !$publishes) {
        $allowed = ws_assist_level_min($allowed, 'read');
    }

    // Undone by people in two runs of the duty (site_keeper_lesson.php).
    // as_unpaused is no column: ws_keeper_apply_why() asks whether the pause
    // alone stands in the way.
    if ($duty && $change && empty($job['as_unpaused'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
        $allowed = ws_keeper_paused($duty['key'], $type, $action) ? ws_assist_level_min($allowed, 'read') : $allowed;
    }

    $facts['person'] = $facts['person'] && !in_array($allowed, array('propose', 'apply'), true);
    // Nor what it leaves alone whatever is named (site_keeper_guards.php).
    $facts['never'] = $facts['never'] || ($keeper && $change && (ws_keeper_leaves_alone(ws_keeper_job_duty($job), $type, $action, $id, array_map('strval', (array) $fields), $area) !== ''));

    // A job that knows words from outside publishes nothing by itself, the
    // Site keeper's included.
    if ($facts['publishes'] && $facts['may_publish'] && !$facts['person'] && !$publishes) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
        $facts['person'] = ws_outside_words_read($job);
    }

    if ($keeper) {
        return ws_keeper_gate_level($allowed, ws_assist_gate_answer($facts), ws_keeper_acts_alone(ws_site_keeper()));
    }

    // A rehearsal of a duty: what its plan holds, and what the person who
    // started it may do.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
    $rehearsed = ws_keeper_rehearsed($job);

    if ($rehearsed) {
        return ws_assist_level_min(ws_keeper_gate_allows($rehearsed, $type, $action, array_map('strval', (array) $fields), $area, $types), ws_assist_gate_answer($facts));
    }

    // An app agent's job: no more than the lower of its tier and this.
    return function_exists('ws_assist_agents_cap') ? ws_assist_agents_cap($job, ws_assist_gate_answer($facts), (int) $facts['tier']) : ws_assist_gate_answer($facts);
}

/**
 * What the log's line of a refused change names: the fields that "Changes
 * that cannot be undone" holds while it is off in the box, by the test that
 * the gate lets them through with it on. Empty where another line refused.
 *
 * @param array    $job
 * @param string   $type
 * @param string   $action
 * @param int      $record_id
 * @param string[] $fields
 * @param bool     $made      ws_assist_gate()
 * @return array fields (names) and held (tier3), or none
 */
function ws_assist_held($job, $type, $action, $record_id, $fields, $made = false)
{
    if (!empty(ws_assist_job_settings($job)['tier3'])) {
        return array();
    }

    $on = array('config' => (string) json_encode(array('tier3' => true) + (array) json_decode((string) ($job['config'] ?? ''), true))) + $job;
    $held = array_values(array_filter(array_map('strval', (array) $fields), function ($field) use ($on, $type, $action, $record_id, $made) {
        return (ws_assist_change_tier($type, $action, array($field)) >= WS_TIER_IRREVERSIBLE)
            && in_array(ws_assist_gate($on, $type, $action, $record_id, array($field), null, $made), array('propose', 'apply'), true);
    }));

    return $held ? array('fields' => $held, 'held' => 'tier3') : array();
}

/**
 * Whether a change a job is about to make is allowed for good
 * (standing_leave.php).
 *
 * @param array    $job
 * @param string   $type
 * @param string   $action
 * @param int      $record_id
 * @param string[] $fields
 * @return bool
 */
function ws_assist_gate_standing($job, $type, $action, $record_id, $fields)
{
    if (!isset(ws_change_standing_kinds()[(string) $type])) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

    return ws_standing_of_job($job, $type, $action, $record_id, array_map('strval', $fields)) !== null;
}

/**
 * The tools of a job as the box allows them: the kinds the actor reads less
 * those of an area that is off, the changes its areas propose and the other
 * reading tools of its areas.
 *
 * @param array    $row   the request (assist_job_id)
 * @param string[] $types the kinds the actor may read
 * @return array[]
 */
function ws_assist_job_tools($row, $types)
{
    $job = ws_assist_job((int) ($row['assist_job_id'] ?? 0));

    if (!$job) {
        return ws_assist_tools(array(), array());
    }

    $config = ws_assist_job_settings($job);
    $site = ws_assist_site_settings();
    $areas = ws_assist_site_outside_areas($config['areas'], $site, (string) $job['assistant']);
    $readable = ws_assist_site_outside_readable(ws_assist_readable_in(array_fill_keys(array_values((array) $types), true), $areas), $site, (string) $job['assistant']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : ws_keeper_rehearsed($job);
    $keeper = ws_keeper_job_is($job) || $duty;
    $readable = $keeper ? ws_keeper_readable($readable, $duty) : $readable;
    $tools = ws_assist_tools(array_keys($readable), ws_assist_proposable($areas, (string) $site['ceiling'], !empty($config['tier3'])));
    $tools = $keeper ? ws_keeper_tools_given($tools) : $tools;

    // The second pair of eyes reads only (assist_second.php).
    if (ws_assist_second_is($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try.php');

        if (ws_keeper_try_is($row)) {
            return ws_keeper_try_tools($tools);
        }

        return ws_keeper_job_is($job) ? ws_keeper_second_tools(ws_assist_second_tools($tools)) : ws_assist_second_tools($tools);
    }

    // What an assistant window reads besides records (assist_reading.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor) {
        return $tools;
    }

    // The pictures and designs its box lets it make (assist_making.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');

    // The page tools, and live pages (assist_design.php, assist_live.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_live.php');

    // Tasks, scheduled actions and a post's draft (assist_work.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');

    $more = array_merge(ws_assist_reading_tools($row, $job, $actor), ws_assist_making_tools($job), ws_assist_design_tools($row, $job, $actor), ws_assist_live_tools($job, $actor),
        ws_assist_work_tools($row, $job, $actor), ws_assist_bulk_tools($job));

    if (!$keeper) {
        return array_merge($tools, $more);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_hand_over.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
    $wake = ws_site_keeper_wakes_ready() ? array(ws_site_keeper_wake_tool(ws_site_keeper_wake_limits(pg_config_text(WS_SITE_KEEPER_WAKES_ROW)))) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');

    // A rehearsal leaves no note for the next run and sets no wake. A keeper
    // that does nothing by itself makes no task either.
    $own = ws_keeper_job_is($job) ? array_merge(array(ws_keeper_note_tool()), ws_keeper_acts_alone(ws_site_keeper()) ? array(ws_keeper_hand_over_tool()) : array(), ws_mend_cause_tools(ws_mend_job_duty($job)), $wake, array(ws_keeper_rhythm_tool())) : array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');

    return ws_keeper_after_web_tools(array_merge(ws_keeper_found_tools(ws_keeper_tell_tools($tools, ws_keeper_job_duty($job))), ws_keeper_tools_given($more), $own), ws_keeper_job_duty($job));
}

/**
 * The kinds a job's shared search reads: the actor's, less those of an
 * area the box turns off and those an outside assistant may not be sent.
 *
 * @param array $row      the request (assist_job_id)
 * @param array $readable type => label
 * @return array type => label
 */
function ws_assist_job_readable($row, $readable)
{
    $job = ws_assist_job((int) ($row['assist_job_id'] ?? 0));

    if (!$job) {
        return array();
    }

    $readable = ws_assist_site_outside_readable(ws_assist_readable_in($readable, ws_assist_job_settings($job)['areas']), ws_assist_site_settings(), (string) $job['assistant']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : ws_keeper_rehearsed($job);

    return (ws_keeper_job_is($job) || $duty) ? ws_keeper_readable($readable, $duty) : $readable;
}

/**
 * A record as the actor reaches it (its name and address), null for none.
 *
 * @param array  $actor
 * @param string $type
 * @param int    $id
 * @return array|null label, url
 */
function ws_assist_record_ref($actor, $type, $id)
{
    $refs = ws_refs_resolve($actor, array(array('sigil' => '#', 'type' => (string) $type, 'id' => (int) $id)));
    $ref = $refs[$type . ':' . (int) $id] ?? null;

    return (is_array($ref) && !empty($ref['known'])) ? $ref : null;
}

/**
 * The memory entries handed over whole: each headed by its title, in the
 * order given, whole entries only while they fit $max characters; the
 * first that does not fit is left out with every one after it. Pure.
 *
 * @param array[] $entries id, title, text
 * @param int     $max
 * @return array text, ids (taken), cut (bool)
 */
function ws_assist_memory_text($entries, $max)
{
    $parts = array();
    $ids = array();
    $used = 0;

    foreach (array_values((array) $entries) as $entry) {
        $part = '## ' . trim((string) $entry['title']) . "\n" . trim((string) $entry['text']);
        $length = mb_strlen($part) + (empty($parts) ? 0 : 2);

        if ($used + $length > (int) $max) {
            return array('text' => implode("\n\n", $parts), 'ids' => $ids, 'cut' => true);
        }

        $parts[] = $part;
        $ids[] = (int) $entry['id'];
        $used += $length;
    }

    return array('text' => implode("\n\n", $parts), 'ids' => $ids, 'cut' => false);
}

/**
 * The memory entries a job's memory choice names that the actor may read,
 * live ones only: the general memory, pinned first and then the newest, or
 * the entries chosen, in their order; those of a tag are named by
 * ws_assist_memory_tagged(). Never a person's own entry, the actor's
 * neither: what the job writes others read.
 *
 * @param array $actor
 * @param array $memory  ws_step_assist_normalize() memory; with a tag ids too
 * @return array[] id, channel_id, title, text
 */
function ws_assist_memory_entries($actor, $memory)
{
    $kind = (string) ($memory['kind'] ?? 'none');

    if (($kind === 'none') || !function_exists('ws_memory_ready') || !ws_memory_ready()) {
        return array();
    }

    $live = "(expires_at = 0 OR expires_at > '" . time() . "')";

    if ($kind === 'general') {
        $rows = (array) db_items("SELECT * FROM ws_channel_memory WHERE channel_id = 0 AND " . ws_memory_shared_sql() . " AND " . $live . " ORDER BY pinned DESC, updated_at DESC, id DESC LIMIT 200");
    } else {
        $ids = array_map('intval', (array) ($memory['ids'] ?? array()));
        $held = $ids ? array_column((array) db_items("SELECT * FROM ws_channel_memory WHERE id IN (" . implode(', ', $ids) . ") AND " . $live), null, 'id') : array();
        $rows = array_values(array_intersect_key(array_replace(array_flip($ids), $held), $held));
    }

    $out = array();

    foreach ($rows as $row) {
        if ((ws_memory_kind($row) !== 'person') && ws_memory_can_read($actor, $row)) {
            $out[] = array('id' => (int) $row['id'], 'channel_id' => (int) $row['channel_id'], 'title' => (string) $row['title'], 'text' => (string) $row['text']);
        }
    }

    return $out;
}

/**
 * The prompt's line of the kinds a job looks up. Pure.
 *
 * @param array $readable type => label
 * @return string
 */
function ws_assist_reads_line($readable)
{
    return empty($readable) ? '- No kind of record can be looked up in this job: read with the tools you were given.'
        : '- Records of these kinds can be looked up with search_records and read with read_record: ' . implode(', ', array_keys($readable)) . '. Read a record before you propose a change to it; never guess an id.';
}

/**
 * The job's system prompt: who the assistant is, the job's rules and its
 * tools, then the rules every prompt ends with. Nothing in it changes from
 * one turn of a job to the next (no moment, no count of changes left: the
 * first message says them, ws_assist_cap_line()), so every turn of a list
 * starts with the same bytes and the provider reads them from its cache.
 *
 * @param array $asker    the run's actor
 * @param array $readable the kinds the job may read (ws_assist_job_readable())
 * @param bool  $list     a turn of a list: one record, given in the brief
 * @return string
 */
function ws_assist_system_prompt($asker, $readable, $list = false)
{
    $lines = array_merge(ws_ai_briefing_head($asker, 'ai', '', false), array(
        '',
        'The job:',
        '- You are doing a job of an automated flow of this site, in its name. Nobody reads along while you work: the instruction in the first message says what to do with the site\'s records.',
        ws_assist_reads_line($readable),
        '- Calls for the same record make one change; the end of the first message says how many may still be proposed.',
        '- You only propose; the job\'s permissions decide what becomes of each change, and the site writes it beside your answer. Never write that something was changed, nor that it waits or needs a person\'s approval: say what you propose and why.',
        '- When a record needs a person\'s choice before it can be changed, call ask_question about it with up to ' . WS_ASSIST_CHOICES_MAX . ' short choices, and propose nothing for that record.',
        '- A tool may answer that something is outside the job\'s permission: leave that record and go on with the others.',
        '- Finish with one call of answer: two sentences on what you looked at and what you propose or asked. Call fail only when the job cannot be done at all.',
    ));

    // A list hands each record over in a conversation of its own.
    if ($list) {
        $lines[] = '- This conversation is about one record of a list, given in the first message with its fields: propose changes and ask questions about that record only. The other records of the list are handed over in their own turns.';
    } else {
        // One job is handed no record: only what its instruction names. A
        // run started by hand is about a customer at most, never a page.
        $lines[] = '- This is one job: no record comes with it but those the instruction names. When it speaks of one record ("the post", "the comment") without naming which, call fail and say that the box needs "Over a list" with its records, or the record named in its instruction; never propose to start the flow by hand about a page.';
    }

    $lines[] = '';
    $lines[] = 'Rules:';

    foreach (pg_ai_prompt_rules('assistant') as $line) {
        $lines[] = $line;
    }

    if (pg_user_id_is_keeper($asker['id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run.php');
        $lines = ws_keeper_prompt_lines($lines);
    }

    return implode("\n", $lines);
}

/**
 * The job's first message: the instruction as filled, then everything else
 * as data: the memory entries, today's date and the site's language. Pure
 * but for the data blocks.
 *
 * @param string $name        the actor's name
 * @param string $instruction filled with the run's values
 * @param array  $memory      ws_assist_memory_given()
 * @param string $today       Y-m-d
 * @param string $language    the site's language name (ws_ai_site_language_name())
 * @param string $answer      the language the team reads (ws_ai_language_name()), '' for the site's
 * @return string
 */
function ws_assist_brief($name, $instruction, $memory, $today, $language, $answer = '')
{
    $parts = array('The instruction of ' . $name . ' for this job:', trim((string) $instruction), '');

    if ((string) $memory['text'] !== '') {
        $parts[] = !empty($memory['rule']) ? (string) $memory['rule'] : 'Memory entries chosen for this job, as background to the instruction:';
        $parts[] = pg_ai_data_block('memory', (string) $memory['text']);

        if (!empty($memory['cut'])) {
            $parts[] = 'Some entries did not fit and were left out.';
        }

        if (!empty($memory['unlooked'])) {
            $parts[] = 'Not every entry of the tag was looked at.';
        }

        $parts[] = '';
    }

    // What visitors read stands in the site's language, the job's own answer
    // in the panel's: the people who run the site read it there.
    $parts[] = 'Today is ' . $today . '. The site is written in ' . $language . '; ' . ((($answer === '') || ($answer === $language))
        ? 'answer and propose texts in it unless the instruction asks for another language.'
        : 'write every text for its visitors in ' . $language . ', and your own answer and the reasons of your proposals, which the team reads, in ' . $answer . ', unless the instruction asks for another language.');

    return implode("\n", $parts);
}

/**
 * The line that ends a job's first message: how many changes the turn may
 * still propose. It changes from one turn of a list to the next, so it
 * stands after what the turns share. Pure.
 *
 * @param int $changes_max
 * @return string
 */
function ws_assist_cap_line($changes_max)
{
    return 'At most ' . max(0, (int) $changes_max) . ' changes may still be proposed.';
}

/**
 * The tools of a job, in the chat API's function format: reading, proposing
 * the changes its areas allow (none, no proposing tool), asking about a
 * record, answering and failing. Nothing else: no channel, task, flow, page
 * design or MCP tool. Pure.
 *
 * @param string[]   $types   the kinds the job may read
 * @param array|null $changes type => actions it may propose
 *                            (ws_assist_proposable()); null for a box
 *                            saved before its areas
 * @return array[]
 */
function ws_assist_tools($types, $changes = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');
    $tool = function ($name, $description, $properties, $required) {
        return array('type' => 'function', 'function' => array(
            'name'        => $name,
            'description' => $description,
            'parameters'  => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required),
        ));
    };

    $types = array_values((array) $types);
    $changes = is_array($changes) ? $changes : ws_assist_proposable(ws_assist_areas_normalize(null), 'apply');
    $actions = array();

    // Translations are written with their own tool, never propose_change.
    $translates = array();

    foreach (array_keys($changes) as $kind) {
        $record = function_exists('ws_assist_tr_kinds') ? (ws_assist_tr_kinds()[$kind] ?? '') : '';

        // Offered only where the site translates into a language.
        if ($record !== '') {
            if (isset(ws_change_types()[$kind])) {
                $translates[] = $record;
            }

            unset($changes[$kind]);
        }
    }

    // A page's words are proposed with their own tool too (assist_page_text.php).
    $words = isset($changes['page_text']);
    unset($changes['page_text']);

    foreach ($changes as $kind_actions) {
        $actions = array_values(array_unique(array_merge($actions, (array) $kind_actions)));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
    $holds_money = (bool) array_filter(array_keys($changes), 'ws_change_currency_kind');
    $currency = $holds_money ? ws_change_currency_params() : array();
    // A talk reads this beside each field (ws_ai_changes_guide()).
    $money = $holds_money ? ' An amount is a whole number of hundredths in every currency, with no point or comma, as its _minor is read: 31.00 is sent as 3100.' : '';

    $tools = array(
        $tool('answer', 'End the job with its summary, once, after the proposals and questions.', array(
            'text' => array('type' => 'string', 'description' => 'Two sentences in the site\'s language.'),
        ), array('text')),
        $tool('fail', 'Give the job up, saying why.', array(
            'reason' => array('type' => 'string'),
        ), array('reason')),
        // An enum with nothing in it is no valid schema: a job that reads no
        // kind of record gets none of the tools that name one.
        !$types ? null : $tool('search_records', 'Find records by a word, a name or a number. Answers tags with names.', array(
            'type'  => array('type' => 'string', 'enum' => array_merge(array('all'), $types)),
            'query' => array('type' => 'string'),
        ), array('type', 'query')),
        !$types ? null : $tool('read_record', 'Read one record: its state and its fields as they are now.', array(
            'type' => array('type' => 'string', 'enum' => $types),
            'id'   => array('type' => 'integer'),
        ), array('type', 'id')),
        empty($changes) ? null : $tool('propose_change', 'Propose what a record is to hold (' . implode(', ', array_keys($changes)) . '). One call a record: give everything you set together in fields.', array(
            'chain'  => array('type' => 'string', 'description' => 'In place of field and value, 2 to 8 changes of one record and what hangs on it that belong together, in order: a JSON list of {type, action, id, fields, reason}.'),
            'type'   => array('type' => 'string', 'enum' => array_keys($changes)),
            'action' => array('type' => 'string', 'enum' => $actions),
            'id'     => array('type' => 'integer', 'description' => 'The record id, as read.'),
            'field'  => array('type' => 'string', 'description' => 'In place of fields, when you set a single field.'),
            'value'  => array('type' => 'string', 'description' => 'With field: its new value as text; a form\'s answers, field answers, as a JSON object of field name => answer.' . $money),
            'fields' => array('type' => 'string', 'description' => 'Everything the call sets on the record: a JSON object of field => value, each value as value takes it.'),
            'reason' => array('type' => 'string', 'description' => ws_ai_reason_told()),
            'rule'   => array('type' => 'string', 'description' => 'Title of the memory entry whose rule this follows.'),
        ) + $currency, array('type', 'action', 'id')),
        empty($translates) ? null : $tool('write_translation', 'Write the translations of a record\'s texts in one language (' . implode(', ', $translates) . '). read_record gives the texts by id and the ids each language lacks.', array(
            'type'     => array('type' => 'string', 'enum' => $translates),
            'id'       => array('type' => 'integer', 'description' => 'The record id, as read.'),
            'language' => array('type' => 'string', 'description' => 'The language code, as read_record names it.'),
            'texts'    => array('type' => 'object', 'additionalProperties' => array('type' => 'string'), 'description' => 'Text id => its translation. Keep the markup and {placeholders} as they are.'),
            'reason'   => array('type' => 'string', 'description' => ws_ai_reason_told()),
            'rule'     => array('type' => 'string', 'description' => 'Title of the memory entry whose rule this follows.'),
        ), array('type', 'id', 'language', 'texts')),
        $words ? $tool('propose_page_text', 'Change words on a design page: each pair\'s find, copied as the page has it, must be found exactly once, and only words change (design, images and links stay).', array(
            'page'   => array('type' => 'integer', 'description' => 'The page id, as read.'),
            'words'  => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => (object) array('find' => array('type' => 'string'), 'replace' => array('type' => 'string')), 'required' => array('find', 'replace')), 'description' => 'Up to ' . WS_ASSIST_PT_PAIRS_MAX . ' pairs of {find, replace}.'),
            'reason' => array('type' => 'string', 'description' => ws_ai_reason_told()),
            'rule'   => array('type' => 'string', 'description' => 'Title of the memory entry whose rule this follows.'),
        ), array('page', 'words')) : null,
        !$types ? null : $tool('ask_question', 'Ask a person for their choice about one record.', array(
            'type'     => array('type' => 'string', 'enum' => $types),
            'id'       => array('type' => 'integer'),
            'question' => array('type' => 'string'),
            'choices'  => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Up to ' . WS_ASSIST_CHOICES_MAX . ' short answers.'),
        ), array('type', 'id', 'question')),
        ws_assist_outside_tool(),
        ws_assist_notes_tool(),
        function_exists('ws_assist_fn_tool') ? ws_assist_fn_tool($changes) : null,
        function_exists('ws_assist_rn_tool') ? ws_assist_rn_tool($changes) : null,
        function_exists('ws_assist_rn_tool') ? ws_assist_rn_tool($changes, 'checks') : null,
        function_exists('ws_assist_pn_tool') ? ws_assist_pn_tool($changes) : null,
    );

    return array_values(array_filter($tools));
}

/**
 * A question as asked: its words and up to four short choices, empty and
 * repeated ones left out; '' text for none. Pure.
 *
 * @param mixed $question
 * @param mixed $choices a list, or a text of lines or commas
 * @return array text, choices
 */
function ws_assist_question_input($question, $choices)
{
    if (is_string($choices)) {
        $choices = preg_split('/[\n,|]+/u', $choices);
    }

    $out = array();

    foreach ((array) $choices as $choice) {
        $choice = is_scalar($choice) ? trim(mb_substr(preg_replace('/\s+/u', ' ', (string) $choice), 0, WS_ASSIST_CHOICE_CHARS)) : '';

        if (($choice !== '') && !in_array($choice, $out, true) && (count($out) < WS_ASSIST_CHOICES_MAX)) {
            $out[] = $choice;
        }
    }

    return array('text' => is_scalar($question) ? trim(mb_substr((string) $question, 0, 2000)) : '', 'choices' => $out);
}

/**
 * Why a proposal would pass the job's change limit, '' while it fits: a
 * change to a record already proposed adds a field, not a change. Pure.
 *
 * @param array  $changes the conversation's proposed changes, by key
 * @param string $key     type:action:id of the change
 * @param int    $max
 * @return string
 */
function ws_assist_change_refusal($changes, $key, $max)
{
    if (isset($changes[$key]) || (ws_ai_changes_count($changes) < (int) $max)) {
        return '';
    }

    return 'This job has reached its limit of ' . (int) $max . ' changes. Propose nothing more; call answer.';
}

/**
 * The key a proposal of propose_change stands under in the conversation, as
 * ws_ai_propose_change() gives it: a changed record's is its id. A new record
 * has none, so the calls that write it one after another share a key: "new",
 * or for the kinds a job proposes several of, the name of the record the call
 * goes on. Pure.
 *
 * @param array  $changes the conversation's proposed changes, by key
 * @param array  $args    the call: type, action, id, new, field, value, fields
 * @param string $last    the new record of the kind the last call went on
 * @return string type:action:id
 */
function ws_assist_change_key($changes, $args, $last = '')
{
    $type = strtolower(trim((string) ($args['type'] ?? '')));
    $action = strtolower(trim((string) ($args['action'] ?? 'update')));
    $id = (int) ($args['id'] ?? 0);
    $several = in_array($type, array('task', 'task_note'), true);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');
    $named = ($several && ($id <= 0)) ? ws_ai_new_asked($args) : '';

    if (($action !== 'create') && (($named === '') || ($action !== 'update'))) {
        return $type . ':' . $action . ':' . $id;
    }

    if (!$several) {
        return $type . ':create:new';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $fields = array();

    foreach ((array) ws_ai_fields_sent($args) as $name => $value) {
        $fields[ws_change_field_key($type, $name)] = $value;
    }

    $required = (array) (ws_change_types()[$type]['required'] ?? array());
    $field = ws_ai_fields_lead($fields, $required);
    $picked = ws_ai_new_pick(array('changes' => $changes), $type, $field, $fields[$field] ?? '', $named, $required, (string) $last);

    // One that could mean two records is sent back by the proposal's own
    // check, which says so.
    return $type . ':create:' . (($picked['error'] === '') ? $picked['name'] : (string) $last);
}

/**
 * The changes a job may reach in all: the box's "Most changes", held to
 * what it has proposed plus what the site's day still allows across every
 * box (changes_day of the site settings). Pure.
 *
 * @param int $box      the box's changes_max
 * @param int $proposed the job's proposals so far
 * @param int $day_left what the site's day still allows
 * @return int
 */
function ws_assist_changes_cap_of($box, $proposed, $day_left)
{
    return max(0, min((int) $box, (int) $proposed + max(0, (int) $day_left)));
}

/**
 * The query counting the site's day: every change a job proposed since
 * $since, but a trial's. A trial writes nothing; its proposals are kept as
 * stale rows only to show them, so they use none of the day. A change whose
 * job is gone still counts. Pure.
 *
 * @param int $since unix time of the day's start
 * @return string
 */
function ws_assist_changes_day_sql($since)
{
    return "SELECT COUNT(*) FROM ws_ai_changes c LEFT JOIN ws_assist_jobs j ON j.id = c.assist_job_id"
        . " WHERE c.assist_job_id > 0 AND c.created_at >= '" . (int) $since . "' AND COALESCE(j.trial, 0) = 0";
}

/**
 * ws_assist_changes_cap_of() with the site's day counted now: every change
 * a job that is not a trial proposed since midnight in the site's zone.
 *
 * @param int $box
 * @param int $proposed
 * @return int
 */
function ws_assist_changes_cap($box, $proposed)
{
    return ws_assist_changes_cap_of($box, $proposed, ws_assist_changes_day_left());
}

/**
 * What the site's "Changes a day" has left today, below zero when a person
 * lowered it since.
 *
 * @return int
 */
function ws_assist_changes_day_left()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site.php');
    $day = (int) ws_assist_site_settings()['changes_day'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
    $used = (int) db_value(ws_assist_changes_day_sql(strtotime('today'))) + ws_assist_design_count(0, '', strtotime('today'))
        + ws_assist_bulk_more("c.assist_job_id > 0 AND c.created_at >= '" . strtotime('today') . "' AND COALESCE(j.trial, 0) = 0");

    return $day - $used;
}

/**
 * Which limit of changes stopped a job, for its line "stopped": the site's
 * day when that left it less than its box allows, with the figure of the
 * setting. A site that allows no change at all has no tomorrow to go on, so
 * it is told as the job's own limit. Pure.
 *
 * @param int $box the box's "Most changes"
 * @param int $cap ws_assist_changes_cap()
 * @param int $day the site's "Changes a day"
 * @return array of and day, empty for the box's own limit
 */
function ws_assist_changes_stop($box, $cap, $day)
{
    return (((int) $cap < (int) $box) && ((int) $day > 0)) ? array('of' => 'day', 'day' => (int) $day) : array();
}

/**
 * ws_assist_changes_stop() of a job, read as it stops.
 *
 * @param int $job_id
 * @return array
 */
function ws_assist_changes_stop_now($job_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);
    $box = (int) (is_array($config) ? ($config['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT) : WS_ASSIST_CHANGES_DEFAULT);

    return ws_assist_changes_stop($box, ws_assist_changes_cap($box, ws_assist_proposed_count($job_id)), (int) ws_assist_site_settings()['changes_day']);
}

/**
 * How many changes a job proposed: of records, and of page designs.
 *
 * @param int    $job_id
 * @param string $status '' for any
 * @return int
 */
function ws_assist_proposed_count($job_id, $status = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');

    return (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "'" . (($status !== '') ? " AND status = '" . e($status) . "'" : ''))
        + ws_assist_design_count($job_id, $status) + ws_assist_bulk_more("c.assist_job_id = '" . (int) $job_id . "'" . (($status !== '') ? " AND c.status = '" . e($status) . "'" : ''));
}

/**
 * Whether a line of a job's log is what its approvals are counted from
 * (ws_assist_approvals_of()): a yes, a no, or what starts the approvals of a
 * change again; and the mark of a cut one (ws_assist_cut_ids()). Their number
 * is bounded by the job's changes and the people its box names. Pure.
 *
 * @param array $line
 * @return bool
 */
function ws_assist_log_decides($line)
{
    return in_array((string) ($line['kind'] ?? ''), array('approved', 'declined'), true)
        || (((string) ($line['kind'] ?? '') === 'not_applied') && (!empty($line['values']['waits']) || ((string) ($line['values']['why'] ?? '') === 'cut')));
}

/**
 * A job's log with one line more. Past WS_ASSIST_LOG_LINES lines or
 * WS_ASSIST_LOG_BYTES the oldest record_read, looked and skipped lines of finished
 * items fold into one line with their count; the oldest line goes when
 * nothing folds. The approvals and refusals are neither counted nor taken
 * away (ws_assist_log_decides()). Pure.
 *
 * @param array  $log    the lines so far
 * @param string $kind
 * @param array  $values
 * @param int    $tokens
 * @param int    $item   the item id, 0 for the job
 * @param int    $now
 * @param int[]  $open   items still being worked on, never folded
 * @param int    $advisor the advisor's tokens, kept on the line above 0 only
 * @return array
 */
function ws_assist_log_add($log, $kind, $values, $tokens, $item, $now, $open = array(), $advisor = 0)
{
    $log = array_values((array) $log);
    $log[] = array('t' => (int) $now, 'kind' => (string) $kind, 'values' => (array) $values, 'tokens' => (int) $tokens, 'item' => (int) $item)
        + (((int) $advisor > 0) ? array('advisor' => (int) $advisor) : array());

    $work = function ($log) {
        return array_filter($log, function ($line) {
            return !ws_assist_log_decides($line);
        });
    };

    while ((count($left = $work($log)) > WS_ASSIST_LOG_LINES) || (strlen((string) json_encode(array_values($left), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)) > WS_ASSIST_LOG_BYTES)) {
        $folded = null;
        $fold = null;

        foreach ($log as $index => $line) {
            if (isset($line['values']['folded'])) {
                $folded = ($folded === null) ? $index : $folded;
            } elseif (($fold === null) && in_array($line['kind'], array('record_read', 'skipped', 'looked'), true) && !in_array((int) $line['item'], (array) $open, true)) {
                $fold = $index;
            }
        }

        if ($fold === null) {
            array_splice($log, (int) key($left), 1);
            continue;
        }

        if ($folded === null) {
            $log[$fold] = array('t' => $log[$fold]['t'], 'kind' => 'record_read', 'values' => array('folded' => 1), 'tokens' => (int) $log[$fold]['tokens'], 'item' => 0)
                + array_intersect_key($log[$fold], array('advisor' => 0));
            continue;
        }

        $log[$folded]['values']['folded']++;
        $log[$folded]['tokens'] += (int) $log[$fold]['tokens'];

        if (isset($log[$fold]['advisor'])) {
            $log[$folded]['advisor'] = (int) ($log[$folded]['advisor'] ?? 0) + (int) $log[$fold]['advisor'];
        }

        array_splice($log, $fold, 1);
    }

    return $log;
}

/**
 * A job's log as kept, one JSON line each, read back as its lines; a line
 * that cannot be read is left out. Pure.
 *
 * @param string|null $text
 * @return array
 */
function ws_assist_log_lines($text)
{
    $out = array();

    foreach (explode("\n", (string) $text) as $line) {
        $line = json_decode($line, true);

        if (is_array($line) && isset($line['kind'])) {
            $out[] = $line;
        }
    }

    return $out;
}

/**
 * One log line as kept: its JSON and a line break, so a line is added with
 * one statement. Pure.
 *
 * @param array $line
 * @return string
 */
function ws_assist_log_line($line)
{
    return (string) json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
}

/**
 * Whether the model assistant or Pinegrap AI has used up its tokens: a
 * model assistant's month at its token_limit, Pinegrap AI's day at the
 * licence's limit. A job it fails then is left unfinished, not failed. A
 * count kept from a day that has ended says nothing of this one. Pure.
 *
 * @param string     $agent_refusal ws_agent_token_refusal() of a model assistant, '' for none
 * @param array|null $quota         pg_ai_quota() for Pinegrap AI, null for a model assistant
 * @param int        $now           0 where the caller knows the count is of this day
 * @return bool
 */
function ws_assist_tokens_spent($agent_refusal, $quota, $now = 0)
{
    if ((string) $agent_refusal !== '') {
        return true;
    }

    if (!is_array($quota) || empty($quota['enabled']) || ((int) $quota['limit'] <= 0) || ((int) $quota['used'] < (int) $quota['limit'])) {
        return false;
    }

    $resets = (int) ($quota['resets_at'] ?? 0);

    return ($resets <= 0) || ((int) $now < $resets);
}

/**
 * Whether a bulk change was carried out and no record of it changed: they
 * were gone, or held the value already. Pure.
 *
 * @param array $row ws_ai_changes (status, action, snapshot)
 * @return bool
 */
function ws_assist_bulk_wrote_nothing($row)
{
    if (((string) ($row['action'] ?? '') !== 'bulk') || ((string) $row['status'] !== 'applied')) {
        return false;
    }

    $state = json_decode((string) ($row['snapshot'] ?? ''), true);

    return is_array($state) && isset($state['done']) && ((int) $state['done'] === 0);
}

/**
 * The changes of jobs with the bulk ones that wrote nothing marked
 * (nothing), for ws_assist_counts(): their state alone says applied.
 *
 * @param array[]       $changes ws_ai_changes (id, status); a page design's id is negative
 * @param callable|null $read    ids => their rows (id, status, action, snapshot); null reads the table
 * @return array[] in the same order
 */
function ws_assist_changes_weighed($changes, $read = null)
{
    $ids = array();

    foreach ((array) $changes as $change) {
        if (((string) $change['status'] === 'applied') && ((int) ($change['id'] ?? 0) > 0)) {
            $ids[] = (int) $change['id'];
        }
    }

    if (empty($ids)) {
        return (array) $changes;
    }

    $nothing = array();
    $rows = $read ? $read($ids) : (array) db_items("SELECT id, status, action, snapshot FROM ws_ai_changes WHERE action = 'bulk' AND id IN (" . implode(',', $ids) . ")");

    foreach ($read ? $rows : array_column($rows, null, 'id') as $id => $row) {
        if (ws_assist_bulk_wrote_nothing($row)) {
            $nothing[(int) $id] = true;
        }
    }

    foreach ($nothing ? $changes : array() as $at => $change) {
        if (isset($nothing[(int) ($change['id'] ?? 0)])) {
            $changes[$at]['nothing'] = true;
        }
    }

    return $changes;
}

/**
 * The counts of a job from its items and the changes it proposed. An applied
 * bulk change that wrote nothing counts with those not applied. Pure.
 *
 * @param array[] $items   ws_assist_items (status)
 * @param array[] $changes ws_ai_changes (status, nothing), ws_assist_changes_weighed()
 * @return array looked (skipped and left out), proposed, applied, rejected,
 *               pending, questions, skipped, left, undone
 */
function ws_assist_counts($items, $changes)
{
    $out = array('looked' => 0, 'proposed' => count((array) $changes), 'applied' => 0, 'rejected' => 0, 'pending' => 0, 'questions' => 0, 'skipped' => 0, 'left' => 0, 'undone' => 0);

    foreach ((array) $changes as $change) {
        $status = empty($change['nothing']) ? (string) $change['status'] : 'nothing';
        // An applied change put back later is neither applied nor rejected.
        $key = ($status === 'applied') ? 'applied' : (in_array($status, array('pending', 'applying'), true) ? 'pending' : (($status === 'undone') ? 'undone' : 'rejected'));
        $out[$key]++;
    }

    foreach ((array) $items as $item) {
        $status = (string) $item['status'];
        $out['questions'] += ($status === 'question') ? 1 : 0;
        $out['skipped'] += ($status === 'skipped') ? 1 : 0;
        $out['left'] += in_array($status, array('left', 'queued'), true) ? 1 : 0;
        $out['looked'] += in_array($status, array('skipped', 'left', 'queued'), true) ? 0 : 1;
    }

    return $out;
}

/**
 * How a job ended, the first that fits: failed (the assistant could not be
 * reached or gave up), changed (a change applied), question, partial (a
 * limit or the time stopped it), rejected (proposals made, none applied:
 * dismissed, closed unanswered, or gone stale), changed again when it only
 * made pictures or designs, nothing. Pure.
 *
 * @param array $counts ws_assist_counts() with failed and stopped (bool) and
 *                      made (how many things it made)
 * @return string
 */
function ws_assist_outcome($counts)
{
    if (!empty($counts['failed'])) {
        return 'failed';
    }

    if ((int) $counts['applied'] > 0) {
        return 'changed';
    }

    if ((int) $counts['questions'] > 0) {
        return 'question';
    }

    if (!empty($counts['stopped'])) {
        return 'partial';
    }

    if ((int) $counts['proposed'] > 0) {
        return 'rejected';
    }

    return ((int) ($counts['made'] ?? 0) > 0) ? 'changed' : 'nothing';
}

/**
 * The item a change stands under, as type:id. A new record is proposed
 * without an id and holds one once it is made: it stays under the item it was
 * proposed as. Pure.
 *
 * @param array   $change ws_ai_changes (record_type, record_id)
 * @param array[] $items  ws_assist_items of its job
 * @return string
 */
function ws_assist_change_item($change, $items)
{
    // A translation stands under its page or record.
    $type = ws_assist_item_type((string) $change['record_type']);
    $new = false;

    foreach ((array) $items as $item) {
        if ((string) $item['record_type'] !== $type) {
            continue;
        }

        if ((int) $item['record_id'] === (int) $change['record_id']) {
            return $type . ':' . (int) $change['record_id'];
        }

        $new = $new || ((int) $item['record_id'] === 0);
    }

    return $type . ':' . ($new ? 0 : (int) $change['record_id']);
}

/**
 * An item's state once its job ended, from the changes proposed for its
 * record. Pure.
 *
 * @param string   $status   the item's state so far
 * @param string[] $statuses its changes' states
 * @param bool     $failed   the job failed
 * @return string
 */
function ws_assist_item_state($status, $statuses, $failed)
{
    $statuses = (array) $statuses;

    if (in_array('applied', $statuses, true)) {
        return 'applied';
    }

    if (in_array('pending', $statuses, true) || in_array('applying', $statuses, true)) {
        return 'proposed';
    }

    if (!empty($statuses)) {
        return 'rejected';
    }

    if (in_array((string) $status, array('question', 'skipped', 'left', 'failed'), true)) {
        return (string) $status;
    }

    return $failed ? 'failed' : 'nothing';
}

/**
 * What the box's hourly look does with a job. Pure.
 *
 * @param array      $job     ws_assist_jobs (status, started_at, decide_until, config)
 * @param array|null $request its request (status)
 * @param int        $now
 * @return string wait | settle | stale (never taken up) | time (worked too long) | close (decisions overdue)
 */
function ws_assist_recheck_verdict($job, $request, $now)
{
    $status = (string) ($request['status'] ?? '');
    $open = in_array($status, array('queued', 'sent', 'running'), true);

    if ((string) $job['status'] === 'waiting') {
        return ((int) $now >= (int) $job['decide_until']) ? 'close' : 'settle';
    }

    if (!$open) {
        return 'settle';
    }

    $config = json_decode((string) ($job['config'] ?? ''), true);
    $time = (int) ($config['time'] ?? WS_ASSIST_TIME);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');

    // The site makes its calls, some a tick of the general job: the time it
    // was worked on counts, not the wait between two ticks.
    if (ws_request_is_carried($request)) {
        if (ws_request_worked_of($config, (int) ($request['id'] ?? 0)) >= $time) {
            return 'time';
        }

        $moved = max((int) ($request['created_at'] ?? 0), (int) ($request['claimed_at'] ?? 0), (int) ($request['sent_at'] ?? 0));

        return ((int) $now - $moved < WS_CARRY_WAIT) ? 'wait' : 'stale';
    }

    // A further request (an answer, a reply on the card) has its own time.
    $from = max((int) $job['started_at'], (int) ($request['created_at'] ?? 0));

    if ((int) $now - $from < $time) {
        return 'wait';
    }

    return ($status === 'queued') ? 'stale' : 'time';
}

/**
 * The first two sentences of a text, at most 500 characters; a full stop
 * inside a quotation ends none. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_assist_two_sentences($text)
{
    $sentences = preg_split('/(?:"[^"\n]*"|“[^”\n]*”|«[^»\n]*»)(*SKIP)(*FAIL)|(?<=[.!?…])\s+/u', trim((string) $text), 3, PREG_SPLIT_NO_EMPTY);

    return mb_substr(implode(' ', array_slice((array) $sentences, 0, 2)), 0, 500);
}

/**
 * The words of an item's state in the report. Pure but for lang().
 *
 * @param string $state
 * @return string
 */
function ws_assist_state_label($state)
{
    $labels = array(
        'applied'  => lang('Applied'),
        'proposed' => lang('Proposed'),
        'rejected' => lang('Rejected'),
        'question' => lang('Has a question'),
        'skipped'  => lang('Skipped'),
        'left'     => lang('Left for the next run'),
        'failed'   => lang('Failed'),
    );

    return $labels[$state] ?? lang('Nothing to do');
}

/**
 * The values the box gives the boxes after it, from its ended job: the 16
 * the box declares (ws_step_assist_outputs()), the list and texts within
 * the runner's limits. Pure but for lang() and a mentioned person's name.
 *
 * @param array   $job   ws_assist_jobs with its counts, summary, error, times
 * @param array[] $items title, record_type, record_id, url, state, question
 * @return array
 */
function ws_assist_result_data($job, $items)
{
    $report = array();
    $titles = array();
    $questions = array();
    $list = array();

    foreach (array_values((array) $items) as $item) {
        $title = (string) $item['title'];
        $report[] = $title . ': ' . ws_assist_state_label((string) $item['state']);

        if ($item['state'] === 'applied') {
            $titles[] = $title;
        }

        if (($item['state'] === 'question') && ((string) $item['question'] !== '')) {
            $questions[] = $title . ': ' . (string) $item['question'];
        }

        $list[] = array(
            'title'       => $title,
            'action'      => in_array($item['state'], array('applied', 'proposed', 'rejected'), true) ? 'update' : 'read',
            'record_type' => (string) $item['record_type'],
            'record_id'   => (int) $item['record_id'],
            'url'         => (string) $item['url'],
            'state'       => (string) $item['state'],
        );
    }

    $cut = function ($lines) {
        return mb_strcut(implode("\n", $lines), 0, WS_FLOW_LOOP_LIST_BYTES, 'UTF-8');
    };
    $answer = (string) ($job['summary'] ?? '');
    $left = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');

    foreach ((array) $items as $item) {
        $left += ((string) $item['state'] === 'left') ? 1 : 0;
    }

    // A list's summary is its counts: each record had an answer of its own.
    $summary = ((string) ($job['mode'] ?? '') === 'list')
        ? lang(array('string' => '{var:1} record{suffix:1} looked at, {var:2} skipped as unchanged, {var:3} change{suffix:3} proposed, {var:4} applied.',
            'vars' => array((int) ($job['looked'] ?? 0), (int) ($job['skipped'] ?? 0), (int) ($job['proposed'] ?? 0), (int) ($job['applied'] ?? 0)), 'suffix' => array(((int) ($job['looked'] ?? 0) === 1) ? '' : 's', '', ((int) ($job['proposed'] ?? 0) === 1) ? '' : 's')))
        : ws_assist_words_short($job);
    // A job that was cut says so to the boxes after it.
    $stopped = ws_assist_stopped_said($job);

    // Names of records stay on the card.
    return ws_assist_words_values($job, array(
        'summary' => (($stopped === '') || (strpos($summary, $stopped) !== false)) ? $summary : trim($summary . ' ' . $stopped),
        'report' => $cut($report),
        'items' => (string) ws_step_rows_get_list(array_slice($list, 0, WS_FLOW_LOOP_ITEMS_MAX), WS_FLOW_LOOP_LIST_BYTES)['json'],
        'titles' => $cut($titles),
        'count' => (int) ($job['applied'] ?? 0),
        'proposed' => (int) ($job['proposed'] ?? 0),
        'rejected' => (int) ($job['rejected'] ?? 0),
        'looked' => (int) ($job['looked'] ?? 0),
        'skipped' => (int) ($job['skipped'] ?? 0),
        'left' => (int) ($job['left_over'] ?? 0) + $left,
        'tokens' => (int) ($job['tokens_in'] ?? 0) + (int) ($job['tokens_out'] ?? 0),
        'duration' => max(0, (int) ($job['finished_at'] ?? 0) - (int) ($job['started_at'] ?? 0)),
        'questions' => $cut($questions),
        'answer' => mb_substr($answer, 0, WS_ASSIST_ANSWER_MAX),
        'error' => (string) ($job['error'] ?? ''),
        'card' => ((int) ($job['message_id'] ?? 0) > 0) ? (int) $job['message_id'] : null,
        // A line for each record the instruction's checklist was marked for (assist_record_new.php).
        'checks' => function_exists('ws_assist_checks_text') ? ws_assist_checks_text($job, $items) : '',
    ));
}

/**
 * How a run settles the box while a job of the same box is still open: it
 * starts none and leaves on nothing, saying why. Pure but for lang().
 *
 * @return array status, outcome, text
 */
function ws_assist_busy_settlement()
{
    return array('status' => 'done', 'outcome' => 'nothing', 'text' => lang('A job of this box is still open, so this run started none.'));
}

/**
 * Whether an open job still holds its box, so a run that reaches the box
 * starts none: only while the run it belongs to goes on. A job its run left
 * open (cancelled, ended or gone) holds nothing. Pure.
 *
 * @param string $job_status
 * @param string $run_status its run's status, '' when the run is gone
 * @return bool
 */
function ws_assist_job_holds_box($job_status, $run_status)
{
    return in_array((string) $job_status, array('queued', 'running', 'waiting'), true) && ws_flow_run_open($run_status);
}

/**
 * Ends a job whose run ended before it: the job stops (the run is named as
 * the reason), a request not yet taken up is cancelled and the records not
 * handed over wait for the next run. Proposals already made stay as they
 * are, for a person to decide. Once only: a job already ended is left.
 *
 * Site Settings' "Stop all" ends a queued or waiting job the same way, by
 * a person: its box then leaves by "Left unfinished".
 *
 * @param array  $job ws_assist_jobs
 * @param string $why run, or person for "Stop all"
 * @param int    $by  the person, 0 for none
 * @return bool whether this call ended it
 */
function ws_assist_job_end_with_run($job, $why = 'run', $by = 0)
{
    $now = time();

    db("UPDATE ws_assist_jobs SET status = 'stopped'" . (($why === 'run') ? '' : ", outcome = 'partial'") . ", finished_at = '" . $now . "', updated_at = '" . $now . "'
        WHERE id = '" . (int) $job['id'] . "' AND status IN ('queued', 'running', 'waiting')");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    ws_assist_requests_cancel((int) $job['id']);
    db("UPDATE ws_assist_items SET status = 'left' WHERE job_id = '" . (int) $job['id'] . "' AND status = 'queued'");
    ws_assist_log((int) $job['id'], 'stopped', array('why' => ($why === 'run') ? 'run' : 'person') + (((int) $by > 0) ? array('by' => (int) $by) : array()));

    if ((string) $job['status'] !== 'queued') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');
        ws_keeper_card_post((int) $job['id']);
    }

    return true;
}

/**
 * Ends the open jobs of a run that was cancelled (ws_flow_run_cancel()), so
 * their cards stop working and the box takes the next run's job.
 *
 * @param int $run_id
 */
function ws_assist_jobs_end_with_run($run_id)
{
    if (!ws_assist_ready()) {
        return;
    }

    foreach ((array) db_items("SELECT id, status, flow_id, node_id FROM ws_assist_jobs WHERE run_id = '" . (int) $run_id . "' AND status IN ('queued', 'running', 'waiting')") as $job) {
        if (ws_assist_job_end_with_run($job)) {
            ws_assist_queue_next((int) $job['flow_id'], (string) $job['node_id']);
        }
    }
}

/**
 * Cancels a job's request the assistant has not taken up yet; its record
 * of a list waits for the next run. A request already at work finishes.
 *
 * @param int $job_id
 * @return int the requests cancelled
 */
function ws_assist_requests_cancel($job_id)
{
    db("UPDATE ws_ai_requests SET status = 'cancelled', error = '" . e(lang('The job was stopped before the assistant took it up.')) . "', ai_state = NULL
        WHERE assist_job_id = '" . (int) $job_id . "' AND status = 'queued'");
    $cancelled = (int) mysqli_affected_rows(db::$con);

    if ($cancelled > 0) {
        db("UPDATE ws_assist_items i JOIN ws_ai_requests r ON r.id = i.request_id SET i.status = 'left'
            WHERE i.job_id = '" . (int) $job_id . "' AND i.status = 'running' AND r.status = 'cancelled'");
    }

    return $cancelled;
}

/**
 * A job row, null for none.
 *
 * @param int $id
 * @return array|null
 */
function ws_assist_job($id)
{
    if (((int) $id <= 0) || !ws_assist_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_assist_jobs WHERE id = '" . (int) $id . "'");

    return is_array($row) ? $row : null;
}

/**
 * Adds a line to a job's log.
 *
 * @param int    $job_id
 * @param string $kind
 * @param array  $values
 * @param int    $item
 */
function ws_assist_log($job_id, $kind, $values = array(), $item = 0)
{
    $now = time();
    // Every way of changing something meets the limit by itself; which of the
    // two it was is told apart here, for all of them.
    $values = ((string) $kind === 'stopped') && (($values['why'] ?? '') === 'changes') ? (array) $values + ws_assist_changes_stop_now($job_id) : (array) $values;
    $line = array('t' => $now, 'kind' => (string) $kind, 'values' => $values, 'tokens' => 0, 'item' => (int) $item);

    // A finish run again does not say twice what its cut run said.
    if (ws_assist_finishing()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');

        if (ws_assist_finish_told($job_id, $line)) {
            return;
        }
    }

    // Added in one statement, so two decisions at once both keep theirs.
    db_q("UPDATE ws_assist_jobs SET log = CONCAT(COALESCE(log, ''), ?), updated_at = ? WHERE id = ?", array(ws_assist_log_line($line), $now, (int) $job_id));

    // Every line is a step of the job: its card is drawn again, a record
    // read or skipped only while the card shows progress live.
    ws_assist_card_touch((int) $job_id, in_array((string) $kind, array('record_read', 'skipped', 'memory_read', 'looked'), true));

    $size = db_item("SELECT LENGTH(log) AS bytes, LENGTH(log) - LENGTH(REPLACE(log, '\\n', '')) AS breaks FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'");

    if (!is_array($size) || (((int) $size['breaks'] <= WS_ASSIST_LOG_LINES) && ((int) $size['bytes'] <= WS_ASSIST_LOG_BYTES))) {
        return;
    }

    // Past its limits the log folds: the rare case read and written whole.
    $text = (string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'");
    $lines = ws_assist_log_lines($text);
    $last = array_pop($lines);
    $open = array_map('intval', (array) db_values("SELECT id FROM ws_assist_items WHERE job_id = '" . (int) $job_id . "' AND status IN ('queued', 'running')"));
    $spent = array();

    // Each item's tokens go onto its line before it folds, so the folded
    // line carries what the records it stands for cost.
    foreach ((array) db_items("SELECT id, tokens FROM ws_assist_items WHERE job_id = '" . (int) $job_id . "' AND tokens > 0") as $item) {
        $spent[(int) $item['id']] = (int) $item['tokens'];
    }

    $lines = ws_assist_record_item_tokens($lines, $spent);
    $lines = ws_assist_log_add($lines, $last['kind'], $last['values'], $last['tokens'], $last['item'], $last['t'], $open, (int) ($last['advisor'] ?? 0));

    $folded = implode('', array_map('ws_assist_log_line', $lines));

    // Only over the text it was made from: a line another request added
    // meanwhile stays, and the next line folds the log.
    if ($folded !== $text) {
        db_q("UPDATE ws_assist_jobs SET log = ? WHERE id = ? AND log = ?", array($folded, (int) $job_id, $text));
    }
}

/**
 * The item of a record in a job, written the first time the job touches
 * it; a state given moves it on (a question is not taken back by a read).
 *
 * @param array  $job
 * @param string $type
 * @param int    $record_id
 * @param string $title
 * @param string $status '' to leave it
 * @return int the item's id
 */
function ws_assist_item($job, $type, $record_id, $title, $status = '')
{
    $where = "job_id = '" . (int) $job['id'] . "' AND record_type = '" . e($type) . "' AND record_id = '" . (int) $record_id . "'";
    $item = db_item("SELECT id, status FROM ws_assist_items WHERE " . $where . " LIMIT 1");
    $now = time();

    if (!is_array($item)) {
        $position = (int) db_value("SELECT COUNT(*) FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "'") + 1;

        db_q("INSERT INTO ws_assist_items (job_id, flow_id, node_id, position, record_type, record_id, title, status, request_id, started_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            array((int) $job['id'], (int) $job['flow_id'], (string) $job['node_id'], $position, (string) $type, (int) $record_id,
                mb_substr((string) $title, 0, 255), ($status !== '') ? $status : 'running', (int) ($job['request_id'] ?? 0), $now));

        return (int) mysqli_insert_id(db::$con);
    }

    if (($status !== '') && ((string) $item['status'] !== 'question')) {
        db("UPDATE ws_assist_items SET status = '" . e($status) . "' WHERE id = '" . (int) $item['id'] . "'");
    }

    return (int) $item['id'];
}

/**
 * The record that started a run, by the id its event carries; '' for none.
 * Pure.
 *
 * @param array $context ws_flow_run_context()
 * @return string "kind:id"
 */
function ws_assist_started_record($context)
{
    $record = in_array((string) ($context['trigger'] ?? ''), array('event', 'mention'), true)
        ? ws_events_record_of((string) ($context['event'] ?? ''), (array) ($context['event_payload'] ?? array()))
        : array('contact', (int) ($context['customer']['contact_id'] ?? 0));

    return (($record[0] !== '') && ((int) $record[1] > 0)) ? $record[0] . ':' . (int) $record[1] : '';
}

/**
 * Starts the job of a box this request claimed: the job with its settings
 * as filled, one request to the assistant asked by the run's actor in the
 * report channel, and the box waiting on the job. A job of the same box
 * still open, or an assistant that may not be asked in the channel, starts
 * none.
 *
 * @param array $run    ws_flow_runs row
 * @param array $step   ws_flow_run_steps row, running
 * @param array $node   the box
 * @param array $actor  the run's actor (ws_change_viewer_for_id())
 * @param array $action ws_step_assist_apart()
 * @param array $values ws_step_run_values(), those its instruction was filled with
 */
function ws_assist_job_start($run, $step, $node, $actor, $action, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');
    $fail = function ($said, $refusal = '') use ($step) {
        ws_flow_step_fail($step, 'running', $said, array(), $refusal);
    };

    if (!ws_assist_ready()) {
        $fail(lang('This site cannot run assistant jobs yet: its database has to be upgraded.'));
        return;
    }

    // The site may turn every job off (assist_site.php): the box leaves by
    // its failed arrow and starts none.
    if (!ws_assist_site_settings()['on']) {
        $fail(lang('Assistant jobs are turned off in Site Settings'));
        return;
    }

    // What a person told the Site keeper stands in the place of its duty's
    // text (site_keeper_person.php).
    $asked = 0;

    if (pg_user_id_is_keeper($actor['id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
        $asked = (int) (ws_flow_run_context($run)['by_hand'] ?? 0);
        $action = ws_keeper_box_told($action, ws_flow_run_context($run));
    }

    // The settings as this run filled them, with the limits the job keeps.
    $config = ws_step_assist_normalize($action);
    $config += array_filter(array('asked_by' => $asked));
    // What the instruction's values hold, and the record that started the
    // run by the run's own id, which no text has to name.
    $config += array('values' => (string) ($action['values'] ?? ''), 'started' => ws_assist_started_record(ws_flow_run_context($run)));
    $list = ($config['mode'] === 'list');
    $busy = false;

    // Pinegrap AI's day is shared with the channels: the flows take at most
    // the site's share of it (ai_share).
    if (($config['assistant'] === 'ai') && !pg_user_id_is_keeper($actor['id']) && ws_assist_site_ai_spent()) {
        $fail(lang('The flows have used their share of Pinegrap AI\'s tokens for today.'));
        return;
    }

    // A job of the box still open holds it while its run goes on; one its
    // run left open (cancelled, or ended while it worked) is ended here.
    foreach ((array) db_items("SELECT j.*, COALESCE(r.status, '') AS run_status FROM ws_assist_jobs j LEFT JOIN ws_flow_runs r ON r.id = j.run_id
        WHERE j.flow_id = '" . (int) $run['flow_id'] . "' AND j.node_id = '" . e((string) $node['id']) . "' AND j.status IN ('queued', 'running', 'waiting')") as $open) {
        // The Site keeper waits for nobody: a job of it that has only
        // proposals left does not hold the duty's next run.
        if (pg_user_id_is_keeper($open['actor_id']) && ((string) $open['status'] === 'waiting') && ws_flow_run_open((string) $open['run_status'])) {
            continue;
        }

        if (ws_assist_job_holds_box((string) $open['status'], (string) $open['run_status'])) {
            $busy = true;
            break;
        }

        ws_assist_job_end_with_run($open);
    }

    // "If the job before is still running": Skip this time ends the box on
    // nothing to do; Queue writes the job and starts it once the box is free.
    if ($busy && ($config['overlap'] !== 'queue')) {
        $settled = ws_assist_busy_settlement();
        ws_flow_step_settle($step, 'running', $settled['status'], $settled['outcome'], $settled['text'], ws_assist_result_data(array(), array()));
        return;
    }

    $channel = ws_channel((int) $action['channel_id']);
    $model = (strpos((string) $action['assistant'], 'model:') === 0) ? ws_model_agent_row(ws_model_agent_id_of($action['assistant'])) : null;
    $allowed = $channel && ws_step_assist_channel_allowed((string) $action['assistant'], $model, $channel);

    if (!$allowed) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
        $fail(ws_step_assist_channel_refusal((string) $action['assistant_name'], ws_channel_said($actor, $channel), false));
        return;
    }

    // The limits (changes_max, steps, time, tokens) are the box's own
    // (ws_step_assist_normalize()); the token budget is fixed as the job is
    // written. The box's and the flow's names head the work card.
    $flow = ws_flow((int) $run['flow_id']);
    $config += array(
        'token_budget' => ws_step_assist_tokens_budget($config['tokens'], $config['assistant'], function_exists('pg_ai_quota') ? pg_ai_quota() : null),
        'box_title'    => mb_substr(trim((string) ($node['label'] ?? '')), 0, 160),
        'flow_name'    => $flow ? mb_substr((string) $flow['name'], 0, 160) : '',
    );
    // A box tried again in the same run keeps what its earlier try made, so
    // the run makes nothing twice (assist_making.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    $before = db_item("SELECT * FROM ws_assist_jobs WHERE run_id = '" . (int) $run['id'] . "' AND step_id = '" . (int) $step['id'] . "' ORDER BY id DESC LIMIT 1");
    $before = is_array($before) ? $before : array('config' => '', 'outcome' => '');
    $earlier = json_decode((string) $before['config'], true);
    $config += array_filter(array('made' => ws_assist_made_done($earlier), 'live_pages' => ws_assist_made_done($earlier, 'live_pages'),
        'posts' => ws_assist_made_done($earlier, 'posts')));
    // What it is given to read decides who is told its words (assist_told.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $config['read'] = ws_assist_told_start($run, (string) ($node['config']['instruction'] ?? ''), (array) $config['memory'], (array) json_decode((string) $before['config'], true));

    // Words from outside in what started it, fills it or was read by the try
    // before (outside_words.php), or by the run that wrote the note of the
    // single wake (site_keeper_single_wakes.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $woken = (strpos((string) ($run['start_key'] ?? ''), 'wake:') === 0) && ws_site_keeper_wake_marks((int) $run['id'],
        !empty(ws_keeper_duty_of(ws_site_keeper(), array('actor_id' => $actor['id'], 'node_id' => (string) $node['id']))['after_web']));
    $graph = ws_flow_run_graph($run);
    $tried = (array) json_decode((string) $before['config'], true);
    $config += array_filter(array('outside_words' => (!empty($tried['outside_words']) || $woken
        || ws_outside_words_start($run, ws_flow_run_context($run), $graph, (string) ($node['config']['instruction'] ?? ''), $list ? (string) (ws_assist_sources($actor)[$config['source']]['type'] ?? 'none') : '')) ? 1 : 0));
    // A service the try before asked counts for this one too.
    $config += array_intersect_key($tried, array('service_asked' => true));
    // Those of the try before were a listed web page's alone, or not.
    $config += (!empty($config['outside_words']) && (empty($tried['outside_words']) || !empty($tried['outside_else']))) ? array('outside_else' => 1) : array();

    // Private material its brief carries, of what started the run or of a box
    // before it (content_rules.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $config += ws_content_rules_brief_private(ws_flow_run_context($run), $graph, (string) ($node['config']['instruction'] ?? ''), $values, (int) $run['id'])
        ? array('read_private' => 1) : array();

    // The Site keeper's run: its duty, the permission it began under, its wake.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run.php');
    $config += pg_user_id_is_keeper($actor['id']) ? ws_keeper_run_config($run, $actor, (string) $node['id'], ws_site_keeper()) : array();
    // Words of a known other hand its text is filled with, before it opens anything.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
    $config += pg_user_id_is_keeper($actor['id']) ? ws_keeper_words_start($run, (string) ($node['config']['instruction'] ?? '')) + array_intersect_key($tried, array('outside_record' => true)) : array();

    // Tried again on its own: the job before is asked once more, as an
    // answer it was storing while it failed may have come after, and the
    // tries share one token budget.
    if (!empty(ws_flow_earlier_kept($step)) && isset($before['id'])) {
        $why = ws_flow_again_job($before);

        if ($why !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
            $fail(trim(lang(array('string' => 'The assistant\'s job failed: {var:1}', 'vars' => ws_fail_job_said($before)))) . ' ' . ws_flow_again_sentence($why), null);
            return;
        }

        if ((int) $config['token_budget'] > 0) {
            $config['token_budget'] = min((int) $config['token_budget'], max(1, ws_flow_again_budget($before)));
        }
    }

    // A list that failed on every record takes the same ones again: its
    // cursor stands behind them.
    if ($list && ((string) $before['outcome'] === 'failed') && ((int) ($before['cursor_from'] ?? 0) > 0)) {
        $config['list_after'] = (int) $before['cursor_from'] - 1;
    }

    $now = time();

    $written = db_q("INSERT INTO ws_assist_jobs (flow_id, run_id, step_id, node_id, channel_id, actor_id, assistant, mode, status, config, log, created_at, started_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', ?, ?, ?)",
        array((int) $run['flow_id'], (int) $run['id'], (int) $step['id'], (string) $node['id'], (int) $channel['id'], (int) $actor['id'],
            (string) $config['assistant'], $config['mode'], $busy ? 'queued' : 'running', (string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $now, $busy ? 0 : $now, $now));
    $job_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($job_id <= 0) {
        $fail(lang('The job could not be started.'));
        return;
    }

    // A queued job waits with no card; the box waits on it as on any job.
    if ($busy) {
        ws_assist_log($job_id, 'queued');
        ws_assist_step_wait($step, $job_id, lang(array('string' => '{var:1} takes the job once the job before it ends; the box waits for it.', 'vars' => (string) $action['assistant_name'])));
        return;
    }

    $begun = ws_assist_job_begin(ws_assist_job($job_id), $actor, $channel, $config);

    if ($begun['state'] === 'failed') {
        $fail($begun['error']);
        return;
    }

    if ($begun['state'] === 'empty') {
        ws_flow_step_settle($step, 'running', 'done', 'nothing', lang(array('string' => 'The assistant\'s job ended: {var:1}.', 'vars' => lang('Nothing to do'))), ws_assist_result_data(ws_assist_job($job_id), array()));
        return;
    }

    if (ws_assist_step_wait($step, $job_id, lang(array('string' => '{var:1} was given the job; the box waits for it.', 'vars' => (string) $action['assistant_name'])))) {
        ws_assist_job_go($job_id, $list);
    }
}

/**
 * The start of a job's work once it may run: the work card, then a list's
 * items or one job's started line and request. With "No card when there is
 * nothing to do" a list that finds no record to look at posts no card. A
 * failure marks the job failed.
 *
 * @param array $job     ws_assist_jobs, running
 * @param array $actor   the run's actor
 * @param array $channel the report channel
 * @param array $config  the job's config
 * @return array state started|empty|failed, error
 */
function ws_assist_job_begin($job, $actor, $channel, $config)
{
    $job_id = (int) $job['id'];
    $list = ((string) $config['mode'] === 'list');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');
    $late = ws_keeper_card_late($job);
    $quiet = $late || ($list && !empty($config['quiet_nothing']));
    $failed = function ($error) use ($job_id) {
        db("UPDATE ws_assist_jobs SET status = 'failed', outcome = 'failed', error = '" . e($error) . "', finished_at = '" . time() . "' WHERE id = '" . $job_id . "'");
        ws_keeper_card_post($job_id);

        return array('state' => 'failed', 'error' => $error);
    };

    // The work card is the job's one message in the channel: proposals,
    // questions and failures show on it (assist_card.php).
    $card = function () use ($job_id, $channel, $config) {
        return ws_assist_card_post(ws_assist_job($job_id), $channel, $config) > 0;
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest_job.php');

    if (ws_keeper_digest_ends($job, time())) {
        return array('state' => 'empty', 'error' => '');
    }

    if ($late ? !ws_assist_card_writer($job, $channel, (string) $config['assistant']) : (!$quiet && !$card())) {
        return $failed(lang('The assistant cannot write in the report channel.'));
    }

    // A list writes its items first and its own started line
    // (assist_list.php): an empty one ends on nothing to do with no call to
    // the assistant.
    if ($list) {
        $begun = ws_assist_list_start(ws_assist_job($job_id), $actor, $config);

        if ($begun === 'failed') {
            return array('state' => 'failed', 'error' => (string) db_value("SELECT error FROM ws_assist_jobs WHERE id = '" . $job_id . "'"));
        }

        if ($begun === 'empty') {
            return array('state' => 'empty', 'error' => '');
        }

        if ($quiet && !$card()) {
            return $failed(lang('The assistant cannot write in the report channel.'));
        }

        return array('state' => 'started', 'error' => '');
    }

    ws_assist_log($job_id, 'started', array('assistant' => $config['assistant'], 'mode' => 'single', 'preset' => ws_assist_preset_of($config['areas'], (string) ws_assist_site_settings()['ceiling'])));

    if (ws_assist_request_add(ws_assist_job($job_id), $config) <= 0) {
        return $failed(lang('The job could not be started.'));
    }

    return array('state' => 'started', 'error' => '');
}

/**
 * Puts the box's step to wait on its job.
 *
 * @param array  $step   ws_flow_run_steps, running
 * @param int    $job_id
 * @param string $said   the step's result line
 * @return bool whether the step waits now
 */
function ws_assist_step_wait($step, $job_id, $said)
{
    $key = ws_step_assist_key($job_id);
    $now = time();

    db("UPDATE ws_flow_run_steps SET effect = '" . e($key) . "', status = 'waiting', wait_event = '', wait_key = '" . e($key) . "',
            wake_at = '" . ($now + WS_FLOW_RECHECK) . "',
            result = '" . e(ws_flow_result_pack($said, ws_flow_earlier_kept($step))) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    ws_flow_run_refresh((int) $step['run_id']);
    ws_flow_run_announce_waiting((int) $step['id'], $key);

    return true;
}

/**
 * Sets a begun job going: a list hands its first record over, one job's
 * request is carried on after the response.
 *
 * @param int  $job_id
 * @param bool $list
 */
function ws_assist_job_go($job_id, $list)
{
    // "If it does not answer" looks when its minutes are over (assist_second.php).
    ws_assist_fallback_schedule((int) $job_id);

    if ($list) {
        ws_assist_job_advance((int) $job_id);
        return;
    }

    ws_assist_kick_later();
}

/**
 * Starts the oldest queued job of a box once no job of it holds the box
 * ("If the job before is still running": Queue). A queued job whose run
 * ended meanwhile is ended and the next one taken. Its box's step already
 * waits on it; a job that cannot begin settles that step.
 *
 * @param int    $flow_id
 * @param string $node_id
 * @return bool whether a job began
 */
function ws_assist_queue_next($flow_id, $node_id)
{
    if (!ws_assist_ready()) {
        return false;
    }

    $box = "j.flow_id = '" . (int) $flow_id . "' AND j.node_id = '" . e((string) $node_id) . "'";

    foreach ((array) db_items("SELECT j.*, COALESCE(r.status, '') AS run_status FROM ws_assist_jobs j LEFT JOIN ws_flow_runs r ON r.id = j.run_id
        WHERE " . $box . " AND j.status IN ('running', 'waiting')") as $open) {
        if (ws_assist_job_holds_box((string) $open['status'], (string) $open['run_status'])) {
            return false;
        }

        ws_assist_job_end_with_run($open);
    }

    foreach ((array) db_items("SELECT j.*, COALESCE(r.status, '') AS run_status FROM ws_assist_jobs j LEFT JOIN ws_flow_runs r ON r.id = j.run_id
        WHERE " . $box . " AND j.status = 'queued' ORDER BY j.id LIMIT 20") as $job) {
        if (!ws_flow_run_open((string) $job['run_status'])) {
            ws_assist_job_end_with_run($job);
            continue;
        }

        $now = time();
        db("UPDATE ws_assist_jobs SET status = 'running', started_at = '" . $now . "', updated_at = '" . $now . "' WHERE id = '" . (int) $job['id'] . "' AND status = 'queued'");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            return false;
        }

        $config = json_decode((string) $job['config'], true);
        $config = ws_step_assist_normalize(is_array($config) ? $config : array()) + (is_array($config) ? $config : array());
        $actor = ws_change_viewer_for_id((int) $job['actor_id']);
        $channel = ws_channel((int) $job['channel_id']);
        $begun = ($actor && $channel) ? ws_assist_job_begin(ws_assist_job($job['id']), $actor, $channel, $config)
            : array('state' => 'failed', 'error' => lang('The job could not be started.'));

        if (!$actor || !$channel) {
            db("UPDATE ws_assist_jobs SET status = 'failed', outcome = 'failed', error = '" . e($begun['error']) . "', finished_at = '" . $now . "' WHERE id = '" . (int) $job['id'] . "'");
        }

        // One that cannot begin settles its box; the next in the queue goes.
        if ($begun['state'] !== 'started') {
            ws_assist_step_settle(ws_assist_job($job['id']));
            continue;
        }

        ws_assist_job_go((int) $job['id'], ((string) $config['mode'] === 'list'));

        return true;
    }

    return false;
}

/**
 * What a job's request says beside its own columns: whom it counts on, where
 * a person asked for a run of the Site keeper (site_keeper_person.php).
 *
 * @param array $job
 * @return array columns, values: SQL that follows the others, '' for nothing
 */
function ws_assist_request_mark($job)
{
    if (!pg_user_id_is_keeper($job['actor_id'])) {
        return array('', '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');

    return array(', mcp_task_note', ", '" . e(ws_keeper_person_mark(ws_keeper_asked_by($job))) . "'");
}

/**
 * One request to the assistant for a job: asked by the run's actor in the
 * report channel, its text the instruction.
 *
 * @param array $job
 * @param array $config
 * @return int the request's id, 0 when it could not be written
 */
function ws_assist_request_add($job, $config)
{
    list($mark_column, $mark_value) = ws_assist_request_mark($job);
    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, note_text, requested_by, status, agent, created_at, assist_job_id" . $pv_column . $mark_column . ")
        VALUES ('" . (int) $job['channel_id'] . "', '0', '" . e(mb_substr((string) $config['instruction'], 0, WS_ASSIST_INSTRUCTION_MAX)) . "', '" . (int) $job['actor_id'] . "',
            'queued', '" . e((string) $config['assistant']) . "', '" . time() . "', '" . (int) $job['id'] . "'" . $pv_value . $mark_value . ")");
    $id = (int) mysqli_insert_id(db::$con);

    ws_assist_fallback_schedule((int) $job['id']);

    return $id;
}

/**
 * The turns a job's request may take: its job's, for each record of a list.
 * A run of the Site keeper has its own (ws_keeper_turns()).
 *
 * @param array $row ws_ai_requests, with assist_job_id
 * @return int
 */
function ws_assist_turns($row)
{
    static $turns = array();
    $id = (int) $row['assist_job_id'];

    if (!isset($turns[$id])) {
        $job = ws_assist_job($id);
        $config = $job ? json_decode((string) $job['config'], true) : null;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
        $turns[$id] = ws_keeper_turns($job) ?: max(2, min(WS_ASSIST_STEPS_SINGLE, (int) ($config['steps'] ?? WS_ASSIST_STEPS_SINGLE)));
    }

    return $turns[$id];
}

/**
 * Whether a job's own request ends before its next turn: its tokens so far
 * reached the job's budget, or the turns allowed are used up. A record of a
 * list that used its turns ends alone, so only the budget stops a list. Pure.
 *
 * @param int  $steps  turns taken
 * @param int  $most   turns it may take, the last of them the answer
 * @param int  $spent  tokens of every request of the job
 * @param int  $budget the job's, 0 for none
 * @param bool $list
 * @return string budget | steps | '' while it goes on
 */
function ws_assist_turn_verdict($steps, $most, $spent, $budget, $list)
{
    if (((int) $steps > 0) && ((int) $budget > 0) && ((int) $spent >= (int) $budget)) {
        return 'budget';
    }

    return (!$list && ((int) $steps >= (int) $most - 1)) ? 'steps' : '';
}

/**
 * Asked before each turn of a job (from ws_ai_step()). At its budget the
 * request is answered here with the proposals it has, with no further call
 * of the model; at its last turn the model still writes its answer. Both
 * leave a stopped line. An answer on the card and a review go by their own
 * limits (assist_answers.php, assist_second.php).
 *
 * @param array $row
 * @param array $state
 * @param int   $steps
 * @param int   $most
 * @return bool whether the request ended
 */
function ws_assist_turn_ends($row, $state, $steps, $most)
{
    $job = ((int) ($row['message_id'] ?? 0) === 0) ? ws_assist_job((int) $row['assist_job_id']) : null;

    if (!$job || ws_assist_second_is($row)) {
        return false;
    }

    $config = json_decode((string) $job['config'], true);
    $budget = (int) ($config['token_budget'] ?? 0);
    // The Site keeper's run has a ceiling of its own, and its share of the day.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $stop = ws_keeper_job_stop($job, count((array) ($state['proposals']['changes'] ?? array())), time());

    // A turn of the research writes nothing and has limits of its own.
    if (($stop === '') && empty($state['research']) && pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_step_room.php');
        $stop = ws_keeper_write_stop($job, count((array) ($state['proposals']['changes'] ?? array())), ws_keeper_job_duty($job), time());
    }

    $budget = pg_user_id_is_keeper($job['actor_id'] ?? 0) ? 0 : $budget;
    $spent = (($budget > 0) && ws_ai_tokens_ready())
        ? (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "'") : 0;
    $why = ($stop !== '') ? $stop : ws_assist_turn_verdict($steps, $most, $spent, $budget, (string) $job['mode'] === 'list');

    if ($why === '') {
        return false;
    }

    // A turn the provider did not answer is asked again: one line of it.
    if (($stop === '') && !in_array('stopped', array_column(ws_assist_log_lines((string) $job['log']), 'kind'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
        ws_assist_log((int) $job['id'], 'stopped', ws_keeper_cut_line($job, array('why' => $why) + (pg_user_id_is_keeper($job['actor_id'] ?? 0) ? array('ceiling' => (int) $most) : array()),
            count((array) ($state['proposals']['changes'] ?? array()))));
    }

    if (($stop === '') && ($why !== 'budget')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');
    $said = ($stop !== '') ? ws_keeper_cut_said(ws_keeper_job_cut($job['id'])) : lang('The job reached its token budget.');
    $agreed = ws_ai_new_agreed($row, $state, $said);
    $done = ws_ai_deliver($row, $said, $agreed['proposals']);

    // Proposals that no longer hold do not keep the job from ending.
    if (!$done['ok']) {
        $done = ws_ai_deliver($row, $said, array());
    }

    if (!$done['ok']) {
        ws_ai_finish_fail($row, $said);
    }

    return true;
}

/**
 * Carries the assistants' requests on once the response has gone, once a
 * request, so a job does not wait for the next screen or the hourly job.
 */
function ws_assist_kick_later()
{
    static $kept = false;

    if ($kept || !function_exists('ws_ai_kick')) {
        return;
    }

    $kept = true;

    register_shutdown_function(function () {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');

        // The general job goes on with them as its tick ends.
        if (ws_requests_carry_later(false)) {
            return;
        }

        pg_finish_request();

        if (function_exists('ignore_user_abort')) {
            pg_ignore_user_abort(true);
        }

        ws_ai_kick(WS_AI_BUDGET);
    });
}

/**
 * A record a job reads, for a turn's brief and for read_record. A kind with
 * no tag (a comment, a logged address) is found by no tag lookup: its kind's
 * list gives the name and the fields, to whoever may change it.
 *
 * @param array  $asker
 * @param string $type
 * @param int    $id
 * @return array tag, name, fields, or error
 */
function ws_assist_item_present($asker, $type, $id)
{
    $kind = ws_change_types()[$type] ?? null;

    if (!$kind || ((string) $kind['tag'] !== '')) {
        return ws_ai_record_present($asker, $type, $id);
    }

    foreach (ws_change_allowed($asker, $type, $id) ? ws_assist_sources($asker) : array() as $source) {
        $fields = ((string) $source['type'] === $type) ? $source['fields']($asker, $id) : null;

        if (is_array($fields)) {
            return array('tag' => '<#' . $type . ':' . (int) $id . '>', 'name' => (string) $source['title']($asker, $id), 'fields' => $fields);
        }
    }

    return array('error' => 'There is no such record, or the person who asked may not see it.');
}

/**
 * The start of a job's conversation (from ws_ai_start()): the system
 * prompt, the brief with the memory entries, and the job's limit on
 * changes.
 *
 * @param array $row   ws_ai_requests, with assist_job_id
 * @param array $asker the run's actor
 * @return array ok, error, state
 */
function ws_assist_start($row, $asker, $logs = true)
{
    // A review of the second pair of eyes has its own (assist_second.php).
    if (ws_assist_second_is($row)) {
        return ws_assist_second_start($row, $asker);
    }

    $job = ws_assist_job((int) $row['assist_job_id']);

    if (!$job || ((string) $job['status'] !== 'running')) {
        return array('ok' => false, 'error' => lang('The job is no longer open.'), 'state' => null);
    }

    $config = json_decode((string) $job['config'], true);
    $config = is_array($config) ? $config : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    $keeper = ws_keeper_job_is($job);
    // A run of the Site keeper starts empty: its wake's brief below is all.
    $memory = $keeper ? array('text' => '', 'ids' => array(), 'cut' => false, 'rule' => '', 'left' => 0, 'unlooked' => false, 'held' => '') : ws_assist_memory_given($row, $job, $asker);
    $instruction = (string) ($config['instruction'] ?? '');
    $mends = array();

    // A run that mends what it published is told that alone.
    if ($keeper) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
        $mends = ws_keeper_look_mending($config);
        $instruction = $mends ? ws_keeper_look_mend_brief($mends) : $instruction;
    }

    $proposed = ws_assist_proposed_count((int) $job['id']);
    $changes_max = ws_assist_changes_cap((int) ($config['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT), $proposed);
    $item = ((string) $job['mode'] === 'list') ? ws_assist_request_item($row) : null;
    $brief = ws_assist_brief(ws_person_name($asker['id']), $instruction, $memory, date('Y-m-d'), ws_ai_site_language_name(), ws_ai_language_name());

    // An instruction that asks for a picture or a design on a server that
    // draws none, or names 3D on a site that cannot draw it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    $closed = ws_assist_making_closed_line($job, $instruction);

    if (($closed === '') && ws_canvas_ai_drawing_named($instruction)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
        $closed = ws_assist_drawing_closed_line($job, $instruction);
    }

    $brief .= ($closed !== '') ? "\n\n" . $closed : '';

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest_job.php');
    $brief .= ws_keeper_digest_brief($job, time());

    // What it made before: a run tried again, the second assistant and the
    // next record go on from it.
    $brief .= ws_step_assist_values_brief($config) . ws_assist_made_brief($config);
    $keeper_told = array();

    // What earlier runs left for a person, beside the wake's own brief.
    if ($keeper && !$mends) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
        $brief .= ws_keeper_order_said($job) . ws_keeper_wake_brief($job, $keeper_told) . ws_keeper_waiting_brief(ws_keeper_waiting_titled(ws_keeper_waiting()), (string) $job['node_id'], ws_keeper_waiting_max(pg_config_text(WS_KEEPER_WAITING_ROW)));
    }

    $told = strlen($brief);

    // An answer to its question or a reply on its card: the job's brief and
    // that (assist_answers.php); the proposals waiting may be replaced.
    $follow = ws_assist_followup_brief($row, $job, $asker, $brief);

    if (is_array($follow)) {
        if (!$follow['ok']) {
            return array('ok' => false, 'error' => $follow['error'], 'state' => null);
        }

        $brief = $follow['brief'];
        $item = $follow['item'];
        $changes_max = max(max(0, $changes_max - $proposed), ws_assist_proposed_count((int) $job['id'], 'pending'));
    }

    // Memory is read once a job, by its first request.
    $first = $logs && ($follow === null) && (!$item || ((int) $item['position'] === (int) db_value("SELECT MIN(position) FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND request_id > 0")));

    if ($first && ($memory['ids'] || $memory['left'] || $memory['unlooked'])) {
        ws_assist_log((int) $job['id'], 'memory_read', array('ids' => $memory['ids'], 'cut' => $memory['cut'], 'left' => $memory['left'], 'unlooked' => $memory['unlooked']));
    }

    if ($first && ($memory['held'] !== '')) {
        ws_assist_log((int) $job['id'], 'reads_left', array('held' => $memory['held']));
    }

    // A turn of a list: its record and its fields as they are now, as data,
    // and what is left of the job's changes.
    if (((string) $job['mode'] === 'list') && ($follow === null)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
        $fields = $item ? ws_contact_values_read($row, 'read_record', ws_assist_item_present($asker, (string) $item['record_type'], (int) $item['record_id'])) : array('error' => 'gone');

        if (!empty($fields['error'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

            return array('ok' => false, 'error' => ws_ai_job_record_refusal($asker, (string) ($item['record_type'] ?? ''), (int) ($item['record_id'] ?? 0)), 'state' => null);
        }

        if (!ws_assist_site_outside_allows(ws_assist_site_settings(), (string) $job['assistant'], ws_assist_area_of((string) $item['record_type'], 'read'))) {
            return array('ok' => false, 'error' => lang('Site Settings do not let this record be sent to an outside assistant.'), 'state' => null);
        }

        if ($keeper) {
            // No more of a customer than its own read_record gives.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');
            $fields = ws_keeper_answer($row, 'read_record', array('type' => (string) $item['record_type'], 'id' => (int) $item['record_id']), $fields);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');
        $brief .= "\n\n" . ws_assist_record_brief($keeper ? array('title' => (string) ($fields['name'] ?? '')) + $item : $item, ws_ai_record_text((string) $item['record_type'], $fields))
            . "\n" . ws_ai_record_note((string) $item['record_type'], (int) $item['record_id'], false, array());
        $changes_max = max(0, $changes_max - $proposed);

        if ($logs) {
            ws_assist_log((int) $job['id'], 'record_read', array('record_type' => (string) $item['record_type'], 'record_id' => (int) $item['record_id'], 'title' => (string) $item['title']), (int) $item['id']);
        }
    }

    // The site's own rules for what visitors read; apart from $brief, whose
    // records may be proposed for (content_rules.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $rules = ws_content_rules_start($instruction, 'job');

    // The Site keeper's duty that writes for visitors or customers reads them
    // whatever its words say (site_keeper_articles.php).
    if ($keeper && !$rules) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles.php');
        $rules = ws_keeper_voice_lines(ws_keeper_job_duty($job), ws_keeper_voice());
    }

    $state = array(
        'messages'    => array(
            array('role' => 'system', 'content' => ws_assist_system_prompt($asker, ws_assist_job_readable($row, ws_ai_readable_types($asker)), (bool) $item)),
            array('role' => 'user', 'content' => ($rules ? implode("\n", $rules) . "\n" : '') . $brief . "\n\n" . ws_assist_cap_line($changes_max)),
        ),
        'proposals'   => array('changes' => array()),
        'seen'        => array(),
        'request'     => $instruction,
        'changes_max' => $changes_max,
    );

    if ($keeper) {
        $state['keeper_told'] = $keeper_told;
        $state['keeper_mends'] = $mends;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_run.php');
        $duty = ($logs && !$mends && ($follow === null)) ? ws_keeper_job_duty($job) : null;

        if (ws_keeper_research_starts($job, $duty)) {
            $state['research'] = ws_keeper_research_open($job, $duty);
        }
    }

    if ($rules) {
        $state['content_rules_at'] = -1;
    }

    // Records the author's instruction or a person's answer or reply names
    // may be proposed for without being looked up first; so may the record
    // that started the run and a list's record in hand. One a value or a
    // memory entry names is read first.
    ws_ai_seen_add($state, $instruction . "\n" . (($follow === null) ? '' : ($item ? (string) $item['answer'] : substr($brief, $told))));
    $started = explode(':', (string) ($config['started'] ?? '')) + array('', 0);
    ws_ai_seen_record($state, $started[0], (int) $started[1]);

    if ($item) {
        $state['record'] = (string) $item['record_type'] . ':' . (int) $item['record_id'];
        $state['item'] = (int) $item['id'];
        ws_ai_seen_record($state, (string) $item['record_type'], (int) $item['record_id']);
    }

    return array('ok' => true, 'error' => '', 'state' => $state);
}

/**
 * What a job is told of a call its gate refused (from ws_assist_tool_run()).
 * read_record of a page asks the areas of a page's details and texts; where
 * the page's design is open to the job, read_page reads that same page, so
 * the job is led there. The job's rules say to leave what is outside its
 * permission: this sentence does not say so.
 *
 * @param array  $job
 * @param string $name   the tool that was refused
 * @param string $action read, or the change's
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_assist_refused_told($job, $name, $action, $type, $id)
{
    if (($name === 'read_record') && ($type === 'page') && ($id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

        if (ws_assist_design_reads($job, $id)) {
            // The page tools come by the instruction's words or load_tools,
            // which the Site keeper's job is not given.
            return 'read_record does not read a page in this job, read_page does: call read_page with page_id ' . $id . ' and go on with the job.'
                . (ws_keeper_job_is($job) ? '' : ' If you were not given read_page, load it with load_tools first.');
        }
    }

    return 'Outside the job\'s permission: this ' . (($action === 'read') ? 'record cannot be read' : 'change cannot be proposed') . ' in this job. Leave it and go on.';
}

/**
 * Runs a tool of a job (from ws_ai_tool_run()) behind the gate. A refusal
 * answers the model with the reason and keeps a refused line; the job goes
 * on. null hands search_records back to the shared tool, whose search runs
 * with the actor's rights and the readable kinds the gate also asks, and
 * load_tools, which adds tools of ws_assist_job_tools() alone.
 *
 * @param array  $row
 * @param array  $state by reference
 * @param string $name
 * @param array  $args
 * @return array|null what the model is told
 */
function ws_assist_tool_run($row, &$state, $name, $args)
{
    $job = ws_assist_job((int) $row['assist_job_id']);
    $type = strtolower(trim((string) ($args['type'] ?? '')));
    $id = (int) ($args['id'] ?? 0);

    if (!$job) {
        return array('error' => 'The job is no longer open.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');

    if (((string) $name === 'propose_record') && ws_keeper_job_is($job)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
        $laid = ws_keeper_article_call($job, (string) $name, (array) $args);
        $args = $laid['args'];
        // Told once the record is proposed; a refused call leaves none behind.
        $state['site_fields'] = $laid['left'];
    }

    $keeper_refusal = ws_keeper_job_is($job) ? ws_keeper_call_refused($job, $state, $name, $args) : '';

    if ($keeper_refusal !== '') {
        return array('error' => $keeper_refusal);
    }

    // What it is about to read may be words from outside (outside_words.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    // Its duty's articles by title or by their facts, where their text would take a right away.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
    $articles = pg_user_id_is_keeper($job['actor_id']) ? ws_keeper_after_web_articles($job, $name, (array) $args) : null;

    if ($articles !== null) {
        return $articles;
    }

    $judged = false;
    // A record that does not exist holds no words; it is answered below, never read.
    $missing = ws_outside_words_missing($name, (array) $args);

    if (!$missing && ws_outside_words_tool($name, (array) $args)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');

        // What the Site keeper itself wrote, or only staff did, is not from outside.
        // Which posts a home gives is known once they are read (below).
        $judged = ws_keeper_posts_judged($job, $name);
        // Writing a record's translation tells of the record as opening it does.
        $opens = ($name === 'write_translation') ? 'read_record' : $name;

        if (!$judged && !ws_keeper_own_opened($job, $opens, (array) $args) && !ws_keeper_site_read($job, $opens, $args)) {
            $listed = ws_keeper_after_web_reads($job, $name, (array) $args);
            $article = !$listed && ($opens === 'read_record') && (strtolower(trim((string) ($args['type'] ?? ''))) === 'form');
            ws_outside_words_mark($job, !$listed, $listed && (($args['source'] ?? '') === 'list'), $article ? 'form:' . (int) ($args['id'] ?? 0) : '');
        }
    }

    // A turn of a list works on its record in hand; another is only read.
    // A chain names a record in each step (ws_assist_chain_refusal()).
    $chain = ($name === 'propose_change') && !empty($args['chain']);
    $other = !$chain && isset($state['record']) && ($state['record'] !== $type . ':' . $id);

    if ($other && in_array($name, array('propose_change', 'write_translation', 'ask_question'), true)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'record_type' => $type, 'action' => 'other', 'record_id' => $id));

        return array('error' => 'This turn is about the record <#' . $state['record'] . '> only. Leave other records; each one of the list comes in its own turn.');
    }

    $refused = function ($action, $fields = array()) use ($job, $type, $id, $name) {
        if (ws_keeper_job_is($job) || ws_keeper_rehearsed($job)) {
            ws_keeper_tell_not_done($job, $type, $action, $id, $fields);
        } else {
            ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'record_type' => $type, 'action' => $action, 'record_id' => $id) + ws_assist_held($job, $type, $action, $id, $fields));
        }

        return array('error' => ws_assist_refused_told($job, $name, $action, $type, $id));
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $reads = ws_assist_told_reads($name, (array) $args, ($name === 'search_records') ? array_keys(ws_ai_readable_types(ws_ai_viewer((int) $job['actor_id']))) : array());
    ws_assist_told_keep($job, $reads);

    if ($reads) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');
        ws_assist_memory_note((int) $job['id'], ws_assist_reads_of($reads, ws_ai_answer_place($row)));
    }

    if (in_array($name, ws_assist_making_names(), true)) {
        return ws_assist_making_run($row, $state, $job, $name, $args);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    if (isset(ws_assist_design_tool_kinds()[$name])) {
        return ws_assist_design_run($row, $state, $job, $name, $args);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_live.php');

    if (in_array($name, ws_assist_live_names(), true)) {
        return ws_assist_live_run($row, $state, $job, $name, $args);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');

    if (in_array($name, ws_assist_work_names(), true)) {
        return ws_assist_work_run($row, $state, $job, $name, $args);
    }

    if ($name === 'propose_bulk_change') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');

        return ws_assist_bulk_run($row, $state, $job, $args);
    }

    switch ($name) {
        case 'search_records':
            return (($type === 'all') || (ws_assist_gate($job, $type, 'read', 0) !== 'off')) ? null : $refused('read');

        case 'read_record':
            if (ws_assist_gate($job, $type, 'read', $id) === 'off') {
                return $refused('read');
            }

            if ($missing) {
                return array('error' => ws_outside_words_missing_said($job, $name, (array) $args));
            }

            // A page's or a record's texts, where translations are not off.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
            $present = ws_assist_tr_read(ws_ai_money_record($type, ws_assist_item_present(ws_ai_asker($row), $type, $id)), $job, $type, $id);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
            $present = ws_keeper_words_read($present, $job, $type, $id);

            if (in_array($type, array('order', 'erp_quote'), true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_order.php');
                $present = ws_change_order_now_added($present, ws_ai_viewer((int) $job['actor_id']), $type, $id, (array) (ws_ai_app()['scopes'] ?? array()));
            }

            if (empty($present['error'])) {
                ws_ai_seen_record($state, $type, $id);
                // In a list another record read is no item of the job.
                $item = $other ? 0 : (isset($state['item']) ? (int) $state['item'] : ws_assist_item($job, $type, $id, (string) $present['name']));
                ws_assist_log((int) $job['id'], 'record_read', array('record_type' => $type, 'record_id' => $id, 'title' => (string) $present['name']), $item);
            }

            // A job has neither read_site nor read_module.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');

            return ws_ai_record_noted($present, $type, $id, array());

        case 'propose_change':
            if ($chain) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
                $refusal = ws_assist_chain_refusal($job, $state, $args);

                if ($refusal !== '') {
                    return array('error' => $refusal);
                }

                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
                $args = ws_assist_picture_args($row, $state, $job, $args);

                return isset($args['error']) ? $args : ws_assist_picture_within((int) $job['id'], function () use ($row, &$state, $args) {
                    return ws_ai_propose_chain($row, $state, $args);
                });
            }

            $refusal = function_exists('ws_assist_tr_propose_refusal') ? ws_assist_tr_propose_refusal($type, !empty($state['tr_writing'])) : '';

            if ($refusal !== '') {
                return array('error' => $refusal);
            }

            $action = strtolower(trim((string) ($args['action'] ?? 'update')));

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
            $fields = ws_ai_fields_sent($args);

            if ($fields === null) {
                return array('error' => 'fields is a JSON object of field => value.');
            }

            // A Site keeper's run that knows words from outside takes nothing
            // away from visitors; ws_keeper_rows_kept() asks once more.
            if (pg_user_id_is_keeper($job['actor_id'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');

                if (ws_keeper_away_refused($job, $type, $action, $id, $fields)) {
                    ws_keeper_away_told($job, $type, $action, $id);

                    return array('error' => 'Refused: this run read words from outside the team, so it does not propose to delete, unpublish, switch off or move away what visitors see. Name it in your answer instead, and go on.');
                }
            }

            // Every field of the call is held to the job's permission.
            $fields = array_values(array_filter(array_map('strval', array_keys($fields)), 'strlen'));
            $may = function ($fields) use ($job, $type, $action, $id) {
                return in_array(ws_assist_gate($job, $type, $action, $id, $fields), array('propose', 'apply'), true);
            };

            if (!$may($fields)) {
                $refusal = $refused($action, $fields);
                $outside = array_filter($fields, function ($field) use ($may) {
                    return !$may(array($field));
                });

                if ($outside && (count($outside) < count($fields))) {
                    $refusal['error'] .= ' It is so for these fields: ' . implode(', ', $outside) . '. The others may be proposed: send them again in one call without these.';
                }

                return $refusal;
            }

            // A picture it made or chose, by the job's own id (assist_picture.php).
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
            $args = ws_assist_picture_args($row, $state, $job, $args);

            if (isset($args['error'])) {
                return $args;
            }

            // A trial keeps it as a trial proposal, never applied (assist_trial.php).
            if (!empty($job['trial'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

                return ws_assist_trial_propose($row, $state, $job, $args);
            }

            $key = ws_assist_change_key((array) ($state['proposals']['changes'] ?? array()), $args, (string) ($state['new_last'][$type] ?? ''));
            $over = ws_assist_change_refusal(ws_assist_design_counted($state), $key, (int) ($state['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT));

            if ($over !== '') {
                if (empty($state['limit_logged'])) {
                    $state['limit_logged'] = 1;
                    ws_assist_log((int) $job['id'], 'stopped', array('why' => 'changes'));
                }

                return array('error' => $over);
            }

            $proposed = ws_assist_picture_within((int) $job['id'], function () use ($row, &$state, $args) {
                return ws_ai_propose_change($row, $state, $args);
            });
            $rule = trim(mb_substr((string) ($args['rule'] ?? ''), 0, WS_ASSIST_RULE_MAX));

            // The rule it followed is shown in the proposal's drawer (assist_diff.php).
            if (!empty($proposed['ok']) && ($rule !== '')) {
                ws_assist_log((int) $job['id'], 'rule', array('record_type' => $type, 'record_id' => $id, 'rule' => $rule), isset($state['item']) ? (int) $state['item'] : 0);
            }

            return $proposed;

        case 'write_translation':
            $tr = ws_assist_tr_tool_args($args, ws_assist_tr_languages());

            if (isset($tr['error'])) {
                return array('error' => $tr['error']);
            }

            // Texts of the same language given in several calls add up.
            $before = $state['proposals']['changes'][$tr['type'] . ':update:' . $id]['fields'][$tr['field']] ?? null;
            $tr['value'] = is_array($before) ? array_replace($before, (array) $tr['value']) : $tr['value'];

            // Then as propose_change of the translation kind; the turn's
            // record (its page or record) was checked above.
            $record = $state['record'] ?? null;

            if ($record !== null) {
                $state['record'] = $tr['type'] . ':' . $id;
            }

            $state['tr_writing'] = 1;
            $proposed = ws_assist_tool_run($row, $state, 'propose_change', $tr);
            unset($state['tr_writing']);

            if ($record !== null) {
                $state['record'] = $record;
            }

            return $proposed;

        case 'propose_page_text':
            $page = (int) ($args['page'] ?? 0);

            // A turn of a list works on its page in hand only.
            if (isset($state['record']) && ($state['record'] !== 'page:' . $page)) {
                ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'record_type' => 'page', 'action' => 'other', 'record_id' => $page));

                return array('error' => 'This turn is about the record <#' . $state['record'] . '> only. Leave other records; each one of the list comes in its own turn.');
            }

            $pt = ws_assist_pt_tool_args($args, $job);

            if (isset($pt['error'])) {
                return array('error' => $pt['error']);
            }

            // Then as propose_change of the page text kind.
            $record = $state['record'] ?? null;

            if ($record !== null) {
                $state['record'] = 'page_text:' . $page;
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
            $proposed = ws_keeper_words_within($job, array($page), function () use ($row, &$state, $pt) {
                return ws_assist_tool_run($row, $state, 'propose_change', $pt);
            });

            if ($record !== null) {
                $state['record'] = $record;
            }

            return $proposed;

        case 'ask_question':
            // A trial counts its question and asks nobody (assist_trial.php).
            if (!empty($job['trial'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

                return ws_assist_trial_held($job, $name, $args);
            }

            if (ws_assist_gate($job, $type, 'read', $id) === 'off') {
                return $refused('read');
            }

            $ref = ws_assist_record_ref(ws_ai_viewer((int) $job['actor_id']), $type, $id);
            $question = ws_assist_question_input($args['question'] ?? '', $args['choices'] ?? array());

            if (!$ref || ($question['text'] === '')) {
                return array('error' => $ref ? 'Write the question.' : 'There is no such record.');
            }

            $item = ws_assist_item($job, $type, $id, (string) $ref['label'], 'question');

            db_q("UPDATE ws_assist_items SET question = ? WHERE id = ?", array((string) json_encode($question, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $item));
            ws_assist_log((int) $job['id'], 'question', array('record_type' => $type, 'record_id' => $id), $item);

            return array('ok' => true, 'note' => 'Asked; a person answers it later. Propose nothing for this record; go on with the others, then call answer.');

        case 'read_outside_source': return ws_assist_outside_run($job, $state, $args);

        case 'note_for_next_time':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

            return empty($job['trial']) ? ws_assist_notes_run($job, $args) : ws_assist_trial_held($job, $name, $args);

        case 'keeper_note':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');

            return empty($job['trial']) ? ws_keeper_note_run($job, $args, time()) : ws_assist_trial_held($job, $name, $args);

        case 'hand_over':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_hand_over.php');

            return empty($job['trial']) ? ws_keeper_hand_over_run($job, $args, time()) : ws_assist_trial_held($job, $name, $args);

        case 'name_stuck_cause':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');

            return empty($job['trial']) ? ws_mend_cause_run($job, $args, time()) : ws_assist_trial_held($job, $name, $args);

        case 'set_wake':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

            return empty($job['trial']) ? ws_site_keeper_wake_run($job, $args, time()) : ws_assist_trial_held($job, $name, $args);

        case 'propose_rhythm':
            $asked = ws_keeper_rhythm_args($job, $args);

            if (isset($asked['error'])) {
                return $asked;
            }

            // As propose_change of the run's own duty, whatever record of a
            // list its turn is about.
            $record = $state['record'] ?? null;

            if ($record !== null) {
                $state['record'] = 'keeper_rhythm:' . $asked['id'];
            }

            ws_ai_seen_record($state, 'keeper_rhythm', $asked['id']);
            $proposed = ws_assist_tool_run($row, $state, 'propose_change', $asked);

            if ($record !== null) {
                $state['record'] = $record;
            }

            return $proposed;

        case 'propose_form': return ws_assist_fn_tool_run($row, $state, $args);

        case 'propose_record': case 'mark_checks': return ws_assist_rn_tool_run($row, $state, $name, $args);

        case 'propose_page': return ws_assist_pn_tool_run($row, $state, $args);

        case 'load_tools': return null;

        case 'read_memory':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory.php');
            $actor = ws_ai_asker($row, ws_ai_viewer((int) $job['actor_id']));
            $read = ws_assistant_memory_run($actor, ws_assistant_memory_place($row, $actor), $args);

            if (isset($read['id'])) {
                ws_assist_log((int) $job['id'], 'memory_read', array('ids' => array((int) $read['id']), 'cut' => false));
            }

            return $read;

        case 'read_file': case 'view_image': case 'read_module': case 'read_report': case 'read_site': case 'read_watch': case 'read_stuck_pages': case 'find_post_homes': case 'read_posts': case 'read_page_as_visitor':
        case 'read_flow': case 'read_flow_runs': case 'list_mail': case 'read_mail_conversation': case 'search_messages':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');

            try {
                $read = ws_assist_reading_run($row, $state, $job, $name, $args, $missing);
            } finally {
                // Set for this one reading (ws_keeper_site_read()).
                $narrowed = (pg_site_content_narrow() !== null);

                if ($narrowed) {
                    pg_site_content_narrow(null);
                }
            }

            // Before the assistant has them: one of another hand is told by its number.
            if ($judged && empty($read['error'])) {
                $given = ws_keeper_posts_given($read, $state['posts_read'] ?? null);

                if ($given === null) {
                    ws_outside_words_mark($job);
                }

                $read = $given ?? $read;
            }

            unset($state['posts_read']);

            // Whose texts a read of the translations gave is known now; a run of the
            // Site keeper that is asked it is marked there (ws_keeper_whose_words_given()).
            if (($name === 'read_module') && !ws_outside_words_tool($name, $args) && ws_outside_words_given($name, $args, $read)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');

                if (!ws_keeper_job_is($job) || !ws_keeper_words_asked($job)) {
                    ws_outside_words_mark($job);
                }
            }

            return ($narrowed && empty($read['error'])) ? array('listed' => WS_KEEPER_SITE_LISTED) + (array) $read : $read;
    }

    return array('error' => 'There is no tool named ' . $name . ' in this job.');
}

/**
 * The changes of an answer checked as ws_changes_input() checks them, a
 * batch of WS_CHANGES_PER_ANSWER at a time: a job's limit is its own.
 *
 * @param array $changes as ws_ai_deliver() hands them over
 * @param array $row     the request
 * @return array ok, error, rows
 */
function ws_assist_changes_input($changes, $row)
{
    $rows = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
    $job = ws_assist_job((int) ($row['assist_job_id'] ?? 0));

    $chains = array_filter((array) $changes, function ($change) {
        return isset($change['chain']);
    });

    // The steps of a chain count, so it is a batch of its own.
    foreach (array_merge(array_chunk($chains, 1), array_chunk(array_diff_key((array) $changes, $chains), WS_CHANGES_PER_ANSWER)) as $batch) {
        $checked = ws_assist_picture_within((int) ($row['assist_job_id'] ?? 0), function () use ($batch, $row, $job) {
            return ws_keeper_words_within($job, ws_keeper_words_pages($batch), function () use ($batch, $row) {
                return ws_changes_input($batch, (int) $row['requested_by'], (int) $row['channel_id']);
            });
        });

        if (!$checked['ok']) {
            return $checked;
        }

        $rows = array_merge($rows, $checked['rows']);
    }

    return array('ok' => true, 'error' => '', 'rows' => $rows);
}

/**
 * A job's answer once it is known what became of its changes: how many were
 * applied before the assistant's own words; the count alone while others
 * wait; words that say it is done while nothing was applied give way to what
 * is true. Pure but for lang().
 *
 * @param string $text
 * @param int    $changes the answer's changes
 * @param int    $applied those written at once
 * @param bool   $claims  the words say that something was changed
 * @return string
 */
function ws_assist_answer_words($text, $changes, $applied, $claims)
{
    if (((int) $applied > 0) && ((int) $applied < (int) $changes)) {
        return lang(array('string' => 'Applied {var:1} of {var:2} changes; the rest is on the work card.', 'vars' => array((int) $applied, (int) $changes)));
    }

    if ((int) $applied > 0) {
        return trim(lang(array('string' => 'Applied {var:1} change{suffix:1}.', 'vars' => (int) $applied, 'suffix' => ((int) $applied === 1) ? '' : 's')) . ' ' . $text);
    }

    return (((int) $changes > 0) && $claims) ? lang('The changes are proposed on the work card; nothing is changed until they are applied.') : (string) $text;
}

/**
 * A job's request was answered (from ws_ai_deliver()): the answer is kept,
 * each proposal becomes its record's item, and the job waits for the
 * decisions or ends. Nothing is posted: the proposals wait on the card.
 *
 * @param array  $row    the request
 * @param string $text
 * @param int    $logged its changes up to this one were logged as they were
 *                       written (the job's route, api_assist_jobs.php)
 */
function ws_assist_answered($row, $text, $logged = 0)
{
    $job = ws_assist_job((int) $row['assist_job_id']);

    if (!$job || ((string) $job['status'] !== 'running')) {
        // Stopped while it worked: what it brought after a refusal goes with
        // it all the same.
        if ($job && ((string) $job['status'] === 'stopped')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
            ws_assist_decide_refused_aside($job);
        }

        return;
    }

    // A review's lines are its verdicts (assist_second.php).
    if (ws_assist_second_answered($row, (string) $text)) {
        return;
    }

    // With a second pair of eyes nothing is applied before it looked.
    $second = (ws_assist_job_settings($job)['second']['assistant'] !== '');

    ws_assist_answer_summary($row, $job, $text);

    $actor = ws_ai_viewer((int) $job['actor_id']);
    $told = ((int) $logged > 0);

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND request_id = '" . (int) $row['id'] . "' AND id > '" . (int) $logged . "' ORDER BY id") as $change) {
        // Decided after the answer was written (assist_tools_api.php).
        $told = false;
        // A translation is an item of its page or record.
        $item_type = ws_assist_item_type((string) $change['record_type']);
        $ref = $actor ? ws_assist_record_ref($actor, $item_type, (int) $change['record_id']) : null;
        $item = ws_assist_item($job, $item_type, (int) $change['record_id'], $ref ? (string) $ref['label'] : '', 'proposed');
        ws_assist_log((int) $job['id'], 'proposed', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'], 'record_id' => (int) $change['record_id']), $item);

        // Where the box's area applies, the change is written now.
        if ($actor && !$second) {
            ws_assist_apply_at_once($job, $actor, $change, $item);
        }
    }

    // What the request cost goes onto its record and the job.
    ws_assist_request_tokens($row);

    // An answer or a reply on the card: its proposals replace the ones
    // waiting for the same records (assist_answers.php).
    ws_assist_replace_older($job, $row);

    // The job's sentence says what became of its changes (assist_words.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
    ws_assist_words_kept($row, (string) preg_replace('/^<@user:[0-9]+>\s*/', '', (string) $text), $told);

    if ($second) {
        ws_assist_second_ask(ws_assist_job((int) $job['id']), $row);
    }

    // What the Site keeper may not write before the second check read it.
    if (pg_user_id_is_keeper($job['actor_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
        ws_keeper_second_ask(ws_assist_job((int) $job['id']), $row);
    }

    if (ws_assist_followup_answered($row, $job, (string) preg_replace('/^<@user:[0-9]+>\s*/', '', (string) $text))) {
        return;
    }

    // A list's record is done; the job goes on with the next.
    $item = ((string) $job['mode'] === 'list') ? ws_assist_request_item($row) : null;

    if ($item) {
        // Moved on before its finish was cut: not a second time.
        if (ws_assist_finishing()) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');

            if (ws_assist_finish_moved($row)) {
                return;
            }
        }

        ws_assist_item_done($item, 'nothing', ws_assist_two_sentences((string) preg_replace('/^<@user:[0-9]+>\s*/', '', (string) $text)));
        ws_assist_job_advance((int) $job['id']);
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest_job.php');
    ws_keeper_digest_answered($job, $row, (string) $text, time());
    ws_assist_job_settle((int) $job['id']);
}

/**
 * Why a job was cut before it was done, as its card says it; '' for one that
 * was not. Pure but for lang().
 *
 * @param array $job ws_assist_jobs (log)
 * @return string
 */
function ws_assist_stopped_said($job)
{
    $log = ws_assist_log_lines((string) ($job['log'] ?? ''));

    return in_array('stopped', array_column($log, 'kind'), true) ? ws_assist_card_stop_reason($log) : '';
}

/**
 * The words of an answer as the job's summary; an answer or a reply on the
 * card leaves the summary. Of a running job only, and no review's.
 *
 * @param array      $row the request
 * @param array|null $job
 * @param string     $text
 */
function ws_assist_answer_summary($row, $job, $text)
{
    if (!$job || ((string) $job['status'] !== 'running') || ws_assist_second_is($row)) {
        return;
    }

    db_q("UPDATE ws_assist_jobs SET summary = IF(? > 0, summary, ?), updated_at = ? WHERE id = ?",
        array((int) $row['message_id'], mb_substr((string) preg_replace('/^<@user:[0-9]+>\s*/', '', (string) $text), 0, WS_ASSIST_ANSWER_MAX), time(), (int) $job['id']));
}

/**
 * The finish of an outside assistant's answer that runs in this request
 * (assist_finish.php), null for none.
 *
 * @param array|bool|null $set false ends it
 * @return array|null request, job, since, again, mark
 */
function ws_assist_finishing($set = null)
{
    static $now = null;

    if ($set !== null) {
        $now = is_array($set) ? $set : null;
    }

    return $now;
}

/**
 * The changes of a job whose write was cut half way (assist_finish.php) and
 * that no person has approved since. The mark is the job's log line: it ends
 * with the first approval after it, or with a press that left the change
 * waiting for another. Pure.
 *
 * @param array $job ws_assist_jobs, with its log
 * @return array change id => true, a page design as a negative id
 */
function ws_assist_cut_ids($job)
{
    $out = array();

    if (strpos((string) ($job['log'] ?? ''), '"why":"cut"') === false) {
        return $out;
    }

    foreach (ws_assist_log_lines((string) $job['log']) as $line) {
        $kind = (string) $line['kind'];
        $id = (int) ($line['values']['change'] ?? 0);

        if (($kind === 'not_applied') && ((string) ($line['values']['why'] ?? '') === 'cut')) {
            $out[$id] = true;
        } elseif (($kind === 'approved') || (($kind === 'not_applied') && !empty($line['values']['waits']))) {
            unset($out[$id]);
        }
    }

    return $out;
}

/** What the job's log and its card say of a change whose write was cut. */
function ws_assist_cut_says()
{
    return lang('the work was cut off while it was being written, so check what stands there first');
}

/**
 * Whether the write of a change was cut half way: a person decides it, and
 * the job never applies it by itself (ws_assist_cut_ids()). Pure.
 *
 * @param array $job       ws_assist_jobs, with its log
 * @param int   $change_id a page design as a negative id
 * @return bool
 */
function ws_assist_cut_once($job, $change_id)
{
    return isset(ws_assist_cut_ids($job)[(int) $change_id]);
}

/**
 * Whether a request of the job is open, or the finish of an answer is still
 * to be run by another process than this one: the job moves on after it.
 *
 * @param int $job_id
 * @return bool
 */
function ws_assist_job_at_work($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_looks.php');

    return (bool) db_value("SELECT id FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job_id . "' AND (status IN ('queued', 'sent', 'running')
        OR (id <> '" . (int) (ws_assist_finishing()['request'] ?? 0) . "' AND " . ws_assist_finishes_where(time()) . ")) LIMIT 1");
}

/**
 * Whether a job is applying its own changes in this request: a change it
 * applies is logged as decided, and the job is moved on once all of them
 * are, not after each one.
 *
 * @param bool|null $set
 * @return bool
 */
function ws_assist_applying($set = null)
{
    static $on = false;

    if ($set !== null) {
        $on = (bool) $set;
    }

    return $on;
}

/**
 * The names of the fields a change writes. Pure.
 *
 * @param array $change ws_ai_changes (fields as JSON)
 * @return string[]
 */
function ws_assist_change_fields($change)
{
    $fields = json_decode((string) ($change['fields'] ?? ''), true);
    $names = array();

    foreach (is_array($fields) ? $fields : array() as $field) {
        $names[] = (string) ($field['name'] ?? '');
    }

    return $names;
}

/**
 * A change the gate lets the job apply is written at once, in the name of
 * the person the flow runs for, with every check of a person's approval
 * (ws_change_apply_check()) and its journal line (applied_by_kind
 * 'assist'), so it may be undone for 7 days. A refusal or a failed write
 * leaves it proposed or not applied, its reason in the log.
 *
 * @param array $job    ws_assist_jobs
 * @param array $actor  the person the flow runs for
 * @param array $change ws_ai_changes, pending
 * @param int   $item   its record's item
 * @return bool whether it was applied
 */
function ws_assist_apply_at_once($job, $actor, $change, $item)
{
    // A chain always asks the person.
    if ((int) ($change['chain_id'] ?? 0) > 0) {
        return false;
    }

    // A job the second pair of eyes did itself waits for a person
    // (assist_second.php).
    $config = json_decode((string) ($job['config'] ?? ''), true);

    $held = ws_assist_pn_held_why($job, $change);

    if ($held !== '') {
        ws_assist_log((int) $job['id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'], 'record_id' => (int) $change['record_id'], 'why' => $held), $item);

        return false;
    }

    // The Site keeper was paused or its run cut before this write: it waits
    // for a person, and the log says so of one that would have been applied.
    // A paused keeper has no rights left to ask the gate with. Used up tokens
    // alone do not hold what is ready to be written: that costs none.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_step_room.php');
    $stop = ws_keeper_job_stop($job, null, time());
    $short = ($stop === '') ? ws_keeper_check_stop($job, time()) : '';
    $holds = false;

    if (($stop !== '') || ($short !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
        // Too little for one more question of the check holds only what waits
        // for it; the question about one source's news looks for itself.
        $holds = ($stop !== '') ? ws_keeper_stop_holds($job, $change, $stop, time()) : (ws_keeper_apply_why($job, $change, time()) === 'second_waits');
        $stop = $stop ?: $short;
    }

    if ($holds) {
        $level = ($stop === 'paused') ? ws_assist_area_level(ws_assist_job_settings($job)['areas'], (string) $change['record_type'], (string) $change['action'])
            : ws_assist_gate($job, (string) $change['record_type'], (string) $change['action'], (int) $change['record_id'], ws_assist_change_fields($change));

        if ($level === 'apply') {
            ws_assist_log((int) $job['id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'], 'record_id' => (int) $change['record_id'], 'why' => $stop), $item);
        }

        return false;
    }

    if (ws_assist_second_did_job($config) || !ws_agent_undo_ready() || ((string) $change['status'] !== 'pending') || ws_change_deletes_upload($change) || ws_change_takes_canvas($change)) {
        return false;
    }

    // Cut in the middle of this write before: a person decides.
    if (ws_assist_cut_once($job, (int) $change['id'])) {
        return false;
    }

    if (ws_assist_finishing()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');

        if (!ws_assist_finish_takes((int) $change['id'])) {
            return false;
        }
    }

    // The Site keeper's has a guard of its own before the write.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
        $applied = ws_keeper_apply($job, $actor, $change, $item);
        ws_keeper_older_aside($change);

        return $applied;
    }

    if ((ws_assist_gate($job, (string) $change['record_type'], (string) $change['action'], (int) $change['record_id'], ws_assist_change_fields($change)) !== 'apply')) {
        return false;
    }

    ws_assist_applying(true);
    $done = ws_change_apply($actor, (int) $change['id'], 'assist');
    ws_assist_applying(false);

    if (!$done['ok']) {
        ws_assist_log((int) $job['id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'],
            'record_id' => (int) $change['record_id'], 'error' => mb_substr((string) $done['error'], 0, 255)), $item);
    }

    return (bool) $done['ok'];
}

/**
 * A job's request answered (from ws_ai_deliver()): its proposals are kept
 * under the work card's message, so today's decision routes and their
 * checks act on them; the request is answered with the card as its reply,
 * and the job goes on.
 *
 * @param array  $row     the request
 * @param string $text    the answer
 * @param array  $rows    the changes, checked (ws_assist_changes_input()), and
 *                         the scheduled actions it drafted (ws_ai_flow_rows())
 * @param array  $channel the report channel
 * @param array[] $pages  the page designs, checked (ws_ai_pages_check())
 * @return array ok, error
 */
function ws_assist_deliver($row, $text, $rows, $channel, $pages = array())
{
    $job = ws_assist_job((int) $row['assist_job_id']);
    $card = $job ? (int) $job['message_id'] : 0;

    // The second pair of eyes writes no change. Of the Site keeper's second
    // try the site makes the proposal, in the place of the first one.
    $instead = 0;

    if (ws_assist_second_is($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try.php');
        $try = $job && ws_keeper_try_is($row);
        $rows = $try ? ws_keeper_try_rows($job, $text) : array();
        $instead = $try ? ws_keeper_try_change($job) : 0;
    }

    // The Site keeper adds no second proposal of what waits already.
    if ($job && pg_user_id_is_keeper($job['actor_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
        $rows = ws_keeper_rows_kept($job, $rows, $instead);

        // Its changes name the card they stand on.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');
        $card = ($rows || $pages) ? ws_keeper_card_post((int) $job['id']) : $card;
        $job['message_id'] = $card;
    }

    ws_changes_store($row, $card, $rows);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    ws_assist_design_keep($row, $job, $pages, $text, $channel);

    db("UPDATE ws_ai_requests SET status = 'answered', reply_message_id = '" . $card . "',
            answered_at = '" . time() . "', error = '', ai_state = NULL
        WHERE id = '" . (int) $row['id'] . "'");

    ws_ai_log(ws_ai_log_answered($channel));
    ws_assist_answered($row, $text);
    ws_message_touch($card);

    return array('ok' => true, 'error' => '');
}

/**
 * A job's request failed (from ws_ai_finish_fail()): the reason is kept and
 * the job ends.
 *
 * @param array  $row
 * @param string $reason
 */
function ws_assist_request_failed($row, $reason)
{
    $job = ws_assist_job((int) $row['assist_job_id']);

    if (!$job || ((string) $job['status'] !== 'running')) {
        return;
    }

    // An answer or a reply on the card fails alone (assist_answers.php), and
    // so does a review of the second pair of eyes (assist_second.php).
    if (ws_assist_followup_failed($row, $job, (string) $reason) || ws_assist_second_failed($row, (string) $reason)) {
        return;
    }

    $item = ((string) $job['mode'] === 'list') ? ws_assist_request_item($row) : null;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');

    ws_assist_request_tokens($row);

    // Refused for its tokens (a model assistant's month, Pinegrap AI's day):
    // the job is left unfinished rather than failed, a list's records left
    // for the next run.
    // Claude's tokens are its routine's, counted by no allowance of the site.
    $model = (strpos((string) $row['agent'], 'model:') === 0) ? ws_model_agent_row(ws_model_agent_id_of($row['agent'])) : null;
    $ai = ((string) $row['agent'] === 'ai');
    $refusal = ($model && function_exists('ws_agent_token_refusal')) ? ws_agent_token_refusal($model) : '';
    $spent = ws_assist_tokens_spent($refusal, $ai && function_exists('pg_ai_quota') ? pg_ai_quota() : null, time())
        || ($ai && !pg_user_id_is_keeper($job['actor_id']) && ws_assist_site_ai_spent());

    if ($spent && $ai && pg_user_id_is_keeper($job['actor_id'])) {
        // Its extra allowance goes on past the licence's day.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gateway.php');
        $spent = !ws_keeper_extra_lasts();
    }

    // A run the keeper's pause or its ceiling ended did not fail: the stop is
    // its reason. The paused keeper is no asker any more, so the request says
    // that somebody left the workspace.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $cut = (!$item && !$spent) ? ws_keeper_job_stop($job, null, time()) : '';

    // Its last turn may end without words: its turns are the reason then.
    if (($cut === '') && !$item && !$spent && pg_user_id_is_keeper($job['actor_id'] ?? 0) && ((ws_keeper_job_cut($job['id'])['why'] ?? '') === 'steps')) {
        $cut = 'steps';
    }

    $late = in_array('stopped', array_column(ws_assist_log_lines((string) $job['log']), 'kind'), true);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_silent.php');
    $server = !$spent && in_array($cut, array('', 'time'), true) && ws_keeper_server_cut($row, (array) ws_assist_job((int) $job['id']), (string) $reason, $late || ($cut === 'time'));
    $reason = ($cut !== '') ? ws_keeper_cut_said(ws_keeper_job_cut($job['id'])) : (string) $reason;

    if ($server) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
        $reason = ws_assist_told_kind_said('server');
    }

    // A list keeps a record's reason on its item; the job's error is the
    // last request's once every record failed.
    if (!$item) {
        db("UPDATE ws_assist_jobs SET error = '" . e(ws_fail_short($reason)) . "' WHERE id = '" . (int) $job['id'] . "'");
    }

    if ($cut === '') {
        ws_assist_log((int) $job['id'], 'failed', array('error' => ws_fail_short($reason)), $item ? (int) $item['id'] : 0);
    }

    // The kind of the failure, for whoever is not told the reason itself.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $failed_by = $server ? 'server' : ws_assist_told_kind($reason, $spent || $late, array(ws_ai_loop_sentence('unreachable'), lang('Pinegrap AI did not answer in time.'), ws_ai_premium_sentence()),
        array(lang('The record is gone, or the person who runs the flow may not read it.'), lang('Site Settings do not let this record be sent to an outside assistant.'),
            lang('Not everyone who reads this channel may see the record, so the job did not read it. The flow can report in the record\'s own channel or to a person.')));
    ws_assist_config_change((int) $job['id'], function ($config) use ($failed_by) {
        return array('failed_by' => $failed_by) + $config;
    });

    if (!$item) {
        if ($spent) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
            ws_assist_log((int) $job['id'], 'stopped', ws_keeper_cut_line($job, array('why' => 'tokens')));
        }

        ws_assist_job_settle((int) $job['id']);
        return;
    }

    // A list's record fails and the job goes on, unless the tokens or the
    // time stopped it: then this record waits for the next run too.
    $stopped = $spent || in_array('stopped', array_column(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")), 'kind'), true);

    ws_assist_item_done($item, $stopped ? 'left' : 'failed', ws_fail_short($reason, 500));

    if ($spent) {
        ws_assist_job_stop(ws_assist_job((int) $job['id']), 'tokens');
    }

    ws_assist_job_advance((int) $job['id']);
}

/**
 * A change of a job was decided, went stale or failed (from changes.php):
 * the job is told, and ends once none waits.
 *
 * @param array $change ws_ai_changes row
 */
function ws_assist_job_changed($change)
{
    $job_id = (int) ($change['assist_job_id'] ?? 0);

    if (($job_id <= 0) || !ws_assist_ready()) {
        return;
    }

    $row = db_item("SELECT status, action, IF(action = 'bulk', snapshot, '') AS snapshot FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'");
    $status = (string) ($row['status'] ?? '');
    ws_assist_log($job_id, 'decided', array('change' => (int) $change['id'], 'status' => $status) + ((is_array($row) && ws_assist_bulk_wrote_nothing($row)) ? array('nothing' => 1) : array()));

    // A change the job applied itself: the answer moves the job on.
    if (!ws_assist_applying()) {
        ws_assist_job_settle($job_id);
    }
}

/**
 * Moves a job on from what it has: a request still open waits; changes
 * still pending make it wait for them until its deadline; otherwise it ends
 * with its outcome, counts and items, and the box leaves on it.
 *
 * @param int $job_id
 * @return bool whether the box settled now
 */
function ws_assist_job_settle($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
    ws_assist_words_renew($job_id);
    $job = ws_assist_job($job_id);

    if (!$job) {
        return false;
    }

    // The people its box names read no longer that it waits for them.
    $chosen = (ws_assist_job_settings($job)['deciders']['kind'] === 'chosen');

    if ($chosen) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_told.php');
        ws_assist_deciders_settled($job);
    }

    if (in_array((string) $job['status'], array('done', 'failed', 'stopped'), true)) {
        return ws_assist_step_settle($job);
    }

    // A queued job has nothing to settle until it begins.
    if ((string) $job['status'] === 'queued') {
        return false;
    }

    if (ws_assist_job_at_work($job['id'])) {
        return false;
    }

    // What the Site keeper's run published is opened as a visitor first.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

        if (ws_keeper_look_after($job)) {
            return false;
        }

        $job = ws_assist_job($job_id);
    }

    // "Apply none": a proposal made after a refusal falls with it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    ws_assist_decide_refused_aside($job);

    // The job's own request decides whether it failed; an answer or a reply
    // on the card (a message of its own) does not.
    $request = db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND message_id = '0'
        AND note_text NOT LIKE '" . e(WS_ASSIST_SECOND_MARK) . "%' ORDER BY id DESC LIMIT 1");
    $status = is_array($request) ? (string) $request['status'] : 'failed';

    // A run of the Site keeper that a ceiling cut is gone on with.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_carry_on.php');
        ws_keeper_carry_on($job, $status === 'answered', time());
    }

    $items = (array) db_items("SELECT * FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' ORDER BY position");
    $list = ((string) $job['mode'] === 'list');

    // A list with records still to hand over goes on with them.
    if ($list && in_array('queued', array_column($items, 'status'), true)) {
        return ((string) $job['status'] === 'running') ? ws_assist_job_advance((int) $job['id']) : false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $changes = ws_assist_changes_weighed(array_merge((array) db_items("SELECT id, record_type, record_id, status FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "'"),
        ws_assist_design_rows(array((int) $job['id']))));
    $counts = ws_assist_counts($items, $changes);
    // The item of a bulk change that wrote nothing is not an applied one.
    $changes = array_map(function ($change) {
        return empty($change['nothing']) ? $change : array('status' => 'nothing') + $change;
    }, $changes);
    $now = time();

    // Proposals pending, or questions open while the decision time runs
    // (answered on the card, assist_answers.php), keep the job waiting.
    if (ws_assist_job_holds($counts['pending'], $counts['questions'], (int) $job['decide_until'], $now)) {
        if ((string) $job['status'] === 'running') {
            $config = json_decode((string) $job['config'], true);
            // A further turn keeps the deadline the job waits for.
            $until = ((int) $job['decide_until'] > 0) ? (int) $job['decide_until'] : $now + (int) ($config['closes_in'] ?? WS_ASSIST_CLOSES_DEFAULT) * 3600;

            $line = ws_assist_log_line(array('t' => $now, 'kind' => 'waiting', 'values' => array('pending' => $counts['pending'], 'questions' => $counts['questions'], 'until' => $until), 'tokens' => 0, 'item' => 0));

            // With its line in one statement: a job found waiting has said so.
            db_q("UPDATE ws_assist_jobs SET status = 'waiting', decide_until = ?, proposed = ?, updated_at = ?, log = CONCAT(COALESCE(log, ''), ?) WHERE id = ? AND status = 'running'",
                array($until, (int) $counts['proposed'], $now, $line, (int) $job['id']));

            if ((int) mysqli_affected_rows(db::$con) === 1) {
                ws_assist_job_waits(ws_assist_job((int) $job['id']));
            }
        }

        // What "Apply none" held for a question or the work is written now.
        if (ws_assist_decide_release((int) $job['id'])) {
            return in_array((string) (ws_assist_job((int) $job['id'])['status'] ?? ''), array('done', 'failed'), true);
        }

        return false;
    }

    $counts['stopped'] = in_array('stopped', array_column(ws_assist_log_lines((string) $job['log']), 'kind'), true);
    $counts['failed'] = ($list ? ws_assist_list_failed($items) : in_array($status, array('failed', 'cancelled'), true)) && !$counts['stopped'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    $held = json_decode((string) $job['config'], true);
    $counts['made'] = count(ws_assist_made_done($held)) + count(ws_assist_made_done($held, 'live_pages')) + count(ws_assist_made_done($held, 'posts')) + count((array) ($held['live_edits'] ?? array()));

    // A picture drawn for an article that was refused is no change.
    if (pg_user_id_is_keeper($job['actor_id']) && ($counts['made'] > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/keeper_unused_picture.php');
        $counts['made'] = ws_keeper_run_unused($held, ws_assist_log_lines((string) $job['log']), $counts) ? 0 : $counts['made'];
    }

    $outcome = ws_assist_outcome($counts);

    // Each item's state from its changes.
    $by_record = array();

    foreach ($changes as $change) {
        $by_record[ws_assist_change_item($change, $items)][] = (string) $change['status'];
    }

    foreach ($items as $index => $item) {
        $state = ws_assist_item_state((string) $item['status'], $by_record[$item['record_type'] . ':' . (int) $item['record_id']] ?? array(), $counts['failed']);
        $items[$index]['status'] = $state;
        db("UPDATE ws_assist_items SET status = '" . e($state) . "', finished_at = IF(finished_at > 0, finished_at, '" . $now . "') WHERE id = '" . (int) $item['id'] . "'");
    }

    // The tokens of every request of the job, a list's one for each record.
    $cached = function_exists('ws_ai_tokens_cached_ready') && ws_ai_tokens_cached_ready();
    $tokens = (function_exists('ws_ai_tokens_ready') && ws_ai_tokens_ready())
        ? db_item("SELECT COALESCE(SUM(tokens_in), 0) AS tin, COALESCE(SUM(tokens_out), 0) AS tout" . ($cached ? ", COALESCE(SUM(tokens_cached), 0) AS tcached" : '')
            . " FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "'") : null;
    $tokens = is_array($tokens) ? array((int) $tokens['tin'], (int) $tokens['tout'], (int) ($tokens['tcached'] ?? 0)) : array(0, 0, 0);
    $error = ($outcome === 'failed') ? (((string) $job['error'] !== '') ? (string) $job['error'] : (string) ($request['error'] ?? '')) : (string) $job['error'];

    // A list's cursor: after the last record reached in order.
    $cursor = $list ? ws_assist_list_cursor_end((int) $job['cursor_to'], $items) : (int) $job['cursor_to'];

    db_q("UPDATE ws_assist_jobs SET status = ?, outcome = ?, error = ?, looked = ?, skipped = ?, proposed = ?, applied = ?, rejected = ?, questions = ?,
            tokens_in = ?, tokens_out = ?" . ($cached ? ', tokens_cached = ' . $tokens[2] : '') . ", cursor_to = ?, finished_at = ?, updated_at = ?, log = CONCAT(COALESCE(log, ''), ?)
        WHERE id = ? AND status IN ('running', 'waiting')",
        array(($outcome === 'failed') ? 'failed' : 'done', $outcome, mb_substr($error, 0, 255), $counts['looked'], $counts['skipped'], $counts['proposed'], $counts['applied'],
            $counts['rejected'], $counts['questions'], $tokens[0], $tokens[1], $cursor, $now, $now,
            ws_assist_log_line(array('t' => $now, 'kind' => 'ended', 'values' => array('outcome' => $outcome) + (empty($held['no_room']) ? array() : array('no_room' => count($held['no_room']))), 'tokens' => 0, 'item' => 0)),
            (int) $job['id']));

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    return ws_assist_job_ended(array('outcome' => $outcome) + $job);
}

/**
 * What follows a job that began to wait for its people: its step is woken in
 * time, its card stands and the people its box names are told. Each is left
 * as it is when it is there already.
 *
 * @param array $job ws_assist_jobs, waiting
 */
function ws_assist_job_waits($job)
{
    ws_assist_card_touch((int) $job['id']);
    db("UPDATE ws_flow_run_steps SET wake_at = '" . min(time() + WS_FLOW_RECHECK, (int) $job['decide_until']) . "'
        WHERE id = '" . (int) $job['step_id'] . "' AND status = 'waiting'");
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');
    ws_keeper_card_post((int) $job['id']);

    if (ws_assist_job_settings($job)['deciders']['kind'] === 'chosen') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_told.php');
        ws_assist_deciders_tell(ws_assist_job((int) $job['id']));
    }
}

/**
 * What follows a job that ended: its card is taken away or posted, its box
 * leaves on the outcome and the run queued behind it starts. Each is left as
 * it is when it is there already.
 *
 * @param array $job ws_assist_jobs with its outcome
 * @return bool whether the box settled now
 */
function ws_assist_job_ended($job)
{
    $outcome = (string) $job['outcome'];
    ws_assist_card_touch((int) $job['id']);

    if (pg_user_id_is_keeper($job['actor_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/keeper_unused_picture.php');
        ws_keeper_pictures_clear($job, $outcome);
    }

    // "No card when there is nothing to do": the card of a job that ended
    // on nothing is taken away; the run's record keeps what it looked at. A
    // card that says why a made file was not saved stays.
    if (($outcome === 'nothing') && !empty(ws_assist_job_settings($job)['quiet_nothing'])
        && (ws_assist_card_unsaved(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'"))) === '')) {
        ws_assist_card_remove($job);
    }

    // A run of the Site keeper posts its card now, if it has one.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');

    if (!ws_keeper_card_none($job, $outcome)) {
        ws_keeper_card_post((int) $job['id']);
    }

    // A dismissal may teach a rule for the working notes (assist_notes.php).
    ws_assist_notes_ask_later($job);

    $settled = ws_assist_step_settle(ws_assist_job($job['id']));

    // The box is free: a run queued behind this job starts.
    ws_assist_queue_next((int) $job['flow_id'], (string) $job['node_id']);

    return $settled;
}

/**
 * Takes a job's work card away: the message is deleted as any message is
 * (its row kept as deleted, the channel redrawn) and the job keeps no card.
 *
 * @param array $job ws_assist_jobs
 */
function ws_assist_card_remove($job)
{
    $message = ((int) $job['message_id'] > 0) ? db_item("SELECT * FROM ws_messages WHERE id = '" . (int) $job['message_id'] . "' AND deleted_at = 0") : null;

    if (!is_array($message)) {
        return;
    }

    db("UPDATE ws_messages SET body = '', deleted_at = '" . time() . "' WHERE id = '" . (int) $message['id'] . "'");
    db("UPDATE ws_assist_jobs SET message_id = 0 WHERE id = '" . (int) $job['id'] . "'");
    ws_message_touch((int) $message['id']);
}

/**
 * The box of an ended job leaves on its outcome with its values; a run that
 * ended meanwhile lets the box go. One whose job failed tries again with a
 * job of its own while it is set to (ws_flow_step_fail()), unless the job
 * changed something, or may have (ws_flow_again_job()).
 *
 * @param array $job ws_assist_jobs, ended
 * @return bool whether the box settled, or waits for its next try, now
 */
function ws_assist_step_settle($job)
{
    $step = db_item("SELECT * FROM ws_flow_run_steps WHERE id = '" . (int) $job['step_id'] . "' AND status = 'waiting'
        AND wait_key = '" . e(ws_step_assist_key($job['id'])) . "'");
    $run = is_array($step) ? ws_flow_run($step['run_id']) : null;

    if (!$run) {
        return false;
    }

    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('Not reached in this run.'));
    }

    $actor = ws_ai_viewer((int) $job['actor_id']);
    $items = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
    $worked = (array) db_items("SELECT * FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' ORDER BY position LIMIT " . WS_FLOW_LOOP_ITEMS_MAX);
    $made = in_array(0, array_map('intval', array_column($worked, 'record_id')), true)
        ? (array) db_items("SELECT record_type, record_id, action, status, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' ORDER BY id") : array();

    foreach (ws_assist_work_items_each($worked, $made) as $item) {
        $ref = $actor ? ws_assist_record_ref($actor, (string) $item['record_type'], (int) $item['record_id']) : null;
        $question = json_decode((string) $item['question'], true);
        $items[] = array(
            'title'       => (string) $item['title'],
            'record_type' => (string) $item['record_type'],
            'record_id'   => (int) $item['record_id'],
            'url'         => $ref ? (string) $ref['url'] : '',
            'state'       => (string) $item['status'],
            'question'    => (string) ($question['text'] ?? ''),
        );
    }

    $outcome = (string) $job['outcome'];
    $labels = array('changed' => lang('Made changes'), 'question' => lang('Has a question'), 'partial' => lang('Left unfinished'), 'rejected' => lang('Rejected'));
    $label = $labels[$outcome] ?? lang('Nothing to do');

    if ($outcome === 'failed') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
        $job['error'] = ws_fail_job_said($job);
        $said = trim(lang(array('string' => 'The assistant\'s job failed: {var:1}', 'vars' => $job['error'])));
    } else {
        $said = trim(lang(array('string' => 'The assistant\'s job ended: {var:1}.', 'vars' => $label)) . ' ' . ws_assist_stopped_said($job));
    }

    $data = ws_assist_result_data($job, $items);

    if (pg_user_id_is_keeper($job['actor_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_silent.php');

        if (ws_keeper_silent_again($job, $step, $said, $data, time())) {
            return true;
        }
    }

    if ($outcome === 'failed') {
        return ws_flow_step_fail($step, 'waiting', $said, $data, function () use ($job) {
            return ws_flow_again_sentence(ws_flow_again_job($job));
        });
    }

    return ws_flow_step_settle($step, 'waiting', 'done', $outcome, $said, $data);
}

/**
 * Does a box still wait on the job it was read with? One that waits for its
 * next try, or for that try's job, does not.
 *
 * @param array $step ws_flow_run_steps row, read while it waited
 * @return bool
 */
function ws_assist_step_waits($step)
{
    return (int) db_value("SELECT COUNT(*) FROM ws_flow_run_steps WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting'" . ws_flow_step_same_wait($step, 'waiting')) === 1;
}

/**
 * The hourly look at a box waiting on its job: a run that ended lets it go;
 * a request that ended moves the job on; one never taken up in the job's
 * time fails it, one still working past it stops it; decisions past the
 * deadline close unanswered (their proposals dismissed) and the job ends.
 *
 * @param array $step ws_flow_run_steps row, waiting
 * @return bool whether the box settled
 */
function ws_assist_recheck($step)
{
    $run = ws_flow_run($step['run_id']);
    $job = ws_assist_job(ws_step_assist_key_job($step['wait_key']));

    if (!$run) {
        return false;
    }

    if (!ws_flow_run_open($run['status'])) {
        if ($job) {
            ws_assist_job_end_with_run($job);
        }

        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('Not reached in this run.'));
    }

    if (!$job) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');

        return ws_flow_step_fail($step, 'waiting', lang('The job of this box is gone.'), array(), ws_flow_again_sentence('unknown'));
    }

    // A queued job begins once its box is free; the look comes back later.
    if ((string) $job['status'] === 'queued') {
        ws_assist_queue_next((int) $job['flow_id'], (string) $job['node_id']);

        if (!ws_assist_step_waits($step)) {
            return true;
        }

        db("UPDATE ws_flow_run_steps SET wake_at = '" . (time() + WS_FLOW_RECHECK) . "' WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting'" . ws_flow_step_same_wait($step, 'waiting'));

        return false;
    }

    $request = db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' ORDER BY id DESC LIMIT 1");
    $now = time();
    // "If it does not answer" hands the job to the second (assist_second.php).
    $verdict = ws_assist_fallback_run($job, $now) ? 'wait'
        : (in_array((string) $job['status'], array('done', 'failed', 'stopped'), true) ? 'settle' : ws_assist_recheck_verdict($job, is_array($request) ? $request : null, $now));

    // A list's request waits behind the ones before it: what its time ran
    // out on is the job's time, not a request never taken up. Claude's
    // routine takes requests up when it runs: one it did not answer in the
    // job's time leaves the job unfinished; so do the agents (assist_agents.php).
    if (($verdict === 'stale') && (((string) $job['mode'] === 'list') || ((string) $job['assistant'] === 'claude')
        || (function_exists('ws_assist_agents_wakes_later') && ws_assist_agents_wakes_later((string) $job['assistant'])))) {
        $verdict = 'time';
    }

    if (in_array($verdict, array('stale', 'time'), true)) {
        $config = json_decode((string) $job['config'], true);

        // An answer or a reply on the card that ran out of time fails alone.
        if (($verdict === 'time') && ((int) $request['message_id'] === 0) && !ws_assist_second_is($request)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
            ws_assist_log((int) $job['id'], 'stopped', ws_keeper_cut_line($job, array('why' => 'time')));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
        ws_ai_finish_fail($request, ws_keeper_outside_is($job) ? ws_keeper_outside_late_said($request)
            : lang(array('string' => 'The assistant did not finish the job within {var:1} minutes.', 'vars' => (int) (($config['time'] ?? WS_ASSIST_TIME) / 60))));
    } elseif ($verdict === 'close') {
        // "When the time ends": Close, or Apply what may be written
        // (assist_deciders.php).
        ws_assist_decide_close($job);
    } elseif ($verdict === 'settle') {
        ws_assist_job_settle((int) $job['id']);
    }

    if (!ws_assist_step_waits($step)) {
        return true;
    }

    $job = ws_assist_job($job['id']);
    $until = ($job && ((string) $job['status'] === 'waiting')) ? (int) $job['decide_until'] : $now + WS_FLOW_RECHECK;

    db("UPDATE ws_flow_run_steps SET wake_at = '" . max($now + 60, min($now + WS_FLOW_RECHECK, $until)) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting'" . ws_flow_step_same_wait($step, 'waiting'));
    ws_assist_fallback_schedule((int) $job['id']);

    return false;
}
