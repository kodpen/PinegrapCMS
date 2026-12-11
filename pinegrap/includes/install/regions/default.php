<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in any language but Turkish: the United States
 * selected first, its states, the US dollar as base currency, the Texas
 * sales tax zone, US Central time and month-day dates with a twelve-hour
 * clock, as every such site has started so far.
 *
 * Read by pg_install_region_data() (includes/fn/install_region.php), which
 * writes it into a database loaded from includes/install/baseline.sql. A
 * name given as array('string' => ...) is English and written through
 * lang() in the site's language; codes, state names and the sample address
 * are written as they stand here. States and tax zone states are named by
 * their country's code and their own code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

return array(
    'country' => 'US',
    'transit_days' => array(
        'AF' => 95, 'AL' => 85, 'DZ' => 95, 'AD' => 75, 'AO' => 85, 'AI' => 65, 'AG' => 45, 'AR' => 95,
        'AM' => 65, 'AW' => 45, 'AU' => 75, 'AT' => 85, 'AZ' => 65, 'BS' => 45, 'BH' => 95, 'BD' => 95,
        'BB' => 45, 'BE' => 65, 'BZ' => 65, 'BJ' => 85, 'BM' => 45, 'BT' => 95, 'BO' => 85, 'BA' => 85,
        'BW' => 95, 'BR' => 95, 'BN' => 95, 'BG' => 75, 'BF' => 95, 'BI' => 95, 'BY' => 65, 'CM' => 95,
        'CA' => 35, 'CV' => 75, 'KY' => 45, 'CF' => 45, 'CL' => 85, 'CN' => 75, 'CO' => 95, 'KM' => 0,
        'CG' => 95, 'CR' => 65, 'CI' => 0, 'HR' => 85, 'CY' => 75, 'CZ' => 75, 'DK' => 65, 'DJ' => 95,
        'DM' => 65, 'DO' => 45, 'EC' => 85, 'EG' => 95, 'SV' => 65, 'ER' => 95, 'EE' => 75, 'ET' => 95,
        'FK' => 75, 'FO' => 85, 'FJ' => 75, 'FI' => 65, 'FR' => 75, 'GF' => 75, 'PF' => 75, 'GA' => 95,
        'GM' => 75, 'GE' => 65, 'DE' => 55, 'GH' => 95, 'GI' => 65, 'GR' => 95, 'GL' => 35, 'GD' => 65,
        'GP' => 75, 'GT' => 65, 'GW' => 75, 'GN' => 75, 'GY' => 75, 'HT' => 45, 'HN' => 65, 'HK' => 55,
        'HU' => 75, 'IS' => 45, 'IN' => 95, 'ID' => 85, 'IR' => 95, 'IQ' => 95, 'IE' => 65, 'IL' => 95,
        'IT' => 85, 'JM' => 45, 'JP' => 45, 'JO' => 95, 'KZ' => 65, 'KE' => 99, 'KI' => 75, 'KR' => 75,
        'KW' => 95, 'KG' => 65, 'LA' => 75, 'LV' => 75, 'LB' => 75, 'LS' => 95, 'LR' => 95, 'LY' => 95,
        'LI' => 55, 'LT' => 75, 'LU' => 55, 'MO' => 75, 'MK' => 85, 'MG' => 95, 'MW' => 95, 'MY' => 85,
        'MV' => 75, 'ML' => 95, 'MT' => 75, 'MQ' => 65, 'MR' => 75, 'MU' => 75, 'MX' => 40, 'MD' => 65,
        'MC' => 75, 'MN' => 99, 'MS' => 65, 'MA' => 75, 'MZ' => 95, 'MM' => 75, 'NA' => 85, 'NR' => 95,
        'NP' => 95, 'NL' => 65, 'NC' => 85, 'NZ' => 75, 'NI' => 65, 'NE' => 95, 'NG' => 85, 'NO' => 65,
        'OM' => 95, 'PK' => 95, 'PA' => 55, 'PG' => 95, 'PY' => 75, 'PE' => 75, 'PH' => 95, 'PN' => 75,
        'PL' => 75, 'PT' => 85, 'QA' => 85, 'RE' => 75, 'RO' => 95, 'RU' => 65, 'RW' => 95, 'ST' => 95,
        'SA' => 95, 'SN' => 95, 'SC' => 95, 'SL' => 85, 'SG' => 75, 'SK' => 75, 'SI' => 85, 'SB' => 65,
        'SO' => 95, 'ZA' => 85, 'ES' => 95, 'LK' => 95, 'SH' => 65, 'LC' => 65, 'PM' => 35, 'VC' => 65,
        'KN' => 65, 'SD' => 95, 'SR' => 85, 'SZ' => 95, 'SE' => 75, 'CH' => 55, 'SY' => 95, 'TW' => 75,
        'TJ' => 65, 'TZ' => 75, 'TH' => 75, 'TG' => 85, 'TO' => 65, 'TT' => 55, 'TN' => 95, 'TR' => 95,
        'TM' => 65, 'TC' => 55, 'TV' => 85, 'UG' => 95, 'UA' => 65, 'AE' => 95, 'GB' => 55, 'US' => 0,
        'UY' => 85, 'UZ' => 65, 'VU' => 85, 'VA' => 75, 'VE' => 85, 'VN' => 75, 'VG' => 45, 'EH' => 65,
        'YE' => 95, 'CD' => 95, 'ZM' => 95, 'ZW' => 75, 'AX' => 55, 'AS' => 55, 'AQ' => 55, 'BV' => 55,
        'IO' => 55, 'KH' => 55, 'TD' => 55, 'CX' => 55, 'CC' => 55, 'CK' => 55, 'CU' => 55, 'GQ' => 55,
        'TF' => 55, 'GU' => 55, 'HM' => 55, 'KP' => 55, 'MH' => 55, 'YT' => 55, 'FM' => 55, 'NU' => 55,
        'NF' => 55, 'MP' => 55, 'PW' => 55, 'PS' => 55, 'PR' => 55, 'WS' => 55, 'SM' => 55, 'GS' => 55,
        'SJ' => 55, 'TL' => 55, 'TK' => 55, 'UM' => 55, 'VI' => 55, 'WF' => 55, 'RS' => 85, 'ME' => 85,
    ),
    'states' => array(
        array('country' => 'US', 'code' => 'AL', 'name' => 'Alabama'),
        array('country' => 'US', 'code' => 'AK', 'name' => 'Alaska'),
        array('country' => 'US', 'code' => 'AZ', 'name' => 'Arizona'),
        array('country' => 'US', 'code' => 'AR', 'name' => 'Arkansas'),
        array('country' => 'US', 'code' => 'CA', 'name' => 'California'),
        array('country' => 'US', 'code' => 'CO', 'name' => 'Colorado'),
        array('country' => 'US', 'code' => 'CT', 'name' => 'Connecticut'),
        array('country' => 'US', 'code' => 'DE', 'name' => 'Delaware'),
        array('country' => 'US', 'code' => 'DC', 'name' => 'District of Columbia'),
        array('country' => 'US', 'code' => 'FL', 'name' => 'Florida'),
        array('country' => 'US', 'code' => 'GA', 'name' => 'Georgia'),
        array('country' => 'US', 'code' => 'HI', 'name' => 'Hawaii'),
        array('country' => 'US', 'code' => 'ID', 'name' => 'Idaho'),
        array('country' => 'US', 'code' => 'IL', 'name' => 'Illinois'),
        array('country' => 'US', 'code' => 'IN', 'name' => 'Indiana'),
        array('country' => 'US', 'code' => 'IA', 'name' => 'Iowa'),
        array('country' => 'US', 'code' => 'KS', 'name' => 'Kansas'),
        array('country' => 'US', 'code' => 'KY', 'name' => 'Kentucky'),
        array('country' => 'US', 'code' => 'LA', 'name' => 'Louisiana'),
        array('country' => 'US', 'code' => 'ME', 'name' => 'Maine'),
        array('country' => 'US', 'code' => 'MD', 'name' => 'Maryland'),
        array('country' => 'US', 'code' => 'MA', 'name' => 'Massachusetts'),
        array('country' => 'US', 'code' => 'MI', 'name' => 'Michigan'),
        array('country' => 'US', 'code' => 'MN', 'name' => 'Minnesota'),
        array('country' => 'US', 'code' => 'MS', 'name' => 'Mississippi'),
        array('country' => 'US', 'code' => 'MO', 'name' => 'Missouri'),
        array('country' => 'US', 'code' => 'MT', 'name' => 'Montana'),
        array('country' => 'US', 'code' => 'NE', 'name' => 'Nebraska'),
        array('country' => 'US', 'code' => 'NV', 'name' => 'Nevada'),
        array('country' => 'US', 'code' => 'NH', 'name' => 'New Hampshire'),
        array('country' => 'US', 'code' => 'NJ', 'name' => 'New Jersey'),
        array('country' => 'US', 'code' => 'NM', 'name' => 'New Mexico'),
        array('country' => 'US', 'code' => 'NY', 'name' => 'New York'),
        array('country' => 'US', 'code' => 'NC', 'name' => 'North Carolina'),
        array('country' => 'US', 'code' => 'ND', 'name' => 'North Dakota'),
        array('country' => 'US', 'code' => 'OH', 'name' => 'Ohio'),
        array('country' => 'US', 'code' => 'OK', 'name' => 'Oklahoma'),
        array('country' => 'US', 'code' => 'OR', 'name' => 'Oregon'),
        array('country' => 'US', 'code' => 'PA', 'name' => 'Pennsylvania'),
        array('country' => 'US', 'code' => 'RI', 'name' => 'Rhode Island'),
        array('country' => 'US', 'code' => 'SC', 'name' => 'South Carolina'),
        array('country' => 'US', 'code' => 'SD', 'name' => 'South Dakota'),
        array('country' => 'US', 'code' => 'TN', 'name' => 'Tennessee'),
        array('country' => 'US', 'code' => 'TX', 'name' => 'Texas'),
        array('country' => 'US', 'code' => 'UT', 'name' => 'Utah'),
        array('country' => 'US', 'code' => 'VT', 'name' => 'Vermont'),
        array('country' => 'US', 'code' => 'VA', 'name' => 'Virginia'),
        array('country' => 'US', 'code' => 'WA', 'name' => 'Washington'),
        array('country' => 'US', 'code' => 'WV', 'name' => 'West Virginia'),
        array('country' => 'US', 'code' => 'WI', 'name' => 'Wisconsin'),
        array('country' => 'US', 'code' => 'WY', 'name' => 'Wyoming'),
        array('country' => 'US', 'code' => 'AE', 'name' => 'AE'),
        array('country' => 'US', 'code' => 'AA', 'name' => 'AA'),
        array('country' => 'US', 'code' => 'AP', 'name' => 'AP'),
        array('country' => 'US', 'code' => 'GU', 'name' => 'Guam'),
        array('country' => 'US', 'code' => 'AS', 'name' => 'American Samoa'),
        array('country' => 'US', 'code' => 'FM', 'name' => 'Fed. ST Micronesia'),
        array('country' => 'US', 'code' => 'MH', 'name' => 'Marshall Islands'),
        array('country' => 'US', 'code' => 'MP', 'name' => 'Northern Ariana Is'),
        array('country' => 'US', 'code' => 'PW', 'name' => 'Palau'),
        array('country' => 'US', 'code' => 'PR', 'name' => 'Puerto Rico'),
        array('country' => 'US', 'code' => 'VI', 'name' => 'Virgin Islands (US)'),
    ),
    'currencies' => array(
        array('code' => 'USD', 'name' => array('string' => 'US Dollar'), 'symbol' => '$', 'exchange_rate' => '1.00000', 'base' => 1),
        array('code' => 'GBP', 'name' => array('string' => 'British pound'), 'symbol' => '&pound;', 'exchange_rate' => '0.75510', 'base' => 0),
        array('code' => 'CAD', 'name' => array('string' => 'Canadian dollar'), 'symbol' => '$', 'exchange_rate' => '1.28690', 'base' => 0),
        array('code' => 'EUR', 'name' => array('string' => 'Euro'), 'symbol' => '&euro;', 'exchange_rate' => '0.86030', 'base' => 0),
        array('code' => 'JPY', 'name' => array('string' => 'Japanese yen'), 'symbol' => '&yen;', 'exchange_rate' => '114.12400', 'base' => 0),
        array('code' => 'AUD', 'name' => array('string' => 'Australian dollar'), 'symbol' => '$', 'exchange_rate' => '1.30340', 'base' => 0),
    ),
    'tax_zones' => array(
        array(
            'name' => array('string' => 'Texas Sales Tax'),
            'tax_rate' => '8.250',
            'countries' => array('US'),
            'states' => array(
                'US' => array(
                    'TX',
                ),
            ),
        ),
    ),
    'config' => array(
        'timezone' => 'US/Central',
        'date_format' => 'month_day',
        'time_format' => 'twelve_hours',
        'organization_address_1' => '1234 Any Street',
        'organization_city' => 'Anytown',
        'organization_state' => 'Any State',
        'organization_zip_code' => '99999',
        'organization_country' => 'USA',
        'ecommerce_tax_exempt' => 1,
    ),
);
