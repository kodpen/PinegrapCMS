<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds pinegrap/includes/geo/address_order.php, the countries whose postal
 * addresses or full names stand in another order than the software's own one
 * (person, company, street, postcode, town, state). No country is picked
 * here: every entry of the source is compared, and each one whose order of
 * fields differs is written, but for one that only sets the company above the
 * person. Read by pinegrap/includes/fn/address_order.php.
 *
 * Usage:  php tools/build_address_order.php <folder>
 * Needs:  PHP only. The folder holds the three sources, each unpacked:
 *   RegionDataConstants.java   github.com/google/libaddressinput, at the commit
 *                              PG_ADDRESS_ORDER_COMMIT, common/src/main/java/
 *                              com/google/i18n/addressinput/common/
 *   cldr-person-names-full/    npm package of the version PG_ADDRESS_ORDER_CLDR
 *   cldr-core/                 npm package of the same version
 * Exit:   0 when the file was written; 1 when a source is missing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

const PG_ADDRESS_ORDER_COMMIT = '81eb9628382b07d371d8ea0b11badf7de3857fd5';
const PG_ADDRESS_ORDER_COMMIT_DAY = '2026-05-15';
const PG_ADDRESS_ORDER_CLDR = '49.1.0';
const PG_ADDRESS_ORDER_READ = '2026-12-24';

/**
 * The regions of the Java source: code => its JSON object. Pure.
 *
 * @param string $java
 * @return array
 */
function pg_address_order_regions($java)
{
    $regions = array();
    $text = '"(?:[^"\\\\]|\\\\.)*"';
    preg_match_all('/map\.put\(\s*"([A-Z]{2})"\s*,\s*((?:' . $text . '\s*\+?\s*)+)\)/', $java, $found, PREG_SET_ORDER);

    foreach ($found as $put) {
        preg_match_all('/' . $text . '/', $put[2], $pieces);
        $regions[$put[1]] = json_decode(implode('', array_map('json_decode', $pieces[0])), true);
    }

    return $regions;
}

/**
 * A format of the source with what the software has no field for taken out: a
 * sorting code, the landmark lines, and the words of a country's own name or
 * code ("JERSEY", "CH-"), which the address's last line says. A sign ("〒")
 * stays. Pure.
 *
 * @param string $format %N name, %O company, %A street, %D district, %C town,
 *                       %S state, %Z postcode, %n a new line
 * @return string
 */
