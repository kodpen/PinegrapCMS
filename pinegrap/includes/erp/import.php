<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - accounts imported from a CSV file.
 *
 * The screen (erp_accounts_import.php) only moves the file about and draws
 * tables; everything that reads, interprets or checks a row is here, with no
 * HTML and no request state, so the same functions can be run from the command
 * line against a sample file.
 *
 * A spreadsheet export is rarely the file the importer would like: the
 * delimiter depends on the locale the sheet was saved in, the encoding on the
 * program, and the column names on whoever typed them. So the file is sniffed
 * rather than specified: the delimiter is counted, the bytes are converted to
 * UTF-8 when they are not already, and the header is matched against Turkish
 * and English names for each field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * How many rows an import writes between two commits.
 */
if (!defined('ERP_IMPORT_BATCH_SIZE')) {
    define('ERP_IMPORT_BATCH_SIZE', 100);
}

/**
 * The largest file the screen accepts, in bytes.
 */
if (!defined('ERP_IMPORT_MAX_BYTES')) {
    define('ERP_IMPORT_MAX_BYTES', 5 * 1024 * 1024);
}

/**
 * The fields a row can be mapped onto.
 *
 * Each field carries the label the screen shows, the column length it is
 * trimmed to, and the header names it is recognised by
 * (erp_import_field_synonyms()). The translated label is added to the
 * synonyms at run time, so a file made from the template maps itself
 * whatever language the panel is in.
 *
 * @return array  field => ['label' => string, 'length' => int, 'synonyms' => array]
 */
function erp_import_fields()
{
    static $fields = null;

    if ($fields !== null) {
        return $fields;
    }

    $fields = array(
        'title' => array('label' => lang('Name'), 'length' => 255),
        'kind' => array('label' => lang('Type'), 'length' => 20),
        'is_person' => array('label' => lang('Taxpayer'), 'length' => 10),
        'tax_number' => array('label' => erp_tax_id_label(), 'length' => erp_tax_number_width()),
        'tax_office' => array('label' => lang('Tax Office'), 'length' => 100),
        'email' => array('label' => lang('E-mail Address'), 'length' => 255),
        'phone' => array('label' => lang('Phone Number'), 'length' => 50),
        'address' => array('label' => lang('Address'), 'length' => 255),
        'district' => array('label' => lang('District'), 'length' => 100),
        'city' => array('label' => lang('City'), 'length' => 100),
        'state' => array('label' => lang('State / Province'), 'length' => 100),
        'postcode' => array('label' => lang('Postal Code'), 'length' => 20),
        'country_code' => array('label' => lang('Country'), 'length' => 2),
        'currency' => array('label' => lang('Currency'), 'length' => 3),
        'status' => array('label' => lang('Status'), 'length' => 10),
        'notes' => array('label' => lang('Notes'), 'length' => 65535),
        'payment_days' => array('label' => lang('Payment Term (days)'), 'length' => 4),
        'overdue_notify_days' => array('label' => lang('Reminder threshold (days)'), 'length' => 4),
        'overdue_notify_customer' => array('label' => lang('Remind the customer'), 'length' => 10),
    );

    $synonyms = erp_import_field_synonyms();

    foreach ($fields as $field => $definition) {
        $fields[$field]['synonyms'] = $synonyms[$field];
        $fields[$field]['synonyms'][] = $definition['label'];
    }

    return $fields;
}

/**
 * The header names each field is recognised by, whatever the panel language.
 *
 * Besides the common names, each field knows the heading the accounts export
 * writes for it (erp_export_columns()) in English and in Turkish: the export
 * writes headings in the panel language, so a file taken from a site in the
 * other language, or written before the language was switched, still loads.
 * The order of the fields decides ties (erp_import_guess_field()).
 *
 * @return array  field => synonyms
 */
