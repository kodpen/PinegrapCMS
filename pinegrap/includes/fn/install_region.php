<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region a new site starts with. The install baseline
 * (includes/install/baseline.sql) holds no states, currencies, tax zones,
 * shipping zones, shipping methods or excluded transit dates and leaves the countries' default and transit days, the time zone, the
 * date and time format, the sample address and the tax exempt box blank.
 * These functions write them again by the site's country: from the country's
 * own data file (includes/install/regions/<region>.php) when there is one,
 * else from a region built for it (pg_install_region_build()) with its
 * currency and time zone (includes/install/countries.php) and no tax zone,
 * shipping zone or shipping method. The date order and the clock are the
 * language's, not the country's: a language of the shipped list brings its
 * own; only English takes its date order from the country
 * (pg_install_region_config()).
 *
 * A name a region file gives as array('string' => ...) is English and is
 * written through lang() in the site's language; codes, state names and the
 * sample address are written as the file has them. A database that already
 * holds states, currencies, tax zones, zones or shipping methods is never
 * written to, so a running site keeps its rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The country a site in this language starts in when nobody named one: the
// language's home country, the United States for a language without one here.
// Pure.
function pg_install_country_for_language($language)
{
    $home = array('tr' => 'TR', 'de' => 'DE', 'es' => 'ES', 'fr' => 'FR', 'en' => 'US');

    return (is_string($language) && isset($home[$language])) ? $home[$language] : 'US';
}

// A country's code as the countries table writes it ("de" is DE), or '' for
// one the table does not hold: a code that never was, a country that is no
// longer one (AN, YU), a region of the world. $codes is the table's codes;
// null reads those of the words step (pg_install_seed_country_names()).
function pg_install_country_code($country, $codes = null)
{
    if (!is_string($country) || !preg_match('/^[A-Za-z]{2}$/D', trim($country))) {
        return '';
    }

    if ($codes === null) {
        require_once PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php';
        $codes = array_keys(pg_install_seed_country_names());
    }

    $country = strtoupper(trim($country));

    return in_array($country, $codes, true) ? $country : '';
}

// The country the installer suggests: the region part of the browser's first
// language (de-AT gives AT, zh-Hant-TW gives TW), else the home country of
// the chosen language. The first language is the one with the highest weight,
// the earlier of two alike; "*", a weight of 0 and what is no language tag are
// passed over. A region that is no country of the table (419, Latin America)
// counts as none. Only the header's first 1,000 bytes are read: a browser
// sends some fifty, and the first language stands in front.
function pg_install_country_suggest($language, $accept_language)
{
    $first = '';
    $highest = 0.0;
    $header = is_string($accept_language) ? $accept_language : '';

    // The entry the limit falls into is dropped, never read by half.
    if (strlen($header) > 1000) {
        $header = substr($header, 0, 1000);
        $header = substr($header, 0, (int) strrpos($header, ','));
    }

    foreach (explode(',', $header) as $entry) {
        if (!preg_match('/^\s*([a-z]{2,3}(?:-[a-z0-9]{1,8})*)\s*(?:;\s*q\s*=\s*([01](?:\.\d{0,3})?)\s*)?$/iD', $entry, $part)) {
            continue;
        }

        $weight = isset($part[2]) ? min(1.0, (float) $part[2]) : 1.0;

        if ($weight > $highest) {
            $highest = $weight;
            $first = $part[1];
        }
    }

    // Language, up to three extended languages, script, then the region; what
    // follows a single letter ("x-", "u-") is no region.
    if (preg_match('/^[a-z]{2,3}(?:-[a-z]{3}){0,3}(?:-[a-z]{4})?-([a-z]{2})(?:-|$)/iD', $first, $region)) {
        $country = pg_install_country_code($region[1]);

        if ($country !== '') {
            return $country;
        }
    }

    return pg_install_country_for_language($language);
}

// The currency and the time zone of every country, as
// includes/install/countries.php holds them.
function pg_install_countries_data()
{
    return include PG_FUNCTIONS_DIR . '/includes/install/countries.php';
}

// The name of the region file a country has, or '' when it has none: default
// is the United States', any other file is named by its country's code.
function pg_install_region_name($country)
{
    $region = ($country === 'US') ? 'default' : strtolower((string) $country);

    return (pg_install_region_file($region) !== '') ? $region : '';
}

