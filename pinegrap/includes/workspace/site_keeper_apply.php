<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what stands between a change of the Site keeper and the site.
 * A change its permission allows is written by its run through the same
 * ws_change_apply() as a person's press. Here it is asked, once before that
 * and once more right before the write, whether it still may be: the
 * permission, the trial week and the job are read anew each time. What may
 * not be written stays a proposal on its card with the reason.
 *
 * Held with the reason: a record the run did not open, one that changed since
 * it was opened, a page somebody has open in the editor, a new record that
 * another run just made, what a duty with a connected service would put on
 * the site, and after words from outside every kind that
 * visitors or customers meet, unless a person turned the duty's switch on.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run.php');

/**
 * Why a change waits for a person because its job knows words from outside,
 * '' where the keeper goes on. A text somebody outside reads, by the one list
 * of every assistant's job; what cannot be undone; and whatever else the team
 * does not meet alone: an amount, a switch, a redirect, a kind nobody placed.
 *
 * @param array      $change ws_ai_changes row
 * @param array|null $types  ws_change_types()
 * @return string '' | list | tier3 | met
 */
function ws_keeper_outside_why($change, $types = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
    $type = (string) $change['record_type'];
    $kinds = ws_outside_texts_kinds();

    if (ws_outside_texts_waits(array('type' => $type, 'action' => (string) $change['action'], 'record_id' => (int) $change['record_id'], 'fields' => (array) json_decode((string) $change['fields'], true)))) {
        return 'list';
    }

    if (ws_assist_change_tier($type, (string) $change['action'], ws_assist_change_fields($change), $types) >= WS_TIER_IRREVERSIBLE) {
        return 'tier3';
    }

    return in_array($type, array_merge($kinds['team'], $kinds['room']), true) ? '' : 'met';
}

/**
 * Does a change wait for a person because its job knows words from outside?
 * The duty's list of single changes is asked first (ws_keeper_alone_holds()).
 * The duty's own switch lets it go on, but for an assistant whose reads are
 * not seen here.
 *
 * @param array|null $duty    ws_keeper_plan_duty()
 * @param array      $change  ws_ai_changes row
 * @param bool       $outside ws_outside_words_read()
 * @param bool       $switch  the duty's outside_texts
 * @param bool       $unseen  ws_content_rules_job_unseen()
 * @param array|null $types   ws_change_types()
 * @return bool
 */
function ws_keeper_outside_waits($duty, $change, $outside, $switch, $unseen, $types = null)
{
    if (!$outside || ws_keeper_alone_holds($duty, $change, $types) || ($switch && !$unseen)) {
        return false;
    }

    return ws_keeper_outside_why($change, $types) !== '';
}

/**
 * A field's value as it is compared later. Pure.
 *
 * @param mixed $value ws_change_current_value()
 * @return string
 */
function ws_keeper_value_mark($value)
{
    return substr(md5((string) json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR)), 0, 12);
}

/**
 * The marks of a record's fields as they are now, of the fields that one kind
 * of change reads back; null for a record that is gone.
 *
 * @param string $type  a kind of ws_change_types()
 * @param int    $id
 * @param array  $types ws_change_types()
 * @return array|null field => mark
 */
function ws_keeper_record_marks($type, $id, $types)
{
    $record = ws_change_record($type, (int) $id);

    if (!is_array($record)) {
        return null;
    }

    $marks = array();

    foreach (array_keys((array) $types[$type]['fields']) as $name) {
        $field = ws_change_field($types[$type], $name);

        if ($field && ((string) ($field[3] ?? '') !== '')) {
            $marks[$name] = ws_keeper_value_mark(ws_change_current_value($field, $record));
        }
    }

    return $marks;
}

/**
 * Keeps what the records a run just opened hold, for every kind of change its
 * areas make of them. The last reading counts, as the assistant works from it.
 *
 * @param int      $job_id
 * @param string[] $opened "tag:id"
 */
