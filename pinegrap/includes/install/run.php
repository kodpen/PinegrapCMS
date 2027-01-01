<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's run, its result and the restore way (install/index.php):
 * the run area that takes the Summary's place (what runs now, a bar, the
 * steps as a list ticking live, the result), the success block with its one
 * primary action, the backups on the server as rows with one chosen and the
 * backup upload as a drop area under them. What the form posts and how the
 * run streams are unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The run area: hidden until Install (or the upgrade) starts it. The page's
// script fills #pg_run_console with one row a step as the stream reports it
// and puts the result into #pg_run_result.
function pg_install_ui_run()
{
    return '<div class="d-none pg-install-run" id="pg_run_area" tabindex="-1" role="region" aria-label="' . h(lang('Progress')) . '">'
        . '<div class="pg-install-run-now">'
        . '<span class="pg-install-run-text" id="pg_run_now" role="status">' . h(lang('Please Wait')) . '</span>'
        . '<span class="pg-text-meta" id="pg_run_percent">' . h(pg_install_ui_percent(0)) . '</span>'
        . '</div>'
        . '<div class="progress pg-install-run-bar" aria-hidden="true"><div class="progress-bar" id="pg_run_bar" style="width:0;"></div></div>'
        . '<ul class="pg-install-check-list pg-install-run-list" id="pg_run_console" aria-label="' . h(lang('Installation steps')) . '"></ul>'
        . '<div id="pg_run_result" tabindex="-1"></div>'
        . '</div>';
}

// A share of the run as the language writes it: "42%" in English, "%42" in
// Turkish (its translation of "{var:1}%"). The page's script fills the same
// text with "{n}" given here as the value.
function pg_install_ui_percent($value)
{
    return lang(array('string' => '{var:1}%', 'vars' => array((string) $value)));
}

// One step of the run as a row of the list: a check (a warning or an error
// mark with its hidden word), the step's name, what it did and the seconds.
// The page's script draws the same row (pg_install_stream_step()).
function pg_install_ui_run_row($label, $detail, $seconds, $state = 'ok')
{
    $state = in_array($state, array('ok', 'warning', 'error'), true) ? $state : 'ok';
    $icons = array('ok' => 'bi-check-circle-fill', 'warning' => 'bi-exclamation-triangle-fill', 'error' => 'bi-x-circle-fill');
    $words = array('ok' => '', 'warning' => lang('Warning'), 'error' => lang('Error'));

    return '<li class="pg-install-check pg-install-check-' . $state . '">'
        . '<i class="bi ' . $icons[$state] . '" aria-hidden="true"></i>'
        . (($words[$state] !== '') ? '<span class="visually-hidden">' . h($words[$state]) . ': </span>' : '')
        . '<div class="pg-install-check-text"><span>' . h($label) . '</span>'
        . (((string) $detail !== '') ? '<div class="pg-field-help">' . h($detail) . '</div>' : '')
        . '</div>'
        . '<span class="pg-text-meta">' . h(number_format((float) $seconds, 1)) . ' s</span>'
        . '</li>';
}

// The result of a finished run: the green Result line with what was done,
// a line about the administrator, the actions ($actions, the primary one
// first), what a copy of a site has to know ($copy, pg_install_ui_copy()) and
// the notes under them. .pg-install-done is what the design
// template's second half hides while it runs. With steps left undone
// ($undone, install_undone_texts()) what they lack stands in place of the
// green line.
function pg_install_ui_result($title, $line, $person, $actions, $notes, $copy = '', $undone = array())
{
    $output_notes = '';

    foreach ($notes as $note) {
        $output_notes .= '<p class="pg-field-help">' . $note . '</p>';
    }

    return '<div class="pg-install-done pg-install-result">'
        . ($undone ? pg_install_ui_undone($undone) : '<div class="pg-result" role="status">'
        . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span>'
        . '<div><span class="pg-result-title">' . h($title) . '</span>'
        . (((string) $line !== '') ? '<span class="pg-result-line">' . h($line) . '</span>' : '')
        . '</div></div>')
        . (((string) $person !== '') ? '<p class="pg-install-result-person"><i class="bi bi-person-check" aria-hidden="true"></i> ' . h($person) . '</p>' : '')
        . $actions
        . $copy
        . $output_notes
        . '</div>';
}

