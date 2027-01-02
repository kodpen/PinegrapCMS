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
 * (pg_assistant_panel_offered()) for a person who may use the assistants
 * (ws_user_may_use_assistants(), answered off the user row validate_user()
 * loaded, with no query), once the talk's schema step has run
 * (ws_talk_ready()): before it there is no talk to show, and nothing more
 * is asked.
 *
 * @param bool  $button pg_assistant_panel_offered() said yes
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
 * Is "Watch my screen" on for this session? Read off the session itself:
 * the header prints the column on screens that load no Workspace module.
 * The same key as ws_talk_screen_view_on() (assistant_talk_screen_view.php).
 *
 * @return bool
 */
function pg_assistant_panel_watching()
{
    return !empty($_SESSION['pg_assistant_panel_watch']);
}

/**
 * What the panel action assistant_panel_state keeps for the session: the
 * column open or shut when that was sent, the picker's choice when one
 * was, and "Watch my screen" only when a head's button sent `watch`, so a
 * request that opens, shuts or chooses leaves the switch as the person left
 * it, and the Studio's switch leaves the column. The caller has loaded the talk module (pg_panel_assistant_gate()) and kept
 * the session open for writing.
 *
 * @param array $request the action's request
 * @param int   $user_id the person, so the switch is stamped for the
 *                       process that runs a request (0: session only)
 * @return array open, watch: as the session now holds them
 */
