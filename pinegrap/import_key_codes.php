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
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_dates.php');
include_once('liveform.class.php');
$liveform = new liveform('import_key_codes');

if (!$_POST) {
    // One Summary row of the status column: a label (plain text), its value
    // (HTML) and, unless it is the last row, the line under it.
    $status_row = function ($label, $value, $last) {
        return '
                                        <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                            <dt class="fw-normal">' . h($label) . '</dt>
                                            <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                        </div>';
    };

    $output =
    pg_page_shell([
        'title'=> lang('Import Key Codes'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Import Key Codes'),
        'heading_description' => lang('Import new or overwrite existing key codes.'),
        'cancel'=>array('enable'=>'true','url'=>'view_key_codes.php')
    ,
            'breadcrumb' => array(array('label' => lang('All Key Codes'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_key_codes.php'), array('label' => lang('Import Key Codes'))),
        ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            <form action="import_key_codes.php" method="post" enctype="multipart/form-data">
                ' . get_token_field() . '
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
                                    <input type="file" id="file" name="file" class="form-control" required />
                                    ' . pg_sheet_import_hint() . pg_upload_limit_hint() . '
                                </div>
                                ' . pg_csv_set_field($liveform->get_field_value('encoding'), true) . '
                                ' . pg_import_dates_line(pg_key_code_import_date_lines(DATE_FORMAT)) . '
                            </div>
                        </div>
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('File Format') . '
                            </h2>
                            <div class="card-body pt-0">
                                <p class="my-3">' . lang('The first line names the columns: key_code, offer_code, enabled, expiration_date, notes, single_use, report (the headings of the export). Only key_code is required; a new code needs an offer_code. Separate cells with a comma, semicolon or tab.') . '</p>
                                <p class="mb-3">' . lang('enabled and single_use: 1/0, yes/no, true/false. expiration_date: YYYY-MM-DD, day.month.year or the site\'s date format; empty never expires. report: key_code or offer_code.') . '</p>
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
        . $status_row(lang('Key Codes'), h(number_format((int) db_value("SELECT COUNT(*) FROM key_codes"))), false)
        . $status_row(lang('Offers'), h(number_format((int) db_value("SELECT COUNT(*) FROM offers"))), false)
        . $status_row(lang('File'), '<span id="key_code_import_summary_file">' . h(lang('None')) . '</span>', true) . '
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                        <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                            <div class="container">
                                <div class="btn-group flex-wrap justify-content-center">
                                    <button type="submit" id="submit_import" name="submit_import" value="Import" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3" aria-hidden="true">file_upload</span><span class="pg-btn-label">' . lang('Import Key Codes') . '</span></button>
                                </div>
                            </div>
                        </nav>
                    </div>
                </div>
            </form>
            <script>
                // The Summary names the file once one is chosen.
                (function () {
                    var box = document.getElementById("file");
                    var summary = document.getElementById("key_code_import_summary_file");
                    var none = summary.textContent;
                    box.addEventListener("change", function () {
                        summary.textContent = (box.files && box.files.length) ? box.files[0].name : none;
                    });
                })();
            </script>
            ' . pg_import_dates_script('import_key_codes.php') . '
        </div>
    </div>
</main>' .
    output_footer();

    print $output;

    $liveform->remove_form();
    
} else {
    // The form asks about the chosen file before the import, in JSON.
    if (isset($_POST['read_dates'])) {
        pg_import_dates_answer(function ($headings) {
            return pg_key_code_import_date_readers($headings, DATE_FORMAT);
        }, array_keys(pg_key_code_import_date_lines(DATE_FORMAT)));
    }

    validate_token_field();

    // A refused file brings the form back with its choice and the reason
    // (HTML).
    $liveform->add_fields_to_session();
    $refuse = function ($message) use ($liveform) {
        $liveform->mark_error('file', $message);
        go(PATH . SOFTWARE_DIRECTORY . '/import_key_codes.php');
    };

    // A workbook comes in as the CSV file of its chosen sheet.
    $sheet_refusal = pg_sheet_import_upload('file', lang('Import Key Codes'));

    if ($sheet_refusal !== '') {
        $refuse(h($sheet_refusal));
    }

    // if no file was uploaded
    if (empty($_FILES['file']['name'])) {
        $refuse(lang('Please select a file') . '.');
    }

    $upload_limits = pg_upload_limits();
    $upload_refusal = pg_upload_file_refusal($_FILES['file'], $upload_limits['file_max']);

    if ($upload_refusal !== '') {
        $refuse(h($upload_refusal));
    }

    // get file handle for uploaded CSV file
    $handle = pg_csv_open($_FILES['file']['tmp_name'], $open_error, pg_csv_set_posted(), $csv_read);

    if (!$handle) {
        $refuse(h(pg_csv_open_message($open_error, $csv_read)));
    }

    // The header line says which separator the file uses; the cells are then
    // read from where it starts. pg_csv_open() has stepped over a byte order
    // mark (Excel's "CSV UTF-8"), so the handle is not rewound onto it: left
    // in front of a quoted heading it keeps the quotes in the name.
    $header_start = (int) ftell($handle);
    $header_line = (string) fgets($handle);
    $separator = pg_key_code_import_separator($header_line);
    fseek($handle, $header_start + ((substr($header_line, 0, 3) === "\xEF\xBB\xBF") ? 3 : 0));

    // get column names from first row of CSV file
    $columns = fgetcsv($handle, 100000, $separator, '"', '\\');

    // if file is empty
    if (!$columns) {
        $refuse(lang('The file was empty') . '.');
    }

    // cell index => key_codes column, for the columns the import reads
    $column_names = array();

    foreach ($columns as $key => $value) {
        $column = pg_key_code_import_column($value);

        if (($column !== '') && !in_array($column, $column_names, true)) {
            $column_names[$key] = $column;
        }
    }

    // if key code column could not be found, output error
    if (!in_array('code', $column_names, true)) {
        $refuse(lang('A key code column could not be found') . '.');
    }

    $summary = array('added' => 0, 'changed' => 0, 'unchanged' => 0);
    $problems = array();
    $offer_found = array();
    $zero_codes = null;
    $next_line = 2;

    // loops through all rows of data in CSV file
    while (($row = fgetcsv($handle, 100000, $separator, '"', '\\')) !== false) {
        // The file line the row starts on: a quoted cell can hold line
        // breaks, so a row can take more than one line.
        $line = $next_line;
        $next_line += 1 + preg_match_all('/\r\n?|\n/', implode('', (array) $row));

        $read = pg_key_code_import_row($row, $column_names, DATE_FORMAT);
        $values = $read['values'];

        // A row without a key code (a blank line) is passed over.
        if ($values['code'] === '') {
            continue;
        }

        $problem = $read['error'];

        if (($problem === '') && isset($values['offer_code'])) {
            if (!isset($offer_found[$values['offer_code']])) {
                $offer_found[$values['offer_code']] = (db_value("SELECT COUNT(*) FROM offers WHERE code = '" . e($values['offer_code']) . "'") > 0);
            }

            if (!$offer_found[$values['offer_code']]) {
                $problem = lang('Sorry, we cannot find an offer for the offer code that you entered.') . ' (' . $values['offer_code'] . ')';
            }
        }

        // A key code that is an offer's own code would never be read:
        // checkout finds the offer by its code first (the rule of the key
        // code form and the API).
        if (($problem === '') && (db_value("SELECT COUNT(*) FROM offers WHERE code = '" . e($values['code']) . "'") > 0)) {
            $problem = lang('This is an offer\'s own code. Checkout would apply that offer and never read the key code.');
        }

        // The rows already there with this code (the column is not unique).
        $existing = ($problem === '')
            ? db_items("SELECT offer_code, enabled, expiration_date, notes, single_use, report FROM key_codes WHERE code = '" . e($values['code']) . "'")
            : array();

        if (($problem === '') && !$existing && !isset($values['offer_code'])) {
            $problem = lang('Offer Code is required.');
        }

        // A code that is not on file may be one a spreadsheet changed when
        // it saved the export.
        if (($problem === '') && !$existing) {
            if ($zero_codes === null) {
                $zero_codes = db_values("SELECT code FROM key_codes WHERE code LIKE '0%'");
            }

            $problem = pg_key_code_import_damaged($values['code'], (array) $zero_codes);
        }

        if ($problem !== '') {
            $problems[] = lang(array('string' => 'Line {var:1}: {var:2}', 'vars' => array($line, $values['code'] . ' — ' . $problem)));
            continue;
        }

        // A code can have one row per offer (the affiliate flows add them so).
        // When the file's offer code matches one of those rows, only that row
        // is compared and updated, so each line of an export changes only its
        // own row instead of stamping its offer code on the code's other rows.
        $where_offer = '';

        if ($existing && isset($values['offer_code'])) {
            $same_offer = pg_key_code_import_offer_rows($existing, $values['offer_code']);

            if ($same_offer) {
                $existing = $same_offer;
                $where_offer = " AND offer_code = '" . e($values['offer_code']) . "'";
            }
        }

        // A new code: what the file does not give takes the default, and a
        // code is enabled unless the file says otherwise.
        if (!$existing) {
            $values += array('enabled' => 1, 'expiration_date' => '0000-00-00', 'single_use' => 0, 'report' => 'key_code', 'notes' => '');

            db("INSERT INTO key_codes (code, offer_code, enabled, expiration_date, single_use, report, notes, user, timestamp)
                VALUES (
                    '" . e($values['code']) . "',
                    '" . e($values['offer_code']) . "',
                    '" . (int) $values['enabled'] . "',
                    '" . e($values['expiration_date']) . "',
                    '" . (int) $values['single_use'] . "',
                    '" . e($values['report']) . "',
                    '" . e($values['notes']) . "',
                    '" . (int) $user['id'] . "',
                    UNIX_TIMESTAMP())");

            $summary['added']++;
            continue;
        }

        // A code already there changes only in the columns the file gives,
        // and only when one of them differs: a used single-use code (enabled
        // 0) stays used unless the file's enabled column opens it again.
        $sets = array();

        foreach (pg_key_code_import_changes($values, $existing) as $column => $value) {
            $sets[$column] = $column . " = '" . e((string) $value) . "'";
        }

        if (!$sets) {
            $summary['unchanged']++;
            continue;
        }

        db("UPDATE key_codes
            SET " . implode(', ', $sets) . ",
                user = '" . (int) $user['id'] . "',
                timestamp = UNIX_TIMESTAMP()
            WHERE code = '" . e($values['code']) . "'" . $where_offer);

        $summary['changed']++;
    }
    
    fclose($handle);

    $message = lang(array(
        'string' => 'Key codes imported: {var:1} added, {var:2} changed, {var:3} unchanged, {var:4} line(s) skipped.',
        'vars'   => array($summary['added'], $summary['changed'], $summary['unchanged'], count($problems)),
    ));

    log_activity($message, $_SESSION['sessionusername']);

    $liveform_view_key_codes = new liveform('view_key_codes');
    $liveform_view_key_codes->add_notice(h($message));

    if (pg_csv_read_text($csv_read) !== '') {
        $liveform_view_key_codes->add_notice(h(pg_csv_read_text($csv_read)));
    }

    $liveform->remove_form();

    // The first lines that could not be used, each with its reason.
    if ($problems) {
        $shown = array_map('h', array_slice($problems, 0, 20));

        if (count($problems) > 20) {
            $shown[] = h(lang(array('string' => 'and {var:1} more line(s) that could not be used.', 'vars' => array(count($problems) - 20))));
        }

        $liveform_view_key_codes->add_warning(implode('<br>', $shown));
    }

    // forward user to view key codes screen
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_key_codes.php');
}
