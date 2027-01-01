<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a run of the Site keeper reads: its duty's text, the
 * wake's note, the duty's page and the common page of the notebook, and what
 * changed on the site since the duty's last run, as counts with record
 * numbers. Lists come as short pages and a record is opened by itself, up to
 * the run's ceilings (ws_keeper_context_settings()). What a run opened and
 * was told is kept here for the checks of site_keeper_proof.php.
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

/** The row of config_text that keeps the ceilings an administrator set. */
define('WS_KEEPER_CONTEXT_ROW', 'ws_site_keeper_context');

/** Rows a list shows at once in a keeper's run. */
define('WS_KEEPER_LIST_ROWS', 20);

/** Record numbers named for each kind that changed since the last run. */
define('WS_KEEPER_NEWS_IDS', 20);

/** Figures and addresses kept of what a request was told. */
define('WS_KEEPER_TOLD_MAX', 4000);

/**
 * The ceilings of a run, each with its default, least and most: records
 * opened, tool calls, a notebook page's size in KB, and the refusals that
 * make a run count as failed. Pure.
 *
 * @return array name => default, least, most
 */
function ws_keeper_context_limits()
{
    return array(
        'records'  => array(50, 1, 500),
        'calls'    => array(80, 5, 500),
        'page_kb'  => array(16, 1, 64),
        'refusals' => array(5, 1, 100),
    );
}

/**
 * The ceilings as they are set; one that is missing or no number has its
 * default. Pure.
 *
 * @param string $stored the row of config_text, '' while nobody set them
 * @return array records, calls, page_kb, refusals
 */
function ws_keeper_context_settings($stored)
{
    $set = json_decode((string) $stored, true);
    $out = array();

    foreach (ws_keeper_context_limits() as $name => $limit) {
        $value = is_array($set) ? ($set[$name] ?? null) : null;
        $out[$name] = is_numeric($value) ? max($limit[1], min($limit[2], (int) $value)) : $limit[0];
    }

    return $out;
}

/**
 * Sets the ceilings.
 *
 * @param array|null $viewer ws_viewer()
 * @param array      $fields some of ws_keeper_context_limits(); the others stay
 * @return array ok, error
 */
function ws_keeper_context_save($viewer, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $kept = ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW));
    $text = (string) json_encode(ws_keeper_context_settings((string) json_encode(array_intersect_key((array) $fields, $kept) + $kept)));

    return pg_config_text_save(WS_KEEPER_CONTEXT_ROW, $text) ? array('ok' => true, 'error' => '')
        : array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
}

// ----------------------------------------------------------------------------
// What a wake is given
// ----------------------------------------------------------------------------

/**
 * What a wake brings beside its duty's text: the note of a single wake
 * (site_keeper_single_wakes.php), the duty's page of the notebook and the
 * common page, and how full the duty's page is (site_keeper_notebook.php).
 *
 * @param array $job ws_assist_jobs row
 * @return array note, page, common, size
 */
function ws_keeper_wake_given($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

    return array('note' => ws_site_keeper_wake_note((int) ($job['run_id'] ?? 0), !empty(ws_keeper_job_duty($job)['after_web']))) + ws_keeper_notebook_given($job);
}

/**
 * The kinds of record whose changes are counted for a wake: the table, its
 * number and its time of change, and which rows count. Pure.
 *
 * @return array kind => table, id, changed, where
 */
function ws_keeper_news_kinds()
{
    return array(
        'order'   => array('orders', 'id', 'last_modified_timestamp', "status <> 'incomplete'"),
        'form'    => array('forms', 'id', 'last_modified_timestamp', "complete = '1'"),
        'comment' => array('comments', 'id', 'last_modified_timestamp', ''),
        'product' => array('products', 'id', 'timestamp', "recycled = '0'"),
        'page'    => array('page', 'page_id', 'page_timestamp', ''),
        'contact' => array('contacts', 'id', 'timestamp', ''),
    );
}

/**
 * The records a text names by kind and number, as pointers: nothing else of
 * a text written after a reading from outside goes to a later run. Pure.
 *
 * @param string $text
 * @return string[] kind:id
 */
function ws_keeper_pointers($text)
{
    preg_match_all('/\b(' . implode('|', array_keys(ws_keeper_news_kinds())) . ')[ :#]{1,2}([1-9]\d{0,9})\b/i', (string) $text, $found, PREG_SET_ORDER);

    return array_slice(array_values(array_unique(array_map(function ($one) {
        return strtolower($one[1]) . ':' . $one[2];
    }, $found))), 0, 10);
}

