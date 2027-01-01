<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's permission at the gate of its jobs
 * (ws_assist_gate(), assist_jobs.php). A job is the keeper's by its actor,
 * and its duty by its box (ws_site_keeper_duty_node()). The permission is read
 * from the row at every question and never from the job, so a pause and a
 * right taken away hold inside a job at work. What the permission does not
 * name is not read and not done; what the site's own settings hold back is
 * not done either, and no card of it waits for anybody.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');

/**
 * Whether a keeper writes by itself what its permission allows. A site that
 * sets this to false in data/config.php has each such change wait as a
 * proposal on its card.
 */
if (!defined('WS_SITE_KEEPER_ALONE')) {
    define('WS_SITE_KEEPER_ALONE', true);
}

/**
 * Is a job the keeper's? Pure.
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_job_is($job)
{
    return pg_user_id_is_keeper($job['actor_id'] ?? 0);
}

/**
 * What a keeper allows a job: the entry of its duty, null when it may not
 * act now or the permission has no such duty (any more). Pure.
 *
 * @param array|null $keeper ws_site_keeper()
 * @param array      $job    ws_assist_jobs row
 * @return array|null ws_keeper_plan_duty()
 */
function ws_keeper_duty_of($keeper, $job)
{
    $box = (string) ($job['node_id'] ?? '');

    if (!ws_keeper_job_is($job) || !ws_site_keeper_acts($keeper) || ($box === '')) {
        return null;
    }

    $plan = ws_keeper_permission($keeper)['allowed'];

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        if (ws_site_keeper_duty_node($duty['key']) === $box) {
            $duty = ws_keeper_plan_duty($plan, $duty['key']);

            return $duty ? $duty + array('about' => ws_keeper_alone_about(json_decode((string) ($job['config'] ?? ''), true))) : null;
        }
    }

    return null;
}

/**
 * ws_keeper_duty_of() now. The row is read each time.
 *
 * @param array $job
 * @return array|null
 */
function ws_keeper_job_duty($job)
{
    return ws_keeper_duty_of(ws_site_keeper(), $job);
}

/**
 * The settings a keeper's job works with: the box's own, with everything the
 * permission says in its place. No memory, no notes and nobody to decide but
 * who ws_keeper_decides() names. Pure but for the catalogue.
 *
 * @param array      $settings ws_step_assist_normalize()
 * @param array|null $duty     ws_keeper_job_duty()
 * @return array
 */
function ws_keeper_job_settings($settings, $duty)
{
    $box = ws_keeper_duty_box($duty ?: ws_keeper_duty(null));
    // The pages the permission names as templates are never changed.
    $never = array_map(function ($page_id) {
        return array('type' => 'page', 'id' => (int) $page_id, 'label' => '');
    }, (array) ($duty['templates'] ?? array()));

    return array('memory' => array('kind' => 'none', 'ids' => array(), 'tag' => ''), 'notes' => false,
        'deciders' => array('kind' => 'channel', 'ids' => array(), 'need' => 'one'), 'on_close' => 'dismiss', 'never' => array_merge($never, (array) ($settings['never'] ?? array()))) + $box + $settings;
}

/**
 * Whether the keeper does by itself what its permission allows: the site has
 * the switch and the yes was given while it had it. An older yes covers what
 * the screen said then, so its duties propose until a person says it once.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return bool
 */
function ws_keeper_acts_alone($keeper)
{
    return WS_SITE_KEEPER_ALONE && ws_keeper_permission($keeper)['alone'];
}

/**
 * The level a job of the keeper has: what the permission allows, held by
 * what every job is held by. A change the permission allows at once and the
 * site's settings hold back is not done where the keeper acts alone, as nobody
 * is asked; until then it waits for a person on its card. Pure.
 *
 * @param string $allowed ws_keeper_allows()
 * @param string $answer  ws_assist_gate_answer()
 * @param bool   $alone   ws_keeper_acts_alone()
 * @return string off | read | propose | apply
 */
function ws_keeper_gate_level($allowed, $answer, $alone)
{
    if ($alone && ($allowed === 'apply') && ($answer === 'propose')) {
        return 'read';
    }

    $level = ws_assist_level_min($allowed, $answer);

    return (($level === 'apply') && !$alone) ? 'propose' : $level;
}

