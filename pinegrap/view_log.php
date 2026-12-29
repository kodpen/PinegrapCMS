<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_ini_set('memory_limit', '512M');
$user = validate_user();
validate_area_access($user, 'manager');

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_merged.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_notices.php');
$liveform = new liveform('view_log');

$candidates = pg_site_log_error_files();

if (!$_POST) {

    // The oldest entry, and whether there is any. Counting the table read
    // its whole index on every visit. A read the database did not finish
    // leaves the oldest entry unknown (null); an empty log starts today.
    $result = mysqli_query(db::$con, "SELECT MIN(log_timestamp), EXISTS(SELECT 1 FROM log) FROM log");
    $row = $result ? mysqli_fetch_row($result) : null;
    $oldest_timestamp = is_array($row) ? (int) ($row[0] ?: time()) : null;
    $has_logs = is_array($row) && (bool) $row[1];

    // Determine whether to include error_log entries (only for admins and if enabled in settings)
    $include_error_logs = (defined('USER_ROLE') && (USER_ROLE < 1) && !empty($_SESSION['software']['settings']['view_log']['error_log']));

    // "View All" reaches back to the files' oldest entry too: they can be
    // older than the log table, which is emptied apart.
    if ($include_error_logs && ($oldest_timestamp !== null)) {
        $oldest_error = pg_site_log_error_oldest($candidates);

        if ($oldest_error !== null) {
            $oldest_timestamp = min($oldest_timestamp, $oldest_error);
        }
    }

    // if advanced filters value was passed in the query string
    if (isset($_REQUEST['advanced_filters']) == true) {
        // if advanced filters should be turned on
        if ($_REQUEST['advanced_filters'] == 'true') {
            $_SESSION['software']['settings']['view_log']['advanced_filters'] = true;

        // else advanced filters should be turned off
        } else {
            $_SESSION['software']['settings']['view_log']['advanced_filters'] = false;
        }
    }

    // The days on screen, from the address (includes/fn/site_log_list.php).
    $period = pg_site_log_list_period($_GET, $oldest_timestamp, time());
    $form_action = h(pg_site_log_list_address($_GET, $period));

    $output_control_buttons = '';
    if ((MASS_DELETION == true) || (defined('USER_ROLE') && (USER_ROLE < 1))) {
        $checked = (!empty($_SESSION['software']['settings']['view_log']['error_log'])) ? 'checked' : '';
        // The switch posts its form on change; the redirect after that post
        // asks for focus back on it, so the keyboard keeps its place.
        $error_log_autofocus = (isset($_GET['focus']) && $_GET['focus'] === 'error_log_toggle') ? ' autofocus' : '';
    
        $delete_logs_button = '';
        if (MASS_DELETION == true && $has_logs) {
            $delete_site_logs_confirm = array(
                'title'       => lang('Delete All Site Logs'),
                'message'     => lang('All site logs will be permanently deleted. View All shows which logs will be deleted before you delete them.'),
                'confirmText' => lang('Delete'),
                'cancelText'  => lang('Cancel'),
                'variant'     => 'danger',
            );
            $delete_site_logs_onclick = 'event.preventDefault(); var b=this; pgConfirm(' . json_encode($delete_site_logs_confirm) . ').then(function(ok){if(ok){b.disabled=true;b.form.appendChild(Object.assign(document.createElement(\'input\'),{type:\'hidden\',name:\'delete_all_site_logs\',value:\'Delete Site Logs\'}));b.form.submit();}}); return false;';
            $delete_logs_button = '
                <button type="submit" name="delete_all_site_logs" value="Delete Site Logs" class="btn btn-link pg-link-danger py-0 mb-3 bi bi-trash bi-me-2" onclick="' . h($delete_site_logs_onclick) . '">' . lang('Delete All Site Logs') . '</button>';
        }
    
        $delete_error_logs_button = '';
        $error_log_controls = '';
        if (defined('USER_ROLE') && (USER_ROLE < 1)) {

            $deletable_error_log_exists = false;
            foreach ($candidates as $locationmark => $candidate_path) {
                if (($locationmark !== 'php_ini') && file_exists($candidate_path)) {
                    $deletable_error_log_exists = true;
                    break;
                }
            }

            if(
                !empty($_SESSION['software']['settings']['view_log']['error_log'])
                && $deletable_error_log_exists
            ) {
                $delete_error_logs_confirm = array(
                    'title'       => lang('Delete All Error Logs'),
                    'message'     => lang('The error_log files of the software will be permanently deleted.'),
                    'confirmText' => lang('Delete'),
                    'cancelText'  => lang('Cancel'),
                    'variant'     => 'danger',
                );
                $delete_error_logs_onclick = 'event.preventDefault(); var b=this; pgConfirm(' . json_encode($delete_error_logs_confirm) . ').then(function(ok){if(ok){b.disabled=true;b.form.appendChild(Object.assign(document.createElement(\'input\'),{type:\'hidden\',name:\'delete_all_error_logs\',value:\'Delete Error Logs\'}));b.form.submit();}}); return false;';
                $delete_error_logs_button = '<button type="submit" name="delete_all_error_logs" value="Delete Error Logs" class="btn btn-link pg-link-danger py-0 mb-3 bi bi-trash bi-me-2" onclick="' . h($delete_error_logs_onclick) . '">' . lang('Delete All Error Logs') . '</button>';
            }
            
        
            $error_log_controls = '
                <div class="form-field me-5 align-middle">
                    <div class="switch"><input class="" type="checkbox" name="error_log_toggle" id="error_log_toggle" ' . $checked . $error_log_autofocus . '></div>
                    <label class="" for="error_log_toggle">' . lang('Show Error Logs') . '</label>
                </div>
                <script>
                  document.getElementById("error_log_toggle").addEventListener("change", function() {
                    document.getElementById("view_log_controls").submit();
                  });
                </script>';
        }
    
        $output_control_buttons = '
            <form action="' . $form_action . '" method="post" name="view_log_controls" id="view_log_controls" class="d-inline-block disable_shortcut">
                ' . get_token_field() . '
                ' . $delete_logs_button . '
                ' . $delete_error_logs_button . '
                ' . $error_log_controls . '
            </form>';
    }

    // The sort kept in the session, and what each column orders by
    // (includes/fn/site_log_list.php).
    $list_sort = pg_site_log_list_sort();
    $sort_columns = $list_sort['sort_columns'];
    $sort_default = $list_sort['sort_default'];
    $sort_levels = $list_sort['sort_levels'];

    // The list table driver (includes/fn/site_log_list.php) prints the first
    // rows and reads the next ones from its list_table_rows action
    // (includes/panel/lists.php) for the range shown here, the entries of the
    // error_log files among them when they are included.
    $list_source = pg_site_log_list_source($user, array(
        'start_time' => (string) $period['start'],
        'stop_time' => (string) $period['stop'],
        'error_logs' => $include_error_logs ? '1' : '',
    ));

    if ($list_source === null) {
        output_error(lang('Access denied'));
    }

    $list_page = pg_list_table_page($list_source, array(), null);

    // Quick date range shortcuts: the ranges people actually use, one click
    // each. The advanced filters hold the two date fields for any other.
    $today_timestamp = mktime(0, 0, 0, date('m'), date('d'), date('Y'));
    $quick_ranges = array(
        array('label' => lang('Today'),        'from' => $today_timestamp),
        array('label' => lang('Last 7 Days'),  'from' => strtotime('-6 days', $today_timestamp)),
        array('label' => lang('Last 30 Days'), 'from' => strtotime('-29 days', $today_timestamp)),
    );
    $output_quick_ranges = '';
    foreach ($quick_ranges as $quick_range) {
        $range_from = date('Y-m-d', $quick_range['from']);
        $range_to = date('Y-m-d', $today_timestamp);
        // A range is active when both ends match what is currently being displayed.
        $range_is_active = ($period['from'] === $range_from) && ($period['to'] === $range_to);
        $output_quick_ranges .= '<a class="pg-seg-item' . ($range_is_active ? ' is-active" aria-current="true' : '') . '" href="view_log.php?from=' . $range_from . '&amp;to=' . $range_to . '">' . $quick_range['label'] . '</a>';
    }
    // "View All" reaches back to the oldest entry.  The deletion warning already tells the
    // user about this button, so it has to be reachable from the screen.
    $view_all = pg_site_log_list_period(array('view' => 'all'), $oldest_timestamp, time());
    $view_all_is_active = ($period['from'] === $view_all['from']) && ($period['to'] === $view_all['to']);
    $output_quick_ranges .= '<a class="pg-seg-item' . ($view_all_is_active ? ' is-active" aria-current="true' : '') . '" href="view_log.php?view=all">' . lang('View All') . '</a>';

    // Type filter buttons.  They only make sense when error_log entries are mixed in,
    // otherwise every row is a site log.  The driver sends the type with its rows
    // request (pg_site_log_list_source()), without a reload.
    $output_type_filters = '';
    if ($include_error_logs) {
        $output_type_filters = pg_list_seg_filters('view_log', 'type', array('' => lang('All'), 'site' => lang('Site Log'), 'error' => lang('Error Log'), 'warn' => lang('Warning')), lang('Type'));
    }

    // The range on screen; the count of its entries stands beside the
    // screen's title (the list table driver writes it there). A first day
    // that was not read is a dash.
    $output_range_label = (($period['from'] === '') ? '&mdash;' : get_absolute_time(array('timestamp' => $period['start'], 'type' => 'date', 'format' => 'plain_text')))
        . ' &ndash; '
        . get_absolute_time(array('timestamp' => $period['stop'], 'type' => 'date', 'format' => 'plain_text'));

    $output_toolbar = '
                <div class="pg-log-tools">
                    <div class="pg-seg pg-list-seg" role="group" aria-label="' . h(lang('Date Range')) . '">' . $output_quick_ranges . '</div>' . $output_type_filters . '
                    <span class="pg-text-meta pg-log-range"><i class="bi bi-calendar3" aria-hidden="true"></i> ' . $output_range_label . '</span>
                </div>';


    // Opening or closing the advanced filters keeps the period on screen.
    $period_query = '&from=' . $period['from'] . '&to=' . $period['to'];

    // if the advanced filters are off
    if (empty($_SESSION['software']['settings']['view_log']['advanced_filters'])) {
        $output_advanced_filters_value = 'true';
        $output_advanced_filters_label = lang('Add Advanced Filters');
        $output_advanced_filters = '';
        $advanced_filters_icon = 'filter_list';
        $output_advanced_filters_class = 'btn-solid theme-primary';
        $output_advanced_filters = '';

    // else the advanced filters are on
    } else {
        $output_advanced_filters_value = 'false';
        $output_advanced_filters_label = lang('Remove Advanced Filters');
        $advanced_filters_icon = 'filter_list_off';
        $output_advanced_filters_class = 'btn-solid theme-danger';

        // The panel's date field. A date that could not be read stays in its
        // field, marked, with the reason under it.
        $date_field = function ($key, $label) use ($period) {
            $bad = isset($period['bad'][$key]);
            $value = $bad ? $period['bad'][$key] : (($period[$key] === '') ? '' : prepare_form_data_for_output($period[$key], 'date', false));

            return '<div class="col-12 mb-5">
                        <label class="pg-field-label" for="log_' . $key . '">' . h($label) . '</label>
                        <input type="text" class="pg-input' . ($bad ? ' is-invalid' : '') . '" id="log_' . $key . '" name="' . $key . '" value="' . h($value) . '" autocomplete="off" data-pg-date' . ($bad ? ' aria-invalid="true" aria-describedby="log_' . $key . '_error"' : '') . '>'
                        . ($bad ? '<div class="pg-field-help pg-field-error" id="log_' . $key . '_error">' . h(lang('Enter a valid date.')) . '</div>' : '') . '
                    </div>';
        };

        $output_advanced_filters = '
        <div class="advanced_filters advanced-filter-bar" id="advanced_filters">
            ' . pg_advanced_filters_head('view_log.php?advanced_filters=' . $output_advanced_filters_value . $period_query, $output_advanced_filters_label, 0) . '
            <form class="advanced-filter-body disable_shortcut" id="search_advanced" action="view_log.php" method="get" name="form">
                <div class="advanced-filter-scroll"><div class="row">
                    <div class="col-12">
                        <h5 class="pg-group-label mt-7 mb-3">' . lang('Date Range') . '</h5>
                    </div>
                    ' . $date_field('from', lang('Start')) . '
                    ' . $date_field('to', lang('End')) . '
                </div></div>
                ' . pg_advanced_filters_foot() . '
                ' . get_date_picker_format() . pg_fields_script() . '
            </form>
        </div>';

    }



    // Panel JavaScript errors, counted per signature by js_error_report.php
    // (includes/fn/js_errors.php). Administrators only, as the error logs;
    // shown whatever the range: the file keeps thirty days and is small.
    $output_js_errors = '';
    $js_error_entries = (defined('USER_ROLE') && (USER_ROLE < 1)) ? pg_js_error_read() : array();

    if ($js_error_entries) {
        $js_error_rows = '';

        foreach (pg_js_error_pick($js_error_entries, 50) as $entry) {
            $js_error_where = (string) ($entry['s'] ?? '');

            if (($js_error_where !== '') && (($entry['ln'] ?? '') !== '')) {
                $js_error_where .= ':' . $entry['ln'];
            }

            $js_error_rows .= '<tr>
                <td class="small pg-log-msg" style="min-width:14rem;"><span class="pg-log-msg-code">' . h($entry['m']) . '</span>'
                    . ((($entry['k'] ?? '') === 'rejection') ? ' <span class="badge border fw-normal bg-subtle-secondary fg-emphasis-secondary border-subtle-secondary">' . lang('Promise rejection') . '</span>' : '') . '</td>
                <td class="small font-monospace text-nowrap">' . h($js_error_where) . ((($entry['fn'] ?? '') !== '') ? '<div class="fg-secondary">' . h($entry['fn']) . '()</div>' : '') . '</td>
                <td class="small text-nowrap">' . h((string) ($entry['sc'] ?? '')) . '</td>
                <td class="small text-nowrap"><span class="badge bg-subtle-secondary fg-emphasis-secondary border">&times;' . pg_format_number((int) $entry['n'], 0) . '</span></td>
                <td class="small text-nowrap">' . get_relative_time(array('timestamp' => (int) $entry['l'])) . '</td>
            </tr>';
        }

        $output_js_errors = '
                <div class="card mt-7 mb-7" id="js_errors">
                    <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h2 class="pg-title-section">' . lang('Panel JavaScript Errors') . '</h2>
                        <form method="post" action="' . $form_action . '" class="disable_shortcut">
                            ' . get_token_field() . '
                            <button type="submit" name="delete_js_errors" value="1" class="pg-button pg-button-ghost pg-button-sm" data-confirm-content="' . h(lang(array('string' => 'Delete all {var:1} counted panel JavaScript errors? This cannot be undone.', 'vars' => pg_format_number(count($js_error_entries), 0)))) . '"><i class="bi bi-trash" aria-hidden="true"></i>' . lang('Clear') . '</button>
                        </form>
                    </div>
                    <div class="card-body">
                        <p class="fg-secondary small">' . lang('Script errors the panel met in the browsers of its users, grouped by message, script and function and kept for thirty days. Numbers, quoted values, addresses and paths in a message are folded away. Counts are errors sent, at most ten per session.') . '</p>
                        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                            <thead><tr>
                                <th>' . lang('Message') . '</th>
                                <th>' . lang('Script') . '</th>
                                <th>' . lang('Screen') . '</th>
                                <th>' . lang('Count') . '</th>
                                <th>' . lang('Last seen') . '</th>
                            </tr></thead>
                            <tbody>' . $js_error_rows . '</tbody>
                        </table></div>'
                        . ((count($js_error_entries) > 50) ? '<p class="fg-secondary small mt-3 mb-0">' . lang(array(
                            'string' => 'Showing {var:1} of {var:2} errors: the most counted, and the newest faults even when seen once.',
                            'vars'   => array(pg_format_number(50, 0), pg_format_number(count($js_error_entries), 0)),
                        )) . '</p>' : '') . '
                    </div>
                </div>';
    }

    echo
    
    pg_page_shell(
        array(
            'title'=> lang('Site Log'),
            'extra classes'=>'setting pg-measure-list',
            'icon'=>'setting',
            'heading'=> lang('Site Log'),
            'heading_description' => lang('Audit all website events and changes by any site visitor or user.'),
        )
    ) . '
<main id="content" class="container-fluid">
        <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . pg_log_unread_notice(($list_page === false) || ($oldest_timestamp === null)) . '
                ' . pg_screen_toolbar(array(
                    'secondary' => $output_control_buttons,
                    'search'  => array(
                        pg_list_table_search_box('view_log'),
                        pg_list_sort_menu('view_log.php', $sort_columns, $sort_levels, $sort_default, array(
                            'from' => $period['from'],
                            'to'   => $period['to'],
                        )),
                        '<a class="btn btn-sm ' . $output_advanced_filters_class . '" title="' . $output_advanced_filters_label . '" aria-label="' . $output_advanced_filters_label . '" href="view_log.php?advanced_filters=' . $output_advanced_filters_value . h($period_query) . '"><i class="material-icons" aria-hidden="true">' . $advanced_filters_icon . '</i></a>',
                    ),
                )) . '
                ' . $output_advanced_filters . '
                ' . $output_toolbar . '
                ' . (($list_page === false) ? pg_log_unread_list() : pg_list_table_html($list_source, $list_page, lang('Site Log'))) . '
                ' . $output_js_errors . '
            </div>
        </div>
    <style>@layer custom {
        /* Clipped log messages: show the first few lines and fade out the rest. */
        /* A long word or line wraps anywhere and the message is capped, so
           the description column never pushes the IP column out of view. */
        .pg-log-msg { white-space: normal; overflow-wrap: anywhere; max-width: 40rem; }
        .pg-log-msg-code { font-family: var(--pg-font-mono); font-size: .8125rem; }
        .pg-log-clip { position: relative; max-height: 4.8em; overflow: hidden; }
        .pg-log-clip::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 1.6em;
            background: linear-gradient(to bottom, transparent, var(--pg-bg-body, #fff));
            pointer-events: none;
        }
        .pg-log-msg:not(.pg-log-clip) + .pg-paper-note { display: none !important; }
        .pg-log-tools { margin-top: .25rem; }
        /* The delete buttons and the Show Error Logs switch share one form:
           it may shrink to the toolbar, so on a phone the switch wraps under
           the button instead of running past the edge of the screen. */
        #view_log_controls { min-width: 0; max-width: 100%; }
    }</style>
    <script>
        // Delegated handlers so they keep working on rows the list loads later.
        // Registered without waiting for jQuery, which is resolved lazily on click.
        document.addEventListener("click", function (event) {
            var target = event.target;
            if (!target || !target.closest) {
                return;
            }

            // Expand / collapse a clipped log message.
            var toggle = target.closest(".pg-log-toggle");
            if (toggle) {
                event.preventDefault();
                var message = document.getElementById(toggle.getAttribute("data-target"));
                if (!message) {
                    return;
                }
                var collapsed = message.classList.toggle("pg-log-clip");
                var label = toggle.querySelector(".pg-log-toggle-label");
                var icon = toggle.querySelector("i");
                if (label) {
                    label.textContent = collapsed ? toggle.getAttribute("data-more") : toggle.getAttribute("data-less");
                }
                if (icon) {
                    icon.className = collapsed ? "bi bi-chevron-down me-1" : "bi bi-chevron-up me-1";
                }
                return;
            }

            // Copy the full message text to the clipboard. The button keeps
            // its label; only the icon changes and the status beside it says
            // whether the copy happened.
            var copy = target.closest(".pg-log-copy");
            if (copy) {
                event.preventDefault();
                var source = document.getElementById(copy.getAttribute("data-target"));
                var copy_status = copy.parentNode.querySelector("[role=status]");
                if (!source || !copy_status) {
                    return;
                }
                var copy_icon = copy.querySelector("i");
                var done = function () {
                    copy_icon.className = "bi bi-check2 me-1";
                    copy_status.textContent = copy_status.getAttribute("data-copied");
                    setTimeout(function () {
                        copy_icon.className = "bi bi-clipboard me-1";
                        copy_status.textContent = "";
                    }, 1500);
                };
                // Plain http has no clipboard API and a write can be refused:
                // select the message and copy it the old way; when that fails
                // too, leave it selected and say so.
                var fallback = function () {
                    var copied = false;
                    window.getSelection().selectAllChildren(source);
                    try { copied = document.execCommand("copy"); } catch (e) {}
                    if (copied) {
                        done();
                    } else {
                        copy_status.textContent = copy_status.getAttribute("data-refused");
                    }
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(source.innerText).then(done, fallback);
                } else {
                    fallback();
                }
                return;
            }
        });
    </script>
</main>' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();

     $liveform->remove_form();
} else {

    
    validate_token_field();


    // save error log setting; the panel JavaScript errors' Clear button posts
    // a form of its own, without the switch, and leaves it as it is.
    if (!isset($_POST['delete_js_errors'])) {
        $_SESSION['software']['settings']['view_log']['error_log'] = isset($_POST['error_log_toggle']);
    }

    // Delete the counted panel JavaScript errors. Administrators only, the
    // same condition that draws them.
    if (isset($_POST['delete_js_errors']) && defined('USER_ROLE') && (USER_ROLE < 1)) {
        if (pg_js_error_clear()) {
            log_activity(lang('The counted panel JavaScript errors were deleted.'), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The counted panel JavaScript errors were deleted.'));
        } else {
            $liveform->mark_error('', lang('No panel JavaScript errors were deleted.'));
        }
    }

    // Handle deletion actions (POST)
    if (isset($_POST['delete_all_site_logs']) && (MASS_DELETION === true)) {
    
        // Count logs first
        $query = "SELECT COUNT(log_id) FROM log";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        $number_of_logs = (int)$row[0];
    
        if ($number_of_logs > 0) {
            // Delete all logs in a single query
            $query = "DELETE FROM log";
            mysqli_query(db::$con, $query) or output_error('Query failed.');

            // The emptied log starts with who emptied it.
            log_activity(lang(array(
                'string' => '{var:1} site log(s) were deleted.',
                'vars'   => array(pg_format_number($number_of_logs, 0))
            )), $_SESSION['sessionusername']);
        
            $liveform->add_notice(
                lang(array(
                    'string' => '{var:1} site log(s) were deleted.',
                    'vars'   => array(pg_format_number($number_of_logs, 0))
                ))
            );
        } else {
            $liveform->mark_error('', lang('No site log were deleted'));
        }
    }
    
    // Delete error_log files (allowed regardless of MASS_DELETION). Administrators
    // only, the same condition that renders the button.
    if (isset($_POST['delete_all_error_logs']) && defined('USER_ROLE') && (USER_ROLE < 1)) {
    
        $deleted = 0;
    
        foreach ($candidates as $locationmark => $candidate_path) {
            // Never deleted: may be outside the site and shared with other
            // sites on the host (see where $candidates is built).
            if ($locationmark === 'php_ini') {
                continue;
            }

            $candidate_path = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $candidate_path);
            $candidate_real = @realpath($candidate_path) ?: $candidate_path;
        
            if (!file_exists($candidate_real) || !is_file($candidate_real)) {
                continue;
            }
        
            // Try to unlink; if not writable, attempt to chmod then unlink
            if (is_writable($candidate_real)) {
                if (@unlink($candidate_real)) {
                    $deleted++;
                }
            } else {
                function_exists('chmod') && @chmod($candidate_real, 0666);
                if (@unlink($candidate_real)) {
                    $deleted++;
                }
            }
        }
    
        if ($deleted > 0) {
            log_activity(lang(array('string' => '{var:1} error_log file(s) deleted.', 'vars' => array($deleted))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang(array('string'=>'{var:1} error_log file(s) deleted.','vars'=>array($deleted))));
        } else {
            $liveform->mark_error('', lang('No error_log files were deleted.'));
        }
    }
    
    // A post without a Delete button came from the Show Error Logs switch:
    // focus goes back to it after the redirect.
    $redirect_focus = '';
    if (!isset($_POST['delete_all_site_logs']) && !isset($_POST['delete_all_error_logs']) && !isset($_POST['delete_js_errors'])) {
        $redirect_focus = 'error_log_toggle';
    }

    // The forms post to the address of the period on screen.
    $redirect_address = pg_site_log_list_address($_GET, pg_site_log_list_period($_GET, null, time()), $redirect_focus);

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . $redirect_address);
    exit;
}