function pg_address_order_format($format)
{
    $lines = array();

    foreach (explode('%n', preg_replace('/ ?%[XTFL]/', '', $format)) as $line) {
        $parts = preg_split('/(%[A-Z])/', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        $last = count($parts) - 1;

        foreach ($parts as $i => $part) {
            // The even parts are the text between the fields.
            if (($i % 2 === 0) && preg_match('/\p{L}/u', $part)) {
                $parts[$i] = (($i === 0) || ($i === $last)) ? '' : ' ';
            }
        }

        $lines[] = implode('', $parts);
    }

    return implode('%n', array_filter($lines, 'strlen'));
}

/**
 * A country's format with the town and the state the way the software's boxes
 * mean them: the source labels the field S of Romania ("Municipality/city/
 * town") and Latvia ("Parish/town") as the town and C as what holds it. A
 * county on a line of its own goes on the town's: Latvia's post writes the
 * postcode beside the town ("RIGA, LV-1073") when no municipality is given. As
 * upu.int, addressingUnit/rouEn.pdf and lvaEn.pdf, read on 2026-12-25. Pure.
 *
 * @param array  $region one entry of pg_address_order_regions()
 * @param string $format
 * @return string
 */
function pg_address_order_town($region, $format)
{
    foreach ($region['label_overrides'] ?? array() as $label) {
        if (($label['field'] === 'S') && (($label['lang'] ?? 'en') === 'en') && preg_match('/\btown\b/i', $label['label'])) {
            return str_replace('%C%n%S', '%C, %S', strtr($format, array('%S' => '%C', '%C' => '%S')));
        }
    }

    return $format;
}

/**
 * Whether a format's fields stand in the software's own order. The company
 * above the person is no difference of order: nobody misreads such an
 * address, so a country that differs in that alone (France, the Netherlands,
 * Sweden) keeps the software's writing. One that differs in more takes its
 * whole format, the company's line too. Pure.
 *
 * @param string $format pg_address_order_format()
 * @return bool
 */
function pg_address_order_is_own($format)
{
    preg_match_all('/%([NOADZCS])/', str_replace('%O%n%N', '%N%n%O', $format), $found);
    $sorted = $found[1];
    usort($sorted, function ($a, $b) {
        return strpos('NOAZDCS', $a) - strpos('NOAZDCS', $b);
    });

    return $sorted === $found[1];
}

/**
 * The format with the fields the country does not name, so that nothing the
 * customer typed is left out: the town between the street and the state, the
 * state beside the town and the district on the street's side of the town,
 * from small to large or from large to small as the country writes. A
 * country writes from large to small when the person stands under the
 * street. Pure.
 *
 * @param string $format pg_address_order_format()
 * @return string
 */
function pg_address_order_whole($format)
{
    $large_first = strpos($format, '%N') > strpos($format, '%A');
    $has = function ($field) use (&$format) {
        return strpos($format, $field) !== false;
    };

    if (!$has('%C')) {
        if ($has('%S')) {
            // The town is set apart as the state is from the street.
            $format = preg_replace($large_first ? '/%S(.*?)%A/' : '/%A(.*?)%S/', $large_first ? '%S$1%C$1%A' : '%A$1%C$1%S', $format);
        } else {
            $format = str_replace('%A', $large_first ? '%C%n%A' : '%A%n%C', $format);
        }
    }

    if (!$has('%S')) {
        $format = str_replace('%C', $large_first ? '%S%n%C' : '%C, %S', $format);
    }

    if (!$has('%D')) {
        $format = str_replace('%C', $large_first ? '%C%D' : '%D %C', $format);
    }

    if (!$has('%Z')) {
        $format = $large_first ? '%Z%n' . $format : $format . '%n%Z';
    }

    return $format;
}

/**
 * The PCRE scripts of a script's ISO 15924 code. Pure.
 *
 * @param string $script
 * @return string joined by "|"
 */
function pg_address_order_script($script)
{
    $names = array(
        'Jpan' => 'Han|Hiragana|Katakana', 'Kore' => 'Hangul|Han', 'Hans' => 'Han', 'Hant' => 'Han',
        'Thai' => 'Thai', 'Khmr' => 'Khmer', 'Sinh' => 'Sinhala', 'Taml' => 'Tamil', 'Telu' => 'Telugu',
        'Latn' => 'Latin', 'Cyrl' => 'Cyrillic', 'Arab' => 'Arabic', 'Armn' => 'Armenian',
    );

    if (!isset($names[$script])) {
        throw new RuntimeException('No PCRE name for the script ' . $script . ': add it to pg_address_order_script().');
    }

    return $names[$script];
}

/**
 * The countries of the regions whose addresses stand in an order of their
 * own. Pure.
 *
 * @param array    $regions   pg_address_order_regions()
 * @param callable $script_of a language of the source => its ISO 15924 script
 * @return array code => format, or array(PCRE scripts of the country's own
 *               letters, format in them, format in Latin letters or '' for
 *               the software's own order)
 */
function pg_address_order_countries(array $regions, $script_of)
{
    $countries = array();
    ksort($regions);

    foreach ($regions as $code => $region) {
        // ZZ is the source's default, in the software's own order.
        if (($code === 'ZZ') || empty($region['fmt'])) {
            continue;
        }

        $formats = array();

        foreach (array($region['fmt'], $region['lfmt'] ?? $region['fmt']) as $format) {
            $format = pg_address_order_town($region, pg_address_order_format($format));
            $formats[] = pg_address_order_is_own($format) ? '' : pg_address_order_whole($format);
        }

        if ($formats === array('', '')) {
            continue;
        }

        $countries[$code] = ($formats[0] === $formats[1]) ? $formats[0]
            : array(pg_address_order_script($script_of($region['lang'])), $formats[0], $formats[1]);
    }

    return $countries;
}

/**
 * Whose names stand with the family name first: a language does when its own
 * locale lists it so. Pure.
 *
 * @param array $surname_first language => its locale's surnameFirst list
 * @param array $likely        likelySubtags ("und-JP" => "ja-Jpan-JP")
 * @return array scripts => PCRE scripts, joined by "|", whose likely language
 *               does, wherever the person lives; countries => code => the PCRE
 *               script of its main language, where the letters alone do not say it
 */
function pg_address_order_names(array $surname_first, array $likely)
{
    $scripts = array();
    $countries = array();
    $does = function ($language) use ($surname_first) {
        return in_array($language, $surname_first[$language] ?? array(), true);
    };

    // A language's everyday script alone, and only where that script's likely
    // language is it again: Latin letters do not make a name Hungarian.
    foreach (array_filter(array_keys($surname_first), $does) as $language) {
        $script = explode('-', $likely[$language] ?? '-')[1];

        if (strpos($likely['und-' . $script] ?? '', $language . '-') === 0) {
            $scripts = array_merge($scripts, explode('|', pg_address_order_script($script)));
        }
    }

    $scripts = array_values(array_unique($scripts));
    sort($scripts);

    foreach ($likely as $from => $to) {
        list($language, $script) = explode('-', $to);

        if (preg_match('/^und-([A-Z]{2})$/', $from, $country) && $does($language)) {
            $names = explode('|', pg_address_order_script($script));

            if (array_diff($names, $scripts)) {
                $countries[$country[1]] = implode('|', $names);
            }
        }
    }

    ksort($countries);

    return array('scripts' => implode('|', $scripts), 'countries' => $countries);
}

/**
 * The text of the data file. Pure.
 *
 * @param array $countries pg_address_order_countries()
 * @param array $names     pg_address_order_names()
 * @return string
 */
function pg_address_order_file(array $countries, array $names)
{
    $quote = function ($value) {
        return is_array($value) ? 'array(' . implode(', ', array_map(function ($item) {
            return var_export($item, true);
        }, $value)) . ')' : var_export($value, true);
    };
    $rows = function (array $list) use ($quote) {
        $text = '';

        foreach ($list as $code => $value) {
            $text .= '        ' . var_export($code, true) . ' => ' . $quote($value) . ",\n";
        }

        return $text;
    };

    return '<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The countries whose postal addresses or full names stand in another order
 * than the software\'s own one (person, company, street, postcode, town,
 * state). Read by includes/fn/address_order.php; a country that is not here
 * keeps the software\'s own writing, one that differs only in the company
 * standing above the person among them. Written by tools/build_address_order.php:
 * never edited by hand.
 *
 * Sources, read on ' . PG_ADDRESS_ORDER_READ . ':
 * - addresses: Google\'s address data, as github.com/google/libaddressinput
 *   carries it at commit ' . substr(PG_ADDRESS_ORDER_COMMIT, 0, 12) . ' of ' . PG_ADDRESS_ORDER_COMMIT_DAY . '
 *   (RegionDataConstants.java, "fmt" and "lfmt"). Copyright Google, licensed
 *   under CC-BY 4.0 (creativecommons.org/licenses/by/4.0). Changed here: only
 *   the countries of another order are kept, the words of a country\'s own name
 *   or code and the fields the software does not have are taken out, and the
 *   fields a country does not name are set beside their neighbours;
 * - names: Unicode CLDR ' . PG_ADDRESS_ORDER_CLDR . ' (npm cldr-person-names-full, "surnameFirst"
 *   of each language\'s own locale; cldr-core, likelySubtags.json). Copyright
 *   1991-2026 Unicode, Inc., Unicode License v3 (unicode.org/license.txt).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined(\'PG_FUNCTIONS_DIR\')) {
    exit;
}

return array(
    // %N person, %O company, %A street lines, %D district, %C town, %S state,
    // %Z postcode, %n a new line. An array: the PCRE scripts of the country\'s
    // own letters, the format in them, the format in Latin letters (\'\' for the
    // software\'s own order).
    \'addresses\' => array(
' . $rows($countries) . '    ),
    // A name in one of these scripts has the family name first in every country.
    \'family_first_scripts\' => ' . var_export($names['scripts'], true) . ',
    // Country => the script in which its names do as well.
    \'family_first_countries\' => array(
' . $rows($names['countries']) . '    ),
);
';
}

