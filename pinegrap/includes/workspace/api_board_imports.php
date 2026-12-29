<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a Trello board brought in as a new channel through the
 * external API, over the functions the New channel window's import uses
 * (board_import.php, board_import_write.php). POST /workspace/board-imports
 * reads the board's JSON export with the choices the window's "Check" state
 * makes (a status a list, a team member a board member, archived cards, the
 * channel's fields), stages it and answers the preview with an import id;
 * POST /workspace/board-imports/{id}/run writes one batch a call: the first
 * makes the channel, its columns and labels, the last writes the summary
 * line. Kept out of MCP: an export is too large for a tool call.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The two import routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_board_import_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.board_imports.create',
            'method'      => 'POST',
            'path'        => '/workspace/board-imports',
            'also_answers' => array('413' => 'file_too_large: the export is larger than the site accepts.'),
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_board_imports_create',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceBoardImport',
            'status'      => 201,
            'summary'     => 'Stage a Trello board to import as a new channel',
            'description' => 'Reads a Trello board\'s JSON export (board) with the choices "From a Trello board" in the New channel window asks for, keeps it for a day and answers the preview and the import\'s id; nothing is written to the workspace yet. POST /workspace/board-imports/{id}/run then makes the channel and writes the cards. lists gives each list a status and members each board member a team member; one left out keeps the status or the person the preview guessed (status and user_id in the answer). Refused with 422 on board: not a Trello export, over 2000 cards or 12 open lists; with 413 file_too_large when larger than the upload limit (GET /meta); with 422 on lists when the lists make more than 12 columns; with 409 name_taken when another open channel has the name.',
            'details'     => 'The export is the file Trello\'s Print, export and share > Export as JSON gives, sent as the value of board. A list takes todo, doing, waiting or done (cancelled is the one column of its own every board gets); a status no list takes gets a column of its own name. A board member maps to a person the owner may give tasks to (people in the answer) or 0 for nobody. archived true brings archived cards as cancelled tasks. name and topic left out take the board\'s. The board\'s custom fields come as the channel\'s task fields (fields in the answer), a list as a status with its choices. A new import discards this application\'s earlier one that was never run. A dry run makes every check and stages nothing.',
            'params'      => array(
                array('name' => 'board', 'in' => 'body', 'type' => 'object', 'required' => true, 'description' => 'The board\'s JSON export, as Trello writes it.'),
                array('name' => 'file', 'in' => 'body', 'type' => 'string', 'max_length' => 200, 'description' => 'The export\'s file name, kept for the preview only.'),
                array('name' => 'lists', 'in' => 'body', 'type' => 'object', 'description' => 'A status by list key (key in the preview\'s lists): todo, doing, waiting or done.'),
                array('name' => 'members', 'in' => 'body', 'type' => 'object', 'description' => 'A user id by board member key (key in the preview\'s members), 0 for nobody.'),
                array('name' => 'archived', 'in' => 'body', 'type' => 'bool', 'default' => false, 'description' => 'Bring archived cards as cancelled tasks, as the switch "Bring archived cards as cancelled" does.'),
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 80, 'description' => 'The new channel\'s name; left out, the board\'s. A leading # is dropped.'),
                array('name' => 'kind', 'in' => 'body', 'type' => 'enum', 'values' => array('public', 'private'), 'default' => 'public'),
                array('name' => 'topic', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'Left out, the board\'s description.'),
                array('name' => 'department_id', 'in' => 'body', 'type' => 'int', 'min' => 0, 'description' => 'See GET /workspace/departments. 0 for none.'),
                array('name' => 'channel_members', 'in' => 'body', 'type' => 'list', 'of' => 'integer', 'max_items' => 100, 'description' => 'User ids of the colleagues to bring into the channel besides the owner.'),
                array('name' => 'color', 'in' => 'body', 'type' => 'enum', 'values' => ws_palette_hexes(), 'nullable' => true, 'description' => 'One of the palette\'s colours, as POST /workspace/channels takes it.'),
                array('name' => 'icon', 'in' => 'body', 'type' => 'enum', 'values' => array_keys(ws_channel_icon_choices()), 'nullable' => true, 'description' => 'A Bootstrap Icons class from the channel form\'s list.'),
            ),
        ),

        array(
            'id'          => 'workspace.board_imports.run',
            'method'      => 'POST',
            'path'        => '/workspace/board-imports/{id}/run',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_board_imports_run',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceBoardImportRun',
            'summary'     => 'Write the next cards of a staged Trello board',
            'description' => 'Call it until done is true. The first call makes the channel with the fields given to POST /workspace/board-imports, its columns, the board\'s labels and its custom fields as task fields; every call writes cards as tasks for about five seconds and answers how far it got (next of total). The call that writes the last card writes the summary line in the channel and lets the import go: a later call answers 404. An import of another application, or one made in the panel, answers 404; a call while another call of the same import runs answers 409 import_running.',
            'details'     => 'A card becomes a task with its labels, people, dates, custom field values and its comments as task notes; nothing is announced card by card. A call that dies writes at most one card half and none twice; call again to go on. A name another channel took meanwhile answers 409 name_taken on the first call, nothing written. A dry run says whether the call would make the channel (begins) and how far the import is.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'string', 'max_length' => 32, 'required' => true, 'description' => 'The id POST /workspace/board-imports answered.'),
            ),
        ),
    );
}