function erp_import_field_synonyms()
{
    static $synonyms = null;

    if ($synonyms !== null) {
        return $synonyms;
    }

    $synonyms = array(
        'title' => array(
            'unvan', 'ünvan', 'ad', 'adı', 'adi', 'firma', 'firma adı', 'cari adı', 'cari', 'cari hesap', 'hesap adı',
            'müşteri', 'müşteri adı', 'ünvanı', 'cari ünvanı', 'cari ünvan', 'firma ünvanı', 'müşteri ünvanı', 'ticari ünvan',
            'ticari ünvanı', 'name', 'company', 'company name', 'account', 'account name', 'title', 'customer'),
        'kind' => array(
            'tür', 'tur', 'türü', 'tip', 'tipi', 'cari türü', 'hesap türü', 'type', 'kind', 'account type'),
        'is_person' => array(
            'mükellef', 'mükellef türü', 'şahıs', 'şahıs/şirket', 'kişi', 'taxpayer', 'person', 'is person', 'entity'),
        'tax_number' => array(
            'vkn', 'tckn', 'vkn/tckn', 'vkn / tckn', 'vergi no', 'vergi numarası', 'vergi numarasi', 'tc', 'tc kimlik',
            'tc kimlik no', 'kimlik no', 'tc kimlik numarası', 'vergi kimlik no', 'vergi kimlik numarası', 'tckn/vkn',
            'vergi no / tckn', 'tax number', 'tax no', 'tax id', 'vat number', 'tin'),
        'tax_office' => array(
            'vergi dairesi', 'vd', 'tax office'),
        'email' => array(
            'e-posta', 'eposta', 'e posta', 'e-posta adresi', 'mail', 'e-mail', 'email', 'email address', 'e-mail address'),
        'phone' => array(
            'telefon', 'tel', 'telefon no', 'telefon numarası', 'cep', 'cep telefonu', 'gsm', 'phone', 'phone number',
            'mobile', 'mobile phone'),
        'address' => array(
            'adres', 'açık adres', 'address', 'street', 'address 1'),
        'district' => array(
            'ilçe', 'ilce', 'semt', 'district', 'town'),
        'city' => array(
            'il', 'şehir', 'sehir', 'city'),
        'state' => array(
            'eyalet', 'state', 'province', 'region', 'state / province', 'state/province'),
        'postcode' => array(
            'posta kodu', 'pk', 'postcode', 'post code', 'postal code', 'zip', 'zip code'),
        'country_code' => array(
            'ülke', 'ulke', 'ülke kodu', 'country', 'country code'),
        'currency' => array(
            'para birimi', 'döviz', 'doviz', 'currency', 'currency code'),
        'status' => array(
            'durum', 'durumu', 'status', 'active'),
        'notes' => array(
            'not', 'notlar', 'açıklama', 'aciklama', 'notes', 'note', 'description', 'comments'),
        'payment_days' => array(
            'vade', 'vade günü', 'vade gunu', 'vade gün', 'vade gun', 'ödeme vadesi', 'odeme vadesi', 'payment days',
            'payment term', 'payment terms', 'terms', 'due days'),
        'overdue_notify_days' => array(
            'hatırlatma eşiği', 'hatirlatma esigi', 'hatırlatma günü', 'hatirlatma gunu', 'gecikme eşiği', 'gecikme esigi',
            'reminder days', 'reminder threshold', 'overdue days', 'overdue reminder'),
        'overdue_notify_customer' => array(
            'müşteriye hatırlat', 'musteriye hatirlat', 'müşteriye yaz', 'musteriye yaz', 'müşteriye hatırlatma', 'musteriye hatirlatma',
            'notify customer', 'remind customer', 'customer reminder', 'customer reminders'),
    );

    // English source of each export heading; the tax id heading depends on
    // the country and both its forms are among the common names.
    $headings = array(
        'title' => 'Name', 'kind' => 'Type', 'is_person' => 'Taxpayer', 'tax_office' => 'Tax Office',
        'email' => 'E-mail Address', 'phone' => 'Phone Number', 'address' => 'Address', 'district' => 'District',
        'city' => 'City', 'state' => 'State / Province', 'postcode' => 'Postal Code', 'country_code' => 'Country',
        'currency' => 'Currency', 'status' => 'Status', 'notes' => 'Notes', 'payment_days' => 'Payment Term (days)',
        'overdue_notify_days' => 'Reminder threshold (days)', 'overdue_notify_customer' => 'Remind the customer',
    );

    foreach ($headings as $field => $heading) {
        $synonyms[$field][] = $heading;
        $synonyms[$field][] = lang(array('string' => $heading, 'language' => 'tr'));
    }

    return $synonyms;
}

/**
 * A header name reduced to what two people typing the same thing share.
 *
 * Lower case, no spaces, dots, dashes or underscores, and Turkish letters
 * folded onto their plain forms so "Ünvan", "unvan" and "UNVAN" are one word.
 *
 * @param string $header
 * @return string
 */
function erp_import_normalize_header($header)
{
    $header = mb_strtolower(trim((string) $header), 'UTF-8');
    $header = str_replace(
        array('ç', 'ğ', 'ı', 'i̇', 'ö', 'ş', 'ü', 'â', 'î', 'û'),
        array('c', 'g', 'i', 'i', 'o', 's', 'u', 'a', 'i', 'u'),
        $header
    );

    return preg_replace('/[\s._\-\/:()*]+/u', '', $header);
}

/**
 * The field a header most likely names, or '' when it names none.
 *
 * @param string $header
 * @return string
 */
function erp_import_guess_field($header)
{
    static $lookup = null;

    if ($lookup === null) {
        $lookup = array();
        foreach (erp_import_fields() as $field => $definition) {
            foreach ($definition['synonyms'] as $synonym) {
                $key = erp_import_normalize_header($synonym);
                // The first field to claim a name keeps it, so the order of
                // erp_import_fields() decides ties.
                if (($key !== '') && !isset($lookup[$key])) {
                    $lookup[$key] = $field;
                }
            }
        }
    }

    $key = erp_import_normalize_header($header);

    return isset($lookup[$key]) ? $lookup[$key] : '';
}

/**
 * The bytes of a file as UTF-8 with Unix line endings.
 *
 * A byte order mark is dropped. Bytes that are not valid UTF-8 are taken to be
 * the Windows Turkish code page, which is what a Turkish Excel writes and a
 * superset of ISO-8859-9. CR-only and CR-LF endings both become LF so
 * fgetcsv() sees one convention.
 *
 * @param string $bytes
 * @param string $encoding  Filled with the encoding the bytes were read as
 * @return string
 */
