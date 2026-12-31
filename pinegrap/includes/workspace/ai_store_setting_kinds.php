<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the store's settings an assistant proposes: shipping methods,
 * shipping zones, tax zones, countries, states, arrival dates, ship date
 * adjustments, verified addresses, referral sources, currencies and the
 * exchange rate refresh. Each is a kind of ws_change_types(), joined through
 * ws_ai_store_kinds(), so Pinegrap AI proposes it with propose_change and an
 * application (Claude) with workspace.changes.propose.
 *
 * A change is checked by the store.* routes' own checks (the *_prepare()
 * functions of includes/api/resources/store*.php, their refusal caught) and
 * written by the functions those routes write with (pg_store_*_save(),
 * pg_shipping_method_save() and their deletes), so both refuse and store the
 * same things and announce the same events.
 *
 * A tax zone, a currency and the rate refresh are asked every time
 * (ask_always, every field tier 3), and so is a delete, an amount and a
 * switch that takes itself off another record.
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
 * The permissions the store.* routes ask: orders:read to read a setting,
 * store:write to change one. Pure.
 *
 * @return array read, write
 */
function ws_ai_setting_scopes()
{
    return array('read' => 'orders:read', 'write' => 'store:write');
}

/**
 * The settings by kind, as ws_change_types() holds a kind. A field is named
 * as its route names it; a column starting with "__" is read by
 * ws_ai_setting_record_of(). Lists are lines: a zone's states "TR:34", a
 * cut-off "12: 2026-12-20T14:00", a zone's tax "GST: 5", a base rate tier "0: 1500".
 *
 * @return array[]
 */