function ws_keeper_read_keep($job_id, $opened)
{
    $kinds = array();
    $types = ws_change_types();

    foreach (ws_assist_area_rows() as $row) {
        // A kind that only makes new records reads none back.
        foreach (array_keys(array_filter($row['kinds'], function ($actions) {
            return $actions !== array('create');
        })) as $type) {
            if ((string) ($types[$type]['tag'] ?? '') !== '') {
                $kinds[(string) $types[$type]['tag']][] = (string) $type;
            } elseif (isset($types[$type])) {
                $kinds[(string) $type][] = (string) $type;
            }
        }
    }

    $kept = array();

    foreach (array_unique((array) $opened) as $one) {
        $parts = explode(':', (string) $one) + array('', '0');

        foreach (((int) $parts[1] > 0) ? ($kinds[$parts[0]] ?? array()) : array() as $type) {
            $marks = ws_keeper_record_marks($type, (int) $parts[1], $types);

            if ($marks !== null) {
                $kept[$type . ':' . (int) $parts[1]] = $marks;
            }
        }
    }

    if ($kept) {
        ws_assist_config_change((int) $job_id, function ($config) use ($kept) {
            $config['keeper_read'] = $kept + (array) ($config['keeper_read'] ?? array());

            return $config;
        });
    }
}

/**
 * Has a record moved since the run opened it? Only the fields the change
 * writes are compared, all of them for a deletion; one that holds the new
 * value by now is left to the check of every proposal. Pure.
 *
 * @param array      $change ws_ai_changes row
 * @param array|null $read   the marks kept as it was opened
 * @param array|null $now    ws_keeper_record_marks() now
 * @return string '' | unread | changed
 */
function ws_keeper_record_moved($change, $read, $now)
{
    if (!is_array($read)) {
        return 'unread';
    }

    $names = ((string) $change['action'] === 'delete') ? array_keys($read) : ws_assist_change_fields($change);
    $to = array_column((array) json_decode((string) $change['fields'], true), 'to', 'name');

    foreach ($names as $name) {
        $holds = is_array($now) ? ($now[$name] ?? null) : null;

        if (isset($read[$name]) && ($holds !== $read[$name]) && (!array_key_exists($name, $to) || ($holds !== ws_keeper_value_mark($to[$name])))) {
            return 'changed';
        }
    }

    return '';
}

/**
 * Has somebody replaced what the keeper wrote on a record last? Then the
 * field is that person's: the keeper only proposes there from now on, until
 * a person applies one of its proposals. Pure.
 *
 * @param array      $change ws_ai_changes row
 * @param array[]    $wrote  the keeper's written changes of the record, newest first (fields, snapshot)
 * @param array|null $now    ws_keeper_record_marks() now
 * @return bool
 */
function ws_keeper_replaced($change, $wrote, $now)
{
    foreach (ws_assist_change_fields($change) as $name) {
        foreach ((array) $wrote as $row) {
            if (!in_array($name, ws_assist_change_fields($row), true)) {
                continue;
            }

            $kept = json_decode((string) ($row['snapshot'] ?? ''), true);
            $mark = $kept['keeper']['wrote'][$name] ?? null;
            $to = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name')[$name] ?? null;

            // One a person applied has no mark; a list may be a part of what
            // the record holds.
            if (($mark === null) && is_scalar($to)) {
                $mark = ws_keeper_value_mark($to);
            }

            if (($mark !== null) && ($mark !== (is_array($now) ? ($now[$name] ?? null) : null))) {
                return true;
            }

            break;
        }
    }

    return false;
}

/**
 * Did the site take the keeper's last write of one of these fields back
 * itself, as a visitor met it broken (site_keeper_look_after.php)? Pure.
 *
 * @param array   $change ws_ai_changes row
 * @param array[] $wrote  the keeper's written changes of the record, newest first (fields, status, undone_by)
 * @return bool
 */
function ws_keeper_taken_back($change, $wrote)
{
    foreach (ws_assist_change_fields($change) as $name) {
        foreach ((array) $wrote as $row) {
            if (in_array($name, ws_assist_change_fields($row), true)) {
                if (((string) ($row['status'] ?? '') === 'undone') && pg_user_id_is_keeper($row['undone_by'] ?? 0)) {
                    return true;
                }

                break;
            }
        }
    }

    return false;
}

/**
 * Has somebody the page of a change open in the editor now?
 *
 * @param array $change
 * @param array $types ws_change_types()
 * @return bool
 */
