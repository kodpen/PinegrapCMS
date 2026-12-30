<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings over AJAX: one category of the settings modal.
 *
 *   GET  ?pane=security   the cards, as JSON carrying HTML
 *   POST pane=security    saves that category and answers in JSON
 *   POST ?page=security   the same save, sent from an open drawer of the page
 *                         settings_security.php
 *
 * The settings are a modal the panel can open from any screen, so there is no
 * page to render and no redirect to follow: the answer is always JSON, even
 * when something goes wrong. output_error() is put into its throwing mode for
 * that reason -- its error screen would reach the browser as "unexpected
 * token <" and the operator would be told nothing at all.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// A session that ended while the dialog stayed open (a sign-out in another
// tab, the session's lifetime): validate_user() sends the login screen, which
// the dialog reads as a broken answer and says only that the pane could not
// be loaded or saved. The expired answer says why, and the dialog reloads to
// the sign-in on it.
if (pg_session_user_id(isset($_SESSION) ? $_SESSION : array()) === 0) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    set_response_code(401);

    print json_encode(array(
        'status'  => 'error',
        'message' => lang('Your session has expired. Please sign in again.'),
        'expired' => true,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

$user = validate_user();

include_once('liveform.class.php');

define('PG_SETTINGS_ENTRY', true);

include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
include_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');
include_once(PG_FUNCTIONS_DIR . '/includes/settings/fragment.php');
include_once(PG_FUNCTIONS_DIR . '/includes/settings/search.php');
include_once(PG_FUNCTIONS_DIR . '/includes/settings/later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

// The door: a manager (role <= 2), or a holder of the Workspace settings
// right, who opens the Workspace categories alone. Anybody else is refused
// the way the settings have always refused them. Each pane is asked for again
// below, because a button that is not drawn is not a permission check.
$reader = pg_settings_reader($user);

if (!$reader['manager'] && !$reader['workspace']) {
    validate_area_access($user, 'manager');
}

header('Content-Type: application/json; charset=utf-8');

// Nothing here is cacheable: the answer is this operator's settings.
header('Cache-Control: no-store');


/**
 * Answer and stop.
 *
 * A read that let go of the session (pg_settings_pane_let_go()) first writes
 * back what its build took out of it: a message a connection left, a secret
 * shown once. The settings form is written back only when asked: a read
 * ends with it removed, but a pane build that failed handed nothing over, so
 * what a tool left in it waits for the next pane, as it did while the read
 * held the session.
 *
 * @param array $payload
 * @param int $status
 * @param bool $keep_form write the settings form back too
 */
function pg_settings_pane_respond($payload, $status = 200, $keep_form = false)
{
    global $pg_settings_pane_written;

    pg_session_settle($pg_settings_pane_written, $keep_form ? array() : array('software/liveforms/settings'));

    set_response_code($status);

    print json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}


/**
 * What to tell the operator when a card or a save gives up.
 *
 * output_error() writes for a screen and its message can carry markup -- a
 * "go back" link, most often -- which means nothing in a dialog nobody
 * navigated to, and which the notice would print as text.
 *
 * @param Throwable $error
 * @return string
 */
function pg_settings_pane_complaint($error)
{
    return trim(preg_replace('/\s+/', ' ', strip_tags($error->getMessage())));
}


/**
 * A sentence on its way to the dialog.
 *
 * The notice area sets its text, not its markup, and that is the right way
 * round: these sentences come from save modules, from tools that left one
 * behind on their way here, and -- through them -- from services like
 * Mailchimp. None of that belongs in the page as markup.
 *
 * Text is therefore what they are turned into. Tags are dropped rather than
 * shown: a notice that carries "<textarea>" would otherwise print the tag and
 * bury the DNS record inside it. Entities are decoded for the same reason --
 * a message escaped for a screen arrives here as "=&gt;" and there is no HTML
 * left for it to be escaped against.
 *
 * @param string $message
 * @return string
 */
function pg_settings_pane_words($message)
{
    return trim(html_entity_decode(strip_tags((string) $message), ENT_QUOTES, 'UTF-8'));
}


/**
 * Let go of the session before a read builds its cards.
 *
 * The build takes from 40 ms to many seconds (a site with agents and MCP
 * servers), and every other request of the browser -- the dashboard's
 * api.php calls beside the dialog, the search index -- waits in
 * session_start() for as long as this one holds the session. Everything the
 * gate needs (sign-in, role, token) has been read by now.
 *
 * @param bool $drop_form the pane read hands the settings form over and
 *                        removes it: the stored session drops it now, the
 *                        build still reads it
 */
function pg_settings_pane_let_go($drop_form)
{
    global $pg_settings_pane_written;

    $pg_settings_pane_written = pg_session_release($drop_form ? array(array('software', 'liveforms', 'settings')) : array());
}

$pg_settings_pane_written = null;

// From here on an error is a JSON error.
pg_error_throws(true);

$liveform = new liveform('settings');

// The dialog's search index: every category the reader may open, each card
// with its keywords and the labels it draws. Asked for once, on the search
// box's first use; it reads and writes nothing else.
if (!$_POST && isset($_GET['search'])) {

    // What a tool left in the form waits for the first pane, as before.
    pg_settings_pane_let_go(false);

    try {
        $index = pg_settings_search_build($user, $liveform);
    } catch (Throwable $error) {
        pg_settings_pane_respond(array('status' => 'error', 'message' => pg_settings_pane_complaint($error)), 500);
    }

    pg_settings_pane_respond(array('status' => 'success', 'index' => $index));
}

$pane = (isset($_REQUEST['pane']) && is_string($_REQUEST['pane'])) ? $_REQUEST['pane'] : '';

if (pg_settings_category($pane) === null) {
    pg_settings_pane_respond(array('status' => 'error', 'message' => lang('Page not found.')), 404);
}

// A category outside the reader's gate is neither drawn nor saved: a
// Workspace one for a manager without the Workspace settings right, any other
// for a holder of that right who is no manager.
if (!pg_settings_may_open($pane, $user, $reader)) {

    log_activity(pg_settings_category_is_workspace(pg_settings_category($pane))
        ? lang('access denied to the workspace settings')
        : lang('access denied because user attempted to access area for higher role'), $_SESSION['sessionusername'] ?? '');

    pg_settings_pane_respond(array('status' => 'error', 'message' => lang('Access denied') . '.'), 403);
}


// A part of the pane drawn when its drawer or row is first opened
// (includes/settings/later.php): behind the pane's gate, a read only.
if (!$_POST && isset($_GET['part'])) {

    pg_settings_pane_let_go(false);

    try {
        $part = pg_settings_pane_part($pane, $_GET['part'], $user, !isset($_GET['page']));
    } catch (Throwable $error) {
        pg_settings_pane_respond(array('status' => 'error', 'message' => pg_settings_pane_complaint($error)), 500);
    }

    if ($part === null) {
        pg_settings_pane_respond(array('status' => 'error', 'message' => lang('Page not found.')), 404);
    }

    pg_settings_pane_respond(array('status' => 'success', 'html' => $part));
}

if (!$_POST) {

    // A page left open across an update runs the panel script it loaded, and
    // the cards drawn now may need the one served now: their buttons would
    // then do nothing. The dialog sends the stamp its page was drawn with
    // (pg_settings_pane_url()); a different one gets a line with a Reload
    // button instead of the cards. Whatever a tool left in the form (its
    // notices and warnings) stays there for the reloaded page's first pane.
    $category = pg_settings_category($pane);

    if (pg_js_stamp_stale(isset($_GET['v']) ? $_GET['v'] : '', pg_js_bundle_stamp('assets/js/backend.min.js'))) {
        pg_settings_pane_respond(array(
            'status'      => 'success',
            'pane'        => $pane,
            'title'       => $category['label'],
            'description' => $category['description'],
            'icon'        => $category['icon'],
            'sections'    => array(),
            'html'        => '
<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3" role="alert">
    <span class="flex-grow-1"><i class="bi bi-arrow-clockwise me-2" aria-hidden="true"></i>' . h(lang('The panel was updated after this page was opened.')) . '</span>
    <button type="button" class="btn btn-solid theme-warning btn-sm" onclick="window.location.reload()">' . h(lang('Reload')) . '</button>
</div>',
            'modals'      => '',
            'scripts'     => '',
            'meta'        => '',
            'token'       => (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : ''),
        ));
    }

    // The dialog reads the pane again right before it posts a save, to see what
    // changed while it stood open. That read hands nothing over and puts
    // nothing away: what waits for the next real read stays in the session.
    if (isset($_GET['again'])) {

        pg_settings_pane_let_go(false);

        $kept = $_SESSION;

        try {
            $redrawn = pg_settings_fragment($pane, $user, $liveform);
        } catch (Throwable $error) {
            $_SESSION = $kept;
            pg_settings_pane_respond(array('status' => 'error', 'message' => pg_settings_pane_complaint($error)), 500, true);
        }

        $_SESSION = $kept;

        pg_settings_pane_respond(array('status' => 'success', 'html' => $redrawn['html'], 'modals' => $redrawn['modals']), 200, true);
    }

    pg_settings_pane_let_go(true);

    try {
        $fragment = pg_settings_fragment($pane, $user, $liveform);

    } catch (Throwable $error) {
        pg_settings_pane_respond(array('status' => 'error', 'message' => pg_settings_pane_complaint($error)), 500, true);
    }

    // What a tool left in this form on its way here. cloudflare.php and
    // software_update.php finish on a screen of their own and send the
    // operator back to the settings with a
    // sentence to read; there is no settings screen left to read it on, so the
    // dialog is handed it with the first pane it asks for.
    $notices  = array();
    $errors   = array();
    $warnings = array();

    foreach ($liveform->get_notices() as $notice) {
        $notices[] = pg_settings_pane_words($notice);
    }

    foreach ($liveform->get_errors() as $error) {
        $errors[] = pg_settings_pane_words($error);
    }

    // A save that reloaded the page (a new panel language) left its warnings
    // here as well; the dialog shows them in a tone of their own.
    foreach ($liveform->get_warning_messages() as $warning) {
        $warnings[] = pg_settings_pane_words($warning);
    }

    // The form the cards were drawn from is done with. get_warnings() and
    // output_notices() read the session without clearing it, so anything left
    // here would come back on every opening -- removing it is what makes the
    // hand-over above happen exactly once.
    $liveform->remove_form();

    pg_settings_pane_respond(array(
        'status'      => 'success',
        'notices'     => $notices,
        'errors'      => $errors,
        'warnings'    => $warnings,
        'pane'        => $pane,
        'title'       => $category['label'],
        'description' => $category['description'],
        'icon'        => $category['icon'],
        'sections'    => $fragment['sections'],
        'html'        => $fragment['html'],
        'modals'      => $fragment['modals'],
        'scripts'     => $fragment['scripts'],
        'meta'        => $fragment['meta'],
        // A fresh token with every pane: the one the modal was opened with may
        // have been spent by a save in another tab, and the modal stays open
        // across many saves.
        'token'       => (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : ''),
    ));
}


// ── the save ─────────────────────────────────────────────────────────────

// Same check the screens use. It answers with a screen of its own, which is no
// use here, so the comparison is made directly and refused in JSON. A token
// posted as a list never matches; cast, it logged "Array to string conversion".
if (
    !isset($_POST['token'])
    || !is_string($_POST['token'])
    || !isset($_SESSION['software']['token'])
    || !hash_equals((string) $_SESSION['software']['token'], (string) $_POST['token'])
) {
    pg_settings_pane_respond(array(
        'status'  => 'error',
        'message' => lang('Your session has expired. Please sign in again.'),
        'expired' => true,
    ), 403);
}

try {
    $scheme = pg_settings_apply($pane, $user, $liveform);

} catch (Throwable $error) {
    pg_settings_pane_respond(array('status' => 'error', 'message' => pg_settings_pane_complaint($error)), 500);
}

// A save that marked a field did not save, and must not be answered with
// "saved". A module marks rather than throws when the value is the operator's
// mistake and not the software's: Mailchimp's checks its key, its list and its
// store against Mailchimp itself and marks whichever one the service refused.
//
// The messages go up as they are and the pane is deliberately NOT read again:
// the marks live in the form, but repainting from storage would take away
// everything the operator has just typed -- which is the very thing they need
// in front of them to fix it.
if ($liveform->check_form_errors()) {

    $errors = array();

    foreach ($liveform->get_errors() as $error) {
        $errors[] = pg_settings_pane_words($error);
    }

    // The marked fields by name, so the dialog can mark them in view and
    // focus the first; an object even when empty.
    $fields = array();
    $state  = isset($_SESSION['software']['liveforms'][$liveform->form][$liveform->index]) ? $_SESSION['software']['liveforms'][$liveform->form][$liveform->index] : array();

    foreach (pg_settings_marked_fields($state) as $name => $sentence) {
        $fields[$name] = pg_settings_pane_words($sentence);
    }

    $liveform->remove_form();

    pg_settings_pane_respond(array(
        'status' => 'invalid',
        'pane'   => $pane,
        'errors' => $errors,
        'fields' => $fields ? $fields : new stdClass(),
        'drawer' => pg_settings_drawer_refused(),
        'token'  => (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : ''),
    ));
}

$saved_row = pg_settings_config_row(true);

// A save that changed the software language leaves the page behind the dialog,
// and the dialog's own frame, in the language they were drawn in. The dialog
// reloads the page at this pane instead, so everything speaks the new one.
$relocalize = pg_software_language_changed(
    lang(array('info' => true)),
    defined('ENFORCEMENT_SOFTWARE_LANGUAGE') ? (string) ENFORCEMENT_SOFTWARE_LANGUAGE : '',
    isset($saved_row['software_language']) ? (string) $saved_row['software_language'] : '',
    defined('DEFAULT_SOFTWARE_LANGUAGE') ? (string) DEFAULT_SOFTWARE_LANGUAGE : ''
);

// The same confirmation the screen printed. The save modules do not add it --
// they only speak up about what they could not do -- so it is added here, where
// a save is known to have finished. After a language change it is said in the
// new language: it is read on the reloaded page.
// A post that only tested stored nothing: its own notice is all it says
// (pg_settings_saved_line()).
$saved_line = pg_settings_saved_line($relocalize);

if ($saved_line !== '') {
    $liveform->add_notice($saved_line);
}

// Saved from a drawer of a settings page: the page goes where its own post
// would have sent it, and draws the notices and warnings left in the form.
$page = pg_settings_page_of(isset($_GET['page']) ? $_GET['page'] : null, $pane);

if ($page !== '') {
    pg_settings_pane_respond(array(
        'status' => 'success',
        'pane'   => $pane,
        'go'     => (pg_settings_go() !== '') ? pg_settings_go() : ($scheme . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . $page),
        'token'  => (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : ''),
    ));
}

// The page is reloaded and the dialog asks for the pane again; that read hands
// the notices over and removes the form, so it stays until then.
if (($relocalize !== '') && ($scheme === URL_SCHEME)) {
    pg_settings_pane_respond(array(
        'status'     => 'success',
        'pane'       => $pane,
        'notices'    => array(),
        'relocalize' => true,
        'token'      => (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : ''),
    ));
}

// The notices the save left behind, read out of the form rather than shown on a
// page that is never rendered. Removing the form is what stops them coming back
// on the next pane -- get_warnings() and output_notices() read the session, they
// do not clear it.
$notices = array();

foreach ($liveform->get_notices() as $notice) {
    $notices[] = pg_settings_pane_words($notice);
}

// What a save module could not do beside the save itself (add_warning()): a
// refused Paraşüt code, a maintenance allow list open to everyone. Dropped
// with the form, they would leave only "saved" on screen.
$warnings = array();

foreach ($liveform->get_warning_messages() as $warning) {
    $warnings[] = pg_settings_pane_words($warning);
}

$liveform->remove_form();

pg_settings_pane_respond(array(
    'status'   => 'success',
    'pane'     => $pane,
    'notices'  => $notices,
    'warnings' => $warnings,
    // Secure Mode can be switched on by the save that just ran. The dialog
    // cannot go on talking to the old scheme: say where the panel lives now
    // and let it move the whole screen there.
    // A card button that started a service's sign-in (pg_settings_go())
    // sends the screen there the same way.
    'reload'   => (($scheme !== URL_SCHEME)
        ? ($scheme . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/welcome.php')
        : pg_settings_go()),
    'meta'     => pg_settings_last_modified($saved_row),
    'token'    => (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : ''),
));
