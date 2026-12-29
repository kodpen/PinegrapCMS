<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words a new site starts with. The install baseline
 * (includes/install/baseline.sql) holds its language-bound values blank: the
 * texts of the config row, the names of the arrival dates, referral sources,
 * contact groups, root and customer folders, the root product group and the
 * 243 countries. These functions write them again in the language chosen on
 * the installer's Language step, each through lang(), so a language with a
 * wording file gets its own words and any other language gets English.
 *
 * Every text is an array('string' => ...) literal so tools/check_lang.php
 * sees it and asks for its Turkish. A site name typed on the screen wins
 * over the default title. State and province names are proper names and
 * are never written here; codes are kept as the baseline has them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The language-bound texts of the rows the baseline keeps, as
// table => row key => column => lang() entry. The row key is the column
// pg_install_seed_statements() names the row by: arrival dates by code
// (their ids are not fixed across sites), the others by id.
function pg_install_seed_rows()
{
    return array(
        'config' => array(
            '' => array(
                'title' => array('string' => 'My Website'),
                'meta_description' => array('string' => 'This is the default website description that is set in the Site Settings.'),
                'meta_keywords' => array('string' => 'default, keywords, from, site settings'),
                'organization_name' => array('string' => 'Our Organization'),
                'member_id_label' => array('string' => 'Member ID'),
                'opt_in_label' => array('string' => 'Send me offers'),
                'ecommerce_tax_exempt_label' => array('string' => 'Check this box if you are exempt from tax.'),
                'ecommerce_product_restriction_message' => array('string' => 'We\'re sorry. The item you have selected cannot be shipped to the destination you selected. You will need to remove the item to complete your order.'),
                'ecommerce_no_shipping_methods_message' => array('string' => 'We\'re sorry. We currently do not have a way to ship this item to the destination you requested. You will need to remove the item to complete your order.'),
                'membership_expiration_warning_email_subject' => array('string' => 'Your membership will expire on'),
                'ecommerce_custom_product_field_1_label' => array('string' => 'Inventory Location'),
            ),
        ),
        'arrival_dates' => array(
            'AT-ONCE' => array(
                'name' => array('string' => 'At Once'),
                'description' => array('string' => 'We will ship your items as soon as possible.'),
            ),
            'SDATE' => array(
                'name' => array('string' => 'Requested Arrival Date'),
                'description' => array('string' => 'Select a date if this shipment must arrive by a specific date (e.g. birthday).'),
            ),
        ),
        'referral_sources' => array(
            6 => array('name' => array('string' => 'Word of Mouth'), 'code' => array('string' => 'Referral')),
            7 => array('name' => array('string' => 'Internet Search'), 'code' => array('string' => 'Internet Search')),
            8 => array('name' => array('string' => 'Other'), 'code' => array('string' => 'Other')),
            9 => array('name' => array('string' => 'Facebook'), 'code' => array('string' => 'Facebook')),
            10 => array('name' => array('string' => 'Twitter'), 'code' => array('string' => 'Twitter')),
            11 => array('name' => array('string' => 'Email Campaign'), 'code' => array('string' => 'Email Campaign')),
            12 => array('name' => array('string' => 'Colleagues'), 'code' => array('string' => 'Colleagues')),
            13 => array('name' => array('string' => 'Linked In'), 'code' => array('string' => 'Linked In')),
        ),
        'contact_groups' => array(
            1 => array(
                'name' => array('string' => 'Registered Guests'),
                'description' => array('string' => 'Anyone who successfully registers as a guest will be added to this contact group automatically.'),
            ),
            3 => array(
                'name' => array('string' => 'Registered Members'),
                'description' => array('string' => 'Anyone who registers successfully as a member is added to this contact group automatically.'),
            ),
            4 => array(
                'name' => array('string' => 'Affiliate Application'),
                'description' => array('string' => 'Anyone who is approved as an affiliate will be added to this contact group automatically.'),
            ),
        ),
        'folder' => array(
            1 => array('folder_name' => array('string' => 'All Pages and Files')),
            284 => array('folder_name' => array('string' => 'Customers (who have placed an order)')),
        ),
        'product_groups' => array(
            31 => array(
                'name' => array('string' => 'All Product Groups'),
                'short_description' => array('string' => 'All Product Groups'),
            ),
        ),
    );
}