function ws_ai_setting_kinds()
{
    $text = function ($label, $column, $most = 50) {
        return array('text', $most, $label, $column);
    };
    $bool = function ($label, $column) {
        return array('bool', 0, $label, $column);
    };
    $money = function ($label, $column) {
        return array('money', 2147483647, $label, $column);
    };
    $lines = function ($label, $column, $most, $longest) {
        return array('lines', array($most, $longest), $label, $column);
    };
    $id = function ($label, $column) {
        return array('int', array(1, 2147483647), $label, $column);
    };
    $areas = function ($countries, $states) use ($lines) {
        return array(
            'country_codes' => $lines($countries, '__country_codes', 300, 50),
            'states'        => $lines($states, '__states', 1000, 101),
        );
    };
    $areas_guide = 'country_codes and states (each "country code:state code", e.g. TR:34) are whole lists that replace the stored ones; a country with none of its states listed is covered whole';
    $actions = array('create', 'update', 'delete');

    $kinds = array(
        'shipping_method' => array(
            'label'    => lang('Shipping Method'),
            'area'     => 'shipping',
            'table'    => 'shipping_methods',
            'actions'  => $actions,
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'                       => $text(lang('Display Name'), 'name'),
                'description'                => $text(lang('Display Message'), 'description', 255),
                'code'                       => $text(lang('Code'), 'code'),
                'enabled'                    => $bool(lang('Enabled this shipping method'), '__enabled'),
                'protected'                  => $bool(lang('Protected'), 'protected'),
                'available_from'             => $text(lang('Start Time'), '__available_from', 16),
                'available_until'            => $text(lang('End Time'), '__available_until', 16),
                'offered_on'                 => $lines(lang('Offered on'), '__offered_on', 7, 9),
                'street_address'             => $bool(lang('Allow Street Address'), 'street_address'),
                'po_box'                     => $bool(lang('Allow PO Box'), 'po_box'),
                'base_rates'                 => $lines(lang('Base Rate'), '__base_rates', 4, 24),
                'primary_weight_rate'        => $money(lang('Primary Weight Rate'), 'primary_weight_rate'),
                'secondary_weight_rate'      => $money(lang('Secondary Weight Rate'), 'secondary_weight_rate'),
                'item_rate'                  => $money(lang('Item Rate'), 'item_rate'),
                'first_item_excluded'        => $lines(lang('First item not charged'), '__first_item_excluded', 3, 16),
                'realtime_service'           => array('enum', array_merge(array(''), pg_shipping_method_services()), lang('Live rate service'), 'service'),
                'realtime_rate'              => $bool(lang('Real-Time Rate'), 'realtime_rate'),
                'label_driver'               => $text(lang('Label service'), 'label_driver', 32),
                'label_service'              => $text(lang('Label service code'), 'label_service', 64),
                'handling_days'              => array('int', array(0, 65535), lang('Handling Time'), 'handle_days'),
                'handling_on'                => $lines(lang('Handled on'), '__handling_on', 7, 3),
                'transit_days'               => array('int', array(0, 65535), lang('Base Transit Time'), 'base_transit_days'),
                'transit_on'                 => $lines(lang('In transit on'), '__transit_on', 7, 3),
                'transit_on_saturday'        => $bool(lang('Transit on Saturday'), 'transit_on_saturday'),
                'transit_on_sunday'          => $bool(lang('Transit on Sunday'), 'transit_on_sunday'),
                'adjust_transit_for_country' => $bool(lang('Adjust Transit for Country'), 'adjust_transit'),
                'end_of_day'                 => $text(lang('End of Day Time'), '__end_of_day', 5),
                'carrier_title'              => $text(lang('Carrier Title'), 'carrier_title', 255),
                'carrier_tax_number'         => $text(lang('Carrier tax number'), 'carrier_vkn', 32),
                'zone_ids'                   => $lines(lang('Allowed Zones'), '__zone_ids', 500, 10),
                'excluded_transit_dates'     => $lines(lang('Excluded Dates'), '__excluded_transit_dates', 1000, 10),
            ),
            // Whether and when it is offered, who may pick it (protected) and
            // what a buyer is charged for it.
            'tier3'    => array('enabled', 'protected', 'available_from', 'available_until', 'realtime_service', 'realtime_rate', 'label_driver', 'label_service'),
            'guide'    => 'How an order is shipped and what it costs. available_from and available_until are YYYY-MM-DD HH:MM, "" for always. offered_on: weekdays "mon" or "mon 14:00" (until that time). base_rates: tiers "from subtotal: rate" in minor units, the first from 0 ("0: 1500", "50000: 0"). first_item_excluded: primary_weight, secondary_weight, item. handling_on and transit_on: mon to sun. zone_ids: shipping zone ids, one a line; in no zone it ships nowhere',
        ),
        'shipping_zone' => array(
            'label'    => lang('Shipping Zone'),
            'area'     => 'shipping',
            'table'    => 'zones',
            'actions'  => $actions,
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'                  => $text(lang('Shipping Zone Name'), 'name'),
                'base_rate'             => $money(lang('Base Rate'), 'base_rate'),
                'primary_weight_rate'   => $money(lang('Primary Weight Rate'), 'primary_weight_rate'),
                'secondary_weight_rate' => $money(lang('Secondary Weight Rate'), 'secondary_weight_rate'),
                'item_rate'             => $money(lang('Item Rate'), 'item_rate'),
            ) + $areas(lang('Allowed Countries'), lang('Allowed States')),
            'guide'    => 'The rates it adds to a shipping method\'s for an address in it. ' . $areas_guide,
        ),
        'tax_zone' => array(
            'label'      => lang('Tax Zone'),
            'area'       => 'shipping',
            'table'      => 'tax_zones',
            'actions'    => $actions,
            'required'   => array('name'),
            'names'      => array('name'),
            'fields'     => array(
                'name' => $text(lang('Tax Zone Name'), 'name'),
                'rate' => array('decimal', array(0, 100, 3, false), lang('Rate') . ' (%)', 'tax_rate'),
                'taxes' => $lines(lang('Taxes'), '__taxes', 100, 70),
            ) + $areas(lang('Countries'), lang('States')),
            'ask_always' => true,
            'guide'      => 'rate is a percentage, needed for a new one without taxes. taxes: the named taxes it is the sum of, one a line, "name: rate" ("GST: 5", "QST: 9.975"), a whole list; a zone that has them is changed with taxes, not with rate. ' . $areas_guide,
        ),
        'country' => array(
            'label'    => lang('Country'),
            'area'     => 'shipping',
            'table'    => 'countries',
            'actions'  => $actions,
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'                    => $text(lang(array('string' => '{var:1} Name', 'vars' => lang('Country'))), 'name'),
                'code'                    => $text(lang('Code'), 'code'),
                'zip_code_required'       => $bool(lang('Zip Code Required'), 'zip_code_required'),
                'transit_adjustment_days' => array('int', array(0, 999999999), lang('Extra Delivery Days'), 'transit_adjustment_days'),
                'default'                 => $bool(lang('Selected by Default'), 'default_selected'),
            ),
            // The switch comes off the country that had it.
            'tier3'    => array('default'),
            'guide'    => 'A country an address can name; a new one needs name and code (ISO). delete takes its states and its places in zones too',
        ),
        'state' => array(
            'label'    => lang('State'),
            'area'     => 'shipping',
            'table'    => 'states',
            'actions'  => $actions,
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'       => $text(lang(array('string' => '{var:1} Name', 'vars' => lang('State'))), 'name'),
                'code'       => $text(lang('State Code'), 'code'),
                'country_id' => $id(lang('Country'), 'country_id'),
            ),
            // A move takes the state out of its shipping and tax zones.
            'tier3'    => array('country_id'),
            'guide'    => 'A state or province; a new one needs name, code and country_id. Moved to another country or deleted, it leaves its shipping and tax zones',
        ),
        'arrival_date' => array(
            'label'    => lang('Arrival Date'),
            'area'     => 'shipping', 'hint' => 'a delivery day at checkout',
            'table'    => 'arrival_dates',
            'actions'  => $actions,
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'                        => $text(lang(array('string' => '{var:1} Name', 'vars' => lang('Arrival Date'))), 'name'),
                'description'                 => $text(lang(array('string' => '{var:1} Description', 'vars' => lang('Arrival Date'))), 'description', 255),
                'code'                        => $text(lang('Arrival Date Code'), 'code'),
                'arrival_date'                => array('date', 0, lang('Arrival Date'), 'arrival_date'),
                'enabled'                     => $bool(lang('Enable this Arrival Date'), '__enabled'),
                'start_date'                  => array('date', 0, lang('Start Date'), 'start_date'),
                'end_date'                    => array('date', 0, lang('End Date'), 'end_date'),
                'default'                     => $bool(lang('Selected by Default'), 'default_selected'),
                'sort_order'                  => array('int', array(-32768, 32767), lang('Sorting'), 'sort_order'),
                'custom'                      => $bool(lang('Display Custom Field'), 'custom'),
                'custom_maximum_arrival_date' => array('date', 0, lang('Latest Allowed Arrival Date'), 'custom_maximum_arrival_date'),
                'shipping_cutoffs'            => $lines(lang('Shipping Cut-offs'), '__shipping_cutoffs', 100, 40),
            ),
            'tier3'    => array('default'),
            'guide'    => 'A day checkout offers for the arrival; a new one needs name, start_date and end_date (the days it is offered). shipping_cutoffs is the whole list, each "shipping method id: YYYY-MM-DDTHH:MM"',
        ),
        'ship_date_adjustment' => array(
            'label'    => lang('Ship Date Adjustment'),
            'area'     => 'shipping', 'hint' => 'by postal code',
            'table'    => 'ship_date_adjustments',
            'actions'  => $actions,
            'required' => array('zip_code_prefix'),
            'names'    => array('zip_code_prefix'),
            'fields'   => array(
                'zip_code_prefix'    => $text(lang('Zip Code Prefix'), 'zip_code_prefix', 3),
                'shipping_method_id' => $id(lang('Shipping Method'), 'shipping_method_id'),
                'days'               => array('int', array(1, 999), lang('Days'), '__days'),
                'direction'          => array('enum', array('earlier', 'later'), lang('Direction'), '__direction'),
            ),
            'guide'    => 'Moves the ship date for postal codes that start with zip_code_prefix (three characters); a new one needs shipping_method_id and days, later when direction is left out',
        ),
        'verified_address' => array(
            'label'    => lang('Verified Shipping Address'),
            'area'     => 'shipping',
            'table'    => 'verified_shipping_addresses',
            'actions'  => $actions,
            'required' => array('address_1'),
            'names'    => array('company', 'address_1'),
            'fields'   => array(
                'company'   => $text(lang('Company'), 'company'),
                'address_1' => $text(lang('Address 1'), 'address_1', pg_verified_address_line_length()),
                'address_2' => $text(lang('Address 2'), 'address_2', pg_verified_address_line_length()),
                'city'      => $text(lang('City'), 'city'),
                'state_id'  => $id(lang('State'), 'state_id'),
                'zip_code'  => $text(lang('Zip Code'), 'zip_code'),
            ),
            'guide'    => 'A new one needs address_1, city, state_id and zip_code',
        ),
        'referral_source' => array(
            'label'    => lang('Referral Source'),
            'area'     => 'orders', 'hint' => 'heard of us from',
            'table'    => 'referral_sources',
            'actions'  => $actions,
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'       => $text(lang('Referral Source Name'), 'name'),
                'code'       => $text(lang('Referral Source Code'), 'code'),
                'sort_order' => array('int', array(0, 999), lang('Sort Order'), 'sort_order'),
            ),
            'guide'    => 'An answer to "how did you hear of us"; a new one needs name and code',
        ),
        'currency' => array(
            'label'      => lang('Currency'),
            'area'       => 'shipping',
            'table'      => 'currencies',
            'actions'    => $actions,
            'required'   => array('name'),
            'names'      => array('name'),
            'fields'     => array(
                'name'          => $text(lang(array('string' => '{var:1} Name', 'vars' => lang('Currency'))), 'name', 100),
                'code'          => array('code', 3, lang('Code'), 'code'),
                'symbol'        => $text(lang('Symbol'), '__symbol', 10),
                'exchange_rate' => array('decimal', array(0, 9999999999, 8, false), lang('Exchange Rate'), 'exchange_rate'),
                'base'          => $bool(lang('Base Currency'), 'base'),
                'keep_rate'     => $bool(lang('Keep my rate'), 'keep_rate'),
            ),
            'ask_always' => true,
            'guide'      => 'exchange_rate is how much of it one unit of the base currency buys; a new one needs name, code and exchange_rate. base true makes it the currency every price is kept and charged in. keep_rate true: rate updates leave its rate alone (never for the base). For today\'s rates of all of them propose exchange_rates instead',
        ),
        'exchange_rates' => array(
            'label'      => lang('Exchange Rates'),
            'area'       => 'shipping', 'hint' => 'refresh all',
            'table'      => 'currencies',
            'actions'    => array('create'),
            'required'   => array('refresh'),
            'names'      => array(),
            'fields'     => array(
                'refresh' => $bool(lang('Update all from the exchange rate services'), ''),
            ),
            'ask_always' => true,
            'guide'      => 'create with refresh true runs Update Exchange Rates: every currency gets today\'s rate, except those with keep_rate',
        ),
    );

    foreach ($kinds as $key => $kind) {
        // A payment or a tax setting has no field a leave may let through.
        if (!empty($kind['ask_always'])) {
            $kind['tier3'] = array_keys($kind['fields']);
        }

        // A list reads back in the order its table gives it, so an Undo
        // could not tell it from one changed since: asked every time.
        foreach ($kind['fields'] as $name => $field) {
            if ($field[0] === 'lines') {
                $kind['tier3'][] = $name;
            }
        }

        if ($key !== 'exchange_rates') {
            $kind['guide'] .= '. Find the id with search_records (type ' . $key . ')';
        }

        $kinds[$key] = $kind + array('right' => 'ecommerce', 'tag' => '', 'scope' => ws_ai_setting_scopes()['read']);
    }

    return $kinds;
}

