<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the page designs a flow's assistant job proposes (the
 * "Complete with an assistant" box's area "Page design").
 *
 * The page tools are the windows' own (designer_ai.php), each held to the
 * job's gate first. What they change is a page proposal under the work card's
 * message, as an answer's in a channel; the job counts it, waits for it and
 * closes it with its changes. It is pressed by whoever may change the page:
 * a designer who writes in the report channel, one of the people the box
 * names where it names them, all of them where it asks for everyone's yes.
 * Where the area is at "Applies" the job writes it at once, and whoever may
 * change the page takes it back within 7 days.
 *
 * What reaches past the page has no tool here: the design's own details and
 * variables, and pages, folders and forms the site lacks.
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
 * The page tools of a job: read for one that only looks, change for one that
 * adds to the page's proposal. Pure.
 *
 * @return array tool => read | change
 */
function ws_assist_design_tool_kinds()
{
    return array_fill_keys(array('read_page', 'find_components', 'find_collections', 'read_recipe', 'check_design'), 'read')
        + array_fill_keys(array('page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'page_details', 'replace_text_many',
            'place_component', 'bind_list', 'place_photo', 'draw_illustration'), 'change');
}

/**
 * What read_page tells a job of the fate of its page design. At "Applies" the
 * design is written once the answer is in, unless something asks for a person
 * (ws_assist_design_keep()); which it was is not known while the model
 * writes, so its words are to claim neither. Pure.
 *
 * @param string $level propose | apply, as ws_assist_gate() answers
 * @return string
 */
function ws_assist_design_level_told($level)
{
    $told = ' Its look is changed with the page tools (it tells how): the changes of a page are one proposal on this job\'s card, and ';

    return $told . (($level === 'apply')
        ? 'once you have answered it is written to the page at once, or waits on the card for a person where something asks for one. The site says which itself: write neither that the page was changed nor that it waits.'
        : 'the page stays as it is until a person applies it.');
}

/**
 * The page tools of a job, none where its area is off or the person it runs
 * for designs no pages; a box that only reads has the reading ones.
 *
 * @param array $row   the request
 * @param array $job
 * @param array $actor who the flow runs for, ws_ai_viewer()
 * @return array[]
 */
function ws_assist_design_tools($row, $job, $actor)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');

    if ((ws_assist_gate($job, 'page', 'read', 0, array(), 'page_design') === 'off') || !ws_design_ai() || !pg_design_ai_tools_allowed($row, ws_keeper_designer($job, $actor))) {
        return array();
    }

    $kinds = ws_assist_design_tool_kinds();
    $level = ws_assist_gate($job, 'page', 'design', 0, array(), 'page_design');
    $changes = in_array($level, array('propose', 'apply'), true);
    // A photo comes from find_photos, a tool of "Pictures and designs".
    $photos = in_array(ws_assist_gate($job, '', 'make', 0, array(), 'makes'), array('propose', 'apply'), true);
    $tools = array();

    foreach (pg_design_ai_tools() as $tool) {
        $name = (string) $tool['function']['name'];
        $kind = $kinds[$name] ?? '';

        if (($kind === '') || (($kind === 'change') && !$changes) || (($name === 'place_photo') && !$photos) || (($name === 'check_design') && !$changes)) {
            continue;
        }

        if (($name === 'read_page') && $changes) {
            $tool['function']['description'] .= ws_assist_design_level_told($level);
        }

        $tools[] = $tool;
    }

    return $tools;
}

/**
 * Whether read_page would read a page for a job: the gate it asks
 * (ws_assist_design_run()) and whether the job is given the tool at all. A
 * review by the second pair of eyes is not.
 *
 * @param array $job
 * @param int   $page_id
 * @return bool
 */
function ws_assist_design_reads($job, $page_id)
{
    if (ws_assist_gate($job, 'page', 'read', $page_id, array(), 'page_design') === 'off') {
        return false;
    }

    $review = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'running'
        AND note_text LIKE '" . e(WS_ASSIST_SECOND_MARK) . "%'");

    return ($review === 0) && in_array('read_page', array_map(function ($tool) {
        return $tool['function']['name'];
    }, ws_assist_design_tools(array('assist_job_id' => (int) $job['id']), $job, ws_ai_viewer((int) $job['actor_id']))), true);
}

