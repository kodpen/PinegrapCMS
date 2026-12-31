<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's other states in its frame (install/index.php): the lock
 * screen an existing site asks an administrator through, the warning that a
 * site is in the database, the upgrade with its checks, its failure and the
 * update's roll-back, and the demonstration site's notice. Each is one
 * column with one primary button and the rest quiet. What the forms post is
 * unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// One state in the frame's column: its heading (focused first), one line
// saying what it is for, its body and its foot. $id names the section.
function pg_install_ui_state($id, $heading, $lead, $body, $foot = '', $hidden = false)
{
    return '<section class="pg-install-column pg-install-state' . ($hidden ? ' d-none' : '') . '" id="' . h($id) . '" aria-labelledby="' . h($id) . '_heading">'
        . '<h1 class="pg-install-heading" id="' . h($id) . '_heading" tabindex="-1">' . h($heading) . '</h1>'
        . '<p class="pg-install-lead">' . h($lead) . '</p>'
        . '<div class="pg-install-body">' . $body . '</div>'
        . $foot
        . '</section>';
}

// A notice of the installer: $tone is primary, warning, danger or success;
// $body is markup.
function pg_install_ui_notice($tone, $icon, $body, $id = '', $role = 'note')
{
    return '<div class="alert theme-' . h($tone) . ' d-flex gap-3 align-items-start py-3 px-5 small pg-install-notice"'
        . (($id !== '') ? ' id="' . h($id) . '"' : '') . ' role="' . h($role) . '">'
        . '<i class="bi ' . h($icon) . '" aria-hidden="true"></i><div class="flex-grow-1">' . $body . '</div></div>';
}

// The lock screen: a site exists and this session has not shown that an
// administrator is here. $args: token (the token field), error, wait (the
// minutes of a lock-out, 0 for none), remaining (attempts left), no_users
// (the database has no table of users, so its own password is asked).
function pg_install_ui_lock($args)
{
    $disabled = ($args['wait'] > 0) ? ' disabled' : '';
    $notices = '';

    if ((string) $args['error'] !== '') {
        $notices .= pg_install_ui_notice('danger', 'bi-exclamation-triangle-fill', h($args['error']), '', 'alert');
    }

    if ($args['wait'] > 0) {
        $notices .= pg_install_ui_notice('warning', 'bi-hourglass-split', h(lang(array('string' => 'Too many failed attempts. Please try again in {var:1} minutes.', 'vars' => (int) $args['wait']))), '', 'alert');
    }

    if (!empty($args['no_users'])) {

        $body = $notices
            . $args['token']
            . pg_install_ui_field(lang('Database Username'), '<input type="text" class="pg-input" id="install_unlock_username" name="install_unlock_username" autocomplete="off" spellcheck="false"' . $disabled . '>', 'install_unlock_username')
            . pg_install_ui_field(lang('Database Password'), pg_install_ui_password('<input type="password" id="install_unlock_password" name="install_unlock_password" autocomplete="off"' . $disabled . '>'), 'install_unlock_password', lang('Attempts remaining') . ': ' . (int) $args['remaining'])
            . '<p class="pg-field-help"><i class="bi bi-shield-lock" aria-hidden="true"></i> ' . h(lang('Both are in the file data/config.php on your server (DB_USERNAME and DB_PASSWORD). Then restore a whole backup here.')) . '</p>';

        return '<form method="post" autocomplete="off" class="pg-install-lock">'
            . pg_install_ui_state('pg_install_lock', lang('The users of this site are missing from its database'), lang('Nobody can sign in without them. Show that the server is yours with the user name and password of the database.'), $body, '<div class="pg-install-foot"><span></span><button type="submit" class="pg-button pg-button-fill" name="install_unlock" value="1"' . $disabled . '><i class="bi bi-unlock" aria-hidden="true"></i>' . h(lang('Unlock')) . '</button></div>')
            . '</form>';
    }

    $body = $notices
        . $args['token']
        . pg_install_ui_field(lang('Email or username'), '<input type="text" class="pg-input" id="install_unlock_username" name="install_unlock_username" autocomplete="username" spellcheck="false"' . $disabled . '>', 'install_unlock_username')
        . pg_install_ui_field(lang('Password'), pg_install_ui_password('<input type="password" id="install_unlock_password" name="install_unlock_password" autocomplete="current-password"' . $disabled . '>'), 'install_unlock_password', lang('Attempts remaining') . ': ' . (int) $args['remaining'])
        . '<p class="pg-field-help"><i class="bi bi-shield-lock" aria-hidden="true"></i> <b>' . h(lang('Why this screen?')) . '</b> ' . h(lang('The install script is always public. The names of the backups on your server, the database fields and the restore button are not shown to anyone until an administrator has authenticated. The screen stays unlocked for 30 minutes.')) . ' ' . h(lang('If you can sign in to the control panel, this step is never asked, because your session is recognized automatically.')) . '</p>';

    $foot = '<div class="pg-install-foot">'
        . '<a class="pg-button pg-button-quiet" href="../forgot_password.php" target="_blank">' . h(lang('forgot password')) . '</a>'
        . '<button type="submit" class="pg-button pg-button-fill" name="install_unlock" value="1"' . $disabled . '><i class="bi bi-unlock" aria-hidden="true"></i>' . h(lang('Unlock')) . '</button>'
        . '</div>';

    return '<form method="post" autocomplete="on" class="pg-install-lock">'
        . pg_install_ui_state('pg_install_lock', lang('A Pinegrap site is already installed on this server'), lang('Verify your identity with an administrator account of the existing site to see the installation and restore options.'), $body, $foot)
        . '</form>';
}

