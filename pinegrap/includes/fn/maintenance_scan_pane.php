<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Maintenance scan pane of Site Settings: its head (what the last scan
 * found, Scan now), the Problems row drawn from the scan's lines, and the
 * Quarantine and ignored row drawn from the Security Scan's findings. The
 * Tools row is the maintenance tools' own markup
 * (pg_maintenance_tools_row_html()).
 *
 * The Problems row draws a tick box on every line the person may fix, the
 * bar above the list and the confirm; the fixes run in
 * includes/fn/maintenance_scan_fix.php (api.php maintenance_scan_fix). A
 * finding's own Quarantine, Ignore, Turn it off, Restore and Reopen stay
 * its buttons, run by the Security Scan's handler (api.php security_scan_act).
 *
 * Everything above the "Disk and database" line is pure but for lang(),
 * h() and the relative time words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');

// The names a grouped line gives before "and N more".
define('PG_MAINTENANCE_SCAN_GROUP_NAMED', 4);

/**
 * The rows of the pane in reading order. A key is its card's id without
 * pgset-, but for kept (pgset-scan-kept).
 *
 * @return string[]
 */
function pg_maintenance_scan_fold_order()
{
    return array('scan', 'tools', 'scan-kept', 'scan-schedule');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_maintenance_scan_fold_order()
 * @return array name, icon, tone
 */
function pg_maintenance_scan_fold_face($key)
{
    switch ($key) {
        case 'scan':
            return array('name' => lang('Problems'), 'icon' => 'bi-clipboard2-pulse', 'tone' => 'pg-tone-gray');
        case 'tools':
            return array('name' => lang('Tools'), 'icon' => 'bi-tools', 'tone' => 'pg-tone-gray');
        case 'scan-schedule':
            return array('name' => lang('Schedule'), 'icon' => 'bi-calendar-check', 'tone' => 'pg-tone-teal');
        default:
            return array('name' => lang('Quarantine and ignored'), 'icon' => 'bi-archive', 'tone' => 'pg-tone-gray');
    }
}

/**
 * A line's severity as its pill: words and tone, as the Security Scan
 * colours them (critical rose, high amber, medium blue, warning grey).
 *
 * @param string $severity critical, high, medium or warning
 * @return array words, tone class
 */
function pg_maintenance_scan_severity_face($severity)
{
    switch ((string) $severity) {
        case 'critical':
            return array(lang('Critical'), 'pg-tone-rose');
        case 'high':
            return array(lang('High'), 'pg-tone-amber');
        case 'medium':
            return array(lang('Medium'), 'pg-tone-blue');
    }

    return array(lang('Warning'), 'pg-tone-gray');
}

/**
 * The worst severity among the lines.
 *
 * @param array[] $lines
 * @return string '' for no line
 */
function pg_maintenance_scan_worst(array $lines)
{
    foreach (pg_maintenance_scan_severities() as $severity) {
        foreach ($lines as $line) {
            if ($line['severity'] === $severity) {
                return $severity;
            }
        }
    }

    return '';
}

/**
 * "4 problems", the number of lines: the one count of the head, the row and
 * the alert.
 *
 * @param int $count
 * @return string
 */
function pg_maintenance_scan_count_text($count)
{
    $count = (int) $count;

    return ($count === 1) ? lang('1 problem') : lang(array('string' => '{var:1} problems', 'vars' => $count));
}

/**
 * The Problems row's closed face: the number of lines and how many are of
 * the worst severity when that is high or critical, the worst severity's
 * pill and tone. A high or critical line opens the row.
 *
 * @param array[] $lines    the lines one person sees
 * @param bool    $scanned  a scan has finished
 * @return array line, pill, tone, attention
 */
function pg_maintenance_scan_fold_problems(array $lines, $scanned)
{
    if (!$lines) {
        if (!$scanned) {
            return array('line' => lang('Not scanned yet'), 'pill' => null, 'tone' => 'pg-tone-gray', 'attention' => false);
        }

        return array('line' => lang('Nothing to do'), 'pill' => array(lang('All clean'), 'pg-tone-teal'), 'tone' => 'pg-tone-gray', 'attention' => false);
    }

    $worst = pg_maintenance_scan_worst($lines);
    $face = pg_maintenance_scan_severity_face($worst);
    $line = pg_maintenance_scan_count_text(count($lines));

    if (in_array($worst, array('critical', 'high'), true)) {
        $of_worst = 0;

        foreach ($lines as $one) {
            $of_worst += ($one['severity'] === $worst) ? 1 : 0;
        }

        $line .= ' · ' . $of_worst . ' ' . mb_strtolower($face[0], 'UTF-8');
    }

    return array('line' => $line, 'pill' => $face, 'tone' => $face[1], 'attention' => in_array($worst, array('critical', 'high'), true));
}

/**
 * The Quarantine and ignored row's closed face.
 *
 * @param array $rows pg_security_section_rows()
 * @return array line, pill, tone, attention
 */
function pg_maintenance_scan_fold_kept(array $rows)
{
    $quarantined = 0;
    $ignored = 0;

    foreach ($rows as $row) {
        $quarantined += ((int) $row['state'] === PG_SECURITY_STATE_QUARANTINED) ? 1 : 0;
        $ignored += ((int) $row['state'] === PG_SECURITY_STATE_IGNORED) ? 1 : 0;
    }

    $line = (($quarantined === 0) ? lang('Nothing in quarantine') : lang(array('string' => '{var:1} in quarantine', 'vars' => $quarantined)))
        . ' · ' . (($ignored === 0) ? lang('nothing ignored') : lang(array('string' => '{var:1} ignored', 'vars' => $ignored)));

    return array('line' => $line, 'pill' => null, 'tone' => 'pg-tone-gray', 'attention' => false);
}

/**
 * The quarantined and ignored findings, quarantined first.
 *
 * @param array $rows pg_security_section_rows(), in the section's order
 * @return array
 */
function pg_maintenance_scan_kept_rows(array $rows)
{
    $kept = array();

    foreach (array(PG_SECURITY_STATE_QUARANTINED, PG_SECURITY_STATE_IGNORED) as $state) {
        foreach ($rows as $row) {
            if ((int) $row['state'] === $state) {
                $kept[] = $row;
            }
        }
    }

    return $kept;
}

/**
 * What a running scan is doing, in words.
 *
 * @param array $state    pg_maintenance_scan_state()
 * @param array $security pg_security_scan_state() of the Security Scan
 * @return string '' when no scan runs
 */
function pg_maintenance_scan_progress(array $state, array $security)
{
    if ((int) $state['started'] === 0) {
        return '';
    }

    $number = function ($value) {
        return function_exists('pg_format_number') ? pg_format_number((int) $value, 0) : number_format((int) $value);
    };

    if ($state['phase'] === 'checks') {
        return lang('Scanning now: the checks');
    }

    if ($state['phase'] === 'tools') {
        return lang('Scanning now: the tools');
    }

    if ((int) $security['started'] > 0) {
        switch ($security['phase']) {
            case 'content':
                return lang(array('string' => 'Scanning now: stored content, {var:1} records so far', 'vars' => $number($security['records'])));
            case 'accounts':
                return lang('Scanning now: accounts and settings');
        }

        return lang(array('string' => 'Scanning now: files, {var:1} so far', 'vars' => $number($security['files'])));
    }

    return lang('Scanning now');
}

/**
 * The head's face: its tile, title and line.
 *
 * @param array  $counts   the lines' counts (pg_maintenance_scan_counts())
 * @param int    $finished when the last scan finished, 0 for never
 * @param string $progress pg_maintenance_scan_progress(), '' when idle
 * @param string $when     the last scan's time in words
 * @param array  $security pg_security_scan_state(): its last files and records
 * @param string $schedule pg_maintenance_scan_schedules(); "By hand only"
 *                         adds "No scheduled scan" to the line
 * @param bool   $kept     pg_maintenance_scan_kept_by(); false adds it too
 * @return array tone, icon, title, line, running
 */
function pg_maintenance_scan_head_face(array $counts, $finished, $progress, $when, array $security, $schedule = 'daily', $kept = true)
{
    $number = function ($value) {
        return function_exists('pg_format_number') ? pg_format_number((int) $value, 0) : number_format((int) $value);
    };

    $lines = (int) $counts['lines'];

    if ($lines > 0) {
        $face = array('tone' => 'pg-tone-amber', 'icon' => 'bi-exclamation-triangle', 'title' => ($lines === 1) ? lang('1 problem found') : lang(array('string' => '{var:1} problems found', 'vars' => $lines)));
    } elseif ((int) $finished > 0) {
        $face = array('tone' => 'pg-tone-teal', 'icon' => 'bi-check-lg', 'title' => lang('No problem found'));
    } else {
        $face = array('tone' => 'pg-tone-gray', 'icon' => 'bi-clipboard2-pulse', 'title' => lang('Not scanned yet'));
    }

    if ((string) $progress !== '') {
        $face['line'] = (string) $progress;
    } elseif ((int) $finished > 0) {
        $face['line'] = lang(array(
            'string' => 'Last scan {var:1} · {var:2} checks, {var:3} files, {var:4} records · {var:5} checks clean',
            'vars'   => array($when, $number($counts['checks']), $number($security['last_files']), $number($security['last_records']), $number($counts['clean'])),
        ));
    } else {
        $face['line'] = lang('Run the first scan to see the site\'s state.');
    }

    if (((string) $progress === '') && (($schedule === 'manual') || !$kept)) {
        $face['line'] .= ' · ' . lang('No scheduled scan');
    }

    $face['running'] = ((string) $progress !== '');

    return $face;
}

/**
 * The head: the result on the left, Scan now on the right, and under them
 * the Security Scan's quiet lines (development mode, files not judged).
 *
 * @param array    $face  pg_maintenance_scan_head_face()
 * @param string[] $notes plain-text lines said under the head
 * @param string   $info  an info line that opens Application Access (new
 *                        application keys), '' for none
 * @return string HTML
 */
function pg_maintenance_scan_head_html(array $face, array $notes = array(), $info = '')
{
    $quiet = '';

    foreach ($notes as $note) {
        $quiet .= '
            <p class="pg-text-meta fg-secondary mb-0 mt-2">' . h($note) . '</p>';
    }

    if ((string) $info !== '') {
        $quiet .= '
            <p class="pg-text-meta fg-secondary mb-0 mt-2" id="pg_mscan_info"><i class="bi bi-info-circle me-1" aria-hidden="true"></i><a href="api_settings.php">' . h($info) . '</a></p>';
    }

    return '
        <div id="pg_mscan_head">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="pg-result flex-grow-1" role="status" aria-live="polite">
                    <span class="pg-icon-tile ' . h($face['tone']) . '" aria-hidden="true"><i class="bi ' . h($face['icon']) . '"></i></span>
                    <div><span class="pg-result-title">' . h($face['title']) . '</span><span class="pg-result-line" id="pg_mscan_line">' . h($face['line']) . '</span></div>
                </div>
                <button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" id="pg_mscan_now"'
        . ($face['running'] ? ' disabled' : '')
        . ' data-pg-scan-failed="' . h(lang('The scan could not go on. Reload the page and try again.')) . '"'
        . ' data-pg-busy-label="' . h(lang('Scanning')) . '" data-pg-idle-label="' . h(lang('Scan now')) . '">'
        . '<i class="bi bi-arrow-repeat" aria-hidden="true"></i><span class="pg-btn-label">' . h($face['running'] ? lang('Scanning') : lang('Scan now')) . '</span></button>
            </div>' . $quiet . '
        </div>';
}

/**
 * The screens of work of their own a line may lead to, by their file:
 * the name the button opens them by. Another screen is "Open its screen".
 *
 * @return array file => English label
 */
function pg_maintenance_scan_screens()
{
    return array(
        'software_update.php' => 'Open Software Updater',
        'backups.php'         => 'Open Backups',
        'database_engine.php' => 'Open Database Engine',
        'software_repair.php' => 'Open Repair Software',
    );
}

/**
 * Where a way out of a line leads, for one person: a Site Settings row opens
 * inside the dialog (a row of this section moves inside the pane), a screen
 * of work of its own is named, and a place the person may not use gives
 * nothing. Pure but for lang() and the registry's anchors.
 *
 * @param string        $href     the check's address
 * @param int           $role     the reader's role
 * @param bool          $hosted   pg_hosted()
 * @param callable|null $may_open pane key => bool; null: every pane opens
 * @return array kind (setting, here, screen, ''), pane, section, href, label
 */
function pg_maintenance_scan_way_out($href, $role, $hosted = false, $may_open = null)
{
    $href = (string) $href;
    $none = array('kind' => '', 'pane' => '', 'section' => '', 'href' => '', 'label' => '');

    if ($href === '') {
        return $none;
    }

    $file = basename((string) parse_url($href, PHP_URL_PATH));
    $section = (string) parse_url($href, PHP_URL_FRAGMENT);

    if (preg_match('~^settings_([a-z_]+)\.php$~', $file, $match) && (strpos($href, '//') === false)) {
        $pane = $match[1];
        $anchors = function_exists('pg_settings_legacy_anchors') ? pg_settings_legacy_anchors() : array();

        // An old anchor arrives where its card lives now.
        if (($section !== '') && isset($anchors[$section]) && ($anchors[$section][0] !== $pane) && ($pane === 'maintenance')) {
            list($pane, $section) = $anchors[$section];
        }

        if (is_callable($may_open) && !call_user_func($may_open, $pane)) {
            return $none;
        }

        return array(
            'kind'    => (($pane === 'maintenance_scan') && ($section !== '')) ? 'here' : 'setting',
            'pane'    => $pane,
            'section' => $section,
            'href'    => $href,
            'label'   => lang('Open the setting'),
        );
    }

    if (($file === 'software_repair.php') && (((int) $role !== 0) || $hosted)) {
        return $none;
    }

    // The Backup Manager opens for the Designer and the Administrator.
    if (($file === 'backups.php') && !pg_backup_role_allowed((int) $role)) {
        return $none;
    }

    $screens = pg_maintenance_scan_screens();

    return array(
        'kind'    => 'screen',
        'pane'    => '',
        'section' => '',
        'href'    => $href,
        'label'   => isset($screens[$file]) ? lang($screens[$file]) : lang('Open its screen'),
    );
}

/**
 * The button of a line with no fix: a Site Settings row opens inside the
 * dialog, never by a page load; a screen of its own is a link named for it.
 *
 * @param array         $where    text, href
 * @param int           $role     the reader's role
 * @param callable|null $may_open pane key => bool
 * @return string HTML of the button, '' for none
 */
function pg_maintenance_scan_where_button(array $where, $role = 0, $may_open = null)
{
    $way = pg_maintenance_scan_way_out((string) $where['href'], $role, function_exists('pg_hosted') && pg_hosted(), $may_open);
    $label = '<span class="pg-btn-label">' . h($way['label']) . '</span>';

    if ($way['kind'] === 'here') {
        return '<button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-pg-set-goto="' . h($way['section']) . '"><i class="bi bi-sliders" aria-hidden="true"></i>' . $label . '</button>';
    }

    if ($way['kind'] === 'setting') {
        return '<button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-pg-settings="' . h($way['pane']) . '"'
            . (($way['section'] !== '') ? ' data-pg-settings-section="' . h($way['section']) . '"' : '') . '><i class="bi bi-sliders" aria-hidden="true"></i>' . $label . '</button>';
    }

    if ($way['kind'] === 'screen') {
        return '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($way['href']) . '"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . $label . '</a>';
    }

    return '';
}

/**
 * A line's list under it (the missing rules, the folders that refuse a
 * write, the tables that need repair, the records to trim), as the Tools
 * row draws a tool's facts.
 *
 * @param array[] $rows label, when
 * @return string HTML, '' for none
 */
function pg_maintenance_scan_line_rows_html(array $rows)
{
    $html = '';

    foreach ($rows as $row) {
        // A path or a table name (one word) is set in monospace, a sentence
        // ("Records older than 90 days") as text.
        $label = (strpos((string) $row['label'], ' ') === false) ? '<span class="font-monospace text-break">' . h($row['label']) . '</span>' : h($row['label']);
        $html .= '
                        <li class="pg-text-meta">' . $label
            . (((string) $row['when'] !== '') ? ': <span class="fg-secondary">' . h($row['when']) . '</span>' : '') . '</li>';
    }

    return ($html !== '') ? '
                    <ul class="list-unstyled mb-0 mt-1">' . $html . '
                    </ul>' : '';
}

/**
 * One problem line as a row of the list. A single finding keeps its own
 * buttons; a grouped line opens to its single findings, each with its own.
 *
 * @param array         $line     a line of pg_maintenance_scan_list()
 * @param array         $findings finding id => its row of pg_security_section_rows()
 * @param int           $role     the reader's role, for the way out
 * @param callable|null $may_open pane key => bool, for the way out
 * @return string HTML
 */
function pg_maintenance_scan_problem_row(array $line, array $findings, $role = 2, $may_open = null)
{
    $face = pg_maintenance_scan_severity_face($line['severity']);
    $icon = ($line['source'] === 'security') ? 'bi-shield-exclamation' : (($line['source'] === 'tool') ? 'bi-trash' : 'bi-exclamation-triangle');
    $slug = preg_replace('/[^a-z0-9_-]/', '-', strtolower($line['id']));
    $parts = array();

    if (($line['place'] !== '') && ($line['source'] === 'security')) {
        $parts[] = '<span class="font-monospace text-break">' . h($line['place']) . '</span>';
    }

    if ($line['detail'] !== '') {
        $parts[] = h($line['detail']);
    }

    if ($line['note'] !== '') {
        $parts[] = h($line['note']);
    }

    if ((int) $line['found_at'] > 0) {
        $parts[] = h(lang(array('string' => 'found {var:1}', 'vars' => strip_tags(get_relative_time(array('timestamp' => (int) $line['found_at'], 'mid_sentence' => true))))));
    }

    $text = $parts ? '
                    <div class="pg-list-row-text">' . implode(' · ', $parts) . '</div>' : '';
    $text .= pg_maintenance_scan_line_rows_html(isset($line['rows']) ? (array) $line['rows'] : array());
    $actions = '';
    $under = '';

    if ($line['count'] > 1) {
        // A grouped line: the first places named, then how many more.
        $places = array();

        foreach ($line['items'] as $item) {
            $places[] = is_array($item) ? (string) $item['place'] : (string) $item;
        }

        $named = array_slice($places, 0, PG_MAINTENANCE_SCAN_GROUP_NAMED);
        $more = count($places) - count($named);
        $text .= '
                    <div class="pg-list-row-text"><span class="font-monospace text-break">' . h(implode(', ', $named)) . '</span>'
            . (($more > 0) ? ' ' . h(lang(array('string' => 'and {var:1} more', 'vars' => $more))) : '') . '</div>';

        if ($line['source'] === 'security') {
            $rows = '';

            foreach ($line['items'] as $item) {
                if (is_array($item) && isset($findings[(int) $item['finding']])) {
                    $rows .= pg_security_section_row($findings[(int) $item['finding']]);
                }
            }

            if ($rows !== '') {
                $actions = '<button type="button" class="pg-button pg-button-ghost pg-button-sm no-submit" data-pg-mscan-group="pg_mscan_group_' . h($slug) . '" aria-expanded="false" aria-controls="pg_mscan_group_' . h($slug) . '"'
                    . ' data-pg-open-label="' . h(lang(array('string' => 'Show the {var:1} findings', 'vars' => (int) $line['count']))) . '" data-pg-close-label="' . h(lang('Hide the findings')) . '">'
                    . '<span class="pg-btn-label">' . h(lang(array('string' => 'Show the {var:1} findings', 'vars' => (int) $line['count']))) . '</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button>';
                $under = '
                    <ul class="list-unstyled mb-0 mt-2" id="pg_mscan_group_' . h($slug) . '" hidden>' . $rows . '
                    </ul>';
            }
        }
    } elseif (($line['source'] === 'security') && isset($findings[(int) $line['finding']])) {
        $own = pg_security_section_buttons($findings[(int) $line['finding']]);
        $actions = $own['buttons'];
        $under = $own['note'];
    }

    // The tick box: safe ticked, asks unticked; kind none and a fix above
    // the role have a dash.
    $tickable = pg_maintenance_scan_tickable($line);

    if ($line['fix']['kind'] === 'none') {
        $text .= '
                    <div class="pg-list-row-text">' . h($line['where']['text']) . '</div>';
        $actions .= pg_maintenance_scan_where_button($line['where'], $role, $may_open);
    } elseif ($tickable) {
        $text .= '
                    <div class="pg-list-row-text" data-pg-mscan-says>' . h($line['fix']['sentence']) . '</div>';
    }

    // Clean Up opens the same list as its line in the Tools row, under
    // this line, read on the click (includes/fn/clean_up_tool.php).
    if ($tickable && ($line['fix']['action'] === 'clean_up')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');
        $actions .= pg_clean_up_open_button('pg_mscan_clean_up_box');
        $under .= pg_clean_up_box_html('pg_mscan_clean_up_box');
    }

    $title_id = 'pg_mscan_title_' . $slug;

    if ($tickable) {
        $effects = function_exists('pg_maintenance_scan_fix_effects') ? pg_maintenance_scan_fix_effects($line) : array();
        $box = '<input type="checkbox" class="check" id="pg_mscan_tick_' . h($slug) . '" aria-labelledby="' . h($title_id) . '"'
            . ($effects ? ' data-pg-mscan-effects="' . h(json_encode(array_column($effects, 'text'))) . '"' : '')
            . (($line['fix']['action'] === 'ignore') ? ' data-pg-mscan-ignore' : '')
            . (($line['fix']['action'] === 'quarantine') ? ' data-pg-mscan-moves' : '')
            . ' data-pg-mscan-tick="' . h($line['id']) . '" data-pg-mscan-kind="' . h($line['fix']['kind']) . '"'
            . (($line['fix']['kind'] === 'safe') ? ' checked' : '') . '>';
    } else {
        $box = '<span class="fg-secondary" aria-hidden="true">–</span>';
    }

    return '
            <li class="d-flex align-items-start" data-pg-mscan-line="' . h($line['id']) . '" data-pg-mscan-severity="' . h($line['severity']) . '">
                <span class="pg-mscan-tick">' . $box . '</span>
                <div class="pg-list-row flex-grow-1 min-w-0">
                <span class="pg-icon-tile ' . h($face[1]) . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>
                <div class="pg-list-row-main">
                    <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title" id="' . h($title_id) . '">' . h($line['title']) . '</span><span class="pg-pill ' . h($face[1]) . '">' . h($face[0]) . '</span></div>' . $text
        . (($actions !== '') ? '
                    <div class="pg-list-row-actions flex-wrap">' . $actions . '</div>' : '') . $under . '
                </div>
                </div>
            </li>';
}

/**
 * Does a line carry a tick box: a safe or asking fix the person may run.
 *
 * @param array $line a line of pg_maintenance_scan_list() for one person
 * @return bool
 */
function pg_maintenance_scan_tickable(array $line)
{
    return in_array($line['fix']['kind'], array('safe', 'asks'), true);
}

/**
 * The bar above the list: "4 selected", Select all, Select none and Fix the
 * selected, off at 0. The words the client swaps are on the bar.
 *
 * @param int $ticked the boxes ticked when the list is drawn
 * @return string HTML
 */
function pg_maintenance_scan_fix_bar_html($ticked)
{
    $ticked = (int) $ticked;

    return '
                <span class="d-flex flex-wrap align-items-center gap-3 ms-auto" id="pg_mscan_bar"'
        . ' data-pg-count-text="' . h(lang('{var:1} selected')) . '" data-pg-fix-one="' . h(lang('Fix the selected one')) . '" data-pg-fix-many="' . h(lang('Fix the selected')) . '"'
        . ' data-pg-word-fixing="' . h(lang('Fixing')) . '" data-pg-word-fixed="' . h(lang('Repaired')) . '" data-pg-word-failed="' . h(lang('Could not be fixed')) . '">
                    <span class="pg-text-meta" id="pg_mscan_count">' . h(lang(array('string' => '{var:1} selected', 'vars' => $ticked))) . '</span>
                    <button type="button" class="pg-button pg-button-ghost pg-button-sm no-submit" data-pg-mscan-select="all">' . h(lang('Select all')) . '</button>
                    <button type="button" class="pg-button pg-button-ghost pg-button-sm no-submit" data-pg-mscan-select="none">' . h(lang('Select none')) . '</button>
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" id="pg_mscan_fix"' . (($ticked === 0) ? ' disabled' : '') . '>'
        . '<i class="bi bi-wrench-adjustable" aria-hidden="true"></i><span class="pg-btn-label">' . h(($ticked === 1) ? lang('Fix the selected one') : lang('Fix the selected')) . '</span></button>
                </span>';
}

/**
 * The Problems row opened: the filter by severity with its counts, then the
 * lines; with none, "Nothing to do".
 *
 * @param array[] $lines    the lines one person sees
 * @param array   $findings finding id => row
 * @param bool    $scanned  a scan has finished
 * @param int           $role     the reader's role, for the ways out
 * @param callable|null $may_open pane key => bool, for the ways out
 * @return string HTML
 */
function pg_maintenance_scan_problems_html(array $lines, array $findings, $scanned = true, $role = 2, $may_open = null)
{
    if (!$lines) {
        return '<p class="pg-text-2 mb-0">' . h($scanned ? lang('Nothing to do') : lang('Run the first scan to see the site\'s state.')) . '</p>';
    }

    $counts = array();

    foreach ($lines as $line) {
        $counts[$line['severity']] = isset($counts[$line['severity']]) ? $counts[$line['severity']] + 1 : 1;
    }

    $seg = '<button type="button" class="pg-seg-item no-submit" aria-pressed="true" data-pg-mscan-filter="">' . h(lang('All')) . ' <span class="pg-seg-count">' . count($lines) . '</span></button>';

    foreach (pg_maintenance_scan_severities() as $severity) {
        if (!empty($counts[$severity])) {
            $face = pg_maintenance_scan_severity_face($severity);
            $seg .= '<button type="button" class="pg-seg-item no-submit" aria-pressed="false" data-pg-mscan-filter="' . $severity . '">' . h($face[0]) . ' <span class="pg-seg-count">' . (int) $counts[$severity] . '</span></button>';
        }
    }

    $rows = '';
    $ticked = 0;
    $boxes = 0;

    foreach ($lines as $line) {
        $rows .= pg_maintenance_scan_problem_row($line, $findings, $role, $may_open);

        if (pg_maintenance_scan_tickable($line)) {
            $boxes++;
            $ticked += ($line['fix']['kind'] === 'safe') ? 1 : 0;
        }
    }

    return '
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <span class="pg-seg pg-seg-wrap" role="group" aria-label="' . h(lang('Filter')) . '">' . $seg . '</span>' . (($boxes > 0) ? pg_maintenance_scan_fix_bar_html($ticked) : '') . '
            </div>
            <div id="pg_mscan_result" role="status" aria-live="polite"></div>
            <ul class="list-unstyled mb-0" id="pg_mscan_rows">' . $rows . '
            </ul>' . (($boxes > 0) && function_exists('pg_maintenance_scan_fix_confirm_html') ? pg_maintenance_scan_fix_confirm_html() : '');
}

/**
 * The Quarantine and ignored row opened: the Security Scan's own rows, with
 * Restore and Reopen.
 *
 * @param array $kept pg_maintenance_scan_kept_rows()
 * @return string HTML
 */
function pg_maintenance_scan_kept_html(array $kept)
{
    if (!$kept) {
        return '<p class="pg-text-2 mb-0">' . h(lang('Nothing is in quarantine and nothing is ignored.')) . '</p>';
    }

    return pg_security_section_list($kept, false);
}

/**
 * One sentence for a schedule nothing keeps: the "Maintenance scan" job is
 * switched off, or the server does not run it. '' while something runs it.
 *
 * @param array  $standing  pg_cron_job_standing_now('maintenance_scan_job')
 * @param int    $now
 * @param string $time_code pg_maintenance_fold_time()
 * @param string $date_code pg_maintenance_fold_time()
 * @return string
 */
function pg_maintenance_scan_unkept_line(array $standing, $now, $time_code, $date_code)
{
    switch ($standing['state']) {
        case 'off':
            return lang('Nothing scans: the "Maintenance scan" job is off');
        case 'aside':
            return lang(array('string' => 'The "Maintenance scan" job is off; it last ran {var:1}', 'vars' => pg_maintenance_fold_time((int) $standing['last'], $now, $time_code, $date_code)));
        case 'general':
            return lang('Nothing scans: the general job is not running');
        case 'task':
            return lang('Nothing scans: no server task runs the "Maintenance scan" job');
    }

    return '';
}

/**
 * The Schedule row's closed line: how often, and that a scheduled scan
 * reports and fixes nothing. A weekly scan names the weekday and a monthly
 * one the day of its next run, as the schedule counts from the last scan.
 * A schedule nothing keeps says that instead.
 *
 * @param string   $schedule pg_maintenance_scan_schedules()
 * @param int|null $next     pg_maintenance_scan_next_due(); 0 for at once
 * @param int      $now
 * @param string   $unkept   pg_maintenance_scan_unkept_line()
 * @return string
 */
function pg_maintenance_scan_schedule_line($schedule, $next, $now, $unkept = '')
{
    if ($schedule === 'manual') {
        return lang('By hand only');
    }

    if ($unkept !== '') {
        return $unkept;
    }

    $at = ((int) $next > (int) $now) ? (int) $next : (int) $now;

    if ($schedule === 'weekly') {
        $days = array(1 => lang('Monday'), 2 => lang('Tuesday'), 3 => lang('Wednesday'), 4 => lang('Thursday'), 5 => lang('Friday'), 6 => lang('Saturday'), 7 => lang('Sunday'));
        $often = lang(array('string' => 'Every week, on {var:1}', 'vars' => $days[(int) date('N', $at)]));
    } elseif ($schedule === 'monthly') {
        $often = lang(array('string' => 'Every month, on day {var:1}', 'vars' => (int) date('j', $at)));
    } else {
        $often = lang('Every day');
    }

    return $often . ' · ' . lang('scans and reports, fixes nothing by itself');
}

/**
 * The Schedule row's closed face: teal "On" while a schedule runs, amber
 * "Off" for by hand only and for a schedule nothing keeps.
 *
 * @param string   $schedule
 * @param int|null $next
 * @param int      $now
 * @param string   $unkept   pg_maintenance_scan_unkept_line()
 * @return array line, pill, tone, attention
 */
function pg_maintenance_scan_fold_schedule($schedule, $next, $now, $unkept = '')
{
    $off = ($schedule === 'manual') || ($unkept !== '');

    return array(
        'line'      => pg_maintenance_scan_schedule_line($schedule, $next, $now, $unkept),
        'pill'      => $off ? array(lang('Off'), 'pg-tone-amber') : array(lang('On'), 'pg-tone-teal'),
        'tone'      => $off ? 'pg-tone-amber' : 'pg-tone-teal',
        'attention' => false,
    );
}

/**
 * The Schedule row opened: the four choices as one segmented control, saved
 * by the dialog's Save (maintenance_scan_schedule), one help line, a line
 * for a schedule nothing keeps that opens Scheduled jobs, and with the
 * operations alerts off a line that says so and opens them.
 *
 * @param string $schedule
 * @param bool   $alerts_on pg_ops_alerts_enabled()
 * @param string $unkept    pg_maintenance_scan_unkept_line()
 * @return string HTML
 */
function pg_maintenance_scan_schedule_html($schedule, $alerts_on, $unkept = '')
{
    $words = array(
        'daily'   => lang('Daily'),
        'weekly'  => lang('Weekly'),
        'monthly' => lang('Monthly'),
        'manual'  => lang('By hand only'),
    );
    $items = '';

    foreach (pg_maintenance_scan_schedules() as $choice) {
        $id = 'maintenance_scan_schedule_' . $choice;
        $items .= '
                    <label class="pg-seg-item" for="' . $id . '"><input class="visually-hidden" type="radio" name="maintenance_scan_schedule" id="' . $id . '" value="' . $choice . '"' . (($schedule === $choice) ? ' checked="checked"' : '') . '/>' . h($words[$choice]) . '</label>';
    }

    // A sentence and the quiet button to the row of Updates and maintenance
    // that answers it.
    $way = function ($sentence, $section, $icon, $label) {
        return '
                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                    <p class="pg-text-2 mb-0 flex-grow-1">' . h($sentence) . '</p>
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-pg-settings="maintenance" data-pg-settings-section="' . $section . '"><i class="bi ' . $icon . '" aria-hidden="true"></i><span class="pg-btn-label">' . h($label) . '</span></button>
                </div>';
    };
    $off = '';

    if (($unkept !== '') && ($schedule !== 'manual')) {
        $off .= $way(lang('The schedule is kept only while Scheduled jobs runs the "Maintenance scan" job.'), 'pgset-cron', 'bi-clock-history', lang('Open Scheduled jobs'));
    }

    if (!$alerts_on) {
        $off .= $way(lang('Alerts are off: nobody is told.'), 'pgset-alerts', 'bi-bell', lang('Open Operations alerts'));
    }

    return '
                <div class="pg-seg flex-wrap" role="radiogroup" aria-label="' . h(lang('Schedule')) . '">' . $items . '
                </div>
                <p class="pg-text-2 mt-3 mb-0">' . h(lang('A scheduled scan lists what it finds and sends an operations alert. It never fixes anything by itself.')) . '</p>' . $off;
}

// ── Disk and database ──

/**
 * A config_text row as it is now. pg_config_text() keeps the value a request
 * read first, and the answer of a Scan now step is drawn after its run
 * wrote the rows again.
 *
 * @param string $name
 * @return mixed the decoded JSON, null for none
 */
function pg_maintenance_scan_row_now($name)
{
    if (!pg_schema_has('config_text')) {
        return null;
    }

    return json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'"), true);
}

/**
 * Which Site Settings panes this person may open. The scan's own answers
 * draw the rows again without the settings screen, so its list is loaded
 * here.
 *
 * @param array $viewer the row validate_user() returned
 * @return callable pane key => bool
 */
function pg_maintenance_scan_may_open(array $viewer)
{
    if (!defined('PG_SETTINGS_MENU')) {
        define('PG_SETTINGS_MENU', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

    return function ($pane) use ($viewer) {
        return pg_settings_may_open($pane, $viewer);
    };
}

/**
 * Everything the pane draws from the scan, for one person: the head, the
 * Problems and the Quarantine and ignored rows, their faces. Read by the
 * pane and by the answers of api.php that draw it again.
 *
 * @param int        $role
 * @param array|null $user the row validate_user() returned, for the panes a
 *                         way out may open
 * @return array ready, running, head, problems, list, schedule, faces (scan,
 *               scan-kept, scan-schedule)
 */
function pg_maintenance_scan_view($role, $user = null)
{
    // A way out is offered only to whoever may open its Site Settings pane.
    $viewer = is_array($user) ? $user : array('role' => (int) $role);
    $may_open = pg_maintenance_scan_may_open($viewer);

    $ready = function_exists('pg_security_finding_ready') && pg_security_finding_ready();
    $list = pg_maintenance_scan_list($role, pg_maintenance_scan_state(pg_maintenance_scan_row_now(PG_MAINTENANCE_SCAN_STATE)));
    $state = $list['state'];
    $rows = $ready ? pg_security_section_rows() : array();
    $security = pg_security_scan_state($ready ? pg_maintenance_scan_row_now(PG_SECURITY_SCAN_STATE) : null);
    $findings = array();

    foreach ($rows as $row) {
        $findings[(int) $row['id']] = $row;
    }

    $when = ((int) $state['finished'] > 0)
        ? pg_maintenance_fold_time((int) $state['finished'], time(), pg_time_format_code(), get_date_format_code())
        : '';

    $notes = array();

    if (function_exists('pg_development_mode') && pg_development_mode() && $rows) {
        $notes[] = pg_security_development_line();
    }

    if ($ready && pg_security_files_last_unjudged()) {
        $notes[] = pg_security_files_unjudged_text();
    }

    // New application keys are information, not problems: one line that
    // opens Application Access, for whoever may open it.
    $info = (((int) $role <= 2) && function_exists('pg_security_new_key_count_now'))
        ? pg_security_new_key_line(pg_security_new_key_count_now(time()))
        : '';

    $standing = pg_cron_job_standing_now('maintenance_scan_job');
    $unkept = pg_maintenance_scan_unkept_line($standing, time(), pg_time_format_code(), get_date_format_code());

    $face = pg_maintenance_scan_head_face($list['counts'], (int) $state['finished'], pg_maintenance_scan_progress($state, $security), $when, $security, $state['schedule'], pg_maintenance_scan_kept_by($standing));
    $kept = pg_maintenance_scan_kept_rows($rows);

    return array(
        'ready'    => $ready,
        'running'  => $face['running'],
        'head'     => pg_maintenance_scan_head_html($face, $notes, $info),
        'problems' => pg_maintenance_scan_problems_html($list['lines'], $findings, (int) $state['finished'] > 0, (int) $role, $may_open),
        'list'     => pg_maintenance_scan_kept_html($kept),
        'faces'    => array(
            'scan'      => pg_maintenance_scan_fold_problems($list['lines'], (int) $state['finished'] > 0),
            'scan-kept' => pg_maintenance_scan_fold_kept($rows),
            'scan-schedule' => pg_maintenance_scan_fold_schedule($state['schedule'], pg_maintenance_scan_next_due($state['schedule'], (int) $state['finished']), time(), $unkept),
        ),
        'schedule' => pg_maintenance_scan_schedule_html($state['schedule'], function_exists('pg_ops_alerts_enabled') && pg_ops_alerts_enabled(), $unkept),
    );
}

/**
 * The row left at a place a card moved out of: one line and the quiet
 * button that opens the Maintenance scan on the card's row. Pure but for
 * lang() and h().
 *
 * @param string $sentence what moved, translated
 * @param string $section  the card's id in the Maintenance scan
 * @return array html, line, pill, attention
 */
function pg_maintenance_scan_moved_row($sentence, $section)
{
    return array(
        'html' => '
    <div class="pg-set-card">
        <div class="card">
            <div class="card-body">
                <p class="pg-text-2 mb-3">' . h($sentence) . '</p>
                <button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-pg-settings="maintenance_scan" data-pg-settings-section="' . h($section) . '"><i class="bi bi-clipboard2-pulse" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Open Maintenance scan')) . '</span></button>
            </div>
        </div>
    </div>',
        'line' => lang('Moved to Maintenance scan'),
        'pill' => null,
        'attention' => false,
    );
}
