<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: which permission of its application a tool of Pinegrap AI
 * needs, named before the tool runs.
 *
 * A stop raises the card "Permission needed" (assistant_permission_card.php)
 * only when it names the permission. Most tools' own refusal does
 * (ws_ai_permission_tool_register()). A kind of record, a report or the page
 * tools the application may not read are not offered at all, and would end
 * in "I cannot": here they stay known to the assistant while the only thing
 * missing is the application's permission and the person who asked has the
 * right, and calling one stops with the permission. propose_flow is asked
 * the same before a flow is drawn, by what its boxes need
 * (ws_flow_box_needs()).
 *
 * Nothing here reads a record or gives a permission.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');

/* ---------------------------------------------------------------------------
   The register
   ------------------------------------------------------------------------ */

/**
 * How each tool of Pinegrap AI says that its application lacks a
 * permission. Pure.
 *
 *   needs    named here before the tool runs (ws_ai_permission_needs(),
 *            ws_ai_permission_flow_stop())
 *   refusal  the functions whose shared wording its own refusal is
 *   own      keeps its card itself
 *   ready    needs only what no request starts without
 *            (ws_ai_required_scopes()): never lacking while it runs
 *   none     asks nothing of the application
 *
 * @return array way => tool => functions (refusal), or tools
 */
function ws_ai_permission_tool_register()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    $kinds = array('ws_ai_store_scope_refusal', 'ws_ai_wk_scope_refusal', 'ws_ai_wf_scope_refusal', 'ws_ai_ws_writes_scope_refusal');

    return array(
        'needs'   => array_merge(array('search_records', 'read_record', 'read_report', 'propose_flow'), ws_ai_permission_page_tools()),
        'refusal' => array(
            'propose_change'      => $kinds,
            'propose_bulk_change' => array_merge($kinds, array('ws_ai_mk_bulk_refusal')),
            'remember'            => array('ws_ai_wk_scope_refusal'),
            'correct_memory'      => array('ws_ai_wk_scope_refusal'),
            'forget_memory'       => array('ws_ai_wk_scope_refusal'),
            'read_site'           => array('ws_ai_reads_scope_refusal'),
            'read_page_as_visitor' => array('ws_ai_reads_scope_refusal'),
            'read_module'         => array('ws_ai_module_reads_scope_refusal'),
            'find_post_homes'     => array('ws_ai_posts_scope_refusal'),
            'read_posts'          => array('ws_ai_posts_scope_refusal'),
            'draft_post'          => array('ws_ai_posts_scope_refusal'),
        ),
        'own'     => array('ask_page_design'),
        'ready'   => array('list_mail', 'read_mail_conversation', 'search_messages', 'read_flow_runs', 'list_waiting', 'read_file', 'read_flow',
            'read_channel', 'read_task', 'view_image', 'propose_task', 'add_task_note', 'propose_scheduled_action',
            'draw_canvas', 'read_canvas', 'edit_canvas', 'make_live_page', 'read_live_page', 'edit_live_page',
            'pin_message', 'unpin_message', 'react_message', 'post_message', 'edit_message', 'delete_message', 'set_channel_summary', 'set_channel_topic', 'send_voice_message'),
        'none'    => array('answer', 'fail', 'load_tools', 'read_aside', 'search_web', 'read_web_page', 'read_talk', 'read_card', 'search_past_talks', 'find_screen', 'look_at_screen', 'fill_screen', 'change_canvas', 'find_photos', 'read_3d_guide', 'draw_3d',
            'read_my_plans', 'read_ai_allowance', 'read_memory', 'draft_feedback', 'match_product_pictures', 'draw_picture', 'make_video', 'write_document', 'ask_person', 'ask_to_watch_screen'),
    );
}

/**
 * The tools that read and change a page. Pure.
 *
 * @return string[]
 */
function ws_ai_permission_page_tools()
{
    return array('read_page', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'page_details', 'design_details',
        'replace_text_many', 'find_components', 'place_component', 'find_collections', 'bind_list', 'move_to_variables', 'read_recipe', 'check_design',
        'add_site_part', 'add_folder', 'add_form', 'add_page', 'add_capability', 'place_photo', 'draw_illustration');
}

/* ---------------------------------------------------------------------------
   What a tool call needs
   ------------------------------------------------------------------------ */

