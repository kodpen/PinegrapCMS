<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's Assistant: a column at the right edge of every panel screen
 * that shows the person's own talk with an assistant. From 1200 px it is
 * docked and the page narrows by its width; from 768 px it lies over the
 * page's right edge; below that it covers the screen. Whether it is open is
 * kept for the person's session (api.php assistant_panel_state), so
 * output_header() prints it open or shut and the next screen does not slide
 * it in again.
 *
 * The column's frame is printed here; its talk and writing box are drawn by
 * assets/js/pg_assistant_talk.js from the answers of the api.php actions
 * assistant_talk_open, _send, _sync and _stop (includes/panel/assistant.php),
 * which read the talk only through the talk module
 * (includes/workspace/assistant_talk*.php). A screen load runs no query for
 * it: the gate reads the rights, the config row and the user row the header
 * already holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The Context row, the ring, the commands and New conversation's mark.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel_context.php');

/**
 * How long a column that was open counts as open for the process that
 * writes an assistant's answer, in seconds: an open column refreshes its
 * stamp on every reading of the talk, at most 10 s apart while a request
 * runs (pg_assistant_talk.js); a tab closed without shutting it stops
 * refreshing and counts as shut after this.
 */
if (!defined('PG_ASSISTANT_PANEL_OPEN_TTL')) {
    define('PG_ASSISTANT_PANEL_OPEN_TTL', 60);
}

/**
 * Is the column drawn? Where the top bar's button is drawn
 * (pg_panel_ask_shown()) for a person who may use the assistants
 * (ws_user_may_use_assistants(), answered off the user row validate_user()
 * loaded, with no query), once the talk's schema step has run
 * (ws_talk_ready()): before it there is no talk to show, and nothing more
 * is asked.
 *
 * @param bool  $button pg_panel_ask_shown() said yes
 * @param array $user   validate_user()
 * @return bool
 */
function pg_assistant_panel_shown($button, $user)
{
    // The row itself, not its id: it carries use_assistants, read with no query.
    return $button && is_array($user) && ws_talk_ready() && ws_user_may_use_assistants($user);
}

/**
 * Is the column open for this session?
 *
 * @return bool
 */
function pg_assistant_panel_is_open()
{
    return !empty($_SESSION['pg_assistant_panel_open']);
}

/**
 * Keeps the column open or shut for this session.
 *
 * @param bool $open
 * @return void
 */
function pg_assistant_panel_keep($open)
{
    $_SESSION['pg_assistant_panel_open'] = $open ? 1 : 0;
}

/**
 * The file that says a person's column is open, for the process that
 * writes an assistant's answer and cannot read their session: one a
 * person, beside the site's other stamps in data/temp. No table or column.
 *
 * @param int $user_id
 * @return string '' for no person
 */
function pg_assistant_panel_store($user_id)
{
    return ((int) $user_id > 0) ? PG_FUNCTIONS_DIR . '/data/temp/assistant_open_' . (int) $user_id : '';
}

/**
 * Writes the person's column open (stamped now) or shut (the stamp taken
 * away). Called by assistant_panel_state and refreshed by every reading of
 * an open column (open, send, sync).
 *
 * @param int  $user_id
 * @param bool $open
 * @return void
 */
function pg_assistant_panel_mark($user_id, $open)
{
    $file = pg_assistant_panel_store($user_id);

    if (($file === '') || !is_dir(dirname($file))) {
        return;
    }

    if ($open) {
        @file_put_contents($file, (string) time(), LOCK_EX);
    } elseif (is_file($file)) {
        @unlink($file);
    }

    clearstatcache(true, $file);
}

/**
 * Does a stamp say the column is open now: written, not in the future and
 * refreshed within PG_ASSISTANT_PANEL_OPEN_TTL. Pure.
 *
 * @param int $stamp the time written, 0 for none
 * @param int $now
 * @return bool
 */
function pg_assistant_panel_fresh($stamp, $now)
{
    $stamp = (int) $stamp;

    return ($stamp > 0) && ($stamp <= (int) $now + 5) && (((int) $now - $stamp) <= PG_ASSISTANT_PANEL_OPEN_TTL);
}

/**
 * Is the person's column open now, as its stamp says (one file read, no
 * query)?
 *
 * @param int $user_id
 * @return bool
 */
function pg_assistant_panel_open_for($user_id)
{
    $file = pg_assistant_panel_store($user_id);

    if (($file === '') || !is_file($file)) {
        return false;
    }

    return pg_assistant_panel_fresh((int) @file_get_contents($file), time());
}