function pg_assistant_panel_state_keep($request, $user_id = 0)
{
    $request = is_array($request) ? $request : array();

    // The Studio's tab sends the switch alone: it has no column to open.
    if (isset($request['open'])) {
        pg_assistant_panel_keep(!empty($request['open']));
    }

    pg_assistant_panel_choose($request['assistant'] ?? '');

    if (isset($request['watch'])) {
        ws_talk_screen_view_keep_switch(!empty($request['watch']), (int) $user_id);
    }

    return array('open' => pg_assistant_panel_is_open(), 'watch' => pg_assistant_panel_watching());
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
 * an open column (open, send, sync), and by the Studio's Assistant tab
 * (pg_assistant_panel_studio_keep()).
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
 * What a call of the Page Design Studio's Assistant tab says of the
 * person's open stamp: `assistant_open` 1 while the tab is in sight (the
 * stamp refreshed, as an open column's reading does), 0 when it leaves
 * sight (taken away, as shutting the column does), anything else or
 * nothing: untouched. Pure.
 *
 * @param array|null $request the call's body
 * @return bool|null
 */
function pg_assistant_panel_studio_says($request)
{
    if (!is_array($request) || !isset($request['assistant_open']) || !is_scalar($request['assistant_open'])) {
        return null;
    }

    $said = (string) $request['assistant_open'];

    return ($said === '1') ? true : (($said === '0') ? false : null);
}

/**
 * Keeps the person's open stamp from a call of the Studio's Assistant tab
 * (pg_assistant_panel_studio_says()) through the column's own writer, so
 * an answer read in the tab rings no bell and sends no push, with the
 * column's time (PG_ASSISTANT_PANEL_OPEN_TTL).
 *
 * @param int        $user_id
 * @param array|null $request
 * @return void
 */
function pg_assistant_panel_studio_keep($user_id, $request)
{
    $open = pg_assistant_panel_studio_says($request);

    if ($open !== null) {
        pg_assistant_panel_mark((int) $user_id, $open);
    }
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
 * The place a line is sent from: the dashboard's Assistant card, the
 * column on the Workspace (which names no screen or record) and the Artifact
 * Canvas's Assistant tab (which names its file by place_id) say so; every
 * other sender is the column on a panel screen. Pure.
 *
 * @param mixed $asked the request's place
 * @return string dashboard | workspace | canvas | panel
 */
function pg_assistant_panel_place($asked)
{
    return in_array($asked, array('dashboard', 'workspace', 'canvas'), true) ? $asked : 'panel';
}

/**
 * The column's frame, printed by output_header() after the top bar: the
 * head (a back arrow on a phone, the title, "Watch my screen" pressed as
 * the session keeps it, the place of "More", Close),
 * the Context row, the about line, the talk with its reading line until
 * assistant_talk_open answers, the place of a card that came from outside
 * the talk (ai_screen_outside.php), and the foot the writing box is drawn in.
 * On the Workspace screen its lines carry the place "Workspace", which names
 * no screen.
 *
 * @param bool   $open   open for this session
 * @param string $screen pg_assistant_panel_screen()
 * @return string HTML
 */
function pg_assistant_panel_column($open, $screen)
{
    $close = h(lang('Close'));
    $back = h(lang('Back'));
    $place = ($screen === 'workspace.php') ? 'workspace' : '';
    return '
        <aside class="pg-assistant pg-print-none" id="assistant_panel" aria-labelledby="pg_assistant_title" data-pg-assistant-screen="' . h($screen) . '" data-pg-assistant-place="' . $place . '" data-pg-assistant-list-words="' . h(encode_json(array('sort' => lang('Sort'), 'rows' => lang('Rows shown')))) . '" data-pg-assistant-watch-words="' . h(encode_json(pg_assistant_panel_watch_words())) . '" data-pg-ref-words="' . h(encode_json(array('as_drop' => lang('Drop to talk about it'), 'as_full' => lang('The record does not fit in the line. Shorten it and try again.'), 'as_left' => lang('Left out: {var:1}. A box takes {var:2} records at a time.')))) . '" data-pg-assistant-failed="' . h(lang('An error occurred.')) . '"' . ($open ? '' : ' hidden') . '>
            <div class="pg-assistant-head">
                <button type="button" class="pg-icon-button pg-icon-button-sm pg-assistant-back no-popover" aria-label="' . $back . '" title="' . $back . '"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
                <h2 class="pg-title-status pg-assistant-title" id="pg_assistant_title">' . h(lang('Assistant')) . '</h2>' . pg_assistant_panel_watch_button() . '
                <span class="pg-assistant-more"></span>
                <button type="button" class="pg-icon-button pg-icon-button-sm pg-assistant-close no-popover" aria-label="' . $close . '" title="' . $close . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="pg-assistant-context" hidden></div>
            <div class="pg-assistant-about" hidden></div>
            <div class="pg-assistant-talk">
                <p class="pg-text-meta pg-assistant-loading" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>' . h(lang('Loading...')) . '</span></p>
            </div>
            <div class="pg-assistant-outside" hidden></div>
            <div class="pg-assistant-foot" hidden></div>
        </aside>';
}

/**
 * "Watch my screen" in a head: the eye button as the session's switch
 * stands, and its menu. The panel's column and the Studio's Assistant tab
 * print the same one.
 *
 * @return string HTML
 */
function pg_assistant_panel_watch_button()
{
    $watch = h(lang('Watch my screen'));
    $watching = pg_assistant_panel_watching();

    return '
                <button type="button" class="pg-icon-button pg-icon-button-sm pg-assistant-watch no-popover" data-pg-assistant-watch aria-pressed="' . ($watching ? 'true' : 'false') . '" aria-label="' . $watch . '" title="' . $watch . '"><i class="bi ' . ($watching ? 'bi-eye-fill' : 'bi-eye') . '" aria-hidden="true"></i></button>
                ' . pg_assistant_panel_watch_menu();
}

/**
 * The words of the switch's pill and notes (pg_assistant_watch_switch.js).
 *
 * @return array
 */
function pg_assistant_panel_watch_words()
{
    return array(
        'on' => lang('Watching this screen'),
        'stop' => lang('Stop'),
        // What the Workspace keeps back.
        'unread' => lang('This screen is not being watched'),
        'unread_part' => lang('A part of this screen is not being watched.'),
        'secret' => lang('This screen is marked secret: nothing on it is read.'),
        'picture_on' => lang('As a picture'),
        'picture_none' => lang('This browser cannot share the screen.'),
        'picture_no' => lang('The browser did not share this tab, so only its text is read.'),
        'picture_tab' => lang('Share this tab only: a window or the whole screen is not taken.'),
    );
}

/**
 * The menu beside "Watch my screen": "Also as a picture", the browser's
 * own sharing of this tab (pg_assistant_watch.js). Off on every screen
 * until chosen: the sharing ends with the page, and only a press may ask
 * the browser for it.
 *
 * @return string HTML
 */
function pg_assistant_panel_watch_menu()
{
    $more = h(lang('Watch my screen: more'));

    return '<span class="pg-menu-wrap pg-assistant-watch-wrap"><button type="button" class="pg-icon-button pg-icon-button-sm pg-assistant-watch-more no-popover" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false" aria-label="' . $more . '" title="' . $more . '"><i class="bi bi-chevron-down" aria-hidden="true"></i></button><ul class="menu"><li><button type="button" class="menu-item" role="menuitemcheckbox" aria-checked="false" data-pg-assistant-picture><i class="bi bi-camera-video me-3" aria-hidden="true"></i>' . h(lang('Also as a picture')) . '</button></li><li class="px-5 pb-3 pg-text-meta" role="none" data-pg-assistant-picture-unseen hidden>' . h(lang('This assistant is not shown the screen as a picture: only its text is read.')) . '</li></ul></span>';
}

/**
 * The assistants a person may talk with from the panel, in the order the
 * picker will offer them: those of ws_talk_assistants(), each switched on
 * with its application.
 *
 * @param array $assistants ws_assistants()
 * @return array[] key, name, pictures, sees_screen, avatar, avatar_kind, think, think_tip
 */
function pg_assistant_panel_assistants($assistants)
{
    $out = array();

    foreach (ws_talk_assistants() as $key) {
        if (isset($assistants[$key])) {
            // A model is shown pictures when its test said so.
            $passed = false;

            if (ws_talk_model_id($key)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');
                $passed = ws_model_test_passed($key, 'pictures');
            }

            $out[] = array(
                'key'    => $key,
                'name'   => ws_talk_assistant_name($key),
                // Whether it is shown the pictures a line carries.
                'pictures' => (ws_talk_model_id($key) === 0) || $passed,
                // Whether the frame "Watch my screen" sends reaches it:
                // Claude's route answers the screen's text alone.
                'sees_screen' => ($key === 'ai') || $passed,
                'avatar' => (string) ($assistants[$key]['avatar'] ?? ''),
                'avatar_kind' => (string) ($assistants[$key]['avatar_kind'] ?? ''),
                // Whether the writing box's "Think deeply" is offered.
                'think'  => ws_talk_think_offered($key),
                // A model assistant spends its own provider's tokens.
                'think_tip' => (ws_talk_model_id($key) > 0) ? lang('Think deeply: the answer takes longer and uses more tokens of its provider.') : '',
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
        // The card of a voice message the person asked for.
        'voice'      => lang('Voice message'),
        'voice_text' => lang('What it says'),
        'hint'       => lang('Only you see this · type / for commands'),
        // Not "About", whose Turkish is a site's "About us".
        'about'      => lang('Asking about'),
        'remove'     => lang('Remove'),
        // The about line's toggle when its words pass three lines.
        'about_more' => lang('More'),
        'about_less' => lang('Less'),
        'earlier'    => lang('Show earlier'),
        'empty'      => lang('What shall we look at?'),
        'empty_line' => lang('Ask about this screen, a record or your site. Only you see the talk; it goes on in the panel, the Studio, the Artifact Canvas and the Workspace.'),
        // The Artifact Canvas's tab, for an assistant without pictures.
        'no_pictures' => lang('This assistant is shown no pictures: it knows the canvas by the list of its layers.'),
        'working'    => lang('Working…'),
        // Over the box while the assistant works, and under a line written then.
        'hint_working'  => lang('The assistant is working. What you write is taken into the work.'),
        'hint_waiting'  => lang('Your question waits. What you write is taken into it.'),
        'added_waiting' => lang('Waiting for the next step'),
        'added_taken'   => lang('Taken into the work'),
        'late'       => lang('No answer yet. It will be here when it comes.'),
        'failed'     => lang('That could not be sent. Please try again.'),
        'unread'     => lang('That could not be loaded. Please try again.'),
        'again'      => lang('Try again'),
        'none'       => lang('No assistant is switched on.'),
        // A run of lines asked in another place, folded: "Studio · Home
        // page · 6 lines"; {n} is the count.
        'fold_one'   => lang('1 line'),
        'fold'       => lang(array('string' => '{var:1} lines', 'vars' => '{n}')),
        'add_file'   => lang('Add a file'),
        // The writing box's "Think deeply" toggle and an answer's foot.
        'think'      => lang('Think deeply'),
        'think_tip'  => lang('Think deeply: the answer takes longer and uses more of the day\'s allowance.'),
        'think_none' => lang('This assistant\'s provider names no setting for deep thought, so it cannot be asked for here.'),
        'thought'    => lang('Thought deeply'),
        'from_device'  => lang('From this device'),
        'from_manager' => lang('From the file manager'),
        'too_large'  => lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor(pg_assistant_panel_upload_max() / 1048576))),
        // More files were let go over the box than a line carries.
        'one_file'   => lang('One file goes with a line; the others were left out.'),
        // Under an answer (pg_assistant_cards.js): its work list folded into
        // "3 steps", a proposal's card and Compare's dialog; {n} is a count.
        'steps_one'     => lang('1 step'),
        'steps'         => lang(array('string' => '{var:1} steps', 'vars' => '{n}')),
        'apply'         => lang('Apply'),
        'compare'       => lang('Compare'),
        'dismiss'       => lang('Dismiss'),
        'undo'          => lang('Undo'),
        // "Apply all (9)" under an answer's cards and its question.
        'apply_all'     => lang(array('string' => 'Apply all ({var:1})', 'vars' => '{n}')),
        'apply_ask'     => lang(array('string' => 'Apply {var:1} changes?', 'vars' => '{n}')),
        'apply_gone'     => lang(array('string' => '{var:1} of them are deletions for good: nothing brings those records back.', 'vars' => '{n}')),
        'apply_gone_one' => lang('One of them is a deletion for good: nothing brings that record back.'),
        'dismiss_all'   => lang('Dismiss all'),
        'bulk_title'    => lang(array('string' => '{var:1} changes are waiting', 'vars' => '{n}')),
        'bulk_does'     => lang('Decides the cards above at once. A card that asks on its own stays.'),
        'bulk_dismiss'  => lang('Dismisses the cards above at once.'),
        // The arrow of a decided card (pg_assistant_ask.js).
        'card_open'     => lang('Show the card'),
        'cancel'        => lang('Cancel'),
        'more_one'      => lang('1 more'),
        'more'          => lang(array('string' => '{var:1} more', 'vars' => '{n}')),
        // A card of pictures for many products: its rows folded, and the
        // button that takes one out; {n} is a count, {name} the product.
        'rows_all'      => lang(array('string' => 'Show all {var:1}', 'vars' => '{n}')),
        'rows_fewer'    => lang('Show fewer'),
        'take_out'      => lang(array('string' => 'Leave {var:1} out', 'vars' => '{name}')),
        'apply_row'     => lang(array('string' => 'Apply {var:1} alone', 'vars' => '{name}')),
        'compare_title' => lang('Before and after'),
        'field_name'    => lang('Field'),
        'field_value'   => lang('Value'),
        'before'        => lang('Before'),
        'after'         => lang('After'),
        'nothing'       => lang('Empty'),
        'close'         => lang('Close'),
        // The leave card of a job (assistant_talk_leave.php) and "Go on".
        'leave_ask'     => lang('May the assistant apply this job\'s steps without asking?'),
        'leave_line'    => lang('Steps that cannot be undone, a product\'s "on sale" and an offer\'s status are still asked one by one.'),
        'leave_job'     => lang('For this job'),
        'leave_once'    => lang('This time'),
        'leave_no'      => lang('No'),
        'leave_given'   => lang('Leave given for this job'),
        'leave_back'    => lang('Take it back'),
        'leave_taken'   => lang('Leave taken back for this job'),
        'go_on'         => lang('Go on'),
        // Under an applied card (change_after_look.php).
        'found_fix'     => lang('Fix what is found'),
        // Compare's window where the card is a list of records.
        'rows_title'    => lang('All rows'),
        'record'        => lang('Record'),
        'list_read'     => lang(array('string' => '{var:1} of {var:2} records', 'vars' => array('{shown}', '{n}'))),
        'list_next'     => lang('Show more'),
        // A picture's card (assistant_talk_picture.php).
        'edit_canvas'   => lang('Edit in Artifact Canvas'),
        'send_channel'  => lang('Send to channel'),
        'draw_again'    => lang('Draw again'),
        'draw_again_text' => lang('Draw the picture again in another way.'),
        'drawing'       => lang('Drawing the picture…'),
        // A video's and a document's cards and their windows
        // (assistant_talk_results.php).
        'open'          => lang('Open it'),
        'draw_again_video_text' => lang('Draw the video again in another way.'),
        'save_note'     => lang('Save as note'),
        'doc_title'     => lang('Title'),
        'doc_channel'   => lang('Channel'),
        'doc_note_line' => lang('A note is yours alone until you share it.'),
        'doc_send_line' => lang('The channel gets the document as a note.'),
        'doc_saved'     => lang('Saved to your notes.'),
        'doc_sent'      => lang('Sent to the channel.'),
        'doc_open_note' => lang('Open the note'),
        'doc_no_channel' => lang('There is no channel you can write in.'),
        // A design's card and Download (assistant_talk_design.php).
        'download'      => lang('Download'),
        'download_pdf'  => lang('Download as PDF'),
        'download_busy' => lang('Drawing the file…'),
        'download_done' => lang(array('string' => 'Drawing the file · {var:1} / {var:2}', 'vars' => array('{n}', '{t}'))),
        'download_failed' => lang('The file could not be made.'),
        // A live page's card (assistant_talk_design.php).
        'page'          => lang('Live page'),
        'page_open'     => lang('Open page'),
        // The picker: {t} is the time of the talk's newest line.
        'pick'          => lang('Choose the assistant'),
        'last'          => lang(array('string' => 'Last line {var:1}', 'vars' => '{t}')),
        // A line's bar and menu, a reply's row and box, a reaction ({e} the
        // emoji, {who} the names, {name} and {text} the answered line).
        'actions'       => lang('Actions'),
        'reply'         => lang('Reply'),
        'copy'          => lang('Copy'),
        'copied'        => lang('Copied.'),
        'add_reaction'  => lang('Add a reaction'),
        'react_with'    => lang(array('string' => 'React with {var:1}', 'vars' => '{e}')),
        'reacted_by'    => lang(array('string' => '{var:1} reacted with {var:2}', 'vars' => array('{who}', '{e}'))),
        'replying_to'   => lang(array('string' => 'Replying to {var:1}: {var:2}', 'vars' => array('{name}', '{text}'))),
        'earlier_message' => lang('An earlier message'),
        'reply_go_to'   => lang('Show the message this answers'),
        // Edit on the person's own line: the box, its mark after, and the
        // line while the assistant waits ({name} the assistant's).
        'edit'          => lang('Edit'),
        'edit_field'    => lang('Edit'),
        'save'          => lang('Save'),
        'edited'        => lang('edited'),
        'edit_waiting'  => lang(array('string' => 'Being edited, {var:1} is waiting', 'vars' => '{name}')),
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
 * or when the person may not open it (pg_assistant_panel_record_about(),
 * pg_assistant_panel_view_about()).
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
    $pair = pg_assistant_panel_subject_of($kind, $id);

    if ($pair) {
        $types = ws_ref_types($viewer);
        $resolved = isset($types[$pair['kind']])
            ? ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => $pair['kind'], 'id' => $pair['id'])))
            : array();
        $about = pg_assistant_panel_record_about($types, $pair['kind'], $pair['id'], $resolved);

        return $about;
    }

    if (pg_assistant_panel_view_source_of($source) === '') {
        return null;
    }

    $view = pg_assistant_panel_view_about($source, ws_ref_types($viewer), pg_assistant_panel_owner_scopes($user), pg_assistant_panel_erp_on());

    return $view ? array('view' => true, 'icon' => $view['icon']) : null;
}