/**
 * Whether a kind is one of the store's settings.
 *
 * @param string $type
 * @return bool
 */
function ws_ai_setting_is($type)
{
    static $keys = null;

    if ($keys === null) {
        $keys = array_flip(array_keys(ws_ai_setting_kinds()));
    }

    return isset($keys[(string) $type]);
}

/**
 * Runs a function of the store.* routes outside an API request: what it
 * returns, or the message of the refusal it answers with.
 *
 * @param callable $call
 * @return array value, error
 */
function ws_ai_setting_call($call)
{
    ws_report_ai_api_load();

    $was = api_send_capture();
    api_send_capture(true);

    try {
        return array('value' => call_user_func($call), 'error' => '');
    } catch (ApiAnswerCaptured $answer) {
        $message = is_array($answer->body) ? (string) ($answer->body['error']['message'] ?? '') : '';

        return array('value' => null, 'error' => ($message !== '') ? $message : lang('The record could not be saved.'));
    } finally {
        api_send_capture($was);
    }
}

/**
 * Loads the functions of the store.* routes this file calls.
 *
 * @return void
 */
function ws_ai_setting_load()
{
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store_regions.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store_lookups.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store_currencies.php');
}

/**
 * A list line "left<separator>right" as its two parts, the right one ''
 * when there is none. Pure.
 *
 * @param mixed  $line
 * @param string $separator
 * @return string[]
 */
