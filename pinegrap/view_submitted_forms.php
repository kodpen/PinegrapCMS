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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_link_search.php');

// A value changed in place on the list (pg_list_edit_request() in
// includes/fn/output.php), answered in JSON before the screen is drawn.
// The rights are the list's (validate_forms_access(): a manager or above, or
// a user who manages forms); the form's folder is checked in
// pg_submitted_form_quick_update().
if (pg_list_edit_requested()) {
    $edit = pg_list_edit_request(pg_submitted_form_quick_edit_columns(), function ($user) {
        return ((int) $user['role'] < 3) || (($user['manage_forms'] ?? false) == true);
    });

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_meanwhile.php');
    $stored_editor = db_value("SELECT user.user_username FROM forms INNER JOIN user ON user.user_id = forms.form_editor_user_id WHERE forms.id = '" . (int) $edit['id'] . "'");

    $saved = pg_submitted_form_quick_update($edit['user'], $edit['id'], $edit['field'], $edit['value'], $_GET['list_tab'] ?? '');

    // Said beside the saved cell: a form editor somebody gave since the list
    // was drawn has just been replaced.
    $replaced_notice = ($saved['ok'] ?? false) ? pg_submitted_form_quick_replaced_notice($edit['field'], $edit['was'], (string) $stored_editor, (string) ($saved['value'] ?? '')) : '';

    if ($replaced_notice !== '') {
        $saved['notice'] = $replaced_notice;
    }

    pg_list_edit_reply($saved, ($saved['ok'] ?? false) ? 200 : (((($saved['code'] ?? '') === 'denied')) ? 403 : 422));
}

$user = validate_user();
validate_forms_access($user);

$liveform = new liveform('view_submitted_forms');

// "Form Editor" and "Status" of the list's selection bar: the value picked in
// their dialog is written to every selected record as its single change is.
// Answered before anything below runs, so nothing of it is kept as a filter
// of the list.
if (isset($_POST['bulk_field'])) {
    validate_token_field();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');

    $bulk_list_url = URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php';

    // The filters the page was drawn with: a whole-list selection is read by
    // them, not by a filter picked in another tab since.
    $bulk_tab_state = pg_list_tab_state('view_submitted_forms', pg_list_tab_posted($_POST['selection'] ?? '', $_POST['list_params'] ?? ''));

    if ($bulk_tab_state === null) {
        $liveform->mark_error('list_tab', lang('The filters of this list are no longer known, so nothing was changed. Check the list and try again.'));
        header('Location: ' . $bulk_list_url);
        exit;
    }

    $_SESSION['software']['forms']['view_submitted_forms'] = $bulk_tab_state;

    $bulk_change = pg_submitted_form_bulk_change($_POST);

    // A username nobody has is said once, not for every record.
    if (($bulk_change['error'] === '') && ($bulk_change['field'] === 'form_editor') && ($bulk_change['value'] !== '')
        && (pg_submitted_form_quick_editor($bulk_change['value']) === null)) {
        $bulk_change['error'] = lang('Please enter a valid username for the form editor.');
    }

    if ($bulk_change['error'] !== '') {
        $liveform->add_error(h($bulk_change['error']));
        header('Location: ' . $bulk_list_url);
        exit;
    }

    $bulk_ids = pg_submitted_form_list_selected_ids($user, $_POST['selection'] ?? '');

    if ($bulk_ids === false) {
        output_error(lang('Query failed.'));
    }

    if ($bulk_ids === null) {
        output_error(lang('Too many forms are selected. Select fewer forms and try again.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    $bulk_gone = pg_bulk_result_gone_count($_POST['selection'] ?? '', $bulk_ids);

    if (!$bulk_ids && ($bulk_gone === 0)) {
        $liveform->add_error(h(lang('No form was changed because none were selected.')));
        header('Location: ' . $bulk_list_url);
        exit;
    }

    $bulk_texts = pg_submitted_form_bulk_texts(pg_submitted_form_bulk_apply($user, $bulk_ids, $bulk_change['field'], $bulk_change['value']), $bulk_gone);

    if ($bulk_texts['notice'] !== '') {
        $liveform->add_notice(h($bulk_texts['notice']));
    }

    pg_bulk_result_errors($liveform, $bulk_texts['errors']);

    foreach ($bulk_texts['warnings'] as $bulk_warning) {
        $liveform->add_warning(h($bulk_warning));
    }

    header('Location: ' . $bulk_list_url);
    exit;
}

// These are only ever appended to further below, so they have to start out empty.
$output = '';

// The filter is carried through the paging links and the advanced filters form.
// One sent as an array (?filter[]=x) counts as not given: it ended in an error
// page.
$filter = (isset($_REQUEST['filter']) && is_string($_REQUEST['filter'])) ? $_REQUEST['filter'] : '';

// The filters the page was drawn with (includes/fn/list_tab.php): its links,
// forms and actions go on from them, whatever another tab picked since.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');
$list_tab_state = pg_list_tab_state('view_submitted_forms', $_REQUEST['list_tab'] ?? '');

if ($list_tab_state !== null) {
    $_SESSION['software']['forms']['view_submitted_forms'] = $list_tab_state;
}

// store all values collected in request to session
foreach ($_REQUEST as $key => $value) {
    // The toggle is left to pg_submitted_form_list_advanced_toggle() below.
    if ($key === 'advanced_filters') {
        continue;
    }

    // The Summary tab and its cards are states of the address, not filters.
    if (($key === 'view') || ($key === 'summary') || ($key === 'count') || ($key === 'list_tab')) {
        continue;
    }

    // if the value is a string or this is the custom forms array then add it to the session
    // we have to do this check because cookie arrays are sometimes included in the $_REQUEST array,
    // for certain php.ini settings
    if (
        (is_string($value) == TRUE)
        || ($key == 'custom_forms')
    ) {
        // if the value is a string, then trim it
        if (is_string($value) == TRUE) {
            $value = trim($value);
        }

        $_SESSION['software']['forms']['view_submitted_forms'][$key] = $value;
    }
}

// The advanced filters turned on or off from the query string, before the
// defaults below, so the checked custom forms start out from the form picked
// meanwhile (pg_submitted_form_list_advanced_toggle()).
$_SESSION['software']['forms']['view_submitted_forms'] = pg_submitted_form_list_advanced_toggle(
    (array) ($_SESSION['software']['forms']['view_submitted_forms'] ?? array()),
    (isset($_REQUEST['advanced_filters']) && is_string($_REQUEST['advanced_filters'])) ? $_REQUEST['advanced_filters'] : null,
    isset($_REQUEST['custom_forms'])
);

// The list's filters, its folder rule and its rows are shared with the list
// table driver's rows action (includes/fn/submitted_form_list.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

// The custom forms, then the forms whose page is gone or no longer a form
// page (their rows are on the list too), each with its number of forms.
$filter_forms = pg_submitted_form_list_filter_forms($user);
$custom_forms = $filter_forms['forms'];
$form_counts = $filter_forms['counts'];
pg_submitted_form_list_defaults($custom_forms, $_REQUEST);
$list_tab = pg_list_tab_keep('view_submitted_forms', $_SESSION['software']['forms']['view_submitted_forms']);
$list_filter = pg_submitted_form_list_filter($user);
$sort_columns = $list_filter['sort_columns'];
$sort_default = $list_filter['sort_default'];
$sort_levels = $list_filter['sort_levels'];
$date_type_column = $list_filter['date_type_column'];

// The "Summary" tab (?view=summary): a state of the address, never kept in
// the session, offered while the list is narrowed to one form or to the
// pages of one form name (pg_submitted_form_list_summary_pages()).
$summary_state = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
$summary_narrowed = pg_submitted_form_list_narrowed_forms($summary_state);
$summary_page_ids = array();

if ($summary_narrowed) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
    $summary_page_ids = pg_submitted_form_list_summary_pages(
        $summary_narrowed,
        pg_submitted_form_list_groups($custom_forms),
        pg_submitted_form_list_page_pick($summary_state),
        pg_form_content_page_ids($summary_narrowed)
    );
}

$summary_view = $summary_page_ids && (($_GET['view'] ?? '') === 'summary');

// The Summary tab's cards, asked by the tab once it is open, so the list
// never waits for them.
if (($_GET['summary'] ?? '') === 'cards') {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');

    if (!$summary_page_ids) {
        http_response_code(404);
        exit;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');

    $summary_filter = pg_submitted_form_list_attendees($list_filter, $summary_state);

    echo ($summary_filter['left_out'] ? '<p class="pg-text-meta mb-2">' . h(lang('Records of cancelled orders and given back tickets are not counted.')) . '</p>' : '')
        . pg_form_summary_cards_html(
        pg_form_summary($user, $summary_page_ids, array('filter' => $summary_filter, 'sums' => pg_form_summary_sums($_GET['count'] ?? ''))),
        pg_list_period_heading($summary_state),
        'view_submitted_forms.php',
        pg_form_summary_incomplete_only($summary_state)
    );
    exit;
}

// What every link of the toolbar carries on the Summary tab, so a filter
// or a period changed there keeps it open.
$summary_count = '';

if ($summary_view) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');
    $summary_count = pg_form_summary_sums_text(pg_form_summary_sums($_GET['count'] ?? ''));
}

$summary_query = ($summary_view ? '&view=summary' : '') . (($summary_count !== '') ? '&count=' . $summary_count : '') . '&list_tab=' . urlencode($list_tab);

// find the oldest date type timestamp (this will be used later in a couple of places)
$query = "SELECT MIN($date_type_column) FROM forms";
$result = mysqli_query(db::$con, $query) or output_error('Query failed.');
$row = mysqli_fetch_row($result);
$oldest_timestamp = $row[0];

$decrease_year['start_month'] = '01';
$decrease_year['start_day'] = '01';
$decrease_year['start_year'] = ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '') - 1;
$decrease_year['stop_month'] = '12';
$decrease_year['stop_day'] = '31';
$decrease_year['stop_year'] = ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '') - 1;

