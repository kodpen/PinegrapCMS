<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who is told what an assistant's job wrote in its own words (its
 * summary, why it gave up, its reply under the card): the job keeps what it
 * was given to read ("read" in its config), and its words go to whoever may
 * read all of that. Everybody else reads the state, the figures and a
 * sentence of the site's own.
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

/**
 * The right that opens every record read under a permission: a person who
 * holds it may read them all. A permission that is not here (pages and
 * files by their folder, tasks, notes, mail, messages, bookings, figures of
 * visitors) says nothing of a single record. Pure.
 *
 * @return array scope => right of ws_viewer()
 */
function ws_assist_told_rights()
{
    return array('orders:read' => 'ecommerce', 'products:read' => 'ecommerce', 'offers:read' => 'ecommerce', 'commissions:read' => 'ecommerce',
        'erp:read' => 'erp', 'erp_cash:read' => 'erp_cash', 'customers:read' => 'contacts');
}

/**
 * What a tool call of a job gives it to read: "type:id" for one record, the
 * permission for a list, a search or a report, "other" for anything else;
 * none for a tool that reads nothing of the site. Pure but for the
 * catalogues.
 *
 * @param string   $name
 * @param array    $args
 * @param string[] $kinds the kinds a search through all of them reads
 * @return string[]
 */
function ws_assist_told_reads($name, $args, $kinds)
{
    $word = function ($key) use ($args) {
        return is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';
    };

    switch ((string) $name) {
        case 'propose_change': case 'write_translation': case 'propose_page_text': case 'propose_form': case 'propose_record': case 'propose_page':
        case 'mark_checks': case 'ask_question': case 'note_for_next_time': case 'keeper_note': case 'hand_over': case 'set_wake': case 'propose_rhythm': case 'load_tools': case 'find_photos': case 'draw_picture': case 'draw_canvas':
        case 'read_3d_guide': case 'draw_3d': case 'find_components': case 'read_recipe':
        case 'make_live_page': case 'write_document': case 'propose_task': case 'add_task_note': case 'propose_scheduled_action': case 'draft_post':
        case 'name_stuck_cause': case 'search_web': case 'read_web_page':
            return array();

        // Worked out from the counts the Visitors screens show.
        case 'read_stuck_pages':
            return array('visitors:read');

        case 'read_record':
            return array($word('type') . ':' . (int) ($args['id'] ?? 0));

        case 'read_page_as_visitor':
            return array(((int) ($args['page_id'] ?? 0) > 0) ? 'page:' . (int) $args['page_id'] : 'other');

        // It answers with the first of the records it reaches.
        case 'propose_bulk_change':
            return array((string) ws_ai_type_scope($word('type')));

        case 'search_records':
            return array_values(array_unique(array_map('ws_ai_type_scope', ($word('type') === 'all') ? array_map('strval', $kinds) : array($word('type')))));

        case 'read_module':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');

            return array((string) (ws_ai_module_reads_catalogue()[$word('kind')]['scope'] ?? 'other'));

        case 'read_site':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');

            return array((string) (ws_ai_reads_catalogue()[$word('kind')]['scope'] ?? 'other'));

        case 'read_report':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

            return array((string) (ws_report_ai_catalogue()[$word('report')]['scope'] ?? 'other'));
    }

    // A tool of a page's design answers with that page.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $page = isset(ws_assist_design_tool_kinds()[(string) $name]) ? (int) ($args['page_id'] ?? 0) : 0;

    return array(($page > 0) ? 'page:' . $page : 'other');
}

/**
 * Keeps what a job is about to read, before it reads it.
 *
 * @param array    $job
 * @param string[] $reads ws_assist_told_reads()
 */
function ws_assist_told_keep($job, $reads)
{
    if (!$reads || !array_diff($reads, (array) (json_decode((string) ($job['config'] ?? ''), true)['read'] ?? array()))) {
        return;
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($reads) {
        // A job begun before its reads were kept stays one of which nothing
        // is known.
        if (isset($config['read'])) {
            $read = array_values(array_unique(array_merge((array) $config['read'], $reads)));
            $config['read'] = (count($read) > 200) ? array('other') : $read;
        }

        return $config;
    });
}