// Shown in the lock screen's place while a new installation that was cut has
// no administrator: nothing to fill in, only what happened and the way on.
function pg_install_ui_cut_unowned()
{
    $foot = '<div class="pg-install-foot"><span></span>'
        . '<a class="pg-button pg-button-fill" href="index.php"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>' . h(lang('Refresh')) . '</a>'
        . '</div>';

    return pg_install_ui_state('pg_install_cut', lang('The installation of this site was cut off'), lang('It stopped before its administrator was added, so there is nobody to sign in with yet.'), pg_install_cut_way_on(), $foot);
}

// Said to the administrator who opens the installer on a new site whose
// installation was cut after they were added and before the site was ready.
function pg_install_ui_cut_unready()
{
    return '<div class="mb-7">' . pg_install_ui_notice('warning', 'bi-exclamation-triangle-fill', '<b>' . h(lang('The installation of this site was cut off before it was finished.')) . '</b>'
        . '<div>' . h(lang('Its texts, region or design may be missing. If the window it was started in is still open, go on there. Otherwise install the site again below.')) . '</div>', 'pg_install_cut_notice') . '</div>';
}

// The page in the installer's place while the database that data/config.php
// names cannot be reached: what happened, what to do, and last what the file
// is kept for. $words: pg_install_database_fault_words(); $address: this page.
function pg_install_ui_database_fault($words, $address)
{
    $foot = '<div class="pg-install-foot"><span></span>'
        . '<a class="pg-button pg-button-fill" href="' . h($address) . '"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>' . h(lang('Try again')) . '</a>'
        . '</div>';

    return pg_install_ui_state('pg_install_database_fault', lang('The database of this site cannot be reached'), $words['happened'], '<p>' . h($words['todo']) . '</p><p>' . h($words['keep']) . '</p>', $foot);
}

// The answer a demonstration site gives to a submitted form.
function pg_install_ui_demo()
{
    $foot = '<div class="pg-install-foot"><span></span>'
        . '<a class="pg-button pg-button-fill" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back to the installer')) . '</a>'
        . '</div>';

    return pg_install_ui_state('pg_install_demo', lang('This is a demonstration site'), lang('The installer can be walked through to its last step here, but it does not install anything. The demonstration site is restored every hour.'), '', $foot);
}