$current_year['start_month'] = '01';
$current_year['start_day'] = '01';
$current_year['start_year'] = date('Y');
$current_year['stop_month'] = '12';
$current_year['stop_day'] = '31';
$current_year['stop_year'] = date('Y');

$increase_year['start_month'] = '01';
$increase_year['start_day'] = '01';
$increase_year['start_year'] = ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '') + 1;
$increase_year['stop_month'] = '12';
$increase_year['stop_day'] = '31';
$increase_year['stop_year'] = ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '') + 1;

// The arrows of the month unit step from the last month on screen
// (pg_list_period_month_steps()).
$month_steps = pg_list_period_month_steps($_SESSION['software']['forms']['view_submitted_forms'] ?? array());
$decrease_month = $month_steps['previous'];

$current_month['new_month'] = date('m');
$current_month['new_year'] = date('Y');
$current_month['start_month'] = $current_month['new_month'];
$current_month['start_day'] = '01';
$current_month['start_year'] = $current_month['new_year'];
$current_month['stop_month'] = $current_month['new_month'];
$current_month['stop_day'] = date('t');
$current_month['stop_year'] = $current_month['new_year'];

$increase_month = $month_steps['next'];

// The week starts on the panel language's first day (Monday in Turkish).
$week_steps = pg_list_period_week_steps($_SESSION['software']['forms']['view_submitted_forms'] ?? array());
$decrease_week = $week_steps['previous'];
$current_week = $week_steps['current'];
$increase_week = $week_steps['next'];

$decrease_day['new_time'] = mktime(0, 0, 0, ($_SESSION['software']['forms']['view_submitted_forms']['start_month'] ?? ''), ($_SESSION['software']['forms']['view_submitted_forms']['start_day'] ?? '') - 1, ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? ''));
$decrease_day['new_month'] = date('m', $decrease_day['new_time']);
$decrease_day['new_day'] = date('d', $decrease_day['new_time']);
$decrease_day['new_year'] = date('Y', $decrease_day['new_time']);
$decrease_day['start_month'] = $decrease_day['new_month'];
$decrease_day['start_day'] = $decrease_day['new_day'];
$decrease_day['start_year'] = $decrease_day['new_year'];
$decrease_day['stop_month'] = $decrease_day['new_month'];
$decrease_day['stop_day'] = $decrease_day['new_day'];
$decrease_day['stop_year'] = $decrease_day['new_year'];

$current_day['new_month'] = date('m');
$current_day['new_day'] = date('d');
$current_day['new_year'] = date('Y');
$current_day['start_month'] = $current_day['new_month'];
$current_day['start_day'] = $current_day['new_day'];
$current_day['start_year'] = $current_day['new_year'];
$current_day['stop_month'] = $current_day['new_month'];
$current_day['stop_day'] = $current_day['new_day'];
$current_day['stop_year'] = $current_day['new_year'];

$increase_day['new_time'] = mktime(0, 0, 0, ($_SESSION['software']['forms']['view_submitted_forms']['start_month'] ?? ''), ($_SESSION['software']['forms']['view_submitted_forms']['start_day'] ?? '') + 1, ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? ''));
$increase_day['new_month'] = date('m', $increase_day['new_time']);
$increase_day['new_day'] = date('d', $increase_day['new_time']);
$increase_day['new_year'] = date('Y', $increase_day['new_time']);
$increase_day['start_month'] = $increase_day['new_month'];
$increase_day['start_day'] = $increase_day['new_day'];
$increase_day['start_year'] = $increase_day['new_year'];
$increase_day['stop_month'] = $increase_day['new_month'];
$increase_day['stop_day'] = $increase_day['new_day'];
$increase_day['stop_year'] = $increase_day['new_year'];

// The range on screen, in the site's date order.
$output_date_range_time = h(pg_list_period_heading($_SESSION['software']['forms']['view_submitted_forms'] ?? array()));

