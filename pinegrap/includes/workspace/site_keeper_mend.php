<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the mend of the Site keeper's duty "Mend the pages": a page's
 * design a run of it writes by itself, inside the permission.
 *
 * A design is no change of the catalogue (ws_ai_changes) but a proposal of
 * its own (design_proposals, assist_design.php), so it does not pass
 * ws_keeper_apply(). The same questions are asked here before it is written:
 * the run and the keeper still at work, its assistant tested, the trial week,
 * words from outside, the page open in the Studio, the second check. And two
 * of this duty: only the page the site gave this run, and only with a cause
 * that was seen on it (page_mending.php).
 *
 * What the site keeps of a mend is a row of config_text. After five whole
 * days the general job reads the same counts again and, when they did not
 * fall, puts the page back as it was, writes the lesson into the duty's
 * notebook and hands the page over as a task. No assistant is asked.
 *
 * Loaded by the function that calls it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');

/** The settings text of the mends, JSON, and how many are kept. */
define('WS_KEEPER_MENDS_ROW', 'ws_site_keeper_mends');
define('WS_KEEPER_MENDS_KEPT', 40);

/** A design's number for the second check, which reads changes by "#<id>". */
define('WS_KEEPER_DESIGN_NUMBERS', 3000000000);

/**
 * The viewer a keeper's job designs pages as: with the Designer role while
 * the stored permission lets this duty change a page's design, else as given.
 * It is handed to the page functions alone; the keeper's own viewer keeps its
 * role for everything else. Pure.
 *
 * @param array|null $duty   ws_mend_job_duty()
 * @param array|null $viewer
 * @return array|null
 */
function ws_keeper_designer_by($duty, $viewer)
{
    return (is_array($viewer) && is_array($duty) && in_array($duty['areas']['page_design'] ?? 'off', array('propose', 'apply'), true)) ? array('role' => 1) + $viewer : $viewer;
}

/**
 * ws_keeper_designer_by() of a job; the viewer of a person's job as given.
 *
 * @param array|null $job
 * @param array|null $viewer
 * @return array|null
 */
function ws_keeper_designer($job, $viewer)
{
    return is_array($job) ? ws_keeper_designer_by(ws_mend_job_duty($job), $viewer) : $viewer;
}

/**
 * Why a run may not change this page: one the site did not give it, or one
 * at which it named no cause it saw; '' when it may. Pure.
 *
 * @param array   $given   the job's `mend`: element => page_id, ...
 * @param array[] $causes  the values of its lines `cause`
 * @param int     $page_id 0 for a shared component, which stands on many pages
 * @return string page, cause or ''
 */
function ws_keeper_mend_why(array $given, array $causes, $page_id)
{
    $of_page = array_filter($given, function ($row) use ($page_id) {
        return ((int) $page_id > 0) && ((int) $row['page_id'] === (int) $page_id);
    });

    if (!$of_page) {
        return 'page';
    }

    foreach ($causes as $cause) {
        if (isset($of_page[(string) ($cause['element'] ?? '')]) && ((string) ($cause['cause'] ?? 'not_verified') !== 'not_verified')) {
            return '';
        }
    }

    return 'cause';
}

/**
 * What a job was given and what it saw, as its row holds it now.
 *
 * @param int $job_id
 * @return array given, causes
 */
function ws_keeper_mend_of($job_id)
{
    $row = db_item("SELECT config, log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'");
    $causes = array_filter(ws_assist_log_lines((string) ($row['log'] ?? '')), function ($line) {
        return $line['kind'] === 'cause';
    });

    return array('given' => (array) (json_decode((string) ($row['config'] ?? ''), true)['mend'] ?? array()), 'causes' => array_values(array_column($causes, 'values')));
}

/**
 * What a page tool that changes something is told in a keeper's job, '' to go
 * on. Asked by ws_assist_design_run().
 *
 * @param array $job
 * @param int   $page_id
 * @return string
 */
