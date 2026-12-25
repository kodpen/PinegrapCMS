<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the installer's first step knows about the countries: their names in
 * a language and in that language's order, and what a new site starts with in
 * each (its currency, its time zone, its tax and sample shipping), read from
 * the same regions pg_install_region_write() writes (install_region.php). A
 * country that gets a region file therefore reads right here by itself.
 *
 * The page holds all of it as data (pg_install_country_page()), so the line
 * under the select follows it without asking the server; pg_install.js fills
 * the same sentences with the browser's time zone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/install_region.php';

// A name as it is ordered where PHP has no intl: lower case, a marked letter
// as its base letter, and in Turkish ç, ğ, ı, ö, ş, ü as letters of their own
// (ı before i, the others after their base letter). Pure.
function pg_install_country_sort_key($name, $language)
{
    $name = (string) $name;

    if ($language === 'tr') {
        $name = strtr($name, array(
            'Ç' => "c\x7f", 'ç' => "c\x7f", 'Ğ' => "g\x7f", 'ğ' => "g\x7f", 'I' => "h\x7f", 'ı' => "h\x7f", 'İ' => 'i',
            'Ö' => "o\x7f", 'ö' => "o\x7f", 'Ş' => "s\x7f", 'ş' => "s\x7f", 'Ü' => "u\x7f", 'ü' => "u\x7f",
        ));
    }

    return strtolower(strtr($name, array(
        'À' => 'a', 'Á' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a', 'Å' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'Ç' => 'c', 'ç' => 'c', 'È' => 'e', 'É' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'Ì' => 'i', 'Í' => 'i', 'Î' => 'i', 'Ï' => 'i', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'İ' => 'i', 'ı' => 'i',
        'Ñ' => 'n', 'ñ' => 'n', 'Ò' => 'o', 'Ó' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'Ù' => 'u', 'Ú' => 'u', 'Û' => 'u', 'Ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'ß' => 'ss',
    )));
}

// Names by country code in the order of the given language, which need not be
// the one the screen is in. $collate false orders without intl. Pure.
function pg_install_country_order($names, $language, $collate = true)
{
    $collator = ($collate && class_exists('Collator')) ? new Collator((string) $language) : null;

    uksort($names, function ($a, $b) use ($names, $language, $collator) {
        $order = ($collator !== null)
            ? (int) $collator->compare($names[$a], $names[$b])
            : strcmp(pg_install_country_sort_key($names[$a], $language), pg_install_country_sort_key($names[$b], $language));

        return ($order !== 0) ? $order : strcmp($a, $b);
    });

    return $names;
}

// The countries' names in a language, code => name, in its order. A language
// file is read a shard at a time and only these names are kept: lang() would
// hold the whole file of every offered language, some 20 MB each.
function pg_install_country_names($language)
{
    $names = array();

    foreach (pg_install_seed_country_names() as $code => $name) {
        $names[$code] = $name['string'];
    }

    $wanted = array_flip($names);
    $source = pg_lang_source($language);
    $files = ($source === null) ? array() : (is_dir($source) ? glob($source . '/*.json') : array($source));

    foreach ((is_array($files) ? $files : array()) as $file) {
        $words = json_decode((string) @file_get_contents($file), true);

        if (!is_array($words)) {
            continue;
        }

        foreach (array_intersect_key($words, $wanted) as $english => $wording) {
            $names[$wanted[$english]] = (string) $wording;
        }

        unset($words);
    }

    return pg_install_country_order($names, $language);
}

// The tax a region starts its own country with: array('rate' => '20.000',
// 'where' => 'country', 'state' => ''). 'where' is the whole country, 'most'
// or 'part' of its states (Spanish VAT is not asked in the Canary Islands), or
// one 'state', which 'state' names, or 'states' when they have rates of their
// own (Canada), 'rate' being the first one's; null when no zone covers any of
// it. Pure.
function pg_install_country_tax($region)
{
    $country = $region['country'];
    $states = array();

    foreach ($region['states'] as $state) {
        if ($state['country'] === $country) {
            $states[$state['code']] = $state['name'];
        }
    }

    $partial = null;

    foreach ($region['tax_zones'] as $zone) {
        if (!in_array($country, $zone['countries'], true) || ((float) $zone['tax_rate'] <= 0)) {
            continue;
        }

        $covered = isset($zone['states'][$country]) ? $zone['states'][$country] : array();

        if ((count($covered) === 0) || (count(array_diff(array_keys($states), $covered)) === 0)) {
            return array('rate' => (string) $zone['tax_rate'], 'where' => 'country', 'state' => '');
        }

        if ($partial !== null) {
            if ((float) $partial['rate'] !== (float) $zone['tax_rate']) {
                $partial = array('where' => 'states', 'state' => '') + $partial;
            }

            continue;
        }

        if (count($covered) === 1) {
            $code = reset($covered);
            $partial = array('rate' => (string) $zone['tax_rate'], 'where' => 'state', 'state' => isset($states[$code]) ? $states[$code] : (string) $code);
        } else {
            $partial = array('rate' => (string) $zone['tax_rate'], 'where' => (count($covered) * 2 > count($states)) ? 'most' : 'part', 'state' => '');
        }
    }

    return $partial;
}

