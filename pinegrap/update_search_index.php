<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
// This script is responsible for looping through necessary pages and files and storing the URL
// and plain text content for each item in the database for full-text searching.

// Set constant to take note that this script is updating the search index,
// so that in other code in other files it knows to do special things.
// For example, we don't want the initialize_user() function to see remember me
// data in a cookie for the visitor that is running this script and try to add info to the session,
// because we don't want the rest of this script to run as any specific user.
define('UPDATE_SEARCH_INDEX', true);

// Sites that share a hosting account start their cron jobs on the same
// second; a command-line run waits a few seconds fixed for this install
// first (includes/cron_start_wait.php). --now starts at once.
if (!defined('PG_CRON_ENTRY')) {
    define('PG_CRON_ENTRY', true);
}
require_once(dirname(__FILE__) . '/includes/cron_start_wait.php');
pg_cron_start_wait(dirname(__FILE__));

include('init.php');

// This feature can take a long time to run for a large site,
// so increase the allowed execution time for the PHP script.
pg_ini_set('max_execution_time', '9999');

require_once(dirname(__FILE__) . '/get_page_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/document_text.php');

// init.php only defines this when there is an HTTP host. Run from the command
// line it is missing, and a custom form page reads it for its send_to field:
// in PHP 8 that is a thrown Error, so the first form page in the index ended
// the whole run. The field is a hidden input, which never reaches the indexed
// text. Same fallback as seo_analyze_job.php.
if (!defined('REQUEST_URL')) {
    define('REQUEST_URL', defined('PATH') ? PATH : '/');
}

// A background run is the command line (crontab) or the general job's
// dispatcher, as for every other scheduled job (pg_cron_is_background_run());
// any other request is a web run.
$search_index_web = !pg_cron_is_background_run() && !defined('PG_SEARCH_INDEX_INSTALL');

// A run for the pages a design just brought to the site
// (includes/fn/site_search_new_pages.php) writes their lines and those of the
// records they show, and nothing else: the editor asks for it after a save
// (`new_pages`, as a panel request), the installer after its design template
// (includes/install_search_index.php). The asker may leave the page.
$search_index_new = ($search_index_web && !empty($_POST['new_pages'])) || defined('PG_SEARCH_INDEX_INSTALL');

if ($search_index_new) {
    pg_ignore_user_abort(true);
}

// If this script is being run from a web browser (i.e. not a cron job),
// then record login info from session for authentication later, and then
// save and close the session, so that the rest of the script does not run as
// this user (content stored in the search index is generic, not specific to
// this user) and so that the manager's other panel requests do not wait on the
// session lock while pages are drawn. Closing writes the session as it was,
// so the user stays signed in. Also, verify that user has access to run this.
$search_index_token = '';

if ($search_index_web) {
    $username = $_SESSION['sessionusername'] ?? '';
    $userid = $_SESSION['sessionuserid'] ?? '';
    $search_index_token = (string) ($_SESSION['software']['token'] ?? '');

    session_write_close();
    $_SESSION = array();

    // The session's account must still be a manager or above and not
    // disabled: the session outlives an account disabled meanwhile.
    if (!pg_user_row_runs_manager_tools(pg_session_manager_row($userid))) {
        log_activity(lang('access denied to update search index'), $username);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // A run from the panel is a POST with the form token; a link opened from
    // another site must not start a crawl. The general job, when a browser
    // opens job.php, dispatches this script as a background run without either.
    if (!pg_search_index_web_request_valid($_SERVER['REQUEST_METHOD'] ?? '', $_POST['token'] ?? '', $search_index_token)) {
        output_error(lang('Your session expired. Reload the page and try again.'));
    }
}

// One run at a time, whoever starts it: the panel button and a crontab entry
// take the job's lock in cron_runs as the general job's dispatcher does (it
// has taken it already for a dispatched run, and releases it itself). Two
// runs side by side wrote the same rows twice and fought in the sweep. A
// panel window request takes the job's few minutes; a command-line run, the
// whole pass, takes hours (pg_search_index_claim_seconds()).
if (!defined('PG_CRON_DISPATCH')) {

    if (!pg_cron_claim('update_search_index', pg_search_index_claim_seconds($search_index_web))) {

        if ($search_index_web) {
            output_error(lang('The search index is already being updated. Try again when that run has finished.'));
        }

        exit;
    }

    register_shutdown_function('pg_cron_release', 'update_search_index');
}

// The general job files whatever a script it dispatched printed in the site
// log, as "printed a message while running with the general job", because
// that is how a job reports its own missing settings. This progress page is
// not a message, and it was filed every day. It is discarded at the end of a
// dispatched run instead; an error screen printed on the way still ends the
// run inside this buffer and reaches the site log as before.
// A run for new pages is asked for by a script, which reads its short answer.
if (defined('PG_CRON_DISPATCH') || $search_index_new) {
    ob_start();
}

echo
output_header_secure(array(
    'title' => lang('Update Search Index'),
    'icon' => 'page'
)) . '
    <script type="text/javascript">
        $(document).ready(function() {
            $("html, body").animate({ scrollTop: $(document).height()  });
            $("#start").hide();
            $("#finish").show();
            // #finish is revealed outside any live region; the status region
            // printed in the header announces the end of the run.
            $("#finish_status").text($("#finish_message").text());
        });
    </script>

    <nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body">
        <div class="container-fluid gap-3">
            <span id="start" class="navbar-text d-flex align-items-center gap-3 small" role="status">
                <span class="spinner-border spinner-border-sm fg-success flex-shrink-0" aria-hidden="true"></span>
                ' . lang('Spidering all Pages for text and files and updating the Search Index. Please leave this window open until it is complete') . '...
            </span>
            <span id="finish_status" class="visually-hidden" role="status"></span>
            
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <button title="' . lang('Close') . '" type="button" class="nav-link nav-link-sm position-relative no-popover" onclick="window.close()" aria-label="' . h(lang('Close')) . '">
                        <span class="bi bi-x-lg"></span>
                    </button>
                </li>
            </ul>
        </div>
    </nav>
    <main id="content" class="container py-3">
        <ul class="list-group list-group-flush">';
// The index is one pass in stages (pg_search_index_stages(): pages, the
// visual editor's records, files, the sweep) that may take several runs:
// each run works until its time is up and keeps its place in
// data/temp/search_index.json after every item, and the next run carries on
// from there. The item a run ended inside (a fatal error, an exit, a killed
// process) is skipped and named the next time, so no item stops the pass
// twice. The sweep comes after the last stage and removes the rows older
// than the pass's start, which every row the pass wrote carries.
//
// Between full passes a dispatched run is a delta: the job comes every hour,
// and while no pass is under way and the last one ended less than a day ago
// it re-indexes only the pages and the visual editor's records changed since
// their row (pg_search_index_delta_targets()), keeps no cursor, sweeps
// nothing and leaves the completion marker as it is. The panel button and a
// command-line run always do the full pass.
//
// The pages noted as new are read by a delta run and by the run asked for
// them alone, which leaves a full pass under way at its place.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_new_pages.php');
$search_index_delta = null;
$search_index_new_ids = array();
$search_index_saved_state = pg_search_index_state_read();

if ($search_index_new) {
    $search_index_new_ids = pg_search_new_pages_take();
    $search_index_delta = pg_search_new_pages_targets($search_index_new_ids);
    $search_index_saved_state = null;
} elseif (defined('PG_CRON_DISPATCH') && ($search_index_saved_state === null)) {
    $search_index_runs = pg_cron_last_runs();

    if (!pg_search_index_full_due(is_array($search_index_runs) ? (int) ($search_index_runs['update_search_index_done'] ?? 0) : 0, time())) {
        $search_index_new_ids = pg_search_new_pages_take();
        $search_index_delta = pg_search_new_pages_merge(pg_search_index_delta_targets(), pg_search_new_pages_targets($search_index_new_ids));
        $search_index_saved_state = null;
    }
}

$search_index_state = pg_search_index_next($search_index_saved_state, time());
$timestamp = $search_index_state['started'];

// How long this run may work: a dispatched tick within job.php's time limit,
// a panel window request a short while (the window asks again), a command
// line run until the pass is done.
if (defined('PG_CRON_DISPATCH')) {
    $search_index_budget = pg_cron_time_left(defined('SEO_ANALYZE_TIME_BUDGET') ? (int) SEO_ANALYZE_TIME_BUDGET : 120);
} elseif ($search_index_new) {
    $search_index_budget = pg_search_new_pages_budget();
} elseif ($search_index_web) {
    $search_index_budget = defined('SEO_ANALYZE_BUTTON_BUDGET') ? (int) SEO_ANALYZE_BUTTON_BUDGET : 20;
} else {
    $search_index_budget = 0;
}

$search_index_deadline = ($search_index_budget > 0) ? (microtime(true) + $search_index_budget) : 0;

// What one stage hands the next, kept with the cursor between runs.
$search_index_carry = $search_index_state['carry'];

// The items the pass could not read, every kind together, and the first five
// named for the pass's Site Log line.
$index_failures = (int) ($search_index_carry['failures'] ?? 0);
$index_failure_notes = (array) ($search_index_carry['failure_notes'] ?? array());

// Files whose folder does not say who may open them leave the index first,
// whatever this run then reads.
pg_search_index_drop_beyond();

// What the run is reading, for the Site Log line of a run that stops before
// its end: a fatal error, an exit or redirect inside a page, a memory or time
// limit. The line names the stage, the last item started and the fatal error.
// A run that stops at its time budget ends normally.
$search_index_run = array('stage' => $search_index_state['stage'], 'item' => '', 'done' => false);

register_shutdown_function(function () use (&$search_index_run, &$username) {
    if ($search_index_run['done']) {
        return;
    }

    log_activity(lang(array(
        'string' => 'The search index run stopped before its end: {var:1}',
        'vars' => array(pg_search_index_stop_note($search_index_run['stage'], $search_index_run['item'], error_get_last())))),
        isset($username) ? (string) $username : '');
});

// Create array that we will use to store every item name that is linked in the HTML for all pages
// that are included in the search index.  This will allow us to determine which files should be included in index.
$linked_item_names = (array) ($search_index_carry['linked'] ?? array());

// Create an array that will hold all added calendar event view URLs so that we don't add duplicates.
// Different calendar views might link to the same calendar event view, so that is why this is necessary.
$calendar_event_view_urls = (array) ($search_index_carry['event_urls'] ?? array());

// Create an array that will hold all added form item view URLs so that we don't add duplicates.
// Different form list views might link to the same form item view, so that is why this is necessary.
$form_item_view_urls = (array) ($search_index_carry['record_urls'] ?? array());

// The pages built in the visual editor that carry record lists, collected in
// the page loop: array('page' => page row, 'lists' => list widget configs).
$designer_hosts = (array) ($search_index_carry['designer_hosts'] ?? array());

// The visual editor's record addresses already written, and the detail pages
// already looked up, across the record lists.
$designer_record_urls = (array) ($search_index_carry['designer_record_urls'] ?? array());
$designer_detail_pages = array();

// Set when this run's time is up: the remaining stages wait for the next run.
$search_index_stopped = false;
// The item this run started and has not yet marked finished.
$search_index_open = '';

// Keep the cursor, with what the stages hand on.
$search_index_save = function () use (&$search_index_state, &$linked_item_names, &$calendar_event_view_urls,
    &$form_item_view_urls, &$designer_hosts, &$designer_record_urls, &$index_failures, &$index_failure_notes, $search_index_delta) {
    // A delta run keeps no cursor: the full pass's place stays its own.
    if ($search_index_delta !== null) {
        return;
    }

    $search_index_state['carry'] = array(
        'linked'               => array_values(array_unique($linked_item_names)),
        'event_urls'           => $calendar_event_view_urls,
        'record_urls'          => $form_item_view_urls,
        'designer_hosts'       => $designer_hosts,
        'designer_record_urls' => $designer_record_urls,
        'failures'             => $index_failures,
        'failure_notes'        => $index_failure_notes,
    );
    pg_search_index_state_write($search_index_state);
};

// The records only tree lists lead to, as hosts of the record stage. A read
// that fails is named, and the pass goes on without them.
$search_index_tree_hosts = function () use (&$index_failures, &$index_failure_notes) {
    $saved_error_throws = pg_error_throws();
    pg_error_throws(true);

    try {
        return pg_search_index_tree_hosts(pg_search_open_lists());
    } catch (Throwable $throwable) {
        pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note('', '', $throwable->getMessage(), 200, lang('Record list')));
        return array();
    } finally {
        pg_error_throws($saved_error_throws);
    }
};

