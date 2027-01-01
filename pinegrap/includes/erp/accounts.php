<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - accounts: the people and firms the shop owes or is owed by.
 *
 * One table for customers and suppliers, because a party is often both and a
 * shop that keeps two lists ends up reconciling them by hand. kind says which
 * side they are usually on; it does not stop a movement in either direction.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

/**
 * One account.
 *
 * @param int $id
 * @return array|null
 */
function erp_account($id)
{
    $row = db_item("SELECT * FROM erp_accounts WHERE id = '" . (int) $id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Accounts for a list screen.
 *
 * @param array $filters  kind, status, search
 * @return array
 */
function erp_accounts($filters = array())
{
    $where = array("1 = 1");

    if (!empty($filters['kind'])) {
        // 'both' answers to either side, so asking for customers has to include it.
        $kind = escape($filters['kind']);
        $where[] = "(kind = '" . $kind . "' OR kind = 'both')";
    }

    if (!empty($filters['status'])) {
        $where[] = "status = '" . escape($filters['status']) . "'";
    }

    if (!empty($filters['search'])) {
        $search = escape($filters['search']);
        $where[] = "(" . pg_name_search_sql('title', $filters['search']) . " OR tax_number LIKE '%" . $search . "%' OR email LIKE '%" . $search . "%'" . pg_email_search_or_sql(array('email'), $filters['search']) . pg_phone_search_or_sql(array('phone'), $filters['search']) . erp_tax_number_search_or_sql('tax_number', $filters['search']) . ")";
    }

    return (array) db_items("SELECT * FROM erp_accounts WHERE " . implode(' AND ', $where) . " ORDER BY title ASC, id ASC");
}

/**
 * The names a form lists accounts by, by account id. A name two or more of
 * them carry is followed by what the account search shows under it (tax
 * number, city, account number), so money or a document does not go to the
 * wrong one. Plain text, not escaped. Pure.
 *
 * @param array $accounts  rows with id, title, tax_number, city
 * @return array id => label, in the order given
 */
function erp_account_list_labels($accounts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $fold = function ($account) {
        return mb_strtolower(trim((string) ($account['title'] ?? '')), 'UTF-8');
    };

    $times = array_count_values(array_map($fold, $accounts));
    $labels = array();

    foreach ($accounts as $account) {
        $item = pg_picker_erp_account_item($account);
        $labels[$item['id']] = $item['text'] . (($times[$fold($account)] > 1) ? ' (' . $item['detail'] . ')' : '');
    }

    return $labels;
}

/**
 * erp_account_list_labels() of some accounts, each compared with every
 * account of the books: for a screen that names one or a few of them.
 *
 * @param int[] $ids
 * @return array account id => label, plain text; the accounts that share a
 *               name with one of $ids are in it too
 */
function erp_account_labels($ids)
{
    $ids = array_filter(array_unique(array_map('intval', $ids)));

    if (!$ids) {
        return array();
    }

    // The database says which names are one, by its collation: every account
    // comes with the lowest asked id that carries its name.
    $names = array();

    foreach ((array) db_items("SELECT a.id, a.title, a.tax_number, a.city, s.first_id FROM erp_accounts a
        JOIN (SELECT MIN(n.id) AS first_id, n.title FROM erp_accounts n WHERE n.id IN (" . implode(', ', $ids) . ") GROUP BY n.title) s ON s.title = a.title") as $account) {
        $names[(int) $account['first_id']][] = $account;
    }

    $labels = array();

    foreach ($names as $accounts) {
        $labels += erp_account_list_labels($accounts);
    }

    return $labels;
}

/**
 * The country an account is in when nothing says otherwise.
 *
 * The store names its home country in the countries table (default_selected),
 * the same place the checkout reads it from. Nothing here assumes where the
 * store is; a shop that has not chosen a country gets an empty code.
 *
 * @return string  ISO 3166-1 alpha-2 code, or '' when no country is selected
 */
function erp_default_country_code()
{
    static $code = null;

    if ($code === null) {
        $code = strtoupper(trim((string) db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1")));
    }

    return $code;
}

/**
 * The country an account's rules are read by: its own, or the store's when
 * it has none. The ERP is used in many countries; a rule of one country's
 * tax authority (a VKN's check digits, a five-digit postcode, a person's
 * name in two parts for GİB) applies only to accounts of that country.
 *
 * @param string $country_code
 * @return string  Two letters, or '' when neither the account nor the store names one
 */
function erp_account_country($country_code = '')
{
    $code = strtoupper(trim((string) $country_code));

    return preg_match('/^[A-Z]{2}$/', $code) ? $code : erp_default_country_code();
}

/**
 * Why a country cannot be given to an account, or '': the store's country
 * list does not hold it, so neither the account screen's select nor a printed
 * address can name it. An empty code is the store's country; the one the
 * account has already is no change, so it keeps no other field from a save.
 *
 * @param string $code
 * @param string $stored the account's own code, '' for a new account
 * @return string
 */
function erp_account_country_refusal($code, $stored = '')
{
    $code = strtoupper(trim((string) $code));

    if (($code === '') || ($code === strtoupper(trim((string) $stored)))) {
        return '';
    }

    $known = preg_match('/^[A-Z]{2}$/', $code) && ((int) db_value("SELECT COUNT(*) FROM countries WHERE code = '" . escape($code) . "'") > 0);

    return $known ? '' : lang('The country is not known.');
}

/**
 * Whether a payment term or reminder threshold is refused. Either is whole
 * days from 0 to 3650: ten years is more than any trade or reminder needs.
 * An empty value is not refused (no term). Shared by the account screens
 * and the CSV import, which say why in their own words.
 *
 * @param string $value  The value as given, already trimmed where the caller trims
 * @return bool
 */
function erp_account_days_refused($value)
{
    $value = (string) $value;

    return ($value !== '') && ((preg_match('/^[0-9]{1,4}$/', $value) !== 1) || ((int) $value > 3650));
}

/**
 * A country's name as the store's country list stores it (English), or the
 * code when the list does not know it. For what another system is sent; a
 * screen or a document names a country with pg_geo_country_label_site().
 *
 * @param string $code
 * @return string
 */
function erp_country_name($code)
{
    static $names = array();

    $code = strtoupper(trim((string) $code));

    if ($code === '') {
        return '';
    }

    if (!isset($names[$code])) {
        $name = (string) db_value("SELECT name FROM countries WHERE code = '" . escape($code) . "' LIMIT 1");
        $names[$code] = ($name !== '') ? $name : $code;
    }

    return $names[$code];
}

/**
 * A state or province as the code the store's tax zones use (states.code),
 * found by its code or its name; '' when the country has no such state.
 *
 * @param string $state
 * @param string $country_code
 * @return string
 */
function erp_state_code($state, $country_code)
{
    $state = trim((string) $state);
    $country = strtoupper(trim((string) $country_code));

    if (($state === '') || ($country === '')) {
        return '';
    }

    $code = (string) db_value("SELECT s.code FROM states s
        INNER JOIN countries c ON c.id = s.country_id
        WHERE c.code = '" . escape($country) . "' AND (s.code = '" . escape($state) . "' OR s.name = '" . escape($state) . "')
        LIMIT 1");

    if ($code === '') {
        // Either name of a state named in two scripts ("東京都 (Tokyo)").
        foreach ((array) db_items("SELECT s.code, s.name FROM states s
            INNER JOIN countries c ON c.id = s.country_id
            WHERE c.code = '" . escape($country) . "' AND s.name LIKE '% (%)'") as $row) {
            if (pg_state_name_is($row['name'], $state)) {
                return (string) $row['code'];
            }
        }
    }

    return $code;
}

/**
 * The language key of an address's city field on the account card and the
 * delivery note: 'Province' (İl) for a Turkish address, whose district has
 * its own field, 'City' elsewhere. The card's columns stay as they are:
 * city is the province, district the district.
 *
 * @param string $country_code The address's country; the store's when empty
 * @return string
 */
function erp_address_city_label_key($country_code)
{
    return (erp_account_country($country_code) === 'TR') ? 'Province' : 'City';
}

/**
 * How a checkout address lands on the account card. The checkout has a city
 * and a state (province) field. In Turkey the province is what the card and
 * GİB call the city (il) and the checkout's city field holds the district
 * (ilçe); elsewhere the city is the city and the state the state.
 *
 * @param string $city   The checkout's city field
 * @param string $state  The checkout's state field
 * @param string $country_code
 * @return array ['city' => string, 'district' => string, 'state' => string]
 */
function erp_address_from_checkout($city, $state, $country_code)
{
    $city = trim((string) $city);
    $state = trim((string) $state);

    if (erp_account_country($country_code) === 'TR') {
        return array('city' => $state, 'district' => $city, 'state' => '');
    }

    return array('city' => $city, 'district' => '', 'state' => $state);
}

/**
 * How an order's recipient lands on a delivery note: erp_address_from_checkout(),
 * with the recipient's own district (ship_tos.district) first when it is
 * filled. A Turkish recipient's district is written from its city box, so
 * both agree; an address abroad whose carrier asked has only the box.
 *
 * @param string $city     ship_tos.city
 * @param string $state    ship_tos.state
 * @param string $country_code
 * @param string $district ship_tos.district, '' when empty or missing
 * @return array ['city' => string, 'district' => string, 'state' => string]
 */
function erp_address_from_ship_to($city, $state, $country_code, $district)
{
    $place = erp_address_from_checkout($city, $state, $country_code);
    $district = trim((string) $district);

    if ($district !== '') {
        $place['district'] = $district;
    }

    return $place;
}

/**
 * The place line of an address, written the way its country writes it:
 * "34710 Kadıköy İstanbul" in Turkey, "Austin, TX 78701" in the United
 * States, "10115 Berlin" in most of Europe; a country with an order of its
 * own (includes/geo/address_order.php) takes that one, "London SW1A 1AA".
 * A paper that prints the street too asks erp_address_lines(). The country's
 * name follows when it is not the store's own, in the
 * language lang() speaks at that moment: the one the labels beside it on the
 * screen or the document are written in.
 *
 * @param array  $parts  postcode, district, city, state
 * @param string $country_code
 * @param bool   $with_country
 * @return string
 */
function erp_address_locality($parts, $country_code, $with_country = true)
{
    $country = erp_account_country($country_code);
    $postcode = trim((string) ($parts['postcode'] ?? ''));
    $district = trim((string) ($parts['district'] ?? ''));
    $city = trim((string) ($parts['city'] ?? ''));
    $state = trim((string) ($parts['state'] ?? ''));
    $join = function ($items, $glue = ' ') {
        return implode($glue, array_filter(array_map('trim', $items), 'strlen'));
    };

    $address = array('district' => $district, 'city' => $city, 'state' => $state, 'country' => $country);

    switch (pg_address_order_differs($address) ? 'own order' : $country) {
        case 'own order':
            $line = implode(' ', pg_address_lines(array('zip_code' => $postcode, 'country_label' => '') + $address));
            break;

        case 'TR':
            $line = $join(array($postcode, $district, $city, $state));
            break;

        case 'US':
            $line = $join(array($join(array($district, $city), ', '), $join(array($state, $postcode))), ', ');
            break;

        case 'SG':
            $line = $join(array($district, $city, $state, $postcode));
            break;

        default:
            // A state named as its town ("Dubai, Dubai") is written once.
            $line = $join(array($district, $join(array($postcode, $city)), (mb_strtolower($state, 'UTF-8') === mb_strtolower($city, 'UTF-8')) ? '' : $state), ', ');
    }

    if ($with_country && ($country !== '') && ($country !== erp_default_country_code())) {
        $line = $join(array($line, pg_geo_country_label_site($country)), ', ');
    }

    return $line;
}

/**
 * The lines of an address on a document: the street above
 * erp_address_locality(), as every paper had it, or the lines of a country
 * with an order of its own, its name the last one. Plain text; without such
 * an order the place line is there even when it is empty.
 *
 * @param array  $parts        address (or address_1 and address_2), postcode,
 *                             district, city, state
 * @param string $country_code
 * @param string $country      the country as it is printed, '' to leave it
 *                             out; null to name one abroad
 * @param string $glue         between the place and the country on one line
 * @return string[]
 */
function erp_address_lines($parts, $country_code, $country = null, $glue = ', ')
{
    $code = erp_account_country($country_code);
    $address = array('country' => $code);

    foreach (array('address_1' => $parts['address'] ?? '', 'address_2' => '', 'district' => '', 'city' => '', 'state' => '') as $name => $other) {
        $address[$name] = trim((string) ($parts[$name] ?? $other));
    }

    if ($country === null) {
        $country = (($code === '') || ($code === erp_default_country_code())) ? '' : pg_geo_country_label_site($code);
    }

    if (pg_address_order_differs($address)) {
        return pg_address_lines(array('zip_code' => trim((string) ($parts['postcode'] ?? '')), 'country_label' => $country) + $address);
    }

    $lines = array_values(array_filter(array($address['address_1'], $address['address_2']), 'strlen'));
    $lines[] = implode($glue, array_filter(array(erp_address_locality($parts, $code, false), $country), 'strlen'));

    return $lines;
}

/**
 * Lines as a document's template repeats them: "text", and "next" on every
 * line but the first.
 *
 * @param string[] $lines erp_address_lines() or erp_seller_lines()
 * @return array[]
 */
function erp_template_text_rows(array $lines)
{
    $rows = array();

    foreach (array_values($lines) as $i => $line) {
        $rows[] = array('text' => $line, 'next' => ($i > 0));
    }

    return $rows;
}

/**
 * The country the seller's address is written by: the one typed in the site
 * settings, or the store's when that text names none.
 *
 * @param array $seller country
 * @return string ISO code, '' for none
 */
function erp_seller_country($seller)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
    $code = pg_address_country_code($seller['country'] ?? '');

    return erp_account_country(isset(pg_sales_map_iso_countries()[$code]) ? $code : '');
}

/**
 * The seller's address on a document, line by line, in the order of the
 * seller's country and with its name as it was typed: one empty line for a
 * seller with nothing but a country, which is no address.
 *
 * @param array $seller  address_1, address_2, zip_code, city, state, country
 * @return string[]
 */
function erp_seller_lines($seller)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    if (!pg_organization_address_given($seller)) {
        return array('');
    }

    $code = erp_seller_country($seller);

    return erp_address_lines(array('postcode' => $seller['zip_code'] ?? '') + $seller, $code, trim((string) ($seller['country'] ?? '')), ($code === 'TR') ? ' ' : ', ');
}

/**
 * The seller's place line on a document, from the organization's address in
 * the site settings. The settings hold the country as free text, so it is
 * printed as typed, after the place in the seller country's own order; '' for
 * a seller with nothing but a country, which is no address. A template that
 * prints the street too repeats seller.address_lines (erp_seller_lines()).
 *
 * @param array $seller  address_1, address_2, zip_code, city, state, country
 * @return string
 */
function erp_seller_locality($seller)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    if (!pg_organization_address_given($seller)) {
        return '';
    }

    $store = erp_seller_country($seller);
    $line = erp_address_locality(array(
        'postcode' => (string) ($seller['zip_code'] ?? ''),
        'city' => (string) ($seller['city'] ?? ''),
        'state' => (string) ($seller['state'] ?? ''),
    ), $store, false);
    $country = trim((string) ($seller['country'] ?? ''));

    if ($country === '') {
        return $line;
    }

    if ($line === '') {
        return $country;
    }

    return $line . (($store === 'TR') ? ' ' : ', ') . $country;
}

/**
 * How long a tax number the account card holds (erp_accounts.tax_number),
 * read from the table so that the width the schema has is the width every
 * check uses.
 *
 * @return int
 */
function erp_tax_number_width()
{
    static $width = null;

    if ($width === null) {
        $width = (int) db_value("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'erp_accounts' AND COLUMN_NAME = 'tax_number' LIMIT 1");
        $width = ($width > 0) ? $width : 11;
    }

    return $width;
}

/**
 * A tax number checked by the rules of its country, and the form it is kept
 * in. One check for every door an account comes through (the form, the
 * counter, the CSV import, the API), so they cannot disagree.
 *
 * Turkey: a VKN (10 digits) or TCKN (11) whose check digits hold, kept as
 * digits. Elsewhere the formats are too many to check (EIN, VAT id, ABN,
 * GSTIN, ...): letters, digits and the usual separators, kept as typed, as
 * long as the card can hold it.
 *
 * @param string $number
 * @param string $country_code  The account's country; the store's when empty
 * @return array ['value' => string, 'error' => string]
 */
function erp_tax_number_check($number, $country_code = '')
{
    $typed = trim((string) $number);

    if ($typed === '') {
        return array('value' => '', 'error' => '');
    }

    if (erp_account_country($country_code) === 'TR') {
        $digits = preg_replace('/\D/', '', $typed);

        if (preg_match('/[^0-9\s.\-]/', $typed) || ((strlen($digits) !== 10) && (strlen($digits) !== 11))) {
            return array('value' => $digits, 'error' => lang('A VKN has 10 digits and a TCKN 11.'));
        }

        if (function_exists('erp_edoc_tax_number_valid') && !erp_edoc_tax_number_valid($digits)) {
            return array('value' => $digits, 'error' => lang('The check digits of this number do not match; it is probably mistyped. GİB refuses a document that carries it.'));
        }

        return array('value' => $digits, 'error' => '');
    }

    if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .\/-]*$/u', $typed)) {
        return array('value' => $typed, 'error' => lang('A tax number holds letters, digits, spaces, dots, dashes and slashes.'));
    }

    if (mb_strlen($typed) > erp_tax_number_width()) {
        return array('value' => $typed, 'error' => lang(array('string' => 'Longer than the account card holds ({var:1} characters).', 'vars' => erp_tax_number_width())));
    }

    return array('value' => $typed, 'error' => '');
}

/**
 * A tax number column as SQL compares it: upper case, without the spaces,
 * dots, dashes and slashes a card may hold (erp_tax_number_check() keeps a
 * foreign number as typed, and older cards hold Turkish ones with dots).
 * The same key as erp_edoc_account_tax_key() for those separators.
 *
 * @param string $column  A trusted column name
 * @return string
 */
function erp_account_tax_key_sql($column)
{
    return "REPLACE(REPLACE(REPLACE(REPLACE(UPPER(" . $column . "), ' ', ''), '.', ''), '-', ''), '/', '')";
}

/**
 * A search word as a tax number column is compared with it, separators aside
 * (erp_account_tax_key_sql()): a number is written with its dots, dashes and
 * slash on one paper and without them on another. '' for a word that is no
 * tax number: another sign in it, under six characters, or no digit. Pure.
 *
 * @param mixed $text
 * @return string  Letters and digits only, so safe in SQL as it is
 */
function erp_tax_number_search_key($text)
{
    $key = strtoupper((string) preg_replace('/[\s\x{00A0}\p{Cf}.\/-]+/u', '', (string) $text));

    return (preg_match('/^[A-Z0-9]{6,32}$/D', $key) && preg_match('/[0-9]/', $key)) ? $key : '';
}

/**
 * A tax number column for pg_list_search_where(), compared separators aside;
 * a word that is no tax number skips it.
 *
 * @param string $column  A trusted column name
 * @return array
 */
function erp_tax_number_search_column($column)
{
    return array('expr' => erp_account_tax_key_sql($column), 'term' => 'erp_tax_number_search_key');
}

/**
 * The condition a LIKE search adds to find an account by its tax number,
 * however either is written: " OR ...", or '' when the text is no tax number.
 *
 * @param string $column  A trusted column name
 * @param mixed  $text    The search box
 * @return string
 */
function erp_tax_number_search_or_sql($column, $text)
{
    $key = erp_tax_number_search_key($text);

    return ($key === '') ? '' : (" OR " . erp_account_tax_key_sql($column) . " LIKE '%" . $key . "%'");
}

/**
 * The first account whose tax number is the given one, separators aside:
 * 734.512.8907 and 7345128907 are one number.
 *
 * @param string $number
 * @param int    $exclude_id   An account to leave out, 0 for none
 * @param bool   $active_only  Only active accounts
 * @return array|null  ['id', 'title', 'tax_number'] or null
 */
function erp_account_by_tax_number($number, $exclude_id = 0, $active_only = false)
{
    $rows = erp_accounts_by_tax_number($number, $exclude_id, $active_only);

    return $rows ? array_intersect_key($rows[0], array('id' => 1, 'title' => 1, 'tax_number' => 1)) : null;
}

/**
 * Every account whose tax number is the given one, passive ones too, as
 * erp_account_by_tax_number() compares them.
 *
 * @param string $number
 * @param int    $exclude_id   An account to leave out, 0 for none
 * @param bool   $active_only  Only active accounts
 * @return array  erp_accounts rows: id, title, tax_number, kind, status, contact_id
 */
function erp_accounts_by_tax_number($number, $exclude_id = 0, $active_only = false)
{
    $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));

    if ($key === '') {
        return array();
    }

    $rows = db_items("SELECT id, title, tax_number, kind, status, contact_id FROM erp_accounts
        WHERE " . erp_account_tax_key_sql('tax_number') . " = '" . escape($key) . "'"
        . ($active_only ? " AND status = 'active'" : '')
        . " AND id <> '" . (int) $exclude_id . "'
        ORDER BY id ASC");

    return array_values(array_filter((array) $rows, function ($row) use ($key) {
        return is_array($row) && (strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $row['tax_number'])) === $key);
    }));
}