// The answer of POST /workspace/board-imports: the preview, with the status
// and the person each list and member will get.
function ws_api_board_import_schema()
{
    return array(
        'id'       => 'string',
        'file'     => 'string',
        'name'     => 'string',
        'topic'    => 'string',
        'summary'  => 'string',
        'cards'    => 'integer',
        'archived' => 'integer',
        'columns'  => 'integer',
        'lists'    => array(array('key' => 'string', 'name' => 'string', 'status' => 'string', 'cards' => 'integer')),
        'members'  => array(array('key' => 'string', 'name' => 'string', 'username' => 'string', 'user_id' => 'integer', 'cards' => 'integer')),
        'people'   => array(array('id' => 'integer', 'name' => 'string')),
        'labels'   => array(array('key' => 'string', 'name' => 'string', 'tone' => 'string')),
        'fields'   => array(array('key' => 'string', 'name' => 'string', 'type' => 'string', 'on_card' => 'boolean')),
        'warnings' => 'string[]',
    );
}

// The answer of POST /workspace/board-imports/{id}/run.
function ws_api_board_import_run_schema()
{
    return array(
        'id'         => 'string',
        'channel_id' => 'integer',
        'done'       => 'boolean',
        'next'       => 'integer',
        'total'      => 'integer',
        'tasks'      => 'integer',
        'failed'     => 'integer',
        'comments'   => 'integer',
        'text'       => 'string?',
        'away'       => 'integer',
        'clashes_url' => 'string?',
    );
}

/**
 * The window's request for ws_board_import_begin() made of the route's
 * body: a list or member left out takes the preview's guess; a key that is
 * not the board's, a status a list cannot take or a person the owner may
 * not give tasks to is refused. Pure.
 *
 * @param array $board  the reader's board
 * @param array $params the route's typed values
 * @param int[] $people who the owner may give tasks to
 * @param array $guess  member key => the person the preview offers
 * @return array ok, error, field, request (lists, members, archived)
 */
function ws_api_board_import_request($board, $params, $people, $guess)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'request' => null);
    };

    $statuses = array('todo', 'doing', 'waiting', 'done');
    $asked_lists = is_array($params['lists'] ?? null) ? $params['lists'] : array();
    $asked_members = is_array($params['members'] ?? null) ? $params['members'] : array();
    $people = array_map('intval', (array) $people);
    $lists = array();
    $members = array();

    foreach ((array) ($board['lists'] ?? array()) as $list) {
        $lists[(string) $list['key']] = (string) $list['status'];
    }

    foreach ($asked_lists as $key => $status) {
        if (!isset($lists[(string) $key])) {
            return $fail(lang(array('string' => 'The board has no list {var:1}.', 'vars' => (string) $key)), 'lists');
        }

        if (!is_string($status) || !in_array($status, $statuses, true)) {
            return $fail(lang(array('string' => 'A list takes one of these statuses: {var:1}', 'vars' => implode(', ', $statuses))), 'lists.' . $key);
        }

        $lists[(string) $key] = $status;
    }

    foreach ((array) ($board['members'] ?? array()) as $member) {
        $members[(string) $member['key']] = (int) ($guess[(string) $member['key']] ?? 0);
    }

    foreach ($asked_members as $key => $user_id) {
        if (!array_key_exists((string) $key, $members)) {
            return $fail(lang(array('string' => 'The board has no member {var:1}.', 'vars' => (string) $key)), 'members');
        }

        $valid = is_int($user_id) || (is_string($user_id) && ctype_digit($user_id));

        if (!$valid || (((int) $user_id !== 0) && !in_array((int) $user_id, $people, true))) {
            return $fail(lang('Choose a team member the owner of the application may give tasks to, or 0 for nobody.'), 'members.' . $key);
        }

        $members[(string) $key] = (int) $user_id;
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'request' => array(
        'lists'    => $lists,
        'members'  => $members,
        'archived' => !empty($params['archived']),
    ));
}