/**
 * The changes of an answer as the job's limit counts them: each record's,
 * and each page's design as one. Pure.
 *
 * @param array $state
 * @return array key => change
 */
function ws_assist_design_counted($state)
{
    $out = (array) ($state['proposals']['changes'] ?? array());

    foreach ((array) ($state['proposals']['pages'] ?? array()) as $page) {
        $out['page_design:update:' . (int) $page['page_id']] = $page;
    }

    // Scheduled actions, drafted and still to be drafted (assist_work.php).
    foreach (array_merge(array_values((array) ($state['proposals']['scheduled'] ?? array())), array_values((array) ($state['scheduled_todo'] ?? array()))) as $n => $draft) {
        $out['flow:draft:' . $n] = array();
    }

    // Others' live pages it changed (assist_live.php).
    foreach ((array) ($state['live_edits'] ?? array()) as $id) {
        $out['live_page:update:' . (int) $id] = array();
    }

    return $out;
}

/**
 * How a page is changed, as the first page read tells it, less the line on
 * what a job has no tool for. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_assist_design_guide($text)
{
    return implode("\n", array_filter(explode("\n", (string) $text), function ($line) {
        return strpos($line, 'add_site_part') === false;
    }));
}

/**
 * Runs a page tool of a job behind its gate.
 *
 * @param array  $row   the request
 * @param array  $state by reference: proposals, pages_read
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return array what the model is told
 */