function ws_ai_setting_pair($line, $separator)
{
    $parts = explode($separator, (string) $line, 2);

    return array(trim($parts[0]), trim($parts[1] ?? ''));
}

/**
 * A change's values as the setting's route takes them: the lines of a list
 * as its objects. A line that cannot be read is handed over as one the
 * route's check refuses in its own words. Pure but for the site's clock.
 *
 * @param array $values
 * @return array
 */
function ws_ai_setting_params($values)
{
    $number = function ($text) {
        return preg_match('/^\d{1,10}$/', (string) $text) ? (int) $text : null;
    };
    $lines = array(
        'states' => function ($line) {
            list($country, $code) = ws_ai_setting_pair($line, ':');

            return array('country_code' => $country, 'code' => $code);
        },
        // The rate stands after the last colon; a line without one is a rate.
        'taxes' => function ($line) {
            $at = strrpos((string) $line, ':');

            return array(
                'name' => ($at === false) ? '' : trim(substr((string) $line, 0, $at)),
                'rate' => trim(($at === false) ? (string) $line : substr((string) $line, $at + 1)),
            );
        },
        'shipping_cutoffs' => function ($line) {
            list($method, $moment) = ws_ai_setting_pair($line, ':');

            return array('shipping_method_id' => $method, 'date_and_time' => $moment);
        },
        'offered_on' => function ($line) {
            list($day, $until) = ws_ai_setting_pair($line, ' ');

            return array('day' => strtolower($day), 'until' => ($until === '') ? null : $until);
        },
        'base_rates' => function ($line) use ($number) {
            list($from, $rate) = ws_ai_setting_pair($line, ':');

            return array('from_subtotal' => $number($from), 'rate' => $number($rate));
        },
        'zone_ids' => function ($line) use ($number) {
            return $number(ltrim((string) $line, '#'));
        },
        'handling_on' => 'strtolower',
        'transit_on'  => 'strtolower',
    );
    $params = (array) $values;

    foreach ($lines as $name => $read) {
        if (isset($params[$name])) {
            $params[$name] = array_map($read, array_values((array) $params[$name]));
        }
    }

    if (isset($params['first_item_excluded'])) {
        $named = array_map('strtolower', (array) $params['first_item_excluded']);
        $params['first_item_excluded'] = array();

        foreach (array('primary_weight', 'secondary_weight', 'item') as $key) {
            $params['first_item_excluded'][$key] = in_array($key, $named, true);
        }
    }

    foreach (array('available_from', 'available_until') as $name) {
        if (isset($params[$name]) && ($params[$name] !== '')) {
            $params[$name] = strtotime((string) $params[$name]);
        }
    }

    return $params;
}

/**
 * The words a change's values are refused with before the route's check,
 * for what the route's own input reading would have refused. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values
 * @return string '' when they may go on
 */
