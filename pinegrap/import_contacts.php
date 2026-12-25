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

// The file is written a row at a time, several queries a row: a file of
// tens of thousands of rows stopped at PHP's default 30 seconds part way
// through, with no result screen.
pg_ini_set('max_execution_time', '9999');

// A file over post_max_size empties the whole request; say so instead of
// drawing the form again as if nothing had been sent.
pg_upload_refuse_discarded_body();
$user = validate_user();
validate_contacts_access($user);

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

if (!$_POST) {
    // get all contact groups
    $query =
        "SELECT
           id,
           name
        FROM contact_groups
        WHERE " . pg_audience_hand_sql() . "
        ORDER BY name";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    
    $contact_groups = array();
    
    // loop through all contact groups
    while ($row = mysqli_fetch_assoc($result)) {
        // if user has access to contact group, then include this contact group
        if (validate_contact_group_access($user, $row['id']) == true) {
            $contact_groups[] = $row;
        }
    }
    
    $output_contact_groups = '';
    $contact_group_counter = 1;
    $number_of_contact_groups_per_cell = ceil(count($contact_groups)/3);
    
    // loop through and output the contact groups
    foreach ($contact_groups as $key => $contact_group) {
        
        $output_contact_groups .= '
        <div class="col-12 md:col-4 my-3">
            <div class="d-flex align-items-center gap-3">
                <input type="checkbox" class="pg-switch" name="contact_group_' . $contact_group['id'] . '" id="contact_group_' . $contact_group['id'] . '" value="1">
                <label class="pg-text-2 text-break" for="contact_group_' . $contact_group['id'] . '">' . h($contact_group['name']) . '</label>
            </div>
        </div>';
       
    }
    
    // One Summary row of the status column: a label (plain text), its value
    // (HTML) and, unless it is the last row, the line under it.
    $status_row = function ($label, $value, $last) {
        return '
                                        <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                            <dt class="fw-normal">' . h($label) . '</dt>
                                            <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                        </div>';
    };

    print
    pg_page_shell(
        array(
            'title'=> lang('Import Contacts'),
            'extra classes'=>'contact pg-measure-edit',
            'icon'=>'contact', 
            'heading'=>lang('Import Contacts'),
            'heading_description' => lang('Import contacts into any of my contact groups.'),
            'cancel' => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php')),
        
            'breadcrumb' => array(array('label' => lang('Contacts'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php')), array('label' => lang('Import Contacts'))),
        )
    ) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            <form id="import_contacts_form" name="form" action="import_contacts.php" method="post" class="product_form" enctype="multipart/form-data">
                ' . get_token_field() . '
                <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />
                <!-- Edit screen layout of product_builder.php: the form column, the sticky status column (Summary), the sticky save bar. -->
                <div class="row">
                    <div class="col-12 lg:col-8 2xl:col-9 order-1">
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Import CSV') . '
                            </h2>
                            <div class="card-body pt-0">
                                <div class="my-3">
                                    <label for="file" class="form-label">' . lang('Select Formatted Text File to Upload') . '</label>
                                    <input name="file" id="file" type="file" class="form-control" accept=".csv,.txt,text/csv,' . PG_SHEET_IMPORT_ACCEPT . '" aria-describedby="file_help" required />
                                    <div id="file_help" class="form-text">' . h(lang('The first row of the file names the columns. A file exported from the contacts list can be imported as it is.')) . ' ' . h(lang('Recognised headings include First Name, Last Name, Email, Company, Job Title, Mobile Phone, Business Phone, Address, City, Zip Code, Country, Description and the column names of the export.')) . ' ' . h(lang('The headings may also be in Turkish, German, French or Spanish.')) . ' ' . h(lang('Spreadsheets drop the first zeros of a number and shorten long ones. Format the phone, zip code, member ID and affiliate code columns as text; the file of Export to Excel already is.')) . '</div>
                                    ' . pg_sheet_import_hint() . pg_upload_limit_hint() . '
                                </div>
                                ' . pg_import_dates_line() . '
                                <div class="my-5" role="radiogroup" aria-labelledby="import_mode_label">
                                    <div class="form-label pg-field-label" id="import_mode_label">' . lang('Import Mode') . '</div>
                                    <div class="d-flex align-items-start gap-2 mb-3">
                                        <input value="import_all_contacts" class="pg-radio" type="radio" id="import_all_contacts" name="import_mode" checked>
                                        <label class="pg-text-2" for="import_all_contacts">' . h(lang('Import all contacts')) . '</label>
                                    </div>
                                    <div class="d-flex align-items-start gap-2 mb-3">
                                        <input value="only_import_unique_contacts" class="pg-radio" type="radio" id="only_import_unique_contacts" name="import_mode" aria-describedby="only_import_unique_contacts_help">
                                        <div>
                                            <label class="pg-text-2" for="only_import_unique_contacts">' . h(lang('Only import contacts with unique email addresses')) . '</label>
                                            <div class="pg-field-help mt-0" id="only_import_unique_contacts_help">' . h(lang('A contact already on file with the address is not changed; it joins the contact groups selected below.')) . '</div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-start gap-2 mb-3">
                                        <input value="update_member_contacts" class="pg-radio" type="radio" id="update_member_contacts" name="import_mode" aria-describedby="update_member_contacts_help">
                                        <div>
                                            <label class="pg-text-2" for="update_member_contacts">' . h(lang('Update the contacts whose member ID matches')) . '</label>
                                            <div class="pg-field-help mt-0" id="update_member_contacts_help">' . h(lang('Filled cells replace what the contact has; empty cells clear nothing. A row without a match becomes a new contact. Nobody is opted in who was not.')) . '</div>
                                        </div>
                                    </div>
                                </div>
                                ' . pg_contact_import_opt_in_switch() . '
                            </div>
                        </div>
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Select Contact Groups to Import into') . '
                            </h2>
                            <div class="card-body pt-0">
                                <div class="form-text mt-0 mb-3">' . h(lang('The contacts put into a group start the campaign profiles and Workspace flows that follow joining it.')) . '</div>
                                <div class="row">
                                    ' . $output_contact_groups . '
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 lg:col-4 2xl:col-3 order-2">
                        <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                        <div class="position-sticky" style="top:3.3rem;">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Summary') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <dl class="mb-0">'
        . $status_row(lang('Contacts'), h(number_format((int) db_value(pg_contact_count_sql($user)))), false)
        . $status_row(lang('Contact Groups'), '<span id="contact_import_summary_groups">0</span> / ' . h(number_format(count($contact_groups))), false)
        . $status_row(lang('File'), '<span id="contact_import_summary_file">' . h(lang('None')) . '</span>', true) . '
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                    ' . pg_save_bar('
                                    <button type="submit" name="submit_import" value="Import" class="btn my-1 btn-solid theme-success"><i class="bi bi-upload me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Import Contacts')) . '</span></button>', array('after' => '
                                <p class="small fg-secondary mt-2 mb-0" id="import_contacts_status" role="status" aria-live="polite"></p>')) . '
                </div>
            </form>
            <script>
                // The Summary names the chosen file and counts the ticked groups.
                (function () {
                    var box = document.getElementById("file");
                    var file = document.getElementById("contact_import_summary_file");
                    var groups = document.getElementById("contact_import_summary_groups");
                    var none = file.textContent;
                    box.addEventListener("change", function () {
                        file.textContent = (box.files && box.files.length) ? box.files[0].name : none;
                    });
                    var ticks = document.querySelectorAll("input[name^=\\"contact_group_\\"]");
                    var count = function () {
                        var n = 0;
                        for (var i = 0; i < ticks.length; i++) {
                            if (ticks[i].checked) {
                                n++;
                            }
                        }
                        groups.textContent = n;
                    };
                    for (var i = 0; i < ticks.length; i++) {
                        ticks[i].addEventListener("change", count);
                    }
                    count();
                })();
                (function () {
                    // The form is sent once: the first submit goes, any later
                    // one is cancelled until the page leaves. A file of
                    // thousands of rows runs longer than the window guard\'s
                    // 3 seconds with nothing sent to the browser; a second
                    // press would import every contact again. The button is
                    // never disabled, so its value travels.
                    var import_contacts_sent = false;
                    var form = document.getElementById("import_contacts_form");
                    var status = document.getElementById("import_contacts_status");
                    window.addEventListener("submit", function (event) {
                        if (event.target !== form) { return; }
                        if (import_contacts_sent) { event.preventDefault(); return; }
                        if (event.defaultPrevented) { return; }
                        import_contacts_sent = true;
                        form.setAttribute("aria-busy", "true");
                        if (status) { status.textContent = "' . escape_javascript(lang('Importing…')) . '"; }
                    });
                    window.addEventListener("pageshow", function (event) {
                        if (!event.persisted) { return; }
                        import_contacts_sent = false;
                        form.removeAttribute("aria-busy");
                        if (status) { status.textContent = ""; }
                    });
                })();
            </script>
            ' . pg_contact_import_opt_in_script('import_contacts.php') . '
            ' . pg_import_dates_script('import_contacts.php') . '
        </div>
    </div>
</main>' .
    output_footer();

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

    // A workbook comes in as the CSV file of its chosen sheet.
    $sheet_refusal = pg_sheet_import_upload('file', lang('Import Contacts'));

    if ($sheet_refusal !== '') {
        output_error(h($sheet_refusal) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // if no file was uploaded
    if (!$_FILES['file']['name']) {
        output_error(lang('Please select a file.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $upload_limits = pg_upload_limits();
    $upload_refusal = pg_upload_file_refusal($_FILES['file'], $upload_limits['file_max']);

    if ($upload_refusal !== '') {
        output_error(h($upload_refusal) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // get file handle for uploaded CSV file
    $handle = pg_csv_open($_FILES['file']['tmp_name'], $open_error);

    if (!$handle) {
        output_error(h(pg_csv_open_message($open_error)) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // The header line says which separator the file uses (Excel in Turkish
    // writes ';').
    $separator = pg_csv_read_separator($handle);
    $csv_escape = pg_contact_import_csv_escape($_FILES['file']['tmp_name']);
    // get column names from first row of CSV file
    $columns = fgetcsv($handle, 100000, $separator, '"', $csv_escape);

    // if file is empty
    if (!$columns) {
        output_error(lang('The file was empty.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // create array with column field names
    $column_names = pg_contact_import_columns($columns, 'convert_column_name');

    // The columns that say whether somebody agreed to commercial e-mail, or
    // refused it: all of them are read.
    $consent_columns = pg_contact_import_consent_columns($columns, $column_names);

    // Headings the import does not know, named in the result. The export's
    // own column is not among them.
    $unknown_headings = array();

    foreach ($column_names as $key => $value) {
        if (($value === FALSE) && !pg_contact_import_export_only($columns[$key]) && !in_array($key, $consent_columns['refuses'], true)) {
            $unknown_headings[] = $columns[$key];
        }
    }

    // One file column per contacts column: a later heading for the same
    // field is left out and named in the result.
    $unique_columns = pg_import_unique_columns($column_names);
    $column_names = $unique_columns['columns'];
    $repeated_headings = array();

    foreach ($unique_columns['repeated'] as $key) {
        if (!in_array($key, $consent_columns['asks'], true)) {
            $repeated_headings[] = $columns[$key];
        }
    }

    foreach ($column_names as $key => $value) {
        // if column is email_address, then store key location for email_address
        if ($value == 'email_address') {
            $email_address_key = $key;
        }
    }

    // The file's Opt In column, false for none: the screen's switch counts then.
    $opt_in_key = array_search('opt_in', $column_names, true);
    $opt_in_agreed = $_POST['opt_in_agreed'] ?? '';

    // The text columns' lengths, so a longer value is cut with a word in the
    // result instead of silently by the non-strict session.
    $column_lengths = pg_import_column_lengths(db_items("SHOW COLUMNS FROM contacts"));

    // Rows changed or skipped, as array(line, reason).
    $problems = array();

    // The insert's values for one row, its problems added to $problems, with
    // the opt-in columns of pg_contact_import_row_opt_in() last.
    $contact_values = function ($row, $line, $opt_in_columns) use ($column_names, $columns, $column_lengths, &$problems) {
        $data_list = '';

        foreach ($column_names as $key => $column) {
            $read = pg_contact_import_value($column, $row[$key] ?? '', $column_lengths[$column] ?? 0, trim((string) $columns[$key]));

            if ($read['problem'] !== '') {
                $problems[] = array($line, $read['problem']);
            }

            if ($column === 'opt_in') {
                continue;
            }

            // One contact per affiliate code, as the contact form keeps it.
            if ($column === 'affiliate_code') {
                $read = pg_import_affiliate_code($read['value'], trim((string) $columns[$key]));

                if ($read['problem'] !== '') {
                    $problems[] = array($line, $read['problem']);
                }
            }

            $data_list .= "'" . escape($read['value']) . "', ";
        }

        return $data_list . "'" . implode("', '", $opt_in_columns) . "', ";
    };

    // Without one known column every row would become an empty contact.
    if (!$column_names) {
        output_error(h(lang(array('string' => 'None of the columns in the file could be used, so nothing was imported. Headings found: {var:1}', 'vars' => array(pg_csv_headings_text($columns))))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // build list of column names for database query
    $column_list = '';
    foreach ($column_names as $key => $value) {
        if ($value !== 'opt_in') {
            $column_list .= "$value, ";
        }
    }
    // Always named, so the database column's default never counts.
    $column_list .= implode(', ', array_keys(pg_contact_import_row_opt_in(array(), '')['values'])) . ', ';
    $column_list .= 'user, timestamp';
    
    // get all contact groups
    // a group filled by rules is not offered and never imported into
    $query = "SELECT id FROM contact_groups WHERE " . pg_audience_hand_sql();
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    
    $contact_groups = array();
    
    // loop through all contact groups
    while ($row = mysqli_fetch_assoc($result)) {
        // if contact group was checked and user has access to contact group, add contact group to array
        if ((($_POST['contact_group_' . $row['id']] ?? '') == 1) && (validate_contact_group_access($user, $row['id']) == true)) {
            $contact_groups[] = $row;
        }
    }
    
    // if user has a user role and there are no contact groups to import contact into, then output error
    if (($user['role'] == 3) && (!$contact_groups)) {
        output_error(lang('Please select at least one contact group for the contacts to be imported into') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $import_mode = is_string($_POST['import_mode'] ?? null) ? $_POST['import_mode'] : '';
    $updates_members = ($import_mode === 'update_member_contacts');
    $member_id_key = array_search('member_id', $column_names, true);
    $may_edit = function ($contact_id) use ($user) {
        return validate_contact_access($user, $contact_id) == true;
    };

    $imported_contacts = 0;
    $updated_contacts = 0;
    $unaddressed_contacts = 0;

    // Contacts on file before that joined a ticked group, by id, and how many
    // memberships run again, by the name of the group they came back to.
    $joined_known = array();
    $restarted_members = array();
    $rows_with_values = 0;

    // Contacts the file makes opted in whose address opted out earlier.
    $kept_opted_out = 0;

    // Contacts an update opted out because their new address opted out earlier.
    $moved_opted_out = 0;

    // The contacts this import added opted in, by id, and how many contacts
    // that were on file before it a no in the file opted out.
    $added_opted_in = array();
    $opted_out_on_file = 0;
    $added_ids = array();

    // Rows whose Opt In cell said neither yes nor no.
    $silent_opt_in = 0;

    // Contacts created and not yet in the audit trail: written in batches, so
    // a large file neither reads every new row at once nor one at a time.
    $audit_created = array();

    // The group rows written, announced once a group after the file.
    $joins = array();

    // Contacts corrected by the file are asked about once, after it.
    pg_contact_left_behind_batch(true);

    $next_line = 1 + pg_csv_row_lines($columns);

    // loops through all rows of data in CSV file
    while ($row = fgetcsv($handle, 100000, $separator, '"', $csv_escape)) {
        // The file line the row starts on.
        $line = $next_line;
        $next_line += pg_csv_row_lines($row);

        // Assume that this line does not have a value,
        // until we find out otherwise.
        $line_has_value = false;

        // Loop through the columns for this line,
        // in order to determine if at least one has a value.
        foreach ($row as $value) {
            // If the value is not blank, then this line has at least one value,
            // so remember that and break out of loop.
            if (trim($value) != '') {
                $line_has_value = true;
                break;
            }
        }

        // If this line has at least one value, then continue to process it.
        if ($line_has_value == true) {
            $rows_with_values++;
            $contact_id = 0;
            $row_opt_in = pg_contact_import_row_opt_in(pg_contact_import_consent_values(array(), $row, $consent_columns), $opt_in_agreed);
            $kept_before = $kept_opted_out;

            // The address as it is stored, for the insert and for every
            // comparison below.
            $refused_address = '';

            if (isset($email_address_key)) {
                $refused_address = trim((string) ($row[$email_address_key] ?? ''));
                $email_address = pg_contact_import_email($row[$email_address_key] ?? '', $column_lengths['email_address'] ?? 0);
                $row[$email_address_key] = $email_address['value'];

            }

            // A total line or a note beside the table is not a contact, nor
            // is a row whose only value was a refused address or a number the
            // spreadsheet shortened.
            if (pg_contact_import_row_empty($row, $column_names)) {
                foreach (pg_contact_import_shortened_problems($row, $column_names, $columns) as $problem) {
                    $problems[] = array($line, $problem);
                }

                $problems[] = array($line, ($refused_address !== '')
                    ? lang(array('string' => 'The e-mail address "{var:1}" cannot be used and the row names nobody else, so it was not imported.', 'vars' => array($refused_address)))
                    : lang('The row has nothing that names a contact, so it was not imported.'), true);
                continue;
            }

            if ($row_opt_in['silent']) {
                $silent_opt_in++;
            }

            foreach (pg_contact_import_consent_problems($row, $consent_columns, $columns) as $problem) {
                $problems[] = array($line, $problem);
            }

            // A member's row with an unreadable end date makes no contact; a no
            // to e-mail in it still counts below.
            $member_end_problem = pg_contact_import_member_end_problem($row, $column_names);

            $row_action = '';
            $known_id = 0;

            if ($updates_members) {
                $member_id = ($member_id_key === false)
                    ? array('value' => '', 'problem' => '')
                    : pg_contact_import_value('member_id', $row[$member_id_key] ?? '', $column_lengths['member_id'] ?? 0, 'member_id');
                $decision = pg_contact_import_member_action($member_id, ($member_id['problem'] === '') ? pg_contact_import_member_matches($member_id['value']) : array(), $may_edit, $member_end_problem !== '');
                $row_action = $decision['action'];
                $known_id = $decision['contact_id'];

                if (($row_action === 'skip') && ($decision['reason'] !== 'end')) {
                    $problems[] = array($line, pg_contact_import_member_skip_sentence($decision['reason'], $row[$member_id_key]), true);
                }
            }

            if (isset($email_address_key) && ($email_address['problem'] !== '') && ($row_action !== 'skip')) {
                $problems[] = array($line, ($row_action === 'update')
                    ? pg_contact_import_kept_sentence(trim((string) $columns[$email_address_key]), $refused_address)
                    : $email_address['problem']);
            }

            if ($member_end_problem !== '') {
                $problems[] = array($line, $member_end_problem, true);
            }

            // The address the row stands for: a no in it reaches the contacts
            // that have it, and its left lists are not joined again.
            $row_address = isset($email_address_key) ? $row[$email_address_key] : '';

            // Of a new contact only: a row that updates one opts nobody in.
            if (($row_action !== 'update') && ($row_action !== 'skip')) {
                $row_opt_in = pg_contact_import_hold_refusal($row_opt_in, $row_address, $opt_in_key !== false);
            }

            switch (($member_end_problem === '') ? $_POST['import_mode'] : '') {
                case 'update_member_contacts':
                    if ($row_action === 'skip') {
                        break;
                    }

                    if ($row_action === 'update') {
                        // The contact may be one of this file's, whose create
                        // line has to stand before its update line.
                        pg_audit_record_many('create', 'contacts', pg_audit_created_rows($audit_created));
                        $audit_created = array();

                        $read = pg_contact_import_update_values($row, $column_names, $columns, $column_lengths);
                        $written = pg_contact_import_update($known_id, $read['values'], $row_opt_in['refused'], $user['id']);

                        foreach (array_merge($read['problems'], $written['problems']) as $problem) {
                            $problems[] = array($line, $problem);
                        }

                        $row_address = $written['after']['email_address'];
                        $updated_contacts++;

                        if (($written['before']['opt_in'] === '1') && ($written['after']['opt_in'] !== '1')) {
                            if (isset($added_ids[$known_id])) {
                                unset($added_opted_in[$known_id]);
                            } elseif ($row_opt_in['refused']) {
                                $opted_out_on_file++;
                            } else {
                                $moved_opted_out++;
                            }
                        }

                        break;
                    }

                    // A row without a match is imported as in the next mode.
                case 'import_all_contacts':
                    $data_list = $contact_values($row, $line, $row_opt_in['values']) . "'$user[id]', UNIX_TIMESTAMP()";
                    
                    // insert row of data into database
                    $query = "INSERT INTO contacts ($column_list) VALUES ($data_list)";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    
                    $contact_id = mysqli_insert_id(db::$con);
                    
                    // if e-mail address exists
                    if (isset($email_address_key) && ($row[$email_address_key] != '')) {
                        // check to see if contact should be opted out
                        $query = "SELECT id FROM contacts WHERE " . pg_contact_refused_sql() . " AND (" . pg_email_address_sql('email_address', $row[$email_address_key]) . ") AND (id != ?)";
                        $result = db_q($query, array((string) $contact_id)) or output_error('Query failed.');
                        
                        // if a contact was found
                        if (mysqli_num_rows($result) > 0) {
                            $query = "UPDATE contacts SET opt_in = 0" . pg_contact_answered_sql() . " WHERE (id = ?) AND (opt_in = 1)";
                            $result = db_q($query, array((string) $contact_id)) or output_error('Query failed.');
                            $kept_opted_out += max(0, (int) mysqli_affected_rows(db::$con));
                        }
                    }

                    $audit_created[] = $contact_id;
                    
                    $imported_contacts++;
                    
                    break;
                    
                case 'only_import_unique_contacts':
                    // Without an e-mail address column there is nothing to compare, so every contact counts as unique.
                    $unique = true;
                    
                    // if e-mail address data was supplied in CSV file
                    if (isset($email_address_key)) {
                        // if e-mail address is not empty
                        if ($row[$email_address_key] != '') {
                            // the contacts that have the e-mail address already
                            $address_ids = pg_contact_import_ids("SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', $row[$email_address_key]) . " ORDER BY id", array());
                            $unique = !$address_ids;

                            if (!$unique) {
                                $known_id = pg_contact_import_known_contact($address_ids, $may_edit);
                                $problems[] = array($line, ($known_id > 0)
                                    ? lang(array('string' => 'A contact with the e-mail address "{var:1}" already exists, so the row was not imported.', 'vars' => array($row[$email_address_key])))
                                    : lang(array('string' => 'A contact with the e-mail address "{var:1}" already exists and you may not edit it, so the row was not imported.', 'vars' => array($row[$email_address_key]))));
                            }
                            
                        // else e-mail address is empty
                        } else {
                            $unique = true;
                        }
                    }

                    // if contact is unique
                    if ($unique == true) {
                        $data_list = $contact_values($row, $line, $row_opt_in['values']) . "'$user[id]', UNIX_TIMESTAMP()";
                        
                        // insert row of data into database
                        $query = "INSERT INTO contacts ($column_list) VALUES ($data_list)";
                        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                        
                        $contact_id = mysqli_insert_id(db::$con);

                        $audit_created[] = $contact_id;

                        $imported_contacts++;
                    }
                    
                    break;
            }
            
            if ($contact_id) {
                $added_ids[$contact_id] = true;

                if (!empty($row_opt_in['held'])) {
                    $kept_opted_out++;
                }

                if (!isset($email_address_key) || ($row[$email_address_key] === '')) {
                    $unaddressed_contacts++;
                }

                if (in_array('affiliate_approved', $column_names, true)) {
                    pg_affiliate_codes_open_for($contact_id, $user['id']);
                }

                // Opted in, unless the address opted out earlier.
                if (($row_opt_in['values']['opt_in'] === '1') && ($kept_opted_out === $kept_before)) {
                    $added_opted_in[$contact_id] = true;

                    if ($opt_in_key === false) {
                        pg_contact_import_consent(isset($email_address_key) ? $row[$email_address_key] : '', $contact_id);
                    }
                }
            }

            // A no in the file counts for the address, also when the row
            // itself is left out because a contact with it exists.
            if ($row_opt_in['refused'] && ($row_address !== '')) {
                foreach (pg_contact_import_refuse_address($row_address, $contact_id, $audit_created) as $refused_id) {
                    if (isset($added_ids[$refused_id])) {
                        unset($added_opted_in[$refused_id]);
                    } else {
                        $opted_out_on_file++;
                    }
                }
            }

            // if contact was created, assign contact to contact groups
            if ($contact_id) {
                // loop through all checked contact groups
                foreach ($contact_groups as $contact_group) {
                    // assign contact to this contact group
                    $query =
                        "INSERT INTO contacts_contact_groups_xref (
                            contact_id,
                            contact_group_id)
                        VALUES (
                            ?,
                            ?)";
                    $result = db_q($query, array((string) $contact_id, (string) $contact_group['id'])) or output_error('Query failed.');
                }

                $joins = pg_contact_import_joins_add($joins, $contact_id, $contact_groups);

                // A list the address left stays left for the new contact.
                if ($contact_groups && isset($email_address_key) && ($row[$email_address_key] != '')) {
                    $left_group_ids = array_column((array) db_items(
                        "SELECT DISTINCT opt_in.contact_group_id
                        FROM opt_in
                        INNER JOIN contacts ON contacts.id = opt_in.contact_id
                        WHERE
                            (" . pg_email_address_sql('contacts.email_address', $row[$email_address_key]) . ")
                            AND (contacts.id != '" . (int) $contact_id . "')
                            AND (opt_in.opt_in = 0)"), 'contact_group_id');

                    foreach (pg_contact_import_list_opt_outs(array_column($contact_groups, 'id'), $left_group_ids) as $left_group_id) {
                        db_q("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES (?, ?, '0')", array((string) $contact_id, (string) $left_group_id)) or output_error('Query failed.');
                    }
                }
            }

            // A contact already on file joins the ticked groups it is not in,
            // never a list its address left.
            if ($known_id) {
                $joined = pg_contact_import_join_known($known_id, $row_address, array_column($contact_groups, 'id'), !$updates_members);
                $joins = pg_contact_import_joins_add($joins, $known_id, $joined);

                if ($joined && !isset($added_ids[$known_id])) {
                    $joined_known[$known_id] = true;
                }
            }

            // After the groups, as in the contact form.
            if ($row_action === 'update') {
                $membership_group = pg_membership_restart_join($known_id, $written['before'], $written['after']);

                if ($membership_group !== '') {
                    $restarted_members[$membership_group] = ($restarted_members[$membership_group] ?? 0) + 1;
                }
            }

            if (count($audit_created) >= 200) {
                pg_audit_record_many('create', 'contacts', pg_audit_created_rows($audit_created));
                $audit_created = array();
            }
        }
    }
    fclose($handle);

    if ($rows_with_values === 0) {
        output_error(h(lang('The file has no rows under its headings, so nothing was imported.')) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    pg_audit_record_many('create', 'contacts', pg_audit_created_rows($audit_created));
    pg_contact_left_behind_batch(false);

    // After every row and its opt_in rows: "joined a group" campaign profiles
    // and flows start for the imported contacts, as for every other door.
    pg_contact_import_announce_joins($joins);
    
    $import_result = pg_contact_import_result($import_mode, array(
        'created' => $imported_contacts,
        'updated' => $updated_contacts,
        'skipped' => $rows_with_values - $imported_contacts - $updated_contacts,
        'joined' => count($joined_known),
        'unaddressed' => $unaddressed_contacts,
    ));

    log_activity($import_result['notices'][0], $_SESSION['sessionusername']);
    
    $liveform_view_contacts = new liveform('view_contacts');

    foreach ($import_result['notices'] as $notice) {
        $liveform_view_contacts->add_notice(h($notice));
    }

    foreach ($restarted_members as $group_name => $count) {
        $liveform_view_contacts->add_notice(h(lang(array('string' => 'Contacts whose membership runs again, so they are back in the contact group {var:1}: {var:2}', 'vars' => array((string) $group_name, pg_format_number($count, 0))))));
    }

    if ($updates_members && ($member_id_key === false)) {
        $liveform_view_contacts->add_warning(h(lang('The file has no Member ID column, so no contact could be matched and its rows became new contacts.')));
    }

    $opt_in_result = pg_contact_import_opt_in_result($imported_contacts, count($added_opted_in), $opted_out_on_file, $kept_opted_out, $updates_members, $moved_opted_out, $silent_opt_in);

    foreach ($opt_in_result['notices'] as $notice) {
        $liveform_view_contacts->add_notice(h($notice));
    }

    if (pg_csv_headings_text($unknown_headings) !== '') {
        $liveform_view_contacts->add_warning(h(lang(array('string' => 'These columns were not recognised and were left out: {var:1}', 'vars' => array(pg_csv_headings_text($unknown_headings))))));
    }

    if (pg_csv_headings_text($repeated_headings) !== '') {
        $liveform_view_contacts->add_warning(h(lang(array('string' => 'These columns fill the same field as an earlier column and were left out: {var:1}', 'vars' => array(pg_csv_headings_text($repeated_headings))))));
    }

    foreach ($opt_in_result['warnings'] as $warning) {
        $liveform_view_contacts->add_warning(h($warning));
    }

    // The first rows changed or skipped, each with its line and reason. A
    // long address breaks, so it does not push a phone's screen sideways.
    if ($problems) {
        $liveform_view_contacts->add_warning('<span class="text-break">' . implode('<br>', array_map('h', pg_csv_problem_list($updates_members ? pg_contact_import_skipped_first($problems) : $problems))) . '</span>');
    }
    
    // If there is a send to value then send user back to that screen
    if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
        
    // else send user to the default view
    } else {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_contacts.php');
    }
}

function convert_column_name($column_name)
{
    $heading = $column_name;
    // lowercase, with the Turkish I letters as one (İl, IL and ıl are "il"),
    // so a heading typed in Turkish is matched as written below
    $column_name = pg_list_search_fold(trim((string) $column_name));
    // remove spaces and line breaks (Alt+Enter in a spreadsheet) from column name
    $column_name = preg_replace('/\s+/', '', $column_name);
    // remove underscores from column name
    $column_name = str_replace('_', '', $column_name);
    // remove dashes from column name
    $column_name = str_replace('-', '', $column_name);

    // Turkish headings (folded as above: ı is i, spaces, dashes and
    // underscores gone), the panel's own labels among them.
    $turkish = array(
        'hitap' => 'salutation', 'selamlama' => 'salutation',
        'ad' => 'first_name', 'adi' => 'first_name', 'isim' => 'first_name',
        'soyad' => 'last_name', 'soyadi' => 'last_name', 'soyisim' => 'last_name',
        'sonek' => 'suffix',
        'takmaad' => 'nickname', 'lakap' => 'nickname',
        'şirket' => 'company', 'şirketadi' => 'company', 'firma' => 'company', 'firmaadi' => 'company', 'kurum' => 'company',
        'unvan' => 'title', 'ünvan' => 'title', 'görev' => 'title', 'pozisyon' => 'title',
        'departman' => 'department', 'bölüm' => 'department',
        'ofis' => 'office_location', 'ofiskonumu' => 'office_location',
        'adres' => 'business_address_1', 'adres1' => 'business_address_1', 'işadresi' => 'business_address_1', 'işletmeadresi1' => 'business_address_1',
        'adres2' => 'business_address_2', 'işadresi2' => 'business_address_2', 'işletmeadresi2' => 'business_address_2',
        'şehir' => 'business_city', 'ilçe' => 'business_city', 'işşehir' => 'business_city',
        'il' => 'business_state', 'eyalet/il' => 'business_state',
        'ülke' => 'business_country',
        'postakodu' => 'business_zip_code', 'pk' => 'business_zip_code',
        'telefon' => 'business_phone', 'tel' => 'business_phone', 'iştelefonu' => 'business_phone', 'işletmetelefonu' => 'business_phone',
        'faks' => 'business_fax', 'fax' => 'business_fax', 'işfaksi' => 'business_fax', 'işletmefaksi' => 'business_fax',
        'evadresi' => 'home_address_1', 'evadresi1' => 'home_address_1', 'evadresi2' => 'home_address_2',
        'evşehir' => 'home_city', 'evşehri' => 'home_city', 'evil' => 'home_state', 'evülke' => 'home_country', 'evpostakodu' => 'home_zip_code',
        'evtelefonu' => 'home_phone', 'evfaksi' => 'home_fax',
        'cep' => 'mobile_phone', 'ceptelefonu' => 'mobile_phone', 'gsm' => 'mobile_phone', 'mobiltelefon' => 'mobile_phone',
        'eposta' => 'email_address', 'epostaadresi' => 'email_address', 'mail' => 'email_address', 'mailadresi' => 'email_address',
        'internetsitesi' => 'website', 'websitesi' => 'website', 'site' => 'website',
        'kaynak' => 'lead_source', 'potansiyelmüşterikaynaği' => 'lead_source',
        'iletiizni' => 'opt_in', 'izin' => 'opt_in',
        'açiklama' => 'description', 'not' => 'description', 'notlar' => 'description',
        'üyeno' => 'member_id', 'üyenumarasi' => 'member_id', 'üyekimliği' => 'member_id',
        'bitiştarihi' => 'expiration_date', 'sonkullanmatarihi' => 'expiration_date', 'üyelikbitiştarihi' => 'expiration_date',
    );

    if (isset($turkish[$column_name])) {
        return $turkish[$column_name];
    }

    switch ($column_name) {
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

        case 'emailaddress':
        case 'email':
            return('email_address');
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
?>