function erp_import_to_utf8($bytes, &$encoding = '')
{
    $bytes = (string) $bytes;
    $encoding = 'UTF-8';

    if (substr($bytes, 0, 3) === "\xEF\xBB\xBF") {
        $bytes = substr($bytes, 3);
    } elseif ((substr($bytes, 0, 2) === "\xFF\xFE") || (substr($bytes, 0, 2) === "\xFE\xFF")) {
        // Excel's "Unicode Text" is UTF-16 with its mark. Its NUL bytes pass
        // as UTF-8, so without this every heading came through unmapped.
        $encoding = (substr($bytes, 0, 2) === "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE';
        $bytes = mb_convert_encoding(substr($bytes, 2), 'UTF-8', $encoding);
    }

    if (($encoding === 'UTF-8') && !mb_check_encoding($bytes, 'UTF-8')) {
        $encoding = erp_import_fallback_encoding();
        $bytes = mb_convert_encoding($bytes, 'UTF-8', $encoding);
    }

    return str_replace(array("\r\n", "\r"), "\n", $bytes);
}

/**
 * The single-byte encoding a file that is not UTF-8 is read as.
 *
 * Windows-1254 where mbstring knows it, ISO-8859-9 otherwise; the two differ
 * only in the 0x80-0x9F range.
 *
 * @return string
 */
function erp_import_fallback_encoding()
{
    $known = array_map('strtolower', mb_list_encodings());

    return in_array('windows-1254', $known, true) ? 'Windows-1254' : 'ISO-8859-9';
}

/**
 * The delimiter a line was written with.
 *
 * Counts the candidates outside quoted text and takes the one that occurs
 * most; a tie goes to the semicolon, which is what a Turkish locale writes.
 *
 * @param string $line
 * @return string  ';', ',' or "\t"
 */
function erp_import_detect_delimiter($line)
{
    $counts = array(';' => 0, ',' => 0, "\t" => 0);
    $quoted = false;
    $length = strlen($line);

    for ($i = 0; $i < $length; $i++) {
        $char = $line[$i];
        if ($char === '"') {
            $quoted = !$quoted;
        } elseif (!$quoted && isset($counts[$char])) {
            $counts[$char]++;
        }
    }

    $best = ';';
    foreach ($counts as $candidate => $count) {
        if ($count > $counts[$best]) {
            $best = $candidate;
        }
    }

    return $best;
}

/**
 * Read a UTF-8 CSV file: the header and the rows under it.
 *
 * Blank lines are skipped and do not count, but the row number reported for a
 * line is its line in the file, header included, so the operator can find it
 * in the spreadsheet.
 *
 * @param string $path
 * @param string $delimiter
 * @param int    $limit  Rows to read after the header; 0 for all
 * @return array|null  ['header' => array, 'rows' => [['line' => int, 'cells' => array], ...]], null when unreadable
 */
function erp_import_read($path, $delimiter, $limit = 0)
{
    $handle = @fopen($path, 'r');

    if ($handle === false) {
        return null;
    }

    $header = null;
    $rows = array();
    $line = 0;

    while (($cells = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
        $line++;

        // A row of empty cells is a blank line too: Excel saves the rows it
        // once formatted as a line of separators.
        if (!is_array($cells) || (trim(implode('', array_map('strval', $cells))) === '')) {
            continue;
        }

        // The accounts export guards text cells against formula evaluation;
        // reading it back drops that apostrophe again.
        $cells = array_map('pg_csv_formula_unguard', array_map('trim', array_map('strval', $cells)));

        // Excel's "sep=;" line names the separator and is no header.
        if (($header === null) && empty($rows) && (count($cells) <= 2) && (strtolower($cells[0]) === 'sep=')
            && (!isset($cells[1]) || ($cells[1] === ''))) {
            continue;
        }

        if ($header === null) {
            $header = $cells;
            continue;
        }

        $rows[] = array('line' => $line, 'cells' => $cells);

        if (($limit > 0) && (count($rows) >= $limit)) {
            break;
        }
    }

    fclose($handle);

    if ($header === null) {
        return null;
    }

    return array('header' => $header, 'rows' => $rows);
}

/**
 * Map header columns onto fields by name.
 *
 * @param array $header
 * @return array  column index => field ('' where none matched)
 */
function erp_import_guess_mapping($header)
{
    $mapping = array();
    $taken = array();

    foreach ($header as $index => $name) {
        $field = erp_import_guess_field($name);
        // Two columns cannot feed one field; the leftmost wins.
        if (($field !== '') && isset($taken[$field])) {
            $field = '';
        }
        if ($field !== '') {
            $taken[$field] = true;
        }
        $mapping[$index] = $field;
    }

    return $mapping;
}

/**
 * Kind words, Turkish and English, to the column's values.
 *
 * @param string $value
 * @return string  'customer', 'supplier', 'both' or '' when not recognised
 */
function erp_import_parse_kind($value)
{
    $key = erp_import_normalize_header($value);

    $map = array(
        'musteri' => 'customer', 'alici' => 'customer', 'customer' => 'customer', 'client' => 'customer', 'c' => 'customer',
        'tedarikci' => 'supplier', 'satici' => 'supplier', 'supplier' => 'supplier', 'vendor' => 'supplier', 's' => 'supplier',
        'herikisi' => 'both', 'ikisi' => 'both', 'musteritedarikci' => 'both', 'musterivetedarikci' => 'both', 'both' => 'both', 'b' => 'both',
        // The English words the accounts export writes for 'both'.
        'customerandsupplier' => 'both', 'supplierandcustomer' => 'both',
    );

    return isset($map[$key]) ? $map[$key] : '';
}

/**
 * A currency cell as a code: upper case, and the Turkish lira's other names
 * (TL, the TRL a Paraşüt sheet carries, the sign) as TRY.
 *
 * @param string $value
 * @return string
 */
function erp_import_parse_currency($value)
{
    $code = mb_strtoupper(trim((string) $value), 'UTF-8');

    return in_array($code, array('TL', 'TRL', 'YTL', '₺'), true) ? 'TRY' : $code;
}

/**
 * @param string $value
 * @return string  'active', 'passive' or ''
 */
function erp_import_parse_status($value)
{
    $key = erp_import_normalize_header($value);

    $map = array(
        'aktif' => 'active', 'active' => 'active', 'acik' => 'active', 'evet' => 'active', 'yes' => 'active', '1' => 'active',
        'pasif' => 'passive', 'passive' => 'passive', 'kapali' => 'passive', 'inactive' => 'passive', 'hayir' => 'passive', 'no' => 'passive', '0' => 'passive',
    );

    return isset($map[$key]) ? $map[$key] : '';
}

/**
 * @param string $value
 * @return int|null  1 person, 0 company, null when not recognised
 */
function erp_import_parse_is_person($value)
{
    $key = erp_import_normalize_header($value);

    $person = array('sahis', 'kisi', 'gercek', 'gercekkisi', 'bireysel', 'person', 'individual', 'evet', 'yes', '1', 'tckn');
    $company = array('sirket', 'firma', 'tuzel', 'tuzelkisi', 'kurumsal', 'company', 'corporate', 'legal', 'hayir', 'no', '0', 'vkn');

    if (in_array($key, $person, true)) {
        return 1;
    }

    if (in_array($key, $company, true)) {
        return 0;
    }

    return null;
}

/**
 * A yes/no cell.
 *
 * @param string $value
 * @return int|null  1 yes, 0 no, null when not recognised
 */
function erp_import_parse_yes_no($value)
{
    $key = erp_import_normalize_header($value);

    if (in_array($key, array('evet', 'yes', '1', 'true', 'acik', 'on', 'var'), true)) {
        return 1;
    }

    if (in_array($key, array('hayir', 'no', '0', 'false', 'kapali', 'off', 'yok'), true)) {
        return 0;
    }

    return null;
}

/**
 * A country cell as an ISO code.
 *
 * Two letters are taken as the code. Anything longer is looked up by name in
 * the countries table; a name the table does not know comes back as it was
 * typed, so validation can say so.
 *
 * @param string $value
 * @return string
 */
function erp_import_parse_country($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return '';
    }

    if (preg_match('/^[A-Za-z]{2}$/', $value) === 1) {
        return strtoupper($value);
    }

    $code = (string) db_value("SELECT code FROM countries WHERE LOWER(name) = LOWER('" . escape($value) . "') LIMIT 1");

    return ($code !== '') ? strtoupper($code) : $value;
}

/**
 * Whether a code names a country the store knows.
 *
 * @param string $code
 * @return bool
 */
function erp_import_country_exists($code)
{
    static $cache = array();

    $code = strtoupper(trim((string) $code));

    if (!isset($cache[$code])) {
        $cache[$code] = ((int) db_value("SELECT COUNT(*) FROM countries WHERE code = '" . escape($code) . "'") > 0);
    }

    return $cache[$code];
}

/**
 * The defaults a row falls back on where the file says nothing.
 *
 * @param string $kind  'customer', 'supplier' or 'both'
 * @return array
 */
function erp_import_defaults($kind = 'customer')
{
    return array(
        'kind' => in_array($kind, array('customer', 'supplier', 'both'), true) ? $kind : 'customer',
        'country_code' => erp_default_country_code(),
        'currency' => erp_base_currency(),
    );
}

/**
 * Turn the cells of one row into an account array.
 *
 * Only mapped columns are read. is_person, when the file has no column for
 * it, follows the tax number: eleven digits is a person's TCKN, ten a
 * company's VKN. The 'mapped' entry lists the fields the file actually
 * supplied a value for, so an update can leave the others alone: an empty
 * cell supplies nothing, or the row's fallback (the default type, country
 * and currency, Active, a Taxpayer guessed from the tax number) would
 * replace what the account holds.
 *
 * @param array $cells
 * @param array $mapping   column index => field
 * @param array $defaults  From erp_import_defaults()
 * @param array|null $fields  erp_import_fields(), read when null
 * @return array
 */
function erp_import_normalize_row($cells, $mapping, $defaults, $fields = null)
{
    if ($fields === null) {
        $fields = erp_import_fields();
    }

    $account = array(
        'title' => '', 'kind' => $defaults['kind'], 'is_person' => null, 'tax_number' => '', 'tax_office' => '',
        'email' => '', 'phone' => '', 'address' => '', 'district' => '', 'city' => '', 'state' => '', 'postcode' => '',
        'country_code' => '', 'currency' => '', 'status' => 'active', 'notes' => '', 'payment_days' => '',
        'overdue_notify_days' => '',
    );
    $mapped = array();
    $unparsed = array();

    foreach ($mapping as $index => $field) {
        if (($field === '') || !isset($fields[$field]) || !isset($cells[$index])) {
            continue;
        }

        $value = trim((string) $cells[$index]);

        if ($value === '') {
            continue;
        }

        $mapped[$field] = true;

        switch ($field) {
            case 'kind':
                $parsed = erp_import_parse_kind($value);
                if ($parsed === '') {
                    $unparsed['kind'] = $value;
                } else {
                    $account['kind'] = $parsed;
                }
                break;

            case 'status':
                $parsed = erp_import_parse_status($value);
                if ($parsed === '') {
                    $unparsed['status'] = $value;
                } else {
                    $account['status'] = $parsed;
                }
                break;

            case 'is_person':
                $parsed = erp_import_parse_is_person($value);
                if ($parsed === null) {
                    $unparsed['is_person'] = $value;
                } else {
                    $account['is_person'] = $parsed;
                }
                break;

            case 'overdue_notify_customer':
                // Set only when the file says so: a row without the column
                // keeps the card's own choice (the save writes the column only
                // when the key is present).
                $parsed = erp_import_parse_yes_no($value);
                if ($parsed === null) {
                    $unparsed['overdue_notify_customer'] = $value;
                } else {
                    $account['overdue_notify_customer'] = $parsed;
                }
                break;

            case 'tax_number':
                $account['tax_number'] = preg_replace('/\s+/', '', $value);
                break;

            case 'country_code':
                $account['country_code'] = erp_import_parse_country($value);
                break;

            case 'currency':
                $account['currency'] = erp_import_parse_currency($value);
                break;

            case 'email':
                $account['email'] = mb_strtolower($value, 'UTF-8');
                break;

            default:
                $account[$field] = mb_substr($value, 0, $fields[$field]['length'], 'UTF-8');
                break;
        }
    }

    if ($account['country_code'] === '') {
        $account['country_code'] = $defaults['country_code'];
    }

    if ($account['currency'] === '') {
        $account['currency'] = $defaults['currency'];
    }

    // A Turkish address has no state: the province is the city (il). A file
    // headed in English may still name it Province or State.
    if (erp_account_country($account['country_code']) === 'TR') {
        if (($account['city'] === '') && ($account['state'] !== '')) {
            $account['city'] = $account['state'];
            $mapped['city'] = true;
        }
        $account['state'] = '';
    }

    // Kept the way the card form and the API keep it: digits for a Turkish
    // number. A refused one stays as written for the row's error.
    $tax = erp_tax_number_check($account['tax_number'], (string) $account['country_code']);
    if ($tax['error'] === '') {
        $account['tax_number'] = $tax['value'];
    }

    // Guessed only when the file does not say. In Turkey the length tells:
    // a VKN has ten digits, a person's TCKN eleven. Elsewhere a row that
    // carries a tax number is taken to be a business.
    if ($account['is_person'] === null) {
        if (erp_account_country($account['country_code']) === 'TR') {
            $account['is_person'] = (strlen($account['tax_number']) === 10) ? 0 : 1;
        } else {
            $account['is_person'] = ($account['tax_number'] === '') ? 1 : 0;
        }
    }

    $account['mapped'] = $mapped;
    $account['unparsed'] = $unparsed;

    return $account;
}

/**
 * What is wrong with a row, as messages for the operator.
 *
 * @param array $account  From erp_import_normalize_row()
 * @return array  Empty when the row can be written
 */
function erp_import_validate_row($account)
{
    $errors = array();

    if (trim((string) $account['title']) === '') {
        $errors[] = lang('Name is missing.');
    }

    // The rules of the account's country (erp_tax_number_check()).
    $tax = erp_tax_number_check($account['tax_number'], (string) $account['country_code']);

    if ($tax['error'] !== '') {
        $errors[] = $tax['error'];
    }

    if (($account['email'] !== '') && !validate_email_address($account['email'])) {
        $errors[] = lang('Invalid e-mail address.');
    }

    if (($account['country_code'] !== '') && ((preg_match('/^[A-Z]{2}$/', $account['country_code']) !== 1) || !erp_import_country_exists($account['country_code']))) {
        $errors[] = lang('Unknown country code.');
    }

    if ($account['currency'] !== erp_base_currency()) {
        if (!erp_fx_enabled() || !erp_fx_currency_allowed($account['currency'])) {
            $errors[] = lang('Currency not enabled.');
        }
    }

    if (erp_account_days_refused((string) ($account['payment_days'] ?? ''))) {
        $errors[] = lang('Payment term must be a whole number of days, 0 to 3650.');
    }

    if (erp_account_days_refused((string) ($account['overdue_notify_days'] ?? ''))) {
        $errors[] = lang('Reminder threshold must be a whole number of days, 0 to 3650.');
    }

    foreach ($account['unparsed'] as $field => $value) {
        $errors[] = lang(array('string' => 'Unrecognised value for {var:1}: {var:2}', 'vars' => array(erp_import_fields()[$field]['label'], $value)));
    }

    return $errors;
}

/**
 * The account already on file that this row describes, if any.
 *
 * Tax number first, then e-mail, then - only when the row carries neither -
 * the exact name. A name alone is a weak match, two people can share one, so
 * it is not tried while a stronger key is there to say the row is somebody
 * else.
 *
 * @param array $account
 * @return array  ['id' => int, 'by' => 'tax_number'|'email'|'title'|'']
 */
function erp_import_find_existing($account)
{
    if ($account['tax_number'] !== '') {
        $found = erp_account_by_tax_number($account['tax_number']);
        if (is_array($found)) {
            return array('id' => (int) $found['id'], 'by' => 'tax_number');
        }
    }

    if ($account['email'] !== '') {
        $rows = db_items("SELECT id, tax_number FROM erp_accounts WHERE LOWER(email) = '" . escape($account['email']) . "' ORDER BY id ASC");
        foreach ((array) $rows as $row) {
            if (erp_import_email_match_usable($account['tax_number'], (string) $row['tax_number'])) {
                return array('id' => (int) $row['id'], 'by' => 'email');
            }
        }
    }

    if (($account['tax_number'] === '') && ($account['email'] === '') && ($account['title'] !== '')) {
        $id = (int) db_value("SELECT id FROM erp_accounts WHERE LOWER(title) = LOWER('" . escape($account['title']) . "') ORDER BY id ASC LIMIT 1");
        if ($id > 0) {
            return array('id' => $id, 'by' => 'title');
        }
    }

    return array('id' => 0, 'by' => '');
}

/**
 * Whether an account found by the row's e-mail is the row's taxpayer: not
 * when both carry a tax number and the numbers differ. Two firms kept by
 * one bookkeeper share an address; the second row updated the first firm
 * and wrote its own number over the first firm's.
 *
 * @param string $row_number    The row's tax number
 * @param string $found_number  The tax number of the account found
 * @return bool
 */
function erp_import_email_match_usable($row_number, $found_number)
{
    $row = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $row_number));
    $found = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $found_number));

    return ($row === '') || ($found === '') || ($row === $found);
}

