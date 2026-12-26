<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The second half of an installation made with a design template.
 *
 * The installer (install/index.php) builds the site from the baseline
 * (includes/install/baseline.sql) and leaves a note in data/temp/: the
 * template, the site's language, whether the site came from the baseline,
 * the layouts of the widgets only the editor can build (made in the
 * installer's browser by StyleDesigner.starterTree()), the administrator the
 * design is written as, and the hash of a key it hands the installer's
 * screen. The screen then sends the key here, once the installation has
 * finished.
 *
 * This request runs as the site does (init.php): writing a design needs the
 * settings the site defines from its config row, which the installer never
 * defines. It publishes the template with its home page as the site's home
 * page. A note written before the baseline (a starter site's installation
 * still owing its template) also takes away the starter's pages and page
 * styles and what belonged only to them, then the menu items, common
 * regions and folders left with nothing: its template is written first,
 * with the old page names moved aside so the template's pages get their own
 * names, and when it cannot be written the names go back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_DESIGN_TEMPLATE')) {
    exit;
}

// Where the installer leaves the note. data/temp/ is not configurable, and
// the installer writes its progress files there too.
function pg_idt_marker_path()
{
    return dirname(__FILE__) . '/../data/temp/install_design_template.json';
}

// The answer, as JSON, and the end of the request. Anything a function
// printed along the way (a PHP notice) is thrown away so the screen can read
// the answer.
function pg_idt_answer($answer)
{
    pg_idt_session_name(false);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

// The page and design writers log under the signed-in user's name, the way
// the editor's save runs; this request has no sign-in, so the administrator's
// name stands in while it runs ($on) and is taken out of the session again
// before the answer ($on = false). A name that was already there is left
// alone.
function pg_idt_session_name($on, $name = '')
{
    static $set = false;
    if ($on) {
        if (!isset($_SESSION['sessionusername']) || $_SESSION['sessionusername'] === '') {
            $_SESSION['sessionusername'] = (string)$name;
            $set = true;
        }
    } elseif ($set) {
        unset($_SESSION['sessionusername']);
        $set = false;
    }
}

// The starter site's removal (pg_idt_remove_starter() and its leftovers).
require_once(dirname(__FILE__) . '/install_starter_removal.php');
// The upload folders of the template's forms (pg_idt_set_upload_folders()).
require_once(dirname(__FILE__) . '/install_upload_folders.php');
// A run the server killed, and the one that asks again.
if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(dirname(__FILE__)));
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_design_cut.php');

// ── The request ─────────────────────────────────────────────────────────────

ob_start();

// The note and the key, before anything else runs. Until the key matches,
// nobody learns anything but that there is nothing to do here.
$idt_key = isset($_POST['key']) ? (string)$_POST['key'] : '';
if (preg_match('/^[a-f0-9]{32}$/', $idt_key) !== 1) {
    pg_idt_answer(array('ok' => false, 'code' => 'key'));
}
$idt_path = pg_idt_marker_path();
$idt_found = pg_install_design_note($idt_path, $idt_key);
if ($idt_found['file'] === '') {
    pg_idt_answer(array('ok' => false, 'code' => ($idt_found['known'] ? 'key' : 'missing')));
}
// Held until this request ends, however it ends: a note taken by a run that
// was killed is free again. Read once more under it, since the run that held
// it may just have finished.
$idt_lock = pg_install_design_lock($idt_path);
if ($idt_lock !== false) {
    clearstatcache();
    $idt_found = pg_install_design_note($idt_path, $idt_key);
}
if (($idt_lock === false) || (!is_resource($idt_lock) && ($idt_found['file'] === $idt_path . '.running'))) {
    pg_idt_answer(array('ok' => false, 'code' => 'busy'));
}
if ($idt_found['file'] === '') {
    pg_idt_answer(array('ok' => false, 'code' => 'missing'));
}
$idt_note = $idt_found['note'];
// A day is plenty for an installation screen to send its second request.
if ((int)(isset($idt_note['created']) ? $idt_note['created'] : 0) < time() - 86400) {
    @unlink($idt_found['file']);
    pg_idt_answer(array('ok' => false, 'code' => 'expired'));
}
// The language the installer wrote: a starter site's (en, tr) or, for a site from the baseline,
// the one chosen on its Language step (a code of pg_software_language_codes()).
$idt_language = (isset($idt_note['language']) && is_string($idt_note['language']) && (preg_match('/^[a-z]{2}$/', $idt_note['language']) === 1)) ? $idt_note['language'] : 'en';
// A site from the baseline has no starter pages, styles, menu items, regions or folders to take
// away: nothing is moved aside and nothing removed.
$idt_baseline = !empty($idt_note['baseline']);

