<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Shipping zones and tax zones: the one write path the zone screens
 * (add_zone.php, edit_zone.php, add_tax_zone.php, edit_tax_zone.php) and the
 * external API (POST /store/zones, POST /store/tax-zones) share, so a zone
 * written from either place gets the same links, the same clean-up on delete
 * and the same webhook event.
 *
 * A zone is a name, four rates in minor units added to what a shipping method
 * charges, and the countries and states it covers. A tax zone is a name, a
 * rate in percent and the countries and states it covers. Nothing here checks
 * who is asking: the screens gate on validate_ecommerce_access(), the API on
 * the store:write scope.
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
 * The four rate columns of a shipping zone.
 *
 * @return array
 */
function pg_store_zone_rate_columns()
{
    return array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate');
}

/**
 * Country or state ids as a list of distinct positive integers, in the order
 * first given. Anything that is not a positive whole number is dropped.
 *
 * @param mixed $ids
 * @return int[]
 */
function pg_store_zone_link_ids($ids)
{
    $out = array();

    if (!is_array($ids)) {
        return $out;
    }

    foreach ($ids as $id) {
        if (!is_scalar($id) || !ctype_digit(trim((string) $id))) {
            continue;
        }

        $id = (int) $id;

        if (($id > 0) && !in_array($id, $out, true)) {
            $out[] = $id;
        }
    }

    return $out;
}

/**
 * The link tables of a zone kind.
 *
 * @param string $kind  'zone' or 'tax_zone'
 * @return array  'table', 'key', 'countries', 'states'
 */
function pg_store_zone_tables($kind)
{
    if ($kind === 'tax_zone') {
        return array('table' => 'tax_zones', 'key' => 'tax_zone_id', 'countries' => 'tax_zones_countries_xref', 'states' => 'tax_zones_states_xref');
    }

    return array('table' => 'zones', 'key' => 'zone_id', 'countries' => 'zones_countries_xref', 'states' => 'zones_states_xref');
}

// config_text row: when a tax zone last lost a place, unix time.
const PG_TAX_AREA_SHRUNK = 'tax_area_shrunk_at';

/**
 * Notes that a tax zone lost a place just now. An order keeps its rate and
 * not its zone: from here on nobody can tell whether an earlier order at 0
 * was in a zone of 0 % or in none (pg_vat_order_outside_countries()).
 */
function pg_store_tax_area_shrunk()
{
    pg_config_text_save(PG_TAX_AREA_SHRUNK, (string) time());
}

/**
 * Runs a statement that takes places out of the tax zones, and notes it when
 * there were any.
 *
 * @param string $sql
 * @param array  $params
 * @return bool false when the query failed
 */
function pg_store_tax_area_take($sql, array $params)
{
    if (!db_q($sql, $params)) {
        return false;
    }

    if (mysqli_affected_rows(db::$con) > 0) {
        pg_store_tax_area_shrunk();
    }

    return true;
}

/**
 * Whether a tax zone saved with new places may cover less than before: a
 * country is gone, or its states differ (a state added to a country listed
 * whole narrows it to that state). Pure.
 *
 * @param array $countries     ids before
 * @param array $states        ids before
 * @param array $new_countries
 * @param array $new_states
 * @return bool
 */
function pg_store_tax_area_shrinks(array $countries, array $states, array $new_countries, array $new_states)
{
    return (bool) (array_diff($countries, $new_countries) || array_diff($states, $new_states) || array_diff($new_states, $states));
}

/**
 * Makes the rows of a link table that belong to one record these values. The
 * missing ones are added first, in one statement, and what is not kept goes
 * after that: a refused write leaves the record with the links it had, never
 * with none. Two saves of one record's links run one after the other.
 *
 * @param string $table
 * @param string $key    the column of the record
 * @param int    $id
 * @param string $column the column of the value
 * @param array  $values integers or dates, as stored
 * @return bool  false when a query failed
 */