// The time zone a new site is given: the asked one when this PHP knows it, an
// old name read as its current one (pg_timezone_canonical()), whichever
// country it belongs to; else the country's own. An offset ("+03:00") or an
// abbreviation ("CEST") is no time zone here: PHP builds a zone from it but
// refuses it as a site's. UTC where PHP knows neither.
function pg_install_region_timezone($asked, $own)
{
    foreach (array($asked, $own) as $name) {
        $name = pg_timezone_canonical(is_string($name) ? $name : '');

        if (($name !== '') && is_array((new DateTimeZone($name))->getLocation())) {
            return $name;
        }
    }

    return 'UTC';
}

// The region of a country that has no file: the country selected, its
// currency as the only one, its time zone, its own states where
// its addresses need one (pg_install_region_filled()), and no tax zone, shipping zone or shipping method, as a rate
// nobody read or a carrier nobody has would be worse than none. An empty array
// for a country the table does not hold.
function pg_install_region_build($country)
{
    $countries = pg_install_countries_data();

    if (!isset($countries['countries'][$country])) {
        return array();
    }

    require_once PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php';
    $names = pg_install_seed_country_names();

    list($code, $timezone) = $countries['countries'][$country];
    $currency = $countries['currencies'][$code];

    return pg_install_region_filled(array(
        'country' => $country,
        'states' => array(),
        'currencies' => array(
            array('code' => $code, 'name' => $currency['name'], 'symbol' => $currency['symbol'], 'exchange_rate' => '1.00000', 'base' => 1),
        ),
        'tax_zones' => array(),
        'zones' => array(),
        'shipping_methods' => array(),
        'config' => array(
            'timezone' => $timezone,
            'date_format' => 'day_month',
            'time_format' => 'twenty_four_hours',
            'organization_address_1' => '',
            'organization_city' => '',
            'organization_state' => '',
            'organization_zip_code' => '',
            'organization_country' => $names[$country],
            'ecommerce_tax_exempt' => 0,
        ),
    ));
}

// A region with the word its documents name the tax by, where the country's tax
// is not VAT, whether the region has a file or was built. A word the file holds
// itself stays.
function pg_install_region_tax_named($data)
{
    $name = isset($data['country'], $data['config']) ? pg_country_tax_name($data['country']) : '';

    if (($name !== '') && !isset($data['config']['erp_tax_name'])) {
        $data['config']['erp_tax_name'] = array('string' => $name);
    }

    return $data;
}

// The region a site in this country starts with: the country's own file, else
// one built for it, in the time zone given. Without a time zone a file keeps
// the one it has, letter for letter. An empty array for a country the table
// does not hold.
function pg_install_region_for_country($country, $timezone = '')
{
    $country = pg_install_country_code($country);

    if ($country === '') {
        return array();
    }

    $region = pg_install_region_name($country);
    $data = pg_install_region_tax_named(($region !== '') ? pg_install_region_data($region) : pg_install_region_build($country));

    if (isset($data['config']['timezone']) && (($region === '') || (is_string($timezone) && (trim($timezone) !== '')))) {
        $data['config']['timezone'] = pg_install_region_timezone($timezone, $data['config']['timezone']);
    }

    return $data;
}

// The country a site is written for: the one asked for when the table holds
// it, else the language's home country.
function pg_install_region_country($language, $country)
{
    $country = pg_install_country_code($country);

    return ($country !== '') ? $country : pg_install_country_for_language($language);
}

// The path of a region's data file, or '' when the name is not a region.
function pg_install_region_file($region)
{
    if (!is_string($region) || !preg_match('/^[a-z]{2,16}$/', $region)) {
        return '';
    }

    $file = PG_FUNCTIONS_DIR . '/includes/install/regions/' . $region . '.php';

    return is_file($file) ? $file : '';
}

// A region's data, as its file returns it; an empty array when there is no
// such region. A file may leave transit_days out: 0 for every country.
function pg_install_region_data($region)
{
    $file = pg_install_region_file($region);

    if ($file === '') {
        return array();
    }

    $data = include $file;

    return is_array($data) ? pg_install_region_filled($data) : array();
}