// Every text entry of pg_install_seed_rows(), one after another.
function pg_install_seed_texts()
{
    $texts = array();

    foreach (pg_install_seed_rows() as $rows) {
        foreach ($rows as $columns) {
            foreach ($columns as $entry) {
                $texts[] = $entry;
            }
        }
    }

    return $texts;
}

// The 243 countries of the baseline, code => lang() entry of the English name.
function pg_install_seed_country_names()
{
    return array(
        'AD' => array('string' => 'Andorra'),
        'AE' => array('string' => 'United Arab Emirates'),
        'AF' => array('string' => 'Afghanistan'),
        'AG' => array('string' => 'Antigua'),
        'AI' => array('string' => 'Anguilla'),
        'AL' => array('string' => 'Albania'),
        'AM' => array('string' => 'Armenia'),
        'AO' => array('string' => 'Angola'),
        'AQ' => array('string' => 'Antarctica'),
        'AR' => array('string' => 'Argentina'),
        'AS' => array('string' => 'American Samoa'),
        'AT' => array('string' => 'Austria'),
        'AU' => array('string' => 'Australia'),
        'AW' => array('string' => 'Aruba'),
        'AX' => array('string' => 'Aland Islands'),
        'AZ' => array('string' => 'Azerbaijan'),
        'BA' => array('string' => 'Bosnia-Herzegovina'),
        'BB' => array('string' => 'Barbados'),
        'BD' => array('string' => 'Bangladesh'),
        'BE' => array('string' => 'Belgium'),
        'BF' => array('string' => 'Burkina Faso'),
        'BG' => array('string' => 'Bulgaria'),
        'BH' => array('string' => 'Bahrain'),
        'BI' => array('string' => 'Burundi'),
        'BJ' => array('string' => 'Benin'),
        'BM' => array('string' => 'Bermuda'),
        'BN' => array('string' => 'Brunei Darussalam'),
        'BO' => array('string' => 'Bolivia'),
        'BR' => array('string' => 'Brazil'),
        'BS' => array('string' => 'Bahamas'),
        'BT' => array('string' => 'Bhutan'),
        'BV' => array('string' => 'Bouvet Island'),
        'BW' => array('string' => 'Botswana'),
        'BY' => array('string' => 'Belarus'),
        'BZ' => array('string' => 'Belize'),
        'CA' => array('string' => 'Canada'),
        'CC' => array('string' => 'Cocos Islands (CC)'),
        'CD' => array('string' => 'Congo (CD)'),
        'CF' => array('string' => 'Central African Rep'),
        'CG' => array('string' => 'Congo'),
        'CH' => array('string' => 'Switzerland'),
        'CI' => array('string' => 'Cote d\'Ivoire'),
        'CK' => array('string' => 'Cook Islands'),
        'CL' => array('string' => 'Chile'),
        'CM' => array('string' => 'Cameroon'),
        'CN' => array('string' => 'China'),
        'CO' => array('string' => 'Colombia'),
        'CR' => array('string' => 'Costa Rica'),
        'CU' => array('string' => 'Cuba'),
        'CV' => array('string' => 'Cape Verde Islands'),
        'CX' => array('string' => 'Christmas Island'),
        'CY' => array('string' => 'Cyprus'),
        'CZ' => array('string' => 'Czech Republic'),
        'DE' => array('string' => 'Germany'),
        'DJ' => array('string' => 'Djibouti'),
        'DK' => array('string' => 'Denmark'),
        'DM' => array('string' => 'Dominica'),
        'DO' => array('string' => 'Dominican Republic'),
        'DZ' => array('string' => 'Algeria'),
        'EC' => array('string' => 'Ecuador'),
        'EE' => array('string' => 'Estonia'),
        'EG' => array('string' => 'Egypt'),
        'EH' => array('string' => 'Western Sahara'),
        'ER' => array('string' => 'Eritrea'),
        'ES' => array('string' => 'Spain'),
        'ET' => array('string' => 'Ethiopia'),
        'FI' => array('string' => 'Finland'),
        'FJ' => array('string' => 'Fiji'),
        'FK' => array('string' => 'Falkland Islands'),
        'FM' => array('string' => 'Micronesia (FM)'),
        'FO' => array('string' => 'Faroe Islands'),
        'FR' => array('string' => 'France'),
        'GA' => array('string' => 'Gabon'),
        'GB' => array('string' => 'United Kingdom'),
        'GD' => array('string' => 'Grenada'),
        'GE' => array('string' => 'Georgia'),
        'GF' => array('string' => 'French Guiana'),
        'GG' => array('string' => 'Guernsey'),
        'GH' => array('string' => 'Ghana'),
        'GI' => array('string' => 'Gibraltar'),
        'GL' => array('string' => 'Greenland'),
        'GM' => array('string' => 'Gambia'),
        'GN' => array('string' => 'Guinea'),
        'GP' => array('string' => 'Guadeloupe'),
        'GQ' => array('string' => 'Equatorial Guinea'),
        'GR' => array('string' => 'Greece'),
        'GS' => array('string' => 'South Georgia (GS)'),
        'GT' => array('string' => 'Guatemala'),
        'GU' => array('string' => 'Guam'),
        'GW' => array('string' => 'Guinea-Bissau'),
        'GY' => array('string' => 'Guyana'),
        'HK' => array('string' => 'Hong Kong'),
        'HM' => array('string' => 'Heard McDonald Is. (HM)'),
        'HN' => array('string' => 'Honduras'),
        'HR' => array('string' => 'Croatia'),
        'HT' => array('string' => 'Haiti'),
        'HU' => array('string' => 'Hungary'),
        'ID' => array('string' => 'Indonesia'),
        'IE' => array('string' => 'Ireland'),
        'IL' => array('string' => 'Israel'),
        'IM' => array('string' => 'Isle of Man'),
        'IN' => array('string' => 'India'),
        'IO' => array('string' => 'British Territory (IO)'),
        'IQ' => array('string' => 'Iraq'),
        'IR' => array('string' => 'Iran'),
        'IS' => array('string' => 'Iceland'),
        'IT' => array('string' => 'Italy'),
        'JE' => array('string' => 'Jersey'),
        'JM' => array('string' => 'Jamaica'),
        'JO' => array('string' => 'Jordan'),
        'JP' => array('string' => 'Japan'),
        'KE' => array('string' => 'Kenya'),
        'KG' => array('string' => 'Kyrgyzstan'),
        'KH' => array('string' => 'Cambodia'),
        'KI' => array('string' => 'Kiribati'),
        'KM' => array('string' => 'Comoros'),
        'KN' => array('string' => 'Saint Kitts and Nevis'),
        'KP' => array('string' => 'Korea, North'),
        'KR' => array('string' => 'Korea, South'),
        'KW' => array('string' => 'Kuwait'),
        'KY' => array('string' => 'Cayman Islands'),
        'KZ' => array('string' => 'Kazakhstan'),
        'LA' => array('string' => 'Lao'),
        'LB' => array('string' => 'Lebanon'),
        'LC' => array('string' => 'Saint Lucia'),
        'LI' => array('string' => 'Liechtenstein'),
        'LK' => array('string' => 'Sri Lanka'),
        'LR' => array('string' => 'Liberia'),
        'LS' => array('string' => 'Lesotho'),
        'LT' => array('string' => 'Lithuania'),
        'LU' => array('string' => 'Luxembourg'),
        'LV' => array('string' => 'Latvia'),
        'LY' => array('string' => 'Libyan Arab Jamahiriya'),
        'MA' => array('string' => 'Morocco'),
        'MC' => array('string' => 'Monaco'),
        'MD' => array('string' => 'Moldova, Republic of'),
        'ME' => array('string' => 'Montenegro'),
        'MG' => array('string' => 'Madagascar'),
        'MH' => array('string' => 'Marshall Islands'),
        'MK' => array('string' => 'North Macedonia'),
        'ML' => array('string' => 'Mali'),
        'MM' => array('string' => 'Myanmar'),
        'MN' => array('string' => 'Mongolia'),
        'MO' => array('string' => 'Macao'),
        'MP' => array('string' => 'Northern Mariana Islands'),
        'MQ' => array('string' => 'Martinique'),
        'MR' => array('string' => 'Mauritania'),
        'MS' => array('string' => 'Montserrat'),
        'MT' => array('string' => 'Malta'),
        'MU' => array('string' => 'Mauritius'),
        'MV' => array('string' => 'Maldives'),
        'MW' => array('string' => 'Malawi'),
        'MX' => array('string' => 'Mexico'),
        'MY' => array('string' => 'Malaysia'),
        'MZ' => array('string' => 'Mozambique'),
        'NA' => array('string' => 'Namibia'),
        'NC' => array('string' => 'New Caledonia'),
        'NE' => array('string' => 'Niger'),
        'NF' => array('string' => 'Norfolk Island'),
        'NG' => array('string' => 'Nigeria'),
        'NI' => array('string' => 'Nicaragua'),
        'NL' => array('string' => 'Netherlands'),
        'NO' => array('string' => 'Norway'),
        'NP' => array('string' => 'Nepal'),
        'NR' => array('string' => 'Nauru'),
        'NU' => array('string' => 'Niue'),
        'NZ' => array('string' => 'New Zealand'),
        'OM' => array('string' => 'Oman'),
        'PA' => array('string' => 'Panama'),
        'PE' => array('string' => 'Peru'),
        'PF' => array('string' => 'French Polynesia'),
        'PG' => array('string' => 'Papua New Guinea'),
        'PH' => array('string' => 'Philippines'),
        'PK' => array('string' => 'Pakistan'),
        'PL' => array('string' => 'Poland'),
        'PM' => array('string' => 'Saint Pierre Miquelon'),
        'PN' => array('string' => 'Pitcairn'),
        'PR' => array('string' => 'Puerto Rico'),
        'PS' => array('string' => 'Palestinian Territory (PS)'),
        'PT' => array('string' => 'Portugal'),
        'PW' => array('string' => 'Palau'),
        'PY' => array('string' => 'Paraguay'),
        'QA' => array('string' => 'Qatar'),
        'RE' => array('string' => 'Reunion'),
        'RO' => array('string' => 'Romania'),
        'RS' => array('string' => 'Serbia'),
        'RU' => array('string' => 'Russian Federation'),
        'RW' => array('string' => 'Rwanda'),
        'SA' => array('string' => 'Saudi Arabia'),
        'SB' => array('string' => 'Solomon Islands'),
        'SC' => array('string' => 'Seychelles'),
        'SD' => array('string' => 'Sudan'),
        'SE' => array('string' => 'Sweden'),
        'SG' => array('string' => 'Singapore'),
        'SH' => array('string' => 'Saint Helena'),
        'SI' => array('string' => 'Slovenia'),
        'SJ' => array('string' => 'Svalbard and Jan Mayen'),
        'SK' => array('string' => 'Slovakia'),
        'SL' => array('string' => 'Sierra Leone'),
        'SM' => array('string' => 'San Marino'),
        'SN' => array('string' => 'Senegal'),
        'SO' => array('string' => 'Somalia'),
        'SR' => array('string' => 'Suriname'),
        'ST' => array('string' => 'Sao Tome and Principe'),
        'SV' => array('string' => 'El Salvador'),
        'SY' => array('string' => 'Syrian Arab Republic'),
        'SZ' => array('string' => 'Eswatini'),
        'TC' => array('string' => 'Turks and Caicos Islands'),
        'TD' => array('string' => 'Chad'),
        'TF' => array('string' => 'French Territories (TF)'),
        'TG' => array('string' => 'Togo'),
        'TH' => array('string' => 'Thailand'),
        'TJ' => array('string' => 'Tajikistan'),
        'TK' => array('string' => 'Tokelau'),
        'TL' => array('string' => 'Timor-Leste'),
        'TM' => array('string' => 'Turkmenistan'),
        'TN' => array('string' => 'Tunisia'),
        'TO' => array('string' => 'Tonga'),
        'TR' => array('string' => 'Turkey'),
        'TT' => array('string' => 'Trinidad and Tobago'),
        'TV' => array('string' => 'Tuvalu'),
        'TW' => array('string' => 'Taiwan'),
        'TZ' => array('string' => 'Tanzania'),
        'UA' => array('string' => 'Ukraine'),
        'UG' => array('string' => 'Uganda'),
        'UM' => array('string' => 'United States Minor (UM)'),
        'US' => array('string' => 'United States'),
        'UY' => array('string' => 'Uruguay'),
        'UZ' => array('string' => 'Uzbekistan'),
        'VA' => array('string' => 'Vatican City'),
        'VC' => array('string' => 'Saint Vincent (VC)'),
        'VE' => array('string' => 'Venezuela'),
        'VG' => array('string' => 'Virgin Islands, British'),
        'VI' => array('string' => 'Virgin Islands, U.S.'),
        'VN' => array('string' => 'Vietnam'),
        'VU' => array('string' => 'Vanuatu'),
        'WF' => array('string' => 'Wallis and Futuna'),
        'WS' => array('string' => 'Samoa'),
        'YE' => array('string' => 'Yemen'),
        'YT' => array('string' => 'Mayotte'),
        'ZA' => array('string' => 'South Africa'),
        'ZM' => array('string' => 'Zambia'),
        'ZW' => array('string' => 'Zimbabwe'),
    );
}

