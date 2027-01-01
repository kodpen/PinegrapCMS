<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The maintenance scan: one list of what maintenance finds wrong. One run
 * reads the System Status checks, the maintenance tools and the Security
 * Scan, inside a time budget and resumable, and keeps its state in the
 * config_text row maintenance_scan. A problem line is only something a check
 * found wrong at this scan: a healthy check, a tool with nothing wrong, the
 * files of data/temp and a quarantined or ignored finding give no line. A
 * check and the tool that repairs it are one line; more than three open
 * findings of one kind are one line with their count.
 *
 * The scan only reads: it calls no fix and deletes nothing. A scheduled
 * run tells its new lines by one operations alert; a run by hand tells
 * nothing. Security findings stay in security_finding and are read live, never copied
 * into the state row.
 *
 * Everything above the "Disk and database" line is pure but for lang().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');

// The config_text row of the scan: schedule, the run's phase, the last
// finished run's lines and counts, the first sighting of each line.
define('PG_MAINTENANCE_SCAN_STATE', 'maintenance_scan');

// More open findings of one kind than this are one line with their count.
define('PG_MAINTENANCE_SCAN_GROUP_OVER', 3);

// A check's list under its line (the missing rules, the folders that refuse
// a write, the tables that need repair) keeps this many rows.
define('PG_MAINTENANCE_SCAN_ROWS', 12);

// A line the scan no longer sees keeps its first sighting this long after it
// was last seen, so one that comes back within it is not new again.
define('PG_MAINTENANCE_SCAN_REMEMBER', 30 * 86400);

/**
 * The severities of a line, worst first.
 *
 * @return string[]
 */
function pg_maintenance_scan_severities()
{
    return array('critical', 'high', 'medium', 'warning');
}

/**
 * The phases of one run, in order.
 *
 * @return string[]
 */
function pg_maintenance_scan_phases()
{
    return array('checks', 'tools', 'security', 'done');
}

/**
 * The fix-kind map: every System Status check, every maintenance tool and
 * every Security Scan finding kind, with what a line of it may do.
 *
 * Each entry: kind (safe, asks, none; '' for a tool that never makes a line
 * of its own), action (the panel action that fixes it, '' for none), role
 * (the highest role number that may run the fix: 0 administrator, 2
 * manager). A check whose fix is a tool names it in tool; the line is then
 * safe only while that tool is offered. tests/maintenance_scan_test.php
 * fails for a check, tool or kind with no entry.
 *
 * @return array check, tool, security: key => entry
 */
function pg_maintenance_scan_fix_map()
{
    $none = array('kind' => 'none', 'action' => '', 'role' => 0, 'tool' => '');
    $tool_only = array('kind' => '', 'action' => '', 'role' => 0, 'tool' => '');

    $check = array();

    foreach (array(
        'Encryption Key', 'Directory File Integrity', 'SSL Status', 'Certificate Chain', 'Post-Quantum Key Exchange', 'CA Store', 'Password Hint', 'CAPTCHA Protection',
        'Strong Password', 'Web Application Firewall', 'Unknown Bot Filtering', 'Unlisted Proxy', 'IndexNow', 'Late Notices',
        'Tax Zone', 'Marketplace Prices', 'Return Period', 'Withdrawal Online',
        'PHP Version', 'PHP Security Fixes', 'Storage Engine', 'Database Answer Time', 'Visitor Summary',
        'PHP Extensions', 'PHP Directives', 'PHP Memory', 'CORS Preflight', 'WebP At Own Address', 'Canvas Drawing',
        'Last Backup', 'Software Update', 'Scheduled Tasks', 'Webhooks', 'Operations Alerts',
        'Object Storage', 'Maintenance Mode', 'Product Feeds', 'Google Merchant Center', 'Payment Mode',
        'Incoming E-mail', 'e-Fatura Threshold', 'Default Shipping Carrier', 'Unpaid Transfers', 'Card Orders', 'Card Data', 'Automatic E-mails', 'Form Choices', 'Detail Date Filters', 'Regions of Closed Pages', 'Access of Record Pages', 'Workspace Memory', 'Site Keeper', 'Assistants\' Keys', 'Taxed Gift Cards', 'Session Storage', 'Shop Prices',
    ) as $key) {
        $check[$key] = $none;
    }

    // The checks a tool repairs: the check's words, the tool's fix.
    $check['Web Server Rules'] = array('kind' => 'safe', 'action' => 'server_config_repair', 'role' => 0, 'tool' => 'Web Server Rules');
    $check['Write Permissions'] = array('kind' => 'safe', 'action' => 'write_permissions_repair', 'role' => 0, 'tool' => 'Write Permissions');
    $check['CA Certificate Bundle'] = array('kind' => 'safe', 'action' => 'ca_bundle_update', 'role' => 0, 'tool' => 'ca_bundle_update');
    $check['Database Health'] = array('kind' => 'safe', 'action' => 'database_deep_check', 'role' => 2, 'tool' => 'database_deep_check');

    // Records older than the kept period are removed in place, as Database
    // Engine's "Clean up visitor records now" does; they cannot come back.
    // Without such records the table is a matter for Database Engine.
    $check['Visitor Records'] = array('kind' => 'asks', 'action' => 'visitor_cleanup', 'role' => 2, 'tool' => 'visitor_cleanup');

    // A tool is never a problem; only Clean Up makes a line, while a retired
    // release file is on the disk.
    $tool = array(
        'database_deep_check' => $tool_only,
        'purge_cache'         => $tool_only,
        'ca_bundle_update'    => $tool_only,
        'storage'             => $tool_only,
        'push'                => $tool_only,
        'clean_up'            => array('kind' => 'asks', 'action' => 'clean_up', 'role' => 2, 'tool' => ''),
    );

    // A finding's actions are a manager's and above. Quarantine only for a
    // file that looks planted; a server settings file is ignored, never
    // moved; the public System Info page is turned off.
    $security = array();
    $kinds = array_merge(
        array_keys(pg_security_file_kinds()),
        array_keys(pg_security_content_kinds()),
        pg_security_accounts_kinds()
    );

    foreach ($kinds as $kind) {
        if (pg_security_quarantinable($kind)) {
            $action = 'quarantine';
        } elseif (pg_security_switchable($kind)) {
            $action = 'turn_off';
        } else {
            $action = 'ignore';
        }

        $security[$kind] = array('kind' => 'asks', 'action' => $action, 'role' => 2, 'tool' => '');
    }

    return array('check' => $check, 'tool' => $tool, 'security' => $security);
}

