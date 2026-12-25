<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Shipping zones that no shipping method serves. The checkout offers a
 * method only through its zones, so an address that only such a zone covers
 * is refused like one in no zone. The zones list, the zone form, the
 * shipping method screens, the dashboard's greeting, the set-up step "Taxes
 * and shipping" and the API's zones all ask here.
 *
 * Which method serves a zone is pg_shipping_method_serves_where()
 * (includes/fn/commerce_settings_fold.php), the condition Site Settings
 * asks too.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

/**
 * The condition that a shipping method serves the zone of the row read, for
 * a query on zones.
 *
 * @param int    $except_method_id a method left out, 0 for none: what the
 *                                 zone has once that method is deleted
 * @param string $now              SQL of the present time
 * @return string
 */
function pg_zone_served_sql($except_method_id = 0, $now = 'NOW()')
{
    return 'EXISTS(SELECT 1 FROM shipping_methods_zones_xref'
        . ' INNER JOIN shipping_methods ON shipping_methods.id = shipping_methods_zones_xref.shipping_method_id'
        . ' WHERE shipping_methods_zones_xref.zone_id = zones.id AND ' . pg_shipping_method_serves_where($now)
        . (((int) $except_method_id > 0) ? ' AND shipping_methods.id <> ' . (int) $except_method_id : '') . ')';
}

/**
 * The query of the zones that can match an address and that no method
 * serves, by name. A zone without a country is left out: it matches no
 * address whatever serves it, and has a word of its own.
 *
 * @param int    $except_method_id pg_zone_served_sql()
 * @param string $now              SQL of the present time
 * @return string
 */
function pg_zone_unserved_sql($except_method_id = 0, $now = 'NOW()')
{
    return 'SELECT zones.id, zones.name FROM zones WHERE zones.id IN (' . pg_product_zones_reaching_sql() . ')'
        . ' AND NOT ' . pg_zone_served_sql($except_method_id, $now) . ' ORDER BY zones.name, zones.id';
}

/**
 * The same zones, only those that hold a shipped product on sale: a buyer
 * can meet no other. The product is read with LIMIT 1 and not with EXISTS,
 * which MariaDB turns into a join over every product of every zone (half a
 * second with 100,000 products).
 *
 * @param string $live_sql pg_catalog_bin_live_sql('products')
 * @param string $now      SQL of the present time
 * @return string
 */
function pg_zone_unserved_on_sale_sql($live_sql, $now = 'NOW()')
{
    return 'SELECT zones.id, zones.name FROM zones WHERE zones.id IN (' . pg_product_zones_reaching_sql() . ')'
        . ' AND NOT ' . pg_zone_served_sql(0, $now)
        . ' AND (SELECT products.id FROM products_zones_xref INNER JOIN products ON products.id = products_zones_xref.product_id'
        . " WHERE products_zones_xref.zone_id = zones.id AND products.enabled = '1' AND products.shippable = '1'" . $live_sql . ' LIMIT 1) IS NOT NULL'
        . ' ORDER BY zones.name, zones.id';
}

/**
 * The zones no method serves.
 *
 * @param int $except_method_id a method to leave out, 0 for none
 * @return array zone id => name; empty while the store does not ship
 */
function pg_zone_unserved($except_method_id = 0)
{
    return pg_product_list_ships() ? array_column((array) db_items(pg_zone_unserved_sql($except_method_id)), 'name', 'id') : array();
}

/**
 * The zones no method serves that hold goods on sale, for the dashboard's
 * greeting and the set-up step.
 *
 * @return array|null zones (their names), method_set (a method reaches a
 *                    country), method_protected (none does, and a Protected
 *                    one would); null while the store does not ship
 */
function pg_zone_unserved_on_sale()
{
    if (!pg_product_list_ships()) {
        return null;
    }

    $zones = array_column((array) db_items(pg_zone_unserved_on_sale_sql(pg_catalog_bin_live_sql('products'))), 'name');

    $method_set = $zones && db_value(pg_shipping_method_reaches_sql());

    return array('zones' => $zones, 'method_set' => $method_set, 'method_protected' => $zones && !$method_set && pg_shipping_method_protected_reaches());
}

/**
 * The zones a change left without a method: served before it and not after.
 * Pure.
 *
 * @param array $before pg_zone_unserved() before the change
 * @param array $after  pg_zone_unserved() after it
 * @return string[] names
 */
function pg_zone_left_names(array $before, array $after)
{
    return array_values(array_diff_key($after, $before));
}

/**
 * Zone names for a sentence: the first five, then how many more. Pure.
 *
 * @param string[] $names
 * @return string not escaped
 */
function pg_zone_names_text(array $names)
{
    $more = count($names) - 5;

    return implode(', ', array_slice($names, 0, 5)) . (($more > 0) ? ' +' . $more : '');
}

/**
 * The sentence that names the zones a shipping method's change or delete
 * leaves without one, or ''.
 *
 * @param string[] $names     pg_zone_left_names()
 * @param bool     $protected whether the method is Protected now, which is
 *                            then why it leaves them
 * @return string not escaped
 */
function pg_zone_left_text(array $names, $protected = false)
{
    if (!$names) {
        return '';
    }

    return lang(array('string' => 'Shipping zones left without a shipping method: {var:1}. The checkout refuses an address that only they cover.', 'vars' => array(pg_zone_names_text($names)))) . ($protected ? ' ' . pg_shipping_method_protected_text() : '');
}

/**
 * What a zone no method serves means.
 *
 * @return string not escaped
 */
function pg_zone_no_method_text()
{
    return lang('No enabled shipping method serves this zone, so the checkout refuses an address that only this zone covers.') . ' ' . lang('A method past its end time counts as none.') . ' ' . pg_shipping_method_protected_text();
}

/**
 * The No method pill of All Shipping Zones, on a line of its own under the
 * name as the No country pill is.
 *
 * @return string HTML
 */
function pg_zone_no_method_pill()
{
    return '<div class="mt-1"><span class="pg-pill pg-tone-amber" title="' . h(pg_zone_no_method_text()) . '">' . h(lang('No method')) . '</span></div>';
}

/**
 * The No method mark of the zone form, under the No country mark, with the
 * way to the methods.
 *
 * @param bool $hidden whether no country is chosen, which is said first
 * @return string HTML
 */
function pg_zone_no_method_mark($hidden)
{
    return '<div class="form-text d-flex flex-wrap align-items-center gap-2' . ($hidden ? ' d-none' : '') . '" id="zone_method_warning" role="status">'
        . '<span class="pg-pill pg-tone-amber">' . h(lang('No method')) . '</span>'
        . '<span>' . h(pg_zone_no_method_text()) . '</span>'
        . '<a href="view_shipping_methods.php">' . h(lang('All Shipping Methods')) . '</a>'
        . '</div>';
}

/**
 * The warning a zone's save leaves for the zones list when no method serves
 * the zone, else ''.
 *
 * @param int $zone_id
 * @return string not escaped
 */
function pg_zone_no_method_notice($zone_id)
{
    return array_key_exists((int) $zone_id, pg_zone_unserved()) ? pg_zone_no_method_text() : '';
}