/**
 * The assistant a request names, or the first the person may talk with;
 * '' when there is none. A model assistant that is not among them is given
 * back as it was named, so nothing meant for it goes to another one: what
 * asks it refuses (ws_talk_open()), what reads finds the person's old talk.
 * Pure.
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

    if (is_string($asked) && (ws_talk_model_id($asked) > 0)) {
        return $asked;
    }

    return (string) ($assistants[0]['key'] ?? '');
}

/**
 * assistant_talk_open: what the column draws when it opens on a screen, or
 * when "Show earlier" is pressed (before_id): the assistants, the newest
 * lines of the person's talk (none before its first line: nothing is made
 * until then), whether a request of it is open, the about line and the
 * words. floor is the talk's last New conversation: an answer with another
 * one than the screen drew says that a new one began in another window.
 * moment is when it was read: the next assistant_talk_sync sends it.
 *
 * @param array $user    validate_user()
 * @param array $request kind, id, view (the screen's source), assistant, before_id
 * @return array a respond() answer
 */
function pg_assistant_talk_open($user, $request)
{
    $moment = time();
    $viewer = ws_viewer($user);
    $assistants = pg_assistant_panel_assistants(ws_assistants());
    $data = array('words' => pg_assistant_panel_words() + pg_assistant_panel_context_words(), 'assistants' => $assistants);
    $key = pg_assistant_panel_pick($assistants, $request['assistant'] ?? pg_assistant_panel_chosen());
    // A model assistant that can be asked no more: the person's old talk
    // with it opens to read, and with none the first assistant does.
    $closed = ws_talk_closed_reason($key);

    if (($closed !== '') && !ws_talk_find($viewer, $key)) {
        $key = pg_assistant_panel_pick($assistants, '');
        $closed = '';
    }

    if ($key === '') {
        return array('status' => 'success', 'data' => $data);
    }

    $refused = ws_talk_open_refusal(ws_talk_ready(), $key, !empty($viewer['member']), ws_user_may_use_assistants((int) $viewer['id']), ($closed !== '') || ws_talk_assistant_on($key));

    if ($refused !== '') {
        return array('status' => 'error', 'message' => $refused);
    }

    $talk = ws_talk_find($viewer, $key);

    if ($closed !== '') {
        // Drawn in the writing box's place.
        $data['closed'] = $closed;
        $assistants[] = array('key' => $key, 'name' => ws_talk_assistant_name($key), 'think' => false) + ws_assistant_face($key);
    }

    $page = $talk ? ws_talk_page($viewer, $talk, max(0, (int) ($request['before_id'] ?? 0))) : array('lines' => array(), 'earlier' => false);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    $data['assistant'] = $key;
    $data['lines'] = $page['lines'];
    $data['earlier'] = $page['earlier'];
    $data['moment'] = $moment;
    $data['floor'] = $talk ? ws_channel_floor((int) $talk['id']) : 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');
    // The conversation it goes on from, drawn above its lines.
    $data['continued'] = $talk ? ws_talk_continued_view($viewer, $talk) : null;
    $open = $talk ? ws_talk_added_open_now($viewer, $talk) : array();
    // A piece waiting to be drawn keeps the talk read (assistant_talk_pieces.php).
    $pieces = $talk ? ws_talk_pieces_sync((int) $viewer['id'], (int) $talk['id'], null) : array('waiting' => false, 'rows' => array());
    ws_ai_cards_load();
    // So does a note's request whose line stands here (assistant_note_cards.php).
    $waiting = $pieces['waiting'] || ($talk && ws_ai_note_line_grows((int) $viewer['id'], $key));
    $data['running'] = (count($open) > 0) || $waiting;
    $data['resting'] = (count($open) === 0) && $waiting;
    $data['work'] = array_merge(ws_talk_work_running($open), $pieces['rows']);
    // The assistant waits while its person edits the line that asked it.
    $data['held'] = ws_talk_held_name($open);
    // Held for the day's allowance, or because it was not reached: why, and until when.
    $data['waits'] = ws_talk_waits_line($viewer, $open);
    $data['assistants'] = pg_assistant_panel_lasts($viewer, $assistants);

    if ($talk && ws_talk_questions_on()) {
        $data['questions'] = pg_assistant_talk_questions($viewer, $talk);
    }

    $data = pg_assistant_talk_questions_kit($data);

    // Shown, the talk is read: the Workspace row's unread dot goes.
    if ($talk && ((int) ($request['before_id'] ?? 0) <= 0)) {
        ws_talk_side_read($viewer, $talk);
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');

    // The switch "Read my plans" of this talk (ai_own_plans.php).
    $data['plans'] = ws_ai_own_plans_view($key);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_my_memory.php');

    // "My memory" in the head's menu.
    $data['memory'] = ws_my_memory_view($viewer);

    // "Look in my past conversations" in the head's menu.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_past.php');
    $data['past'] = ws_past_view((int) $viewer['id']);
    $data['max'] = defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000;
    $data['upload_max'] = pg_assistant_panel_upload_max();
    // "+" offers the file manager too, where the screen printed the picker.
    $data['library'] = pg_assistant_panel_library($user);
    // The person's name, for the reply row over the field on their own line.
    $data['me'] = ws_person_name((int) $viewer['id']);
    // The emojis a line's bar and menu offer, as a channel's.
    $data['reactions'] = function_exists('ws_reaction_quick') ? array_slice(array_values((array) ws_reaction_quick()), 0, 6) : array();

    // The column is open: an answer now is read here, not rung in the bell.
    pg_assistant_panel_mark((int) $viewer['id'], true);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');

    // So is "Watch my screen", for a look while a request runs (ai_screen.php).
    ws_ai_screen_keep((int) $viewer['id']);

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
        $data['context'] = pg_assistant_panel_context($talk, $viewer, $key, pg_assistant_panel_screen_tokens($about, (string) ($request['view'] ?? '')) + ws_talk_screen_view_tokens($request));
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
 * @param array $request assistant, body, place (dashboard, workspace or canvas, else the
 *                       panel), place_screen, place_kind, place_id, continues (the
 *                       answered request "Go on" takes up), canvas (the canvas's outline), canvas_live
 *                       (1 from a canvas that takes operations while the assistant works),
 *                       think (1 while "Think deeply" is on)
 * @return array a respond() answer: message_id, ai, claude
 */
function pg_assistant_talk_send($user, $request)
{
    // A command is run by assistant_talk_command, never kept as a line.
    if (pg_assistant_panel_command($request['body'] ?? '') !== null) {
        return array('status' => 'error', 'message' => lang('No such command.'));
    }

    // The canvas's outline, checked before anything is sent.
    $canvas = pg_assistant_talk_canvas($request);

    if (!$canvas['ok']) {
        return array('status' => 'error', 'message' => $canvas['error']);
    }

    $viewer = ws_viewer($user);

    // Sent from the open column; the dashboard's card opens it itself
    // (assistant_panel_state) where the screen has one.
    if (ws_talk_screen_place(pg_assistant_panel_place($request['place'] ?? ''))) {
        pg_assistant_panel_mark((int) $viewer['id'], true);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
        ws_ai_screen_keep((int) $viewer['id']);
    }

    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $opened = ws_talk_open($viewer, ($key !== '') ? $key : '-');

    if (!$opened['ok']) {
        return array('status' => 'error', 'message' => $opened['error']);
    }

    // "Go on" under an answer takes up its request: checked before the
    // line is sent, tied to the job once it asked (assistant_talk_leave.php).
    $continues = (int) ($request['continues'] ?? 0);
    $first = 0;
    $claim = 0;

    if ($continues > 0) {
        $talk = ws_channel((int) $opened['channel_id']);
        $first = is_array($talk) ? ws_talk_job_go_on_check($viewer, $talk, $continues) : 0;

        // Taken up before the line is sent: a second press, another tab or
        // a reload sends none and reads the talk again (taken).
        $claim = ($first > 0) ? ws_talk_job_claim($continues) : 0;

        if ($claim === 0) {
            return array('status' => 'error', 'message' => lang('This answer cannot be taken up again.'), 'taken' => true);
        }
    }

    // What was found on the answer's applied cards goes with the line.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');

    if (($claim !== 0) && ws_after_look_open(ws_talk_work_file($continues))) {
        $request['body'] = lang('Fix what is found');
    }

    // "Go on" asks on its own; any other line joins the work under way.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    ws_talk_added_apart($claim !== 0);
    $sent = ws_handle_action('ws_send', array(
        'channel_id'   => $opened['channel_id'],
        // Notes on the canvas and no message: how many it carries.
        'body'         => ws_talk_canvas_notes_body($request['body'] ?? '', $canvas['outline']),
        // Posted as written: the talk's / commands come with its Context row.
        'as_text'      => 1,
        // A reply: the line of the talk it answers (ws_message_parent_check()).
        'parent_id'    => max(0, (int) ($request['parent_id'] ?? 0)),
        'place'        => pg_assistant_panel_place($request['place'] ?? ''),
        'place_screen' => is_string($request['place_screen'] ?? null) ? $request['place_screen'] : '',
        'place_kind'   => is_string($request['place_kind'] ?? null) ? $request['place_kind'] : '',
        'place_id'     => is_scalar($request['place_id'] ?? null) ? (string) $request['place_id'] : '',
    ));
    ws_talk_added_apart(false);

    if (($sent['status'] ?? '') !== 'success') {
        if ($claim !== 0) {
            ws_talk_job_release($continues, $claim);
        }

        return array('status' => 'error', 'message' => (string) ($sent['message'] ?? lang('An error occurred.')));
    }

    $made = $sent['data'] ?? array();

    if ($claim !== 0) {
        ws_after_look_carry($continues, ws_talk_job_continue($talk, $continues, $first, (int) ($made['message_id'] ?? 0), $claim));
    }

    ws_talk_canvas_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], $canvas['outline']);
    // What the screen shows, while "Watch my screen" is on, and its frame
    // with "Also as a picture".
    $screen_text = ws_talk_screen_view_of_request($request, pg_assistant_panel_place($request['place'] ?? ''));
    ws_talk_screen_view_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], $screen_text);
    ws_talk_added_screen_keep(array('id' => (int) $opened['channel_id']), (int) ($made['message_id'] ?? 0), (int) $viewer['id'], $screen_text);
    ws_talk_screen_picture_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], ws_talk_screen_picture_of_request($request, pg_assistant_panel_place($request['place'] ?? ''), $screen_text));
    // "Think deeply" was on, for an assistant that takes it.
    ws_talk_think_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], ws_talk_think_offered($key) && ws_talk_think_asked($request));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');

    // "Read my plans" is on (ai_own_plans.php).
    ws_ai_own_plans_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id']);

    return array('status' => 'success', 'data' => array(
        'message_id' => (int) ($made['message_id'] ?? 0),
        'ai'         => !empty($made['ai']),
        'claude'     => !empty($made['claude']),
    ));
}

