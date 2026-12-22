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
