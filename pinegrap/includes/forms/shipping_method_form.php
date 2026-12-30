<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping method form, shared by the create and the edit screens
 * (add_shipping_method.php, edit_shipping_method.php): the four field
 * cards, filled from a values array (the defaults of a new method or the
 * stored record), the column values a post is saved with, and the allowed
 * zones and excluded dates written beside it. The screens keep what
 * differs: the edit screen loads the record, offers delete and clears the
 * old links before writing them again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_rename.php');

// The largest amount in minor units the rate and subtotal columns hold
// (INT UNSIGNED); the list's quick edit refuses above it too.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_home_lines.php');

if (!defined('PG_SHIPPING_METHOD_AMOUNT_MAX')) {
    define('PG_SHIPPING_METHOD_AMOUNT_MAX', 4294967295);
}

/**
 * Short day name => long day name, Monday first, as the form lists them.
 *
 * @return array
 */
function pg_shipping_method_form_days()
{
    return array(
        'mon' => 'monday',
        'tue' => 'tuesday',
        'wed' => 'wednesday',
        'thu' => 'thursday',
        'fri' => 'friday',
        'sat' => 'saturday',
        'sun' => 'sunday',
    );
}

/**
 * The form values of a new shipping method: enabled, street address and
 * PO box allowed, handled, shipped and available on weekdays (available on
 * every day), open from today until the end of 2099.
 *
 * @param string|null $time_format 'twelve_hours' or 'twenty_four_hours';
 *                                 the site's TIME_FORMAT when null
 * @return array  See pg_shipping_method_form_cards()
 */
function pg_shipping_method_form_new_values($time_format = null)
{
    $clock = pg_time_format_code($time_format);

    $values = array(
        'name' => '',
        'description' => '',
        'code' => '',
        'carrier_title' => '',
        'carrier_vkn' => '',
        'service' => null,
        'label_driver' => '',
        'label_service' => '',
        'stock_location_id' => 0,
        'realtime_rate' => false,
        'base_rate' => '',
        'variable_base_rate' => false,
        'primary_weight_rate' => '',
        'primary_weight_rate_first_item_excluded' => false,
        'secondary_weight_rate' => '',
        'secondary_weight_rate_first_item_excluded' => false,
        'item_rate' => '',
        'item_rate_first_item_excluded' => false,
        'street_address' => true,
        'po_box' => true,
        'handle_days' => '',
        'end_of_day' => '',
        'base_transit_days' => '',
        'adjust_transit' => false,
        'transit_on_saturday' => false,
        'transit_on_sunday' => false,
        'status' => true,
        'protected' => false,
        'excluded_transit_dates' => '',
        // Today in the site's date order, like the end time: month-first text
        // read day-first is day 10 of month 27 (no date) or, on days 1-12, a
        // date months away that hides the method until then.
        // The times on the site's clock, as the edit screen shows them.
        'start_time' => date(get_date_format_code() . '/Y') . ' ' . date($clock, mktime(0, 0, 0)),
        'end_time' => ((DATE_FORMAT == 'month_day') ? '12/31/2099' : '31/12/2099') . ' ' . date($clock, mktime(23, 59, 0)),
    );

    for ($number = 2; $number <= 4; $number++) {
        $values['base_rate_' . $number] = '';
        $values['base_rate_' . $number . '_subtotal'] = '';
    }

    foreach (pg_shipping_method_form_days() as $short => $long) {
        $weekday = !in_array($short, array('sat', 'sun'), true);

        $values['handle_' . $short] = $weekday;
        $values['ship_' . $short] = $weekday;
        $values['available_on_' . $long] = true;
        $values['available_on_' . $long . '_cutoff_time'] = '';
    }

    return $values;
}

/**
 * A stored start or end time as the form shows it: empty for a zero date,
 * what a lenient SQL mode kept for an invalid value and what
 * prepare_form_data_for_output() printed as 0/0/0000 12:00 AM.
 *
 * @param string|null $stored  The DATETIME column value
 * @return string
 */
function pg_shipping_method_form_date_time_value($stored)
{
    $stored = (string) $stored;

    if ($stored === '' || strpos($stored, '0000-00-00') === 0) {
        return '';
    }

    return (string) prepare_form_data_for_output($stored, 'date and time');
}

/**
 * The form values of a stored shipping method.
 *
 * @param array  $row                     Its shipping_methods row
 * @param string $excluded_transit_dates  Its excluded dates as the form
 *                                        shows them, comma separated
 * @return array  See pg_shipping_method_form_cards()
 */
function pg_shipping_method_form_row_values($row, $excluded_transit_dates)
{
    $values = array(
        'name' => (string) $row['name'],
        'description' => (string) $row['description'],
        'code' => (string) $row['code'],
        'carrier_title' => (string) ($row['carrier_title'] ?? ''),
        'carrier_vkn' => (string) ($row['carrier_vkn'] ?? ''),
        'service' => (string) $row['service'],
        // Absent until the 11.0.177 step has run.
        'label_driver' => (string) ($row['label_driver'] ?? ''),
        'label_service' => (string) ($row['label_service'] ?? ''),
        'stock_location_id' => (int) ($row['stock_location_id'] ?? 0),
        'realtime_rate' => (bool) $row['realtime_rate'],
        'base_rate' => pg_money_box($row['base_rate'], pg_shop_currency_code()),
        'variable_base_rate' => ($row['variable_base_rate'] == 1),
        'primary_weight_rate' => pg_money_box($row['primary_weight_rate'], pg_shop_currency_code()),
        'primary_weight_rate_first_item_excluded' => ($row['primary_weight_rate_first_item_excluded'] == 1),
        'secondary_weight_rate' => pg_money_box($row['secondary_weight_rate'], pg_shop_currency_code()),
        'secondary_weight_rate_first_item_excluded' => ($row['secondary_weight_rate_first_item_excluded'] == 1),
        'item_rate' => pg_money_box($row['item_rate'], pg_shop_currency_code()),
        'item_rate_first_item_excluded' => ($row['item_rate_first_item_excluded'] == 1),
        'street_address' => ($row['street_address'] == 1),
        'po_box' => ($row['po_box'] == 1),
        // Zero handling days and a midnight end of day are shown blank.
        'handle_days' => $row['handle_days'] ? (string) $row['handle_days'] : '',
        'end_of_day' => ($row['end_of_day'] != '00:00:00') ? prepare_form_data_for_output($row['end_of_day'], 'time') : '',
        'base_transit_days' => (string) $row['base_transit_days'],
        'adjust_transit' => ($row['adjust_transit'] == 1),
        'transit_on_saturday' => ($row['transit_on_saturday'] == 1),
        'transit_on_sunday' => ($row['transit_on_sunday'] == 1),
        'status' => ($row['status'] == 'enabled'),
        'protected' => (bool) $row['protected'],
        'excluded_transit_dates' => (string) $excluded_transit_dates,
        'start_time' => pg_shipping_method_form_date_time_value($row['start_time']),
        'end_time' => pg_shipping_method_form_date_time_value($row['end_time']),
    );

    // A variable base rate without a subtotal is shown blank.
    for ($number = 2; $number <= 4; $number++) {
        $values['base_rate_' . $number] = '';
        $values['base_rate_' . $number . '_subtotal'] = '';

        if ($row['base_rate_' . $number . '_subtotal'] > 0) {
            $values['base_rate_' . $number] = pg_money_box($row['base_rate_' . $number], pg_shop_currency_code());
            $values['base_rate_' . $number . '_subtotal'] = pg_money_box($row['base_rate_' . $number . '_subtotal'], pg_shop_currency_code());
        }
    }

    foreach (pg_shipping_method_form_days() as $short => $long) {
        $values['handle_' . $short] = (bool) $row['handle_' . $short];
        $values['ship_' . $short] = (bool) $row['ship_' . $short];
        $values['available_on_' . $long] = ($row['available_on_' . $long] == '1');

        // A midnight cut-off means none and is shown blank.
        $cutoff_time = $row['available_on_' . $long . '_cutoff_time'];
        $values['available_on_' . $long . '_cutoff_time'] = ($cutoff_time == '00:00:00') ? '' : prepare_form_data_for_output($cutoff_time, 'time', true);
    }

    return $values;
}

/**
 * A stored method as Edit Shipping Method posts it, field => value: its form
 * values with the zones, and the label's carrier and service as their one
 * list and its code box hold them. Pure.
 *
 * @param array $values   pg_shipping_method_form_row_values()
 * @param array $zone_ids its allowed zones
 * @param array $drivers  pg_shipping_method_label_drivers()
 * @return array
 */
function pg_shipping_method_form_now(array $values, array $zone_ids, array $drivers)
{
    $driver = $values['label_driver'];
    $typed = ($driver !== '') && isset($drivers[$driver]) && !$drivers[$driver]['services'];
    $values['label_link'] = ($driver === '') ? '' : $driver . ':' . ($typed ? '' : $values['label_service']);
    $values['label_service_code'] = $typed ? $values['label_service'] : '';
    $values['allowed_zones'] = $zone_ids;

    return array_diff_key($values, array('label_driver' => true, 'label_service' => true));
}