// The language a new site's words are written in: a code the config row can
// store, else English.
function pg_install_seed_language($language)
{
    $language = is_string($language) ? $language : '';

    if (function_exists('pg_software_language_codes') && in_array($language, pg_software_language_codes(), true)) {
        return $language;
    }

    return 'en';
}

// The values written into the baseline's rows, table => row key => column =>
// text, in the given language. A non-empty $site_name is the title.
function pg_install_seed_values($language, $site_name = '')
{
    $language = pg_install_seed_language($language);
    $say = function ($entry) use ($language) {
        return lang($entry + array('language' => $language));
    };

    $values = array();

    foreach (pg_install_seed_rows() as $table => $rows) {
        foreach ($rows as $key => $columns) {
            foreach ($columns as $column => $entry) {
                $values[$table][$key][$column] = $say($entry);
            }
        }
    }

    $site_name = trim((string) $site_name);

    if ($site_name !== '') {
        $values['config']['']['title'] = $site_name;
    }

    // The config row has no key: its texts sit directly under the table.
    $values['config'] = $values['config'][''];

    // The root product group's full description is its name as a paragraph.
    $values['product_groups'][31]['full_description'] = '<p>' . h($values['product_groups'][31]['name']) . '.</p>';

    foreach (pg_install_seed_country_names() as $code => $entry) {
        $values['countries'][$code] = $say($entry);
    }

    return $values;
}

