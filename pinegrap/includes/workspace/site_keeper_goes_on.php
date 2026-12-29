<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - how far a run of the Site keeper goes and where the next one
 * takes over: the turns of the model it may take, what its record keeps when
 * it is cut, and the records the runs before it opened while the duty's list
 * was not through. All of it is read from the jobs' own rows, so nothing is
 * kept twice: once a run ends by itself and leaves no wake, the list begins
 * anew.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

/**
 * Turns of the model a run of the keeper may take, the last one its answer.
 * They are there to end a run that goes in circles: its tokens, records, calls
 * and time are what a run that works meets first.
 */
define('WS_KEEPER_TURNS', 40);

/** Runs looked back over for what is done of a list. */
define('WS_KEEPER_PASS_RUNS', 200);

/** Numbers of opened records a run is told; its lists mark all of them. */
define('WS_KEEPER_PASS_TOLD', 200);

/** Pages of opened records passed over in one call of a list. */
define('WS_KEEPER_PASS_PAGES', 25);

/**
 * The turns a job of the keeper may take, a rehearsal of a duty among them;
 * 0 for any other job, which has its box's.
 *
 * @param array|null $job ws_assist_jobs row
 * @return int
 */
function ws_keeper_turns($job)
{
    if (!$job) {
        return 0;
    }

    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return WS_KEEPER_TURNS;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');

    return (ws_keeper_rehearsed($job) !== null) ? WS_KEEPER_TURNS : 0;
}

/**
 * The values of a job's line "stopped", with where the run stood for a job of
 * the keeper: its page says them and the next run goes on from them.
 *
 * @param array    $job     ws_assist_jobs row
 * @param array    $values  why, and the figures of the ceiling
 * @param int|null $changes proposed so far, null to count those that are written
 * @return array
 */
function ws_keeper_cut_line($job, $values, $changes = null)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return $values;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    return $values + ws_keeper_stood($job, $changes);
}

/**
 * ws_keeper_job_cut() of a log that is read already. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @return array
 */
function ws_keeper_cut_of($lines)
{
    $cut = array();

    foreach ($lines as $line) {
        if ((string) $line['kind'] === 'stopped') {
            $cut = (array) $line['values'];

            if (isset($cut['looked'])) {
                break;
            }
        }
    }

    return $cut;
}

/**
 * Was a run told these words of its duty? One without a mark of them counts
 * as told. Pure.
 *
 * @param array  $job  ws_assist_jobs: config
 * @param string $mark ws_keeper_words_mark()
 * @return bool
 */
function ws_keeper_same_words($job, $mark)
{
    $told = (string) (json_decode((string) ($job['config'] ?? ''), true)['keeper_run']['words'] ?? '');

    return ($told === '') || ((string) $mark === '') || ($told === (string) $mark);
}

/**
 * Whether a run belongs to the list the duty goes through now: it was told
 * the words the duty has, and no person undid it. Pure.
 *
 * @param array  $run  ws_assist_jobs: config
 * @param string $mark ws_keeper_words_mark()
 * @return bool
 */
function ws_keeper_run_of_list($run, $mark)
{
    return ws_keeper_same_words($run, $mark) && empty(json_decode((string) ($run['config'] ?? ''), true)['keeper']['undone']);
}

/**
 * The records a run is done with: those it opened, without the ones of its
 * last turn, which it was cut before it could act on. Where one turn opened
 * all of them only the last counts as not done, or the list would never move
 * on. One it opened while it could propose nothing any more (shut) is not done
 * either. Pure.
 *
 * @param array $kept the job's config.keeper: opened, last, shut
 * @return array done, open (kind:id)
 */
function ws_keeper_run_done($kept)
{
    $opened = array_values(array_unique(array_map('strval', (array) ($kept['opened'] ?? array()))));
    $last = array_values(array_intersect($opened, array_map('strval', (array) ($kept['last'] ?? array()))));
    $last = (count($last) === count($opened)) ? array_slice($last, -1) : $last;
    $last = (count($opened) > 1) ? $last : array();
    $last = array_values(array_intersect($opened, array_merge($last, array_map('strval', (array) ($kept['shut'] ?? array())))));

    return array('done' => array_values(array_diff($opened, $last)), 'open' => $last);
}

/**
 * Whether a run goes through its duty's list: not one for a wake it had set
 * for one matter, or for an event where the duty has a wake by the clock. A
 * wake that goes on with the list is marked as its job is written
 * (ws_keeper_wake_in_list()).
 *
 * @param array $job   ws_assist_jobs row
 * @param bool  $timed the duty has a wake by the clock
 * @return bool
 */