// Above the first step when the database holds a Pinegrap site: going on
// deletes it. Hidden while the upgrade of that site is the chosen action.
// $version: the site's version when it is this package's, so a screen opened
// again after an upgrade says that nothing is left of it; '' otherwise.
function pg_install_ui_existing_site($hidden, $version = '')
{
    return '<div class="pg-install-column' . ($hidden ? ' d-none' : '') . '" id="pg_existing_site_warning">'
        . pg_install_ui_notice('warning', 'bi-exclamation-triangle-fill', '<b>' . h(lang('A site is already installed in this database.')) . '</b>'
            . (((string) $version !== '') ? '<div>' . h(lang(array('string' => 'It is at version {var:1}, and no upgrade is waiting.', 'vars' => $version))) . '</div>' : '')
            . '<div>' . h(lang('Going on with the installation replaces it: its pages, content, users and settings are deleted. To keep the site, go back to the control panel.')) . '</div>'
            . '<a class="pg-button pg-button-quiet pg-button-sm mt-3" href="../welcome.php"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back to the control panel')) . '</a>')
        . '</div>';
}

// The version in the database is not in this package's list: no upgrade.
function pg_install_ui_version_warning($version)
{
    return pg_install_ui_notice('danger', 'bi-exclamation-octagon-fill', h(lang(array(
        'string' => 'The version in the database ({var:1}) is not part of this package, so the upgrade is not offered. Correct the version in the config table, or install the site again.',
        'vars' => $version,
    ))));
}

// A row of the upgrade's lists: a mark, the name, a line under it and a
// value at the end. $state is ok, warning, error or info.
function pg_install_ui_upgrade_row($icon, $state, $label, $detail = '', $value = '')
{
    return '<li class="pg-install-check pg-install-check-' . h($state) . '">'
        . '<i class="bi ' . h($icon) . '" aria-hidden="true"></i>'
        . '<div class="pg-install-check-text"><span>' . h($label) . '</span>'
        . (((string) $detail !== '') ? '<div class="pg-field-help">' . h($detail) . '</div>' : '')
        . '</div>'
        . (((string) $value !== '') ? '<span class="pg-text-meta">' . h($value) . '</span>' : '')
        . '</li>';
}

// The roll-back of an update whose upgrade failed: the archives the update
// took of the files it replaced, one chosen, and the quiet button that puts
// them back. $offers: name, version, created.
function pg_install_ui_rollback($offers)
{
    if (!$offers) {
        return '';
    }

    $rows = '';

    foreach (array_values($offers) as $index => $offer) {
        $id = 'update_rollback_' . $index;

        $rows .= '<div class="pg-source pg-mode-card pg-install-backup">'
            . '<input type="radio" class="pg-choice-input radio" name="update_rollback_name" id="' . $id . '" value="' . h($offer['name']) . '" aria-describedby="' . $id . '_line"' . (($index === 0) ? ' checked' : '') . '>'
            . '<label class="pg-install-backup-text" for="' . $id . '">'
            . '<span class="pg-list-row-title">' . h(lang(array('string' => 'Version {var:1}', 'vars' => array($offer['version'])))) . '</span>'
            . '<span class="pg-text-meta" id="' . $id . '_line">' . h(pg_install_short_time_text((int) $offer['created'])) . ' · ' . h($offer['name']) . '</span>'
            . '</label>'
            . '</div>';
    }

    return '<div class="pg-install-group" id="pg_update_rollback">'
        . '<div class="pg-group-label" id="pg_update_rollback_heading">' . h(lang('Roll back the update')) . '</div>'
        . '<p class="pg-field-help">' . h(lang('The update took a copy of the files it replaced. If the upgrade fails, put them back and the site runs on its earlier version again. The database is not changed.')) . '</p>'
        . '<div class="pg-card-inner pg-install-backups" role="radiogroup" aria-labelledby="pg_update_rollback_heading">' . $rows . '</div>'
        . '<button type="submit" class="pg-button pg-button-quiet pg-button-sm mt-3" name="install_action" value="update_rollback" formnovalidate><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Roll back the update')) . '</button>'
        . '</div>';
}

