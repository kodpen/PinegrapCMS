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

// A cell of the list changed in place (pg_list_edit_request() in
// includes/fn/output.php). Answered in JSON before the request is kept in
// the session below; the checks and the rights are the contact screen's
// (pg_contact_quick_update()). The fields depend on the view.
if (pg_list_edit_requested()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

    $quick_filter = pg_contact_list_filter_name((isset($_GET['filter']) && is_string($_GET['filter'])) ? $_GET['filter'] : '');

    // The groups field offers the signed-in user's groups; a visitor gets
    // none, and pg_list_edit_request() answers them in JSON.
    $quick_groups = (defined('USER_LOGGED_IN') && USER_LOGGED_IN) ? pg_contact_quick_group_options(validate_user()) : array();

    $edit = pg_list_edit_request(pg_contact_quick_edit_columns($quick_filter, $quick_groups), function ($user) use ($quick_filter) {
        // The list's own gate; the duplicates view is not a User's.
        return (validate_contacts_access($user, true) == true)
            && (((int) $user['role'] < 3) || ($quick_filter !== 'all_duplicate_contacts'));
    });

    $saved = pg_contact_quick_update($edit['user'], $edit['id'], $edit['field'], $edit['value'], $quick_filter, $quick_groups, $edit['was'], $_GET['list_tab'] ?? '');

    pg_list_edit_reply($saved, $saved['ok'] ? 200 : 422);
}

$user = validate_user();
validate_contacts_access($user);

$liveform = new liveform('view_contacts');

// These are only ever appended to (or conditionally set) further below, so they have to start
// out empty.
$output = '';
$show_hide_contact_group_select = '';
$output_merge_contacts_button = '';
$output_affiliate = '';