/**
 * What a job knows as it begins: the record its run is about, and "other"
 * when values of the run or memory entries stand in what it is given. Pure.
 *
 * @param array  $run         ws_flow_runs: subject_type, subject_id
 * @param string $instruction as the box holds it, its values not filled
 * @param array  $memory      the box's memory setting
 * @param array  $before      the config of the try before it, empty for none
 * @return string[]
 */
function ws_assist_told_start($run, $instruction, $memory, $before)
{
    $filled = preg_match('/\{\{\s*(?:node|trigger|var)\./', (string) $instruction) === 1;
    $about = ((string) ($run['subject_type'] ?? '') !== '') ? array($run['subject_type'] . ':' . (int) ($run['subject_id'] ?? 0)) : array();
    $given = ($filled || ((string) ($memory['kind'] ?? 'none') !== 'none')) ? array('other') : array();

    return array_values(array_unique(array_merge($before ? (array) ($before['read'] ?? array('other')) : array(), $about, $given)));
}

/**
 * Does somebody read everything a job was given? A list, a search or a
 * report by the right that opens all of it; one record as it opens for them
 * now. An assistant whose reads are not seen here and a job that kept none
 * answer no. Pure.
 *
 * @param array    $viewer
 * @param array    $job    assistant, config
 * @param callable $opens  function ($rows): whether the reader opens each
 *                         record (record_type, record_id)
 * @return bool
 */
function ws_assist_told_open($viewer, $job, $opens)
{
    $read = json_decode((string) ($job['config'] ?? ''), true)['read'] ?? null;
    $assistant = (string) ($job['assistant'] ?? '');

    if (!is_array($read) || (($assistant !== 'ai') && (strpos($assistant, 'model:') !== 0))) {
        return false;
    }

    $rights = ws_assist_told_rights();
    $rows = array();

    foreach ($read as $key) {
        if (preg_match('/^([a-z_]+):([0-9]+)$/', (string) $key, $match)) {
            $rows[] = array('record_type' => $match[1], 'record_id' => (int) $match[2]);
        } elseif (!isset($rights[$key]) || empty($viewer[$rights[$key]]) || (($key === 'customers:read') && ((int) ($viewer['role'] ?? 9) >= 3))) {
            return false;
        }
    }

    return !$rows || (bool) $opens($rows);
}

/**
 * Whether somebody lacks a right one of the kinds a job was given asks for.
 * That settles it against them, whatever else they may do; a job whose
 * reads are not known settles nothing. Pure but for the catalogue.
 *
 * @param array $viewer
 * @param array $job    config
 * @return bool
 */