/**
 * The preview as the API answers it: the window's preview, each list with
 * the status and each member with the person the import will use. Pure.
 *
 * @param array $preview ws_board_import_preview()
 * @param array $choices ws_board_import_choices()
 * @param int   $columns the columns the channel will get
 * @return array
 */
function ws_api_board_import_present($preview, $choices, $columns)
{
    $lists = array();
    $members = array();
    $labels = array();
    $fields = array();

    foreach ((array) $preview['lists'] as $list) {
        $lists[] = array(
            'key'    => (string) $list['key'],
            'name'   => (string) $list['name'],
            'status' => (string) ($choices['lists'][(string) $list['key']] ?? $list['status']),
            'cards'  => (int) $list['cards'],
        );
    }

    foreach ((array) $preview['members'] as $member) {
        $members[] = array(
            'key'      => (string) $member['key'],
            'name'     => (string) $member['name'],
            'username' => (string) $member['username'],
            'user_id'  => (int) ($choices['members'][(string) $member['key']] ?? 0),
            'cards'    => (int) $member['cards'],
        );
    }

    foreach ((array) $preview['labels'] as $label) {
        $labels[] = array('key' => (string) $label['key'], 'name' => (string) $label['name'], 'tone' => (string) $label['tone']);
    }

    foreach ((array) ($preview['fields'] ?? array()) as $field) {
        $fields[] = array('key' => (string) $field['key'], 'name' => (string) $field['name'], 'type' => (string) $field['type'], 'on_card' => !empty($field['on_card']));
    }

    return array(
        'id'       => (string) $preview['stage'],
        'file'     => (string) $preview['file'],
        'name'     => (string) $preview['name'],
        'topic'    => (string) $preview['topic'],
        'summary'  => (string) $preview['summary'],
        'cards'    => (int) ($preview['counts']['cards'] ?? 0),
        'archived' => (int) $preview['archived'],
        'columns'  => (int) $columns,
        'lists'    => $lists,
        'members'  => $members,
        'people'   => array_values((array) $preview['people']),
        'labels'   => $labels,
        'fields'   => $fields,
        'warnings' => array_values(array_map('strval', (array) $preview['warnings'])),
    );
}

/**
 * Refuses while the database lacks the board's tables, as the panel does.
 */
function ws_api_board_import_ready()
{
    if (!ws_channel_stages_ready() || !ws_labels_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }
}

/**
 * Removes the stages of this application that were never run, so a client
 * that stages again does not leave every earlier export behind for a day.
 *
 * @param int $app_id
 */
function ws_api_board_import_drop_unrun($app_id)
{
    $directory = ws_note_import_temp_dir();

    if (($directory === '') || ((int) $app_id <= 0)) {
        return;
    }

    foreach ((array) glob($directory . '/ws_board_import_*', GLOB_ONLYDIR) as $dir) {
        if (is_file($dir . '/write.json') || ((string) @file_get_contents($dir . '/app.txt') !== (string) (int) $app_id)) {
            continue;
        }

        // A run that holds the lock is making the channel and has not kept
        // its progress yet: removing its stage now leaves that channel
        // without its cards.
        $lock = ws_api_board_import_lock($dir);

        if ($lock['state'] !== 'held') {
            continue;
        }

        $begun = is_file($dir . '/write.json');

        if (!$begun) {
            ws_board_import_remove($dir);
        }

        ws_api_board_import_unlock($lock);

        // The lock file, where an open file cannot be deleted.
        if (!$begun) {
            ws_board_import_remove($dir);
        }
    }
}

