<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One settings category: the flow every one of them shares.
 *
 * Included at script scope by the thin wrapper that names the category, so the
 * markup and the save code moved out of settings.php run in exactly the
 * variable scope they always did -- which is why none of it had to be rewritten
 * when the screen was split on 2026-09-12.
 *
 * The wrapper has already run init.php and named the category:
 *
 *     include('init.php');
 *     define('PG_SETTINGS_KEY', 'security');
 *     include('includes/settings/screen.php');
 *
 * A category module fills these, all optional but $pg_settings_cards:
 *
 *     $pg_settings_cards[]        one entry per card, in reading order
 *     $pg_settings_modals[]       markup printed outside the form
 *     $pg_settings_scripts[]      scripts printed after the form
 *     $pg_settings_head           markup for <head>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_KEY')) {
    exit;
}

$user = validate_user();

include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

// Opens the category modules and the registry. Nothing under
// includes/settings/ runs without it.
define('PG_SETTINGS_ENTRY', true);

include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
include_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');

$pg_settings_key      = (string) PG_SETTINGS_KEY;

// Where this screen posts to and returns to. Built from the key rather than
// from the request, so nothing a visitor sends can steer it. A category that
// became a tab keeps its page, which opens that tab.
$pg_settings_self = pg_settings_url($pg_settings_key);

// The tab a category with tabs opens on ('' for its first): the old page of
// a category that became one of its tabs names it.
$pg_settings_tab = '';
$pg_settings_moved = pg_settings_moved_categories();

if (isset($pg_settings_moved[$pg_settings_key])) {
    $pg_settings_tab = $pg_settings_moved[$pg_settings_key][1];
    $pg_settings_key = $pg_settings_moved[$pg_settings_key][0];
}

$pg_settings_category = pg_settings_category($pg_settings_key);

if ($pg_settings_category === null) {
    output_error(lang('Page not found.'));
}

