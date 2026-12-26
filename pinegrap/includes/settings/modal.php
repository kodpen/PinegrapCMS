<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The settings modal: its shell, printed on every panel screen.
 *
 * Site Settings stopped being a place you navigate to. The button sits in the
 * header beside the notifications, and the settings open over whatever screen
 * the operator is on -- a setting is almost always something you need in the
 * middle of another job, and going to a page for it means losing the job.
 *
 * Only the shell is printed here: the sidebar (which is the one list from
 * registry.php) and the empty pane. The cards themselves arrive from
 * settings_pane.php when a category is chosen, so a screen that never opens the
 * settings pays for a few hundred bytes of markup and nothing else.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


/**
 * Who the dialog is for: a manager (role <= 2) and a holder of the Workspace
 * settings right, who sees the Workspace heading alone. Asked once a request.
 *
 * @param array $user the row validate_user() returned
 * @return array manager and workspace, both bool (pg_settings_reader())
 */
function pg_settings_modal_reader($user)
{
    static $readers = array();

    $id = isset($user['id']) ? (int) $user['id'] : 0;

    if (!isset($readers[$id])) {

        if (!defined('PG_SETTINGS_MENU')) {
            define('PG_SETTINGS_MENU', true);
        }

        include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

        $readers[$id] = pg_settings_reader($user);
    }

    return $readers[$id];
}


/**
 * The address the dialog asks for its panes, carrying the stamp of the panel
 * script this page is drawn with. A page left open across an update still
 * runs the script it loaded; settings_pane.php compares the stamp with the
 * files it serves now and answers such a page with a Reload line instead of
 * cards that script may not know how to run.
 *
 * @return string
 */
function pg_settings_pane_url()
{
    $stamp = pg_js_bundle_stamp('assets/js/backend.min.js');

    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/settings_pane.php' . (($stamp !== '') ? '?v=' . $stamp : '');
}


/**
 * The "Connections" row at the end of the dialog's list, above System
 * tools: Connections is a manager's screen, so only a manager gets it. It
 * leaves the dialog, like the System tools row.
 *
 * @param bool $manager the reader is a manager or above
 * @return string
 */
function pg_settings_connections_link($manager)
{
    if (!$manager) {
        return '';
    }

    return
        '<a class="pg-sm-link pg-sm-away" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/connections.php') . '">'
        . '<i class="bi bi-plug" aria-hidden="true"></i>'
        . '<span>' . h(lang('Connections')) . '</span>'
        . '<i class="bi bi-chevron-right pg-sm-out" aria-hidden="true"></i></a>';
}


/**
 * The button that opens it, for the header.
 *
 * @param array|null $user the row validate_user() returned
 * @return string
 */
function pg_settings_modal_button($user = null)
{
    if (!is_array($user)) {
        return '';
    }

    $reader = pg_settings_modal_reader($user);

    if (!$reader['manager'] && !$reader['workspace']) {
        return '';
    }

    return '
                <ul class="navbar-nav">
                    <li class="nav-item no-popover" title="' . h(lang('Site Settings')) . '">
                        <button type="button" id="pg_settings_open" class="nav-link nav-link-sm no-popover" aria-label="' . h(lang('Site Settings')) . '">
                            <span class="bi bi-gear" aria-hidden="true"></span>
                        </button>
                    </li>
                </ul>';
}


/**
 * The shell, for the footer.
 *
 * @param array $user the row validate_user() returned
 * @return string
 */