// The UPDATE statements that write pg_install_seed_values() into a database
// loaded from the baseline; each row is named by its key, so a row the
// database does not hold changes nothing.
function pg_install_seed_statements($values)
{
    $keys = array(
        'arrival_dates' => 'code',
        'referral_sources' => 'id',
        'contact_groups' => 'id',
        'folder' => 'folder_id',
        'product_groups' => 'id',
    );

    $assignments = function ($columns) {
        $set = array();

        foreach ($columns as $column => $text) {
            $set[] = $column . " = '" . escape($text) . "'";
        }

        return implode(', ', $set);
    };

    $statements = array('UPDATE config SET ' . $assignments($values['config']));

    foreach ($keys as $table => $key_column) {
        foreach ($values[$table] as $key => $columns) {
            $key_sql = ($key_column === 'code') ? "'" . escape((string) $key) . "'" : (int) $key;
            $statements[] = 'UPDATE ' . $table . ' SET ' . $assignments($columns) . ' WHERE ' . $key_column . ' = ' . $key_sql;
        }
    }

    foreach ($values['countries'] as $code => $name) {
        $statements[] = "UPDATE countries SET name = '" . escape($name) . "' WHERE code = '" . escape($code) . "'";
    }

    return $statements;
}

// Writes a new site's words in the chosen language. Returns false when a
// statement fails (a failed query returns false without throwing).
function pg_install_seed_write($language, $site_name = '')
{
    foreach (pg_install_seed_statements(pg_install_seed_values($language, $site_name)) as $statement) {
        if (db($statement) === false) {
            return false;
        }
    }

    return true;
}

