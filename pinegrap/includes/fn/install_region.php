<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region a new site starts with. The install baseline
 * (includes/install/baseline.sql) holds no states, currencies, tax zones,
 * shipping zones, shipping methods or excluded transit dates and leaves the countries' default and transit days, the time zone, the
 * date and time format, the sample address and the tax exempt box blank.
 * These functions write them again from one data file a region
 * (includes/install/regions/<region>.php): Turkish takes tr, every other
 * language default. The date order and the clock are the language's, not
 * the region's: a language of the shipped list brings its own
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

// The region file a language's site starts with: tr for Turkish, default for
// any other language.
function pg_install_region_for_language($language)
{
    return ($language === 'tr') ? 'tr' : 'default';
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
// such region.
function pg_install_region_data($region)
{
    $file = pg_install_region_file($region);

    if ($file === '') {
        return array();
    }

    $data = include $file;

    return is_array($data) ? $data : array();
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
// outside that list keeps the region's.
function pg_install_region_config($config, $language)
{
    $catalog = function_exists('pg_software_language_catalog') ? pg_software_language_catalog() : array();
    $language = (string) $language;

    foreach (array('date_format', 'time_format') as $column) {
        if (isset($catalog[$language][$column])) {
            $config[$column] = $catalog[$language][$column];
        }
    }

    return $config;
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

    // One statement per number of days: the 240 countries share a dozen.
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

    $set = array();

    foreach (pg_install_region_config($data['config'], $language) as $column => $value) {
        $set[] = $column . ' = ' . $quote($value);
    }

    $statements[] = 'UPDATE config SET ' . implode(', ', $set);

    return $statements;
}

// Writes the region of a language's site. False when the region's file is
// missing or wrong, when the database already holds states, currencies, tax
// zones, zones or shipping methods (a running site keeps its rows), or on the first failed query
// (a failed query returns false without throwing).
function pg_install_region_write($language)
{
    $data = pg_install_region_data(pg_install_region_for_language($language));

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
// name and the region's country in that language ("Türkçe · Türkiye").
// Pure but for lang(); needs includes/fn/install_seed.php.
function pg_install_words_region_detail($language)
{
    $catalog = function_exists('pg_software_language_catalog') ? pg_software_language_catalog() : array();

    $name = isset($catalog[$language]['name']) ? $catalog[$language]['name'] : (string) $language;

    $data = pg_install_region_data(pg_install_region_for_language($language));

    $countries = function_exists('pg_install_seed_country_names') ? pg_install_seed_country_names() : array();

    if (!isset($data['country'], $countries[$data['country']])) {
        return $name;
    }

    return $name . ' · ' . lang($countries[$data['country']] + array('language' => $language));
}