/**
 * The form values of a refused save: what was posted, for the form drawn
 * again. The label's one list and its code box are read back as its carrier
 * and service.
 *
 * @param array $post   The posted form
 * @param array $values pg_shipping_method_form_new_values() or
 *                      pg_shipping_method_form_row_values(); a key the form
 *                      has no field for is kept
 * @param array $link   pg_shipping_method_label_link_decide()
 * @return array  See pg_shipping_method_form_cards()
 */
function pg_shipping_method_form_post_values(array $post, array $values, array $link)
{
    foreach ($values as $name => $value) {
        $posted = $post[$name] ?? '';
        $posted = is_scalar($posted) ? (string) $posted : '';

        // An unticked box is not posted at all.
        $values[$name] = is_bool($value) ? ($posted === '1') : $posted;
    }

    return array_merge($values, $link);
}

/** The money boxes of the form, as pg_form_opened_field_kinds() takes them. */
function pg_shipping_method_form_money()
{
    $boxes = array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate');

    for ($number = 2; $number <= 4; $number++) {
        $boxes[] = 'base_rate_' . $number;
        $boxes[] = 'base_rate_' . $number . '_subtotal';
    }

    return array_fill_keys($boxes, 'amount');
}

/**
 * The options of the allowed zones picker: the allowed zones first and
 * selected, then the others, each group in the order given.
 *
 * @param array $zones        Rows with 'id' and 'name', ordered by name
 * @param array $allowed_ids  The ids of the allowed zones
 * @return string  HTML
 */
function pg_shipping_method_zone_options($zones, $allowed_ids)
{
    $allowed_ids = array_map('strval', $allowed_ids);
    $selected = '';
    $others = '';

    foreach ($zones as $zone) {
        if (in_array((string) $zone['id'], $allowed_ids, true)) {
            $selected .= '<option selected="selected" value="' . h($zone['id']) . '">' . h($zone['name']) . '</option>';
        } else {
            $others .= '<option value="' . h($zone['id']) . '">' . h($zone['name']) . '</option>';
        }
    }

    return $selected . $others;
}

/**
 * The zones picker of a shipping method, read from the database.
 *
 * @param int        $shipping_method_id  0 for a new method
 * @param array|null $chosen              the zones a refused save posted;
 *                                        null for the stored ones
 * @return string  HTML
 */
function pg_shipping_method_zone_options_for($shipping_method_id, $chosen = null)
{
    $zones = db_items("SELECT id, name FROM zones ORDER BY name");
    $allowed_ids = array_filter((array) $chosen, 'is_scalar');

    if (($chosen === null) && $shipping_method_id) {
        $result = db_q("SELECT zone_id FROM shipping_methods_zones_xref WHERE shipping_method_id = ?", array((int) $shipping_method_id)) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $allowed_ids[] = $row['zone_id'];
        }
    }

    return pg_shipping_method_zone_options($zones, $allowed_ids);
}

/**
 * The sentence that says a method with no zone is offered to no address:
 * checkout finds methods through their zones (shipping_methods_zones_xref),
 * so such a method is never listed. It warns only; the method is saved.
 *
 * @return string
 */
function pg_shipping_method_no_zone_text()
{
    return lang('No zone is chosen: this method is offered to no address.');
}

/**
 * The notice a save leaves for the list when the method was saved with no
 * zone, else ''.
 *
 * @param array $zone_ids the posted Allowed Zones
 * @return string
 */
function pg_shipping_method_no_zone_notice($zone_ids)
{
    foreach ((array) $zone_ids as $zone_id) {
        if ((int) $zone_id > 0) {
            return '';
        }
    }

    return pg_shipping_method_no_zone_text();
}

/**
 * The warning line under the Allowed Zones picker. It is always drawn, hidden
 * while a zone is chosen, so the picker's change can show or hide it; on a
 * site with no zone at all it leads to Create Zone.
 *
 * @param string $zone_options pg_shipping_method_zone_options()
 * @return string HTML
 */
function pg_shipping_method_zone_warning($zone_options)
{
    $has_zone = (strpos($zone_options, 'selected="selected"') !== false);
    $site_has_zones = (strpos($zone_options, '<option') !== false);

    return '<div class="form-text d-flex flex-wrap align-items-center gap-2' . ($has_zone ? ' d-none' : '') . '" id="allowed_zones_warning" role="status">'
        . '<span class="pg-pill pg-tone-amber">' . h(lang('No zone')) . '</span>'
        . '<span>' . h(pg_shipping_method_no_zone_text()) . '</span>'
        . ($site_has_zones ? '' : '<a href="add_zone.php">' . h(lang('Create a zone')) . '</a>')
        . '</div>';
}

/**
 * The line under Display Name of a method orders already use. The live
 * region is always drawn and its words are shown while the name differs
 * from the stored one. Without scripts the form says so to the save, which
 * leaves the same words on the list (pg_shipping_method_rename_unsaid()).
 *
 * @param string $stored the name the method has now; the field may be drawn
 *                       with another one after a refused save
 * @return string
 */