/**
 * The Site Settings row that settles a check whose own address is empty:
 * a setting, not the server, so its line opens the row in the dialog.
 *
 * @return array check key => settings address
 */
function pg_maintenance_scan_setting_rows()
{
    return array(
        'Password Hint'            => 'settings_security.php#pgset-session',
        'Strong Password'          => 'settings_security.php#pgset-session',
        'CAPTCHA Protection'       => 'settings_security.php#pgset-captcha',
        'Web Application Firewall' => 'settings_firewall.php#pgset-waf',
        'Unknown Bot Filtering'    => 'settings_firewall.php#pgset-bots',
        'IndexNow'                 => 'settings_seo.php#pgset-seo',
    );
}

/**
 * The sentence of what a ticked fix does, in the person's words.
 *
 * @param string $action
 * @return string '' for no fix
 */
function pg_maintenance_scan_fix_sentence($action)
{
    switch ((string) $action) {
        case 'server_config_repair':
            return lang('If ticked the missing rules are written again; a copy of the file is kept.');
        case 'write_permissions_repair':
            return lang('If ticked the folders and files the web server cannot write to are made writable again.');
        case 'ca_bundle_update':
            return lang('If ticked the current root certificate list is downloaded and replaces the old one.');
        case 'database_deep_check':
            return lang('If ticked the tables found broken are checked again and repaired.');
        case 'clean_up':
            return lang('If ticked the files of earlier versions are deleted; this cannot be undone.');
        case 'visitor_cleanup':
            return lang('If ticked the records older than the kept period are removed; this cannot be undone.');
        case 'quarantine':
            return lang('If ticked it is moved to quarantine; Restore puts it back.');
        case 'turn_off':
            return lang('If ticked the setting is turned off.');
        case 'ignore':
            return lang('If ticked it is ignored with your note.');
    }

    return '';
}

/**
 * Who may run a fix, for a person below that role.
 *
 * @param int $role
 * @return string
 */
function pg_maintenance_scan_who_can($role)
{
    return ((int) $role === 0) ? lang('An administrator can fix this.') : lang('A manager can fix this.');
}

/**
 * One problem line.
 *
 * @param string $source   check, tool or security
 * @param string $key      check key, tool key or finding kind
 * @param string $place    a file, a setting or '' (part of the id)
 * @param string $severity critical, high, medium or warning
 * @param string $title    what is wrong, translated
 * @param array  $entry    the fix-map entry
 * @param array  $extra    detail, note, found_at, where, count, items, finding,
 *                         rows (the list under the line: label, when)
 * @return array
 */
function pg_maintenance_scan_line($source, $key, $place, $severity, $title, array $entry, array $extra = array())
{
    $kind = in_array($entry['kind'], array('safe', 'asks'), true) ? $entry['kind'] : 'none';
    $action = ($kind === 'none') ? '' : (string) $entry['action'];

    return array(
        'id'       => $source . ':' . $key . (((string) $place !== '') ? ':' . $place : ''),
        'source'   => $source,
        'key'      => (string) $key,
        'severity' => in_array($severity, pg_maintenance_scan_severities(), true) ? $severity : 'warning',
        'title'    => (string) $title,
        'place'    => (string) $place,
        'detail'   => isset($extra['detail']) ? (string) $extra['detail'] : '',
        'note'     => isset($extra['note']) ? (string) $extra['note'] : '',
        'found_at' => isset($extra['found_at']) ? (int) $extra['found_at'] : 0,
        'fix'      => array(
            'kind'     => $kind,
            'action'   => $action,
            'sentence' => pg_maintenance_scan_fix_sentence($action),
            'role'     => (int) $entry['role'],
        ),
        'where'    => ($kind === 'none') && isset($extra['where']) ? $extra['where'] : array('text' => '', 'href' => ''),
        'count'    => isset($extra['count']) ? (int) $extra['count'] : 1,
        'items'    => isset($extra['items']) ? $extra['items'] : array(),
        'finding'  => isset($extra['finding']) ? (int) $extra['finding'] : 0,
        'rows'     => isset($extra['rows']) ? pg_maintenance_scan_rows((array) $extra['rows']) : array(),
    );
}

