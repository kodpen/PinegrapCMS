<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region a new site starts with. The install baseline
 * (includes/install/baseline.sql) holds no states, currencies or tax zones
 * and leaves the countries' default and transit days, the time zone, the
 * date and time format, the sample address and the tax exempt box blank.
 * These functions write them again from one data file a region
 * (includes/install/regions/<region>.php): Turkish takes tr, every other
 * language default, so each site starts with the rows it started with
 * before the baseline.
 *
 * A name a region file gives as array('string' => ...) is English and is
 * written through lang() in the site's language; codes, state names and the
 * sample address are written as the file has them. A database that already
 * holds states, currencies or tax zones is never written to, so a running
 * site keeps its rows.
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
// present, the selected country and every state of a tax zone known, one
// base currency, rates and transit days as numbers.
function pg_install_region_problems($data)
{
    $problems = array();

    foreach (array('country', 'transit_days', 'states', 'currencies', 'tax_zones', 'config') as $part) {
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

    foreach (array('timezone', 'date_format', 'time_format', 'organization_address_1', 'organization_city', 'organization_state', 'organization_zip_code', 'organization_country', 'ecommerce_tax_exempt') as $column) {
        if (!array_key_exists($column, $data['config'])) {
            $problems[] = 'no config ' . $column;
        }
    }

    return $problems;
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

    $set = array();

    foreach ($data['config'] as $column => $value) {
        $set[] = $column . ' = ' . $quote($value);
    }

    $statements[] = 'UPDATE config SET ' . implode(', ', $set);

    return $statements;
}

// Writes the region of a language's site. False when the region's file is
// missing or wrong, when the database already holds states, currencies or
// tax zones (a running site keeps its rows), or on the first failed query
// (a failed query returns false without throwing).
function pg_install_region_write($language)
{
    $data = pg_install_region_data(pg_install_region_for_language($language));

    if (!$data || pg_install_region_problems($data)) {
        return false;
    }

    foreach (array('states', 'currencies', 'tax_zones') as $table) {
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