if (isset($argv[0]) && (realpath((string) $argv[0]) === __FILE__)) {
    $folder = rtrim((string) ($argv[1] ?? ''), '/');
    $java = is_file($folder . '/RegionDataConstants.java') ? (string) file_get_contents($folder . '/RegionDataConstants.java') : '';
    $core = json_decode((string) @file_get_contents($folder . '/cldr-core/supplemental/likelySubtags.json'), true);
    $locales = glob($folder . '/cldr-person-names-full/main/*/personNames.json');

    if (($java === '') || !is_array($core) || !$locales) {
        fwrite(STDERR, "The folder must hold RegionDataConstants.java, cldr-person-names-full/ and cldr-core/.\n");
        exit(1);
    }

    $surname_first = array();

    foreach ($locales as $file) {
        $locale = basename(dirname($file));

        if (strpos($locale, '-') === false) {
            $names = json_decode((string) file_get_contents($file), true);
            $surname_first[$locale] = $names['main'][$locale]['personNames']['surnameFirst'] ?? array();
        }
    }

    $likely = $core['supplemental']['likelySubtags'];
    $countries = pg_address_order_countries(pg_address_order_regions($java), function ($language) use ($likely) {
        $parts = explode('-', $language);

        return (strlen($parts[1] ?? '') === 4) ? $parts[1] : explode('-', $likely[$language])[1];
    });
    $target = dirname(__DIR__) . '/pinegrap/includes/geo/address_order.php';
    file_put_contents($target, pg_address_order_file($countries, pg_address_order_names($surname_first, $likely)));
    echo count($countries) . " countries written.\n";
}