// A region's data with the parts a file may leave out: without transit_days
// no country adds a day, and the states of a country whose addresses require
// one are the shipped ones (pg_country_states()) where the file lists none. No
// zone names them: a zone that lists a country and none of its states covers
// the whole country (pg_zone_address_zones()).
function pg_install_region_filled($data)
{
    if (!isset($data['transit_days'])) {
        $data['transit_days'] = array_fill_keys(array_keys(pg_install_countries_data()['countries']), 0);
    }

    if (isset($data['country'], $data['states']) && !in_array($data['country'], array_column($data['states'], 'country'), true)) {
        require_once PG_FUNCTIONS_DIR . '/includes/fn/country_states.php';
        $data['states'] = array_merge($data['states'], pg_country_states($data['country']));
    }

    return $data;
}

// What is wrong with a region's data (empty when nothing): every part
// present, the selected country and every state of a tax zone or zone known,
// one base currency, rates and transit days as numbers, every zone a shipping
// method names known.
function pg_install_region_problems($data)
{
    $problems = array();

    foreach (array('country', 'transit_days', 'states', 'currencies', 'tax_zones', 'zones', 'shipping_methods', 'config') as $part) {
        if (!isset($data[$part])) {
            $problems[] = 'no ' . $part;
        }
    }

    if ($problems) {
        return $problems;
    }

    if (!isset($data['transit_days'][$data['country']])) {
        $problems[] = 'the selected country ' . $data['country'] . ' has no transit days';
    }

    foreach ($data['transit_days'] as $code => $days) {
        if (!is_int($days) || $days < 0) {
            $problems[] = 'the transit days of ' . $code . ' are not a whole number';
        }
    }

    $states = array();

    foreach ($data['states'] as $state) {
        if (!isset($data['transit_days'][$state['country']])) {
            $problems[] = 'the state ' . $state['code'] . ' names an unknown country ' . $state['country'];
        }

        $states[$state['country'] . ':' . $state['code']] = true;
    }

    $bases = 0;

    foreach ($data['currencies'] as $currency) {
        if (!isset($currency['name']['string']) || !preg_match('/^[A-Z]{3}$/', $currency['code'])) {
            $problems[] = 'a currency without a name or a three-letter code';
        }

        $bases += empty($currency['base']) ? 0 : 1;
    }

    if ($bases !== 1) {
        $problems[] = $bases . ' base currencies, not one';
    }

    foreach ($data['tax_zones'] as $zone) {
        if (!isset($zone['name']['string']) || !is_numeric($zone['tax_rate'])) {
            $problems[] = 'a tax zone without a name or a rate';
        }

        // The named taxes of a zone (GST and QST), whose sum is its rate.
        if (isset($zone['taxes'])) {
            $taxes = pg_install_region_zone_taxes($zone, function ($name) {
                return $name['string'];
            });
            $typed = pg_zone_taxes_typed($taxes);

            if (!$taxes || in_array('', array_column($taxes, 'name'), true) || $typed['errors']) {
                $problems[] = 'a tax zone with a tax that has no name of its own or no rate';
            } elseif ($typed['rate'] !== pg_zone_taxes_rate(array(array('rate' => $zone['tax_rate'])))) {
                $problems[] = 'a tax zone whose rate ' . $zone['tax_rate'] . ' is not the sum of its taxes, ' . $typed['rate'];
            }
        }

        foreach ($zone['countries'] as $code) {
            if (!isset($data['transit_days'][$code])) {
                $problems[] = 'a tax zone names an unknown country ' . $code;
            }
        }

        foreach ($zone['states'] as $country => $codes) {
            foreach ($codes as $code) {
                if (!isset($states[$country . ':' . $code])) {
                    $problems[] = 'a tax zone names an unknown state ' . $country . ' ' . $code;
                }
            }
        }
    }

    // Taxes the shop adds itself, with the page they were read at and the day.
    if (isset($data['provincial_taxes'])) {
        $provincial = $data['provincial_taxes'];

        if ((strpos((string) ($provincial['page'] ?? ''), 'https://') !== 0) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($provincial['read'] ?? ''))) {
            $problems[] = 'provincial taxes without the page and the day they were read';
        }

        foreach ((array) ($provincial['taxes'] ?? array()) as $tax) {
            if (!isset($states[$data['country'] . ':' . ($tax['state'] ?? '')]) || (trim((string) ($tax['name'] ?? '')) === '') || !((float) ($tax['rate'] ?? 0) > 0)) {
                $problems[] = 'a provincial tax without a known state, a name or a rate';
            }
        }
    }

    foreach ($data['zones'] as $key => $zone) {
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', (string) $key)) {
            $problems[] = 'a zone key ' . $key . ' that is not lowercase letters, digits and underscores';
        }

        if (!isset($zone['name']['string'])) {
            $problems[] = 'the zone ' . $key . ' has no name';
        }

        foreach (array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $column) {
            if (isset($zone[$column]) && (!is_int($zone[$column]) || $zone[$column] < 0)) {
                $problems[] = 'the ' . $column . ' of the zone ' . $key . ' is not a whole number';
            }
        }

        foreach ($zone['countries'] as $code) {
            if (!isset($data['transit_days'][$code])) {
                $problems[] = 'the zone ' . $key . ' names an unknown country ' . $code;
            }
        }

        foreach ($zone['states'] as $country => $codes) {
            foreach ($codes as $code) {
                if (!isset($states[$country . ':' . $code])) {
                    $problems[] = 'the zone ' . $key . ' names an unknown state ' . $country . ' ' . $code;
                }
            }
        }
    }

    foreach ($data['shipping_methods'] as $method) {
        $code = isset($method['code']) ? (string) $method['code'] : '';

        if (!isset($method['name']['string'], $method['description']['string']) || $code === '') {
            $problems[] = 'a shipping method without a name, a description or a code';
        }

        foreach ($method['columns'] as $column => $value) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/', (string) $column) || in_array($column, array('id', 'name', 'description', 'code', 'user', 'timestamp'), true) || !is_scalar($value)) {
                $problems[] = 'the shipping method ' . $code . ' has a column ' . $column . ' that cannot be written';
            }
        }

        if (!$method['zones']) {
            $problems[] = 'the shipping method ' . $code . ' is in no zone';
        }

        foreach ($method['zones'] as $key) {
            if (!isset($data['zones'][$key])) {
                $problems[] = 'the shipping method ' . $code . ' names an unknown zone ' . $key;
            }
        }

        foreach ($method['excluded_transit_dates'] as $date) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                $problems[] = 'the shipping method ' . $code . ' excludes a date ' . $date . ' that is not YYYY-MM-DD';
            }
        }
    }

    foreach (array('timezone', 'date_format', 'time_format', 'organization_address_1', 'organization_city', 'organization_state', 'organization_zip_code', 'organization_country', 'ecommerce_tax_exempt') as $column) {
        if (!array_key_exists($column, $data['config'])) {
            $problems[] = 'no config ' . $column;
        }
    }

    return $problems;
}

