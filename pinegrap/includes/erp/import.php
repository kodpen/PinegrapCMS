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
        'language' => array('label' => lang('Document language'), 'length' => 60),
        'account_id' => array('label' => lang('Account ID'), 'length' => 10),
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
 * writes for it (erp_export_columns()) in every panel language: the export
 * writes headings in the language of the person who takes it, so a file from
 * a colleague or a site in another language still loads. The German, Spanish
 * and French ones are written out, as reading a whole language for one
 * heading would slow every import.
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
        'language' => array(
            'dil', 'belge dili', 'language', 'document language', 'language code'),
        'account_id' => array(),
    );

    // English source of each export heading; the tax id heading depends on
    // the country and both its forms are among the common names.
    $headings = array(
        'title' => 'Name', 'kind' => 'Type', 'is_person' => 'Taxpayer', 'tax_office' => 'Tax Office',
        'email' => 'E-mail Address', 'phone' => 'Phone Number', 'address' => 'Address', 'district' => 'District',
        'city' => 'City', 'state' => 'State / Province', 'postcode' => 'Postal Code', 'country_code' => 'Country',
        'currency' => 'Currency', 'status' => 'Status', 'notes' => 'Notes', 'payment_days' => 'Payment Term (days)',
        'overdue_notify_days' => 'Reminder threshold (days)', 'overdue_notify_customer' => 'Remind the customer',
        'language' => 'Document language', 'account_id' => 'Account ID',
    );
    $translated = array(
        'title' => array(
            'Nombre', 'Nom', 'Raison sociale', 'Société', 'Entreprise', 'Client', 'Nom du client', 'Razón social', 'Empresa',
            'Cliente', 'Nombre del cliente'),
        'kind' => array('Typ', 'Tipo'),
        'is_person' => array('Steuerpflichtigen-Art', 'Contribuyente', 'Contribuable'),
        'tax_number' => array(
            'Steuernummer', 'Número fiscal', 'Numéro fiscal', 'N° TVA', 'Numéro de TVA', 'N° TVA intracommunautaire',
            'TVA intracommunautaire', 'NIF', 'CIF', 'NIF/CIF', 'CIF/NIF', 'NIF-IVA'),
        'tax_office' => array('Finanzamt', 'Oficina tributaria', 'Centre des impôts'),
        'email' => array('E-Mail-Adresse', 'Dirección de correo electrónico', 'Adresse e-mail',
            'Courriel', 'Adresse mail', 'Correo electrónico', 'Correo'),
        'phone' => array('Telefonnummer', 'Número de teléfono', 'Numéro de téléphone',
            'Téléphone', 'Teléfono', 'Portable', 'Móvil'),
        'address' => array('Adresse', 'Dirección', 'Rue', 'Calle'), 'district' => array('Bezirk', 'Distrito', 'Arrondissement'),
        'city' => array('Stadt', 'Ciudad', 'Ville', 'Localidad', 'Población'), 'state' => array('Bundesland / Provinz', 'Estado / provincia', 'Région / province'),
        'postcode' => array('Postleitzahl', 'Código postal', 'Code postal'), 'country_code' => array('Land', 'País', 'Pays'),
        'currency' => array('Währung', 'Moneda', 'Devise'), 'status' => array('Estado', 'Statut'),
        'notes' => array('Notizen', 'Notas', 'Remarques', 'Observations', 'Observaciones'),
        'payment_days' => array('Zahlungsziel (Tage)', 'Plazo de pago (días)', 'Délai de paiement (jours)'),
        'overdue_notify_days' => array('Erinnerungsschwelle (Tage)', 'Umbral del recordatorio (días)', 'Seuil de rappel (jours)'),
        'overdue_notify_customer' => array('Kunden erinnern', 'Recordárselo al cliente', 'Relancer le client'),
        'language' => array('Dokumentsprache', 'Sprache', 'Idioma de los documentos', 'Idioma', 'Langue des documents', 'Langue'),
        'account_id' => array('Konto-Nr.', 'Id. de cuenta', 'ID du compte'),
    );

    foreach ($headings as $field => $heading) {
        $synonyms[$field][] = $heading;
        $synonyms[$field][] = lang(array('string' => $heading, 'language' => 'tr'));
    }

    foreach ($translated as $field => $headings) {
        $synonyms[$field] = array_merge($synonyms[$field], $headings);
    }

    return $synonyms;
}