function ws_keeper_goes_through($job, $timed)
{
    $run = (array) (json_decode((string) ($job['config'] ?? ''), true)['keeper_run'] ?? array());
    $woke = (string) ($run['wake'] ?? '');

    if ($timed && (strpos($woke, 'event:') === 0)) {
        return false;
    }

    return (strpos($woke, 'wake:') !== 0) || !empty($run['in_list']);
}

/**
 * Whether the run of a single wake goes on with its duty's list: the site's
 * own wake for a run that was cut, and one that a run going through the list
 * had set, unless the list came to its end since or a person undid one of its
 * runs. Never the wake of an
 * article: its run publishes that one. Asked as its job is written.
 *
 * @param array  $run     ws_flow_runs row
 * @param string $node_id the box, which names the duty
 * @param string $words   ws_keeper_words_mark() of the duty now
 * @return bool
 */
function ws_keeper_wake_in_list($run, $node_id, $words = '')
{
    $woke = (strpos((string) ($run['start_key'] ?? ''), 'wake:') === 0) ? ws_site_keeper_wake_of((int) $run['id']) : null;

    if (!$woke || $woke['carries']) {
        return (bool) $woke;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');

    if (ws_keeper_article_run(array('run_id' => (int) $run['id'])) > 0) {
        return false;
    }

    $set_by = ws_assist_job($woke['job_id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_carry_on.php');

    if (!$set_by || empty(json_decode((string) $set_by['config'], true)['keeper']['more']) || ws_keeper_chain_undone($set_by)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $job = array('id' => PHP_INT_MAX, 'run_id' => 0, 'flow_id' => (int) $run['flow_id'], 'node_id' => (string) $node_id, 'config' => (string) json_encode(array('keeper_run' => array('words' => (string) $words)))) + $set_by;

    return ws_keeper_pass($job, in_array('at', array_column(ws_keeper_job_duty($job)['wakes'] ?? array(), 'type'), true))['runs'] > 0;
}

/**
 * What the runs before this one did of the duty's list while none of them came
 * to its end: a run that failed is passed over. One that ended by itself
 * closes the list, unless it asked for a wake (config.keeper.more): then it
 * ended early, and all it opened is done. A run told other words of the duty
 * closes it too, and so does one a person undid: its records are to be done
 * again. A run for one matter (ws_keeper_goes_through()) neither goes on nor
 * counts, and a person's order (site_keeper_person.php) has nothing to do with
 * the list.
 *
 * @param array $job   ws_assist_jobs row of this run
 * @param bool  $timed the duty has a wake by the clock
 * @return array runs, done (kind:id, the newest last), open (what the last one had just opened)
 */
function ws_keeper_pass($job, $timed)
{
    $none = array('runs' => 0, 'done' => array(), 'open' => array());

    if (!ws_keeper_goes_through($job, $timed)) {
        return $none;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');

    if (ws_keeper_order_of($job) !== '') {
        return $none;
    }

    $words = (string) (json_decode((string) $job['config'], true)['keeper_run']['words'] ?? '');
    $out = $none;
    $runs = array();

    foreach ((array) db_items("SELECT status, log, config FROM ws_assist_jobs
        WHERE flow_id = '" . (int) $job['flow_id'] . "' AND node_id = '" . e((string) $job['node_id']) . "' AND id < '" . (int) $job['id'] . "'
            AND actor_id = '" . (int) $job['actor_id'] . "' AND trial = 0 AND status IN ('done', 'failed', 'stopped', 'waiting')
            AND NOT EXISTS (SELECT 1 FROM ws_flow_runs r WHERE r.id = ws_assist_jobs.run_id AND (" . ws_site_keeper_wake_apart_sql() . " OR (r.start_key LIKE 'manual:%' AND r.context LIKE '%\"told\":%')" . ($timed ? " OR r.start_key LIKE 'event:%'" : '') . "))
        ORDER BY id DESC LIMIT " . WS_KEEPER_PASS_RUNS) as $run) {
        $cut = in_array('stopped', array_column(ws_assist_log_lines((string) $run['log']), 'kind'), true);
        $kept = (array) (json_decode((string) $run['config'], true)['keeper'] ?? array());

        if (!ws_keeper_run_of_list($run, $words)) {
            break;
        }

        if (!$cut && ((string) $run['status'] === 'failed')) {
            continue;
        }

        if (!$cut && empty($kept['more'])) {
            break;
        }

        $runs[] = ws_keeper_run_done(($cut ? array() : array('last' => array())) + $kept);
    }

    $done = array();

    foreach (array_reverse($runs) as $run) {
        $done += array_fill_keys($run['done'], true);
    }

    $out['runs'] = count($runs);
    $out['done'] = array_map('strval', array_keys($done));
    $out['open'] = $runs ? array_values(array_diff($runs[0]['open'], $out['done'])) : array();

    return $out;
}

/**
 * ws_keeper_pass() for the job a tool runs for, read once a request.
 *
 * @param int $job_id
 * @return array
 */
function ws_keeper_pass_of($job_id)
{
    static $passes = array();

    if (!isset($passes[(int) $job_id])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
        $job = ws_assist_job((int) $job_id);
        $duty = $job ? ws_keeper_job_duty($job) : array();
        $passes[(int) $job_id] = $job ? ws_keeper_pass($job, in_array('at', array_column($duty['wakes'] ?? array(), 'type'), true)) : array('runs' => 0, 'done' => array(), 'open' => array());
    }

    return $passes[(int) $job_id];
}

/**
 * What a run is told of the ones it goes on from: numbers alone, as a
 * record's title may be a visitor's words. Pure.
 *
 * @param array $pass    ws_keeper_pass()
 * @param bool  $outside an application agent's run, whose lists carry no marks
 * @return string '' where it begins the list
 */
function ws_keeper_pass_said($pass, $outside = false)
{
    if ((int) $pass['runs'] < 1) {
        return '';
    }

    $said = 'The run before this one stopped before the list was through, so this one goes on from there.';
    $told = array();

    foreach (array_slice($pass['done'], -WS_KEEPER_PASS_TOLD) as $record) {
        list($kind, $id) = explode(':', $record . ':');
        $told[$kind][] = (int) $id;
    }

    if ($told) {
        $lines = array();

        foreach ($told as $kind => $ids) {
            $lines[] = $kind . ': ' . implode(', ', $ids);
        }

        $said .= ' Opened and done with since the list was begun: ' . count($pass['done']) . ((count($pass['done']) > WS_KEEPER_PASS_TOLD) ? ' records, the last ones' : ' records') . ":\n" . implode("\n", $lines)
            . "\nLeave these and take the others; open one of them again only where it changed since, or where the note of this wake names it." . ($outside ? '' : ' In a list they carry "opened_before", and pages that hold nothing else are passed over.');
    }

    if ($pass['open']) {
        $said .= "\n" . 'It had just opened ' . implode(', ', array_map(function ($record) {
            return '<#' . $record . '>';
        }, $pass['open'])) . ' and could not act on it any more: begin there.';
    }

    return $said . "\n" . 'When nothing is left, say so and end: the run after that begins the list anew.';
}

/**
 * The record a row of a list stands for. Pure.
 *
 * @param mixed  $row
 * @param string $kind the list's kind
 * @return string kind:id, '' for none
 */
function ws_keeper_row_record($row, $kind)
{
    if (is_array($row) && is_string($row['tag'] ?? null) && preg_match('/^<#([a-z_]+:[0-9]+)>$/', $row['tag'], $found)) {
        return $found[1];
    }

    return (is_array($row) && ($kind === 'comments') && ((int) ($row['id'] ?? 0) > 0)) ? 'comment:' . (int) $row['id'] : '';
}

/**
 * Marks the rows of a list the runs before opened. Pure.
 *
 * @param mixed    $result a reading tool's answer
 * @param string[] $done   ws_keeper_pass()'s
 * @return array result, all (whether it has rows and each is marked)
 */
function ws_keeper_rows_marked($result, $done)
{
    if (!$done || !is_array($result)) {
        return array('result' => $result, 'all' => false);
    }

    $kind = (string) (is_scalar($result['kind'] ?? null) ? $result['kind'] : '');
    $rows = is_array($result['results'] ?? null) ? $result['results'] : ($result['read']['data'] ?? null);

    if (!is_array($rows) || !$rows || !is_array(reset($rows))) {
        return array('result' => $result, 'all' => false);
    }

    $done = array_fill_keys($done, true);
    $marked = 0;

    foreach ($rows as $at => $row) {
        if (isset($done[ws_keeper_row_record($row, $kind)])) {
            $rows[$at] = array('opened_before' => true) + $row;
            $marked++;
        }
    }

    if (is_array($result['results'] ?? null)) {
        $result['results'] = $rows;
    } else {
        $result['read']['data'] = $rows;
    }

    return array('result' => $result, 'all' => ($marked === count($rows)));
}

/**
 * Reads a list on until a page holds a record no run before opened, or it
 * ends: a list longer than one run would cost the next one a turn for each
 * page it has done. The model is given the last page alone, so what the
 * conversation holds of the others goes with them.
 *
 * @param array    $args  of the call
 * @param array    $state the conversation, by reference
 * @param string[] $done  ws_keeper_pass()'s
 * @param callable $read  args => the tool's answer
 * @return mixed
 */
function ws_keeper_list_read_on($args, &$state, $done, $read)
{
    $before = $state;
    $passed = 0;

    for ($page = 0; true; $page++) {
        $marked = ws_keeper_rows_marked($read($args), $done);
        $next = $marked['result']['read']['next_cursor'] ?? '';

        if (!$marked['all'] || ($page >= WS_KEEPER_PASS_PAGES) || empty($marked['result']['read']['has_more']) || !is_string($next) || ($next === '') || ($next === ($args['cursor'] ?? ''))) {
            break;
        }

        $passed += count($marked['result']['read']['data']);
        $args['cursor'] = $next;
        $state = $before;
    }

    // A search names ten records and has no page after them.
    if ($marked['all'] && is_array($marked['result']['results'] ?? null)) {
        return array('passed_over' => 'The runs before opened all of these. A search goes no further: read the list page by page with read_site (load_tools gives it) to find the others.') + $marked['result'];
    }

    return ($passed > 0) ? array('passed_over' => $passed . ' rows the runs before opened stand before these.') + $marked['result'] : $marked['result'];
}

/**
 * The duties whose last two runs were cut at the same place, the same record
 * the last one opened or none in both, under the same words of the duty: such
 * a duty does not move on. A run a person gave an order for is not one of them.
 *
 * @param int $actor the keeper's number
 * @param int $now
 * @return array duty key => the values of the last one's line "stopped"
 */
function ws_keeper_cut_twice($actor, $now)
{
    $out = array();
    $seen = array();

    foreach ((array) db_items("SELECT node_id, log, config FROM ws_assist_jobs WHERE actor_id = '" . (int) $actor . "' AND trial = 0 AND started_at >= '" . ((int) $now - 35 * 86400) . "'
        AND started_at < '" . (int) $now . "' AND status IN ('done', 'failed', 'stopped', 'waiting')
        AND NOT EXISTS (SELECT 1 FROM ws_flow_runs r WHERE r.id = ws_assist_jobs.run_id AND (r.start_key LIKE 'manual:%' AND r.context LIKE '%\"told\":%')) ORDER BY id DESC LIMIT 1000") as $row) {
        $key = (strpos((string) $row['node_id'], 'd_') === 0) ? substr((string) $row['node_id'], 2) : '';

        if (($key === '') || (count($seen[$key] ?? array()) > 1)) {
            continue;
        }

        $cut = ws_keeper_cut_of(ws_assist_log_lines((string) $row['log']));
        $config = (array) json_decode((string) $row['config'], true);
        $opened = (array) ($config['keeper']['opened'] ?? array());
        // A pause or the day's end is no place its work got stuck at, nor is
        // a record it could only look at; one a person undid is begun anew.
        $own = in_array((string) ($cut['why'] ?? ''), array('ceiling', 'steps', 'time'), true) && !in_array(end($opened), (array) ($config['keeper']['shut'] ?? array()), true)
            && empty($config['keeper']['undone']);
        $seen[$key][] = array('at' => $own ? 'at ' . (string) end($opened) : '', 'words' => (string) ($config['keeper_run']['words'] ?? ''), 'cut' => $cut);

        if ((count($seen[$key]) === 2) && ($seen[$key][0]['at'] !== '') && ($seen[$key][0]['at'] === $seen[$key][1]['at']) && ($seen[$key][0]['words'] === $seen[$key][1]['words'])) {
            $out[$key] = $seen[$key][0]['cut'];
        }
    }

    return $out;
}

/**
 * The sentence on a duty that does not move on, with the ceiling that cut its
 * last run. Pure but for lang().
 *
 * @param array $cut one of ws_keeper_cut_twice()
 * @return string
 */
function ws_keeper_stuck_said($cut)
{
    return lang(array('string' => 'Its last two runs were cut at the same place. {var:1} It wants a narrower job.',
        'vars' => ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => $cut)))));
}

/**
 * Puts the line of a duty that does not move on into the summary's figures,
 * for the duties that ran in its time.
 *
 * @param array $figures ws_keeper_figures()
 * @param array $twice   ws_keeper_cut_twice()
 * @return array the same, with stuck
 */
function ws_keeper_stuck_into($figures, $twice)
{
    foreach (array_intersect_key($twice, $figures) as $key => $cut) {
        if ((int) ($figures[$key]['ended'] ?? 0) > 0) {
            $figures[$key]['stuck'] = ws_keeper_stuck_said($cut);
        }
    }

    return $figures;
}