// if user requested to export forms, export forms
if ((($_GET['submit_data'] ?? '') == 'Export Forms') || pg_list_excel_asked()) {
    // The pages the list holds: one form, or the pages of a form name (the
    // Page filter narrows them to one), whose fields are matched by name.
    $export_state = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
    $export_page_ids = (pg_submitted_form_list_page_pick($export_state) !== '')
        ? array(pg_submitted_form_list_page_pick($export_state))
        : (array) pg_submitted_form_list_narrowed_forms($export_state);
    $custom_form_page_id = (string) ($export_page_ids[0] ?? '');
    $export_filter = pg_submitted_form_list_attendees($list_filter, $export_state);

    // check if custom form is a quiz
    $query =
        "SELECT quiz
        FROM custom_form_pages
        WHERE page_id = ?";
    $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    // An export with no form chosen has no form row, and so no quiz column.
    $quiz = $row['quiz'] ?? '';

    // The form's field columns, read once: every row below prints its values
    // in this order, so a value can never land under another field's heading
    // (fields of equal sort order, such as a signature row a designer save
    // keeps beside the renumbered fields, came back in another order).
    $export_fields = pg_submitted_form_export_fields($export_page_ids);

    // It answers a failed read with no fields, which would leave every
    // answer out of the file.
    if (mysqli_errno(db::$con) !== 0) {
        pg_db_failed();
    }

    pg_list_excel_capture(pg_submitted_form_export_types($quiz == 1, $export_fields), lang('Forms'));
    pg_export_hold_start();

    echo "\xEF\xBB\xBF";

    // The import recognises these leading columns (pg_submitted_form_import_fixed_columns()).
    $headings = pg_submitted_form_export_columns();

    // if custom form is a quiz, then include quiz score column
    if ($quiz == 1) {
        $headings[] = 'quiz_score';
    }

    foreach ($export_fields as $export_field) {
        $headings[] = $export_field['name'];
    }

    // Written as the import reads it: a cell ending in a backslash does not
    // take the next one into itself.
    print pg_csv_export_line($headings, array());

    // get all forms that match filters (the folder rule is part of them)
    $query =
        "SELECT
            forms.id,
            custom_form_pages.form_name,
            forms.quiz_score,
            forms.reference_code,
            forms.complete,
            forms.address_name,
            forms.tracking_code,
            forms.affiliate_code,
            forms.http_referer,
            INET_NTOA(forms.ip_address) AS ip_address,
            forms.submitted_timestamp,
            forms.last_modified_timestamp,
            contacts.member_id,
            form_editor_user.user_username as form_editor
        " . $export_filter['from'] . "
        " . $export_filter['where'] . "
        ORDER BY " . $export_filter['order_by'];
    $result = db_q($query, $export_filter['params']) or output_error('Query failed.');

    $forms = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $forms[] = $row;
    }

    $number_of_forms = 0;

    foreach ($forms as $form) {
        $ip_address = $form['ip_address'];
        
        // If the IP address is 0.0.0.0, then we don't know the IP address, so set the value to empty string.
        if ($ip_address == '0.0.0.0') {
            $ip_address = '';
        }

        // Guarded against formulas: the text cells, by their place below.
        $cells = array(
            $form['form_name'],
            $form['reference_code'],
            $form['complete'] ? lang('Complete') : lang('Incomplete'),
            $form['address_name'],
            $form['tracking_code'],
            $form['affiliate_code'],
            $form['http_referer'],
            $ip_address,
            pg_csv_export_time($form['submitted_timestamp']),
            pg_csv_export_time($form['last_modified_timestamp']),
            $form['member_id'],
            $form['form_editor'],
        );
        $text_cells = array(0, 1, 3, 4, 5, 6, 10, 11);

        // if custom form is a quiz, then include quiz score
        if ($quiz == 1) {
            $cells[] = $form['quiz_score'];
        }

        // The stored values of this form, by field; a check box group keeps
        // one row per ticked box, joined with commas.
        $values = array();
        $result = db_q("SELECT form_field_id, " . pg_submitted_form_answer_text_sql() . " AS data FROM form_data WHERE form_id = ? ORDER BY id", array((string) $form['id'])) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $values[(string) $row['form_field_id']][] = (string) $row['data'];
        }

        foreach (pg_submitted_form_export_row($export_fields, $values) as $data) {
            $text_cells[] = count($cells);
            $cells[] = $data;
        }

        print pg_csv_export_line($cells, $text_cells);

        $number_of_forms++;
    }

    pg_export_hold_ready();
    log_activity(lang(array('string'=>'{var:1} submitted form(s) were exported','vars'=>$number_of_forms)), $_SESSION['sessionusername']);
    pg_export_hold_send(pg_csv_download_headers('forms.csv'));

// if mass deletion is allowed and user requested to delete forms, delete forms
} elseif ((MASS_DELETION == true) && (($_GET['submit_data'] ?? '') == 'Delete Forms')) {
    // Mass deletion is triggered by a GET form, so require the token to block forged links.
    validate_token_field();

    // Only the forms the page showed are deleted, never the ones of a
    // filter picked elsewhere.
    if ($list_tab_state === null) {
        $liveform->mark_error('list_tab', lang('The filters of this list are no longer known, so nothing was changed. Check the list and try again.'));
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php');
        exit;
    }

    // get all forms that match filters (the folder rule is part of them)
    $query = "SELECT
                forms.id,
                forms.page_id,
                custom_form_pages.form_name
             " . $list_filter['from'] . "
             " . $list_filter['where'];
    $result = db_q($query, $list_filter['params']) or output_error('Query failed.');

    $forms = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $forms[] = $row;
    }

    $custom_forms_for_log = array();

    $number_of_forms = 0;

    // Thousands of forms, each with its files, comments and bell rows, as
    // under Delete Selected: cut off half way, nothing said what was gone.
    pg_time_limit(0);

    // Where the translation store uses their texts, read once for all.
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
    pg_tr_records_ahead(array_column($forms, 'id'));

    foreach ($forms as $form) {
        // The record with its files, signatures, views and comment thread.
        if (pg_submitted_form_delete($form['id'], array('mail' => !empty($_GET['tell_customer']))) === false) {
            output_error(lang('Query failed.'));
        }

        $custom_forms_for_log[$form['page_id']] = $form['form_name'];

        $number_of_forms++;
    }

    // prepare list of custom forms for log
    $custom_form_list = '';

    $count = 1;

    foreach ($custom_forms_for_log as $custom_form_name) {
        $custom_form_list .= $custom_form_name;

        // if custom form is not the last custom form, then add a comma for log
        if ($count < count($custom_forms_for_log)) {
            $custom_form_list .= ', ';
        }

        $count++;
    }

    // if at least one form was deleted
    if ($number_of_forms > 0) {
        log_activity(lang(array('string'=>'{var:1} submitted form(s) from custom form(s) ({var:2}) were deleted','vars'=>array(pg_format_number($number_of_forms, 0),$custom_form_list ) )) , $_SESSION['sessionusername']);

        $liveform->add_notice( lang(array('string'=>'{var:1} form(s) were deleted','vars'=>pg_format_number($number_of_forms, 0))) );

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');

        // What became of their fee orders.
        foreach (pg_form_fee_delete_notices(pg_form_fee_delete_results(), true, ($user['role'] < 3) || $user['manage_ecommerce']) as $fee_notice) {
            $liveform->{$fee_notice['warning'] ? 'add_warning' : 'add_notice'}($fee_notice['html']);
        }
    } else {
        $liveform->add_notice(lang('No forms were deleted'));
    }

    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_submitted_forms.php');

