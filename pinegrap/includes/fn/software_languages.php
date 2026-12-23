<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's languages: the one shipped list every place that offers,
 * accepts or stores a software language reads (Site Settings, the
 * installer and its command line, router.php), and the codes
 * config.software_language can hold.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The installer loads this file before functions.php, so INSTALL_OR_UPDATE
// opens it as well.
if (!defined('PG_FUNCTIONS_DIR') && !defined('INSTALL_OR_UPDATE')) {
    exit;
}

// Every code the ENUM of config.software_language holds, in its order
// (upgrade_2026_11_0_software_language_codes(), 11.0.281). A code here may
// be stored; only a code of pg_software_languages() is offered. A released
// migration never changes, so a further code takes a new step and a new
// line here.
function pg_software_language_codes()
{
    return array('en', 'tr', 'de', 'fr', 'es', 'it', 'pt', 'nl', 'pl', 'ru', 'uk', 'ar', 'fa', 'he', 'ja', 'ko', 'zh');
}

// The shipped list: code => its own name, its writing direction and the
// first day of its week (0 Sunday, 1 Monday). A language joins it when its
// wording ships; English needs none, its keys are the wording. 'date_format'
// and 'time_format' are the config values a new site in the language starts
// with (pg_install_region_config()), from the Unicode CLDR data: the order
// of its short date and the clock of its short time. 'day_dot'
// marks a language that writes the day before the month as an ordinal with
// a full stop and no comma before the year ("1. Dezember 2026",
// pg_date_pattern()). 'date_of' is the word a language puts between the day,
// the month's full name and the year in that order ("1 de diciembre de
// 2026", pg_date_of_word()); a language without one leaves it out.
// 'date_bare' marks a language that writes no comma in that order ("mardi 1
// décembre 2026", pg_date_bare()).
function pg_software_language_catalog()
{
    return array(
        'en' => array('name' => 'English', 'dir' => 'ltr', 'first_day' => 0, 'date_format' => 'month_day', 'time_format' => 'twelve_hours'),
        'tr' => array('name' => 'Türkçe', 'dir' => 'ltr', 'first_day' => 1, 'date_format' => 'day_month', 'time_format' => 'twenty_four_hours'),
        'de' => array('name' => 'Deutsch', 'dir' => 'ltr', 'first_day' => 1, 'date_format' => 'day_month', 'time_format' => 'twenty_four_hours', 'day_dot' => true),
        'es' => array('name' => 'Español', 'dir' => 'ltr', 'first_day' => 1, 'date_format' => 'day_month', 'time_format' => 'twenty_four_hours', 'date_of' => 'de'),
        'fr' => array('name' => 'Français', 'dir' => 'ltr', 'first_day' => 1, 'date_format' => 'day_month', 'time_format' => 'twenty_four_hours', 'date_bare' => true),
    );
}

// Yes and no as each language of the shipped list writes them, in lower case,
// => true or false: a file downloaded from a panel holds them in the language
// that panel spoke, so an importer reads them all. Written out, as reading
// every language's wording for two words takes some 80 MB. 'hayir' is what
// mb_strtolower() makes of HAYIR, 'si' a Sí typed without its accent.
function pg_yes_no_words()
{
    return array(
        'yes' => true, 'no' => false,
        'evet' => true, 'hayır' => false, 'hayir' => false,
        'ja' => true, 'nein' => false,
        'sí' => true, 'si' => true,
        'oui' => true, 'non' => false,
    );
}

// Whether $local (a includes/local folder) holds wording for $code: a
// folder of *.json shards, or a single <code>.json, as pg_lang_source()
// reads it. English always has its wording.
function pg_software_language_has_wording($code, $local)
{
    $code = (string) $code;

    if ($code === 'en') {
        return true;
    }

    if (!preg_match('/^[a-z]{2}$/', $code)) {
        return false;
    }

    $local = rtrim((string) $local, '/\\');
    $shards = glob($local . '/' . $code . '/*.json');

    return (is_array($shards) && (count($shards) > 0)) || is_file($local . '/' . $code . '.json');
}

// The offered languages, code => array('code', 'name', 'dir', 'first_day'),
// in the shipped list's order: the catalogue cut to the codes the ENUM can
// store and whose wording is on disk under $local (by default
// includes/local, read once a request).
function pg_software_languages($local = null)
{
    static $cache = null;

    $default = ($local === null);

    if ($default && ($cache !== null)) {
        return $cache;
    }

    if ($default) {
        $local = (defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)))) . '/includes/local';
    }

    $storable = pg_software_language_codes();
    $languages = array();

    foreach (pg_software_language_catalog() as $code => $language) {
        if (in_array($code, $storable, true) && pg_software_language_has_wording($code, $local)) {
            $languages[$code] = array(
                'code' => $code,
                'name' => $language['name'],
                'dir' => $language['dir'],
                'first_day' => (int) $language['first_day'],
            );
        }
    }

    if ($default) {
        $cache = $languages;
    }

    return $languages;
}

// Whether $code is an offered language (pg_software_languages()).
function pg_software_language_offered($code, $local = null)
{
    return is_string($code) && isset(pg_software_languages($local)[$code]);
}

// The first offered language of an Accept-Language header, by the order of
// its tags (weights are not read), else 'en'.
function pg_software_language_from_header($header, $local = null)
{
    foreach (explode(',', (string) $header) as $tag) {
        $code = strtolower(substr(trim($tag), 0, 2));

        if (pg_software_language_offered($code, $local)) {
            return $code;
        }
    }

    return 'en';
}