/**
 * The kinds a duty reads, of those that are counted. Pure.
 *
 * @param array $areas the box's areas => level
 * @param array $reads kinds in no area the duty names
 * @return string[]
 */
function ws_keeper_news_of($areas, $reads)
{
    return array_values(array_filter(array_keys(ws_keeper_news_kinds()), function ($kind) use ($areas, $reads) {
        $area = ws_assist_area_of($kind, 'read');

        return ($area === '') ? in_array($kind, (array) $reads, true) : (($areas[$area] ?? 'off') !== 'off');
    }));
}

/**
 * When the duty last looked at the site: the start of its last run that came
 * to its own end. One that failed or was cut has not seen everything, and one
 * an event, a single wake or a person's order started looked at one matter: what changed is
 * counted from the run before it. A duty that only events wake has no other
 * runs, so there an event's run counts. One that ended early with a wake of
 * its own was told what had changed, so it counts too.
 *
 * @param array $job   ws_assist_jobs row of this run
 * @param bool  $timed the duty has a wake by the clock
 * @return int unix time, 0 for none
 */
function ws_keeper_last_look($job, $timed = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

    return (int) db_value("SELECT started_at FROM ws_assist_jobs
        WHERE flow_id = '" . (int) $job['flow_id'] . "' AND node_id = '" . e((string) $job['node_id']) . "' AND id < '" . (int) $job['id'] . "'
            AND actor_id = '" . (int) $job['actor_id'] . "' AND finished_at > 0 AND status = 'done' AND outcome <> 'failed'
            AND COALESCE(log, '') NOT LIKE '%\"kind\":\"stopped\"%'
            AND NOT EXISTS (SELECT 1 FROM ws_flow_runs r WHERE r.id = ws_assist_jobs.run_id AND (" . ws_site_keeper_wake_apart_sql() . " OR (r.start_key LIKE 'manual:%' AND r.context LIKE '%\"told\":%')" . ($timed ? " OR r.start_key LIKE 'event:%'" : '') . "))
        ORDER BY id DESC LIMIT 1");
}

/**
 * How many records of each kind changed since a moment, with the numbers of
 * the newest.
 *
 * @param string[] $kinds ws_keeper_news_of()
 * @param int      $since
 * @return array kind => kind, count, ids
 */
function ws_keeper_news($kinds, $since)
{
    $out = array();

    foreach (array_intersect_key(ws_keeper_news_kinds(), array_flip($kinds)) as $kind => $of) {
        $from = 'FROM ' . $of[0] . ' WHERE ' . $of[2] . " >= '" . (int) $since . "'" . (($of[3] !== '') ? ' AND ' . $of[3] : '');
        $count = (int) db_value('SELECT COUNT(*) ' . $from);
        $out[$kind] = array(
            'kind'  => $kind,
            'count' => $count,
            'ids'   => ($count > 0) ? array_map('intval', (array) db_values('SELECT ' . $of[1] . ' ' . $from . ' ORDER BY ' . $of[2] . ' DESC, ' . $of[1] . ' DESC LIMIT ' . WS_KEEPER_NEWS_IDS)) : array(),
        );
    }

    return $out;
}

/**
 * What follows the duty's text in a run's first message. Pure.
 *
 * @param array  $given    ws_keeper_wake_given()
 * @param string $woke     "kind:id" of the record whose event started it, or ''
 * @param string $stood    ws_keeper_pass_said(): what the runs before did of the list, or ''
 * @param string $since    the last look in words, '' for the first run
 * @param array  $news     ws_keeper_news()
 * @param array  $settings ws_keeper_context_settings()
 * @param string $began    when the run began, for the time of a wake it sets
 * @return string
 */
function ws_keeper_wake_said($given, $woke, $stood, $since, $news, $settings, $began = '')
{
    $most = (int) $settings['page_kb'] * 1024;
    $parts = ($woke !== '') ? array('What woke this run: the record <#' . $woke . '>. It is not opened yet, and it may stand for others that came while no run could start: look at what changed too.') : array();
    $pointers = false;

    if ($stood !== '') {
        $parts[] = $stood;
    }

    foreach (array('note' => 'The note this wake was set with:', 'page' => 'The page of your notebook for this duty:', 'common' => 'The common page of your notebook:') as $name => $head) {
        if (trim((string) $given[$name]) !== '') {
            $parts[] = $head . "\n" . pg_ai_data_block('keeper ' . $name, mb_strcut((string) $given[$name], 0, $most, 'UTF-8'));
            $pointers = true;
        }
    }

    if ($pointers) {
        $parts[] = 'A note or a notebook line points at something and proves nothing: read it again on the site before you act on it.';
    }

    // The site's own sentence, so no data.
    if ((string) ($given['size'] ?? '') !== '') {
        $parts[] = $given['size'];
    }

    if ($began !== '') {
        $parts[] = 'This run began at ' . $began . ' by the site\'s clock.';
    }

    $lines = array();

    foreach ($news as $kind => $one) {
        $lines[] = $kind . ': ' . (int) $one['count'] . ($one['ids'] ? ' (' . (($one['count'] > count($one['ids'])) ? 'the newest: ' : '') . implode(', ', $one['ids']) . ')' : '');
    }

    $parts[] = ($since === '') ? 'No run that goes through this whole duty has come to its end before: nothing is counted.'
        : 'Changed on the site since this duty last looked (' . $since . '), as counts with record numbers' . ($lines ? ":\n" . implode("\n", $lines) : ': nothing this duty reads is counted.');
    $parts[] = 'What the site holds you to in this run:' . "\n"
        . '- A list is a short page with a total. Open the records you need one by one with read_record: at most ' . (int) $settings['records'] . ' records and ' . (int) $settings['calls'] . ' tool calls.' . "\n"
        . '- Change only a record you opened in this run, and name no other. A record named in a text or found in a list is not opened.' . "\n"
        . '- Write no number, amount, date, name or address you did not read in this run; copy figures from the tools\' answers, never work them out. What you cannot rest on such a reading is left out or written as "Not verified".' . "\n"
        . '- A link in a text you write leads to an address of the site any visitor opens, or to a source you read. What you take from the web stands with its address at the end of the text, under the heading "Source" or "Sources" in the language of the text.';

    return "\n\n" . implode("\n\n", $parts);
}

/**
 * ws_keeper_wake_said() for a job of the keeper's. What the site says in it is
 * kept as read (site_keeper_proof.php), a note or a notebook page is not.
 *
 * @param array $job   ws_assist_jobs row
 * @param array $told  what the run was told, by reference (ws_keeper_told())
 * @return string
 */
function ws_keeper_wake_brief($job, &$told)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');
    $article = ws_keeper_article_run($job);

    // Woken for an article it wrote: that alone, no news and no notebook.
    if ($article > 0) {
        return ws_keeper_article_brief($article);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $duty = ws_keeper_job_duty($job);
    $since = ws_keeper_last_look($job, in_array('at', array_column($duty['wakes'] ?? array(), 'type'), true));
    $kinds = ws_keeper_news_of($duty['areas'] ?? array(), $duty['reads'] ?? array());

    $config = json_decode((string) $job['config'], true);
    $settings = ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW));
    $woke = (string) ($config['started'] ?? '');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
    $stood = ws_keeper_pass_said(ws_keeper_pass_of((int) $job['id']), ws_keeper_agent_is((string) $job['assistant']));
    $day = ($since > 0) ? date('Y-m-d H:i', $since) : '';
    $news = ($since > 0) ? ws_keeper_news($kinds, $since) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_posts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
    $posts = ws_keeper_posts_brief($job, $duty, time()) . ws_keeper_after_web_said($duty);
    // The titles of its earlier articles, given before any tool is called.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_stood.php');
    ws_keeper_facts_shown_keep((int) $job['id'], array('shown' => array(), 'named' => ws_keeper_facts_in_text($posts)));
    $told = ws_keeper_told_add($told, ws_keeper_wake_said(array('note' => '', 'page' => '', 'common' => ''), $woke, '', $day, $news, $settings) . $posts . "\n" . ($config['instruction'] ?? '') . "\n" . date('Y-m-d'), true);

    return ws_keeper_wake_said(ws_keeper_wake_given($job), $woke, $stood, $day, $news, $settings, date('Y-m-d H:i', (int) $job['created_at'])) . $posts . ws_keeper_stood_writer($duty) . ws_keeper_services_brief($job, $duty);
}