// Taken by this request. A second one (a double click, a retry while this
// runs) finds the lock held; a failure below puts the note back so the screen
// can try again.
if (($idt_found['file'] !== $idt_path . '.running') && !@rename($idt_found['file'], $idt_path . '.running')) {
    pg_idt_answer(array('ok' => false, 'code' => 'busy'));
}
$idt_state = array('done' => false, 'parked' => array());
register_shutdown_function(function () use (&$idt_state, $idt_path) {
    pg_idt_session_name(false);
    if ($idt_state['done']) return;
    // Ended before the template was written (a failed query ends the request
    // on its own): the old names go back and the note too.
    if ($idt_state['parked'] && isset(db::$con) && db::$con) {
        foreach ($idt_state['parked'] as $pid => $name) {
            db_q("UPDATE page SET page_name = ? WHERE page_id = ?", array((string) $name, (string) (int) $pid));
        }
    }
    if (is_file($idt_path . '.running')) @rename($idt_path . '.running', $idt_path);
});

// The site, in the language of its content: the template's pages are
// written in the language the rest of its content is in. The software's own
// index.php is not the site's, so init.php works the path out as for any
// other script under the software directory.
define('SOFTWARE_LANGUAGE', $idt_language);
define('NON_ROOT_INDEX', true);
require(dirname(__FILE__) . '/../init.php');

$idt_user = pg_load_user_row(isset($idt_note['user_id']) ? (int)$idt_note['user_id'] : 0);
if (!is_array($idt_user) || (int)$idt_user['role'] !== 0) {
    pg_idt_answer(array('ok' => false, 'error' => lang('The administrator of the installation could not be found.')));
}
pg_idt_session_name(true, $idt_user['username']);
$idt_template = pg_design_template(isset($idt_note['template']) ? (string)$idt_note['template'] : '');
if (!$idt_template) {
    pg_idt_answer(array('ok' => false, 'error' => lang('The template could not be found.')));
}

// A run before this one was cut after it had put the template in place: only
// its answer is missing.
$idt_written = (isset($idt_note['written']) && is_array($idt_note['written'])
    && ((int)db_value("SELECT COUNT(*) FROM style WHERE style_id = '" . (int)$idt_note['written']['style_id'] . "' AND style_name = '" . e($idt_note['written']['style_name']) . "'") > 0)) ? $idt_note['written'] : null;

// A finished run's note only answers: a design taken away since is not made again.
if (($idt_written === null) && ($idt_found['file'] === $idt_path . '.done')) {
    $idt_state['done'] = true;
    @unlink($idt_path . '.running');
    pg_idt_answer(array('ok' => false, 'code' => 'missing'));
}