function ws_assist_told_lacks($viewer, $job)
{
    $rights = ws_assist_told_rights();

    foreach ((array) (json_decode((string) ($job['config'] ?? ''), true)['read'] ?? array()) as $key) {
        $scope = preg_match('/^([a-z_]+):[0-9]+$/', (string) $key, $match) ? (string) ws_ai_type_scope($match[1]) : (string) $key;

        if (isset($rights[$scope]) && empty($viewer[$rights[$scope]])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether somebody is told a job of the Site keeper: an administrator, who
 * allowed what it reads or could have, and nobody else, whatever records
 * they may open. The keeper sees the tasks it made where they stand, its
 * report channel, which an administrator may not be in: a job that read
 * tasks is told to those who read that channel.
 *
 * @param array $viewer
 * @param array $job    one of the keeper's: channel_id, config
 * @return bool
 */
function ws_assist_told_keeper($viewer, $job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    if (!ws_site_keeper_may($viewer)) {
        return false;
    }

    $tasks = preg_grep('/^tasks?:/', array_map('strval', (array) (json_decode((string) ($job['config'] ?? ''), true)['read'] ?? array())));

    return !$tasks || ws_can_read_channel($viewer, ws_channel((int) ($job['channel_id'] ?? 0)));
}

/**
 * Whether a job's own words are told to somebody: never to a person who
 * lacks a right it read by; else to whoever may open its run or decides on
 * it, and to whoever may read all it was given. For a
 * job of the Site keeper another rule stands in place of all this
 * (ws_assist_told_keeper()). The
 * records it lists are asked beside this, as they always are
 * (ws_assist_records_open()).
 *
 * @param array|null $viewer
 * @param array      $job    ws_assist_jobs
 * @return bool
 */
function ws_assist_told($viewer, $job)
{
    if (!is_array($viewer) || ((int) ($viewer['id'] ?? 0) <= 0)) {
        return false;
    }

    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return ws_assist_told_keeper($viewer, $job);
    }

    $run = ws_flow_run((int) ($job['run_id'] ?? 0));

    // A trial has no run: it is read by the person it read for.
    if (((int) ($job['run_id'] ?? 0) <= 0) && ((int) ($job['actor_id'] ?? 0) === (int) $viewer['id'])) {
        return true;
    }

    if (ws_assist_told_lacks($viewer, $job)) {
        return false;
    }

    $flow = ws_flow((int) ($job['flow_id'] ?? 0));

    // The person the job ran for decides on it while the flow is still
    // theirs, not after it went to somebody else.
    $gone = ((int) ($job['actor_id'] ?? 0) === (int) $viewer['id']) && ((int) ($flow['owner_id'] ?? 0) !== (int) $viewer['id']);

    if (($run && (ws_flow_run_access($viewer, $flow, $run) !== '')) || (!$gone && ws_assist_reply_may($viewer, $job))) {
        return true;
    }

    return ws_assist_told_open($viewer, $job, function ($rows) use ($viewer) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');

        return !array_filter(ws_assist_rows_reach($viewer, $rows), function ($reach) {
            return !$reach['scoped'] || !$reach['open'];
        });
    });
}

/**
 * Whether everybody who reads the job's channel is told its words. What is
 * written there as a message is read by all of them, and by the search, the
 * summaries and the assistants that read the channel for them.
 *
 * @param array $job
 * @return bool
 */
function ws_assist_told_channel($job)
{
    // The Site keeper's words stand on its card and its screen, asked anew at
    // each reading: a message stays for whoever joins the channel later, for
    // its search and for the assistants that read it.
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return false;
    }

    $channel = ws_channel((int) $job['channel_id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

    if (!$channel || ws_change_channel_outsider($channel)) {
        return false;
    }

    foreach (ws_ai_viewers(ws_team_ids()) as $person) {
        if ($person && ws_can_read_channel($person, $channel) && !ws_assist_told($person, $job)) {
            return false;
        }
    }

    return true;
}

/**
 * What stands in place of a job's own words for whoever is not told them.
 * Pure but for lang().
 *
 * @param array $job   actor_id
 * @param bool  $admin the reader opens the Site keeper's screen themselves
 * @return string
 */
function ws_assist_told_held($job, $admin = false)
{
    return (pg_user_id_is_keeper($job['actor_id'] ?? 0) && !$admin) ? lang('It wrote down what it found. The administrators read it on the Site keeper\'s screen.')
        : lang('It read records you may not open, so what it wrote is not shown.');
}

/**
 * Why a job failed, in the site's own words for whoever is not told the
 * job's: by the kind kept with it. Pure but for lang().
 *
 * @param array $job
 * @return string
 */
function ws_assist_told_reason($job)
{
    return ws_assist_told_kind_said((string) (json_decode((string) ($job['config'] ?? ''), true)['failed_by'] ?? ''));
}

/**
 * A kind of failure (ws_assist_told_kind()) as a sentence. Pure but for lang().
 *
 * @param string $kind
 * @return string
 */
function ws_assist_told_kind_said($kind)
{
    switch ((string) $kind) {
        case 'right':
            return lang('A record or a permission the job needs is not open to it.');

        case 'limit':
            return lang('The job reached a limit.');

        case 'provider':
            return lang('The assistant\'s service did not answer.');

        // Kept for a run of the Site keeper (ws_keeper_server_cut()).
        case 'server':
            return lang('The server ended the site\'s work before the assistant could answer. The host\'s time limit for PHP is the thing to raise.');
    }

    return lang('The assistant could not do the job.');
}

/**
 * The kind of a failure, by the sentence the job failed with. Pure.
 *
 * @param string   $reason
 * @param bool     $limit    its tokens or its time ran out
 * @param string[] $provider the sentences of a service that did not answer
 * @param string[] $right    those of something not open to the job
 * @return string right | limit | provider | ''
 */
function ws_assist_told_kind($reason, $limit, $provider, $right)
{
    return $limit ? 'limit' : (in_array((string) $reason, $provider, true) ? 'provider' : (in_array((string) $reason, $right, true) ? 'right' : ''));
}