/**
 * The Artifact Canvas's outline a line from its Assistant tab carries
 * (canvas, a JSON text; assistant_talk_canvas.php), checked for its size
 * and shape; only a line whose place is the canvas carries one. Pure but
 * for lang().
 *
 * @param array $request assistant_talk_send's or _attach's request
 * @return array ok, outline (null for none), error
 */
function pg_assistant_talk_canvas($request)
{
    if (pg_assistant_panel_place($request['place'] ?? '') !== 'canvas') {
        return array('ok' => true, 'outline' => null, 'error' => '');
    }

    $checked = ws_talk_canvas_check($request['canvas'] ?? null);

    // This canvas takes operations while the assistant works
    // (canvas_live.php); one opened before that existed does not say so.
    if ($checked['ok'] && $checked['outline'] && !empty($request['canvas_live'])) {
        $checked['outline']['live'] = true;
    }

    return $checked;
}

/**
 * Which way "+"'s file reaches the talk: a file of the file manager by the
 * id the picker gave (file_id), posted as a copy as the Workspace's
 * paperclip posts one (ws_library_attach), or else the upload's form part
 * (ws_attach). An id that is no positive whole number is refused before
 * anything is opened. Pure.
 *
 * @param array $request assistant_talk_attach's request
 * @return array action (ws_attach | ws_library_attach | ''), file_id, error
 */
function pg_assistant_talk_attach_way($request)
{
    $asked = $request['file_id'] ?? null;

    if (($asked === null) || ($asked === '') || ($asked === 0) || ($asked === '0')) {
        return array('action' => 'ws_attach', 'file_id' => 0, 'error' => '');
    }

    if ((!is_int($asked) && !is_string($asked)) || !preg_match('/^[1-9][0-9]{0,9}$/', (string) $asked) || ((int) $asked > 2147483647)) {
        return array('action' => '', 'file_id' => 0, 'error' => lang('Sorry, we could not find the file.'));
    }

    return array('action' => 'ws_library_attach', 'file_id' => (int) $asked, 'error' => '');
}

/**
 * Whether "+" offers "From the file manager" to this person: the picker's
 * channel kind is open to them (a member of the Workspace while it is on,
 * pg_picker_kind_open()) and the copy's path is loaded.
 *
 * @param array $user validate_user()
 * @return bool
 */
function pg_assistant_panel_library($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    return function_exists('ws_library_send') && is_array($user) && pg_picker_kind_open('channel_file', $user);
}

/**
 * assistant_talk_attach: "+" in the writing box, a file with the words
 * written beside it, sent into the person's talk, made on its first line:
 * a file of this device as the Workspace sends one (ws_attach: its limits,
 * its refusals, its form part), or a file of the file manager as a copy,
 * as the paperclip's "From the file manager" posts it (ws_library_attach:
 * who may pick which file, the same refusals and ceiling). The place is
 * built on the server as for a line.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, body, place (workspace or canvas, else the panel),
 *                       place_screen, place_kind, place_id, canvas (the canvas's outline), canvas_live,
 *                       think (1 while "Think deeply" is on);
 *                       file_id, or the file as the form part "file"
 * @return array a respond() answer: message_id, ai, claude
 */
