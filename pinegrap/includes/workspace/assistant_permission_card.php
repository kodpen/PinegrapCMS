<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the card "Permission needed" under an assistant's answer.
 *
 * A tool of Pinegrap AI, or a route Claude calls, stops when the
 * assistant's application lacks a permission. The stop is kept in the
 * request's work file as `permission` (scopes, app_id, by, state, at; once
 * given also given_by, given_at, again) and the answer carries one card for
 * it, drawn by assets/js/pg_assistant_permission.js in the panel's Assistant
 * column, a talk, a channel's answer and the Studio's Assistant. It names
 * the application, the permission by its Application Access label and what
 * the request wanted.
 *
 * A permission is given only by a person's confirmed press on that card
 * (ws_ai_permission_give()), through the one giver
 * (pg_assistant_permission_give()); the request is then asked again once, in
 * the name of the person who asked it. Neither a tool, a request's words, a
 * page nor an answer gives anything: they can only make the card appear, and
 * only for a permission the application really lacks and its owner may hold.
 * What the person who asked may not do themselves stays a sentence of the
 * answer, never this card.
 *
 * Files only: no table or column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_permission.php');

/** A permission card's id: this and its request's. */
if (!defined('WS_AI_PERMISSION_CARD')) {
    define('WS_AI_PERMISSION_CARD', 'permission:');
}

/* ---------------------------------------------------------------------------
   The stop
   ------------------------------------------------------------------------ */

/**
 * The permissions a tool's own result says the application lacks: its
 * `permission` list, or the refusal the server's tools share ("Pinegrap
 * AI's application lacks the permission products:read, …"). None when the
 * result says the person lacks the right. Pure.
 *
 * @param mixed $result a tool's result
 * @return string[]
 */
function ws_ai_permission_codes($result)
{
    if (!is_array($result) || !isset($result['error']) || ((string) ($result['lacks'] ?? '') === 'person')) {
        return array();
    }

    if (isset($result['permission']) && is_array($result['permission'])) {
        return array_values(array_filter($result['permission'], 'is_string'));
    }

    if (!is_string($result['error'])
        || !preg_match('/^Pinegrap AI\'s application lacks the (?:permission )?([a-z_]+:[a-z_]+(?: and [a-z_]+:[a-z_]+)*)/', $result['error'], $match)) {
        return array();
    }

    return explode(' and ', $match[1]);
}

/**
 * How a request can be asked again: 'message' (a line of a channel or a
 * talk), 'page' (asked in the Studio), 'task', 'note', '' for one that
 * cannot, which keeps no card. An application's agent, an MCP server's tools and a
 * job of the Assist screen are such: an outside server's words never raise a
 * card.
 * Pure.
 *
 * @param array $row ws_ai_requests
 * @return string
 */
function ws_ai_permission_origin($row)
{
    $agent = (string) ($row['agent'] ?? 'claude');

    if (!in_array($agent, array('ai', 'claude'), true) && !preg_match('/^model:[1-9][0-9]{0,9}$/', $agent)) {
        return '';
    }

    foreach (array('mcp_server_id', 'assist_job_id') as $other) {
        if ((int) ($row[$other] ?? 0) > 0) {
            return '';
        }
    }

    foreach (array('note', 'task', 'page') as $place) {
        if ((int) ($row[$place . '_id'] ?? 0) > 0) {
            return $place;
        }
    }

    return (((int) ($row['message_id'] ?? 0) > 0) && ((int) ($row['channel_id'] ?? 0) > 0)) ? 'message' : '';
}

/**
 * The permissions a card may ask for: those the application lacks now, that
 * Application Access offers and the application's owner may hold. A right
 * the owner lacks is a person's right: giving the application the permission
 * would change nothing. Pure.
 *
 * @param string[]      $scopes       asked by the stop
 * @param array         $app          pg_assistant_permission_app()
 * @param array         $facts        pg_assistant_permission_facts()
 * @param string[]|null $owner_scopes api_owner_scopes() of the application's
 *                                    owner, null for an application of none
 * @return string[]
 */