// The page of a rollback that is on: its line, and the form whose posts do the
// next part. The page's script posts it again and again; without the script
// the button does. $args: token, name, run, progress, url (the way back).
function pg_install_ui_rollback_run($args)
{
    $body = '<form method="post" action="' . h($args['url']) . '" id="pg_rollback_run">'
        . '<input type="hidden" name="token" value="' . h($args['token']) . '">'
        . '<input type="hidden" name="install_action" value="update_rollback">'
        . '<input type="hidden" name="update_rollback_name" value="' . h($args['name']) . '">'
        . '<input type="hidden" name="update_rollback_run" value="' . h($args['run']) . '">'
        . '<p id="pg_rollback_line" role="status">' . h($args['progress']) . '</p>'
        . '<button type="submit" class="pg-button pg-button-fill" id="pg_rollback_go_on"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>' . h(lang('Go on')) . '</button>'
        . '</form>';

    return pg_install_ui_state('pg_rollback_panel', lang('Roll back the update'), lang('The earlier software files are being put back, a part at a time. Leave this page open.'), $body)
        . pg_update_steps_script()
        . '
<script>
    $(function(){
        var form = $("#pg_rollback_run");
        var line = $("#pg_rollback_line");
        var button = $("#pg_rollback_go_on");

        function go_on(run_id) {
            button.addClass("d-none");

            window.pgUpdateGoOn({
                run_id: run_id,
                retry: true,
                base: "' . escape_javascript(lang('An error occurred.')) . '",
                send: function(run_id, success, error) {
                    form.find("[name=update_rollback_run]").val(run_id);
                    $.ajax({
                        url: form.attr("action"),
                        type: "POST",
                        dataType: "json",
                        data: form.serialize() + "&update_rollback_call=1",
                        success: success,
                        error: error
                    });
                },
                progress: function(response) {
                    line.text(response.message);
                },
                done: function(response) {
                    window.location.replace(response.url);
                },
                fail: function(message, run_id) {
                    line.text(message || "' . escape_javascript(lang('An error occurred.')) . '");
                    if (run_id) {
                        button.removeClass("d-none");
                    } else {
                        form.append($("<a class=\"pg-button pg-button-fill\"></a>").attr("href", form.attr("action")).text("' . escape_javascript(lang('Back to the installation screen')) . '"));
                    }
                }
            });
        }

        form.on("submit", function(event) {
            event.preventDefault();
            go_on(form.find("[name=update_rollback_run]").val());
        });

        go_on(form.find("[name=update_rollback_run]").val());
    });
</script>';
}

// How many versions the upgrade applies, or applied with $done. One has a text
// of its own, as its verb is another.
function pg_install_ui_versions_count($count, $done = false)
{
    $count = (int) $count;

    if ($count === 1) {
        return $done ? lang('1 version was applied') : lang('1 version is applied');
    }

    return $done
        ? lang(array('string' => '{var:1} versions were applied', 'vars' => $count))
        : lang(array('string' => '{var:1} versions are applied', 'vars' => $count));
}

// Where an upgrade stands when its screen is opened: "running" in another
// request, "unfinished" after a run that began and did not end, or "ready".
function pg_install_upgrade_state($locked, $begun)
{
    if ($locked) {
        return 'running';
    }

    return $begun ? 'unfinished' : 'ready';
}