/**
 * The earlier row of the file that already stands for this one, by the
 * rules of erp_import_find_existing(): the same tax number, the same e-mail
 * unless the two rows carry different tax numbers, or, for rows with
 * neither, the same name. Keyed by one key only, a row with a number and an
 * e-mail and a later row with only that e-mail each opened an account.
 *
 * @param array $account  ['tax_number', 'email', 'title']
 * @param int   $line     The row's line in the file
 * @param array $seen     Keys of the rows before it, filled in
 * @return int  The earlier row's line, 0 when this row is the first
 */
function erp_import_file_duplicate($account, $line, &$seen)
{
    $tax = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $account['tax_number']));
    $email = (string) $account['email'];
    $tax_key = 't:' . $tax;
    $email_key = 'e:' . $email;

    if (($tax !== '') && isset($seen[$tax_key])) {
        return $seen[$tax_key];
    }

    if ($email !== '') {
        foreach ((isset($seen[$email_key]) ? $seen[$email_key] : array()) as $earlier) {
            if (erp_import_email_match_usable($tax, $earlier['tax'])) {
                return $earlier['line'];
            }
        }
    }

    $name_key = 'n:' . mb_strtolower(trim((string) $account['title']), 'UTF-8');

    if (($tax === '') && ($email === '') && isset($seen[$name_key])) {
        return $seen[$name_key];
    }

    if ($tax !== '') {
        $seen[$tax_key] = (int) $line;
    }

    if ($email !== '') {
        $seen[$email_key][] = array('tax' => $tax, 'line' => (int) $line);
    }

    if (($tax === '') && ($email === '')) {
        $seen[$name_key] = (int) $line;
    }

    return 0;
}