/**
 * What a tax number is called on screen: VKN / TCKN in Turkey, "tax
 * number" elsewhere, where neither word means anything.
 *
 * @param string $country_code  The record's country; the store's when empty
 * @return string
 */
function erp_tax_id_label($country_code = '')
{
    return (erp_account_country($country_code) === 'TR') ? lang('VKN / TCKN') : lang('Tax number');
}

/**
 * Whether two tax numbers are different numbers, separators and case aside
 * (734.512.8907 and 7345128907 are one number, as
 * erp_account_by_tax_number() reads them). Pure.
 *
 * @param string $old
 * @param string $new
 * @return bool
 */
function erp_account_tax_number_changed($old, $new)
{
    $key = function ($number) {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));
    };

    return $key($old) !== $key($new);
}

/**
 * How many characters an account's Address holds (erp_accounts.address); an
 * invoice's copy of it (erp_invoices.account_address) holds as many.
 *
 * @return int
 */
function erp_account_address_max()
{
    return 255;
}

/**
 * Whether an address is longer than an account holds. Two address lines
 * joined can be: cut to fit, the account, its invoices and their e-documents
 * would lose the end of the address without a word. Pure.
 *
 * @param mixed $address
 * @return bool
 */
function erp_account_address_too_long($address)
{
    return mb_strlen(trim((string) $address), 'UTF-8') > erp_account_address_max();
}

