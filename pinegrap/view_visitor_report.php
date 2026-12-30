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

// set memory limit to unlimited
pg_ini_set('memory_limit', '-1');

$user = validate_user();
validate_visitors_access($user);

$liveform = new liveform('view_visitor_report');

// If the base currency symbol is not defined, then that is because commerce
// is disabled, so we need to set a base currency.  This is the only area
// that shows currency when commerce is disabled.  In the future,
// we should probably consider not showing commerce data on this screen
// if commerce is disabled, however we are not going to spend time on that for now.
if (defined('BASE_CURRENCY_SYMBOL') == false) {
    define('BASE_CURRENCY_SYMBOL', '$');
}

// Only set below when an existing report is loaded; a new report leaves it
// blank and the heading falls back to "[new visitor report]".
$output_visitor_report_name = '';

// An id sent as an array (?id[]=x) counts as not given: the screen opens a
// new report instead of an error page.
if (isset($_GET['id']) && !is_scalar($_GET['id'])) {
    unset($_GET['id']);
}

if (isset($_POST['id']) && !is_scalar($_POST['id'])) {
    unset($_POST['id']);
}

// if an id was passed in the query string, then set id
if (isset($_GET['id']) == true) {
    $id = (int) $_GET['id'];
    
// else if an id was passed in post, then set id
} elseif (isset($_POST['id']) == true) {
    $id = (int) $_POST['id'];
}

// Stop early when the screen is opened for a report that does not exist (stale
// link, hand-typed URL, report deleted meanwhile): a "not found" screen instead
// of PHP notices from the unchecked row below.
if (isset($id) && (((int) $id < 1) || ((int) db_value("SELECT COUNT(*) FROM visitor_reports WHERE id = '" . (int) $id . "'") < 1))) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// A ready report (?ready=<key>, includes/fn/ready_reports.php) opens as a
// new, unsaved report; a saved report's id wins. Its period comes with the
// address as a date changer preset (&p=), so it carries no date filter.
$ready_report = isset($_GET['id']) ? null : pg_ready_report_requested($_GET['ready'] ?? null, 'visitor_report');

// prepare query string with id if necessary
$query_string_id = '';

// if an id is set, then prepare query string with id
if (isset($id) == true) {
    $query_string_id = '?id=' . $id;
}

// prepare query string with id if necessary
$query_string_visitor_report_id = '';

// if an id is set, then prepare query string with id
if (isset($id) == true) {
    $query_string_visitor_report_id = '&visitor_report_id=' . $id;
}

// The detail rows mark a step the visitor reached with a named icon, not a
// bare '*' that a screen reader reads as "star".
$output_yes_mark = '<span class="material-icons" role="img" aria-label="' . h(lang('Yes')) . '">task_alt</span>';

// The order columns (percentages, totals, the average) mean nothing on a
// site without e-commerce, so the table and the export leave them out.
$output_order_cells = (ECOMMERCE == true);

// get session index in order to store different session values for this screen depending on the report that is being edited
$session_index = 0;

// if there is an id set, then set session index to id
if (isset($id) == true) {
    $session_index = $id;
}