function ws_ai_permission_wanted($scopes, $app, $facts, $owner_scopes)
{
    $out = array();

    foreach (pg_assistant_permission_reduce(array_diff((array) $scopes, (array) $app['scopes'])) as $scope) {
        if (pg_assistant_permission_offered($scope, $facts) && (($owner_scopes === null) || in_array($scope, $owner_scopes, true))) {
            $out[] = $scope;
        }
    }

    return $out;
}

/**
 * The work file's `permission` after a stop: one card a request, several
 * stops of the same application joined in it. One already given stays. Pure.
 *
 * @param mixed    $kept   the file's permission so far
 * @param string[] $scopes ws_ai_permission_wanted()
 * @param int      $app_id
 * @param string   $agent  ai | claude | model:<id>
 * @param int      $now
 * @return array
 */
function ws_ai_permission_merge($kept, $scopes, $app_id, $agent, $now)
{
    if (is_array($kept) && (($kept['state'] ?? '') === 'given')) {
        return $kept;
    }

    $before = (is_array($kept) && ((int) ($kept['app_id'] ?? 0) === (int) $app_id)) ? (array) ($kept['scopes'] ?? array()) : array();

    return array(
        'scopes' => pg_assistant_permission_reduce(array_merge($before, (array) $scopes)),
        'app_id' => (int) $app_id,
        'by'     => (string) $agent,
        'state'  => 'asked',
        'at'     => (int) $now,
    );
}

/**
 * Keeps a stop for the card under the request's answer.
 *
 * @param array    $row    ws_ai_requests
 * @param string[] $scopes the permissions the server found lacking
 * @param string   $by     whose application lacks them, a tag; '' the
 *                         assistant's that was asked
 * @return bool a card will ask for them
 */
function ws_ai_permission_keep($row, $scopes, $by = '')
{
    // A note's card stands in the asker's talk (assistant_task_note.php).
    if (empty($scopes) || (ws_ai_permission_origin($row) === '') || !ws_ai_request_proposes($row, ws_ai_viewer((int) $row['requested_by']))) {
        return false;
    }

    $agent = ($by !== '') ? $by : (string) ($row['agent'] ?? 'claude');
    $app = pg_assistant_permission_app($agent);

    if (!$app) {
        return false;
    }

    $owner = ((int) $app['owner_user_id'] > 0) ? pg_assistant_permission_person_scopes((int) $app['owner_user_id']) : null;
    $wanted = ws_ai_permission_wanted($scopes, $app, pg_assistant_permission_facts(), $owner);

    if (!$wanted) {
        return false;
    }

    return ws_talk_work_file_change((int) $row['id'], function ($file) use ($wanted, $app, $agent) {
        $file['permission'] = ws_ai_permission_merge($file['permission'] ?? null, $wanted, (int) $app['id'], $agent, time());

        return $file;
    });
}

/**
 * What the assistant is told once a card asks for the permission. Pure.
 *
 * @param bool $note asked in a note, whose card stands in the asker's talk
 * @return string
 */
function ws_ai_permission_note($note = false)
{
    return 'A card ' . ($note ? 'in the talk of the person who asked' : 'under your answer') . ' asks a person for this permission and asks the request again once it is given: say in one sentence that the permission is missing and the card asks for it, and name no settings screen.';
}

/**
 * The one place each tool call of Pinegrap AI and a model assistant passes
 * (ws_ai_permission_tool_run()): a stop for a permission of its application
 * is kept for the card, and the assistant is told of the card.
 *
 * @param array  $row    ws_ai_requests
 * @param mixed  $result the tool's result
 * @param string $by     the assistant whose application lacks it, '' for the
 *                       one that was asked
 * @return mixed the result
 */