// What a backup set up at another address or on another server sends out ($list,
// pg_site_copy_list()), with the screens that switch it off; the same warning
// stays in Site Settings > General until it is answered there.
function pg_install_ui_copy($sentence, $list, $base)
{
    return '<div class="alert theme-warning d-flex gap-3 align-items-start mb-0 small" id="pg_install_copy">'
        . '<i class="bi bi-copy" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 text-break">' . h($sentence) . '</div>'
        . '</div>'
        . pg_site_copy_rows_html($list, $base);
}

// The web server does not follow the rules the installer wrote, or was not
// seen to ($sentence, pg_server_rules_install_notice()): above everything
// else on the last screen. With the key of "Set up your site" it can be asked
// again there ($address, the escaped address of that request).
function pg_install_ui_server_rules($sentence, $key, $address)
{
    if ((string) $sentence === '') {
        return '';
    }

    $again = '';

    if ((string) $key !== '') {
        $again = '<div class="mt-2"><button type="button" class="pg-button pg-button-quiet pg-button-sm" id="pg_install_rules_again"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i>' . h(lang('Check again')) . '</button></div>'
            . '<script>
                (function () {
                    var box = document.getElementById("pg_install_rules");
                    var button = document.getElementById("pg_install_rules_again");

                    if (!box || !button) { return; }

                    button.addEventListener("click", function () {
                        var data = new FormData();
                        data.append("key", ' . json_encode((string) $key) . ');
                        button.disabled = true;

                        fetch(' . json_encode(html_entity_decode($address, ENT_QUOTES, 'UTF-8')) . ', {method: "POST", body: data, credentials: "same-origin"}).then(function (answer) {
                            return answer.json();
                        }).then(function (answer) {
                            if (answer.status !== "success") { throw new Error(); }
                            document.getElementById("pg_install_rules_text").textContent = answer.text;
                            if (!answer.run) { button.disabled = false; return; }
                            box.className = box.className.replace("theme-warning", "theme-success");
                            box.querySelector(".bi").className = "bi bi-check-circle-fill";
                            button.remove();
                        }).catch(function () {
                            document.getElementById("pg_install_rules_text").textContent = ' . json_encode(lang('The server could not be asked. System Status on the dashboard asks it again.')) . ';
                            button.disabled = false;
                        });
                    });
                })();
            </script>';
    }

    return '<div class="alert theme-warning d-flex gap-3 align-items-start mb-3 small" id="pg_install_rules">'
        . '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 text-break"><b>' . h(lang('Web Server Rules')) . '</b><div id="pg_install_rules_text" role="status">' . h($sentence) . '</div>' . $again . '</div>'
        . '</div>';
}

// What a restore did with the files that did not come whole with the backup,
// under the result; the run's list and the Site Log name them too.
// $lines: label, file names.
function pg_install_ui_restore_damage($lines)
{
    $rows = '';

    foreach ($lines as $line) {
        $rows .= '<div><b>' . h($line[0]) . '</b>' . (((string) $line[1] !== '') ? '<br>' . h($line[1]) : '') . '</div>';
    }

    return '<div class="alert theme-warning d-flex gap-3 align-items-start mb-0 small" id="pg_install_damage">'
        . '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 text-break d-flex flex-column gap-2">' . $rows . '</div>'
        . '</div>';
}

// The result of a run the server finished after the web server had cut the
// request off for the browser: the screen read the end from the progress
// file, without the answer's own result, so it has the way on here.
function pg_install_ui_cut_done($undone = array())
{
    return pg_install_ui_result(
        lang('The installation is complete'),
        lang('The connection was cut before the answer reached this window, but the server finished the installation.'),
        '',
        pg_install_ui_result_actions(
            '<a class="pg-button pg-button-fill" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/') . '" target="_top"><i class="bi bi-arrow-right" aria-hidden="true"></i>' . h(lang('Control Panel')) . '</a>',
            '<a class="pg-button pg-button-quiet" href="' . h(OUTPUT_PATH) . '" target="_blank"><i class="bi bi-eye" aria-hidden="true"></i>' . h(lang('View site')) . '</a>'
        ),
        array(),
        '',
        $undone
    );
}

// How a run ended, in the words of its heading and its last step: complete,
// or not when steps could not do their work ($undone).
function pg_install_end_title($complete, $undone)
{
    return $undone ? lang('The update is not finished') : (string) $complete;
}

