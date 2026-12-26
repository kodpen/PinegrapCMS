<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The states of a country added to a running site by a press: which countries
 * have a shipped list the site lacks (includes/fn/country_states.php), what
 * the press does to the zones, and the write. Shared by the screen
 * (add_country_states.php), the external API and the zone forms' hint. An
 * update never calls this.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/install_region.php';

/**
 * The states a new site of the country would list: the region file's own,
 * which are newer than the shipped data for India and Spain, else the shipped.
 *
 * @param string $country ISO code of a country that has a shipped list
 * @return array rows of country, code, name
 */
function pg_country_states_current($country)
{
    $region = pg_install_region_name($country);
    $states = ($region !== '') ? pg_install_region_data($region)['states'] : pg_country_states($country);

    return array_values(array_filter($states, function ($state) use ($country) {
        return $state['country'] === $country;
    }));
}

/**
 * The states of a list the site does not have, found by code or by either
 * name, case ignored. Pure.
 *
 * @param array $list     rows of code, name
 * @param array $existing the site's rows of the country: code, name
 * @return array the rows of $list left
 */
function pg_country_states_missing(array $list, array $existing)
{
    return array_values(array_filter($list, function ($state) use ($existing) {
        foreach ($existing as $row) {
            if (pg_state_is($row, $state['code']) || pg_state_is($state, $row['code']) || pg_state_is($state, $row['name'])) {
                return false;
            }
        }

        return true;
    }));
}

/**
 * What a zone that lists the country does with states added to it: 'whole'
 * lists none of its states and so holds the new ones by itself, 'all' lists
 * every state the site had and takes the new ones, 'some' lists only some and
 * stays as it is. Pure.
 *
 * @param array $zone_states ids of the country's states the zone lists
 * @param array $existing    ids of the country's states the site has
 * @return string
 */
function pg_country_states_zone_reach(array $zone_states, array $existing)
{
    if (!$zone_states) {
        return 'whole';
    }

    return array_diff($existing, $zone_states) ? 'some' : 'all';
}

/**
 * The countries whose shipped list the site lacks in part or whole, those it
 * ships to first, each part in the panel language's order.
 *
 * @return array rows of id, code, label, states (pg_country_states_missing()),
 *               have (how many the site lists), ships (bool)
 */