function pg_store_links_write($table, $key, $id, $column, array $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = pg_turn_take($table . ':' . $key . ':' . (int) $id);
    $values = array_values(array_unique($values));
    $new = array_values(array_diff($values, (array) db_values("SELECT " . $column . " FROM " . $table . " WHERE " . $key . " = '" . (int) $id . "'")));
    $parameters = array();

    foreach ($new as $value) {
        array_push($parameters, (int) $id, $value);
    }

    if ($new && !db_q("INSERT INTO " . $table . " (" . $key . ", " . $column . ") VALUES " . implode(', ', array_fill(0, count($new), '(?, ?)')), $parameters)) {
        pg_turn_give($turn);

        return false;
    }

    $written = (bool) db_q("DELETE FROM " . $table . " WHERE " . $key . " = ?" . ($values ? " AND " . $column . " NOT IN (" . implode(', ', array_fill(0, count($values), '?')) . ")" : ''), array_merge(array((int) $id), $values));
    pg_turn_give($turn);

    return $written;
}

/**
 * Replaces the countries and states a zone covers.
 *
 * @param string $kind     'zone' or 'tax_zone'
 * @param int    $zone_id
 * @param array  $country_ids
 * @param array  $state_ids
 * @return bool  false when a query failed
 */
function pg_store_zone_save_links($kind, $zone_id, $country_ids, $state_ids)
{
    $t = pg_store_zone_tables($kind);
    $zone_id = (int) $zone_id;

    if (($kind === 'tax_zone') && pg_store_tax_area_shrinks(
        array_map('intval', (array) db_values("SELECT country_id FROM " . $t['countries'] . " WHERE " . $t['key'] . " = '" . $zone_id . "'")),
        array_map('intval', (array) db_values("SELECT state_id FROM " . $t['states'] . " WHERE " . $t['key'] . " = '" . $zone_id . "'")),
        pg_store_zone_link_ids($country_ids),
        pg_store_zone_link_ids($state_ids)
    )) {
        pg_store_tax_area_shrunk();
    }

    // The states first: a country whose states are not written yet would be
    // covered whole.
    return pg_store_links_write($t['states'], $t['key'], $zone_id, 'state_id', pg_store_zone_link_ids($state_ids))
        && pg_store_links_write($t['countries'], $t['key'], $zone_id, 'country_id', pg_store_zone_link_ids($country_ids));
}

/**
 * The statement that gives a zone to every shipped product that has none. A
 * product made while the store had no zone was offered no choice of zones,
 * and a product without a zone ships nowhere: the checkout would refuse it
 * for ever. Pure.
 *
 * @param int $zone_id
 * @return string
 */
function pg_store_zone_first_products_sql($zone_id)
{
    return "INSERT INTO products_zones_xref (product_id, zone_id)
        SELECT products.id, " . (int) $zone_id . " FROM products
        WHERE products.shippable = 1
            AND products.id NOT IN (SELECT product_id FROM products_zones_xref)";
}

/**
 * Creates or updates a shipping zone and its countries and states, and
 * announces zone.created or zone.updated. The store's first zone is given to
 * the shipped products made before it (pg_store_zone_first_products_sql()).
 *
 * @param int    $zone_id      0 creates one
 * @param array  $values       'name' and the four rates in minor units
 * @param array  $country_ids
 * @param array  $state_ids
 * @param int    $user_id      Who made the change
 * @param int    $products_given Set to the number of products the first zone
 *                             was given to, 0 for any other save
 * @return int  The zone's id, 0 when a query failed
 */
