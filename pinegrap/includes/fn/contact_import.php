<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How Import Contacts (import_contacts.php) reads a file: its rows, its
 * address cells, what makes a row a contact and how a row updates the member
 * it matches. The other cells are read by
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import_consent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');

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
    $address = pg_email_address_pasted(trim(pg_csv_formula_unguard(trim((string) $cell))));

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
 * default rate) with a problem. An Opt In cell is '1', '0' or, when it says
 * nothing, '' (pg_opt_in_answer()); a word that is neither yes nor no has a
 * problem, an empty cell or a dash has none.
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

    if ($column === 'opt_in') {
        $answer = pg_opt_in_answer($cell);
        $text = trim((string) pg_csv_formula_unguard(trim((string) $cell)));

        if (($answer !== null) || preg_match('/^[-–—]*$/u', $text)) {
            return array('value' => ($answer === null) ? '' : ($answer ? '1' : '0'), 'problem' => '');
        }

        return array('value' => '', 'problem' => pg_contact_import_opt_in_problem($heading, $text));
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
 * The sentence for a consent cell that is neither yes nor no.
 *
 * @param string $heading the file's heading
 * @param string $text    the cell
 * @return string
 */
function pg_contact_import_opt_in_problem($heading, $text)
{
    return lang(array('string' => 'Column {var:1}: "{var:2}" is neither yes nor no, so it was read as an empty cell.', 'vars' => array($heading, $text)));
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
 * The contacts column of a heading the two screens' own lists do not know:
 * the words a lead scanner, a mail program or a spreadsheet writes in
 * English, and those of the languages the software ships. Case, accents,
 * spaces and signs make no difference. A word that means something else in
 * another of these languages (Service, a department in French) is not in the
 * list and stays an unknown heading, which the result names. The consent
 * column is known in more languages (pg_contact_import_consent_heading());
 * one that asks the opposite is no contacts column. Pure.
 *
 * @param mixed $heading
 * @return string|false
 */
function pg_contact_import_heading($heading)
{
    static $columns = null;

    if ($columns === null) {
        $columns = array();
        $words = array(
            'salutation' => 'anrede civilite tratamiento',
            'first_name' => 'givenname forename vorname prenom nombre nombres',
            'last_name' => 'surname familyname nachname familienname nom nomdefamille apellido apellidos',
            'company' => 'companyname organisation organizationname organisationname firma firmenname unternehmen societe entreprise raisonsociale empresa compania',
            'title' => 'jobfunction funktion berufsbezeichnung fonction poste cargo puesto',
            'department' => 'abteilung departamento',
            'business_address_1' => 'streetaddress adresse strasse anschrift rue direccion calle',
            'business_city' => 'town citytown towncity ort stadt wohnort ville ciudad localidad poblacion',
            'business_state' => 'stateprovince province county bundesland provincia',
            'business_country' => 'countryregion land pays pais',
            'business_zip_code' => 'postcode zippostalcode zippostcode postleitzahl plz codepostal codigopostal',
            'business_phone' => 'telephone telephonenumber tel telefon telefonnummer telefono telephoneprofessionnel geschaftstelefon telefonodelaempresa',
            'business_fax' => 'telefax faxnummer',
            'mobile_phone' => 'mobilenumber mobil mobiltelefon mobilnummer handy handynummer telephonemobile telephoneportable portable movil telefonomovil',
            'email_address' => 'mail emailaddress emailadresse adresseemail courriel adressecourriel correo correoelectronico direcciondecorreoelectronico',
            'website' => 'webseite homepage siteweb siteinternet sitioweb paginaweb',
            'lead_source' => 'leadquelle sourceduprospect origendelclientepotencial',
            'description' => 'remark remarks beschreibung bemerkung bemerkungen notiz notizen kommentar remarque remarques commentaire commentaires descripcion nota notas observaciones comentario comentarios',
        );

        foreach ($words as $column => $list) {
            foreach (explode(' ', $list) as $word) {
                $columns[$word] = $column;
            }
        }
    }

    $word = str_replace('ß', 'ss', pg_list_search_bare(pg_list_search_fold((string) $heading)));
    $word = (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $word);

    if (isset($columns[$word])) {
        return $columns[$word];
    }

    return (pg_contact_import_consent_heading($heading) === 'asks') ? 'opt_in' : false;
}

/**
 * The contacts column of each heading of a file. A German list writes the
 * surname under "Name", beside "Vorname"; alone, "Name" is the first name.
 *
 * @param array    $headings
 * @param callable $field    a heading's contacts column, false for none
 * @return array  column names by the headings' keys, false for none
 */
function pg_contact_import_columns($headings, $field)
{
    $columns = array_map($field, $headings);
    $words = array_map(function ($heading) {
        return mb_strtolower(trim((string) $heading), 'UTF-8');
    }, $headings);

    if (in_array('vorname', $words, true) && !in_array('last_name', $columns, true)) {
        foreach (array_keys($words, 'name', true) as $key) {
            $columns[$key] = 'last_name';
        }
    }

    return $columns;
}

/**
 * The heading rows of a file as the import reads them: one for a CSV file,
 * one a sheet for a workbook, whose sheet is chosen after the upload. A file
 * or a sheet without a heading row, or one that cannot be read, gives none.
 *
 * @param string $path the file on disk
 * @param string $name its name
 * @param string     $encoding the character set picked for a CSV file
 * @param array|null $read     set to what a CSV file was read as
 *                             (pg_csv_read_state()), null for a workbook
 * @return array[] rows of headings, by the sheet's number (0 for a CSV file)
 */
function pg_contact_import_headings($path, $name, $encoding = '', &$read = null)
{
    $kind = pg_sheet_import_content_kind($path, $name);
    $headings = array();
    $read = null;

    if ($kind === '') {
        $handle = pg_csv_open($path, $error, $encoding, $read);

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
                $headings[$sheet] = $row;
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
 * the cell decides: a yes, a no, or nothing said, which opts nobody in and
 * takes no consent away. Without one the screen's switch does, never the
 * database column's default of 1. Pure.
 *
 * @param bool  $has_column the file has an Opt In column
 * @param mixed $cell       its cell in the row
 * @param mixed $agreed     the posted switch, '1' when on
 * @return array array('value' => '1' or '0', 'refused' => whether the file
 *               says no, which counts for every contact of the address,
 *               'silent' => whether the row's cell said nothing)
 */
function pg_contact_import_opt_in($has_column, $cell, $agreed)
{
    if (!$has_column) {
        return array('value' => ($agreed === '1') ? '1' : '0', 'refused' => false, 'silent' => false);
    }

    $answer = pg_opt_in_answer($cell);

    return array('value' => ($answer === true) ? '1' : '0', 'refused' => $answer === false, 'silent' => $answer === null);
}

/**
 * The contact columns of an imported row with its opt-in status: always
 * among them, so the database column's default never counts, and marked as
 * not asked where neither the cell nor the switch answered.
 *
 * @param array $values contacts column => value, 'opt_in' (the cell, or what
 *                      pg_contact_import_value() read) among them when the
 *                      file has the column
 * @param mixed $agreed the posted switch, '1' when on
 * @return array array('values' => the columns to write, 'refused' and
 *               'silent' => as pg_contact_import_opt_in() says)
 */
function pg_contact_import_row_opt_in(array $values, $agreed)
{
    $has_column = array_key_exists('opt_in', $values);
    $opt_in = pg_contact_import_opt_in($has_column, $values['opt_in'] ?? '', $agreed);
    $asked = $has_column ? !$opt_in['silent'] : ($agreed === '1');
    $values = array_merge($values, pg_contact_opt_in_columns($asked, true, $opt_in['value']));

    return array('values' => $values, 'refused' => $opt_in['refused'], 'silent' => $opt_in['silent']);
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
                // over it anyway. On a form with pg_csv_set_field() the headings
                // are read in the set picked there.
                (function () {
                    var box = document.getElementById("file");
                    var set = document.getElementById("csv_set");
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
                            if (set) { data.append(set.name, set.value); }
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
                    if (set) { set.addEventListener("change", ask); }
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

    // The script sends the first 1 MB: half a letter at its end would refuse a
    // right pick of the character set.
    if (((int) ($upload['size'] ?? 0) === 1048576) && (pg_sheet_import_content_kind($upload['tmp_name'], (string) $upload['name']) === '')) {
        require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
        pg_products_import_whole_lines($upload['tmp_name']);
    }

    echo json_encode(array(
        'status' => 'success',
        'asks_opt_in' => pg_contact_import_asks_opt_in(pg_contact_import_headings($upload['tmp_name'], (string) $upload['name'], pg_csv_set_posted()), $field),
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
 * @param bool $updates      the result names updated contacts as well, so
 *                           the sentence says it is about the new ones
 * @param int $moved         updated contacts opted out as their new address
 *                           opted out earlier
 * @param int $silent        rows whose Opt In cell said nothing
 * @return array array('notices' => plain sentences, 'warnings' => the same)
 */
function pg_contact_import_opt_in_result($imported, $opted_in, $opted_out, $kept, $updates = false, $moved = 0, $silent = 0)
{
    $result = array('notices' => array(), 'warnings' => array());

    if ($imported > 0) {
        $vars = array(pg_format_number($opted_in, 0), pg_format_number($imported - $opted_in, 0));
        $result['notices'][] = $updates
            ? lang(array('string' => 'Of the new contacts, {var:1} are opted in and {var:2} are not.', 'vars' => $vars))
            : lang(array('string' => '{var:1} of them opted in, {var:2} not opted in.', 'vars' => $vars));
    }

    if ($opted_out > 0) {
        $result['notices'][] = lang(array('string' => 'Contacts already on file that were opted out, because the file says no for their e-mail address: {var:1}', 'vars' => array(pg_format_number($opted_out, 0))));
    }

    if ($silent === 1) {
        $result['notices'][] = lang('In 1 row the Opt In cell said neither yes nor no. A new contact is not opted in by it, and contacts already on file keep their status.');
    } elseif ($silent > 1) {
        $result['notices'][] = lang(array('string' => 'In {var:1} rows the Opt In cell said neither yes nor no. New contacts are not opted in by it, and contacts already on file keep their status.', 'vars' => array(pg_format_number($silent, 0))));
    }

    if ($kept > 0) {
        $result['warnings'][] = lang(array('string' => 'Contacts imported as opted out, because their e-mail address opted out earlier: {var:1}', 'vars' => array(pg_format_number($kept, 0))));
    }

    if ($moved > 0) {
        $result['warnings'][] = lang(array('string' => 'Updated contacts that were opted out, because their new e-mail address opted out earlier: {var:1}', 'vars' => array(pg_format_number($moved, 0))));
    }

    return $result;
}

/**
 * Opts out the other contacts of an address the file says no for, as the
 * contact form and the API do, with their audit lines. A no uploaded for a
 * contact on file is staff's answer and kept as such (source panel); it is
 * announced to nobody, an import being a bulk path.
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
    pg_contact_answered(pg_email_address_sql('email_address', $address));

    $where = "(" . pg_email_address_sql('email_address', $address) . ") AND (id != ?) AND (opt_in != 0)";
    $params = array((string) (int) $contact_id);
    $result = db_q("SELECT id FROM contacts WHERE " . $where, $params) or output_error('Query failed.');
    $ids = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $ids[] = (int) $row['id'];
    }

    if ($ids) {
        $before = pg_audit_fetch_many('contacts', array_values(array_diff($ids, array_map('intval', $unaudited))));

        db_q("UPDATE contacts SET opt_in = 0" . pg_contact_answered_sql() . " WHERE " . $where, $params) or output_error('Query failed.');

        pg_audit_record_many('update', 'contacts', $before);
    }

    $made = array_merge(array((int) $contact_id), array_map('intval', $unaudited));
    $on_file = (int) db_value("SELECT id FROM contacts WHERE (" . pg_email_address_sql('email_address', $address) . ") AND (id NOT IN (" . implode(', ', $made) . ")) ORDER BY id LIMIT 1");

    if ($on_file > 0) {
        pg_consent_log_staff($on_file, $address, false, array('source' => 'panel', 'announce' => false));
    }

    return $ids;
}

/**
 * A row's opt-in as the new contact takes it: a yes for an address that
 * refused before, also through a contact that is gone, comes in as a no
 * (pg_marketing_refused_before()). Nobody answered here, so no consent row is
 * written for it. Asked before the contact is written.
 *
 * @param array  $row_opt_in pg_contact_import_row_opt_in()
 * @param string $address
 * @param bool   $has_column the file has an Opt In column
 * @return array the same with 'held': whether the yes was not taken
 */
function pg_contact_import_hold_refusal(array $row_opt_in, $address, $has_column)
{
    $row_opt_in['held'] = ($row_opt_in['values']['opt_in'] === '1')
        && ((string) $address !== '')
        && pg_marketing_refused_before($address, 'email', $has_column);

    if ($row_opt_in['held']) {
        $row_opt_in['values']['opt_in'] = '0';
    }

    return $row_opt_in;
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

/**
 * What a row does when the import updates the contacts whose member ID
 * matches. A member ID that is not whole (shortened by the spreadsheet, or
 * longer than the column) is another one, so the row is not used, like one
 * with an unreadable end date. Pure.
 *
 * @param array    $member_id   the cell as pg_contact_import_value() read it
 * @param array    $matches     ids of the contacts that carry it
 * @param callable $may_edit    whether the user may edit a contact, by its id
 * @param bool     $end_problem the row's end date cannot be read
 * @return array array('action' => 'create', 'update' or 'skip',
 *               'contact_id' => the contact to update, else 0, 'reason' =>
 *               of a skip: 'end', 'unreadable', 'several' or 'access')
 */
function pg_contact_import_member_action(array $member_id, array $matches, $may_edit, $end_problem)
{
    $skip = function ($reason) {
        return array('action' => 'skip', 'contact_id' => 0, 'reason' => $reason);
    };

    if ($end_problem) {
        return $skip('end');
    }

    if ($member_id['problem'] !== '') {
        return $skip('unreadable');
    }

    if (($member_id['value'] === '') || !$matches) {
        return array('action' => 'create', 'contact_id' => 0, 'reason' => '');
    }

    if (count($matches) > 1) {
        return $skip('several');
    }

    $contact_id = (int) reset($matches);

    return $may_edit($contact_id) ? array('action' => 'update', 'contact_id' => $contact_id, 'reason' => '') : $skip('access');
}

/**
 * The contacts that carry a member ID, compared as sign-in and renewals
 * compare it (the column's collation). Rows this import wrote count.
 *
 * @param string $member_id
 * @return int[]
 */
function pg_contact_import_member_matches($member_id)
{
    if ((string) $member_id === '') {
        return array();
    }

    // Two are enough to know that it is not one contact's own.
    return pg_contact_import_ids("SELECT id FROM contacts WHERE member_id = ? ORDER BY id LIMIT 2", array((string) $member_id));
}

/**
 * The first column of a query's rows as whole numbers.
 *
 * @param string $query
 * @param array  $params
 * @return int[]
 */
function pg_contact_import_ids($query, array $params)
{
    $result = db_q($query, $params) or output_error('Query failed.');
    $ids = array();

    while ($row = mysqli_fetch_row($result)) {
        $ids[] = (int) $row[0];
    }

    return $ids;
}

/**
 * Why the row was skipped, naming its member ID.
 *
 * @param string $reason    pg_contact_import_member_action()'s reason
 * @param mixed  $member_id the cell as written
 * @return string '' for the end date, which pg_contact_import_member_end_problem() names
 */
function pg_contact_import_member_skip_sentence($reason, $member_id)
{
    $vars = array(trim((string) $member_id));

    if ($reason === 'several') {
        return lang(array('string' => 'Several contacts have the member ID "{var:1}", so the row was not imported.', 'vars' => $vars));
    }

    if ($reason === 'access') {
        return lang(array('string' => 'You may not edit the contact with the member ID "{var:1}", so the row was not imported.', 'vars' => $vars));
    }

    if ($reason === 'unreadable') {
        return lang(array('string' => 'The member ID "{var:1}" is shortened or too long, so the row was not imported. Correct it in the file.', 'vars' => $vars));
    }

    return '';
}

/**
 * That a row corrected a contact an earlier row of the same file made or
 * corrected already: one member ID given to two people reads like that.
 *
 * @param mixed $member_id  the cell as written
 * @param int   $first_line the file line of the earlier row, 0 for none
 * @param int   $line       the file line of the row
 * @return string '' when no other row was there before
 */
function pg_contact_import_member_again_sentence($member_id, $first_line, $line)
{
    if (((int) $first_line === 0) || ((int) $first_line === (int) $line)) {
        return '';
    }

    return lang(array('string' => 'The member ID "{var:1}" is also in line {var:2}, so this row was written over the same contact. Check whether they are two people.', 'vars' => array(trim((string) $member_id), (int) $first_line)));
}

/**
 * The columns a row writes over the contact it matched: its filled cells. An
 * empty cell clears nothing, and one that cannot be used leaves the stored
 * value and is named. The member ID is the stored one already, and the opt-in
 * has its own rule (pg_contact_import_opt_in()). Pure.
 *
 * @param array $row          the cells by file column, the address as
 *                            pg_contact_import_email() read it
 * @param array $column_names file column index => contacts column
 * @param array $columns      file column index => heading as written
 * @param array $lengths      contacts column => its length in characters
 * @return array array('values' => contacts column => value, 'problems' => sentences)
 */
function pg_contact_import_update_values($row, $column_names, $columns, $lengths)
{
    $kept_when_unread = pg_import_contact_yes_no_columns() + array('affiliate_commission_rate' => true);
    $values = array();
    $problems = array();

    foreach ($column_names as $key => $column) {
        $text = trim(pg_csv_formula_unguard(trim((string) ($row[$key] ?? ''))));

        if (($text === '') || ($column === 'member_id')) {
            continue;
        }

        $heading = trim((string) ($columns[$key] ?? $column));
        $read = pg_contact_import_value($column, $row[$key], $lengths[$column] ?? 0, $heading);

        if (($read['problem'] !== '') && (isset($kept_when_unread[$column]) || (pg_contact_import_shortened($column, $row[$key]) !== ''))) {
            $problems[] = pg_contact_import_kept_sentence($heading, $text);
            continue;
        }

        if ($column === 'opt_in') {
            continue;
        }

        if ($read['problem'] !== '') {
            $problems[] = $read['problem'];
        }

        $values[$column] = $read['value'];
    }

    return array('values' => $values, 'problems' => $problems);
}

/**
 * The sentence for a cell that cannot be used in a row that updates.
 *
 * @param string $heading the file's heading
 * @param string $text    the cell
 * @return string
 */
function pg_contact_import_kept_sentence($heading, $text)
{
    return lang(array('string' => 'Column {var:1}: "{var:2}" cannot be used, so the contact keeps its value.', 'vars' => array($heading, $text)));
}

/**
 * Writes a row's values over a contact with what the contact form does on a
 * save: its audit line, the opt-out of the address it moves to, the e-mails
 * waiting for its old address and the affiliate's key codes. An affiliate
 * code of another contact, or one that would take a code with commissions
 * away, is not written. The opt-in is only ever turned off.
 *
 * @param int        $contact_id
 * @param array      $values  pg_contact_import_update_values()
 * @param bool       $refused the file says no to commercial messages
 * @param int|string $user_id
 * @return array array('before' and 'after' => the contact's address,
 *               member ID, end date, opt-in and affiliate columns,
 *               'problems' => sentences)
 */
function pg_contact_import_update($contact_id, array $values, $refused, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    $contact_id = (int) $contact_id;
    $problems = array();
    $before = pg_contact_import_stored($contact_id);

    if (isset($values['affiliate_code'])) {
        if (pg_contact_form_affiliate_code_taken($values['affiliate_code'], $contact_id)) {
            $problems[] = lang(array('string' => 'The affiliate code "{var:1}" belongs to another contact, so the contact keeps its own.', 'vars' => array($values['affiliate_code'])));
            unset($values['affiliate_code']);
        } elseif (pg_contact_form_affiliate_code_loses($values['affiliate_code'], $contact_id)) {
            $problems[] = lang('This affiliate code has commissions, so it stays as it is: they are found by the code. To stop new commissions, switch Approved off.');
            unset($values['affiliate_code']);
        }
    }

    $approved = $values['affiliate_approved'] ?? $before['affiliate_approved'];
    $moved = AFFILIATE_PROGRAM ? pg_affiliate_switch_moved($before['affiliate_approved'], $approved) : '';

    if (($moved === 'on') && (trim((string) ($values['affiliate_code'] ?? $before['affiliate_code'])) === '')) {
        $values['affiliate_code'] = generate_affiliate_code();
    }

    $audit_before = pg_audit_fetch('contacts', $contact_id);
    $values['user'] = (string) $user_id;

    // The columns come from convert_column_name(), never from the file.
    db_q(
        "UPDATE contacts
        SET " . implode(' = ?, ', array_keys($values)) . " = ?, timestamp = UNIX_TIMESTAMP()" . ($refused ? ", opt_in = 0" . pg_contact_answered_sql() : '') . "
        WHERE id = ?",
        array_merge(array_map('strval', array_values($values)), array((string) $contact_id))) or output_error('Query failed.');

    $email = $values['email_address'] ?? '';

    if (!$refused && pg_email_given($before['email_address'], $email)) {
        if (pg_email_keep_opt_out($contact_id, $email, false, true, false)) {
            pg_consent_log_staff($contact_id, $email, false, array('source' => 'panel', 'announce' => false));
        }
    }

    pg_audit_record('update', 'contacts', $contact_id, $audit_before);
    pg_contact_left_behind(array($contact_id => $audit_before));

    $after = pg_contact_import_stored($contact_id);
    pg_email_move_waiting_mail($before['email_address'], $after['email_address']);

    if (AFFILIATE_PROGRAM && pg_contact_form_affiliate_key_code_due(array('affiliate_approved' => $approved), $before, $after['affiliate_code'])) {
        pg_contact_form_affiliate_key_code($after['affiliate_code'], $user_id);
    }

    if ($moved === 'on') {
        pg_affiliate_codes_switch($after['affiliate_code'], true, $user_id);
        pg_announce('affiliate.approved', pg_affiliate_approved_event($contact_id, $after['affiliate_code'], $after['affiliate_name']));
    } elseif ($moved === 'off') {
        pg_affiliate_codes_switch($before['affiliate_code'], false, $user_id);
    }

    return array('before' => $before, 'after' => $after, 'problems' => $problems);
}

/**
 * The columns of a contact that a write over it acts on.
 *
 * @param int $contact_id
 * @return array column => string
 */
function pg_contact_import_stored($contact_id)
{
    $result = db_q("SELECT email_address, opt_in, member_id, expiration_date, affiliate_approved, affiliate_code, affiliate_name FROM contacts WHERE id = ?", array((string) (int) $contact_id)) or output_error('Query failed.');

    return array_map('strval', (array) mysqli_fetch_assoc($result));
}

/**
 * The contact a row stands for when only new addresses are imported: of the
 * contacts with its address the oldest one the user may edit. Pure.
 *
 * @param array    $contact_ids oldest first
 * @param callable $may_edit    whether the user may edit a contact, by its id
 * @return int 0 for none
 */
function pg_contact_import_known_contact(array $contact_ids, $may_edit)
{
    foreach ($contact_ids as $contact_id) {
        if ($may_edit((int) $contact_id)) {
            return (int) $contact_id;
        }
    }

    return 0;
}

/**
 * The ticked groups a contact already on file joins: not those it is in, nor
 * a list its address left. Pure.
 *
 * @param array $group_ids the ticked groups
 * @param array $member_of groups it is in
 * @param array $left      groups its address left
 * @return int[]
 */
function pg_contact_import_known_joins(array $group_ids, array $member_of, array $left)
{
    $joins = array_diff(array_map('intval', $group_ids), array_map('intval', $member_of), array_map('intval', $left), array(0));

    return array_values(array_unique($joins));
}

/**
 * Puts a contact already on file into the ticked groups it may join
 * (pg_contact_import_known_joins()). The caller announces them.
 *
 * @param int    $contact_id
 * @param string $address    its address
 * @param array  $group_ids  the ticked groups
 * @param bool   $by_address the contact stands for its address: a group that
 *                           has another contact of it is left alone
 * @return int[] the groups joined
 */
function pg_contact_import_join_known($contact_id, $address, array $group_ids, $by_address)
{
    if (!$group_ids) {
        return array();
    }

    $id = (string) (int) $contact_id;
    $same = "(contacts.id = ?) OR ((" . pg_email_address_sql('contacts.email_address', $address) . ") AND (contacts.email_address != ''))";

    $member_of = $by_address
        ? pg_contact_import_ids("SELECT DISTINCT x.contact_group_id FROM contacts_contact_groups_xref x INNER JOIN contacts ON contacts.id = x.contact_id WHERE " . $same, array($id))
        : pg_contact_import_ids("SELECT contact_group_id FROM contacts_contact_groups_xref WHERE contact_id = ?", array($id));
    $left = pg_contact_import_ids("SELECT DISTINCT opt_in.contact_group_id FROM opt_in INNER JOIN contacts ON contacts.id = opt_in.contact_id WHERE (opt_in.opt_in = 0) AND (" . $same . ")", array($id));
    $joined = pg_contact_import_known_joins($group_ids, $member_of, $left);

    foreach ($joined as $group_id) {
        db_q("INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id) VALUES (?, ?)", array($id, (string) $group_id)) or output_error('Query failed.');
    }

    return $joined;
}

/**
 * What the import's result says about its rows. Pure.
 *
 * @param string $mode   the import mode
 * @param array  $counts created, updated, skipped, joined (contacts on file
 *                       that joined a ticked group) and unaddressed (contacts
 *                       added without an e-mail address)
 * @return array array('notices' => plain sentences, the first one the total)
 */
function pg_contact_import_result($mode, array $counts)
{
    $count = array_map(function ($number) {
        return pg_format_number($number, 0);
    }, $counts);

    $notices = array(($mode === 'update_member_contacts')
        ? lang(array('string' => 'Contacts updated: {var:1}, created: {var:2}. Rows skipped: {var:3}.', 'vars' => array($count['updated'], $count['created'], $count['skipped'])))
        : (($counts['created'] === 1)
            ? lang('1 contact was imported')
            : lang(array('string' => '{var:1} contacts were imported', 'vars' => $count['created']))));

    if ($counts['joined'] > 0) {
        $notices[] = lang(array('string' => 'Contacts already on file that joined the selected contact groups: {var:1}', 'vars' => array($count['joined'])));
    }

    if (($mode === 'only_import_unique_contacts') && ($counts['unaddressed'] > 0)) {
        $notices[] = lang(array('string' => 'Contacts added without an e-mail address, so not compared with those on file: {var:1}', 'vars' => array($count['unaddressed'])));
    }

    return array('notices' => $notices);
}

/**
 * The problems with those of skipped rows and of rows written over an earlier
 * one (a third element of true) first, so the limited list names them before
 * the values that were changed. Pure.
 *
 * @param array $problems list of array(line, sentence[, true])
 * @return array
 */
function pg_contact_import_skipped_first(array $problems)
{
    $skipped = array_filter($problems, function ($problem) {
        return !empty($problem[2]);
    });

    return array_merge(array_values($skipped), array_values(array_diff_key($problems, $skipped)));
}
