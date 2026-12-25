<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Countries and states: the one write path the screens (add_country.php,
 * edit_country.php, add_state.php, edit_state.php) and the external API
 * (POST /store/countries, POST /store/states) share, so a country or state
 * written from either place gets the same default switch and the same
 * clean-up on delete.
 *
 * The values are the ones the form helpers check (includes/forms/
 * country_form.php, state_form.php): the caller checks them first; nothing
 * here checks who is asking either: the screens gate on
 * validate_ecommerce_access(), the API on the store:write scope.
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
 * Creates (id 0) or updates a country. A country made the default takes
 * the switch off every other one: the address forms select one country.
 *
 * @param int   $country_id 0 to create
 * @param array $values     name, code, zip_code_required (0/1),
 *                          transit_adjustment_days (whole number),
 *                          default_selected (0/1), checked by the caller
 * @param int   $user_id
 * @return int the country's id, 0 when a query failed
 */
function pg_store_country_save($country_id, $values, $user_id)
{
    $country_id = (int) $country_id;
    $row = array(
        (string) $values['name'],
        (string) $values['code'],
        ((int) $values['zip_code_required'] === 1) ? 1 : 0,
        max(0, (int) $values['transit_adjustment_days']),
        ((int) $values['default_selected'] === 1) ? 1 : 0,
        (int) $user_id,
    );

    if ($country_id > 0) {
        $row[] = $country_id;

        $result = db_q("UPDATE countries SET
                name = ?,
                code = ?,
                zip_code_required = ?,
                transit_adjustment_days = ?,
                default_selected = ?,
                user = ?,
                timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", $row);
    } else {
        $result = db_q("INSERT INTO countries (name, code, zip_code_required, transit_adjustment_days, default_selected, user, timestamp)
            VALUES (?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())", $row);

        $country_id = $result ? (int) mysqli_insert_id(db::$con) : 0;
    }

    if (!$result || ($country_id <= 0)) {
        return 0;
    }

    if ($row[4] === 1) {
        if (!db_q("UPDATE countries SET default_selected = 0 WHERE id != ?", array($country_id))) {
            return 0;
        }
    }

    // System Status names a shop whose own country has no tax zone.
    if (function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }

    return $country_id;
}

/**
 * Deletes a country with its states, and everything tied to them: their
 * places in shipping and tax zones and the verified shipping addresses of
 * its states, and its place in a market.
 *
 * @param int $country_id
 * @return bool false when a query failed
 */
function pg_store_country_delete($country_id)
{
    $country_id = (int) $country_id;
    $result = db_q("SELECT id FROM states WHERE country_id = ?", array($country_id));

    if (!$result) {
        return false;
    }

    $state_ids = array();

    while ($state = mysqli_fetch_assoc($result)) {
        $state_ids[] = (int) $state['id'];
    }

    foreach ($state_ids as $state_id) {
        if (!pg_store_state_unlink($state_id)) {
            return false;
        }
    }

    foreach (array('states', 'zones_countries_xref', 'tax_zones_countries_xref') as $table) {
        $done = ($table === 'tax_zones_countries_xref')
            ? pg_store_tax_area_take("DELETE FROM " . $table . " WHERE country_id = ?", array($country_id))
            : db_q("DELETE FROM " . $table . " WHERE country_id = ?", array($country_id));

        if (!$done) {
            return false;
        }
    }

    // A market's list of countries (2026.11.0) would otherwise keep the
    // country: a market sold only to it would still look set up.
    if (pg_schema_has('market_countries') && !db_q("DELETE FROM market_countries WHERE country_id = ?", array($country_id))) {
        return false;
    }

    // System Status names a shop whose own country has no tax zone.
    if (function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }

    return (bool) db_q("DELETE FROM countries WHERE id = ?", array($country_id));
}

/**
 * Creates (id 0) or updates a state. A state moved to another country
 * leaves its shipping and tax zones, and a zone left with no state of the
 * old country drops that country too (pg_store_state_zone_changes()); its
 * links are not carried to the new country.
 *
 * @param int        $state_id     0 to create
 * @param array      $values       name, code, country_id, checked by the caller
 * @param int        $user_id
 * @param array|null $zone_changes set to what the move did to the zones
 *                                 (pg_store_state_zone_effect()), empty
 *                                 lists when the state did not move
 * @return int the state's id, 0 when a query failed
 */
function pg_store_state_save($state_id, $values, $user_id, &$zone_changes = null)
{
    $state_id = (int) $state_id;
    $row = array((string) $values['name'], (string) $values['code'], (int) $values['country_id'], (int) $user_id);
    $zone_changes = pg_store_state_zone_effect(0, 0);

    if ($state_id > 0) {
        $old_country_id = pg_store_state_country_id($state_id);

        if ($old_country_id === null) {
            return 0;
        }

        if ($old_country_id === $row[2]) {
            return db_q("UPDATE states SET name = ?, code = ?, country_id = ?, user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?", array_merge($row, array($state_id)))
                ? $state_id
                : 0;
        }

        // A move: the changes are read before the write, against the
        // country the state leaves.
        $zone_changes = pg_store_state_zone_effect($state_id, $old_country_id);

        if ($zone_changes === null) {
            return 0;
        }

        $began = @mysqli_begin_transaction(db::$con);
        $ok = db_q("UPDATE states SET name = ?, code = ?, country_id = ?, user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?", array_merge($row, array($state_id)))
            && db_q("DELETE FROM zones_states_xref WHERE state_id = ?", array($state_id))
            && pg_store_tax_area_take("DELETE FROM tax_zones_states_xref WHERE state_id = ?", array($state_id))
            && pg_store_state_drop_countries($zone_changes, $old_country_id);

        return pg_store_state_finish($began, $ok) ? $state_id : 0;
    }

    if (!db_q("INSERT INTO states (name, code, country_id, user, timestamp) VALUES (?, ?, ?, ?, UNIX_TIMESTAMP())", $row)) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Takes a state out of the shipping and tax zones and deletes its verified
 * shipping addresses; the state row itself stays. The zones keep their
 * countries: a country delete takes those itself, a state delete drops
 * them through pg_store_state_drop_countries().
 *
 * @param int $state_id
 * @return bool false when a query failed
 */
function pg_store_state_unlink($state_id)
{
    foreach (array('zones_states_xref', 'tax_zones_states_xref', 'verified_shipping_addresses') as $table) {
        $done = ($table === 'tax_zones_states_xref')
            ? pg_store_tax_area_take("DELETE FROM " . $table . " WHERE state_id = ?", array((int) $state_id))
            : db_q("DELETE FROM " . $table . " WHERE state_id = ?", array((int) $state_id));

        if (!$done) {
            return false;
        }
    }

    return true;
}

/**
 * Deletes a state, its places in shipping and tax zones and its verified
 * shipping addresses. A zone that lists the state's country and no other
 * state of it drops the country too, so it does not widen to the whole
 * country.
 *
 * @param int        $state_id
 * @param array|null $zone_changes set to what the delete did to the zones
 *                                 (pg_store_state_zone_effect())
 * @return bool false when a query failed
 */
function pg_store_state_delete($state_id, &$zone_changes = null)
{
    $state_id = (int) $state_id;
    $country_id = pg_store_state_country_id($state_id);
    $zone_changes = ($country_id === null) ? null : pg_store_state_zone_effect($state_id, $country_id);

    if ($zone_changes === null) {
        return false;
    }

    $began = @mysqli_begin_transaction(db::$con);
    $ok = db_q("DELETE FROM states WHERE id = ?", array($state_id))
        && pg_store_state_unlink($state_id)
        && pg_store_state_drop_countries($zone_changes, $country_id);

    return pg_store_state_finish($began, $ok);
}

/**
 * The stored country of a state: 0 when the state is gone, null when the
 * query failed.
 *
 * @param int $state_id
 * @return int|null
 */
function pg_store_state_country_id($state_id)
{
    $result = db_q("SELECT country_id FROM states WHERE id = ?", array((int) $state_id));

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_row($result);

    return $row ? (int) $row[0] : 0;
}

/**
 * Commits a write begun with mysqli_begin_transaction(), or rolls it back
 * when a query failed. Without a transaction (the begin failed) the
 * queries already stand.
 *
 * @param bool $began
 * @param bool $ok
 * @return bool $ok
 */
function pg_store_state_finish($began, $ok)
{
    if ($began) {
        if ($ok) {
            $ok = (bool) @mysqli_commit(db::$con);
        } else {
            @mysqli_rollback(db::$con);
        }
    }

    return (bool) $ok;
}

/**
 * What a state leaving its zones does to them. Pure. A zone that lists the
 * state loses it; one that also lists the country the state belonged to
 * and no other state of that country drops the country as well: under the
 * whole-country rule (pg_zone_address_zones()) it would otherwise cover
 * the whole country. A zone that lists the country alone is not passed in
 * and is never touched.
 *
 * @param int   $state_id
 * @param int   $country_id the state's country before the delete or move
 * @param array $zones      each id, name, countries (country ids) and
 *                          states (state id => its country id)
 * @return array left (zone id => name) and dropped (zone id => name)
 */
function pg_store_state_zone_changes($state_id, $country_id, array $zones)
{
    $state_id = (int) $state_id;
    $country_id = (int) $country_id;
    $changes = array('left' => array(), 'dropped' => array());

    foreach ($zones as $zone) {
        $states = isset($zone['states']) ? (array) $zone['states'] : array();

        if (!array_key_exists($state_id, $states)) {
            continue;
        }

        $id = (int) $zone['id'];
        $changes['left'][$id] = (string) $zone['name'];

        if (!in_array($country_id, array_map('intval', isset($zone['countries']) ? (array) $zone['countries'] : array()), true)) {
            continue;
        }

        $other = false;

        foreach ($states as $other_id => $other_country) {
            if (((int) $other_id !== $state_id) && ((int) $other_country === $country_id)) {
                $other = true;
                break;
            }
        }

        if (!$other) {
            $changes['dropped'][$id] = (string) $zone['name'];
        }
    }

    return $changes;
}

/**
 * The shipping zones and tax zones a state leaves, read from the database,
 * and what pg_store_state_zone_changes() makes of them. State 0 gives the
 * empty lists.
 *
 * @param int $state_id
 * @param int $country_id the state's country before the delete or move
 * @return array|null shipping and tax, each left and dropped; null when a
 *                    query failed
 */
function pg_store_state_zone_effect($state_id, $country_id)
{
    $state_id = (int) $state_id;
    $effect = array();

    foreach (array(
        'shipping' => array('zones', 'zones_states_xref', 'zones_countries_xref', 'zone_id'),
        'tax' => array('tax_zones', 'tax_zones_states_xref', 'tax_zones_countries_xref', 'tax_zone_id'),
    ) as $kind => $tables) {
        list($zone_table, $states, $countries, $column) = $tables;
        $zones = array();

        if ($state_id > 0) {
            $result = db_q("SELECT z.id, z.name FROM $zone_table z
                INNER JOIN $states x ON x.$column = z.id
                WHERE x.state_id = ? ORDER BY z.name, z.id", array($state_id));

            if (!$result) {
                return null;
            }

            while ($zone = mysqli_fetch_assoc($result)) {
                $zones[(int) $zone['id']] = array('id' => (int) $zone['id'], 'name' => (string) $zone['name'], 'countries' => array(), 'states' => array());
            }
        }

        if ($zones) {
            $ids = implode(',', array_keys($zones));
            $countries_result = db_q("SELECT $column AS zone_id, country_id FROM $countries WHERE $column IN ($ids)");
            $states_result = db_q("SELECT x.$column AS zone_id, x.state_id, COALESCE(s.country_id, 0) AS country_id FROM $states x
                LEFT JOIN states s ON s.id = x.state_id
                WHERE x.$column IN ($ids)");

            if (!$countries_result || !$states_result) {
                return null;
            }

            while ($link = mysqli_fetch_assoc($countries_result)) {
                $zones[(int) $link['zone_id']]['countries'][] = (int) $link['country_id'];
            }

            while ($link = mysqli_fetch_assoc($states_result)) {
                $zones[(int) $link['zone_id']]['states'][(int) $link['state_id']] = (int) $link['country_id'];
            }
        }

        $effect[$kind] = pg_store_state_zone_changes($state_id, $country_id, $zones);
    }

    return $effect;
}

/**
 * Takes the country off the zones pg_store_state_zone_effect() found it
 * must leave.
 *
 * @param array $effect     pg_store_state_zone_effect()
 * @param int   $country_id
 * @return bool false when a query failed
 */
function pg_store_state_drop_countries(array $effect, $country_id)
{
    foreach (array('shipping' => array('zones_countries_xref', 'zone_id'), 'tax' => array('tax_zones_countries_xref', 'tax_zone_id')) as $kind => $tables) {
        list($countries, $column) = $tables;
        $ids = array_map('intval', array_keys($effect[$kind]['dropped'] ?? array()));

        if (!$ids) {
            continue;
        }

        if (!db_q("DELETE FROM $countries WHERE country_id = ? AND $column IN (" . implode(',', $ids) . ")", array((int) $country_id))) {
            return false;
        }
    }

    return true;
}

/**
 * Whether pg_store_state_zone_effect() found any zone. Pure.
 *
 * @param array|null $effect
 * @return bool
 */
function pg_store_state_zone_effect_any($effect)
{
    return !empty($effect['shipping']['left']) || !empty($effect['tax']['left']);
}

/**
 * The sentences that name the zones a state leaves and those that drop its
 * country, as lang() arguments: the Delete confirmation of Edit State, the
 * notice after a move. Pure.
 *
 * @param array  $effect       pg_store_state_zone_effect()
 * @param string $country_name the country the state leaves, as shown
 * @return array list of lang() arguments, one per sentence
 */
function pg_store_state_zone_sentences($effect, $country_name)
{
    $sentences = array();
    $left = array(
        'shipping' => 'Shipping zones that lose this state: {var:1}.',
        'tax' => 'Tax zones that lose this state: {var:1}.',
    );
    $dropped = array(
        'shipping' => 'Shipping zones that no longer cover {var:1}: {var:2}.',
        'tax' => 'Tax zones that no longer cover {var:1}: {var:2}.',
    );

    foreach ($left as $kind => $string) {
        if (!empty($effect[$kind]['left'])) {
            $sentences[] = array('string' => $string, 'vars' => array(implode(', ', $effect[$kind]['left'])));
        }
    }

    foreach ($dropped as $kind => $string) {
        if (!empty($effect[$kind]['dropped'])) {
            $sentences[] = array('string' => $string, 'vars' => array((string) $country_name, implode(', ', $effect[$kind]['dropped'])));
        }
    }

    return $sentences;
}

/**
 * The zone changes in the API's shape: for shipping and tax, the zones that
 * lost the state and those that dropped its country, each id and name.
 * Pure.
 *
 * @param array|null $effect pg_store_state_zone_effect()
 * @return array
 */
function pg_store_state_zone_changes_present($effect)
{
    $out = array();

    foreach (array('shipping', 'tax') as $kind) {
        foreach (array('left' => 'removed_from', 'dropped' => 'country_dropped_from') as $key => $name) {
            $out[$kind][$name] = array();

            foreach ((array) ($effect[$kind][$key] ?? array()) as $id => $zone_name) {
                $out[$kind][$name][] = array('id' => (int) $id, 'name' => (string) $zone_name);
            }
        }
    }

    return $out;
}

/**
 * A country's name as the panel shows it (pg_geo_country_label()), for the
 * zone sentences; '' when the country is gone.
 *
 * @param int $country_id
 * @return string
 */
function pg_store_country_name($country_id)
{
    $result = db_q("SELECT name, code FROM countries WHERE id = ?", array((int) $country_id));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return $row ? pg_geo_country_label($row['name'], $row['code']) : '';
}