// Called at the top of each item of the current stage: marks the item before
// it finished, then says whether to read this one ('run'), pass it ('skip':
// a run ended inside it) or stop here ('stop': the time is up).
$search_index_item = function ($key) use (&$search_index_state, &$search_index_open, &$search_index_stopped,
    &$search_index_run, $search_index_deadline, $search_index_save) {
    if ($search_index_open !== '') {
        $search_index_state = pg_search_index_finish($search_index_state, $search_index_open);
        $search_index_open = '';
    }

    if (($search_index_deadline > 0) && (microtime(true) >= $search_index_deadline)) {
        $search_index_stopped = true;
        $search_index_save();
        return 'stop';
    }

    // The part marker matters only for the item the cursor names as under
    // way; it is removed once read, so it names a part only once.
    $marker = (($search_index_state['current'] !== '') && ($search_index_state['current'] === (string) $key)) ? pg_search_index_marker_read() : null;
    $begin = pg_search_index_begin($search_index_state, $key, $marker);
    $search_index_state = $begin['state'];
    $search_index_save();

    if ($marker !== null) {
        pg_search_index_marker_write(null);
    }

    if ($begin['skip']) {
        $search_index_run['item'] = '';
        return 'skip';
    }

    $search_index_open = (string) $key;
    return 'run';
};

// Parts inside an item: a page's own render, then each calendar event, then
// each classic record; a record list host's records, list by list in widget
// order, records by id. A part's key is its address. Called before each
// part: 'run', 'done' (this pass already wrote it: its address is in the
// carry, or for a page's own render the item has a checkpoint) or 'skip' (a
// tick ended inside it: it keeps its row and is named). Before a part is
// read, only a small marker naming it is written; the cursor with its carry,
// which is large on a big site, is written at pauses and every few seconds,
// so the carry always matches the place it is saved with. A delta run keeps
// no cursor and reads every part.
$search_index_checkpoint = microtime(true);

$search_index_part = function ($part, $written) use (&$search_index_state, $search_index_delta) {
    if ($search_index_delta !== null) {
        return $written ? 'done' : 'run';
    }

    $step = pg_search_index_part_step($search_index_state, $part, $written);

    if ($step === 'run') {
        pg_search_index_marker_write(array(
            'started' => $search_index_state['started'],
            'stage'   => $search_index_state['stage'],
            'item'    => $search_index_state['current'],
            'part'    => (string) $part,
        ));
    }

    return $step;
};

// Called after each part that was read or skipped: the item's checkpoint
// moves to it, and when the time is up the tick pauses the item here and the
// next one resumes after it. True when paused.
$search_index_part_end = function ($part) use (&$search_index_state, &$search_index_open, &$search_index_stopped,
    &$search_index_checkpoint, $search_index_deadline, $search_index_save, $search_index_delta, $search_index_new) {
    if ($search_index_delta !== null) {
        if ($search_index_new && (microtime(true) >= $search_index_deadline)) {
            $search_index_stopped = true;
        }

        return $search_index_stopped;
    }

    pg_search_index_marker_write(null);
    $search_index_state = pg_search_index_part_done($search_index_state, $part);

    if (($search_index_deadline > 0) && (microtime(true) >= $search_index_deadline)) {
        $search_index_state = pg_search_index_pause($search_index_state);
        $search_index_open = '';
        $search_index_stopped = true;
        $search_index_save();

        return true;
    }

    if (microtime(true) - $search_index_checkpoint >= 5) {
        $search_index_save();
        $search_index_checkpoint = microtime(true);
    }

    return false;
};

// Called after a stage's loop: the last item is finished and, unless the
// time ran out, the pass moves to the next stage.
$search_index_stage_end = function () use (&$search_index_state, &$search_index_open, &$search_index_stopped, $search_index_save) {
    if ($search_index_open !== '') {
        $search_index_state = pg_search_index_finish($search_index_state, $search_index_open);
        $search_index_open = '';
    }

    if (!$search_index_stopped) {
        $search_index_state = pg_search_index_advance($search_index_state);
    }

    $search_index_save();
};

// Which pages the index covers is written once, beside the audits' scope
// (pg_render_pass_scope() in includes/fn/background_render.php): the listed
// types, private folders included (search filters its rows by folder), no
// archived folder, and only pages whose own search switch is on.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');

$index_scope = pg_render_pass_scope('index');
$index_types = array();

foreach ($index_scope['types'] as $index_type) {
    $index_types[] = "'" . e($index_type) . "'";
}

$pages = db_items(
    "SELECT
        page.page_id AS id,
        page.page_name AS name,
        page.page_folder AS folder_id,
        page.page_title AS title,
        page.page_meta_description AS meta_description,
        page.page_search_keywords AS search_keywords,
        page.page_type AS type
    FROM page
    LEFT JOIN folder ON page.page_folder = folder.folder_id
    WHERE
        (page.page_search = '1')
        AND (folder.folder_archived = '0')
        AND (page.page_type IN (" . implode(', ', $index_types) . "))
        AND " . (($search_index_delta !== null)
            ? "(page.page_id IN ('" . implode("', '", array_merge(array(0), $search_index_delta['pages'])) . "'))"
            : "(page.page_id > '" . (int) $search_index_state['after'] . "')") . "
    ORDER BY page.page_id ASC");

// Another stage is under way: the pages are done.
if ($search_index_state['stage'] !== 'pages') {
    $pages = array();
}


$count_pages = 1;

// The widgets that make a visual-editor page no item of its own: a record or
// product page, a page doing the work of a type the index leaves out.
$search_index_skipped_widgets = pg_search_index_skipped_widget_types($index_scope['types']);