// ----------------------------------------------------------------------------
// What a run opened
// ----------------------------------------------------------------------------

/**
 * What the site keeps of a keeper's run, read anew: the tool calls made, the
 * records opened as "kind:id", and the ceiling that was reached.
 *
 * @param int $job_id
 * @return array calls, opened, over ('' | records | calls), and shut for those opened while it could propose nothing
 */
function ws_keeper_run_kept($job_id)
{
    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'"), true);
    $kept = is_array($config) ? (array) ($config['keeper'] ?? array()) : array();

    return array('calls' => (int) ($kept['calls'] ?? 0), 'opened' => array_map('strval', (array) ($kept['opened'] ?? array())), 'over' => (string) ($kept['over'] ?? ''))
        + array_filter(array('shut' => array_map('strval', (array) ($kept['shut'] ?? array()))));
}

/**
 * A page's design read (read_page) as the reading of the page's record. Pure.
 *
 * @param string $name
 * @param array  $args
 * @return array name, args
 */
function ws_keeper_page_read($name, $args)
{
    return ((string) $name === 'read_page') ? array('read_record', array('type' => 'page', 'id' => $args['page_id'] ?? 0)) : array((string) $name, $args);
}

/**
 * Which ceiling a call would pass: a call over the run's most, or the
 * reading of a record that is not among the opened ones once those are as
 * many as may be. Pure.
 *
 * @param array  $kept     ws_keeper_run_kept()
 * @param array  $settings ws_keeper_context_settings()
 * @param string $name     the tool
 * @param array  $args
 * @return string '' | records | calls
 */
