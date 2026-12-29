<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the pages a run of the Site keeper changed by itself: found from
 * the site's own rows, never from what the run says, and told by mail once.
 * A page the same run made or published is told as that
 * (site_keeper_report_made.php). A page is named by its number alone.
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

/** Pages named in one line. */
define('WS_KEEPER_PAGES_NAMED', 20);

/** The kinds of change that touch a page visitors may see. */
function ws_keeper_page_kinds()
{
    return array('page', 'page_text', 'page_publish', 'page_restore', 'page_times');
}

/** The areas of a permission a page is changed under; one is published under another. */
function ws_keeper_page_areas()
{
    return array_values(array_unique(array_filter(array_merge(array('page_design'), array_map(function ($kind) {
        return (string) ws_assist_area_of($kind, 'update');
    }, array_diff(ws_keeper_page_kinds(), array('page_publish')))))));
}

/**
 * The changes of pages among a run's changes, without the pages the run made
 * or put on the site. Pure.
 *
 * @param array[] $changes ws_ai_changes rows with job_id
 * @return array[]
 */
function ws_keeper_pages_of($changes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    $told = array();

    foreach ($changes as $change) {
        if (((string) $change['record_type'] === 'page_new') || (ws_keeper_look_kind($change) === 'page')) {
            $told[$change['job_id'] . ':' . $change['record_id']] = true;
        }
    }

    return array_values(array_filter($changes, function ($change) use ($told) {
        return ((string) $change['status'] === 'applied') && ((string) $change['applied_by_kind'] === 'assist') && ((int) $change['record_id'] > 0)
            && in_array((string) $change['record_type'], ws_keeper_page_kinds(), true) && !isset($told[$change['job_id'] . ':' . $change['record_id']]);
    }));
}

/**
 * The changes of pages the keeper made by itself that stand, of one run or of
 * a period. A design has its number below zero, as it has none among the
 * changes.
 *
 * @param int $job_id 0 for every run
 * @param int $from   first second counted, with $to
 * @param int $to     first second not counted, 0 for no period
 * @return array[] id, page_id, node_id, flow_id
 */