// The custom product fields the seed names a shelf, as numbers 1 to 4: staff
// read them, the buyer does not. Found by the seed's own text, so they are the
// same in every language. Pure.
function pg_install_seed_shelf_fields()
{
    $columns = pg_install_seed_rows()['config'][''];
    $numbers = array();

    for ($number = 1; $number <= 4; $number++) {
        $column = 'ecommerce_custom_product_field_' . $number . '_label';

        if (isset($columns[$column]) && ($columns[$column]['string'] === 'Inventory Location')) {
            $numbers[] = $number;
        }
    }

    return $numbers;
}

// Which custom product fields a new site prints on the packing slip and on
// Print Order: all but the shelf (includes/fn/product_fields_printed.php).
// Pure but for that file's text.
function pg_install_seed_fields_printed_text()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_fields_printed.php');

    $ticks = array_fill(1, 4, true);

    foreach (pg_install_seed_shelf_fields() as $number) {
        $ticks[$number] = false;
    }

    return pg_product_fields_printed_text($ticks);
}

// Store those ticks on a new site, once; ticks already stored stay. It runs
// with the last steps, when the versions have made config_text on the classic
// sample site too. A running site and a restored backup keep what they have.
function pg_install_seed_fields_printed_write()
{
    $text = pg_install_seed_fields_printed_text();

    return pg_config_text_claim(PG_PRODUCT_FIELDS_PRINTED, '', $text);
}