/**
 * A check's detail rows as the list under its line: label and when only,
 * strings, at most PG_MAINTENANCE_SCAN_ROWS, so the state row stays small.
 *
 * @param array $detail rows of a check (label, state, when) or label/value
 * @return array[] label, when
 */
function pg_maintenance_scan_rows(array $detail)
{
    $rows = array();

    foreach ($detail as $row) {
        if (!is_array($row) || !isset($row['label']) || !is_scalar($row['label'])) {
            continue;
        }

        $when = isset($row['when']) ? $row['when'] : (isset($row['value']) ? $row['value'] : '');
        $rows[] = array('label' => (string) $row['label'], 'when' => is_scalar($when) ? (string) $when : '');

        if (count($rows) >= PG_MAINTENANCE_SCAN_ROWS) {
            break;
        }
    }

    return $rows;
}

/**
 * The checks that found something wrong: fail or warn, never a healthy or
 * a not-applicable one. Kept small enough for the state row.
 *
 * @param array $checks get_system_status_checks()['checks']
 * @return array[] key, state, title, message, value, href, job, icon, color,
 *                 detail (pg_maintenance_scan_rows())
 */
function pg_maintenance_scan_from_checks(array $checks)
{
    $wrong = array();

    foreach ($checks as $check) {
        $state = isset($check['state']) ? (string) $check['state'] : '';

        if (!is_array($check) || !in_array($state, array('fail', 'warn'), true) || !isset($check['key'])) {
            continue;
        }

        $wrong[] = array(
            'key'     => (string) $check['key'],
            'state'   => $state,
            'title'   => isset($check['title']) ? (string) $check['title'] : (string) $check['key'],
            'message' => isset($check['message']) ? (string) $check['message'] : '',
            'value'   => isset($check['value']) ? (string) $check['value'] : '',
            'href'    => isset($check['href']) ? (string) $check['href'] : '',
            'job'     => !empty($check['job']),
            'icon'    => isset($check['icon']) ? (string) $check['icon'] : '',
            'color'   => isset($check['color']) ? (string) $check['color'] : '',
            'detail'  => (isset($check['detail']) && is_array($check['detail'])) ? pg_maintenance_scan_rows($check['detail']) : array(),
        );
    }

    return $wrong;
}

/**
 * Which tools are offered: key => true when the tool list carries its
 * button. Read from the list built for an administrator, so that the role
 * is decided by the fix map, not here.
 *
 * @param array[] $lines pg_maintenance_tools_list($facts, 0)
 * @return array<string, bool>
 */
function pg_maintenance_scan_from_tools(array $lines)
{
    $offered = array();

    foreach ($lines as $line) {
        if (is_array($line) && isset($line['key'])) {
            $offered[(string) $line['key']] = isset($line['action']) && is_array($line['action']);
        }
    }

    return $offered;
}

/**
 * The retired release places Clean Up would delete, as found on the disk.
 * Anything in data/temp is left out: its files are always there and are
 * never a problem. So is a PHP error_log: the server writes it beside the
 * script again at its next warning, so it is a log, not a retired file
 * (Clean Up still deletes it with the rest of its list).
 *
 * @param string[] $present places of pg_clean_up_file_list() that exist
 * @return string[]
 */
function pg_maintenance_scan_clean_up_items(array $present)
{
    $items = array();

    foreach ($present as $place) {
        $place = ltrim(str_replace('\\', '/', (string) $place), '/');

        if (($place === '') || ($place === 'data/temp') || (strpos($place, 'data/temp/') === 0) || (basename($place) === 'error_log')) {
            continue;
        }

        $items[] = $place;
    }

    return $items;
}

/**
 * The open findings: quarantined, ignored and gone ones are not problems,
 * nor is a finding of an info kind (pg_security_info_kinds()).
 *
 * @param array $rows pg_security_section_rows()
 * @return array
 */
function pg_maintenance_scan_from_findings(array $rows)
{
    $open = array();

    foreach ($rows as $row) {
        if (is_array($row) && isset($row['state'], $row['kind']) && ((int) $row['state'] === PG_SECURITY_STATE_OPEN)
            && pg_security_kind_is_problem($row['kind'])) {
            $open[] = $row;
        }
    }

    return $open;
}

/**
 * A finding's severity as a line's.
 *
 * @param mixed $severity
 * @return string
 */
function pg_maintenance_scan_finding_severity($severity)
{
    switch ((int) $severity) {
        case PG_SECURITY_SEVERITY_CRITICAL:
            return 'critical';
        case PG_SECURITY_SEVERITY_HIGH:
            return 'high';
        case PG_SECURITY_SEVERITY_MEDIUM:
            return 'medium';
    }

    return 'warning';
}

/**
 * The lines in their order: worst first, then oldest, then by id.
 *
 * @param array[] $lines
 * @return array[]
 */
function pg_maintenance_scan_sort(array $lines)
{
    $rank = array_flip(pg_maintenance_scan_severities());

    usort($lines, function ($a, $b) use ($rank) {
        return array($rank[$a['severity']], (int) $a['found_at'], $a['id'])
            <=> array($rank[$b['severity']], (int) $b['found_at'], $b['id']);
    });

    return $lines;
}