// if the form has not been submitted, then display form and report
if (!$_POST) {
    // A save that came back with an error (the name already in use) shows
    // the settings open again with what was entered.
    $returned_with_error = ($liveform->check_form_errors() == true);

    // The report's settings (name, summarize by, filters, Save & Run) sit in
    // a drawer from the right. A plain new report has nothing to show yet,
    // so its drawer opens at once; a saved or ready report shows its results,
    // and a change of the period leaves the drawer shut.
    $open_settings_at_load = pg_list_period_settings_open($_GET, isset($_GET['id']) || ($ready_report !== null), $returned_with_error);

    // if the visitor report is being viewed
    if (isset($_GET['id']) == true) {
        // The tab and the breadcrumb name the report as stored, not a name
        // typed into the form that may have failed to save.
        $output_visitor_report_name = (string) db_value("SELECT name FROM visitor_reports WHERE id = '" . (int) $_GET['id'] . "'");
    }
    
    // The hidden last_filter_number is posted with every save, so it is in
    // the session only when the form came back from a save. The Save button
    // is submit_save; submit_button is only the Delete button.
    $form_submitted = $liveform->field_in_session('last_filter_number');

    // if a visitor report is being created and this screen has not already been submitted, then set default values for form fields
    if ((isset($_GET['id']) == false) && !$form_submitted) {
        if ($ready_report !== null) {
            // The ready report's levels (a level it does not name is none)
            // and its name for a save.
            for ($level = 1; $level <= 3; $level++) {
                $liveform->assign_field_value('summarize_by_' . $level, $ready_report['levels'][$level - 1]['by'] ?? '');
                $liveform->assign_field_value('order_by_' . $level, $ready_report['levels'][$level - 1]['order'] ?? '');
            }

            $liveform->assign_field_value('name', lang($ready_report['title']));
        } else {
            // set default values for summarize by fields
            $liveform->assign_field_value('summarize_by_1', 'year');
            $liveform->assign_field_value('summarize_by_2', 'month');
            $liveform->assign_field_value('summarize_by_3', 'day');
        }
    
    // else if a visitor report is being edited and this screen has not been submitted already, pre-populate fields with data
    } elseif ((isset($_GET['id']) == true) && ($liveform->field_in_session('id') == false)) {
        // get visitor report data
        $query =
            "SELECT
                name,
                detail,
                summarize_by_1,
                order_by_1,
                summarize_by_2,
                order_by_2,
                summarize_by_3,
                order_by_3
            FROM visitor_reports
            WHERE id = ?";
        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $liveform->assign_field_value('name', $row['name']);
        $liveform->assign_field_value('detail', $row['detail']);
        $liveform->assign_field_value('summarize_by_1', $row['summarize_by_1']);
        $liveform->assign_field_value('order_by_1', $row['order_by_1']);
        $liveform->assign_field_value('summarize_by_2', $row['summarize_by_2']);
        $liveform->assign_field_value('order_by_2', $row['order_by_2']);
        $liveform->assign_field_value('summarize_by_3', $row['summarize_by_3']);
        $liveform->assign_field_value('order_by_3', $row['order_by_3']);
    }
    
    $output_hidden_id_field = '';
    
    // if a visitor report is being edited, then prepare to display hidden id field
    if (isset($_GET['id']) == true) {
        $output_hidden_id_field = $liveform->output_field(array('type'=>'hidden', 'name'=>'id', 'value'=>$_GET['id']));
    }
    
    $summarize_by_options = array();

    $summarize_by_options[lang('-None-')] = '';
    $summarize_by_options[lang('General')] = '<optgroup>';
    $summarize_by_options[lang('Year')] = 'year';
    $summarize_by_options[lang('Month')] = 'month';
    $summarize_by_options[lang('Day')] = 'day';
    $summarize_by_options[lang('Site Search Terms')] = 'site_search_terms';
    
    // A currency option only with commerce on: the multi-currency setting
    // stays stored when commerce is switched off.
    if ((ECOMMERCE == true) && (ECOMMERCE_MULTICURRENCY == true)) {
        $summarize_by_options[lang('Currency')] = 'currency_code';
    }

    // The saved report keeps the choice in an ENUM the same upgrade step
    // widened.
    if (pg_visitor_retention_ready()) {
        $summarize_by_options[lang('Device')] = 'device';
    }
    
    $summarize_by_options[''] = '</optgroup>';
    $summarize_by_options[lang('Referral')] = '<optgroup>';
    $summarize_by_options[lang('URL')] = 'http_referer';
    $summarize_by_options[lang('Host Name')] = 'referring_host_name';
    $summarize_by_options[lang('Search Engine')] = 'referring_search_engine';
    $summarize_by_options[lang('Search Terms')] = 'referring_search_terms';
    $summarize_by_options[lang('Pay Per Click / Organic')] = 'pay_per_click_organic';
    $summarize_by_options[lang('First Visit')] = 'first_visit';
    $summarize_by_options[lang('Landing Page')] = 'landing_page_name';
    $summarize_by_options[lang('Tracking Code')] = 'tracking_code';
    
    // if affiliate program is enabled, prepare affiliate code option
    if (AFFILIATE_PROGRAM == true) {
        $summarize_by_options[lang('Affiliate Code')] = 'affiliate_code';
    }
    
    $summarize_by_options[''] = '</optgroup>';

    $summarize_by_options[lang('UTM')] = '<optgroup>';
    $summarize_by_options[lang('Source')] = 'utm_source';
    $summarize_by_options[lang('UTM medium')] = 'utm_medium';
    $summarize_by_options[lang('Campaign')] = 'utm_campaign';
    $summarize_by_options[lang('Term')] = 'utm_term';
    $summarize_by_options[lang('Content')] = 'utm_content';
    $summarize_by_options[''] = '</optgroup>';

    $summarize_by_options[lang('Action')] = '<optgroup>';
    $summarize_by_options[lang('Page Views')] = 'page_views';
    $summarize_by_options[lang('Custom Form Submitted')] = 'custom_form_submitted';
    $summarize_by_options[lang('Custom Form Name')] = 'custom_form_name';
    $summarize_by_options[lang('Order Created')] = 'order_created';
    $summarize_by_options[lang('Order Retrieved')] = 'order_retrieved';
    $summarize_by_options[lang('Order Checked Out')] = 'order_checked_out';
    $summarize_by_options[lang('Order Completed')] = 'order_completed';
    $summarize_by_options[''] = '</optgroup>';
    $summarize_by_options[lang('Location')] = '<optgroup>';
    $summarize_by_options[lang('City')] = 'city';
    $summarize_by_options[lang('State')] = 'state';
    $summarize_by_options[lang('Zip Code')] = 'zip_code';
    $summarize_by_options[lang('Country')] = 'country';
    $summarize_by_options[''] = '</optgroup>';
    
    $order_by_options = array(
        lang('alphabet') => 'alphabet',
        lang('number of visitors') => 'number of visitors',
        lang('number of page views') => 'number of page views',
        lang('order total') => 'order total'
    );
    
    // get filters
    $filters = array();
    
    // if a visitor report is being created or a form has been submitted, then get filters from liveform
    if ((isset($_GET['id']) == false) || $form_submitted) {
        // loop through all filters in order to add them to array
        for ($i = 1; $i <= $liveform->get_field_value('last_filter_number'); $i++) {
            // if filter exists and an operator was selected for this filter, then add filter to array
            if ($liveform->get_field_value('filter_' . $i . '_operator') != '') {
                // if user entered a value, clear dynamic value, in order to prevent user from using two values
                if ($liveform->get_field_value('filter_' . $i . '_value') != '') {
                    $dynamic_value = '';
                    $dynamic_value_attribute = '';
                } else {
                    $dynamic_value = $liveform->get_field_value('filter_' . $i . '_dynamic_value');
                    
                    // if days ago was selected for dynamic value, then set dynamic value attribute
                    if ($dynamic_value == 'days ago') {
                        $dynamic_value_attribute = $liveform->get_field_value('filter_' . $i . '_dynamic_value_attribute');
                    } else {
                        $dynamic_value_attribute = '';
                    }
                }
                
                $filters[] = array(
                    'field' => $liveform->get_field_value('filter_' . $i . '_field'),
                    'operator' => $liveform->get_field_value('filter_' . $i . '_operator'),
                    'value' => $liveform->get_field_value('filter_' . $i . '_value'),
                    'dynamic_value' => $dynamic_value,
                    'dynamic_value_attribute' => $dynamic_value_attribute
                );
            }
        }
        
    // else a visitor report is being edited and a form has not been submitted, so get filters from database
    } else {
        $query =
            "SELECT
                field,
                operator,
                value,
                dynamic_value,
                dynamic_value_attribute
            FROM visitor_report_filters
            WHERE visitor_report_id = ?
            ORDER BY id";
        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
        
        while ($row = mysqli_fetch_assoc($result)) {
            // get field type
            $field_type = '';
            
            // if the field for this filter is date, then set type to date
            if ($row['field'] == 'date') {
                $field_type = 'date';
            }
            
            $filters[] = array(
                'field' => $row['field'],
                'operator' => $row['operator'],
                'value' => prepare_form_data_for_output($row['value'], $field_type, false),
                'dynamic_value' => $row['dynamic_value'],
                'dynamic_value_attribute' => $row['dynamic_value_attribute']
            );
        }
    }
    
    // initialize variables
    $date_filter_exists = false;
    $output_filters_for_javascript = '';
    $count = 0;
    
    // loop through filters in order to prepare output for javascript
    foreach ($filters as $filter) {
        // if the field for this filter is date, then remember that a date filter exists
        if ($filter['field'] == 'date') {
            $date_filter_exists = true;
        }
        
        // if dynamic value attribute is equal to 0, then set to empty string
        if ($filter['dynamic_value_attribute'] == 0) {
            $filter['dynamic_value_attribute'] = '';
        }
        
        $output_filters_for_javascript .=
            'filters[' . $count . '] = new Array();
            filters[' . $count . ']["field"] = "' . escape_javascript($filter['field']) . '";
            filters[' . $count . ']["operator"] = "' . escape_javascript($filter['operator']) . '";
            filters[' . $count . ']["value"] = "' . escape_javascript($filter['value']) . '";
            filters[' . $count . ']["dynamic_value"] = "' . escape_javascript($filter['dynamic_value']) . '";
            filters[' . $count . ']["dynamic_value_attribute"] = "' . escape_javascript($filter['dynamic_value_attribute']) . '";' . "\n";
        
        $count++;
    }
    
    // set field options
    $field_options = array();
    $field_options[] = array('name' => lang('General'), 'value' => '<optgroup>');
    $field_options[] = array('name' => lang('Date'), 'value' => 'date', 'type' => 'date');
    $field_options[] = array('name' => lang('Site Search Terms'), 'value' => 'site_search_terms');
    
    // A currency option only with commerce on: the multi-currency setting
    // stays stored when commerce is switched off.
    if ((ECOMMERCE == true) && (ECOMMERCE_MULTICURRENCY == true)) {
        $currency_options = array();
        
        // get currencies in order to build currency options
        $query =
            "SELECT
                name,
                code
            FROM currencies
            ORDER BY
                base DESC,
                name ASC";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        
        // loop through each currency in order to add it to array
        while ($row = mysqli_fetch_assoc($result)) {
            $currency_option = array(
                'name' => pg_currency_label($row['name']) . ' (' . $row['code'] . ')',
                'value' => $row['code']
            );

            $currency_options[] = $currency_option;
        }
        
        $field_options[] = array('name' => lang('Currency'), 'value' => 'currency_code', 'value_options' => $currency_options);
    }
    
    $field_options[] = array('name' => '', 'value' => '</optgroup>');
    $field_options[] = array('name' => lang('Referral'), 'value' => '<optgroup>');
    $field_options[] = array('name' => lang('URL'), 'value' => 'http_referer');
    $field_options[] = array('name' => lang('Host Name'), 'value' => 'referring_host_name');
    
    // create array for referring search engines
    $referring_search_engines = array(
        'AlltheWeb',
        'AltaVista',
        'AOL',
        'Ask.com',
        'Bing',
        'Comet Web Search',
        'EarthLink',
        'Excite',
        'Google',
        'HotBot',
        'LookSmart',
        'Lycos',
        'Mamma.com',
        'MetaCrawler',
        'MSN',
        'Netscape',
        'Open Directory Project',
        'Overture',
        'Viewpoint',
        'WebCrawler',
        'Yahoo!'
    );
    
    $referring_search_engine_options = array();
    
    // loop through each referring search engine in order to add it to array
    foreach ($referring_search_engines as $referring_search_engine) {
        $referring_search_engine_options[] = array(
            'name' => $referring_search_engine,
            'value' => $referring_search_engine
        );
    }
    
    $field_options[] = array('name' => lang('Search Engine'), 'value' => 'referring_search_engine', 'value_options' => $referring_search_engine_options);
    $field_options[] = array('name' => lang('Search Terms'), 'value' => 'referring_search_terms');
    
    $pay_per_click_organic_options = array();
    $pay_per_click_organic_options[] = array('name' => lang('Pay Per Click'), 'value' => 'pay_per_click');
    $pay_per_click_organic_options[] = array('name' => lang('Organic'), 'value' => 'organic');
    $pay_per_click_organic_options[] = array('name' => lang('Neither (no paid or search visit)'), 'value' => 'neither');
    
    $field_options[] = array('name' => lang('Pay Per Click / Organic'), 'value' => 'pay_per_click_organic', 'value_options' => $pay_per_click_organic_options);
    
    $first_visit_options = array();
    $first_visit_options[] = array('name' => lang('First Visit'), 'value' => '1');
    $first_visit_options[] = array('name' => lang('Return Visit'), 'value' => '0');
    
    $field_options[] = array('name' => lang('First Visit'), 'value' => 'first_visit', 'value_options' => $first_visit_options);
    $field_options[] = array('name' => lang('Landing Page'), 'value' => 'landing_page_name');
    $field_options[] = array('name' => lang('Tracking Code'), 'value' => 'tracking_code');
    
    // if the affiliate program is enabled, then prepare affiliate code field
    if (AFFILIATE_PROGRAM == true) {
        $field_options[] = array('name' => lang('Affiliate Code'), 'value' => 'affiliate_code');
    }
    
    $field_options[] = array('name' => '', 'value' => '</optgroup>');

    $field_options[] = array('name' => lang('UTM'), 'value' => '<optgroup>');
    $field_options[] = array('name' => lang('Source'), 'value' => 'utm_source');
    $field_options[] = array('name' => lang('UTM medium'), 'value' => 'utm_medium');
    $field_options[] = array('name' => lang('Campaign'), 'value' => 'utm_campaign');
    $field_options[] = array('name' => lang('Term'), 'value' => 'utm_term');
    $field_options[] = array('name' => lang('Content'), 'value' => 'utm_content');
    $field_options[] = array('name' => '', 'value' => '</optgroup>');

    $field_options[] = array('name' => lang('Action'), 'value' => '<optgroup>');
    $field_options[] = array('name' => lang('Page Views'), 'value' => 'page_views');
    
    $custom_form_submitted_options = array();
    $custom_form_submitted_options[] = array('name' => lang('Form submitted'), 'value' => '1');
    $custom_form_submitted_options[] = array('name' => lang('Form not submitted'), 'value' => '0');
    
    $field_options[] = array('name' => lang('Custom Form Submitted'), 'value' => 'custom_form_submitted', 'value_options' => $custom_form_submitted_options);
    $field_options[] = array('name' => lang('Custom Form'), 'value' => 'custom_form_name');
    
    $order_created_options = array();
    $order_created_options[] = array('name' => lang('Order created'), 'value' => '1');
    $order_created_options[] = array('name' => lang('Order not created'), 'value' => '0');
    
    $field_options[] = array('name' => lang('Order Created'), 'value' => 'order_created', 'value_options' => $order_created_options);
    
    $order_retrieved_options = array();
    $order_retrieved_options[] = array('name' => lang('Order retrieved'), 'value' => '1');
    $order_retrieved_options[] = array('name' => lang('Order not retrieved'), 'value' => '0');
    
    $field_options[] = array('name' => lang('Order Retrieved'), 'value' => 'order_retrieved', 'value_options' => $order_retrieved_options);
    
    $order_checked_out_options = array();
    $order_checked_out_options[] = array('name' => lang('Order checked out'), 'value' => '1');
    $order_checked_out_options[] = array('name' => lang('Order not checked out'), 'value' => '0');
    
    $field_options[] = array('name' => lang('Order Checked Out'), 'value' => 'order_checked_out', 'value_options' => $order_checked_out_options);
    
    $order_completed_options = array();
    $order_completed_options[] = array('name' => lang('Order completed'), 'value' => '1');
    $order_completed_options[] = array('name' => lang('Order not completed'), 'value' => '0');
    
    $field_options[] = array('name' => lang('Order Completed'), 'value' => 'order_completed', 'value_options' => $order_completed_options);
    $field_options[] = array('name' => '', 'value' => '</optgroup>');
    $field_options[] = array('name' => lang('Location'), 'value' => '<optgroup>');
    $field_options[] = array('name' => lang('City'), 'value' => 'city');
    $field_options[] = array('name' => lang('State'), 'value' => 'state');
    $field_options[] = array('name' => lang('Zip Code'), 'value' => 'zip_code');
    $field_options[] = array('name' => lang('Country'), 'value' => 'country');
    $field_options[] = array('name' => lang('IP Address'), 'value' => 'ip_address');
    $field_options[] = array('name' => '', 'value' => '</optgroup>');
    
    $output_field_options_for_javascript = '';
    $count = 0;

    // loop through all field options in order to prepare javascript array
    foreach ($field_options as $field_option) {
        $output_field_options_for_javascript .=
            'field_options[' . $count . '] = new Array();
            field_options[' . $count . ']["name"] = "' . escape_javascript($field_option['name']) . '";
            field_options[' . $count . ']["value"] = "' . escape_javascript($field_option['value']) . '";
            field_options[' . $count . ']["type"] = "' . escape_javascript($field_option['type'] ?? '') . '";' . "\n";
        
        // if there are value options, then add value options to javascript array
        if (isset($field_option['value_options']) == true) {
            $output_field_options_for_javascript .=
                'field_options[' . $count . ']["value_options"] = new Array();' . "\n";
            
            $count_2 = 0;
            
            // loop through value options in order to add options to javascript array
            foreach ($field_option['value_options'] as $value_option) {
                $output_field_options_for_javascript .=
                    'field_options[' . $count . ']["value_options"][' . $count_2 . '] = new Array();
                    field_options[' . $count . ']["value_options"][' . $count_2 . ']["name"] = "' . escape_javascript($value_option['name']) . '";
                    field_options[' . $count . ']["value_options"][' . $count_2 . ']["value"] = "' . escape_javascript($value_option['value']) . '";' . "\n";
                    
                $count_2++;
            }
        }
        
        $count++;
    }
    
    // Close shuts the drawer and keeps what was typed.
    $output_cancel_button = '<button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="drawer">' . h(lang('Close')) . '</button>';
    
    $output_delete_button = '';
    
    // if user is editing an existing visitor report, then prepare to output delete button
    if (isset($_GET['id']) == true) {
        $output_delete_button = '<button type="submit" name="submit_button" value="Delete" formnovalidate class="pg-button pg-button-danger" data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('visitor report')))) . '"><i class="bi bi-trash3" aria-hidden="true"></i>' . h(lang('Delete')) . '</button>';
    }
    
    $output_date_changer = '';

    // if there are no date filters, then prepare to output the period presets
    if ($date_filter_exists == false) {
        $report_now = time();
        $requested_range = pg_visitor_report_requested_range($_GET, $report_now);
        $stored_range = isset($_SESSION['software']['statistics']['view_visitor_report'][$session_index])
            ? $_SESSION['software']['statistics']['view_visitor_report'][$session_index]
            : array();

        // A preset, a custom range or a saved start_* / stop_* address sets
        // the range; without one the last range stays, or the last 30 days.
        // A range that no longer reads as dates (an older session) is reset.
        if ($requested_range !== null) {
            $stored_range = array_merge($stored_range, $requested_range);
        } elseif (pg_visitor_report_requested_range($stored_range, $report_now) === null) {
            $stored_range = array_merge($stored_range, pg_visitor_report_preset_range('30d', $report_now));
        }

        $_SESSION['software']['statistics']['view_visitor_report'][$session_index] = $stored_range;

        // get timestamps for start and stop dates
        $start_timestamp = mktime(0, 0, 0, $stored_range['start_month'], $stored_range['start_day'], $stored_range['start_year']);
        $stop_timestamp = mktime(23, 59, 59, $stored_range['stop_month'], $stored_range['stop_day'], $stored_range['stop_year']);

        $start_date = get_absolute_time(array('timestamp' => $start_timestamp, 'type' => 'date'));
        $stop_date = get_absolute_time(array('timestamp' => $stop_timestamp, 'type' => 'date'));

        // Two <time> elements (get_absolute_time() draws HTML), printed as
        // they are under the period buttons: their text is date() output and
        // the translated day and month names.
        $output_date_range = pg_report_view_range($start_date, $stop_date);

        // Every preset link keeps the report id; the active one is marked.
        $active_preset = pg_visitor_report_active_preset($stored_range, $report_now);
        $preset_labels = array(
            'today'      => lang('Today'),
            'yesterday'  => lang('Yesterday'),
            '7d'         => lang(array('string' => 'Last {var:1} days', 'vars' => array(7))),
            '30d'        => lang(array('string' => 'Last {var:1} days', 'vars' => array(30))),
            '90d'        => lang(array('string' => 'Last {var:1} days', 'vars' => array(90))),
            'month'      => lang('This month'),
            'last_month' => lang('Last month'),
        );
        $output_presets = '';

        foreach (pg_visitor_report_preset_keys() as $preset_key) {
            $preset_query = array('p' => $preset_key);

            if (isset($id) == true) {
                $preset_query['id'] = $id;
            } elseif ($ready_report !== null) {
                // Another period keeps the ready report open.
                $preset_query['ready'] = $ready_report['key'];
            }

            $preset_current = ($preset_key === $active_preset);
            $output_presets .= '<a class="pg-seg-item" href="view_visitor_report.php?' . h(http_build_query($preset_query)) . '"' . ($preset_current ? ' aria-current="true"' : '') . '>' . h($preset_labels[$preset_key]) . '</a>';
        }

        $output_date_changer = '
        <div class="pg-report-tools">
            <div class="pg-seg" role="group" aria-label="' . h(lang('Date Range')) . '">' . $output_presets . '</div>
            <span class="pg-report-range"><i class="bi bi-calendar3" aria-hidden="true"></i>' . $output_date_range . '</span>
        </div>';

    }

    // The window the days are read in the site's own time for
    // (includes/fn/site_time_sql.php): the date changer's range, or with a
    // date filter every visit kept, from the oldest one through now.
    if ($date_filter_exists == false) {
        $site_time_from = $start_timestamp;
        $site_time_to = $stop_timestamp;
    } else {
        $site_time_to = time();
        $site_time_from = (int) db_value("SELECT MIN(start_timestamp) FROM visitors WHERE start_timestamp > 0");

        if ($site_time_from <= 0) {
            $site_time_from = $site_time_to;
        }
    }

    // start where
    $where = '';
    
    // loop through all filters in order to prepare SQL
    foreach ($filters as $filter) {
        // get operand 1 and field type when necessary
        // A filter with an empty or unknown field (saved before the save
        // checked it) adds nothing, so the report still opens.
        $operand_1 = pg_visitor_report_filter_column($filter['field'], $site_time_from, $site_time_to);

        if ($operand_1 === '') {
            continue;
        }

        $field_type = ($filter['field'] == 'date') ? 'date' : '';
        
        // if a basic value was entered, use that value
        if ($filter['value'] != '') {
            // A date is read in the panel's own forms (21.10.2026 included);
            // a stored value that does not read as one keeps the old path.
            $operand_2 = '';

            if ($field_type == 'date') {
                $operand_2 = pg_date_input_iso($filter['value']);
            }

            if ($operand_2 === '') {
                $operand_2 = prepare_form_data_for_input($filter['value'], $field_type);
            }
            
        // else a dynamic value was entered, so use dynamic value
        } else {
            $operand_2 = pg_report_dynamic_value($filter['dynamic_value'], $filter['dynamic_value_attribute'], $field_type);
        }
        
        // if where is blank, then add the start of the where clause
        if ($where == '') {
            $where .= "WHERE ";
            
        // else where is not blank, so add and
        } else {
            $where .= "AND ";
        }
        
        $where .= "(" . prepare_sql_operation($filter['operator'], $operand_1, $operand_2) . ") ";
    }
    
    // if there are no date filters, then add filter for date changer
    if ($date_filter_exists == false) {
        // if where is blank, then add the start of the where clause
        if ($where == '') {
            $where .= "WHERE ";
            
        // else where is not blank, so add and
        } else {
            $where .= "AND ";
        }
        
        // add start and stop timestamp to where clause
        $where .= "(visitors.start_timestamp >= $start_timestamp) AND (visitors.start_timestamp <= $stop_timestamp)";
    }
    
    // ── The daily summary ────────────────────────────────────────────────
    //
    // Visitor rows older than the retention period are removed by the
    // general job, and with the summary on each day is added up into
    // visitor_stats_daily first. For the days before the first raw day the
    // report reads the summary and from that day on the rows, so a window
    // that reaches back past the period still has its totals. The summary
    // answers the date changer's window with year / month / day and at most
    // one other grouping; a filter, or a grouping the summary does not hold,
    // reads the rows alone and says the older days are missing. The first
    // raw day is where the rows are complete (pg_visitor_rows_from()): the
    // summary holds the later days too, but this screen filters and lists
    // single visits, so it reads the rows wherever they are all there.
    $summary_groupings = array();

    for ($i = 1; $i <= 3; $i++) {
        if ($liveform->get_field_value('summarize_by_' . $i) == '') {
            break;
        }
        $summary_groupings[] = $liveform->get_field_value('summarize_by_' . $i);
    }

    $summary_rows = array();
    $summary_notice = '';
    $summary_raw_from = pg_visitor_rows_from();

    if (($summary_raw_from > 0) && ($date_filter_exists == false) && ($start_timestamp < $summary_raw_from)) {

        $summary_answer = (count($filters) == 0) ? pg_visitor_summary_report_rows($start_timestamp, $stop_timestamp, $summary_groupings) : false;

        if ($summary_answer === false) {

            $summary_notice = lang(array(
                'string' => 'Visits before {var:1} are kept only in the daily summary, which cannot answer this report (it holds no filters, and one grouping besides year, month and day). Those days are left out.',
                'vars' => array(get_absolute_time(array('timestamp' => $summary_raw_from, 'type' => 'date', 'format' => 'plain_text'))),
            ));

        } else {

            $summary_rows = $summary_answer;

            // The summary counted these days whole; a raw row of one of them
            // that the cleanup has not reached yet must not count twice.
            $where .= (($where == '') ? "WHERE " : " AND ") . "(visitors.start_timestamp >= " . (int) $summary_raw_from . ")";

            if (count($summary_rows) > 0) {
                $summary_notice = lang(array(
                    'string' => 'Visits before {var:1} come from the daily summary: the totals are exact, values outside a day\'s top {var:2} are grouped as "(other values)", and the visitors themselves are no longer listed.',
                    'vars' => array(get_absolute_time(array('timestamp' => $summary_raw_from, 'type' => 'date', 'format' => 'plain_text')), PG_VISITOR_SUMMARY_TOP),
                ));
            }
        }
    }

    if ($liveform->get_field_value('summarize_by_1') != '') {
        $sql_summarize_by_1 = get_summarize_by_column($liveform->get_field_value('summarize_by_1'), $site_time_from, $site_time_to) . ',';
        $number_of_summarize_bys = 1;
        
        if ($liveform->get_field_value('summarize_by_2') != '') {
            $sql_summarize_by_2 = get_summarize_by_column($liveform->get_field_value('summarize_by_2'), $site_time_from, $site_time_to) . ',';
            $number_of_summarize_bys = 2;
            
            if ($liveform->get_field_value('summarize_by_3') != '') {
                $sql_summarize_by_3 = get_summarize_by_column($liveform->get_field_value('summarize_by_3'), $site_time_from, $site_time_to) . ',';
                $number_of_summarize_bys = 3;
            }
        }
        
    } else {
        $number_of_summarize_bys = 0;
    }
    
    // ── Aggregate in the database, not in PHP ────────────────────────────
    //
    // This block used to select every matching visitor row with no limit,
    // walk the result set in PHP and add the totals up by hand. On a site
    // taking 100,000-200,000 visits a day a few weeks of that is millions of
    // rows, and the page stopped opening at all: the result set was pulled
    // into memory row by row, and each row was also appended to a per-group
    // 'visitors' array — which was built even when the detail checkbox was
    // off and then never read. Add an ORDER BY over FROM_UNIXTIME()
    // expressions, which no index can serve, and MySQL was sorting the whole
    // history on disk before PHP saw the first row.
    //
    // MySQL does the counting now. What comes back is one row per group, so
    // a report over ten million visits transfers a few dozen rows.
    //
    // Nothing about filtering changes. $where, prepare_sql_operation() and
    // every summarize-by option are untouched, and the totals are still
    // computed across every matching row rather than a sample.
    $detail_on = ($liveform->get_field_value('detail') == 1);

    // Detail rows are read separately and a page at a time. The totals above
    // them always describe the whole result set; this only limits how many
    // individual rows are listed, because a browser cannot usefully render
    // millions of table rows anyway. The full set is available through the
    // CSV export, which streams instead of buffering.
    $detail_page_size = 500;
    $detail_page      = is_scalar($_GET['detail_page'] ?? null) ? max(1, (int) $_GET['detail_page']) : 1;
    $detail_offset    = ($detail_page - 1) * $detail_page_size;
    $detail_total     = 0;

    // Build the grouping list once; the same expressions are used for the
    // SELECT, the GROUP BY and the ORDER BY.
    $group_expressions = array();
    if ($number_of_summarize_bys >= 1) $group_expressions[] = rtrim($sql_summarize_by_1, ',');
    if ($number_of_summarize_bys >= 2) $group_expressions[] = rtrim($sql_summarize_by_2, ',');
    if ($number_of_summarize_bys >= 3) $group_expressions[] = rtrim($sql_summarize_by_3, ',');

    $sql_group_select = '';
    foreach ($group_expressions as $i => $expression) {
        $sql_group_select .= $expression . ' AS sb' . ($i + 1) . ', ';
    }

    // Totals are summed, not counted row by row. custom_form_submitted and
    // the order_* columns are 0/1 flags, so SUM() over them reproduces
    // exactly what the old ++ accumulation produced.
    $sql_totals =
        "COUNT(*) AS row_count,
         COALESCE(SUM(visitors.page_views), 0) AS page_views,
         COALESCE(SUM(visitors.custom_form_submitted), 0) AS custom_form_submitted,
         COALESCE(SUM(visitors.order_created), 0) AS order_created,
         COALESCE(SUM(visitors.order_retrieved), 0) AS order_retrieved,
         COALESCE(SUM(visitors.order_checked_out), 0) AS order_checked_out,
         COALESCE(SUM(visitors.order_completed), 0) AS order_completed,
         COALESCE(SUM(visitors.order_total), 0) AS order_total";

    // The referring address and the user agent of newer visits are in the
    // list of visitor texts; the joins come only when a grouping or a filter
    // reads one of them.
    $sql_text_joins = pg_visitor_text_joins($sql_group_select . ' ' . $where);

    $sql_group_by = '';
    $sql_order_by = '';
    if (!empty($group_expressions)) {
        $aliases      = array();
        foreach ($group_expressions as $i => $expression) $aliases[] = 'sb' . ($i + 1);
        $sql_group_by = 'GROUP BY ' . implode(', ', $aliases);
        $sql_order_by = 'ORDER BY ' . implode(', ', $aliases);
    }

    $from_visits = "FROM visitors $sql_text_joins $where";
    $by_date = pg_visitor_report_date_groups_sql($group_expressions, $summary_groupings, $sql_totals, $from_visits, $site_time_from, $site_time_to);

    $query = ($by_date !== '')
        ? "$by_date $sql_group_by $sql_order_by"
        : "SELECT
            $sql_group_select
            $sql_totals
        $from_visits
        $sql_group_by
        $sql_order_by";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    $group_rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $group_rows[] = $row;
    }

    // Every visit the filter leaves is in one of the groups read above.
    $raw_count = (int) array_sum(array_column($group_rows, 'row_count'));

    // The summarized days join the raw groups in the order the query would
    // have given them.
    if (count($summary_rows) > 0) {
        $group_rows = array_merge($summary_rows, $group_rows);

        if ($number_of_summarize_bys > 0) {
            usort($group_rows, function ($a, $b) use ($number_of_summarize_bys) {
                for ($i = 1; $i <= $number_of_summarize_bys; $i++) {
                    $order = pg_visitor_report_group_compare($a['sb' . $i], $b['sb' . $i]);
                    if ($order != 0) {
                        return $order;
                    }
                }
                return 0;
            });
        }
    }

    $results = array();

    // Grand totals accumulate over the group rows, so they stay correct
    // however many groups there are.
    $grand_count = 0;
    $grand_page_views = 0;
    $grand_custom_form_submitted = 0;
    $grand_order_created = 0;
    $grand_order_retrieved = 0;
    $grand_order_checked_out = 0;
    $grand_order_completed = 0;
    $grand_order_total = 0;

    // Maps a group's name path to its position in $results, so the detail
    // rows fetched below can be filed under the right heading.
    $group_index = array();

    foreach ($group_rows as $row) {

        $totals = array(
            'count'                 => (int) $row['row_count'],
            'page_views'            => (int) $row['page_views'],
            'custom_form_submitted' => (int) $row['custom_form_submitted'],
            'order_created'         => (int) $row['order_created'],
            'order_retrieved'       => (int) $row['order_retrieved'],
            'order_checked_out'     => (int) $row['order_checked_out'],
            'order_completed'       => (int) $row['order_completed'],
            'order_total'           => (int) $row['order_total'],
        );

        $grand_count                 += $totals['count'];
        $grand_page_views            += $totals['page_views'];
        $grand_custom_form_submitted += $totals['custom_form_submitted'];
        $grand_order_created         += $totals['order_created'];
        $grand_order_retrieved       += $totals['order_retrieved'];
        $grand_order_checked_out     += $totals['order_checked_out'];
        $grand_order_completed       += $totals['order_completed'];
        $grand_order_total           += $totals['order_total'];

        if ($number_of_summarize_bys == 0) {
            continue;
        }

        $name_1 = trim((string) $row['sb1']);
        $key_1  = pg_visitor_report_group_key($name_1);

        if (!isset($group_index[$key_1])) {
            $group_index[$key_1] = count($results);
            $results[$group_index[$key_1]] = array('name' => $name_1, 'visitors' => array()) + array_fill_keys(array_keys($totals), 0);
        }
        $k1 = $group_index[$key_1];

        // Level 1 totals are the sum of the levels beneath it.
        foreach ($totals as $field => $value) $results[$k1][$field] += $value;

        if ($number_of_summarize_bys == 1) {
            continue;
        }

        $name_2 = trim((string) $row['sb2']);
        $key_2  = $key_1 . "\x00" . pg_visitor_report_group_key($name_2);

        if (!isset($group_index[$key_2])) {
            $group_index[$key_2] = isset($results[$k1]['results']) ? count($results[$k1]['results']) : 0;
            $results[$k1]['results'][$group_index[$key_2]] = array('name' => $name_2, 'visitors' => array()) + array_fill_keys(array_keys($totals), 0);
        }
        $k2 = $group_index[$key_2];

        foreach ($totals as $field => $value) $results[$k1]['results'][$k2][$field] += $value;

        if ($number_of_summarize_bys == 2) {
            continue;
        }

        $name_3 = trim((string) $row['sb3']);
        $key_3  = $key_2 . "\x00" . pg_visitor_report_group_key($name_3);

        if (!isset($group_index[$key_3])) {
            $group_index[$key_3] = isset($results[$k1]['results'][$k2]['results']) ? count($results[$k1]['results'][$k2]['results']) : 0;
            $results[$k1]['results'][$k2]['results'][$group_index[$key_3]] = array('name' => $name_3, 'visitors' => array()) + array_fill_keys(array_keys($totals), 0);
        }
        $k3 = $group_index[$key_3];

        foreach ($totals as $field => $value) $results[$k1]['results'][$k2]['results'][$k3][$field] += $value;
    }

    // ── CSV export ───────────────────────────────────────────────────────
    //
    // The screen shows a page of detail rows at a time; this is how the whole
    // set is obtained. Rows are written to a temporary stream as they arrive
    // from MySQL and the file is sent once the last one was read
    // (includes/fn/export_hold.php), so memory stays flat regardless of
    // whether the report covers a thousand visitors or ten million. Nothing is
    // accumulated in an array — which is precisely the mistake that stopped
    // this page loading.
    //
    // Uses the same $where the report does, so the export matches the report
    // filter for filter.
    if (isset($_GET['export']) && $_GET['export'] == 'csv') {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');

        $export_name = trim((string) $liveform->get_field_value('name'));
        if ($export_name == '') {
            $export_name = 'visitor-report';
        }
        // Letters with a mark and those of other alphabets become plain ones
        // first, so a Turkish or Russian report name keeps its words instead of turning into a row of dashes.
        $export_name = pg_address_to_ascii($export_name);
        $export_name = preg_replace('/[^A-Za-z0-9_-]+/', '-', $export_name);

        pg_list_excel_capture(array(lang('Visitor Number') => 'number', lang('Page Views') => 'number', lang('Order Total') => 'money'), lang('Visitor Report'));
        pg_export_hold_start();

        $out = fopen('php://output', 'w');

        // Byte order mark, so Excel opens the file as UTF-8 rather than
        // guessing an ANSI code page and mangling Turkish characters.
        fwrite($out, "\xEF\xBB\xBF");

        // A grouping column is named with the label the form offers for it;
        // an option not offered now (currency or device switched off) keeps
        // its stored value.
        $summarize_by_labels = array_flip($summarize_by_options);
        $export_headers = array();
        $export_summarize_bys = array();
        for ($i = 1; $i <= $number_of_summarize_bys; $i++) {
            $summarize_by = $liveform->get_field_value('summarize_by_' . $i);
            $export_summarize_bys[$i] = $summarize_by;
            $export_headers[] = isset($summarize_by_labels[$summarize_by]) ? $summarize_by_labels[$summarize_by] : $summarize_by;
        }
        fwrite($out, pg_visitor_report_csv_line(array_merge($export_headers, pg_visitor_report_export_columns(array(
            lang('Visitor Number'),
            lang('Date'),
            lang('Page Views'),
            lang('Custom Form Submitted'),
            lang('Order Created'),
            lang('Order Retrieved'),
            lang('Order Checked Out'),
            lang('Order Completed'),
            lang('Order Total'),
        ), $output_order_cells))));

        $query =
            "SELECT
                $sql_group_select
                visitors.id,
                visitors.start_timestamp,
                visitors.page_views,
                visitors.custom_form_submitted,
                visitors.order_created,
                visitors.order_retrieved,
                visitors.order_checked_out,
                visitors.order_completed,
                visitors.order_total
            FROM visitors
            $sql_text_joins
            $where
            ORDER BY " . (!empty($group_expressions) ? implode(', ', $group_expressions) . ', ' : '') . "visitors.id";

        // Unbuffered: mysqli_query() would pull the entire result into PHP
        // before the first row could be written, defeating the whole point.
        $result = mysqli_query(db::$con, $query, MYSQLI_USE_RESULT) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {

            $line = array();
            // Same labels as the screen (month name, device, first or
            // return visit, currency name); search terms on one line.
            for ($i = 1; $i <= $number_of_summarize_bys; $i++) {
                $cell = update_summarize_by_name($row['sb' . $i] ?? '', $export_summarize_bys[$i]);
                if ($export_summarize_bys[$i] == 'site_search_terms') {
                    $cell = str_replace(",\n", ', ', $cell);
                }
                // Referrer, search terms, codes and utm_* values are set by
                // the visitor: a leading = + - @ must not run as a formula.
                $line[] = pg_csv_formula_guard($cell);
            }

            fwrite($out, pg_visitor_report_csv_line(array_merge($line, pg_visitor_report_export_columns(array(
                $row['id'],
                get_absolute_time(array('timestamp' => $row['start_timestamp'], 'type' => 'date and time', 'timezone_type' => 'site', 'format' => 'plain_text')),
                $row['page_views'],
                $row['custom_form_submitted'],
                $row['order_created'],
                $row['order_retrieved'],
                $row['order_checked_out'],
                $row['order_completed'],
                number_format($row['order_total'] / 100, 2, '.', ''),
            ), $output_order_cells))));
        }

        // An unbuffered read that breaks off (a time limit, a lost
        // connection) ends the loop as the last row does; only the
        // connection's error tells the two apart.
        $read_error = (mysqli_errno(db::$con) !== 0) ? mysqli_error(db::$con) : '';

        mysqli_free_result($result);

        if ($read_error !== '') {
            pg_db_failed($read_error);
        }

        fclose($out);
        pg_export_hold_send(array(
            'Content-Type: text/csv; charset=utf-8',
            'Content-Disposition: attachment; filename="' . $export_name . '-' . date('Y-m-d') . '.csv"',
            'Cache-Control: no-store',
        ));
        exit();
    }

    // ── Detail rows ──────────────────────────────────────────────────────
    //
    // Only read when the detail checkbox is on. Previously these were built
    // unconditionally and discarded, which is what exhausted memory on a
    // large report even for someone who only wanted the summary.
    $visitors = array();

    if ($detail_on) {

        $detail_total = $raw_count;

        // A page past the last one (a link kept after the range shrank)
        // shows the last page instead of an empty list.
        $detail_page = pg_visitor_report_detail_page($detail_page, $detail_total, $detail_page_size);
        $detail_offset = ($detail_page - 1) * $detail_page_size;

        $query =
            "SELECT
                $sql_group_select
                visitors.id,
                visitors.start_timestamp,
                visitors.page_views,
                visitors.custom_form_submitted,
                visitors.order_created,
                visitors.order_retrieved,
                visitors.order_checked_out,
                visitors.order_completed,
                visitors.order_total
            FROM visitors
            $sql_text_joins
            $where
            ORDER BY " . (!empty($group_expressions) ? implode(', ', $group_expressions) . ', ' : '') . "visitors.id
            LIMIT $detail_page_size OFFSET $detail_offset";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {

            $visitor = array(
                'id'                    => $row['id'],
                'timestamp'             => $row['start_timestamp'],
                'page_views'            => $row['page_views'],
                'custom_form_submitted' => $row['custom_form_submitted'],
                'order_created'         => $row['order_created'],
                'order_retrieved'       => $row['order_retrieved'],
                'order_checked_out'     => $row['order_checked_out'],
                'order_completed'       => $row['order_completed'],
                'order_total'           => $row['order_total'],
            );

            if ($number_of_summarize_bys == 0) {
                $visitors[] = $visitor;
                continue;
            }

            $key_1 = pg_visitor_report_group_key($row['sb1']);
            if (!isset($group_index[$key_1])) continue;
            $k1 = $group_index[$key_1];

            if ($number_of_summarize_bys == 1) {
                $results[$k1]['visitors'][] = $visitor;
                continue;
            }

            $key_2 = $key_1 . "\x00" . pg_visitor_report_group_key($row['sb2']);
            if (!isset($group_index[$key_2])) continue;
            $k2 = $group_index[$key_2];

            if ($number_of_summarize_bys == 2) {
                $results[$k1]['results'][$k2]['visitors'][] = $visitor;
                continue;
            }

            $key_3 = $key_2 . "\x00" . pg_visitor_report_group_key($row['sb3']);
            if (!isset($group_index[$key_3])) continue;
            $k3 = $group_index[$key_3];

            $results[$k1]['results'][$k2]['results'][$k3]['visitors'][] = $visitor;
        }
    }
    
    // The corner cell heads the group-name column, so it names the chosen
    // summarize-by levels; with none chosen there is no such column to head.
    $summarize_by_labels = array();

    for ($level = 1; $level <= $number_of_summarize_bys; $level++) {
        $summarize_by_label = array_search($liveform->get_field_value('summarize_by_' . $level), $summarize_by_options, true);

        if ($summarize_by_label !== false) {
            $summarize_by_labels[] = $summarize_by_label;
        }
    }

    if ($number_of_summarize_bys > 0) {
        $output_summarize_by_heading = '<th colspan="' . $number_of_summarize_bys . '">' . h(implode(' / ', $summarize_by_labels)) . '</th>';
    } else {
        $output_summarize_by_heading = '<td></td>';
    }

    // The table's head names its levels; its note the range and the visitors.
    $output_table_title = $summarize_by_labels ? implode(' / ', $summarize_by_labels) : lang('Visitors');
    $output_table_note = (($output_date_changer !== '') ? $output_date_range . ' · ' : '') . h(lang(array('string' => '{var:1} visitor{suffix:1}', 'vars' => pg_format_number($grand_count, 0), 'suffix' => ($grand_count == 1) ? '' : 's')));

    $output_report_detail_headers = '';
    $output_report_detail_cells = '';
    
    // if detail is on, then prepare to output detail
    if ($liveform->get_field_value('detail') == 1) {
        $output_report_detail_headers =
            '<th class="align-middle text-nowrap">' . lang('Visitor Number') . '</th>
            <th class="align-middle text-nowrap">' . lang('Date') . '</th>';
        
        $output_report_detail_cells =
            '<td>&nbsp;</td>
            <td>&nbsp;</td>';
    }
    
    // A ready report is named by its title, another new report
    // "[new visitor report]".
    if (($output_visitor_report_name == '') && ($ready_report !== null)) {
        $output_visitor_report_name = lang($ready_report['title']);
    } elseif ($output_visitor_report_name == '') {
        $output_visitor_report_name = '[' . lang('new visitor report') . ']';
    }

    // The head: the report's name, an amber pill and Save while it is not
    // saved, Report settings (the drawer). Save submits the settings form
    // from outside its drawer.
    $output_edit_button = pg_screen_toolbar(array(
        'grow' => '<h2 class="pg-title-screen">' . h($output_visitor_report_name) . '</h2>' . (isset($_GET['id']) ? '' : '<span class="pg-pill pg-tone-amber">' . h(lang('Unsaved')) . '</span>'),
        'view' => array(
            '<button type="button" class="pg-button pg-button-quiet" id="report_settings_button" data-bs-toggle="drawer" data-bs-target="#report_settings" aria-controls="report_settings"><i class="bi bi-sliders" aria-hidden="true"></i>' . h(lang('Report settings')) . '</button>',
            isset($_GET['id']) ? '' : '<button type="submit" form="edit_form" name="submit_save" value="Save &amp; Run" class="pg-button pg-button-fill"><i class="bi bi-bookmark" aria-hidden="true"></i>' . h(lang('Save')) . '</button>',
        ),
    ), array('class' => 'pg-report-head'));

    // The strip of ready reports over the report: those this screen's
    // summarize-by levels can give, the open one marked.
    $output_ready_strip = '';
    $ready_strip = pg_ready_report_strip('visitor_report', array_values(array_filter($summarize_by_options, function ($value) {
        return ($value !== '') && ($value !== '<optgroup>') && ($value !== '</optgroup>');
    })), ($ready_report !== null) ? $ready_report['key'] : '');

    if ($ready_strip) {
        foreach ($ready_strip as $ready_item) {
            $output_ready_strip .= '<a href="' . h($ready_item['url']) . '" class="pg-seg-item' . ($ready_item['current'] ? ' is-active" aria-current="page"' : '"') . '>' . h(lang($ready_item['title'])) . '</a>';
        }

        $output_ready_strip = '<nav class="pg-report-strip" aria-label="' . h(lang('Ready reports')) . '"><span class="pg-report-label" aria-hidden="true">' . h(lang('Ready reports')) . '</span><div class="pg-seg">' . $output_ready_strip . '</div></nav>';
    }
    
    // The dashboard's stylesheet (pg_dashboard_v2_style_url()) draws them.
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');

    // The figures and the chart over the table (includes/fn/report_view.php),
    // read from what the table prints: the Grand Total row's sums and the
    // first level's groups, still in the query's order (time for a date),
    // as the table sorts them by Order by only when it prints them.
    $report_view_level = ($number_of_summarize_bys >= 1) ? (string) $liveform->get_field_value('summarize_by_1') : '';
    $report_view_kind = pg_report_view_chart_kind($report_view_level);
    $report_view_names = array();
    $report_view_codes = array();
    $report_view_groups = $results;
    $report_view_label = (string) array_search($report_view_level, $summarize_by_options, true);

    if ($report_view_kind === 'line') {
        $report_view_levels = array();

        for ($level = 1; $level <= $number_of_summarize_bys; $level++) {
            $report_view_levels[] = (string) $liveform->get_field_value('summarize_by_' . $level);
        }

        // The line runs over the finest date level the report starts with, the
        // days without a visitor at zero up to today. The days before the
        // first one kept may only have been cleaned up, so none is added.
        list($report_view_groups, $report_view_names, $report_view_last) = pg_report_view_time_groups($results, $report_view_levels, 'update_summarize_by_name', array(0, isset($stop_timestamp) ? min($stop_timestamp, $report_now) : 0));
        $report_view_label = (string) array_search($report_view_last, $summarize_by_options, true);
    } elseif ($report_view_kind !== 'none') {
        if ($report_view_kind === 'map') {
            require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
        }

        foreach ($results as $report_view_key => $report_view_group) {
            $report_view_names[$report_view_key] = pg_report_view_country_name($report_view_level, update_summarize_by_name($report_view_group['name'], $report_view_level), pg_report_view_country_names());

            if ($report_view_kind === 'map') {
                $report_view_codes[$report_view_key] = pg_sales_map_country_code((string) $report_view_group['name']);
            }
        }
    }

    $report_view_grand = array('count' => $grand_count, 'page_views' => $grand_page_views, 'custom_form_submitted' => $grand_custom_form_submitted, 'order_completed' => $grand_order_completed, 'order_total' => $grand_order_total);

    $report_view = array(
        'figures' => pg_report_view_visitor_figures($report_view_grand, $output_order_cells, BASE_CURRENCY_SYMBOL),
        'chart' => ($grand_count > 0) ? pg_report_view_visitor_chart($report_view_kind, $report_view_groups, $report_view_names, $report_view_label, $report_view_codes) : null,
        'maps' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/maps/',
        'strings' => pg_report_view_strings(),
        'no_chart' => ($report_view_kind === 'none') && ($report_view_level !== ''),
    );

    print
    pg_page_shell(
        array(
            'title'=> lang('Visitor Report') . ': ' . h($output_visitor_report_name),
            'extra classes'=>'visitor pg-measure-report',
            'icon'=>'visitor', 
            'heading'=> lang('Visitor Report'),
            'heading_description' => lang('View or update this real-time visitor report.'),
            'head' => '<link rel="stylesheet" href="' . h(pg_dashboard_v2_style_url()) . '">',
            'cancel'=>array('enable'=>'true','url'=>'view_visitor_reports.php')
        ,
            'breadcrumb' => array(array('label' => lang('Overview'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/visitors.php'), array('label' => lang('Saved visitor reports'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_visitor_reports.php'), array('label' => $output_visitor_report_name)),
        )
    ) . '
<main id="content" class="container-fluid">
    ' . $output_edit_button . '
    ' . $output_ready_strip . '
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                <form name="form" id="edit_form" action="view_visitor_report.php" method="post">
                    ' . get_token_field() . '
                    ' . $liveform->output_field(array('type'=>'hidden', 'id'=>'last_filter_number', 'name'=>'last_filter_number', 'value'=>'0')) . '
                    ' . $output_hidden_id_field . '
                    <dialog class="drawer drawer-end" id="report_settings" aria-labelledby="report_settings_title"' . (($open_settings_at_load !== '') ? ' data-pg-open-at-load="' . $open_settings_at_load . '"' : '') . '>
                    <div class="drawer-header">
                        <h2 class="drawer-title pg-title-section" id="report_settings_title">' . h(lang('Report settings')) . '</h2>
                        <button type="button" class="pg-icon-button ms-auto" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                    </div>
                    <div class="drawer-body">
                            <section class="pg-report-section">
                                <h3 class="pg-report-section-title">' . h(lang('Visitor Report')) . '</h3>
                                <div class="form-field">
                                    <label for="name">' . h(lang('Visitor Report Name')) . '</label>
                                    ' . $liveform->output_field(array('type'=>'text', 'name'=>'name', 'id'=>'name', 'class'=>'form-control', 'maxlength'=>'100', 'required'=>'required')) . '
                                </div>
                                <div class="form-field">
                                    <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'name'=>'detail', 'id'=>'detail', 'value'=>'1', 'class'=>'no-bs')) . '</div>
                                    <label for="detail">' . h(lang('Show Detail (Include Visitor Session Information)')) . '</label>
                                </div>
                            </section>
                            <section class="pg-report-section">
                                <h3 class="pg-report-section-title">' . h(lang('Summarize by')) . ' <em>· ' . h(lang('up to three levels')) . '</em></h3>
                                <div class="pg-report-level">
                                    <span class="pg-report-level-n" aria-hidden="true">1</span>
                                    <label for="summarize_by_1" class="visually-hidden">' . lang('Summarize by') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'summarize_by_1', 'id'=>'summarize_by_1', 'class'=>'form-control', 'options'=>$summarize_by_options)) . '
                                    <label for="order_by_1" class="visually-hidden">' . lang('order by') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'order_by_1', 'id'=>'order_by_1', 'class'=>'form-control', 'options'=>$order_by_options)) . '
                                </div>
                                <div class="pg-report-level">
                                    <span class="pg-report-level-n" aria-hidden="true">2</span>
                                    <label for="summarize_by_2" class="visually-hidden">' . lang('and then by') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'summarize_by_2', 'id'=>'summarize_by_2', 'class'=>'form-control', 'options'=>$summarize_by_options)) . '
                                    <label for="order_by_2" class="visually-hidden">' . lang('order by') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'order_by_2', 'id'=>'order_by_2', 'class'=>'form-control', 'options'=>$order_by_options)) . '
                                </div>
                                <div class="pg-report-level">
                                    <span class="pg-report-level-n" aria-hidden="true">3</span>
                                    <label for="summarize_by_3" class="visually-hidden">' . lang('and finally by') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'summarize_by_3', 'id'=>'summarize_by_3', 'class'=>'form-control', 'options'=>$summarize_by_options)) . '
                                    <label for="order_by_3" class="visually-hidden">' . lang('order by') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'order_by_3', 'id'=>'order_by_3', 'class'=>'form-control', 'options'=>$order_by_options)) . '
                                </div>
                            </section>
                            <section class="pg-report-section">
                                <h3 class="pg-report-section-title">' . h(lang('Filters')) . '</h3>
                                    <script type="text/javascript" language="JavaScript 1.2">
                                        //We add new language data to translate object
                                        translate["contains"] = "' . lang('contains') . '";
                                        translate["does not contain"] = "' . lang('does not contain') . '";
                                        translate["is equal to"] = "' . lang('is equal to') . '";
                                        translate["is not equal to"] = "' . lang('is not equal to') . '";
                                        translate["is less than"] = "' . lang('is less than') . '";
                                        translate["is less than or equal to"] = "' . lang('is less than or equal to') . '";
                                        translate["is greater than"] = "' . lang('is greater than') . '";
                                        translate["is greater than or equal to"] = "' . lang('is greater than or equal to') . '";
                                        translate["Current Date"] = "' . lang('Current Date') . '";
                                        translate["Current Date & Time"] = "' . lang('Current Date & Time') . '";
                                        translate["Day(s) Ago"] = "' . lang('Day(s) Ago') . '";
                                        translate["Current Time"] = "' . lang('Current Time') . '";
                                        translate["Viewer"] = "' . lang('Viewer') . '";
                                        translate["Viewer\'s E-mail Address"] = "' . lang('Viewer\'s E-mail Address') . '";

                                        var last_filter_number = 0;
                                        var filters = new Array();
                                        ' . $output_filters_for_javascript . '
                                        var field_options = new Array();
                                        ' . $output_field_options_for_javascript . '
                                        window.onload = initialize_filters;
                                    </script>
                                    <table id="filter_table" class="chart_no_hover table">
                                        <thead>
                                            <tr>
                                                <th class="text-nowrap">' . lang('Field') . '</th>
                                                <th class="text-nowrap">' . lang('Operator') . '</th>
                                                <th class="text-nowrap">' . lang('Value') . '</th>
                                                <th class="text-nowrap">' . lang('Dynamic Value') . '</th>
                                                <th class="text-nowrap">&nbsp;</th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                    <button type="button" onclick="create_filter()" class="pg-button pg-button-ghost pg-button-sm pg-report-add"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add Filter')) . '</button>' . get_date_picker_format() . pg_fields_script() . '
                            </section>
                            <section class="pg-report-section">
                                <h3 class="pg-report-section-title">' . h(lang('How It Works')) . '</h3>
                                <ul class="pg-report-section-help">
                                    <li>' . h(lang('The report groups visits by up to three levels, each sorted on its own.')) . '</li>
                                    <li>' . h(lang('Only visits in the chosen date range that match every filter are counted.')) . '</li>
                                    <li>' . h(lang('With detail on, the report also lists each visit with its session information.')) . '</li>
                                    <li>' . h(lang('Save & Run saves the report and shows its results with the current data.')) . '</li>
                                </ul>
                            </section>
                    </div>
                    <div class="drawer-footer">
                        <button type="submit" id="submit_save" name="submit_save" value="Save &amp; Run" class="pg-button pg-button-fill">' . h(lang('Save & Run')) . '</button>
                        ' . $output_cancel_button . $output_delete_button . '
                    </div>
                    </dialog>
                </form>
                ' . $output_date_changer . '
                ' . (($summary_notice !== '') ? '<div class="alert theme-info small d-flex gap-3 align-items-start mt-0 mb-5"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><div>' . h($summary_notice) . '</div></div>' : '') . '
                <section class="pg-report-view" id="pg_report_view" aria-label="' . h(lang('Summary')) . '">
                    <div class="pg-report-view-figures"></div>
                    <div class="pg-report-view-chart"></div>
                    <script type="application/json" id="pg_report_view_data">' . (string) json_encode($report_view, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>
                </section>
                ' . pg_js_bundle_tags('assets/js/pg_dash.min.js') . pg_js_bundle_tags('assets/js/pg_report_view.min.js') . '
                <section class="pg-card pg-report-frame" aria-labelledby="pg_report_table_title">
                    <div class="pg-report-frame-head"><h3 class="pg-report-frame-title" id="pg_report_table_title">' . h($output_table_title) . '</h3><span class="pg-report-frame-note">' . $output_table_note . '</span></div>
                    <div class="pg-report-frame-body">
                        <table class="pg-report-table">
                            <thead>
                                <tr>
                                    ' . $output_summarize_by_heading . '
                                    ' . $output_report_detail_headers . '
                                    <th class="text-end text-nowrap">' . lang('Visitors') . '</th>
                                    <th class="text-end text-nowrap">' . lang('Visitors') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Page View') . '</th>
                                    <th class="text-end text-nowrap">' . lang('Page Views') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Custom Form Submitted') . ' %</th>
                                    ' . ($output_order_cells ? '
                                    <th class="text-end text-nowrap">' . lang('Order Created') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Order Retrieved') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Order Checked Out') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Order Completed') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Order Total') . '</th>
                                    <th class="text-end text-nowrap">' . lang('Order Total') . ' %</th>
                                    <th class="text-end text-nowrap">' . lang('Order amount per visitor') . '</th>
                                    ' : '') . '
                                </tr>
                            </thead>
                            <tbody>';

    // if there is at least one summarize by
    if ($number_of_summarize_bys >= 1) {
        // if an order by has been selected for summarize by 1
        if (get_order_by_sort_value($liveform->get_field_value('order_by_1'))) {
            // prepare temp array in order to sort array
            $temp = array();    
            
            foreach ($results as $result) {
                 $temp[] = $result[get_order_by_sort_value($liveform->get_field_value('order_by_1'))];
            }

            array_multisort($temp, SORT_DESC, $results);
        }
        
        foreach ($results as $summarize_by_1_result) {
            $summarize_by_1_name = pg_report_view_country_name($liveform->get_field_value('summarize_by_1'), update_summarize_by_name($summarize_by_1_result['name'], $liveform->get_field_value('summarize_by_1')), pg_report_view_country_names());
            
            // get percentages
            $count_percentage = ($grand_count > 0) ? $summarize_by_1_result['count'] / $grand_count * 100 : 0;
            $page_views_percentage = ($grand_page_views > 0) ? $summarize_by_1_result['page_views'] / $grand_page_views * 100 : 0;
            $custom_form_submitted_percentage = ($summarize_by_1_result['count'] > 0) ? $summarize_by_1_result['custom_form_submitted'] / $summarize_by_1_result['count'] * 100 : 0;
            $order_created_percentage = ($summarize_by_1_result['count'] > 0) ? $summarize_by_1_result['order_created'] / $summarize_by_1_result['count'] * 100 : 0;
            $order_retrieved_percentage = ($summarize_by_1_result['count'] > 0) ? $summarize_by_1_result['order_retrieved'] / $summarize_by_1_result['count'] * 100 : 0;
            $order_checked_out_percentage = ($summarize_by_1_result['count'] > 0) ? $summarize_by_1_result['order_checked_out'] / $summarize_by_1_result['count'] * 100 : 0;
            $order_completed_percentage = ($summarize_by_1_result['count'] > 0) ? $summarize_by_1_result['order_completed'] / $summarize_by_1_result['count'] * 100 : 0;
            $order_total_percentage = ($grand_order_total > 0) ? $summarize_by_1_result['order_total'] / $grand_order_total * 100 : 0;
            $average_order_total = ($summarize_by_1_result['count'] > 0) ? $summarize_by_1_result['order_total'] / $summarize_by_1_result['count'] : 0;
            
            print
                '<tr class="pg-report-l1">
                    <th scope="row" class="align-middle" colspan="' . $number_of_summarize_bys . '">' . nl2br(h($summarize_by_1_name)) . '</th>
                    ' . $output_report_detail_cells . '
                    <td class="align-middle text-end">' . pg_format_number($summarize_by_1_result['count'], 0) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($count_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . pg_format_number($summarize_by_1_result['page_views'], 0) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($custom_form_submitted_percentage, 2)))) . '</td>
                    ' . ($output_order_cells ? '
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_created_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_retrieved_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_checked_out_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_completed_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . prepare_amount($summarize_by_1_result['order_total'] / 100) . '</td>
                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                    <td class="align-middle text-end">' . prepare_amount($average_order_total / 100) . '</td>
                    ' : '') . '
                </tr>';
            
            // if there is at least 2 summarize bys
            if ($number_of_summarize_bys >= 2) {
                // if an order by has been selected for summarize by 2
                if (get_order_by_sort_value($liveform->get_field_value('order_by_2'))) {
                    // prepare temp array in order to sort array
                    $temp = array();    
                    
                    foreach ($summarize_by_1_result['results'] as $result) {
                         $temp[] = $result[get_order_by_sort_value($liveform->get_field_value('order_by_2'))];
                    }

                    array_multisort($temp, SORT_DESC, $summarize_by_1_result['results']);
                }
                
                foreach ($summarize_by_1_result['results'] as $summarize_by_2_result) {
                    $summarize_by_2_name = pg_report_view_country_name($liveform->get_field_value('summarize_by_2'), update_summarize_by_name($summarize_by_2_result['name'], $liveform->get_field_value('summarize_by_2')), pg_report_view_country_names());
                    
                    $colspan = $number_of_summarize_bys - 1;
                    
                    // get percentages
                    $count_percentage = ($summarize_by_1_result['count'] > 0) ? $summarize_by_2_result['count'] / $summarize_by_1_result['count'] * 100 : 0;
                    $page_views_percentage = ($summarize_by_1_result['page_views'] > 0) ? $summarize_by_2_result['page_views'] / $summarize_by_1_result['page_views'] * 100 : 0;
                    $custom_form_submitted_percentage = ($summarize_by_2_result['count'] > 0) ? $summarize_by_2_result['custom_form_submitted'] / $summarize_by_2_result['count'] * 100 : 0;
                    $order_created_percentage = ($summarize_by_2_result['count'] > 0) ? $summarize_by_2_result['order_created'] / $summarize_by_2_result['count'] * 100 : 0;
                    $order_retrieved_percentage = ($summarize_by_2_result['count'] > 0) ? $summarize_by_2_result['order_retrieved'] / $summarize_by_2_result['count'] * 100 : 0;
                    $order_checked_out_percentage = ($summarize_by_2_result['count'] > 0) ? $summarize_by_2_result['order_checked_out'] / $summarize_by_2_result['count'] * 100 : 0;
                    $order_completed_percentage = ($summarize_by_2_result['count'] > 0) ? $summarize_by_2_result['order_completed'] / $summarize_by_2_result['count'] * 100 : 0;
                    $order_total_percentage = ($summarize_by_1_result['order_total'] > 0) ? $summarize_by_2_result['order_total'] / $summarize_by_1_result['order_total'] * 100 : 0;
                    $average_order_total = ($summarize_by_2_result['count'] > 0) ? $summarize_by_2_result['order_total'] / $summarize_by_2_result['count'] : 0;
                    
                    print
                        '<tr class="pg-report-l2">
                            <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</td>
                            <th scope="row" class="align-middle" colspan="' . $colspan . '">' . nl2br(h($summarize_by_2_name)) . '</th>
                            ' . $output_report_detail_cells . '
                            <td class="align-middle text-end">' . pg_format_number($summarize_by_2_result['count'], 0) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($count_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . pg_format_number($summarize_by_2_result['page_views'], 0) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($custom_form_submitted_percentage, 2)))) . '</td>
                            ' . ($output_order_cells ? '
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_created_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_retrieved_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_checked_out_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_completed_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . prepare_amount($summarize_by_2_result['order_total'] / 100) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . prepare_amount($average_order_total / 100) . '</td>
                            ' : '') . '
                        </tr>';
                    
                    // if there are 3 summarize bys
                    if ($number_of_summarize_bys == 3) {
                        // if an order by has been selected for summarize by 3
                        if (get_order_by_sort_value($liveform->get_field_value('order_by_3'))) {
                            // prepare temp array in order to sort array
                            $temp = array();    
                            
                            foreach ($summarize_by_2_result['results'] as $result) {
                                 $temp[] = $result[get_order_by_sort_value($liveform->get_field_value('order_by_3'))];
                            }

                            array_multisort($temp, SORT_DESC, $summarize_by_2_result['results']);
                        }
                        
                        foreach ($summarize_by_2_result['results'] as $summarize_by_3_result) {
                            $summarize_by_3_name = pg_report_view_country_name($liveform->get_field_value('summarize_by_3'), update_summarize_by_name($summarize_by_3_result['name'], $liveform->get_field_value('summarize_by_3')), pg_report_view_country_names());

                            // get percentages
                            $count_percentage = ($summarize_by_2_result['count'] > 0) ? $summarize_by_3_result['count'] / $summarize_by_2_result['count'] * 100 : 0;
                            $page_views_percentage = ($summarize_by_2_result['page_views'] > 0) ? $summarize_by_3_result['page_views'] / $summarize_by_2_result['page_views'] * 100 : 0;
                            $custom_form_submitted_percentage = ($summarize_by_3_result['count'] > 0) ? $summarize_by_3_result['custom_form_submitted'] / $summarize_by_3_result['count'] * 100 : 0;
                            $order_created_percentage = ($summarize_by_3_result['count'] > 0) ? $summarize_by_3_result['order_created'] / $summarize_by_3_result['count'] * 100 : 0;
                            $order_retrieved_percentage = ($summarize_by_3_result['count'] > 0) ? $summarize_by_3_result['order_retrieved'] / $summarize_by_3_result['count'] * 100 : 0;
                            $order_checked_out_percentage = ($summarize_by_3_result['count'] > 0) ? $summarize_by_3_result['order_checked_out'] / $summarize_by_3_result['count'] * 100 : 0;
                            $order_completed_percentage = ($summarize_by_3_result['count'] > 0) ? $summarize_by_3_result['order_completed'] / $summarize_by_3_result['count'] * 100 : 0;
                            $order_total_percentage = ($summarize_by_2_result['order_total'] > 0) ? $summarize_by_3_result['order_total'] / $summarize_by_2_result['order_total'] * 100 : 0;
                            $average_order_total = ($summarize_by_3_result['count'] > 0) ? $summarize_by_3_result['order_total'] / $summarize_by_3_result['count'] : 0;
                            
                            print
                                '<tr class="pg-report-l3">
                                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</td>
                                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</td>
                                    <th scope="row" class="align-middle">' . nl2br(h($summarize_by_3_name)) . '</th>
                                    ' . $output_report_detail_cells . '
                                    <td class="align-middle text-end">' . pg_format_number($summarize_by_3_result['count'], 0) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($count_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . pg_format_number($summarize_by_3_result['page_views'], 0) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($custom_form_submitted_percentage, 2)))) . '</td>
                                    ' . ($output_order_cells ? '
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_created_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_retrieved_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_checked_out_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_completed_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . prepare_amount($summarize_by_3_result['order_total'] / 100) . '</td>
                                    <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                                    <td class="align-middle text-end">' . prepare_amount($average_order_total / 100) . '</td>
                                    ' : '') . '
                                </tr>';
                            
                            if ($liveform->get_field_value('detail') == 1) {
                                foreach ($summarize_by_3_result['visitors'] as $visitor) {
                                    // get percentages
                                    $page_views_percentage = ($summarize_by_3_result['page_views'] > 0) ? $visitor['page_views'] / $summarize_by_3_result['page_views'] * 100 : 0;
                                    $order_total_percentage = ($summarize_by_3_result['order_total'] > 0) ? $visitor['order_total'] / $summarize_by_3_result['order_total'] * 100 : 0;
                                    
                                    $output_custom_form_submitted = ($visitor['custom_form_submitted']) ? $output_yes_mark : '';
                                    $output_order_created = ($visitor['order_created']) ? $output_yes_mark : '';
                                    $output_order_retrieved = ($visitor['order_retrieved']) ? $output_yes_mark : '';
                                    $output_order_checked_out = ($visitor['order_checked_out']) ? $output_yes_mark : '';
                                    $output_order_completed = ($visitor['order_completed']) ? $output_yes_mark : '';
                                    
                                    $output_link_url = 'view_visitor.php?id=' . (int) $visitor['id'] . $query_string_visitor_report_id;
                                    
                                    print
                                        '<tr class="pg-report-detail">
                                            <td colspan="3">&nbsp;</td>
                                            <td class="align-middle"><a href="' . h($output_link_url) . '">' . h($visitor['id']) . '</a></td>
                                            <td class="align-middle text-nowrap">' . get_relative_time(array('timestamp' => $visitor['timestamp'])) . '</td>
                                            <td>&nbsp;</td>
                                            <td>&nbsp;</td>
                                            <td class="align-middle text-end">' . pg_format_number($visitor['page_views'], 0) . '</td>
                                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                                            <td class="align-middle text-end">' . $output_custom_form_submitted . '</td>
                                            ' . ($output_order_cells ? '
                                            <td class="align-middle text-end">' . $output_order_created . '</td>
                                            <td class="align-middle text-end">' . $output_order_retrieved . '</td>
                                            <td class="align-middle text-end">' . $output_order_checked_out . '</td>
                                            <td class="align-middle text-end">' . $output_order_completed . '</td>
                                            <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                                            <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                                            ' : '') . '
                                        </tr>';
                                }
                            }
                        }
                        
                    // else there are not 3 summarize bys
                    } else {
                        if ($liveform->get_field_value('detail') == 1) {
                            foreach ($summarize_by_2_result['visitors'] as $visitor) {
                                // get percentages
                                $page_views_percentage = ($summarize_by_2_result['page_views'] > 0) ? $visitor['page_views'] / $summarize_by_2_result['page_views'] * 100 : 0;
                                $order_total_percentage = ($summarize_by_2_result['order_total'] > 0) ? $visitor['order_total'] / $summarize_by_2_result['order_total'] * 100 : 0;
                                
                                $output_custom_form_submitted = ($visitor['custom_form_submitted']) ? $output_yes_mark : '';
                                $output_order_created = ($visitor['order_created']) ? $output_yes_mark : '';
                                $output_order_retrieved = ($visitor['order_retrieved']) ? $output_yes_mark : '';
                                $output_order_checked_out = ($visitor['order_checked_out']) ? $output_yes_mark : '';
                                $output_order_completed = ($visitor['order_completed']) ? $output_yes_mark : '';
                                
                                $output_link_url = 'view_visitor.php?id=' . (int) $visitor['id'] . $query_string_visitor_report_id;
                                
                                print
                                    '<tr class="pg-report-detail">
                                        <td colspan="2">&nbsp;</td>
                                        <td class="align-middle"><a href="' . h($output_link_url) . '">' . h($visitor['id']) . '</a></td>
                                        <td class="align-middle text-nowrap">' . get_relative_time(array('timestamp' => $visitor['timestamp'])) . '</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                        <td class="align-middle text-end">' . pg_format_number($visitor['page_views'], 0) . '</td>
                                        <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                                        <td class="align-middle text-end">' . $output_custom_form_submitted . '</td>
                                        ' . ($output_order_cells ? '
                                        <td class="align-middle text-end">' . $output_order_created . '</td>
                                        <td class="align-middle text-end">' . $output_order_retrieved . '</td>
                                        <td class="align-middle text-end">' . $output_order_checked_out . '</td>
                                        <td class="align-middle text-end">' . $output_order_completed . '</td>
                                        <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                                        <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                                        <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                                        ' : '') . '
                                    </tr>';
                            }
                        }
                    }
                }
                
            // else there is not at least 2 summarize bys
            } else {
                if ($liveform->get_field_value('detail') == 1) {
                    foreach ($summarize_by_1_result['visitors'] as $visitor) {
                        // get percentages
                        $page_views_percentage = ($summarize_by_1_result['page_views'] > 0) ? $visitor['page_views'] / $summarize_by_1_result['page_views'] * 100 : 0;
                        $order_total_percentage = ($summarize_by_1_result['order_total'] > 0) ? $visitor['order_total'] / $summarize_by_1_result['order_total'] * 100 : 0;
                        
                        $output_custom_form_submitted = ($visitor['custom_form_submitted']) ? $output_yes_mark : '';
                        $output_order_created = ($visitor['order_created']) ? $output_yes_mark : '';
                        $output_order_retrieved = ($visitor['order_retrieved']) ? $output_yes_mark : '';
                        $output_order_checked_out = ($visitor['order_checked_out']) ? $output_yes_mark : '';
                        $output_order_completed = ($visitor['order_completed']) ? $output_yes_mark : '';
                        
                        $output_link_url = 'view_visitor.php?id=' . (int) $visitor['id'] . $query_string_visitor_report_id;
                        
                        print
                            '<tr class="pg-report-detail">
                                <td>&nbsp;</td>
                                <td class="align-middle"><a href="' . h($output_link_url) . '">' . h($visitor['id']) . '</a></td>
                                <td class="align-middle text-nowrap">' . get_relative_time(array('timestamp' => $visitor['timestamp'])) . '</td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                                <td class="align-middle text-end">' . pg_format_number($visitor['page_views'], 0) . '</td>
                                <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                                <td class="align-middle text-end">' . $output_custom_form_submitted . '</td>
                                ' . ($output_order_cells ? '
                                <td class="align-middle text-end">' . $output_order_created . '</td>
                                <td class="align-middle text-end">' . $output_order_retrieved . '</td>
                                <td class="align-middle text-end">' . $output_order_checked_out . '</td>
                                <td class="align-middle text-end">' . $output_order_completed . '</td>
                                <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                                <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                                <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                                ' : '') . '
                            </tr>';
                    }
                }
            }
        }
        
    // else there is not at least 1 summarize by
    } else {
        if ($liveform->get_field_value('detail') == 1) {
            foreach ($visitors as $visitor) {
                // get percentages
                $page_views_percentage = ($grand_page_views > 0) ? $visitor['page_views'] / $grand_page_views * 100 : 0;
                $order_total_percentage = ($grand_order_total > 0) ? $visitor['order_total'] / $grand_order_total * 100 : 0;
                
                $output_custom_form_submitted = ($visitor['custom_form_submitted']) ? $output_yes_mark : '';
                $output_order_created = ($visitor['order_created']) ? $output_yes_mark : '';
                $output_order_retrieved = ($visitor['order_retrieved']) ? $output_yes_mark : '';
                $output_order_checked_out = ($visitor['order_checked_out']) ? $output_yes_mark : '';
                $output_order_completed = ($visitor['order_completed']) ? $output_yes_mark : '';
                
                $output_link_url = 'view_visitor.php?id=' . (int) $visitor['id'] . $query_string_visitor_report_id;
                
                print
                    '<tr class="pg-report-detail">
                        <td>&nbsp;</td>
                        <td><a href="' . h($output_link_url) . '">' . h($visitor['id']) . '</a></td>
                        <td class="align-middle text-nowrap">' . get_relative_time(array('timestamp' => $visitor['timestamp'])) . '</td>
                        <td>&nbsp;</td>
                        <td>&nbsp;</td>
                        <td class="align-middle text-end">' . pg_format_number($visitor['page_views'], 0) . '</td>
                        <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($page_views_percentage, 2)))) . '</td>
                        <td class="align-middle text-end">' . $output_custom_form_submitted . '</td>
                        ' . ($output_order_cells ? '
                        <td class="align-middle text-end">' . $output_order_created . '</td>
                        <td class="align-middle text-end">' . $output_order_retrieved . '</td>
                        <td class="align-middle text-end">' . $output_order_checked_out . '</td>
                        <td class="align-middle text-end">' . $output_order_completed . '</td>
                        <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                        <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($order_total_percentage, 2)))) . '</td>
                        <td class="align-middle text-end">' . prepare_amount($visitor['order_total'] / 100) . '</td>
                        ' : '') . '
                    </tr>';
            }
        }
    }
    
    // ── Export and detail pager ──────────────────────────────────────────
    //
    // The export links stand under every report with a visit; the pager
    // beside them only when the detail listing is on and runs to more than
    // one page. The totals above are unaffected by paging — they are
    // computed over every matching row — so this navigates the listing
    // without changing any figure on the screen.
    $output_detail_pager = '';

    if ($grand_count > 0) {

        $output_detail_count = '';
        $output_detail_nav = '';

        if ($detail_on && $detail_total > $detail_page_size) {

            $detail_pages = (int) ceil($detail_total / $detail_page_size);
            $detail_from  = $detail_offset + 1;
            $detail_to    = min($detail_offset + $detail_page_size, $detail_total);

            // Preserve everything already in the query string except the page
            // number, so date-range and report id survive paging.
            $pager_params = $_GET;
            unset($pager_params['detail_page']);
            $pager_base = 'view_visitor_report.php?' . (empty($pager_params) ? '' : http_build_query($pager_params) . '&') . 'detail_page=';

            // A span carries no aria-label, so a disabled arrow says its name in
            // visually-hidden text; the glyph is hidden either way.
            $pager_link = function ($page, $label, $name, $disabled) use ($pager_base) {
                $glyph = '<span aria-hidden="true">' . $label . '</span>';
                if ($disabled) {
                    return '<li class="page-item disabled"><span class="page-link">' . $glyph . '<span class="visually-hidden">' . h($name) . '</span></span></li>';
                }
                return '<li class="page-item"><a class="page-link" href="' . h($pager_base . (int) $page) . '" aria-label="' . h($name) . '">' . $glyph . '</a></li>';
            };

            $output_detail_count = h(lang(array(
                'string' => 'Showing {var:1} to {var:2} of {var:3} visitor{suffix:3}',
                'vars'   => array(pg_format_number($detail_from, 0), pg_format_number($detail_to, 0), pg_format_number($detail_total, 0)),
                'suffix' => array('', '', ($detail_total == 1 ? '' : 's')),
            )));

            $output_detail_nav =
                '<nav aria-label="' . h(lang('Pagination')) . '"><ul class="pagination pagination-sm mb-0">'
                    . $pager_link(1, '&laquo;', lang('First page'), $detail_page <= 1)
                    . $pager_link($detail_page - 1, '&lsaquo;', lang('Previous page'), $detail_page <= 1)
                    . '<li class="page-item disabled"><span class="page-link">'
                    . h(lang(array('string' => 'Page {var:1} of {var:2}', 'vars' => array(pg_format_number($detail_page, 0), pg_format_number($detail_pages, 0)))))
                    . '</span></li>'
                    . $pager_link($detail_page + 1, '&rsaquo;', lang('Next page'), $detail_page >= $detail_pages)
                    . $pager_link($detail_pages, '&raquo;', lang('Last page'), $detail_page >= $detail_pages)
                . '</ul></nav>';
        }

        $csv_params = $_GET;
        unset($csv_params['detail_page']);
        $csv_params['export'] = 'csv';
        $csv_url = 'view_visitor_report.php?' . http_build_query($csv_params);

        $output_detail_pager =
            '<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 px-5 py-3 border-top">
                <span class="fg-secondary small">' . $output_detail_count . '</span>
                <div class="d-flex flex-wrap align-items-center gap-3 row-gap-2">
                    <a class="pg-button pg-button-ghost pg-button-sm" href="' . h($csv_url) . '"><i class="bi bi-filetype-csv" aria-hidden="true"></i>' . h(lang('Export All to CSV')) . '</a>
                    ' . pg_list_excel_link($csv_url, 'pg-button pg-button-ghost pg-button-sm') . '
                    ' . $output_detail_nav . '
                </div>
            </div>';
    }

    $grand_custom_form_submitted_percentage = ($grand_count > 0) ? $grand_custom_form_submitted / $grand_count * 100 : 0;
    $grand_order_created_percentage = ($grand_count > 0) ? $grand_order_created / $grand_count * 100 : 0;
    $grand_order_retrieved_percentage = ($grand_count > 0) ? $grand_order_retrieved / $grand_count * 100 : 0;
    $grand_order_checked_out_percentage = ($grand_count > 0) ? $grand_order_checked_out / $grand_count * 100 : 0;
    $grand_order_completed_percentage = ($grand_count > 0) ? $grand_order_completed / $grand_count * 100 : 0;
    $grand_average_order_total = ($grand_count > 0) ? $grand_order_total / $grand_count : 0;
    
                    print
                        '<tr class="pg-report-total">
                            <th scope="row" class="align-middle" colspan="' . $number_of_summarize_bys . '">' . lang('Grand Total') . '</th>
                            ' . $output_report_detail_cells . '
                            <td class="align-middle text-end">' . pg_format_number($grand_count, 0) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number(pg_visitor_report_share($grand_count, $grand_count), 2)))) . '</td>
                            <td class="align-middle text-end">' . pg_format_number($grand_page_views, 0) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number(pg_visitor_report_share($grand_page_views, $grand_page_views), 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($grand_custom_form_submitted_percentage, 2)))) . '</td>
                            ' . ($output_order_cells ? '
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($grand_order_created_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($grand_order_retrieved_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($grand_order_checked_out_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number($grand_order_completed_percentage, 2)))) . '</td>
                            <td class="align-middle text-end">' . prepare_amount($grand_order_total / 100) . '</td>
                            <td class="align-middle text-end">' . h(lang(array('string' => '{var:1}%', 'vars' => pg_format_number(pg_visitor_report_share($grand_order_total, $grand_order_total), 2)))) . '</td>
                            <td class="align-middle text-end">' . prepare_amount($grand_average_order_total / 100) . '</td>
                            ' : '') . '
                        </tr>
                    </tbody>
                </table>
            </div>
            ' . $output_detail_pager . '
        </section>
    </div>
