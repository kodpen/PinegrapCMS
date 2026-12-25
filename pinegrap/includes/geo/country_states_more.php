<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counties and emirates of countries whose addresses the address data
 * (includes/geo/country_states.php) has no list for, but whose carriers or
 * tax papers name them. Read by pg_country_states() beside that file, in the
 * same form: a country is added here, no code changes. Kept by hand.
 *
 * Sources, read on 2026-12-25:
 * - RO: ISO 3166-2:RO, codes and names, as the package pycountry 26.2.16
 *   (iso-codes) lists them: 41 counties and Bucharest.
 * - AE: the seven emirates of ISO 3166-2:AE (the same package); their Arabic
 *   and English names are the government portal's, u.ae, "The seven emirates"
 *   in both languages. An address there names the emirate in full and prints a
 *   state's code, so the code is the English name.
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
    'AE' => array(
        'Abu Dhabi' => 'أبوظبي (Abu Dhabi)',
        'Dubai' => 'دبي (Dubai)',
        'Sharjah' => 'الشارقة (Sharjah)',
        'Ajman' => 'عجمان (Ajman)',
        'Umm Al Quwain' => 'أم القيوين (Umm Al Quwain)',
        'Ras Al Khaimah' => 'رأس الخيمة (Ras Al Khaimah)',
        'Fujairah' => 'الفجيرة (Fujairah)',
    ),
    'RO' => array(
        'AB' => 'Alba',
        'AG' => 'Argeș',
        'AR' => 'Arad',
        'B' => 'București',
        'BC' => 'Bacău',
        'BH' => 'Bihor',
        'BN' => 'Bistrița-Năsăud',
        'BR' => 'Brăila',
        'BT' => 'Botoșani',
        'BV' => 'Brașov',
        'BZ' => 'Buzău',
        'CJ' => 'Cluj',
        'CL' => 'Călărași',
        'CS' => 'Caraș-Severin',
        'CT' => 'Constanța',
        'CV' => 'Covasna',
        'DB' => 'Dâmbovița',
        'DJ' => 'Dolj',
        'GJ' => 'Gorj',
        'GL' => 'Galați',
        'GR' => 'Giurgiu',
        'HD' => 'Hunedoara',
        'HR' => 'Harghita',
        'IF' => 'Ilfov',
        'IL' => 'Ialomița',
        'IS' => 'Iași',
        'MH' => 'Mehedinți',
        'MM' => 'Maramureș',
        'MS' => 'Mureș',
        'NT' => 'Neamț',
        'OT' => 'Olt',
        'PH' => 'Prahova',
        'SB' => 'Sibiu',
        'SJ' => 'Sălaj',
        'SM' => 'Satu Mare',
        'SV' => 'Suceava',
        'TL' => 'Tulcea',
        'TM' => 'Timiș',
        'TR' => 'Teleorman',
        'VL' => 'Vâlcea',
        'VN' => 'Vrancea',
        'VS' => 'Vaslui',
    ),
);