/**
 * The earlier row of the file that already matched this account on file.
 *
 * Two rows can name one stored account by different keys: one by its tax
 * number, a later one by its e-mail or its name alone. Each was planned as
 * an update of that account, so the later row wrote over what the earlier
 * one had just written and the result counted the account twice. The later
 * row is now a repeat of the earlier one, like two rows with one key.
 *
 * @param int   $existing_id  The account the row matched, 0 for none
 * @param int   $line         The row's line in the file
 * @param array $claimed      account id => line of the first row, filled in
 * @return int  The earlier row's line, 0 when this row is the first
 */
function erp_import_claim_existing($existing_id, $line, &$claimed)
{
    $existing_id = (int) $existing_id;

    if ($existing_id <= 0) {
        return 0;
    }

    if (isset($claimed[$existing_id])) {
        return (int) $claimed[$existing_id];
    }

    $claimed[$existing_id] = (int) $line;

    return 0;
}

/**
 * Work out what the import would do with each row, without writing anything.
 *
 * The preview draws this and the import executes it, so the two cannot
 * disagree about a row.
 *
 * @param array $rows      From erp_import_read()
 * @param array $mapping
 * @param array $defaults
 * @return array  One entry per row: line, account, errors, existing_id, match_by, duplicate_of (line or 0)
 */