// The steps of the update that could not do their work, each saying what it
// lacks, and how the update is run again. The page's script tells by the id
// that the run did not end complete.
function pg_install_ui_undone($undone)
{
    return '<div class="alert theme-warning d-flex gap-3 align-items-start mb-0" role="alert" id="pg_install_undone">'
        . '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 text-break"><b>' . h(pg_install_end_title('', $undone)) . '</b>'
        . '<div class="small mt-1">' . h(lang('The site works, but these steps could not do their work:')) . '</div>'
        . '<ul class="small my-1 ps-6"><li>' . implode('</li><li>', array_map('h', $undone)) . '</li></ul>'
        . '<div class="small">' . h(lang('Run the update again: in the control panel open Site Settings › System tools › Repair Software and choose "Run the database upgrade steps again". The next update runs them too.')) . '</div>'
        . '</div></div>';
}

// A run that stopped: the red notice with what stopped it ($title), the
// step's message and what to do ($body, markup), then the way on ($actions:
// Try again first). The page's script draws the same from the progress file.
function pg_install_ui_fault($title, $body, $actions)
{
    return '<div class="pg-install-fault">'
        . '<div class="alert theme-danger d-flex gap-3 align-items-start mb-0" role="alert">'
        . '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1"><b>' . h($title) . '</b>' . $body . '</div>'
        . '</div>'
        . pg_install_ui_result_actions($actions)
        . '</div>';
}

