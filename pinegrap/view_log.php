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
ini_set('memory_limit', '512M');
$user = validate_user();
validate_area_access($user, 'manager');

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');
$liveform = new liveform('view_log');

// Path to error log file (can be extended later to include other locations)
$error_log_path = 'error_log';
$base_dir = dirname(__FILE__);
$candidates = array(
    'software_directory' => $base_dir . DIRECTORY_SEPARATOR . $error_log_path,
    'main_directory'         => $base_dir . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $error_log_path,
    'installation_directory'       => $base_dir . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . $error_log_path,
    // Written by the handlers in includes/fn/errors.php, with its rotated copies.
    'php_errors'   => pg_error_log_path(),
    'php_errors_1' => pg_error_log_path() . '.1',
    'php_errors_2' => pg_error_log_path() . '.2',
);

// The error log php.ini points at, when it is a file of its own. Read only:
// it can sit outside the site and be shared with other sites on the host, so
// the delete action below leaves it alone. Checked with @ because outside
// open_basedir every file call on it warns.
$php_ini_error_log = (string) ini_get('error_log');
if (($php_ini_error_log !== '') && preg_match('#^(/|[A-Za-z]:[\\\\/]|\\\\\\\\)#', $php_ini_error_log)
    && @is_file($php_ini_error_log) && @is_readable($php_ini_error_log)) {
    $php_ini_real = @realpath($php_ini_error_log) ?: $php_ini_error_log;
    $php_ini_known = false;
    foreach ($candidates as $candidate_path) {
        if ((@realpath($candidate_path) ?: $candidate_path) === $php_ini_real) {
            $php_ini_known = true;
            break;
        }
    }
    if (!$php_ini_known) {
        $candidates['php_ini'] = $php_ini_error_log;
    }
}

