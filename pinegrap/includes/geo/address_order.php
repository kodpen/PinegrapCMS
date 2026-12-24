<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The countries whose postal addresses or full names stand in another order
 * than the software's own one (person, company, street, postcode, town,
 * state). Read by includes/fn/address_order.php; a country that is not here
 * keeps the software's own writing, one that differs only in the company
 * standing above the person among them. Written by tools/build_address_order.php:
 * never edited by hand.
 *
 * Sources, read on 2026-12-24:
 * - addresses: Google's address data, as github.com/google/libaddressinput
 *   carries it at commit 81eb9628382b of 2026-05-15
 *   (RegionDataConstants.java, "fmt" and "lfmt"). Copyright Google, licensed
 *   under CC-BY 4.0 (creativecommons.org/licenses/by/4.0). Changed here: only
 *   the countries of another order are kept, the words of a country's own name
 *   or code and the fields the software does not have are taken out, and the
 *   fields a country does not name are set beside their neighbours;
 * - names: Unicode CLDR 49.1.0 (npm cldr-person-names-full, "surnameFirst"
 *   of each language's own locale; cldr-core, likelySubtags.json). Copyright
 *   1991-2026 Unicode, Inc., Unicode License v3 (unicode.org/license.txt).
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
    // %N person, %O company, %A street lines, %D district, %C town, %S state,
    // %Z postcode, %n a new line. An array: the PCRE scripts of the country's
    // own letters, the format in them, the format in Latin letters ('' for the
    // software's own order).
    'addresses' => array(
        'AC' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'AF' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'AI' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'AS' => '%N%n%O%n%A%n%D %C %S %Z',
        'AU' => '%O%n%N%n%A%n%D %C %S %Z',
        'BB' => '%N%n%O%n%A%n%D %C, %S %Z',
        'BD' => '%N%n%O%n%A%n%D %C, %S - %Z',
        'BH' => '%N%n%O%n%A%n%D %C, %S %Z',
        'BM' => '%N%n%O%n%A%n%D %C, %S %Z',
        'BN' => '%N%n%O%n%A%n%D %C, %S %Z',
        'BR' => '%O%n%N%n%A%n%D%n%C-%S%n%Z',
        'BT' => '%N%n%O%n%A%n%D %C, %S %Z',
        'CA' => '%N%n%O%n%A%n%D %C %S %Z',
        'CC' => '%O%n%N%n%A%n%D %C %S %Z',
        'CN' => array('Han', '%Z%n%S%C%D%n%A%n%O%n%N', '%N%n%O%n%A%n%D%n%C%n%S, %Z'),
        'CO' => '%N%n%O%n%A%n%D%n%C, %S, %Z',
        'CR' => '%N%n%O%n%A%n%S, %D %C%n%Z',
        'CU' => '%N%n%O%n%A%n%D %C %S%n%Z',
        'CX' => '%O%n%N%n%A%n%D %C %S %Z',
        'EG' => '%N%n%O%n%A%n%D %C%n%S%n%Z',
        'FK' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'FM' => '%N%n%O%n%A%n%D %C %S %Z',
        'GB' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'GG' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'GN' => '%N%n%O%n%Z %A %D %C, %S',
        'GS' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'GU' => '%N%n%O%n%A%n%D %C, %S %Z',
        'HK' => array('Han', '%Z%n%S%n%C%D%n%A%n%O%n%N', ''),
        'HM' => '%O%n%N%n%A%n%D %C %S %Z',
        'HN' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'HU' => '%N%n%O%n%D %C, %S%n%A%n%Z',
        'ID' => '%N%n%O%n%A%n%D %C%n%S %Z',
        'IE' => '%N%n%O%n%A%n%D%n%C%n%S%n%Z',
        'IL' => '%N%n%O%n%A%n%D %C, %S %Z',
        'IM' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'IN' => '%N%n%O%n%A%n%D %C %Z%n%S',
        'IO' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'IQ' => '%O%n%N%n%A%n%D %C, %S%n%Z',
        'IR' => '%O%n%N%n%S%n%C, %D%n%A%n%Z',
        'JE' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'JO' => '%N%n%O%n%A%n%D %C, %S %Z',
        'JP' => array('Han|Hiragana|Katakana', '〒%Z%n%S%n%C%D%n%A%n%O%n%N', '%N%n%O%n%A, %D %C, %S%n%Z'),
        'KE' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'KH' => '%N%n%O%n%A%n%D %C, %S %Z',
        'KI' => '%N%n%O%n%A%n%S%n%D %C%n%Z',
        'KP' => array('Hangul|Han', '%Z%n%S%n%C%D%n%A%n%O%n%N', '%N%n%O%n%A%n%D %C%n%S, %Z'),
        'KR' => array('Hangul|Han', '%S %C%D%n%A%n%O%n%N%n%Z', '%N%n%O%n%A%n%D%n%C%n%S%n%Z'),
        'KY' => '%N%n%O%n%A%n%D %C%n%S %Z',
        'KZ' => '%Z%n%S%n%C%D%n%A%n%O%n%N',
        'LB' => '%N%n%O%n%A%n%D %C, %S %Z',
        'LK' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'LS' => '%N%n%O%n%A%n%D %C, %S %Z',
        'LV' => '%N%n%O%n%A%n%S%n%D %C, %Z',
        'MH' => '%N%n%O%n%A%n%D %C %S %Z',
        'MM' => '%N%n%O%n%A%n%D %C, %S, %Z',
        'MN' => '%N%n%O%n%A%n%D %C%n%S %Z',
        'MO' => array('Han', '%Z%n%S%n%C%D%n%A%n%O%n%N', ''),
        'MP' => '%N%n%O%n%A%n%D %C %S %Z',
        'MT' => '%N%n%O%n%A%n%D %C, %S %Z',
        'MV' => '%N%n%O%n%A%n%D %C, %S %Z',
        'MX' => '%N%n%O%n%A%n%D%n%Z %C, %S',
        'MY' => '%N%n%O%n%A%n%D%n%Z %C%n%S',
        'NA' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'NF' => '%O%n%N%n%A%n%D %C %S %Z',
        'NG' => '%N%n%O%n%A%n%D%n%C %Z%n%S',
        'NP' => '%N%n%O%n%A%n%D %C, %S %Z',
        'NZ' => '%N%n%O%n%A%n%D%n%C, %S %Z',
        'PE' => '%N%n%O%n%A%n%D %C %Z%n%S',
        'PG' => '%N%n%O%n%A%n%D %C %Z %S',
        'PH' => '%N%n%O%n%A%n%D, %C%n%Z %S',
        'PK' => '%N%n%O%n%A%n%D%n%C, %S-%Z',
        'PN' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'PR' => '%N%n%O%n%A%n%D %C, %S %Z',
        'PW' => '%N%n%O%n%A%n%D %C %S %Z',
        'RO' => '%N%n%O%n%A%n%Z %S %D %C',
        'RU' => '%N%n%O%n%A%n%D %C%n%S%n%Z',
        'SA' => '%N%n%O%n%A%n%D %C, %S %Z',
        'SD' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'SH' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'SO' => '%N%n%O%n%A%n%D %C, %S %Z',
        'SZ' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'TA' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'TC' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'TH' => array('Thai', '%N%n%O%n%A%n%D %C%n%S %Z', '%N%n%O%n%A%n%D, %C%n%S %Z'),
        'TT' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'TW' => array('Han', '%Z%n%S%C%D%n%A%n%O%n%N', '%N%n%O%n%A%n%D %C, %S %Z'),
        'UA' => '%N%n%O%n%A%n%D %C%n%S%n%Z',
        'UM' => '%N%n%O%n%A%n%D %C %S %Z',
        'US' => '%N%n%O%n%A%n%D %C, %S %Z',
        'VC' => '%N%n%O%n%A%n%D %C, %S %Z',
        'VE' => '%N%n%O%n%A%n%D %C %Z, %S',
        'VG' => '%N%n%O%n%A%n%D %C, %S%n%Z',
        'VI' => '%N%n%O%n%A%n%D %C %S %Z',
        'VN' => '%N%n%O%n%A%n%D %C%n%S %Z',
        'ZA' => '%N%n%O%n%A%n%D%n%C, %S%n%Z',
    ),
    // A name in one of these scripts has the family name first in every country.
    'family_first_scripts' => 'Han|Hangul|Hiragana|Katakana|Khmer|Sinhala|Tamil|Telugu',
    // Country => the script in which its names do as well.
    'family_first_countries' => array(
        'HU' => 'Latin',
        'MN' => 'Cyrillic',
        'VN' => 'Latin',
    ),
);