/**
 * The body's class while the column is open, '' while shut: the page
 * narrows by the column's width from 1200 px (backend.src.css). Pure.
 *
 * @param bool $open
 * @return string with its leading space
 */
function pg_assistant_panel_body_class($open)
{
    return $open ? ' pg-assistant-open' : '';
}

/**
 * The panel screen the column stands on, as its file name: the place a
 * line is asked from, checked again on the server when it is sent
 * (ws_talk_place_for()). Pure.
 *
 * @param string $script $_SERVER['SCRIPT_NAME']
 * @return string '' when it is not a screen's file
 */
function pg_assistant_panel_screen($script)
{
    $file = basename((string) $script);

    return preg_match('/^[a-z0-9_]+\.php$/', $file) ? $file : '';
}

/**
 * The place a line is sent from: the dashboard's Assistant card and the
 * Workspace's talk (which names no screen or record) say so; every other
 * sender is the column on a panel screen. Pure.
 *
 * @param mixed $asked the request's place
 * @return string dashboard | workspace | panel
 */
function pg_assistant_panel_place($asked)
{
    return in_array($asked, array('dashboard', 'workspace'), true) ? $asked : 'panel';
}

/**
 * The column's frame, printed by output_header() after the top bar: the
 * head (a back arrow on a phone, the title, "Open in Workspace", the place
 * of "More", Close), the Context row, the about line, the talk with its reading line until
 * assistant_talk_open answers, and the foot the writing box is drawn in.
 *
 * @param bool   $open   open for this session
 * @param string $screen pg_assistant_panel_screen()
 * @return string HTML
 */
function pg_assistant_panel_column($open, $screen)
{
    $close = h(lang('Close'));
    $back = h(lang('Back'));
    $workspace = h(lang('Open in Workspace'));

    return '
        <aside class="pg-assistant pg-print-none" id="assistant_panel" aria-labelledby="pg_assistant_title" data-pg-assistant-screen="' . h($screen) . '" data-pg-assistant-failed="' . h(lang('An error occurred.')) . '"' . ($open ? '' : ' hidden') . '>
            <div class="pg-assistant-head">
                <button type="button" class="pg-icon-button pg-icon-button-sm pg-assistant-back no-popover" aria-label="' . $back . '" title="' . $back . '"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
                <h2 class="pg-title-status pg-assistant-title" id="pg_assistant_title">' . h(lang('Assistant')) . '</h2>
                <a class="pg-icon-button pg-icon-button-sm no-popover" href="workspace.php?assistant=" data-pg-assistant-workspace aria-label="' . $workspace . '" title="' . $workspace . '"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                <span class="pg-assistant-more"></span>
                <button type="button" class="pg-icon-button pg-icon-button-sm pg-assistant-close no-popover" aria-label="' . $close . '" title="' . $close . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="pg-assistant-context" hidden></div>
            <div class="pg-assistant-about" hidden></div>
            <div class="pg-assistant-talk">
                <p class="pg-text-meta pg-assistant-loading" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>' . h(lang('Loading...')) . '</span></p>
            </div>
            <div class="pg-assistant-foot" hidden></div>
        </aside>';
}

/**
 * The top bar's button on the Workspace screen, where no column is drawn:
 * it opens the person's talk with the first assistant as a conversation
 * there (workspace.php?assistant=, assistant_talk_side.php); the screen's
 * script answers its click in place.
 *
 * @return string HTML
 */
function pg_assistant_panel_workspace_button()
{
    $label = h(lang('Ask the assistant'));

    return '
                <ul class="navbar-nav pg-ask-nav">
                    <li class="nav-item no-popover" title="' . $label . '">
                        <a id="ask_toggle" class="nav-link nav-link-sm no-popover" href="workspace.php?assistant=" data-pg-assistant-workspace>
                            <span class="visually-hidden">' . $label . '</span>
                            <span class="bi bi-stars" aria-hidden="true"></span>
                        </a>
                    </li>
                </ul>';
}

/**
 * The assistants a person may talk with from the panel, in the order the
 * picker will offer them: Pinegrap AI, then Claude, each switched on with
 * its application. Pure.
 *
 * @param array $assistants ws_assistants()
 * @return array[] key, name, avatar
 */