function ws_ai_setting_refusal($type, $action, $values)
{
    if ($type === 'exchange_rates') {
        return !empty($values['refresh']) ? '' : lang(array('string' => '{var:1} is required', 'vars' => array('refresh')));
    }

    foreach (array('available_from', 'available_until') as $name) {
        $value = (string) ($values[$name] ?? '');

        if (($value !== '') && (ws_change_value(array('datetime'), $value) === null)) {
            return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => $name));
        }
    }

    foreach ((array) ($values['first_item_excluded'] ?? array()) as $key) {
        if (!in_array(strtolower((string) $key), array('primary_weight', 'secondary_weight', 'item'), true)) {
            return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => 'first_item_excluded'));
        }
    }

    return '';
}

/**
 * A new or changed setting checked by its route's own check, before
 * anything is written: what that check hands the write, or its refusal.
 *
 * @param string     $type
 * @param array|null $record the stored row, null for a new one
 * @param array      $values
 * @param int        $user_id
 * @return array value, error
 */
function ws_ai_setting_prepare($type, $record, $values, $user_id)
{
    $refusal = ws_ai_setting_refusal($type, is_array($record) ? 'update' : 'create', $values);

    if ($refusal !== '') {
        return array('value' => null, 'error' => $refusal);
    }

    $params = ws_ai_setting_params($values);

    return ws_ai_setting_call(function () use ($type, $record, $params, $user_id) {
        ws_ai_setting_load();

        switch ($type) {
            case 'shipping_method':
                return api_store_shipping_method_write_prepare($params, $record);
            case 'shipping_zone':
                return api_store_zone_write_prepare('zone', $params, $record);
            case 'tax_zone':
                return api_store_zone_write_prepare('tax_zone', $params, $record);
            case 'country':
                return api_store_country_prepare($params, $record);
            case 'state':
                return api_store_state_prepare($params, $record);
            case 'arrival_date':
                return api_store_arrival_date_prepare($params, $record, $user_id);
            case 'ship_date_adjustment':
                return api_store_ship_date_adjustment_prepare($params, $record);
            case 'verified_address':
                return api_store_verified_address_prepare($params, $record);
            case 'referral_source':
                return api_store_referral_source_prepare($params, $record);
            case 'currency':
                return api_store_currency_prepare($params, $record, false);
        }

        return array();
    });
}

/**
 * ws_change_check() for a setting: asked when it is proposed and again when
 * it is applied. A delete is refused only where its route refuses it.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_setting_check($viewer, $type, $action, $record, $values)
{
    if (($action !== 'create') && !is_array($record)) {
        return lang('That record could not be found.');
    }

    if ($action === 'delete') {
        if ($type !== 'currency') {
            return '';
        }

        $done = ws_ai_setting_call(function () use ($record) {
            ws_ai_setting_load();

            return api_store_currency_delete_refusal($record)[1];
        });

        return ($done['error'] !== '') ? $done['error'] : (string) $done['value'];
    }

    return ws_ai_setting_prepare($type, ($action === 'create') ? null : $record, (array) $values, (int) ($viewer['id'] ?? 0))['error'];
}

/**
 * Writes what ws_ai_setting_prepare() checked, with the function its route
 * writes with.
 *
 * @param string $type
 * @param array  $prepared
 * @param int    $user_id
 * @return int the setting's id, 0 when it could not be saved
 */
function ws_ai_setting_save($type, $prepared, $user_id)
{
    $id = (int) ($prepared['id'] ?? 0);
    $values = $prepared['values'] ?? array();

    switch ($type) {
        case 'shipping_method':
            return (int) pg_shipping_method_save($id, $prepared['columns'], $prepared['zone_ids'], $prepared['dates'], $user_id);
        case 'shipping_zone':
            return (int) pg_store_zone_save($id, $prepared['data'], $prepared['country_ids'], $prepared['state_ids'], $user_id);
        case 'tax_zone':
            return (int) pg_store_tax_zone_save($id, $prepared['data']['name'], $prepared['data']['tax_rate'], $prepared['country_ids'], $prepared['state_ids'], $user_id, $prepared['data']['taxes']);
        case 'country':
            return (int) pg_store_country_save($id, $values, $user_id);
        case 'state':
            return (int) pg_store_state_save($id, $values, $user_id);
        case 'arrival_date':
            $saved = (int) pg_store_arrival_date_save($id, $values);

            return (($saved > 0) && ($prepared['cutoffs'] !== null) && !pg_store_arrival_date_cutoffs_save($saved, $prepared['cutoffs'])) ? 0 : $saved;
        case 'ship_date_adjustment':
            return (int) pg_store_ship_date_adjustment_save($id, $values['zip_code_prefix'], $values['shipping_method_id'], $prepared['adjustment'], $user_id);
        case 'verified_address':
            return (int) pg_store_verified_address_save($id, $values, $user_id);
        case 'referral_source':
            return (int) pg_store_referral_source_save($id, $values, $user_id);
        case 'currency':
            return (int) pg_base_move_save($id, $values, $user_id, $prepared['kept'])['id'];
    }

    return 0;
}