function ws_keeper_call_over($kept, $settings, $name, $args)
{
    if ($kept['calls'] >= $settings['calls']) {
        return 'calls';
    }

    list($name, $args) = ws_keeper_page_read($name, $args);
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;

    if (!in_array((string) $name, array('read_record', 'read_site', 'read_module'), true) || ($id <= 0) || (count($kept['opened']) < $settings['records'])) {
        return '';
    }

    $type = is_scalar($args['type'] ?? null) ? strtolower(trim((string) $args['type'])) : '';

    return (($name === 'read_record') && in_array($type . ':' . $id, $kept['opened'], true)) ? '' : 'records';
}

/**
 * The ceiling a run reached, for the function that ends it: none, or its
 * code, which one, how much it may be and how much it was.
 *
 * @param array $job
 * @return array why, of, ceiling, spent
 */
function ws_keeper_context_full($job)
{
    $kept = ws_keeper_run_kept($job['id']);

    if ($kept['over'] === '') {
        return array();
    }

    $settings = ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW));

    return array('why' => 'ceiling', 'of' => $kept['over'], 'ceiling' => $settings[$kept['over']],
        'spent' => ($kept['over'] === 'calls') ? $kept['calls'] : count($kept['opened']));
}

/**
 * Did a run that was cut move on? Yes when it opened a record the run before
 * it had not opened, by the numbers the site kept of both. A run after one
 * that was not cut has nothing to be compared with and counts as moving on;
 * one told other words of the duty, or after a run a person undid, began its
 * list anew.
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_moved_on($job)
{
    $before = db_item("SELECT id, log, config FROM ws_assist_jobs
        WHERE flow_id = '" . (int) $job['flow_id'] . "' AND node_id = '" . e((string) $job['node_id']) . "' AND actor_id = '" . (int) $job['actor_id'] . "' AND id < '" . (int) $job['id'] . "'
        ORDER BY id DESC LIMIT 1");

    if (!is_array($before) || !in_array('stopped', array_column(ws_assist_log_lines((string) $before['log']), 'kind'), true)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
    $told = (string) (json_decode((string) ($job['config'] ?? ''), true)['keeper_run']['words'] ?? '');
    $was = ws_keeper_run_of_list($before, $told) ? ws_keeper_run_kept($before['id']) : array('opened' => array());

    // What the one before could only look at is new to the run that may act on it.
    return (bool) array_diff(ws_keeper_run_kept($job['id'])['opened'], array_diff($was['opened'], $was['shut'] ?? array()));
}

/**
 * The records an answer of a reading tool opened: the one read_record gave,
 * one read by its id elsewhere, and the comments of a list, whose words stand
 * there whole and which no tool opens by themselves. Pure.
 *
 * @param string   $name
 * @param array    $args
 * @param array    $result
 * @param string[] $seen  the kinds with no tag the call marked as read
 * @return string[] kind:id
 */