// The question before a restore replaces the site, when the end of the
// backup's dump could not be known, its folder lacks files or its list names
// longer ones: what the backup does not bring ($report, pg_restore_report()), then stopping as the primary
// action. Stop drops what was loaded; going on posts the form again with the
// id of this restore ($id) as the answer.
function pg_install_ui_restore_question($report, $id)
{
    $count = function ($rows) {
        return ($rows > 100000)
            ? lang(array('string' => 'more than {var:1} rows', 'vars' => number_format(100000)))
            : lang(array('string' => '{var:1} rows', 'vars' => number_format($rows)));
    };

    $body = '';
    $damage = isset($report['damage']) ? $report['damage'] : null;
    $site = !isset($report['site']) || $report['site'];

    if (($damage !== null) && $damage['files']) {
        $body .= '<div class="small mt-1">' . h(lang(array('string' => '{var:1} files of the backup are cut short or missing: they are not as its own list says. Copy the backup folder to this server again to have them whole.', 'vars' => count($damage['files'])))) . '</div>';
    }

    if (($damage !== null) && $damage['cut']) {
        $body .= '<div class="small mt-1">' . h(lang('The list of the backup\'s files is cut off, so other files may be cut short or missing too. Copy the backup folder to this server again.')) . '</div>';
    }

    if ($report['whole'] == false) {
        $body .= '<div class="small mt-1">' . h(lang(array('string' => 'The database file (sql.sql) of {var:1} does not say where it ends. Another program may have written it, or its end was lost while it was copied. To be sure, compare its size with the original: the file here has {var:2} bytes.', 'vars' => array($report['folder'], number_format($report['bytes'], 0, '.', ' '))))) . '</div>';
    }

    if ($report['files']) {
        $body .= '<div class="small mt-1">' . h(lang(array('string' => 'The folder of the backup lacks {var:1} files that its own database names, and going on deletes them from this site: {var:2}', 'vars' => array(count($report['files']), implode(', ', array_slice($report['files'], 0, 5)) . ((count($report['files']) > 5) ? ', ...' : ''))))) . '</div>';
    }

    if (pg_restore_may_lack_emoji($report['version'])) {
        $body .= '<div class="small mt-1">' . h(lang('Emoji in its texts may have been lost: a backup of version 2026.4.10 or older may hold a question mark in their place.')) . '</div>';
    }

    $body .= '<div class="small mt-1">' . h($site ? lang('Nothing of the site has been changed yet.') : lang('Nothing has been put in place yet.')) . '</div>';

    $lists = '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_file_list.php');

    foreach (pg_backup_file_list_lines($damage, false) as $line) {

        if (!$line[1]) {
            continue;
        }

        $rows = '';

        foreach (array_slice($line[1], 0, 200) as $name) {
            $rows .= pg_install_ui_upgrade_row('bi-exclamation-triangle-fill', 'warning', pg_backup_file_list_names(array($name), 1), '', '');
        }

        $lists .= '<div><b>' . h($line[0]) . '</b>'
            . '<ul class="pg-install-check-list pg-install-run-list" tabindex="0">' . $rows . '</ul>'
            . ((count($line[1]) > 200) ? '<p class="pg-field-help m-0">' . h(lang(array('string' => 'and {var:1} more', 'vars' => count($line[1]) - 200))) . '</p>' : '') . '</div>';
    }

    if ($report['whole'] == false) {

        $rows = '';
        $empty = 0;

        foreach ($report['lost'] as $table => $number) {
            if ($number > 0) {
                $rows .= pg_install_ui_upgrade_row('bi-exclamation-triangle-fill', 'warning', $table, '', $count($number));
            } else {
                $empty++;
            }
        }

        if ($rows !== '') {
            $lists .= '<div><b>' . h(lang(array('string' => 'Going on deletes the rows of these {var:1} tables of the site. The backup does not have them:', 'vars' => count($report['lost']) - $empty))) . '</b>'
                . '<ul class="pg-install-check-list pg-install-run-list" id="pg_restore_lost" tabindex="0">' . $rows . '</ul></div>';
        }

        if ($empty > 0) {
            $lists .= '<p class="pg-field-help m-0">' . h(lang(array('string' => '{var:1} more tables are missing from the backup. They hold no rows on this site.', 'vars' => $empty))) . '</p>';
        }

        if (!$report['lost']) {
            $lists .= '<p class="pg-field-help m-0">' . h(lang('No table is missing from the backup.')) . '</p>';
        }

        if ($report['last'] !== null) {
            $lists .= '<p class="pg-field-help m-0">' . h(lang(array('string' => 'The last table in the file is {var:1}: {var:2} in the backup, {var:3} on this site.', 'vars' => array($report['last']['table'], $count($report['last']['rows']), $count($report['last']['site']))))) . '</p>';
        }

        if ($report['newer']) {

            $filled = array();

            foreach ($report['newer'] as $table => $number) {
                if ($number > 0) {
                    $filled[] = $table . ' (' . $count($number) . ')';
                }
            }

            $lists .= '<p class="pg-field-help m-0">' . h(lang(array('string' => 'As expected, the backup of version {var:1} does not have {var:2} tables that later versions added. The upgrade after the restore makes them again, empty.', 'vars' => array($report['version'], count($report['newer'])))))
                . ($filled ? ' ' . h(lang(array('string' => 'These hold rows on this site: {var:1}', 'vars' => implode(', ', $filled)))) : '') . '</p>';
        }
    }

    $go_on = "var form = document.getElementById('install_form'), field = document.createElement('input');"
        . " field.type = 'hidden'; field.name = 'restore_accept'; field.value = '" . $id . "'; form.appendChild(field); pg_install_retry();";

    return '<div class="pg-install-fault" id="pg_restore_question">'
        . '<div class="alert theme-warning d-flex gap-3 align-items-start mb-0" role="alert">'
        . '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 text-break"><b>' . h(($damage !== null) ? lang('This backup is not whole. Do you want to restore it?') : lang('This backup may not be whole. Do you want to restore it?')) . '</b>' . $body . '</div>'
        . '</div>'
        . $lists
        . pg_install_ui_result_actions(
            '<button type="submit" form="install_form" formtarget="_self" formnovalidate class="pg-button pg-button-fill" name="install_action" value="restore_discard"><i class="bi bi-x-lg" aria-hidden="true"></i>' . h($site ? lang('Stop and keep the site') : lang('Stop')) . '</button>',
            '<button type="button" class="pg-button pg-button-danger" onclick="' . h($go_on) . '">' . h(lang('Restore it anyway')) . '</button>'
        )
        . '</div>';
}

// The result's actions: the primary one, then the quiet ones.
function pg_install_ui_result_actions($primary, $quiet = '')
{
    return '<div class="pg-install-result-actions">' . $primary . $quiet . '</div>';
}

// What a backup's row says under its name: when it was taken, its size and
// the software version it was taken with, or why it cannot be restored.
function pg_install_ui_backup_line($backup)
{
    if (empty($backup['installable'])) {
        return (string) $backup['problem'];
    }

    $parts = array();

    if (!empty($backup['modified'])) {
        $parts[] = pg_install_short_time_text((int) $backup['modified']);
    }

    if (isset($backup['size']) && ((string) $backup['size'] !== '')) {
        $parts[] = (string) $backup['size'];
    }

    if (isset($backup['version']) && ((string) $backup['version'] !== '')) {
        $parts[] = lang('Version') . ' ' . $backup['version'];
    }

    return implode(' · ', $parts);
}