function ws_ai_permission_stop($row, $result, $by = '')
{
    $scopes = ws_ai_permission_codes($result);

    if ($scopes && ws_ai_permission_keep($row, $scopes, $by)) {
        $result['card'] = ws_ai_permission_note(ws_ai_permission_origin($row) === 'note');
    }

    // Its own application lacks it: a model assistant is told of itself. The
    // codes were read off the shared sentence above.
    $running = ($by === '') ? ws_model_running() : null;

    if ($running && is_array($result) && is_string($result['error'] ?? null)) {
        $result['error'] = ws_model_own_words($result['error'], (string) $running['name']);
    }

    return $result;
}

/**
 * The same for Claude, whose tools are the API's routes: a call its
 * application is refused (api_fail_scope()) belongs to the request the
 * routine is working on. With none or several at work nobody can say whose
 * call it was, and no card is kept.
 *
 * @param string $scope
 * @return bool a card will ask for it
 */
function ws_ai_permission_claude_stop($scope)
{
    $row = ws_ai_permission_claude_row();

    return $row && ws_ai_permission_keep($row, array((string) $scope));
}

/**
 * The request Claude's routine is working on, null when the call is not
 * Claude's or it cannot be told which one.
 *
 * @return array|null ws_ai_requests
 */
function ws_ai_permission_claude_row()
{
    if (!function_exists('ws_api_is_claude')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');
    }

    if (!ws_api_is_claude()) {
        return null;
    }

    $own = (function_exists('ws_claude_sessions_ready') && ws_claude_sessions_ready()) ? ' AND claimed_device_id = 0' : '';
    $rows = (array) db_items("SELECT * FROM ws_ai_requests WHERE status = 'running'" . ws_ai_agent_where('claude') . $own . " ORDER BY id LIMIT 2");

    return (count($rows) === 1) ? $rows[0] : null;
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

/**
 * Where a kept permission stands now: '' while it can be given, else why
 * not. Pure.
 *
 *   given      given by this card
 *   other_app  the assistant works through another application now, or none
 *   off        the application is switched off
 *   held       the application was given it elsewhere meanwhile
 *
 * @param array      $kept the work file's permission
 * @param array|null $app  pg_assistant_permission_app()
 * @return string
 */
function ws_ai_permission_state($kept, $app)
{
    if (($kept['state'] ?? '') === 'given') {
        return 'given';
    }

    if (!is_array($app) || ((int) $app['id'] !== (int) ($kept['app_id'] ?? 0))) {
        return 'other_app';
    }

    if ((string) $app['status'] !== 'active') {
        return 'off';
    }

    return array_diff((array) ($kept['scopes'] ?? array()), (array) $app['scopes']) ? '' : 'held';
}

/**
 * The sentence of a state a permission cannot be given in. Pure but for
 * lang().
 *
 * @param string $state ws_ai_permission_state()
 * @param array  $kept
 * @return string
 */
function ws_ai_permission_sentence($state, $kept = array())
{
    switch ($state) {
        case 'given':
            if (((int) ($kept['again'] ?? 0) > 0) && !empty($kept['note'])) {
                return lang('The permission was given and the request was asked again. Open the note for its answer.');
            }

            return ((int) ($kept['again'] ?? 0) > 0)
                ? lang('The permission was given and the request was asked again.')
                : lang('The permission was given. Write the request again.');
        case 'other_app':
            return lang('Another application is chosen for this assistant now.');
        case 'off':
            return lang('This application is switched off in Application Access.');
        case 'held':
            return lang('The application has this permission now. Write the request again.');
    }

    return '';
}

/**
 * What the request wanted, in one sentence made of the permission alone.
 *
 * @param string[] $scopes
 * @param array    $groups api_scope_groups()
 * @return string
 */
function ws_ai_permission_want($scopes, $groups)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('missing_permission');

    $read = true;

    foreach ((array) $scopes as $scope) {
        $label = api_missing_label($groups, $scope);
        $read = $read && $label && ($label['half'] === 'read');
    }

    $names = implode(', ', pg_assistant_permission_labels($scopes, $groups, 'group'));

    return $read
        ? lang(array('string' => 'The request wanted to read: {var:1}.', 'vars' => array($names)))
        : lang(array('string' => 'The request wanted to change: {var:1}.', 'vars' => array($names)));
}