/**
 * A header name reduced to what two people typing the same thing share.
 *
 * Lower case, no spaces, dots, dashes or underscores, and marked Latin letters
 * folded onto their plain forms so "Ünvan", "unvan" and "UNVAN" are one word,
 * as "Téléphone" and "TELEPHONE" are.
 *
 * @param string $header
 * @return string
 */
function erp_import_normalize_header($header)
{
    $header = mb_strtolower(trim((string) $header), 'UTF-8');
    // A capital İ is an i with a dot of its own by now.
    $header = pg_transliterate_to_ascii(str_replace('i̇', 'i', $header));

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
 * Read by pg_csv_bytes_utf8(): a byte order mark, the person's pick, UTF-8,
 * the guess. CR-only and CR-LF endings both become LF so fgetcsv() sees one
 * convention.
 *
 * @param string     $bytes
 * @param string     $encoding Filled with the encoding the bytes were read as
 * @param string     $picked   The character set picked on the form, '' for none
 * @param array|null $read     Set to what was read (pg_csv_read_state())
 * @return string|null  null when the pick is refused, with the reason in $read
 */
function erp_import_to_utf8($bytes, &$encoding = '', $picked = '', &$read = null)
{
    $text = pg_csv_bytes_utf8($bytes, $picked, $read);
    $encoding = ($read['source'] === 'mark') ? strtoupper($read['encoding']) : pg_text_encoding_label($read['encoding']);

    return ($text === null) ? null : str_replace(array("\r\n", "\r"), "\n", $text);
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

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

    $header = null;
    $rows = array();
    $line = 0;

    while (($cells = pg_csv_row_read($handle, $delimiter, count((array) $header))) !== false) {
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
 * Kind words, in each panel language, to the column's values.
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
        // And the German, Spanish and French ones.
        'kunde' => 'customer', 'cliente' => 'customer', 'lieferant' => 'supplier', 'proveedor' => 'supplier', 'fournisseur' => 'supplier',
        'kundeundlieferant' => 'both', 'clienteyproveedor' => 'both', 'clientetfournisseur' => 'both',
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
        'aktiv' => 'active', 'activo' => 'active', 'actif' => 'active', 'passiv' => 'passive', 'pasivo' => 'passive', 'inactif' => 'passive',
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

    $person = array('sahis', 'kisi', 'gercek', 'gercekkisi', 'bireysel', 'person', 'individual', 'evet', 'yes', '1', 'tckn', 'persona', 'personne');
    $company = array('sirket', 'firma', 'tuzel', 'tuzelkisi', 'kurumsal', 'company', 'corporate', 'legal', 'hayir', 'no', '0', 'vkn', 'unternehmen', 'empresa', 'societe');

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

    if (in_array($key, array('evet', 'yes', '1', 'true', 'acik', 'on', 'var', 'dogru', 'ja', 'sí', 'si', 'oui'), true)) {
        return 1;
    }

    if (in_array($key, array('hayir', 'no', '0', 'false', 'kapali', 'off', 'yok', 'yanlis', 'nein', 'non'), true)) {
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
        'overdue_notify_days' => '', 'account_id' => 0,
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

        // The number only finds the account; an update never writes it.
        if ($field === 'account_id') {
            $account['account_id'] = (preg_match('/^[0-9]{1,10}$/', $value) === 1) ? (int) $value : 0;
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

            case 'language':
                // Like the choice above: set only when the file names one of
                // the site's languages.
                $parsed = erp_account_language_parse($value);
                if ($parsed === null) {
                    $unparsed['language'] = $value;
                } else {
                    $account['language'] = $parsed;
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
                $account['email'] = mb_strtolower(pg_email_one_spelling($value), 'UTF-8');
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

    if (pg_sheet_shortened_number($account['tax_number'])) {
        $errors[] = erp_import_shortened_text($account['tax_number']);
    } elseif ($tax['error'] !== '') {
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
 * What a row is told whose long number the spreadsheet shortened.
 *
 * @param string $value  The cell, 1,23457E+15
 * @return string
 */
function erp_import_shortened_text($value)
{
    return lang(array('string' => 'The spreadsheet shortened the number {var:1}. Format the column as text and save the file again.', 'vars' => array($value)));
}

/**
 * Whether the account a row's Account ID names is the row's account: the
 * two share the tax number, the e-mail, the name or the phone. The exported
 * file carries the number, so an account whose name or e-mail was changed in
 * the spreadsheet is still found; the number alone is not enough, as a file
 * of another site numbers its accounts by itself.
 *
 * @param array $account  From erp_import_normalize_row()
 * @param array $stored   The account on file with that number
 * @return bool
 */
function erp_import_id_match_usable($account, $stored)
{
    $row_number = (string) $account['tax_number'];
    $stored_number = (string) $stored['tax_number'];

    if (($row_number !== '') && ($stored_number !== '')
        && (!erp_account_tax_number_changed($stored_number, $row_number) || pg_sheet_damaged_number($row_number, $stored_number))) {
        return true;
    }

    foreach (array('email', 'title') as $field) {
        $value = mb_strtolower(trim((string) $account[$field]), 'UTF-8');

        if (($value !== '') && ($value === mb_strtolower(trim((string) $stored[$field]), 'UTF-8'))) {
            return true;
        }
    }

    $row_phone = erp_import_phone_key($account['phone']);

    return ($row_phone !== '') && ($row_phone === erp_import_phone_key($stored['phone']));
}

/**
 * The row with the numbers its account holds, where the cell is only what a
 * spreadsheet left of them: 06100 saved as 6100, a phone without its first
 * zero, a tax number shortened to 1,23457E+15. Written as read, the damage
 * replaced the stored number.
 *
 * @param array $account  From erp_import_normalize_row()
 * @param array $stored   The account on file
 * @param array $fields
 * @return array  The account
 */
function erp_import_restore_numbers($account, $stored, $fields = array('tax_number', 'phone', 'postcode'))
{
    foreach ($fields as $field) {
        if (pg_sheet_damaged_number($account[$field], (string) $stored[$field])) {
            $account[$field] = (string) $stored[$field];
        }
    }

    return $account;
}

/**
 * The account already on file that this row describes, if any, for a row
 * whose Account ID named none.
 *
 * Tax number first, then e-mail, then - only when the row carries neither -
 * the exact name. A name alone is a weak match, two people can share one, so
 * it is not tried while a stronger key is there to say the row is somebody
 * else.
 *
 * @param array $account
 * @param bool  $shared   Whether the file names another account on the row's e-mail (erp_import_shared_emails())
 * @return array  ['id' => int, 'by' => 'tax_number'|'email'|'title'|'titles' (several of the name)|'phone' (one, with another phone)|'']
 */
function erp_import_find_existing($account, $shared = false)
{
    if ($account['tax_number'] !== '') {
        $found = erp_account_by_tax_number($account['tax_number']);
        if (is_array($found)) {
            return array('id' => (int) $found['id'], 'by' => 'tax_number');
        }
    }

    if ($account['email'] !== '') {
        $rows = db_items("SELECT id, title, tax_number FROM erp_accounts WHERE " . pg_email_address_sql('email', $account['email']) . " ORDER BY id ASC");
        $id = erp_import_email_pick((array) $rows, $account['tax_number'], $account['title'], $shared);
        if ($id > 0) {
            return array('id' => $id, 'by' => 'email');
        }
    }

    if (($account['tax_number'] === '') && ($account['email'] === '') && ($account['title'] !== '')) {
        return erp_import_title_pick(
            (array) db_items("SELECT id, phone FROM erp_accounts WHERE LOWER(title) = LOWER('" . escape($account['title']) . "') ORDER BY id ASC"),
            (string) $account['phone']
        );
    }

    return array('id' => 0, 'by' => '');
}

/**
 * A name as the import compares it. Pure.
 *
 * @param string $title
 * @return string
 */
function erp_import_title_key($title)
{
    return mb_strtolower(trim((string) $title), 'UTF-8');
}

/**
 * The account a row's e-mail stands for: of the usable ones the one with the
 * row's name, else the only one. An owner of two flats has one address on two
 * accounts, so with several, or with another account of the address in the
 * file, a row of another name is none of them. Pure.
 *
 * @param array  $rows        The accounts of the address: id, title, tax_number
 * @param string $tax_number  The row's tax number
 * @param string $title       The row's name
 * @param bool   $shared      Whether the file names another account on the address
 * @return int  0 for none
 */
function erp_import_email_pick(array $rows, $tax_number, $title, $shared)
{
    $usable = array_values(array_filter($rows, function ($row) use ($tax_number) {
        return erp_import_email_match_usable($tax_number, (string) $row['tax_number']);
    }));

    foreach ($usable as $row) {
        if (erp_import_title_key($row['title']) === erp_import_title_key($title)) {
            return (int) $row['id'];
        }
    }

    return ((count($usable) === 1) && !$shared) ? (int) $usable[0]['id'] : 0;
}

/**
 * The e-mail addresses that rows without a tax number give to accounts of
 * different names. Pure.
 *
 * @param array $accounts  From erp_import_normalize_row()
 * @return array  address => true
 */
function erp_import_shared_emails(array $accounts)
{
    $names = array();

    foreach ($accounts as $account) {
        if (($account['email'] !== '') && ($account['tax_number'] === '') && ($account['title'] !== '')) {
            $names[$account['email']][erp_import_title_key($account['title'])] = true;
        }
    }

    return array_map(function () {
        return true;
    }, array_filter($names, function ($titles) {
        return count($titles) > 1;
    }));
}

/**
 * The account a row that carries only a name stands for: the one account of
 * that name, unless the two carry different phones, or the one of several
 * that has the row's phone. The first of two people of one name was taken,
 * and the other's phone and address were written on that card. Pure.
 *
 * @param array  $rows   The accounts of the name: id, phone
 * @param string $phone  The row's phone
 * @return array  ['id' => int, 'by' => 'title'|'titles' (several, none told apart)|'phone' (another phone)|'']
 */
function erp_import_title_pick(array $rows, $phone)
{
    if (count($rows) > 1) {
        $same = (erp_import_phone_key($phone) === '') ? array() : array_values(array_filter($rows, function ($row) use ($phone) {
            return (erp_import_phone_key($row['phone']) !== '') && !erp_import_phones_differ($phone, (string) $row['phone']);
        }));

        if (count($same) !== 1) {
            return array('id' => 0, 'by' => 'titles');
        }

        $rows = $same;
    } elseif ($rows && erp_import_phones_differ($phone, (string) $rows[0]['phone'])) {
        return array('id' => 0, 'by' => 'phone');
    }

    return $rows ? array('id' => (int) $rows[0]['id'], 'by' => 'title') : array('id' => 0, 'by' => '');
}

/**
 * A phone as the import compares it: its digits, without the first zeros. Pure.
 *
 * @param string $phone
 * @return string  '' for none
 */
function erp_import_phone_key($phone)
{
    return ltrim((string) preg_replace('/\D+/', '', (string) $phone), '0');
}

/**
 * Whether two phones are two numbers: both are given, and neither is the
 * other one with a country code before it. Pure.
 *
 * @param string $one
 * @param string $other
 * @return bool
 */
function erp_import_phones_differ($one, $other)
{
    $one = erp_import_phone_key($one);
    $other = erp_import_phone_key($other);

    if (($one === '') || ($other === '')) {
        return false;
    }

    $length = min(strlen($one), strlen($other));

    return substr($one, -$length) !== substr($other, -$length);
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
 * unless the two rows carry different tax numbers, or no number and
 * different names, or, for rows with neither, the same name unless their
 * phones differ. Keyed by one key only, a row with a number and an
 * e-mail and a later row with only that e-mail each opened an account.
 *
 * @param array $account  ['tax_number', 'email', 'title', 'phone']
 * @param int   $line     The row's line in the file
 * @param array $seen     Keys of the rows before it, filled in
 * @return int  The earlier row's line, 0 when this row is the first
 */
function erp_import_file_duplicate($account, $line, &$seen)
{
    $tax = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $account['tax_number']));
    $email = (string) $account['email'];
    $name = erp_import_title_key($account['title']);
    $tax_key = 't:' . $tax;
    $email_key = 'e:' . $email;

    if (($tax !== '') && isset($seen[$tax_key])) {
        return $seen[$tax_key];
    }

    if ($email !== '') {
        foreach ((isset($seen[$email_key]) ? $seen[$email_key] : array()) as $earlier) {
            $other_name = ($tax === '') && ($earlier['tax'] === '') && ($name !== '') && ($earlier['name'] !== '') && ($name !== $earlier['name']);

            if (!$other_name && erp_import_email_match_usable($tax, $earlier['tax'])) {
                return $earlier['line'];
            }
        }
    }

    $name_key = 'n:' . $name;

    $phone = (string) ($account['phone'] ?? '');

    if (($tax === '') && ($email === '')) {
        foreach ((isset($seen[$name_key]) ? $seen[$name_key] : array()) as $earlier) {
            if (!erp_import_phones_differ($phone, $earlier['phone'])) {
                return $earlier['line'];
            }
        }
    }

    if ($tax !== '') {
        $seen[$tax_key] = (int) $line;
    }

    if ($email !== '') {
        $seen[$email_key][] = array('tax' => $tax, 'name' => $name, 'line' => (int) $line);
    }

    if (($tax === '') && ($email === '')) {
        $seen[$name_key][] = array('phone' => $phone, 'line' => (int) $line);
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
 * disagree about a row. A row whose Account ID names its account
 * (erp_import_id_match_usable()) is that account and no repeat of a row with
 * another number, whatever name or e-mail the two share.
 *
 * @param array $rows      From erp_import_read()
 * @param array $mapping
 * @param array $defaults
 * @param array $marks     What an erasure of personal data marked on the file (pg_import_marks_read())
 * @return array  One entry per row: line, account, errors, existing_id, match_by, duplicate_of (line or 0), digests (the addresses in any cell), erased
 */
function erp_import_plan($rows, $mapping, $defaults, $marks = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');
    $plan = array();
    $seen = array();
    $claimed = array();
    $accounts = array();
    $all_digests = array();

    // An erased person's row takes no part: no other row repeats it.
    foreach ($rows as $key => $row) {
        $all_digests[$key] = pg_import_mark_digests($row['cells']);

        if (!array_intersect($all_digests[$key], $marks)) {
            $accounts[$key] = erp_import_normalize_row($row['cells'], $mapping, $defaults);
        }
    }

    $shared = erp_import_shared_emails($accounts);

    foreach ($rows as $key => $row) {
        $digests = $all_digests[$key];

        if (!isset($accounts[$key])) {
            $plan[] = array('line' => (int) $row['line'], 'account' => array(), 'errors' => array(), 'existing_id' => 0, 'match_by' => '', 'duplicate_of' => 0, 'digests' => $digests, 'erased' => true);
            continue;
        }

        $account = $accounts[$key];
        $named = ($account['account_id'] > 0) ? erp_account($account['account_id']) : null;
        $by_id = is_array($named) && erp_import_id_match_usable($account, $named);

        if ($by_id) {
            $account = erp_import_restore_numbers($account, $named, array('tax_number'));
        }

        $errors = erp_import_validate_row($account);
        $existing = array('id' => 0, 'by' => '');

        if (empty($errors)) {
            $existing = erp_import_find_existing($account, isset($shared[$account['email']]));

            // A tax number is the stronger key: a row carrying another
            // account's number is that account, whatever its Account ID.
            if ($by_id && ($existing['by'] !== 'tax_number')) {
                $existing = array('id' => (int) $named['id'], 'by' => 'id');
            } elseif ($existing['by'] === 'titles') {
                $errors[] = lang(array(
                    'string' => 'More than one account is named “{var:1}”. Put the tax number, the e-mail address or the Account ID on the row to say which one it is.',
                    'vars' => array($account['title']),
                ));
            } elseif ($existing['by'] === 'phone') {
                $errors[] = lang(array(
                    'string' => 'An account named “{var:1}” is here with another phone number. Put the tax number, the e-mail address or the Account ID on the row if it is the same one; if it is another person, add the account by hand.',
                    'vars' => array($account['title']),
                ));
            } elseif (is_array($named) && !$by_id && ($existing['id'] === 0)) {
                $errors[] = lang(array(
                    'string' => 'Account ID {var:1} is “{var:2}” here and nothing else on the row matches it. Skip the Account ID column to add the row as a new account.',
                    'vars' => array($account['account_id'], (string) $named['title']),
                ));
            }

            $damaged = array_filter(array('phone', 'postcode'), function ($field) use ($account) {
                return preg_match('/^\d+$/', $account[$field]) || pg_sheet_shortened_number($account[$field]);
            });

            if ($damaged && ($existing['id'] > 0)) {
                $stored = ($by_id && ($existing['id'] === (int) $named['id'])) ? $named : erp_account($existing['id']);
                $account = is_array($stored) ? erp_import_restore_numbers($account, $stored, $damaged) : $account;
            }

            foreach ($damaged as $field) {
                if (pg_sheet_shortened_number($account[$field])) {
                    $errors[] = erp_import_shortened_text($account[$field]);
                }
            }
        }

        $entry = array(
            'line' => (int) $row['line'],
            'account' => $account,
            'errors' => $errors,
            'existing_id' => 0,
            'match_by' => '',
            'duplicate_of' => 0,
            'digests' => $digests,
            'erased' => false,
        );

        if (empty($errors)) {
            $repeat = erp_import_file_duplicate($account, $entry['line'], $seen);
            $entry['duplicate_of'] = $by_id ? 0 : $repeat;

            if ($entry['duplicate_of'] === 0) {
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
 * Whether an update would write only what the account already holds. The
 * exported file comes back with every account in it and a few of them
 * changed; the others were saved again, stamped and counted as updated.
 *
 * @param array $existing  The row from erp_accounts
 * @param array $data      From erp_import_merge()
 * @return bool
 */
function erp_import_changes_nothing($existing, $data)
{
    foreach ($data as $field => $value) {
        // The import reads an e-mail address in lower case and a line break
        // in a note as LF.
        $pair = array((string) (is_bool($value) ? (int) $value : $value), (string) ($existing[$field] ?? ''));

        foreach ($pair as $side => $text) {
            $text = trim(str_replace(array("\r\n", "\r"), "\n", $text));
            $pair[$side] = ($field === 'email') ? mb_strtolower($text, 'UTF-8') : $text;
        }

        if ($pair[0] !== $pair[1]) {
            return false;
        }
    }

    return true;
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
 * @param string $mark     The file's mark of erased addresses: their rows are left out
 * @return array  counts (created, updated, unchanged, skipped, failed), results (line => ['status' => string, 'reason' => string, 'id' => int]) and erased (rows left out)
 */
function erp_import_run($plan, $mode, $user_id, $mark = '')
{
    $counts = array('created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0);
    $results = array();
    $update = ($mode === 'update');
    $erased = 0;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');

    $batches = array_chunk($plan, ERP_IMPORT_BATCH_SIZE);

    foreach ($batches as $batch) {
        $batch_results = array();
        $failed_message = '';
        // Held until the batch is on file: an erasure finds its rows whole or
        // they are not written.
        $held = ($mark !== '') ? pg_import_mark_hold($mark) : false;
        $marks = ($mark !== '') ? pg_import_marks_read($mark) : array();

        if (!erp_tx_begin()) {
            $failed_message = erp_tx_error();
        }

        if ($failed_message === '') {
            foreach ($batch as $entry) {
                $line = $entry['line'];

                if (!empty($entry['erased']) || array_intersect($entry['digests'] ?? array(), $marks)) {
                    $batch_results[$line] = array('status' => 'skipped', 'reason' => pg_import_erased_reason(), 'id' => 0, 'erased' => true);
                    continue;
                }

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

                    $merged = erp_import_merge($existing, $entry['account']);

                    if (erp_import_changes_nothing($existing, $merged)) {
                        $batch_results[$line] = array('status' => 'unchanged', 'reason' => '', 'id' => (int) $existing['id']);
                        continue;
                    }

                    $saved = erp_account_save($merged);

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
                unset($account['mapped'], $account['unparsed'], $account['account_id']);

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

        if ($held) {
            fclose($held);
        }

        foreach ($batch_results as $line => $result) {
            $counts[$result['status']]++;
            $erased += empty($result['erased']) ? 0 : 1;
            unset($result['erased']);
            $results[$line] = $result;
        }
    }

    return array('counts' => $counts, 'results' => $results, 'erased' => $erased);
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
                @unlink($file . '.erased');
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

    if ($field === 'account_id') {
        return ((int) $value > 0) ? (string) $value : '';
    }

    if ($field === 'overdue_notify_customer') {
        if (($value === '') || ($value === null)) {
            return '';
        }
        return ((int) $value === 1) ? lang('Yes') : lang('No');
    }

    if (($field === 'language') && ((string) $value !== '')) {
        pg_tr_load();

        return pg_tr_language_label((string) $value);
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
    // A file of new accounts has no account numbers.
    $fields = array_diff_key(erp_import_fields(), array('account_id' => true));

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