// The backups on the server as rows, one chosen: each row is a radio whose
// value is the folder (or archive) the installation restores. A backup that
// cannot be restored is a disabled row saying why. $selected is the folder
// chosen, '' for none.
function pg_install_ui_backup_rows($backups, $selected)
{
    if (count($backups) === 0) {
        return '<div class="pg-group-label" id="pg_backups_heading">' . h(lang('Backups on this server')) . '</div>'
            . '<p class="pg-field-help" id="pg_backups_none">' . h(lang('There is no backup on this server yet.')) . '</p>';
    }

    $rows = '';
    $number = 0;

    foreach ($backups as $backup) {
        $number++;
        $id = 'pg_backup_' . $number;
        $usable = !empty($backup['installable']);
        $chosen = $usable && ((string) $backup['folder'] === (string) $selected);

        $rows .= '<div class="pg-source pg-install-backup' . ($chosen ? ' selected' : '') . ($usable ? '' : ' disabled') . '" data-source="backup" data-folder="' . h($backup['folder']) . '">'
            . '<input type="radio" class="pg-choice-input radio" name="pg_source_choice" value="backup" id="' . $id . '" aria-describedby="' . $id . '_line"' . ($chosen ? ' checked' : '') . ($usable ? '' : ' disabled') . '>'
            . '<label class="pg-install-backup-text" for="' . $id . '">'
            . '<span class="pg-list-row-title">' . h($backup['folder']) . '</span>'
            . '<span class="pg-text-meta" id="' . $id . '_line">' . h(pg_install_ui_backup_line($backup)) . '</span>'
            . '</label>'
            . '</div>';
    }

    return '<div class="pg-group-label" id="pg_backups_heading">' . h(lang('Backups on this server')) . '</div>'
        . '<div class="pg-card-inner pg-install-backups" role="radiogroup" aria-labelledby="pg_backups_heading">' . $rows . '</div>';
}

// The backup upload under the rows: a drop area with the archive field, the
// server's limit and the button that uploads and extracts it, after which
// the backup is one of the rows. $limit is in bytes.
function pg_install_ui_backup_drop($limit, $limit_label)
{
    return '<div class="pg-drop pg-install-drop" id="pg_zip_area">'
        . '<i class="bi bi-file-earmark-zip" aria-hidden="true"></i>'
        . '<label class="pg-list-row-title" for="backup_zip">' . h(lang('Upload a backup archive')) . '</label>'
        . '<span class="pg-field-help" id="backup_zip_help">' . h(lang(array('string' => 'Only .zip files, and the server accepts at most {var:1}.', 'vars' => $limit_label))) . ' ' . h(lang('Copy a larger one with FTP into the data/backups folder, as the .zip file or as the backup folder: it is listed here when this page is opened again.')) . '</span>'
        . '<input type="file" name="backup_zip" id="backup_zip" accept=".zip,application/zip" class="pg-install-drop-file" aria-describedby="backup_zip_help" data-limit="' . (int) $limit . '">'
        . '<div class="pg-field-help pg-field-error d-none" id="pg_zip_too_large" role="alert"></div>'
        . '<button type="submit" class="pg-button pg-button-quiet pg-button-sm" name="submit_backup_zip" value="1" formnovalidate><i class="bi bi-upload" aria-hidden="true"></i>' . h(lang('Upload and Extract')) . '</button>'
        . '<p class="pg-field-help">' . h(lang('The archive has to contain a folder with sql.sql inside it, otherwise nothing is extracted. Paths in the archive are trimmed, so a prepared file cannot write outside of the backups folder.')) . '</p>'
        . '</div>';
}

// The software version a backup's database dump was taken with, read from
// its config table's CREATE TABLE (the column's place) and its INSERT row.
// $lines gives the dump's lines in order; '' when the dump does not say.
function pg_install_backup_version_from_lines($lines)
{
    $columns = null;
    $in_config = false;

    foreach ($lines as $line) {
        if ($columns === null) {
            if (strpos($line, 'CREATE TABLE `config` (') === 0) {
                $in_config = true;
                $columns = array();
            }

            continue;
        }

        if ($in_config) {
            if (preg_match('/^\s*`([^`]+)`\s/', $line, $match) === 1) {
                $columns[] = $match[1];

                continue;
            }

            $in_config = false;
        }

        if (strpos($line, 'INSERT INTO `config` VALUES (') !== 0) {
            continue;
        }

        $place = array_search('version', $columns, true);

        if ($place === false) {
            return '';
        }

        $values = pg_install_sql_row_values(substr($line, strlen('INSERT INTO `config` VALUES (')));

        return (isset($values[$place]) && (preg_match('/^\d{4}\.\d{1,2}\.\d+$|^\d+(\.\d+)+$/', (string) $values[$place]) === 1)) ? (string) $values[$place] : '';
    }

    return '';
}

