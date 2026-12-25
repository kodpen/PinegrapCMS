<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds pinegrap/includes/geo/country_states.php, the states, provinces and
 * prefectures of every country whose postal addresses require one. No country
 * is picked here: the source says which ones require it ("require" holds S in
 * its Java file, the one includes/geo/address_order.php is built from) and
 * lists them (its text file, whose own "require" is older). Read by pinegrap/includes/fn/country_states.php.
 *
 * Usage:  php tools/build_country_states.php <countryinfo.txt> <RegionDataConstants.java>
 * Needs:  PHP only, and testdata/countryinfo.txt and common/src/main/java/com/
 *         google/i18n/addressinput/common/RegionDataConstants.java of
 *         github.com/google/libaddressinput at the commit
 *         PG_COUNTRY_STATES_COMMIT.
 * Prints: the countries written, and those that require a state the source
 *         has no list for.
 * Exit:   0 when the file was written; 1 when the source is missing.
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

require_once(__DIR__ . '/build_address_order.php');

const PG_COUNTRY_STATES_COMMIT = '81eb9628382b07d371d8ea0b11badf7de3857fd5';
const PG_COUNTRY_STATES_COMMIT_DAY = '2026-05-15';
const PG_COUNTRY_STATES_READ = '2026-12-24';

// Vietnam's list is left out: its provinces were merged on 2025-07-01 and the
// source still has the ones before, so a buyer would have to pick one that is
// gone.
const PG_COUNTRY_STATES_OUTDATED = array('VN');

// Provinces the source's list lacks, so that every address finds its own: five
// of Indonesia's 38, by ISO 3166-2:ID (pycountry 26.2.16) and the government's
// indonesiabaik.id, "Daftar 38 Provinsi di Indonesia".
const PG_COUNTRY_STATES_MISSING = array(
    'ID' => array('Kalimantan Utara', 'Papua Barat Daya', 'Papua Pegunungan', 'Papua Selatan', 'Papua Tengah'),
);

// Entries of a country's list that are countries of their own in the software's
// countries table (TW, HK, MO).
const PG_COUNTRY_STATES_COUNTRIES = array('CN' => array('台湾', '香港', '澳门'));

// Names of today where the source keeps an older or misspelt one; the code stays
// the source's. Each was read on PG_COUNTRY_STATES_READ in:
// MX the constitution, article 43 (diputados.gob.mx, CPEUM.pdf);
// TW the Ministry of the Interior on the change of 2014-12-25 (moi.gov.tw).
const PG_COUNTRY_STATES_NAMES = array(
    'MX' => array('D.F.' => 'Ciudad de México', 'SLP' => 'San Luis Potosí', 'SIN' => 'Sinaloa'),
    'TW' => array('桃園縣' => '桃園市 (Taoyuan City)'),
);

/**
 * The countries of the source: code => its JSON object. Their states' own
 * entries (data/JP/...) are left out. Pure.
 *
 * @param string $text
 * @return array
 */
function pg_country_states_source($text)
{
    $countries = array();
    preg_match_all('#^data/([A-Z]{2})=(\{.*\})\s*$#m', $text, $found, PREG_SET_ORDER);

    foreach ($found as $line) {
        // ZZ is the source's default, no country.
        if ($line[1] !== 'ZZ') {
            $countries[$line[1]] = json_decode($line[2], true);
        }
    }

    ksort($countries);

    return $countries;
}

/**
 * A name the source writes in capitals alone, as a list shows it: "ST. KITTS"
 * is "St. Kitts". Any other name stays as it is. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_country_states_cased($name)
{
    return (mb_strtoupper($name, 'UTF-8') === $name) ? mb_convert_case($name, MB_CASE_TITLE, 'UTF-8') : $name;
}

/**
 * The states of one country: code => name. The code is the source's key, the
 * text an address of the country holds; the name is the country's own, with
 * the Latin form after it in brackets where the source gives one. Empty for a
 * country that requires no state or has no list. Pure.
 *
 * @param array $country one entry of pg_country_states_source()
 * @return array
 */
