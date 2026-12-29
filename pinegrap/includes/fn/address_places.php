<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The country, the state and the type of an address typed on a site page, held
 * against the lists its form offers. Loaded by the pages that save such an address.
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
 * Marks an address type that is neither residential nor business, which the
 * database would cut to an empty one, a country that is not in the site's
 * countries, and a state that is none of its country's, so the form comes back
 * instead of an address no tax or shipping zone can match. A state typed by its name (the box a browser
 * without JavaScript shows) is taken by its code. An empty field is left to
 * the required checks, and one that already carries an error keeps it.
 *
 * Asked after the required fields: a required check takes back the error of a
 * field that holds a value.
 *
 * @param  object $liveform
 * @param  string $prefix 'billing_', 'shipping_12_', 'business_' or ''
 * @return void
 */
function pg_address_liveform_places($liveform, $prefix = '')
{
    $type = $liveform->get_field_value($prefix . 'address_type');

    if (is_scalar($type) && !in_array((string) $type, array('', 'residential', 'business'), true)) {
        $liveform->mark_error($prefix . 'address_type', lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => lang('Address Type'))));
    }

    $country = $liveform->get_field_value($prefix . 'country');
    $state = $liveform->get_field_value($prefix . 'state');

    if (!is_scalar($country) || ((string) $country === '')) {
        return;
    }

    if (!db_value("SELECT id FROM countries WHERE code = '" . e((string) $country) . "' LIMIT 1")) {
        if (!$liveform->check_field_error($prefix . 'country')) {
            $liveform->mark_error($prefix . 'country', lang('The country is not one of the store\'s countries.'));
        }

        return;
    }

    if (!is_scalar($state) || (trim((string) $state) === '') || $liveform->check_field_error($prefix . 'state')) {
        return;
    }

    $code = pg_state_code_among((array) db_items(
        "SELECT states.code, states.name FROM states
        INNER JOIN countries ON countries.id = states.country_id
        WHERE countries.code = '" . e((string) $country) . "'
        ORDER BY states.id"), $state);

    if ($code === null) {
        $liveform->mark_error($prefix . 'state', lang('The state is not one of the country\'s states in the store.'));
    } elseif ($code !== (string) $state) {
        $liveform->assign_field_value($prefix . 'state', $code);
    }
}