// The language of a page that reads no database (test_secure_mode.php, which
// has to answer while Secure Mode locks the site out): the config file's
// ENFORCEMENT_SOFTWARE_LANGUAGE, else its DEFAULT_SOFTWARE_LANGUAGE, when
// offered, else the browser's first offered language, as the installer
// picks one. A site keeps its language in the database (config.
// software_language) and the config file names none, so without the browser
// a Turkish site's page spoke English. Pure.
function pg_software_language_without_database($enforcement, $default, $accept_language, $local = null)
{
    foreach (array($enforcement, $default) as $code) {
        if (pg_software_language_offered($code, $local)) {
            return $code;
        }
    }

    return pg_software_language_from_header($accept_language, $local);
}

// The first day of language $code's week for a date picker, as date('w')
// counts it: 1 Monday, 0 Sunday, 6 Saturday. The shipped list's first_day;
// a site language outside it ('it', 'pt-BR', a front-end page's language)
// follows the country its region names, or the country the language is
// mostly written in, by the Unicode CLDR week data: before, every one of
// them started on Sunday, an Italian or Dutch visitor's calendar included.
function pg_software_language_first_day($code)
{
    $catalog = pg_software_language_catalog();
    $code = (string) $code;

    if (isset($catalog[$code])) {
        return (int) $catalog[$code]['first_day'];
    }

    // Countries whose week starts on Sunday or Saturday (CLDR weekData);
    // every other one starts on Monday.
    $sunday = array('AG', 'AS', 'BD', 'BR', 'BS', 'BT', 'BW', 'BZ', 'CA', 'CN', 'CO', 'DM', 'DO', 'ET', 'GT', 'GU', 'HK', 'HN', 'ID', 'IL', 'IN', 'JM', 'JP', 'KE', 'KH', 'KR', 'LA', 'MH', 'MM', 'MO', 'MT', 'MX', 'MZ', 'NI', 'NP', 'PA', 'PE', 'PH', 'PK', 'PR', 'PT', 'PY', 'SA', 'SG', 'SV', 'TH', 'TT', 'TW', 'UM', 'US', 'VE', 'VI', 'WS', 'YE', 'ZA', 'ZW');
    $saturday = array('AE', 'AF', 'BH', 'DJ', 'DZ', 'EG', 'IQ', 'IR', 'JO', 'KW', 'LY', 'OM', 'QA', 'SD', 'SY');
    // The country a language without a region is mostly written in, where
    // that country's week does not start on Monday.
    $likely = array('en' => 'US', 'pt' => 'BR', 'ja' => 'JP', 'ko' => 'KR', 'zh' => 'CN', 'he' => 'IL', 'hi' => 'IN', 'th' => 'TH', 'id' => 'ID',
        'bn' => 'BD', 'ur' => 'PK', 'fil' => 'PH', 'am' => 'ET', 'ne' => 'NP', 'my' => 'MM', 'km' => 'KH', 'lo' => 'LA', 'mt' => 'MT', 'zu' => 'ZA', 'af' => 'ZA',
        'ar' => 'EG', 'fa' => 'IR', 'ps' => 'AF');

    if (!preg_match('/^([a-z]{2,3})(?:[-_]([a-z]{2}))?$/i', $code, $parts)) {
        return 0;
    }

    $language = strtolower($parts[1]);
    $region = !empty($parts[2]) ? strtoupper($parts[2]) : (isset($likely[$language]) ? $likely[$language] : '');

    if (in_array($region, $sunday, true)) {
        return 0;
    }

    return in_array($region, $saturday, true) ? 6 : 1;
}

// The <option> list of a software language select, $selected chosen.
function pg_software_language_options_html($selected)
{
    $html = '';

    foreach (pg_software_languages() as $code => $language) {
        $html .= '<option value="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '"'
            . (($code === (string) $selected) ? ' selected' : '')
            . ' lang="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($language['name'], ENT_QUOTES, 'UTF-8') . '</option>';
    }

    return $html;
}

// The members of an ENUM column type ("enum('en','tr')", as SHOW COLUMNS
// gives it), in order; an empty list for any other type.
function pg_software_language_enum_codes($column_type)
{
    if (!preg_match('/^enum\((.*)\)$/i', trim((string) $column_type), $match)) {
        return array();
    }

    preg_match_all("/'((?:[^']|'')*)'/", $match[1], $members);

    return array_map(function ($member) {
        return str_replace("''", "'", $member);
    }, $members[1]);
}

// The option the Site Settings Software Language select starts on, null
// when it is not drawn. $row is the config row: the select is drawn
// whenever the column exists, whatever it holds. An empty stored value
// selects the language the panel runs in (pg_software_language_pick() of
// config.php's $enforcement and $default, English when none), so the next
// save stores a real code.
function pg_software_language_setting_selected($row, $enforcement, $default)
{
    if (!is_array($row) || !array_key_exists('software_language', $row)) {
        return null;
    }

    $stored = (string) $row['software_language'];

    if (($stored !== '') && ($stored !== 'undefined')) {
        return $stored;
    }

    $running = pg_software_language_pick($enforcement, '', $default);

    return ($running !== '') ? $running : 'en';
}

// What the Site Settings save does with the posted Software Language:
// 'write' a code that is offered and listed by the column's own ENUM
// ($column_codes); 'not_offered' refuses a code outside $offered;
// 'upgrade' refuses a code the column cannot hold yet (a non-strict session
// would store it as ''); 'skip' leaves the column alone when it does not
// exist or nothing was posted. An empty value is never written.
function pg_software_language_save_decision($column_exists, $posted, $offered, $column_codes)
{
    $posted = (string) $posted;

    if (!$column_exists || ($posted === '')) {
        return 'skip';
    }

    if (!in_array($posted, (array) $offered, true)) {
        return 'not_offered';
    }

    if (!in_array($posted, (array) $column_codes, true)) {
        return 'upgrade';
    }

    return 'write';
}