/**
 * Join what the run read into problem lines, for no one person: the role
 * is applied by pg_maintenance_scan_for_role().
 *
 * @param array[]  $checks   pg_maintenance_scan_from_checks()
 * @param array    $offered  pg_maintenance_scan_from_tools()
 * @param string[] $clean_up pg_maintenance_scan_clean_up_items()
 * @param array    $findings pg_maintenance_scan_from_findings()
 * @param array    $found_at id => the first scan that saw it
 * @param int      $now
 * @return array[]
 */
function pg_maintenance_scan_merge(array $checks, array $offered, array $clean_up, array $findings, array $found_at, $now)
{
    $map = pg_maintenance_scan_fix_map();
    $lines = array();
    $none = array('kind' => 'none', 'action' => '', 'role' => 0, 'tool' => '');

    foreach ($checks as $check) {
        $entry = isset($map['check'][$check['key']]) ? $map['check'][$check['key']] : $none;

        // The tool's fix only while the tool list offers it: a rules file it
        // cannot read or nothing left to write leaves the check without one.
        if (($entry['tool'] !== '') && empty($offered[$entry['tool']])) {
            $entry = $none;
        }

        $rows = isset($check['detail']) ? (array) $check['detail'] : array();

        // The visitor records the cleanup would remove: their count is the
        // list under the line.
        if (($entry['action'] === 'visitor_cleanup') && isset($offered['visitor_cleanup']) && is_array($offered['visitor_cleanup'])) {
            $rows = array(array(
                'label' => lang(array('string' => 'Records older than {var:1} days', 'vars' => array((int) $offered['visitor_cleanup']['days']))),
                'when'  => pg_format_number((int) $offered['visitor_cleanup']['rows'], 0),
            ));
        }

        $id = 'check:' . $check['key'];
        $settings = pg_maintenance_scan_setting_rows();
        $href = (($check['href'] === '') && isset($settings[$check['key']])) ? $settings[$check['key']] : $check['href'];
        $lines[] = pg_maintenance_scan_line('check', $check['key'], '', ($check['state'] === 'fail') ? 'high' : 'warning', $check['title'], $entry, array(
            'detail'   => $check['message'],
            'note'     => $check['value'],
            'found_at' => isset($found_at[$id]) ? (int) $found_at[$id] : (int) $now,
            'where'    => array(
                'text' => preg_match('~(?:^|/)settings_[a-z_]+\.php~', $href) ? lang('Not fixed with one click: open the setting to decide it.')
                    : (($href !== '') ? lang('Not fixed with one click: open its screen to settle it.') : lang('Not fixed with one click: it is settled on the server.')),
                'href' => $href,
            ),
            'rows'     => $rows,
        ));
    }

    if ($clean_up) {
        $lines[] = pg_maintenance_scan_line('tool', 'clean_up', '', 'warning', lang(array('string' => 'Clean Up: {var:1} retired items', 'vars' => array(count($clean_up)))), $map['tool']['clean_up'], array(
            'found_at' => isset($found_at['tool:clean_up']) ? (int) $found_at['tool:clean_up'] : (int) $now,
            'count'    => count($clean_up),
            'items'    => array_values($clean_up),
        ));
    }

    $by_kind = array();

    foreach ($findings as $row) {
        $by_kind[(string) $row['kind']][] = $row;
    }

    foreach ($by_kind as $kind => $rows) {
        $entry = isset($map['security'][$kind]) ? $map['security'][$kind] : array('kind' => 'asks', 'action' => 'ignore', 'role' => 2, 'tool' => '');

        if (count($rows) > PG_MAINTENANCE_SCAN_GROUP_OVER) {
            $severity = 0;
            $first = 0;
            $items = array();

            foreach ($rows as $row) {
                $severity = max($severity, (int) $row['severity']);
                $first = ($first === 0) ? (int) $row['first_seen'] : min($first, (int) $row['first_seen']);
                $items[] = array('finding' => (int) $row['id'], 'place' => (string) $row['place']);
            }

            $text = pg_security_rule_text($kind, $rows[0]['detail']);
            $lines[] = pg_maintenance_scan_line('security', $kind, '', pg_maintenance_scan_finding_severity($severity), lang(array('string' => '{var:1} findings: {var:2}', 'vars' => array(count($rows), $text['reason']))), $entry, array(
                'detail'   => $text['advice'],
                'found_at' => $first,
                'count'    => count($rows),
                'items'    => $items,
            ));
            continue;
        }

        foreach ($rows as $row) {
            $text = pg_security_rule_text($kind, $row['detail']);
            $lines[] = pg_maintenance_scan_line('security', $kind, (string) $row['place'], pg_maintenance_scan_finding_severity($row['severity']), $text['reason'], $entry, array(
                'detail'   => $text['advice'],
                'found_at' => (int) $row['first_seen'],
                'finding'  => (int) $row['id'],
            ));
        }
    }

    return pg_maintenance_scan_sort($lines);
}

/**
 * The lines as one person sees them: a fix above the person's role becomes
 * kind none, with who can in where.
 *
 * @param array[] $lines
 * @param int     $role 0 administrator ... 3 basic user
 * @return array[]
 */