function pg_assistant_panel_assistants($assistants)
{
    $out = array();

    foreach (array('ai', 'claude') as $key) {
        if (isset($assistants[$key])) {
            $out[] = array(
                'key'    => $key,
                'name'   => ws_talk_assistant_name($key),
                'avatar' => (string) ($assistants[$key]['avatar'] ?? ''),
            );
        }
    }

    return $out;
}

/**
 * The words the column draws, translated on the server. Pure but for
 * lang().
 *
 * @return array
 */
function pg_assistant_panel_words()
{
    return array(
        'field'      => lang('Ask the assistant'),
        'send'       => lang('Send'),
        'stop'       => lang('Stop'),
        'hint'       => lang('Only you see this · type / for commands'),
        // Not "About", whose Turkish is a site's "About us".
        'about'      => lang('Asking about'),
        'remove'     => lang('Remove'),
        'earlier'    => lang('Show earlier'),
        'empty'      => lang('What shall we look at?'),
        'empty_line' => lang('Ask about this screen, a record or your site. Only you see the talk; it goes on in the panel, the Studio, the Artifact Canvas and the Workspace.'),
        'working'    => lang('Working…'),
        'late'       => lang('No answer yet. It will be here when it comes.'),
        'failed'     => lang('That could not be sent. Please try again.'),
        'again'      => lang('Try again'),
        'none'       => lang('No assistant is switched on.'),
        // A run of lines asked in another place, folded: "Studio · Home
        // page · 6 lines"; {n} is the count.
        'fold_one'   => lang('1 line'),
        'fold'       => lang(array('string' => '{var:1} lines', 'vars' => '{n}')),
        'add_file'   => lang('Add a file'),
        'too_large'  => lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor(pg_assistant_panel_upload_max() / 1048576))),
        // Under an answer (pg_assistant_cards.js): its work list folded into
        // "3 steps", a proposal's card and Compare's dialog; {n} is a count.
        'steps_one'     => lang('1 step'),
        'steps'         => lang(array('string' => '{var:1} steps', 'vars' => '{n}')),
        'apply'         => lang('Apply'),
        'compare'       => lang('Compare'),
        'dismiss'       => lang('Dismiss'),
        'undo'          => lang('Undo'),
        'more_one'      => lang('1 more'),
        'more'          => lang(array('string' => '{var:1} more', 'vars' => '{n}')),
        'compare_title' => lang('Before and after'),
        'field_name'    => lang('Field'),
        'before'        => lang('Before'),
        'after'         => lang('After'),
        'nothing'       => lang('Empty'),
        'close'         => lang('Close'),
        // The picker: {t} is the time of the talk's newest line.
        'pick'          => lang('Choose the assistant'),
        'last'          => lang(array('string' => 'Last line {var:1}', 'vars' => '{t}')),
    );
}

/**
 * The largest file "+" sends, in bytes: the Workspace's upload limit
 * (ws_upload_form_max_bytes()), 0 where it is not known.
 *
 * @return int
 */
function pg_assistant_panel_upload_max()
{
    return function_exists('ws_upload_form_max_bytes') ? (int) ws_upload_form_max_bytes() : 0;
}

/**
 * What the about line shows of the screen: the record it named, resolved
 * for the asker, or else the list or report it shows; null for neither,
 * or when the person may not open it (pg_panel_ask_about(),
 * pg_panel_ask_view_about()).
 *
 * @param array  $user   validate_user()
 * @param array  $viewer ws_viewer()
 * @param string $kind   the record's kind, '' for none
 * @param int    $id     its id
 * @param string $source the list's or report's source, '' for none
 * @return array|null kind, id, label, icon (a record) or view, icon (a list)
 */
function pg_assistant_panel_about($user, $viewer, $kind, $id, $source)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');

    $pair = pg_panel_ask_subject_of($kind, $id);

    if ($pair) {
        $types = ws_ref_types($viewer);
        $resolved = isset($types[$pair['kind']])
            ? ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => $pair['kind'], 'id' => $pair['id'])))
            : array();
        $about = pg_panel_ask_about($types, $pair['kind'], $pair['id'], $resolved);

        return $about ? array('kind' => $about['kind'], 'id' => $about['id'], 'label' => $about['label'], 'icon' => $about['icon']) : null;
    }

    if (pg_panel_ask_view_source_of($source) === '') {
        return null;
    }

    $view = pg_panel_ask_view_about($source, ws_ref_types($viewer), pg_panel_ask_owner_scopes($user), pg_panel_ask_erp_on());

    return $view ? array('view' => true, 'icon' => $view['icon']) : null;
}