function ws_api_board_imports_create($params)
{
    $viewer = ws_api_viewer();
    ws_api_board_import_ready();

    $text = json_encode($params['board'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($text) || (strlen($text) > ws_board_import_bytes_max())) {
        api_fail(413, 'file_too_large', ws_board_import_error_text('too_large'), 'board');
    }

    $read = ws_board_import_trello_read($text, ws_board_import_tone_names());
    unset($text);

    if (!$read['ok']) {
        api_fail_validation(ws_board_import_error_text($read['error'], $read['count']), 'board');
    }

    $board = $read['board'];
    $people = ws_board_import_people($viewer);
    $people_ids = array();
    $guess = array();

    foreach ($people as $person) {
        $people_ids[] = (int) $person['id'];
    }

    foreach ((array) $board['members'] as $member) {
        $guess[(string) $member['key']] = ws_board_import_member_guess($member, $people);
    }

    $asked = ws_api_board_import_request($board, $params, $people_ids, $guess);

    if (!$asked['ok']) {
        api_fail_validation($asked['error'], $asked['field']);
    }

    $choices = ws_board_import_choices($board, $asked['request'], $people_ids, ws_task_statuses());
    $layout = ws_board_import_columns($board['lists'], $choices['lists'], ws_task_statuses());

    if (!$layout['ok']) {
        api_fail_validation(lang(array('string' => 'These lists make a board of {var:1} columns; a channel takes at most {var:2}, one for each status without a list included. Give more lists the same status, or archive some in Trello and export again.', 'vars' => array($layout['count'], WS_CHANNEL_STAGES_MAX))), 'lists');
    }

    // The checks ws_channel_create() makes on the first run, made now so the
    // client hears of them before anything is staged.
    $name = ws_channel_clean_name((trim((string) ($params['name'] ?? '')) !== '') ? $params['name'] : $board['name']);

    if ($name === '') {
        api_fail_validation(lang('A channel needs a name.'), 'name');
    }

    if (ws_channel_name_taken($name)) {
        api_fail(409, 'name_taken', lang('There is already a channel with this name.'), 'name');
    }

    $department_id = (int) ($params['department_id'] ?? 0);

    if (($department_id > 0) && !ws_department($department_id)) {
        api_fail_validation(lang('That department could not be found.'), 'department_id');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $channel = array(
        'name'          => $name,
        'kind'          => ((string) ($params['kind'] ?? 'public') === 'private') ? 'private' : 'public',
        'topic'         => (string) ($params['topic'] ?? ''),
        'department_id' => $department_id,
        'members'       => ws_api_user_ids($params['channel_members'] ?? array(), 'channel_members'),
        'color'         => ws_palette_place_of($params['color'] ?? ''),
        'icon'          => ws_channel_icon_clean($params['icon'] ?? ''),
    );

    $file = (string) ($params['file'] ?? '');
    $preview = ws_board_import_preview($viewer, array('board' => $board, 'file' => $file), '');

    api_dry_run_stop('created', 'workspace_board_import', array(
        'name'     => $name,
        'cards'    => count(ws_board_import_card_order($board, $choices['archived'])),
        'columns'  => (int) $layout['count'],
        'labels'   => count((array) $board['labels']),
        'fields'   => count((array) $board['fields']),
        'warnings' => count((array) $preview['warnings']),
    ));

    ws_board_import_sweep();
    ws_api_board_import_drop_unrun(ws_api_app_id());

    $token = bin2hex(random_bytes(16));
    $staged = ws_board_import_stage_board($viewer, $board, $file, $token, array(
        'app'     => ws_api_app_id(),
        'request' => array_merge($choices, array('channel' => $channel)),
    ));

    if (!$staged['ok']) {
        api_fail_server($staged['error']);
    }

    @file_put_contents(ws_board_import_stage_dir($token) . '/app.txt', (string) ws_api_app_id());

    $preview['stage'] = $token;

    api_ok(ws_api_board_import_present($preview, $choices, $layout['count']), 201);
}

/**
 * A stage this application made through the API, else 404: the panel's
 * stages and other applications' are not found.
 *
 * @param array  $viewer
 * @param string $id
 * @return array
 */
function ws_api_board_import_or_404($viewer, $id)
{
    $stage = ws_board_import_load($viewer, (string) $id);

    if (!$stage || ((int) ($stage['app'] ?? 0) <= 0) || ((int) $stage['app'] !== ws_api_app_id()) || !is_array($stage['request'] ?? null)) {
        api_fail_not_found(lang('Board import'));
    }

    return $stage;
}

/**
 * The name the first run gives the channel, as ws_board_import_begin()
 * hands it to ws_channel_create(): the one the create call kept, else the
 * board's. Pure.
 *
 * @param array $stage
 * @return string
 */
function ws_api_board_import_channel_name($stage)
{
    $channel = is_array($stage['request']['channel'] ?? null) ? $stage['request']['channel'] : array();
    $name = is_scalar($channel['name'] ?? null) ? trim((string) $channel['name']) : '';

    return ws_channel_clean_name(($name !== '') ? $name : (string) ($stage['board']['name'] ?? ''));
}

/**
 * Takes the run lock of a stage without waiting: one call of an import at a
 * time, as two would each make the channel or write the same card. The
 * stage is looked for again under the lock: the call that wrote the last
 * card, or a newer create of the application, may have removed it since it
 * was read, and its missing progress must not read as an import not begun.
 *
 * @param string $dir the stage's folder
 * @return array state (held, busy, gone), handle (while held)
 */
function ws_api_board_import_lock($dir)
{
    if (((string) $dir === '') || !is_dir($dir)) {
        return array('state' => 'gone', 'handle' => null);
    }

    $lock = @fopen($dir . '/run.lock', 'c');

    if (!$lock) {
        return array('state' => is_dir($dir) ? 'busy' : 'gone', 'handle' => null);
    }

    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);

        return array('state' => 'busy', 'handle' => null);
    }

    if (!is_file($dir . '/stage.json')) {
        ws_api_board_import_unlock(array('handle' => $lock));

        return array('state' => 'gone', 'handle' => null);
    }

    return array('state' => 'held', 'handle' => $lock);
}