function pg_maintenance_scan_for_role(array $lines, $role)
{
    foreach ($lines as $index => $line) {
        if (($line['fix']['kind'] !== 'none') && ((int) $role > (int) $line['fix']['role'])) {
            $lines[$index]['fix']['kind'] = 'none';
            $lines[$index]['fix']['action'] = '';
            $lines[$index]['fix']['sentence'] = '';
            $lines[$index]['where'] = array('text' => pg_maintenance_scan_who_can($line['fix']['role']), 'href' => '');
        }
    }

    return $lines;
}

/**
 * The counts of a scan: lines after the merge, lines by severity, checks
 * read and checks clean.
 *
 * @param array[] $lines
 * @param int     $checks_read
 * @param int     $checks_wrong
 * @return array
 */
function pg_maintenance_scan_counts(array $lines, $checks_read, $checks_wrong)
{
    $counts = array('lines' => count($lines));

    foreach (pg_maintenance_scan_severities() as $severity) {
        $counts[$severity] = 0;
    }

    foreach ($lines as $line) {
        $counts[$line['severity']]++;
    }

    $counts['checks'] = max(0, (int) $checks_read);
    $counts['clean'] = max(0, (int) $checks_read - (int) $checks_wrong);

    return $counts;
}

/**
 * When each line was last seen: now for the lines of this scan, the time
 * before for one not seen again, dropped once it is older than
 * PG_MAINTENANCE_SCAN_REMEMBER. Pure.
 *
 * @param array[] $lines
 * @param array   $seen id => time, from the run before
 * @param int     $now
 * @return array id => time
 */
function pg_maintenance_scan_last_seen(array $lines, array $seen, $now)
{
    $kept = array();

    foreach ($seen as $id => $time) {
        if ((int) $now - (int) $time <= PG_MAINTENANCE_SCAN_REMEMBER) {
            $kept[(string) $id] = (int) $time;
        }
    }

    foreach ($lines as $line) {
        $kept[$line['id']] = (int) $now;
    }

    return $kept;
}

/**
 * The first sighting of each line: kept from the run before, now for a new
 * one. A line not seen by this scan keeps its first sighting while it is in
 * the last-seen map (pg_maintenance_scan_last_seen()), so it comes back
 * with its old found_at; once dropped there, it is forgotten here. Pure.
 *
 * @param array[] $lines
 * @param array   $before id => time
 * @param int     $now
 * @param array   $seen   pg_maintenance_scan_last_seen() of this run
 * @return array id => time
 */
function pg_maintenance_scan_found_at(array $lines, array $before, $now, array $seen = array())
{
    $found = array();

    foreach ($before as $id => $time) {
        if (isset($seen[$id])) {
            $found[(string) $id] = (int) $time;
        }
    }

    foreach ($lines as $line) {
        $found[$line['id']] = isset($before[$line['id']]) ? (int) $before[$line['id']] : (int) $now;
    }

    return $found;
}

/**
 * A fresh state, or the stored one with its defaults filled in.
 *
 * @param mixed $stored decoded JSON of the config_text row
 * @return array schedule, started, phase, finished, counts, lines, found_at,
 *               seen, work, told
 */
function pg_maintenance_scan_state($stored)
{
    $state = array(
        'schedule' => 'daily',
        'started'  => 0,
        'phase'    => '',
        'finished' => 0,
        'counts'   => pg_maintenance_scan_counts(array(), 0, 0),
        'lines'    => array(),
        'found_at' => array(),
        // id => when the scan last saw the line (pg_maintenance_scan_last_seen()).
        'seen'     => array(),
        // What a run cut short carries to its next call.
        'work'     => array(),
        // Lines first seen up to this time were told by the scheduled
        // run's alert or seen by a person (pg_maintenance_scan_told_after()).
        'told'     => 0,
    );

    if (!is_array($stored)) {
        return $state;
    }

    if (isset($stored['schedule'])) {
        $state['schedule'] = pg_maintenance_scan_schedule_value($stored['schedule']);
    }

    foreach (array('started', 'finished', 'told') as $key) {
        if (isset($stored[$key])) {
            $state[$key] = max(0, (int) $stored[$key]);
        }
    }

    // A row written before the schedule came: the run before counts as told.
    if (!isset($stored['told'])) {
        $state['told'] = $state['finished'];
    }

    if (isset($stored['phase']) && in_array($stored['phase'], pg_maintenance_scan_phases(), true)) {
        $state['phase'] = $stored['phase'];
    }

    foreach (array('counts', 'lines', 'found_at', 'seen', 'work') as $key) {
        if (isset($stored[$key]) && is_array($stored[$key])) {
            $state[$key] = ($key === 'counts') ? array_merge($state['counts'], $stored['counts']) : $stored[$key];
        }
    }

    // A row written before the last-seen map: its lines were seen by the run
    // before.
    if (!isset($stored['seen'])) {
        foreach ($state['found_at'] as $id => $time) {
            $state['seen'][(string) $id] = $state['finished'];
        }
    }

    return $state;
}

/**
 * The state a call starts from: a run cut short goes on at its phase, an
 * idle one starts at the checks.
 *
 * @param array $state pg_maintenance_scan_state()
 * @param int   $now
 * @return array
 */