function pg_assistant_talk_attach($user, $request)
{
    if (pg_assistant_panel_command($request['body'] ?? '') !== null) {
        return array('status' => 'error', 'message' => lang('No such command.'));
    }

    $way = pg_assistant_talk_attach_way($request);

    if ($way['error'] !== '') {
        return array('status' => 'error', 'message' => $way['error']);
    }

    $canvas = pg_assistant_talk_canvas($request);

    if (!$canvas['ok']) {
        return array('status' => 'error', 'message' => $canvas['error']);
    }

    $viewer = ws_viewer($user);
    $place = pg_assistant_panel_place($request['place'] ?? '');

    if (ws_talk_screen_place($place)) {
        pg_assistant_panel_mark((int) $viewer['id'], true);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
        ws_ai_screen_keep((int) $viewer['id']);
    }

    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $opened = ws_talk_open($viewer, ($key !== '') ? $key : '-');

    if (!$opened['ok']) {
        return array('status' => 'error', 'message' => $opened['error']);
    }

    $sent = ws_handle_action($way['action'], array(
        'channel_id'   => $opened['channel_id'],
        'file_id'      => $way['file_id'],
        // Notes on the canvas and no message: how many it carries.
        'body'         => ws_talk_canvas_notes_body($request['body'] ?? '', $canvas['outline']),
        'name'         => is_string($request['name'] ?? null) ? $request['name'] : '',
        // A reply with a file of this device (ws_attach); a copy from the
        // file manager is posted on its own.
        'parent_id'    => max(0, (int) ($request['parent_id'] ?? 0)),
        'place'        => $place,
        'place_screen' => is_string($request['place_screen'] ?? null) ? $request['place_screen'] : '',
        'place_kind'   => is_string($request['place_kind'] ?? null) ? $request['place_kind'] : '',
        'place_id'     => is_scalar($request['place_id'] ?? null) ? (string) $request['place_id'] : '',
    ));

    if (($sent['status'] ?? '') !== 'success') {
        return array('status' => 'error', 'message' => (string) ($sent['message'] ?? lang('An error occurred.')));
    }

    $made = $sent['data'] ?? array();
    ws_talk_canvas_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], $canvas['outline']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    $screen_text = ws_talk_screen_view_of_request($request, $place);
    ws_talk_screen_view_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], $screen_text);
    ws_talk_added_screen_keep(array('id' => (int) $opened['channel_id']), (int) ($made['message_id'] ?? 0), (int) $viewer['id'], $screen_text);
    ws_talk_screen_picture_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], ws_talk_screen_picture_of_request($request, $place, $screen_text));
    ws_talk_think_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id'], ws_talk_think_offered($key) && ws_talk_think_asked($request));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');

    // "Read my plans" is on (ai_own_plans.php).
    ws_ai_own_plans_keep((int) ($made['message_id'] ?? 0), (int) $viewer['id']);

    // Both actions start Claude's run themselves.
    return array('status' => 'success', 'data' => array(
        'message_id' => (int) ($made['message_id'] ?? 0),
        'ai'         => !empty($made['ai']),
        'claude'     => false,
    ));
}

/**
 * The lines a tab asks to read again: ids joined by commas, each once, at
 * most twenty, the newest kept. Pure.
 *
 * @param mixed $given
 * @return int[]
 */
function pg_assistant_talk_again($given)
{
    if (!is_string($given) || !preg_match('/^[0-9]{1,10}(,[0-9]{1,10})*$/', $given)) {
        return array();
    }

    return array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $given))))), -20);
}

/**
 * assistant_talk_sync: the lines of the person's talk after the last one
 * the column has, and whether a request of it is still open. Asked only
 * while one runs; once none is, the Context figure after it too.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, after_id, since (the moment of the
 *                       reading before), kind, id, view; drawing (the
 *                       piece this tab draws: piece, done, failed); look
 *                       (the screen's text, answering a look)
 * @return array a respond() answer: lines, moment (when it was read),
 *               reacted (the lines up to after_id whose reactions changed
 *               since: id, reactions), floor, running, work, held, pieces; again (the lines its again names, read once more)
 *               (those this tab may take), context (once ended), look (a
 *               look waits for the screen's text), waits (why its
 *               assistant does not work on it yet, '' for nothing)
 */