/**
 * A document language as the site knows it: the code of the site's own
 * language or of one it serves, '' for blank and for any other - a language
 * the site has since removed reads as blank, which is the site's language.
 *
 * @param mixed         $code
 * @param string[]|null $served  the languages the site serves besides its
 *                               own; null reads them
 * @return string
 */
function erp_account_language_known($code, $served = null)
{
    $code = is_string($code) ? trim($code) : '';

    if ($code === '') {
        return '';
    }

    foreach (array_merge(array(pg_tr_source_language()), is_array($served) ? $served : pg_tr_served_languages()) as $language) {
        if (strcasecmp((string) $language, $code) === 0) {
            return (string) $language;
        }
    }

    return '';
}

/**
 * Whether the accounts table has the document language yet: code runs
 * before the update has added the column.
 *
 * @return bool
 */
function erp_account_language_ready()
{
    return function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'language');
}

/**
 * The language of an account: what everything written to it is written in.
 * The only reader of the column for a mail, a text message or a document;
 * they pass its answer to erp_outsider_lang().
 *
 * @param int $account_id
 * @return string  '' for the site's language
 */
function erp_account_language($account_id)
{
    if (((int) $account_id <= 0) || !erp_account_language_ready()) {
        return '';
    }

    return erp_account_language_known(db_value("SELECT language FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1"));
}

/**
 * The languages an account can be written to in, for a form and an import:
 * the site's own first, then those it serves.
 *
 * @return array  code => name in that language
 */
function erp_account_language_options()
{
    pg_tr_load();
    $options = array();

    foreach (array_merge(array(pg_tr_source_language()), pg_tr_served_languages()) as $code) {
        $options[(string) $code] = pg_tr_language_label((string) $code);
    }

    return $options;
}

/**
 * The language a spreadsheet's cell names: a code, or the name in the
 * language itself, in English or in the language of the panel.
 *
 * @param string     $value
 * @param array|null $options  erp_account_language_options(); null reads them
 * @return string|null  the code, '' for an empty cell, null for one that
 *                      names no language of the site
 */
function erp_account_language_parse($value, $options = null)
{
    $value = mb_strtolower(trim((string) $value), 'UTF-8');

    if ($value === '') {
        return '';
    }

    pg_tr_load();
    $known = pg_tr_known_languages();

    foreach (is_array($options) ? $options : erp_account_language_options() as $code => $label) {
        $names = array((string) $code, (string) $label);

        if (isset($known[$code])) {
            $names[] = $known[$code][0];
            $names[] = $known[$code][1];
            $names[] = lang($known[$code][0]);
        }

        foreach ($names as $name) {
            if (mb_strtolower($name, 'UTF-8') === $value) {
                return (string) $code;
            }
        }
    }

    return null;
}

/**
 * Runs $build in the language an outsider is written to in - a customer or
 * a supplier - and gives the request its own back. Everything of a mail and
 * of the document attached to it is built inside: the subject, the text,
 * the dates and the numbers. The panel's or the job's language never shows.
 *
 * @param string   $language  erp_account_language(); '' for the site's
 * @param callable $build
 * @return mixed  what $build returns
 */
function erp_outsider_lang($language, callable $build)
{
    $language = (string) $language;

    return ($language === '') ? pg_site_lang($build) : pg_tr_hold_language($language, $build);
}

/**
 * Create or update an account. An address longer than the account holds is
 * refused, never cut.
 *
 * @param array $data  id (0 to create), title, kind, is_person, tax_number, ...
 * @return array ['success' => bool, 'id' => int, 'error' => string]
 */
