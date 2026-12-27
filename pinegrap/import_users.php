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

pg_ini_set('max_execution_time', '9999');

// A file over post_max_size empties the whole request; say so instead of
// drawing the form again as if nothing had been sent.
pg_upload_refuse_discarded_body();
include_once('liveform.class.php');
include_once('includes/user_permissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
$liveform = new liveform('import_users');
$liveform_view_users = new liveform('view_users');
$user = validate_user();
validate_area_access($user, 'manager');

if (!$_POST) {
    // What is drawn as chosen: the defaults, or what was posted when a file
    // was refused (the liveform keeps the fields), so the operator only picks
    // the corrected file again.
    $posted_fields = array();

    foreach (($_SESSION['software']['liveforms']['import_users'][0] ?? array()) as $field => $entry) {
        if (is_array($entry) && isset($entry['value'])) {
            $posted_fields[$field] = $entry['value'];
        }
    }

    $choices = pg_user_import_choices($posted_fields);
    $chosen = $choices['selected'];

    $on = function ($field, $value) use ($choices) {
        return isset($choices['values'][$field]) && ($choices['values'][$field] === $value);
    };

    // Selection markup for the permission panels. Imported users all get the
    // same rights, so nothing here is per-user.
    $permission_panels = array(
        'edit_tree'      => get_acl_folder_tree('edit', 0, 0, array(), $chosen['edit']),
        'page_types'     => get_page_type_checkboxes_and_labels($choices['page_types']),
        'common_regions' => get_checkboxes_for_items_user_can_edit('common_regions', $chosen['common_region']),
        'shared_components' => get_checkboxes_for_items_user_can_edit('shared_components', $chosen['shared_component']),
        'menus'          => get_checkboxes_for_items_user_can_edit('menus', $chosen['menu']),
        'view_tree'      => get_date_picker_format() . get_acl_folder_tree('view', 0, 0, array(), $chosen['view'], '', array(), $choices['expiry']),
    );

    if (FORMS === true) {
        $permission_panels['manage_forms_switch'] = pg_user_permission_switch(
            'manage_forms', 'yes', $on('manage_forms', 'yes'), lang('Reach the data submitted through forms'));
    }

    if (CALENDARS === true) {

        $output_calendars = '';

        $result = mysqli_query(db::$con, "SELECT id, name FROM calendars ORDER BY name") or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $output_calendars .= '<div class="form-field"><input type="checkbox" name="calendar_' . $row['id'] . '" id="calendar_' . $row['id'] . '" value="1" class="check multiselect-checkbox"' . (in_array((string) $row['id'], $chosen['calendar'], true) ? ' checked="checked"' : '') . ' /><label class="" for="calendar_' . $row['id'] . '"> ' . h($row['name']) . '</label></div>';
        }

        $permission_panels['calendars'] = $output_calendars;
    }

    if (ECOMMERCE === true) {

        $output_commerce_switches =
            pg_user_permission_switch('view_card_data', '1', $on('view_card_data', '1'), lang('View card data'))
            . pg_user_permission_switch('manage_ecommerce_reports', '1', $on('manage_ecommerce_reports', '1'), lang('Manage commerce reports'), lang('Order reports and the shipping report.'));

        if (ECOMMERCE_OFFLINE_PAYMENT == TRUE) {
            $output_commerce_switches .= pg_user_permission_switch('set_offline_payment', '1', $on('set_offline_payment', '1'), lang('Set the offline payment option on orders'));
        }

        $permission_panels['commerce_switches'] = $output_commerce_switches;
    }

    if (defined('ERP_ENABLED') && ERP_ENABLED) {

        // manage_erp is the gate and is rendered by the row itself; only the two
        // rights that sit behind it belong in the panel.
        $permission_panels['erp_switches'] =
            pg_user_permission_switch('manage_erp_cash', '1', $on('manage_erp_cash', '1'), lang('See cash and bank'), lang('Balances, receipts and payments.'))
            . pg_user_permission_switch('manage_erp_settings', '1', $on('manage_erp_settings', '1'), lang('Change ERP settings'), lang('Numbering, default accounts and the Parasut connection.'))
            . (pg_user_has_erp_readonly_column() ? pg_user_permission_switch('manage_erp_readonly', '1', $on('manage_erp_readonly', '1'), lang('Read only (accountant)'), lang('Every ERP screen to read and the accountant\'s pack to download; nothing can be issued, paid or changed.')) : '');
    }

    if (pg_user_permission_ws_available()) {
        $permission_panels['workspace_switches'] = pg_user_permission_ws_switches($choices['values']);
    }

    if (ADS === true) {
        $permission_panels['ad_regions'] = get_checkboxes_for_items_user_can_edit('ad_regions', $chosen['ad_region']);
    }

    // Contact groups, used twice on this screen: the groups the imported users
    // may manage (a permission panel) and the groups they are imported into (a
    // card of their own).
    $contact_groups = db_items("SELECT id, name FROM contact_groups ORDER BY name");

    // A group filled by rules may be given to an account, but no contact is
    // imported into it.
    $dynamic_contact_groups = pg_audience_dynamic_group_ids();

    $output_contact_groups = '';
    $output_contact_groups_for_contact = '';

    if ($contact_groups) {

        foreach ($contact_groups as $contact_group) {

            $output_contact_groups .= '<div class="form-field"><input type="checkbox" name="contact_group_' . $contact_group['id'] . '" id="contact_group_' . $contact_group['id'] . '" value="1" class="check multiselect-checkbox"' . (in_array((string) $contact_group['id'], $chosen['contact_group'], true) ? ' checked="checked"' : '') . ' /><label class="" for="contact_group_' . $contact_group['id'] . '">' . h($contact_group['name']) . '</label></div>';

            if (in_array((int) $contact_group['id'], $dynamic_contact_groups, true)) {
                continue;
            }

            $output_contact_groups_for_contact .= '
            <div class="col-12 md:col-6 xl:col-4 my-1">
                <div class="form-field">
                    <div class="switch"><input type="checkbox" name="contact_group_for_contact_' . $contact_group['id'] . '" id="contact_group_for_contact_' . $contact_group['id'] . '" value="1" class=""' . (in_array((string) $contact_group['id'], $chosen['contact_group_for_contact'], true) ? ' checked="checked"' : '') . '/></div>
                    <label class="" for="contact_group_for_contact_' . $contact_group['id'] . '"> ' . h($contact_group['name']) . '</label>
                </div>
            </div>';
        }
    }

    $permission_panels['contact_groups'] = $output_contact_groups;

    // A site without a static contact group has nothing to import into, so
    // the card is left out rather than drawn empty.
    $output_contact_groups_card = '';

    if ($output_contact_groups_for_contact !== '') {
        $output_contact_groups_card = '
                    <div class="card mb-5">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('Select Contact Groups to Import into') . '</h2>
                        </div>
                        <div class="card-body">
                            <div class="form-text mt-0 mb-3">' . h(lang('The contacts put into a group start the campaign profiles and Workspace flows that follow joining it.')) . '</div>
                            <div class="row">
                                ' . $output_contact_groups_for_contact . '
                            </div>
                        </div>
                    </div>';
    }

    $permission_ui = pg_user_permission_ui(array(
        'values' => $choices['values'],
        'panels' => $permission_panels,
        'counts' => $choices['counts'],
        // "May use assistants": on, or as a refused file's form had it.
        'assistants' => $choices['use_assistants'],
    ));

    $output_hidden_role  = '';
    $role_cards_disabled = false;

    // A manager may only import users, so the picker is read-only and the role
    // travels in a hidden field - a disabled control posts nothing.
    if ($user['role'] == 2) {
        $output_hidden_role  = '<input type="hidden" name="role" value="3" />';
        $role_cards_disabled = true;
    }

    $output_badge_label_info = '';
    $output_badge_label_placeholder = lang('Badge Label');

    // If there is a default badge label in the site settings,
    // then output info about how field can be left blank for default.
    if (BADGE_LABEL != '') {
        $output_badge_label_info = '<div class="form-text">(' . lang('leave blank for default') . ': "' . h(BADGE_LABEL) . '")</div>';
        $output_badge_label_placeholder = h(BADGE_LABEL);
    }

    echo
    pg_page_shell(
        array(
            'title'=> lang('Import Users'),
            'extra classes'=>'users pg-measure-edit pg-measure-single',
            'icon'=>'account', 
            'heading'=>lang('Import Users'),
            'heading_description' => lang('Import new users and their contacts, give them a role and rights, and optionally e-mail each one a link to set a password.'),
            'cancel' => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_users.php')),
        
            'breadcrumb' => array(array('label' => lang('Users'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_users.php')), array('label' => lang('Import Users'))),
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . pg_list_run_notes('users', $user) . '
                
                <form name="form" enctype="multipart/form-data" action="import_users.php" method="post">
                    ' . get_token_field() . '
                    ' . $output_hidden_role . '
                    <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />
                    ' . pg_user_form_layout('
                    <div class="card mb-5">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('Import CSV') . '</h2>
                        </div>
                        <div class="card-body">
                            <label for="file" class="form-label">' . lang('Select Formatted Text File to Upload') . '</label>
                            ' . $liveform->output_field(array('type'=>'file', 'name'=>'file', 'size'=>'60', 'id'=>'file', 'class'=>'form-control', 'required'=>'required')) . '
                            <div class="form-text">' . lang('The first row holds the column names: email_address (or email) is required, username is optional, and the other columns fill the contact, such as first_name, last_name and company.') . '</div>
                            ' . (pg_user_permission_assistants_available() ? '<div class="form-text">' . h(lang('A use_assistants column sets "May use assistants" for each row with yes or no; an empty cell follows the switch on this screen.')) . '</div>' : '') . pg_sheet_import_hint() . pg_upload_limit_hint() . '
                            ' . pg_csv_set_field($liveform->get_field_value('encoding'), true) . '
                            ' . pg_import_dates_line() . '
                            ' . pg_contact_import_opt_in_switch() . '
                        </div>
                    </div>

                    <div class="card mb-5">
                        <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3 row-gap-1">
                            <h2 class="pg-title-section mb-0">' . lang('Role') . '</h2>
                            <span class="small fw-normal fg-secondary">' . lang('Every imported user gets this role and these rights.') . '</span>
                        </div>
                        <div class="card-body">
                            ' . pg_user_role_cards($choices['role'], $user['role'], $role_cards_disabled) . pg_user_rights_summary() . '
                        </div>
                    </div>

                    <div class="card mb-5">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('Account') . '</h2>
                        </div>
                        <div class="card-body">
                            <div class="row g-5">
                                <div class="col-12 md:col-6">
                                    <label for="home_page" class="form-label">' . lang('User Start Page') . '</label>
                                    ' . pg_picker_field('page', 'home_page', $choices['home_page']) . pg_picker_script() . '
                                    <div class="form-text">' . lang('Opened after signing in.') . '</div>
                                </div>
                                <div class="col-12 md:col-3">
                                    <label class="form-label" for="reward_points">' . lang('Reward Program, Reward Points') . '</label>
                                    <input type="number" min="0" max="4294967295" step="1" class="form-control" id="reward_points" name="reward_points" value="' . h($choices['reward_points']) . '"/>
                                </div>
                                <div class="col-12">
                                    <div class="form-field">
                                        <div class="switch"><input type="checkbox" id="badge" name="badge" value="1" class="collapse-switcher" data-bs-target="#badge_row"' . ($choices['badge'] ? ' checked="checked"' : '') . '/></div>
                                        <label class="" for="badge">' . lang('Show badge next to username') . '</label>
                                    </div>
                                    <div class="collapse ms-7 mt-1' . ($choices['badge'] ? ' show' : '') . '" id="badge_row" style="max-width:22rem">
                                        <input type="text" name="badge_label" placeholder="' . $output_badge_label_placeholder . '" id="badge_label" aria-label="' . h(lang('Badge Label')) . '" class="form-control form-control-sm" value="' . h($choices['badge_label']) . '" size="20" maxlength="100" />
                                        ' . $output_badge_label_info . '
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    ' . pg_user_form_rights_cards($permission_ui['rows'], $permission_ui['assistants']) . '
                    ' . $output_contact_groups_card, '
                    <div class="card mb-5">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('Password') . '</h2>
                        </div>
                        <div class="card-body">
                            <div class="form-field">
                                <div class="switch"><input type="checkbox" id="notify_user" name="notify_user" value="1" class=""' . ($choices['notify_user'] ? ' checked="checked"' : '') . '/></div>
                                <label class="" for="notify_user">' . lang('Notify User: e-mail a link to set a password') . '</label>
                            </div>
                        </div>
                    </div>', '
                                        <button type="submit" name="submit_import" value="Import" class="btn my-1  btn-solid theme-success " ><span class="material-icons me-3">file_upload</span><span class="pg-btn-label" >' . lang(array('string'=>'Import Users') ) . '</span></button>') . '

                    ' . $permission_ui['panels'] . '
                </form>
                ' . pg_contact_import_opt_in_script('import_users.php') . '
                ' . pg_import_dates_script('import_users.php') . '
            </div>
        </div>
    
</main>' .
    output_footer();
    
    $liveform->remove_form('import_users');

} else {
    // The form asks about the chosen file before the import, in JSON.
    if (isset($_POST['read_headings'])) {
        pg_contact_import_answer_headings('convert_column_name');
    }

    if (isset($_POST['read_dates'])) {
        pg_import_dates_answer(function ($headings) {
            return pg_contact_import_date_readers($headings, 'convert_column_name');
        });
    }

    validate_token_field();

    // An import that was cut off is continued, begun again or given up; else a
    // file was sent. What follows checks the choices of either.
    $run = pg_list_run_answer('users', $user);
    $handle = null;

    if ($run && ($run['refusal'] !== '')) {
        $liveform->mark_error('general_error', h($run['refusal']));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php');
        exit();
    }

    if ($run && ($run['answer'] === 'drop')) {
        $liveform_view_users->add_notice(h(lang('The import was given up. The rows that were done stay.')));
        go(PATH . SOFTWARE_DIRECTORY . '/view_users.php');
    }

    // Only a whole number from 0 to 3 is a role: text such as 'abc' would
    // cast to 0 (administrator). A form that sends no role imports users.
    $_POST['role'] = pg_user_form_role($_POST['role'] ?? null, 3);

    if ($_POST['role'] === null) {
        log_activity(lang('access denied because user does not have access to create a user with the requested role'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // if editor is not an administrator and the editor's role is less than or equal to the role that the editor is trying to set, then output error
    if (($user['role'] != 0) && ($user['role'] >= $_POST['role'])) {
        log_activity(lang('access denied because user does not have access to create a user with the requested role'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // A checked private folder whose date is not one stops here, before
    // anything is written; a date already gone is named after the import.
    $past_expiry_folders = pg_user_form_check_expiry_dates($_POST);
    $rights_left_out = pg_user_form_rights_left_out(0, $_POST['role'] ?? 3, $_POST, $user);

    // The points and the badge label are checked here: a lenient server
    // would clamp or cut them and the import would still report success.
    $reward_points = pg_user_form_reward_points($_POST['reward_points'] ?? null);

    if ($reward_points === null) {
        $liveform->mark_error('reward_points', h(lang(array('string' => '{var:1} is invalid', 'vars' => lang('Reward Points')))) . '.');
    }

    if (!pg_user_form_text_fits($_POST['badge_label'] ?? '')) {
        $liveform->mark_error('badge_label', h(lang(array('string' => '{var:1} is too long.', 'vars' => lang('Badge Label')))));
    }

    if ($liveform->check_form_errors()) {
        $liveform->add_fields_to_session();
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
        exit();
    }
    
    if (!$run) {
        // A workbook comes in as the CSV file of its chosen sheet.
        $sheet_refusal = pg_sheet_import_upload('file', lang('Import Users'));

        if ($sheet_refusal !== '') {
            $liveform->mark_error('file', h($sheet_refusal));

            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
            exit();
        }

        // if no file was uploaded
        if (empty($_FILES['file']['name'])) {
            $liveform->mark_error('file', lang('Please select a file.'));

            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
            exit();
        }

        $upload_limits = pg_upload_limits();
        $upload_refusal = pg_upload_file_refusal($_FILES['file'], $upload_limits['file_max']);

        if ($upload_refusal !== '') {
            $liveform->mark_error('file', h($upload_refusal));

            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
            exit();
        }

        // get file handle for uploaded CSV file
        $handle = pg_csv_open($_FILES['file']['tmp_name'], $open_error, pg_csv_set_posted(), $csv_read);

        if (!$handle) {
            $liveform->mark_error('file', h(pg_csv_open_message($open_error, $csv_read)));

            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
            exit();
        }

        // The header line says which separator the file uses (Excel in Turkish
        // writes ';').
        $separator = pg_csv_read_separator($handle);
        // get column names from first row of CSV file
        $columns = fgetcsv($handle, 100000, $separator, '"', '\\');

        // if file is empty
        if (!$columns) {
            $liveform->mark_error('file', lang('The file was empty.'));
            fclose($handle);

            // Redirect user back to the import_users page
            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
            exit();
        }

        $run = pg_list_run_file('users', $user, $_FILES['file'], $columns, '\\', lang('Import Users'), $csv_read);

        if ($run['refusal'] !== '') {
            $liveform->mark_error('file', h($run['refusal']));

            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
            exit();
        }
    }

    $columns = $run['head']['columns'];

    // create array with column field names
    $column_names = pg_contact_import_columns($columns, 'convert_column_name');

    // The email_address and username columns are optional; their key stays null
    // when the CSV does not contain them.
    $email_address_key = null;
    $username_key = null;

    // The columns that say whether somebody agreed to commercial e-mail, or
    // refused it: all of them are read.
    $consent_columns = pg_contact_import_consent_columns($columns, $column_names);

    // Headings the import does not know, named in the result.
    $unknown_headings = array();

    foreach ($column_names as $key => $value) {
        if (($value === FALSE) && !in_array($key, $consent_columns['refuses'], true)) {
            $unknown_headings[] = $columns[$key];
        }
    }

    // One file column per contact field: a later heading for the same field
    // ('Email Address' after 'email') is left out and named in the result,
    // as the contact insert would name the column twice and fail after the
    // user was written.
    $unique_columns = pg_import_unique_columns($column_names);
    $column_names = $unique_columns['columns'];
    $repeated_headings = array();

    foreach ($unique_columns['repeated'] as $key) {
        if (!in_array($key, $consent_columns['asks'], true)) {
            $repeated_headings[] = $columns[$key];
        }
    }

    // "May use assistants" is read for each row and is no contact field.
    $use_assistants_key = array_search('use_assistants', $column_names, true);

    if ($use_assistants_key !== false) {
        unset($column_names[$use_assistants_key]);
    } else {
        $use_assistants_key = null;
    }

    foreach ($column_names as $key => $value) {
        // if column is email_address, then store key location for email_address
        if ($value == 'email_address') {
            $email_address_key = $key;
        }
        
        // if column is username, then store key location for username
        if ($value == 'username') {
            $username_key = $key;
        }
    }
    
    // Every user needs an e-mail address, so a file without the column
    // (a heading such as 'E-posta') cannot be imported.
    if ($email_address_key === null) {
        $liveform->mark_error('file', h(lang(array('string' => 'The file has no e-mail address column (email_address), so no user could be imported. Headings found: {var:1}', 'vars' => array(pg_csv_headings_text($columns))))));

        $liveform->add_fields_to_session();
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
        exit();
    }

    // Return a CSV cell as a string, or '' when the column is missing from the file or the row.
    $import_cell = function ($row, $key) {
        return (($key !== null) && isset($row[$key])) ? (string) $row[$key] : '';
    };

    // Setup variables
    $users_to_be_imported = array();
    $invalid_emails_count = 0;
    $invalid_email_list = '';
    $pre_existing_emails_count = 0;
    $pre_existing_email_list = '';
    $pre_existing_users_count = 0;
    $pre_existing_user_list = '';
    $import_user_error = false;

    // Rows without an e-mail address, as array(line, reason).
    $missing_email_lines = array();

    // The rows to check: the file's, or the kept ones when the import begins
    // again. One that is continued was checked as it began, and the users it
    // made since would be found on file. Blank rows are not among them.
    if ($run['answer'] === 'go') {
        $rows = array();
    } else {
        $rows = $handle ? pg_list_run_csv_rows($handle, $separator, '\\', 1 + pg_csv_row_lines($columns)) : pg_list_run_kept_rows($run['token']);
    }

    // loops through all rows of data in CSV file, by the line each starts on
    foreach ($rows as $line => $row) {
        $current_import_user_error = false;

        // A row an erasure of personal data took out of the kept file.
        if ($row === null) {
            $users_to_be_imported[$line] = $row;
            continue;
        }

        // The e-mail address and user name as the writing loop below reads
        // them, trimmed: a cell pasted from a spreadsheet often carries a
        // space, and an untrimmed check refused the whole file over it (or
        // passed " admin" here only to skip it there for the wrong reason).
        $row_email_address = pg_email_address_pasted(trim($import_cell($row, $email_address_key)));
        $row_username = pg_email_one_spelling(trim($import_cell($row, $username_key)));

        // If there is an email address in this row, then continue.
        if ($row_email_address != '') {
            // An address or user name longer than its column is named by
            // line: a strict server refused the INSERT halfway through the
            // file, a lenient one cut it past the in-use checks below.
            foreach (pg_user_import_row_problems($row_email_address, $row_username) as $length_problem) {
                $missing_email_lines[] = array($line, $length_problem);
                $current_import_user_error = true;
                $import_user_error = true;
            }

            // Validate email
            if (validate_email_address($row_email_address) == FALSE) {
                $invalid_emails_count ++;
                if ($invalid_email_list) {
                    $invalid_email_list .= ', ';
                }
                $invalid_email_list .= $row_email_address;
                $current_import_user_error = true;
                $import_user_error = true;
            }

            // If there is a username in this row, then check if the username
            // is already in use.
            if ($row_username != '') {
                // Check if the username is already in use
                $result = db_q("SELECT user_id FROM user WHERE (" . pg_email_address_sql('user_username', $row_username) . ") OR (" . pg_email_address_sql('user_email', $row_username) . ")") or output_error('Query failed');
                if (mysqli_num_rows($result) > 0)
                {
                    $pre_existing_users_count ++;
                    if ($pre_existing_user_list) {
                        $pre_existing_user_list .= ', ';
                    }
                    $pre_existing_user_list .= $row_username;
                    $current_import_user_error = true;
                    $import_user_error = true;
                }
            }

            // Check if the email_address is already in use
            $result = db_q("SELECT user_id FROM user WHERE (" . pg_email_address_sql('user_email', $row_email_address) . ") OR (" . pg_email_address_sql('user_username', $row_email_address) . ")") or output_error('Query failed');
            if (mysqli_num_rows($result) > 0)
            {
                $pre_existing_emails_count ++;
                if ($pre_existing_email_list) {
                    $pre_existing_email_list .= ', ';
                }
                $pre_existing_email_list .= $row_email_address;
                $current_import_user_error = true;
                $import_user_error = true;
            }

            if ($current_import_user_error === false) {
                // If there are no errors, then prepare to add user. The key
                // is the file line, to name the row if it is skipped.
                $users_to_be_imported[$line] = $row;
            }

        // Otherwise there is not an email address in this row: the file is
        // refused, naming the line.
        } else {
            $missing_email_lines[] = array($line, lang('There is no e-mail address.'));
            $import_user_error = true;
        }
        
    }

    // If there is an error, mark it and redirect the user
    if ($import_user_error) {
        $combined_errors = '';
        
        // Rows without an e-mail address, by line.
        if ($missing_email_lines) {
            $combined_errors .= '<p>' . lang('There are errors in your .csv file. Please check each users format and then try again.') . '<br>' . implode('<br>', array_map('h', pg_csv_problem_list($missing_email_lines))) . '</p>';
        }

        // If there were emails that had an invalid format
        if ($invalid_emails_count > 0) {
            $combined_errors .= '<p>' . lang(array('string'=>'{var:1} email address(es) were invalid. ({var:2})','vars'=>array($invalid_emails_count,htmlspecialchars($invalid_email_list, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')))) . '</p>';
        }
        
        // If there were users that already exist
        if ($pre_existing_users_count > 0) {
            $combined_errors .= '<p>' . lang(array('string'=>'{var:1} user name(s) already exist. ({var:2})','vars'=>array($pre_existing_users_count,htmlspecialchars($pre_existing_user_list, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')))) . '</p>';
        }
        
        // If there were email addresses that already exist.
        if ($pre_existing_emails_count > 0) {
            $combined_errors .= '<p>' . lang(array('string'=>'{var:1} email address(es) already exist. ({var:2})','vars'=>array($pre_existing_emails_count,htmlspecialchars($pre_existing_email_list, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')))) . '</p>';
        }
        
      
        
        // Mark the errors.
        $liveform->mark_error('general_error', '<h4 class="alert-heading">' . lang('The file you selected could not be imported because of the following error(s)') . ':</h4>' . $combined_errors);
        
        // Forward them back to the import users screen.
        $liveform->add_fields_to_session();
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
        exit();
    }

    // A file with only its headings (or blank rows) has nothing to import:
    // it is refused with that reason instead of "0 users were imported" as
    // a success.
    if (!$users_to_be_imported && ($run['answer'] !== 'go')) {
        $liveform->mark_error('file', h(lang('The file has no rows under its headings, so no user was imported.')));

        $liveform->add_fields_to_session();
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_users.php?send_to=' . urlencode((string) ($_REQUEST['send_to'] ?? '')));
        exit();
    }

    $contact_groups = db_items("SELECT id FROM contact_groups WHERE " . pg_audience_hand_sql());

    $contact_groups_for_contact = array();

    foreach ($contact_groups as $contact_group) {
        // If contact group was checked, add contact group to array.
        if (($_POST['contact_group_for_contact_' . $contact_group['id']] ?? '') == 1) {
            $contact_groups_for_contact[] = $contact_group;
        }
    }

    // The text columns' lengths, so a longer cell is cut with a word in the
    // result.
    $contact_column_lengths = pg_import_column_lengths(db_items("SHOW COLUMNS FROM contacts"));
    $no_way_in = '';

    // Without an Opt In column in the file the screen's switch counts.
    $opt_in_from_file = in_array('opt_in', $column_names, true);
    $opt_in_agreed = $_POST['opt_in_agreed'] ?? '';

    $keys = array_merge(array_keys($column_names), $consent_columns['asks'], $consent_columns['refuses'], ($use_assistants_key === null) ? array() : array($use_assistants_key));
    $run_refusal = pg_list_run_begin($run, $users_to_be_imported, $keys, array(
        'created' => 0,
        // The accounts written, and the contacts, the opted-in ones among
        // them named again.
        'users' => array(),
        'contacts' => array(),
        'opted_in' => array(),
        // The contact cells changed on the way in, and the rows skipped
        // because their e-mail address or user name is taken, as array(line,
        // reason).
        'problems' => array(),
        'skipped' => array(),
        // The users whose "New Account" e-mail could not be sent, and the one
        // whose e-mail is being sent.
        'unsent' => array(),
        'mailing' => array(),
        // Contacts the file made opted in whose address opted out earlier,
        // and ones on file before that a no in the file opted out.
        'kept_opted_out' => 0,
        'opted_out_on_file' => 0,
        // Rows whose Opt In cell said neither yes nor no.
        'silent' => 0,
        // Contacts created and not yet in the audit trail, which names who
        // imported them; written in batches.
        'audit' => array(),
        // The contact group rows written, announced once a group after the
        // file.
        'joins' => array(),
        'announced' => array(),
    ));

    if ($run_refusal !== '') {
        output_error(h($run_refusal) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // What the import changes in its result is noted with the row, so that
    // one that is cut off goes on with it: see pg_list_run_apply().
    $note = function (...$change) use (&$run) {
        pg_list_run_note($run, $change);
    };

    // Loop through the valid users and import them
    while ($entry = pg_list_run_next($run)) {
        $line = $entry['line'];
        $user_to_be_imported = $entry['cells'];

        // Deleted while the import stood still: it is not made again.
        if (pg_list_run_gone($run, $line)) {
            continue;
        }

        $username = pg_email_one_spelling(trim($import_cell($user_to_be_imported, $username_key)));
        $email_address = pg_email_address_pasted(trim($import_cell($user_to_be_imported, $email_address_key)));

        // The account an earlier try of this row wrote is not written again.
        $made_user = ($run['resumed'] && empty($run['past_users'])) ? pg_list_run_user_made($run, $email_address, $user['id']) : null;

        // If the username in the CSV file was blank,
        // then create a username by using everything before "@" in the email address,
        // and, if necessary, add numbers to the end to make it unique.
        if ($made_user) {
            $username = $made_user['user_username'];
        } elseif ($username == '') {
            $username = strtok($email_address, '@');
            $username = get_unique_username($username);
        }

        // If a user in the db already has the same username or email,
        // then don't add this user, and skip to the next one.
        if (
            !$made_user
            && db_value(
                "SELECT user_id
                FROM user
                WHERE
                    (" . pg_email_address_sql('user_username', $username) . ")
                    OR (" . pg_email_address_sql('user_username', $email_address) . ")
                    OR (" . pg_email_address_sql('user_email', $username) . ")
                    OR (" . pg_email_address_sql('user_email', $email_address) . ")")
        ) {
            if (!pg_list_run_was($run, array('>', 'skipped'))) {
                $note('>', 'skipped', array($line, $run['resumed']
                    ? lang(array('string' => 'The e-mail address or user name of this row ({var:1}) is already in use, so the user was not imported.', 'vars' => array($email_address)))
                    : lang(array('string' => 'The e-mail address or user name of this row ({var:1}) is already used by an earlier row of the file, so the user was not imported.', 'vars' => array($email_address)))));
            }

            $contact_row = pg_user_import_contact_row($user_to_be_imported, $column_names, $columns, $contact_column_lengths);

            $contact_opt_in = pg_contact_import_row_opt_in(pg_contact_import_consent_values($contact_row['values'], $user_to_be_imported, $consent_columns), $opt_in_agreed);

            if ($contact_opt_in['silent']) {
                $note('+', 'silent');
            }

            if ($contact_opt_in['refused']) {
                pg_list_run_refuse($run, $email_address, 0);
            }

            continue;
        }

        $random_password = get_random_string(array(
            'type' => 'lowercase_letters',
            'length' => 10));

        $sql_set_page_type_columns = '';
        $sql_set_page_type_values = '';
            
        // if forms are enabled, then set the sql to update the set page type columns that are associated with this feature
        if (FORMS == true) {
            $sql_set_page_type_columns .= 
                " user_set_page_type_custom_form,
                user_set_page_type_custom_form_confirmation,
                user_set_page_type_form_list_view,
                user_set_page_type_form_item_view,
                user_set_page_type_form_view_directory,";
            
            $sql_set_page_type_values .= 
                " '" . escape($_POST['set_page_type_custom_form'] ?? '') . "',
                '" . escape($_POST['set_page_type_custom_form_confirmation'] ?? '') . "',
                '" . escape($_POST['set_page_type_form_list_view'] ?? '') . "',
                '" . escape($_POST['set_page_type_form_item_view'] ?? '') . "',
                '" . escape($_POST['set_page_type_form_view_directory'] ?? '') . "',";
        }
        
        // if calendars are enabled, then set the sql to update the set page type columns that are associated with this feature
        if (CALENDARS == true) {
            $sql_set_page_type_columns .= 
                " user_set_page_type_calendar_view,
                user_set_page_type_calendar_event_view,";
            
            $sql_set_page_type_values .= 
                " '" . escape($_POST['set_page_type_calendar_view'] ?? '') . "',
                '" . escape($_POST['set_page_type_calendar_event_view'] ?? '') . "',";
        }
        
        // if ecommerce is enabled, then set the sql to update the set page type columns that are associated with this feature
        if (ECOMMERCE == true) {
            $sql_set_page_type_columns .= 
                " user_set_page_type_catalog,
                user_set_page_type_catalog_detail,
                user_set_page_type_express_order,
                user_set_page_type_order_form,
                user_set_page_type_shopping_cart,
                user_set_page_type_shipping_address_and_arrival,
                user_set_page_type_shipping_method,
                user_set_page_type_billing_information,
                user_set_page_type_order_preview,
                user_set_page_type_order_receipt,";
            
            $sql_set_page_type_values .= 
                " '" . escape($_POST['set_page_type_catalog'] ?? '') . "',
                '" . escape($_POST['set_page_type_catalog_detail'] ?? '') . "',
                '" . escape($_POST['set_page_type_express_order'] ?? '') . "',
                '" . escape($_POST['set_page_type_order_form'] ?? '') . "',
                '" . escape($_POST['set_page_type_shopping_cart'] ?? '') . "',
                '" . escape($_POST['set_page_type_shipping_address_and_arrival'] ?? '') . "',
                '" . escape($_POST['set_page_type_shipping_method'] ?? '') . "',
                '" . escape($_POST['set_page_type_billing_information'] ?? '') . "',
                '" . escape($_POST['set_page_type_order_preview'] ?? '') . "',
                '" . escape($_POST['set_page_type_order_receipt'] ?? '') . "',";
        }
        
        // Modern password hash plus the algo stamp; see pg_password_insert_fragments().
        $sql_password = pg_password_insert_fragments($random_password);

        // The workspace rights, when their columns exist.
        $sql_ws_columns = pg_user_permission_ws_sql('columns');
        $sql_ws_values = pg_user_permission_ws_sql('values');

        // The ERP's read-only right, when its column exists.
        $sql_erp_readonly_column = pg_user_erp_readonly_sql('columns');
        $sql_erp_readonly_value = pg_user_erp_readonly_sql('values');

        // The "Packing only" right, when its column exists.
        $sql_packing_column = pg_user_packing_sql('columns');
        $sql_packing_value = pg_user_packing_sql('values');

        // "May use assistants": the row's cell, an empty one as the form's
        // switch (on unless switched off there).
        $sql_assistants_column = '';
        $sql_assistants_value = '';

        if (pg_user_permission_assistants_available()) {
            $form_assistants = pg_user_permission_assistants_posted($_POST);
            $sql_assistants_column = 'use_assistants,';
            $sql_assistants_value = "'" . pg_user_import_use_assistants($import_cell($user_to_be_imported, $use_assistants_key), $form_assistants !== 0) . "',";
        }

        // insert row into user table
        $user_id = $made_user ? (int) $made_user['user_id'] : pg_user_insert(
            "user_username,
                user_email,
                user_password,
                {$sql_password['algo_column']}
                user_role,
                user_home,
                user_badge,
                user_badge_label,
                user_reward_points,
                user_manage_contacts,
                user_manage_visitors,
                user_create_pages,
                user_delete_pages,
                user_manage_forms,
                user_manage_calendars,
                user_manage_emails,
                user_manage_ecommerce,
                user_view_card_data,
                manage_ecommerce_reports,
                manage_erp,
                manage_erp_cash,
                manage_erp_settings,
                $sql_erp_readonly_column
                $sql_packing_column
                $sql_assistants_column
                $sql_ws_columns
                user_set_offline_payment,
                user_publish_calendar_events,
                user_set_page_type_email_a_friend,
                user_set_page_type_folder_view,
                user_set_page_type_photo_gallery,
                $sql_set_page_type_columns
                user_timestamp,
                user_user",
            "'" . escape($username) . "',
                '" . escape($email_address) . "',
                " . $sql_password['password'] . ",
                {$sql_password['algo_value']}
                '" . escape($_POST['role'] ?? '') . "',
                '" . (int) ($_POST['home_page'] ?? 0) . "',
                '" . escape($_POST['badge'] ?? '') . "',
                '" . escape($_POST['badge_label'] ?? '') . "',
                '" . (int) $reward_points . "',
                '" . escape($_POST['manage_contacts'] ?? '') . "',
                '" . escape($_POST['manage_visitors'] ?? '') . "',
                '" . escape($_POST['create_pages'] ?? '') . "',
                '" . escape($_POST['delete_pages'] ?? '') . "',
                '" . escape($_POST['manage_forms'] ?? '') . "',
                '" . escape($_POST['manage_calendars'] ?? '') . "',
                '" . escape($_POST['manage_emails'] ?? '') . "',
                '" . escape($_POST['manage_ecommerce'] ?? '') . "',
                '" . escape($_POST['view_card_data'] ?? '') . "',
                '" . e($_POST['manage_ecommerce_reports'] ?? '') . "',
                '" . e($_POST['manage_erp'] ?? '') . "',
                '" . e($_POST['manage_erp_cash'] ?? '') . "',
                '" . e($_POST['manage_erp_settings'] ?? '') . "',
                $sql_erp_readonly_value
                $sql_packing_value
                $sql_assistants_value
                $sql_ws_values
                '" . escape($_POST['set_offline_payment'] ?? '') . "',
                '" . escape($_POST['publish_calendar_events'] ?? '') . "',
                '" . escape($_POST['set_page_type_email_a_friend'] ?? '') . "',
                '" . escape($_POST['set_page_type_folder_view'] ?? '') . "',
                '" . escape($_POST['set_page_type_photo_gallery'] ?? '') . "',
                $sql_set_page_type_values
                UNIX_TIMESTAMP(),
                '$user[id]'");

        $run['past_users'] = !$made_user;
        $note('=', 'users', $user_id, 1);

        // An earlier try of the row gave all the rights, or a part of them
        // that is given anew.
        $rights_given = pg_list_run_was($run, array('=', 'rights')) !== null;

        if ($made_user && !$rights_given) {
            pg_list_run_user_rights_undo($user_id);
        }

        // The same post-insert stamps a user created on the add-user screen
        // gets: the creation date offers read, the notification history marked
        // read so the first sign-in does not open onto every past announcement,
        // and the password age (written after the INSERT so the column list
        // stays valid on a schema that predates the 2026.4.4 step).
        if (!$rights_given) {
            pg_user_created_stamp($user_id);

            include_once(dirname(__FILE__) . '/includes/notifications.php');
            pg_notification_seed_user($user_id);

            if (pg_user_has_password_changed_at()) {
                db("UPDATE user SET user_password_changed_at = UNIX_TIMESTAMP() WHERE user_id = '" . e($user_id) . "'");
            }
        }

        // insert data into aclfolder table, but for the folders whose files the
        // person importing may not open (pg_folders_right_refused_ids())
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
        $refused_folder_ids = $refused_folder_ids ?? array_merge(pg_folders_right_refused_ids(db_values("SELECT folder_id FROM folder"), $user), pg_folders_hidden_ids($user));
        $result = mysqli_query(db::$con, "SELECT folder_id FROM folder") or output_error('Query failed');
        while (!$rights_given && ($row = mysqli_fetch_array($result)))
        {
            $folder_id = $row['folder_id'];

            if (in_array((int) $folder_id, $refused_folder_ids, true)) {
                continue;
            }

            $folder_rights = pg_user_form_folder_rights($_POST, $folder_id);
            $rights = $folder_rights['rights'];
            $sql_expiration_date = $folder_rights['expiration_date'];

            $result2 = db_q("INSERT INTO aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights, expiration_date) VALUES (?, ?, ?, ?)", array((string) $user_id, (string) $folder_id, (string) $rights, (string) $sql_expiration_date)) or output_error('Query failed');
        }

        // if user that was created has a user role, then prepare to assign access to various items for user
        if (($_POST['role'] == 3) && !$rights_given) {
            // get all common regions
            $query = "SELECT cregion_id FROM cregion";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            
            $common_regions = array();
            
            while ($row = mysqli_fetch_assoc($result)) {
                $common_regions[] = $row;
            }
            
            // loop through all common regions and input them if they were selected
            foreach ($common_regions as $common_region) {
                // if common region was selected for user to be given access to, give access to common region
                if (($_POST['common_region_' . $common_region['cregion_id']] ?? '') == 1) {
                    $query =
                        "INSERT INTO users_common_regions_xref (
                            user_id,
                            common_region_id)
                        VALUES (
                            ?,
                            ?)";
                    $result = db_q($query, array((string) $user_id, (string) $common_region['cregion_id'])) or output_error('Query failed.');
                }
            }
            
            // the shared components opened to content editors the user was given
            pg_save_shared_component_grants($user_id, $_POST);

            // get all menus
            $query = "SELECT id FROM menus";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            
            $menus = array();
            
            while ($row = mysqli_fetch_assoc($result)) {
                $menus[] = $row;
            }
            
            // loop through all menus and input them if they were selected
            foreach ($menus as $menu) {
                // if menu was selected for user to be given access to, give access to menu
                if (($_POST['menu_' . $menu['id']] ?? '') == 1) {
                    $query =
                        "INSERT INTO users_menus_xref (
                            user_id,
                            menu_id)
                        VALUES (
                            ?,
                            ?)";
                    $result = db_q($query, array((string) $user_id, (string) $menu['id'])) or output_error('Query failed.');
                }
            }
            
            // if manage contacts or manage e-mails was checked, check to see which contact groups the user needs to be given access to
            if ((($_POST['manage_contacts'] ?? '') == 'yes') || (($_POST['manage_emails'] ?? '') == 'yes')) {
                // loop through all contact groups
                foreach ($contact_groups as $contact_group) {
                    // if contact group was selected for user to be given access to, give access to user to contact group
                    if (($_POST['contact_group_' . $contact_group['id']] ?? '') == 1) {
                        $query =
                            "INSERT INTO users_contact_groups_xref (
                                user_id,
                                contact_group_id)
                            VALUES (
                                ?,
                                ?)";
                        $result = db_q($query, array((string) $user_id, (string) $contact_group['id'])) or output_error('Query failed.');
                    }
                }
            }
            
            // if manage calendars was checked, check to see which calendars the user needs to be given access to
            if (($_POST['manage_calendars'] ?? '') == 'yes') {
                // get all calendars
                $query = "SELECT id FROM calendars";
                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                
                $calendars = array();
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $calendars[] = $row;
                }
                
                // loop through all calendars
                foreach ($calendars as $calendar) {
                    // if calendar was selected for user to be given access to, give access to user to calendar
                    if (($_POST['calendar_' . $calendar['id']] ?? '') == 1) {
                        $query =
                            "INSERT INTO users_calendars_xref (
                                user_id,
                                calendar_id)
                            VALUES (
                                ?,
                                ?)";
                        $result = db_q($query, array((string) $user_id, (string) $calendar['id'])) or output_error('Query failed.');
                    }
                }
            }

            // If ads are enabled, then store access.
            if (ADS === true) {
                // get all ad regions
                $query = "SELECT id FROM ad_regions";
                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                
                $ad_regions = array();
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $ad_regions[] = $row;
                }
                
                // loop through all ad regions and input them if they were selected
                foreach ($ad_regions as $ad_region) {
                    // if ad region was selected for user to be given access to, give access to ad region
                    if (($_POST['ad_region_' . $ad_region['id']] ?? '') == 1) {
                        $query =
                            "INSERT INTO users_ad_regions_xref (
                                user_id,
                                ad_region_id)
                            VALUES (
                                ?,
                                ?)";
                        $result = db_q($query, array((string) $user_id, (string) $ad_region['id'])) or output_error('Query failed.');
                    }
                }
            }
        }

        $note('=', 'rights', $user_id, 1);

        // The contact's cells, each problem named with the row's line.
        $contact_row = pg_user_import_contact_row($user_to_be_imported, $column_names, $columns, $contact_column_lengths);
        $contact_opt_in = pg_contact_import_row_opt_in(pg_contact_import_consent_values($contact_row['values'], $user_to_be_imported, $consent_columns), $opt_in_agreed);

        if ($contact_opt_in['silent']) {
            $note('+', 'silent');
        }

        $contact_opt_in = pg_contact_import_hold_refusal($contact_opt_in, $email_address, $opt_in_from_file);

        if ($contact_opt_in['held']) {
            $note('+', 'kept_opted_out');
        }

        $contact_column_list = '';
        $contact_data_list = '';

        foreach ($contact_opt_in['values'] as $column => $value) {
            $contact_column_list .= $column . ', ';
            $contact_data_list .= "'" . escape($value) . "', ";
        }

        foreach (array_merge($contact_row['problems'], pg_contact_import_consent_problems($user_to_be_imported, $consent_columns, $columns)) as $problem) {
            $note('>', 'problems', array($line, $problem));
        }

        $contact_column_list .= 'user, timestamp';
        $contact_data_list .= "'$user[id]', UNIX_TIMESTAMP()";

        // The contact an earlier try of the row wrote, or a new one.
        $made_contact = $made_user
            ? ((int) $made_user['user_contact'] ?: pg_list_run_contact_made($run, pg_list_run_contact_texts($user_to_be_imported, array_diff($column_names, array('username')), $columns, $contact_column_lengths), $user['id']))
            : 0;

        if (!$made_contact) {
            db("INSERT INTO contacts ($contact_column_list) VALUES ($contact_data_list)");
        }

        $contact_id = $made_contact ?: (int) mysqli_insert_id(db::$con);
        $note('=', 'contacts', $contact_id, 1);
        $opted_in = ($contact_opt_in['values']['opt_in'] === '1');

        if (isset($contact_opt_in['values']['affiliate_approved'])) {
            pg_affiliate_codes_open_for($contact_id, $user['id']);
        }

        // If there is an existing contact with this email address
        // that is currently opted-out, then opt-out the new contact also.
        if (db_value("SELECT id FROM contacts WHERE " . pg_contact_refused_sql() . " AND (" . pg_email_address_sql('email_address', $email_address) . ") AND (id != '$contact_id')")) {
            db("UPDATE contacts SET opt_in = 0" . pg_contact_answered_sql() . " WHERE id = '$contact_id'");

            if ($opted_in) {
                $note('+', 'kept_opted_out');
                $opted_in = false;
            }
        }

        // One that an earlier try wrote may be opted out by now.
        $opted_in = $opted_in && (!$made_contact || (pg_contact_import_stored($contact_id)['opt_in'] === '1'));

        $note('>', 'audit', $contact_id);

        if ($opted_in) {
            $note('=', 'opted_in', $contact_id, 1);
        }

        if ($opted_in && !$opt_in_from_file) {
            pg_contact_import_consent($email_address, $contact_id, $user_id);
        }

        if ($contact_opt_in['refused']) {
            pg_list_run_refuse($run, $email_address, $contact_id);
        }

        if (count($run['totals']['audit']) >= 200) {
            pg_list_run_audit($run);
        }

        // Connect user to contact.
        db(
            "UPDATE user
            SET user_contact = '" . $contact_id . "'
            WHERE user_id = '" . $user_id . "'");

        // Loop through all checked contact groups for contact
        // in order to add this contact to those groups.
        $joined = pg_list_run_was($run, array('>', 'joins'));

        foreach ($joined ? array() : pg_list_run_groups_left($contact_id, $contact_groups_for_contact, $made_contact > 0) as $contact_group) {
            db(
                "INSERT INTO contacts_contact_groups_xref (
                    contact_id,
                    contact_group_id)
                VALUES (
                    '" . $contact_id . "',
                    '" . $contact_group['id'] . "')");
        }

        // A mailing list the address left stays left for the new contact.
        pg_contact_import_keep_list_opt_outs($contact_id, $email_address, pg_list_run_lists_left($contact_id, array_column($contact_groups_for_contact, 'id'), $made_contact > 0));

        if (!$joined && $contact_groups_for_contact) {
            $note('>', 'joins', array($contact_id, array_map('intval', array_column($contact_groups_for_contact, 'id'))));
        }

        // If the user checked to notify the user, then send email to user. An
        // e-mail that an earlier try of the row had begun is not sent again.
        if ((($_POST['notify_user'] ?? '') == 1) && !pg_list_run_was($run, array('=', 'mailing'))) {
            $note('=', 'mailing', $user_id, 1);
            // The one builder of this e-mail (Create User's too): in the
            // language of its reader, with a set password link and never a
            // password.
            $mail = pg_user_new_account_mail($user_id, array('email' => $email_address) + $_POST);

            if (!$mail['sent']) {
                $note('>', 'unsent', $user_id);
            }

            $note('-', 'mailing', $user_id);

            // One warning for the whole file.
            if ($no_way_in === '') {
                $no_way_in = pg_set_password_no_way_in_html($mail['set_password_url'], $mail['sent']);
            }

        }
        
        $note('+', 'created');
    }

    pg_list_run_audit($run);

    // After every row and its opt_in rows: "joined a group" campaign profiles
    // and flows start for the imported contacts, as for every other door.
    $run_result = pg_list_run_result($run, pg_list_run_announce($run));
    $totals = $run['totals'];
    $imported_users = $totals['created'];
    $unsent_users = $totals['unsent'] ? db_values("SELECT user_username FROM user WHERE user_id IN (" . implode(',', array_map('intval', $totals['unsent'])) . ") ORDER BY user_id") : array();
    $mailing_users = $totals['mailing'] ? db_values("SELECT user_username FROM user WHERE user_id IN (" . implode(',', array_map('intval', array_keys($totals['mailing']))) . ") ORDER BY user_id") : array();

    $imported_sentence = ($imported_users === 1)
        ? lang('1 user was imported')
        : lang(array('string' => '{var:1} users were imported', 'vars' => $imported_users));
    log_activity($imported_sentence, $_SESSION['sessionusername']);
    
    // Output Confirmation
    $liveform_view_users->add_notice($imported_sentence);

    $opt_in_result = pg_contact_import_opt_in_result($imported_users, count($totals['opted_in']), $totals['opted_out_on_file'], $totals['kept_opted_out'], false, 0, $totals['silent']);

    foreach (array_merge($opt_in_result['notices'], $run_result['notices']) as $notice) {
        $liveform_view_users->add_notice(h($notice));
    }

    foreach (array_merge($run_result['warnings'], $opt_in_result['warnings']) as $warning) {
        $liveform_view_users->add_warning(h($warning));
    }

    if (pg_csv_headings_text($unknown_headings) !== '') {
        $liveform_view_users->add_warning(h(lang(array('string' => 'These columns were not recognised and were left out: {var:1}', 'vars' => array(pg_csv_headings_text($unknown_headings))))));
    }

    if (pg_csv_headings_text($repeated_headings) !== '') {
        $liveform_view_users->add_warning(h(lang(array('string' => 'These columns fill the same field as an earlier column and were left out: {var:1}', 'vars' => array(pg_csv_headings_text($repeated_headings))))));
    }

    if ($no_way_in !== '') {
        $liveform_view_users->add_warning($no_way_in);
    }

    if ($unsent_users && ($no_way_in !== '')) {
        $liveform_view_users->add_warning(h(lang(array('string' => 'The e-mail could not be sent to these users: {var:1}', 'vars' => array(implode(', ', $unsent_users))))));
    } elseif ($unsent_users) {
        $liveform_view_users->add_warning(h(lang(array('string' => 'The e-mail could not be sent to these users, who can set a password with "Forgot password" on the sign-in page: {var:1}', 'vars' => array(implode(', ', $unsent_users))))));
    }

    if ($mailing_users) {
        $liveform_view_users->add_warning(h(lang(array('string' => 'The import was cut off while the e-mail to these users was being sent, so it is not known whether they have it: {var:1}', 'vars' => array(implode(', ', $mailing_users))))));
    }

    if ($past_expiry_folders) {
        $liveform_view_users->add_warning(pg_user_form_past_expiry_warning($past_expiry_folders));
    }

    if ($rights_left_out) {
        $liveform_view_users->add_warning(pg_user_form_rights_left_out_warning());
    }

    // The first rows skipped, each with its line and reason.
    if ($totals['skipped']) {
        $liveform_view_users->add_warning(implode('<br>', array_map('h', pg_csv_problem_list($totals['skipped']))));
    }

    // The contact cells that were cut, read as no or left empty.
    $contact_problems = $totals['problems'];

    if ($contact_problems) {
        $liveform_view_users->add_warning(implode('<br>', array_map('h', pg_csv_problem_list($contact_problems))));
    }

    pg_list_run_finish($run);

    // If there is a send to value then send user back to that screen
    if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
        
    // else send user to the default view
    } else {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_users.php');
    }
    exit();
}

function convert_column_name($column_name)
{
    $heading = $column_name;
    // convert column name to lowercase
    $column_name = mb_strtolower($column_name);
    // remove spaces from column name
    $column_name = str_replace(' ', '', $column_name);
    // remove underscores from column name
    $column_name = str_replace('_', '', $column_name);
    // remove dashes from column name
    $column_name = str_replace('-', '', $column_name);

    // "May use assistants", a column of the user row, once it is there.
    if (pg_user_import_assistants_heading($column_name)) {
        return pg_user_permission_assistants_available() ? 'use_assistants' : false;
    }

    switch ($column_name) {
        case 'emailaddress':
        case 'email':
            return('email_address');
            break;

        case 'username':
        case 'user':
            return('username');
            break;

        case 'salutation':
            return('salutation');
            break;

        case 'firstname':
        case 'first':
        case 'name':
            return('first_name');
            break;

        case 'lastname':
        case 'last':
            return('last_name');
            break;

        case 'suffix':
            return('suffix');
            break;

        case 'nickname':
        case 'alias':
            return('nickname');
            break;

        case 'company':
        case 'organization':
            return('company');
            break;

        case 'title':
        case 'jobtitle':
        case 'position':
            return('title');
            break;

        case 'department':
            return('department');
            break;

        case 'officelocation':
        case 'office':
        case 'location':
            return('office_location');
            break;

        case 'businessaddress1':
        case 'businessaddress':
        case 'businessstreet1':
        case 'businessstreet':
        case 'address1':
        case 'address':
        case 'street':
            return('business_address_1');
            break;

        case 'businessaddress2':
        case 'businessstreet2':
        case 'address2':
        case 'street2':
            return('business_address_2');
            break;

        case 'businesscity':
        case 'city':
            return('business_city');
            break;

        case 'businessstate':
        case 'state':
            return('business_state');
            break;

        case 'businesscountry':
        case 'businesscountry/region':
        case 'country':
            return('business_country');
            break;

        case 'businesszipcode':
        case 'businesspostalcode':
        case 'zipcode':
        case 'zip':
        case 'postalcode':
        case 'postal':
            return('business_zip_code');
            break;

        case 'businessphone':
        case 'businessphonenumber':
        case 'phone':
        case 'phonenumber':
            return('business_phone');
            break;

        case 'businessfax':
        case 'businessfaxnumber':
        case 'fax':
        case 'faxnumber':
            return('business_fax');
            break;

        case 'homeaddress1':
        case 'homeaddress':
        case 'homestreet1':
        case 'homestreet':
            return('home_address_1');
            break;

        case 'homeaddress2':
        case 'homestreet2':
            return('home_address_2');
            break;

        case 'homecity':
            return('home_city');
            break;

        case 'homestate':
            return('home_state');
            break;

        case 'homecountry':
        case 'homecountry/region':
            return('home_country');
            break;

        case 'homezipcode':
        case 'homezip':
        case 'homepostalcode':
        case 'homepostal':
            return('home_zip_code');
            break;

        case 'homephone':
        case 'homephonenumber':
            return('home_phone');
            break;

        case 'homefax':
        case 'homefaxnumber':
            return('home_fax');
            break;

        case 'mobilephone':
        case 'mobilephonenumber':
        case 'mobile':
        case 'cellphone':
        case 'cellphonenumber':
        case 'cell':
            return('mobile_phone');
            break;

        case 'website':
        case 'web':
        case 'site':
        case 'webpage':
        case 'url':
        case 'businesswebpage':
            return('website');
            break;

        case 'leadsource':
        case 'source':
            return('lead_source');
            break;

        case 'optin':
            return('opt_in');
            break;

        case 'description':
        case 'notes':
        case 'note':
        case 'comments':
        case 'comment':
            return('description');
            break;

        case 'memberid':
            return('member_id');
            break;

        case 'expirationdate':
            return('expiration_date');
            break;
            
        case 'affiliateapproved':
            return('affiliate_approved');
            break;
            
        case 'affiliatename':
            return('affiliate_name');
            break;

        case 'affiliatecode':
            return('affiliate_code');
            break;
            
        case 'affiliatecommissionrate':
            return('affiliate_commission_rate');
            break;
    }

    return pg_contact_import_heading($heading);
}