function erp_import_plan($rows, $mapping, $defaults)
{
    $plan = array();
    $seen = array();
    $claimed = array();

    foreach ($rows as $row) {
        $account = erp_import_normalize_row($row['cells'], $mapping, $defaults);
        $errors = erp_import_validate_row($account);

        $entry = array(
            'line' => (int) $row['line'],
            'account' => $account,
            'errors' => $errors,
            'existing_id' => 0,
            'match_by' => '',
            'duplicate_of' => 0,
        );

        if (empty($errors)) {
            $entry['duplicate_of'] = erp_import_file_duplicate($account, $entry['line'], $seen);

            if ($entry['duplicate_of'] === 0) {
                $existing = erp_import_find_existing($account);
                $entry['duplicate_of'] = erp_import_claim_existing($existing['id'], $entry['line'], $claimed);

                if ($entry['duplicate_of'] === 0) {
                    $entry['existing_id'] = $existing['id'];
                    $entry['match_by'] = $existing['by'];
                }
            }
        }

        $plan[] = $entry;
    }

    return $plan;
}

/**
 * The columns an update writes: what the file supplied, over what is on file.
 *
 * An unmapped field, or an empty cell, leaves the stored value alone. A file
 * that lists names and phone numbers must not blank every address it does not
 * mention.
 *
 * @param array $existing  The row from erp_accounts
 * @param array $account   From erp_import_normalize_row()
 * @return array  Data for erp_account_save()
 */