/**
 * What a duty allows of a question at the gate; $area names what is read or
 * made that is no record (ws_assist_gate()). A reading in no area is allowed
 * where the duty names its kind, given in the fields' place
 * (ws_assist_reading_watched()). Pure but for the catalogue.
 *
 * @param array|null  $duty
 * @param string      $type
 * @param string      $action
 * @param string[]    $fields
 * @param string|null $area
 * @param array|null  $types  ws_change_types()
 * @return string off | read | propose | apply
 */
function ws_keeper_gate_allows($duty, $type, $action, $fields, $area = null, $types = null)
{
    $level = (is_array($duty) && !empty($duty['can'])) ? (string) ($duty['areas'][(string) $area] ?? 'off') : 'off';

    // A page's design is no change of the catalogue: its own area holds it,
    // and the names of what is harder to take back hold for it too.
    if (((string) $type !== '') && ((string) $area !== '')) {
        $named = array_filter((array) $fields, function ($field) use ($duty, $type, $types) {
            return !ws_keeper_by_name($type, 'update', array($field), $types) || in_array($type . '.update.' . $field, (array) ($duty['tier3'] ?? array()), true);
        });

        return (((string) $action === 'read') || (count($named) < count((array) $fields))) ? ws_assist_level_min($level, 'read') : $level;
    }

    if ((string) $type !== '') {
        return ws_keeper_allows($duty, $type, $action, $fields, $types);
    }

    if (((string) $area === '') && ((string) $action === 'read')) {
        $kind = array_values((array) $fields)[0] ?? '';

        return (($kind !== '') && (ws_assist_area_of($kind, 'read') === '')) ? ws_keeper_allows($duty, $kind, 'read', array(), $types) : 'off';
    }

    return ((string) $action === 'read') ? ws_assist_level_min($level, 'read') : $level;
}

/**
 * Is a change the publication of a record that the job's duty made itself, in
 * a collection its permission names? The person's own yes stands for the
 * site's "Jobs that cannot be undone" then, for this one change and no other:
 * the status alone, of a draft that is as its run left it.
 *
 * @param array      $job    ws_assist_jobs row
 * @param array|null $duty   ws_keeper_job_duty()
 * @param string     $type
 * @param string     $action
 * @param int        $id
 * @param string[]   $fields
 * @return bool
 */
function ws_keeper_publishes_own($job, $duty, $type, $action, $id, $fields)
{
    if (((string) $type . '.' . $action !== 'form.update') || (array_values((array) $fields) !== array('complete')) || ((int) $id <= 0)
        || !ws_keeper_job_is($job) || !ws_keeper_publish_placed($duty)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

    return ws_keeper_own_draft((int) $id, (string) ($job['node_id'] ?? ''));
}

/**
 * Why something was not done, by names alone: outside the permission with
 * what it lacks, or the site's settings. Pure but for the catalogue.
 *
 * @param array|null $duty
 * @param string     $type
 * @param string     $action
 * @param string[]   $fields
 * @param bool       $inside is it inside what the area is narrowed to
 * @param array|null $types  ws_change_types()
 * @return array why (outside | site), names (areas, kinds, tier 3 names, publish)
 */
function ws_keeper_not_done($duty, $type, $action, $fields, $inside = true, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $read = ((string) $action === 'read');
    $area = ws_assist_area_of($type, $action);
    $names = array();

    if (!in_array(ws_keeper_allows($duty, $type, $action, $fields, $types), $read ? array('read') : array('propose', 'apply'), true)) {
        $level = is_array($duty) ? (string) ($duty['areas'][$area] ?? 'off') : 'off';

        if (($area === '') || !in_array($level, $read ? array('read', 'propose', 'apply') : array('propose', 'apply'), true)) {
            $names[] = ($area === '') ? (string) $type : $area;
        }

        if (!$read && ws_keeper_by_name($type, $action, array(), $types)) {
            $names[] = $type . '.' . $action;
        } elseif (!$read) {
            foreach ((array) $fields as $field) {
                $name = $type . '.' . $action . '.' . $field;

                if (ws_keeper_by_name($type, $action, array($field), $types) && !in_array($name, (array) ($duty['tier3'] ?? array()), true)) {
                    $names[] = $name;
                }
            }
        }
    } elseif (!$read && ws_assist_pn_publishes($type) && empty($duty['publish'])) {
        $names[] = 'publish';
    } elseif (!$inside) {
        $names[] = $area;
    }

    return array('why' => empty($names) ? 'site' : 'outside', 'names' => array_values(array_unique($names)));
}

/**
 * The line of ws_keeper_held_apart() in words: what held the change, and of a
 * page's words the page and why. Pure but for lang().
 *
 * @param array $values why, names, page, reason
 * @return array text, detail
 */
function ws_keeper_held_said($values)
{
    $said = array(
        'right'      => lang('Not done: the right to this kind of change is missing'),
        'gone'       => lang('Not done: the record is not there'),
        'template'   => lang('Not done: a template page of the permission is never changed'),
        'page_words' => lang('Not done: the words of the page were not changed'),
    );
    $detail = array();

    if ((string) $values['why'] === 'page_words') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
        $detail = array((string) ($values['page'] ?? ''), ws_keeper_mend_said((string) ($values['reason'] ?? '')));
    } elseif ((string) $values['why'] === 'right') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
        $detail = array_map('ws_keeper_named', array_map('strval', (array) ($values['names'] ?? array())));
    }

    return array('text' => $said[(string) $values['why']], 'detail' => array_values(array_filter($detail, 'strlen')));
}