function ws_keeper_mend_refused($job, $page_id)
{
    if (!ws_keeper_job_is($job)) {
        return '';
    }

    $of = ws_keeper_mend_of((int) $job['id']);
    $why = ws_keeper_mend_why($of['given'], $of['causes'], $page_id);

    return ($why === '') ? '' : (($why === 'page') ? 'Only the page read_stuck_pages gave in this run is changed, and no shared component. Leave this one.'
        : 'Name the cause you saw on this page with name_stuck_cause first. Without one nothing is changed.');
}

/**
 * Why a mend was not made, for the run's record. Pure but for lang().
 *
 * @param string $why
 * @return string
 */
function ws_keeper_mend_said($why)
{
    $said = array(
        'page'   => lang('It is not the page this run was given.'),
        'cause'  => lang('No cause was seen on it.'),
        'never'  => lang('A page of this kind is never changed by the Site keeper.'),
        'closed' => lang('The page was mended before, and that is still being looked at or did not help twice.'),
        'person' => lang('A person took an earlier mend of this page back.'),
        'again'  => lang('A person turned the same design down before.'),
        'rules'  => lang('The Content rules leave this text to a person.'),
        'failed' => lang('The page could not be saved.'),
    );

    return $said[(string) $why] ?? ws_keeper_why_said($why);
}

/**
 * Whether what holds a mend back leaves it on its card for a person, as the
 * keeper's other changes are left: in the trial week, after words from
 * outside and where a person turned a design of the page down. All else is not done, as a keeper asks nobody. Pure.
 *
 * @param string $why
 * @return bool
 */
function ws_keeper_mend_waits($why)
{
    return in_array((string) $why, array('trial', 'words', 'dismissed'), true);
}

/**
 * Why a page's design is not written now, '' when it may be. Everything is
 * read anew.
 *
 * @param array $job
 * @param int   $page_id
 * @param int   $now
 * @return string a code of ws_keeper_mend_said() or ws_keeper_why_said()
 */
