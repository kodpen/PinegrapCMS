<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a run of the Site keeper changed by itself, told by the
 * site: when the run has come to rest, one mail holds its publications, its
 * pages (site_keeper_pages_changed.php) and every other record it changed,
 * found from the site's own rows and never from what the run says. A record
 * is named by its kind and number, and of a field only a figure, a day or a
 * choice is said, as every other value may be the assistant's words.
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

/** Changes a mail lists, and a duty's part of the summary. */
define('WS_KEEPER_CHANGES_NAMED', 20);
define('WS_KEEPER_CHANGES_SUMMED', 8);

/** Fields said of one change. */
define('WS_KEEPER_CHANGES_FIELDS', 12);

// ----------------------------------------------------------------------------
// Which changes the site can tell, and which a run made
// ----------------------------------------------------------------------------

/**
 * What each action is called in a mail; an update is said by its fields.
 * Pure but for lang().
 *
 * @return string[] action => words
 */
function ws_keeper_change_acts()
{
    return array(
        'update' => lang('changed'),
        'create' => lang('made'),
        'delete' => lang('deleted'),
        'add'    => lang('records added'),
        'remove' => lang('records taken out'),
    );
}

/**
 * Whether the site can tell people of a change the keeper applied by itself.
 * What it cannot tell waits on its card (ws_keeper_held_more()).
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $types ws_change_types()
 * @return bool
 */
function ws_keeper_can_tell($type, $action, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;

    return (trim((string) ($types[(string) $type]['label'] ?? '')) !== '') && isset(ws_keeper_change_acts()[(string) $action]);
}

/**
 * The changes of runs that no other part of the mail tells: not a
 * publication, not a changed page of the pages' list, and not what the run
 * wrote on a page it made or on a record it published, as the page's and the
 * publication's own lines tell those. Pure.
 *
 * @param array[] $changes ws_ai_changes rows with job_id, of whole runs
 * @param int[]   $listed  the changes ws_keeper_pages_changed() lists
 * @return array[]
 */
function ws_keeper_changes_rest($changes, $listed)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
    $listed = array_flip(array_map('intval', $listed));
    $kinds = array_fill_keys(array('page_new'), 'page') + array_fill_keys(array('form', 'record_new'), 'form') + array_fill_keys(ws_keeper_page_kinds(), 'page');
    $told = array();

    foreach ($changes as $change) {
        $kind = ws_keeper_look_kind($change);
        $made = ((string) $change['record_type'] === 'page_new') && ((string) $change['status'] === 'applied');

        // One the site took back itself is told as that.
        if ((($kind !== '') && (((string) $change['status'] === 'applied') || pg_user_id_is_keeper($change['undone_by'] ?? 0))) || $made) {
            $of = $change['job_id'] . ':' . $kinds[(string) $change['record_type']] . ':' . $change['record_id'];
            $told[$of] = ($kind !== '') ? 'published' : ($told[$of] ?? 'made');
        }
    }

    return array_values(array_filter($changes, function ($change) use ($listed, $kinds, $told) {
        $type = (string) $change['record_type'];

        if (((string) $change['status'] !== 'applied') || isset($listed[(int) $change['id']]) || (ws_keeper_look_kind($change) !== '')) {
            return false;
        }

        $of = (isset($kinds[$type]) && ((string) $change['action'] !== 'delete')) ? ($told[$change['job_id'] . ':' . $kinds[$type] . ':' . $change['record_id']] ?? '') : '';

        return ($of === '') || (($of === 'made') && ($type === 'page_new'));
    }));
}

/**
 * The other changes the keeper made by itself that stand, of one run or of a
 * period.
 *
 * @param int     $job_id 0 for every run
 * @param array[] $pages  ws_keeper_pages_changed() of the same run or period
 * @param int     $from   first second counted, with $to
 * @param int     $to     first second not counted, 0 for no period
 * @return array[] ws_ai_changes rows with job_id, node_id and flow_id
 */