function ws_keeper_opened_by($name, $args, $result, $seen)
{
    $opened = array_values($seen);
    list($name, $args) = ws_keeper_page_read($name, $args);
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;

    if (($name === 'read_site') && (($result['kind'] ?? '') === 'comments')) {
        foreach (is_array($result['read']['data'] ?? null) ? $result['read']['data'] : array($result['read'] ?? array()) as $row) {
            if ((int) ($row['id'] ?? 0) > 0) {
                $opened[] = 'comment:' . (int) $row['id'];
            }
        }
    } elseif (($name === 'read_record') && ($id > 0)) {
        $opened[] = strtolower(trim((string) (is_scalar($args['type'] ?? null) ? $args['type'] : ''))) . ':' . $id;
    } elseif (in_array($name, array('read_site', 'read_module'), true) && ($id > 0)) {
        $read = (array) ($result['read'] ?? array());
        $tag = $read['tag'] ?? ($read['data']['tag'] ?? '');

        $end = ':' . $id . '>';
        $kind = (is_string($tag) && (strncmp($tag, '<#', 2) === 0) && (substr($tag, -strlen($end)) === $end)) ? (string) substr($tag, 2, -strlen($end)) : '';

        if (($kind !== '') && (strspn($kind, 'abcdefghijklmnopqrstuvwxyz_') === strlen($kind))) {
            $opened[] = $kind . ':' . $id;
        }
    }

    return array_values(array_unique($opened));
}

/**
 * A list as a keeper's run is given it: what a search says of its first
 * records' insides is left out, so a record is known by being opened. Pure.
 *
 * @param string $name
 * @param mixed  $result
 * @return mixed
 */
function ws_keeper_list_lean($name, $result)
{
    if (($name !== 'search_records') || !is_array($result) || !is_array($result['results'] ?? null)) {
        return $result;
    }

    foreach ($result['results'] as $at => $row) {
        $result['results'][$at] = is_array($row) ? array_diff_key($row, array('details' => 1, 'left_out' => 1)) : $row;
    }

    return array('note' => empty($result['results']) ? 'Nothing matched. Try one shorter word.' : 'None of these is opened yet: open the ones you need with read_record.') + $result;
}

/**
 * A list of records read whole, with how many there are where its answer does
 * not say it: counted with the reader's own rights (ws_search_count_records()).
 *
 * @param array $args
 * @param array $result
 * @return array
 */