function ws_keeper_mend_held($job, $page_id, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    $keeper = ws_site_keeper();
    $kept = ws_assist_job((int) $job['id']);
    $duty = ws_mend_job_duty($job);

    if (!$duty || !$kept || ((string) $kept['status'] !== 'running') || !ws_flow_run_open((string) db_value("SELECT status FROM ws_flow_runs WHERE id = '" . (int) $job['run_id'] . "'"))) {
        return 'stopped';
    }

    if (ws_site_keeper_assistant_refusal((string) $keeper['assistant']) !== '') {
        return 'assistant';
    }

    $of = ws_keeper_mend_of((int) $job['id']);
    $why = ws_keeper_mend_why($of['given'], $of['causes'], $page_id);
    $why = ($why === '') && (ws_mend_never(ws_mend_page($page_id), ws_mend_settings(json_decode(pg_config_text(WS_MEND_SETTINGS), true))) !== '') ? 'never' : $why;
    $why = ($why === '') ? ws_keeper_mend_page_closed(ws_keeper_mends(), $page_id) : $why;

    if ($why !== '') {
        return $why;
    }

    if (ws_keeper_permission($keeper)['trial_until'] > (int) $now) {
        return 'trial';
    }

    if (ws_outside_words_read($kept) && empty($duty['outside_texts'])) {
        return 'words';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');

    if (ws_keeper_dismissed_designs($page_id)) {
        return 'dismissed';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

    return pg_collab_may_edit_page('', (int) $page_id) ? '' : 'open';
}

/**
 * A page's design of a keeper's answer whose permission says "Applies", kept
 * as a proposal a moment ago: it goes to the second check, is left on its
 * card, or is closed with its line in the record.
 *
 * @param array $job
 * @param int   $id      design_proposals
 * @param int   $page_id
 * @param bool  $rules   the Content rules leave it to a person
 * @param int   $now
 */
function ws_keeper_mend_kept($job, $id, $page_id, $rules, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
    $why = ws_keeper_mend_held($job, $page_id, $now) ?: ($rules ? 'rules' : '');
    $second = ($why === '') ? ws_keeper_second_assistant((string) $job['assistant'], $now) : '';
    $why = (($why === '') && ($second === '')) ? 'unchecked' : $why;

    if ($why === '') {
        ws_assist_second_request($job, $second, array(ws_keeper_design_number($id)));
    } elseif (ws_keeper_mend_waits($why)) {
        ws_assist_log((int) $job['id'], 'not_applied', array('change' => -(int) $id, 'design' => (int) $id, 'waits' => 1, 'record_type' => 'page', 'record_id' => (int) $page_id,
            'error' => ws_keeper_mend_said($why) . ws_keeper_why_whose($job, $why), 'why' => 'keeper_' . $why));
    } else {
        ws_keeper_mend_not($job, $id, $page_id, $why);
    }
}

/**
 * Closes a mend that is not made: no card is left, and the record says why.
 *
 * @param array  $job
 * @param int    $id      design_proposals, 0 for one that could not be kept
 * @param int    $page_id
 * @param string $why
 * @param string $more  the second check's reason, or the save's
 */
function ws_keeper_mend_not($job, $id, $page_id, $why, $more = '')
{
    if ((int) $id > 0) {
        ws_assist_design_set_aside($job, trim(ws_keeper_mend_said($why) . ' ' . $more), 0, 0, (int) $id);
    }

    ws_assist_log((int) $job['id'], 'not_done', array('why' => 'design', 'reason' => (string) $why, 'more' => mb_substr((string) $more, 0, 200),
        'page' => (string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $page_id . "'"), 'names' => array()));
}

/** The number of a design among the changes the second check reads. Pure. */
function ws_keeper_design_number($id)
{
    return WS_KEEPER_DESIGN_NUMBERS + (int) $id;
}

/** The design of such a number, 0 for a change of a record. Pure. */
function ws_keeper_design_of($number)
{
    return max(0, (int) $number - WS_KEEPER_DESIGN_NUMBERS);
}

/**
 * A design as the second check reads it: its operations and the causes the
 * run named for the page, not the assistant's own reason. Pure.
 *
 * @param array   $row    design_proposals: id, page_id, ops
 * @param array   $given  the job's `mend`
 * @param array[] $causes
 * @return array
 */
function ws_keeper_mend_change($row, array $given, array $causes)
{
    $why = array();

    foreach ($causes as $cause) {
        $element = $given[(string) ($cause['element'] ?? '')] ?? null;

        if ($element && ((int) $element['page_id'] === (int) $row['page_id']) && ($cause['cause'] !== 'not_verified')) {
            $why[] = array('label' => ((string) $element['label'] !== '') ? (string) $element['label'] : (string) $element['url'], 'cause' => (string) $cause['cause']);
        }
    }

    return array('type' => 'page_design', 'action' => 'update', 'id' => (int) $row['page_id'], 'page' => (string) (reset($given)['page_name'] ?? ''), 'why' => $why,
        'changes' => (array) json_decode((string) $row['ops'], true));
}

/**
 * The designs among what the second check is asked, by their numbers.
 *
 * @param array $job
 * @param int[] $numbers ws_assist_second_ids()
 * @return array number => ws_keeper_mend_change()
 */
function ws_keeper_design_changes($job, $numbers)
{
    $ids = array_filter(array_map('ws_keeper_design_of', (array) $numbers));
    $out = array();

    if ($ids) {
        $of = ws_keeper_mend_of((int) $job['id']);

        foreach ((array) db_items("SELECT p.id, p.page_id, p.ops FROM design_proposals p JOIN ws_ai_requests r ON r.id = p.request_id
            WHERE r.assist_job_id = '" . (int) $job['id'] . "' AND p.status = 'pending' AND p.id IN (" . implode(',', $ids) . ") ORDER BY p.id") as $row) {
            $out[ws_keeper_design_number($row['id'])] = ws_keeper_mend_change($row, $of['given'], $of['causes']);
        }
    }

    return $out;
}

/**
 * The second check answered about a design: written, with everything asked
 * once more, or not done.
 *
 * @param array $job
 * @param int   $number  ws_keeper_design_number()
 * @param array $verdict ok, reason
 * @param int   $now
 */
function ws_keeper_design_checked($job, $number, $verdict, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $row = pg_design_ai_proposal(ws_keeper_design_of($number));

    if (!$row || ((string) $row['status'] !== 'pending') || (pg_design_ai_job_id($row) !== (int) $job['id'])) {
        return;
    }

    $id = (int) $row['id'];
    $page_id = (int) $row['page_id'];

    if (empty($verdict['ok'])) {
        ws_keeper_mend_not($job, $id, $page_id, 'second', (string) $verdict['reason']);
        return;
    }

    $level = ws_assist_gate($job, 'page', 'design', $page_id, ws_assist_design_fields(json_decode((string) $row['ops'], true)), 'page_design');
    $why = ($level === 'apply') ? ws_keeper_mend_held($job, $page_id, $now) : 'permission';

    if ($why !== '') {
        ws_keeper_mend_not($job, $id, $page_id, $why);
        return;
    }

    $done = ws_keeper_as_run($job, function () use ($job, $id) {
        return ws_assist_design_write($job, $id, ws_ai_viewer((int) $job['actor_id']), true);
    });

    if ($done['ok']) {
        ws_keeper_mend_keep($job, $id, $page_id, $now);
    } else {
        ws_keeper_mend_not($job, $id, $page_id, 'failed', (string) $done['error']);
    }
}

// ---- What is kept of a mend ------------------------------------------------

/**
 * The mends as they are kept: rows of another shape dropped, the oldest that
 * were looked back at gone first. Pure.
 *
 * @param mixed $stored
 * @return array[]
 */
function ws_keeper_mends_clean($stored)
{
    $mends = array_values(array_filter(is_array($stored) ? $stored : array(), function ($mend) {
        return is_array($mend) && !array_diff(array('page_id', 'page', 'design', 'job', 'duty', 'day', 'rows', 'result', 'looked'), array_keys($mend)) && is_array($mend['rows']);
    }));
    $over = count($mends) - WS_KEEPER_MENDS_KEPT;

    foreach ($mends as $at => $mend) {
        if (($over > 0) && ($mend['result'] !== '')) {
            unset($mends[$at]);
            $over--;
        }
    }

    return array_values($mends);
}

/** The mends of this site, the oldest first. */
function ws_keeper_mends()
{
    return ws_keeper_mends_clean(json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . WS_KEEPER_MENDS_ROW . "'"), true));
}

/**
 * Changes the kept mends, of two writers at once neither lost.
 *
 * @param callable $change the mends => the mends
 * @return bool
 */
function ws_keeper_mends_change($change)
{
    for ($try = 0; $try < 8; $try++) {
        $had = db_value("SELECT value FROM config_text WHERE name = '" . WS_KEEPER_MENDS_ROW . "'");
        $new = (string) json_encode(ws_keeper_mends_clean($change(ws_keeper_mends_clean(json_decode((string) $had, true)))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($new === (string) $had) {
            return true;
        }

        if (($had === null) || ($had === false)) {
            db_q("INSERT IGNORE INTO config_text (name, value) VALUES (?, ?)", array(WS_KEEPER_MENDS_ROW, $new));
        } else {
            db_q("UPDATE config_text SET value = ? WHERE name = ? AND BINARY value = ?", array($new, WS_KEEPER_MENDS_ROW, (string) $had));
        }

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Keeps a mend that was written, with the counts of the elements it was made
 * for.
 *
 * @param array $job
 * @param int   $id
 * @param int   $page_id
 * @param int   $now
 */
function ws_keeper_mend_keep($job, $id, $page_id, $now)
{
    $of = ws_keeper_mend_of((int) $job['id']);
    $rows = array();
    $page = '';

    foreach ($of['causes'] as $cause) {
        $element = $of['given'][(string) $cause['element']] ?? null;

        if ($element && ((int) $element['page_id'] === (int) $page_id) && ($cause['cause'] !== 'not_verified') && (count($rows) < 5)) {
            $page = (string) $element['page_name'];
            $rows[] = (array) $element['counted'];
        }
    }

    ws_keeper_mends_change(function ($mends) use ($job, $id, $page_id, $now, $rows, $page) {
        $mends[] = array('page_id' => (int) $page_id, 'page' => $page, 'design' => (int) $id, 'job' => (int) $job['id'], 'duty' => (string) ws_mend_job_duty($job)['key'],
            'day' => date('Y-m-d', (int) $now), 'rows' => $rows, 'result' => '', 'looked' => '');

        return $mends;
    });
}

/**
 * Why a page is not mended now: one of its mends is not looked back at yet
 * or two did not help, or a person took one back; '' when it may be. Pure.
 *
 * @param array[] $mends ws_keeper_mends()
 * @param int     $page_id
 * @return string closed, person or ''
 */
function ws_keeper_mend_page_closed(array $mends, $page_id)
{
    $results = array_column(array_filter($mends, function ($mend) use ($page_id) {
        return (int) $mend['page_id'] === (int) $page_id;
    }), 'result');

    if (in_array('person', $results, true)) {
        return 'person';
    }

    return (in_array('', $results, true) || !ws_mend_may_try($results)) ? 'closed' : '';
}

/**
 * The whole days a mend is looked back at, once they are over; null before
 * and after it was done. Pure.
 *
 * @param array  $mend
 * @param string $today Y-m-d
 * @return string[]|null first and last day
 */
function ws_keeper_mend_due(array $mend, $today)
{
    $noon = strtotime($mend['day'] . ' 12:00:00');
    $last = date('Y-m-d', strtotime('+' . WS_MEND_LOOK_BACK . ' days', $noon));

    return (($mend['result'] === '') && ((string) $today > $last)) ? array(date('Y-m-d', strtotime('+1 day', $noon)), $last) : null;
}

/**
 * The result of a mend by those of its elements: none may be no better, and
 * one has to be. Pure.
 *
 * @param string[] $results ws_mend_looked_back()
 * @return string
 */
function ws_keeper_mend_result(array $results)
{
    return in_array('not_helped', $results, true) ? 'not_helped' : (in_array('helped', $results, true) ? 'helped' : 'too_few');
}

/**
 * Looks back at the mends whose days are over (workspace_recurring_job.php).
 * Nothing while the keeper does not work or its permission holds no page
 * design any more: the pages then stay as they are.
 *
 * @param int $now
 * @return int mends looked at
 */
function ws_keeper_mends_look($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    if (!pg_site_keeper_works() || !ws_keeper_acts_alone(ws_site_keeper())) {
        return 0;
    }

    $today = date('Y-m-d', (int) $now);
    $looked = 0;

    foreach (ws_keeper_mends() as $mend) {
        $days = ws_keeper_mend_due($mend, $today);
        $job = $days ? ws_assist_job((int) $mend['job']) : null;

        if (!$job || !ws_mend_job_duty($job)) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
        $row = pg_design_ai_proposal((int) $mend['design']);

        if (!$row || ((string) $row['status'] !== 'applied')) {
            $result = 'person';
        } else {
            $settings = ws_mend_settings(json_decode(pg_config_text(WS_MEND_SETTINGS), true));
            $result = ws_keeper_mend_result(array_map(function ($one) use ($days, $settings) {
                return ws_mend_looked_back($one, ws_mend_since($one, $days[0], $days[1]), $settings);
            }, $mend['rows']));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

        // Open in the Studio it cannot be put back: it is looked at again in an hour.
        if (($result === 'not_helped') && !pg_collab_may_edit_page('', (int) $mend['page_id'])) {
            continue;
        }

        $back = ($result === 'not_helped') ? ws_keeper_mend_back($job, $mend, $now) : false;
        ws_keeper_mends_change(function ($mends) use ($mend, $result, $today) {
            foreach ($mends as $at => $one) {
                if ((int) $one['design'] === (int) $mend['design']) {
                    $mends[$at] = array('result' => $result, 'looked' => $today) + $one;
                }
            }

            return $mends;
        });
        ws_assist_log((int) $job['id'], 'mend_looked', array('page' => (string) $mend['page'], 'result' => $result, 'back' => $back ? 1 : 0));
        $looked++;
    }

    return $looked;
}

/**
 * A mend that did not help: the page as it was before, a line in the duty's
 * notebook and a task for the administrators. A page saved since stays as it
 * is; the task then says so.
 *
 * @param array $job
 * @param array $mend
 * @param int   $now
 * @return bool the page was put back
 */
function ws_keeper_mend_back($job, $mend, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $viewer = ws_ai_viewer((int) $job['actor_id']);
    $done = $viewer ? ws_keeper_as_run($job, function () use ($job, $viewer, $mend) {
        return ws_assist_design_lent($job, $viewer, function ($user) use ($mend) {
            return pg_design_ai_revert($user, (int) $mend['design']);
        });
    }) : array('ok' => false);
    $labels = implode(', ', array_filter(array_map(function ($row) {
        return ((string) $row['label'] !== '') ? (string) $row['label'] : (string) $row['url'];
    }, $mend['rows'])));
    $said = $done['ok'] ? lang('Visitors got stuck there as often as before, so the page was put back as it was.')
        : lang('Visitors got stuck there as often as before. The page was saved since, so it was left as it is.');

    ws_keeper_line_write(array('page' => (string) $mend['duty'], 'about' => 'mend ' . $mend['page_id'] . ' ' . $mend['day'], 'text' => mb_substr($mend['page'] . ' (' . $labels . '): ' . $said, 0, WS_KEEPER_LINE_MAX),
        'kind' => 'decided', 'record' => 'page:' . (int) $mend['page_id'], 'outside' => false, 'job' => (int) $job['id']), (string) $job['assistant'], $now);

    if ($viewer) {
        ws_task_create($viewer, array(
            'title'       => mb_substr(lang(array('string' => 'A mend did not help: {var:1}', 'vars' => (string) $mend['page'])), 0, 200),
            'description' => $said . "\n" . $labels,
            'assignees'   => ws_site_keeper_administrators(),
        ));
    }

    return (bool) $done['ok'];
}

/**
 * The mends looked back at in a period, by duty and result. Pure.
 *
 * @param array[] $mends
 * @param string  $from Y-m-d
 * @param string  $to   Y-m-d
 * @return array duty => result => count
 */
function ws_keeper_mends_counted(array $mends, $from, $to)
{
    $out = array();

    foreach ($mends as $mend) {
        if (in_array($mend['result'], array('helped', 'not_helped'), true) && ($mend['looked'] >= $from) && ($mend['looked'] <= $to)) {
            $out[$mend['duty']][$mend['result']] = ($out[$mend['duty']][$mend['result']] ?? 0) + 1;
        }
    }

    return $out;
}

/**
 * A run's lines without the refusal of a page it then read with read_page:
 * the page was read after all. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @return array[] keys kept
 */
function ws_keeper_lines_read_after_all($lines)
{
    $read = array();

    foreach ((array) $lines as $line) {
        if (($line['kind'] ?? '') === 'record_read') {
            $read[($line['values']['record_type'] ?? '') . ':' . (int) ($line['values']['record_id'] ?? 0)] = true;
        }
    }

    return array_filter((array) $lines, function ($line) use ($read) {
        return (($line['kind'] ?? '') !== 'not_done') || !isset($line['values']['other'], $read[$line['values']['other']]);
    });
}