function ws_keeper_pages_changed($job_id, $from = 0, $to = 0)
{
    $of = "j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0" . (((int) $job_id > 0) ? " AND j.id = '" . (int) $job_id . "'" : '');
    // Of a period too, a page the run made or published stands for itself
    // whenever it did.
    $in = function ($at) use ($from, $to) {
        return ((int) $to > 0) ? " AND " . $at . " >= '" . (int) $from . "' AND " . $at . " < '" . (int) $to . "'" : '';
    };
    $kinds = "'" . implode("', '", ws_keeper_page_kinds()) . "'";
    $rows = (array) db_items("SELECT c.id, c.record_type, c.record_id, c.action, c.fields, c.status, c.applied_by_kind, c.decided_at, j.id AS job_id, j.node_id, j.flow_id
        FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE " . $of . " AND ((c.status = 'applied' AND c.record_type IN (" . $kinds . ")" . $in('c.decided_at') . ")
            OR (c.status IN ('pending', 'applying', 'applied', 'undone') AND c.record_type IN ('page_new', 'page_publish')" . (((int) $to > 0) ? " AND EXISTS (SELECT 1 FROM ws_ai_changes x WHERE x.assist_job_id = c.assist_job_id AND x.record_type IN (" . $kinds . ")" . $in('x.decided_at') . ")" : '') . "))
        ORDER BY c.id LIMIT 5000");
    $out = array();

    foreach (ws_keeper_pages_of($rows) as $change) {
        if (((int) $to > 0) && (((int) $change['decided_at'] < (int) $from) || ((int) $change['decided_at'] >= (int) $to))) {
            continue;
        }

        $out[] = array('id' => (int) $change['id'], 'page_id' => (int) $change['record_id'], 'node_id' => (string) $change['node_id'], 'flow_id' => (int) $change['flow_id']);
    }

    if (pg_schema_has('design_proposals', 'request_id')) {
        foreach ((array) db_items("SELECT p.id, p.page_id, j.node_id, j.flow_id FROM design_proposals p INNER JOIN ws_ai_requests r ON r.id = p.request_id INNER JOIN ws_assist_jobs j ON j.id = r.assist_job_id
            WHERE " . $of . " AND p.status = 'applied' AND p.page_id > 0 AND p.decided_by = '" . PG_SITE_KEEPER_ID . "'" . $in('p.decided_at') . " ORDER BY p.id LIMIT 500") as $row) {
            $out[] = array('id' => -(int) $row['id'], 'page_id' => (int) $row['page_id'], 'node_id' => (string) $row['node_id'], 'flow_id' => (int) $row['flow_id']);
        }
    }

    return $out;
}

/**
 * Which of the pages told of a run still hold a change of it: one whose
 * changes were all taken back drops out.
 *
 * @param int[] $pages
 * @param int   $run its job
 * @return int[]
 */
function ws_keeper_pages_standing($pages, $run)
{
    return ((int) $run > 0) ? array_values(array_intersect(array_map('intval', $pages), array_column(ws_keeper_pages_changed((int) $run), 'page_id'))) : array_values($pages);
}

/**
 * A run has come to rest: the pages it changed by itself are told in one mail,
 * by the rule of a publication. Each change is told once, by mail or with the
 * summary; one that is written later, as the quiet hours held it, is told
 * after it was.
 *
 * @param array $job ws_assist_jobs row
 * @param int   $now
 * @return array|null ws_keeper_tell_now(); null where nothing is to be told
 */
function ws_keeper_pages_told($job, $now)
{
    // The run ends whether or not somebody can be told.
    try {
        $changes = array_column(ws_keeper_pages_changed((int) $job['id']), 'page_id', 'id');

        if (!$changes) {
            return null;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
        $news = array();
        // Written down first: of two workers one tells it.
        $kept = ws_assist_config_change((int) $job['id'], function ($config) use ($changes, &$news) {
            $told = array_map('intval', (array) ($config['keeper_pages_told'] ?? array()));
            $news = array_diff_key($changes, array_flip($told));

            return $news ? array('keeper_pages_told' => array_merge($told, array_keys($news))) + $config : $config;
        });

        return ($kept && $news) ? ws_keeper_own_told($job, array('pages' => array_values(array_unique($news)), 'run' => (int) $job['id']), $now) : null;
    } catch (\Throwable $e) {
        error_log('Pinegrap: the pages the Site keeper changed were not told: ' . $e->getMessage());

        return null;
    }
}

/**
 * The changed pages of runs that never came to rest: cancelled, stopped with
 * everything else, or cut off with their worker (from ws_keeper_look_sweep()).
 *
 * @param int $now
 */
function ws_keeper_pages_sweep($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

    foreach ((array) db_values("SELECT j.id FROM ws_assist_jobs j WHERE j.status IN ('failed', 'stopped') AND j.updated_at >= '" . ((int) $now - WS_KEEPER_LOOK_DAYS * 86400) . "'
        AND j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 ORDER BY j.id LIMIT 100") as $id) {
        $job = ws_assist_job((int) $id);

        if ($job) {
            ws_keeper_pages_told($job, $now);
        }
    }
}

/**
 * The addresses of the pages a mail may name: those in folders open to all
 * visitors. One the keeper made, or whose address it wrote, keeps its number,
 * as that address is the assistant's words.
 *
 * @param int[] $pages
 * @return string[] page id => address
 */
function ws_keeper_pages_called($pages)
{
    $ids = implode(',', array_unique(array_map('intval', $pages)));
    $open = ($ids !== '') ? implode(',', array_map('intval', pg_public_folder_ids())) : '';

    return ($open === '') ? array() : array_column((array) db_items("SELECT p.page_id, p.page_name FROM page p WHERE p.page_id IN (" . $ids . ") AND p.page_folder IN (" . $open . ")
        AND NOT EXISTS (SELECT 1 FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND c.record_id = p.page_id AND c.status = 'applied'
            AND (c.record_type = 'page_new' OR (c.record_type = 'page' AND c.fields LIKE '%\"name\":\"address\"%')))"), 'page_name', 'page_id');
}

/**
 * The pages in one line: "about-us, Page 14". Pure but for lang().
 *
 * @param int[]    $pages
 * @param string[] $called ws_keeper_pages_called()
 * @return string
 */
function ws_keeper_pages_names($pages, $called = array())
{
    $pages = array_values(array_unique(array_map('intval', $pages)));

    return implode(', ', array_map(function ($page) use ($called) {
        return (string) ($called[$page] ?? (lang('Page') . ' ' . $page));
    }, array_slice($pages, 0, WS_KEEPER_PAGES_NAMED))) . ((count($pages) > WS_KEEPER_PAGES_NAMED) ? ', …' : '');
}

/**
 * The line of the summary. Pure but for lang().
 *
 * @param int[]    $pages
 * @param string[] $called ws_keeper_pages_called()
 * @return string
 */
function ws_keeper_pages_said($pages, $called = array())
{
    return lang(array('string' => 'Pages it changed by itself ({var:1}): {var:2}', 'vars' => array(pg_format_number(count(array_unique($pages)), 0), ws_keeper_pages_names($pages, $called))));
}

/**
 * The subject's words. Pure but for lang().
 *
 * @param int[]    $pages
 * @param string[] $called ws_keeper_pages_called()
 * @return string
 */
function ws_keeper_pages_subject($pages, $called = array())
{
    return (count($pages) === 1) ? lang(array('string' => 'Page {var:1} was changed', 'vars' => (string) ($called[(int) reset($pages)] ?? (int) reset($pages))))
        : lang(array('string' => 'Pages changed: {var:1}', 'vars' => pg_format_number(count($pages), 0)));
}

/**
 * The mail's part of the changed pages, one for a run. The caller has loaded
 * site_keeper_report_made.php. Pure but for lang().
 *
 * @param int[]    $pages
 * @param int      $run    its job, 0 for none
 * @param string[] $called ws_keeper_pages_called()
 * @return array[] title, lines, links
 */
function ws_keeper_pages_parts($pages, $run, $called = array())
{
    return array(array(
        'title' => lang('Pages it changed by itself'),
        'lines' => array(ws_keeper_pages_names($pages, $called), lang('In the panel you can take a change back or pause the duty.')),
        'links' => ((int) $run > 0) ? array(array('url' => ws_keeper_made_run_url($run), 'text' => lang('See this run or undo it in the panel'))) : array(),
    ));
}

/**
 * The pages changed in a period, for the summary, by duty.
 *
 * @param array $figures ws_keeper_figures()
 * @param int   $from
 * @param int   $to
 * @return array the figures with "pages", the numbers, and "called", the
 *               addresses that may be said, where there are any
 */
function ws_keeper_pages_into($figures, $from, $to)
{
    $changes = ws_keeper_pages_changed(0, $from, $to);
    $called = ws_keeper_pages_called(array_column($changes, 'page_id'));

    foreach ($changes as $change) {
        $key = (string) preg_replace('/^d_/', '', $change['node_id']);

        // A duty none of whose runs has ended yet.
        $figures += array($key => array('runs' => 0, 'ended' => 0, 'changes' => 0, 'waits' => 0, 'refused' => 0, 'tokens' => 0, 'reasons' => array(), 'flow_id' => $change['flow_id']));
        $figures[$key]['pages'][$change['page_id']] = $change['page_id'];
        $figures[$key]['called'] = $called;
    }

    return $figures;
}