// How many of a region's sample shipping methods serve its own country. Pure.
function pg_install_country_shipping($region)
{
    $count = 0;

    foreach ($region['shipping_methods'] as $method) {
        foreach ($method['zones'] as $key) {
            if (isset($region['zones'][$key]) && in_array($region['country'], $region['zones'][$key]['countries'], true)) {
                $count++;
                break;
            }
        }
    }

    return $count;
}

// A stored rate as the language writes a share: "20.000" is "20%", "%20" in
// Turkish, "8,25 %" in German.
function pg_install_country_rate($rate)
{
    $rate = rtrim(rtrim(number_format((float) $rate, 3, '.', ''), '0'), '.');
    $point = strpos($rate, '.');

    return lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number($rate, ($point === false) ? 0 : strlen($rate) - $point - 1))));
}

// What a site starts with, with "{currency}" and "{place}" left to be filled:
// the tax and the shipping it has are named, those it has not are said to be
// set up later. $tax is pg_install_country_tax()'s answer, $shipping the
// number of sample methods. The tax has the name of $country, an ISO code,
// where it is not VAT (pg_country_tax_name_text()), else $word, the region
// file's own ("DPH"), else VAT.
function pg_install_country_sentence($tax, $shipping, $country = '', $word = '')
{
    $parts = array('{currency}', lang(array('string' => '{var:1} time', 'vars' => array('{place}'))));

    if ($tax !== null) {
        $rate = pg_install_country_rate($tax['rate']);
        $name = pg_country_tax_name_text($country);
        $name = ($name === '') ? (string) $word : $name;

        if ($tax['where'] === 'states') {
            $parts[] = lang('the sales taxes of each province');
        } elseif ($tax['where'] === 'state') {
            $parts[] = lang(array('string' => '{var:1} sales tax in {var:2}', 'vars' => array($rate, $tax['state'])));
        } elseif ($name !== '') {
            $parts[] = ($tax['where'] === 'most')
                ? lang(array('string' => '{var:1} {var:2} in most of the country', 'vars' => array($rate, $name)))
                : (($tax['where'] === 'part') ? lang(array('string' => '{var:1} {var:2} in part of the country', 'vars' => array($rate, $name))) : $rate . ' ' . $name);
        } elseif ($tax['where'] === 'most') {
            $parts[] = lang(array('string' => '{var:1} VAT in most of the country', 'vars' => array($rate)));
        } elseif ($tax['where'] === 'part') {
            $parts[] = lang(array('string' => '{var:1} VAT in part of the country', 'vars' => array($rate)));
        } else {
            $parts[] = lang(array('string' => '{var:1} VAT', 'vars' => array($rate)));
        }
    }

    if ($shipping > 0) {
        $parts[] = ($shipping === 1) ? lang('a sample shipping method') : lang('sample shipping methods');
    }

    $last = array_pop($parts);
    $sentence = lang(array('string' => 'Starts with {var:1}.', 'vars' => array(lang(array('string' => '{var:1} and {var:2}', 'vars' => array(implode(', ', $parts), $last))))));

    if (($tax === null) && ($shipping === 0)) {
        return $sentence . ' ' . lang('Taxes and shipping are set up after installation.');
    }

    if ($tax === null) {
        return $sentence . ' ' . lang('Taxes are set up after installation.');
    }

    return $sentence . (($shipping === 0) ? ' ' . lang('Shipping is set up after installation.') : '');
}

// What a site starts with in every country: 'sentences' is the list of the
// different sentences, 'currencies' code => name, 'countries' code =>
// array(currency, time zone, number of its sentence).
function pg_install_country_starts()
{
    $data = pg_install_countries_data();
    $starts = array('sentences' => array(pg_install_country_sentence(null, 0)), 'currencies' => array(), 'countries' => array());

    foreach ($data['countries'] as $country => $row) {
        list($currency, $timezone) = $row;
        $name = $data['currencies'][$currency]['name'];
        $sentence = 0;

        // A country with a file starts with what the file holds.
        if (pg_install_region_name($country) !== '') {
            $region = pg_install_region_data(pg_install_region_name($country));

            foreach ($region['currencies'] as $row) {
                if (!empty($row['base'])) {
                    $currency = $row['code'];
                    $name = $row['name'];
                }
            }

            $timezone = $region['config']['timezone'];
            $starts['sentences'][] = pg_install_country_sentence(pg_install_country_tax($region), pg_install_country_shipping($region), $country, isset($region['config']['erp_tax_name']) ? $region['config']['erp_tax_name'] : '');
            $sentence = count($starts['sentences']) - 1;
            unset($region);
        }

        $starts['currencies'][$currency] = lang($name);
        $starts['countries'][$country] = array($currency, pg_install_region_timezone($timezone, ''), $sentence);
    }

    return $starts;
}