// The upgrade state. $args: state (pg_install_upgrade_state()), from, to, count (versions applied), versions
// and checks (rows of pg_install_ui_upgrade_row()), backup (true when the
// server can write one), touches (a version changes the database), changes
// (rows of what is new), note (the old dashboard's note this upgrade
// removes, plain text or ''), rollback (markup), radios (the hidden install_type
// fields), software (this package's version).
function pg_install_ui_upgrade($args, $hidden)
{
    $backup = '';

    if (!empty($args['backup']) && ($args['state'] !== 'running')) {
        $backup = '<div class="pg-install-upgrade-backup" id="pg_upgrade_backup_row">'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" id="pg_upgrade_backup"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Back up the database now')) . '</button>'
            . '<span class="pg-field-help" id="pg_upgrade_backup_result" role="status">' . h(lang('Writes sql.sql into a pre_upgrade folder under data/backups, which this screen can restore later.')) . '</span>'
            . '</div>';
    }

    $notice = empty($args['touches'])
        ? pg_install_ui_notice('primary', 'bi-info-circle', h(lang('This upgrade does not change your database. Your pages, files and settings stay exactly as they are.')), 'pg_upgrade_notice')
        : pg_install_ui_notice('warning', 'bi-exclamation-triangle', h(lang('This version touches your database. It is recommended that you make a backup from the Backups area of the File Manager before you upgrade.')), 'pg_upgrade_notice');

    // What to do before the start has no place over a run.
    if ($args['state'] === 'running') {
        $notice = '';
    }

    $note = '';

    if (isset($args['note']) && ((string) $args['note'] !== '')) {
        $note = '<div class="pg-install-group">'
            . '<label class="pg-group-label" for="pg_upgrade_note">' . h(lang('Your dashboard notes')) . '</label>'
            . '<textarea class="pg-input" id="pg_upgrade_note" rows="8" readonly aria-describedby="pg_upgrade_note_help">' . h($args['note']) . '</textarea>'
            . '<p class="pg-field-help" id="pg_upgrade_note_help">' . h(lang('The upgrade removes these notes. Copy what you want to keep before you start.')) . '</p>'
            . '</div>';
    }

    $changes = '';

    if ((string) $args['changes'] !== '') {
        $changes = '<details class="pg-install-checks pg-install-upgrade-new">'
            . '<summary>' . h(lang(array('string' => 'Added since {var:1}', 'vars' => $args['from']))) . '</summary>'
            . '<ul class="pg-install-check-list">' . $args['changes'] . '</ul>'
            . '</details>';
    }

    $body = '<div class="pg-install-upgrade-versions">'
        . '<span class="pg-pill">' . h($args['from']) . '</span><i class="bi bi-arrow-right" aria-hidden="true"></i><span class="pg-pill pg-tone-blue">' . h($args['to']) . '</span>'
        . '<span class="pg-text-meta" id="pg_upgrade_count">' . h(pg_install_ui_versions_count($args['count'])) . '</span>'
        . '</div>'
        . '<ul class="pg-install-check-list" aria-label="' . h(lang('Software upgrade')) . '">' . $args['versions'] . '</ul>'
        . '<div class="pg-install-group" id="pg_upgrade_preflight">'
        . '<div class="pg-group-label">' . h(lang('Before you start')) . '</div>'
        . '<ul class="pg-install-check-list">' . $args['checks'] . '</ul>'
        . $backup
        . '</div>'
        . $note
        . $notice
        . $changes
        . $args['radios'];

    $foot = '<div class="pg-install-foot" id="pg_upgrade_actions">'
        . '<a class="pg-button pg-button-quiet" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/') . '"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Give up')) . '</a>'
        . '</div>'
        . pg_install_ui_watch()
        . '<div id="pg_upgrade_run"></div>'
        . $args['rollback']
        . '<div class="pg-install-group" id="pg_upgrade_reinstall">'
        . '<div class="pg-group-label">' . h(lang('If you want to reinstall instead')) . '</div>'
        . '<p class="pg-field-help" id="pg_install_mode_line">' . h(lang('All site data is permanently deleted. This option asks for a written confirmation.')) . '</p>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" id="pg_install_mode_card" aria-describedby="pg_install_mode_line"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>' . h(lang(array('string' => 'Install version {var:1} and replace existing site', 'vars' => $args['software']))) . '</button>'
        . $args['install_radio']
        . '</div>';

    $heading = lang('A new version is ready');
    $lead = lang('The content of your site stays where it is. The upgrade only updates the database schema and the software files.');

    if ($args['state'] === 'running') {
        $heading = lang('The upgrade is running');
        $lead = lang('It was started in another window. You can follow it here.');
    } elseif ($args['state'] === 'unfinished') {
        $heading = lang('The upgrade is not finished');
        $lead = lang('Continue it here: it goes on from the version that was recorded last.');
    }

    return pg_install_ui_state('pg_upgrade_panel', $heading, $lead, $body, $foot, $hidden);
}