// The config values a new site starts with: the region's, with the date and
// time format the language has in pg_software_language_catalog(). A language
// outside that list keeps the region's. English is written in both orders, so
// its date order is the country's: month first in the countries countries.php
// names, day first in any other; without a country it keeps the language's. A
// value given as array('string' => ...) is written in the site's language.
function pg_install_region_config($config, $language, $country = '')
{
    $catalog = function_exists('pg_software_language_catalog') ? pg_software_language_catalog() : array();
    $language = (string) $language;

    foreach (array('date_format', 'time_format') as $column) {
        if (isset($catalog[$language][$column])) {
            $config[$column] = $catalog[$language][$column];
        }
    }

    if (($language === 'en') && ($country !== '')) {
        $config['date_format'] = in_array($country, pg_install_countries_data()['month_first'], true) ? 'month_day' : 'day_month';
    }

    foreach ($config as $column => $value) {
        if (is_array($value)) {
            $config[$column] = lang($value + array('language' => $language));
        }
    }

    return $config;
}

// The named taxes of a region's tax zone as pg_zone_taxes() gives a site's:
// 'taxes' holds a name (array('string' => English), as a zone's) and a rate
// each, in the order they print. $say turns a name entry into its text; an
// entry without a name or a rate gives ''. Pure.
function pg_install_region_zone_taxes($zone, $say)
{
    $taxes = array();

    foreach ((array) ($zone['taxes'] ?? array()) as $tax) {
        $taxes[] = array(
            'name' => isset($tax['name']['string']) ? $say($tax['name']) : '',
            'rate' => (string) ($tax['rate'] ?? ''),
        );
    }

    return $taxes;
}

// Whether a new site in this country starts with prices that hold their tax
// (the setting of includes/fn/tax_inside.php): everywhere but in the countries
// listed here, where a price is stated without its sales tax. Pure.
function pg_install_prices_include_tax($country)
{
    return !in_array(strtoupper((string) $country), array('US', 'CA'), true);
}