function ws_keeper_changes_own($job_id, $pages, $from = 0, $to = 0)
{
    $alone = "applied_by_kind = 'assist'";
    // Of a period too, the whole run is read: a page it made says what else
    // it wrote there whenever it did.
    $rows = (array) db_items("SELECT c.id, c.record_type, c.record_id, c.action, c.fields, c.status, c.undone_by, c.decided_at, j.id AS job_id, j.node_id, j.flow_id
        FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0" . (((int) $job_id > 0) ? " AND j.id = '" . (int) $job_id . "'" : '') . " AND c." . $alone . " AND c.status IN ('applied', 'undone')"
            . (((int) $to > 0) ? " AND EXISTS (SELECT 1 FROM ws_ai_changes x WHERE x.assist_job_id = c.assist_job_id AND x." . $alone . " AND x.decided_at >= '" . (int) $from . "' AND x.decided_at < '" . (int) $to . "')" : '') . "
        ORDER BY c.id LIMIT 5000");

    return array_values(array_filter(ws_keeper_changes_rest($rows, array_column($pages, 'id')), function ($change) use ($from, $to) {
        return ((int) $to < 1) || (((int) $change['decided_at'] >= (int) $from) && ((int) $change['decided_at'] < (int) $to));
    }));
}

/**
 * Which of the changes told of still stand: one taken back drops out.
 *
 * @param int[] $ids
 * @return int[]
 */
function ws_keeper_changes_standing($ids)
{
    $ids = array_map('intval', $ids);

    return $ids ? array_values(array_intersect($ids, array_map('intval', (array) db_values("SELECT id FROM ws_ai_changes WHERE id IN (" . implode(',', $ids) . ") AND status = 'applied'")))) : array();
}

// ----------------------------------------------------------------------------
// The telling
// ----------------------------------------------------------------------------

/**
 * The publications of a run whose look is over, as lines of the mail. One a
 * person took off the site while it was looked at is no news. Pure.
 *
 * @param array $looks ws_keeper_looks()
 * @return array[] change id => code, type, id
 */
function ws_keeper_looks_told($looks)
{
    $out = array();

    foreach ($looks as $id => $look) {
        if (ws_keeper_look_over($look) && (((string) $look['state'] !== 'left') || ((string) ($look['why'] ?? '') !== 'gone'))) {
            $out[(int) $id] = array(
                'code' => 'article_' . (($look['state'] === 'fine') ? 'live' : $look['state']),
                'type' => ((string) ($look['type'] ?? '') === 'page_publish') ? 'page' : 'post',
                'id'   => (int) ($look['record'] ?? 0),
            );
        }
    }

    return $out;
}

/**
 * A run has come to rest: everything it changed by itself is told in one
 * mail, by the one rule of ws_keeper_own_told(). Each change is told once, by
 * mail or with the summary; one that is written later, as the quiet hours
 * held it, is told after it was.
 *
 * @param array $job ws_assist_jobs row
 * @param int   $now
 * @return array|null ws_keeper_tell_now(); null where nothing is to be told
 */
function ws_keeper_run_told($job, $now)
{
    // The run ends whether or not somebody can be told.
    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
        $id = (int) $job['id'];
        $pages = ws_keeper_pages_changed($id);
        $changes = ws_keeper_changes_own($id, $pages);
        $ids = array_map('intval', array_column($changes, 'id'));
        $all = array('saw' => ws_keeper_looks_told(ws_keeper_looks($id)), 'pages' => array_column($pages, 'page_id', 'id'), 'changes' => array_combine($ids, $ids));

        if (!array_filter($all)) {
            return null;
        }

        $news = array();
        $waits = false;
        // Written down first: of two workers one tells it.
        $kept = ws_assist_config_change($id, function ($config) use ($all, &$news, &$waits) {
            // The second is where a run begun before an update kept its pages.
            $told = array_map('intval', array_merge((array) ($config['keeper_told'] ?? array()), (array) ($config['keeper_pages_told'] ?? array())));
            $news = array_filter(array_map(function ($part) use ($told) {
                return array_diff_key($part, array_flip($told));
            }, $all));

            if (!$news) {
                return $config;
            }

            $waits = !empty($config['keeper_tell_waits']);
            unset($config['keeper_tell_waits']);

            foreach ($news as $part) {
                $told = array_merge($told, array_keys($part));
            }

            return array('keeper_told' => $told) + $config;
        });

        if (!$kept || !$news) {
            return null;
        }

        $records = array_merge(array_column($news['saw'] ?? array(), 'id'), array_column(array_filter($changes, function ($change) use ($news) {
            return isset($news['changes'][(int) $change['id']]) && ((string) $change['record_type'] === 'form');
        }), 'record_id'));

        // What waits for a person goes with it where the run asked for a mail.
        return ws_keeper_own_told($job, array_map(function ($part) {
            return array_values(array_unique($part, SORT_REGULAR));
        }, $news) + array_filter(array('did' => ws_keeper_boxes_left($id, $records))) + ($waits ? array('waits' => ws_keeper_tell_changes($id)['waits']) : array()) + array('run' => $id), $now);
    } catch (\Throwable $e) {
        error_log('Pinegrap: what the Site keeper changed was not told: ' . $e->getMessage());

        return null;
    }
}