// The upgrade's success block, with {from}, {to} and {count} filled in by
// the page's script; with steps left undone ($undone) what they lack instead.
// $shown (pg_install_told_shown()): the steps' notes, what is left to do above
// the way on and what changed under it; the script puts its own in later.
function pg_install_ui_upgrade_done($undone = array(), $shown = null)
{
    return '<div class="pg-install-result">'
        . ($undone ? pg_install_ui_undone($undone) : '<div class="pg-result" role="status">'
        . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span>'
        . '<div><span class="pg-result-title">' . h(lang('The upgrade is complete')) . '</span><span class="pg-result-line">{from} → {to} · {count}</span></div>'
        . '</div>')
        . ($shown ? pg_install_ui_told_todo($shown) : '')
        . pg_install_ui_result_actions(
            '<a class="pg-button pg-button-fill" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/') . '"><i class="bi bi-arrow-right" aria-hidden="true"></i>' . h(lang('Control Panel')) . '</a>',
            '<a class="pg-button pg-button-quiet" href="' . h(OUTPUT_PATH) . '" target="_blank"><i class="bi bi-eye" aria-hidden="true"></i>' . h(lang('View Site')) . '</a>'
        )
        . ($shown ? pg_install_ui_told_changes($shown) : '')
        . '</div>';
}

// Another run holds the upgrade's lock: what it said and Refresh.
function pg_install_ui_upgrade_locked($message)
{
    return '<div class="pg-install-fault">'
        . pg_install_ui_notice('warning', 'bi-hourglass-split', '<b>' . h(lang('Another upgrade is running')) . '</b><div>' . h($message) . '</div>', '', 'alert')
        . pg_install_ui_result_actions('<a class="pg-button pg-button-fill" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/') . '"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>' . h(lang('Refresh')) . '</a>')
        . '</div>';
}

// A page of the installer with one of these states: the frame's top bar
// over $content.
function pg_install_ui_page($version, $content)
{
    return '<main id="content" class="xl:container pg-install">'
        . pg_install_ui_top($version, array(), '', false)
        . $content
        . '</main>';
}