function pg_store_zone_save($zone_id, $values, $country_ids, $state_ids, $user_id, &$products_given = 0)
{
    $zone_id = (int) $zone_id;
    $created = ($zone_id < 1);
    $first = $created && !db_value("SELECT 1 FROM zones LIMIT 1");
    $products_given = 0;

    $parameters = array((string) $values['name']);

    foreach (pg_store_zone_rate_columns() as $column) {
        $parameters[] = max(0, (int) round((float) ($values[$column] ?? 0)));
    }

    $parameters[] = (int) $user_id;

    if (!$created) {
        $parameters[] = $zone_id;

        $saved = db_q(
            "UPDATE zones SET name = ?, base_rate = ?, primary_weight_rate = ?, secondary_weight_rate = ?, item_rate = ?, user = ?, timestamp = UNIX_TIMESTAMP()
            WHERE id = ?",
            $parameters);
    } else {
        $saved = db_q(
            "INSERT INTO zones (name, base_rate, primary_weight_rate, secondary_weight_rate, item_rate, user, timestamp)
            VALUES (?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())",
            $parameters);

        $zone_id = $saved ? (int) mysqli_insert_id(db::$con) : 0;
    }

    if (!$saved || ($zone_id < 1) || !pg_store_zone_save_links('zone', $zone_id, $country_ids, $state_ids)) {
        return 0;
    }

    if ($first) {
        if (!db_q(pg_store_zone_first_products_sql($zone_id))) {
            return 0;
        }

        $products_given = max(0, (int) mysqli_affected_rows(db::$con));

        if ($products_given > 0) {
            log_activity(lang(array('string' => 'The first shipping zone ({var:1}) was given to the products made before it: {var:2}.', 'vars' => array((string) $values['name'], $products_given))));
        }
    }

    pg_announce($created ? 'zone.created' : 'zone.updated', array('id' => $zone_id, 'name' => (string) $values['name']));

    return $zone_id;
}

/**
 * Deletes a shipping zone, its countries and states, and its place on the
 * shipping methods and products that named it; announces zone.deleted.
 *
 * @param int    $zone_id
 * @param string $name  For the event
 * @return bool  false when a query failed
 */
function pg_store_zone_delete($zone_id, $name = '')
{
    $zone_id = (int) $zone_id;

    foreach (array('zones_countries_xref', 'zones_states_xref', 'shipping_methods_zones_xref', 'products_zones_xref') as $table) {
        if (!db_q("DELETE FROM " . $table . " WHERE zone_id = ?", array($zone_id))) {
            return false;
        }
    }

    if (!db_q("DELETE FROM zones WHERE id = ?", array($zone_id))) {
        return false;
    }

    pg_announce('zone.deleted', array('id' => $zone_id, 'name' => (string) $name));

    return true;
}

/**
 * Creates or updates a tax zone and its countries and states, and announces
 * tax_zone.created or tax_zone.updated. Named taxes sent with it take the
 * place of the zone's own, and the zone's rate is what they come to.
 *
 * @param int    $tax_zone_id  0 creates one
 * @param string $name
 * @param float  $tax_rate     Percent, as parse_tax_rate() reads it
 * @param array  $country_ids
 * @param array  $state_ids
 * @param int    $user_id      Who made the change
 * @param array|null $taxes    pg_zone_taxes_typed()['taxes']; empty takes the names away, null leaves them
 * @return int  The tax zone's id, 0 when a query failed
 */
