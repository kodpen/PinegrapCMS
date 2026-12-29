<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The states, provinces and prefectures of the countries whose addresses
 * require one (includes/geo/country_states.php, country_states_more.php), and the lists of the states
 * table as the address forms show them. A state of a country that writes in
 * letters of its own is named in both: "東京都 (Tokyo)".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The shipped lists: country => code => name.
 *
 * @return array
 */
function pg_country_state_lists()
{
    static $lists = null;

    if ($lists === null) {
        $lists = (include PG_FUNCTIONS_DIR . '/includes/geo/country_states.php') + (include PG_FUNCTIONS_DIR . '/includes/geo/country_states_more.php');
    }

    return $lists;
}

/**
 * The shipped states of a country, as a region file lists its own.
 *
 * @param string $country ISO code
 * @return array rows of country, code, name; empty for a country whose
 *               addresses require none
 */
function pg_country_states($country)
{
    $lists = pg_country_state_lists();
    $states = array();

    foreach ($lists[$country] ?? array() as $code => $name) {
        $states[] = array('country' => (string) $country, 'code' => (string) $code, 'name' => $name);
    }

    return $states;
}

/**
 * The two names of a state named in two scripts ("東京都 (Tokyo)"): its own
 * and the Latin one. Brackets after a name in Latin letters ("Virgin Islands
 * (US)") are part of that name. Pure.
 *
 * @param mixed $name
 * @return array empty for a state of one name
 */
function pg_state_name_parts($name)
{
    return preg_match('/^([^A-Za-z]+) \((.+)\)$/uD', (string) $name, $found) ? array($found[1], $found[2]) : array();
}

/**
 * Whether a text names a state: its whole name or either of its two, case,
 * accents and outer spacing ignored. The twin in the browser is pick() of
 * pg_sa_state_script() and of pg_addr_suggest_script(), and state_option() of
 * frontend.src.js. Pure.
 *
 * @param mixed $name states.name
 * @param mixed $text
 * @return bool
 */
function pg_state_name_is($name, $text)
{
    $fold = function ($value) {
        // An accented letter as an entity starts with its plain one (&atilde;),
        // which needs no intl extension; HTML 5 has no name for Ș and Ț.
        $value = strtr(trim((string) $value), array('İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ș' => 's', 'ș' => 's', 'Ț' => 't', 'ț' => 't'));
        $value = preg_replace('/&([A-Za-z])(?:acute|grave|circ|uml|tilde|cedil|caron|breve|ring|macr|ogon|dblac);/', '$1', htmlentities($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return mb_strtolower($value, 'UTF-8');
    };

    return in_array($fold($text), array_map($fold, array_merge(array($name), pg_state_name_parts($name))), true);
}

/**
 * Whether a text is a state's code or one of its names. Pure.
 *
 * @param array $state rows of states: code, name
 * @param mixed $text
 * @return bool
 */
function pg_state_is($state, $text)
{
    return pg_state_name_is($state['code'], $text) || pg_state_name_is($state['name'], $text);
}

/**
 * The code of the state a text names among a country's, as an address keeps
 * it: taxes and shipping zones compare codes. Pure.
 *
 * @param array $states rows of states: code, name
 * @param mixed $text
 * @return string|null the text itself where the country has no states, null
 *                     when it names none of them
 */
function pg_state_code_among(array $states, $text)
{
    foreach ($states as $state) {
        if (pg_state_is($state, $text)) {
            return (string) $state['code'];
        }
    }

    return $states ? null : (string) $text;
}

/**
 * The state as an address in Latin letters writes it: the Latin name of a
 * state kept in the country's own letters ("Tokyo" for 東京都) when the street,
 * district and town hold none of those letters; else the state as given. Pure.
 *
 * @param string $country ISO code
 * @param string $state   the state as the address holds it
 * @param string $rest    the address's street, district and town
 * @param string $scripts PCRE script names of the country's own letters
 * @return string
 */
function pg_state_in_script($country, $state, $rest, $scripts)
{
    if ((trim($rest) === '') || !pg_address_has_script($state, $scripts) || pg_address_has_script($rest, $scripts)) {
        return $state;
    }

    foreach (pg_country_states($country) as $row) {
        $parts = pg_state_name_parts($row['name']);

        if ($parts && in_array($state, array($row['code'], $parts[0]), true)) {
            return $parts[1];
        }
    }

    return $state;
}

/**
 * States in the order a reader looks them up in. A state named in two scripts
 * goes by its Latin name, but on a page in Chinese, Japanese or Korean, where
 * such states keep the order they were listed in: that is the country's
 * customary one (Japan's runs from north to south), and a character has no
 * alphabet. Pure but for the language's collator.
 *
 * @param array  $rows     rows of id, name and whatever else
 * @param string $language the page's language
 * @return array
 */
function pg_state_rows_sorted(array $rows, $language)
{
    $own = in_array(strtolower(substr((string) $language, 0, 2)), array('ja', 'ko', 'zh'), true);
    $keyed = array();

    foreach ($rows as $row) {
        $parts = pg_state_name_parts($row['name']);
        $keyed[] = array($parts && $own, $parts ? $parts[1] : (string) $row['name'], (int) $row['id'], $row);
    }

    usort($keyed, function ($a, $b) {
        if ($a[0] !== $b[0]) {
            return $a[0] ? -1 : 1;
        }

        $compare = $a[0] ? 0 : pg_geo_label_compare($a[1], $b[1]);

        return ($compare !== 0) ? $compare : ($a[2] - $b[2]);
    });

    return array_column($keyed, 3);
}

/**
 * Every state of the site, in the order of the page's language, for the pick
 * lists of the address forms.
 *
 * @return array rows of id, name, code, country_code
 */
function pg_state_rows()
{
    $language = function_exists('pg_page_language') ? pg_page_language() : lang(array('info' => ''));

    return pg_state_rows_sorted((array) db_items("SELECT states.id, states.name, states.code, countries.code AS country_code
        FROM states INNER JOIN countries ON countries.id = states.country_id"), (string) $language);
}