// else view forms
} else {
    // get minimum year from oldest timestamp
    $oldest_year = date('Y', $oldest_timestamp);
    if (($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '') < $oldest_year) {
        $oldest_year = ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '');
    }

    $this_year = date('Y');
    if (($_SESSION['software']['forms']['view_submitted_forms']['stop_year'] ?? '') > $this_year) {
        $this_year = ($_SESSION['software']['forms']['view_submitted_forms']['stop_year'] ?? '');
    }

    $years = array();

    // create html for year options
    for ($i = $oldest_year; $i <= $this_year; $i++) {
        $years[] = $i;
    }

    // [All] counts the forms of every entry below, the rows the list shows
    // for it with no date limit.
    $total_number_of_forms = pg_submitted_form_list_total($custom_forms, $form_counts);

    $output_custom_form_options = '';
    // The picked form's name, named to the assistant with the list.
    $view_forms_name = '';

    // One entry per form name (pg_submitted_form_list_groups()): the page
    // forms of one name are one entry holding all their pages.
    $form_groups = pg_submitted_form_list_groups($custom_forms);

    // create custom form selection list
    if (($_SESSION['software']['forms']['view_submitted_forms']['advanced_filters'] ?? '') == false) {
        foreach (pg_submitted_form_list_chooser($form_groups, $custom_forms, (string) ($_SESSION['software']['forms']['view_submitted_forms']['custom_form'] ?? '')) as $form_group) {
            $selected = $form_group['selected'] ? ' selected="selected"' : '';
            $view_forms_name = $form_group['selected'] ? (string) $form_group['name'] : $view_forms_name;
            $output_custom_form_options .= '<option value="' . h($form_group['id']) . '"' . $selected . '>' . h($form_group['name']) . ' (' . pg_submitted_form_list_group_total($form_group, $form_counts) . ')</option>';
        }
    }

    // The Page filter: shown while the list holds several pages (a form
    // name on several pages); it narrows the list to one of them.
    $list_state = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
    $narrowed_page_ids = pg_submitted_form_list_narrowed_forms($list_state);
    $output_page_selection = '';

    if ($narrowed_page_ids && (count($narrowed_page_ids) > 1)) {
        $page_pick = pg_submitted_form_list_page_pick($list_state);
        $page_names = array();

        foreach ($custom_forms as $custom_form) {
            $page_names[(string) $custom_form['id']] = (($custom_form['page_name'] ?? '') !== '') ? $custom_form['page_name'] : $custom_form['name'];
        }

        $output_page_options = '<option value="">[' . h(lang('All pages')) . ']</option>';

        foreach ($narrowed_page_ids as $page_id) {
            $output_page_options .= '<option value="' . h($page_id) . '"' . (($page_id === $page_pick) ? ' selected="selected"' : '') . '>' . h($page_names[$page_id] ?? $page_id) . ' (' . ($form_counts[$page_id] ?? 0) . ')</option>';
        }

        $output_page_selection = '
            <label class="input-group-text" for="form_page" title="' . h(lang('Page')) . '"><i class="bi bi-file-earmark" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Page')) . '</span></label>
            <select id="form_page" aria-label="' . h(lang('Page')) . '" name="form_page" class="form-control" title="' . h(lang('Page')) . '" onchange="submit_form(\'advanced_filters_form\')">' . $output_page_options . '</select>';
    }

    // if the advanced filters are not on, then prepare custom form picklist
    if (($_SESSION['software']['forms']['view_submitted_forms']['advanced_filters'] ?? '') == false) {

        // if all custom form is selected
        if (($_SESSION['software']['forms']['view_submitted_forms']['custom_form'] ?? '') == '[All]') {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }

        $output_custom_form_options = '<option value="[All]"' . $selected . '>[' . lang('All') . '] (' . $total_number_of_forms . ')</option>' . $output_custom_form_options;
    }

    // The list table driver prints the first rows; the next ones come from
    // its list_table_rows action (includes/panel/lists.php), which reads the
    // same filters from the session.
    $list_source = pg_submitted_form_list_source($user, array());

    if ($list_source === null) {
        output_error(lang('Access denied'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    // The Summary tab draws no row: its cards come on their own request.
    $list_page = $summary_view ? array() : pg_list_table_page($list_source, array(), null);

    if (isset($list_source['columns']['seo'])) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');
    }

    if ($list_page === false) {
        output_error(lang('Query failed.'));
    }

    // Delete Selected sits in the list's selection bar, which shows while
    // rows are selected, and posts the selection to delete_submitted_forms.php.
    // The Unpaid filter (designed forms with a fee): a toggle kept in the
    // session as 'payment', read by pg_submitted_form_list_filter() in the
    // simple and the advanced view alike, so Export and Delete All follow it.
    $output_unpaid_filter = '';

    if (pg_form_payment_ready()) {
        $unpaid_on = (pg_submitted_form_list_value($_SESSION['software']['forms']['view_submitted_forms'] ?? array(), 'payment') === 'unpaid');
        $output_unpaid_filter = '<a class="pg-button pg-button-quiet pg-button-sm' . ($unpaid_on ? ' active' : '') . '" role="button" aria-pressed="' . ($unpaid_on ? 'true' : 'false') . '" title="' . h(lang('Show only the forms whose fee is not paid yet')) . '" href="view_submitted_forms.php?payment=' . ($unpaid_on ? 'any' : 'unpaid') . h($summary_query) . '"><i class="bi bi-cash-coin" aria-hidden="true"></i>' . h(lang('Unpaid')) . '</a>';
    }

    // The ticket filter and "With cancelled tickets", kept in the session as
    // 'ticket_state' and 'cancelled_tickets'.
    $ticket_tools = pg_submitted_form_list_ticket_tools($_SESSION['software']['forms']['view_submitted_forms'] ?? array(), $summary_query);

    // The Unread filter: a toggle kept in the session as 'unread', the
    // submissions whose bell row the viewer has not read (the main menu's
    // Forms count and its "Unread" entry).
    $unread_on = (pg_submitted_form_list_value($_SESSION['software']['forms']['view_submitted_forms'] ?? array(), 'unread') === '1');
    $output_unread_filter = '<a class="pg-button pg-button-quiet pg-button-sm' . ($unread_on ? ' active' : '') . '" role="button" aria-pressed="' . ($unread_on ? 'true' : 'false') . '" title="' . h(lang('Show only the submissions you have not read yet')) . '" href="view_submitted_forms.php?unread=' . ($unread_on ? '0' : '1') . h($summary_query) . '"><i class="bi bi-envelope-exclamation" aria-hidden="true"></i>' . lang('Unread') . '</a>';

    // The Not answered filter: a toggle kept in the session as 'answered',
    // the submissions sent whole that nobody answered from the panel or in
    // the conversation on the site. The dashboard's Reply row opens it with
    // 'recent' too, the last 24 hours, shown as a chip that takes it off.
    $list_state = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
    // A list narrowed to forms that wait for no reply (the blog, a
    // collection, a form switched off) holds no row waiting for one, so the
    // filter is not offered there.
    $none_waits = pg_submitted_form_list_none_waits($list_state);
    $answered_on = (pg_submitted_form_list_value($list_state, 'answered') === 'no');
    $output_answered_filter = $none_waits ? '' : '<a class="pg-button pg-button-quiet pg-button-sm' . ($answered_on ? ' active' : '') . '" role="button" aria-pressed="' . ($answered_on ? 'true' : 'false') . '" title="' . h(lang('Show only the submissions nobody has answered yet')) . '" href="view_submitted_forms.php?answered=' . ($answered_on ? 'any' : 'no') . h($summary_query) . '"><i class="bi bi-reply" aria-hidden="true"></i>' . h(lang('Not answered')) . '</a>';

    // 'older' is the other side of it, from the dashboard's line for older
    // submissions.
    $recent_labels = array('1' => lang('Last 24 hours'), 'older' => lang('Older than 24 hours'));
    $recent = pg_submitted_form_list_value($list_state, 'recent');

    if (!$none_waits && isset($recent_labels[$recent])) {
        $output_answered_filter .= '<a class="pg-button pg-button-quiet pg-button-sm active" role="button" aria-pressed="true" title="' . h(lang('Show every date in the range again')) . '" href="view_submitted_forms.php?recent=0' . h($summary_query) . '"><i class="bi bi-clock-history" aria-hidden="true"></i>' . h($recent_labels[$recent]) . '<i class="bi bi-x" aria-hidden="true"></i></a>';
    }

    // Three filters only a link sets, each a chip that takes it off: the words
    // a link searched the list for ('query'), the dates read by when a form
    // was submitted ('date_type'), not by its last change, and what visitors
    // sent ('sender', pg_form_visitor_sql()). They stand on
    // a line of their own: on a phone the toolbar's filters are a row that
    // scrolls sideways, where a chip is out of sight.
    $link_search = pg_submitted_form_list_value($list_state, 'query');
    $link_search_off = 'view_submitted_forms.php?query=' . $summary_query;
    $output_link_filters = pg_list_link_search_chip($link_search, $link_search_off);

    if ($date_type_column === 'submitted_timestamp') {
        $output_link_filters .= pg_list_link_chip('calendar-check', lang('By submission date'),
            lang('Filter the dates by the last change again'), 'view_submitted_forms.php?date_type=last+modified' . $summary_query);
    }

    if (pg_submitted_form_list_value($list_state, 'sender') === 'visitors') {
        $output_link_filters .= pg_list_link_chip('person', lang('Sent by visitors'),
            lang('Show the forms staff made or saved for later too'), 'view_submitted_forms.php?sender=any' . $summary_query);
    }

    // The question names the contacts the selected forms made and, on a site
    // with Record rows fields, the rows that go too: the selection is counted
    // by delete_submitted_forms.php (rows_count) as the button is pressed, which
    // answers with the switch "Delete them too".
    // "Form Editor" and "Status" ask for their value in a dialog first.
    $output_bulk_buttons = '<button type="button" class="pg-button pg-button-ghost pg-button-sm no-submit" data-pg-bulk-open="form_editor"><i class="bi bi-person" aria-hidden="true"></i>' . h(lang('Form Editor')) . '</button>'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm no-submit" data-pg-bulk-open="status"><i class="bi bi-check2-circle" aria-hidden="true"></i>' . h(lang('Status')) . '</button>'
        . '<button type="button" value="Delete Selected" class="btn btn-sm btn-solid theme-danger" data-confirm-content="' . h(lang(array('string'=>'WARNING: Selected {var:1} will be permanently deleted.','vars'=>array(lang('submitted form(s)'))))) . '" data-confirm-ask="rows_count" data-confirm-check-name="delete_contacts"><i class="bi bi-trash me-1" aria-hidden="true"></i>' . lang('Delete Selected') . '</button>';

    // if the advanced filters are off
    if (($_SESSION['software']['forms']['view_submitted_forms']['advanced_filters'] ?? '') == false) {
        
        $output_custom_form_selection = '
            <label class="input-group-text material-icons" aria-hidden="true" title="' . lang('Custom Form') . '" for="custom_form">format_list_bulleted</label>
            <select id="custom_form" aria-label="' . h(lang('Custom Form')) . '" name="custom_form" class="form-control" title="' . lang('Custom Form') . '" onchange="if (this.form.form_page) { this.form.form_page.value = \'\'; } submit_form(\'advanced_filters_form\')">' . $output_custom_form_options . '</select>';
        $output_advanced_filters_value = 'true';
        $output_advanced_filters_label = lang('Add Advanced Filters');
        $output_advanced_filters = '';
        $advanced_filters_icon = 'bi-funnel';
        $output_advanced_filters_class = '';

      
    // else the advanced filters are on
    } else {
       
        $output_custom_form_selection = '
        <label class="input-group-text material-icons" aria-hidden="true" title="' . lang('Custom Form') . '" for="custom_form_fake">format_list_bulleted</label>
        <select id="custom_form_fake" aria-label="' . h(lang('Custom Form')) . '" name="custom_form_fake" disabled class="form-control disabled" title="' . lang('Custom Form') . '"><option value="">' . lang('Disabled') . '</option></select>';
        $output_advanced_filters_value = 'false';
        $output_advanced_filters_label = lang('Remove Advanced Filters');
        $advanced_filters_icon = 'bi-funnel-fill';
        $output_advanced_filters_class = ' is-active';
        



        // Prepare selection for status field.
        $status_any_selected = '';
        $status_incomplete_selected = '';
        $status_complete_selected = '';

        if (($_SESSION['software']['forms']['view_submitted_forms']['status'] ?? '') == 'any') {
            $status_any_selected = ' selected="selected"';

        } elseif (($_SESSION['software']['forms']['view_submitted_forms']['status'] ?? '') == 'incomplete') {
            $status_incomplete_selected = ' selected="selected"';

        } elseif (($_SESSION['software']['forms']['view_submitted_forms']['status'] ?? '') == 'complete') {
            $status_complete_selected = ' selected="selected"';
        }

        // Both are appended to inside the loop below, under conditions that do
        // not hold for every custom form, so they have to start out empty.
        $output_form_fields = '';
        $output_custom_forms = '';

        // One box per form name; a name's box is checked while one of its
        // pages is (pg_submitted_form_list_defaults() keeps the pages).
        $checked_page_ids = (array) pg_submitted_form_list_narrowed_forms($list_state);
        $group_labels = array();

        foreach ($form_groups as $form_group) {
            $checked = array_intersect($form_group['page_ids'], $checked_page_ids) ? ' checked="checked"' : '';
            $box_id = 'custom_form_' . str_replace(',', '_', $form_group['id']);

            foreach ($form_group['page_ids'] as $page_id) {
                $group_labels[$page_id] = $form_group['name'];
            }

            $output_custom_forms .= '<div class="form-field"><input type="checkbox" name="custom_forms[]" id="' . h($box_id) . '" value="' . h($form_group['id']) . '"' . $checked . ' class="check multiselect-checkbox" /><label class="" for="' . h($box_id) . '">' . h($form_group['name']) . ' (' . pg_submitted_form_list_group_total($form_group, $form_counts) . ')</label></div>';
        }

        // The checked forms' fields, one box per field name of a form name
        // (pg_submitted_form_list_field_boxes()), so the user can enter a
        // filter for fields.
        foreach (pg_submitted_form_list_field_boxes($checked_page_ids, pg_submitted_form_list_field_rows($checked_page_ids)) as $box) {
            $field_id = $box['id'];
            $field_label = pg_submitted_form_list_field_label($box['label'], $box['name']);
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
            $field_label['text'] = pg_form_answers_label($field_label['text'], !empty($box['retired']));

            $output_form_fields .=
            '<div class="col-12 sm:col-6 md:col-12 my-1">
                <label for="form_field_' . h($field_id) . '" class="form-label" title="' . h($field_label['title']) . '">' . h($group_labels[$box['page_id']] ?? '') . ' :: ' . h($field_label['text']) . '</label>
                <input type="text" id="form_field_' . h($field_id) . '" name="form_field_' . h($field_id) . '" class="form-control" value="' . h($_SESSION['software']['forms']['view_submitted_forms']['form_field_' . $field_id] ?? '') . '" />
            </div>';
        }

        $output_advanced_filters =
            '<div class="advanced_filters advanced-filter-bar" id="advanced_filters">
                ' . pg_advanced_filters_head('view_submitted_forms.php?advanced_filters=' . $output_advanced_filters_value . h($summary_query), $output_advanced_filters_label, 0) . '
                <form class="advanced-filter-body disable_shortcut" id="search_advanced" action="view_submitted_forms.php" method="get">
                    ' . pg_list_tab_field($list_tab) . '
                    ' . ($summary_view ? '<input type="hidden" name="view" value="summary">' . (($summary_count !== '') ? '<input type="hidden" name="count" value="' . h($summary_count) . '">' : '') : '') . '
                    <div class="advanced-filter-scroll"><div class="row">
                        <div class="col-12"><h5 class="fg-success fw-bold mt-7 mb-3">' . lang('General') . '</h5></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="reference_code" class="pg-field-label">' . lang('Reference Code') . '</label>
                            <input type="text" id="reference_code" name="reference_code" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['reference_code'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="status" class="pg-field-label">' . lang('Status') . '</label>
                            <select name="status" id="status" class="form-control"><option value="any"' . $status_any_selected . '>[' . lang('Any') . ']</option><option value="incomplete"' . $status_incomplete_selected . '>' . lang('Incomplete') . '</option><option value="complete"' . $status_complete_selected . '>' . lang('Complete') . '</option></select>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="tracking_code" class="pg-field-label">' . lang('Tracking Code') . '</label>
                            <input type="text" id="tracking_code" name="tracking_code" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['tracking_code'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="affiliate_code" class="pg-field-label">' . lang('Affiliate Code') . '</label>
                            <input type="text" id="affiliate_code" name="affiliate_code" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['affiliate_code'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="http_referer" class="pg-field-label">' . lang('Referring URL') . '</label>
                            <input type="text" id="http_referer" name="http_referer" class="form-control" inputmode="url" spellcheck="false" autocapitalize="off" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['http_referer'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="contact_name" class="pg-field-label">' . lang('Contact Name') . '</label>
                            <input type="text" id="contact_name" name="contact_name" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['contact_name'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="member_id" class="pg-field-label">' . h(MEMBER_ID_LABEL) . '</label>
                            <input type="text" id="member_id" name="member_id" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['member_id'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="ip_address" class="pg-field-label">' . lang('IP Address') . '</label>
                            <input type="text" id="ip_address" name="ip_address" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['ip_address'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="username" class="pg-field-label">' . lang('Username') . '</label>
                            <input type="text" id="username" name="username" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['username'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="form_editor" class="pg-field-label">' . lang('Form Editor') . '</label>
                            <input type="text" id="form_editor" name="form_editor" class="form-control" value="' . h(($_SESSION['software']['forms']['view_submitted_forms']['form_editor'] ?? '')) . '"/>
                        </div>
                        <div class="col-12"><h5 class="fg-success fw-bold mt-7 mb-3">' . lang('Custom Forms') . '</h5></div>
                        <div class="col-12 md:col-12 my-1">
                            <div class="card multiselect-checkbox-container rounded-0">
                                <div class="card-header border-0 bg-reset">
                                    <div class="form-field">
                                        <div class="switch"><input id="multiselect-checkbox-checker-0" class="multiselect-checkbox-checker" type="checkbox"></div>
                                        <label for="multiselect-checkbox-checker-0" class="">' . lang('Select All') . '</label>
                                    </div>
                                </div>
                                <div class="card-body overflow-auto" style="max-height:200px">
                                    <input type="hidden" name="custom_forms" value="" />
                                    ' . $output_custom_forms . '
                                </div>
                            </div>
                        </div>
                        <div class="col-12"><h5 class="fg-success fw-bold mt-7 mb-3">' . lang('Custom Form Fields') . '</h5></div>
                        <div class="col-12 md:col-12 my-1">
                            <div class="card rounded-0 bg-1">
                                <div class="card-body overflow-auto" style="max-height:400px">
                                    <div class="row">
                                        ' . $output_form_fields . '
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12"><h5 class="fg-success fw-bold mt-7 mb-3">' . lang('Date Range') . '</h5></div>
                        <fieldset class="col-12" data-pg-date-selects>
                            <legend class="pg-field-label">' . lang('Start') . '</legend>
                            <select class="form-control my-1" name="start_month" aria-label="' . h(lang('Month')) . '">' . select_month(($_SESSION['software']['forms']['view_submitted_forms']['start_month'] ?? '')) . '</select>
                            <div class="input-group input-group-sm">
                                <select class="form-control my-1" name="start_day" aria-label="' . h(lang('Day')) . '">' . select_day(($_SESSION['software']['forms']['view_submitted_forms']['start_day'] ?? '')) . '</select>
                                <select class="form-control my-1" name="start_year" aria-label="' . h(lang('Year')) . '">' . select_year($years, ($_SESSION['software']['forms']['view_submitted_forms']['start_year'] ?? '')) . '</select>
                            </div>
                        </fieldset>
                        <fieldset class="col-12" data-pg-date-selects>
                            <legend class="pg-field-label">' . lang('End') . '</legend>
                            <select class="form-control my-1" name="stop_month" aria-label="' . h(lang('Month')) . '">' . select_month(($_SESSION['software']['forms']['view_submitted_forms']['stop_month'] ?? '')) . '</select>
                            <div class="input-group input-group-sm">
                                <select class="form-control my-1" name="stop_day" aria-label="' . h(lang('Day')) . '">' . select_day(($_SESSION['software']['forms']['view_submitted_forms']['stop_day'] ?? '')) . '</select>
                                <select class="form-control my-1" name="stop_year" aria-label="' . h(lang('Year')) . '">' . select_year($years, ($_SESSION['software']['forms']['view_submitted_forms']['stop_year'] ?? '')) . '</select>
                            </div>
                        </fieldset>
                        ' . get_date_picker_format() . pg_fields_script() . '
                    </div></div>
                    ' . pg_advanced_filters_foot() . '
                </form>
            </div>';
    }

    // Built after the advanced filters, which print the field script with the
    // date order their date fields read.
    $output_bulk_dialogs = $summary_view ? '' : pg_submitted_form_bulk_dialogs($user, (string) json_encode($list_source['params_out']));

    // Prepare URL for the create submitted form button.  If the list is currently
    // filtered down to a single custom form, then pass that custom form along, so
    // that the user does not have to select the custom form again.
    $output_add_submitted_form_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_submitted_form.php';

    $selected_custom_form_page_id = '';

    // Only when the list holds one page: one form, or the Page filter's pick
    // inside a form name on several pages.
    $create_page_ids = (pg_submitted_form_list_page_pick($list_state) !== '')
        ? array(pg_submitted_form_list_page_pick($list_state))
        : (array) pg_submitted_form_list_narrowed_forms($list_state);

    if (count($create_page_ids) == 1) {
        $selected_custom_form_page_id = (string) $create_page_ids[0];
    }

    // A form whose page is gone, holds no form any more or is in the Recycle
    // Bin takes no new submissions: Create opens the custom form picker
    // instead.
    foreach ($custom_forms as $custom_form) {
        if ((!empty($custom_form['gone']) || !empty($custom_form['binned'])) && ((string) $custom_form['id'] === (string) $selected_custom_form_page_id)) {
            $selected_custom_form_page_id = '';
        }
    }

    // If a single custom form is selected, then deep link straight to its fields.
    if ($selected_custom_form_page_id != '') {
        $output_add_submitted_form_url .= '?page_id=' . urlencode($selected_custom_form_page_id);
    }

    // "Create": "New form" opens the design chooser for a person who may
    // add a visual page (as Pages › Add Page), "Add a submission" the
    // submission screen; a site with no live form says so in the list.
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    $may_design = pg_designer_is_full($user);
    $output_create_button = pg_submitted_form_create_button($may_design, $output_add_submitted_form_url);

    if ($link_search !== '') {
        $list_source['empty'] = pg_list_link_search_empty($link_search, $link_search_off);
    } elseif (!pg_submitted_form_live_forms($custom_forms)) {
        $list_source['empty'] = pg_submitted_form_list_no_form_empty($may_design);
    } else {
        $list_source['empty'] = pg_submitted_form_list_older_empty(
            pg_submitted_form_list_oldest($user, $date_type_column),
            $list_filter['start_timestamp'],
            time(),
            $list_tab);
    }

    $output_delete_forms_button = '';

    // if mass deletion is allowed, then prepare to output delete forms button
    if (MASS_DELETION == true) {
        // The rows that go with every form the filters match, and the other
        // forms that name one of them.
        $mass_rows_count = 0;
        $mass_named_count = 0;

        $reference_targets = pg_coll_reference_fields_by_target();

        if (pg_coll_rows_in_use() || $reference_targets) {
            $mass_ids = array();
            $mass_target_ids = array();
            $mass_result = db_q("SELECT forms.id, forms.page_id " . $list_filter['from'] . " " . $list_filter['where'], $list_filter['params']);

            while ($mass_result && ($mass_row = mysqli_fetch_assoc($mass_result))) {
                $mass_ids[] = (int) $mass_row['id'];

                // Only a record of a form that a field points into is named.
                if (isset($reference_targets[(int) $mass_row['page_id']])) {
                    $mass_target_ids[] = (int) $mass_row['id'];
                }
            }

            $mass_rows = pg_coll_rows_in_use() ? (array) pg_coll_rows_held_ids($mass_ids, true) : array();
            $mass_rows_count = count($mass_rows);
            $mass_named_count = pg_coll_reference_named_count(array_merge($mass_target_ids, $mass_rows), $mass_ids);
        }

        // The contacts the forms name stay: this delete has no switch for them.
        $mass_contacts_result = db_q("SELECT COUNT(DISTINCT contacts.id) AS contacts " . $list_filter['from'] . " " . $list_filter['where'], $list_filter['params']);
        $mass_contacts_row = $mass_contacts_result ? mysqli_fetch_assoc($mass_contacts_result) : null;

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_contacts.php');
        $mass_question = trim(pg_coll_rows_delete_question(lang('WARNING: All forms that match the filters will be permanently deleted. This includes forms from all result pages that might exist. Please make sure that you perform an update to the filters before you attempt to delete. An update will allow you to see which forms will be deleted before you actually delete them. If you would like to continue with the deletion, please click OK. Otherwise, please click Cancel.'), $mass_rows_count, true, $mass_named_count)
            . ' ' . pg_submitted_form_contacts_question((int) ($mass_contacts_row['contacts'] ?? 0), array(), false)['stay']);

        // The fee orders that go with them, and the switch for their e-mails.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
        $mass_fee = array('text' => '', 'check' => null);

        if (pg_form_payment_ready()) {
            $mass_fee_result = db_q("SELECT forms.id " . $list_filter['from'] . " " . $list_filter['where'] . ((trim($list_filter['where']) === '') ? 'WHERE' : ' AND') . " (forms.order_id > 0)", $list_filter['params']);
            $mass_fee_ids = array();

            while ($mass_fee_result && ($mass_row = mysqli_fetch_assoc($mass_fee_result))) {
                $mass_fee_ids[] = (int) $mass_row['id'];
            }

            $mass_fee = pg_form_fee_delete_question(pg_form_fee_delete_read($mass_fee_ids), true, false);
        }

        $output_delete_forms_button = ' 
        <div class=" btn-group btn-group-sm flex-wrap">
            <button type="submit" name="submit_data" value="Delete Forms" class="pg-button pg-button-ghost fg-emphasis-danger" ' . pg_form_fee_delete_confirm(trim($mass_question . ' ' . $mass_fee['text']), $mass_fee['check']) . '><span class="bi bi-trash3-fill" aria-hidden="true"></span>' . lang(array('string'=>'Delete All Forms') ) . '</button>
        </div>';
    }

    // The list named to the assistant: the period and the picked form; the
    // advanced filters' field values stay on the screen.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_view(lang('Forms'), array(
        lang('Period')      => pg_list_period_heading($_SESSION['software']['forms']['view_submitted_forms'] ?? array()),
        lang('Custom Form') => $view_forms_name,
    ));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people_screen.php');
    $output_ticked_consents = pg_lone_box_entry_html($user);

    $output .=
    pg_page_shell(
        array(
            'title'=> lang('Forms'),
            'extra classes'=>'form pg-measure-list',
            'icon'=>'form', 
            'heading'=>lang('Forms'),
            'heading_description' => lang('All submitted form data that I can view, edit, or export.'),

        )
    ) . '
<main id="content" class="container-fluid">
    <script>
        function export_forms() {
            if (document.getElementById("custom_form")) {
                if (document.getElementById("custom_form").value != "[All]") {
                    return true;
                } else {
                    alert("' . lang('You may only export forms from one custom form at a time. Please select only one custom form in the filters and try again.') . '");
                    return false;
                }
            } else {
                var number_of_selected_custom_forms = 0;
            
                for (var i = 0; i < document.forms.length; i++) {
                    for (var j = 0; j < document.forms[i].length; j++) {
                        if ((document.forms[i].elements[j].name == "custom_forms[]") && (document.forms[i].elements[j].checked == true)) {
                            number_of_selected_custom_forms++;
                        }
                    }
                }
                if (number_of_selected_custom_forms == 1) {
                    return true;
                
                } else if (number_of_selected_custom_forms == 0) {
                    alert("' . lang('Please select a custom form in the advanced filters.') . '");
                    return false;
                
                } else {
                    alert("' . lang('You may only export forms from one custom form at a time. Please select only one custom form in the advanced filters and try again.') . '");
                    return false;
                }
            }
        }
    </script>
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                ' . $output_ticked_consents . '
                ' . pg_screen_toolbar(array(
                    'primary'   => $output_create_button,
                    'secondary' => array(
                        pg_place_map_list_tools($selected_custom_form_page_id),
                        '<form action="view_submitted_forms.php" method="get" class="disable_shortcut d-inline-block">
                            ' . get_token_field() . pg_list_tab_field($list_tab) . '
                            <div class="btn-group btn-group-sm">
                                <a class="pg-button pg-button-ghost" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/import_submitted_forms.php"><span class="bi bi-box-arrow-in-right" aria-hidden="true"></span>' . lang(array('string'=>'Import') ) . '</a>
                                <button type="submit" name="submit_data" value="Export Forms" class="pg-button pg-button-ghost" onclick="return export_forms()"><span class="bi bi-file-earmark-arrow-down" aria-hidden="true"></span>' . lang(array('string'=>'Export') ) . '</button>
                                ' . pg_list_excel_button('pg-button pg-button-ghost', 'onclick="return export_forms()"') . '
                            </div>
                            ' . $output_delete_forms_button . '
                        </form>',
                    ),
                    // The search and the sort belong to the list's rows: the
                    // Summary tab has none.
                    'search'    => array(
                        $summary_view ? '' : '<label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search">
                            <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-ghost" data-pg-list-search="view_submitted_forms" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '">
                        </label>',
                        $summary_view ? '' : pg_list_sort_menu('view_submitted_forms.php', $sort_columns, $sort_levels, $sort_default, array('list_tab' => $list_tab)),
                        '<form id="advanced_filters_form" action="view_submitted_forms.php" method="get" class="search_form disable_shortcut">
                            <input type="hidden" name="filter" value="' . h($filter) . '">
                            ' . pg_list_tab_field($list_tab) . '
                            ' . ($summary_view ? '<input type="hidden" name="view" value="summary">' . (($summary_count !== '') ? '<input type="hidden" name="count" value="' . h($summary_count) . '">' : '') : '') . '
                            <div class="input-group input-group-sm w-auto">
                                ' . $output_custom_form_selection . '
                            </div>
                            ' . (($output_page_selection !== '') ? '<div class="input-group input-group-sm w-auto">' . $output_page_selection . '</div>' : '') . '
                            ' . $ticket_tools['select'] . '
                        </form>',
                        $output_unread_filter,
                        $output_answered_filter,
                        $output_unpaid_filter,
                        $ticket_tools['switch'],
                        '<a class="pg-icon-button' . $output_advanced_filters_class . '" title="' . $output_advanced_filters_label . '" aria-label="' . $output_advanced_filters_label . '" href="view_submitted_forms.php?advanced_filters=' . $output_advanced_filters_value . h($summary_query) . '"><i class="bi ' . $advanced_filters_icon . '" aria-hidden="true"></i></a>',
                    ),
                    'view'      => pg_period_nav('view_submitted_forms.php', ($_SESSION['software']['forms']['view_submitted_forms'] ?? array()), array(
                        'day'   => array($decrease_day, $current_day, $increase_day),
                        'week'  => array($decrease_week, $current_week, $increase_week),
                        'month' => array($decrease_month, $current_month, $increase_month),
                        'year'  => array($decrease_year, $current_year, $increase_year),
                    ), $output_date_range_time, '', ($summary_view ? array('view' => 'summary') : array()) + (($summary_count !== '') ? array('count' => $summary_count) : array()) + array('list_tab' => $list_tab)),
                ), array('class' => 'navigation')) . '
                ' . $output_advanced_filters . '
                ' . (($output_link_filters !== '') ? '<div class="d-flex flex-wrap gap-2 mb-4">' . $output_link_filters . '</div>' : '') . '
                ' . ($summary_page_ids ? pg_submitted_form_list_view_tabs($summary_view, $list_tab) : '') . '
                ' . ($summary_view ? '
                <section class="pg-form-summary" data-pg-form-summary="view_submitted_forms.php?summary=cards&amp;list_tab=' . h(urlencode($list_tab)) . (($summary_count !== '') ? '&amp;count=' . h($summary_count) : '') . '" data-pg-summary-counts="' . h($summary_count) . '" aria-busy="true" aria-label="' . h(lang('Summary')) . '">
                    <p class="pg-text-meta"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>' . h(lang('Loading...')) . '</p>
                </section>
                <script>
                    // The cards are read once the tab is open: the list\'s period
                    // and filters are the ones the address names (list_tab).
                    (function () {
                        var box = document.querySelector(\'[data-pg-form-summary]\');

                        if (!box || !window.fetch) {
                            return;
                        }

                        fetch(box.getAttribute(\'data-pg-form-summary\'), { credentials: \'same-origin\', headers: { \'X-Requested-With\': \'XMLHttpRequest\' } })
                            .then(function (response) { if (!response.ok) { throw new Error(String(response.status)); } return response.text(); })
                            .then(function (html) {
                                box.innerHTML = html;
                                // Back on the card whose count was just picked.
                                var picked = /^#pg_form_summary_count_[0-9]+$/.test(window.location.hash) ? document.getElementById(window.location.hash.slice(1)) : null;
                                if (picked) { picked.scrollIntoView({ block: \'center\' }); picked.focus({ preventScroll: true }); }
                            })
                            .catch(function () { box.innerHTML = \'<p class="pg-text-meta fg-danger">' . h(lang('The summary could not be loaded. Please reload the page.')) . '</p>\'; })
                            .then(function () { box.removeAttribute(\'aria-busy\'); });

                        // What a choice is counted by is a state of the address: the
                        // toolbar\'s links carry it on.
                        box.addEventListener(\'change\', function (event) {
                            var select = event.target.closest(\'[data-pg-summary-count]\');
                            if (!select) { return; }
                            var choice = select.getAttribute(\'data-pg-summary-count\');
                            var counts = box.getAttribute(\'data-pg-summary-counts\').split(\',\').filter(function (pair) {
                                return pair !== \'\' && pair.split(\'-\')[0] !== choice;
                            });
                            if (select.value !== \'\') { counts.push(choice + \'-\' + select.value); }
                            var address = new URL(\'view_submitted_forms.php?view=summary\', window.location.href);
                            var tab = new URLSearchParams(window.location.search).get(\'list_tab\') || ' . json_encode((string) $list_tab, JSON_HEX_TAG | JSON_HEX_AMP) . ';
                            if (tab) { address.searchParams.set(\'list_tab\', tab); }
                            if (counts.length) { address.searchParams.set(\'count\', counts.join(\',\')); }
                            address.hash = select.id;
                            window.location.assign(address.href);
                        });
                    }());
                </script>' : '
                <form name="form" action="delete_submitted_forms.php" method="post" class="disable_shortcut">
                    ' . get_token_field() . '
                    <input type="hidden" name="selection" />
                    <input type="hidden" name="list_params" value="' . h((string) json_encode($list_source['params_out'])) . '" />
                    ' . pg_list_table_html($list_source, $list_page, lang('Submitted Forms'), $output_bulk_buttons) . '
                </form>') . '
                ' . (isset($list_source['columns']['seo']) ? pg_seo_render_run_script() : '') . '
            </div>
        </div>
        ' . $output_bulk_dialogs . '
</main>
<script>
    // Delete Selected posts what the list has selected
    // (delete_submitted_forms.php resolves it with the list\'s own query and
    // the user\'s rights); as it is pressed, the same screen words its question
    // (data-confirm-ask).
    (function () {
        var root = document.querySelector(\'.pg-list-table[data-pg-list-table="view_submitted_forms"]\');
        var selected = 0;

        if (root) {
            root.addEventListener(\'pg-list-table:selection\', function (event) {
                document.form.selection.value = JSON.stringify(event.detail.payload);
                selected = event.detail.count;
            });
        }

        // Form Editor and Status: the dialog opens with an empty field, the
        // number of rows and the selection its own form posts.
        document.addEventListener(\'click\', function (event) {
            var opener = event.target.closest(\'[data-pg-bulk-open]\');

            if (!opener) {
                return;
            }

            var field = opener.getAttribute(\'data-pg-bulk-open\');
            var dialog = document.getElementById(\'submitted_forms_bulk_\' + field + \'_dialog\');
            var input = document.getElementById(\'submitted_forms_bulk_\' + field);

            dialog.querySelector(\'input[name="selection"]\').value = document.form.selection.value;
            dialog.querySelector(\'[data-pg-bulk-count]\').textContent = ' . json_encode(lang(array('string' => 'Rows selected: {var:1}', 'vars' => array('%n'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '.replace(\'%n\', selected.toLocaleString(document.documentElement.lang || undefined));

            if (input.hasAttribute(\'data-pg-combobox\') && window.pgCombobox) {
                window.pgCombobox.set(input, \'\');
            } else {
                input.value = \'\';
            }

            window.pgUI.dialog.show(dialog);
        });
    }());
</script>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
' . ($may_design ? pg_designer_target_modal() : '') . '
' .
    output_footer();
    print $output;
    $liveform->unmark_errors();
    $liveform->clear_notices();
    $liveform->clear_warnings();
}