function erp_import_merge($existing, $account)
{
    $data = array(
        'id' => (int) $existing['id'],
        'kind' => $existing['kind'],
        'title' => $existing['title'],
        'is_person' => ((int) $existing['is_person'] === 1),
        'tax_number' => $existing['tax_number'],
        'tax_office' => $existing['tax_office'],
        'email' => $existing['email'],
        'phone' => $existing['phone'],
        'address' => $existing['address'],
        'district' => $existing['district'],
        'city' => $existing['city'],
        'state' => (string) ($existing['state'] ?? ''),
        'country_code' => $existing['country_code'],
        'postcode' => $existing['postcode'],
        'currency' => $existing['currency'],
        'contact_id' => (int) $existing['contact_id'],
        'status' => $existing['status'],
        'notes' => (string) $existing['notes'],
        'payment_days' => (int) ($existing['payment_days'] ?? 0),
        'overdue_notify_days' => (int) ($existing['overdue_notify_days'] ?? 0),
        'lead_days' => (int) ($existing['lead_days'] ?? 0),
    );

    foreach ($account['mapped'] as $field => $unused) {
        if ($field === 'is_person') {
            $data['is_person'] = ((int) $account['is_person'] === 1);
            continue;
        }

        if (!isset($account[$field]) || (trim((string) $account[$field]) === '')) {
            continue;
        }

        // An account with movements keeps its currency: the own-currency
        // balance is summed over movements in that currency.
        if (($field === 'currency') && ((int) $existing['balance_fc'] !== 0)) {
            continue;
        }

        $data[$field] = $account[$field];
    }

    return $data;
}

/**
 * Write the plan.
 *
 * Rows are committed in batches so a failure late in a long file does not
 * throw away everything before it, and a failed batch is rolled back whole so
 * the file can be fixed and run again without half of it already on file.
 *
 * @param array  $plan     From erp_import_plan()
 * @param string $mode     'update' or 'skip' for rows that match an account
 * @param int    $user_id
 * @return array  counts (created, updated, skipped, failed) and results (line => ['status' => string, 'reason' => string, 'id' => int])
 */
