<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a removed Site keeper leaves: the texts of its duties, the
 * history of its permission, its notebook and the log of its runs. For 30
 * days an administrator reads them, saves them as a file and may keep the
 * notebook for a new keeper; then ws_keeper_removed_sweep() deletes the words.
 *
 * ws_site_keepers says when it was removed and by whom (ended_at and
 * updated_by): nothing writes a row that is no longer living. Once emptied,
 * that row, the rows of its runs and of its flows stay with their numbers,
 * times and states, as a change it made is undone through its run's row.
 *
 * What is given out names a record by its kind and number and leaves out what
 * was written of it: the log may hold a customer's words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

/** The runs read at once, and the most a file holds, the newest. */
define('WS_KEEPER_REMOVED_RUNS', 50);
define('WS_KEEPER_REMOVED_FILE_RUNS', 2000);

/** The runs one pass of the sweep empties. */
define('WS_KEEPER_REMOVED_SWEEP', 500);

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * The keepers removed less than 30 days ago, the newest first.
 *
 * @param int $now
 * @return array[] ws_site_keeper_row()
 */
function ws_keeper_removed_rows($now)
{
    return ws_site_keeper_ready() ? array_map('ws_site_keeper_row', (array) db_items("SELECT * FROM ws_site_keepers
        WHERE living IS NULL AND ended_at > '" . ((int) $now - WS_KEEPER_REMOVED_KEPT) . "' ORDER BY id DESC")) : array();
}

/**
 * Who a removed keeper was, and until when it can be read.
 *
 * @param array $keeper ws_site_keeper_row()
 * @return array id, assistant (its name), created_at, created_by, allowed_at,
 *               allowed_by, removed_at, removed_by (names), until
 */
function ws_keeper_removed_head($keeper)
{
    $name = function ($id) {
        return ((int) $id > 0) ? (string) ws_person_name((int) $id) : '';
    };

    return array(
        'id'         => $keeper['id'],
        'assistant'  => (string) ws_assistant_name($keeper['assistant']),
        'created_at' => $keeper['created_at'],
        'created_by' => $name($keeper['created_by']),
        'allowed_at' => $keeper['allowed_at'],
        'allowed_by' => $name($keeper['allowed_by']),
        'removed_at' => $keeper['ended_at'],
        'removed_by' => $name($keeper['updated_by']),
        'until'      => $keeper['ended_at'] + WS_KEEPER_REMOVED_KEPT,
    );
}

/**
 * The removed keepers an administrator may still read. The offer is not
 * asked: what is left is read on a site that can have no keeper now, too.
 *
 * @param array|null $viewer
 * @param int        $now
 * @return array[] ws_keeper_removed_head(), none for anybody else
 */
function ws_keeper_removed_list($viewer, $now)
{
    return ws_site_keeper_may($viewer) ? array_map('ws_keeper_removed_head', ws_keeper_removed_rows($now)) : array();
}

/**
 * The row of a removed keeper that may still be read.
 *
 * @param array|null $viewer
 * @param int        $id
 * @param int        $now
 * @return array|null
 */
function ws_keeper_removed_row($viewer, $id, $now)
{
    foreach (ws_site_keeper_may($viewer) ? ws_keeper_removed_rows($now) : array() as $keeper) {
        if ($keeper['id'] === (int) $id) {
            return $keeper;
        }
    }

    return null;
}

/**
 * The second from which on lines went over to a keeper set up later, 0 where
 * none did.
 *
 * @param array $keeper a removed one
 * @return int
 */
function ws_keeper_removed_taken($keeper)
{
    $kept = json_decode((string) pg_config_text(WS_KEEPER_KEPT_ROW), true);

    return (is_array($kept) && ((int) ($kept['keeper'] ?? 0) > $keeper['id'])) ? max(0, (int) ($kept['from'] ?? 0)) : 0;
}

/**
 * The lines that stood in the notebook as the keeper was removed, the oldest
 * first; none once they are a newer keeper's.
 *
 * @param array $keeper a removed one
 * @return array[] ws_keeper_line()
 */
function ws_keeper_removed_lines($keeper)
{
    $from = ws_keeper_lines_from($keeper);
    $taken = ws_keeper_removed_taken($keeper);

    if (!ws_memory_person_ready() || (($taken > 0) && ($taken <= $from))) {
        return array();
    }

    // The upkeep takes them out for the keeper's sake; what it took out before
    // that no longer held.
    return array_values(array_filter(array_map('ws_keeper_line', (array) db_items("SELECT * FROM ws_channel_memory WHERE user_id = '" . PG_SITE_KEEPER_ID . "'
        AND created_at >= '" . $from . "' AND created_at <= '" . $keeper['ended_at'] . "' ORDER BY id LIMIT 5000")), function ($line) {
        return ($line['removed'] === 0) || ($line['why'] === 'keeper');
    }));
}

/**
 * What a removed keeper leaves, but for its runs (ws_keeper_removed_runs()).
 *
 * @param array|null $viewer
 * @param int        $id
 * @param int        $now
 * @return array|null null for anybody but an administrator and after 30 days;
 *                    else ws_keeper_removed_head() with duties (key, ready,
 *                    name, text, rights: sentences), history (at, by, code,
 *                    lines: side, duty, text), pages (key, name, lines),
 *                    notebook_taken (it is a newer keeper's) and runs (count)
 */
function ws_keeper_removed($viewer, $id, $now)
{
    $keeper = ws_keeper_removed_row($viewer, $id, $now);

    if (!$keeper) {
        return null;
    }

    $permission = ws_keeper_permission($keeper);
    $plan = $permission['allowed'];
    $duties = array();
    $names = array('' => lang('Common page'));

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        $name = ($duty['name'] !== '') ? $duty['name'] : ws_scheduled_draft_line($duty['text'], 80);
        $names[$duty['key']] = $name;
        $rights = array();
        $bare = ws_keeper_duty(array('key' => $duty['key'], 'text' => $duty['text'], 'can' => true));

        foreach (ws_keeper_plan_difference(array('duties' => array($bare)) + $plan, array('duties' => array($duty)) + $plan) as $item) {
            $rights[] = ws_keeper_difference_text($viewer, $item);
        }

        $duties[] = array('key' => $duty['key'], 'ready' => $duty['ready'], 'name' => $name, 'text' => $duty['text'], 'rights' => $rights);
    }

    $history = array();

    foreach (array_reverse($permission['history']) as $entry) {
        $lines = array();

        foreach ($entry['lines'] as $item) {
            if (is_array($item) && isset($item['code'], $item['about'])) {
                $lines[] = array('side' => (string) ($item['side'] ?? ''), 'code' => (string) $item['code'], 'duty' => (string) ($item['duty'] ?? ''), 'text' => ws_keeper_difference_text($viewer, $item + array('to' => '')));
            }
        }

        $history[] = array('at' => $entry['at'], 'by' => ($entry['by'] > 0) ? (string) ws_person_name($entry['by']) : '', 'code' => $entry['code'], 'lines' => $lines);
    }

    $pages = array();

    foreach (ws_keeper_removed_lines($keeper) as $line) {
        $page = $line['page'];
        $pages[$page] = ($pages[$page] ?? array('key' => $page, 'name' => $names[$page] ?? lang('A duty that is no longer there'), 'lines' => array()));
        $pages[$page]['lines'][] = $line;
    }

    $taken = ws_keeper_removed_taken($keeper);

    return ws_keeper_removed_head($keeper) + array('duties' => $duties, 'history' => $history, 'pages' => array_values($pages),
        'notebook_taken' => ($taken > 0) && ($taken <= ws_keeper_lines_from($keeper)),
        'runs' => ws_assist_ready() ? (int) db_value("SELECT COUNT(*) FROM ws_assist_jobs WHERE " . ws_keeper_removed_runs_sql($keeper)) : 0);
}

/**
 * The runs of one keeper among those under the keepers' number.
 *
 * @param array $keeper a removed one
 * @return string SQL
 */
function ws_keeper_removed_runs_sql($keeper)
{
    return "actor_id = '" . PG_SITE_KEEPER_ID . "' AND created_at >= '" . $keeper['created_at'] . "' AND created_at <= '" . $keeper['ended_at'] . "'";
}

/**
 * A line of a run's log without what the assistant or anybody else wrote:
 * the reason of a failure, a rule, a note, a link it named. Pure.
 *
 * @param array $line ws_assist_log_lines()
 * @return array
 */
function ws_keeper_removed_line($line)
{
    foreach (array('title', 'text', 'error', 'missed', 'reason', 'note', 'rule', 'what') as $name) {
        if (isset($line['values'][$name])) {
            $line['values'][$name] = '';
        }
    }

    return $line;
}

/**
 * The log of a removed keeper's runs, the newest first, as the run view says
 * it to a reader who opens none of the records.
 *
 * @param array|null $viewer
 * @param int        $id
 * @param int        $now
 * @param int        $before runs with a lower number than this, 0 for the newest
 * @param int        $limit
 * @return array[]|null id, at, ended_at, duty (its name), trial, outcome,
 *                      figures (label, value), lines (at, text); null where
 *                      ws_keeper_removed() is
 */
function ws_keeper_removed_runs($viewer, $id, $now, $before = 0, $limit = WS_KEEPER_REMOVED_RUNS)
{
    $keeper = ws_keeper_removed_row($viewer, $id, $now);

    if (!$keeper) {
        return null;
    }

    $jobs = ws_assist_ready() ? (array) db_items("SELECT * FROM ws_assist_jobs WHERE " . ws_keeper_removed_runs_sql($keeper)
        . (((int) $before > 0) ? " AND id < '" . (int) $before . "'" : '') . " ORDER BY id DESC LIMIT " . max(1, min(WS_KEEPER_REMOVED_RUNS, (int) $limit))) : array();

    if (!$jobs) {
        return array();
    }

    $of = implode(',', array_map('intval', array_column($jobs, 'id')));
    $items = array();
    $changes = array();
    $names = array();

    foreach ((array) db_items("SELECT id, job_id, position, record_type, record_id, status, tokens FROM ws_assist_items WHERE job_id IN (" . $of . ") ORDER BY position, id") as $item) {
        $items[(int) $item['job_id']][] = array('title' => '') + $item;
    }

    foreach ((array) db_items("SELECT id, assist_job_id, record_type, record_id, status FROM ws_ai_changes WHERE assist_job_id IN (" . $of . ")") as $change) {
        $changes[(int) $change['assist_job_id']][] = $change;
    }

    $plan = ws_keeper_permission($keeper)['allowed'];

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        $names['d_' . $duty['key']] = ($duty['name'] !== '') ? $duty['name'] : ws_scheduled_draft_line($duty['text'], 80);
    }

    $out = array();

    foreach ($jobs as $job) {
        $lines = array_map('ws_keeper_removed_line', ws_assist_log_lines((string) $job['log']));
        $job['log'] = implode('', array_map('ws_assist_log_line', $lines));
        $people = array();

        foreach ($lines as $line) {
            $by = (int) ($line['values']['by'] ?? 0);
            $people += ($by > 0) ? array($by => (string) ws_person_name($by)) : array();
        }

        // Nothing is open to this reader: a record is its kind and number.
        $record = ws_assist_record_data($job, $items[(int) $job['id']] ?? array(), $changes[(int) $job['id']] ?? array(),
            array('assistant' => (string) ws_assistant_name((string) $job['assistant']), 'numbered' => true, 'names' => $people), $now);

        $out[] = array(
            'id'       => (int) $job['id'],
            'at'       => (int) $job['created_at'],
            'ended_at' => (int) $job['finished_at'],
            'duty'     => $names[(string) $job['node_id']] ?? lang('A duty that is no longer there'),
            'trial'    => ((int) $job['trial'] === 1),
            'outcome'  => ((string) $job['outcome'] !== '') ? ws_assist_record_outcome_label((string) $job['outcome']) : '',
            'figures'  => array_map(function ($figure) {
                return array('label' => (string) $figure['label'], 'value' => (string) $figure['value']);
            }, $record['figures']),
            'lines'    => array_map(function ($line) {
                return array('at' => (int) $line['t'], 'text' => $line['text'] . (($line['detail'] !== '') ? ' · ' . $line['detail'] : ''));
            }, $record['lines']),
        );
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The file
   --------------------------------------------------------------------------- */

/**
 * "Download": what a removed keeper leaves as one plain text. It leaves the
 * site, so it has no report address and no line of the notebook that was
 * written after words from outside; it says how many it leaves out.
 *
 * @param array|null $viewer
 * @param int        $id
 * @param int        $now
 * @return array|null name, text (UTF-8); null where ws_keeper_removed() is
 */
function ws_keeper_removed_file($viewer, $id, $now)
{
    $left = ws_keeper_removed($viewer, $id, $now);

    if (!$left) {
        return null;
    }

    $day = function ($at) {
        return ($at > 0) ? date('Y-m-d H:i:s', $at) : '–';
    };
    $by = function ($at, $name) use ($day) {
        return $day($at) . (($name !== '') ? ' · ' . $name : '');
    };
    $out = array(
        lang('Removed keeper'),
        lang('Assistant') . ': ' . $left['assistant'],
        lang('Set up on') . ': ' . $by($left['created_at'], $left['created_by']),
        lang('Allowed on') . ': ' . $by($left['allowed_at'], $left['allowed_by']),
        lang('Removed on') . ': ' . $by($left['removed_at'], $left['removed_by']),
        lang('Records stand here by kind and number. What was written of them is left out.'),
        '', '== ' . lang('Duties') . ' ==',
    );

    foreach ($left['duties'] as $duty) {
        $out = array_merge($out, array('', '# ' . $duty['name'], $duty['text']), array_map(function ($right) {
            return '- ' . $right;
        }, $duty['rights']));
    }

    $out = array_merge($out, array('', '== ' . lang('History') . ' =='));

    foreach ($left['history'] as $entry) {
        $out[] = $by($entry['at'], $entry['by']) . ' · ' . (($entry['code'] === 'allowed') ? lang('Permission given') : lang('Rights taken away'));

        foreach ($entry['lines'] as $line) {
            $text = ($line['code'] === 'address') ? lang('A report address') : $line['text'];
            $out[] = '  ' . (($line['side'] === 'came') ? '+ ' : '- ') . (($line['duty'] !== '') ? $line['duty'] . ': ' : '') . $text;
        }
    }

    $out = array_merge($out, array('', '== ' . lang('Notebook') . ' =='));
    $outside = 0;

    foreach ($left['pages'] as $page) {
        $lines = array_filter($page['lines'], function ($line) {
            return !$line['outside'];
        });
        $outside += count($page['lines']) - count($lines);
        $out = $lines ? array_merge($out, array('', '# ' . $page['name'], ws_keeper_page_text($lines))) : $out;
    }

    if ($outside > 0) {
        $out = array_merge($out, array('', lang(array('string' => 'Lines left out, as they were written after reading words from outside the team: {var:1}', 'vars' => $outside))));
    }

    if ($left['notebook_taken']) {
        $out[] = lang('The notebook was kept for the new Site keeper.');
    }

    $out = array_merge($out, array('', '== ' . lang('Run log') . ' =='));
    $before = 0;
    $count = 0;

    while (($count < WS_KEEPER_REMOVED_FILE_RUNS) && ($runs = ws_keeper_removed_runs($viewer, $id, $now, $before))) {
        foreach ($runs as $run) {
            $out[] = '';
            $out[] = '# ' . $day($run['at']) . ' · ' . $run['duty'] . (($run['outcome'] !== '') ? ' · ' . $run['outcome'] : '') . ($run['trial'] ? ' · ' . lang('Trial run') : '');
            $out[] = implode(', ', array_map(function ($figure) {
                return $figure['label'] . ' ' . $figure['value'];
            }, $run['figures']));

            foreach ($run['lines'] as $line) {
                $out[] = '  ' . $day($line['at']) . ' ' . $line['text'];
            }

            $before = $run['id'];
            $count++;
        }
    }

    if ($left['runs'] > $count) {
        $out = array_merge($out, array('', lang(array('string' => 'Older runs left out of this file: {var:1}', 'vars' => $left['runs'] - $count))));
    }

    log_activity(lang('what the removed Site keeper left was downloaded'));

    return array('name' => 'site-keeper-' . date('Y-m-d', $left['removed_at']) . '.txt', 'text' => implode("\n", $out) . "\n");
}

/* ---------------------------------------------------------------------------
   Keeping the notebook
   --------------------------------------------------------------------------- */

/**
 * "Keep the notebook": the notebook of the keeper removed last goes over to
 * the one the site has now. Its lines keep their day, their mark of words
 * from outside and their page; a page is read by the duty of the same key
 * (ws_keeper_removed() gives the keys), and one whose duty is not taken over
 * goes with the weekly upkeep.
 *
 * @param array|null $viewer
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_notebook_keep($viewer, $now)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    if (!ws_site_keeper_may($viewer)) {
        return $fail(lang('Only an administrator reads the Site keeper\'s notebook.'));
    }

    $keeper = ws_site_keeper();
    $old = ws_keeper_removed_rows($now)[0] ?? null;

    if (empty($keeper['living'])) {
        return $fail(lang('This site has no Site keeper.'));
    }

    $lines = $old ? ws_keeper_removed_lines($old) : array();

    if (!$lines) {
        return $fail(lang('There is no notebook left to keep.'));
    }

    $pages = array();

    foreach (array_merge($lines, ws_keeper_lines($keeper)) as $line) {
        $pages[$line['page']][] = $line;
    }

    foreach ($pages as $page) {
        if (ws_keeper_page_percent($page, ws_keeper_page_max()) > 100) {
            return $fail(lang('That page is full. Delete a line of it first.'));
        }
    }

    // First whose they are, so that an upkeep between the two writes leaves
    // them; of two presses at once one writes it.
    $claimed = pg_config_text_claim(WS_KEEPER_KEPT_ROW, pg_config_text(WS_KEEPER_KEPT_ROW), (string) json_encode(array('keeper' => $keeper['id'], 'from' => ws_keeper_lines_from($old))));

    if (!$claimed) {
        return $fail(lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $kept = &pg_config_texts_kept();
    unset($kept[WS_KEEPER_KEPT_ROW]);

    db_q("UPDATE ws_channel_memory SET expires_at = 0, updated_at = ?, tags = REPLACE(tags, ',why-keeper', '') WHERE id IN (" . implode(',', array_column($lines, 'id')) . ") AND user_id = ?",
        array((int) $now, PG_SITE_KEEPER_ID));
    log_activity(lang('the notebook of the removed Site keeper was kept for the new one'));

    return array('ok' => true, 'error' => '');
}

/* ---------------------------------------------------------------------------
   Deleting
   --------------------------------------------------------------------------- */

/**
 * Deletes what keepers removed 30 days ago left (from
 * workspace_recurring_job.php). The changes they made, the cards in their
 * channel and the Site Log are not theirs and stay.
 *
 * @param int $now
 * @return int how many keepers were emptied for good
 */
function ws_keeper_removed_sweep($now)
{
    $count = 0;

    if (!ws_site_keeper_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    foreach ((array) db_items("SELECT * FROM ws_site_keepers WHERE living IS NULL AND ended_at > 0 AND ended_at <= '" . ((int) $now - WS_KEEPER_REMOVED_KEPT) . "'
        AND (permission IS NOT NULL OR report IS NOT NULL) ORDER BY id LIMIT 5") as $row) {
        $keeper = ws_site_keeper_row($row);

        // Its own row last: until then the next pass goes on here.
        if (!ws_keeper_removed_runs_empty($keeper)) {
            break;
        }

        ws_keeper_removed_flows_empty($keeper);
        ws_keeper_removed_notebook_delete($keeper);

        // The mails that waited to be seen, with their duties' names.
        $seen = json_decode((string) pg_config_text('ws_site_keeper_seen'), true);

        if (is_array($seen) && ((int) ($seen['keeper'] ?? 0) === $keeper['id'])) {
            pg_config_text_save('ws_site_keeper_seen', '');
        }

        // What its runs noted for the single wakes they set.
        if (pg_schema_has('ws_site_keeper_wakes')) {
            db_q("UPDATE ws_site_keeper_wakes SET note = '' WHERE keeper_id = ?", array($keeper['id']));
        }

        foreach (array(WS_KEEPER_STOPS_ROW, WS_KEEPER_KEPT_ROW, 'ws_site_keeper_silent') as $name) {
            $kept = json_decode((string) pg_config_text($name), true);

            if (is_array($kept) && ((int) ($kept['keeper'] ?? 0) === $keeper['id'])) {
                pg_config_text_save($name, '');
            }
        }

        db_q("UPDATE ws_site_keepers SET permission = NULL, report = NULL WHERE id = ? AND living IS NULL", array($keeper['id']));
        log_activity(lang('what the removed Site keeper left was deleted for good'));
        $count++;
    }

    return $count;
}

/**
 * Empties the log of a removed keeper's runs: the duty's text each was made
 * with, what it asked and was answered, and the words of its records.
 *
 * @param array $keeper
 * @return bool whether none is left
 */
function ws_keeper_removed_runs_empty($keeper)
{
    if (!ws_assist_ready()) {
        return true;
    }

    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND created_at <= '" . $keeper['ended_at'] . "'
        AND COALESCE(config, '') <> '{}' ORDER BY id LIMIT " . WS_KEEPER_REMOVED_SWEEP));

    if (!$ids) {
        return true;
    }

    $of = implode(',', $ids);
    db_q("UPDATE ws_assist_items SET title = CONCAT('#', record_id), question = '', answer = '', note = '' WHERE job_id IN (" . $of . ")", array());
    db_q("UPDATE ws_ai_requests SET note_text = '', note_reply = NULL, ai_state = NULL, error = '' WHERE assist_job_id IN (" . $of . ")", array());
    // The settings last: they are what a run still to be emptied is found by.
    db_q("UPDATE ws_assist_jobs SET log = '', summary = '', error = '', config = '{}' WHERE id IN (" . $of . ")", array());

    return count($ids) < WS_KEEPER_REMOVED_SWEEP;
}

/**
 * Empties the flows its duties were, in every version, and the questions an
 * application agent was asked for its plan.
 *
 * @param array $keeper
 */
function ws_keeper_removed_flows_empty($keeper)
{
    if (ws_flows_ready()) {
        $ids = array_map('intval', (array) db_values("SELECT id FROM ws_flows WHERE owner_id = '" . PG_SITE_KEEPER_ID . "' AND status = 'binned' AND created_at <= '" . $keeper['ended_at'] . "'"));

        if ($ids) {
            $of = implode(',', $ids);
            db_q("UPDATE ws_flow_versions SET graph = NULL WHERE flow_id IN (" . $of . ")", array());
            // One row a wake, each with a sentence on every start it made.
            db_q("UPDATE ws_scheduled_runs SET detail = '' WHERE action_id IN (SELECT id FROM ws_scheduled_actions WHERE flow_id IN (" . $of . "))", array());
            db_q("UPDATE ws_scheduled_actions SET name = '' WHERE flow_id IN (" . $of . ")", array());
            // What a person told it stands in the run's context, the duty's name too.
            db_q("UPDATE ws_flow_runs SET context = '{}' WHERE flow_id IN (" . $of . ")", array());
            db_q("UPDATE ws_flows SET name = '', draft = NULL WHERE id IN (" . $of . ")", array());
        }
    }

    db_q("UPDATE ws_ai_requests SET ai_state = NULL WHERE agent LIKE 'agent:%' AND message_id = 0 AND ai_state LIKE '%\"keeper_plan\":%' AND status NOT IN ('queued', 'sent', 'running') AND created_at <= ?",
        array($keeper['ended_at']));
}

/**
 * Deletes a removed keeper's notebook, but for lines that are a newer
 * keeper's.
 *
 * @param array $keeper
 */
function ws_keeper_removed_notebook_delete($keeper)
{
    if (ws_memory_person_ready()) {
        $taken = ws_keeper_removed_taken($keeper);
        db_q("DELETE FROM ws_channel_memory WHERE user_id = '" . PG_SITE_KEEPER_ID . "' AND created_at <= ?" . (($taken > 0) ? ' AND created_at < ' . $taken : ''), array($keeper['ended_at']));
    }
}