function ws_assist_design_run($row, &$state, $job, $name, $args)
{
    $kind = ws_assist_design_tool_kinds()[(string) $name] ?? '';

    // The second pair of eyes looks at the records of the proposals alone.
    if (($kind === '') || ws_assist_second_is($row)) {
        return array('error' => 'There is no tool named ' . $name . ' in this job.');
    }

    if (!ws_design_ai()) {
        return array('error' => 'Pages cannot be changed on this site.');
    }

    $args = (array) $args;
    $page_id = (int) ($args['page_id'] ?? 0);
    $refused = function ($action) use ($job, $name, $page_id) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => $name, 'record_type' => 'page', 'action' => $action, 'record_id' => $page_id));

        return array('error' => ($action === 'other') ? 'This turn is about the record in hand only. Leave other pages; each one of the list comes in its own turn.'
            : 'Outside the job\'s permission: this page\'s design cannot be ' . (($action === 'read') ? 'read' : 'changed') . ' in this job. Leave it and go on.');
    };

    // A turn of a list works on its page in hand; another is only read.
    if (($kind === 'change') && isset($state['record']) && ($state['record'] !== 'page:' . $page_id)) {
        return $refused('other');
    }

    if (ws_assist_gate($job, 'page', 'read', $page_id, array(), 'page_design') === 'off') {
        return $refused('read');
    }

    if ($kind === 'change') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
        $held = ws_keeper_mend_refused($job, $page_id);

        if ($held !== '') {
            return array('error' => $held);
        }

        // What it sets is asked by name: a page's address is harder to take back.
        $fields = array_values(array_diff(array_map('strval', array_keys($args)), array('page_id')));

        if (!in_array(ws_assist_gate($job, 'page', 'design', $page_id, $fields, 'page_design'), array('propose', 'apply'), true)) {
            $rest = array_values(array_diff($fields, array('address')));

            return (($rest !== $fields) && $rest && in_array(ws_assist_gate($job, 'page', 'design', $page_id, $rest, 'page_design'), array('propose', 'apply'), true))
                ? array('error' => 'Outside the job\'s permission: the page\'s address. Send the call again without address; nothing of it was changed.') : $refused('update');
        }

        if (($name === 'place_photo') && (ws_assist_gate($job, '', 'make', 0, array(), 'makes') !== 'propose')) {
            return $refused('update');
        }

        $over = ws_assist_change_refusal(ws_assist_design_counted($state), 'page_design:update:' . $page_id, (int) ($state['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT));

        if ($over !== '') {
            if (empty($state['limit_logged'])) {
                $state['limit_logged'] = 1;
                ws_assist_log((int) $job['id'], 'stopped', array('why' => 'changes'));
            }

            return array('error' => $over);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

    // Read again: a person who left the team after the gate changes nothing.
    $actor = ws_ai_asker($row, ws_ai_viewer((int) $job['actor_id']));

    if (!$actor) {
        return array('error' => 'The person the flow runs for is no longer a member of the workspace.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    $told = pg_design_ai_tool_run($row, $state, $name, $args, ws_keeper_designer($job, $actor));

    if (isset($told['how_to_change'])) {
        $told['how_to_change'] = ws_assist_design_guide($told['how_to_change']);
    }

    // A page read in parts is one line of the job record.
    if (($name === 'read_page') && empty($told['error']) && empty($state['design_seen'][$page_id])) {
        $state['design_seen'][$page_id] = 1;
        ws_ai_seen_record($state, 'page', $page_id);
        $title = (string) $told['page_name'];
        $item = isset($state['item']) ? (($state['record'] === 'page:' . $page_id) ? (int) $state['item'] : 0) : ws_assist_item($job, 'page', $page_id, $title);
        ws_assist_log((int) $job['id'], 'record_read', array('record_type' => 'page', 'record_id' => $page_id, 'title' => $title), $item);
    }

    return $told;
}

/**
 * The page designs of an answer, kept under the work card's message (from
 * ws_assist_deliver()), each a line of the job record and its page's item. A
 * further request's take the place of the ones that wait for the same page. A
 * trial keeps none and says which it would have proposed.
 *
 * @param array   $row     the request
 * @param array   $job
 * @param array[] $pages   the conversation's: page_id, ops, summary
 * @param string  $text    the answer: a proposal without a summary takes its first words
 * @param array   $channel the report channel
 */
function ws_assist_design_keep($row, $job, $pages, $text, $channel)
{
    ws_assist_design_store($row, $job, $pages, $text, $channel);

    if ($pages && $job) {
        ws_assist_design_go_on($row, $job);
    }
}

/**
 * The part of ws_assist_design_keep() that only writes proposals, their items
 * and lines: nothing is applied, so it may stand in the answer's transaction
 * (assist_finish.php).
 *
 * @param array   $row
 * @param array   $job
 * @param array[] $pages
 * @param string  $text
 * @param array   $channel
 */
function ws_assist_design_store($row, $job, $pages, $text, $channel)
{
    if (!$pages || !$job || ws_assist_second_is($row) || !ws_design_ai()) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $actor = ws_ai_viewer((int) $job['actor_id']);
    $app = ws_ai_app();

    foreach ((array) $pages as $page) {
        $page_id = (int) $page['page_id'];
        $ref = $actor ? ws_assist_record_ref($actor, 'page', $page_id) : null;
        $values = array('design' => 0, 'record_type' => 'page', 'record_id' => $page_id);

        // Asked again: the rights and the box may have changed since the tool.
        $level = $ref ? ws_assist_gate($job, 'page', 'design', $page_id, ws_assist_design_fields($page['ops']), 'page_design') : 'off';

        if (!in_array($level, array('propose', 'apply'), true)) {
            ws_assist_log((int) $job['id'], 'refused', array('tool' => 'page_set', 'action' => 'update') + $values);
            continue;
        }

        if (empty($job['trial'])) {
            if ((string) ($page['summary'] ?? '') === '') {
                $page['summary'] = pg_design_ai_first_words(pg_design_ai_answer_words((string) $text), 300);
            }

            $last = (int) db_value("SELECT MAX(id) FROM design_proposals WHERE request_id = '" . (int) $row['id'] . "'");
            $kept = pg_design_ai_store_proposals($row, array($page), (string) $row['agent'], $app ? (int) $app['id'] : 0, (int) $channel['id'], (int) $job['message_id']);
            $values['design'] = (int) db_value("SELECT MAX(id) FROM design_proposals WHERE request_id = '" . (int) $row['id'] . "' AND id > '" . $last . "'");

            if (!$kept['ok'] || ($values['design'] <= 0)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');

                if (ws_keeper_job_is($job)) {
                    ws_keeper_mend_not($job, 0, $page_id, 'failed', (string) $kept['error']);
                } else {
                    ws_assist_log((int) $job['id'], 'not_applied', array('error' => mb_substr((string) $kept['error'], 0, 200)) + $values);
                }

                continue;
            }

            ws_assist_design_set_aside($job, lang('Replaced'), $page_id, (int) $row['id']);
        }

        $item = ws_assist_item($job, 'page', $page_id, (string) $ref['label'], 'proposed');
        ws_assist_log((int) $job['id'], 'proposed', $values, $item);
    }
}

/**
 * What becomes of the page designs an answer brought: each that still waits
 * is applied where the box applies, or given to the checks of the Site keeper.
 *
 * @param array $row the request
 * @param array $job
 */
function ws_assist_design_go_on($row, $job)
{
    if (!ws_design_ai() || !pg_schema_has('design_proposals', 'request_id')) {
        return;
    }

    $designs = (array) db_items("SELECT id, page_id, ops FROM design_proposals WHERE request_id = '" . (int) $row['id'] . "' AND status = 'pending' ORDER BY id");

    if (!$designs) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $actor = ws_ai_viewer((int) $job['actor_id']);

    foreach ($designs as $design) {
        $id = (int) $design['id'];
        $page_id = (int) $design['page_id'];
        $level = $actor ? ws_assist_gate($job, 'page', 'design', $page_id, ws_assist_design_fields(json_decode((string) $design['ops'], true)), 'page_design') : 'off';

        // With a second pair of eyes nothing is applied by the job.
        $wait = ($level === 'apply') ? ws_assist_design_rules_wait($row) : 0;

        // The Site keeper does not ask again for what a person turned down.
        if (ws_keeper_job_is($job)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');

            if (in_array((string) $design['ops'], ws_keeper_dismissed_designs($page_id), true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
                ws_keeper_mend_not($job, $id, $page_id, 'again');
                continue;
            }
        }

        // The Site keeper asks nobody: it goes on by its own checks.
        if (($level === 'apply') && ws_keeper_job_is($job)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
            ws_keeper_mend_kept($job, $id, $page_id, $wait > 0, time());
            continue;
        }

        if ($wait > 0) {
            ws_assist_design_noted($id, array('rules_wait' => $wait));
        } elseif (($level === 'apply') && (ws_assist_job_settings($job)['second']['assistant'] === '')) {
            ws_assist_design_write($job, $id, $actor, true);
        }
    }
}

/**
 * Why a page's design waits for a person though its box applies: it writes
 * what visitors read, as a page's text does (content_rules.php).
 *
 * @param array $row ws_ai_requests, the job's
 * @return int the mark of ws_content_rules_stamp(), 0 for none
 */
function ws_assist_design_rules_wait($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $kept = ws_content_rules_stamp($row, array('type' => 'page', 'action' => 'update', 'fields' => array(array('name' => 'words', 'to' => 'design')), 'snapshot' => null));

    return (int) ($kept['rules_wait'] ?? 0);
}

/**
 * Notes something of a job's page proposal with it: by_job, rules_wait.
 *
 * @param int   $id design_proposals
 * @param array $note
 */
function ws_assist_design_noted($id, $note)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    $steps = (array) json_decode((string) (pg_design_ai_proposal((int) $id)['steps'] ?? ''), true);
    db_q("UPDATE design_proposals SET steps = ? WHERE id = ?", array((string) json_encode($note + $steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $id));
}

/**
 * The names of the page's settings a proposal writes, for the gate. Pure.
 *
 * @param array $ops
 * @return string[]
 */
function ws_assist_design_fields($ops)
{
    $out = array();

    foreach ((array) $ops as $op) {
        $out += ((string) ($op['op'] ?? '') === 'page_details') ? array_diff_key((array) $op, array('op' => 1)) : array();
    }

    return array_map('strval', array_keys($out));
}

/**
 * Runs a write of a page for a job: the page's save names the signed-in
 * person in the Site Log, and a job has none. The Site keeper's is named by
 * its run and designs by its permission (site_keeper_mend.php).
 *
 * @param array    $job
 * @param array    $user in whose name
 * @param callable $do   function ($user)
 * @return mixed what it answers
 */
function ws_assist_design_lent($job, $user, $do)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    $was = ws_assist_applying();
    $lent = !isset($_SESSION['sessionusername']);

    if ($lent) {
        $_SESSION['sessionusername'] = ws_keeper_job_is($job) ? ws_keeper_run_name(ws_keeper_mark_of($job, ws_site_keeper()))
            : (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $user['id'] . "'");
    }

    ws_assist_applying(true);

    try {
        return $do(ws_keeper_designer($job, $user));
    } finally {
        ws_assist_applying($was);

        if ($lent) {
            unset($_SESSION['sessionusername']);
        }
    }
}

/**
 * Writes a page design of a job: at once in the name of the person it runs
 * for, or once its approvals are there. What cannot be written now (the page
 * is open in the Studio) stays a proposal, with the reason in the job record;
 * its approvals start again.
 *
 * @param array $job
 * @param int   $id     design_proposals
 * @param array $user   in whose name
 * @param bool  $by_job the job applies it itself: it may be taken back
 * @return array ok, error, stale, decision_id, as ws_change_apply() answers
 */
function ws_assist_design_write($job, $id, $user, $by_job)
{
    // Cut in the middle of this write before: a person decides.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');

    if (($by_job && ws_assist_cut_once($job, -(int) $id)) || (ws_assist_finishing() && !ws_assist_finish_takes(-(int) $id))) {
        return array('ok' => false, 'error' => '', 'stale' => false, 'decision_id' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $done = ws_assist_design_lent($job, $user, function ($user) use ($id) {
        return pg_design_ai_apply_to_page($user, (int) $id);
    });

    // A design has no state of being written: one that stays is not cut.
    if (ws_assist_finishing()) {
        ws_assist_finish_takes(0);
    }

    $row = pg_design_ai_proposal((int) $id);

    if (!$done['ok'] && ws_keeper_job_is($job)) {
        // Its own line says it is not done (ws_keeper_design_checked()).
        return array('ok' => false, 'error' => (string) $done['error'], 'stale' => ((string) ($row['status'] ?? '') === 'stale'), 'decision_id' => 0);
    }

    if (!$done['ok']) {
        ws_assist_log((int) $job['id'], 'not_applied', array('change' => -(int) $id, 'design' => (int) $id, 'waits' => 1, 'record_type' => 'page', 'record_id' => (int) ($row['page_id'] ?? 0), 'error' => mb_substr((string) $done['error'], 0, 255)));
    } elseif ($by_job) {
        ws_assist_design_noted((int) $id, array('by_job' => 1));
    }

    return array('ok' => (bool) $done['ok'], 'error' => (string) $done['error'], 'stale' => ((string) ($row['status'] ?? '') === 'stale'), 'decision_id' => 0);
}

/**
 * May this page design, which a job applied itself, still be taken back by
 * whoever may change the page? Pure.
 *
 * @param array $row design_proposals
 * @param int   $now
 * @return bool
 */
function ws_assist_design_undo_open($row, $now)
{
    return ((string) $row['status'] === 'applied') && ((string) ($row['applied_to'] ?? '') === 'page') && (strpos((string) $row['steps'], '{"by_job":1') === 0)
        && ((int) $now - (int) $row['decided_at'] <= WS_AGENT_UNDO_SECONDS);
}

/**
 * The page designs a job applied that a person may take back, newest first.
 *
 * @param array $viewer
 * @param array $job
 * @return int[]
 */
function ws_assist_design_undo_ids($viewer, $job)
{
    $out = array();

    foreach ((array) (pg_schema_has('design_proposals', 'request_id') ? db_items("SELECT p.* FROM ws_ai_requests r JOIN design_proposals p ON p.request_id = r.id
        WHERE r.assist_job_id = '" . (int) $job['id'] . "' AND p.status = 'applied' ORDER BY p.decided_at DESC, p.id DESC") : array()) as $row) {
        if (ws_assist_design_undo_open($row, time()) && ws_design_ai() && ws_assist_design_may($viewer, $row, (int) $job['id'], true)) {
            $out[] = (int) $row['id'];
        }
    }

    return $out;
}

/**
 * Does the box ask for more than one yes, or for all or nothing?
 *
 * @param int $job_id
 * @return bool
 */
function ws_assist_design_several($job_id)
{
    $job = ws_assist_job((int) $job_id);
    $settings = $job ? ws_assist_job_settings($job) : null;

    return $job && ((ws_assist_approvals_need($settings['deciders']) > 1) || ($settings['partial'] === 'none'));
}

/**
 * A person's press on a page design where the box asks for more than one yes,
 * or for all or nothing: counted with the job's other changes
 * (ws_assist_decide_count()), whose ids are the positive ones.
 *
 * @param array  $user
 * @param array  $row      design_proposals, pending
 * @param int    $job_id
 * @param string $decision apply | dismiss
 * @return array|null as ws_assist_decide() answers; null where one press decides
 */
function ws_assist_design_press($user, $row, $job_id, $decision)
{
    if (ws_assist_deciding() || ws_assist_applying() || ((string) $row['status'] !== 'pending') || !ws_assist_design_several($job_id)) {
        return null;
    }

    $job = ws_assist_job((int) $job_id);

    if (($decision === 'apply') && in_array((int) $user['id'], ws_assist_approvals_of(ws_assist_log_lines((string) $job['log']), -(int) $row['id']), true)) {
        return array('ok' => false, 'error' => lang('You have already approved this change.'), 'stale' => false, 'decision_id' => 0);
    }

    return ws_assist_decide_count($user, $job, ws_assist_job_settings($job), -(int) $row['id'], $decision);
}

/**
 * The approvals a page design has, as the card writes them: "1 / 2 approvals
 * (Ayşe)", '' where one press decides.
 *
 * @param array $job
 * @param int   $id design_proposals
 * @return array label, ids (who approved)
 */
function ws_assist_design_approvals($job, $id)
{
    $settings = ws_assist_job_settings($job);
    $ids = ws_assist_approvals_of(ws_assist_log_lines((string) $job['log']), -(int) $id);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');

    return array('ids' => $ids, 'label' => ws_assist_approvals_label(count($ids), ws_assist_approvals_need($settings['deciders']), array_map('ws_person_name', $ids), $settings['partial'] === 'none',
        ws_assist_decide_waits_label(ws_assist_decide_waits($job))));
}

/**
 * The page designs jobs proposed, as rows of their changes: their id is
 * negative, as they stand in a table of their own.
 *
 * @param int[] $job_ids
 * @return array[] id, assist_job_id, record_type, record_id, status, error, fields
 */
function ws_assist_design_rows($job_ids)
{
    $ids = array_filter(array_map('intval', (array) $job_ids));

    if (!$ids || !pg_schema_has('design_proposals', 'request_id')) {
        return array();
    }

    return array_map('ws_assist_design_row', (array) db_items("SELECT p.id, p.page_id, p.status, p.error, p.ops, p.steps, r.assist_job_id FROM ws_ai_requests r
        JOIN design_proposals p ON p.request_id = r.id WHERE r.assist_job_id IN (" . implode(',', $ids) . ") ORDER BY p.id"));
}

/**
 * One page design as a row of a job's changes. Pure but for lang().
 *
 * @param array $row id, page_id, status, error, assist_job_id
 * @return array
 */
function ws_assist_design_row($row)
{
    $status = (string) $row['status'];

    return array(
        'id'            => -(int) $row['id'],
        'assist_job_id' => (int) $row['assist_job_id'],
        'record_type'   => 'page_design',
        'record_id'     => (int) $row['page_id'],
        'status'        => ($status === 'reverted') ? 'undone' : $status,
        // What of the page the change no longer finds is told in the Studio.
        'error'         => ($status === 'stale') ? lang('No longer fits the page; ask again.') : (($status === 'dismissed') ? (string) $row['error'] : ''),
        'fields'        => '',
        'ops'           => (string) ($row['ops'] ?? ''),
        'rules_wait'    => (int) (((array) json_decode((string) ($row['steps'] ?? ''), true))['rules_wait'] ?? 0),
    );
}

/**
 * How many page designs a job proposed, or every job since a time.
 *
 * @param int    $job_id 0 for every job
 * @param string $status '' for any
 * @param int    $since
 * @return int
 */
function ws_assist_design_count($job_id, $status = '', $since = 0)
{
    if (!pg_schema_has('design_proposals', 'request_id')) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_ai_requests r JOIN design_proposals p ON p.request_id = r.id
        WHERE " . (((int) $job_id > 0) ? "r.assist_job_id = '" . (int) $job_id . "'" : 'r.assist_job_id > 0')
        . (($status !== '') ? " AND p.status = '" . e($status) . "'" : '') . (((int) $since > 0) ? " AND p.created_at >= '" . (int) $since . "'" : ''));
}

/**
 * Closes the page designs of a job that still wait.
 *
 * @param array  $job
 * @param string $why     the line the card shows
 * @param int    $page_id one page's alone, 0 for all
 * @param int    $but     a request whose own stay
 * @param int    $id      one proposal alone, 0 for all
 * @param int    $by      the person who refused, 0 for nobody
 * @return int how many
 */
function ws_assist_design_set_aside($job, $why, $page_id = 0, $but = 0, $id = 0, $by = 0)
{
    if (!pg_schema_has('design_proposals', 'request_id')) {
        return 0;
    }

    db("UPDATE design_proposals p JOIN ws_ai_requests r ON r.id = p.request_id
        SET p.status = 'dismissed', p.error = '" . e(mb_substr((string) $why, 0, 250)) . "', p.decided_by = '" . (int) $by . "', p.decided_at = '" . time() . "'
        WHERE r.assist_job_id = '" . (int) $job['id'] . "' AND p.status = 'pending' AND r.id <> '" . (int) $but . "'" . (((int) $page_id > 0) ? " AND p.page_id = '" . (int) $page_id . "'" : '')
        . (((int) $id > 0) ? " AND p.id = '" . (int) $id . "'" : ''));

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * May a person apply or set aside a page design of a job? Who may change the
 * page's design and writes in the report channel; where the box names people,
 * one of them. An application never does.
 *
 * @param array $user a signed-in person
 * @param array $row  design_proposals
 * @param int   $job_id
 * @param bool  $undo   to take back what the job applied: the page's right alone
 * @return bool
 */
function ws_assist_design_may($user, $row, $job_id, $undo = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    $job = ws_assist_job((int) $job_id);
    $viewer = ($job && empty($user['app_id'])) ? ws_ai_viewer((int) $user['id']) : null;

    // The job writes what was decided, or what its box lets it apply.
    if (ws_assist_applying()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');

        return $viewer && pg_design_ai_user_may(ws_keeper_designer($job, $viewer)) && ws_change_allowed($viewer, 'page', (int) $row['page_id']);
    }

    $channel = $viewer ? ws_channel((int) $row['channel_id']) : null;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    // A design of the Site keeper's is an administrator's to decide, as its
    // other proposals are.
    if ($job && ws_keeper_job_is($job) && !ws_keeper_decides($viewer, array('channel_id' => $job['channel_id'], 'record_type' => 'page', 'record_id' => $row['page_id']))) {
        return false;
    }

    if (!$channel || !ws_can_post_channel($viewer, $channel) || !pg_design_ai_user_may($viewer) || !ws_change_allowed($viewer, 'page', (int) $row['page_id'])) {
        return false;
    }

    $deciders = ws_assist_job_settings($job)['deciders'];

    return $undo || ($deciders['kind'] !== 'chosen') || in_array((int) $viewer['id'], $deciders['ids'], true);
}

/**
 * A page design of a job was decided, or no longer fits its page: the job
 * record says so and the job goes on once nothing waits.
 *
 * @param array $row    design_proposals
 * @param int   $job_id
 */
function ws_assist_design_decided($row, $job_id)
{
    $now = db_item("SELECT id, page_id, status, error, '" . (int) $job_id . "' AS assist_job_id FROM design_proposals WHERE id = '" . (int) $row['id'] . "'");

    if (!is_array($now) || ((string) $now['status'] === 'pending') || !ws_assist_ready()) {
        return;
    }

    ws_assist_log((int) $job_id, 'decided', array('design' => (int) $now['id'], 'record_type' => 'page', 'record_id' => (int) $now['page_id'], 'status' => ws_assist_design_row($now)['status']));

    if (!ws_assist_applying()) {
        ws_assist_job_settle((int) $job_id);
    }
}

/**
 * What the workspace says under a page design of a job in place of its own
 * line: who it waits for, or that nobody closed it. Pure but for lang().
 *
 * @param array $row      design_proposals
 * @param bool  $may      the reader may press it
 * @param bool  $designer the reader designs pages, and the job names others
 * @return string '' for the screen's own line
 */
function ws_assist_design_told($row, $may, $designer = false)
{
    if ((string) $row['status'] === 'applied') {
        return ws_assist_design_undo_open($row, 0) ? lang('Applied by the job itself; it can be taken back for 7 days.') : '';
    }

    if (((string) $row['status'] === 'pending') && !$may) {
        return $designer ? lang('Only the people the job names decide on this change.') : lang('It waits for somebody who may change the page.');
    }

    return (((string) $row['status'] === 'dismissed') && ((int) $row['decided_by'] === 0)) ? (string) $row['error'] : '';
}

/**
 * What a job's page design says it does. A design without a summary has the
 * first words of the assistant's answer, which was written before the design
 * was decided and may say that it waits: once it is decided they stand under
 * a line that says so, as in the job's summary (ws_assist_words_now()). Pure but for
 * lang().
 *
 * @param array $row design_proposals
 * @return string
 */
function ws_assist_design_summary($row)
{
    $summary = (string) $row['summary'];

    return (($summary === '') || ((string) $row['status'] === 'pending')) ? $summary : lang('Written when it was proposed:') . "\n" . $summary;
}

/**
 * The sentence at the card's foot for a reader who may press none of the page
 * designs that wait, '' where they may or none waits.
 *
 * @param array   $viewer
 * @param array[] $changes ws_assist_design_rows() of the job
 * @param array   $job
 * @return string
 */
function ws_assist_design_waits($viewer, $changes, $job)
{
    $pending = array_filter((array) $changes, function ($change) {
        return $change['status'] === 'pending';
    });

    foreach ($pending as $change) {
        if (ws_assist_design_may($viewer, array('page_id' => $change['record_id'], 'channel_id' => (int) $job['channel_id']), (int) $job['id'])) {
            return '';
        }
    }

    if (!$pending) {
        return '';
    }

    return (ws_design_ai() && pg_design_ai_user_may($viewer)) ? lang('The page design waits for the people the job names.') : lang('The page design waits for somebody who may change the page.');
}

/**
 * Why a design that waits was not applied by the job, for its card.
 *
 * @param array $change ws_assist_design_row()
 * @return string
 */
function ws_assist_design_waits_says($change)
{
    if (((string) $change['status'] !== 'pending') || (($change['rules_wait'] ?? 0) === 0)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    return ws_content_rules_card_says(array('assist_job_id' => $change['assist_job_id'], 'snapshot' => json_encode(array('rules_wait' => $change['rules_wait']))), 'apply');
}

/**
 * The card's row of a page design: what became of it. Its buttons stand in
 * the proposal under the card. Pure but for lang().
 *
 * @param string $title  the page's, as the reader may see it
 * @param array  $change ws_assist_design_row()
 * @return array
 */
function ws_assist_design_card_row($title, $change)
{
    $pills = array(
        'pending'   => array('label' => lang('Proposal'), 'tone' => 'amber'),
        'applied'   => array('label' => lang('Applied'), 'tone' => 'teal'),
        'undone'    => array('label' => lang('Undone'), 'tone' => 'gray'),
        'dismissed' => array('label' => lang('Dismissed'), 'tone' => 'rose'),
    );
    $said = ((string) $change['status'] === 'pending') ? array(lang('decided under this card'), (string) ($change['approvals'] ?? ''), empty($change['cut']) ? '' : ws_assist_cut_says()) : array((string) $change['error']);
    $line = implode(' · ', array_filter(array_merge(array(lang('Page design')), $said), 'strlen'));

    return array('kind' => 'change', 'title' => (string) $title, 'line' => $line, 'tile' => ws_assist_card_tile('page'),
        'pill' => $pills[(string) $change['status']] ?? array('label' => lang('Not applied'), 'tone' => 'rose'), 'change' => 0, 'buttons' => array());
}

/**
 * Why a box may not be published: it proposes page designs and none of the
 * people it names to decide may change one, or one of them may not where it
 * asks for everyone's yes. '' for a publisher who designs
 * none: their box proposes none.
 *
 * @param array $viewer
 * @param array $config the box's settings
 * @return string
 */
function ws_assist_design_publish_refusal($viewer, $config)
{
    $settings = ws_step_assist_normalize($config);
    $proposes = in_array((string) $settings['areas']['page_design'], array('propose', 'apply'), true);

    if (($settings['deciders']['kind'] !== 'chosen') || !$proposes || !ws_design_ai() || !pg_design_ai_user_may($viewer)) {
        return '';
    }

    $ids = $settings['deciders']['ids'];
    $cannot = array_values(array_filter($ids, function ($id) {
        return !pg_design_ai_user_may(ws_ai_viewer((int) $id));
    }));

    if (!$cannot || (($settings['deciders']['need'] !== 'all') && (count($cannot) < count($ids)))) {
        return '';
    }

    if (count($cannot) < count($ids)) {
        return lang(array('string' => 'Everyone has to approve its proposals, and {var:1} may not change a page\'s design, which takes the Designer role: choose who decides again on “Limits and approval”, or turn “Page design” off on the Permissions tab.', 'vars' => ws_person_name($cannot[0])));
    }

    return lang('None of the people who decide on its proposals may change a page\'s design, which takes the Designer role: choose somebody who may on “Limits and approval”, or turn “Page design” off on the Permissions tab.');
}