function pg_country_states_offers()
{
    $lists = pg_country_state_lists();
    $have = array();

    foreach ((array) db_items("SELECT country_id, code, name FROM states") as $row) {
        $have[(int) $row['country_id']][] = $row;
    }

    $offers = array();
    $seen = array();

    foreach ((array) db_items("SELECT countries.id, countries.code, countries.name,
            EXISTS (SELECT 1 FROM zones_countries_xref WHERE zones_countries_xref.country_id = countries.id) AS ships
        FROM countries ORDER BY countries.id") as $row) {
        $code = (string) $row['code'];

        // Of two countries with one code the first is the one checkout reads.
        if (!isset($lists[$code]) || isset($seen[$code])) {
            continue;
        }

        $seen[$code] = true;
        $existing = $have[(int) $row['id']] ?? array();
        $missing = pg_country_states_missing(pg_country_states_current($code), $existing);

        if ($missing) {
            $offers[] = array('id' => (int) $row['id'], 'code' => $code, 'label' => pg_geo_country_label((string) $row['name'], $code),
                'states' => $missing, 'have' => count($existing), 'ships' => (bool) $row['ships']);
        }
    }

    $offers = pg_geo_sort_by_label($offers);

    return array_merge(array_values(array_filter($offers, function ($offer) {
        return $offer['ships'];
    })), array_values(array_filter($offers, function ($offer) {
        return !$offer['ships'];
    })));
}

/**
 * The offer of one country, null when it has no list or the site has it all.
 *
 * @param int $country_id
 * @return array|null
 */
function pg_country_states_offer($country_id)
{
    foreach (pg_country_states_offers() as $offer) {
        if ($offer['id'] === (int) $country_id) {
            return $offer;
        }
    }

    return null;
}

/**
 * The shipping and tax zones that list a country, with what each does with
 * states added to it.
 *
 * @param int $country_id
 * @return array shipping, tax => rows of id, name, reach
 *               (pg_country_states_zone_reach())
 */
function pg_country_states_zones($country_id)
{
    $country_id = (int) $country_id;
    $existing = array_map('intval', array_column((array) db_items("SELECT id FROM states WHERE country_id = '" . $country_id . "'"), 'id'));
    $zones = array();

    foreach (array('shipping' => array('zones', 'zones_countries_xref', 'zones_states_xref', 'zone_id'),
        'tax' => array('tax_zones', 'tax_zones_countries_xref', 'tax_zones_states_xref', 'tax_zone_id')) as $kind => $table) {
        list($zone, $countries, $states, $column) = $table;
        $listed = array();
        $zones[$kind] = array();

        foreach ((array) db_items("SELECT x." . $column . " AS zone_id, x.state_id FROM " . $states . " x
            INNER JOIN states ON states.id = x.state_id WHERE states.country_id = '" . $country_id . "'") as $row) {
            $listed[(int) $row['zone_id']][] = (int) $row['state_id'];
        }

        foreach ((array) db_items("SELECT z.id, z.name FROM " . $zone . " z
            INNER JOIN " . $countries . " x ON x." . $column . " = z.id WHERE x.country_id = '" . $country_id . "' ORDER BY z.id") as $row) {
            $zones[$kind][] = array('id' => (int) $row['id'], 'name' => (string) $row['name'],
                'reach' => pg_country_states_zone_reach($listed[(int) $row['id']] ?? array(), $existing));
        }
    }

    return $zones;
}

/**
 * Adds what the site lacks of a country's list, all or nothing, and puts the
 * new states into the zones that list every state it had. Saved addresses and
 * orders are not touched.
 *
 * @param array $offer   pg_country_states_offer()
 * @param array $zones   pg_country_states_zones()
 * @param int   $user_id
 * @return bool false when a query failed; nothing is written then
 */
function pg_country_states_add($offer, $zones, $user_id)
{
    if (!@mysqli_begin_transaction(db::$con)) {
        return false;
    }

    $links = array('shipping' => "INSERT INTO zones_states_xref (zone_id, state_id) VALUES (?, ?)",
        'tax' => "INSERT INTO tax_zones_states_xref (tax_zone_id, state_id) VALUES (?, ?)");
    $done = true;

    foreach ($offer['states'] as $state) {
        $state_id = pg_store_state_save(0, array('name' => $state['name'], 'code' => $state['code'], 'country_id' => $offer['id']), $user_id);
        $done = $done && ($state_id > 0);

        foreach ($links as $kind => $sql) {
            foreach ($zones[$kind] as $zone) {
                $done = $done && (($zone['reach'] !== 'all') || db_q($sql, array($zone['id'], $state_id)));
            }
        }
    }

    return $done ? (bool) mysqli_commit(db::$con) : (mysqli_rollback(db::$con) && false);
}

/**
 * What the press does, said before it: how many states come, that the state
 * becomes required, and what each zone does with them. Pure but for lang().
 *
 * @param array $offer pg_country_states_offer()
 * @param array $zones pg_country_states_zones()
 * @return string[] sentences, plain text
 */
function pg_country_states_sentences($offer, $zones)
{
    $count = count($offer['states']);
    $names = array_column($offer['states'], 'name');
    $shown = implode(', ', array_slice($names, 0, 3)) . (($count > 3) ? ' …' : '');
    $lines = array(lang(array('string' => ($count === 1) ? '{var:1} state is added to the list of {var:2}: {var:3}' : '{var:1} states are added to the list of {var:2}: {var:3}',
        'vars' => array($count, $offer['label'], $shown))));

    if ($offer['have'] === 0) {
        $lines[] = lang(array('string' => 'From then on a buyer in {var:1} must pick a state at the checkout. Now they type it, or leave it empty.', 'vars' => $offer['label']));
    }

    foreach (array('shipping' => array('These shipping zones take the new states along: {var:1}', 'These shipping zones hold only some states and do not take the new ones: {var:1}', 'No shipping zone holds {var:1}: a parcel cannot be sent there yet.'),
        'tax' => array('These tax zones take the new states along: {var:1}', 'These tax zones hold only some states and do not take the new ones: {var:1}', 'No tax zone holds {var:1}: no tax is charged there.')) as $kind => $texts) {
        $in = array();
        $out = array();

        foreach ($zones[$kind] as $zone) {
            if ($zone['reach'] === 'some') {
                $out[] = $zone['name'];
            } else {
                $in[] = $zone['name'];
            }
        }

        if ($in) {
            $lines[] = lang(array('string' => $texts[0], 'vars' => implode(', ', $in)));
        }

        if ($out) {
            $lines[] = lang(array('string' => $texts[1], 'vars' => implode(', ', $out)));
        }

        if (!$in && !$out) {
            $lines[] = lang(array('string' => $texts[2], 'vars' => $offer['label']));
        }
    }

    $lines[] = lang('Saved addresses and orders stay as they are: a state typed by its name or code is read as the one on the list.');

    return $lines;
}

/**
 * The line under a zone form's States: each country the zone lists that has a
 * shipped list the site has nothing of, as a link to the screen that adds it.
 *
 * @param string $kind    shipping or tax
 * @param int    $zone_id 0 for a zone being made, which gets no line
 * @return string HTML, '' for none
 */
function pg_country_states_zone_hint($kind, $zone_id)
{
    $table = ($kind === 'tax') ? 'tax_zones_countries_xref' : 'zones_countries_xref';
    $column = ($kind === 'tax') ? 'tax_zone_id' : 'zone_id';
    $listed = ($zone_id > 0) ? array_map('intval', array_column((array) db_items("SELECT country_id FROM " . $table . " WHERE " . $column . " = '" . (int) $zone_id . "'"), 'country_id')) : array();
    $links = array();

    foreach ($listed ? pg_country_states_offers() : array() as $offer) {
        if (($offer['have'] === 0) && in_array($offer['id'], $listed, true)) {
            $links[] = '<a href="add_country_states.php?country=' . $offer['id'] . '">' . h($offer['label']) . '</a>';
        }
    }

    // A zone of the whole world lists them all: the screen shows them.
    if (count($links) > 3) {
        $links = array('<a href="add_country_states.php">' . h(lang(array('string' => '{var:1} countries', 'vars' => count($links)))) . '</a>');
    }

    return $links ? '<div class="form-text">' . h(lang('The site has a ready list of states for:')) . ' ' . implode(', ', $links) . '</div>' : '';
}
