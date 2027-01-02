<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The maintenance tools as one list: the old dashboard's System Status widget
 * (includes/dashboard/widgets/widget_2.php) draws its "Maintenance and tools"
 * column from it, and Site Settings > Updates and maintenance draws its
 * "Tools" row from it, so a tool added here shows in both.
 *
 * pg_maintenance_tools_list() is pure but for lang(); it takes the facts
 * pg_maintenance_tools_facts() reads. Who may press a tool's button is
 * decided here, by the same role its endpoint asks for: the button is left
 * out for anyone else.
 *
 * The widget's buttons and result panels keep their ids (purge_cache,
 * database_deep_check_state, ...); the row's carry the prefix pgset_tool_,
 * because the Site Settings dialog opens over the old dashboard and the same
 * id twice on a page would bind the wrong control.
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
 * The facts the list is built from, read once.
 *
 * @param array|null $status get_system_status_checks(), when the caller has it
 * @return array checks, server_rules, ca_bundle, ca_bundle_date, storage,
 *               image_formats, software_dir, clean_up_href,
 *               signature_drawings (the site holds a form's signature drawing)
 */
function pg_maintenance_tools_facts($status = null)
{
    if (!is_array($status)) {
        $status = get_system_status_checks();
    }

    $checks = (isset($status['checks']) && is_array($status['checks'])) ? $status['checks'] : array();

    // The ten-minute status cache is deliberately not the source for the
    // rules file: the operator presses Fix and expects the next draw to
    // reflect it. pg_server_config_scan() memoizes per request.
    $scan = pg_server_config_scan();

    $ca_bundle = pg_ca_bundle_status();

    // The image derivatives say which formats they are made in: written by
    // this server and switched on in the settings.
    $image_formats = array();
    $image_format_names = array('webp' => 'WebP', 'avif' => 'AVIF');

    if (function_exists('pg_image_delivery_formats')) {
        foreach (pg_image_delivery_formats() as $image_format => $image_writes) {
            if ($image_writes && isset($image_format_names[$image_format])) {
                $image_formats[] = $image_format_names[$image_format];
            }
        }
    }

    // The table scan's CHECK TABLE holds every write to a MyISAM or Aria table
    // while it reads it, so its confirm says so where such a table exists.
    $myisam_tables = db_value(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
         AND UPPER(ENGINE) IN ('MYISAM', 'ARIA', 'MRG_MYISAM', 'ISAM')"
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/signature_leftovers.php');

    return array(
        'signature_drawings' => pg_signature_left_any(),
        'checks'         => $checks,
        'myisam_tables'  => (int) $myisam_tables,
        'server_rules'   => array(
            'todo'  => count($scan['missing']) + ($scan['stale_path'] ? 1 : 0),
            'valid' => (bool) $scan['valid'],
        ),
        'ca_bundle'      => $ca_bundle,
        'ca_bundle_date' => ($ca_bundle['stamp'] > 0) ? pg_ca_bundle_date($ca_bundle['stamp']) : '',
        'storage'        => (isset($status['storage']) && is_array($status['storage'])) ? $status['storage'] : array(),
        'image_formats'  => $image_formats,
        'software_dir'   => SOFTWARE_DIRECTORY,
        // The Tools row of the Maintenance scan, where Clean Up opens its
        // list in place; the old dashboard's widget links there.
        'clean_up_href'  => PATH . SOFTWARE_DIRECTORY . '/' . pg_settings_link('maintenance_scan', 'pgset-tools'),
    );
}

/**
 * An action that runs over Ajax (api.php) and answers under its line.
 *
 * @return array
 */
function pg_maintenance_tool_job($action, $icon, $label, $busy, $failed, $confirm = '', $title = '', $fix = false)
{
    return array(
        'kind'    => 'job',
        'action'  => $action,
        'icon'    => $icon,
        'label'   => $label,
        'busy'    => $busy,
        'failed'  => $failed,
        'confirm' => $confirm,
        'title'   => $title,
        'fix'     => $fix,
    );
}

/**
 * The Fix of the web server rules, for every place that offers it. Pure but
 * for lang().
 *
 * @return array pg_maintenance_tool_job()
 */
function pg_maintenance_tools_rules_job()
{
    return pg_maintenance_tool_job('server_config_repair', 'bi-wrench-adjustable', lang('Fix'), lang('Writing'), lang('The rules could not be written.'),
        lang('The missing rules will be added to the web server configuration file. A copy of the current file is kept first.'),
        lang('Adds the missing rules to the web server configuration file in the web root. Nothing already in the file is changed, and a copy is kept first.'), true);
}

/**
 * Whether the web server's file refuses an application that connects by
 * sign-in: it hides dot files and has no rule that lets /.well-known/
 * through. A file that is missing or cannot be read says nothing. Pure.
 *
 * @param array $scan pg_server_config_scan()
 * @return bool
 */
function pg_maintenance_tools_sign_in_refused($scan)
{
    return $scan['exists'] && $scan['readable'] && $scan['valid']
        && in_array('hidden', $scan['present'], true)
        && in_array('well-known', array_column($scan['missing'], 'key'), true);
}

/**
 * The notice on a screen that gives out the address for connecting by
 * sign-in, while pg_maintenance_tools_sign_in_refused(): what is wrong, and
 * the Fix for an administrator, whom alone the endpoint answers. Pure but for
 * lang().
 *
 * @param int    $role   0 administrator ... 3 basic user
 * @param string $prefix the start of the button's ids
 * @return string HTML
 */
function pg_maintenance_tools_sign_in_notice($role, $prefix)
{
    $text = lang('The web server refuses an application that connects by sign-in (403): a rule is missing from its configuration file.') . ' ';
    $fix = '';

    if ((int) $role === 0) {
        $text .= lang('Fix adds every missing rule to the file, not only this one.');
        $fix = implode('', pg_maintenance_tools_fixes(array(array('key' => 'Web Server Rules', 'tool' => true, 'action' => pg_maintenance_tools_rules_job())), $prefix));
    } else {
        $text .= lang('Only an administrator can add it: System Status on the dashboard, Web Server Rules, Fix.');
    }

    return '
            <div class="alert theme-warning d-flex gap-3 align-items-start mb-3 small">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div class="flex-grow-1 min-w-0">' . h($text) . $fix . '</div>
            </div>';
}

/**
 * The lines in the order they are drawn: a failing check first, then a
 * warning, then the tools, then what has nothing to report, last the storage
 * readings. Pure but for lang().
 *
 * Each line: key, tool (drawn in the Site Settings row too), rank, state
 * (ok, info, warn, fail), icon, color, name, note, hint, detail (a list of
 * rows: label and value, label/state/when of a check, or text alone),
 * action (null, a job of pg_maintenance_tool_job(), a link: kind link, href,
 * label; kind list, Clean Up's list opened in place, href its row for the
 * widget; or kind push for the browser's notification switch).
 *
 * A check's link is gated as its chip's is (pg_system_status_href_for()):
 * the checks are cached for every reader, so a screen that would refuse
 * this one is not offered.
 *
 * @param array     $facts     pg_maintenance_tools_facts()
 * @param int       $role      the user's role, 0 administrator ... 3 basic user
 * @param bool|null $hosted    pg_hosted(), read when null
 * @param bool      $mailboxes whether the user may open the Mailboxes card
 *                             (pg_system_status_mailboxes_open())
 * @return array[]
 */
function pg_maintenance_tools_list($facts, $role, $hosted = null, $mailboxes = true)
{
    $role = (int) $role;
    $hosted = ($hosted === null) ? pg_hosted() : (bool) $hosted;
    $lines = array();
    $ranks = array('fail' => 0, 'warn' => 1, 'ok' => 3, 'info' => 3);

    // ── The checks that are jobs ──
    foreach ((array) $facts['checks'] as $check) {
        if (empty($check['job'])) {
            continue;
        }

        $key = isset($check['key']) ? (string) $check['key'] : '';
        $state = isset($check['state']) ? (string) $check['state'] : 'info';
        $action = null;
        $tool = false;

        if ($key === 'Web Server Rules') {

            // Offered only while there is something to write, and only to an
            // administrator, as the endpoint: it writes the file that decides
            // what the whole site hands out.
            if (((int) $facts['server_rules']['todo'] > 0) && $facts['server_rules']['valid'] && ($role === 0)) {
                $action = pg_maintenance_tools_rules_job();
                $tool = true;
            }

        } elseif ($key === 'Write Permissions') {

            // Only while something refuses (red: folders, amber: files), and
            // only to an administrator: it changes who may write into the
            // software directory. Grey is a scan that ran out of time with
            // nothing refusing, so there is nothing to fix.
            if ((($state === 'fail') || ($state === 'warn')) && ($role === 0)) {
                $action = pg_maintenance_tool_job('write_permissions_repair', 'bi-wrench-adjustable', lang('Fix'), lang('Fixing'), lang('The permissions could not be changed.'),
                    lang('The folders and files the web server cannot write to will be set to 0777 / 0666. On a server shared with other accounts this lets them write there too; on a server that is yours alone it costs nothing.'),
                    lang('Sets every folder the web server cannot write into to 0777 and every such file to 0666, so that both the web server and your FTP or file manager user can replace them during an update. Entries that belong to another system user cannot be changed from here and are listed afterwards.'), true);
                $tool = true;
            }

        } elseif (pg_system_status_href_for(isset($check['href']) ? $check['href'] : '', $role, $hosted, $mailboxes) !== '') {

            // The verb belongs to the state: with nothing to do the line
            // still opens its screen, and the word for that is neutral.
            // A screen that would refuse this user (the Backup Manager below
            // the Designer, Software Update on a hosted site, Mailboxes
            // without the Workspace settings right) leaves the line to read.
            if (($state === 'ok') || ($state === 'info')) {
                $label = lang('View');
            } elseif ($key === 'Last Backup') {
                $label = lang('Backup');
            } elseif ($key === 'Software Update') {
                $label = lang('Update');
            } else {
                $label = lang('Go');
            }

            $action = array('kind' => 'link', 'href' => (string) $check['href'], 'label' => $label);
        }

        $lines[] = array(
            'key'    => $key,
            'tool'   => $tool,
            'rank'   => isset($ranks[$state]) ? $ranks[$state] : 3,
            'state'  => $state,
            'icon'   => $check['icon'],
            'color'  => $check['color'],
            'name'   => $check['title'],
            'note'   => $check['value'],
            'hint'   => $check['message'],
            'detail' => (isset($check['detail']) && is_array($check['detail']))
                ? array_map(function ($row) use ($role) {
                    return pg_system_status_detail_for($row, $role);
                }, $check['detail'])
                : array(),
            'action' => $action,
        );
    }

    // ── The tools ──
    //
    // No role gate past the manager's the caller stands behind: the table
    // scan and the cache purge answer a manager.
    $lines[] = array(
        'key'    => 'database_deep_check',
        'tool'   => true,
        'rank'   => 2,
        'state'  => 'info',
        'icon'   => 'bi-database-gear',
        'color'  => 'fg-primary',
        'name'   => lang('Database table scan'),
        'note'   => lang('All tables'),
        'hint'   => lang('A full scan of every table. This can take several minutes on a large database.'),
        'detail' => array(),
        'action' => pg_maintenance_tool_job('database_deep_check', 'bi-arrow-repeat', lang('Run'), lang('Running'), lang('The deep check could not be completed.'),
            (isset($facts['myisam_tables']) && ((int) $facts['myisam_tables'] > 0))
                ? lang('Every table is read in full; while a MyISAM or Aria table is read, writes to it wait, API calls among them.')
                : ''),
    );

    $lines[] = array(
        'key'    => 'purge_cache',
        'tool'   => true,
        'rank'   => 2,
        'state'  => 'info',
        'icon'   => 'bi-trash3',
        'color'  => 'fg-primary',
        'name'   => lang('Server caches'),
        'note'   => lang('OPcache and file caches'),
        'hint'   => lang('All server-side caches will be cleared.'),
        'detail' => array(),
        'action' => pg_maintenance_tool_job('purge_cache', 'bi-trash3', lang('Clear'), lang('Clearing'), lang('The cache could not be cleared.'), lang('All server-side caches will be cleared.')),
    );

    // The CA bundle: what is installed and whether outbound connections read
    // it; the update is an administrator's, as its endpoint.
    $ca = $facts['ca_bundle'];

    if (!$ca['exists']) {
        $ca_note = lang('Missing');
    } elseif ($ca['stamp'] > 0) {
        $ca_note = $facts['ca_bundle_date'];
    } else {
        $ca_note = lang('No header');
    }

    if ($ca['mode'] === 'this') {
        $ca_use = lang('CURL_CA_BUNDLE in data/config.php points at this file.');
    } elseif ($ca['mode'] === 'other') {
        $ca_use = lang(array(
            'string' => 'CURL_CA_BUNDLE in data/config.php points at another file ({var:1}); outbound connections do not read this one.',
            'vars'   => array($ca['configured']),
        ));
    } elseif ($ca['reason'] === 'no_store') {
        $ca_use = lang('In use: PHP has no certificate store of its own on this server.');
    } elseif ($ca['reason'] === 'probe') {
        $ca_use = lang('In use: the server\'s own certificate store failed the last probe.');
    } else {
        $ca_use = lang('Not in use: connections are verified against the server\'s own certificate store, which the CA store row of System Status probes.');
    }

    $lines[] = array(
        'key'    => 'ca_bundle_update',
        'tool'   => true,
        'rank'   => 2,
        'state'  => $ca['exists'] ? 'info' : 'warn',
        'icon'   => 'bi-shield-lock',
        'color'  => 'fg-primary',
        'name'   => lang('CA certificate bundle'),
        'note'   => $ca_note,
        'hint'   => lang('The Mozilla root certificate list in data/cacert.pem, which outbound connections are verified against when the server has no working certificate store of its own. Update downloads the current list and replaces the file.'),
        'detail' => array(
            array('label' => lang('File'), 'value' => $facts['software_dir'] . '/data/cacert.pem'),
            array('label' => lang('Mozilla data'), 'value' => ($ca['stamp'] > 0) ? $facts['ca_bundle_date'] : $ca_note),
            array('label' => lang('Root certificates'), 'value' => pg_format_number((int) $ca['count'], 0)),
            array('label' => lang('Source'), 'value' => ($ca['source'] !== '') ? $ca['source'] : lang('CA_BUNDLE_SOURCE_URL is not an https address')),
            array('text' => $ca_use),
            array('text' => lang('The payment library keeps its own copy of the bundle; that one is refreshed with software releases and is not touched here.')),
        ),
        'action' => ($role === 0) ? pg_maintenance_tool_job('ca_bundle_update', 'bi-arrow-repeat', lang('Update'), lang('Updating'), lang('The CA bundle could not be updated.'),
            lang(array(
                'string' => 'The current Mozilla root certificate list will be downloaded from {var:1} and will replace data/cacert.pem. A file that is older than the installed one, or that is not a complete bundle, is refused.',
                'vars'   => array(($ca['source'] !== '') ? $ca['source'] : 'CA_BUNDLE_SOURCE_URL'),
            ))) : null,
    );

    // Storage: readings, not checks. A null is "could not be read" and its
    // line is left out rather than printed as a confident zero.
    $storage = (array) $facts['storage'];
    $storage_labels = array(
        'database' => lang('Database'),
        'files'    => lang('Files'),
        'images'   => $facts['image_formats']
            ? lang(array('string' => 'Image derivatives ({var:1})', 'vars' => array(implode(', ', $facts['image_formats']))))
            : lang('Image derivatives'),
        'backups'  => lang('Backups'),
    );
    $storage_rows = array();

    foreach ($storage_labels as $storage_key => $storage_label) {
        if (isset($storage[$storage_key]) && ($storage[$storage_key] !== null)) {
            $storage_rows[] = array('label' => $storage_label, 'value' => convert_bytes_to_string((float) $storage[$storage_key], 1));
        }
    }

    if ($storage_rows) {
        $lines[] = array(
            'key'    => 'storage',
            'tool'   => true,
            'rank'   => 4,
            'state'  => 'info',
            'icon'   => 'bi-hdd-stack',
            'color'  => 'fg-primary',
            'name'   => lang('Storage'),
            'note'   => convert_bytes_to_string((float) (isset($storage['total']) ? $storage['total'] : 0), 1),
            'hint'   => lang('How much this installation is holding: the database, the file library, the image derivatives made from it and the backup folder.'),
            'detail' => $storage_rows,
            'action' => null,
        );
    }

    // Clean Up opens its list under its line (includes/fn/clean_up_tool.php) and
    // waits for a second press there; the list is read on the click. Its
    // actions answer a manager, so below that the line has no button.
    $lines[] = array(
        'key'    => 'clean_up',
        'tool'   => true,
        'rank'   => 2,
        'state'  => 'info',
        'icon'   => 'bi-eraser',
        'color'  => 'fg-primary',
        'name'   => lang('Clean Up'),
        'note'   => lang('Obsolete files'),
        'hint'   => lang('Tool to remove obsolete files and folders inside the software folder.'),
        'detail' => array(),
        'action' => ($role <= 2) ? array('kind' => 'list', 'href' => $facts['clean_up_href'], 'label' => lang('Show the list')) : null,
    );

    // The signature drawings no record points at (signature_leftovers.php),
    // opened as Clean Up's list is; only on a site that has drawings.
    if (!empty($facts['signature_drawings'])) {
        $lines[] = array(
            'key'    => 'signature_left',
            'tool'   => true,
            'rank'   => 2,
            'state'  => 'info',
            'icon'   => 'bi-pen',
            'color'  => 'fg-primary',
            'name'   => lang('Signature drawings'),
            'note'   => lang('Left behind'),
            'hint'   => lang('Finds the drawings of signatures whose submitted form was deleted, and moves them to the Recycle Bin.'),
            'detail' => array(),
            'action' => ($role <= 2) ? array('kind' => 'list', 'href' => $facts['clean_up_href'], 'label' => lang('Show the list'), 'list' => 'signature_left') : null,
        );
    }

    // Stable sort by rank: usort() is stable only from PHP 8.0, so the
    // original position is carried into the comparison.
    $order = array();

    foreach ($lines as $index => $line) {
        $order[] = array((int) $line['rank'], (int) $index);
    }

    usort($order, function ($a, $b) {
        if ($a[0] === $b[0]) {
            return ($a[1] < $b[1]) ? -1 : 1;
        }
        return ($a[0] < $b[0]) ? -1 : 1;
    });

    $sorted = array();

    foreach ($order as $entry) {
        $sorted[] = $lines[$entry[1]];
    }

    // Notifications on this device: the browser's answer, not the site's, so
    // it is last and filled in by the panel's script.
    $sorted[] = array(
        'key'    => 'push',
        'tool'   => true,
        'rank'   => 5,
        'state'  => 'info',
        'icon'   => 'bi-bell',
        'color'  => 'fg-primary',
        'name'   => lang('Notifications on this device'),
        'note'   => '',
        'hint'   => lang('Notifications reach this browser even while the panel is closed. Every device decides for itself.'),
        'detail' => array(),
        'action' => array('kind' => 'push', 'label' => lang('Turn on')),
    );

    return $sorted;
}

/**
 * The lines the Site Settings row draws: the tools, and a check only while
 * its way out is a tool this person may press. Pure.
 *
 * @param array[] $lines pg_maintenance_tools_list()
 * @return array[]
 */
function pg_maintenance_tools_row_lines($lines)
{
    $tools = array();

    foreach ((array) $lines as $line) {
        if (!empty($line['tool'])) {
            $tools[] = $line;
        }
    }

    return $tools;
}

/**
 * The Site Settings Tools row for one person: its body and its closed face.
 *
 * @param array|null $status get_system_status_checks(); read when null
 * @param int        $role   the user's role
 * @return array|null html, face (pg_maintenance_fold_tools()); null when the
 *                    person may see no line
 */
function pg_maintenance_tools_row_part($status, $role)
{
    $tools = pg_maintenance_tools_row_lines(pg_maintenance_tools_list(pg_maintenance_tools_facts($status), (int) $role));

    if (!$tools) {
        return null;
    }

    return array(
        'html' => pg_maintenance_tools_row_html($tools),
        'face' => pg_maintenance_fold_tools($tools),
    );
}

/**
 * The Tools row's body while its lines are on their way (the status checks
 * were not cached): one quiet line, replaced by the answer of api.php
 * maintenance_tools_row. Its words for a failed read ride along. Pure but
 * for lang().
 *
 * @return string HTML
 */
function pg_maintenance_tools_row_later_html()
{
    return '<p class="pg-text-2 mb-0" data-pg-tools-failed="' . h(lang('The tools could not be loaded.')) . '" data-pg-tools-retry="' . h(lang('Try again')) . '">' . h(lang('Loading…')) . '</p>';
}

/**
 * The Tools row's closed face while its lines are on their way. Pure but for
 * lang().
 *
 * @return array line, pill, attention
 */
function pg_maintenance_tools_row_later_face()
{
    return array('line' => lang('Loading…'), 'pill' => null, 'attention' => false);
}

/**
 * The Fix of a failed check whose way out is a tool (Web Server Rules, Write
 * Permissions), as markup for the foot of that check's chip panel on the new
 * dashboard's System Status card. Only while the list offers it to this
 * person, so the role the endpoint asks for decides here too. Pure but for
 * lang().
 *
 * The ids carry their own prefix: the Site Settings dialog, whose Tools row
 * draws the same buttons as pgset_tool_, opens over the dashboard.
 *
 * @param array[] $lines  pg_maintenance_tools_list()
 * @param string  $prefix the start of each button's id
 * @return array check key => HTML
 */
function pg_maintenance_tools_fixes($lines, $prefix = 'pg_dash_tool_')
{
    $fixes = array();

    foreach ((array) $lines as $line) {

        $a = isset($line['action']) ? $line['action'] : null;

        if (empty($line['tool']) || !is_array($a) || ($a['kind'] !== 'job') || empty($a['fix'])) {
            continue;
        }

        $id = $prefix . $a['action'];

        $fixes[$line['key']] = '
                    <div class="d-flex justify-content-end pt-1">
                        <button type="button" class="pg-job-btn pg-job-btn-fix" id="' . h($id) . '" data-pg-tool="' . h($a['action']) . '"'
            . (($a['title'] !== '') ? ' title="' . h($a['title']) . '"' : '')
            . ' data-busy-label="' . h($a['busy']) . '" data-idle-label="' . h($a['label']) . '"'
            . (($a['confirm'] !== '') ? ' data-confirm-content="' . h($a['confirm']) . '"' : '')
            . ' data-failed-label="' . h($a['failed']) . '">'
            . '<i class="bi ' . h($a['icon']) . '" aria-hidden="true"></i><span id="' . h($id) . '_state">' . h($a['label']) . '</span></button>
                    </div>
                    <div class="pg-job-result d-none" id="' . h($id) . '_result" role="status">
                        <div class="pg-job-panel-row"><span id="' . h($id) . '_message"></span></div>
                    </div>';
    }

    return $fixes;
}

/**
 * The row's closed line: the names of what asks for attention, or "Nothing to
 * do". Pure but for lang().
 *
 * @param array[] $tools pg_maintenance_tools_row_lines()
 * @return array line, pill, attention
 */
function pg_maintenance_fold_tools($tools)
{
    $names = array();

    foreach ((array) $tools as $tool) {
        if (($tool['state'] === 'fail') || ($tool['state'] === 'warn')) {
            $names[] = $tool['name'];
        }
    }

    if (!$names) {
        return array('line' => lang('Nothing to do'), 'pill' => null, 'attention' => false);
    }

    return array('line' => implode(', ', $names), 'pill' => null, 'attention' => true);
}

/**
 * The widget's column: its markup as it was drawn before the list, ids and
 * all.
 *
 * @param array[] $lines pg_maintenance_tools_list()
 * @return string HTML
 */
function pg_maintenance_tools_widget_html($lines)
{
    $html = '';
    $slot = 0;

    foreach ((array) $lines as $line) {

        if ($line['key'] === 'push') {
            // Written once, hidden; the panel's script fills it and shows it.
            $html .= '
            <div class="pg-job d-none pg-push-row" id="push_widget_row">
                <div class="pg-job-open" title="' . h($line['hint']) . '">
                    <i class="bi ' . h($line['icon']) . ' pg-job-icon ' . h($line['color']) . '"></i>
                    <span class="pg-job-name">' . h($line['name']) . '</span>
                    <span class="pg-job-note fg-secondary pg-push-note" id="push_widget_note"></span>
                </div>
                <button type="button" class="pg-job-btn pg-push-toggle" id="push_widget_toggle">
                    <i class="bi bi-bell"></i><span class="pg-push-label">' . h($line['action']['label']) . '</span>
                </button>
            </div>';
            continue;
        }

        $slot++;
        $detail = '';

        foreach ($line['detail'] as $row) {
            $detail .= pg_maintenance_tools_detail_row($row);
        }

        // What to do when the rules do not run is told by the sentence alone.
        if (($line['key'] === 'Web Server Rules') && ($detail !== '')) {
            $detail .= pg_maintenance_tools_detail_row(array('text' => $line['hint']));
        }

        $action = '';
        $panel = '';
        $a = $line['action'];

        if (is_array($a) && ($a['kind'] === 'job')) {
            $action = '
                    <button type="button" class="pg-job-btn' . ($a['fix'] ? ' pg-job-btn-fix' : '') . '" id="' . h($a['action']) . '" data-pg-tool="' . h($a['action']) . '"'
                . (($a['title'] !== '') ? '
                            title="' . h($a['title']) . '"' : '') . '
                            data-busy-label="' . h($a['busy']) . '"
                            data-idle-label="' . h($a['label']) . '"'
                . (($a['confirm'] !== '') ? '
                            data-confirm-content="' . h($a['confirm']) . '"' : '') . '
                            data-failed-label="' . h($a['failed']) . '">
                        <i class="bi ' . h($a['icon']) . '"></i><span id="' . h($a['action']) . '_state">' . h($a['label']) . '</span>
                    </button>';
            $panel = '
                    <div class="pg-job-panel pg-job-result d-none" id="' . h($a['action']) . '_result">
                        <div class="pg-job-panel-row"><span id="' . h($a['action']) . '_message"></span></div>
                    </div>';
        } elseif (is_array($a) && (($a['kind'] === 'link') || ($a['kind'] === 'list'))) {
            // A list opens in place in the Maintenance scan: the widget
            // goes to its row.
            $action = '
                <a href="' . h($a['href']) . '" class="pg-job-btn">
                    <span>' . h(($a['kind'] === 'list') ? lang('Go') : $a['label']) . '</span><i class="bi bi-arrow-right"></i>
                </a>';
        }

        // A line that can expand is a button and its name side is the
        // target; the action beside it is a sibling, never a child, or it
        // would fire the toggle on its way out.
        if ($detail !== '') {
            $id = 'system_status_job_' . $slot;
            $open = '<button type="button" class="pg-job-open" data-bs-toggle="collapse"'
                . ' data-bs-target="#' . $id . '" aria-expanded="false" aria-controls="' . $id . '"'
                . ' title="' . h($line['hint']) . '">';
            $close = '</button>';
            $caret = '<i class="bi bi-chevron-down pg-job-caret"></i>';
            $detail = '
                    <div class="collapse pg-job-slot" id="' . $id . '">
                        <div class="pg-job-panel">' . $detail . '</div>
                    </div>';
        } else {
            $open = '<div class="pg-job-open" title="' . h($line['hint']) . '">';
            $close = '</div>';
            $caret = '';
        }

        $html .= '
            <div class="pg-job">
                ' . $open . '
                    <i class="bi ' . h($line['icon']) . ' pg-job-icon ' . h($line['color']) . '"></i>
                    <span class="pg-job-name">' . h($line['name']) . '</span>
                    <span class="pg-job-note fg-secondary">' . h($line['note']) . '</span>
                    ' . $caret . '
                ' . $close . '
                ' . $action . '
                ' . $detail . '
                ' . $panel . '
            </div>';
    }

    return $html;
}

/**
 * One detail row of the widget's panel.
 *
 * @param array $row label and value, label/state/when of a check, or text
 * @return string HTML
 */
function pg_maintenance_tools_detail_row($row)
{
    if (isset($row['text'])) {
        return '
            <div class="pg-job-panel-row">
                <span class="fg-secondary">' . h($row['text']) . '</span>
            </div>';
    }

    if (array_key_exists('value', $row)) {
        return '
            <div class="pg-job-panel-row">
                <span class="text-truncate">' . h($row['label']) . '</span>
                <span class="fg-secondary flex-shrink-0">' . h($row['value']) . '</span>
            </div>';
    }

    return pg_system_status_detail_row($row);
}

/**
 * The Site Settings row opened: one line a tool with its note, its hint, its
 * facts and its one button; the answer of a job opens under its line. Ids
 * start with pgset_tool_ (see the file's head).
 *
 * @param array[] $tools pg_maintenance_tools_row_lines()
 * @return string HTML
 */
function pg_maintenance_tools_row_html($tools)
{
    $items = '';

    foreach ((array) $tools as $tool) {

        $a = $tool['action'];
        $button = '';
        $result = '';
        $slot = '';
        $facts = '';
        $attrs = '';

        foreach ($tool['detail'] as $row) {
            if (isset($row['text'])) {
                $facts .= '<div class="pg-text-meta">' . h($row['text']) . '</div>';
            } elseif (array_key_exists('value', $row)) {
                $facts .= '<div class="pg-text-meta">' . h($row['label']) . ': <span class="fg-secondary">' . h($row['value']) . '</span></div>';
            } else {
                $facts .= '<div class="pg-text-meta">' . h($row['label']) . (isset($row['when']) && ($row['when'] !== '') ? ': <span class="fg-secondary">' . h($row['when']) . '</span>' : '') . '</div>';
            }
        }

        if (is_array($a) && ($a['kind'] === 'job')) {
            $id = 'pgset_tool_' . $a['action'];
            $button = '<button type="button" class="pg-button' . ($a['fix'] ? ' pg-button-fill' : '') . ' pg-button-sm no-submit" id="' . h($id) . '" data-pg-tool="' . h($a['action']) . '"'
                . ' data-busy-label="' . h($a['busy']) . '" data-idle-label="' . h($a['label']) . '" data-failed-label="' . h($a['failed']) . '"'
                . (($a['confirm'] !== '') ? ' data-confirm-content="' . h($a['confirm']) . '"' : '')
                . (($a['title'] !== '') ? ' title="' . h($a['title']) . '"' : '') . '>'
                . '<i class="bi ' . h($a['icon']) . '" aria-hidden="true"></i><span class="pg-btn-label" id="' . h($id) . '_state">' . h($a['label']) . '</span></button>';
            $result = '
                            <div class="pg-text-2 mt-2 d-none" id="' . h($id) . '_result" role="status"><span id="' . h($id) . '_message"></span></div>';
        } elseif (is_array($a) && ($a['kind'] === 'link')) {
            $button = '<a href="' . h($a['href']) . '" class="pg-button pg-button-ghost pg-button-sm">' . h($a['label']) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></a>';
        } elseif (is_array($a) && ($a['kind'] === 'list')) {
            // Clean Up: the list opens in the box under the line, on a line
            // of its own across the row: beside the button column it was
            // squeezed to half a phone's width.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');
            $list = isset($a['list']) ? (string) $a['list'] : '';
            $box = ($list !== '') ? 'pgset_' . $list . '_box' : 'pgset_clean_up_box';
            $button = pg_clean_up_open_button($box, $list);
            $slot = pg_clean_up_box_html($box, $list);
        } elseif (is_array($a) && ($a['kind'] === 'push')) {
            // Hidden until the panel's script knows what this browser says.
            $attrs = ' class="d-none pg-push-row"';
            $button = '<button type="button" class="pg-button pg-button-sm no-submit pg-push-toggle"><i class="bi bi-bell" aria-hidden="true"></i><span class="pg-push-label">' . h($a['label']) . '</span></button>';
        }

        $note = ($a !== null && $a['kind'] === 'push')
            ? '<span class="pg-text-meta pg-push-note"></span>'
            : (($tool['note'] !== '') ? '<span class="pg-text-meta">' . h($tool['note']) . '</span>' : '');

        $items .= '
                <li' . (($attrs !== '') ? $attrs : '') . ' data-pg-tool-line="' . h($tool['key']) . '">
                    <div class="d-flex' . (($slot !== '') ? ' flex-wrap' : '') . ' align-items-start gap-3 py-3 border-bottom">
                        <i class="bi ' . h($tool['icon']) . ' fg-secondary flex-shrink-0 mt-1" aria-hidden="true"></i>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-baseline column-gap-3"><span class="pg-field-label">' . h($tool['name']) . '</span>' . $note . '</div>
                            <div class="pg-text-2 fg-secondary">' . h($tool['hint']) . '</div>' . $facts . $result . '
                        </div>' . (($button !== '') ? '
                        <div class="flex-shrink-0">' . $button . '</div>' : '') . $slot . '
                    </div>
                </li>';
    }

    return '<ul class="list-unstyled mb-0" id="pgset_tools_list">' . $items . '
            </ul>';
}