// The statements that write a region's data into a database loaded from the
// baseline, its names in the given language.
function pg_install_region_statements($data, $language)
{
    $say = function ($entry) use ($language) {
        return lang($entry + array('language' => (string) $language));
    };

    $quote = function ($value) {
        return "'" . escape((string) $value) . "'";
    };

    $codes = function ($list) use ($quote) {
        return implode(', ', array_map($quote, $list));
    };

    $statements = array(
        'UPDATE countries SET default_selected = 0',
        'UPDATE countries SET default_selected = 1 WHERE code = ' . $quote($data['country']),
    );

    // One statement per number of days: the 240 countries share a few.
    $by_days = array();

    foreach ($data['transit_days'] as $code => $days) {
        $by_days[(int) $days][] = $code;
    }

    ksort($by_days);

    foreach ($by_days as $days => $list) {
        $statements[] = 'UPDATE countries SET transit_adjustment_days = ' . $days . ' WHERE code IN (' . $codes($list) . ')';
    }

    foreach ($data['states'] as $state) {
        $statements[] = 'INSERT INTO states (name, code, country_id, plate_code, user, timestamp) SELECT '
            . $quote($state['name']) . ', ' . $quote($state['code']) . ', id, '
            . $quote(isset($state['plate_code']) ? $state['plate_code'] : '') . ', 0, UNIX_TIMESTAMP() FROM countries WHERE code = '
            . $quote($state['country']) . ' ORDER BY id LIMIT 1';
    }

    foreach ($data['currencies'] as $currency) {
        $statements[] = 'INSERT INTO currencies (name, code, symbol, exchange_rate, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp, base) VALUES ('
            . $quote($say($currency['name'])) . ', ' . $quote($currency['code']) . ', ' . $quote($currency['symbol']) . ', '
            . $quote($currency['exchange_rate']) . ', 0, UNIX_TIMESTAMP(), 0, UNIX_TIMESTAMP(), ' . (empty($currency['base']) ? 0 : 1) . ')';
    }

    // The links follow their zone's INSERT: LAST_INSERT_ID() is the zone's
    // id, as the link tables have no AUTO_INCREMENT column to change it.
    foreach ($data['tax_zones'] as $zone) {
        $statements[] = 'INSERT INTO tax_zones (name, tax_rate, user, timestamp) VALUES ('
            . $quote($say($zone['name'])) . ', ' . $quote($zone['tax_rate']) . ', 0, UNIX_TIMESTAMP())';

        if ($zone['countries']) {
            $statements[] = 'INSERT INTO tax_zones_countries_xref (tax_zone_id, country_id) SELECT LAST_INSERT_ID(), id FROM countries WHERE code IN ('
                . $codes($zone['countries']) . ') ORDER BY id';
        }

        foreach ($zone['states'] as $country => $list) {
            $statements[] = 'INSERT INTO tax_zones_states_xref (tax_zone_id, state_id) SELECT LAST_INSERT_ID(), states.id FROM states'
                . ' INNER JOIN countries ON countries.id = states.country_id WHERE countries.code = ' . $quote($country)
                . ' AND states.code IN (' . $codes($list) . ') ORDER BY states.id';
        }

        if (!empty($zone['taxes'])) {
            $statements[] = pg_zone_taxes_seed_sql(pg_install_region_zone_taxes($zone, $say), $quote);
        }
    }

    // A zone's id is kept in a session variable named by its key, which the
    // problems check limits to lowercase letters, digits and underscores, so
    // the shipping methods that follow can name it.
    foreach ($data['zones'] as $key => $zone) {
        $rates = array();

        foreach (array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $column) {
            $rates[] = isset($zone[$column]) ? (int) $zone[$column] : 0;
        }

        $statements[] = 'INSERT INTO zones (name, base_rate, primary_weight_rate, secondary_weight_rate, item_rate, user, timestamp) VALUES ('
            . $quote($say($zone['name'])) . ', ' . implode(', ', $rates) . ', 0, UNIX_TIMESTAMP())';
        $statements[] = 'SET @pg_zone_' . $key . ' = LAST_INSERT_ID()';

        if ($zone['countries']) {
            $statements[] = 'INSERT INTO zones_countries_xref (zone_id, country_id) SELECT @pg_zone_' . $key . ', id FROM countries WHERE code IN ('
                . $codes($zone['countries']) . ') ORDER BY id';
        }

        foreach ($zone['states'] as $country => $list) {
            $statements[] = 'INSERT INTO zones_states_xref (zone_id, state_id) SELECT @pg_zone_' . $key . ', states.id FROM states'
                . ' INNER JOIN countries ON countries.id = states.country_id WHERE countries.code = ' . $quote($country)
                . ' AND states.code IN (' . $codes($list) . ') ORDER BY states.id';
        }
    }

    // A method's columns are those that differ from the table's defaults;
    // its id is kept before the excluded dates' INSERT changes
    // LAST_INSERT_ID().
    foreach ($data['shipping_methods'] as $method) {
        $columns = array('name', 'description', 'code');
        $values = array($quote($say($method['name'])), $quote($say($method['description'])), $quote($method['code']));

        foreach ($method['columns'] as $column => $value) {
            $columns[] = $column;
            $values[] = $quote($value);
        }

        $statements[] = 'INSERT INTO shipping_methods (' . implode(', ', $columns) . ', user, timestamp) VALUES ('
            . implode(', ', $values) . ', 0, UNIX_TIMESTAMP())';
        $statements[] = 'SET @pg_shipping_method = LAST_INSERT_ID()';

        foreach ($method['zones'] as $key) {
            $statements[] = 'INSERT INTO shipping_methods_zones_xref (shipping_method_id, zone_id) VALUES (@pg_shipping_method, @pg_zone_' . $key . ')';
        }

        if ($method['excluded_transit_dates']) {
            $dates = array();

            foreach ($method['excluded_transit_dates'] as $date) {
                $dates[] = '(@pg_shipping_method, ' . $quote($date) . ')';
            }

            $statements[] = 'INSERT INTO excluded_transit_dates (shipping_method_id, date) VALUES ' . implode(', ', $dates);
        }
    }

    if (pg_install_prices_include_tax($data['country'])) {
        $statements[] = "INSERT INTO config_text (name, value) VALUES ('ecommerce_prices_include_tax', '1') ON DUPLICATE KEY UPDATE value = VALUES(value)";
    }

    $set = array();

    foreach (pg_install_region_config($data['config'], $language, $data['country']) as $column => $value) {
        $set[] = $column . ' = ' . $quote($value);
    }

    $statements[] = 'UPDATE config SET ' . implode(', ', $set);

    return $statements;
}