// if user has a user role and if the all duplicate contacts filter is on, then user does not have access to this filter so output error
if (($user['role'] == 3) && (($_GET['filter'] ?? '') == 'all_duplicate_contacts')) {
    log_activity(lang('access denied to all duplicate contacts view'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// The filters the page was drawn with (includes/fn/list_tab.php): its links,
// forms and actions go on from them, whatever another tab picked since.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');
$list_tab_state = pg_list_tab_state('view_contacts', $_REQUEST['list_tab'] ?? '');

if ($list_tab_state !== null) {
    $_SESSION['software']['view_contacts'] = $list_tab_state;
}

// store all values collected in request to session; the six date range
// parts are left to pg_contact_list_prepare(), which tells a picked range
// from the default one the forms send back, and the advanced filters'
// toggle to pg_contact_list_advanced_toggle(), which needs the value before
foreach ($_REQUEST as $key => $value) {
    if (in_array($key, array('start_month', 'start_day', 'start_year', 'stop_month', 'stop_day', 'stop_year', 'advanced_filters', 'list_tab'), true)) {
        continue;
    }

    // if the value is a string or this is the contact groups array then add it to the session
    // we have to do this check because cookie arrays are sometimes included in the $_REQUEST array,
    // for certain php.ini settings
    if (
        (is_string($value) == TRUE)
        || ($key == 'contact_groups')
    ) {
        // if the value is a string, then trim it
        if (is_string($value) == TRUE) {
            $value = trim($value);
        }

        $_SESSION['software']['view_contacts'][$key] = $value;
    }
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');

// An unticked box is not posted: the advanced filters' Update with every
// group unticked sends no contact_groups, and the old ones stayed checked.
$sent_groups = pg_contact_list_sent_groups($_GET);

if ($sent_groups !== null) {
    $_SESSION['software']['view_contacts']['contact_groups'] = $sent_groups;
}

// The view from the query string. A name the list does not know, or one sent
// as an array (?filter[]=x), lists like All My Contacts.
$filter = pg_contact_list_filter_name($_GET['filter'] ?? '');

$filters_in_array = pg_contact_list_filters($user['role']);

// if show contact groups is true then set the session to show the groups
if (($_GET['show_contact_groups'] ?? '') == 'true') {
    $_SESSION['software']['view_contacts']['show_contact_groups'] = true;

// else if show contact groups is false, then update the session to hide the groups
} elseif ((($_GET['show_contact_groups'] ?? '') == 'false') && (($_GET['show_contact_groups'] ?? '') != '')) {
    $_SESSION['software']['view_contacts']['show_contact_groups'] = false;
}

// The groups the user may edit, and how many contacts each holds: one read
// for the Organize dialog and the group picker below.
$contact_groups = pg_contact_list_groups($user);
$contact_group_counts = null;

$output_organize_selected_button = '';
$output_organize_dialog = '';

// Every view but the duplicates one can add the selected contacts to
// contact groups or take them out, whether or not the groups column shows.
// The groups are picked in a dialog of this page; its Save fills the list
// form's two group fields and posts the selection (edit_contacts.php).
if ($filter != 'all_duplicate_contacts') {
    $output_organize_selected_button = '<button type="button" class="btn btn-sm btn-solid theme-primary no-submit" data-bs-toggle="dialog" data-bs-target="#organize_contacts_dialog"><i class="bi bi-collection me-1" aria-hidden="true"></i>' . lang('Organize Selected') . '</button>';

    $output_add_to_contact_groups = '';
    $output_remove_from_contact_groups = '';
    $contact_group_counts = pg_contact_group_counts(array_column($contact_groups, 'id'));

    foreach (pg_contact_list_organize_groups($user, $contact_group_counts) as $organize_group) {
        $id = (int) $organize_group['id'];
        $label = h($organize_group['name']) . ' (' . pg_format_number($organize_group['contacts'], 0) . ')';

        $output_add_to_contact_groups .= '
            <div class="form-field">
                <input type="checkbox" name="add_to_contact_groups" id="add_to_contact_group_' . $id . '" value="' . $id . '" class="checkbox check multiselect-checkbox" />
                <label for="add_to_contact_group_' . $id . '">' . $label . '</label>
            </div>';
        $output_remove_from_contact_groups .= '
            <div class="form-field">
                <input type="checkbox" name="remove_from_contact_groups" id="remove_from_contact_group_' . $id . '" value="' . $id . '" class="checkbox check multiselect-checkbox" />
                <label for="remove_from_contact_group_' . $id . '">' . $label . '</label>
            </div>';
    }

    if ($output_add_to_contact_groups === '') {
        $output_organize_body = '<p class="mb-0">' . lang('There are no contact groups you can change by hand.') . '</p>';
    } else {
        $output_organize_body = '';

        foreach (array(
            array('0', lang('Add to Contact Groups'), $output_add_to_contact_groups),
            array('1', lang('Remove from Contact Groups'), $output_remove_from_contact_groups),
        ) as $organize_list) {
            // Ids of their own: the advanced filters' groups list already uses
            // multiselect-checkbox-checker-0, and a label naming a shared id
            // ticked that list's switch.
            $checker = 'organize_groups_checker_' . $organize_list[0];
            $output_organize_body .= '
                <div class="card mb-3 multiselect-checkbox-container">
                    <div class="card-header bg-reset border-0" id="' . $checker . '_title">' . $organize_list[1] . '</div>
                    <div class="card-header border-0 bg-reset">
                        <div class="form-field">
                            <div class="switch"><input id="' . $checker . '" class="multiselect-checkbox-checker" type="checkbox" aria-labelledby="' . $checker . '_label ' . $checker . '_title"></div>
                            <label for="' . $checker . '" class="" id="' . $checker . '_label">' . lang('Select All') . '</label>
                        </div>
                    </div>
                    <div class="card-body">
                        ' . $organize_list[2] . '
                    </div>
                </div>';
        }
    }

    $output_organize_dialog = '
<dialog class="dialog pg-dialog-centered" id="organize_contacts_dialog" aria-labelledby="organize_contacts_dialog_label">
    <div class="dialog-header">
        <h5 class="dialog-title" id="organize_contacts_dialog_label"><i class="bi bi-collection me-3" aria-hidden="true"></i>' . lang('Organize Contacts') . '</h5>
        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
    </div>
    <div class="dialog-body">
        ' . $output_organize_body . '
    </div>
    <div class="dialog-footer">
        <button type="button" class="btn btn-solid theme-secondary no-submit" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
        <button type="button" class="btn btn-solid theme-primary no-submit" id="organize_contacts_save" disabled>' . lang('Organize Contact(s)') . '</button>
    </div>
</dialog>
<script>
    // Organize Selected: a group ticked in one list is unticked in the other,
    // Save stays off until a group is ticked, and the choice is handed to the
    // list form only once the dialog has closed.
    (function () {
        var dialog = document.getElementById(\'organize_contacts_dialog\');
        var save = document.getElementById(\'organize_contacts_save\');
        var other = { add_to_contact_groups: \'remove_from_contact_group_\', remove_from_contact_groups: \'add_to_contact_group_\' };

        if (!dialog || !save) {
            return;
        }

        function ticked(name) {
            return Array.prototype.map.call(
                dialog.querySelectorAll(\'input[name="\' + name + \'"]:checked\'),
                function (box) { return box.value; }
            );
        }

        dialog.addEventListener(\'change\', function (event) {
            var target = event.target;
            var boxes = [target];

            // The Select All switch ticks its whole list.
            if (target.classList.contains(\'multiselect-checkbox-checker\')) {
                var list = target.closest(\'.multiselect-checkbox-container\');
                boxes = list ? Array.prototype.slice.call(list.querySelectorAll(\'.multiselect-checkbox\')) : [];
            }

            boxes.forEach(function (box) {
                if (box.checked && other[box.name]) {
                    var twin = document.getElementById(other[box.name] + box.value);

                    if (twin && twin.checked) {
                        twin.checked = false;

                        if (typeof pgSyncCheckboxList === \'function\') {
                            pgSyncCheckboxList(twin.closest(\'.multiselect-checkbox-container\'));
                        }
                    }
                }
            });

            save.disabled = !(ticked(\'add_to_contact_groups\').length || ticked(\'remove_from_contact_groups\').length);
        });

        save.addEventListener(\'click\', function () {
            document.form.add_to_contact_groups.value = ticked(\'add_to_contact_groups\').join(\',\');
            document.form.remove_from_contact_groups.value = ticked(\'remove_from_contact_groups\').join(\',\');
            document.form.action.value = \'organize\';
            save.disabled = true;

            pgUI.dialog.hide(dialog).then(function () {
                document.form.submit();
            });
        });
    }());
</script>';
}

// The advanced filters turned on or off from the query string, before the
// session filters are brought into shape below; turned on, they tick the
// picked group again (pg_contact_list_advanced_toggle()).
$_SESSION['software']['view_contacts'] = pg_contact_list_advanced_toggle(
    (array) ($_SESSION['software']['view_contacts'] ?? array()),
    (isset($_GET['advanced_filters']) && is_string($_GET['advanced_filters'])) ? $_GET['advanced_filters'] : null
);

// The list's filters and rows are shared with the action that pages it
// (includes/fn/contact_list.php).
pg_contact_list_prepare($user, $contact_groups, $_REQUEST);
$list_tab = pg_list_tab_keep('view_contacts', (array) $_SESSION['software']['view_contacts']);
$list_filter = pg_contact_list_filter($user, $filter, $contact_groups);
$heading = $list_filter['heading'];

// A typed expiration date that is no real date is left out of the list
// (pg_contact_list_filter()); its box says so.
$expiration_filter_value = (string) pg_contact_list_value($_SESSION['software']['view_contacts'] ?? array(), 'expiration_date');
$expiration_filter_invalid = ($expiration_filter_value !== '') && (pg_date_input_iso($expiration_filter_value) === '');
$subheading = $list_filter['subheading'];
$advanced_filters = $list_filter['advanced'];
$contact_groups_filter = $list_filter['group_filter'];
$sort_columns = $list_filter['sort_columns'];
$sort_default = $list_filter['sort_default'];
$sort_levels = $list_filter['sort_levels'];

if ($list_filter['membership_label'] !== null) {
    $membership_filter = true;
    $membership_status_label = $list_filter['membership_label'];
}

$decrease_year = array();
$current_year = array();
$increase_year = array();
$decrease_month = array();
$current_month = array();
$increase_month = array();
$decrease_week = array();
$current_week = array();
$increase_week = array();
$decrease_day = array();
$current_day = array();
$increase_day = array();

$output_date_range_time = '';
$show_hide_date_range = '';

// The oldest contact's date starts the year picker (pg_contact_list_prepare()
// has already put the date range in shape).
$oldest_timestamp = pg_contact_list_year_start(db_value("SELECT MIN(timestamp) FROM contacts"), time());

// The duplicates, hot and suppressed views read no date range
// (pg_contact_list_reads_period()).
if (pg_contact_list_reads_period($filter)) {
    $decrease_year['start_month'] = '01';
    $decrease_year['start_day'] = '01';
   $decrease_year['start_year'] = (int)($_SESSION['software']['view_contacts']['start_year'] ?? '') - 1;
    $decrease_year['stop_month'] = '12';
    $decrease_year['stop_day'] = '31';
    $decrease_year['stop_year'] = (int)($_SESSION['software']['view_contacts']['start_year'] ?? '') - 1;

    $current_year['start_month'] = '01';
    $current_year['start_day'] = '01';
    $current_year['start_year'] = date('Y');
    $current_year['stop_month'] = '12';
    $current_year['stop_day'] = '31';
    $current_year['stop_year'] = date('Y');

    $increase_year['start_month'] = '01';
    $increase_year['start_day'] = '01';
    $increase_year['start_year'] = (int)($_SESSION['software']['view_contacts']['start_year'] ?? '') + 1;
    $increase_year['stop_month'] = '12';
    $increase_year['stop_day'] = '31';
    $increase_year['stop_year'] = (int)($_SESSION['software']['view_contacts']['start_year'] ?? '') + 1;

    // The arrows of the month unit step from the last month on screen
    // (pg_list_period_month_steps()).
    $month_steps = pg_list_period_month_steps($_SESSION['software']['view_contacts'] ?? array());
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
    $week_steps = pg_list_period_week_steps($_SESSION['software']['view_contacts'] ?? array());
    $decrease_week = $week_steps['previous'];
    $current_week = $week_steps['current'];
    $increase_week = $week_steps['next'];

    $decrease_day['new_time'] = mktime(0, 0, 0, (int)($_SESSION['software']['view_contacts']['start_month'] ?? ''), (int)($_SESSION['software']['view_contacts']['start_day'] ?? '') - 1, (int)($_SESSION['software']['view_contacts']['start_year'] ?? ''));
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

    $increase_day['new_time'] = mktime(0, 0, 0, (int)($_SESSION['software']['view_contacts']['start_month'] ?? ''), (int)($_SESSION['software']['view_contacts']['start_day'] ?? '') + 1, (int)($_SESSION['software']['view_contacts']['start_year'] ?? ''));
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
    $output_date_range_time = h(pg_list_period_heading($_SESSION['software']['view_contacts'] ?? array()));

// else this is the all duplicate contacts filter so hide the date range
} else {
    $show_hide_date_range = ' d-none';
}

// if user requested to export contacts, export contacts
if ((($_GET['submit_data'] ?? '') == 'Export Contacts') || pg_list_excel_asked()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_rows.php');

    $output_affiliate_headings = '';
    $output_affiliate_values = '';

    if (AFFILIATE_PROGRAM == true) {
        $output_affiliate_headings = ',affiliate_approved,affiliate_name,affiliate_code,affiliate_commission_rate';
    }


    $number_of_contacts = 0;

    // Nothing is sent before the last contact was read (export_hold.php).
    pg_list_excel_capture(array('expiration_date' => 'date', 'affiliate_commission_rate' => 'number'), lang('Contacts'));
    pg_export_hold_start();

    // Every contact as it was at one moment, though the rows are read a
    // portion at a time.
    db('START TRANSACTION WITH CONSISTENT SNAPSHOT');

    $contact_ids = pg_export_ids("SELECT contacts.id
             " . $list_filter['from_ids'] . "
             " . $list_filter['where'] . "
             GROUP BY contacts.id
             ORDER BY contacts.last_name, contacts.first_name, contacts.id", $list_filter['params']);

    $mail_status_sql = pg_mail_bounces_ready() ? "COALESCE(" . pg_mail_bounce_status_sql('contacts.email_address', pg_mail_bounce_idn_aliases()) . ", '')" : "''";

    $contacts = pg_export_rows($contact_ids, function ($ids) use ($mail_status_sql) {
        return db_items("SELECT
                contacts.id,
                contacts.image,
                contacts.file_id,
                contacts.first_name,
                contacts.last_name,
                contacts.nickname,
                contacts.company,
                contacts.title,
                contacts.department,
                contacts.office_location,
                contacts.business_address_1,
                contacts.business_address_2,
                contacts.business_city,
                contacts.business_state,
                contacts.business_country,
                contacts.business_zip_code,
                contacts.business_phone,
                contacts.business_fax,
                contacts.home_address_1,
                contacts.home_address_2,
                contacts.home_city,
                contacts.home_state,
                contacts.home_country,
                contacts.home_zip_code,
                contacts.home_phone,
                contacts.home_fax,
                contacts.mobile_phone,
                contacts.email_address,
                contacts.website,
                contacts.lead_source,
                " . (pg_contact_unasked_ready() ? "IF((contacts.opt_in = '0') AND (contacts.opt_in_unasked = '1'), '', contacts.opt_in)" : "contacts.opt_in") . " AS opt_in,
                contacts.description,
                contacts.member_id,
                contacts.expiration_date,
                contacts.affiliate_approved,
                contacts.affiliate_name,
                contacts.affiliate_code,
                contacts.affiliate_commission_rate,
                contacts.salutation,
                contacts.suffix,
                " . $mail_status_sql . " AS mail_status
            FROM contacts
            WHERE contacts.id IN (" . implode(',', $ids) . ")", 'id');
    });

    echo "\xEF\xBB\xBF";
    print 'first_name,last_name,nickname,company,title,department,office_location,business_address_1,business_address_2,business_city,business_state,business_country,business_zip_code,business_phone,business_fax,home_address_1,home_address_2,home_city,home_state,home_country,home_zip_code,home_phone,home_fax,mobile_phone,email_address,website,lead_source,opt_in,description,member_id,expiration_date' . $output_affiliate_headings . ',salutation,suffix,mail_status' . "\n";

    // Contact text often comes from visitors (forms, sign-ups, orders), so a
    // text cell gets the formula guard (csv_cell()); the number and date
    // cells stay as they are, a guard would turn them into text.
    // opt_in is empty for a contact nobody asked: a 0 would be a refusal when
    // the file is imported.
    // mail_status is the kind that stops e-mail to the address (hard, soft,
    // complaint, manual), empty while it is mailed.
    $export_plain_columns = array('mail_status', 'opt_in', 'expiration_date', 'affiliate_approved', 'affiliate_commission_rate');

    foreach ($contacts as $row) {
        foreach ($row as $key => $value) {
            $row[$key] = '"' . (in_array($key, $export_plain_columns, true) ? escape_csv($value) : csv_cell($value)) . '"';
        }

        if (AFFILIATE_PROGRAM == true) {
            $output_affiliate_values = ',' . $row['affiliate_approved'] . ',' . $row['affiliate_name'] . ',' . $row['affiliate_code'] . ',' . $row['affiliate_commission_rate'];
        }

        print $row['first_name'] . ',' . $row['last_name'] . ',' . $row['nickname'] . ',' . $row['company'] . ',' . $row['title'] . ',' . $row['department'] . ',' . $row['office_location'] . ',' . $row['business_address_1'] . ',' . $row['business_address_2'] . ',' . $row['business_city'] . ',' . $row['business_state'] . ',' . $row['business_country'] . ',' . $row['business_zip_code'] . ',' . $row['business_phone'] . ',' . $row['business_fax'] . ',' . $row['home_address_1'] . ',' . $row['home_address_2'] . ',' . $row['home_city'] . ',' . $row['home_state'] . ',' . $row['home_country'] . ',' . $row['home_zip_code'] . ',' . $row['home_phone'] . ',' . $row['home_fax'] . ',' . $row['mobile_phone'] . ',' . $row['email_address'] . ',' . $row['website'] . ',' . $row['lead_source'] . ',' . $row['opt_in'] . ',' . $row['description'] . ',' . $row['member_id'] . ',' . $row['expiration_date'] . $output_affiliate_values . ',' . $row['salutation'] . ',' . $row['suffix'] . ',' . $row['mail_status'] . "\n";

        $number_of_contacts++;
    }

    db('COMMIT');
    pg_export_hold_ready();

    log_activity(lang(array('string'=>'{var:1} contacts were exported','vars'=>$number_of_contacts)), $_SESSION['sessionusername']);

    pg_export_hold_send(pg_csv_download_headers('contacts.csv'));
     
// if mass deletion is allowed and user requested to delete contacts, delete contacts
} elseif ((MASS_DELETION == true) && (($_GET['submit_data'] ?? '') == 'Delete Contacts')) {
    // Mass deletion is triggered by a GET form, so require the token to block forged links.
    validate_token_field();

    // Only the contacts the page showed, never the ones of a filter picked
    // elsewhere.
    if ($list_tab_state === null) {
        $liveform->mark_error('list_tab', lang('The filters of this list are no longer known, so nothing was changed. Check the list and try again.'));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . urlencode($filter));
        exit;
    }

    // Thousands of contacts take longer than a request is given; stopped half
    // way, the screen would say nothing of what was done.
    pg_time_limit(0);
    pg_ignore_user_abort(true);

    // get all contacts that need to be deleted
    $query =
        "SELECT contacts.id
        " . $list_filter['from_ids'] . "
        " . $list_filter['where'] . "
        GROUP BY contacts.id";
    $result = db_q($query, $list_filter['params']) or output_error('Query failed.');

    $number_of_contacts = mysqli_num_rows($result);

    $contacts = array();

    // loop through all contacts that need to be deleted, so they can be added to array
    while ($row = mysqli_fetch_assoc($result)) {
        $contacts[] = $row;
    }

    // Delete in chunks of 200: each chunk's rows are read before its deletes and
    // written to the Audit Trail after them, a delete line per contact.
    // A contact a user account or an ERP account holds, or whose order waits
    // for its invoice, stays and is told in the notice; the rest are deleted.
    $delete_refusals = array();
    pg_contact_left_behind_batch(true);

    foreach (array_chunk($contacts, 200) as $chunk) {
        $audit_ids = array();
        $chunk_refusals = pg_contact_delete_refusals(array_column($chunk, 'id'));
        $delete_refusals += $chunk_refusals;

        foreach ($chunk as $i => $contact) {
            if (isset($chunk_refusals[(int) $contact['id']])) {
                unset($chunk[$i]);
                continue;
            }

            $audit_ids[] = (int) $contact['id'];
        }

        $audit_before = pg_audit_fetch_many('contacts', $audit_ids);

        foreach ($chunk as $contact) {
            // delete contact
            $query = "DELETE FROM contacts WHERE id = ?";
            $result = db_q($query, array((string) $contact['id'])) or output_error('Query failed.');

            // delete contact references in contacts_contact_groups_xref
            $query = "DELETE FROM contacts_contact_groups_xref WHERE contact_id = ?";
            $result = db_q($query, array((string) $contact['id'])) or output_error('Query failed.');

            // delete contact references in opt_in
            $query = "DELETE FROM opt_in WHERE contact_id = ?";
            $result = db_q($query, array((string) $contact['id'])) or output_error('Query failed.');
        }

        pg_tax_exemptions_contact_deleted(array_column($chunk, 'id'));
        pg_audit_record_many('delete', 'contacts', $audit_before);
        pg_contact_left_behind($audit_before);
    }

    pg_contact_left_behind_batch(false);

    // The groups the delete ran on, as plain text: the log line keeps them
    // raw and the notice escapes them where they enter it.
    $contact_group_list = pg_contact_list_deleted_groups_label($advanced_filters, ($_SESSION['software']['view_contacts']['contact_groups'] ?? array()), $contact_groups_filter, $contact_groups);

    $number_of_contacts -= count($delete_refusals);

    if ($delete_refusals) {
        $liveform->add_warning(h(pg_contact_delete_refused_notice($delete_refusals, pg_contact_orders_may_name($user))));
    }

    // if at least one contact was deleted
    if ($number_of_contacts > 0) {
        log_activity(lang(array('string'=>'{var:1} contact(s) from contact group(s) ({var:2}) were deleted','vars'=>array(pg_format_number($number_of_contacts, 0), $contact_group_list))), $_SESSION['sessionusername']);

        $liveform->add_notice(lang(array('string'=>'{var:1} contact(s) from contact group(s) ({var:2}) were deleted','vars'=>array(pg_format_number($number_of_contacts, 0), h($contact_group_list)))));
    } else {
        $liveform->add_notice(lang('No contacts were deleted'));
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . urlencode($filter));

// else, if the user selected to merge contacts, then merge them
} elseif (($_GET['submit_data'] ?? '') == 'Merge Contacts') {
    // Mass merge is triggered by a GET form, so require the token to block forged links.
    validate_token_field();

    // The merge runs on the filter the request names, so the role is checked
    // here and not only on the duplicates view.
    if (!pg_contact_list_may_merge($user)) {
        log_activity(lang('access denied to merge contacts'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // Only the contacts the page showed, never the ones of a filter picked
    // elsewhere.
    if ($list_tab_state === null) {
        $liveform->mark_error('list_tab', lang('The filters of this list are no longer known, so nothing was changed. Check the list and try again.'));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . urlencode($filter));
        exit;
    }

    // Thousands of contacts take longer than a request is given; stopped half
    // way, the screen would say nothing of what was done.
    pg_time_limit(0);
    pg_ignore_user_abort(true);

    // Merges the contacts, then shows the screen with a notice. The view also
    // lists contacts that share only a phone number: a person merges those
    // (Merge Selected), never the whole view.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
    $contacts_to_merge = pg_contact_duplicates_to_merge($list_filter);
    $number_of_merged_contacts = merge_contacts($contacts_to_merge, $refused_groups);

    if ($number_of_merged_contacts > 0) {
        log_activity(pg_contact_merge_notice($number_of_merged_contacts, array()), $_SESSION['sessionusername']);
    }

    $liveform->add_notice(pg_contact_merge_notice($number_of_merged_contacts, $refused_groups));
    
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_contacts.php?filter=all_duplicate_contacts');

// else user did not request to export contacts or to merge contacts, so view contacts
} else {
    // get minimum year from oldest timestamp
    $oldest_year = date('Y', $oldest_timestamp);
    if (($_SESSION['software']['view_contacts']['start_year'] ?? '') < $oldest_year) {
        $oldest_year = ($_SESSION['software']['view_contacts']['start_year'] ?? '');
    }

    $this_year = date('Y');
    if (($_SESSION['software']['view_contacts']['stop_year'] ?? '') > $this_year) {
        $this_year = ($_SESSION['software']['view_contacts']['stop_year'] ?? '');
    }

    $years = array();

    // create html for year options
    for ($i = $oldest_year; $i <= $this_year; $i++) {
        $years[] = $i;
    }

    // The duplicates view has no Organize dialog, so nothing counted them yet.
    if ($contact_group_counts === null) {
        $contact_group_counts = pg_contact_group_counts(array_column($contact_groups, 'id'));
    }

    // if the advanced filters are not on, then prepare contact group picklist
    if ($advanced_filters == false) {
        $output_contact_group_options = '';

        // create contact group selection list
        foreach ($contact_groups as $contact_group) {
            // if the contact group is equal to selected contact group
            if ($contact_group['id'] == $contact_groups_filter) {
                $selected = ' selected="selected"';
            } else {
                $selected = '';
            }

            // get number of contacts in contact group
            $number_of_contacts = $contact_group_counts[(int) $contact_group['id']] ?? 0;

            $output_contact_group_options .= '<option value="' . $contact_group['id'] . '"' . $selected . '>' . h($contact_group['name']) . ' (' . pg_format_number($number_of_contacts, 0) . ')</option>';
        }

        // if user has a role that is greater than user role, then prepare to output [None] option
        if ($user['role'] < 3) {
            // if none contact group is selected
            if ($contact_groups_filter == '[' . lang('None') . ']') {
                $selected = ' selected="selected"';
            } else {
                $selected = '';
            }

            $number_of_contacts = get_number_of_contacts('[' . lang('None') . ']', $require_email = false);

            $output_contact_group_options ='<option value="[' . lang('None') . ']"' . $selected . '>[' . lang('None') . '] (' . pg_format_number($number_of_contacts, 0) . ')</option>' . $output_contact_group_options;
        }

        // if all contact group is selected
        if ($contact_groups_filter == '[' . lang('All') . ']') {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }

        $output_contact_group_options = '<option value="[' . lang('All') . ']"' . $selected . '>[' . lang('All') . ']</option>' . $output_contact_group_options;
    }
    
    // The list table driver prints the first rows; the next ones come from
    // its list_table_rows action (includes/panel/lists.php) as the list
    // scrolls. The duplicates view orders the copies of an address in PHP,
    // so its rows are printed at once, a page at a time (pg_contact_list_source()).
    $list_source = pg_contact_list_source($user, array('filter' => $filter, 'duplicates_page' => max(1, (int) (is_scalar($_GET['page'] ?? null) ? $_GET['page'] : 1))));

    if ($list_source !== null) {
        $list_source['params_out']['list_tab'] = $list_tab;
    }

    if ($list_source === null) {
        output_error(lang('Access denied'));
    }

    $list_page = pg_list_table_page($list_source, array(), null);

    if ($list_page === false) {
        output_error(lang('Query failed.'));
    }

    $output_duplicates_pager = '';

    // The count beside the title is the whole view's, not the page's.
    if ($list_source['duplicates_page']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
        $list_page['total'] = $list_source['duplicates_page']['total'];
        $output_duplicates_pager = pg_contact_duplicates_pager_html($list_source['duplicates_page'], $list_tab);
    }

    // "Export this view to Excel" of rows printed at once: this second GET
    // carries the session's ticket and answers with the file.
    if (isset($_GET['pg_list_view_export']) && is_string($_GET['pg_list_view_export']) && $list_source['all']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
        pg_list_view_export_printed($list_source, $list_page['rows']);
    }


    // if the advanced filters are off
    if ($advanced_filters == false) {
        // The duplicates view always looks in every group, so it shows no
        // group picker; set before the picker's markup is built.
        $show_hide_contact_group_select = ($filter == 'all_duplicate_contacts') ? ' d-none' : '';

        $output_contact_group_selection = '
        <div class="input-group input-group-sm w-auto'. $show_hide_contact_group_select .'">
            <label class="input-group-text material-icons" aria-hidden="true" title="' . lang('Group') . '" for="contact_group">groups</label>
            <select id="contact_group" aria-label="' . h(lang('Group')) . '" name="contact_group" class="form-control" title="' . lang('Group') . '" onchange="submit_form(\'search_form\')">' . $output_contact_group_options . '</select>
        </div>';
        $output_advanced_filters_value = 'true';
        $output_advanced_filters_label = lang('Add Advanced Filters');
        $output_advanced_filters = '';
        $advanced_filters_icon = 'bi-funnel';
    
        // the duplicates view has no advanced filters either
        $output_advanced_filters_class = ($filter == 'all_duplicate_contacts') ? ' d-none' : '';

    // else the advanced filters are on
    } else {
      
        $output_contact_group_selection = '';
        $output_advanced_filters_value = 'false';
        $output_advanced_filters_label = lang('Remove Advanced Filters');
        $advanced_filters_icon = 'bi-funnel-fill';
        $output_advanced_filters_class = ' active';
        $output_contact_groups = '';

        // if user has a role that is greater than user role, then prepare to output [None] option
        if ($user['role'] < 3) {
            // if none contact group is selected
            if ((is_array(($_SESSION['software']['view_contacts']['contact_groups'] ?? array())) == true) && (in_array('[' . lang('None') . ']', ($_SESSION['software']['view_contacts']['contact_groups'] ?? array())) == true)) {
                $checked = ' checked="checked"';
            } else {
                $checked = '';
            }

            $output_contact_groups .= '<div class="form-field"><input type="checkbox" name="contact_groups[]" id="contact_group_[' . lang('None') . ']" value="[' . lang('None') . ']"' . $checked . ' class="check multiselect-checkbox" /><label class="" for="contact_group_[' . lang('None') . ']"> [' . lang('None') . '] (' . pg_format_number(get_number_of_contacts('[' . lang('None') . ']', $require_email = false), 0) . ')</label></div>';
        }

        foreach ($contact_groups as $contact_group) {
            // get number of contacts in contact group
            $number_of_contacts = $contact_group_counts[(int) $contact_group['id']] ?? 0;

            // if this contact group should be checked
            if ((is_array(($_SESSION['software']['view_contacts']['contact_groups'] ?? array())) == true) && (in_array($contact_group['id'], ($_SESSION['software']['view_contacts']['contact_groups'] ?? array())) == true)) {
                $checked = ' checked="checked"';
            } else {
                $checked = '';
            }

            $output_contact_groups .= '<div class="form-field"><input type="checkbox" name="contact_groups[]" id="contact_group_' . $contact_group['id'] . '" value="' . $contact_group['id'] . '"' . $checked . ' class="check multiselect-checkbox" /><label class="" for="contact_group_' . $contact_group['id'] . '"> ' . h($contact_group['name']) . ' (' . pg_format_number($number_of_contacts, 0) . ')</label></div>';
        }

        // If the Opt in status is not on display the opt in select box.
        if ($filter != 'my_subscribers') {
            // only the chosen status is marked
            $opt_in_status_any_selected = '';
            $opt_in_status_opt_in_selected = '';
            $opt_in_status_opt_out_selected = '';

            switch (($_SESSION['software']['view_contacts']['opt_in_status'] ?? '')) {
                case 'any':
                        $opt_in_status_any_selected = ' selected="selected"';
                    break;
                case 'opt_in':
                        $opt_in_status_opt_in_selected = ' selected="selected"';
                    break;
                case 'opt_out':
                        $opt_in_status_opt_out_selected = ' selected="selected"';
                    break;
            }

            // Output select box.
            $output_opt_status = '
                <select class="form-control" id="opt_in_status" name="opt_in_status"><option value="any"' . $opt_in_status_any_selected . '>' . lang('Any') . '</option><option value="opt_in"' . $opt_in_status_opt_in_selected . '>' . lang('Opt-In') . '</option><option value="opt_out"' . $opt_in_status_opt_out_selected . '>' . lang('Opt-Out') . '</option></select>';
        } else {
            $output_opt_status = '
                <input value="' . h(lang('Opt-In')) . '" type="text" class="form-control disabled" disabled="disabled" id="opt_in_status" name="fake_opt_in_status" />';
        }

        // If any of the Membership filters are not on.
        if (isset($membership_filter) == false) {
            // prepare selection for membership status pick list; only the
            // chosen one is marked
            $membership_status_any_selected = '';
            $membership_status_member_or_expired_member_selected = '';
            $membership_status_member_selected = '';
            $membership_status_expired_member_selected = '';
            $membership_status_unregistered_member_selected = '';
            $membership_status_non_member_selected = '';

            switch (($_SESSION['software']['view_contacts']['membership_status'] ?? '')) {
                case 'any':
                    $membership_status_any_selected = ' selected="selected"';
                    break;

                case 'member':
                    $membership_status_member_or_expired_member_selected = ' selected="selected"';
                    break;

                case 'active_member':
                    $membership_status_member_selected = ' selected="selected"';
                    break;

                case 'expired_member':
                    $membership_status_expired_member_selected = ' selected="selected"';
                    break;

                case 'unregistered_member':
                    $membership_status_unregistered_member_selected = ' selected="selected"';
                    break;

                case 'non_member':
                    $membership_status_non_member_selected = ' selected="selected"';
                    break;
            }

            $output_membership_status = '
                <div class="col-12 sm:col-6 md:col-12 my-1">
                    <label for="membership_status" class="form-label">' . lang('Status') . '</label>
                    <select class="form-control" id="membership_status" name="membership_status">
                        <option value="any"' . $membership_status_any_selected . '>' . lang('Any') . '</option>
                        <option value="member"' . $membership_status_member_or_expired_member_selected . '>' . lang('Member') . '</option>
                        <option value="active_member"' . $membership_status_member_selected . '>' . lang('Active Member') . '</option>
                        <option value="expired_member"' . $membership_status_expired_member_selected . '>' . lang('Expired Member') . '</option>
                        <option value="unregistered_member"' . $membership_status_unregistered_member_selected . '>' . lang('Unregistered Member') . '</option>
                        <option value="non_member"' . $membership_status_non_member_selected . '>' . lang('Non-Member') . '</option>
                    </select>
                </div>';
        } else {
            $output_membership_status = '
                <div class="col-12 sm:col-6 md:col-12 my-1">
                    <label for="membership_status" class="form-label">' . lang('Status') . '</label>
                    <input value="' . $membership_status_label . '" type="text" class="form-control disabled" disabled="disabled" id="membership_status" name="fake_membership_status" />
                </div>';
        }

        if (AFFILIATE_PROGRAM == true) {
            $output_affiliate =
                '<div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('Affiliate') . '</h5></div>
                <div class="col-12 sm:col-6 md:col-12 my-1">
                    <label for="affiliate_name" class="form-label">' . lang('Affiliate Name') . '</label>
                    <input type="text" id="affiliate_name" name="affiliate_name" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['affiliate_name'] ?? '')) . '"/>
                </div>
                <div class="col-12 sm:col-6 md:col-12 my-1">
                    <label for="affiliate_code" class="form-label">' . lang('Affiliate Code') . '</label>
                    <input type="text" id="affiliate_code" name="affiliate_code" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['affiliate_code'] ?? '')) . '"/>
                </div>';
        }




        $output_advanced_filters =
            '<div class="advanced_filters advanced-filter-bar" id="advanced_filters">
                ' . pg_advanced_filters_head('view_contacts.php?advanced_filters=' . $output_advanced_filters_value . '&filter=' . urlencode($filter) . '&list_tab=' . urlencode($list_tab), $output_advanced_filters_label, 0) . '
                <form class="advanced-filter-body disable_shortcut" id="search_advanced" action="view_contacts.php" method="get">
                    ' . pg_list_tab_field($list_tab) . '
                    <input type="hidden" name="filter" value="' . h($filter) . '">
                    <input type="hidden" name="contact_groups_sent" value="1">
                    <div class="advanced-filter-scroll"><div class="row">
                        <div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('Contact Groups') . '</h5></div>
                        <div class="col-12 md:col-12 my-1">
                            <div class="card multiselect-checkbox-container rounded-0">
                                <div class="card-header border-0 bg-reset">
                                    <div class="form-field">
                                        <div class="switch"><input id="multiselect-checkbox-checker-0" class="multiselect-checkbox-checker" type="checkbox"></div>
                                        <label for="multiselect-checkbox-checker-0" class="">' . lang('Select All') . '</label>
                                    </div>
                                </div>
                                <div class="card-body overflow-auto" style="max-height:200px">
                                    <input type="hidden" name="contact_groups" value="" />
                                    ' . $output_contact_groups . '
                                </div>
                            </div>
                        </div>

                        <div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('General') . '</h5></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="salutation" class="pg-field-label">' . lang('Salutation') . '</label>
                            <input type="text" id="salutation" name="salutation" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['salutation'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="first_name" class="pg-field-label">' . lang('First Name') . '</label>
                            <input type="text" id="first_name" name="first_name" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['first_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="last_name" class="pg-field-label">' . lang('Last Name') . '</label>
                            <input type="text" id="last_name" name="last_name" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['last_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="suffix" class="pg-field-label">' . lang('Suffix') . '</label>
                            <input type="text" id="suffix" name="suffix" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['suffix'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="nickname" class="pg-field-label">' . lang('Nickname') . '</label>
                            <input type="text" id="nickname" name="nickname" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['nickname'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="company" class="pg-field-label">' . lang('Company') . '</label>
                            <input type="text" id="company" name="company" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['company'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="title" class="pg-field-label">' . lang('Title') . '</label>
                            <input type="text" id="title" name="title" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['title'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="department" class="pg-field-label">' . lang('Department') . '</label>
                            <input type="text" id="department" name="department" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['department'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="office_location" class="pg-field-label">' . lang('Office Location') . '</label>
                            <input type="text" id="office_location" name="office_location" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['office_location'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_phone" class="pg-field-label">' . lang('Business Phone') . '</label>
                            <input type="text" id="business_phone" name="business_phone" class="form-control" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['view_contacts']['business_phone'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_phone" class="pg-field-label">' . lang('Home Phone') . '</label>
                            <input type="text" id="home_phone" name="home_phone" class="form-control" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['view_contacts']['home_phone'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="mobile_phone" class="pg-field-label">' . lang('Mobile Phone') . '</label>
                            <input type="text" id="mobile_phone" name="mobile_phone" class="form-control" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['view_contacts']['mobile_phone'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_fax" class="pg-field-label">' . lang('Business Fax') . '</label>
                            <input type="text" id="business_fax" name="business_fax" class="form-control" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['view_contacts']['business_fax'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_fax" class="pg-field-label">' . lang('Home Fax') . '</label>
                            <input type="text" id="home_fax" name="home_fax" class="form-control" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['view_contacts']['home_fax'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="email_address" class="pg-field-label">' . lang('Email') . '</label>
                            <input type="text" id="email_address" name="email_address" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['email_address'] ?? '')) . '" maxlength="100" inputmode="email" spellcheck="false" autocapitalize="off" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="opt_in_status" class="pg-field-label">' . lang('Opt-In Status') . '</label>
                            ' . $output_opt_status . '
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="website" class="pg-field-label">' . lang('Website') . '</label>
                            <input type="text" id="website" name="website" class="form-control" inputmode="url" spellcheck="false" autocapitalize="off" value="' . h(($_SESSION['software']['view_contacts']['website'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="lead_source" class="pg-field-label">' . lang('Lead Source') . '</label>
                            <input type="text" id="lead_source" name="lead_source" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['lead_source'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="description" class="pg-field-label">' . lang('Description') . '</label>
                            <input type="text" id="description" name="description" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['description'] ?? '')) . '"/>
                        </div>

                        <div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('Business') . '</h5></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_address_1" class="pg-field-label">' . lang('Address') . ' 1</label>
                            <input type="text" id="business_address_1" name="business_address_1" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['business_address_1'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_address_2" class="pg-field-label">' . lang('Address') . ' 2</label>
                            <input type="text" id="business_address_2" name="business_address_2" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['business_address_2'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_city" class="pg-field-label">' . lang('City') . '</label>
                            <input type="text" id="business_city" name="business_city" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['business_city'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_state" class="pg-field-label">' . lang('State') . '</label>
                            <input type="text" id="business_state" name="business_state" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['business_state'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_zip_code" class="pg-field-label">' . lang('Zip Code') . '</label>
                            <input type="text" id="business_zip_code" name="business_zip_code" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['business_zip_code'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="business_country" class="pg-field-label">' . lang('Country') . '</label>
                            <input type="text" id="business_country" name="business_country" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['business_country'] ?? '')) . '"/>
                        </div>

                        <div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('Home') . '</h5></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_address_1" class="pg-field-label">' . lang('Address') . ' 1</label>
                            <input type="text" id="home_address_1" name="home_address_1" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['home_address_1'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_address_2" class="pg-field-label">' . lang('Address') . ' 2</label>
                            <input type="text" id="home_address_2" name="home_address_2" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['home_address_2'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_city" class="pg-field-label">' . lang('City') . '</label>
                            <input type="text" id="home_city" name="home_city" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['home_city'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_state" class="pg-field-label">' . lang('State') . '</label>
                            <input type="text" id="home_state" name="home_state" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['home_state'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_zip_code" class="pg-field-label">' . lang('Zip Code') . '</label>
                            <input type="text" id="home_zip_code" name="home_zip_code" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['home_zip_code'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="home_country" class="pg-field-label">' . lang('Country') . '</label>
                            <input type="text" id="home_country" name="home_country" class="form-control" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['view_contacts']['home_country'] ?? '')) . '"/>
                        </div>

                        <div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('Membership') . '</h5></div>
                        ' . $output_membership_status . '
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="member_id" class="pg-field-label">' . h(MEMBER_ID_LABEL) . '</label>
                            <input type="text" id="member_id" name="member_id" class="form-control" value="' . h(($_SESSION['software']['view_contacts']['member_id'] ?? '')) . '"/>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="expiration_date" class="pg-field-label">' . lang('Membership Expiration Date') . '</label>
                            <input type="text" id="expiration_date" name="expiration_date" class="form-control' . ($expiration_filter_invalid ? ' is-invalid' : '') . '" value="' . h(($_SESSION['software']['view_contacts']['expiration_date'] ?? '')) . '" data-pg-date' . ($expiration_filter_invalid ? ' aria-invalid="true" aria-describedby="expiration_date_error"' : '') . ' />
                            ' . ($expiration_filter_invalid ? '<div id="expiration_date_error" class="invalid-feedback">' . h(lang('The date is not valid.')) . '</div>' : '') . '
                            ' . get_date_picker_format() . pg_fields_script() . '
                        </div>
                        
                        ' . $output_affiliate . '
                        
                        <div class="col-12"><h5 class="pg-group-label mt-7 mb-3">' . lang('Date Range') . '</h5></div>
                        <fieldset class="col-12" data-pg-date-selects>
                            <legend class="pg-field-label">' . lang('Start') . '</legend>
                            <select class="form-control my-1" name="start_month" aria-label="' . h(lang('Month')) . '">' . select_month(($_SESSION['software']['view_contacts']['start_month'] ?? '')) . '</select>
                            <div class="input-group input-group-sm">
                                <select class="form-control my-1" name="start_day" aria-label="' . h(lang('Day')) . '">' . select_day(($_SESSION['software']['view_contacts']['start_day'] ?? '')) . '</select>
                                <select class="form-control my-1" name="start_year" aria-label="' . h(lang('Year')) . '">' . select_year($years, ($_SESSION['software']['view_contacts']['start_year'] ?? '')) . '</select>
                            </div>
                        </fieldset>
                        <fieldset class="col-12" data-pg-date-selects>
                            <legend class="pg-field-label">' . lang('End') . '</legend>
                            <select class="form-control my-1" name="stop_month" aria-label="' . h(lang('Month')) . '">' . select_month(($_SESSION['software']['view_contacts']['stop_month'] ?? '')) . '</select>
                            <div class="input-group input-group-sm">
                                <select class="form-control my-1" name="stop_day" aria-label="' . h(lang('Day')) . '">' . select_day(($_SESSION['software']['view_contacts']['stop_day'] ?? '')) . '</select>
                                <select class="form-control my-1" name="stop_year" aria-label="' . h(lang('Year')) . '">' . select_year($years, ($_SESSION['software']['view_contacts']['stop_year'] ?? '')) . '</select>
                            </div>
                        </fieldset>
                    </div></div>
                    ' . pg_advanced_filters_foot() . '
                </form>
            </div>';
            


            
    }

    $output_delete_contacts_button = '';

    // if mass deletion is allowed, then prepare to output delete contacts button
    if (MASS_DELETION == true) {
        $output_delete_contacts_button = '
        <div class="btn-group btn-group-sm">
            <button type="submit" name="submit_data" value="Delete Contacts" class="pg-button pg-button-ghost fg-emphasis-danger" data-confirm-content="' . lang('WARNING: All contacts that match the filters will be permanently deleted. This includes contacts from all result pages that might exist. Please make sure that you perform an update to the filters before you attempt to delete. An update will allow you to see which contacts will be deleted before you actually delete them. If you would like to continue with the deletion, please click OK. Otherwise, please click Cancel.') . '"><span class="bi bi-trash3-fill" aria-hidden="true"></span>' . lang(array('string'=>'Delete All Contacts') ) . '</button>
        </div>';
    }
    
    $output_modify_selected_buttons = '';
    $output_contact_groups_toggle = '';

    // The groups column is shown or hidden from the toolbar; the duplicates
    // view always shows it.
    if ($filter != 'all_duplicate_contacts') {
        $groups_shown = (($_SESSION['software']['view_contacts']['show_contact_groups'] ?? '') == true);
        $groups_label = $groups_shown ? lang('Hide Contact Groups') : lang('Show Contact Groups');
        $output_contact_groups_toggle = '<a class="pg-icon-button' . ($groups_shown ? ' active' : '') . '" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php?filter=' . h(urlencode($filter)) . '&amp;show_contact_groups=' . ($groups_shown ? 'false' : 'true') . '&amp;list_tab=' . h(urlencode($list_tab)) . '" title="' . h($groups_label) . '" aria-label="' . h($groups_label) . '"><i class="bi bi-collection" aria-hidden="true"></i></a>';
    }

    // The duplicates view merges; the others opt in and out. These sit in
    // the list's selection bar, shown while rows are selected, and post the
    // selection to edit_contacts.php.
    if ($filter == 'all_duplicate_contacts') {
        // The contacts are read for the question only when a number of this
        // site has been given again.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
        $output_merge_left = pg_contact_since_all() ? pg_contact_merge_left_text(pg_contact_merge_left_count(pg_contact_duplicates_to_merge($list_filter), false)) : '';
        $output_merge_left = ($output_merge_left !== '') ? ' ' . h($output_merge_left) : '';
        // How many member numbers go, where two of one address differ.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_member_id.php');
        $output_merge_member_ids = pg_contact_merge_member_ids_met() ? pg_contact_merge_member_ids_count_text(pg_contact_duplicates_to_merge($list_filter)) : '';
        $output_merge_left = (($output_merge_member_ids !== '') ? ' ' . h($output_merge_member_ids) : '') . $output_merge_left;
        $output_merge_contacts_button = '
         <div class="btn-group btn-group-sm">
             <button type="submit" name="submit_data" value="Merge Contacts" class="pg-button pg-button-ghost fg-emphasis-warning" data-confirm-content="' . lang('WARNING: All contacts that match the filters will be permanently merged together. This includes contacts from all result pages that might exist. Please make sure that you perform an update to the filters before you attempt to merge. An update will allow you to see which contacts will be merged before you actually merge them. If you would like to continue with the merge, please click OK. Otherwise, please click Cancel.') . ' ' . h(lang('Different notes (Description) of one person are all kept, one under the other.') . ' ' . lang('An address whose contacts have different first names is left as it is.') . ' ' . lang('Contacts that share only a phone number are left as they are: select them and use Merge Selected.')) . $output_merge_left . '"><span class="material-icons" aria-hidden="true">healing</span>' . lang(array('string'=>'Merge') ) . '</button>
         </div>';
        
        $output_modify_selected_buttons = '<button type="button" value="Merge Selected" class="btn btn-sm btn-solid theme-warning" data-confirm-ask="merge_question" data-confirm-content="' . h(pg_contact_merge_selected_text()) . '"><i class="bi bi-bandaid me-1" aria-hidden="true"></i>' . lang('Merge Selected') . '</button>';
    } else {
        $output_modify_selected_buttons = '<button type="button" value="Opt-In Selected" class="btn btn-sm btn-solid theme-secondary" data-confirm-content="' . h(lang(array('string'=>'WARNING: The selected {var:1} will be opted-in.','vars'=>array(lang('contacts'))))) . '"><i class="bi bi-record-circle me-1" aria-hidden="true"></i>' . lang('Opt-In Selected') . '</button>'
            . '<button type="button" value="Opt-Out Selected" class="btn btn-sm btn-solid theme-secondary" data-confirm-content="' . h(lang(array('string'=>'WARNING: The selected {var:1} will be opted-out.','vars'=>array(lang('contacts'))))) . '"><i class="bi bi-circle me-1" aria-hidden="true"></i>' . lang('Opt-Out Selected') . '</button>';
    }

    $output_bulk_buttons = $output_organize_selected_button . $output_modify_selected_buttons
        . '<button type="button" value="Delete Selected" class="btn btn-sm btn-solid theme-danger" data-confirm-content="' . h(lang(array('string'=>'WARNING: Selected {var:1} will be permanently deleted.','vars'=>array(lang('contacts'))))) . '"><i class="bi bi-trash me-1" aria-hidden="true"></i>' . lang('Delete Selected') . '</button>';

    // The list named to the assistant: its heading and the picked group by
    // its name; the advanced filters' free text stays on the screen.
    $view_contacts_group = '';

    if (($contact_groups_filter !== '[' . lang('All') . ']') && ($contact_groups_filter !== '')) {
        $view_contacts_group = ($contact_groups_filter === '[' . lang('None') . ']') ? lang('None') : '';

        foreach ($contact_groups as $contact_group) {
            if ((string) $contact_group['id'] === (string) $contact_groups_filter) {
                $view_contacts_group = (string) $contact_group['name'];
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_view(lang($heading), array(lang('Group') => $view_contacts_group));

    $output .=
    pg_page_shell(
        array(
            'title'=> lang($heading),
            'extra classes'=>'contact pg-measure-list',
            'icon'=>'contact', 
            'heading'=>lang($heading),
            'heading_description' => ($subheading ?? lang('Everyone in the contact database')),
                    
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                ' . pg_screen_toolbar(array(
                    'primary'   => '<a class="pg-button pg-button-fill" href="add_contact.php?send_to=' . h(urlencode(REQUEST_URL)) . '"><span class="bi bi-plus-circle" aria-hidden="true"></span>' . lang(array('string'=>'Create') ) . '</a>',
                    'secondary' => '<form id="export_form" class="disable_shortcut d-inline-block" method="get">
                            ' . get_token_field() . pg_list_tab_field($list_tab) . '
                            <input type="hidden" name="filter" value="' . h($filter) . '">
                            <div class="btn-group btn-group-sm">
                                <a class="pg-button pg-button-ghost" href="import_contacts.php?send_to=' . h(urlencode(REQUEST_URL)) . '"><span class="bi bi-box-arrow-in-right" aria-hidden="true"></span>' . lang(array('string'=>'Import') ) . '</a>
                                <button type="submit" name="submit_data" value="Export Contacts" class="pg-button pg-button-ghost"><span class="bi bi-file-earmark-arrow-down" aria-hidden="true"></span>' . lang(array('string'=>'Export') ) . '</button>
                                ' . pg_list_excel_button() . '
                            </div>
                            ' . $output_merge_contacts_button . $output_delete_contacts_button . '
                        </form>',
                    'search'    => array(
                        '<label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search">
                            <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-ghost" data-pg-list-search="view_contacts" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '">
                        </label>',
                        $output_contact_groups_toggle,
                        ((($filter != 'all_duplicate_contacts') && ($filter != 'hot_contacts')) ? pg_list_sort_menu('view_contacts.php', $sort_columns, $sort_levels, $sort_default, array('filter' => $filter, 'list_tab' => $list_tab)) : ''),
                        '<form id="search_form" action="view_contacts.php" method="get" class="search_form disable_shortcut">
                            ' . pg_list_tab_field($list_tab) . '
                            <div class="input-group input-group-sm w-auto">
                                <label class="input-group-text material-icons" aria-hidden="true" title="' . lang('Content that viewed') . '" for="filter">visibility</label>
                                <select id="filter" name="filter" aria-label="' . h(lang('Content that viewed')) . '" class="form-control" title="' . lang('Content that viewed') . '" onchange="submit_form(\'search_form\')">' . get_filter_options($filters_in_array, $filter) . '</select>
                            </div>
                            ' . $output_contact_group_selection . '
                        </form>',
                        '<a class="pg-icon-button' . $output_advanced_filters_class . '" title="' . $output_advanced_filters_label . '" aria-label="' . $output_advanced_filters_label . '" href="view_contacts.php?advanced_filters=' . $output_advanced_filters_value . '&amp;filter=' . h(urlencode($filter)) . '&amp;list_tab=' . h(urlencode($list_tab)) . '"><i class="bi ' . $advanced_filters_icon . '" aria-hidden="true"></i></a>',
                    ),
                    'view'      => (($show_hide_date_range === '') ? pg_period_nav('view_contacts.php', ($_SESSION['software']['view_contacts'] ?? array()), array(
                        'day'   => array($decrease_day, $current_day, $increase_day),
                        'week'  => array($decrease_week, $current_week, $increase_week),
                        'month' => array($decrease_month, $current_month, $increase_month),
                        'year'  => array($decrease_year, $current_year, $increase_year),
                    ), $output_date_range_time, '', array('filter' => $filter, 'list_tab' => $list_tab)) : ''),
                ), array('class' => 'navigation')) . '
                ' . $output_advanced_filters . '
                <form name="form" action="edit_contacts.php" method="post" class="view_orders">
                    ' . get_token_field() . '
                    <input type="hidden" name="action" />
                    <input type="hidden" name="add_to_contact_groups" />
                    <input type="hidden" name="remove_from_contact_groups" />
                    <input type="hidden" name="selection" />
                    <input type="hidden" name="list_params" value="' . h(encode_json(array('filter' => $filter, 'list_tab' => $list_tab))) . '" />
                    <input type="hidden" name="send_to" value="' . h(REQUEST_URL) . '" />
                    ' . $output_duplicates_pager . '
                    ' . pg_list_table_html($list_source, $list_page, lang($heading), $output_bulk_buttons) . '
                </form>
            </div>
        </div>
</main>
' . $output_organize_dialog . ((($filter == 'hot_contacts') && pg_contact_list_hot_remind($user)) ? pg_contact_list_hot_remind_dialog() : '') . '
<script>
    // The selected-row actions post what the list has selected
    // (edit_contacts.php resolves it with the list\'s own query and the
    // user\'s rights).
    (function () {
        var root = document.querySelector(\'.pg-list-table[data-pg-list-table="view_contacts"]\');

        if (root) {
            root.addEventListener(\'pg-list-table:selection\', function (event) {
                document.form.selection.value = JSON.stringify(event.detail.payload);
            });
        }
    }());
</script>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
' . output_footer();

    echo $output;

    $liveform->remove_form('view_contacts');
}