/**
 * Deletes a setting with the function its route deletes with.
 *
 * @param string $type
 * @param array  $record
 * @return bool
 */
function ws_ai_setting_delete($type, $record)
{
    $id = (int) $record['id'];
    $name = (string) ($record['name'] ?? '');

    switch ($type) {
        case 'shipping_method':
            return (bool) pg_shipping_method_delete($id, $name);
        case 'shipping_zone':
            return (bool) pg_store_zone_delete($id, $name);
        case 'tax_zone':
            return (bool) pg_store_tax_zone_delete($id, $name);
        case 'country':
            return (bool) pg_store_country_delete($id);
        case 'state':
            return (bool) pg_store_state_delete($id);
        case 'arrival_date':
            return (bool) pg_store_arrival_date_delete($id);
        case 'ship_date_adjustment':
            return (bool) pg_store_ship_date_adjustment_delete($id);
        case 'verified_address':
            return (bool) pg_store_verified_address_delete($id);
        case 'referral_source':
            return (bool) pg_store_referral_source_delete($id);
        case 'currency':
            return (bool) pg_store_currency_delete($id);
    }

    return false;
}

/**
 * A setting made, changed or deleted by the person who applies the change,
 * checked again against what is stored now. The stored pages show prices
 * and currencies, so they are made old, as a write through the route or a
 * settings screen makes them.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_setting_write($viewer, $type, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $user_id = (int) $viewer['id'];
    $renamed = '';

    if (($action !== 'create') && ($id <= 0)) {
        return array('ok' => false, 'error' => lang('That record could not be found.'), 'id' => 0);
    }

    if ($action === 'delete') {
        $refusal = ws_ai_setting_check($viewer, $type, $action, $record, $values);

        if (($refusal !== '') || !ws_ai_setting_delete($type, $record)) {
            return array('ok' => false, 'error' => ($refusal !== '') ? $refusal : lang('The record could not be deleted.'), 'id' => $id);
        }

        $sentence = '{var:1} ({var:2}) was deleted in the Workspace.';
    } else {
        $prepared = ws_ai_setting_prepare($type, ($action === 'create') ? null : $record, (array) $values, $user_id);

        if ($prepared['error'] !== '') {
            return array('ok' => false, 'error' => $prepared['error'], 'id' => $id);
        }

        if ($type === 'exchange_rates') {
            return ws_ai_setting_rates_write($user_id);
        }

        if ($action === 'update') {
            $renamed = ws_ai_setting_renamed($type, $id, (string) ($record['name'] ?? ''), array('name' => $prepared['value']['columns']['name'] ?? null));
        }

        $id = ws_ai_setting_save($type, (array) $prepared['value'], $user_id);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The record could not be saved.'), 'id' => 0);
        }

        $sentence = ($action === 'create') ? '{var:1} ({var:2}) was created in the Workspace.' : '{var:1} ({var:2}) was changed in the Workspace.';
    }

    $name = ws_change_record_name($type, array_merge((array) $record, (array) $values));
    ws_change_log(lang(array('string' => $sentence, 'vars' => array(ws_change_types()[$type]['label'], ($name !== '') ? $name : '#' . $id))));
    ws_ai_setting_pages_old();

    return array('ok' => true, 'error' => '', 'id' => $id, 'notice' => $renamed, 'kinds' => ws_change_said_kinds($renamed, array($type => $id, 'order' => 0)));
}

/**
 * What a shipping method's change of name does to the orders that already
 * used it (pg_shipping_method_renamed_text()): on the card while the change
 * waits, and beside it once it is written. '' for every other kind, and for
 * a change that leaves the name out or as it is, which reads nothing.
 *
 * @param string $type
 * @param int    $id
 * @param string $stored the name the record has
 * @param array  $values field => the value the change writes
 * @return string plain text
 */
