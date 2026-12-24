<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How Import Contacts (import_contacts.php) reads a file: its rows, its
 * address cells and what makes a row a contact. The other cells are read by
 * pg_import_contact_value() (includes/fn/ecommerce.php), which the user
 * import shares. The opt-in question (the switch, its script, the rule, the
 * consent record and the result) is one for Import Contacts and Import Users
 * (import_users.php).
 *
 * Loaded by those two screens (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_dates.php');

/**
 * The e-mail address of an imported row as the contacts table stores it:
 * trimmed, without the apostrophe the export's formula guard puts before
 * + and -. Everything that compares the address (an address that opted out,
 * a list it left, a contact that already has it) uses this value, never the
 * cell. An address that is not valid, or longer than its column, is left
 * empty with a problem: cut to the length it would be another address.
 *
 * @param mixed $cell
 * @param int   $max_length the column's length in characters, 0 for none
 * @return array array('value' => string, 'problem' => '' or a sentence)
 */
function pg_contact_import_email($cell, $max_length = 0)
{
    $address = trim(pg_csv_formula_unguard(trim((string) $cell)));

    if ($address === '') {
        return array('value' => '', 'problem' => '');
    }

    if (!validate_email_address($address)) {
        return array('value' => '', 'problem' => lang(array('string' => 'The e-mail address "{var:1}" is not valid, so the contact was imported without it.', 'vars' => array($address))));
    }

    if (((int) $max_length > 0) && (mb_strlen($address, 'UTF-8') > (int) $max_length)) {
        return array('value' => '', 'problem' => lang(array('string' => 'The e-mail address "{var:1}" is longer than {var:2} characters, so the contact was imported without it.', 'vars' => array($address, (int) $max_length))));
    }

    return array('value' => $address, 'problem' => '');
}

/**
 * The escape character the file is read with. An uploaded CSV file is read
 * as the panel's exports and spreadsheets write it (pg_csv_escape_char()): a
 * quote is doubled and a backslash is text, so a cell ending in a backslash
 * does not run into the next one. The CSV file a workbook was turned into is
 * written for the backslash reader (pg_sheet_import_csv_line()).
 *
 * @param string   $path     the file about to be read
 * @param callable $uploaded whether PHP received it by upload (tests stub it)
 * @return string
 */
function pg_contact_import_csv_escape($path, $uploaded = 'is_uploaded_file')
{
    return $uploaded($path) ? pg_csv_escape_char() : '\\';
}

/**
 * The contacts columns that hold a number a spreadsheet can damage: long
 * ones are shortened, first zeros dropped. Pure.
 *
 * @return array contacts column => true
 */
function pg_contact_import_number_columns()
{
    return array(
        'business_phone' => true, 'business_fax' => true,
        'home_phone' => true, 'home_fax' => true, 'mobile_phone' => true,
        'business_zip_code' => true, 'home_zip_code' => true,
        'member_id' => true, 'affiliate_code' => true,
    );
}

/**
 * The cell when it is a number the spreadsheet shortened (9,05321E+11) in
 * one of those columns: its digits are lost, so it is no value. Pure.
 *
 * @param string $column contacts column
 * @param mixed  $cell
 * @return string the cell, '' when it is not such a number
 */
function pg_contact_import_shortened($column, $cell)
{
    $text = trim((string) $cell);

    return (isset(pg_contact_import_number_columns()[$column]) && pg_sheet_shortened_number($text)) ? $text : '';
}

/**
 * The problems of the row's shortened numbers, for a row that is not
 * imported: pg_contact_import_value() names them in one that is.
 *
 * @param array $row          the cells by file column
 * @param array $column_names file column index => contacts column
 * @param array $columns      file column index => heading as written
 * @return string[]
 */
function pg_contact_import_shortened_problems($row, $column_names, $columns)
{
    $problems = array();

    foreach ($column_names as $key => $column) {
        if (pg_contact_import_shortened($column, $row[$key] ?? '') !== '') {
            $problems[] = pg_contact_import_value($column, $row[$key], 0, trim((string) ($columns[$key] ?? $column)))['problem'];
        }
    }

    return $problems;
}

/**
 * Why a member's row is not imported: it has a member id and an end date that
 * cannot be read. The file is to be corrected, as the contact form refuses
 * such a date.
 *
 * @param array $row          the cells by file column
 * @param array $column_names file column index => contacts column
 * @return string a sentence, '' when the row may be imported
 */
function pg_contact_import_member_end_problem($row, $column_names)
{
    $end_key = array_search('expiration_date', $column_names, true);
    $member_key = array_search('member_id', $column_names, true);

    if (($end_key === false) || ($member_key === false)
        || (pg_contact_import_value('member_id', $row[$member_key] ?? '', 0, 'member_id')['value'] === '')
        || (pg_contact_import_value('expiration_date', $row[$end_key] ?? '', 0, 'expiration_date')['problem'] === '')) {
        return '';
    }

    return lang(array('string' => 'The membership end date "{var:1}" is not a date, so the row was not imported. Correct it in the file, or leave it empty for a membership without an end.', 'vars' => array(trim((string) $row[$end_key]))));
}

/**
 * Whether a heading is a column the contacts export writes and the import
 * leaves out on purpose, so it is not named as unknown: mail_status says
 * whether e-mail to the address is stopped. Pure.
 *
 * @param mixed $heading the heading as written
 * @return bool
 */
function pg_contact_import_export_only($heading)
{
    return strtolower(trim((string) $heading)) === 'mail_status';
}

/**
 * One cell of the row as pg_import_contact_value() reads it. A number the
 * spreadsheet shortened is left empty with a problem. The commission rate
 * has the contact form's limits: a negative one lost its
 * minus and one above 100 would credit the affiliate more than the order is
 * worth. Such a rate, or a text that is no number, is left empty (the
 * default rate) with a problem.
 *
 * @param string $column     contacts column
 * @param mixed  $cell
 * @param int    $max_length the column's length in characters, 0 for none
 * @param string $heading    the file's heading, named in the problem
 * @return array array('value' => string, 'problem' => '' or a sentence)
 */
function pg_contact_import_value($column, $cell, $max_length, $heading)
{
    $shortened = pg_contact_import_shortened($column, $cell);

    if ($shortened !== '') {
        return array('value' => '', 'problem' => pg_sheet_shortened_number_problem($heading, $shortened));
    }

    // A date a spreadsheet wrote with "/" or with its midnight after it.
    if ($column === 'expiration_date') {
        $date = pg_import_cell_date(pg_csv_formula_unguard(trim((string) $cell)));
        $cell = ($date !== null) ? $date['date'] : $cell;
    }

    $read = pg_import_contact_value($column, $cell, $max_length, $heading);

    if ($column !== 'affiliate_commission_rate') {
        return $read;
    }

    $text = trim(pg_csv_formula_unguard(trim((string) $cell)));

    if (($text === '') || (preg_match('/[0-9]/', $text) && (strpos($text, '-') !== 0) && ((float) $read['value'] <= 100))) {
        return $read;
    }

    return array('value' => '0.00', 'problem' => lang(array('string' => 'Column {var:1}: "{var:2}" is not a commission rate from 0 to 100, so it was left empty.', 'vars' => array($heading, $text))));
}

/**
 * What reads the file's expiration dates as the row does, for the line that
 * names the date order (includes/fn/import_dates.php). Pure.
 *
 * @param array    $headings
 * @param callable $field    a heading's contacts column, false for none
 * @return array column index => reader
 */
function pg_contact_import_date_readers($headings, $field)
{
    $key = array_search('expiration_date', pg_import_unique_columns(array_map($field, $headings))['columns'], true);

    return ($key === false) ? array() : array($key => function ($cell) {
        $date = pg_contact_import_value('expiration_date', $cell, 0, '')['value'];

        return ($date === '0000-00-00') ? '' : $date;
    });
}

/**
 * Whether the row would make a contact with nothing in it: no value in any
 * column the import knows, a permission, a date, a commission rate or a
 * number the spreadsheet shortened not counting. Asked after a refused address was emptied.
 *
 * @param array $row          the cells by file column
 * @param array $column_names file column index => contacts column
 * @return bool
 */
function pg_contact_import_row_empty($row, $column_names)
{
    $flags = pg_import_contact_yes_no_columns() + array('expiration_date' => true, 'affiliate_commission_rate' => true);

    foreach ($column_names as $key => $column) {
        $cell = $row[$key] ?? '';

        if (!isset($flags[$column]) && (trim((string) $cell) !== '') && (pg_contact_import_shortened($column, $cell) === '')) {
            return false;
        }
    }

    return true;
}

/**
 * The heading rows of a file as the import reads them: one for a CSV file,
 * one a sheet for a workbook, whose sheet is chosen after the upload. A file
 * or a sheet without a heading row, or one that cannot be read, gives none.
 *
 * @param string $path the file on disk
 * @param string $name its name
 * @return array[] list of rows of headings
 */
function pg_contact_import_headings($path, $name)
{
    $kind = pg_sheet_import_content_kind($path, $name);
    $headings = array();

    if ($kind === '') {
        $handle = pg_csv_open($path);

        if (!$handle) {
            return $headings;
        }

        $separator = pg_csv_read_separator($handle);
        $row = fgetcsv($handle, 100000, $separator, '"', pg_contact_import_csv_escape($path));
        fclose($handle);

        if (is_array($row) && !pg_csv_row_blank($row)) {
            $headings[] = $row;
        }

        return $headings;
    }

    foreach (array_keys(pg_sheet_names($path, $kind, $error)) as $sheet) {
        // The first row with text is the header (pg_sheet_import_csv()).
        foreach (pg_sheet_rows($path, $kind, $error, $sheet) as $cells) {
            $row = array_map('pg_sheet_cell_text', $cells);

            if (!pg_csv_row_blank($row)) {
                $headings[] = $row;
                break;
            }
        }
    }

    return $headings;
}

/**
 * Whether the screen asks if the contacts agreed to receive commercial
 * messages: a heading row has no Opt In column. Pure.
 *
 * @param array[]  $headings pg_contact_import_headings()
 * @param callable $field    a heading's contacts column, false for none
 * @return bool
 */
function pg_contact_import_asks_opt_in(array $headings, $field)
{
    foreach ($headings as $row) {
        if (!in_array('opt_in', array_map($field, $row), true)) {
            return true;
        }
    }

    return false;
}

/**
 * The opt-in status of an imported row. With an Opt In column in the file
 * the cell decides, and what is not a yes is a no; without one the screen's
 * switch does, never the database column's default of 1. Pure.
 *
 * @param bool  $has_column the file has an Opt In column
 * @param mixed $cell       its cell in the row
 * @param mixed $agreed     the posted switch, '1' when on
 * @return array array('value' => '1' or '0', 'refused' => whether the file
 *               says no, which counts for every contact of the address)
 */
function pg_contact_import_opt_in($has_column, $cell, $agreed)
{
    if (!$has_column) {
        return array('value' => ($agreed === '1') ? '1' : '0', 'refused' => false);
    }

    $value = pg_import_contact_value('opt_in', $cell)['value'];

    return array('value' => $value, 'refused' => $value !== '1');
}

/**
 * The contact columns of an imported row with its opt-in status: always
 * among them, so the database column's default never counts.
 *
 * @param array $values contacts column => value, 'opt_in' among them when the
 *                      file has the column (pg_user_import_contact_row())
 * @param mixed $agreed the posted switch, '1' when on
 * @return array array('values' => the columns to write, 'refused' => whether
 *               the file says no)
 */
function pg_contact_import_row_opt_in(array $values, $agreed)
{
    $has_column = array_key_exists('opt_in', $values);
    $opt_in = pg_contact_import_opt_in($has_column, $values['opt_in'] ?? '', $agreed);
    $values['opt_in'] = $opt_in['value'];

    // Without the column only the switch answers: off, nobody was asked.
    if (!$has_column) {
        $values = array_merge($values, pg_contact_opt_in_columns($agreed === '1', true, $agreed));
    }

    return array('values' => $values, 'refused' => $opt_in['refused']);
}

/**
 * The switch that says the people of a file without an Opt In column agreed.
 * It starts off and hidden; pg_contact_import_opt_in_script() draws it once
 * such a file is chosen.
 *
 * @return string HTML for the card that holds the file box (#file)
 */
function pg_contact_import_opt_in_switch()
{
    return '<div class="my-3" id="opt_in_agreed_row" hidden>
                                    <div class="d-flex align-items-center gap-3">
                                        <input type="checkbox" class="pg-switch" id="opt_in_agreed" name="opt_in_agreed" value="1" aria-describedby="opt_in_agreed_hint" disabled>
                                        <label class="pg-text-2" for="opt_in_agreed">' . h(lang('These contacts agreed to receive commercial messages')) . '</label>
                                    </div>
                                    <div class="pg-field-help" id="opt_in_agreed_hint">' . h(lang('Asked because the file has no Opt In column. While this is off, new contacts are added as not opted in. Contacts already on file keep their status.')) . '</div>
                                </div>';
}

/**
 * The script of that switch, printed after the form.
 *
 * @param string $url the screen, which answers read_headings=1 with
 *                    pg_contact_import_answer_headings()
 * @return string HTML
 */
function pg_contact_import_opt_in_script($url)
{
    return '<script>
                // Asks the server whether the chosen file has an Opt In column
                // and draws the switch when it has none. Of a CSV file only
                // the start is sent; a workbook is read whole. Without an
                // answer the switch is drawn: a column in the file counts
                // over it anyway.
                (function () {
                    var box = document.getElementById("file");
                    var form = box.form;
                    var row = document.getElementById("opt_in_agreed_row");
                    var agreed = document.getElementById("opt_in_agreed");
                    var asked = 0;
                    var draw = function (on) {
                        row.hidden = !on;
                        agreed.disabled = !on;
                    };
                    var ask = function () {
                        var turn = ++asked;
                        var file = (box.files && box.files.length) ? box.files[0] : null;
                        draw(false);
                        if (!file) { return; }
                        file.slice(0, 4).arrayBuffer().then(function (head) {
                            var bytes = new Uint8Array(head);
                            var workbook = (bytes[0] === 0x50 && bytes[1] === 0x4B) || (bytes[0] === 0xD0 && bytes[1] === 0xCF);
                            var data = new FormData();
                            data.append("token", form.elements.token.value);
                            data.append("read_headings", "1");
                            data.append("file", workbook ? file : file.slice(0, 1048576), file.name);
                            return fetch("' . escape_javascript($url) . '", { method: "POST", body: data, credentials: "same-origin" });
                        }).then(function (response) {
                            return response.json();
                        }).then(function (answer) {
                            if (turn === asked) { draw(answer.asks_opt_in !== false); }
                        }).catch(function () {
                            if (turn === asked) { draw(true); }
                        });
                    };
                    box.addEventListener("change", function () {
                        // The answer is about one file: another one starts at off.
                        agreed.checked = false;
                        ask();
                    });
                    // A file the browser put back on return to the page.
                    window.addEventListener("pageshow", ask);
                })();
            </script>';
}

/**
 * Answers the script's question about the posted file in JSON and ends the
 * request. The token is checked here, as a refusal must be JSON as well.
 *
 * @param callable $field a heading's contacts column, false for none
 * @return void
 */
function pg_contact_import_answer_headings($field)
{
    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
    header('Content-Type: application/json; charset=utf-8');

    if (($session_token === '') || !hash_equals($session_token, $token)) {
        http_response_code(403);
        echo json_encode(array('status' => 'error', 'code' => 'token', 'message' => lang('Your session expired. Reload the page and try again.')));
        exit();
    }

    $upload = (isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : array();

    if (!is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        http_response_code(400);
        echo json_encode(array('status' => 'error', 'code' => 'file', 'message' => lang('Please select a file.')));
        exit();
    }

    echo json_encode(array(
        'status' => 'success',
        'asks_opt_in' => pg_contact_import_asks_opt_in(pg_contact_import_headings($upload['tmp_name'], (string) $upload['name']), $field),
    ));
    exit();
}

/**
 * What the import's result says about the opt-in status. Pure.
 *
 * @param int $imported      contacts added
 * @param int $opted_in      of them, opted in
 * @param int $opted_out     contacts on file before that a no opted out
 * @param int $kept          contacts added whose address opted out earlier
 * @return array array('notices' => plain sentences, 'warnings' => the same)
 */
function pg_contact_import_opt_in_result($imported, $opted_in, $opted_out, $kept)
{
    $result = array('notices' => array(), 'warnings' => array());

    if ($imported > 0) {
        $result['notices'][] = lang(array('string' => '{var:1} of them opted in, {var:2} not opted in.', 'vars' => array(pg_format_number($opted_in, 0), pg_format_number($imported - $opted_in, 0))));
    }

    if ($opted_out > 0) {
        $result['notices'][] = lang(array('string' => 'Contacts already on file that were opted out, because the file says no for their e-mail address: {var:1}', 'vars' => array(pg_format_number($opted_out, 0))));
    }

    if ($kept > 0) {
        $result['warnings'][] = lang(array('string' => 'Contacts imported as opted out, because their e-mail address opted out earlier: {var:1}', 'vars' => array(pg_format_number($kept, 0))));
    }

    return $result;
}

/**
 * Opts out the other contacts of an address the file says no for, as the
 * contact form and the API do, with their audit lines.
 *
 * @param string $address
 * @param int    $contact_id the contact the row made, 0 for none
 * @param int[]  $unaudited  contacts whose create line is not written yet:
 *                           that line carries the new status itself
 * @return int[] ids of the contacts changed
 */
function pg_contact_import_refuse_address($address, $contact_id, array $unaudited)
{
    if ((string) $address === '') {
        return array();
    }

    // The contacts of the address that are off already have their answer now.
    pg_contact_answered('email_address = ?', array((string) $address));

    $where = "(email_address = ?) AND (id != ?) AND (opt_in != 0)";
    $params = array((string) $address, (string) (int) $contact_id);
    $result = db_q("SELECT id FROM contacts WHERE " . $where, $params) or output_error('Query failed.');
    $ids = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $ids[] = (int) $row['id'];
    }

    if (!$ids) {
        return $ids;
    }

    $before = pg_audit_fetch_many('contacts', array_values(array_diff($ids, array_map('intval', $unaudited))));

    db_q("UPDATE contacts SET opt_in = 0" . pg_contact_answered_sql() . " WHERE " . $where, $params) or output_error('Query failed.');

    pg_audit_record_many('update', 'contacts', $before);

    return $ids;
}

/**
 * The consent_log event of a contact added opted in by the screen's switch.
 * The person did not answer in this request, so its address and browser are
 * not recorded. Pure.
 *
 * @param string $address
 * @param int    $contact_id
 * @param int    $user_id    the user imported with the contact, 0 for none
 * @return array for pg_consent_log_record()
 */
function pg_contact_import_consent_event($address, $contact_id, $user_id = 0)
{
    return array(
        'channel'    => 'email',
        'purpose'    => 'marketing',
        'status'     => 'granted',
        'source'     => 'import',
        'email'      => (string) $address,
        'contact_id' => (int) $contact_id,
        'user_id'    => (int) $user_id,
        'ip'         => '',
        'user_agent' => '',
    );
}

/**
 * Records that consent, unless the address's last recorded answer is a yes
 * already. A contact without an address has none to record.
 *
 * @param string $address
 * @param int    $contact_id
 * @param int    $user_id    the user imported with the contact, 0 for none
 * @return void
 */
function pg_contact_import_consent($address, $contact_id, $user_id = 0)
{
    if (((string) $address === '') || !pg_consent_log_ready()) {
        return;
    }

    $event = pg_contact_import_consent_event($address, $contact_id, $user_id);
    $current = pg_consent_log_current(pg_consent_log_rows(array('email' => $event['email'], 'contact_id' => $event['contact_id'])));

    if (pg_consent_log_changes($current, array('email:marketing' => true))) {
        pg_consent_log_record($event);
    }
}