// Loop through pages in order to store content in database for searching.
foreach ($pages as $page) {

    $search_index_step = $search_index_item($page['id']);

    if ($search_index_step === 'stop') {
        break;
    }

    if ($search_index_step === 'skip') {
        // Its row, events and classic records carry its id: kept, as its
        // render was never reached.
        $search_index_keep = pg_search_index_keep_pages_sql(array($page['id']), $timestamp);
        if ($search_index_keep !== '') {
            db($search_index_keep);
        }
        pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($page['name'], '', lang('A run ended while reading it'), 200, lang('Page')));
        continue;
    }

    $url = encode_url_path($page['name']);

    // A page built in the visual editor carries its record lists and record
    // views as system widgets. Its lists are kept for the record items
    // written after this loop. A record page drawn without ?r= shows its
    // not-found state, so it is not an item itself; its records are. So is a
    // product page drawn without a product, and a page doing the work of a
    // page type the index leaves out (pg_search_index_skipped_widget_types()).
    if ($page['type'] == 'standard') {
        $designer_lists = array();
        $designer_record_page = false;

        foreach (pg_sw_page_widgets($page['id']) as $widget) {
            $widget_type = isset($widget['cfg']['regionType']) ? (string) $widget['cfg']['regionType'] : '';

            if (in_array($widget_type, pg_sw_form_list_types(), true)) {
                $designer_lists[] = $widget['cfg'];
            } elseif (in_array($widget_type, $search_index_skipped_widgets, true)) {
                $designer_record_page = true;
            }
        }

        // A resumed item has listed its host already.
        $last_host = end($designer_hosts);

        if ($designer_lists && !(is_array($last_host) && ((int) ($last_host['page']['id'] ?? 0) === (int) $page['id']))) {
            $designer_hosts[] = array('page' => $page, 'lists' => $designer_lists);
        }

        if ($designer_record_page) {
            continue;
        }
    }

    // The page's own render is its first part: a checkpoint means it is
    // written.
    $search_index_part_step = $search_index_part($url, $search_index_state['part'] !== '');

    if ($search_index_part_step === 'skip') {
        pg_search_index_keep_item($url, $timestamp);
        pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($page['name'], '', lang('A run ended while reading it'), 200, lang('Page')));
    }

    // Get HTML version of page. A page that cannot be drawn keeps its last
    // indexed text; its calendar events or records below are still read.
    $render = array('content' => null, 'error' => '');

    if ($search_index_part_step === 'run') {
        $search_index_run['item'] = $page['name'];
        $render = pg_search_index_render($page['id']);
    }

    if ($search_index_part_step !== 'run') {
        // Written by an earlier tick of this pass, or skipped above.
    } elseif ($render['content'] === null) {
        pg_search_index_keep_item($url, $timestamp);
        pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($page['name'], '', $render['error'], 200, lang('Page')));
    } else {
        $content = $render['content'];

        // Updated linked item names so that later we know which files to include in index.
        $linked_item_names = update_linked_item_names($content, $linked_item_names);

        // Start the promoted keywords off with the content that the editor might have
        // entered into the "Promote on Keyword" page property.
        $promoted_keywords = $page['search_keywords'];

        // Check for more keywords that might appear inside HTML tags with
        // "promote-on-keyword" class.
        $more_promoted_keywords = get_promoted_keywords($content);

        // If more keywords were found, then add them to the promoted keywords.
        if ($more_promoted_keywords != '') {

            // If there are already keywords from the page property,
            // then add a comma and space for separation.
            if ($promoted_keywords != '') {
                $promoted_keywords .= ', ';
            }

            $promoted_keywords .= $more_promoted_keywords;
        }

        // Get plain text version of page.
        $content = pg_search_index_text($content);

        // If the page title is blank, then use the name for the title.
        if ($page['title'] == '') {
            $title = $page['name'];

        // Otherwise use the title.
        } else {
            $title = $page['title'];
        }

        // Add title, meta description, and the promote on keyword terms to content
        // so that there is more data included in index to get better results
        // and so that we can simply search the one content index instead of
        // searching the title, description, and content indexes.
        $content = $title . ' ' . $page['meta_description'] . ' ' . $page['search_keywords'] . ' ' . $content;

        // The topics given to the page's search sections are searched with its
        // text; nothing on the page shows them.
        if (function_exists('pg_search_section_topics') && function_exists('pg_page_tree_json')) {
            $section_topics = pg_search_section_topics(json_decode(pg_page_tree_json($page['id']), true));
            if ($section_topics !== '') $content .= ' ' . $section_topics;
        }

        // Check if a search item already exists for this URL.
        $number_of_items = db_value("SELECT COUNT(*) FROM search_items WHERE url = '" . escape($url) . "'");

        // If a search item already exists, then update it.
        if ($number_of_items == 1) {
            db(
                "UPDATE search_items
                SET
                    url = '" . escape($url) . "',
                    content = '" . escape($content) . "',
                    title = '" . escape($title) . "',
                    description = '" . escape($page['meta_description']) . "',
                    keywords = '" . e($promoted_keywords) . "',
                    page_id = '" . $page['id'] . "',
                    folder_id = '" . $page['folder_id'] . "',
                    timestamp = '" . $timestamp . "'
                WHERE url = '" . escape($url) . "'");

        // Otherwise a search item does not already exist, so insert it.
        } else {
            db(
                "INSERT INTO search_items (
                    url,
                    content,
                    title,
                    description,
                    keywords,
                    page_id,
                    folder_id,
                    timestamp)
                VALUES (
                    '" . escape($url) . "',
                    '" . escape($content) . "',
                    '" . escape($title) . "',
                    '" . escape($page['meta_description']) . "',
                    '" . e($promoted_keywords) . "',
                    '" . $page['id'] . "',
                    '" . $page['folder_id'] . "',
                    '" . $timestamp . "')");
        }

        echo
            '<li class="list-group-item px-3 py-3">
                <div class="d-flex align-items-start gap-3">
                    <small class="fg-secondary flex-shrink-0 text-end mt-1" style="min-width:1.375rem;font-size:0.625rem">' . $count_pages++ . '</small>
                    <div class="flex-fill overflow-hidden">
                        <a href="' . h(URL_SCHEME . HOSTNAME . PATH . $url) . '" target="_blank" class="fw-semibold text-truncate d-block" style="font-size:0.8125rem">' . h($title) . '</a>
                        <div class="fg-secondary text-truncate" style="font-size:0.6875rem">' . h($url) . ($page['meta_description'] ? ' &middot; ' . h($page['meta_description']) : '') . '</div>
                    </div>
                    <span class="badge badge-subtle theme-secondary border flex-shrink-0" style="font-size:0.5625rem">' . lang('Page') . '</span>
                </div>
            </li>';
    }

    if (($search_index_part_step !== 'done') && $search_index_part_end($url)) {
        break;
    }

    // Do additional things depending on the type of page.
    switch ($page['type']) {
        case 'calendar view':
            
            // Get calendars that are allowed for this calendar view page.
            $calendar_ids = db_values("SELECT calendar_id FROM calendar_views_calendars_xref WHERE page_id = '" . $page['id'] . "'");
            
            // If there is at least one calendar allowed for this calendar view page, then continue.
            if (count($calendar_ids) > 0) {
                // Get calendar event view page info for this calendar view page
                $query =
                    "SELECT
                        calendar_event_view_page.page_id AS calendar_event_view_page_id,
                        calendar_event_view_page.page_folder AS calendar_event_view_folder_id,
                        calendar_event_view_page.page_name AS calendar_event_view_page_name,
                        calendar_event_view_page.page_search AS calendar_event_view_search,
                        calendar_event_view_page.page_title AS calendar_event_view_title,
                        calendar_event_view_page.page_meta_description AS calendar_event_view_meta_description,
                        calendar_event_view_page.page_search_keywords AS calendar_event_view_search_keywords,
                        calendar_event_view_folder.folder_archived AS calendar_event_view_archived
                    FROM calendar_view_pages
                    LEFT JOIN page AS calendar_event_view_page ON calendar_view_pages.calendar_event_view_page_id = calendar_event_view_page.page_id
                    LEFT JOIN folder AS calendar_event_view_folder ON calendar_event_view_page.page_folder = calendar_event_view_folder.folder_id
                    WHERE calendar_view_pages.page_id = ?";
                $result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                
                $calendar_event_view_page_id = $row['calendar_event_view_page_id'];
                $calendar_event_view_folder_id = $row['calendar_event_view_folder_id'];
                $calendar_event_view_page_name = $row['calendar_event_view_page_name'];
                $calendar_event_view_search = $row['calendar_event_view_search'];
                $calendar_event_view_title = $row['calendar_event_view_title'];
                $calendar_event_view_meta_description = $row['calendar_event_view_meta_description'];
                $calendar_event_view_search_keywords = $row['calendar_event_view_search_keywords'];
                $calendar_event_view_archived = $row['calendar_event_view_archived'];

                // If the calendar event view, that this calendar view links to,
                // exists and is included in search and is not archived,
                // then continue to get search items for it. While Calendars is
                // switched off its pages draw no event: a search found the
                // event and opened an empty page.
                if (
                    ($calendar_event_view_page_id != '')
                    && (pg_sw_feature_off('calendar_event_view') === '')
                    && ($calendar_event_view_search == 1)
                    && ($calendar_event_view_archived == 0)
                ) {
                    $sql_calendar_condition = "";
                    
                    // Loop through the calendar ID's in order to prepare SQL condition.
                    foreach ($calendar_ids as $calendar_id) {
                        // If the SQL condition is not blank, then add OR separator.
                        if ($sql_calendar_condition != '') {
                            $sql_calendar_condition .= " OR ";
                        }
                        
                        $sql_calendar_condition .= "(calendar_events_calendars_xref.calendar_id = '" . $calendar_id . "')";
                    }
                    
                    // Get all calendar events for this calendar view page,
                    // in a fixed order: each is a part of the page's item.
                    $calendar_events = db_items(
                        "SELECT
                            DISTINCT(calendar_events.id),
                            calendar_events.name,
                            calendar_events.short_description
                        FROM calendar_events_calendars_xref
                        LEFT JOIN calendar_events ON calendar_events_calendars_xref.calendar_event_id = calendar_events.id
                        WHERE
                            (calendar_events.published = '1')
                            AND ($sql_calendar_condition)
                        ORDER BY calendar_events.id ASC");
                    
                    // If there is at least one calendar event, then prepare search items.
                    if (count($calendar_events) > 0) {

                        $path = encode_url_path($calendar_event_view_page_name);
                        
                        // Loop through the calendar events in order to add search items to the database.
                        foreach ($calendar_events as $calendar_event) {
                            $url = $path . '?id=' . $calendar_event['id'];

                            // If this URL has not already been added, then add search item.
                            // Multiple calendar views can link to the same calendar event on the same calendar event view,
                            // so that is why this check is necessary.
                            $search_index_part_step = $search_index_part($url, in_array($url, $calendar_event_view_urls));

                            if ($search_index_part_step === 'skip') {
                                pg_search_index_keep_item($url, $timestamp);
                                pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($calendar_event_view_page_name, (string) $calendar_event['id'], lang('A run ended while reading it'), 200, lang('Event')));
                                $calendar_event_view_urls[] = $url;

                                if ($search_index_part_end($url)) {
                                    break;
                                }

                                continue;
                            }

                            if ($search_index_part_step === 'run') {
                                // Get HTML version of page. An event that cannot be
                                // drawn keeps its last indexed text.
                                $search_index_run['item'] = $url;
                                $render = pg_search_index_render($calendar_event_view_page_id, array('calendar_event_id' => $calendar_event['id']));

                                if ($render['content'] === null) {
                                    pg_search_index_keep_item($url, $timestamp);
                                    pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($calendar_event_view_page_name, (string) $calendar_event['id'], $render['error'], 200, lang('Event')));
                                    $calendar_event_view_urls[] = $url;

                                    if ($search_index_part_end($url)) {
                                        break;
                                    }

                                    continue;
                                }

                                $content = $render['content'];

                                // Updated linked item names so that later we know which files to include in index.
                                $linked_item_names = update_linked_item_names($content, $linked_item_names);

                                // Start the promoted keywords off with the content that the editor might have
                                // entered into the "Promote on Keyword" page property.
                                $promoted_keywords = $calendar_event_view_search_keywords;

                                // Check for more keywords that might appear inside HTML tags with
                                // "promote-on-keyword" class.
                                $more_promoted_keywords = get_promoted_keywords($content);

                                // If more keywords were found, then add them to the promoted keywords.
                                if ($more_promoted_keywords != '') {

                                    // If there are already keywords from the page property,
                                    // then add a comma and space for separation.
                                    if ($promoted_keywords != '') {
                                        $promoted_keywords .= ', ';
                                    }
                                    
                                    $promoted_keywords .= $more_promoted_keywords;

                                }

                                // Get plain text version of page.
                                $content = pg_search_index_text($content);

                                // Add title, meta description, calendar event short description, and the
                                // promote on keyword terms to content
                                // so that there is more data included in index to get better results
                                // and so that we can simply search the one content index instead of
                                // searching the title, description, and content indexes.
                                // We don't have to include the calendar name because that should already exist in the content.
                                $content = $calendar_event_view_title . ' ' . $calendar_event_view_meta_description . ' ' . $calendar_event['short_description'] . ' ' . $calendar_event_view_search_keywords . ' ' . $content;

                                // Check if a search item already exists for this URL.
                                $number_of_items = db_value("SELECT COUNT(*) FROM search_items WHERE url = '" . escape($url) . "'");

                                // If a search item already exists, then update it.
                                if ($number_of_items == 1) {
                                    db(
                                        "UPDATE search_items
                                        SET
                                            url = '" . escape($url) . "',
                                            content = '" . escape($content) . "',
                                            title = '" . escape($calendar_event['name']) . "',
                                            description = '" . escape($calendar_event['short_description']) . "',
                                            keywords = '" . e($promoted_keywords) . "',
                                            page_id = '" . $page['id'] . "',
                                            folder_id = '$calendar_event_view_folder_id',
                                            timestamp = '" . $timestamp . "'
                                        WHERE url = '" . escape($url) . "'");

                                // Otherwise a search item does not already exist, so insert it.
                                } else {
                                    db(
                                        "INSERT INTO search_items (
                                            url,
                                            content,
                                            title,
                                            description,
                                            keywords,
                                            page_id,
                                            folder_id,
                                            timestamp)
                                        VALUES (
                                            '" . escape($url) . "',
                                            '" . escape($content) . "',
                                            '" . escape($calendar_event['name']) . "',
                                            '" . escape($calendar_event['short_description']) . "',
                                            '" . e($promoted_keywords) . "',
                                            '" . $page['id'] . "',
                                            '$calendar_event_view_folder_id',
                                            '" . $timestamp . "')");
                                }

                                // Remember that we have added this URL.
                                $calendar_event_view_urls[] = $url;

                                
                                echo
                                    '<li class="list-group-item px-3 py-3">
                                        <div class="d-flex align-items-start gap-3">
                                            <small class="fg-secondary flex-shrink-0 text-end mt-1" style="min-width:1.375rem;font-size:0.625rem">' . $count_pages++ . '</small>
                                            <div class="flex-fill overflow-hidden">
                                                <a href="' . h(URL_SCHEME . HOSTNAME . PATH . $url) . '" target="_blank" class="fw-semibold text-truncate d-block" style="font-size:0.8125rem">' . h($calendar_event['name']) . '</a>
                                                <div class="fg-secondary text-truncate" style="font-size:0.6875rem">' . h($url) . ($calendar_event['short_description'] ? ' &middot; ' . h($calendar_event['short_description']) : '') . '</div>
                                            </div>
                                            <span class="badge badge-subtle theme-secondary border flex-shrink-0" style="font-size:0.5625rem">' . lang('Event') . '</span>
                                        </div>
                                    </li>';

                                if ($search_index_part_end($url)) {
                                    break;
                                }
                            }
                        }
                    }
                }
            }

            break;

        // If this is a form list view them store a search item for every
        // submitted form on a form item view page for this form list view.
        case 'form list view':
            // Get info about custom form and form item view for this page.
            $query =
                "SELECT
                    form_list_view_pages.custom_form_page_id,
                    form_list_view_pages.viewer_filter,
                    form_item_view_page.page_id AS form_item_view_page_id,
                    form_item_view_page.page_folder AS form_item_view_folder_id,
                    form_item_view_page.page_name AS form_item_view_page_name,
                    form_item_view_page.page_search AS form_item_view_search,
                    form_item_view_page.page_title AS form_item_view_title,
                    form_item_view_page.page_meta_description AS form_item_view_meta_description,
                    form_item_view_page.page_search_keywords AS form_item_view_search_keywords,
                    form_item_view_folder.folder_archived AS form_item_view_archived,
                    form_item_view_page_properties.submitter_security AS form_item_view_submitter_security
                FROM form_list_view_pages
                LEFT JOIN page AS form_item_view_page ON form_list_view_pages.form_item_view_page_id = form_item_view_page.page_id
                LEFT JOIN form_item_view_pages AS form_item_view_page_properties ON
                    (form_item_view_page.page_id = form_item_view_page_properties.page_id)
                    AND (form_item_view_page_properties.collection = 'a')
                LEFT JOIN folder AS form_item_view_folder ON form_item_view_page.page_folder = form_item_view_folder.folder_id
                WHERE
                    (form_list_view_pages.page_id = ?)
                    AND (form_list_view_pages.collection = 'a')";
            $result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            
            $custom_form_page_id = $row['custom_form_page_id'];
            $viewer_filter = $row['viewer_filter'];
            $form_item_view_page_id = $row['form_item_view_page_id'];
            $form_item_view_folder_id = $row['form_item_view_folder_id'];
            $form_item_view_page_name = $row['form_item_view_page_name'];
            $form_item_view_search = $row['form_item_view_search'];
            $form_item_view_title = $row['form_item_view_title'];
            $form_item_view_meta_description = $row['form_item_view_meta_description'];
            $form_item_view_search_keywords = $row['form_item_view_search_keywords'];
            $form_item_view_archived = $row['form_item_view_archived'];
            $form_item_view_submitter_security = $row['form_item_view_submitter_security'];

            // If viewer filter is disabled for form list view, and the form item view,
            // that this form list view links to, exists, and is included in search,
            // and is not archived, and where submitter security is disabled
            // then continue to get search items for it.
            if (
                ($viewer_filter == 0)
                && ($form_item_view_page_id != '')
                && ($form_item_view_search == 1)
                && ($form_item_view_archived == 0)
                && ($form_item_view_submitter_security == 0)
            ) {
                $standard_fields = get_standard_fields_for_view();

                $custom_fields = db_items(
                    "SELECT
                        id,
                        name,
                        type,
                        multiple,
                        wysiwyg,
                        size,
                        maxlength,
                        rss_field,
                        office_use_only
                    FROM form_fields
                    WHERE page_id = '$custom_form_page_id'");

                // Prepare to get description for each submitted form.  We only look for one description field,
                // so that is why we prepare sub-query for it, whereas for title, we look for multiple title fields,
                // so for title we hold off until later to get that info.

                $sql_select_description = "";

                // Get info about description field, if one exists, so we know how to select it.
                $description_field = pg_form_list_view_rss_fields($custom_fields, 'description')[0] ?? null;

                // If there is a description field, then select it.
                if (($description_field['id'] ?? '') != '') {
                    $sql_select_description = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $description_field['id'] . "') LIMIT 1) AS description,";
                }

                // Assume that we don't need to join various tables until we find out otherwise.
                $submitter_join_required = FALSE;
                $last_modifier_join_required = FALSE;
                $submitted_form_info_join_required = FALSE;
                $newest_comment_join_required = FALSE;

                $sql_where = "";

                // We order by form_field_id ASC in order to get filters for standard
                // fields first, in order to improve performance.
                $filters = db_items(
                    "SELECT
                        form_field_id,
                        standard_field,
                        operator,
                        value,
                        dynamic_value,
                        dynamic_value_attribute
                    FROM form_list_view_filters
                    WHERE page_id = '" . $page['id'] . "'
                    ORDER BY form_field_id ASC");

                // A filter that cannot be applied closes the list, so the index
                // holds none of its records.
                $filters_closed = pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields);

                if ($filters_closed) {
                    $sql_where = " AND (0 = 1)";
                }

                // Loop through all filters in order to prepare SQL.
                foreach ($filters_closed ? array() : $filters as $filter) {
                    // get operand 1
                    $operand_1 = '';
                    
                    // if a standard field was selected for filter
                    if ($filter['standard_field'] != '') {
                        // determine if a join is required based on the field
                        switch ($filter['standard_field']) {
                            case 'submitter':
                                $submitter_join_required = TRUE;
                                break;

                            case 'last_modifier':
                                $last_modifier_join_required = TRUE;
                                break;

                            case 'number_of_views':
                            case 'number_of_comments':
                            case 'comment_attachments':
                                $submitted_form_info_join_required = TRUE;
                                break;

                            case 'newest_comment_name':
                            case 'newest_comment':
                            case 'newest_comment_date_and_time':
                            case 'newest_comment_id':
                            case 'newest_activity_date_and_time':
                                $submitted_form_info_join_required = TRUE;
                                $newest_comment_join_required = TRUE;
                                break;
                        }

                        // get operand 1 which is sql name by looping through standard fields
                        foreach ($standard_fields as $standard_field) {
                            // if this is the standard field that was selected for this filter, then set operand 1 and break out of loop
                            if ($standard_field['value'] == $filter['standard_field']) {
                                $operand_1 = $standard_field['sql_name'];
                                break;
                            }
                        }
                        
                    // else a custom field was selected for the filter
                    } else {
                        // Assume that the custom field for this filter is not valid, until we find out otherwise.
                        // A custom field for a filter is valid if the custom field exists on the custom form for this form list view.
                        $custom_field_is_valid = FALSE;
                        
                        // get field type and determine if field is valid by looping through custom fields
                        foreach ($custom_fields as $custom_field) {
                            // if this is the custom field that was selected for this filter,
                            // then we know the custom field is valid, so break out of loop
                            if ($custom_field['id'] == $filter['form_field_id']) {
                                $field_type = $custom_field['type'];
                                $field_multiple = $custom_field['multiple'];
                                $custom_field_is_valid = TRUE;
                                break;
                            }
                        }
                        
                        // If the custom field for this filter is not valid, then do not prepare SQL filter and skip to the next filter.
                        // We have to do this in order to prevent a database error.
                        if ($custom_field_is_valid == FALSE) {
                            continue;
                        }

                        // If this custom field is a pick list and allow multiple selection is enabled,
                        // or if this custom field is a check box, then prepare operand in a certain way,
                        // because there might be multiple values.
                        if (
                            (
                                ($field_type == 'pick list')
                                && ($field_multiple == 1)
                            )
                            || ($field_type == 'check box')
                        ) {
                            // If the operator is "is equal to" or "is not equal to" then prepare special filter in a way
                            // so that it looks at individual values instead of a string of grouped values.
                            if (
                                ($filter['operator'] == 'is equal to')
                                || ($filter['operator'] == 'is not equal to')
                            ) {
                                $operand_1 = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') AND (form_data.data = '" . escape($filter['value']) . "'))";

                                // If the operator is "is equal to", then change operator to "is greater than",
                                // because of the special comparison we are using.
                                if ($filter['operator'] == 'is equal to') {
                                    $filter['operator'] = 'is greater than';

                                // Otherwise the operator is "is not equal to", so change operator to "is equal to",
                                // because of the special comparison we are using.
                                } else {
                                    $filter['operator'] = 'is equal to';
                                }

                                // Change the filter value to 0 in order for our special comparison to work.
                                $filter['value'] = '0';

                            // Otherwise the operator is a different operator, so prepare operand 1,
                            // so that multiple values are grouped into one concatenated string, separated by commas.
                            } else {
                                $operand_1 = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR ', ') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "'))";
                            }

                        // else if this custom field is a file upload or a signature field, then prepare operand so it contains file name
                        } else if (in_array($field_type, array('file upload', 'signature'), true)) {
                            $operand_1 = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') LIMIT 1)";

                        // else this custom field has any other type, so prepare operand in the default way
                        } else {
                            $operand_1 = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . $filter['form_field_id'] . "') LIMIT 1)";
                        }
                    }
                    
                    // if a basic value was entered, use that value
                    if ($filter['value'] != '') {
                        $operand_2 = $filter['value'];
                        
                    // else a dynamic value was entered, so use dynamic value
                    } else {
                        $operand_2 = get_dynamic_value($filter['dynamic_value'], $filter['dynamic_value_attribute']);
                    }
                    
                    $sql_where .= " AND (" . prepare_sql_operation($filter['operator'], $operand_1, $operand_2) . ")";
                }

                // A list that compares a field with the viewer shows each
                // visitor other records; the index is one for everyone, so it
                // holds none of them.
                if (pg_sitemap_legacy_filters_compare_viewer($filters)) {
                    $sql_where .= " AND (TRUE = FALSE)";
                }

                $sql_join = "";

                // if a submitter join is required, then add join
                if ($submitter_join_required == TRUE) {
                    $sql_join .= "LEFT JOIN user AS submitter ON forms.user_id = submitter.user_id\n";
                }

                // if a last modifier join is required, then add join
                if ($last_modifier_join_required == TRUE) {
                    $sql_join .= "LEFT JOIN user AS last_modifier ON forms.last_modified_user_id = last_modifier.user_id\n";
                }

                // if a submitted form comment info join is required, then add join
                if ($submitted_form_info_join_required == TRUE) {
                    $sql_join .= "LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = '" . $form_item_view_page_id . "'))\n";
                }

                // if a newest comment join is required, then add join
                if ($newest_comment_join_required == TRUE) {
                    $sql_join .= "LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id\n";
                }

                // Get submitted forms.
                $submitted_forms = db_items(
                    "SELECT
                        forms.id,
                        $sql_select_description
                        forms.reference_code,
                        forms.address_name
                    FROM forms
                    $sql_join
                    WHERE
                        (forms.page_id = '$custom_form_page_id')
                        $sql_where
                    ORDER BY forms.id ASC");

                // The folder the records are filed under: the list's own while
                // visitors may not open the list, as for a designed list.
                $record_folder_id = pg_sw_search_index_folder(
                    $page['folder_id'],
                    pg_sw_search_index_folder_open(get_access_control_type($page['folder_id'])),
                    $form_item_view_folder_id,
                    pg_sw_search_index_folder_open(get_access_control_type($form_item_view_folder_id)));

                // If there is at least one submitted form, then prepare search items for them.
                if (count($submitted_forms) > 0) {
                    $pretty_urls = check_if_pretty_urls_are_enabled($custom_form_page_id);

                    // If pretty URLs are enabled, then prepare pretty path.
                    if ($pretty_urls == true) {
                        $pretty_path = encode_url_path($page['name']) . '/';
                    }

                    // We still need to prepare ugly path even if pretty URLs are enabled,
                    // in case a submitted form does not have an address name.

                    $ugly_path = encode_url_path($form_item_view_page_name);
                    
                    // Loop through the submitted forms in order to add search items to the database.
                    foreach ($submitted_forms as $submitted_form) {
                        // If pretty URLs are enabled for the custom form, and this submitted form has
                        // an address name, then prepare pretty URL.
                        if (($pretty_urls == true) && ($submitted_form['address_name'] != '')) {
                            $url = $pretty_path . $submitted_form['address_name'];

                        // Otherwise, prepare ugly URL.
                        } else {
                            $url = $ugly_path . '?r=' . $submitted_form['reference_code'];
                        }

                        // If this URL has not already been added, then add search item.
                        // Multiple form list views can link to the same submitted form on the same form item view,
                        // so that is why this check is necessary.
                        $search_index_part_step = $search_index_part($url, in_array($url, $form_item_view_urls));

                        // An earlier list on a closed page filed the record
                        // under its own folder; one on an open page widens it
                        // to the record page's.
                        if (($search_index_part_step === 'done') && ($record_folder_id === (int) $form_item_view_folder_id)) {
                            db("UPDATE search_items SET folder_id = '" . $record_folder_id . "' WHERE url = '" . e($url) . "'");
                        }

                        if ($search_index_part_step === 'skip') {
                            pg_search_index_keep_item($url, $timestamp);
                            pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($form_item_view_page_name, (string) $submitted_form['reference_code'], lang('A run ended while reading it'), 200, lang('Record')));
                            $form_item_view_urls[] = $url;

                            if ($search_index_part_end($url)) {
                                break;
                            }

                            continue;
                        }

                        if ($search_index_part_step === 'run') {
                            // Get HTML version of page. A record that cannot be
                            // drawn keeps its last indexed text.
                            $search_index_run['item'] = $url;
                            $render = pg_search_index_render($form_item_view_page_id, array('form_id' => $submitted_form['id']));

                            if ($render['content'] === null) {
                                pg_search_index_keep_item($url, $timestamp);
                                pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($form_item_view_page_name, (string) $submitted_form['reference_code'], $render['error'], 200, lang('Record')));
                                $form_item_view_urls[] = $url;

                                if ($search_index_part_end($url)) {
                                    break;
                                }

                                continue;
                            }

                            $content = $render['content'];

                            // Updated linked item names so that later we know which files to include in index.
                            $linked_item_names = update_linked_item_names($content, $linked_item_names);

                            // Start the promoted keywords off with the content that the editor might have
                            // entered into the "Promote on Keyword" page property.
                            $promoted_keywords = $form_item_view_search_keywords;

                            // Check for more keywords that might appear inside HTML tags with
                            // "promote-on-keyword" class.
                            $more_promoted_keywords = get_promoted_keywords($content);

                            // If more keywords were found, then add them to the promoted keywords.
                            if ($more_promoted_keywords != '') {

                                // If there are already keywords from the page property,
                                // then add a comma and space for separation.
                                if ($promoted_keywords != '') {
                                    $promoted_keywords .= ', ';
                                }
                                
                                $promoted_keywords .= $more_promoted_keywords;

                            }

                            // Get plain text version of page.
                            $content = pg_search_index_text($content);

                            // Get title values for this submitted form.  The title field is the one where the RSS title
                            // setting is enabled for the field.  There can be multiple title fields (e.g. first name, last name).
                            $titles = array_column(pg_form_list_view_rss_fields(db_items(
                                "SELECT form_data.data, form_fields.rss_field, form_fields.office_use_only
                                FROM form_data
                                INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
                                WHERE form_data.form_id = '" . $submitted_form['id'] . "'
                                ORDER BY form_fields.sort_order ASC"), 'title'), 'data');

                            $combined_title = '';

                            // Loop through the title values, in order to prepare the combined title.
                            foreach ($titles as $title) {
                                // If the title is not blank, then add it to combined title.
                                if ($title != '') {
                                    // If this is not the first title then add a space for separation.
                                    if ($combined_title != '') {
                                        $combined_title .= ' ';
                                    }

                                    $combined_title .= $title;
                                }
                            }

                            // Prepare the description.  We only use one description field, unlike title.

                            // Not selected at all when the form has no description field.
                            $description = trim($submitted_form['description'] ?? '');

                            // If there is a description, then prepare description for storage.
                            if ($description != '') {
                                // If the description field from the custom form is a rich-text editor field,
                                // then convert description to plain text.
                                if ($description_field['wysiwyg']) {
                                    $description = trim(convert_html_to_text($description));
                                }

                                // If the description is greater than 255 characters then shorten it.
                                if (mb_strlen($description) > 255) {
                                    $description = mb_substr($description, 0, 255) . '...';
                                }
                            }

                            // Add page title, submitted form combined title, meta description,
                            // submitted form description, and the promote on keyword terms to content
                            // so that there is more data included in index to get better results
                            // and so that we can simply search the one content index instead of
                            // searching the title, description, and content indexes.
                            // We include the submitte form combined title and description, because
                            // those do not necessarily already appear in the content.
                            $content = $form_item_view_title . ' ' . $combined_title . ' ' . $form_item_view_meta_description . ' ' . $description . ' ' . $form_item_view_search_keywords . ' ' . $content;

                            // A record without a title is named after its page.
                            if ($combined_title == '') {
                                $combined_title = ((string) $form_item_view_title !== '') ? (string) $form_item_view_title : (string) $form_item_view_page_name;
                            }

                            // Check if a search item already exists for this URL.
                            $number_of_items = db_value("SELECT COUNT(*) FROM search_items WHERE url = '" . escape($url) . "'");

                            // If a search item already exists, then update it.
                            if ($number_of_items == 1) {
                                db(
                                    "UPDATE search_items
                                    SET
                                        url = '" . escape($url) . "',
                                        content = '" . escape($content) . "',
                                        title = '" . escape($combined_title) . "',
                                        description = '" . escape($description) . "',
                                        keywords = '" . e($promoted_keywords) . "',
                                        page_id = '" . $page['id'] . "',
                                        folder_id = '$record_folder_id',
                                        timestamp = '" . $timestamp . "'
                                    WHERE url = '" . escape($url) . "'");

                            // Otherwise a search item does not already exist, so insert it.
                            } else {
                                db(
                                    "INSERT INTO search_items (
                                        url,
                                        content,
                                        title,
                                        description,
                                        keywords,
                                        page_id,
                                        folder_id,
                                        timestamp)
                                    VALUES (
                                        '" . escape($url) . "',
                                        '" . escape($content) . "',
                                        '" . escape($combined_title) . "',
                                        '" . escape($description) . "',
                                        '" . e($promoted_keywords) . "',
                                        '" . $page['id'] . "',
                                        '$record_folder_id',
                                        '" . $timestamp . "')");
                            }

                            // Remember that we have added this URL.
                            $form_item_view_urls[] = $url;

                            echo
                                '<li class="list-group-item px-3 py-3">
                                    <div class="d-flex align-items-start gap-3">
                                        <small class="fg-secondary flex-shrink-0 text-end mt-1" style="min-width:1.375rem;font-size:0.625rem">' . $count_pages++ . '</small>
                                        <div class="flex-fill overflow-hidden">
                                            <a href="' . h(URL_SCHEME . HOSTNAME . PATH . $url) . '" target="_blank" class="fw-semibold text-truncate d-block" style="font-size:0.8125rem">' . ($combined_title ? h($combined_title) : h($url)) . '</a>
                                            <div class="fg-secondary text-truncate" style="font-size:0.6875rem">' . h($url) . ($description ? ' &middot; ' . h($description) : '') . '</div>
                                        </div>
                                        <span class="badge badge-subtle theme-secondary border flex-shrink-0" style="font-size:0.5625rem">' . lang('Form') . '</span>
                                    </div>
                                </li>';

                            if ($search_index_part_end($url)) {
                                break;
                            }
                        }
                    }
                }
            }

            break;
    }

    // Out of time inside the item: it is paused at its last finished part.
    if ($search_index_stopped) {
        break;
    }
}

// The records of the lists on pages built in the visual editor, one item per
// record at its address on the list's detail page, as the sitemap lists
// them (get_sitemap_info.php): the list's filters and the record view's
// (which fail closed), complete records only, both widgets public and
// neither filtering by the viewer; then the records only a tree list leads
// to (pg_sw_tree_reach()). The detail page must be a standard page
// in site search itself. Each record is drawn with ?r= for its widget and
// form_id for its head; one that fails to draw, or that the page would not
// show, is left out (and its old item goes with the sweep below) instead of
// ending the run. Records come before files so the files they link are
// indexed.
if ($search_index_state['stage'] === 'pages') {
    // After the lists, the records only a list inside a record leads to (a
    // sub-category in its category's row): kept with the hosts, so a pass
    // that goes on in a later run reads the same ones.
    if (!$search_index_stopped && ($search_index_delta === null)) {
        $search_index_run['item'] = '';
        $designer_hosts = array_merge($designer_hosts, $search_index_tree_hosts());
    }

    $search_index_stage_end();
}

$search_index_run['stage'] = 'records';
$recycle_bin_folder_ids = pg_recycle_bin_folder_ids();

// A delta run reaches a changed record through every page that lists it, not
// only through the pages it re-indexed: the lists are collected from all the
// visual editor's pages in site search, without drawing them.
if (($search_index_delta !== null) && $search_index_delta['records']) {
    $designer_hosts = array();

    foreach (db_items(
        "SELECT
            page.page_id AS id,
            page.page_name AS name,
            page.page_folder AS folder_id,
            page.page_title AS title,
            page.page_meta_description AS meta_description,
            page.page_search_keywords AS search_keywords,
            page.page_type AS type
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE
            (page.page_search = '1')
            AND (folder.folder_archived = '0')
            AND (page.page_type = 'standard')
        ORDER BY page.page_id ASC") as $page) {
        $designer_lists = array();

        foreach (pg_sw_page_widgets($page['id']) as $widget) {
            if (in_array(isset($widget['cfg']['regionType']) ? (string) $widget['cfg']['regionType'] : '', pg_sw_form_list_types(), true)) {
                $designer_lists[] = $widget['cfg'];
            }
        }

        if ($designer_lists) {
            $designer_hosts[] = array('page' => $page, 'lists' => $designer_lists);
        }
    }

    $designer_hosts = array_merge($designer_hosts, $search_index_tree_hosts());
} elseif ($search_index_delta !== null) {
    $designer_hosts = array();
}

foreach ((($search_index_state['stage'] === 'designer') && !$search_index_stopped) ? $designer_hosts : array() as $designer_host_index => $designer_host) {
    // The hosts in the order the page loop found them, by position.
    if (($search_index_state['after'] !== '') && ($designer_host_index <= (int) $search_index_state['after'])) {
        continue;
    }

    $search_index_step = $search_index_item($designer_host_index);

    if ($search_index_step === 'stop') {
        break;
    }

    if ($search_index_step === 'skip') {
        // Its records carry their lists' detail pages: kept, as the tick
        // ended outside any of them (in a list's queries).
        $search_index_keep = pg_search_index_keep_pages_sql(pg_search_index_host_pages($designer_host), $timestamp);
        if ($search_index_keep !== '') {
            db($search_index_keep);
        }
        pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note((string) ($designer_host['page']['name'] ?? ''), '', lang('A run ended while reading it'), 200, lang('Page')));
        continue;
    }

    $host_page = $designer_host['page'];

    foreach ($designer_host['lists'] as $list_cfg) {
        // Out of time after the last record of the list before.
        if ($search_index_stopped) {
            break;
        }

        $form_page_id = pg_sw_form_widget_form_page_id($list_cfg);
        $detail_page_id = isset($list_cfg['detail_page_id']) ? (int) $list_cfg['detail_page_id'] : 0;

        if (($form_page_id <= 0) || ($detail_page_id <= 0)) {
            continue;
        }

        if (!array_key_exists($detail_page_id, $designer_detail_pages)) {
            $detail_page = db_item(
                "SELECT
                    page.page_name,
                    page.page_title,
                    page.page_folder,
                    page.page_search_keywords
                FROM page
                INNER JOIN folder ON page.page_folder = folder.folder_id
                WHERE
                    (page.page_id = '" . $detail_page_id . "')
                    AND (page.page_type = 'standard')
                    AND (page.page_search = '1')
                    AND (folder.folder_archived = '0')");

            if (!is_array($detail_page) || in_array((int) $detail_page['page_folder'], $recycle_bin_folder_ids)) {
                $detail_page = null;
            }

            $designer_detail_pages[$detail_page_id] = $detail_page;
        }

        $detail_page = $designer_detail_pages[$detail_page_id];

        if ($detail_page === null) {
            continue;
        }

        // The record view on the detail page that shows the list's form.
        $record_view = null;

        foreach (pg_sw_page_widgets($detail_page_id) as $widget) {
            if (
                isset($widget['cfg']['regionType'])
                && ($widget['cfg']['regionType'] === 'form_item_view')
                && (pg_sw_form_widget_form_page_id($widget['cfg']) === $form_page_id)
            ) {
                $record_view = $widget;
                break;
            }
        }

        if (!$record_view || !pg_sw_search_index_eligible($list_cfg, $record_view['cfg'])) {
            continue;
        }

        $folder_id = pg_sw_search_index_folder(
            $host_page['folder_id'],
            pg_sw_search_index_folder_open(get_access_control_type($host_page['folder_id'])),
            $detail_page['page_folder'],
            pg_sw_search_index_folder_open(get_access_control_type($detail_page['page_folder'])));

        $saved_error_throws = pg_error_throws();
        pg_error_throws(true);

        try {
            $filter_sql = pg_sw_list_record_filter_clause($form_page_id, $list_cfg, $record_view['cfg'], $detail_page_id);

            $records = db_items(
                "SELECT forms.id, forms.reference_code, forms.address_name
                FROM forms
                " . $filter_sql['join'] . "
                WHERE
                    (forms.page_id = '" . (int) $form_page_id . "')
                    AND (forms.complete = 1)
                    AND (forms.reference_code != '')
                    " . $filter_sql['where'] . (isset($list_cfg['record_ids']) ? pg_search_record_ids_sql($list_cfg['record_ids']) : '') . "
                ORDER BY forms.id ASC");
        } catch (Throwable $throwable) {
            $records = array();
            pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($host_page['page_name'], '', $throwable->getMessage(), 200, lang('Record list')));
        } finally {
            pg_error_throws($saved_error_throws);
        }

        $pretty = pg_sw_record_named_on_page($detail_page_id, $form_page_id);

        foreach ((array) $records as $record) {
            // Out of time after the record before: the host is paused there.
            if ($search_index_stopped) {
                break;
            }

            // A delta run draws only the records changed since their row.
            if (($search_index_delta !== null) && !isset($search_index_delta['records'][(string) $record['reference_code']])) {
                continue;
            }

            $url = pg_sw_search_index_record_url($detail_page['page_name'], $record['reference_code'], $record['address_name'], $pretty);

            if ($url === '') {
                continue;
            }

            $search_index_part_step = $search_index_part($url, array_key_exists($url, $designer_record_urls));

            if ($search_index_part_step === 'skip') {
                pg_search_index_keep_item($url, $timestamp);
                pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($detail_page['page_name'], $record['reference_code'], lang('A run ended while reading it'), 200, lang('Record')));
                $designer_record_urls[$url] = null;
                $search_index_part_end($url);
                continue;
            }

            // Several lists can reach the same record. It is drawn once; a
            // list on an open page (or on a page in the record page's own
            // folder) widens the folder an earlier list on a closed page
            // filed it under to the record page's.
            if ($search_index_part_step === 'done') {
                if (
                    ($designer_record_urls[$url] !== null)
                    && ($designer_record_urls[$url] !== $folder_id)
                    && ($folder_id === (int) $detail_page['page_folder'])
                ) {
                    db("UPDATE search_items SET folder_id = '" . $folder_id . "' WHERE url = '" . e($url) . "'");
                    $designer_record_urls[$url] = $folder_id;
                }

                continue;
            }

            $designer_record_urls[$url] = null;
            $search_index_run['item'] = $url;

            $had_reference_code = array_key_exists('r', $_GET);
            $saved_reference_code = $had_reference_code ? $_GET['r'] : null;
            $saved_error_throws = pg_error_throws();
            $saved_ob_level = ob_get_level();

            $_GET['r'] = (string) $record['reference_code'];
            pg_error_throws(true);

            try {
                // The record page would not show it (gone since the query,
                // or held back by the page's own record view).
                $record_context = pg_sw_record_comment_context($detail_page_id, (int) $record['id']);

                if (!is_array($record_context) || empty($record_context['visible'])) {
                    continue;
                }

                $content = get_page_content($detail_page_id, '', '', 'preview', false, array('form_id' => (int) $record['id']));

                if (((string) $content === '') || pg_sw_item_missing()) {
                    continue;
                }

                $record_rows = db_items(
                    "SELECT form_fields.name, form_fields.rss_field, form_fields.office_use_only, form_data.data, form_data.type
                    FROM form_data
                    LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                    WHERE form_data.form_id = '" . (int) $record['id'] . "'
                    ORDER BY form_fields.sort_order ASC, form_data.id ASC");

                $record_texts = pg_sw_search_index_record_texts($record_view['cfg'], $record_rows, $record['reference_code']);

                $title = $record_texts['title'];

                if ($title === '') {
                    $title = ((string) $detail_page['page_title'] !== '') ? (string) $detail_page['page_title'] : (string) $detail_page['page_name'];
                }

                $linked_item_names = update_linked_item_names($content, $linked_item_names);

                $promoted_keywords = (string) $detail_page['page_search_keywords'];
                $more_promoted_keywords = get_promoted_keywords($content);

                if ($more_promoted_keywords != '') {
                    if ($promoted_keywords != '') {
                        $promoted_keywords .= ', ';
                    }

                    $promoted_keywords .= $more_promoted_keywords;
                }

                // The record's own title and description, which the drawn
                // page need not print, then its text. The detail page's
                // title and meta description are left out: every record of
                // the page would match their words.
                $content = $title . ' ' . $record_texts['description'] . ' ' . $detail_page['page_search_keywords'] . ' ' . pg_search_index_text($content);

                pg_sw_search_index_save_item(array(
                    'url' => $url,
                    'content' => $content,
                    'title' => $title,
                    'description' => $record_texts['description'],
                    'keywords' => $promoted_keywords,
                    'page_id' => $detail_page_id,
                    'folder_id' => $folder_id
                ), $timestamp);

                $designer_record_urls[$url] = $folder_id;
            } catch (Throwable $throwable) {
                // Its last indexed text stays until a run reads it again,
                // as for a page, an event or a classic record.
                pg_search_index_keep_item($url, $timestamp);
                pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($detail_page['page_name'], $record['reference_code'], $throwable->getMessage(), 200, lang('Record')));

                continue;
            } finally {
                // A render that throws skips the ob_get_clean() of a PHP
                // region or dynamic region it was evaluating; its buffer
                // would swallow the rest of the run's output.
                while (ob_get_level() > $saved_ob_level) {
                    ob_end_clean();
                }

                pg_error_throws($saved_error_throws);

                if ($had_reference_code) {
                    $_GET['r'] = $saved_reference_code;
                } else {
                    unset($_GET['r']);
                }

                // Every way out of the record ends its part; out of time,
                // the next record stops the loop.
                $search_index_part_end($url);
            }

            echo
                '<li class="list-group-item px-3 py-3">
                    <div class="d-flex align-items-start gap-3">
                        <small class="fg-secondary flex-shrink-0 text-end mt-1" style="min-width:1.375rem;font-size:0.625rem">' . $count_pages++ . '</small>
                        <div class="flex-fill overflow-hidden">
                            <a href="' . h(URL_SCHEME . HOSTNAME . PATH . $url) . '" target="_blank" class="fw-semibold text-truncate d-block" style="font-size:0.8125rem">' . h($title) . '</a>
                            <div class="fg-secondary text-truncate" style="font-size:0.6875rem">' . h($url) . ($record_texts['description'] !== '' ? ' &middot; ' . h($record_texts['description']) : '') . '</div>
                        </div>
                        <span class="badge badge-subtle theme-secondary border flex-shrink-0" style="font-size:0.5625rem">' . lang('Form') . '</span>
                    </div>
                </li>';
        }
    }

    // Out of time inside the host: it is paused at its last finished record.
    if ($search_index_stopped) {
        break;
    }
}

if (($search_index_state['stage'] === 'designer') && !$search_index_stopped) {
    $search_index_stage_end();
}

$search_index_run['stage'] = 'files';

// Get files that should be included in search index.
$files = (($search_index_state['stage'] !== 'files') || $search_index_stopped || ($search_index_delta !== null)) ? array() : db_items(
    "SELECT
        files.id,
        files.name,
        files.folder AS folder_id,
        files.attachment,
        files.description,
        files.type,
        files.size
    FROM files
    LEFT JOIN folder ON files.folder = folder.folder_id
    WHERE
        (files.design = '0')
        AND (files.attachment = '0')
        AND (folder.folder_archived = '0')
        AND (files.id > '" . (int) $search_index_state['after'] . "')
    ORDER BY files.id ASC");

// The files the folder view pages list, whoever may open them.
$listed_file_names = array();

if ($files) {
    pg_widget_load('folder_view');
    $listed_file_names = pg_fv_listed_file_names();
}

// A delta run reads the documents moved or changed since their row; each has
// a row, so its links are not asked again.
if (($search_index_delta !== null) && !$search_index_stopped) {
    $files = db_items(pg_search_index_changed_files_sql());
}

$files = is_array($files) ? $files : array();
$beyond_folder = pg_files_beyond_folder($files);

// Loop through files in order to store content in database for searching.
foreach ($files as $file) {
    // A conversation's or a note's file, an ERP document: its folder does not
    // say who may open it, so it is not in the index.
    if (isset($beyond_folder[(int) $file['id']])) {
        continue;
    }

    $search_index_step = $search_index_item($file['id']);

    if ($search_index_step === 'stop') {
        break;
    }

    if ($search_index_step === 'skip') {
        pg_search_index_keep_file(encode_url_path($file['name']), $file['folder_id'], $timestamp);
        pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($file['name'], '', lang('A run ended while reading it'), 200, lang('File')));
        continue;
    }

    // If this file was linked in a page or is listed by one, then continue to
    // include it in the index. Pages are drawn as for a visitor who is not
    // signed in, so a folder view's links to files of a private or member
    // folder are never among the linked ones; the item is filed under the
    // file's folder, which decides who finds it.
    if (($search_index_delta !== null) || isset($listed_file_names[mb_strtolower($file['name'])]) || in_array(mb_strtolower($file['name']), $linked_item_names)) {
        $url = encode_url_path($file['name']);

        $content = '';
        $search_index_run['item'] = $file['name'];
        $saved_error_throws = pg_error_throws();
        $saved_ob_level = ob_get_level();
        pg_error_throws(true);

        // A file the converter cannot read keeps its last indexed text.
        try {
            // The bytes of a file in the object store are read from its
            // cached copy; one that cannot be had keeps its last text.
            $file_path = FILE_DIRECTORY_PATH . '/' . $file['name'];
            $file_type = mb_strtolower($file['type']);

            // The size is asked before the file is: of the file itself, or of
            // its row where it is kept in object storage. A file too large to
            // read is found by its name and description.
            if (!pg_document_readable_size(is_file($file_path) ? filesize($file_path) : $file['size'])) {
                $file_type = '';
            }

            if (in_array($file_type, array('doc', 'docx', 'pdf', 'ppt', 'pptx', 'txt', 'xls', 'xlsx'), true)) {
                $file_path = pg_file_reader_path($file['name']);

                if ($file_path === '') {
                    throw new RuntimeException(lang('The file could not be read.'));
                }
            }

            // Get the content in different ways depending on the type of file.
            // We only get content for certain file types.
            switch ($file_type) {
                case 'doc':
                    $content = convert_doc_to_text($file_path);
                    break;

                case 'docx':
                    $content = convert_docx_to_text($file_path);
                    break;

                case 'pdf':
                    // If the path to pdftotext has not been determined yet, then try to find it.
                    if (isset($pdftotext_path) == false)  {
                        $pdftotext_path = '';

                        // If the server is running Windows, then try to find pdftotext in a certain way.
                        if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {
                            // If the path constant is defined then use that (but add quotes around path,
                            // because path might contain spaces and Windows requires that).
                            if ((defined('PDFTOTEXT_PATH') == true) && (PDFTOTEXT_PATH != '')) {
                                $pdftotext_path = '"' . PDFTOTEXT_PATH . '"';
                            }
                        
                        // Otherwise the server is running Unix, so try to find pdftotext in a different way.
                        } else {
                            // If the path constant is defined, then use that.
                            if ((defined('PDFTOTEXT_PATH') == true) && (PDFTOTEXT_PATH != '')) {
                                $pdftotext_path = PDFTOTEXT_PATH;

                            // Otherwise, try to figure out the path.
                            // For this area, we first tried using code similar to what we do for wkhtmltopdf,
                            // however pdftotext would not return anything when testing the location,
                            // so we had to use this "which" solution instead.
                            } else {
                                // A shell_exec named in disable_functions is
                                // "Call to undefined function" on PHP 8.
                                $pdftotext_path = function_exists('shell_exec') ? trim((string) shell_exec('which pdftotext')) : '';
                            }
                        }
                    }

                    // If a pdftotext path has been found, then convert PDF to text.
                    if (($pdftotext_path != '') && function_exists('shell_exec')) {
                        $content = (string) shell_exec($pdftotext_path . ' ' . escapeshellarg($file_path) . ' -');
                    }
                    break;

                case 'ppt':
                    $content = convert_ppt_to_text($file_path);
                    break;

                case 'pptx':
                    $content = convert_pptx_to_text($file_path);
                    break;

                case 'txt':
                    $content = @file_get_contents($file_path, false, null, 0, PG_DOCUMENT_TEXT_MAX);
                    break;

                case 'xls':
                    $content = convert_xls_to_text($file_path);
                    break;

                case 'xlsx':
                    $content = convert_xlsx_to_text($file_path);
                    break;
            }
        } catch (Throwable $throwable) {
            pg_search_index_keep_file($url, $file['folder_id'], $timestamp);
            pg_search_index_failed($index_failures, $index_failure_notes, pg_search_index_failure_note($file['name'], '', $throwable->getMessage(), 200, lang('File')));
            continue;
        } finally {
            while (ob_get_level() > $saved_ob_level) {
                ob_end_clean();
            }

            pg_error_throws($saved_error_throws);
        }

        $content = pg_document_text_cut($content);

        $description = trim($file['description']);

        // If the file description in the database is blank, then add the content from the searched file.
        if ($description == '') {
            $description = trim($content);
        }

        // If the description is greater than 255 characters then shorten it.
        if (mb_strlen($description) > 255) {
            $description = mb_substr($description, 0, 255) . '...';
        }

        // Add file name and description to content
        // so that there is more data included in index to get better results
        // and so that we can simply search the one content index instead of
        // searching the title, description, and content indexes.
        $content = $file['name'] . ' ' . $file['description'] . ' ' . $content;

        // Check if a search item already exists for this URL.
        $number_of_items = db_value("SELECT COUNT(*) FROM search_items WHERE url = '" . escape($url) . "'");

        // If a search item already exists, then update it.
        if ($number_of_items == 1) {
            db(
                "UPDATE search_items
                SET
                    url = '" . escape($url) . "',
                    content = '" . escape($content) . "',
                    title = '" . escape($file['name']) . "',
                    description = '" . escape($description) . "',
                    folder_id = '" . $file['folder_id'] . "',
                    page_id = '0',
                    timestamp = '" . $timestamp . "'
                WHERE url = '" . escape($url) . "'");

        // Otherwise a search item does not already exist, so insert it.
        } else {
            db(
                "INSERT INTO search_items (
                    url,
                    content,
                    title,
                    description,
                    folder_id,
                    timestamp)
                VALUES (
                    '" . escape($url) . "',
                    '" . escape($content) . "',
                    '" . escape($file['name']) . "',
                    '" . escape($description) . "',
                    '" . $file['folder_id'] . "',
                    '" . $timestamp . "')");
        }

        echo
            '<li class="list-group-item px-3 py-3">
                <div class="d-flex align-items-start gap-3">
                    <small class="fg-secondary flex-shrink-0 text-end mt-1" style="min-width:1.375rem;font-size:0.625rem">' . $count_pages++ . '</small>
                    <div class="flex-fill overflow-hidden">
                        <a href="' . h(URL_SCHEME . HOSTNAME . PATH . $url) . '" target="_blank" class="fw-semibold text-truncate d-block" style="font-size:0.8125rem">' . h($file['name']) . '</a>
                        <div class="fg-secondary text-truncate" style="font-size:0.6875rem">' . h($url) . ($description ? ' &middot; ' . h($description) : '') . '</div>
                    </div>
                    <span class="badge badge-subtle theme-secondary border flex-shrink-0" style="font-size:0.5625rem">' . lang('File') . '</span>
                </div>
            </li>';
    }
}

if (($search_index_state['stage'] === 'files') && !$search_index_stopped) {
    $search_index_stage_end();
}

// The pass is done when its last stage is reached in this run.
$search_index_done = (($search_index_state['stage'] === 'sweep') && !$search_index_stopped);

if ($search_index_delta !== null) {
    // A delta run ends here: no sweep, no completion marker, no cursor; what
    // its time did not reach waits for the next hour or the full pass.
    // New pages it did not come to are noted again and the job is due soon.
    $search_index_done = true;

    if ($search_index_stopped) {
        pg_search_new_pages_leave($search_index_new_ids);
    }

    if ($index_failures > 0) {
        log_activity(lang(array(
            'string' => 'The search index could not read {var:1} item(s): {var:2}',
            'vars' => array($index_failures, implode('; ', $index_failure_notes) . (($index_failures > count($index_failure_notes)) ? '; ...' : '')))),
            '');
    }
} elseif ($search_index_done) {
    // Delete old items that no longer exist.
    $search_index_run['stage'] = 'sweep';
    $search_index_run['item'] = '';
    db(pg_search_index_sweep_sql($timestamp));

    // One Site Log line per pass names what could not be read, so a site
    // owner sees it without reading the PHP error log.
    if ($index_failures > 0) {
        log_activity(lang(array(
            'string' => 'The search index could not read {var:1} item(s): {var:2}',
            'vars' => array($index_failures, implode('; ', $index_failure_notes) . (($index_failures > count($index_failure_notes)) ? '; ...' : '')))),
            isset($username) ? $username : '');
    }

    // Ping IndexNow if the sitemap has changed and at least 12 hours have passed since the last ping.
    // This runs here so the CURL call stays off the interactive page load path.
    if ($timestamp >= (LAST_SITEMAP_CHECK_TIMESTAMP + 43200)) {
        update_sitemap_and_ping();
    }

    $search_index_state = pg_search_index_advance($search_index_state);
    pg_search_index_state_write($search_index_state);

    // Scheduled-task health: record that this job finished. See pg_cron_ran().
    pg_cron_ran('update_search_index');
} elseif (defined('PG_CRON_DISPATCH')) {
    // An unfinished pass is due again in a minute instead of tomorrow.
    pg_cron_due_again('update_search_index', 60);
}

$search_index_run['done'] = true;

// The panel window drives an unfinished pass with short requests: this one
// says how far the pass is and asks for the next.
$finish_continue = '';

if (!$search_index_done) {
    $finish_icon = 'bi-arrow-repeat fg-secondary';
    $finish_message = lang(array(
        'string' => 'The Search Index is being updated ({var:1}). This window continues by itself; please leave it open.',
        'vars' => array(pg_search_index_stage_label($search_index_state['stage']))));

    if ($search_index_web) {
        // A POST with the form token, as the request that started it.
        $finish_continue = '<form id="search_index_continue" method="post" action="' . h(PATH . SOFTWARE_DIRECTORY . '/update_search_index.php') . '">'
            . '<input type="hidden" name="token" value="' . h($search_index_token) . '">'
            . '<input type="hidden" name="continue" value="1">'
            . '</form>'
            . '<script>setTimeout(function () { document.getElementById("search_index_continue").submit(); }, 300);</script>';
    }
} elseif ($index_failures > 0) {
    $finish_icon = 'bi-exclamation-triangle-fill fg-warning';
    $finish_message = lang(array(
        'string' => 'The Search Index has been updated, but {var:1} item(s) could not be read. The Site Log names them.',
        'vars' => array($index_failures)));
} else {
    $finish_icon = 'bi-check-circle-fill fg-success';
    $finish_message = lang('The Search Index has been updated successfully!');
}

echo '
    </ul>

    <div id="finish" class="text-center py-7" style="display:none">
        <i class="bi ' . $finish_icon . ' d-block mb-3" style="font-size:2.5rem" aria-hidden="true"></i>

        <div id="finish_message" class="fw-semibold mb-5">' . h($finish_message) . '</div>
        <button type="button" class="btn btn-sm btn-outline theme-secondary" onclick="window.close()">
            <i class="bi bi-x-lg me-1"></i>' . lang('Close') . '
        </button>
    </div>
</main>' . $finish_continue . output_footer_secure();

if (defined('PG_CRON_DISPATCH') || $search_index_new) {
    ob_end_clean();
}

if ($search_index_new) {
    header('Content-Type: application/json; charset=utf-8');
    echo encode_json(array('status' => 'success', 'complete' => !$search_index_stopped));
}

// Create a function that will check content for linked item names,
// so we can determine if files should be included in search results.
// Ideally, we would like this function to just store file names,
// however we don't have a way of determining that from the href,
// so this will store all linked items (e.g. pages, other websites, and etc.)
// but that should not cause any problems.
function update_linked_item_names($content, $linked_item_names)
{
    // Get all linked item names.
    preg_match_all('/<\s*a\s+[^>]*href\s*=\s*["\'](.*?)["\']/is', $content, $matches);

    // Loop through the matches in order to determine if match should be added to array.
    foreach ($matches[1] as $match) {
        $item_name = pg_search_linked_item_name($match);

        // If this item name has not already been added to the array, then add it.
        if (in_array($item_name, $linked_item_names) == false) {
            $linked_item_names[] = $item_name;
        }
    }

    return $linked_item_names;
}

/*****************************************************************
A .doc is read by its own table of pieces (pg_document_doc_text()).
For a file that has none (an older Word's, another format under the
name) the text is guessed at.
This approach uses detection of NUL (chr(00)) and end line (chr(13))
to decide where the text is:
- divide the file contents up by chr(13)
- reject any slices containing a NUL
- stitch the rest together again
- clean up with a regular expression
*****************************************************************/

function convert_doc_to_text($file_path) 
{
    $text = pg_document_older_text($file_path, 'doc');

    if ($text !== null) {
        return $text;
    }

    // The guess takes the whole file, so a large one is passed over.
    if (!pg_document_readable_size(@filesize($file_path), PG_DOCUMENT_GUESS_MAX)) {
        return '';
    }

    $line = pg_search_index_file_bytes($file_path);
    $lines = explode(chr(0x0D),$line);
    $outtext = "";
    foreach($lines as $thisline)
      {
        $pos = strpos($thisline, chr(0x00));
        if (($pos !== FALSE)||(strlen($thisline)==0))
          {
          } else {
            $outtext .= $thisline." ";
          }
      }
     $outtext = preg_replace("/[^a-zA-Z0-9\s\,\.\-\n\r\t@\/\_\(\)]/","",$outtext);
    return $outtext;
}

function convert_docx_to_text($file_path)
{
    // Only the part with the text is read; the rest of the package (a video,
    // say) is not looked at.
    return pg_document_package_text($file_path, array('~^word/document\d*\.xml$~'));
}

function convert_ppt_to_text($file_path)
{
    $text = pg_document_older_text($file_path, 'ppt');

    if ($text !== null) {
        return $text;
    }

    // This approach uses detection of the string "chr(0f).Hex_value.chr(0x00).chr(0x00).chr(0x00)" to find text strings, which are then terminated by another NUL chr(0x00). [1] Get text between delimiters [2] 
    // The guess takes the whole file, so a large one is passed over.
    if (!pg_document_readable_size(@filesize($file_path), PG_DOCUMENT_GUESS_MAX)) {
        return '';
    }

    $line = pg_search_index_file_bytes($file_path);
    $lines = explode(chr(0x0f),$line);
    $outtext = '';

    foreach($lines as $thisline) {
        if (strpos($thisline, chr(0x00).chr(0x00).chr(0x00)) == 1) {
            $text_line = substr($thisline, 4);
            $end_pos   = strpos($text_line, chr(0x00));
            $text_line = substr($text_line, 0, $end_pos);
            $text_line = preg_replace("/[^a-zA-Z0-9\s\,\.\-\n\r\t@\/\_\(\)]/","",$text_line);
            if (strlen($text_line) > 1) {
                $outtext.= substr($text_line, 0, $end_pos)."\n";
            }
        }
    }

    return $outtext;
}

function convert_pptx_to_text($file_path)
{
    return pg_document_package_text($file_path, array('~^ppt/slides/slide\d+\.xml$~'));
}

function convert_xls_to_text($file_path)
{
    // The older binary format, read by excel_reader2.
    require_once('excel_reader2.php');

    $data = new Spreadsheet_Excel_Reader($file_path);

    // If the file is invalid or there are no sheets, then return empty string.
    if (count($data->sheets) == 0) {
        return '';
    }

    $content = '';

    // Loop through all sheets, in order to get content.
    foreach ($data->sheets as $sheet) {
        // If there is at least one cell, then loop through all rows in order to get content for each cell.
        if (isset($sheet['cells']) == true) {
            foreach ($sheet['cells'] as $row) {
                // Loop through each cell in this row, in order to get content.
                foreach ($row as $cell) {
                    $content .= ' ' . $cell;
                }
            }
        }
    }

    // Remove multiple spaces.
    $content = preg_replace('/ {2,}/', ' ', $content);

    // Remove spaces at the beginning and end.
    $content = trim($content);

    return $content;
}

function convert_xlsx_to_text($file_path)
{
    // The shared strings hold the workbook's text; a program other than Excel
    // may keep it in the sheets instead (inlineStr).
    return pg_document_package_text($file_path, array('~^xl/sharedStrings\.xml$~i', '~^xl/worksheets/[^/]+\.xml$~'));
}

// This function looks for HTML tags with a specific class ("promote-on-keyword"),
// and gets the content/keywords that appear inside the HTML tag.

function get_promoted_keywords($content) {

    // Get all the HTML tags that have a "promoted" class.
    preg_match_all('/class\s*=\s*["\']([^"\']*\s+)*promote-on-keyword(\s+[^"\']*)*["\'].*?>(.*?)<\//is', $content, $matches, PREG_SET_ORDER);

    $promoted_keywords = '';

    foreach ($matches as $match) {

        $keywords = trim($match[3]);

        // If there are no keywords inside this HTML tag, then skip this match,
        // and go to the next one.
        if ($keywords == '') {
            continue;
        }

        $keywords = convert_html_to_text($keywords);

        // If keywords have already been collected from previous matches,
        // then add a comma and space for separation.
        if ($promoted_keywords != '') {
            $promoted_keywords .= ', ';
        }

        $promoted_keywords .= $keywords;

    }

    return $promoted_keywords;

}