function erp_import_run($plan, $mode, $user_id)
{
    $counts = array('created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0);
    $results = array();
    $update = ($mode === 'update');

    $batches = array_chunk($plan, ERP_IMPORT_BATCH_SIZE);

    foreach ($batches as $batch) {
        $batch_results = array();
        $failed_message = '';

        if (!erp_tx_begin()) {
            $failed_message = lang('Could not start a database transaction.');
        }

        if ($failed_message === '') {
            foreach ($batch as $entry) {
                $line = $entry['line'];

                if (!empty($entry['errors'])) {
                    $batch_results[$line] = array('status' => 'failed', 'reason' => implode(' ', $entry['errors']), 'id' => 0);
                    continue;
                }

                if ($entry['duplicate_of'] > 0) {
                    $batch_results[$line] = array('status' => 'skipped', 'reason' => lang(array('string' => 'Duplicate of row {var:1} in this file.', 'vars' => $entry['duplicate_of'])), 'id' => 0);
                    continue;
                }

                if ($entry['existing_id'] > 0) {
                    if (!$update) {
                        $batch_results[$line] = array('status' => 'skipped', 'reason' => lang(array('string' => 'Already exists (#{var:1}).', 'vars' => $entry['existing_id'])), 'id' => $entry['existing_id']);
                        continue;
                    }

                    $existing = erp_account($entry['existing_id']);

                    if (!is_array($existing)) {
                        $batch_results[$line] = array('status' => 'failed', 'reason' => lang('The account could not be found.'), 'id' => $entry['existing_id']);
                        continue;
                    }

                    $saved = erp_account_save(erp_import_merge($existing, $entry['account']));

                    if (!$saved['success']) {
                        $failed_message = $saved['error'];
                        break;
                    }

                    $batch_results[$line] = array('status' => 'updated', 'reason' => '', 'id' => (int) $saved['id']);
                    continue;
                }

                $account = $entry['account'];
                $account['id'] = 0;
                $account['is_person'] = ((int) $account['is_person'] === 1);
                $account['created_by'] = (int) $user_id;
                unset($account['mapped'], $account['unparsed']);

                $saved = erp_account_save($account);

                if (!$saved['success']) {
                    $failed_message = $saved['error'];
                    break;
                }

                $batch_results[$line] = array('status' => 'created', 'reason' => '', 'id' => (int) $saved['id']);
            }
        }

        if (($failed_message === '') && !erp_tx_commit()) {
            $failed_message = erp_db_error();
        }

        if ($failed_message !== '') {
            erp_tx_rollback();

            if ($failed_message === '') {
                $failed_message = lang('The row could not be saved.');
            }

            // Nothing in this batch is on file, whatever the loop above
            // recorded for the rows before the failure.
            $batch_results = array();
            foreach ($batch as $entry) {
                $batch_results[$entry['line']] = array('status' => 'failed', 'reason' => $failed_message, 'id' => 0);
            }
        }

        foreach ($batch_results as $line => $result) {
            $counts[$result['status']]++;
            $results[$line] = $result;
        }
    }

    return array('counts' => $counts, 'results' => $results);
}

/**
 * Where uploaded files wait between the steps of the screen.
 *
 * data/temp is denied to the web server and is the folder the rest of the
 * panel stages files in.
 *
 * @return string  Directory path without trailing slash, '' when it cannot be made
 */
function erp_import_temp_dir()
{
    $directory = PG_FUNCTIONS_DIR . '/data/temp';

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    // pg_dir_writable(), not is_writable(): Windows folders (see there)
    return pg_dir_writable($directory) ? $directory : '';
}

/**
 * A fresh token for a staged file.
 *
 * @return string  32 hex characters
 */
function erp_import_new_token()
{
    return bin2hex(random_bytes(16));
}

/**
 * The staged file a token names, or '' for a token that is not one of ours.
 *
 * The token is checked against its shape before it goes anywhere near a path.
 *
 * @param string $token
 * @return string
 */
function erp_import_temp_path($token)
{
    if (preg_match('/^[a-f0-9]{32}$/', (string) $token) !== 1) {
        return '';
    }

    $directory = erp_import_temp_dir();

    return ($directory !== '') ? ($directory . '/erp_import_' . $token . '.csv') : '';
}

/**
 * Remove staged files nobody came back for.
 *
 * @param int $max_age  Seconds
 * @return int  Files removed
 */
function erp_import_sweep($max_age = 86400)
{
    $directory = erp_import_temp_dir();

    if ($directory === '') {
        return 0;
    }

    $removed = 0;
    $files = glob($directory . '/erp_import_*.csv');

    foreach ((array) $files as $file) {
        if (is_file($file) && ((time() - (int) @filemtime($file)) > $max_age)) {
            if (@unlink($file)) {
                $removed++;
            }
        }
    }

    return $removed;
}

/**
 * The template's example line, one cell per field in the fields' order, so
 * the line cannot fall a cell short of the header. Fields without an example
 * are empty.
 *
 * @param array  $fields    From erp_import_fields()
 * @param string $country   The store's country code
 * @param string $currency  The base currency
 * @return array
 */
function erp_import_template_example($fields, $country, $currency)
{
    $values = array(
        'title' => lang('Example Ltd.'),
        'kind' => lang('Customer'),
        'is_person' => lang('Company'),
        'tax_number' => '1234567890',
        'tax_office' => lang('Central'),
        'email' => 'info@example.com',
        'phone' => '+90 212 000 00 00',
        'address' => lang('Example Street 1'),
        'country_code' => (string) $country,
        'currency' => (string) $currency,
        'status' => lang('Active'),
        'payment_days' => '30',
    );

    $example = array();
    foreach ($fields as $field => $definition) {
        $example[] = isset($values[$field]) ? $values[$field] : '';
    }

    return $example;
}

/**
 * The text the mapping step's preview shows for one field of a normalised
 * row: the coded fields in words, a field the row leaves unset (an empty
 * "Remind the customer" cell keeps the card's choice) as an empty cell.
 *
 * @param string $field
 * @param array  $account       The 'account' part of a planned row
 * @param array  $kind_options  label => kind
 * @return string
 */
function erp_import_preview_cell($field, $account, $kind_options)
{
    $value = isset($account[$field]) ? $account[$field] : '';

    if ($field === 'kind') {
        $kinds = array_flip($kind_options);
        return isset($kinds[$value]) ? (string) $kinds[$value] : (string) $value;
    }

    if ($field === 'is_person') {
        return ((int) $value === 1) ? lang('Person') : lang('Company');
    }

    if ($field === 'status') {
        return ($value === 'passive') ? lang('Passive') : lang('Active');
    }

    if ($field === 'overdue_notify_customer') {
        if (($value === '') || ($value === null)) {
            return '';
        }
        return ((int) $value === 1) ? lang('Yes') : lang('No');
    }

    return (string) $value;
}

/**
 * The template file: the header row the importer maps by itself, and one
 * example line.
 *
 * Semicolon-separated with a byte order mark, which is what a Turkish Excel
 * opens correctly without being asked.
 *
 * @return string
 */
function erp_import_template_csv()
{
    $fields = erp_import_fields();

    $header = array();
    foreach ($fields as $field => $definition) {
        $header[] = $definition['label'];
    }

    $example = erp_import_template_example($fields, erp_default_country_code(), erp_base_currency());

    $handle = fopen('php://temp', 'r+');
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, $header, erp_csv_delimiter(), '"', '\\');
    fputcsv($handle, $example, erp_csv_delimiter(), '"', '\\');
    rewind($handle);
    $csv = stream_get_contents($handle);
    fclose($handle);

    return $csv;
}