/**
 * The assistant a request names, or the first the person may talk with;
 * '' when there is none. Pure.
 *
 * @param array[] $assistants pg_assistant_panel_assistants()
 * @param mixed   $asked      the request's assistant
 * @return string
 */
function pg_assistant_panel_pick($assistants, $asked)
{
    foreach ((array) $assistants as $assistant) {
        if ($assistant['key'] === $asked) {
            return $asked;
        }
    }

    return (string) ($assistants[0]['key'] ?? '');
}

/**
 * assistant_talk_open: what the column draws when it opens on a screen, or
 * when "Show earlier" is pressed (before_id): the assistants, the newest
 * lines of the person's talk (none before its first line: nothing is made
 * until then), whether a request of it is open, the about line and the
 * words.
 *
 * @param array $user    validate_user()
 * With past, the lines of the conversations before the last New
 * conversation (the fold above its mark row), before_id paging them.
 *
 * @param array $user    validate_user()
 * @param array $request kind, id, view (the screen's source), assistant, before_id, past
 * @return array a respond() answer
 */
function pg_assistant_talk_open($user, $request)
{
    $viewer = ws_viewer($user);
    $assistants = pg_assistant_panel_assistants(ws_assistants());
    $data = array('words' => pg_assistant_panel_words() + pg_assistant_panel_context_words(), 'assistants' => $assistants);
    $key = pg_assistant_panel_pick($assistants, $request['assistant'] ?? pg_assistant_panel_chosen());

    if ($key === '') {
        return array('status' => 'success', 'data' => $data);
    }

    $refused = ws_talk_open_refusal(ws_talk_ready(), $key, !empty($viewer['member']), ws_user_may_use_assistants((int) $viewer['id']), ws_talk_assistant_on($key));

    if ($refused !== '') {
        return array('status' => 'error', 'message' => $refused);
    }

    $talk = ws_talk_find($viewer, $key);

    if (!empty($request['past'])) {
        $past = $talk ? ws_talk_past_page($viewer, $talk, max(0, (int) ($request['before_id'] ?? 0))) : array('lines' => array(), 'earlier' => false);

        return array('status' => 'success', 'data' => array('assistant' => $key, 'lines' => $past['lines'], 'earlier' => $past['earlier']));
    }

    $page = $talk ? ws_talk_page($viewer, $talk, max(0, (int) ($request['before_id'] ?? 0))) : array('lines' => array(), 'earlier' => false);

    $data['assistant'] = $key;
    // The talk's row, 0 before its first line: the Workspace's head menu
    // asks New conversation of it.
    $data['channel_id'] = $talk ? (int) $talk['id'] : 0;
    $data['lines'] = $page['lines'];
    $data['earlier'] = $page['earlier'];
    $open = $talk ? ws_talk_open_requests($viewer, $talk) : array();
    $data['running'] = (count($open) > 0);
    $data['work'] = ws_talk_work_running($open);
    $data['assistants'] = pg_assistant_panel_lasts($viewer, $assistants);

    // Shown, the talk is read: the Workspace row's unread dot goes.
    if ($talk && ((int) ($request['before_id'] ?? 0) <= 0)) {
        ws_talk_side_read($viewer, $talk);
    }
    $data['max'] = defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000;
    $data['upload_max'] = pg_assistant_panel_upload_max();

    // The column is open: an answer now is read here, not rung in the bell.
    pg_assistant_panel_mark((int) $viewer['id'], true);

    if ((int) ($request['before_id'] ?? 0) <= 0) {
        // Read in the column: the talk, and the bell's line about it.
        $newest = $page['lines'] ? (int) $page['lines'][count($page['lines']) - 1]['id'] : 0;

        if ($talk && ($newest > 0)) {
            ws_channel_mark_read((int) $talk['id'], (int) $viewer['id'], $newest);
        }

        $about = pg_assistant_panel_about($user, $viewer, (string) ($request['kind'] ?? ''), (int) ($request['id'] ?? 0), (string) ($request['view'] ?? ''));

        if ($about) {
            $data['about'] = $about;
        }

        $data['commands'] = pg_assistant_panel_commands();
        $data['previous'] = $talk ? pg_assistant_panel_previous($viewer, $talk) : null;
        $data['context'] = pg_assistant_panel_context($talk, $viewer, $key, pg_assistant_panel_screen_tokens($about, (string) ($request['view'] ?? '')));
    }

    return array('status' => 'success', 'data' => $data);
}