function pg_assistant_talk_sync($user, $request)
{
    $moment = time();
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    // Read by an open column: it stays open for the answer's writer.
    pg_assistant_panel_mark((int) $viewer['id'], true);

    $read = ws_talk_since($viewer, $talk, max(0, (int) ($request['after_id'] ?? 0)));
    // An answer whose changes are being applied under its job's leave is
    // drawn once they are.
    $lines = ws_talk_job_settled_lines($talk, $read);

    // An answer drawn in the open talk is read.
    if ($lines) {
        ws_talk_side_read($viewer, $talk);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    $open = ws_talk_added_open_now($viewer, $talk);
    // The pieces drawn in the background keep the talk read while they
    // wait: their lines follow the work list's (assistant_talk_pieces.php).
    ws_talk_pieces_poll_run((int) $viewer['id']);
    $pieces = ws_talk_pieces_sync((int) $viewer['id'], (int) $talk['id'], $request['drawing'] ?? null);
    ws_ai_cards_load();
    // More may come under the line of a note's request still at work.
    $waiting = $pieces['waiting'] || ws_ai_note_line_grows((int) $viewer['id'], $key);
    $data = array(
        'lines'   => $lines,
        'floor'   => ws_channel_floor((int) $talk['id']),
        'running' => (count($open) > 0) || $waiting || (count($lines) < count($read)),
        // Nothing but its pieces or a note keeps the talk read: a new line may be asked.
        'resting' => (count($open) === 0) && $waiting && (count($lines) >= count($read)),
        'work'    => array_merge(ws_talk_work_running($open), $pieces['rows']),
        'held'    => ws_talk_held_name($open),
        'waits'   => ws_talk_waits_line($viewer, $open),
        'pieces'  => $pieces['offered'],
        // The marks of the lines written while it worked (assistant_talk_added.php).
        'added'   => ws_talk_added_now($viewer, $talk),
        'moment'  => $moment,
        // Read after the open requests: an answer leaves its reaction on the
        // question as it closes the request.
        'reacted' => ws_talk_reacted($viewer, $talk, $request['since'] ?? 0, $request['after_id'] ?? 0),
    );

    // The questions that wait, null while they are those the screen holds.
    if (ws_talk_questions_on()) {
        $data['questions'] = pg_assistant_talk_questions($viewer, $talk, is_string($request['questions'] ?? null) ? $request['questions'] : null);
    }

    // A tab entered again: its answers with something left to decide, as
    // they stand now (another tab may have decided them).
    $again = pg_assistant_talk_again($request['again'] ?? null);

    if ($again) {
        $data['again'] = ws_talk_view_lines($viewer, (array) db_items("SELECT * FROM ws_messages
            WHERE channel_id = '" . (int) $talk['id'] . "' AND id IN (" . implode(',', $again) . ") ORDER BY id"));
    }

    $data = pg_assistant_talk_questions_kit($data);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');

    // An assistant's look at the screen waits for its text: the column
    // sends it with its next sync, which answers the look (ai_screen.php).
    if (ws_ai_screen_sync((int) $viewer['id'], $request)) {
        $data['look'] = true;
    }

    // The operations an open canvas of this person may take now.
    if ($open) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_live.php');
        $asks = ws_canvas_live_asks($open);
        $data += $asks ? array('canvas_asks' => $asks) : array();
    }

    if (!$data['running']) {
        $about = pg_assistant_panel_about($user, $viewer, (string) ($request['kind'] ?? ''), (int) ($request['id'] ?? 0), (string) ($request['view'] ?? ''));
        $data['context'] = pg_assistant_panel_context($talk, $viewer, $key, pg_assistant_panel_screen_tokens($about, (string) ($request['view'] ?? '')) + ws_talk_screen_view_tokens($request));
    }

    return array('status' => 'success', 'data' => $data);
}

/**
 * assistant_talk_piece: a piece of the person's own, waiting for a tab,
 * taken by the asking tab with what it draws (ws_talk_piece_open()); with
 * picture, the picture that tab drew, taken once
 * (ws_talk_piece_picture_take()).
 *
 * @param array $user    validate_user()
 * @param array $request piece; picture (a PNG's data address)
 * @return array a respond() answer: piece, or taken
 */
function pg_assistant_talk_piece($user, $request)
{
    $id = is_string($request['piece'] ?? null) ? $request['piece'] : '';

    if (is_string($request['picture'] ?? null)) {
        $taken = ws_talk_piece_picture_take($user, $id, $request['picture']);

        return $taken['ok'] ? array('status' => 'success', 'data' => array('taken' => true))
            : array('status' => 'error', 'message' => (string) $taken['error']);
    }

    $piece = ws_talk_piece_open((int) $user['id'], $id);

    return $piece ? array('status' => 'success', 'data' => array('piece' => $piece))
        : array('status' => 'error', 'message' => lang('This piece is drawn elsewhere or no longer waits.'));
}

/**
 * assistant_talk_canvas: the open canvas takes the operations an assistant
 * left for it, says what it did with them, or that it was closed
 * (canvas_live.php).
 *
 * @param array $user    validate_user()
 * @param array $request ws_canvas_live_action()'s
 * @return array a respond() answer
 */
function pg_assistant_talk_canvas_live($user, $request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_live.php');
    $told = ws_canvas_live_action(ws_viewer($user), $request);

    return ($told !== null) ? array('status' => 'success', 'data' => $told)
        : array('status' => 'error', 'message' => lang('These changes were taken by another canvas or no longer wait.'));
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
 * assistant_talk_short: the short answer to a line written while the
 * assistant works (assistant_talk_short.php), asked by the window that sees
 * the line is due one (ws_talk_added_now()).
 *
 * @param array $user    validate_user()
 * @param array $request assistant, id (the line)
 * @return array a respond() answer: short, '' for the mark alone
 */
function pg_assistant_talk_short($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_short.php');

    return array('status' => 'success', 'data' => array('short' => ws_talk_short($viewer, $talk, (int) ($request['id'] ?? 0))));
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

    return ws_talk_assistant_known($key) ? $key : '';
}

/**
 * Keeps the assistant chosen in the picker for the session.
 *
 * @param mixed $key ai | claude | model:<id>; anything else is not kept
 * @return void
 */
function pg_assistant_panel_choose($key)
{
    if (is_string($key) && ws_talk_assistant_known($key)) {
        $_SESSION['pg_assistant_panel_assistant'] = $key;
    }
}

/**
 * The picker's rows: each assistant with the time of its talk's newest
 * line ("15:06", "Yesterday 09:12"), '' for a talk not begun. Two queries
 * however many assistants there are, asked only when the column opens.
 *
 * @param array   $viewer     ws_viewer()
 * @param array[] $assistants pg_assistant_panel_assistants()
 * @return array[] key, name, avatar, last
 */
function pg_assistant_panel_lasts($viewer, $assistants)
{
    $talks = array();

    if ((count($assistants) > 1) && ws_talk_ready()) {
        // The oldest row of an assistant, as ws_talk_ids() gives it first.
        foreach ((array) db_items("SELECT c.assistant, MIN(c.id) AS id FROM ws_channels c
            INNER JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
            WHERE c.kind = 'assistant' AND c.created_by = '" . (int) $viewer['id'] . "'
            GROUP BY c.assistant") as $row) {
            $talks[(string) $row['assistant']] = (int) $row['id'];
        }
    }

    $times = array();

    if ($talks) {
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
 * assistant_talk_decide: Apply, Dismiss, Undo or Open as a flow on a proposal's card in
 * the column, for a change proposed in the person's own talk, through the
 * Workspace card's own actions (ws_talk_decide()); Undo on a design
 * proposal's card too (pg_design_ai_talk_decide()); "Open the task" or
 * Dismiss on a proposed task's card (ws_talk_task_decide()). With message_id and
 * all, "Apply all" or "Dismiss all" of that answer's waiting changes in the
 * one request (ws_talk_decide_all()); a design proposal is decided on its
 * own card.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, change_id, decision (apply, dismiss,
 *                       undo, open); or message_id, all, decision (apply, dismiss)
 * @return array a respond() answer: card and bulk (after open also flow_url,
 *               flow_id, notes and left), or cards, bulk and sentence; others
 *               (the answers whose cards closed with it: id, cards, bulk)
 */
function pg_assistant_talk_decide($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    $decision = is_string($request['decision'] ?? null) ? $request['decision'] : '';
    // The answer the card stands under: its job's leave card and "Go on" as
    // they stand after the decision come back with it.
    $job = function () use ($viewer, $talk, $request) {
        return array('job' => ws_talk_job_marks($viewer, $talk, (int) ($request['message_id'] ?? 0)));
    };

    if (!empty($request['all'])) {
        $done = ws_talk_decide_all($viewer, $talk, (int) ($request['message_id'] ?? 0), $decision);

        return $done['ok']
            ? array('status' => 'success', 'data' => array('cards' => $done['cards'], 'bulk' => $done['bulk'], 'sentence' => $done['sentence'], 'others' => $done['others']) + $job())
            : array('status' => 'error', 'message' => $done['error']);
    }

    // A task proposed in the talk (ws_ai_drafts): opened or set aside
    // through the channel's own actions.
    $task = ws_talk_task_of($request['change_id'] ?? '');

    if ($task > 0) {
        $done = ws_talk_task_decide($viewer, $talk, $task, $decision);

        return $done['ok']
            ? array('status' => 'success', 'data' => array_intersect_key($done, array_flip(array('card', 'cards', 'bulk', 'others'))) + $job())
            : array('status' => 'error', 'message' => $done['error']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');

    // A message to Kodpen drafted in the talk (ai_feedback.php): sent by the
    // card itself before, or dismissed.
    $feedback = ws_ai_feedback_of($request['change_id'] ?? '');

    if ($feedback > 0) {
        $done = ws_ai_feedback_decide($viewer, $talk, $feedback, $decision);

        return $done['ok']
            ? array('status' => 'success', 'data' => array('card' => $done['card']) + $job())
            : array('status' => 'error', 'message' => $done['error']);
    }

    // A design proposal's card (designer_ai_reach.php) names its proposal.
    $proposal = (function_exists('ws_design_ai') && ws_design_ai()) ? pg_design_ai_talk_proposal_of($request['change_id'] ?? '') : 0;
    $done = ($proposal > 0)
        ? pg_design_ai_talk_decide($viewer, $talk, $proposal, $decision)
        : ws_talk_decide($viewer, $talk, (int) ($request['change_id'] ?? 0), $decision);

    return $done['ok']
        // A design proposal's decision answers no row: the row the
        // answer's changes keep stays as it is.
        ? array('status' => 'success', 'data' => array_intersect_key($done, array_flip(array('card', 'cards', 'bulk', 'others', 'flow_url', 'left', 'flow_id', 'notes'))) + $job())
        : array('status' => 'error', 'message' => $done['error']);
}

/**
 * assistant_talk_leave: a button of a job's leave card in the column ("For
 * this job", "This time", "No", "Take it back"), for a job of the person's
 * own talk (ws_talk_leave_decide()). Answers the job's answer lines as
 * they stand after, so their cards and the leave card are drawn again.
 *
 * @param array $user    validate_user()
 * @param array $request assistant, request_id, choice (job, once, no, back)
 * @return array a respond() answer: applied, lines
 */
function pg_assistant_talk_leave($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = ($key !== '') ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    $done = ws_talk_leave_decide($viewer, $talk, (int) ($request['request_id'] ?? 0), is_string($request['choice'] ?? null) ? $request['choice'] : '');

    if (!$done['ok']) {
        return array('status' => 'error', 'message' => $done['error']);
    }

    $rows = $done['messages']
        ? (array) db_items("SELECT * FROM ws_messages WHERE channel_id = '" . (int) $talk['id'] . "' AND id IN (" . implode(',', array_map('intval', $done['messages'])) . ") ORDER BY id")
        : array();

    return array('status' => 'success', 'data' => array('applied' => (int) $done['applied'], 'lines' => ws_talk_view_lines($viewer, $rows)));
}

/**
 * The questions that wait in a talk (ws_talk_questions_view()).
 *
 * @param array       $viewer
 * @param array       $talk
 * @param string|null $known the stamp the screen holds
 * @return array|null
 */
function pg_assistant_talk_questions($viewer, $talk, $known = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');

    return ws_talk_questions_view($viewer, $talk, $known);
}

/**
 * An answer of the talk with what draws its questions: the script and its
 * words, only where a question waits or a line is an answered one's
 * (assets/js/pg_assistant_questions.js). The talk fetches the script with
 * the first of either.
 *
 * @param array $data lines, questions
 * @return array $data, with questions_kit (scripts, words) where one is drawn
 */
function pg_assistant_talk_questions_kit($data)
{
    if (empty($data['questions']['items']) && !array_filter(array_column((array) ($data['lines'] ?? array()), 'answer'))) {
        return $data;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions_screen.php');

    $data['questions_kit'] = array('scripts' => pg_js_bundle_urls('assets/js/pg_assistant_questions.min.js'), 'words' => ws_talk_questions_words());

    return $data;
}

/**
 * assistant_talk_answers: the answers to the questions an assistant asked
 * before a job, all in one call (ws_talk_questions_send()).
 *
 * @param array $user    from validate_user()
 * @param array $request assistant, request_id, answers (list of poll_id, option_ids, other_text), skip ("Go on without answering"); with a yes to the question about the screen: watch, place, screen_view, screen_form, screen_picture
 * @return array status, message, data (lines, questions, running, watch: the switch went on; a refusal: poll_id, questions)
 */
function pg_assistant_talk_answers($user, $request)
{
    $viewer = ws_viewer($user);
    $key = pg_assistant_panel_pick(pg_assistant_panel_assistants(ws_assistants()), $request['assistant'] ?? '');
    $talk = (($key !== '') && ws_talk_questions_on()) ? ws_talk_find($viewer, $key) : null;

    if (!$talk) {
        return array('status' => 'error', 'message' => lang('This assistant is not available.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');

    $done = ws_talk_questions_send($viewer, $talk, (int) ($request['request_id'] ?? 0), $request['answers'] ?? null, !empty($request['skip']), empty($request['watch']) ? null : $request);

    // A refusal brings the questions as they stand, for the screen to draw.
    if (!$done['ok']) {
        return array('status' => 'error', 'message' => $done['error'], 'data' => array('poll_id' => $done['poll_id'], 'questions' => ws_talk_questions_view($viewer, $talk)));
    }

    $rows = $done['messages']
        ? (array) db_items("SELECT * FROM ws_messages WHERE channel_id = '" . (int) $talk['id'] . "' AND id IN (" . implode(',', array_map('intval', $done['messages'])) . ") ORDER BY id")
        : array();

    return array('status' => 'success', 'data' => array(
        'lines'     => ws_talk_view_lines($viewer, $rows),
        'questions' => ws_talk_questions_view($viewer, $talk),
        'running'   => $done['request_id'] > 0,
        'watch'     => $done['watch'],
    ));
}

/**
 * Is the top bar's "Ask the assistant" button drawn? For a member of the
 * Workspace who may use the assistants (ws_user_may_use_assistants(), asked
 * for the person ws_rights() names) while the site has an assistant
 * switched on: Pinegrap AI or Claude with its application (the config row
 * init.php has already read), or a model assistant the column lists
 * (pg_assistant_panel_models()). An application agent is not one of them:
 * nobody talks with it here. The column itself asks
 * pg_assistant_panel_shown() on top of it.
 *
 * @param array|null $rights ws_rights() of the person, null without the Workspace
 * @param array|null $config the config row
 * @param bool       $models pg_assistant_panel_models()
 * @return bool
 */
function pg_assistant_panel_offered($rights, $config, $models)
{
    if (empty($rights['member'])) {
        return false;
    }

    // "May use assistants" switched off: no button and no account menu row.
    if (isset($rights['id']) && (!function_exists('ws_user_may_use_assistants') || !ws_user_may_use_assistants((int) $rights['id']))) {
        return false;
    }

    $config = is_array($config) ? $config : array();

    foreach (array('ws_ai', 'ws_claude') as $prefix) {
        if (((int) ($config[$prefix . '_enabled'] ?? 0) === 1) && ((int) ($config[$prefix . '_app_id'] ?? 0) > 0)) {
            return true;
        }
    }

    return (bool) $models;
}

/**
 * Is there a model assistant to talk with: the list the column draws
 * (ws_talk_assistants()), so the button is never drawn over an empty column
 * nor left out over a full one. No query while no model assistant passed
 * its test, one after that (ws_talk_model_rows()).
 *
 * @return bool
 */
function pg_assistant_panel_models()
{
    return (bool) ws_talk_model_rows();
}

/**
 * The top bar's button, a navbar-nav list printed just before the bell's:
 * a toggle of the Assistant column (#assistant_panel,
 * pg_assistant_panel_column()), pressed while it is open. Below 360 px
 * it is hidden (backend.src.css) and the account menu's item
 * (pg_assistant_panel_menu_row()) opens the column. It carries the record the
 * screen named (pg_assistant_panel_subject()), or else the list or report it
 * shows (pg_assistant_panel_view()), which the column's script reads.
 *
 * @param bool $open the column is open
 * @return string HTML
 */
function pg_assistant_panel_button($open = false)
{
    $label = h(lang('Ask the assistant'));

    return '
                <ul class="navbar-nav pg-assistant-nav">
                    <li class="nav-item no-popover" title="' . $label . '">
                        <button type="button" id="assistant_toggle" class="nav-link nav-link-sm no-popover" aria-controls="assistant_panel" aria-pressed="' . ($open ? 'true' : 'false') . '" data-pg-assistant-toggle' . pg_assistant_panel_screen_attributes() . '>
                            <span class="visually-hidden">' . $label . '</span>
                            <span class="bi bi-stars" aria-hidden="true"></span>
                        </button>
                    </li>
                </ul>';
}

/**
 * The account menu's item that opens the column, at every width: below
 * 360 px the bar has no room for the button, above it the menu names it too
 * (assets/js/pg_assistant_panel.js answers the click).
 *
 * @return string HTML
 */
function pg_assistant_panel_menu_row()
{
    return '
                            <li class="pg-assistant-menu-row"><a class="menu-item" href="#" role="button" aria-controls="assistant_panel" data-pg-assistant-open><i class="bi bi-stars" aria-hidden="true"></i><span class="pg-um-text">' . h(lang('Ask the assistant')) . '</span></a></li>';
}

/**
 * The record kinds a panel screen names to the Assistant column, each with the screen
 * that names it: the screen its tag opens (ws_refs_resolve()), and for a
 * page the panel's editor of it. A file (no screen of its own in the panel)
 * and the Workspace's own kinds (asked in the Workspace) are not here;
 * tests/assistant_panel_screen_test.php holds those with their reasons. Pure.
 *
 * @return array kind => screen file
 */
function pg_assistant_panel_kinds()
{
    return array(
        'order'          => 'view_order.php',
        'product'        => 'edit_product.php',
        'product_group'  => 'edit_product_group.php',
        'offer'          => 'edit_offer.php',
        'cart_quote'     => 'view_cart_quotes.php',
        'contact'        => 'edit_contact.php',
        'user_account'   => 'edit_user.php',
        'erp_account'    => 'edit_erp_account.php',
        'invoice'        => 'edit_erp_invoice.php',
        'waybill'        => 'edit_erp_waybill.php',
        'receipt'        => 'erp_receipt.php',
        'edoc'           => 'erp_inbox_document.php',
        'erp_quote'      => 'edit_erp_quote.php',
        'form'           => 'edit_submitted_form.php',
        'calendar_event' => 'edit_calendar_event.php',
        'booking'        => 'edit_booking.php',
        'page'           => 'edit_page.php',
    );
}

/**
 * A kind and an id as a record a screen may name, or null: a kind of
 * pg_assistant_panel_kinds() and an id above 0 (a record not yet saved has none).
 * Pure.
 *
 * @param mixed $kind
 * @param mixed $id
 * @return array|null kind, id
 */
function pg_assistant_panel_subject_of($kind, $id)
{
    if (!is_string($kind) || !isset(pg_assistant_panel_kinds()[$kind]) || !is_scalar($id) || !preg_match('/^[1-9][0-9]{0,9}$/', (string) $id)) {
        return null;
    }

    return array('kind' => $kind, 'id' => (int) $id);
}

/**
 * Names the record a screen shows, called before pg_page_shell() prints the
 * header: the top bar's button then carries its kind and id, and nothing
 * else of the screen. Another kind, or an id of 0, names nothing.
 *
 * @param string $kind a key of pg_assistant_panel_kinds()
 * @param int    $id
 * @return void
 */
function pg_assistant_panel_subject($kind, $id)
{
    pg_assistant_panel_subject_pair(pg_assistant_panel_subject_of($kind, $id), true);
}

/**
 * The attributes of a form that shows one record: when an assistant changes
 * the record while the screen is open, its fields take the new values, or a
 * line says that it changed (assets/js/pg_record_follow.js). Pure.
 *
 * @param string $kind  the record's kind as its tag names it, e.g. 'product'
 * @param int    $id
 * @param bool   $typed the form is drawn with what a refused save posted, so
 *                      nothing is written over it
 * @return string attributes with a leading space, '' for no record
 */
function pg_record_form_attributes($kind, $id, $typed = false)
{
    if (!preg_match('/^[a-z][a-z_]{0,29}$/', (string) $kind) || ((int) $id <= 0)) {
        return '';
    }

    return ' data-pg-records="' . $kind . ':' . (int) $id . '"' . ($typed ? ' data-pg-records-typed' : '');
}

/**
 * When a record was last saved and by whom, on the screen of a form that
 * joined (pg_record_form_attributes()): exchanged once the record was saved
 * again, and not because the time told from now reads otherwise.
 *
 * @param mixed  $timestamp Unix seconds; 0 for a record that has none
 * @param string $username  '' when not known
 * @return string HTML
 */
function pg_record_saved_html($timestamp, $username)
{
    $timestamp = (int) $timestamp;

    return '<span id="record_saved_' . $timestamp . '" data-pg-records-part="saved">'
        . (($timestamp > 0)
            ? '<span data-pg-records-time>' . get_relative_time(array('timestamp' => $timestamp)) . '</span>' . (((string) $username !== '') ? ' ' . h($username) : '')
            : '&mdash;')
        . '</span>';
}

/**
 * The record this request's screen named, or null; with $set, it is
 * replaced by $pair first.
 *
 * @param array|null $pair pg_assistant_panel_subject_of()
 * @param bool       $set
 * @return array|null kind, id
 */
function pg_assistant_panel_subject_pair($pair = null, $set = false)
{
    static $named = null;

    if ($set) {
        $named = $pair;
    }

    return $named;
}

/**
 * The button's attributes for a named record, '' for none. Pure.
 *
 * @param array|null $pair pg_assistant_panel_subject_of()
 * @return string HTML
 */
function pg_assistant_panel_subject_attributes($pair)
{
    if (!$pair) {
        return '';
    }

    return ' data-pg-assistant-kind="' . h($pair['kind']) . '" data-pg-assistant-id="' . (int) $pair['id'] . '"';
}

/**
 * What the column's about line shows of the record a screen named, or null
 * when it shows nothing: the kind must be one the person may tag
 * (ws_ref_types()) and the record one ws_refs_resolve() resolved for them,
 * still there. Nothing of the record but its label. Pure.
 *
 * @param array $types    ws_ref_types() of the asker
 * @param string $kind
 * @param int    $id
 * @param array  $resolved ws_refs_resolve() of the asker for that tag
 * @return array|null kind, id, label, icon
 */
function pg_assistant_panel_record_about($types, $kind, $id, $resolved)
{
    $pair = pg_assistant_panel_subject_of($kind, $id);

    if (!$pair || empty($types[$pair['kind']]['record'])) {
        return null;
    }

    $row = $resolved[$pair['kind'] . ':' . $pair['id']] ?? null;

    if (!is_array($row) || empty($row['known']) || !empty($row['gone']) || (trim((string) ($row['label'] ?? '')) === '')) {
        return null;
    }

    return array(
        'kind'  => $pair['kind'],
        'id'    => $pair['id'],
        'label' => trim((string) $row['label']),
        'icon'  => (string) ($types[$pair['kind']]['icon'] ?? ''),
    );
}

/**
 * The longest line a list or report screen names itself with, in
 * characters.
 */
if (!defined('PG_ASSISTANT_PANEL_VIEW_MAX')) {
    define('PG_ASSISTANT_PANEL_VIEW_MAX', 300);
}

/**
 * The list and report screens that name themselves to the column, each with
 * what an assistant reads it with: a record kind search_records looks for
 * (a key of ws_ref_types()), or report:<key> of ws_report_ai_catalogue()
 * that read_report reads. A screen whose rows or figures no tool reads is
 * not here; tests/assistant_panel_screen_test.php holds those with their reasons. Pure.
 *
 * The Visitors overview names the visitors report: its Traffic, Content and
 * Google Search sections are read_report's traffic, top_content and search,
 * under the same right.
 *
 * @return array screen file => source
 */
function pg_assistant_panel_view_screens()
{
    return array(
        'view_orders.php'          => 'order',
        'view_products.php'        => 'product',
        'view_offers.php'          => 'offer',
        'view_contacts.php'        => 'contact',
        'view_users.php'           => 'user_account',
        'view_submitted_forms.php' => 'form',
        'view_bookings.php'        => 'booking',
        'view_pages.php'           => 'page',
        'erp_invoices.php'         => 'invoice',
        'erp_accounts.php'         => 'erp_account',
        'erp_waybills.php'         => 'waybill',
        'erp_quotes.php'           => 'erp_quote',
        'view_order_report.php'    => 'report:sales',
        'visitors.php'             => 'report:visitors',
        'search_console.php'       => 'report:search',
        'view_not_found_log.php'   => 'report:not_found',
        'erp_vat_report.php'       => 'report:vat',
        'erp_profit.php'           => 'report:profit',
        'erp_aging.php'            => 'report:aging',
    );
}

/**
 * A source as one a screen may name, or ''. Pure.
 *
 * @param mixed $source
 * @return string
 */
function pg_assistant_panel_view_source_of($source)
{
    return (is_string($source) && in_array($source, pg_assistant_panel_view_screens(), true)) ? $source : '';
}

/**
 * The line a list or report screen names itself with: its name as its
 * heading reads, then each filter with a value as "Label: Value", joined by
 * a middle dot, on one line of at most PG_ASSISTANT_PANEL_VIEW_MAX characters
 * ("Orders · Status: Unpaid · Period: This month"). A filter left at its
 * "all" value is passed as '' and left out. A list's search text is never
 * passed: a name or an address typed there would go to the model. Pure.
 *
 * @param string $name    the screen's heading
 * @param array  $filters label => the value's label on the screen
 * @return string '' for no name
 */
function pg_assistant_panel_view_line($name, $filters)
{
    $clean = function ($text) {
        $text = is_scalar($text) ? html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8') : '';

        return trim((string) preg_replace('/[\s\x{00}-\x{1F}\x{7F}\x{2028}\x{2029}]+/u', ' ', $text));
    };

    $line = $clean($name);

    if ($line === '') {
        return '';
    }

    foreach ((is_array($filters) ? $filters : array()) as $label => $value) {
        $label = $clean($label);
        $value = $clean($value);

        if (($label !== '') && ($value !== '')) {
            $line .= ' · ' . $label . ': ' . $value;
        }
    }

    if (mb_strlen($line, 'UTF-8') > PG_ASSISTANT_PANEL_VIEW_MAX) {
        $line = rtrim(mb_substr($line, 0, PG_ASSISTANT_PANEL_VIEW_MAX - 1, 'UTF-8')) . '…';
    }

    return $line;
}

/**
 * A period's dates as the screen prints them, "1 Dec 2026 – 14 Dec 2026",
 * or one date when both are the same.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return string
 */
function pg_assistant_panel_view_dates($from, $to)
{
    $first = prepare_form_data_for_output((string) $from, 'date', false);

    return ((string) $from === (string) $to) ? $first : $first . ' – ' . prepare_form_data_for_output((string) $to, 'date', false);
}

/**
 * Names the list or report a screen shows, called before pg_page_shell()
 * prints the header: the top bar's button then carries the line
 * (pg_assistant_panel_view_line()) and the screen's source. A screen not in
 * pg_assistant_panel_view_screens() names nothing; a screen that names a record
 * (pg_assistant_panel_subject()) names no view.
 *
 * @param string      $name    the screen's heading
 * @param array       $filters label => value label, '' for a filter left at "all"
 * @param string|null $screen  the screen's file, null for the running script
 * @return void
 */
function pg_assistant_panel_view($name, $filters = array(), $screen = null)
{
    if ($screen === null) {
        $screen = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    }

    $source = pg_assistant_panel_view_screens()[$screen] ?? '';
    $line = pg_assistant_panel_view_line($name, $filters);

    pg_assistant_panel_view_named((($source !== '') && ($line !== '')) ? array('line' => $line, 'source' => $source) : null, true);
}

/**
 * The view this request's screen named, or null; with $set, it is replaced
 * by $view first.
 *
 * @param array|null $view line, source
 * @param bool       $set
 * @return array|null
 */
function pg_assistant_panel_view_named($view = null, $set = false)
{
    static $named = null;

    if ($set) {
        $named = $view;
    }

    return $named;
}

/**
 * The button's attributes for what the screen named: its record, or else
 * its view, or ''. Pure but for what the screen named.
 *
 * @return string HTML
 */
function pg_assistant_panel_screen_attributes()
{
    $pair = pg_assistant_panel_subject_pair();

    if ($pair) {
        return pg_assistant_panel_subject_attributes($pair);
    }

    $view = pg_assistant_panel_view_named();

    if (!$view) {
        return '';
    }

    return ' data-pg-assistant-view="' . h($view['line']) . '" data-pg-assistant-source="' . h($view['source']) . '"';
}

/**
 * The person's API scopes (api_owner_scopes()): what read_report lets the
 * assistant read for them.
 *
 * @param array $user validate_user()
 * @return string[]
 */
function pg_assistant_panel_owner_scopes($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('scopes');

    return api_owner_scopes($user);
}

/**
 * Whether the ERP module runs, as read_report asks it.
 *
 * @return bool
 */
function pg_assistant_panel_erp_on()
{
    return defined('ERP_ENABLED') && (ERP_ENABLED == true);
}

/**
 * What the column's about line shows of a list or report screen, or null
 * when it shows nothing: a list of a kind the person may tag
 * (ws_ref_types()), a report read_report would read for them (its scope
 * among theirs, an ERP report only while the ERP runs). The line itself is
 * the button's; this is the icon beside it. Pure.
 *
 * @param string   $source a value of pg_assistant_panel_view_screens()
 * @param array    $types  ws_ref_types() of the asker
 * @param string[] $scopes api_owner_scopes() of the asker
 * @param bool     $erp    the ERP module runs
 * @return array|null icon
 */
function pg_assistant_panel_view_about($source, $types, $scopes, $erp)
{
    $source = pg_assistant_panel_view_source_of($source);

    if ($source === '') {
        return null;
    }

    if (strpos($source, 'report:') !== 0) {
        if (empty($types[$source]['record'])) {
            return null;
        }

        return array('icon' => 'bi-list-ul');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

    $report = ws_report_ai_catalogue()[substr($source, 7)] ?? null;

    if (!$report || (!$erp && (strpos($report['route'], 'erp.') === 0)) || !in_array($report['scope'], (array) $scopes, true)) {
        return null;
    }

    return array('icon' => 'bi-bar-chart');
}