function pg_settings_modal_markup($user)
{
    if (!is_array($user)) {
        return '';
    }

    $reader = pg_settings_modal_reader($user);

    if (!$reader['manager'] && !$reader['workspace']) {
        return '';
    }

    // ── the categories ───────────────────────────────────────────────────
    $output_links = '';

    // Each category's section of the documentation, for the help in the
    // header, which follows the category on view. Empty on a private-labelled
    // site, and the help is then never shown.
    $output_help = array();
    $output_help_start = pg_help_url(array('topic' => 'site-settings#site-settings-intro'));

    // Under the headings of pg_settings_groups(), drawn like the main menu's:
    // a label over its rows, not a link and not a fold. Only the categories
    // this reader may open.
    $categories = pg_settings_categories_for($user, $reader);

    foreach (pg_settings_grouped($categories) as $group) {

        $output_links .= '<div class="pg-sm-group">' . h($group['label']) . '</div>';

        foreach ($group['categories'] as $key) {

            $category = $categories[$key];
            $help = pg_help_url(array('screen' => 'settings_' . $key));

            if ($help !== '') {
                $output_help[$key] = $help;
            }

            $output_links .=
                '<button type="button" class="pg-sm-link" data-pane="' . h($key) . '"'
                . ' title="' . h($category['description']) . '">'
                . '<i class="bi ' . h($category['icon']) . '" aria-hidden="true"></i>'
                . '<span>' . h($category['label']) . '</span></button>';
        }
    }

    // ── the neighbouring screens ─────────────────────────────────────────
    //
    // The list holds only categories. The screens that leave the dialog
    // (logs, connections, jobs, backups) sit on the System tools screen,
    // reached by one row at the end, shown when the user has a tool there.
    // Those screens are the managers', so a holder of the Workspace settings
    // right alone does not get the row.
    $output_tools = $reader['manager'] ? pg_settings_tools_link(pg_settings_tool_groups($user)) : '';

    // Connections, the one place of the outside services, sits just above.
    $output_connections = pg_settings_connections_link($reader['manager']);

    // Where an old #pgset- link should land, for the script that follows them.
    $output_anchors = array();

    foreach (pg_settings_legacy_anchors() as $old => $target) {
        $output_anchors[$old] = $target[0] . '|' . $target[1];
    }

    // An old card anchor whose card left for a page of Connections.
    $output_away = array();

    foreach (pg_settings_anchors_to_connections() as $old => $service) {
        $output_away[$old] = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/connections.php?service=' . rawurlencode($service);
    }

    // Where an old category key, now a tab of another, should land.
    $output_moved = array();

    foreach (pg_settings_moved_categories() as $old => $target) {
        $output_moved[$old] = $target[0] . '|' . pg_settings_tab_section($target[0], $target[1]);
    }

    return '
<dialog class="dialog pg-settings-modal dialog-xl pg-dialog-centered lg-down:dialog-fullscreen pg-sm" id="pg_settings_modal" aria-labelledby="pg_settings_modal_title"
    data-pgurl="' . h(pg_settings_pane_url()) . '"
    data-pganchors="' . h(json_encode($output_anchors)) . '"
    data-pgmoved="' . h(json_encode($output_moved)) . '"
    data-pgaway="' . h(json_encode($output_away ? $output_away : new stdClass())) . '"
    data-pghelp="' . h(json_encode($output_help)) . '"
    data-pgleavetitle="' . h(lang('Unsaved Changes')) . '"
    data-pgleave="' . h(lang('The changes on this screen have not been saved. Close anyway?')) . '"
    data-pgdiscard="' . h(lang('Close Without Saving')) . '"
    data-pgswitch="' . h(lang('The changes on this screen have not been saved. Leave this section anyway?')) . '"
    data-pgswitchdiscard="' . h(lang('Switch Without Saving')) . '"
    data-pgpart="' . h(lang('The changes on this screen have not been saved. Leave the settings anyway?')) . '"
    data-pgpartdiscard="' . h(lang('Leave Without Saving')) . '"
    data-pgstay="' . h(lang('Keep Editing')) . '"
    data-pgclose="' . h(lang('Close')) . '"
    data-pgfailed="' . h(lang('The request could not be completed. Please try again.')) . '"
    data-pgsaved="' . h(lang('The Site Settings have been saved.')) . '"
    data-pgsearching="' . h(lang('Searching...')) . '"
    data-pgnohits="' . h(lang('No settings match.')) . '"
    data-pgfilled="' . h(lang('A password manager filled in a field nobody was editing, so it has been put back.')) . '"
    data-pgfilledlist="' . h(lang('Put back: {var:1}.')) . '">

            <aside class="pg-sm-side" id="pg_settings_modal_side">
                <div class="pg-sm-brand pg-title-section">' . h(lang('Site Settings')) . '</div>
                <!--
                    Outside the form: what is typed here is never posted and
                    never makes the pane read as changed. The index behind it
                    is asked for once, on first use (settings_pane.php?search=1).
                -->
                <div class="pg-sm-search" role="search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="pg_settings_modal_search" class="form-control form-control-sm"
                        placeholder="' . h(lang('Search settings')) . '" aria-label="' . h(lang('Search settings')) . '"
                        aria-controls="pg_settings_modal_hits" autocomplete="off" spellcheck="false"
                        data-lpignore="true" data-1p-ignore data-bwignore data-form-type="other" />
                </div>
                <div class="pg-sm-nav pg-sm-hits" id="pg_settings_modal_hits" role="region" aria-live="polite" aria-label="' . h(lang('Search results')) . '" hidden></div>
                <nav class="pg-sm-nav" id="pg_settings_modal_nav" aria-label="' . h(lang('Site Settings')) . '">
                    ' . $output_links . '
                    ' . $output_connections . '
                    ' . $output_tools . '
                </nav>
            </aside>

            <!-- Tapping beside the drawer closes it. Inert until it opens. -->
            <div class="pg-sm-scrim" id="pg_settings_modal_scrim"></div>

            <section class="pg-sm-main">
                <header class="pg-sm-head">
                    <button type="button" class="pg-sm-burger pg-icon-button no-popover" id="pg_settings_modal_menu"
                        aria-controls="pg_settings_modal_side" aria-expanded="false"
                        aria-label="' . h(lang('Sections')) . '"><i class="bi bi-list" aria-hidden="true"></i></button>
                    <div class="pg-sm-heading">
                        <h2 class="pg-sm-title pg-title-section" id="pg_settings_modal_title" aria-live="polite">' . h(lang('Site Settings')) . '</h2>
                        <p class="pg-sm-desc pg-text-2" id="pg_settings_modal_desc">' . h(lang('All site-wide settings and defaults.')) . '</p>
                    </div>
                    <a class="pg-sm-help pg-icon-button no-popover' . (($output_help_start === '') ? ' d-none' : '') . '" id="pg_settings_modal_help"
                        href="' . h($output_help_start) . '" target="_blank" rel="noopener"
                        title="' . h(lang('Help for this section')) . ' (F1)" aria-label="' . h(lang('Help for this section')) . '"><i class="bi bi-question-circle" aria-hidden="true"></i></a>
                    <button type="button" class="pg-icon-button no-popover" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </header>

                <!-- The only sign of life while a pane is on its way. -->
                <div class="pg-sm-progress" aria-hidden="true"></div>


                <!--
                    data-pg-no-curtain: the loading curtain goes up on any form
                    submit, from a capture-phase listener on the document that
                    runs before this form can cancel the submit. Nothing is
                    navigating, so nothing would take the curtain back down
                    until the operator touched the screen again.
                -->
                <form class="pg-sm-body disable_shortcut" id="pg_settings_modal_form" method="post" autocomplete="off" novalidate="novalidate" data-pg-no-curtain>
                    <!--
                        No decoy fields here, and in particular no decoy password.
                        The single screen carried a hidden text input and a hidden
                        password input to absorb the browser\'s own guess, and that
                        password input is the loudest signal a form can give: it is
                        what tells a password manager "this is a sign-in form", and
                        Kaspersky answered it by writing the saved username into the
                        support address. Chrome\'s own autofill, which the decoys were
                        for, skips a read-only field -- and every text field in the
                        pane is held read-only until the operator reaches for it
                        (latch() in backend.src.js). The bait is not worth what it
                        attracts.
                    -->
                    <!--
                        Return in a text field presses the first submit button
                        of the form. This one stands first and has no name, so
                        Return saves the pane and never presses a card button
                        such as "New address", which runs its own job (and asks
                        its own question) on top of the save.
                    -->
                    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
                    <input type="hidden" name="pane" id="pg_settings_modal_key" value="" />
                    <input type="hidden" name="token" id="pg_settings_modal_token" value="' . h(isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '') . '" />

                    <div class="pg-sm-notice" id="pg_settings_modal_notice" role="status" aria-live="polite"></div>

                    <div id="pg_settings_modal_pane" class="pg-settings-body" tabindex="-1">
                        <div class="pg-sm-start fg-secondary text-center py-12">
                            <i class="bi bi-sliders d-block fs-4xl mb-3 opacity-50" aria-hidden="true"></i>
                            ' . h(lang('Choose a section.')) . '
                        </div>
                    </div>
                </form>

                <footer class="pg-sm-foot">
                    <span class="pg-sm-meta pg-text-meta" id="pg_settings_modal_meta"></span>
                    <div class="ms-auto d-flex align-items-center gap-3">
                        <button type="button" class="pg-button pg-button-ghost no-popover" data-bs-dismiss="dialog">' . h(lang('Close')) . '</button>
                        <button type="button" class="pg-button pg-button-fill" id="pg_settings_modal_save" disabled="disabled">
                            <span class="pg-btn-label">' . h(lang('Save')) . '</span>
                        </button>
                    </div>
                </footer>
            </section>

            <!--
                A card\'s drawer slides in here, from the dialog\'s right edge
                over the pane (includes/settings/drawer.php). Inside the dialog,
                so it is never a second layer that the settings can be left
                behind; outside the form, so a drawer may carry a form of its
                own. The scrim under it shuts it; while one is open the list
                and the pane are inert.
            -->
            <div class="pg-sm-dscrim" id="pg_settings_modal_dscrim"></div>
            <div class="pg-sm-drawers" id="pg_settings_modal_drawers"></div>

            <!--
                "Saved": one toast after a save, under the head of the pane
                or of the open drawer, above both.
            -->
            <div class="pg-sm-saved" id="pg_settings_modal_saved"></div>

</dialog>

<!--
    What a card hands over beside its markup: a hidden Connect form, which a
    button in the pane submits by its form attribute (forms cannot be nested),
    and a card\'s drawer, which arrives here for its scripts to run and is
    moved into the dialog straight after. Cleared when the pane changes. A
    card opens no dialog of its own: a second layer could leave the settings
    unsaved.
-->
<div id="pg_settings_modal_extras"></div>';
}