// The gate, asked on this side of the include, so every category is protected
// whether or not a list chose to draw its link: a Workspace category opens for
// a holder of the Workspace settings right, every other one for role <= 2
// (Administrator, Designer, Manager).
if (!pg_settings_may_open($pg_settings_key, $user)) {

    if (pg_settings_category_is_workspace($pg_settings_category)) {
        log_activity(lang('access denied to the workspace settings'), $_SESSION['sessionusername'] ?? '');
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    validate_area_access($user, 'manager');
}

// The category as this reader sees it: a category with tabs keeps the tabs
// the reader may open.
$pg_settings_reader   = pg_settings_reader($user);
$pg_settings_category = pg_settings_category_for_reader($pg_settings_category, $pg_settings_reader);

$liveform = new liveform('settings');

$pg_settings_cards       = array();
$pg_settings_modals      = array();
$pg_settings_scripts     = array();
$pg_settings_head        = '';

// No outer dialog on this page: a card's drawer is Bootstrap's (drawer.php).
$pg_settings_in_dialog = false;


if (!$_POST) {

    // Every value the cards read, prepared exactly as before the split. A
    // Workspace category reads none of it, and its reader may be no manager.
    if (pg_settings_category_reads_prep($pg_settings_category, $pg_settings_reader)) {
        include(PG_FUNCTIONS_DIR . '/includes/settings/prep.php');
    }

    // The cards themselves.
    include(PG_FUNCTIONS_DIR . '/includes/settings/' . $pg_settings_key . '.php');

    // Back from a service's page of Connections that this category's card
    // led to, once the service was completed there (connections.php): a line
    // saying what was connected. A Connect's own message is shown here unless
    // a card read it already (Mailboxes, Backups).
    if (isset($_SESSION['software']['settings_returned']['category'])
        && ($_SESSION['software']['settings_returned']['category'] === $pg_settings_key)) {

        $pg_settings_returned = (string) $_SESSION['software']['settings_returned']['text'];
        unset($_SESSION['software']['settings_returned']);

        $pg_settings_returned_flash = function_exists('pg_connect_flash_take') ? pg_connect_flash_take() : null;

        if (is_array($pg_settings_returned_flash)) {
            $pg_settings_returned = $pg_settings_returned_flash['text'];
        }

        if ($pg_settings_returned !== '') {
            $liveform->add_notice(h($pg_settings_returned));
        }
    }

    // ── the section chips ────────────────────────────────────────────────
    //
    // A category holds between one and six cards, which is few enough that a
    // rail down the side would be a column spent on a list you can already
    // see. The chips say the same thing in the toolbar and double as the
    // #hash a deep link arrives on.
    $pg_settings_chips = '';

    if (count($pg_settings_category['sections']) > 1) {

        foreach ($pg_settings_category['sections'] as $pg_settings_section_id => $pg_settings_section_label) {

            $pg_settings_chips .=
                '<a class="pg-button pg-button-ghost pg-button-sm" href="#' . h($pg_settings_section_id) . '" data-pgset="' . h($pg_settings_section_id) . '">'
                . h($pg_settings_section_label) . '</a>';
        }
    }

    // ── the category switcher ────────────────────────────────────────────
    //
    // Same list the hub and the Settings menu draw from. It is the primary
    // control of the bar because moving between categories is what an
    // operator does most on these screens. The links (and Previous/Next below)
    // carry data-pg-settings-page: without it the panel-wide handler turns a
    // link to a settings screen into "open the dialog" over this page.
    $pg_settings_switcher = '';

    // The categories this reader may open, and no others.
    $pg_settings_open = pg_settings_categories_for($user);

    foreach ($pg_settings_open as $pg_settings_other_key => $pg_settings_other) {

        $pg_settings_switcher .=
            '<li><a class="menu-item' . (($pg_settings_other_key === $pg_settings_key) ? ' active" aria-current="page' : '') . '"'
            . ' href="' . h(pg_settings_url($pg_settings_other_key)) . '" data-pg-settings-page>'
            . '<i class="bi ' . h($pg_settings_other['icon']) . ' me-3" aria-hidden="true"></i>'
            . h($pg_settings_other['label']) . '</a></li>';
    }

    // Previous and next, so a category can be read through without going back
    // to the hub between each one.
    $pg_settings_keys  = array_keys($pg_settings_open);
    $pg_settings_index = array_search($pg_settings_key, $pg_settings_keys, true);

    $pg_settings_prev = ($pg_settings_index > 0) ? $pg_settings_keys[$pg_settings_index - 1] : '';
    $pg_settings_next = ($pg_settings_index < (count($pg_settings_keys) - 1)) ? $pg_settings_keys[$pg_settings_index + 1] : '';

    $pg_settings_step_links = '';

    foreach (array(array($pg_settings_prev, 'bi-chevron-left', lang('Previous')), array($pg_settings_next, 'bi-chevron-right', lang('Next'))) as $pg_settings_step) {

        if ($pg_settings_step[0] === '') {
            $pg_settings_step_links .= '<button type="button" class="pg-icon-button opacity-50" disabled="disabled" aria-label="' . h($pg_settings_step[2]) . '"><i class="bi ' . $pg_settings_step[1] . '" aria-hidden="true"></i></button>';
            continue;
        }

        $pg_settings_step_category = pg_settings_category($pg_settings_step[0]);

        $pg_settings_step_links .=
            '<a class="pg-icon-button no-popover" data-bs-toggle="tooltip"'
            . ' title="' . h($pg_settings_step_category['label']) . '"'
            . ' aria-label="' . h($pg_settings_step[2] . ': ' . $pg_settings_step_category['label']) . '"'
            . ' href="' . h(pg_settings_url($pg_settings_step[0])) . '" data-pg-settings-page>'
            . '<i class="bi ' . $pg_settings_step[1] . '" aria-hidden="true"></i></a>';
    }

    // ── the cards ────────────────────────────────────────────────────────
    //
    // A card is a whole grid column, id and width and all, exactly as it was
    // when the sixteen of them shared one screen. Nothing wraps them here: a
    // column inside a column is a card with two sets of gutters and a width
    // that does not answer to its own class.
    $pg_settings_body = implode('', $pg_settings_cards);

    // ── autofill ─────────────────────────────────────────────────────────
    //
    // A password manager puts the saved user name into a field it reads as a
    // user name or an e-mail address, and on these screens that lands in the
    // support address, or the Hostname and Username of a drawer, gets saved
    // with everything else, and nobody notices until mail stops arriving.
    //
    // So every control the screen draws is marked, the cards and what they
    // hand over beside the form (a drawer, a sheet) alike, by the pass the
    // dialog uses (drawer.php). The toolbar's filter box is drawn outside
    // both, so it carries the token itself. The page's script holds the
    // fields shut and puts a fill back (pgSettingsFill, backend.src.js).
    $pg_settings_body = pg_settings_stamp_autocomplete($pg_settings_body);
    $pg_settings_modals_html = pg_settings_stamp_autocomplete(implode('', $pg_settings_modals));

    // ── a refused save ───────────────────────────────────────────────────
    //
    // The cards above are drawn from the database. After a save a module
    // refused, what was typed is put back over them and the refused fields
    // are marked, as the dialog does; otherwise every other edit was gone
    // and the refused field showed the stored value again, unmarked.
    $pg_settings_typed = isset($_SESSION['software']['pg_settings_typed'][$pg_settings_key]) ? $_SESSION['software']['pg_settings_typed'][$pg_settings_key] : null;
    unset($_SESSION['software']['pg_settings_typed'][$pg_settings_key]);

    $pg_settings_state = isset($_SESSION['software']['liveforms'][$liveform->form][$liveform->index]) ? $_SESSION['software']['liveforms'][$liveform->form][$liveform->index] : array();
    $pg_settings_marked = array();

    // Plain sentences, as the dialog is given them: the mark prints text.
    foreach (pg_settings_marked_fields($pg_settings_state) as $pg_settings_name => $pg_settings_sentence) {
        $pg_settings_marked[$pg_settings_name] = trim(html_entity_decode(strip_tags($pg_settings_sentence), ENT_QUOTES, 'UTF-8'));
    }

    // Every sentence of the refusal: a drawer opened again over the page says
    // those no field of its own says.
    $pg_settings_sentences = array();

    foreach ($liveform->get_errors() as $pg_settings_sentence) {
        $pg_settings_sentences[] = trim(html_entity_decode(strip_tags((string) $pg_settings_sentence), ENT_QUOTES, 'UTF-8'));
    }

    $pg_settings_restore = '';

    if (is_array($pg_settings_typed) || $pg_settings_marked) {
        // Run at DOM ready after the category scripts, so the parts of a
        // card that a box or a list opens follow the restored values.
        $pg_settings_restore = '
    <script>
        $(function () {
            pgSettingsRestore(document.getElementById("pg_settings_sections").closest("form"), ' . json_encode(array(
                'values' => is_array($pg_settings_typed) ? (object) pg_settings_typed_restorable($pg_settings_typed, $pg_settings_body . $pg_settings_modals_html) : null,
                'fields' => (object) $pg_settings_marked,
                'errors' => $pg_settings_sentences,
            ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PARTIAL_OUTPUT_ON_ERROR) . ');
        });
    </script>';
    }

    $output =
    pg_page_shell(array(
        'title'         => lang('Site Settings') . ' - ' . $pg_settings_category['label'],
        'extra classes' => 'setting pg-measure-edit',
        'icon'          => 'setting',
        'heading'       => $pg_settings_category['label'],
        'heading_description' => $pg_settings_category['description'],
        'head'          => $pg_settings_head,
    )) . '
<main id="content" class="container-fluid">
    <div class="row gy-5">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            <!--
                Return presses the first submit button of the form in tree
                order, buttons joined by form="..." included. The drawers
                below hold such buttons (a mailbox\'s "Remove mailbox"), so
                this nameless one stands before them and Return saves.
            -->
            <button type="submit" form="pg_settings_page_form" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
            ' . $pg_settings_modals_html . '

            <div class="pg-toolbar d-flex flex-wrap align-items-center gap-3 mb-5">
                <div class="pg-menu-wrap">
                    <button class="pg-button pg-button-quiet pg-menu-caret no-popover" type="button" data-bs-toggle="menu" aria-expanded="false">
                        <i class="bi ' . h($pg_settings_category['icon']) . '" aria-hidden="true"></i>' . h($pg_settings_category['label']) . '
                    </button>
                    <ul class="menu">' . $pg_settings_switcher . '</ul>
                </div>
                <span class="pg-text-meta d-none md:d-inline">' . h(lang(array(
                    'string' => '{var:1} section{suffix:1}, saved together',
                    'vars'   => count($pg_settings_category['sections']),
                    'suffix' => ((count($pg_settings_category['sections']) == 1) ? '' : 's'),
                ))) . '</span>
                <div class="pg-toolbar-grow d-flex flex-wrap gap-1">' . $pg_settings_chips . '</div>
                <label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search">
                    <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" id="pg_settings_filter" class="form-ghost" placeholder="' . h(lang('Search in this page')) . '" aria-label="' . h(lang('Search in this page')) . '" autocomplete="pg-no-autofill" />
                </label>
                <span id="pg_settings_filter_status" class="visually-hidden" role="status" aria-live="polite" data-pg-count="' . h(lang('{var:1} of {var:2} sections shown')) . '" data-pg-empty="' . h(lang('No section matches.')) . '"></span>
                <div class="d-flex gap-1">' . $pg_settings_step_links . '</div>
            </div>

            <form name="form" id="pg_settings_page_form" action="' . h($pg_settings_self) . '" method="post" autocomplete="off" data-pgfilled="' . h(lang('A password manager filled in a field nobody was editing, so it has been put back.')) . '" data-pgfilledlist="' . h(lang('Put back: {var:1}.')) . '" data-pgsave="settings_pane.php?' . h(http_build_query(array('pane' => $pg_settings_key, 'page' => (string) PG_SETTINGS_KEY), '', '&')) . '" data-pgfailed="' . h(lang('The request could not be completed. Please try again.')) . '" data-pgclose="' . h(lang('Close')) . '">
                <!--
                    Return in a text field presses the first submit button of
                    the form. This one stands first and has no name, so Return
                    saves like the Save button below and never presses a card
                    button such as "New address" or "Update Bot IP Lists".
                -->
                <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
                <!--
                    The following two fields are used to workaround a Safari bug where it incorrectly
                    autofills the member id label field and payment service password field.
                    https://discussions.apple.com/thread/5476502
                    https://discussions.apple.com/thread/6027332
                -->
                <!--
                    A decoy text field, and deliberately NO decoy password: a hidden
                    password input is what tells a password manager the form is a
                    sign-in form, and it answers by writing the saved username into
                    whichever field it takes for the username box.
                -->
                <input id="fake_user_name" name="fake_user[name]" style="position:absolute; top:-100px;" type="text" tabindex="-1" aria-hidden="true" value="No Autofill for Site Settings">
                ' . get_token_field() . '
                ' . pg_settings_release_field() . '

                <div class="pg-set-masonry pg-settings-body" id="pg_settings_sections">
                    ' . $pg_settings_body . '
                </div>

                <input type="hidden" id="submitted_button_field" name="submitted_button_field" value="submit" />

                <nav class="buttons navigation position-sticky" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap">
                            <button type="submit" id="create_button" name="submit_save" value="Save" class="pg-button pg-button-fill"><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                        </div>
                    </div>
                </nav>
            </form>
        </div>
    </div>
    <script>
        $(function () {
            initSettingsAnchors();
            initSettingsFilter();
        });
    </script>
    ' . implode('', $pg_settings_scripts) . $pg_settings_restore . '