// The values of one row of an INSERT, from just after its "(" to its ")":
// quoted strings unescaped, NULL as null, the rest as written.
function pg_install_sql_row_values($text)
{
    $values = array();
    $length = strlen($text);
    $index = 0;

    while ($index < $length) {
        if ($text[$index] === "'") {
            $value = '';
            $index++;

            while ($index < $length) {
                $character = $text[$index];

                if ($character === '\\' && ($index + 1 < $length)) {
                    $value .= $text[$index + 1];
                    $index += 2;

                    continue;
                }

                if ($character === "'") {
                    if (($index + 1 < $length) && ($text[$index + 1] === "'")) {
                        $value .= "'";
                        $index += 2;

                        continue;
                    }

                    $index++;

                    break;
                }

                $value .= $character;
                $index++;
            }

            $values[] = $value;
        } else {
            $end = $index;

            while (($end < $length) && ($text[$end] !== ',') && ($text[$end] !== ')')) {
                $end++;
            }

            $raw = trim(substr($text, $index, $end - $index));
            $values[] = (strtoupper($raw) === 'NULL') ? null : $raw;
            $index = $end;
        }

        if (($index >= $length) || ($text[$index] === ')')) {
            break;
        }

        // the comma between two values
        $index++;
    }

    return $values;
}

// The version a backup folder's sql.sql was taken with. The config table
// comes early in a dump; the reading stops after $max_lines lines so a large
// dump does not hold up the screen.
function pg_install_backup_version($sql_path, $max_lines = 20000)
{
    $handle = @fopen($sql_path, 'rb');

    if ($handle === false) {
        return '';
    }

    $reader = function () use ($handle, $max_lines) {
        $count = 0;

        while (($count < $max_lines) && (($line = fgets($handle)) !== false)) {
            $count++;

            yield rtrim($line, "\r\n");
        }
    };

    $version = pg_install_backup_version_from_lines($reader());

    fclose($handle);

    return $version;
}

// The buttons of a restore whose tables are in place and whose files are not. While it can be
// finished there is nothing but finishing it. When files of the backup are gone, Discard asks
// first ($asking): it deletes the site before the restore for good.
function pg_install_ui_restore_closed(array $lost, $asking)
{
    if (!$lost) {
        return '<div class="small mt-1">' . h(lang('Until it is finished, visitors are told that the site is temporarily unavailable.')) . '</div>';
    }

    $names = implode(', ', array_slice($lost, 0, 5)) . ((count($lost) > 5) ? ', ...' : '');
    $body = '<div class="small mt-1 text-break">' . h(lang(array('string' => 'It cannot be finished: these files of the backup are no longer on the server: {var:1}', 'vars' => $names))) . '</div>';

    if (!$asking) {
        return $body . '<button type="submit" class="pg-button pg-button-quiet pg-button-sm mt-3" name="install_action" value="restore_discard" formnovalidate><i class="bi bi-trash" aria-hidden="true"></i>' . h(lang('Discard')) . '</button>';
    }

    $state = pg_restore_state_read();

    return $body
        . '<div class="small mt-3" id="pg_restore_discard_question"><b>' . h(lang('Discard this restore?')) . '</b> '
        . h(lang('The tables and files of the site before the restore are deleted. This cannot be undone.')) . ' '
        . h(lang('No copy of that site was made before the restore. Backups in data/backups are not touched.')) . ' '
        . h(lang('The site stays closed to visitors until a backup is restored.')) . '</div>'
        . '<input type="hidden" name="restore_discard_confirm" value="' . h($state['id']) . '">'
        . '<div class="d-flex flex-wrap gap-3 mt-3">'
        . '<a class="pg-button pg-button-sm" href="./">' . h(lang('Cancel')) . '</a>'
        . '<button type="submit" class="pg-button pg-button-danger pg-button-sm" name="install_action" value="restore_discard" formnovalidate><i class="bi bi-trash" aria-hidden="true"></i>' . h(lang('Discard')) . '</button>'
        . '</div>';
}