/**
 * What the person who asked may reach by their own rights, with the
 * permission of the application each is read with, whether the application
 * holds it or not.
 *
 * @param array $row
 * @param array $asker ws_ai_viewer()
 * @return array records (kind => scope), reports (key => scope), page (scopes)
 */
function ws_ai_permission_reach($row, $asker)
{
    static $read = array();

    $key = (int) ($row['id'] ?? 0) . ':' . (int) $asker['id'];

    if (isset($read[$key])) {
        return $read[$key];
    }

    $reach = array('records' => array(), 'reports' => array(), 'page' => array());

    $studio = ((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row);

    foreach (array_keys(ws_ref_types($asker)) as $type) {
        $reach['records'][$type] = ws_ai_type_scope($type);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai.php');

    if (ws_record_ai_request_reads($row) && !empty($asker['member'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php');
        $ready = ws_record_site_ready();

        foreach (ws_record_site_kind_info() as $kind => $info) {
            if (!empty($ready[$kind]) && ws_record_site_right($asker, $kind)) {
                $reach['records'][$kind] = (string) $info['scope'];
            }
        }
    }

    $person = pg_assistant_permission_person_scopes((int) $asker['id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    $catalogue = ws_report_ai_catalogue();

    foreach (ws_report_ai_keys_for($person, ws_report_ai_erp_on()) as $report) {
        $reach['reports'][$report] = (string) $catalogue[$report]['scope'];
    }

    // The Studio reads its page's figures alone, and its page tools ask for
    // their permission before a request is taken (pg_design_ai_agents()).
    if ($studio) {
        $reach['reports'] = array_intersect_key($reach['reports'], array('page' => 1));

        return $read[$key] = $reach;
    }

    // On a task and in a note a page's proposal needs the asker's talk.
    $placed = (((int) ($row['note_id'] ?? 0) <= 0) && ((int) ($row['task_id'] ?? 0) <= 0)) || ws_ai_talk_holds($row, $asker);

    if ($placed && ws_design_ai() && pg_design_ai_ready() && pg_design_ai_user_may($asker)) {
        $reach['page'] = pg_design_ai_scopes();
    }

    return $read[$key] = $reach;
}

/**
 * The permissions a call needs of the application, none for what the
 * person may not reach or a tool that says its own. Pure.
 *
 * @param string $name
 * @param array  $args
 * @param array  $reach ws_ai_permission_reach()
 * @return string[]
 */
function ws_ai_permission_needs($name, $args, $reach)
{
    $word = function ($key) use ($args) {
        return is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';
    };

    if (($name === 'search_records') || ($name === 'read_record')) {
        return array_values(array_filter(array((string) ($reach['records'][$word('type')] ?? ''))));
    }

    if ($name === 'read_report') {
        return array_values(array_filter(array((string) ($reach['reports'][$word('report')] ?? ''))));
    }

    // Loading only page tools asks at once, not a step later.
    if ($name === 'load_tools') {
        $names = array_filter((array) ($args['names'] ?? array()), 'is_string');

        return ($names && !array_diff($names, ws_ai_permission_page_tools())) ? (array) $reach['page'] : array();
    }

    return in_array($name, ws_ai_permission_page_tools(), true) ? (array) $reach['page'] : array();
}

/**
 * The refusal of a call for want of a permission, in the wording and with
 * the list ws_ai_permission_codes() reads. Pure.
 *
 * @param string[] $scopes
 * @param string   $what   what is not done
 * @return array error, permission
 */
function ws_ai_permission_refusal($scopes, $what)
{
    $scopes = array_values((array) $scopes);

    return array(
        'error'      => 'Pinegrap AI\'s application lacks the permission ' . implode(' and ', $scopes) . ', so ' . $what
            . ' An administrator gives it to Pinegrap AI\'s application in Application Access. Do not guess what it would have shown.',
        'permission' => $scopes,
    );
}

/**
 * The kinds of record and the reports out of reach only for the
 * application's permission. Pure.
 *
 * @param array    $of  name => scope
 * @param string[] $app the application's scopes
 * @return string[]
 */
function ws_ai_permission_waiting($of, $app)
{
    return array_keys(array_filter((array) $of, function ($scope) use ($app) {
        return !in_array($scope, (array) $app, true);
    }));
}

/* ---------------------------------------------------------------------------
   The tools of a request
   ------------------------------------------------------------------------ */

/**
 * The tools of a request with what only the application's permission keeps
 * away: the kinds joined to search_records, the reports to read_report,
 * read_page for the page tools. Sent as they are while nothing is missing. Pure.
 *
 * @param array[] $tools ws_ai_tools()
 * @param array   $reach ws_ai_permission_reach()
 * @param string[] $app  the application's scopes
 * @return array[]
 */
function ws_ai_permission_tools_with($tools, $reach, $app)
{
    $records = ws_ai_permission_waiting($reach['records'], $app);
    $reports = ws_ai_permission_waiting($reach['reports'], $app);
    // The kinds stand in the list of values alone: search_records is sent
    // with every step, and a refusal names its permission.
    $asks = ' The permission for some of these is still missing: calling with one asks a person for it, so only when the request needs it.';
    $names = array();

    foreach ($tools as $index => $tool) {
        $name = (string) ($tool['function']['name'] ?? '');
        $names[] = $name;
        $field = ($name === 'read_report') ? 'report' : 'type';
        $more = ($name === 'read_report') ? $reports : (($name === 'search_records') ? $records : array());

        if (empty($more)) {
            continue;
        }

        $properties = clone $tool['function']['parameters']['properties'];
        $property = $properties->$field;
        $property['enum'] = array_values(array_unique(array_merge((array) ($property['enum'] ?? array()), $more)));
        $properties->$field = $property;
        $tools[$index]['function']['parameters']['properties'] = $properties;
        $tools[$index]['function']['description'] .= $asks;
    }

    $plain = function ($name, $description, $properties, $required) {
        return array('type' => 'function', 'function' => array('name' => $name, 'description' => $description,
            'parameters' => array('type' => 'object', 'properties' => (object) $properties, 'required' => $required)));
    };

    if ($reports && !in_array('read_report', $names, true)) {
        $tools[] = $plain('read_report', 'Read the figures of one of the site\'s reports.' . $asks,
            array('report' => array('type' => 'string', 'enum' => $reports)), array('report'));
    }

    // A talk changes a page through ask_page_design, which keeps its own card.
    if (array_diff((array) $reach['page'], (array) $app) && !array_intersect(array('read_page', 'ask_page_design'), $names)) {
        $tools[] = $plain('read_page', 'Read a page of the site and change its content or design. The permission for pages is still missing; calling this, only when the request needs it, asks a person for it.',
            array('page_id' => array('type' => 'integer', 'description' => 'The page id.')), array('page_id'));
    }

    return $tools;
}

/**
 * The tools a request can be given: what ws_ai_tools_offered() narrows and
 * load_tools brings.
 *
 * @param array $row
 * @return array[]
 */
function ws_ai_request_tools($row)
{
    if (ws_ai_test_site($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_run.php');
        return ws_model_test_tools((string) (ws_model_test_now()['job']['key'] ?? ''));
    }

    $tools = ws_ai_tools($row);
    $asker = (ws_ai_permission_origin($row) !== '') ? ws_ai_viewer((int) $row['requested_by']) : null;
    $app = $asker ? ws_ai_app() : null;

    // An approval's request only decides.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_agents.php');

    if ($app && !ws_approval_agent_request_of($row)) {
        $tools = ws_ai_permission_tools_with($tools, ws_ai_permission_reach($row, $asker), (array) $app['scopes']);
    }

    // Last, what the window it was asked in lacks (assistant_windows.php).
    return ws_assistant_window_tools($tools, ws_assistant_window_of($row));
}

/* ---------------------------------------------------------------------------
   A tool call
   ------------------------------------------------------------------------ */

/**
 * Runs a tool the model called (ws_ai_step()) with its permissions asked
 * (ws_ai_permission_tool_asked()); a job of the Site keeper is told no more of
 * a customer than it may be (site_keeper_customers.php).
 *
 * @param array  $row
 * @param array  $state by reference
 * @param string $name
 * @param array  $args
 * @return array what the model is told
 */
function ws_ai_permission_tool_run($row, &$state, $name, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');

    return ws_keeper_answer($row, $name, (array) $args, ws_ai_permission_tool_asked($row, $state, $name, $args));
}

/**
 * Runs a tool the model called, asked first for the permission it needs; a
 * stop is kept for the card under the answer.
 *
 * @param array  $row
 * @param array  $state by reference
 * @param string $name
 * @param array  $args
 * @return array what the model is told
 */
function ws_ai_permission_tool_asked($row, &$state, $name, $args)
{
    $asker = (ws_ai_permission_origin($row) !== '') ? ws_ai_viewer((int) $row['requested_by']) : null;
    $app = $asker ? ws_ai_app() : null;

    if (!$app) {
        return ws_ai_permission_stop($row, ws_contact_values_refused($row, $name, ws_contact_values_read($row, $name, ws_ai_tool_run($row, $state, $name, $args)), $args));
    }

    if ($name === 'propose_flow') {
        $stop = ws_flow_ai_offered($row, $asker) ? ws_ai_permission_flow_stop($asker, ws_flow_ai_sent_boxes((array) $args)) : null;

        // A flow's Pinegrap AI boxes run through Pinegrap AI's application,
        // whichever assistant proposes the flow.
        return ($stop !== null) ? ws_ai_permission_stop($row, $stop, 'ai') : ws_ai_permission_stop($row, ws_ai_tool_run($row, $state, $name, $args));
    }

    $reach = null;
    $gated = array_merge(array('search_records', 'read_record', 'read_report', 'load_tools'), ws_ai_permission_page_tools());

    if (in_array($name, $gated, true)) {
        $reach = ws_ai_permission_reach($row, $asker);
        $lacking = array_values(array_diff(ws_ai_permission_needs($name, (array) $args, $reach), (array) $app['scopes']));

        if ($lacking) {
            return ws_ai_permission_stop($row, ws_ai_permission_refusal($lacking, 'this is not read or changed.'));
        }
    }

    $result = ws_ai_permission_stop($row, ws_contact_values_refused($row, $name, ws_contact_values_read($row, $name, ws_ai_tool_run($row, $state, $name, $args)), $args));

    return ($name === 'search_records') ? ws_ai_permission_search_note($result, (array) $args, ws_ai_permission_waiting($reach['records'], (array) $app['scopes'])) : $result;
}

/**
 * A search of every kind that found nothing says which kinds it did not
 * look in, so what waits for a permission is not told as not there. Pure.
 *
 * @param array    $result
 * @param array    $args
 * @param string[] $waiting ws_ai_permission_waiting()
 * @return array
 */
function ws_ai_permission_search_note($result, $args, $waiting)
{
    $type = is_scalar($args['type'] ?? null) ? strtolower(trim((string) $args['type'])) : '';

    if (!$waiting || !in_array($type, array('', 'all'), true) || !is_array($result) || isset($result['error']) || !empty($result['results'])) {
        return $result;
    }

    $result['note'] = trim((string) ($result['note'] ?? '')) . ' Not looked in, as the permission for them is missing: ' . implode(', ', $waiting)
        . '. When the request is about one of these, search with that type: it asks a person for the permission.';

    return $result;
}

/* ---------------------------------------------------------------------------
   A flow's boxes
   ------------------------------------------------------------------------ */

/**
 * What a box of a flow needs of Pinegrap AI's application when it runs: a
 * list of needs, each the permissions any one of which meets it. The one
 * place that names it; every kind of ws_flow_kinds() has its line. The
 * other kinds run with the rights of the flow's owner. Null for a kind that
 * is not known. Pure.
 *
 * @param string $kind
 * @param array  $config the box's settings as sent
 * @return array[]|null
 */
function ws_flow_box_needs($kind, $config = array())
{
    $none = array('manual', 'task', 'end', 'schedule', 'event', 'join', 'row', 'mention', 'no_order', 'web', 'condition', 'split', 'delay', 'start_flow',
        'set_variable', 'for_each', 'for_each_end', 'constants', 'value', 'post', 'email', 'sms', 'whatsapp', 'notify', 'task_open', 'webhook', 'web_check',
        'task_digest', 'report', 'checkin', 'start_action', 'change', 'lead', 'approval', 'mcp', 'row_add', 'row_set', 'row_get', 'rows_get', 'record_get',
        'records_find', 'list_records', 'contact_group', 'ai', 'agent');

    if (in_array($kind, $none, true)) {
        return array();
    }

    // A form's records, or a new page in a folder of article pages: the
    // home says which, a folder's id with a minus.
    if ($kind === 'write_post') {
        $home = is_scalar($config['home'] ?? null) ? (int) $config['home'] : 0;

        return array(($home > 0) ? array('forms:write') : (($home < 0) ? array('pages:write') : array('forms:write', 'pages:write')));
    }

    // Pinegrap AI reads the records it goes through; another assistant
    // through an application of its own.
    if ($kind === 'assist') {
        $by = is_scalar($config['assistant'] ?? null) ? (string) $config['assistant'] : '';
        $source = (($config['mode'] ?? '') === 'list') && is_string($config['source'] ?? null) ? $config['source'] : '';

        if (!in_array($by, array('', 'ai'), true) || ($source === '')) {
            return array();
        }

        return ($source === 'page') ? array(array('pages:read')) : ((strpos($source, 'form:') === 0) ? array(array('forms:read')) : array());
    }

    return null;
}

/**
 * The boxes a propose_flow call adds, as the model sent them: a new flow's
 * boxes, or those its changes add. Pure.
 *
 * @param array $args
 * @return array[] kind, name, config
 */
function ws_flow_ai_sent_boxes($args)
{
    $sent = (array) ($args['boxes'] ?? array());

    foreach ((array) ($args['changes'] ?? array()) as $change) {
        if (is_array($change) && (($change['op'] ?? '') === 'add')) {
            $sent[] = $change;
        }
    }

    $boxes = array();

    foreach ($sent as $box) {
        if (!is_array($box) || !is_string($box['kind'] ?? null)) {
            continue;
        }

        $label = is_scalar($box['label'] ?? null) ? trim((string) $box['label']) : '';
        $boxes[] = array('kind' => $box['kind'], 'name' => $label, 'config' => is_array($box['settings'] ?? null) ? $box['settings'] : array());
    }

    return $boxes;
}

/**
 * The boxes of a drawn graph in the same shape. Pure.
 *
 * @param array $graph
 * @return array[]
 */
function ws_flow_graph_boxes($graph)
{
    $boxes = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $boxes[] = array('kind' => (string) ($node['kind'] ?? ''), 'name' => (string) ($node['label'] ?? ''), 'config' => (array) ($node['config'] ?? array()));
    }

    return $boxes;
}

/**
 * What the boxes lack: the application's permissions to ask for, and the
 * boxes the person who asked may not use themselves. A box with a choice of
 * permissions is met by one both hold, unless $placed is false: a post with
 * no home named has then no place it could be written in. Pure.
 *
 * @param array[]  $boxes  ws_flow_ai_sent_boxes()
 * @param string[] $app    the application's scopes
 * @param string[] $person the scopes the person may hand over
 * @param bool     $placed there is a place to write a post in now
 * @param string   $prefer the permission asked for when either would do
 * @return array permission (scopes), boxes (names waiting for them), person (names left out)
 */
function ws_flow_boxes_lack($boxes, $app, $person, $placed = true, $prefer = 'forms:write')
{
    $out = array('permission' => array(), 'boxes' => array(), 'person' => array());

    foreach ($boxes as $box) {
        $name = ws_flow_box_said($box);

        foreach ((array) ws_flow_box_needs($box['kind'], $box['config']) as $any) {
            $may = array_values(array_intersect($any, $person));

            if (empty($may)) {
                $out['person'][] = $name;
                continue;
            }

            $lacking = array_values(array_diff($may, $app));

            if (empty($lacking) || ((count($lacking) < count($may)) && $placed)) {
                continue;
            }

            $out['permission'][] = in_array($prefer, $lacking, true) ? $prefer : $lacking[0];
            $out['boxes'][] = $name;
        }
    }

    return array_map(function ($list) {
        return array_values(array_unique($list));
    }, $out);
}

/**
 * How a box is named to the model: its label, else its kind's name.
 *
 * @param array $box
 * @return string
 */
function ws_flow_box_said($box)
{
    if ($box['name'] !== '') {
        return '"' . mb_substr($box['name'], 0, 80) . '"';
    }

    return '"' . (string) (ws_flow_kinds()[$box['kind']]['label'] ?? $box['kind']) . '"';
}

/**
 * The one thing to ask the person before the flow is drawn: the place of a
 * post when the site keeps posts in several, else the channel of a box that
 * writes in one. '' for nothing to ask. Pure.
 *
 * @param array[] $boxes
 * @param array[] $homes ws_ai_posts_with_body()
 * @return string
 */
function ws_flow_boxes_question($boxes, $homes)
{
    foreach ($boxes as $box) {
        if (($box['kind'] === 'write_post') && (count($homes) > 1) && ((int) (is_scalar($box['config']['home'] ?? null) ? $box['config']['home'] : 0) === 0)) {
            $places = array();

            foreach (array_slice($homes, 0, 20) as $home) {
                $places[] = (string) $home['name'] . ' (home ' . (int) $home['home'] . ')';
            }

            return 'Not drafted yet: the site keeps posts in more than one place and the box ' . ws_flow_box_said($box) . ' names none: ' . implode('; ', $places)
                . '. If the request names one of them, call propose_flow again with its home. Otherwise do not choose for the person: answer with this one question, which place the posts go to, naming the places without their numbers.';
        }
    }

    foreach ($boxes as $box) {
        $channel = $box['config']['channel_id'] ?? null;

        if (in_array($box['kind'], array('post', 'checkin', 'agent', 'assist', 'mention'), true) && (!is_scalar($channel) || (trim((string) $channel) === '') || ((string) $channel === '0'))) {
            return 'Not drafted yet: the box ' . ws_flow_box_said($box) . ' has no channel. If the request names a channel, or means the one it is written in, call propose_flow again with its channel_id. '
                . 'Otherwise do not choose for the person: answer with this one question, which channel it is.';
        }
    }

    return '';
}

/**
 * Why the boxes are not drawn yet, null when they are: the application's
 * permission first, then what the person may not use, then the question.
 *
 * @param array   $asker ws_viewer()
 * @param array[] $boxes
 * @param bool    $asks  ask for the place and the channel too
 * @return array|null error, permission or lacks
 */
function ws_ai_permission_flow_stop($asker, $boxes, $asks = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_permission.php');

    // Pinegrap AI's, which runs the boxes, whichever assistant drafts them.
    $app = pg_assistant_permission_app('ai');

    // Not set up is no permission: the draft's note says it.
    if (!$app || !$boxes) {
        return null;
    }

    $posts = false;
    $needs = false;

    foreach ($boxes as $box) {
        $needs = $needs || (bool) ws_flow_box_needs($box['kind'], $box['config']);
        $posts = $posts || ($box['kind'] === 'write_post');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
    $homes = $posts ? (array) ws_ai_posts_writable($asker)['homes'] : array();

    if ($needs) {
        $lack = ws_flow_boxes_lack($boxes, (array) $app['scopes'], pg_assistant_permission_person_scopes((int) $asker['id']), !empty($homes),
            ($posts && !$homes) ? ws_ai_permission_posts_scope($asker) : 'forms:write');

        if ($lack['permission']) {
            return ws_ai_permission_refusal($lack['permission'], 'the flow is not drafted yet: ' . implode(', ', $lack['boxes']) . ' would not run.');
        }

        if ($lack['person']) {
            return array('error' => 'Not drafted yet: the person who asked may not use ' . implode(', ', $lack['person'])
                . ' with their own account, which lacks the right to what it writes or reads. Leave it out, draft the rest when it still makes sense, and say in your answer by name which box you left out and why.', 'lacks' => 'person');
        }
    }

    $question = $asks ? ws_flow_boxes_question($boxes, ws_ai_posts_with_body($homes)) : '';

    return ($question !== '') ? array('error' => $question) : null;
}

/**
 * Which permission opens the posts of a site whose places cannot be written
 * yet: pages:write where only folders of article pages hold them. Read with
 * the person's own rights, and used for nothing else.
 *
 * @param array $asker
 * @return string
 */
function ws_ai_permission_posts_scope($asker)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_permission.php');

    pg_assistant_permission_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
    ws_report_ai_api_load();
    $owner = api_load_owner((int) $asker['id']);

    if (($owner !== null) && ws_ai_posts_homes(array('owner' => $owner))) {
        return 'forms:write';
    }

    return ws_ai_post_pages_homes($asker, 1) ? 'pages:write' : 'forms:write';
}

/**
 * The same stop for a flow Claude drafts in its answer: the box is run by
 * Pinegrap AI's application, so the card asks for that one's permission.
 *
 * @param array $graph
 * @return string '' when it is drafted
 */
function ws_ai_permission_claude_flow_stop($graph)
{
    $row = ws_ai_permission_claude_row();
    $asker = $row ? ws_ai_viewer((int) $row['requested_by']) : null;
    $stop = $asker ? ws_ai_permission_flow_stop($asker, ws_flow_graph_boxes($graph), false) : null;

    if ($stop === null) {
        return '';
    }

    $card = !empty($stop['permission']) && ws_ai_permission_keep($row, $stop['permission'], 'ai');

    return $stop['error'] . (empty($stop['permission']) ? '' : ' Send the answer again without the flow.') . ($card ? ' ' . ws_ai_permission_note() : '');
}