// The place a time zone is named by when nothing better is known: the last
// part of its name ("America/Argentina/Buenos_Aires" is "Buenos Aires"), the
// whole name of one without a place ("UTC", "Etc/GMT+3"). Pure.
function pg_install_timezone_place($timezone)
{
    $timezone = (string) $timezone;
    $slash = strrpos($timezone, '/');

    if (($slash === false) || (strpos($timezone, 'Etc/') === 0)) {
        return $timezone;
    }

    return str_replace('_', ' ', substr($timezone, $slash + 1));
}

// A time zone by its place in the language ("Europe/Zurich" is "Zürih" in
// Turkish) where PHP has intl, else by pg_install_timezone_place().
function pg_install_timezone_name($timezone, $language)
{
    static $formatters = array();

    $language = (string) $language;

    if (!isset($formatters[$language])) {
        $formatter = class_exists('IntlDateFormatter') ? new IntlDateFormatter($language, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, 'VVV') : null;

        // UTC has no place: what is written for it stands for "unknown".
        $formatters[$language] = array($formatter, ($formatter !== null) ? (string) $formatter->format(0) : '');
    }

    list($formatter, $unknown) = $formatters[$language];

    // PHP takes names intl does not know ("localtime" on some systems): intl
    // answers false for them, and newer PHP versions throw.
    try {
        $place = (($formatter !== null) && ($formatter->setTimeZone((string) $timezone) !== false)) ? (string) $formatter->format(0) : '';
    } catch (Throwable $exception) {
        $place = '';
    }

    if (($place !== '') && ($place !== $unknown)) {
        return $place;
    }

    return pg_install_timezone_place($timezone);
}

// The time zones a site can be given, name => its place in the language.
// Every name this PHP takes for a site is in it, the old ones too
// (Europe/Kiev), so a browser's zone that is not here is one the
// installation would not take either.
function pg_install_timezone_places($language)
{
    $legacy = pg_timezone_legacy_names();
    $places = array();

    foreach (array_merge(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), array_keys($legacy), array_values($legacy)) as $name) {
        // The system's own list holds files that are no zones (leapseconds).
        if (isset($places[$name]) || (pg_timezone_canonical($name) === '')) {
            continue;
        }

        $timezone = pg_install_region_timezone($name, '');

        if (($timezone === 'UTC') && !in_array($name, array('UTC', 'Etc/UTC'), true)) {
            continue;
        }

        $places[$name] = pg_install_timezone_name($timezone, $language);
    }

    return $places;
}

// One country's line, its currency and time zone filled in. A time zone the
// site would not take gives the country's own, as pg_install_region_write()
// does. $starts is pg_install_country_starts(), $places
// pg_install_timezone_places(). Pure.
function pg_install_country_line($starts, $places, $country, $timezone = '')
{
    if (!isset($starts['countries'][$country])) {
        return '';
    }

    list($currency, $own, $sentence) = $starts['countries'][$country];

    $timezone = (is_string($timezone) && isset($places[$timezone])) ? $timezone : $own;

    return strtr($starts['sentences'][$sentence], array(
        '{currency}' => $starts['currencies'][$currency],
        '{place}' => isset($places[$timezone]) ? $places[$timezone] : pg_install_timezone_place($timezone),
    ));
}

// Why a posted country is refused, '' when it is not. $posted is the form's
// value, null for a request without the field (the command line), which takes
// the language's home country. Only a new site from the baseline is asked:
// $asked is false for a backup and the classic sample site.
function pg_install_country_refusal($posted, $asked)
{
    if (!$asked || ($posted === null) || (pg_install_country_code($posted) !== '')) {
        return '';
    }

    return lang('Please choose a country from the list.');
}

// Everything the first step holds about the countries. $languages is code =>
// name, $chosen the language chosen, $accept_language the browser's header,
// $posted the country of a form that comes back ('' for none). 'chosen' says
// the person changed the select, so another language leaves it.
function pg_install_country_page($languages, $chosen, $accept_language, $posted = '')
{
    $names = array();
    $suggested = array();

    foreach (array_keys($languages) as $language) {
        $names[$language] = array();

        // Pairs, as a script reads an object's keys in an order of its own.
        foreach (pg_install_country_names((string) $language) as $code => $name) {
            $names[$language][] = array($code, $name);
        }

        $suggested[$language] = pg_install_country_suggest((string) $language, $accept_language);
    }

    $chosen = isset($names[$chosen]) ? $chosen : (string) key($names);
    $country = pg_install_country_code($posted);

    return pg_install_country_starts() + array(
        'names' => $names,
        'suggested' => $suggested,
        'language' => $chosen,
        'country' => ($country !== '') ? $country : $suggested[$chosen],
        'chosen' => ($country !== '') && ($country !== $suggested[$chosen]),
        'places' => pg_install_timezone_places((string) lang(array('info' => ''))),
    );
}