// The upgrade's end on a page of its own (a form posted without the
// page's script): what was upgraded and the way to the control panel.
function pg_install_ui_upgraded($from, $to, $undone = array(), $shown = null)
{
    $todo = $shown ? pg_install_ui_told_todo($shown) : '';
    $foot = '<div class="pg-install-foot"><span></span>'
        . '<a class="pg-button pg-button-fill" href="../">' . h(lang('Continue')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></a>'
        . '</div>'
        . ($shown ? pg_install_ui_told_changes($shown) : '');

    if ($undone) {
        return pg_install_ui_state('pg_upgrade_done', pg_install_end_title('', $undone), $from . ' → ' . $to, pg_install_ui_undone($undone) . $todo, $foot);
    }

    return pg_install_ui_state('pg_upgrade_done', lang('The upgrade is complete'), lang(array('string' => 'Congratulations, the software has been upgraded successfully from version {var:1} to {var:2}.', 'vars' => array($from, $to))), $todo, $foot);
}

// The Summary's question when the database entered holds a site, or tables of
// another program that the installation would replace ($tables names them): a
// red notice with the box that agrees to delete them. $fields is the form's
// hidden field and checkbox (#reinstall_software). The page's script turns
// from one to the other when another database is entered.
function pg_install_ui_reinstall($hidden, $fields, $tables = array())
{
    $part = function ($tag, $kind, $text) use ($tables) {
        return '<' . $tag . ' data-kind="' . $kind . '"' . ((($kind === 'tables') !== (count($tables) > 0)) ? ' class="d-none"' : '') . '>' . $text . '</' . $tag . '>';
    };

    return '<div class="pg-install-reinstall' . ($hidden ? ' d-none' : '') . '" id="pg_reinstall_box">'
        . pg_install_ui_notice('danger', 'bi-exclamation-octagon-fill',
            $part('div', 'site', '<b>' . h(lang('A site already exists in this database')) . '</b>'
                . '<div>' . h(lang('The installation permanently deletes everything that belongs to it: pages, files, styles and products.')) . '</div>')
            . $part('div', 'tables', '<b>' . h(lang('This database holds tables of another program')) . '</b>'
                . '<div>' . h(lang('Pinegrap uses the same names, so the installation deletes these tables and everything in them:')) . ' <span id="pg_reinstall_tables" class="fw-semibold text-break">' . h(pg_install_table_names_text($tables)) . '</span></div>'
                . '<div>' . h(lang('To keep them, go back to the Database step and enter an empty database.')) . '</div>')
            . '<div class="pg-install-reinstall-check">' . $fields . '<label for="reinstall_software">'
                . $part('span', 'site', h(lang('Reinstall anyway and delete the data')))
                . $part('span', 'tables', h(lang('Delete these tables and install')))
            . '</label></div>'
            . '<div class="pg-field-help pg-field-error d-none" id="pg_reinstall_message" role="alert">'
                . $part('span', 'site', h(lang('Please verify that you want to reinstall.')))
                . $part('span', 'tables', h(lang('Tick the box to delete them, or enter another database.')))
            . '</div>')
        . '</div>';
}

/**
 * The three notices, hidden until the page's script (pg_upgrade_watch())
 * shows the one that was answered.
 *
 * @return string
 */
function pg_install_ui_watch()
{
    $way_out = '<div class="mt-1">' . h(lang('Make room there: delete old backups and files you no longer need, or ask your hosting company for more space. Then open this page again and press "Follow the upgrade". Nothing is lost.')) . '</div>';
    $long = lang('One step has been running for some minutes. A large table can take that long.');

    $notice = function ($state, $tone, $icon, $title, $body) {
        return '<div class="d-none" data-state="' . $state . '">'
            . pg_install_ui_notice($tone, $icon, '<b>' . h($title) . '</b>' . $body)
            . '</div>';
    };

    return '<div id="pg_upgrade_watch" role="status">'
        . $notice('full', 'warning', 'bi-exclamation-triangle-fill', lang('The disk of the server is full'),
            '<div class="mt-1">' . h(lang('One step has been running for some minutes and may be waiting for room.')) . '</div>' . $way_out)
        . $notice('maybe', 'warning', 'bi-exclamation-triangle', lang('This step takes long; the disk of the server may be full'),
            '<div class="mt-1">' . h($long) . ' ' . h(lang('The free space could not be read here, so check it if nothing moves.')) . '</div>' . $way_out)
        . $notice('slow', 'primary', 'bi-hourglass-split', lang('This step takes long'),
            '<div class="mt-1">' . h($long) . ' ' . h(lang('There is room on the disk of the server. A space limit of your hosting account cannot be read here, so look at it in your hosting panel if nothing moves.')) . '</div>')
        . '</div>';
}