function erp_account_save($data)
{
    $id = (int) ($data['id'] ?? 0);
    $title = trim((string) ($data['title'] ?? ''));

    if ($title === '') {
        return array('success' => false, 'id' => 0, 'error' => lang('Enter a name.'));
    }

    if (erp_account_address_too_long($data['address'] ?? '')) {
        return array('success' => false, 'id' => 0, 'error' => lang(array(
            'string' => 'The account "{var:1}" was not saved: its address is longer than {var:2} characters. Shorten the address.',
            'vars' => array($title, erp_account_address_max()),
        )));
    }

    $columns = array(
        'kind' => in_array(($data['kind'] ?? ''), array('customer', 'supplier', 'both'), true) ? $data['kind'] : 'customer',
        'title' => $title,
        'is_person' => !empty($data['is_person']) ? 1 : 0,
        'tax_number' => trim((string) ($data['tax_number'] ?? '')),
        'tax_office' => trim((string) ($data['tax_office'] ?? '')),
        'email' => trim((string) ($data['email'] ?? '')),
        'phone' => trim((string) ($data['phone'] ?? '')),
        'address' => trim((string) ($data['address'] ?? '')),
        'district' => trim((string) ($data['district'] ?? '')),
        'city' => trim((string) ($data['city'] ?? '')),
        'postcode' => trim((string) ($data['postcode'] ?? '')),
        'currency' => erp_account_own_currency($data['currency'] ?? ''),
        'status' => (($data['status'] ?? 'active') === 'passive') ? 'passive' : 'active',
        'notes' => trim((string) ($data['notes'] ?? '')),
        // Days from the invoice date to its due date; 0 leaves it to the
        // store's default term.
        'payment_days' => min(3650, max(0, (int) ($data['payment_days'] ?? 0))),
    );

    // A state or province, for addresses that have one; written only when
    // the caller names it and once the upgrade has added it.
    if (array_key_exists('state', $data) && function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'state')) {
        $columns['state'] = mb_substr(trim((string) $data['state']), 0, 100);
    }

    // The country. A new account takes the store's when none is given; an
    // update writes it only when the caller names it, so a form without a
    // country field does not move every foreign account to the store's
    // country on save.
    if (array_key_exists('country_code', $data) || ($id <= 0)) {
        $columns['country_code'] = strtoupper(trim((string) ($data['country_code'] ?? erp_default_country_code())));
    }

    // The contact behind the account. Written only when the caller names it:
    // a save that does not mention the contact keeps the link, rather than
    // quietly cutting it the way every edit once did.
    if (array_key_exists('contact_id', $data)) {
        $columns['contact_id'] = max(0, (int) $data['contact_id']);
    }

    // Days overdue before this account's invoices are announced; 0 leaves it
    // to the store's threshold. Written only once the upgrade has added it.
    if (function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'overdue_notify_days')) {
        $columns['overdue_notify_days'] = min(3650, max(0, (int) ($data['overdue_notify_days'] ?? 0)));
    }

    // Whether the customer is written to when their invoices pass the
    // threshold; left out of $data (a caller that predates the field, the
    // CSV import) keeps the account's current choice.
    if (array_key_exists('overdue_notify_customer', $data)
        && function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'overdue_notify_customer')) {
        $columns['overdue_notify_customer'] = !empty($data['overdue_notify_customer']) ? 1 : 0;
    }

    // Where invoices are e-mailed and whether they go on their own (4.97);
    // left out of $data, the account keeps what it has.
    if (function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'invoice_email')) {
        if (array_key_exists('invoice_email', $data)) {
            $invoice_email = pg_email_one_spelling(trim((string) $data['invoice_email']));
            $columns['invoice_email'] = (($invoice_email !== '') && filter_var($invoice_email, FILTER_VALIDATE_EMAIL)) ? mb_substr($invoice_email, 0, 255) : '';
        }

        if (array_key_exists('invoice_mail', $data)) {
            $columns['invoice_mail'] = !empty($data['invoice_mail']) ? 1 : 0;
        }
    }

    // What the account is written to in; a language the site does not have
    // is written as blank, the site's own. Left out of $data, the account
    // keeps what it has.
    if (array_key_exists('language', $data)
        && function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'language')) {
        $columns['language'] = erp_account_language_known($data['language']);
    }

    // Days a supplier takes from order to invoice, typed on the card; 0 is
    // not typed (11.0.251, the stock plan). Written on every save like the
    // payment term, so a partial update passes the stored value.
    if (function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'lead_days')) {
        $columns['lead_days'] = min(365, max(0, (int) ($data['lead_days'] ?? 0)));
    }

    // The most the account may owe, base-currency kurus, 0 for none (4.98).
    if (array_key_exists('credit_limit', $data)
        && function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'credit_limit')) {
        $columns['credit_limit'] = max(0, (int) $data['credit_limit']);
    }

    $pairs = array();
    foreach ($columns as $column => $value) {
        $pairs[] = $column . " = '" . escape($value) . "'";
    }

    if ($id > 0) {
        // GİB's e-Invoice answer kept on the card (erp_edoc_account_check_taxpayer())
        // belongs to the number it was asked about. Left in place after the
        // number changed, it sent the next invoice as an e-Invoice to the
        // old number's mailbox.
        $stored_number = db_value("SELECT tax_number FROM erp_accounts WHERE id = '" . $id . "' LIMIT 1");

        if (($stored_number !== null) && ($stored_number !== false)
            && erp_account_tax_number_changed((string) $stored_number, $columns['tax_number'])
            && function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'einvoice_checked_at')) {
            $pairs[] = "einvoice_user = '0'";
            $pairs[] = "einvoice_alias = ''";
            $pairs[] = 'einvoice_aliases = NULL';
            $pairs[] = "einvoice_checked_at = '0'";
        }

        $pairs[] = "updated_at = '" . time() . "'";
        $ok = erp_query("UPDATE erp_accounts SET " . implode(', ', $pairs) . " WHERE id = '" . $id . "'");

        return ($ok === false)
            ? array('success' => false, 'id' => $id, 'error' => erp_db_error())
            : array('success' => true, 'id' => $id, 'error' => '');
    }

    $pairs[] = "created_by = '" . (int) ($data['created_by'] ?? 0) . "'";
    $pairs[] = "created_at = '" . time() . "'";
    $pairs[] = "updated_at = '" . time() . "'";

    $ok = erp_query("INSERT INTO erp_accounts SET " . implode(', ', $pairs));

    if ($ok === false) {
        return array('success' => false, 'id' => 0, 'error' => erp_db_error());
    }

    $account_id = (int) mysqli_insert_id(db::$con);

    erp_event_account($account_id);
    erp_account_contact_log($account_id, 0, (int) ($columns['contact_id'] ?? 0));

    return array('success' => true, 'id' => $account_id, 'error' => '');
}

/**
 * The day an invoice issued to an account falls due.
 *
 * The account's own term wins; an account without one takes the store's
 * default; with neither set the document is due on the day it is issued,
 * which is what every document said before terms existed. Read once, when
 * the document is written: a term changed afterwards does not move the due
 * dates of documents already issued.
 *
 * @param int    $account_id
 * @param string $issue_date  Y-m-d
 * @return string  Y-m-d
 */
function erp_account_due_date($account_id, $issue_date)
{
    $issue_date = (string) $issue_date;

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $issue_date) !== 1) {
        $issue_date = date('Y-m-d');
    }

    $days = 0;
    if ((int) $account_id > 0) {
        $days = (int) db_value("SELECT payment_days FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");
    }
    if ($days <= 0) {
        $days = defined('ERP_DEFAULT_DUE_DAYS') ? (int) ERP_DEFAULT_DUE_DAYS : 0;
    }
    if ($days <= 0) {
        return $issue_date;
    }

    $date = date_create($issue_date);
    if ($date === false) {
        return $issue_date;
    }

    return $date->modify('+' . $days . ' days')->format('Y-m-d');
}

/**
 * Record an account's opening position.
 *
 * The opening figure is a movement like any other and not a column: held in
 * both places it gets counted twice, which is what the first draft of this
 * schema did.
 *
 * @param array $data  account_id, amount (kurus, signed: positive = they owe us),
 *                     doc_date, currency, exchange_rate, exchange_rate_date,
 *                     exchange_rate_source, created_by
 * @return array ['success' => bool, 'error' => string]
 */