function pg_maintenance_scan_begin(array $state, $now)
{
    if (((int) $state['started'] === 0) || !in_array($state['phase'], array('checks', 'tools', 'security', 'done'), true)) {
        $state['started'] = (int) $now;
        $state['phase'] = 'checks';
        $state['work'] = array();
    }

    return $state;
}

/**
 * The schedule choices, in the order the Schedule row offers them.
 *
 * @return string[]
 */
function pg_maintenance_scan_schedules()
{
    return array('daily', 'weekly', 'monthly', 'manual');
}

/**
 * A stored or posted schedule; anything unknown is daily, the choice a
 * site that updates keeps.
 *
 * @param mixed $value
 * @return string
 */
function pg_maintenance_scan_schedule_value($value)
{
    return (is_string($value) && in_array($value, pg_maintenance_scan_schedules(), true)) ? $value : 'daily';
}

/**
 * When the next scheduled run is due: a day, seven days or a calendar month
 * after the last finished run, in the site's time zone. A month that has no
 * such day takes its last day (January 31 to February 28). Pure.
 *
 * @param string $schedule pg_maintenance_scan_schedules()
 * @param int    $finished the last finished run, 0 for never
 * @return int|null 0 when due at once, null for never (by hand only)
 */
function pg_maintenance_scan_next_due($schedule, $finished)
{
    if ($schedule === 'manual') {
        return null;
    }

    $finished = (int) $finished;

    if ($finished <= 0) {
        return 0;
    }

    if ($schedule === 'weekly') {
        return strtotime('+7 days', $finished);
    }

    if ($schedule === 'monthly') {
        $year = (int) date('Y', $finished);
        $month = (int) date('n', $finished) + 1;
        $last = (int) date('t', mktime(0, 0, 0, $month, 1, $year));

        return mktime((int) date('G', $finished), (int) date('i', $finished), (int) date('s', $finished), $month, min((int) date('j', $finished), $last), $year);
    }

    return strtotime('+1 day', $finished);
}

// A scheduled run starts this much before its time, so the general job's
// tick and the run's own length do not push each day's scan later.
define('PG_MAINTENANCE_SCAN_DUE_EARLY', 1800);

/**
 * Whether the scheduled job runs the scan now: a run cut short goes on, a
 * finished one waits for its schedule; by hand only, the job never runs it.
 * Pure.
 *
 * @param array $state pg_maintenance_scan_state()
 * @param int   $now
 * @return bool
 */
function pg_maintenance_scan_due(array $state, $now)
{
    if ($state['schedule'] === 'manual') {
        return false;
    }

    if (((int) $state['started'] > 0) && ($state['phase'] !== '')) {
        return true;
    }

    $next = pg_maintenance_scan_next_due($state['schedule'], $state['finished']);

    return ($next !== null) && ((int) $now >= $next - PG_MAINTENANCE_SCAN_DUE_EARLY);
}

/**
 * The lines the maintenance_scan alert never tells, by id. Software Update
 * comes and goes at every release, Operations Alerts is only the record of
 * alerts already sent, and the rest are facts with an operations alert of
 * their own (backup_stale, cron_stalled, storage_unreachable, integrity,
 * cert_expiring, webhook_failing) or a bell line (Automatic E-mails, Card
 * Data). They stay on the list and in its counts. Pure.
 *
 * @return string[]
 */
function pg_maintenance_scan_untold_ids()
{
    return array(
        'check:Software Update',
        'check:Operations Alerts',
        'check:Last Backup',
        'check:Scheduled Tasks',
        'check:Object Storage',
        'check:Directory File Integrity',
        'check:SSL Status',
        'check:Webhooks',
        'check:Automatic E-mails',
        'check:Card Data',
    );
}

/**
 * The lines a scheduled run tells: those first seen after the last time the
 * lines were told or looked at. A high or critical finding is left to the
 * security_finding alert, which tells each one once by its own told set
 * (pg_ops_alerts_check_security()), so the same finding never reaches the
 * operator twice; the lines of pg_maintenance_scan_untold_ids() are never
 * told here. Pure.
 *
 * @param array[] $lines all lines of the run
 * @param int     $told  the state's told time
 * @return array[]
 */
function pg_maintenance_scan_new_lines(array $lines, $told)
{
    $new = array();
    $untold = pg_maintenance_scan_untold_ids();

    foreach ($lines as $line) {
        if (in_array($line['id'], $untold, true)) {
            continue;
        }

        if (($line['source'] === 'security') && in_array($line['severity'], array('critical', 'high'), true)) {
            continue;
        }

        if ((int) $line['found_at'] > (int) $told) {
            $new[] = $line;
        }
    }

    return $new;
}

/**
 * The operations alert's text: the new lines (the one by its title), then
 * every open line by severity, and where to look. '' with nothing new.
 *
 * @param array[] $new    pg_maintenance_scan_new_lines()
 * @param array   $counts pg_maintenance_scan_counts() of the whole run
 * @return string
 */