function pg_country_states_list(array $country)
{
    if ((strpos($country['require'] ?? '', 'S') === false) || !isset($country['sub_keys']) || in_array($country['key'], PG_COUNTRY_STATES_OUTDATED, true)) {
        return array();
    }

    $codes = explode('~', $country['sub_keys']);
    $names = explode('~', $country['sub_names'] ?? $country['sub_keys']);
    $latin = isset($country['sub_lnames']) ? explode('~', $country['sub_lnames']) : array_fill(0, count($codes), '');

    if ((count($names) !== count($codes)) || (count($latin) !== count($codes)) || (count(array_unique($codes)) !== count($codes))) {
        throw new RuntimeException('The states of ' . $country['key'] . ' do not pair up.');
    }

    $states = array();

    foreach ($codes as $i => $code) {
        if (in_array($code, PG_COUNTRY_STATES_COUNTRIES[$country['key']] ?? array(), true)) {
            continue;
        }

        $name = pg_country_states_cased($names[$i]) . (($latin[$i] !== '') ? ' (' . pg_country_states_cased($latin[$i]) . ')' : '');
        $name = PG_COUNTRY_STATES_NAMES[$country['key']][$code] ?? $name;

        // states.code and states.name hold 50 characters.
        if (max(mb_strlen($code, 'UTF-8'), mb_strlen($name, 'UTF-8')) > 50) {
            throw new RuntimeException('Too long for the states table: ' . $name);
        }

        $states[$code] = $name;
    }

    foreach (PG_COUNTRY_STATES_MISSING[$country['key']] ?? array() as $name) {
        $states[$name] = $name;
    }

    return $states;
}

/**
 * The text of the data file. Pure.
 *
 * @param array $lists country code => pg_country_states_list()
 * @return string
 */
function pg_country_states_file(array $lists)
{
    $quote = function ($text) {
        return "'" . str_replace(array('\\', "'"), array('\\\\', "\\'"), (string) $text) . "'";
    };
    $commit = substr(PG_COUNTRY_STATES_COMMIT, 0, 12);
    $day = PG_COUNTRY_STATES_COMMIT_DAY;
    $read = PG_COUNTRY_STATES_READ;
    $file = <<<HEAD
<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The states, provinces and prefectures of every country whose postal
 * addresses require one. Read by includes/fn/country_states.php. Written by
 * tools/build_country_states.php: never edited by hand.
 *
 * Source, read on {$read}: Google's address data, as
 * github.com/google/libaddressinput carries it at commit {$commit} of
 * {$day} (RegionDataConstants.java: "require"; testdata/countryinfo.txt:
 * "sub_keys", "sub_names", "sub_lnames"). Copyright Google, licensed under CC-BY 4.0
 * (creativecommons.org/licenses/by/4.0). Changed here: only the countries
 * whose "require" holds S are kept; Vietnam is not, as the source still has
 * its provinces of before 2025-07-01; Taiwan, Hong Kong and Macau are left out
 * of China's list as countries of their own; five provinces of Indonesia are
 * added (ISO 3166-2:ID; indonesiabaik.id); the Latin form stands in brackets
 * after the name; a name written in capitals alone is written in small
 * letters; four names are today's: MX (3) by the constitution, article 43, TW
 * (1) by the Ministry of the Interior. Venezuela's Distrito Federal and Vargas
 * stay as the source has them: no official page could be opened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Country => code => name, in the source's order. The code is what an address
// of the country holds.
return array(

HEAD;

    foreach ($lists as $country => $states) {
        $file .= '    ' . $quote($country) . " => array(\n";

        foreach ($states as $code => $name) {
            $file .= '        ' . $quote($code) . ' => ' . $quote($name) . ",\n";
        }

        $file .= "    ),\n";
    }

    return $file . ");\n";
}

if (defined('PG_TEST_RUNNER')) {
    return;
}

if (!is_file($argv[1] ?? '') || !is_file($argv[2] ?? '')) {
    fwrite(STDERR, "Usage: php tools/build_country_states.php <countryinfo.txt> <RegionDataConstants.java>\n");
    exit(1);
}

$source = pg_country_states_source((string) file_get_contents($argv[1]));

foreach (pg_address_order_regions((string) file_get_contents($argv[2])) as $code => $region) {
    if ($code !== 'ZZ') {
        $source[$code] = array('key' => $code, 'require' => $region['require'] ?? '') + ($source[$code] ?? array());
    }
}
$lists = array_filter(array_map('pg_country_states_list', $source));
$unlisted = array_keys(array_filter($source, function ($country) {
    return (strpos($country['require'] ?? '', 'S') !== false) && !isset($country['sub_keys']);
}));

file_put_contents(dirname(__DIR__) . '/pinegrap/includes/geo/country_states.php', pg_country_states_file($lists));
echo count($lists) . ' countries, ' . array_sum(array_map('count', $lists)) . ' states: ' . implode(' ', array_keys($lists)) . "\n";
echo 'A state is required, the source has no list: ' . implode(' ', $unlisted) . "\n";