function pg_shipping_method_rename_note($stored)
{
    return '<div id="name_note" class="form-text" role="status" aria-live="polite" data-stored="' . h($stored) . '"><div id="name_note_text" hidden>'
        . h(pg_shipping_method_rename_text())
        . ' <a href="add_shipping_method.php">' . h(lang('Create Shipping Method')) . '</a></div></div>
                                            <noscript><input type="hidden" name="rename_unsaid" value="1"></noscript>
                                            <script>
                                                // The line follows the field: shown while the name is not the stored one.
                                                (function () {
                                                    var name = document.getElementById(\'name\');
                                                    var follow = function () {
                                                        document.getElementById(\'name_note_text\').hidden = (name.value === document.getElementById(\'name_note\').dataset.stored);
                                                    };
                                                    name.addEventListener(\'input\', follow);
                                                    // A browser may put a typed name back when the page is opened again.
                                                    window.addEventListener(\'pageshow\', follow);
                                                })();
                                            </script>';
}

/**
 * Whether a save gave a method another name on a screen that could not say
 * what that does (a browser without scripts).
 *
 * @param array  $post
 * @param string $stored the name before the save
 * @param string $saved  the name saved
 * @return bool
 */
function pg_shipping_method_rename_unsaid($post, $stored, $saved)
{
    return (($post['rename_unsaid'] ?? '') === '1') && ((string) $stored !== (string) $saved);
}

/**
 * One help line under each fee field and the whole sum under the charges,
 * written from what update_shipping_cost_for_ship_to() (shipping.php) adds
 * up for a delivery address: the method's base rate once, then for every
 * cart line without free shipping its weight points and quantity times the
 * weight rates, the quantity times the item rate, the zone's rates of the
 * same name and the product's extra shipping cost.
 *
 * @return array field => text; 'first_item', 'protected' and 'sum' too
 */
function pg_shipping_method_fee_help()
{
    return array(
        'base_rate' => lang('Charged once for each delivery address, however many items it gets.'),
        'primary_weight_rate' => lang('Multiplied by the product\'s Primary Weight Points and by the quantity, for each item without free shipping.'),
        'secondary_weight_rate' => lang('Multiplied by the product\'s Secondary Weight Points and by the quantity, for each item without free shipping.'),
        'item_rate' => lang('Multiplied by the quantity, for each item without free shipping.'),
        'first_item' => lang('For each delivery address, one unit of its first item without free shipping is left out of this rate.'),
        'sum' => lang('A delivery address pays the base rate, plus the three rates above for its items, plus the same rates of its zone and each product\'s extra shipping cost; the real-time rate is added when it is on, and a shipping offer can lower the total.'),
        'protected' => lang('Offered only to signed-in users with a Manager role or above, also while they are logged in as a customer; shoppers do not see it.'),
    );
}

/**
 * An amount as typed (either decimal separator, spaces allowed) in minor
 * units; a blank or zero box is 0. One no integer holds stays above every
 * column's top, so it is refused as too large instead of wrapping around.
 *
 * @param mixed $value
 * @return int
 */
function pg_shipping_method_amount_cents($value)
{
    if (!$value || !is_scalar($value)) {
        return 0;
    }

    return (int) min(1.0e15, round((float) str_replace(' ', '', pg_normalize_amount($value)) * 100));
}

/**
 * The variable base rates of a post: each "rate if the subtotal is at
 * least" pair with a rate of 0 or more (an empty box is 0) and a subtotal
 * above 0, ordered by
 * subtotal and stored from base_rate_2 on. Without a valid pair (or with
 * the switch off) the variable base rate is off and every pair 0.
 *
 * @param array $post  The posted form
 * @return array  'variable_base_rate', 'base_rate_2', 'base_rate_2_subtotal',
 *                … 'base_rate_4_subtotal' => int
 */
function pg_shipping_method_variable_base_rates($post)
{
    $values = array('variable_base_rate' => 0);

    for ($number = 2; $number <= 4; $number++) {
        $values['base_rate_' . $number] = 0;
        $values['base_rate_' . $number . '_subtotal'] = 0;
    }

    // An unticked box is not posted at all.
    if (($post['variable_base_rate'] ?? '') != 1) {
        return $values;
    }

    $rates = array();

    for ($number = 2; $number <= 4; $number++) {
        // Read with either separator, as the money mask posts them in the
        // panel language (1.234,56 or 1,234.56).
        $rate_value = pg_normalize_amount(is_scalar($post['base_rate_' . $number] ?? '') ? (string) ($post['base_rate_' . $number] ?? '') : '');

        // An empty rate box is 0, as the Base Rate box is: "free over 500"
        // is a subtotal with no rate, and was dropped as no pair at all.
        if ($rate_value === '') {
            $rate_value = '0';
        }

        $subtotal_value = pg_normalize_amount(is_scalar($post['base_rate_' . $number . '_subtotal'] ?? '') ? (string) ($post['base_rate_' . $number . '_subtotal'] ?? '') : '');

        if (
            (is_numeric($rate_value))
            && ($rate_value >= 0)
            && (is_numeric($subtotal_value))
            && ($subtotal_value > 0)
        ) {
            // The subtotal comes first, so sort() orders the pairs by it.
            $rates[] = array(
                'subtotal' => (int) round($subtotal_value * 100),
                'rate' => (int) round($rate_value * 100));
        }
    }

    if (!$rates) {
        return $values;
    }

    sort($rates);

    $values['variable_base_rate'] = 1;

    foreach ($rates as $key => $rate) {
        $number = $key + 2;

        $values['base_rate_' . $number] = $rate['rate'];
        $values['base_rate_' . $number . '_subtotal'] = $rate['subtotal'];
    }

    return $values;
}

/**
 * The excluded dates of a post: the valid dates of the comma separated
 * box, in storage format, without duplicates, sorted.
 *
 * @param string $text
 * @return array
 */
function pg_shipping_method_excluded_dates($text)
{
    $dates = array();

    foreach (explode(',', is_scalar($text) ? (string) $text : '') as $entry) {
        $date = pg_shipping_method_excluded_date_column($entry);

        if ($date !== null) {
            $dates[] = $date;
        }
    }

    $dates = array_unique($dates);
    sort($dates);

    return $dates;
}

/**
 * One entry of the excluded dates box in storage format (Y-m-d), or null
 * when it is not a real date in the site's order or ISO.
 *
 * @param string $entry
 * @return string|null
 */
function pg_shipping_method_excluded_date_column($entry)
{
    $date = (string) prepare_form_data_for_input(trim((string) $entry), 'date');

    $parts = explode('-', $date);
    $year = $parts[0];
    $month = $parts[1] ?? '';
    $day = $parts[2] ?? '';

    if (ctype_digit($month) && ctype_digit($day) && ctype_digit($year) && checkdate((int) $month, (int) $day, (int) $year)) {
        return $date;
    }

    return null;
}

/**
 * The entries of the excluded dates box that are not a date: the ones
 * pg_shipping_method_excluded_dates() would drop, blank entries aside.
 * They stop the save, or a holiday the operator typed was lost without a
 * word and shipping planned on it.
 *
 * @param mixed $text  The posted box
 * @return string[]  The entries as typed, trimmed
 */
function pg_shipping_method_excluded_date_errors($text)
{
    $invalid = array();

    foreach (explode(',', is_scalar($text) ? (string) $text : '') as $entry) {
        $entry = trim($entry);

        if (($entry !== '') && (pg_shipping_method_excluded_date_column($entry) === null)) {
            $invalid[] = $entry;
        }
    }

    return $invalid;
}

/**
 * The service picker's choices: the services of the carriers that are set
 * up, grouped by carrier, and a stored service none of them offers (its
 * carrier was switched off later, or the API set it). That one is offered
 * on its own so a plain save posts it back instead of clearing it.
 *
 * @param array       $ready   carrier ('usps', 'ups', 'fedex') => whether it is set up
 * @param string|null $stored  The method's service, null for a new method
 * @return array  'groups' => label => services, 'extra' => service or ''
 */
function pg_shipping_method_service_choices($ready, $stored)
{
    $labels = array('usps' => 'USPS', 'ups' => 'UPS', 'fedex' => 'FedEx');
    $groups = array();
    $offered = array();

    foreach (pg_shipping_method_services() as $service) {
        $carrier = substr($service, 0, strpos($service, '_'));

        if (!empty($ready[$carrier])) {
            $groups[$labels[$carrier]][] = $service;
            $offered[] = $service;
        }
    }

    $stored = (string) $stored;

    return array(
        'groups' => $groups,
        'extra' => (($stored !== '') && !in_array($stored, $offered, true)) ? $stored : '',
    );
}

/**
 * The Service field of the form. The stored service is selected on the
 * server. With no carrier set up and no service stored, the field is left
 * out and the service posts as blank, as it is stored.
 *
 * @param array       $ready   carrier => whether it is set up
 * @param string|null $stored  The method's service, null for a new method
 * @return string  HTML
 */
function pg_shipping_method_service_field($ready, $stored)
{
    $choices = pg_shipping_method_service_choices($ready, $stored);

    if (!$choices['groups'] && ($choices['extra'] === '')) {
        return '<input type="hidden" name="service" id="service" value="" />';
    }

    $stored = (string) $stored;

    $option = function ($service, $text) use ($stored) {
        return '<option value="' . h($service) . '"' . (($service === $stored) ? ' selected="selected"' : '') . '>' . h($text) . '</option>';
    };

    $options = '<option value=""></option>';

    if ($choices['extra'] !== '') {
        $name = get_shipping_service_name($choices['extra']);

        $options .= $option($choices['extra'], lang(array('string' => '{var:1} (not set up)', 'vars' => ($name !== '') ? $name : $choices['extra'])));
    }

    foreach ($choices['groups'] as $label => $services) {
        $options .= '<optgroup label="' . h($label) . '">';

        foreach ($services as $service) {
            $options .= $option($service, get_shipping_service_name($service));
        }

        $options .= '</optgroup>';
    }

    // Where the rates of the carriers the picker names are for.
    $carriers = array();

    foreach (array_merge(array($choices['extra']), ...array_values($choices['groups'])) as $service) {
        $carriers[(string) strstr($service, '_', true)] = true;
    }

    return '<div class="col-12 md:col-6 my-3">
                                            <label for="service" class="form-label">' . lang('Service') . '</label>
                                            <select id="service" name="service" class="form-control">' . $options . '</select>
                                            <div class="form-text">' . lang('Service for Real-Time Rate & Delivery') . '</div>
                                            ' . pg_carrier_rate_place_html(array_map('strval', array_keys($carriers)), 'mt-2 mb-0') . '
                                        </div>';
}

/**
 * The Carrier Service field of the form: the label services a method can be
 * linked to (switched on, set up, able to make a label), each with its
 * cheapest offer and its services; a service without a list takes a typed
 * service code. A stored link whose service is not set up now is offered on
 * its own, so a plain save keeps it. With no service and no link the field
 * is left out and the link posts as none.
 *
 * @param array  $drivers pg_shipping_method_label_drivers()
 * @param string $driver  The stored label_driver
 * @param string $service The stored label_service
 * @return string HTML
 */
function pg_shipping_method_label_field($drivers, $driver, $service)
{
    $driver = (string) $driver;
    $service = (string) $service;

    if (!$drivers && ($driver === '')) {
        return '<input type="hidden" name="label_link" id="label_link" value="" />';
    }

    $stored = ($driver !== '') ? $driver . ':' . $service : '';
    $typed = (($driver !== '') && isset($drivers[$driver]) && !$drivers[$driver]['services']) ? $service : '';

    $option = function ($value, $text, $free = false) use ($stored, $driver, $drivers) {
        // A service without a list is one option; its typed code goes beside it.
        $selected = $free ? (isset($drivers[$driver]) && ($value === $driver . ':')) : ($value === $stored);

        // Only a service that gives prices shows the Real-Time Rate switch
        // (pg_shipping_method_has_realtime_rate()).
        $rate = pg_shipping_method_has_realtime_rate('', (string) strstr($value, ':', true));

        return '<option value="' . h($value) . '"' . ($free ? ' data-pg-service-code="1"' : '') . ($rate ? ' data-pg-rate="1"' : '') . ($selected ? ' selected="selected"' : '') . '>' . h($text) . '</option>';
    };

    $options = '<option value="">' . h(lang('None')) . '</option>';

    if (($driver !== '') && !isset($drivers[$driver])) {
        $text = pg_shipment_label_driver_name($driver) . (($service !== '') ? ' - ' . $service : '');
        $options .= $option($stored, lang(array('string' => '{var:1} (not set up)', 'vars' => $text)));
    }

    foreach ($drivers as $key => $definition) {
        $options .= '<optgroup label="' . h($definition['name']) . '">';

        if (!$definition['services']) {
            $options .= $option($key . ':', lang(array('string' => '{var:1}: the service code below, or the cheapest offer', 'vars' => $definition['name'])), true);
        } else {
            $options .= $option($key . ':', lang(array('string' => '{var:1}: the cheapest offer', 'vars' => $definition['name'])));

            if (($key === $driver) && ($service !== '') && !isset($definition['services'][$service])) {
                $options .= $option($key . ':' . $service, lang(array('string' => '{var:1} (not offered)', 'vars' => $service)));
            }

            foreach ($definition['services'] as $code => $name) {
                $options .= $option($key . ':' . $code, $definition['name'] . ' - ' . $name);
            }
        }

        $options .= '</optgroup>';
    }

    return '<div class="col-12 md:col-6 my-3">
                                            <label for="label_link" class="form-label">' . lang('Carrier Service') . '</label>
                                            <select id="label_link" name="label_link" class="form-control">' . $options . '</select>
                                            <div class="form-text">' . lang('The carrier label service Create Label uses for this method, and whose live price it can charge') . '</div>
                                        </div>
                                        <div class="col-12 pg-field-span-4 my-3 collapse" id="label_service_code_row">
                                            <label for="label_service_code" class="form-label">' . lang('Service Code') . '</label>
                                            <input value="' . h($typed) . '" type="text" name="label_service_code" id="label_service_code" class="form-control" maxlength="64" />
                                            <div class="form-text">' . lang('Empty takes the cheapest offer.') . '</div>
                                        </div>';
}

/**
 * The stored value of a posted start or end time: 'Y-m-d H:i' from a date
 * in the site's order and a 12- or 24-hour time, as the date and time field
 * posts them, or null when the text is not that. The date is checked before
 * prepare_form_data_for_input() splits it: read day-first, month-first text
 * such as 10/27/2026 is day 10 of month 27, which a strict SQL mode refuses
 * and a lenient one stores as 0000-00-00; an ISO date would be split the
 * same way and is refused too.
 *
 * @param mixed $text  The posted value
 * @return string|null
 */
function pg_shipping_method_form_date_time_column($text)
{
    if (!is_scalar($text)) {
        return null;
    }

    $parts = preg_split('/\s+/', trim((string) $text), 2);

    if (count($parts) != 2 || !preg_match('/^\d{1,2}[-,\/]\d{1,2}[-,\/]\d{4}$/', $parts[0]) || !validate_date($parts[0]) || !validate_time($parts[1])) {
        return null;
    }

    $stored = (string) prepare_form_data_for_input($parts[0] . ' ' . $parts[1], 'date and time');

    return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $stored) ? $stored : null;
}

/**
 * The state word of the dates fold: from when a method that has not begun
 * is offered, when one that is over ended, until when a running one is. The
 * bounds are read as checkout and the list read them.
 *
 * @param string $start As the Start Time box shows it
 * @param string $end   As the End Time box shows it
 * @param string $now   'Y-m-d H:i:s' on the clock the times are stored in
 * @return string  Translated, '' without an end
 */
function pg_shipping_method_form_dates_state($start, $end, $now)
{
    if ($end === '') {
        return '';
    }

    $starts_at = pg_shipping_method_form_date_time_column($start);
    $ends_at = pg_shipping_method_form_date_time_column($end);

    if (($ends_at !== null) && ($ends_at . ':00' < $now)) {
        return lang(array('string' => 'Ended on {var:1}', 'vars' => $end));
    }

    if (($starts_at !== null) && ($starts_at . ':00' > $now)) {
        return lang(array('string' => 'Offered from {var:1}', 'vars' => $start));
    }

    return lang(array('string' => 'Offered until {var:1}', 'vars' => $end));
}

/**
 * Whether a posted fee box holds an amount of 0 or more as the money mask
 * writes it (either decimal separator, group separators and spaces
 * allowed); a blank box is 0. The fee columns are unsigned: a negative
 * amount was stored as 0 without a word.
 *
 * @param mixed $value
 * @return bool
 */
function pg_shipping_method_form_amount_valid($value)
{
    if (!is_scalar($value)) {
        return false;
    }

    $value = preg_replace('/[\s\x{00A0}]+/u', '', (string) $value);

    return ($value === '') || (preg_match('/^[0-9]+([.,][0-9]+)*$/', $value) === 1);
}

/**
 * The message for an amount box that holds no amount of 0 or more, or one
 * above what its INT UNSIGNED column holds (MySQL clamped it without a
 * word), or a new fraction in a currency without decimals: field =>
 * message, empty when the box is fine. A blank box is 0.
 *
 * @param string $field The box's name
 * @param string $label The box's label (translated)
 * @param mixed  $value The posted value
 * @param int|string|null $stored The amount kept now, in minor units
 * @return array
 */
function pg_shipping_method_form_amount_error($field, $label, $value, $stored = null)
{
    if (!pg_shipping_method_form_amount_valid($value)) {
        return array($field => lang(array('string' => '{var:1} takes an amount, such as {var:2}.', 'vars' => array($label, pg_format_number(12.5, 2)))));
    }

    if (pg_shipping_method_amount_cents($value) > PG_SHIPPING_METHOD_AMOUNT_MAX) {
        return array($field => lang(array('string' => '{var:1} is too large.', 'vars' => array($label))));
    }

    $refusal = pg_money_fraction_refusal($label, pg_shipping_method_amount_cents($value), pg_shop_currency_code(), $stored, $value);

    if ($refusal !== '') {
        return array($field => h($refusal));
    }

    return array();
}

/**
 * Whether a posted day count is a whole number from 0 to $max; a blank box
 * is 0. A decimal was rounded by the column (2.5 became 3) and a negative
 * or non-numeric count stored as 0.
 *
 * @param mixed $value
 * @param int   $max   The column's largest value
 * @return bool
 */
function pg_shipping_method_form_days_valid($value, $max)
{
    if (!is_scalar($value)) {
        return false;
    }

    $value = trim((string) $value);

    return ($value === '') || (ctype_digit($value) && (strlen($value) <= 10) && ((int) $value <= $max));
}

/**
 * What keeps a post from being saved: field name => message (HTML) for
 * under the field. The name is required: a method without one is an empty row in
 * the list and in the arrival date and ship date adjustment pickers. The
 * start and end times must be a date and time in the site's order
 * (pg_shipping_method_form_date_time_column()); a blank one is no DATETIME
 * either, except the start of a stored method that has none: a method offered
 * from the beginning, which old starting sites hold. The fees are amounts of 0 or more and the day counts whole
 * numbers, as the list's quick edit takes them; the end of day and the
 * cut-off times are blank or a real time (a typed 25:99 was stored as
 * 00:00, no limit at all).
 *
 * @param array $post    The posted form
 * @param array $stored  The method's row as it is, empty for a new one
 * @return array
 */
function pg_shipping_method_form_errors($post, $stored = array())
{
    $errors = array();

    $name = $post['name'] ?? '';

    if (!is_scalar($name) || (trim((string) $name) === '')) {
        $errors['name'] = lang(array('string' => 'Please enter a valid value for {var:1}', 'vars' => lang('Display Name')));
    }

    // Offered from the beginning, and left so.
    $open_start = isset($stored['start_time']) && (pg_shipping_method_form_date_time_value($stored['start_time']) === '')
        && is_scalar($post['start_time'] ?? '') && (trim((string) ($post['start_time'] ?? '')) === '');

    foreach (array('start_time' => lang('Start Time'), 'end_time' => lang('End Time')) as $field => $label) {
        if (($field === 'start_time') && $open_start) {
            continue;
        }

        if (pg_shipping_method_form_date_time_column($post[$field] ?? '') === null) {
            $errors[$field] = lang(array('string' => 'Please enter a valid date &amp; time for {var:1}', 'vars' => $label));
        }
    }

    // An end before the start is a method no checkout ever offers.
    if (!$open_start && !isset($errors['start_time']) && !isset($errors['end_time'])
        && (pg_shipping_method_form_date_time_column($post['end_time']) < pg_shipping_method_form_date_time_column($post['start_time']))) {
        $errors['end_time'] = lang('The end date must not be before the start date.');
    }

    foreach (array(
        'base_rate' => lang('Base Rate'),
        'primary_weight_rate' => lang('Primary Weight Rate'),
        'secondary_weight_rate' => lang('Secondary Weight Rate'),
        'item_rate' => lang('Item Rate'),
    ) as $field => $label) {
        $errors += pg_shipping_method_form_amount_error($field, $label, $post[$field] ?? '', $stored[$field] ?? null);
    }

    // The bands are saved only while the switch is on (an unticked box is
    // not posted). An unreadable amount there was dropped without a word.
    if (($post['variable_base_rate'] ?? '') == 1) {
        for ($number = 2; $number <= 4; $number++) {
            $band = lang(array('string' => 'Base Rate {var:1}', 'vars' => $number));

            $errors += pg_shipping_method_form_amount_error('base_rate_' . $number, $band, $post['base_rate_' . $number] ?? '', $stored['base_rate_' . $number] ?? null);
            $errors += pg_shipping_method_form_amount_error('base_rate_' . $number . '_subtotal', lang(array('string' => '{var:1} subtotal', 'vars' => $band)), $post['base_rate_' . $number . '_subtotal'] ?? '', $stored['base_rate_' . $number . '_subtotal'] ?? null);
        }
    }

    // handle_days is SMALLINT UNSIGNED, base_transit_days INT UNSIGNED.
    foreach (array('handle_days' => array(lang('Handling Time'), 65535), 'base_transit_days' => array(lang('Base Transit Time'), 2147483647)) as $field => $rule) {
        if (!pg_shipping_method_form_days_valid($post[$field] ?? '', $rule[1])) {
            $errors[$field] = lang(array('string' => '{var:1} takes a whole number from {var:2} to {var:3}.', 'vars' => array($rule[0], pg_format_number(0, 0), pg_format_number($rule[1], 0))));
        }
    }

    $times = array('end_of_day' => lang('End of Day Time'));

    foreach (array(
        'monday' => lang('Monday'),
        'tuesday' => lang('Tuesday'),
        'wednesday' => lang('Wednesday'),
        'thursday' => lang('Thursday'),
        'friday' => lang('Friday'),
        'saturday' => lang('Saturday'),
        'sunday' => lang('Sunday'),
    ) as $long => $day) {
        $times['available_on_' . $long . '_cutoff_time'] = lang('Cut-off time') . ' (' . $day . ')';
    }

    foreach ($times as $field => $label) {
        $time = $post[$field] ?? '';

        if (!is_scalar($time) || ((trim((string) $time) !== '') && !validate_time(trim((string) $time)))) {
            $errors[$field] = lang(array('string' => 'Please enter a valid time for {var:1}', 'vars' => $label));
        }
    }

    $closed_place = pg_stock_pickup_closed_text($post['stock_location_id'] ?? 0, pg_stock_locations());

    if ($closed_place !== '') {
        $errors['stock_location_id'] = h($closed_place);
    }

    $invalid_dates = pg_shipping_method_excluded_date_errors($post['excluded_transit_dates'] ?? '');

    if ($invalid_dates) {
        $errors['excluded_transit_dates'] = lang(array('string' => 'Please enter a valid date for {var:1}', 'vars' => lang('Excluded Dates') . ': ' . implode(', ', array_map('h', $invalid_dates)))) . ' (' . get_date_format_help() . ')';
    }

    return $errors;
}

/**
 * The column values a post is saved with, in table order (the user and the
 * timestamp aside). The screens draw the form again with the messages of
 * pg_shipping_method_form_errors(); a post that cannot be saved and still
 * comes here ends on the error screen, before the screen's query.
 *
 * @param array $post    The posted form
 * @param array $stored  The method's row as it is, empty for a new one
 * @return array  Column name => string value
 */
function pg_shipping_method_form_columns($post, $stored = array())
{
    $errors = pg_shipping_method_form_errors($post, $stored);

    if ($errors) {
        // Some messages end with their own period: one period per message.
        output_error(implode('. ', array_map(function ($message) {
            return rtrim($message, '.');
        }, $errors)) . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $text = function ($name) use ($post) {
        $value = $post[$name] ?? '';
        return is_scalar($value) ? (string) $value : '';
    };

    $service = $text('service');

    $link = pg_shipping_method_label_link_decide($post['label_link'] ?? '', $post['label_service_code'] ?? '', pg_shipping_method_label_drivers(), array_keys(pg_label_drivers()));

    // An unticked box is not posted at all. A method without a service
    // that has real-time rates keeps the box off, so the list does not show
    // it as on.
    $realtime_rate = $post['realtime_rate'] ?? 0;

    if (!pg_shipping_method_has_realtime_rate($service, $link['label_driver'])) {
        $realtime_rate = 0;
    }

    $variable = pg_shipping_method_variable_base_rates($post);

    $columns = array(
        'name' => $text('name'),
        'description' => $text('description'),
        'code' => $text('code'),
        'carrier_title' => $text('carrier_title'),
        // A blank number cleans to '' whatever the store's country.
        'carrier_vkn' => ($text('carrier_vkn') === '') ? '' : (string) pg_carrier_number_clean($text('carrier_vkn')),
        'status' => ($text('status') == 1) ? 'enabled' : 'disabled',
        'start_time' => (string) pg_shipping_method_form_date_time_column($text('start_time')),
        'end_time' => (string) pg_shipping_method_form_date_time_column($text('end_time')),
        'service' => $service,
        'realtime_rate' => is_scalar($realtime_rate) ? (string) $realtime_rate : '0',
        'base_rate' => (string) pg_shipping_method_amount_cents($post['base_rate'] ?? ''),
        'variable_base_rate' => (string) $variable['variable_base_rate'],
    );

    for ($number = 2; $number <= 4; $number++) {
        $columns['base_rate_' . $number] = (string) $variable['base_rate_' . $number];
        $columns['base_rate_' . $number . '_subtotal'] = (string) $variable['base_rate_' . $number . '_subtotal'];
    }

    foreach (array('primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $rate) {
        $columns[$rate] = (string) pg_shipping_method_amount_cents($post[$rate] ?? '');
        $columns[$rate . '_first_item_excluded'] = $text($rate . '_first_item_excluded');
    }

    foreach (array('base_transit_days', 'adjust_transit', 'street_address', 'po_box', 'handle_days') as $name) {
        $columns[$name] = $text($name);
    }

    foreach (array('handle', 'ship') as $prefix) {
        foreach (array_keys(pg_shipping_method_form_days()) as $short) {
            $columns[$prefix . '_' . $short] = $text($prefix . '_' . $short);
        }
    }

    $columns['end_of_day'] = (string) prepare_form_data_for_input($text('end_of_day'), 'time');
    $columns['transit_on_sunday'] = $text('transit_on_sunday');
    $columns['transit_on_saturday'] = $text('transit_on_saturday');

    foreach (pg_shipping_method_form_days() as $long) {
        $columns['available_on_' . $long] = $text('available_on_' . $long);
        $columns['available_on_' . $long . '_cutoff_time'] = (string) prepare_form_data_for_input($text('available_on_' . $long . '_cutoff_time'), 'time');
    }

    $columns['protected'] = $text('protected');
    $columns['label_driver'] = $link['label_driver'];
    $columns['label_service'] = $link['label_service'];

    // A pickup method names its location and carries no rate.
    return array_merge($columns, pg_stock_pickup_columns($post, pg_stock_locations()));
}

/**
 * The help text under a time field: the hour format the site's time format
 * setting names, HH:mm for twenty_four_hours and h:mm AM/PM otherwise
 * (pg_time_format_help()).
 *
 * @param string $time_format  TIME_FORMAT
 * @return string
 */
function pg_shipping_method_form_time_help($time_format)
{
    return pg_time_format_help($time_format);
}

/**
 * The form column (four field cards) and the sticky status column (enabled
 * and protected) of the form; the screen wraps them in a row with its save
 * bar.
 *
 * @param array  $values        pg_shipping_method_form_new_values() or
 *                              pg_shipping_method_form_row_values(); text
 *                              values raw, switches as booleans, 'service'
 *                              null when the picker keeps its default
 * @param string $zone_options  pg_shipping_method_zone_options()
 * @param string $calendar_line pg_settings_calendar_line(), under the
 *                              excluded dates
 * @param array  $errors        pg_shipping_method_form_errors(): each message
 *                              is printed under its field
 * @return string  HTML
 */
function pg_shipping_method_form_cards($values, $zone_options, $calendar_line = '', $errors = array())
{
    // The class of a refused field, what ties it to its message ($help is
    // the id of its help text), and the message under it.
    $bad = function ($name) use ($errors) {
        return isset($errors[$name]) ? ' is-invalid' : '';
    };

    $aria = function ($name, $help = '') use ($errors) {
        $ids = trim((isset($errors[$name]) ? $name . '-error ' : '') . $help);

        return (isset($errors[$name]) ? ' aria-invalid="true"' : '') . (($ids !== '') ? ' aria-describedby="' . $ids . '"' : '');
    };

    $message = function ($name) use ($errors) {
        return isset($errors[$name]) ? '
                                            <div id="' . $name . '-error" class="invalid-feedback d-block">' . $errors[$name] . '</div>' : '';
    };

    $checked = function ($name) use ($values) {
        return !empty($values[$name]) ? ' checked="checked"' : '';
    };

    $value = function ($name) use ($values) {
        return h((string) $values[$name]);
    };

    $time_help = pg_shipping_method_form_time_help(TIME_FORMAT);
    $fee_help = pg_shipping_method_fee_help();

    $day_labels = array(
        'mon' => lang('Monday'),
        'tue' => lang('Tuesday'),
        'wed' => lang('Wednesday'),
        'thu' => lang('Thursday'),
        'fri' => lang('Friday'),
        'sat' => lang('Saturday'),
        'sun' => lang('Sunday'),
    );

    // A method set up with the retired Web Tools user ID keeps its service.
    $output_service = pg_shipping_method_service_field(array(
        'usps' => USPS_USER_ID || pg_carrier_api_ready('usps'),
        'ups' => (bool) UPS,
        'fedex' => (bool) FEDEX,
    ), $values['service']);

    $output_service .= pg_shipping_method_label_field(pg_shipping_method_label_drivers(), $values['label_driver'], $values['label_service']);

    // Pickup at a location, only on a site that keeps stock per location.
    $output_pickup = '';
    $pickup_locations = pg_stock_locations();

    if ($pickup_locations) {
        $pickup_closed = pg_stock_pickup_closed_text($values['stock_location_id'] ?? 0, $pickup_locations);
        $output_pickup = '
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="stock_location_id" class="form-label">' . lang('Pickup at a location') . '</label>
                                            <select name="stock_location_id" id="stock_location_id" class="form-control' . $bad('stock_location_id') . '"' . $aria('stock_location_id') . '>' . pg_stock_pickup_location_options($pickup_locations, (int) ($values['stock_location_id'] ?? 0)) . '</select>' . $message('stock_location_id') . ((($pickup_closed !== '') && !isset($errors['stock_location_id'])) ? '
                                            <div class="alert theme-warning small mt-3 mb-0" role="note">' . h($pickup_closed) . '</div>' : '') . '
                                            <div class="form-text">' . lang('The customer collects the order at this location: no rate is charged, the order takes its units from there, and the checkout offers the method only while the location holds every item of the cart.') . '</div>
                                        </div>';
    }

    $output_variable_base_rates = '';

    for ($number = 2; $number <= 4; $number++) {
        $output_variable_base_rates .= '
                                                        <div class="col-12 my-1" role="group" aria-label="' . h(lang(array('string' => 'Base Rate {var:1}', 'vars' => $number))) . '">
                                                            <label class="form-label" for="base_rate_' . $number . '">' . lang('or') . '</label>
                                                            <div class="d-flex flex-wrap gap-1">
                                                                <div class="input-group w-auto flex-grow-1">
                                                                    <input value="' . $value('base_rate_' . $number) . '" style="min-width: 90px;" type="text" name="base_rate_' . $number . '" id="base_rate_' . $number . '" class="form-control text-end' . $bad('base_rate_' . $number) . '" inputmode="decimal"' . pg_money_box_mask_html(pg_shop_currency_code()) . ' data-inputmask-allowMinus="false"' . $aria('base_rate_' . $number) . ' />
                                                                    <label class="input-group-text" for="base_rate_' . $number . '">' . BASE_CURRENCY_SYMBOL . '</label>
                                                                </div>
                                                                <div class="input-group w-auto flex-grow-1">
                                                                    <label class="input-group-text text-wrap" for="base_rate_' . $number . '_subtotal">' . lang('if recipient subtotal is at least') . '</label>
                                                                    <input value="' . $value('base_rate_' . $number . '_subtotal') . '" style="min-width: 90px;" type="text" name="base_rate_' . $number . '_subtotal" id="base_rate_' . $number . '_subtotal" class="form-control text-end' . $bad('base_rate_' . $number . '_subtotal') . '" inputmode="decimal"' . pg_money_box_mask_html(pg_shop_currency_code()) . ' data-inputmask-allowMinus="false"' . $aria('base_rate_' . $number . '_subtotal') . ' />
                                                                    <label class="input-group-text" for="base_rate_' . $number . '_subtotal">' . BASE_CURRENCY_SYMBOL . '</label>
                                                                </div>
                                                            </div>' . $message('base_rate_' . $number) . $message('base_rate_' . $number . '_subtotal') . '
                                                        </div>';
    }

    $rate_labels = array(
        'primary_weight_rate' => lang('Primary Weight Rate'),
        'secondary_weight_rate' => lang('Secondary Weight Rate'),
        'item_rate' => lang('Item Rate'),
    );

    $output_rates = '';

    foreach ($rate_labels as $rate => $label) {
        $output_rates .= '
                                        <div class="col-12 md:col-6 xl:col-4 my-3">
                                            <div class="border-1 border rounded-4 p-3 m-1" role="group" aria-labelledby="' . $rate . '_label">
                                                <label class="form-label" id="' . $rate . '_label" for="' . $rate . '">' . $label . '</label>
                                                <label class="form-control form-adorn form-adorn-end' . $bad($rate) . '">
                                                    <span class="form-adorn-text" aria-hidden="true">' . BASE_CURRENCY_SYMBOL . '</span>
                                                    <input value="' . $value($rate) . '" type="text" name="' . $rate . '" id="' . $rate . '" class="form-ghost text-end" inputmode="decimal"' . pg_money_box_mask_html(pg_shop_currency_code()) . ' data-inputmask-allowMinus="false"' . $aria($rate, $rate . '_help') . ' />
                                                </label>' . $message($rate) . '
                                                <div class="form-text" id="' . $rate . '_help">' . h($fee_help[$rate]) . '</div>
                                                <div class="form-field mt-3">
                                                    <div class="switch"><input class="" type="checkbox" id="' . $rate . '_first_item_excluded" name="' . $rate . '_first_item_excluded" value="1"' . $checked($rate . '_first_item_excluded') . ' aria-describedby="' . $rate . '_first_item_help" /></div>
                                                    <label class="text-wrap" for="' . $rate . '_first_item_excluded">' . lang('Skip the first item') . '</label>
                                                </div>
                                                <div class="form-text" id="' . $rate . '_first_item_help">' . h($fee_help['first_item']) . '</div>
                                            </div>
                                        </div>';
    }

    // The handling and shipping day boxes.
    $day_boxes = function ($prefix) use ($day_labels, $checked) {
        $output = '';

        foreach ($day_labels as $short => $label) {
            $output .= '
                                                <div class="col">
                                                    <div class="form-field">
                                                        <input class="check" type="checkbox" id="' . $prefix . '_' . $short . '" name="' . $prefix . '_' . $short . '" value="1"' . $checked($prefix . '_' . $short) . '>
                                                        <label class="" for="' . $prefix . '_' . $short . '">' . $label . '</label>
                                                    </div>
                                                </div>';
        }

        return $output;
    };

    // The days the checkout offers the method, and apart from them, under
    // Advanced, a cut-off time for each day. A cut-off posts whether its day
    // is ticked or not, as it did while it was a box under the day.
    $output_available_days = '';
    $output_cutoff_times = '';

    foreach (pg_shipping_method_form_days() as $short => $long) {
        $field = 'available_on_' . $long;

        $output_available_days .= '
                                                <div class="col">
                                                    <div class="form-field">
                                                        <input class="check" type="checkbox" id="' . $field . '" name="' . $field . '" value="1"' . $checked($field) . '>
                                                        <label class="" for="' . $field . '">' . $day_labels[$short] . '</label>
                                                    </div>
                                                </div>';

        $output_cutoff_times .= '
                                                <div class="col my-2">
                                                    <label for="' . $field . '_cutoff_time" class="form-label">' . $day_labels[$short] . '</label>
                                                    <input type="text" name="' . $field . '_cutoff_time" id="' . $field . '_cutoff_time" size="8" maxlength="8" value="' . $value($field . '_cutoff_time') . '" class="form-control' . $bad($field . '_cutoff_time') . '" data-pg-time' . $aria($field . '_cutoff_time') . '/>' . $message($field . '_cutoff_time') . '
                                                </div>';
    }

    // The fold's state words: whether a weight or item rate is filled, what
    // carrier the method names, until when it is offered.
    $rates_used = false;

    foreach (array_keys($rate_labels) as $rate) {
        if (pg_shipping_method_amount_cents($values[$rate]) > 0) {
            $rates_used = true;
        }
    }

    $carrier_state = ((string) $values['carrier_title'] !== '') ? (string) $values['carrier_title'] : (((string) $values['code'] !== '') ? (string) $values['code'] : lang('Not set'));
    $dates_state = pg_shipping_method_form_dates_state((string) $values['start_time'], (string) $values['end_time'], date('Y-m-d H:i:s'));

    // The fold of the dates and times is open when one of them is refused.
    $dates_refused = (bool) preg_grep('/^(start_time|end_time|end_of_day|excluded_transit_dates|available_on_.+_cutoff_time)$/', array_keys($errors));

    // The form column and the status column of the edit screen layout
    // (product_builder.php). The cards follow the job of adding a method:
    // what it is called and costs, when it runs, where it goes; what few
    // people change is folded under Advanced. Whether it is offered at all,
    // and whether it is protected, sit in a sticky column on the right.
    // Below lg the status column follows the form in source order.
    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Name and price') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="name" class="form-label">' . lang('Display Name') . '</label>
                                            <input value="' . $value('name') . '" type="text" name="name" placeholder="' . lang('Shipping Method Name') . '" id="name" maxlength="50" class="form-control' . $bad('name') . '" required' . $aria('name', !empty($values['has_orders']) ? 'name_note' : '') . ' />' . $message('name') . '
                                            ' . (!empty($values['has_orders']) ? pg_shipping_method_rename_note((string) ($values['stored_name'] ?? $values['name'])) : '') . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <label for="description" class="form-label">' . lang('Display Message') . '</label>
                                            <input value="' . $value('description') . '" type="text" name="description" id="description" class="form-control" maxlength="255" aria-describedby="description_help" />
                                            <div class="form-text" id="description_help">' . lang('Shown under the name at checkout, such as the delivery time.') . '</div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="row">
                                                <div class="col-12 md:col-6 xl:col-4">
                                                    <div class="border-1 border rounded-4 p-3 m-1">
                                                        <label class="form-label" for="base_rate">' . lang('Base Rate') . '</label>
                                                        <label class="form-control form-adorn form-adorn-end' . $bad('base_rate') . '">
                                                            <span class="form-adorn-text" aria-hidden="true">' . BASE_CURRENCY_SYMBOL . '</span>
                                                            <input value="' . $value('base_rate') . '" type="text" name="base_rate" id="base_rate" class="form-ghost text-end" inputmode="decimal"' . pg_money_box_mask_html(pg_shop_currency_code()) . ' data-inputmask-allowMinus="false"' . $aria('base_rate', 'base_rate_help') . ' />
                                                        </label>' . $message('base_rate') . '
                                                        <div class="form-text" id="base_rate_help">' . h($fee_help['base_rate']) . '</div>
                                                        <div class="form-field mt-3">
                                                            <div class="switch"><input class="collapse-switcher" type="checkbox" id="variable_base_rate" name="variable_base_rate" value="1"' . $checked('variable_base_rate') . ' data-bs-target="#base_rate_rows" aria-describedby="variable_base_rate_help"/></div>
                                                            <label class="text-wrap" for="variable_base_rate">' . lang('Enable variable base rate') . '</label>
                                                        </div>
                                                        <div class="form-text" id="variable_base_rate_help">' . lang('Another rate from an order subtotal on; a rate of 0 there is free shipping over that amount.') . '</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="collapse popover fade bs-popover-bottom p-0 mb-3 mt-1" id="base_rate_rows">
                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                <div class="popover-body">
                                                    <div class="row">
                                                        <div class="col-12 my-1">' . lang('The base rate above') . '</div>' . $output_variable_base_rates . '
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            ' . pg_sub_fold(lang('Weight and item rates'), $rates_used ? lang('In use') : lang('Not used'), '
                                            <div class="row">' . $output_rates . '
                                                <div class="col-12 my-3">
                                                    <p class="form-text mb-0">' . h($fee_help['sum']) . '</p>
                                                </div>
                                            </div>', 'shipping_method_rates_fold', $rates_used || array_intersect_key($errors, $rate_labels)) . '
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('When it runs') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <h3 class="pg-group-label mb-1" id="available_on_label">' . lang('Available on') . '</h3>
                                            <div class="form-text mt-0 mb-3" id="available_on_help">' . lang('The days the checkout offers this method.') . '</div>
                                            <div class="row row-cols-1 sm:row-cols-2 md:row-cols-3 lg:row-cols-auto" role="group" aria-labelledby="available_on_label" aria-describedby="available_on_help">' . $output_available_days . '
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <h3 class="pg-group-label mt-3 mb-1" id="ship_days_label">' . lang('Ships on') . '</h3>
                                            <div class="form-text mt-0 mb-3" id="ship_days_help">' . lang('The days parcels are handed to the carrier.') . '</div>
                                            <div class="row row-cols-1 sm:row-cols-2 md:row-cols-3 lg:row-cols-auto" role="group" aria-labelledby="ship_days_label" aria-describedby="ship_days_help">' . $day_boxes('ship') . '
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <h3 class="pg-group-label mt-3 mb-1" id="handle_days_label">' . lang('Handling on') . '</h3>
                                            <div class="form-text mt-0 mb-3" id="handle_days_help">' . lang('The days orders are prepared; the handling time counts only these.') . '</div>
                                            <div class="row row-cols-1 sm:row-cols-2 md:row-cols-3 lg:row-cols-auto" role="group" aria-labelledby="handle_days_label" aria-describedby="handle_days_help">' . $day_boxes('handle') . '
                                            </div>
                                        </div>
                                        <div class="col-12 md:col-3 my-3">
                                            <label for="handle_days" class="form-label">' . lang('Handling Time') . '</label>
                                            <div class="input-group">
                                                <input value="' . $value('handle_days') . '" type="text" name="handle_days" id="handle_days" class="form-control text-end' . $bad('handle_days') . '" size="7" maxlength="7" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowMinus="false"' . $aria('handle_days') . ' />
                                                <span class="input-group-text" title="' . lang('day(s) from order date') . '">' . lang('day(s)') . '</span>
                                            </div>' . $message('handle_days') . '
                                        </div>
                                        <div class="col-12 pg-field-span-3 my-3">
                                            <label for="base_transit_days" class="form-label">' . lang('Base Transit Time') . '</label>
                                            <div class="input-group">
                                                <input value="' . $value('base_transit_days') . '" type="text" name="base_transit_days" id="base_transit_days" class="form-control text-end' . $bad('base_transit_days') . '" size="7" maxlength="7" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowMinus="false"' . $aria('base_transit_days') . ' />
                                                <span class="input-group-text" title="' . lang('day(s) from order date') . '">' . lang('day(s)') . '</span>
                                            </div>' . $message('base_transit_days') . '
                                            ' . ((($values['transit_check'] ?? '') !== '') ? '<div class="form-text">' . h($values['transit_check']) . '</div>' : '') . '
                                        </div>
                                        <div class="col-12 my-1">
                                            <div class="form-text mt-0">' . lang('With both at 0 and no End of Day Time, orders show no estimated dates.') . '</div>
                                        </div>
                                        <div class="col-12 md:col-6 xl:col-4 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="transit_on_saturday" name="transit_on_saturday" value="1"' . $checked('transit_on_saturday') . '/></div>
                                                <label class="" for="transit_on_saturday">' . lang('Transit on Saturday') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 md:col-6 xl:col-4 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="transit_on_sunday" name="transit_on_sunday" value="1"' . $checked('transit_on_sunday') . '/></div>
                                                <label class="" for="transit_on_sunday">' . lang('Transit on Sunday') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 my-1">
                                            <div class="form-text mt-0">' . lang('A day switched on counts toward the transit time of the arrival date.') . '</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Where it goes') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="allowed_zones" class="form-label">' . lang('Allowed Zones') . '</label>
                                            <select class="form-control w-100" data-pg-combobox data-placeholder="' . lang('Click to select shipping zone(s)') . '" id="allowed_zones" name="allowed_zones[]" multiple="multiple" aria-describedby="allowed_zones_warning">' . $zone_options . '</select>
                                            ' . pg_shipping_method_zone_warning($zone_options) . '
                                            <script>
                                                // The warning follows the picker: shown while no zone is chosen.
                                                jQuery(document).on(\'change\', \'#allowed_zones\', function () {
                                                    var chosen = jQuery(this).val() || [];
                                                    document.getElementById(\'allowed_zones_warning\').classList.toggle(\'d-none\', chosen.length > 0);
                                                });
                                            </script>
                                        </div>
                                        <div class="col-12 md:col-6 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="street_address" name="street_address" value="1"' . $checked('street_address') . '/></div>
                                                <label class="" for="street_address">' . lang('Allow Street Address') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 md:col-6 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="po_box" name="po_box" value="1"' . $checked('po_box') . '/></div>
                                                <label class="" for="po_box">' . lang('Allow PO Box') . '</label>
                                            </div>
                                        </div>' . $output_pickup . '
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Advanced') . '
                                </h2>
                                <div class="card-body pt-0">
                                    ' . pg_sub_fold(lang('Carrier and invoice'), $carrier_state, '
                                    <div class="row">
                                        <div class="col-12 pg-field-span-4 my-3">
                                            <label for="code" class="form-label">' . lang('Code') . '</label>
                                            <input value="' . $value('code') . '" type="text" name="code" id="code" class="form-control" maxlength="50" />
                                            <div class="form-text">' . lang('Shipping Method Code for Order Reporting') . '</div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <label for="carrier_title" class="form-label">' . lang('Carrier Title') . '</label>
                                            <input value="' . $value('carrier_title') . '" type="text" name="carrier_title" id="carrier_title" class="form-control" maxlength="255" />
                                            <div class="form-text">' . lang('Registered company name of the carrier, printed on e-archive invoices for internet sales') . '</div>
                                        </div>
                                        <div class="col-12 pg-field-span-4 my-3">
                                            ' . pg_carrier_number_field($value('carrier_vkn')) . '
                                        </div>
                                        ' . $output_service . '
                                        <div class="col-12 my-3 collapse" id="realtime_rate_row">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="realtime_rate" name="realtime_rate" value="1"' . $checked('realtime_rate') . '/></div>
                                                <label class="" for="realtime_rate">' . lang('Real-Time Rate') . '</label>
                                            </div>
                                            <div class="form-text">' . lang('Adds the live price of the service above to the charges below at checkout. A carrier service that gives no price leaves the method out.') . '</div>
                                            <script>init_shipping_method_service()</script>
                                        </div>
                                    </div>', 'shipping_method_carrier_fold') . '
                                    ' . pg_sub_fold(lang('Dates and times'), $dates_state, '
                                    <div class="row">
                                        <div class="col-12 md:col-4 my-3">
                                            <label for="start_time" class="form-label">' . lang('Start Time') . '</label>
                                            <input value="' . $value('start_time') . '" type="text" name="start_time" id="start_time" class="form-control' . $bad('start_time') . '" autocomplete="off" data-pg-datetime' . $aria('start_time') . '/>' . $message('start_time') . '
                                        </div>
                                        <div class="col-12 md:col-4 my-3">
                                            <label for="end_time" class="form-label">' . lang('End Time') . '</label>
                                            <input value="' . $value('end_time') . '" type="text" name="end_time" id="end_time" class="form-control' . $bad('end_time') . '" autocomplete="off" data-pg-datetime' . $aria('end_time') . '/>' . $message('end_time') . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <label for="excluded_transit_dates" class="form-label">' . lang('Excluded Dates') . '</label>
                                            <input value="' . $value('excluded_transit_dates') . '" type="text" name="excluded_transit_dates" id="excluded_transit_dates" class="form-control tagin min-height-tagin' . $bad('excluded_transit_dates') . '" data-pg-chips maxlength="255"' . $aria('excluded_transit_dates') . '/>' . $message('excluded_transit_dates') . '
                                            <input type="text" id="excluded_transit_date_pick" class="form-control mt-2" data-pg-date data-pg-add-to-chips="excluded_transit_dates" autocomplete="off" placeholder="' . h(lang('Add Date')) . '" aria-label="' . h(lang('Add Date')) . '"/>
                                            <div class="form-text">' . lang('Excluded Dates for Shipping & Handling (e.g. Holidays). Split dates with enter key or \',\' key') . ' (' . get_date_format_help() . ')</div>' . $calendar_line . '
                                        </div>
                                        <div class="col-12 md:col-4 my-3">
                                            <label for="end_of_day" class="form-label">' . lang('End of Day Time') . '</label>
                                            <input value="' . $value('end_of_day') . '" type="text" name="end_of_day" id="end_of_day" class="form-control' . $bad('end_of_day') . '" maxlength="8" data-pg-time' . $aria('end_of_day') . '/>' . $message('end_of_day') . '
                                            <div class="form-text">' . $time_help . '</div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <h3 class="pg-group-label mb-1" id="cutoff_times_label">' . lang('Cut-off time') . '</h3>
                                            <div class="form-text mt-0 mb-2" id="cutoff_times_help">' . lang('On an available day the checkout stops offering this method at this time; empty is all day.') . ' ' . $time_help . '</div>
                                            <div class="row row-cols-2 sm:row-cols-3 md:row-cols-4 xl:row-cols-7" role="group" aria-labelledby="cutoff_times_label" aria-describedby="cutoff_times_help">' . $output_cutoff_times . '
                                            </div>
                                            <div class="pg-text-2"><em>' . lang(array('string'=>'For reference, the current site time is {var:1}.','vars'=>date(pg_time_format_code()))) . '</em></div>
                                        </div>
                                        <div class="col-12 md:col-6 xl:col-4 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="adjust_transit" name="adjust_transit" value="1"' . $checked('adjust_transit') . '/></div>
                                                <label class="" for="adjust_transit">' . lang('Adjust Transit for Country') . '</label>
                                            </div>
                                        </div>
                                    </div>', 'shipping_method_dates_fold', $dates_refused) . '
                                </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Status') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <div class="form-field mb-3">
                                            <div class="switch"><input class="" type="checkbox" id="status" name="status" value="1"' . $checked('status') . ' /></div>
                                            <label class="" for="status">' . lang('Enabled this shipping method') . '</label>
                                        </div>
                                        <div class="form-field">
                                            <div class="switch"><input class="" type="checkbox" id="protected" name="protected" value="1"' . $checked('protected') . ' aria-describedby="protected_help" /></div>
                                            <label class="" for="protected">' . lang('Protected') . '</label>
                                        </div>
                                        <div class="form-text" id="protected_help">' . h($fee_help['protected']) . '</div>
                                    </div>
                                </div>
                            </div>
                        </div>';
}

/**
 * What a shipping method delete takes with it: its ship date adjustments,
 * the offer actions that discount shipping on it, and the arrival dates'
 * shipping cut-offs for it (pg_shipping_method_delete() removes them).
 *
 * @param int $shipping_method_id
 * @return array list of (adjustments, offer actions, cut-offs)
 */
function pg_shipping_method_form_delete_counts($shipping_method_id)
{
    $first = function ($result) {
        $row = $result ? mysqli_fetch_row($result) : null;

        return $row ? (int) $row[0] : 0;
    };
    $shipping_method_id = (int) $shipping_method_id;

    return array(
        $first(db_q("SELECT COUNT(*) FROM ship_date_adjustments WHERE shipping_method_id = ?", array($shipping_method_id))),
        $first(db_q("SELECT COUNT(DISTINCT offer_action_id) FROM offer_actions_shipping_methods_xref WHERE shipping_method_id = ?", array($shipping_method_id))),
        $first(db_q("SELECT COUNT(*) FROM shipping_cutoffs WHERE shipping_method_id = ?", array($shipping_method_id))),
    );
}

/**
 * The Delete confirmation of Edit Shipping Method as lang() arguments.
 *
 * @param int $adjustments   ship date adjustments deleted with the method
 * @param int $offer_actions offer actions that stop discounting shipping on it
 * @param int $cutoffs       arrival dates' shipping cut-offs deleted with it
 * @return array list of lang() arguments, one per sentence
 */
function pg_shipping_method_form_delete_confirm($adjustments, $offer_actions, $cutoffs = 0)
{
    $sentences = pg_shipping_method_form_delete_main_sentence($adjustments, $offer_actions);
    $cutoffs = (int) $cutoffs;

    if ($cutoffs > 0) {
        $sentences[] = array(
            'string' => 'WARNING: The shipping cut-off{suffix:1} for this shipping method on {var:1} arrival date{suffix:1} will be permanently deleted too.',
            'vars' => array($cutoffs),
            'suffix' => array($cutoffs == 1 ? '' : 's'),
        );
    }

    return $sentences;
}

/**
 * The first sentence of the Delete confirmation: the method with its ship
 * date adjustments and the offer actions that discount shipping on it.
 *
 * @param int $adjustments
 * @param int $offer_actions
 * @return array list of lang() arguments
 */
function pg_shipping_method_form_delete_main_sentence($adjustments, $offer_actions)
{
    $adjustments = (int) $adjustments;
    $offer_actions = (int) $offer_actions;

    if ($adjustments > 0 && $offer_actions > 0) {
        return array(array(
            'string' => 'WARNING: This shipping method and its {var:1} ship date adjustment{suffix:1} will be permanently deleted, and {var:2} offer action{suffix:2} will no longer discount shipping on it.',
            'vars' => array($adjustments, $offer_actions),
            'suffix' => array($adjustments == 1 ? '' : 's', $offer_actions == 1 ? '' : 's'),
        ));
    }

    if ($adjustments > 0) {
        return array(array(
            'string' => 'WARNING: This shipping method and its {var:1} ship date adjustment{suffix:1} will be permanently deleted.',
            'vars' => array($adjustments),
            'suffix' => array($adjustments == 1 ? '' : 's'),
        ));
    }

    if ($offer_actions > 0) {
        return array(array(
            'string' => 'WARNING: This shipping method will be permanently deleted, and {var:1} offer action{suffix:1} will no longer discount shipping on it.',
            'vars' => array($offer_actions),
            'suffix' => array($offer_actions == 1 ? '' : 's'),
        ));
    }

    return array(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('shipping method'))));
}