if (!$_POST) {

    // Get number of all timestamps.
    $query = "SELECT COUNT(log_id) "
        ."FROM log ";
    $result = mysqli_query(db::$con, $query) or output_error("Query failed.");
    $row = mysqli_fetch_row($result);
    $all_logs = $row[0];

    // get oldest timestamp
    $query = "SELECT MIN(log_timestamp) "
        ."FROM log ";
    $result = mysqli_query(db::$con, $query) or output_error("Query failed.");
    $row = mysqli_fetch_row($result);
    $oldest_timestamp = $row[0];
    // When the log table is empty MIN() returns NULL, which makes date() emit a
    // deprecation notice on PHP 8.1+ and pollutes the error log we are displaying here.
    if (!$oldest_timestamp) {
        $oldest_timestamp = time();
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

    $output_control_buttons = '';
    if ((MASS_DELETION == true) || (defined('USER_ROLE') && (USER_ROLE < 1))) {
        $checked = (!empty($_SESSION['software']['settings']['view_log']['error_log'])) ? 'checked' : '';
        // The switch posts its form on change; the redirect after that post
        // asks for focus back on it, so the keyboard keeps its place.
        $error_log_autofocus = (isset($_GET['focus']) && $_GET['focus'] === 'error_log_toggle') ? ' autofocus' : '';
    
        $delete_logs_button = '';
        if (MASS_DELETION == true && $all_logs > 0) {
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
            <form action="view_log.php" method="post" name="view_log_controls" id="view_log_controls" class="d-inline-block disable_shortcut">
                ' . get_token_field() . '
                ' . $delete_logs_button . '
                ' . $delete_error_logs_button . '
                ' . $error_log_controls . '
            </form>';
    }

    // if view all was selected
    if (isset($_GET['view']) && ($_GET['view'] == 'all')) {
        $start_month = date('m', $oldest_timestamp);
        $start_day = date('d', $oldest_timestamp);
        $start_year = date('Y', $oldest_timestamp);
        $stop_month = date('m');
        $stop_day = date('d');
        $stop_year = date('Y');

    } else {
        // Default to the "Last 30 Days" quick range (today and the 29 days
        // before), so its button shows as chosen on a first visit. A range
        // passed in the address replaces it part by part: mktime() below
        // throws a TypeError for a missing, non-numeric or oversized value, so
        // such a part keeps its default instead of breaking the page.
        $default_start = strtotime('-29 days', mktime(0, 0, 0, date('m'), date('d'), date('Y')));
        $date_range = array(
            'start_month' => date('m', $default_start),
            'start_day'   => date('d', $default_start),
            'start_year'  => date('Y', $default_start),
            'stop_month'  => date('m'),
            'stop_day'    => date('d'),
            'stop_year'   => date('Y'),
        );

        if (!empty($_REQUEST['start_month'])) {
            foreach ($date_range as $key => $value) {
                if (is_string($_REQUEST[$key] ?? null) && preg_match('/^\d{1,4}$/', $_REQUEST[$key])) {
                    $date_range[$key] = $_REQUEST[$key];
                }
            }
        }

        $date_range = pg_list_period_ordered($date_range);

        $start_month = $date_range['start_month'];
        $start_day = $date_range['start_day'];
        $start_year = $date_range['start_year'];
        $stop_month = $date_range['stop_month'];
        $stop_day = $date_range['stop_day'];
        $stop_year = $date_range['stop_year'];
    }
    // get minimum year from oldest timestamp
    $oldest_year = date('Y', $oldest_timestamp);
    $current_year = date('Y');
    // create html for year options
    $year_options = '';
    for ($i = $oldest_year; $i <= $current_year; $i++) {
        $year_options .= '<option value="'.$i.'">'.$i.'</option>';
    }
    // get timestamps for start and stop dates
    $start_timestamp = mktime (0, 0, 0, $start_month, $start_day, $start_year);
    $stop_timestamp = mktime (23, 59, 59, $stop_month, $stop_day, $stop_year);

    // The sort kept in the session, and what each column orders by
    // (includes/fn/site_log_list.php).
    $list_sort = pg_site_log_list_sort();
    $sort_columns = $list_sort['sort_columns'];
    $sort_default = $list_sort['sort_default'];
    $sort_levels = $list_sort['sort_levels'];
    $sort_keys = $list_sort['sort_keys'];
    $tie_direction = $list_sort['tie_direction'];
    $order_by = $list_sort['order_by'];

    // Determine whether to include error_log entries (only for admins and if enabled in settings)
    $include_error_logs = (defined('USER_ROLE') && (USER_ROLE < 1) && !empty($_SESSION['software']['settings']['view_log']['error_log']));

    $number_of_results = 0;

    // The list table driver (includes/fn/site_log_list.php) prints the first
    // rows; the database view reads the next ones from its list_table_rows
    // action (includes/panel/lists.php) for the range shown here.
    $list_source = pg_site_log_list_source($user, array('start_time' => (string) $start_timestamp, 'stop_time' => (string) $stop_timestamp));

    if ($list_source === null) {
        output_error(lang('Access denied'));
    }

    if (!$include_error_logs) {
        $list_page = pg_list_table_page($list_source, array(), null);

        if ($list_page === false) {
            output_error('Query failed.');
        }

        $number_of_results = $list_page['total'];
    } else {
        // Full path: collect DB logs into array, gather error_log entries, merge and sort
        $db_logs = array();
        $query = "SELECT log_id, log_description, log_ip, log_user, log_timestamp "
            ."FROM log "
            ."WHERE (log_timestamp >= $start_timestamp) AND (log_timestamp <= $stop_timestamp) ";
        // keep SQL ordering as a stable base; final ordering will be enforced after merging
        $query .= "ORDER BY $order_by ";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed');
        while ($row = mysqli_fetch_assoc($result)) {
            $row['log_type'] = 'Site Log';
            $row['log_location'] = h(lang('Database'));
            
            $db_logs[] = $row;
        }

        // Read error_log files from possible locations
        $error_logs = array();


        foreach ($candidates as $locationmark => $candidate_path) {
            $candidate_path = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $candidate_path);
            $candidate_real = @realpath($candidate_path) ?: $candidate_path;

            if (!file_exists($candidate_real) || !is_readable($candidate_real) || !is_file($candidate_real)) {
            continue;
            }

            $lines = false;
            // The php.ini log is not rotated by the software and on a shared
            // host it can run to gigabytes; file() on that ends this screen at
            // the memory limit. Only its last part is read.
            $tail_bytes = 10 * 1024 * 1024;
            if (($locationmark === 'php_ini') && (@filesize($candidate_real) > $tail_bytes)) {
                $handle = @fopen($candidate_real, 'rb');
                if ($handle) {
                    @fseek($handle, -$tail_bytes, SEEK_END);
                    $tail = (string) @fread($handle, $tail_bytes);
                    fclose($handle);
                    // The first line is cut in the middle.
                    $lines = array_slice(explode("\n", str_replace("\r\n", "\n", $tail)), 1);
                }
            } else {
                $lines = @file($candidate_real, FILE_IGNORE_NEW_LINES);
            }
            if ($lines === false) {
            continue;
            }

            $grouped = array();
            $current_index = -1;

            foreach ($lines as $raw_line) {
            $line = rtrim($raw_line);
            if ($line === '') {
                if ($current_index >= 0) {
                $grouped[$current_index]['lines'][] = $line;
                }
                continue;
            }

            $is_new_entry = false;
            $date_candidate = null;

            if (preg_match('/^\[?([0-9]{1,2}-[A-Za-z]{3}-[0-9]{4}\s+[0-9:]+)/', $line, $m)) {
                $is_new_entry = true;
                $date_candidate = $m[1];
            } elseif (preg_match('/^\[?([0-9]{4}-[0-9]{2}-[0-9]{2}\s+[0-9:]+)/', $line, $m)) {
                $is_new_entry = true;
                $date_candidate = $m[1];
            } elseif (preg_match('/^\[?([0-9]{4}\/[0-9]{2}\/[0-9]{2}\s+[0-9:]+)/', $line, $m)) {
                $is_new_entry = true;
                $date_candidate = str_replace('/', '-', $m[1]);
            }

            if ($is_new_entry) {
                $grouped[] = array(
                'date_candidate' => $date_candidate,
                'lines' => array($line),
                );
                $current_index++;
            } else {
                if ($current_index >= 0) {
                $grouped[$current_index]['lines'][] = $line;
                } else {
                $grouped[] = array(
                    'date_candidate' => null,
                    'lines' => array($line),
                );
                $current_index++;
                }
            }
            }

            $file_mtime = @filemtime($candidate_real) ?: time();
            $local_index = 0;
            foreach ($grouped as $g) {
            $timestamp = null;
            if (!empty($g['date_candidate'])) {
                $ts = @strtotime($g['date_candidate']);
                if ($ts !== false) {
                $timestamp = $ts;
                }
            }
            if ($timestamp === null) {
                $timestamp = $file_mtime;
            }
            $locationlabel = $locationmark;
            switch ($locationmark) {
                case 'software_directory':
                $locationlabel = lang('Software Directory');
                break;
                case 'main_directory':
                $locationlabel = lang('Main Directory');
                break;
                case 'installation_directory':
                $locationlabel = lang('Installation Directory');
                break;
                case 'php_errors':
                $locationlabel = lang('Software error log');
                break;
                case 'php_errors_1':
                case 'php_errors_2':
                $locationlabel = lang('Rotated software error log');
                break;
                case 'php_ini':
                $locationlabel = lang('PHP error log (php.ini)');
                break;
            }
            if (($timestamp >= $start_timestamp) && ($timestamp <= $stop_timestamp)) {
                $log_description = implode("\n", $g['lines']);
                // A line from includes/fn/errors.php is one JSON object; shown
                // as text, the way the other entries read.
                $described = pg_error_describe_line(trim($log_description));
                if ($described !== null) {
                    $log_description = $described;
                }
                $error_logs[] = array(
                'log_id' => 'error_' . $locationmark . '_' . $local_index,
                'log_type' => 'Error Log',
                'log_description' => $log_description,
                'log_ip' => '',
                'log_user' => '[' . lang('SYSTEM') . ']',
                'log_location' => h($locationlabel),
                'log_timestamp' => $timestamp
                );
                $local_index++;
            }
            }
        }

        // Merge and sort
        $all_entries = array_merge($db_logs, $error_logs);

        // The error_log entries have no rows in the database, so the merged
        // list is sorted here, by the same levels. Text is compared in the
        // panel language's order without regard to case, as the database does.
        usort($all_entries, function ($a, $b) use ($sort_levels, $sort_keys, $tie_direction) {
            foreach ($sort_levels as $level) {
                $key = $sort_keys[$level['sort']];
                $a_value = $a[$key] ?? '';
                $b_value = $b[$key] ?? '';

                if ($key === 'log_timestamp') {
                    $result = ((int) $a_value) <=> ((int) $b_value);
                } else {
                    $result = pg_geo_label_compare((string) $a_value, (string) $b_value);
                }

                if ($result !== 0) {
                    return ($level['order'] === 'desc') ? -$result : $result;
                }
            }

            $result = strnatcmp((string) $a['log_id'], (string) $b['log_id']);

            return ($tie_direction === 'desc') ? -$result : $result;
        });

        // Printed whole: the browser sorts, searches and filters it by type.
        $list_source['all'] = true;
        $list_page = array('rows' => array_map('pg_site_log_list_row', $all_entries), 'next' => null, 'total' => count($all_entries));
        $number_of_results = count($all_entries);
    }


    // Quick date range shortcuts.  The advanced filter panel needs six dropdowns for the
    // most common ranges, so the ranges people actually use are exposed as one click links.
    $today_timestamp = mktime(0, 0, 0, date('m'), date('d'), date('Y'));
    $quick_ranges = array(
        array('label' => lang('Today'),        'from' => $today_timestamp),
        array('label' => lang('Last 7 Days'),  'from' => strtotime('-6 days', $today_timestamp)),
        array('label' => lang('Last 30 Days'), 'from' => strtotime('-29 days', $today_timestamp)),
    );
    $output_quick_ranges = '';
    foreach ($quick_ranges as $quick_range) {
        $range_start = $quick_range['from'];
        $range_url = 'view_log.php?start_month=' . date('m', $range_start)
            . '&amp;start_day=' . date('d', $range_start)
            . '&amp;start_year=' . date('Y', $range_start)
            . '&amp;stop_month=' . date('m')
            . '&amp;stop_day=' . date('d')
            . '&amp;stop_year=' . date('Y');
        // A range is active when both ends match what is currently being displayed.
        $range_is_active = ((date('Y-m-d', $start_timestamp) == date('Y-m-d', $range_start))
            && (date('Y-m-d', $stop_timestamp) == date('Y-m-d')));
        $output_quick_ranges .= '<a class="pg-seg-item' . ($range_is_active ? ' is-active" aria-current="true' : '') . '" href="' . $range_url . '">' . $quick_range['label'] . '</a>';
    }
    // "View All" reaches back to the oldest entry.  The deletion warning already tells the
    // user about this button, so it has to be reachable from the screen.
    $view_all_is_active = ((date('Y-m-d', $start_timestamp) == date('Y-m-d', $oldest_timestamp))
        && (date('Y-m-d', $stop_timestamp) == date('Y-m-d')));
    $output_quick_ranges .= '<a class="pg-seg-item' . ($view_all_is_active ? ' is-active" aria-current="true' : '') . '" href="view_log.php?view=all">' . lang('View All') . '</a>';

    // Type filter buttons.  They only make sense when error_log entries are mixed in,
    // otherwise every row is a site log.  The list is printed whole then, so the
    // driver filters its rows by the type cell without a reload.
    $output_type_filters = '';
    if ($include_error_logs) {
        $output_type_filters = pg_list_seg_filters('view_log', 'type', array('' => lang('All'), 'site' => lang('Site Log'), 'error' => lang('Error Log'), 'warn' => lang('Warning')), lang('Type'));
    }

    // The range on screen; the count of its entries stands beside the
    // screen's title (the list table driver writes it there).
    $output_range_label = get_absolute_time(array('timestamp' => $start_timestamp, 'type' => 'date', 'format' => 'plain_text'))
        . ' &ndash; '
        . get_absolute_time(array('timestamp' => $stop_timestamp, 'type' => 'date', 'format' => 'plain_text'));

    $output_toolbar = '
                <div class="pg-log-tools">
                    <div class="pg-seg pg-list-seg" role="group" aria-label="' . h(lang('Date Range')) . '">' . $output_quick_ranges . '</div>' . $output_type_filters . '
                    <span class="pg-text-meta pg-log-range"><i class="bi bi-calendar3" aria-hidden="true"></i> ' . $output_range_label . '</span>
                </div>';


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

        // The selects below are re-synced by the script at the bottom of the form, but the
        // session keys do not exist on a first visit, which would raise undefined index notices.
        $saved_filters = isset($_SESSION['software']['settings']['view_log']) ? ($_SESSION['software']['settings']['view_log'] ?? '') : array();
        $saved_start_month = isset($saved_filters['start_month']) ? $saved_filters['start_month'] : $start_month;
        $saved_start_day   = isset($saved_filters['start_day'])   ? $saved_filters['start_day']   : $start_day;
        $saved_stop_month  = isset($saved_filters['stop_month'])  ? $saved_filters['stop_month']  : $stop_month;
        $saved_stop_day    = isset($saved_filters['stop_day'])    ? $saved_filters['stop_day']    : $stop_day;

        $output_advanced_filters = '
        <div class="advanced_filters advanced-filter-bar" id="advanced_filters">
            ' . pg_advanced_filters_head('view_log.php?advanced_filters=' . $output_advanced_filters_value, $output_advanced_filters_label, 0) . '
            <form class="advanced-filter-body disable_shortcut" id="search_advanced" action="view_log.php" method="get" name="form">
                <div class="advanced-filter-scroll"><div class="row">
                    <div class="col-12">
                        <h5 class="pg-group-label mt-7 mb-3">' . lang('Date Range') . '</h5>
                    </div>
                    <fieldset class="col-12" data-pg-date-selects>
                        <legend class="pg-field-label">' . lang('Start') . '</legend>
                        <select class="form-control my-1" name="start_month" aria-label="' . h(lang('Month')) . '">' . select_month($saved_start_month) . '</select>
                        <div class="input-group input-group-sm">
                            <select class="form-control my-1" name="start_day" aria-label="' . h(lang('Day')) . '">' . select_day($saved_start_day) . '</select>
                            <select class="form-control my-1" name="start_year" aria-label="' . h(lang('Year')) . '">' . $year_options . '</select>
                        </div>
                    </fieldset>
                    <fieldset class="col-12" data-pg-date-selects>
                        <legend class="pg-field-label">' . lang('End') . '</legend>
                        <select class="form-control my-1" name="stop_month" aria-label="' . h(lang('Month')) . '">' . select_month($saved_stop_month) . '</select>
                        <div class="input-group input-group-sm">
                            <select class="form-control my-1" name="stop_day" aria-label="' . h(lang('Day')) . '">' . select_day($saved_stop_day) . '</select>
                            <select class="form-control my-1" name="stop_year" aria-label="' . h(lang('Year')) . '">' . $year_options . '</select>
                        </div>
                    </fieldset>
                </div></div>
                ' . pg_advanced_filters_foot() . '
        
                <script>
                    // Set initial values for date selectors using escaped JS-safe values. The form is
                    // found by its id: the toolbar form before it carries the same name.
                    (function (form) {
                        form.start_month.value = "' . escape_javascript($start_month) . '";
                        form.start_day.value = "' . escape_javascript($start_day) . '";
                        form.start_year.value = "' . escape_javascript($start_year) . '";
                        form.stop_month.value = "' . escape_javascript($stop_month) . '";
                        form.stop_day.value = "' . escape_javascript($stop_day) . '";
                        form.stop_year.value = "' . escape_javascript($stop_year) . '";
                    })(document.getElementById("search_advanced"));
                </script>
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

        foreach (array_slice($js_error_entries, 0, 50) as $entry) {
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
                        <form method="post" action="view_log.php" class="disable_shortcut">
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
                            'string' => 'Showing {var:1} of {var:2} errors: the most counted, and the most recently seen among equal counts.',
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
                ' . $liveform->output_notices() . '
                ' . pg_screen_toolbar(array(
                    'secondary' => $output_control_buttons,
                    'search'  => array(
                        '<label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search">
                            <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-ghost" data-pg-list-search="view_log" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '">
                        </label>',
                        pg_list_sort_menu('view_log.php', $sort_columns, $sort_levels, $sort_default, array(
                            'start_month' => $start_month,
                            'start_day'   => $start_day,
                            'start_year'  => $start_year,
                            'stop_month'  => $stop_month,
                            'stop_day'    => $stop_day,
                            'stop_year'   => $stop_year,
                        )),
                        '<a class="btn btn-sm ' . $output_advanced_filters_class . '" title="' . $output_advanced_filters_label . '" aria-label="' . $output_advanced_filters_label . '" href="view_log.php?advanced_filters=' . $output_advanced_filters_value . '"><i class="material-icons" aria-hidden="true">' . $advanced_filters_icon . '</i></a>',
                    ),
                )) . '
                ' . $output_advanced_filters . '
                ' . $output_toolbar . '
                ' . pg_list_table_html($list_source, $list_page, lang('Site Log')) . '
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
        .pg-log-tools { margin-top: .25rem; }
        /* Severity stripe on the first cell, subtler than tinting the whole row. */
        tr.pg-log-row-error > td:first-child { box-shadow: inset 3px 0 0 var(--pg-danger); }
        tr.pg-log-row-warn > td:first-child { box-shadow: inset 3px 0 0 var(--pg-warning); }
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


    // save advanced filter settings
    if (isset($_POST['start_month'])) {
        $_SESSION['software']['settings']['view_log']['start_month'] = $_POST['start_month'];
    }
    if (isset($_POST['start_day'])) {
        $_SESSION['software']['settings']['view_log']['start_day'] = $_POST['start_day'];
    }
    if (isset($_POST['start_year'])) {
        $_SESSION['software']['settings']['view_log']['start_year'] = $_POST['start_year'];
    }
    if (isset($_POST['stop_month'])) {
        $_SESSION['software']['settings']['view_log']['stop_month'] = $_POST['stop_month'];
    }
    if (isset($_POST['stop_day'])) {
        $_SESSION['software']['settings']['view_log']['stop_day'] = $_POST['stop_day'];
    }
    if (isset($_POST['stop_year'])) {
        $_SESSION['software']['settings']['view_log']['stop_year'] = $_POST['stop_year'];
    }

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
                @chmod($candidate_real, 0666);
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
    $redirect_query = '';
    if (!isset($_POST['delete_all_site_logs']) && !isset($_POST['delete_all_error_logs']) && !isset($_POST['delete_js_errors'])) {
        $redirect_query = '?focus=error_log_toggle';
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_log.php' . $redirect_query);
    exit;
}