/**
 * The changes of runs that never came to rest: cancelled, stopped with
 * everything else, or cut off with their worker (from ws_keeper_look_sweep()).
 * A run with a publication still to be looked at is told after that look.
 *
 * @param int $now
 */
function ws_keeper_run_sweep($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');

    foreach ((array) db_values("SELECT j.id FROM ws_assist_jobs j WHERE j.status IN ('failed', 'stopped') AND j.updated_at >= '" . ((int) $now - WS_KEEPER_LOOK_DAYS * 86400) . "'
        AND j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.trial = 0 ORDER BY j.id LIMIT 100") as $id) {
        $job = ws_assist_job((int) $id);

        if ($job && !ws_keeper_look_owed($job)) {
            ws_keeper_run_told($job, $now);
        }
    }
}

// ----------------------------------------------------------------------------
// The words
// ----------------------------------------------------------------------------

/**
 * The value of a field as a mail may say it: a figure, a day, a yes or no or
 * a choice of a fixed list. Null for every other, which may be the
 * assistant's words or a customer's.
 *
 * @param string $type
 * @param string $name
 * @param array  $spec ws_change_field()
 * @param mixed  $value
 * @return string|null
 */
function ws_keeper_change_value($type, $name, $spec, $value)
{
    if (!in_array((string) $spec[0], array('money', 'int', 'bool', 'date', 'datetime', 'decimal', 'enum'), true) || (ws_change_points_to($type, $name) !== '')
        // A task's column, department and cover are shown by a name.
        || (((string) $spec[0] === 'int') && ($type === 'task') && ($name !== 'estimate_minutes')) || (ws_change_decision_says($type, $name, 'update') !== 'value')) {
        return null;
    }

    return (($value === null) || ($value === '')) ? lang('(empty)') : ws_change_show($type, $name, $value, 60);
}

/**
 * One change in one line: "Product 12: Stock: 5 → 3". Pure but for lang() and
 * the site's forms of a figure and a date.
 *
 * @param array $change ws_ai_changes row
 * @param array $types  ws_change_types()
 * @return string
 */
function ws_keeper_change_line($change, $types)
{
    $type = (string) $change['record_type'];
    $kind = $types[$type] ?? array();
    // Called by the record it is on.
    $on = array('stock' => 'product', 'review_date' => 'page', 'record_review_date' => 'form')[$type] ?? ws_assist_item_type($type);
    $name = trim((string) ($types[$on]['label'] ?? ($kind['label'] ?? $type)) . (((int) $change['record_id'] > 0) ? ' ' . (int) $change['record_id'] : ''));
    $fields = array_values(array_filter((array) json_decode((string) $change['fields'], true), function ($field) {
        return is_array($field) && isset($field['name']);
    }));
    $done = ws_keeper_change_acts()[(string) $change['action']] ?? lang('changed');

    if ((string) $change['action'] !== 'update') {
        $count = in_array((string) $change['action'], array('add', 'remove'), true) ? array_sum(array_map(function ($field) {
            return is_array($field['to'] ?? null) ? count($field['to']) : 0;
        }, $fields)) : 0;

        return $name . ': ' . $done . (($count > 0) ? ' (' . pg_format_number($count, 0) . ')' : '');
    }

    $said = array();

    foreach (array_slice($fields, 0, WS_KEEPER_CHANGES_FIELDS) as $field) {
        $spec = ws_change_field($kind, (string) $field['name']);

        if (!$spec || (ws_change_decision_says($type, (string) $field['name'], 'update') === '')) {
            continue;
        }

        $to = ws_keeper_change_value($type, (string) $field['name'], $spec, $field['to'] ?? null);
        $said[] = (string) ($spec[2] ?? '') . ': ' . (($to === null) ? $done : (array_key_exists('from', $field) ? ws_keeper_change_value($type, (string) $field['name'], $spec, $field['from']) . ' → ' : '') . $to);
    }

    return $name . ': ' . ($said ? implode(' · ', $said) . ((count($fields) > WS_KEEPER_CHANGES_FIELDS) ? ' · …' : '') : $done);
}

/**
 * What a line says of a change that "Undo this run" leaves as it is, a stock
 * count or a deletion: the mail links that button.
 *
 * @param array $change a whole row of ws_ai_changes
 * @param array $types  ws_change_types()
 * @return string '' for one it takes back
 */
function ws_keeper_change_stays($change, $types)
{
    return (ws_agent_undo_reverse($change, $types) === null) ? ws_keeper_stays_words() : '';
}

/** What ws_keeper_change_stays() says, at the end of a line. */
function ws_keeper_stays_words()
{
    return ' (' . lang('“Undo this run” does not take it back') . ')';
}

/**
 * The lines of changes, read anew: one taken back since has none.
 *
 * @param int[] $ids
 * @return string[]
 */
function ws_keeper_changes_lines($ids)
{
    $ids = array_filter(array_map('intval', $ids));
    $types = $ids ? ws_change_types() : array();

    return array_map(function ($change) use ($types) {
        return ws_keeper_change_line($change, $types) . ws_keeper_change_stays($change, $types);
    }, $ids ? (array) db_items("SELECT * FROM ws_ai_changes WHERE id IN (" . implode(',', $ids) . ") AND status = 'applied' ORDER BY id") : array());
}

/**
 * Lines with the ones past a number counted. Pure but for lang().
 *
 * @param string[] $lines
 * @param int      $most
 * @return string[]
 */
function ws_keeper_changes_cut($lines, $most)
{
    return (count($lines) > $most) ? array_merge(array_slice($lines, 0, $most), array(lang(array('string' => 'More is in the panel: {var:1}', 'vars' => pg_format_number(count($lines) - $most, 0))))) : $lines;
}

/**
 * The subject's words where nothing was published. Pure but for lang().
 *
 * @param string[] $lines  ws_keeper_changes_lines()
 * @param int      $pages  how many pages it changed beside
 * @return string
 */
function ws_keeper_changes_subject($lines, $pages)
{
    return ((count($lines) === 1) && ($pages < 1)) ? reset($lines) : lang(array('string' => 'Changes on the site: {var:1}', 'vars' => pg_format_number(count($lines) + $pages, 0)));
}

/**
 * The mail's part of the other changes. The way to take them back stands once
 * in a mail, under the last part of what was changed. Pure but for lang().
 *
 * @param string[] $lines
 * @param int      $run   its job, 0 for none
 * @param array[]  $pages ws_keeper_pages_parts(), none for no page
 * @return array[] the parts of both
 */
function ws_keeper_changes_parts($lines, $run, $pages = array())
{
    if (!$lines) {
        return $pages;
    }

    foreach ($pages as $at => $part) {
        $pages[$at] = array('lines' => array_slice($part['lines'], 0, 1), 'links' => array()) + $part;
    }

    $back = $pages || array_filter($lines, function ($line) {
        return substr($line, -strlen(ws_keeper_stays_words())) !== ws_keeper_stays_words();
    });

    return array_merge($pages, array(array(
        'title' => lang('What it changed by itself'),
        'lines' => array_merge(ws_keeper_changes_cut($lines, WS_KEEPER_CHANGES_NAMED), array($back ? lang('In the panel you can take a change back or pause the duty.') : lang('In the panel you can pause the duty.'))),
        'links' => ((int) $run > 0) ? array(array('url' => ws_keeper_made_run_url($run), 'text' => $back ? lang('See this run or undo it in the panel') : lang('See this run in the panel'))) : array(),
    )));
}

/**
 * The other changes of a period, for the summary, by duty.
 *
 * @param array $figures ws_keeper_figures()
 * @param int   $from
 * @param int   $to
 * @return array the figures with "changed", the lines, where there are any
 */
function ws_keeper_changes_into($figures, $from, $to)
{
    $types = null;

    foreach (ws_keeper_changes_own(0, ws_keeper_pages_changed(0, $from, $to), $from, $to) as $change) {
        $types = ($types === null) ? ws_change_types() : $types;
        $key = (string) preg_replace('/^d_/', '', (string) $change['node_id']);

        // A duty none of whose runs has ended yet.
        $figures += array($key => array('runs' => 0, 'ended' => 0, 'changes' => 0, 'waits' => 0, 'refused' => 0, 'tokens' => 0, 'reasons' => array(), 'flow_id' => (int) $change['flow_id']));
        $figures[$key]['changed'][] = ws_keeper_change_line($change, $types);
    }

    return $figures;
}

/**
 * The lines of the summary. Pure but for lang().
 *
 * @param string[] $lines
 * @return string[]
 */
function ws_keeper_changes_said($lines)
{
    return array_merge(array(lang(array('string' => 'What it changed by itself ({var:1}):', 'vars' => pg_format_number(count($lines), 0)))), ws_keeper_changes_cut($lines, WS_KEEPER_CHANGES_SUMMED));
}