// Writes the region of a new site: its country's, in the time zone given. A
// country not given, or one the table does not hold, is the language's home
// country; a time zone not given, or one this PHP does not know, is the
// country's. False when the region's file is missing or wrong, when the database already holds states, currencies, tax
// zones, zones or shipping methods (a running site keeps its rows), or on the first failed query
// (a failed query returns false without throwing).
function pg_install_region_write($language, $country = '', $timezone = '')
{
    $data = pg_install_region_for_country(pg_install_region_country($language, $country), $timezone);

    if (!$data || pg_install_region_problems($data)) {
        return false;
    }

    foreach (array('states', 'currencies', 'tax_zones', 'zones', 'shipping_methods') as $table) {
        $count = db_value('SELECT COUNT(*) FROM ' . $table);

        if (!is_numeric($count) || (int) $count !== 0) {
            return false;
        }
    }

    foreach (pg_install_region_statements($data, $language) as $statement) {
        if (db($statement) === false) {
            return false;
        }
    }

    return true;
}

// The detail of the installer's "Words and region" line: the language's own
// name and the site's country in that language ("Türkçe · Türkiye"), the
// country pg_install_region_write() takes. With a time zone, which may be
// empty, the currency and the time zone that were written follow, as that
// function chose them. Pure but for lang().
function pg_install_words_region_detail($language, $country = '', $timezone = null)
{
    $catalog = function_exists('pg_software_language_catalog') ? pg_software_language_catalog() : array();

    $name = isset($catalog[$language]['name']) ? $catalog[$language]['name'] : (string) $language;

    require_once PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php';

    $country = pg_install_region_country($language, $country);

    $countries = pg_install_seed_country_names();

    $detail = $name . ' · ' . lang($countries[$country] + array('language' => $language));

    if ($timezone === null) {
        return $detail;
    }

    $region = pg_install_region_for_country($country, $timezone);

    foreach ($region['currencies'] as $currency) {
        if (!empty($currency['base'])) {
            $detail .= ' · ' . lang($currency['name'] + array('language' => $language));
        }
    }

    require_once PG_FUNCTIONS_DIR . '/includes/fn/install_country.php';

    return $detail . ' · ' . pg_install_timezone_name($region['config']['timezone'], $language);
}