/**
 * What holds a change that the permission allows, where it is no setting of
 * the site: the record is not there, the permission's own template page, a
 * page whose words are left alone, or a right the one who acts does not have.
 *
 * @param array      $job
 * @param array|null $duty
 * @param string     $type
 * @param int        $id
 * @param array      $told ws_keeper_not_done()
 * @return array the line's values
 */
function ws_keeper_held_apart($job, $duty, $type, $id, $told)
{
    $actor = ws_ai_viewer((int) ($job['actor_id'] ?? 0));
    $tag = ws_assist_gate_tag((string) $type, ws_change_types(), ws_record_kinds());

    if (!$actor) {
        return $told;
    }

    if (((int) $id > 0) && ($tag !== '') && (ws_assist_record_ref($actor, $tag, (int) $id) === null)) {
        return array('why' => 'gone') + $told;
    }

    if (ws_assist_never_has(array_map(function ($page_id) {
        return array('type' => 'page', 'id' => (int) $page_id);
    }, (array) ($duty['templates'] ?? array())), $type, $id)) {
        return array('why' => 'template') + $told;
    }

    if (((string) $type === 'page_text') && ws_keeper_job_is($job)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');

        return ws_keeper_words_never($id) ? ws_keeper_words_told($id, 'never') : $told;
    }

    return ws_change_allowed($actor, (string) $type, (int) $id) ? $told : array('why' => 'right', 'names' => array((string) $type));
}

/**
 * Keeps in the job's log what was not done and why, each once a job.
 *
 * @param array    $job
 * @param string   $type
 * @param string   $action
 * @param int      $record_id
 * @param string[] $fields
 */