/**
 * assistant_talk_send: a line into the person's talk with the assistant,
 * made on its first line. It is sent as the Workspace sends a line
 * (ws_send), which asks the talk's assistant; its place is the panel's
 * screen and the record the about line named, or the dashboard for the
 * Assistant card's field, built on the server (ws_talk_place_for()), never
 * a text the browser sends.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, body, place (dashboard or workspace, else the panel),
 *                       place_screen, place_kind, place_id
 * @return array a respond() answer: message_id, ai, claude
 */
function pg_assistant_talk_send($user, $request)
{
    // A command is run by assistant_talk_command, never kept as a line.
    if (pg_assistant_panel_command($request['body'] ?? '') !== null) {
        return array('status' => 'error', 'message' => lang('No such command.'));
    }

    $viewer = ws_viewer($user);

    // Sent from the open column; the dashboard's card opens it itself
    // (assistant_panel_state) where the screen has one.
    if (pg_assistant_panel_place($request['place'] ?? '') === 'panel') {
        pg_assistant_panel_mark((int) $viewer['id'], true);
    }

    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $opened = ws_talk_open($viewer, ($key !== '') ? $key : '-');

    if (!$opened['ok']) {
        return array('status' => 'error', 'message' => $opened['error']);
    }

    $sent = ws_handle_action('ws_send', array(
        'channel_id'   => $opened['channel_id'],
        'body'         => is_string($request['body'] ?? null) ? $request['body'] : '',
        // Posted as written: the talk's / commands come with its Context row.
        'as_text'      => 1,
        'place'        => pg_assistant_panel_place($request['place'] ?? ''),
        'place_screen' => is_string($request['place_screen'] ?? null) ? $request['place_screen'] : '',
        'place_kind'   => is_string($request['place_kind'] ?? null) ? $request['place_kind'] : '',
        'place_id'     => is_scalar($request['place_id'] ?? null) ? (string) $request['place_id'] : '',
    ));

    if (($sent['status'] ?? '') !== 'success') {
        return array('status' => 'error', 'message' => (string) ($sent['message'] ?? lang('An error occurred.')));
    }

    $made = $sent['data'] ?? array();

    return array('status' => 'success', 'data' => array(
        'message_id' => (int) ($made['message_id'] ?? 0),
        'ai'         => !empty($made['ai']),
        'claude'     => !empty($made['claude']),
    ));
}

/**
 * assistant_talk_attach: "+" in the writing box, a file with the words
 * written beside it, sent into the person's talk as the Workspace sends a
 * file (ws_attach: its limits, its refusals, its form part), made on its
 * first line; the place is built on the server as for a line.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, body, place_screen, place_kind, place_id; the file as the form part "file"
 * @return array a respond() answer: message_id, ai, claude
 */
function pg_assistant_talk_attach($user, $request)
{
    if (pg_assistant_panel_command($request['body'] ?? '') !== null) {
        return array('status' => 'error', 'message' => lang('No such command.'));
    }

    $viewer = ws_viewer($user);
    pg_assistant_panel_mark((int) $viewer['id'], true);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $opened = ws_talk_open($viewer, ($key !== '') ? $key : '-');

    if (!$opened['ok']) {
        return array('status' => 'error', 'message' => $opened['error']);
    }

    $sent = ws_handle_action('ws_attach', array(
        'channel_id'   => $opened['channel_id'],
        'body'         => is_string($request['body'] ?? null) ? $request['body'] : '',
        'name'         => is_string($request['name'] ?? null) ? $request['name'] : '',
        'place'        => 'panel',
        'place_screen' => is_string($request['place_screen'] ?? null) ? $request['place_screen'] : '',
        'place_kind'   => is_string($request['place_kind'] ?? null) ? $request['place_kind'] : '',
        'place_id'     => is_scalar($request['place_id'] ?? null) ? (string) $request['place_id'] : '',
    ));

    if (($sent['status'] ?? '') !== 'success') {
        return array('status' => 'error', 'message' => (string) ($sent['message'] ?? lang('An error occurred.')));
    }

    $made = $sent['data'] ?? array();

    // ws_attach starts Claude's run itself.
    return array('status' => 'success', 'data' => array(
        'message_id' => (int) ($made['message_id'] ?? 0),
        'ai'         => !empty($made['ai']),
        'claude'     => false,
    ));
}