function ws_keeper_list_total($args, $result)
{
    $tag = $result['read']['data'][0]['tag'] ?? '';

    if (isset($result['total']) || empty($result['read']['has_more']) || !is_string($tag) || !preg_match('/^<#([a-z_]+):/', $tag, $found)
        || array_filter(array_intersect_key($args, array('search' => 1, 'status' => 1, 'of_id' => 1, 'from' => 1, 'to' => 1)))) {
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_search_counts.php');
    $total = ws_search_count_records(ws_ai_viewer(PG_SITE_KEEPER_ID), $found[1], '');

    return ($total === null) ? $result : array('total' => $total) + $result;
}

/**
 * Keeps a call of a keeper's run with the records it opened: counted for the
 * run's ceilings, named for the checks of what a change rests on, and their
 * fields marked as they are now, so that a change made on an older reading is
 * seen (ws_keeper_record_moved()). One opened while the run may propose no
 * change is "shut" until it is opened again with one left. The one place for
 * every way a keeper reads.
 *
 * @param int      $job_id
 * @param string[] $opened "kind:id"
 * @param int|null $turn   the turn that called, null where the site counts none:
 *                         what the last one opened is "last" (ws_keeper_run_done())
 */
function ws_keeper_call_kept($job_id, $opened, $turn = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run.php');
    $job = $opened ? ws_assist_job((int) $job_id) : null;
    $left = !$job || ws_keeper_changes_left($job, ws_keeper_job_duty($job));

    ws_assist_config_change((int) $job_id, function ($config) use ($opened, $turn, $left) {
        $kept = (array) ($config['keeper'] ?? array());
        $shut = (array) ($kept['shut'] ?? array());
        $shut = $left ? array_diff($shut, $opened) : array_merge($shut, array_diff($opened, (array) ($kept['opened'] ?? array())));
        $kept = ($shut ? array('shut' => array_values(array_unique($shut))) : array()) + array_diff_key($kept, array('shut' => true));

        if ($turn !== null) {
            $last = ((int) ($kept['turn'] ?? -1) === (int) $turn) ? (array) ($kept['last'] ?? array()) : array();
            $kept = array('turn' => (int) $turn, 'last' => array_values(array_unique(array_merge($last, $opened)))) + $kept;
        }

        $config['keeper'] = array(
            'calls'  => (int) ($kept['calls'] ?? 0) + 1,
            'opened' => array_values(array_unique(array_merge((array) ($kept['opened'] ?? array()), $opened))),
        ) + $kept;

        return $config;
    });

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
    ws_keeper_read_keep((int) $job_id, $opened);
}

/**
 * Runs a tool of a keeper's run (from ws_ai_tool_run()): lists in short
 * pages, the call and what it opened counted, and what the run was told kept
 * for the checks. A call over a ceiling marks the run, which then ends as at
 * its ceiling of tokens (ws_keeper_context_full()).
 *
 * @param array  $row   the request
 * @param array  $state the conversation, by reference
 * @param string $name
 * @param array  $args
 * @return array what the model is told
 */
function ws_keeper_tool_run($row, &$state, $name, $args)
{
    $job_id = (int) $row['assist_job_id'];
    $over = ws_keeper_call_over(ws_keeper_run_kept($job_id), ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW)), $name, $args);

    if ($over !== '') {
        ws_assist_config_change($job_id, function ($config) use ($over) {
            $config['keeper'] = array('over' => $over) + (array) ($config['keeper'] ?? array());

            return $config;
        });

        return array('error' => 'This run has ' . (($over === 'records') ? 'opened as many records' : 'made as many tool calls') . ' as it may. It ends here and the next one goes on: call no more tools.');
    }

    // The proposals of the report channel are what earlier runs wrote.
    if (($name === 'read_module') && is_scalar($args['kind'] ?? null) && (strtolower(trim((string) $args['kind'])) === 'decisions')) {
        return array('error' => 'What earlier runs proposed is not read in this run: read the records as they are now.');
    }

    if (in_array($name, array('read_site', 'read_module'), true)) {
        $args['limit'] = max(1, min(WS_KEEPER_LIST_ROWS, is_numeric($args['limit'] ?? null) ? (int) $args['limit'] : WS_KEEPER_LIST_ROWS));
    }

    $before = (array) ($state['seen'] ?? array());
    $state['keeper_in'] = 1;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    ws_site_keeper_reading(true);

    try {
        // What the tool itself writes, a file or a line of a log, is the run's.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run.php');
        $result = ws_keeper_as_run(ws_assist_job($job_id), function () use ($row, &$state, $name, $args, $job_id) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');

            $list = in_array((string) $name, array('read_site', 'read_module', 'search_records'), true) && empty($args['id']);

            return ws_keeper_list_read_on($args, $state, $list ? ws_keeper_pass_of($job_id)['done'] : array(), function ($args) use ($row, &$state, $name) {
                return ws_ai_tool_run($row, $state, $name, $args);
            });
        });
    } finally {
        ws_site_keeper_reading(false);
        unset($state['keeper_in']);
    }

    $given = is_array($result) && empty($result['error']);

    if (is_array($result)) {
        // The words of a known other hand: left out of a list or an error, a mark on the run that opened them.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
        $result = ws_keeper_whose_words_given(ws_assist_job($job_id), $name, (array) $args, $result);
    }

    // A draft of somebody else on the subject stops nothing, and is named.
    if ($given) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
        $beside = ws_keeper_drafts_beside($name, $args);
        $result += ($beside !== '') ? array('draft_there' => $beside) : array();
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');
        ws_keeper_facts_shown_keep($job_id, ws_keeper_facts_shown($name, (array) $args, $result), isset($result['listed']));
        unset($result['titles_of']);
    }

    $types = ws_change_types();
    $rows = !$given ? array() : array_filter(array_diff((array) ($state['seen'] ?? array()), $before), function ($one) use ($types) {
        $type = explode(':', (string) $one)[0];

        return isset($types[$type]) && ((string) $types[$type]['tag'] === '');
    });
    $opened = $given ? ws_keeper_opened_by($name, $args, $result, $rows) : array();

    foreach ($opened as $record) {
        ws_ai_seen_record($state, explode(':', $record)[0], (int) explode(':', $record)[1]);
    }

    ws_keeper_call_kept($job_id, $opened, (int) ($row['ai_steps'] ?? 0));

    if ($given) {
        $result = ws_keeper_list_lean($name, ws_keeper_list_total($args, $result));
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
        $state['keeper_told'] = ws_keeper_told_by((array) ($state['keeper_told'] ?? array()), $name, $args, $result, $opened);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_names.php');
        ws_keeper_names_keep($job_id, $name, $args, $result);
    }

    // After what is kept as read: a text of the run may rest on no such figure.
    if (is_array($result)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_carry_on.php');
        $result['run'] = ws_keeper_left_said(WS_KEEPER_TURNS - 1 - (int) ($row['ai_steps'] ?? 0),
            ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW))['calls'] - ws_keeper_run_kept($job_id)['calls']);
    }

    return $result;
}