/**
 * The question before the permission is given: whose application gets it.
 * Pure but for lang().
 *
 * @param string $by        the assistant whose application lacks it
 * @param string $assistant a model assistant's name
 * @return string
 */
function ws_ai_permission_question($by, $assistant)
{
    if (strpos($by, 'model:') === 0) {
        return ($assistant !== '')
            ? lang(array('string' => 'Give {var:1}\'s application this permission?', 'vars' => $assistant))
            : lang('Give this application the permission?');
    }

    return ($by === 'claude') ? lang('Give Claude\'s application this permission?') : lang('Give Pinegrap AI\'s application this permission?');
}

/**
 * A request's card as a person sees it. Pure but for lang().
 *
 * @param int        $request_id
 * @param mixed      $kept     the work file's permission
 * @param array|null $app      pg_assistant_permission_app()
 * @param array      $groups   api_scope_groups()
 * @param bool       $may_give pg_assistant_permission_can()
 * @param string     $assistant the name of the model assistant that asked,
 *                             '' for Pinegrap AI and Claude
 * @return array|null id, state (ask, admin, given, closed), title, app,
 *                    permission, want, line, words
 */
function ws_ai_permission_card($request_id, $kept, $app, $groups, $may_give, $assistant = '')
{
    if (!is_array($kept) || empty($kept['scopes'])) {
        return null;
    }

    $state = ws_ai_permission_state($kept, $app);
    $line = ($state === '') ? ($may_give ? '' : lang('An administrator gives this permission in Application Access.')) : ws_ai_permission_sentence($state, $kept);
    $permission = implode(', ', pg_assistant_permission_labels($kept['scopes'], $groups));
    // The application the stop was met on; another one's name says nothing
    // about it.
    $name = (is_array($app) && ((int) $app['id'] === (int) ($kept['app_id'] ?? 0))) ? (string) $app['name'] : '';

    return array(
        'id'         => WS_AI_PERMISSION_CARD . (int) $request_id,
        'state'      => ($state === '') ? ($may_give ? 'ask' : 'admin') : (($state === 'given') ? 'given' : 'closed'),
        'title'      => lang('Permission needed'),
        'app'        => $name,
        'permission' => $permission,
        'want'       => ws_ai_permission_want($kept['scopes'], $groups),
        'line'       => $line . ((($state === 'given') && !empty($kept['given_at'])) ? ' · ' . ws_time_label((int) $kept['given_at']) : ''),
        'words'      => array(
            'app'        => lang('Application'),
            'permission' => lang('Permission'),
            'give'       => lang('Give the permission'),
            'question'   => ws_ai_permission_question((string) ($kept['by'] ?? ''), $assistant),
            'failed'     => lang('The permission could not be given.'),
            'open'       => lang('Show the card'),
        ),
    );
}

/**
 * A request's card for a viewer, from its work file.
 *
 * @param int   $request_id
 * @param array $file   ws_talk_work_file()
 * @param array $viewer id, role
 * @return array|null
 */
function ws_ai_permission_card_of($request_id, $file, $viewer)
{
    $kept = $file['permission'] ?? null;

    if (!is_array($kept) || empty($kept['scopes'])) {
        return null;
    }

    $facts = pg_assistant_permission_facts();
    $by = (string) ($kept['by'] ?? '');
    $app = pg_assistant_permission_app($by);
    $may = (ws_ai_permission_state($kept, $app) === '') && pg_assistant_permission_can($viewer, $app, $kept['scopes']);

    return ws_ai_permission_card($request_id, $kept, $app, $facts['groups'], $may, (strpos($by, 'model:') === 0) ? pg_assistant_permission_name($by) : '');
}

/**
 * A request's card for a person who may see it: the Studio's list shows a
 * page's requests, other people's too.
 *
 * @param array      $row    ws_ai_requests
 * @param array|null $viewer
 * @return array|null
 */
