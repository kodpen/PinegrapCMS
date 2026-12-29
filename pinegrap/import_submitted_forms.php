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
// "Correct existing records": the choice, the preview, the write, the undo.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_screen.php');
pg_record_import_screen_ajax();
$user = validate_user();
validate_forms_access($user);

include_once('liveform.class.php');
// pg_field_form_pick_by_name(): which field a CSV heading means.
require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
// The custom form picker's labels and the import's column and cell rules.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
// pg_submitted_form_option_values(): a field's option values.
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
// How a cell becomes a field's values.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
// An import that is cut off goes on from the row it reached.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_screen.php');
// The same file sent again after Back is imported once.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$liveform = new liveform('import_submitted_forms');
$record_import = array('refusal' => '');

// A correction has its own page while it is previewed, written and done.
if (!$_POST && isset($_GET['import'])) {
    $record_import = pg_record_import_screen_run($user, $_GET['import'], $_GET);

    if ($record_import['refusal'] !== '') {
        $liveform->add_error(h($record_import['refusal']));
        go(pg_record_import_screen_url());
    }
}

if (!$_POST && isset($record_import['main'])) {
    print
    pg_page_shell(
        array(
            'title' => lang('Correct Existing Records'),
            'extra classes' => 'form pg-measure-edit',
            'icon' => 'form',
            'heading' => lang('Correct Existing Records'),
            'cancel' => array('enable' => 'true', 'url' => 'import_submitted_forms.php'),
            'breadcrumb' => array(array('label' => lang('Forms'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_submitted_forms.php'), array('label' => lang('Import Submitted Forms'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/import_submitted_forms.php'), array('label' => lang('Correct Existing Records'))),
        )
    ) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . $liveform->output_notices() . pg_record_import_screen_forms() . '
    <div class="row pg-edit-columns">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">' . $record_import['main'] . '
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">' . $record_import['side'] . '
            </div>
        </div>' . (($record_import['buttons'] !== '') ? '
        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '"><div class="container"><div class="d-flex flex-wrap justify-content-center gap-3 py-2">' . $record_import['buttons'] . '</div></div></nav>
        </div>' : '') . '
    </div>
    ' . $record_import['script'] . '
</main>' .
    output_footer();

    $liveform->unmark_errors();
    $liveform->clear_notices();
    $liveform->clear_warnings();

} elseif (!$_POST) {
    // Every custom form the user may edit is its own option, same-named forms
    // with their page name; a form in the Recycle Bin takes no new
    // submissions, as on Add Submitted Form, so it is not offered.
    $custom_form_options = array('-' . lang('Select') . '-' => '')
        + pg_submitted_form_list_options(pg_submitted_form_live_forms(pg_submitted_form_list_custom_forms()));
    // The empty choice is not a form.
    $custom_form_empty = pg_form_picker_empty_reason($user['role'], count($custom_form_options) - 1);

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
            'title'=> lang('Import Submitted Forms'),
            'extra classes'=>'form pg-measure-edit',
            'icon'=>'form', 
            'heading'=>lang('Import Submitted Forms'),
            'heading_description' => lang('Upload submitted form data for any existing custom form.'),
            'cancel'=>array('enable'=>'true','url'=>'view_submitted_forms.php'),
        
            'breadcrumb' => array(array('label' => lang('Forms'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_submitted_forms.php'), array('label' => lang('Import Submitted Forms'))),
        )
    ) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . pg_list_run_notes('submitted_forms', $user) . pg_record_import_screen_unfinished($user) . pg_record_import_screen_forms() . '
            <form name="form" action="import_submitted_forms.php" method="post" enctype="multipart/form-data">
                ' . get_token_field() . pg_form_saved_once_field() . '
                <!-- Edit screen layout of product_builder.php: the form column, the sticky status column (Summary), the sticky save bar. -->
                <div class="row">
                    <div class="col-12 lg:col-8 2xl:col-9 order-1">
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Import CSV') . '
                            </h2>
                            <div class="card-body pt-0">
                                <div class="row">
                                    <div class="col-12 md:col-6 my-3">
                                        <label for="file" class="form-label">' . lang('Select Formatted Text File to Upload') . '</label>
                                        ' . $liveform->output_field(array('type'=>'file', 'id'=>'file', 'name'=>'file', 'class'=>'form-control', 'required'=>'required', 'accept'=>'.csv,text/csv,text/plain,' . PG_SHEET_IMPORT_ACCEPT)) . '
                                        ' . pg_sheet_import_hint() . pg_upload_limit_hint() . '
                                    </div>
                                    <div class="col-12 md:col-6 my-3">
                                        <label class="form-label" for="custom_form_page_id">' . lang('Select the Custom Form') . '</label>
                                        ' . $liveform->output_field(array('type'=>'select', 'name'=>'custom_form_page_id', 'id'=>'custom_form_page_id', 'class'=>'form-control', 'required'=>'required', 'options'=>$custom_form_options)) . (($custom_form_empty !== '') ? '<div class="form-text">' . h($custom_form_empty) . '</div>' : '') . '
                                    </div>
                                </div>
                                ' . pg_csv_set_field($liveform->get_field_value('encoding'), true) . '
                                ' . pg_import_dates_line() . '
                                <div role="status" id="import_columns"></div>
                            </div>
                        </div>
                        ' . pg_record_import_screen_choice($user, $liveform) . '
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('File Format') . '
                            </h2>
                            <div class="card-body pt-0">
                                <p class="my-3">' . lang('The first line names the columns: each heading is the name of a field of the chosen custom form, or its label as the form shows it, and every other line is one submitted form. A column whose heading fits no field, or the label of two, is left out. Separate cells with a comma, semicolon or tab.') . '</p>
                                <p class="mb-3">' . lang('A file written by Export can be imported as it is: its first columns (status, reference code and the other record columns) fill no field, and the status column says whether the form is complete.') . ' ' . lang('A quiz is scored from the answers in the file, not from its quiz_score column.') . '</p>
                                <p class="mb-3">' . lang('With "Add new records" every line is added as a new submitted form, also the lines of a file imported before. To change records that are already here, choose "Correct existing records".') . '</p>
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
        . $status_row(lang('Custom Forms'), h(pg_format_number(count($custom_form_options) - 1, 0)), false)
        . $status_row(lang('Custom Form'), '<span id="submitted_form_import_summary_form">' . h(lang('None')) . '</span>', false)
        . $status_row(lang('File'), '<span id="submitted_form_import_summary_file">' . h(lang('None')) . '</span>', true) . '
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                        <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                            <div class="container">
                                <div class="btn-group flex-wrap justify-content-center">
                                    <button type="submit" id="submit_import" name="submit_import" value="Import" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3" aria-hidden="true">file_upload</span><span class="pg-btn-label">' . lang('Import Submitted Forms') . '</span></button>
                                </div>
                            </div>
                        </nav>
                    </div>
                </div>
            </form>
            <script>
                // The Summary names the chosen custom form and file.
                (function () {
                    var box = document.getElementById("file");
                    var picker = document.getElementById("custom_form_page_id");
                    var file = document.getElementById("submitted_form_import_summary_file");
                    var form = document.getElementById("submitted_form_import_summary_form");
                    var none = file.textContent;
                    function showFile() {
                        file.textContent = (box.files && box.files.length) ? box.files[0].name : none;
                    }
                    function showForm() {
                        var option = picker.options[picker.selectedIndex];
                        form.textContent = (option && option.value !== "") ? option.text : none;
                    }
                    box.addEventListener("change", showFile);
                    picker.addEventListener("change", showForm);
                    showForm();
                    // A correction is previewed, and its preview names the
                    // columns itself.
                    var columns = document.getElementById("import_columns");
                    var correct = document.getElementById("file_does_correct");
                    function showColumns() {
                        columns.hidden = correct.checked;
                    }
                    document.querySelectorAll("input[name=file_does]").forEach(function (radio) { radio.addEventListener("change", showColumns); });
                    window.addEventListener("pageshow", showColumns);
                    showColumns();
                })();
            </script>
            ' . pg_record_import_screen_choice_script() . pg_import_dates_script('import_submitted_forms.php', 'custom_form_page_id', 'import_columns') . '
        </div>
    </div>
</main>' .
    output_footer();
    
    $liveform->unmark_errors();
    $liveform->clear_notices();
    $liveform->clear_warnings();

} else {
    // The form asks about the chosen file before the import, in JSON.
    if (isset($_POST['read_dates'])) {
        pg_submitted_form_import_answer_dates();
    }

    pg_record_import_screen_post($user, $liveform);
    validate_token_field();
    // An import that was cut off is continued, begun again or given up; else
    // a file was sent.
    $run = pg_list_run_answer('submitted_forms', $user);

    if (!$run) {
        pg_form_saved_once_open('import_submitted_forms');
    } elseif (($run['refusal'] === '') && ($run['answer'] === 'drop')) {
        pg_list_run_go('submitted_forms', lang('The import was given up. The rows that were done stay.'));
    }

    $liveform->add_fields_to_session();

    if ($run && ($run['refusal'] !== '')) {
        $liveform->mark_error('file', h($run['refusal']));
        go(PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php');
    }
    
    $liveform->validate_required_field('custom_form_page_id', lang('Custom Form is required.'));
    
    // A workbook comes in as the CSV file of its chosen sheet.
    $sheet_refusal = $run ? '' : pg_sheet_import_upload('file', lang('Import Submitted Forms'));

    // if no CSV file was uploaded, prepare error
    if ($sheet_refusal !== '') {
        $liveform->mark_error('file', h($sheet_refusal));
    } elseif ($run) {
        // Its rows are kept.
    } elseif (!$_FILES['file']['name']) {
        $liveform->mark_error('file', lang('Please select a file.'));
    } else {
        $upload_limits = pg_upload_limits();
        $upload_refusal = pg_upload_file_refusal($_FILES['file'], $upload_limits['file_max']);

        if ($upload_refusal !== '') {
            $liveform->mark_error('file', h($upload_refusal));
        }
    }
    
    $custom_form_page_id = $liveform->get_field_value('custom_form_page_id');
    
    // if a custom form was selected, validate user's access to custom form
    if ($custom_form_page_id) {
        // The page must be a custom form (a changed option or a form deleted
        // meanwhile names none); its folder decides the user's access.
        $query = "SELECT page.page_folder FROM page WHERE (page.page_id = ?) AND " . pg_form_page_sql('page');
        $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        if (!$row) {
            $liveform->mark_error('custom_form_page_id', lang('The selected custom form could not be found. Please choose a different custom form.'));

        // if user does not have access to custom form, prepare error
        } elseif (!pg_page_edit_access($custom_form_page_id, $row['page_folder'])) {
            log_activity(lang('access denied to import submitted forms because user does not have access to modify folder that custom form is in'), $_SESSION['sessionusername']);
            $liveform->mark_error('custom_form_page_id', lang('You do not have access to import submitted forms for that custom form. Please choose a different custom form.'));

        // A form whose page is in the Recycle Bin takes no new submissions.
        } elseif (($binned_refusal = pg_submitted_form_add_refusal($row['page_folder'], pg_recycle_bin_folder_ids())) !== '') {
            $liveform->mark_error('custom_form_page_id', h($binned_refusal));
        }
    }
    
    // Existing records are corrected after a preview, on a page of its own.
    // A restore file is one too, whatever is chosen under What the File Does.
    if (!$run && ($liveform->check_form_errors() == false)
        && pg_record_import_screen_corrects($liveform->get_field_value('file_does'), (int) $custom_form_page_id, $_FILES['file']['tmp_name'])) {
        pg_record_import_screen_preview($user, $liveform, (int) $custom_form_page_id, $_FILES['file']['tmp_name']);
    }

    // get file handle for uploaded CSV file
    if (!$run && ($liveform->check_form_errors() == false)) {
        $handle = pg_csv_open($_FILES['file']['tmp_name'], $open_error, pg_csv_set_posted(), $csv_read);

        if (!$handle) {
            $liveform->mark_error('file', h(pg_csv_open_message($open_error, $csv_read)));
        }
    }

    // if an error does not exist
    if ($liveform->check_form_errors() == false) {
        // The header line says which separator the file uses (Excel in
        // Turkish writes ';').
        $separator = $run ? '' : pg_csv_read_separator($handle);

        // get column names from first row of CSV file
        $columns = $run ? $run['head']['columns'] : (pg_submitted_form_import_row($handle, $separator) ?: array());

        // Which column fills which field, and the headings left out
        // (pg_submitted_form_import_notes()).
        $rows_kinds = pg_coll_field_kinds((int) $custom_form_page_id);
        $map = pg_submitted_form_import_map((int) $custom_form_page_id, $columns, $rows_kinds);
        $fields = $map['fields'];
        $status_key = $map['status_key'];
        $notes = pg_submitted_form_import_notes($map);

        if ($run) {
            $kept_fields = pg_list_run_form_fields($map, $run['head']['fields'], $columns);
            $fields = $kept_fields['fields'];
            $notes = $run['head']['notes'];

            if ($kept_fields['lost']) {
                $notes[] = lang(array('string' => 'The fields of these columns were removed or renamed after the import began, so the rows that were still to come have no answer in them: {var:1}', 'vars' => array(pg_csv_headings_text($kept_fields['lost']))));
            }
        }

        // if at least one valid field was found in CSV file
        if ($fields) {
            if (!$run) {
                $keys = array_merge(array_column($fields, 'key'), ($status_key === false) ? array() : array($status_key));
                $rows = pg_list_run_form_rows($handle, $separator, $columns);
                $run = pg_list_run_file('submitted_forms', $user, $_FILES['file'], $columns, '\\', lang('Import Submitted Forms'), $csv_read, array(
                    'run'     => bin2hex(random_bytes(8)),
                    'numbers' => pg_number_separators(),
                    'fields'  => array_column($fields, 'id', 'key'),
                    'notes'   => $notes,
                ), array('rows' => $rows, 'keys' => $keys));
            }

            $run_refusal = ($run['refusal'] !== '') ? $run['refusal'] : pg_list_run_begin($run, $rows ?? null, $keys ?? array(), array(
                'imported' => 0,
                'forms' => array(),
                // File-upload cells that resolve to no file the user may
                // attach and date or time cells that cannot be read, as
                // array(line, reason); a row is named by the file line it
                // starts on.
                'problems' => array(),
            ));

            if ($run_refusal !== '') {
                $liveform->mark_error('file', h($run_refusal));
                go(PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php');
            }

            $name_row = function ($line, $reason) use (&$run) {
                pg_list_run_note($run, array('>', 'problems', array($line, $reason)));
            };
            $pretty_urls = check_if_pretty_urls_are_enabled($custom_form_page_id);
            // Asked once a file: scoring a row takes several queries.
            $is_quiz = ((int) db_value("SELECT quiz FROM custom_form_pages WHERE page_id = '" . (int) $custom_form_page_id . "'") === 1);

            // Who wrote the words of a list is not known.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
            pg_form_import_kept($custom_form_page_id, $run['head']['run'] ?? '', time());

            // loop through all rows of data in CSV file
            while ($entry = pg_list_run_next($run)) {
                $line = $entry['line'];
                $row = $entry['cells'];
                $complete = ($status_key !== false) ? pg_submitted_form_import_complete($row[$status_key] ?? '') : '1';

                // A word that is no status is not taken for complete, which
                // would enter the record in an application programme.
                if ($complete === null) {
                    $complete = '0';
                    $name_row($line, lang(array('string' => 'The status "{var:1}" is not Complete or Incomplete, so the record was imported as incomplete.', 'vars' => array(mb_strimwidth(trim((string) $row[$status_key]), 0, 60, '…', 'UTF-8')))));
                }

                // insert submitted form
                $submitted_form_id = pg_list_run_form($run, function ($reference_code) use ($custom_form_page_id, $complete, $user) {
                    $query =
                        "INSERT INTO forms (
                            page_id,
                            complete,
                            user_id,
                            reference_code,
                            submitted_timestamp,
                            last_modified_user_id,
                            last_modified_timestamp)
                        VALUES (
                            ?,
                            ?,
                            ?,
                            ?,
                            UNIX_TIMESTAMP(),
                            ?,
                            UNIX_TIMESTAMP())";
                    db_q($query, array((string) $custom_form_page_id, $complete, (string) $user['id'], $reference_code, (string) $user['id'])) or output_error('Query failed.');

                    return mysqli_insert_id(db::$con);
                });

                if ($submitted_form_id === 0) {
                    pg_list_run_note($run, array('+', 'imported'));
                    continue;
                }

                $answers = pg_list_run_form_answers($run, $submitted_form_id);

                // loop through all fields in order to insert data for field
                foreach ($fields as $field) {
                    $key = $field['key'];
                    
                    $file_id = 0;
                    $data_values = array('');
                    
                    // assume that data should not be added for this field until we find out otherwise
                    $add_data = FALSE;

                    // An earlier try of the row attached the file already.
                    if (($field['type'] == 'file upload') && !empty($answers[$field['id']])) {
                        continue;
                    }

                    // if this is a file upload field then check if file exists and if user has access to file
                    if ($field['type'] == 'file upload') {
                        // check if file exists with the file name that exists in imported data
                        // it must not be a design file and must not be an attachment already
                        $query =
                            "SELECT
                               id,
                               folder AS folder_id
                            FROM files
                            WHERE
                                (name = ?)
                                AND (design = '0')
                                AND ((attachment = '0') OR (id = ?))";
                        $file_name = isset($row[$key]) ? trim((string) $row[$key]) : '';
                        // One marked for this very field before the row was cut off.
                        $marked = pg_list_run_was($run, array('=', 'doing', 'file', (int) $field['id']));
                        $result = db_q($query, array($file_name, (string) ($marked ? (int) $marked[4] : 0))) or output_error('Query failed.');
                        
                        // if a file exists with the same name then continue to check if user has edit access to file
                        if (mysqli_num_rows($result) > 0) {
                            $file = mysqli_fetch_assoc($result);
                            
                            // if the user has edit access to the folder that the file is in, then remember to add data and mark file as an attachment
                            if (check_edit_access($file['folder_id']) == true) {
                                $add_data = TRUE;
                                $file_id = $file['id'];
                                
                                pg_list_run_note($run, array('=', 'doing', 'file', (int) $field['id'], (int) $file_id));
                                pg_cloudflare_note_files(array($file_id));

                                // mark file as an attachment
                                $query = "UPDATE files SET attachment = '1' WHERE id = ?";
                                $result = db_q($query, array((string) $file_id)) or output_error('Query failed.');
                            } else {
                                $name_row($line, lang(array('string' => 'The file "{var:1}" is in a folder you cannot edit, so it was not attached to the {var:2} field.', 'vars' => array($file_name, $field['name']))));
                            }

                        // An empty cell attaches nothing and needs no mention.
                        } elseif ($file_name !== '') {
                            $name_row($line, lang(array('string' => 'No file named "{var:1}" was found, so nothing was attached to the {var:2} field.', 'vars' => array($file_name, $field['name']))));
                        }

                    // else this is not a file upload field, so add data
                    } else {
                        $kind = $rows_kinds[(int) $field['id']] ?? array();
                        $read = pg_submitted_form_import_values(
                            $row[$key] ?? '',
                            array('type' => $field['type'], 'multiple' => $field['multiple'], 'kind' => (string) ($kind['kind'] ?? ''), 'options' => $field['options'], 'labels' => $field['labels'], 'rules' => $field['rules']),
                            function ($code) use ($kind) {
                                return pg_submitted_form_import_choice_code($kind, $code);
                            });
                        $shown = trim(pg_csv_formula_unguard((string) ($row[$key] ?? '')));

                        // A cell that cannot be stored leaves the field
                        // empty and its line named.
                        if ($read['problem'] === 'date') {
                            $name_row($line, lang(array('string' => 'The value "{var:1}" is not a date or time this site reads, so the {var:2} field was left empty.', 'vars' => array($shown, $field['name']))));
                        } elseif ($read['problem'] === 'number') {
                            $name_row($line, lang(array('string' => 'The value "{var:1}" is not a number, so the {var:2} field was left empty.', 'vars' => array($shown, $field['name']))));
                        } elseif ($read['problem'] === 'duration') {
                            $name_row($line, lang(array('string' => 'The value "{var:1}" is not a length of time, so the {var:2} field was left empty.', 'vars' => array($shown, $field['name']))) . ' ' . pg_duration_hint(pg_duration_unit($kind['kind'])));
                        } elseif ($read['problem'] === 'choice') {
                            $name_row($line, lang(array('string' => 'The value "{var:1}" names nothing the {var:2} field offers, so the field was left empty.', 'vars' => array($shown, $field['name']))));
                        } else {
                            $add_data = TRUE;
                            $data_values = $read['values'];
                            $unlisted = pg_submitted_form_import_unlisted($read['values'], $field);

                            if ($unlisted !== '') {
                                $name_row($line, lang(array('string' => 'The {var:2} field has no option "{var:1}", so it was stored as written.', 'vars' => array(mb_strimwidth($unlisted, 0, 60, '…', 'UTF-8'), $field['name']))));
                            }

                            // Stored without its seconds: said, or a list
                            // of results lost them unseen.
                            if (($field['type'] === 'time') && pg_submitted_form_import_seconds($shown)) {
                                $name_row($line, lang(array('string' => 'The {var:2} field keeps hours and minutes, so the seconds of "{var:1}" were left out. Use a Text Box field for a finish time or a duration.', 'vars' => array($shown, $field['name']))));
                            }
                        }
                    }
                    
                    // if data should be added for this field, then add it
                    if ($add_data == TRUE) {
                        // assume that the form data type is standard until we find out otherwise
                        $form_data_type = 'standard';
                        
                        // if the form field's type is date, date and time, or time, then set form data type to the form field type
                        if (
                            ($field['type'] == 'date')
                            || ($field['type'] == 'date and time')
                            || ($field['type'] == 'time')
                        ) {
                            $form_data_type = $field['type'];
                            
                        // else if the form field is a wysiwyg text area, then set type to html
                        } elseif (($field['type'] == 'text area') && ($field['wysiwyg'] == 1)) {
                            $form_data_type = 'html';
                        }

                        // One row per value: a check box group or multiple
                        // pick list holds one per item.
                        foreach (array_slice($data_values, $answers[$field['id']] ?? 0) as $data_value) {
                            $query =
                                "INSERT INTO form_data (
                                    form_id,
                                    form_field_id,
                                    file_id,
                                    data,
                                    name,
                                    type)
                                VALUES (
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    ?)";
                            $result = db_q($query, array((string) $submitted_form_id, (string) $field['id'], (string) $file_id, (string) $data_value, (string) $field['name'], (string) $form_data_type)) or output_error('Query failed.');
                        }
                    }
                }

                // If pretty URLs are enabled, then update address name.
                if ($pretty_urls == true) {
                    update_submitted_form_address_name($submitted_form_id);
                }

                // A row imported complete enters the form's open application
                // programme once its answers are stored; import sends no e-mail.
                if ($complete === '1') {
                    pg_application_entry_record($custom_form_page_id, $submitted_form_id);
                }

                // A quiz's completed row gets the score of its answers, once
                // they are stored; the file's own quiz_score is not read.
                if ($is_quiz && ($complete === '1')) {
                    pg_cf_quiz_rescore($submitted_form_id);
                }
                
                pg_list_run_note($run, array('+', 'imported'));
            }
            
        // else there was not at least one valid field found, so prepare error
        } else {
            $liveform->mark_error('file', implode('<br>', array_map('h', array_merge(array(pg_submitted_form_import_no_heading(pg_submitted_form_import_form_fields((int) $custom_form_page_id))), $notes))));

            // send user back to import submitted forms screen
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php');
            exit();
        }
        
        // if no submitted forms were imported, because there were no rows, prepare error
        if ($run['head']['total'] === 0) {
            $liveform->mark_error('file', lang('No submitted forms were imported, because there were no rows of data in the CSV file.'));
            pg_list_run_finish($run);
            
            // send user back to import submitted forms screen
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php');
            exit();
        }
        
        $imported_submitted_forms = $run['totals']['imported'];
        $file_problems = $run['totals']['problems'];

        $liveform->remove_form('import_submitted_forms');
        pg_form_saved_once_remember('import_submitted_forms', PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php', 'import_submitted_forms');

        log_activity(lang(array('string'=>'{var:1} submitted form(s) were imported','vars'=>$imported_submitted_forms)), $_SESSION['sessionusername']);

        $liveform->add_notice(lang(array('string'=>'{var:1} submitted form(s) have been imported.','vars'=>$imported_submitted_forms)) );

        foreach (pg_list_run_result($run, array())['notices'] as $notice) {
            $liveform->add_notice(h($notice));
        }

        foreach ($notes as $note) {
            $liveform->add_warning(h($note));
        }

        if ($file_problems) {
            $liveform->add_warning(implode('<br>', array_map('h', pg_csv_problem_list($file_problems))));
        }

        pg_list_run_finish($run);
    }
    
    // send user back to import submitted forms screen
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/import_submitted_forms.php');
}
?>