</main>' .
    output_footer();

    print $output;

    $liveform->remove_form('settings');

} else {

    validate_token_field();

    // Helper function to get POST value or NULL if not set
    function post_value($key) {
        return array_key_exists($key, $_POST) ? (is_string($_POST[$key]) ? pg_email_one_spelling($_POST[$key]) : $_POST[$key]) : NULL;
    }

    // Only this category's writes run. Nothing else on the site's settings can
    // be touched by a form that did not carry it -- which is what the single
    // form used to do, and what silently reset three affiliate fields and the
    // barcode label size on every save. A list where the cards draw one value
    // refuses the save before the module reads anything, and so does a form
    // drawn before an update, which lacks the settings the update brought.
    $pg_settings_outdated = pg_settings_refuse_outdated($liveform, true);

    if (!$pg_settings_outdated && !pg_settings_refuse_lists($pg_settings_key, $liveform)) {
        // The config row before the module writes it; the audit trail keeps
        // the columns this category's save changed.
        $pg_settings_audit_before = pg_audit_fetch('config');

        $pg_settings_refused_before = pg_db_refused();

        include(PG_FUNCTIONS_DIR . '/includes/settings/' . $pg_settings_key . '.save.php');

        // What was written beside the refused setting stays in the audit trail.
        if (pg_settings_mark_refused($liveform, $pg_settings_refused_before)) {
            pg_audit_record('update', 'config', 0, $pg_settings_audit_before, $pg_settings_key);
        }
    }

    // The Site Log line names the category in the panel language; the key
    // stands in for one the registry does not know.
    $pg_settings_log_category = pg_settings_category($pg_settings_key);
    $pg_settings_log_name = (($pg_settings_log_category !== null) && ((string) ($pg_settings_log_category['label'] ?? '') !== '')) ? (string) $pg_settings_log_category['label'] : (string) $pg_settings_key;
    $pg_settings_log_line = lang(array('string' => 'the {var:1} settings were modified', 'vars' => $pg_settings_log_name));

    // A module that marked an error wrote nothing and returned early; neither
    // the log nor the confirmation may say otherwise. The errors stay in the
    // form and are printed by output_errors() on the screen the redirect
    // below lands on.
    // A post that only tested (pg_settings_stored_nothing()) stored nothing
    // either: its own notice is all it says.
    if (!$liveform->check_form_errors() && !pg_settings_stored_nothing()) {

        log_activity($pg_settings_log_line, $_SESSION['sessionusername']);

        if (isset($pg_settings_audit_before)) {
            pg_audit_record('update', 'config', 0, $pg_settings_audit_before, $pg_settings_key);
        }

        // System Status tiles link here; the next draw shows the saved state.
        pg_system_status_forget();

        $liveform->add_notice(pg_settings_saved_line());

    } elseif ($liveform->check_form_errors() && !$pg_settings_outdated) {
        // What was typed, for the redrawn screen to put back. Not from a form
        // of another release: a box it did not have would come back unticked.
        $_SESSION['software']['pg_settings_typed'][$pg_settings_key] = pg_settings_typed_values($_POST);
    }

    // The General screen can change the scheme in the same request, so the
    // redirect has to use the one just chosen rather than the one this request
    // arrived on.
    $pg_settings_scheme = isset($url_scheme) ? $url_scheme : URL_SCHEME;

    // A card button that started a service's sign-in goes there instead.
    if (pg_settings_go() !== '') {
        header('Location: ' . pg_settings_go());
        exit;
    }

    header('Location: ' . $pg_settings_scheme . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . $pg_settings_self);
    exit;
}