function ws_ai_permission_card_seen($row, $viewer)
{
    $id = (int) $row['id'];

    if (!is_array($viewer) || !is_file(ws_talk_work_path($id))
        || !ws_ai_permission_visible($viewer, $row, ((int) $row['channel_id'] > 0) ? ws_channel((int) $row['channel_id']) : null)) {
        return null;
    }

    return ws_ai_permission_card_of($id, ws_talk_work_file($id), $viewer);
}

/**
 * The cards of a channel's messages, by the answer they stand under.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => card
 */
function ws_ai_permission_map($viewer, $message_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $message_ids)));
    $out = array();

    if (!$ids || !ws_claude_schema_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT id, reply_message_id FROM ws_ai_requests WHERE reply_message_id IN (" . implode(',', $ids) . ") ORDER BY id") as $row) {
        $card = is_file(ws_talk_work_path((int) $row['id'])) ? ws_ai_permission_card_of((int) $row['id'], ws_talk_work_file((int) $row['id']), $viewer) : null;

        if ($card) {
            $out[(int) $row['reply_message_id']] = $card;
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The press
   ------------------------------------------------------------------------ */

/**
 * The request a card's id names. Pure.
 *
 * @param mixed $card_id "permission:12"
 * @return int 0 for none
 */
function ws_ai_permission_of($card_id)
{
    return (is_string($card_id) && preg_match('/^' . preg_quote(WS_AI_PERMISSION_CARD, '/') . '([1-9][0-9]{0,9})$/', $card_id, $match)) ? (int) $match[1] : 0;
}

/**
 * Whether a person may see a request's card: a reader of its channel (a
 * talk has one), whoever may see its task, or, asked in the Studio or in a
 * note, the person who asked it.
 *
 * @param array      $viewer
 * @param array      $row
 * @param array|null $channel ws_channel()
 * @return bool
 */
function ws_ai_permission_visible($viewer, $row, $channel)
{
    if ((int) ($row['task_id'] ?? 0) > 0) {
        return (bool) ws_can_see_task($viewer, ws_task((int) $row['task_id']));
    }

    return ((int) $row['channel_id'] > 0)
        ? (is_array($channel) && ws_can_read_channel($viewer, $channel))
        : ((int) $row['requested_by'] === (int) $viewer['id']);
}

/**
 * Why a press gives nothing, '' when it may go on to the giver. Pure but
 * for lang().
 *
 * @param array      $row     ws_ai_requests
 * @param mixed      $kept    the work file's permission, read under the lock
 * @param array|null $app     pg_assistant_permission_app()
 * @param string     $message ws_agent_request_message_check(): the refusal of
 *                            a line deleted or of an earlier conversation
 * @return string
 */
function ws_ai_permission_press_refusal($row, $kept, $app, $message)
{
    if (!is_array($kept) || empty($kept['scopes'])) {
        return lang('The card could not be found.');
    }

    $state = ws_ai_permission_state($kept, $app);

    if ($state === 'given') {
        return ws_ai_permission_sentence($state, $kept);
    }

    if ((string) $message !== '') {
        return (string) $message;
    }

    if (in_array((string) ($row['status'] ?? ''), array('queued', 'sent', 'running'), true)) {
        return lang('The assistant is still working on this request.');
    }

    return ws_ai_permission_sentence($state, $kept);
}

/**
 * "Give the permission" on a card, confirmed: the application is given what
 * the card names and the request is asked again once. Everything the card
 * showed is read again here. The caller has checked the token.
 *
 * @param array $user    validate_user()
 * @param mixed $card_id "permission:12"
 * @return array ok, error, card (as it stands after)
 */
function ws_ai_permission_give($user, $card_id)
{
    $fail = function ($error, $card = null) {
        return array('ok' => false, 'error' => $error, 'card' => $card);
    };

    $id = ws_ai_permission_of($card_id);
    $viewer = ws_viewer($user);
    $row = (($id > 0) && ws_claude_schema_ready()) ? db_item("SELECT * FROM ws_ai_requests WHERE id = '" . $id . "'") : null;

    if (!is_array($row) || (ws_ai_permission_origin($row) === '')
        || !ws_ai_permission_visible($viewer, $row, ((int) $row['channel_id'] > 0) ? ws_channel((int) $row['channel_id']) : null)) {
        return $fail(lang('The card could not be found.'));
    }

    $lock = 'pg_assistant_permission_' . $id;

    // Two presses at once: the second one reads what the first one gave.
    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('The permission could not be given.'));
    }

    try {
        $kept = ws_talk_work_file($id)['permission'] ?? null;
        $app = is_array($kept) ? pg_assistant_permission_app((string) ($kept['by'] ?? '')) : null;
        $refused = ws_ai_permission_press_refusal($row, $kept, $app, ws_agent_request_message_check($row));

        if ($refused !== '') {
            return $fail($refused, is_array($kept) ? ws_ai_permission_card_of($id, array('permission' => $kept), $viewer) : null);
        }

        // A right the application's owner lost meanwhile: the permission
        // would change nothing.
        $owner = ((int) $app['owner_user_id'] > 0) ? pg_assistant_permission_person_scopes((int) $app['owner_user_id']) : null;
        $lacking = pg_assistant_permission_reduce(array_diff($kept['scopes'], $app['scopes']));

        if (array_diff($lacking, ws_ai_permission_wanted($kept['scopes'], $app, pg_assistant_permission_facts(), $owner))) {
            return $fail(lang('Application Access does not offer this permission.'));
        }

        $given = pg_assistant_permission_give($user, (string) $kept['by'], $kept['scopes'], (int) $kept['app_id']);

        if (!$given['ok']) {
            return $fail($given['error']);
        }

        // Given elsewhere between the reading and the writing.
        if (!$given['given']) {
            return $fail(ws_ai_permission_sentence('held'), ws_ai_permission_card_of($id, array('permission' => $kept), $viewer));
        }

        $kept['state'] = 'given';
        $kept['given_by'] = (int) $viewer['id'];
        $kept['given_at'] = time();
        $kept['again'] = ws_ai_permission_ask_again($row);
        // A note's answer is written by the screen that has it open.
        $kept['note'] = (ws_ai_permission_origin($row) === 'note');

        ws_talk_work_file_change($id, function ($file) use ($kept) {
            $file['permission'] = $kept;

            return $file;
        });

        return array('ok' => true, 'error' => '', 'card' => ws_ai_permission_card_of($id, array('permission' => $kept), $viewer));
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Whether the assistant that asked can be asked again now: that one alone,
 * never another in its place.
 *
 * @param string $agent ai | claude | model:<id>
 * @return bool
 */
function ws_ai_permission_agent_ready($agent)
{
    if (strpos($agent, 'model:') === 0) {
        $model = pg_assistant_permission_model($agent);

        return $model && (ws_model_agent_missing($model) === '');
    }

    return ($agent === 'claude') ? ws_claude_ready() : (($agent === 'ai') && ws_ai_ready());
}

/**
 * Whether that assistant may be asked in the channel.
 *
 * @param string $agent   ai | claude | model:<id>
 * @param array  $channel ws_channel()
 * @return bool
 */
function ws_ai_permission_agent_allowed($agent, $channel)
{
    if (strpos($agent, 'model:') === 0) {
        $model = pg_assistant_permission_model($agent);

        return $model && ws_model_channel_allowed($model, $channel);
    }

    return ($agent === 'claude') ? ws_claude_channel_allowed($channel) : (($agent === 'ai') && ws_ai_channel_allowed($channel));
}

/**
 * How a line was asked goes with the request asked again: the open canvas,
 * the person's plans, "Think deeply" (ws_talk_questions_carried()).
 *
 * @param array $row ws_ai_requests, the first one
 * @param int   $id  the one asked again
 * @return void
 */
function ws_ai_permission_carry($row, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');

    $with = ws_talk_questions_carried(ws_talk_work_file((int) $row['id']));

    if ($with) {
        ws_talk_work_file_change($id, function ($work) use ($with) {
            return array_merge($work, $with);
        });
    }
}

/**
 * Asks a request again as it was asked, in the name of the person who asked
 * it, where that person may still ask it there.
 *
 * @param array $row ws_ai_requests
 * @return int the new request, 0 when it could not be asked
 */
function ws_ai_permission_ask_again($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $agent = (string) ($row['agent'] ?? 'claude');
    $origin = ws_ai_permission_origin($row);
    $asker = ws_ai_viewer((int) $row['requested_by']);
    $channel = ((int) $row['channel_id'] > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!$asker || !ws_user_may_use_assistants($asker) || !ws_ai_permission_agent_ready($agent)) {
        return 0;
    }

    if ($origin === 'page') {
        if (!ws_design_ai() || empty(pg_design_ai_editor_config($asker)['enabled']) || !pg_design_ai_page((int) $row['page_id'])) {
            return 0;
        }
    } elseif ($origin === 'task') {
        // One run at a time: one begun meanwhile is told of nothing here.
        $task = ws_task((int) $row['task_id']);

        if (!$task || !ws_task_delegation_run_check($asker, $task, $agent)['ok']) {
            return 0;
        }
    } elseif ($origin === 'note') {
        $note = ws_note_for($asker, (int) $row['note_id'], 'edit');

        if (!$note || ws_note_locked_by_owner($note)) {
            return 0;
        }
    } elseif (!$channel || !ws_can_post_channel($asker, $channel)
        || !ws_ai_permission_agent_allowed($agent, $channel)) {
        return 0;
    }

    // Asked again by hand meanwhile: that one runs, not a second one.
    $waiting = ((int) $row['message_id'] > 0) ? (int) db_value("SELECT id FROM ws_ai_requests WHERE message_id = '" . (int) $row['message_id'] . "'"
        . ws_ai_agent_where($agent) . " AND note_id = 0 AND status IN ('queued', 'sent', 'running') ORDER BY id DESC LIMIT 1") : 0;

    if ($waiting > 0) {
        return $waiting;
    }

    if ($origin === 'note') {
        $waiting = (int) db_value("SELECT id FROM ws_ai_requests WHERE note_id = '" . (int) $row['note_id'] . "' AND note_text = '" . e($row['note_text']) . "'"
            . ws_ai_agent_where($agent) . " AND status IN ('queued', 'sent', 'running') ORDER BY id DESC LIMIT 1");

        if ($waiting > 0) {
            return $waiting;
        }
    }

    $values = array(
        'channel_id'   => (int) $row['channel_id'],
        'message_id'   => (int) $row['message_id'],
        'requested_by' => (int) $row['requested_by'],
        'status'       => 'queued',
        'created_at'   => time(),
    );

    foreach (array('agent', 'note_id', 'task_id', 'note_text', 'page_id', 'node_id', 'design_base') as $column) {
        if (isset($row[$column])) {
            $values[$column] = (string) $row[$column];
        }
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    $done = db("INSERT INTO ws_ai_requests (" . implode(', ', array_keys($values)) . $pv_column . ")
        VALUES ('" . implode("', '", array_map('e', $values)) . "'" . $pv_value . ")");
    $id = ($done === false) ? 0 : (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return 0;
    }

    // What the Studio's request was asked with goes along.
    if ($origin === 'page') {
        $with = array_filter(array_intersect_key(pg_design_ai_work_read((int) $row['id']), array('attachments' => 1, 'fix' => 1)));

        if ($with) {
            pg_design_ai_work_change($id, function ($work) use ($with) {
                return array_merge($work, $with);
            });
        }
    }

    ws_ai_permission_carry($row, $id);

    if ((int) $row['message_id'] > 0) {
        ws_message_touch((int) $row['message_id']);
    }

    // Claude's routine is started now; Pinegrap AI and a model assistant are
    // carried on by the screen that waits for them.
    if ($agent === 'claude') {
        ws_claude_dispatch();
    }

    return $id;
}