/**
 * assistant_talk_sync: the lines of the person's talk after the last one
 * the column has, and whether a request of it is still open. Asked only
 * while one runs; once none is, the Context figure after it too.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, after_id, kind, id, view
 * @return array a respond() answer: lines, running, context (once ended)
 */
function pg_assistant_talk_sync($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    // Read by an open column: it stays open for the answer's writer.
    pg_assistant_panel_mark((int) $viewer['id'], true);

    $lines = ws_talk_since($viewer, $talk, max(0, (int) ($request['after_id'] ?? 0)));

    // An answer drawn in the open talk is read.
    if ($lines) {
        ws_talk_side_read($viewer, $talk);
    }

    $open = ws_talk_open_requests($viewer, $talk);
    $data = array(
        'lines'   => $lines,
        'running' => count($open) > 0,
        'work'    => ws_talk_work_running($open),
    );

    if (!$data['running']) {
        $about = pg_assistant_panel_about($user, $viewer, (string) ($request['kind'] ?? ''), (int) ($request['id'] ?? 0), (string) ($request['view'] ?? ''));
        $data['context'] = pg_assistant_panel_context($talk, $viewer, $key, pg_assistant_panel_screen_tokens($about, (string) ($request['view'] ?? '')));
    }

    return array('status' => 'success', 'data' => $data);
}

/**
 * assistant_talk_stop: the person's open requests of the talk are stopped
 * (Stop in the writing box).
 *
 * @param array $user    validate_user()
 * @param array $request assistant
 * @return array a respond() answer: stopped
 */
function pg_assistant_talk_stop($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    return array('status' => 'success', 'data' => array('stopped' => ws_talk_stop($viewer, $talk)));
}

/**
 * The assistant the person last chose in the picker, kept with the open
 * state for the session; '' for none.
 *
 * @return string
 */
function pg_assistant_panel_chosen()
{
    $key = (string) ($_SESSION['pg_assistant_panel_assistant'] ?? '');

    return in_array($key, array('ai', 'claude'), true) ? $key : '';
}

/**
 * Keeps the assistant chosen in the picker for the session.
 *
 * @param mixed $key ai | claude; anything else is not kept
 * @return void
 */
function pg_assistant_panel_choose($key)
{
    if (in_array($key, array('ai', 'claude'), true)) {
        $_SESSION['pg_assistant_panel_assistant'] = $key;
    }
}

/**
 * The picker's rows: each assistant with the time of its talk's newest
 * line ("15:06", "Yesterday 09:12"), '' for a talk not begun. One query
 * for both talks, asked only when the column opens.
 *
 * @param array   $viewer     ws_viewer()
 * @param array[] $assistants pg_assistant_panel_assistants()
 * @return array[] key, name, avatar, last
 */
function pg_assistant_panel_lasts($viewer, $assistants)
{
    $talks = array();

    foreach ((array) $assistants as $assistant) {
        $id = ws_talk_ids((int) $viewer['id'], $assistant['key'])[0] ?? 0;

        if ($id > 0) {
            $talks[$assistant['key']] = (int) $id;
        }
    }

    $times = array();

    if (count($assistants) > 1 && $talks) {
        foreach ((array) db_items("SELECT channel_id, MAX(created_at) AS at FROM ws_messages
            WHERE channel_id IN (" . implode(',', array_values($talks)) . ") AND deleted_at = 0
            GROUP BY channel_id") as $row) {
            $times[(int) $row['channel_id']] = (int) $row['at'];
        }
    }

    foreach ($assistants as $index => $assistant) {
        $assistants[$index]['last'] = ws_time_label($times[$talks[$assistant['key']] ?? 0] ?? 0);
    }

    return $assistants;
}

/**
 * assistant_talk_decide: Apply, Dismiss or Undo on a proposal's card in
 * the column, for a change proposed in the person's own talk, through the
 * Workspace card's own actions (ws_talk_decide()).
 *
 * @param array $user    validate_user()
 * @param array $request assistant, change_id, decision (apply, dismiss, undo)
 * @return array a respond() answer: card
 */
function pg_assistant_talk_decide($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    $done = ws_talk_decide($viewer, $talk, (int) ($request['change_id'] ?? 0), is_string($request['decision'] ?? null) ? $request['decision'] : '');

    return $done['ok']
        ? array('status' => 'success', 'data' => array('card' => $done['card']))
        : array('status' => 'error', 'message' => $done['error']);
}