function pg_store_tax_zone_save($tax_zone_id, $name, $tax_rate, $country_ids, $state_ids, $user_id, $taxes = null)
{
    $tax_zone_id = (int) $tax_zone_id;
    $created = ($tax_zone_id < 1);

    if ($taxes) {
        $tax_rate = pg_zone_taxes_rate($taxes);
    }

    if ($created) {
        $saved = db_q(
            "INSERT INTO tax_zones (name, tax_rate, user, timestamp) VALUES (?, ?, ?, UNIX_TIMESTAMP())",
            array((string) $name, $tax_rate, (int) $user_id));

        $tax_zone_id = $saved ? (int) mysqli_insert_id(db::$con) : 0;
    } else {
        $saved = db_q(
            "UPDATE tax_zones SET name = ?, tax_rate = ?, user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array((string) $name, $tax_rate, (int) $user_id, $tax_zone_id));
    }

    if (!$saved || ($tax_zone_id < 1) || !pg_store_zone_save_links('tax_zone', $tax_zone_id, $country_ids, $state_ids)) {
        return 0;
    }

    if (($taxes !== null) && !pg_zone_taxes_save($tax_zone_id, $taxes)) {
        return 0;
    }

    // System Status names a shop whose own country has no tax zone.
    if (function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }

    pg_announce($created ? 'tax_zone.created' : 'tax_zone.updated', array('id' => $tax_zone_id, 'name' => (string) $name));

    return $tax_zone_id;
}

/**
 * Deletes a tax zone with its countries, states and named taxes; announces
 * tax_zone.deleted.
 *
 * @param int    $tax_zone_id
 * @param string $name  For the event
 * @return bool  false when a query failed
 */
function pg_store_tax_zone_delete($tax_zone_id, $name = '')
{
    $tax_zone_id = (int) $tax_zone_id;

    foreach (array('tax_zones_countries_xref', 'tax_zones_states_xref') as $table) {
        if (!pg_store_tax_area_take("DELETE FROM " . $table . " WHERE tax_zone_id = ?", array($tax_zone_id))) {
            return false;
        }
    }

    if (!pg_zone_taxes_delete($tax_zone_id)) {
        return false;
    }

    if (!db_q("DELETE FROM tax_zones WHERE id = ?", array($tax_zone_id))) {
        return false;
    }

    // System Status names a shop whose own country has no tax zone.
    if (function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }

    pg_announce('tax_zone.deleted', array('id' => $tax_zone_id, 'name' => (string) $name));

    return true;
}

/**
 * The tax and shipping zones that cover a whole country (owner, poll 29):
 * of the rows of pg_zone_whole_country_read() - a zone, a country it lists
 * that has states, and how many of that country's states the zone lists -
 * those that list none. Before the rule such a zone matched no buyer whose
 * state the site knows. Pure.
 *
 * @param array[] $rows kind ('tax' or 'shipping'), zone_id, zone_name,
 *                      country_name, country_code, named
 * @return array[] the same rows, those with no state named, in their order
 */
function pg_zone_whole_country_rows(array $rows)
{
    $whole = array();

    foreach ($rows as $row) {
        if ((int) ($row['named'] ?? 0) === 0) {
            $whole[] = $row;
        }
    }

    return $whole;
}

/**
 * One line of the notice for a pg_zone_whole_country_rows() row: "Tax zone
 * Domestic: Türkiye", "Shipping zone Domestic: Türkiye".
 *
 * @param array $row
 * @return string plain text
 */
function pg_zone_whole_country_line(array $row)
{
    $country = function_exists('pg_geo_country_label')
        ? pg_geo_country_label((string) ($row['country_name'] ?? ''), (string) ($row['country_code'] ?? ''))
        : (string) ($row['country_name'] ?? '');

    return lang(array(
        'string' => ((($row['kind'] ?? '') === 'tax') ? 'Tax zone {var:1}: {var:2}' : 'Shipping zone {var:1}: {var:2}'),
        'vars'   => array((string) ($row['zone_name'] ?? ''), $country),
    ));
}

/**
 * Every tax zone and shipping zone with a country it lists that has states,
 * with how many of that country's states the zone lists.
 *
 * @return array[] for pg_zone_whole_country_rows()
 */
function pg_zone_whole_country_read()
{
    $rows = array();
    $kinds = array(
        'tax'      => array('tax_zones', 'tax_zones_countries_xref', 'tax_zones_states_xref', 'tax_zone_id'),
        'shipping' => array('zones', 'zones_countries_xref', 'zones_states_xref', 'zone_id'),
    );

    foreach ($kinds as $kind => $tables) {
        list($zones, $countries_xref, $states_xref, $column) = $tables;

        foreach ((array) db_items("SELECT
                '" . $kind . "' AS kind,
                z.id AS zone_id,
                z.name AS zone_name,
                c.name AS country_name,
                c.code AS country_code,
                (SELECT COUNT(*) FROM " . $states_xref . " sx
                    INNER JOIN states s ON s.id = sx.state_id
                    WHERE (sx." . $column . " = z.id) AND (s.country_id = c.id)) AS named
            FROM " . $zones . " z
            INNER JOIN " . $countries_xref . " cx ON cx." . $column . " = z.id
            INNER JOIN countries c ON c.id = cx.country_id
            WHERE EXISTS (SELECT 1 FROM states s2 WHERE s2.country_id = c.id)
            ORDER BY z.id, c.name") as $row) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * Whether the upgrade steps run inside a new installation from a starter
 * site: the installation's state (data/temp/restore.json,
 * pg_restore_state_read()) owes the last steps of a starter language
 * (pg_install_owed_new()). Its starter zones were never used under the old
 * rule, so there is nothing to tell; a restored backup has no starter
 * language and is told. Pure.
 *
 * @param mixed $state pg_restore_state_read()
 * @return bool
 */
function pg_zone_whole_country_new_site($state)
{
    return is_array($state)
        && (($state['phase'] ?? '') === 'upgrade')
        && is_array($state['owed'] ?? null)
        && ((string) ($state['owed']['language'] ?? '') !== '');
}

/**
 * Tells the administrators once, the way a changed EU VAT rate is told
 * (pg_eu_vat_rate_notice_run()), which zones the update made cover a whole
 * country: a bell line zone_whole_country for role 0, a queued plain-text
 * mail to every enabled administrator with an address, and a Site Log line.
 * config_text zones_whole_country_told keeps it to once, so a second run of
 * the upgrade steps tells nothing. A site with no such zone, and a new
 * installation (pg_zone_whole_country_new_site()), are told nothing; the
 * new installation takes the mark all the same.
 *
 * @param bool $new_site pg_zone_whole_country_new_site()
 * @return int how many zone and country pairs were told, 0 for none
 */
function pg_zone_whole_country_notice_run($new_site = false)
{
    if (!function_exists('pg_config_text_claim') || !pg_config_text_claim('zones_whole_country_told', '', (string) time()) || $new_site) {
        return 0;
    }

    $rows = pg_zone_whole_country_rows(pg_zone_whole_country_read());

    if (!$rows) {
        return 0;
    }

    $lines = array_map('pg_zone_whole_country_line', $rows);
    $has_tax = in_array('tax', array_column($rows, 'kind'), true);

    if (function_exists('create_notification')) {
        $title = implode(', ', $lines);

        create_notification(array(
            'action'      => 'zone_whole_country',
            'type'        => 'warning',
            'title'       => (mb_strlen($title, 'UTF-8') > 256) ? (mb_substr($title, 0, 255, 'UTF-8') . '…') : $title,
            'order_total' => $has_tax ? 'tax' : 'shipping',
            'user'        => 'system',
        ));
    }

    pg_zone_whole_country_mail($lines);

    log_activity(lang(array('string' => 'An update made {var:1} zone(s) that list a country and none of its states cover the whole country.', 'vars' => array(count($rows)))), 'UNKNOWN');

    return count($rows);
}

/**
 * The mail of pg_zone_whole_country_notice_run(): one plain-text message to
 * every enabled administrator with an address, through the mail queue.
 *
 * @param string[] $lines pg_zone_whole_country_line()
 * @return void
 */
function pg_zone_whole_country_mail(array $lines)
{
    $addresses = array_values(array_unique(array_filter(array_map('strval', (array) db_values(
        "SELECT user_email FROM user WHERE user_role = '0'" . pg_user_enabled_sql()
    )), 'validate_email_address')));

    if (!$addresses || !function_exists('email') || !defined('EMAIL_ADDRESS')) {
        return;
    }

    $body = lang('An update of the software changed what these zones cover: a zone that lists a country and none of its states now covers the whole country, for an address whose state no zone names. Before, it matched no buyer whose state the site knows.') . "\n\n"
        . implode("\n", $lines) . "\n\n"
        . lang('A zone that names the buyer\'s state still comes first. To keep a zone to some states, choose them in the zone (Shipping › All Tax Zones, All Shipping Zones).');

    foreach ($addresses as $address) {
        try {
            email(array(
                'to'                 => $address,
                'from_name'          => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject'            => lang('Zones now cover whole countries'),
                'format'             => 'plain_text',
                'body'               => $body,
                'type'               => 'system',
                'queue'              => true,
            ));
        } catch (\Throwable $e) {
            // A refused message leaves the others to go.
        }
    }
}