function ws_ai_setting_renamed($type, $id, $stored, $values)
{
    if (($type !== 'shipping_method') || !isset($values['name'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_rename.php');

    return pg_shipping_method_renamed_text($id, $stored, (string) $values['name']);
}

/**
 * The Update Exchange Rates run, as POST /store/currencies/rates runs it
 * (pg_store_currency_rates_run()). Its id is the base currency's, the one
 * the rates are counted from.
 *
 * @param int $user_id
 * @return array ok, error, id
 */
function ws_ai_setting_rates_write($user_id)
{
    $username = ws_account_username($user_id);
    $refresh = pg_store_currency_rates_run($user_id, $username);

    if (!empty($refresh['wanted']) && !$refresh['reached']) {
        return array('ok' => false, 'error' => lang('The exchange rate services could not be reached, so the exchange rates were not changed.'), 'id' => 0);
    }

    ws_ai_setting_pages_old();

    return array('ok' => true, 'error' => '', 'id' => (int) db_value("SELECT id FROM currencies WHERE base = 1 LIMIT 1"));
}

/**
 * Makes the stored pages old after a setting was written.
 */
function ws_ai_setting_pages_old()
{
    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }
}

/**
 * A setting's row with what its columns do not hold in a field's shape: the
 * zone's countries and states, a method's zones, days and tiers, an arrival
 * date's cut-offs. Read by the routes' own readers.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_setting_record_of($type, $row)
{
    $row = ws_ai_store_record_of($type, $row);

    if (!ws_ai_setting_is($type) || !in_array($type, array('shipping_method', 'shipping_zone', 'tax_zone', 'arrival_date', 'ship_date_adjustment', 'currency'), true)) {
        return $row;
    }

    $done = ws_ai_setting_call(function () use ($type, $row) {
        return ws_ai_setting_extras($type, $row);
    });

    return array_merge($row, (array) $done['value']);
}

/**
 * The "__" values of ws_ai_setting_record_of(), with the API's readers
 * loaded.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_setting_extras($type, $row)
{
    ws_ai_setting_load();

    $id = (int) $row['id'];

    if (($type === 'shipping_zone') || ($type === 'tax_zone')) {
        $areas = api_store_zone_areas(($type === 'tax_zone') ? 'tax_zones' : 'zones', array($id))[$id] ?? array();

        return array(
            '__country_codes' => $areas['countries'] ?? array(),
            '__states'        => array_map(function ($state) {
                return $state['country_code'] . ':' . $state['code'];
            }, $areas['states'] ?? array()),
        ) + (($type === 'tax_zone') ? array(
            '__taxes'         => array_map(function ($tax) {
                return $tax['name'] . ': ' . format_tax_rate($tax['rate']);
            }, pg_zone_taxes($id)),
        ) : array());
    }

    if ($type === 'arrival_date') {
        $cutoffs = api_rows("SELECT shipping_method_id, date_and_time FROM shipping_cutoffs WHERE arrival_date_id = '" . $id . "' ORDER BY id ASC");

        return array(
            '__enabled'          => ((string) $row['status'] === 'enabled') ? 1 : 0,
            '__shipping_cutoffs' => array_map(function ($cutoff) {
                return $cutoff['shipping_method_id'] . ': ' . $cutoff['date_and_time'];
            }, api_store_arrival_date_stored_cutoff_items($cutoffs)),
        );
    }

    if ($type === 'ship_date_adjustment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/ship_date_adjustment_form.php');
        $fields = pg_ship_date_adjustment_form_fields((int) $row['adjustment']);

        return array('__days' => (int) $fields['adjustment_days'], '__direction' => (string) $fields['adjustment_type']);
    }

    if ($type === 'currency') {
        return array('__symbol' => api_currency_symbol_text($row['symbol']));
    }

    return ws_ai_setting_method_extras($row, api_store_shipping_method_zone_ids(array($id))[$id] ?? array(),
        api_store_shipping_method_excluded_dates(array($id))[$id] ?? array());
}

/**
 * A shipping method's "__" values, from GET /store/shipping-methods' own
 * view of the row. Pure.
 *
 * @param array    $row
 * @param int[]    $zone_ids
 * @param string[] $dates
 * @return array
 */
function ws_ai_setting_method_extras($row, $zone_ids, $dates)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store.php');

    $shown = api_store_shipping_method_present($row, $zone_ids, $dates);
    $moment = function ($column, $always) use ($shown, $row) {
        return ($shown[$always] === null) ? '' : substr((string) $row[$column], 0, 16);
    };

    return array(
        '__enabled'                => $shown['enabled'] ? 1 : 0,
        '__available_from'         => $moment('start_time', 'available_from'),
        '__available_until'        => $moment('end_time', 'available_until'),
        '__offered_on'             => array_map(function ($day) {
            return trim($day['day'] . ' ' . $day['until']);
        }, $shown['offered_on']),
        '__base_rates'             => array_map(function ($tier) {
            return $tier['from_subtotal'] . ': ' . $tier['rate'];
        }, $shown['base_rates']),
        '__first_item_excluded'    => array_keys(array_filter($shown['first_item_excluded'])),
        '__handling_on'            => $shown['handling_on'],
        '__transit_on'             => $shown['transit_on'],
        '__end_of_day'             => (string) $shown['end_of_day'],
        '__zone_ids'               => array_map('strval', $zone_ids),
        '__excluded_transit_dates' => $dates,
    );
}

/**
 * A setting's value as a card shows it, where the stored form does not
 * read: a base rate tier's amounts as money, a record's id by its name.
 * Null for the rest (ws_change_show()).
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @param int    $record_id the record the value is of, 0 where it is not known
 * @return string|null
 */
function ws_ai_setting_show($type, $name, $value, $record_id = 0)
{
    if (!ws_ai_setting_is($type)) {
        return ws_ai_store_show($type, $name, $value, $record_id);
    }

    if ($name === 'base_rates') {
        return implode(', ', array_map(function ($line) {
            list($from, $rate) = ws_ai_setting_pair($line, ':');

            return ws_money_out((int) $from) . ': ' . ws_money_out((int) $rate);
        }, (array) $value));
    }

    if ((($name === 'realtime_service') || ($name === 'direction')) && is_string($value)) {
        $words = array('' => lang('(empty)'), 'earlier' => lang('Earlier'), 'later' => lang('Later'));

        return $words[$value] ?? null;
    }

    $tables = array('zone_ids' => 'zones', 'country_id' => 'countries', 'state_id' => 'states', 'shipping_method_id' => 'shipping_methods');

    if (!isset($tables[$name])) {
        return null;
    }

    $ids = ws_ai_setting_ids($value);
    $rows = empty($ids) ? array() : (array) db_items("SELECT id, name FROM " . $tables[$name] . " WHERE id IN (" . implode(',', $ids) . ") ORDER BY name");

    return ws_ai_setting_names($ids, $rows);
}

/**
 * The ids a field names, read as ws_ai_setting_params() reads them ("#4" is
 * 4), so the card shows every one that is written. Pure.
 *
 * @param mixed $value an id or a list of id lines
 * @return int[]
 */
function ws_ai_setting_ids($value)
{
    return array_values(array_filter(array_map(function ($id) {
        return (int) ltrim((string) $id, '#');
    }, (array) $value)));
}

/**
 * Records by name, one that is gone or has no name by its number. Pure but
 * for lang().
 *
 * @param int[]   $ids
 * @param array[] $rows id, name
 * @return string
 */
function ws_ai_setting_names($ids, $rows)
{
    $names = array();

    foreach ($rows as $row) {
        $names[(int) $row['id']] = (trim((string) $row['name']) !== '') ? (string) $row['name'] : '#' . (int) $row['id'];
    }

    foreach ($ids as $id) {
        $names += array($id => '#' . $id);
    }

    return empty($names) ? lang('(empty)') : implode(', ', $names);
}

/**
 * The settings search_records reads, so the ids it gives are taken by
 * propose_change. Pure.
 *
 * @return array kind => label, scope
 */
function ws_ai_setting_read_kinds()
{
    $labels = array('shipping_method' => 'Shipping methods', 'shipping_zone' => 'Shipping zones', 'tax_zone' => 'Tax zones',
        'country' => 'Countries', 'state' => 'States', 'arrival_date' => 'Arrival dates', 'ship_date_adjustment' => 'Ship date adjustments',
        'verified_address' => 'Verified addresses', 'referral_source' => 'Referral sources', 'currency' => 'Currencies');

    return array_map(function ($label) {
        return array('label' => $label, 'scope' => ws_ai_setting_scopes()['read']);
    }, $labels);
}

/**
 * Settings of a kind by id or by a word of its text columns, each with the
 * fields a change of it takes.
 *
 * @param string $kind
 * @param string $try
 * @param int    $id one row by id
 * @return array[]
 */
function ws_ai_setting_rows($kind, $try, $id = 0)
{
    $type = ws_ai_setting_kinds()[$kind];
    $try = trim((string) $try);
    $where = array();

    foreach ($type['fields'] as $field) {
        if (in_array($field[0], array('text', 'code'), true) && (strpos($field[3], '__') !== 0)) {
            $where[] = $field[3] . " LIKE '%" . e(escape_like($try)) . "%'";
        }
    }

    if ($id > 0) {
        $where = array("id = '" . (int) $id . "'");
    } elseif ($try === '') {
        $where = array('1 = 1');
    } elseif (ctype_digit($try)) {
        $where[] = "id = '" . (int) $try . "'";
    }

    $out = array();

    foreach ((array) db_items("SELECT *" . ws_ai_changed_sql($type['table']) . " FROM " . $type['table'] . " WHERE " . implode(' OR ', $where) . " ORDER BY id DESC LIMIT " . (int) WS_AI_STORE_READ_MAX) as $row) {
        $row = ws_ai_setting_record_of($kind, $row);
        $line = array('type' => $kind, 'id' => (int) $row['id']);

        foreach ($type['fields'] as $name => $field) {
            $line[$name] = ws_change_current_value($field, $row);
        }

        $out[] = ($id > 0) ? ws_ai_changed_line($line + ws_ai_changed_of($row)) : $line;
    }

    return $out;
}

// The writers ws_change_write() calls by the kind's name; every one is
// ws_ai_setting_write() ($viewer, $action, $record, $values => ok, error, id).

function ws_change_write_shipping_method($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'shipping_method', $action, $record, $values);
}

function ws_change_write_shipping_zone($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'shipping_zone', $action, $record, $values);
}

function ws_change_write_tax_zone($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'tax_zone', $action, $record, $values);
}

function ws_change_write_country($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'country', $action, $record, $values);
}

function ws_change_write_state($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'state', $action, $record, $values);
}

function ws_change_write_arrival_date($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'arrival_date', $action, $record, $values);
}

function ws_change_write_ship_date_adjustment($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'ship_date_adjustment', $action, $record, $values);
}

function ws_change_write_verified_address($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'verified_address', $action, $record, $values);
}

function ws_change_write_referral_source($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'referral_source', $action, $record, $values);
}

function ws_change_write_currency($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'currency', $action, $record, $values);
}

function ws_change_write_exchange_rates($viewer, $action, $record, $values)
{
    return ws_ai_setting_write($viewer, 'exchange_rates', $action, $record, $values);
}