</div>
</main>
' .
        output_footer();
    
    $liveform->remove_form();
    
// else the form has been submitted, so process form
} else {
    validate_token_field();
    
    // Every field of this form is one value. A field sent as an array
    // (name[]=x, filter_1_field[]=x, last_filter_number[]=x) counts as not
    // given: it reached escape() and ended in an error page, and an array
    // filter count kept the filter loop running until the time limit.
    pg_request_single_values(array_keys($_GET + $_POST));

    $liveform->add_fields_to_session();
    
    // if the user selected to delete this visitor report, then delete it
    if ($liveform->get_field_value('submit_button') == 'Delete') {
        // get visitor report name for log
        $query = "SELECT name FROM visitor_reports WHERE id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $visitor_report_name = $row['name'];
        
        // delete visitor report
        $query = "DELETE FROM visitor_reports WHERE id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        
        // delete visitor report filters
        $query = "DELETE FROM visitor_report_filters WHERE visitor_report_id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        log_activity(lang(array('string'=>'visitor report ({var:1}) was deleted','vars'=>$visitor_report_name)), $_SESSION['sessionusername']);

        $liveform->remove_form();
        $liveform_view_visitor_reports = new liveform('view_visitor_reports');
        $liveform_view_visitor_reports->add_notice(lang('The visitor report has been deleted.'));
        // send user to view visitor reports screen
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_visitor_reports.php');
        exit();
        
    // else the user did not choose to delete the visitor report
    } else {
        $liveform->validate_required_field('name', lang('Name is required.'));
        
        // if there is an error, forward user back to previous screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_visitor_report.php' . $query_string_id);
            exit();
        }
        
        // A level the table's columns do not list would be stored as none.
        pg_report_levels_mark_refused($liveform, 'visitor_reports', 'get_summarize_by_column');

        // A filter with no known field would be stored and stop the report
        // from opening; an unreadable date or a day count that is not a whole
        // number would be stored as a filter that passes every visit (or
        // counts from today). The form goes back with the error.
        for ($i = 1; $i <= $liveform->get_field_value('last_filter_number'); $i++) {
            if ($liveform->get_field_value('filter_' . $i . '_operator') == '') {
                continue;
            }

            if (pg_visitor_report_filter_column($liveform->get_field_value('filter_' . $i . '_field')) === '') {
                $liveform->mark_error('filter_' . $i . '_field', lang('Please select a field for each filter.'));
                continue;
            }

            if ($liveform->get_field_value('filter_' . $i . '_field') != 'date') {
                continue;
            }

            $filter_value = $liveform->get_field_value('filter_' . $i . '_value');

            if ($filter_value != '') {
                if (pg_date_input_iso($filter_value) === '') {
                    $liveform->mark_error('filter_' . $i . '_value', lang('Please enter a valid date.'));
                }
            } elseif (($liveform->get_field_value('filter_' . $i . '_dynamic_value') == 'days ago')
                && !pg_visitor_report_days_ago_valid($liveform->get_field_value('filter_' . $i . '_dynamic_value_attribute'))) {
                $liveform->mark_error('filter_' . $i . '_dynamic_value_attribute', lang('Day(s) ago must be a whole number of 0 or more.'));
            }
        }

        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_visitor_report.php' . $query_string_id);
            exit();
        }

        // check to see if name is already in use
        $query =
            "SELECT id
            FROM visitor_reports
            WHERE
                (name = ?)
                AND (id != ?)";
        $result = db_q($query, array((string) $liveform->get_field_value('name'), (string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        
        // if name is already in use, prepare error and forward user back to previous screen
        if (mysqli_num_rows($result) > 0) {
            $liveform->mark_error('name', lang('The name that you entered is already in use, so please enter a different name.'));
            
            // forward user to previous screen
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_visitor_report.php' . $query_string_id);
            exit();
        }
        
        // if the user is creating a new visitor report, then create visitor report record
        if ($liveform->field_in_session('id') == false) {
            $query =
                "INSERT INTO visitor_reports (
                    name,
                    detail,
                    summarize_by_1,
                    order_by_1,
                    summarize_by_2,
                    order_by_2,
                    summarize_by_3,
                    order_by_3,
                    created_user_id,
                    created_timestamp,
                    last_modified_user_id,
                    last_modified_timestamp)
                VALUES (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    UNIX_TIMESTAMP(),
                    ?,
                    UNIX_TIMESTAMP())";
            $result = db_q($query, array((string) $liveform->get_field_value('name'), (string) $liveform->get_field_value('detail'), (string) $liveform->get_field_value('summarize_by_1'), (string) $liveform->get_field_value('order_by_1'), (string) $liveform->get_field_value('summarize_by_2'), (string) $liveform->get_field_value('order_by_2'), (string) $liveform->get_field_value('summarize_by_3'), (string) $liveform->get_field_value('order_by_3'), (string) $user['id'], (string) $user['id'])) or output_error('Query failed.');
            
            $id = mysqli_insert_id(db::$con);
            $query_string_id = '?id=' . $id;
            
        // else the user is updating an existing visitor report, so update visitor report record
        } else {
            $query =
                "UPDATE visitor_reports
                SET
                    name = ?,
                    detail = ?,
                    summarize_by_1 = ?,
                    order_by_1 = ?,
                    summarize_by_2 = ?,
                    order_by_2 = ?,
                    summarize_by_3 = ?,
                    order_by_3 = ?,
                    last_modified_user_id = ?,
                    last_modified_timestamp = UNIX_TIMESTAMP()
                WHERE id = ?";
            $result = db_q($query, array((string) $liveform->get_field_value('name'), (string) $liveform->get_field_value('detail'), (string) $liveform->get_field_value('summarize_by_1'), (string) $liveform->get_field_value('order_by_1'), (string) $liveform->get_field_value('summarize_by_2'), (string) $liveform->get_field_value('order_by_2'), (string) $liveform->get_field_value('summarize_by_3'), (string) $liveform->get_field_value('order_by_3'), (string) $user['id'], (string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        }
        
        $date_filter_exists = false;
        
        $filter_rows = array();

        // loop through all filters in order to collect the rows to store
        for ($i = 1; $i <= $liveform->get_field_value('last_filter_number'); $i++) {
            // if filter exists and an operator was selected for this filter, then store it
            if ($liveform->get_field_value('filter_' . $i . '_operator') != '') {
                // get field type
                $field_type = '';
                
                // if the field for this filter is date, then set type to date
                if ($liveform->get_field_value('filter_' . $i . '_field') == 'date') {
                    $field_type = 'date';
                    $date_filter_exists = true;
                }
                
                // if user entered a value, clear dynamic value, in order to prevent user from using two values
                if ($liveform->get_field_value('filter_' . $i . '_value') != '') {
                    $dynamic_value = '';
                    $dynamic_value_attribute = '';
                } else {
                    $dynamic_value = $liveform->get_field_value('filter_' . $i . '_dynamic_value');
                    
                    // if days ago was selected for dynamic value, then set dynamic value attribute
                    if ($dynamic_value == 'days ago') {
                        $dynamic_value_attribute = $liveform->get_field_value('filter_' . $i . '_dynamic_value_attribute');
                    } else {
                        $dynamic_value_attribute = '';
                    }
                }
                
                $filter_value = $liveform->get_field_value('filter_' . $i . '_value');

                // A date is stored as YYYY-MM-DD, whichever form it was typed in.
                if ($field_type == 'date') {
                    $filter_value = pg_date_input_iso($filter_value);
                } else {
                    $filter_value = prepare_form_data_for_input($filter_value, $field_type);
                }

                $filter_rows[] = array(
                    'field' => (string) $liveform->get_field_value('filter_' . $i . '_field'),
                    'operator' => (string) $liveform->get_field_value('filter_' . $i . '_operator'),
                    'value' => (string) $filter_value,
                    'dynamic_value' => (string) $dynamic_value,
                    'dynamic_value_attribute' => (string) (int) $dynamic_value_attribute);
            }
        }

        // The new filters go in before the old ones go: a report without its
        // filters counts everything. A new report the database refused them for
        // is not kept. A stored report keeps its filters when the form came
        // without them; one that says there are none empties them.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');

        if (!isset($_POST['last_filter_number']) && $liveform->field_in_session('id')) {
            $date_filter_exists = (db_value("SELECT COUNT(*) FROM visitor_report_filters WHERE (visitor_report_id = '" . (int) $id . "') AND (field = 'date')") > 0);
        } elseif (!pg_list_rows_replace('visitor_report_filters', 'visitor_report_id', $id, $filter_rows)) {
            if ($liveform->field_in_session('id') == false) {
                db_q("DELETE FROM visitor_reports WHERE id = ?", array((string) $id));
            }

            output_error('Query failed.');
        }
        
        $date_filter_message = '';
        
        // if there is a date filter, then prepare message
        if ($date_filter_exists == true) {
            $date_filter_message = lang(' Date browsing has been disabled because there is a date filter in this report.');
        }
        
        // if the user is creating a new visitor report, then log activity, remove form, and add notice in a certain way
        if ($liveform->field_in_session('id') == false) {
            log_activity(lang(array('string' => 'visitor report ({var:1}) was created', 'vars' => array($liveform->get_field_value('name')))), $_SESSION['sessionusername']);
            $liveform->remove_form();
            $liveform->add_notice(lang('The visitor report has been created, and the results appear below.') . $date_filter_message);
            
        // else the user is updating an existing visitor report, so log activity, remove form, and add notice in a certain way
        } else {
            log_activity(lang(array('string'=>'visitor report ({var:1}) was modified','vars'=>$liveform->get_field_value('name'))), $_SESSION['sessionusername']);
            $liveform->remove_form();
            $liveform->add_notice(lang('The visitor report has been saved, and the results appear below.') . $date_filter_message);
        }
        
        // send user back to visitor report
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_visitor_report.php' . $query_string_id);
        exit();
    }
}

// $from and $to bound the visits the query reads: the year, month and day
// are taken in the site's own time over that window (pg_site_time_sql()).
// They are optional only because static analysis checks view_order_report.php's
// function of the same name against this signature; without them the
// session's offset is used.
function get_summarize_by_column($summarize_by, $from = null, $to = null)
{
    switch ($summarize_by) {
        case 'year': return pg_site_time_sql('visitors.start_timestamp', '%Y', $from, $to);
        case 'month': return pg_site_time_sql('visitors.start_timestamp', '%m', $from, $to);
        case 'day': return pg_site_time_sql('visitors.start_timestamp', '%d', $from, $to);
        case 'site_search_terms': return 'visitors.site_search_terms';
        case 'currency_code': return 'visitors.currency_code';
        case 'device': return pg_schema_has('visitors', 'user_agent') ? pg_visitor_device_sql(pg_visitor_text_sql('user_agent')) : "''";
        case 'http_referer': return pg_visitor_text_sql('http_referer');
        case 'referring_host_name': return 'visitors.referring_host_name';
        case 'referring_search_engine': return 'visitors.referring_search_engine';
        case 'referring_search_terms': return 'visitors.referring_search_terms';
        case 'pay_per_click_organic': return pg_visitor_report_channel_sql(false);
        case 'first_visit': return 'visitors.first_visit';
        case 'landing_page_name': return 'visitors.landing_page_name';
        case 'tracking_code': return 'visitors.tracking_code';
        case 'affiliate_code': return 'visitors.affiliate_code';

        case 'utm_source': return 'visitors.utm_source';
        case 'utm_medium': return 'visitors.utm_medium';
        case 'utm_campaign': return 'visitors.utm_campaign';
        case 'utm_term': return 'visitors.utm_term';
        case 'utm_content': return 'visitors.utm_content';

        case 'page_views': return 'visitors.page_views';
        case 'custom_form_submitted': return 'visitors.custom_form_submitted';
        case 'custom_form_name': return 'visitors.custom_form_name';
        case 'order_created': return 'visitors.order_created';
        case 'order_retrieved': return 'visitors.order_retrieved';
        case 'order_checked_out': return 'visitors.order_checked_out';
        case 'order_completed': return 'visitors.order_completed';
        case 'city': return 'visitors.city';
        case 'state': return 'visitors.state';
        case 'zip_code': return 'visitors.zip_code';
        case 'country': return 'visitors.country';
    }
}

function update_summarize_by_name($summarize_by_name, $summarize_by) {
    switch ($summarize_by) {
        case 'device':
            $devices = array('desktop' => lang('Desktop'), 'mobile' => lang('Mobile'), 'tablet' => lang('Tablet'));
            if (isset($devices[$summarize_by_name])) {
                $summarize_by_name = $devices[$summarize_by_name];
            }
            break;


        case 'month':
            $summarize_by_name = get_month_name_from_number($summarize_by_name);
            break;

        // The grouping's SQL returns these two English literals.
        case 'pay_per_click_organic':
            if ($summarize_by_name == 'Pay Per Click') {
                $summarize_by_name = lang('Pay Per Click');
            } elseif ($summarize_by_name == 'Organic') {
                $summarize_by_name = lang('Organic');
            }
            break;
            
        case 'site_search_terms':
            $summarize_by_name = str_replace('|', ",\n", $summarize_by_name);
            break;
            
        case 'first_visit':
            if ($summarize_by_name == 1) {
                $summarize_by_name = lang('First Visit');
            } else {
                $summarize_by_name = lang('Return Visit');
            }
            break;
            
        case 'custom_form_submitted':
            if ($summarize_by_name == 1) {
                $summarize_by_name = lang('Form submitted');
            } else {
                $summarize_by_name = lang('Form not submitted');
            }
            break;
            
        case 'order_created':
            if ($summarize_by_name == 1) {
                $summarize_by_name = lang('Order created');
            } else {
                $summarize_by_name = lang('Order not created');
            }
            break;
        
        case 'order_retrieved':
            if ($summarize_by_name == 1) {
                $summarize_by_name = lang('Order retrieved');
            } else {
                $summarize_by_name = lang('Order not retrieved');
            }
            break;
        
        case 'order_checked_out':
            if ($summarize_by_name == 1) {
                $summarize_by_name = lang('Order checked out');
            } else {
                $summarize_by_name = lang('Order not checked out');
            }
            break;
        
        case 'order_completed':
            if ($summarize_by_name == 1) {
                $summarize_by_name = lang('Order completed');
            } else {
                $summarize_by_name = lang('Order not completed');
            }
            break;
            
        case 'currency_code':
            // if the currency is known then output currency
            if ($summarize_by_name != '') {
                $summarize_by_name = pg_currency_name_and_code(get_currency_name_from_code($summarize_by_name), $summarize_by_name);
                
            // else the currency is not known so output placeholder
            } else {
                $summarize_by_name = '[' . lang('Not Specified') . ']';
            }
            break;
    }
    
    if ($summarize_by_name == '') {
        $summarize_by_name = '[' . lang('Not Specified') . ']';
    }
    
    return $summarize_by_name;
}

function get_order_by_sort_value($order_by)
{
    switch ($order_by) {
        case 'alphabet': return '';
        case 'number of visitors': return 'count';
        case 'number of page views': return 'page_views';
        case 'order total': return 'order_total';
    }
}