if ($idt_written === null) {
    // All of the template or none of it: a killed run leaves an empty site. The
    // tables of a starter site may not take part, so its way stays as it was.
    if ($idt_baseline) {
        db("START TRANSACTION");
    }

    // Everything the starter site brought, and its page names out of the way.
    $idt_starter = $idt_baseline ? array() : pg_idt_starter_rows();
    $idt_page_ids  = $idt_baseline ? array() : array_map('intval', (array)db_values("SELECT page_id FROM page"));
    $idt_style_ids = $idt_baseline ? array() : array_map('intval', (array)db_values("SELECT style_id FROM style"));
    foreach ($idt_baseline ? array() : (array)db_items("SELECT page_id, page_name FROM page") as $idt_row) {
        $idt_state['parked'][(int)$idt_row['page_id']] = (string)$idt_row['page_name'];
    }
    if ($idt_page_ids) {
        db("UPDATE page SET page_name = CONCAT('pg-starter-', page_id) WHERE page_id IN (" . implode(',', $idt_page_ids) . ")");
    }

    $idt_result = pg_design_template_install($idt_template['id'], $idt_user, array(
        'starters' => (isset($idt_note['starters']) && is_array($idt_note['starters'])) ? $idt_note['starters'] : array(),
        'home'     => true,
        'look'     => isset($idt_note['look']) ? (string)$idt_note['look'] : '',
        'palette'  => isset($idt_note['palette']) ? (string)$idt_note['palette'] : '',
        // Nobody is visiting: the SEO job scores the pages (see the function).
        'seo'      => false,
    ));

    if (empty($idt_result['ok'])) {
        // The shutdown function puts the names and the note back.
        pg_idt_answer(array('ok' => false, 'error' => isset($idt_result['error']) ? $idt_result['error'] : lang('An error occurred')));
    }
    $idt_state['done'] = !$idt_baseline;
    $idt_state['parked'] = array();

    // The forms' upload fields: with nobody signed in, their save kept no folder.
    pg_idt_set_upload_folders(array_values($idt_result['pages']));

    // What Publish sets up for the template (its features, its sample
    // bookings) is set up here too, as the administrator the design is written
    // as; the run also notes the template for the set-up journey (its purpose,
    // its booking hours step).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
    pg_design_template_publish_run($idt_template, $idt_user);

    $idt_start_page = isset($idt_result['pages']['staff']) ? (int)$idt_result['pages']['staff'] : 0;
    // A site from the baseline answers no count, and the screen draws no removal line.
    $idt_removed = null;
    if (!$idt_baseline) {
        $idt_removed = pg_idt_remove_starter($idt_page_ids, $idt_style_ids, (int)$idt_result['style_id'], $idt_start_page);
        $idt_removed += pg_idt_remove_starter_leftovers($idt_starter);
    }

    // The "Order Shipped" e-mail of a new site, now that the starter's pages
    // (and the page of its own shipping e-mail) are gone.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
    $idt_mail = pg_install_order_shipped_mail($idt_language, (int)$idt_user['id']);

    $idt_written = array(
        'style_id'     => (int)$idt_result['style_id'],
        'style_name'   => (string)$idt_result['style_name'],
        'pages'        => $idt_result['pages'],
        'home_page_id' => (int)$idt_result['home_page_id'],
        'mail'         => (string)$idt_mail,
        'warnings'     => $idt_result['warnings'],
    );
    pg_install_design_written($idt_path . '.running', $idt_note, $idt_written);
    if ($idt_baseline) {
        db("COMMIT");
    }
} else {
    $idt_result = $idt_written;
    $idt_mail = $idt_written['mail'];
    $idt_removed = null;
}
$idt_state['done'] = true;

// The template was the last thing the installation owed: its state (kept while
// the note waited, so a cut request could still be posted again) ends here.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
if (pg_install_owed_settled_by_template(pg_restore_state_read())) {
    pg_restore_state_clear();
}

// For the screen that did not get this answer and asks again with its key.
unset($idt_note['starters']);
pg_install_design_written($idt_path . '.done', $idt_note, $idt_written);

@unlink($idt_path . '.running');

// The screen asks with this key for the search lines of the new pages.
require_once(dirname(__FILE__) . '/install_search_index_note.php');
$idt_search_key = pg_isi_note_write(pg_isi_note_path(), $idt_language, time());

$idt_home_name = ($idt_result['home_page_id'] > 0)
    ? (string)db_value("SELECT page_name FROM page WHERE page_id = '" . (int)$idt_result['home_page_id'] . "' LIMIT 1")
    : '';

log_activity(lang(array('string' => 'The design template "{var:1}" was installed', 'vars' => array($idt_result['style_name']))), (string)$idt_user['username']);

$idt_palettes = pg_design_palettes();
$idt_palette = isset($idt_note['palette']) ? (string)$idt_note['palette'] : '';

pg_idt_answer(array(
    'ok'       => true,
    'design'   => $idt_result['style_name'],
    'look'     => pg_design_look_label(isset($idt_note['look']) ? (string)$idt_note['look'] : ''),
    'palette'  => isset($idt_palettes[$idt_palette]) ? $idt_palettes[$idt_palette]['name'] : '',
    'pages'    => count($idt_result['pages']),
    'home'     => $idt_home_name,
    'removed'  => $idt_removed,
    'mail'     => in_array($idt_mail, array('enable', 'add'), true),
    'search'   => $idt_search_key,
    'warnings' => array_values(array_unique($idt_result['warnings'])),
));