function pg_maintenance_scan_alert_text(array $new, array $counts)
{
    if (!$new) {
        return '';
    }

    $words = array(
        'critical' => lang('critical'),
        'high'     => lang('high'),
        'medium'   => lang('medium'),
        'warning'  => lang('warning'),
    );
    $parts = array();

    foreach ($words as $severity => $word) {
        if (!empty($counts[$severity])) {
            $parts[] = (int) $counts[$severity] . ' ' . $word;
        }
    }

    $head = (count($new) === 1)
        ? lang(array('string' => 'The maintenance scan found a new problem: {var:1}.', 'vars' => $new[0]['title']))
        : lang(array('string' => 'The maintenance scan found {var:1} new problems.', 'vars' => count($new)));

    return $head . ' ' . lang(array('string' => 'Open now: {var:1} ({var:2}).', 'vars' => array((int) $counts['lines'], implode(', ', $parts))))
        . ' ' . lang('Review them under Site Settings > Maintenance scan.');
}

/**
 * The told time after a finished run. A run by hand: the person saw the
 * list. A scheduled run with nothing new, or whose alert was sent: told.
 * A scheduled run whose alert was not sent (the once-a-day rule, development
 * mode, alerts off) keeps the time, so its lines are told by a later run.
 * Pure.
 *
 * @param int  $told      the state's told time
 * @param int  $finished  this run's end
 * @param bool $scheduled run by the scheduled job
 * @param int  $new       count of pg_maintenance_scan_new_lines()
 * @param bool $sent      the alert went out
 * @return int
 */
function pg_maintenance_scan_told_after($told, $finished, $scheduled, $new, $sent)
{
    if (!$scheduled || ((int) $new === 0) || $sent) {
        return (int) $finished;
    }

    return (int) $told;
}

// ── Disk and database ──

/**
 * Whether something runs the scan's job, so a chosen schedule is kept. A job
 * switched off that ran a moment ago counts as run (pg_cron_job_standing()).
 *
 * @param array $standing pg_cron_job_standing_now('maintenance_scan_job')
 * @return bool
 */
function pg_maintenance_scan_kept_by(array $standing)
{
    return ($standing['state'] === 'ok') || ($standing['state'] === 'aside');
}

/**
 * The stored state.
 *
 * @return array
 */
function pg_maintenance_scan_stored_state()
{
    return pg_maintenance_scan_state(json_decode(pg_config_text(PG_MAINTENANCE_SCAN_STATE), true));
}

/**
 * The retired release places that are on the disk now.
 *
 * @return string[]
 */
function pg_maintenance_scan_clean_up_present()
{
    $present = array();
    $root = rtrim(PG_FUNCTIONS_DIR, '/\\') . '/';

    foreach (pg_clean_up_file_list() as $place) {
        if (file_exists($root . $place)) {
            $present[] = $place;
        }
    }

    return pg_maintenance_scan_clean_up_items($present);
}

/**
 * The lines one person sees now: the last run's lines and the open
 * findings read live, with their counts.
 *
 * @param int        $role
 * @param array|null $state the state a run just wrote (pg_config_text()
 *                          keeps what this request read first); null for
 *                          the stored one
 * @return array lines, counts, state
 */
function pg_maintenance_scan_list($role, $state = null)
{
    $state = is_array($state) ? pg_maintenance_scan_state($state) : pg_maintenance_scan_stored_state();
    $lines = array();

    foreach ($state['lines'] as $line) {
        if (is_array($line) && isset($line['source']) && ($line['source'] !== 'security')) {
            $lines[] = $line;
        }
    }

    $findings = function_exists('pg_security_section_rows') ? pg_maintenance_scan_from_findings(pg_security_section_rows()) : array();
    $lines = pg_maintenance_scan_sort(array_merge($lines, pg_maintenance_scan_merge(array(), array(), array(), $findings, array(), time())));
    $counts = pg_maintenance_scan_counts($lines, $state['counts']['checks'], $state['counts']['checks'] - $state['counts']['clean']);

    return array('lines' => pg_maintenance_scan_for_role($lines, $role), 'counts' => $counts, 'state' => $state);
}

/**
 * The visitor records a cleanup would remove now: the kept period and the
 * records older than it, or false with no period or nothing older (the
 * line then names Database Engine).
 *
 * @return array|false days, rows
 */
function pg_maintenance_scan_visitor_trim()
{
    if (!function_exists('pg_visitor_cleanup_preview')) {
        return false;
    }

    $preview = pg_visitor_cleanup_preview();

    if (!is_array($preview) || ((int) $preview['days'] <= 0) || ((int) $preview['rows'] <= 0)) {
        return false;
    }

    return array('days' => (int) $preview['days'], 'rows' => (int) $preview['rows']);
}

/**
 * Tell a finished scheduled run's new lines by the operations alert
 * maintenance_scan, and say up to when the lines count as told. Silenced in
 * development mode, as the security alerts are; with alerts off
 * pg_ops_alert() sends nothing. The once-a-day rule is pg_ops_alert()'s.
 *
 * @param array[] $lines     every line of the run, findings included
 * @param array   $state     the run's state, counts already written
 * @param int     $now       the run's end
 * @param bool    $scheduled
 * @return int the told time to store
 */
function pg_maintenance_scan_report(array $lines, array $state, $now, $scheduled)
{
    $new = $scheduled ? pg_maintenance_scan_new_lines($lines, $state['told']) : array();
    $sent = false;

    if ($new && function_exists('pg_ops_alert')
        && !pg_ops_alert_silenced('maintenance_scan', function_exists('pg_development_mode') && pg_development_mode())
    ) {
        $alert = pg_ops_alert('maintenance_scan', pg_maintenance_scan_alert_text($new, $state['counts']));
        $sent = !empty($alert['sent']);
    }

    return pg_maintenance_scan_told_after($state['told'], $now, $scheduled, count($new), $sent);
}