/**
 * Lets go of a lock ws_api_board_import_lock() took.
 *
 * @param array $lock
 */
function ws_api_board_import_unlock($lock)
{
    if (is_resource($lock['handle'] ?? null)) {
        flock($lock['handle'], LOCK_UN);
        fclose($lock['handle']);
    }
}

/**
 * How far an import is, as the run answers it. Pure.
 *
 * @param string     $id
 * @param array      $progress
 * @param bool       $done
 * @param array|null $finished ws_board_import_finish(), on the last call
 * @return array
 */
function ws_api_board_import_run_present($id, $progress, $done, $finished)
{
    return array(
        'id'         => (string) $id,
        'channel_id' => (int) $progress['channel_id'],
        'done'       => (bool) $done,
        'next'       => (int) $progress['next'],
        'total'      => count((array) $progress['order']),
        'tasks'      => (int) $progress['tasks'],
        'failed'     => (int) $progress['failed'],
        'comments'   => (int) $progress['comments'],
        'text'       => is_array($finished) ? trim((string) $finished['text'] . ((($finished['away_text'] ?? '') !== '') ? '. ' . $finished['away_text'] : '')) : null,
        'away'       => is_array($finished) ? (int) ($finished['away'] ?? 0) : 0,
        'clashes_url' => (is_array($finished) && (($finished['away_url'] ?? '') !== '')) ? URL_SCHEME . HOSTNAME_SETTING . $finished['away_url'] : null,
    );
}

function ws_api_board_imports_run($params)
{
    $viewer = ws_api_viewer();
    ws_api_board_import_ready();

    $id = (string) $params['id'];
    $stage = ws_api_board_import_or_404($viewer, $id);
    $progress = ws_board_import_progress($stage);

    // The first call makes the channel: a name another channel took since
    // the import was staged is refused here, so a dry run meets it too.
    if (($progress === null) && ws_channel_name_taken(ws_api_board_import_channel_name($stage))) {
        api_fail(409, 'name_taken', lang('There is already a channel with this name.'), 'name');
    }

    api_dry_run_stop($progress === null ? 'created' : 'updated', 'workspace_board_import', array(
        'id'     => $id,
        'begins' => ($progress === null),
        'next'   => ($progress === null) ? 0 : (int) $progress['next'],
        'total'  => ($progress === null) ? count(ws_board_import_card_order($stage['board'], !empty($stage['request']['archived']))) : count((array) $progress['order']),
    ));

    $lock = ws_api_board_import_lock($stage['dir']);

    if ($lock['state'] === 'gone') {
        api_fail_not_found(lang('Board import'));
    }

    if ($lock['state'] !== 'held') {
        api_fail(409, 'import_running', lang('This import is being written by another call. Try again in a moment.'));
    }

    if (function_exists('set_time_limit')) {
        pg_time_limit(60);
    }

    // Read again under the lock: a call that ended a moment ago moved it.
    $progress = ws_board_import_progress($stage);

    $result = ws_api_as_owner(function () use ($viewer, $stage, $progress) {
        if ($progress === null) {
            $begun = ws_board_import_begin($viewer, $stage, $stage['request']);

            if (!$begun['ok']) {
                return array('refused' => $begun);
            }

            $progress = $begun['progress'];
        }

        $batch = ws_board_import_batch($viewer, $stage, $progress);
        $finished = $batch['done'] ? ws_board_import_finish($viewer, $stage, $batch['progress']) : null;

        return array('refused' => null, 'batch' => $batch, 'finished' => $finished);
    });

    ws_api_board_import_unlock($lock);

    if ($result['refused'] !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        ws_api_channel_refused($result['refused']);
    }

    // The lock file may outlive the stage's removal where an open file
    // cannot be deleted.
    if ($result['finished'] !== null) {
        ws_board_import_remove($stage['dir']);
    }

    api_ok(ws_api_board_import_run_present($id, $result['batch']['progress'], $result['batch']['done'], $result['finished']));
}