function erp_account_open($data)
{
    $account_id = (int) ($data['account_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);

    if ($account_id <= 0) {
        return array('success' => false, 'error' => lang('Choose an account.'));
    }

    $existing = (int) db_value("SELECT COUNT(*) FROM erp_account_transactions
        WHERE account_id = '" . $account_id . "' AND kind = 'opening'");

    if ($existing > 0) {
        return array('success' => false, 'error' => lang('This account already has an opening balance.'));
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    $posted = erp_account_post(array(
        'account_id' => $account_id,
        'doc_date' => $data['doc_date'] ?? date('Y-m-d'),
        'kind' => 'opening',
        'direction' => ($amount >= 0) ? 'debit' : 'credit',
        'amount' => abs($amount),
        'currency' => $data['currency'] ?? erp_base_currency(),
        'exchange_rate' => $data['exchange_rate'] ?? 1,
        'exchange_rate_date' => $data['exchange_rate_date'] ?? ($data['doc_date'] ?? date('Y-m-d')),
        'exchange_rate_source' => $data['exchange_rate_source'] ?? '',
        'description' => lang('Opening balance'),
        'created_by' => $data['created_by'] ?? 0,
    ));

    if (($posted === false) || !erp_account_refresh_balance($account_id)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    return array('success' => true, 'error' => '');
}

/**
 * Find, or create, the account that stands for a contact.
 *
 * The shop's customer list is `contacts`; the ledger's is `erp_accounts`. They
 * are not the same thing - a supplier has no contact record and a contact who
 * never bought anything needs no ledger - so they are linked rather than
 * merged, from both ends: contacts.erp_account_id and erp_accounts.contact_id.
 *
 * Both ends are written because both are read. The order bridge starts from a
 * contact and needs the account; a statement starts from the account and needs
 * the person. They are written in one transaction: an account whose contact
 * does not name it is not left behind.
 *
 * @param int        $contact_id
 * @param int        $created_by
 * @param array|null $order  The order being billed, whose billing block fills
 *                           what a bare card leaves empty on a new account
 * @param string     $long_address  Set to the name the account would have had
 *                                  when it was not opened because the address
 *                                  is longer than an account holds, else ''
 * @param int[]      $undecided     Set to the accounts that carry the contact's
 *                                  number and nobody can tell to be the
 *                                  contact's (pg_contact_account()): none is
 *                                  opened beside them until staff choose
 * @return int  Account id, 0 when the contact does not exist or its account could not be opened
 */
function erp_account_for_contact($contact_id, $created_by = 0, $order = null, &$long_address = '', &$undecided = array())
{
    $long_address = '';
    $undecided = array();
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return 0;
    }

    $told = pg_contact_account_of_order(array('contact_id' => $contact_id) + (array) $order);
    $undecided = $told['accounts'];

    if ($told['state'] !== 'none') {
        return ($told['repair'] && !erp_account_card_repair($contact_id, $told['id'])) ? 0 : $told['id'];
    }

    $data = erp_account_data_for_contact($contact_id, $order);

    if ($data === null) {
        return 0;
    }

    if (erp_account_address_too_long($data['address'])) {
        $long_address = (string) $data['title'];

        return 0;
    }

    $registered = null;
    $typed_title = '';

    if (is_array($order)) {
        // An account opened for an order is about to be billed: a company is
        // given the name GİB registers its VKN under before the account (and
        // its creation event) is written.
        $registered = erp_account_registered_name_lookup($data);

        if ($registered !== null) {
            $typed_title = (string) $data['title'];
            $data = erp_account_data_with_registered_name($data, $registered);
        }
    }

    $data['created_by'] = $created_by;

    // After the question to GİB above: the contact's row is not held while
    // another server answers.
    if (!erp_tx_begin()) {
        // Taken, so the next write of this request does not answer with it.
        erp_tx_error();

        return 0;
    }

    $card = erp_account_contact_lock($contact_id);

    // Another request opened it since it was looked for above.
    if (($card !== null) && ($card > 0) && ((int) (erp_account($card)['contact_id'] ?? 0) === $contact_id)) {
        erp_tx_commit();

        return $card;
    }

    $result = ($card === null) ? array('success' => false) : erp_account_save($data);

    if (!$result['success'] || !erp_account_card_write((int) $result['id'], $contact_id) || !erp_tx_commit()) {
        erp_db_error();
        erp_tx_rollback();

        return 0;
    }

    if ($registered !== null) {
        erp_account_keep_taxpayer_answer((int) $result['id'], $registered);

        if ((string) $data['title'] !== $typed_title) {
            log_activity(pg_log_lang(array(
                'string' => 'erp account ({var:1}) was opened under the name GİB registers for its tax number instead of {var:2}',
                'vars' => array((string) $data['title'], $typed_title),
            )));
        }
    }

    return (int) $result['id'];
}

/**
 * Why an order that names no account has none to be billed to, for the
 * notices of the invoice, the receipt and the delivery note.
 *
 * @param array $order  orders row: contact_id, order_date
 * @return string  erp_notice_key()
 */
function erp_order_no_account_key($order)
{
    $contact_id = (int) ($order['contact_id'] ?? 0);

    if ($contact_id <= 0) {
        return erp_notice_key('no_contact');
    }

    if (pg_contact_account_of_order($order)['state'] !== 'undecided') {
        return erp_notice_key('contact_missing');
    }

    $told = pg_contact_account($contact_id);

    return ($told['state'] === 'undecided') ? erp_notice_key('account_undecided', array(implode(', #', $told['accounts']))) : erp_notice_key('order_before_contact');
}

/**
 * The fields erp_account_for_contact() opens a contact's account with: the
 * contact card, and for an account opened for an order, the gaps the card
 * leaves filled from the order's billing block. Nothing is written and GİB
 * is not asked for the registered name, so the order screen can hold an
 * account that does not exist yet to what the e-document provider would
 * refuse.
 *
 * @param int        $contact_id
 * @param array|null $order  The order being billed, with its billing_* columns
 * @return array|null  Fields for erp_account_save(), or null when the contact does not exist
 *                     or none is opened for this order (erp_order_no_account_key())
 */
function erp_account_data_for_contact($contact_id, $order = null)
{
    if (is_array($order) && (pg_contact_account_of_order(array('contact_id' => $contact_id) + $order)['state'] === 'undecided')) {
        return null;
    }

    $data = erp_account_data_from_contact($contact_id);

    if (($data !== null) && is_array($order)) {
        $data = erp_account_data_with_order($data, $order, (int) $contact_id);
    }

    return $data;
}

/**
 * What the form of a new account is filled with when it is opened from a
 * contact, and from an order of that contact.
 *
 * @param int        $contact_id
 * @param array|null $order      orders row
 * @param bool       $all        the viewer may see the whole contact
 * @param bool       $ecommerce  the viewer may see orders
 * @return array|null null when the order is not one an account is opened for:
 *                    an earlier holder of the number made it, or a person has
 *                    to say whose the account is
 */
function erp_account_form_prefill($contact_id, $order, $all, $ecommerce)
{
    if (is_array($order) && (pg_contact_account_of_order(array('contact_id' => $contact_id) + $order)['state'] !== 'none')) {
        return null;
    }

    $data = erp_account_data_from_contact($contact_id);

    if ($data === null) {
        return null;
    }

    if (!$all) {
        $data = erp_account_data_names_only($data);
    }

    return (is_array($order) && ($all || $ecommerce)) ? erp_account_data_with_order($data, $order, (int) $contact_id) : $data;
}

/**
 * A new account's fields with the gaps the contact card leaves filled from
 * the order's billing block.
 *
 * The checkout normally writes what it asked for onto the card. A customer
 * who chose not to update it, or an order placed against a bare card, would
 * otherwise open an account called "#<contact>" with no address, and the
 * invoice would go out made out to nobody. Only empty fields are filled: a
 * card that names someone keeps its name. The language the order was placed
 * in becomes the account's document language.
 *
 * The tax number and office are the ones the order was placed with. Where
 * the card names another number, the order was billed to another firm or
 * person, and the name and the address come from its billing block with it.
 * An order without a number that names another person leaves the card's here:
 * the account is the customer's own.
 *
 * @param array $data        erp_account_data_from_contact() output
 * @param array $order       The orders row
 * @param int   $contact_id
 * @return array
 */
function erp_account_data_with_order($data, $order, $contact_id)
{
    $company = trim((string) ($order['billing_company'] ?? ''));
    $person = trim(trim((string) ($order['billing_first_name'] ?? '')) . ' ' . trim((string) ($order['billing_last_name'] ?? '')));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

    $tax = pg_order_tax_own($order);
    $other_buyer = ($tax['tax_number'] !== '') && (trim((string) $data['tax_number']) !== '')
        && !pg_order_tax_same($tax['tax_number'], $data['tax_number']);
    $data = array_merge($data, pg_order_tax_pair($tax, $data));

    if (($other_buyer || ((string) $data['title'] === ('#' . (int) $contact_id))) && (($company !== '') || ($person !== ''))) {
        $data['title'] = ($company !== '') ? $company : $person;
        $data['is_person'] = ($company === '');
    }

    $street = trim(trim((string) ($order['billing_address_1'] ?? '')) . ' ' . trim((string) ($order['billing_address_2'] ?? '')));

    // The address moves as a whole: a street from the order under the card's
    // city would be an address nobody lives at. The order was billed to its
    // own address, not to the home the card names for want of another.
    if (($other_buyer || !empty($data['home_address']) || (trim((string) $data['address']) === '')) && ($street !== '')) {
        $country_code = (trim((string) ($order['billing_country'] ?? '')) !== '')
            ? strtoupper(trim((string) $order['billing_country']))
            : (string) $data['country_code'];
        $place = erp_address_from_checkout((string) ($order['billing_city'] ?? ''), (string) ($order['billing_state'] ?? ''), $country_code);

        $data['address'] = $street;
        $data['city'] = $place['city'];
        $data['district'] = $place['district'];
        $data['state'] = $place['state'];
        $data['postcode'] = trim((string) ($order['billing_zip_code'] ?? ''));
        $data['country_code'] = $country_code;
    }

    if (trim((string) $data['email']) === '') {
        $data['email'] = trim(pg_privacy_shown_address($order['billing_email_address'] ?? ''));
    }

    if (trim((string) $data['phone']) === '') {
        $data['phone'] = trim((string) ($order['billing_phone_number'] ?? ''));
    }

    // The language the customer ordered in; the site's own stays blank.
    if (trim((string) ($order['legal_acceptance'] ?? '')) !== '') {
        $language = pg_order_legal_acceptance_read($order['legal_acceptance'], '', 0, pg_tr_served_languages())['language'];

        if ($language !== '') {
            $data['language'] = $language;
        }
    }

    return $data;
}

/**
 * Whether a new account's number is asked about at GİB for the name it is
 * registered under: a Turkish account's VKN that passes its check digit.
 *
 * GİB lists e-Invoice users only, so a number it does not list simply comes
 * back without a name. A TCKN is not asked about: a person's invoice
 * carries the first and the last name, and the name GİB keeps for a sole
 * trader can be a trade name.
 *
 * @param string $tax_number
 * @param string $country_code  The account's country
 * @return bool
 */
function erp_account_registered_name_wanted($tax_number, $country_code)
{
    $number = preg_replace('/\D/', '', (string) $tax_number);

    return (strtoupper(trim((string) $country_code)) === 'TR')
        && (strlen($number) === 10)
        && function_exists('erp_edoc_tax_number_valid')
        && erp_edoc_tax_number_valid($number);
}

/**
 * Asks GİB, through the active e-document provider, about the VKN of an
 * account about to be opened from an order: the account form's Query, made
 * before the account is written (erp_edoc_taxpayer_lookup(), which keeps
 * nothing).
 *
 * @param array $data  Fields for erp_account_save()
 * @return array|null  The lookup's answer; null when the number is not asked
 *                     about, no provider can ask, or the question failed -
 *                     the account is then opened as the order and the card say
 */
function erp_account_registered_name_lookup($data)
{
    if (!function_exists('erp_edoc_taxpayer_lookup')
        || !erp_account_registered_name_wanted((string) ($data['tax_number'] ?? ''), erp_account_country((string) ($data['country_code'] ?? '')))) {
        return null;
    }

    // The account is opened whatever happens to the question: the order is
    // billed either way, the name is only put right.
    try {
        $lookup = erp_edoc_taxpayer_lookup((string) $data['tax_number']);
    } catch (Throwable $error) {
        return null;
    }

    return !empty($lookup['success']) ? $lookup : null;
}

/**
 * A new account's fields with the name GİB registers its VKN under in place
 * of the one the contact card or the order gave.
 *
 * The billing block says what the customer typed; the register says what the
 * company is called on every e-Invoice it receives, so the register wins and
 * the account is a company's. A failed lookup, a number GİB gives no name
 * for (not an e-Invoice user), an answer about another number and a TCKN
 * leave the fields as they were.
 *
 * @param array $data    Fields for erp_account_save()
 * @param array $lookup  erp_edoc_taxpayer_lookup() output
 * @return array
 */
function erp_account_data_with_registered_name($data, $lookup)
{
    $number = preg_replace('/\D/', '', (string) ($data['tax_number'] ?? ''));
    $title = trim((string) preg_replace('/\s+/u', ' ', (string) ($lookup['title'] ?? '')));

    if (empty($lookup['success']) || ($title === '') || (strlen($number) !== 10)
        || ((string) ($lookup['number'] ?? '') !== $number)) {
        return $data;
    }

    $data['title'] = mb_substr($title, 0, 255);
    $data['is_person'] = false;

    return $data;
}

/**
 * Keeps GİB's answer about a new account's number on its card, as the
 * account form's Query does for a saved number: whether it is an e-Invoice
 * user, its mailboxes, and when it was asked.
 *
 * @param int   $account_id
 * @param array $lookup  erp_edoc_taxpayer_lookup() output about the account's number
 * @return void
 */
function erp_account_keep_taxpayer_answer($account_id, $lookup)
{
    $aliases = array_values(array_filter(array_map('strval', (array) ($lookup['aliases'] ?? array())), 'strlen'));

    erp_query("UPDATE erp_accounts
        SET einvoice_user = '" . (!empty($lookup['is_einvoice_user']) ? 1 : 0) . "',
            einvoice_alias = '" . escape(mb_substr((string) ($aliases[0] ?? ''), 0, 100)) . "',
            einvoice_aliases = '" . escape((string) json_encode($aliases, JSON_UNESCAPED_UNICODE)) . "',
            einvoice_checked_at = '" . time() . "'
        WHERE id = '" . (int) $account_id . "'");
}

/**
 * What a contact's card says, as the fields of a new account.
 *
 * The same reading whether the account is opened by the order bridge or by an
 * operator who asked for the form filled in: the company name when there is
 * one, because that is who the invoice is made out to, the person's name
 * otherwise. The two address lines are one address, joined as the order's
 * are (erp_account_data_with_order()). The checkout's city and state fields
 * are read by the contact's country (erp_address_from_checkout()). A person
 * whose business address is empty is read by the home address
 * (pg_contact_postal_block()), and 'home_address' says so; the home phone is
 * the last one asked.
 *
 * @param int $contact_id
 * @return array|null  Fields for erp_account_save(), or null when the contact does not exist
 */
function erp_account_data_from_contact($contact_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_postal_block.php');

    $contact_id = (int) $contact_id;

    $contact = db_item("SELECT id, first_name, last_name, company, email_address, business_phone, mobile_phone, home_phone,
            business_address_1, business_address_2, business_city, business_state, business_zip_code, business_country,
            home_address_1, home_address_2, home_city, home_state, home_zip_code, home_country,
            tax_number, tax_office
        FROM contacts WHERE id = '" . $contact_id . "' LIMIT 1");

    if (!is_array($contact)) {
        return null;
    }

    $home_address = pg_contact_postal_is_home($contact);
    $contact = pg_contact_postal_block($contact);
    $phones = array_values(array_filter(array_map('trim', array((string) $contact['business_phone'], (string) $contact['mobile_phone'], (string) ($contact['home_phone'] ?? ''))), 'strlen'));
    $company = trim((string) $contact['company']);
    $person = trim(trim((string) $contact['first_name']) . ' ' . trim((string) $contact['last_name']));
    $country_code = (trim((string) $contact['business_country']) !== '') ? strtoupper(trim((string) $contact['business_country'])) : erp_default_country_code();
    $place = erp_address_from_checkout((string) $contact['business_city'], (string) $contact['business_state'], $country_code);

    return array(
        'kind' => 'customer',
        'title' => ($company !== '') ? $company : ($person !== '' ? $person : ('#' . $contact_id)),
        'is_person' => ($company === ''),
        'tax_number' => (string) $contact['tax_number'],
        'tax_office' => (string) $contact['tax_office'],
        'email' => (string) $contact['email_address'],
        'phone' => $phones[0] ?? '',
        'home_address' => $home_address,
        'address' => trim(trim((string) $contact['business_address_1']) . ' ' . trim((string) $contact['business_address_2'])),
        'city' => $place['city'],
        'district' => $place['district'],
        'state' => $place['state'],
        'postcode' => (string) $contact['business_zip_code'],
        'country_code' => $country_code,
        'contact_id' => $contact_id,
    );
}

/**
 * A contact's fields for a form shown to a viewer who reads contacts by name
 * and company only: the account's name stands, the rest is as on an empty
 * form.
 *
 * @param array $data  erp_account_data_from_contact()
 * @return array
 */
function erp_account_data_names_only($data)
{
    foreach (array('tax_number', 'tax_office', 'email', 'phone', 'address', 'city', 'district', 'state', 'postcode') as $field) {
        $data[$field] = '';
    }

    $data['country_code'] = erp_default_country_code();

    return $data;
}

/**
 * A new account's fields with the ones left empty filled from its contact:
 * e-mail, phone, address and country, tax number and tax office.
 *
 * A contact's value is held to what the form asks of a typed one. The viewer
 * may not have been shown it, so one that is refused stays out instead of
 * stopping the save; for the tax number $left_out says why, without the
 * number or the account that has it, and for an address longer than the
 * account holds that it is.
 *
 * The address moves as a whole and is taken only when every part was left
 * empty. Address and tax number belong to a country: the contact's country
 * comes with them while the form still holds the store's and neither was
 * typed, and nothing is taken for an account of another country. A tax
 * office is not put beside another tax number than the contact's.
 *
 * @param array  $data        Fields for erp_account_save()
 * @param int    $contact_id  0 for none
 * @param string $left_out    Set to the sentence for the next screen when the
 *                            contact's address or tax number was not taken, else ''
 * @return array
 */
function erp_account_data_filled_from_contact($data, $contact_id, &$left_out = '')
{
    $left_out = '';
    $card = ((int) $contact_id > 0) ? erp_account_data_from_contact($contact_id) : null;

    if ($card === null) {
        return $data;
    }

    $empty = function ($field) use (&$data) {
        return trim((string) ($data[$field] ?? '')) === '';
    };

    if ($empty('email') && filter_var(trim((string) $card['email']), FILTER_VALIDATE_EMAIL)) {
        $data['email'] = trim((string) $card['email']);
    }

    if ($empty('phone')) {
        $data['phone'] = trim((string) $card['phone']);
    }

    $address = array('address', 'district', 'city', 'state', 'postcode');
    $no_address = (count(array_filter($address, $empty)) === count($address));
    $country = strtoupper(trim((string) ($data['country_code'] ?? '')));

    if (($country !== $card['country_code']) && (($country === '') || ($country === erp_default_country_code())) && $no_address && $empty('tax_number')
        && preg_match('/^[A-Z]{2}$/', $card['country_code'])
        && ((int) db_value("SELECT COUNT(*) FROM countries WHERE code = '" . escape($card['country_code']) . "'") > 0)) {
        $country = $card['country_code'];
        $data['country_code'] = $country;
    }

    $same_country = ($country === $card['country_code']);

    if ($same_country && $no_address && erp_account_address_too_long($card['address'])) {
        $left_out = lang(array(
            'string' => 'The contact\'s address was not filled in: it is longer than {var:1} characters. Enter a shorter address on the account.',
            'vars' => array(erp_account_address_max()),
        ));
    } elseif ($same_country && $no_address) {
        foreach ($address as $field) {
            $data[$field] = trim((string) $card[$field]);
        }

        if (function_exists('erp_edoc_postcode_valid') && !erp_edoc_postcode_valid($data['postcode'], $country)) {
            $data['postcode'] = '';
        }
    }

    $tax = erp_tax_number_check($card['tax_number'], $country);
    $number_left_out = '';

    if ($empty('tax_number') && ($tax['value'] !== '')) {
        if (!$same_country || ($tax['error'] !== '')) {
            $number_left_out = lang('The contact\'s tax number was not filled in: it is not a valid number for the account\'s country. Enter the number on the account.');
        } elseif (is_array(erp_account_by_tax_number($tax['value'], 0, true))) {
            $number_left_out = lang('The contact\'s tax number was not filled in: another account already has it.');
        } else {
            $data['tax_number'] = $tax['value'];
        }
    }

    $left_out = trim($left_out . ' ' . $number_left_out);

    if ($same_country && $empty('tax_office') && ($empty('tax_number') || !erp_account_tax_number_changed($card['tax_number'], $data['tax_number']))) {
        $data['tax_office'] = trim((string) $card['tax_office']);
    }

    return $data;
}

/**
 * Contacts matching what was typed, for the account form's search box.
 *
 * Names and companies are searched in any spelling pg_name_search_where()
 * knows, those holding what was typed first, and e-mail addresses and phone numbers
 * too when $scope is 'all'; each hit says which account it is already linked to, so the form can
 * say so before the operator picks a contact that belongs to another card.
 *
 * With 'groups' the contacts $user_id may open are searched and answered as
 * with 'all', every other one as with 'names'; a phone number finds such a
 * contact too when it is the whole number, however either is written.
 *
 * @param string $query
 * @param int    $limit
 * @param string $scope    erp_contact_search_scope()
 * @param int    $user_id  whose contact groups 'groups' asks; without one no
 *                         contact is answered with its details
 * @return array  Rows: id, name, company, account_id; with 'all', and for the
 *                person's own contacts with 'groups', also email, phone, city
 */
function erp_contact_search($query, $limit = 15, $scope = 'names', $user_id = 0)
{
    $query = trim((string) $query);

    if (($query === '') || ($scope === 'none')) {
        return array();
    }

    $groups = ($scope === 'groups');
    $details = $groups || ($scope === 'all');

    $name_words = mb_substr($query, 0, 100);
    $like = escape(escape_like($name_words));
    $limit = max(1, min(50, (int) $limit));
    $names = array('c.first_name', 'c.last_name', "CONCAT(c.first_name, ' ', c.last_name)", 'c.company');

    $details_sql = $details
        ? "c.email_address LIKE '%" . $like . "%'" . pg_email_search_or_sql(array('c.email_address'), $query) . pg_phone_search_or_sql(array('c.mobile_phone', 'c.business_phone', 'c.home_phone'), $query)
        : '';
    $reach_sql = '';

    if ($groups) {
        $reach_sql = pg_contact_owner_sql((int) $user_id, 'c.id');
        $details_sql = "(" . $reach_sql . " AND (" . $details_sql . "))";
        $digits = pg_phone_search_national($query);

        // The digits in their order are asked first: taking the separators
        // out of every stored number is dear (pg_phone_search_or_sql()).
        foreach (($digits !== '') ? array('c.mobile_phone', 'c.business_phone', 'c.home_phone') : array() as $column) {
            $details_sql .= " OR (" . $column . " LIKE '%" . implode('%', str_split($digits)) . "%' AND "
                . pg_order_report_same_phone_sql(pg_sms_number_sql($column), $query) . ")";
        }
    }

    $rows = (array) db_items("SELECT c.id, c.first_name, c.last_name, c.company, c.business_country," . ($groups ? " (" . $reach_sql . ") AS in_reach," : "") . ($details ? " c.email_address, c.mobile_phone, c.business_phone, c.home_phone, c.business_city, c.business_state," : "") . "
            c.erp_account_id
        FROM contacts c
        WHERE " . implode(' OR ', array_map(function ($column) use ($name_words) {
            return pg_name_search_sql($column, $name_words);
        }, $names))
            . ($details ? " OR " . $details_sql : "") . "
        ORDER BY " . pg_name_search_first_sql($names, $name_words) . "c.last_name ASC, c.first_name ASC, c.id ASC
        LIMIT " . $limit);

    $results = array();
    $accounts = pg_contact_accounts(array_column($rows, 'id'));

    foreach ($rows as $row) {
        $open = $details && (!$groups || ((int) $row['in_reach'] === 1));

        // Without its details the row holds no e-mail address, so the name of
        // a contact that has nothing else is its number.
        if (!$open) {
            unset($row['email_address']);
        }

        $name = pg_contact_heading_name($row);

        $result = array(
            'id' => (int) $row['id'],
            'name' => ($name !== '') ? $name : ('#' . (int) $row['id']),
            'company' => trim((string) $row['company']),
            'account_id' => $accounts[(int) $row['id']]['id'] ?? 0,
        );

        if ($open) {
            $place = erp_address_from_checkout((string) $row['business_city'], (string) $row['business_state'], (string) $row['business_country']);
            $result['email'] = trim((string) $row['email_address']);
            $result['phone'] = pg_phone_search_shown($row, array('mobile_phone', 'business_phone', 'home_phone'), $query);
            $result['city'] = $place['city'];
        }

        $results[] = $result;
    }

    return $results;
}

/**
 * What a viewer may read of contacts from the ERP. Every ERP place that
 * searches, lists or reads a contact for the screen asks this.
 *
 * all    from the manager role up: names, companies, e-mail addresses and
 *        phone numbers, answered with the details
 * groups the search of a person with the user role and the contacts right
 *        (validate_contacts_access()): the contacts of the groups given to
 *        them (pg_contact_owner_sql()) as 'all', every other one as 'names'
 * names  an ERP clerk without the contacts right: names and companies,
 *        nothing else
 * none   the read-only accountant, who cannot link a contact, and anybody
 *        without the ERP right
 *
 * Asked about one contact, a contact linked to an account is 'all' for
 * everybody with the ERP right: it is that account's own person. Any other
 * is 'all' for who may open it and 'names' for who may not, never 'groups'.
 *
 * @param array|null $user        validate_user() row, or null for the viewer
 * @param int        $contact_id  the contact to be read, 0 for the search
 * @return string  'all', 'groups', 'names' or 'none'
 */
function erp_contact_search_scope($user = null, $contact_id = 0)
{
    if ($user === null) {
        $user = validate_user();
    }

    if ((int) $user['role'] < 3) {
        return 'all';
    }

    if (empty($user['manage_erp'])) {
        return 'none';
    }

    if (((int) $contact_id > 0) && (pg_contact_account_id($contact_id) > 0)) {
        return 'all';
    }

    if (!empty($user['manage_erp_readonly'])) {
        return 'none';
    }

    if (!validate_contacts_access($user, true)) {
        return 'names';
    }

    if ((int) $contact_id <= 0) {
        return 'groups';
    }

    return ((int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . (int) $contact_id . "' AND " . pg_contact_owner_sql((int) $user['id'], 'contacts.id')) > 0) ? 'all' : 'names';
}

/**
 * The line a changed contact link leaves on the site log and the audit
 * trail: the numbers alone, so an erased person's name is not kept here. The
 * trail's line is the day of the link (pg_contact_account_day()).
 *
 * @param int $account_id
 * @param int $before  the contact linked until now, 0 for none and for one
 *                     the account carried the number of alone
 * @param int $after   the contact linked from now on, 0 for none
 * @return void
 */
function erp_account_contact_log($account_id, $before, $after)
{
    if ((int) $before === (int) $after) {
        return;
    }

    pg_audit(((int) $after > 0) ? 'contact_link' : 'contact_unlink', 'erp_account', (int) $account_id,
        ((int) $before > 0) ? array('contact_id' => (int) $before) : array(), ((int) $after > 0) ? array('contact_id' => (int) $after) : array());

    if ((int) $before > 0) {
        log_activity(pg_log_lang(array('string' => 'contact #{var:1} was unlinked from erp account #{var:2}', 'vars' => array((int) $before, (int) $account_id))));
    }

    if ((int) $after > 0) {
        log_activity(pg_log_lang(array('string' => 'contact #{var:1} was linked to erp account #{var:2}', 'vars' => array((int) $after, (int) $account_id))));
    }
}

/**
 * The account that stands in the way of linking a contact to this one: the
 * contact's own, or one nobody can tell not to be.
 *
 * @param int $contact_id
 * @param int $account_id  0 for a new one
 * @return array|null id, title
 */
function erp_account_contact_other($contact_id, $account_id)
{
    $told = pg_contact_account($contact_id);
    $others = array_values(array_diff(($told['id'] > 0) ? array($told['id']) : $told['accounts'], array((int) $account_id)));
    $other = $others ? db_item("SELECT id, title FROM erp_accounts WHERE id = '" . $others[0] . "'") : null;

    return is_array($other) ? $other : null;
}

/**
 * Holds a contact's row until the caller's transaction ends, so two requests
 * do not both give the contact an account, and reads the account its card
 * names.
 *
 * @param int $contact_id
 * @return int|null  0 for none; null when the contact is gone or the wait ran
 *                   out (erp_db_error()), the caller expected to roll back
 */
function erp_account_contact_lock($contact_id)
{
    if (!erp_lock_rows('contacts', array((int) $contact_id))) {
        return null;
    }

    // A locking read again: a plain one inside a longer transaction would
    // answer as the card was when that transaction began.
    $card = db_item("SELECT erp_account_id FROM contacts WHERE id = '" . (int) $contact_id . "' FOR UPDATE");

    return is_array($card) ? (int) $card['erp_account_id'] : null;
}

/**
 * Why erp_account_contact_lock() answered null: the database's reason, else
 * that there is no such contact. Asked before the rollback.
 *
 * @return string  plain text
 */
function erp_account_contact_lock_error()
{
    $error = erp_db_error();

    return ($error !== '') ? $error : lang('The contact could not be found.');
}

/**
 * The contact's side of the link: the contact names the account, and whoever
 * else named it lets go. Runs inside the caller's transaction.
 *
 * @param int $account_id
 * @param int $contact_id  0 for none
 * @return bool  false with the reason in erp_db_error()
 */
function erp_account_card_write($account_id, $contact_id)
{
    // By their ids: an update that looks for the account's number locks the
    // place in the index where the next account's number goes, and two
    // accounts opened at one moment would wait for each other.
    $others = array_map('intval', array_column((array) db_items("SELECT id FROM contacts WHERE erp_account_id = '" . (int) $account_id . "' AND id <> '" . (int) $contact_id . "'"), 'id'));

    if (!empty($others) && (erp_query("UPDATE contacts SET erp_account_id = 0 WHERE id IN (" . implode(',', $others) . ")") === false)) {
        return false;
    }

    return ((int) $contact_id <= 0)
        || (erp_query("UPDATE contacts SET erp_account_id = '" . (int) $account_id . "' WHERE id = '" . (int) $contact_id . "'") !== false);
}

/**
 * Writes the account on the card of its contact, where the day of the number
 * said the account is theirs and the card was silent. Asked again with the
 * contact's row held. A failure rolls the caller's transaction back too.
 *
 * @param int $contact_id
 * @param int $account_id
 * @return bool
 */
function erp_account_card_repair($contact_id, $account_id)
{
    if (!erp_tx_begin()) {
        // Taken, so the next write of this request does not answer with it.
        erp_tx_error();

        return false;
    }

    if ((erp_account_contact_lock($contact_id) !== null) && (pg_contact_account_id($contact_id) === (int) $account_id)
        && erp_account_card_write($account_id, $contact_id) && erp_tx_commit()) {
        return true;
    }

    erp_db_error();
    erp_tx_rollback();

    return false;
}

/**
 * Point an account at a contact, or at none.
 *
 * One contact, one account: a contact already linked to another card is
 * refused, because two ledgers for one customer is the mistake the link
 * exists to prevent. An account of whoever had the contact's number before is
 * no obstacle (pg_contact_account()). Both sides are written, the account's contact_id and the
 * contact's erp_account_id, in one transaction with the contact's row held -
 * and a contact that used to point at this account is let go. A refusal rolls
 * the caller's transaction back too.
 *
 * @param int $account_id
 * @param int $contact_id  0 to unlink
 * @return array ['success' => bool, 'error' => string]
 */
function erp_account_link_contact($account_id, $contact_id)
{
    $account_id = (int) $account_id;
    $contact_id = (int) $contact_id;

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    $fail = function ($error) {
        erp_tx_rollback();

        return array('success' => false, 'error' => ((string) $error !== '') ? (string) $error : lang('The contact could not be linked to the account.'));
    };

    $account = ($account_id > 0) ? erp_account($account_id) : null;

    if (!is_array($account)) {
        return $fail(lang('The account could not be found.'));
    }

    $before = (int) ($account['contact_id'] ?? 0);

    if ($contact_id > 0) {
        $card = erp_account_contact_lock($contact_id);

        if ($card === null) {
            return $fail(erp_account_contact_lock_error());
        }

        // The number alone was no link: this is the day of it.
        $before = (($before === $contact_id) && ($card !== $account_id)) ? 0 : $before;

        $other = erp_account_contact_other($contact_id, $account_id);

        if (is_array($other)) {
            return $fail(lang(array('string' => 'This contact is already linked to the account "{var:1}". Unlink it there first.', 'vars' => $other['title'])));
        }
    }

    if ((erp_query("UPDATE erp_accounts SET contact_id = '" . $contact_id . "', updated_at = '" . time() . "' WHERE id = '" . $account_id . "'") === false)
        || !erp_account_card_write($account_id, $contact_id)
        || !erp_tx_commit()) {
        return $fail(erp_db_error());
    }

    erp_account_contact_log($account_id, $before, $contact_id);

    return array('success' => true, 'error' => '');
}

/**
 * Saves a new account and links it to its contact, or neither: the form's and
 * the API's way of making one. Without a contact it is erp_account_save()
 * alone.
 *
 * @param array $data  Fields for erp_account_save()
 * @return array ['success' => bool, 'id' => int, 'error' => string,
 *               'field' => 'contact_id' when the link is what failed, else '']
 */
function erp_account_save_linked($data)
{
    $contact_id = (int) ($data['contact_id'] ?? 0);

    if ($contact_id <= 0) {
        return erp_account_save($data) + array('field' => '');
    }

    $fail = function ($error, $field = '') {
        erp_tx_rollback();

        return array('success' => false, 'id' => 0, 'error' => ((string) $error !== '') ? (string) $error : lang('The contact could not be linked to the account.'), 'field' => $field);
    };

    if (!erp_tx_begin()) {
        return array('success' => false, 'id' => 0, 'error' => erp_tx_error(), 'field' => '');
    }

    // The contact's row first, the account after it, as every writer of the
    // link takes them.
    if (erp_account_contact_lock($contact_id) === null) {
        return $fail(erp_account_contact_lock_error(), 'contact_id');
    }

    $saved = erp_account_save($data);

    if (!$saved['success']) {
        return $fail($saved['error']);
    }

    $linked = erp_account_link_contact((int) $saved['id'], $contact_id);

    if (!$linked['success']) {
        return $fail($linked['error'], 'contact_id');
    }

    return erp_tx_commit() ? ($saved + array('field' => '')) : $fail(erp_db_error());
}

/**
 * The query for contacts that have placed an order but have no account yet,
 * shared by the list's count and the button that opens the accounts so the
 * two never disagree. An open cart (status incomplete) is not an order: a
 * visitor who only filled a cart gets no account.
 *
 * @param string $select  What to select, e.g. 'COUNT(DISTINCT orders.contact_id)'
 * @return string
 */
function erp_accounts_unlinked_contacts_sql($select)
{
    return "SELECT " . $select . "
        FROM orders
        INNER JOIN contacts ON contacts.id = orders.contact_id
        LEFT JOIN erp_accounts ON erp_accounts.contact_id = orders.contact_id" . pg_contact_account_earlier_sql('erp_accounts.id') . "
        WHERE orders.contact_id > 0 AND orders.status <> 'incomplete' AND erp_accounts.id IS NULL" . pg_contact_since_sql('orders', null);
}

/**
 * Give every contact that has ordered something an account.
 *
 * A shop switching the module on has a customer list already and no appetite
 * for typing it again. Only contacts with an order are taken: a newsletter
 * signup is not a ledger account, and creating one for every address in the
 * book would bury the real ones.
 *
 * Orders whose contact row is gone are not candidates: there is no card to
 * read. A contact that exists but names nobody (no name, no company) is
 * counted as skipped, so the screen can say why the button still shows it.
 * One whose address is longer than an account holds is named instead, as its
 * account has to be opened by hand.
 *
 * @param int $created_by
 * @return array ['created' => int, 'skipped' => int, 'long_address' => string[]]
 */
function erp_accounts_sync_contacts($created_by = 0)
{
    $rows = (array) db_items(erp_accounts_unlinked_contacts_sql('DISTINCT orders.contact_id'));

    $created = 0;
    $long_address = array();

    foreach ($rows as $row) {
        if (erp_account_for_contact((int) $row['contact_id'], $created_by, null, $name) > 0) {
            $created++;
        } elseif ($name !== '') {
            $long_address[] = $name;
        }
    }

    return array('created' => $created, 'skipped' => count($rows) - $created - count($long_address), 'long_address' => $long_address);
}

/**
 * Copy the account onto an invoice as it reads right now.
 *
 * The card is edited afterwards - a company renames itself, moves, changes
 * its tax office - and a document that reads the card live starts saying
 * something it never said. The copy is taken when the document is issued;
 * a draft copies it too, so the editor shows what will be printed, and copies
 * it again on issue. Address, district and postcode are kept apart (4.64):
 * the templates print them on their own lines and the e-document providers
 * ask for them as separate fields, so folding them into one line only had
 * to be undone again by everyone who read it.
 *
 * Runs inside the caller's transaction and never opens one.
 *
 * @param int $invoice_id
 * @param int $account_id
 * @return bool  false when the account is missing or the write failed
 */
function erp_invoice_snapshot_account($invoice_id, $account_id)
{
    $account = erp_account((int) $account_id);

    if (!is_array($account)) {
        return false;
    }

    // The two 4.64 columns are written only where they exist: code lands on a
    // site before its upgrade runs, and a snapshot that skips them is still a
    // usable snapshot.
    $locality = '';

    if (waf_table_has_column('erp_invoices', 'account_district')) {
        $locality = "
            account_district = '" . escape(mb_substr((string) ($account['district'] ?? ''), 0, 100)) . "',
            account_postcode = '" . escape(mb_substr((string) ($account['postcode'] ?? ''), 0, 20)) . "',";
    }

    return (erp_query("UPDATE erp_invoices SET
            account_title = '" . escape(mb_substr((string) $account['title'], 0, 255)) . "',
            account_tax_number = '" . escape(mb_substr((string) $account['tax_number'], 0, 32)) . "',
            account_tax_office = '" . escape(mb_substr((string) $account['tax_office'], 0, 100)) . "',
            account_address = '" . escape(mb_substr(trim((string) ($account['address'] ?? '')), 0, 255)) . "'," . $locality . "
            account_city = '" . escape(mb_substr((string) $account['city'], 0, 100)) . "',
            " . (waf_table_has_column('erp_invoices', 'account_state') ? "account_state = '" . escape(mb_substr((string) ($account['state'] ?? ''), 0, 100)) . "'," : '') . "
            account_country_code = '" . escape(substr((string) $account['country_code'], 0, 2)) . "',
            account_email = '" . escape(mb_substr((string) $account['email'], 0, 255)) . "'
        WHERE id = '" . (int) $invoice_id . "'") !== false);
}