/**
 * Work on one scan for at most $budget seconds, from where the last call
 * stopped: the checks, the tools, the Security Scan, then the lines. One
 * call at a time: a second one answers busy at once. It calls no fix.
 *
 * A scheduled run that ends with lines first seen since the last told time
 * sends the operations alert maintenance_scan
 * (pg_maintenance_scan_report()); a run by hand never does, as the person is
 * looking at the list. Either way the run ends the same: nothing is fixed.
 *
 * @param int  $budget    seconds
 * @param bool $scheduled run by the scheduled job
 * @return array done (bool), busy (bool), state
 */
function pg_maintenance_scan_run($budget, $scheduled = false)
{
    $result = array('done' => false, 'busy' => false, 'state' => pg_maintenance_scan_state(null));

    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_maintenance_scan_', MD5(DATABASE())), 0)") !== 1) {
        $result['busy'] = true;
        $result['state'] = pg_maintenance_scan_stored_state();

        return $result;
    }

    $state = pg_maintenance_scan_stored_state();
    $now = time();
    $deadline = microtime(true) + max(1, (int) $budget);

    $state = pg_maintenance_scan_begin($state, $now);

    // The checks run as one piece: the cached result is dropped first, so
    // the scan reads the site as it is now.
    if ($state['phase'] === 'checks') {
        pg_system_status_forget();
        $status = get_system_status_checks();
        $all = (isset($status['checks']) && is_array($status['checks'])) ? $status['checks'] : array();

        $state['work'] = array(
            'checks'      => pg_maintenance_scan_from_checks($all),
            'checks_read' => count($all),
        );
        $state['phase'] = 'tools';
    }

    // The tools are read from the same checks, so a check and its fix come
    // from one scan result (pg_server_config_scan() is memoized a request).
    if (($state['phase'] === 'tools') && (microtime(true) < $deadline)) {
        $checks = isset($state['work']['checks']) ? (array) $state['work']['checks'] : array();
        $tool_checks = array();

        foreach ($checks as $check) {
            $tool_checks[] = $check + array('detail' => array());
        }

        $facts = pg_maintenance_tools_facts(array('checks' => $tool_checks, 'storage' => array()));
        $state['work']['offered'] = pg_maintenance_scan_from_tools(pg_maintenance_tools_list($facts, 0));
        $state['work']['offered']['visitor_cleanup'] = in_array('Visitor Records', array_column($checks, 'key'), true) ? pg_maintenance_scan_visitor_trim() : false;
        $state['work']['clean_up'] = pg_maintenance_scan_clean_up_present();
        $state['phase'] = 'security';
    }

    if (($state['phase'] === 'security') && (microtime(true) < $deadline)) {
        $security = function_exists('pg_security_scan_run')
            ? pg_security_scan_run(max(1, (int) ceil($deadline - microtime(true))))
            : array('done' => true, 'busy' => false);

        if (!empty($security['done'])) {
            $state['phase'] = 'done';
        }
    }

    if ($state['phase'] === 'done') {
        $work = $state['work'];
        $checks = isset($work['checks']) ? (array) $work['checks'] : array();
        $findings = function_exists('pg_security_section_rows') ? pg_maintenance_scan_from_findings(pg_security_section_rows()) : array();
        $lines = pg_maintenance_scan_merge(
            $checks,
            isset($work['offered']) ? (array) $work['offered'] : array(),
            isset($work['clean_up']) ? (array) $work['clean_up'] : array(),
            $findings,
            $state['found_at'],
            $now
        );
        $kept = array();

        foreach ($lines as $line) {
            if ($line['source'] !== 'security') {
                $kept[] = $line;
            }
        }

        $state['counts'] = pg_maintenance_scan_counts($lines, isset($work['checks_read']) ? (int) $work['checks_read'] : 0, count($checks));
        $state['lines'] = $kept;
        $state['seen'] = pg_maintenance_scan_last_seen($kept, $state['seen'], $now);
        $state['found_at'] = pg_maintenance_scan_found_at($kept, $state['found_at'], $now, $state['seen']);
        $state['told'] = pg_maintenance_scan_report($lines, $state, $now, $scheduled);
        $state['finished'] = $now;
        $state['started'] = 0;
        $state['phase'] = '';
        $state['work'] = array();
        $result['done'] = true;
    }

    // The schedule is the dialog's to write: one saved while this call ran
    // is kept, not the copy read at its start.
    if (pg_schema_has('config_text')) {
        $fresh = json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_MAINTENANCE_SCAN_STATE) . "'"), true);
        $state['schedule'] = pg_maintenance_scan_schedule_value(is_array($fresh) && isset($fresh['schedule']) ? $fresh['schedule'] : $state['schedule']);
    }

    pg_config_text_save(PG_MAINTENANCE_SCAN_STATE, json_encode($state));
    db_value("SELECT RELEASE_LOCK(CONCAT('pg_maintenance_scan_', MD5(DATABASE())))");

    $result['state'] = $state;

    return $result;
}
