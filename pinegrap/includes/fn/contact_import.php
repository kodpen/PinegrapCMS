<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How Import Contacts (import_contacts.php) reads a file: its rows, its
 * address cells and what makes a row a contact. The other cells are read by
 * pg_import_contact_value() (includes/fn/ecommerce.php), which the user
 * import shares.
 *
 * Loaded by import_contacts.php (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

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
 * One cell of the row as pg_import_contact_value() reads it, with the
 * contact form's limits on the commission rate: a negative one lost its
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
 * Whether the row would make a contact with nothing in it: no value in any
 * column the import knows, a permission, a date or a commission rate alone
 * not counting. Asked after a refused address was emptied.
 *
 * @param array $row          the cells by file column
 * @param array $column_names file column index => contacts column
 * @return bool
 */
function pg_contact_import_row_empty($row, $column_names)
{
    $flags = pg_import_contact_yes_no_columns() + array('expiration_date' => true, 'affiliate_commission_rate' => true);

    foreach ($column_names as $key => $column) {
        if (!isset($flags[$column]) && (trim((string) ($row[$key] ?? '')) !== '')) {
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

    db_q("UPDATE contacts SET opt_in = 0 WHERE " . $where, $params) or output_error('Query failed.');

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
 * @return array for pg_consent_log_record()
 */
function pg_contact_import_consent_event($address, $contact_id)
{
    return array(
        'channel'    => 'email',
        'purpose'    => 'marketing',
        'status'     => 'granted',
        'source'     => 'import',
        'email'      => (string) $address,
        'contact_id' => (int) $contact_id,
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
 * @return void
 */
function pg_contact_import_consent($address, $contact_id)
{
    if (((string) $address === '') || !pg_consent_log_ready()) {
        return;
    }

    $event = pg_contact_import_consent_event($address, $contact_id);
    $current = pg_consent_log_current(pg_consent_log_rows(array('email' => $event['email'], 'contact_id' => $event['contact_id'])));

    if (pg_consent_log_changes($current, array('email:marketing' => true))) {
        pg_consent_log_record($event);
    }
}