function ws_keeper_tell_not_done($job, $type, $action, $record_id, $fields)
{
    $fields = array_map('strval', (array) $fields);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
    $duty = ws_keeper_job_duty($job) ?: ws_keeper_rehearsed($job);
    $inside = ((string) $action === 'read') || !$duty || ws_assist_scope_reaches($duty['scope'], $type, $action, (int) $record_id, $fields);
    $told = ws_keeper_not_done($duty, $type, $action, $fields, $inside);

    // Publishing is held by neither once the job read words from outside.
    if (($told['why'] === 'site') && ((string) $action !== 'read') && ws_assist_pn_publishes($type)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
        $told['why'] = ws_outside_words_read($job) ? 'words' : 'site';
    }

    // Nor what people undid in two runs of the duty.
    if (($told['why'] === 'site') && $duty && ((string) $action !== 'read')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
        $told['why'] = ws_keeper_paused($duty['key'], $type, $action) ? 'undone' : $told['why'];
    }

    // Nor what no setting of the site holds back, by its own name.
    if (($told['why'] === 'site') && ((string) $action !== 'read')) {
        $told = ws_keeper_held_apart($job, $duty, $type, (int) $record_id, $told);
    }

    // Allowed by its words, and behind one of the lines all the same.
    $behind = ($told['why'] === 'outside') ? '' : ws_keeper_leaves_alone($duty, $type, $action, (int) $record_id, $fields);

    if ($behind !== '') {
        $told = array('why' => ($behind === 'approval') ? 'approval' : 'touch', 'names' => array($behind));
    }

    // A page read_page still opens: the line goes once it did (site_keeper_mend.php).
    if (((string) $action === 'read') && ((string) $type === 'page') && ((int) $record_id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
        $told += ws_assist_design_reads($job, (int) $record_id) ? array('other' => 'page:' . (int) $record_id) : array();
    }

    foreach (ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'")) as $line) {
        if (((string) ($line['kind'] ?? '') === 'not_done') && ((array) ($line['values'] ?? array()) == $told)) {
            return;
        }
    }

    ws_assist_log((int) $job['id'], 'not_done', $told);
}

/**
 * The tools of a job a keeper's job is not given, each with the reason. A
 * tool that asks ws_assist_gate() is held by the permission there and does
 * not stand here. Pure.
 *
 * @return array tool => reason
 */
function ws_keeper_tools_not()
{
    return array(
        'ask_question'           => 'nobody is there to answer: a keeper never asks',
        'read_memory'            => 'the memory is people\'s; a keeper\'s own is its notebook',
        'note_for_next_time'     => 'a keeper writes its notebook with keeper_note',
        'search_messages'        => 'a channel\'s messages are no part of the area Workspace: they are named by themselves',
        'list_mail'              => 'people\'s mail is in no permission',
        'read_mail_conversation' => 'people\'s mail is in no permission',
        'propose_task'           => 'gives somebody work: a keeper\'s plan cannot name it yet',
        'add_task_note'          => 'writes to the people of a task: a keeper\'s plan cannot name it yet',
        'propose_scheduled_action' => 'asks a person to open it: a keeper\'s plan cannot name it yet',
        'propose_bulk_change'    => 'its values pass no check of what the run read (ws_keeper_unread_refused())',
        'draft_post'             => 'writes at once, past the keeper\'s own guard: a post is proposed with propose_page or propose_record',
    );
}

/**
 * Whether a reading of a job's tool is not the keeper's though its area is:
 * the tool itself, or one kind of it. Pure.
 *
 * @param string $tool
 * @param string $kind
 * @return bool
 */
function ws_keeper_reading_not($tool, $kind = '')
{
    return isset(ws_keeper_tools_not()[(string) $tool]) || (((string) $tool === 'read_module') && ((string) $kind === 'memory'));
}

/**
 * Why a call of a keeper's job is refused before its tool runs. Every check
 * of a call as a whole stands here, one after the other; what a record or a
 * change may be is asked of ws_assist_gate().
 *
 * @param array  $job
 * @param array  $state the run's state, kept with the run
 * @param string $name  the tool
 * @param array  $args
 * @return string what the assistant is told, '' where the call goes on
 */
function ws_keeper_call_refused($job, &$state, $name, $args)
{
    // While it mends what it published, it writes that record alone.
    if (!empty($state['keeper_mends'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
        $refused = ws_keeper_look_mend_refused($state['keeper_mends'], $name, (array) $args);

        if ($refused !== '') {
            return $refused;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    // Paused, or its run cut, since the turn began.
    if (ws_keeper_job_stop($job, count((array) ($state['proposals']['changes'] ?? array())), time()) !== '') {
        return 'The site stopped this run. Call no more tools.';
    }

    if (ws_keeper_updating(time())) {
        return 'The site is being updated. Call no more tools.';
    }

    if (((string) $name === 'edit_canvas') && ws_keeper_unlocks($args['operations'] ?? null)) {
        return 'A person locked that layer, so this job does not open it. Leave it as it is and say "Not done: locked".';
    }

    // The reason of another rhythm is read by a person who sets it.
    if ((string) $name === 'propose_change') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
        $said = ws_keeper_rhythm_call_refused($job, (array) $args);

        if ($said !== '') {
            return $said;
        }
    }

    if (ws_keeper_reading_not($name)) {
        return 'There is no tool named ' . $name . ' in this job. Go on without it; nobody can be asked.';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');
    $article = ws_keeper_article_refused(ws_keeper_article_run($job), $name, (array) $args);

    if ($article !== '') {
        return $article;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_run.php');
    $factless = ws_keeper_research_refused($job, $name, (array) $args);

    if ($factless !== '') {
        return $factless;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
    $same = ws_keeper_source_twin_refused($job, $state, $name, $args);

    if ($same !== '') {
        return $same;
    }

    $own = ws_keeper_own_twin_refused($job, $name, $args);

    if ($own !== '') {
        return $own;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');
    $no = ws_keeper_dismissed_twin_refused($job, $name, $args);

    if ($no !== '') {
        return $no;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles.php');
    $twin = ws_keeper_twin_refused($job, $name, $args);

    if ($twin !== '') {
        return $twin;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_photo.php');
    $photo = ws_keeper_photo_call_refused($job, $name, (array) $args);

    if ($photo !== '') {
        return $photo;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    $waits = ws_keeper_publish_refused($job, $name, $args, time());

    if ($waits !== '') {
        return $waits;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');

    $unread = ws_keeper_unread_refused($job, $state, $name, $args);

    if ($unread !== '') {
        return $unread;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_sources.php');
    $gone = ws_keeper_sources_refused($job, $name, (array) $args);

    if ($gone !== '') {
        return $gone;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_words.php');

    return ws_keeper_own_words_refused($job, $state, $name, (array) $args);
}

/**
 * The tools of a keeper's job, less those it is not given. Pure.
 *
 * @param array[] $tools
 * @return array[]
 */
function ws_keeper_tools_given($tools)
{
    return array_values(array_filter((array) $tools, function ($tool) {
        return !ws_keeper_reading_not((string) ($tool['function']['name'] ?? ''));
    }));
}

/**
 * The kinds of record a keeper's job reads: those of the job that its duty
 * names, by area or by themselves. Pure but for the catalogue.
 *
 * @param array      $readable type => label
 * @param array|null $duty
 * @return array type => label
 */
function ws_keeper_readable($readable, $duty)
{
    return array_filter((array) $readable, function ($type) use ($duty) {
        return ws_keeper_allows($duty, $type, 'read', array(), array()) !== 'off';
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * The MCP servers of a keeper's job with the tools the permission holds as
 * they are described now. Pure.
 *
 * @param array[]    $servers ws_assist_outside_job_servers()
 * @param array|null $duty
 * @return array[]
 */
function ws_keeper_servers($servers, $duty)
{
    $out = array();

    foreach ((array) $servers as $server) {
        $server['tools'] = array_filter($server['tools'], function ($tool) use ($duty, $server) {
            return ws_keeper_allows_tool($duty, $server['id'], $tool);
        });

        if (!empty($server['tools'])) {
            $out[] = $server;
        }
    }

    return $out;
}

/**
 * May the keeper write a change by itself that is asked of a person every
 * time? Where its permission names it and the gate says so now.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_writes($change)
{
    $job = ((int) ($change['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $change['assist_job_id']) : null;

    return $job && ws_keeper_job_is($job)
        && (ws_assist_gate($job, (string) $change['record_type'], (string) $change['action'], (int) $change['record_id'], ws_assist_change_fields($change)) === 'apply');
}

/**
 * Who decides on a proposal of the keeper: an administrator who reads the
 * report channel, may open the record and may make the change themselves.
 *
 * @param array|null $viewer
 * @param array      $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_decides($viewer, $change)
{
    if (!ws_site_keeper_may($viewer)) {
        return false;
    }

    $channel = ws_channel((int) $change['channel_id']);
    $type = (string) $change['record_type'];
    $id = (int) $change['record_id'];
    $tag = (string) (ws_change_types()[$type]['tag'] ?? '');

    return $channel && ws_can_read_channel($viewer, $channel) && ws_change_allowed($viewer, $type, $id)
        && (($id <= 0) || ($tag === '') || (ws_assist_record_ref($viewer, $tag, $id) !== null));
}