function ws_keeper_record_open($change, $types)
{
    $id = (int) $change['record_id'];
    $type = (string) $change['record_type'];

    if (($id <= 0) || ((string) ($types[$type]['tag'] ?? '') !== 'page')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

    return pg_collab_ready() && ((int) db_value("SELECT COUNT(*) FROM designer_page_lock WHERE page_id = '" . $id . "' AND last_seen >= '" . (time() - PG_COLLAB_STALE) . "'") > 0);
}

/**
 * Do two changes make the same new record? Pure.
 *
 * @param string $fields ws_ai_changes.fields
 * @param string $other
 * @return bool
 */
function ws_keeper_same_new($fields, $other)
{
    $values = function ($text) {
        $to = array_column((array) json_decode((string) $text, true), 'to', 'name');
        ksort($to);

        return json_encode($to);
    };

    return $values($fields) === $values($other);
}

/**
 * Did the keeper just make the record this change would make: by another
 * change of the same run, a run that worked at the same time, or the duty's
 * run before that was cut short and is begun again?
 *
 * @param array $job
 * @param array $change
 * @return bool
 */
function ws_keeper_made_already($job, $change)
{
    if ((string) $change['action'] !== 'create') {
        return false;
    }

    $before = (int) db_value("SELECT MAX(id) FROM ws_assist_jobs WHERE flow_id = '" . (int) $job['flow_id'] . "' AND node_id = '" . e((string) $job['node_id']) . "' AND id < '" . (int) $job['id'] . "'");

    foreach ((array) db_items("SELECT c.fields FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE c.requested_by = '" . PG_SITE_KEEPER_ID . "' AND c.id <> '" . (int) $change['id'] . "' AND c.status IN ('applying', 'applied')
            AND c.record_type = '" . e((string) $change['record_type']) . "' AND c.action = 'create'
            AND (j.run_id = '" . (int) $job['run_id'] . "' OR c.decided_at >= '" . (int) $job['created_at'] . "'
                OR (j.id = '" . $before . "' AND (j.status IN ('failed', 'stopped') OR j.outcome = 'partial')))") as $other) {
        if (ws_keeper_same_new((string) $change['fields'], (string) $other['fields'])) {
            return true;
        }
    }

    return false;
}

/**
 * What else holds a change that everything above let through: one line for
 * each further check, the first that answers a code. Its sentence stands in
 * ws_keeper_why_said(). A check that costs a request to an assistant is asked
 * while $last is false, as the last look comes with the change taken.
 *
 * @param array $job    ws_assist_jobs row, read now
 * @param array $change ws_ai_changes row; id 0 for one that is not stored yet
 * @param array $duty   ws_keeper_plan_duty(), read now
 * @param int   $now
 * @param bool  $last
 * @return string '' or a code
 */
function ws_keeper_held_more($job, $change, $duty, $now, $last)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');

    // The mail about it could not say what it was.
    if (!ws_keeper_can_tell($change['record_type'], $change['action'])) {
        return 'untold';
    }

    // Made or sent by this duty before: it waits for a person.
    if (ws_keeper_did_before($job, $change, $now)) {
        return 'repeated';
    }

    // The Site keeper has no right to put an event before visitors by itself.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_room.php');
    $shown = ws_keeper_event_held($change);

    if ($shown !== '') {
        return $shown;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_restore.php');

    if (ws_keeper_restore_waits($job, $change)) {
        return 'large';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_before.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_sources.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_links.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_spelling.php');
    $why = ws_keeper_own_held($job, $change) ?: (ws_keeper_before_held($change) ?: (ws_keeper_sources_held($change) ?: (ws_keeper_links_held($job, $change) ?: ws_keeper_spelled_held($job, $change))));

    // A connected service of the duty, or one this run was given: neither the
    // second check nor the end of the quiet hours lets out what it would put
    // before visitors.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');

    if (($why === '') && ws_keeper_services_hold($change) && (!empty($duty['services']) || ws_keeper_services_had($job))) {
        return 'service';
    }

    $why = (($why === '') && ws_keeper_change_publishes($change) && (ws_keeper_publish_held((string) $job['node_id'], $duty, $now, (int) $change['id']) === 'day')) ? 'day' : $why;

    // The second check comes before the quiet hours, so that nothing is left to ask when they end.
    return $why ?: ws_keeper_held_why($job, $change, ws_change_types(), $now);
}

/**
 * Is a change the publication of a page that the same job made? It knows what
 * it wrote there and opens it no second time.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_publishes_page($job, $change)
{
    return ((string) $change['record_type'] === 'page_publish') && ws_assist_pn_own_draft($job, (int) $change['record_id']);
}

/**
 * Is a page's publication refused for the words from outside its run read,
 * and not for the permission, which holds it?
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_publish_after_words($job, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    return ws_keeper_publishes_page($job, $change) && !empty(ws_assist_job_settings($job)['publish']) && ws_outside_words_read($job);
}

/**
 * Why a change of a keeper's job is not written now, by a code; '' where it
 * may be. Everything is read anew.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $change ws_ai_changes row
 * @param int   $now
 * @param bool  $last   right before the write, the change taken already
 * @return string '' | proposes (the duty only proposes this) | yes (the permission is older than its working by itself) | stopped | assistant | trial | undone (its kind is paused, undone in two runs) | permission | address | words | open | made | unread | changed | broken | repeated | dismissed | replaced | own | embed | links | twin | source_gone | many_links (more new links than it may put into an article by itself) | many_mended (more mended sentences than that) | service | day | mailed | second_waits | unchecked | second | alone_waits | unasked | quiet (ws_keeper_held_why())
 */
function ws_keeper_apply_why($job, $change, $now, $last = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
    $keeper = ws_site_keeper();
    $kept = ws_assist_job((int) $job['id']);

    // The job as it is now: a person or the end of its run may have ended it.
    $duty = ws_keeper_duty_of($keeper, $job);

    if (!$duty || !$kept || !in_array((string) $kept['status'], (ws_keeper_held_now() === (int) $change['id']) ? array('running', 'waiting') : array('running'), true)
        || !ws_flow_run_open((string) db_value("SELECT status FROM ws_flow_runs WHERE id = '" . (int) $job['run_id'] . "'"))) {
        return 'stopped';
    }

    $gate = function ($of) use ($change) {
        return ws_assist_gate($of, (string) $change['record_type'], (string) $change['action'], (int) $change['record_id'], ws_assist_change_fields($change));
    };
    $level = $gate($kept);

    if (($level === 'read') && ws_keeper_publish_after_words($kept, $change)) {
        return 'words';
    }

    // Held by nothing but the pause of its kind (site_keeper_lesson.php).
    if (($level === 'read') && in_array($gate(array('as_unpaused' => true) + $kept), array('propose', 'apply'), true)) {
        return 'undone';
    }

    if ($level !== 'apply') {
        if (($level === 'propose') && WS_SITE_KEEPER_ALONE && !ws_keeper_acts_alone($keeper)
            && (ws_keeper_gate_allows($duty, (string) $change['record_type'], (string) $change['action'], ws_assist_change_fields($change), ws_assist_area_of((string) $change['record_type'], (string) $change['action'])) === 'apply')) {
            return 'yes';
        }

        return ($level === 'propose') ? 'proposes' : 'permission';
    }

    // Its model may have changed since the run began.
    if (ws_site_keeper_assistant_refusal((string) $keeper['assistant']) !== '') {
        return 'assistant';
    }

    if (ws_keeper_permission($keeper)['trial_until'] > (int) $now) {
        return 'trial';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    $types = ws_change_types();
    $outside = ws_outside_words_read($kept);

    if (ws_keeper_after_web_unheard($duty, $kept, $change, $outside)) {
        return 'address';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

    // Mending what it has just published is a part of that publication.
    if (!ws_keeper_look_mend_is(ws_keeper_look_mending(json_decode((string) $kept['config'], true) ?: array()), $change)
        && ws_keeper_outside_waits($duty, $change, $outside, !empty(ws_assist_job_settings($kept)['outside_texts']), ws_content_rules_job_unseen((string) $kept['assistant']), $types)
        && !ws_keeper_after_web_holds($duty, $kept, $change)) {
        return 'words';
    }

    if (ws_keeper_record_open($change, $types)) {
        return 'open';
    }

    if (ws_keeper_made_already($kept, $change)) {
        return 'made';
    }

    if ((int) $change['record_id'] <= 0) {
        return ws_keeper_held_more($kept, $change, $duty, $now, $last);
    }

    $read = (array) ((json_decode((string) $kept['config'], true) ?: array())['keeper_read'] ?? array());
    $type = (string) $change['record_type'];
    $id = (int) $change['record_id'];
    $marks = ws_keeper_record_marks($type, $id, $types);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
    $moved = ws_keeper_publishes_page($kept, $change) ? (ws_keeper_page_touched($id) ? 'changed' : '')
        : ws_keeper_record_moved($change, $read[$type . ':' . $id] ?? null, $marks);

    if ($moved !== '') {
        return $moved;
    }

    $wrote = (array) db_items("SELECT fields, snapshot, status, undone_by FROM ws_ai_changes WHERE record_type = '" . e($type) . "' AND record_id = '" . $id . "'
        AND requested_by = '" . PG_SITE_KEEPER_ID . "' AND id <> '" . (int) $change['id'] . "' AND status IN ('applied', 'undone') ORDER BY id DESC LIMIT 200");

    if (ws_keeper_taken_back($change, $wrote)) {
        return 'broken';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');

    if (ws_keeper_dismissed_holds($change)) {
        return 'dismissed';
    }

    return ws_keeper_replaced($change, $wrote, $marks) ? 'replaced' : ws_keeper_held_more($kept, $change, $duty, $now, $last);
}

/**
 * Does a stop of the run hold a change back? One for its tokens, or the
 * day's, holds only what the second check has still to read, as that check
 * would cost more of them. A write costs none, so ws_keeper_apply() answers
 * for every other change. Any other stop holds them all.
 *
 * @param array  $job    ws_assist_jobs row
 * @param array  $change ws_ai_changes row
 * @param string $stop   ws_keeper_job_stop(), not ''
 * @param int    $now
 * @return bool
 */
function ws_keeper_stop_holds($job, $change, $stop, $now)
{
    if (!in_array((string) $stop, array('ceiling', 'share'), true)) {
        return true;
    }

    // The ceilings of opened records and of tool calls carry the same code.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');

    return ws_keeper_context_full($job) || in_array(ws_keeper_apply_why($job, $change, $now), array('second_waits', 'unchecked', 'alone_waits'), true);
}

/**
 * A reason as the card and the job's journal say it. Pure but for lang().
 *
 * @param string $why ws_keeper_apply_why()
 * @return string '' for a change the duty only proposes, or that waits for the second check or a source's own question
 */
function ws_keeper_why_said($why)
{
    $said = array(
        'stopped'    => lang('The Site keeper was stopped before this was written.'),
        'assistant'  => lang('The Site keeper\'s assistant has not passed its test, or its model changed since.'),
        'trial'      => lang('The Site keeper is in its trial week and changes nothing by itself.'),
        'yes'        => lang('The Site keeper was allowed when it only proposed. It writes this by itself once a person says yes on its page.'),
        'permission' => lang('The Site keeper\'s permission does not hold this change any more.'),
        'undone'     => lang('People undid this kind of change in two runs, so this one waits for you. To let the Site keeper go on with the next ones, delete one of the lessons about it in this duty\'s notebook.'),
        'address'    => lang('The Site keeper has no report address, so nobody would hear of this. It waits for a person.'),
        'untold'     => lang('The site has no words to tell you of this kind of change by e-mail, so a person applies it.'),
        'words'      => lang('The job read words from outside, and visitors or customers meet this change, so a person applies it.'),
        'unread'     => lang('The job did not open this record before it proposed the change.'),
        'changed'    => lang('Somebody changed the record after the job read it.'),
        'replaced'   => lang('A person changed what the Site keeper wrote here before, so it only proposes.'),
        'broken'     => lang('It was broken when the Site keeper last published it, so a person publishes it now.'),
        'dismissed'  => lang('What the Site keeper proposed here before was turned down by a person, so it only proposes.'),
        'open'       => lang('Somebody has this page open in the editor.'),
        'own'        => lang('Only a draft that is still as the Site keeper wrote it goes on the site by itself.'),
        'embed'      => lang('The article holds a script, a form or an embedded page.'),
        'twin'       => lang('The site has another article on this subject by now.'),
        'links'      => lang('A link in this article leads to nothing a visitor finds any more.'),
        'source_gone' => lang('It takes away a source that stands in this article on the site, so a person applies it.'),
        'day'        => lang('This duty has published as many today as it may by itself.'),
        'service'    => lang('This duty uses a connected service, so a person puts this on the site.'),
        'calendar'   => lang('Visitors see this calendar, so a person puts the event on it.'),
        'large'      => lang('This run has changed many records already, and this change could not be taken back with them, so a person applies it.'),
        'mailed'     => lang('The Site keeper wrote to this customer about the same thing before.'),
        'second'     => lang('Held by the second check.'),
        'unseen'     => lang('The second check is not shown a customer\'s data, so it waits for a person.'),
        'drawn'      => lang('A picture here may hold words the second check cannot read, so it waits for a person.'),
        'many_links' => lang('It puts many new links into an article on the site, so a person applies it.'),
        'many_mended' => lang('It corrects the spelling of many sentences of an article on the site, so a person applies it.'),
        'agent'      => lang('The Site keeper\'s assistant works outside this site, which cannot see what it read, so a person puts this on the site.'),
        'sources'    => lang('The second check cannot be given the sources this was written from, so it waits for a person.'),
        'refused'    => lang('The site refused a source of this, as it gives orders to its writer, and no facts are left. The second check is not asked, so it waits for a person.'),
        'factless'   => lang('The sources of this gave no facts, or too few, to check it by. The second check is not asked, so it waits for a person.'),
        'apart'      => lang('A source of this says two different things about the same matter, so it waits for a person.'),
        'unchecked'  => lang('No other assistant on this site can check it, so it waits for a person.'),
        'unasked'    => lang('The site could not ask about a source of this once more, so it waits for a person.'),
        'quiet'      => lang('The quiet hours hold it; it is written when they end.'),
        'made'       => lang('Another run of the Site keeper has just made the same record.'),
        'repeated'   => lang('This duty did the same before.'),
        'own_words'  => lang('It repeats a source word for word, outside quotation marks, so it waits for a person.'),
        'own_words_quoted' => lang('It quotes too much of one source word for word, so it waits for a person.'),
        'own_words_unread' => lang('The site could not compare its words with its sources, so it waits for a person.'),
    );

    return $said[(string) $why] ?? '';
}

/**
 * Leaves a change of the keeper on its card with the reason. Whoever took it
 * gives it back, so a person can press; one that another worker took in the
 * meantime is not touched.
 *
 * @param array  $change ws_ai_changes row
 * @param string $said
 * @param bool   $taken  this caller took it (ws_change_apply())
 */
function ws_keeper_leave($change, $said, $taken = false)
{
    db_q("UPDATE ws_ai_changes SET status = 'pending', error = ?, decided_by = 0, decided_at = 0 WHERE id = ? AND status = ?", array(mb_substr((string) $said, 0, 250), (int) $change['id'], $taken ? 'applying' : 'pending'));
    ws_message_touch((int) $change['message_id']);
}

/**
 * Whose words held a change, after its reason, in the job as it is kept now:
 * the record was marked while the run went on.
 *
 * @param array  $job
 * @param string $why ws_keeper_apply_why()
 * @return string
 */
function ws_keeper_why_whose($job, $why)
{
    if ($why !== 'words') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');

    return ws_keeper_words_held_by((array) ws_assist_job((int) $job['id']), $why);
}

/**
 * The last look before the write (ws_change_apply()): the change is taken
 * already, so no other run has it.
 *
 * @param array $change ws_ai_changes row
 * @return string '' or what the card says
 */
function ws_keeper_write_refused($change)
{
    $job = ((int) ($change['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $change['assist_job_id']) : null;

    if (!$job || !ws_keeper_job_is($job)) {
        return '';
    }

    $why = ws_keeper_apply_why($job, $change, time(), true);
    // Nothing is asked here, and nobody comes back to it.
    $why = ($why === 'alone_waits') ? 'unasked' : $why;
    $said = ($why === '') ? '' : (ws_keeper_why_said($why) ?: ws_keeper_why_said('permission')) . ws_keeper_why_whose($job, $why);

    if ($said !== '') {
        ws_keeper_leave($change, $said, true);
    }

    return $said;
}

/**
 * Applies a change of the keeper's job, or leaves it as a proposal with the
 * reason on its card and in the job's log.
 *
 * @param array $job
 * @param array $actor  ws_site_keeper_viewer()
 * @param array $change ws_ai_changes row, pending
 * @param int   $item   its record's item
 * @return bool whether it was applied
 */
function ws_keeper_apply($job, $actor, $change, $item)
{
    $why = ws_keeper_apply_why($job, $change, time());

    // All else is settled: the last question is asked now, and the whole looked at again.
    if ($why === 'alone_waits') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_alone.php');
        $why = ws_keeper_news_alone_ask($job, $change, $item);

        if ($why === '') {
            $why = ws_keeper_apply_why($job, $change, time());
            $why = ($why === 'alone_waits') ? 'unasked' : $why;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    // The words of a page somebody has open, or that the Content rules leave
    // to a person, are not done, as its design is. The mark of words from
    // outside is no such rule: that change waits.
    if (((string) $change['record_type'] === 'page_text') && (($why === 'open')
        || (($why === '') && ws_content_rules_marked($change) && (ws_content_rules_outside_says($change, (string) $job['assistant']) === '')))) {
        ws_keeper_words_not($job, $change, $why ?: 'rules');

        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_words.php');
    $runs = in_array($why, array('own_words', 'own_words_quoted'), true) ? (array) ws_keeper_own_words_found($job, $change) : array();
    $error = ws_keeper_why_said($why) . ws_keeper_why_whose($job, $why) . ws_keeper_own_words_named($runs);

    if ($why === '') {
        ws_assist_applying(true);

        try {
            $done = ws_keeper_as_run($job, function () use ($job, $actor, $change) {
                return ws_keeper_words_within($job, ws_keeper_words_pages(array($change)), function () use ($actor, $change) {
                    return ws_change_apply($actor, (int) $change['id'], 'assist');
                });
            });
        } finally {
            ws_assist_applying(false);
        }

        if ($done['ok']) {
            // With the fields as they were written: a publication may have
            // got its Status and its date (ws_publish_change()).
            ws_keeper_written($job, array('fields' => (string) db_value("SELECT fields FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'")) + $change);
            ws_keeper_own_words_told($job, $change, $why, $item);
            ws_keeper_after_web_follow($job, $actor, $change, $item);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');
            ws_keeper_article_wake_set($job, $change, time());

            return true;
        }

        $error = (string) $done['error'];
    } elseif ($error !== '') {
        ws_keeper_leave($change, $error);

        // Kept with its time; the first tick after it takes it from there.
        if ($why === 'quiet') {
            ws_keeper_hold((int) $change['id'], ws_keeper_held_until(ws_keeper_held_act($change), time()));
        }
    }

    if ($error !== '') {
        ws_assist_log((int) $job['id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'],
            'record_id' => (int) $change['record_id'], 'error' => mb_substr($error, 0, 255)) + (($why === '') ? array() : array('why' => 'keeper_' . $why)) + ($runs ? array('own_words' => $runs[0]['words'], 'quoted' => ws_keeper_own_words_counted($runs)['quoted']) : array()), $item);
    }

    ws_keeper_own_words_told($job, $change, $why, $item);

    return false;
}

/**
 * Keeps with a change the run wrote whose write it was and what the record
 * held right after it. The run's own marks of these fields follow, so its
 * second change of the record is laid against its first; every other field
 * keeps the mark it was read with, so a person's change of it still shows.
 *
 * @param array $job
 * @param array $change the change as it was before the write
 */
function ws_keeper_written($job, $change)
{
    $row = db_item("SELECT record_id, snapshot FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'");
    $type = (string) $change['record_type'];
    $id = (int) ($row['record_id'] ?? 0);
    $now = array_intersect_key(($id > 0) ? (array) ws_keeper_record_marks($type, $id, ws_change_types()) : array(), array_flip(ws_assist_change_fields($change)));

    $rows = array();

    // What proves later that it is as this run left it. Kept with the entry
    // alone: the run's own marks (keeper_read) hold the record's fields.
    if (in_array($type, array('record_new', 'form'), true) && ($id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');
        $rows = ws_keeper_own_rows($id);
    } elseif (in_array($type, array('page_new', 'page', 'page_text', 'page_publish'), true) && ($id > 0)) {
        $rows = array('rows' => ws_keeper_page_rows($id));
    }

    db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(ws_keeper_marked_snapshot($row['snapshot'] ?? null, ws_keeper_mark_of($job, ws_site_keeper()) + array('wrote' => $now + $rows)), (int) $change['id']));

    ws_assist_config_change((int) $job['id'], function ($config) use ($type, $id, $now) {
        if (isset($config['keeper_read'][$type . ':' . $id])) {
            $config['keeper_read'][$type . ':' . $id] = $now + $config['keeper_read'][$type . ':' . $id];
        }

        return $config;
    });
}
